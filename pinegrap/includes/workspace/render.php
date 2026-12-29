<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - turning stored text into what a reader sees.
 *
 * A message is stored as the author typed it, with tags as tokens. It is
 * drawn here and only here: the text is split on the tokens, every piece of
 * the author's own text is escaped before anything else happens to it, and
 * the light formatting (bold, inline code, links, line breaks) is applied to
 * the escaped text. No HTML the author wrote can reach the page, and a tag is
 * drawn with what this reader may see of the record behind it.
 *
 * Some lines make blocks of their own: a table written the way Markdown
 * writes one (a header row, a row of dashes, the rows), a checklist item
 * ("- [ ] item"), and in the running text a list ("- item", "1. item") or a
 * quote ("> line"), drawn only where it cannot change how a text written
 * before lists were drawn looks (ws_text_blocks()). Everything in a cell or
 * an item is drawn as the rest of the text is.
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

/**
 * One tag as a chip.
 *
 * @param array $ref ws_refs_resolve() entry
 * @return string
 */
function ws_chip_html($ref)
{
    $class = 'ws-chip ws-chip-' . preg_replace('/[^a-z]/', '', $ref['type']) . ($ref['known'] ? '' : ' ws-chip-muted');
    // A channel's own icon carries the mark of its kind (ws_channel_icon_badge()).
    $icon = ($ref['icon'] !== '') ? ws_icon_badged_html($ref['icon'], (string) ($ref['badge'] ?? '')) : '';
    // The name first: a narrow line cuts it with an ellipsis.
    $title_attr = ' title="' . h(implode(' · ', array_filter(array_map('strval', array($ref['label'], $ref['meta'], $ref['status'])), 'strlen'))) . '"';
    $data = ' data-ws-ref="' . h($ref['type'] . ':' . $ref['id']) . '"';

    // An agent's hexagon is named, not drawn: the panel's script puts it in
    // the icon's place (chipFace()), and the same text in a mail, a download
    // or a document keeps the icon, with no picture's address to load.
    if (!empty($ref['face']['avatar'])) {
        $data .= ' data-ws-face="' . h($ref['face']['avatar']) . '" data-ws-face-kind="' . h($ref['face']['avatar_kind'] ?? 'ai') . '"';
    }

    if ($ref['url'] !== '') {
        return '<a class="' . $class . '" href="' . h($ref['url']) . '"' . $title_attr . $data . '>' . $icon . '<span>' . h($ref['label']) . '</span></a>';
    }

    return '<span class="' . $class . '"' . $title_attr . $data . '>' . $icon . '<span>' . h($ref['label']) . '</span></span>';
}

/**
 * A message that is one record tag and nothing else, drawn as a card: the
 * record's icon and name (a link where the tag has one), its status and the
 * line the chip shows on hover. Built only from the tag as ws_refs_resolve()
 * gave it to this reader, so it shows nothing the chip does not; a tag the
 * reader may not see, a record that is gone, a form (its own card,
 * ws_form_cards_html()) and another message (its chip opens the message
 * itself, message_refs.php) stay chips in the text.
 *
 * @param string $body the message as stored
 * @param array  $refs ws_refs_resolve() output covering the body's tokens
 * @return string HTML, '' when the body is not a lone tag drawn as a card
 */
function ws_tag_card_html($body, $refs)
{
    if (!preg_match('/^\s*<#(' . ws_token_types_pattern() . '):([0-9]{1,10})>\s*$/', (string) $body, $match) || in_array($match[1], array('form', 'message'), true)) {
        return '';
    }

    $ref = $refs[$match[1] . ':' . (int) $match[2]] ?? null;

    if (!is_array($ref) || empty($ref['known']) || !empty($ref['gone'])) {
        return '';
    }

    $type = preg_replace('/[^a-z_]/', '', $ref['type']);
    // The record's icon in the kind's tile (Design examples, "Card of a kind").
    $icon = ($ref['icon'] !== '') ? '<span class="pg-icon-tile" aria-hidden="true">' . ws_icon_badged_html($ref['icon'], (string) ($ref['badge'] ?? '')) . '</span>' : '';
    $data = ' data-ws-ref="' . h($ref['type'] . ':' . $ref['id']) . '"';
    // The head holds only the icon and the name: the tag menu reads its
    // words as the record's name (chipMenus() in workspace.js).
    $head = $icon . '<span>' . h($ref['label']) . '</span>';
    $data .= ' title="' . h($ref['label']) . '"';
    $head = ($ref['url'] !== '')
        ? '<a class="ws-tag-card-head" href="' . h($ref['url']) . '"' . $data . '>' . $head . '</a>'
        : '<span class="ws-tag-card-head"' . $data . '>' . $head . '</span>';

    return '<div class="ws-tag-card ws-tag-card-' . str_replace('_', '-', $type) . ' pg-tone-blue"><div class="ws-tag-card-top">' . $head
        . (($ref['status'] !== '') ? '<span class="ws-tag-card-status">' . h($ref['status']) . '</span>' : '') . '</div>'
        . (($ref['meta'] !== '') ? '<div class="ws-tag-card-meta">' . h($ref['meta']) . '</div>' : '')
        . '</div>';
}

/**
 * One character of a web address in text already escaped with h(): no
 * space, angle bracket, quote or set-aside sign (\x01), and of the entities
 * h() writes only &amp;. So an address ends where &quot;, &#039;, &lt; or
 * &gt; starts: "https://a.test", <https://a.test>, a JSON value and
 * https://kodpen.com'da link the address alone. $exclude adds characters
 * that end it too (a regex class fragment).
 *
 * @param string $exclude
 * @return string
 */
function ws_text_address_char($exclude = '')
{
    return '(?:[^\s<>"&\x01' . $exclude . ']|&amp;)';
}

/**
 * An escaped address split into the address and the sentence's punctuation
 * after it (. , ; : ! ? and a closing bracket). A trailing &amp; goes with
 * the punctuation whole, never leaving "&amp" in the link. A closing bracket
 * that closes one opened in the address stays in it, so a page like
 * .../wiki/Mercury_(planet) keeps its last character.
 *
 * @param string $address
 * @return array  array(address, tail)
 */
function ws_text_address_split($address)
{
    $address = (string) $address;
    $tail = '';

    while (preg_match('/(?:[.,;:!?)]|&amp;)$/', $address, $match)) {
        if (($match[0] === ')') && (substr_count($address, '(') >= substr_count($address, ')'))) {
            break;
        }

        $tail = $match[0] . $tail;
        $address = substr($address, 0, strlen($address) - strlen($match[0]));
    }

    return array($address, $tail);
}

/**
 * The author's own text, escaped and lightly formatted.
 *
 * @param string $text
 * @return string
 */
