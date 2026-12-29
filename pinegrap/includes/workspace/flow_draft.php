<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a flow an application proposes as a draft card.
 *
 * An application key or an OAuth connection proposes a flow in a channel with
 * the record changes of POST /workspace/channels/{id}/changes, as
 * {type: flow, action: draft, data, reason}: data is the flow as
 * POST /workspace/flows takes it (name, nodes, edges, notes, or template and
 * answers, and channel_id, its home). Nothing is created: the save is
 * rehearsed for the person it is proposed to (ws_flow_save_check()), the
 * draft is kept as a ws_ai_changes row of record_type 'flow', action
 * 'draft', and its card opens it as a new draft flow of theirs on the Flows
 * canvas (ws_flow_draft_open()), where they build on it and publish it in
 * their own session. Like a drafted scheduled action (scheduled_draft.php)
 * it is not one of ws_change_types() and is never applied; only the person
 * it is proposed to sees its boxes on the card.
 *
 * Pinegrap AI drafts the same card with its propose_flow tool, whose schema
 * is built from the box catalogue: a new flow laid out on the canvas here, or
 * changes (add, connect, remove, set) to a flow the person may change, made
 * again on that flow's draft when the card is opened.
 *
 * New flow's card that opens the assistant, where such a flow is asked for
 * in words, is offered by ws_flow_ai_start().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most boxes a draft card names; the rest are counted. */
define('WS_FLOW_DRAFT_CARD_BOXES', 12);

/** The most problems a draft card tells before it is opened. */
define('WS_FLOW_DRAFT_CARD_PROBLEMS', 3);

/**
 * A flow an application proposes, read for its shape only (pure): the action
 * is draft, data an object, its parts of the right types. The flow itself is
 * checked for the person (ws_flow_draft_proposal_row()).
 *
 * @param mixed $change the change, as sent
 * @return array ok, error, data (name, graph, template, answers: the ones sent), home (channel_id sent, 0 for none), notes
 */
function ws_flow_draft_proposal_input($change)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'data' => array(), 'home' => 0, 'notes' => array());
    };
    $is_list = function ($value) {
        return is_array($value) && (array_keys($value) === range(0, count($value) - 1));
    };
    $is_object = function ($value) use ($is_list) {
        return is_array($value) && (empty($value) || !$is_list($value));
    };

    $change = is_array($change) ? $change : array();

    if ((string) ($change['action'] ?? 'draft') !== 'draft') {
        return $fail(lang('A flow is proposed with the action draft: the person opens it as a new flow and publishes it.'));
    }

    $sent = $change['data'] ?? null;

    if (!$is_object($sent)) {
        return $fail(lang('data is the flow: an object of name, nodes, edges, notes (or template and answers) and channel_id.'));
    }

    // channel_id is one channel's id: a list, an object or a word would
    // otherwise be read as channel 1 or none.
    $home = $sent['channel_id'] ?? null;

    if (($home !== null) && !is_int($home) && !(is_string($home) && preg_match('/^\d+$/', $home))) {
        return $fail(lang('channel_id is the id of the channel the flow lives in.'));
    }

    $data = array();

    if (array_key_exists('name', $sent)) {
        $data['name'] = is_scalar($sent['name']) ? (string) $sent['name'] : '';
    }

    // The parts of a flow's graph as POST /workspace/flows takes them
    // (ws_api_flow_input()): frames, leave events and variables too, never
    // dropped. The layout is a word, not a list.
    $parts = array_values(array_intersect(array('nodes', 'edges', 'notes', 'frames', 'leave', 'variables'), array_keys($sent)));

    foreach ($parts as $part) {
        if (!(is_array($sent[$part]) && (empty($sent[$part]) || $is_list($sent[$part])))) {
            return $fail(lang(array('string' => '{var:1} is a list.', 'vars' => $part)));
        }
    }

    if (array_key_exists('template', $sent)) {
        if (!empty($parts) || array_key_exists('layout', $sent)) {
            return $fail(lang('Send a template or boxes, not both.'));
        }

        if (!is_string($sent['template']) || ($sent['template'] === '')) {
            return $fail(lang('template is the key of a flow template.'));
        }

        $data['template'] = $sent['template'];

        if (array_key_exists('answers', $sent)) {
            if (!$is_object($sent['answers'])) {
                return $fail(lang('answers is an object of setting type => value.'));
            }

            $data['answers'] = $sent['answers'];
        }
    } else {
        $graph = ws_flow_graph_empty();

        foreach ($parts as $part) {
            $graph[$part] = $sent[$part];
        }

        if (($sent['layout'] ?? '') === 'down') {
            $graph['layout'] = 'down';
        }

        // Boxes sent without places, as an assistant writes them, are laid
        // out; boxes with places of their own keep them.
        $data['graph'] = ws_flow_draft_place($graph);
    }

    $reason = trim(mb_substr(preg_replace('/\s+/u', ' ', is_scalar($change['reason'] ?? null) ? (string) $change['reason'] : ''), 0, 500));

    return array(
        'ok'    => true,
        'error' => '',
        'data'  => $data,
        'home'  => max(0, (int) $home),
        'notes' => ($reason !== '') ? array($reason) : array(),
    );
}

/**
 * Are these boxes all in one place, with more than one of them (pure)? A box
 * with no x or y stands at 0, 0.
 *
 * @param array $nodes the boxes, as sent
 * @return bool
 */
function ws_flow_draft_unplaced($nodes)
{
    $places = array();

    foreach ((array) $nodes as $node) {
        $node = is_array($node) ? $node : array();
        $places[ws_flow_coord($node['x'] ?? 0) . ',' . ws_flow_coord($node['y'] ?? 0)] = true;
    }

    return (count((array) $nodes) > 1) && (count($places) === 1);
}

/**
 * Places for the boxes of a graph that were sent without one (pure), as the
 * API, a proposed flow and Pinegrap AI's drafts take boxes: boxes all in one
 * place (ws_flow_draft_unplaced(), none given or the same x and y) are laid
 * out in columns from the start, as Tidy up does (ws_flow_tidy()); among
 * boxes with places, one sent without x or y is put after the box it
 * follows (ws_flow_auto_layout()). A graph whose boxes all came with places
 * is given back as sent.
 *
 * @param array $graph the graph, as sent
 * @return array the graph; normalized (ws_flow_graph_normalize()) when a box was placed
 */
function ws_flow_draft_place($graph)
{
    $nodes = is_array($graph['nodes'] ?? null) ? array_values($graph['nodes']) : array();
    $placed = array();
    $open = 0;

    foreach ($nodes as $node) {
        $node = is_array($node) ? $node : array();

        if (is_numeric($node['x'] ?? null) && is_numeric($node['y'] ?? null)) {
            $placed[] = ws_flow_token($node['id'] ?? '', 64);
        } else {
            $open++;
        }
    }

    $all = ws_flow_draft_unplaced($nodes) || (empty($placed) && ($open > 0));

    if (!$all && ($open === 0)) {
        return $graph;
    }

    $graph = ws_flow_graph_normalize($graph);

    if (!$all) {
        return ws_flow_auto_layout($graph, $placed);
    }

    $places = ws_flow_tidy($graph, array());

    foreach ($graph['nodes'] as $index => $node) {
        if (isset($places[$node['id']])) {
            $graph['nodes'][$index]['x'] = $places[$node['id']][0];
            $graph['nodes'][$index]['y'] = $places[$node['id']][1];
        }
    }

    return $graph;
}

/**
 * A flow an application proposes, as the row of its card: the save
 * rehearsed with the person it is proposed to (ws_flow_save_check(), the
 * check of POST /workspace/flows), so a flow they could not keep is refused
 * now; then kept as a ws_ai_changes row of record_type 'flow', action
 * 'draft', holding the name, the home and the graph as the check read them.
 * Its home is the channel_id sent, else the channel it is proposed in when a
 * flow may live there and the person reads it, else none.
 *
 * @param int   $asker_id   the person it is proposed to
 * @param mixed $change     the change, as sent
 * @param int   $channel_id the channel it is proposed in
 * @return array ok, error, row (as ws_changes_input() gives them)
 */
function ws_flow_draft_proposal_row($asker_id, $change, $channel_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'row' => null);
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_amounts.php');
    $sums = ws_change_currency_flow_change($change);
    $input = ws_flow_draft_proposal_input($sums['change']);

    if (!$input['ok'] || ($sums['error'] !== '')) {
        return $fail($input['error'] ?: $sums['error']);
    }

    if (!ws_flows_ready()) {
        return $fail(lang('This site cannot take proposed changes yet: its database has to be upgraded.'));
    }

    $viewer = function_exists('ws_ai_viewer') ? ws_ai_viewer((int) $asker_id) : null;

    if (!$viewer || !ws_can_schedule($viewer)) {
        return $fail(lang('The person this is proposed to cannot build flows, so a flow cannot be proposed.'));
    }

    $data = $input['data'];

    // A template's boxes with the answers written in, as POST /workspace/flows
    // makes them, filled for the person.
    if (isset($data['template'])) {
        // Beside an API call, Pinegrap AI hands one over as well.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

        $made = ws_api_flow_from_template(ws_flow_templates_for($viewer), $data, array_intersect_key($data, array('name' => true)));

        if (!$made['ok']) {
            return $fail($made['field'] . ': ' . $made['error']);
        }

        $data = $made['data'];
    }

    if ($input['home'] > 0) {
        $data['channel_id'] = $input['home'];
    } else {
        $here = ws_channel($channel_id);
        $data['channel_id'] = ($here && in_array((string) $here['kind'], array('public', 'private'), true) && ws_can_read_channel($viewer, $here)) ? (int) $here['id'] : 0;
    }

    // An assistant's draft never publishes a post unasked: the switch of a
    // "Write a post" box is a person's, a template's included.
    $data['graph'] = ws_step_post_box_switch_kept($data['graph'], null)['graph'];
    $checked = ws_flow_save_check($viewer, array_intersect_key($data, array('name' => true, 'channel_id' => true, 'graph' => true)));

    if (!$checked['ok']) {
        return $fail(($checked['field'] !== '') ? $checked['field'] . ': ' . $checked['error'] : $checked['error']);
    }

    $home = (int) ($checked['sets']['channel_id'] ?? 0);

    return array('ok' => true, 'error' => '', 'row' => array(
        'type'      => 'flow',
        'action'    => 'draft',
        'record_id' => 0,
        'fields'    => array(),
        'reason'    => '',
        'snapshot'  => array(
            'sentence'   => '',
            'data'       => array('name' => $checked['sets']['name'], 'channel_id' => $home, 'graph' => $checked['graph']),
            'notes'      => array_merge(ws_flow_empty_notes($viewer, $checked['graph']), $input['notes'], ws_step_post_box_draft_notes($checked['graph'])),
            'channel_id' => $home,
            // What the site converted, for the card's own row.
            'converted'  => ws_flow_draft_converted(is_array($change) ? ($change['reason'] ?? '') : '', is_array($sums['change']) ? ($sums['change']['reason'] ?? '') : ''),
        ),
    ));
}

/**
 * What a flow draft's card says of it (pure but for the start's channel,
 * read with the person's rights): how it starts, its boxes by kind and name,
 * and what stops it from being published yet. A draft that changes a flow
 * names its changes instead of the boxes.
 *
 * @param array      $viewer
 * @param array      $graph ws_flow_graph_normalize()
 * @param array|null $patch ws_flow_patch_apply() ops of a draft that changes a flow
 * @return array lines (name, label, text), problems (texts)
 */
function ws_flow_draft_outline($viewer, $graph, $patch = null)
{
    $kinds = ws_flow_kinds();
    $lines = array();

    if ($patch !== null) {
        $all = ws_flow_patch_lines($patch, $graph);
        $lines = array_slice($all, 0, WS_FLOW_DRAFT_CARD_BOXES);
        $more = count($all) - WS_FLOW_DRAFT_CARD_BOXES;
    } else {
        $start = ws_flow_start_text($viewer, $graph);

        if (($start !== null) && ($start !== '')) {
            $lines[] = array('name' => 'start', 'label' => lang('Starts'), 'text' => $start);
        }

        $names = ws_flow_box_names($graph['nodes'], $kinds);

        foreach (array_slice($graph['nodes'], 0, WS_FLOW_DRAFT_CARD_BOXES) as $node) {
            $kind = (string) $node['kind'];
            $lines[] = array('name' => 'box_' . $node['id'], 'label' => (string) ($kinds[$kind]['label'] ?? $kind), 'text' => $names[(string) $node['id']] ?? ws_flow_box_kind_name($node, $kinds));
        }

        $more = count($graph['nodes']) - WS_FLOW_DRAFT_CARD_BOXES;
    }

    // The rest of a patch are changes, still listed beside the card's
    // picture (workspace.js hides only box_ and more lines there).
    if (($more > 0) && ($patch !== null)) {
        $lines[] = array('name' => 'patch_more', 'label' => '', 'text' => lang(array('string' => 'and {var:1} more change{suffix:1}', 'vars' => $more, 'suffix' => ((int) $more === 1) ? '' : 's')));
    } elseif ($more > 0) {
        $lines[] = array('name' => 'more', 'label' => '', 'text' => (($more === 1) ? lang('and 1 more box') : lang(array('string' => 'and {var:1} more boxes', 'vars' => $more))));
    }

    // A flow that is changed is published by its owner, who may be somebody
    // else: its starts are asked without rights.
    $problems = ws_flow_draft_problem_texts($graph, ($patch === null) ? $viewer : null, ($patch !== null) ? array_column((array) $patch, 'id') : null);

    return array('lines' => $lines, 'problems' => array_slice($problems, 0, WS_FLOW_DRAFT_CARD_PROBLEMS));
}

/**
 * The flow a draft is about (pure): the one it was opened as, else the one
 * it changes; 0 while it is a new flow that is not made yet.
 *
 * @param mixed $draft the snapshot, decoded
 * @return int
 */
function ws_flow_draft_about($draft)
{
    $draft = is_array($draft) ? $draft : array();

    return (int) ($draft['flow_id'] ?? ($draft['base']['flow_id'] ?? 0));
}

/**
 * Whether a reader reads what a flow draft holds: the person it is proposed
 * to, while the flow is not made yet; after that as far as they reach the
 * flow itself (ws_flow_for()), asked at each read, whatever their role.
 *
 * @param array  $viewer
 * @param array  $row   ws_ai_changes
 * @param mixed  $draft its snapshot, decoded
 * @param string $need  view for the name of the flow, edit for its boxes
 * @return bool
 */
function ws_flow_draft_sees($viewer, $row, $draft, $need = 'edit')
{
    if ((int) ($row['requested_by'] ?? 0) !== (int) $viewer['id']) {
        return false;
    }

    $about = ws_flow_draft_about($draft);

    return ($about <= 0) || (ws_flow_for($viewer, $about, $need) !== null);
}

/**
 * A flow draft on the card, as ws_changes_map() draws a change. Only the
 * person it is proposed to sees its name and boxes, and only they open it.
 * Where they no longer reach the flow it is about (ws_flow_draft_sees(): to
 * change it while the draft waits, as opening it asks, to view it after) the
 * card names its kind and number alone.
 *
 * @param array  $viewer
 * @param array  $row      ws_ai_changes
 * @param array  $people   ws_people()
 * @param bool   $can_post may the viewer post where the card is
 * @param string $proposer the application that proposed it
 * @return array
 */
