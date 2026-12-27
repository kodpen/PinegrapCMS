<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - flows in the external API: the owner's flows, the live ones
 * of the channels they read and the ones shared with them, drafting a flow
 * (create and change its draft), publishing, pausing, resuming and deleting
 * it, its published versions read and one brought back into the draft, the
 * kinds of box it is built from and its draft looked at before publishing; its
 * runs: starting one, reading them and cancelling one; and its shares:
 * reading them, sharing it and taking a share back. The checks are the
 * store's, the runner's and the shares' own (includes/workspace/flows.php,
 * flow_runs.php, flow_shares.php), so a dry run meets the refusals the real
 * call meets.
 *
 * An application key or an OAuth connection may draft, since a draft never
 * runs: an assistant can lay a process out for the person to look at.
 * Publishing is the person's own decision, made from their team devices
 * session: a published flow later opens tasks in their name.
 * Moving a published flow to another home channel is the person's own too:
 * the home decides at once who may start the flow and where its new runs
 * open their tasks. Starting and cancelling a run are REST calls only for
 * now, refused to the application an assistant works through: an AI app is
 * to ask the person first, which the MCP server cannot do yet. The
 * application Claude works through reads the flows and runs it reaches only
 * through a channel where Claude may be asked. Sharing a flow widens who sees
 * it, so it is the person's call too: no MCP tool, and refused to the
 * application an assistant works through.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

function ws_api_flow_version_present($version)
{
    return array(
        'id'           => (int) $version['id'],
        'n'            => (int) $version['n'],
        'published_by' => (int) $version['published_by'],
        'published_at' => api_time($version['published_at']),
    );
}

// What ws_api_flow_version_present() returns.
function ws_api_flow_version_schema()
{
    return array(
        'id'           => 'integer',
        'n'            => 'integer',
        'published_by' => 'integer',
        'published_at' => 'datetime?',
    );
}

/**
 * A graph as the API hands it out: a box's settings always an object, even
 * an end's empty ones; a hook's address whole only to whoever may change
 * the flow (ws_flow_graph_present()); layout always named, right for the
 * left to right a graph keeps as no key.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @param bool  $edit  the reader may change the flow
 * @return array
 */
function ws_api_flow_graph_present($graph, $edit = false)
{
    return ws_flow_graph_present($graph, $edit) + array('layout' => 'right');
}

// What ws_api_flow_graph_present() returns.
function ws_api_flow_graph_schema()
{
    return array(
        'v'     => 'integer',
        'nodes' => array(array('id' => 'string', 'kind' => 'string', 'label' => 'string', 'x' => 'integer', 'y' => 'integer', 'config' => 'object')),
        'edges' => array(array('from' => 'string', 'to' => 'string', 'on' => 'string', 'back' => 'integer')),
        'notes' => array(array('id' => 'string', 'text' => 'string', 'x' => 'integer', 'y' => 'integer', 'w' => 'integer', 'h' => 'integer', 'by' => 'string', 'day' => 'string')),
        'frames' => array(array('id' => 'string', 'name' => 'string', 'x' => 'integer', 'y' => 'integer', 'w' => 'integer', 'h' => 'integer', 'folded' => 'boolean')),
        'leave'  => array(array('event' => 'string')),
        'variables' => array(array('name' => 'string', 'kind' => 'string', 'start' => 'string')),
        'layout' => 'string',
    );
}

function ws_api_flow_problem_present($problem)
{
    return array(
        'code' => (string) $problem['code'],
        'node' => ($problem['node'] !== null) ? (string) $problem['node'] : null,
        'edge' => ($problem['edge'] !== null) ? (int) $problem['edge'] : null,
        'text' => (string) $problem['text'],
    );
}

// What ws_api_flow_problem_present() returns.
function ws_api_flow_problem_schema()
{
    return array(
        'code' => 'string',
        'node' => 'string?',
        'edge' => 'integer?',
        'text' => 'string',
    );
}

/**
 * One flow. A single flow read by whoever may change it carries the draft
 * and what stops it from being published; whoever else reaches it sees the
 * live graph, and the draft, read-only, of a flow never published
 * (ws_flow_draft_readable()). The listing carries neither.
 *
 * @param array      $flow    ws_flows row with access
 * @param array|null $version its live ws_flow_versions row
 * @param bool       $full    the graphs and problems too
 * @return array
 */
function ws_api_flow_present($flow, $version, $full)
{
    $edit = ((string) $flow['access'] === 'edit');
    $draft = ($full && ws_flow_draft_readable((string) $flow['access'], is_array($version) ? (int) $version['id'] : 0)) ? ws_flow_graph_of($flow) : null;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    // What the canvas marks on the draft, for whoever may change it.
    $checks = ($edit && ($draft !== null)) ? ws_flow_draft_checks(ws_api_viewer(), $flow, $draft) : null;

    return array(
        'id'         => (int) $flow['id'],
        'name'       => (string) $flow['name'],
        'status'     => (string) $flow['status'],
        'access'     => (string) $flow['access'],
        'owner_id'   => (int) $flow['owner_id'],
        'owner_gone' => false,
        'outside_known_before' => false,
        'channel_id' => ((int) $flow['channel_id'] > 0) ? (int) $flow['channel_id'] : null,
        'draft_rev'  => (int) $flow['draft_rev'],
        'version'    => is_array($version) ? ws_api_flow_version_present($version) : null,
        'draft'      => ($draft !== null) ? ws_api_flow_graph_present($draft, $edit) : null,
        'graph'      => ($full && is_array($version)) ? ws_api_flow_graph_present(ws_flow_graph_of($version), $edit) : null,
        'problems'   => ($checks !== null) ? array_map('ws_api_flow_problem_present', $checks['problems']) : null,
        'warnings'   => ($checks !== null) ? array_map('ws_api_flow_problem_present', $checks['warnings']) : null,
        'start'      => null,
        'start_text' => null,
        'last_run'   => null,
        'next_run'   => null,
        'changed'    => null,
        'created_at' => api_time($flow['created_at']),
        'updated_at' => api_time($flow['updated_at']),
    );
}

// What ws_api_flow_present() returns.
function ws_api_flow_schema()
{
    return array(
        'id'         => 'integer',
        'name'       => 'string',
        'status'     => 'string',
        'access'     => 'string',
        'owner_id'   => 'integer',
        'owner_gone' => 'boolean',
        'outside_known_before' => 'boolean',
        'channel_id' => 'integer?',
        'draft_rev'  => 'integer',
        'version'    => 'WorkspaceFlowVersion?',
        'draft'      => 'WorkspaceFlowGraph?',
        'graph'      => 'WorkspaceFlowGraph?',
        'problems'   => 'WorkspaceFlowProblem[]?',
        'warnings'   => 'WorkspaceFlowProblem[]?',
        'start'      => 'string?',
        'start_text' => 'string?',
        'last_run'   => 'WorkspaceFlowRun?',
        'next_run'   => 'datetime?',
        'changed'    => 'boolean?',
        'created_at' => 'datetime?',
        'updated_at' => 'datetime?',
    );
}

/**
 * The flow tables are there, or the call is answered 503.
 */
function ws_api_flows_ready()
{
    if (!ws_flows_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }
}

/**
 * Does the application Claude works through reach a flow the owner of its
 * key reaches (pure)? Only along a way Claude may take: the flow is the key
 * owner's own; it is shared with them in person, as a note shared with them
 * is (ws_api_note_reachable()); it is shared in a channel they read where
 * Claude may be asked; or it is live and its home is such a channel. A
 * share in a channel where Claude may not be asked lets nothing through,
 * whatever the flow's home is.
 *
 *   owner    bool  the flow is the key owner's
 *   person   bool  it is shared with the key owner in person
 *   channel  bool  it is shared in a channel they read where Claude may be asked
 *   home     bool  it is live, and its home is a channel they read where Claude may be asked
 *
 * @param array $ways
 * @return bool
 */
function ws_api_flow_claude_reaches($ways)
{
    return !empty($ways['owner']) || !empty($ways['person']) || !empty($ways['channel']) || !empty($ways['home']);
}

/**
 * May Claude be asked in this channel (ws_claude_channel_allowed())?
 * Answered once a request per channel: the flows and runs lists ask it for
 * every row, and ws_channel() reads the row each time.
 *
 * @param int $channel_id
 * @return bool
 */
function ws_api_flow_claude_allowed($channel_id)
{
    static $allowed = array();

    $channel_id = (int) $channel_id;

    if ($channel_id <= 0) {
        return false;
    }

    if (!isset($allowed[$channel_id])) {
        $channel = ws_channel($channel_id);
        $allowed[$channel_id] = is_array($channel) && ws_claude_channel_allowed($channel);
    }

    return $allowed[$channel_id];
}

/**
 * Is this a public or private channel the owner of the key reads, where
 * Claude may be asked?
 *
 * @param array $viewer
 * @param int   $channel_id
 * @return bool
 */
function ws_api_flow_claude_channel($viewer, $channel_id)
{
    return ws_flow_channel_readable($viewer, (int) $channel_id) && ws_api_flow_claude_allowed((int) $channel_id);
}

/**
 * Whether the current application reaches a flow the owner of its key
 * reaches: always, except for the application Claude works through, which
 * reaches it only along a way it may take (ws_api_flow_claude_reaches()).
 * Ownership decides, not the access: a colleague shared at edit has edit
 * access to a flow that is not theirs.
 *
 * @param array $viewer
 * @param array $flow ws_flows row
 * @return bool
 */
function ws_api_flow_reachable($viewer, $flow)
{
    if (!ws_api_is_claude()) {
        return true;
    }

    $ways = array('owner' => ((int) $flow['owner_id'] === (int) $viewer['id']), 'person' => false, 'channel' => false, 'home' => false);

    if ($ways['owner']) {
        return true;
    }

    foreach (ws_flow_share_rows($flow['id']) as $share) {
        if (((string) $share['target_type'] === 'user') && ((int) $share['target_id'] === (int) $viewer['id'])) {
            $ways['person'] = true;
        } elseif (((string) $share['target_type'] === 'channel') && !$ways['channel']) {
            $ways['channel'] = ws_api_flow_claude_channel($viewer, (int) $share['target_id']);
        }
    }

    if (((string) $flow['status'] === 'live') && ((int) $flow['channel_id'] > 0)) {
        $ways['home'] = ws_api_flow_claude_channel($viewer, (int) $flow['channel_id']);
    }

    return ws_api_flow_claude_reaches($ways);
}

/**
 * Whether the current application reaches a run the owner of its key
 * reaches: always, except for the application Claude works through, which
 * reads every run of its key owner's own flows and, of anybody else's, the
 * runs started in a channel where Claude may be asked: a run's boxes tell
 * what was done in that channel, whatever share let the key owner in.
 *
 * @param array $viewer
 * @param array $flow the run's flow
 * @param array $run
 * @return bool
 */
function ws_api_flow_run_reachable($viewer, $flow, $run)
{
    if (!ws_api_is_claude() || (((int) $flow['owner_id'] === (int) $viewer['id']) && !ws_flow_run_before_owner($flow, $run))) {
        return true;
    }

    return ws_api_flow_claude_allowed(ws_flow_run_channel_id($run));
}

/**
 * A flow the owner of the application reaches, read again from the table,
 * with access; anything else is a 404.
 *
 * @param array $viewer
 * @param int   $id
 * @return array
 */
function ws_api_flow_or_404($viewer, $id)
{
    $flow = ws_flow_for($viewer, (int) $id, 'view');

    if (!$flow || !ws_api_flow_reachable($viewer, $flow)) {
        api_fail_not_found(lang('Flow'));
    }

    return $flow;
}

/**
 * A flow the owner of the application may change; one they may only run or
 * look at is a 403.
 *
 * @param array $viewer
 * @param int   $id
 * @return array
 */
function ws_api_flow_editable($viewer, $id)
{
    $flow = ws_api_flow_or_404($viewer, $id);

    if ($flow['access'] !== 'edit') {
        api_fail(403, 'forbidden', lang('Only the owner of a flow can change it.'));
    }

    return $flow;
}

/**
 * The error code a refused flow write is answered with: a 409 about a
 * customer is the flow's open run about them (ws_flow_run_start_check()),
 * any other 409 a change made meanwhile.
 *
 * @param int    $status
 * @param string $field
 * @return string
 */