function ws_format_text($text)
{
    $html = h($text);

    // Pieces already drawn are set aside, so later rules cannot reach into
    // them: code, then links, then bare addresses.
    $kept = array();
    $keep = function ($markup) use (&$kept) {
        $kept[] = $markup;

        return "\x01" . (count($kept) - 1) . "\x01";
    };

    // **bold**, _italic_, ~~struck~~, ==highlighted==. An underscore inside
    // a word (file_name_here) is not italic. A highlight opens and closes on
    // a pair of signs alone, touching its words, so "a == b", "===",
    // "== Title ==" and "=====" stay text, as stored before highlights.
    $emphasis = function ($html) {
        $html = preg_replace('/\*\*([^*\n]{1,300})\*\*/', '<strong>$1</strong>', $html);
        $html = preg_replace('/~~([^~\n]{1,300})~~/', '<del>$1</del>', $html);
        $html = preg_replace('/(?<!=)==(?=\S)([^=\n]{1,300}?)(?<=\S)==(?!=)/u', '<mark>$1</mark>', $html);

        return preg_replace('/(?<![\p{L}\p{N}_])_([^_\n]{1,300}?)_(?![\p{L}\p{N}_])/u', '<em>$1</em>', $html);
    };

    // Inline code first, so nothing inside it is read as formatting. A tag
    // (its place, ws_render_inline()) is never part of it.
    $html = preg_replace_callback('/`([^`\n\x01]{1,300})`/', function ($match) use ($keep) {
        return $keep('<code>' . $match[1] . '</code>');
    }, $html);

    // The text of a link: no "]", or square brackets in pairs
    // ([New_Image[1].mp4](address)).
    $words = '([^\]\n\x01]{1,300}|' . pg_markdown_words_nested('\x01') . ')';

    // [text](address): web and mail addresses only. Both parts are escaped
    // already, so neither can leave the attribute or the tag it lands in.
    $html = preg_replace_callback('#\[' . $words . '\]\(((?:https?://|mailto:)' . ws_text_address_char('()') . '{1,1000})\)#i', function ($match) use ($keep, $emphasis) {
        return $keep('<a href="' . $match[2] . '" target="_blank" rel="noopener noreferrer">' . $emphasis($match[1]) . '</a>');
    }, $html);

    // [text](/path): an address on this site, as an answer of the assistant
    // writes a page of the site. One slash only and no backslash, so it can
    // never be read as another host (//host, /\host).
    $html = preg_replace_callback('#\[' . $words . '\]\((/(?![/\\\\])' . ws_text_address_char('()\\\\') . '{0,1000})\)#', function ($match) use ($keep, $emphasis) {
        return $keep('<a href="' . $match[2] . '" target="_blank" rel="noopener noreferrer">' . $emphasis($match[1]) . '</a>');
    }, $html);

    // Any other [text](address) is not linked: its text alone, never the
    // marks and the address as written.
    $html = preg_replace_callback('#\[' . $words . '\]\(' . ws_text_address_char('()') . '{1,1000}\)#', function ($match) use ($keep, $emphasis) {
        return $keep($emphasis($match[1]));
    }, $html);

    // Bare web addresses.
    $html = preg_replace_callback('#\bhttps?://' . ws_text_address_char() . '{2,500}#i', function ($match) use ($keep) {
        list($url, $tail) = ws_text_address_split($match[0]);

        return $keep('<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>') . $tail;
    }, $html);

    $html = $emphasis($html);

    $html = preg_replace_callback("/\x01([0-9]+)\x01/", function ($match) use ($kept) {
        return $kept[(int) $match[1]] ?? '';
    }, $html);

    return nl2br($html, false);
}

/**
 * The opening line of a block of code, read as CommonMark reads a fence:
 * three or more backticks or tildes, then an info string whose first word
 * is the language (```, ```php, ```python title=x, ~~~, ````md). A
 * backtick fence's info string holds no backtick, so a line that only
 * starts with inline code (```x``` text) opens nothing. Returns the fence
 * mark and the info string, or null.
 *
 * @param string $line
 * @return string[]|null [mark, info]
 */
function ws_code_fence_parts($line)
{
    if (!preg_match('/^\s*(`{3,}|~{3,})[ \t]*([^\r\n]*?)\s*$/u', (string) $line, $match)) {
        return null;
    }

    if (($match[1][0] === '`') && (strpos($match[2], '`') !== false)) {
        return null;
    }

    return array($match[1], $match[2]);
}

/**
 * The opening line of a block of code: its language (the first word of the
 * info string, '' for none), or null when the line opens nothing. Words
 * after the language (```python title=x) leave it a block of code; a hesap
 * block reads them as its settings (ws_code_fence_info()).
 *
 * @param string $line
 * @return string|null
 */
function ws_code_fence_open($line)
{
    $parts = ws_code_fence_parts($line);

    if ($parts === null) {
        return null;
    }

    $words = preg_split('/[ \t]+/', $parts[1], 2);

    return mb_substr((string) $words[0], 0, 40);
}

/**
 * The settings after a block's language on its opening line (a hesap
 * block's ondalık=2 birim=₺).
 *
 * @param string $line
 * @return string
 */
function ws_code_fence_info($line)
{
    $parts = ws_code_fence_parts($line);
    $words = ($parts === null) ? array() : preg_split('/[ \t]+/', $parts[1], 2);

    return isset($words[1]) ? mb_substr(trim($words[1]), 0, 80) : '';
}

/**
 * Does this line close the block its opening line opened? A closing fence
 * is the opening one's sign alone, at least as long (``` closes ```, ````
 * and ~~~ close only their own, a longer run closes a shorter one).
 *
 * @param string $line
 * @param string $open the block's opening line
 * @return bool
 */
function ws_code_fence_close($line, $open = '```')
{
    $parts = ws_code_fence_parts($open);
    $mark = ($parts === null) ? '```' : $parts[0];

    return (bool) preg_match('/^\s*' . preg_quote($mark[0], '/') . '{' . strlen($mark) . ',}\s*$/', (string) $line);
}

/**
 * The lines of every block of code in a text, its fences included, as
 * ws_render_body() reads them: from an opening fence up to its closing one,
 * or to the end. They are kept as written, never read as a list or a quote.
 *
 * @param string[] $lines
 * @return bool[] line index => true, for the lines of a block of code only
 */
function ws_code_fence_lines($lines)
{
    $out = array();
    $open = null;

    foreach (array_values((array) $lines) as $index => $line) {
        if ($open !== null) {
            $out[$index] = true;
            $open = ws_code_fence_close($line, $open) ? null : $open;
        } elseif (ws_code_fence_open($line) !== null) {
            $out[$index] = true;
            $open = $line;
        }
    }

    return $out;
}

/**
 * A block of code as the conversation shows it: kept as written, in a box of
 * its own height that scrolls, with a button that copies it.
 *
 * @param string $code
 * @param string $language
 * @return string
 */