function ws_flow_draft_change_entry($viewer, $row, $people, $can_post, $proposer = '')
{
    $draft = json_decode((string) $row['snapshot'], true);
    $draft = is_array($draft) ? $draft : array();
    $data = is_array($draft['data'] ?? null) ? $draft['data'] : array();
    $notes = array_values(array_filter(array_map('strval', (array) ($draft['notes'] ?? array()))));
    $pending = ($row['status'] === 'pending');
    $asker = ((int) $row['requested_by'] === (int) $viewer['id']);
    $sees = ws_flow_draft_sees($viewer, $row, $draft, $pending ? 'edit' : 'view');
    $closed = $asker && !$sees;
    $may = $pending && $sees && $can_post && ws_can_schedule($viewer);
    $label = $sees ? (string) ($data['name'] ?? '') : '';
    $items = array();

    if ($closed) {
        $label = ws_change_kind_said(lang('Flow') . ' #' . ws_flow_draft_about($draft), isset($draft['base']) ? 'update' : 'create', (string) $row['status']);
    }

    $beside = $notes;

    if ($may) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_amounts.php');
        $graph = ws_flow_graph_normalize($data['graph'] ?? array());
        $converted = (string) ($draft['converted'] ?? '');
        $outline = ws_flow_draft_outline($viewer, $graph, isset($draft['base']) ? (array) ($draft['patch'] ?? array()) : null);
        $touched = isset($draft['base']) ? (array) ($draft['touched'] ?? array()) : null;
        // These come first: the card in the panel folds its later rows.
        $items = array_merge(ws_flow_draft_opt_in_rows($graph, $touched), ws_flow_draft_amount_rows($graph, $touched, $converted));
        $beside = ws_flow_draft_notes_beside($notes, $converted);

        foreach ($outline['lines'] as $line) {
            $items[] = array('name' => $line['name'], 'label' => $line['label'], 'from' => '', 'to' => $line['text'], 'html' => '');
        }

        if (!empty($outline['problems'])) {
            $problem = lang(array('string' => 'Before it is published: {var:1}', 'vars' => implode(' ', $outline['problems'])));
            $notes[] = $problem;
            $beside[] = $problem;
        }
    }

    return array(
        'id'           => (int) $row['id'],
        'type'         => 'flow',
        'type_label'   => lang('Flow'),
        'action'       => 'draft',
        'action_label' => ($pending && !$closed) ? lang('Draft') : '',
        'record_html'  => '',
        'record_label' => $label,
        'fields'       => $items,
        'count'        => count($items),
        'hidden'       => $closed,
        'reason'       => ($sees && $pending) ? implode(' ', $beside) : '',
        'warning'      => '',
        'status'       => (string) $row['status'],
        'error'        => ($sees || ((string) $row['error'] === '')) ? (string) $row['error'] : lang('It could not be applied.'),
        'asker'        => (string) ($people[(int) $row['requested_by']]['name'] ?? ''),
        'decided_by'   => (string) ($people[(int) $row['decided_by']]['name'] ?? ''),
        'decided'      => ((int) $row['decided_at'] > 0) ? ws_time_label($row['decided_at']) : '',
        'decision_id'  => 0,
        // The flow it was opened as (ws_flow_draft_open()), for the one it
        // was proposed to.
        'flow_id'      => $sees ? (int) ($draft['flow_id'] ?? 0) : 0,
        // Not applied: opened as a new flow and published there.
        'can_apply'    => false,
        'no_right'     => $pending && $asker && ($closed || !ws_can_schedule($viewer)),
        'can_dismiss'  => $pending && $can_post && ($asker || ((int) $viewer['role'] < 3)),
        'blocked'      => '',
        'proposer'     => (string) $proposer,
        // The card draws the flow small (ws_flow_draft_card_graph_read()):
        // while it waits for its person, and once it is opened as a flow.
        'window'       => $may || ($sees && ($row['status'] === 'applied') && ((int) ($draft['flow_id'] ?? 0) > 0)),
        // It makes a flow of its own, changing none there is.
        'new_flow'     => $may && !isset($draft['base']),
        'draft'        => $may ? array(
            'channel_id' => (int) ($draft['channel_id'] ?? 0),
            'sentence'   => '',
            'data'       => array('name' => (string) ($data['name'] ?? '')),
            'notes'      => $notes,
        ) : null,
    );
}

/**
 * A flow draft as the new flow it opens as (pure): its name, its home and
 * its graph, as the proposal's check kept them.
 *
 * @param array $draft the snapshot, decoded
 * @return array name, channel_id, graph, left
 */
function ws_flow_draft_flow_input($draft)
{
    $data = is_array($draft['data'] ?? null) ? $draft['data'] : array();
    $name = trim(is_scalar($data['name'] ?? null) ? (string) $data['name'] : '');

    return array(
        'name'       => ($name !== '') ? $name : lang('Flow'),
        'channel_id' => max(0, (int) ($data['channel_id'] ?? 0)),
        'graph'      => ws_flow_graph_normalize($data['graph'] ?? array()),
        'left'       => array(),
    );
}

/**
 * Writes a draft card's flow as a new draft flow of the person it waits for
 * and marks the card applied with it: the home only when a flow may still
 * live there and they read it, else none. The flow's own save checks it all
 * again.
 *
 * @param array $viewer
 * @param array $row        ws_ai_changes, pending
 * @param array $draft      its snapshot, decoded
 * @param array $input      name, channel_id (the home), graph, left
 * @return array ok, error, flow_id, left
 */
function ws_flow_draft_opened($viewer, $row, $draft, $input)
{
    $home = ws_channel($input['channel_id']);
    $public = $home && in_array((string) $home['kind'], array('public', 'private'), true) && ws_can_read_channel($viewer, $home);
    $graph = ws_step_post_box_switch_kept($input['graph'], null)['graph'];
    $saved = ws_flow_save($viewer, array('name' => $input['name'], 'channel_id' => $public ? (int) $home['id'] : 0, 'graph' => $graph));

    if (!$saved['ok']) {
        return array('ok' => false, 'error' => $saved['error'], 'flow_id' => 0, 'left' => array());
    }

    ws_flow_draft_mark_opened($viewer, $row, $draft, (int) $saved['flow_id']);

    return array('ok' => true, 'error' => '', 'flow_id' => (int) $saved['flow_id'], 'left' => $input['left']);
}

/**
 * Marks a draft card applied with the flow it was opened as, while it still
 * waits.
 *
 * @param array $viewer
 * @param array $row     ws_ai_changes
 * @param array $draft   its snapshot, decoded
 * @param int   $flow_id
 */
function ws_flow_draft_mark_opened($viewer, $row, $draft, $flow_id)
{
    $draft['flow_id'] = (int) $flow_id;

    db("UPDATE ws_ai_changes SET status = 'applied', error = '',
            snapshot = '" . e(json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)) . "',
            decided_by = '" . (int) $viewer['id'] . "', decided_at = '" . time() . "'
        WHERE id = '" . (int) $row['id'] . "' AND status = 'pending'");

    if (mysqli_affected_rows(db::$con) === 1) {
        ws_message_touch($row['message_id']);
        ws_change_told_job($row);
    }
}

/**
 * Opens a draft card as a new flow of the person it waits for: a proposed
 * flow here, a drafted scheduled action through
 * ws_scheduled_draft_flow_open(). Only while it waits, where they may still
 * post, with the right to build flows.
 *
 * @param array $viewer
 * @param int   $change_id the ws_ai_changes row of the draft
 * @return array ok, error, flow_id, left
 */
function ws_flow_draft_open($viewer, $change_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'flow_id' => 0, 'left' => array());
    };

    if (!function_exists('ws_changes_ready') || !ws_changes_ready() || !ws_flows_ready()) {
        return $fail(lang('The database has to be updated first.'));
    }

    // One opening of a card at a time: two clicks, or the card in two tabs,
    // each read it waiting and saved a new flow before either marked it
    // opened. The second waits here and then finds it opened.
    $lock = ws_flow_draft_open_lock($change_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $fail(lang('This draft is being opened. Try again in a moment.'));
    }

    $opened = ws_flow_draft_open_held($viewer, $change_id);

    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $opened;
}

/**
 * The name of the lock one opening of a draft card holds (pure). GET_LOCK
 * names belong to the whole database server, so the name carries the
 * card's id.
 *
 * @param int $change_id
 * @return string
 */
function ws_flow_draft_open_lock($change_id)
{
    return 'pg_ws_flow_draft_open_' . (int) $change_id;
}

/**
 * ws_flow_draft_open() once it holds the card's lock: the card read anew,
 * so an opening that waited finds it opened.
 *
 * @param array $viewer
 * @param int   $change_id
 * @return array ok, error, flow_id, left
 */
function ws_flow_draft_open_held($viewer, $change_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'flow_id' => 0, 'left' => array());
    };

    $row = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "' AND record_type IN ('flow', 'scheduled') AND action = 'draft'");

    if (is_array($row) && ($row['record_type'] !== 'flow')) {
        return ws_scheduled_draft_flow_open($viewer, $change_id);
    }

    if (!is_array($row) || ((int) $row['requested_by'] !== (int) $viewer['id'])) {
        return $fail(lang('That draft could not be found.'));
    }

    if ($row['status'] !== 'pending') {
        return $fail(lang('This draft was already opened or dismissed.'));
    }

    if (!ws_can_schedule($viewer) || !ws_change_place_open($viewer, $row)) {
        return $fail(lang('Only staff in the team can build flows.'));
    }

    $draft = json_decode((string) $row['snapshot'], true);
    $draft = is_array($draft) ? $draft : array();

    // Changes to a flow that exists (propose_flow with flow_id).
    if (isset($draft['base'])) {
        return ws_flow_draft_patch_open($viewer, $row, $draft);
    }

    return ws_flow_draft_opened($viewer, $row, $draft, ws_flow_draft_flow_input($draft));
}

// ─── The card as a mini flow window ─────────────────────────────────────

/** Margin around the boxes of a card's window, in px. */
define('WS_FLOW_CARD_PAD', 16);

/** A box on a card's window, in px. */
define('WS_FLOW_CARD_BOX_W', 128);
define('WS_FLOW_CARD_BOX_H', 60);

/**
 * A box on the canvas, in canvas units: places are scaled by the card's box
 * over this, across and down apart, so the gaps between boxes keep their
 * share of a box.
 */
define('WS_FLOW_CARD_CANVAS_W', 208);
define('WS_FLOW_CARD_CANVAS_H', 80);

/** Px between two threads leaving one output dot. */
define('WS_FLOW_CARD_THREAD_GAP', 3);

/**
 * The kinds of box that send something out of Pinegrap or write a record:
 * the card marks them so the person sees what the flow does beyond itself.
 *
 * @return string[]
 */
function ws_flow_card_outbound_kinds()
{
    return array('email', 'sms', 'whatsapp', 'task_digest', 'webhook', 'mcp', 'change', 'row_add', 'row_set');
}

/**
 * A draft's graph as its card draws it (pure but for the kinds' words and a
 * row start box's columns): each box with its kind, its name as the canvas
 * gives it (ws_flow_box_names()) and place moved so the leftmost and topmost box
 * sit at the margin, whether it sends or writes outside, how a patch marks
 * it (ws_flow_patch_marks()) and whether it can be tried (every kind but the
 * value boxes, which only hold values); the threads; the names of the boxes
 * a patch removed; the data threads (ws_flow_card_threads()); and the size
 * of the whole, in px. Each box's third line (said, failed) is filled by
 * ws_flow_card_tries().
 *
 * @param array      $graph ws_flow_graph_normalize(), the patch made
 * @param array|null $patch ws_flow_patch_apply() ops of a draft that changes a flow
 * @return array nodes, edges, threads, removed, width, height
 */
function ws_flow_card_graph($graph, $patch = null)
{
    $kinds = ws_flow_kinds();
    $outbound = array_flip(ws_flow_card_outbound_kinds());
    $marks = array();

    foreach (($patch !== null) ? ws_flow_patch_marks($patch, $graph) : array() as $mark) {
        $marks[$mark['id']] = $mark['mark'];
    }

    $removed = ws_flow_patch_removed($patch, $graph);
    $left = null;
    $top = null;

    foreach ($graph['nodes'] as $node) {
        $left = ($left === null) ? (int) $node['x'] : min($left, (int) $node['x']);
        $top = ($top === null) ? (int) $node['y'] : min($top, (int) $node['y']);
    }

    $nodes = array();
    $there = array();
    $width = 0;
    $height = 0;
    // A box is named as the canvas names it: an untitled one by its kind,
    // never by its internal id ("start", "post_1").
    $names = ws_flow_box_names($graph['nodes'], $kinds);

    foreach ($graph['nodes'] as $node) {
        $kind = (string) $node['kind'];
        $x = (int) round(((int) $node['x'] - (int) $left) * WS_FLOW_CARD_BOX_W / WS_FLOW_CARD_CANVAS_W) + WS_FLOW_CARD_PAD;
        $y = (int) round(((int) $node['y'] - (int) $top) * WS_FLOW_CARD_BOX_H / WS_FLOW_CARD_CANVAS_H) + WS_FLOW_CARD_PAD;
        $there[$node['id']] = true;
        $width = max($width, $x + WS_FLOW_CARD_BOX_W + WS_FLOW_CARD_PAD);
        $height = max($height, $y + WS_FLOW_CARD_BOX_H + WS_FLOW_CARD_PAD);

        $nodes[] = array(
            'id'       => (string) $node['id'],
            'kind'     => $kind,
            'label'    => (string) ($kinds[$kind]['label'] ?? $kind),
            'name'     => (string) ($names[(string) $node['id']] ?? ws_flow_box_kind_name($node, $kinds)),
            'x'        => $x,
            'y'        => $y,
            'outbound' => isset($outbound[$kind]),
            'mark'     => (string) ($marks[$node['id']] ?? ''),
            'try'      => isset($kinds[$kind]) && empty($kinds[$kind]['pure']),
            'said'     => '',
            'failed'   => false,
        );
    }

    $edges = array();

    foreach ($graph['edges'] as $edge) {
        if (isset($there[$edge['from']], $there[$edge['to']])) {
            $edges[] = array('from' => (string) $edge['from'], 'to' => (string) $edge['to'], 'on' => (string) $edge['on']);
        }
    }

    $threads = ws_flow_card_threads($graph, $nodes);

    foreach ($threads as $thread) {
        $height = max($height, (int) ceil(max($thread['y1'], $thread['y2']) + ($thread['cy'] - max($thread['y1'], $thread['y2'])) / 2) + WS_FLOW_CARD_PAD / 2);
    }

    return array('nodes' => $nodes, 'edges' => $edges, 'threads' => $threads, 'removed' => $removed, 'width' => $width, 'height' => $height);
}

/**
 * The names of the boxes a patch removed that the graph no longer holds
 * (pure): a box added and removed in the same patch is not listed; a box
 * is named as the patch named it, else by its id.
 *
 * @param array|null $patch ws_flow_patch_apply() ops
 * @param array      $graph ws_flow_graph_normalize(), the patch made
 * @return string[]
 */
function ws_flow_patch_removed($patch, $graph)
{
    $removed = array();
    $added = array();

    foreach ((array) $patch as $op) {
        $what = (is_array($op) && is_scalar($op['op'] ?? null)) ? (string) $op['op'] : '';
        $id = (is_array($op) && is_scalar($op['id'] ?? null)) ? (string) $op['id'] : '';

        if (($what === 'add') && ($id !== '')) {
            $added[$id] = true;
        } elseif (($what === 'remove') && ($id !== '') && !isset($added[$id])) {
            $removed[$id] = is_scalar($op['name'] ?? null) ? (string) $op['name'] : $id;
        }
    }

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        unset($removed[(string) ($node['id'] ?? '')]);
    }

    return array_values($removed);
}

/**
 * A draft's graph as the read-only Flows canvas draws it on its card (pure
 * but for the kinds' words and a row start box's columns): the graph at
 * its real places (never ws_flow_card_graph()'s scaled ones), each box's
 * name as the canvas gives it (ws_flow_box_names()), the boxes a patch
 * added or changed (ws_flow_patch_marks()), the names of those it removed,
 * and per box whether it can be tried, with its dry run's line left empty
 * for ws_flow_card_tries() to fill (said, failed).
 *
 * @param array      $graph ws_flow_graph_normalize(), the patch made
 * @param array|null $patch ws_flow_patch_apply() ops of a draft that changes a flow
 * @return array graph, names, mark, removed, nodes (id, try, said, failed)
 */
function ws_flow_card_view($graph, $patch = null)
{
    $kinds = ws_flow_kinds();
    $nodes = array();

    foreach ($graph['nodes'] as $node) {
        $kind = (string) $node['kind'];
        $nodes[] = array(
            'id'     => (string) $node['id'],
            'try'    => isset($kinds[$kind]) && empty($kinds[$kind]['pure']),
            'said'   => '',
            'failed' => false,
        );
    }

    return array(
        'graph'   => $graph,
        'names'   => (object) ws_flow_box_names($graph['nodes'], $kinds),
        'mark'    => ($patch !== null) ? ws_flow_patch_marks($patch, $graph) : array(),
        'removed' => ws_flow_patch_removed($patch, $graph),
        'nodes'   => $nodes,
    );
}

/**
 * The dry run of each box of a card's view, keyed by box (pure): what
 * ws_flow_card_tries() filled, the boxes that can be tried only.
 *
 * @param array[] $nodes ws_flow_card_view() nodes, tried
 * @return array box id => {said, failed}
 */
function ws_flow_card_view_tries($nodes)
{
    $out = array();

    foreach ($nodes as $node) {
        if (!empty($node['try'])) {
            $out[(string) $node['id']] = array('said' => (string) $node['said'], 'failed' => (bool) $node['failed']);
        }
    }

    return $out;
}

/**
 * The type a box's value has, as a thread's colour takes it (pure): number
 * for the counting types, text for the rest, as the canvas colours them.
 * Text, outcome and status of every box are text.
 *
 * @param array  $node  ws_flow_graph_normalize() box
 * @param array  $kinds ws_flow_kinds()
 * @param string $key   the value, {{node.<id>.<key>}}
 * @return string number | text
 */
