<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Workspace note written as a Word file, without a library.
 *
 * The note is read the way its Markdown export reads it: for the person who
 * asks, with its tags written out by ws_note_export_tokens() (a record they
 * may open as a link, one they may not see by its generic name, a person as
 * @name). Its text then becomes Word's own parts: the title, headings of
 * level 1 to 3, paragraphs with bold, italic, strike, highlight and links,
 * bulleted and numbered lists with their levels, checklist lines led by a
 * ticked or an empty box sign, quotes, code in a fixed-width font, rules,
 * tables with their head row, and the note's own pictures. What Word has no
 * part for (a formula cell, a calculation block) is written as the words the
 * note shows. The note itself is only read.
 *
 * The package holds the few parts a word processor needs: the main part on
 * an A4 page, the styles (the default font), the list numbering, the
 * settings, the document's properties and the pictures, with no head or
 * foot text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/markdown.php');

// The largest picture put into the file, in bytes; a larger one is named.
define('PG_NOTE_DOCX_PICTURE_MAX', 5242880);

// The width of the text on the page, in twips: A4 less two 2.5 cm margins.
define('PG_NOTE_DOCX_TEXT_WIDTH', 9072);

// The tallest picture, in twips: the page's 14004 twips of text height less
// the picture line's own spacing (1.08 lines, 160 twips after), so an
// inline picture is never cut at the page's foot.
define('PG_NOTE_DOCX_PICTURE_HEIGHT', 12800);

/**
 * The file name a note's Word file gets: the rules of the Markdown export's
 * name (ws_note_export_name()), with .docx.
 *
 * @param string $title
 * @param int    $id
 * @param array  $taken file names already given, lower-cased and without
 *                      the extension, as keys
 * @return string
 */
function pg_note_docx_name($title, $id, &$taken = array())
{
    return ws_note_export_name($title, $id, $taken) . '.docx';
}

/**
 * Whether a file of the note's may go into its Word file: a picture of
 * PG_NOTE_DOCX_PICTURE_MAX or under. Any other is never fetched for it.
 *
 * @param string $name files.name
 * @param int    $size files.size, in bytes
 * @return bool
 */
function pg_note_docx_wanted_file($name, $size)
{
    return function_exists('ws_file_kind') && (ws_file_kind((string) $name) === 'image') && ((int) $size <= PG_NOTE_DOCX_PICTURE_MAX);
}

/**
 * A note as the bytes of a Word file, for the person who asks.
 *
 * @param array      $viewer
 * @param array      $note the ws_notes row as ws_note_for() gives it, with
 *                         the reader's access
 * @param array|null $refs ws_refs_resolve() output for the note's tokens,
 *                         resolved for the reader when null
 * @return string '' when the reader may not view the note or the file could
 *                not be written
 */
function pg_note_docx_bytes($viewer, $note, $refs = null)
{
    return pg_note_docx_read_back(function ($path) use ($viewer, $note, $refs) {
        return pg_note_docx_file($viewer, $note, $refs, $path);
    });
}

/**
 * A note written as a Word file at a path, for the person who asks: what
 * pg_note_docx_bytes() gives, left on the disk for a route to stream, so a
 * note's large pictures are never held in memory.
 *
 * @param array      $viewer
 * @param array      $note
 * @param array|null $refs
 * @param string     $path where the file is written
 * @return bool false when the reader may not view the note or the file
 *              could not be written
 */