function ws_code_block_html($code, $language)
{
    return '<div class="ws-code">'
        . '<div class="ws-code-head"><span>' . h(($language !== '') ? $language : lang('Code')) . '</span>'
        . '<button type="button" class="ws-code-copy" data-ws-copy-code title="' . h(lang('Copy the code')) . '" aria-label="' . h(lang('Copy the code')) . '"><i class="bi bi-clipboard" aria-hidden="true"></i></button></div>'
        . '<pre><code>' . h($code) . '</code></pre>'
        . '</div>';
}

/**
 * A piece of running text as HTML: tags as chips, the rest escaped and
 * lightly formatted. The text is formatted whole, with a place for each tag,
 * so the marks around a tag (**<#product:3>**) find each other; the chips go
 * in last, so a record's name is never read as marks.
 *
 * @param string $body
 * @param array  $refs ws_refs_resolve() output covering the text's tokens
 * @return string
 */
function ws_render_inline($body, $refs)
{
    $parts = preg_split('/(<[@#](?:' . ws_token_types_pattern() . '):[0-9]{1,10}>)/', (string) $body, -1, PREG_SPLIT_DELIM_CAPTURE);
    $text = '';
    $chips = array();

    foreach ($parts as $index => $part) {
        if (($index % 2) === 1) {
            $key = preg_replace('/^<[@#]([a-z_]+):([0-9]+)>$/', '$1:$2', $part);
            // \x01 ends an address and a link's words in ws_format_text().
            // The closing sign is another one, so digits between two tags
            // are not read as a place.
            $text .= "\x01t" . count($chips) . "\x06";
            $chips[] = isset($refs[$key]) ? ws_chip_html($refs[$key]) : h($part);
        } else {
            $text .= str_replace(array("\x01", "\x06"), '', $part);
        }
    }

    return preg_replace_callback("/\x01t([0-9]+)\x06/", function ($match) use ($chips) {
        return $chips[(int) $match[1]];
    }, ws_format_text($text));
}

/**
 * The cells of one table row: the outer pipes dropped, "\|" kept as a pipe.
 *
 * @param string $line
 * @return string[]
 */
function ws_table_cells($line)
{
    $line = trim((string) $line);
    $line = preg_replace('/^\|/', '', $line);
    $line = preg_replace('/(?<!\\\\)\|$/', '', $line);

    return array_map(function ($cell) {
        return trim(str_replace('\\|', '|', $cell));
    }, preg_split('/(?<!\\\\)\|/', $line));
}

/**
 * Is this the row of dashes under a table's header? Returns each column's
 * alignment, or null.
 *
 * @param string $line
 * @return string[]|null left | center | right | ''
 */
function ws_table_alignments($line)
{
    if (!preg_match('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', (string) $line) || (strpos((string) $line, '-') === false)) {
        return null;
    }

    $out = array();

    foreach (ws_table_cells($line) as $cell) {
        $left = (substr($cell, 0, 1) === ':');
        $right = (substr($cell, -1) === ':');
        $out[] = ($left && $right) ? 'center' : ($right ? 'right' : ($left ? 'left' : ''));
    }

    return $out;
}

/**
 * One line as an item of a list or a line of a quote: "- " or "* " (a
 * bulleted item), a number from 1 to 999 and ". " (a numbered one), "> " or
 * a lone ">" (a quote). A checklist item ("- [ ] "), a rule ("* * *") and a
 * number with a leading zero ("01. ") are none of them.
 *
 * @param string $line
 * @return array|null kind (bullet | number | quote), number (0 unless
 *                    numbered), indent (white space before the mark), text
 *                    (the words after the mark)
 */
function ws_list_line($line)
{
    $line = (string) $line;

    if (preg_match('/^([ \t]*)>(?:[ \t]+(.*))?$/u', $line, $match)) {
        return array('kind' => 'quote', 'number' => 0, 'indent' => strlen($match[1]), 'text' => rtrim((string) ($match[2] ?? '')));
    }

    if (preg_match('/^[ \t]*[-*][ \t]\[[ xX]\](?:[ \t]|$)/', $line) || preg_match('/^[ \t]*([-*_])(?:[ \t]*\1){2,}[ \t]*$/', $line)) {
        return null;
    }

    if (preg_match('/^([ \t]*)[-*][ \t]+(\S.*)$/u', $line, $match)) {
        return array('kind' => 'bullet', 'number' => 0, 'indent' => strlen($match[1]), 'text' => rtrim($match[2]));
    }

    if (preg_match('/^([ \t]*)([1-9][0-9]{0,2})\.[ \t]+(\S.*)$/u', $line, $match)) {
        return array('kind' => 'number', 'number' => (int) $match[2], 'indent' => strlen($match[1]), 'text' => rtrim($match[3]));
    }

    return null;
}

/**
 * A heading of a note: "# ", "## " or "### " at the very start of a line and
 * words after it. Notes alone draw it (ws_render_body()'s $note); in a
 * message "#" stays text. "#tag", "#### x" and an indented "# x" are none.
 *
 * @param string $line
 * @return array|null level (1 to 3), text (the words after the signs)
 */
function ws_heading_line($line)
{
    if (!preg_match('/^(#{1,3})[ \t]+(\S.*)$/u', (string) $line, $match)) {
        return null;
    }

    return array('level' => strlen($match[1]), 'text' => rtrim($match[2]));
}

/**
 * A rule of a note: a line of three dashes or more and nothing else.
 *
 * @param string $line
 * @return bool
 */
function ws_rule_line($line)
{
    return (bool) preg_match('/^[ \t]*-{3,}[ \t]*$/', (string) $line);
}

/**
 * The headings and rules of a note's lines, by index; a line of code is
 * neither (ws_code_fence_lines()).
 *
 * @param string[] $lines
 * @return array line index => ws_heading_line(), or false for a rule
 */
function ws_heading_lines($lines)
{
    $out = array();
    $code = ws_code_fence_lines($lines);

    foreach ($lines as $index => $line) {
        if (isset($code[$index])) {
            continue;
        }

        $heading = ws_heading_line($line);

        if ($heading !== null) {
            $out[$index] = $heading;
        } elseif (ws_rule_line($line)) {
            $out[$index] = false;
        }
    }

    return $out;
}

/**
 * A note's heading as HTML: "#" an <h2>, "##" an <h3>, "###" an <h4>, sized
 * down by Bootstrap's classes so they sit in a note and not above the page.
 *
 * @param array $heading ws_heading_line()
 * @param array $refs
 * @return string
 */
function ws_heading_html($heading, $refs)
{
    $tag = 'h' . ($heading['level'] + 1);

    return '<' . $tag . ' class="ws-heading h' . ($heading['level'] + 3) . '">' . ws_render_inline($heading['text'], $refs) . '</' . $tag . '>';
}