function ws_api_flow_refusal_code($status, $field)
{
    switch ((int) $status) {
        case 403:
            return 'forbidden';

        case 404:
            return 'not_found';

        case 409:
            return ((string) $field === 'contact_id') ? 'run_open' : 'changed_meanwhile';

        case 503:
            return 'service_unavailable';
    }

    return 'validation_failed';
}

/**
 * A refused flow write, as the API answers it.
 *
 * @param array $result a ws_flow_*_check() or write result
 */
function ws_api_flow_refused($result)
{
    $field = ((string) $result['field'] === 'graph') ? 'nodes' : (string) $result['field'];

    switch ((int) $result['status']) {
        case 403:
            api_fail(403, 'forbidden', $result['error']);
            break;

        case 404:
            api_fail_not_found(lang('Flow'));
            break;

        case 409:
            api_fail(409, ws_api_flow_refusal_code(409, $field), $result['error'], ($field !== '') ? $field : null);
            break;

        case 503:
            api_fail(503, 'service_unavailable', $result['error']);
            break;
    }

    api_fail_validation($result['error'], ($field !== '') ? $field : null);
}

/**
 * The flow as it is now, with its live version.
 *
 * @param array $viewer
 * @param int   $id
 * @param bool  $full
 * @return array
 */
function ws_api_flow_answer($viewer, $id, $full = true)
{
    $flow = ws_api_flow_or_404($viewer, $id);
    $version = ws_flow_version($flow['version_id']);
    $out = array_replace(ws_api_flow_present($flow, $version, $full), ws_api_flows_supervision($viewer, array($flow))[(int) $flow['id']]);

    if ($full) {
        $graph = ws_flow_start_graph($flow, $version);
        $kind = ws_flow_start_kind($graph);
        $out['start'] = ($kind !== '') ? $kind : null;
        $out['start_text'] = ws_flow_start_text($viewer, $graph, function ($channel_id) use ($viewer) {
            return ws_api_is_claude() ? ws_api_flow_claude_channel($viewer, $channel_id) : ws_flow_channel_readable($viewer, $channel_id);
        });
    }

    return $out;
}

/**
 * What a supervisor reads of each flow given, in a few reads for a whole
 * list: last_run, its newest run (null when it has none kept, or when the owner
 * of the application does not reach the newest one, as the panel's flag
 * shows no older one: ws_flow_last_runs()); next_run, when a live flow that
 * starts at a time runs next (ws_flows_next_runs()); changed, whether its
 * draft holds something its live version does not, for whoever may change
 * it, null for anybody else; outside_known_before, whether its boxes call
 * outside addresses an owner before knew; owner_gone, whether its owner is no longer on
 * the team (ws_flow_owners_gone()), as the panel's list says it.
 *
 * @param array   $viewer
 * @param array[] $rows ws_flows rows with access
 * @return array flow id => last_run, next_run, changed, owner_gone, outside_known_before
 */
function ws_api_flows_supervision($viewer, $rows)
{
    $by_id = array();
    $starts = array();

    foreach ((array) $rows as $row) {
        $by_id[(int) $row['id']] = $row;
    }

    foreach (ws_flows_start_kinds($rows) as $id => $kind) {
        $starts[(int) $id] = array('kind' => (string) $kind);
    }

    $last = array();

    foreach (ws_flow_last_runs($viewer, $rows) as $flow_id => $run) {
        if (isset($by_id[(int) $flow_id]) && ws_api_flow_run_reachable($viewer, $by_id[(int) $flow_id], $run)) {
            $last[(int) $flow_id] = $run;
        }
    }

    $numbers = ws_api_flow_version_numbers($last);
    $next = ws_flows_next_runs(ws_flows_next_run_ids($rows, $starts));
    $changed = ws_api_flows_changed($rows);
    $gone = ws_flow_owners_gone($rows);
    $out = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_known.php');
    pg_config_text_ahead(array_map('ws_flow_web_known_name', array_keys($by_id)));

    foreach ($by_id as $id => $row) {
        $run = $last[$id] ?? null;

        $out[$id] = array(
            'last_run' => ($run !== null) ? ws_api_flow_run_present($viewer, $run, $numbers[(int) $run['version_id']] ?? 0, null, null, $run['result']) : null,
            'next_run' => isset($next[$id]) ? ws_flow_time($next[$id]) : null,
            'changed'  => ((string) $row['access'] === 'edit') ? !empty($changed[$id]) : null,
            'owner_gone' => isset($gone[(int) $row['owner_id']]),
            'outside_known_before' => ws_flow_outside_known((int) $id),
        );
    }

    return $out;
}

/**
 * Whether the draft of each flow given that the person may change differs
 * from its live version (ws_flow_draft_changed()), in one read.
 *
 * @param array[] $rows ws_flows rows with access
 * @return array flow id => bool, only for the flows they may change
 */
function ws_api_flows_changed($rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if ((string) $row['access'] === 'edit') {
            $ids[] = (int) $row['id'];
        }
    }

    if (empty($ids)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT f.id, f.draft, v.graph FROM ws_flows f LEFT JOIN ws_flow_versions v ON v.id = f.version_id
        WHERE f.id IN (" . implode(',', $ids) . ")") as $row) {
        $live = ($row['graph'] !== null) ? ws_flow_graph_of(array('graph' => $row['graph'])) : null;
        $out[(int) $row['id']] = ws_flow_draft_changed(ws_flow_graph_of(array('draft' => $row['draft'])), $live);
    }

    return $out;
}

/**
 * The version number each run given follows, in one read.
 *
 * @param array[] $runs ws_flow_runs rows
 * @return array version id => n
 */
function ws_api_flow_version_numbers($runs)
{
    $ids = array();

    foreach ((array) $runs as $run) {
        if ((int) $run['version_id'] > 0) {
            $ids[(int) $run['version_id']] = (int) $run['version_id'];
        }
    }

    $out = array();

    if (!empty($ids)) {
        foreach ((array) db_items("SELECT id, n FROM ws_flow_versions WHERE id IN (" . implode(',', $ids) . ")") as $version) {
            $out[(int) $version['id']] = (int) $version['n'];
        }
    }

    return $out;
}

/**
 * The fields of a flow write, in the shape ws_flow_save() reads; only those
 * sent. nodes, edges, notes, frames, leave, variables and layout are the
 * parts of the draft: a part not sent is kept from the draft as it is
 * ($current), or empty on a new flow.
 * Boxes sent without a place are laid out (ws_flow_draft_place()).
 *
 * @param array      $params
 * @param array|null $current ws_flows row for a change
 * @return array
 */
function ws_api_flow_input($params, $current = null)
{
    $data = array();

    foreach (array('name', 'channel_id', 'draft_rev') as $field) {
        if (array_key_exists($field, $params)) {
            $data[$field] = $params[$field];
        }
    }

    $sent = array_intersect(array('nodes', 'edges', 'notes', 'frames', 'leave', 'variables', 'layout'), array_keys($params));

    if (($current === null) || !empty($sent)) {
        $graph = ($current !== null) ? ws_flow_graph_of($current) : ws_flow_graph_empty();

        foreach ($sent as $part) {
            $graph[$part] = ($part === 'layout') ? (is_scalar($params[$part]) ? (string) $params[$part] : '') : (array) $params[$part];
        }

        // Left to right is a graph with no layout key (ws_flow_graph_normalize()).
        if (($graph['layout'] ?? '') !== 'down') {
            unset($graph['layout']);
        }

        // Boxes sent without a place, as an assistant writes them, are laid
        // out rather than piled up at the canvas's corner.
        $data['graph'] = in_array('nodes', $sent, true) ? ws_flow_draft_place($graph) : $graph;
    }

    return $data;
}

/**
 * Is the call made by the person themself, from their own team devices
 * session? An application key and an OAuth connection (an assistant over
 * MCP) are not.
 *
 * @return bool
 */
function ws_api_flow_by_person()
{
    return ws_api_device_writes_as_person(function_exists('api_current_device') ? api_current_device() : null);
}

/**
 * The flow's answer to a write that sent boxes, arrows or changes, with the
 * fields of theirs nobody reads (api_unread_take()) among its warnings, in
 * the shape a flow's warnings have.
 *
 * @param array $answer ws_api_flow_answer()
 * @return array
 */
function ws_api_flow_answer_unread($answer)
{
    $unread = api_unread_take();

    if ($unread !== '') {
        $answer['warnings'] = array_merge((array) ($answer['warnings'] ?? array()), array(
            ws_api_flow_problem_present(array('code' => 'unread_field', 'node' => null, 'edge' => null, 'text' => $unread)),
        ));
    }

    return $answer;
}

/**
 * The flow's answer after a draft write, with what the caller sent for
 * "Publish without asking" of a "Write a post" box and that was not taken,
 * among its warnings.
 *
 * @param array    $answer ws_api_flow_answer()
 * @param array    $graph  the draft as it was kept
 * @param string[] $kept   ws_step_post_box_switch_kept()
 * @return array
 */
function ws_api_flow_answer_kept($answer, $graph, $kept)
{
    $warnings = ws_step_post_box_switch_warnings($graph, $kept);

    if (!empty($warnings)) {
        $answer['warnings'] = array_merge((array) ($answer['warnings'] ?? array()), array_map('ws_api_flow_problem_present', $warnings));
    }

    return $answer;
}

/**
 * What a rehearsed draft write answers in detail: the draft as it would be
 * kept and what would stop it from being published.
 *
 * @param array    $checked ws_flow_save_check()
 * @param string[] $kept    ws_step_post_box_switch_kept(); told as warnings
 * @return array
 */
function ws_api_flow_draft_detail($checked, $kept = array())
{
    return ws_api_flow_answer_kept(array(
        'name'     => $checked['sets']['name'] ?? null,
        'fields'   => array_keys($checked['sets']),
        'boxes'    => count($checked['graph']['nodes']),
        'arrows'   => count($checked['graph']['edges']),
        'problems' => array_map('ws_api_flow_problem_present', $checked['problems']),
    ), $checked['graph'], $kept);
}

function ws_api_flows_list($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $filters = array(
        'start'         => (string) ($params['start'] ?? ''),
        'status'        => (string) ($params['status'] ?? ''),
        'channel_id'    => (int) ($params['channel_id'] ?? 0),
        'updated_since' => (int) ($params['updated_since'] ?? 0),
    );

    $rows = array_values(array_filter(ws_flows_list($viewer, (string) ($params['scope'] ?? 'all'), $filters), function ($row) use ($viewer) {
        return ws_api_flow_reachable($viewer, $row);
    }));
    $version_ids = array();

    foreach ($rows as $row) {
        if ((int) $row['version_id'] > 0) {
            $version_ids[] = (int) $row['version_id'];
        }
    }

    $versions = array();

    if (!empty($version_ids)) {
        foreach ((array) db_items("SELECT id, flow_id, n, published_by, published_at FROM ws_flow_versions WHERE id IN (" . implode(',', $version_ids) . ")") as $version) {
            $versions[(int) $version['id']] = $version;
        }
    }

    $out = array();

    $supervision = ws_api_flows_supervision($viewer, $rows);

    foreach ($rows as $row) {
        $out[] = array_replace(ws_api_flow_present($row, $versions[(int) $row['version_id']] ?? null, false), $supervision[(int) $row['id']]);
    }

    api_ok_list($out, count($out));
}

function ws_api_flows_get($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $out = ws_api_flow_answer($viewer, $params['id']);

    // The person read it on their own team devices session: what their inbox
    // said of its finished runs is read, as when the panel opens it. An
    // application key or an OAuth connection reading it reads nothing in
    // their name.
    if (ws_api_device_writes_as_person(function_exists('api_current_device') ? api_current_device() : null)) {
        ws_notice_flow_read((int) $viewer['id'], (int) $params['id']);
    }

    api_ok($out);
}

