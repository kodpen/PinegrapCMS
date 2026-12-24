<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The text of a document, for the site search (update_search_index.php): the
 * words of a .docx, .pptx or .xlsx package, and of the older .doc and .ppt
 * files, which are compound files holding their text one or two bytes a
 * letter. Nothing here lays a document out; the previews are office.php.
 *
 * No document is held whole. A part of a package is inflated a piece at a
 * time and of a compound file only the streams with the text are read, each
 * up to a ceiling, so a file built to unpack into gigabytes, or one whose
 * tables turn in circles, costs a bounded time and memory and gives the text
 * read so far. No XML parser is used: a part's entities are never declared,
 * looked up or fetched.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The most text the search index keeps of one document, in bytes; it stays
 * under the packet a database server of default settings accepts.
 */
define('PG_DOCUMENT_TEXT_MAX', 3 * 1024 * 1024);

/**
 * The most a package's parts may inflate to between them before reading ends,
 * the entries of a package looked at, and the longest stretch without a tag.
 */
define('PG_DOCUMENT_READ_MAX', 64 * 1024 * 1024);
define('PG_DOCUMENT_ENTRIES_MAX', 20000);
define('PG_DOCUMENT_STRETCH_MAX', 1024 * 1024);

/**
 * The largest file read for its text: a larger one is found by its name and
 * description, and one kept in object storage is not fetched for it. Then the
 * most read of one stream of a compound file, and the largest file whose text
 * is only guessed at, as that takes the whole file.
 */
define('PG_DOCUMENT_FILE_MAX', 128 * 1024 * 1024);
define('PG_DOCUMENT_STREAM_MAX', 6 * 1024 * 1024);
define('PG_DOCUMENT_GUESS_MAX', 2 * 1024 * 1024);

/**
 * Whether a document is small enough to be read for its text. Pure.
 *
 * @param int $size  in bytes
 * @param int $limit
 * @return bool
 */
function pg_document_readable_size($size, $limit = PG_DOCUMENT_FILE_MAX)
{
    return (int) $size <= $limit;
}

/**
 * Text as the search index stores it: valid UTF-8 of at most
 * PG_DOCUMENT_TEXT_MAX bytes, cut between two letters. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_document_text_cut($text)
{
    $text = mb_strcut((string) $text, 0, PG_DOCUMENT_TEXT_MAX, 'UTF-8');

    return mb_check_encoding($text, 'UTF-8') ? $text : (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8');
}

/**
 * Text read out of a document as words with one space between them. A hyphen
 * that only shows at a line's end is no part of its word. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_document_words($text)
{
    $text = str_replace(array("\xC2\xAD", "\xC2\xA0"), array('', ' '), pg_document_text_cut($text));

    return trim((string) preg_replace('/[\x00-\x20]+/', ' ', $text));
}

/**
 * What the text elements ("t") of a stretch of Office XML hold, still
 * escaped, joined as they stand. A word is kept in several runs wherever it
 * was edited, checked or formatted, so only the end of a paragraph, a table
 * cell or a workbook's string, a tab and a line break part two words. A
 * tracked deletion, a field's code and a picture's measures are no text
 * elements; the reading aid beside a Japanese string (rPh) is left out. Pure.
 *
 * @param string $xml    whole tags, each with the text up to the next one
 * @param bool   $hidden inside a reading aid, kept from one stretch to the next
 * @return string
 */
function pg_document_xml_stretch($xml, &$hidden)
{
    $text = '';

    preg_match_all('~<(/?)(?:[A-Za-z0-9_.-]++:)?+(tab|tc|t|p|si|is|br|cr|noBreakHyphen|rPh)(?=[\s/>])([^<>]*+)>([^<]*+)~', $xml, $tags, PREG_SET_ORDER);

    foreach ((array) $tags as $tag) {
        $opens = ($tag[1] === '');
        $empty = $opens && (substr($tag[3], -1) === '/');

        switch ($tag[2]) {
            case 't':
                if ($opens && !$empty && !$hidden) {
                    $text .= $tag[4];
                }
                break;

            case 'rPh':
                if (!$empty) {
                    $hidden = $opens;
                }
                break;

            case 'noBreakHyphen':
                $text .= $opens ? '-' : '';
                break;

            case 'tab':
            case 'br':
            case 'cr':
                $text .= $opens ? ' ' : '';
                break;

            default:
                $text .= (!$opens || $empty) ? ' ' : '';
        }
    }

    return $text;
}

/**
 * The words of an Office XML part. Pure.
 *
 * @param string $xml
 * @return string
 */
function pg_document_xml_text($xml)
{
    $hidden = false;

    return pg_document_words(html_entity_decode(pg_document_xml_stretch((string) $xml, $hidden), ENT_QUOTES | ENT_XML1, 'UTF-8'));
}