/**
 * The lines of a piece of running text grouped into text, bulleted lists,
 * numbered lists and quotes.
 *
 * Texts were stored long before lists were drawn, so only a shape that
 * cannot have meant anything else becomes a list; every other shape stays
 * text, drawn as it always was. A paragraph (lines up to an empty one)
 * makes a list when, from its first item to its end, every line is an item
 * of one kind at one indent: words may lead into it ("Shopping:"), nothing
 * may follow it in the paragraph. A numbered list has two items or more,
 * numbered 1, 2, 3 and so on, so a reader always sees the numbers written
 * ("1. Lig" alone stays text). Sub-items, a line between two items or after
 * them, and lists of two kinds leave the whole paragraph as text. A quote
 * needs a line with words; ">" alone is an arrow or a prompt.
 *
 * @param array $lines each line, or null for a line that is no item and
 *                     ends a paragraph (a line of code, a checklist item)
 * @return array[] kind (text | bullet | number | quote), lines (indexes into
 *                 $lines), items (ws_list_line() of each line, lists only)
 */
function ws_text_blocks($lines)
{
    $lines = array_values((array) $lines);
    $count = count($lines);
    $out = array();

    $text = function ($index) use (&$out) {
        $last = count($out) - 1;

        if (($last >= 0) && ($out[$last]['kind'] === 'text')) {
            $out[$last]['lines'][] = $index;
        } else {
            $out[] = array('kind' => 'text', 'lines' => array($index));
        }
    };

    $i = 0;

    while ($i < $count) {
        if (($lines[$i] === null) || (trim((string) $lines[$i]) === '')) {
            $text($i);
            $i++;
            continue;
        }

        $end = $i;

        while ((($end + 1) < $count) && ($lines[$end + 1] !== null) && (trim((string) $lines[$end + 1]) !== '')) {
            $end++;
        }

        $first = null;

        for ($k = $i; ($k <= $end) && ($first === null); $k++) {
            if (ws_list_line($lines[$k]) !== null) {
                $first = $k;
            }
        }

        $items = array();

        if ($first !== null) {
            $lead = ws_list_line($lines[$first]);

            for ($k = $first; $k <= $end; $k++) {
                $item = ws_list_line($lines[$k]);

                if (($item === null) || ($item['kind'] !== $lead['kind']) || (($lead['kind'] !== 'quote') && ($item['indent'] !== $lead['indent']))) {
                    $items = array();
                    break;
                }

                if (($item['kind'] === 'number') && ($item['number'] !== count($items) + 1)) {
                    $items = array();
                    break;
                }

                $items[] = $item;
            }

            if (($lead['kind'] === 'number') && (count($items) < 2)) {
                $items = array();
            }

            if (($lead['kind'] === 'quote') && (implode('', array_column($items, 'text')) === '')) {
                $items = array();
            }
        }

        if (empty($items)) {
            $first = $end + 1;
        }

        for ($k = $i; $k < $first; $k++) {
            $text($k);
        }

        if (!empty($items)) {
            $out[] = array('kind' => $items[0]['kind'], 'lines' => range($first, $end), 'items' => $items);
        }

        $i = $end + 1;
    }

    return $out;
}

/**
 * The words of each line ws_text_blocks() puts in a list or a quote, by the
 * line's index: a reader is shown an item's words alone, so a sum in
 * "- 10 - 4 =" is 10 - 4 (ws_calc_plain()).
 *
 * @param array $lines as ws_text_blocks() takes them
 * @return string[] line index => the item's words
 */
function ws_text_block_items($lines)
{
    $out = array();

    foreach (ws_text_blocks($lines) as $block) {
        foreach (($block['kind'] !== 'text') ? $block['lines'] : array() as $at => $index) {
            $out[$index] = $block['items'][$at]['text'];
        }
    }

    return $out;
}

/**
 * Running text as HTML with its lists and quotes (ws_text_blocks()) drawn
 * as <ul class="ws-list">, <ol class="ws-list"> and
 * <blockquote class="ws-quote">. Every word is the author's, drawn by the
 * callbacks, which escape it first. A line break stands between two items
 * and two pieces: nothing on screen, but a reader of the words alone
 * (strip_tags(), ws_html_blocks_text()) keeps them apart.
 *
 * @param string   $text
 * @param callable $run    function (string $text): string, a run of text
 * @param callable $inline function (string $text): string, an item, or the
 *                         lines of a quote
 * @param bool[]   $breaks line index => true for lines that are no item and
 *                         end a paragraph (ws_code_fence_lines())
 * @return string
 */
function ws_text_blocks_html($text, $run, $inline, $breaks = array())
{
    $lines = preg_split('/\r\n|\r|\n/', (string) $text);
    $grouped = $lines;

    foreach (array_keys($breaks) as $index) {
        $grouped[$index] = null;
    }

    $pieces = array();

    foreach (ws_text_blocks($grouped) as $block) {
        if ($block['kind'] === 'text') {
            $pieces[] = $run(implode("\n", array_map(function ($index) use ($lines) {
                return $lines[$index];
            }, $block['lines'])));
            continue;
        }

        $words = array_column($block['items'], 'text');

        if ($block['kind'] === 'quote') {
            $pieces[] = '<blockquote class="ws-quote">' . $inline(trim(implode("\n", $words), "\n")) . '</blockquote>';
            continue;
        }

        $tag = ($block['kind'] === 'number') ? 'ol' : 'ul';

        $pieces[] = '<' . $tag . ' class="ws-list">' . implode("\n", array_map(function ($item) use ($inline) {
            return '<li>' . $inline($item) . '</li>';
        }, $words)) . '</' . $tag . '>';
    }

    return implode("\n", array_filter($pieces, function ($piece) {
        return $piece !== '';
    }));
}

/**
 * The lists and quotes ws_text_blocks_html() drew, back as the lines a plain
 * text writes them as ("- item", "1. item", "> line"); everything else as
 * it was. A numbered list always runs 1, 2, 3 as written.
 *
 * @param string $html
 * @return string
 */
function ws_html_blocks_text($html)
{
    // \x03 marks where a block starts and ends; marks that meet, with the
    // line break ws_text_blocks_html() puts between pieces, are one break.
    $html = preg_replace_callback('#<(ul|ol) class="ws-list">(.*?)</\1>#s', function ($list) {
        $items = array();

        if (preg_match_all('#<li>(.*?)</li>#s', $list[2], $found)) {
            foreach ($found[1] as $index => $item) {
                $items[] = (($list[1] === 'ol') ? ($index + 1) . '. ' : '- ') . $item;
            }
        }

        return "\x03" . implode("\n", $items) . "\x03";
    }, (string) $html);

    $html = preg_replace_callback('#<blockquote class="ws-quote">(.*?)</blockquote>#s', function ($quote) {
        return "\x03" . implode("\n", array_map(function ($line) {
            return rtrim('> ' . $line);
        }, preg_split('#<br\s*/?>\n?#', $quote[1]))) . "\x03";
    }, $html);

    return preg_replace("/(?:\n?\x03\n?)+/", "\n", $html);
}

/**
 * Running text as HTML: what ws_render_inline() draws, with the result of
 * every line that ends with "=" after it (includes/workspace/calc.php).
 *
 * @param string $text
 * @param array  $refs
 * @return string
 */
