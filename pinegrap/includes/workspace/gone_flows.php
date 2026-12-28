<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the flows and scheduled messages of a deleted account. A flow
 * runs with its owner's rights, so it does not run on in anybody else's: a
 * live one is switched off as by hand (paused), and its open runs fail at
 * their next box as for any owner who is gone. The scheduled messages and actions that
 * still waited are cancelled then, not left to fail at their hour. The managers
 * of the team get one notification, and whoever deletes reads the same
 * sentence on the screen. A disabled account keeps all of it for its return.
 *
 * The Flows list shows the managers the flows of an owner who is gone (the
 * account deleted or disabled, or out of the team) as rows that do not open,
 * to be taken over there (flow_takeover.php); that of a deleted account may
 * be deleted there too.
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

/**
 * Closes what a deleted account leaves running, and tells the team. Called
 * while the account can still be read.
 *
 * @param int         $user_id
 * @param int         $actor_id who deletes it; 0 for none
 * @param string|null $name     the name the sentence carries, null for the
 *                              person's own (an erasure gives the word that
 *                              replaces it)
 * @return string the sentence, plain text; '' when nothing was closed
 */
function ws_gone_flows_user_deleted($user_id, $actor_id = 0, $name = null)
{
    $user_id = (int) $user_id;

    if ($user_id <= 0) {
        return '';
    }

    $name = ($name === null) ? ws_channel_gone_person_name($user_id) : (string) $name;
    $text = ws_gone_flows_text($name, array(
        'flows'    => ws_gone_flows_pause($user_id, (int) $actor_id),
        'messages' => ws_gone_scheduled_cancel($user_id, (int) $actor_id),
    ));

    if ($text !== '') {
        ws_gone_flows_tell($text, $user_id, (int) $actor_id);
    }

    return $text;
}

/**
 * Switches off the live flows of an account, each as by hand.
 *
 * @param int $user_id
 * @param int $actor_id
 * @return int how many
 */
function ws_gone_flows_pause($user_id, $actor_id)
{
    if (!ws_flows_ready()) {
        return 0;
    }

    $paused = 0;

    foreach ((array) db_items("SELECT id, name FROM ws_flows WHERE owner_id = '" . (int) $user_id . "' AND status = 'live' ORDER BY id") as $flow) {
        if (ws_flow_pause_write($flow, (int) $actor_id)) {
            $paused++;
        }
    }

    return $paused;
}

/**
 * Cancels the scheduled messages and actions of an account that still wait,
 * the paused ones too: resumed, they would only fail. A flow's own row goes
 * with its flow. The claim a request holds on a row is let go, so a message
 * that fails right now writes no notice to the account.
 *
 * @param int $user_id
 * @param int $actor_id
 * @return int how many
 */
