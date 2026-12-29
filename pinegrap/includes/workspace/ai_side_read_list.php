<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how a side read (ai_side_read.php) goes through a long list:
 * the reader names the fields it needs, the site hands out the rows some at
 * a time, and what is found in them is given to note_found and kept outside
 * the conversation, in $aside['found']. The conversation begins again after
 * that with what the site keeps and the next rows (ws_side_read_begun()), so
 * each row is sent to the model once and no note stands there without the
 * rows it was made from. The reader never holds a cursor and never counts.
 *
 * $aside['list'] is the list on the way, $aside['lists'] the ones gone
 * through. Every read runs through $read(name, args), the request's own
 * gate (ws_side_read_run()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read_sum.php');

/** Rows handed to the reader at once; their characters are WS_SIDE_READ_LIST. */
define('WS_SIDE_READ_ROWS', 75);

/** Characters of one field of a row: enough to judge a text by. */
define('WS_SIDE_READ_TEXT', 400);

/** Characters of the note on one record. */
define('WS_SIDE_READ_NOTE', 200);

/** The addresses of one order that are told: whole, as a part that is missing may stand in any. */
define('WS_SIDE_READ_ADDRESSES', 20);

/** Characters of the ids told at the end of a list. */
define('WS_SIDE_READ_IDS', 600);

/** Characters of the rows without a note, by id and name, the request is told. */
define('WS_SIDE_READ_UNNOTED', 1500);

/** Rows of one list whose cut text is shown whole, where the reader asks for it. */
define('WS_SIDE_READ_WHOLE', 30);

/** Rows kept to ask the reader about its rest, those of them it is shown at most, and their characters. */
define('WS_SIDE_READ_SOME', 8);
define('WS_SIDE_READ_SOME_SHOWN', 3);
define('WS_SIDE_READ_SOME_ROOM', 3000);

/** From this many characters on a field's words are a text of the record. */
define('WS_SIDE_READ_WORDS', 60);

/** The fields one pass of a list reads; the others asked for are named. */
define('WS_SIDE_READ_FIELDS', 12);

/**
 * The reading tools as the reader has them: a list is asked for with its
 * fields and without a cursor. note_found is its own. Pure.
 *
 * @param array[] $tools ws_side_read_tools()
 * @return array[]
 */
function ws_side_read_reader_tools($tools)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');

    foreach ($tools as &$tool) {
        if (isset($tool['function']['description'])) {
            $tool['function']['description'] = str_replace(array(WS_AI_MONEY_MINOR, defined('WS_AI_READS_ORDER') ? WS_AI_READS_ORDER : ''), '', $tool['function']['description']);
        }

        if (!in_array($tool['function']['name'] ?? '', array('read_site', 'read_module'), true)) {
            continue;
        }

        $parameters = (array) ($tool['function']['parameters'] ?? array());
        $properties = (array) ($parameters['properties'] ?? array());
        unset($properties['cursor']);
        $properties['fields'] = array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'For a list: all the fields the question needs, and no others. Leave it out once to be told which there are.');
        $properties['limit'] = array('type' => 'integer', 'description' => 'For a list: how many rows in all ("the last 50"). Leave it out to go through every one.');
        $properties['skip'] = array('type' => 'integer', 'description' => 'For a list: rows to pass over first, where the question says so.');
        $parameters['properties'] = $properties;
        $tool['function']['parameters'] = $parameters;
    }

    unset($tool);
    $tools[] = ws_side_read_note_tool();

    return $tools;
}

/**
 * The tool the reader keeps its findings with. It writes to the side read
 * alone, nothing of the site. Pure.
 *
 * @param bool $cut a row on the table shows a text cut: it can be left open
 * @return array
 */
function ws_side_read_note_tool($cut = false)
{
    $open = array('open' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Ids of rows whose text ends in "…[cut" and that only the part not shown can decide. Give them no yes or no and no guess: after the last rows the site shows their text whole, ' . WS_SIDE_READ_WHOLE . ' rows at most. Leave out a row that what is shown decides.'));

    return array('type' => 'function', 'function' => array(
        'name'        => 'note_found',
        'description' => 'Keep what you found in the records you were shown, then get the next rows of the list. The site keeps the notes and does the counting. Leave out every record the question is not about.',
        'parameters'  => array(
            'type'       => 'object',
            'properties' => array(
                'found'   => array('type' => 'array', 'description' => 'One entry for each record that matters to the question; empty when none does. With rest, only the exceptions.', 'items' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'id'   => array('type' => 'string', 'description' => 'the id in its row'),
                        'note' => array('type' => 'string', 'description' => 'the finding with its figure, in a few words'),
                        'yes'  => array('type' => 'boolean', 'description' => 'true: it is one of those the question asks for; false: it is not, and is noted for another reason'),
                    ),
                    'required'   => array('id', 'note', 'yes'),
                )),
                'rest'    => array('type' => 'string', 'enum' => array('in_the_answer', 'not_in_the_answer'), 'description' => 'Where most of the rows are alike: whether every row you did not note is one of those the question asks for. Asked which rows lack something, a row that lacks it is in_the_answer. The site then counts and lists them.'),
            ) + ($cut ? $open : array()) + array(
                'remarks' => array('type' => 'string', 'description' => 'What holds for no single record, in a sentence.'),
                'enough'  => array('type' => 'boolean', 'description' => 'true when the question is answered and the rows still to come cannot change it'),
            ),
            'required'   => array('found'),
        ),
    ));
}

/**
 * What the reader says of the rows it did not note: true, one of those the
 * question asks for; false, not one; null, nothing. The words name the answer,
 * as a bare true was given for "none of them speaks of it". Pure.
 *
 * @param mixed $said
 * @return bool|null
 */
function ws_side_read_rest($said)
{
    if (is_bool($said)) {
        return $said;
    }

    $is = array('in_the_answer' => true, 'true' => true, 'not_in_the_answer' => false, 'false' => false);

    return is_string($said) ? ($is[strtolower(trim($said))] ?? null) : null;
}

/**
 * The reader's remarks without the call's own markup at their end, and the
 * values that got lost in it: a model closes remarks by hand and writes rest
 * behind it, inside the same text. Only what ends the remarks is read so, as
 * they may quote a record. Pure.
 *
 * @param string $text
 * @return array text, given (rest, enough, as they were written)
 */
function ws_side_read_remark($text)
{
    $text = trim((string) $text);
    $tag = '<\/?(?:[a-z]+:)?(?:remarks|parameter|rest|enough|invoke|function_calls|tool_call)\b[^<>]*>';
    $value = '"?(?:true|false|in_the_answer|not_in_the_answer)"?(?=\s*(?:<|$))';

    if (!preg_match('/^(.*?)(' . $tag . '(?:\s*(?:' . $tag . '|' . $value . '))*)$/is', $text, $of)) {
        return array('text' => $text, 'given' => array());
    }

    $given = array();

    if (preg_match_all('/<(?:[a-z]+:)?(?:parameter\s+name="?)?(rest|enough)"?\s*>\s*"?([a-z_]+)/i', $of[2], $all, PREG_SET_ORDER)) {
        foreach ($all as $one) {
            $given[strtolower($one[1])] = strtolower($one[2]);
        }
    }

    return array('text' => rtrim($of[1]), 'given' => $given);
}

/**
 * A list route's answer for the reader: every row of the page, where the
 * request's own read hands on what fits its answer (ws_ai_reads_run_fit()).
 * The first page counts the list too, where the route can. Pure but for $run.
 *
 * @param array    $params the route's
 * @param mixed    $fields those the reader names, for the ones the route gives only so
 * @return array status, body and total, where it was counted
 */
function ws_side_read_whole($run, $query, $params, $fields = null)
{
    $named = array_intersect(ws_side_read_fields_asked($fields), array('delivery_addresses'));

    if ($named) {
        $query['fields'] = implode(',', $named);
    }

    if (!isset($query['cursor']) && in_array('include_count', array_column((array) $params, 'name'), true)) {
        $query['include_count'] = '1';
    }

    $done = call_user_func($run, $query);

    return $done + (is_numeric($done['body']['page']['total'] ?? null) ? array('total' => (int) $done['body']['page']['total']) : array());
}

/**
 * A row's fields by path (totals.total); a list stays one field. An amount
 * and a time are there as they are written, not a second time in minor units
 * or seconds. Pure.
 *
 * @return array path => value
 */
function ws_side_read_flat($row, $before = '')
{
    $out = array();

    foreach ((array) $row as $key => $value) {
        if (ws_side_read_again($key, $row)) {
            continue;
        }

        if (is_array($value) && $value && (array_values($value) !== $value)) {
            $out += ws_side_read_flat($value, $before . $key . '.');
        } else {
            $out[$before . $key] = $value;
        }
    }

    return $out;
}

/** What a text ends in where it was cut, for preg_match(). */
define('WS_SIDE_READ_CUT', '/ …\[cut, (\d+) characters in all\]$/u');

/**
 * The fields read_record adds to a row, by path; a text it cut ends in the
 * side read's own mark. Pure.
 *
 * @return array path => value
 */