function ws_render_text($text, $refs)
{
    if (!function_exists('ws_calc_inline') || (strpos((string) $text, '=') === false)) {
        return ws_render_inline($text, $refs);
    }

    $results = array();
    $lines = preg_split('/\r\n|\r|\n/', (string) $text);

    foreach ($lines as $index => $line) {
        $inline = ws_calc_inline($line);

        if ($inline !== null) {
            $results[] = $inline;
            $lines[$index] = $line . "\x02" . (count($results) - 1) . "\x02";
        }
    }

    $html = ws_render_inline(implode("\n", $lines), $refs);

    if (empty($results)) {
        return $html;
    }

    return preg_replace_callback('/\x02([0-9]+)\x02/', function ($match) use ($results) {
        return isset($results[(int) $match[1]]) ? ws_calc_inline_html($results[(int) $match[1]]) : '';
    }, $html);
}

/**
 * What a checklist item of a channel message shows about its task: the
 * task's tag when one was made of the item, else the button that makes one
 * for a reader who may (task_work.php, ws_checklist_item_task()).
 *
 * @param int        $item       the item's number in the list
 * @param array      $refs       ws_refs_resolve() output, the task's tag among them
 * @param array|null $item_tasks tasks (item => task id), make (bool); html
 *                               (item => a tag drawn as given) and pill (the
 *                               button in words) for a task's own list
 * @return string
 */
function ws_check_task_html($item, $refs, $item_tasks)
{
    if (!is_array($item_tasks)) {
        return '';
    }

    // A task's own list: the sub-task's tag drawn by subtasks.php.
    if (isset($item_tasks['html'][$item])) {
        return '<span class="ws-check-task">' . $item_tasks['html'][$item] . '</span>';
    }

    $task_id = (int) ($item_tasks['tasks'][$item] ?? 0);

    if ($task_id > 0) {
        return isset($refs['task:' . $task_id]) ? '<span class="ws-check-task">' . ws_chip_html($refs['task:' . $task_id]) . '</span>' : '';
    }

    if (empty($item_tasks['make'])) {
        return '';
    }

    $label = lang('Make a task');

    // In the task drawer the button says it in words, as a small pill; a
    // screen that cannot point, or a phone, shows "⋯" in its place, opening a
    // menu with the same "Make a task" (workspace_task_read.js).
    if (!empty($item_tasks['pill'])) {
        $more = lang('Item actions');

        return '<button type="button" class="ws-check-make ws-check-make-pill" data-ws-item-task="' . (int) $item . '">' . h($label) . '</button>'
            . '<button type="button" class="pg-icon-button ws-check-more" data-ws-item-more="' . (int) $item . '" title="' . h($more) . '" aria-label="' . h($more) . '"'
            . ' aria-haspopup="dialog" aria-expanded="false"><i class="bi bi-three-dots" aria-hidden="true"></i></button>';
    }

    return '<button type="button" class="ws-check-make" data-ws-item-task="' . (int) $item . '" title="' . h($label) . '" aria-label="' . h($label) . '">'
        . '<i class="bi bi-check2-square" aria-hidden="true"></i></button>';
}

/**
 * A stored text as HTML for this reader.
 *
 * @param string     $body
 * @param array      $refs      ws_refs_resolve() output covering the text's tokens
 * @param array|null $checks    ws_checks_map() entry for this message: who ticked which item
 * @param bool       $can_check the reader may tick the checklist items
 * @param array|null $calc      for a piece of a longer text (a note's block):
 *                              seed, the names its hesap blocks inherit, and
 *                              all, the names its tables may use
 * @param array|null $item_tasks for a channel message's checklist: tasks (item
 *                              => task id, its tag drawn beside the item; the
 *                              id's task:N must be in $refs) and make (the
 *                              reader may make a task of an item without one)
 * @param bool       $note      the text is a note's: "# " to "### " lines are
 *                              headings and a "---" line a rule (ws_heading_line(),
 *                              ws_rule_line()); a message keeps them as text
 * @return string
 */