function ws_flow_card_value_type($node, $kinds, $key)
{
    $kind = (string) $node['kind'];

    if ($kind === 'constants') {
        $outputs = function_exists('ws_flow_constants_outputs') ? ws_flow_constants_outputs($node['config']) : array();
    } elseif (($kind === 'for_each') && function_exists('ws_flow_loop_outputs')) {
        $outputs = ws_flow_loop_outputs($node['config']);
    } elseif (!empty($kinds[$kind]['step']) && function_exists('ws_step_outputs')) {
        $outputs = ws_step_outputs($kind, $node['config']);
    } else {
        $outputs = (array) ($kinds[$kind]['outputs'] ?? array());
    }

    foreach ($outputs as $output) {
        if ((string) $output['key'] === (string) $key) {
            return in_array((string) $output['type'], array('number', 'integer', 'money'), true) ? 'number' : 'text';
        }
    }

    return 'text';
}

/**
 * The sag of a data thread in a card's window, in px (pure): the control
 * point of its curve sits this far below the lower of its two ends, so a
 * longer span hangs a little more.
 *
 * @param int|float $span the horizontal distance between its ends
 * @return float
 */
function ws_flow_card_thread_sag($span)
{
    return 10 + 0.05 * abs((float) $span);
}

/**
 * The data threads of a card's window (pure): one for each box and field
 * another box's value fills (ws_flow_template_threads()), with the value it
 * reads, its type and its tone (the type's three tones taken in turn), and
 * where it is drawn. It leaves its value's dot on the source box's bottom
 * edge (one dot per value used, spread along the edge) and ends on the
 * bottom edge of the box it fills (spread likewise), a quadratic curve
 * whose control point sits ws_flow_card_thread_sag() below its lower end.
 * Threads of one dot leave it WS_FLOW_CARD_THREAD_GAP apart, the farthest
 * on the left and hanging that much deeper per place, so they never cross
 * near the dot.
 *
 * @param array   $graph ws_flow_graph_normalize()
 * @param array[] $nodes the card's boxes (id, x, y)
 * @return array[] from, to, key, value, type, tone, dot_x (the dot's middle), x1, y1, x2, y2, cx, cy
 */
function ws_flow_card_threads($graph, $nodes)
{
    $kinds = ws_flow_kinds();
    $by = array();
    $places = array();

    foreach ($graph['nodes'] as $node) {
        $by[(string) $node['id']] = $node;
    }

    foreach ($nodes as $node) {
        $places[$node['id']] = $node;
    }

    $threads = array();
    $tones = array();
    $dots = array();
    $ends = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    foreach (ws_flow_template_threads($graph) as $thread) {
        if (!isset($places[$thread['from']], $places[$thread['to']])) {
            continue;
        }

        // The value it reads: the first {{node.<from>.<value>}} of the field.
        $texts = array();
        $config = $by[$thread['to']]['config'][$thread['key']] ?? '';

        if (is_array($config)) {
            array_walk_recursive($config, function ($item) use (&$texts) {
                $texts[] = $item;
            });
        } else {
            $texts[] = $config;
        }

        $value = '';

        foreach ($texts as $text) {
            if (is_string($text) && preg_match_all(WS_STEP_VALUE_PATTERN, $text, $found, PREG_SET_ORDER)) {
                foreach ($found as $match) {
                    if ($match[1] === $thread['from']) {
                        $value = $match[2];
                        break 2;
                    }
                }
            }
        }

        $type = ws_flow_card_value_type($by[$thread['from']], $kinds, $value);
        $tones[$type] = $tones[$type] ?? 0;
        $dot = $thread['from'] . '.' . $value;

        if (!isset($dots[$thread['from']][$dot])) {
            $dots[$thread['from']][$dot] = count($dots[$thread['from']] ?? array());
        }

        $ends[$thread['to']][] = count($threads);
        $threads[] = $thread + array('value' => $value, 'type' => $type, 'tone' => ($tones[$type]++) % 3, 'dot' => $dot);
    }

    // Where each end sits: dots spread along the source's bottom edge,
    // ends along the target's.
    foreach ($threads as $n => $thread) {
        $from = $places[$thread['from']];
        $count = count($dots[$thread['from']]);
        $threads[$n]['x1'] = $from['x'] + (int) round(WS_FLOW_CARD_BOX_W * ($dots[$thread['from']][$thread['dot']] + 1) / ($count + 1));
        $threads[$n]['y1'] = $from['y'] + WS_FLOW_CARD_BOX_H;

        $to = $places[$thread['to']];
        $place = array_search($n, $ends[$thread['to']], true);
        $threads[$n]['x2'] = $to['x'] + (int) round(WS_FLOW_CARD_BOX_W * ($place + 1) / (count($ends[$thread['to']]) + 1));
        $threads[$n]['y2'] = $to['y'] + WS_FLOW_CARD_BOX_H;
    }

    // Threads of one dot: the farthest first, on the left, deepest.
    $fans = array();

    foreach ($threads as $n => $thread) {
        $fans[$thread['dot']][] = $n;
    }

    foreach ($fans as $fan) {
        usort($fan, function ($a, $b) use ($threads) {
            return abs($threads[$b]['x2'] - $threads[$b]['x1']) - abs($threads[$a]['x2'] - $threads[$a]['x1']);
        });

        $many = count($fan);

        foreach ($fan as $place => $n) {
            $threads[$n]['dot_x'] = $threads[$n]['x1'];
            $threads[$n]['x1'] += $place * WS_FLOW_CARD_THREAD_GAP - intdiv(($many - 1) * WS_FLOW_CARD_THREAD_GAP, 2);
            $threads[$n]['deeper'] = ($many - 1 - $place) * WS_FLOW_CARD_THREAD_GAP;
        }
    }

    $out = array();

    foreach ($threads as $thread) {
        $sag = ws_flow_card_thread_sag($thread['x2'] - $thread['x1']) + $thread['deeper'];

        $out[] = array(
            'from'  => (string) $thread['from'],
            'to'    => (string) $thread['to'],
            'key'   => (string) $thread['key'],
            'value' => $thread['value'],
            'type'  => $thread['type'],
            'tone'  => $thread['tone'],
            'dot_x' => $thread['dot_x'],
            'x1'    => $thread['x1'],
            'y1'    => $thread['y1'],
            'x2'    => $thread['x2'],
            'y2'    => $thread['y2'],
            'cx'    => (int) round(($thread['x1'] + $thread['x2']) / 2),
            'cy'    => (int) round(max($thread['y1'], $thread['y2']) + $sag),
        );
    }

    return $out;
}

/**
 * The flow a card's window tries its boxes on (pure): a waiting new flow,
 * as a flow of the person's own in memory (owner the asker, a draft holding
 * the graph, edit access), so the
 * try reads with the asker's rights and nothing is written; a waiting patch
 * none, as its flow's owner alone tries boxes (ws_flow_box_try()); an
 * opened draft its flow, only where the person may try it.
 *
 * @param array      $viewer
 * @param string     $state   new (a waiting new flow) | patch | opened
 * @param array      $graph   ws_flow_graph_normalize(), for new
 * @param array|null $flow    the flow, for opened (ws_flow_for())
 * @param bool       $can_try for opened (ws_flow_share_manager())
 * @param string     $name    the flow's name, for new
 * @return array|null a flow row for ws_flow_box_try()
 */
function ws_flow_card_try_flow($viewer, $state, $graph, $flow = null, $can_try = false, $name = '')
{
    if ($state === 'new') {
        return array(
            'id'         => 0,
            'owner_id'   => (int) $viewer['id'],
            'name'       => (string) $name,
            'status'     => 'draft',
            'channel_id' => 0,
            'draft'      => json_encode($graph),
            'access'     => 'edit',
        );
    }

    return (($state === 'opened') && $can_try && is_array($flow)) ? $flow : null;
}

/**
 * A box's third line on a card's window from its try (pure): what it would
 * do, or why it would not run; none when the try itself was refused.
 *
 * @param array $tried ws_flow_box_try()
 * @return array|null said, failed
 */
function ws_flow_card_try_line($tried)
{
    if (empty($tried['ok'])) {
        return null;
    }

    if ((string) ($tried['refusal'] ?? '') !== '') {
        return array('said' => lang(array('string' => 'It would not run: {var:1}', 'vars' => (string) $tried['refusal'])), 'failed' => true);
    }

    return array('said' => (string) ($tried['said'] ?? ''), 'failed' => false);
}

/**
 * Fills each box's third line of a card's window with its dry run
 * (ws_flow_box_try(), which writes nothing), on the flow
 * ws_flow_card_try_flow() gives; none without one.
 *
 * @param array      $viewer
 * @param array|null $flow
 * @param array      $card ws_flow_card_graph() or ws_flow_card_view()
 * @return array the card
 */
function ws_flow_card_tries($viewer, $flow, $card)
{
    if (!is_array($flow) || !function_exists('ws_flow_box_try')) {
        return $card;
    }

    $tries = array();

    foreach ($card['nodes'] as $n => $node) {
        if ($node['try']) {
            $tries[$n] = ws_flow_box_try($viewer, $flow, array('node_id' => $node['id'])) + array('node_id' => $node['id']);
        }
    }

    if ($tries) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
        $tries = ws_flow_tried_as_read($viewer, $tries, ws_flow_graph_of($flow), ws_change_reader_scopes());
    }

    foreach ($card['nodes'] as $n => $node) {
        $line = isset($tries[$n]) ? ws_flow_card_try_line($tries[$n]) : null;

        if ($line !== null) {
            $card['nodes'][$n]['said'] = $line['said'];
            $card['nodes'][$n]['failed'] = $line['failed'];
        }
    }

    return $card;
}

/**
 * What a flow draft's card draws, for the person it was proposed to.
 * While it waits: the drafted flow, or the patch made again on the flow's
 * draft as it is now (edit access needed, as opening it asks), with the
 * rights ws_flow_draft_open() checks. Once opened: the flow's draft as it is
 * now, its boxes linked to the canvas, tried by the one who may manage the
 * flow (ws_flow_box_try() asks the same). Nothing is written.
 *
 * @param array $viewer
 * @param int   $change_id the ws_ai_changes row of the draft
 * @return array ok, error, graph (ws_flow_graph_normalize()), patch (ops or
 *               null), tries (ws_flow_card_try_flow()), flow_id, can_try
 */
function ws_flow_draft_card_source($viewer, $change_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'graph' => null, 'patch' => null, 'tries' => null, 'flow_id' => 0, 'can_try' => false);
    };

    if (!function_exists('ws_changes_ready') || !ws_changes_ready() || !ws_flows_ready()) {
        return $fail(lang('The database has to be updated first.'));
    }

    $row = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "' AND record_type = 'flow' AND action = 'draft'");

    if (!is_array($row) || ((int) $row['requested_by'] !== (int) $viewer['id'])) {
        return $fail(lang('That draft could not be found.'));
    }

    $draft = json_decode((string) $row['snapshot'], true);
    $draft = is_array($draft) ? $draft : array();
    $patch = isset($draft['base']) ? (array) ($draft['patch'] ?? array()) : null;

    if ($row['status'] === 'applied') {
        $flow = ws_flow_for($viewer, (int) ($draft['flow_id'] ?? 0), 'view');

        if (!$flow || ($flow['status'] === 'binned')) {
            return $fail(lang('The flow this draft was opened as is gone, or you may no longer see it.'));
        }

        $graph = ws_flow_card_opened_graph($flow, ws_flow_version($flow['version_id']));

        if ($graph === null) {
            return $fail(lang('The flow this draft was opened as is gone, or you may no longer see it.'));
        }

        $can_try = ws_flow_share_manager($viewer, $flow);

        return array('ok' => true, 'error' => '', 'graph' => $graph, 'patch' => $patch,
            'tries' => ws_flow_card_try_flow($viewer, 'opened', null, $flow, $can_try), 'flow_id' => (int) $flow['id'], 'can_try' => $can_try);
    }

    if ($row['status'] !== 'pending') {
        return $fail(lang('This draft was already opened or dismissed.'));
    }

    if (!ws_can_schedule($viewer) || !ws_change_place_open($viewer, $row)) {
        return $fail(lang('Only staff in the team can build flows.'));
    }

    $name = '';

    if ($patch === null) {
        $input = ws_flow_draft_flow_input($draft);
        $graph = $input['graph'];
        $name = $input['name'];
    } else {
        $flow = ws_flow_for($viewer, (int) ($draft['base']['flow_id'] ?? 0), 'edit');

        if (!$flow || ($flow['status'] === 'binned')) {
            return $fail(lang('The flow this draft changes is gone, or you may no longer change it.'));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

        $made = ws_flow_patch_apply(ws_flow_graph_of($flow), $patch, ws_flow_ai_setting_keys(ws_flow_kind_catalogue()));

        if (!$made['ok']) {
            return $fail(lang('The flow was changed after this draft was made, and the draft no longer fits it.'));
        }

        $graph = $made['graph'];
    }

    // Not a flow of the person yet: no canvas to link to and no try button;
    // a new flow's boxes are tried in memory for their third line.
    return array('ok' => true, 'error' => '', 'graph' => $graph, 'patch' => $patch,
        'tries' => ws_flow_card_try_flow($viewer, ($patch === null) ? 'new' : 'patch', $graph, null, false, $name), 'flow_id' => 0, 'can_try' => false);
}

/**
 * The graph the card of a draft opened as a flow draws, as the Flows screen
 * gives it to the person now (ws_flow_detail()): the draft to whoever may
 * change the flow (and of a flow never published), else its live version,
 * with the box settings whoever may not change it does not read masked
 * (ws_flow_graph_present()). The settings stay arrays, as the card reads
 * them. Pure.
 *
 * @param array      $flow ws_flow_for()
 * @param array|null $version ws_flow_version() of its version_id
 * @return array|null the graph, none when the live version cannot be read
 */
function ws_flow_card_opened_graph($flow, $version)
{
    $access = (string) ($flow['access'] ?? '');
    $graph = ws_flow_draft_readable($access, (int) ($flow['version_id'] ?? 0))
        ? ws_flow_graph_of($flow)
        : (is_array($version) ? ws_flow_graph_of($version) : null);

    if ($graph === null) {
        return null;
    }

    $shown = ws_flow_graph_present($graph, $access === 'edit');
    $shown['nodes'] = array_map(function ($node) {
        $node['config'] = (array) $node['config'];

        return $node;
    }, $shown['nodes']);

    return $shown;
}

/**
 * The graph a flow draft's card draws small (its thumbnail), with the
 * rights of ws_flow_draft_card_source().
 *
 * @param array $viewer
 * @param int   $change_id the ws_ai_changes row of the draft
 * @return array ok, error, graph (ws_flow_card_graph() plus flow_id, can_try)
 */
function ws_flow_draft_card_graph_read($viewer, $change_id)
{
    $source = ws_flow_draft_card_source($viewer, $change_id);

    if (!$source['ok']) {
        return array('ok' => false, 'error' => $source['error'], 'graph' => null);
    }

    return array('ok' => true, 'error' => '', 'graph' => ws_flow_card_tries($viewer, $source['tries'], ws_flow_card_graph($source['graph'], $source['patch'])) + array(
        'flow_id' => $source['flow_id'],
        'can_try' => $source['can_try'],
    ));
}

/**
 * What the read-only Flows canvas of a flow draft's card draws
 * (PGWsFlow.embed()), with the rights of ws_flow_draft_card_source(): the
 * graph at its real places, the boxes' names, the boxes a patch marks and
 * removed, each box's dry run (tries: box id => said, failed), the flow it
 * opens as (0 while it waits) and whether its boxes may be tried. Nothing
 * is written.
 *
 * @param array $viewer
 * @param int   $change_id the ws_ai_changes row of the draft
 * @return array ok, error, view (graph, names, mark, removed, tries, flow_id, can_try)
 */
function ws_flow_draft_card_view_read($viewer, $change_id)
{
    $source = ws_flow_draft_card_source($viewer, $change_id);

    if (!$source['ok']) {
        return array('ok' => false, 'error' => $source['error'], 'view' => null);
    }

    $view = ws_flow_card_tries($viewer, $source['tries'], ws_flow_card_view($source['graph'], $source['patch']));
    $view['tries'] = ws_flow_card_view_tries($view['nodes']);
    unset($view['nodes']);

    return array('ok' => true, 'error' => '', 'view' => $view + array(
        'flow_id' => $source['flow_id'],
        'can_try' => $source['can_try'],
    ));
}

/**
 * The texts of a flow draft card's window.
 *
 * @return array key => text
 */
