<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: Send later. A mail written on the New e-mail form or in the
 * reply drawer may be given a time, typed in the writer's own time zone
 * (user.timezone, else the site's). The mail then waits under "Not sent"
 * with "Send now" and "Cancel" until a job hands it to the mail queue when
 * its time comes; it never goes through mail_outbox.send_after, which the
 * queue keeps for its own retries.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The send state of a mail that waits for its time. */
define('WS_MAIL_LATER_STATE', 'later');

/** The earliest a later mail may be set, in seconds from now. */
define('WS_MAIL_LATER_MIN', 300);

/** The latest a later mail may be set, in days from now. */
define('WS_MAIL_LATER_MAX_DAYS', 60);

/** How long the panel's Send keeps a mail waiting so that Undo can stop it. */
define('WS_MAIL_UNDO_SECONDS', 10);

/**
 * The moment a typed "send at" time names, read in the writer's time zone.
 * The form's datetime-local value (2026-11-20T09:30) or the same with a
 * space; seconds are dropped. A time that does not exist in that zone (the
 * hour skipped when clocks go forward) is refused rather than moved. Pure.
 *
 * @param mixed  $value    what was typed
 * @param string $timezone an IDENTIFIER (Europe/Istanbul); '' or an unknown
 *                         one reads as UTC
 * @param int    $now
 * @return array ok, error (format | missing | past | too_far), at (Unix time)
 */
function ws_mail_later_parse($value, $timezone, $now)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'at' => 0);
    };

    $value = is_scalar($value) ? trim((string) $value) : '';

    if ($value === '') {
        return $refuse('missing');
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::\d{2})?$/', $value, $part)) {
        return $refuse('format');
    }

    try {
        $zone = new DateTimeZone(($timezone !== '') ? $timezone : 'UTC');
    } catch (Exception $e) {
        $zone = new DateTimeZone('UTC');
    }

    $wanted = sprintf('%04d-%02d-%02d %02d:%02d', $part[1], $part[2], $part[3], $part[4], $part[5]);
    $time = DateTime::createFromFormat('!Y-m-d H:i', $wanted, $zone);

    // A date such as 2026-02-30 or an hour the zone skips comes back as
    // another moment; it is refused, never moved.
    if (!$time || ($time->format('Y-m-d H:i') !== $wanted)) {
        return $refuse('format');
    }

    $at = $time->getTimestamp();

    if ($at < ((int) $now + WS_MAIL_LATER_MIN)) {
        return $refuse('past');
    }

    if ($at > ((int) $now + (WS_MAIL_LATER_MAX_DAYS * 86400))) {
        return $refuse('too_far');
    }

    return array('ok' => true, 'error' => '', 'at' => $at);
}

/**
 * What a refused time is told.
 *
 * @param string $error ws_mail_later_parse() error
 * @return string
 */
function ws_mail_later_error_text($error)
{
    $texts = array(
        'missing' => lang('Choose when the e-mail is sent.'),
        'format'  => lang('That time does not exist; choose another.'),
        'past'    => lang(array('string' => 'Choose a time at least {var:1} minutes from now.', 'vars' => (int) (WS_MAIL_LATER_MIN / 60))),
        'too_far' => lang(array('string' => 'An e-mail can wait at most {var:1} days.', 'vars' => WS_MAIL_LATER_MAX_DAYS)),
    );

    return $texts[$error] ?? $texts['format'];
}

/**
 * Whether a later time can be kept (step 11.0.207: ws_mail_items.send_at).
 *
 * @return bool
 */
function ws_mail_later_ready()
{
    return function_exists('ws_mail_send_ready') && ws_mail_send_ready() && pg_schema_has('ws_mail_items', 'send_at');
}

/**
 * Send later as a form posted it: no time asked (at 0), or the time read in
 * the writer's own time zone, else the site's.
 *
 * @param array $request send_later (the form's datetime-local value)
 * @param int   $now
 * @return array ok, error (a sentence), at (0 for at once)
 */
