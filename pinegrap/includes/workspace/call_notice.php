<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the notification of a call: the inbox line (kind call) written
 * for the person a call rings, sent to their devices at once, its words
 * while it rings and after it was missed, read when they accept or decline;
 * and every panel page's look at calls, which draws the call's card there
 * (ws_call_frame_look(), assets/js/pg_call_ring.js).
 *
 * Nothing is stored for the line's state: the call it is about is found by
 * its channel and the moment the line was written, and its state is read
 * from the call's row and members when the line is drawn.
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
 * Who a call that has just started is to be told of: the members it rings
 * (ws_call_rings()), as at its start, while its starter is alone in it.
 * Pure.
 *
 * @param array $call       the ws_calls row
 * @param int[] $member_ids user ids with a membership row in the channel
 * @param int   $now
 * @return int[]
 */
function ws_call_notice_to($call, $member_ids, $now)
{
    if (!is_array($call)) {
        return array();
    }

    $member_ids = array_values(array_unique(array_map('intval', (array) $member_ids)));
    $to = array();

    foreach ($member_ids as $user_id) {
        if (($user_id > 0) && ws_call_rings($call, $user_id, array((int) $call['started_by']), count($member_ids), (int) $now)) {
            $to[] = $user_id;
        }
    }

    return $to;
}

/**
 * Tells the person a new call rings. A call is addressed to them, so the
 * conversation's notification level is not asked; ws_notify() holds the
 * push only for their quiet hours, never for the chat's wait. A guest
 * room's call rings nobody.
 *
 * @param array $call    the ws_calls row
 * @param array $channel
 * @param int   $line_id the call's "started a call" line
 * @return int lines written
 */
