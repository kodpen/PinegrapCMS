<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - taking over a flow whose owner is gone: out of the team, the
 * account disabled or deleted (ws_flow_owners_gone()). A Manager, a Designer
 * or an Administrator in the team becomes its owner from its row on the
 * Flows list. The flow arrives paused and nothing of it runs in their name
 * until they publish it, which checks every box with their own rights
 * (ws_flow_publish_check()); the version published before is not resumed
 * (ws_flow_resume_refusal()). What waited to start it is dropped and its open
 * runs are cancelled; the runs that acted for the owner before stay out of
 * the new owner's sight unless they read the channel each was started in
 * (ws_flow_run_access()). Its shares, versions and variables stay; what
 * becomes of its web address the new owner says before it goes live
 * (flow_web_known.php).
 *
 * Loaded by the panel action alone (ws_flow_take in actions.php): no
 * application key, connection or assistant takes a flow over.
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
 * Whether the person may take the flow over now. A flow that is not there,
 * one whose owner is on the team and one somebody else took a moment ago
 * answer alike, so that nobody learns of a flow they do not reach.
 *
 * @param array      $viewer
 * @param array|null $flow ws_flows row
 * @return array ok, error, status, field
 */
function ws_flow_take_check($viewer, $flow)
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    if (!ws_gone_flows_manager($viewer) || !ws_can_schedule($viewer)) {
        return ws_flow_refusal(lang('Only a Manager, a Designer or an Administrator can take a flow over.'), 403);
    }

    if (!is_array($flow) || !ws_flow_take_offered($viewer, $flow, ws_flow_owners_gone(array($flow))[(int) $flow['owner_id']] ?? '')) {
        return ws_flow_take_missed();
    }

    $max = ws_flow_max_per_owner(ws_flow_builder_kind($viewer));

    if ((int) db_value("SELECT COUNT(*) FROM ws_flows WHERE owner_id = '" . (int) $viewer['id'] . "' AND status <> 'binned'") >= $max) {
        return ws_flow_refusal(lang(array('string' => 'You can keep at most {var:1} flows.', 'vars' => $max)));
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '');
}

/**
 * The refusal of a flow that cannot be taken over (any more).
 *
 * @return array
 */
function ws_flow_take_missed()
{
    return ws_flow_refusal(lang('This flow cannot be taken over: its owner is on the team, or somebody else took it over.'), 409);
}

/**
 * Takes the flow over. One write decides it: the flow still belongs to the
 * owner it was read with and that owner is still gone, so of two people
 * pressing at once one gets it, and an owner who came back meanwhile keeps
 * it.
 *
 * @param array $viewer
 * @param int   $flow_id
 * @return array ok, error, status, field, flow_id
 */
function ws_flow_take($viewer, $flow_id)
{
    $flow = ws_flow($flow_id);
    $check = ws_flow_take_check($viewer, $flow);

    if (!$check['ok']) {
        return $check + array('flow_id' => 0);
    }

    $owner_name = ws_person_name((int) $flow['owner_id']);

    db("UPDATE ws_flows f LEFT JOIN user u ON u.user_id = f.owner_id LEFT JOIN ws_profiles p ON p.user_id = f.owner_id
        SET f.owner_id = '" . (int) $viewer['id'] . "', f.status = 'paused', f.updated_by = '" . (int) $viewer['id'] . "', f.updated_at = '" . time() . "'
        WHERE f.id = '" . (int) $flow['id'] . "' AND f.owner_id = '" . (int) $flow['owner_id'] . "' AND f.status IN ('live', 'paused')
            AND " . ws_flow_owner_gone_where());

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return ws_flow_take_missed() + array('flow_id' => 0);
    }

    ws_flow_anchor_set_status($flow['id'], 'paused');

    if (ws_scheduled_chains_ready()) {
        db("UPDATE ws_scheduled_queue SET status = 'dropped' WHERE status = 'waiting'
            AND action_id IN (SELECT id FROM ws_scheduled_actions WHERE flow_id = '" . (int) $flow['id'] . "')");
    }

    ws_flow_runs_cancel_for_flow($flow, lang('Cancelled: the flow was taken over.'));

    // What its assistants noted for the owner before stays with them.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_notes.php');
    ws_assist_notes_kept_forget((int) $flow['id']);

    // Its web address is one the owner before could read: the new owner says
    // what becomes of it before the flow goes live. So are the outside
    // addresses its boxes call.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_known.php');
    $version = ws_flow_version($flow['version_id']);

    ws_flow_web_known_taken((int) $flow['id'], is_array($version) ? ws_flow_graph_of($version) : null);

    // The new owner needs no share of their own flow.
    if (ws_flow_shares_ready()) {
        db("DELETE FROM ws_flow_shares WHERE flow_id = '" . (int) $flow['id'] . "' AND target_type = 'user' AND target_id = '" . (int) $viewer['id'] . "'");
        ws_flow_share_rows_forget($flow['id']);
    }

    log_activity(lang(array('string' => 'workspace flow ({var:1}) was taken over; its owner was {var:2}', 'vars' => array($flow['name'], $owner_name))), (string) ($_SESSION['sessionusername'] ?? ''));
    ws_flow_announce_changed($flow['id'], 'taken_over', (int) $viewer['id']);
    ws_flow_take_tell($viewer, $flow);

    return $check + array('flow_id' => (int) $flow['id']);
}

/**
 * Who hears of a flow taken over: the people it is shared with, but whoever
 * took it. Pure.
 *
 * @param array[] $shares ws_flow_shares rows
 * @param int     $by
 * @return int[]
 */
function ws_flow_take_told($shares, $by)
{
    $told = array();

    foreach ((array) $shares as $share) {
        if (((string) $share['target_type'] === 'user') && ((int) $share['target_id'] !== (int) $by)) {
            $told[] = (int) $share['target_id'];
        }
    }

    return $told;
}

/**
 * One line each in the inbox and the bell of the people the flow is shared
 * with who are on the team; the sentence sits beside the line, as for a flow
 * shared (ws_scheduled_notices).
 *
 * @param array $viewer who took it over
 * @param array $flow
 */
function ws_flow_take_tell($viewer, $flow)
{
    $text = lang(array('string' => 'Flow “{var:1}” is paused until its new owner publishes it.', 'vars' => $flow['name']));
    $queued = false;

    foreach (ws_flow_take_told(ws_flow_share_rows($flow['id']), $viewer['id']) as $user_id) {
        if (!ws_is_team_member($user_id)) {
            continue;
        }

        $inbox_id = ws_notify($user_id, 'flow_taken_over', array('channel_id' => 0, 'message_id' => 0, 'actor_id' => (int) $viewer['id'], 'separate' => true, 'batch' => true));
        $queued = $queued || ($inbox_id > 0);

        if (($inbox_id > 0) && ws_scheduled_chains_ready()) {
            db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
                VALUES ('" . (int) $inbox_id . "', 0, '" . e(mb_substr($text, 0, 1000)) . "', '" . time() . "')");
        }
    }

    ws_push_batch_done($queued);
}
