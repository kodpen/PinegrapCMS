<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the bin of tasks (2026.11.0, 11.0.338). A deleted task keeps
 * its row with ws_tasks.deleted_at set; every reader of ws_tasks adds
 * ws_task_live_sql(), so the task leaves every list, count, search, board,
 * calendar, reminder, recurrence and flow until it is brought back. Its
 * running timers are stopped and kept, no reminder goes for it while it is
 * there. After the Recycle Bin's days
 * (config.recycle_retention_days, 30 unset) ws_task_bin_purge(), run by the
 * workspace's recurring job, deletes it for good with its rows; a task whose
 * time is on an invoice stays in the bin.
 *
 * Who may delete: the task's maker, or whoever manages its channel; a
 * personal task (no channel) its maker alone. The same people restore it.
 *
 * Before the step has run nothing here is ready: ws_task_live_sql() reads
 * every task as live and a delete is refused.
 *
 * tests/workspace_task_bin_census_test.php holds every reader of ws_tasks to
 * the gate or to a named reason.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most binned tasks the purge deletes in one run. */
define('WS_TASK_BIN_PURGE_TASKS', 50);

/* ---------------------------------------------------------------------------
   Rules (pure)
   --------------------------------------------------------------------------- */

/**
 * The condition that keeps binned tasks out of a read. Pure.
 *
 * @param string $alias the table's alias in the query, '' for none
 * @param bool   $ready whether ws_tasks.deleted_at exists
 * @return string SQL
 */
function ws_task_live_sql_for($alias, $ready)
{
    if (!$ready) {
        return '1 = 1';
    }

    $alias = preg_replace('/[^A-Za-z0-9_]/', '', (string) $alias);

    return '(' . (($alias !== '') ? $alias . '.' : '') . 'deleted_at = 0)';
}

/**
 * The last moment a task deleted then is kept in the bin. Pure.
 *
 * @param int $deleted_at
 * @param int $days the Recycle Bin's days
 * @return int Unix time
 */
function ws_task_bin_expires_at($deleted_at, $days)
{
    return (int) $deleted_at + (max(1, (int) $days) * 86400);
}

/**
 * May this person delete (or restore) the task, by who they are? The maker;
 * for a channel's task also whoever manages the channel. Pure apart from
 * the channel rule handed in.
 *
 * @param int  $user_id
 * @param array $task
 * @param bool $manages_channel ws_can_manage_channel() on the task's channel
 * @return bool
 */
function ws_task_delete_allowed($user_id, $task, $manages_channel)
{
    if (((int) $user_id <= 0) || !is_array($task)) {
        return false;
    }

    if ((int) ($task['creator_id'] ?? 0) === (int) $user_id) {
        return true;
    }

    return ((int) ($task['channel_id'] ?? 0) > 0) && (bool) $manages_channel;
}

/**
 * The whole days a binned task has left before the sweep takes it, at least
 * 0. Pure.
 *
 * @param int $deleted_at
 * @param int $days the Recycle Bin's days
 * @param int $now
 * @return int
 */
function ws_task_bin_days_left($deleted_at, $days, $now)
{
    return max(0, (int) ceil((ws_task_bin_expires_at($deleted_at, $days) - (int) $now) / 86400));
}

/**
 * Who deleted the task, read from its channel line ("<@user:N> deleted the
 * task …"): the first person tagged, 0 when none. Pure.
 *
 * @param string $body the system line's text
 * @return int user id
 */
function ws_task_bin_deleter_from_line($body)
{
    return preg_match('/<@user:(\d+)>/', (string) $body, $match) ? (int) $match[1] : 0;
}

/* ---------------------------------------------------------------------------
   Readiness and settings
   --------------------------------------------------------------------------- */

/**
 * Has the step that brings the bin run?
 *
 * @return bool
 */
function ws_task_bin_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_tasks', 'deleted_at');
    }

    return $ready;
}

/**
 * The condition every reader of ws_tasks adds: binned tasks are out.
 *
 * @param string $alias the table's alias in the query, '' for none
 * @return string SQL
 */
function ws_task_live_sql($alias = '')
{
    return ws_task_live_sql_for($alias, ws_task_bin_ready());
}

/**
 * The days a deleted task stays in the bin: the Recycle Bin's, 30 unset.
 *
 * @return int
 */
function ws_task_bin_days()
{
    if (function_exists('ws_wtable_bin_days')) {
        return ws_wtable_bin_days();
    }

    $days = pg_schema_has('config', 'recycle_retention_days') ? (int) db_value("SELECT recycle_retention_days FROM config") : 0;

    return ($days > 0) ? $days : 30;
}

