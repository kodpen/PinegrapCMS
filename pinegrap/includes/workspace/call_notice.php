<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the notification of a call: the inbox line (kind call) written
 * for the person a call rings, sent to their devices at once, its words
 * while it rings and after it was missed, read when they accept or decline;
 * in a group, the line each member gets when a call starts there, sent as
 * any line and read when they join or open the channel;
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
 * Who a group's call that has just started is to be told of: each member
 * but its starter, save those who set the channel's notifications to
 * nothing. Only in a channel of three people or more; a conversation of two
 * is rung (ws_call_notice_to()). Pure.
 *
 * @param array $call   the ws_calls row
 * @param array $notify user id => the member's notify level (all | mentions | none)
 * @return int[]
 */
function ws_call_notice_group_to($call, $notify)
{
    $notify = (array) $notify;

    if (!is_array($call) || ((string) $call['state'] !== 'live') || (count($notify) < 3)) {
        return array();
    }

    $to = array();

    foreach ($notify as $user_id => $level) {
        if (((int) $user_id > 0) && ((int) $user_id !== (int) $call['started_by']) && ((string) $level !== 'none')) {
            $to[] = (int) $user_id;
        }
    }

    return $to;
}

/**
 * Tells the person a new call rings. A call is addressed to them, so the
 * conversation's notification level is not asked; ws_notify() holds the
 * push only for their quiet hours, never for the chat's wait. In a group
 * nobody is rung: each member is told the call started
 * (ws_call_notice_group_to()), with the chat's wait while they have the
 * Workspace open, as any line. A guest room's call tells nobody.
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

    $notify = array();

    foreach ((array) db_items("SELECT user_id, notify FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "'") as $row) {
        $notify[(int) $row['user_id']] = (string) $row['notify'];
    }

    $group = (count($notify) > 2);
    $written = 0;

    foreach ($group ? ws_call_notice_group_to($call, $notify) : ws_call_notice_to($call, array_keys($notify), time()) as $user_id) {
        $written += ws_call_notice_send_to($user_id, $call, $line_id, $group) ? 1 : 0;
    }

    return $written;
}

/**
 * Writes one person the `call` line of a call; also the missed call's line
 * of a busy person (ws_call_start_busy()).
 *
 * @param int   $user_id
 * @param array $call      the ws_calls row
 * @param int   $line_id   the call's started line
 * @param bool  $chat_wait a group's line waits the chat's minute
 * @return bool written
 */
