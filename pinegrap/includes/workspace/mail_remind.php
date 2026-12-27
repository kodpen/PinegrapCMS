<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: Remind me later, and Remind me if no answer comes, on an e-mail
 * conversation. Whoever reads a
 * conversation on the E-mails screen may set it aside until a time (in an
 * hour, tomorrow morning, next week or a chosen time, in their own time
 * zone). Until then it leaves that person's list and unread count; nobody
 * else's changes. At the time, or at once when a new mail arrives in it,
 * it comes back unread with an inbox line (mail_remind) until the person
 * reads it. One row per person and conversation in ws_mail_reminders,
 * kind 'later'; the general job's reminder run wakes it.
 *
 * Remind me if no answer comes, on Reply by e-mail and New e-mail: in 1, 3
 * or 7 days from the mail's sending, kind 'no_answer'. With no incoming mail
 * by then the writer gets an inbox line (mail_no_answer) and their row and
 * pane say "No answer yet" until an answer comes; an incoming mail in the
 * conversation removes the reminder, waiting or not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/** The kind of a reminder set with Remind me if no answer comes. */
define('WS_MAIL_REMIND_NO_ANSWER', 'no_answer');

/** The hour "Tomorrow morning" and "Next week" remind at, in the person's zone. */
define('WS_MAIL_REMIND_MORNING', 9);

/** How many reminders one run of the job wakes. */
define('WS_MAIL_REMIND_BATCH', 50);

/**
 * The moment a choice names, in the person's time zone. Pure.
 *
 * hour: an hour from now; morning: tomorrow at 09:00; week: Monday of the
 * next week at 09:00; at: the typed time (the form's datetime-local value),
 * read as Send later reads it (ws_mail_later_parse()): at least 5 minutes
 * ahead, at most 60 days, an hour the zone skips refused.
 *
 * @param string $choice   hour | morning | week | at
 * @param mixed  $value    the typed time, for at
 * @param string $timezone an identifier; '' or an unknown one reads as UTC
 * @param int    $now
 * @return array ok, error (choice | missing | format | past | too_far), at
 */
function ws_mail_remind_time($choice, $value, $timezone, $now)
{
    $now = (int) $now;

    try {
        $zone = new DateTimeZone(($timezone !== '') ? $timezone : 'UTC');
    } catch (Exception $e) {
        $zone = new DateTimeZone('UTC');
    }

    $morning = function ($days) use ($zone, $now) {
        $day = new DateTime('@' . $now);
        $day->setTimezone($zone);
        $day->modify('+' . (int) $days . ' day');
        $day->setTime(WS_MAIL_REMIND_MORNING, 0, 0);

        return $day->getTimestamp();
    };

    switch ((string) $choice) {
        case 'hour':
            return array('ok' => true, 'error' => '', 'at' => $now + 3600);

        case 'morning':
            return array('ok' => true, 'error' => '', 'at' => $morning(1));

        case 'week':
            // ISO day: Monday 1 ... Sunday 7; the next week's Monday is 8 - day ahead.
            $today = new DateTime('@' . $now);
            $today->setTimezone($zone);

            return array('ok' => true, 'error' => '', 'at' => $morning(8 - (int) $today->format('N')));

        case 'at':
            // The same limits as Send later's: 5 minutes to 60 days ahead.
            return ws_mail_later_parse($value, $timezone, $now);
    }

    return array('ok' => false, 'error' => 'choice', 'at' => 0);
}

/**
 * What a refused reminder time is told.
 *
 * @param string $error ws_mail_remind_time() error
 * @return string
 */
function ws_mail_remind_error_text($error)
{
    $texts = array(
        'missing' => lang('Choose when you are reminded.'),
        'too_far' => lang(array('string' => 'A reminder can be at most {var:1} days away.', 'vars' => WS_MAIL_LATER_MAX_DAYS)),
    );

    return $texts[$error] ?? ws_mail_later_error_text($error);
}

