<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - read receipts: a message whose readers are asked to say they
 * have read it - a new rule, a price list, a change of plan - with a "Read
 * it" button under it and a count of who has.
 *
 * The person who wrote the message, or staff (roles 0-2), ask for it from the
 * message's menu, the pinned message's too. Everybody in the channel at the
 * moment is counted, except the writer: somebody who leaves the channel drops
 * out of the count, somebody who joins comes into it. Guests of a room are
 * not members of the channel and are never counted. The writer, whoever
 * asked and staff see who has read it and who has not.
 *
 * A receipt outlives an edit of its message and is marked as given before the
 * change; the writer or staff may ask those people, and the ones who have not
 * read it at all, again (ws_ack_again()).
 *
 * A day after it was asked, or a day after they joined the channel when that
 * is later, the people who have not said so get one line in their inbox; the
 * reminder runs with the scheduled actions (ws_scheduled_run()). Somebody who
 * joined after a request was asked is told of it only while it is no older
 * than WS_ACK_LATE_DAYS; an older one they may still read and answer.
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
 * How long after it was asked, or after they joined the channel, the people
 * who have not read a message are reminded, in seconds.
 */
define('WS_ACK_REMIND_AFTER', 86400);

/**
 * How old a request may be, in days since it was asked, for somebody who
 * joined the channel after it to be told of it. A channel keeps its requests
 * open for years: without a bound a newcomer gets a line for every rule and
 * price list ever sent there. Two weeks hold what is still going on, and the
 * newcomer's first days, the reminder waiting a day after they joined.
 */
define('WS_ACK_LATE_DAYS', 14);

/**
 * Are the tables there (2026.4.8, 8.89)?
 *
 * @return bool
 */
function ws_acks_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_ack_requests') && pg_schema_has('ws_acks');
    }

    return $ready;
}

/**
 * The person who wrote a message, when a person did.
 *
 * @param array $message
 * @return int 0 for an application or a guest
 */
function ws_ack_author($message)
{
    return ((string) $message['sender_kind'] === 'user') ? (int) $message['sender_id'] : 0;
}

/**
 * Who is counted for a message of a channel: its members now who are in the
 * team, the writer left out.
 *
 * @param int $channel_id
 * @param int $author_id
 * @return int[]
 */
function ws_ack_counted_ids($channel_id, $author_id)
{
    static $members = array();

    $channel_id = (int) $channel_id;
    $key = (int) ($GLOBALS['ws_membership_generation'] ?? 0) . ':' . $channel_id;

    if (!isset($members[$key])) {
        $team = array_flip(ws_team_ids());
        $members[$key] = array();

        foreach ((array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . $channel_id . "' ORDER BY joined_at") as $user_id) {
            if (isset($team[(int) $user_id])) {
                $members[$key][] = (int) $user_id;
            }
        }
    }

    return array_values(array_diff($members[$key], array((int) $author_id)));
}

/**
 * May this person ask the readers of the message to say they read it, or
 * take that back? The writer and staff, while they may write in the channel.
 *
 * @param array      $viewer
 * @param array      $message
 * @param array|null $channel the message's channel, null to read it here
 * @return bool
 */
function ws_ack_can_request($viewer, $message, $channel = null)
{
    if (!ws_acks_ready() || !is_array($message) || ((int) $message['deleted_at'] > 0)
        || !in_array((string) $message['kind'], array('message', 'note', 'decision'), true)
        || !in_array((string) $message['sender_kind'], array('user', 'app'), true)
        || ws_message_in_past($message)) {
        return false;
    }

    if ((ws_ack_author($message) !== (int) $viewer['id']) && ((int) $viewer['role'] >= 3)) {
        return false;
    }

    return ws_can_post_channel($viewer, $channel ?? ws_channel($message['channel_id']));
}

/**
 * Asks the readers of a message to say they read it, or takes it back
 * (with the answers given).
 *
 * @param array $viewer
 * @param array $message
 * @param bool  $on
 * @return array ok, error
 */