function ws_api_flows_create($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $data = ws_api_flow_input($params);

    // A template's boxes, with the answers to its settings written in;
    // somebody who may not build flows meets ws_flow_save_check()'s 403.
    if (array_key_exists('template', $params) && ws_can_schedule($viewer)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

        $made = ws_api_flow_from_template(ws_flow_templates_for($viewer), $params, $data, function ($table_id) use ($viewer) {
            $table = function_exists('ws_wtable') ? ws_wtable($table_id) : null;

            return $table ? ws_wtable_access($viewer, $table) : '';
        }, function ($values, $template) use ($viewer) {
            $refused = ws_flow_template_form_refusal($viewer, $values);

            return ($refused['error'] !== '') ? $refused : ws_flow_template_roles_refusal($template, $values);
        });

        if (!$made['ok']) {
            ws_api_flow_refused($made);
        }

        $data = $made['data'];
    }

    // A flow a connection writes never publishes a post unasked.
    $held = ws_api_flow_by_person() ? array('graph' => $data['graph'], 'kept' => array()) : ws_step_post_box_switch_kept($data['graph'], null);
    $data['graph'] = $held['graph'];

    // The checks ws_flow_save() makes, made first so that a dry run meets
    // the same refusals.
    $checked = ws_flow_save_check($viewer, $data);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('created', 'workspace_flow', ws_api_flow_draft_detail($checked, $held['kept']));

    $result = ws_api_as_owner(function () use ($viewer, $data) {
        return ws_flow_save($viewer, $data);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_answer_unread(ws_api_flow_answer_kept(ws_api_flow_answer($viewer, $result['flow_id']), $checked['graph'], $held['kept'])), 201);
}

/**
 * A published flow moved to another home channel is the person's own
 * decision, made from their team devices session as a publish is: the home
 * decides at once who may start the flow and in which channel its new runs
 * open their tasks, so a draft change from an application key or an OAuth
 * connection (an assistant drafting) may not make it. Everything else in a
 * draft stays open to them, and so does the home of a flow never published.
 *
 * @param array $flow ws_flows row
 * @param array $data ws_api_flow_input()
 */
function ws_api_flow_home_move_gate($flow, $data)
{
    if (!array_key_exists('channel_id', $data) || (max(0, (int) $data['channel_id']) === (int) $flow['channel_id']) || ((int) $flow['version_id'] <= 0)) {
        return;
    }

    if (!ws_api_device_writes_as_person(function_exists('api_current_device') ? api_current_device() : null)) {
        api_fail(403, 'forbidden', lang('Only the person\'s own team devices session (POST /auth/login) can move a published flow to another home channel; an application key or an OAuth connection cannot do it for them.'), 'channel_id');
    }
}

function ws_api_flows_update($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $data = ws_api_flow_input($params, $flow);

    ws_api_flow_home_move_gate($flow, $data);

    $kept = array();

    // "Publish without asking" stays as a person left it on the draft.
    if (array_key_exists('graph', $data) && !ws_api_flow_by_person()) {
        $held = ws_step_post_box_switch_kept($data['graph'], ws_flow_graph_of($flow));
        $data['graph'] = $held['graph'];
        $kept = $held['kept'];
    }

    // The checks ws_flow_save() makes, the draft saved meanwhile among them.
    $checked = ws_flow_save_check($viewer, $data, $flow);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('updated', 'workspace_flow', array('id' => (int) $flow['id']) + ws_api_flow_draft_detail($checked, $kept));

    $result = ws_api_as_owner(function () use ($viewer, $data, $flow) {
        return ws_flow_save($viewer, $data, $flow);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_answer_unread(ws_api_flow_answer_kept(ws_api_flow_answer($viewer, $flow['id']), $checked['graph'], $kept)));
}

/**
 * The changes of a patch made on a flow's draft as it is now (pure but for
 * the catalogue): ws_flow_patch_apply(), the one Pinegrap AI's drafts and a
 * proposed change to a flow are made with. Notes, frames and leave rules are
 * kept; boxes added are placed after the box they follow.
 *
 * @param array $flow    ws_flows row
 * @param mixed $changes the changes, as sent
 * @return array ok, error, graph, ops, touched, kept
 */
function ws_api_flow_patch_made($flow, $changes)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    return ws_flow_patch_apply(ws_flow_graph_of($flow), $changes, ws_flow_ai_setting_keys(ws_flow_kind_catalogue()), ws_api_flow_by_person());
}

// A patch changes the draft as POST /workspace/flows/{id} does, with the same
// checks; only the boxes and arrows named are touched. Sent without
// draft_rev, it is still written only onto the draft it was made on.
function ws_api_flows_patch($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $made = ws_api_flow_patch_made($flow, $params['changes'] ?? null);

    if (!$made['ok']) {
        api_fail_validation($made['error'], 'changes');
    }

    $data = array(
        'graph'     => $made['graph'],
        'draft_rev' => array_key_exists('draft_rev', $params) ? (int) $params['draft_rev'] : (int) $flow['draft_rev'],
    );

    $checked = ws_flow_save_check($viewer, $data, $flow);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('updated', 'workspace_flow', array('id' => (int) $flow['id'], 'changes' => count($made['ops']), 'touched' => $made['touched']) + ws_api_flow_draft_detail($checked, $made['kept']));

    $result = ws_api_as_owner(function () use ($viewer, $data, $flow) {
        return ws_flow_save($viewer, $data, $flow);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_answer_unread(ws_api_flow_answer_kept(ws_api_flow_answer($viewer, $flow['id']), $checked['graph'], $made['kept'])));
}

// Published, a flow later opens tasks in the person's own name, so it is
// published from their team devices session only, and offered to no MCP
// client as a tool.
function ws_api_flows_publish($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can publish a flow; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $data = array('web_address' => $params['web_address'] ?? '') + (array_key_exists('draft_rev', $params) ? array('draft_rev' => (int) $params['draft_rev']) : array());

    $checked = ws_flow_publish_check($viewer, $flow, $data);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('published', 'workspace_flow', array(
        'id'     => (int) $flow['id'],
        'boxes'  => count($checked['graph']['nodes']),
        'arrows' => count($checked['graph']['edges']),
    ));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $data) {
        return ws_flow_publish($viewer, $flow, $data);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_answer($viewer, $flow['id']));
}

function ws_api_flows_pause($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $checked = ws_flow_pause_check($viewer, $flow);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('paused', 'workspace_flow', array('id' => (int) $flow['id']));

    $result = ws_api_as_owner(function () use ($viewer, $flow) {
        return ws_flow_pause($viewer, $flow);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_answer($viewer, $flow['id']));
}

// A paused flow made live again opens tasks in the person's own name, as a
// publish does, so it is their team devices session's call alone and no MCP
// tool (flow_versions.php).
function ws_api_flows_resume($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can resume a flow; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $data = array('web_address' => $params['web_address'] ?? '');
    $checked = ws_flow_resume_check($viewer, $flow, $data);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('resumed', 'workspace_flow', array('id' => (int) $flow['id'], 'version' => (int) $checked['version']['n']));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $data) {
        return ws_flow_resume($viewer, $flow, $data);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_answer($viewer, $flow['id']));
}

// One version with its graph, as GET /workspace/flows/{id}/versions/{n}
// answers it.
function ws_api_flow_version_detail_present($version, $live_id, $edit)
{
    return ws_api_flow_version_present($version) + array(
        'live'  => ((int) $version['id'] === (int) $live_id),
        'graph' => ws_api_flow_graph_present(ws_flow_graph_of($version), $edit),
    );
}

// What ws_api_flow_version_detail_present() returns.
function ws_api_flow_version_detail_schema()
{
    return ws_api_flow_version_schema() + array(
        'live'  => 'boolean',
        'graph' => 'WorkspaceFlowGraph',
    );
}

// The versions are the history of what the flow ran: read by whoever may
// change it, the draft's editors, who bring one back into the draft.
function ws_api_flow_versions_list($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $before = 0;

    if (isset($params['cursor']) && ($params['cursor'] !== '')) {
        $cursor = api_cursor_decode($params['cursor']);

        if ($cursor === null) {
            api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');
        }

        $before = (int) $cursor['i'];
    }

    $limit = max(1, min(100, (int) ($params['limit'] ?? 50)));
    $page = ws_flow_versions($flow['id'], $before, $limit);
    $out = array();

    foreach ($page['rows'] as $version) {
        $out[] = ws_api_flow_version_present($version);
    }

    api_ok_list($out, $limit, ($page['next'] !== null) ? api_cursor_encode($page['next'], $page['next']) : null);
}

function ws_api_flow_versions_get($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $version = ws_flow_version_numbered($flow['id'], $params['n']);

    if (!$version) {
        api_fail_not_found(lang('Flow version'));
    }

    api_ok(ws_api_flow_version_detail_present($version, $flow['version_id'], true));
}

// A version brought back into the draft is a draft save: an application key
// or an OAuth connection may do it, as it may change the draft. The flow runs
// it only once the person publishes it.
function ws_api_flow_versions_restore($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $data = (array_key_exists('draft_rev', $params) ? array('draft_rev' => (int) $params['draft_rev']) : array()) + array('assistant' => !ws_api_flow_by_person());
    $checked = ws_flow_version_restore_check($viewer, $flow, $params['n'], $data);

    if (!$checked['ok']) {
        if ((int) $checked['status'] === 404) {
            api_fail_not_found(lang('Flow version'));
        }

        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('restored', 'workspace_flow', ws_api_flow_answer_kept(array(
        'id'       => (int) $flow['id'],
        'version'  => (int) $checked['n'],
        'boxes'    => count($checked['graph']['nodes']),
        'problems' => count($checked['problems']),
    ), $checked['graph'], $checked['kept']));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $params, $data) {
        return ws_flow_version_restore($viewer, $flow, $params['n'], $data);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_answer_kept(ws_api_flow_answer($viewer, $flow['id']), $checked['graph'], $checked['kept']));
}

/* ---------------------------------------------------------------------------
   A flow's variables (flow_variables.php)
   --------------------------------------------------------------------------- */

// A stored variable as the API answers it (flow_variables.php).
function ws_api_flow_variable_present($row)
{
    return ws_flow_variable_present($row);
}

// What ws_api_flow_variable_present() returns.
function ws_api_flow_variable_schema()
{
    return array(
        'name'        => 'string',
        'kind'        => 'string',
        'value'       => 'string',
        'changed_at'  => 'integer',
        'changed_by'  => 'integer?',
        'changed_run' => 'integer?',
    );
}

// The values of a flow's variables now, as its live version declares them:
// read by whoever reaches the flow, as its graph is.
function ws_api_flow_variables_list($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_or_404($viewer, $params['id']);

    api_ok(array_values(array_map('ws_api_flow_variable_present', ws_flow_variable_rows($flow['id']))));
}

// A correction of a value by whoever may change the flow; runs read the new
// value from their next box on.
function ws_api_flow_variables_update($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $checked = ws_flow_variable_correct_check($viewer, $flow, (string) $params['name'], $params['value'] ?? null);

    if (!$checked['ok']) {
        if ((int) $checked['status'] === 404) {
            api_fail_not_found(lang('Flow variable'));
        }

        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('changed', 'workspace_flow_variable', array('id' => (int) $flow['id'], 'name' => (string) $params['name'], 'value' => $checked['value']));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $params) {
        return ws_flow_variable_correct($viewer, $flow, (string) $params['name'], $params['value'] ?? null);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok($result['variable']);
}

/* ---------------------------------------------------------------------------
   Ready-made flows (flow_templates.php)
   --------------------------------------------------------------------------- */

/**
 * A new draft's input from a template: the template's boxes and arrows, the
 * answers to its settings written into the boxes that ask for them, and its
 * title for a name when none is sent. Without answers the boxes keep the
 * template's own values (as Close on the canvas's setup panel leaves them);
 * with them every setting must be answered, as the panel requires. Boxes
 * sent beside a template are refused: one or the other draws the flow.
 * A table answered must be one the person reaches as far as the template's
 * boxes need (ws_flow_template_table_refusal()), as the panel's setup
 * refuses it, and a form answered one whose submissions they read, with
 * the fields and columns answered (ws_flow_template_form_refusal()), and a
 * table with the columns and choices given for the roles
 * (ws_flow_template_roles_refusal()); a template kept without answers keeps its own table. A
 * template this site cannot run (usable false) is refused with its
 * unusable_reason. Pure apart from $reach and $form.
 *
 * @param array[]       $templates ws_flow_templates_for() of the owner of
 *                                 the application
 * @param array         $params    the call's input: template, answers
 * @param array         $data      ws_api_flow_input() of the same call
 * @param callable|null $reach     table id => the person's access to it
 *                                 (ws_wtable_access()), '' for none
 * @param callable|null $form      the answers' values, template => error,
 *                                 status, field
 * @return array ok, error, status, field, data
 */
function ws_api_flow_from_template($templates, $params, $data, $reach = null, $form = null)
{
    $refused = function ($error, $status, $field) {
        return array('ok' => false, 'error' => $error, 'status' => $status, 'field' => $field, 'data' => array());
    };

    if (array_intersect(array('nodes', 'edges', 'notes', 'frames', 'leave', 'variables', 'layout'), array_keys($params))) {
        return $refused(lang('Send a template or boxes, not both.'), 422, 'template');
    }

    $template = null;

    foreach ((array) $templates as $item) {
        if ($item['key'] === (string) $params['template']) {
            $template = $item;
        }
    }

    if ($template === null) {
        return $refused(lang('That template is not offered to you.'), 422, 'template');
    }

    // Listed with usable false: refused with the sentence the list gives.
    if (isset($template['usable']) && !$template['usable']) {
        return $refused((string) $template['unusable_reason'], 422, 'template');
    }

    $values = array();

    if (array_key_exists('answers', $params)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

        $check = ws_flow_template_answers_check($template, $params['answers']);

        if (!$check['ok']) {
            return $refused($check['error'], 422, 'answers.' . $check['field']);
        }

        $values = $check['values'];

        if (isset($values['table'])) {
            $refusal = ws_flow_template_table_refusal($template, is_callable($reach) ? (string) $reach((int) $values['table']) : '');

            if ($refusal !== '') {
                return $refused($refusal, 403, 'answers.table');
            }
        }

        $refusal = is_callable($form) ? $form($values, $template) : array('error' => '');

        if ($refusal['error'] !== '') {
            return $refused($refusal['error'], $refusal['status'], 'answers.' . $refusal['field']);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    $data['graph'] = ws_flow_template_apply($template, $template['graph'], $values);

    if (!array_key_exists('name', $data)) {
        $data['name'] = (string) $template['title'];
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'data' => $data);
}

// One template as GET /workspace/flow-templates answers it.
function ws_api_flow_template_present($template)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_ready.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    return array(
        'key'      => (string) $template['key'],
        'category' => (string) $template['category'],
        'title'    => (string) $template['title'],
        'help'     => (string) $template['help'],
        'start'    => (string) $template['start'],
        'boxes'    => (int) $template['boxes'],
        'threads'  => (int) $template['threads'],
        'settings' => array_values(array_map(function ($setting) {
            return (string) $setting['type'];
        }, (array) $template['settings'])),
        // What the answer "roles" names: a column of the table, or a choice
        // of the status column given for the role in "of".
        'roles'    => array_map(function ($role) {
            return array('key' => (string) $role['key'], 'label' => (string) $role['label'], 'types' => array_values((array) ($role['types'] ?? array())), 'of' => isset($role['of']) ? (string) $role['of'] : null);
        }, ws_flow_template_roles_of($template)),
        // Where a post box may write, for the answer "place".
        'places'   => (array) (array_column((array) $template['settings'], 'places', 'type')['place'] ?? array()),
        'graph'    => ws_api_flow_graph_present($template['graph'], true),
        // A template saved on the site: its own group and who may rename it.
        'saved'          => isset($template['saved']),
        'saved_category' => isset($template['saved']) ? (string) $template['saved']['category'] : null,
        'source_flow_id' => (isset($template['saved']) && ((int) $template['saved']['source'] > 0)) ? (int) $template['saved']['source'] : null,
        'may_change'     => !empty($template['saved']['edit']),
        // Whether this site can run it, and if not what to turn on
        // (ws_flow_template_usable()): listed, but refused as a template.
        'usable'          => !isset($template['usable']) || !empty($template['usable']),
        'unusable_code'   => (isset($template['usable']) && !$template['usable']) ? (string) $template['unusable_code'] : null,
        'unusable_reason' => (isset($template['usable']) && !$template['usable']) ? (string) $template['unusable_reason'] : null,
        // Beside the ready setups in one list (flow_ready.php).
        'kind'            => 'template',
        'area'            => ws_flow_ready_area(ws_flow_ready_start($template['graph'])),
        'asks'            => ws_flow_ready_template_asks($template),
        'url'             => null,
    );
}

// What ws_api_flow_template_present() returns.
function ws_api_flow_template_schema()
{
    return array(
        'key'      => 'string',
        'category' => 'string',
        'title'    => 'string',
        'help'     => 'string',
        'start'    => 'string',
        'boxes'    => 'integer',
        'threads'  => 'integer',
        'settings' => 'string[]',
        'roles'    => array(array('key' => 'string', 'label' => 'string', 'types' => 'string[]', 'of' => 'string?')),
        'places'   => array(array('id' => 'integer', 'name' => 'string')),
        'graph'    => 'WorkspaceFlowGraph?',
        'saved'          => 'boolean',
        'saved_category' => 'string?',
        'source_flow_id' => 'integer?',
        'may_change'     => 'boolean',
        'usable'          => 'boolean',
        'unusable_code'   => 'string?',
        'unusable_reason' => 'string?',
        'kind'            => 'string',
        'area'            => 'string',
        'asks'            => 'string[]',
        'url'             => 'string?',
    );
}

// The ready-made flows offered to the owner of the application, filled for
// them (their own e-mail and site name). Asked as before the ready setups
// came to it (key or category, or nothing), it answers the gallery's
// templates; with one of the newer parameters, or the key of a setup, the
// one list of both kinds (flow_ready.php).
function ws_api_flow_templates_list($params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flow_ready.php');

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    foreach (array('view', 'kind', 'area', 'search', 'limit', 'cursor') as $name) {
        if ((string) ($params[$name] ?? '') !== '') {
            ws_api_flow_ready_list($viewer, $params);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    $templates = array_map('ws_api_flow_template_present', ws_api_flow_templates_only(ws_flow_templates_for($viewer), $params));

    if (empty($templates) && ((string) ($params['key'] ?? '') !== '')) {
        ws_api_flow_ready_list($viewer, array('kind' => 'setup') + $params);
    }

    api_ok_list($templates, count($templates));
}

/**
 * The title, help and category sent, as the saved template's checks read
 * them. Pure.
 *
 * @param array $params
 * @return array
 */
function ws_api_flow_template_fields($params)
{
    return array_intersect_key($params, array('title' => true, 'help' => true, 'category' => true));
}

/**
 * A saved template the owner of the application may change, by its key; a
 * built-in key, another's template or a binned one is a 404.
 *
 * @param array $viewer
 * @param mixed $key
 * @return array the ws_flow_templates row
 */
function ws_api_flow_template_saved_or_404($viewer, $key)
{
    $row = function_exists('ws_flow_template_saved_for_change') ? ws_flow_template_saved_for_change($viewer, ws_flow_template_saved_id((string) $key)) : null;

    if ($row === null) {
        api_fail_not_found(lang('Flow template'));
    }

    return $row;
}

/**
 * A saved template refused, as the API answers it: a 404 names the template.
 *
 * @param array $result
 */
function ws_api_flow_template_refused($result)
{
    if ((int) $result['status'] === 404) {
        api_fail_not_found(lang('Flow template'));
    }

    ws_api_flow_refused($result);
}

// A flow's draft kept as a template of the site: the canvas's Save as
// template, with its checks made before the rehearsal stops.
function ws_api_flow_templates_create($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $data = ws_api_flow_template_fields($params);
    $checked = ws_flow_template_save_check($viewer, $flow, $data);

    if (!$checked['ok']) {
        ws_api_flow_template_refused($checked);
    }

    api_dry_run_stop('saved', 'workspace_flow_template', array(
        'flow_id'  => (int) $flow['id'],
        'title'    => (string) $checked['sets']['title'],
        'category' => (string) $checked['sets']['category'],
        'boxes'    => count($checked['graph']['nodes']),
    ));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $data) {
        return ws_flow_template_save($viewer, $flow, $data);
    });

    if (!$result['ok'] || !is_array($result['template'])) {
        ws_api_flow_template_refused($result + array('status' => 422, 'field' => ''));
    }

    api_ok(ws_api_flow_template_present($result['template']), 201);
}

function ws_api_flow_templates_update($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $row = ws_api_flow_template_saved_or_404($viewer, $params['key']);
    $data = ws_api_flow_template_fields($params);
    $checked = ws_flow_template_update_check($viewer, (int) $row['id'], $data);

    if (!$checked['ok']) {
        ws_api_flow_template_refused($checked);
    }

    api_dry_run_stop('updated', 'workspace_flow_template', array('key' => ws_flow_template_saved_key($row['id']), 'fields' => array_keys($checked['sets'])));

    $result = ws_api_as_owner(function () use ($viewer, $row, $data) {
        return ws_flow_template_update($viewer, (int) $row['id'], $data);
    });

    if (!$result['ok'] || !is_array($result['template'])) {
        ws_api_flow_template_refused($result);
    }

    api_ok(ws_api_flow_template_present($result['template']));
}

// Binned, the gallery no longer offers it; the answer is the template as
// it was.
function ws_api_flow_templates_delete($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $row = ws_api_flow_template_saved_or_404($viewer, $params['key']);
    $entry = ws_flow_template_saved_entry($row, $viewer);

    api_dry_run_stop('deleted', 'workspace_flow_template', array('key' => ws_flow_template_saved_key($row['id']), 'title' => (string) $row['title']));

    $result = ws_api_as_owner(function () use ($viewer, $row) {
        return ws_flow_template_bin($viewer, (int) $row['id']);
    });

    if (!$result['ok']) {
        ws_api_flow_template_refused($result);
    }

    if (!is_array($entry)) {
        api_fail_not_found(lang('Flow template'));
    }

    api_ok(ws_api_flow_template_present($entry));
}

/* ---------------------------------------------------------------------------
   What a flow is built from, and a draft looked at (flow_catalogue.php)
   --------------------------------------------------------------------------- */

// One kind of box, as ws_flow_kind_catalogue_hinted() gives it: hint says
// what the kind does or what a setting holds, null where its type says it.
function ws_api_flow_kind_present($kind)
{
    return array(
        'kind'     => (string) $kind['kind'],
        'label'    => (string) $kind['label'],
        'starts'   => (bool) $kind['starts'],
        'step'     => (bool) $kind['step'],
        'outcomes' => $kind['outcomes'],
        'outputs'  => $kind['outputs'],
        'texts'    => $kind['texts'],
        'hint'     => isset($kind['hint']) ? (string) $kind['hint'] : null,
        'settings' => array_map(function ($setting) {
            return array(
                'key'    => (string) $setting['key'],
                'type'   => (string) $setting['type'],
                'blank'  => (bool) $setting['blank'],
                'of'     => $setting['of'],
                'values' => $setting['values'],
                'hint'   => isset($setting['hint']) ? (string) $setting['hint'] : null,
            );
        }, (array) $kind['settings']),
    );
}

// What ws_api_flow_kind_present() returns.
function ws_api_flow_kind_schema()
{
    return array(
        'kind'     => 'string',
        'label'    => 'string',
        'starts'   => 'boolean',
        'step'     => 'boolean',
        'outcomes' => 'string[]',
        'outputs'  => array(array('key' => 'string', 'type' => 'string', 'label' => 'string', 'mode' => 'string?')),
        'texts'    => 'string[]',
        'hint'     => 'string?',
        'settings' => array(array('key' => 'string', 'type' => 'string', 'blank' => 'boolean', 'of' => 'string?', 'values' => 'string[]?', 'hint' => 'string?')),
    );
}

// The catalogue says nothing of the site's records or people, so every
// application with workspace:read reads it, and an assistant drafts from it.
function ws_api_flow_kinds_list($params)
{
    ws_api_viewer();
    ws_api_flows_ready();

    $subjects = function_exists('ws_scheduled_record_types') ? array_keys(ws_scheduled_record_types()) : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    $catalogue = ws_flow_kind_catalogue_only(ws_flow_kind_catalogue(), (string) ($params['kind'] ?? ''));

    if (empty($catalogue)) {
        api_fail_not_found(lang('Flow box kind'));
    }

    $kinds = array_map('ws_api_flow_kind_present', ws_flow_kind_catalogue_hinted($catalogue, $subjects));

    api_ok_list($kinds, count($kinds));
}

// What GET /workspace/flow-choices returns (ws_flow_choices()).
function ws_api_flow_choices_schema()
{
    $pair = array(array('key' => 'string', 'label' => 'string'));
    // values: the few a value is one of, empty when it may be anything.
    $value = array(array('key' => 'string', 'type' => 'string', 'label' => 'string', 'values' => $pair));
    $fields = array(array('name' => 'string', 'kind' => 'string', 'label' => 'string', 'values' => $pair, 'column' => 'boolean'));

    return array(
        'build'           => 'boolean',
        'member'          => 'boolean',
        'workspace'       => 'boolean',
        'kinds'           => 'string[]',
        'events'          => array(array('event' => 'string', 'label' => 'string', 'filter' => 'string?', 'filter_label' => 'string?', 'options' => $pair,
            'per_channel' => 'boolean', 'channel' => 'boolean', 'untracked' => 'boolean', 'task_fields' => 'boolean', 'outputs' => $value)),
        'channels'        => array(array('id' => 'integer', 'name' => 'string', 'columns' => array(array('id' => 'integer', 'name' => 'string', 'status' => 'string')),
            'task_fields' => array(array('id' => 'integer', 'name' => 'string', 'type' => 'string', 'options' => 'object')))),
        'start_outputs'   => array(array('kind' => 'string', 'outputs' => $value)),
        'subjects'        => $pair,
        'records'         => array(array('type' => 'string', 'label' => 'string', 'tag' => 'string', 'fields' => $fields)),
        'changes'         => array(array('type' => 'string', 'label' => 'string', 'tag' => 'string', 'actions' => 'string[]', 'fields' => $fields)),
        'operators'       => $pair,
        'count_operators' => 'string[]',
        'counts'          => array(array('key' => 'string', 'label' => 'string', 'scope' => 'string')),
        'repeats'         => $pair,
        'leave'           => array(array('event' => 'string', 'label' => 'string')),
        'retry'           => array('kinds' => 'string[]', 'max' => 'integer', 'after_max' => 'integer'),
        'hours_kinds'     => 'string[]',
        'limits'          => array('nodes' => 'integer', 'notes' => 'integer', 'frames' => 'integer', 'leave' => 'integer', 'coord' => 'integer',
            'constants' => 'integer', 'web_fields' => 'integer'),
    );
}

// The lists of the owner's canvas, cut to their rights as the panel cuts
// them: the channels, forms and counts they read, the records they change.
// The forms and contact groups are named by the application's scopes.
function ws_api_flow_choices_get($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $config = ws_api_as_owner(function () use ($viewer) {
        return ws_flow_js_config($viewer, 'flows');
    });

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    $choices = ws_flow_choices($config, array_keys(ws_flow_kinds()), ws_change_reader_scopes());
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
    $choices['channels'] = array_values(array_filter($choices['channels'], function ($channel) use ($viewer) {
        return ws_answer_tells_of($viewer, (int) $channel['id']);
    }));

    api_ok(ws_flow_choices_part($choices,
        (string) ($params['part'] ?? ''), (string) ($params['event'] ?? ''), (string) ($params['type'] ?? '')));
}

// A draft looked at as publishing would look at it, as GET
// /workspace/flows/{id}/validate answers it.
function ws_api_flow_validation_present($flow, $result)
{
    return array(
        'id'             => (int) $flow['id'],
        'draft_rev'      => (int) $flow['draft_rev'],
        'publishable'    => (bool) $result['publishable'],
        'checked_rights' => (bool) $result['checked_rights'],
        'refusal'        => ((string) $result['refusal'] !== '') ? (string) $result['refusal'] : null,
        'problems'       => array_map('ws_api_flow_problem_present', $result['problems']),
        'warnings'       => array_map('ws_api_flow_problem_present', $result['warnings']),
    );
}

// What ws_api_flow_validation_present() returns.
function ws_api_flow_validation_schema()
{
    return array(
        'id'             => 'integer',
        'draft_rev'      => 'integer',
        'publishable'    => 'boolean',
        'checked_rights' => 'boolean',
        'refusal'        => 'string?',
        'problems'       => 'WorkspaceFlowProblem[]',
        'warnings'       => 'WorkspaceFlowProblem[]',
    );
}

// Nothing is written, and the owner's rights are what an assistant drafting
// for them needs to know before the person publishes: a tool, read scope.
function ws_api_flows_validate($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    $result = ws_flow_validate($viewer, $flow);

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_validation_present($flow, $result));
}

function ws_api_flows_delete($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $checked = ws_flow_bin_check($viewer, $flow);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('deleted', 'workspace_flow', array('id' => (int) $flow['id'], 'name' => (string) $flow['name']));

    $result = ws_api_as_owner(function () use ($viewer, $flow) {
        return ws_flow_bin($viewer, $flow);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    // Nobody reaches it any more: the answer is the flow as it was, marked
    // deleted.
    $flow['status'] = 'binned';
    $flow['updated_at'] = time();

    api_ok(ws_api_flow_present($flow, ws_flow_version($flow['version_id']), false));
}

/**
 * What one box of a flow's draft would do, as the API hands it out.
 *
 * @param array $try ws_flow_box_try(), ok
 * @return array
 */
function ws_api_flow_box_try_present($try)
{
    return array(
        'node_id' => (string) $try['node_id'],
        'kind'    => (string) $try['kind'],
        'label'   => (string) $try['label'],
        'outcome' => ((string) $try['outcome'] !== '') ? (string) $try['outcome'] : null,
        'refusal' => ((string) $try['refusal'] !== '') ? (string) $try['refusal'] : null,
        'said'    => (string) $try['said'],
        'texts'   => array_map(function ($text) {
            return array('key' => (string) $text['key'], 'text' => (string) $text['text']);
        }, $try['texts']),
        'empty'   => array_values(array_map('strval', $try['empty'])),
        'next'    => array_values(array_map('strval', $try['next'])),
        'run_id'  => ((int) $try['run_id'] > 0) ? (int) $try['run_id'] : null,
    );
}

// What ws_api_flow_box_try_present() returns.
function ws_api_flow_box_try_schema()
{
    return array(
        'node_id' => 'string',
        'kind'    => 'string',
        'label'   => 'string',
        'outcome' => 'string?',
        'refusal' => 'string?',
        'said'    => 'string',
        'texts'   => array(array('key' => 'string', 'text' => 'string')),
        'empty'   => 'string[]',
        'next'    => 'string[]',
        'run_id'  => 'integer?',
    );
}

// Trying a box looks at counts, records and channels with the owner's
// rights: no MCP tool, and the application an assistant works through is
// refused here as well, since Claude's routine calls REST with its key and
// would read what its channels keep back.
function ws_api_flows_box_try($params)
{
    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not try the boxes of a flow; the person does.'));
    }

    ws_api_flow_agent_stopped_gate();

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $run_id = (int) ($params['run_id'] ?? 0);

    // A run the application does not reach gives no values.
    if ($run_id > 0) {
        $run = ws_flow_run_for($viewer, $run_id);

        if (!$run || ((int) $run['flow_id'] !== (int) $flow['id']) || !ws_api_flow_run_reachable($viewer, $flow, $run)) {
            api_fail_not_found(lang('Flow run'));
        }
    }
    $result = ws_flow_box_try($viewer, $flow, array(
        'node_id' => (string) $params['node'],
        'run_id'  => $run_id,
    ));

    if (!$result['ok']) {
        if ((int) $result['status'] === 404) {
            api_fail_not_found(((string) $result['field'] === 'run_id') ? lang('Flow run') : lang('Flow box'));
        }

        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_box_try_present(ws_flow_tried_as_read($viewer, array($result), ws_flow_graph_of($flow), ws_change_reader_scopes(), ($run_id > 0) ? $run : null)[0]));
}

/**
 * One step of a flow's trial, as the API hands it out.
 *
 * @param array $step ws_flow_trial() step
 * @return array
 */
function ws_api_flow_trial_step_present($step)
{
    return array(
        'node_id' => (string) $step['node_id'],
        'kind'    => (string) $step['kind'],
        'label'   => (string) $step['label'],
        'name'    => (string) $step['name'],
        'status'  => (string) $step['status'],
        'outcome' => ((string) $step['outcome'] !== '') ? (string) $step['outcome'] : null,
        'choices' => array_values(array_map('strval', $step['choices'])),
        'refusal' => ((string) $step['refusal'] !== '') ? (string) $step['refusal'] : null,
        'said'    => (string) $step['said'],
        'texts'   => array_map(function ($text) {
            return array('key' => (string) $text['key'], 'text' => (string) $text['text']);
        }, $step['texts']),
        'empty'   => array_values(array_map('strval', $step['empty'])),
        'next'    => array_values(array_map('strval', $step['next'])),
        'values'  => (object) array_map('strval', $step['values']),
    );
}

// What ws_api_flow_trial_step_present() returns.
function ws_api_flow_trial_step_schema()
{
    return array(
        'node_id' => 'string',
        'kind'    => 'string',
        'label'   => 'string',
        'name'    => 'string',
        'status'  => 'string',
        'outcome' => 'string?',
        'choices' => 'string[]',
        'refusal' => 'string?',
        'said'    => 'string',
        'texts'   => array(array('key' => 'string', 'text' => 'string')),
        'empty'   => 'string[]',
        'next'    => 'string[]',
        'values'  => 'object',
    );
}

/**
 * A flow's trial, as the API hands it out.
 *
 * @param array $trial ws_flow_trial(), ok
 * @return array
 */
function ws_api_flow_trial_present($trial)
{
    return array(
        'record_type' => is_array($trial['record']) ? (string) $trial['record']['type'] : null,
        'record_id'   => is_array($trial['record']) ? (int) $trial['record']['id'] : null,
        'state'       => (string) $trial['state'],
        'steps'       => array_map('ws_api_flow_trial_step_present', $trial['steps']),
        'skipped'     => array_values(array_map('strval', $trial['skipped'])),
    );
}

// What ws_api_flow_trial_present() returns.
function ws_api_flow_trial_schema()
{
    return array(
        'record_type' => 'string?',
        'record_id'   => 'integer?',
        'state'       => 'string',
        'steps'       => 'WorkspaceFlowTrialStep[]',
        'skipped'     => 'string[]',
    );
}

// A trial reads records, rows and counts with the owner's rights, as
// trying a box does: no MCP tool, and the application an assistant works
// through is refused here too.
function ws_api_flows_trial($params)
{
    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not try a flow; the person does.'));
    }

    ws_api_flow_agent_stopped_gate();

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $run_id = (int) ($params['run_id'] ?? 0);

    // A run the application does not reach starts no trial.
    if ($run_id > 0) {
        $run = ws_flow_run_for($viewer, $run_id);

        if (!$run || ((int) $run['flow_id'] !== (int) $flow['id']) || !ws_api_flow_run_reachable($viewer, $flow, $run)) {
            api_fail_not_found(lang('Flow run'));
        }
    }

    $result = ws_flow_trial($viewer, $flow, array(
        'run_id'     => $run_id,
        'contact_id' => (int) ($params['contact_id'] ?? 0),
        'outcomes'   => (string) ($params['outcomes'] ?? ''),
    ));

    if (!$result['ok']) {
        if ((int) $result['status'] === 404) {
            api_fail_not_found(lang('Flow run'));
        }

        ws_api_flow_refused($result);
    }

    $result['steps'] = ws_flow_tried_as_read($viewer, $result['steps'], ws_flow_graph_of($flow), ws_change_reader_scopes(),
        ws_flow_trial_about(($run_id > 0) ? $run : null, (int) ($params['contact_id'] ?? 0)));

    api_ok(ws_api_flow_trial_present($result));
}

/* ---------------------------------------------------------------------------
   Runs (includes/workspace/flow_runs.php)
   --------------------------------------------------------------------------- */

/**
 * The most characters of a box's result an answer carries.
 */
define('WS_API_FLOW_RESULT_CHARS', 1000);

/**
/**
 * The arrows into a box as a run took them: each arrow's box and outcome,
 * and whether it was taken (its box ended done on that outcome, or on any
 * for an arrow on always; ws_flow_edge_takes(), as the walk reads it).
 * Pure.
 *
 * @param array  $graph   the version the run follows
 * @param array  $states  ws_flow_step_states() of the run's boxes
 * @param string $node_id
 * @return array[] from, on, taken
 */
function ws_api_flow_step_threads_in($graph, $states, $node_id)
{
    $out = array();

    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        if ((string) $edge['to'] !== (string) $node_id) {
            continue;
        }

        $from = $states[(string) $edge['from']] ?? null;

        $out[] = array(
            'from'  => (string) $edge['from'],
            'on'    => (string) $edge['on'],
            'taken' => is_array($from) && ((string) $from['status'] === 'done') && ws_flow_edge_takes($edge['on'], $from['outcome']),
        );
    }

    return $out;
}

/**
 * The values a box of a run kept for the boxes after it ({{node.ID.FIELD}}),
 * as the result's data holds them: a number, a text or null for one it did
 * not give. A change box's record, the run a start-a-flow box started and
 * a webhook's answer are kept back from whoever may not change the flow
 * (ws_step_outputs_held()), as its sentence is (ws_step_result_shown()).
 * Pure.
 *
 * @param string $kind   the box's kind
 * @param mixed  $stored the step's result column
 * @param bool   $edit   the reader may change the flow
 * @return array key => int|string|null
 */
function ws_api_flow_step_outputs($kind, $stored, $edit)
{
    $result = is_string($stored) ? json_decode($stored, true) : null;
    $out = array();

    foreach ((is_array($result['data'] ?? null) ? $result['data'] : array()) as $key => $value) {
        if (is_string($key) && (($value === null) || is_int($value) || is_string($value))) {
            $out[$key] = is_string($value) ? mb_substr($value, 0, WS_API_FLOW_RESULT_CHARS) : $value;
        }
    }

    return ws_step_outputs_shown($kind, $out, $edit);
}

/**
 * The tasks whose own titles stand on the boxes of a run: box id => task id
 * for each box whose title is written with values ({{record_title}},
 * {{node.<id>.<field>}}) and which opened one task. A box carried out
 * several times in a loop opened one a pass and keeps its written title.
 * Pure.
 *
 * @param array[] $steps ws_flow_run_steps rows
 * @param array   $graph the version the run follows
 * @return array node id => task id
 */
function ws_api_flow_run_titled_tasks($steps, $graph)
{
    $tasks = array();
    $passes = array();

    foreach ((array) $steps as $step) {
        $node_id = (string) $step['node_id'];
        $task_id = ws_flow_effect_task_id((string) $step['effect']);
        $node = ($task_id > 0) ? ws_flow_graph_node($graph, $node_id) : null;
        $passes[$node_id] = ($passes[$node_id] ?? 0) + 1;

        if ($node && (strpos(ws_flow_box_raw_title($node), '{{') !== false)) {
            $tasks[$node_id] = $task_id;
        }
    }

    return array_filter($tasks, function ($node_id) use ($passes) {
        return $passes[$node_id] === 1;
    }, ARRAY_FILTER_USE_KEY);
}

/**
 * The filled titles of a run's boxes: the title of the task each opened,
 * where the reader may see that task (ws_api_flow_run_titled_tasks()).
 *
 * @param array   $viewer
 * @param array[] $steps ws_flow_run_steps rows
 * @param array   $graph the version the run follows
 * @return array node id => title
 */
function ws_api_flow_run_titles($viewer, $steps, $graph)
{
    $wanted = ws_api_flow_run_titled_tasks($steps, $graph);

    if (empty($wanted)) {
        return array();
    }

    $tasks = array();
    $people = ws_task_assignees_map(array_values($wanted));

    foreach ((array) db_items("SELECT * FROM ws_tasks WHERE id IN (" . implode(',', array_map('intval', $wanted)) . ") AND " . ws_task_live_sql()) as $task) {
        if (ws_can_see_task($viewer, $task, $people[(int) $task['id']] ?? array())) {
            $tasks[(int) $task['id']] = (string) $task['title'];
        }
    }

    return array_intersect_key(array_map(function ($task_id) use ($tasks) {
        return $tasks[$task_id] ?? '';
    }, $wanted), array_filter($wanted, function ($task_id) use ($tasks) {
        return ($tasks[$task_id] ?? '') !== '';
    }));
}

/**
 * One box of a run as the API hands it out: which box and its pass (the
 * item of a For each loop, from 1; 0 outside the loops), how it stands, the
 * task it opened, its times, the arrows into it as the run took them, the
 * values it kept and how it went, in short (a change box's record and
 * values only to whoever may change the flow, ws_step_result_shown()).
 *
 * @param array      $step   ws_flow_run_steps row
 * @param array      $graph  the version the run follows
 * @param bool       $edit   the reader may change the flow
 * @param array|null $states ws_flow_step_states() of the run's boxes, for
 *                           threads_in (none: every arrow untaken)
 * @param array      $jobs   ws_assist_api_run_jobs() of the run, for the
 *                           job of an assist box
 * @param array      $titles ws_api_flow_run_titles() of the run
 * @return array
 */
function ws_api_flow_run_step_present($step, $graph, $edit = false, $states = null, $jobs = array(), $titles = array())
{
    $node = ws_flow_graph_node($graph, $step['node_id']);
    $kind = $node ? (string) $node['kind'] : '';
    $task_id = ws_flow_effect_task_id((string) $step['effect']);

    return array(
        'node_id'     => (string) $step['node_id'],
        'pass'        => (int) ($step['pass'] ?? 0),
        'kind'        => $kind,
        'name'        => $node ? ws_flow_graph_box_name($graph, $node) : (string) $step['node_id'],
        'title'       => $titles[(string) $step['node_id']] ?? null,
        'status'      => (string) $step['status'],
        'outcome'     => ((string) $step['outcome'] !== '') ? (string) $step['outcome'] : null,
        'task_id'     => ($task_id > 0) ? $task_id : null,
        'attempt'     => (int) $step['attempt'],
        'ready_at'    => ws_flow_time($step['ready_at']),
        'started_at'  => ws_flow_time($step['claimed_at']),
        'finished_at' => ws_flow_time($step['finished_at']),
        'threads_in'  => ws_api_flow_step_threads_in($graph, (array) $states, $step['node_id']),
        'outputs'     => (object) ws_api_flow_step_outputs($kind, $step['result'], $edit),
        'result'      => mb_substr(ws_flow_text_with_reason(ws_step_result_shown($kind, (string) $step['outcome'], ws_flow_result_text($step['result']), $edit), (string) $step['status'], (string) $step['result'], $edit), 0, WS_API_FLOW_RESULT_CHARS),
        'empty_values' => ws_flow_empty_present((string) $step['status'], (string) $step['result']),
        // The job a "Complete with an assistant" box started: GET
        // /workspace/assist-jobs/{id}.
        'assist'      => (($kind === 'assist') && function_exists('ws_assist_api_step_job')) ? ws_assist_api_step_job($jobs[(int) ($step['id'] ?? 0)] ?? null) : null,
    );
}

// What ws_api_flow_run_step_present() returns.
function ws_api_flow_run_step_schema()
{
    return array(
        'node_id'     => 'string',
        'pass'        => 'integer',
        'kind'        => 'string',
        'name'        => 'string',
        'title'       => 'string?',
        'status'      => 'string',
        'outcome'     => 'string?',
        'task_id'     => 'integer?',
        'attempt'     => 'integer',
        'ready_at'    => 'datetime?',
        'started_at'  => 'datetime?',
        'finished_at' => 'datetime?',
        'threads_in'  => array(array('from' => 'string', 'on' => 'string', 'taken' => 'boolean')),
        'outputs'     => 'object',
        'result'      => 'string',
        'empty_values' => array(array('node_id' => 'string', 'token' => 'string', 'key' => 'string', 'box' => 'string', 'name' => 'string')),
        'assist'      => 'WorkspaceFlowRunAssistJob?',
    );
}

/**
 * The customer a run is about (started with contact_id), null for none.
 *
 * @param array $run ws_flow_runs row
 * @return int|null
 */
function ws_api_flow_run_contact_id($run)
{
    $id = (int) ($run['subject_id'] ?? 0);

    return ((string) ($run['subject_type'] ?? '') === 'contact') && ($id > 0) ? $id : null;
}

/**
 * One run. A single run read carries its boxes and the graph of the version
 * it follows; the listing carries neither.
 *
 * The canvas's panel actions (ws_flow_run_*, actions.php) answer with this
 * presenter and the one of a box too, so the screen and an application read
 * a run alike; both therefore write their times with ws_flow_time(), which
 * the panel has, rather than api_time(), which only the API loads.
 *
 * @param array      $viewer
 * @param array      $run   ws_flow_runs row with access (edit or read)
 * @param int        $n     the number of the version it follows
 * @param array|null $steps its ws_flow_run_steps rows, for a single read
 * @param array|null $graph the version's graph, with the steps
 * @param string|null $result the flag's result read for a page of runs
 *                            (ws_flow_runs_results()); a single read works
 *                            it out from its steps
 * @return array
 */
function ws_api_flow_run_present($viewer, $run, $n, $steps = null, $graph = null, $result = null)
{
    $starter = ((int) $run['started_by'] === (int) $viewer['id']);
    $full = ($steps !== null) && ($graph !== null);
    $edit = ((string) $run['access'] === 'edit');

    // The records an assistant box kept the titles of are named as the reader
    // may read them now.
    if ($full) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');
        $steps = ws_assist_steps_as_read($viewer, $steps, $graph);

        // So is every record a box read or passed on.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
        $steps = ws_flow_steps_as_read($viewer, $steps, $graph, ws_change_reader_scopes(), $run);
    }

    $states = $full ? ws_flow_step_states($steps) : array();
    $titles = $full ? ws_api_flow_run_titles($viewer, $steps, $graph) : array();

    if ($titles) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
        $titles = ws_flow_titles_scoped($titles, $steps, $graph, ws_change_reader_scopes(), $run);
    }

    $jobs = ($full && function_exists('ws_assist_api_run_jobs')) ? ws_assist_api_run_jobs((int) $run['id']) : array();
    $untold = array();

    // What an assistant's job wrote is not told to an editor who lacks a
    // right it read by.
    if ($jobs && $edit) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');

        foreach ($jobs as $step_id => $job) {
            $untold[$step_id] = !ws_assist_told($viewer, $job);
        }
    }

    if ($result === null) {
        $result = $full ? ws_flow_run_result_of($run, $steps, $graph) : (string) ($run['result'] ?? '');
    }

    return array(
        'id'          => (int) $run['id'],
        'flow_id'     => (int) $run['flow_id'],
        'version_id'  => (int) $run['version_id'],
        'version'     => (int) $n,
        'status'      => (string) $run['status'],
        'access'      => (string) $run['access'],
        'can_cancel'  => ws_flow_run_open($run['status']) && ws_flow_run_cancel_allowed((string) $run['access'], $starter),
        // 0 for a run nobody pressed; the column keeps the owner there.
        'started_by'  => ws_flow_run_starter($run),
        'actor_id'    => (int) $run['actor_id'],
        'channel_id'  => (ws_flow_run_channel_id($run) > 0) ? ws_flow_run_channel_id($run) : null,
        'contact_id'  => ws_api_flow_run_contact_id($run),
        'boxes_run'   => (int) $run['boxes_run'],
        'started_at'  => ws_flow_time($run['started_at']),
        'updated_at'  => ws_flow_time($run['updated_at']),
        'finished_at' => ws_flow_time($run['finished_at']),
        'result'      => (string) $result,
        'steps'       => $full ? array_map(function ($step) use ($graph, $edit, $untold, $states, $jobs, $titles) {
            return ws_api_flow_run_step_present($step, $graph, $edit && empty($untold[(int) ($step['id'] ?? 0)]), $states, $jobs, $titles);
        }, $steps) : null,
        'graph'       => $full ? ws_api_flow_graph_present($graph, $edit) : null,
    );
}