function ws_render_body($body, $refs, $checks = null, $can_check = false, $calc = null, $item_tasks = null, $note = false)
{
    $body = (string) $body;

    // A submitted form tagged in the text gets its card under it, for a
    // reader who may open it (includes/workspace/watch.php).
    $cards = function_exists('ws_form_cards_html') ? ws_form_cards_html($body, $refs) : '';

    // In a note, a line linking only to a file of this site is drawn as the
    // file (includes/workspace/note_media.php), by line number.
    $media = ($note && function_exists('ws_note_media_blocks') && preg_match('/^[ \t]*\[(?:[^\]\n]+|' . pg_markdown_words_nested() . ')\]\(https?:\/\/\S+\)[ \t]*$/m', $body))
        ? ws_note_media_blocks(preg_split('/\r\n|\r|\n/', $body))
        : array();

    // Running text only - nearly every message - is drawn in one piece,
    // unless it holds a list or a quote (ws_text_blocks()), or is a note
    // with a heading, a rule or a file drawn as itself.
    if (empty($media) && !preg_match('/^\s*(\||[-*]\s\[[ xX]\]\s|```|~~~|:::\s)/m', $body) && !($note && preg_match('/^(#{1,3}[ \t]+\S|[ \t]*-{3,}[ \t]*$)/m', $body))) {
        $listed = false;

        if (preg_match('/^[ \t]*([-*][ \t]+\S|[1-9][0-9]{0,2}\.[ \t]+\S|>)/m', $body)) {
            foreach (ws_text_blocks(preg_split('/\r\n|\r|\n/', $body)) as $block) {
                $listed = $listed || ($block['kind'] !== 'text');
            }
        }

        if (!$listed) {
            return ws_render_text($body, $refs) . $cards;
        }
    }

    $lines = preg_split('/\r\n|\r|\n/', $body);
    $count = count($lines);
    $html = '';
    $text = array();
    $item = 0;

    // The names the hesap blocks give: each block knows those of the blocks
    // above it, a table those of them all (includes/workspace/calc.php).
    $scope = array('seeds' => array(), 'all' => array());

    if (function_exists('ws_calc_body_scope') && (($calc !== null) || (strpos($body, '```') !== false) || (strpos($body, '~~~') !== false))) {
        $scope = ws_calc_body_scope($lines, (array) ($calc['seed'] ?? array()));

        if (isset($calc['all']) && is_array($calc['all'])) {
            $scope['all'] = array_merge($scope['all'], $calc['all']);
        }
    }
    $row_pattern = '/^\s*\|.*\|\s*$/';
    $check_pattern = '/^\s*[-*]\s\[( |x|X)\]\s+(.+)$/u';

    // The running text between two blocks, its lists and quotes drawn as
    // such; a text without them is one piece, as before.
    $flush = function () use (&$text, &$html, $refs) {
        $chunk = trim(implode("\n", $text), "\n");
        $text = array();

        if (trim($chunk) === '') {
            return;
        }

        $html .= ws_text_blocks_html($chunk, function ($run) use ($refs) {
            $run = trim($run, "\n");

            return (trim($run) !== '') ? '<div class="ws-text">' . ws_render_text($run, $refs) . '</div>' : '';
        }, function ($words) use ($refs) {
            return ws_render_text($words, $refs);
        });
    };

    // A title right above a block ("::: Title", includes/workspace/blocks.php)
    // is drawn as its caption.
    $title = '';
    $titled = function ($block) use (&$title) {
        if ($title === '') {
            return $block;
        }

        $out = '<div class="ws-block-titled"><div class="ws-block-title"><i class="bi bi-bookmark" aria-hidden="true"></i><span>' . h($title) . '</span></div>' . $block . '</div>';
        $title = '';

        return $out;
    };

    for ($i = 0; $i < $count; $i++) {
        $line = $lines[$i];

        if (function_exists('ws_block_title_line') && (($heading = ws_block_title_line($line)) !== null) && ws_block_starts($lines, $i + 1)) {
            $flush();
            $title = $heading;
            continue;
        }

        // A block of code: every line up to the closing fence, as written.
        $language = ws_code_fence_open($line);

        if ($language !== null) {
            $flush();

            $code = array();
            $j = $i + 1;

            while (($j < $count) && !ws_code_fence_close($lines[$j], $line)) {
                $code[] = $lines[$j];
                $j++;
            }

            // A hesap block is worked out, not shown as code.
            $html .= $titled((function_exists('ws_calc_block_language') && ws_calc_block_language($language))
                ? ws_calc_block_html($code, $scope['seeds'][$i] ?? array(), ws_code_fence_info($line))
                : ws_code_block_html(implode("\n", $code), $language));
            $i = $j;
            continue;
        }

        // A note's heading or rule stands between two pieces of text.
        if ($note && (($heading = ws_heading_line($line)) !== null)) {
            $flush();
            $html .= ws_heading_html($heading, $refs);
            continue;
        }

        if (isset($media[$i])) {
            $flush();
            $html .= $media[$i];
            continue;
        }

        if ($note && ws_rule_line($line)) {
            $flush();
            $html .= '<hr class="ws-rule">';
            continue;
        }

        $alignments = (($i + 1) < $count) ? ws_table_alignments($lines[$i + 1]) : null;

        // A table: its header, the row of dashes, then every row that follows.
        if (preg_match($row_pattern, $line) && ($alignments !== null)) {
            $flush();

            $header = ws_table_cells($line);
            $columns = min(12, max(count($header), count($alignments)));
            $grid_rows = array($header);
            $j = $i + 2;

            while (($j < $count) && preg_match($row_pattern, $lines[$j]) && (count($grid_rows) <= 200)) {
                $grid_rows[] = ws_table_cells($lines[$j]);
                $j++;
            }

            // Cells starting with = are formulas, worked out here
            // (includes/workspace/calc.php); their column reads from the right.
            $grid = (function_exists('ws_calc_has_formula') && ws_calc_has_formula($grid_rows)) ? ws_calc_grid($grid_rows, $scope['all']) : null;

            // A table that uses a name keeps its cells, so that it follows
            // the figures a reader tries in the blocks (ws_calc_live()).
            $live = false;

            foreach (($grid !== null) ? $grid : array() as $grid_row) {
                foreach ($grid_row as $grid_cell) {
                    $live = $live || !empty($grid_cell['named']);
                }
            }

            $align = function ($column, $formula = false) use ($alignments) {
                $side = $alignments[$column] ?? '';

                if (($side === '') && $formula) {
                    $side = 'right';
                }

                return ($side !== '') ? ' class="text-' . (($side === 'right') ? 'end' : (($side === 'center') ? 'center' : 'start')) . '"' : '';
            };

            $cell_html = function ($row, $column) use ($grid, $grid_rows, $refs, $live) {
                if (($grid !== null) && !empty($grid[$row][$column]['formula'])) {
                    return ws_calc_cell_html($grid[$row][$column], $live ? $row . ':' . $column : '');
                }

                return ws_render_inline($grid_rows[$row][$column] ?? '', $refs);
            };

            $live_data = $live ? json_encode($grid_rows, JSON_UNESCAPED_UNICODE) : false;
            $table = '<div class="ws-table-wrap"><table class="table table-sm ws-table' . (($grid !== null) ? ' ws-table-calc' : '') . '"'
                . (is_string($live_data) ? ' data-ws-calc-grid="' . h($live_data) . '"' : '') . '><thead><tr>';

            for ($column = 0; $column < $columns; $column++) {
                $table .= '<th' . $align($column, !empty($grid[0][$column]['formula'])) . '>' . $cell_html(0, $column) . '</th>';
            }

            $table .= '</tr></thead><tbody>';

            for ($row = 1; $row < count($grid_rows); $row++) {
                $table .= '<tr>';

                for ($column = 0; $column < $columns; $column++) {
                    $table .= '<td' . $align($column, !empty($grid[$row][$column]['formula'])) . '>' . $cell_html($row, $column) . '</td>';
                }

                $table .= '</tr>';
            }

            $html .= $titled($table . '</tbody></table></div>');
            $i = $j - 1;
            continue;
        }

        // A checklist: consecutive items make one list. The tick someone gave
        // an item since overrides how it was written.
        if (preg_match($check_pattern, $line)) {
            $flush();
            $list = '';

            while (($i < $count) && preg_match($check_pattern, $lines[$i], $match)) {
                $state = $checks[$item] ?? null;
                $checked = ($state !== null) ? $state['checked'] : ($match[1] !== ' ');
                // An item that follows a sub-task takes no press and names it.
                $locked = !empty($state['locked']);
                // A shared checklist's page passes the tick alone, without who.
                $who = (($state !== null) && !$locked && isset($state['name'])) ? '<span class="ws-check-who">' . h($state['name'] . ' · ' . $state['at']) . '</span>' : '';

                $list .= '<li class="ws-check' . ($checked ? ' ws-checked' : '') . ($locked ? ' is-followed' : '') . '"' . ($locked ? ' title="' . h($state['title'] ?? '') . '"' : '') . '><label>'
                    . '<input type="checkbox" class="check" data-ws-check="' . $item . '"' . ($checked ? ' checked' : '') . (($can_check && !$locked) ? ' data-ws-item-mark="' . ws_checklist_mark($match[2]) . '"' : ' disabled') . '>'
                    . '<span class="ws-check-text">' . ws_render_inline(trim($match[2]), $refs) . '</span></label>' . $who
                    . ws_check_task_html($item, $refs, $item_tasks) . '</li>';

                $item++;
                $i++;
            }

            $i--;
            $html .= $titled('<ul class="ws-checklist">' . $list . '</ul>');
            continue;
        }

        $text[] = $line;
    }

    $flush();

    return $html . $cards;
}