function ws_flow_draft_js_strings()
{
    return array(
        'fd_window'        => lang('The flow, drawn small'),
        'fd_outbound'      => lang('Sends or writes outside the flow'),
        'fd_added'         => lang('New'),
        'fd_changed'       => lang('Changed'),
        'fd_removed'       => ws_js_template('Removed: {var:1}', 1),
        'fd_box_open'      => lang('Open on the canvas'),
        'fd_box_try'       => lang('Try this box'),
        'fd_box_pick'      => lang('Pick a box to see it here.'),
        'fd_try_refusal'   => ws_js_template('It would not run: {var:1}', 1),
        'fd_open'          => lang('Open the flow'),
        'fd_larger'        => lang('Larger'),
        'fd_smaller'       => lang('Smaller'),
        // The heading of flow draft cards and what others see under one.
        'fd_drafts_ai'     => lang('Flows Pinegrap AI drafts'),
        'fd_drafts_claude' => lang('Flows Claude drafts'),
        'fd_drafts_named'  => ws_js_template('Flows {var:1} drafts', 1),
        'fd_waiting'       => ws_js_template('Waiting for {var:1}, who asked for it, to open it as a flow and publish it', 1),
    );
}

// ─── Drafted by Pinegrap AI ─────────────────────────────────────────────

/** The most flows Pinegrap AI drafts for one request. */
define('WS_FLOW_AI_PER_ANSWER', 2);

/** The most changes one patch to a flow makes. */
define('WS_FLOW_PATCH_MAX', 40);

/** Canvas units between two columns and two rows of an automatic layout (the grid is 16). */
define('WS_FLOW_LAYOUT_STEP_X', 288);
define('WS_FLOW_LAYOUT_STEP_Y', 128);
define('WS_FLOW_LAYOUT_ORIGIN', 96);
/** Canvas units between two rows of a top to bottom layout: a box, its data row and an arrow's pill. */
define('WS_FLOW_LAYOUT_DOWN_STEP', 176);

/**
 * May Pinegrap AI draft a flow for this request? Only for a request in a
 * channel, on a task or in a note (not to an MCP server's alias), from a
 * person who builds flows.
 *
 * @param array      $row   the request
 * @param array|null $asker ws_ai_viewer()
 * @return bool
 */
function ws_flow_ai_offered($row, $asker)
{
    return is_array($asker)
        && (((int) ($row['channel_id'] ?? 0) > 0) || ((int) ($row['task_id'] ?? 0) > 0) || ((int) ($row['note_id'] ?? 0) > 0))
        && ((int) ($row['mcp_server_id'] ?? 0) === 0)
        && function_exists('ws_changes_ready') && ws_changes_ready()
        && ws_flows_ready() && ws_can_schedule($asker);
}

/**
 * The settings each kind of box takes, read from the catalogue (pure).
 *
 * @param array[] $catalogue ws_flow_kind_catalogue()
 * @return array kind => setting keys
 */
function ws_flow_ai_setting_keys($catalogue)
{
    $out = array();

    foreach ($catalogue as $kind) {
        $out[(string) $kind['kind']] = array_map(function ($setting) {
            return (string) $setting['key'];
        }, (array) $kind['settings']);
    }

    return $out;
}

/**
 * The shape of a condition box's rule, as the model may write it: a value
 * of an earlier box compared, a task's label, the days of the week, the
 * hours or a working day (ws_flow_condition_normalize()). A count or a
 * record rule needs what only the canvas offers (the counts the person may
 * read, a record's id), so neither is described. Pure.
 *
 * @return string
 */