/**
 * The person's time zone, else the site's.
 *
 * @return string
 */
function ws_mail_remind_zone()
{
    return (defined('USER_TIMEZONE') && (USER_TIMEZONE !== '')) ? USER_TIMEZONE : (string) date_default_timezone_get();
}

/**
 * Which of some conversations came back from a reminder for the person
 * and are not read since.
 *
 * @param int   $user_id
 * @param int[] $conversation_ids
 * @return array conversation id => true
 */
function ws_mail_remind_woken_ids($user_id, $conversation_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $conversation_ids)));

    if (!$ids || !ws_mail_remind_ready()) {
        return array();
    }

    return array_fill_keys(array_map('intval', (array) db_values("SELECT conversation_id FROM ws_mail_reminders
        WHERE user_id = '" . (int) $user_id . "' AND kind = '" . WS_MAIL_REMIND_LATER . "' AND woken_at > 0
        AND conversation_id IN (" . implode(',', $ids) . ")")), true);
}

/**
 * The person's reminder waiting on a conversation.
 *
 * @param int $user_id
 * @param int $conversation_id
 * @return array|null ws_mail_reminders row
 */
function ws_mail_remind_waiting($user_id, $conversation_id)
{
    if (!ws_mail_remind_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_mail_reminders WHERE conversation_id = '" . (int) $conversation_id . "'
        AND user_id = '" . (int) $user_id . "' AND kind = '" . WS_MAIL_REMIND_LATER . "' AND woken_at = 0");

    return is_array($row) ? $row : null;
}

/**
 * A moment written as the form's datetime-local value in a time zone, so an
 * API caller's moment meets the limits ws_mail_remind_time() keeps for a
 * typed one; seconds are dropped. Pure.
 *
 * @param int    $at       a Unix time
 * @param string $timezone an identifier; '' or an unknown one reads as UTC
 * @return string Y-m-d\TH:i
 */
function ws_mail_remind_local($at, $timezone)
{
    try {
        $zone = new DateTimeZone(($timezone !== '') ? $timezone : 'UTC');
    } catch (Exception $e) {
        $zone = new DateTimeZone('UTC');
    }

    $time = new DateTime('@' . (int) $at);
    $time->setTimezone($zone);

    return $time->format('Y-m-d\TH:i');
}

/**
 * Checks Remind me later, or Cancel reminder: a team member who may read
 * the conversation's channel, and a time the choice names in the person's
 * zone. Shared by the panel and the API, so a dry run meets every refusal.
 *
 * @param array  $viewer
 * @param int    $conversation_id
 * @param string $choice   hour | morning | week | at | cancel
 * @param mixed  $value    the typed time, for at
 * @param string $timezone the person's zone
 * @param int    $now
 * @return array ok, error (ready | access | the time's error), text, at
 *               (0 for a cancel), conversation_id, last_id
 */
function ws_mail_remind_check($viewer, $conversation_id, $choice, $value, $timezone, $now)
{
    $fail = function ($error, $text) {
        return array('ok' => false, 'error' => $error, 'text' => $text, 'at' => 0, 'conversation_id' => 0, 'last_id' => 0);
    };

    if (!ws_mail_remind_ready()) {
        return $fail('ready', lang('The database has not been upgraded yet.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_pane.php');

    $pane = !empty($viewer['member']) ? ws_mail_pane($viewer, (int) $conversation_id) : null;

    if (!$pane) {
        return $fail('access', lang('This conversation cannot be opened.'));
    }

    $at = 0;

    if ((string) $choice !== 'cancel') {
        $time = ws_mail_remind_time($choice, $value, (string) $timezone, $now);

        if (!$time['ok']) {
            return $fail($time['error'], ws_mail_remind_error_text($time['error']));
        }

        $at = (int) $time['at'];
    }

    return array('ok' => true, 'error' => '', 'text' => '', 'at' => $at, 'conversation_id' => (int) $pane['conversation']['id'], 'last_id' => (int) $pane['last_id']);
}

/**
 * Keeps what ws_mail_remind_check() passed: the person's reminder at its
 * time, or none after a cancel.
 *
 * @param int   $user_id
 * @param array $checked ws_mail_remind_check()'s, ok
 * @param int   $now
 */
function ws_mail_remind_write($user_id, $checked, $now)
{
    $conversation_id = (int) $checked['conversation_id'];
    $user_id = (int) $user_id;

    if ((int) $checked['at'] <= 0) {
        db("DELETE FROM ws_mail_reminders WHERE conversation_id = '" . $conversation_id . "' AND user_id = '" . $user_id . "'
            AND kind = '" . WS_MAIL_REMIND_LATER . "'");

        return;
    }

    // A second choice moves the time; one that came back waits again.
    db("INSERT INTO ws_mail_reminders (conversation_id, user_id, kind, item_id, due_at, woken_at, created_at)
        VALUES ('" . $conversation_id . "', '" . $user_id . "', '" . WS_MAIL_REMIND_LATER . "', '" . (int) $checked['last_id'] . "',
            '" . (int) $checked['at'] . "', 0, '" . (int) $now . "')
        ON DUPLICATE KEY UPDATE item_id = VALUES(item_id), due_at = VALUES(due_at), woken_at = 0, created_at = VALUES(created_at)");
}

/**
 * Remind me later, or Cancel reminder, from the reading pane: for any team
 * member who may read the conversation's channel.
 *
 * @param array  $viewer
 * @param int    $conversation_id
 * @param string $choice hour | morning | week | at | cancel
 * @param mixed  $value  the typed time, for at
 * @param int    $now
 * @return array ok, error, at (0 after a cancel)
 */
function ws_mail_remind_set($viewer, $conversation_id, $choice, $value, $now)
{
    $checked = ws_mail_remind_check($viewer, $conversation_id, $choice, $value, ws_mail_remind_zone(), $now);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['text'], 'at' => 0);
    }

    ws_mail_remind_write((int) $viewer['id'], $checked, $now);

    return array('ok' => true, 'error' => '', 'at' => (int) $checked['at']);
}

/**
 * Brings one reminder back: claimed first (woken_at set where it is 0), so
 * two runs, or the job and a new mail, never tell twice; then the inbox
 * line, while the person may still read the conversation's channel.
 *
 * @param array $row ws_mail_reminders row
 * @param int   $now
 * @return bool whether the person was told
 */
function ws_mail_remind_wake($row, $now)
{
    db("UPDATE ws_mail_reminders SET woken_at = '" . max(1, (int) $now) . "' WHERE id = '" . (int) $row['id'] . "' AND woken_at = 0");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    $conversation = db_item("SELECT id, channel_id, message_id FROM ws_mail_conversations WHERE id = '" . (int) $row['conversation_id'] . "'");
    $channel = $conversation ? ws_channel((int) $conversation['channel_id']) : null;
    $user = function_exists('pg_load_user_row') ? pg_load_user_row((int) $row['user_id']) : null;
    $viewer = is_array($user) ? ws_viewer($user) : null;

    $no_answer = ((string) $row['kind'] === WS_MAIL_REMIND_NO_ANSWER);
    // The mail it waits on an answer to was undone into a draft, cancelled,
    // or its row is gone (the undone draft deleted or sent again as a new item).
    $item = $no_answer ? db_item("SELECT send_state FROM ws_mail_items
        WHERE id = '" . (int) $row['item_id'] . "' AND direction = 'out'") : null;
    $left = !$no_answer || ws_mail_no_answer_left($item ? (string) $item['send_state'] : null);

    // Gone, or no longer the person's to read: the row goes with nothing told.
    if (!$left || !$channel || !$viewer || empty($viewer['member']) || !ws_can_read_channel($viewer, $channel)) {
        db("DELETE FROM ws_mail_reminders WHERE id = '" . (int) $row['id'] . "'");

        return false;
    }

    ws_notify((int) $row['user_id'], $no_answer ? 'mail_no_answer' : 'mail_remind', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $conversation['message_id'], 'actor_id' => 0, 'batch' => true));

    return true;
}

/**
 * Whether a reminder's time has come (the job's first look, one read by
 * idx_due). Callable before the Workspace loads.
 *
 * @return bool
 */
function ws_mail_reminders_waiting()
{
    return ws_mail_remind_ready() && (bool) db_value("SELECT id FROM ws_mail_reminders
        WHERE woken_at = 0 AND due_at <= '" . time() . "' LIMIT 1");
}

/**
 * The general job's part (ws_task_reminders_run()): the reminders whose
 * time has come, oldest first.
 *
 * @param int $limit
 * @return int how many people were told
 */
function ws_mail_reminders_run($limit = WS_MAIL_REMIND_BATCH)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_pane.php');

    if (!ws_mail_remind_ready()) {
        return 0;
    }

    $now = time();
    $told = 0;

    foreach ((array) db_items("SELECT * FROM ws_mail_reminders WHERE woken_at = 0 AND due_at <= '" . $now . "'
        ORDER BY due_at, id LIMIT " . max(1, (int) $limit)) as $row) {
        $told += ws_mail_remind_wake($row, $now) ? 1 : 0;
    }

    if (($told > 0) && function_exists('ws_push_batch_done')) {
        ws_push_batch_done(true);
    }

    return $told;
}

/**
 * A new mail arrived in a conversation (ws_mail_ingest()): every Remind me
 * later still waiting on it comes back at once, and Remind me if no answer
 * comes on it goes (ws_mail_no_answer_over_sql()).
 *
 * @param int $conversation_id
 * @param int $now
 * @return int how many people were told
 */
function ws_mail_remind_new_mail($conversation_id, $now)
{
    if (((int) $conversation_id <= 0) || !ws_mail_remind_ready()) {
        return 0;
    }

    // An answer came: nobody waits on one any more, whether told or not.
    db("DELETE FROM ws_mail_reminders WHERE " . ws_mail_no_answer_over_sql($conversation_id, function_exists('ws_mail_later_ready') && ws_mail_later_ready()));

    $told = 0;

    foreach ((array) db_items("SELECT * FROM ws_mail_reminders WHERE conversation_id = '" . (int) $conversation_id . "'
        AND kind = '" . WS_MAIL_REMIND_LATER . "' AND woken_at = 0 LIMIT 100") as $row) {
        $told += ws_mail_remind_wake($row, $now) ? 1 : 0;
    }

    if (($told > 0) && function_exists('ws_push_batch_done')) {
        ws_push_batch_done(true);
    }

    return $told;
}

/**
 * Which Remind me if no answer comes a new mail of the customer ends: every
 * one of the conversation but that of a mail still waiting for its Send
 * later time, which this mail cannot answer. Pure.
 *
 * @param int  $conversation_id
 * @param bool $later           ws_mail_later_ready()
 * @return string SQL
 */
function ws_mail_no_answer_over_sql($conversation_id, $later)
{
    $of = "conversation_id = '" . (int) $conversation_id . "'";

    return $of . " AND kind = '" . WS_MAIL_REMIND_NO_ANSWER . "'"
        . ($later ? " AND item_id NOT IN (SELECT id FROM ws_mail_items WHERE " . $of . " AND send_state = '" . WS_MAIL_LATER_STATE . "')" : '');
}

/**
 * The days Remind me if no answer comes offers: 0 for no reminder and
 * anything else. Pure.
 *
 * @param mixed $value the form's choice
 * @return int 0, 1, 3 or 7
 */
function ws_mail_no_answer_days($value)
{
    $days = is_scalar($value) ? (int) $value : 0;

    return in_array($days, array(1, 3, 7), true) ? $days : 0;
}

/**
 * When a no-answer reminder is due: the days counted from the mail's
 * sending, which for a mail sent later (or waiting for Undo) is its send
 * time. Pure.
 *
 * @param int $days    ws_mail_no_answer_days()
 * @param int $send_at the item's send_at, 0 for at once
 * @param int $now
 * @return int
 */
function ws_mail_no_answer_due($days, $send_at, $now)
{
    return max((int) $now, (int) $send_at) + ((int) $days * 86400);
}

/**
 * A no-answer reminder's due time once its mail, set to leave later, is
 * sent now: the days counted from now instead of from the time it was set
 * to leave. A time already passed changes nothing. Pure.
 *
 * @param int $due     the reminder's due_at
 * @param int $send_at the time the mail was set to leave
 * @param int $now
 * @return int
 */
function ws_mail_no_answer_due_now($due, $send_at, $now)
{
    return (int) $due - max(0, (int) $send_at - (int) $now);
}

/**
 * Send now on a mail set for later: the no-answer reminders waiting on it
 * count from now (ws_mail_no_answer_due_now()).
 *
 * @param array $item ws_mail_items row as it waited, with send_at
 * @param int   $now
 * @return void
 */
function ws_mail_no_answer_sent_now($item, $now)
{
    $send_at = (int) ($item['send_at'] ?? 0);

    if (($send_at <= (int) $now) || !ws_mail_remind_ready()) {
        return;
    }

    foreach ((array) db_items("SELECT id, due_at FROM ws_mail_reminders WHERE item_id = '" . (int) $item['id'] . "'
        AND kind = '" . WS_MAIL_REMIND_NO_ANSWER . "' AND woken_at = 0") as $row) {
        db("UPDATE ws_mail_reminders SET due_at = '" . ws_mail_no_answer_due_now((int) $row['due_at'], $send_at, (int) $now) . "'
            WHERE id = '" . (int) $row['id'] . "' AND woken_at = 0");
    }
}

/**
 * Whether the mail a no-answer reminder waits on still left or is leaving:
 * one undone into a draft, cancelled before its time, or whose row is gone
 * (null: the undone draft was deleted or sent again) is not. '' is a mail
 * written before the send state was kept. Pure.
 *
 * @param string|null $state ws_mail_items.send_state, null for no row
 * @return bool
 */
function ws_mail_no_answer_left($state)
{
    if ($state === null) {
        return false;
    }

    return in_array((string) $state, array('', 'sent', 'queued', 'later', 'external'), true);
}

/**
 * Remind me if no answer comes, after a mail was written from the panel's
 * Reply by e-mail or New e-mail (ws_mail_send()'s result): one reminder per
 * writer and conversation; a later mail with the choice moves it.
 *
 * @param array $viewer
 * @param array $result ws_mail_send()'s, ok
 * @param mixed $days   the form's remind_days
 * @param int   $now
 * @return int the due time, 0 when none was set
 */
function ws_mail_no_answer_set($viewer, $result, $days, $now)
{
    $days = ws_mail_no_answer_days($days);
    $item_id = (int) ($result['item_id'] ?? 0);
    $conversation_id = (int) ($result['conversation_id'] ?? 0);

    if (($days === 0) || ($item_id <= 0) || ($conversation_id <= 0) || empty($viewer['member']) || !ws_mail_remind_ready()) {
        return 0;
    }

    $send_at = function_exists('ws_mail_later_ready') && ws_mail_later_ready()
        ? (int) db_value("SELECT send_at FROM ws_mail_items WHERE id = '" . $item_id . "'") : 0;
    $due = ws_mail_no_answer_due($days, $send_at, $now);

    db("INSERT INTO ws_mail_reminders (conversation_id, user_id, kind, item_id, due_at, woken_at, created_at)
        VALUES ('" . $conversation_id . "', '" . (int) $viewer['id'] . "', '" . WS_MAIL_REMIND_NO_ANSWER . "', '" . $item_id . "',
            '" . $due . "', 0, '" . (int) $now . "')
        ON DUPLICATE KEY UPDATE item_id = VALUES(item_id), due_at = VALUES(due_at), woken_at = 0, created_at = VALUES(created_at)");

    return $due;
}

/**
 * Which of some conversations the person was told have no answer yet (the
 * reminder came due and no mail came since).
 *
 * @param int   $user_id
 * @param int[] $conversation_ids
 * @return array conversation id => true
 */
function ws_mail_no_answer_ids($user_id, $conversation_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $conversation_ids)));

    if (!$ids || !ws_mail_remind_ready()) {
        return array();
    }

    return array_fill_keys(array_map('intval', (array) db_values("SELECT conversation_id FROM ws_mail_reminders
        WHERE user_id = '" . (int) $user_id . "' AND kind = '" . WS_MAIL_REMIND_NO_ANSWER . "' AND woken_at > 0
        AND conversation_id IN (" . implode(',', $ids) . ")")), true);
}

/**
 * "No answer yet" on the writer's list row and in the pane. Pure but for
 * the words.
 *
 * @return string HTML
 */
function ws_mail_no_answer_badge_html()
{
    return '<span class="badge theme-warning"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>' . h(lang('No answer yet')) . '</span>';
}

/**
 * How a reminder line names its conversation: an e-mail by its subject
 * ("(no subject)" without one), the customer under it; a WhatsApp or SMS
 * conversation, which has no subject, by the customer's name with the
 * number under it, or by the number alone. Pure but for the words.
 *
 * @param array|null $conversation ws_mail_conversations row, null when gone
 * @return array subject (after "Reminder: "), body
 */
function ws_mail_remind_line($conversation)
{
    $conversation = is_array($conversation) ? $conversation : array();
    $subject = trim((string) ($conversation['subject'] ?? ''));
    $name = trim((string) ($conversation['customer_name'] ?? ''));
    $email = (string) ($conversation['customer_email'] ?? '');
    $number = ((string) ($conversation['customer_phone'] ?? '') !== '') ? '+' . (string) $conversation['customer_phone'] : '';

    if (($subject === '') && ($email === '') && ($number !== '')) {
        return ($name !== '') ? array('subject' => $name, 'body' => $number) : array('subject' => $number, 'body' => '');
    }

    return array(
        'subject' => ($subject !== '') ? $subject : lang('(no subject)'),
        'body'    => ($name !== '') ? $name : $email,
    );
}

/**
 * What a reminder line says (ws_inbox_describe()): "Reminder: subject", or
 * "No answer yet: subject" for mail_no_answer, opening the conversation on
 * the E-mails screen.
 *
 * @param array  $row  ws_inbox row
 * @param string $base the panel's address, ending in /
 * @return array title, body, url, icon
 */
function ws_mail_remind_describe($row, $base)
{
    // Every column: customer_phone is there only from step 11.0.199 on.
    $conversation = ((int) $row['message_id'] > 0) ? ws_row_ahead('mail_card', $row['message_id']) : null;
    $conversation = ($conversation === false)
        ? db_item("SELECT * FROM ws_mail_conversations WHERE message_id = '" . (int) $row['message_id'] . "' LIMIT 1")
        : $conversation;
    $conversation = is_array($conversation) && $conversation ? $conversation : null;
    $line = ws_mail_remind_line($conversation);
    $subject = $line['subject'];

    return array(
        'title' => ((string) ($row['kind'] ?? '') === 'mail_no_answer')
            ? lang(array('string' => 'No answer yet: {var:1}', 'vars' => $subject))
            : lang(array('string' => 'Reminder: {var:1}', 'vars' => $subject)),
        'body'  => $line['body'],
        'url'   => $base . 'messages_mail.php' . (is_array($conversation) ? '?conversation=' . (int) $conversation['id'] : ''),
        'icon'  => ((string) ($row['kind'] ?? '') === 'mail_no_answer') ? 'bi-hourglass-split' : 'bi-alarm',
    );
}

/**
 * A reminder's time, short enough for a pane tool: day and month with the
 * hour in the person's zone, the year only when it is not this year, no
 * zone. The month is the English short name, translated by the caller.
 * Pure.
 *
 * @param int    $at
 * @param int    $now
 * @param string $timezone  an identifier; '' or an unknown one reads as UTC
 * @param bool   $month_first DATE_FORMAT month_day
 * @param bool   $twelve      TIME_FORMAT twelve_hours
 * @return string
 */
function ws_mail_remind_short_time($at, $now, $timezone, $month_first, $twelve)
{
    try {
        $zone = new DateTimeZone(($timezone !== '') ? $timezone : 'UTC');
    } catch (Exception $e) {
        $zone = new DateTimeZone('UTC');
    }

    $time = new DateTime('@' . (int) $at);
    $time->setTimezone($zone);
    $today = new DateTime('@' . (int) $now);
    $today->setTimezone($zone);

    $year = ($time->format('Y') !== $today->format('Y')) ? ' Y' : '';

    return $time->format(($month_first ? 'M j' : 'j M') . $year . ' ' . ($twelve ? 'g:i A' : 'H:i'));
}

/**
 * ws_mail_remind_short_time() for the person, its month in their language.
 *
 * @param int $at
 * @return string
 */
function ws_mail_remind_short_text($at)
{
    $text = ws_mail_remind_short_time($at, time(), ws_mail_remind_zone(),
        defined('DATE_FORMAT') && (DATE_FORMAT === 'month_day'), defined('TIME_FORMAT') && (TIME_FORMAT === 'twelve_hours'));

    // strtr(): one pass, so a translated name is never translated again.
    return strtr($text, pg_short_month_names());
}

/**
 * Remind me later as the pane's script draws it: offered to a team member,
 * with the waiting reminder's time when one is set. Pure but for the words.
 *
 * @param bool       $member  the reader is a team member
 * @param bool       $ready   ws_mail_remind_ready()
 * @param array|null $waiting ws_mail_remind_waiting()
 * @return array|null on, at, short (the button's label), text (its title
 *                    and accessible name); null when it is not offered
 */
function ws_mail_remind_tool($member, $ready, $waiting)
{
    if (!$member || !$ready) {
        return null;
    }

    $at = is_array($waiting) ? (int) $waiting['due_at'] : 0;

    return array(
        'on'   => $at > 0,
        'at'   => $at,
        'short' => ($at > 0) ? ws_mail_remind_short_text($at) : '',
        'text' => ($at > 0) ? lang(array('string' => 'Reminds you at {var:1}', 'vars' => ws_mail_later_time_text($at))) : '',
    );
}

/**
 * The words of Remind me later (assets/js/workspace_mail.js).
 *
 * @return array key => text
 */
function ws_mail_remind_js_strings()
{
    return array(
        'mail_remind'         => lang('Remind me later'),
        'mail_remind_hour'    => lang('In an hour'),
        'mail_remind_morning' => lang('Tomorrow morning'),
        'mail_remind_week'    => lang('Next week'),
        'mail_remind_at'      => lang('Choose a time'),
        'mail_remind_when'    => lang('Remind me at'),
        'mail_remind_hint'    => lang('In your own time zone. The conversation leaves your list until then, or until a new e-mail arrives in it.'),
        'mail_remind_save'    => lang('Set reminder'),
        'mail_remind_cancel'  => lang('Cancel reminder'),
        'mail_remind_set'     => lang('The conversation comes back at the chosen time.'),
        'mail_remind_off'     => lang('The reminder was cancelled.'),
        'mail_no_answer'      => lang('Remind me if no answer comes'),
        'mail_no_answer_none' => lang('No'),
        'mail_no_answer_1'    => lang('In 1 day'),
        'mail_no_answer_3'    => lang('In 3 days'),
        'mail_no_answer_7'    => lang('In 7 days'),
    );
}
