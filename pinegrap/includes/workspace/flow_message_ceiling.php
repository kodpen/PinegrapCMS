<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how many messages a flow writes into channels in an hour, and
 * how a run stops whole.
 *
 * The brake on typing holds no flow, so a flow has one of its own:
 * WS_FLOW_MESSAGES_HOURLY messages in an hour, counted for the flow and not
 * for its owner (ws_messages_of_flow_lately()). The box that would write the
 * next one writes nothing and its run stops there, every branch and every
 * item of a loop with it: the box fails with the reason, the run ends failed
 * and its owner is told as of any failed run. No arrow on failed is taken and
 * no try of the box's own is spent: they would only meet the ceiling again.
 *
 * Nothing the run still had before it is lost. Its boxes that were ready, or
 * waited for something, are held as they stood (ws_flow_step_hold()); Try
 * again or Skip on a failed box of the run lets them go on
 * (ws_flow_run_resume()). Two requests that carry out boxes of the flow at the
 * same moment may each write one more.
 *
 * Loaded by the runner where it needs it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The wait_key of a box that was ready as its run stopped. */
define('WS_FLOW_HELD', 'held');

/**
 * How many messages a box writes into channels as it runs, 0 for a box that
 * writes none. A box that brings in a customer may open their channel, with
 * the messages of its template. Pure but for that template.
 *
 * @param string $kind   the box's kind
 * @param array  $action ws_step_check()'s action
 * @param array  $row    ws_step_action_row(): a converted scheduled action's
 *                       channel is told of a change it writes
 * @return int
 */
function ws_flow_box_messages($kind, $action, $row)
{
    switch ((string) $kind) {
        case 'post':
        case 'checkin':
        case 'approval':
        case 'agent':
            return 1;

        case 'report':
        case 'assist':
            return ((int) ($action['channel_id'] ?? 0) > 0) ? 1 : 0;

        case 'mcp':
            return !empty($action['asks']) ? 1 : 0;

        case 'change':
            return (!empty($action['asks']) || ((int) ($row['channel_id'] ?? 0) > 0)) ? 1 : 0;

        case 'lead':
            $template = ws_templates_builtin()['builtin:new_customer'];

            return max(1, count((array) ($template['body']['notes'] ?? array()))
                + ((trim((string) ($template['welcome'] ?? '')) !== '') ? 1 : 0)
                + ((trim((string) ($template['pinned'] ?? '')) !== '') ? 1 : 0));
    }

    return 0;
}

/**
 * Why a box may not write its messages: the flow would pass its ceiling for
 * the hour. Pure.
 *
 * @param int $written ws_messages_of_flow_lately()
 * @param int $more    ws_flow_box_messages()
 * @return string '' when it may
 */
function ws_flow_messages_refusal($written, $more)
{
    if (((int) $more <= 0) || ((int) $written + (int) $more <= WS_FLOW_MESSAGES_HOURLY)) {
        return '';
    }

    return lang(array('string' => 'This flow has written {var:1} messages in the last hour; the run stopped here.', 'vars' => pg_format_number(WS_FLOW_MESSAGES_HOURLY, 0)));
}

/**
 * Asked right before a box does its work: stops the run when the box would
 * pass the flow's ceiling.
 *
 * @param array  $run    ws_flow_runs row
 * @param array  $step   ws_flow_run_steps row, running
 * @param string $kind   the box's kind
 * @param array  $action ws_step_check()'s action
 * @param array  $row    ws_step_action_row()
 * @return bool whether the run stopped, so the box does nothing
 */
function ws_flow_messages_stop($run, $step, $kind, $action, $row)
{
    $more = ws_flow_box_messages($kind, $action, $row);
    $refusal = ($more > 0) ? ws_flow_messages_refusal(ws_messages_of_flow_lately((int) $run['flow_id']), $more) : '';

    if ($refusal === '') {
        return false;
    }

    ws_flow_run_stop($run, $step, $refusal);

    return true;
}