/**
 * A stored text as plain words, tags spelled out, for what an assistant or
 * the API reads (text), an excerpt or an e-mail line. Running text folds
 * into one line; a list or a quote the screen draws (ws_text_blocks()) keeps
 * an item or a quoted line a line, with the number its author wrote
 * ("- item", "1. item", "> line"). A text without one is one line, as
 * before. In a note a heading is a line of its own, without its signs, and a
 * rule is none. Where the words are stored or must stay on one line, use
 * ws_plain_line().
 *
 * A text read by others than its writer (a discussion's title, a webhook's
 * or a flow's text) asks for $neutral: every # tag reads as a word of its
 * kind (ws_tag_neutral_label()), never named by the writer's rights, while
 * @ tags resolve as before (they read the same to everyone).
 *
 * @param array      $viewer
 * @param string     $body
 * @param array|null $refs    resolved already, to spare the queries
 * @param bool       $note    the text is a note's (ws_render_body())
 * @param bool       $neutral # tags read as their kind's word
 * @return string
 */
function ws_plain_text($viewer, $body, $refs = null, $note = false, $neutral = false)
{
    // A formula reads as what it comes to, with the formula beside it.
    if (function_exists('ws_calc_plain')) {
        $body = ws_calc_plain($body);
    }

    if ($neutral) {
        $tokens = ws_tokens($body);

        if ($refs === null) {
            $people = array_values(array_filter($tokens, function ($token) {
                return $token['sigil'] === '@';
            }));
            $refs = $people ? ws_refs_resolve($viewer, $people) : array();
        }

        $refs = ws_plain_refs_neutral($tokens) + (array) $refs;
    } elseif ($refs === null) {
        $refs = ws_refs_resolve($viewer, ws_tokens($body));
    }

    // A checklist reads as boxes, a table without its row of dashes, code
    // without its fences, a link as its words.
    $plain = function ($text) use ($refs) {
        $text = preg_replace_callback('/<[@#](' . ws_token_types_pattern() . '):([0-9]{1,10})>/', function ($match) use ($refs) {
            $key = $match[1] . ':' . $match[2];

            // A message pointed at reads with who wrote it and its words
            // (ws_message_ref()).
            return isset($refs[$key]) ? (string) ($refs[$key]['plain'] ?? $refs[$key]['label']) : '';
        }, (string) $text);

        $text = preg_replace('/^\s*[-*]\s\[ \]\s+/mu', '☐ ', $text);
        $text = preg_replace('/^\s*[-*]\s\[[xX]\]\s+/mu', '☑ ', $text);
        $text = preg_replace('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/m', '', $text);
        $text = preg_replace('/^\s*(?:```|~~~).*$/m', '', $text);
        $text = preg_replace('/^\s*:::\s+(.+)$/mu', '$1:', $text);
        // A link reads as its text, whatever its address (ws_format_text()).
        $text = preg_replace('#\[([^\]\n]{1,300}|' . pg_markdown_words_nested() . ')\]\([^\s()<>"]{1,1000}\)#', '$1', $text);
        $text = preg_replace('/(?<![\p{L}\p{N}_])_([^_\n]{1,300}?)_(?![\p{L}\p{N}_])/u', '$1', $text);
        // A highlight only as a pair (ws_format_text()): "a == b" keeps its signs.
        $text = preg_replace('/(?<!=)==(?=\S)([^=\n]{1,300}?)(?<=\S)==(?!=)/u', '$1', $text);

        return trim(preg_replace('/\s+/u', ' ', str_replace(array('**', '`', '~~'), '', $text)));
    };

    // Lists are found in the text as written, before any mark comes off, so
    // "**- x**" stays words. The lines the screen draws as other blocks
    // (code, checklists, tables, titles) are no items and end a paragraph.
    $lines = preg_split('/\r\n|\r|\n/', (string) $body);
    $grouped = $lines;

    foreach ($lines as $index => $line) {
        if (preg_match('/^\s*(\||[-*]\s\[[ xX]\]\s|:::\s)/', $line)) {
            $grouped[$index] = null;
        }
    }

    foreach (array_keys(ws_code_fence_lines($lines)) as $index) {
        $grouped[$index] = null;
    }

    // A table the screen draws (a row, the row of dashes, then its rows)
    // reads row by row once the text folds into one line: the outer pipes
    // dropped, the cells joined by " · ", each row after the first led by
    // "/ ". Lines inside code stay as written.
    $words_lines = $lines;
    $fenced = ws_code_fence_lines($lines);
    $row_pattern = '/^\s*\|.*\|\s*$/';
    $count = count($lines);

    for ($i = 0; $i < $count; $i++) {
        if (isset($fenced[$i]) || !preg_match($row_pattern, $lines[$i]) || (($i + 1) >= $count) || isset($fenced[$i + 1]) || (ws_table_alignments($lines[$i + 1]) === null)) {
            continue;
        }

        $j = $i;

        while (($j < $count) && !isset($fenced[$j]) && (($j === $i + 1) || preg_match($row_pattern, $lines[$j]))) {
            if ($j !== $i + 1) {
                $cells = array_filter(ws_table_cells($lines[$j]), 'strlen');
                $words_lines[$j] = ($cells ? (($j === $i) ? '' : '/ ') . implode(' · ', $cells) : '');
            }

            $j++;
        }

        $i = $j - 1;
    }

    $headings = $note ? ws_heading_lines($lines) : array();

    foreach (array_keys($headings) as $index) {
        $grouped[$index] = null;
    }

    $out = array();

    foreach (ws_text_blocks($grouped) as $block) {
        if ($block['kind'] === 'text') {
            // A heading or a rule ends the running text before it.
            $run = array();

            foreach ($block['lines'] as $index) {
                if (!isset($headings[$index])) {
                    $run[] = $words_lines[$index];
                    continue;
                }

                $out[] = $plain(implode("\n", $run));
                $out[] = ($headings[$index] !== false) ? $plain($headings[$index]['text']) : '';
                $run = array();
            }

            $out[] = $plain(implode("\n", $run));
            continue;
        }

        foreach ($block['items'] as $item) {
            $words = $plain($item['text']);

            if ($words !== '') {
                $out[] = (($item['kind'] === 'number') ? $item['number'] . '. ' : (($item['kind'] === 'quote') ? '> ' : '- ')) . $words;
            }
        }
    }

    return implode("\n", array_filter($out, 'strlen'));
}

/**
 * The plain words on one line (a list reads "- a - b"), for a body that is
 * stored, a banner or an excerpt.
 *
 * @param array      $viewer
 * @param string     $body
 * @param array|null $refs
 * @param bool       $note    the text is a note's (ws_plain_text())
 * @param bool       $neutral # tags read as their kind's word (ws_plain_text())
 * @return string
 */
function ws_plain_line($viewer, $body, $refs = null, $note = false, $neutral = false)
{
    return trim(preg_replace('/\s+/u', ' ', ws_plain_text($viewer, $body, $refs, $note, $neutral)));
}

