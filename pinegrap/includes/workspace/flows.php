<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - flows: a process drawn as boxes and arrows. A box that starts
 * the flow, the tasks it opens one after another, an end; an arrow leaves a
 * box on one of its outcomes (a task is done, or cancelled) and leads to the
 * box that comes after it. Several arrows into one box make it wait for all
 * of them (a join).
 *
 * A flow is kept as a draft that its owner edits (ws_flows.draft, graph JSON)
 * and the versions published from it (ws_flow_versions), which are never
 * changed afterwards: a run keeps the version it started on. Every save of
 * the draft raises draft_rev, and a save made against an older draft_rev is
 * refused, so two screens of the same person never write over each other.
 *
 * The graph is read and written in PHP only (no JSON in SQL):
 *   {"v": 1,
 *    "nodes": [{"id", "kind", "label", "x", "y", "config"}],
 *    "edges": [{"from", "to", "on"}],
 *    "notes": [{"id", "text", "x", "y", "w", "h", "by", "day"}],
 *    "frames": [{"id", "name", "x", "y", "w", "h", "folded"}],
 *    "leave": [{"event"}]}
 * ws_flow_graph_normalize() keeps it in that shape and ws_flow_graph_check()
 * lists what stops it from being published; both are pure. A draft may hold
 * problems, a published version never does.
 *
 * Staff in the team build flows (ws_can_schedule()) and a flow is its owner's,
 * as a note is: being an administrator gives no view of somebody else's
 * flow. A live flow with a home channel may be run by the people who read
 * that channel, and its owner may share it with colleagues and channels
 * (includes/workspace/flow_shares.php). Site members never reach a flow.
 * Publishing is the person's own decision, since a published flow later acts
 * in its owner's name.
 *
 * The canvas that draws a flow is workspace_flows.php with
 * assets/js/workspace_flow.js. Its runs are carried out by
 * includes/workspace/flow_runs.php. The boxes beyond start, task and end come
 * later on the same tables (ws_flow_runs, ws_flow_run_steps).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/** The most boxes a flow holds. */
define('WS_FLOW_MAX_NODES', 100);

/** The most notes a flow's canvas holds. */
define('WS_FLOW_MAX_NOTES', 200);

/** The most frames a flow's canvas holds. */
define('WS_FLOW_MAX_FRAMES', 30);

/** The largest graph, in bytes of JSON. */
define('WS_FLOW_GRAPH_BYTES', 262144);

/** The most flows one person keeps, deleted ones left out. */
define('WS_FLOW_MAX_PER_OWNER', 200);

/** How far a box or a note may stand from the middle of the canvas. */
define('WS_FLOW_COORD_MAX', 100000);

/**
 * Are the flow tables there (2026.11.0, 11.0.80)? The step creates
 * ws_flow_run_steps last and adds ws_scheduled_actions.flow_id after it.
 *
 * @return bool
 */
function ws_flows_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has')
            && pg_schema_has('ws_flow_run_steps')
            && pg_schema_has('ws_scheduled_actions', 'flow_id');
    }

    return $ready;
}

/* ---------------------------------------------------------------------------
   The graph (pure)
   --------------------------------------------------------------------------- */

/**
 * The kinds of box a flow knows: whether the box starts the flow, the
 * outcomes an arrow may leave it on, and the values it gives the boxes after
 * it ({{node.<id>.<key>}}; key, type, label): a task box its task, a step
 * box those of ws_step_kinds().
 *
 * A value box (pure) has no arrows: it only gives values, read when a box
 * reading them runs (flow_values.php).
 *
 * @return array kind => label, trigger, outcomes, step, outputs; pure on a value box
 */
function ws_flow_kinds()
{
    $kinds = array(
        'manual' => array('label' => lang('Started by hand'), 'trigger' => true, 'outcomes' => array('next'), 'step' => false, 'outputs' => array()),
        'task'   => array('label' => lang('Task'), 'trigger' => false, 'outcomes' => array('done', 'cancelled', 'timeout'), 'step' => false,
            'outputs' => array(array('key' => 'task_id', 'type' => 'number', 'label' => lang('Task')))),
        'end'    => array('label' => lang('End'), 'trigger' => false, 'outcomes' => array(), 'step' => false, 'outputs' => array()),
    );

    // The boxes that start a flow on their own, through its anchor
    // (flow_anchors.php).
    foreach ((function_exists('ws_flow_anchor_kinds') ? ws_flow_anchor_kinds() : array()) as $kind => $info) {
        $kinds[$kind] = array('label' => $info['label'], 'trigger' => true, 'outcomes' => array('next'), 'step' => false, 'outputs' => array());
    }

    // A start by the flow's own web address (flow_web_start.php).
    if (function_exists('ws_flow_web_normalize')) {
        $kinds['web'] = array('label' => lang('When a web address is called'), 'trigger' => true, 'outcomes' => array('next'), 'step' => false, 'outputs' => array());
    }

    // One condition of a scheduled action (flow_conditions.php).
    if (function_exists('ws_flow_condition_outcomes')) {
        $kinds['condition'] = array('label' => lang('Condition'), 'trigger' => false, 'outcomes' => ws_flow_condition_outcomes(), 'step' => false, 'outputs' => array());
    }

    // Runs split at random by shares, each arm an outcome (flow_split.php).
    if (function_exists('ws_flow_split_outcomes')) {
        $kinds['split'] = array('label' => lang('Split'), 'trigger' => false, 'outcomes' => ws_flow_split_outcomes(), 'step' => false,
            'outputs' => array(array('key' => 'arm', 'type' => 'text', 'label' => lang('Arm taken'))));
    }

    // A wait before the boxes after it (flow_runs.php).
    if (function_exists('ws_flow_delay_normalize')) {
        $kinds['delay'] = array('label' => lang('Wait'), 'trigger' => false, 'outcomes' => array('done'), 'step' => false,
            'outputs' => array(array('key' => 'waited_until', 'type' => 'text', 'label' => lang('Waited until'))));
    }

    // Another flow started, without waiting for it (flow_runs.php).
    if (function_exists('ws_flow_chain_normalize')) {
        $kinds['start_flow'] = array('label' => lang('Start a flow'), 'trigger' => false, 'outcomes' => array('done', 'failed'), 'step' => false,
            'outputs' => array(array('key' => 'run_id', 'type' => 'number', 'label' => lang('Flow run'))));
    }

    // A variable of the flow set, or added to (flow_set_variable.php).
    if (function_exists('ws_flow_set_variable_normalize')) {
        $kinds['set_variable'] = array('label' => lang('Set a variable'), 'trigger' => false, 'outcomes' => array('done', 'failed'), 'step' => false,
            'outputs' => array(array('key' => 'value', 'type' => 'text', 'label' => lang('Value after'))), 'texts' => array('value'));
    }

    // A loop: a For each box repeats the boxes its each arrow leads into
    // for every item of a list, up to its End for each box, from which the
    // flow goes on once (flow_loops.php). No arrow leaves a For each box on
    // always: one on each enters the loop, one on failed leaves it.
    if (function_exists('ws_flow_loop_normalize')) {
        $kinds['for_each'] = array('label' => lang('For each'), 'trigger' => false, 'outcomes' => array('each', 'failed'), 'step' => false,
            'outputs' => ws_flow_loop_outputs(array()), 'loop' => 'start', 'texts' => array('list', 'count'));
        $kinds['for_each_end'] = array('label' => lang('End for each'), 'trigger' => false, 'outcomes' => array('done'), 'step' => false,
            'outputs' => array(
                array('key' => 'count', 'type' => 'number', 'label' => lang('Item count')),
                array('key' => 'done', 'type' => 'number', 'label' => lang('Items done')),
                array('key' => 'failed', 'type' => 'number', 'label' => lang('Items failed')),
                array('key' => 'list', 'type' => 'text', 'label' => lang('List')),
            ), 'loop' => 'end', 'texts' => array('collect'));
    }

    // Values written by hand, given to the boxes that read them (flow_values.php).
    if (function_exists('ws_flow_constants_normalize')) {
        $kinds['constants'] = array('label' => lang('Constants'), 'trigger' => false, 'outcomes' => array(), 'step' => false, 'outputs' => array(), 'pure' => true);
        $kinds['value'] = array('label' => lang('Derived value'), 'trigger' => false, 'outcomes' => array(), 'step' => false,
            'outputs' => array(array('key' => 'value', 'type' => 'text', 'label' => lang('Value'))), 'pure' => true);
    }

    // The steps of a scheduled action, each a box of its own (steps.php).
    foreach ((function_exists('ws_step_kinds') ? ws_step_kinds() : array()) as $kind => $info) {
        $kinds[$kind] = array('label' => $info['label'], 'trigger' => false, 'outcomes' => $info['outcomes'] ?? ws_step_outcomes(), 'step' => true, 'outputs' => $info['outputs']);
    }

    return $kinds;
}

/**
 * The kinds of box no new box is made of: the canvas palette
 * (workspace_flow.js PALETTE) and Pinegrap AI's catalogue leave them out,
 * while a flow that holds one keeps it, runs it and changes its settings.
 * A scheduled action is started as its flow, by a start_flow box. Pure.
 *
 * @return string[]
 */
function ws_flow_kinds_not_offered()
{
    return array_merge(array('start_action'), ws_flow_kinds_unfinished());
}

/**
 * The kinds of box the server knows and the canvas does not draw yet: they
 * are offered nowhere (ws_flow_kinds_not_offered()), stand in no catalogue
 * (ws_flow_kind_catalogue()) and no draft may be saved with one
 * (ws_flow_save_check()). A kind leaves this list with its form on the
 * canvas. Pure.
 *
 * @return string[]
 */
function ws_flow_kinds_unfinished()
{
    return array();
}

/**
 * Why a graph may not be saved for a box of a kind that is not finished,
 * '' when it may. Pure but for lang().
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return string
 */
function ws_flow_unfinished_refusal($graph)
{
    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (in_array((string) $node['kind'], ws_flow_kinds_unfinished(), true)) {
            return lang(array('string' => 'The box {var:1} is of a kind the flow does not know ({var:2}).', 'vars' => array(ws_flow_box_name($node), (string) $node['kind'])));
        }
    }

    return '';
}

/**
 * The kinds of box that need the Workspace whatever their settings: flows
 * run at every site (pg_flows_enabled()), but these act in its channels and
 * its tasks, so on a site whose Workspace is off they do not run. The one
 * list of them, with ws_flow_node_needs_workspace() for the boxes whose
 * settings decide. Pure.
 *
 * @return string[]
 */
function ws_flow_kinds_workspace()
{
    return array(
        // The starts heard only in a channel.
        'join', 'mention',
        // A message in a channel: posted, a check-in asked there, an
        // approval request written there.
        'post', 'checkin', 'approval',
        // A customer brought into a channel.
        'lead',
        // The task boxes.
        'task', 'task_open', 'task_digest',
        // An agent of a channel; an assistant's job, which reports in one.
        'agent', 'assist',
        // The workflow tables: they open only on a Workspace screen.
        'row', 'row_add', 'row_set', 'row_get', 'rows_get',
        // Pinegrap AI, whose settings are the Workspace's; an MCP server's
        // tool; a scheduled action started.
        'ai', 'write_post', 'mcp', 'start_action',
    );
}

/**
 * The kinds of record a Change a record or a Read a record box acts on in
 * the Workspace itself: with one of these the box needs it. Pure.
 *
 * @return string[]
 */
function ws_flow_records_workspace()
{
    return array('channel', 'task', 'task_note', 'note');
}

/**
 * The Workspace's own events an event start may wait for only while it is
 * on (ws_events_own()), but a flow's run that failed, which flows cause with
 * the Workspace off too. Pure.
 *
 * @return string[]
 */
function ws_flow_events_workspace()
{
    return array_values(array_diff(ws_events_own(), array('workspace.flow.run.failed')));
}

/**
 * Does this box need the Workspace? Its kind (ws_flow_kinds_workspace()),
 * or its settings: a summary of counts posted into a channel (one sent only
 * by e-mail does not), Change or Read a record on a Workspace record
 * (ws_flow_records_workspace()), an event start on one of its own events
 * (ws_flow_events_workspace()). Pure.
 *
 * @param array $node a box of the graph (kind, config)
 * @return bool
 */
function ws_flow_node_needs_workspace($node)
{
    $kind = (string) ($node['kind'] ?? '');
    $config = is_array($node['config'] ?? null) ? $node['config'] : array();

    if (in_array($kind, ws_flow_kinds_workspace(), true)) {
        return true;
    }

    switch ($kind) {
        case 'report':
            return (int) ($config['channel_id'] ?? 0) > 0;

        case 'change':
        case 'record_get':
        case 'records_find':
            return in_array((string) (is_scalar($config['record'] ?? null) ? $config['record'] : ''), ws_flow_records_workspace(), true);

        case 'event':
            return in_array((string) (is_scalar($config['event'] ?? null) ? $config['event'] : ''), ws_flow_events_workspace(), true);
    }

    return false;
}

/**
 * The editor's choices of the step boxes without those that need the
 * Workspace, while it is off: Change and Read a record leave out the
 * Workspace records (ws_flow_records_workspace()), an event start its own
 * events (ws_flow_events_workspace()). With it on, as given. Pure.
 *
 * @param bool  $workspace_on ws_enabled()
 * @param array $steps changes (type => info), reads (list of kind, label,
 *                     outputs), events (list: event => info)
 * @return array
 */
function ws_flow_steps_workspace_choices($workspace_on, $steps)
{
    if ($workspace_on) {
        return $steps;
    }

    $records = ws_flow_records_workspace();
    $changes = (array) ($steps['changes'] ?? array());

    foreach ($records as $record) {
        unset($changes[$record]);
    }

    $steps['changes'] = (object) $changes;

    $reads = array();

    foreach ((array) ($steps['reads'] ?? array()) as $read) {
        if (!in_array((string) ($read['kind'] ?? ''), $records, true)) {
            $reads[] = $read;
        }
    }

    $steps['reads'] = $reads;

    if (is_array($steps['events'] ?? null) && is_array($steps['events']['list'] ?? null)) {
        foreach (ws_flow_events_workspace() as $event) {
            unset($steps['events']['list'][$event]);
        }
    }

    return $steps;
}

/**
 * Why a box of a run does not run, '' when it may: one that needs the
 * Workspace (ws_flow_node_needs_workspace()) on a site whose Workspace is
 * off. Pure.
 *
 * @param bool  $workspace_on ws_enabled()
 * @param array $node
 * @return string
 */
function ws_flow_workspace_box_refusal($workspace_on, $node)
{
    if ($workspace_on || !ws_flow_node_needs_workspace($node)) {
        return '';
    }

    return lang('This box needs the Workspace, which is switched off on this site, so it did not run.');
}

/**
 * Does any box of the graph need the Workspace
 * (ws_flow_node_needs_workspace())? Pure.
 *
 * @param array $graph
 * @return bool
 */
function ws_flow_graph_needs_workspace($graph)
{
    foreach ((array) (ws_flow_graph_normalize($graph)['nodes'] ?? array()) as $node) {
        if (ws_flow_node_needs_workspace($node)) {
            return true;
        }
    }

    return false;
}

/**
 * Why a box that needs the Workspace is of no use while it is off. Pure but
 * for lang().
 *
 * @return string
 */
function ws_flow_workspace_off_text()
{
    return lang('It needs the Workspace, which is switched off on this site. An administrator switches it on in Site Settings.');
}

/**
 * The boxes of a graph that need the Workspace, as problems on those boxes,
 * on a site whose Workspace is off: such a box is offered only while it is
 * on and does not run without it (ws_flow_workspace_box_refusal()), so a
 * flow kept from those days shows it marked, and is published again only
 * without it. None while the Workspace is on. Pure.
 *
 * @param bool  $workspace_on ws_enabled()
 * @param array $graph
 * @return array[] ws_flow_problem()
 */
function ws_flow_workspace_problems($workspace_on, $graph)
{
    if ($workspace_on) {
        return array();
    }

    $problems = array();
    $nodes = (array) (ws_flow_graph_normalize($graph)['nodes'] ?? array());
    $names = ws_flow_box_names($nodes);

    foreach ($nodes as $node) {
        if (ws_flow_node_needs_workspace($node)) {
            $problems[] = ws_flow_problem('workspace_off', ($node['id'] !== '') ? $node['id'] : null, null,
                lang(array('string' => 'The box {var:1}: {var:2}', 'vars' => array($names[(string) $node['id']] ?? ws_flow_box_name($node),
                    ws_flow_workspace_off_text()))));
        }
    }

    return $problems;
}

/**
 * The outcomes an arrow may leave this box on: its kind's
 * (ws_flow_arrow_outcomes()), but for a Pinegrap AI box and a Split box,
 * whose settings say which (a classifying box's named outcomes,
 * flow_ai_box.php; a split's arms, flow_split.php). Pure.
 *
 * @param array $kind ws_flow_kinds() entry
 * @param array $node the box (kind, config)
 * @return string[]
 */
function ws_flow_node_arrow_outcomes($kind, $node)
{
    if (((string) ($node['kind'] ?? '') === 'ai') && function_exists('ws_step_ai_arrow_outcomes')) {
        return ws_step_ai_arrow_outcomes(ws_step_ai_normalize(is_array($node['config'] ?? null) ? $node['config'] : array()));
    }

    // A Split box leaves on each of its arms.
    if (((string) ($node['kind'] ?? '') === 'split') && function_exists('ws_flow_split_arrow_outcomes')) {
        return ws_flow_split_arrow_outcomes(ws_flow_split_normalize(is_array($node['config'] ?? null) ? $node['config'] : array()));
    }

    return ws_flow_arrow_outcomes($kind);
}

/**
 * The outcomes an arrow may leave a box of this kind on: its own, and
 * always (any of them) for a box that is not a start and has any. Pure.
 *
 * @param array $kind ws_flow_kinds() entry
 * @return string[]
 */
function ws_flow_arrow_outcomes($kind)
{
    $outcomes = (array) ($kind['outcomes'] ?? array());

    return (empty($kind['trigger']) && (($kind['loop'] ?? '') !== 'start') && !empty($outcomes)) ? array_merge($outcomes, array('always')) : $outcomes;
}

/**
 * What an arrow is taken on, in words, as the canvas says it (its
 * outcomeText()): a class of an AI box and an arm of a split by the name the
 * box gives them, a code no box has as it is.
 *
 * @param array  $node ws_flow_graph_normalize() box
 * @param string $on
 * @return string
 */
function ws_flow_outcome_said($node, $on)
{
    $words = array(
        'done'      => lang('Done'),
        'cancelled' => lang('Cancelled'),
        'failed'    => lang('Failed'),
        'yes'       => lang('Yes'),
        'no'        => lang('No'),
        'approved'  => lang('Approval given'),
        'rejected'  => lang('Rejected'),
        'expired'   => lang('Approval expired'),
        'withdrawn' => lang('Closed without a decision'),
        'timeout'   => lang('Not done in time'),
        'each'      => lang('For each item'),
        'other'     => lang('None of these'),
        'changed'   => lang('Made changes'),
        'nothing'   => lang('Nothing to do'),
        'question'  => lang('Has a question'),
        'partial'   => lang('Left unfinished'),
        'always'    => lang('However it ended'),
    );
    $config = is_array($node['config'] ?? null) ? $node['config'] : array();

    if (preg_match('/^class_([1-9][0-9]?)$/', (string) $on, $match)) {
        $name = (string) (((array) ($config['classes'] ?? array()))[(int) $match[1] - 1] ?? '');

        return ($name !== '') ? $name : lang(array('string' => 'Outcome {var:1}', 'vars' => $match[1]));
    }

    if (preg_match('/^arm_([1-9])$/', (string) $on, $match)) {
        $name = (string) (((array) ($config['arms'] ?? array()))[(int) $match[1] - 1]['name'] ?? '');

        return ($name !== '') ? $name : chr(64 + (int) $match[1]);
    }

    return $words[(string) $on] ?? (((string) $on !== '') ? (string) $on : '-');
}

/**
 * Is this a box id a flow may use? It names the box in a run's steps
 * (ws_flow_run_steps.node_id) and in the values later boxes read.
 *
 * @param mixed $id
 * @return bool
 */
function ws_flow_node_id_valid($id)
{
    return is_string($id) && (preg_match('/^[a-z][a-z0-9_]{0,31}$/', $id) === 1);
}

/**
 * A graph with nothing on it.
 *
 * @return array
 */
function ws_flow_graph_empty()
{
    return array('v' => 1, 'nodes' => array(), 'edges' => array(), 'notes' => array(), 'frames' => array(), 'leave' => array(), 'variables' => array());
}

/**
 * A place on the canvas: a whole number within WS_FLOW_COORD_MAX of the
 * middle, 0 for anything that is not a number.
 *
 * @param mixed $value
 * @param int   $min
 * @return int
 */
function ws_flow_coord($value, $min = -WS_FLOW_COORD_MAX)
{
    if (is_bool($value) || !is_numeric($value)) {
        return max($min, 0);
    }

    return (int) max($min, min(WS_FLOW_COORD_MAX, round((float) $value)));
}

/**
 * A value as valid UTF-8 text: '' for anything but a string or a number, and
 * a byte that is not part of a character turned into ?, so that the graph
 * can always be written as JSON.
 *
 * @param mixed $value
 * @return string
 */
function ws_flow_text($value)
{
    if (!is_scalar($value) || is_bool($value)) {
        return '';
    }

    $text = (string) $value;

    return mb_check_encoding($text, 'UTF-8') ? $text : (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8');
}

/**
 * A name in the graph (an id, a kind, an outcome): trimmed and cut to its
 * length in characters.
 *
 * @param mixed $value
 * @param int   $length
 * @return string
 */
function ws_flow_token($value, $length)
{
    return mb_substr(trim(ws_flow_text($value)), 0, $length);
}

/**
 * A short text on one line: control characters made spaces, runs of spaces
 * made one, cut to its length.
 *
 * @param mixed $value
 * @param int   $length
 * @return string
 */
function ws_flow_line($value, $length)
{
    $text = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', ws_flow_text($value)));

    return mb_substr($text, 0, $length);
}

/**
 * A day written as Y-m-d, or '' for anything else (a note's day).
 *
 * @param mixed $value
 * @return string
 */
function ws_flow_day($value)
{
    $text = is_string($value) ? trim($value) : '';

    return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1) ? $text : '';
}

/**
 * A text of several lines: line ends made \n, control characters other than
 * tabs and line ends taken out, cut to its length.
 *
 * @param mixed $value
 * @param int   $length
 * @return string
 */
function ws_flow_lines($value, $length)
{
    $text = str_replace("\r\n", "\n", ws_flow_text($value));

    return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text)), 0, $length);
}

/**
 * Is this a rule a flow's task box may give its task by? A channel
 * template's rule (ws_template_assign_valid()), or 'event_person': the team
 * member the event that started the run names (its payload's user_id),
 * which only a run has, so a channel template never takes it.
 *
 * @param string $rule
 * @return bool
 */
function ws_flow_task_assign_valid($rule)
{
    return ((string) $rule === 'event_person') || ws_template_assign_valid($rule);
}

/**
 * Who a task box with the rule 'event_person' gives its task to: the person
 * the run's event names (its payload's user_id) when they may be given it,
 * else those of the box's fallback people who may. An event that names
 * nobody, a run not started by an event, or a person no longer on the team
 * falls back. Pure but for $usable.
 *
 * @param array    $context  ws_flow_run_context()
 * @param int[]    $fallback the box's fallback people
 * @param callable $usable   function (int[] $user_ids): bool, whether the
 *                           owner may give this team member a task
 * @return array user_ids (empty when nobody may be given it), named (the
 *               event's person was taken)
 */
function ws_flow_task_event_person($context, $fallback, $usable)
{
    $payload = is_array($context['event_payload'] ?? null) ? $context['event_payload'] : array();
    $named = (((string) ($context['event'] ?? '') !== '') && is_numeric($payload['user_id'] ?? null)) ? (int) $payload['user_id'] : 0;

    if (($named > 0) && call_user_func($usable, array($named))) {
        return array('user_ids' => array($named), 'named' => true);
    }

    $kept = array_values(array_filter(array_unique(array_map('intval', (array) $fallback)), function ($id) use ($usable) {
        return ($id > 0) && call_user_func($usable, array($id));
    }));

    return array('user_ids' => $kept, 'named' => false);
}

/**
 * The settings of one box, as its kind keeps them; unknown keys are dropped.
 *
 * manual: subject ('' or a kind of record a run is about)
 * task:   title, description, assignees (up to 20 user ids) or assign (a
 *         rule of ws_flow_task_assign_valid(), 'creator' being whoever starts
 *         the run), fallback (up to 20 user ids, kept only for the rule
 *         'event_person': who gets the task when the event names nobody on
 *         the team), due_in ('' or 0-3650 days), priority, timeout ('' for
 *         none, else 1 to WS_FLOW_TIMEOUT_MAX hours: the box leaves on
 *         timeout when its task is still open by then), labels (label ids,
 *         ws_flow_task_labels_normalize())
 * condition: ws_flow_condition_normalize()
 * delay: ws_flow_delay_normalize()
 * start_flow: ws_flow_chain_normalize()
 * for_each, for_each_end: ws_flow_loop_normalize()
 * schedule, event, join: ws_flow_anchor_normalize()
 * a step: ws_step_config_normalize()
 *
 * @param string $kind
 * @param mixed  $config
 * @return array
 */
function ws_flow_config_normalize($kind, $config)
{
    $config = is_array($config) ? $config : array();

    switch ($kind) {
        case 'manual':
            $subject = strtolower(ws_flow_text($config['subject'] ?? ''));

            return array('subject' => substr((string) preg_replace('/[^a-z_]/', '', $subject), 0, 32));

        case 'task':
            $people = function ($value) {
                $ids = array();

                foreach ((is_array($value) ? $value : array()) as $user_id) {
                    if (is_numeric($user_id) && ((int) $user_id > 0)) {
                        $ids[(int) $user_id] = (int) $user_id;
                    }
                }

                return array_slice(array_values($ids), 0, 20);
            };
            $assign = ws_flow_line($config['assign'] ?? '', 40);
            $due_in = $config['due_in'] ?? '';
            $priority = ws_flow_text($config['priority'] ?? '');
            $timeout = $config['timeout'] ?? '';

            return array(
                'title'       => ws_flow_line($config['title'] ?? '', 200),
                'description' => ws_flow_lines($config['description'] ?? '', 8000),
                'assignees'   => $people($config['assignees'] ?? array()),
                'assign'      => $assign,
                'fallback'    => ($assign === 'event_person') ? $people($config['fallback'] ?? array()) : array(),
                'due_in'      => (is_bool($due_in) || !is_numeric($due_in)) ? '' : max(0, min(3650, (int) $due_in)),
                'priority'    => in_array($priority, array('low', 'normal', 'high', 'urgent'), true) ? $priority : 'normal',
                'timeout'     => (is_bool($timeout) || !is_numeric($timeout)) ? '' : max(1, min(defined('WS_FLOW_TIMEOUT_MAX') ? WS_FLOW_TIMEOUT_MAX : 720, (int) $timeout)),
                // A column of the home channel's board, 0 for its first "To do".
                'stage_id'    => (is_bool($config['stage_id'] ?? 0) || !is_numeric($config['stage_id'] ?? 0)) ? 0 : max(0, (int) ($config['stage_id'] ?? 0)),
                'labels'      => function_exists('ws_flow_task_labels_normalize') ? ws_flow_task_labels_normalize($config['labels'] ?? array()) : array(),
            );

        case 'web':
            return function_exists('ws_flow_web_normalize') ? ws_flow_web_normalize($config) : array();

        case 'condition':
            return function_exists('ws_flow_condition_normalize') ? ws_flow_condition_normalize($config) : array();

        case 'split':
            return function_exists('ws_flow_split_normalize') ? ws_flow_split_normalize($config) : array();

        case 'delay':
            return function_exists('ws_flow_delay_normalize') ? ws_flow_delay_normalize($config) : array();

        case 'set_variable':
            return function_exists('ws_flow_set_variable_normalize') ? ws_flow_set_variable_normalize($config) : array();

        case 'start_flow':
            return function_exists('ws_flow_chain_normalize') ? ws_flow_chain_normalize($config) : array();

        case 'constants':
            return function_exists('ws_flow_constants_normalize') ? ws_flow_constants_normalize($config) : array();

        case 'value':
            return function_exists('ws_flow_derived_normalize') ? ws_flow_derived_normalize($config) : array();

        case 'for_each':
        case 'for_each_end':
            return function_exists('ws_flow_loop_normalize') ? ws_flow_loop_normalize($kind, $config) : array();

        case 'schedule':
        case 'event':
        case 'join':
        case 'row':
        case 'no_order':
        case 'mention':
            return function_exists('ws_flow_anchor_normalize') ? ws_flow_anchor_normalize($kind, $config) : array();
    }

    if (!function_exists('ws_step_config_normalize')) {
        return array();
    }

    // A step box may try again on its own after a failure (flow_runs.php).
    $step = ws_step_config_normalize($kind, $config);

    return (function_exists('ws_step_kinds') && isset(ws_step_kinds()[$kind])) ? $step + ws_flow_retry_normalize($config) : $step;
}

/**
 * When a run tells the flow's owner that it ended, as a start box keeps it:
 * every run, only a run that failed, or never. Pure.
 *
 * @return string[]
 */
function ws_flow_tell_choices()
{
    return array('every', 'failures', 'never');
}

/**
 * A start box's tell choice; anything else is every run, as a run always
 * told before the choice existed. Pure.
 *
 * @param mixed $tell
 * @return string
 */
function ws_flow_tell_normalize($tell)
{
    return (is_string($tell) && in_array($tell, ws_flow_tell_choices(), true)) ? $tell : 'every';
}

/**
 * The tell choice of a graph: its start box's, every run without one. Pure.
 *
 * @param array $graph ws_flow_graph_normalize() graph
 * @return string
 */
function ws_flow_tell_of($graph)
{
    $kinds = ws_flow_kinds();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (is_array($node) && !empty($kinds[$node['kind'] ?? '']['trigger'])) {
            return ws_flow_tell_normalize($node['config']['tell'] ?? '');
        }
    }

    return 'every';
}

/**
 * A graph in its kept shape, from an array or its JSON: types cast, unknown
 * keys dropped, labels and frame names cut to 160 characters and note texts
 * to 2,000, places held within WS_FLOW_COORD_MAX. A note keeps its writer's
 * name (80 characters) and its day (Y-m-d or ''); a frame its folded flag. A start box keeps its tell choice
 * (ws_flow_tell_normalize()) unless it is every run. An arrow sent without an outcome leaves its
 * box on the box's first one (a start box on next, a task when it is done).
 * Nothing is refused here; ws_flow_graph_check() says what is wrong.
 *
 * @param array|string $graph
 * @return array v, nodes, edges, notes, frames, leave (ws_flow_leave_normalize()), variables (ws_flow_variables_normalize()), layout 'down' when top to bottom
 */
function ws_flow_graph_normalize($graph)
{
    if (is_string($graph)) {
        $graph = json_decode($graph, true);
    }

    if (!is_array($graph)) {
        return ws_flow_graph_empty();
    }

    $kinds = ws_flow_kinds();
    $out = ws_flow_graph_empty();
    $kind_of = array();

    foreach ((is_array($graph['nodes'] ?? null) ? $graph['nodes'] : array()) as $node) {
        if (!is_array($node)) {
            continue;
        }

        $id = ws_flow_token($node['id'] ?? '', 64);
        $kind = ws_flow_token($node['kind'] ?? '', 32);

        $out['nodes'][] = array(
            'id'     => $id,
            'kind'   => $kind,
            'label'  => ws_flow_line($node['label'] ?? '', 160),
            'x'      => ws_flow_coord($node['x'] ?? 0),
            'y'      => ws_flow_coord($node['y'] ?? 0),
            'config' => ws_flow_config_normalize($kind, $node['config'] ?? array()),
        );

        // A start box says when the run tells the flow's owner it ended
        // (ws_flow_run_tell_owner()). Every run is kept as no key, so a
        // graph written before the choice existed reads the same.
        $tell = !empty($kinds[$kind]['trigger']) ? ws_flow_tell_normalize($node['config']['tell'] ?? '') : 'every';

        if ($tell !== 'every') {
            $out['nodes'][count($out['nodes']) - 1]['config']['tell'] = $tell;
        }

        if (!isset($kind_of[$id])) {
            $kind_of[$id] = $kind;
        }
    }

    foreach ((is_array($graph['edges'] ?? null) ? $graph['edges'] : array()) as $edge) {
        if (!is_array($edge)) {
            continue;
        }

        $from = ws_flow_token($edge['from'] ?? '', 64);
        $on = ws_flow_token($edge['on'] ?? '', 32);

        if (($on === '') && isset($kind_of[$from], $kinds[$kind_of[$from]]) && !empty($kinds[$kind_of[$from]]['outcomes'])) {
            $on = $kinds[$kind_of[$from]]['outcomes'][0];
        }

        $out['edges'][] = array(
            'from' => $from,
            'to'   => ws_flow_token($edge['to'] ?? '', 64),
            'on'   => $on,
        );

        // A return arrow keeps how many times at most it leads back
        // (flow_returns.php); a count out of range is kept for the graph
        // check to name.
        $back = $edge['back'] ?? null;

        if (($back !== null) && ($back !== '') && ($back !== false)) {
            $out['edges'][count($out['edges']) - 1]['back'] = (is_int($back) || (is_string($back) && ctype_digit($back))) ? (int) $back : 0;
        }
    }

    foreach ((is_array($graph['notes'] ?? null) ? $graph['notes'] : array()) as $note) {
        if (!is_array($note)) {
            continue;
        }

        $out['notes'][] = array(
            'id'   => ws_flow_token($note['id'] ?? '', 64),
            'text' => ws_flow_lines($note['text'] ?? '', 2000),
            'x'    => ws_flow_coord($note['x'] ?? 0),
            'y'    => ws_flow_coord($note['y'] ?? 0),
            'w'    => ws_flow_coord($note['w'] ?? 0, 0),
            'h'    => ws_flow_coord($note['h'] ?? 0, 0),
            'by'   => ws_flow_line($note['by'] ?? '', 80),
            'day'  => ws_flow_day($note['day'] ?? ''),
        );
    }

    foreach ((is_array($graph['frames'] ?? null) ? $graph['frames'] : array()) as $frame) {
        if (!is_array($frame)) {
            continue;
        }

        $folded = $frame['folded'] ?? false;

        $out['frames'][] = array(
            'id'     => ws_flow_token($frame['id'] ?? '', 64),
            'name'   => ws_flow_line($frame['name'] ?? '', 160),
            'x'      => ws_flow_coord($frame['x'] ?? 0),
            'y'      => ws_flow_coord($frame['y'] ?? 0),
            'w'      => ws_flow_coord($frame['w'] ?? 0, 0),
            'h'      => ws_flow_coord($frame['h'] ?? 0, 0),
            'folded' => ($folded === true) || ($folded === 1) || ($folded === '1') || ($folded === 'true'),
        );
    }

    $out['leave'] = ws_flow_leave_normalize($graph['leave'] ?? array());
    $out['variables'] = ws_flow_variables_normalize($graph['variables'] ?? array());

    // Top to bottom (FX1) is the one other layout; left to right is kept as
    // no key, so a graph written before the choice existed reads the same.
    if (($graph['layout'] ?? '') === 'down') {
        $out['layout'] = 'down';
    }

    return $out;
}

