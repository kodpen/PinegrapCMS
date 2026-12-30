<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the trial of the flow box "Complete with an assistant" (kind
 * assist): Try on the box's panel runs its job on the first three records
 * of its list (a one-record job once), every tool as in a real run, and
 * writes and sends nothing.
 *
 * A trial is a job of its own (ws_assist_jobs.trial = 1) that belongs to no
 * run and no box: its flow_id is 0 and its node_id is "~<job id>"
 * (ws_assist_trial_node()), so the box's cursor, its last looks, its queue
 * and its working notes never read it; the flow and the box it tries are
 * kept in its config (trial_flow, trial_node). It posts no work card.
 *
 * What is held: every proposal ends in propose_change of
 * ws_assist_tool_run(), which hands a trial's to ws_assist_trial_propose():
 * checked as a real one, it is kept under the trial's job with the state
 * "stale" (ws_ai_changes.status is an ENUM, and a trial adds no schema
 * step), never pending, so nothing waits for it, nothing applies it at
 * once, and ws_change_apply_check() refuses it on every path by its job
 * (ws_assist_trial_refusal()). The drawer shows it as "Trial". A tool that sends or writes on its own (a
 * question to a person, a working note, a picture, a live page, a document) is
 * answered by ws_assist_trial_held() at its own case: counted in the log, not
 * sent or made.
 * ws_assist_trial_tool_kinds() names every tool, and the test walks
 * ws_assist_tools() against it, so a later tool cannot slip past.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Records a trial goes through.
define('WS_ASSIST_TRIAL_RECORDS', 3);

// Tokens a record is guessed to cost before the box has run a job.
define('WS_ASSIST_TRIAL_TOKENS_RECORD', 1000);

/**
 * What each tool of a job does, for the trial: read (looks only), end (the
 * answer or giving up), propose (ends in propose_change, kept as a trial
 * proposal) or send (sends or writes on its own: held at its own case).
 * Pure.
 *
 * @return array name => read|end|propose|send
 */
function ws_assist_trial_tool_kinds()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    return array(
        'answer'              => 'end',
        'fail'                => 'end',
        'search_records'      => 'read',
        'read_record'         => 'read',
        'read_memory'         => 'read',
        'read_outside_source' => 'read',
        'load_tools'          => 'read',
        'read_file'           => 'read',
        'view_image'          => 'read',
        'read_module'         => 'read',
        'read_report'         => 'read',
        'read_site'           => 'read',
        'read_watch'          => 'read',
        'read_stuck_pages'    => 'read',
        'find_post_homes'     => 'read',
        'read_posts'          => 'read',
        'read_page_as_visitor' => 'read',
        'search_web'          => 'read',
        'read_web_page'       => 'read',
        'read_flow'           => 'read',
        'read_flow_runs'      => 'read',
        'list_mail'           => 'read',
        'read_mail_conversation' => 'read',
        'search_messages'     => 'read',
        'find_photos'         => 'read',
        'read_canvas'         => 'read',
        'read_3d_guide'       => 'read',
        'read_live_page'      => 'read',
        'propose_change'      => 'propose',
        'write_translation'   => 'propose',
        'propose_page_text'   => 'propose',
        'propose_form'        => 'propose',
        'propose_record'      => 'propose',
        'mark_checks'         => 'propose',
        'propose_page'        => 'propose',
        'propose_task'        => 'propose',
        'add_task_note'       => 'propose',
        'ask_question'        => 'send',
        'draw_picture'        => 'send',
        'draw_canvas'         => 'send',
        'edit_canvas'         => 'send',
        'draw_3d'             => 'send',
        'make_live_page'      => 'send',
        'edit_live_page'      => 'send',
        'note_for_next_time'  => 'send',
        'keeper_note'         => 'send',
        'hand_over'           => 'send',
        'name_stuck_cause'    => 'send',
        'set_wake'            => 'send',
        'propose_rhythm'      => 'propose',
        'write_document'      => 'send',
        'draft_post'          => 'send',
        'propose_scheduled_action' => 'send',
        'propose_bulk_change' => 'send',
    ) + str_replace('change', 'propose', ws_assist_design_tool_kinds());
}

/**
 * The tools the trial does not know, so cannot hold. Pure.
 *
 * @param string[] $names
 * @return string[]
 */
function ws_assist_trial_unheld($names)
{
    return array_values(array_diff(array_unique(array_map('strval', (array) $names)), array_keys(ws_assist_trial_tool_kinds())));
}

/**
 * The node a trial's job keeps in place of its box's: one of its own, so
 * no query of the box finds it. Pure.
 *
 * @param int $job_id
 * @return string
 */
function ws_assist_trial_node($job_id)
{
    return '~' . (int) $job_id;
}

/**
 * Whether a job is a trial. Pure.
 *
 * @param array|null $job ws_assist_jobs (trial)
 * @return bool
 */
function ws_assist_trial_is($job)
{
    return is_array($job) && !empty($job['trial']);
}

/**
 * Why a proposal cannot be applied, '' when it may be: a trial's never is.
 * Its job is read when not given. Pure but for lang() with the job given.
 *
 * @param array      $change ws_ai_changes (assist_job_id)
 * @param array|null $job    its job, read when null
 * @return string
 */
function ws_assist_trial_refusal($change, $job = null)
{
    $job_id = (int) ($change['assist_job_id'] ?? 0);

    if (($job === null) && ($job_id > 0) && function_exists('ws_assist_ready') && ws_assist_ready()) {
        $job = db_item("SELECT id, trial FROM ws_assist_jobs WHERE id = '" . $job_id . "'");
    }

    return (($job_id > 0) && ws_assist_trial_is($job)) ? lang('This proposal comes from a trial: nothing of a trial is written. Run the flow to propose it.') : '';
}

/**
 * The records a trial takes: three after the cursor (0 for the first),
 * from the start again past the end, with how many the filters match and
 * where the next three start. Pure but for the source's closures.
 *
 * @param array $source     count(conditions, after), ids(conditions, after, limit)
 * @param array $conditions
 * @param int   $after
 * @return array ids, count, from (the first's place in the list), next, again, left_over
 */