function ws_flow_ai_rule_shape()
{
    $operators = function_exists('ws_flow_condition_value_operators') ? ws_flow_condition_value_operators() : array('eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'contains', 'empty', 'not_empty');

    return '{"type":"value","ref":"{{node.ID.VALUE}} or {{trigger.FIELD}}","op":"' . implode('|', $operators) . '","value":"..."}, '
        . '{"type":"task_label","task":"{{node.ID.task_id}} or {{trigger.task_id}}","label":LABEL_ID} (a label is chosen on the canvas when its id is not known), '
        . '{"type":"weekdays","days":[1-7]}, {"type":"hours","from":"HH:MM","to":"HH:MM"} or {"type":"workday"}; a count or a record is chosen on the canvas';
}

/**
 * The catalogue with the hints the model needs where a kind's name or a
 * setting's type says too little (pure): a Started by hand box's subject is
 * one of the kinds of record the Workspace knows, or left out; a condition's
 * rule has the shape of ws_flow_ai_rule_shape(); a step's retry and
 * retry_after go together; an approval box is also the box that puts a
 * yes-or-no question, and a post box asks nothing. A hinted setting carries
 * 'hint' (the words after its type) and the subject setting 'subjects' (the
 * kinds), read by ws_flow_ai_problem_hints(); a hinted kind carries 'hint'
 * (the words after its label). The catalogue is otherwise as it was.
 *
 * @param array[]  $catalogue ws_flow_kind_catalogue()
 * @param string[] $subjects  the kinds of record a run may be about (ws_scheduled_record_types() keys)
 * @return array[]
 */
function ws_flow_ai_catalogue_hints($catalogue, $subjects)
{
    $subjects = array_values(array_map('strval', (array) $subjects));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    $hints = array(
        'manual.subject' => array(
            'hint'     => (empty($subjects) ? 'left out' : 'one of ' . implode(', ', $subjects) . '; the kind of record a run is about, left out') . ' when the flow is about no record in particular',
            'subjects' => $subjects,
        ),
        'condition.rule' => array('hint' => ws_flow_ai_rule_shape()),
        'approval.approvers' => array('hint' => 'user ids from the list of people, the ones who answer; the person who asked when the request says I or me'),
        'approval.answer' => array('hint' => 'none, text or number: what the people asked type when they approve (required then); the box then gives answer, answer_number (empty when unreadable) and decided_by; answer_label is the question they see, as in "How many kg arrived?"'),
        'value.a' => array('hint' => 'the value it works from; {{date}} (Y-m-d), {{time}} (H:i) and {{weekday}} are the moment the box is worked out, as in "{{date}} {{time}}" for date_format or add_days; with rule calculate one formula of numbers, values, + - * / ^, a percent (18%) and functions such as ROUND, MIN, MAX, IF (arguments split by ;), as in "{{node.ID.qty}} * {{node.ID.price}} * (1 + 18%)", rounded to places'),
        'row_set.cells' => array('hint' => 'a JSON object of column ids and values, as row_add\'s; a number or money cell written as "+3" or "+{{node.ID.answer_number}}" adds that amount (below zero takes away) to what the row holds when the box writes it, so runs at the same time never lose an addition'),
        'email.recipient' => array('hint' => 'typed writes to the addresses in to; record_person to the person of the record the run is about (the order\'s customer, the form\'s sender, the booking\'s guest, the e-mail\'s sender, the contact, the sales quote\'s customer), read when the box runs: never write that address in to'),
        'sms.recipient' => array('hint' => 'typed writes to the mobile number typed in to (never a value); record_person to the mobile number of the person of the record the run is about (the order\'s customer, the booking\'s guest, the contact, the sales quote\'s customer, the contact of the form or of the e-mail), read when the box runs'),
        'whatsapp.recipient' => array('hint' => 'typed writes to the mobile number typed in to (never a value); record_person to the mobile number of the person of the record the run is about, as an SMS box reads it, when the box runs'),
        'whatsapp.template' => array('hint' => 'an approved template of the site\'s WhatsApp account as name|language, such as order_ready|tr; WhatsApp takes no free text, and a marketing template goes only to a number whose person agreed to marketing messages'),
        'whatsapp.v1' => array('hint' => 'v1 to v' . WS_STEP_WHATSAPP_VARS . ' fill the template\'s variables in its order (header, message, then a button\'s link), each one line with values allowed; every variable needs one'),
        'whatsapp.fallback' => array('hint' => '1 sends an e-mail of fallback_subject and fallback_body when there is no number or the message cannot be queued: to the record\'s person\'s address, or to fallback_to for a typed number'),
        'sms.purpose' => array('hint' => 'info for an answer or a reminder; marketing only goes to a number whose person agreed to marketing SMS, with the sender identity added'),
        'email.purpose' => array('hint' => 'with recipient record_person: info for an answer or a reminder; marketing only goes to a person who agreed to marketing e-mail, with an unsubscribe link'),
        'change.id' => array('hint' => 'the record\'s number, or one value alone such as {{trigger.record_id}} (the record the run is about) or {{node.ID.record_id}} of a Read a record box, read as the box runs'),
        'delay.mode' => array('hint' => 'for waits amount unit; until waits until the date in at, moved by amount unit when set (side); at most 90 days'),
        'delay.side' => array('hint' => 'with mode until, before (the default) waits until amount unit before the date in at, after until amount unit after it, such as 1 days after {{trigger.end_at}}'),
        'delay.at' => array('hint' => 'with mode until, the date and time it waits until: one value such as {{trigger.FIELD}} or a date written as YYYY-MM-DD HH:MM; a date that has passed goes on at once, or ends the run with passed end'),
        'delay.time' => array('hint' => 'optional time of day HH:MM in the site\'s zone: the wait ends at the first such time at or after its end (mode for with amount 0 waits until that time comes next)'),
        'delay.passed' => array('hint' => 'with mode until, go (the default) lets the boxes after it start at once when the moment has passed; end ends the run there'),
        'for_each.count' => array('hint' => 'with mode count, how many times the body repeats: a whole number from 1 to ' . WS_FLOW_LOOP_ITEMS_MAX . ' or one value; index and item are then 1 to the count, and list, path and fields are not read'),
        'value.b' => array('hint' => 'the second value; ' . implode(', ', ws_flow_derived_two_inputs()) . ' need it (join writes a, a space, then b), so a text with values in it is split between a and b; replace finds b as written, cut keeps the first b characters, split splits at b (spaces when empty)'),
        'ai.mode' => array('hint' => 'write writes what prompt asks for; summarize sums up text; extract finds in text the value prompt names and gives answer, number and found (1 or 0); classify leaves on the outcome of classes text belongs to, else on other'),
        'split.arms' => array('hint' => '2 to ' . WS_FLOW_SPLIT_ARMS_MAX . ' arms, each {"name":"A","share":50} with a whole share in percent; the shares add up to 100; an arrow leaves on arm_1 for the first arm, arm_2 for the second, and so on'),
        'assist.assistant' => array('hint' => 'who does the job: ai for Pinegrap AI, or model:ID for a model assistant the flow\'s owner may use'),
        'assist.mode' => array('hint' => 'single hands the assistant one job; list goes through the records of source one at a time, a request each, and proposes changes for each'),
        'assist.source' => array('hint' => 'with mode list, the records it goes through: page for the pages, form:PAGE_ID for the submitted records of the custom form on that page (a blog is one)'),
        'assist.filters' => array('hint' => 'with mode list, up to three filters, each once: {"kind":"review_due"} the review date has come, {"kind":"not_looked","days":30} not looked at by this box for that many days, {"kind":"changed"} written since the box last looked, {"kind":"new"} a record of a form that came on the site after the flow was published and was never looked at'),
        'assist.per_run' => array('hint' => 'with mode list, at most this many records a run (1 to ' . WS_ASSIST_RECORDS_MAX . ', 20 by default); the others wait for the next run'),
        'assist.resume' => array('hint' => 'with mode list, true starts after the last record the run before reached and begins again at the start after the end; false always starts at the start'),
        'assist.skip_same' => array('hint' => 'with mode list, true skips a record whose fields have not changed since the box last looked and found nothing to do, or had its proposals decided'),
        'assist.memory' => array('hint' => 'what of the memory goes to the assistant whole: {"kind":"none"}, {"kind":"general"} for the general memory and the memory of the channel it reports to, {"kind":"selected","ids":[4,7]} or {"kind":"one","ids":[4]} for entries by id, {"kind":"tag","tag":"blog"} for the entries of a tag; at most ' . WS_ASSIST_MEMORY_MAX . ' characters in all'),
        'write_post.home' => array('hint' => 'the place the post is kept in, the id find_post_homes gives: the page id of the form that holds the posts, or the id of a folder of article pages with a minus; left out when the site has one place'),
        'write_post.prompt' => array('hint' => 'what the post is about, values allowed; its shape is read from the newest posts of the place'),
        'write_post.publish' => array('hint' => 'left out: only a person turns it on, in the box\'s settings, and what is sent here is not kept; without it the post is saved as a draft'),
        'ai.classes' => array('hint' => 'with mode classify, up to ' . WS_STEP_AI_CLASSES_MAX . ' outcome names; an arrow leaves on class_1 for the first, class_2 for the second, and on other when none fits'),
        // Not the sending hours of $any below: the hours its changes may be applied.
        'assist.hours' => array('hint' => ws_flow_setting_shapes()['assist.hours']),
        'value.c' => array('hint' => 'the third value; with rule replace what goes in place of b (empty takes it out), with rule split the part to take: 1 the first (when empty), -1 the last'),
    );
    // The same two settings on every step box; sending hours on the boxes
    // that send (flow_send_hours.php).
    $any = array(
        'retry'       => array('hint' => 'how many times a failed box tries again; left out for none'),
        'retry_after' => array('hint' => 'the minutes it waits before it tries again; needed with retry'),
        'hours'       => array('hint' => 'sending hours in the site\'s time zone, left out (off) unless asked: {"on":true,"days":[1,2,3,4,5],"from":"09:00","to":"20:00","outside":"wait"}; days 1 Monday to 7 Sunday; from before to on the same day; outside wait sends at the next hour that fits (the box waits), skip sends nothing then (sent 0)'),
    );
    $kinds = array(
        'approval' => 'also any yes-or-no question put to people in a channel: title is the question, approved is yes and rejected is no',
        'post'     => 'only says something in a channel; it never waits for an answer',
        'mention'  => 'starts the flow when a person writes @ and the flow\'s name in the channel channel_id (never a flow\'s, an application\'s or an assistant\'s message; one start per person a minute); it gives message_id, text, author_id, author_name, channel_id and channel_name',
        'row_get'  => 'reads one row of a workflow table, found by by: position (row is its place in the table\'s order, 1 the first row; a delete moves the rows after it up), number (row is the stable # number the table shows, never shifted or given again), key (row is the value of the table\'s key column, a text or number no two rows share, such as an order number), id (row is the row\'s id, such as {{trigger.row_id}} or a row_id an earlier box gave), last (the last row, no row) or match (the first row that meets the conditions in where), the conditions and match written as rows_get\'s, as a lookup such as the customer whose e-mail a form gave; row may be one value alone; it gives row_id, found (1, or 0 when the row is not there) and cell_COLUMN_ID for each column, and cell_COLUMN_ID_text as the table writes it (a choice\'s name, money with its currency, a date in the site\'s format) for a choice, money or date column: a text for people reads that one, a condition or another row\'s cell the plain one, a list column\'s a JSON list a For each box goes through, a row link column\'s the linked row\'s id, which a next row_get with by: id and that table reads, a lookup column\'s the value of the linked row\'s column, read with the flow owner\'s rights (empty when the owner does not read that table) and never written by row_add or row_set, a rollup column\'s the count, sum, average, smallest or largest value over the rows of another table that link to this row, read the same way and never written',
        'rows_get' => 'reads the rows of a workflow table that meet its conditions: where is a JSON list of up to 10 conditions, each {"column":COLUMN_ID,"op":"lt","value":"5"} with op eq, neq, lt, gt, lte, gte, contains, not_contains (an item of a list column), starts, empty or not_empty and value typed (money in minor units, a date as YYYY-MM-DD, a status by its key, a checkbox 1 or 0) or one value alone such as {{trigger.cell_3}}, joined by match all or any; none reads every row; sort is a column id (0 the table\'s order) and dir asc or desc; it gives count (every row that met them), sum_COLUMN_ID, avg_COLUMN_ID, min_COLUMN_ID and max_COLUMN_ID for each number, money and formula column, for a money column in minor units and each a second time with _text after it (sum_COLUMN_ID_text) as the table writes the amount: a text for people reads that one, a condition the plain one, and rows, a list of at most limit (1-50) rows that a For each box goes through (list {{node.ID.rows}}, fields such as row_id, cell_COLUMN_ID and, as in row_get, cell_COLUMN_ID_text, a lookup column\'s the linked row\'s value and a rollup column\'s its total over the rows that link to the row, read and never written); a lookup or rollup column takes no condition and no sort',
        'row_set'  => 'changes cells of one row of a workflow table, found by by and row as row_get finds it; a row that is not there fails the box; a row link cell takes the id of a row of its linked table',
        'whatsapp' => 'queues an approved WhatsApp template (template) with its variables filled through the site\'s WhatsApp account; offered only where WhatsApp is set up; it gives sent (1, or 0) and emailed (the e-mails sent in its place)',
        'sms'      => 'queues a text message of text (up to ' . WS_STEP_SMS_TEXT_MAX . ' characters, values allowed) through the site\'s SMS settings; offered only where the site can send SMS; it gives sent (1, or 0 when the person has no mobile number or did not agree to marketing)',
        'ai'       => 'asks Pinegrap AI on the site\'s quota and waits for its answer (answer); only prompt and text, with their values, are sent; closes_in is the hours it waits before leaving on failed',
        'write_post' => 'a post on the site: this box, then Post a message (post) with its link, {{node.ID.link}}, never the article itself; Pinegrap AI writes the post where the site keeps its posts and saves it as a draft a person publishes; it gives title, link (the post in the panel), address (its public address, empty while it is not live), live (1 or 0) and post_id; closes_in is the hours it waits before leaving on failed',
        'set_variable' => 'changes a variable the flow declares (name): op set writes value, op add or subtract adds or takes value from a number variable in one step, so two runs at once both count; value may read the run\'s values and {{var.NAME}}; it gives value, the variable\'s value after it',
        'split'    => 'sends each run down one of its arms, taken at random by the arms\' shares (an A/B test, a share of runs held back); the arm taken is kept for the run and given as arm, its name',
        'agent'    => 'asks an agent of the registry (agent_id) in the channel channel_id where it is allowed, writing @handle and the prompt there, and waits for its answer (answer, message_id); the agent acts within its own tier there; closes_in is the hours it waits before leaving on failed',
        'assist'   => 'hands an assistant a job over the site\'s records: it reads them and proposes changes that a person decides on a work card in the channel channel_id; instruction (values allowed) says what to do; by its areas it can also find a free photo or draw a picture or a design and put it on a post, a product or a page, write a document, propose a page\'s design, a live page, a task, a scheduled action or one change for many records; it makes no video; it leaves on changed, nothing, question, partial, rejected or failed and gives summary, report, items (a list a For each box goes through), titles and counts',
        'web'      => 'starts the flow when another system (a form service, a shop, an automation tool) posts to the flow\'s own web address; fields lists the body fields it reads, each {"key":"order_no","type":"text"} or type number, then read as {{trigger.KEY}}',
        'record_get' => 'reads one record (record: order, product, contact, booking, task, form, a submitted form, cart_quote or erp_invoice) named by its id or one value such as {{trigger.record_id}}, with the owner\'s rights; it gives found (1, or 0 when the record is not there or out of reach) and the record\'s fields, such as email, status or total, and an order\'s amount_due, what its buyer still has to pay (0 once paid): ask for a payment by it, never by total; {{amount_due}} in a text writes it with its currency for the order that started the flow; with record form, page_id is the page of the form and each answer is then a value form_answer_FIELD_ID (for one that points at a record, a product or a page its code or id, with the title in form_answer_FIELD_ID_title), which a row_add writes into a column of its type; that row keeps the link to the submission, so its table needs a record link column',
        'records_find' => 'finds the records of one kind (record, as record_get\'s) that meet its conditions, of those the owner may read, for a daily or weekly round over the site: where is a JSON list of up to 10 conditions, each {"column":"FIELD","op":"eq","value":"1"} with the ops of rows_get, joined by match all or any, none for every record; its fields are those record_get gives (money in units such as 12.5), each date field also as FIELD_age, whole days since it in the site\'s time zone (0 today, below 0 ahead; more than two days old is gt 2), low_stock (1 running low) on a product and overdue (1) on an erp_invoice; page_id, with record form, is the page of the one form; dir desc puts the newest first, asc the oldest; limit (1-50) is how many the list holds; sum is a money field to sum; it gives count (every record that met them), more (1 when there are more than count says), list, which a For each box goes through (list {{node.ID.list}}, fields such as record_id, email or total), sum, a text with one sum per currency, and sums, a list of currency and amount',
        'contact_group' => 'adds a contact to the contact group group_id (way add) or takes it out (way remove); only a group filled by hand; contact is the contact\'s id or one value such as {{trigger.contact_id}}, empty for the contact of the run\'s record; adding never changes the contact\'s marketing consent; it gives contact_id and changed (1, or 0 when the contact was already as asked)',
    );

    foreach ($catalogue as $at => $kind) {
        if (isset($kinds[$kind['kind']])) {
            $catalogue[$at]['hint'] = $kinds[$kind['kind']];
        }

        foreach ((array) $kind['settings'] as $index => $setting) {
            $key = $kind['kind'] . '.' . $setting['key'];
            $hint = $hints[$key] ?? $any[$setting['key']] ?? null;

            if ($hint !== null) {
                $catalogue[$at]['settings'][$index] = $hint + $setting;
            }
        }
    }

    return $catalogue;
}

/**
 * The catalogue Pinegrap AI drafts from: ws_flow_kind_catalogue() without
 * the kinds no new box is made of (ws_flow_kinds_not_offered()), nor, with
 * the Workspace off, the kinds that need it (ws_flow_kinds_workspace()),
 * with the hints of ws_flow_ai_catalogue_hints(), the kinds of record read
 * from the site.
 *
 * @return array[]
 */
function ws_flow_ai_catalogue()
{
    $subjects = function_exists('ws_scheduled_record_types') ? array_keys(ws_scheduled_record_types()) : array();
    $workspace = ws_enabled();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    $offered = array_values(array_filter(ws_flow_kind_catalogue(), function ($kind) use ($workspace) {
        return !in_array($kind['kind'], ws_flow_kinds_not_offered(), true)
            && ($workspace || !in_array($kind['kind'], ws_flow_kinds_workspace(), true));
    }));

    return ws_flow_ai_catalogue_hints($offered, $subjects);
}

/**
 * The kinds of box that start a flow, from the catalogue (pure).
 *
 * @param array[] $catalogue
 * @return string[]
 */
function ws_flow_ai_start_kinds($catalogue)
{
    $kinds = array();

    foreach ($catalogue as $kind) {
        if (!empty($kind['starts'])) {
            $kinds[] = (string) $kind['kind'];
        }
    }

    return $kinds;
}

/**
 * The catalogue as the model reads it, one line per kind of box: its hint
 * after its label when it has one, whether it starts the flow, the outcomes
 * an arrow leaves it on, the values later boxes read, the settings filled
 * with values and every setting with its type or its words, and its hint
 * after the type when it has one (pure).
 *
 * @param array[] $catalogue ws_flow_kind_catalogue(), or with its hints
 * @return string
 */
function ws_flow_ai_catalogue_text($catalogue)
{
    $lines = array();

    foreach ($catalogue as $kind) {
        $settings = array();

        foreach ((array) $kind['settings'] as $setting) {
            $type = ($setting['type'] === 'list') ? 'list of ' . $setting['of'] : (string) $setting['type'];
            $hint = isset($setting['hint']) ? ': ' . $setting['hint'] : '';
            $settings[] = $setting['key'] . ' (' . (($setting['values'] !== null) ? implode('|', $setting['values']) : $type) . $hint . ')';
        }

        $outputs = array_map(function ($output) {
            return (string) $output['key'];
        }, (array) $kind['outputs']);
        $outcomes = (array) $kind['outcomes'];

        // An arrow on always is taken however the box ended (ws_flow_outcomes()).
        if (empty($kind['starts']) && !empty($outcomes)) {
            $outcomes[] = 'always';
        }

        $lines[] = '- ' . $kind['kind'] . ' "' . $kind['label'] . '"' . (isset($kind['hint']) ? ' (' . $kind['hint'] . ')' : '') . (!empty($kind['starts']) ? ', starts the flow' : '')
            . '; arrows leave on: ' . (empty($outcomes) ? 'none' : implode(', ', $outcomes))
            . (empty($outputs) ? '' : '; values: ' . implode(', ', $outputs))
            . (empty($kind['texts']) ? '' : '; {{...}} filled in: ' . implode(', ', (array) $kind['texts']))
            . '; settings: ' . (empty($settings) ? 'none' : implode(', ', $settings));
    }

    return implode("\n", $lines);
}

/**
 * Which box asks and which only checks, for the model (pure): a box that
 * starts the flow is never a step, a yes-or-no question put to people is an
 * approval box, a post box only says something, a condition box compares a
 * value without asking anyone.
 *
 * @param array[] $catalogue ws_flow_kind_catalogue()
 * @return string
 */
function ws_flow_ai_box_choice_text($catalogue)
{
    return 'A box that starts the flow (' . implode(', ', ws_flow_ai_start_kinds($catalogue)) . ') asks nothing and no arrow leads into it. '
        . 'A question people answer with yes or no in a channel is an approval box, whose arrows leave on approved and rejected; '
        . 'a post box only says something and waits for no answer; '
        . 'a condition box only compares a value an earlier box gives, and asks nobody.';
}

/**
 * What fixes the problems a drafted graph has, as far as they come from
 * what the catalogue says too little about (pure): the kinds of record a
 * Started by hand box may be about when its subject is none of them, the
 * rule's shape when a condition box has none, the approval box when a box
 * that starts the flow was put in as a step (a second start box, or an
 * arrow into one), a box's own outcomes when an arrow leaves it on another,
 * and retry_after when a box tries again with no minutes to wait. Sent back
 * to the model with ws_flow_ai_problem_texts().
 *
 * @param array   $graph     ws_flow_graph_normalize()
 * @param array[] $catalogue ws_flow_ai_catalogue_hints()
 * @return string[]
 */
function ws_flow_ai_problem_hints($graph, $catalogue)
{
    $graph = ws_flow_graph_normalize($graph);
    $starts = ws_flow_ai_start_kinds($catalogue);
    $subjects = array();

    foreach ($catalogue as $kind) {
        if ($kind['kind'] !== 'manual') {
            continue;
        }

        foreach ((array) $kind['settings'] as $setting) {
            if (($setting['key'] === 'subject') && isset($setting['subjects'])) {
                $subjects = (array) $setting['subjects'];
            }
        }
    }

    $invented = false;
    $no_rule = false;
    $starting = 0;
    $by_id = array();

    foreach ($graph['nodes'] as $node) {
        $by_id[(string) $node['id']] = $node;

        if (in_array($node['kind'], $starts, true)) {
            $starting++;
        }

        if (($node['kind'] === 'manual') && ($node['config']['subject'] !== '') && !in_array($node['config']['subject'], $subjects, true)) {
            $invented = true;
        }

        if (($node['kind'] === 'condition') && ((string) ($node['config']['rule']['type'] ?? '') === '')) {
            $no_rule = true;
        }
    }

    $into_start = false;
    $kinds = ws_flow_kinds();
    $names = ws_flow_box_names($graph['nodes']);
    $outcomes = array();

    foreach ($graph['edges'] as $edge) {
        if (isset($by_id[(string) $edge['to']]) && in_array($by_id[(string) $edge['to']]['kind'], $starts, true)) {
            $into_start = true;
        }

        $from = $by_id[(string) $edge['from']] ?? null;

        // An arrow on an outcome its box does not have: the box's own ones.
        if (($from !== null) && isset($kinds[$from['kind']]) && !in_array($edge['on'], ws_flow_arrow_outcomes($kinds[$from['kind']]), true)) {
            $own = ws_flow_arrow_outcomes($kinds[$from['kind']]);
            $outcomes[(string) $from['id']] = ($names[(string) $from['id']] ?? $from['id']) . ' (' . $from['kind'] . ') on ' . (empty($own) ? 'none' : implode(', ', $own));
        }
    }

    $lone_retry = false;

    foreach ($graph['nodes'] as $node) {
        if (((int) ($node['config']['retry'] ?? 0) > 0) && (($node['config']['retry_after'] ?? '') === '')) {
            $lone_retry = true;
        }
    }

    $hints = array();

    if ($invented) {
        $hints[] = 'The subject of a Started by hand box is one of: ' . implode(', ', $subjects) . '; it is left out when the flow is about no record in particular.';
    }

    if ($no_rule) {
        $hints[] = 'A condition box\'s rule is an object: ' . ws_flow_ai_rule_shape() . '.';
    }

    if (($starting > 1) || $into_start) {
        $hints[] = ws_flow_ai_box_choice_text($catalogue);
    }

    if (!empty($outcomes)) {
        $hints[] = 'An arrow leaves a box only on its own outcomes: ' . implode('; ', $outcomes) . '.';
    }

    if ($lone_retry) {
        $hints[] = 'A box that tries again after a failure needs retry_after, the minutes it waits first; leave retry and retry_after out when the request does not ask for it.';
    }

    return $hints;
}

/**
 * The propose_flow tool, its schema built from the catalogue: the kinds of
 * box and the outcomes an arrow leaves on are the only words taken, and the
 * description lists what each kind takes (pure).
 *
 * @param array[] $catalogue ws_flow_kind_catalogue()
 * @return array a chat-completions tool
 */
function ws_flow_ai_tool($catalogue)
{
    $kinds = array();
    $outcomes = array();

    foreach ($catalogue as $kind) {
        $kinds[] = (string) $kind['kind'];

        foreach ((array) $kind['outcomes'] as $outcome) {
            $outcomes[(string) $outcome] = true;
        }
    }

    $outcomes['always'] = true;

    $box = array(
        'id'       => array('type' => 'string', 'description' => 'Small letters, digits and _, starting with a letter, such as task_1.'),
        'kind'     => array('type' => 'string', 'enum' => $kinds),
        'label'    => array('type' => 'string', 'description' => 'A short name shown on the box.'),
        'settings' => array('type' => 'object', 'description' => 'Only the settings its kind lists; leave the others out.'),
    );
    $arrow = array(
        'from' => array('type' => 'string', 'description' => 'The id of the box the arrow leaves.'),
        'to'   => array('type' => 'string', 'description' => 'The id of the box it leads to.'),
        'on'   => array('type' => 'string', 'enum' => array_keys($outcomes), 'description' => 'The outcome of the from box the arrow is taken on.'),
        'back' => array('type' => 'integer', 'description' => 'Only on an arrow to an earlier box: the boxes between run again, at most this many times (1-50); beside it the box needs an arrow on another outcome that goes on.'),
    );
    $variable = array('type' => 'object', 'properties' => (object) array(
        'name'  => array('type' => 'string', 'description' => 'Small letters, digits and _, starting with a letter.'),
        'kind'  => array('type' => 'string', 'enum' => ws_flow_variable_kinds()),
        'start' => array('type' => 'string', 'description' => 'Its value when the flow is first published.'),
    ), 'required' => array('name', 'kind'));

    $description = 'Draft a flow: boxes joined by arrows, run one after another. Only when the request asks to build or change a flow, a process of several steps, or an automation with conditions or approvals. '
        . 'Nothing runs and nothing is saved: it waits under your answer as a draft, and the person who asked opens it on the Flows canvas and publishes it. '
        . 'Look first at what is ready (read_flow with ready): a ready setup that does the job is named with its address and not drafted; a template that does it is sent as template. '
        . 'A new flow: name, boxes and arrows, exactly one box that starts it. A flow that exists: flow_id (find it with read_flow) and changes, never the whole flow. '
        . 'A text setting may take {{node.ID.VALUE}} (a value of an earlier box), {{trigger.FIELD}} (what started the run) or {{var.NAME}} (a variable the flow declares, kept between runs). Places on the canvas are set for you. '
        . ws_flow_ai_box_choice_text($catalogue) . ' '
        . "Kinds of box:\n" . ws_flow_ai_catalogue_text($catalogue);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');

    return array('type' => 'function', 'function' => array(
        'name'        => 'propose_flow',
        'description' => $description,
        'parameters'  => array('type' => 'object', 'properties' => (object) (array(
            'name'    => array('type' => 'string', 'description' => 'The name of a new flow.'),
            'template' => array('type' => 'string', 'description' => 'The key of a template read_flow gave with ready, in place of boxes and arrows: the draft is that template.'),
            'flow_id' => array('type' => 'integer', 'description' => 'A flow that exists, to change with changes.'),
            'boxes'   => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => (object) $box, 'required' => array('id', 'kind'))),
            'arrows'  => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => (object) $arrow, 'required' => array('from', 'to'))),
            'variables' => array('type' => 'array', 'description' => 'The values a new flow keeps between runs, at most ' . WS_FLOW_MAX_VARIABLES . '; a set_variable box changes one.', 'items' => $variable),
            'changes' => array('type' => 'array', 'description' => 'For flow_id, in order: add (id, kind, label, settings), connect (from, to, on, back), remove (id for a box with its arrows; from and to for an arrow), set (id, and label or settings to change), declare (variable, added or replacing the one of its name).', 'items' => array('type' => 'object', 'properties' => (object) (array(
                'op' => array('type' => 'string', 'enum' => array('add', 'connect', 'remove', 'set', 'declare')),
            ) + $box + $arrow + array('variable' => $variable)), 'required' => array('op'))),
            'reason'  => array('type' => 'string', 'description' => 'One line on what the flow does, in the language of the request.'),
        ) + ws_change_currency_flow_params()), 'required' => array()),
    ));
}