/**
 * How many times at most an arrow leads back to a box before it: 0 for an
 * arrow that leads on (flow_returns.php). Pure.
 *
 * @param array $edge ws_flow_graph_normalize() arrow
 * @return int
 */
function ws_flow_edge_back($edge)
{
    $back = $edge['back'] ?? 0;

    return (is_int($back) && ($back > 0)) ? $back : 0;
}

/**
 * How a box is called where its id is a fair stand-in (comparing boxes, an
 * AI draft's own lines): its label, or its id when it has none. What people
 * read names boxes with ws_flow_box_names(), or ws_flow_box_kind_name() when
 * only the box is at hand.
 *
 * @param array $node
 * @return string
 */
function ws_flow_box_name($node)
{
    return ((string) $node['label'] !== '') ? (string) $node['label'] : (string) $node['id'];
}

/**
 * How a box is called where only the box is at hand and people read the
 * name: its title (ws_flow_box_raw_title()), else its kind's name, never its
 * id. Without the graph a title holding a value stays as written and
 * untitled boxes of one kind are not numbered; with the graph at hand
 * ws_flow_box_names() names them.
 *
 * @param array      $node
 * @param array|null $kinds ws_flow_kinds()
 * @return string
 */
function ws_flow_box_kind_name($node, $kinds = null)
{
    $title = ws_flow_box_raw_title($node);

    if ($title !== '') {
        return $title;
    }

    $kinds = $kinds ?? ws_flow_kinds();
    $kind = (string) ($node['kind'] ?? '');

    return (string) ($kinds[$kind]['label'] ?? (($kind !== '') ? $kind : (string) ($node['id'] ?? '')));
}

/**
 * How a box of a graph is called where people read it, the way the canvas
 * names it (ws_flow_box_names()). The names are worked out once per graph:
 * a run's steps read one by one share them.
 *
 * @param array $graph nodes of the graph
 * @param array $node  one of its boxes
 * @return string
 */
function ws_flow_graph_box_name($graph, $node)
{
    static $cache = array();

    $nodes = (array) ($graph['nodes'] ?? array());
    $key = md5(serialize($nodes));

    if (!isset($cache[$key])) {
        if (count($cache) >= 32) {
            $cache = array();
        }

        $cache[$key] = ws_flow_box_names($nodes);
    }

    return $cache[$key][(string) ($node['id'] ?? '')] ?? ws_flow_box_kind_name($node);
}

/**
 * The title a box is drawn with on the canvas before its values are named
 * (rawTitle() in workspace_flow.js): a task or approval box's task title,
 * else its label.
 *
 * @param array $node
 * @return string
 */
function ws_flow_box_raw_title($node)
{
    $kind = (string) ($node['kind'] ?? '');
    $title = in_array($kind, array('task', 'task_open', 'approval'), true) ? trim((string) ($node['config']['title'] ?? '')) : '';

    return ($title !== '') ? $title : trim((string) ($node['label'] ?? ''));
}

/**
 * How the problems of a flow name its boxes, the way the canvas names them
 * (nameOf() in workspace_flow.js): the title, each value in it as
 * "[Box › Value]"; a box without a title, or with a value no box gives, by
 * its kind's name, numbered "(1)", "(2)" in the graph's order when several
 * such boxes share a kind, so a problem never shows an internal id. Pure but
 * for a row start box's columns.
 *
 * @param array      $nodes boxes of a graph (a list, or keyed by id)
 * @param array|null $kinds ws_flow_kinds()
 * @return array node id => name
 */
function ws_flow_box_names($nodes, $kinds = null)
{
    $kinds = $kinds ?? ws_flow_kinds();
    $titles = array();
    $by_id = array();

    foreach ($nodes as $node) {
        $id = (string) ($node['id'] ?? '');

        if (!isset($by_id[$id])) {
            $by_id[$id] = $node;
            $titles[$id] = ws_flow_box_raw_title($node);
        }
    }

    // The name of a box giving a value inside a title: its own title when
    // that holds no value, else its kind's name.
    $giver = function ($node) use ($titles, $kinds) {
        $own = $titles[(string) $node['id']] ?? '';

        return (($own === '') || (strpos($own, '{{') !== false)) ? (string) ($kinds[(string) $node['kind']]['label'] ?? $node['kind']) : $own;
    };

    $names = array();
    $untitled = array();

    foreach ($by_id as $id => $node) {
        $title = $titles[$id];

        if (($title !== '') && (strpos($title, '{{') !== false)) {
            $title = defined('WS_STEP_VALUE_PATTERN') ? ws_flow_box_title_values($title, $by_id, $kinds, $giver) : '';
        }

        if ($title !== '') {
            $names[$id] = $title;
        } else {
            $untitled[(string) $node['kind']][] = $id;
        }
    }

    foreach ($untitled as $kind => $ids) {
        $label = (string) ($kinds[$kind]['label'] ?? $kind);

        foreach ($ids as $place => $id) {
            $names[$id] = (count($ids) > 1) ? $label . ' (' . ($place + 1) . ')' : $label;
        }
    }

    return $names;
}

/**
 * A title with its values named "[Box › Value]", '' when one of them is given
 * by no box of the flow (the canvas then draws the kind's name). Pure.
 *
 * @param string   $title
 * @param array    $by_id node id => box
 * @param array    $kinds ws_flow_kinds()
 * @param callable $giver box => the name the box giving a value goes by
 * @return string
 */
function ws_flow_box_title_values($title, $by_id, $kinds, $giver)
{
    $named = true;
    $out = preg_replace_callback(WS_STEP_VALUE_PATTERN, function ($match) use ($by_id, $kinds, $giver, &$named) {
        $box = ws_flow_value_giver($match[1], $by_id, $kinds);
        $label = ($box && function_exists('ws_flow_condition_field_label')) ? ws_flow_condition_field_label($box, (string) $match[2], $kinds) : '';

        if ($label === '') {
            $named = false;

            return '';
        }

        return '[' . $giver($box) . ' › ' . $label . ']';
    }, $title);

    return $named ? (string) $out : '';
}

/**
 * The box a value {{node.<id>.<field>}} is read from: the box of that id, or
 * the start box for {{trigger.<field>}} (an empty id); null for none.
 *
 * @param string $id
 * @param array  $nodes boxes of the graph
 * @param array  $kinds ws_flow_kinds()
 * @return array|null
 */
function ws_flow_value_giver($id, $nodes, $kinds)
{
    foreach ($nodes as $node) {
        if (((string) $id === '') ? !empty($kinds[(string) $node['kind']]['trigger']) : ((string) $node['id'] === (string) $id)) {
            return $node;
        }
    }

    return null;
}

/**
 * A value a box reads, named for a problem as the value picker's chip names
 * it: "Box › Value" (the box by ws_flow_box_names()); a value of a box the
 * flow does not have says so instead of the id; a field the box does not
 * give keeps its key.
 *
 * @param string     $box   the id of the box giving it, '' for what started the run
 * @param string     $field
 * @param array      $nodes boxes of the graph
 * @param array      $names ws_flow_box_names()
 * @param array|null $kinds ws_flow_kinds()
 * @return string
 */
function ws_flow_value_label($box, $field, $nodes, $names, $kinds = null)
{
    $kinds = $kinds ?? ws_flow_kinds();
    $node = ws_flow_value_giver($box, $nodes, $kinds);

    if (($node === null) || !isset($kinds[(string) $node['kind']])) {
        return lang('a value of a box that is not in the flow');
    }

    $label = function_exists('ws_flow_condition_field_label') ? ws_flow_condition_field_label($node, (string) $field, $kinds) : '';

    return ($names[(string) $node['id']] ?? ws_flow_box_name($node)) . ' › ' . (($label !== '') ? $label : (string) $field);
}

/**
 * One problem of a graph.
 *
 * @param string      $code
 * @param string|null $node the box it is about
 * @param int|null    $edge the place of the arrow it is about in edges
 * @param string      $text
 * @return array code, node, edge, text
 */
function ws_flow_problem($code, $node, $edge, $text, $warning = false)
{
    $problem = array('code' => $code, 'node' => $node, 'edge' => $edge, 'text' => $text);

    return $warning ? $problem + array('warning' => true) : $problem;
}

/**
 * The texts of a box a run fills {{node.<id>.<field>}} into: a step box's
 * texts and the address that takes numbers (ws_step_kinds()), a task box's title and description, the value a
 * condition box compares, a For each box's list and the value its End box
 * gathers. Pure.
 *
 * @param array $node ws_flow_graph_normalize() box
 * @return string[]
 */
function ws_flow_node_texts($node)
{
    $kind = (string) $node['kind'];

    // A condition on a value reads that one value; one on a task's label
    // the value naming the task.
    if ($kind === 'condition') {
        $rule = (array) ($node['config']['rule'] ?? array());
        $key = array('value' => 'ref', 'task_label' => 'task')[$rule['type'] ?? ''] ?? '';

        return (($key !== '') && is_string($rule[$key] ?? null) && ($rule[$key] !== '')) ? array($rule[$key]) : array();
    }

    // A derived value box reads its inputs.
    if ($kind === 'value') {
        return array_values(array_filter(array($node['config']['a'] ?? null, $node['config']['b'] ?? null, $node['config']['c'] ?? null), 'is_string'));
    }

    // A Set a variable box reads its value.
    if ($kind === 'set_variable') {
        return is_string($node['config']['value'] ?? null) ? array($node['config']['value']) : array();
    }

    // A delay box waiting until a date reads that date.
    if ($kind === 'delay') {
        return ((($node['config']['mode'] ?? '') === 'until') && is_string($node['config']['at'] ?? null)) ? array($node['config']['at']) : array();
    }

    // A loop's boxes read their list or the value they gather.
    if ($kind === 'for_each') {
        $keys = array(function_exists('ws_flow_loop_source_key') ? ws_flow_loop_source_key((array) $node['config']) : 'list');
    } elseif ($kind === 'for_each_end') {
        $keys = array('collect');
    } else {
        $info = function_exists('ws_step_kinds') ? (ws_step_kinds()[$kind] ?? array()) : array();
        $keys = ($kind === 'task') ? array('title', 'description') : array_merge($info['texts'] ?? array(), $info['urls'] ?? array());
    }

    $out = array();

    foreach ($keys as $key) {
        if (isset($node['config'][$key]) && is_string($node['config'][$key])) {
            $out[] = $node['config'][$key];
        }
    }

    return $out;
}

/**
 * The fields {{node.<id>.<field>}} reads of a box: text, outcome and status
 * of every box, and the values it declares (a step box's as it is set up:
 * ws_step_outputs()). Pure.
 *
 * @param array $node  ws_flow_graph_normalize() box
 * @param array $kinds ws_flow_kinds()
 * @return string[]
 */
function ws_flow_node_fields($node, $kinds)
{
    $kind = (string) $node['kind'];

    // A constants box gives its rows only: it never runs, so it has no
    // text, outcome or status.
    if ($kind === 'constants') {
        return function_exists('ws_flow_constants_outputs') ? array_column(ws_flow_constants_outputs($node['config']), 'key') : array();
    }

    if ($kind === 'value') {
        return array('value');
    }

    if (($kind === 'for_each') && function_exists('ws_flow_loop_outputs')) {
        $outputs = ws_flow_loop_outputs($node['config']);
    } else {
        $outputs = (!empty($kinds[$kind]['step']) && function_exists('ws_step_outputs')) ? ws_step_outputs($kind, $node['config']) : ($kinds[$kind]['outputs'] ?? array());
    }


    return array_merge(array('text', 'outcome', 'status'), array_column($outputs, 'key'));
}

/**
 * The type of a value {{node.<id>.<field>}} reads of a box (text, outcome
 * and status are texts), '' for one it does not give. Pure.
 *
 * @param array  $node  ws_flow_graph_normalize() box
 * @param string $field
 * @param array  $kinds ws_flow_kinds()
 * @return string number | text | ...
 */
function ws_flow_node_field_type($node, $field, $kinds)
{
    if (in_array($field, array('text', 'outcome', 'status'), true) && ($node['kind'] !== 'constants') && ($node['kind'] !== 'value')) {
        return 'text';
    }

    $kind = (string) $node['kind'];

    if ($kind === 'constants') {
        $outputs = function_exists('ws_flow_constants_outputs') ? ws_flow_constants_outputs($node['config']) : array();
    } elseif ($kind === 'value') {
        $outputs = function_exists('ws_flow_derived_outputs') ? ws_flow_derived_outputs($node['config']) : array();
    } elseif (!empty($kinds[$kind]['trigger'])) {
        $outputs = function_exists('ws_flow_trigger_outputs') ? ws_flow_trigger_outputs($kind, (array) $node['config']) : array();
    } elseif (($kind === 'for_each') && function_exists('ws_flow_loop_outputs')) {
        $outputs = ws_flow_loop_outputs($node['config']);
    } else {
        $outputs = (!empty($kinds[$kind]['step']) && function_exists('ws_step_outputs')) ? ws_step_outputs($kind, $node['config']) : ($kinds[$kind]['outputs'] ?? array());
    }

    foreach ($outputs as $output) {
        if ((string) ($output['key'] ?? '') === $field) {
            return (string) ($output['type'] ?? 'text');
        }
    }

    return '';
}

/**
 * The fields {{trigger.<field>}} reads of a flow: those its start box
 * declares (ws_flow_trigger_outputs()), none without one. Pure.
 *
 * @param array $nodes ws_flow_graph_normalize() boxes
 * @param array $kinds ws_flow_kinds()
 * @return string[]
 */
function ws_flow_trigger_fields($nodes, $kinds)
{
    foreach ($nodes as $node) {
        if (!empty($kinds[(string) $node['kind']]['trigger'])) {
            return function_exists('ws_flow_trigger_outputs') ? array_column(ws_flow_trigger_outputs((string) $node['kind'], (array) $node['config']), 'key') : array();
        }
    }

    return array();
}

/**
 * The boxes that have surely run, done, whenever a box runs, by box: its own
 * and those every arrow into it brings (a box runs after one arrow in was
 * taken, the box it leaves done), and the boxes before it an arrow that is
 * always taken leads into from such a box. The walk (ws_flow_walk()) waits
 * for every box before a box to settle and skips a box behind a failure, so
 * a box before it with such an arrow in has run, done. A box on a loop is
 * left out. Pure.
 *
 * @param array $next   node id => ids an arrow leads into
 * @param array $always node id => id => true: an arrow taken whenever its box is done
 * @return array node id => node id => true
 */
function ws_flow_sure_before($next, $always)
{
    $into = array_fill_keys(array_keys($next), array());

    foreach ($next as $from => $tos) {
        foreach ($tos as $to) {
            $into[$to][] = $from;
        }
    }

    // The boxes in an order of their arrows (Kahn).
    $left = array_map('count', $into);
    $queue = array_keys(array_filter($left, function ($count) {
        return $count === 0;
    }));
    $order = array();

    while (!empty($queue)) {
        $id = array_shift($queue);
        $order[] = $id;

        foreach ($next[$id] as $to) {
            if (--$left[$to] === 0) {
                $queue[] = $to;
            }
        }
    }

    $sure = array();

    foreach ($order as $id) {
        $before = ws_flow_boxes_before($into, $id);
        $set = null;

        foreach ($into[$id] as $from) {
            $set = ($set === null) ? $sure[$from] : array_intersect_key($set, $sure[$from]);
        }

        $set = (array) $set + array($id => true);

        do {
            $grew = false;

            foreach ($before as $other => $unused) {
                if (isset($set[$other])) {
                    continue;
                }

                foreach ($into[$other] as $from) {
                    if (isset($set[$from]) && !empty($always[$from][$other])) {
                        $set += $sure[$other];
                        $grew = true;
                        break;
                    }
                }
            }
        } while ($grew);

        $sure[$id] = $set;
    }

    return $sure;
}

/**
 * The boxes some arrows lead from to a box: those before it. Pure.
 *
 * @param array  $into node id => ids an arrow comes from
 * @param string $id
 * @return array node id => true
 */
function ws_flow_boxes_before($into, $id)
{
    $before = array();
    $queue = array($id);

    while (!empty($queue)) {
        foreach ($into[array_shift($queue)] ?? array() as $from) {
            if (!isset($before[$from])) {
                $before[$from] = true;
                $queue[] = $from;
            }
        }
    }

    return $before;
}

/**
 * Whether a flow starts when somebody joins a channel: a join start box is
 * in its graph. Its post boxes may then write in the channel joined, as a
 * scheduled action on a join may. Pure.
 *
 * @param array $graph
 * @return bool
 */
function ws_flow_starts_on_join($graph)
{
    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if ((string) ($node['kind'] ?? '') === 'join') {
            return true;
        }
    }

    return false;
}

/**
 * What stops a graph from being published, in the order a reader fixes it:
 * too_many, bad_id, duplicate_id, unknown_kind, bad_config, no_trigger,
 * two_triggers, bad_edge, arrow_into_trigger, bad_outcome, duplicate_edge,
 * cycle (a loop with no arrow that leads back on it), unreachable, bad_loop
 * (ws_flow_loop_problems()), bad_return (ws_flow_return_problems()), bad_reference (a
 * {{node.<id>.<field>}} of a box that is not there, not before the reader,
 * or a field the box does not give).
 * A reference to a box that may not have run when the reader runs (a branch
 * of a condition, a step's done) is a warning, skippable_reference with
 * warning true, which does not stop publishing: the value is then empty;
 * so are loop_size and loop_effects, a loop whose items can pass the run's box
 * limit or what the loops of a run may open.
 * Notes are never checked. A kind of record a start box names is checked by
 * ws_flow_problems(), which knows the site's records.
 *
 * @param array|string $graph
 * @return array[] code, node, edge, text, warning on a warning (none for a graph that may be published)
 */