function ws_side_read_record_fields($answer)
{
    $answer = isset($answer['error']) ? array() : (array) $answer;
    $fields = (array) ($answer['fields'] ?? array()) + array_diff_key($answer, array_flip(array('fields', 'shortened', 'tag', 'name', 'about', 'status', 'can_now', 'open_to', 'search_engines', 'note')));

    foreach ((array) ($answer['shortened'] ?? array()) as $name => $says) {
        if (is_string($fields[$name] ?? null) && preg_match('/ of (\d+) characters$/', (string) $says, $of)) {
            $fields[$name] = preg_replace('/…$/u', '', $fields[$name]) . ' …[cut, ' . $of[1] . ' characters in all]';
        }
    }

    return ws_side_read_flat($fields);
}

/**
 * A field as the reader sees it: a text without its markup and spaces, a
 * long one cut with its whole length said. Pure.
 *
 * @param mixed $value
 * @param int   $most  characters
 * @return mixed
 */
function ws_side_read_cell($value, $most = WS_SIDE_READ_TEXT)
{
    // Cut before it came here: its mark stands behind the markup taken off.
    $before = 0;

    if (is_string($value) && preg_match(WS_SIDE_READ_CUT, $value, $of)) {
        $before = (int) $of[1];
        $value = substr($value, 0, -strlen($of[0]));
    }

    if (is_array($value)) {
        $value = $value ? (string) json_encode(ws_side_read_lean($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
    } elseif (is_string($value) && (strpos($value, '<') !== false)) {
        // A picture is told, as a text that is one picture is not empty.
        $pictures = preg_match_all('/<(?:img|video|iframe)\b/i', $value);
        $value = html_entity_decode(strip_tags((string) preg_replace('/<(?:script|style)\b.*?<\/(?:script|style)>/is', ' ', str_replace('<', ' <', $value))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value .= $pictures ? ' [pictures: ' . $pictures . ']' : '';
    }

    if (!is_string($value)) {
        return ($value === null) ? '' : $value;
    }

    $value = trim((string) preg_replace('/\s+/u', ' ', $value));
    $length = mb_strlen($value);

    return (($length > $most) || $before) ? mb_substr($value, 0, $most) . ' …[cut, ' . ($before ? $before : $length) . ' characters in all]' : $value;
}

/**
 * Where an order is sent, every part of each address there although empty:
 * a part that is missing is what is looked for. Pure.
 *
 * @param mixed $addresses delivery_addresses of a row
 * @param mixed $billing   its billing_address, named where it is the only one
 * @return array|string one address, a list of them, or words where there is none
 */
function ws_side_read_addresses($addresses, $billing = null)
{
    if (!is_array($addresses)) {
        return '(not given here)';
    }

    if (!$addresses) {
        $billed = array_filter((array) $billing, function ($value) {
            return is_scalar($value) && (trim((string) $value) !== '');
        });

        return $billed ? '(no delivery address is kept, a billing address alone)' : '(no delivery address is kept, nor a billing address)';
    }

    $told = array_map(function ($address) {
        unset($address['id']);

        return array_filter($address, function ($value, $part) {
            return ((string) $value !== '') || ($part !== 'line_2');
        }, ARRAY_FILTER_USE_BOTH);
    }, array_values($addresses));

    if (count($told) === 1) {
        return reset($told);
    }

    $more = count($told) - WS_SIDE_READ_ADDRESSES;

    return array_merge(array_slice($told, 0, WS_SIDE_READ_ADDRESSES), ($more > 0) ? array('and ' . $more . ' more addresses, not shown') : array());
}

/**
 * The names of what one record read by its id has and neither its list nor
 * read_record: an order's items. Pure but for $read.
 *
 * @param callable $read
 * @param string   $name   read_site or read_module
 * @param array    $args   the list's
 * @param array    $row    its first row
 * @param string[] $record ws_side_read_record_fields(), by path
 * @return string[]
 */
function ws_side_read_alone($read, $name, $args, $row, $record)
{
    if (!is_scalar($row['id'] ?? null) || ((int) $row['id'] <= 0)) {
        return array();
    }

    $answer = $read($name, array('id' => (int) $row['id']) + $args);
    $one = (array) ($answer['read'] ?? array());

    // A kind that is not read by id, or whose id there means another list.
    if (isset($answer['error']) || isset($one['data']) || ((string) ($one['id'] ?? '') !== (string) $row['id'])) {
        return array();
    }

    $known = array_map(function ($path) {
        return explode('.', $path)[0];
    }, $record);

    return array_map('strval', array_values(array_diff(array_keys(array_filter($one, function ($value) {
        return ($value !== null) && ($value !== '');
    })), array_keys($row), $known, array('left_out', 'carts', 'open_cart'))));
}

/**
 * The ids of the rows of a list that were looked at, those that follow each
 * other as "120 to 81"; '' where its rows have none. An order has its number
 * beside its id, as the notes name it: a bare id reads as another order. Pure.
 *
 * @param array $list looked, ids
 * @return string
 */
function ws_side_read_ids_told($list)
{
    $runs = array();
    $ids = array_filter(array_map('strval', array_keys(($list['looked'] > 0) ? array_slice($list['ids'], -$list['looked'], null, true) : array())), 'ctype_digit');

    foreach ($ids as $id) {
        $id = (int) $id;
        $last = count($runs) - 1;
        $step = ($last >= 0) ? $id - $runs[$last][1] : 0;

        if ((abs($step) === 1) && in_array($runs[$last][2], array(0, $step), true)) {
            $runs[$last] = array($runs[$last][0], $id, $step);
        } else {
            $runs[] = array($id, $id, 0);
        }
    }

    $told = '';
    $left = count($ids);
    $name = function ($id) use ($list) {
        $is = (string) ($list['ids'][$id] ?? '');

        return $id . ((ctype_digit($is) && ($is !== (string) $id)) ? ' (' . $is . ')' : '');
    };

    foreach ($runs as $run) {
        $part = (($told !== '') ? ', ' : '') . $name($run[0]) . (($run[2] !== 0) ? ' to ' . $name($run[1]) : '');

        if (mb_strlen($told . $part) > WS_SIDE_READ_IDS) {
            return $told . ' and ' . $left . ' more';
        }

        $told .= $part;
        $left -= abs($run[1] - $run[0]) + 1;
    }

    return $told;
}

/**
 * The fields of a row that show their text cut (ws_side_read_cell()). Pure.
 *
 * @param array $shown the row as the reader sees it
 * @return string[]
 */
function ws_side_read_cut_fields($shown)
{
    return array_map('strval', array_keys(array_filter($shown, function ($value) {
        return is_string($value) && preg_match(WS_SIDE_READ_CUT, $value);
    })));
}

/**
 * Whether a row shows a text cut. Pure.
 *
 * @param array $shown the row as the reader sees it
 * @return bool
 */
function ws_side_read_is_cut($shown)
{
    return (bool) ws_side_read_cut_fields($shown);
}

/**
 * Whether an earlier pass read these fields of a record to their end: it
 * looked at the row and left none of its texts cut. Pure.
 *
 * @param array[]  $lists  passes gone through
 * @param string   $kind
 * @param string   $id
 * @param string[] $fields paths, those a later pass shows cut
 * @return bool
 */
function ws_side_read_read_to_its_end($lists, $kind, $id, $fields)
{
    foreach ($fields ? (array) $lists : array() as $list) {
        if (((string) ($list['kind'] ?? '') === $kind) && (($list['looked'] ?? 0) > 0) && !ws_side_read_unread($fields, array($list))
            && isset(array_slice((array) $list['ids'], -$list['looked'], null, true)[$id])
            && !in_array($id, array_map('strval', array_merge((array) ($list['cut'] ?? array()), (array) ($list['unread'] ?? array()))), true)) {
            return true;
        }
    }

    return false;
}

/**
 * A record whose text a list showed cut was read whole by its id. Pure.
 *
 * @param array  $aside by reference: lists, their cut and unread
 * @param string $name  the tool
 * @param array  $args  its arguments
 */
function ws_side_read_uncut(&$aside, $name, $args)
{
    $id = is_scalar($args['id'] ?? null) ? (string) $args['id'] : '';

    foreach ((array) ($aside['lists'] ?? array()) as $at => $list) {
        if (!empty($list['cut']) && ((($name === 'read_record') && (($args['type'] ?? '') === $list['type'])) || (($name === 'read_module') && (($args['kind'] ?? '') === $list['kind'])))) {
            $aside['lists'][$at]['cut'] = array_values(array_diff($list['cut'], array($id)));
            $aside['lists'][$at]['unread'] = array_values(array_diff((array) ($list['unread'] ?? array()), array($id)));
        }
    }
}

/**
 * What a list has to choose from: each field with how often it is filled
 * and how long, those never filled by name. Pure.
 *
 * @return array fields, never_filled
 */
function ws_side_read_sheet($rows)
{
    $seen = array();

    foreach ($rows as $row) {
        foreach (ws_side_read_flat((array) $row) as $path => $value) {
            $seen += array($path => array(0, 0, ''));
            $text = is_scalar(ws_side_read_cell($value)) ? (string) (is_bool($value) ? ($value ? 'true' : 'false') : ws_side_read_cell($value)) : '';

            if ($text !== '') {
                $seen[$path] = array($seen[$path][0] + 1, max($seen[$path][1], mb_strlen($text)), ($seen[$path][2] !== '') ? $seen[$path][2] : $text);
            }
        }
    }

    $sheet = array('fields' => array(), 'never_filled' => array());

    foreach ($seen as $path => $of) {
        if ($of[0] === 0) {
            $sheet['never_filled'][] = $path;
            continue;
        }

        // Its parts by name, not an address of somebody.
        if ($path === 'delivery_addresses') {
            $sheet['fields'][$path] = 'filled in ' . $of[0] . ' of ' . count($rows) . ', each with line_1, district, city, state, zip, country';
            continue;
        }

        $sheet['fields'][$path] = (($of[0] < count($rows)) ? 'filled in ' . $of[0] . ' of ' . count($rows) . ', ' : '')
            . (($of[1] > 60) ? 'long, ' : '') . 'as ' . mb_substr($of[2], 0, 60);
    }

    return $sheet;
}

/**
 * The fields asked for, each found in the list, by its last name too where
 * one field alone has it, or in read_record; a part of a field that is a list
 * brings the field. Pure.
 *
 * @param string[] $list   paths of the list's rows
 * @param string[] $record paths of the record
 * @return array list, record, unknown
 */
function ws_side_read_fields_found($asked, $list, $record)
{
    $out = array('list' => array(), 'record' => array(), 'unknown' => array());

    foreach ($asked as $name) {
        $under = array_values(array_filter($list, function ($path) use ($name) {
            return (strpos($path, $name . '.') === 0);
        }));
        $last = array_values(array_filter($list, function ($path) use ($name) {
            return (substr($path, -strlen($name) - 1) === '.' . $name);
        }));

        if (in_array($name, $list, true)) {
            $out['list'][] = $name;
        } elseif ($under) {
            $out['list'] = array_merge($out['list'], $under);
        } elseif (count($last) === 1) {
            $out['list'][] = $last[0];
        } elseif (in_array($name, $record, true)) {
            $out['record'][] = $name;
        } elseif (in_array(explode('.', $name)[0], $list, true)) {
            $out['list'][] = explode('.', $name)[0];
        } else {
            $out['unknown'][] = $name;
        }
    }

    $out['list'] = array_values(array_unique($out['list']));
    $out['record'] = array_values(array_unique($out['record']));

    return $out;
}

/**
 * The names given in fields: a list, words with commas, or a list written
 * out as JSON text. Pure.
 *
 * @param mixed $given
 * @return string[]
 */
function ws_side_read_fields_asked($given)
{
    $names = array();

    foreach (array_filter((array) $given, 'is_string') as $part) {
        foreach (explode(',', $part) as $name) {
            $names[] = trim($name, " \t\r\n[]\"'");
        }
    }

    return array_values(array_unique(array_filter($names, 'strlen')));
}

/**
 * What makes two calls the same list: the tool and its arguments, without
 * those that say nothing (drafts that is false, null, an empty text). Pure.
 *
 * @param string $name the tool
 * @param array  $args without fields, limit, skip and cursor
 * @return string
 */
function ws_side_read_list_key($name, $args)
{
    if (empty($args['drafts']) || ($args['drafts'] === 'false')) {
        unset($args['drafts']);
    }

    $args = array_filter($args, function ($value) {
        return ($value !== null) && ($value !== '');
    });
    ksort($args);

    return $name . json_encode($args);
}

/**
 * The passes of a list that looked at the row a new one would begin with.
 * Pure.
 *
 * @param array[] $lists passes gone through
 * @param string  $key   the list's
 * @param int     $skip  rows passed over
 * @param bool    $whole only those that reached the list's end from there
 * @return array[]
 */
function ws_side_read_passes($lists, $key, $skip, $whole = false)
{
    return array_values(array_filter((array) $lists, function ($list) use ($key, $skip, $whole) {
        return ($list['key'] === $key) && ($whole
            ? ($list['whole'] && ($list['looked'] > 0) && ($skip >= $list['from']))
            : ($skip < $list['from'] + max(1, $list['looked'])));
    }));
}

/**
 * Of some fields, those none of the passes read. A pass kept without its
 * fields counts as one that read them all. Pure.
 *
 * @param string[] $fields paths
 * @param array[]  $passes ws_side_read_passes()
 * @return string[]
 */
function ws_side_read_unread($fields, $passes)
{
    foreach ($passes as $pass) {
        $fields = isset($pass['fields']) ? array_values(array_diff($fields, $pass['fields'])) : array();
    }

    return $fields;
}

/**
 * The fields the question names word for word, where one of them stands
 * among those only the record has: there they are overlooked. Pure.
 *
 * @param string   $question
 * @param string[] $list   paths of the list's rows
 * @param string[] $record fields only the record has
 * @return string '' when it names none of those
 */
function ws_side_read_named($question, $list, $record)
{
    $named = function ($paths) use ($question) {
        return array_values(array_filter(array_map('strval', $paths), function ($path) use ($question) {
            return (bool) preg_match('/(?<![\w.])' . preg_quote($path, '/') . '(?!\w)/iu', $question);
        }));
    };
    $more = $named($record);

    return $more ? implode(', ', array_merge($more, array_diff($named($list), array('id', 'name')))) : '';
}

/**
 * Begins a list: its fields told, its few rows at once, or the first rows
 * with the fields asked for. The same rows are gone through again only for
 * a field that was not read of them: each pass reads a new one, and all of
 * them share the request's WS_SIDE_READ_TURNS calls.
 *
 * @param array    $aside  by reference: list, lists, read
 * @param array[]  $before $state['asides_done']
 * @param string   $name   read_site or read_module
 * @param int      $until  a Unix time
 * @return array what the reader is told; same: an earlier side read's result
 */
function ws_side_read_list_open($read, &$aside, $before, $name, $args, $until)
{
    if (isset($aside['list'])) {
        return array('error' => 'One list at a time: call note_found for the rows you have first.');
    }

    $number = function ($key) use ($args) {
        return max(0, (int) (is_scalar($args[$key] ?? null) ? $args[$key] : 0));
    };
    $asked = ws_side_read_fields_asked($args['fields'] ?? array());
    $want = $number('limit');
    $skip = $number('skip');
    $args = array_diff_key($args, array_flip(array('fields', 'limit', 'skip', 'cursor')));
    ksort($args);
    $key = ws_side_read_list_key($name, $args);
    $kind = is_scalar($args['kind'] ?? null) ? (string) $args['kind'] : $name;

    // Of the orders the first page is asked for their addresses too, which a
    // list gives only where they are named: the sheet tells of them as well.
    $page = ws_side_read_page($read, $name, $args + ((($name === 'read_site') && ($kind === 'orders')) ? array('fields' => 'delivery_addresses') : array()), '');

    if (isset($page['answer'])) {
        return ws_ai_answer_shaped($name, $args, ws_side_read_lean($page['answer']), WS_SIDE_READ_ONE);
    }

    if (isset($page['error'])) {
        return array('error' => $page['error']);
    }

    if (!$page['rows']) {
        return array('rows' => array(), 'now' => 'The list is empty.' . (($page['note'] !== '') ? ' ' . $page['note'] : ''));
    }

    // The kinds whose record has more than their list: a product's description, an order's lines.
    $types = array('products' => 'product', 'product_groups' => 'product_group', 'orders' => 'order', 'pages' => 'page');
    $type = ($name === 'read_site') ? ($types[$kind] ?? '') : '';
    $paths = array();

    foreach ($page['rows'] as $row) {
        $paths += ws_side_read_flat($row);
    }

    $found = ws_side_read_fields_found($asked, array_keys($paths), array());
    $record = array();

    if (($type !== '') && (!$asked || $found['unknown'])) {
        $record = array_keys(ws_side_read_record_fields($read('read_record', array('type' => $type, 'id' => (int) ($page['rows'][0]['id'] ?? 0)))));
        // A name the list answers to itself, a total among its totals, is never asked of the record.
        $record = array_values(array_filter($record, function ($field) use ($paths) {
            return !ws_side_read_fields_found(array($field), array_keys($paths), array())['list'];
        }));
        $found = ws_side_read_fields_found($asked, array_keys($paths), $record);
    }

    // A row brings its id and its name by itself: a pass for those alone is none.
    $label = array_search(ws_side_read_row_label($page['rows'][0]), array_map(function ($value) {
        return is_scalar($value) ? (string) $value : '';
    }, $page['rows'][0]), true);
    $named = array_key_exists('delivery_addresses', $paths) ? array('delivery_addresses') : array();
    $columns = array_values(array_diff(array_map('strval', array_keys($paths)), $named));
    $over = array();

    // Too many for one pass: those not read yet come first, and the rest is told.
    if ((count($asked) > WS_SIDE_READ_FIELDS) && !$found['unknown']) {
        $gone = array_reduce((array) $before, function ($lists, $done) {
            return array_merge($lists, (array) ($done['lists'] ?? array()));
        }, (array) ($aside['lists'] ?? array()));
        $gone = ws_side_read_passes($gone, $key, $skip);
        $unread = array_values(array_filter($asked, function ($name) use ($paths, $record, $label, $gone) {
            $of = ws_side_read_fields_found(array($name), array_keys($paths), $record);

            return (bool) ws_side_read_unread(array_diff(array_merge($of['list'], $of['record']), array('id', (string) $label)), $gone);
        }));

        if ($unread) {
            $over = array_slice($unread, WS_SIDE_READ_FIELDS);
            $found = ws_side_read_fields_found(array_slice($unread, 0, WS_SIDE_READ_FIELDS), array_keys($paths), $record);
        }
    }

    $new = array_values(array_diff($asked ? array_merge($found['list'], $found['record']) : $columns, array('id', (string) $label)));
    $passes = $found['unknown'] ? array() : ws_side_read_passes($aside['lists'] ?? array(), $key, $skip);

    if ($passes && (!$asked || !ws_side_read_unread($new, $passes))) {
        $left = $asked ? array() : ws_side_read_unread(array_merge($new, $named, $record), $passes);

        return array('error' => 'You went through this list already: ' . implode(' ', array_map('ws_side_read_looked', $passes)) . ' What you noted from its rows is kept. Where the question needs a field not read yet, go through it again with that in fields; else write the summary.')
            + ($left ? array('not_read_yet' => implode(', ', $left)) : array());
    }

    // What an earlier side read of the request read of these rows stands.
    foreach ($found['unknown'] ? array() : (array) $before as $done) {
        $lists = (array) ($done['lists'] ?? array());
        $passes = ws_side_read_passes($lists, $key, $skip, true);

        if ($passes && ($asked || !$record) && !ws_side_read_unread($new, $passes)) {
            return array('same' => (string) $done['told']);
        }

        foreach ($asked ? $lists : array() as $list) {
            $to = $list['from'] + $list['looked'];

            if ($list['whole'] || ($skip < $list['from']) || ($skip >= $to) || ($list['key'] !== $key) || ws_side_read_unread($new, array($list))) {
                continue;
            }

            if (($want > 0) && ($skip + $want <= $to)) {
                return array('same' => (string) $done['told']);
            }

            // The rows behind the ones it looked at.
            $want = ($want > 0) ? $skip + $want - $to : 0;
            $skip = $to;
        }
    }

    $list = array('key' => $key, 'name' => $name, 'kind' => $kind, 'args' => $args, 'type' => $type, 'fields' => $found['list'], 'record' => $found['record'],
        'cursor' => '', 'offset' => 0, 'pass' => $skip, 'from' => $skip, 'want' => $want, 'total' => $page['total'], 'looked' => 0, 'ids' => array(), 'end' => '', 'cut' => array(), 'over' => $over, 'sums' => array(), 'sum_of' => $found['list']);

    if (in_array('delivery_addresses', $list['fields'], true)) {
        $list['args']['fields'] = 'delivery_addresses';
    }

    $more = array_merge($named, $record);
    $alone = (!$asked || $found['unknown']) ? implode(', ', ws_side_read_alone($read, $name, $args, $page['rows'][0], $record)) : '';
    $alone = ($alone !== '') ? array('only_in_the_single_record' => $alone . ': ' . $name . ' with its id') : array();

    if (!$asked) {
        $rows = array_map(function ($row) {
            return ws_side_read_lean(array_diff_key($row, array('delivery_addresses' => 1)));
        }, array_slice($page['rows'], $skip, ($want > 0) ? $want : null));

        if (($page['next'] === '') && $rows && (mb_strlen((string) json_encode($rows, JSON_UNESCAPED_UNICODE)) <= WS_SIDE_READ_ONE)) {
            foreach ($rows as $row) {
                $list['ids'] += isset($row['id']) && is_scalar($row['id']) ? array((string) $row['id'] => ws_side_read_row_label($row)) : array();
            }

            foreach (array_slice($page['amounts'], $skip, count($rows)) as $place => $amounts) {
                $list['sums'] = ws_side_read_sums_add($list['sums'], $amounts, is_scalar($rows[$place]['status'] ?? null) ? (string) $rows[$place]['status'] : '');
            }

            $list['sum_of'] = array_keys($list['sums']);
            $list['looked'] = count($rows);
            $list['end'] = 'all';
            $list['fields'] = $columns;
            $list['columns'] = $more ? 'but' : 'all';
            ws_side_read_list_close($aside, $list);

            return array_filter(array('order' => $page['order'])) + array('rows' => $rows, 'in_all' => count($rows)) + array_filter(array('added_up_by_the_site' => ws_side_read_sums_told(array_slice($aside['lists'], -1)))) + ($more ? array('more_fields' => implode(', ', $more) . ': call this list again with these in fields') : array()) + $alone + (($page['note'] !== '') ? array('note' => $page['note']) : array());
        }
    }

    if (!$asked || $found['unknown']) {
        // A guest reads the answer: a contact value is kept, not missing.
        $kept = array();

        if ($found['unknown'] && (strpos($page['note'], WS_SIDE_READ_OUTSIDE) !== false)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
            $kept = array_values(array_filter($found['unknown'], 'ws_contact_value_called'));
        }

        return array_filter(array('no_such_field' => implode(', ', array_diff($found['unknown'], $kept)), 'not_given_here' => implode(', ', $kept))) + array_filter(ws_side_read_sheet($page['rows'])) + array_filter(array(
            'more_fields' => implode(', ', $record),
            'the_question_names' => ws_side_read_named((string) ($aside['question'] ?? ''), $columns, $record),
            'order'       => $page['order'],
            'in_all'      => (string) $page['total'],
            'note'        => $page['note'],
        )) + $alone + array('now' => 'Nothing was read yet. Call ' . $name . ' again for this list with fields: all the question is judged by at once, ' . ($record ? 'from more_fields too, ' : '') . 'and no others. Id and name come by themselves.');
    }

    $aside['list'] = $list;

    return array_filter(array(
        'order'           => $page['order'],
        'note'            => $page['note'],
        'left_out_fields' => $over ? implode(', ', $over) . ': only ' . WS_SIDE_READ_FIELDS . ' fields at a time. Go through this list first, then call it again with these where the question needs them.' : '',
    )) + ws_side_read_hand($read, $aside, $until, true);
}

/**
 * One page of a list. Pure but for $read.
 *
 * @return array rows, order, amounts (one for each row), next, total (null: not told), note; or error; or answer, where the kind is no list
 */
function ws_side_read_page($read, $name, $args, $cursor)
{
    $answer = (array) $read($name, array('limit' => 50) + (($cursor !== '') ? array('cursor' => $cursor) : array()) + $args);

    if (isset($answer['error'])) {
        return array('error' => (string) $answer['error']);
    }

    if (!is_array($answer['read']['data'] ?? null)) {
        return ($cursor === '') ? array('answer' => $answer) : array('error' => 'the next page was no list');
    }

    $next = (string) ($answer['read']['next_cursor'] ?? '');
    $rows = array_values(array_filter($answer['read']['data'], 'is_array'));
    $amounts = array();

    foreach ($rows as $place => $row) {
        $amounts[] = (array) ($row[WS_SIDE_READ_AMOUNTS] ?? array());
        unset($rows[$place][WS_SIDE_READ_AMOUNTS]);
    }

    return array(
        'rows'  => $rows,
        'order' => is_string($answer['read']['order'] ?? null) ? $answer['read']['order'] : '',
        'amounts' => $amounts,
        'next'  => ($next === $cursor) ? '' : $next,
        'total' => is_numeric($answer['total'] ?? null) ? (int) $answer['total'] : null,
        'note'  => implode(' ', array_filter(array((string) ($answer['read']['left_out'] ?? ''), (string) ($answer['drafts_note'] ?? ''), is_string($answer['note'] ?? null) ? $answer['note'] : ''), 'strlen')),
    );
}

/**
 * A row's name in the notes. Pure.
 */
function ws_side_read_row_label($row)
{
    foreach (array('order_number', 'number', 'name', 'title', 'label', 'code', 'subject', 'email') as $field) {
        if (is_scalar($row[$field] ?? null) && ((string) $row[$field] !== '')) {
            return mb_substr(trim((string) $row[$field]), 0, 80);
        }
    }

    return '';
}

/**
 * Lays the next rows on the table, as many as fit. A row is known by its
 * id, so one that slid onto the next page is not shown twice; a list whose
 * rows have none is read by their place.
 *
 * @param array    $aside by reference: list, with its table
 * @return array rows and what to do with them; the end of the list when none are left
 */
function ws_side_read_hand($read, &$aside, $until, $first = false)
{
    $list = $aside['list'];
    $rows = array();
    $ids = array();
    $sums = array();
    $cut = array();
    $cut_in = array();
    $length = 0;
    $most = ($list['want'] > 0) ? min(WS_SIDE_READ_ROWS, $list['want'] - $list['looked']) : WS_SIDE_READ_ROWS;
    $full = ($most <= 0);

    while (!$full && ($list['end'] === '')) {
        $page = ws_side_read_page($read, $list['name'], $list['args'], $list['cursor']);

        if (isset($page['error'])) {
            $list['end'] = 'broken';
            $list['why'] = $page['error'];
            break;
        }

        $behind = $list['offset'];

        foreach ($page['rows'] as $place => $row) {
            $id = isset($row['id']) && is_scalar($row['id']) ? (string) $row['id'] : '';

            if (($id !== '') ? isset($list['ids'][$id]) : ($place < $behind)) {
                continue;
            }

            $label = ws_side_read_row_label($row);

            if ($list['pass'] > 0) {
                $list['pass']--;
                $list['offset'] = $place + 1;
                $list['ids'] += ($id !== '') ? array($id => $label) : array();
                continue;
            }

            $full = (count($rows) >= $most) || ($rows && (time() >= $until));

            if ($full) {
                break;
            }

            $id = ($id !== '') ? $id : 'row ' . ($list['from'] + $list['looked'] + count($rows) + 1);
            $flat = ws_side_read_flat($row);
            $shown = array('id' => $id) + ((($label !== '') && ($label !== $id)) ? array('is' => $label) : array());

            foreach ($list['fields'] as $path) {
                $shown[$path] = ($path === 'delivery_addresses') ? ws_side_read_addresses($row[$path] ?? null, $row['billing_address'] ?? null) : ws_side_read_cell($flat[$path] ?? '');
            }

            if ($list['record']) {
                $record = (array) $read('read_record', array('type' => $list['type'], 'id' => (int) $id), WS_SIDE_READ_RAW);
                $more = ws_side_read_record_fields($record);

                foreach ($list['record'] as $path) {
                    $shown[$path] = isset($record['error']) ? '(could not be read)' : ws_side_read_cell($more[$path] ?? '');
                }
            }

            $size = mb_strlen((string) json_encode($shown, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) + 1;
            $full = $rows && ($length + $size > WS_SIDE_READ_LIST);

            if ($full) {
                break;
            }

            $length += $size;
            $rows[] = $shown;
            $of = ws_side_read_cut_fields($shown);
            $cut = array_merge($cut, $of ? array((string) $id) : array());
            $cut_in += $of ? array($id => $of) : array();
            $ids[$id] = $label;
            $list['ids'][$id] = $label;
            $list['texts'] = ws_side_read_texts_seen((array) ($list['texts'] ?? array()), $flat + ($list['record'] ? $more : array()));
            $list['offset'] = $place + 1;
            $sums[] = array($page['amounts'][$place], is_scalar($row['status'] ?? null) ? (string) $row['status'] : '');
        }

        if (!$full) {
            $list['cursor'] = $page['next'];
            $list['offset'] = 0;
            $list['end'] = ($page['next'] === '') ? 'all' : '';
            $full = (count($rows) >= $most) || (time() >= $until);
        }
    }

    if (($list['want'] > 0) && ($list['looked'] + count($rows) >= $list['want']) && ($list['end'] !== 'all')) {
        $list['end'] = 'want';
    }

    $list['cut_in'] = ($list['cut_in'] ?? array()) + $cut_in;
    $list['table'] = array('ids' => array_keys($ids), 'rows' => count($rows), 'amounts' => $sums, 'cut' => $cut, 'some' => ws_side_read_some($rows));
    $aside['list'] = $list;

    if (!$rows && ($list['end'] !== '')) {
        return ws_side_read_list_done($aside);
    }

    $added = $sums ? array_intersect($list['sum_of'], array_keys($sums[0][0])) : array();

    return array('list' => $list['kind'], 'looked_at_before_these' => $list['looked']) + (($list['total'] !== null) ? array('in_all' => $list['total']) : array())
        + ($added ? array('the_site_adds_up' => implode(', ', $added) . ': note no row for a sum') : array()) + array(
        'rows' => $rows,
        'now'  => 'Call note_found with every one of these ' . count($rows) . ' rows that matters to the question; ' . (($list['end'] === '') ? 'the next rows come as its answer' : 'they are the last; for other fields call the list again after it') . '.'
            . ($cut ? ' Where a text ends in "…[cut" and only what follows decides, put the id in open: the text comes whole after the last rows.' : '')
            . ($first ? ' Judge each row by itself. Keep the notes short: they are what is left of the rows.' : '')
            . (($first && in_array('delivery_addresses', $list['fields'], true)) ? ' Note what is missing or wrong in an address, never the address itself unless the question asks for it.' : ''),
    );
}

/**
 * One row of a list with its texts whole: a field of the list from the
 * record read by its id, else from read_record, as the fields only the
 * record has. Pure but for $read.
 *
 * @param callable $read
 * @param array    $list
 * @param string   $id
 * @return array|null null where nothing more than the list showed could be read
 */
function ws_side_read_row_whole($read, $list, $id)
{
    $one = $record = array();

    if ($list['fields']) {
        $answer = (array) $read($list['name'], array('id' => (int) $id) + array_diff_key($list['args'], array('fields' => 1)));
        $body = (array) ($answer['read'] ?? array());
        $one = (!isset($answer['error']) && ((string) ($body['id'] ?? '') === $id)) ? ws_side_read_flat($body) : array();
    }

    if (($list['type'] !== '') && ($list['record'] || array_diff($list['fields'], array_keys($one)))) {
        $record = ws_side_read_record_fields($read('read_record', array('type' => $list['type'], 'id' => (int) $id), WS_SIDE_READ_RAW));
    }

    $label = (string) ($list['ids'][$id] ?? '');
    $row = array('id' => $id) + ((($label !== '') && ($label !== $id)) ? array('is' => $label) : array());
    $fields = array_merge($list['fields'], $list['record']);
    $most = (int) min(WS_SIDE_READ_ONE, WS_SIDE_READ_LIST / max(1, count($fields)));
    $more = false;

    foreach ($fields as $path) {
        // An address is never cut.
        if ($path === 'delivery_addresses') {
            continue;
        }

        $known = array_key_exists($path, $one) ? $one : $record;
        $row[$path] = array_key_exists($path, $known) ? ws_side_read_cell($known[$path], $most) : '(could not be read)';
        $more = $more || (array_key_exists($path, $known) && ws_side_read_is_cut(array(ws_side_read_cell($known[$path]))));
    }

    return $more ? $row : null;
}

/**
 * Lays the rows the reader left open on the table once more, their texts
 * whole, after the last rows of the list. Those that cannot be read, or are
 * more than WS_SIDE_READ_WHOLE, stay open.
 *
 * @param callable $read
 * @param array    $aside by reference: list, with open (id => tried)
 * @param int      $until a Unix time
 * @return array rows and what to do with them; empty when there are none
 */
function ws_side_read_hand_whole($read, &$aside, $until)
{
    $list = $aside['list'];
    $rows = $cut = array();
    $length = 0;

    foreach ((array) ($list['open'] ?? array()) as $id => $tried) {
        $id = (string) $id;

        if (($list['opened'] ?? 0) >= WS_SIDE_READ_WHOLE || ($rows && (time() >= $until))) {
            break;
        }

        if ($tried) {
            continue;
        }

        $row = ws_side_read_row_whole($read, $list, $id);
        $size = mb_strlen((string) json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) + 1;

        if ($rows && ($length + $size > WS_SIDE_READ_LIST)) {
            break;
        }

        $list['open'][$id] = true;

        if ($row === null) {
            continue;
        }

        $length += $size;
        $rows[] = $row;
        $list['opened'] = ($list['opened'] ?? 0) + 1;
        $cut = array_merge($cut, ws_side_read_cut_fields($row) ? array($id) : array());
    }

    if ($rows) {
        $list['table'] = array('ids' => array_column($rows, 'id'), 'rows' => 0, 'amounts' => array(), 'cut' => $cut, 'whole' => true);
    }

    $aside['list'] = $list;

    return $rows ? array(
        'list' => $list['kind'],
        'rows' => $rows,
        'now'  => 'These are the ' . count($rows) . ' rows you left open, their texts whole. Call note_found with what each says now; it takes the place of what you noted from the cut text.'
            . ($cut ? ' Where a text still ends in "…[cut", give a yes only if what is shown settles it: any other stays open.' : ''),
    ) : array();
}

/**
 * Takes the reader's notes and moves the list on. A note counts only for a
 * record that was shown; an order's number is taken for its id.
 *
 * @param array    $aside by reference: found, remarks, words, list, lists
 * @param array    $args  found, rest, open, remarks, enough
 * @param int      $left  model calls left after this one
 * @param bool     $fresh the rows on the table came in this same turn, unseen
 * @param bool     $words the reader wrote its findings as plain words, in remarks
 * @return array what the reader is told
 */
function ws_side_read_noted($read, &$aside, $args, $left, $until, $fresh = false, $words = false)
{
    $kind = (string) ($aside['list']['kind'] ?? '');
    $shown = $fresh ? array_diff_key($aside['list']['ids'], array_flip($aside['list']['table']['ids'])) : (array) ($aside['list']['ids'] ?? array());
    $kept = 0;
    $not = array();

    if (!$kind) {
        foreach ((array) ($aside['lists'] ?? array()) as $list) {
            $shown += $list['ids'];
            $kind = (string) $list['kind'];
        }

        foreach ((array) ($aside['read'] ?? array()) as $ids) {
            foreach ($ids as $id) {
                $shown += array((string) preg_replace('/^.*:/', '', (string) $id) => '');
            }
        }
    }

    // Once the lists are gone through a note may be on a record of any of them:
    // its kind is that of the one list its id stands in.
    $kinds = array();

    foreach (isset($aside['list']) ? array() : (array) ($aside['lists'] ?? array()) as $list) {
        foreach (array_keys($list['ids']) as $id) {
            $kinds[$id][(string) $list['kind']] = true;
        }
    }

    $pass = count((array) ($aside['lists'] ?? array()));
    $by_label = array();

    foreach ($shown as $id => $label) {
        $by_label += ($label !== '') ? array($label => (string) $id) : array();
    }

    $meant = function ($given) use ($shown, $by_label) {
        $id = is_scalar($given) ? trim((string) preg_replace('/^<?#(?:[a-z_]+:)?|>$/', '', trim((string) $given))) : '';

        return isset($shown[$id]) ? $id : ($by_label[$id] ?? '');
    };

    foreach (is_array($args['found'] ?? null) ? $args['found'] : array() as $one) {
        $note = is_array($one) && is_scalar($one['note'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', (string) $one['note'])) : '';
        $id = is_array($one) ? $meant($one['id'] ?? null) : '';

        if ($id === '') {
            $not[] = is_array($one) && is_scalar($one['id'] ?? null) ? mb_substr((string) $one['id'], 0, 40) : '?';
            continue;
        }

        $of = isset($aside['list']) ? array($kind => true) : ($kinds[$id] ?? array());
        $kind_of = (count($of) === 1) ? (string) key($of) : $kind;

        // A later pass reads other fields: its note stands beside the earlier one.
        $had = ($aside['found'][$kind_of . ':' . $id] ?? array()) + array('pass' => $pass, 'before' => '', 'note' => '');
        // One opened whole has said more than the row its earlier note was made from.
        $before = isset($aside['opened'][$kind_of . ':' . $id]) ? '' : (($had['pass'] === $pass) ? $had['before'] : (($had['note'] !== '') ? $had['note'] . '; ' : ''));
        $aside['found'][$kind_of . ':' . $id] = array('id' => $id, 'kind' => (count($of) === 1) ? $kind_of : '', 'is' => (string) $shown[$id], 'note' => $before . mb_substr($note, 0, WS_SIDE_READ_NOTE), 'before' => $before, 'pass' => $pass)
            // of: the pass the yes or no was given in, where that was an earlier one.
            + (is_bool($one['yes'] ?? null) ? array('yes' => $one['yes']) : (isset($had['yes']) ? array('yes' => $had['yes'], 'of' => $had['of'] ?? $had['pass']) : array()));
        $kept++;
    }

    $remark = ws_side_read_remark(is_scalar($args['remarks'] ?? null) ? (string) $args['remarks'] : '');
    $rest = ws_side_read_rest($args['rest'] ?? null);
    $rest = ($rest === null) ? ws_side_read_rest($remark['given']['rest'] ?? null) : $rest;
    $asked = (array) ($aside['list']['rest_asked'] ?? array());
    $enough = !empty($args['enough']) || (($remark['given']['enough'] ?? '') === 'true') || !empty($asked['enough']);
    $doubt = array();

    if (($rest === true) && isset($aside['list']) && !$fresh && !$asked && ($left >= 3)) {
        $doubt = ws_side_read_rest_doubted($aside, $kind, $pass, $args, array_filter(array_map($meant, (array) ($args['open'] ?? array())), 'strlen'));
        // Written with the answer to the question about it.
        $rest = $doubt ? null : $rest;
    }

    // A yes or no of an earlier pass that read the same text to its end stands
    // where this one shows that text cut: only a new note takes its place.
    $stands = function ($id) use (&$aside, $kind, $pass) {
        $had = $aside['found'][$kind . ':' . $id] ?? array();

        return isset($had['yes']) && (($had['of'] ?? $had['pass']) !== $pass)
            && ws_side_read_read_to_its_end($aside['lists'] ?? array(), $kind, (string) $id, (array) ($aside['list']['cut_in'][$id] ?? array()));
    };

    // Rows only their whole text decides are neither yes nor no until then.
    $whole = !empty($aside['list']['table']['whole']);
    $open = $asked ? array_map('strval', array_keys((array) ($aside['list']['open'] ?? array()), false, true)) : array();

    if (isset($aside['list']) && !$whole) {
        $cut = array_map('strval', array_merge((array) ($aside['list']['cut'] ?? array()), $fresh ? array() : (array) ($aside['list']['table']['cut'] ?? array())));

        foreach (array_filter(array_map($meant, (array) ($args['open'] ?? array())), 'strlen') as $id) {
            $open[] = (string) $id;

            if (in_array((string) $id, $cut, true)) {
                $aside['list']['open'] = ($aside['list']['open'] ?? array()) + array($id => false);

                if (!$stands($id)) {
                    unset($aside['found'][$kind . ':' . $id]['yes']);
                }
            }
        }
    }

    // Longer than what was shown: only a yes can rest on a part of a text.
    foreach (($whole && !$fresh) ? (array) $aside['list']['table']['cut'] : array() as $id) {
        if (empty($aside['found'][$kind . ':' . $id]['yes'])) {
            $open[] = (string) $id;
            unset($aside['found'][$kind . ':' . $id]['yes']);
        }
    }

    // Nor does the rest of a part say anything of those.
    foreach (($whole || !isset($aside['list'])) ? array() : (array) ($aside['list']['table']['ids'] ?? array()) as $id) {
        if ($stands($id)) {
            $open[] = (string) $id;
        }
    }

    $sure = ($rest === true);

    // Beside its own yes notes a rest that adds most of the rows is no count.
    if ($sure && isset($aside['list']) && !$fresh && (ws_side_read_own_yes($aside, $kind, $pass) > 0) && ws_side_read_rest_most($aside, $kind, $pass, $open)) {
        $rest = null;
        $aside['rest_left'] = true;
    }

    // The rows on the table that were not noted, where the reader says what they are.
    if (($rest !== null) && isset($aside['list']) && !$fresh) {
        foreach ($aside['list']['table']['ids'] as $id) {
            $had = $aside['found'][$kind . ':' . $id] ?? array('id' => (string) $id, 'kind' => $kind, 'is' => (string) ($aside['list']['ids'][$id] ?? ''), 'note' => '', 'before' => '', 'pass' => -1);

            if (!in_array((string) $id, $open, true) && (($had['pass'] !== $pass) || ($whole && !isset($had['yes'])))) {
                $aside['found'][$kind . ':' . $id] = array('yes' => $rest, 'pass' => $pass, 'rest' => true) + array_diff_key($had, array('of' => 1));
            }
        }
    }

    if ($remark['text'] !== '') {
        $aside[$words ? 'words' : 'remarks'][] = mb_substr($remark['text'], 0, 1500);
    }

    $said = array('kept' => $kept) + ($not ? array('not_among_the_rows_shown' => implode(', ', array_slice($not, 0, 20))) : array());

    if (!isset($aside['list']) || $fresh) {
        return $said + array('now' => $fresh ? 'The next rows are in the answer before this one.' : 'Read on where the question needs more, or write the summary.');
    }

    if ($doubt) {
        $aside['list']['rest_asked'] = array('enough' => $enough, 'asked' => true);

        return $said + $doubt;
    }

    $aside['rest_sure'] = !empty($aside['rest_sure']) || ($asked && $sure);

    $list = &$aside['list'];
    unset($list['rest_asked']);
    $list['looked'] += $list['table']['rows'];
    $list['cut'] = array_merge(array_diff((array) ($list['cut'] ?? array()), $whole ? $list['table']['ids'] : array()), (array) ($list['table']['cut'] ?? array()));

    // Noted from their whole texts, they are open no more.
    if ($whole) {
        $list['open'] = array_diff_key($list['open'], array_flip(array_diff($list['table']['ids'], $open)));
    }

    foreach ((array) ($list['table']['amounts'] ?? array()) as $one) {
        $list['sums'] = ws_side_read_sums_add($list['sums'], $one[0], $one[1]);
    }

    $list['table'] = array('ids' => array(), 'rows' => 0, 'amounts' => array());

    if (($list['end'] === '') && $enough) {
        $list['end'] = 'enough';
    }

    // One call to note the next rows and one to sum up.
    if (($list['end'] === '') && ($left < 2)) {
        $list['end'] = 'turns';
    }

    $more = ($list['end'] === '');
    unset($list);

    if ($more) {
        return $said + ws_side_read_hand($read, $aside, $until);
    }

    $opened = ($left >= 2) ? ws_side_read_hand_whole($read, $aside, $until) : array();

    return $said + ($opened ? $opened : ws_side_read_list_done($aside));
}

/**
 * A few rows of a table, spread over it, to ask the reader about. Pure.
 *
 * @param array[] $rows
 * @return array[]
 */
function ws_side_read_some($rows)
{
    $rows = array_values((array) $rows);
    $step = max(1, count($rows) / WS_SIDE_READ_SOME);
    $some = array();

    for ($at = 0; $at < count($rows); $at += $step) {
        $some[] = $rows[(int) $at];
    }

    return $some;
}

/**
 * How many records of this pass the reader noted with a yes and words of
 * their own; 0 once it noted one with a no, as its notes are the exceptions
 * then. Pure.
 *
 * @param array  $aside
 * @param string $kind
 * @param int    $pass  lists gone through before
 * @return int
 */
function ws_side_read_own_yes($aside, $kind, $pass)
{
    $yes = 0;

    foreach ((array) ($aside['found'] ?? array()) as $one) {
        if (($one['pass'] === $pass) && ($one['kind'] === $kind) && empty($one['rest']) && ($one['note'] !== '') && isset($one['yes'])) {
            if (!$one['yes']) {
                return 0;
            }

            $yes++;
        }
    }

    return $yes;
}

/**
 * The rows on the table a rest would mark, where they are more than half of
 * them; not for rows shown once more with their texts whole. Pure.
 *
 * @param array    $aside
 * @param string   $kind
 * @param int      $pass
 * @param string[] $open  ids left open
 * @return string[]
 */
function ws_side_read_rest_most($aside, $kind, $pass, $open)
{
    $table = (array) $aside['list']['table'];

    if (!empty($table['whole'])) {
        return array();
    }

    $marks = array_values(array_filter(array_diff(array_map('strval', $table['ids']), array_map('strval', $open)), function ($id) use ($aside, $kind, $pass) {
        return ($aside['found'][$kind . ':' . $id]['pass'] ?? -1) !== $pass;
    }));

    return (2 * count($marks) > count($table['ids'])) ? $marks : array();
}

/**
 * The question back where rest would mark more than half of the rows on the
 * table as the answer and no note says of one that it is not: that is what a
 * value given the wrong way round looks like. A note with a no shows that the
 * reader means its exceptions, and a value it confirmed once stands. Only a
 * few of the rows are shown again. Pure.
 *
 * @param array    $aside
 * @param string   $kind
 * @param int      $pass  lists gone through before
 * @param array    $args  the reader's
 * @param string[] $open  ids it left open
 * @return array rows and what is asked; empty where nothing is to be asked
 */
function ws_side_read_rest_doubted($aside, $kind, $pass, $args, $open)
{
    $table = (array) $aside['list']['table'];

    if (!empty($aside['rest_sure']) || in_array(false, array_column(array_filter((array) ($args['found'] ?? array()), 'is_array'), 'yes'), true)) {
        return array();
    }

    $marks = ws_side_read_rest_most($aside, $kind, $pass, $open);

    if (!$marks) {
        return array();
    }

    $own = ws_side_read_own_yes($aside, $kind, $pass);
    $rows = array();
    $length = 0;

    foreach ((array) ($table['some'] ?? array()) as $row) {
        $length += mb_strlen((string) json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        if (count($rows) >= WS_SIDE_READ_SOME_SHOWN || ($rows && ($length > WS_SIDE_READ_SOME_ROOM))) {
            break;
        }

        if (in_array((string) $row['id'], $marks, true)) {
            $rows[] = $row;
        }
    }

    return ($rows ? array('rows' => $rows) : array()) + array(
        'now' => 'Your rest is not written yet. As in_the_answer it says of each of the ' . count($marks) . ' rows you did not note that it is one of those the question asks for'
            . ($rows ? '; ' . ((count($rows) === 1) ? 'one' : count($rows)) . ' of them ' . ((count($rows) === 1) ? 'is' : 'are') . ' here again' : '') . '. '
            . ($own ? 'You noted ' . $own . ' with yes yourself: where those are the answer, the rows you did not note are not_in_the_answer. ' : '') . 'Read what a record is judged by once more and call note_found with rest: in_the_answer if such a row answers it with yes, not_in_the_answer if it does not. Your notes are kept.',
    );
}

/**
 * The fields of a record that hold a text, counted: words with spaces, of
 * some length, so no number, date or address of a file. Pure.
 *
 * @param array $seen path => rows it was filled in
 * @param array $flat ws_side_read_flat(), of a list's row and its record
 * @return array
 */
function ws_side_read_texts_seen($seen, $flat)
{
    foreach ($flat as $path => $value) {
        // A text of any length is looked at by its first part.
        $text = is_string($value) ? ws_side_read_cell($value) : '';

        if (is_string($text) && (mb_strlen($text) >= WS_SIDE_READ_WORDS) && (substr_count($text, ' ') >= 5)) {
            $seen[$path] = ($seen[$path] ?? 0) + 1;
        }
    }

    return $seen;
}

/**
 * The texts the rows of a list have in fields no pass read, for the request:
 * "none speaks of it" was said of a field that was never read. '' where no
 * text was read, as the question is about none then. Pure.
 *
 * @param array[] $lists $aside['lists']
 * @return string
 */
function ws_side_read_texts_left($lists)
{
    $of = array();

    foreach ((array) $lists as $list) {
        $key = (string) ($list['key'] ?? '');
        $of += array($key => array('kind' => str_replace('_', ' ', (string) ($list['kind'] ?? '')), 'looked' => 0, 'texts' => array(), 'read' => array()));
        $of[$key]['looked'] = max($of[$key]['looked'], (int) ($list['looked'] ?? 0));
        $of[$key]['read'] = array_merge($of[$key]['read'], (array) ($list['fields'] ?? array()));

        foreach ((array) ($list['texts'] ?? array()) as $path => $rows) {
            $of[$key]['texts'][$path] = max($of[$key]['texts'][$path] ?? 0, $rows);
        }
    }

    $told = '';

    foreach ($of as $one) {
        $read = array_flip($one['read']);
        $left = array_diff_key($one['texts'], $read);

        if (!$left || !array_intersect_key($one['texts'], $read)) {
            continue;
        }

        arsort($left);
        $names = array();

        foreach (array_slice($left, 0, 6, true) as $path => $rows) {
            $names[] = $path . ' (' . $rows . ' of ' . $one['looked'] . ')';
        }

        $told .= ' Texts of these ' . $one['kind'] . ' that are filled and were not read: ' . implode(', ', $names) . ((count($left) > 6) ? ' and ' . (count($left) - 6) . ' more' : '')
            . '. Where your answer rests on what a text says, name the texts that were read and say that these were not.';
    }

    return $told;
}

/**
 * Closes the list on the way. Pure.
 *
 * @param array $aside by reference
 * @return array what the reader is told
 */
function ws_side_read_list_done(&$aside)
{
    $list = $aside['list'];
    unset($aside['list']);
    ws_side_read_list_close($aside, $list);

    $ids = ws_side_read_ids_told($list);

    return array('done' => ws_side_read_looked(end($aside['lists'])))
        + (($ids !== '') ? array('ids_to_open_one' => $ids) : array())
        + ((!empty($list['cut']) && (count($list['cut']) < $list['looked'])) ? array('ids_with_a_cut_text' => ws_side_read_ids_told(array('looked' => count($list['cut']), 'ids' => array_intersect_key($list['ids'], array_flip($list['cut']))))) : array())
        + (!empty($list['over']) ? array('not_read_yet' => implode(', ', $list['over'])) : array())
        + array_filter(array('added_up_by_the_site' => ws_side_read_sums_told(array_slice($aside['lists'], -1))))
        + array('now' => 'Write the summary, unless the question needs another read; for fields of this list not read yet call it again with them.');
}

/**
 * Keeps a list as gone through and counts its records. Pure.
 *
 * @param array $aside by reference: lists, read
 */
function ws_side_read_list_close(&$aside, $list)
{
    // Rows still on the table were handed out, not judged; those shown a
    // second time, whole, were looked at and stay open.
    $new = empty($list['table']['whole']) ? (array) ($list['table']['ids'] ?? array()) : array();

    if (($list['end'] === '') || $new) {
        $list['end'] = 'turns';
    }

    // One that kept the yes or no of an earlier pass was judged.
    $list['unread'] = array_values(array_filter(array_map('strval', array_keys((array) ($list['open'] ?? array()))), function ($id) use ($aside, $list) {
        return !isset($aside['found'][$list['kind'] . ':' . $id]['yes']);
    }));

    foreach ($new as $id) {
        unset($list['ids'][$id]);
    }

    if ($list['looked'] > 0) {
        $rows = array();

        foreach (array_keys(array_slice($list['ids'], -$list['looked'], null, true)) as $id) {
            $rows[] = array('id' => (string) $id);
        }

        foreach (ws_side_read_things($list['name'], $list['args'], array('read' => array('data' => $rows))) as $kind => $ids) {
            $aside['read'][$kind] = array_values(array_unique(array_merge((array) ($aside['read'][$kind] ?? array()), $ids)));
        }
    }

    $aside['lists'][] = array_intersect_key($list, array_flip(array('key', 'kind', 'from', 'looked', 'total', 'want', 'end', 'why', 'ids', 'sums', 'sum_of', 'type', 'cut', 'unread', 'texts')))
        + array('whole' => ($list['end'] === 'all'), 'fields' => array_merge($list['fields'], $list['record']))
        + array_intersect_key($list, array('columns' => 1));
}

/**
 * A list gone through, in the site's words: how many were looked at, which
 * part of how many, and what was read of each. Pure.
 */
function ws_side_read_looked($list)
{
    $of = str_replace('_', ' ', (string) $list['kind']);
    $all = is_int($list['total'] ?? null) ? $list['total'] : 0;
    $to = $list['from'] + $list['looked'];
    $read = !isset($list['fields']) ? '' : ' Read of each: ' . (isset($list['columns'])
        ? 'every column of the list' . (($list['columns'] === 'all') ? '' : ', not those it gives only when named')
        : implode(', ', $list['fields']) . ', nothing else') . '.';
    $cut = count((array) ($list['cut'] ?? array()));
    $read .= $cut ? ' In ' . (($cut === $list['looked']) ? 'all' : $cut) . ' of them a text goes on after the ' . WS_SIDE_READ_TEXT . ' characters that were read: say so where what follows could change the answer.' : '';
    $unread = count((array) ($list['unread'] ?? array()));
    $read .= $unread ? ' ' . $unread . ' of them ' . (($unread === 1) ? 'was' : 'were') . ' not judged, as the text that decides was not read to its end: neither yes nor no.' : '';
    $rows = ($list['from'] > 0) ? 'numbers ' . ($list['from'] + 1) . ' to ' . $to : (string) $list['looked'];

    if ($list['looked'] === 0) {
        return 'None of the ' . $of . (($list['from'] > 0) ? ' after the first ' . $list['from'] : '') . ' were looked at' . (($list['end'] === 'all') ? ', as there are none.' : '.');
    }

    if ($list['end'] === 'all') {
        return (($list['from'] > 0) ? 'Of ' . $to . ' ' . $of . ', ' . $rows . ' were looked at, the last of the list.' : 'All ' . $list['looked'] . ' ' . $of . ' were looked at.') . $read;
    }

    return (($list['end'] === 'want') ? 'The ' . $list['want'] . ' ' . $of . ' asked for were looked at' : 'Only a part was looked at: ' . $rows . ' of ' . (($all > $to) ? $all . ' ' : 'more ') . $of)
        . (($list['end'] === 'broken') ? ', as the next could not be read (' . $list['why'] . ')' : '')
        . (($list['end'] === 'enough') ? ', as the rest could not change the answer' : '') . '.' . $read;
}

/**
 * A record in what the request is told. One named by a number has its tag
 * written out: beside a bare id the number was put into the tag, which then
 * opens nothing or another customer's order. A record with a name keeps its id
 * and name, which are shorter. Pure.
 *
 * @param string $kind the list's
 * @param string $id
 * @param string $is   ws_side_read_row_label()
 * @return string
 */
function ws_side_read_row_named($kind, $id, $is)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_tags.php');

    $type = ctype_digit($id) ? (ws_ai_rt_types()[$kind] ?? '') : '';
    $numbered = in_array($kind, array('orders', 'invoices', 'quotes', 'waybills', 'receipts'), true);

    if (($type !== '') && ($numbered || ctype_digit($is))) {
        return '<#' . $type . ':' . $id . '>' . (($is === '') ? '' : ($numbered ? ' number ' . $is : ' (' . $is . ')'));
    }

    return $id . ((($is !== '') && ($is !== $id)) ? ' (' . $is . ')' : '');
}

/**
 * The orders a side read looked at, by id, with the number of each, for
 * ws_answer_aside_numbers_said(). Pure.
 *
 * @param array $aside lists, with their ids
 * @return string[] id => number
 */
function ws_side_read_order_numbers($aside)
{
    $out = array();

    foreach ((array) ($aside['lists'] ?? array()) as $list) {
        if (($list['kind'] === 'orders') && ($list['looked'] > 0)) {
            $out += array_filter(array_slice((array) ($list['ids'] ?? array()), -$list['looked'], null, true), function ($number) {
                return ctype_digit((string) $number);
            });
        }
    }

    return $out;
}

/**
 * The rows that were looked at and have no note, by id and name. Pure.
 *
 * @param array $aside lists, with their ids, and found
 * @return string[]
 */
function ws_side_read_unnoted($aside)
{
    $out = array();

    foreach ((array) ($aside['lists'] ?? array()) as $list) {
        foreach (($list['looked'] > 0) ? array_slice((array) ($list['ids'] ?? array()), -$list['looked'], null, true) : array() as $id => $is) {
            if (!isset($aside['found'][$list['kind'] . ':' . $id]) && !in_array((string) $id, (array) ($list['unread'] ?? array()), true)) {
                $out[$list['kind'] . ':' . $id] = ws_side_read_row_named((string) $list['kind'], (string) $id, (string) $is);
            }
        }
    }

    return array_values($out);
}

/**
 * The rows only their whole text decides that were not read whole, by id and
 * name. Pure.
 *
 * @param array $aside lists, with their ids
 * @return string[]
 */
function ws_side_read_unjudged($aside)
{
    $out = array();

    foreach ((array) ($aside['lists'] ?? array()) as $list) {
        foreach ((array) ($list['unread'] ?? array()) as $id) {
            $out[$list['kind'] . ':' . $id] = ws_side_read_row_named((string) $list['kind'], (string) $id, (string) ($list['ids'][$id] ?? ''));
        }
    }

    return array_values($out);
}

/**
 * Names in one line, as far as they fit. Pure.
 *
 * @param string[] $names
 * @return string
 */
function ws_side_read_names_told($names)
{
    $told = '';

    foreach ($names as $place => $one) {
        if (mb_strlen($told . $one) > WS_SIDE_READ_UNNOTED) {
            return $told . ' and ' . (count($names) - $place) . ' more';
        }

        $told .= (($told !== '') ? ', ' : '') . $one;
    }

    return $told;
}

/**
 * Remembers a record of a list gone through that was opened whole: it is
 * noted anew before anything else is read. Pure.
 *
 * @param array  $aside by reference: opened
 * @param string $name  the tool
 * @param array  $args  its arguments
 */
function ws_side_read_opened(&$aside, $name, $args)
{
    $id = is_scalar($args['id'] ?? null) ? (string) (int) $args['id'] : '';

    foreach ((array) ($aside['lists'] ?? array()) as $list) {
        $of = ($name === 'read_record') ? (string) ($list['type'] ?? '') : (string) $list['kind'];

        if (($of !== '') && ($of === (string) ($args[($name === 'read_record') ? 'type' : 'kind'] ?? '')) && isset($list['ids'][$id])) {
            $aside['opened'][$list['kind'] . ':' . $id] = true;
        }
    }
}

/**
 * How many records the question asks for, by the yes of the notes: the
 * number of notes is not that number. '' where they carry none. Pure.
 *
 * @param array[] $found
 * @return string
 */
function ws_side_read_counted($found)
{
    $said = array_column($found, 'yes');
    $yes = count(array_filter($said));

    return $said ? ' Of the records noted ' . $yes . ' are among those the question asks for (yes) and ' . (count($said) - $yes) . ' are not (no)'
        . ((count($said) < count($found)) ? '; of ' . (count($found) - count($said)) . ' it was not said' : '') . '.' : '';
}

/**
 * The notes kept so far, one a line, as many as fit. Pure.
 *
 * @param int     $room  characters
 * @return array lines, how many were left out
 */
function ws_side_read_notes_told($found, $room)
{
    $lines = '';
    $left = count($found);

    // Those the question asks for first: they are what a cut must not reach.
    $rank = function ($one) {
        return !isset($one['yes']) ? 1 : ($one['yes'] ? 0 : 2);
    };
    $sorted = array();

    foreach (array(0, 1, 2) as $of) {
        foreach ($found as $one) {
            if ($rank($one) === $of) {
                $sorted[] = $one;
            }
        }
    }

    foreach ($sorted as $one) {
        $name = ws_side_read_row_named((string) ($one['kind'] ?? ''), (string) $one['id'], (string) $one['is']);
        // A bare no was taken for a row that had not been read.
        $said = !isset($one['yes']) ? '' : ($one['yes'] ? ' yes' : (($one['note'] === '') ? ' looked at, no' : ' no'));
        $line = '- ' . $name . ((($said !== '') && ((strpos($name, '<#') === 0) || ($said === ' looked at, no'))) ? ',' : '') . $said . (($one['note'] !== '') ? ': ' . $one['note'] : '') . "\n";

        if (mb_strlen($lines) + mb_strlen($line) > $room) {
            break;
        }

        $lines .= $line;
        $left--;
    }

    return array(rtrim($lines), $left);
}