/**
 * A box the model sent, as a box of the graph (pure): a kind of the
 * catalogue and only the settings that kind takes, so nothing is invented.
 *
 * @param mixed  $box
 * @param array  $keys  ws_flow_ai_setting_keys()
 * @param string $where where it was sent, for the error
 * @return array ok, error, node
 */
function ws_flow_ai_node($box, $keys, $where)
{
    $fail = function ($error) use ($where) {
        return array('ok' => false, 'error' => $where . $error, 'node' => null);
    };

    if (!is_array($box)) {
        return $fail('a box is an object of id, kind, label and settings.');
    }

    $kind = is_string($box['kind'] ?? null) ? $box['kind'] : '';

    if (!isset($keys[$kind])) {
        return $fail('"' . $kind . '" is not a kind of box. Use one of: ' . implode(', ', array_keys($keys)) . '.');
    }

    $settings = $box['settings'] ?? array();

    if (!is_array($settings)) {
        return $fail('settings is an object.');
    }

    $unknown = array_diff(array_map('strval', array_keys($settings)), $keys[$kind]);

    if (!empty($unknown)) {
        return $fail(implode(', ', $unknown) . ' is not a setting of a ' . $kind . ' box. Its settings are: ' . (empty($keys[$kind]) ? 'none' : implode(', ', $keys[$kind])) . '.');
    }

    return array('ok' => true, 'error' => '', 'node' => array(
        'id'     => is_scalar($box['id'] ?? null) ? (string) $box['id'] : '',
        'kind'   => $kind,
        'label'  => is_scalar($box['label'] ?? null) ? (string) $box['label'] : '',
        'x'      => 0,
        'y'      => 0,
        'config' => $settings,
    ));
}

/**
 * An arrow the model sent, as an arrow of the graph (pure). A return arrow
 * keeps back, the most times it leads back (flow_returns.php), as the graph
 * keeps it: a count the graph check refuses (0, past WS_FLOW_BACK_MAX) is
 * kept for the check to name.
 *
 * @param mixed $arrow
 * @return array from, to, on; back when sent
 */
function ws_flow_ai_edge($arrow)
{
    $arrow = is_array($arrow) ? $arrow : array();
    $text = function ($value) {
        return is_scalar($value) ? (string) $value : '';
    };
    $edge = array('from' => $text($arrow['from'] ?? ''), 'to' => $text($arrow['to'] ?? ''), 'on' => $text($arrow['on'] ?? ''));
    $back = $arrow['back'] ?? null;

    if (($back !== null) && ($back !== '') && ($back !== false) && ($back !== 0) && ($back !== '0')) {
        $edge['back'] = (is_int($back) || (is_string($back) && ctype_digit($back))) ? (int) $back : 0;
    }

    return $edge;
}

/**
 * A box's settings without a retry the model gave no minutes for (pure):
 * retry and retry_after go together (ws_flow_retry_problems()), and a box
 * added on the canvas tries nothing again, so a retry sent alone is left out
 * rather than kept as a problem to fix.
 *
 * @param array $settings the settings of one box, as ws_flow_ai_node() kept them
 * @return array
 */
function ws_flow_ai_settings_trim($settings)
{
    $after = $settings['retry_after'] ?? '';

    if (array_key_exists('retry', $settings) && (is_bool($after) || !is_numeric($after))) {
        unset($settings['retry'], $settings['retry_after']);
    }

    return $settings;
}

/**
 * An arrow the model sent on next from a box that does not start the flow,
 * as an arrow sent with no outcome (pure): next is the start boxes' only
 * outcome, and the model also writes it for "then" after a step. With none,
 * the graph takes the box's first outcome (ws_flow_graph_normalize()), as
 * the canvas does for a new arrow. Any other outcome is kept as sent.
 *
 * @param array  $edge ws_flow_ai_edge()
 * @param string $kind the kind of the box it leaves ('' when there is none)
 * @return array
 */
function ws_flow_ai_edge_outcome($edge, $kind)
{
    $kinds = ws_flow_kinds();

    if (($edge['on'] === 'next') && isset($kinds[$kind]) && empty($kinds[$kind]['trigger'])) {
        $edge['on'] = '';
    }

    return $edge;
}

/**
 * A box the model meant as a question, made the box that asks it (pure): a
 * post or check-in box with an arrow leaving it on yes, no, approved or
 * rejected says something and waits for no answer, so it has none of those
 * outcomes and nothing would wait for the answer. It becomes an approval box
 * in its own channel (the request's when it had none), its message the
 * question, the person who asked the one who answers; its arrows on yes,
 * done or next leave on approved, on no on rejected. Any other box, and a
 * post with no such arrow, stays as sent.
 *
 * @param array $graph   ws_flow_graph_normalize()
 * @param array $context asker (user id), channel (the request's channel id)
 * @return array the graph
 */
function ws_flow_ai_question_boxes($graph, $context)
{
    $asker = (int) ($context['asker'] ?? 0);
    $channel = (int) ($context['channel'] ?? 0);

    if ($asker <= 0) {
        return $graph;
    }

    $asks = array();

    foreach ($graph['edges'] as $edge) {
        if (in_array($edge['on'], array('yes', 'no', 'approved', 'rejected'), true)) {
            $asks[(string) $edge['from']] = true;
        }
    }

    foreach ($graph['nodes'] as $index => $node) {
        if (!isset($asks[(string) $node['id']]) || !in_array($node['kind'], array('post', 'checkin'), true)) {
            continue;
        }

        $question = ($node['kind'] === 'post') ? (string) $node['config']['body'] : (string) $node['config']['question'];
        $in = (int) $node['config']['channel_id'];

        $graph['nodes'][$index]['kind'] = 'approval';
        $graph['nodes'][$index]['config'] = ws_flow_config_normalize('approval', array(
            'channel_id' => ($in > 0) ? $in : $channel,
            'title'      => ($question !== '') ? $question : (string) $node['label'],
            'approvers'  => array($asker),
        ));

        foreach ($graph['edges'] as $at => $edge) {
            if ((string) $edge['from'] !== (string) $node['id']) {
                continue;
            }

            if (in_array($edge['on'], array('yes', 'done', 'next'), true)) {
                $graph['edges'][$at]['on'] = 'approved';
            } elseif ($edge['on'] === 'no') {
                $graph['edges'][$at]['on'] = 'rejected';
            }
        }
    }

    return $graph;
}

/**
 * A new flow the model sent as boxes and arrows, as a graph laid out on the
 * canvas (pure). The graph's own check is made afterwards.
 *
 * @param array $args    boxes, arrows
 * @param array $keys    ws_flow_ai_setting_keys()
 * @param array $context asker, channel: a post meant as a question is read
 *                       for them (ws_flow_ai_question_boxes()); none, as sent
 * @return array ok, error, graph
 */
function ws_flow_ai_graph($args, $keys, $context = array())
{
    $boxes = $args['boxes'] ?? null;
    $arrows = $args['arrows'] ?? array();

    if (!is_array($boxes) || empty($boxes)) {
        return array('ok' => false, 'error' => 'boxes is the list of the flow\'s boxes, one of them the box that starts it.', 'graph' => null);
    }

    if (count($boxes) > WS_FLOW_MAX_NODES) {
        return array('ok' => false, 'error' => 'A flow holds at most ' . WS_FLOW_MAX_NODES . ' boxes.', 'graph' => null);
    }

    $graph = ws_flow_graph_empty();

    $kind_of = array();

    foreach (array_values($boxes) as $index => $box) {
        $made = ws_flow_ai_node($box, $keys, 'boxes[' . $index . ']: ');

        if (!$made['ok']) {
            return array('ok' => false, 'error' => $made['error'], 'graph' => null);
        }

        $made['node']['config'] = ws_flow_ai_settings_trim($made['node']['config']);
        $graph['nodes'][] = $made['node'];
        $kind_of[$made['node']['id']] = $made['node']['kind'];
    }

    foreach (is_array($arrows) ? array_values($arrows) : array() as $arrow) {
        $edge = ws_flow_ai_edge($arrow);
        $graph['edges'][] = ws_flow_ai_edge_outcome($edge, $kind_of[$edge['from']] ?? '');
    }

    // The variables its boxes read and set; the graph check names a wrong one.
    $graph['variables'] = is_array($args['variables'] ?? null) ? $args['variables'] : array();

    // The switch that puts a post on the site unread is a person's.
    $graph = ws_step_post_box_switch_kept(ws_flow_graph_normalize($graph), null)['graph'];

    return array('ok' => true, 'error' => '', 'graph' => ws_flow_auto_layout(ws_flow_ai_question_boxes($graph, $context), array()));
}

/**
 * Changes to a flow (add, connect, remove, set) made on its graph, in order
 * (pure). Each change is kept as it was read, so the same patch can be made
 * again later on the draft as it is then. The boxes it adds are laid out next
 * to the box they follow; the others keep their places. The switch
 * "Publish without asking" of a "Write a post" box is taken out of the
 * changes unless a person makes them: it stays as it is on the box, and off
 * on a new one.
 *
 * @param array $graph  ws_flow_graph_normalize()
 * @param mixed $ops    the changes, as sent
 * @param array $keys   ws_flow_ai_setting_keys()
 * @param bool  $person a person makes the changes, not an assistant or a connection
 * @return array ok, error, graph, ops (as read), touched (ids of the boxes added or changed), kept (ids of the boxes whose switch was sent otherwise)
 */
function ws_flow_patch_apply($graph, $ops, $keys, $person = false)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'graph' => null, 'ops' => array(), 'touched' => array(), 'kept' => array());
    };

    if (!is_array($ops) || empty($ops)) {
        return $fail('changes is the list of what to change in the flow.');
    }

    if (count($ops) > WS_FLOW_PATCH_MAX) {
        return $fail('At most ' . WS_FLOW_PATCH_MAX . ' changes at once.');
    }

    $graph = ws_flow_graph_normalize($graph);
    $placed = array();
    $index_of = function ($id) use (&$graph) {
        foreach ($graph['nodes'] as $index => $node) {
            if ($node['id'] === $id) {
                return $index;
            }
        }

        return -1;
    };

    foreach ($graph['nodes'] as $node) {
        $placed[$node['id']] = true;
    }

    $kept = array();
    $touched = array();
    $switches = array();
    $text = function ($value) {
        return is_scalar($value) ? (string) $value : '';
    };
    // The settings without the switch; the box noted when it was to change.
    $unswitched = function ($id, $settings, $on, $switch) use ($person, &$switches) {
        if (!$person && array_key_exists($switch, $settings)) {
            if (in_array($settings[$switch], array(true, 1, '1'), true) !== $on) {
                $switches[$id] = true;
            }

            unset($settings[$switch]);
        }

        return $settings;
    };

    foreach (array_values($ops) as $i => $op) {
        $where = 'changes[' . $i . ']: ';
        $op = is_array($op) ? $op : array();
        $what = $text($op['op'] ?? '');

        if ($what === 'add') {
            $made = ws_flow_ai_node($op, $keys, $where);

            if (!$made['ok']) {
                return $fail($made['error']);
            }

            $made['node']['config'] = ws_flow_ai_settings_trim($made['node']['config']);

            $id = $made['node']['id'];

            if (!ws_flow_node_id_valid($id) || ($index_of($id) >= 0)) {
                return $fail($where . 'a new box needs an id of small letters, digits and _ that no box has yet.');
            }

            if (isset(ws_step_person_switches()[$made['node']['kind']])) {
                $made['node']['config'] = $unswitched($id, $made['node']['config'], false, ws_step_person_switches()[$made['node']['kind']]);
            }

            $graph['nodes'][] = $made['node'];
            $kept[] = array('op' => 'add', 'id' => $id, 'kind' => $made['node']['kind'], 'label' => $made['node']['label'], 'settings' => $made['node']['config']);
            $touched[$id] = true;
            continue;
        }

        if ($what === 'connect') {
            $edge = ws_flow_ai_edge($op);

            if (($index_of($edge['from']) < 0) || ($index_of($edge['to']) < 0)) {
                return $fail($where . 'from and to are ids of boxes in the flow.');
            }

            $kind = (string) $graph['nodes'][$index_of($edge['from'])]['kind'];
            $edge = ws_flow_ai_edge_outcome($edge, $kind);

            // No outcome is the box's first, as ws_flow_graph_normalize()
            // reads it: compared as sent, the arrow there already on that
            // outcome was not found and a second one was laid over it.
            $outcomes = (array) (ws_flow_kinds()[$kind]['outcomes'] ?? array());

            if (($edge['on'] === '') && !empty($outcomes)) {
                $edge['on'] = (string) $outcomes[0];
            }

            $same = -1;

            foreach ($graph['edges'] as $at => $line) {
                if (($line['from'] === $edge['from']) && ($line['to'] === $edge['to']) && ($line['on'] === $edge['on'])) {
                    $same = $at;
                }
            }

            // The arrow there already takes the count sent, or loses it.
            if ($same < 0) {
                $graph['edges'][] = $edge;
            } else {
                $graph['edges'][$same] = $edge;
            }

            $kept[] = array('op' => 'connect') + $edge;
            continue;
        }

        if ($what === 'remove') {
            $id = $text($op['id'] ?? '');

            if ($id !== '') {
                $index = $index_of($id);

                if ($index < 0) {
                    return $fail($where . 'there is no box ' . $id . ' in the flow.');
                }

                $kept[] = array('op' => 'remove', 'id' => $id, 'name' => ws_flow_graph_box_name($graph, $graph['nodes'][$index]));
                array_splice($graph['nodes'], $index, 1);
                $graph['edges'] = array_values(array_filter($graph['edges'], function ($edge) use ($id) {
                    return ($edge['from'] !== $id) && ($edge['to'] !== $id);
                }));
                unset($touched[$id], $placed[$id]);
                continue;
            }

            $edge = ws_flow_ai_edge($op);
            unset($edge['back']);

            // next after a step is read as a connect reads it (any outcome
            // here): the arrow it named is stored on the box's own outcome.
            if ($index_of($edge['from']) >= 0) {
                $edge = ws_flow_ai_edge_outcome($edge, (string) $graph['nodes'][$index_of($edge['from'])]['kind']);
            }

            $left = array_values(array_filter($graph['edges'], function ($line) use ($edge) {
                return !(($line['from'] === $edge['from']) && ($line['to'] === $edge['to']) && (($edge['on'] === '') || ($line['on'] === $edge['on'])));
            }));

            if (count($left) === count($graph['edges'])) {
                return $fail($where . 'there is no arrow from ' . $edge['from'] . ' to ' . $edge['to'] . '.');
            }

            $graph['edges'] = $left;
            $kept[] = array('op' => 'remove') + $edge;
            continue;
        }

        if ($what === 'set') {
            $id = $text($op['id'] ?? '');
            $index = $index_of($id);

            if ($index < 0) {
                return $fail($where . 'there is no box ' . $id . ' in the flow.');
            }

            $node = $graph['nodes'][$index];
            $made = ws_flow_ai_node(array('kind' => $node['kind'], 'settings' => $op['settings'] ?? array()), $keys, $where);

            if (!$made['ok']) {
                return $fail($made['error']);
            }

            if (isset(ws_step_person_switches()[$node['kind']])) {
                $sent = $made['node']['config'];
                $switch = ws_step_person_switches()[$node['kind']];
                $made['node']['config'] = $unswitched($id, $sent, !empty($node['config'][$switch]), $switch);

                // Nothing but the switch was sent: no change is left.
                if (!empty($sent) && empty($made['node']['config']) && !array_key_exists('label', $op)) {
                    continue;
                }
            }

            $change = array('op' => 'set', 'id' => $id, 'settings' => $made['node']['config']);

            if (array_key_exists('label', $op)) {
                $node['label'] = $change['label'] = $text($op['label']);
            }

            $node['config'] = array_merge($node['config'], $made['node']['config']);
            $graph['nodes'][$index] = $node;
            $kept[] = $change;
            $touched[$id] = true;
            continue;
        }

        // A variable declared, or the one of its name declared again: a
        // set_variable box and {{var.NAME}} read only a declared one.
        if ($what === 'declare') {
            $made = ws_flow_variables_normalize(array(is_array($op['variable'] ?? null) ? $op['variable'] : array()));
            $variable = $made[0] ?? array('name' => '', 'kind' => '');

            if (!ws_flow_variable_name_valid($variable['name']) || !in_array($variable['kind'], ws_flow_variable_kinds(), true)) {
                return $fail($where . 'variable is {name, kind, start}: a name of small letters, digits and _ starting with a letter, and kind number or text.');
            }

            $names = array_column($graph['variables'], 'name');
            $at = array_search($variable['name'], $names, true);

            if ($at === false) {
                $graph['variables'][] = $variable;
            } else {
                $graph['variables'][$at] = $variable;
            }

            $kept[] = array('op' => 'declare', 'variable' => $variable);
            continue;
        }

        return $fail($where . 'op is add, connect, remove, set or declare.');
    }

    if (empty($kept)) {
        return $fail('only a person turns publish of a write_post box or outside_texts of an assist box on or off, in the box\'s settings on the canvas; leave it out.');
    }

    $graph = ws_flow_graph_normalize($graph);

    return array('ok' => true, 'error' => '', 'graph' => ws_flow_auto_layout($graph, array_keys($placed)), 'ops' => $kept, 'touched' => array_keys($touched), 'kept' => array_keys($switches));
}

