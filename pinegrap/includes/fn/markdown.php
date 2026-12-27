<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Markdown reader of the designer's Markdown component: the text the
 * operator writes as Markdown in, the HTML a page shows out. The browser
 * draws the same markup with assets/js/pg_markdown.js (window.PGMarkdown,
 * the part 'markdown'); tests/markdown_test.php holds the two equal.
 *
 * Every piece of the author's text is escaped before it is marked up, so no
 * HTML the author wrote reaches the page. A link keeps an http, https,
 * mailto or tel address, or one on this site; a picture an http or https
 * one, or one on this site; anything else is drawn as its words.
 *
 * Blocks: # headings (six levels), paragraphs with hard breaks (two spaces
 * or a backslash at the end of a line), - * + and 1. lists (nested by
 * indenting), > quotes, ``` and ~~~ fenced code, rules (--- *** ___) and
 * tables (a header row, a row of dashes with : for alignment, the rows).
 * Inline: **bold** __bold__, *italic* _italic_, ~~struck~~, `code`,
 * [links](address "title"), ![pictures](address "title"), <addresses> and
 * backslash escapes.
 *
 * Memory: docs/memory/designer/markdown-component.md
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
 * The text escaped for HTML, quotes included.
 *
 * @param string $text
 * @return string
 */
function pg_markdown_esc($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * The address a link or a picture may keep, or false.
 *
 * Browsers drop spaces and control characters inside an address
 * ("java\tscript:"), so they go before the scheme is read; angle brackets
 * around it go too. A scheme must be
 * one of the safe ones; an address with a colon before its first slash,
 * question mark or hash that names no scheme is refused too.
 *
 * @param string $url
 * @param bool $picture true for a picture: http and https only
 * @return string|false
 */
function pg_markdown_safe_url($url, $picture)
{
    $url = preg_replace('/[\x00-\x20\x7F]+/', '', (string) $url);

    // An address may be written in angle brackets: [words](<address>).
    if (preg_match('/^<([^<>]*)>$/', $url, $m)) {
        $url = $m[1];
    }

    if ($url === '' || $url === null) {
        return false;
    }

    $allowed = $picture ? array('http', 'https') : array('http', 'https', 'mailto', 'tel');

    if (preg_match('/^([A-Za-z][A-Za-z0-9+.\-]*):/', $url, $m)) {
        return in_array(strtolower($m[1]), $allowed, true) ? $url : false;
    }

    $head = preg_split('/[\/?#]/', $url, 2);

    return (strpos($head[0], ':') === false) ? $url : false;
}

/**
 * The width of a line's leading spaces, a tab counted as four.
 *
 * @param string $line
 * @return int
 */
function pg_markdown_indent($line)
{
    $width = 0;
    $length = strlen($line);

    for ($i = 0; $i < $length; $i++) {
        if ($line[$i] === ' ') {
            $width++;
        } elseif ($line[$i] === "\t") {
            $width += 4;
        } else {
            break;
        }
    }

    return $width;
}

/**
 * The line with up to $width columns of leading spaces taken off.
 *
 * @param string $line
 * @param int $width
 * @return string
 */
function pg_markdown_dedent($line, $width)
{
    $taken = 0;
    $i = 0;
    $length = strlen($line);

    while (($i < $length) && ($taken < $width) && (($line[$i] === ' ') || ($line[$i] === "\t"))) {
        $taken += ($line[$i] === "\t") ? 4 : 1;
        $i++;
    }

    return (string) substr($line, $i);
}

/**
 * A list item's parts, or null: its indent, whether it is numbered, its
 * number, the column its text starts at and the text.
 *
 * @param string $line
 * @return array|null
 */
function pg_markdown_item($line)
{
    if (!preg_match('/^([ \t]*)([-*+]|[0-9]{1,9}[.)])[ \t]+([^\n]*)$/', $line, $m)) {
        return null;
    }

    $ordered = ctype_digit(substr($m[2], 0, 1));
    $indent = pg_markdown_indent($m[1]);

    return array(
        'indent'  => $indent,
        'ordered' => $ordered,
        'start'   => $ordered ? (int) $m[2] : 1,
        'column'  => $indent + strlen($m[2]) + 1,
        'text'    => $m[3],
    );
}

/**
 * Whether the line is blank.
 *
 * @param string $line
 * @return bool
 */
function pg_markdown_blank($line)
{
    return trim($line, " \t") === '';
}

/**
 * The opening fence of a code block as [fence, info], or null.
 *
 * @param string $line
 * @return array|null
 */
function pg_markdown_fence($line)
{
    return preg_match('/^ {0,3}(`{3,}|~{3,})[ \t]*([^`\n]*)$/', $line, $m) ? array($m[1], trim($m[2])) : null;
}

/**
 * Whether the lines end inside a fenced code block that is not closed.
 *
 * @param array $lines
 * @return bool
 */
function pg_markdown_fence_open($lines)
{
    $close = null;

    foreach ($lines as $line) {
        if ($close === null) {
            $fence = pg_markdown_fence($line);

            if ($fence !== null) {
                $close = '/^ {0,3}' . preg_quote(substr($fence[0], 0, 1), '/') . '{' . strlen($fence[0]) . ',}[ \t]*$/';
            }
        } elseif (preg_match($close, $line)) {
            $close = null;
        }
    }

    return $close !== null;
}

/**
 * Whether the line is a rule.
 *
 * @param string $line
 * @return bool
 */
function pg_markdown_rule($line)
{
    return (bool) preg_match('/^ {0,3}([-*_])(?:[ \t]*\1){2,}[ \t]*$/', $line);
}

/**
 * A heading's level and text, or null.
 *
 * @param string $line
 * @return array|null
 */
function pg_markdown_heading($line)
{
    if (!preg_match('/^ {0,3}(#{1,6})[ \t]+([^\n]*)$/', $line, $m)) {
        return null;
    }

    return array(strlen($m[1]), trim(preg_replace('/[ \t]+#+[ \t]*$/', '', $m[2]), " \t"));
}

/**
 * A table row's cells; an escaped pipe stays in its cell.
 *
 * @param string $line
 * @return array
 */
function pg_markdown_cells($line)
{
    $line = trim(str_replace('\\|', "\x04", $line), " \t");

    if (substr($line, 0, 1) === '|') {
        $line = (string) substr($line, 1);
    }

    if (substr($line, -1) === '|') {
        $line = (string) substr($line, 0, -1);
    }

    $cells = array();

    foreach (explode('|', $line) as $cell) {
        $cells[] = trim(str_replace("\x04", '\\|', $cell), " \t");
    }

    return $cells;
}

/**
 * Whether a table starts at line $i: a row with a pipe, then a row of
 * dashes with as many cells.
 *
 * @param array $lines
 * @param int $i
 * @return bool
 */
function pg_markdown_table_at($lines, $i)
{
    if (!isset($lines[$i + 1]) || (strpos($lines[$i], '|') === false)) {
        return false;
    }

    $delimiter = $lines[$i + 1];

    if ((strpos($delimiter, '|') === false) && (strpos($delimiter, '-') === false)) {
        return false;
    }

    if (!preg_match('/^[ \t]*\|?[ \t]*:?-+:?[ \t]*(\|[ \t]*:?-+:?[ \t]*)*\|?[ \t]*$/', $delimiter)) {
        return false;
    }

    return count(pg_markdown_cells($lines[$i])) === count(pg_markdown_cells($delimiter));
}

/**
 * Whether the line opens a block other than a paragraph.
 *
 * @param array $lines
 * @param int $i
 * @return bool
 */
function pg_markdown_block_start($lines, $i)
{
    $line = $lines[$i];

    return (pg_markdown_fence($line) !== null) || (pg_markdown_heading($line) !== null) || pg_markdown_rule($line)
        || (bool) preg_match('/^ {0,3}>/', $line) || (pg_markdown_item($line) !== null) || pg_markdown_table_at($lines, $i);
}

/**
 * The marks' tags nested: where two marks cross ("~~a *b~~ c*"), the inner
 * ones are closed before the outer one and opened again after it, as a
 * browser reads them; an element left empty goes. Only the marks' own
 * tags are in the text at this point: the author's are escaped and the
 * pieces put aside are not back yet.
 *
 * @param string $s
 * @return string
 */
function pg_markdown_nest($s)
{
    if (strpos($s, '</') === false) {
        return $s;
    }

    $open = array();
    $s = preg_replace_callback('~<(/?)(strong|em|del)>~', function ($m) use (&$open) {
        if ($m[1] === '') {
            $open[] = $m[2];

            return $m[0];
        }

        $found = array_keys($open, $m[2], true);

        if (!$found) {
            return $m[0];
        }

        $at = end($found);
        $above = array_slice($open, $at + 1);
        $open = array_merge(array_slice($open, 0, $at), $above);
        $out = '';

        foreach (array_reverse($above) as $tag) {
            $out .= '</' . $tag . '>';
        }

        $out .= $m[0];

        foreach ($above as $tag) {
            $out .= '<' . $tag . '>';
        }

        return $out;
    }, $s);

    do {
        $s = preg_replace('~<(strong|em|del)></\1>~', '', $s, -1, $count);
    } while ($count > 0);

    return $s;
}

/**
 * The words of a [words](address) link that hold square brackets in pairs
 * ("New_Image[1].mp4"), as a piece of a pattern for a reader that finds
 * links with one: five pairs, each holding up to four more, 300 characters
 * between brackets. Every length is bounded, and the piece stays small: the
 * address beside it (ws_format_text()) takes most of the 64 KB a compiled
 * pattern may have. An inner "]" followed by "(" ends it: a link inside the words stays the link it is. No groups are
 * captured. Used as ([^\]\n]{1,300}|<this>), the words without a "]" first.
 *
 * @param string $exclude characters the words may not hold (a regex class
 *                        fragment)
 * @return string
 */
function pg_markdown_words_nested($exclude = '')
{
    // Possessive: a bracket has to follow each run, so a shorter try never
    // helps, and a pattern that cannot match gives up at once.
    $run = '[^\[\]\n' . $exclude . ']{0,300}+';
    $close = '\](?!\()';

    return $run . '(?:\[' . $run . '(?:\[' . $run . $close . $run . '){0,4}+' . $close . $run . '){1,5}+';
}

/**
 * The text with its [words](address "title") links, or its ![words](…)
 * pictures, put through $draw. The words hold no line end; their square
 * brackets pair up, to any depth, and hold no link of their own, or the
 * words hold no "]" at all. The brackets are read once, left to right, so
 * the time grows with the text's length whatever it holds, and an address
 * the pattern gives up on leaves the text as written.
 *
 * @param string $text
 * @param bool $picture
 * @param callable $draw given the words, the address and the title ('' for
 *                       none), answers what stands in the text instead
 * @return string
 */
function pg_markdown_bracketed($text, $picture, $draw)
{
    if (strpos($text, '](') === false) {
        return $text;
    }

    // \x01 and \x02 are allowed in an address: an escape put aside there
    // ("foo\_bar", "\(") is part of it.
    $address = '/\G\(((?:[^()\x00\x03-\x20]++|\([^()\x00\x03-\x20]*+\))*+)(?:[ \t]+"([^"\n]*)")?\)/';
    $length = strlen($text);
    $starts = array();   // every "[", in order
    $ends = array();     // "[" => its "]", where an address follows
    $found = array();    // "]" => what the address pattern matched
    $open = array();     // the "[" not paired yet, with the links read before
    $waiting = array();  // the "[" with no "]" after them yet
    $links = 0;

    for ($i = strcspn($text, "[]\n"); $i < $length; $i += 1 + strcspn($text, "[]\n", $i + 1)) {
        if ($text[$i] === '[') {
            $starts[] = $i;
            $waiting[] = $i;
            $open[] = array($i, $links);
            continue;
        }

        if ($text[$i] === "\n") {
            $open = array();
            $waiting = array();
            continue;
        }

        $pair = array_pop($open);

        if (($i + 1 < $length) && ($text[$i + 1] === '(') && preg_match($address, $text, $m, 0, $i + 1)) {
            $found[$i] = $m;

            foreach ($waiting as $start) {
                if ($picture || ($i > $start + 1)) {
                    $ends[$start] = $i;
                }
            }

            if (($pair !== null) && ($pair[1] === $links) && ($picture || ($i > $pair[0] + 1))) {
                $ends[$pair[0]] = $i;
            }

            $links++;
        }

        $waiting = array();
    }

    $out = '';
    $at = 0;

    foreach ($starts as $start) {
        $from = $picture ? $start - 1 : $start;

        if (!isset($ends[$start]) || ($from < $at) || ($picture && ($text[$from] !== '!'))) {
            continue;
        }

        $end = $ends[$start];
        $m = $found[$end];
        $out .= substr($text, $at, $from - $at)
            . $draw((string) substr($text, $start + 1, $end - $start - 1), $m[1], isset($m[2]) ? $m[2] : '');
        $at = $end + 1 + strlen($m[0]);
    }

    return $out . substr($text, $at);
}

/**
 * Inline Markdown to HTML: the pieces that must not be read again (code,
 * escapes, pictures, links, addresses) are put aside as \x01n\x02, the rest
 * is escaped and marked up, then the pieces come back. \x03 is a hard
 * break.
 *
 * @param string $text
 * @return string
 */
function pg_markdown_inline($text)
{
    $html = array();
    $plain = array();
    $put = function ($markup, $words) use (&$html, &$plain) {
        $html[] = $markup;
        $plain[] = $words;

        return "\x01" . (count($html) - 1) . "\x02";
    };
    $back_plain = function ($s) use (&$plain) {
        return preg_replace_callback('/\x01([0-9]+)\x02/', function ($m) use (&$plain) {
            return $plain[(int) $m[1]];
        }, $s);
    };
    $back_html = function ($s) use (&$html) {
        return preg_replace_callback('/\x01([0-9]+)\x02/', function ($m) use (&$html) {
            return $html[(int) $m[1]];
        }, $s);
    };
    // A mark may span the lines of its paragraph; it ends at its first
    // closing mark, so "**a** and **b**" is two marks (the lazy "??").
    $marks = function ($s) {
        $s = preg_replace('/\*\*([^ \t\n*](?:[\s\S]*?[^ \t\n*])??)\*\*/u', '<strong>$1</strong>', $s);
        // An underscore between letters or digits of any language stays.
        $s = preg_replace('/(^|[^\p{L}\p{N}_])__([^ \t\n_](?:[\s\S]*?[^ \t\n_])??)__(?![\p{L}\p{N}_])/u', '$1<strong>$2</strong>', $s);
        $s = preg_replace('/~~([^ \t\n~](?:[\s\S]*?[^ \t\n~])??)~~/u', '<del>$1</del>', $s);
        $s = preg_replace('/\*([^ \t\n*](?:[\s\S]*?[^ \t\n*])??)\*/u', '<em>$1</em>', $s);

        $s = preg_replace('/(^|[^\p{L}\p{N}_])_([^ \t\n_](?:[\s\S]*?[^ \t\n_])??)_(?![\p{L}\p{N}_])/u', '$1<em>$2</em>', $s);

        return pg_markdown_nest($s);
    };

    // Code and escapes in one pass from the left: an escaped tick opens no
    // code, and a backslash inside code stays.
    $text = preg_replace_callback('/`([^`\n]+)`|\\\\([!-\/:-@\[-`{-~])/', function ($m) use ($put) {
        if (isset($m[2])) {
            return $put(pg_markdown_esc($m[2]), $m[2]);
        }

        return $put('<code>' . pg_markdown_esc($m[1]) . '</code>', $m[1]);
    }, $text);
    $text = pg_markdown_bracketed($text, true, function ($alt, $src, $title) use ($put, $back_plain) {
        $alt = $back_plain($alt);
        $src = pg_markdown_safe_url($back_plain($src), true);

        if ($src === false) {
            return $put(pg_markdown_esc($alt), $alt);
        }

        $title = $back_plain($title);

        return $put('<img src="' . pg_markdown_esc($src) . '" alt="' . pg_markdown_esc($alt) . '"'
            . (($title !== '') ? ' title="' . pg_markdown_esc($title) . '"' : '')
            . ' class="img-fluid" loading="lazy">', $alt);
    });
    $text = pg_markdown_bracketed($text, false, function ($label, $href, $title) use ($put, $back_plain, $back_html, $marks) {
        $words = $back_plain($label);
        $label = $back_html($marks(pg_markdown_esc($label)));
        $href = pg_markdown_safe_url($back_plain($href), false);

        if ($href === false) {
            return $put($label, $words);
        }

        $title = $back_plain($title);

        return $put('<a href="' . pg_markdown_esc($href) . '"' . (($title !== '') ? ' title="' . pg_markdown_esc($title) . '"' : '') . '>' . $label . '</a>', $words);
    });
    $text = preg_replace_callback('/<((?:https?:\/\/|mailto:)[^\x00-\x20<>]+)>/', function ($m) use ($put, $back_plain) {
        $address = $back_plain($m[1]);

        return $put('<a href="' . pg_markdown_esc($address) . '">' . pg_markdown_esc($address) . '</a>', $address);
    }, $text);

    return str_replace("\x03", '<br>', $back_html($marks(pg_markdown_esc($text))));
}

/**
 * A paragraph's lines to its HTML: leading spaces go, a line ending in two
 * spaces or a backslash breaks.
 *
 * @param array $lines
 * @return string
 */
function pg_markdown_paragraph($lines)
{
    $count = count($lines);
    $out = array();

    foreach ($lines as $k => $line) {
        $line = ltrim($line, " \t");

        if ($k === $count - 1) {
            $out[] = rtrim($line, " \t");
        } elseif (preg_match('/ {2,}$/', $line)) {
            $out[] = rtrim($line, " \t") . "\x03";
        } elseif (preg_match('/(?:^|[^\\\\])(?:\\\\\\\\)*\\\\$/', $line)) {
            // An odd run of backslashes: the last one breaks, an escaped
            // backslash (two of them) does not.
            $out[] = rtrim(substr($line, 0, -1), " \t") . "\x03";
        } else {
            $out[] = rtrim($line, " \t");
        }
    }

    return pg_markdown_inline(implode("\n", $out));
}

/**
 * Lines to their blocks' HTML, one string per block.
 *
 * @param array $lines
 * @param int $depth how deep in quotes and lists; past 8 the rest is text
 * @return array
 */
function pg_markdown_blocks($lines, $depth)
{
    $out = array();
    $n = count($lines);
    $i = 0;

    if ($depth > 8) {
        $text = trim(implode("\n", $lines));

        return ($text === '') ? array() : array('<p>' . pg_markdown_inline($text) . '</p>');
    }

    while ($i < $n) {
        $line = $lines[$i];

        if (pg_markdown_blank($line)) {
            $i++;
            continue;
        }

        $fence = pg_markdown_fence($line);

        if ($fence !== null) {
            $code = array();
            $i++;
            $close = '/^ {0,3}' . preg_quote(substr($fence[0], 0, 1), '/') . '{' . strlen($fence[0]) . ',}[ \t]*$/';

            while (($i < $n) && !preg_match($close, $lines[$i])) {
                $code[] = $lines[$i];
                $i++;
            }

            $i++;
            $words = preg_split('/[ \t]+/', $fence[1]);
            $language = preg_match('/^[A-Za-z0-9_+#-]{1,30}$/', $words[0]) ? $words[0] : '';
            $out[] = '<pre><code' . (($language !== '') ? ' class="language-' . pg_markdown_esc($language) . '"' : '') . '>'
                . pg_markdown_esc(implode("\n", $code)) . '</code></pre>';
            continue;
        }

        $heading = pg_markdown_heading($line);

        if ($heading !== null) {
            $out[] = '<h' . $heading[0] . '>' . pg_markdown_inline($heading[1]) . '</h' . $heading[0] . '>';
            $i++;
            continue;
        }

        if (pg_markdown_rule($line)) {
            $out[] = '<hr>';
            $i++;
            continue;
        }

        if (pg_markdown_table_at($lines, $i)) {
            $head = pg_markdown_cells($line);
            $aligns = array();

            foreach (pg_markdown_cells($lines[$i + 1]) as $cell) {
                $left = (substr($cell, 0, 1) === ':');
                $right = (substr($cell, -1) === ':');
                $aligns[] = ($left && $right) ? ' class="text-center"' : ($right ? ' class="text-end"' : ($left ? ' class="text-start"' : ''));
            }

            $html = '<div class="table-responsive"><table class="table"><thead><tr>';

            foreach ($head as $k => $cell) {
                $html .= '<th scope="col"' . $aligns[$k] . '>' . pg_markdown_inline($cell) . '</th>';
            }

            $html .= '</tr></thead>';
            $i += 2;
            $rows = '';

            while (($i < $n) && !pg_markdown_blank($lines[$i]) && (strpos($lines[$i], '|') !== false)) {
                $cells = pg_markdown_cells($lines[$i]);
                $rows .= '<tr>';

                foreach ($head as $k => $unused) {
                    $rows .= '<td' . $aligns[$k] . '>' . (isset($cells[$k]) ? pg_markdown_inline($cells[$k]) : '') . '</td>';
                }

                $rows .= '</tr>';
                $i++;
            }

            $out[] = $html . (($rows !== '') ? '<tbody>' . $rows . '</tbody>' : '') . '</table></div>';
            continue;
        }

        if (preg_match('/^ {0,3}>/', $line)) {
            $quoted = array();

            while ($i < $n) {
                if (preg_match('/^ {0,3}>/', $lines[$i])) {
                    $quoted[] = preg_replace('/^ {0,3}> ?/', '', $lines[$i]);
                    $i++;
                    continue;
                }

                // A line without the mark goes on with a quoted paragraph.
                $last = count($quoted) - 1;

                if (pg_markdown_blank($lines[$i]) || pg_markdown_block_start($lines, $i) || pg_markdown_blank($quoted[$last])
                    || pg_markdown_block_start($quoted, $last) || pg_markdown_fence_open($quoted)) {
                    break;
                }

                $quoted[] = $lines[$i];
                $i++;
            }

            $out[] = "<blockquote class=\"blockquote\">\n" . implode("\n", pg_markdown_blocks($quoted, $depth + 1)) . "\n</blockquote>";
            continue;
        }

        $first = pg_markdown_item($line);

        if ($first !== null) {
            $base = $first['indent'];
            $items = array();

            while ($i < $n) {
                $current = $lines[$i];

                if (pg_markdown_blank($current)) {
                    $j = $i + 1;

                    while (($j < $n) && pg_markdown_blank($lines[$j])) {
                        $j++;
                    }

                    // A rule ends the list: "* * *" is no item.
                    $next = (($j < $n) && !pg_markdown_rule($lines[$j])) ? pg_markdown_item($lines[$j]) : null;

                    if (($j < $n) && ((pg_markdown_indent($lines[$j]) > $base + 1)
                        || (($next !== null) && ($next['ordered'] === $first['ordered'])))) {
                        $last = count($items) - 1;

                        // Inside an item's code block the blank lines are
                        // the code's own.
                        if (pg_markdown_fence_open(array_merge(array($items[$last]['text']), $items[$last]['rest']))) {
                            for ($k = $i; $k < $j; $k++) {
                                $items[$last]['rest'][] = '';
                            }
                        }

                        $i = $j;
                        continue;
                    }

                    break;
                }

                $item = pg_markdown_item($current);

                if (($item !== null) && ($item['indent'] <= $base + 1) && !pg_markdown_rule($current)) {
                    if ($item['ordered'] !== $first['ordered']) {
                        break;
                    }

                    $items[] = array('text' => $item['text'], 'column' => $item['column'], 'rest' => array());
                    $i++;
                    continue;
                }

                $last = count($items) - 1;

                if (pg_markdown_indent($current) > $base + 1) {
                    $items[$last]['rest'][] = pg_markdown_dedent($current, min(pg_markdown_indent($current), $items[$last]['column']));
                    $i++;
                    continue;
                }

                if (pg_markdown_block_start($lines, $i)) {
                    break;
                }

                $items[$last]['rest'][] = $current;
                $i++;
            }

            $li = array();

            foreach ($items as $item) {
                // The item's first line may open a block of its own: a
                // heading, a quote, code or a list.
                $para = array();
                $rest = array_merge(array($item['text']), $item['rest']);

                while ($rest && !pg_markdown_blank($rest[0]) && !pg_markdown_block_start($rest, 0)) {
                    $para[] = array_shift($rest);
                }

                $inner = pg_markdown_blocks($rest, $depth + 1);
                $li[] = '<li>' . ($para ? pg_markdown_paragraph($para) : '')
                    . ($inner ? ($para ? "\n" : '') . implode("\n", $inner) : '') . '</li>';
            }

            $tag = $first['ordered'] ? 'ol' : 'ul';
            $out[] = '<' . $tag . (($first['ordered'] && ($first['start'] !== 1)) ? ' start="' . $first['start'] . '"' : '') . ">\n"
                . implode("\n", $li) . "\n</" . $tag . '>';
            continue;
        }

        $para = array($line);
        $i++;

        while (($i < $n) && !pg_markdown_blank($lines[$i]) && !pg_markdown_block_start($lines, $i)) {
            $para[] = $lines[$i];
            $i++;
        }

        $out[] = '<p>' . pg_markdown_paragraph($para) . '</p>';
    }

    return $out;
}

/**
 * Markdown to HTML; the site's half of window.PGMarkdown.html().
 *
 * @param string $text
 * @return string
 */
function pg_markdown_html($text)
{
    $text = (string) $text;

    if (!preg_match('//u', $text)) {
        $text = function_exists('mb_convert_encoding') ? mb_convert_encoding($text, 'UTF-8', 'UTF-8') : '';
    }

    $text = str_replace(array("\r\n", "\r"), "\n", $text);
    // The reader's own marks (\x01 to \x04) and other control characters
    // never come from the author.
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);

    return implode("\n", pg_markdown_blocks(explode("\n", $text), 0));
}

/**
 * The Markdown component's element on the site: a div with the operator's
 * class, inline style and attributes (as the badge component writes them),
 * the text drawn inside. COMPONENTS.markdown in style_designer.js draws the
 * same.
 *
 * @param array $props the node's props
 * @param string $pad the line's indent
 * @return string
 */
function pg_markdown_component_html($props, $pad)
{
    $props = is_array($props) ? $props : array();
    $body = pg_markdown_html(isset($props['markdown']) ? $props['markdown'] : '');
    $class = !empty($props['cssClass']) ? ' class="' . pg_markdown_esc($props['cssClass']) . '"' : '';
    $attrs = function_exists('_compose_inline_style') ? _compose_inline_style($props) . _render_extra_attrs($props, array(), false, true) : '';

    return $pad . '<div' . $class . $attrs . '>' . (($body !== '') ? "\n" . $body . "\n" : '') . '</div>';
}
