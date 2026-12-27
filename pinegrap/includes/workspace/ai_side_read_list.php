<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how a side read (ai_side_read.php) goes through a long list:
 * the reader names the fields it needs, the site hands out the rows some at
 * a time, and what is found in them is given to note_found and kept outside
 * the conversation, in $aside['found']. The rows are put away after that,
 * so each is sent to the model once and none is lost with them. The reader
 * never holds a cursor and never counts.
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

/** The fields one list may be read with. */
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
    foreach ($tools as &$tool) {
        if (!in_array($tool['function']['name'] ?? '', array('read_site', 'read_module'), true)) {
            continue;
        }

        $parameters = (array) ($tool['function']['parameters'] ?? array());
        $properties = (array) ($parameters['properties'] ?? array());
        unset($properties['cursor']);
        $properties['fields'] = array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'For a list: the few fields the question needs. Leave it out once to be told which there are.');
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
 */
function ws_side_read_note_tool()
{
    return array('type' => 'function', 'function' => array(
        'name'        => 'note_found',
        'description' => 'Keep what you found in the records you were shown, then get the next rows of the list. The site keeps the notes and does the counting. Leave out every record the question is not about.',
        'parameters'  => array(
            'type'       => 'object',
            'properties' => array(
                'found'   => array('type' => 'array', 'description' => 'One entry for each record that matters to the question; empty when none does.', 'items' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'id'   => array('type' => 'string', 'description' => 'the id in its row'),
                        'note' => array('type' => 'string', 'description' => 'the finding with its figure, in a few words'),
                    ),
                    'required'   => array('id', 'note'),
                )),
                'remarks' => array('type' => 'string', 'description' => 'What holds for no single record, in a sentence.'),
                'enough'  => array('type' => 'boolean', 'description' => 'true when the question is answered and the rows still to come cannot change it'),
            ),
            'required'   => array('found'),
        ),
    ));
}

/**
 * A list route's answer for the reader: every row of the page, where the
 * request's own read hands on what fits its answer (ws_ai_reads_run_fit()).
 * The first page counts the list too, where the route can. Pure but for $run.
 *
 * @param array    $params the route's
 * @return array status, body and total, where it was counted
 */
function ws_side_read_whole($run, $query, $params)
{
    if (!isset($query['cursor']) && in_array('include_count', array_column((array) $params, 'name'), true)) {
        $query['include_count'] = '1';
    }

    $done = call_user_func($run, $query);

    return $done + (is_numeric($done['body']['page']['total'] ?? null) ? array('total' => (int) $done['body']['page']['total']) : array());
}

/**
 * A row's fields by path (totals.total); a list stays one field. An amount
 * is there as it is written, not a second time in minor units. Pure.
 *
 * @return array path => value
 */