function pg_note_docx_file($viewer, $note, $refs, $path)
{
    // Only a row the route checked for this reader is written.
    if (!is_array($note) || !in_array((string) ($note['access'] ?? ''), array('view', 'edit', 'owner'), true)) {
        return false;
    }

    // A note behind the person's closed notes lock stays closed (note_lock.php).
    if (function_exists('ws_note_lock_closed') && ws_note_lock_closed($viewer, $note)) {
        return false;
    }

    $body = (string) ($note['body'] ?? '');

    if ($refs === null) {
        $refs = ws_refs_resolve($viewer, ws_tokens($body));
    }

    $host = (defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING : '';
    $text = ws_note_export_tokens($body, $refs, $host);

    // The note's own files are what its reader may read: those pictures go in.
    $files = array();

    if (function_exists('ws_note_export_attachments')) {
        // Only those that may go in are fetched from the object store.
        foreach (ws_note_export_attachments($note, 'pg_note_docx_wanted_file') as $attachment) {
            // The stored name, as the note's link to it reads once decoded.
            $files[rawurldecode(basename((string) parse_url($attachment['url'], PHP_URL_PATH)))] = $attachment['path'];
        }
    }

    return pg_note_docx_write(ws_note_title($viewer, $note), $text, $files, null, $path);
}

/**
 * The bytes of a file a writer leaves at a path: written beside a reserved
 * temporary name, which stays to the end (on Windows tempnam() can hand out
 * a name just deleted, office_new.php), read and both removed.
 *
 * @param callable $write function (string $path): bool
 * @return string '' when it could not be written
 */
function pg_note_docx_read_back($write)
{
    $reserved = tempnam(sys_get_temp_dir(), 'pg_note_docx_');

    if ($reserved === false) {
        return '';
    }

    $path = $reserved . '.docx';
    $bytes = $write($path) ? (string) @file_get_contents($path) : '';
    @unlink($path);
    @unlink($reserved);

    return $bytes;
}

/**
 * A title and a note's text, its tags written out already, as the bytes of
 * a Word file.
 *
 * @param string      $title
 * @param string      $text
 * @param array       $files stored file name => local path of the pictures
 *                           that may go in
 * @param string|null $base  where this site's files are served
 *                           (ws_note_media_base() when null)
 * @return string '' when the file could not be written
 */
function pg_note_docx_document($title, $text, $files = array(), $base = null)
{
    return pg_note_docx_read_back(function ($path) use ($title, $text, $files, $base) {
        return pg_note_docx_write($title, $text, $files, $base, $path);
    });
}

/**
 * A title and a note's text, its tags written out already, written as a
 * Word file at a path. Its pictures are packed from their own files when
 * the archive is closed, never read whole into memory.
 *
 * @param string      $title
 * @param string      $text
 * @param array       $files stored file name => local path of the pictures
 *                           that may go in
 * @param string|null $base  where this site's files are served
 *                           (ws_note_media_base() when null)
 * @param string      $path  where the file is written
 * @return bool false when the file could not be written
 */
function pg_note_docx_write($title, $text, $files, $base, $path)
{
    if (!class_exists('ZipArchive')) {
        return false;
    }

    if ($base === null) {
        $base = function_exists('ws_note_media_base') ? ws_note_media_base() : '';
    }

    $doc = array(
        'rels'     => array(),
        'pictures' => array(),
        'nums'     => array(),
        'files'    => (array) $files,
        'base'     => (string) $base,
    );

    // The title as written: the notes screen draws it as plain text.
    $body = pg_note_docx_paragraph(pg_note_docx_run((string) $title), 'Title')
        . pg_note_docx_body($doc, str_replace(array("\r\n", "\r"), "\n", (string) $text));

    if (pg_note_docx_package($doc, $title, $body, $path)) {
        return true;
    }

    @unlink($path);

    return false;
}

/**
 * Text as XML character data: the characters XML 1.0 refuses dropped,
 * the rest escaped.
 *
 * @param string $text
 * @return string
 */
function pg_note_docx_xml($text)
{
    $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $text);

    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * A paragraph.
 *
 * @param string $runs  its runs as XML
 * @param string $style a paragraph style id, '' for Normal
 * @param string $more  more paragraph properties as XML (numbering, alignment)
 * @return string
 */
function pg_note_docx_paragraph($runs, $style = '', $more = '')
{
    $props = (($style !== '') ? '<w:pStyle w:val="' . $style . '"/>' : '') . $more;

    return '<w:p>' . (($props !== '') ? '<w:pPr>' . $props . '</w:pPr>' : '') . $runs . '</w:p>';
}

/**
 * One run of text with its look; a tab and a line break become Word's own.
 *
 * @param string $text
 * @param array  $look b, i, s, mark, code (each true when on)
 * @return string
 */
function pg_note_docx_run($text, $look = array())
{
    if ((string) $text === '') {
        return '';
    }

    $props = '';

    if (!empty($look['link'])) {
        $props .= '<w:rStyle w:val="Hyperlink"/>';
    }

    if (!empty($look['code'])) {
        $props .= '<w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/>';
    }

    $props .= (!empty($look['b']) ? '<w:b/>' : '') . (!empty($look['i']) ? '<w:i/>' : '') . (!empty($look['s']) ? '<w:strike/>' : '')
        . (!empty($look['mark']) ? '<w:highlight w:val="yellow"/>' : '');

    $inner = '';

    foreach (preg_split('/(\t|\n)/', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $piece) {
        if ($piece === "\t") {
            $inner .= '<w:tab/>';
        } elseif ($piece === "\n") {
            $inner .= '<w:br/>';
        } else {
            $inner .= '<w:t xml:space="preserve">' . pg_note_docx_xml($piece) . '</w:t>';
        }
    }

    return '<w:r>' . (($props !== '') ? '<w:rPr>' . $props . '</w:rPr>' : '') . $inner . '</w:r>';
}

/**
 * The relationship of a link or a picture, added once.
 *
 * @param array  $doc
 * @param string $type     hyperlink | image
 * @param string $target
 * @return string its id
 */
function pg_note_docx_rel(&$doc, $type, $target)
{
    $key = $type . ' ' . $target;

    if (!isset($doc['rels'][$key])) {
        // rId1 to rId3 are the styles, the numbering and the settings.
        $doc['rels'][$key] = array('id' => 'rId' . (count($doc['rels']) + 4), 'type' => $type, 'target' => $target);
    }

    return $doc['rels'][$key]['id'];
}

/**
 * A piece of a note's running text as runs: `code`, [words](address) and
 * bare addresses as links, **bold**, _italic_, ~~struck~~ and ==highlight==
 * read as ws_format_text() reads them.
 *
 * @param array  $doc
 * @param string $text
 * @param array  $look the look around the piece
 * @return string
 */
function pg_note_docx_runs(&$doc, $text, $look = array())
{
    $text = (string) $text;
    // Within a link only the look applies: no code and no link inside it.
    // The groups keep their numbers either way.
    $code_links = !empty($look['link']) ? '(?!)()()()()'
        : '`([^`\n]{1,300})`'
        . '|\[([^\]\n]{1,300}|' . pg_markdown_words_nested() . ')\]\(((?:https?://|mailto:)[^\s()<>"]{1,1000})\)'
        . '|(\bhttps?://[^\s<>"]{2,500})';
    $pattern = '#' . $code_links
        . '|\*\*([^*\n]{1,300})\*\*'
        . '|~~([^~\n]{1,300})~~'
        . '|(?<!=)==(?=\S)([^=\n]{1,300}?)(?<=\S)==(?!=)'
        . '|(?<![\p{L}\p{N}_])_([^_\n]{1,300}?)_(?![\p{L}\p{N}_])#iu';

    $out = '';

    while (($text !== '') && preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE)) {
        $at = $match[0][1];
        $out .= pg_note_docx_run(substr($text, 0, $at), $look);
        $whole = $match[0][0];
        $text = (string) substr($text, $at + strlen($whole));

        $group = function ($n) use ($match) {
            return (isset($match[$n]) && ($match[$n][1] >= 0)) ? $match[$n][0] : null;
        };

        if ($group(1) !== null) {
            $out .= pg_note_docx_run($group(1), $look + array('code' => true));
        } elseif ($group(2) !== null) {
            $out .= pg_note_docx_link($doc, $group(3), $group(2), $look);
        } elseif ($group(5) !== null) {
            $out .= pg_note_docx_runs($doc, $group(5), array('b' => true) + $look);
        } elseif ($group(6) !== null) {
            $out .= pg_note_docx_runs($doc, $group(6), array('s' => true) + $look);
        } elseif ($group(7) !== null) {
            $out .= pg_note_docx_runs($doc, $group(7), array('mark' => true) + $look);
        } elseif ($group(8) !== null) {
            $out .= pg_note_docx_runs($doc, $group(8), array('i' => true) + $look);
        } else {
            // A bare address: the sentence's punctuation after it stays text.
            $tail = preg_match('/[.,;:!?)]+$/', $whole, $end) ? $end[0] : '';
            $address = substr($whole, 0, strlen($whole) - strlen($tail));
            $out .= pg_note_docx_link($doc, $address, $address, $look);
            $text = $tail . $text;
        }
    }

    return $out . pg_note_docx_run($text, $look);
}

/**
 * A link: its words as runs in a hyperlink to the address.
 *
 * @param array  $doc
 * @param string $address
 * @param string $words
 * @param array  $look
 * @return string
 */
function pg_note_docx_link(&$doc, $address, $words, $look)
{
    return '<w:hyperlink r:id="' . pg_note_docx_rel($doc, 'hyperlink', $address) . '" w:history="1">'
        . pg_note_docx_runs($doc, $words, array('link' => true) + $look) . '</w:hyperlink>';
}

/**
 * A line of running text with the result the note shows after a line that
 * ends with "=" (ws_calc_inline()).
 *
 * @param string $line
 * @return string
 */
function pg_note_docx_worked($line)
{
    $inline = function_exists('ws_calc_inline') ? ws_calc_inline($line) : null;

    return ($inline !== null) ? rtrim($line) . ' ' . $inline['display'] : $line;
}

/**
 * A list's items with their levels, when every line of a paragraph from its
 * first item to its end is a bulleted or numbered item, its first item the
 * least indented, and each numbered run counting 1, 2, 3 as written: the
 * shape of a list with sub-items, which the note screen leaves as text but
 * which cannot have meant anything else.
 *
 * @param string[] $lines a paragraph's lines, none empty
 * @return array|null lead (the lines before the list), items (kind, level, text)
 */
function pg_note_docx_levels($lines)
{
    $first = null;

    foreach ($lines as $index => $line) {
        $item = ws_list_line($line);

        if (($item !== null) && ($item['kind'] !== 'quote')) {
            $first = $index;
            break;
        }
    }

    if ($first === null) {
        return null;
    }

    $items = array();
    $indents = array();

    foreach (array_slice($lines, $first) as $line) {
        $item = ws_list_line($line);

        if (($item === null) || ($item['kind'] === 'quote')) {
            return null;
        }

        $items[] = $item;
        $indents[$item['indent']] = true;
    }

    if ((count($indents) < 2) || ($items[0]['indent'] !== min(array_keys($indents)))) {
        return null;
    }

    ksort($indents);
    $levels = array_flip(array_keys($indents));

    // level => the number the open numbered run there expects next
    $next = array();

    foreach ($items as $at => $item) {
        $level = min(8, $levels[$item['indent']]);
        $items[$at]['level'] = $level;

        // Runs end where pg_note_docx_list() ends them. Word counts each run
        // from 1, so a run written with other numbers ("3." after a
        // paragraph, a skipped one) stays text, as the note shows it.
        foreach (array_keys($next) as $open) {
            if (($open > $level) || (($open === $level) && ($item['kind'] !== 'number'))) {
                unset($next[$open]);
            }
        }

        if ($item['kind'] === 'number') {
            $expected = $next[$level] ?? 1;

            if ((int) $item['number'] !== $expected) {
                return null;
            }

            $next[$level] = $expected + 1;
        }
    }

    return array('lead' => array_slice($lines, 0, $first), 'items' => $items);
}

/**
 * A list's items as numbered paragraphs: bullets share one numbering; a run
 * of numbered items at one level starts from 1 again in each list, and under
 * each item above it (an item at a shallower level, or a bullet at its own
 * level, ends the run).
 *
 * @param array $doc
 * @param array $items kind (bullet | number), level, text
 * @return string
 */
function pg_note_docx_list(&$doc, $items)
{
    $out = '';
    // level => the num of the numbered run open at that level
    $numbered = array();

    foreach ($items as $item) {
        $level = (int) ($item['level'] ?? 0);

        foreach (array_keys($numbered) as $open) {
            if (($open > $level) || (($open === $level) && ($item['kind'] !== 'number'))) {
                unset($numbered[$open]);
            }
        }

        if ($item['kind'] === 'number') {
            if (!isset($numbered[$level])) {
                $doc['nums'][] = 'number';
                $numbered[$level] = (string) (count($doc['nums']) + 1);
            }

            $num = $numbered[$level];
        } else {
            $num = '1';
        }

        $out .= pg_note_docx_paragraph(pg_note_docx_runs($doc, pg_note_docx_worked($item['text'])), 'ListParagraph',
            '<w:numPr><w:ilvl w:val="' . (int) ($item['level'] ?? 0) . '"/><w:numId w:val="' . $num . '"/></w:numPr>');
    }

    return $out;
}

/**
 * Running text between two blocks: paragraphs (lines up to an empty one,
 * joined by line breaks), lists and quotes, found as the note screen finds
 * them (ws_text_blocks()), and lists with sub-items (pg_note_docx_levels()).
 *
 * @param array    $doc
 * @param string[] $lines
 * @return string
 */
function pg_note_docx_text(&$doc, $lines)
{
    $out = '';
    $paragraph = array();

    $flush = function () use (&$doc, &$out, &$paragraph) {
        if (empty($paragraph)) {
            return;
        }

        $nested = pg_note_docx_levels($paragraph);

        if ($nested !== null) {
            if (!empty($nested['lead'])) {
                $out .= pg_note_docx_paragraph(pg_note_docx_runs($doc, implode("\n", array_map('pg_note_docx_worked', $nested['lead']))));
            }

            $out .= pg_note_docx_list($doc, $nested['items']);
        } else {
            $out .= pg_note_docx_paragraph(pg_note_docx_runs($doc, implode("\n", array_map('pg_note_docx_worked', $paragraph))));
        }

        $paragraph = array();
    };

    foreach (ws_text_blocks($lines) as $block) {
        if ($block['kind'] === 'text') {
            foreach ($block['lines'] as $index) {
                if (trim((string) $lines[$index]) === '') {
                    $flush();
                } else {
                    $paragraph[] = $lines[$index];
                }
            }

            continue;
        }

        $flush();

        if ($block['kind'] === 'quote') {
            $words = trim(implode("\n", array_column($block['items'], 'text')), "\n");
            $out .= pg_note_docx_paragraph(pg_note_docx_runs($doc, $words), 'Quote');
            continue;
        }

        $out .= pg_note_docx_list($doc, $block['items']);
    }

    $flush();

    return $out;
}

/**
 * A table: its head row repeated on each page and bold, its cells' words as
 * the note draws them, a formula cell as what it comes to.
 *
 * @param array      $doc
 * @param string[][] $rows       the header first
 * @param string[]   $alignments left | center | right | '' per column
 * @param array      $scope      the names the note's calculation blocks give
 * @return string
 */
function pg_note_docx_table(&$doc, $rows, $alignments, $scope)
{
    $columns = min(12, max(count($rows[0]), count($alignments)));
    $grid = (function_exists('ws_calc_has_formula') && ws_calc_has_formula($rows)) ? ws_calc_grid($rows, $scope) : null;
    $width = (int) floor(PG_NOTE_DOCX_TEXT_WIDTH / max(1, $columns));
    $sides = array('left' => 'left', 'center' => 'center', 'right' => 'right');

    $xml = '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/><w:tblW w:w="5000" w:type="pct"/>'
        . '<w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="0" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/></w:tblPr><w:tblGrid>'
        . str_repeat('<w:gridCol w:w="' . $width . '"/>', $columns) . '</w:tblGrid>';

    foreach ($rows as $r => $row) {
        $xml .= '<w:tr>' . (($r === 0) ? '<w:trPr><w:tblHeader/></w:trPr>' : '');

        for ($c = 0; $c < $columns; $c++) {
            $formula = ($grid !== null) && !empty($grid[$r][$c]['formula']);
            $words = $formula ? (string) $grid[$r][$c]['display'] : (string) ($row[$c] ?? '');
            $side = $alignments[$c] ?? '';

            // A formula's column reads from the right, as on the screen.
            if (($side === '') && $formula) {
                $side = 'right';
            }

            $runs = $formula ? pg_note_docx_run($words, array('b' => ($r === 0))) : pg_note_docx_runs($doc, $words, ($r === 0) ? array('b' => true) : array());
            $xml .= '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/></w:tcPr>'
                . pg_note_docx_paragraph($runs, '', isset($sides[$side]) ? '<w:spacing w:after="0"/><w:jc w:val="' . $sides[$side] . '"/>' : '<w:spacing w:after="0"/>') . '</w:tc>';
        }

        $xml .= '</w:tr>';
    }

    return $xml . '</w:tbl>';
}

/**
 * A calculation block as the lines the note shows: a value or a total as
 * "label = result", a group as "label:", a remark as its words; hidden lines
 * left out.
 *
 * @param string[] $lines the block's lines, its fences left out
 * @param array    $seed  the names the blocks above give
 * @param string   $info  the settings after the block's language
 * @return string[]
 */
function pg_note_docx_calc_lines($lines, $seed, $info)
{
    $out = array();

    foreach (ws_calc_block($lines, $seed, ws_calc_block_options($info)) as $line) {
        if (!empty($line['hidden'])) {
            continue;
        }

        if (in_array($line['kind'], array('value', 'total'), true)) {
            $out[] = (($line['label'] !== '') ? $line['label'] . ' = ' : '') . $line['display'];
        } elseif ($line['kind'] === 'group') {
            $out[] = $line['label'] . ':';
        } elseif ($line['kind'] === 'remark') {
            $out[] = $line['label'];
        }
    }

    return $out;
}

/**
 * A picture line of the note: the picture put in when it is one of the
 * note's own files, of a kind Word shows, PG_NOTE_DOCX_PICTURE_MAX or under;
 * else its name in its place. Null when the line is no picture.
 *
 * @param array  $doc
 * @param string $line
 * @return string|null
 */
function pg_note_docx_picture(&$doc, $line)
{
    pg_office_load();

    $media = function_exists('ws_note_media_line') ? ws_note_media_line($line, $doc['base']) : null;

    if (($media === null) || !function_exists('ws_file_kind') || (ws_file_kind($media['name']) !== 'image')) {
        return null;
    }

    $name = ($media['label'] !== '') ? $media['label'] : $media['name'];
    $path = (string) ($doc['files'][$media['name']] ?? '');
    // Only its first bytes and its size are read here; the archive packs the
    // file itself when it is closed.
    $head = (($path !== '') && is_file($path) && (filesize($path) <= PG_NOTE_DOCX_PICTURE_MAX)) ? (string) @file_get_contents($path, false, null, 0, 16) : '';
    $kind = ($head !== '') ? pg_office_docx_picture_sniff($head) : '';
    $size = ($kind !== '') ? @getimagesize($path) : false;

    if (($size === false) || ((int) $size[0] <= 0) || ((int) $size[1] <= 0)) {
        return pg_note_docx_paragraph(pg_note_docx_run($name));
    }

    $id = count($doc['pictures']) + 1;
    $part = 'media/image' . $id . '.' . (($kind === 'jpeg') ? 'jpeg' : $kind);
    $doc['pictures'][$part] = $path;
    $rel = pg_note_docx_rel($doc, 'image', $part);
    // A phone photo is stored on its side with a tag that says how to turn
    // it, which Word does not read: the drawing turns it, and it is measured
    // as it is shown.
    $turn = ($kind === 'jpeg') ? max(1, pg_image_jpeg_exif_orientation($path)) : 1;
    list($cx, $cy) = pg_office_docx_picture_extent((int) $size[($turn >= 5) ? 1 : 0], (int) $size[($turn >= 5) ? 0 : 1], PG_NOTE_DOCX_TEXT_WIDTH);
    // A tall one (a long page's screenshot) is scaled to the text's height.
    $tallest = PG_NOTE_DOCX_PICTURE_HEIGHT * 635;

    if ($cy > $tallest) {
        $cx = max(1, (int) round($cx * $tallest / $cy));
        $cy = $tallest;
    }

    // A drawing turned a quarter keeps its stored size; the turn gives the
    // line the shown one (pg_office_docx_picture_paragraph()).
    if ($turn >= 5) {
        list($cx, $cy) = array($cy, $cx);
    }

    list($rot, $flip_h, $flip_v) = pg_office_docx_picture_turn_xfrm($turn);
    $xfrm = (($rot !== 0) ? ' rot="' . $rot . '"' : '') . ($flip_h ? ' flipH="1"' : '') . ($flip_v ? ' flipV="1"' : '');
    $title = 'Picture ' . $id;
    $alt = ' descr="' . pg_note_docx_xml($name) . '"';
    $extent = 'cx="' . (int) $cx . '" cy="' . (int) $cy . '"';

    return '<w:p><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
        . '<wp:extent ' . $extent . '/><wp:effectExtent l="0" t="0" r="0" b="0"/>'
        . '<wp:docPr id="' . $id . '" name="' . $title . '"' . $alt . '/>'
        . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
        . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
        . '<pic:nvPicPr><pic:cNvPr id="0" name="' . $title . '"' . $alt . '/><pic:cNvPicPr/></pic:nvPicPr>'
        . '<pic:blipFill><a:blip r:embed="' . $rel . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
        . '<pic:spPr><a:xfrm' . $xfrm . '><a:off x="0" y="0"/><a:ext ' . $extent . '/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
        . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
}

/**
 * A note's text as the main part's blocks, in the note's order, read line
 * by line as ws_render_body() reads a note.
 *
 * @param array  $doc
 * @param string $text
 * @return string
 */
function pg_note_docx_body(&$doc, $text)
{
    $lines = explode("\n", (string) $text);
    $count = count($lines);
    $out = '';
    $run = array();
    $scope = array('seeds' => array(), 'all' => array());

    if (function_exists('ws_calc_body_scope') && (strpos($text, '```') !== false)) {
        $scope = ws_calc_body_scope($lines);
    }

    $flush = function () use (&$doc, &$out, &$run) {
        if (!empty($run)) {
            $out .= pg_note_docx_text($doc, $run);
            $run = array();
        }
    };

    $row_pattern = '/^\s*\|.*\|\s*$/';
    $check_pattern = '/^\s*[-*]\s\[( |x|X)\]\s+(.+)$/u';

    for ($i = 0; $i < $count; $i++) {
        $line = $lines[$i];

        // A block's title ("::: Title") as a bold line over it.
        if (function_exists('ws_block_title_line') && (($title = ws_block_title_line($line)) !== null) && ws_block_starts($lines, $i + 1)) {
            $flush();
            $out .= pg_note_docx_paragraph(pg_note_docx_run($title, array('b' => true)), '', '<w:keepNext/>');
            continue;
        }

        $language = ws_code_fence_open($line);

        if ($language !== null) {
            $flush();
            $code = array();
            $j = $i + 1;

            while (($j < $count) && !ws_code_fence_close($lines[$j], $line)) {
                $code[] = $lines[$j];
                $j++;
            }

            if (function_exists('ws_calc_block_language') && ws_calc_block_language($language)) {
                foreach (pg_note_docx_calc_lines($code, $scope['seeds'][$i] ?? array(), ws_code_fence_info($line)) as $shown) {
                    $out .= pg_note_docx_paragraph(pg_note_docx_run($shown));
                }
            } else {
                foreach (empty($code) ? array('') : $code as $code_line) {
                    $out .= pg_note_docx_paragraph(pg_note_docx_run($code_line, array('code' => true)), 'Code');
                }
            }

            $i = $j;
            continue;
        }

        $heading = ws_heading_line($line);

        if ($heading !== null) {
            $flush();
            $out .= pg_note_docx_paragraph(pg_note_docx_runs($doc, $heading['text']), 'Heading' . (int) $heading['level']);
            continue;
        }

        $picture = (strpos($line, '](') !== false) ? pg_note_docx_picture($doc, $line) : null;

        if ($picture !== null) {
            $flush();
            $out .= $picture;
            continue;
        }

        if (ws_rule_line($line)) {
            $flush();
            $out .= pg_note_docx_paragraph('', '', '<w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="auto"/></w:pBdr>');
            continue;
        }

        $alignments = (($i + 1) < $count) ? ws_table_alignments($lines[$i + 1]) : null;

        if (preg_match($row_pattern, $line) && ($alignments !== null)) {
            $flush();
            $rows = array(ws_table_cells($line));
            $j = $i + 2;

            while (($j < $count) && preg_match($row_pattern, $lines[$j]) && (count($rows) <= 200)) {
                $rows[] = ws_table_cells($lines[$j]);
                $j++;
            }

            // Word needs a paragraph between two tables, and after the last.
            $out .= pg_note_docx_table($doc, $rows, $alignments, $scope['all']) . '<w:p/>';
            $i = $j - 1;
            continue;
        }

        if (preg_match($check_pattern, $line, $match)) {
            $flush();
            $out .= pg_note_docx_paragraph(pg_note_docx_run((($match[1] === ' ') ? "\u{2610}" : "\u{2611}") . ' ')
                . pg_note_docx_runs($doc, trim($match[2])), '', '<w:spacing w:after="0"/>');
            continue;
        }

        $run[] = $line;
    }

    $flush();

    return $out;
}

/**
 * The style sheet: the default font (Calibri 11), the title, three heading
 * levels, a list paragraph, a quote, code, a link and a bordered table.
 *
 * @return string
 */
function pg_note_docx_styles()
{
    $heading = function ($level, $size) {
        return '<w:style w:type="paragraph" w:styleId="Heading' . $level . '"><w:name w:val="heading ' . $level . '"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:uiPriority w:val="9"/><w:qFormat/>'
            . '<w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="240" w:after="80"/><w:outlineLvl w:val="' . ($level - 1) . '"/></w:pPr>'
            . '<w:rPr><w:b/><w:bCs/><w:sz w:val="' . $size . '"/><w:szCs w:val="' . $size . '"/></w:rPr></w:style>';
    };

    return '<w:docDefaults>'
        . '<w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:rPrDefault>'
        . '<w:pPrDefault><w:pPr><w:spacing w:after="160" w:line="259" w:lineRule="auto"/></w:pPr></w:pPrDefault>'
        . '</w:docDefaults>'
        . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
        . '<w:style w:type="character" w:default="1" w:styleId="DefaultParagraphFont"><w:name w:val="Default Paragraph Font"/><w:uiPriority w:val="1"/><w:semiHidden/></w:style>'
        . '<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:uiPriority w:val="10"/><w:qFormat/>'
        . '<w:pPr><w:spacing w:after="240"/></w:pPr><w:rPr><w:b/><w:sz w:val="48"/><w:szCs w:val="48"/></w:rPr></w:style>'
        . $heading(1, 36) . $heading(2, 30) . $heading(3, 26)
        . '<w:style w:type="paragraph" w:styleId="ListParagraph"><w:name w:val="List Paragraph"/><w:basedOn w:val="Normal"/><w:uiPriority w:val="34"/><w:qFormat/>'
        . '<w:pPr><w:spacing w:after="40"/><w:contextualSpacing/></w:pPr></w:style>'
        . '<w:style w:type="paragraph" w:styleId="Quote"><w:name w:val="Quote"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:uiPriority w:val="29"/><w:qFormat/>'
        . '<w:pPr><w:pBdr><w:left w:val="single" w:sz="18" w:space="8" w:color="BFBFBF"/></w:pBdr><w:ind w:left="284"/></w:pPr><w:rPr><w:i/><w:color w:val="595959"/></w:rPr></w:style>'
        . '<w:style w:type="paragraph" w:styleId="Code"><w:name w:val="Code"/><w:basedOn w:val="Normal"/><w:uiPriority w:val="99"/>'
        . '<w:pPr><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr>'
        . '<w:rPr><w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr></w:style>'
        . '<w:style w:type="character" w:styleId="Hyperlink"><w:name w:val="Hyperlink"/><w:basedOn w:val="DefaultParagraphFont"/><w:uiPriority w:val="99"/><w:unhideWhenUsed/>'
        . '<w:rPr><w:color w:val="0563C1"/><w:u w:val="single"/></w:rPr></w:style>'
        . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:uiPriority w:val="99"/><w:semiHidden/><w:unhideWhenUsed/>'
        . '<w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
        . '<w:style w:type="table" w:styleId="TableGrid"><w:name w:val="Table Grid"/><w:basedOn w:val="TableNormal"/><w:uiPriority w:val="39"/>'
        . '<w:pPr><w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr><w:tblPr><w:tblBorders>'
        . '<w:top w:val="single" w:sz="4" w:space="0" w:color="auto"/><w:left w:val="single" w:sz="4" w:space="0" w:color="auto"/>'
        . '<w:bottom w:val="single" w:sz="4" w:space="0" w:color="auto"/><w:right w:val="single" w:sz="4" w:space="0" w:color="auto"/>'
        . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="auto"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="auto"/>'
        . '</w:tblBorders></w:tblPr></w:style>';
}

/**
 * The list numbering: one bulleted list (num 1) and, for each numbered
 * run, a num of its own that starts from 1 again at every level (nums of
 * one abstract numbering share their counters unless overridden).
 *
 * @param array $doc
 * @return string
 */
function pg_note_docx_numbering($doc)
{
    pg_office_load();

    $xml = '<w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="hybridMultilevel"/>' . pg_office_docx_kind_levels('w', true) . '</w:abstractNum>'
        . '<w:abstractNum w:abstractNumId="1"><w:multiLevelType w:val="hybridMultilevel"/>' . pg_office_docx_kind_levels('w', false) . '</w:abstractNum>'
        . '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num>';

    foreach (array_keys($doc['nums']) as $at) {
        $xml .= '<w:num w:numId="' . ($at + 2) . '"><w:abstractNumId w:val="1"/>';

        for ($level = 0; $level <= 8; $level++) {
            $xml .= '<w:lvlOverride w:ilvl="' . $level . '"><w:startOverride w:val="1"/></w:lvlOverride>';
        }

        $xml .= '</w:num>';
    }

    return $xml;
}

/**
 * Writes the package.
 *
 * @param array  $doc
 * @param string $title
 * @param string $body the main part's blocks
 * @param string $path
 * @return bool
 */
function pg_note_docx_package($doc, $title, $body, $path)
{
    pg_office_load();

    $ns = 'http://schemas.openxmlformats.org/';
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    // The relationship types' prefix; the r: namespace is the same without
    // its trailing slash.
    $relationship = $ns . 'officeDocument/2006/relationships/';
    $w = 'xmlns:w="' . $ns . 'wordprocessingml/2006/main"';
    $zip = new ZipArchive();

    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return false;
    }

    $types = array();
    $kinds = pg_office_docx_picture_kinds();

    foreach (array_keys($doc['pictures']) as $part) {
        $extension = (string) pathinfo($part, PATHINFO_EXTENSION);
        $types[$extension] = '<Default Extension="' . $extension . '" ContentType="' . $kinds[$extension][0] . '"/>';
    }

    $zip->addFromString('[Content_Types].xml', $head
        . '<Types xmlns="' . $ns . 'package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>' . implode('', $types)
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
        . '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/>'
        . '<Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels', $head
        . '<Relationships xmlns="' . $ns . 'package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . $relationship . 'officeDocument" Target="word/document.xml"/>'
        . '<Relationship Id="rId2" Type="' . $ns . 'package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '</Relationships>');

    $rels = '<Relationship Id="rId1" Type="' . $relationship . 'styles" Target="styles.xml"/>'
        . '<Relationship Id="rId2" Type="' . $relationship . 'numbering" Target="numbering.xml"/>'
        . '<Relationship Id="rId3" Type="' . $relationship . 'settings" Target="settings.xml"/>';

    foreach ($doc['rels'] as $rel) {
        $rels .= '<Relationship Id="' . $rel['id'] . '" Type="' . $relationship . $rel['type'] . '" Target="' . pg_note_docx_xml($rel['target']) . '"'
            . (($rel['type'] === 'hyperlink') ? ' TargetMode="External"' : '') . '/>';
    }

    $zip->addFromString('word/_rels/document.xml.rels', $head . '<Relationships xmlns="' . $ns . 'package/2006/relationships">' . $rels . '</Relationships>');
    $zip->addFromString('word/document.xml', $head
        . '<w:document ' . $w . ' xmlns:r="' . rtrim($relationship, '/') . '" xmlns:wp="' . $ns . 'drawingml/2006/wordprocessingDrawing"'
        . ' xmlns:a="' . $ns . 'drawingml/2006/main" xmlns:pic="' . $ns . 'drawingml/2006/picture"><w:body>' . $body
        . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
        . '<w:pgMar w:top="1417" w:right="1417" w:bottom="1417" w:left="1417" w:header="708" w:footer="708" w:gutter="0"/>'
        . '</w:sectPr></w:body></w:document>');
    $zip->addFromString('word/styles.xml', $head . '<w:styles ' . $w . '>' . pg_note_docx_styles() . '</w:styles>');
    $zip->addFromString('word/numbering.xml', $head . '<w:numbering ' . $w . '>' . pg_note_docx_numbering($doc) . '</w:numbering>');
    $zip->addFromString('word/settings.xml', $head
        . '<w:settings ' . $w . '><w:defaultTabStop w:val="708"/>'
        . '<w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat>'
        . '</w:settings>');
    $zip->addFromString('docProps/core.xml', $head
        . '<cp:coreProperties xmlns:cp="' . $ns . 'package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"'
        . ' xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . pg_note_docx_xml($title) . '</dc:title>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created>'
        . '</cp:coreProperties>');

    // Pictures are compressed already: stored as they are, read from their
    // files when the archive is closed.
    foreach ($doc['pictures'] as $part => $source) {
        $zip->addFile($source, 'word/' . $part);

        if (method_exists($zip, 'setCompressionName')) {
            $zip->setCompressionName('word/' . $part, ZipArchive::CM_STORE);
        }
    }

    if (!$zip->close()) {
        @unlink($path);

        return false;
    }

    return true;
}