// What ws_api_flow_run_present() returns.
function ws_api_flow_run_schema()
{
    return array(
        'id'          => 'integer',
        'flow_id'     => 'integer',
        'version_id'  => 'integer',
        'version'     => 'integer',
        'status'      => 'string',
        'access'      => 'string',
        'can_cancel'  => 'boolean',
        'started_by'  => 'integer',
        'actor_id'    => 'integer',
        'channel_id'  => 'integer?',
        'contact_id'  => 'integer?',
        'boxes_run'   => 'integer',
        'started_at'  => 'datetime?',
        'updated_at'  => 'datetime?',
        'finished_at' => 'datetime?',
        'result'      => 'string',
        'steps'       => 'WorkspaceFlowRunStep[]?',
        'graph'       => 'WorkspaceFlowGraph?',
    );
}

/**
 * A run the owner of the application reaches, with access and its flow;
 * anything else is a 404.
 *
 * @param array $viewer
 * @param int   $id
 * @return array
 */
function ws_api_flow_run_or_404($viewer, $id)
{
    $run = ws_flow_run_for($viewer, (int) $id);

    if (!$run || !ws_api_flow_run_reachable($viewer, $run['flow'], $run)) {
        api_fail_not_found(lang('Flow run'));
    }

    return $run;
}