/**
 * Places on the canvas for the boxes not placed yet (pure): each one a step
 * after the box it follows, else after the boxes placed, one place across
 * while that spot is taken. A graph with none placed is laid out in steps
 * from its start; with $columns each box stands in the step of its longest
 * way in from a box with none (Tidy), else after the first box it follows.
 * Left to right a step is a column and across is a row lower; a graph laid
 * out top to bottom (layout 'down') makes a step a row and across a column
 * further right.
 *
 * @param array    $graph   ws_flow_graph_normalize()
 * @param string[] $placed  ids of the boxes that keep their places
 * @param bool     $columns with none placed, a step per step of the longest way in
 * @return array the graph
 */
function ws_flow_auto_layout($graph, $placed, $columns = false)
{
    $placed = array_flip(array_map('strval', (array) $placed));
    $nodes = $graph['nodes'];
    $count = count($nodes);
    $before = array();
    $layer = array();
    $down = (($graph['layout'] ?? '') === 'down');
    // The axis a step goes along (main) and the one across it, as keys of
    // a box, with the distance of one step on each.
    $main = $down ? 'y' : 'x';
    $cross = $down ? 'x' : 'y';
    $step = $down ? WS_FLOW_LAYOUT_DOWN_STEP : WS_FLOW_LAYOUT_STEP_X;
    $aside = $down ? WS_FLOW_LAYOUT_STEP_X : WS_FLOW_LAYOUT_STEP_Y;

    foreach ($nodes as $node) {
        $before[$node['id']] = array();
        $layer[$node['id']] = 0;
    }

    // An arrow that leads back (flow_returns.php) orders no box: the box
    // it returns to keeps its column before the box it leaves.
    foreach ($graph['edges'] as $edge) {
        if (isset($before[$edge['to']], $before[$edge['from']]) && ($edge['to'] !== $edge['from']) && !isset($edge['back'])) {
            $before[$edge['to']][] = $edge['from'];
        }
    }

    // The longest way in from a box with none; a loop stops growing after
    // as many rounds as there are boxes.
    for ($round = 0; $round < $count; $round++) {
        $grew = false;

        foreach ($before as $id => $from) {
            foreach ($from as $other) {
                if ($layer[$other] + 1 > $layer[$id]) {
                    $layer[$id] = min($count, $layer[$other] + 1);
                    $grew = true;
                }
            }
        }

        if (!$grew) {
            break;
        }
    }

    // Places as array(main, cross).
    $at = array();
    $far = null;
    $top = WS_FLOW_LAYOUT_ORIGIN;

    foreach ($nodes as $node) {
        if (isset($placed[$node['id']])) {
            $at[$node['id']] = array($node[$main], $node[$cross]);
            $far = ($far === null) ? $node[$main] : max($far, $node[$main]);
            $top = min($top, $node[$cross]);
        }
    }

    $order = array_keys($nodes);

    usort($order, function ($a, $b) use ($nodes, $layer) {
        return ($layer[$nodes[$a]['id']] <=> $layer[$nodes[$b]['id']]) ?: ($a <=> $b);
    });

    $taken = function ($m, $c) use (&$at, $step, $aside) {
        foreach ($at as $spot) {
            if ((abs($spot[0] - $m) < $step) && (abs($spot[1] - $c) < $aside)) {
                return true;
            }
        }

        return false;
    };

    foreach ($order as $index) {
        $id = $nodes[$index]['id'];

        if (isset($placed[$id])) {
            continue;
        }

        $m = null;
        $c = $top;

        foreach ($before[$id] as $from) {
            if (isset($at[$from])) {
                $m = $at[$from][0] + $step;
                $c = $at[$from][1];
                break;
            }
        }

        if (($m === null) || ($columns && ($far === null))) {
            $m = ($far === null) ? WS_FLOW_LAYOUT_ORIGIN + $layer[$id] * $step : $far + $step;
        }

        $m = min(WS_FLOW_COORD_MAX, $m);

        for ($tries = 0; $taken($m, $c) && ($tries < WS_FLOW_MAX_NODES); $tries++) {
            $c += $aside;
        }

        $at[$id] = array($m, min(WS_FLOW_COORD_MAX, $c));
        $nodes[$index][$main] = $at[$id][0];
        $nodes[$index][$cross] = $at[$id][1];
    }

    $graph['nodes'] = $nodes;

    return $graph;
}

/**
 * Tidy on the Flows canvas (pure): the boxes placed again by
 * ws_flow_auto_layout(), every one in the column (the row, top to bottom)
 * of its longest way in, or,
 * with two boxes or more chosen, only those, the others kept. Notes and
 * frames are the editor's: it draws the frames again round their boxes.
 *
 * @param mixed $graph  the draft as the editor holds it
 * @param mixed $chosen ids of the boxes chosen
 * @return array id => array(x, y) of every box whose place changed
 */
function ws_flow_tidy($graph, $chosen)
{
    $graph = ws_flow_graph_normalize($graph);
    $ids = array_column($graph['nodes'], 'id');
    $chosen = array_values(array_intersect($ids, array_map('strval', array_filter((array) $chosen, 'is_scalar'))));
    $kept = (count($chosen) >= 2) ? array_values(array_diff($ids, $chosen)) : array();
    $laid = ws_flow_auto_layout($graph, $kept, true);
    $places = array();

    foreach ($laid['nodes'] as $index => $node) {
        $was = $graph['nodes'][$index];

        if (($node['x'] !== $was['x']) || ($node['y'] !== $was['y'])) {
            $places[$node['id']] = array($node['x'], $node['y']);
        }
    }

    return $places;
}

/**
 * A patch on its card, one line per change (pure but for the words).
 *
 * @param array[] $ops   ws_flow_patch_apply() ops
 * @param array   $graph the flow with the patch made
 * @return array[] name, label, text
 */
function ws_flow_patch_lines($ops, $graph)
{
    $kinds = ws_flow_kinds();
    $names = ws_flow_box_names($graph['nodes'], $kinds);

    $name = function ($id) use ($names) {
        return $names[$id] ?? $id;
    };
    $lines = array();

    foreach (array_values((array) $ops) as $index => $op) {
        $what = (string) ($op['op'] ?? '');
        $kind = (string) ($op['kind'] ?? '');
        $arrow = isset($op['from']) ? $name((string) $op['from']) . ' → ' . $name((string) $op['to']) . ((($op['on'] ?? '') !== '') ? ' (' . $op['on'] . ')' : '') : '';

        if ($what === 'add') {
            $line = array(lang('Adds'), ($kinds[$kind]['label'] ?? $kind) . ': ' . $name((string) $op['id']));
        } elseif ($what === 'connect') {
            $line = array(lang('Connects'), $arrow);
        } elseif ($what === 'remove') {
            $line = array(lang('Removes'), isset($op['id']) ? (string) ($op['name'] ?? $op['id']) : $arrow);
        } elseif ($what === 'declare') {
            $line = array(lang('Variables'), (string) ($op['variable']['name'] ?? ''));
        } elseif ($what === 'set') {
            $fields = array_keys((array) ($op['settings'] ?? array()));

            if (array_key_exists('label', $op)) {
                array_unshift($fields, 'label');
            }

            $line = array(lang('Changes'), $name((string) $op['id']) . (empty($fields) ? '' : ': ' . implode(', ', $fields)));
        } else {
            continue;
        }

        $lines[] = array('name' => 'patch_' . $index, 'label' => $line[0], 'text' => $line[1]);
    }

    return $lines;
}

/**
 * What stops a drafted flow from being published: its starts as Publish
 * checks them (flow_draft_start.php), then the problems of ws_flow_problems(),
 * warnings left out. A box is told of once.
 *
 * @param array         $graph
 * @param array|null    $viewer  who publishes it, null to ask nobody's rights
 * @param string[]|null $touched the boxes a change adds or sets, null for all
 * @return string[]
 */
function ws_flow_draft_problem_texts($graph, $viewer = null, $touched = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_start.php');
    $problems = ws_flow_problems($graph);

    return array_merge(
        ws_flow_draft_start_problems($viewer, $graph, $touched, array_filter(array_map('strval', array_column($problems, 'node')), 'strlen')),
        array_map('strval', array_column($problems, 'text'))
    );
}

/**
 * What stops a drafted flow from being published, as the model is told it.
 * The rights asked are those of who drafts it, where they publish it too.
 *
 * @param array         $graph
 * @param array|null    $viewer  who asked for it, null to ask nobody's rights
 * @param array|null    $flow    the flow it changes, null for a new one
 * @param string[]|null $touched the boxes the change adds or sets, null for all
 * @return string[]
 */
function ws_flow_ai_problem_texts($graph, $viewer = null, $flow = null, $touched = null)
{
    if (($viewer !== null) && ($flow !== null) && !ws_flow_share_manager($viewer, $flow)) {
        $viewer = null;
    }

    return array_slice(ws_flow_draft_problem_texts($graph, $viewer, $touched), 0, 8);
}

/**
 * Why Claude's answer in a channel is refused for the flow it drafts
 * (ws_changes_input()): what stops the flow from being published, with the
 * hints Pinegrap AI gets when its draft fails the same check
 * (ws_flow_ai_problem_hints()), so Claude fixes the draft and sends the answer
 * again, or leaves the flow out and says why. A flow no one can publish never
 * reaches the channel as a draft. '' when it can be published.
 *
 * @param array         $graph     the draft, as ws_flow_draft_proposal_row() keeps it
 * @param array[]|null  $catalogue ws_flow_ai_catalogue_hints(); null reads the site's
 * @param string[]|null $problems  ws_flow_ai_problem_texts(); null checks the graph
 * @param array|null    $viewer    who it is drafted for, with whose rights its start is checked
 * @return string
 */
function ws_flow_draft_answer_refusal($graph, $catalogue = null, $problems = null, $viewer = null)
{
    $graph = ws_flow_graph_normalize($graph);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_permission_needs.php');

    // A permission is asked for before anything is drawn
    // (assistant_permission_needs.php).
    $stop = ($problems === null) ? ws_ai_permission_claude_flow_stop($graph) : '';

    if ($stop !== '') {
        return $stop;
    }

    $problems = ($problems !== null) ? array_values((array) $problems) : ws_flow_ai_problem_texts($graph, $viewer);

    if (empty($problems)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_start.php');
    $hints = array_filter(array_merge(array(ws_flow_draft_event_hint($graph, $viewer)), ws_flow_ai_problem_hints($graph, ($catalogue !== null) ? $catalogue : ws_flow_ai_catalogue())), 'strlen');

    return lang(array('string' => 'This flow could not be published like this: {var:1} Fix it and send the answer again with all of it, or leave the flow out and say why.', 'vars' => implode(' ', array_merge($problems, $hints))));
}

/**
 * Pinegrap AI drafts a flow (propose_flow): a new one from boxes and arrows,
 * or changes to a flow the person who asked may change. It is checked as
 * POST /workspace/flows (or a draft save) would check it for them, and kept
 * among the proposals the answer carries, as the draft card an application's
 * flow proposal makes (ws_flow_draft_proposal_row()). What would stop it
 * from being published goes back to the model once to be fixed; a second
 * time it is kept and the card names it. Nothing is saved or run here.
 *
 * @param array $row   the request
 * @param array $state the conversation, by reference: proposals flows, flow_tries
 * @param array $args  name, flow_id, boxes, arrows, changes, reason
 * @return array what the model is told
 */
function ws_flow_ai_propose($row, &$state, $args)
{
    $asker = ws_ai_viewer((int) $row['requested_by']);

    if (!ws_flow_ai_offered($row, $asker)) {
        return array('error' => 'A flow cannot be drafted for this request.');
    }

    $drafts = array_values((array) ($state['proposals']['flows'] ?? array()));
    $most = 'At most ' . WS_FLOW_AI_PER_ANSWER . ' flows are drafted for one request. Answer with those.';

    if ((count($drafts) >= WS_FLOW_AI_PER_ANSWER) && (ws_flow_draft_again($drafts, $args['name'] ?? '', (int) ($args['flow_id'] ?? 0)) === null)) {
        return array('error' => $most);
    }

    // An amount against the currency the person named it in.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_amounts.php');
    $sent = $args['reason'] ?? '';
    $sums = ws_change_currency_flow_args($row, $asker, (string) ($state['request'] ?? ''), $args);

    if ($sums['error'] !== '') {
        return array('error' => $sums['error']);
    }

    $args = $sums['args'];
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/draft_start_condition.php');
    // Asked once: a model that then says what it leaves out is heard.
    $unchecked = (((int) ($args['flow_id'] ?? 0) === 0) && empty($state['flow_start_asked'])) ? ws_draft_start_unchecked((string) ($state['request'] ?? ''), $args['boxes'] ?? null) : '';

    if ($unchecked !== '') {
        $state['flow_start_asked'] = 1;

        return array('error' => $unchecked);
    }

    // Where a new flow lives: the request's channel, or its task's.
    $here = ws_ai_request_channel_id($row, $asker);
    $catalogue = ws_flow_ai_catalogue();
    $keys = ws_flow_ai_setting_keys($catalogue);
    $reason = trim(mb_substr(preg_replace('/\s+/u', ' ', is_scalar($args['reason'] ?? null) ? (string) $args['reason'] : ''), 0, 500));
    $flow = null;
    $patch = null;
    $ready = null;

    if ((int) ($args['flow_id'] ?? 0) > 0) {
        if (!empty($args['boxes']) || !empty($args['arrows'])) {
            return array('error' => 'A flow that exists is changed with changes (add, connect, remove, set), never sent whole.');
        }

        $flow = ws_flow_for($asker, (int) $args['flow_id'], 'edit');

        if (!$flow || ($flow['status'] === 'binned')) {
            return array('error' => 'There is no flow with that id that the person who asked may change. Find it with read_flow.');
        }

        $patch = ws_flow_patch_apply(ws_flow_graph_of($flow), $args['changes'] ?? null, $keys);

        if (!$patch['ok']) {
            return array('error' => $patch['error']);
        }

        $graph = $patch['graph'];
    } elseif (($template = is_scalar($args['template'] ?? null) ? trim((string) $args['template']) : '') !== '') {
        if (!empty($args['boxes']) || !empty($args['arrows']) || !empty($args['changes']) || !empty($args['variables'])) {
            return array('error' => 'Send a template or boxes, not both.');
        }

        // The template as the person who asked is offered it, on the card
        // an application's proposal of one gets.
        $ready = ws_flow_draft_proposal_row((int) $asker['id'], array('type' => 'flow', 'action' => 'draft',
            'data' => array('template' => $template) + (trim(is_scalar($args['name'] ?? null) ? (string) $args['name'] : '') !== '' ? array('name' => (string) $args['name']) : array()), 'reason' => $reason), $here);

        if (!$ready['ok']) {
            return array('error' => $ready['error'] . ' A ready setup is not sent here: name it with its address. Look at both with read_flow and ready.');
        }

        $graph = $ready['row']['snapshot']['data']['graph'];
    } else {
        if (!empty($args['changes'])) {
            return array('error' => 'changes are for a flow that exists (flow_id). A new flow is sent as name, boxes and arrows.');
        }

        $made = ws_flow_ai_graph($args, $keys, array('asker' => (int) $asker['id'], 'channel' => $here));

        if (!$made['ok']) {
            return array('error' => $made['error']);
        }

        $graph = $made['graph'];
    }

    $problems = ws_flow_ai_problem_texts($graph, $asker, $flow, ($patch !== null) ? $patch['touched'] : null);

    // What a template leaves to choose is the person's to fill in, no fault.
    if (!empty($problems) && ($ready === null) && ((int) ($state['flow_tries'] ?? 0) < 1)) {
        $state['flow_tries'] = (int) ($state['flow_tries'] ?? 0) + 1;
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_start.php');
        $near = array_filter(array(ws_flow_draft_event_hint($graph, $asker, ($patch !== null) ? $patch['touched'] : null)), 'strlen');

        return array('error' => 'Not drafted yet; it could not be published like this: ' . implode(' ', array_merge($problems, $near, ws_flow_ai_problem_hints($graph, $catalogue))) . ' Fix that and call propose_flow again with all of it.');
    }

    if ($ready !== null) {
        $kept = $ready['row'];
    } elseif ($flow === null) {
        $made = ws_flow_draft_proposal_row((int) $asker['id'], ws_flow_ai_proposal_change(array('name' => $args['name'] ?? '', 'reason' => $reason), $graph), $here);

        if (!$made['ok']) {
            return array('error' => $made['error']);
        }

        $kept = $made['row'];
    } else {
        $checked = ws_flow_save_check($asker, array('graph' => $graph), $flow);

        if (!$checked['ok']) {
            return array('error' => $checked['error']);
        }

        $kept = array('type' => 'flow', 'action' => 'draft', 'record_id' => 0, 'fields' => array(), 'reason' => '', 'snapshot' => array(
            'sentence'   => '',
            'data'       => array('name' => (string) $flow['name'], 'channel_id' => (int) $flow['channel_id'], 'graph' => $checked['graph']),
            'notes'      => array_merge(ws_flow_empty_notes($asker, $checked['graph']), ($reason !== '') ? array($reason) : array(), ws_step_post_box_draft_notes($checked['graph'], $patch['touched'])),
            'channel_id' => (int) $flow['channel_id'],
            // The flow it changes and the changes themselves, made again on
            // its draft as it is when the card is opened.
            'base'       => array('flow_id' => (int) $flow['id'], 'draft_rev' => (int) $flow['draft_rev']),
            'patch'      => $patch['ops'],
            'touched'    => $patch['touched'],
        ));
    }

    $converted = ws_flow_draft_converted($sent, $args['reason'] ?? '');

    if ($converted !== '') {
        $kept['snapshot']['converted'] = $converted;
    }

    // First of its notes: the person's sum, where an amount misses it.
    $kept['snapshot']['notes'] = array_merge($sums['doubts'], $kept['snapshot']['notes']);

    // A flow drafted again in the same answer takes the earlier one's place.
    $again = ws_flow_draft_again($drafts, $kept['snapshot']['data']['name'] ?? '', ($flow !== null) ? (int) $flow['id'] : 0, ($patch !== null) ? (array) $patch['touched'] : null);

    if (($again === null) && (count($drafts) >= WS_FLOW_AI_PER_ANSWER)) {
        return array('error' => $most);
    }

    $drafts[($again === null) ? count($drafts) : $again] = $kept;
    $state['proposals']['flows'] = $drafts;
    $outline = ws_flow_draft_outline($asker, ws_flow_graph_normalize($kept['snapshot']['data']['graph']), ($patch !== null) ? $patch['ops'] : null);
    $drawn = ws_flow_graph_normalize($kept['snapshot']['data']['graph']);
    $posts = array_merge(ws_flow_empty_notes($asker, $drawn), ws_step_post_box_draft_notes($drawn, ($patch !== null) ? $patch['touched'] : null));
    $said = array();

    foreach ($outline['lines'] as $line) {
        $said[] = trim($line['label'] . ': ' . $line['text'], ': ');
    }

    return array(
        'ok'       => true,
        'drafted'  => $said,
        'problems' => $problems,
        'note'     => 'Drafted. It waits on a card under your answer; the person who asked presses the button on that card and publishes it on the canvas. Never send them to the Flows screen: the draft is not listed there until it is opened. Say that you drafted it, never that it is set up or running.' . ws_draft_button_told() . $sums['told']
            . (($again === null) ? '' : ' It takes the place of the one you drafted before in this answer: that one is gone, the person never sees it, and your answer does not speak of it. Another flow beside this one needs a name of its own.')
            // Whether a post goes live unread is not the model's to decide.
            . (empty($posts) ? '' : ' Say this too, in your own words: ' . implode(' ', $posts)),
    );
}

/**
 * The draft of the same answer a flow is drafted again for: a new flow of the
 * same name, or changes to the same flow that touch every box the earlier
 * ones did, so that no part of an earlier draft is lost. Pure.
 *
 * @param array[]       $drafts  the flow drafts of the answer
 * @param mixed         $name    of a new flow
 * @param int           $flow_id the flow that is changed, 0 for a new one
 * @param string[]|null $touched the boxes the changes touch, null when not
 *                               known yet: any draft for that flow is meant
 * @return int|null its place in the list
 */
function ws_flow_draft_again($drafts, $name, $flow_id, $touched = null)
{
    $named = function ($text) {
        return is_scalar($text) ? mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $text))) : '';
    };

    foreach ($drafts as $at => $draft) {
        $snapshot = (array) ($draft['snapshot'] ?? array());
        $of = (int) ($snapshot['base']['flow_id'] ?? 0);

        if ($of !== (int) $flow_id) {
            continue;
        }

        if ($of > 0) {
            $before = (array) ($snapshot['touched'] ?? array());

            if (($touched === null) || ($before && !array_diff($before, $touched))) {
                return $at;
            }
        } elseif (($named($name) !== '') && ($named($name) === $named($snapshot['data']['name'] ?? ''))) {
            return $at;
        }
    }

    return null;
}