function ws_mail_later_request($request, $now)
{
    $value = $request['send_later'] ?? '';

    if (!is_scalar($value) || (trim((string) $value) === '')) {
        return array('ok' => true, 'error' => '', 'at' => 0);
    }

    if (!ws_mail_later_ready()) {
        return array('ok' => false, 'error' => lang('The database has not been upgraded yet.'), 'at' => 0);
    }

    $zone = (defined('USER_TIMEZONE') && (USER_TIMEZONE !== '')) ? USER_TIMEZONE : (string) date_default_timezone_get();
    $parsed = ws_mail_later_parse($value, $zone, $now);

    return $parsed['ok'] ? $parsed : array('ok' => false, 'error' => ws_mail_later_error_text($parsed['error']), 'at' => 0);
}

/**
 * Hands one waiting mail to the mail queue: it is claimed first (later to
 * queued, so a second runner or a second Send now leaves it alone), then
 * dispatched as a mail sent at once is (ws_mail_send_dispatch()).
 *
 * @param array $item ws_mail_items row
 * @return string queued | sent | failed, '' when another runner took it
 */
function ws_mail_later_release($item)
{
    db("UPDATE ws_mail_items SET send_state = 'queued', send_at = 0
        WHERE id = '" . (int) $item['id'] . "' AND send_state = '" . WS_MAIL_LATER_STATE . "'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return '';
    }

    $item['send_state'] = 'queued';
    $item['send_at'] = 0;

    // Every reader's card leaves "Sends at …" for "Waiting to be sent".
    if ((int) $item['message_id'] > 0) {
        ws_message_touch((int) $item['message_id']);
    }

    // The customer is answered now, not when it was written.
    ws_mail_answer_leaves($item, time());

    return ws_mail_send_dispatch($item, 0);
}

/**
 * The mails whose time to leave has come: the condition of the general job's
 * look (ws_mail_later_due()) and of its pass (ws_mail_later_run()). Pure.
 *
 * @param int $now
 * @return string SQL
 */
function ws_mail_later_due_where($now)
{
    return "send_state = '" . WS_MAIL_LATER_STATE . "' AND send_at <= '" . (int) $now . "'";
}

/**
 * The general job's part: the mails whose time has come, oldest first, read
 * by idx_later (send_state, send_at), each handed to the queue.
 *
 * @param int $now
 * @param int $limit
 * @return int how many were handed on
 */
function ws_mail_later_run($now, $limit = 50)
{
    if (!ws_mail_later_ready()) {
        return 0;
    }

    $done = 0;

    foreach ((array) db_items("SELECT * FROM ws_mail_items WHERE " . ws_mail_later_due_where($now) . "
        ORDER BY send_at, id LIMIT " . max(1, (int) $limit)) as $item) {
        // It leaves in the mailbox's name only while its writer may still
        // answer where it is kept, read for the account as it is now.
        $channel = ws_mail_later_channel($item);
        $writer = ws_rights_for_id((int) $item['user_id']);

        $disabled = (bool) ws_disabled_ids(array((int) $item['user_id']));

        if (ws_mail_later_fate((int) $item['user_id'], ws_mail_later_may_answer($writer, $channel), $disabled) === 'hold') {
            ws_mail_later_hold($item, $channel);
            continue;
        }

        if (ws_mail_later_release($item) !== '') {
            $done++;
        }
    }

    return $done;
}

/**
 * A waiting mail the person may send now or cancel: whoever may answer in
 * its conversation's channel. Null for any other row.
 *
 * @param array $viewer
 * @param int   $item_id
 * @return array|null ws_mail_items row
 */
function ws_mail_later_reached($viewer, $item_id)
{
    if (empty($viewer['member']) || !ws_mail_later_ready()) {
        return null;
    }

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . (int) $item_id . "' AND direction = 'out' AND send_state = '" . WS_MAIL_LATER_STATE . "'");

    return ($item && ws_mail_later_may_answer($viewer, ws_mail_later_channel($item))) ? $item : null;
}

/**
 * The channel a waiting mail's conversation is kept in, null for none.
 *
 * @param array $item ws_mail_items row
 * @return array|null
 */
function ws_mail_later_channel($item)
{
    $conversation = db_item("SELECT channel_id FROM ws_mail_conversations WHERE id = '" . (int) $item['conversation_id'] . "'");

    return is_array($conversation) ? ws_channel((int) $conversation['channel_id']) : null;
}

/**
 * May this person answer where a waiting mail is kept: read the channel and
 * answer mail there.
 *
 * @param array      $rights ws_rights() of the person
 * @param array|null $channel
 * @return bool
 */