/**
 * One binned task, or null for a live or missing one.
 *
 * @param int $task_id
 * @return array|null
 */
function ws_task_binned($task_id)
{
    if (!ws_task_bin_ready() || ((int) $task_id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_tasks WHERE id = '" . (int) $task_id . "' AND deleted_at > 0");

    return is_array($row) ? $row : null;
}

/**
 * Whether a task is in the bin.
 *
 * @param int $task_id
 * @return bool
 */
function ws_task_is_binned($task_id)
{
    return ws_task_binned($task_id) !== null;
}

/**
 * Whether time on a task is on an invoice: such a task is never deleted for
 * good, it stays in the bin.
 *
 * @param int $task_id
 * @return bool
 */
function ws_task_bin_invoiced($task_id)
{
    return (bool) ws_task_bin_invoiced_ids(array($task_id));
}

/**
 * Which of these tasks have time on an invoice.
 *
 * @param int[] $task_ids
 * @return int[]
 */
function ws_task_bin_invoiced_ids($task_ids)
{
    if (empty($task_ids) || !function_exists('ws_task_time_ready') || !ws_task_time_ready()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT DISTINCT task_id FROM ws_task_time
        WHERE task_id IN (" . implode(',', array_map('intval', $task_ids)) . ") AND invoice_id > 0"));
}

/**
 * Who deleted each of these tasks. A personal task is deleted by its maker
 * alone; a channel's task names who did in the line its delete wrote.
 *
 * @param array[] $tasks binned ws_tasks rows
 * @return array task id => user id, 0 when not known
 */
function ws_task_bin_deleters($tasks)
{
    $out = array();
    $of_channels = array();

    foreach ($tasks as $task) {
        $in_channel = ((int) $task['channel_id'] > 0);
        $out[(int) $task['id']] = $in_channel ? 0 : (int) $task['creator_id'];

        if ($in_channel) {
            $of_channels[(int) $task['id']] = $task;
        }
    }

    if (empty($of_channels)) {
        return $out;
    }

    $found = array();

    foreach ((array) db_items("SELECT channel_id, task_id, created_at, body FROM ws_messages
        WHERE channel_id IN (" . implode(',', array_unique(array_map('intval', array_column($of_channels, 'channel_id')))) . ") AND kind = 'system'
        AND task_id IN (" . implode(',', array_keys($of_channels)) . ")
        AND created_at >= '" . min(array_map('intval', array_column($of_channels, 'deleted_at'))) . "' ORDER BY id") as $line) {
        $task_id = (int) $line['task_id'];
        $task = $of_channels[$task_id];

        // The first line of its own channel since it was deleted.
        if (!isset($found[$task_id]) && ((int) $line['channel_id'] === (int) $task['channel_id']) && ((int) $line['created_at'] >= (int) $task['deleted_at'])) {
            $found[$task_id] = true;
            $out[$task_id] = ws_task_bin_deleter_from_line((string) $line['body']);
        }
    }

    return $out;
}

/**
 * May the person delete the task, for the menus: the rule of
 * ws_task_delete_check() without the refusal's words; who manages each
 * channel is asked once a request.
 *
 * @param array $viewer
 * @param array $task a ws_tasks row or a brief (creator_id, channel_id)
 * @return bool
 */
function ws_task_can_delete($viewer, $task)
{
    static $manages = array();

    if (!ws_task_bin_ready() || !is_array($task)) {
        return false;
    }

    $channel_id = (int) ($task['channel_id'] ?? 0);
    $key = (int) ($viewer['id'] ?? 0) . ':' . $channel_id;

    if (($channel_id > 0) && !isset($manages[$key])) {
        $manages[$key] = ws_can_manage_channel($viewer, ws_channel($channel_id));
    }

    return ws_task_delete_allowed((int) ($viewer['id'] ?? 0), $task, ($channel_id > 0) && $manages[$key]);
}

/**
 * The condition that narrows a read of the bin to the tasks the person may
 * bring back: their own, and every one of a channel they manage. In the read
 * itself, so other people's binned tasks never fill its limit.
 *
 * @param array  $viewer
 * @param string $alias the table's alias in the query, '' for none
 * @return string SQL
 */
function ws_task_bin_mine_sql($viewer, $alias = '')
{
    $managed = array();
    $channel_ids = (array) db_values("SELECT DISTINCT channel_id FROM ws_tasks WHERE deleted_at > 0 AND channel_id > 0");
    $before = ws_tasks_ahead($viewer, array_map(function ($channel_id) {
        return array('id' => 0, 'channel_id' => $channel_id);
    }, $channel_ids), null, false);

    foreach ($channel_ids as $channel_id) {
        if (ws_task_can_delete($viewer, array('creator_id' => 0, 'channel_id' => (int) $channel_id))) {
            $managed[] = (int) $channel_id;
        }
    }

    ws_tasks_ahead_end($before);

    return ws_task_bin_mine_sql_for((int) $viewer['id'], $managed, $alias);
}

/**
 * ws_task_bin_mine_sql() with the channels the person manages handed in. Pure.
 *
 * @param int    $user_id
 * @param int[]  $managed
 * @param string $alias
 * @return string SQL
 */
function ws_task_bin_mine_sql_for($user_id, $managed, $alias = '')
{
    $prefix = ($alias !== '') ? $alias . '.' : '';
    $managed = array_values(array_filter(array_map('intval', (array) $managed)));

    return '(' . $prefix . "creator_id = '" . (int) $user_id . "'"
        . (empty($managed) ? '' : ' OR ' . $prefix . 'channel_id IN (' . implode(',', $managed) . ')') . ')';
}

/**
 * How many tasks "Deleted tasks" lists for the person (ws_task_bin_list()):
 * their own binned tasks, and every binned task of a channel they manage.
 *
 * @param array $viewer
 * @return int
 */
function ws_task_bin_count($viewer)
{
    if (!ws_task_bin_ready()) {
        return 0;
    }

    // The view lists at most 200 tasks.
    return min(200, (int) db_value("SELECT COUNT(*) FROM ws_tasks WHERE deleted_at > 0 AND " . ws_task_bin_mine_sql($viewer)));
}

/**
 * The "Deleted tasks" view: the binned tasks the person may bring back,
 * the last deleted first, with who deleted them, when, and the days left.
 * channel_id narrows it to one channel's tasks.
 *
 * @param array $viewer
 * @param int   $channel_id 0 for every task the person may bring back
 * @return array[] id, number, title, channel, deleted_by, deleted_label, days_left, can_purge
 */
function ws_task_bin_list($viewer, $channel_id = 0)
{
    if (!ws_task_bin_ready()) {
        return array();
    }

    $where = ((int) $channel_id > 0) ? " AND channel_id = '" . (int) $channel_id . "'" : '';
    $days = ws_task_bin_days();
    $now = time();
    $rows = (array) db_items("SELECT * FROM ws_tasks WHERE deleted_at > 0 AND " . ws_task_bin_mine_sql($viewer) . $where . " ORDER BY deleted_at DESC, id DESC LIMIT 500");
    $before = ws_tasks_ahead($viewer, $rows, ws_task_assignees_map(array_column($rows, 'id')), false);
    $tasks = array();

    foreach ($rows as $task) {
        if (ws_task_restore_check($viewer, $task)['ok']) {
            $tasks[] = $task;
        }

        if (count($tasks) >= 200) {
            break;
        }
    }

    $deleters = ws_task_bin_deleters($tasks);
    $invoiced = ws_task_bin_invoiced_ids(array_column($tasks, 'id'));
    $people = ws_people($deleters);
    $out = array();

    foreach ($tasks as $task) {
        $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;

        $out[] = array(
            'id'            => (int) $task['id'],
            'number'        => ws_task_number($task['id']),
            'title'         => (string) $task['title'],
            'channel'       => ($channel && ws_can_read_channel($viewer, $channel)) ? (string) $channel['name'] : '',
            'deleted_by'    => (string) ($people[$deleters[(int) $task['id']]]['name'] ?? ''),
            'deleted_label' => ws_time_label($task['deleted_at']),
            'days_left'     => ws_task_bin_days_left($task['deleted_at'], $days, $now),
            'can_purge'     => !in_array((int) $task['id'], $invoiced, true),
        );
    }

    ws_tasks_ahead_end($before);

    return $out;
}

/* ---------------------------------------------------------------------------
   Delete and restore
   --------------------------------------------------------------------------- */

/**
 * A refusal in the shape of the task writers.
 *
 * @param string $code
 * @param string $error the person's words
 * @param int    $status
 * @return array ok, error, code, status
 */
function ws_task_bin_refusal($code, $error, $status)
{
    return array('ok' => false, 'error' => (string) $error, 'code' => (string) $code, 'status' => (int) $status);
}

/**
 * May the person delete the task? Shared by the panel and the API's dry run.
 *
 * @param array      $viewer
 * @param array|null $task a live task (ws_task())
 * @param bool       $undo see ws_task_delete()
 * @return array ok, error, code, status
 */
function ws_task_delete_check($viewer, $task, $undo = false)
{
    if (!ws_task_bin_ready()) {
        return ws_task_bin_refusal('not_ready', lang('This needs the latest database upgrade.'), 503);
    }

    if (!is_array($task) || ((int) ($task['deleted_at'] ?? 0) > 0) || !ws_can_see_task($viewer, $task)) {
        return ws_task_bin_refusal('not_found', lang('This task no longer exists.'), 404);
    }

    $manages = ((int) $task['channel_id'] > 0) && ws_can_manage_channel($viewer, ws_channel($task['channel_id']));

    if (!$undo && !ws_task_delete_allowed((int) $viewer['id'], $task, $manages)) {
        return ws_task_bin_refusal('forbidden', lang('Only who made this task or manages its channel can delete it.'), 403);
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'status' => 200);
}

/**
 * What deleting the newest copy of a running repeat does to the copies after
 * it, for the question before the delete; '' for any other task. Pure.
 *
 * @param int        $task_id
 * @param array|null $series ws_task_recurrences row of the task
 * @return string
 */
function ws_task_bin_repeat_line($task_id, $series)
{
    if (!$series || ((string) $series['status'] !== 'active') || ((int) $series['last_task_id'] !== (int) $task_id)) {
        return '';
    }

    return lang('This task repeats: no next copy is made while it is deleted, and the repeat ends when it is deleted for good. To skip only this copy, set it to Cancelled instead.');
}

/**
 * Put a task in the bin. Its running timers stop and keep what they counted;
 * a line in its channel and on the Site Log says who deleted it.
 *
 * @param array $viewer
 * @param array $task
 * @param bool  $undo  the Undo of the change that made it: the caller asked
 *                     who may (change_made_undo.php), not who made the task
 * @return array ok, error, code, status
 */
function ws_task_delete($viewer, $task, $undo = false)
{
    $check = ws_task_delete_check($viewer, $task, $undo);

    if (!$check['ok']) {
        return $check;
    }

    $now = time();

    // Timers first, while ws_task_time_close() still reads the task live. The
    // person of a forgotten one is told when the task comes back: in the bin
    // its time is neither billed nor open to a correction.
    if (function_exists('ws_task_time_ready') && ws_task_time_ready() && function_exists('ws_task_time_close')) {
        foreach ((array) db_items("SELECT * FROM ws_task_time WHERE task_id = '" . (int) $task['id'] . "' AND minutes = 0 AND started_at > 0") as $row) {
            ws_task_time_close($row, null, false);
        }
    }

    db("UPDATE ws_tasks SET deleted_at = '" . $now . "', updated_at = '" . $now . "' WHERE id = '" . (int) $task['id'] . "' AND deleted_at = 0");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return ws_task_bin_refusal('not_found', lang('This task no longer exists.'), 404);
    }

    // The reminder's columns stay as they are: the reminder run reads no
    // binned task, and a reminder that already went must not go again after a
    // restore, which works its moment out again (ws_task_reminder_sync()).

    ws_task_bin_settle($task, true);
    ws_task_bin_history($viewer, $task, 'deleted');

    // Announced to the webhook subscribers in the shape of the other task
    // events, with who deleted it.
    if (function_exists('pg_announce') && function_exists('ws_task_event_payload')) {
        pg_announce('workspace.task.deleted', ws_task_event_payload($task, ws_task_assignee_ids($task['id'])) + array('by' => (int) $viewer['id']));
    }

    return $check;
}

/**
 * May the person bring the task back? The same people who may delete it.
 *
 * @param array      $viewer
 * @param array|null $task a binned task (ws_task_binned())
 * @return array ok, error, code, status
 */
function ws_task_restore_check($viewer, $task)
{
    if (!ws_task_bin_ready()) {
        return ws_task_bin_refusal('not_ready', lang('This needs the latest database upgrade.'), 503);
    }

    if (!is_array($task) || ((int) ($task['deleted_at'] ?? 0) <= 0) || !ws_can_see_task($viewer, $task)) {
        return ws_task_bin_refusal('not_found', lang('This task no longer exists.'), 404);
    }

    $manages = ((int) $task['channel_id'] > 0) && ws_can_manage_channel($viewer, ws_channel($task['channel_id']));

    if (!ws_task_delete_allowed((int) $viewer['id'], $task, $manages)) {
        return ws_task_bin_refusal('forbidden', lang('Only who made this task or manages its channel can delete it.'), 403);
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'status' => 200);
}

/**
 * Bring a binned task back as it was; a reminder still to come goes at its
 * moment, one that already went does not go again.
 *
 * @param array $viewer
 * @param array $task
 * @return array ok, error, code, status
 */
function ws_task_restore($viewer, $task)
{
    $check = ws_task_restore_check($viewer, $task);

    if (!$check['ok']) {
        return $check;
    }

    db("UPDATE ws_tasks SET deleted_at = 0, updated_at = '" . time() . "' WHERE id = '" . (int) $task['id'] . "' AND deleted_at > 0");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return ws_task_bin_refusal('not_found', lang('This task no longer exists.'), 404);
    }

    if (function_exists('ws_task_reminder_sync')) {
        ws_task_reminder_sync($task['id']);
    }

    ws_task_bin_settle($task, false);

    if (function_exists('ws_task_time_tell_restored')) {
        ws_task_time_tell_restored($task['id']);
    }

    ws_task_bin_history($viewer, $task, 'restored');

    if (function_exists('pg_announce') && function_exists('ws_task_event_payload')) {
        pg_announce('workspace.task.restored', ws_task_event_payload($task, ws_task_assignee_ids($task['id'])) + array('by' => (int) $viewer['id']));
    }

    return $check;
}

/**
 * What stands on other rows about a task that went to the bin or came back:
 * its card is drawn again in the channels open on a screen, its parent's
 * checklist is counted again, and its inbox lines leave the badges or are
 * there again.
 *
 * @param array $task
 * @param bool  $binned true after a delete, false after a restore
 */
function ws_task_bin_settle($task, $binned)
{
    $task_id = (int) $task['id'];

    // The sync sends a touched message again (ws_message_touch()).
    if (function_exists('ws_interact_ready') && ws_interact_ready()) {
        db("UPDATE ws_messages SET touched_at = '" . time() . "'
            WHERE channel_id = '" . (int) $task['channel_id'] . "' AND kind = 'task' AND task_id = '" . $task_id . "'");

        // The card of a task made in a discussion or moved to another channel.
        if ((int) ($task['source_message_id'] ?? 0) > 0) {
            ws_message_touch((int) $task['source_message_id']);
        }

        // The messages it was made from (talk_work.php).
        if (function_exists('ws_task_sources_touch')) {
            ws_task_sources_touch($task_id);
        }
    }

    if (((int) ($task['parent_task_id'] ?? 0) > 0) && function_exists('ws_task_progress_refresh')) {
        ws_task_progress_refresh((int) $task['parent_task_id']);
    }

    if (function_exists('ws_inbox_task_binned')) {
        ws_inbox_task_binned($task_id, $binned);
    }
}

/**
 * The line of a delete or a restore: in the task's channel, tied to the
 * task, and on the Site Log. The title is written out, as the task's own
 * tag reads as gone while it is in the bin.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $what deleted | restored
 */
function ws_task_bin_history($viewer, $task, $what)
{
    $title = (string) $task['title'];
    $number = ws_task_number($task['id']);

    if (((int) $task['channel_id'] > 0) && function_exists('ws_message_system')) {
        ws_message_system($task['channel_id'], lang(array(
            'string' => ($what === 'restored') ? '{var:1} restored the task {var:2}' : '{var:1} deleted the task {var:2}',
            'vars'   => array('<@user:' . (int) $viewer['id'] . '>', $number . ' ' . $title),
        )), $task['id']);
    }

    if (function_exists('log_activity')) {
        log_activity(lang(array(
            'string' => ($what === 'restored') ? 'workspace task ({var:1}) was restored from the bin' : 'workspace task ({var:1}) was deleted to the bin',
            'vars'   => $number,
        )), (string) ($_SESSION['sessionusername'] ?? ($viewer['username'] ?? '')));
    }
}

/* ---------------------------------------------------------------------------
   The purge
   --------------------------------------------------------------------------- */

/**
 * Delete one binned task for good with its rows: people, checklist, labels,
 * links both ways, notes, tags, time not on an invoice; a series whose last
 * copy it was ends. A task with time on an invoice is kept and false
 * returned.
 *
 * @param int $task_id
 * @return bool whether it was deleted
 */
function ws_task_delete_final($task_id)
{
    $task_id = (int) $task_id;

    if (ws_task_bin_invoiced($task_id)) {
        return false;
    }

    $task = ws_task_binned($task_id);

    if (!$task) {
        return false;
    }

    // The task goes first, so a request stopped halfway leaves nothing
    // anybody reaches.
    db("DELETE FROM ws_tasks WHERE id = '" . $task_id . "' AND deleted_at > 0");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    db("DELETE FROM ws_task_assignees WHERE task_id = '" . $task_id . "'");
    db("DELETE FROM ws_task_labels WHERE task_id = '" . $task_id . "'");
    db("DELETE FROM ws_task_links WHERE task_id = '" . $task_id . "' OR blocked_by_task_id = '" . $task_id . "'");
    db("DELETE FROM ws_task_notes WHERE task_id = '" . $task_id . "'");
    db("DELETE FROM ws_refs WHERE source_type = 'task' AND source_id = '" . $task_id . "'");

    // Its sub-tasks stay tasks of their own, part of nothing.
    if (function_exists('ws_subtasks_ready') && ws_subtasks_ready()) {
        db("UPDATE ws_tasks SET parent_task_id = 0 WHERE parent_task_id = '" . $task_id . "'");
    }

    if (function_exists('ws_inbox_delete')) {
        ws_inbox_delete("task_id = '" . $task_id . "'");
    }

    if (pg_schema_has('ws_task_checks')) {
        db("DELETE FROM ws_task_checks WHERE task_id = '" . $task_id . "'");
    }

    if (function_exists('ws_task_time_ready') && ws_task_time_ready()) {
        db("DELETE FROM ws_task_time WHERE task_id = '" . $task_id . "' AND invoice_id = 0");
    }

    // A series whose newest copy this was makes no more copies.
    if (function_exists('ws_recurrence_ready') && ws_recurrence_ready() && ((int) ($task['recurrence_id'] ?? 0) > 0)) {
        $series = ws_recurrence((int) $task['recurrence_id']);

        if ($series && ((int) $series['last_task_id'] === $task_id)) {
            ws_recurrence_close($series, 'stopped', 0);
        }
    }

    return true;
}

/**
 * "Delete for good" in a row of "Deleted tasks": the same people who may
 * bring the task back; a task with time on an invoice stays in the bin.
 *
 * @param array      $viewer
 * @param array|null $task a binned task (ws_task_binned())
 * @return array ok, error, code, status
 */
function ws_task_purge($viewer, $task)
{
    $check = ws_task_restore_check($viewer, $task);

    if (!$check['ok']) {
        return $check;
    }

    if (ws_task_bin_invoiced($task['id'])) {
        return ws_task_bin_refusal('invoiced', lang('Time on this task is on an invoice, so it stays in the bin.'), 409);
    }

    if (!ws_task_delete_final($task['id'])) {
        return ws_task_bin_refusal('not_found', lang('This task no longer exists.'), 404);
    }

    if (function_exists('log_activity')) {
        log_activity(lang(array(
            'string' => 'workspace task ({var:1}) was deleted for good',
            'vars'   => ws_task_number($task['id']),
        )), (string) ($_SESSION['sessionusername'] ?? ($viewer['username'] ?? '')));
    }

    return $check;
}

/**
 * Delete for good what has been in the bin longer than the Recycle Bin's
 * days, the oldest first, a bounded number a run. A task with time on an
 * invoice stays. Run by the workspace's recurring job.
 *
 * @param int $limit
 * @return int how many tasks were deleted
 */
function ws_task_bin_purge($limit = WS_TASK_BIN_PURGE_TASKS)
{
    if (!ws_task_bin_ready()) {
        return 0;
    }

    $cutoff = time() - (ws_task_bin_days() * 86400);
    $purged = 0;

    // Invoiced ones stay in the bin for good: they are skipped in the read
    // so they never hold the batch.
    $invoiced = (function_exists('ws_task_time_ready') && ws_task_time_ready())
        ? " AND NOT EXISTS (SELECT 1 FROM ws_task_time tt WHERE tt.task_id = ws_tasks.id AND tt.invoice_id > 0)"
        : '';

    foreach ((array) db_values("SELECT id FROM ws_tasks WHERE deleted_at > 0 AND deleted_at < '" . (int) $cutoff . "'" . $invoiced . "
            ORDER BY deleted_at, id LIMIT " . max(1, (int) $limit)) as $task_id) {
        if (ws_task_delete_final((int) $task_id)) {
            $purged++;
        }
    }

    return $purged;
}