/**
 * A # tag as a word of its kind, for a text read by others than its writer:
 * "a channel", "a page", "an order", never the record's name, which may be
 * private to the writer (a private channel, a page, a contact). A message
 * tag reads as its number (ws_message_ref_label()). Pure.
 *
 * @param string $type a tag type (ws_tag_type_keys())
 * @param int    $id
 * @return string
 */
function ws_tag_neutral_label($type, $id)
{
    switch ((string) $type) {
        case 'message':
            return ws_message_ref_label((int) $id);
        case 'channel':
            return lang('a channel');
        case 'task':
            return lang('a task');
        case 'plan':
            return lang('a plan item');
        case 'page':
            return lang('a page');
        case 'file':
            return lang('a file');
        case 'order':
            return lang('an order');
        case 'product':
            return lang('a product');
        case 'product_group':
            return lang('a product group');
        case 'offer':
            return lang('an offer');
        case 'cart_quote':
            return lang('a cart quote');
        // "a person" is taken by the price unit ("per person").
        case 'contact':
            return lang('a contact');
        case 'user_account':
            return lang('a user');
        case 'erp_account':
            return lang('an account');
        case 'invoice':
            return lang('an invoice');
        case 'waybill':
            return lang('a delivery note');
        case 'label':
            return lang('a shipping label');
        case 'receipt':
            return lang('a cash receipt');
        case 'edoc':
            return lang('an incoming e-invoice');
        case 'erp_quote':
            return lang('a sales quote');
        case 'form':
            return lang('a form');
        case 'calendar_event':
            return lang('a calendar event');
        case 'booking':
            return lang('a booking');
    }

    return lang('a record');
}

/**
 * Resolved tags for ws_plain_text() that read every # tag as its kind's
 * word (ws_tag_neutral_label()); an @ tag is left out, to be resolved. Pure.
 *
 * @param array[] $tokens ws_tokens() rows
 * @return array "type:id" => type, id, label, plain
 */
function ws_plain_refs_neutral($tokens)
{
    $out = array();

    foreach ((array) $tokens as $token) {
        if ((string) ($token['sigil'] ?? '') !== '#') {
            continue;
        }

        $label = ws_tag_neutral_label((string) $token['type'], (int) $token['id']);
        $out[$token['type'] . ':' . (int) $token['id']] = array('type' => (string) $token['type'], 'id' => (int) $token['id'], 'label' => $label, 'plain' => $label);
    }

    return $out;
}

/**
 * Resolved tags for ws_plain_text() that keep every # tag as the tag itself,
 * for a line stored for other readers (a poll's result): a # tag (a record,
 * a task, a plan item, a channel, a message) resolves by its reader's rights,
 * so the stored line keeps it and each reader's view draws it. An @ tag
 * (a person, a department, an application) is left out, to be resolved:
 * it reads the same to everyone, and kept as a tag it would mention again.
 * Pure.
 *
 * @param array[] $tokens ws_tokens() rows
 * @return array "type:id" => type, id, label, plain (the tag as written)
 */
function ws_plain_refs_kept_as_tags($tokens)
{
    $out = array();

    foreach ((array) $tokens as $token) {
        if ((string) ($token['sigil'] ?? '') !== '#') {
            continue;
        }

        $tag = '<#' . $token['type'] . ':' . (int) $token['id'] . '>';
        $out[$token['type'] . ':' . (int) $token['id']] = array('type' => (string) $token['type'], 'id' => (int) $token['id'], 'label' => $tag, 'plain' => $tag);
    }

    return $out;
}

/**
 * The plain words on one line, cut to a length.
 *
 * @param array  $viewer
 * @param string $body
 * @param int    $length
 * @param bool   $neutral # tags read as their kind's word (ws_plain_text())
 * @return string
 */
function ws_plain_excerpt($viewer, $body, $length = 120, $neutral = false)
{
    $text = ws_plain_line($viewer, $body, null, false, $neutral);

    if (mb_strlen($text) > $length) {
        $text = rtrim(mb_substr($text, 0, $length - 1)) . '…';
    }

    return $text;
}

/**
 * A moment as the lists say it: the time today, "yesterday", the date after,
 * in the site's date order and clock.
 *
 * @param int $timestamp
 * @return string
 */
function ws_time_label($timestamp)
{
    $timestamp = (int) $timestamp;

    if ($timestamp <= 0) {
        return '';
    }

    $today = date('Y-m-d');
    $day = date('Y-m-d', $timestamp);

    if ($day === $today) {
        return pg_short_time_text($timestamp, 'time');
    }

    if ($day === date('Y-m-d', strtotime('-1 day'))) {
        return lang('Yesterday') . ' ' . pg_short_time_text($timestamp, 'time');
    }

    if (date('Y', $timestamp) === date('Y')) {
        return pg_short_time_text($timestamp, 'day_and_time');
    }

    return pg_short_time_text($timestamp, 'date');
}

/**
 * A day as the planning screens say it, in the site's date order: "Fri 26.09"
 * or "Fri 09/26", with the year "Fri 26.09.2025" or "Fri 09/26/2025".
 *
 * @param string $date      Y-m-d
 * @param bool   $with_year
 * @return string
 */
function ws_day_label($date, $with_year = false)
{
    $timestamp = strtotime((string) $date);

    if ($timestamp === false) {
        return '';
    }

    $names = ws_weekday_short_names();

    return $names[(int) date('N', $timestamp)] . ' ' . pg_short_time_text($timestamp, $with_year ? 'date' : 'day');
}

/**
 * A day for a line that may be read in another year than the day's: the year
 * is written when it is not the one of $now. "Fri 26.09" alone reads as this
 * year's day.
 *
 * @param string   $date Y-m-d
 * @param int|null $now  null for this moment
 * @return string
 */
function ws_day_label_told($date, $now = null)
{
    return ws_day_label($date, substr((string) $date, 0, 4) !== date('Y', ($now === null) ? time() : (int) $now));
}

/**
 * A day with its month in words, in the site's date order and the reader's
 * language: "Fri 8 Jan 2027", "Fri Jan 8 2027". The answer to a date somebody
 * typed: in digits it would be as unclear as what was typed.
 *
 * @param string $date Y-m-d
 * @return string
 */
function ws_day_words($date)
{
    $timestamp = strtotime((string) $date);

    if ($timestamp === false) {
        return '';
    }

    $names = array_combine(array('Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'), ws_weekday_short_names());

    return strtr(date(pg_date_pattern('short'), $timestamp), $names + pg_short_month_names());
}

/**
 * Short weekday names, Monday = 1.
 *
 * @return array
 */
function ws_weekday_short_names()
{
    return array(
        1 => lang('Mon'),
        2 => lang('Tue'),
        3 => lang('Wed'),
        4 => lang('Thu'),
        5 => lang('Fri'),
        6 => lang('Sat'),
        7 => lang('Sun'),
    );
}