function ws_assist_trial_pick($source, $conditions, $after)
{
    $pick = ws_assist_list_pick($source, $conditions, $after, WS_ASSIST_TRIAL_RECORDS);
    $ids = array_values(array_map('intval', $pick['ids']));
    $count = (int) $source['count']($conditions, 0);
    $from = empty($ids) ? 0 : $count - (int) $source['count']($conditions, $ids[0] - 1) + 1;

    return array(
        'ids'       => $ids,
        'count'     => $count,
        'from'      => $from,
        'next'      => empty($ids) ? (int) $pick['after'] : (int) end($ids),
        'again'     => (bool) $pick['again'],
        'left_over' => (int) $pick['left_over'],
    );
}

/**
 * About how many tokens a trial spends: what a record cost the box's last
 * jobs, else WS_ASSIST_TRIAL_TOKENS_RECORD a record; rounded up to a
 * hundred. Pure.
 *
 * @param array[] $jobs    tokens, looked
 * @param int     $records
 * @return int
 */
function ws_assist_trial_estimate($jobs, $records)
{
    $tokens = 0;
    $looked = 0;

    foreach ((array) $jobs as $job) {
        if ((int) $job['looked'] > 0) {
            $tokens += (int) $job['tokens'];
            $looked += (int) $job['looked'];
        }
    }

    $each = ($looked > 0) ? $tokens / $looked : WS_ASSIST_TRIAL_TOKENS_RECORD;

    return (int) (ceil(max(1, (int) $records) * $each / 100) * 100);
}

/**
 * The arrow a real run would leave by after the trial: its proposals once
 * approved make changes, and so does what it would make. Pure.
 *
 * @param array $counts  proposed (with what it would make), questions
 * @param bool  $failed
 * @param bool  $stopped a limit stopped it
 * @return string changed|question|partial|failed|nothing
 */
function ws_assist_trial_leaves($counts, $failed, $stopped)
{
    if ($failed) {
        return 'failed';
    }

    if ((int) ($counts['proposed'] ?? 0) > 0) {
        return 'changed';
    }

    if ((int) ($counts['questions'] ?? 0) > 0) {
        return 'question';
    }

    return $stopped ? 'partial' : 'nothing';
}

/**
 * The boxes after the arrow it would leave by (and its "always" arrow)
 * that send a message, each once, in the order they are reached: counted,
 * never sent. Pure but for the box kinds' list.
 *
 * @param array  $graph   nodes (id, kind, label), edges (from, to, on)
 * @param string $node_id the box tried
 * @param string $outcome
 * @return array[] id, kind, label
 */
function ws_assist_trial_sends($graph, $node_id, $outcome)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

    $groups = ws_flow_quick_groups();
    $sending = (array) ($groups['message']['kinds'] ?? array('email', 'sms', 'whatsapp', 'notify', 'post', 'report'));
    $nodes = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $nodes[(string) $node['id']] = $node;
    }

    $edges = (array) ($graph['edges'] ?? array());
    $line = array();

    foreach ($edges as $edge) {
        if (((string) $edge['from'] === (string) $node_id) && in_array((string) $edge['on'], array((string) $outcome, 'always'), true)) {
            $line[] = (string) $edge['to'];
        }
    }

    $seen = array((string) $node_id => true);
    $out = array();

    while (!empty($line)) {
        $id = array_shift($line);

        if (isset($seen[$id]) || !isset($nodes[$id])) {
            continue;
        }

        $seen[$id] = true;

        if (in_array((string) $nodes[$id]['kind'], $sending, true)) {
            $out[] = array('id' => $id, 'kind' => (string) $nodes[$id]['kind'], 'label' => (string) ($nodes[$id]['label'] ?? ''));
        }

        foreach ($edges as $edge) {
            if ((string) $edge['from'] === $id) {
                $line[] = (string) $edge['to'];
            }
        }
    }

    return $out;
}

/**
 * Lines of the log where the job wanted what its permissions refuse. Pure.
 *
 * @param array[] $lines
 * @return int
 */
function ws_assist_trial_refused($lines)
{
    return count(array_filter((array) $lines, function ($line) {
        return (string) ($line['kind'] ?? '') === 'refused';
    }));
}

/**
 * A row for each record of the trial, in order: what it would do. ok (it
 * would propose or make; change is the first proposal's id), question, failed,
 * skip (nothing to do, or not changed since the last look), working. What it
 * would make for no record of the list has a row of its own.
 * Pure but for lang().
 *
 * @param array[]  $items     ws_assist_items (id, position, record_type, record_id, title, status, note, request_id)
 * @param array[]  $changes   ws_ai_changes (id, request_id, record_type, action, record_id, fields)
 * @param array[]  $lines     the log's lines (kind, item, values)
 * @param callable $item_type a change's kind => its item's kind
 * @param array|null $reader  sees, closed: whose words are told; null for all
 * @return array[] title, state, text, change
 */