function ws_gone_scheduled_cancel($user_id, $actor_id)
{
    if (!ws_scheduled_ready()) {
        return 0;
    }

    $cancelled = 0;
    $rows = (array) db_items("SELECT id, message_id FROM ws_scheduled_actions
        WHERE created_by = '" . (int) $user_id . "' AND status IN ('active', 'paused')" . (ws_flows_ready() ? ' AND flow_id = 0' : '') . " ORDER BY id");

    foreach ($rows as $row) {
        db("UPDATE ws_scheduled_actions SET status = 'cancelled', running_at = 0, updated_by = '" . (int) $actor_id . "', updated_at = '" . time() . "'
            WHERE id = '" . (int) $row['id'] . "' AND status IN ('active', 'paused')");

        if ((int) mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        if (ws_scheduled_chains_ready()) {
            db("UPDATE ws_scheduled_queue SET status = 'dropped' WHERE action_id = '" . (int) $row['id'] . "' AND status = 'waiting'");
        }

        // The action's card is drawn again for everybody reading the channel.
        if ((int) $row['message_id'] > 0) {
            ws_message_touch((int) $row['message_id']);
        }

        $cancelled++;
    }

    return $cancelled;
}

/**
 * Whose account was deleted, and what was closed with it; '' when nothing
 * was. Plain text. Pure.
 *
 * @param string $name
 * @param int[]  $closed flows, messages
 * @return string
 */
function ws_gone_flows_text($name, $closed)
{
    $flows = (int) ($closed['flows'] ?? 0);
    $messages = (int) ($closed['messages'] ?? 0);

    if (($flows <= 0) && ($messages <= 0)) {
        return '';
    }

    $parts = array(lang(array('string' => 'The account of {var:1} was deleted.', 'vars' => ws_channel_gone_name($name))));

    if ($flows > 0) {
        $parts[] = lang(array('string' => 'Flows taken out of use: {var:1}.', 'vars' => pg_format_number($flows, 0)));
    }

    if ($messages > 0) {
        $parts[] = lang(array('string' => 'Scheduled messages and actions cancelled: {var:1}.', 'vars' => pg_format_number($messages, 0)));
    }

    return implode(' ', $parts);
}

/**
 * Who looks after what a deleted account leaves: Manager and above, able to
 * open the Workspace. They hear of it, and see its stopped flows in the
 * Flows list. A disabled account is in no team and signs nobody in. Pure.
 *
 * @param array $person member (in the team), role
 * @return bool
 */
function ws_gone_flows_manager($person)
{
    return !empty($person['member']) && ((int) ($person['role'] ?? 3) < 3);
}

/**
 * Who hears of it: the managers in the team, but the deleted account and the
 * one who deletes it. Pure.
 *
 * @param array[] $team     the people in the team: id, role
 * @param int     $gone_id
 * @param int     $actor_id
 * @return int[]
 */
function ws_gone_flows_told($team, $gone_id, $actor_id)
{
    $told = array();

    foreach ((array) $team as $person) {
        if (ws_gone_flows_manager(array('member' => true) + $person) && !in_array((int) $person['id'], array((int) $gone_id, (int) $actor_id), true)) {
            $told[] = (int) $person['id'];
        }
    }

    return $told;
}

/**
 * One line each in the inbox and the bell of those who hear of it; the
 * sentence sits beside the line, as for a flow shared (ws_scheduled_notices).
 *
 * @param string $text
 * @param int    $gone_id
 * @param int    $actor_id
 */
function ws_gone_flows_tell($text, $gone_id, $actor_id)
{
    // Read each time: ws_team_members() keeps its list for the request, and
    // several accounts deleted in one would still be on it.
    $team = (array) db_items("SELECT u.user_id AS id, u.user_role AS role FROM user u LEFT JOIN ws_profiles p ON p.user_id = u.user_id
        WHERE u.user_role < 3 AND " . ws_team_condition() . " ORDER BY u.user_id");
    $queued = false;

    foreach (ws_gone_flows_told($team, $gone_id, $actor_id) as $user_id) {
        $inbox_id = ws_notify($user_id, 'flows_stopped', array('channel_id' => 0, 'message_id' => 0, 'actor_id' => (int) $actor_id, 'separate' => true, 'batch' => true));

        $queued = $queued || ($inbox_id > 0);

        if (($inbox_id > 0) && ws_scheduled_chains_ready()) {
            db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
                VALUES ('" . (int) $inbox_id . "', 0, '" . e(mb_substr($text, 0, 1000)) . "', '" . time() . "')");
        }
    }

    ws_push_batch_done($queued);
}

/**
 * How the owners of flows are gone, from their accounts as read: deleted (no
 * account), or left (an account out of the team, a disabled one among
 * them). Pure.
 *
 * @param int[]   $ids  the owners asked about
 * @param array[] $rows user_id, in_team
 * @return array owner id => deleted | left; none for an owner in the team
 */
function ws_flow_owner_states($ids, $rows)
{
    $in_team = array();

    foreach ((array) $rows as $row) {
        $in_team[(int) $row['user_id']] = ((int) $row['in_team'] === 1);
    }

    $out = array();

    foreach ((array) $ids as $id) {
        if (empty($in_team[(int) $id])) {
            $out[(int) $id] = isset($in_team[(int) $id]) ? 'left' : 'deleted';
        }
    }

    return $out;
}

/**
 * The SQL condition of an owner who is gone. Expects the user table as "u"
 * and the profile as "p", both LEFT JOINed on the flow's owner: an account
 * that is not there answers NULL to the team's condition.
 *
 * @return string
 */
function ws_flow_owner_gone_where()
{
    return "COALESCE((" . ws_team_condition() . "), 0) = 0";
}

/**
 * The owners among these flows who are gone (ws_flow_owner_states()), read
 * from the database each time.
 *
 * @param array[] $rows ws_flows rows
 * @return array owner id => deleted | left
 */
function ws_flow_owners_gone($rows)
{
    // The Site keeper is no account and never one that left.
    $ids = array_values(array_unique(array_filter(array_map(function ($row) {
        return pg_user_id_is_keeper($row['owner_id']) ? 0 : (int) $row['owner_id'];
    }, (array) $rows))));

    if (empty($ids)) {
        return array();
    }

    return ws_flow_owner_states($ids, (array) db_items("SELECT u.user_id, IF(" . ws_flow_owner_gone_where() . ", 0, 1) AS in_team
        FROM user u LEFT JOIN ws_profiles p ON p.user_id = u.user_id
        WHERE u.user_id IN (" . implode(',', $ids) . ")"));
}

/**
 * May the person take this flow over: published once (live or paused), its
 * owner gone, the person a manager? A draft never published is its owner's
 * alone. Pure.
 *
 * @param array  $viewer
 * @param array  $flow  ws_flows row
 * @param string $state ws_flow_owners_gone() of its owner, '' for one who is there
 * @return bool
 */
function ws_flow_take_offered($viewer, $flow, $state)
{
    return ((string) $state !== '') && in_array((string) ($flow['status'] ?? ''), array('live', 'paused'), true) && ws_gone_flows_manager($viewer);
}

/**
 * What the Flows list and an open flow say of an owner who is gone. Pure.
 *
 * @param array  $viewer
 * @param array  $flow  ws_flows row
 * @param string $state ws_flow_owners_gone() of its owner, '' for one who is there
 * @return array owner_gone, owner_state (deleted | left | ''), take (the
 *               person may take it over), gone_bin (they may delete it)
 */
function ws_flow_gone_words($viewer, $flow, $state)
{
    return array(
        'owner_gone'  => ((string) $state !== ''),
        'owner_state' => (string) $state,
        'take'        => ws_flow_take_offered($viewer, $flow, $state),
        'gone_bin'    => ws_flow_gone_row($viewer, $flow, (string) $state === 'deleted'),
    );
}

/**
 * May the person delete this flow from its row: paused, its owner's account
 * deleted, the person a manager? What is inside stays with
 * ws_flow_access(). Pure.
 *
 * @param array $viewer
 * @param array $flow       ws_flows row
 * @param bool  $owner_gone the owner's account is no longer there
 * @return bool
 */
function ws_flow_gone_row($viewer, $flow, $owner_gone)
{
    return $owner_gone && ((string) ($flow['status'] ?? '') === 'paused') && ws_gone_flows_manager($viewer);
}

/**
 * The live and paused flows whose owner is gone, for the panel's Flows list
 * alone.
 *
 * @param array $viewer
 * @return array[] ws_flows rows without draft; none for anybody but a manager
 */
function ws_flows_gone_rows($viewer)
{
    if (!ws_flows_ready() || !ws_gone_flows_manager($viewer)) {
        return array();
    }

    return (array) db_items("SELECT f.id, f.owner_id, f.channel_id, f.name, f.status, f.draft_rev, f.version_id, f.updated_by, f.created_at, f.updated_at, f.binned_at
        FROM ws_flows f LEFT JOIN user u ON u.user_id = f.owner_id LEFT JOIN ws_profiles p ON p.user_id = f.owner_id
        WHERE f.status IN ('live', 'paused') AND f.owner_id <> " . PG_SITE_KEEPER_ID . " AND " . ws_flow_owner_gone_where() . "
        ORDER BY f.updated_at DESC, f.id DESC
        LIMIT 1000");
}

/**
 * Such a flow as the Flows list draws it for somebody it does not open for:
 * its name and state, nothing of what is inside. Pure.
 *
 * @param array  $viewer
 * @param array  $flow  ws_flows row
 * @param int    $n     the number of its last version
 * @param string $state ws_flow_owners_gone() of its owner
 * @return array
 */
function ws_flow_gone_brief($viewer, $flow, $n, $state)
{
    return array(
        'id'         => (int) $flow['id'],
        'name'       => (string) $flow['name'],
        'status'     => (string) $flow['status'],
        'access'     => '',
        'mine'       => false,
        'version'    => (int) $n,
        'last_run'   => null,
    ) + ws_flow_gone_words($viewer, $flow, $state);
}

/**
 * Deletes a paused flow of a deleted account for a manager, asked again now.
 *
 * @param array $viewer
 * @param int   $flow_id
 * @return bool false when it is not such a flow (any more)
 */
function ws_flow_gone_bin($viewer, $flow_id)
{
    $flow = ws_flow($flow_id);

    if (!is_array($flow) || !ws_flow_gone_row($viewer, $flow, (ws_flow_owners_gone(array($flow))[(int) $flow['owner_id']] ?? '') === 'deleted')) {
        return false;
    }

    ws_flow_bin_write($flow, (int) $viewer['id']);

    return true;
}