/**
 * A refused run write, as the API answers it.
 *
 * @param array $result a ws_flow_run_*_check() or write result
 */
function ws_api_flow_run_refused($result)
{
    if ((int) $result['status'] === 404) {
        api_fail_not_found(lang('Flow run'));
    }

    ws_api_flow_refused($result);
}

/**
 * The run as it is now, with its boxes and its version's graph.
 *
 * @param array $viewer
 * @param int   $id
 * @return array
 */
function ws_api_flow_run_answer($viewer, $id)
{
    $run = ws_api_flow_run_or_404($viewer, $id);
    $version = ws_flow_version($run['version_id']);

    return ws_api_flow_run_present($viewer, $run, is_array($version) ? (int) $version['n'] : 0, ws_flow_run_steps($run['id']), ws_flow_run_graph($run));
}

function ws_api_flow_runs_list($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_or_404($viewer, $params['id']);
    $before = ws_api_flow_runs_cursor($params);
    $limit = max(1, min(100, (int) ($params['limit'] ?? 50)));

    // Each run with its own access: its flow's owner reads them all, anybody
    // else those started in a channel they read.
    $page = ws_flow_runs_list($viewer, $flow, array('status' => (string) ($params['status'] ?? ''), 'before_id' => $before, 'limit' => $limit,
        'node' => (string) ($params['node'] ?? ''), 'state' => (string) ($params['state'] ?? ''), 'days' => $params['days'] ?? null), function ($run) use ($viewer, $flow) {
        return ws_api_flow_run_reachable($viewer, $flow, $run);
    });
    ws_api_flow_runs_page($viewer, $page, $limit);
}