/**
 * The text elements of a part read from its stream, still escaped. Reading
 * ends with the stream, with a piece that cannot be inflated, or at a ceiling.
 *
 * @param resource $stream
 * @param int      $room   the bytes that may still be read, less those read here
 * @param int      $limit  the most text wanted, in bytes
 * @return string
 */
function pg_document_stream_text($stream, &$room, $limit)
{
    $text = '';
    $rest = '';
    $hidden = false;

    while (($room > 0) && (strlen($text) < $limit)) {
        $piece = @fread($stream, min(65536, $room));

        if (!is_string($piece) || ($piece === '')) {
            break;
        }

        $room -= strlen($piece);
        $rest .= $piece;

        // A tag and the text behind it are complete at the next tag.
        $cut = strrpos($rest, '<');

        if (($cut === false) || (strlen($rest) - $cut > PG_DOCUMENT_STRETCH_MAX)) {
            $cut = strlen($rest);
        }

        if ($cut > 0) {
            $text .= pg_document_xml_stretch(substr($rest, 0, $cut), $hidden);
            $rest = (string) substr($rest, $cut);
        }
    }

    return $text . pg_document_xml_stretch($rest, $hidden);
}

/**
 * The words of the parts of a package (.docx, .pptx, .xlsx) whose names match,
 * pattern by pattern and in the order of their numbers. '' when the file is
 * no package or has no such part.
 *
 * @param string   $path
 * @param string[] $patterns
 * @return string
 */
