<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - every scheduled action becomes a flow (2026.11.0). Each staff
 * action is drawn as a flow (ws_flow_graph_from_scheduled()): its "when" the
 * start box, each condition a condition box, its step and follow-ups boxes
 * on their arrows. The flow is published as its first version, owned by the
 * action's creator, with no home channel, so nobody gains a right the
 * action did not give. The action's row stays, its id, card, history and
 * state kept, and becomes the flow's converted anchor
 * (ws_scheduled_actions.anchor): its rules keep the "when" only, its step
 * starts the flow (ws_flow_anchor_start()), and the run's end is written
 * back to it (ws_flow_anchor_run_ended()). Any staff member changes it on
 * the flow canvas, as they changed the action.
 *
 * The upgrade cannot load the Workspace code, so the rows are converted by
 * the scheduled actions' driver (ws_scheduled_run()) in the first requests
 * after it, a few at a time; an action saved from the form afterwards is
 * converted the same way. A row whose drawing the flow would refuse stays
 * as it is and keeps running on ws_scheduled_execute().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many scheduled actions one request converts at most. */
define('WS_FLOW_CONVERT_BATCH', 10);

/**
 * The rule that keeps starting a converted action: its first "when" (a
 * time, an event, a join, or by hand and by a chain). Its conditions are
 * the flow's condition boxes now. Pure.
 *
 * @param array $rules the action's rules, decoded
 * @return array[] one rule
 */
function ws_scheduled_convert_rules($rules)
{
    foreach ((array) $rules as $rule) {
        if (is_array($rule) && in_array((string) ($rule['type'] ?? ''), array('at', 'event', 'join', 'trigger'), true)) {
            return array($rule);
        }
    }

    return array(array('type' => 'trigger'));
}

/** How long a scheduled action the flow refused waits before it is tried again unchanged. */
define('WS_FLOW_CONVERT_RETRY', 86400);

/** How many waiting scheduled actions one pass reads. */
define('WS_FLOW_CONVERT_READ', 200);

/**
 * Do scheduled actions keep when the conversion last refused them
 * (2026.11.0, 11.0.319)? Before the step every waiting row is tried on
 * every pass, as before.
 *
 * @return bool
 */
function ws_scheduled_convert_refusal_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_scheduled_actions', 'convert_refused_at');
    }

    return $ready;
}

/**
 * Is a waiting row tried on this pass? A row never refused always is; a
 * refused one only once it changed after the refusal (updated_at) or the
 * refusal is older than WS_FLOW_CONVERT_RETRY. The SQL of
 * ws_scheduled_convert_due_query() says the same. Pure.
 *
 * @param array $row id, updated_at, convert_refused_at
 * @param int   $now
 * @return bool
 */
function ws_scheduled_convert_tried($row, $now)
{
    $refused = (int) ($row['convert_refused_at'] ?? 0);

    return ($refused === 0)
        || ((int) ($row['updated_at'] ?? 0) > $refused)
        || ($refused < (int) $now - WS_FLOW_CONVERT_RETRY);
}

/**
 * The ids a pass tries, in order: the rows never refused first, then the
 * refused ones due again, each by id, at most $max. Pure.
 *
 * @param array[] $rows id, updated_at, convert_refused_at
 * @param int     $now
 * @param int     $max
 * @return int[]
 */
function ws_scheduled_convert_pick($rows, $now, $max = WS_FLOW_CONVERT_READ)
{
    $fresh = array();
    $again = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !ws_scheduled_convert_tried($row, $now)) {
            continue;
        }

        if ((int) ($row['convert_refused_at'] ?? 0) === 0) {
            $fresh[] = (int) $row['id'];
        } else {
            $again[] = (int) $row['id'];
        }
    }

    sort($fresh);
    sort($again);

    return array_slice(array_merge($fresh, $again), 0, max(0, (int) $max));
}