/**
 * A page of runs, as the run lists answer it.
 *
 * @param array $viewer
 * @param array $page  ws_flow_runs_list() or ws_flow_runs_across()
 * @param int   $limit
 */
function ws_api_flow_runs_page($viewer, $page, $limit)
{
    $numbers = ws_api_flow_version_numbers($page['rows']);
    $results = ws_flow_runs_results($viewer, $page['rows']);
    $out = array();

    foreach ($page['rows'] as $run) {
        $out[] = ws_api_flow_run_present($viewer, $run, $numbers[(int) $run['version_id']] ?? 0, null, null, $results[(int) $run['id']]);
    }

    api_ok_list($out, $limit, ($page['next'] !== null) ? api_cursor_encode($page['next'], $page['next']) : null);
}

/**
 * The cursor of a run list, as the id to read on from; 0 for the first page.
 *
 * @param array $params
 * @return int
 */
function ws_api_flow_runs_cursor($params)
{
    if (!isset($params['cursor']) || ($params['cursor'] === '')) {
        return 0;
    }

    $cursor = api_cursor_decode($params['cursor']);

    if ($cursor === null) {
        api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');
    }

    return (int) $cursor['i'];
}

// The runs of every flow the owner of the application reaches, newest first:
// one look over what is going on and what failed, without a call per flow.
function ws_api_flow_runs_all($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $before = ws_api_flow_runs_cursor($params);
    $limit = max(1, min(100, (int) ($params['limit'] ?? 50)));
    $flows = array();

    foreach (ws_flows_list($viewer, 'all') as $row) {
        if (ws_api_flow_reachable($viewer, $row)) {
            $flows[(int) $row['id']] = $row;
        }
    }

    $page = ws_flow_runs_across($viewer, $flows, array('status' => (string) ($params['status'] ?? ''), 'before_id' => $before, 'limit' => $limit), function ($run, $flow) use ($viewer) {
        return ws_api_flow_run_reachable($viewer, $flow, $run);
    });

    ws_api_flow_runs_page($viewer, $page, $limit);
}