/**
 * A new flow Pinegrap AI drafted, as the flow change an application proposes
 * (pure): its name, boxes, arrows and the variables its boxes read, so the
 * card opens as the flow whose problems were checked.
 *
 * @param array $args  name, reason
 * @param array $graph ws_flow_ai_graph()
 * @return array {type: flow, action: draft, data, reason}
 */
function ws_flow_ai_proposal_change($args, $graph)
{
    return array(
        'type'   => 'flow',
        'action' => 'draft',
        'data'   => array(
            'name'      => is_scalar($args['name'] ?? null) ? (string) $args['name'] : '',
            'nodes'     => $graph['nodes'],
            'edges'     => $graph['edges'],
            'variables' => (array) ($graph['variables'] ?? array()),
        ),
        'reason' => is_scalar($args['reason'] ?? null) ? (string) $args['reason'] : '',
    );
}

/**
 * read_flow: one flow the person who asked reaches, with its boxes and
 * arrows, or the flows whose name holds a word, each saying whether they
 * may change it. Each flow given is noted as read, so propose_change may
 * switch it or run it (kind flow_state, ai_ws_kinds.php). With ready, the
 * ready setups and templates offered to them (ws_flow_ready_ai()).
 *
 * @param array      $asker
 * @param array      $args  id, query; ready, area, key
 * @param array|null $state the conversation, by reference
 * @return array what the model is told
 */
function ws_flow_ai_read($asker, $args, &$state = null)
{
    if (!ws_flows_ready() || !ws_can_schedule($asker)) {
        return array('error' => 'Flows cannot be read here.');
    }

    // What is ready to start a flow from (flow_ready.php).
    if (!empty($args['ready'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_ready.php');

        return ws_flow_ready_ai(ws_flow_ready_for($asker), $args);
    }

    $id = (int) ($args['id'] ?? 0);

    if ($id > 0) {
        $flow = ws_flow_for($asker, $id, 'view');

        if (!$flow || ($flow['status'] === 'binned')) {
            return array('error' => 'There is no such flow, or the person who asked may not read it.');
        }

        $version = ((int) $flow['version_id'] > 0) ? ws_flow_version((int) $flow['version_id']) : null;
        $graph = ws_flow_ai_read_graph($flow, is_array($version) ? ws_flow_graph_of($version) : null);
        $boxes = array();

        if (is_array($state) && function_exists('ws_ai_seen_record')) {
            ws_ai_seen_record($state, 'flow_state', (int) $flow['id']);
        }

        foreach ($graph['nodes'] as $node) {
            $boxes[] = array('id' => $node['id'], 'kind' => $node['kind'], 'label' => $node['label'], 'settings' => $node['config']);
        }

        return array(
            'id'         => (int) $flow['id'],
            'name'       => (string) $flow['name'],
            'status'     => (string) $flow['status'],
            'may_change' => ($flow['access'] === 'edit'),
            'boxes'      => $boxes,
            'arrows'     => $graph['edges'],
            'problems'   => ws_flow_ai_problem_texts($graph),
        );
    }

    $query = trim(is_scalar($args['query'] ?? null) ? (string) $args['query'] : '');
    $found = array();

    foreach (ws_flows_list($asker, 'all') as $flow) {
        if (($query !== '') && (mb_stripos((string) $flow['name'], $query) === false)) {
            continue;
        }

        $found[] = array('id' => (int) $flow['id'], 'name' => (string) $flow['name'], 'status' => (string) $flow['status'], 'may_change' => ($flow['access'] === 'edit'));

        if (is_array($state) && function_exists('ws_ai_seen_record')) {
            ws_ai_seen_record($state, 'flow_state', (int) $flow['id']);
        }

        if (count($found) >= 20) {
            break;
        }
    }

    return array('results' => $found, 'note' => empty($found) ? 'No flow matched. Try one shorter word.' : 'Read one with read_flow and its id before you change it.');
}

/**
 * The graph read_flow tells the model of one flow, as the Flows screen
 * gives it to the same person (ws_flow_detail()): whoever may change the
 * flow reads its draft whole; anybody else reads its live version, or the
 * draft of a flow never published, with a webhook's address, a change or
 * table box's record and values and a condition's value kept back
 * (ws_flow_graph_present()). The answer may be posted where others read it.
 * Box settings stay arrays. Pure.
 *
 * @param array      $flow ws_flow_for() row (access, draft)
 * @param array|null $live the live version's graph, null when never published
 * @return array v, nodes, edges, notes
 */
function ws_flow_ai_read_graph($flow, $live)
{
    $edit = ((string) ($flow['access'] ?? '') === 'edit');
    $graph = ($edit || !is_array($live)) ? ws_flow_graph_of($flow) : $live;
    $shown = ws_flow_graph_present($graph, $edit);

    foreach ($shown['nodes'] as $index => $node) {
        $shown['nodes'][$index]['config'] = (array) $node['config'];
    }

    return $shown;
}

/**
 * Opens a draft card that changes a flow: its changes made again on that
 * flow's draft as it is now and saved there, where the person goes on and
 * publishes. Refused when the flow is gone, they may no longer change it, or
 * the changes no longer fit it.
 *
 * @param array $viewer
 * @param array $row   ws_ai_changes, pending
 * @param array $draft its snapshot, decoded
 * @return array ok, error, flow_id, left
 */
function ws_flow_draft_patch_open($viewer, $row, $draft)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'flow_id' => 0, 'left' => array());
    };

    $flow = ws_flow_for($viewer, (int) ($draft['base']['flow_id'] ?? 0), 'edit');

    if (!$flow || ($flow['status'] === 'binned')) {
        return $fail(lang('The flow this draft changes is gone, or you may no longer change it.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    $patch = ws_flow_patch_apply(ws_flow_graph_of($flow), (array) ($draft['patch'] ?? array()), ws_flow_ai_setting_keys(ws_flow_kind_catalogue()));

    if (!$patch['ok']) {
        return $fail(lang('The flow was changed after this draft was made, and the draft no longer fits it.'));
    }

    $saved = ws_flow_save($viewer, array('graph' => $patch['graph'], 'draft_rev' => (int) $flow['draft_rev']), $flow);

    if (!$saved['ok']) {
        return $fail($saved['error']);
    }

    ws_flow_draft_mark_opened($viewer, $row, $draft, (int) $flow['id']);

    return array('ok' => true, 'error' => '', 'flow_id' => (int) $flow['id'], 'left' => array());
}

// ─── Marked on the canvas ───────────────────────────────────────────────

/** How long a patch opened onto a flow stays marked there unless published sooner (seconds). */
define('WS_FLOW_PATCH_MARK_DAYS', 30);

/**
 * The boxes a patch marks on the canvas (pure), in the order it made them:
 * a box it added 'added', a box whose label or settings it set 'changed' (an
 * added box it then set stays 'added'). A box it removed, or one no longer
 * on the graph, is not marked; arrows alone mark no box.
 *
 * @param mixed $ops   the changes as ws_flow_patch_apply() read them
 * @param array $graph the draft the canvas shows
 * @return array list of {id, mark}
 */
function ws_flow_patch_marks($ops, $graph)
{
    $there = array();
    $marks = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (is_array($node) && isset($node['id'])) {
            $there[(string) $node['id']] = true;
        }
    }

    foreach ((array) $ops as $op) {
        $what = (is_array($op) && is_scalar($op['op'] ?? null)) ? (string) $op['op'] : '';
        $id = (is_array($op) && is_scalar($op['id'] ?? null)) ? (string) $op['id'] : '';

        if ($id === '') {
            continue;
        }

        if ($what === 'add') {
            unset($marks[$id]);
            $marks[$id] = 'added';
        } elseif (($what === 'set') && !isset($marks[$id])) {
            $marks[$id] = 'changed';
        } elseif ($what === 'remove') {
            unset($marks[$id]);
        }
    }

    $list = array();

    foreach ($marks as $id => $mark) {
        if (isset($there[$id])) {
            $list[] = array('id' => (string) $id, 'mark' => $mark);
        }
    }

    return $list;
}

/**
 * The latest patch of Pinegrap AI the person opened onto this flow, marked on
 * its canvas until the flow is published after it: the card's id and the
 * boxes it added or changed that are still on the draft. Null when none.
 *
 * @param array      $viewer
 * @param array      $flow    ws_flow_for()
 * @param array|null $version its live version, ws_flow_version()
 * @param array      $draft   ws_flow_graph_of($flow)
 * @return array|null change_id, boxes (ws_flow_patch_marks())
 */
function ws_flow_ai_marks($viewer, $flow, $version, $draft)
{
    if (!function_exists('ws_changes_ready') || !ws_changes_ready()) {
        return null;
    }

    $since = max(is_array($version) ? (int) $version['published_at'] : 0, time() - WS_FLOW_PATCH_MARK_DAYS * 86400);

    // Only cards of this person opened since; the flow is read from each
    // snapshot, so a few are looked at, newest first.
    $rows = db_items("SELECT id, snapshot FROM ws_ai_changes
        WHERE record_type = 'flow' AND action = 'draft' AND status = 'applied'
            AND decided_by = '" . (int) $viewer['id'] . "' AND decided_at > '" . (int) $since . "'
        ORDER BY decided_at DESC, id DESC LIMIT 20");

    foreach ((array) $rows as $row) {
        $snapshot = json_decode((string) $row['snapshot'], true);

        if (!is_array($snapshot) || ((int) ($snapshot['base']['flow_id'] ?? 0) !== (int) $flow['id'])) {
            continue;
        }

        $boxes = ws_flow_patch_marks($snapshot['patch'] ?? array(), $draft);

        return empty($boxes) ? null : array('change_id' => (int) $row['id'], 'boxes' => $boxes);
    }

    return null;
}

/**
 * The card beside "Empty canvas" that opens the assistant with the guide of
 * a new flow: whether this person may press it, the sentence standing in
 * place of its button otherwise, and the guide with its examples.
 *
 * @param array    $viewer
 * @param string[] $events the events this person may wait for (ws_events_js_config())
 * @return array ready, why, examples
 */
function ws_flow_ai_start($viewer, $events)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

    $rights = ws_rights($viewer);
    $there = ws_enabled() && ws_talk_ready() && !empty(pg_assistant_panel_assistants(ws_assistants()));

    return ws_flow_ai_start_state(!empty($rights['member']) && ws_user_may_use_assistants((int) $viewer['id']), $there)
        + array('examples' => ws_flow_ai_start_examples($events));
}

/**
 * May the card be pressed, and why not (pure but for lang()). The person's
 * own switch is named first: an assistant set up would not help them.
 *
 * @param bool $may   the person may use the assistants
 * @param bool $there an assistant a person can talk with is set up (ws_talk_assistants())
 * @return array ready, why
 */
function ws_flow_ai_start_state($may, $there)
{
    if (!$may) {
        return array('ready' => false, 'why' => ws_assistants_off_note());
    }

    return $there
        ? array('ready' => true, 'why' => '')
        : array('ready' => false, 'why' => lang('No assistant is set up on this site yet. An administrator can set one up under Site Settings › Assistants and agents.'));
}

/**
 * The three examples the guide offers (pure but for lang()): what a shop
 * anywhere would ask, each on an event this person may wait for; one that is
 * not there makes room for one on a time or by hand.
 *
 * @param string[] $events
 * @return string[]
 */
function ws_flow_ai_start_examples($events)
{
    $offered = array();

    foreach (array(
        array('form.submitted', lang('When a form is answered, post the answer to the sales channel.')),
        array('erp.invoice.overdue', lang('When an invoice is overdue, tell the shop owner which one it is and how many days late it is.')),
        array('order.created', lang('When a new order comes from another country, open a task for the parcel desk with the order number.')),
        array('', lang('Every Monday morning, post a summary of the open tasks to the team\'s channel.')),
        array('', lang('When I start it, ask for approval in the team\'s channel and open a task once it is approved.')),
        array('', lang('Every day at closing time, ask the team in their channel what is left for tomorrow.')),
    ) as $example) {
        if (($example[0] === '') || in_array($example[0], $events, true)) {
            $offered[] = $example[1];
        }
    }

    return array_slice($offered, 0, 3);
}
