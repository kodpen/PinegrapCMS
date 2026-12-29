<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a reading tool of an assistant's step (ws_ai_step())
 * answers when it is longer than one message holds, cut by its shape
 * instead of in the middle of a word:
 *
 *   a list     keeps its first rows, whole, and says how many there are;
 *   a record   keeps its short fields whole and the start of its long ones;
 *   a page     keeps its outline, or the asked element whole;
 *   a channel  keeps its newest messages.
 *
 * What was left out is named first, in "left_out", each with the "rest"
 * that gives it: the same call with rest "lines:81" answers the record with
 * its lines from the 81st on. The tool reads again as it did, for the same
 * person and with the same rights; only the part shown differs. An answer
 * that fits is sent as it was.
 *
 * Every function here is pure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The characters of a tool's answer the model reads, as ws_ai_tool_message()
// cuts them.
define('WS_AI_ANSWER_ROOM', 12000);

// A text or a list shorter than this is never cut: it is a field.
define('WS_AI_ANSWER_PART', 300);

// Within the rows of a list, a text or a list longer than this is given as
// its start or its size, so that more of the rows are there.
define('WS_AI_ANSWER_ROW_PART', 600);

/**
 * The reading tools whose answer can be longer than one message: the same
 * call can be made again, so what was left out can be asked for.
 *
 * @return string[]
 */
function ws_ai_answer_reads()
{
    return array('read_channel', 'read_task', 'search_records', 'read_record', 'read_flow', 'read_page', 'read_canvas', 'read_report', 'read_site', 'read_module', 'search_messages', 'read_posts', 'list_waiting', 'list_pages', 'find_text');
}

/**
 * The step's tools, each long reading one with its "rest" argument.
 *
 * @param array[] $tools
 * @return array[]
 */
function ws_ai_answer_rest_told($tools)
{
    foreach ($tools as $i => $tool) {
        if (!in_array($tool['function']['name'] ?? '', ws_ai_answer_reads(), true)) {
            continue;
        }

        $properties = (array) ($tool['function']['parameters']['properties'] ?? array());
        $properties['rest'] = array('type' => 'string');
        $tools[$i]['function']['parameters']['properties'] = $properties;
    }

    return $tools;
}

/**
 * What a tool answered, as the model reads it.
 *
 * @param string $name the tool
 * @param array  $args the call's arguments
 * @param mixed  $data what the tool answered
 * @param int    $room
 * @return mixed
 */
function ws_ai_answer_shaped($name, $args, $data, $room = WS_AI_ANSWER_ROOM)
{
    if (!is_array($data) || isset($data['error']) || !in_array($name, ws_ai_answer_reads(), true)) {
        return $data;
    }

    // Cut where it is written (ws_ai_channel_context()).
    if ($name === 'read_channel') {
        return $data;
    }

    $rest = ws_ai_answer_rest_of($args);

    if ($rest !== '') {
        return ws_ai_answer_part($data, $rest, $room);
    }

    if (ws_ai_answer_length($data) <= $room) {
        return $data;
    }

    if ($name === 'read_page') {
        return ws_ai_answer_page($data, trim((string) (is_scalar($args['node'] ?? null) ? $args['node'] : '')) !== '', $room);
    }

    return ws_ai_answer_record($data, $room);
}

/**
 * The "rest" of a call, '' without one.
 *
 * @param mixed $args
 * @return string
 */
function ws_ai_answer_rest_of($args)
{
    return is_scalar($args['rest'] ?? null) ? trim((string) $args['rest']) : '';
}

/**
 * Is a value cut by rows: a list, or a map by record id?
 *
 * @param mixed $value
 * @return bool
 */
function ws_ai_answer_is_list($value)
{
    if (!is_array($value) || !$value) {
        return false;
    }

    foreach (array_keys($value) as $key) {
        if (!is_int($key)) {
            return false;
        }
    }

    return true;
}

/**
 * The longest start of a text whose JSON takes at most $room characters,
 * ending at a word or, in markup, at a tag's end.
 *
 * @param string $text
 * @param int    $room
 * @return string
 */
