<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the names of the records a job of the "Complete with an
 * assistant" flow box worked on, as its reader may read them at the moment
 * they are given. A job keeps the title a record had when it was taken;
 * every place that says it (the API's answer, the work card, the run's job
 * record, a trial, "See the difference") asks here first. Loaded by those
 * places, not with the module.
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
 * How a reader reads each of these records now: open, whether they open it;
 * scoped, whether their application holds the scope that reads its kind (a
 * person always does); record, whether there is one to open at all (a record
 * not made yet has no number). The records are read in sets, however many
 * there are.
 *
 * @param array|null $reader null for nobody: no record is open
 * @param array[]    $rows   record_type, record_id
 * @return array[] by the rows' keys: open, scoped, record
 */
function ws_assist_rows_reach($reader, $rows)
{
    $types = ws_change_types();
    $scopes = $reader['record_scopes'] ?? null;
    $tokens = array();
    $comments = array();
    $ids = array();
    $out = array();

    foreach ($rows as $item) {
        if ((string) $item['record_type'] === 'comment') {
            $ids[] = (int) $item['record_id'];
        }
    }

    foreach ($ids ? (array) db_items("SELECT id, page_id FROM comments WHERE id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $comments[(int) $row['id']] = (int) $row['page_id'];
    }

    foreach ($rows as $index => $item) {
        $type = (string) $item['record_type'];
        $id = (int) $item['record_id'];

        // A comment is open with the page it stands on.
        $tokens[$index] = ($type === 'comment') ? array('sigil' => '#', 'type' => 'page', 'id' => $comments[$id] ?? 0)
            : array('sigil' => '#', 'type' => isset($types[$type]) ? (string) $types[$type]['tag'] : $type, 'id' => $id);
    }

    $refs = $reader ? ws_refs_resolve($reader, array_filter($tokens, function ($token) {
        return $token['type'] !== '';
    })) : array();

    foreach ($rows as $index => $item) {
        $type = (string) $item['record_type'];
        $tag = isset($types[$type]) ? (string) $types[$type]['tag'] : $type;
        $token = $tokens[$index];

        $out[$index] = array(
            // A kind without a tag has no door of its own but its right.
            'open'   => ($token['type'] !== '') ? !empty($refs[$token['type'] . ':' . $token['id']]['known']) : ($reader && ws_change_allowed($reader, $type)),
            // A flow is read with the Workspace's own scope, as its route is.
            'scoped' => ($scopes === null) || (($tag !== '') ? (($tag === 'flow') ? in_array(ws_ai_type_scope('flow'), $scopes, true) : ws_change_kind_read($tag, $scopes)) : in_array(ws_change_own_scope($types[$type]), $scopes, true)),
            'record' => ((int) $item['record_id'] > 0),
        );
    }

    return $out;
}

/**
 * A record of a job by its kind and number alone.
 *
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_assist_record_numbered($type, $id)
{
    $types = ws_change_types();
    $tag = isset($types[$type]) ? (string) $types[$type]['tag'] : (string) $type;

    return ($tag !== '') ? ws_change_kind_numbered($tag, $id) : $types[$type]['label'] . ' #' . (int) $id;
}

/**
 * A job's items with the titles they were given when the job took them kept
 * only where the reader may open the record now; one that is closed or gone
 * reads "A record". An application without the scope that reads such a
 * record is given its kind and number (change_scopes.php). Each item keeps
 * how it was read (reach), so its words are not asked again
 * (ws_assist_records_closed()).
 *
 * @param array|null $reader null for nobody: no record is named
 * @param array[]    $items  ws_assist_items
 * @return array[]
 */
function ws_assist_api_items_as_read($reader, $items)
{
    foreach (ws_assist_rows_reach($reader, $items) as $index => $reach) {
        $items[$index]['reach'] = $reach;

        if (!$reach['scoped']) {
            $items[$index]['title'] = ws_assist_record_numbered((string) $items[$index]['record_type'], (int) $items[$index]['record_id']);
        } elseif (!$reach['open']) {
            $items[$index]['title'] = lang('A record');
        }
    }

    return $items;
}

/**
 * The records among these whose words a reader is not told: the ones they do
 * not open now, by the rule their names follow. A record not made yet has
 * nothing to open and is left to the caller.
 *
 * @param array   $reader
 * @param array[] $rows   ws_assist_items as read, or rows with record_type and record_id
 * @return array record type => ids
 */
function ws_assist_records_closed($reader, $rows)
{
    $ask = array();
    $closed = array();
    $known = array();

    foreach ($rows as $index => $row) {
        $type = ws_assist_item_type((string) $row['record_type']);
        $rows[$index]['key'] = $type . ':' . (int) $row['record_id'];

        if (isset($row['reach'])) {
            $known[$rows[$index]['key']] = $row['reach'];
        }
    }

    // A change's record is most often an item's, already read.
    foreach ($rows as $row) {
        if (!isset($known[$row['key']])) {
            $ask[$row['key']] = array('record_type' => ws_assist_item_type((string) $row['record_type']), 'record_id' => (int) $row['record_id']);
        }
    }

    $known += $ask ? ws_assist_rows_reach($reader, $ask) : array();

    foreach ($rows as $row) {
        $reach = $known[$row['key']];

        if (!$reach['scoped'] || ($reach['record'] && !$reach['open'])) {
            $closed[(string) $row['record_type']][(int) $row['record_id']] = (int) $row['record_id'];
        }
    }

    return array_map('array_values', $closed);
}

/**
 * The same with a job's drafted flows a reader may not see. A draft's row
 * names no record, opened or not, so the change itself is asked: the person
 * it waits for sees it while it waits, and then as far as they reach the flow
 * it became; anybody else sees that flow alone, where they may view it. A
 * draft that is no longer kept is closed.
 *
 * @param array   $viewer
 * @param array   $job
 * @param array[] $rows   rows with record_type and record_id
 * @param array   $closed ws_assist_records_closed()
 * @return array record type => ids
 */
function ws_assist_drafts_closed($viewer, $job, $rows, $closed)
{
    $ids = array();

    foreach ($rows as $row) {
        if ((string) $row['record_type'] === 'flow') {
            $ids[(int) $row['record_id']] = (int) $row['record_id'];
        }
    }

    if (!$ids) {
        return $closed;
    }

    $drafts = (array) db_items("SELECT id, requested_by, status, snapshot FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND record_type = 'flow'");
    $sees = !empty($drafts);

    foreach ($drafts as $row) {
        $draft = json_decode((string) $row['snapshot'], true);
        $opened = ((string) $row['status'] === 'applied') ? ws_flow_draft_about($draft) : 0;
        $sees = $sees && (ws_flow_draft_sees($viewer, $row, $draft, ((string) $row['status'] === 'pending') ? 'edit' : 'view')
            || (($opened > 0) && (ws_flow_for($viewer, $opened) !== null)));
    }

    return $sees ? $closed : array('flow' => array_values($ids)) + $closed;
}

/**
 * The lines of a job's log that say a record was read, their titles as
 * ws_assist_api_items_as_read() gives them; other lines stay as they are.
 *
 * @param array|null $reader
 * @param array[]    $lines ws_assist_log_lines()
 * @return array[]
 */
function ws_assist_lines_as_read($reader, $lines)
{
    $read = array();

    foreach ($lines as $index => $line) {
        if (((string) ($line['kind'] ?? '') === 'record_read') && isset($line['values']['title'])) {
            $read[$index] = array('record_type' => (string) ($line['values']['record_type'] ?? ''), 'record_id' => (int) ($line['values']['record_id'] ?? 0), 'title' => (string) $line['values']['title']);
        }
    }

    foreach ($read ? ws_assist_api_items_as_read($reader, $read) : array() as $index => $item) {
        $lines[$index]['values']['title'] = $item['title'];
    }

    return $lines;
}

/**
 * The values an ended job left in its box's result, as a reader may read
 * them now: a record they do not open is told by kind and number, without its
 * address, question or missed check; the job's own words go only to who opens
 * every record of it and is told them (ws_assist_told()). The stored values stay as they are.
 *
 * @param array   $viewer
 * @param array   $job    ws_assist_jobs
 * @param array[] $items  ws_assist_items of the job, as read
 * @param array[] $rows   the records the job worked on: items and changes (with action, status, fields)
 * @param array   $data   ws_assist_result_data() as stored
 * @return array words (key => the value as read, for those that differ), lost ("type:id" => true)
 */
function ws_assist_result_as_read($viewer, $job, $items, $rows, $data)
{
    $reader = array('sees' => ws_assist_record_kinds($viewer), 'closed' => ws_assist_card_closed($viewer, $job, $rows));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');

    $open = ws_assist_records_open($reader, $rows);
    $own = array('answer' => '') + (((string) ($job['mode'] ?? '') === 'list') ? array() : array('summary' => ''));
    // The error too when they are not told: ws_assist_steps_told() keeps the
    // box's sentence back by it.
    $asked = ((string) ($data['error'] ?? '') !== '') || ($open && ((string) ($data['answer'] ?? '') . (string) ($data['summary'] ?? '') !== ''));
    $own += (!$asked || ws_assist_told($viewer, $job)) ? array() : array('error' => '');

    if ($open) {
        return array('words' => isset($own['error']) ? array_intersect_key($own, array_filter($data, 'is_string')) : array(), 'lost' => array());
    }

    $urls = array();
    $shown = array();
    $lost = array();

    foreach ((array) json_decode((string) ($data['items'] ?? ''), true) as $kept) {
        if (is_array($kept)) {
            $urls[(string) ($kept['record_type'] ?? '') . ':' . (int) ($kept['record_id'] ?? 0)] = (string) ($kept['url'] ?? '');
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');
    $changes = array_filter((array) $rows, function ($row) {
        return isset($row['action']);
    });

    foreach (ws_assist_work_items_each(array_slice($items, 0, WS_FLOW_LOOP_ITEMS_MAX), $changes) as $item) {
        $type = (string) $item['record_type'];
        $id = (int) $item['record_id'];
        $open = ws_assist_record_open($reader, $type, $id);
        $question = json_decode((string) ($item['question'] ?? ''), true);
        $lost += $open ? array() : array($type . ':' . $id => true);

        $shown[] = array(
            'title'       => $open ? (string) $item['title'] : ws_assist_record_numbered($type, $id),
            'record_type' => $type,
            'record_id'   => $id,
            'url'         => $open ? ($urls[$type . ':' . $id] ?? '') : '',
            'state'       => (string) $item['status'],
            'question'    => $open ? (string) ($question['text'] ?? '') : '',
        );
    }

    // The reason of a check not met is the assistant's words of the record.
    $lines = array();

    foreach (ws_assist_log_lines((string) ($job['log'] ?? '')) as $line) {
        if (((string) $line['kind'] === 'checks') && !empty($lost[(string) ($line['values']['record_type'] ?? '') . ':' . (int) ($line['values']['record_id'] ?? 0)])) {
            $line['values']['missed'] = '';
        }

        $lines[] = ws_assist_log_line($line);
    }

    $words = array_intersect_key(ws_assist_result_data(array('log' => implode('', $lines)) + $job, $shown), array_flip(array('report', 'items', 'titles', 'questions', 'checks')));
    $words += $own;

    // What was not kept for its size stays so.
    return array('words' => array_intersect_key($words, array_filter($data, 'is_string')), 'lost' => $lost);
}

/**
 * A value of a run as read: one that is an assistant box's own, whole or in a
 * JSON list, is given as that box's is, and so is an item of its list. Pure
 * but for the record's name.
 *
 * @param mixed $value
 * @param array $read  words (stored value => as read), lost ("type:id" => true)
 * @return mixed
 */
function ws_assist_value_as_read($value, $read)
{
    if (is_array($value)) {
        $value = array_map(function ($one) use ($read) {
            return ws_assist_value_as_read($one, $read);
        }, $value);

        if (isset($value['title'], $value['record_type'], $value['record_id']) && !empty($read['lost'][$value['record_type'] . ':' . (int) $value['record_id']])) {
            $value['title'] = ws_assist_record_numbered((string) $value['record_type'], (int) $value['record_id']);
            $value = array_key_exists('url', $value) ? array('url' => '') + $value : $value;
        }

        return $value;
    }

    if (!is_string($value) || ($value === '')) {
        return $value;
    }

    if (isset($read['words'][$value])) {
        return $read['words'][$value];
    }

    $list = ($value[0] === '[') ? json_decode($value, true) : null;

    if (!is_array($list)) {
        return $value;
    }

    $given = ws_assist_value_as_read($list, $read);

    return ($given === $list) ? $value : (string) json_encode($given, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/**
 * The steps of a run for a reader who is shown their values, as
 * ws_assist_runs_as_read() gives those of a page of runs.
 *
 * @param array   $viewer
 * @param array[] $steps  ws_flow_run_steps rows of one run
 * @param array   $graph  the version the run follows
 * @return array[]
 */
function ws_assist_steps_as_read($viewer, $steps, $graph)
{
    return ws_assist_runs_as_read($viewer, array(array('steps' => $steps, 'graph' => $graph)))[0];
}

/**
 * The steps of runs for a reader who is shown their values: the titles a
 * run's assistant boxes kept are read again with the reader's access, there
 * and in the boxes that hold those values whole (a For each box's list, an
 * End box's, a variable). The run itself fills its boxes from the stored
 * values (ws_step_run_values()), never from these. The jobs of all the runs
 * are read together.
 *
 * @param array   $viewer
 * @param array[] $runs   steps (ws_flow_run_steps rows of one run), graph (the version it follows)
 * @return array[] the steps of each run, by the runs' keys
 */
function ws_assist_runs_as_read($viewer, $runs)
{
    $kept = array();
    $out = array();

    foreach ($runs as $key => $run) {
        $out[$key] = $run['steps'];

        foreach ($run['steps'] as $step) {
            $node = ws_flow_graph_node($run['graph'], (string) $step['node_id']);
            $result = ($node && ((string) $node['kind'] === 'assist')) ? json_decode((string) $step['result'], true) : null;

            if (is_array($result['data'] ?? null) && $result['data']) {
                $kept[(int) $step['id']] = array('run' => $key, 'data' => $result['data']);
            }
        }
    }

    if (!$kept || !ws_assist_ready()) {
        return $out;
    }

    $jobs = array();
    $items = array();
    $changes = array();

    foreach ((array) db_items("SELECT * FROM ws_assist_jobs WHERE step_id IN (" . implode(',', array_keys($kept)) . ") ORDER BY id") as $job) {
        $jobs[(int) $job['id']] = $job;
    }

    if (!$jobs) {
        return $out;
    }

    $ids = implode(',', array_keys($jobs));

    foreach (ws_assist_api_items_as_read($viewer, (array) db_items("SELECT * FROM ws_assist_items WHERE job_id IN (" . $ids . ") ORDER BY job_id, position, id")) as $item) {
        $items[(int) $item['job_id']][] = $item;
    }

    foreach ((array) db_items("SELECT id, assist_job_id, record_type, record_id, action, status, CASE WHEN action IN ('create', 'bulk') THEN fields ELSE '' END AS fields FROM ws_ai_changes WHERE assist_job_id IN (" . $ids . ") ORDER BY id") as $change) {
        $changes[(int) $change['assist_job_id']][] = $change;
    }

    $read = array();
    $own = array();

    foreach ($jobs as $id => $job) {
        $key = $kept[(int) $job['step_id']]['run'];
        $data = $kept[(int) $job['step_id']]['data'];
        $worked = $items[$id] ?? array();
        $read += array($key => array('words' => array(), 'lost' => array()));

        $given = ws_assist_result_as_read($viewer, $job, $worked, array_merge($worked, $changes[$id] ?? array()), $data);
        $own[(int) $job['step_id']] = $given['words'];
        $read[$key]['lost'] += $given['lost'];

        foreach ($given['words'] as $name => $value) {
            if ((string) $data[$name] !== '') {
                $read[$key]['words'][(string) $data[$name]] = (string) $value;
            }
        }
    }

    foreach ($read as $key => $words) {
        $out[$key] = $words['words'] ? ws_assist_steps_told($out[$key], $runs[$key]['graph'], $words, $own) : $out[$key];
    }

    return $out;
}

/**
 * The steps of one run with what its reader is told in place of what its
 * assistant boxes kept. Pure but for lang().
 *
 * @param array[] $steps ws_flow_run_steps rows
 * @param array   $graph
 * @param array   $read  words, lost (ws_assist_value_as_read())
 * @param array   $own   step id => the words of its own job as read
 * @return array[]
 */
function ws_assist_steps_told($steps, $graph, $read, $own)
{
    foreach ($steps as $index => $step) {
        $node = ws_flow_graph_node($graph, (string) $step['node_id']);
        $kind = $node ? (string) $node['kind'] : '';
        $result = in_array($kind, array('assist', 'for_each', 'for_each_end', 'set_variable'), true) ? json_decode((string) $step['result'], true) : null;

        if (is_array($result['data'] ?? null)) {
            $stored = $result['data'];

            foreach (($kind === 'assist') ? array() : $stored as $key => $value) {
                $result['data'][$key] = ws_assist_value_as_read($value, $read);
            }

            $result['data'] = ($own[(int) $step['id']] ?? array()) + $result['data'];

            // An assistant box's sentence may hold the job's reason, and so do
            // the tries that failed before it.
            if (($kind === 'assist') && isset($own[(int) $step['id']]['error'])) {
                $result['text'] = ws_step_result_shown($kind, (string) ($step['outcome'] ?? ''), (string) ($result['text'] ?? ''), false);
                unset($result['data']['earlier']);
            }

            // The box's sentence says the value it wrote.
            if (($kind === 'set_variable') && ($result['data'] !== $stored)) {
                $result['text'] = lang(array('string' => 'Set {var:1} to “{var:2}”.', 'vars' => array((string) ($node['config']['name'] ?? ''), (string) $result['data']['value'])));
            }

            $steps[$index]['result'] = (string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
    }

    return $steps;
}