function ws_mail_later_may_answer($rights, $channel)
{
    return !empty($rights['member']) && is_array($channel) && ws_can_read_channel($rights, $channel) && ws_mail_can_answer($rights, $channel);
}

/**
 * What the job does with a mail whose time has come: it leaves only while
 * its writer may still answer where it is kept; otherwise it is held and
 * turns back into its draft. An account that is gone has no writer, and a
 * disabled one keeps its rights but writes to nobody. Pure.
 *
 * @param int  $writer_id  ws_mail_items.user_id
 * @param bool $may_answer ws_mail_later_may_answer() for the writer as now
 * @param bool $disabled   the writer's account is disabled
 * @return string leave | hold
 */
function ws_mail_later_fate($writer_id, $may_answer, $disabled = false)
{
    return (((int) $writer_id > 0) && $may_answer && !$disabled) ? 'leave' : 'hold';
}

/**
 * Who hears of a mail held at its time: its writer, and whoever answers for
 * it - the conversation's holder when that is somebody else; when nobody
 * else holds it, the owners of the channel it is kept in, or in a mailbox's
 * own room its members who hold the Workspace settings right. Pure.
 *
 * @param int   $writer_id
 * @param int   $holder_id the conversation's assignee_id
 * @param int[] $owner_ids the channel's owners
 * @param bool  $in_room   kept in a mailbox's own room
 * @param int[] $room_ids  the room's members with the settings right
 * @return int[]
 */
function ws_mail_later_held_people($writer_id, $holder_id, $owner_ids, $in_room, $room_ids)
{
    $writer_id = (int) $writer_id;
    $holder_id = (int) $holder_id;
    $people = array($writer_id);

    if (($holder_id > 0) && ($holder_id !== $writer_id)) {
        $people[] = $holder_id;
    } else {
        foreach ($in_room ? (array) $room_ids : (array) $owner_ids as $id) {
            $people[] = (int) $id;
        }
    }

    return array_values(array_unique(array_filter($people, function ($id) {
        return $id > 0;
    })));
}

/**
 * A waiting mail whose writer may no longer answer where it is kept: it is
 * not sent but turns back into its draft as Undo turns one back, its files
 * kept since no form holds them, and its writer and whoever answers for it
 * hear of it (mail_held).
 *
 * @param array      $item    ws_mail_items row, waiting
 * @param array|null $channel ws_mail_later_channel()
 * @return bool turned into its draft (false when another runner took it)
 */
function ws_mail_later_hold($item, $channel)
{
    if (!function_exists('ws_mail_draft_hash')) {
        return false;
    }

    $holder = (int) db_value("SELECT assignee_id FROM ws_mail_conversations WHERE id = '" . (int) $item['conversation_id'] . "'");
    $card = (int) $item['message_id'];

    if (!ws_mail_later_to_draft($item, true)['ok']) {
        return false;
    }

    $channel_id = is_array($channel) ? (int) $channel['id'] : 0;
    $in_room = is_array($channel) && ws_channel_is_mailbox($channel);
    $members = ($channel_id > 0) ? array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . $channel_id . "'")) : array();
    $owners = ($channel_id > 0) ? array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . $channel_id . "' AND role = 'owner'")) : array();
    $room = array();

    foreach ($in_room ? $members : array() as $user_id) {
        if (!empty(ws_rights_for_id($user_id)['settings'])) {
            $room[] = $user_id;
        }
    }

    foreach (ws_mail_later_held_people((int) $item['user_id'], $holder, $owners, $in_room, $room) as $user_id) {
        ws_notify_reader($user_id, 'mail_held', array('channel_id' => $channel_id, 'message_id' => $card, 'actor_id' => 0));
    }

    return true;
}

/**
 * An inbox line about a mail held at its time (mail_held): the mailbox and
 * the subject, why it did not leave and where it is now. The line keeps the
 * id of the card that left the channel; the draft is found by it.
 *
 * @param array  $row  ws_inbox row
 * @param string $base the panel's address
 * @return array title, body, url, icon
 */