/**
 * The read of the rows waiting to be converted. With the refusal column the
 * rows a pass would pass over are left out in SQL, so refused rows never
 * fill the read and hide the rows after them. Pure.
 *
 * @param int  $now
 * @param bool $marked ws_scheduled_convert_refusal_ready()
 * @return string
 */
function ws_scheduled_convert_due_query($now, $marked)
{
    $waiting = "kind = 'action' AND flow_id = 0 AND anchor = '' AND status IN ('active', 'paused', 'failed', 'done')";

    if (!$marked) {
        return "SELECT id FROM ws_scheduled_actions WHERE " . $waiting . " ORDER BY id LIMIT " . WS_FLOW_CONVERT_READ;
    }

    return "SELECT id, updated_at, convert_refused_at FROM ws_scheduled_actions
        WHERE " . $waiting . "
        AND (convert_refused_at = 0 OR updated_at > convert_refused_at
            OR convert_refused_at < '" . ((int) $now - WS_FLOW_CONVERT_RETRY) . "')
        ORDER BY (convert_refused_at > 0), id LIMIT " . WS_FLOW_CONVERT_READ;
}

/**
 * Converts the scheduled actions still waiting, at most $limit of them: the
 * staff's actions (never a scheduled message), not cancelled, with no flow.
 * A row the flow refuses is passed over and stays as it is; it is marked
 * refused and tried again only once it changes or a day later
 * (ws_scheduled_convert_tried()).
 *
 * @param int $limit
 * @return int how many were converted
 */
function ws_scheduled_convert_due($limit = WS_FLOW_CONVERT_BATCH)
{
    if (!function_exists('ws_scheduled_anchor_ready') || !ws_scheduled_anchor_ready() || !ws_scheduled_messages_ready()) {
        return 0;
    }

    $done = 0;
    $now = time();
    $until = $now + 5;
    $rows = (array) db_items(ws_scheduled_convert_due_query($now, ws_scheduled_convert_refusal_ready()));

    foreach (ws_scheduled_convert_pick($rows, $now) as $id) {
        if (($done >= (int) $limit) || (time() > $until)) {
            break;
        }

        if (ws_scheduled_convert($id)) {
            $done++;
        }
    }

    if ($done > 0) {
        ws_flow_converted(0, true);
    }

    return $done;
}

/**
 * The converted action's flow with its start box set to tell the owner of no
 * run. An action writes how a run went to its own channel, and a failure to
 * its creator, when the outcome is news (ws_scheduled_report()); that goes on
 * after the conversion, so the flow's own line would be a bell row and a push
 * for every run that nobody asked for. The owner can choose otherwise in the
 * start box. Pure.
 *
 * @param array|null $graph ws_flow_graph_normalize()
 * @return array|null
 */
function ws_scheduled_convert_quiet($graph)
{
    if (!is_array($graph)) {
        return $graph;
    }

    $kinds = ws_flow_kinds();

    foreach ($graph['nodes'] as $i => $node) {
        if (!empty($kinds[$node['kind']]['trigger'])) {
            $graph['nodes'][$i]['config']['tell'] = 'never';
        }
    }

    return $graph;
}

/**
 * The flow an action is converted into, drawn as its creator sees it, and
 * what the flow refuses in it (ws_flow_problems()): nothing when it can be
 * converted. An action that completes a submitted form is not converted: a
 * person picks the channel its box asks in.
 *
 * @param array $row ws_scheduled()
 * @return array graph, left (what the flow keeps otherwise, in sentences), problems
 */
function ws_scheduled_convert_drawing($row)
{
    $owner = (int) $row['created_by'];
    $viewer = ws_change_viewer_for_id($owner);
    $viewer = is_array($viewer) ? $viewer : array('id' => $owner, 'member' => false, 'role' => 3);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    $made = ws_flow_graph_from_scheduled(ws_scheduled_form_data($viewer, $row), ws_scheduled_money_metrics(), (int) $row['id']);
    $graph = ws_scheduled_convert_quiet(ws_flow_graph_normalize($made['graph']));

    $problems = is_array($graph) ? ws_flow_problems($graph) : array();

    // Its box would have no channel to ask in and fail at every start; as an
    // action it asks in its own channel (ws_scheduled_ask()).
    if (ws_scheduled_completes_any($row)) {
        $problems[] = array('node' => '', 'text' => ws_change_form_scheduled_refusal());
    }

    return array('graph' => $graph, 'left' => $made['left'], 'problems' => $problems);
}