function ws_ai_answer_text_start($text, $room)
{
    $start = ws_ai_text_fitting($text, max(1, (int) $room));

    if (($start === '') || ($start === $text)) {
        return $start;
    }

    // Back to the last break, unless that loses a good part of the room.
    $end = max((int) strrpos($start, ' '), (int) strrpos($start, "\n"), (int) strrpos($start, '>'));

    return ($end > (strlen($start) * 0.7)) ? substr($start, 0, $end + 1) : $start;
}

/**
 * The parts of an answer that can be cut: its long texts and lists, by path
 * ("fields.details"). The rows of a list are not parts of their own.
 *
 * @param array  $data
 * @param string $path
 * @param int    $depth
 * @return array path => value
 */
function ws_ai_answer_parts($data, $path = '', $depth = 0)
{
    $parts = array();

    foreach ($data as $key => $value) {
        $at = ($path === '') ? (string) $key : $path . '.' . $key;

        if (is_string($value) || ws_ai_answer_is_list($value)) {
            if (ws_ai_answer_length($value) > WS_AI_ANSWER_PART) {
                $parts[$at] = $value;
            }
        } elseif (is_array($value) && ($depth < 5)) {
            $parts += ws_ai_answer_parts($value, $at, $depth + 1);
        }
    }

    return $parts;
}

/**
 * The value at a path; a key may hold a dot of its own.
 *
 * @param mixed  $data
 * @param string $path
 * @return array array(value), or none where the path names nothing
 */
function ws_ai_answer_at($data, $path)
{
    if (!is_array($data)) {
        return array();
    }

    foreach ($data as $key => $value) {
        $key = (string) $key;

        if ($key === $path) {
            return array($value);
        }

        if (strncmp($path, $key . '.', strlen($key) + 1) === 0) {
            $found = ws_ai_answer_at($value, substr($path, strlen($key) + 1));

            if ($found) {
                return $found;
            }
        }
    }

    return array();
}

/**
 * An answer with the values at some paths replaced.
 *
 * @param array  $data
 * @param array  $new  path => value
 * @param string $path
 * @return array
 */
function ws_ai_answer_with($data, $new, $path = '')
{
    foreach ($data as $key => $value) {
        $at = ($path === '') ? (string) $key : $path . '.' . $key;

        if (array_key_exists($at, $new)) {
            $data[$key] = $new[$at];
        } elseif (is_array($value) && !ws_ai_answer_is_list($value)) {
            $data[$key] = ws_ai_answer_with($value, $new, $at);
        }
    }

    return $data;
}

/**
 * A long text or list in a few words: its start, or its size. Markup and
 * lists have no start that says anything.
 *
 * @param string|array $value
 * @return string
 */
function ws_ai_answer_size_told($value)
{
    if (is_array($value)) {
        return '[' . count($value) . ' rows]';
    }

    $size = '[' . mb_strlen($value, 'UTF-8') . ' characters]';

    return (strncmp(ltrim($value), '<', 1) === 0) ? $size : ws_ai_answer_text_start($value, 200) . '… ' . $size;
}

/**
 * The rows of a list with their long texts and lists given as a size.
 *
 * @param array  $rows
 * @param string $example by reference: the path of the first one within its
 *                        list ("4.markup"), '' where every row is as it was
 * @return array
 */
function ws_ai_answer_rows_short($rows, &$example)
{
    $example = '';

    foreach ($rows as $number => $row) {
        if (!is_array($row)) {
            continue;
        }

        $short = array();

        foreach (ws_ai_answer_parts($row) as $path => $value) {
            if (ws_ai_answer_length($value) > WS_AI_ANSWER_ROW_PART) {
                $short[$path] = ws_ai_answer_size_told($value);

                if ($example === '') {
                    $example = $number . '.' . $path;
                }
            }
        }

        if ($short) {
            $rows[$number] = ws_ai_answer_with($row, $short);
        }
    }

    return $rows;
}

/**
 * How many rows of a list, from its $from-th (1 is the first), take at most
 * $room characters: one at the least.
 *
 * @param array $rows
 * @param int   $from
 * @param int   $room
 * @return int
 */
function ws_ai_answer_rows_held($rows, $from, $room)
{
    $length = 2;
    $held = 0;

    foreach (array_slice($rows, $from - 1, null, true) as $key => $row) {
        $length += ws_ai_answer_length($row) + 1 + strlen((string) $key) + 3;

        if (($length > $room) && ($held > 0)) {
            break;
        }

        $held++;
    }

    return $held;
}

