<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task's reminder, and the notice that a task is overdue.
 *
 * A task can carry a time on its due date and a reminder: "so many minutes,
 * hours or days before", to the people on the task (to the person who made it
 * when nobody is on it). It reaches them twice: as a line in their workspace
 * inbox - so in the bell and, through the push queue, on their devices - and
 * by e-mail to the ones with an address. A task due on a day with no time is
 * reckoned from WS_TASK_REMIND_DAY_TIME that day.
 *
 * When the mail goes is worked out once, as the task is saved
 * (ws_tasks.remind_at), so finding the ones that are due is one indexed read:
 * reminded_at = 0 and remind_at up to now. That read is done by the general
 * job every five minutes (job.php, which loads the workspace only when one is
 * due), by the hourly repeating-tasks job and by any open workspace screen,
 * whose poll is told there is something to run. Every reminder is claimed by
 * a guarded update before its mail goes, so two of them at once cannot send
 * it twice.
 *
 * A reminder whose moment was missed goes as soon as it is seen, as long as
 * the task is not yet due; after that, for a finished task or one nobody is
 * left to be told of, it is taken off unsent, so the drawer does not say it
 * went and opening the task again arms it anew. Changing the
 * date, the time or the reminder arms it again.
 *
 * A repeating task asks, in its drawer, whether every copy is reminded
 * (ws_task_recurrences.remind_each). Each copy takes the newest one's time
 * either way, and its reminder only when the series says so.
 *
 * An open task whose due time passes tells the same people once, with or
 * without a reminder: at its time when it has one, otherwise at
 * WS_TASK_REMIND_DAY_TIME the next morning - the moment the lists start
 * calling it overdue. Nothing is stored on the task for it: the runs keep a
 * watermark (cron_runs, WS_TASK_OVERDUE_MARK) and each one takes the tasks
 * that went overdue since the last, claimed by a guarded update of the mark.
 * A due date moved later goes overdue again later and is told again; the
 * tasks that were already overdue when the notice arrived are not told. The
 * same moment starts the scheduled actions that wait for a task to go
 * overdue (ws_event(), watch.php), whether or not anybody is on the task. After
 * days without a run the people hear only of the last two days, the events go
 * out for all of them (ws_task_overdue_stretch()).
 *
 * A meeting on the plan with a video call link (2026.4.10, 10.86) tells its
 * people WS_MEETING_REMIND_MINUTES before it starts, with the same runs: a
 * line in the inbox that opens the item and its Join button, and a banner on
 * their devices. No e-mail: the notice is minutes ahead, and the link is one
 * tap away on the screen it opens. Its moment is kept on the item
 * (ws_events.remind_at) and claimed the same way; one that comes after the
 * meeting ended is dropped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The time of day a task due on a day, with no time of its own, is reckoned from. */
define('WS_TASK_REMIND_DAY_TIME', '09:00');

/** The longest a reminder can be set before the due time: 60 days, in minutes. */
define('WS_TASK_REMIND_MAX', 86400);

/**
 * How long after the due time a claimed reminder still goes, in seconds. A
 * reminder at the due time is only reached once that moment has passed, and
 * the general job may reach any reminder a few runs late; past this the
 * overdue notice has told the people on the task already.
 */
define('WS_TASK_REMIND_LATE', 3600);

/** How many reminders one run sends at most. */
define('WS_TASK_REMIND_BATCH', 20);

/** The cron_runs row that marks how far the overdue notices have gone. */
define('WS_TASK_OVERDUE_MARK', 'workspace_overdue_notices');

/** How often the overdue notices are looked for, in seconds. */
define('WS_TASK_OVERDUE_EVERY', 300);

/**
 * How far back a late run still tells people, in seconds: a site whose job
 * stopped for a week does not wake everybody about a week of old news.
 */
define('WS_TASK_OVERDUE_LOOKBACK', 172800);

/**
 * How far back a late run still starts the flows and board rules that wait
 * for a task to go overdue, in seconds: they do the work somebody set up,
 * so a week without the job loses none of it, while a site switched off for
 * months does not start them for every old task at once.
 */
define('WS_TASK_OVERDUE_EVENT_LOOKBACK', 2592000);

/** How many tasks with a date in its stretch one run reads at most. */
define('WS_TASK_OVERDUE_BATCH', 2000);