function ws_ack_request($viewer, $message, $on)
{
    if (!ws_ack_can_request($viewer, $message)) {
        return array('ok' => false, 'error' => lang('Only the writer of the message, or staff, can ask for read receipts.'));
    }

    if ($on) {
        db("INSERT IGNORE INTO ws_ack_requests (message_id, requested_by, requested_at)
            VALUES ('" . (int) $message['id'] . "', '" . (int) $viewer['id'] . "', '" . time() . "')");
    } else {
        db("DELETE FROM ws_ack_requests WHERE message_id = '" . (int) $message['id'] . "'");
        db("DELETE FROM ws_acks WHERE message_id = '" . (int) $message['id'] . "'");

        // The reminders it sent ask for nothing any more: read, in the bell
        // as well, so no unread line leads to a message without its button.
        ws_ack_reminders_read(array((int) $message['id']));
    }

    ws_message_touch($message['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Was a receipt given before the message got its present words? Pure.
 *
 * @param int $acked_at
 * @param int $edited_at ws_messages.edited_at, 0 when it was never edited
 * @return bool
 */
function ws_ack_before_change($acked_at, $edited_at)
{
    return ((int) $edited_at > 0) && ((int) $acked_at < (int) $edited_at);
}

/**
 * What a request is to one person of the channel: "read" when their receipt
 * is for the present words, "late" when they joined after it was asked, never
 * answered and it is older than WS_ACK_LATE_DAYS, so nothing tells them of
 * it, "ask" otherwise: somebody who answered an earlier version is a reader
 * of the message whenever they joined. The scheduled reminder, Ask again, its
 * count and the list of readers all go by it. Pure.
 *
 * @param int $requested_at
 * @param int $joined_at when they came into the channel, the last time
 * @param int $acked_at  0 without a receipt
 * @param int $edited_at ws_messages.edited_at
 * @param int $now
 * @return string read | late | ask
 */
function ws_ack_ask_state($requested_at, $joined_at, $acked_at, $edited_at, $now)
{
    if (((int) $acked_at > 0) && !ws_ack_before_change($acked_at, $edited_at)) {
        return 'read';
    }

    $late = ((int) $acked_at === 0) && ((int) $joined_at > (int) $requested_at) && ((int) $requested_at < (int) $now - WS_ACK_LATE_DAYS * 86400);

    return $late ? 'late' : 'ask';
}

/**
 * When each member came into a channel, the last time they did.
 *
 * @param int $channel_id
 * @return array user id => moment
 */
function ws_ack_joined($channel_id)
{
    $joined = array();

    foreach ((array) db_items("SELECT user_id, joined_at FROM ws_channel_members WHERE channel_id = '" . (int) $channel_id . "'") as $member) {
        $joined[(int) $member['user_id']] = (int) $member['joined_at'];
    }

    return $joined;
}

/**
 * The receipts given on a message, the oldest first.
 *
 * @param int $message_id
 * @return array user id => moment
 */
function ws_ack_given($message_id)
{
    $given = array();

    foreach ((array) db_items("SELECT user_id, acked_at FROM ws_acks WHERE message_id = '" . (int) $message_id . "' ORDER BY acked_at") as $ack) {
        $given[(int) $ack['user_id']] = (int) $ack['acked_at'];
    }

    return $given;
}

/**
 * Takes a request for one round of telling people: reminded_at moves from
 * the value the caller read to now, so of two that read the same one goes on.
 *
 * @param int $message_id
 * @param int $looked_at the reminded_at the caller read
 * @param int $now
 * @return bool
 */
function ws_ack_claim($message_id, $looked_at, $now)
{
    db("UPDATE ws_ack_requests SET reminded_at = '" . (int) $now . "' WHERE message_id = '" . (int) $message_id . "' AND reminded_at = '" . (int) $looked_at . "'");

    return mysqli_affected_rows(db::$con) > 0;
}

/**
 * Whether the readers of a message may be asked again by this person, and who
 * would be: the checks of ws_ack_again(), made on their own so that the API's
 * dry run meets the same refusals.
 *
 * @param array $viewer
 * @param array $message
 * @return array ok, error, request, user_ids (who would be told: without a
 *               receipt for the present words, neither the one who asks nor
 *               who joined too late)
 */
function ws_ack_again_check($viewer, $message)
{
    if (!ws_ack_can_request($viewer, $message)) {
        return array('ok' => false, 'error' => lang('Only the writer of the message, or staff, can ask for read receipts.'));
    }

    $request = db_item("SELECT * FROM ws_ack_requests WHERE message_id = '" . (int) $message['id'] . "'");

    if (!is_array($request) || !$request) {
        return array('ok' => false, 'error' => lang('Nobody asked for a read receipt on this message.'));
    }

    $joined = ws_ack_joined($message['channel_id']);
    $given = ws_ack_given($message['id']);
    $now = time();
    $user_ids = array();
    $late = false;

    foreach (ws_ack_counted_ids($message['channel_id'], ws_ack_author($message)) as $user_id) {
        $state = ws_ack_ask_state($request['requested_at'], $joined[$user_id] ?? 0, $given[$user_id] ?? 0, $message['edited_at'], $now);

        if ($state === 'late') {
            $late = true;
        } elseif (($state === 'ask') && ($user_id !== (int) $viewer['id'])) {
            $user_ids[] = $user_id;
        }
    }

    if (empty($user_ids)) {
        return array('ok' => false, 'error' => $late
            ? lang(array('string' => 'Nobody is left to ask: who has not read it joined later, and is not asked about a request older than {var:1} days.', 'vars' => WS_ACK_LATE_DAYS))
            : lang('Everybody has read it.'));
    }

    return array('ok' => true, 'error' => '', 'request' => $request, 'user_ids' => $user_ids);
}

/**
 * Asks again the people who read a message before it was changed and those
 * who have not read it at all: the receipts from before the change are
 * dropped, and each of them is told once, the one who asks left out.
 *
 * @param array $viewer
 * @param array $message
 * @return array ok, error
 */
function ws_ack_again($viewer, $message)
{
    $checked = ws_ack_again_check($viewer, $message);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    $id = (int) $message['id'];

    // Pressed twice, or by two people at once: told by the first alone.
    if (!ws_ack_claim($id, (int) $checked['request']['reminded_at'], time())) {
        return array('ok' => true, 'error' => '');
    }

    db("DELETE FROM ws_acks WHERE message_id = '" . $id . "' AND acked_at < '" . (int) $message['edited_at'] . "'");

    // A reminder still unread would swallow the new line and ring nobody.
    ws_inbox_delete("user_id IN (" . implode(',', $checked['user_ids']) . ") AND kind = 'ack_reminder' AND message_id = '" . $id . "' AND read_at = 0");

    foreach ($checked['user_ids'] as $user_id) {
        ws_notify($user_id, 'ack_reminder', array('channel_id' => (int) $message['channel_id'], 'message_id' => $id, 'actor_id' => (int) $viewer['id'], 'batch' => true));
    }

    ws_push_batch_done(true);

    ws_message_touch($id);

    return array('ok' => true, 'error' => '');
}

/**
 * Marks the unread reminders of some messages as read, in the Workspace
 * inbox and in the bell of each person reminded.
 *
 * @param int[] $message_ids
 */
function ws_ack_reminders_read($message_ids)
{
    // Only the team is ever reminded; its ids keep the read on idx_user.
    $team = array_map('intval', ws_team_ids());
    $message_ids = array_filter(array_map('intval', (array) $message_ids));

    if (empty($team) || empty($message_ids)) {
        return;
    }

    $which = "read_at = 0 AND kind = 'ack_reminder' AND message_id IN (" . implode(',', $message_ids) . ")";
    $reminded = array_map('intval', (array) db_values("SELECT DISTINCT user_id FROM ws_inbox
        WHERE user_id IN (" . implode(',', $team) . ") AND " . $which));

    if (empty($reminded)) {
        return;
    }

    db("UPDATE ws_inbox SET read_at = '" . time() . "'
        WHERE user_id IN (" . implode(',', $reminded) . ") AND " . $which);

    foreach ($reminded as $user_id) {
        ws_bell_sync_read($user_id);
    }
}

/**
 * The conversation of a channel was cleared: the requests under the new
 * floor are kept with their answers and can be answered no more, so the
 * reminders they sent stop asking.
 *
 * @param int $channel_id
 * @param int $last_id the channel's new floor
 */
function ws_acks_freeze($channel_id, $last_id)
{
    if (!ws_acks_ready()) {
        return;
    }

    ws_ack_reminders_read((array) db_values("SELECT r.message_id FROM ws_ack_requests r
        INNER JOIN ws_messages m ON m.id = r.message_id
        WHERE m.channel_id = '" . (int) $channel_id . "' AND m.id <= '" . (int) $last_id . "' AND r.reminded_at > 0"));
}

/**
 * Whether the person may say they read the message: the checks of
 * ws_ack_set(), made on their own so that the API's dry run meets the same
 * refusals.
 *
 * @param array $viewer
 * @param array $message
 * @return array ok, error, changes (false when they already said so)
 */
function ws_ack_set_check($viewer, $message)
{
    if (!ws_acks_ready() || !is_array($message) || ((int) $message['deleted_at'] > 0)) {
        return array('ok' => false, 'error' => lang('That message could not be found.'));
    }

    if (ws_message_in_past($message)) {
        return array('ok' => false, 'error' => lang('This message is in an earlier version of the conversation, which is kept as it was.'));
    }

    if (!db_value("SELECT message_id FROM ws_ack_requests WHERE message_id = '" . (int) $message['id'] . "'")) {
        return array('ok' => false, 'error' => lang('Nobody asked for a read receipt on this message.'));
    }

    if (!ws_can_read_channel($viewer, ws_channel($message['channel_id']))
        || !in_array((int) $viewer['id'], ws_ack_counted_ids($message['channel_id'], ws_ack_author($message)), true)) {
        return array('ok' => false, 'error' => lang('Only the people of the channel are asked to read it.'));
    }

    $given = (int) db_value("SELECT COUNT(*) FROM ws_acks WHERE message_id = '" . (int) $message['id'] . "' AND user_id = '" . (int) $viewer['id'] . "'");

    return array('ok' => true, 'error' => '', 'changes' => ($given === 0));
}

/**
 * The person says they read the message. Only the people counted for it,
 * once.
 *
 * @param array $viewer
 * @param array $message
 * @return array ok, error
 */
function ws_ack_set($viewer, $message)
{
    $checked = ws_ack_set_check($viewer, $message);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    db("INSERT IGNORE INTO ws_acks (message_id, user_id, acked_at)
        VALUES ('" . (int) $message['id'] . "', '" . (int) $viewer['id'] . "', '" . time() . "')");

    // The inbox line that reminded them has done its work, in the bell as
    // well.
    db("UPDATE ws_inbox SET read_at = '" . time() . "'
        WHERE user_id = '" . (int) $viewer['id'] . "' AND kind = 'ack_reminder' AND message_id = '" . (int) $message['id'] . "' AND read_at = 0");

    if (mysqli_affected_rows(db::$con) > 0) {
        ws_bell_sync_read((int) $viewer['id']);
    }

    ws_message_touch($message['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * The read receipts asked for on a set of messages, as this reader sees
 * them, and whether the reader may ask for one on the others.
 *
 * @param array[] $rows   ws_messages rows
 * @param array   $viewer
 * @return array message id => wanted, count, total, mine, done, can_ack, can_list, can_again (null when none was asked for)
 */
function ws_acks_map($rows, $viewer)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        $ids[] = (int) $row['id'];
    }

    $ids = array_values(array_filter($ids));

    if (empty($ids) || !ws_acks_ready()) {
        return array();
    }

    $requests = array();

    foreach ((array) db_items("SELECT * FROM ws_ack_requests WHERE message_id IN (" . implode(',', $ids) . ")") as $request) {
        $requests[(int) $request['message_id']] = $request;
    }

    if (empty($requests)) {
        return array();
    }

    $acks = array();

    foreach ((array) db_items("SELECT message_id, user_id FROM ws_acks WHERE message_id IN (" . implode(',', array_keys($requests)) . ")") as $ack) {
        $acks[(int) $ack['message_id']][(int) $ack['user_id']] = true;
    }

    $guest = ((int) ($viewer['guest_id'] ?? 0) > 0);
    $channels = ws_channels_by_ids(array_column((array) $rows, 'channel_id'));
    $out = array();

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];

        if (!isset($requests[$id])) {
            continue;
        }

        $author = ws_ack_author($row);
        $counted = ws_ack_counted_ids($row['channel_id'], $author);
        $read = 0;

        foreach ($counted as $user_id) {
            if (isset($acks[$id][$user_id])) {
                $read++;
            }
        }

        $me = (int) $viewer['id'];
        $counted_me = !$guest && in_array($me, $counted, true);

        $can_list = !$guest && (($author === $me) || ((int) $requests[$id]['requested_by'] === $me) || ((int) ($viewer['role'] ?? 3) < 3));

        $out[$id] = array(
            'wanted'   => true,
            'count'    => $read,
            'total'    => count($counted),
            'mine'     => $counted_me && isset($acks[$id][$me]),
            'done'     => ($read > 0) && ($read === count($counted)),
            'can_ack'  => $counted_me && !isset($acks[$id][$me]) && ((int) $row['deleted_at'] === 0) && !ws_message_in_past($row),
            'can_list' => $can_list,
            // Whether the list may offer Ask again; whom it would ask is
            // known once the list is open (ws_ack_people()).
            'can_again' => $can_list && ws_ack_can_request($viewer, $row, $channels[(int) $row['channel_id']] ?? null),
        );
    }

    return $out;
}

/**
 * Who has read a message and who has not, for the writer, whoever asked and
 * staff.
 *
 * @param array $viewer
 * @param array $message
 * @return array ok, error, read (id, name, avatar, asks, time, at,
 *               before_change), unread (id, name, avatar, asks, joined_later);
 *               asks is whether Ask again would tell them
 */
function ws_ack_people($viewer, $message)
{
    $map = ws_acks_map(array($message), $viewer);

    if (!isset($map[(int) $message['id']])) {
        return array('ok' => false, 'error' => lang('Nobody asked for a read receipt on this message.'));
    }

    if (!$map[(int) $message['id']]['can_list']) {
        return array('ok' => false, 'error' => lang('Only the writer of the message, or staff, can see who read it.'));
    }

    $counted = ws_ack_counted_ids($message['channel_id'], ws_ack_author($message));
    $when = ws_ack_given($message['id']);
    $joined = ws_ack_joined($message['channel_id']);
    $requested_at = (int) db_value("SELECT requested_at FROM ws_ack_requests WHERE message_id = '" . (int) $message['id'] . "'");
    $now = time();

    $people = ws_people($counted);
    $read = array();
    $unread = array();

    foreach ($counted as $user_id) {
        $person = $people[$user_id] ?? array('id' => $user_id, 'name' => ws_person_name($user_id), 'avatar' => '');
        $entry = array('id' => $user_id, 'name' => (string) $person['name'], 'avatar' => (string) ($person['avatar'] ?? ''), 'avatar_kind' => (string) ($person['avatar_kind'] ?? ''));
        $state = ws_ack_ask_state($requested_at, $joined[$user_id] ?? 0, $when[$user_id] ?? 0, $message['edited_at'], $now);
        $entry['asks'] = ($state === 'ask') && ($user_id !== (int) $viewer['id']);

        if (isset($when[$user_id])) {
            $entry['time'] = ws_time_label($when[$user_id]);
            $entry['at'] = $when[$user_id];
            $entry['before_change'] = ws_ack_before_change($when[$user_id], $message['edited_at']);
            $read[] = $entry;
        } else {
            $entry['joined_later'] = ($state === 'late');
            $unread[] = $entry;
        }
    }

    // at, the moment of the receipt, stays: the readers route gives it as
    // read_at, where time is only the panel's label.
    usort($read, function ($a, $b) { return $a['at'] - $b['at']; });

    return array('ok' => true, 'error' => '', 'read' => array_values($read), 'unread' => $unread);
}

/**
 * Has the time come to remind one person of a request, and was it not looked
 * at since? Their day starts with the request, or with their joining the
 * channel when that is later. Pure.
 *
 * @param int $requested_at
 * @param int $joined_at
 * @param int $looked_at    the request's reminded_at: until when it was looked at, 0 for never
 * @param int $now
 * @return bool
 */
function ws_ack_reminder_due($requested_at, $joined_at, $looked_at, $now)
{
    $due_at = max((int) $requested_at, (int) $joined_at) + WS_ACK_REMIND_AFTER;

    return ($due_at <= (int) $now) && ($due_at > (int) $looked_at);
}

/**
 * The requests with somebody to look at: those a day old nobody was reminded
 * of (idx_remind), then those of a channel somebody joined whose day in it
 * ended since the request was looked at. A request older than
 * WS_ACK_LATE_DAYS tells no late joiner anything, so it takes no place here.
 *
 * @param int $now
 * @param int $limit
 * @return array[] ws_ack_requests rows
 */
function ws_acks_due_requests($now, $limit)
{
    $before = (int) $now - WS_ACK_REMIND_AFTER;
    $limit = max(1, (int) $limit);

    $rows = (array) db_items("SELECT * FROM ws_ack_requests
        WHERE reminded_at = 0 AND requested_at <= '" . $before . "'
        ORDER BY requested_at LIMIT " . $limit);

    if (count($rows) >= $limit) {
        return $rows;
    }

    return array_merge($rows, (array) db_items("SELECT r.* FROM ws_ack_requests r
        INNER JOIN ws_messages m ON m.id = r.message_id AND m.deleted_at = 0
        INNER JOIN (SELECT channel_id, MAX(joined_at) AS joined_at FROM ws_channel_members
            WHERE joined_at <= '" . $before . "' GROUP BY channel_id) j ON j.channel_id = m.channel_id
        WHERE r.reminded_at > 0 AND r.requested_at <= '" . $before . "' AND r.requested_at >= '" . ((int) $now - WS_ACK_LATE_DAYS * 86400) . "'
            AND j.joined_at + " . WS_ACK_REMIND_AFTER . " > r.reminded_at
        ORDER BY r.reminded_at LIMIT " . ($limit - count($rows))));
}

/**
 * Is a reminder due? For ws_scheduled_due().
 *
 * @return bool
 */
function ws_acks_due()
{
    return ws_acks_ready() && !empty(ws_acks_due_requests(time(), 1));
}

/**
 * Who of some people was told of this request already: their inbox line,
 * read or not, written since it was asked. Somebody who left the channel and
 * joined again is told by it once.
 *
 * @param array $request  ws_ack_requests row
 * @param int[] $user_ids
 * @return int[]
 */
function ws_ack_told_ids($request, $user_ids)
{
    if (empty($user_ids)) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT DISTINCT user_id FROM ws_inbox
        WHERE user_id IN (" . implode(',', array_map('intval', $user_ids)) . ") AND kind = 'ack_reminder'
        AND message_id = '" . (int) $request['message_id'] . "' AND created_at >= '" . (int) $request['requested_at'] . "'"));
}

/**
 * Reminds the people who have not said they read a message, each once: a day
 * after it was asked, or a day after they joined the channel when it is no
 * older than WS_ACK_LATE_DAYS then. Run with the scheduled actions; a few
 * requests at a time.
 *
 * @param int $limit
 * @return int how many were reminded
 */
function ws_acks_run($limit = 20)
{
    if (!ws_acks_ready()) {
        return 0;
    }

    $now = time();
    $reminded = 0;

    foreach (ws_acks_due_requests($now, $limit) as $request) {
        // Claimed first: two runs that overlap remind once.
        if (!ws_ack_claim($request['message_id'], $request['reminded_at'], $now)) {
            continue;
        }

        $message = ws_message($request['message_id']);

        // Under a cleared conversation the button is refused: nobody is
        // reminded of it.
        if (!$message || ((int) $message['deleted_at'] > 0) || ws_message_in_past($message)) {
            continue;
        }

        $given = ws_ack_given($message['id']);
        $joined = ws_ack_joined($message['channel_id']);
        $due = array();

        foreach (ws_ack_counted_ids($message['channel_id'], ws_ack_author($message)) as $user_id) {
            $joined_at = $joined[$user_id] ?? 0;

            // An old receipt stops the reminder too: asking for the changed
            // words is the writer's own press (ws_ack_again()).
            if (!isset($given[$user_id]) && (ws_ack_ask_state($request['requested_at'], $joined_at, 0, 0, $now) === 'ask')
                && ws_ack_reminder_due($request['requested_at'], $joined_at, $request['reminded_at'], $now)) {
                $due[] = $user_id;
            }
        }

        foreach (array_diff($due, ws_ack_told_ids($request, $due)) as $user_id) {
            ws_notify($user_id, 'ack_reminder', array('channel_id' => (int) $message['channel_id'], 'message_id' => (int) $message['id'], 'actor_id' => (int) $request['requested_by']));
            $reminded++;
        }
    }

    return $reminded;
}

/**
 * The messages waiting for this person to say they read them, newest first:
 * for the overview.
 *
 * @param array $viewer
 * @param int   $limit
 * @return array[]
 */
function ws_acks_waiting($viewer, $limit = 5)
{
    if (!ws_acks_ready()) {
        return array();
    }

    $me = (int) $viewer['id'];

    $rows = (array) db_items("SELECT m.*, r.requested_by FROM ws_ack_requests r
        INNER JOIN ws_messages m ON m.id = r.message_id AND m.deleted_at = 0
        INNER JOIN ws_channel_members cm ON cm.channel_id = m.channel_id AND cm.user_id = '" . $me . "'
        " . ws_live_messages_join_sql() . "
        LEFT JOIN ws_acks a ON a.message_id = r.message_id AND a.user_id = '" . $me . "'
        WHERE a.user_id IS NULL AND NOT (m.sender_kind = 'user' AND m.sender_id = '" . $me . "')
        ORDER BY r.requested_at DESC LIMIT 20");

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php';
    $out = array();

    foreach ($rows as $row) {
        $channel = ws_channel($row['channel_id']);

        if (!$channel || !ws_can_read_channel($viewer, $channel)) {
            continue;
        }

        $text = ws_plain_excerpt($viewer, (string) ws_rows_as_read($viewer, array($row))[0]['body'], 140);

        $out[] = array(
            'message_id' => (int) $row['id'],
            'text'       => ($text !== '') ? $text : (string) $row['file_name'],
            'asker'      => ws_person_name($row['requested_by']),
            'asker_id'   => (int) $row['requested_by'],
            'time'       => ws_time_label($row['created_at']),
            'channel'    => array('id' => (int) $channel['id'], 'name' => (string) $channel['name'], 'private' => ($channel['kind'] !== 'public')),
            'url'        => $base . '?channel=' . (int) $channel['id'] . '&message=' . (int) $row['id'],
        );

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * The texts of read receipts on the channel screen and the overview.
 *
 * @return array key => text
 */
function ws_acks_js_strings()
{
    return array(
        'ack_request'      => lang('Ask for read receipts'),
        'ack_unrequest'    => lang('Stop asking for read receipts'),
        'ack_unrequest_confirm' => lang('Stop asking for read receipts? The answers given so far are dropped.'),
        'ack_button'       => lang('I have read it'),
        'ack_done_mine'    => lang('You read it'),
        'ack_count'        => ws_js_template('{var:1} / {var:2} read', 2),
        'ack_people'       => lang('Who has read it'),
        'ack_read'         => lang('Has read'),
        'ack_unread'       => lang('Not yet'),
        'ack_nobody_left'  => lang('Everybody has read it.'),
        'ack_before_change' => lang('before the change'),
        'ack_joined_later' => lang('joined later'),
        'ack_again'        => lang('Ask again'),
        'ack_again_done'   => lang('Asked again'),
        'ack_home'         => lang('Messages waiting for your read receipt'),
        'ack_home_asks'    => lang('asks for your read receipt'),
    );
}