/**
 * Rows of a list as they are answered: a list again, or, for a map by id,
 * with its ids.
 *
 * @param array $rows
 * @param int   $from  1 is the first
 * @param int   $count
 * @return array
 */
function ws_ai_answer_rows_slice($rows, $from, $count)
{
    return array_slice($rows, $from - 1, $count, array_keys($rows) !== range(0, count($rows) - 1));
}

/**
 * A record or a list longer than its room. Short fields stay whole; the
 * long parts share the room that is left, the shorter ones whole and the
 * longest cut to the same length.
 *
 * @param array $data
 * @param int   $room
 * @return array
 */
function ws_ai_answer_record($data, $room = WS_AI_ANSWER_ROOM)
{
    $parts = ws_ai_answer_parts($data);
    $short = array();
    $told = array();

    // First the long texts within rows, so that more of the rows are there.
    foreach ($parts as $path => $value) {
        if (is_array($value)) {
            $rows = ws_ai_answer_rows_short($value, $example);

            if ($example !== '') {
                $parts[$path] = $short[$path] = $rows;
                $told[$path] = 'The long texts and lists of the ' . $path . ' are given as their size; one whole: the same call with rest "' . $path . '.' . $example . '", the number counting the rows from 0.';
            }
        }
    }

    $data = ws_ai_answer_with($data, $short);
    $lengths = array();

    foreach ($parts as $path => $value) {
        $lengths[$path] = ws_ai_answer_length($value);
    }

    $out = null;
    $try = $data;
    $low = WS_AI_ANSWER_PART;
    $high = (int) $room;

    // The most each part may take, by halving.
    while ($low <= $high) {
        $each = (int) (($low + $high) / 2);
        $new = array();
        $left = array_values($told);

        foreach ($parts as $path => $value) {
            if ($lengths[$path] <= $each) {
                continue;
            }

            if (is_array($value)) {
                $held = ws_ai_answer_rows_held($value, 1, $each);

                if ($held < count($value)) {
                    $new[$path] = ws_ai_answer_rows_slice($value, 1, $held);
                    $left[] = $path . ': 1 to ' . $held . ' of ' . count($value) . '. The next ones: the same call with rest "' . $path . ':' . ($held + 1) . '".';
                }
            } else {
                $new[$path] = ws_ai_answer_text_start($value, $each);
                $held = mb_strlen($new[$path], 'UTF-8');
                $left[] = $path . ': the first ' . $held . ' of ' . mb_strlen($value, 'UTF-8') . ' characters. The rest of it: the same call with rest "' . $path . ':' . ($held + 1) . '".';
            }
        }

        $try = array('left_out' => $left) + ws_ai_answer_with($data, $new);

        if (!$left) {
            unset($try['left_out']);
        }

        if (ws_ai_answer_length($try) <= $room) {
            $out = $try;
            $low = $each + 1;
        } else {
            $high = $each - 1;
        }
    }

    // Its short fields alone are over the room: the shortest that was tried.
    return ($out !== null) ? $out : $try;
}

/**
 * One part of an answer from a place on, beside the record's short fields.
 *
 * @param array  $data
 * @param string $rest "lines:81", "fields.details:1201" or a part's name
 * @param int    $room
 * @return array
 */