/**
 * Stops a run at a box, whole: the box fails with the reason and the run ends
 * failed at once, whatever its other branches or the rest of its loop still
 * had to do. Those are held first to last: a box another request comes to
 * after the run ended is held by ws_flow_step_settle().
 *
 * @param array  $run  ws_flow_runs row
 * @param array  $step ws_flow_run_steps row, running
 * @param string $text why
 */
function ws_flow_run_stop($run, $step, $text)
{
    $now = time();
    $run_id = (int) $run['id'];

    db("UPDATE ws_flow_run_steps SET status = 'failed', outcome = '', effect = '" . WS_FLOW_STOPPED . "', finished_at = '" . $now . "',
            result = '" . e(ws_flow_result_pack($text)) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'running'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return;
    }

    ws_flow_run_end($run, 'failed', $now);

    db("UPDATE ws_flow_run_steps SET status = 'waiting', wait_event = '', wait_key = '" . WS_FLOW_HELD . "', wake_at = 0,
            result = COALESCE(NULLIF(result, ''), '" . e(ws_flow_result_pack(lang('Not reached in this run.'))) . "')
        WHERE run_id = '" . $run_id . "' AND status = 'ready'");
    db("UPDATE ws_flow_run_steps SET wait_event = '', wake_at = 0
        WHERE run_id = '" . $run_id . "' AND status = 'waiting'");
}

/**
 * Did this run stop at a box (ws_flow_run_stop()), so that its other boxes are
 * held?
 *
 * @param int $run_id
 * @return bool
 */
function ws_flow_run_held($run_id)
{
    return (bool) db_value("SELECT s.id FROM ws_flow_run_steps AS s INNER JOIN ws_flow_runs AS r ON r.id = s.run_id
        WHERE s.run_id = '" . (int) $run_id . "' AND s.status = 'failed' AND s.effect = '" . WS_FLOW_STOPPED . "' AND r.status = 'failed' LIMIT 1");
}

/**
 * Holds a box of a stopped run that a request came to after the run ended: one
 * it had claimed as if it had not been, a waiting one with nothing that wakes
 * it.
 *
 * @param array  $step ws_flow_run_steps row
 * @param string $from running | waiting
 */
function ws_flow_step_hold($step, $from)
{
    db("UPDATE ws_flow_run_steps SET status = 'waiting', wait_event = '', wake_at = 0"
        . (($from === 'running') ? ", wait_key = '" . WS_FLOW_HELD . "', attempt = '" . max(0, (int) ($step['attempt'] ?? 0) - 1) . "'" : '') . "
        WHERE id = '" . (int) $step['id'] . "' AND status = '" . e($from) . "'");
}

/**
 * Lets the held boxes of a stopped run go on, once the run is open again: the
 * ready ones are ready, the waiting ones wait for what they waited for and
 * look at it at once, and any other box the run stopped at is tried again.
 *
 * @param int $run_id
 */
function ws_flow_run_resume($run_id)
{
    $now = time();

    db("UPDATE ws_flow_run_steps SET status = 'ready', wait_key = '', ready_at = '" . $now . "', claimed_at = 0, finished_at = 0
        WHERE run_id = '" . (int) $run_id . "' AND ((status = 'waiting' AND wait_key = '" . WS_FLOW_HELD . "') OR (status = 'failed' AND effect = '" . WS_FLOW_STOPPED . "'))");

    // The mark goes from a box skipped by hand too: it opened nothing.
    db("UPDATE ws_flow_run_steps SET effect = '' WHERE run_id = '" . (int) $run_id . "' AND effect = '" . WS_FLOW_STOPPED . "'");

    foreach ((array) db_items("SELECT id, effect FROM ws_flow_run_steps
        WHERE run_id = '" . (int) $run_id . "' AND status = 'waiting' AND wake_at = 0") as $step) {
        $wait = ws_flow_effect_wait((string) $step['effect']);

        db("UPDATE ws_flow_run_steps SET wait_event = '" . e($wait ? $wait['event'] : '') . "', wake_at = '" . $now . "'
            WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting' AND wake_at = 0");
    }

    ws_events_awaited(true);
}