// What ws_api_flow_counts() returns.
function ws_api_flow_counts_schema()
{
    return array(
        'days'    => 'integer',
        'since'   => 'integer',
        'boxes'   => 'WorkspaceFlowBoxCount[]',
        'left'    => 'integer',
        'partial' => 'boolean',
    );
}

// One box's line of the counts.
function ws_api_flow_box_count_schema()
{
    return array(
        'node'    => 'string',
        'waiting' => 'integer',
        'passed'  => 'integer',
        'failed'  => 'integer',
    );
}

// The counts of a flow's boxes over the runs the runs list reaches: the
// application Claude works through counts only the runs of channels where
// it may be asked, besides its owner's own flows.
function ws_api_flow_counts($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_or_404($viewer, $params['id']);
    $keep = null;

    if (ws_api_is_claude() && ((int) $flow['owner_id'] !== (int) $viewer['id'])) {
        $keep = function ($run) use ($viewer, $flow) {
            return ws_api_flow_run_reachable($viewer, $flow, $run);
        };
    }

    $counts = ws_flow_counts($viewer, $flow, $params['days'] ?? null, $keep);

    if (!$counts['ok']) {
        api_fail_not_found(lang('Flow'));
    }

    api_ok(array('days' => $counts['days'], 'since' => $counts['since'], 'boxes' => $counts['boxes'], 'left' => $counts['left'], 'partial' => $counts['partial']));
}

function ws_api_flow_runs_get($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    api_ok(ws_api_flow_run_answer($viewer, $params['id']));
}

/**
 * Refuses, 403, the key of an application agent that is paused or switched
 * off on the Agents card: it is no assistant any more (ws_assistants() lists
 * active agents), so the assistant refusals of the flow routes miss it, and
 * it must not act on flows as an ordinary application's key would. Every
 * flow route such a key can reach calls this before its dry run stop.
 *
 * @return void
 */
function ws_api_flow_agent_stopped_gate()
{
    $stopped = ws_flow_start_agent_stopped(ws_api_app_id());

    if ($stopped !== '') {
        api_fail(403, 'forbidden', ws_flow_agent_stopped_refusal($stopped));
    }
}

// A run opens tasks in the flow owner's name; an AI app is to ask the person
// before it starts one, which the MCP server cannot do yet, so this route is
// offered to no MCP client as a tool, and the application an assistant works
// through is refused here as well: Claude's routine calls REST with its key.
// An application agent of the registry is the exception: a channel manager
// allowed it a tier in the run's channel, and it starts a run there of a
// flow within that tier (flow_agent_box.php).
function ws_api_flow_runs_start($params)
{
    $viewer = ws_api_viewer();
    $agent = ws_api_is_assistant() ? ws_flow_start_agent(ws_api_app_id()) : null;

    if (ws_api_is_assistant() && !$agent) {
        api_fail(403, 'forbidden', lang('An assistant does not start or cancel the runs of a flow; the person does.'));
    }

    // A paused or switched-off agent's key is no assistant any more: it is
    // refused, not taken as an ordinary application's key with no tier.
    if (!$agent) {
        ws_api_flow_agent_stopped_gate();
    }

    ws_api_flows_ready();

    $data = array_key_exists('token', $params) ? array('token' => (string) $params['token']) : array();

    if (array_key_exists('channel_id', $params) && ($params['channel_id'] !== null)) {
        $data['channel_id'] = (int) $params['channel_id'];
    }

    // A run about a customer: the panel's contact check, and the flow's open
    // run about them answered or refused, in ws_flow_run_start_check().
    if (array_key_exists('contact_id', $params) && ($params['contact_id'] !== null)) {
        $data['contact_id'] = (int) $params['contact_id'];
    }

    // A start retried with its token after the flow was paused, or after the
    // person's share was lowered to view: they may no longer run the flow,
    // but the run the token started is answered to them while they may read
    // it, as before, so the flow is taken as it is and the start check below
    // answers that run. Any other flow they do not reach is a 404, and one
    // shared with them at view meets the start check's 403.
    $retried = (ws_flow_for($viewer, (int) $params['id'], 'run') === null) ? ws_flow_run_for_token($viewer, (int) $params['id'], $data['token'] ?? '') : null;
    $flow = $retried ? $retried['flow'] : ws_api_flow_or_404($viewer, $params['id']);

    // The checks ws_flow_run_start() makes, made first so that a dry run
    // meets the same refusals.
    $checked = ws_flow_run_start_check($viewer, $flow, $data);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    // An agent's start: the run's channel and the flow's tier, by the
    // version the run would follow. A retry its token answers is let
    // through: the run is there already.
    if ($agent && ((int) $checked['existing'] <= 0)) {
        $channel_id = (int) ($checked['channel_id'] ?? 0);
        $channel_id = ($channel_id > 0) ? $channel_id : (int) $flow['channel_id'];
        $refusal = ws_flow_agent_start_refusal(ws_flow_start_agent_tier($channel_id, (int) $agent['app_id']), ws_flow_graph_tier($checked['graph']), (string) $agent['handle']);

        if ($refusal !== '') {
            api_fail(403, 'forbidden', $refusal);
        }
    }

    api_dry_run_stop('started', 'workspace_flow_run', array(
        'flow_id'    => (int) $flow['id'],
        'version'    => (int) $checked['version']['n'],
        'boxes'      => count($checked['graph']['nodes']),
        'existing'   => ($checked['existing'] > 0) ? (int) $checked['existing'] : null,
        'channel_id' => ($checked['existing'] > 0) ? null : ($checked['channel_id'] ?? (((int) $flow['channel_id'] > 0) ? (int) $flow['channel_id'] : null)),
        'contact_id' => (($checked['existing'] <= 0) && !empty($checked['subject'])) ? (int) $checked['subject']['id'] : null,
    ));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $data) {
        return ws_flow_run_start($viewer, $flow, $data);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_run_answer($viewer, $result['run_id']), $result['started'] ? 201 : 200);
}

// Run now of a flow that starts at a time: a run in the owner's name off
// its schedule, which the person starts themselves from their team devices
// session, as a publish; no MCP tool.
function ws_api_flow_runs_now($params)
{
    ws_api_flow_agent_stopped_gate();
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can run a flow now; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $data = array_key_exists('token', $params) ? array('token' => (string) $params['token']) : array();

    // A Run now retried with its token answers the run it started while the
    // person reads it, whatever became of the flow since.
    $retried = ws_flow_run_for_token($viewer, (int) $params['id'], $data['token'] ?? '');
    $flow = $retried ? $retried['flow'] : ws_api_flow_or_404($viewer, $params['id']);
    $checked = ws_flow_run_now_check($viewer, $flow, $data);

    if (!$checked['ok']) {
        if ((int) $checked['status'] === 409) {
            api_fail(409, 'not_runnable', $checked['error']);
        }

        ws_api_flow_refused($checked);
    }

    api_dry_run_stop('started', 'workspace_flow_run', array(
        'flow_id'  => (int) $flow['id'],
        'existing' => ($checked['existing'] > 0) ? (int) $checked['existing'] : null,
    ));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $data) {
        return ws_flow_run_now($viewer, $flow, $data);
    });

    if (!$result['ok']) {
        if ((int) $result['status'] === 409) {
            api_fail(409, 'not_runnable', $result['error']);
        }

        ws_api_flow_refused($result);
    }

    api_ok(ws_api_flow_run_answer($viewer, $result['run_id']), $result['started'] ? 201 : 200);
}

/**
 * A flow's web start address as the API gives it. Pure.
 *
 * @param int    $flow_id
 * @param string $url         '' while it has none
 * @param bool   $starts_runs ws_flow_web_starts_runs()
 * @param bool   $known       an owner before could read it (ws_flow_web_known())
 * @return array flow_id, url, starts_runs, known_before
 */
function ws_api_flow_web_address_present($flow_id, $url, $starts_runs, $known = false)
{
    return array(
        'flow_id'      => (int) $flow_id,
        'url'          => ((string) $url !== '') ? (string) $url : null,
        'starts_runs'  => (bool) $starts_runs,
        'known_before' => (bool) $known,
    );
}

// What ws_api_flow_web_address_present() returns.
function ws_api_flow_web_address_schema()
{
    return array(
        'flow_id'      => 'integer',
        'url'          => 'string?',
        'starts_runs'  => 'boolean',
        'known_before' => 'boolean',
    );
}

/**
 * Whether a call to the flow's address starts a run now, read from its live
 * version.
 *
 * @param array $flow
 * @return bool
 */
function ws_api_flow_web_starts_runs($flow)
{
    $version = ((int) $flow['version_id'] > 0) ? ws_flow_version($flow['version_id']) : null;

    return ws_flow_web_starts_runs((string) $flow['status'], is_array($version) ? ws_flow_graph_of($version) : null);
}

// The address starts runs in the owner's name: read only by who may change
// the flow, from their own team devices session; no MCP tool.
function ws_api_flows_web_address($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can read a flow\'s web address; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_known.php');

    api_ok(ws_api_flow_web_address_present((int) $flow['id'], ws_flow_web_address($flow), ws_api_flow_web_starts_runs($flow), ws_flow_web_known($flow) !== ''));
}