function ws_ai_answer_part($data, $rest, $room = WS_AI_ANSWER_ROOM)
{
    $path = $rest;
    $from = 1;
    $found = ws_ai_answer_at($data, $path);

    if (!$found && preg_match('/^(.+):(\d{1,9})$/s', $rest, $match)) {
        $path = $match[1];
        $from = max(1, (int) $match[2]);
        $found = ws_ai_answer_at($data, $path);
    }

    if (!$found) {
        $names = array_slice(array_keys(ws_ai_answer_parts($data)), 0, 20);

        return array('error' => 'The answer has no part of that name. ' . ($names ? 'Its long parts: ' . implode(', ', $names) . '.' : 'It is short: call without rest.'));
    }

    $value = $found[0];
    $short = array();

    foreach (ws_ai_answer_parts($data) as $at => $long) {
        $short[$at] = ws_ai_answer_size_told($long);
    }

    $out = array('part' => array('name' => $path)) + ws_ai_answer_with($data, $short);

    if (!is_string($value) && !ws_ai_answer_is_list($value)) {
        $out['part']['value'] = $value;

        // A row longer than the room: its own long parts are cut in turn.
        if (is_array($value) && (ws_ai_answer_length($out) > $room)) {
            $out['part']['value'] = array();
            $out['part']['value'] = ws_ai_answer_record($value, max(1000, $room - ws_ai_answer_length($out)));

            if (isset($out['part']['value']['left_out'])) {
                $out['part']['value']['left_out'] = str_replace('rest "', 'rest "' . $path . '.', $out['part']['value']['left_out']);
            }
        }

        return $out;
    }

    $of = is_string($value) ? mb_strlen($value, 'UTF-8') : count($value);

    if (($from > $of) && ($from > 1)) {
        return array('error' => $path . ' has ' . $of . (is_string($value) ? ' characters' : ' rows') . ': there is nothing from ' . $from . ' on.');
    }

    $out['part'] += array('from' => $from, 'to' => $of, 'of' => $of);
    // Room for the line on the next ones.
    $free = max(1000, $room - ws_ai_answer_length($out) - ws_ai_answer_length($path) - 60);

    if (is_string($value)) {
        $text = mb_substr($value, $from - 1, null, 'UTF-8');
        $out['part']['text'] = (ws_ai_answer_length($text) <= $free) ? $text : ws_ai_answer_text_start($text, $free);
        $out['part']['to'] = $from - 1 + mb_strlen($out['part']['text'], 'UTF-8');
    } else {
        // The rows on their way are whole where each fits; else as a list's.
        $free -= 260;
        $example = '';
        $rows = ws_ai_answer_rows_short($value, $example);
        $rows = ($example !== '') ? $rows : $value;
        $held = ws_ai_answer_rows_held($rows, $from, $free);
        $out['part']['rows'] = ws_ai_answer_rows_slice($rows, $from, $held);
        $out['part']['to'] = $from - 1 + $held;

        if ($example !== '') {
            $out['part']['left_out'] = 'Long texts and lists are given as their size; one whole: the same call with rest "' . $path . '.' . $example . '", the number counting the rows from 0.';
        }
    }

    if ($out['part']['to'] < $of) {
        $out['part']['next_rest'] = $path . ':' . ($out['part']['to'] + 1);
    }

    return $out;
}

/**
 * A page or a shared component longer than its room. The asked HTML is
 * whole or not there: half of it reads as a page with its end missing. It
 * goes before the page's own CSS, and where it does not fit the outline
 * names the elements to read one by one.
 *
 * @param array $data    read_page's answer
 * @param bool  $element was one element asked for (node)?
 * @param int   $room
 * @return array
 */
function ws_ai_answer_page($data, $element, $room = WS_AI_ANSWER_ROOM)
{
    $html = (string) ($data['html'] ?? '');
    $css = (string) ($data['css'] ?? '');
    $outline = explode("\n", (string) ($data['outline'] ?? ''));
    $css_told = 'css: ' . mb_strlen($css, 'UTF-8') . ' characters. The page\'s CSS: the same call with rest "css".';
    $base = $data;
    unset($base['html'], $base['css'], $base['outline']);

    // The HTML whole, its CSS left out.
    $whole = array('left_out' => array($css_told)) + $base + array('html' => $html);

    if (($css !== '') && !isset($data['outline']) && (ws_ai_answer_length($whole) <= $room)) {
        return $whole;
    }

    // An element with none inside it, or an answer without an outline.
    if (count($outline) < 2) {
        return ws_ai_answer_record($data, $room);
    }

    $told = array('html: ' . mb_strlen($html, 'UTF-8') . ' characters or more. Read one element at a time: read_page with node, an id of the outline.');
    $keeps_css = ($css !== '') && (ws_ai_answer_length($css) <= ($room / 4));

    if ($keeps_css) {
        $base['css'] = $css;
    } elseif ($css !== '') {
        $told[] = $css_told;
    }

    // Room for the outline's own line.
    $free = $room - ws_ai_answer_length(array('left_out' => $told, 'outline' => '') + $base) - 200;
    $kept = ws_ai_answer_outline($outline, max(500, $free));

    if (count($kept) < count($outline)) {
        $told[] = 'outline: ' . count($kept) . ' of ' . count($outline) . ((count($outline) >= 400) ? ' or more' : '') . ' elements, the deepest left out. An element\'s HTML shows what is in it.';
    }

    return array('left_out' => $told) + $base + array('outline' => implode("\n", $kept));
}