function ws_assist_trial_rows($items, $changes, $lines, $item_type, $reader = null)
{
    // A new record's item is of no record (ws_assist_item() with id 0): its
    // proposal says it below.
    $items = array_values(array_filter((array) $items, function ($item) {
        return (int) $item['record_id'] > 0;
    }));
    $by_record = array();
    $asked = array();
    $makes = array();
    $listed = array_map('intval', array_column((array) $items, 'id'));
    // The record of the list each request was about.
    $asked_of = array();
    $new = array();

    foreach ((array) $items as $item) {
        if ((int) ($item['request_id'] ?? 0) > 0) {
            $asked_of[(int) $item['request_id']] = (string) $item['record_type'] . ':' . (int) $item['record_id'];
        }
    }

    foreach ((array) $changes as $change) {
        // A new record is one change, however many fields it has: of the
        // record its turn was about, else on a row of its own.
        if (((string) ($change['action'] ?? '') === 'create') && ((int) $change['record_id'] === 0)) {
            $about = $asked_of[(int) ($change['request_id'] ?? 0)] ?? '';

            if ($about !== '') {
                $by_record[$about][] = array((int) $change['id'], 1);
            } else {
                $new[] = $change;
            }

            continue;
        }

        // A proposal of several fields counts each.
        $fields = json_decode((string) ($change['fields'] ?? ''), true);
        $by_record[call_user_func($item_type, (string) $change['record_type']) . ':' . (int) $change['record_id']][] = array((int) $change['id'], max(1, is_array($fields) ? count($fields) : 1));
    }

    foreach ((array) $lines as $line) {
        if (((string) ($line['kind'] ?? '') === 'question') && ((int) ($line['item'] ?? 0) > 0)) {
            $asked[(int) $line['item']] = (string) ($line['values']['text'] ?? '');
        }

        // A page's design is not kept: its line says it (assist_design.php).
        if (((string) ($line['kind'] ?? '') === 'proposed') && isset($line['values']['design'])) {
            $by_record[(string) $line['values']['record_type'] . ':' . (int) $line['values']['record_id']][] = array(0, 1);
        }

        if ((string) ($line['kind'] ?? '') === 'would') {
            $makes[in_array((int) ($line['item'] ?? 0), $listed, true) ? (int) $line['item'] : 0][] = (array) $line['values'];

            // One change over many records is one of each it reaches.
            foreach ((array) ($line['values']['ids'] ?? array()) as $id) {
                $by_record[(string) $line['values']['record_type'] . ':' . (int) $id][] = array(0, 1);
            }
        }
    }

    $rows = array();

    foreach ((array) $items as $item) {
        $proposals = $by_record[(string) $item['record_type'] . ':' . (int) $item['record_id']] ?? array();
        $status = (string) $item['status'];
        // What was asked and noted of a record, only where the reader opens it.
        $told = ($reader === null) || ws_assist_record_open($reader, (string) $item['record_type'], (int) $item['record_id']);
        $note = $told ? trim((string) ($item['note'] ?? '')) : '';
        $row = array('title' => (string) $item['title'], 'state' => 'skip', 'text' => '', 'change' => 0);
        $would = implode(' ', array_map(function ($values) use ($told) {
            return ws_assist_trial_would_text($values, $told);
        }, $makes[(int) $item['id']] ?? array()));

        if (!empty($proposals)) {
            $count = array_sum(array_column($proposals, 1));
            $row = array('state' => 'ok', 'change' => $proposals[0][0],
                'text' => trim(lang(array('string' => 'It would propose {var:1} change{suffix:1}.', 'vars' => $count, 'suffix' => ($count === 1) ? '' : 's')) . ' ' . $would)) + $row;
        } elseif ($would !== '') {
            $row = array('state' => 'ok', 'text' => $would) + $row;
        } elseif (isset($asked[(int) $item['id']])) {
            $row = array('state' => 'question', 'text' => $told ? lang(array('string' => 'It would ask: "{var:1}"', 'vars' => $asked[(int) $item['id']])) : lang('Has a question')) + $row;
        } elseif ($status === 'failed') {
            $row = array('state' => 'failed', 'text' => trim(lang('It would fail.') . ' ' . $note)) + $row;
        } elseif ($status === 'left') {
            $row['text'] = lang('Not reached: the trial stopped first.');
        } elseif ($status === 'skipped') {
            $row['text'] = lang('Not changed since the box last looked at it: it would skip it.');
        } elseif (in_array($status, array('queued', 'running'), true)) {
            $row = array('state' => 'working', 'text' => ($status === 'running') ? lang('Working…') : lang('In line')) + $row;
        } else {
            $row['text'] = trim(lang('Up to date: it would leave it.') . ' ' . $note);
        }

        $rows[] = $row;
    }

    // Named by its kind: no record says who may read its name.
    foreach ($new as $change) {
        $rows[] = array('title' => (string) (ws_change_types()[(string) $change['record_type']]['label'] ?? ''), 'state' => 'ok', 'change' => (int) $change['id'],
            'text' => lang(array('string' => 'It would propose {var:1} change{suffix:1}.', 'vars' => 1, 'suffix' => '')));
    }

    // Named by the job's own words, which may speak of any record it read.
    $told = ($reader === null) || (!empty($reader['told']) && ws_assist_records_open($reader, array_merge((array) $items, (array) $changes)));

    foreach ($makes[0] ?? array() as $values) {
        $rows[] = array('title' => ws_assist_made_thing((string) $values['thing']), 'state' => 'ok', 'text' => ws_assist_trial_would_text($values, $told), 'change' => 0);
    }

    return $rows;
}

/**
 * What a tool that makes something would have made or changed; null for one
 * that makes nothing. Pure.
 *
 * @param string $name
 * @param array  $args
 * @return array|null thing (ws_assist_made_thing()), name ('' for none), changed;
 *                    of a bulk change record_type and ids, those that exist
 */