function ws_side_read_flat($row, $before = '')
{
    $out = array();

    foreach ((array) $row as $key => $value) {
        if ((substr((string) $key, -6) === '_minor') && array_key_exists(substr((string) $key, 0, -6), $row)) {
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

/**
 * The fields read_record adds to a row, by path. Pure.
 *
 * @return array path => value
 */
function ws_side_read_record_fields($answer)
{
    $answer = isset($answer['error']) ? array() : (array) $answer;
    $fields = (array) ($answer['fields'] ?? array()) + array_diff_key($answer, array_flip(array('fields', 'tag', 'name', 'about', 'status', 'can_now', 'open_to', 'search_engines')));

    return ws_side_read_flat($fields);
}

/**
 * A field as the reader sees it: a text without its markup and spaces, a
 * long one cut with its whole length said. Pure.
 */
function ws_side_read_cell($value)
{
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

    return ($length > WS_SIDE_READ_TEXT) ? mb_substr($value, 0, WS_SIDE_READ_TEXT) . ' …[cut, ' . $length . ' characters in all]' : $value;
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

        $sheet['fields'][$path] = (($of[0] < count($rows)) ? 'filled in ' . $of[0] . ' of ' . count($rows) . ', ' : '')
            . (($of[1] > 60) ? 'long, ' : '') . 'as ' . mb_substr($of[2], 0, 60);
    }

    return $sheet;
}

/**
 * The fields asked for, each found in the list, by its last name too where
 * one field alone has it, or in read_record. Pure.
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
        } else {
            $out['unknown'][] = $name;
        }
    }

    $out['list'] = array_values(array_unique($out['list']));
    $out['record'] = array_values(array_unique($out['record']));

    return $out;
}

/**
 * Begins a list: its fields told, its few rows at once, or the first rows
 * with the fields asked for. A list already gone through is not read again.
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
    $asked = is_string($args['fields'] ?? null) ? explode(',', $args['fields']) : (array) ($args['fields'] ?? array());
    $asked = array_slice(array_values(array_unique(array_filter(array_map('trim', array_filter($asked, 'is_string')), 'strlen'))), 0, WS_SIDE_READ_FIELDS);
    $want = $number('limit');
    $skip = $number('skip');
    $args = array_diff_key($args, array_flip(array('fields', 'limit', 'skip', 'cursor')));
    ksort($args);
    $key = $name . json_encode($args);
    $kind = is_scalar($args['kind'] ?? null) ? (string) $args['kind'] : $name;

    foreach ((array) ($aside['lists'] ?? array()) as $list) {
        if (($list['key'] === $key) && ($skip < $list['from'] + max(1, $list['looked']))) {
            return array('error' => 'You went through this list already: ' . ws_side_read_looked($list) . ' Your notes are kept. Read a single record again where you must, or write the summary.');
        }
    }

    foreach ((array) $before as $done) {
        foreach ((array) ($done['lists'] ?? array()) as $list) {
            $to = $list['from'] + $list['looked'];

            if (($list['key'] !== $key) || ($list['looked'] === 0) || ($skip < $list['from']) || (($skip >= $to) && !$list['whole'])) {
                continue;
            }

            if ($list['whole'] || (($want > 0) && ($skip + $want <= $to))) {
                return array('same' => (string) $done['told']);
            }

            // The rows behind the ones an earlier side read looked at.
            $want = ($want > 0) ? $skip + $want - $to : 0;
            $skip = $to;
        }
    }

    $page = ws_side_read_page($read, $name, $args, '');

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
        $record = array_values(array_diff($record, array_keys($paths)));
        $found = ws_side_read_fields_found($asked, array_keys($paths), $record);
    }

    $list = array('key' => $key, 'name' => $name, 'kind' => $kind, 'args' => $args, 'type' => $type, 'fields' => $found['list'], 'record' => $found['record'],
        'cursor' => '', 'offset' => 0, 'pass' => $skip, 'from' => $skip, 'want' => $want, 'total' => $page['total'], 'looked' => 0, 'ids' => array(), 'end' => '', 'sums' => array(), 'sum_of' => $found['list']);

    if (!$asked) {
        $rows = array_map('ws_side_read_lean', array_slice($page['rows'], $skip, ($want > 0) ? $want : null));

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
            ws_side_read_list_close($aside, $list);

            return array('rows' => $rows, 'in_all' => count($rows)) + array_filter(array('added_up_by_the_site' => ws_side_read_sums_told(array_slice($aside['lists'], -1)))) + ($record ? array('read_record_has_too' => implode(', ', $record)) : array()) + (($page['note'] !== '') ? array('note' => $page['note']) : array());
        }
    }

    if (!$asked || $found['unknown']) {
        return array_filter(array('no_such_field' => implode(', ', $found['unknown']))) + array_filter(ws_side_read_sheet($page['rows'])) + array_filter(array(
            'more_fields' => implode(', ', $record),
            'in_all'      => (string) $page['total'],
            'note'        => $page['note'],
        )) + array('now' => 'Nothing was read yet. Call ' . $name . ' again for this list with fields: only those the question is judged by, the fewer the better. Each row brings its id and name by itself.');
    }

    $aside['list'] = $list;

    return array_filter(array('note' => $page['note'])) + ws_side_read_hand($read, $aside, $until, true);
}

/**
 * One page of a list. Pure but for $read.
 *
 * @return array rows, amounts (one for each row), next, total (null: not told), note; or error; or answer, where the kind is no list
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
        'amounts' => $amounts,
        'next'  => ($next === $cursor) ? '' : $next,
        'total' => is_numeric($answer['total'] ?? null) ? (int) $answer['total'] : null,
        'note'  => trim((string) ($answer['read']['left_out'] ?? '') . ' ' . (string) ($answer['drafts_note'] ?? '')),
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
                $shown[$path] = ws_side_read_cell($flat[$path] ?? '');
            }

            if ($list['record']) {
                $record = (array) $read('read_record', array('type' => $list['type'], 'id' => (int) $id));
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
            $ids[$id] = $label;
            $list['ids'][$id] = $label;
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

    $list['table'] = array('ids' => array_keys($ids), 'rows' => count($rows), 'amounts' => $sums);
    $aside['list'] = $list;

    if (!$rows && ($list['end'] !== '')) {
        return ws_side_read_list_done($aside);
    }

    $added = $sums ? array_intersect($list['sum_of'], array_keys($sums[0][0])) : array();

    return array_filter(array('list' => $list['kind'], 'looked_at_before_these' => $list['looked'], 'in_all' => $list['total'],
        'the_site_adds_up' => $added ? implode(', ', $added) . ': note no row for a sum' : ''), 'strlen') + array(
        'rows' => $rows,
        'now'  => 'Call note_found with every one of these ' . count($rows) . ' rows that matters to the question; ' . (($list['end'] === '') ? 'the next rows come as its answer' : 'they are the last') . '.'
            . ($first ? ' Judge each row by itself. Keep the notes short: they are what is left of the rows.' : ''),
    );
}

/**
 * Takes the reader's notes and moves the list on. A note counts only for a
 * record that was shown; an order's number is taken for its id.
 *
 * @param array    $aside by reference: found, remarks, list, lists, messages
 * @param array    $args  found, remarks, enough
 * @param int      $left  model calls left after this one
 * @param bool     $fresh the rows on the table came in this same turn, unseen
 * @return array what the reader is told
 */
function ws_side_read_noted($read, &$aside, $args, $left, $until, $fresh = false)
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

    $by_label = array();

    foreach ($shown as $id => $label) {
        $by_label += ($label !== '') ? array($label => (string) $id) : array();
    }

    foreach (is_array($args['found'] ?? null) ? $args['found'] : array() as $one) {
        $id = is_array($one) && is_scalar($one['id'] ?? null) ? trim((string) preg_replace('/^<?#(?:[a-z_]+:)?|>$/', '', trim((string) $one['id']))) : '';
        $note = is_array($one) && is_scalar($one['note'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', (string) $one['note'])) : '';
        $id = isset($shown[$id]) ? $id : ($by_label[$id] ?? '');

        if ($id === '') {
            $not[] = is_array($one) && is_scalar($one['id'] ?? null) ? mb_substr((string) $one['id'], 0, 40) : '?';
            continue;
        }

        $aside['found'][$kind . ':' . $id] = array('id' => $id, 'is' => (string) $shown[$id], 'note' => mb_substr($note, 0, WS_SIDE_READ_NOTE));
        $kept++;
    }

    $remark = is_scalar($args['remarks'] ?? null) ? trim((string) $args['remarks']) : '';

    if ($remark !== '') {
        $aside['remarks'][] = mb_substr($remark, 0, 1500);
    }

    $said = array('kept' => $kept) + ($not ? array('not_among_the_rows_shown' => implode(', ', array_slice($not, 0, 20))) : array());

    if (!isset($aside['list']) || $fresh) {
        return $said + array('now' => $fresh ? 'The next rows are in the answer before this one.' : 'Read on where the question needs more, or write the summary.');
    }

    $list = &$aside['list'];
    $list['looked'] += $list['table']['rows'];

    foreach ((array) ($list['table']['amounts'] ?? array()) as $one) {
        $list['sums'] = ws_side_read_sums_add($list['sums'], $one[0], $one[1]);
    }

    if (isset($list['at'], $aside['messages'][$list['at']])) {
        $aside['messages'][$list['at']]['content'] = 'Put away: ' . $list['table']['rows'] . ' rows. Your notes on them are kept.';
    }

    unset($list['at']);
    $list['table'] = array('ids' => array(), 'rows' => 0, 'amounts' => array());

    if (($list['end'] === '') && !empty($args['enough'])) {
        $list['end'] = 'enough';
    }

    // One call to note the next rows and one to sum up.
    if (($list['end'] === '') && ($left < 2)) {
        $list['end'] = 'turns';
    }

    $more = ($list['end'] === '');
    unset($list);

    return $said + ($more ? ws_side_read_hand($read, $aside, $until) : ws_side_read_list_done($aside));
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

    return array('done' => ws_side_read_looked($list), 'noted' => count((array) ($aside['found'] ?? array())))
        + array_filter(array('added_up_by_the_site' => ws_side_read_sums_told(array_slice($aside['lists'], -1))))
        + array('now' => 'Write the summary, unless the question needs another read. The assistant gets your notes one by one beside it: do not repeat them, say what they come to.');
}

/**
 * Keeps a list as gone through and counts its records. Pure.
 *
 * @param array $aside by reference: lists, read
 */
function ws_side_read_list_close(&$aside, $list)
{
    // Rows still on the table were handed out, not judged.
    if (($list['end'] === '') || !empty($list['table']['ids'])) {
        $list['end'] = 'turns';
    }

    foreach ((array) ($list['table']['ids'] ?? array()) as $id) {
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

    $aside['lists'][] = array_intersect_key($list, array_flip(array('key', 'kind', 'from', 'looked', 'total', 'want', 'end', 'why', 'ids', 'sums', 'sum_of')))
        + array('whole' => ($list['end'] === 'all'));
}

/**
 * A list gone through, in the site's words: how many were looked at, and
 * which part of how many. Pure.
 */
function ws_side_read_looked($list)
{
    $of = str_replace('_', ' ', (string) $list['kind']);
    $all = is_int($list['total'] ?? null) ? $list['total'] : 0;
    $to = $list['from'] + $list['looked'];
    $rows = ($list['from'] > 0) ? 'numbers ' . ($list['from'] + 1) . ' to ' . $to : (string) $list['looked'];

    if ($list['looked'] === 0) {
        return 'None of the ' . $of . (($list['from'] > 0) ? ' after the first ' . $list['from'] : '') . ' were looked at' . (($list['end'] === 'all') ? ', as there are none.' : '.');
    }

    if ($list['end'] === 'all') {
        return ($list['from'] > 0) ? 'Of ' . $to . ' ' . $of . ', ' . $rows . ' were looked at, the last of the list.' : 'All ' . $list['looked'] . ' ' . $of . ' were looked at.';
    }

    return (($list['end'] === 'want') ? 'The ' . $list['want'] . ' ' . $of . ' asked for were looked at' : 'Only a part was looked at: ' . $rows . ' of ' . (($all > $to) ? $all . ' ' : 'more ') . $of)
        . (($list['end'] === 'broken') ? ', as the next could not be read (' . $list['why'] . ')' : '')
        . (($list['end'] === 'enough') ? ', as the rest could not change the answer' : '') . '.';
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

    foreach ($found as $one) {
        $line = '- ' . $one['id'] . ((($one['is'] !== '') && ($one['is'] !== $one['id'])) ? ' (' . $one['is'] . ')' : '') . ': ' . $one['note'] . "\n";

        if (mb_strlen($lines) + mb_strlen($line) > $room) {
            break;
        }

        $lines .= $line;
        $left--;
    }

    return array(rtrim($lines), $left);
}