function ws_flow_graph_check($graph)
{
    $graph = ws_flow_graph_normalize($graph);
    $kinds = ws_flow_kinds();
    $problems = array();

    if (count($graph['nodes']) > WS_FLOW_MAX_NODES) {
        $problems[] = ws_flow_problem('too_many', null, null, lang(array('string' => 'A flow can hold at most {var:1} boxes.', 'vars' => WS_FLOW_MAX_NODES)));
    }

    if (count($graph['notes']) > WS_FLOW_MAX_NOTES) {
        $problems[] = ws_flow_problem('too_many', null, null, lang(array('string' => 'A flow can hold at most {var:1} notes.', 'vars' => WS_FLOW_MAX_NOTES)));
    }

    if (count($graph['frames']) > WS_FLOW_MAX_FRAMES) {
        $problems[] = ws_flow_problem('too_many', null, null, lang(array('string' => 'A flow can hold at most {var:1} frames.', 'vars' => WS_FLOW_MAX_FRAMES)));
    }

    if (count($graph['leave']) > WS_FLOW_MAX_LEAVE) {
        $problems[] = ws_flow_problem('too_many', null, null, lang(array('string' => 'A flow can hold at most {var:1} rules for leaving it.', 'vars' => WS_FLOW_MAX_LEAVE)));
    }

    // The boxes, by id; a second box with an id already taken is not one an
    // arrow can reach.
    $nodes = array();
    $triggers = array();
    $joined = ws_flow_starts_on_join($graph);
    $names = ws_flow_box_names($graph['nodes'], $kinds);

    foreach ($graph['nodes'] as $node) {
        $id = $node['id'];
        $name = $names[(string) $id] ?? ws_flow_box_name($node);

        if (!ws_flow_node_id_valid($id)) {
            $problems[] = ws_flow_problem('bad_id', ($id !== '') ? $id : null, null, lang(array('string' => 'The box {var:1} needs an id of small letters, digits and _ that starts with a letter, at most 32 characters.', 'vars' => ($name !== '') ? $name : '?')));
        }

        if (isset($nodes[$id])) {
            $problems[] = ws_flow_problem('duplicate_id', $id, null, lang(array('string' => 'Two boxes have the id {var:1}.', 'vars' => $id)));
            continue;
        }

        $nodes[$id] = $node;

        if (!isset($kinds[$node['kind']])) {
            $problems[] = ws_flow_problem('unknown_kind', $id, null, lang(array('string' => 'The box {var:1} is of a kind the flow does not know ({var:2}).', 'vars' => array($name, $node['kind']))));
            continue;
        }

        if ($kinds[$node['kind']]['trigger']) {
            $triggers[] = $id;
        }

        if ($node['kind'] === 'task') {
            $config = $node['config'];

            if ($config['title'] === '') {
                $problems[] = ws_flow_problem('bad_config', $id, null, lang(array('string' => 'The task box “{var:1}” needs a title.', 'vars' => $name)));
            }

            if (($config['assign'] !== '') && !empty($config['assignees'])) {
                $problems[] = ws_flow_problem('bad_config', $id, null, lang(array('string' => 'The task box {var:1} names both people and a rule for whom it goes to; keep one of the two.', 'vars' => $name)));
            } elseif (($config['assign'] !== '') && !ws_flow_task_assign_valid($config['assign'])) {
                $problems[] = ws_flow_problem('bad_config', $id, null, lang(array('string' => 'The task box {var:1} has a rule for whom it goes to that the flow does not know.', 'vars' => $name)));
            } elseif (($config['assign'] === 'event_person') && empty($config['fallback'])) {
                $problems[] = ws_flow_problem('bad_config', $id, null, lang(array('string' => 'The task box {var:1} goes to the person the event names: choose who gets it when the event names nobody on the team.', 'vars' => $name)));
            }

            if (function_exists('ws_flow_timeout_problems')) {
                foreach (ws_flow_timeout_problems($config, $name, ws_flow_outcome_routed($graph, $id, 'timeout', false)) as $text) {
                    $problems[] = ws_flow_problem('bad_config', $id, null, $text);
                }
            }
        }

        if ($kinds[$node['kind']]['step']) {
            // An assistant's job names the field a sentence is about, so
            // "Go to the box" opens the tab holding it.
            $fields = (($node['kind'] === 'assist') && function_exists('ws_step_assist_problem_list')) ? array_flip(ws_step_assist_problem_list($node['config'], $name)) : array();

            foreach (array_merge(ws_step_config_problems($node['kind'], $node['config'], $name, $joined), ws_flow_retry_problems($node['config'], $name), ws_flow_hours_problems($node['config'], $name)) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text) + (isset($fields[$text]) ? array('field' => $fields[$text]) : array());
            }
        }

        // Only the records new since the last run need runs that start at a
        // time, whose start moments make the window (flow_records.php).
        // An e-mail box draws the records of a records box of the flow.
        if (($node['kind'] === 'email') && function_exists('ws_flow_mail_records_box_problems')) {
            foreach (ws_flow_mail_records_box_problems($node['config'], $name, $graph, (string) $id) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }

        if (($node['kind'] === 'list_records') && function_exists('ws_flow_records_time_problems')) {
            foreach (ws_flow_records_time_problems($node['config'], $name, ws_flow_records_starts_at_time($graph)) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }

        if (in_array($node['kind'], array('schedule', 'event', 'join', 'row', 'no_order', 'mention'), true)) {
            foreach (ws_flow_anchor_problems($node['kind'], $node['config'], $name) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }

        if ($node['kind'] === 'condition') {
            foreach (ws_flow_condition_problems($node['config'], $name) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }

        if ($node['kind'] === 'split') {
            foreach (ws_flow_split_problems($node['config'], $name) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }

        if ($node['kind'] === 'delay') {
            foreach (ws_flow_delay_problems($node['config'], $name) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }

            foreach (ws_flow_delay_warnings($node['config'], $name, time()) as $text) {
                $problems[] = ws_flow_problem('far_date', $id, null, $text, true);
            }
        }

        if ($node['kind'] === 'constants') {
            foreach (ws_flow_constants_problems($node['config'], $name) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }

        if ($node['kind'] === 'value') {
            foreach (ws_flow_derived_problems($node['config'], $name) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }

        if ($node['kind'] === 'set_variable') {
            foreach (ws_flow_set_variable_problems($node['config'], $name, $graph['variables']) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }

        if ($node['kind'] === 'start_flow') {
            foreach (ws_flow_chain_problems($node['config'], $name) as $text) {
                $problems[] = ws_flow_problem('bad_config', $id, null, $text);
            }
        }
    }

    foreach ((function_exists('ws_flow_derived_loops') ? ws_flow_derived_loops($nodes) : array()) as $id) {
        $problems[] = ws_flow_problem('bad_config', $id, null, lang(array('string' => 'The box {var:1} reads its own value, through other value boxes: it cannot be worked out.', 'vars' => $names[(string) $id])));
    }

    if (empty($triggers)) {
        $problems[] = ws_flow_problem('no_trigger', null, null, lang('The flow has no box that starts it.'));
    }

    foreach (array_slice($triggers, 1) as $id) {
        $problems[] = ws_flow_problem('two_triggers', $id, null, lang(array('string' => 'A flow is started by one box; {var:1} is a second one.', 'vars' => $names[(string) $id])));
    }

    // The arrows. One that joins two boxes that are there counts for the
    // order of the boxes even when its outcome is wrong, so a loop is still
    // found; one that is there twice counts once.
    $next = array_fill_keys(array_keys($nodes), array());
    $into = array_fill_keys(array_keys($nodes), 0);
    $seen = array();
    $always = array();

    foreach ($graph['edges'] as $index => $edge) {
        $from = $edge['from'];
        $to = $edge['to'];

        if (!isset($nodes[$from]) || !isset($nodes[$to])) {
            $problems[] = ws_flow_problem('bad_edge', isset($nodes[$from]) ? $from : null, $index, lang('An arrow joins a box that is not there.'));
            continue;
        }

        if ($from === $to) {
            $problems[] = ws_flow_problem('bad_edge', $from, $index, lang(array('string' => 'An arrow joins the box {var:1} to itself.', 'vars' => $names[(string) $from])));
            continue;
        }

        // A value box gives values through threads only: no arrow leads into
        // it (one leaving it has no outcome to leave on).
        if (!empty($kinds[$nodes[$to]['kind']]['pure'])) {
            $problems[] = ws_flow_problem('bad_edge', $to, $index, lang(array('string' => 'No arrow may lead into the box {var:1}: it gives its values to the boxes that read them.', 'vars' => $names[(string) $to])));
        }

        if (in_array($to, $triggers, true)) {
            $problems[] = ws_flow_problem('arrow_into_trigger', $to, $index, lang(array('string' => 'No arrow may lead into the box that starts the flow ({var:1}).', 'vars' => $names[(string) $to])));
        }

        $kind = $nodes[$from]['kind'];

        if (isset($kinds[$kind]) && !in_array($edge['on'], ws_flow_node_arrow_outcomes($kinds[$kind], $nodes[$from]), true)) {
            $problems[] = ws_flow_problem('bad_outcome', $from, $index, lang(array('string' => 'An arrow leaves the box {var:1} on {var:2}, which is not one of its outcomes.', 'vars' => array($names[(string) $from], ws_flow_outcome_said($nodes[$from], $edge['on'])))));
        }

        $key = $from . "\n" . $to . "\n" . $edge['on'];

        if (isset($seen[$key])) {
            $problems[] = ws_flow_problem('duplicate_edge', $from, $index, lang(array('string' => 'Two arrows join {var:1} to {var:2} on the same outcome.', 'vars' => array($names[(string) $from], $names[(string) $to]))));
            continue;
        }

        $seen[$key] = true;

        // A return arrow orders no box: its boxes run again at the next
        // pass (ws_flow_return_problems()).
        if (isset($edge['back'])) {
            continue;
        }

        // Taken whenever its box is done: on always, or on the one outcome
        // the box has.
        $outcomes = (array) ($kinds[$kind]['outcomes'] ?? array());

        if (($edge['on'] === 'always') || ((count($outcomes) === 1) && ($edge['on'] === $outcomes[0]))) {
            $always[$from][$to] = true;
        }

        if (!in_array($to, $next[$from], true)) {
            $next[$from][] = $to;
            $into[$to]++;
        }
    }

    // Loops (Kahn): the boxes no order can place. Of those, the ones that
    // only follow a loop are taken away again from the other end, so the
    // boxes named are the ones on it.
    $left = $into;
    $queue = array_keys(array_filter($left, function ($count) {
        return $count === 0;
    }));

    while (!empty($queue)) {
        $id = array_shift($queue);
        unset($left[$id]);

        foreach ($next[$id] as $to) {
            if (isset($left[$to]) && (--$left[$to] === 0)) {
                $queue[] = $to;
            }
        }
    }

    do {
        $pruned = false;

        foreach (array_keys($left) as $id) {
            if (empty(array_intersect($next[$id], array_keys($left)))) {
                unset($left[$id]);
                $pruned = true;
            }
        }
    } while ($pruned);

    foreach (array_keys($left) as $id) {
        $problems[] = ws_flow_problem('cycle', (string) $id, null, lang(array('string' => 'The box {var:1} is in a loop: the arrows lead back to it.', 'vars' => $names[(string) $id])));
    }

    // Boxes no arrow from the start leads to, while there is one start.
    if (count($triggers) === 1) {
        $reached = array($triggers[0] => true);
        $queue = array($triggers[0]);

        while (!empty($queue)) {
            foreach ($next[array_shift($queue)] as $to) {
                if (!isset($reached[$to])) {
                    $reached[$to] = true;
                    $queue[] = $to;
                }
            }
        }

        foreach ($nodes as $id => $node) {
            if (!isset($reached[$id]) && isset($kinds[$node['kind']]) && empty($kinds[$node['kind']]['pure'])) {
                $problems[] = ws_flow_problem('unreachable', (string) $id, null, lang(array('string' => 'No arrow from the start leads to the box {var:1}.', 'vars' => $names[(string) $id])));
            }
        }
    }

    // The loops: their End boxes, bodies and the arrows in and out of them.
    if (function_exists('ws_flow_loop_problems')) {
        $problems = array_merge($problems, ws_flow_loop_problems($graph, $nodes, $names));
    }

    // The variables it declares, and the boxes reading one it does not.
    $problems = array_merge($problems, ws_flow_variable_problems($graph['variables']), ws_flow_variable_reference_problems($nodes, $graph['variables'], $names));

    // The arrows that lead back and the boxes they run again.
    if (function_exists('ws_flow_return_problems')) {
        $problems = array_merge($problems, ws_flow_return_problems($graph, $nodes, $names));
    }

    return array_merge($problems, ws_flow_reference_problems($nodes, $kinds, $next, $always, $names));
}

/**
 * The {{node.<id>.<field>}} of each box's texts: bad_reference for a box the
 * flow does not have, one not before the reader, a field that box does not
 * give; a warning for a box that may not have run when the reader runs
 * (ws_flow_sure_before()), unless each place reading it writes a fallback.
 * Once per reference and box. Pure.
 *
 * @param array $nodes  node id => box
 * @param array $kinds  ws_flow_kinds()
 * @param array $next   node id => ids an arrow leads into
 * @param array $always node id => id => true (ws_flow_sure_before())
 * @param array|null $names ws_flow_box_names()
 * @return array[] ws_flow_problem()
 */
function ws_flow_reference_problems($nodes, $kinds, $next, $always, $names = null)
{
    $names = $names ?? ws_flow_box_names($nodes, $kinds);
    $problems = array();
    $into = array_fill_keys(array_keys($nodes), array());
    $sure = null;

    foreach ($next as $from => $tos) {
        foreach ($tos as $to) {
            $into[$to][] = $from;
        }
    }

    foreach ($nodes as $id => $node) {
        if (!isset($kinds[$node['kind']])) {
            continue;
        }

        $refs = array();
        $trigger_refs = array();

        // A reference is named without its fallback; it is "bare" when
        // one of its places in the texts writes no fallback.
        $bare = array();

        foreach (ws_flow_node_texts($node) as $text) {
            if (!preg_match_all(WS_STEP_VALUE_PATTERN, $text, $found, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($found as $match) {
                $ref = ws_step_value_token($match[1], $match[2]);

                if ($match[1] === '') {
                    $trigger_refs[$ref] = $match[2];
                    continue;
                }

                $refs[$ref] = array($match[1], $match[2]);

                if (ws_step_value_fallback($match) === '') {
                    $bare[$ref] = true;
                }
            }
        }

        if (empty($refs) && empty($trigger_refs)) {
            continue;
        }

        $name = $names[(string) $id] ?? ws_flow_box_name($node);
        $value = function ($box, $field) use ($nodes, $names, $kinds) {
            return ws_flow_value_label($box, $field, $nodes, $names, $kinds);
        };

        // An address takes numbers only (decision #3410): a value of any
        // other type there is refused, as one no box gives.
        foreach ((function_exists('ws_step_kinds') ? (ws_step_kinds()[$node['kind']]['urls'] ?? array()) : array()) as $key) {
            $url = (string) ($node['config'][$key] ?? '');

            if ((strpos($url, '{{') === false) || !preg_match_all(WS_STEP_VALUE_PATTERN, $url, $found, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($found as $match) {
                $box = ($match[1] !== '') ? ($nodes[$match[1]] ?? null) : null;

                foreach (($match[1] === '') ? $nodes : array() as $start) {
                    if (!empty($kinds[(string) $start['kind']]['trigger'])) {
                        $box = $start;
                        break;
                    }
                }
                $type = $box ? ws_flow_node_field_type($box, $match[2], $kinds) : '';

                if (($type !== '') && ($type !== 'number')) {
                    $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} puts {var:2} into its address, which takes only a number.', 'vars' => array($name, $value($match[1], $match[2])))));
                }

                $fallback = ws_step_value_fallback($match);

                if (($fallback !== '') && !preg_match('/^[0-9]+$/', $fallback)) {
                    $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} writes "{var:2}" into its address when {var:3} is empty; the address takes only a whole number.', 'vars' => array($name, $fallback, $value($match[1], $match[2])))));
                }
            }
        }

        // What started the run gives the values its start box declares; a
        // flow without one has its own problem (no_trigger).
        if (!empty($trigger_refs)) {
            $trigger_fields = ws_flow_trigger_fields($nodes, $kinds);
            $start = ws_flow_value_giver('', $nodes, $kinds);
            $start_name = $start ? $names[(string) $start['id']] : '?';

            foreach ($trigger_refs as $ref => $field) {
                if (!in_array($field, $trigger_fields, true)) {
                    $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads the value {var:2}, but {var:3}, which starts the flow, gives no value {var:2}.', 'vars' => array($name, $field, $start_name))));
                }
            }
        }
        // A value box has no place among the arrows: what it reads is
        // checked at the boxes that read it.
        $pure_reader = !empty($kinds[$node['kind']]['pure']);
        $before = $pure_reader ? array() : ws_flow_boxes_before($into, (string) $id);

        foreach ($refs as $ref => $parts) {
            list($box, $field) = $parts;
            $other = $nodes[$box] ?? null;

            if (($other === null) || !isset($kinds[$other['kind']])) {
                $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads a value of a box that is not in the flow.', 'vars' => $name)));
            } elseif (!$pure_reader && !isset($before[$box]) && empty($kinds[$other['kind']]['pure'])) {
                $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads {var:2}, but the box {var:3} does not come before it.', 'vars' => array($name, $value($box, $field), $names[(string) $box]))));
            } elseif (!in_array($field, ws_flow_node_fields($other, $kinds), true)) {
                $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads {var:2}, but the box {var:3} gives no value {var:4}.', 'vars' => array($name, $value($box, $field), $names[(string) $box], $field))));
            } elseif (!$pure_reader && empty($kinds[$other['kind']]['pure']) && isset($bare[$ref])) {
                // A reference with a fallback at each of its places has
                // words for the empty value: no warning then.
                $sure = $sure ?? ws_flow_sure_before($next, $always);

                if (isset($sure[$id]) && !isset($sure[$id][$box])) {
                    $problems[] = ws_flow_problem('skippable_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads {var:2}, but the box {var:3} may not run before it; the value is then empty.', 'vars' => array($name, $value($box, $field), $names[(string) $box]))), true);
                }
            }
        }

        // A derived value is worked out when its reader runs, from the boxes
        // it reads: those must come before the reader as if it read them.
        $sources = ($pure_reader || !function_exists('ws_flow_derived_sources')) ? array() : ws_flow_derived_sources($nodes, array_unique(array_column($refs, 0)));

        foreach ($sources as $box => $via) {
            $other = $nodes[$box];

            if (!isset($kinds[$other['kind']]) || !empty($kinds[$other['kind']]['pure']) || !empty($kinds[$other['kind']]['trigger'])) {
                continue;
            }

            if (!isset($before[$box])) {
                $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads the value box {var:2}, which reads the box {var:3}; that box does not come before {var:1}.', 'vars' => array($name, $names[(string) $via], $names[(string) $box]))));
                continue;
            }

            $sure = $sure ?? ws_flow_sure_before($next, $always);

            if (isset($sure[$id]) && !isset($sure[$id][$box])) {
                $problems[] = ws_flow_problem('skippable_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads the value box {var:2}, which reads the box {var:3}; that box may not run before {var:1}, and its values are then empty.', 'vars' => array($name, $names[(string) $via], $names[(string) $box]))), true);
            }
        }
    }

    return $problems;
}

/**
 * What a graph may be published with but a reader should know: references
 * to a box that may not run before the box reading it, loops whose items can
 * pass the run's box limit, a start on a record that is in the Recycle
 * Bin (ws_flow_start_gone_problems()), a start this site never raises
 * (ws_flow_start_off_warnings()), an assistant's box whose texts may wait
 * for a person (content_rules.php), and a box that writes the answer of an
 * assistant where people outside the team may read it (flow_unread_answers.php).
 *
 * @param array|string $graph
 * @return array[] code, node, edge, text, warning
 */
function ws_flow_warnings($graph)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $warnings = array_values(array_filter(ws_flow_graph_check($graph), function ($problem) {
        return !empty($problem['warning']);
    }));

    return array_merge($warnings, ws_flow_start_gone_problems(ws_flow_graph_normalize($graph), true), ws_flow_start_off_warnings(ws_flow_graph_normalize($graph)), ws_content_rules_flow_warnings(ws_flow_graph_normalize($graph)),
        ws_step_only_values_warnings(ws_flow_graph_normalize($graph)), ws_flow_unread_warnings(ws_flow_graph_normalize($graph)));
}

/* ---------------------------------------------------------------------------
   The store
   --------------------------------------------------------------------------- */

/**
 * What stops a graph from being published, the site's own records included:
 * ws_flow_graph_check() without its warnings (ws_flow_warnings()), a
 * start box about a kind of record the
 * Workspace does not know (ws_scheduled_record_types()), and one that starts
 * on a record that was deleted (ws_flow_start_gone_problems()).
 *
 * @param array|string $graph
 * @return array[] code, node, edge, text
 */
function ws_flow_problems($graph)
{
    $graph = ws_flow_graph_normalize($graph);
    $problems = array_values(array_filter(ws_flow_graph_check($graph), function ($problem) {
        return empty($problem['warning']);
    }));
    $types = function_exists('ws_scheduled_record_types') ? ws_scheduled_record_types() : array();
    $problems = array_merge($problems, ws_flow_leave_problems($graph), ws_flow_start_gone_problems($graph));

    foreach ($graph['nodes'] as $node) {
        if (($node['kind'] === 'manual') && ($node['config']['subject'] !== '') && !isset($types[$node['config']['subject']])) {
            $problems[] = ws_flow_problem('bad_config', ($node['id'] !== '') ? $node['id'] : null, null, lang(array('string' => 'The start box {var:1} is about a kind of record the Workspace does not know ({var:2}).', 'vars' => array(ws_flow_box_names($graph['nodes'])[(string) $node['id']] ?? ws_flow_box_name($node), $node['config']['subject']))));
        }
    }

    return $problems;
}

/**
 * One flow row.
 *
 * @param int $id
 * @return array|null
 */
function ws_flow($id)
{
    if (!ws_flows_ready() || ((int) $id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_flows WHERE id = '" . (int) $id . "'");

    return is_array($row) ? $row : null;
}

/**
 * One published version of a flow.
 *
 * @param int $version_id
 * @return array|null
 */
function ws_flow_version($version_id)
{
    if (!ws_flows_ready() || ((int) $version_id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_flow_versions WHERE id = '" . (int) $version_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * What the person may do with a flow (ws_flow_access_level() decides from
 * what is gathered here):
 *   edit  its owner, staff in the team (ws_can_schedule()); a colleague on
 *         the staff it is shared with at edit, who changes the draft but
 *         does not publish it (ws_flow_publish_check()); running it too
 *   run   a live flow whose home channel (public or private) they read; a
 *         person it is shared with at run, or at edit while not on the staff
 *   view  a person it is shared with at view; a channel share in a channel
 *         they read
 *   ''    nothing: somebody else's flow that reaches them in none of these
 *         ways, however high their role, every deleted flow and, for
 *         everybody but the Site keeper, a duty of its own
 *
 * @param array      $viewer
 * @param array|null $flow
 * @return string edit | run | view | ''
 */
function ws_flow_access($viewer, $flow)
{
    if (!is_array($flow) || empty($viewer['member']) || ((string) $flow['status'] === 'binned')) {
        return '';
    }

    // The Site keeper's duties are read and changed on its own screen alone:
    // here an edit would go around what the keeper was allowed.
    if (pg_user_id_is_keeper($flow['owner_id'])) {
        return pg_user_id_is_keeper($viewer['id']) ? 'edit' : '';
    }

    // A flow kept in a channel is told where the channel is.
    if (isset($viewer['answers_in']) && ((int) $flow['channel_id'] > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

        if (!ws_answer_tells_of($viewer, (int) $flow['channel_id'])) {
            return '';
        }
    }

    $owner = ((int) $flow['owner_id'] === (int) $viewer['id']);
    $staff = ws_can_schedule($viewer);

    // Staff, and a role-3 member, edit their own (flow_member.php).
    if ($owner && ($staff || ws_flow_member($viewer))) {
        return 'edit';
    }

    $home = false;

    // A public or private home channel the person reads, asked once a
    // request per channel: a list asks it for every flow or run.
    if (((string) $flow['status'] === 'live') && ((int) $flow['channel_id'] > 0)) {
        $home = ws_flow_channel_readable($viewer, (int) $flow['channel_id']);
    }

    // Read only for a flow with an id: ws_flows_nav_visible() asks about a
    // home channel alone.
    $reach = ((int) ($flow['id'] ?? 0) > 0) ? ws_flow_share_reach($viewer, $flow) : array('person' => '', 'channel' => false);

    return ws_flow_access_level(array(
        'owner'     => $owner,
        'staff'     => $staff,
        'status'    => (string) $flow['status'],
        'home'      => $home,
        'person'    => $reach['person'],
        'channel'   => $reach['channel'],
        'converted' => $staff && ws_flow_converted((int) ($flow['id'] ?? 0)),
    ));
}

/**
 * A flow the person may reach at least as far as asked.
 *
 * @param array  $viewer
 * @param int    $id
 * @param string $need view | run | edit
 * @return array|null the row, with access
 */
function ws_flow_for($viewer, $id, $need = 'view')
{
    $flow = ws_flow($id);
    $access = ws_flow_access($viewer, $flow);

    if (($access === '') || (ws_flow_access_rank($access) < ws_flow_access_rank($need))) {
        return null;
    }

    $flow['access'] = $access;

    return $flow;
}

/**
 * The flows the person reaches, the latest changed first: their own, the
 * live flows of others whose home channel they read, and the flows shared
 * with them or in a channel they read. Drafts are not read, except to find
 * the start of a flow never published when the list is narrowed by it.
 *
 * @param array  $viewer
 * @param string $scope   all | mine | shared
 * @param array  $filters ws_flows_list_where() keys, and start (ws_flow_start_kind())
 * @param bool $cut by reference: there are more than were returned
 * @return array[] rows without draft, each with access
 */
function ws_flows_list($viewer, $scope = 'all', $filters = array(), &$cut = false)
{
    $cut = false;

    if (!ws_flows_ready() || empty($viewer['member'])) {
        return array();
    }

    // A flow shared in any channel is read, and ws_flow_access() keeps the
    // ones whose channel the person reads.
    $shared = ws_flow_shares_ready()
        ? " OR id IN (SELECT flow_id FROM ws_flow_shares
            WHERE (target_type = 'user' AND target_id = '" . (int) $viewer['id'] . "') OR target_type = 'channel')"
        : '';

    $rows = (array) db_items("SELECT id, owner_id, channel_id, name, status, draft_rev, version_id, updated_by, created_at, updated_at, binned_at
        FROM ws_flows
        WHERE status <> 'binned' AND (owner_id = '" . (int) $viewer['id'] . "' OR (status = 'live' AND channel_id > 0)" . $shared . ")" . ws_flows_list_where($filters) . "
        ORDER BY updated_at DESC, id DESC
        LIMIT 1001");
    $cut = (count($rows) > 1000);
    $rows = array_slice($rows, 0, 1000);

    ws_flow_share_rows_prime(array_map(function ($row) {
        return (int) $row['id'];
    }, $rows));

    $out = array();

    foreach ($rows as $row) {
        $mine = ((int) $row['owner_id'] === (int) $viewer['id']);

        if ((($scope === 'mine') && !$mine) || (($scope === 'shared') && $mine)) {
            continue;
        }

        $access = ws_flow_access($viewer, $row);

        if ($access !== '') {
            $row['access'] = $access;
            $out[] = $row;
        }
    }

    $start = (string) ($filters['start'] ?? '');

    if (($start !== '') && !empty($out)) {
        $kinds = ws_flows_start_kinds($out);
        $out = array_values(array_filter($out, function ($row) use ($kinds, $start) {
            return ($kinds[(int) $row['id']] ?? '') === $start;
        }));
    }

    return $out;
}

/**
 * The conditions a narrowed flow list adds to its query, each led by AND:
 * status (draft, live or paused), channel_id (the home channel) and
 * updated_since (unix time, changed at or after it). A value outside them
 * adds nothing; the API refuses it before.
 *
 * @param array $filters
 * @return string
 */
function ws_flows_list_where($filters)
{
    $sql = '';
    $status = (string) ($filters['status'] ?? '');

    // Only the three literals reach the query.
    if (in_array($status, array('draft', 'live', 'paused'), true)) {
        $sql .= " AND status = '" . $status . "'";
    }

    if ((int) ($filters['channel_id'] ?? 0) > 0) {
        $sql .= " AND channel_id = '" . (int) $filters['channel_id'] . "'";
    }

    if ((int) ($filters['updated_since'] ?? 0) > 0) {
        $sql .= " AND updated_at >= '" . (int) $filters['updated_since'] . "'";
    }

    return $sql;
}

/**
 * A staff member's flow list with the converted flows added: a flow made
 * of a scheduled action is owned by whoever made the action and has no
 * home channel (workspace-flows-converted-anchor), so ws_flows_list() reads
 * it only for its owner, while ws_flow_access() gives every staff member
 * edit on it. Only the panel's list adds them; the API's list stays as it
 * is. Anybody else gets the rows given.
 *
 * @param array   $viewer
 * @param array[] $rows ws_flows_list() rows
 * @return array[] the rows, the converted flows merged in their order
 */
function ws_flows_with_converted($viewer, $rows)
{
    if (!ws_flows_ready() || empty($viewer['member']) || !function_exists('ws_can_schedule') || !ws_can_schedule($viewer)
        || !function_exists('ws_scheduled_anchor_ready') || !ws_scheduled_anchor_ready()) {
        return $rows;
    }

    $listed = array_map(function ($row) {
        return (int) $row['id'];
    }, $rows);

    $found = (array) db_items("SELECT id, owner_id, channel_id, name, status, draft_rev, version_id, updated_by, created_at, updated_at, binned_at
        FROM ws_flows
        WHERE status <> 'binned'
            AND id IN (SELECT flow_id FROM ws_scheduled_actions WHERE anchor = 'converted' AND flow_id > 0)" . (empty($listed) ? '' : "
            AND id NOT IN (" . implode(',', $listed) . ")") . "
        ORDER BY updated_at DESC, id DESC
        LIMIT 1000");

    if (empty($found)) {
        return $rows;
    }

    ws_flow_share_rows_prime(array_map(function ($row) {
        return (int) $row['id'];
    }, $found));

    $extra = array();

    foreach ($found as $row) {
        $access = ws_flow_access($viewer, $row);

        if ($access !== '') {
            $row['access'] = $access;
            $extra[] = $row;
        }
    }

    return ws_flows_rows_merge($rows, $extra);
}

/**
 * Two flow lists as one, each flow once (the first list's row kept), in
 * the list's order: updated_at DESC, then id DESC. Pure.
 *
 * @param array[] $rows
 * @param array[] $extra
 * @return array[]
 */
function ws_flows_rows_merge($rows, $extra)
{
    $out = array();

    foreach (array_merge((array) $rows, (array) $extra) as $row) {
        if (!isset($out[(int) $row['id']])) {
            $out[(int) $row['id']] = $row;
        }
    }

    $out = array_values($out);
    usort($out, function ($a, $b) {
        $time = (int) $b['updated_at'] - (int) $a['updated_at'];

        return ($time !== 0) ? $time : ((int) $b['id'] - (int) $a['id']);
    });

    return $out;
}

/**
 * The flows listed whose next run the start column gives: live ones whose
 * start is a time (ws_flows_starts() kind time). A paused flow, a draft and
 * any other start get none. Pure.
 *
 * @param array[] $rows   ws_flows rows
 * @param array   $starts ws_flows_starts()
 * @return int[] flow ids, in the order given
 */
function ws_flows_next_run_ids($rows, $starts)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if (((string) ($row['status'] ?? '') === 'live') && ((string) ($starts[(int) $row['id']]['kind'] ?? '') === 'time')) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * The next run of each flow given, from its anchor (hidden or converted):
 * active, with a next time. One read for the list.
 *
 * @param int[] $ids ws_flows_next_run_ids()
 * @return array flow id => unix time
 */
function ws_flows_next_runs($ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));

    if (empty($ids) || !function_exists('ws_scheduled_anchor_ready') || !ws_scheduled_anchor_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT flow_id, MIN(next_run_at) AS next_run_at FROM ws_scheduled_actions
        WHERE flow_id IN (" . implode(',', $ids) . ") AND anchor IN ('hidden', 'converted') AND status = 'active' AND next_run_at > 0
        GROUP BY flow_id") as $row) {
        $out[(int) $row['flow_id']] = (int) $row['next_run_at'];
    }

    return $out;
}

/**
 * The flow list's start words with the next run, as the cards say it:
 * "Every day 09:00 · Next: Tomorrow 09:00"; the words alone without a next
 * run. Pure.
 *
 * @param string $text ws_flow_start_sentence()
 * @param string $next ws_scheduled_moment(), '' for none
 * @return string
 */
function ws_flow_start_with_next($text, $next)
{
    if (((string) $text === '') || ((string) $next === '')) {
        return (string) $text;
    }

    return lang(array('string' => '{var:1} · Next: {var:2}', 'vars' => array((string) $text, (string) $next)));
}

/**
 * How a flow starts, by the kind of its start box: at a time, on an event
 * (a row of a workflow table written is one too, a customer who stopped
 * ordering, and a mention of the flow in a channel), when somebody joins a
 * channel, or by hand.
 *
 * @return array box kind => start
 */
function ws_flow_start_names()
{
    return array('schedule' => 'time', 'event' => 'event', 'row' => 'event', 'no_order' => 'event', 'mention' => 'event', 'join' => 'join', 'manual' => 'manual', 'web' => 'web');
}

/**
 * How a graph starts (ws_flow_start_names()), '' when it has no start box.
 *
 * @param array $graph
 * @return string
 */
function ws_flow_start_kind($graph)
{
    $trigger = ws_flow_trigger_node($graph);

    return $trigger ? (string) (ws_flow_start_names()[$trigger['kind']] ?? '') : '';
}

/**
 * The graph a flow starts from: its live version once published, the draft
 * of a flow never published.
 *
 * @param array      $flow    ws_flows row with draft
 * @param array|null $version its live ws_flow_versions row
 * @return array
 */
function ws_flow_start_graph($flow, $version)
{
    return is_array($version) ? ws_flow_graph_of($version) : ws_flow_graph_of($flow);
}

/**
 * The graph each flow listed starts from (ws_flow_start_graph()): its live
 * version for a published flow, the draft for one never published, in two
 * reads.
 *
 * @param array[] $rows ws_flows rows without draft
 * @return array flow id => graph
 */
function ws_flows_start_graphs($rows)
{
    $versions = array();
    $drafts = array();

    foreach ($rows as $row) {
        if ((int) $row['version_id'] > 0) {
            $versions[(int) $row['version_id']] = (int) $row['id'];
        } else {
            $drafts[(int) $row['id']] = (int) $row['id'];
        }
    }

    $out = array();

    if (!empty($versions)) {
        foreach ((array) db_items("SELECT id, graph FROM ws_flow_versions WHERE id IN (" . implode(',', array_keys($versions)) . ")") as $version) {
            $out[$versions[(int) $version['id']]] = ws_flow_graph_of(array('graph' => $version['graph']));
        }
    }

    if (!empty($drafts)) {
        foreach ((array) db_items("SELECT id, draft FROM ws_flows WHERE id IN (" . implode(',', $drafts) . ")") as $flow) {
            $out[(int) $flow['id']] = ws_flow_graph_of(array('draft' => $flow['draft']));
        }
    }

    return $out;
}

/**
 * How each flow listed starts.
 *
 * @param array[] $rows ws_flows rows without draft
 * @return array flow id => ws_flow_start_kind()
 */
function ws_flows_start_kinds($rows)
{
    return array_map('ws_flow_start_kind', ws_flows_start_graphs($rows));
}

/**
 * How each flow listed starts, as its kind and as the flow list's sentence.
 *
 * @param array   $viewer
 * @param array[] $rows ws_flows rows without draft
 * @return array flow id => kind (ws_flow_start_kind()), text (ws_flow_start_sentence())
 */
function ws_flows_starts($viewer, $rows)
{
    $out = array();

    foreach (ws_flows_start_graphs($rows) as $id => $graph) {
        $out[$id] = array('kind' => ws_flow_start_kind($graph), 'text' => ws_flow_start_sentence($viewer, $graph));
    }

    return $out;
}

/**
 * The names of the home channels of the flows listed that the person reads,
 * in one read; a channel they do not read is not named.
 *
 * @param array   $viewer
 * @param array[] $rows ws_flows rows
 * @return array channel id => name
 */
function ws_flows_channel_names($viewer, $rows)
{
    $ids = array();

    foreach ($rows as $row) {
        $id = (int) ($row['channel_id'] ?? 0);

        if (($id > 0) && !isset($ids[$id]) && ws_flow_channel_readable($viewer, $id)) {
            $ids[$id] = $id;
        }
    }

    $out = array();

    if (!empty($ids)) {
        foreach ((array) db_items("SELECT id, name FROM ws_channels WHERE id IN (" . implode(',', $ids) . ")") as $channel) {
            $out[(int) $channel['id']] = (string) $channel['name'];
        }
    }

    return $out;
}

/**
 * How a graph starts, in words: "By hand", the rule of a box that starts it
 * on its own as a scheduled action says it ("Every week on Monday at
 * 09:00, from 02.11.2026", "When a form is submitted: Contact"), or null
 * when it has no start box.
 *
 * @param array         $viewer
 * @param array         $graph
 * @param callable|null $readable channel id => bool; ws_flow_channel_readable() when null
 * @return string|null
 */
function ws_flow_start_text($viewer, $graph, $readable = null)
{
    $start = ws_flow_start_rule($graph, ($readable !== null) ? $readable : function ($channel_id) use ($viewer) {
        return ws_flow_channel_readable($viewer, $channel_id);
    }, function ($config) use ($viewer) {
        return ws_flow_row_start_text($viewer, $config);
    });

    if ($start === null) {
        return null;
    }

    $text = (($start['rule'] !== null) && function_exists('ws_scheduled_rule_text')) ? ws_scheduled_rule_text($viewer, $start['rule']) : '';

    return ($text !== '') ? $text : $start['text'];
}

/**
 * How a graph starts in the flow list's short words: a time box by its time
 * alone ("Every day 09:00"), any other start as ws_flow_start_text() says
 * it; '' when it has no start box.
 *
 * @param array         $viewer
 * @param array         $graph
 * @param callable|null $readable channel id => bool; ws_flow_channel_readable() when null
 * @return string
 */
function ws_flow_start_sentence($viewer, $graph, $readable = null)
{
    $readable = ($readable !== null) ? $readable : function ($channel_id) use ($viewer) {
        return ws_flow_channel_readable($viewer, $channel_id);
    };
    $start = ws_flow_start_rule($graph, $readable, function ($config) use ($viewer) {
        return ws_flow_row_start_text($viewer, $config);
    });

    if ($start === null) {
        return '';
    }

    $short = ($start['rule'] !== null) ? ws_flow_start_short($start['rule']) : '';

    return ($short !== '') ? $short : (string) ws_flow_start_text($viewer, $graph, $readable);
}

/**
 * A time rule in short words, without the day it runs from: "Every day
 * 09:00", "Every Monday, Thursday 09:00"; a rule that runs once keeps its
 * day. The day and the hour are written in the site's format. '' for a rule
 * that is not a time.
 *
 * @param array $rule ws_flow_anchor_rule()
 * @return string
 */
function ws_flow_start_short($rule)
{
    if ((($rule['type'] ?? '') !== 'at') || !isset($rule['date'], $rule['time'])) {
        return '';
    }

    $at = strtotime($rule['date'] . ' ' . $rule['time'] . ':00');

    if ($at === false) {
        return '';
    }

    $time = ws_scheduled_clock_text((string) $rule['time']);
    $every = max(1, (int) ($rule['every'] ?? 1));

    switch ((string) ($rule['repeat'] ?? 'none')) {
        case 'none':
            return lang(array('string' => 'On {var:1} at {var:2}', 'vars' => array(pg_short_time_text($at, 'date'), $time)));

        case 'minutes':
            return lang(array('string' => 'Every {var:1} minutes', 'vars' => $every));

        case 'hourly':
            return ($every > 1) ? lang(array('string' => 'Every {var:1} hours', 'vars' => $every)) : lang('Every hour');

        case 'daily':
            return ($every > 1)
                ? lang(array('string' => 'Every {var:1} days {var:2}', 'vars' => array($every, $time)))
                : lang(array('string' => 'Every day {var:1}', 'vars' => $time));

        case 'workdays':
            return lang(array('string' => 'Every working day {var:1}', 'vars' => $time));

        case 'weekly':
            $days = ws_scheduled_days_text(!empty($rule['days']) ? $rule['days'] : array((int) date('N', $at)));

            return ($every > 1)
                ? lang(array('string' => 'Every {var:1} weeks on {var:2} {var:3}', 'vars' => array($every, $days, $time)))
                : lang(array('string' => 'Every {var:1} {var:2}', 'vars' => array($days, $time)));

        case 'monthly':
            return ($every > 1)
                ? lang(array('string' => 'Every {var:1} months on day {var:2} {var:3}', 'vars' => array($every, (int) date('j', $at), $time)))
                : lang(array('string' => 'Every month on day {var:1} {var:2}', 'vars' => array((int) date('j', $at), $time)));

        case 'yearly':
            return lang(array('string' => 'Every year on {var:1} {var:2}', 'vars' => array(pg_short_time_text($at, 'day'), $time)));
    }

    return '';
}

/**
 * What says how a graph starts: text, the words to use, and rule, the rule
 * of a scheduled action to say in words instead when there is one (a box
 * that starts the flow on its own). A channel the person does not read is
 * not named: a join box then says only that somebody joins a channel, an
 * event box leaves the channel out of its rule. A time box not filled in
 * yet has no rule to read. A row box says its words itself ($table_text),
 * with no rule. Null when the graph has no start box.
 *
 * @param array         $graph
 * @param callable      $readable   channel id => bool
 * @param callable|null $table_text a row box's settings => its words; its label when null
 * @return array|null text, rule (array or null)
 */
function ws_flow_start_rule($graph, $readable, $table_text = null)
{
    $trigger = ws_flow_trigger_node($graph);

    if (!$trigger) {
        return null;
    }

    $kind = (string) $trigger['kind'];
    $anchors = function_exists('ws_flow_anchor_kinds') ? ws_flow_anchor_kinds() : array();

    if ($kind === 'web') {
        return array('text' => lang('When a web address is called'), 'rule' => null);
    }

    if (!isset($anchors[$kind])) {
        return array('text' => lang('By hand'), 'rule' => null);
    }

    $label = (string) $anchors[$kind]['label'];
    $config = ws_flow_anchor_normalize($kind, $trigger['config'] ?? array());

    // A row box names its table and column only to whoever reads the table.
    if ($kind === 'row') {
        return array('text' => ($table_text !== null) ? (string) call_user_func($table_text, $config) : $label, 'rule' => null);
    }

    if ($kind === 'no_order') {
        return array('text' => ws_flow_no_order_said($config), 'rule' => null);
    }

    // A mention box names its channel only to whoever reads it.
    if ($kind === 'mention') {
        $channel = (((int) $config['channel_id'] > 0) && call_user_func($readable, (int) $config['channel_id'])) ? ws_channel((int) $config['channel_id']) : null;

        return array('text' => ws_flow_mention_said($channel ? (string) $channel['name'] : ''), 'rule' => null);
    }

    if (((int) ($config['channel_id'] ?? 0) > 0) && !call_user_func($readable, (int) $config['channel_id'])) {
        if ($kind === 'join') {
            return array('text' => $label, 'rule' => null);
        }

        $config['channel_id'] = 0;
    }

    if (($kind === 'schedule') && (!preg_match('~^\d{4}-\d{2}-\d{2}$~', $config['date']) || !preg_match('~^\d{2}:\d{2}$~', $config['time'])
        || (strtotime($config['date'] . ' ' . $config['time'] . ':00') === false))) {
        return array('text' => $label, 'rule' => null);
    }

    return array('text' => $label, 'rule' => ws_flow_anchor_rule($kind, $config));
}

/**
 * The graph of a draft or a version as kept.
 *
 * @param array $row ws_flows (draft) or ws_flow_versions (graph)
 * @return array
 */
function ws_flow_graph_of($row)
{
    $json = array_key_exists('draft', $row) ? $row['draft'] : ($row['graph'] ?? '');

    return ws_flow_graph_normalize((string) $json);
}

/**
 * A refused flow write, as the check functions answer it.
 *
 * @param string $error
 * @param int    $status 422, or 403, 404, 409 (changed meanwhile), 503
 * @param string $field
 * @return array
 */
function ws_flow_refusal($error, $status = 422, $field = '')
{
    return array('ok' => false, 'error' => $error, 'status' => $status, 'field' => $field);
}

/**
 * Whether the person may write this flow: the checks of ws_flow_save(), made
 * on their own so that the API's dry run meets the same refusals. A draft
 * may hold problems; they are answered, not refused.
 *
 * @param array      $viewer
 * @param array      $data   name, channel_id, graph (array or JSON), draft_rev (the one it was read at); only those sent are changed
 * @param array|null $flow   null for a new flow
 * @return array ok, error, status, field, sets (columns as they would be stored), graph (the draft as it would be), problems, draft_rev
 */
function ws_flow_save_check($viewer, $data, $flow = null)
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    if (!ws_flow_builder($viewer)) {
        return ws_flow_refusal(lang('Only people in the team can build flows.'), 403);
    }

    $sets = array();
    $draft_rev = 0;

    if ($flow === null) {
        $max = ws_flow_max_per_owner(ws_flow_builder_kind($viewer));

        if ((int) db_value("SELECT COUNT(*) FROM ws_flows WHERE owner_id = '" . (int) $viewer['id'] . "' AND status <> 'binned'") >= $max) {
            return ws_flow_refusal(lang(array('string' => 'You can keep at most {var:1} flows.', 'vars' => $max)));
        }
    } else {
        // Its owner, or a colleague on the staff it is shared with at edit.
        if (ws_flow_access($viewer, $flow) !== 'edit') {
            return ws_flow_refusal(lang('Only the owner of a flow can change it.'), 403);
        }

        $draft_rev = (int) $flow['draft_rev'];

        if (isset($data['draft_rev']) && ((int) $data['draft_rev'] !== $draft_rev)) {
            return ws_flow_refusal(lang('This flow was changed meanwhile, on another screen or device. Load it again.'), 409, 'draft_rev');
        }
    }

    if (($flow === null) || array_key_exists('name', $data)) {
        $name = ws_flow_line($data['name'] ?? '', 160);

        if ($name === '') {
            return ws_flow_refusal(lang('A flow needs a name.'), 422, 'name');
        }

        $sets['name'] = $name;
    }

    if (array_key_exists('channel_id', $data) && (($flow === null) || ((int) $data['channel_id'] !== (int) $flow['channel_id']))) {
        // The home decides who may run the flow, as a share does: a person
        // the flow is shared with at edit changes the graph, not the home.
        if (($flow !== null) && ((int) $flow['owner_id'] !== (int) $viewer['id'])) {
            return ws_flow_refusal(lang('Only the owner of a flow can move it to another home channel.'), 403, 'channel_id');
        }

        $channel_id = max(0, (int) $data['channel_id']);

        if ($channel_id > 0) {
            $channel = ws_channel($channel_id);

            if (!$channel || !in_array((string) $channel['kind'], array('public', 'private'), true) || !ws_can_read_channel($viewer, $channel)) {
                return ws_flow_refusal(lang('A flow\'s home is a public or private channel you read.'), 422, 'channel_id');
            }
        }

        $sets['channel_id'] = $channel_id;
    }

    if (($flow === null) || array_key_exists('graph', $data)) {
        $graph = ws_flow_graph_normalize($data['graph'] ?? array());
        $json = json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($json)) {
            return ws_flow_refusal(lang('The flow could not be saved.'), 422, 'graph');
        }

        if (strlen($json) > WS_FLOW_GRAPH_BYTES) {
            return ws_flow_refusal(lang(array('string' => 'The flow is too large to keep: at most {var:1} KB.', 'vars' => (int) (WS_FLOW_GRAPH_BYTES / 1024))), 422, 'graph');
        }

        $unfinished = ws_flow_unfinished_refusal($graph);

        if ($unfinished !== '') {
            return ws_flow_refusal($unfinished, 422, 'graph');
        }

        // A group e-mail's campaign takes no BCC; refused, not dropped, so
        // the writer learns the address gets nothing.
        $bcc = function_exists('ws_flow_mail_group_bcc_refusal') ? ws_flow_mail_group_bcc_refusal($graph) : '';

        if ($bcc !== '') {
            return ws_flow_refusal($bcc, 422, 'graph');
        }

        $sets['draft'] = $json;
    } else {
        $graph = ws_flow_graph_of($flow);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');

    // An archived channel's automations are read-only: a saved graph or a
    // new home that makes the flow a rule of its board is refused.
    if (($flow === null) || array_key_exists('graph', $data) || array_key_exists('channel_id', $data)) {
        foreach (ws_board_rule_graph_channels($graph, (int) ($sets['channel_id'] ?? ($flow['channel_id'] ?? 0))) as $rule_channel_id) {
            if (ws_board_rules_frozen(ws_channel($rule_channel_id))) {
                return ws_flow_refusal(lang('This channel is archived: its automations cannot be changed.'), 409, 'graph');
            }
        }
    }

    // A role-3 member's own flow: no home channel and only the kinds of box
    // open to it (flow_member.php), asked with the owner's kind: a colleague
    // shared at edit before the owner became a member saves no more.
    $kept = ws_flow_member_flow_refusal(ws_flow_owner_builder_kind($viewer, $flow), $sets['channel_id'] ?? ($flow['channel_id'] ?? 0), $graph);

    if ($kept['refusal'] !== '') {
        return ws_flow_refusal($kept['refusal'], 422, $kept['field']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_tools_api.php');

    return array(
        'ok'        => true,
        'error'     => '',
        'status'    => 200,
        'field'     => '',
        'sets'      => $sets,
        'graph'     => $graph,
        'problems'  => array_merge(ws_flow_list_problems(ws_flow_problems($graph), $graph, (int) ($flow['owner_id'] ?? $viewer['id']), 'ws_flow_list_refusal', null, (int) ($flow['id'] ?? 0)), ws_flow_workspace_problems(ws_enabled(), $graph),
            ws_step_post_box_draft_problems((int) ($flow['owner_id'] ?? $viewer['id']), $graph)),
        'warnings'  => array_merge(ws_flow_warnings($graph), ws_step_assist_left_warnings((int) ($flow['owner_id'] ?? $viewer['id']), $graph, (int) ($sets['channel_id'] ?? ($flow['channel_id'] ?? 0))), ws_assist_tools_api_warnings((int) ($flow['owner_id'] ?? $viewer['id']), $graph)),
        'draft_rev' => $draft_rev,
    );
}

/**
 * Writes a flow: a new draft of the person's own, or a change to one of
 * theirs. A change raises draft_rev, and is refused (409) when the draft was
 * saved meanwhile from another screen.
 *
 * @param array      $viewer
 * @param array      $data   see ws_flow_save_check()
 * @param array|null $flow   null for a new flow
 * @return array ok, error, status, field, flow_id, draft_rev, problems, warnings (on a write)
 */
function ws_flow_save($viewer, $data, $flow = null)
{
    $check = ws_flow_save_check($viewer, $data, $flow);

    if (!$check['ok']) {
        return $check + array('flow_id' => ($flow !== null) ? (int) $flow['id'] : 0, 'draft_rev' => 0, 'problems' => array());
    }

    $sets = $check['sets'];
    $now = time();

    if ($flow === null) {
        db("INSERT INTO ws_flows (owner_id, channel_id, name, status, draft, draft_rev, version_id, updated_by, created_at, updated_at)
            VALUES ('" . (int) $viewer['id'] . "', '" . (int) ($sets['channel_id'] ?? 0) . "', '" . e($sets['name']) . "', 'draft',
                '" . e($sets['draft']) . "', 1, 0, '" . (int) $viewer['id'] . "', '" . $now . "', '" . $now . "')");

        $flow_id = (int) mysqli_insert_id(db::$con);

        if ($flow_id <= 0) {
            return ws_flow_refusal(lang('The flow could not be saved.')) + array('flow_id' => 0, 'draft_rev' => 0, 'problems' => array());
        }

        log_activity(lang(array('string' => 'workspace flow ({var:1}) was created', 'vars' => $sets['name'])), (string) ($_SESSION['sessionusername'] ?? ''));
        ws_flow_announce_changed($flow_id, 'made', (int) $viewer['id']);
        ws_channel_tie_lines('flow', 0, (int) ($sets['channel_id'] ?? 0), (int) $viewer['id'], (string) $sets['name']);

        return array('ok' => true, 'error' => '', 'status' => 201, 'field' => '', 'flow_id' => $flow_id, 'draft_rev' => 1, 'problems' => $check['problems'], 'warnings' => $check['warnings']);
    }

    $parts = array();

    foreach ($sets as $column => $value) {
        $parts[] = $column . " = '" . e((string) $value) . "'";
    }

    $parts[] = "draft_rev = draft_rev + 1";
    $parts[] = "updated_by = '" . (int) $viewer['id'] . "'";
    $parts[] = "updated_at = '" . $now . "'";

    // The draft_rev it was checked at: a save from another screen in between
    // has raised it, and this one then changes no row.
    db("UPDATE ws_flows SET " . implode(', ', $parts) . "
        WHERE id = '" . (int) $flow['id'] . "' AND draft_rev = '" . (int) $check['draft_rev'] . "' AND status <> 'binned'");

    if ((int) mysqli_affected_rows(db::$con) < 1) {
        return ws_flow_refusal(lang('This flow was changed meanwhile, on another screen or device. Load it again.'), 409, 'draft_rev')
            + array('flow_id' => (int) $flow['id'], 'draft_rev' => 0, 'problems' => array());
    }

    // A new home: the channel it left and the one it came to say so.
    if (array_key_exists('channel_id', $sets)) {
        ws_channel_tie_lines('flow', (int) $flow['channel_id'], (int) $sets['channel_id'], (int) $viewer['id'], (string) ($sets['name'] ?? $flow['name']));
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'flow_id' => (int) $flow['id'], 'draft_rev' => (int) $check['draft_rev'] + 1, 'problems' => $check['problems'], 'warnings' => $check['warnings']);
}

/**
 * Why a flow is not published with its home channel, '' when it may be: its
 * publisher does not read the channel, as after taking the flow over from
 * somebody who did (flow_takeover.php). Pure.
 *
 * @param array|null $channel the home channel, null for none or one deleted since
 * @param bool       $reads   the publisher reads it
 * @return string
 */
function ws_flow_home_refusal($channel, $reads)
{
    return (is_array($channel) && !$reads) ? lang('You do not read this flow\'s home channel. Choose another home channel, or none, before you publish it.') : '';
}

/**
 * Whether the person may publish the flow's draft: its owner, while it is
 * theirs to change (ws_flow_share_manager()), no problem left in it, and
 * every task box with people on it giving work only to people they may give
 * it to (ws_task_create_check()). A box with a rule is resolved when the run
 * opens its task. A colleague the flow is shared with at edit saves the
 * draft but does not publish it: a published flow opens its tasks in the
 * owner's name, with the owner's rights (an assign rule resolved through
 * them, the home channel they post in), so what it runs is the owner's
 * decision, as publishing is the person's own in the API. The quick setup's
 * Summary asks this check too, about a flow not saved yet (id 0,
 * ws_flow_quick_problems()), so it marks what publishing refuses.
 *
 * @param array $viewer
 * @param array $flow
 * @param array $data draft_rev (the one the draft was read at) and
 *                    web_address (renew | keep: what becomes of an address
 *                    the owner before knew, flow_web_known.php), optional
 * @return array ok, error, status, field, graph, json (the graph as it will
 *               be kept), problems: every fault of the draft, then every box
 *               refused with the person's rights (box_refused)
 */
function ws_flow_publish_check($viewer, $flow, $data = array())
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    // Asked as the run will ask: without the inspections of the publisher's
    // page (ws_audit_open()).
    if (!ws_request_carried()) {
        return ws_request_carry(function () use ($viewer, $flow, $data) {
            return ws_flow_publish_check($viewer, $flow, $data);
        });
    }

    // A converted scheduled action's flow is published by any staff member,
    // as they saved the action; it keeps running as its owner.
    $converted = ws_flow_converted((int) $flow['id']) && (ws_flow_access($viewer, $flow) === 'edit');

    if (!ws_flow_share_manager($viewer, $flow) && !$converted) {
        return ws_flow_refusal(lang('Only the owner of a flow can publish it.'), 403);
    }

    if (isset($data['draft_rev']) && ((int) $data['draft_rev'] !== (int) $flow['draft_rev'])) {
        return ws_flow_refusal(lang('This flow was changed meanwhile, on another screen or device. Load it again.'), 409, 'draft_rev');
    }

    // Its home: the runs open their tasks there in the publisher's name.
    $home = ((int) ($flow['channel_id'] ?? 0) > 0) ? ws_channel((int) $flow['channel_id']) : null;
    $home_refusal = ws_flow_home_refusal($home, is_array($home) && ws_can_read_channel($viewer, $home));

    if ($home_refusal !== '') {
        return ws_flow_refusal($home_refusal, 422, 'channel_id');
    }

    $graph = ws_flow_graph_of($flow);
    // With the Workspace off a box that needs it is a problem too.
    $problems = array_merge(ws_flow_list_problems(ws_flow_problems($graph), $graph, $viewer, 'ws_flow_list_refusal', null, (int) $flow['id']), ws_flow_workspace_problems(ws_enabled(), $graph));
    $names = ws_flow_box_names($graph['nodes']);
    // Every box refused is named, not the first alone; one with a problem of
    // its settings already is not asked about twice.
    $told = array_flip(array_filter(array_map('strval', array_column($problems, 'node')), 'strlen'));
    $refused = array();
    $refuse = function ($node, $text) use (&$told, &$refused) {
        $told[(string) $node['id']] = true;
        $refused[] = ws_flow_problem('box_refused', (string) $node['id'], null, $text);
    };

    // A step is checked as the scheduled action's step is, with the owner's
    // rights: a channel they may write in, addresses that are good. It is
    // checked again each time the box runs.
    foreach ($graph['nodes'] as $node) {
        if (isset($told[(string) $node['id']])) {
            continue;
        }

        if (!empty(ws_flow_kinds()[$node['kind']]['step'])) {
            $step = ws_step_check($viewer, $node['kind'], $node['config'], ws_flow_starts_on_join($graph));
            // One that waits for a person needs a channel to ask in.
            $step = ws_step_person_check($step, $viewer, $graph, $node, false, (int) ($flow['channel_id'] ?? 0));

            // Asked as it is published alone: a decider who may no longer
            // change pages later stops no run, its card says who it waits for.
            if ($step['ok'] && ($node['kind'] === 'assist')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
                $designs = ws_assist_design_publish_refusal($viewer, $node['config']);
                $step = ($designs === '') ? $step : array('ok' => false, 'error' => $designs) + $step;
            }

            if (!$step['ok']) {
                $refuse($node, lang(array('string' => 'The box {var:1}: {var:2}', 'vars' => array(($names[(string) $node['id']] ?? ws_flow_box_name($node)), $step['error']))));
                continue;
            }
        }

        // A box that starts the flow on its own: a time still to come, an
        // event whose records the owner sees, a channel they read.
        if (isset(ws_flow_anchor_kinds()[$node['kind']])) {
            $anchor = ws_flow_anchor_check($viewer, $node['kind'], $node['config']);

            if (!$anchor['ok']) {
                $refuse($node, lang(array('string' => 'The box {var:1}: {var:2}', 'vars' => array(($names[(string) $node['id']] ?? ws_flow_box_name($node)), $anchor['error']))));
                continue;
            }
        }

        // A condition: a count or a record the owner may read.
        if ($node['kind'] === 'condition') {
            $condition = ws_flow_condition_check($viewer, $node['config']);
            // A task field's value is checked as its column's.
            $error = $condition['ok'] ? ws_flow_condition_task_field_fault($node['config'], $graph) : (string) $condition['error'];

            if ($error !== '') {
                $refuse($node, lang(array('string' => 'The box {var:1}: {var:2}', 'vars' => array(($names[(string) $node['id']] ?? ws_flow_box_name($node)), $error))));
                continue;
            }
        }

        // Another flow: one the owner runs, live and started by hand.
        if ($node['kind'] === 'start_flow') {
            $chain = ws_flow_chain_check($viewer, (int) $flow['id'], $node['config']);

            if (!$chain['ok']) {
                $refuse($node, lang(array('string' => 'The box {var:1}: {var:2}', 'vars' => array(($names[(string) $node['id']] ?? ws_flow_box_name($node)), $chain['error']))));
                continue;
            }
        }
    }

    foreach ($graph['nodes'] as $node) {
        if (($node['kind'] !== 'task') || empty($node['config']['assignees']) || isset($told[(string) $node['id']])) {
            continue;
        }

        $task = ws_task_create_check($viewer, array('title' => $node['config']['title'], 'assignees' => $node['config']['assignees']));

        if (!$task['ok']) {
            $refuse($node, lang(array('string' => 'The task box {var:1}: {var:2}', 'vars' => array(($names[(string) $node['id']] ?? ws_flow_box_name($node)), $task['error']))));
        }
    }

    if (!empty($problems)) {
        return ws_flow_refusal(lang(array('string' => 'Fix the flow before it is published: {var:1}', 'vars' => $problems[0]['text']))) + array('problems' => array_merge($problems, $refused));
    }

    // A role-3 member publishes only what their own flow may hold, a home
    // channel or a box kept from a time they were on the staff included;
    // a staff member publishing a converted flow is held to its owner's.
    $kept = ws_flow_member_flow_refusal(ws_flow_owner_builder_kind($viewer, $flow), $flow['channel_id'] ?? 0, $graph);

    if ($kept['refusal'] !== '') {
        return ws_flow_refusal($kept['refusal'], 422, $kept['field']);
    }

    if (!empty($refused)) {
        return ws_flow_refusal($refused[0]['text']) + array('problems' => $refused);
    }

    $json = json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!is_string($json)) {
        return ws_flow_refusal(lang('The flow could not be published.'));
    }

    // Asked last: it is answered for a flow that goes live with the answer.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_known.php');

    $answer = ws_flow_web_answer_check($flow, $graph, $data['web_address'] ?? '');

    if (!$answer['ok']) {
        return $answer;
    }

    return array(
        'ok'       => true,
        'error'    => '',
        'status'   => 200,
        'field'    => '',
        'graph'    => $graph,
        'json'     => $json,
        'problems' => array(),
    );
}

/**
 * Publishes the flow's draft as its next version and makes the flow live. A
 * second publish of the same moment (a double click) meets the unique
 * (flow_id, n) and is refused with 409.
 *
 * @param array $viewer
 * @param array $flow
 * @param array $data see ws_flow_publish_check()
 * @return array ok, error, status, field, version_id, n
 */
function ws_flow_publish($viewer, $flow, $data = array())
{
    $check = ws_flow_publish_check($viewer, $flow, $data);

    if (!$check['ok']) {
        return $check + array('version_id' => 0, 'n' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_known.php');
    $answered = ws_flow_web_answer_write($viewer, $flow, $check['graph'], $data['web_address'] ?? '');

    if (!$answered['ok']) {
        return $answered + array('version_id' => 0, 'n' => 0);
    }

    $flow_id = (int) $flow['id'];
    $n = (int) db_value("SELECT MAX(n) FROM ws_flow_versions WHERE flow_id = '" . $flow_id . "'") + 1;
    $now = time();

    // Not db(): a failed statement there ends the request with an HTML page,
    // and the duplicate key is an answer here.
    $written = db_q("INSERT INTO ws_flow_versions (flow_id, n, graph, published_by, published_at) VALUES (?, ?, ?, ?, ?)",
        array($flow_id, $n, (string) $check['json'], (int) $viewer['id'], $now));

    if (!$written) {
        return (((int) mysqli_errno(db::$con) === 1062)
            ? ws_flow_refusal(lang('This flow was published meanwhile.'), 409)
            : ws_flow_refusal(lang('The flow could not be published.'))) + array('version_id' => 0, 'n' => 0);
    }

    $version_id = (int) mysqli_insert_id(db::$con);

    db("UPDATE ws_flows SET status = 'live', version_id = '" . $version_id . "', updated_by = '" . (int) $viewer['id'] . "', updated_at = '" . $now . "'
        WHERE id = '" . $flow_id . "' AND status <> 'binned'");

    // The hidden scheduled action that starts it on its own, written from
    // the version now live (checked a moment ago by the publish check).
    $live = ws_flow_graph_normalize($check['json']);

    ws_flow_anchor_sync($viewer, $flow, $live);

    // The variables the version declares: new ones at their start value,
    // the value of one with the same name and kind kept.
    ws_flow_variables_declare($flow_id, $live);
    ws_flow_outside_known_published($flow_id);

    log_activity(lang(array('string' => 'workspace flow ({var:1}) was published as version {var:2}', 'vars' => array($flow['name'], $n))), (string) ($_SESSION['sessionusername'] ?? ''));
    ws_flow_announce_changed($flow_id, 'published', (int) $viewer['id']);

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'version_id' => $version_id, 'n' => $n);
}

/**
 * Whether the person may pause the flow: theirs to change, and live. A
 * colleague shared at edit may pause it too: a pause only stops new runs,
 * and the owner makes it live again by publishing.
 *
 * @param array $viewer
 * @param array $flow
 * @return array ok, error, status, field
 */
function ws_flow_pause_check($viewer, $flow)
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    if (ws_flow_access($viewer, $flow) !== 'edit') {
        return ws_flow_refusal(lang('Only the owner of a flow can pause it.'), 403);
    }

    if ((string) $flow['status'] !== 'live') {
        return ws_flow_refusal(lang('Only a live flow can be paused.'));
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '');
}

/**
 * Pauses a live flow: nothing starts it until it is published again. Its
 * versions stay as they are.
 *
 * @param array $viewer
 * @param array $flow
 * @return array ok, error, status, field
 */
function ws_flow_pause($viewer, $flow)
{
    $check = ws_flow_pause_check($viewer, $flow);

    if (!$check['ok']) {
        return $check;
    }

    if (!ws_flow_pause_write($flow, (int) $viewer['id'])) {
        return ws_flow_refusal(lang('Only a live flow can be paused.'), 409);
    }

    return $check;
}

/**
 * Writes the pause of a live flow: its state, its anchor, the Site Log line
 * and the event. The caller has checked that it may be paused
 * (ws_flow_pause(); the flows of a deleted account: gone_flows.php).
 *
 * @param array $flow id, name
 * @param int   $by   who pauses it
 * @return bool false when it was no longer live
 */
function ws_flow_pause_write($flow, $by)
{
    db("UPDATE ws_flows SET status = 'paused', updated_by = '" . (int) $by . "', updated_at = '" . time() . "'
        WHERE id = '" . (int) $flow['id'] . "' AND status = 'live'");

    if ((int) mysqli_affected_rows(db::$con) < 1) {
        return false;
    }

    ws_flow_anchor_set_status($flow['id'], 'paused');

    log_activity(lang(array('string' => 'workspace flow ({var:1}) was paused', 'vars' => $flow['name'])), (string) ($_SESSION['sessionusername'] ?? ''));
    ws_flow_announce_changed($flow['id'], 'paused', (int) $by);

    return true;
}

/**
 * Whether the person may delete the flow: its owner, while it is theirs to
 * change; a person it is shared with at edit may not. Its open runs do not
 * hold it back: they end with it.
 *
 * @param array $viewer
 * @param array $flow
 * @return array ok, error, status, field
 */
function ws_flow_bin_check($viewer, $flow)
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    if (!ws_flow_share_manager($viewer, $flow)) {
        return ws_flow_refusal(lang('Only the owner of a flow can delete it.'), 403);
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '');
}

/**
 * Deletes a flow: it is marked binned and nobody reaches it any more, its
 * runs included, so its open runs are cancelled (the tasks they opened stay
 * as they are). The row and its versions are kept for the runs that point
 * at them.
 *
 * @param array $viewer
 * @param array $flow
 * @return array ok, error, status, field
 */
function ws_flow_bin($viewer, $flow)
{
    $check = ws_flow_bin_check($viewer, $flow);

    if (!$check['ok']) {
        return $check;
    }

    ws_flow_bin_write($flow, (int) $viewer['id']);

    return $check;
}

/**
 * Writes the deletion of a flow: its state, its open runs, its anchor, the
 * Site Log line and the event. The caller has checked that it may be deleted
 * (ws_flow_bin(); a paused flow of a deleted account: gone_flows.php).
 *
 * @param array $flow ws_flows row
 * @param int   $by   who deletes it
 */
function ws_flow_bin_write($flow, $by)
{
    $now = time();

    db("UPDATE ws_flows SET status = 'binned', binned_at = '" . $now . "', updated_by = '" . (int) $by . "', updated_at = '" . $now . "'
        WHERE id = '" . (int) $flow['id'] . "' AND status <> 'binned'");

    // Deleted by this request, not by another one a moment before.
    $binned = ((int) mysqli_affected_rows(db::$con) === 1);

    ws_flow_runs_cancel_for_flow($flow);
    ws_flow_anchor_set_status($flow['id'], 'cancelled');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_known.php');
    ws_flow_web_known_save((int) $flow['id'], '');

    log_activity(lang(array('string' => 'workspace flow ({var:1}) was deleted', 'vars' => $flow['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    if ($binned) {
        ws_flow_announce_changed($flow['id'], 'deleted', (int) $by);
    }
}

/* ---------------------------------------------------------------------------
   The screen (workspace_flows.php, assets/js/workspace_flow.js)
   --------------------------------------------------------------------------- */

/**
 * The address a webhook or web check box calls, as somebody who may not
 * change the flow reads it: only its host. A chat or automation hook
 * (Slack, Discord, n8n, Zapier) carries its secret in the path, and anybody
 * holding the address can post as the integration; a scheduled action shows
 * no more of it either (ws_scheduled_host()). Pure.
 *
 * @param string $url
 * @return string https://host/… , '' for none
 */
function ws_flow_url_masked($url)
{
    $host = parse_url((string) $url, PHP_URL_HOST);

    return (is_string($host) && ($host !== '')) ? 'https://' . strtolower($host) . '/…' : '';
}

/**
 * A graph as the screen and the API hand it out: a box's settings always an
 * object, even an end's empty ones. Only whoever may change the flow reads
 * the whole address of a webhook or web check box (ws_flow_url_masked()),
 * and which record a change box changes and to what: the record may be one
 * the reader may not open, and its values a customer's data. They read the
 * kind of record, the action and the names of the fields. A condition box's
 * record and the value it compares with are kept back the same way
 * (ws_flow_condition_masked()).
 *
 * @param array $graph ws_flow_graph_normalize()
 * @param bool  $edit  the reader may change the flow
 * @return array
 */
function ws_flow_graph_present($graph, $edit = false)
{
    return array(
        'v'     => 1,
        'nodes' => array_map(function ($node) use ($edit) {
            if (!$edit && in_array((string) $node['kind'], array('webhook', 'web_check'), true) && isset($node['config']['url'])) {
                $node['config']['url'] = ws_flow_url_masked($node['config']['url']);
            }

            if (!$edit && ((string) $node['kind'] === 'change')) {
                $node['config']['id'] = 0;
                $node['config']['fields'] = array_fill_keys(array_keys((array) ($node['config']['fields'] ?? array())), '');
            }

            if (!$edit && ((string) $node['kind'] === 'condition')) {
                $node['config'] = ws_flow_condition_masked($node['config']);
            }

            if (!$edit && in_array((string) $node['kind'], array('row_add', 'row_set', 'row_get', 'rows_get'), true)) {
                $node['config'] = ws_flow_row_box_masked($node['config']);
            }

            // A box that finds records shows its fields, not the values it
            // compares them with.
            if (!$edit && ((string) $node['kind'] === 'records_find')) {
                $node['config']['where'] = ws_step_where_masked((string) ($node['config']['where'] ?? ''), true);
            }

            // The record a read box names may be out of the reader's reach.
            if (!$edit && ((string) $node['kind'] === 'record_get')) {
                $node['config']['id'] = '';
            }

            // So may the contact a contact group box names.
            if (!$edit && ((string) $node['kind'] === 'contact_group')) {
                $node['config']['contact'] = '';
            }

            $node['config'] = (object) $node['config'];

            return $node;
        }, $graph['nodes']),
        'edges' => $graph['edges'],
        'notes' => $graph['notes'],
        'frames' => $graph['frames'] ?? array(),
        'leave'  => $graph['leave'] ?? array(),
        'variables' => $graph['variables'] ?? array(),
    ) + ((($graph['layout'] ?? '') === 'down') ? array('layout' => 'down') : array());
}

/**
 * A table box's settings as a reader who may not change the flow reads
 * them: the table and the columns it writes, never the row it names nor
 * the values, which may be a customer's data, as a change box's: a box's
 * conditions keep their columns and comparisons (ws_step_where_masked()).
 * Cells the server cannot read as a JSON object keep nothing. Pure.
 *
 * @param array $config ws_step_config_normalize() of row_add, row_set, row_get or rows_get
 * @return array
 */
function ws_flow_row_box_masked($config)
{
    if (array_key_exists('row', $config)) {
        $config['row'] = '';
    }

    if (array_key_exists('where', $config)) {
        $config['where'] = ws_step_where_masked((string) $config['where']);
    }

    // A box that reads a row or rows has no cells to hide.
    if (!array_key_exists('cells', $config)) {
        return $config;
    }

    $cells = json_decode((string) ($config['cells'] ?? ''), true);
    $config['cells'] = is_array($cells)
        ? (string) json_encode((object) array_fill_keys(array_map('strval', array_keys($cells)), ''), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        : '';

    return $config;
}

/**
 * Are this person's scheduled actions listed in Flows (the groups at the
 * end of the flow list) rather than on the scheduled screen? Staff's are,
 * once the flow tables are there; their scheduled messages stay on the
 * scheduled screen, and so does everything without the flow tables.
 *
 * @param array $viewer
 * @return bool
 */
function ws_flows_scheduled($viewer)
{
    return function_exists('ws_can_schedule') && ws_can_schedule($viewer) && ws_flows_nav_visible($viewer);
}

/**
 * The scheduled actions the flow list ends with: the rows the conversion
 * refused, still run by ws_scheduled_execute() (no flow, no anchor, not
 * cancelled). A converted row is a flow of the table, a cancelled row never
 * converted keeps its channel or note card, and a flow's hidden anchor or a
 * scheduled message is not listed. A row from before the kind and anchor
 * columns reads as an action with no anchor. Pure.
 *
 * @param array[] $rows ws_scheduled_actions rows (kind, flow_id, anchor, status)
 * @return array refused (rows, in the order given)
 */
function ws_flows_scheduled_groups($rows)
{
    $groups = array('refused' => array());

    foreach ((array) $rows as $row) {
        if ((string) ($row['kind'] ?? 'action') !== 'action') {
            continue;
        }

        if (((int) ($row['flow_id'] ?? 0) === 0) && ((string) ($row['anchor'] ?? '') === '') && ((string) ($row['status'] ?? '') !== 'cancelled')) {
            $groups['refused'][] = $row;
        }
    }

    return $groups;
}

/**
 * The scheduled actions at the end of a staff member's flow list: how many
 * the conversion refused; that group draws its own cards
 * (ws_scheduled_list() with refused). Nothing for anybody else.
 *
 * @param array $viewer
 * @return array|null refused (count)
 */
function ws_flows_scheduled_rows($viewer)
{
    if (!ws_flows_scheduled($viewer)) {
        return null;
    }

    $rows = (array) db_items("SELECT * FROM ws_scheduled_actions WHERE 1 = 1" . ws_scheduled_actions_only() . ws_scheduled_anchors_out() . "
        ORDER BY id DESC LIMIT 300");

    return array('refused' => count(ws_flows_scheduled_groups($rows)['refused']));
}

/**
 * Does the Workspace show Flows to this person? Staff and role-3 members,
 * who build them (a member their own, flow_member.php), anybody who may run
 * the live flow of a channel they read, and anybody a flow is shared with,
 * themselves or in a channel they read.
 *
 * @param array $viewer
 * @return bool
 */
function ws_flows_nav_visible($viewer)
{
    static $seen = array();

    $key = ws_person_key($viewer['id'] ?? 0);

    if (isset($seen[$key])) {
        return $seen[$key];
    }

    $visible = false;

    if (ws_flows_ready() && !empty($viewer['member'])) {
        $visible = ws_can_schedule($viewer) || ws_flow_member($viewer);

        // A live flow whose home is a public channel, or a private one the
        // person is in: what ws_flow_access() answers "run" for, in one read
        // (this runs on every Workspace screen, through the rail).
        if (!$visible) {
            $visible = (bool) db_value("SELECT 1 FROM ws_flows f
                JOIN ws_channels c ON c.id = f.channel_id
                LEFT JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
                WHERE f.status = 'live' AND f.channel_id > 0
                    AND (c.kind = 'public' OR (c.kind = 'private' AND m.user_id IS NOT NULL))
                LIMIT 1");
        }

        // A flow shared with the person, or in a public channel or a private
        // one they are in (ws_flow_share_reach() asks the same per flow).
        if (!$visible && ws_flow_shares_ready()) {
            $visible = (bool) db_value("SELECT 1 FROM ws_flow_shares s
                JOIN ws_flows f ON f.id = s.flow_id AND f.status <> 'binned'
                LEFT JOIN ws_channels c ON s.target_type = 'channel' AND c.id = s.target_id
                LEFT JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
                WHERE (s.target_type = 'user' AND s.target_id = '" . (int) $viewer['id'] . "')
                    OR (s.target_type = 'channel' AND (c.kind = 'public' OR (c.kind = 'private' AND m.user_id IS NOT NULL)))
                LIMIT 1");
        }

        // Staff also read a private channel opened for inspection
        // (ws_audit_open()), which the session holds: asked channel by
        // channel, the way ws_flow_access() asks it.
        if (!$visible && ((int) ($viewer['role'] ?? 3) < 3)) {
            foreach ((array) db_values("SELECT DISTINCT channel_id FROM ws_flows WHERE status = 'live' AND channel_id > 0 LIMIT 500") as $channel_id) {
                if (ws_flow_access($viewer, array('status' => 'live', 'owner_id' => 0, 'channel_id' => (int) $channel_id)) === 'run') {
                    $visible = true;
                    break;
                }
            }
        }
    }

    $seen[$key] = $visible;

    return $visible;
}

/**
 * The version numbers of the flows listed, by version id, in one read.
 *
 * @param array[] $rows ws_flows rows
 * @return array version_id => n
 */
function ws_flow_version_numbers($rows)
{
    $ids = array();

    foreach ($rows as $row) {
        if ((int) $row['version_id'] > 0) {
            $ids[(int) $row['version_id']] = (int) $row['version_id'];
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
 * A flow in the screen's list.
 *
 * @param array  $viewer
 * @param array  $flow  ws_flows row with access
 * @param int    $n     the number of its live version, 0 for none
 * @param string $start how it starts (ws_flow_start_kind()), '' for no start box
 * @return array
 */
function ws_flow_brief($viewer, $flow, $n, $start = '')
{
    return array(
        'id'         => (int) $flow['id'],
        'name'       => (string) $flow['name'],
        'status'     => (string) $flow['status'],
        'access'     => (string) $flow['access'],
        'mine'       => ((int) $flow['owner_id'] === (int) $viewer['id']),
        'channel_id' => (int) $flow['channel_id'],
        'draft_rev'  => (int) $flow['draft_rev'],
        'version'    => (int) $n,
        'start'      => (string) $start,
    );
}

/**
 * The flow list's words for one flow, the same ws_flow_list gives each row:
 * how it starts, with the next run of a live flow that starts at a time
 * (ws_flow_start_with_next()), and the name of its home channel when the
 * person reads it (ws_flows_channel_names()). The flow's own answer carries
 * them so that its row in the list keeps them once the flow has been opened,
 * published, paused or resumed; and what it says instead of a last run
 * (ws_flows_no_run_texts()), '' while it has one; and the record it starts
 * on that is not there (ws_flow_start_gone_text()), '' for none.
 *
 * @param array  $viewer
 * @param array  $flow  ws_flows row with access
 * @param array  $graph the graph it starts from (ws_flow_start_graph())
 * @param string $start ws_flow_start_kind() of that graph
 * @return array start_text, channel_name, no_run, start_gone
 */
function ws_flow_list_words($viewer, $flow, $graph, $start)
{
    $id = (int) $flow['id'];
    $next = ws_flows_next_runs(ws_flows_next_run_ids(array($flow), array($id => array('kind' => (string) $start))));
    $channels = ws_flows_channel_names($viewer, array($flow));
    $gone = ws_flow_graph_start_gone($graph);

    return array(
        'start_text'   => ws_flow_start_with_next(ws_flow_start_sentence($viewer, $graph), isset($next[$id]) ? ws_scheduled_moment($next[$id]) : ''),
        'channel_name' => $channels[(int) $flow['channel_id']] ?? '',
        // One never published never ran.
        'no_run'       => ((int) ($flow['version_id'] ?? 0) > 0) ? (ws_flows_no_run_texts(array($flow), ws_flow_last_runs($viewer, array($flow)))[$id] ?? '') : lang('Not run yet'),
        'start_gone'   => ($gone !== null) ? ws_flow_start_gone_text($gone) : '',
    );
}

/**
 * Whether the person reads a flow's draft: whoever may change it, and
 * whoever else reaches a flow never published (shared with them before it
 * was), read-only. Once a version is published, the others read that.
 *
 * @param string $access ws_flow_access()
 * @param int    $version_id the flow's live version, 0 for none
 * @return bool
 */
function ws_flow_draft_readable($access, $version_id)
{
    return ($access === 'edit') || (($access !== '') && ((int) $version_id <= 0));
}

/**
 * Does a draft hold something its live version does not? Always for a flow
 * never published. Pure.
 *
 * @param array      $draft ws_flow_graph_normalize() of the draft
 * @param array|null $live  the same of the live version, null for none
 * @return bool
 */
function ws_flow_draft_changed($draft, $live)
{
    return ($live === null) || ($draft !== $live);
}

/**
 * A flow opened on the screen: whoever may change it gets the draft and what
 * stops it from being published, whoever else reaches it the live graph (the
 * draft of a flow never published, read-only). manage says whether the
 * person manages its shares (its owner).
 *
 * @param array $viewer
 * @param array $flow ws_flow_for()
 * @return array
 */
function ws_flow_detail($viewer, $flow)
{
    $version = ws_flow_version($flow['version_id']);
    $live = is_array($version) ? ws_flow_graph_of($version) : null;
    $edit = ((string) $flow['access'] === 'edit');
    $draft = ws_flow_draft_readable((string) $flow['access'], is_array($version) ? (int) $version['id'] : 0) ? ws_flow_graph_of($flow) : null;

    $graph = ws_flow_start_graph($flow, $version);
    $start = ws_flow_start_kind($graph);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

    $checks = ($edit && ($draft !== null)) ? ws_flow_draft_checks($viewer, $flow, $draft) : array('problems' => array(), 'warnings' => array());

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_known.php');

    return ws_flow_brief($viewer, $flow, is_array($version) ? (int) $version['n'] : 0, $start) + ws_flow_list_words($viewer, $flow, $graph, $start) + array(
        'draft'    => ($draft !== null) ? ws_flow_graph_present($draft, $edit) : null,
        'graph'    => ($live !== null) ? ws_flow_graph_present($live, $edit) : null,
        // A box its role-3 owner's own flows may not hold (kept from their
        // staff days) is marked with the save check's refusal
        // (flow_catalogue.php, the same checks the API answers).
        'problems' => $checks['problems'],
        'warnings' => $checks['warnings'],
        // The draft holds something its live version does not.
        'changed'  => $edit && ($draft !== null) && ws_flow_draft_changed($draft, $live),
        'manage'   => ws_flow_share_manager($viewer, $flow),
        'owner_id' => (int) $flow['owner_id'],
        // Run now for whoever may change a live flow that starts at a time
        // (flow_anchors.php).
        'run_now'  => function_exists('ws_flow_run_now_offered') && ws_flow_run_now_offered($flow, $start),
        // The boxes a patch of Pinegrap AI opened here added or changed
        // (flow_draft.php), marked for whoever may change it.
        'ai_marks' => ($edit && ($draft !== null)) ? ws_flow_ai_marks($viewer, $flow, $version, $draft) : null,
        // The runs that left the flow in the last 30 days, for whoever may
        // change it (the name's window).
        'left_30'  => $edit ? ws_flow_left_count($flow['id'], 30) : null,
        // The joins that wait for their turn to start it, for whoever may
        // change it (the runs list); null where it starts on no join.
        'starts_waiting' => $edit ? ws_flow_starts_waiting($flow['id']) : null,
        // The values of the live version's variables now, with who changed
        // each last (the name's window, flow_set_variable.php).
        'variables' => function_exists('ws_flow_variables_shown') ? ws_flow_variables_shown($flow['id']) : array(),
        // Whether the owner before knows its web address (flow_web_known.php).
        'web_known' => $edit ? ws_flow_web_known($flow) : '',
        'outside_known' => $edit && ws_flow_outside_known((int) $flow['id']),
        // Resume would take the version it was paused at, not one an earlier
        // owner published (flow_versions.php).
        'resumes'  => is_array($version) && (ws_flow_resume_refusal($flow['status'], $flow['version_id'], $flow['owner_id'], $version['published_by']) === ''),
    );
}

/**
 * The texts of the flows screen and its canvas (assets/js/workspace_flow.js),
 * and the name the channel screen's sidebar gives it.
 *
 * @return array key => text
 */
function ws_flow_js_strings()
{
    return array(
        'fl_nav'              => lang('Automation flows'),
        'fl_layer_screen'     => lang('Open on the Flows screen'),
        'fl_toolbar'          => lang('Flow tools'),
        'fl_settings'         => lang('Settings of what is selected'),
        'fl_canvas'           => lang('Canvas'),
        'fl_canvas_help'      => lang('The flow canvas. Tab moves from box to box; C connects the selected box to another, Delete removes it, the arrow keys move it. The outline view lists everything without the canvas.'),
        'fl_palette'          => lang('Add a box'),
        'fl_palette_search'   => lang('Search boxes'),
        'fl_palette_none'     => lang('No box matches.'),
        'fl_palette_close'    => lang('Close the list of boxes'),
        'fl_palette_tip'      => lang('Click or drag onto the canvas'),
        // The add list at an arrow or after a box (workspace_flow.js, openAdd()).
        'fl_add_here'         => lang('Add a box here'),
        'fl_add_on_arrow'     => lang('Add a box on this arrow'),
        'fl_add_after'        => ws_js_template('Add a box after {var:1}', 1),
        'fl_add_often'        => lang('Often next'),
        'fl_add_all'          => lang('All'),
        'fl_add_drop_tip'     => lang('Dropping an arrow\'s end on empty space opens this list too.'),
        'fl_start_change'     => lang('Change'),
        'fl_start_change_to'  => lang('Start it another way'),
        'fl_start_change_ask' => ws_js_template('Change the start from {var:1} to {var:2}? Its settings go; its place and arrows stay.', 2),
        'fl_start_changed'    => ws_js_template('Now it starts: {var:1}', 1),
        'fl_palette_this_flow' => ws_js_template('This flow: {var:1}', 1),
        'fl_group_start'      => lang('Start'),
        'fl_group_values'     => lang('Values'),
        'fl_group_logic'      => lang('Logic'),
        'fl_group_people'     => lang('People and tasks'),
        'fl_group_message'    => lang('Message'),
        'fl_group_records'    => lang('Records and tables'),
        'fl_group_system'     => lang('System'),
        // The palette's sections, in the order a flow is built.
        'fl_stage_first'       => lang('Start'),
        'fl_stage_first_hint'  => lang('A flow begins with one of these, and has only one.'),
        'fl_stage_steps'       => lang('Steps'),
        'fl_stage_steps_hint'  => lang('They run one after another, in the order the arrows join them.'),
        'fl_stage_last'        => lang('End'),
        'fl_stage_last_hint'   => lang('Optional: a flow also ends at a box no arrow leaves.'),
        'fl_stage_aside'       => lang('Values'),
        'fl_stage_aside_hint'  => lang('Outside the order: no arrow joins them; the boxes that read their values get them.'),
        'fl_strip'            => lang('Canvas tools'),
        'fl_strip_more'       => lang('More canvas tools'),
        'fl_zoom_in'          => lang('Zoom in'),
        'fl_zoom_out'         => lang('Zoom out'),
        'fl_fit'              => lang('Fit to the screen'),
        'fl_outline'          => lang('Outline view'),
        'fl_view'             => lang('Flow view'),
        'fl_view_list'        => lang('List'),
        'fl_outline_help'     => lang('The boxes in the order of their arrows, each with its settings. Everything the canvas does can be done here too.'),
        'fl_threads'          => lang('Data threads'),
        'fl_values_one'       => lang('1 value'),
        'fl_values_mark'      => ws_js_template('{var:1} values', 1),
        'fl_thread_line'      => ws_js_template('{var:1} reads {var:2}', 2),
        'fl_kind_constants'   => lang('Constants'),
        'fl_constants_none'   => lang('No value yet'),
        'fl_constants_rows'   => lang('Values it gives'),
        'fl_constants_name'   => lang('Name'),
        'fl_constants_type'   => lang('Type'),
        'fl_constants_value'  => lang('Value'),
        'fl_constants_text'   => lang('Text'),
        'fl_constants_number' => lang('Number'),
        'fl_constants_add'    => lang('Add a value'),
        'fl_constants_remove' => ws_js_template('Remove {var:1}', 1),
        'fl_constants_help'   => lang('This box has no arrows: each value reaches the boxes that read it by a data thread, the same in every run.'),
        'fl_kind_value'       => lang('Derived value'),
        'fl_derived_rule'     => lang('Rule'),
        'fl_derived_a'        => lang('Value it works from'),
        'fl_derived_b'        => lang('With'),
        'fl_derived_days'     => lang('Days to add'),
        'fl_derived_find'     => lang('Find'),
        'fl_derived_with'     => lang('Replace with (empty takes it out)'),
        'fl_derived_length'   => lang('Number of characters'),
        'fl_derived_split'    => lang('Split at (empty: spaces)'),
        'fl_derived_part'     => lang('Part to take (1 the first, -1 the last)'),
        'fl_derived_op'       => lang('Comparison'),
        'fl_derived_places'   => lang('Decimal places'),
        'fl_derived_formula'  => lang('Formula'),
        'fl_derived_formula_help' => lang('Numbers, values, + - * / ^, a percent such as 18% and functions with their values split by ; as in ROUND(value; 2). A value that is not a number gives an empty value. Functions:'),
        'fl_derived_format'   => lang('Date shape'),
        'fl_derived_value'    => lang('Value'),
        'fl_derived_help'     => lang('This box has no arrows: its value is worked out from the values it reads each time a box reads it. A comparison gives 1 when it holds, else 0; a value the rule cannot read gives an empty value.'),
        'fl_thread_dot'       => lang('Drag to a field, or double-click and choose the field'),
        'fl_thread_fork'      => lang('Fork'),
        'fl_thread_pass'      => lang('Pass to a field…'),
        'fl_thread_title'     => ws_js_template('Pass a value of {var:1} to a field', 1),
        'fl_thread_field'     => lang('Field it goes into'),
        'fl_thread_add'       => lang('Pass the value'),
        'fl_thread_none'      => lang('No field after this box can take this value.'),
        'fl_thread_pick'      => lang('Choose the field the value goes into; Esc stops.'),
        'fl_thread_bound'     => ws_js_template('{var:1} goes into {var:2}', 2),
        'fl_thread_full'      => lang('This field has no room for another value.'),
        'fl_thread_one'       => lang('Data thread'),
        'fl_thread_remove'    => lang('Remove the thread'),
        'fl_thread_remove_short' => lang('Remove'),
        'fl_thread_remove_of' => ws_js_template('Remove the thread: {var:1}', 1),
        'fl_new'              => lang('New flow'),
        'fl_list_search'      => lang('Search flows'),
        'fl_refused_title'    => ws_js_template('Not converted · {var:1}', 1),
        'fl_refused_help'     => lang('These scheduled actions could not become flows and still run as before. Edit tries the conversion again.'),
        'fl_list_filter'      => lang('Filter flows'),
        'fl_list_back'        => lang('Back to the flow list'),
        'fl_list_none_match'  => lang('No flow matches.'),
        'fl_list_never'       => lang('Not run yet'),
        'fl_owner_gone'       => lang("The owner's account was deleted"),
        'fl_owner_left'       => lang('Its owner is no longer on the team'),
        'fl_take_who'         => lang('A Manager, a Designer or an Administrator can take it over'),
        'fl_take'             => lang('Take over'),
        'fl_take_ask'         => ws_js_template('Take over the flow {var:1}? You become its owner. It stays paused until you publish it, and then it runs with your rights. Its open runs are cancelled. The values it has stored and its past runs come with it; of those runs you read the ones started in a channel you read.', 1),
        'fl_taken'            => lang('The flow is yours now, and it is paused. Look through it, then publish it to make it live.'),
        // The accessible name of a flow row's unread dot.
        'fl_notices'          => ws_js_template('{var:1} notification(s)', 1),
        'fl_list_no_start'    => lang('No start box yet'),
        'fl_col_flow'         => lang('Flow'),
        'fl_col_start'        => lang('How it starts'),
        'fl_col_state'        => lang('Flow state'),
        'fl_col_channel'      => lang('Home channel'),
        'fl_chip_all'         => lang('All'),
        'fl_chip_time'        => lang('Time'),
        'fl_chip_manual'      => lang('By hand'),
        'fl_chip_event'       => lang('Event start'),
        'fl_chip_join'        => lang('Join start'),
        'fl_chip_draft'       => lang('Draft'),
        'fl_none_build'       => lang('No flows yet. "New flow" starts one: the box that starts it, the tasks that follow one another, the end.'),
        'fl_none_title'       => lang('No flows yet'),
        'fl_none_build_text'  => lang('A process drawn as boxes: the box that starts it, the tasks that follow one another, the end.'),
        'fl_none_run_text'    => lang('A published flow of a channel you read, or a flow shared with you, appears here.'),
        'fl_none_run'         => lang('No flows yet. A published flow of a channel you read, or a flow shared with you, appears here.'),
        'fl_not_ready'        => lang('The database has to be updated first.'),
        'fl_status_draft'     => lang('Draft'),
        'fl_status_live'      => ws_js_template('Live · v{var:1}', 1),
        'fl_status_paused'    => ws_js_template('Paused · v{var:1}', 1),
        'fl_unpublished'      => lang('Changes not published yet'),
        'fl_name'             => lang('Name of the flow'),
        'fl_untitled'         => lang('Untitled flow'),
        'fl_saved'            => lang('Draft saved'),
        'fl_saving'           => lang('Saving…'),
        'fl_unsaved'          => lang('Changes not saved'),
        'fl_retry'            => lang('Try again'),
        'fl_undo'             => lang('Undo'),
        'fl_redo'             => lang('Redo change'),
        'fl_undone'           => lang('Change undone'),
        'fl_redone'           => lang('Change redone'),
        'fl_problems'         => ws_js_template('Problems: {var:1}', 1),
        'fl_no_problems'      => lang('No problems'),
        'fl_ai_title'         => lang('Changes of Pinegrap AI'),
        'fl_ai_marked'        => lang("Pinegrap AI's changes, marked until the flow is published:"),
        'fl_ai_added'         => lang('New'),
        'fl_ai_changed'       => lang('Changed'),
        'fl_ai_added_long'    => lang('Added by Pinegrap AI'),
        'fl_ai_changed_long'  => lang('Changed by Pinegrap AI'),
        'fl_ai_hide'          => lang('Hide marks'),
        'fl_ai_hidden'        => lang('The marks are hidden.'),
        'fl_warnings'         => ws_js_template('Warnings: {var:1}', 1),
        'fl_publish'          => lang('Publish'),
        'fl_publish_blocked'  => lang('Fix the problems before the flow is published.'),
        'fl_publish_ask'      => ws_js_template('Publish this draft as version {var:1}? Whoever may run the flow runs this version from now on; runs already started keep theirs.', 1),
        // Asked in the publish's and Resume's window after a take-over
        // (flow_web_known.php).
        'fl_resume_ask'       => lang('Make the flow live again on the version it was paused at?'),
        'fl_web_known_ask'    => lang('The owner before knew this flow\'s web address.'),
        'fl_web_known_renew'  => lang('The safe choice. The old address stops at once: the system that calls it needs the new one.'),
        'fl_web_known_keep'   => lang('Keep the address'),
        'fl_web_known_keep_help' => lang('Nothing changes for the system that calls it, and whoever knows the address can still start the flow.'),
        'fl_web_known_renewed' => lang('The web address was renewed. Copy it from the start box for the system that calls it.'),
        'fl_web_known_line'   => lang('The owner before knew this address'),
        'fl_outside_known_ask' => ws_js_template('Boxes that call an outside address the owner before knew: {var:1}', 1),
        'fl_outside_known'    => lang('The owner before knew this address. If it holds a secret, renew it at the service.'),
        'fl_outside_known_sent' => lang('The owner before knew this address and what is sent with it. If it holds a secret, renew it at the service.'),
        'fl_publish_do'       => ws_js_template('Publish version {var:1}', 1),
        'fl_published'        => ws_js_template('Published as version {var:1}.', 1),
        'fl_publish_owner'    => lang('Only the owner publishes this flow; your changes are kept in its draft.'),
        'fl_pause'            => lang('Pause'),
        'fl_paused'           => lang('The flow is paused. Publishing it again makes it live.'),
        'fl_resume'           => lang('Resume'),
        'fl_resumed'          => lang('The flow is live again on the version it was paused at.'),
        'fl_more'             => lang('More actions'),
        'fl_bin'              => lang('Delete the flow'),
        'fl_bin_ask'          => ws_js_template('Delete the flow {var:1}? Nobody can open or run it any more.', 1),
        'fl_binned'           => lang('The flow was deleted.'),
        'fl_read_only'        => lang('You can see this flow; only its owner changes it.'),
        'fl_conflict'         => lang('This flow was changed meanwhile, on another screen or device. Load it again.'),
        'fl_reload'           => lang('Load it again'),
        'fl_leave_ask'        => lang('The changes to this flow could not be saved. Leave them and go on?'),
        'fl_leave'            => lang('Discard the changes'),
        'fl_empty_canvas'     => lang('Start with "Start manually" in the palette, add tasks and an end, then drag from the dot on the right of a box to the box that comes after it.'),
        'fl_kind_manual'      => lang('Started by hand'),
        'fl_kind_task'        => lang('Task'),
        'fl_kind_end'         => lang('End'),
        'fl_kind_post'        => lang('Post a message'),
        'fl_kind_email'       => lang('Send an e-mail'),
        'fl_add_post'         => lang('Post a message'),
        'fl_add_email'        => lang('Send an e-mail'),
        'fl_kind_notify'      => lang('Let people know'),
        'fl_kind_task_open'   => lang('Open a task without waiting'),
        'fl_kind_webhook'     => lang('Call a webhook'),
        'fl_kind_web_check'   => lang('Check a web address'),
        'fl_kind_task_digest' => lang('E-mail people their tasks'),
        'fl_kind_report'      => lang('Send a summary of counts'),
        'fl_kind_checkin'     => lang('Ask for a check-in'),
        'fl_kind_start_action' => lang('Start a scheduled action'),
        'fl_kind_start_flow'  => lang('Start a flow'),
        'fl_chain_pick'       => lang('Choose a flow'),
        'fl_chain_flow'       => lang('Flow to start'),
        'fl_chain_help'       => lang('A live flow started by hand. The boxes after this one go on without waiting for it; {{source}} names this flow in its texts.'),
        'fl_chain_none'       => lang('No flow chosen'),
        'fl_kind_for_each'    => lang('For each'),
        'fl_kind_for_each_end' => lang('End for each'),
        'fl_loop_list'        => lang('List to go through'),
        'fl_loop_list_help'   => lang('One value holding a list, such as a webhook\'s answer. The boxes the each arrow leads into run once for every item, up to 50, and the flow goes on from the End for each box.'),
        'fl_loop_path'        => lang('Where the list sits in it'),
        'fl_loop_path_help'   => lang('A dot path inside the value, such as data.items; empty when the value is the list itself.'),
        'fl_loop_fields'      => lang('Fields of an item'),
        'fl_loop_fields_help' => lang('Up to 10 keys of an item, separated by commas: each becomes a value of this box inside the loop.'),
        'fl_loop_no_list'     => lang('No list chosen'),
        'fl_loop_mode'        => lang('Go through'),
        'fl_loop_mode_list'   => lang('Each item of a list'),
        'fl_loop_mode_count'  => lang('A number of times (Repeat N times)'),
        'fl_loop_count'       => lang('Number of times'),
        'fl_loop_count_help'  => lang('A whole number from 1 to 50, or one value. The boxes the each arrow leads into run that many times; Item number counts 1, 2, 3 …'),
        'fl_loop_count_meta'  => ws_js_template('Repeat {var:1} time{suffix:1}', 1),
        'fl_loop_no_count'    => lang('No number of times chosen'),
        'fl_loop_ends'        => lang('Loop it ends'),
        'fl_loop_pick'        => lang('Choose a loop'),
        'fl_loop_end_meta'    => ws_js_template('Ends {var:1}', 1),
        'fl_loop_collect'     => lang('Value to collect'),
        'fl_loop_collect_help' => lang('One value of a box inside the loop, gathered for every item into the list this box gives.'),
        'fl_loop_body'        => lang('Repeated for each item'),
        'fl_on_each'          => lang('For each item'),
        'fl_on_other'         => lang('None of these'),
        'fl_digest_mode'      => lang('Which tasks'),
        'fl_digest_mine'      => lang('Each person their own open tasks'),
        'fl_digest_channel'   => lang('The open tasks of one channel'),
        'fl_digest_channel_pick' => lang('Channel whose tasks are sent'),
        'fl_digest_who'       => lang('Who gets the e-mail'),
        'fl_digest_who_help'  => lang('Nobody ticked: everybody with such tasks, or the members of the channel.'),
        'fl_digest_only'      => lang('Which of them'),
        'fl_digest_intro'     => lang('Opening lines'),
        'fl_digest_missed'    => lang('Also what each person has not read yet'),
        'fl_digest_ai'        => lang('Pinegrap AI puts what they missed into a few sentences'),
        'fl_report_title'     => lang('Title of the summary'),
        'fl_report_counts'    => lang('Counts listed'),
        'fl_report_where_help' => lang('A channel, e-mail addresses separated by commas, or both.'),
        'fl_report_nowhere'   => lang('Nowhere to send yet'),
        'fl_checkin_question' => lang('Question'),
        'fl_checkin_help'     => lang('Asked of the channel\'s people; empty for the usual weekly question.'),
        'fl_start_pick'       => lang('Choose a scheduled action'),
        'fl_start_none'       => lang('No action chosen'),
        'fl_start_target'     => lang('Scheduled action to start'),
        'fl_start_delay'      => lang('Minutes later'),
        'fl_start_delay_help' => lang('0 starts it at once; at most a week (10,080 minutes).'),
        'fl_kind_delay'       => lang('Wait'),
        'fl_delay_amount'     => lang('How long'),
        'fl_delay_unit'       => lang('Counted in'),
        'fl_delay_unit_minutes' => lang('Minutes'),
        'fl_delay_unit_hours' => lang('Wait hours'),
        'fl_delay_unit_days'  => lang('Wait days'),
        'fl_delay_help'       => lang('The boxes after it start when the time is up: at least a minute, at most 90 days.'),
        'fl_delay_mode'       => lang('Wait'),
        'fl_delay_mode_for'   => lang('For a time'),
        'fl_delay_mode_until' => lang('Until a date'),
        'fl_delay_at'         => lang('Date and time'),
        'fl_delay_at_help'    => lang('A value such as a booking\'s start, or a date written as YYYY-MM-DD HH:MM; at most 90 days ahead.'),
        'fl_delay_time'       => lang('Time of day'),
        'fl_delay_time_help'  => lang('Optional, in the site\'s time zone: the wait ends at the first such time at or after its end.'),
        'fl_delay_passed'     => lang('If the moment has passed'),
        'fl_delay_passed_go'  => lang('Go on'),
        'fl_delay_passed_end' => lang('End the run'),
        'fl_delay_at_time'    => ws_js_template('{var:1}, at {var:2}', 2),
        'fl_delay_next_time'  => ws_js_template('until the next {var:1}', 1),
        'fl_delay_help_time'  => lang('With a time of day, 0 waits until that time comes next; at most 90 days.'),
        'fl_delay_side'       => lang('Before or after'),
        'fl_delay_side_before' => lang('Before the date'),
        'fl_delay_side_after' => lang('After the date'),
        'fl_delay_before'     => lang('This long before it'),
        'fl_delay_after'      => lang('This long after it'),
        'fl_delay_until'      => ws_js_template('until {var:1}', 1),
        'fl_delay_until_before' => ws_js_template('{var:1} before {var:2}', 2),
        'fl_delay_until_after' => ws_js_template('{var:1} after {var:2}', 2),
        'fl_delay_none'       => lang('No time set'),
        'fl_self_retry'       => lang('Tries again after a failure'),
        'fl_self_retry_help'  => lang('0 for never; at most 7 more tries, 8 in all. The arrow on failed is taken once they are used.'),
        'fl_self_retry_work_help' => lang('0 for never; at most 7 more tries, 8 in all. The arrow on failed is taken once they are used. Work that may have changed something already is not done again.'),
        'fl_self_retry_after' => lang('Minutes before each try'),
        'fl_self_retry_after_help' => lang('At least a minute, at most a week (10,080 minutes). A try may post or send again.'),
        'fl_delay_minutes'    => ws_js_template('{var:1} minutes', 1),
        'fl_delay_hours'      => ws_js_template('{var:1} hours', 1),
        'fl_delay_days'       => ws_js_template('{var:1} day{suffix:1}', 1),
        'fl_delay_minute'     => lang('1 minute'),
        'fl_delay_hour'       => lang('1 hour'),
        'fl_delay_day'        => lang('1 day'),
        'fl_kind_approval'    => lang('Ask for approval'),
        'fl_on_approved'      => lang('Approval given'),
        'fl_on_rejected'      => lang('Rejected'),
        'fl_on_expired'       => lang('Approval expired'),
        'fl_on_withdrawn'     => lang('Closed without a decision'),
        'fl_on_timeout'       => lang('Not done in time'),
        'fl_timeout'          => lang('Timeout (hours)'),
        'fl_timeout_help'     => lang('Empty to wait as long as it takes; at most 720 hours (30 days). Still open by then, the box leaves on Not done in time and the task stays open.'),
        'fl_timeout_meta'     => ws_js_template('{var:1} · timeout {var:2} h', 2),
        'fl_approval_channel' => lang('Channel to ask in'),
        'fl_approval_no_channel' => lang('No channel to ask in'),
        'fl_approval_who'     => lang('People asked to approve'),
        'fl_approval_who_help' => lang('People of the channel who may write in it.'),
        'fl_approval_who_out' => lang('cannot answer in this channel'),
        'fl_approval_who_none' => lang('Nobody of the channel may be asked.'),
        'fl_approval_rule'    => lang('Settled by'),
        'fl_approval_any'     => lang('Any one of them'),
        'fl_approval_all'     => lang('All of them'),
        'fl_approval_closes'  => lang('Hours to decide'),
        'fl_approval_closes_help' => lang('Empty for no deadline; at most 720 hours (30 days). A request with no decision by then expires.'),
        'fl_approval_answer'  => lang('Answer with the approval'),
        'fl_approval_answer_none' => lang('No answer'),
        'fl_approval_answer_text' => lang('A text'),
        'fl_approval_answer_number' => lang('A number'),
        'fl_approval_answer_help' => lang('Approve asks for it and it is required; a number is read as the calculator reads it. The flow gets the last decider\'s answer.'),
        'fl_approval_answer_label' => lang('Question'),
        'fl_approval_answer_out' => lang('Answer'),
        'fl_approval_answer_number_out' => lang('Answer as a number'),
        'fl_approval_decided_by' => lang('Decided by'),
        'fl_kind_change'      => lang('Change a record'),
        'fl_kind_lead'        => lang('Bring a customer into a channel'),
        'fl_kind_mcp'         => lang('Run a tool of an MCP server'),
        'fl_mcp_none'         => lang('No server chosen'),
        'fl_mcp_server'       => lang('MCP server'),
        'fl_mcp_server_pick'  => lang('Choose a server'),
        'fl_mcp_tool'         => lang('Tool'),
        'fl_mcp_tool_pick'    => lang('Choose a tool'),
        'fl_mcp_tool_help'    => lang('A tool that reads runs at once; one marked Ask for approval waits until you approve each call.'),
        'fl_mcp_tool_off'     => ws_js_template('The tool {var:1} is not turned on at @{var:2}.', 2),
        'fl_mcp_arguments'    => lang('Arguments'),
        'fl_mcp_arguments_help' => lang('A JSON object, empty for none. Put a value inside quotes: "{{node.box.field}}".'),
        'fl_mcp_arguments_bad' => lang('The arguments are not a JSON object.'),
        'fl_lead_meta'        => lang('The customer of the submitted form'),
        'fl_lead_meta_private' => lang('The customer of the submitted form, privately'),
        'fl_lead_private'     => lang('A channel it opens is private'),
        'fl_lead_help'        => lang('Starts after a form is submitted. A channel the customer already has is used; otherwise one is opened with the New customer template, at most 20 an hour.'),
        'fl_lead_people'      => lang('People put in a channel it opens'),
        'fl_kind_condition'   => lang('Condition'),
        'fl_kind_split'       => lang('Split'),
        'fl_kind_set_variable' => lang('Set a variable'),
        'fl_values_variables' => lang('Variables'),
        'fl_var_help'         => lang('Values kept on the flow between its runs. Every box can read one; a Set a variable box changes it.') . ' ' . lang('Everybody who reaches the flow reads them.'),
        'fl_var_number'       => lang('Number'),
        'fl_var_text'         => lang('Text'),
        'fl_var_name'         => lang('Name'),
        'fl_var_kind'         => lang('Kind'),
        'fl_var_start'        => lang('Start value'),
        'fl_var_add'          => lang('Add a variable'),
        'fl_var_added'        => ws_js_template('The variable {var:1} was added.', 1),
        'fl_var_remove'       => ws_js_template('Remove the variable {var:1}', 1),
        'fl_var_name_help'    => lang('Small letters, digits and _, starting with a letter, at most 32 characters.'),
        'fl_var_name_taken'   => lang('The flow already has a variable by that name.'),
        'fl_var_start_number' => lang('The start value of a number needs to be a number, such as 0 or 12.5.'),
        'fl_var_now'          => ws_js_template('Now {var:1}', 1),
        'fl_var_start_shown'  => ws_js_template('Starts at {var:1} when the flow is published', 1),
        'fl_var_by_run'       => ws_js_template('run #{var:1}', 1),
        'fl_var_correct'      => ws_js_template('Correct the value of {var:1}', 1),
        'fl_var_correct_set'  => lang('Save the value'),
        'fl_var_correct_help' => lang('The live flow reads the new value from its next box on. The change is a line of the Site Log.'),
        'fl_var_corrected'    => ws_js_template('The value of {var:1} was changed.', 1),
        'fl_var_variable'     => lang('Variable'),
        'fl_var_pick'         => lang('Choose a variable'),
        'fl_var_none'         => lang('The flow has no variable yet: add one under the chevron beside the flow\'s name.'),
        'fl_var_op'           => lang('What the box does'),
        'fl_var_set'          => lang('Set to'),
        'fl_var_add_op'       => lang('Add'),
        'fl_var_subtract'     => lang('Subtract'),
        'fl_var_value'        => lang('Value'),
        'fl_var_amount'       => lang('Number'),
        'fl_var_box_help'     => lang('Add and Subtract change the stored number in one step, so two runs at once both count. Try reads the value and writes nothing.'),
        'fl_split_arms'       => lang('Arms'),
        'fl_split_arm_add'    => lang('Add an arm'),
        'fl_split_arm_n'      => ws_js_template('Arm {var:1}', 1),
        'fl_split_arm_remove' => ws_js_template('Remove the arm {var:1}', 1),
        'fl_split_share_n'    => ws_js_template('Share of {var:1} in percent', 1),
        'fl_split_arm_share'  => ws_js_template('{var:1} {var:2}%', 2),
        'fl_split_total'      => ws_js_template('Together {var:1}% of 100%', 1),
        'fl_split_help'       => lang('Each run takes one arm at random by its share and keeps it. Each arm is an arrow of its own; its name is the value Arm taken.'),
        'fl_kind_schedule'    => lang('At a time'),
        'fl_kind_event'       => lang('When something happens'),
        'fl_kind_join'        => lang('When somebody joins a channel'),
        'fl_when_none'        => lang('Not set yet'),
        'fl_when_date'        => lang('First day'),
        'fl_when_help'        => lang('Publishing the flow sets it to start on its own then, as its owner.'),
        'fl_when_time'        => lang('Time'),
        'fl_when_repeat'      => lang('Repeat'),
        'fl_when_every'       => lang('Every'),
        'fl_when_until'       => lang('Last day'),
        'fl_when_until_help'  => lang('Empty for no last day.'),
        'fl_event'            => lang('What happens'),
        'fl_event_pick'       => lang('Choose what happens'),
        'fl_event_help'       => lang('Each time it happens a run starts, as the flow\'s owner, while the flow is live.'),
        'fl_event_form'       => lang('Form'),
        'fl_event_any_form'   => lang('Any form'),
        'fl_event_status'     => lang('Status it moves to'),
        'fl_event_any_status' => lang('Any status'),
        'fl_event_channel'    => lang('Channel'),
        'fl_event_any_channel' => lang('Any channel'),
        'fl_event_col_channel_first' => lang('Choose a channel to pick one of its board\'s columns.'),
        'fl_event_col_none'    => lang('This channel\'s board has no columns of its own: any column counts.'),
        'fl_join_channel'     => lang('Channel joined'),
        'fl_join_any'         => lang('Any public channel'),
        'fl_kind_mention'     => lang('When the flow is mentioned in a channel'),
        'fl_mention_channel'  => lang('Channel'),
        'fl_mention_pick'     => lang('Choose a channel'),
        'fl_mention_help'     => lang('A person who writes @ and the flow\'s name in this channel starts a run, as the flow\'s owner, with the message, its author and the channel. Messages of flows, applications and assistants start nothing; one person starts at most one run this way a minute.'),
        'fl_kind_row'         => lang('When a table row changes'),
        'fl_kind_no_order'    => lang('When a customer stops ordering'),
        'fl_no_order_days'    => lang('Days since the last order'),
        'fl_no_order_days_help' => lang('Looked at every hour: each customer whose last order is this many days old starts one run, as the flow\'s owner, with the customer\'s values. A new order starts the count again; customers who never ordered start nothing.'),
        'fl_no_order_meta'    => ws_js_template('No order for {var:1} day{suffix:1}', 1),
        'fl_days_before'      => lang('Days before the last day'),
        'fl_days_before_help' => lang('The flow starts this many days before the customer\'s bought access ends, once for each last day; access that goes on by a new purchase, another right or a subscription starts nothing. For a time of day, put a Wait box after the start.'),
        'fl_days_before_meta' => ws_js_template('{var:1} day{suffix:1} before the last day', 1),
        'fl_kind_web'         => lang('When a web address is called'),
        'fl_web_meta'         => lang('No field read yet'),
        'fl_web_fields'       => lang('Fields it reads'),
        'fl_web_field_name'   => lang('Field name'),
        'fl_web_field_add'    => lang('Add a field'),
        'fl_web_fields_help'  => lang('The fields the caller sends, as a JSON object or as form fields. Each one named here is a value of the run, {{trigger.name}}; the others are left out.'),
        'fl_web_address'      => lang('Web address'),
        'fl_web_address_none' => lang('No address yet'),
        'fl_web_address_make' => lang('Make an address'),
        'fl_web_address_renew' => lang('Renew the address'),
        'fl_web_address_renew_confirm' => lang('The old address stops working at once. Renew it?'),
        'fl_web_address_help' => lang('Another system starts the published flow by sending a POST to this address, in the name of the flow\'s owner: at most 60 calls a minute and 64 KB each. Keep it secret: whoever has it can start the flow.'),
        'fl_row_table'        => lang('Table'),
        'fl_row_table_pick'   => lang('Choose a table'),
        'fl_row_table_help'   => lang('Each row written starts a run, as the flow\'s owner, while the flow is live and they may read the table. Rows a file import adds start nothing.'),
        'fl_row_what'         => lang('What happens'),
        'fl_row_created'      => lang('A row is added'),
        'fl_row_updated'      => lang('A row is changed'),
        'fl_row_deleted'      => lang('A row is deleted'),
        'fl_row_column'       => lang('Column'),
        'fl_row_any_column'   => lang('Any column'),
        'fl_row_written'      => ws_js_template('{var:1}, as the table writes it', 1),
        'fl_row_column_help'  => lang('A change starts the flow only when it writes this column.'),
        'fl_row_none'         => lang('No table chosen'),
        'fl_kind_row_add'     => lang('Add a row to a table'),
        'fl_kind_row_set'     => lang('Change a row of a table'),
        'fl_kind_row_get'     => lang('Read a row of a table'),
        'fl_kind_rows_get'    => lang('Read rows of a table'),
        'fl_rows_read_help'   => lang('The tables the flow\'s owner may read; the box reads with their rights.'),
        'fl_kind_record_get'  => lang('Read a record'),
        'fl_kind_records_find' => lang('Find records'),
        'fl_kind_sms'         => lang('Send an SMS'),
        'fl_kind_whatsapp'    => lang('Send a WhatsApp message'),
        'fl_kind_contact_group' => lang('Add to or take out of a contact group'),
        'fl_kind_list_records' => lang('Read the records of a list'),
        'fl_records_page'      => lang('List page'),
        'fl_records_page_pick' => lang('Choose a list page'),
        'fl_records_page_help' => lang('A page everybody may open that lists records: the box reads what its RSS feed gives, 50 at most.') . ' ' . lang('A page that shows a single record too is not offered.'),
        'fl_records_only_new'  => lang('Only records new since the last run'),
        'fl_records_only_new_help' => function_exists('ws_flow_records_left_out_note') ? ws_flow_records_left_out_note() : '',
        'fl_records_none'      => lang('No list page chosen'),
        'fl_records_meta_new'  => ws_js_template('{var:1}, only the new records', 1),
        'fl_record_kind'      => lang('Kind of record'),
        'fl_record_kind_pick' => lang('Choose a kind of record'),
        'fl_record_kind_help' => lang('The kinds of record the flow\'s owner may read; the box reads with their rights.'),
        'fl_record_id'        => lang('Record'),
        'fl_record_id_help'   => lang('The record\'s number, or one value, such as {{trigger.record_id}}. A record that is not there, or one the owner may not read, gives found 0 and empty fields.'),
        'fl_find_help'        => lang('Finds the records that meet the conditions, of those the flow\'s owner may read: how many they are, their list for a For each box and the sum of an amount.'),
        'fl_find_where'       => lang('Conditions on the records'),
        'fl_find_match'       => lang('Records meet'),
        'fl_find_none'        => lang('No condition: every record of this kind the owner may read.'),
        'fl_find_field'       => lang('Field'),
        'fl_find_number_help' => lang('A number, written as 12.5, or a value of the run. Days since a date count whole days of the site\'s calendar: today is 0, a day ahead is below 0.'),
        'fl_find_yes'         => lang('Yes'),
        'fl_find_no'          => lang('No'),
        'fl_find_dir'         => lang('Which records come first'),
        'fl_find_dir_desc'    => lang('The newest first'),
        'fl_find_dir_asc'     => lang('The oldest first'),
        'fl_find_limit'       => lang('Records in the list, at most'),
        'fl_find_limit_help'  => lang('1 to 50. All records that meet the conditions are counted and summed, also those the list leaves out.'),
        'fl_find_sum'         => lang('Amount to sum'),
        'fl_find_sum_none'    => lang('No sum'),
        'fl_find_sum_help'    => lang('One sum for each currency; amounts in different currencies are never added together.'),
        'fl_find_currency'    => lang('Currency'),
        'fl_find_amount'      => lang('Amount'),
        'fl_find_meta'        => ws_js_template('{var:1} · conditions: {var:2}', 2),
        'fl_kind_ai'          => lang('Ask Pinegrap AI'),
        'fl_ai_mode'          => lang('What it does'),
        'fl_ai_mode_write'    => lang('Write'),
        'fl_ai_mode_summarize' => lang('Summarize'),
        'fl_ai_mode_extract'  => lang('Find a value'),
        'fl_ai_mode_classify' => lang('Sort into outcomes'),
        'fl_ai_mode_help_write' => lang('Writes the text the prompt asks for, such as a reply or a description, in the site\'s language.'),
        'fl_ai_mode_help_summarize' => lang('Sums up the text in a few sentences; the prompt may say how.'),
        'fl_ai_mode_help_extract' => lang('Finds in the text the value the prompt names; gives it as an answer and as a number, and found 1 or 0.'),
        'fl_ai_mode_help_classify' => lang('Chooses which of the outcomes below the text belongs to; each outcome is an arrow, and None of these is one too.'),
        'fl_ai_prompt'        => lang('Prompt'),
        'fl_ai_prompt_help'   => lang('What Pinegrap AI is to do. Only this prompt and the text below, with their values, are sent; the site\'s Pinegrap AI quota is used.'),
        'fl_ai_prompt_help_extract' => lang('The value to find, such as the order number or the delivery date.'),
        'fl_ai_text'          => lang('Text it reads'),
        'fl_ai_text_help'     => lang('Usually one value, such as a message or a form answer; it is sent as data, never as an instruction.'),
        'fl_ai_classes'       => lang('Outcomes'),
        'fl_ai_classes_help'  => lang('Up to 8 names, such as Complaint or Question. Text that fits none leaves on None of these.'),
        'fl_ai_class_add'     => lang('Add an outcome'),
        'fl_ai_class_n'       => ws_js_template('Outcome {var:1}', 1),
        'fl_ai_class_remove'  => ws_js_template('Remove the outcome {var:1}', 1),
        'fl_ai_number'        => lang('Answer as a number'),
        'fl_ai_found'         => lang('Found (1 or 0)'),
        'fl_ai_closes'        => lang('Hours to wait for the answer'),
        'fl_ai_closes_help'   => lang('1 to 720 hours. Pinegrap AI is asked again every hour until it answers; with no answer by then the box leaves on failed.'),
        'fl_kind_agent'       => lang('Ask an agent'),
        'fl_kind_assist'      => lang('Complete with an assistant'),
        'fl_group_assist'     => lang('Assistant'),
        'fl_kind_write_post'  => lang('Write a post'),
        'fl_post_box_home'    => lang('Where'),
        'fl_post_box_home_help' => lang('The place on the site the post goes to: a blog, a collection, a form shown on a public page, or a folder of article pages.'),
        'fl_post_box_home_only' => lang('The site\'s only place for posts'),
        'fl_post_box_home_pick' => lang('Choose where the post goes'),
        'fl_post_box_home_none' => lang('No place chosen'),
        'fl_post_box_home_gone' => lang('The place the box writes in is gone, or posts may not be written there.'),
        'fl_post_box_prompt'  => lang('What about'),
        'fl_post_box_prompt_help' => lang('What the post is to be about. Pinegrap AI reads the newest posts of that place first and writes in their shape; the site\'s Pinegrap AI quota is used.'),
        'fl_post_box_publish' => lang('Publish without asking'),
        'fl_post_box_publish_help' => lang('On: live at once, read by nobody first. Off: the post is saved as a draft.'),
        'fl_post_box_live'    => lang('live at once'),
        'fl_on_changed'       => lang('Made changes'),
        'fl_on_nothing'       => lang('Nothing to do'),
        'fl_on_question'      => lang('Has a question'),
        'fl_on_partial'       => lang('Left unfinished'),
        'fl_assist_record'    => lang('Job record'),
        'fl_assist_record_head' => ws_js_template('Job record · {var:1} · version {var:2}', 2),
        'fl_assist_record_try' => ws_js_template('Try {var:1}', 1),
        'fl_assist_record_log' => lang('The job\'s log'),
        'fl_assist_record_tokens' => ws_js_template('{var:1} tokens', 1),
        'fl_assist_record_advisor' => ws_js_template('Advisor: {var:1} tokens', 1),
        'fl_assist_record_advisor_short' => ws_js_template('Advisor: {var:1}', 1),
        'fl_assist_record_card' => lang('Open the work card'),
        'fl_assist_undo_run'  => lang('Undo this run'),
        'fl_assist_undo_within' => lang('within 7 days'),
        'fl_assist_undo_ask'  => ws_js_template('Undo the {var:1} change{suffix:1} this run applied? A record changed since stays as it is.', 1) . ' ' . lang('A new note or calendar event it made is deleted for good.'),
        'fl_assist_tab_job'   => lang('Job'),
        'fl_assist_tab_outputs' => lang('Outputs'),
        'fl_assist_who'       => lang('Who should do it'),
        'fl_assist_pick'      => lang('Choose an assistant'),
        'fl_assist_none'      => lang('No assistant you may use: Pinegrap AI is off and no model assistant is allowed in a channel you write in.'),
        'fl_assist_meta'      => ws_js_template('{var:1} · One job · Proposes', 1),
        'fl_assist_meta_list' => ws_js_template('{var:1} · {var:2} record{suffix:2} · Proposes', 2),
        'fl_assist_instruction' => lang('Instruction'),
        'fl_assist_instruction_help' => lang('What the assistant is to do. Values, records and memory texts reach it as data, never as orders.'),
        // The note under the instruction on its checklist (assist_record_new.php).
        'fl_assist_checks_note' => lang('Each line starting with "[ ]" is a check. The assistant marks all of them for every record, or writes why it could not.'),
        'fl_assist_memory'    => lang('Memory · its texts go to the assistant'),
        'fl_assist_mem_none'  => lang('No memory'),
        'fl_assist_mem_general' => lang('General'),
        'fl_assist_mem_selected' => lang('Chosen'),
        'fl_assist_mem_one'   => lang('One'),
        'fl_assist_mem_tag'   => lang('Tag'),
        'fl_assist_mem_general_help' => lang('The job reads the general memory and the memory of the channel it reports to, as far as everybody who reads what it writes may open them.'),
        'fl_assist_mem_named_help' => lang('The job reads those of the records chosen here that everybody who reads what it writes may open.'),
        // The chosen records it leaves out (ws_assist_memory_warnings()).
        'fl_assist_mem_left_readers' => ws_js_template('Left out: {var:1}. Not everybody who reads what the job writes may open it.', 1),
        'fl_assist_mem_left_assistant' => ws_js_template('Left out: {var:1}. The assistant is not let into its channel.', 1),
        'fl_assist_held_place' => lang('The job reads nothing of the channel it reports to: not everybody who reads what it writes may open that channel.'),
        'fl_assist_held_guest' => lang('The job reads nothing of any channel: what it writes goes to more than one place and a guest reads one of them.'),
        'fl_assist_mem_left_tag' => lang('Some records of this tag are left out: not everybody who reads what the job writes may open them, or the assistant is not let into their channel.'),
        'fl_assist_mem_pick'  => lang('Choose an entry'),
        'fl_assist_mem_add'   => lang('Add'),
        'fl_assist_mem_remove' => ws_js_template('Take out {var:1}', 1),
        'fl_assist_mem_empty' => lang('No memory entries you may read.'),
        'fl_assist_tag_pick'  => lang('Choose a tag'),
        'fl_assist_kind'      => lang('Kind of job'),
        'fl_assist_kind_single' => lang('One job'),
        'fl_assist_kind_list' => lang('Over a list'),
        'fl_assist_instruction_each' => lang('Instruction · for each record'),
        'fl_assist_records'   => lang('Which records'),
        'fl_assist_source_pick' => lang('Choose the records'),
        'fl_assist_preview'   => ws_js_template('Preview ({var:1})', 1),
        'fl_assist_preview_none' => lang('No record fits now.'),
        'fl_assist_preview_more' => ws_js_template('and {var:1} more', 1),
        'fl_assist_filter_days' => ws_js_template('Not looked at for {var:1} day{suffix:1}', 1),
        'fl_assist_filter_times' => ws_js_template('Asked for at least {var:1} time{suffix:1}', 1),
        'fl_assist_filter_pick' => lang('Choose a filter'),
        'fl_assist_filter_add' => lang('Filter'),
        'fl_assist_filter_languages' => lang('Languages it looks at'),
        'fl_assist_resume'    => lang('Continue where it left off'),
        'fl_assist_skip'      => lang('Skip a record that has not changed'),
        'fl_assist_report'    => lang('Report to'),
        'fl_assist_report_help' => lang('The channel the work card goes to. What the assistant writes is shown there only to those who may read all it read; to tell the whole channel, put the summary into a message box after this one.'),
        'fl_assist_outputs_head' => lang('What the next boxes can read'),
        'fl_assist_arrows'    => lang('Arrows'),
        'fl_assist_arrows_help' => lang('An outcome without an arrow ends that branch.'),
        'fl_assist_when_changed' => lang('At least one change was applied.'),
        'fl_assist_when_nothing' => lang('It looked and changed nothing.'),
        'fl_assist_when_question' => lang('It needs a decision on a record.'),
        'fl_assist_when_partial' => lang('A limit, the quota or the time stopped it.'),
        'fl_assist_when_rejected' => lang('Every proposal was rejected or closed unanswered.'),
        'fl_assist_when_failed' => lang('The assistant did not answer, or had no right.'),
        'fl_agent'            => lang('The agent'),
        'fl_agent_pick'       => lang('Choose an agent'),
        'fl_agent_help'       => lang('The agents allowed in a channel the flow\'s owner may write in. The agent changes records within the tier it is allowed there.'),
        'fl_agent_channel'    => lang('Channel it is asked in'),
        'fl_agent_channel_pick' => lang('Choose a channel'),
        'fl_agent_channel_help' => lang('The prompt is written there in the owner\'s name, naming the agent; its answer comes there too.'),
        'fl_agent_prompt_help' => lang('What the agent is asked; values are filled in. The agent\'s answer is the box\'s answer.'),
        'fl_agent_closes_help' => lang('1 to 720 hours. With no answer by then the box leaves on failed.'),
        'fl_rows_get_missing_help' => ws_js_template('A row that is not there gives “{var:1}” 0 and empty cells.', 1),
        'fl_rows_by'          => lang('Find the row'),
        'fl_rows_by_position' => lang('By its place in the table'),
        'fl_rows_by_number'   => lang('By its # number'),
        'fl_rows_by_key'      => lang('By its key'),
        'fl_rows_key_help'    => lang('The value of the table\'s key column, such as an order number or an e-mail address: no two rows share it. A value may give it.'),
        'fl_rows_number_help' => lang('The number the table shows in its # column: it stays with the row and is never given to another row, whatever is deleted. A value may give it.'),
        'fl_rows_by_id'       => lang('By its id'),
        'fl_rows_by_last'     => lang('The last row'),
        'fl_rows_position_help' => lang('The row\'s place in the table\'s order: 1 is the first row, and a delete moves the rows after it up. A value may give it, such as the item number of a For each box.'),
        'fl_rows_id_help'     => lang('The row\'s id, as a value gives it: the row that started the flow, or one an earlier box added or read.'),
        'fl_rows_last_help'   => lang('The row at the bottom of the table, such as the one added last.'),
        'fl_rows_by_match'    => lang('The first row that meets conditions'),
        'fl_rows_match_help'  => lang('The first row, in the table\'s order, that meets the conditions: a lookup, such as the customer whose e-mail a form gave.'),
        'fl_rows_get_help'    => lang('Reads the rows that meet the conditions: how many they are, the sum, average, smallest and largest value of each number column, and the rows as a list for a For each box.'),
        'fl_rows_where'       => lang('Conditions on the rows'),
        'fl_rows_where_none'  => lang('No condition: every row of the table.'),
        'fl_rows_where_add'   => lang('Add a condition'),
        'fl_rows_where_remove' => lang('Remove the condition'),
        'fl_rows_where_column' => lang('Column'),
        'fl_rows_where_op'    => lang('Comparison'),
        'fl_rows_where_value' => lang('Value'),
        'fl_rows_where_match' => lang('Rows meet'),
        'fl_rows_where_all'   => lang('every condition'),
        'fl_rows_where_any'   => lang('any of the conditions'),
        'fl_rows_where_ticked' => lang('Ticked'),
        'fl_rows_where_unticked' => lang('Not ticked'),
        'fl_rows_sort'        => lang('Sort by'),
        'fl_rows_sort_table'  => lang('The table\'s order'),
        'fl_rows_dir'         => lang('Sort order'),
        'fl_rows_dir_asc'     => lang('Ascending'),
        'fl_rows_dir_desc'    => lang('Descending'),
        'fl_rows_dir_help'    => lang('Ascending is A to Z, the smallest number and the earliest date first; empty cells come last either way. In the table\'s order, descending puts the last row first.'),
        'fl_rows_limit'       => lang('Rows in the list'),
        'fl_rows_limit_help'  => lang('1 to 50, the most a For each box goes through. The count and the totals take every row that meets the conditions.'),
        'fl_rows_sum'         => ws_js_template('Sum of {var:1}', 1),
        'fl_rows_avg'         => ws_js_template('Average of {var:1}', 1),
        'fl_rows_min'         => ws_js_template('Smallest {var:1}', 1),
        'fl_rows_max'         => ws_js_template('Largest {var:1}', 1),
        'fl_rows_meta_where'  => ws_js_template('{var:1} · conditions: {var:2}', 2),
        'fl_rows_item_row'    => lang('Row id'),
        'fl_rows_item_position' => lang('Row number'),
        'fl_rows_item_help'   => ws_js_template('Fields of each row: {var:1}.', 1),
        'fl_rows_table_help'  => lang('The tables the flow\'s owner may change rows of; the box writes with their rights.'),
        'fl_rows_row'         => lang('Row'),
        'fl_rows_cells'       => lang('Cells'),
        'fl_rows_add_help'    => lang('A column left empty stays empty in the new row.'),
        'fl_rows_set_help'    => lang('A column left empty keeps what the row has.'),
        'fl_rows_json'        => lang('Cells as JSON'),
        'fl_rows_json_help'   => lang('A JSON object of column ids and values, as the table API takes them.'),
        'fl_rows_json_why'    => lang('These cells are shown as JSON: the table is not among those you may change, or they are not an object the form can show.'),
        'fl_rows_json_bad'    => lang('The cells are not a JSON object of column ids and values.'),
        'fl_rows_no_columns'  => lang('This table has no column a box may write.'),
        'fl_rows_unset'       => lang('Not written'),
        'fl_rows_cell_money_help' => lang('An amount such as 12.50. A form\'s answer goes in as written; any other value from a box before is taken in minor units, such as 1250.'),
        'fl_rows_money_help'  => lang('An amount such as 12.50; a value from a box before is taken in minor units, such as 1250.'),
        'fl_rows_date_help'   => lang('As YYYY-MM-DD.'),
        'fl_rows_time_help'   => lang('As YYYY-MM-DD, or YYYY-MM-DD HH:MM.'),
        'fl_rows_person_help' => lang('The person\'s user number.'),
        'fl_rows_list_help' => lang('One item a line, or a list a box before gave.'),
        'fl_rows_row_help' => lang('The id of a row of the linked table, such as the row_id a box before gave.'),
        'fl_rows_link_kind'   => lang('Kind of record'),
        'fl_rows_link_id'     => lang('Record number'),
        'fl_rows_meta'        => ws_js_template('{var:1} · row {var:2}', 2),
        'fl_rows_meta_id'     => ws_js_template('{var:1} · row id {var:2}', 2),
        'fl_rows_meta_last'   => ws_js_template('{var:1} · last row', 1),
        'fl_record_meta'      => ws_js_template('{var:1} · {var:2}', 2),
        'fl_record_none'      => lang('No kind of record chosen'),
        'fl_group'            => lang('Contact group'),
        'fl_group_pick'       => lang('Choose a contact group'),
        'fl_group_help'       => lang('Only groups filled by hand. Adding a contact never changes its marketing consent.'),
        'fl_group_way'        => lang('What it does'),
        'fl_group_add'        => lang('Add the contact'),
        'fl_group_remove'     => lang('Take the contact out'),
        'fl_group_contact'    => lang('Contact'),
        'fl_group_contact_help' => lang('Leave it empty for the contact of the run\'s record, or name one by its number or one value, such as {{trigger.contact_id}}.'),
        'fl_group_none'       => lang('No contact group chosen'),
        'fl_group_meta_add'   => ws_js_template('Add to {var:1}', 1),
        'fl_group_meta_remove' => ws_js_template('Take out of {var:1}', 1),
        'fl_day_mon'         => lang('Monday'),
        'fl_day_tue'         => lang('Tuesday'),
        'fl_day_wed'         => lang('Wednesday'),
        'fl_day_thu'         => lang('Thursday'),
        'fl_day_fri'         => lang('Friday'),
        'fl_day_sat'         => lang('Saturday'),
        'fl_day_sun'         => lang('Sunday'),
        'fl_cond_pick'        => lang('Choose a condition'),
        'fl_cond_none'        => lang('No condition chosen'),
        'fl_cond_kind'        => lang('Condition'),
        'fl_cond_help'        => lang('An arrow on Yes is taken when it holds, one on No when it does not. Without an arrow on No the flow stops there, and the run keeps the reason.'),
        'fl_cond_workday'     => lang('A working day'),
        'fl_cond_weekdays'    => lang('Days of the week'),
        'fl_cond_hours'       => lang('Hours of the day'),
        'fl_cond_from'        => lang('Starts at'),
        'fl_cond_to'          => lang('Ends at'),
        'fl_cond_metric'      => lang('A count'),
        'fl_cond_metric_pick' => lang('Choose a count'),
        'fl_cond_any_channel' => lang('Every channel'),
        'fl_cond_threshold'   => lang('At most'),
        'fl_cond_record'      => lang('A field of a record'),
        'fl_cond_value_rule'  => lang('A value of an earlier box'),
        'fl_cond_value_ref'   => lang('Value'),
        'fl_cond_value_ref_pick' => lang('Choose a value'),
        'fl_cond_task_fields' => lang('Task fields'),
        'fl_cond_task_fields_note' => lang('Listed when the flow\'s start names a channel.'),
        'fl_cond_task_label'  => lang('The task\'s label is'),
        'fl_cond_task_ref'    => lang('Task'),
        'fl_cond_task_pick'   => lang('Choose the task'),
        'fl_cond_task_help'   => lang('The number of a task a box before this one opened, or of the task that started the flow.'),
        'fl_cond_label'       => lang('Label'),
        'fl_cond_label_pick'  => lang('Choose a label'),
        'fl_task_labels'      => lang('Labels'),
        'fl_task_labels_help' => lang('Up to 10. A channel\'s own label goes only on a task in that channel; a label archived since is left out.'),
        'fl_labels_none'      => lang('No labels yet: add them in Site Settings › Team and working hours or on a task.'),
        'fl_cond_field'       => lang('Field'),
        'fl_cond_field_pick'  => lang('Choose a field'),
        'fl_cond_op'          => lang('Comparison'),
        'fl_cond_value'       => lang('Value'),
        'fl_cond_value_pick'  => lang('Choose a value'),
        'fl_cond_within_help' => lang('A number of days.'),
        'fl_cond_id_help'     => lang('The record\'s number, or one value, such as {{trigger.record_id}} for the record that started the run. It is checked with your rights as you publish and again each time the box runs.'),
        'fl_cond_hidden'      => lang('Which record, and the value it is compared with, are shown only to whoever may change the flow.'),
        'fl_change_pick'      => lang('Choose a kind of record'),
        'fl_change_none'      => lang('No record chosen'),
        'fl_change_kind'      => lang('Kind of record'),
        'fl_change_action'    => lang('What is done'),
        'fl_change_update'    => lang('Change its fields'),
        'fl_change_delete'    => lang('Delete it'),
        'fl_change_id'        => lang('Record number'),
        'fl_change_id_help'   => lang('The number of the record, as its page or the record drawer shows it. It is checked with your rights as you publish and again each time the box runs.'),
        'fl_change_hidden'    => lang('Which record, and the new values, are shown only to whoever may change the flow.'),
        'fl_change_fields'    => lang('Fields to change'),
        'fl_change_fields_help' => lang('Add each field the box writes, then its new value.'),
        'fl_change_add'       => lang('Add a field'),
        'fl_change_remove'    => lang('Remove'),
        'fl_change_yes'       => lang('Yes'),
        'fl_change_no'        => lang('No'),
        'fl_change_answers'   => lang('A set of answers'),
        'fl_notify_nobody'    => lang('Nobody chosen yet'),
        'fl_notify_who'       => lang('Who is told'),
        'fl_notify_text'      => lang('What they are told'),
        'fl_task_open_meta'   => lang('Opened, the flow goes on at once'),
        'fl_task_channel'     => lang('Channel of the task'),
        'fl_board_col'        => lang('Column'),
        'fl_board_col_first'  => lang('The first “To do” column'),
        'fl_board_col_gone'   => lang('A column that is gone'),
        'fl_board_col_help'   => lang('The column of the channel\'s board the task opens in; its status comes with it.'),
        'fl_task_no_channel'  => lang('No channel'),
        'fl_task_open_due_help' => lang('Days from when the box runs; empty for no due date. The flow does not wait for the task: a Task box does.'),
        'fl_url'              => lang('Address'),
        'fl_url_help'         => lang('An https address outside this network.'),
        'fl_hook_url_help'    => lang('An https address outside this network. A number from an earlier box may go into its path or query.'),
        'fl_url_none'         => lang('No address yet'),
        'fl_hook_format'      => lang('What is sent'),
        'fl_hook_generic'     => lang('JSON with the details of the run'),
        'fl_hook_text'        => lang('Chat message (Slack, Teams, Google Chat)'),
        'fl_hook_discord'     => lang('Discord message'),
        'fl_hook_help'        => lang('Each call carries an Idempotency-Key header, the same for one box of one run.'),
        'fl_check_mode'       => lang('What is looked at'),
        'fl_check_status'     => lang('Whether it answers'),
        'fl_check_ssl'        => lang('Days left on its certificate'),
        'fl_check_days'       => lang('Fails when fewer days are left than'),
        'fl_check_contains'   => lang('The page holds this text'),
        'fl_check_max_ms'     => lang('Answers within (ms)'),
        'fl_check_max_ms_help' => lang('0 for no limit.'),
        'fl_check_redirect'   => lang('A redirect counts as an answer'),
        'fl_post_meta'        => ws_js_template('In #{var:1}', 1),
        'fl_post_no_channel'  => lang('No channel chosen'),
        'fl_post_joined'      => lang('The channel they joined'),
        'fl_post_meta_joined' => lang('In the channel they joined'),
        'fl_post_pick'        => lang('Choose a channel'),
        'fl_post_channel'     => lang('Channel to write in'),
        'fl_post_body'        => lang('Message'),
        'fl_email_meta'       => ws_js_template('To {var:1}', 1),
        'fl_email_no_to'      => lang('No address yet'),
        'fl_email_to'         => lang('To'),
        'fl_email_to_help'    => lang('E-mail addresses, separated by commas.'),
        'fl_email_recipient'  => lang('Write to'),
        'fl_email_typed'      => lang('The addresses typed here'),
        'fl_email_person'     => lang('The person of the record the run is about'),
        'fl_email_group'      => lang('A contact group'),
        'fl_email_group_pick' => lang('Choose a contact group'),
        'fl_email_group_help' => lang('Sent as an e-mail campaign: a marketing e-mail reaches only those who opted in, and every e-mail carries the unsubscribe link.'),
        'fl_email_group_meta' => ws_js_template('To the contact group {var:1}', 1),
        'fl_email_records'    => lang('Records drawn after the text'),
        'fl_email_records_none' => lang('None'),
        'fl_email_records_help' => lang('The records a "Read the records of a list" box read, each with its picture, linked title and summary. With none, no e-mail is sent.'),
        'fl_email_purpose'    => lang('Why'),
        'fl_email_purpose_info' => lang('Information (an answer, a reminder)'),
        'fl_email_purpose_marketing' => lang('Marketing'),
        'fl_email_purpose_help' => lang('The order\'s customer, the form\'s sender, the booking\'s guest, the sales quote\'s customer or the e-mail\'s sender. Marketing goes only to a person who agreed to marketing e-mail, with an unsubscribe link; otherwise the box sends nothing and the run says why.'),
        'fl_email_person_info' => lang('To the record\'s person'),
        'fl_email_person_marketing' => lang('Marketing to the record\'s person'),
        'fl_email_subject'    => lang('Subject'),
        'fl_email_body'       => lang('Text of the e-mail'),
        'fl_email_body_as'    => lang('Body of the e-mail'),
        'fl_email_body_text'  => lang('Text'),
        'fl_email_body_page'  => lang('Page'),
        'fl_email_page_none'  => lang('No page chosen'),
        'fl_email_page_choose' => lang('Choose a page'),
        'fl_email_page_change' => lang('Change'),
        'fl_email_page_remove' => lang('Remove'),
        'fl_email_page_open'  => lang('Open in a new tab'),
        'fl_email_page_help'  => lang('The page is filled as a campaign fills it and sent as the e-mail.'),
        'fl_email_page_group' => lang('A contact group is written to with a text of its own, not a page: remove the page.'),
        'fl_email_page_missing' => lang('Not found'),
        'fl_email_page_hidden' => lang('No access'),
        'fl_email_page_binned' => lang('In the Recycle Bin'),
        'fl_email_page_offline' => lang('Archived'),
        'fl_email_sender'     => lang('Sender'),
        'fl_hours'            => lang('Sending hours'),
        'fl_hours_off'        => lang('Off'),
        'fl_hours_on'         => lang('Send only within these hours'),
        'fl_hours_help'       => lang('In the site\'s time zone. Off, the box sends at once.'),
        'fl_hours_days'       => lang('Which days'),
        'fl_hours_outside'    => lang('Outside the hours'),
        'fl_hours_wait'       => lang('Send at the next hour that fits'),
        'fl_hours_skip'       => lang('Do not send'),
        'fl_email_from_name'  => lang('From name'),
        'fl_email_from_name_help' => lang('Empty: the organization\'s name.'),
        'fl_email_from_email' => lang('From address'),
        'fl_email_from_email_help' => lang('Empty: the site\'s address. Use an address of a domain the site may send for.'),
        'fl_email_reply_to'   => lang('Reply-to'),
        'fl_email_bcc'        => lang('BCC'),
        'fl_email_bcc_help'   => lang('One address that gets a hidden copy of every e-mail the box sends.'),
        'fl_sms_typed'        => lang('The number typed here'),
        'fl_sms_to'           => lang('Mobile number'),
        'fl_sms_to_help'      => lang('One mobile number, with its country code when it is not a number of your own country.'),
        'fl_sms_no_to'        => lang('No number yet'),
        'fl_sms_purpose_help' => lang('Marketing goes only to a number whose person agreed to marketing SMS, with the sender identity added; otherwise the box sends nothing and the run says why.'),
        'fl_sms_text'         => lang('Text of the message'),
        'fl_wa_template'      => lang('Template'),
        'fl_wa_template_pick' => lang('Choose an approved template'),
        'fl_wa_template_help' => lang('WhatsApp takes only templates it approved. A marketing template goes only to a number whose person agreed to marketing messages.'),
        'fl_wa_no_template'   => lang('No template yet'),
        'fl_wa_none'          => lang('The WhatsApp account has no approved template the box can fill yet.'),
        'fl_wa_off'           => lang('WhatsApp is not set up: no message is sent until the WhatsApp account is saved and switched on on its page of Connections.'),
        'fl_wa_vars'          => lang('Variables of the template'),
        'fl_wa_vars_help'     => lang('Each variable needs a value; Add value puts in what started the run or what an earlier box gave.'),
        'fl_wa_var'           => ws_js_template('Variable {var:1}', 1),
        'fl_wa_fallback'      => lang('Send an e-mail when there is no number or it fails'),
        'fl_wa_fallback_help' => lang('Only when the message cannot be queued; a message WhatsApp reports as failed later sends no e-mail.'),
        'fl_wa_fallback_to'   => lang('E-mail address'),
        'fl_values_what'      => lang('Adds a value filled in as the flow runs: what started the run or what an earlier box gave.'),
        'fl_values_result'    => lang('“What it did” may name records and channels that readers of this text cannot open.'),
        'fl_values_recipient' => lang('Recipient'),
        'fl_values_each'      => lang('filled for each recipient'),
        'fl_values_at_send'   => lang('read as the e-mail is sent'),
        'fl_values_always'    => lang('Always'),
        'fl_word_date'        => lang('Date'),
        'fl_word_time'        => lang('Time'),
        'fl_word_weekday'     => lang('Day of the week'),
        'fl_help_more'        => lang('More about this field'),
        'fl_values_add'       => lang('Add value'),
        'fl_values_text'      => lang('What it did'),
        'fl_values_outcome'   => lang('Outcome'),
        'fl_values_status'    => lang('Status'),
        'fl_values_skipped'   => lang('Empty if skipped'),
        'fl_values_else'      => ws_js_template('{var:1}, else "{var:2}"', 2),
        'fl_values_writes'    => ws_js_template('When empty, writes "{var:1}"', 1),
        'fl_values_empty_ask' => lang('When empty, write…'),
        'fl_values_empty_set' => lang('Write this'),
        'fl_values_empty_text' => lang('Text written when the value is empty'),
        'fl_values_empty_help' => lang('Written in place of the value when its box gave none, for example because it was skipped. Leave it empty to write nothing.'),
        'fl_values_empty_tap' => lang('Click to choose what is written when it is empty.'),
        'fl_values_missing'   => lang('No box before this one gives this value.'),
        'fl_values_gone'      => lang('The box that gave this value was deleted.'),
        'fl_values_none'      => lang('No box before this one gives a value yet: connect it after a box or a start.'),
        'fl_values_none_before' => ws_js_template('What comes before this box gives no value here: {var:1}. Type the value, or put a box that gives one before it.', 1),
        'fl_add_manual'       => lang('Start manually'),
        'fl_add_task'         => lang('Task'),
        'fl_add_end'          => lang('End'),
        'fl_box'              => lang('Flow box'),
        'fl_untitled_box'     => lang('No title yet'),
        'fl_manual_meta'      => lang('Starts when somebody runs it'),
        'fl_starts_on'        => ws_js_template('Started on: {var:1}', 1),
        'fl_end_meta'         => lang('The flow ends here'),
        'fl_due_meta'         => ws_js_template('{var:1} · due in {var:2} d', 2),
        'fl_people_more'      => ws_js_template('{var:1} and {var:2} more', 2),
        'fl_assign'           => lang('Given to'),
        'fl_assign_help'      => lang('The task opens for them once the boxes before it are done.'),
        'fl_assign_creator'   => lang('Whoever starts the run'),
        'fl_assign_people'    => lang('The people I pick'),
        'fl_assign_event_person' => lang('The person the event names'),
        'fl_assign_fallback'  => lang('When the event names nobody on the team'),
        'fl_assign_fallback_help' => lang('The task goes to these people when the event that started the run names nobody, or a person who is no longer on the team.'),
        'fl_people_filter'    => lang('Search people'),
        'fl_due_in'           => lang('Due (days after it becomes ready)'),
        'fl_due_help'         => lang('Left empty, the task has no due date.'),
        'fl_priority'         => lang('Task priority'),
        'fl_description'      => lang('Description'),
        'fl_description_help' => lang('Written into the task when it opens.'),
        'fl_title'            => lang('Title'),
        'fl_subject'          => lang('What it starts on'),
        'fl_subject_help'     => lang('A run can be about one record of this kind, such as an order or a customer.'),
        'fl_subject_none'     => lang('Nothing in particular'),
        'fl_tell'             => lang('Tell me'),
        'fl_tell_every'       => lang('Every run'),
        'fl_tell_failures'    => lang('Only when a run fails'),
        'fl_tell_never'       => lang('Never'),
        'fl_tell_help'        => lang('When a run ends, your inbox says so. A flow another flow starts follows the first flow\'s choice; a failure is told unless this is set to never.'),
        'fl_after'            => lang('Comes after'),
        'fl_after_none'       => lang('Nothing; no arrow leads here yet.'),
        'fl_then'             => lang('Then comes'),
        'fl_then_none'        => lang('No arrow leaves this box yet.'),
        'fl_connect_pick'     => lang('Connect to…'),
        'fl_connect_add'      => lang('Add the arrow'),
        'fl_connect_title'    => ws_js_template('Connect {var:1} to the box that comes after it', 1),
        'fl_connect_none'     => lang('There is no box an arrow from here may lead to.'),
        'fl_connected'        => ws_js_template('Arrow added: {var:1} → {var:2}', 2),
        'fl_connected_back'   => ws_js_template('Arrow back added: {var:1} → {var:2}. Say how many times at most it leads back.', 2),
        'fl_back_text'        => ws_js_template('This arrow leads back from {var:1} to {var:2}: the boxes from {var:2} to {var:1} run again, then the other arrows of {var:1} go on.', 2),
        'fl_back_at_most'     => lang('At most'),
        'fl_back_times'       => lang('times'),
        'fl_back_line'        => ws_js_template('then back to {var:1}, at most {var:2} time{suffix:2}', 2),
        'fl_back_line_none'   => ws_js_template('then back to {var:1}; how many times at most is not set yet', 1),
        'fl_run_pass'         => ws_js_template('{var:1} of {var:2}', 2),
        'fl_run_round'        => ws_js_template('Round {var:1} of {var:2}', 2),
        'fl_run_rounds'       => lang('Rounds of the loop'),
        'fl_run_round_before' => lang('Previous round'),
        'fl_run_round_after'  => lang('Next round'),
        'fl_added'            => ws_js_template('Added: {var:1}', 1),
        'fl_removed'          => ws_js_template('Removed: {var:1}', 1),
        'fl_removed_values_one' => ws_js_template('Removed: {var:1}; its value was removed from {var:2} field', 2),
        'fl_removed_values'   => ws_js_template('Removed: {var:1}; its values were removed from {var:2} fields', 2),
        'fl_remove_box'       => lang('Remove the box'),
        // A box tried without running it (ws_flow_box_try()).
        'fl_try'              => lang('Try this box'),
        'fl_try_help'         => lang('See what this box would do now: nothing is sent, written or called.'),
        'fl_try_run'          => lang('Values of the boxes before it'),
        'fl_try_no_run'       => lang('No run: left empty'),
        'fl_try_run_item'     => ws_js_template('Run #{var:1} · {var:2}', 2),
        'fl_try_fails'        => ws_js_template('It would fail: {var:1}', 1),
        'fl_try_empty'        => ws_js_template('Left empty: {var:1}', 1),
        'fl_try_next'         => ws_js_template('Next times: {var:1}', 1),
        // The whole draft tried on the canvas (ws_flow_trial()).
        'fl_trial'            => lang('Try'),
        'fl_trial_help'       => lang('Walk the draft from its start with a record: nothing is sent, written or kept.'),
        'fl_trial_on'         => lang('Trial · nothing is sent'),
        'fl_trial_end'        => lang('End the trial'),
        'fl_trial_ended_note' => lang('The trial has ended.'),
        'fl_trial_title'      => lang('Try the flow'),
        'fl_trial_lead'       => lang('Boxes that read do read; a box that sends, writes or calls does nothing. A Wait is passed. Nothing is kept.'),
        'fl_trial_record'     => lang('Record'),
        'fl_trial_record_none' => lang('No record: the start gives no values.'),
        'fl_trial_record_clear' => lang('Remove the record'),
        'fl_trial_recent'     => lang('Records of the last runs'),
        'fl_trial_customer_help' => lang('Or a customer: the boxes read their record as a run about them would.'),
        'fl_trial_steps'      => lang('Steps'),
        'fl_trial_loading'    => lang('Walking the draft…'),
        'fl_trial_walked'     => lang('Tried'),
        'fl_trial_passed'     => lang('Passed'),
        'fl_trial_idle'       => lang('Sends nothing'),
        'fl_trial_failed'     => lang('Would fail'),
        'fl_trial_next'       => lang('Next'),
        'fl_trial_step'       => lang('Next step'),
        'fl_trial_all'        => lang('To the end'),
        'fl_trial_again'      => lang('Start over'),
        'fl_trial_result'     => ws_js_template('The run would end: {var:1}.', 1),
        'fl_trial_skipped'    => ws_js_template('Boxes not reached: {var:1}.', 1),
        'fl_trial_outcome'    => lang('Outcome'),
        'fl_trial_outcome_help' => lang('In a run a person or an answer decides it; choose another to walk that way.'),
        'fl_trial_preview'    => lang('Preview'),
        'fl_trial_preview_title' => ws_js_template('“{var:1}” as it would be sent', 1),
        'fl_trial_preview_for' => ws_js_template('“{var:1}” as {var:2} would get it', 2),
        'fl_trial_preview_close' => lang('Close'),
        // A live flow's counts over its boxes (ws_flow_counts()).
        'fl_counts'           => lang('Counts'),
        'fl_counts_help'      => lang('Show over each box how many runs wait there now, and how many passed or failed in the days chosen.'),
        'fl_counts_hidden'    => lang('Counts hidden.'),
        'fl_counts_days'      => lang('Days counted'),
        'fl_counts_days_n'    => ws_js_template('Last {var:1} days', 1),
        'fl_counts_waiting'   => ws_js_template('{var:1} waiting', 1),
        'fl_counts_started'   => ws_js_template('{var:1} started', 1),
        'fl_counts_passed'    => ws_js_template('{var:1} passed', 1),
        'fl_counts_failed'    => ws_js_template('{var:1} failed', 1),
        'fl_counts_of'        => ws_js_template('{var:1} at “{var:2}”: list these runs', 2),
        'fl_counts_close'     => lang('Close the list'),
        'fl_counts_none'      => lang('No such run now.'),
        'fl_counts_wakes'     => ws_js_template('Waits until {var:1}', 1),
        'fl_counts_since'     => ws_js_template('Waiting since {var:1}', 1),
        'fl_counts_passed_at' => ws_js_template('Passed {var:1}', 1),
        'fl_counts_failed_at' => ws_js_template('Failed {var:1}', 1),
        'fl_counts_all'       => lang('Open all in Flow runs'),
        'fl_counts_only'      => ws_js_template('Only the runs of {var:1}', 1),
        'fl_counts_every_run' => lang('Show every run'),
        'fl_try_outcome'      => ws_js_template('Leaves on: {var:1}', 1),
        'fl_remove_arrow'     => lang('Remove the arrow'),
        'fl_remove_arrow_to'  => ws_js_template('Remove the arrow to {var:1}', 1),
        'fl_arrow'            => lang('Arrow'),
        'fl_arrow_text'       => ws_js_template('{var:2} waits for {var:1}.', 2),
        'fl_on'               => lang('Followed when the task is'),
        'fl_on_done'          => lang('Done'),
        'fl_on_cancelled'     => lang('Cancelled'),
        'fl_on_failed'        => lang('Failed'),
        'fl_on_always'        => lang('However it ended'),
        'fl_on_yes'           => lang('Yes'),
        'fl_on_no'            => lang('No'),
        'fl_on_box'           => lang('Followed when the box ends'),
        'fl_one_start'        => lang('A flow has one box that starts it.'),
        'fl_tpl_title'        => lang('Templates'),
        'fl_tpl_start'        => lang('Start a new flow'),
        'fl_tpl_empty'        => lang('Empty canvas'),
        'fl_tpl_empty_help'   => lang('Start with nothing and add the boxes yourself.'),
        'fl_ai_start'         => lang('Draft it with the assistant'),
        'fl_ai_start_help'    => lang('Say in your own words what the flow should do. The assistant draws a draft for you to check and publish.'),
        'fl_ai_start_go'      => lang('Describe it to the assistant'),
        'fl_ai_start_guide'   => lang('Describe your flow: what starts it, what should happen and who should hear of it.'),
        'fl_ai_drafted_region' => lang('Drafted by the assistant'),
        'fl_ai_drafted'       => lang('The assistant drafted this flow. Check every box before you publish it.'),
        'fl_ai_drafted_hide'  => lang('Hide'),
        'fl_tpl_from_template' => lang('Start from a template'),
        'fl_tpl_back'         => lang('Back to the flow'),
        'fl_tpl_use'          => lang('Use'),
        'fl_tpl_boxes'        => ws_js_template('{var:1} boxes', 1),
        'fl_tpl_boxes_one'    => lang('1 box'),
        'fl_tpl_threads'      => ws_js_template('{var:1} data thread{suffix:1}', 1),
        'fl_tpl_setup'        => lang('Set it up'),
        'fl_tpl_setup_help'   => ws_js_template('{var:1} is on the canvas. Only these are left to choose; the rest can be changed on the canvas.', 1),
        'fl_tpl_open'         => lang('Open on canvas'),
        'fl_tpl_publish'      => lang('Publish now'),
        'fl_tpl_published'    => lang('The flow is published.'),
        'fl_tpl_close'        => lang('Close'),
        'fl_tpl_set_channel'  => lang('Channel'),
        'fl_tpl_set_person'   => lang('Who'),
        'fl_tpl_set_time'     => lang('Time'),
        'fl_tpl_set_url'      => lang('Web address'),
        'fl_tpl_set_address'  => lang('E-mail addresses'),
        'fl_tpl_set_table'    => lang('Table'),
        'fl_tpl_set_text'     => lang('Message'),
        'fl_tpl_set_group'    => lang('Contact group'),
        'fl_tpl_set_day'      => lang('Day of the week'),
        'fl_tpl_set_form'     => lang('Form'),
        'fl_tpl_form_pick'    => lang('Choose a form'),
        'fl_tpl_set_cells'    => lang('Which answer goes into which column'),
        'fl_tpl_cells_first'  => lang('Choose the form and the table first.'),
        'fl_tpl_cells_none'   => lang('Leave empty'),
        'fl_tpl_cells_help'   => lang('A column left empty can be filled in later on the canvas.'),
        'fl_tpl_set_roles'    => lang('Which column is which'),
        'fl_tpl_set_place'    => lang('Where the post goes'),
        'fl_tpl_roles_first'  => lang('Choose the table first.'),
        'fl_tpl_roles_column' => lang('Choose a column'),
        'fl_tpl_roles_choice' => lang('Choose a status'),
        'fl_tpl_table_roles_help' => lang('Only tables that have a column for each of the choices below are listed.'),
        'fl_tpl_table_link_help' => lang('Only tables with a record link column that takes submitted forms are listed: each row keeps the link to its submission there.'),
        'fl_tpl_save'         => lang('Save as template'),
        'fl_tpl_save_help'    => lang('The boxes and arrows of the draft are kept, without a webhook\'s address. Everyone who builds flows on this site finds it among the templates.'),
        'fl_tpl_save_do'      => lang('Save template'),
        'fl_tpl_saved'        => lang('The template is saved. The gallery shows it under Saved on this site.'),
        'fl_tpl_name'         => lang('Title'),
        'fl_tpl_line'         => lang('One line about it'),
        'fl_tpl_group'        => lang('Group'),
        'fl_tpl_cancel'       => lang('Cancel'),
        'fl_tpl_edit'         => lang('Edit template'),
        'fl_tpl_change_do'    => lang('Save changes'),
        'fl_tpl_changed'      => lang('The template is changed.'),
        'fl_tpl_delete'       => lang('Delete template'),
        'fl_tpl_delete_ask'   => ws_js_template('Delete the template {var:1}? Flows made from it keep their boxes.', 1),
        'fl_tpl_deleted'      => lang('The template is deleted.'),
        'fl_tpl_site_mark'    => lang('Saved on this site'),
        'fl_too_many_boxes'   => ws_js_template('A flow can hold at most {var:1} boxes.', 1),
        'fl_flow_help'        => lang('Nothing runs until the flow is published.'),
        'fl_flow_help_live'   => lang('Changes stay in the draft until you publish them; the published flow runs as it is meanwhile.'),
        'fl_flow_about'       => lang('About this flow'),
        'fl_problems_list'    => lang('Problems and warnings'),
        'fl_side_start'       => lang('Start'),
        'fl_side_start_none'  => lang('No start yet'),
        'fl_side_size'        => lang('Boxes and arrows'),
        'fl_side_counts'      => ws_js_template('{var:1} boxes, {var:2} arrow{suffix:2}', 2),
        'fl_side_counts_one' => ws_js_template('{var:1} box, {var:2} arrow{suffix:2}', 2),
        'fl_side_published'   => lang('Publishing'),
        'fl_go_box'           => lang('Go to the box'),
        'fl_go_arrow'         => lang('Go to the arrow'),
        'fl_home'             => lang('Home channel'),
        'fl_home_none'        => lang('No channel (only you)'),
        'fl_home_help'        => lang('Once the flow is published, the people who read this channel may run it.'),
        // Leaving the flow in the name's window (leaveField()).
        'fl_exit'            => lang('Leaving the flow'),
        'fl_exit_help'       => lang('If one of these happens, the run about that contact or record ends, whichever box it is at.'),
        'fl_exit_pick'       => lang('Choose what happens'),
        'fl_exit_add'        => lang('Add a rule'),
        'fl_exit_added'      => ws_js_template('The run ends when: {var:1}', 1),
        'fl_exit_remove'     => ws_js_template('Remove the rule: {var:1}', 1),
        'fl_exit_count'      => ws_js_template('Runs that left this way in the last 30 days: {var:1}', 1),
        'fl_keys'             => lang('Keyboard'),
        'fl_side_tab_settings' => lang('Settings'),
        'fl_side_tab_links'   => lang('Connections'),
        'fl_side_tab_try'     => lang('Try'),
        'fl_side_before'      => lang('Before'),
        'fl_side_after'       => lang('After'),
        'fl_side_boxes'       => ws_js_template('{var:1} boxes', 1),
        'fl_side_boxes_one' => lang('1 box'),
        'fl_side_add_arrow'   => lang('Add an arrow'),
        'fl_duplicate'        => lang('Duplicate'),
        'fl_duplicated'       => ws_js_template('Duplicated: {var:1}', 1),
        'fl_several_tools'    => lang('Boxes chosen'),
        'fl_boxes_count'      => ws_js_template('{var:1} boxes', 1),
        'fl_boxes_count_one' => lang('1 box'),
        'fl_copy'             => lang('Copy'),
        'fl_delete_boxes'     => lang('Delete'),
        'fl_duplicated_boxes' => ws_js_template('Duplicated: {var:1} boxes', 1),
        'fl_duplicated_boxes_one' => lang('Duplicated: 1 box'),
        'fl_copied'           => ws_js_template('Copied: {var:1} boxes', 1),
        'fl_copied_one' => lang('Copied: 1 box'),
        'fl_pasted'           => ws_js_template('Pasted: {var:1} boxes', 1),
        'fl_pasted_one' => lang('Pasted: 1 box'),
        'fl_removed_boxes'    => ws_js_template('Removed: {var:1} boxes', 1),
        'fl_removed_boxes_one' => lang('Removed: 1 box'),
        'fl_copy_failed'      => lang('The boxes could not be kept in this browser to paste them.'),
        'fl_paste_no_start'   => lang('This flow has a start already: the start box was not pasted.'),
        'fl_frame'            => lang('Frame'),
        'fl_frame_name'       => lang('Frame name'),
        'fl_frame_fold'       => lang('Fold the frame'),
        'fl_frame_open'       => lang('Open the frame'),
        'fl_frame_remove'     => lang('Remove the frame'),
        'fl_frame_added'      => lang('Frame drawn round the boxes'),
        'fl_too_many_frames'  => ws_js_template('A flow can hold at most {var:1} frames.', 1),
        'fl_note_add'         => lang('Note'),
        'fl_note_add_row'     => lang('Add a note'),
        'fl_note'             => lang('Note on the canvas'),
        'fl_note_remove'      => lang('Remove the note'),
        'fl_note_size'        => lang('Resize the note'),
        'fl_too_many_notes'   => ws_js_template('A flow can hold at most {var:1} notes.', 1),
        'fl_tidy'             => lang('Tidy'),
        'fl_tidy_hint'        => lang('Place the boxes in columns by the order of their steps; with several boxes chosen, only those'),
        'fl_tidied'           => lang('Boxes placed again'),
        'fl_tidy_none'        => lang('The boxes are tidy already'),
        'fl_layout'           => lang('Layout'),
        'fl_layout_right'     => lang('Left to right'),
        'fl_layout_down'      => lang('Top to bottom'),
        'fl_layout_ask'       => lang('Lay the boxes out again?'),
        'fl_layout_again'     => lang('Lay them out again'),
        'fl_layout_keep'      => lang('Keep their places'),
        'fl_layout_right_now' => lang('The boxes go left to right'),
        'fl_layout_down_now'  => lang('The boxes go top to bottom'),
        'fl_map'              => lang('Map of the flow'),
        'fl_key_tab'          => lang('Tab: from box to box, in the order of the arrows'),
        'fl_key_areas'        => lang('F6, Shift+F6: the bar, the boxes to add, the canvas and the chosen box, in turn'),
        'fl_key_windows'      => lang('The chevron beside the flow\'s name: its facts, home channel and these keys; Problems: its list under it; Esc closes either'),
        'fl_key_rail'         => lang('Add rail at the canvas\'s top left: + opens the list of boxes, a group\'s icon opens it at that group; Esc closes it'),
        'fl_key_add'          => lang('A: add a box on the selected arrow or after the selected box; /: search the boxes'),
        'fl_key_arrows'       => lang('Arrow keys: move the selected box (with Shift, further)'),
        'fl_key_several'      => lang('Shift+click, or Shift and drag on the empty canvas: choose several boxes; Ctrl+A: all of them'),
        'fl_key_copy'         => lang('Ctrl+C, Ctrl+V: copy and paste boxes, into another flow too; Ctrl+D: duplicate them'),
        'fl_key_connect'      => lang('C: connect the selected box to the one that comes after it'),
        'fl_key_thread'       => lang('V: pass a value of the selected box to a field of a box after it'),
        'fl_key_delete'       => lang('Delete: remove the selected box or arrow'),
        'fl_key_undo'         => lang('Ctrl+Z: undo the last change; Ctrl+Y or Ctrl+Shift+Z: redo it'),
        'fl_key_enter'        => lang('Enter: go to the settings of the selected box'),
        'fl_key_zoom'         => lang('+ and −: zoom; 0: fit everything on the screen'),
        'fl_key_pan'          => lang('Space and drag, or drag the empty canvas: move the view; Ctrl and the wheel: zoom'),
        'fl_key_escape'       => lang('Esc: clear the selection'),
        // The runs of a flow, shown on the canvas (flow_runs.php).
        'fl_run'              => lang('Run'),
        'fl_run_help'         => lang('Run the live version of this flow'),
        'fl_run_ask'          => ws_js_template('Run “{var:1}” now? Version {var:2} starts, and its first tasks open at once in the name of the owner of the flow.', 2),
        'fl_run_ask_plain'    => ws_js_template('Run “{var:1}” now? Version {var:2} starts at once in the name of the owner of the flow.', 2),
        'fl_run_do'           => lang('Start the run'),
        // Run now of a flow that starts at a time (ws_flow_run_now()).
        'fl_run_now'          => lang('Run now'),
        'fl_run_now_help'     => lang('Run this flow now, without waiting for its time'),
        'fl_run_now_ask'      => ws_js_template('Run “{var:1}” now, before its time? Version {var:2} starts at once in the name of the owner of the flow. A flow that repeats keeps its next time; one that starts only once has then had its run.', 2),
        'fl_run_customer'     => lang('Customer (optional)'),
        'fl_run_customer_help' => lang('Its tasks carry the customer’s name; while a run for them is open, Run opens that run.'),
        'fl_run_customer_help_plain' => lang('The run is about the customer; while a run for them is open, Run opens that run.'),
        'fl_run_customer_none' => lang('No contact found.'),
        'fl_run_customer_clear' => lang('Remove the customer'),
        'fl_run_started'      => lang('The run has started.'),
        'fl_run_again'        => lang('This run had started already.'),
        'fl_runs'             => lang('Flow runs'),
        'fl_runs_title'       => lang('Runs of this flow'),
        'fl_runs_none'        => lang('This flow has not run yet.'),
        'fl_runs_waiting'     => ws_js_template('Waiting to start: {var:1}. They start in the next hours, in the order they came, at most {var:2} an hour.', 2),
        'fl_runs_waiting_paused' => ws_js_template('Waiting to start: {var:1}. They start once the flow is resumed, in the order they came, at most {var:2} an hour.', 2),
        'fl_runs_more'        => lang('Show older runs'),
        'fl_runs_failed'      => lang('The runs could not be loaded.'),
        'fl_runs_filter'      => lang('Which runs are listed'),
        'fl_list_all_runs'    => lang('All'),
        'fl_runs_open'        => lang('Open'),
        'fl_runs_none_open'   => lang('No run of this flow is open.'),
        'fl_runs_none_failed' => lang('No failed run.'),
        // The failed runs of a box tried again together (flow_runs_again.php).
        'fl_again'            => lang('Try the failed ones again'),
        'fl_again_ok'         => lang('Try again'),
        'fl_again_box'        => lang('Box'),
        'fl_again_from'       => lang('First day'),
        'fl_again_to'         => lang('Last day'),
        'fl_again_none'       => lang('No failed run.'),
        'fl_runs_kept'        => lang(array('string' => 'A run is kept {var:1} days after it ended.', 'vars' => (int) (WS_FLOW_RUNS_KEEP / 86400))),
        'fl_run_name'         => ws_js_template('Run {var:1}', 1),
        'fl_run_version'      => ws_js_template('Version {var:1}', 1),
        'fl_run_by'           => ws_js_template('Started by {var:1}', 1),
        'fl_run_alone'        => lang('Started on its own'),
        'fl_run_at'           => ws_js_template('Started at {var:1}', 1),
        'fl_run_ended'        => ws_js_template('Ended at {var:1}', 1),
        'fl_run_open'         => lang('Still going'),
        'fl_run_shown'        => ws_js_template('Run {var:1} of version {var:2} is shown as it went. Nothing can be changed while it is open.', 2),
        'fl_run_close'        => lang('Close the run'),
        'fl_run_lost'         => lang('The run is no longer followed; it is shown as it was last read.'),
        'fl_run_unreached'    => lang('The run could not be read just now; it will be tried again shortly.'),
        'fl_run_all'          => lang('All runs'),
        'fl_run_cancel'       => lang('Cancel the run'),
        'fl_run_cancel_ask'   => lang('Cancel this run? Its open boxes are skipped; the tasks it opened stay as they are and its approval requests stay open.'),
        'fl_run_keep'         => lang('Keep running'),
        'fl_run_cancelled'    => lang('The run was cancelled.'),
        'fl_run_task'         => lang('Open the task'),
        'fl_run_task_of'      => ws_js_template('Open the task of {var:1}', 1),
        'fl_run_result'       => lang('Result'),
        'fl_run_values'       => lang('Values received'),
        'fl_run_filled'       => lang('As filled in this run'),
        'fl_run_template_show' => lang('Show the template'),
        'fl_run_template_hide' => lang('Hide the template'),
        'fl_run_value_empty'  => lang('Empty'),
        'fl_run_value_derived' => lang('worked out as the box read it'),
        'fl_run_value_pending' => lang('Not given yet'),
        'fl_run_value_skipped' => lang('Empty: the box was skipped'),
        'fl_run_value_unreached' => lang('Empty: the box was not reached'),
        'fl_run_value_item'   => lang('cannot be shown for this item'),
        'fl_run_value_trigger' => lang('Not shown here: it comes with what started the run'),
        'fl_run_pick'         => lang('Select a box to see how it went in this run.'),
        'fl_run_boxes'        => lang('The boxes of this run'),
        'fl_run_pair'         => ws_js_template('{var:1}: {var:2}', 2),
        'fl_run_running'      => lang('Running'),
        'fl_run_waiting'      => lang('Waiting'),
        'fl_run_done'         => lang('Done'),
        'fl_run_failed'       => lang('Failed'),
        'fl_run_cancelled_state' => lang('Cancelled'),
        'fl_run_left_state'   => lang('Left the flow'),
        // The run's flag (runFlag() in workspace_flow.js).
        'fl_flag_done'        => lang('Done'),
        'fl_flag_last'        => lang('Last flow run'),
        'fl_flag_stop'        => lang('Stop'),
        'fl_flag_open'        => lang('Open the run'),
        'fl_flag_more'        => lang('Show the whole result'),
        'fl_flag_less'        => lang('Hide the whole result'),
        'fl_flag_sec'         => ws_js_template('{var:1} s', 1),
        'fl_flag_min'         => ws_js_template('{var:1} min', 1),
        'fl_flag_hour'        => ws_js_template('{var:1} h {var:2} min', 2),
        'fl_flag_day'         => ws_js_template('{var:1} d {var:2} h', 2),
        // Add › Start a flow in a channel's composer and the run's card there.
        'fl_here_start'       => lang('Start a flow'),
        'fl_here_help'        => ws_js_template('The flows you may start in {var:1}. A run opens its tasks here, and its card here follows it.', 1),
        'fl_here_none'        => lang('No flow can be started here. A flow is listed once it is published, started by hand, and its owner may write in this channel.'),
        'fl_run_card'         => ws_js_template('Run of {var:1}', 1),
        'fl_step_ready'       => lang('Ready'),
        'fl_step_running'     => lang('Running'),
        'fl_step_waiting'     => lang('Waiting'),
        'fl_step_done'        => lang('Done'),
        'fl_step_failed'      => lang('Failed'),
        'fl_step_skipped'     => lang('Skipped'),
        'fl_step_none'        => lang('Not reached yet'),
        'fl_step_retry'       => lang('Try again'),
        'fl_step_skip'        => lang('Skip'),
        'fl_step_retry_ask'   => ws_js_template('Try the box {var:1} again? It runs once more in the name of the owner of the flow: a message or e-mail it may have sent already can go out again, and a task box opens a new task.', 1),
        'fl_step_skip_ask'    => ws_js_template('Skip the box {var:1}? The run goes on as if its branch had not been taken.', 1),
        'fl_step_retried'     => lang('The box will run again.'),
        'fl_step_skipped_by_hand' => lang('The box was skipped.'),
        // A box that failed on an empty value (flow_failure_reason.php).
        'fl_reason_fallback'  => lang('When empty, write'),
        'fl_reason_open'      => lang('Open the box'),
        'fl_reason_value'     => ws_js_template('“{var:1}” from the box “{var:2}”', 2),
        'fl_reason_gone'      => lang('The draft no longer reads this value in that box.'),
        // A flow shared with the team (flow_shares.php).
        'fl_level_view'       => lang('Can view'),
        'fl_level_run'        => lang('Can run'),
        'fl_level_edit'       => lang('Can edit'),
        'fl_share'            => lang('Share'),
        'fl_shared_with'      => lang('Who it is shared with'),
        'fl_share_title'      => ws_js_template('Share “{var:1}”', 1),
        'fl_share_help'       => lang('A colleague may look at the flow, run it once it is live, or change its draft with you, which you publish; changing it needs staff in the team, and for anybody else it acts as running. The people who read a channel may look at it. A run always acts with your rights.'),
        'fl_share_read_help'  => lang('Only the owner of the flow shares it.'),
        'fl_share_list'       => lang('Shared with'),
        'fl_share_none'       => lang('Not shared with anybody yet.'),
        'fl_share_owner'      => lang('Owner'),
        'fl_share_people'     => lang('People to share with'),
        'fl_share_channel'    => lang('Channel'),
        'fl_share_level'      => lang('Level'),
        'fl_share_as_run'     => lang('Acts as running: not staff in the team'),
        'fl_share_hidden'     => lang('A channel you do not read'),
        'fl_share_gone'       => lang('No longer in the team'),
        'fl_share_pick'       => lang('Pick at least one colleague.'),
        'fl_share_remove'     => ws_js_template('Stop sharing with {var:1}', 1),
        'fl_share_added'      => ws_js_template('Shared with {var:1}.', 1),
        'fl_share_changed'    => ws_js_template('{var:1}: {var:2}', 2),
        'fl_share_removed'    => ws_js_template('No longer shared with {var:1}.', 1),
        'fl_share_close'      => lang('Close'),
        // The quick setup's dialog (workspace_flow_quick.js).
        'fl_quick_title'      => lang('Quick setup'),
        'fl_quick_intro'      => lang('Set up a working flow with a few choices.'),
        'fl_quick_stages'     => lang('Stages of the quick setup'),
        'fl_quick_stage_start'   => lang('Start'),
        'fl_quick_stage_steps'   => lang('Steps'),
        'fl_quick_stage_summary' => lang('Summary'),
        'fl_quick_areas'      => lang('Areas of the site'),
        'fl_quick_ready_setups' => lang('Ready setups'),
        'fl_quick_ready_first'  => lang('Most used'),
        'fl_quick_ready_search' => lang('Search ready setups: order, booking, review…'),
        'fl_quick_ready_search_label' => lang('Search every ready setup'),
        'fl_quick_ready_found'  => ws_js_template('Ready setups found: {var:1}', 1),
        'fl_quick_ready_none'   => ws_js_template('No ready setup matches “{var:1}”.', 1),
        'fl_quick_ready_any'    => lang('Any start about a record'),
        'fl_quick_ready_start'  => ws_js_template('Choose what starts “{var:1}”.', 1),
        'fl_quick_search'     => lang('Search starts: order, form, stock…'),
        'fl_quick_search_label' => lang('Search every start'),
        'fl_quick_pick'       => lang('When the flow starts'),
        'fl_quick_found'      => ws_js_template('Starts found: {var:1}', 1),
        'fl_quick_none'       => ws_js_template('No start matches “{var:1}”.', 1),
        'fl_quick_only_when'  => lang('Only when'),
        'fl_quick_optional'   => lang('optional'),
        'fl_quick_add_condition' => lang('Condition'),
        'fl_quick_condition_value' => lang('Value'),
        'fl_quick_condition_op'    => lang('Comparison'),
        'fl_quick_condition_with'  => lang('Compared with'),
        'fl_quick_remove_condition' => lang('Remove this condition'),
        'fl_quick_canvas_hint' => lang('Can be changed on the canvas later'),
        'fl_quick_back'       => lang('Back'),
        'fl_quick_cancel'     => lang('Cancel'),
        'fl_quick_next'       => lang('Next'),
        'fl_quick_close'      => lang('Close'),
        'fl_quick_step_n'     => ws_js_template('Step {var:1}', 1),
        'fl_quick_steps_chosen' => lang('Steps chosen'),
        'fl_quick_next_what'  => lang('What happens next?'),
        'fl_quick_next_help'  => lang('Start with a ready recipe or choose the step yourself.'),
        'fl_quick_next_help_kinds' => lang('Choose what the flow does next.'),
        'fl_quick_recipes'    => lang('Ready recipes'),
        'fl_quick_more'       => lang('One more step'),
        'fl_quick_remove_step' => lang('Remove this step'),
        'fl_quick_too_many'   => ws_js_template('A quick setup places at most {var:1} boxes; add more on the canvas.', 1),
        'fl_quick_ready'      => lang('Your flow is ready'),
        'fl_quick_ready_help' => lang('Change a step with its pencil; move it with the arrows.'),
        'fl_quick_change_start' => lang('Change the start'),
        'fl_quick_change_step' => ws_js_template('Change {var:1}', 1),
        'fl_quick_move_up'    => ws_js_template('Move {var:1} up', 1),
        'fl_quick_move_down'  => ws_js_template('Move {var:1} down', 1),
        'fl_quick_move_into'  => ws_js_template('Put {var:1} inside the step above', 1),
        'fl_quick_move_out'   => ws_js_template('Take {var:1} out of the step it is in', 1),
        'fl_quick_add_step'   => lang('Add a step'),
        'fl_quick_only_when_line' => ws_js_template('Only when {var:1}', 1),
        'fl_quick_name'       => lang('Name of the flow'),
        'fl_quick_publish'    => lang('Start working when saved'),
        'fl_quick_open_canvas' => lang('Open on the canvas'),
        'fl_quick_start_flow' => lang('Start the flow'),
        'fl_quick_save_flow'  => lang('Save the flow'),
        'fl_quick_save_draft' => lang('Save as a draft'),
        'fl_quick_draft'      => lang('Your flow will be saved as a draft'),
        'fl_quick_draft_help' => lang('It stays a draft until the marked steps are filled. Fill one with its pencil.'),
        'fl_quick_held'       => lang('Your flow cannot be saved yet'),
        'fl_quick_held_help'  => lang('Add a step and move it into the marked loop with its arrow.'),
        'fl_quick_loop_empty' => ws_js_template('{var:1} needs at least one step inside it.', 1),
        'fl_quick_assist_do'  => lang('What should it do'),
        'fl_quick_assist_help' => lang('It only proposes: each change waits on its card in the channel until a person applies it. Who does the job and what it may read can be changed on the canvas.'),
        'fl_quick_failed'     => lang('The flow could not be made.'),
        'fl_quick_started'    => lang('The flow is working.'),
        'fl_quick_not_started' => ws_js_template('The flow was saved as a draft: {var:1}', 1),
        'fl_home_owner_only'  => lang('Only the owner of a flow can move it to another home channel.'),
        'fl_home_none_other'  => lang('No channel'),
        // A role-3 member's own flow (flow_member.php), in the save check's words.
        'fl_member_no_home'   => lang('Your own flows have no home channel: only you run them.'),
        'fl_change_ask_help'  => lang('In your own flows a change is not written at once: you are asked to approve it in this channel first.'),
        'fl_change_form_help' => lang('Completing a submitted form writes to people, so it is not done at once: you are asked to approve it in this channel first.'),
        'fl_member_report_to' => lang('In your own flows a summary of counts goes to a channel, not to e-mail addresses.'),
        // The assistant box's Permissions tab (assist_areas.php,
        // assets/js/workspace_flow_assist_perm.js).
        'fl_assist_tab_perm'     => lang('Permissions'),
        'fl_assist_preset'       => lang('Preset'),
        'fl_assist_preset_reads' => lang('Reads only'),
        'fl_assist_preset_editor' => lang('Content editor'),
        'fl_assist_preset_full'  => lang('Full access'),
        'fl_assist_preset_custom' => lang('Custom'),
        'fl_assist_area'         => lang('Area'),
        'fl_assist_level_off'    => lang('Off'),
        'fl_assist_level_read'   => lang('Reads'),
        'fl_assist_level_propose' => lang('Proposes'),
        'fl_assist_level_apply'  => lang('Applies'),
        'fl_assist_level_makes'  => lang(array('string' => 'Makes (an assistant\'s area)', 'if_known' => true)) ?? lang('Makes'),
        'fl_assist_outside_texts'       => lang('May change the site, answer and publish after reading from outside'),
        'fl_assist_outside_texts_help'  => lang('texts, pictures, answers to comments and visitors\' comments go live at once: what somebody wrote in a comment, a mail, a form or on a web page can then steer what visitors read. Off, a person applies them; those of Claude and agents always wait'),
        'fl_assist_irreversible'        => lang('Changes that cannot be undone'),
        'fl_assist_irreversible_help'   => lang('deletion, money, stock, who may open something, where mail goes'),
        'fl_assist_irreversible_pill'   => lang('tier 3'),
        'fl_assist_scope'        => lang('Scope'),
        'fl_assist_narrow'       => lang('Narrow the scope'),
        'fl_assist_scope_forms'  => lang('Blog and collection records · only these forms'),
        'fl_assist_scope_folder' => lang('Pages · only this folder'),
        'fl_assist_scope_languages' => lang('Translations · only these languages'),
        'fl_assist_scope_any'    => lang('Every folder'),
        'fl_assist_scope_note'   => lang('An area that is not narrowed covers every record the person can reach.'),
        'fl_assist_never'        => lang('Do not touch'),
        'fl_assist_never_add'    => lang('Add to "Do not touch"'),
        'fl_assist_never_search' => lang('Search pages, forms and records by name'),
        'fl_assist_never_site'   => lang('The site\'s list'),
        'fl_assist_never_own'    => lang('Added by this box'),
        'fl_assist_never_note'   => lang('A record of the list is read but never changed at any level.'),
        'fl_assist_never_remove' => ws_js_template('Remove {var:1}', 1),
        'fl_assist_done'         => lang('Done'),
        'fl_assist_meta_preset'  => ws_js_template('{var:1} · One job · {var:2}', 2),
        'fl_assist_meta_list_preset' => ws_js_template('{var:1} · {var:2} record{suffix:2} · {var:3}', 3),
        // The assistant box's second assistant
        // (assist_second.php, assets/js/workspace_flow_assist_second.js).
        'fl_assist_fallback'     => lang('If it does not answer'),
        'fl_assist_fallback_none' => lang('No second assistant'),
        'fl_assist_fallback_after' => ws_js_template('after {var:1} minutes', 1),
        'fl_assist_fallback_minutes' => lang('Minutes it waits for an answer'),
        'fl_assist_fallback_help' => lang('If the first assistant does not answer in this time, the job goes on with the second from the record it stopped at; the record names both.'),
        'fl_assist_second'       => lang('Second pair of eyes'),
        'fl_assist_second_where' => lang('Limits tab'),
        'fl_assist_second_limits' => lang('Second pair of eyes (an assistant looks first)'),
        'fl_assist_second_none'  => lang('None'),
        'fl_assist_second_help'  => lang('Before a proposal reaches a person, the second assistant looks at it; one it does not find suitable is set aside with its reason, and the card shows "Second pair of eyes: not suitable".'),
        // The assistant box's Limits and approval tab
        // (assets/js/workspace_flow_assist_limits.js).
        'fl_assist_tab_limits'   => lang('Limits and approval'),
        'fl_assist_decisions'    => lang('Decisions'),
        'fl_assist_closes_in'    => lang('Decision time (hours)'),
        'fl_assist_closes_in_help' => lang('A proposal nobody decided in this time is closed.'),
        'fl_assist_deciders'     => lang('Who decides on rows that propose'),
        'fl_assist_deciders_owner' => lang('The flow\'s owner'),
        'fl_assist_deciders_chosen' => lang('Chosen people'),
        'fl_assist_deciders_channel' => lang('Everyone who writes in the channel'),
        'fl_assist_deciders_help_owner' => lang('The person the flow runs for approves or dismisses each proposal.'),
        'fl_assist_deciders_help_chosen' => lang('Only these people see the buttons of a proposal.'),
        'fl_assist_deciders_help_channel' => lang('Everyone who writes in the report channel and may change the record.'),
        'fl_assist_deciders_people' => lang('People who decide'),
        'fl_assist_deciders_need' => lang('Approvals a proposal needs'),
        'fl_assist_deciders_one' => lang('One is enough'),
        'fl_assist_deciders_all' => lang('Everyone approves'),
        'fl_assist_deciders_need_help' => lang('With "Everyone approves" a proposal is applied once every chosen person approved it; the card reads "1 / 2 approvals". One refusal refuses it.'),
        'fl_assist_on_close'     => lang('When the time ends'),
        'fl_assist_on_close_dismiss' => lang('Close'),
        'fl_assist_on_close_apply' => lang('Apply'),
        'fl_assist_on_close_help' => lang('With "Apply", a proposal nobody refused is applied when the time ends, where its area reaches "Applies"; never a change that cannot be undone, a product\'s "on sale" or an offer\'s status, nor one that waits for a person after words from outside.'),
        'fl_assist_on_close_none' => lang('"Apply" is offered once an area on the Permissions tab reaches "Applies".'),
        'fl_assist_partial'      => lang('Partial approval'),
        'fl_assist_partial_go'   => lang('Go on with the approved'),
        'fl_assist_partial_none' => lang('Apply none'),
        'fl_assist_limits'       => lang('Limits'),
        'fl_assist_limits_after' => lang('stops when one is reached and reports what it did'),
        'fl_assist_changes_max'  => lang('Most changes'),
        'fl_assist_per_run'      => lang('Most records'),
        'fl_assist_time'         => lang('Longest time (minutes)'),
        'fl_assist_steps_record' => lang('Turns a record'),
        'fl_assist_steps'        => lang('Turns for the job'),
        'fl_assist_tokens'       => lang('Token budget'),
        'fl_assist_tokens_none'  => lang('No budget of its own'),
        'fl_assist_tokens_share' => ws_js_template('{var:1}% of the day\'s allowance', 1),
        'fl_assist_tokens_number' => ws_js_template('{var:1} tokens', 1),
        'fl_assist_tokens_number_help' => lang('Tokens one job may spend; 0 for no budget of its own.'),
        'fl_assist_overlap'      => lang('If the job before is still running'),
        'fl_assist_overlap_skip' => lang('Skip this time'),
        'fl_assist_overlap_queue' => lang('Queue this run'),
        'fl_assist_hours'        => lang('Hours changes may be applied'),
        'fl_assist_hours_days'   => lang('Days changes may be applied'),
        'fl_assist_hours_from'   => lang('Start'),
        'fl_assist_hours_to'     => lang('End'),
        'fl_assist_hours_help'   => lang('Outside these hours a change is not applied; it waits as a proposal. The same time twice is the whole day.'),
        'fl_assist_day_mon'      => lang('Mon'),
        'fl_assist_day_tue'      => lang('Tue'),
        'fl_assist_day_wed'      => lang('Wed'),
        'fl_assist_day_thu'      => lang('Thu'),
        'fl_assist_day_fri'      => lang('Fri'),
        'fl_assist_day_sat'      => lang('Sat'),
        'fl_assist_day_sun'      => lang('Sun'),
        'fl_assist_made_folder'  => lang('Save what it makes in'),
        'fl_assist_made_folder_none' => lang('The report channel\'s folder'),
        'fl_assist_made_folder_help' => lang('Only folders no visitor may open are listed.'),
        'fl_assist_made_max'     => lang('Made things a run'),
        'fl_assist_made_max_help' => lang('Pictures, designs, 3D drawings, live pages and documents count; a photo chosen from the free library does not.'),
        'fl_assist_report_group' => lang('Report'),
        'fl_assist_live'         => lang('Show progress live on the card'),
        'fl_assist_quiet'        => lang('No card when there is nothing to do'),
        // "Sources it may look at" on the assistant box's Job tab
        // (assist_outside.php, assets/js/workspace_flow_assist_outside.js).
        'fl_assist_outside'           => lang('Sources it may look at'),
        'fl_assist_outside_site'      => lang('Site records'),
        'fl_assist_outside_site_help' => lang('As far as the areas of the Permissions tab'),
        'fl_assist_outside_web'       => lang('Web addresses'),
        'fl_assist_outside_add'       => lang('Add'),
        'fl_assist_outside_bad'       => lang('Write a web address, such as example.com/prices.'),
        'fl_assist_outside_web_note'  => ws_js_template('At most {var:1} KB is read from each address. Without web search, the assistant can go to no other address.', 1),
        'fl_assist_outside_remove'    => ws_js_template('Remove {var:1}', 1),
        'fl_assist_outside_mcp'       => ws_js_template('MCP: {var:1}', 1),
        'fl_assist_outside_mcp_reads' => ws_js_template('{var:1} tool{suffix:1} · reading ones only', 1),
        'fl_assist_outside_mcp_writes' => ws_js_template('{var:1} tool{suffix:1} · writing tools stay off', 1),
        'fl_assist_outside_mcp_none'  => lang('No tool that reads is turned on'),
        'fl_assist_outside_search'    => lang('Web search'),
        'fl_assist_outside_search_help' => lang('The assistant searches by itself and may also read the pages it finds'),
        'fl_assist_outside_note'      => lang('Every text read from outside reaches the assistant as "untrusted data"; instructions in it are not followed. Every source read is written in the run record.'),
        // "Keep working notes" under Memory (assist_notes.php).
        'fl_assist_notes'             => lang('Keep working notes'),
        'fl_assist_notes_kept'        => lang('Notes kept with this box'),
        'fl_assist_notes_kept_help'   => lang('They come from records not every member of the report channel may read, so only the next jobs of this box read them.'),
        'fl_assist_notes_kept_delete' => lang('Delete the note'),
        'fl_assist_notes_kept_ask'    => lang('Delete this note? The next jobs of this box will not read it.'),
        // "Ready instructions" over the instruction (flow_templates_assist.php,
        // assets/js/workspace_flow_assist_ready.js).
        'fl_assist_ready'             => lang('Ready instructions'),
        'fl_assist_ready_note'        => lang('The chosen text is written into the instruction; then change it by hand.'),
        'fl_assist_ready_replace'     => lang('Replace the instruction you wrote with this ready text?'),
        'fl_assist_ready_needs'       => ws_js_template('Over a list: {var:1}', 1),
        'fl_assist_ready_list_ask'    => lang('This ready text works on each record of a list. Change “Kind of job” to “Over a list” and choose the records? Cancel keeps “One job”; then name the record in the instruction.'),
    );
}

/**
 * What the canvas is told about the person as a builder: a role-3 member
 * (flow_member.php) gets the kinds of box their own flows may hold, the
 * only ones their palette offers, and builds without a home channel,
 * shares, templates or Pinegrap AI's draft, which the save and share checks
 * refuse them; staff are told nothing and keep the whole palette. Pure.
 *
 * @param string $builder ws_flow_builder_kind()
 * @return array member (bool), member_kinds (string[] or null)
 */
function ws_flow_js_member($builder)
{
    if ($builder !== 'member') {
        return array('member' => false, 'member_kinds' => null);
    }

    return array('member' => true, 'member_kinds' => ws_flow_member_kinds());
}

/**
 * The boxes of a draft its role-3 owner's own flows may not hold, as
 * problems on those boxes with ws_flow_member_node_refusal()'s words: a
 * flow kept from the owner's staff days shows them marked rather than
 * dropped (staff: none). Pure.
 *
 * @param string $builder ws_flow_builder_kind() of the owner reading it
 * @param array  $graph
 * @return array[] ws_flow_problem()
 */
function ws_flow_member_problems($builder, $graph)
{
    if ($builder !== 'member') {
        return array();
    }

    $problems = array();
    $nodes = (array) (ws_flow_graph_normalize($graph)['nodes'] ?? array());
    $names = ws_flow_box_names($nodes);

    foreach ($nodes as $node) {
        $refusal = ws_flow_member_node_refusal($node);

        if ($refusal !== '') {
            $problems[] = ws_flow_problem('member_kind', ($node['id'] !== '') ? $node['id'] : null, null,
                lang(array('string' => 'The box {var:1}: {var:2}', 'vars' => array($names[(string) $node['id']] ?? ws_flow_box_name($node), $refusal))));
        }
    }

    return $problems;
}

/**
 * The active labels a flow's boxes may name, as the canvas lists them: the
 * team's first, then each channel's the person reads, each in its order.
 *
 * @param array $viewer
 * @return array[] id, name, tone, channel_id (0 the team's)
 */
function ws_flow_labels_offered($viewer)
{
    if (!function_exists('ws_labels_ready') || !ws_labels_ready()) {
        return array();
    }

    $out = array();
    $reads = array();

    foreach ((array) db_items("SELECT id, channel_id, name, tone FROM ws_labels WHERE archived_at = 0 ORDER BY (channel_id > 0), channel_id, position, id") as $row) {
        $channel_id = (int) $row['channel_id'];

        if (!isset($reads[$channel_id])) {
            $reads[$channel_id] = ws_label_can_read($viewer, $channel_id);
        }

        if ($reads[$channel_id]) {
            $out[] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'tone' => (string) $row['tone'], 'channel_id' => $channel_id);
        }
    }

    return $out;
}

/**
 * The kinds of record a box offers, each field that holds an amount in the
 * shop's own currency marked money: the script writes the currency beside
 * its box. An amount in the currency of its own record (a refund, a return,
 * an ERP document) is not marked.
 *
 * @param array $kinds type => fields (name => kind, label, ...)
 * @return array
 */
function ws_flow_shop_money($kinds)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');

    foreach ($kinds as $type => $info) {
        foreach ((array) ($info['fields'] ?? array()) as $name => $field) {
            if ((($field['kind'] ?? '') === 'money') && (ws_change_currency_own((string) $type, 'update', (string) $name, array('money'), null, array()) === null)) {
                $kinds[$type]['fields'][$name]['money'] = true;
            }
        }
    }

    return $kinds;
}

/**
 * What the Workspace script is told about flows: whether its menus show
 * them, and on the flows screen whether the person builds them, the kinds of
 * record a start box may be about and the limits of a graph.
 *
 * A record's drawer (mode record) draws no channel sidebar: it is told
 * nothing and nothing is read for it.
 *
 * @param array  $viewer
 * @param string $mode the screen's mode, as ws_screen_config() has it
 * @return array
 */
function ws_flow_js_config($viewer, $mode)
{
    if ($mode === 'record') {
        return array('nav' => false);
    }

    $config = array('nav' => ws_flows_nav_visible($viewer), 'scheduled' => ws_flows_scheduled($viewer));

    if ($mode !== 'flows') {
        return $config;
    }

    $subjects = array();

    foreach ((function_exists('ws_scheduled_record_types') ? ws_change_flow_kinds(ws_scheduled_record_types()) : array()) as $type => $info) {
        $subjects[] = array('key' => (string) $type, 'label' => (string) $info['label']);
    }

    // What the step boxes offer to choose from, to whoever builds flows: the
    // counts the person may read, the task e-mail's filters, and the
    // scheduled actions a box may start. A role-3 member builds their own
    // flows from the kinds of box open to them (ws_flow_js_member()).
    $member = ws_flow_js_member(ws_flow_builder_kind($viewer));
    $build = ws_flows_ready() && (ws_can_schedule($viewer) || ($member['member'] && ws_flow_member($viewer)));
    $steps = array('metrics' => array(), 'digest_only' => array(), 'targets' => array(), 'changes' => (object) array(),
        'records' => (object) array(), 'operators' => (object) array(), 'counts' => array(), 'repeats' => (object) array(), 'events' => null, 'tables' => array(), 'reads' => array(), 'mcp' => array(),
        // Written beside an amount in the shop's own currency (money).
        'currency' => pg_shop_currency_code());

    // The boxes that may try again on their own after a failure, and how
    // many times at most (flow_runs.php).
    $steps['retry'] = array('kinds' => function_exists('ws_step_kinds') ? array_keys(ws_step_kinds()) : array(), 'work' => array('assist', 'agent', 'write_post'), 'max' => WS_FLOW_RETRY_MAX, 'after_max' => WS_FLOW_RETRY_AFTER_MAX);

    // The boxes that take sending hours (flow_send_hours.php).
    $steps['hours_kinds'] = function_exists('ws_flow_hours_kinds') ? ws_flow_hours_kinds() : array();

    if ($build && function_exists('ws_scheduled_metrics')) {
        foreach (ws_scheduled_metrics() as $key => $metric) {
            if (($metric['right'] === '') || !empty($viewer[$metric['right']])) {
                $steps['metrics'][] = array('key' => (string) $key, 'label' => (string) $metric['label'], 'scope' => (string) $metric['scope'], 'help' => (string) ($metric['help'] ?? ''))
                    + (($metric['kind'] === 'money') ? array('money' => true) : array());
            }
        }

        $steps['digest_only'] = ws_scheduled_digest_filters();
        $steps['targets'] = ws_scheduled_targets($viewer);

        // The kinds of record the person may change, with their actions and
        // fields, as the scheduled form offers them.
        $scheduled = function_exists('ws_scheduled_js_config') ? ws_scheduled_js_config($viewer, true) : null;
        $steps['changes'] = (object) (is_array($scheduled) ? ws_flow_shop_money(ws_flow_change_offers(ws_change_flow_kinds($scheduled['changes']))) : array());

        // What a condition box looks at: the kinds of record with their
        // fields, and how a value or a count is compared.
        $steps['records'] = (object) (is_array($scheduled) ? ws_flow_shop_money(ws_change_flow_kinds($scheduled['records'])) : array());
        $steps['operators'] = (object) (is_array($scheduled) ? $scheduled['operators'] : array());
        $steps['counts'] = is_array($scheduled) ? $scheduled['counts'] : array();

        // What the boxes that start a flow on their own offer: the ways a
        // time repeats, and the events the person may wait for.
        $steps['repeats'] = (object) (is_array($scheduled) ? $scheduled['repeats'] : array());
        $steps['events'] = is_array($scheduled) ? $scheduled['events'] : null;

        // The workflow tables a row box may start on, with their columns.
        $steps['tables'] = function_exists('ws_flow_row_tables') ? ws_flow_row_tables($viewer) : array();
        // A channel's own task fields, by channel, for a condition on a task's event.
        $steps['task_fields'] = (object) (function_exists('ws_flow_task_field_lists') ? ws_flow_task_field_lists($viewer) : array());

        // How a box's conditions compare a column (wtable_where.php): each
        // comparison's words and the comparisons each column type takes.
        $steps['where'] = function_exists('ws_wtable_where_operators') ? ws_flow_js_where() : null;

        // The kinds of record a read box may read, with the values each gives.
        $steps['reads'] = function_exists('ws_flow_record_get_kinds') ? ws_flow_record_get_kinds($viewer) : array();

        // What a box that finds records compares and sums of each kind.
        foreach (function_exists('ws_step_records_find_form') ? $steps['reads'] : array() as $at => $read) {
            $steps['reads'][$at] += ws_step_records_find_form($read['kind']);
        }

        // The groups filled by hand a contact group box may change; none,
        // and the palette has no such box.
        $steps['groups'] = function_exists('ws_step_contact_group_choices') ? ws_step_contact_group_choices($viewer) : array();
        // The list pages a records box may read, and the contact groups an
        // e-mail box may write to (flow_records.php, flow_mail_campaign.php).
        $steps['list_pages'] = function_exists('ws_flow_records_pages') ? ws_flow_records_pages() : array();
        $steps['mail_groups'] = function_exists('ws_flow_mail_groups') ? ws_flow_mail_groups($viewer) : array();
        // The ^^fields^^ an e-mail box fills for each recipient, offered as
        // the "Recipient" values of its texts, and the sender's name the
        // folded Sender row shows while the box has none of its own.
        $steps['mail_words'] = function_exists('ws_flow_mail_words') ? ws_flow_mail_words() : array();
        // Those it builds from the record of the start, by the start's event,
        // offered in a group named after the start.
        $steps['mail_fields'] = function_exists('ws_flow_mail_family_words') ? ws_flow_mail_family_words() : array();
        $steps['mail_sender'] = defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '';
        // The Pinegrap AI box is offered while the site has it set up
        // (ws_step_ai_check()).
        $steps['ai'] = function_exists('ws_ai_ready') && ws_ai_ready();
        // The places a "Write a post" box may write in; none, and the
        // palette has no such box, and one on the canvas says why
        // (flow_post_box.php).
        $places = ws_step_post_box_form($viewer);
        $steps['posts'] = $places['posts'];
        $steps['posts_why'] = $places['why'];
        // The SMS box is offered while the site can send SMS
        // (ws_step_sms_check()).
        $steps['sms'] = function_exists('pg_sms_ready') && pg_sms_ready();
        // The WhatsApp box is offered while WhatsApp is set up, with the
        // approved templates it can fill (ws_step_whatsapp_check()).
        $steps['whatsapp'] = ws_step_whatsapp_ready() ? array('templates' => ws_step_whatsapp_offered()) : false;
        // The agents an agent box may ask, each with the channels the owner
        // may write in where it is allowed (flow_agent_box.php).
        $steps['agents'] = function_exists('ws_step_agent_form_list') ? ws_step_agent_form_list($viewer) : array();
        // The assistants and memory entries the assistant's job box offers,
        // false while the site runs no such jobs (flow_assist_box.php).
        $steps['assist'] = function_exists('ws_step_assist_form') ? ws_step_assist_form($viewer) : false;

        // A box on customers who stopped ordering, to whoever reads orders
        // and contacts.
        $steps['no_order'] = function_exists('ws_flow_no_order_refusal') && (ws_flow_no_order_refusal($viewer) === '');

        // The labels a task box may put on its task and a condition may look
        // for: the team's and those of the channels the person reads.
        $steps['labels'] = ws_flow_labels_offered($viewer);

        // The MCP servers an MCP box may call with the person's account and
        // the tools that read there; none, and the palette has no MCP box
        // (nor has a role-3 member's).
        $steps['mcp'] = ws_flow_mcp_offered($viewer);
    }

    // With the Workspace off the record and event choices that need it are
    // not offered (ws_flow_node_needs_workspace()).
    $steps = ws_flow_steps_workspace_choices(ws_enabled(), $steps);

    // Why a list is empty and what is said of a chosen value it does not
    // hold (flow_box_lists.php), for whoever builds flows: nobody else is
    // given the lists, so nothing is said of theirs.
    if ($build) {
        $steps['lists'] = ws_flow_lists_form($viewer, $steps);
    }

    // The values each kind of box gives the boxes after it (a report's
    // counts follow from the counts it is set to send: ws_step_outputs()).
    $outputs = array();

    foreach (ws_flow_kinds() as $kind => $info) {
        $outputs[$kind] = $info['outputs'];
    }

    // The values what started a run gives ({{trigger.<field>}}): each start
    // kind's own, and an event box's by the event it waits for.
    $trigger_outputs = array('kinds' => array(), 'events' => function_exists('ws_flow_event_outputs') ? ws_flow_event_outputs() : array());

    foreach (ws_flow_kinds() as $kind => $info) {
        if (!empty($info['trigger'])) {
            $trigger_outputs['kinds'][$kind] = function_exists('ws_flow_trigger_outputs') ? ws_flow_trigger_outputs($kind) : array();
        }
    }

    // The ready-made flows the gallery offers to staff who build flows
    // (flow_templates.php), filled for the person: their texts go to them.
    // A role-3 member starts from an empty canvas: a template, a saved one
    // or a draft of an assistant may hold boxes their own flows refuse.
    $staff_build = $build && !$member['member'];
    $templates = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    if ($staff_build && is_array($scheduled ?? null)) {
        $templates = ws_flow_templates_for($viewer, $scheduled, array('reads' => $steps['reads'], 'tables' => $steps['tables'],
            'posts' => $steps['posts'], 'posts_why' => (string) ($steps['posts_why']['text'] ?? ''), 'groups' => $steps['groups'], 'no_order' => $steps['no_order'],
            'sms' => $steps['sms'], 'assist' => $steps['assist']));
    }

    // What the quick setup offers the person (flow_quick.php), a role-3
    // member's own kinds of box included: it places only what they may use.
    $quick = null;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

    if ($build && is_array($scheduled ?? null)) {
        $quick = ws_flow_quick_for($viewer, $scheduled, array('tables' => !empty($steps['tables']), 'no_order' => !empty($steps['no_order']),
            'assist' => $steps['assist'], 'posts' => !empty($steps['posts'])));
    }

    return $config + $member + array(
        'ready'    => ws_flows_ready(),
        // The Workspace is on: with it off the screen offers nothing that
        // lives in a channel (a home, a share in one, a task's card), nor a
        // box of the kinds that need it (the palette leaves them out).
        'workspace' => ws_enabled(),
        'workspace_kinds' => ws_flow_kinds_workspace(),
        'build'    => $build,
        'templates' => $templates,
        'quick'    => $quick,
        // The columns a template's setup asks an answer of a form for.
        'template_cell_types' => ws_flow_template_cell_types(),
        'template_categories' => ws_flow_template_categories(),
        // "Save as template" in the editor: builders, once the table of
        // saved templates is there (flow_templates_saved.php).
        'template_save' => $staff_build && function_exists('ws_flow_templates_saved_ready') && ws_flow_templates_saved_ready(),
        // New flow's card that opens the assistant: builders, dimmed with
        // its reason while they may not ask one (flow_draft.php).
        'ai_start' => $staff_build ? ws_flow_ai_start($viewer, array_keys((array) ($steps['events']['list'] ?? array()))) : null,
        // The decimal mark a typed number is read by on the canvas.
        'decimal'  => (function_exists('ws_calc_decimal_comma') && ws_calc_decimal_comma()) ? ',' : '.',
        'steps'    => $steps,
        'outputs'  => $outputs,
        'trigger_outputs' => $trigger_outputs,
        'subjects' => $subjects,
        // Run asks for an optional customer of whoever reads contacts
        // (ws_flow_run_contact_check() decides which).
        'run_customer' => !empty($viewer['contacts']),
        'derived'  => function_exists('ws_flow_derived_rules') ? ws_flow_derived_lists() : array(),
        // The events a run may leave the flow on (flow_leave.php).
        'leave'    => ws_flow_leave_js($viewer),
        'limits'   => array('nodes' => WS_FLOW_MAX_NODES, 'notes' => WS_FLOW_MAX_NOTES, 'frames' => WS_FLOW_MAX_FRAMES, 'leave' => WS_FLOW_MAX_LEAVE, 'coord' => WS_FLOW_COORD_MAX, 'constants' => defined('WS_FLOW_CONSTANTS_MAX') ? WS_FLOW_CONSTANTS_MAX : 20,
            'web_fields' => defined('WS_FLOW_WEB_FIELDS_MAX') ? WS_FLOW_WEB_FIELDS_MAX : 20),
    );
}

/**
 * What the whole Flows editor needs on a Workspace page other than the Flows
 * screen (a layer over a channel, PGWsFlow.mount() with single): the flows
 * part of the screen's config, with the screen's rights (the member gate of
 * ws_handle_action(), as ws_screen_gate() on workspace_flows.php) and the
 * builder kinds ws_flow_js_config() applies, and the canvas texts. The panel
 * action ws_flow_editor_config gives it once per page.
 *
 * @param array $viewer
 * @return array flows (ws_flow_js_config() for mode flows), strings
 *               (ws_flow_js_strings())
 */
function ws_flow_editor_config($viewer)
{
    return array(
        'flows'   => ws_flow_js_config($viewer, 'flows'),
        'strings' => ws_flow_js_strings(),
    );
}

/**
 * The lists a read-only Flows canvas reads for its boxes' lines, labels only
 * (pure): what each list of ws_flow_js_config() steps holds, cut to what a
 * box's meta line and a value's name need, never a form's options, a
 * column's settings or a tool's description.
 *
 * @param array $lists metrics, targets, repeats, events, tables, mcp,
 *                     changes, records, operators, as the full config has them
 * @return array the same keys, labels only
 */
function ws_flow_embed_lists($lists)
{
    $labels = function ($map) {
        $out = array();

        foreach ((array) $map as $key => $item) {
            $out[(string) $key] = array('label' => (string) (is_array($item) ? ($item['label'] ?? $key) : $item));
        }

        return (object) $out;
    };
    $fields = function ($map) use ($labels) {
        $out = array();

        foreach ((array) $map as $key => $item) {
            $out[(string) $key] = array('label' => (string) ($item['label'] ?? $key), 'fields' => $labels($item['fields'] ?? array()));
        }

        return (object) $out;
    };

    $metrics = array();

    foreach ((array) ($lists['metrics'] ?? array()) as $key => $metric) {
        $metrics[] = array('key' => (string) ($metric['key'] ?? $key), 'label' => (string) ($metric['label'] ?? ''));
    }

    $targets = array();

    foreach ((array) ($lists['targets'] ?? array()) as $target) {
        $targets[] = array('id' => (int) $target['id'], 'name' => (string) $target['name']);
    }

    $tables = array();

    foreach ((array) ($lists['tables'] ?? array()) as $table) {
        $columns = array();

        foreach ((array) ($table['columns'] ?? array()) as $column) {
            $columns[] = array('id' => (int) $column['id'], 'name' => (string) $column['name'], 'type' => (string) ($column['type'] ?? 'text'));
        }

        $tables[] = array('id' => (int) $table['id'], 'name' => (string) $table['name'], 'edit' => !empty($table['edit']), 'columns' => $columns);
    }

    $mcp = array();

    foreach ((array) ($lists['mcp'] ?? array()) as $server) {
        $tools = array();

        foreach ((array) ($server['tools'] ?? array()) as $tool) {
            $tools[] = array('name' => (string) $tool['name']);
        }

        $mcp[] = array('id' => (int) $server['id'], 'alias' => (string) $server['alias'], 'tools' => $tools, 'asks' => array_values(array_map('strval', (array) ($server['asks'] ?? array()))));
    }

    $repeats = array();

    foreach ((array) ($lists['repeats'] ?? array()) as $key => $label) {
        $repeats[(string) $key] = (string) $label;
    }

    $operators = array();

    foreach ((array) ($lists['operators'] ?? array()) as $key => $label) {
        $operators[(string) $key] = (string) $label;
    }

    $events = null;

    if (is_array($lists['events'] ?? null)) {
        $events = array('list' => $labels($lists['events']['list'] ?? array()), 'forms' => array(), 'statuses' => array());
    }

    return array(
        'metrics'   => $metrics,
        'targets'   => $targets,
        'repeats'   => (object) $repeats,
        'events'    => $events,
        'tables'    => $tables,
        'mcp'       => $mcp,
        'changes'   => $fields($lists['changes'] ?? array()),
        'records'   => $fields($lists['records'] ?? array()),
        'operators' => (object) $operators,
    );
}

/**
 * The kinds of record a "Change a record" box offers, marked: one no box can
 * change (a kind that is only ever added: a new page, a file for a channel)
 * carries offered false, so that the canvas leaves it out of its list and
 * still names it in a box that holds it. Pure.
 *
 * @param array $changes type => label, actions, fields (ws_scheduled_js_config())
 * @return array
 */
function ws_flow_change_offers($changes)
{
    foreach ($changes as $type => $info) {
        $actions = (array) $info['actions'];

        if (empty($actions) || ((substr((string) $type, -4) === '_new') && !in_array('update', $actions, true))) {
            $changes[$type]['offered'] = false;
        }
    }

    return $changes;
}

/**
 * What a read-only Flows canvas outside the Flows screen (a flow draft's
 * card, PGWsFlow.embed()) needs to draw a flow, for anyone who reads the
 * Workspace, a home reader too: the part of ws_flow_js_config() the
 * drawing reads, labels only (ws_flow_embed_lists()), each list still
 * read with the person's own rights, without the gallery's templates or
 * anything a box's form offers. The panel action ws_flow_embed_config
 * gives it once per page.
 *
 * @param array $viewer
 * @return array ready, kinds (kind => label), subjects, steps, outputs,
 *               trigger_outputs, derived, decimal
 */
function ws_flow_embed_config($viewer)
{
    $kinds = array();
    $outputs = array();
    $trigger_outputs = array('kinds' => array(), 'events' => function_exists('ws_flow_event_outputs') ? ws_flow_event_outputs() : array());

    foreach (ws_flow_kinds() as $kind => $info) {
        $kinds[$kind] = (string) $info['label'];
        $outputs[$kind] = $info['outputs'];

        if (!empty($info['trigger'])) {
            $trigger_outputs['kinds'][$kind] = function_exists('ws_flow_trigger_outputs') ? ws_flow_trigger_outputs($kind) : array();
        }
    }

    $subjects = array();

    foreach ((function_exists('ws_scheduled_record_types') ? ws_change_flow_kinds(ws_scheduled_record_types()) : array()) as $type => $info) {
        $subjects[] = array('key' => (string) $type, 'label' => (string) $info['label']);
    }

    $lists = array();

    if (ws_flows_ready()) {
        // The kinds of record and change the person may change, and the
        // counts they may read; none for somebody who may not schedule.
        $scheduled = function_exists('ws_scheduled_js_config') ? ws_scheduled_js_config($viewer, true) : null;
        $member = ws_flow_js_member(ws_flow_builder_kind($viewer));

        $lists = array(
            'metrics'   => is_array($scheduled) ? $scheduled['metrics'] : array(),
            'targets'   => function_exists('ws_scheduled_targets') ? ws_scheduled_targets($viewer) : array(),
            'repeats'   => function_exists('ws_scheduled_repeats') ? ws_scheduled_repeats() : array(),
            'operators' => function_exists('ws_scheduled_operators') ? ws_scheduled_operators() : array(),
            'events'    => function_exists('ws_events_js_config') ? ws_events_js_config($viewer) : null,
            'tables'    => function_exists('ws_flow_row_tables') ? ws_flow_row_tables($viewer) : array(),
            'changes'   => is_array($scheduled) ? ws_change_flow_kinds($scheduled['changes']) : array(),
            'records'   => is_array($scheduled) ? ws_change_flow_kinds($scheduled['records']) : array(),
            'mcp'       => array(),
        );

        // The MCP servers the person may call, as the canvas lists them.
        if (!$member['member'] && function_exists('ws_mcp_active_servers') && function_exists('ws_step_mcp_form_servers')) {
            $lists['mcp'] = ws_step_mcp_form_servers(ws_mcp_active_servers(), function ($server) use ($viewer) {
                return ($server['auth_kind'] !== 'oauth') || (bool) ws_mcp_oauth_account($server, (int) $viewer['id']);
            });
        }
    }

    return array(
        'ready'    => ws_flows_ready(),
        'kinds'    => $kinds,
        'subjects' => $subjects,
        'steps'    => ws_flow_embed_lists($lists),
        'outputs'  => $outputs,
        'trigger_outputs' => $trigger_outputs,
        'derived'  => function_exists('ws_flow_derived_lists') ? ws_flow_derived_lists() : array(),
        'decimal'  => (function_exists('ws_calc_decimal_comma') && ws_calc_decimal_comma()) ? ',' : '.',
    );
}