function ws_assist_trial_would($name, $args)
{
    // The tool's thing, the argument its name is in, and whether it changes one.
    $tools = array(
        'draw_picture'   => array('picture', 'name', 0),
        'draw_canvas'    => array('design', 'name', 0),
        'edit_canvas'    => array('design', '', 1),
        'draw_3d'        => array('design', 'name', 0),
        'make_live_page' => array('page', 'name', 0),
        'edit_live_page' => array('page', '', 1),
        'write_document' => array('document', 'title', 0),
        'draft_post'     => array('post', '', 0),
        'propose_scheduled_action' => array('schedule', 'sentence', 0),
        'hand_over'      => array('task', 'about', 0),
        'propose_bulk_change' => array('bulk', 'records', (($args['action'] ?? 'update') === 'create') ? 0 : 1),
    );

    if (!isset($tools[$name])) {
        return null;
    }

    list($thing, $key, $changed) = $tools[$name];
    $said = is_scalar($args[$key] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', (string) $args[$key])) : '';

    $ids = ($thing === 'bulk') ? array_values(array_filter(array_map('intval', array_slice((array) ($args['ids'] ?? array()), 0, 200)))) : array();

    return array('thing' => $thing, 'name' => mb_substr($said, 0, 120), 'changed' => $changed) + ($ids ? array('record_type' => (string) $args['type'], 'ids' => $ids) : array());
}

/**
 * "Would make: Live page “Sales”". Pure but for lang().
 *
 * @param array $values ws_assist_trial_would()
 * @param bool  $told   the reader is told its name
 * @return string
 */
function ws_assist_trial_would_text($values, $told)
{
    $name = (string) ($values['name'] ?? '');
    $what = ws_assist_made_thing((string) ($values['thing'] ?? ''));

    if (((string) ($values['thing'] ?? '') === 'bulk') && ((int) $name > 0)) {
        $what = lang(array('string' => '{var:1} record{suffix:1}', 'vars' => (int) $name, 'suffix' => ((int) $name === 1) ? '' : 's'));
    } elseif ($told && ($name !== '')) {
        $what .= ' “' . $name . '”';
    }

    return empty($values['changed']) ? lang(array('string' => 'Would make: {var:1}', 'vars' => $what)) : lang(array('string' => 'Would change: {var:1}', 'vars' => $what));
}

/**
 * A trial proposal's arguments as a real run's would be: write_translation
 * adds a language's texts to those the job gave before by reading the
 * answer's list, which in a trial is empty (its proposals are in the
 * trial's own list), so the trial adds them up here. Translation kinds
 * reach propose_change only through write_translation. Pure.
 *
 * @param array $trial the trial's proposals, by key
 * @param array $args  propose_change's
 * @return array
 */
function ws_assist_trial_args($trial, $args)
{
    $type = strtolower(trim((string) ($args['type'] ?? '')));

    if (!function_exists('ws_assist_tr_kinds') || !isset(ws_assist_tr_kinds()[$type]) || !is_array($args['value'] ?? null)) {
        return $args;
    }

    $field = strtolower(trim((string) ($args['field'] ?? '')));
    $before = $trial[$type . ':update:' . (int) ($args['id'] ?? 0)]['fields'][$field] ?? null;

    if (is_array($before)) {
        $args['value'] = array_replace($before, $args['value']);
    }

    return $args;
}

/**
 * propose_change of a trial's job (from ws_assist_tool_run(), past the
 * gate): checked and limited as a real proposal is, but kept in the
 * conversation's own trial list, so the answer stores nothing, and written
 * as a trial proposal (ws_assist_trial_keep()) the drawer can show.
 *
 * @param array $row   the request
 * @param array $state the conversation, by reference
 * @param array $job
 * @param array $args
 * @return array what the model is told
 */
function ws_assist_trial_propose($row, &$state, $job, $args)
{
    $type = strtolower(trim((string) ($args['type'] ?? '')));
    $trial = (array) ($state['trial_changes'] ?? array());
    $args = ws_assist_trial_args($trial, $args);
    $key = ws_assist_change_key($trial, $args, (string) ($state['new_last'][$type] ?? ''));
    $over = ws_assist_change_refusal($trial, $key, (int) ($state['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT));

    if ($over !== '') {
        if (empty($state['limit_logged'])) {
            $state['limit_logged'] = 1;
            ws_assist_log((int) $job['id'], 'stopped', array('why' => 'changes'));
        }

        return array('error' => $over);
    }

    // The trial's list stands in for the answer's while it is checked.
    $real = (array) ($state['proposals']['changes'] ?? array());
    $state['proposals']['changes'] = $trial;
    // The pictures the job made may be named in it (assist_picture.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
    $proposed = ws_assist_picture_within((int) $job['id'], function () use ($row, &$state, $args) {
        return ws_ai_propose_change($row, $state, $args);
    });
    $after = (array) $state['proposals']['changes'];
    $state['proposals']['changes'] = $real;
    $state['trial_changes'] = $after;

    if (empty($proposed['ok'])) {
        return $proposed;
    }

    $placed = array();

    foreach ($after as $key => $change) {
        // Its place among the new records of its kind, which have no id.
        $kind = ($change['type'] ?? '') . ':' . ($change['action'] ?? '');
        $place = $placed[$kind] ?? 0;
        $placed[$kind] = $place + 1;

        if (!isset($trial[$key]) || ($trial[$key] !== $change)) {
            ws_assist_trial_keep($row, $job, $change, $place);
        }
    }

    $rule = trim(mb_substr((string) ($args['rule'] ?? ''), 0, WS_ASSIST_RULE_MAX));

    if ($rule !== '') {
        ws_assist_log((int) $job['id'], 'rule', array('record_type' => $type, 'record_id' => (int) ($args['id'] ?? 0), 'rule' => $rule), isset($state['item']) ? (int) $state['item'] : 0);
    }

    return array('ok' => true, 'note' => 'Proposed in a trial: kept to be looked at, never applied. Go on as in a real run, then call answer.');
}

/**
 * Writes a trial proposal, or its fields again once more of them are
 * given: under the trial's job and its request, with no card, in the state
 * "stale", which no list waits on and no decision takes.
 * A new record still missing fields waits for them.
 *
 * @param array $row    the request
 * @param array $job
 * @param array $change the proposal as the conversation keeps it
 * @param int   $place  of a new record, how many of its kind stand before it
 */
function ws_assist_trial_keep($row, $job, $change, $place = 0)
{
    $checked = ws_changes_input(array(ws_ai_change_out($change)), (int) $row['requested_by'], (int) $row['channel_id']);

    if (empty($checked['ok']) || empty($checked['rows'])) {
        return;
    }

    $one = $checked['rows'][0];
    $fields = (string) json_encode($one['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $snapshot = ($one['snapshot'] !== null) ? json_encode($one['snapshot'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');
    $name = ws_assist_work_name($one['type'], $one['fields']);
    $same = array();

    foreach ((array) db_items("SELECT id, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND request_id = '" . (int) $row['id'] . "'
        AND record_type = '" . e((string) $one['type']) . "' AND action = '" . e((string) $one['action']) . "' AND record_id = '" . (int) $one['record_id'] . "' ORDER BY id") as $before) {
        // A second new task beside the first is one of its own.
        if (ws_assist_work_name($one['type'], $before['fields']) === $name) {
            $same[] = (int) $before['id'];
        }
    }

    // So is a second new record of a kind that is not known by its words.
    $kept = $same[(($name === '') && ((string) $one['action'] === 'create')) ? (int) $place : 0] ?? 0;

    if ($kept > 0) {
        db_q("UPDATE ws_ai_changes SET fields = ?, reason = ?, snapshot = ? WHERE id = ? AND status = 'stale'", array($fields, (string) $one['reason'], $snapshot, $kept));
        return;
    }

    db_q("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, requested_by, record_type, action, record_id, fields, reason, snapshot, status, created_at, assist_job_id)
        VALUES (?, ?, 0, ?, ?, ?, ?, ?, ?, ?, 'stale', ?, ?)",
        array((int) $row['id'], (int) $row['channel_id'], (int) $row['requested_by'], (string) $one['type'], (string) $one['action'], (int) $one['record_id'],
            $fields, (string) $one['reason'], $snapshot, time(), (int) $job['id']));
}

/**
 * A tool that sends or writes on its own, in a trial's job (from its case
 * of ws_assist_tool_run()): a question is checked and counted in the log
 * as asked, but no person is asked and the job does not wait; a working
 * note is not kept; what would be made is counted in the log and not made.
 *
 * @param array  $job
 * @param string $name ask_question | note_for_next_time | keeper_note | hand_over
 * @param array  $args
 * @param array  $state the conversation, whose record in hand (item) it is for
 * @return array what the model is told
 */
function ws_assist_trial_held($job, $name, $args, $state = array())
{
    $would = ws_assist_trial_would($name, (array) $args);

    if ($would !== null) {
        ws_assist_log((int) $job['id'], 'would', $would, (int) ($state['item'] ?? 0));

        return array('ok' => true, 'note' => 'This is a trial: it is noted as made and nothing is kept. Do not make it again; go on as in a real run, then call answer.');
    }

    if ($name !== 'ask_question') {
        return array('ok' => true, 'note' => 'This is a trial: nothing is kept. Go on.');
    }

    $type = strtolower(trim((string) ($args['type'] ?? '')));
    $id = (int) ($args['id'] ?? 0);

    if (ws_assist_gate($job, $type, 'read', $id) === 'off') {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => $name, 'record_type' => $type, 'action' => 'read', 'record_id' => $id));

        return array('error' => 'Outside the job\'s permission: this record cannot be read in this job. Leave it and go on.');
    }

    $ref = ws_assist_record_ref(ws_ai_viewer((int) $job['actor_id']), $type, $id);
    $question = ws_assist_question_input($args['question'] ?? '', $args['choices'] ?? array());

    if (!$ref || ($question['text'] === '')) {
        return array('error' => $ref ? 'Write the question.' : 'There is no such record.');
    }

    $item = ws_assist_item($job, $type, $id, (string) $ref['label']);
    ws_assist_log((int) $job['id'], 'question', array('record_type' => $type, 'record_id' => $id, 'text' => mb_substr($question['text'], 0, 300)), $item);

    return array('ok' => true, 'note' => 'Asked; a person answers it later. Propose nothing for this record; go on with the others, then call answer.');
}

/**
 * The drawer's entry of a trial proposal (from ws_assist_diff_context()):
 * read by its request, as it has no card, with no button to decide it.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes
 * @return array id => entry
 */
function ws_assist_trial_entries($viewer, $change)
{
    foreach ((array) (ws_changes_map($viewer, array((int) $change['request_id']), 'request_id')[(int) $change['request_id']] ?? array()) as $entry) {
        if ((int) $entry['id'] === (int) $change['id']) {
            return array((int) $entry['id'] => array('can_apply' => false, 'can_dismiss' => false) + $entry);
        }
    }

    return array();
}

/**
 * The box a trial tries, checked as a run checks it: the flow's owner
 * alone, an assistant's job box of the draft, the site's jobs on, the box's
 * settings as its check passes them (values of a run left empty).
 *
 * @param array  $viewer
 * @param array  $flow    ws_flow_for(), edit
 * @param string $node_id
 * @return array ok, error, graph, node, owner, action
 */
function ws_assist_trial_box($viewer, $flow, $node_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };

    if (!ws_assist_ready()) {
        return $fail(lang('This site cannot run assistant jobs yet: its database has to be upgraded.'));
    }

    if (((string) ($flow['access'] ?? '') !== 'edit') || !ws_flow_share_manager($viewer, $flow)) {
        return $fail(lang('Only the owner of a flow can try it.'));
    }

    $graph = ws_flow_graph_of($flow);
    $node = null;

    foreach ((array) $graph['nodes'] as $one) {
        if (((string) $one['id'] === (string) $node_id) && ((string) $one['kind'] === 'assist')) {
            $node = $one;
        }
    }

    if (!$node) {
        return $fail(lang('There is no such assistant box in the flow.'));
    }

    $owner = ws_change_viewer_for_id((int) $flow['owner_id']);

    if (!is_array($owner) || !ws_flow_builder($owner) || ws_flow_owner_disabled($flow['owner_id'])) {
        return $fail(lang('The owner of the flow is no longer on the staff, so the box did not run.'));
    }

    if (!ws_assist_site_settings()['on']) {
        return $fail(lang('Assistant jobs are turned off in Site Settings'));
    }

    $check = ws_step_assist_check($owner, (array) ($node['config'] ?? array()));

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    return array('ok' => true, 'error' => '', 'graph' => $graph, 'node' => $node, 'owner' => $owner, 'action' => ws_step_assist_apart($check['action'], array(), (array) $graph['nodes']));
}

/**
 * The records a list's trial takes after the cursor, read as a run reads
 * them.
 *
 * @param array $owner
 * @param array $config ws_step_assist_normalize()
 * @param int   $flow_id
 * @param array $node
 * @param int   $after
 * @return array ok, error, source, pick
 */
function ws_assist_trial_records($owner, $config, $flow_id, $node, $after)
{
    $sources = ws_assist_sources($owner);
    $refusal = ws_assist_list_refusal($config, $sources);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal);
    }

    $source = $sources[$config['source']];
    $conditions = ws_assist_filter_conditions($source, $config['filters'], array(
        'flow_id' => (int) $flow_id,
        'node_id' => (string) $node['id'],
        'now'     => time(),
        'today'   => function_exists('pg_content_review_today') ? pg_content_review_today() : date('Y-m-d'),
        'scope'   => (array) ($config['scope'] ?? array()),
    ));

    return array('ok' => true, 'error' => '', 'source' => $source, 'pick' => ws_assist_trial_pick($source, $conditions, $after));
}

/**
 * Before the start: how many records the filters match, how many the trial
 * takes and about how many tokens it spends. No assistant is asked.
 *
 * @param array  $viewer
 * @param array  $flow
 * @param string $node_id
 * @return array ok, error, trial
 */
function ws_assist_trial_look($viewer, $flow, $node_id)
{
    $box = ws_assist_trial_box($viewer, $flow, $node_id);

    if (!$box['ok']) {
        return $box;
    }

    $config = ws_step_assist_normalize($box['action']);
    $list = ($config['mode'] === 'list');
    $found = 0;

    if ($list) {
        $records = ws_assist_trial_records($box['owner'], $config, (int) $flow['id'], $box['node'], 0);

        if (!$records['ok']) {
            return $records;
        }

        $found = (int) $records['pick']['count'];
    }

    $jobs = (array) db_items("SELECT (tokens_in + tokens_out) AS tokens, looked FROM ws_assist_jobs WHERE flow_id = '" . (int) $flow['id'] . "'
        AND node_id = '" . e((string) $node_id) . "' AND trial = 0 AND finished_at > 0 ORDER BY id DESC LIMIT 5");
    $taken = $list ? min(WS_ASSIST_TRIAL_RECORDS, $found) : 1;

    return array('ok' => true, 'error' => '', 'trial' => array(
        'title'    => ws_assist_trial_title($box['node']),
        'list'     => $list,
        'found'    => $found,
        'taken'    => $taken,
        'tokens'   => ws_assist_trial_estimate($jobs, max(1, $taken)),
        'cost'     => ws_assist_trial_cost_line($list, $taken, ws_assist_trial_estimate($jobs, max(1, $taken))),
        'found_line' => $list ? (((int) $found === 1) ? lang('1 record matches the filters.') : lang(array('string' => '{var:1} records match the filters.', 'vars' => ws_assist_card_number($found)))) : '',
    ));
}

/**
 * The box's name as the panel heads it. Pure but for lang().
 *
 * @param array $node
 * @return string
 */
function ws_assist_trial_title($node)
{
    $label = trim((string) ($node['label'] ?? ''));

    return ($label !== '') ? $label : lang('Complete with an assistant');
}

/**
 * The cost line before the start. Pure but for lang().
 *
 * @param bool $list
 * @param int  $taken
 * @param int  $tokens
 * @return string
 */
function ws_assist_trial_cost_line($list, $taken, $tokens)
{
    if (!$list) {
        return lang(array('string' => 'The trial runs the job once and spends tokens (about {var:1}).', 'vars' => ws_assist_card_number($tokens)));
    }

    return lang(array('string' => 'The trial runs with the first {var:1} record{suffix:1} and spends tokens (about {var:2}).', 'vars' => array($taken, ws_assist_card_number($tokens)), 'suffix' => ((int) $taken === 1) ? '' : 's'));
}

/**
 * Starts a trial: its job, written as a run writes one but for no run and
 * no box, then its records (a list's next three after the cursor) handed
 * over as a run hands them, with no card.
 *
 * @param array  $viewer
 * @param array  $flow
 * @param string $node_id
 * @param int    $after   the last record of the trial before, 0 for the first
 * @return array ok, error, trial (ws_assist_trial_read())
 */
function ws_assist_trial_start($viewer, $flow, $node_id, $after)
{
    $box = ws_assist_trial_box($viewer, $flow, $node_id);

    if (!$box['ok']) {
        return $box;
    }

    $config = ws_step_assist_normalize($box['action']);
    $list = ($config['mode'] === 'list');

    if (($config['assistant'] === 'ai') && ws_assist_site_ai_spent()) {
        return array('ok' => false, 'error' => lang('The flows have used their share of Pinegrap AI\'s tokens for today.'));
    }

    $records = $list ? ws_assist_trial_records($box['owner'], $config, (int) $flow['id'], $box['node'], (int) $after) : null;

    if ($records && !$records['ok']) {
        return $records;
    }

    $config['per_run'] = WS_ASSIST_TRIAL_RECORDS;
    $config['values'] = (string) $box['action']['values'];
    $config += array(
        'token_budget' => ws_step_assist_tokens_budget($config['tokens'], $config['assistant'], function_exists('pg_ai_quota') ? pg_ai_quota() : null),
        'box_title'    => mb_substr(ws_assist_trial_title($box['node']), 0, 160),
        'flow_name'    => mb_substr((string) $flow['name'], 0, 160),
        'trial_flow'   => (int) $flow['id'],
        'trial_node'   => (string) $box['node']['id'],
        'trial_found'  => $records ? (int) $records['pick']['count'] : 0,
        'trial_from'   => $records ? (int) $records['pick']['from'] : 0,
        'trial_next'   => $records ? (int) $records['pick']['next'] : 0,
    );
    $now = time();

    db_q("INSERT INTO ws_assist_jobs (flow_id, run_id, step_id, node_id, channel_id, actor_id, assistant, mode, status, trial, config, log, created_at, started_at, updated_at)
        VALUES (0, 0, 0, '', ?, ?, ?, ?, 'running', 1, ?, '', ?, ?, ?)",
        array((int) $config['channel_id'], (int) $box['owner']['id'], (string) $config['assistant'], $config['mode'],
            (string) json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $now, $now, $now));
    $job_id = (int) mysqli_insert_id(db::$con);

    if ($job_id <= 0) {
        return array('ok' => false, 'error' => lang('The job could not be started.'));
    }

    db("UPDATE ws_assist_jobs SET node_id = '" . e(ws_assist_trial_node($job_id)) . "' WHERE id = '" . $job_id . "'");
    $job = ws_assist_job($job_id);
    $preset = ws_assist_preset_of($config['areas'], (string) ws_assist_site_settings()['ceiling']);

    if (!$list) {
        ws_assist_log($job_id, 'started', array('assistant' => $config['assistant'], 'mode' => 'single', 'preset' => $preset));

        if (ws_assist_request_add($job, $config) <= 0) {
            db("UPDATE ws_assist_jobs SET status = 'failed', outcome = 'failed', error = '" . e(lang('The job could not be started.')) . "', finished_at = '" . time() . "' WHERE id = '" . $job_id . "'");
        } else {
            ws_assist_job_go($job_id, false);
        }

        return ws_assist_trial_read($viewer, $flow, $job_id);
    }

    $source = $records['source'];
    $pick = $records['pick'];
    $position = 0;

    ws_assist_log($job_id, 'started', array('assistant' => (string) $config['assistant'], 'mode' => 'list', 'source' => (string) $source['key'],
        'taken' => count($pick['ids']), 'left_over' => (int) $pick['left_over'], 'again' => $pick['again'], 'preset' => $preset));

    // Each record as a run takes it: one not changed since the box's last
    // real look is skipped.
    foreach ($pick['ids'] as $id) {
        $fields = $source['fields']($box['owner'], $id);

        if ($fields === null) {
            continue;
        }

        $hash = ws_assist_content_hash($fields);
        $skip = ws_assist_skip_verdict($config['skip_same'], $hash, ws_assist_last_look((int) $flow['id'], (string) $box['node']['id'], (string) $source['type'], $id, PHP_INT_MAX));
        $title = $source['title']($box['owner'], $id);

        db_q("INSERT INTO ws_assist_items (job_id, flow_id, node_id, position, record_type, record_id, title, status, content_hash, started_at, finished_at)
            VALUES (?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            array($job_id, (string) $job['node_id'], ++$position, (string) $source['type'], (int) $id, mb_substr((string) $title, 0, 255),
                $skip ? 'skipped' : 'queued', $hash, $now, $skip ? $now : 0));

        if ($skip) {
            ws_assist_log($job_id, 'skipped', array('record_type' => (string) $source['type'], 'record_id' => (int) $id, 'title' => (string) $title), (int) mysqli_insert_id(db::$con));
        }
    }

    if (!in_array('queued', array_column((array) db_items("SELECT status FROM ws_assist_items WHERE job_id = '" . $job_id . "'"), 'status'), true)) {
        db_q("UPDATE ws_assist_jobs SET status = 'done', outcome = 'nothing', finished_at = ?, updated_at = ? WHERE id = ?", array($now, $now, $job_id));
        ws_assist_log($job_id, 'ended', array('outcome' => 'nothing', 'empty' => ($position === 0)));
    } else {
        ws_assist_job_go($job_id, true);
    }

    return ws_assist_trial_read($viewer, $flow, $job_id);
}

/**
 * A trial as the panel draws it: its state, the records found and tried,
 * a row for each record, the arrow it would leave by and the boxes after
 * it that would send, what it wanted outside its permission, its tokens
 * and time, and its job record marked "Trial".
 *
 * @param array $viewer
 * @param array $flow
 * @param int   $job_id
 * @return array ok, error, trial
 */
function ws_assist_trial_read($viewer, $flow, $job_id)
{
    $job = ws_assist_job((int) $job_id);
    $config = $job ? json_decode((string) $job['config'], true) : null;

    if (!$job || empty($job['trial']) || !is_array($config) || ((int) ($config['trial_flow'] ?? 0) !== (int) $flow['id'])
        || ((string) ($flow['access'] ?? '') !== 'edit') || !ws_flow_share_manager($viewer, $flow)) {
        return array('ok' => false, 'error' => lang('That trial could not be found.'));
    }

    // No hourly look waits on a trial: one still open past the box's
    // longest time stops here as that look would stop a run's. The wait for
    // the next tick, its screen closed, is none of that time.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_carry.php');

    if (in_array((string) $job['status'], array('queued', 'running'), true) && (ws_assist_time_used($job, $config, time()) > (int) ($config['time'] ?? WS_ASSIST_TIME))) {
        ws_assist_job_stop($job, 'time');
        ws_assist_job_settle((int) $job['id']);
        $job = ws_assist_job((int) $job['id']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');
    $items = ws_assist_api_items_as_read($viewer, (array) db_items("SELECT * FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' ORDER BY position"));
    $changes = (array) db_items("SELECT id, request_id, record_type, action, record_id, status, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' ORDER BY id");
    $lines = ws_assist_log_lines((string) $job['log']);
    $open = in_array((string) $job['status'], array('queued', 'running'), true);
    $item_type = function_exists('ws_assist_item_type') ? 'ws_assist_item_type' : 'strval';
    // The record names the kinds the reader may read, as the run view does.
    $reader = ws_assist_record_reader($viewer, $job, true);
    $reader['sees'] = ws_assist_record_kinds($viewer);
    $reader['closed'] = ws_assist_card_closed($viewer, $job, array_merge($items, $changes));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
    $reader['told'] = ws_assist_told($viewer, $job);
    $rows = ws_assist_trial_rows($items, $changes, $lines, $item_type, $reader);
    $questions = count(array_filter($rows, function ($row) {
        return $row['state'] === 'question';
    }));
    $stopped = in_array('stopped', array_column($lines, 'kind'), true);
    $leaves = ws_assist_trial_leaves(array('proposed' => count($changes) + count(array_filter($lines, function ($line) {
        return ((string) $line['kind'] === 'would') || (((string) $line['kind'] === 'proposed') && isset($line['values']['design']));
    })), 'questions' => $questions), (string) $job['status'] === 'failed', $stopped);
    $node = (string) ($config['trial_node'] ?? '');
    $sends = array();
    $kinds = ws_flow_kinds();

    foreach (ws_assist_trial_sends(ws_flow_graph_of($flow), $node, $leaves) as $send) {
        $kind = (string) ($kinds[$send['kind']]['label'] ?? $send['kind']);
        $sends[] = ($send['label'] !== '') ? $kind . ' “' . $send['label'] . '”' : $kind;
    }

    $record = ws_assist_record_data($job, $items, $changes, $reader, time());

    // Its proposals are held, so the job "ended" on them as rejected: the
    // record says the arrow a run would leave by instead.
    foreach ($record['lines'] as $index => $line) {
        if ((string) $line['kind'] === 'ended') {
            $record['lines'][$index]['detail'] = ws_assist_record_outcome_label($leaves);
        }
    }
    $started = (int) $job['started_at'];
    $ended = ((int) $job['finished_at'] > 0) ? (int) $job['finished_at'] : time();
    $taken = count($items);
    $found = (int) ($config['trial_found'] ?? 0);
    $from = (int) ($config['trial_from'] ?? 0);

    return array('ok' => true, 'error' => '', 'trial' => array(
        'job_id'   => (int) $job['id'],
        'state'    => $open ? 'working' : (((string) $job['status'] === 'failed') ? 'failed' : 'done'),
        'error'    => ((string) $job['status'] === 'failed') ? (string) $job['error'] : '',
        'title'    => (string) ($config['box_title'] ?? ''),
        'list'     => ((string) $job['mode'] === 'list'),
        'found'    => ((string) $job['mode'] === 'list') ? (($taken > 0)
            ? (((int) $found === 1) ? lang('1 record matches the filters; it was tried.') : lang(array('string' => '{var:1} records match the filters; records {var:2}–{var:3} were tried.', 'vars' => array(ws_assist_card_number($found), $from, $from + $taken - 1))))
            : (((int) $found === 1) ? lang('1 record matches the filters; it was not tried.') : lang(array('string' => '{var:1} records match the filters; none was tried.', 'vars' => ws_assist_card_number($found))))) : '',
        'rows'     => $rows,
        'leaves'   => $open ? '' : $leaves,
        'arrow'    => $open ? '' : lang(array('string' => 'Arrow: {var:1}', 'vars' => ws_assist_record_outcome_label($leaves))),
        'sends'    => $open ? '' : (empty($sends) ? lang('No box after it sends anything.')
            : lang(array('string' => 'It would go on to {var:1}; nothing is sent in a trial.', 'vars' => implode(', ', $sends)))),
        'refused'  => lang(array('string' => 'Outside its permission in the trial: {var:1}', 'vars' => ws_assist_trial_refused($lines))),
        'tokens'   => lang(array('string' => '{var:1} tokens', 'vars' => ws_assist_card_number((int) $job['tokens_in'] + (int) $job['tokens_out']))),
        'time'     => ($started > 0) ? ws_assist_record_duration($ended - $started) : '',
        'next'     => (!$open && ((string) $job['mode'] === 'list') && ($found > 0)) ? (int) ($config['trial_next'] ?? 0) : -1,
        // Its own pill would read its trial proposals as rejected.
        'record'   => array('trial' => true, 'trial_label' => lang('Trial'), 'pill' => null) + $record,
    ));
}

/**
 * The words the trial's panel draws before any answer. Pure but for
 * lang().
 *
 * @return array key => text
 */
function ws_assist_trial_labels()
{
    return array(
        'kicker'  => lang('Trial · nothing is written'),
        'start'   => lang('Start the trial'),
        'found'   => lang('Records found'),
        'working' => lang('The assistant is working on the trial…'),
        'see'     => lang('See the difference'),
        'correct' => lang('Correct the instruction'),
        'next'    => lang('Next 3 records'),
        'again'   => lang('Try again'),
        'record'  => lang('Job record'),
        'gone'    => lang('This change is no longer on the card.'),
        'close'   => lang('Close'),
    );
}

/**
 * The panel action ws_flow_assist_trial: do=look (the cost, before the
 * start), start (a trial after the cursor `after`) or read (`job_id`).
 *
 * @param array $viewer
 * @param array $request flow_id, node_id, do, after, job_id
 * @return array ok, error, trial
 */
function ws_assist_trial_action($viewer, $request)
{
    $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

    if (!$flow) {
        return array('ok' => false, 'error' => lang('Only the owner of a flow can change it.'));
    }

    $node_id = ws_flow_line($request['node_id'] ?? '', 32);
    $do = (string) ($request['do'] ?? 'look');

    if ($do === 'start') {
        // The box is looked at as the run looks at it, without the
        // inspections of the person's page (ws_audit_open()).
        $result = ws_request_carry(function () use ($viewer, $flow, $node_id, $request) {
            return ws_assist_trial_start($viewer, $flow, $node_id, max(0, (int) ($request['after'] ?? 0)));
        });
    } elseif ($do === 'read') {
        $result = ws_assist_trial_read($viewer, $flow, (int) ($request['job_id'] ?? 0));
    } else {
        $result = ws_request_carry(function () use ($viewer, $flow, $node_id) {
            return ws_assist_trial_look($viewer, $flow, $node_id);
        });
    }

    if ($result['ok']) {
        $result['trial']['labels'] = ws_assist_trial_labels();
    }

    return $result;
}