// A new secret ends the old address at once; the person's own, as reading it.
function ws_api_flows_web_address_renew($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can renew a flow\'s web address; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_editable($viewer, $params['id']);
    $checked = ws_flow_web_renew_check();

    if (!$checked['ok']) {
        api_fail(409, 'no_encryption_key', $checked['error']);
    }

    api_dry_run_stop('updated', 'workspace_flow', array('id' => (int) $flow['id'], 'fields' => array('web_address')));

    $result = ws_api_as_owner(function () use ($viewer, $flow) {
        return ws_flow_web_renew($viewer, $flow);
    });

    if (!$result['ok']) {
        api_fail(((int) $result['status'] === 409) ? 409 : 500, ((int) $result['status'] === 409) ? 'no_encryption_key' : 'server_error', $result['error']);
    }

    api_ok(ws_api_flow_web_address_present((int) $flow['id'], (string) $result['url'], ws_api_flow_web_starts_runs($flow)));
}

// Cancelled, a run stops acting in the owner's name; an AI app is to ask the
// person first, as for a start, so this is no MCP tool either, nor a call an
// assistant's application may make.
function ws_api_flow_runs_cancel($params)
{
    $viewer = ws_api_viewer();

    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not start or cancel the runs of a flow; the person does.'));
    }

    ws_api_flow_agent_stopped_gate();
    ws_api_flows_ready();

    $run = ws_api_flow_run_or_404($viewer, $params['id']);
    $checked = ws_flow_run_cancel_check($viewer, $run);

    if (!$checked['ok']) {
        ws_api_flow_run_refused($checked);
    }

    api_dry_run_stop('cancelled', 'workspace_flow_run', array(
        'id'         => (int) $run['id'],
        'open_boxes' => (int) $checked['open'],
        'tasks_kept' => $checked['task_ids'],
    ));

    $result = ws_api_as_owner(function () use ($viewer, $run) {
        return ws_flow_run_cancel($viewer, $run);
    });

    if (!$result['ok']) {
        ws_api_flow_run_refused($result);
    }

    api_ok(ws_api_flow_run_answer($viewer, $run['id']));
}

// A failed box tried again runs in the owner's name, as a start does; one
// skipped changes what the run does next. The person decides either, so
// neither is an MCP tool nor a call an assistant's application may make.
function ws_api_flow_runs_mend($params, $how)
{
    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not try again or skip the boxes of a flow\'s run; the person does.'));
    }

    ws_api_flow_agent_stopped_gate();

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $run = ws_api_flow_run_or_404($viewer, $params['id']);
    $node_id = (string) $params['node'];
    $checked = ws_flow_step_mend_check($viewer, $run, $node_id);

    if (!$checked['ok'] && ((int) $checked['status'] === 404) && ($checked['field'] === 'node_id')) {
        api_fail_not_found(lang('Flow box'));
    }

    if (!$checked['ok']) {
        ws_api_flow_run_refused($checked);
    }

    api_dry_run_stop(($how === 'retry') ? 'retried' : 'skipped', 'workspace_flow_run', array(
        'id'           => (int) $run['id'],
        'node_id'      => $node_id,
        'boxes_walked' => array_column($checked['behind'], 0),
    ));

    $result = ws_api_as_owner(function () use ($viewer, $run, $node_id, $how) {
        return ws_flow_step_mend($viewer, $run, $node_id, $how);
    });

    if (!$result['ok']) {
        ws_api_flow_run_refused($result);
    }

    api_ok(ws_api_flow_run_answer($viewer, $run['id']));
}

function ws_api_flow_runs_step_retry($params)
{
    ws_api_flow_runs_mend($params, 'retry');
}

function ws_api_flow_runs_step_skip($params)
{
    ws_api_flow_runs_mend($params, 'skip');
}

// What ws_api_flow_runs_again() returns.
function ws_api_flow_runs_again_schema()
{
    return array(
        'runs'    => 'integer',
        'boxes'   => 'integer',
        'left'    => 'integer',
        'minutes' => 'integer',
        'box'     => 'string',
        'warning' => 'string',
    );
}

// The failed runs of one box tried again together, those of the days named.
// The dry run is the question the canvas asks first: how many, and what
// doing the box a second time may do. The assistants of the registry are
// refused, as they are for one run.
function ws_api_flow_runs_again($params)
{
    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not try again or skip the boxes of a flow\'s run; the person does.'));
    }

    ws_api_flow_agent_stopped_gate();

    $viewer = ws_api_viewer();

    ws_api_flows_ready();

    $flow = ws_api_flow_or_404($viewer, $params['id']);
    $asked = array('node' => (string) $params['node'], 'from' => (string) ($params['from'] ?? ''), 'to' => (string) ($params['to'] ?? ''));
    $checked = ws_flow_runs_again_check($viewer, $flow, $asked);

    if (!$checked['ok']) {
        ws_api_flow_refused($checked);
    }

    $shape = ws_api_flow_runs_again_schema();

    api_dry_run_stop('retried', 'workspace_flow', array('id' => (int) $flow['id'], 'node_id' => $asked['node']) + array_intersect_key($checked, $shape));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $asked) {
        return ws_flow_runs_again($viewer, $flow, $asked);
    });

    if (!$result['ok']) {
        ws_api_flow_refused($result);
    }

    api_ok(array_intersect_key($result, $shape));
}

/* ---------------------------------------------------------------------------
   Shares (includes/workspace/flow_shares.php)
   --------------------------------------------------------------------------- */

/**
 * One share of a flow as the API hands it out: what it is shared with, the
 * level it was given and what that gives now (a person shared at edit who is
 * not staff in the team runs the flow; somebody who left the team gets
 * nothing), and the name of the person or the channel ('' for a channel the
 * reader does not read).
 *
 * The canvas's panel actions (ws_flow_shares and the two writes,
 * actions.php) answer with this presenter, so its time is written with
 * ws_flow_time(), which the panel has, rather than api_time().
 *
 * @param array $share ws_flow_shares_list() row
 * @return array
 */
function ws_api_flow_share_present($share)
{
    return array(
        'id'              => (int) $share['id'],
        'flow_id'         => (int) $share['flow_id'],
        'target_type'     => (string) $share['target_type'],
        'target_id'       => (int) $share['target_id'],
        'level'           => (string) $share['level'],
        'effective_level' => (string) ($share['gives'] ?? ''),
        'name'            => (string) ($share['name'] ?? ''),
        'created_by'      => (int) $share['created_by'],
        'created_at'      => ws_flow_time($share['created_at']),
    );
}

// What ws_api_flow_share_present() returns.
function ws_api_flow_share_schema()
{
    return array(
        'id'              => 'integer',
        'flow_id'         => 'integer',
        'target_type'     => 'string',
        'target_id'       => 'integer',
        'level'           => 'string',
        'effective_level' => 'string',
        'name'            => 'string',
        'created_by'      => 'integer',
        'created_at'      => 'datetime?',
    );
}

/**
 * The share table is there, or the call is answered 503.
 */
function ws_api_flow_shares_ready()
{
    if (!ws_flow_shares_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }
}

/**
 * A refused share write, as the API answers it: a share that is not there is
 * a 404 of its own, anything else as a flow write.
 *
 * @param array $result a ws_flow_share_*_check() or write result
 */
function ws_api_flow_share_refused($result)
{
    if ((int) $result['status'] === 404) {
        api_fail_not_found(lang('Flow share'));
    }

    ws_api_flow_refused($result);
}

/**
 * The shares of a flow as the application may see them
 * (ws_flow_shares_list()): to the application Claude works through, a share
 * in a channel where Claude may not be asked is left out, as the channel
 * listing leaves that channel out for it (GET /workspace/channels).
 *
 * @param array $viewer
 * @param array $flow
 * @return array[]
 */
function ws_api_flow_shares_seen($viewer, $flow)
{
    $rows = ws_flow_shares_list($viewer, $flow);

    if (!ws_api_is_claude()) {
        return $rows;
    }

    return array_values(array_filter($rows, function ($share) {
        if ((string) $share['target_type'] !== 'channel') {
            return true;
        }

        $channel = ws_channel((int) $share['target_id']);

        return $channel && ws_claude_channel_allowed($channel);
    }));
}

/**
 * One share of a flow as it is now, as the person reaches it.
 *
 * @param array $viewer
 * @param array $flow
 * @param int   $share_id
 * @return array
 */
function ws_api_flow_share_answer($viewer, $flow, $share_id)
{
    $found = null;

    foreach (ws_api_flow_shares_seen($viewer, $flow) as $share) {
        if ((int) $share['id'] === (int) $share_id) {
            $found = $share;
        }
    }

    if ($found === null) {
        api_fail_not_found(lang('Flow share'));
    }

    return ws_api_flow_share_present($found);
}

/**
 * The fields of a share, in the shape ws_flow_share_set() reads.
 *
 * @param array $params
 * @return array target_type, target_id, level
 */
function ws_api_flow_share_input($params)
{
    return array(
        'target_type' => (string) ($params['target_type'] ?? ''),
        'target_id'   => (int) ($params['target_id'] ?? 0),
        'level'       => (string) ($params['level'] ?? 'view'),
    );
}

function ws_api_flow_shares_list($params)
{
    $viewer = ws_api_viewer();

    ws_api_flows_ready();
    ws_api_flow_shares_ready();

    $flow = ws_api_flow_or_404($viewer, $params['id']);
    $rows = array_map('ws_api_flow_share_present', ws_api_flow_shares_seen($viewer, $flow));

    api_ok_list($rows, count($rows));
}

// Sharing widens who sees a flow, who may run it in its owner's name and
// who may change its draft, as moving a published flow's home decides who may
// start it (ws_api_flow_home_move_gate()): the person's own decision, from
// their team devices session, never an application key or an OAuth
// connection. No MCP tool, and the application an assistant works through is
// refused as well.
function ws_api_flow_shares_set($params)
{
    ws_api_flow_agent_stopped_gate();
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can share a flow or take a share back; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not share a flow; the person does.'));
    }

    ws_api_flows_ready();
    ws_api_flow_shares_ready();

    $flow = ws_api_flow_or_404($viewer, $params['id']);
    $data = ws_api_flow_share_input($params);

    // The checks ws_flow_share_set() makes, made first so that a dry run
    // meets the same refusals.
    $checked = ws_flow_share_set_check($viewer, $flow, $data);

    if (!$checked['ok']) {
        ws_api_flow_share_refused($checked);
    }

    api_dry_run_stop(is_array($checked['existing']) ? 'updated' : 'created', 'workspace_flow_share', array(
        'flow_id'     => (int) $flow['id'],
        'target_type' => $checked['target_type'],
        'target_id'   => $checked['target_id'],
        'level'       => $checked['level'],
        'existing'    => is_array($checked['existing']) ? (int) $checked['existing']['id'] : null,
    ));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $data) {
        return ws_flow_share_set($viewer, $flow, $data);
    });

    if (!$result['ok']) {
        ws_api_flow_share_refused($result);
    }

    api_ok(ws_api_flow_share_answer($viewer, $flow, $result['share_id']), $result['created'] ? 201 : 200);
}

// Taking a share back is the owner's own decision as sharing is: from
// their team devices session only, no MCP tool, and no call for an
// assistant's application.
function ws_api_flow_shares_delete($params)
{
    ws_api_flow_agent_stopped_gate();
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can share a flow or take a share back; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not share a flow; the person does.'));
    }

    ws_api_flows_ready();
    ws_api_flow_shares_ready();

    $flow = ws_api_flow_or_404($viewer, $params['id']);
    $checked = ws_flow_share_remove_check($viewer, $flow, (int) $params['share_id']);

    if (!$checked['ok']) {
        ws_api_flow_share_refused($checked);
    }

    // The share as it was, before it goes.
    $before = null;

    foreach (ws_api_flow_shares_seen($viewer, $flow) as $share) {
        if ((int) $share['id'] === (int) $checked['share']['id']) {
            $before = ws_api_flow_share_present($share);
        }
    }

    api_dry_run_stop('deleted', 'workspace_flow_share', array(
        'id'          => (int) $checked['share']['id'],
        'flow_id'     => (int) $flow['id'],
        'target_type' => (string) $checked['share']['target_type'],
        'target_id'   => (int) $checked['share']['target_id'],
    ));

    $result = ws_api_as_owner(function () use ($viewer, $flow, $checked) {
        return ws_flow_share_remove($viewer, $flow, (int) $checked['share']['id']);
    });

    if (!$result['ok']) {
        ws_api_flow_share_refused($result);
    }

    api_ok(($before !== null) ? $before : ws_api_flow_share_present($checked['share']));
}