/** How many minutes before a meeting with a link its people are told. */
define('WS_MEETING_REMIND_MINUTES', 10);

/**
 * Whether the database has the meeting link and its notice (2026.4.10,
 * 10.86). Reads nothing of the workspace, like ws_task_reminders_ready().
 *
 * @return bool
 */
function ws_meetings_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_events', 'reminded_at') && pg_schema_has('ws_inbox', 'event_id');
    }

    return $ready;
}

/**
 * Whether a meeting's notice is waiting to go: one indexed read.
 *
 * @return bool
 */
function ws_meeting_reminders_waiting()
{
    if (!ws_meetings_ready()) {
        return false;
    }

    return (bool) db_value("SELECT id FROM ws_events
        WHERE reminded_at = 0 AND remind_at > 0 AND remind_at <= '" . time() . "'
        LIMIT 1");
}

/**
 * Tells the people of the meetings about to start: a line in each one's
 * inbox, which wakes their devices.
 *
 * @param int $limit
 * @return int the people told
 */
function ws_meeting_reminders_run($limit = WS_TASK_REMIND_BATCH)
{
    if (!ws_meetings_ready() || !ws_enabled()) {
        return 0;
    }

    $now = time();
    $told = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');

    foreach ((array) db_values("SELECT id FROM ws_events
        WHERE reminded_at = 0 AND remind_at > 0 AND remind_at <= '" . $now . "'
        ORDER BY remind_at LIMIT " . max(1, (int) $limit)) as $event_id) {

        // Claimed first: a second run that read the same row finds it taken.
        db("UPDATE ws_events SET reminded_at = '" . $now . "' WHERE id = '" . (int) $event_id . "' AND reminded_at = 0");

        if (mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        $event = db_item("SELECT * FROM ws_events WHERE id = '" . (int) $event_id . "'");

        // Over already, or its link taken away: there is nothing to join.
        if (!is_array($event) || ((string) $event['meeting_url'] === '') || ((int) $event['ends_at'] <= $now)) {
            continue;
        }

        foreach (ws_event_people_ids($event) as $user_id) {
            ws_notify($user_id, 'meeting_soon', array('event_id' => (int) $event['id'], 'actor_id' => 0, 'batch' => true));
            $told++;
        }
    }

    ws_push_batch_done($told > 0);

    return $told;
}

/**
 * Whether the database has the reminder columns (2026.4.5, 5.111). Reads
 * nothing of the workspace, so the general job can ask before loading it.
 *
 * @return bool
 */
function ws_task_reminders_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_tasks', 'remind_at') && pg_schema_has('ws_task_recurrences', 'remind_each');
    }

    return $ready;
}

/**
 * Whether a reminder is waiting to go. For the general job and the screens'
 * poll: one indexed read, nothing of the workspace needed.
 *
 * @return bool
 */
function ws_task_reminders_waiting()
{
    // A meeting about to start, and a person's own plan, go with the same runs.
    if (ws_meeting_reminders_waiting()) {
        return true;
    }

    if (function_exists('ws_personal_plan_reminders_waiting') && ws_personal_plan_reminders_waiting()) {
        return true;
    }

    // An e-mail conversation set aside with Remind me later (mail_remind.php).
    if (function_exists('ws_mail_reminders_waiting') && ws_mail_reminders_waiting()) {
        return true;
    }

    if (!ws_task_reminders_ready()) {
        return false;
    }

    return (bool) db_value("SELECT id FROM ws_tasks
        WHERE reminded_at = 0 AND remind_at > 0 AND remind_at <= '" . time() . "' AND " . ws_task_live_sql() . "
        LIMIT 1");
}

/**
 * The same, under the name the workspace screens' poll asks by.
 *
 * @return bool
 */
function ws_task_reminders_due()
{
    return ws_task_reminders_waiting();
}

/**
 * A time the caller typed, as HH:MM:00, or null. "9:5" is not a time;
 * "9:05", "09:05" and "09:05:00" are.
 *
 * @param mixed $value
 * @return string|null|false false when it is not a time
 */
function ws_task_time_or_null($value)
{
    $value = trim((string) $value);

    if ($value === '') {
        return null;
    }

    if (preg_match('/^([0-9]{1,2}):([0-9]{2})(?::([0-9]{2}))?$/', $value, $match)
        && ((int) $match[1] <= 23) && ((int) $match[2] <= 59)) {
        return sprintf('%02d:%02d:00', $match[1], $match[2]);
    }

    return false;
}

/**
 * How long before the due time the reminder goes, as the caller sent it:
 * minutes, or empty for no reminder.
 *
 * @param mixed $value
 * @return int|null|false false when it is not a number the reminder can take
 */
function ws_task_remind_minutes_or_null($value)
{
    if (($value === null) || (trim((string) $value) === '')) {
        return null;
    }

    $value = trim((string) $value);

    if (!preg_match('/^[0-9]+$/', $value) || ((int) $value > WS_TASK_REMIND_MAX)) {
        return false;
    }

    return (int) $value;
}

/**
 * Whether a write clears the due date of a task that has one and leaves its
 * reminder as it is (not in the write, emptied, or sent back unchanged, as
 * the drawer does): the reminder and the due time then go with the date.
 * A filled reminder other than the stored one is not cleared here; the
 * check refuses it, since a reminder needs a due date.
 *
 * @param array       $data
 * @param array|null  $current the task as it is, null for a new task
 * @param string|null $due     the due date the task will have
 * @return bool
 */
function ws_task_reminder_clears_with_due($data, $current, $due)
{
    if (!is_array($current) || ($due !== null) || !array_key_exists('due_date', $data)) {
        return false;
    }

    $had = (string) ($current['due_date'] ?? '');

    if (($had === '') || ($had === '0000-00-00')) {
        return false;
    }

    if (!array_key_exists('remind_minutes', $data)) {
        return true;
    }

    $given = ws_task_remind_minutes_or_null($data['remind_minutes']);

    if ($given === null) {
        return true;
    }

    $stored = $current['remind_minutes'] ?? null;

    return ($given !== false) && ($stored !== null) && ($stored !== '') && ($given === (int) $stored);
}

/**
 * The reminder fields of a task being written, checked against the due date
 * it will have: what is not in $data is not touched, but for a cleared due
 * date, which clears the time and the reminder too
 * (ws_task_reminder_clears_with_due()).
 *
 * @param array       $data
 * @param array|null  $current the task as it is, for an update
 * @param string|null $due     the due date the task will have
 * @return array ok, error, field, clean, cleared (a reminder was removed
 *               with the due date)
 */
function ws_task_reminder_check($data, $current, $due)
{
    if (ws_task_reminder_clears_with_due($data, $current, $due)) {
        $stored = $current['remind_minutes'] ?? null;

        return array(
            'ok'      => true,
            'error'   => '',
            'field'   => '',
            'clean'   => array('due_time' => null, 'remind_minutes' => null),
            'cleared' => ($stored !== null) && ($stored !== ''),
        );
    }

    $clean = array();
    $fail = function ($message, $field) {
        return array('ok' => false, 'error' => $message, 'field' => $field, 'clean' => array(), 'cleared' => false);
    };

    if (array_key_exists('due_time', $data)) {
        $time = ws_task_time_or_null($data['due_time']);

        if ($time === false) {
            return $fail(lang('Write the time as hour:minute.'), 'due_time');
        }

        $clean['due_time'] = $time;
    }

    if (array_key_exists('remind_minutes', $data)) {
        $minutes = ws_task_remind_minutes_or_null($data['remind_minutes']);

        if ($minutes === false) {
            return $fail(lang('A reminder can be set up to 60 days before the task is due.'), 'remind_minutes');
        }

        if (($minutes !== null) && ($due === null)) {
            return $fail(lang('A reminder needs a due date.'), 'remind_minutes');
        }

        $clean['remind_minutes'] = $minutes;
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'clean' => $clean, 'cleared' => false);
}

/**
 * The fields of a task being written that belong to the reminder, checked
 * (ws_task_reminder_check()) on a site that has the columns. Called by
 * ws_task_validate().
 *
 * @param array       $data
 * @param array|null  $current the task as it is, for an update
 * @param string|null $due     the due date the task will have
 * @return array ok, error, field, clean, cleared
 */
function ws_task_reminder_validate($data, $current, $due)
{
    if (!ws_task_reminders_ready()) {
        return array('ok' => true, 'error' => '', 'field' => '', 'clean' => array(), 'cleared' => false);
    }

    return ws_task_reminder_check($data, $current, $due);
}

/**
 * The SET parts of an UPDATE for the reminder fields that were checked.
 *
 * @param array $clean
 * @return string[]
 */
function ws_task_reminder_set($clean)
{
    $set = array();

    if (array_key_exists('due_time', $clean)) {
        $set[] = 'due_time = ' . (($clean['due_time'] === null) ? 'NULL' : "'" . e($clean['due_time']) . "'");
    }

    if (array_key_exists('remind_minutes', $clean)) {
        $set[] = 'remind_minutes = ' . (($clean['remind_minutes'] === null) ? 'NULL' : "'" . (int) $clean['remind_minutes'] . "'");
    }

    return $set;
}

/**
 * When a task is due, as a moment: its due date at its time, or at
 * WS_TASK_REMIND_DAY_TIME when it has none. 0 without a due date.
 *
 * @param array $task
 * @return int
 */
function ws_task_due_at($task)
{
    $date = (string) ($task['due_date'] ?? '');

    if (($date === '') || ($date === '0000-00-00')) {
        return 0;
    }

    $time = (string) ($task['due_time'] ?? '');
    $time = ($time !== '') ? substr($time, 0, 5) : WS_TASK_REMIND_DAY_TIME;
    $at = strtotime($date . ' ' . $time . ':00');

    return ($at === false) ? 0 : (int) $at;
}

/**
 * When the task's reminder is to go, 0 for none. A lead of whole days goes
 * at the same clock time that many days before, so a daylight saving change
 * in between does not move it an hour; minutes and hours are elapsed time.
 *
 * @param array $task
 * @return int
 */
function ws_task_remind_target($task)
{
    if (!array_key_exists('remind_minutes', $task) || ($task['remind_minutes'] === null) || ($task['remind_minutes'] === '')) {
        return 0;
    }

    $due = ws_task_due_at($task);

    if ($due <= 0) {
        return 0;
    }

    $minutes = (int) $task['remind_minutes'];

    if (($minutes > 0) && (($minutes % 1440) === 0)) {
        $at = strtotime('-' . ($minutes / 1440) . ' days', $due);

        if ($at !== false) {
            return max(1, (int) $at);
        }
    }

    return max(1, $due - ($minutes * 60));
}

/**
 * Works out again when the task's reminder goes, after anything it depends
 * on may have changed. The same moment leaves it as it is (a reminder that
 * went does not go again); another one arms it; a task already due has
 * nothing left to remind of.
 *
 * @param int $task_id
 * @return void
 */
function ws_task_reminder_sync($task_id)
{
    if (!ws_task_reminders_ready()) {
        return;
    }

    $task = db_item("SELECT id, due_date, due_time, remind_minutes, remind_at FROM ws_tasks WHERE id = '" . (int) $task_id . "' AND " . ws_task_live_sql());

    if (!is_array($task)) {
        return;
    }

    $target = ws_task_remind_target($task);

    if (($target > 0) && (ws_task_due_at($task) <= time())) {
        $target = 0;
    }

    if ($target !== (int) $task['remind_at']) {
        db("UPDATE ws_tasks SET remind_at = '" . $target . "', reminded_at = 0 WHERE id = '" . (int) $task['id'] . "'");
    }
}

/**
 * "30 minutes before", "2 hours before", "1 day before", "At the due time".
 *
 * @param int $minutes
 * @return string
 */
function ws_task_reminder_label($minutes)
{
    $minutes = (int) $minutes;

    if ($minutes <= 0) {
        return lang('At the due time');
    }

    if (($minutes % 1440) === 0) {
        return lang(array('string' => '{var:1} day(s) before', 'vars' => (string) ($minutes / 1440)));
    }

    if (($minutes % 60) === 0) {
        return lang(array('string' => '{var:1} hour(s) before', 'vars' => (string) ($minutes / 60)));
    }

    return lang(array('string' => '{var:1} minute(s) before', 'vars' => (string) $minutes));
}

/**
 * What the task drawer is told about the reminder.
 *
 * @param array $task
 * @return array due_time (HH:MM | null), remind_minutes (int | null),
 *               remind_label, remind_at (unix, 0 for none), remind_at_label,
 *               reminded (the mail went), remind_each (a repeating task's
 *               copies are reminded too)
 */
function ws_task_reminder_detail($task)
{
    if (!ws_task_reminders_ready()) {
        return array();
    }

    $time = (string) ($task['due_time'] ?? '');
    $minutes = (($task['remind_minutes'] ?? null) === null) ? null : (int) $task['remind_minutes'];
    $at = (int) ($task['remind_at'] ?? 0);
    $sent = (int) ($task['reminded_at'] ?? 0);
    $each = false;

    if ((int) ($task['recurrence_id'] ?? 0) > 0) {
        $each = (bool) db_value("SELECT remind_each FROM ws_task_recurrences WHERE id = '" . (int) $task['recurrence_id'] . "'");
    }

    return array(
        'due_time'        => ($time !== '') ? substr($time, 0, 5) : null,
        'remind_minutes'  => $minutes,
        'remind_label'    => ($minutes !== null) ? ws_task_reminder_label($minutes) : '',
        'remind_at'       => $at,
        'remind_at_label' => ($at > 0) ? pg_short_time_text($at) : '',
        'reminded'        => ($sent > 0) && ($at > 0),
        'reminded_label'  => ($sent > 0) ? pg_short_time_text($sent) : '',
        'remind_each'     => $each,
    );
}

/**
 * Says whether every copy of a repeating task is reminded. Called once the
 * task and its repeat are saved.
 *
 * @param int  $task_id
 * @param bool $each
 * @return void
 */
function ws_task_reminder_series_set($task_id, $each)
{
    if (!ws_task_reminders_ready()) {
        return;
    }

    $series_id = (int) db_value("SELECT recurrence_id FROM ws_tasks WHERE id = '" . (int) $task_id . "' AND " . ws_task_live_sql());

    if ($series_id > 0) {
        db("UPDATE ws_task_recurrences SET remind_each = '" . ($each ? 1 : 0) . "' WHERE id = '" . $series_id . "'");
    }
}

/**
 * A new copy of a repeating task takes the newest copy's time, and its
 * reminder when the series reminds every copy. Called by
 * ws_recurrence_spawn().
 *
 * @param array $series
 * @param array $template the copy the new one was made from
 * @param int   $task_id  the new copy
 * @return void
 */
function ws_task_reminder_copy($series, $template, $task_id)
{
    if (!ws_task_reminders_ready()) {
        return;
    }

    $time = (string) ($template['due_time'] ?? '');
    $minutes = (($template['remind_minutes'] ?? null) === null) ? null : (int) $template['remind_minutes'];

    if (empty($series['remind_each'])) {
        $minutes = null;
    }

    db("UPDATE ws_tasks SET
            due_time = " . (($time !== '') ? "'" . e($time) . "'" : 'NULL') . ",
            remind_minutes = " . (($minutes !== null) ? "'" . $minutes . "'" : 'NULL') . "
        WHERE id = '" . (int) $task_id . "'");

    ws_task_reminder_sync($task_id);
}

/**
 * Who is told about a task's time: the people on it who are still on the
 * team, or the person who made it when nobody is on it.
 *
 * @param array $task
 * @return int[]
 */
function ws_task_notice_user_ids($task)
{
    $ids = array();

    foreach (ws_task_assignee_ids($task['id']) as $user_id) {
        if (ws_is_team_member($user_id)) {
            $ids[(int) $user_id] = (int) $user_id;
        }
    }

    if (empty($ids) && ws_is_team_member((int) $task['creator_id'])) {
        $ids[(int) $task['creator_id']] = (int) $task['creator_id'];
    }

    return array_values($ids);
}

/**
 * Who a task's reminder is e-mailed to: the people told about it
 * (ws_task_notice_user_ids()) who have an address.
 *
 * @param array $task
 * @return array[] user_id, email
 */
function ws_task_reminder_people($task)
{
    $ids = ws_task_notice_user_ids($task);

    if (empty($ids)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT user_id, user_email FROM user WHERE user_id IN (" . implode(',', $ids) . ")") as $row) {
        $email = trim((string) $row['user_email']);

        if (($email !== '') && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $out[] = array('user_id' => (int) $row['user_id'], 'email' => $email);
        }
    }

    return $out;
}

/**
 * The mail of one reminder: subject and plain text. The channel is named
 * only when the caller passes its name: a person on a task in a private
 * channel they are not in sees the task, not the channel (ws_task_detail()).
 *
 * @param array  $task
 * @param string $channel_name the task's channel as this recipient may read
 *                             it, '' for none
 * @return array subject, body
 */
function ws_task_reminder_mail($task, $channel_name = '')
{
    $title = (string) $task['title'];
    $due = ws_task_due_at($task);
    $when = pg_short_time_text($due, ((string) ($task['due_time'] ?? '') !== '') ? 'date_and_time' : 'date');

    $lines = array(
        $title,
        ws_task_number($task['id']) . ' · ' . lang(array('string' => 'Due: {var:1}', 'vars' => $when)),
    );

    if ((string) $channel_name !== '') {
        $lines[] = lang(array('string' => 'Channel: {var:1}', 'vars' => '#' . $channel_name));
    }

    if (in_array((string) $task['priority'], array('high', 'urgent'), true)) {
        $lines[] = lang(array('string' => 'Priority: {var:1}', 'vars' => ws_task_priorities()[$task['priority']]));
    }

    $lines[] = '';
    $lines[] = lang('Open the task:') . ' ' . URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/workspace_tasks.php?task=' . (int) $task['id'];
    $lines[] = '';
    $lines[] = '--';
    $lines[] = lang('You are receiving this because a reminder was set on a task you are on in the workspace.');

    return array(
        'subject' => lang(array('string' => 'Reminder: {var:1}', 'vars' => mb_substr($title, 0, 150))),
        'body'    => implode("\n", $lines),
    );
}

/**
 * Is a claimed reminder still to be sent at $now? The task is open, has a due
 * moment, and that moment is not more than WS_TASK_REMIND_LATE behind: a
 * reminder at the due time, or one the job reaches a little late, still goes.
 *
 * @param array|null $task
 * @param int $now
 * @return bool
 */
function ws_task_reminder_still_worth_sending($task, $now)
{
    if (!is_array($task) || !ws_task_is_open((string) ($task['status'] ?? ''))) {
        return false;
    }

    $due = ws_task_due_at($task);

    return ($due > 0) && ((int) $now <= $due + WS_TASK_REMIND_LATE);
}

/**
 * Whether a claimed reminder that is not sent is taken off instead of kept as
 * sent: whenever the task still exists. It never went, so the drawer must not
 * say it did ("The reminder went on"), and a finished task opened again
 * before its due time is armed anew by ws_task_reminder_sync().
 *
 * @param array|null $task
 * @return bool
 */
function ws_task_reminder_skip_disarms($task)
{
    return is_array($task) && ((int) ($task['id'] ?? 0) > 0);
}

/**
 * Sends the reminders whose time has come: a line in the inbox of each
 * person told, and an e-mail to each of them with an address.
 *
 * @param int $limit
 * @return array sent (reminders that went), skipped, failed (reminders whose
 *               e-mail reached nobody)
 */
function ws_task_reminders_run($limit = WS_TASK_REMIND_BATCH)
{
    $result = array('sent' => 0, 'skipped' => 0, 'failed' => 0);

    ws_meeting_reminders_run($limit);

    if (function_exists('ws_personal_plan_reminders_run')) {
        ws_personal_plan_reminders_run($limit);
    }

    // Before the Workspace's switch is asked: mail is read with it off too.
    if (function_exists('ws_mail_reminders_run')) {
        ws_mail_reminders_run($limit);
    }

    if (!ws_task_reminders_ready() || !ws_enabled()) {
        return $result;
    }

    $now = time();

    foreach ((array) db_values("SELECT id FROM ws_tasks
        WHERE reminded_at = 0 AND remind_at > 0 AND remind_at <= '" . $now . "' AND " . ws_task_live_sql() . "
        ORDER BY remind_at LIMIT " . max(1, (int) $limit)) as $task_id) {

        // Claimed first: a second run that read the same row finds it taken.
        db("UPDATE ws_tasks SET reminded_at = '" . $now . "' WHERE id = '" . (int) $task_id . "' AND reminded_at = 0");

        if (mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        $task = ws_task($task_id);

        if (!ws_task_reminder_still_worth_sending($task, $now)) {
            if (ws_task_reminder_skip_disarms($task)) {
                db("UPDATE ws_tasks SET remind_at = 0, reminded_at = 0 WHERE id = '" . (int) $task_id . "' AND reminded_at = '" . $now . "'");
            }

            $result['skipped']++;
            continue;
        }

        $told = ws_task_notice_user_ids($task);

        if (empty($told)) {
            if (ws_task_reminder_skip_disarms($task)) {
                db("UPDATE ws_tasks SET remind_at = 0, reminded_at = 0 WHERE id = '" . (int) $task_id . "' AND reminded_at = '" . $now . "'");
            }

            $result['skipped']++;
            continue;
        }

        // The inbox line first: it is what wakes a device, and it needs no
        // address.
        foreach ($told as $user_id) {
            ws_notify($user_id, 'task_reminder', array('task_id' => (int) $task['id'], 'actor_id' => 0, 'batch' => true));
        }

        $people = ws_task_reminder_people($task);
        $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;
        $sent = 0;

        foreach ($people as $person) {
            $readable = $channel && ws_can_read_channel(ws_rights_for_id($person['user_id']), $channel);
            $mail = ws_task_reminder_mail($task, $readable ? (string) $channel['name'] : '');
            $ok = email(array(
                'to'                 => $person['email'],
                'from_name'          => defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '',
                'from_email_address' => defined('EMAIL_ADDRESS') ? EMAIL_ADDRESS : '',
                'subject'            => $mail['subject'],
                'format'             => 'plain_text',
                'body'               => $mail['body'],
            ));

            if ($ok !== false) {
                $sent++;
            }
        }

        $result['sent']++;

        if (!empty($people) && ($sent === 0)) {
            $result['failed']++;
            log_activity(lang(array('string' => 'The e-mail reminder of task {var:1} could not be sent.', 'vars' => ws_task_number($task['id']))));
        }
    }

    ws_push_batch_done($result['sent'] > 0);

    return $result;
}

/**
 * The moment a task counts as overdue: its due time when it has one,
 * otherwise WS_TASK_REMIND_DAY_TIME on the day after its due date. 0 without
 * a due date.
 *
 * @param array $task
 * @return int
 */
function ws_task_overdue_at($task)
{
    $date = (string) ($task['due_date'] ?? '');

    if (($date === '') || ($date === '0000-00-00')) {
        return 0;
    }

    if ((string) ($task['due_time'] ?? '') !== '') {
        return ws_task_due_at($task);
    }

    $at = strtotime($date . ' ' . WS_TASK_REMIND_DAY_TIME . ':00 +1 day');

    return ($at === false) ? 0 : (int) $at;
}

/**
 * How far the overdue notices have gone, or null when the mark cannot be kept
 * (cron_runs arrives with 2026.4.2). Read without the db() helpers, which
 * treat a missing table as fatal: the general job asks before anything else
 * of the workspace is loaded.
 *
 * @return int|null 0 before the first run
 */
function ws_task_overdue_mark()
{
    if (!isset(db::$con) || !db::$con) {
        return null;
    }

    $result = @mysqli_query(db::$con, "SELECT last_run_at FROM cron_runs WHERE job_name = '" . WS_TASK_OVERDUE_MARK . "'");

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_row($result);

    return $row ? (int) $row[0] : 0;
}

/**
 * Whether it is time to look for tasks that went overdue. One read of one
 * row; nothing of the workspace needed.
 *
 * @return bool
 */
function ws_task_overdue_due()
{
    $mark = ws_task_overdue_mark();

    return ($mark !== null) && ($mark <= (time() - WS_TASK_OVERDUE_EVERY));
}

/**
 * From when a run acts on the tasks that went overdue: for its events
 * (flows, board rules, scheduled actions) and for its notices to people,
 * each from the last run on, but no further back than its own limit. Pure.
 *
 * @param int $mark how far the last run went
 * @param int $now
 * @return array events, notices (unix times, not included)
 */
function ws_task_overdue_stretch($mark, $now)
{
    return array(
        'events'  => max((int) $mark, (int) $now - WS_TASK_OVERDUE_EVENT_LOOKBACK),
        'notices' => max((int) $mark, (int) $now - WS_TASK_OVERDUE_LOOKBACK),
    );
}

/**
 * Tells the people on each open task that went overdue since the last run.
 *
 * The run claims its stretch of time by moving the mark from where it found
 * it to now; a second run that read the same mark moves nothing and leaves.
 * The first run ever only sets the mark: the tasks already overdue then are
 * not news.
 *
 * @param int $limit
 * @return int tasks told about
 */
function ws_task_overdue_run($limit = WS_TASK_OVERDUE_BATCH)
{
    if (!ws_enabled()) {
        return 0;
    }

    $mark = ws_task_overdue_mark();
    $now = time();

    if (($mark === null) || ($mark > ($now - WS_TASK_OVERDUE_EVERY))) {
        return 0;
    }

    if ($mark === 0) {
        db("INSERT INTO cron_runs (job_name, last_run_at) VALUES ('" . WS_TASK_OVERDUE_MARK . "', '" . $now . "')
            ON DUPLICATE KEY UPDATE last_run_at = IF(last_run_at = 0, VALUES(last_run_at), last_run_at)");

        return 0;
    }

    db("UPDATE cron_runs SET last_run_at = '" . $now . "'
        WHERE job_name = '" . WS_TASK_OVERDUE_MARK . "' AND last_run_at = '" . $mark . "'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return 0;
    }

    $stretch = ws_task_overdue_stretch($mark, $now);
    $from = $stretch['events'];

    // A task without a time goes overdue the morning after its date, so the
    // dates one day before the stretch can hold one too.
    $rows = (array) db_items("SELECT id, creator_id, title, status, channel_id, due_date" . (ws_task_reminders_ready() ? ', due_time' : '') . " FROM ws_tasks
        WHERE status IN ('todo', 'doing', 'waiting') AND " . ws_task_live_sql() . "
        AND due_date >= '" . date('Y-m-d', $from - 86400) . "' AND due_date <= '" . date('Y-m-d', $now) . "'
        ORDER BY due_date, id LIMIT " . max(1, (int) $limit));

    $told = 0;

    foreach ($rows as $task) {
        $at = ws_task_overdue_at($task);

        if (($at <= $from) || ($at > $now)) {
            continue;
        }

        // The scheduled actions waiting for a task to go overdue
        // (watch.php), whether or not anybody is on it to be told.
        if (function_exists('ws_event')) {
            ws_event('workspace.task.overdue', array(
                'id'         => (int) $task['id'],
                'title'      => (string) $task['title'],
                'status'     => (string) $task['status'],
                'channel_id' => (int) $task['channel_id'],
                'due_date'   => (string) $task['due_date'],
            ));
        }

        if ($at <= $stretch['notices']) {
            continue;
        }

        $people = ws_task_notice_user_ids($task);

        foreach ($people as $user_id) {
            ws_notify($user_id, 'task_overdue', array('task_id' => (int) $task['id'], 'actor_id' => 0, 'batch' => true));
        }

        $told += empty($people) ? 0 : 1;
    }

    ws_push_batch_done($told > 0);

    return $told;
}

/**
 * What the task drawer's script is handed.
 *
 * @return array
 */
function ws_task_reminders_js_config()
{
    return array(
        'ready'    => ws_task_reminders_ready(),
        'day_time' => WS_TASK_REMIND_DAY_TIME,
        'max'      => WS_TASK_REMIND_MAX,
    );
}

/**
 * The texts of the reminder box in the task drawer.
 *
 * @return array key => text
 */
function ws_task_reminders_js_strings()
{
    return array(
        'remind_head'         => lang('Time and reminder'),
        'remind_time'         => lang('Due time'),
        'remind_before'       => lang('Remind'),
        'remind_unit_minutes' => lang('minutes before'),
        'remind_unit_hours'   => lang('hours before'),
        'remind_unit_days'    => lang('days before'),
        'remind_each'         => lang('Remind on every repeat'),
        'remind_none'         => lang('Leave the number empty for no reminder.'),
        'remind_needs_due'    => lang('A reminder needs a due date.'),
        'remind_removed_with_due' => lang('The reminder was removed with the due date.'),
        'remind_goes_at'      => ws_js_template('The people on the task are reminded on {var:1}, in their notifications and by e-mail.', 1),
        'remind_goes_now'     => lang('The people on the task are reminded within a few minutes, in their notifications and by e-mail.'),
        'remind_past'         => lang('The task is already due: no reminder will go.'),
        'remind_day_time'     => ws_js_template('No time is set, so {var:1} on the due date is taken.', 1),
        'remind_sent'         => ws_js_template('The reminder went on {var:1}.', 1),
    );
}