function pg_document_package_text($path, array $patterns)
{
    $zip = class_exists('ZipArchive') ? new ZipArchive() : null;

    // Read only: closing an archive without entries opened to be written, an
    // empty file among them, deletes the file. PHP before 7.4.3 has no such
    // flag; there an empty file is not opened.
    $flags = defined('ZipArchive::RDONLY') ? constant('ZipArchive::RDONLY') : 0;

    if (($zip === null) || (@filesize($path) < 23) || (@$zip->open($path, $flags) !== true)) {
        return '';
    }

    $parts = array_fill_keys(array_keys($patterns), array());
    $entries = min((int) $zip->numFiles, PG_DOCUMENT_ENTRIES_MAX);

    for ($index = 0; $index < $entries; $index++) {
        $name = (string) $zip->getNameIndex($index);

        foreach ($patterns as $key => $pattern) {
            if (preg_match($pattern, $name)) {
                $parts[$key][] = $name;
                break;
            }
        }
    }

    $text = '';
    $room = PG_DOCUMENT_READ_MAX;

    foreach ($parts as $names) {
        natsort($names);

        foreach ($names as $name) {
            $left = PG_DOCUMENT_TEXT_MAX - strlen($text);

            if (($room <= 0) || ($left <= 0)) {
                break 2;
            }

            $stream = @$zip->getStream($name);

            if (is_resource($stream)) {
                $text .= pg_document_stream_text($stream, $room, $left) . ' ';
                fclose($stream);
            }
        }
    }

    $zip->close();

    return pg_document_words(html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8'));
}

/**
 * A little-endian number of 2 or 4 bytes, null past the end of the bytes.
 * Pure.
 *
 * @param string $bytes
 * @param int    $at
 * @param int    $size
 * @return int|null
 */
function pg_document_number($bytes, $at, $size = 4)
{
    if (($at < 0) || ($at + $size > strlen($bytes))) {
        return null;
    }

    $read = unpack(($size === 2) ? 'v' : 'V', substr($bytes, $at, $size));

    return (int) $read[1];
}

/**
 * The numbers of 4 bytes a string holds. Pure.
 *
 * @param string $bytes
 * @return int[]
 */
function pg_document_numbers($bytes)
{
    $count = (int) floor(strlen($bytes) / 4);

    return $count ? array_values(unpack('V' . $count, $bytes)) : array();
}

/**
 * The bytes of a chain of sectors. A chain that leaves the table, turns back
 * on itself or runs past $limit bytes ends there.
 *
 * @param callable $read   (first sector, number of sectors) => bytes
 * @param int[]    $table  sector => the one after it
 * @param int      $sector the chain's first
 * @param int      $size   of a sector
 * @param int      $limit
 * @return string
 */
function pg_document_ole_chain($read, array $table, $sector, $size, $limit)
{
    $out = '';
    $left = count($table);

    while (isset($table[$sector]) && ($left > 0) && (strlen($out) < $limit)) {
        $first = $sector;
        $run = 1;

        // Sectors that follow each other are read in one go.
        while (($table[$sector] === $sector + 1) && isset($table[$sector + 1]) && ($run < $left) && (strlen($out) + $run * $size < $limit)) {
            $sector++;
            $run++;
        }

        $out .= $read($first, $run);
        $left -= $run;
        $sector = $table[$sector];
    }

    return substr($out, 0, $limit);
}

/**
 * The named streams of a compound file (the container of .doc, .xls and
 * .ppt), each name => at most PG_DOCUMENT_STREAM_MAX of its bytes, those it
 * does not have left out; null when the file is no compound file.
 *
 * @param resource $file open for reading
 * @param string[] $names
 * @return array|null
 */
function pg_document_ole_streams($file, array $names)
{
    $bytes = function ($at, $length) use ($file) {
        return (fseek($file, $at) === 0) ? (string) stream_get_contents($file, $length) : '';
    };

    $head = $bytes(0, 512);

    if ((strlen($head) < 512) || (substr($head, 0, 8) !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
        return null;
    }

    $stat = fstat($file);
    $all = (int) $stat['size'];
    $shift = pg_document_number($head, 0x1E, 2);

    if (!in_array($shift, array(9, 12), true) || (pg_document_number($head, 0x20, 2) !== 6) || ($all > PG_DOCUMENT_FILE_MAX)) {
        return array();
    }

    $size = 1 << $shift;
    $sectors = (int) ceil($all / $size);
    $read = function ($sector, $count) use ($bytes, $size) {
        return $bytes(($sector + 1) * $size, $count * $size);
    };

    // Where the sector table lies: 109 places in the head, more in a chain.
    // The table has a place for each sector and no more are read.
    $wanted = (int) ceil($sectors / ($size / 4));
    $places = pg_document_numbers(substr($head, 0x4C, 436));
    $next = pg_document_number($head, 0x44);

    while (($next < $sectors) && (count($places) < $wanted)) {
        $more = pg_document_numbers($read($next, 1));

        if (count($more) < $size / 4) {
            break;
        }

        $next = array_pop($more);

        foreach ($more as $place) {
            $places[] = $place;
        }
    }

    $table = array();

    foreach (array_slice($places, 0, $wanted) as $place) {
        if ($place >= $sectors) {
            continue;
        }

        foreach (pg_document_numbers($read($place, 1)) as $entry) {
            $table[] = $entry;
        }
    }

    $directory = pg_document_ole_chain($read, $table, pg_document_number($head, 0x30), $size, 4 * 1024 * 1024);
    $cutoff = pg_document_number($head, 0x38);
    $found = array();
    $root = null;
    $small = null;
    $small_table = array();
    $small_read = function ($sector, $count) use (&$small) {
        return (string) substr($small, $sector * 64, $count * 64);
    };

    for ($at = 0; $at + 128 <= strlen($directory); $at += 128) {
        $length = pg_document_number($directory, $at + 64, 2);
        $kind = ord($directory[$at + 66]);
        $start = pg_document_number($directory, $at + 116);
        $long = min(PG_DOCUMENT_STREAM_MAX, pg_document_number($directory, $at + 120));

        if (($kind === 5) && ($root === null)) {
            $root = array($start, $long);
            continue;
        }

        if (($kind !== 2) || ($length < 2) || ($length > 64)) {
            continue;
        }

        $name = mb_convert_encoding(substr($directory, $at, $length - 2), 'UTF-8', 'UTF-16LE');

        if (!in_array($name, $names, true) || isset($found[$name])) {
            continue;
        }

        if (($long >= $cutoff) || ($root === null)) {
            $found[$name] = pg_document_ole_chain($read, $table, $start, $size, $long);
            continue;
        }

        // The root's stream holds the streams under the cutoff.
        if ($small === null) {
            $small = pg_document_ole_chain($read, $table, $root[0], $size, $root[1]);
            $small_table = pg_document_numbers(pg_document_ole_chain($read, $table, pg_document_number($head, 0x3C), $size, PG_DOCUMENT_STREAM_MAX / 16));
        }

        $found[$name] = pg_document_ole_chain($small_read, $small_table, $start, 64, $long);
    }

    return $found;
}

/**
 * The words of a .doc (Word 97 to 2003): the pieces its piece table names, two
 * bytes a letter or one. null when the file is no compound file or one of an
 * older Word, which has no such table; '' when there is no text to read
 * (encrypted, cut short).
 *
 * @param resource $file open for reading
 * @return string|null
 */
function pg_document_doc_text($file)
{
    $streams = pg_document_ole_streams($file, array('WordDocument'));

    if ($streams === null) {
        return null;
    }

    $main = isset($streams['WordDocument']) ? $streams['WordDocument'] : '';
    $flags = pg_document_number($main, 0x0A, 2);

    if ($flags === null) {
        return '';
    }

    if ((pg_document_number($main, 0, 2) !== 0xA5EC) || (pg_document_number($main, 2, 2) < 0x00C1)) {
        return null;
    }

    $table = ($flags & 0x0200) ? '1Table' : '0Table';
    $from = pg_document_number($main, 0x01A2);
    $length = pg_document_number($main, 0x01A6);

    if (($flags & 0x0100) || !$length) {
        return '';
    }

    $streams = pg_document_ole_streams($file, array($table));

    if (!isset($streams[$table])) {
        return '';
    }

    $clx = (string) substr($streams[$table], $from, $length);
    $streams = null;
    $end = strlen($clx);
    $at = 0;

    // Formatting comes before the pieces.
    while (($at < $end) && ($clx[$at] === "\x01")) {
        $at += 3 + (int) pg_document_number($clx, $at + 1, 2);
    }

    if (($at >= $end) || ($clx[$at] !== "\x02")) {
        return '';
    }

    $pieces = (string) substr($clx, $at + 5, (int) pg_document_number($clx, $at + 1));
    $count = (int) floor((strlen($pieces) - 4) / 12);
    $text = '';

    for ($i = 0; ($i < $count) && (strlen($text) < PG_DOCUMENT_TEXT_MAX); $i++) {
        $letters = pg_document_number($pieces, ($i + 1) * 4) - pg_document_number($pieces, $i * 4);
        $place = pg_document_number($pieces, ($count + 1) * 4 + $i * 8 + 2);

        if ($letters <= 0) {
            continue;
        }

        $letters = min($letters, PG_DOCUMENT_TEXT_MAX);

        if ($place & 0x40000000) {
            $text .= mb_convert_encoding((string) substr($main, ($place & 0x3FFFFFFF) >> 1, $letters), 'UTF-8', 'Windows-1252');
        } else {
            $text .= mb_convert_encoding((string) substr($main, $place, $letters * 2), 'UTF-8', 'UTF-16LE');
        }
    }

    // A field's code goes and its result stays; of Word's own two hyphens one
    // always shows and one only at a line's end.
    $text = preg_replace('/\x13[^\x13-\x15]*+\x14?/', '', $text);

    return pg_document_words(str_replace(array("\x1E", "\x1F"), array('-', ''), (string) $text));
}

/**
 * The words of a .ppt (PowerPoint 97 to 2003): its text records, two bytes a
 * letter or one, in the order they stand. The slide master's ("Click to edit
 * Master title style"), the handout's and the speaker notes are not the
 * slides' text. null when the file is no compound file, '' when it is
 * encrypted.
 *
 * @param resource $file open for reading
 * @return string|null
 */
function pg_document_ppt_text($file)
{
    $streams = pg_document_ole_streams($file, array('PowerPoint Document', 'Current User'));

    if ($streams === null) {
        return null;
    }

    // What an encrypted presentation says of itself.
    if (isset($streams['Current User']) && (substr($streams['Current User'], 12, 4) === "\xDF\xC4\xD1\xF3")) {
        return '';
    }

    $stream = isset($streams['PowerPoint Document']) ? $streams['PowerPoint Document'] : '';
    $end = strlen($stream);
    $text = '';

    for ($at = 0; ($at + 8 <= $end) && (strlen($text) < PG_DOCUMENT_TEXT_MAX);) {
        $version = pg_document_number($stream, $at, 2);
        $type = pg_document_number($stream, $at + 2, 2);
        $length = pg_document_number($stream, $at + 4);
        $at += 8;

        // A container's records follow its head. Passed over whole: the
        // master, the notes, the handout, and the text lists of the first two.
        if ((($version & 0x0F) === 0x0F) && !in_array($type, array(0x03F8, 0x03F0, 0x0FC9), true)
            && !(($type === 0x0FF0) && in_array($version >> 4, array(1, 2), true))) {
            continue;
        }

        if (($type === 0x0FA0) || ($type === 0x0FA8)) {
            $text .= mb_convert_encoding((string) substr($stream, $at, min($length, PG_DOCUMENT_TEXT_MAX)), 'UTF-8', ($type === 0x0FA0) ? 'UTF-16LE' : 'ISO-8859-1') . ' ';
        }

        $at += $length;
    }

    return pg_document_words($text);
}

/**
 * The words of a .doc or .ppt by its path; null when neither reader knows the
 * file.
 *
 * @param string $path
 * @param string $type 'doc' or 'ppt'
 * @return string|null
 */
function pg_document_older_text($path, $type)
{
    $file = (is_file($path) && is_readable($path)) ? @fopen($path, 'rb') : false;

    if (!$file) {
        return null;
    }

    $text = ($type === 'ppt') ? pg_document_ppt_text($file) : pg_document_doc_text($file);
    fclose($file);

    return $text;
}