function ws_call_notice_send_to($user_id, $call, $line_id, $chat_wait)
{
    return ws_notify((int) $user_id, 'call', array(
        'channel_id' => (int) $call['channel_id'],
        'message_id' => (int) $line_id,
        'actor_id'   => (int) $call['started_by'],
        'chat_wait'  => (bool) $chat_wait,
    )) > 0;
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

    $call = ws_row_ahead('call', (int) ($row['id'] ?? 0));

    if ($call !== false) {
        return $call;
    }

    $call = db_item("SELECT * FROM ws_calls
        WHERE channel_id = '" . (int) $row['channel_id'] . "' AND started_at <= '" . (int) $row['created_at'] . "'
        ORDER BY id DESC LIMIT 1");

    return is_array($call) ? $call : null;
}

/**
 * The state of a call line for its person: ringing while the call rings
 * them (ws_call_rings()), answered once they were in the call, else missed.
 * A group's line is started while its call is live, else ended: nobody
 * misses a group's call. Pure.
 *
 * @param array|null $call         the ws_calls row
 * @param int        $viewer_id
 * @param bool       $joined       the person was ever a member of the call
 * @param int[]      $live_users   user ids of the call's live members
 * @param int        $member_count people with a membership row in the channel
 * @param int        $now
 * @return string ringing | answered | missed | started | ended
 */
function ws_call_notice_state($call, $viewer_id, $joined, $live_users, $member_count, $now)
{
    if ((int) $member_count > 2) {
        return (is_array($call) && ((string) $call['state'] === 'live')) ? 'started' : 'ended';
    }

    if ($joined) {
        return 'answered';
    }

    if (is_array($call) && ws_call_rings($call, (int) $viewer_id, $live_users, (int) $member_count, (int) $now)) {
        return 'ringing';
    }

    return 'missed';
}

/**
 * The words of a call line: the title and the line under it. A group's
 * line, and its card, say who started the call, with the channel's name
 * under it while it is on and "Ended" after. Pure.
 *
 * @param string $state ws_call_notice_state()
 * @param string $kind  voice | video
 * @param string $name  the caller's name
 * @param string $place the channel's name, for a group's live call
 * @return array title, body
 */
function ws_call_notice_words($state, $kind, $name, $place = '')
{
    $video = ((string) $kind === 'video');

    if (($state === 'started') || ($state === 'ended')) {
        return array(
            'title' => $video ? lang(array('string' => '{var:1} started a video call', 'vars' => (string) $name))
                : lang(array('string' => '{var:1} started a voice call', 'vars' => (string) $name)),
            'body'  => ($state === 'ended') ? lang('Ended') : (string) $place,
        );
    }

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

    $joined = ws_row_ahead('call_joined', (int) ($row['id'] ?? 0));
    $joined = (int) (($joined !== false) ? $joined : db_value("SELECT COUNT(*) FROM ws_call_members
        WHERE call_id = '" . (int) $call['id'] . "' AND guest_id = 0 AND user_id = '" . (int) $row['user_id'] . "'")) > 0;
    $live_users = ((string) $call['state'] === 'live') ? ws_call_live_users(ws_call_members_live($call['id'])) : array();
    // Asked of an ended call too: a group's line reads as ended, not missed.
    $people = ws_row_ahead('call_people', $call['channel_id']);
    $people = ($people !== false) ? (int) $people : ws_call_channel_people($call['channel_id']);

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
 * @return array title, body, url, icon, who, place, call_state, call_kind, call_back
 *               (the address that calls back once missed, '' else)
 */
function ws_call_notice_describe($row, $actor, $base, $place)
{
    $now = ws_call_notice_now($row);
    $kind = $now['call'] ? (string) $now['call']['kind'] : 'voice';
    $words = ws_call_notice_words($now['state'], $kind, $actor, (string) ($place['name'] ?? ''));

    return array(
        'title'      => $words['title'],
        'body'       => $words['body'],
        'url'        => $base . 'workspace.php?channel=' . (int) $row['channel_id'],
        'icon'       => ws_call_notice_icon($now['state'], $kind),
        'who'        => $actor,
        'place'      => $place,
        'call_state' => $now['state'],
        'call_kind'  => $kind,
        'call_back'  => ws_call_notice_back_url($now['state'], $kind, (int) $row['channel_id'], $base),
    );
}

/**
 * The address of a call line's "Call back": the conversation, opened to
 * start a call of the same kind (ws_call_address_kind()); only once the
 * call was missed or declined, '' else. Pure.
 *
 * @param string $state      ws_call_notice_state()
 * @param string $kind       voice | video
 * @param int    $channel_id
 * @param string $base       the panel's address
 * @return string
 */
function ws_call_notice_back_url($state, $kind, $channel_id, $base)
{
    if (($state !== 'missed') || ((int) $channel_id <= 0)) {
        return '';
    }

    return $base . 'workspace.php?channel=' . (int) $channel_id . '&call=' . (((string) $kind === 'video') ? 'video' : 'voice');
}

/**
 * The picture of a call line: a crossed telephone once missed, a plain one
 * once a group's call ended, else the call's kind. Pure.
 *
 * @param string $state ws_call_notice_state()
 * @param string $kind  voice | video
 * @return string
 */
function ws_call_notice_icon($state, $kind)
{
    if ($state === 'missed') {
        return 'bi-telephone-x';
    }

    if ($state === 'ended') {
        return 'bi-telephone';
    }

    return ((string) $kind === 'video') ? 'bi-camera-video' : 'bi-telephone';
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