/**
 * The lines of an outline that fit, the outer elements before the inner
 * ones: whole levels, then as many of the next one as there is room for.
 *
 * @param string[] $lines two spaces a level
 * @param int      $room
 * @return string[]
 */
function ws_ai_answer_outline($lines, $room)
{
    $levels = array();

    foreach ($lines as $i => $line) {
        $levels[strlen($line) - strlen(ltrim($line, ' '))][] = $i;
    }

    ksort($levels);
    $kept = array();
    $used = 2;

    foreach ($levels as $level) {
        foreach ($level as $i) {
            $used += ws_ai_answer_length($lines[$i]);

            if ($used > $room) {
                break 2;
            }

            $kept[$i] = $lines[$i];
        }
    }

    ksort($kept);

    return array_values($kept);
}

/**
 * What read_channel answers. Longer than its room, the newest messages stay
 * whole and the earlier ones are counted; a long summary, decisions and
 * tasks leave the messages half of the room.
 *
 * @param string[] $head  the channel, its topic, summary and decisions
 * @param string[] $lines message id => its line, the oldest first
 * @param string[] $tail  the open tasks, their heading first
 * @param string   $rest  "before:ID", "decisions" or "tasks"
 * @param int      $room
 * @param bool     $older the channel has messages before the ones read
 * @return string
 */
function ws_ai_answer_channel($head, $lines, $tail, $rest = '', $room = WS_AI_ANSWER_ROOM, $older = false)
{
    $title = 'Latest messages (oldest first):'
        . ($older ? ' (the channel has earlier ones that were not read; a higher limit reads up to 100, search_messages finds any)' : '');
    $before = preg_match('/^before:(\d{1,18})$/', $rest, $match) ? (int) $match[1] : 0;

    if ($rest === 'decisions') {
        return implode("\n", $head);
    }

    if ($rest === 'tasks') {
        return implode("\n", array_merge(array($head[0]), $tail));
    }

    // The words the answer is wrapped in.
    $room -= ws_ai_answer_length(array('channel' => ''));
    $length = function ($part) {
        // A line break is two characters of JSON, as the quotes are.
        return array_sum(array_map('ws_ai_answer_length', $part));
    };

    if ($before > 0) {
        $head = array($head[0]);
        $tail = array();
    } else {
        $all = array_merge($head, array($title), $lines, $tail);

        if (ws_ai_answer_length(implode("\n", $all)) - 2 <= $room) {
            return implode("\n", $all);
        }

        $fit = function ($part, $most, $told) use ($length) {
            if ($length($part) <= $most) {
                return $part;
            }

            while ((count($part) > 1) && ($length($part) + 100 > $most)) {
                array_pop($part);
            }

            $part[] = '(The others are left out: the same call with rest "' . $told . '".)';

            return $part;
        };

        // The newest decisions come first, the summary before them.
        $tail = $fit($tail, (int) ($room * 0.15), 'tasks');
        $head = $fit($head, (int) ($room * 0.5) - $length($tail), 'decisions');
    }

    $free = $room - $length($head) - $length($tail) - ws_ai_answer_length($title) - 200;
    $count = count($lines);
    $kept = array();

    foreach (array_reverse($lines, true) as $id => $line) {
        if (($before > 0) && ($id >= $before)) {
            continue;
        }

        $free -= ws_ai_answer_length($line);

        if ($kept && ($free < 0)) {
            break;
        }

        $kept[$id] = $line;
    }

    $kept = array_reverse($kept, true);
    $first = $kept ? array_keys($kept)[0] : 0;
    $earlier = 0;

    foreach (array_keys($lines) as $id) {
        $earlier += ($id < $first) ? 1 : 0;
    }

    $head[] = $title;

    if ($earlier > 0) {
        $head[] = '(' . $earlier . ' of the ' . $count . ' messages, the earlier ones, are left out: the same call with rest "before:' . $first . '".)';
    } elseif (!$kept) {
        $head[] = '(None earlier among these; a higher limit reads more.)';
    }

    return implode("\n", array_merge($head, $kept, $tail));
}
