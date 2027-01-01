<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a person is told: a mention, a task handed to them, a task
 * of theirs finished, a note written on it, its reminder or its passing its
 * due time, an invitation to a channel.
 *
 * Kept in the module's own inbox (ws_inbox), one row per person, rather than
 * in the panel's notification table: that table holds things everyone of a
 * role may see and decides per reader, while "Ayşe mentioned you" belongs to
 * one person only. The inbox is the badge on the menu item, the list on the
 * workspace screen, and - through the panel's push queue - the banner on a
 * phone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The functions the panel's frame calls live in frame.php, loaded on every
// panel page without the rest of the module.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/**
 * Tells one person about one thing.
 *
 * A mention waits the chat's delay before it wakes a device: somebody reading
 * the channel as the message arrives reads the mention too, the inbox row is
 * marked read by that, and the queued banner is dropped unsent.
 *
 * @param int    $user_id
 * @param string $kind     mention | assigned | completed | invited | note | note_shared | note_updated | note_answer
 *                         | removed (somebody else removed one from a channel: channels.php)
 *                         | owner (a channel passed to one when its owner went out: channels.php)
 *                         | unblocked (a task waited for is done: task_links.php)
 *                         | agent_answer (an MCP agent answered what one asked it: mcp_agent.php)
 *                         | approval_requested | approval_decided | approval_reminder | ack_reminder
 *                         | assist_decide (an assistant's job waits for one its box names to
 *                           decide: assist_deciders_told.php)
 *                         | approval_answered (somebody outside the team answered: approval_guests.php)
 *                         | task_note (a note on a task one is on: task_work.php)
 *                         | task_taken (somebody took over a task of one's: task_taken.php)
 *                         | work_handed (the work of a person was handed over: work_handed.php)
 *                         | task_reminder | task_overdue | meeting_soon (reminders.php)
 *                         | plan_reminder (personal_plans.php)
 *                         | timer_kept (a timer of one's was left running and its time is kept
 *                           as not billable: task_time.php)
 *                         | calendar_refused (a task moved in one's own calendar could not
 *                           be moved and was written back: calendar_sync.php)
 *                         | flow_finished (a run of one's flow ended: flow_runs.php)
 *                         | flow_shared (a flow was shared with one: flow_shares.php)
 *                         | flows_stopped (a deleted account's flows and scheduled messages
 *                           were closed: gone_flows.php)
 *                         | flow_taken_over (a flow shared with one got a new owner: flow_takeover.php)
 *                         | wtable_shared (a workflow table was shared with one: wtable_shares.php)
 *                         | wtable_taken (one is a table's new owner: wtable_takeover.php)
 *                         | note_group_shared, note_group_added (note_group_shares.php)
 *                         | mail_assigned | mail_customer (an e-mail conversation given to one, its
 *                           customer writing again on one held: mail_status.php, mail.php)
 *                         | mail_unheld (a customer wrote in a conversation nobody holds:
 *                           mail_notice.php)
 *                         | stand_in_named, stand_in_moved, stand_in_released (one stands in
 *                           for somebody who is away: mail_away.php)
 *                         | mail_unsent (an e-mail one wrote could not be sent, or did not reach
 *                           all of its recipients: mail_send.php, mail_missed.php)
 *                         | mail_held (an e-mail waiting for its time was not sent because its
 *                           writer may no longer answer there; back in Drafts: mail_later.php)
 *                         | mail_remind (a conversation set aside with Remind me later came
 *                           back: mail_remind.php)
 *                         | mail_no_answer (no answer came in time to a mail one wrote with
 *                           Remind me if no answer comes: mail_remind.php)
 *                         | mail_app_limit (an application key one owns reached its daily
 *                           limit of e-mails sent by itself: api_mail.php)
 *                         | canvas_edited (an agent edited one's canvas: canvas_edit.php)
 *                         | question_asked (an application asks one with a checklist
 *                           or a poll: interact.php)
 *                         | call (a call rings one in a conversation of two, or one
 *                           started in a group of one's: call_notice.php)
 *                         | leave_entered, leave_changed, leave_removed (a leave on the plan, by
 *                           somebody else than the one told: leave_told.php)
 * @param array  $data     channel_id, message_id, task_id, note_id, event_id, actor_id; quiet: no device banner;
 *                         batch: the device is queued but not woken here - the caller
 *                         tells many people in a row and calls ws_push_batch_done();
 *                         separate: always a row of its own, never folded into an
 *                         unread row of the same kind and ids (a run of a flow that
 *                         ended, a flow shared, whose ids are all 0: flow_runs.php,
 *                         flow_shares.php);
 *                         chat_wait: the device waits the chat's minute while one has the
 *                         Workspace open, as for a mention (a group's call)
 * @return int the inbox row
 */
function ws_notify($user_id, $kind, $data)
{
    $user_id = (int) $user_id;

    if ($user_id <= 0) {
        return 0;
    }

    $channel_id = (int) ($data['channel_id'] ?? 0);
    $message_id = (int) ($data['message_id'] ?? 0);
    $task_id = (int) ($data['task_id'] ?? 0);

    // A note handed over is named by the copy it became (4.110).
    $note_id = (function_exists('ws_notes_inbox_ready') && ws_notes_inbox_ready()) ? (int) ($data['note_id'] ?? 0) : 0;

    // A plan item, by its own id (2026.4.10, 10.86).
    $event_id = (function_exists('ws_meetings_ready') && ws_meetings_ready()) ? (int) ($data['event_id'] ?? 0) : 0;

    // A person's own plan, by its id (2026.11.0, 11.0.201).
    $plan_id = (function_exists('ws_personal_plans_ready') && ws_personal_plans_ready()) ? (int) ($data['plan_id'] ?? 0) : 0;

    // The same thing twice is one row: an edit that mentions somebody again,
    // a task given to somebody who already had it.
    $existing = empty($data['separate']) ? (int) db_value("SELECT id FROM ws_inbox
        WHERE user_id = '" . $user_id . "' AND kind = '" . e($kind) . "' AND read_at = 0
        AND channel_id = '" . $channel_id . "' AND message_id = '" . $message_id . "' AND task_id = '" . $task_id . "'"
        . (($note_id > 0) ? " AND note_id = '" . $note_id . "'" : '')
        . (($event_id > 0) ? " AND event_id = '" . $event_id . "'" : '')
        . (($plan_id > 0) ? " AND plan_id = '" . $plan_id . "'" : '') . "
        LIMIT 1") : 0;

    // A task's time that came again is news, whether the first was read or not.
    if (($existing > 0) && ws_notice_replaces_unread($kind)) {
        ws_inbox_delete("id = '" . $existing . "'");
        $existing = 0;
    }

    // What a guest writes is one line until the room is read, and what a
    // customer writes in a conversation nobody holds one until it is read or
    // taken. An hour after its notice it is sent again: they still wait, and
    // nobody has looked.
    if (($existing > 0) && in_array($kind, array('guest_message', 'mail_unheld'), true)) {
        include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

        if (!ws_inbox_send_again($user_id, $existing, empty($data['quiet']), null, pg_notice_again_before(time()), !empty($data['batch']))) {
            if ((int) db_value("SELECT read_at FROM ws_inbox WHERE id = '" . $existing . "'") > 0) {
                // Read between the two looks: a new line, as after any reading.
                $existing = 0;
            } elseif ($kind === 'mail_unheld') {
                // Inside the hour the line rises in the bell and wakes nobody:
                // its created_at stays the moment the devices were woken.
                ws_bell_renew($user_id, $existing);
            }
        }
    }

    if ($existing > 0) {
        return $existing;
    }

    db("INSERT INTO ws_inbox (user_id, kind, channel_id, message_id, task_id, " . (($note_id > 0) ? 'note_id, ' : '') . (($event_id > 0) ? 'event_id, ' : '') . (($plan_id > 0) ? 'plan_id, ' : '') . "actor_id, created_at)
        VALUES ('" . $user_id . "', '" . e($kind) . "', '" . $channel_id . "', '" . $message_id . "', '" . $task_id . "',
            " . (($note_id > 0) ? "'" . $note_id . "', " : '') . (($event_id > 0) ? "'" . $event_id . "', " : '') . (($plan_id > 0) ? "'" . $plan_id . "', " : '') . "'" . (int) ($data['actor_id'] ?? 0) . "', '" . time() . "')");

    $inbox_id = (int) mysqli_insert_id(db::$con);

    // The same thing in the person's bell, addressed to them alone (4.83).
    if ($inbox_id > 0) {
        ws_bell_add($user_id, $inbox_id);
    }

    if (($inbox_id > 0) && empty($data['quiet'])) {
        include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

        if (function_exists('pg_push_enqueue')) {
            // Somebody with the workspace open reads a mention on the screen,
            // so their device waits a minute and is not woken when they have.
            // Somebody who is not looking is woken now: the screen polls every
            // few seconds while it is open (ws_touch_seen()), so a person not
            // seen for WS_PUSH_SEEN seconds has closed it or looked away, and
            // the queue is worked right here instead of waiting for the
            // scheduled job, which not every site runs every minute.
            // A writer may ask for the same wait (chat_wait: a group's call).
            $delay = ws_push_delay($user_id, $kind, !empty($data['chat_wait']));

            pg_push_enqueue($user_id, 'ws', $inbox_id, $delay);

            if (($delay === 0) && empty($data['batch']) && function_exists('pg_push_queue_run')) {
                pg_push_queue_run(5);
            }
        }
    }

    return $inbox_id;
}

/**
 * ws_notify() for somebody who once had a part in a message of a channel -
 * asked for an approval, wrote the canvas, sent the mail - and may have gone
 * out of the channel's reach since. Out of reach nothing is written: no list
 * shows the line, so nothing would ever read it, while the counts of the
 * inbox keep it. Not for somebody being brought in just now, whose membership
 * the request may not have read again yet.
 *
 * @param int    $user_id
 * @param string $kind
 * @param array  $data    as ws_notify()'s, channel_id among them
 * @return int the inbox row, 0 when nothing was written
 */
function ws_notify_reader($user_id, $kind, $data)
{
    $channel = ws_channel((int) ($data['channel_id'] ?? 0));

    if (!$channel) {
        return 0;
    }

    $rights = ws_rights_for_id((int) $user_id);

    // A discussion staff may join is theirs to open (ws_inbox_row_visible()).
    if (!ws_can_read_channel($rights, $channel) && !ws_notice_thread_joinable($rights, $channel)) {
        return 0;
    }

    return ws_notify($user_id, $kind, $data);
}

/**
 * How long the devices of a person wait for a line of this kind, in seconds:
 * the chat's minute for what they may be reading on the screen just now, or
 * to the end of their quiet hours; a line read meanwhile is dropped by the
 * queue.
 *
 * @param int    $user_id
 * @param string $kind
 * @param bool   $chat_wait the writer asks for the chat's minute
 * @return int
 */
function ws_push_delay($user_id, $kind, $chat_wait = false)
{
    $chat = $chat_wait || in_array((string) $kind, array('mention', 'guest_message', 'mail_unheld', 'agent_answer'), true);
    $delay = ($chat && ws_seen_recently($user_id)) ? pg_push_chat_delay() : 0;

    return max($delay, ws_quiet_hours_delay($user_id));
}

/**
 * Does a notice of this kind take the place of an unread one about the same
 * thing? A task's reminder and its going overdue are each claimed once
 * (reminders.php), so a second one means the task was given a new date and
 * its time came again: folded into the unread line of the first, somebody
 * away for weeks, or only busy, was not told. Pure.
 *
 * @param string $kind
 * @return bool
 */
function ws_notice_replaces_unread($kind)
{
    return in_array((string) $kind, array('task_reminder', 'task_overdue'), true);
}

/**
 * How long a Workspace push to this person waits for their quiet hours to
 * end (includes/fn/quiet_hours.php), in seconds; 0 outside them, with no
 * setting, or before step 11.0.219 ran. Read in the person's own time zone
 * (user.timezone, else the site's, as their card's local time) and against
 * their working weekdays (ws_capacity()), holidays and leave.
 *
 * @param int      $user_id
 * @param int|null $now
 * @return int
 */
function ws_quiet_hours_delay($user_id, $now = null)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !function_exists('pg_quiet_hours_left') || !pg_schema_has('ws_profiles', 'quiet_hours')) {
        return 0;
    }

    $setting = db_value("SELECT quiet_hours FROM ws_profiles WHERE user_id = '" . $user_id . "'");

    if ((string) $setting === '') {
        return 0;
    }

    $zone = (string) db_value("SELECT timezone FROM user WHERE user_id = '" . $user_id . "'");
    $zone = pg_timezone_person($zone, (string) date_default_timezone_get());
    $capacity = ws_capacity($user_id);

    $now = ($now === null) ? time() : (int) $now;
    $decoded = pg_quiet_hours_decode($setting);
    $off = (($decoded !== null) && $decoded['off_days']) ? ws_quiet_hours_off_dates($user_id, $now) : array();

    return pg_quiet_hours_left($setting, $zone, (int) $capacity['workdays'], $now, $off);
}

/**
 * The dates a person does not work for a holiday or their leave, from
 * yesterday to a year ahead. Whole days only: a timed item is no day off.
 *
 * @param int $user_id
 * @param int $now
 * @return array 'YYYY-MM-DD' => true
 */
function ws_quiet_hours_off_dates($user_id, $now)
{
    // One notice asks for each of its readers: the events are read once.
    static $read = array();

    // A day either side of the site's date: the person's zone may be on it.
    $from = date('Y-m-d', strtotime('-1 day', (int) $now));
    $to = date('Y-m-d', strtotime('+366 days', (int) $now));

    if (!isset($read[$from])) {
        $read = array($from => array_filter(ws_events_between($from, $to), function ($event) {
            return !empty($event['all_day']) && in_array((string) $event['kind'], array('leave', 'holiday'), true);
        }));
    }

    return ws_plan_off_days($read[$from], $user_id, ws_user_department_ids($user_id), $from, $to);
}

/**
 * Whether the site has the quiet hours column (step 11.0.219).
 *
 * @return bool
 */
function ws_quiet_hours_ready()
{
    return function_exists('pg_quiet_hours_decode') && pg_schema_has('ws_profiles', 'quiet_hours');
}

/**
 * A person's own quiet hours for the "Quiet hours" part of a channel's
 * Notifications: null with no range set.
 *
 * @param int $user_id
 * @return array|null start, end (HH:MM), off_days
 */
function ws_quiet_hours_get($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_quiet_hours_ready()) {
        return null;
    }

    return pg_quiet_hours_decode(db_value("SELECT quiet_hours FROM ws_profiles WHERE user_id = '" . $user_id . "'"));
}

/**
 * Saves the signed-in person's own quiet hours (pg_quiet_hours_save_check():
 * a team member, their own profile, clock times). No range clears the value.
 * Reached from the panel's own session and from the person's team devices
 * session (POST /workspace/quiet-hours, api_quiet_hours.php); no MCP tool.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request start, end, off_days
 * @return array ok, value, error, field
 */
function ws_quiet_hours_save($viewer, $request)
{
    if (!ws_quiet_hours_ready()) {
        return array('ok' => false, 'value' => null, 'error' => lang('The database has not been upgraded yet.'), 'field' => '');
    }

    $check = pg_quiet_hours_save_check($viewer, is_array($request) ? $request : array());

    if (!$check['ok']) {
        return array('ok' => false, 'value' => null, 'error' => $check['error'], 'field' => $check['field']);
    }

    $json = ($check['value'] === null) ? null : json_encode($check['value']);

    db_q("INSERT INTO ws_profiles (user_id, quiet_hours, updated_at) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE quiet_hours = VALUES(quiet_hours)", array($check['user_id'], $json, time()));

    ws_quiet_hours_requeue($check['user_id']);

    return array('ok' => true, 'value' => $check['value'], 'error' => '', 'field' => '');
}

/**
 * Times the person's waiting Workspace pushes again after they saved their
 * quiet hours (pg_quiet_hours_send_after()): a push held for a range they
 * cleared or shortened goes now, within the chat delay, instead of at the
 * old end; a range quiet now holds what was about to go.
 *
 * @param int    $user_id
 * @param string $only    a further condition on push_queue, '' for every
 *                        waiting push of the person
 * @return void
 */
function ws_quiet_hours_requeue($user_id, $only = '')
{
    $user_id = (int) $user_id;

    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    if (($user_id <= 0) || !function_exists('pg_push_queue_available') || !pg_push_queue_available()) {
        return;
    }

    $now = time();
    $left = ws_quiet_hours_delay($user_id, $now);
    $chat_delay = pg_push_chat_delay();
    $rows = (array) db_items("SELECT id, send_after FROM push_queue
        WHERE user_id = '" . $user_id . "' AND source = 'ws' AND send_after > '" . $now . "'" . (((string) $only !== '') ? ' AND ' . $only : ''));

    foreach ($rows as $row) {
        $due = pg_quiet_hours_send_after((int) $row['send_after'], $now, $left, $chat_delay);

        if ($due !== (int) $row['send_after']) {
            db("UPDATE push_queue SET send_after = '" . $due . "' WHERE id = '" . (int) $row['id'] . "'");
        }
    }
}

/**
 * How often the held banners are timed again (ws_push_held_look()), in
 * seconds, and its mark in cron_runs.
 */
if (!defined('WS_PUSH_HELD_LOOK')) {
    define('WS_PUSH_HELD_LOOK', 900);
}

if (!defined('WS_PUSH_HELD_MARK')) {
    define('WS_PUSH_HELD_MARK', 'workspace_held_pushes');
}

/**
 * Times the held banners again, now and then: a banner is queued for the end
 * of the quiet range as it stood that day, and the days off in it can change
 * afterwards - a leave shortened, moved or deleted, a holiday taken off, other
 * working days, another time zone. Without this look a leave of three weeks
 * cut to one kept its banners for the old end. Called at the start of the
 * push queue's run; a send waiting for its retry keeps its wait.
 *
 * @param int           $now
 * @param callable|null $requeue what times one person's banners again
 * @return int the people whose banners were looked at
 */
function ws_push_held_look($now, $requeue = null)
{
    if (!ws_quiet_hours_ready() || !pg_schema_has('cron_runs', 'last_run_at')) {
        return 0;
    }

    $now = (int) $now;

    if ((int) db_value("SELECT last_run_at FROM cron_runs WHERE job_name = '" . WS_PUSH_HELD_MARK . "'") > ($now - WS_PUSH_HELD_LOOK)) {
        return 0;
    }

    db("INSERT INTO cron_runs (job_name, last_run_at) VALUES ('" . WS_PUSH_HELD_MARK . "', '" . $now . "')
        ON DUPLICATE KEY UPDATE last_run_at = VALUES(last_run_at)");

    $people = (array) db_values("SELECT DISTINCT user_id FROM push_queue
        WHERE source = 'ws' AND attempts = 0 AND send_after > '" . ($now + WS_PUSH_HELD_LOOK) . "'");

    foreach ($people as $user_id) {
        if ($requeue !== null) {
            $requeue((int) $user_id);
        } else {
            ws_quiet_hours_requeue((int) $user_id, 'attempts = 0');
        }
    }

    return count($people);
}

/**
 * Sends an unread line again: its created_at moves, so it rises in the
 * inbox and GET /workspace/inbox?changed_since= reports it once more, and
 * its bell row takes its title now. A line read meanwhile is left as the
 * person read it: nothing is changed and the caller writes a new line.
 *
 * @param int           $user_id
 * @param int           $inbox_id
 * @param bool          $push   wake the person's devices as for a new line
 * @param callable|null $change what else changes with the line, called once
 *                              it is known to be unread, before the bell
 *                              reads its title
 * @param int|null      $before only a line whose notice is from this moment or
 *                              earlier; asked in the write itself, so of two
 *                              messages at once one sends it
 * @param bool          $batch  the devices are queued but not woken here
 * @return bool false for a line no longer unread, or sent after $before
 */
function ws_inbox_send_again($user_id, $inbox_id, $push, $change = null, $before = null, $batch = false)
{
    $user_id = (int) $user_id;
    $inbox_id = (int) $inbox_id;

    db("UPDATE ws_inbox SET created_at = '" . time() . "' WHERE id = '" . $inbox_id . "' AND user_id = '" . $user_id . "' AND read_at = 0"
        . (($before !== null) ? " AND created_at <= '" . (int) $before . "'" : ''));

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    if (is_callable($change)) {
        $change();
    }

    $row = db_item("SELECT * FROM ws_inbox WHERE id = '" . $inbox_id . "'");

    ws_bell_renew($user_id, $inbox_id, $row);

    if ($push) {
        include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

        if (function_exists('pg_push_enqueue')) {
            $delay = ws_push_delay($user_id, is_array($row) ? (string) $row['kind'] : '');

            pg_push_enqueue($user_id, 'ws', $inbox_id, $delay);

            if (($delay === 0) && !$batch && function_exists('pg_push_queue_run')) {
                pg_push_queue_run(5);
            }
        }
    }

    return true;
}

/**
 * Wakes the devices a batch of ws_notify(..., batch) calls queued: the queue
 * is worked once for all of them rather than once per person told.
 *
 * @param bool $queued something was queued
 */
function ws_push_batch_done($queued)
{
    if (!$queued) {
        return;
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    if (function_exists('pg_push_queue_run')) {
        pg_push_queue_run(10);
    }
}

/**
 * Seconds without a look at the workspace after which a person counts as not
 * looking: the screen asks for news every 2 to 4 seconds while it is open and
 * in front, and stops when it is hidden or closed.
 */
if (!defined('WS_PUSH_SEEN')) {
    define('WS_PUSH_SEEN', 15);
}

/**
 * The workspace screen was just in front of this person. Kept in the panel's
 * own presence column, written at most every few seconds.
 *
 * @param int $user_id
 */
function ws_touch_seen($user_id)
{
    // Somebody logged in as this person is not this person looking.
    if (!empty($_SESSION['software']['logged_in_as_different_user'])) {
        return;
    }

    // A time ahead of the database's clock is written over too; the
    // difference of the two would fail the query below zero, as the column is
    // unsigned.
    db("UPDATE user SET user_online_timestamp = UNIX_TIMESTAMP()
        WHERE user_id = '" . (int) $user_id . "' AND user_online_timestamp NOT BETWEEN UNIX_TIMESTAMP() - 5 AND UNIX_TIMESTAMP()");
}

/**
 * A look from a workspace screen in front of the person - the panel's, or an
 * app's on their own device: they count as looking (ws_notify() holds a
 * mention's banner back while they are), and banners whose wait is over go
 * out on the way.
 *
 * @param int $user_id
 */
function ws_sync_seen($user_id)
{
    ws_touch_seen($user_id);
    ws_push_due_run();
}

/**
 * Has this person had the workspace in front of them in the last moments?
 *
 * @param int $user_id
 * @return bool
 */
function ws_seen_recently($user_id)
{
    $seen = (int) db_value("SELECT user_online_timestamp FROM user WHERE user_id = '" . (int) $user_id . "'");

    return ($seen > 0) && ((time() - $seen) <= WS_PUSH_SEEN);
}

/**
 * Wakes the devices whose wait is over, from a screen that is asking for
 * news anyway: a site whose scheduled job runs rarely (or not at all, as on
 * many development machines) still gets its banners. One indexed read when
 * nothing is due.
 */
function ws_push_due_run()
{
    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    if (!function_exists('pg_push_queue_available') || !pg_push_queue_available()) {
        return;
    }

    if ((int) db_value("SELECT COUNT(*) FROM push_queue WHERE send_after <= UNIX_TIMESTAMP()") > 0) {
        pg_push_queue_run(3);
    }
}

/**
 * A person's inbox lines that came since the channel screen's last look, for
 * its sound (soundBatch() in workspace.js decides which of them sound). With
 * $after below 0 (the first look) only the mark is given: the newest unread
 * line, so lines waiting from before stay silent. A line read before the
 * next look is not given; a line read in the same look (the conversation in
 * front of the person, ws_channel_mark_read()) neither.
 *
 * @param int $user_id
 * @param int $after the mark of the last look, -1 for the first
 * @return array mark (int), lines (id, kind, channel_id, actor_id)
 */
function ws_sound_lines($user_id, $after)
{
    $user_id = (int) $user_id;
    $after = (int) $after;

    if (!ws_ready()) {
        return array('mark' => max(0, $after), 'lines' => array());
    }

    if ($after < 0) {
        return array('mark' => (int) db_value("SELECT MAX(id) FROM ws_inbox WHERE user_id = '" . $user_id . "' AND read_at = 0"), 'lines' => array());
    }

    $out = array('mark' => $after, 'lines' => array());

    foreach ((array) db_items("SELECT id, kind, channel_id, actor_id FROM ws_inbox
        WHERE user_id = '" . $user_id . "' AND read_at = 0 AND id > " . $after . "
        ORDER BY id LIMIT 50") as $row) {
        $out['mark'] = (int) $row['id'];
        $out['lines'][] = array(
            'id'         => (int) $row['id'],
            'kind'       => (string) $row['kind'],
            'channel_id' => (int) $row['channel_id'],
            'actor_id'   => (int) $row['actor_id'],
        );
    }

    return $out;
}

/**
 * The place an inbox line names: a channel as itself; a discussion (a
 * channel row of kind thread) by the channel it is in, flagged, so its title
 * is never written as a channel's name; the room of a mailbox kept in no
 * channel (kind mailbox) by the mailbox's name, which the room carries.
 *
 * @param array|null $channel the row's channel
 * @param array|null $parent  the channel a discussion is in, null otherwise
 * @return array thread (bool), name ('#name', a mailbox's name or '')
 */
function ws_inbox_place($channel, $parent)
{
    if (!is_array($channel)) {
        return array('thread' => false, 'name' => '');
    }

    if ((string) ($channel['kind'] ?? '') === 'thread') {
        return array('thread' => true, 'name' => is_array($parent) ? '#' . $parent['name'] : '');
    }

    if ((string) ($channel['kind'] ?? '') === 'mailbox') {
        return array('thread' => false, 'name' => (string) $channel['name']);
    }

    // A direct message has no name: its notices say what it is.
    if ((string) ($channel['kind'] ?? '') === 'direct') {
        return array('thread' => false, 'name' => lang('Direct message'));
    }

    // Nor has a talk with an assistant: its notices name the place "Assistant".
    if ((string) ($channel['kind'] ?? '') === 'assistant') {
        return array('thread' => false, 'name' => lang('Assistant'));
    }

    return array('thread' => false, 'name' => '#' . $channel['name']);
}

/**
 * Whether the words of a channel are kept from a watched screen wherever
 * they are drawn: a direct message, the words of somebody who did not turn
 * "Watch my screen" on. The part that draws them is marked data-pg-secret.
 * Pure.
 *
 * @param array|null $channel the channel's row
 * @return bool
 */
function ws_unwatched_channel($channel)
{
    return is_array($channel) && ((string) ($channel['kind'] ?? '') === 'direct');
}

/**
 * One inbox row as a sentence, a place to go and a picture.
 *
 * @param array $viewer
 * @param array $row
 * @return array title, body, url, icon
 */
function ws_inbox_describe($viewer, $row)
{
    $actor = ws_person_name($row['actor_id']);
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $channel = ((int) $row['channel_id'] > 0) ? ws_channel($row['channel_id']) : null;
    $task = ((int) $row['task_id'] > 0) ? ws_task($row['task_id']) : null;
    $place = ws_inbox_place($channel, ($channel && function_exists('ws_thread_parent_channel')) ? ws_thread_parent_channel($channel) : null);
    $channel_name = $place['name'];
    $task_title = $task ? ws_task_number($task['id']) . ' · ' . $task['title'] : '';

    switch ($row['kind']) {

        case 'mention':
            $message = ((int) $row['message_id'] > 0) ? ws_message($row['message_id']) : null;

            // Written by an application (Claude): its name, not a person's.
            // A proposal an OAuth connection made (proposals.php) is named by
            // the client, as the channel screen draws its message: every
            // client writes through the one OAuth application.
            if ($message && ($message['sender_kind'] === 'app')) {
                $sender = ws_app_sender((int) $message['sender_id'], (int) $message['created_at']);

                if (function_exists('ws_proposals_by_reply') && function_exists('ws_proposal_sender')) {
                    $agent = ws_row_ahead('proposal_by', $message['id']);
                    $agent = ($agent !== false) ? $agent : (ws_proposals_by_reply(array((int) $message['id']))[(int) $message['id']] ?? '');

                    if ($agent !== '') {
                        $sender = ws_proposal_sender($sender, $agent);
                    }
                }

                $sender = ws_message_client_sender($message, $sender);
                $actor = (string) ($sender['name'] ?? $actor);
            }

            return array(
                'title' => $place['thread']
                    ? lang(array('string' => '{var:1} mentioned you in a discussion in {var:2}', 'vars' => array($actor, $channel_name)))
                    : lang(array('string' => '{var:1} mentioned you in {var:2}', 'vars' => array($actor, $channel_name))),
                'body'  => $message ? ws_voice_excerpt($viewer, ws_rows_as_read($viewer, array($message))[0], 140) : '',
                'url'   => $base . 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id'],
                'icon'  => 'bi-at',
                'who'   => $actor,
                'place' => $place,
            );

        case 'assigned':
            return array(
                'title' => lang(array('string' => '{var:1} gave you a task', 'vars' => $actor)),
                'body'  => $task_title . ($task ? ' — ' . ws_task_due_label($task, ws_task_today_of($viewer['id'])) : ''),
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => 'bi-check2-square',
            );

        case 'task_taken':
            return ws_task_taken_describe($viewer, $row);

        case 'work_handed':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/work_handed.php');

            return ws_work_handed_describe($row, $actor, $base);

        case 'completed':
            return array(
                'title' => lang(array('string' => '{var:1} finished a task you created', 'vars' => $actor)),
                'body'  => $task_title,
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => 'bi-check2-circle',
            );

        case 'note':
            return array(
                'title' => lang(array('string' => '{var:1} mentioned you in a note on {var:2}', 'vars' => array($actor, $task ? ws_task_number($task['id']) : ''))),
                'body'  => $task ? (string) $task['title'] : '',
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => 'bi-journal-text',
            );

        // The last task in front of this one is done (task_links.php).
        case 'unblocked':
            $done_id = ($task && function_exists('ws_task_links_last_done')) ? ws_task_links_last_done($task['id']) : 0;

            return array(
                'title' => lang(array('string' => '{var:1} is done; {var:2} can start', 'vars' => array(($done_id > 0) ? ws_task_number($done_id) : lang('A task'), $task ? ws_task_number($task['id']) : ''))),
                'body'  => $task ? (string) $task['title'] : '',
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => 'bi-unlock',
            );

        case 'invited':
            return array(
                'title' => lang(array('string' => '{var:1} added you to {var:2}', 'vars' => array($actor, $channel_name))),
                'body'  => $channel ? (string) $channel['topic'] : '',
                'url'   => $base . 'workspace.php?channel=' . (int) $row['channel_id'],
                'icon'  => 'bi-hash',
                'who'   => $actor,
                'place' => $place,
            );

        // A channel passed to the person when its owner went out of it.
        case 'owner':
            return array(
                'title' => lang(array('string' => 'You are now the owner of {var:1}', 'vars' => $channel_name)),
                'body'  => $channel ? (string) $channel['topic'] : '',
                'url'   => $base . 'workspace.php?channel=' . (int) $row['channel_id'],
                'icon'  => 'bi-person-check',
                'who'   => $actor,
                'place' => $place,
            );

        // Removed from a channel by somebody else: the channel while the
        // person still reads it, else the Workspace.
        case 'removed':
            return array(
                'title' => lang(array('string' => '{var:1} removed you from {var:2}', 'vars' => array($actor, $channel_name))),
                'body'  => '',
                'url'   => $base . 'workspace.php' . (($channel && ws_can_read_channel($viewer, $channel)) ? '?channel=' . (int) $row['channel_id'] : ''),
                'icon'  => 'bi-box-arrow-left',
                'who'   => $actor,
                'place' => $place,
            );

        case 'note_shared':
            $note = function_exists('ws_note') ? ws_note((int) ($row['note_id'] ?? 0)) : null;

            return array(
                'title' => lang(array('string' => '{var:1} shared a note with you', 'vars' => $actor)),
                'body'  => $note ? ws_note_lock_name($viewer, $note) : '',
                'url'   => $base . 'workspace_notes.php' . ($note ? '?note=' . (int) $note['id'] : ''),
                'icon'  => 'bi-journal-arrow-down',
            );

        // A note was put into a group shared with the person
        // (note_group_shares.php): one line per note.
        case 'note_group_added':
            $note = function_exists('ws_note') ? ws_note((int) ($row['note_id'] ?? 0)) : null;

            return array(
                'title' => lang(array('string' => '{var:1} added a note to a shared group', 'vars' => $actor)),
                'body'  => $note ? ws_note_lock_name($viewer, $note) : '',
                'url'   => $base . 'workspace_notes.php' . ($note ? '?note=' . (int) $note['id'] : ''),
                'icon'  => 'bi-folder-plus',
            );

        // A group of notes was shared with the person: the sentence naming
        // the group and what they may do sits beside the line, as for a
        // table shared.
        case 'note_group_shared':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;

            return array(
                'title' => lang(array('string' => '{var:1} shared a group of notes with you', 'vars' => $actor)),
                'body'  => $notice ? (string) $notice['text'] : '',
                'url'   => $base . 'workspace_notes.php',
                'icon'  => 'bi-folder-symlink',
            );

        case 'note_updated':
            $note = function_exists('ws_note') ? ws_note((int) ($row['note_id'] ?? 0)) : null;

            return array(
                'title' => lang(array('string' => '{var:1} changed a note', 'vars' => $actor)),
                'body'  => $note ? ws_note_lock_name($viewer, $note) : '',
                'url'   => $base . 'workspace_notes.php' . ($note ? '?note=' . (int) $note['id'] : ''),
                'icon'  => 'bi-journal-text',
            );

        // A scheduled action letting people know (scheduled.php): its words sit
        // beside the inbox row.
        case 'scheduled_notice':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;
            $readable = $notice && ((int) $notice['channel_id'] > 0) && ((int) $notice['message_id'] > 0) && ws_can_read_channel($viewer, ws_channel((int) $notice['channel_id']));
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_words.php');

            return array(
                // A flow's box writes a notice of no action (its text names the
                // flow).
                'title' => $notice ? (($notice['name'] !== null) ? (string) $notice['name'] : lang('Flow')) : lang('Scheduled action'),
                'body'  => $notice ? ws_notice_words($viewer, $notice['text']) : '',
                // With the Workspace off a flow's notice says all it has to
                // say in the bell and opens nothing: workspace.php is shut.
                'url'   => !ws_enabled() ? '' : $base . ($readable ? 'workspace.php?channel=' . (int) $notice['channel_id'] . '&message=' . (int) $notice['message_id'] : 'workspace.php'),
                'icon'  => 'bi-alarm',
            );

        // A run of one of the person's flows ended (flow_runs.php): the
        // sentence that names the flow and the run sits beside the inbox row,
        // as a scheduled action's notice does, and the line opens that run
        // on the canvas.
        case 'flow_finished':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_words.php');

            return array('body' => $notice ? ws_notice_run_words($viewer, $notice['text'], (int) $row['id']) : '')
                + (ws_inbox_flow_missed((int) ($row['id'] ?? 0)) ? ws_inbox_flow_missed_said((int) $row['id'], $base) : ws_inbox_flow_run_line(ws_inbox_flow_run((int) ($row['id'] ?? 0)), $base));

        // A flow was shared with the person (flow_shares.php): the sentence
        // that names the flow and what they may do with it sits beside the
        // inbox row; the flows screen lists it under the heading
        // "Shared with me and my channels".
        case 'flow_shared':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;

            return array(
                'title' => lang(array('string' => '{var:1} shared a flow with you', 'vars' => $actor)),
                'body'  => $notice ? (string) $notice['text'] : '',
                'url'   => $base . 'workspace_flows.php',
                'icon'  => 'bi-diagram-3',
            );

        // The flows and scheduled messages of a deleted account were closed
        // (gone_flows.php): whose, and how many, sits beside the line.
        case 'flows_stopped':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;

            return array(
                'title' => lang('Stopped with a deleted account'),
                'body'  => $notice ? (string) $notice['text'] : '',
                'url'   => $base . 'workspace_flows.php',
                'icon'  => 'bi-diagram-3',
            );

        // A flow shared with the person has a new owner, the one before being
        // gone (flow_takeover.php): the sentence that names it sits beside
        // the line.
        case 'flow_taken_over':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;

            return array(
                'title' => lang(array('string' => '{var:1} took over a flow shared with you', 'vars' => $actor)),
                'body'  => $notice ? (string) $notice['text'] : '',
                'url'   => $base . 'workspace_flows.php',
                'icon'  => 'bi-diagram-3',
            );

        // A workflow table was shared with the person (wtable_shares.php):
        // the sentence that names the table and what they may do with it
        // sits beside the inbox row, as for a flow shared. The inbox row
        // names no table, so the line opens the tables shared with them.
        case 'wtable_shared':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;

            return array(
                'title' => lang(array('string' => '{var:1} shared a table with you', 'vars' => $actor)),
                'body'  => $notice ? (string) $notice['text'] : '',
                'url'   => $base . 'workspace_wtables.php?scope=shared',
                'icon'  => 'bi-table',
            );

        // The person is the new owner of a deleted account's tables
        // (wtable_takeover.php): the sentence beside the row names them.
        case 'wtable_taken':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;

            return array(
                'title' => lang(array('string' => '{var:1} handed over tables to you', 'vars' => $actor)),
                'body'  => $notice ? (string) $notice['text'] : '',
                'url'   => $base . 'workspace_wtables.php?scope=mine',
                'icon'  => 'bi-table',
            );

        // Without a card in a channel, the list of scheduled actions: the
        // flow list, which ends with them, when Flows lists them
        // (ws_flows_scheduled()).
        case 'scheduled_failed':
            $list = (function_exists('ws_flows_scheduled') && ws_flows_scheduled($viewer)) ? 'workspace_flows.php' : 'workspace.php?view=scheduled';

            return array(
                'title' => lang('A scheduled action you wrote failed'),
                'body'  => $channel_name,
                'url'   => $base . (((int) $row['message_id'] > 0) ? 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id'] : $list),
                'icon'  => 'bi-alarm',
            );

        // A change the person set up had more to say than its line.
        case 'change_said':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said_line.php');

            return ws_change_said_inbox_describe($channel, $row, $channel_name, $base) + array('place' => $place);

        // A discussion was started about one's message (threads.php).
        case 'thread':
            $thread = function_exists('ws_thread') ? ws_thread((int) $row['channel_id']) : null;

            return array(
                'title' => lang(array('string' => '{var:1} started a discussion about your message', 'vars' => $actor)),
                'body'  => $channel ? (string) $channel['name'] : '',
                'url'   => $base . 'workspace.php?channel=' . ($thread ? (int) $thread['parent_channel_id'] . '&thread=' . (int) $row['channel_id'] : (int) $row['channel_id']),
                'icon'  => 'bi-chat-square-dots',
            );

        // A message scheduled from the writing box that could not be posted
        // (scheduled_messages.php): it waits on the scheduled screen, on the
        // Messages tab for staff, whose list there may open on their actions.
        case 'scheduled_message':
            return array(
                'title' => lang('A message you scheduled could not be posted'),
                'body'  => $channel_name,
                'url'   => $base . 'workspace.php?view=scheduled&part=messages',
                'icon'  => 'bi-send-exclamation',
            );

        case 'note_answer':
            $note = function_exists('ws_note') ? ws_note((int) ($row['note_id'] ?? 0)) : null;

            return array(
                'title' => lang('Claude answered in your note'),
                'body'  => $note ? ws_note_lock_name($viewer, $note) : '',
                'url'   => $base . 'workspace_notes.php' . ($note ? '?note=' . (int) $note['id'] : ''),
                'icon'  => 'bi-stars',
            );

        // The guest of a room wrote (guests.php): one line until the room is
        // read, with the last of what they wrote and how many messages wait.
        case 'guest_message':
            $last = ws_row_ahead('guest_last', $row['channel_id']);
            $last = (int) (($last !== false) ? $last : db_value("SELECT id FROM ws_messages
                WHERE channel_id = '" . (int) $row['channel_id'] . "' AND sender_kind = 'guest' AND deleted_at = 0
                ORDER BY id DESC LIMIT 1"));
            $message = ($last > 0) ? ws_message($last) : null;

            // The guest who wrote it: a shared channel may have more than one.
            $guest = ($message && function_exists('ws_guest')) ? ws_guest((int) $message['sender_id']) : null;

            return array(
                'title' => lang(array('string' => '{var:1} wrote in {var:2}', 'vars' => array($guest ? (string) $guest['name'] : lang('Guest'), $channel_name))),
                'body'  => ws_inbox_guest_body($message ? (string) $message['body'] : '', ws_inbox_guest_waiting($row)),
                'url'   => $base . 'workspace.php?channel=' . (int) $row['channel_id'] . (($last > 0) ? '&message=' . $last : ''),
                'icon'  => 'bi-door-open',
                'who'   => $guest ? (string) $guest['name'] : lang('Guest'),
                'place' => $place,
            );

        // A call rang the person (call_notice.php): its words follow the
        // call's state, read now.
        case 'call':
            if (function_exists('ws_call_notice_describe')) {
                return ws_call_notice_describe($row, $actor, $base, $place);
            }
            break;

        // An application asks with a checklist or a poll (interact.php).
        case 'question_asked':
            $message = ((int) $row['message_id'] > 0) ? ws_message($row['message_id']) : null;
            $asker = ($message && ($message['sender_kind'] === 'app')) ? (string) (ws_app_sender((int) $message['sender_id'], (int) $message['created_at'])['name'] ?? '') : $actor;

            // A person's question through their OAuth connection, or one of
            // the connections' application: the client is named.
            if ($message && ((int) ($message['via_client_id'] ?? 0) > 0)) {
                $asker = ($message['sender_kind'] === 'user') ? ws_message_person_writer($message) : (string) ws_message_client_sender($message, ws_app_sender((int) $message['sender_id']))['name'];
            }

            return array(
                'title' => lang(array('string' => '{var:1} asks you in {var:2}', 'vars' => array($asker, $channel_name))),
                'body'  => $message ? ws_voice_excerpt($viewer, ws_rows_as_read($viewer, array($message))[0], 140) : '',
                'url'   => $base . 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id'],
                'icon'  => 'bi-ui-checks',
                'who'   => $asker,
                'place' => $place,
            );

        // Approval requests (approvals.php): asked, settled, a day before
        // the deadline, answered from outside the team.
        case 'approval_requested':
        case 'approval_decided':
        case 'approval_reminder':
        case 'approval_answered':
            // An answer from outside names no account; a line that names one
            // is about somebody asked who is gone (gone_work.php).
            if (((string) $row['kind'] === 'approval_answered') && ((int) $row['actor_id'] > 0)) {
                return ws_gone_approval_describe($viewer, $row, $base);
            }

            if (function_exists('ws_approval_inbox_describe')) {
                return ws_approval_inbox_describe($viewer, $row, $actor, $base);
            }
            break;

        // A flow's assistant waits for the person its box names to decide.
        case 'assist_decide':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_told.php');

            return ws_assist_decide_describe($viewer, $row, $channel_name, $base);

        // An e-mail conversation given to the person, or its customer writing
        // again on one they hold (mail_status.php), or in one nobody holds
        // (mail_notice.php).
        case 'mail_assigned':
        case 'mail_customer':
        case 'mail_unheld':
            if (function_exists('ws_mail_inbox_describe')) {
                return ws_mail_inbox_describe($row, $actor, $channel_name, $base, $channel);
            }
            break;

        // The person stands in for somebody who is away, on other days than
        // before, or no longer (mail_away.php).
        case 'stand_in_named':
        case 'stand_in_moved':
        case 'stand_in_released':
            if (function_exists('ws_mail_away_inbox_describe')) {
                return ws_mail_away_inbox_describe($row, $actor, $base);
            }
            break;

        // An e-mail conversation set aside with Remind me later came back
        // (mail_remind.php).
        case 'mail_remind':
        case 'mail_no_answer':
            if (function_exists('ws_mail_remind_describe')) {
                return ws_mail_remind_describe($row, $base);
            }
            break;

        // An e-mail the person wrote could not be sent (mail_send.php).
        case 'mail_unsent':
            if (function_exists('ws_mail_unsent_describe')) {
                return ws_mail_unsent_describe($row, $channel_name, $base, $channel);
            }
            break;

        // A mail waiting for its time was held: its writer may no longer
        // answer there, and it is back among the drafts (mail_later.php).
        case 'mail_held':
            if (function_exists('ws_mail_held_describe')) {
                return ws_mail_held_describe($row, $base);
            }
            break;

        // An application key the person owns reached its daily limit of
        // e-mails sent by itself (api_mail.php, ws_api_mail_app_limit_tell()):
        // the sentence naming it sits beside the line.
        case 'mail_app_limit':
            $notice = function_exists('ws_scheduled_notice') ? ws_scheduled_notice((int) ($row['id'] ?? 0)) : null;

            return array(
                'title' => lang('An application reached its daily e-mail limit'),
                'body'  => $notice ? (string) $notice['text'] : '',
                'url'   => $base . 'api_settings.php',
                'icon'  => 'bi-envelope-exclamation',
            );

        // An MCP agent answered what the person asked it (mcp_agent.php);
        // in a talk with an assistant, the assistant answered while the
        // panel's Assistant was shut (assistant_talk_ask.php).
        case 'agent_answer':
            if (ws_channel_is_assistant_talk($channel) && function_exists('ws_talk_inbox_describe')) {
                return ws_talk_inbox_describe($channel, $channel_name, $base) + array('place' => $place);
            }

            if (function_exists('ws_mcp_agent_inbox_describe')) {
                return ws_mcp_agent_inbox_describe($viewer, $row, $channel_name, $base) + array('place' => $place);
            }
            break;

        // An agent edited the person's canvas (canvas_edit.php).
        case 'canvas_edited':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');

            return ws_canvas_inbox_describe($row, $channel_name, $base);

        // A message a day old whose read receipt the person has not given
        // (acks.php).
        case 'ack_reminder':
            $message = ((int) $row['message_id'] > 0) ? ws_message($row['message_id']) : null;

            return array(
                'title' => $place['thread']
                    ? lang(array('string' => '{var:1} asked you to say you read a message in a discussion in {var:2}', 'vars' => array($actor, $channel_name)))
                    : lang(array('string' => '{var:1} asked you to say you read a message in {var:2}', 'vars' => array($actor, $channel_name))),
                'body'  => $message ? ws_voice_excerpt($viewer, ws_rows_as_read($viewer, array($message))[0], 140) : '',
                'url'   => $base . 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id'],
                'icon'  => 'bi-eye',
                'who'   => $actor,
                'place' => $place,
            );

        case 'note_answer_ai':
            $note = function_exists('ws_note') ? ws_note((int) ($row['note_id'] ?? 0)) : null;
            $agent = $note ? ws_row_ahead('note_agent', (int) ($row['id'] ?? 0)) : '';
            $model = ($agent === false) ? ws_note_answered_model((int) $note['id'], (int) $row['user_id']) : ((ws_talk_model_id($agent) > 0) ? $agent : '');

            return array(
                'title' => ($model !== '')
                    ? lang(array('string' => '{var:1} answered in your note', 'vars' => ws_talk_assistant_name($model)))
                    : lang('Pinegrap AI answered in your note'),
                'body'  => $note ? ws_note_lock_name($viewer, $note) : '',
                'url'   => $base . 'workspace_notes.php' . ($note ? '?note=' . (int) $note['id'] : ''),
                'icon'  => 'bi-cpu',
            );

        // An assistant finished a run one asked for on a task (delegation.php),
        // or an application proposed changes on it: the latest of them names
        // the assistant or the application and how it ended.
        case 'task_assistant':
            $run = ($task !== null) ? ws_row_ahead('task_run', (int) ($row['id'] ?? 0)) : null;

            if ($run === false) {
                $run = (function_exists('ws_delegation_ready') && ws_delegation_ready()) ? db_item("SELECT agent, status" . ws_delegation_server_column() . " FROM ws_ai_requests
                    WHERE task_id = '" . (int) $task['id'] . "' AND requested_by = '" . (int) $row['user_id'] . "' AND status IN ('answered', 'failed')
                    ORDER BY id DESC LIMIT 1") : null;
            }

            // An MCP server's alias is named by its alias.
            $agent = is_array($run) ? ws_task_run_key($run) : 'claude';
            $name = function_exists('ws_assistant_name') ? ws_assistant_name($agent) : 'Claude';
            $number = $task ? ws_task_number($task['id']) : '';

            // What it proposed and still waits for the person to apply
            // (changes.php), counted when the banner is drawn.
            $waiting = $task ? ws_row_ahead('task_waiting', $task['id']) : 0;

            if ($waiting === false) {
                $waiting = function_exists('ws_task_delegation_waiting_map') ? (ws_task_delegation_waiting_map(array($task['id']))[(int) $task['id']] ?? 0) : 0;
            }

            $waiting = (int) $waiting;

            // An application's proposal on the task (proposals.php) asked
            // nothing, so it is not an answer.
            $proposal = function_exists('ws_proposal_agent_parse') && ws_proposal_agent_parse($agent);

            if ($proposal) {
                $title = lang(array('string' => '{var:1} proposed changes on {var:2}', 'vars' => array($name, $number)));
            } elseif (is_array($run) && ($run['status'] === 'failed')) {
                $title = lang(array('string' => '{var:1} could not do what you asked on {var:2}', 'vars' => array($name, $number)));
            } else {
                $title = lang(array('string' => '{var:1} answered on {var:2}', 'vars' => array($name, $number)));
            }

            // An MCP server's alias has its own icon (mcp_catalogue.php),
            // not Claude's.
            $server_id = function_exists('ws_assistant_mcp_id') ? ws_assistant_mcp_id($agent) : 0;

            if ($proposal) {
                $icon = 'bi-plug';
            } elseif (($server_id > 0) && function_exists('ws_mcp_agent_identity_for_id')) {
                $icon = ws_mcp_agent_identity_for_id($server_id)['icon'];
            } else {
                $icon = function_exists('ws_task_run_icon') ? ws_task_run_icon($agent) : (($agent === 'ai') ? 'bi-cpu' : 'bi-stars');
            }

            return array(
                'title' => $title,
                'body'  => ($task ? (string) $task['title'] : '')
                    . (($waiting > 0) ? ' — ' . lang(array('string' => '{var:1} proposed change(s) wait for approval', 'vars' => $waiting)) : ''),
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => $icon,
            );

        // A note on a task one is on, written by somebody else
        // (task_work.php). The newest note not of the reader's own names who
        // wrote and what: notes that came while the line was unread share it.
        case 'task_note':
            $last = $task ? ws_row_ahead('task_last_note', (int) ($row['id'] ?? 0)) : null;

            if ($last === false) {
                $last = (function_exists('ws_task_work_ready') && ws_task_work_ready()) ? db_item("SELECT sender_kind, sender_id, body, created_at FROM ws_task_notes
                    WHERE task_id = '" . (int) $task['id'] . "' AND deleted_at = 0
                    AND NOT (sender_kind = 'user' AND sender_id = '" . (int) $row['user_id'] . "')
                    ORDER BY id DESC LIMIT 1") : null;
            }

            $writer = $actor;

            if (is_array($last)) {
                $writer = ($last['sender_kind'] === 'app')
                    ? (string) (ws_app_sender((int) $last['sender_id'], (int) $last['created_at'])['name'] ?? $actor)
                    : ws_person_name((int) $last['sender_id']);
            }

            return array(
                'title' => lang(array('string' => '{var:1} wrote a note on {var:2}', 'vars' => array($writer, $task ? ws_task_number($task['id']) : ''))),
                'body'  => is_array($last) ? ws_plain_excerpt($viewer, (string) $last['body'], 140) : ($task ? (string) $task['title'] : ''),
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => 'bi-chat-left-text',
            );

        // The reminder set on a task, and a task that passed its due time
        // (reminders.php).
        case 'task_reminder':
            return array(
                'title' => lang(array('string' => 'Reminder: {var:1}', 'vars' => $task ? mb_substr((string) $task['title'], 0, 150) : '')),
                'body'  => $task ? ws_task_number($task['id']) . ' · ' . lang(array('string' => 'Due: {var:1}', 'vars' => ws_task_due_label($task, ws_task_today_of($viewer['id'])))) : '',
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => 'bi-alarm',
            );

        case 'task_overdue':
            return array(
                // The moment it went overdue is the site's, so is the day beside
                // it: "is overdue — Due: Today" would contradict itself.
                // Finished or given a later date before the line was read.
                'title' => ($task && !ws_task_is_late_now($task, time()))
                    ? lang(array('string' => '{var:1} was overdue', 'vars' => ws_task_number($task['id'])))
                    : lang(array('string' => '{var:1} is overdue', 'vars' => $task ? ws_task_number($task['id']) : '')),
                'body'  => $task ? (string) $task['title'] . ' — ' . lang(array('string' => 'Due: {var:1}', 'vars' => ws_task_due_label($task))) : '',
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => 'bi-calendar-x',
            );

        // A task's event moved in the person's own calendar that the task
        // could not take: the event was written back (calendar_sync.php).
        case 'calendar_refused':
            return array(
                'title' => lang(array('string' => 'The move of {var:1} in your calendar was not kept', 'vars' => $task ? ws_task_number($task['id']) : '')),
                'body'  => $task ? (string) $task['title'] . ' — ' . lang(array('string' => 'Due: {var:1}', 'vars' => ws_task_due_label($task, ws_task_today_of($viewer['id'])))) : '',
                'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
                'icon'  => 'bi-calendar-x',
            );

        // A forgotten timer of the person's was stopped (task_time.php).
        case 'timer_kept':
            return ws_task_time_inbox_describe($row, $task, $base);

        // A meeting with a video call is about to start (reminders.php). The
        // line opens the item on the calendar, where Join is; the inbox list
        // also offers the link itself (join).
        case 'meeting_soon':
            $event = ((int) ($row['event_id'] ?? 0) > 0) ? ws_row_ahead('event', $row['event_id']) : null;
            $event = ($event === false) ? db_item("SELECT * FROM ws_events WHERE id = '" . (int) $row['event_id'] . "'") : $event;

            // Read after the meeting, as by somebody back from leave: when
            // it was, and no call to join.
            if (is_array($event) && ((int) $event['ends_at'] <= time())) {
                return array(
                    'title' => lang(array('string' => 'This meeting is over: {var:1}', 'vars' => mb_substr((string) $event['title'], 0, 150))),
                    'body'  => ws_day_label_told(date('Y-m-d', (int) $event['starts_at'])) . ' ' . pg_short_time_text((int) $event['starts_at'], 'time'),
                    'url'   => $base . 'workspace_calendar.php?month=' . date('Y-m', (int) $event['starts_at']) . '&event=' . (int) $event['id'],
                    'icon'  => 'bi-camera-video',
                    'join'  => '',
                );
            }

            return array(
                'title' => lang(array('string' => 'Starting soon: {var:1}', 'vars' => is_array($event) ? mb_substr((string) $event['title'], 0, 150) : '')),
                'body'  => is_array($event) ? lang(array('string' => 'At {var:1}. Tap to join.', 'vars' => pg_short_time_text((int) $event['starts_at'], 'time'))) : '',
                'url'   => $base . 'workspace_calendar.php' . (is_array($event) ? '?month=' . date('Y-m', (int) $event['starts_at']) . '&event=' . (int) $event['id'] : ''),
                'icon'  => 'bi-camera-video',
                'join'  => is_array($event) ? (string) $event['meeting_url'] : '',
            );

        // The reminder of the person's own plan (personal_plans.php).
        case 'plan_reminder':
            return ws_personal_plan_inbox_describe($viewer, $row, $base);

        // A leave of the person, or one they entered for somebody (leave_told.php).
        case 'leave_entered':
        case 'leave_changed':
        case 'leave_removed':
            return ws_leave_inbox_describe($row, $actor, $base);
    }

    return array('title' => lang('Workspace'), 'body' => '', 'url' => $base . 'workspace.php', 'icon' => 'bi-bell');
}

/**
 * A person's inbox, newest first. Rows about a channel or a task they can no
 * longer see are left out, and marked read so the badge does not count them.
 *
 * @param array $viewer
 * @param int   $limit
 * @return array[]
 */
function ws_inbox_list($viewer, $limit = 50)
{
    $rows = (array) db_items("SELECT * FROM ws_inbox WHERE user_id = '" . (int) $viewer['id'] . "'
        ORDER BY read_at = 0 DESC, id DESC LIMIT " . max(1, min(200, (int) $limit)));

    $out = array();
    $ahead = ws_inbox_rows_ahead($viewer, $rows, true);

    try {
        foreach (ws_inbox_visible_rows($viewer, $rows) as $row) {
            $describe = ws_inbox_describe($viewer, $row);

            $out[] = $describe + array(
                'id'     => (int) $row['id'],
                'kind'   => (string) $row['kind'],
                'unread' => ((int) $row['read_at'] === 0),
                'time'   => ws_time_label($row['created_at']),
                'actor'  => current(ws_people(array($row['actor_id']))) ?: null,
            );
        }
    } finally {
        if ($ahead) {
            ws_rows_ahead_forget();
        }
    }

    return $out;
}

/**
 * The rows of a person's inbox they may still see, in the order given - for
 * the workspace screen and for the API alike. The others are about a
 * channel, a task, a message or a note gone from their reach, and are marked
 * read so the badge does not count them; the changed lines of the API carry
 * a row so marked as taken away (ws_api_inbox_changed_rows()).
 *
 * @param array   $viewer
 * @param array[] $rows ws_inbox rows of the viewer
 * @return array[]
 */
function ws_inbox_visible_rows($viewer, $rows)
{
    $out = array();
    $hidden = array();
    $ahead = ws_inbox_rows_ahead($viewer, $rows);

    try {
        foreach ((array) $rows as $row) {
            if (!ws_inbox_row_visible($viewer, $row)) {
                $hidden[] = (int) $row['id'];
                continue;
            }

            $out[] = $row;
        }
    } finally {
        if ($ahead) {
            ws_rows_ahead_forget();
        }
    }

    // Left out of an answer others read (ws_ai_asker()), a line is still the
    // person's own, unread.
    if (!empty($hidden) && !ws_viewer_answers_others($viewer)) {
        db("UPDATE ws_inbox SET read_at = '" . time() . "' WHERE read_at = 0 AND id IN (" . implode(',', $hidden) . ")");

        // Counted as read in the bell too, so its badge does not keep a
        // line the inbox has let go.
        if ((mysqli_affected_rows(db::$con) > 0) && ((int) ($viewer['id'] ?? 0) > 0)) {
            ws_bell_sync_read((int) $viewer['id']);
        }
    }

    return $out;
}

/**
 * Is a line of this kind about the person going out of the channel's reach,
 * so it stays while the channel is there, read or not? Pure.
 *
 * @param string $kind the inbox row's kind
 * @return bool
 */
function ws_inbox_kind_outlives_reach($kind)
{
    return in_array((string) $kind, array('removed'), true);
}

/**
 * The address a line opens: for a discussion the reader is not in but may
 * join, its parent channel with the discussion joined first
 * (ws_notice_thread_join_url()), since only its people read it; else the
 * address the line was described with.
 *
 * @param array  $viewer
 * @param array  $row ws_inbox row
 * @param string $url ws_inbox_describe()'s address
 * @return string
 */
function ws_inbox_join_url($viewer, $row, $url)
{
    if ((int) ($row['channel_id'] ?? 0) <= 0) {
        return $url;
    }

    $channel = ws_channel($row['channel_id']);

    if (!$channel || ws_can_read_channel($viewer, $channel) || !ws_notice_thread_joinable($viewer, $channel)) {
        return $url;
    }

    return ws_notice_thread_join_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/', (int) ws_thread_parent_channel($channel)['id'], (int) $channel['id']);
}

/**
 * Is the meeting a line is about still on the calendar?
 *
 * @param int $event_id
 * @return bool
 */
function ws_inbox_event_there($event_id)
{
    $ahead = ws_row_ahead('event', $event_id);

    return ($ahead !== false) ? is_array($ahead) : (bool) db_value("SELECT id FROM ws_events WHERE id = '" . (int) $event_id . "'");
}

/**
 * May the person still see what the row is about?
 *
 * @param array $viewer
 * @param array $row
 * @return bool
 */
function ws_inbox_row_visible($viewer, $row)
{
    if (!$viewer['member']) {
        return false;
    }

    if ((int) $row['channel_id'] > 0) {
        $channel = ws_channel($row['channel_id']);

        // A discussion the reader is not in but may join is shown as the
        // list draws its row (ws_notice_thread_joinable()); opening it joins.
        if (ws_inbox_kind_outlives_reach((string) $row['kind']) ? !$channel
            : (!ws_can_read_channel($viewer, $channel) && !ws_notice_thread_joinable($viewer, $channel))) {
            return false;
        }
    }

    if (((int) $row['task_id'] > 0)) {
        $task = ws_task($row['task_id']);

        if (!$task || !ws_can_see_task($viewer, $task)) {
            return false;
        }
    }

    if (((int) $row['message_id'] > 0)) {
        $message = ws_message($row['message_id']);

        // A held mail's card left the channel when it turned back into
        // its draft; its line stays while the channel is read.
        if (!$message || (((int) $message['deleted_at'] > 0) && ((string) $row['kind'] !== 'mail_held'))) {
            return false;
        }
    }

    // With calls switched off a call's line is not shown.
    if (($row['kind'] === 'call') && (!function_exists('ws_calls_on') || !ws_calls_on())) {
        return false;
    }

    // A meeting's notice is there as long as the meeting is.
    if (($row['kind'] === 'meeting_soon') && !ws_inbox_event_there((int) ($row['event_id'] ?? 0))) {
        return false;
    }

    // A plan's reminder is there as long as the person may see the plan.
    if (($row['kind'] === 'plan_reminder') && (!function_exists('ws_personal_plan') || !ws_personal_plan((int) $viewer['id'], (int) ($row['plan_id'] ?? 0)))) {
        return false;
    }

    // A line about a note is there as long as the person may read the note.
    if (in_array($row['kind'], array('note_shared', 'note_updated', 'note_answer', 'note_answer_ai', 'note_group_added'), true)) {
        $note = function_exists('ws_note') ? ws_note((int) ($row['note_id'] ?? 0)) : null;

        if (!$note || (ws_note_access($viewer, $note) === '')) {
            return false;
        }
    }

    return true;
}

/**
 * Marks inbox rows read: some, or all of them.
 *
 * @param int         $user_id
 * @param int[]|string $ids 'all' for every one
 */
function ws_inbox_mark_read($user_id, $ids)
{
    $where = "user_id = '" . (int) $user_id . "' AND read_at = 0";

    if ($ids !== 'all') {
        $clean = array_filter(array_map('intval', (array) $ids));

        if (empty($clean)) {
            return;
        }

        $where .= " AND id IN (" . implode(',', $clean) . ")";
    }

    db("UPDATE ws_inbox SET read_at = '" . time() . "' WHERE " . $where);

    ws_bell_sync_read($user_id);
}

/**
 * The person opened a task: what their inbox said about it is read, in the
 * bell as well, and a banner still queued for it is not sent.
 *
 * @param int $user_id
 * @param int $task_id
 */
function ws_inbox_mark_task_read($user_id, $task_id)
{
    $user_id = (int) $user_id;
    $task_id = (int) $task_id;

    if (($user_id <= 0) || ($task_id <= 0)) {
        return;
    }

    // The unread rows of one person are few, and idx_user finds them.
    db("UPDATE ws_inbox SET read_at = '" . time() . "'
        WHERE user_id = '" . $user_id . "' AND read_at = 0 AND task_id = '" . $task_id . "'");

    if (mysqli_affected_rows(db::$con) > 0) {
        ws_bell_sync_read($user_id);
    }
}

/**
 * What some lines asked for is settled: an approval decided, a task finished
 * or given a later date. The unread ones of the people named are read, in the
 * bell as well, so nobody back from weeks away is asked for what waits for
 * nobody, and a banner still queued for one is not sent.
 *
 * @param string[] $kinds
 * @param string   $column   message_id or task_id
 * @param int      $id       the record the lines are about
 * @param int[]    $user_ids whose lines; they keep the read on idx_user
 * @return int[] the people who had such a line
 */
function ws_inbox_settled($kinds, $column, $id, $user_ids)
{
    $user_ids = array_values(array_unique(array_filter(array_map('intval', (array) $user_ids))));

    if (empty($kinds) || empty($user_ids) || ((int) $id <= 0) || !in_array($column, array('message_id', 'task_id'), true)) {
        return array();
    }

    $about = " AND read_at = 0 AND kind IN ('" . implode("','", array_map('e', array_values((array) $kinds))) . "') AND " . $column . " = '" . (int) $id . "'";
    $people = array_map('intval', (array) db_values("SELECT DISTINCT user_id FROM ws_inbox
        WHERE user_id IN (" . implode(',', $user_ids) . ")" . $about));

    if (empty($people)) {
        return array();
    }

    db("UPDATE ws_inbox SET read_at = '" . time() . "' WHERE user_id IN (" . implode(',', $people) . ")" . $about);

    foreach ($people as $user_id) {
        ws_bell_sync_read($user_id);
    }

    return $people;
}

/**
 * The most lines about a lost channel's tasks one person's check reads. A
 * line about a task names no channel, and the task's creator and its people
 * keep seeing it, so each is looked at on its own, the newest first.
 */
if (!defined('WS_INBOX_REACH_TASK_READ')) {
    define('WS_INBOX_REACH_TASK_READ', 500);
}

/**
 * People went out of a channel's reach: they left it, its owner took them
 * out, a group stopped bringing them in, or it was made private without them.
 * Their lines about it, about the discussions started in it and about its
 * tasks they no longer see are marked read now, the ones read long before as
 * well, as the inbox marks a line it finds out of reach (ws_inbox_visible_rows()).
 * The badge stops counting them at once, and that moment is what the changed
 * lines of GET /workspace/inbox find them by and carry them as taken away
 * from, and what moves the sync's inbox_changed_at. Somebody who still reads
 * the channel - anybody in a public one, an administrator with an inspection
 * open - loses nothing.
 *
 * @param array      $channel
 * @param int[]|null $user_ids null: everybody told something about it
 */
function ws_inbox_reach_lost($channel, $user_ids = null)
{
    $channel_id = is_array($channel) ? (int) $channel['id'] : 0;

    if ($channel_id <= 0) {
        return;
    }

    // A discussion is read only while the channel it was started in is.
    $channels = array($channel_id);

    if (function_exists('ws_threads_ready') && ws_threads_ready()) {
        foreach ((array) db_items("SELECT channel_id FROM ws_threads WHERE parent_channel_id = '" . $channel_id . "'") as $row) {
            $channels[] = (int) $row['channel_id'];
        }
    }

    $in = implode(',', $channels);

    // Made private: whoever was told something there. A rare step, so one
    // pass over the inbox is fine.
    if ($user_ids === null) {
        $user_ids = array();

        foreach ((array) db_items("SELECT DISTINCT user_id FROM ws_inbox WHERE channel_id IN (" . $in . ")") as $row) {
            $user_ids[] = (int) $row['user_id'];
        }
    }

    // As it is now, after the step that called.
    $channel = ws_channel($channel_id);
    $now = time();

    foreach (array_unique(array_map('intval', (array) $user_ids)) as $user_id) {
        if ($user_id <= 0) {
            continue;
        }

        $rights = ws_rights_for_id($user_id);

        if (ws_can_read_channel($rights, $channel)) {
            continue;
        }

        // A line that outlives the reach (ws_inbox_kind_outlives_reach())
        // keeps its state.
        db("UPDATE ws_inbox SET read_at = '" . $now . "' WHERE user_id = '" . $user_id . "' AND channel_id IN (" . $in . ") AND kind <> 'removed'");

        $moved = mysqli_affected_rows(db::$con);
        $gone = array();

        foreach ((array) db_items("SELECT * FROM ws_inbox
            WHERE user_id = '" . $user_id . "' AND channel_id NOT IN (" . $in . ")
            AND task_id IN (SELECT id FROM ws_tasks WHERE channel_id = '" . $channel_id . "')
            ORDER BY id DESC
            LIMIT " . WS_INBOX_REACH_TASK_READ) as $row) {
            if (!ws_inbox_row_visible($rights, $row)) {
                $gone[] = (int) $row['id'];
            }
        }

        if (!empty($gone)) {
            db("UPDATE ws_inbox SET read_at = '" . $now . "' WHERE id IN (" . implode(',', $gone) . ")");

            $moved += mysqli_affected_rows(db::$con);
        }

        if ($moved > 0) {
            ws_bell_sync_read($user_id);
        }
    }
}

/**
 * Does the person see the task only through its channel - neither its
 * creator nor one of its people? Those are the tasks whose lines went out of
 * their reach with the channel (ws_inbox_reach_lost()) and come back with it.
 *
 * @param int   $user_id
 * @param array $task
 * @param int[] $assignees
 * @return bool
 */
function ws_inbox_task_through_channel($user_id, $task, $assignees)
{
    return ((int) $task['channel_id'] > 0)
        && ((int) $task['creator_id'] !== (int) $user_id)
        && !in_array((int) $user_id, array_map('intval', (array) $assignees), true);
}

/**
 * People came back into a channel's reach: they were added to it again, a
 * group brought them back, it was made public, or they joined one of its
 * discussions again. Their lines about it, about the discussions they read
 * again and about its tasks they see through it again were marked read when
 * they went out of reach (ws_inbox_reach_lost()), so the changed lines of
 * GET /workspace/inbox carried them as taken away; their read_at moves to now,
 * and the changed lines carry them again as they are from that moment, and
 * the sync's inbox_changed_at moves. They stay read, so the badge is as it
 * was. A line never read is not touched: one written while out of reach
 * comes among the changes by when it was written.
 *
 * Only for people who could not read the channel before the step that
 * called: somebody who read it all along would have every line about it
 * sent again for nothing.
 *
 * @param array      $channel
 * @param int[]|null $user_ids null: everybody told something about it who
 *                             is not in it - it was made public
 */
function ws_inbox_reach_regained($channel, $user_ids = null)
{
    $channel_id = is_array($channel) ? (int) $channel['id'] : 0;

    if ($channel_id <= 0) {
        return;
    }

    // The discussions started in it, read again by those still in them.
    $threads = array();

    if (function_exists('ws_threads_ready') && ws_threads_ready()) {
        foreach ((array) db_items("SELECT channel_id FROM ws_threads WHERE parent_channel_id = '" . $channel_id . "'") as $row) {
            $threads[] = (int) $row['channel_id'];
        }
    }

    $in = implode(',', array_merge(array($channel_id), $threads));

    // Made public: whoever was told something there and is not in it. A
    // rare step, so one pass over the inbox is fine.
    if ($user_ids === null) {
        $user_ids = array();

        foreach ((array) db_items("SELECT DISTINCT user_id FROM ws_inbox
            WHERE channel_id IN (" . $in . ")
            AND user_id NOT IN (SELECT user_id FROM ws_channel_members WHERE channel_id = '" . $channel_id . "')") as $row) {
            $user_ids[] = (int) $row['user_id'];
        }
    }

    // As it is now, after the step that called.
    $channel = ws_channel($channel_id);
    $now = time();
    $tasks = array();

    foreach (array_unique(array_map('intval', (array) $user_ids)) as $user_id) {
        if ($user_id <= 0) {
            continue;
        }

        $rights = ws_rights_for_id($user_id);

        if (!ws_can_read_channel($rights, $channel)) {
            continue;
        }

        // A discussion is read by the people in it, while they read the
        // channel it was started in - as they do now.
        $back = array($channel_id);

        if (!empty($threads)) {
            $back = array_merge($back, array_map('intval', (array) db_values("SELECT channel_id FROM ws_channel_members
                WHERE user_id = '" . $user_id . "' AND channel_id IN (" . implode(',', $threads) . ")")));
        }

        db("UPDATE ws_inbox SET read_at = '" . $now . "'
            WHERE user_id = '" . $user_id . "' AND read_at > 0 AND channel_id IN (" . implode(',', $back) . ")");

        $again = array();

        foreach ((array) db_items("SELECT * FROM ws_inbox
            WHERE user_id = '" . $user_id . "' AND read_at > 0 AND channel_id NOT IN (" . $in . ")
            AND task_id IN (SELECT id FROM ws_tasks WHERE channel_id = '" . $channel_id . "')
            ORDER BY id DESC
            LIMIT " . WS_INBOX_REACH_TASK_READ) as $row) {
            $task_id = (int) $row['task_id'];

            if (!isset($tasks[$task_id])) {
                $task = ws_task($task_id);
                $tasks[$task_id] = $task ? array($task, ws_task_assignee_ids($task_id)) : null;
            }

            if ($tasks[$task_id] && ws_inbox_task_through_channel($user_id, $tasks[$task_id][0], $tasks[$task_id][1])
                && ws_inbox_row_visible($rights, $row)) {
                $again[] = (int) $row['id'];
            }
        }

        if (!empty($again)) {
            db("UPDATE ws_inbox SET read_at = '" . $now . "' WHERE id IN (" . implode(',', $again) . ")");
        }
    }
}

/**
 * A task's people, channel or department changed: whoever no longer sees it
 * (taken off a task of their own, its channel one they do not read) has what
 * their inbox said of it marked read, the lines read long before as well, as
 * ws_inbox_reach_lost() marks a lost channel's. No list shows such a line, so
 * without this My Tasks and the menu counted a task nobody could open.
 * Whoever still sees the task keeps their lines as they are.
 *
 * @param int $task_id
 */
function ws_inbox_task_reach_lost($task_id)
{
    $task_id = (int) $task_id;
    $task = (($task_id > 0) && ws_ready()) ? ws_task($task_id) : null;

    if (!$task) {
        return;
    }

    $assignees = ws_task_assignee_ids($task_id);

    foreach ((array) db_values("SELECT DISTINCT user_id FROM ws_inbox WHERE task_id = '" . $task_id . "'") as $user_id) {
        if (ws_can_see_task(ws_rights_for_id((int) $user_id), $task, $assignees)) {
            continue;
        }

        db("UPDATE ws_inbox SET read_at = '" . time() . "' WHERE user_id = '" . (int) $user_id . "' AND task_id = '" . $task_id . "'");
        ws_bell_sync_read((int) $user_id);
    }
}

/**
 * A task went to the bin or was brought back. Gone, its lines are marked
 * read at once, the ones read long before as well, as ws_inbox_reach_lost()
 * marks a lost channel's: the badges stop counting what no list shows and
 * the changed lines of GET /workspace/inbox carry them as taken away. Back,
 * the lines move to now, so they are carried again; they stay read.
 *
 * @param int  $task_id
 * @param bool $binned true after a delete, false after a restore
 */
function ws_inbox_task_binned($task_id, $binned)
{
    $task_id = (int) $task_id;

    if (($task_id <= 0) || !ws_ready()) {
        return;
    }

    $unread = $binned ? (array) db_values("SELECT DISTINCT user_id FROM ws_inbox WHERE task_id = '" . $task_id . "' AND read_at = 0") : array();

    db("UPDATE ws_inbox SET read_at = '" . time() . "' WHERE task_id = '" . $task_id . "'" . ($binned ? '' : ' AND read_at > 0'));

    foreach ($unread as $user_id) {
        ws_bell_sync_read((int) $user_id);
    }
}

/**
 * How long the inbox remembers a line it took away: an app that last asked
 * for changes longer ago than this reads the inbox again.
 */
if (!defined('WS_INBOX_DELETED_KEEP')) {
    define('WS_INBOX_DELETED_KEEP', 30 * 86400);
}

/**
 * Does the inbox remember the lines it took away (2026.4.10, 10.88)?
 *
 * @return bool
 */
function ws_inbox_deleted_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_inbox_deleted');
    }

    return $ready;
}

/**
 * Takes inbox rows away for good, because what they said went: a mention in
 * a message deleted, a note deleted or no longer shared, a discussion purged;
 * their rows in the bell go with them.
 * Which ones went is kept for WS_INBOX_DELETED_KEEP, so an app holding them
 * learns it from the changed lines of GET /workspace/inbox, as it learns of a
 * deleted message; older such marks go at the same time.
 *
 * @param string $where condition on ws_inbox
 */
function ws_inbox_delete($where)
{
    // The bell's copies of the lines go with them: a copy whose line is gone
    // is drawn from its kept title (pg_notification_ws_line_open()), unread,
    // about what is no longer there.
    $bell = ws_bell_ready()
        ? (array) db_values("SELECT id FROM notifications WHERE action = 'workspace' AND reference_id IN (SELECT id FROM ws_inbox WHERE " . $where . ")")
        : array();

    if (ws_inbox_deleted_ready()) {
        $now = time();

        // An id is written once, but a server that reuses the ids of its
        // last deleted rows (MySQL before 8.0, after a restart) can take a
        // row away twice: the newer mark replaces the older.
        db("REPLACE INTO ws_inbox_deleted (id, user_id, kind, channel_id, created_at, deleted_at)
            SELECT id, user_id, kind, channel_id, created_at, '" . $now . "' FROM ws_inbox WHERE " . $where);

        db("DELETE FROM ws_inbox_deleted WHERE deleted_at < '" . ($now - WS_INBOX_DELETED_KEEP) . "' LIMIT 500");
    }

    db("DELETE FROM ws_inbox WHERE " . $where);

    if (!empty($bell)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
        pg_notification_delete($bell);
    }
}

/**
 * Can the bell carry rows addressed to one person (4.83)?
 *
 * @return bool
 */
function ws_bell_ready()
{
    static $ready = null;

    if ($ready === null) {
        include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

        $ready = function_exists('pg_notification_targets_available') && pg_notification_targets_available();
    }

    return $ready;
}

/**
 * Puts an inbox row into its person's bell. The sentence is written into the
 * row as it reads now, for the day the inbox row is no longer there; the bell
 * describes it afresh from the inbox row while it is.
 *
 * @param int $user_id
 * @param int $inbox_id
 */
function ws_bell_add($user_id, $inbox_id)
{
    if (!ws_bell_ready()) {
        return;
    }

    $row = db_item("SELECT * FROM ws_inbox WHERE id = '" . (int) $inbox_id . "'");

    if (!is_array($row)) {
        return;
    }

    // Kept as text: worded for the person who reads it, not for a guest or a
    // customer whose request writes it.
    $described = pg_staff_lang(function () use ($user_id, $row) {
        return ws_inbox_describe(ws_rights_for_id($user_id), $row);
    });

    $by = ws_bell_user($_SESSION['sessionusername'] ?? '', function_exists('api_current_app') ? api_current_app() : null);

    db("INSERT INTO notifications (action, type, title, target_user_id, reference_id, user, readed, timestamp)
        VALUES ('workspace', 'info', '" . e(mb_substr($described['title'], 0, 250)) . "', '" . (int) $user_id . "', '" . (int) $inbox_id . "',
            '" . e($by) . "', '0', UNIX_TIMESTAMP())");
}

/**
 * An unread line has news: its bell row takes the title it has now and
 * rises.
 *
 * @param int        $user_id
 * @param int        $inbox_id
 * @param array|null $row ws_inbox row, when the caller has it
 */
function ws_bell_renew($user_id, $inbox_id, $row = null)
{
    if (!ws_bell_ready()) {
        return;
    }

    $row = is_array($row) ? $row : db_item("SELECT * FROM ws_inbox WHERE id = '" . (int) $inbox_id . "'");

    if (!is_array($row)) {
        return;
    }

    $described = pg_staff_lang(function () use ($user_id, $row) {
        return ws_inbox_describe(ws_rights_for_id($user_id), $row);
    });

    db("UPDATE notifications SET title = '" . e(mb_substr($described['title'], 0, 250)) . "', timestamp = UNIX_TIMESTAMP()
        WHERE action = 'workspace' AND target_user_id = '" . (int) $user_id . "' AND reference_id = '" . (int) $inbox_id . "'");
}

/**
 * Who a bell row says set it off: the person signed in on the panel. A call
 * through the external API or the MCP server keeps no session, so there it is
 * the application's owner - the person signed in on a device or through
 * OAuth, the owner of an application key - as in the activity log
 * (ws_change_log(), ws_api_as_owner()). A scheduled job has neither.
 *
 * @param string     $session the panel session's user name
 * @param array|null $app     api_current_app()
 * @return string
 */
function ws_bell_user($session, $app)
{
    $session = (string) $session;

    if ($session !== '') {
        return $session;
    }

    return (string) ($app['owner']['username'] ?? '');
}

/**
 * A bell row's short title and the place under it. The bell's drawer says
 * who did what on the row's first line ("Ada mentioned you") and puts the
 * channel on the second, beside the time, so the title is no whole
 * sentence. A kind without a short form, or a row with no one named,
 * answers '' and keeps its whole sentence.
 *
 * @param string     $kind  the inbox row's kind
 * @param string     $who   who set it off: a person, a guest or an agent
 * @param array|null $place ws_inbox_place()
 * @return array title, place ('#name', a discussion in it, or '')
 */
function ws_bell_title($kind, $who, $place)
{
    $who = trim((string) $who);
    $name = is_array($place) ? (string) ($place['name'] ?? '') : '';
    $none = array('title' => '', 'place' => '');

    if ($who === '') {
        return $none;
    }

    switch ((string) $kind) {
        case 'mention':
            $title = lang(array('string' => '{var:1} mentioned you', 'vars' => $who));
            break;

        case 'question_asked':
            $title = lang(array('string' => '{var:1} asked you', 'vars' => $who));
            break;

        case 'ack_reminder':
            $title = lang(array('string' => '{var:1} asked you to say you read it', 'vars' => $who));
            break;

        case 'guest_message':
        case 'mail_unheld':
            $title = lang(array('string' => '{var:1} wrote', 'vars' => $who));
            break;

        case 'invited':
            $title = lang(array('string' => '{var:1} added you to a channel', 'vars' => $who));
            break;

        case 'removed':
            $title = lang(array('string' => '{var:1} removed you from a channel', 'vars' => $who));
            break;

        case 'owner':
            $title = lang('You are now the owner of a channel');
            break;

        case 'agent_answer':
            $title = lang(array('string' => '{var:1} answered you', 'vars' => $who));
            break;

        default:
            return $none;
    }

    if (($name !== '') && !empty($place['thread'])) {
        $name = lang(array('string' => 'A discussion in {var:1}', 'vars' => $name));
    }

    return array('title' => $title, 'place' => $name);
}

/**
 * How many messages of guests wait for the person a guest_message line tells:
 * those after their read mark in the room's current conversation. Counted to
 * 100 at most; 0 for a line already read.
 *
 * @param array $row ws_inbox row
 * @return int
 */
function ws_inbox_guest_waiting($row)
{
    if ((int) ($row['read_at'] ?? 0) > 0) {
        return 0;
    }

    $waiting = ws_row_ahead('guest_waiting', (int) ($row['id'] ?? 0));

    if ($waiting !== false) {
        return (int) $waiting;
    }

    $channel_id = (int) $row['channel_id'];
    $read_id = (int) db_value("SELECT last_read_id FROM ws_channel_members
        WHERE channel_id = '" . $channel_id . "' AND user_id = '" . (int) $row['user_id'] . "'");
    $after = max($read_id, function_exists('ws_guest_room_floor') ? (int) ws_guest_room_floor($channel_id) : 0);

    return (int) db_value("SELECT COUNT(*) FROM (SELECT 1 FROM ws_messages
        WHERE channel_id = '" . $channel_id . "' AND id > " . $after . " AND sender_kind = 'guest' AND deleted_at = 0
        LIMIT 100) AS waiting");
}

/**
 * The second line of a guest_message row: the last message, after the number
 * of those that wait when it is more than one. Pure.
 *
 * @param string $text    the last message
 * @param int    $waiting ws_inbox_guest_waiting()
 * @return string
 */
function ws_inbox_guest_body($text, $waiting)
{
    $text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $text)), 0, 140);

    if (((int) $waiting < 2) || ($text === '')) {
        return $text;
    }

    return lang(array('string' => '{var:1} new messages: {var:2}', 'vars' => array(((int) $waiting >= 100) ? '99+' : (string) (int) $waiting, $text)));
}

/**
 * One inbox line of a person.
 *
 * @param int $inbox_id
 * @param int $user_id
 * @return array|null null when it is gone or somebody else's
 */
function ws_inbox_row($inbox_id, $user_id)
{
    $row = ws_row_ahead('line', $inbox_id);

    if ($row === false) {
        $row = db_item("SELECT * FROM ws_inbox WHERE id = '" . (int) $inbox_id . "' AND user_id = '" . (int) $user_id . "'");
    }

    return (is_array($row) && ((int) $row['user_id'] === (int) $user_id)) ? $row : null;
}

/**
 * The account a bell row is addressed to, as the rules ask it.
 *
 * @param int $user_id
 * @return array|null pg_load_user_row(), null when there is none
 */
function ws_bell_reader($user_id)
{
    $user = ws_row_ahead('reader', $user_id);

    if ($user === false) {
        $user = function_exists('pg_load_user_row') ? pg_load_user_row((int) $user_id) : null;
    }

    return is_array($user) ? $user : null;
}

/**
 * The same account as a viewer (ws_viewer()). What an application reads
 * names a record only with the scope that reads it.
 *
 * @param int              $user_id
 * @param array|null|false $user ws_bell_reader() when the caller has it
 * @return array
 */
function ws_bell_viewer($user_id, $user = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');

    $user = ($user === false) ? ws_bell_reader($user_id) : $user;

    return ws_viewer_scoped($user ? ws_viewer($user) : ws_rights_for_id($user_id),
        ws_change_reader_scopes());
}

/**
 * Reads the lines a list of bell rows points at, and what they name, before
 * each is asked and drawn (ws_inbox_rows_ahead()).
 *
 * @param int   $user_id   whose bell it is
 * @param int[] $inbox_ids
 * @param bool  $describe  the lines are drawn too, not asked alone
 * @return bool true when the caller forgets it (ws_rows_ahead_forget())
 */
function ws_bell_lines_ahead($user_id, $inbox_ids, $describe = false)
{
    $user_id = (int) $user_id;
    $reader = ws_bell_reader($user_id);
    $rows = array();
    $inbox_ids = ws_rows_ahead_ids($inbox_ids);

    foreach ($inbox_ids ? (array) db_items("SELECT * FROM ws_inbox WHERE user_id = '" . $user_id . "' AND id IN (" . implode(',', $inbox_ids) . ")") : array() as $row) {
        $rows[(int) $row['id']] = $row;
    }

    if (!ws_inbox_rows_ahead(ws_bell_viewer($user_id, $reader), $rows, $describe)) {
        return false;
    }

    ws_rows_ahead_keep('line', $inbox_ids, $rows);
    ws_rows_ahead_keep('reader', array($user_id), array($user_id => $reader));

    return true;
}

/**
 * What a bell row about an inbox row says, for the person it is addressed
 * to. Null when the row is gone or no longer theirs to see.
 *
 * @param int $inbox_id
 * @param int $user_id
 * @return array|null title, body, url; kind, icon (a bi- class), join (the
 *                    call of a meeting about to start), fold (ws_bell_fold_key())
 */
function ws_bell_describe($inbox_id, $user_id)
{
    $row = ws_inbox_row($inbox_id, $user_id);

    if (!is_array($row)) {
        return null;
    }

    $viewer = ws_bell_viewer($user_id);

    if (!ws_inbox_row_visible($viewer, $row)) {
        return null;
    }

    $described = ws_inbox_describe($viewer, $row);
    $described['url'] = ws_inbox_join_url($viewer, $row, $described['url']);
    // An approval request, or an assistant's job, settled meanwhile asks for nothing: it reads, and is
    // filtered and drawn, as the line that says how it ended.
    $kind = !empty($described['settled']) ? 'approval_decided' : (string) ($row['kind'] ?? '');
    $short = ws_bell_title($kind, (string) ($described['who'] ?? ''), $described['place'] ?? null);

    return array(
        'title' => $described['title'],
        'short' => $short['title'],
        'place' => $short['place'],
        'who'   => (string) ($described['who'] ?? ''),
        'body'  => $described['body'],
        // The body is kept from "Watch my screen".
        'unwatched' => ws_unwatched_channel(((int) $row['channel_id'] > 0) ? ws_channel($row['channel_id']) : null),
        'url'   => $described['url'],
        'kind'  => $kind,
        'icon'  => (string) ($described['icon'] ?? ''),
        // The row's button when it is not its kind's own, '' otherwise.
        'button' => (string) ($described['button'] ?? ''),
        'join'  => (string) ($described['join'] ?? ''),
        // A missed call's Call back (ws_call_notice_back_url()).
        'call_back' => (string) ($described['call_back'] ?? ''),
        'fold'  => (($kind === 'flow_finished') && ws_inbox_flow_missed((int) $row['id'])) ? '' : ws_bell_fold_key($kind, ($kind === 'flow_finished') ? ws_inbox_flow_run((int) $row['id']) : null),
    );
}

/**
 * Which in-place action a bell row of this kind may offer, before the
 * reader's rights are checked: approve an approval request, try a failed
 * run of a flow again, mark a task done. Pure.
 *
 * @param string $kind       the inbox row's kind
 * @param string $run_status a flow_finished row's run status ('' for none)
 * @return string approve | retry | done | ''
 */
function ws_bell_act_kind($kind, $run_status = '')
{
    $kind = (string) $kind;

    if ($kind === 'approval_requested') {
        return 'approve';
    }

    if ($kind === 'flow_finished') {
        return ((string) $run_status === 'failed') ? 'retry' : '';
    }

    if (in_array($kind, array('assigned', 'task_reminder', 'task_overdue'), true)) {
        return 'done';
    }

    return '';
}

/**
 * The in-place action of a bell row, offered only when the reader may run
 * it: the dry-run checks of the actions it calls (ws_approval_decide_check(),
 * ws_flow_run_mend_refusal(), ws_task_set_status_check()), so the row never
 * shows a button the action would refuse. An approval that asks for an
 * answer is approved where it was asked, not from the bell.
 *
 * @param array $viewer ws_viewer() of the row's reader
 * @param array $row    the ws_inbox row
 * @return array|null kind (approve, retry, done) and its ids: approval_id;
 *                    run_id, node_id; task_id
 */
function ws_bell_act($viewer, $row)
{
    $kind = (string) ($row['kind'] ?? '');
    $run = null;

    if ($kind === 'flow_finished') {
        $known = ws_inbox_flow_run((int) $row['id']);
        // A run that did not fail offers nothing: it is not read whole.
        $failed = is_array($known) && (ws_bell_act_kind($kind, (string) $known['status']) !== '');
        $brief = $failed ? ws_row_ahead('flow_run_brief', $known['id']) : null;
        $run = ($failed && ($brief === false)) ? ws_flow_run((int) $known['id']) : $brief;
    }

    switch (ws_bell_act_kind($kind, is_array($run) ? (string) $run['status'] : '')) {
        case 'approve':
            $approval = ws_approval_of_message((int) ($row['message_id'] ?? 0));

            // A closed request is told apart here: the check would read who
            // closed it, for words this row does not show.
            if ($approval && (((int) $approval['closed_at'] > 0) || ws_approval_due($approval, time()))) {
                return null;
            }

            if (!$approval || !ws_approval_decide_check($viewer, $approval, 'approve', '')['ok']) {
                return null;
            }

            return array('kind' => 'approve', 'approval_id' => (int) $approval['id']);

        case 'retry':
            $step = ws_row_ahead('flow_run_failed', $run['id']);
            $step = ($step !== false) ? $step : db_item("SELECT node_id FROM ws_flow_run_steps WHERE run_id = '" . (int) $run['id'] . "' AND status = 'failed' ORDER BY id DESC LIMIT 1");
            $flow = ws_row_ahead('flow_brief', $run['flow_id']);
            $flow = ($flow !== false) ? $flow : ws_flow((int) $run['flow_id']);

            // A box that failed in a run that failed: all that is left of
            // ws_flow_step_mend_check() is who asks. Its owner alone may.
            if (!is_array($step) || !is_array($flow) || ((int) $flow['owner_id'] !== (int) $viewer['id']) || ws_flow_run_mend_refusal($viewer, $flow, $run)) {
                return null;
            }

            return array('kind' => 'retry', 'run_id' => (int) $run['id'], 'node_id' => (string) $step['node_id']);

        case 'done':
            $task = ws_task((int) ($row['task_id'] ?? 0));

            if (!$task || ((string) $task['status'] === 'done') || !ws_can_see_task($viewer, $task) || !ws_task_set_status_check($viewer, $task, 'done')['ok']) {
                return null;
            }

            return array('kind' => 'done', 'task_id' => (int) $task['id']);
    }

    return null;
}

/**
 * The in-place action of the bell row that shows this inbox row to its
 * person (ws_bell_act()), or null.
 *
 * @param int $inbox_id
 * @param int $user_id
 * @return array|null
 */
function ws_bell_row_act($inbox_id, $user_id)
{
    $row = ws_inbox_row($inbox_id, $user_id);

    if (!is_array($row) || (ws_bell_act_kind((string) $row['kind'], 'failed') === '')) {
        return null;
    }

    $user = ws_bell_reader($user_id);

    if (!is_array($user)) {
        return null;
    }

    $viewer = ws_viewer($user);

    return ws_inbox_row_visible($viewer, $row) ? ws_bell_act($viewer, $row) : null;
}

/**
 * Which bell rows fold into one line: the runs of one flow that ended the
 * same way, so a flow that runs every few minutes is one line, not a page of
 * them. A failed run folds only with the failed ones and still stands out.
 * A line whose run is not known (written before the notice kept it, or its
 * run gone) reads the same as every other such line, so those fold
 * together; every other kind stays a line of its own ('').
 *
 * @param string     $kind the inbox row's kind
 * @param array|null $run  ws_inbox_flow_run(): id, flow_id, status
 * @return string
 */
function ws_bell_fold_key($kind, $run)
{
    if ((string) $kind !== 'flow_finished') {
        return '';
    }

    if (!is_array($run) || ((int) ($run['flow_id'] ?? 0) <= 0)) {
        return 'flow:0:ended';
    }

    return 'flow:' . (int) $run['flow_id'] . ':' . (((string) ($run['status'] ?? '') === 'failed') ? 'failed' : 'ended');
}

/**
 * Whatever the workspace marked read is read in the bell as well.
 *
 * @param int $user_id
 */
function ws_bell_sync_read($user_id)
{
    if (!ws_bell_ready()) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_reads_available()) {
        return;
    }

    $user_id = (int) $user_id;

    db("INSERT IGNORE INTO notification_reads (notification_id, user_id, timestamp)
        SELECT n.id, '" . $user_id . "', '" . time() . "'
        FROM notifications n
        INNER JOIN ws_inbox i ON i.id = n.reference_id AND i.read_at > 0
        WHERE n.action = 'workspace' AND n.target_user_id = '" . $user_id . "'");
}

/**
 * Is a queued device banner still worth sending? Asked by the push queue at
 * send time, after the wait. The line's kind must get through the bell's
 * ladder (pg_notification_ws_kind_through_now()): with the Workspace off a
 * flow's, mail's or Data's line wakes the device, a channel's stays silent.
 *
 * @param int $user_id
 * @param int $inbox_id
 * @return bool
 */
function ws_push_still_relevant($user_id, $inbox_id)
{
    if (!ws_ready()) {
        return false;
    }

    $row = db_item("SELECT * FROM ws_inbox WHERE id = '" . (int) $inbox_id . "' AND user_id = '" . (int) $user_id . "'");

    if (!is_array($row) || ((int) $row['read_at'] > 0)) {
        return false;
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_ws_kind_through_now((string) $row['kind'])) {
        return false;
    }

    if (ws_push_outdated($row, time())) {
        return false;
    }

    return ws_inbox_row_visible(ws_rights_for_id($user_id), $row);
}

/**
 * Is what a banner says over by the time its wait is? Held through quiet
 * hours or a leave, a meeting's "Starting soon" is not worth waking a device
 * for once the meeting is over, nor a task's reminder once it is finished,
 * nor "is overdue" once it is finished or has a later date. The line stays in
 * the inbox.
 *
 * @param array $row ws_inbox row
 * @param int   $now
 * @return bool
 */
function ws_push_outdated($row, $now)
{
    $kind = (string) ($row['kind'] ?? '');

    if ($kind === 'meeting_soon') {
        return (int) db_value("SELECT ends_at FROM ws_events WHERE id = '" . (int) ($row['event_id'] ?? 0) . "'") <= (int) $now;
    }

    if (!in_array($kind, array('task_overdue', 'task_reminder'), true)) {
        return false;
    }

    $task = ws_task((int) ($row['task_id'] ?? 0));

    if (!is_array($task)) {
        return true;
    }

    return ($kind === 'task_overdue') ? !ws_task_is_late_now($task, $now) : !ws_task_is_open((string) $task['status']);
}

/**
 * Is an open task past the moment it counts as overdue
 * (ws_task_overdue_at())? Pure.
 *
 * @param array $task status, due_date, due_time
 * @param int   $now
 * @return bool
 */
function ws_task_is_late_now($task, $now)
{
    $at = ws_task_overdue_at($task);

    return ws_task_is_open((string) $task['status']) && ($at > 0) && ($at <= (int) $now);
}

/**
 * What waits for a person, as the service worker draws banners.
 *
 * @param array $user validate_user() array
 * @param int   $limit
 * @return array[]
 */
function ws_push_pending($user, $limit = 3)
{
    if (!ws_enabled()) {
        return array();
    }

    $viewer = ws_viewer($user);

    if (!$viewer['member']) {
        return array();
    }

    $rows = (array) db_items("SELECT * FROM ws_inbox WHERE user_id = '" . (int) $viewer['id'] . "' AND read_at = 0
        ORDER BY id ASC LIMIT 20");

    $out = array();

    foreach ($rows as $row) {
        if (!ws_inbox_row_visible($viewer, $row)) {
            continue;
        }

        $describe = ws_inbox_describe($viewer, $row);

        $out[] = array(
            'id'        => 'ws-' . (int) $row['id'],
            'title'     => $describe['title'],
            'body'      => $describe['body'],
            'url'       => ws_inbox_join_url($viewer, $row, $describe['url']),
            'icon'      => 'assets/images/notification-chat.png',
            'badge'     => 'assets/images/notification-chat-badge.png',
            'tag'       => 'pg-ws-' . (int) $row['id'],
            'timestamp' => (int) $row['created_at'],
        );

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * The run a flow_finished line is about: its notice keeps the run's id in
 * action_id (ws_flow_run_tell_owner()). A line written before it did, or a
 * run deleted since (its flow binned), has none.
 *
 * @param int $inbox_id
 * @return array|null id, flow_id, status
 */
function ws_inbox_flow_run($inbox_id)
{
    if (!function_exists('ws_scheduled_chains_ready') || !ws_scheduled_chains_ready() || !function_exists('ws_flows_ready') || !ws_flows_ready()) {
        return null;
    }

    $ahead = ws_row_ahead('flow_run', $inbox_id);

    if ($ahead !== false) {
        return $ahead;
    }

    $run = db_item("SELECT r.id, r.flow_id, r.status
        FROM ws_scheduled_notices n
        JOIN ws_flow_runs r ON r.id = n.action_id
        WHERE n.inbox_id = '" . (int) $inbox_id . "' AND n.action_id > 0");

    return is_array($run) ? $run : null;
}

/**
 * Is a flow_finished line about a start that did not happen
 * (ws_flow_start_missed())? Its notice names no run; one about a run keeps
 * the run's id, also after the run was swept.
 *
 * @param int $inbox_id
 * @return bool
 */
function ws_inbox_flow_missed($inbox_id)
{
    if (((int) $inbox_id <= 0) || !function_exists('ws_scheduled_chains_ready') || !ws_scheduled_chains_ready()) {
        return false;
    }

    $ahead = ws_row_ahead('notice', $inbox_id);

    if ($ahead !== false) {
        return is_array($ahead) && ((int) $ahead['action_id'] === 0);
    }

    return (bool) db_value("SELECT inbox_id FROM ws_scheduled_notices WHERE inbox_id = '" . (int) $inbox_id . "' AND action_id = 0");
}

/**
 * Title, address and icon of such a line: the flow list, as there is no run
 * to open. Pure.
 *
 * @param string $base the panel's address
 * @return array title, url, icon
 */
function ws_inbox_flow_missed_line($base)
{
    return array(
        'title' => lang('A flow of yours did not start'),
        'url'   => $base . 'workspace_flows.php',
        'icon'  => 'bi-exclamation-octagon',
    );
}

/**
 * The same, or the one that asks to look at the Site keeper's permission,
 * which goes to the administrators by the same road.
 *
 * @param int    $inbox_id
 * @param string $base the panel's address
 * @return array title, url, icon
 */
function ws_inbox_flow_missed_said($inbox_id, $base)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rights_look.php');
    $look = ws_keeper_rights_look_line(pg_config_text(WS_KEEPER_RIGHTS_LOOK_ROW), $inbox_id, $base);

    return $look ? $look : ws_inbox_flow_missed_line($base);
}

/**
 * Title, address and icon of a flow_finished line: the run on the canvas
 * (workspace_flows.php?flow=…&run=…), else the flow list; a failed run has
 * a title and an icon of its own, so it stands out among the runs that went
 * well.
 *
 * @param array|null $run id, flow_id, status (ws_inbox_flow_run())
 * @param string     $base the panel's address
 * @return array title, url, icon
 */
function ws_inbox_flow_run_line($run, $base)
{
    $known = is_array($run) && ((int) ($run['id'] ?? 0) > 0) && ((int) ($run['flow_id'] ?? 0) > 0);
    $failed = $known && ((string) ($run['status'] ?? '') === 'failed');

    return array(
        'title' => $failed ? lang('A run of your flow failed') : lang('A run of your flow ended'),
        'url'   => $base . 'workspace_flows.php' . ($known ? '?flow=' . (int) $run['flow_id'] . '&run=' . (int) $run['id'] : ''),
        'icon'  => $failed ? 'bi-exclamation-octagon' : 'bi-diagram-3',
    );
}