/**
 * Converts one scheduled action into a flow and makes the action its
 * converted anchor. Taken with the action's run lock, so a run and a
 * second request leave it alone meanwhile; the anchor is written last and
 * only on a row still without a flow.
 *
 * @param int $id
 * @return bool converted
 */
function ws_scheduled_convert($id)
{
    $now = time();

    // What a request that died left is closed first: the claim below would
    // write over the one that names its run, and the flow would do it again.
    ws_scheduled_settle($id);

    db("UPDATE ws_scheduled_actions SET running_at = '" . $now . "'
        WHERE id = '" . (int) $id . "' AND kind = 'action' AND flow_id = 0 AND anchor = ''
        AND running_at < '" . ($now - WS_SCHEDULED_LOCK) . "'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    $release = function () use ($id) {
        db("UPDATE ws_scheduled_actions SET running_at = 0 WHERE id = '" . (int) $id . "' AND flow_id = 0");

        return false;
    };

    $row = ws_scheduled($id);

    if (!$row) {
        return $release();
    }

    $owner = (int) $row['created_by'];
    $made = ws_scheduled_convert_drawing($row);
    $graph = $made['graph'];
    $json = is_array($graph) ? json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : false;

    if (!is_string($json) || !empty($made['problems'])) {
        // Refused: the driver passes the row over until it changes or a day
        // has gone by (ws_scheduled_convert_tried()).
        if (ws_scheduled_convert_refusal_ready()) {
            db("UPDATE ws_scheduled_actions SET convert_refused_at = '" . $now . "' WHERE id = '" . (int) $id . "' AND flow_id = 0");
        }

        return $release();
    }

    $name = mb_substr((string) $row['name'], 0, 160);

    db("INSERT INTO ws_flows (owner_id, channel_id, name, status, draft, draft_rev, version_id, updated_by, created_at, updated_at)
        VALUES ('" . $owner . "', 0, '" . e($name) . "', 'live', '" . e($json) . "', 1, 0, '" . $owner . "', '" . $now . "', '" . $now . "')");

    $flow_id = (int) mysqli_insert_id(db::$con);

    if ($flow_id <= 0) {
        return $release();
    }

    db("INSERT INTO ws_flow_versions (flow_id, n, graph, published_by, published_at)
        VALUES ('" . $flow_id . "', 1, '" . e($json) . "', '" . $owner . "', '" . $now . "')");

    db("UPDATE ws_flows SET version_id = '" . (int) mysqli_insert_id(db::$con) . "' WHERE id = '" . $flow_id . "'");

    $follow = ws_scheduled_chains_ready() ? ", follow = '[]', then_action = NULL" : ", then_action = NULL";

    db("UPDATE ws_scheduled_actions SET flow_id = '" . $flow_id . "', anchor = 'converted',
            rules = '" . e(json_encode(ws_scheduled_convert_rules($row['rules']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "',
            action = '" . e(json_encode(array('type' => 'flow', 'flow_id' => $flow_id))) . "'" . $follow . ", running_at = 0
        WHERE id = '" . (int) $row['id'] . "' AND flow_id = 0");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        db("DELETE FROM ws_flow_versions WHERE flow_id = '" . $flow_id . "'");
        db("DELETE FROM ws_flows WHERE id = '" . $flow_id . "'");

        return $release();
    }

    $said = lang(array('string' => 'scheduled action “{var:1}” now runs as a flow', 'vars' => $row['name']));

    log_activity($said . (empty($made['left']) ? '' : ': ' . implode(' ', $made['left'])), ws_person_name($owner));

    return true;
}

/**
 * The home of a flow opened from a channel: that channel when a flow may
 * live there (public or private) and the person reads it, else none.
 *
 * @param array $viewer
 * @param int   $channel_id
 * @return int
 */
function ws_scheduled_flow_home($viewer, $channel_id)
{
    $channel = ((int) $channel_id > 0) ? ws_channel((int) $channel_id) : null;

    return ($channel && in_array((string) $channel['kind'], array('public', 'private'), true) && ws_can_read_channel($viewer, $channel)) ? (int) $channel['id'] : 0;
}

/**
 * Duplicate on a scheduled action's card: a new draft flow of the person's
 * own, named as a copy, opened on the canvas. A converted action's copy is
 * its flow's draft; any other is drawn from the action as conversion draws
 * it, a retry of itself becoming the copy's own retry. Its home is the
 * action's channel where a flow may live there; a note keeps no new ones.
 *
 * @param array $viewer
 * @param array $row    ws_scheduled_action()
 * @return array ok, error, flow_id, left (what the flow keeps otherwise, in sentences)
 */
function ws_scheduled_flow_copy($viewer, $row)
{
    $flow = ((int) ($row['flow_id'] ?? 0) > 0) ? ws_flow((int) $row['flow_id']) : null;

    if ($flow) {
        $made = array('graph' => ws_flow_graph_of($flow), 'left' => array());
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

        $made = ws_flow_graph_from_scheduled(ws_scheduled_form_data($viewer, $row), ws_scheduled_money_metrics(), (int) $row['id']);
    }

    $saved = ws_flow_save($viewer, array(
        'name'       => mb_substr(lang(array('string' => 'Copy of {var:1}', 'vars' => (string) $row['name'])), 0, 160),
        'channel_id' => ws_scheduled_flow_home($viewer, (int) $row['channel_id']),
        'graph'      => $made['graph'],
    ));

    return array('ok' => $saved['ok'], 'error' => $saved['error'], 'flow_id' => (int) $saved['flow_id'], 'left' => $saved['ok'] ? $made['left'] : array());
}

/**
 * Edit on a scheduled action's card: the flow it is changed on. A row not
 * converted yet is converted now, so a problem fixed since the upgrade (a
 * channel restored, a template corrected) no longer keeps it off the
 * canvas. A row the flow still refuses answers what is wrong in it, which a
 * Duplicate can fix on its own canvas; the row runs on as it is
 * (ws_scheduled_execute()) until it is cancelled.
 *
 * @param array $row ws_scheduled_action()
 * @return array flow_id (0 when refused), problems (sentences), message
 */
function ws_scheduled_flow_edit($row)
{
    $id = (int) $row['id'];

    if (((int) ($row['flow_id'] ?? 0) <= 0) && ((string) ($row['anchor'] ?? '') === '')) {
        ws_scheduled_convert($id);
        $row = ws_scheduled($id);
    }

    if ($row && ((int) $row['flow_id'] > 0)) {
        return array('flow_id' => (int) $row['flow_id'], 'problems' => array(), 'message' => '');
    }

    $problems = $row ? ws_scheduled_flow_edit_problems(ws_scheduled_convert_drawing($row)['problems']) : array();

    // Nothing refused: another request holds the row's run lock just now.
    if (empty($problems)) {
        return array('flow_id' => 0, 'problems' => array(), 'message' => lang('The action is running just now. Try again in a moment.'));
    }

    return array('flow_id' => 0, 'problems' => $problems, 'message' => lang('This action cannot become a flow yet, so it runs on as it is until it is cancelled. Duplicate makes a new flow from it, where these can be fixed:'));
}

/**
 * The sentences of the problems a flow refuses, each once (pure).
 *
 * @param array[] $problems ws_flow_problems()
 * @return string[]
 */
function ws_scheduled_flow_edit_problems($problems)
{
    $texts = array();

    foreach ((array) $problems as $problem) {
        $text = trim((string) ($problem['text'] ?? ''));

        if (($text !== '') && !in_array($text, $texts, true)) {
            $texts[] = $text;
        }
    }

    return $texts;
}