function ws_call_notice_send($call, $channel, $line_id)
{
    if (!is_array($call) || !is_array($channel) || ws_channel_is_guest($channel) || !ws_calls_on()) {
        return 0;
    }

    $members = array();

    foreach ((array) db_items("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "'") as $row) {
        $members[] = (int) $row['user_id'];
    }

    $written = 0;

    foreach (ws_call_notice_to($call, $members, time()) as $user_id) {
        $written += (ws_notify($user_id, 'call', array(
            'channel_id' => (int) $channel['id'],
            'message_id' => (int) $line_id,
            'actor_id'   => (int) $call['started_by'],
        )) > 0) ? 1 : 0;
    }

    return $written;
}

/**
 * The person accepted or declined a call: its line is read, on every
 * device, and a banner still queued for it is not sent. The lines of the
 * calls before it, missed, are left unread: the line of a call is the one
 * written from its start on (ws_call_notice_call()).
 *
 * @param int   $user_id
 * @param array $call the ws_calls row
 */
function ws_call_notice_read($user_id, $call)
{
    $user_id = (int) $user_id;
    $channel_id = is_array($call) ? (int) $call['channel_id'] : 0;

    if (($user_id <= 0) || ($channel_id <= 0) || !ws_ready()) {
        return;
    }

    db("UPDATE ws_inbox SET read_at = '" . time() . "'
        WHERE user_id = '" . $user_id . "' AND read_at = 0 AND kind = 'call' AND channel_id = '" . $channel_id . "'
        AND created_at >= '" . (int) $call['started_at'] . "'");

    if (mysqli_affected_rows(db::$con) > 0) {
        ws_bell_sync_read($user_id);
    }
}

/**
 * The call a line is about: the last call of its channel started at or
 * before the line was written. A channel has one live call at a time, so
 * that is the call whose start wrote it.
 *
 * @param array $row ws_inbox row of kind call
 * @return array|null the ws_calls row
 */
function ws_call_notice_call($row)
{
    if (!ws_calls_ready() || ((int) ($row['channel_id'] ?? 0) <= 0)) {
        return null;
    }

    $call = db_item("SELECT * FROM ws_calls
        WHERE channel_id = '" . (int) $row['channel_id'] . "' AND started_at <= '" . (int) $row['created_at'] . "'
        ORDER BY id DESC LIMIT 1");

    return is_array($call) ? $call : null;
}

/**
 * The state of a call line for its person: ringing while the call rings
 * them (ws_call_rings()), answered once they were in the call, else missed.
 * Pure.
 *
 * @param array|null $call         the ws_calls row
 * @param int        $viewer_id
 * @param bool       $joined       the person was ever a member of the call
 * @param int[]      $live_users   user ids of the call's live members
 * @param int        $member_count people with a membership row in the channel
 * @param int        $now
 * @return string ringing | answered | missed
 */
function ws_call_notice_state($call, $viewer_id, $joined, $live_users, $member_count, $now)
{
    if ($joined) {
        return 'answered';
    }

    if (is_array($call) && ws_call_rings($call, (int) $viewer_id, $live_users, (int) $member_count, (int) $now)) {
        return 'ringing';
    }

    return 'missed';
}

/**
 * The words of a call line: the title and the line under it. Pure.
 *
 * @param string $state ws_call_notice_state()
 * @param string $kind  voice | video
 * @param string $name  the caller's name
 * @return array title, body
 */
function ws_call_notice_words($state, $kind, $name)
{
    $video = ((string) $kind === 'video');

    if ($state === 'ringing') {
        return array(
            'title' => lang(array('string' => '{var:1} is calling you', 'vars' => (string) $name)),
            'body'  => $video ? lang('Video call') : lang('Voice call'),
        );
    }

    return array(
        'title' => lang(array('string' => '{var:1} called you', 'vars' => (string) $name)),
        'body'  => ($state === 'missed') ? ($video ? lang('Missed video call') : lang('Missed voice call')) : ($video ? lang('Video call') : lang('Voice call')),
    );
}

/**
 * The state of a call line now, for the person it is addressed to.
 *
 * @param array $row ws_inbox row of kind call
 * @return array state (ws_call_notice_state()), call (the ws_calls row or null)
 */
function ws_call_notice_now($row)
{
    $call = ws_call_notice_call($row);

    if (!$call) {
        return array('state' => 'missed', 'call' => null);
    }

    $joined = (int) db_value("SELECT COUNT(*) FROM ws_call_members
        WHERE call_id = '" . (int) $call['id'] . "' AND guest_id = 0 AND user_id = '" . (int) $row['user_id'] . "'") > 0;
    $live_users = ((string) $call['state'] === 'live') ? ws_call_live_users(ws_call_members_live($call['id'])) : array();
    $people = ((string) $call['state'] === 'live') ? ws_call_channel_people($call['channel_id']) : 0;

    return array(
        'state' => ws_call_notice_state($call, (int) $row['user_id'], $joined, $live_users, $people, time()),
        'call'  => $call,
    );
}

/**
 * A call line as the inbox, the bell, the device's banner and the API say
 * it (ws_inbox_describe()): the caller, whether it rings or was missed, and
 * the conversation it opens.
 *
 * @param array  $row   ws_inbox row of kind call
 * @param string $actor the caller's name
 * @param string $base  the panel's address
 * @param array  $place ws_inbox_place()
 * @return array title, body, url, icon, who, place, call_state
 */
function ws_call_notice_describe($row, $actor, $base, $place)
{
    $now = ws_call_notice_now($row);
    $kind = $now['call'] ? (string) $now['call']['kind'] : 'voice';
    $words = ws_call_notice_words($now['state'], $kind, $actor);

    return array(
        'title'      => $words['title'],
        'body'       => $words['body'],
        'url'        => $base . 'workspace.php?channel=' . (int) $row['channel_id'],
        'icon'       => ($now['state'] === 'missed') ? 'bi-telephone-x' : (($kind === 'video') ? 'bi-camera-video' : 'bi-telephone'),
        'who'        => $actor,
        'place'      => $place,
        'call_state' => $now['state'],
    );
}

/**
 * The browser's key of the person's sound switch, the one soundKey() in
 * assets/js/workspace.js reads and writes: the card's tones on a screen
 * outside the Workspace follow the same switch. Pure.
 *
 * @param string $api_url the panel's api.php address, as the Workspace's CFG.api_url
 * @param int    $user_id
 * @return string
 */
function ws_call_sound_key($api_url, $user_id)
{
    return 'ws-sound:' . (string) $api_url . ':' . (int) $user_id;
}

/**
 * Every panel page's look at calls, part of the bell's 20 s look
 * (check_unread_notifications): null while no call is live on the site or
 * the person is not of the team; else whether a call is live (the page then
 * looks every 5 s until none is), the calls ringing the person
 * (ws_call_rings_for(), with the card's words) and their sound switch's key.
 *
 * @param array $user the signed-in user
 * @return array|null live, rings, sound
 */
function ws_call_frame_look($user)
{
    if (!ws_ready() || !ws_calls_live_somewhere() || !ws_calls_ready() || !ws_calls_on()) {
        return null;
    }

    $viewer = ws_viewer($user);

    if (empty($viewer['member'])) {
        return null;
    }

    // The stamp can outlive the last call until a clean-up takes it away,
    // and a site that cannot keep it says yes each time: the 5 s look runs
    // only while a call is really live.
    $live = (bool) db_value("SELECT id FROM ws_calls WHERE state = 'live' LIMIT 1");

    if (!$live) {
        return null;
    }

    return array(
        'live'  => true,
        'rings' => (array) ws_call_rings_for($viewer),
        'sound' => ws_call_sound_key(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api.php', (int) $viewer['id']),
    );
}