function ws_mail_held_describe($row, $base)
{
    $item = ((int) $row['message_id'] > 0) ? ws_row_ahead('mail_held', $row['message_id']) : null;
    $item = ($item === false)
        ? db_item("SELECT i.subject, i.box_id FROM ws_messages m INNER JOIN ws_mail_items i ON i.id = m.sender_id
            WHERE m.id = '" . (int) $row['message_id'] . "' AND m.sender_kind = 'mail' LIMIT 1")
        : $item;
    $box = is_array($item) ? ws_mail_box((int) $item['box_id']) : null;
    $subject = (is_array($item) && (trim((string) $item['subject']) !== '')) ? (string) $item['subject'] : lang('(no subject)');

    return array(
        'title' => lang(array('string' => 'Not sent from {var:1}: {var:2}', 'vars' => array($box ? (string) $box['name'] : '', $subject))),
        'body'  => lang('Its writer may no longer answer there, so it was not sent. It is in Drafts.'),
        'url'   => $base . 'messages_mail.php?view=drafts',
        'icon'  => 'bi-envelope-exclamation',
    );
}

/**
 * Send now, under a waiting mail.
 *
 * @param array $viewer
 * @param int   $item_id
 * @return array ok, error, state
 */
function ws_mail_later_send_now($viewer, $item_id)
{
    $item = ws_mail_later_reached($viewer, $item_id);

    if (!$item) {
        return array('ok' => false, 'error' => lang('This e-mail no longer waits to be sent.'), 'state' => '');
    }

    $state = ws_mail_later_release($item);

    // Remind me if no answer comes counts from now, not from its old time.
    if (($state !== '') && function_exists('ws_mail_no_answer_sent_now')) {
        ws_mail_no_answer_sent_now($item, time());
    }

    return ($state === '')
        ? array('ok' => false, 'error' => lang('This e-mail no longer waits to be sent.'), 'state' => '')
        : array('ok' => true, 'error' => '', 'state' => $state);
}

/**
 * Cancel, under a waiting mail: it is not sent and stays under Not sent,
 * where Send again sends it as any mail that did not leave.
 *
 * @param array $viewer
 * @param int   $item_id
 * @return array ok, error
 */
function ws_mail_later_cancel($viewer, $item_id)
{
    $item = ws_mail_later_reached($viewer, $item_id);

    if ($item) {
        db("UPDATE ws_mail_items SET send_state = 'failed', send_at = 0, send_error = '" . e(lang('Cancelled before its time; not sent.')) . "'
            WHERE id = '" . (int) $item['id'] . "' AND send_state = '" . WS_MAIL_LATER_STATE . "'");

        if (mysqli_affected_rows(db::$con) === 1) {
            // Every reader's card says Not sent instead of "Sends at …".
            if ((int) $item['message_id'] > 0) {
                ws_message_touch((int) $item['message_id']);
            }

            ws_mail_answer_not_left($item, time());

            return array('ok' => true, 'error' => '');
        }
    }

    return array('ok' => false, 'error' => lang('This e-mail no longer waits to be sent.'));
}

/**
 * A waiting mail's time as the panel writes dates: the site's date order
 * and 12/24-hour clock, in the person's zone (get_absolute_time()), as
 * plain text for a lang() var. Falls back to the short digits where that
 * function is not loaded.
 *
 * @param int $time
 * @return string
 */
function ws_mail_later_time_text($time)
{
    if (function_exists('get_absolute_time')) {
        return strip_tags((string) get_absolute_time(array('timestamp' => (int) $time, 'format' => 'plain_text')));
    }

    return pg_short_time_text((int) $time);
}

/**
 * The badge of a waiting mail: when it leaves, in the site's date order and
 * clock and the person's zone (ws_mail_later_time_text()). Pure but for the
 * words and the time.
 *
 * @param array $item ws_mail_items row with send_at
 * @return string HTML
 */
function ws_mail_later_badge_html($item)
{
    return '<span class="badge theme-info"><i class="bi bi-clock me-1" aria-hidden="true"></i>'
        . h(lang(array('string' => 'Sends at {var:1}', 'vars' => ws_mail_later_time_text((int) ($item['send_at'] ?? 0))))) . '</span>';
}

/**
 * Send now and Cancel under a waiting mail of the pane, for whoever may
 * answer there. Pure but for the words.
 *
 * @param array $item     ws_mail_items row
 * @param bool  $can_post the pane's can_post
 * @return string HTML, '' for any other mail
 */
function ws_mail_later_tools_html($item, $can_post)
{
    if (!$can_post || ((string) ($item['send_state'] ?? '') !== WS_MAIL_LATER_STATE)) {
        return '';
    }

    $id = (int) $item['id'];

    return '<div class="ws-mail-item-tools mt-2 d-flex flex-wrap gap-2">'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-mail-later-send="' . $id . '"><i class="bi bi-send me-1" aria-hidden="true"></i>' . h(lang('Send now')) . '</button>'
        . '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-ws-mail-later-cancel="' . $id . '">' . h(lang('Cancel sending')) . '</button>'
        . '</div>';
}

/**
 * The words of Send later in the New e-mail form, the reply drawer and the
 * pane (workspace_mail.js).
 *
 * @return array key => text
 */
function ws_mail_later_js_strings()
{
    return array(
        'mail_later'        => lang('Send later'),
        'mail_later_at'     => lang('Send at'),
        'mail_later_hint'   => lang('In your own time zone. The e-mail waits under Not sent until then.'),
        'mail_later_none'   => lang('Remove the time'),
        'mail_later_set'    => lang('The e-mail will be sent at the chosen time.'),
        'mail_later_now'    => lang('The e-mail is on its way.'),
        'mail_later_cancel' => lang('The e-mail will not be sent. It stays under Not sent, where Send again sends it.'),
        // Undo send.
        'mail_undo_wait'    => lang(array('string' => 'Sending in {var:1} seconds.', 'vars' => WS_MAIL_UNDO_SECONDS)),
        'mail_undo'         => lang('Undo'),
        'mail_undo_done'    => lang('Not sent. The e-mail is back in its form as a draft.'),
    );
}


/**
 * The time a mail sent from the panel waits: a time chosen with Send later
 * is kept; otherwise, when the browser asked for Undo (undo=1) and the
 * column is there, WS_MAIL_UNDO_SECONDS from now; else 0, at once. The API
 * never asks, so it sends at once. Pure.
 *
 * @param array $request  the form's fields
 * @param int   $later_at ws_mail_later_request()'s at
 * @param bool  $ready    ws_mail_later_ready()
 * @param int   $now
 * @return int Unix time, 0 for at once
 */
function ws_mail_undo_send_at($request, $later_at, $ready, $now)
{
    if ((int) $later_at > 0) {
        return (int) $later_at;
    }

    $asked = $request['undo'] ?? '';

    return ($ready && is_scalar($asked) && ((string) $asked === '1')) ? ((int) $now + WS_MAIL_UNDO_SECONDS) : 0;
}

/**
 * What the panel's Send answers about Undo: the seconds the mail waits when
 * it waits for Undo (asked, no time chosen, written as waiting), else 0.
 * Pure.
 *
 * @param array  $request  the form's fields
 * @param int    $later_at ws_mail_later_request()'s at
 * @param string $state    ws_mail_send()'s state
 * @return int
 */
function ws_mail_undo_offered($request, $later_at, $state)
{
    $asked = $request['undo'] ?? '';

    return (((int) $later_at === 0) && is_scalar($asked) && ((string) $asked === '1') && ((string) $state === WS_MAIL_LATER_STATE)) ? WS_MAIL_UNDO_SECONDS : 0;
}

/**
 * The subject as it was typed: the conversation's tag that sending added
 * (ws_mail_send_subject()) taken off its end. Pure.
 *
 * @param string $subject
 * @param int    $conversation_id
 * @return string
 */
function ws_mail_undo_subject($subject, $conversation_id)
{
    $tag = ' [#T' . (int) $conversation_id . ']';
    $subject = (string) $subject;

    return (substr($subject, -strlen($tag)) === $tag) ? substr($subject, 0, -strlen($tag)) : $subject;
}

/**
 * Whether a mail can be taken back by this person: their own outgoing mail
 * that still waits. Pure.
 *
 * @param array|null $item    ws_mail_items row
 * @param int        $user_id
 * @return bool
 */
function ws_mail_undo_is_own($item, $user_id)
{
    return is_array($item) && ((string) ($item['direction'] ?? '') === 'out')
        && ((string) ($item['send_state'] ?? '') === WS_MAIL_LATER_STATE) && ((int) ($item['user_id'] ?? 0) === (int) $user_id) && ((int) $user_id > 0);
}

/**
 * A conversation's fields once an answer that never left is taken back:
 * the last sent mail's time, the first answer's time that of the first
 * other answer (a colleague may have written while this one waited), and
 * "waiting" back to "open" when the customer wrote last or nothing else came
 * or left: a mail that opened its conversation and did not leave has nobody
 * to wait for. A status set since the answer is left. Pure.
 *
 * @param array  $conversation   ws_mail_conversations row
 * @param array  $item           the answer taken back
 * @param int    $last_out_at    the newest other mail sent there, 0 for none
 * @param string $last_direction in | out: the newest other mail there, '' for none
 * @param int    $first_out_at   the first other answer there, 0 for none
 * @return array status, first_reply_at, last_out_at
 */
function ws_mail_undo_conversation_fields($conversation, $item, $last_out_at, $last_direction, $first_out_at)
{
    $status = (string) ($conversation['status'] ?? 'open');
    $first = (int) ($conversation['first_reply_at'] ?? 0);

    return array(
        'status'         => (($status === 'waiting') && ($last_direction !== 'out')) ? 'open' : $status,
        'first_reply_at' => ((int) $first_out_at > 0) ? max($first, (int) $first_out_at) : 0,
        'last_out_at'    => max(0, (int) $last_out_at),
    );
}

/**
 * Undo, on the line the panel shows while a mail it sent waits: the mail
 * turns back into its draft (mail_drafts.php). Its messages in the channel
 * (the card or the answer, its files, a forward's line) are deleted and the
 * files it stored there removed; the browser still holds the form's files
 * and gives them back to the form. A new mail's conversation goes with it;
 * an answer's conversation takes back what the answer changed. Only the
 * writer, while the mail still waits.
 *
 * @param array $viewer
 * @param int   $item_id
 * @return array ok, error, draft (ws_mail_draft_form_fields() with labels)
 */
function ws_mail_undo_send($viewer, $item_id)
{
    $gone = array('ok' => false, 'error' => lang('This e-mail has already left; it cannot be taken back.'), 'draft' => null);
    $item = ws_mail_later_reached($viewer, $item_id);

    if (!ws_mail_undo_is_own($item, (int) ($viewer['id'] ?? 0)) || !function_exists('ws_mail_draft_hash')) {
        return $gone;
    }

    $turned = ws_mail_later_to_draft($item, false);

    if (!$turned['ok']) {
        return $gone;
    }

    $draft = ws_mail_draft((int) $item['id']);

    if (!$draft) {
        return $gone;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_drafts_screen.php');

    // A new mail's form opens on the channel it was to be kept in.
    $fields = ws_mail_draft_form_fields($draft, $turned['channel_id']);
    $fields['labels'] = array('save' => lang('Save draft'), 'saved' => lang('The draft was saved.'));

    return array('ok' => true, 'error' => '', 'draft' => $fields);
}

/**
 * The conversation of a mail taken back: a new mail's goes when nothing
 * else is in it; any other takes back its times and status
 * (ws_mail_undo_conversation_fields()).
 *
 * @param array $conversation ws_mail_conversations row
 * @param array $item         the mail taken back, as it was
 * @param bool  $first        the mail opened the conversation and is no longer in it
 * @param int   $now
 * @return void
 */
function ws_mail_undo_conversation($conversation, $item, $first, $now)
{
    $id = (int) $conversation['id'];
    $others = "conversation_id = '" . $id . "' AND id <> '" . (int) $item['id'] . "' AND " . ws_mail_drafts_excluded_sql();
    // An automatic answer (the box's, or a holder's away text) is no answer:
    // the customer it went to still waits for one, and it set no times. Nor
    // is another mail that did not leave.
    $answers = $others . ' AND NOT ' . ws_mail_auto_reply_sql() . ' AND NOT ' . ws_mail_refused_sql();

    if ($first && ((int) db_value("SELECT COUNT(*) FROM ws_mail_items WHERE " . $others) === 0)) {
        db("DELETE FROM ws_mail_conversations WHERE id = '" . $id . "'");

        return;
    }

    $last_out = (int) db_value("SELECT MAX(created_at) FROM ws_mail_items WHERE " . $answers . " AND direction = 'out'");
    $last = db_item("SELECT direction FROM ws_mail_items WHERE " . $answers . " ORDER BY created_at DESC, id DESC LIMIT 1");
    $fields = ws_mail_undo_conversation_fields($conversation, $item, $last_out, is_array($last) ? (string) $last['direction'] : '',
        ws_mail_first_other_answer($conversation, (int) $item['id']));

    db("UPDATE ws_mail_conversations SET status = '" . e($fields['status']) . "', first_reply_at = '" . (int) $fields['first_reply_at'] . "',
            last_out_at = '" . (int) $fields['last_out_at'] . "', updated_at = '" . (int) $now . "'
        WHERE id = '" . $id . "'");
}

/**
 * When a conversation's first answer besides one mail left, or was written
 * while it waits: a person's, not the mail that opened the conversation,
 * not one that did not leave.
 *
 * @param array $conversation ws_mail_conversations row
 * @param int   $item_id      the mail left out
 * @return int 0 for none
 */
function ws_mail_first_other_answer($conversation, $item_id)
{
    return (int) db_value("SELECT MIN(IF(sent_at > 0, sent_at, created_at)) FROM ws_mail_items
        WHERE conversation_id = '" . (int) $conversation['id'] . "' AND direction = 'out' AND id <> '" . (int) $item_id . "'
            AND message_id <> '" . (int) $conversation['message_id'] . "' AND NOT " . ws_mail_refused_sql() . "
            AND " . ws_mail_drafts_excluded_sql() . ' AND NOT ' . ws_mail_auto_reply_sql());
}

/**
 * The conversation whose times and status a written mail set: null for an
 * automatic answer, which sets none.
 *
 * @param array $item ws_mail_items row
 * @return array|null ws_mail_conversations row
 */
function ws_mail_answer_conversation($item)
{
    if (((int) ($item['user_id'] ?? 0) <= 0) || ((int) ($item['conversation_id'] ?? 0) <= 0)) {
        return null;
    }

    $conversation = db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $item['conversation_id'] . "'");

    return (is_array($conversation) && $conversation) ? $conversation : null;
}

/**
 * A mail was cancelled before its time, or could not leave: the customer
 * got nothing, so the conversation takes back what writing it had set and
 * is open again when the customer wrote last or nothing else left. Left
 * "waiting" and "Answered", it was in nobody's list of what is still to be
 * answered.
 *
 * @param array $item ws_mail_items row
 * @param int   $now
 * @return void
 */
function ws_mail_answer_not_left($item, $now)
{
    $conversation = ws_mail_answer_conversation($item);

    if ($conversation) {
        ws_mail_undo_conversation($conversation, $item, false, (int) $now);
        ws_message_touch((int) $conversation['message_id']);
    }
}

/**
 * The conversation after the queue's outcome of one of its messages, an
 * e-mail, a WhatsApp or an SMS answer: one that did not leave is no answer,
 * one that left after all is one again. An outcome nobody knows
 * (ws_mail_refused()) leaves it as it is.
 *
 * @param array $item ws_mail_items row before the outcome
 * @param array $set  the columns the outcome changed on it
 * @param int   $now
 * @return void
 */
function ws_mail_answer_outcome($item, $set, $now)
{
    if (ws_mail_refused($set + $item)) {
        ws_mail_answer_not_left($item, $now);
    } elseif (((string) $set['send_state'] === 'sent') && ((string) $item['send_state'] === 'failed')) {
        ws_mail_answer_leaves($item, $now);
    }
}

/**
 * A conversation's fields when an answer goes on its way after it was
 * written: set for later, or sent again. The times are the moment it goes.
 * A customer who wrote since it was written still waits: their mail stays
 * the last word and the status is left. The mail that opened the
 * conversation answers nobody: it is no first answer. Pure.
 *
 * @param array $conversation   ws_mail_conversations row
 * @param array $item           the answer
 * @param int   $first_other_at ws_mail_first_other_answer()
 * @param int   $now
 * @return array status, first_reply_at, last_out_at
 */
function ws_mail_answer_leaves_fields($conversation, $item, $first_other_at, $now)
{
    $status = (string) ($conversation['status'] ?? 'open');
    $first = (int) ($conversation['first_reply_at'] ?? 0);
    $written = (int) ($item['created_at'] ?? 0);
    $last_word = ((int) ($conversation['last_in_at'] ?? 0) <= $written);

    $opens = ((int) ($item['message_id'] ?? 0) > 0) && ((int) $item['message_id'] === (int) ($conversation['message_id'] ?? 0));

    if (!$opens && (($first === 0) || ($first === $written))) {
        $first = ((int) $first_other_at > 0) ? min((int) $first_other_at, (int) $now) : (int) $now;
    }

    return array(
        'status'         => ($last_word && ($status === 'open')) ? 'waiting' : $status,
        'first_reply_at' => $first,
        'last_out_at'    => $last_word ? max((int) $conversation['last_out_at'], (int) $now) : (int) $conversation['last_out_at'],
    );
}

/**
 * Writes ws_mail_answer_leaves_fields() on the answer's conversation.
 *
 * @param array $item ws_mail_items row
 * @param int   $now
 * @return void
 */
function ws_mail_answer_leaves($item, $now)
{
    $conversation = ws_mail_answer_conversation($item);

    if (!$conversation) {
        return;
    }

    $fields = ws_mail_answer_leaves_fields($conversation, $item, ws_mail_first_other_answer($conversation, (int) $item['id']), (int) $now);

    db("UPDATE ws_mail_conversations SET status = '" . e($fields['status']) . "', first_reply_at = '" . (int) $fields['first_reply_at'] . "',
            last_out_at = '" . (int) $fields['last_out_at'] . "', updated_at = '" . (int) $now . "'
        WHERE id = '" . (int) $conversation['id'] . "'");
    ws_message_touch((int) $conversation['message_id']);
}

/**
 * Turns a waiting mail back into its draft (mail_drafts.php), for Undo and
 * for the job's held mail: claimed later to draft in one UPDATE, so Undo,
 * Send now and the job never both win; message id, threading and send time
 * cleared; its messages in the channel (the card or the answer, its files,
 * a forward's line) deleted; a new mail's conversation gone when nothing
 * else is in it, an answer's taking back what the answer changed.
 *
 * Undo's form still holds its files and gives them back, so the files
 * stored in the channel are removed. With $keep_files nothing holds them:
 * they stay, named in draft_files, and the deleted file lines keep their
 * file (ws_mail_send_file_reach() reaches a draft's own).
 *
 * @param array $item       ws_mail_items row, waiting
 * @param bool  $keep_files
 * @return array ok, channel_id (the conversation's, 0 for none)
 */
function ws_mail_later_to_draft($item, $keep_files)
{
    $conversation = db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $item['conversation_id'] . "'");
    $first = is_array($conversation) && ((int) $conversation['message_id'] === (int) $item['message_id']);
    $now = time();
    $messages = (array) db_items("SELECT id, parent_id, file_id FROM ws_messages
        WHERE sender_kind = 'mail' AND sender_id = '" . (int) $item['id'] . "' AND deleted_at = 0");
    $file_ids = array();

    foreach ($messages as $message) {
        if ((int) $message['file_id'] > 0) {
            $file_ids[] = (int) $message['file_id'];
        }
    }

    $files = ($keep_files && $file_ids && ws_mail_draft_files_ready()) ? ", draft_files = '" . e(implode(',', $file_ids)) . "'" : '';

    // Claimed first, as Send now and the job claim it: one of them wins.
    db("UPDATE ws_mail_items SET send_state = '" . WS_MAIL_DRAFT_STATE . "', send_at = 0, message_id = 0, rfc_message_id = '',
            rfc_message_hash = '" . e(ws_mail_draft_hash()) . "', in_reply_to = '', reference_ids = '', refused_files = '',
            subject = '" . e(ws_mail_undo_subject((string) $item['subject'], (int) $item['conversation_id'])) . "',
            conversation_id = '" . ($first ? 0 : (int) $item['conversation_id']) . "', created_at = '" . $now . "'" . $files . "
        WHERE id = '" . (int) $item['id'] . "' AND send_state = '" . WS_MAIL_LATER_STATE . "'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return array('ok' => false, 'channel_id' => 0);
    }

    foreach ($messages as $message) {
        db("UPDATE ws_messages SET body = ''" . ($keep_files ? '' : ", file_id = 0, file_name = ''") . ", deleted_at = '" . $now . "' WHERE id = '" . (int) $message['id'] . "'");

        if (!$keep_files && ((int) $message['file_id'] > 0)) {
            ws_upload_discard((int) $message['file_id']);
        }

        ws_message_touch((int) $message['id']);

        if ((int) $message['parent_id'] > 0) {
            ws_message_touch((int) $message['parent_id']);
        }
    }

    if (is_array($conversation)) {
        ws_mail_undo_conversation($conversation, $item, $first, $now);
    }

    return array('ok' => true, 'channel_id' => (int) ($conversation['channel_id'] ?? 0));
}
