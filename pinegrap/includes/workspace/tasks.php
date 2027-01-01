<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - tasks: a piece of work with the people on it, a department,
 * dates, an estimate and the records it is about.
 *
 * A task can have several people on it. The estimate is each person's share
 * of the effort, not a sum to divide between them: three people spending an
 * afternoon on a stand at a fair is an afternoon on each of their boards.
 *
 * Every write goes through the functions here - the screens, the commands
 * typed into a channel and the external API alike - so the notifications, the
 * reverse index of tags and the announced events are the same whichever door
 * the change came through.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How a typed date is read (typed_date.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/typed_date.php');
// A channel's own task fields and their values (task_fields.php).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_fields.php');

/**
 * The task number people say and type: "G-42" in Turkish, "T-42" otherwise.
 *
 * @param int $task_id
 * @return string
 */
function ws_task_number($task_id)
{
    return lang('T') . '-' . (int) $task_id;
}

/**
 * @return array status => label
 */
function ws_task_statuses()
{
    return array(
        'todo'      => lang('To do'),
        'doing'     => lang('In progress'),
        'waiting'   => lang('Waiting'),
        'done'      => lang('Done'),
        'cancelled' => lang('Cancelled'),
    );
}

/**
 * @param string $status
 * @return string
 */
function ws_task_status_label($status)
{
    $statuses = ws_task_statuses();

    return $statuses[$status] ?? (string) $status;
}

/**
 * @return array priority => label
 */
function ws_task_priorities()
{
    return array(
        'low'    => lang('Low'),
        'normal' => lang('Normal'),
        'high'   => lang('High'),
        'urgent' => lang('Urgent'),
    );
}

/**
 * Is the task still on somebody's plate?
 *
 * @param string $status
 * @return bool
 */
function ws_task_is_open($status)
{
    return in_array($status, array('todo', 'doing', 'waiting'), true);
}

/**
 * The query counting a person's open tasks (todo, doing, waiting) assigned
 * to them: all of them, the overdue ones and the ones due today or before.
 * A 0000-00-00 due date is no due date.
 *
 * @param int    $user_id
 * @param string $today   Y-m-d; anything else is read as today
 * @return string
 */
function ws_tasks_due_counts_sql($user_id, $today)
{
    $today = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $today) ? (string) $today : date('Y-m-d');

    return "SELECT COUNT(*) AS open_count,
            SUM(t.due_date > '0000-00-00' AND t.due_date < '" . $today . "') AS overdue_count,
            SUM(t.due_date > '0000-00-00' AND t.due_date <= '" . $today . "') AS due_count
        FROM ws_tasks t
        INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . (int) $user_id . "'
        WHERE t.status IN ('todo', 'doing', 'waiting') AND " . ws_task_live_sql('t');
}

/**
 * A person's open tasks counted: Today's "Today and overdue" card and the
 * count on My Tasks in the Workspace list read the same numbers.
 *
 * @param int    $user_id
 * @param string $today Y-m-d, '' for today
 * @return array open, overdue, due (due today or before)
 */
function ws_tasks_due_counts($user_id, $today = '')
{
    $row = db_item(ws_tasks_due_counts_sql($user_id, ($today !== '') ? $today : date('Y-m-d')));

    return array(
        'open'    => (int) ($row['open_count'] ?? 0),
        'overdue' => (int) ($row['overdue_count'] ?? 0),
        'due'     => (int) ($row['due_count'] ?? 0),
    );
}

/**
 * One task row.
 *
 * @param int $task_id
 * @return array|null
 */
function ws_task($task_id)
{
    $ahead = ws_row_ahead('task', $task_id);

    if ($ahead !== false) {
        return $ahead;
    }

    $row = db_item("SELECT * FROM ws_tasks WHERE id = '" . (int) $task_id . "' AND " . ws_task_live_sql());

    return is_array($row) ? $row : null;
}

/**
 * The people on a set of tasks, in one query.
 *
 * @param int[] $task_ids
 * @return array task id => int[] user ids
 */
function ws_task_assignees_map($task_ids)
{
    $ids = array();

    foreach ((array) $task_ids as $task_id) {
        if ((int) $task_id > 0) {
            $ids[(int) $task_id] = (int) $task_id;
        }
    }

    $out = array();

    if (empty($ids)) {
        return $out;
    }

    foreach ((array) db_items("SELECT task_id, user_id FROM ws_task_assignees
        WHERE task_id IN (" . implode(',', $ids) . ") ORDER BY assigned_at, user_id") as $row) {
        $out[(int) $row['task_id']][] = (int) $row['user_id'];
    }

    return $out;
}

/**
 * A due date as a person reads it: "Today", "Tomorrow", "Fri 26.09", with
 * the year when it is not the reader's ("Mon 04.01.2027"), and "overdue"
 * when it has passed.
 *
 * @param array  $task
 * @param string $today Y-m-d, the reader's day (ws_task_reader_today());
 *                      anything else is read as the site's today
 * @param bool   $words the month in words (ws_day_words()), for the answer to
 *                      a date somebody typed
 * @return string
 */
function ws_task_due_label($task, $today = '', $words = false)
{
    $due = (string) ($task['due_date'] ?? '');

    if (($due === '') || ($due === '0000-00-00')) {
        return lang('No due date');
    }

    $today = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $today) ? (string) $today : date('Y-m-d');

    if ($due === $today) {
        $label = lang('Today');
    } elseif ($due === gmdate('Y-m-d', strtotime($today . ' 12:00:00 UTC') + 86400)) {
        $label = lang('Tomorrow');
    } else {
        $label = $words ? ws_day_words($due) : ws_mail_invitation_day($due, substr($today, 0, 4));
    }

    // The time on the due date, where the task has one (reminders.php).
    if ((string) ($task['due_time'] ?? '') !== '') {
        $label .= ' ' . ws_scheduled_clock_text(substr((string) $task['due_time'], 0, 5));
    }

    if (($due < $today) && ws_task_is_open($task['status'] ?? 'todo')) {
        $label = lang(array('string' => '{var:1} (overdue)', 'vars' => $label));
    }

    return $label;
}

/**
 * Is an open task past its due date? A 0000-00-00 due date is no due date.
 * Pure.
 *
 * @param string|null $due    Y-m-d
 * @param string      $status
 * @param string      $today  Y-m-d
 * @return bool
 */
function ws_task_is_overdue($due, $status, $today)
{
    $due = (string) $due;

    return ($due !== '') && ($due !== '0000-00-00') && ($due < (string) $today) && ws_task_is_open((string) $status);
}

/**
 * The date group a task stands under on My Tasks: past its due date, due
 * today, due by the last day of this week, due after it, or without a due
 * date. Whether the task is open does not matter here. Pure.
 *
 * @param string|null $due       Y-m-d; empty or 0000-00-00 is no due date
 * @param string      $today     Y-m-d, the reader's day
 * @param int         $first_day the day the week starts on, 0 (Sunday) to 6
 *                               (pg_list_period_week_first_day()); anything
 *                               else is read as Monday
 * @return string overdue, today, week, later or none
 */
function ws_task_due_group($due, $today, $first_day)
{
    $due = (string) $due;
    $today = (string) $today;

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) || ($due === '0000-00-00')) {
        return 'none';
    }

    if ($due < $today) {
        return 'overdue';
    }

    if ($due === $today) {
        return 'today';
    }

    $first_day = (int) $first_day;

    if (($first_day < 0) || ($first_day > 6)) {
        $first_day = 1;
    }

    // Noon UTC keeps the day arithmetic off any daylight saving change.
    $noon = strtotime($today . ' 12:00:00 UTC');
    $left = ($first_day + 6 - (int) gmdate('w', $noon)) % 7;

    return ($due <= gmdate('Y-m-d', $noon + ($left * 86400))) ? 'week' : 'later';
}

/**
 * The last due date "coming up" reaches: so many days after the reader's
 * day, so My Tasks' "Urgent, due within a week" counts from the same day as
 * its date groups and Overdue. Pure but for the site's day it falls back on.
 *
 * @param int    $days  days ahead
 * @param string $today Y-m-d, the reader's day; anything else is the site's
 * @return string Y-m-d
 */
function ws_tasks_soon_last_day($days, $today)
{
    $today = (string) $today;

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $today)) {
        return date('Y-m-d', strtotime('+' . (int) $days . ' days'));
    }

    // Noon UTC keeps the day arithmetic off any daylight saving change.
    return gmdate('Y-m-d', strtotime($today . ' 12:00:00 UTC') + ((int) $days * 86400));
}

/**
 * The day a moment falls on in a time zone. Pure.
 *
 * @param int    $timestamp
 * @param string $zone      a zone name; '' or an unknown one is the default
 *                          zone (pg_timezone_object())
 * @return string Y-m-d
 */
function ws_task_day_in_zone($timestamp, $zone)
{
    $date = new DateTime('@' . (int) $timestamp);
    $date->setTimezone(pg_timezone_object((string) $zone));

    return $date->format('Y-m-d');
}

/**
 * Today where the reader is: their own time zone when they have one, else
 * the site's, as times on panel screens are drawn
 * (pg_time_uses_user_zone()).
 *
 * @return string Y-m-d
 */
function ws_task_reader_today()
{
    return ws_task_day_in_zone(time(), pg_time_uses_user_zone(array()) ? (string) USER_TIMEZONE : '');
}

/**
 * The hour of the reader's own clock, 0 to 23, for a greeting: their time
 * zone when they have one, else the site's.
 *
 * @param int|null $now unix time, now when null
 * @return int
 */
function ws_task_reader_hour($now = null)
{
    $date = new DateTime('@' . (int) (($now === null) ? time() : $now));
    $date->setTimezone(pg_timezone_object(pg_time_uses_user_zone(array()) ? (string) USER_TIMEZONE : (string) date_default_timezone_get()));

    return (int) $date->format('G');
}

/**
 * Today where a person is, who need not be the one signed in: a line of the
 * bell or a push is worded for its reader, whoever's request wrote it.
 *
 * @param int $user_id
 * @return string Y-m-d, the site's day for a person with no time zone
 */
function ws_task_today_of($user_id)
{
    if (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID') && ((int) USER_ID === (int) $user_id)) {
        return ws_task_reader_today();
    }

    return ws_task_day_in_zone(time(), (string) db_value("SELECT timezone FROM user WHERE user_id = '" . (int) $user_id . "'"));
}

/**
 * A task as a panel answers it to the person who asked: its due text and
 * "overdue" by their own day, as in the list the answer is drawn into.
 *
 * @param array $task ws_tasks row
 * @return array ws_task_brief()
 */
function ws_task_brief_reader($task)
{
    return ws_task_brief(array('_ws_today' => ws_task_reader_today()) + $task, ws_task_assignee_ids($task['id']));
}

/**
 * Task rows with what ws_task_brief() reads beside the row handed in, read
 * for all of them at once: the time spent, the open tasks they wait for,
 * the proposals waiting, labels, files, fields and parents.
 *
 * @param array[] $rows ws_tasks rows
 * @return array[]
 */
function ws_tasks_with_parts($rows)
{
    $rows = (array) $rows;
    $ids = array_map('intval', array_column($rows, 'id'));
    $times = ws_task_time_totals($ids);
    $blockers = ws_task_links_open_map($ids);
    $waiting = ws_task_delegation_waiting_map($ids);
    $labels = ws_task_labels_map($ids);
    ws_task_app_names(array_column($rows, 'app_id'));
    $files = ws_task_files_count_map($ids);
    $parents = ws_subtask_live_parents($rows);
    $rows = ws_tasks_with_field_lines($rows);

    foreach ($rows as $index => $row) {
        $task_id = (int) $row['id'];
        $rows[$index]['_ws_time'] = $times[$task_id] ?? 0;
        $rows[$index]['_ws_blockers'] = $blockers[$task_id] ?? array();
        $rows[$index]['_ws_waiting'] = $waiting[$task_id] ?? 0;
        $rows[$index]['_ws_labels'] = $labels[$task_id] ?? array();
        $rows[$index]['_ws_files'] = $files[$task_id] ?? 0;
        $rows[$index]['_ws_parents'] = $parents;
    }

    return $rows;
}

/**
 * Reads what a list of tasks asks of each of its channels - the rows, the
 * reader's memberships, the columns and the task fields - one query a kind,
 * so that asking task by task reads nothing more. The rules are asked as
 * ever. Only while none of it is written; ws_tasks_ahead_end() ends it.
 *
 * @param array      $viewer
 * @param array[]    $rows      ws_tasks rows
 * @param array|null $assignees ws_task_assignees_map() of the rows, for a
 *                              caller that asks for the people of each task
 *                              by its number
 * @param bool       $drawn     false for a caller that asks who may see the
 *                              tasks and draws no column and no field
 * @return array what ws_tasks_ahead_end() puts back
 */
function ws_tasks_ahead($viewer, $rows, $assignees = null, $drawn = true)
{
    $store = &ws_rows_ahead_store();
    $before = array('store' => $store, 'channels' => ws_channel_rows_held());

    // Nobody outside the team sees a task: nothing is read for them.
    if (empty($viewer['member']) || empty($rows)) {
        return $before;
    }

    if ($assignees !== null) {
        ws_rows_ahead_keep('task_people', array_column($rows, 'id'), $assignees, array());
    }

    $of_tasks = ws_rows_ahead_ids(array_column($rows, 'channel_id'));
    $channel_ids = $of_tasks;

    if (empty($of_tasks)) {
        return $before;
    }

    $channels = ws_channels_by_ids($of_tasks);
    $held = &ws_channel_rows_held();
    $held = $channels + $held;

    // A discussion is read by whoever reads the channel it is about.
    $threads = array_keys(array_filter($channels, function ($channel) {
        return $channel['kind'] === 'thread';
    }));

    if ($threads && function_exists('ws_threads_ready') && ws_threads_ready()) {
        $threads = ws_rows_ahead_read('thread', "SELECT * FROM ws_threads", 'channel_id', $threads, '', 'channel_id');
        $channel_ids = ws_rows_ahead_ids(array_merge($channel_ids, array_column($threads, 'parent_channel_id')));
    }

    ws_channels_hold($channel_ids, (int) $viewer['id']);
    ws_rows_ahead_keep('channel', array_diff($channel_ids, array_keys($held)), array());

    if ($drawn) {
        ws_channel_stages_read($of_tasks);
        ws_task_fields_read($of_tasks);
    }

    return $before;
}

/**
 * Forgets what ws_tasks_ahead() read: from here on each row is read as
 * before it.
 *
 * @param array $before ws_tasks_ahead()
 */
function ws_tasks_ahead_end($before)
{
    $store = &ws_rows_ahead_store();
    $held = &ws_channel_rows_held();
    $store = $before['store'];
    $held = $before['channels'];
}

/**
 * The shape a task has in lists, on the board and in the API.
 *
 * @param array $task
 * @param int[] $assignees
 * @return array
 */
function ws_task_brief($task, $assignees)
{
    $people = ws_people($assignees);
    $due = (string) ($task['due_date'] ?? '');
    $start = (string) ($task['start_date'] ?? '');

    // The reader's day, where a list hands it in (ws_tasks_list()'s today).
    $today = (string) ($task['_ws_today'] ?? '');

    // The time spent (task_time.php) and the open tasks it waits for
    // (task_links.php); a list hands both in, worked out for all its rows.
    $time = array_key_exists('_ws_time', $task) ? (int) $task['_ws_time'] : (int) (ws_task_time_totals(array($task['id']))[(int) $task['id']] ?? 0);
    $blockers = array_key_exists('_ws_blockers', $task) ? (array) $task['_ws_blockers'] : (ws_task_links_open_map(array($task['id']))[(int) $task['id']] ?? array());
    $waiting = array_key_exists('_ws_waiting', $task) ? (int) $task['_ws_waiting'] : (int) (ws_task_delegation_waiting_map(array($task['id']))[(int) $task['id']] ?? 0);
    // Its labels (labels.php); a list hands them in, read for all its rows.
    $labels = array_key_exists('_ws_labels', $task) ? (array) $task['_ws_labels'] : (ws_task_labels_map(array($task['id']))[(int) $task['id']] ?? array());

    // The application that created it (ws_tasks.app_id, 0 before the upgrade).
    $app_id = (int) ($task['app_id'] ?? 0);
    $app = ws_task_app_present($app_id, ($app_id > 0) ? ws_task_app_names(array($app_id)) : array());

    return array(
        'id'               => (int) $task['id'],
        'number'           => ws_task_number($task['id']),
        'title'            => (string) $task['title'],
        'status'           => (string) $task['status'],
        'status_label'     => ws_task_status_label($task['status']),
        'priority'         => (string) $task['priority'],
        'open'             => ws_task_is_open($task['status']),
        'start_date'       => ($start !== '' && $start !== '0000-00-00') ? $start : null,
        'due_date'         => ($due !== '' && $due !== '0000-00-00') ? $due : null,
        'due_label'        => ws_task_due_label($task, $today),
        'overdue'          => ws_task_is_overdue($due, $task['status'], ($today !== '') ? $today : date('Y-m-d')),
        'estimate_minutes' => (int) $task['estimate_minutes'],
        'estimate_label'   => ((int) $task['estimate_minutes'] > 0) ? ws_minutes_label($task['estimate_minutes']) : '',
        'department_id'    => (int) $task['department_id'],
        'channel_id'       => (int) $task['channel_id'],
        'creator_id'       => (int) $task['creator_id'],
        'created_by_app'   => $app,
        'made_by_label'    => ws_task_app_label($app),
        // A copy of a repeating task (includes/workspace/recurrence.php).
        'recurring'        => ((int) ($task['recurrence_id'] ?? 0) > 0),
        'assignees'        => array_values($people),
        'url'              => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_tasks.php?task=' . (int) $task['id'],
        'updated_at'       => (int) $task['updated_at'],
        'progress'         => ws_task_progress($task),
        'notes_count'      => (int) ($task['notes_count'] ?? 0),
        // The files it tags and the cover chosen in its drawer's "Files"
        // (ws_task_files.php); a list read counts the files for all its
        // tasks at once.
        'files_count'      => (int) ($task['_ws_files'] ?? 0),
        'cover_file_id'    => (int) ($task['cover_file_id'] ?? 0),
        'time_minutes'     => $time,
        'time_label'       => ($time > 0) ? ws_task_time_label($time) : '',
        'blocked_by'       => $blockers,
        // The assistant the task is handed to (delegation.php).
        'delegate'         => (string) ($task['delegate'] ?? ''),
        'delegate_name'    => ((string) ($task['delegate'] ?? '') !== '') ? ws_assistant_name($task['delegate']) : '',
        'delegate_icon'    => ((string) ($task['delegate'] ?? '') !== '') ? ws_assistant_mcp_icon($task['delegate']) : '',
        // What the assistants proposed on it and nobody has decided yet.
        'waiting_changes'  => $waiting,
        'labels'           => array_values($labels),
        // Its values of its channel's own fields, by field id (task_fields.php).
        'fields'           => (object) ws_task_field_values($task),
        // The ones its channel marks "On the card", as every card and row of
        // it draws them; a list hands them in (ws_tasks_with_field_lines()).
        'field_line'       => array_key_exists('_ws_field_line', $task) ? (array) $task['_ws_field_line'] : (ws_task_field_lines(array($task))[(int) $task['id']] ?? array()),
        // The task an item of whose checklist it was made of (subtasks.php),
        // null while that task is in the bin.
        'parent'           => ws_subtask_parent_brief($task, array_key_exists('_ws_parents', $task) ? (array) $task['_ws_parents'] : ws_subtask_live_parents(array($task))),
    ) + ws_task_holder_face($task['delegate'] ?? '') + ws_task_stage_brief_fields($task);
}

/**
 * The full shape of one task, for its drawer: the brief plus the text, the
 * tags, the channel and what the reader may do with it.
 *
 * @param array $viewer
 * @param array $task
 * @return array
 */
function ws_task_detail($viewer, $task)
{
    // The drawer says "Today" and "overdue" by the reader's own day, as the
    // list it was opened from.
    $task['_ws_today'] = ws_task_reader_today();
    $assignees = ws_task_assignee_ids($task['id']);
    $before = ws_tasks_ahead($viewer, array($task), array((int) $task['id'] => $assignees));
    $detail = ws_task_brief($task, $assignees);

    $tokens = array();

    foreach ((array) db_items("SELECT ref_type, ref_id FROM ws_refs WHERE source_type = 'task' AND source_id = '" . (int) $task['id'] . "'") as $ref) {
        $tokens[] = array('sigil' => in_array($ref['ref_type'], array('user', 'dept'), true) ? '@' : '#', 'type' => $ref['ref_type'], 'id' => (int) $ref['ref_id']);
    }

    $description = (string) $task['description'];
    $tagged = array_merge($tokens, ws_tokens($description));
    // A file by the name "Files" below gives it.
    $refs = array_merge(ws_refs_resolve($viewer, $tagged), ws_task_files_resolve($viewer, array_column(array_filter($tagged, function ($token) {
        return $token['type'] === 'file';
    }), 'id')));

    $detail['description'] = $description;
    $detail['description_html'] = ws_render_body($description, $refs);

    // The names of the tags in the description, for the drawer's formatted
    // box to show them as chips again.
    $detail['description_labels'] = array();

    foreach (ws_tokens($description) as $token) {
        $key = $token['type'] . ':' . $token['id'];

        if (isset($refs[$key])) {
            $detail['description_labels']['<' . $token['sigil'] . $key . '>'] = $refs[$key]['label'];
        }
    }
    $detail['refs'] = array();

    foreach ($tokens as $token) {
        $key = $token['type'] . ':' . $token['id'];

        if (isset($refs[$key])) {
            $detail['refs'][] = $refs[$key] + array('token' => '<' . $token['sigil'] . $key . '>', 'html' => ws_chip_html($refs[$key]));
        }
    }

    $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;

    $detail['channel'] = ($channel && ws_can_read_channel($viewer, $channel))
        ? array('id' => (int) $channel['id'], 'name' => $channel['name'], 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) $channel['id'] . '&message=' . (int) $task['source_message_id'],
            // A file is posted into the channel: none where the reader may
            // not write (an archived channel).
            'can_post' => ws_can_post_channel($viewer, $channel))
        : null;

    $department = ((int) $task['department_id'] > 0) ? ws_department($task['department_id']) : null;

    $detail['department'] = $department ? array('id' => (int) $department['id'], 'name' => $department['name'], 'color' => $department['color']) : null;
    $detail['creator'] = ws_person_name($task['creator_id']);
    $detail['created_label'] = ws_time_label($task['created_at']);
    $detail['completed_label'] = ((int) $task['completed_at'] > 0) ? ws_time_label($task['completed_at']) : '';
    $detail['can_edit'] = ws_can_edit_task($viewer, $task, $assignees);
    $detail['can_delete'] = ws_task_can_delete($viewer, $task);
    // The columns of the channel's board the task may be put in
    // (channel_stages.php): its own, or the five statuses.
    $detail['stages'] = (($detail['channel'] !== null) && ws_channel_stages_ready()) ? ws_channel_stages_view($channel) : array();
    // The status control's menu: the statuses as groups over the channel's
    // own columns; empty when it made none, so the five statuses show.
    $detail['stage_menu'] = ws_channel_stage_menu($detail['stages'], ws_task_statuses());
    $detail['work'] = ws_task_work_ready();
    $detail['checklist'] = ws_task_checklist_detail($viewer, $task, $detail['can_edit']);
    $detail['parent'] = ws_subtask_parent_detail($viewer, $task);
    $detail['notes'] = ws_task_notes($viewer, $task);
    // "Files": the tagged files, the cover shown and the one stored.
    $detail = array_merge($detail, ws_task_files_detail($viewer, $task));
    $detail['files_count'] = count($detail['files']);
    $detail['recurrence'] = function_exists('ws_recurrence_detail') ? ws_recurrence_detail($task) : null;
    $detail['time'] = ws_task_time_detail($viewer, $task, $assignees);
    $detail['links'] = ws_task_links_detail($viewer, $task, $detail['can_edit']);
    $detail['delegation'] = ws_task_delegation_detail($viewer, $task);
    $detail['approvals'] = function_exists('ws_task_approvals_detail') ? ws_task_approvals_detail($viewer, $task) : null;
    // A low survey score's follow-up: the answer and how it ended
    // (includes/fn/feedback_followup.php).
    $detail['feedback'] = function_exists('pg_feedback_followup_part') ? pg_feedback_followup_part((int) $task['id'], $tokens) : null;

    // The time on the due date and the e-mail reminder (reminders.php).
    if (function_exists('ws_task_reminder_detail')) {
        $detail = array_merge($detail, ws_task_reminder_detail($task));
    }

    // The channel's own task fields as value rows after "Labels", and the
    // quiet "Fields" link for who may define them (task_fields.php).
    $detail['field_drawer'] = ws_task_field_drawer($viewer, $task);
    ws_tasks_ahead_end($before);

    return $detail;
}

/**
 * A task's stored start or due date as Y-m-d, or '' when it has none: NULL
 * and the zero date 0000-00-00 both mean no date. Pure.
 *
 * @param string|null $value
 * @return string
 */
function ws_task_date_value($value)
{
    $value = (string) $value;

    return (($value === '') || ($value === '0000-00-00')) ? '' : $value;
}

/**
 * Whether a task would start after it is due; a missing start or due date
 * (NULL or 0000-00-00) never clashes. Pure.
 *
 * @param string|null $start
 * @param string|null $due
 * @return bool
 */
function ws_task_starts_after_due($start, $due)
{
    $start = ws_task_date_value($start);
    $due = ws_task_date_value($due);

    return ($start !== '') && ($due !== '') && ($start > $due);
}

/**
 * The fields that move a task to a new due date: a task with both dates
 * keeps its length, so its start moves by the same number of days; a start
 * without a due date is cleared. A date of NULL or 0000-00-00 is no date.
 * Pure.
 *
 * @param array  $task    ws_tasks row (start_date, due_date)
 * @param string $new_due Y-m-d
 * @return array due_date, and start_date when it changes
 */
function ws_task_move_dates($task, $new_due)
{
    $start = ws_task_date_value($task['start_date'] ?? null);
    $due = ws_task_date_value($task['due_date'] ?? null);
    $fields = array('due_date' => $new_due);

    if (($start !== '') && ($due !== '')) {
        $shift = (int) round((strtotime($new_due . ' 12:00:00') - strtotime($due . ' 12:00:00')) / 86400);
        $fields['start_date'] = date('Y-m-d', strtotime($start . ' 12:00:00 ' . (($shift >= 0) ? '+' : '') . $shift . ' days'));
    } elseif ($start !== '') {
        $fields['start_date'] = null;
    }

    return $fields;
}

/**
 * A task's due time moved to another hour of My calendar's week: the hour
 * given, its minutes kept. '' when the task has no due time or no hour is
 * given (the time stays as it is). Pure.
 *
 * @param string $due_time "H:i" or "H:i:s", or ''
 * @param int    $hour     0-23
 * @return string "H:i" or ''
 */
function ws_task_moved_time($due_time, $hour)
{
    $hour = (int) $hour;

    if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])/', (string) $due_time, $match) || ($hour < 0) || ($hour > 23)) {
        return '';
    }

    return sprintf('%02d:%s', $hour, $match[2]);
}

/**
 * A date the caller typed, as Y-m-d: null when empty, false when it is no
 * date with a year. Read as every typed date is (pg_typed_date()): ISO, or a
 * slash in the site's order and a dot day first.
 *
 * @param mixed $value
 * @return string|false|null
 */
function ws_date_or_null($value)
{
    $value = trim((string) $value);

    if (($value === '') || ($value === '0000-00-00')) {
        return null;
    }

    $date = pg_typed_date($value, pg_typed_date_site_order());

    return ($date !== '') ? $date : false;
}

/**
 * The channel a write asks for a task, checked: a task is taken out of its
 * channel by somebody who can read that channel, and put into one they may
 * post in. A write that names the channel the task is in is no change, and
 * asks for neither.
 *
 * @param array      $viewer
 * @param int        $channel_id 0 for no channel
 * @param array|null $current    the task as it is, for an update
 * @param bool       $archived   an archived channel may take it too
 * @return array error, channel_id
 */
function ws_task_channel_change($viewer, $channel_id, $current = null, $archived = false)
{
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;
    $from = is_array($current) ? (int) ($current['channel_id'] ?? 0) : 0;
    $to = max(0, (int) $channel_id);

    // Opened in a discussion, a task is a task of its channel
    // (threads.php): it stays when the discussion is gone.
    if ($channel && function_exists('ws_thread_parent_id') && (ws_thread_parent_id($channel) > 0)) {
        $to = ws_thread_parent_id($channel);
    }

    if (is_array($current) && ($to === $from)) {
        return array('error' => '', 'channel_id' => $to);
    }

    if (($from > 0) && !ws_can_read_channel($viewer, ws_channel($from))) {
        return array('error' => lang('Only somebody who can read the channel a task is in can change its channel.'), 'channel_id' => $from);
    }

    // A repeating task's copy stays in its channel through the archive
    // (ws_recurrence_spawn()); nothing else is made there.
    if (($to > 0) && !ws_can_post_channel($viewer, $archived ? ws_channel_unarchived($channel) : $channel)) {
        return array('error' => lang('You cannot post in that channel.'), 'channel_id' => $from);
    }

    return array('error' => '', 'channel_id' => $to);
}

/**
 * Checks and cleans the fields of a task being written. What is not in $data
 * is not touched - the same function serves a create and a partial update.
 *
 * @param array $viewer
 * @param array $data
 * @param array|null $current the task as it is, for an update
 * @return array ok, error, field, clean
 */
function ws_task_validate($viewer, $data, $current = null)
{
    $clean = array();
    $fail = function ($message, $field) {
        return array('ok' => false, 'error' => $message, 'field' => $field, 'clean' => array());
    };

    if (array_key_exists('title', $data) || ($current === null)) {
        $title = trim(preg_replace('/\s+/u', ' ', (string) ($data['title'] ?? '')));

        if ($title === '') {
            return $fail(lang('A task needs a title.'), 'title');
        }

        $clean['title'] = mb_substr($title, 0, 255);
    }

    if (array_key_exists('description', $data)) {
        $clean['description'] = mb_substr(ws_tokens_normalise(trim((string) $data['description'])), 0, 8000);
    }

    if (array_key_exists('status', $data)) {
        if (!isset(ws_task_statuses()[$data['status']])) {
            return $fail(lang('That is not a task status.'), 'status');
        }

        $clean['status'] = $data['status'];
    }

    if (array_key_exists('priority', $data)) {
        if (!isset(ws_task_priorities()[$data['priority']])) {
            return $fail(lang('That is not a priority.'), 'priority');
        }

        $clean['priority'] = $data['priority'];
    }

    foreach (array('start_date', 'due_date') as $field) {
        if (array_key_exists($field, $data)) {
            $date = ws_date_or_null($data[$field]);

            if ($date === false) {
                return $fail(lang('Write the date as day.month.year.'), $field);
            }

            $clean[$field] = $date;
        }
    }

    $start = array_key_exists('start_date', $clean) ? $clean['start_date'] : (($current !== null) ? $current['start_date'] : null);
    $due = array_key_exists('due_date', $clean) ? $clean['due_date'] : (($current !== null) ? $current['due_date'] : null);

    if (ws_task_starts_after_due($start, $due)) {
        return $fail(lang('The task cannot start after it is due.'), 'start_date');
    }

    if (array_key_exists('estimate_minutes', $data)) {
        $clean['estimate_minutes'] = max(0, min(100000, (int) $data['estimate_minutes']));
    }

    if (array_key_exists('department_id', $data)) {
        $department_id = (int) $data['department_id'];

        if (($department_id > 0) && !ws_department($department_id)) {
            return $fail(lang('That department could not be found.'), 'department_id');
        }

        $clean['department_id'] = $department_id;
    }

    if (array_key_exists('channel_id', $data)) {
        $moved = ws_task_channel_change($viewer, (int) $data['channel_id'], $current, !empty($data['channel_archived']));

        if ($moved['error'] !== '') {
            return $fail($moved['error'], 'channel_id');
        }

        $clean['channel_id'] = $moved['channel_id'];
    }

    if (array_key_exists('assignees', $data)) {
        // Somebody who left the team stays on a task they are on until the
        // save takes them off; nobody else who left is put on one.
        $asked = ws_people_asked($data['assignees'], is_array($current) ? ws_task_assignee_ids($current['id'] ?? 0) : array(), ws_team_ids());

        if ($asked['refused']) {
            return $fail(lang('Tasks can only be given to members of the team.'), 'assignees');
        }

        $clean['assignees'] = $asked['people'];
    }

    // The time on the due date and the e-mail reminder (reminders.php): a
    // cleared due date clears them too.
    $reminder_cleared = false;

    if (function_exists('ws_task_reminder_validate')) {
        $remind = ws_task_reminder_validate($data, $current, $due);

        if (!$remind['ok']) {
            return $fail($remind['error'], $remind['field']);
        }

        $clean = array_merge($clean, $remind['clean']);
        $reminder_cleared = !empty($remind['cleared']);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'clean' => $clean, 'reminder_cleared' => $reminder_cleared);
}

/**
 * Whether the person may create this task: the checks of ws_task_create(),
 * made on their own so that the API's dry run meets the same refusals.
 *
 * @param array $viewer
 * @param array $data the fields ws_task_create() takes
 * @return array ok, error, field, clean, list_message_id
 */
function ws_task_create_check($viewer, $data)
{
    $check = ws_task_validate($viewer, $data);

    if (!$check['ok']) {
        return $check + array('list_message_id' => 0);
    }

    // A checklist written in a channel that becomes this task.
    $list_message_id = 0;

    if (!empty($data['checklist_message_id']) && ws_task_work_ready()) {
        $list = ws_checklist_message_for_task($viewer, (int) $data['checklist_message_id']);

        if (!is_array($list)) {
            return array('ok' => false, 'error' => $list, 'field' => '', 'clean' => array(), 'list_message_id' => 0);
        }

        $list_message_id = (int) $list['id'];
    }

    if (!ws_can_assign_to($viewer, $check['clean']['assignees'] ?? array())) {
        return array('ok' => false, 'error' => lang('You may only give tasks to yourself or to the people in the departments you lead.'), 'field' => 'assignees', 'clean' => array(), 'list_message_id' => 0);
    }

    return $check + array('list_message_id' => $list_message_id);
}

/**
 * When a task was finished and by whom, for the status it gets: a task made
 * as done is finished the moment it is made, or the lists and figures of
 * finished work, which count from this time, never show it. Pure.
 *
 * @param string $status
 * @param int    $user_id
 * @param int    $now
 * @return int[] completed_at, completed_by
 */
function ws_task_finished_fields($status, $user_id, $now)
{
    $done = ($status === 'done');

    return array('completed_at' => $done ? (int) $now : 0, 'completed_by' => $done ? (int) $user_id : 0);
}

/**
 * Creates a task.
 *
 * @param array $viewer
 * @param array $data    title, description, status, priority, start_date, due_date,
 *                       estimate_minutes, department_id, channel_id, source_message_id,
 *                       assignees (ids), refs (tokens), stage_id (the column of its channel's
 *                       board, of the task's status), app_id (the application
 *                       that creates it, 0 for a person; left out: the request's)
 * @return array ok, error, field, task_id
 */
function ws_task_create($viewer, $data)
{
    $check = ws_task_create_check($viewer, $data);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'field' => $check['field'], 'task_id' => 0);
    }

    $list_message_id = (int) $check['list_message_id'];
    $clean = $check['clean'];
    $assignees = $clean['assignees'] ?? array();
    $now = time();
    $finished = ws_task_finished_fields((string) ($clean['status'] ?? 'todo'), (int) $viewer['id'], $now);
    $date = function ($value) {
        return ($value === null) ? 'NULL' : "'" . e($value) . "'";
    };

    db("INSERT INTO ws_tasks (title, description, channel_id, source_message_id, creator_id, department_id,
            status, priority, start_date, due_date, estimate_minutes, completed_at, completed_by, created_at, updated_at)
        VALUES (
            '" . e($clean['title']) . "',
            '" . e($clean['description'] ?? '') . "',
            '" . (int) ($clean['channel_id'] ?? 0) . "',
            '" . (int) ($data['source_message_id'] ?? 0) . "',
            '" . (int) $viewer['id'] . "',
            '" . (int) ($clean['department_id'] ?? 0) . "',
            '" . e($clean['status'] ?? 'todo') . "',
            '" . e($clean['priority'] ?? 'normal') . "',
            " . $date($clean['start_date'] ?? null) . ",
            " . $date($clean['due_date'] ?? null) . ",
            '" . (int) ($clean['estimate_minutes'] ?? 0) . "',
            '" . $finished['completed_at'] . "',
            '" . $finished['completed_by'] . "',
            '" . $now . "',
            '" . $now . "')");

    $task_id = (int) mysqli_insert_id(db::$con);

    if ($task_id <= 0) {
        return array('ok' => false, 'error' => lang('The task could not be saved.'), 'field' => '', 'task_id' => 0);
    }

    // A column of its channel's own board it is made in (channel_stages.php),
    // written before the task is announced so the event names it.
    if (((int) ($data['stage_id'] ?? 0) > 0) && ws_channel_stages_ready()) {
        db("UPDATE ws_tasks SET stage_id = '" . (int) $data['stage_id'] . "' WHERE id = '" . $task_id . "'");
    }

    // The application that created it (an API key, an OAuth connection, a
    // flow run one started, an assistant's proposal), 0 for a person.
    $app_id = ws_task_app_of($data, ws_task_request_app());

    if (($app_id > 0) && ws_task_app_ready()) {
        db("UPDATE ws_tasks SET app_id = '" . $app_id . "' WHERE id = '" . $task_id . "'");
    }

    ws_task_set_assignees($viewer, $task_id, $assignees, true);

    // The time on the due date and the e-mail reminder (reminders.php).
    $remind_set = function_exists('ws_task_reminder_set') ? ws_task_reminder_set($clean) : array();

    if (!empty($remind_set)) {
        db("UPDATE ws_tasks SET " . implode(', ', $remind_set) . " WHERE id = '" . $task_id . "'");
        ws_task_reminder_sync($task_id);
    }

    $tokens = array_merge(ws_tokens($clean['description'] ?? ''), ws_task_ref_tokens($data['refs'] ?? array()));
    ws_refs_store('task', $task_id, (int) ($clean['channel_id'] ?? 0), $tokens);
    ws_task_sources_touch($task_id);

    if ($list_message_id > 0) {
        db("UPDATE ws_tasks SET checklist_message_id = '" . $list_message_id . "' WHERE id = '" . $task_id . "'");
        ws_message_touch($list_message_id);
    }

    ws_task_progress_refresh($task_id);

    $task = ws_task($task_id);

    pg_announce('workspace.task.created', ws_task_event_payload($task, $assignees));

    return array('ok' => true, 'error' => '', 'field' => '', 'task_id' => $task_id);
}

/**
 * The status a new task made in a column takes: the column's, when no
 * status was sent or the one sent is the column's; empty when they differ.
 * Pure.
 *
 * @param array  $stage  a column (status)
 * @param string $status the status sent, '' for none
 * @return string
 */
function ws_task_create_stage_status($stage, $status)
{
    $column = (string) $stage['status'];

    return (($status === '') || ($status === $column)) ? $column : '';
}

/**
 * Record tokens handed to a task by a caller that picked them separately
 * (the task drawer, the API): only the # kinds, each once.
 *
 * @param array $refs tokens as strings, or [type, id] rows
 * @return array[]
 */
function ws_task_ref_tokens($refs)
{
    $tokens = array();

    foreach ((array) $refs as $ref) {
        if (is_array($ref) && isset($ref['type'], $ref['id'])) {
            $ref = '<#' . $ref['type'] . ':' . (int) $ref['id'] . '>';
        }

        foreach (ws_tokens((string) $ref) as $token) {
            if ($token['sigil'] === '#') {
                $tokens[] = $token;
            }
        }
    }

    return $tokens;
}

/**
 * Keeps the bell from ringing for each task while a person's work is handed
 * over: whoever does it tells the colleague once (work_handed.php). Webhooks
 * and flows still hear of every task.
 *
 * @param bool|null $on null asks alone
 * @return bool
 */
function ws_task_given_hold($on = null)
{
    static $held = false;

    if ($on !== null) {
        $held = (bool) $on;
    }

    return $held;
}

/**
 * Replaces the people on a task and tells the ones who were added, and in
 * the bell those somebody else took off it (task_taken.php).
 *
 * @param array $viewer
 * @param int   $task_id
 * @param int[] $user_ids
 * @param bool  $is_new   the task was created in the same request
 * @return int[] the people who were added
 */
function ws_task_set_assignees($viewer, $task_id, $user_ids, $is_new = false)
{
    $task_id = (int) $task_id;
    $before = $is_new ? array() : ws_task_assignee_ids($task_id);
    $after = array_values(array_unique(array_map('intval', (array) $user_ids)));

    $added = array_values(array_diff($after, $before));
    $removed = array_values(array_diff($before, $after));

    if (!empty($removed)) {
        db("DELETE FROM ws_task_assignees WHERE task_id = '" . $task_id . "' AND user_id IN (" . implode(',', $removed) . ")");
    }

    $now = time();

    foreach ($added as $user_id) {
        db("INSERT IGNORE INTO ws_task_assignees (task_id, user_id, assigned_by, assigned_at)
            VALUES ('" . $task_id . "', '" . (int) $user_id . "', '" . (int) $viewer['id'] . "', '" . $now . "')");

        if (((int) $user_id !== (int) $viewer['id']) && !ws_task_given_hold()) {
            ws_notify($user_id, 'assigned', array('task_id' => $task_id, 'actor_id' => $viewer['id']));
        }
    }

    ws_task_taken_note((int) $viewer['id'], $task_id, $removed, $added);

    if (!empty($removed)) {
        ws_inbox_task_reach_lost($task_id);
    }

    if (!empty($added) && !$is_new) {
        $task = ws_task($task_id);

        pg_announce('workspace.task.assigned', ws_task_event_payload($task, $after) + array('added' => $added));
    }

    return $added;
}

/**
 * Whether the person may make this change to a task: the checks of
 * ws_task_update(), made on their own so that the API's dry run meets the
 * same refusals.
 *
 * @param array $viewer
 * @param array $task
 * @param array $data
 * @return array ok, error, field, clean, assignees (the people on it now),
 *               added (the people it would bring on)
 */
function ws_task_update_check($viewer, $task, $data)
{
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'clean' => array(), 'assignees' => array(), 'added' => array());
    };

    $assignees = ws_task_assignee_ids($task['id']);

    if (!ws_can_edit_task($viewer, $task, $assignees)) {
        return $fail(lang('You cannot change this task.'), '');
    }

    $check = ws_task_validate($viewer, $data, $task);

    if (!$check['ok']) {
        return $fail($check['error'], $check['field']);
    }

    // The task's labels, the whole set (labels.php).
    if (array_key_exists('labels', (array) $data)) {
        // Checked against the channel the task stands in after this change.
        $target = array_key_exists('channel_id', $check['clean']) ? array('channel_id' => (int) $check['clean']['channel_id']) + $task : $task;
        $labels = ws_task_labels_check($viewer, $target, $data['labels']);

        if (!$labels['ok']) {
            return $fail($labels['error'], 'labels');
        }

        $check['clean']['labels'] = $labels['ids'];
    }

    // The values of the channel's own fields (task_fields.php): those sent
    // are laid over the task's, checked against the fields of the channel
    // it stands in after this change.
    if (array_key_exists('fields', (array) $data)) {
        $target = array_key_exists('channel_id', $check['clean']) ? array('channel_id' => (int) $check['clean']['channel_id']) + $task : $task;
        $fields = ws_task_fields_check($target, $data['fields']);

        if (!$fields['ok']) {
            return $fail($fields['error'], 'fields');
        }

        $check['clean']['fields'] = $fields['values'];
    }

    $added = array();

    if (array_key_exists('assignees', $check['clean'])) {
        $added = array_values(array_diff($check['clean']['assignees'], $assignees));

        if (!ws_can_assign_to($viewer, $added)) {
            return $fail(lang('You may only give tasks to yourself or to the people in the departments you lead.'), 'assignees');
        }
    }

    return $check + array('assignees' => $assignees, 'added' => $added);
}

/**
 * What a form changed since it was opened: the fields it sends that differ
 * from the ones it was opened with. A form sent without its opening values
 * is taken as it is. Pure.
 *
 * @param array      $sent the form's fields
 * @param array|null $was  the same fields as the form opened with them
 * @return array
 */
function ws_form_changes($sent, $was)
{
    $said = function ($value) {
        return is_array($value) ? (string) json_encode($value) : (is_bool($value) ? (string) (int) $value : (string) $value);
    };
    $changed = array();

    foreach ((array) $sent as $field => $value) {
        if (!is_array($was) || !array_key_exists($field, $was) || ($said($value) !== $said($was[$field]))) {
            $changed[$field] = $value;
        }
    }

    return $changed;
}

/**
 * A list a form changed, laid over the list as it is stored now: what the
 * form added goes in, what it took out goes, and the rest stays as somebody
 * else left it meanwhile. Pure.
 *
 * @param array $stored
 * @param array $was  the list the form opened with
 * @param array $sent the list the form sends
 * @return array
 */
function ws_form_list($stored, $was, $sent)
{
    $kept = array_diff((array) $stored, array_diff((array) $was, (array) $sent));

    return array_values(array_unique(array_merge($kept, array_diff((array) $sent, (array) $was))));
}

/**
 * A task form's request as only what the person changed on it, so a save
 * leaves alone what a colleague changed while the form was open. The form
 * sends the values it opened with as 'was'; without them nothing changes
 * here. The repeat goes along with a date: it moves the series with it.
 *
 * @param array    $request
 * @param int[]    $people the people on the task now
 * @param string[] $refs   the tags of the records on the task now
 * @return array
 */
function ws_task_form_request($request, $people, $refs)
{
    if (!isset($request['was']) || !is_array($request['was'])) {
        return $request;
    }

    $was = $request['was'];
    $changed = ws_form_changes($request, $was);

    if ((array_key_exists('due_date', $changed) || array_key_exists('start_date', $changed)) && array_key_exists('recurrence', $request)) {
        $changed['recurrence'] = $request['recurrence'];
    }

    if (isset($changed['assignees'], $was['assignees'])) {
        $changed['assignees'] = ws_form_list(array_map('intval', $people), array_map('intval', (array) $was['assignees']), array_map('intval', (array) $changed['assignees']));
    }

    if (isset($changed['refs'], $was['refs'])) {
        $changed['refs'] = ws_form_list($refs, (array) $was['refs'], (array) $changed['refs']);
    } elseif (!empty($changed['files_out'])) {
        // The files taken out of the description leave this list.
        $changed['refs'] = $refs;
    }

    // Always part of the request, also where the form opened with the same.
    $changed['task_id'] = $request['task_id'] ?? 0;
    unset($changed['was']);

    return $changed;
}

/**
 * The tags of the records on a task, as its form holds them: the people and
 * the departments its words name are not among them.
 *
 * @param int $task_id
 * @return string[]
 */
function ws_task_form_refs($task_id)
{
    return array_map('strval', (array) db_values("SELECT CONCAT('<#', ref_type, ':', ref_id, '>') FROM ws_refs
        WHERE source_type = 'task' AND source_id = '" . (int) $task_id . "' AND ref_type NOT IN ('user', 'dept')"));
}

/**
 * Changes a task. Only the fields in $data are written.
 *
 * @param array $viewer
 * @param array $task
 * @param array $data
 * @param int   $app_id an application writing for its owner (0 = the person)
 * @return array ok, error, field, added (people newly on it),
 *               reminder_cleared (the reminder went with the due date)
 */
function ws_task_update($viewer, $task, $data, $app_id = 0)
{
    $check = ws_task_update_check($viewer, $task, $data);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'field' => $check['field'], 'added' => array(), 'reminder_cleared' => false);
    }

    $assignees = $check['assignees'];
    $clean = $check['clean'];
    $set = array();

    foreach (array('title', 'description', 'priority', 'estimate_minutes', 'department_id', 'channel_id') as $field) {
        if (array_key_exists($field, $clean)) {
            $set[] = $field . " = '" . e($clean[$field]) . "'";
        }
    }

    foreach (array('start_date', 'due_date') as $field) {
        if (array_key_exists($field, $clean)) {
            $set[] = $field . ' = ' . (($clean[$field] === null) ? 'NULL' : "'" . e($clean[$field]) . "'");
        }
    }

    // A task moved to another channel stands in the first column of its
    // status there (channel_stages.php).
    if (array_key_exists('channel_id', $clean) && ((int) $clean['channel_id'] !== (int) $task['channel_id']) && ws_channel_stages_ready()) {
        $set[] = 'stage_id = 0';
    }

    // At the top of it, as a card never placed by hand: its place belonged
    // to the board it left (board_place.php).
    if (array_key_exists('channel_id', $clean) && ((int) $clean['channel_id'] !== (int) $task['channel_id']) && ws_board_place_ready()) {
        $set[] = 'board_position = 0';
    }

    if (function_exists('ws_task_reminder_set')) {
        $set = array_merge($set, ws_task_reminder_set($clean));
    }

    $added = array();

    if (array_key_exists('assignees', $clean)) {
        $added = ws_task_set_assignees($viewer, $task['id'], $clean['assignees']);
    }

    if (!empty($set)) {
        db("UPDATE ws_tasks SET " . implode(', ', $set) . ", updated_at = '" . time() . "' WHERE id = '" . (int) $task['id'] . "'");
    } elseif (!empty($added) || array_key_exists('assignees', $clean)) {
        db("UPDATE ws_tasks SET updated_at = '" . time() . "' WHERE id = '" . (int) $task['id'] . "'");
    }

    // Whoever saw it through the channel or the department it left.
    if ((array_key_exists('channel_id', $clean) && ((int) $clean['channel_id'] !== (int) $task['channel_id']))
        || (array_key_exists('department_id', $clean) && ((int) $clean['department_id'] !== (int) $task['department_id']))) {
        ws_inbox_task_reach_lost($task['id']);
    }

    // The channel it left says where it went.
    if (array_key_exists('channel_id', $clean) && ((int) $clean['channel_id'] !== (int) $task['channel_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_channel.php');

        ws_task_channel_left_say($viewer, (int) $task['id'], (int) $task['channel_id'], (int) $clean['channel_id']);
    }

    // A new date, time or reminder: the reminder goes when they say.
    if (function_exists('ws_task_reminder_sync')
        && (array_key_exists('due_date', $clean) || array_key_exists('due_time', $clean) || array_key_exists('remind_minutes', $clean))) {
        ws_task_reminder_sync($task['id']);
    }

    // The reminder went with the due date: a repeating task's copies are
    // not reminded either.
    $reminder_cleared = !empty($check['reminder_cleared']);

    if ($reminder_cleared && function_exists('ws_task_reminder_series_set')) {
        ws_task_reminder_series_set($task['id'], false);
    }

    // The ticks of the description's checklist follow their items.
    if (array_key_exists('description', $clean) && ($clean['description'] !== (string) $task['description']) && ws_task_work_ready()) {
        ws_checks_remap_in('ws_task_checks', 'task_id', $task['id'], (string) $task['description'], $clean['description']);
        ws_task_progress_refresh($task['id']);
    }

    // A sub-task's new words untie its item: the parent's count follows.
    if (function_exists('ws_subtask_parent_to_count') && ws_task_work_ready() && (($parent_id = ws_subtask_parent_to_count($task, $clean)) > 0)) {
        ws_task_progress_refresh($parent_id);
    }

    if (array_key_exists('description', $clean) || array_key_exists('refs', $data)) {
        // The messages it leaves are drawn without it.
        ws_task_sources_touch($task['id']);
        $tokens = ws_tokens($clean['description'] ?? $task['description']);

        if (array_key_exists('refs', $data)) {
            $tokens = array_merge($tokens, ws_task_ref_tokens($data['refs']));
        } else {
            foreach ((array) db_items("SELECT ref_type, ref_id FROM ws_refs WHERE source_type = 'task' AND source_id = '" . (int) $task['id'] . "'") as $ref) {
                if (!in_array($ref['ref_type'], array('user', 'dept'), true)) {
                    $tokens[] = array('sigil' => '#', 'type' => $ref['ref_type'], 'id' => (int) $ref['ref_id']);
                }
            }
        }

        ws_refs_store('task', $task['id'], (int) ($clean['channel_id'] ?? $task['channel_id']), $tokens, (int) $task['created_at'], ws_tokens($task['description']));
    }

    // The messages it was made from show its title.
    if (array_key_exists('title', $clean) || array_key_exists('description', $clean) || array_key_exists('refs', $data)) {
        ws_task_sources_touch($task['id']);
    }

    if (array_key_exists('status', $clean) && ($clean['status'] !== $task['status'])) {
        ws_task_set_status($viewer, ws_task($task['id']), $clean['status']);
    }

    if (array_key_exists('labels', $clean)) {
        ws_task_labels_write(ws_task($task['id']), $clean['labels']);
    } elseif (array_key_exists('channel_id', $clean) && ((int) $clean['channel_id'] !== (int) $task['channel_id']) && function_exists('ws_task_labels_map') && ws_labels_ready()) {
        // The old channel's own labels leave with the move (labels.php).
        $carried = ws_task_labels_map(array($task['id']))[(int) $task['id']] ?? array();
        $kept = ws_task_labels_kept_in($carried, (int) $clean['channel_id']);

        if (count($kept) !== count($carried)) {
            ws_task_labels_write(ws_task($task['id']), $kept);
        }
    }

    // The values this change names, over those the task holds now; those of a
    // deleted field or of the channel it left are dropped here.
    if (array_key_exists('fields', $clean)) {
        ws_task_fields_write(ws_task($task['id']), $clean['fields'], array_keys((array) $data['fields']));
    }

    // A tag the title or the description adds wakes as on the task's card.
    if (array_key_exists('title', $clean) || array_key_exists('description', $clean)) {
        $now = ws_task($task['id']);
        ws_task_ask_tags($viewer, $now, ws_task_tag_text($task), ws_task_tag_text($now), ws_message_by_app($app_id));
    }

    // Its words, dates, priority or channel: one event naming them. Status,
    // people, labels and field values have their own events above.
    ws_task_updated_announce($task['id'], ws_task_changed_names($task, $clean));

    return array('ok' => true, 'error' => '', 'field' => '', 'added' => $added, 'reminder_cleared' => $reminder_cleared);
}

/**
 * A task's words as one text, for its tags: the title, then the
 * description. Pure.
 *
 * @param array|null $task title, description
 * @return string
 */
function ws_task_tag_text($task)
{
    return (string) ($task['title'] ?? '') . "\n" . (string) ($task['description'] ?? '');
}

/**
 * After a task's words or a note on it were written: the tags they add
 * wake in an agent channel when its manager wrote them
 * (ws_message_ask_item()), hung on the task's card in its channel. A task
 * with no card in its channel asks nobody.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $old        the text before ('' for a new one)
 * @param string $new        the text now
 * @param bool   $by_app     ws_message_by_app()
 * @param bool   $assistants false: the registry's agents alone (a note)
 * @return array ws_message_ask_assistants()'s shape
 */
function ws_task_ask_tags($viewer, $task, $old, $new, $by_app = false, $assistants = true)
{
    $message = (is_array($task) && ((int) $task['channel_id'] > 0) && ((int) ($task['source_message_id'] ?? 0) > 0)) ? ws_message((int) $task['source_message_id']) : null;

    if (!is_array($message) || ((int) $message['deleted_at'] > 0) || ((int) $message['channel_id'] !== (int) $task['channel_id'])) {
        // No card in its channel: one line there names the tag and carries
        // the request; a task with no channel asks nobody.
        $channel = (is_array($task) && ((int) $task['channel_id'] > 0)) ? ws_channel($task['channel_id']) : null;
        $added = ws_message_tags_added(ws_tokens_normalise((string) $old), ws_tokens_normalise((string) $new));

        if (($added !== '') && is_array($channel) && ws_message_item_tags_writer($viewer, $channel)) {
            $title = (string) $task['title'];

            ws_item_ask_line($viewer, $channel, $added, array(
                'kind'   => 'task',
                'name'   => $title,
                'where'  => 'the ' . ($assistants ? 'title or description' : 'notes'),
                'text'   => ws_item_tag_excerpt((string) $new, $added),
                'writer' => ws_person_name($viewer['id']),
                'route'  => 'GET /workspace/tasks/' . (int) $task['id'],
            ), lang(array('string' => 'the task "{var:1}"', 'vars' => $title)));
        }

        return ws_message_asked_none();
    }

    return ws_message_ask_item($viewer, ws_channel($message['channel_id']), (int) $message['id'], $old, $new, $by_app, $assistants);
}

/**
 * Whether the person may move a task to this status: the checks of
 * ws_task_set_status(), made on their own so that the API's dry run meets
 * the same refusals.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $status
 * @return array ok, error
 */
function ws_task_set_status_check($viewer, $task, $status)
{
    if (!isset(ws_task_statuses()[$status])) {
        return array('ok' => false, 'error' => lang('That is not a task status.'));
    }

    if (!ws_can_edit_task($viewer, $task)) {
        return array('ok' => false, 'error' => lang('You cannot change this task.'));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * After a move that found the task no longer in the status it was read in:
 * is there still something to move? Not where somebody else brought it to
 * the status asked, nor where it reads as it did. Pure.
 *
 * @param string $read  the status it was read in
 * @param string $now   the status it has now
 * @param string $asked the status asked for
 * @return bool
 */
function ws_task_status_moved($read, $now, $asked)
{
    return ($now !== $asked) && ($now !== $read);
}

/**
 * Moves a task to another status and says so where it matters: the person
 * who created it hears that it is done, and the channel it came from gets a
 * line when it is finished. The task goes to the given column of its
 * channel's board, or with 0 to the first column of the status
 * (channel_stages.php), at the top of it as a card never placed by hand
 * (board_place.php).
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $status
 * @param int    $stage_id a column of that status, 0 for its first
 * @return array ok, error
 */
function ws_task_set_status($viewer, $task, $status, $stage_id = 0)
{
    $check = ws_task_set_status_check($viewer, $task, $status);

    if (!$check['ok']) {
        return $check;
    }

    if ($status === $task['status']) {
        return array('ok' => true, 'error' => '');
    }

    $now = time();
    $done = ($status === 'done');
    $finished = ws_task_finished_fields($status, (int) $viewer['id'], $now);

    db("UPDATE ws_tasks SET
            status = '" . e($status) . "',
            completed_at = '" . $finished['completed_at'] . "',
            completed_by = '" . $finished['completed_by'] . "',
            " . (ws_channel_stages_ready() ? "stage_id = '" . (int) $stage_id . "'," : '') . "
            " . (ws_board_place_ready() ? "board_position = 0," : '') . "
            updated_at = '" . $now . "'
        WHERE id = '" . (int) $task['id'] . "' AND status = '" . e((string) $task['status']) . "'");

    // Somebody else moved it since it was read: a task they moved here is
    // told by them alone, any other is moved from where it stands now.
    if (mysqli_affected_rows(db::$con) < 1) {
        $now_task = ws_task($task['id']);

        return ($now_task && ws_task_status_moved((string) $task['status'], (string) $now_task['status'], $status))
            ? ws_task_set_status($viewer, $now_task, $status, $stage_id)
            : array('ok' => true, 'error' => '');
    }

    // Each person's own place of it on My Tasks belonged to the column left.
    if (ws_board_mine_ready()) {
        db_q("UPDATE ws_task_assignees SET position = 0 WHERE task_id = ? AND position > 0", array((int) $task['id']));
    }

    // Opened again: a reminder the finished task skipped is armed anew
    // (reminders.php).
    if (!ws_task_is_open((string) $task['status']) && ws_task_is_open($status) && function_exists('ws_task_reminder_sync')) {
        ws_task_reminder_sync($task['id']);
    }

    $assignees = ws_task_assignee_ids($task['id']);
    $updated = ws_task($task['id']);

    // The badge under the channel list the task carries shows the new state.
    if ((int) ($task['checklist_message_id'] ?? 0) > 0) {
        ws_message_touch($task['checklist_message_id']);
    }

    // So do the messages it was made from (talk_work.php).
    ws_task_sources_touch($task['id']);

    pg_announce('workspace.task.status_changed', ws_task_event_payload($updated, $assignees) + array('previous_status' => $task['status']));

    // The scheduled actions waiting for it (watch.php), with who moved it.
    if (function_exists('ws_event')) {
        $event = ws_task_event_payload($updated, $assignees) + array('previous_status' => (string) $task['status'], 'actor_id' => (int) $viewer['id']);

        ws_event('workspace.task.status_changed', $event);

        if ($done) {
            ws_event('workspace.task.completed', $event);
        }
    }

    if ($done) {
        pg_announce('workspace.task.completed', ws_task_event_payload($updated, $assignees));

        if ((int) $task['creator_id'] !== (int) $viewer['id']) {
            ws_notify($task['creator_id'], 'completed', array('task_id' => $task['id'], 'actor_id' => $viewer['id']));
        }

        // An archived channel is kept as it was: no line in it.
        if (((int) $task['channel_id'] > 0) && ((int) (ws_channel($task['channel_id'])['archived_at'] ?? 0) === 0)) {
            ws_message_system($task['channel_id'], lang(array(
                'string' => '{var:1} completed {var:2}',
                'vars'   => array('<@user:' . (int) $viewer['id'] . '>', '<#task:' . (int) $task['id'] . '>'),
            )), $task['id']);
        }

        // The tasks that waited for this one and wait for nothing now.
        ws_task_links_done($viewer, $updated);
    }

    // The column it stood in is another now.
    ws_task_stage_announce($viewer, $task, $updated);

    // A sub-task: its parent's item follows it (subtasks.php).
    ws_subtask_status_changed($viewer, $updated, (string) $task['status']);

    return array('ok' => true, 'error' => '');
}

/**
 * What a task event carries to a webhook receiver.
 *
 * @param array $task
 * @param int[] $assignees
 * @return array
 */
function ws_task_event_payload($task, $assignees)
{
    return array(
        'id'            => (int) $task['id'],
        'title'         => (string) $task['title'],
        'status'        => (string) $task['status'],
        'priority'      => (string) $task['priority'],
        'start_date'    => (!empty($task['start_date']) && ((string) $task['start_date'] !== '0000-00-00')) ? (string) $task['start_date'] : null,
        'due_date'      => $task['due_date'] ?: null,
        'department_id' => (int) $task['department_id'],
        'channel_id'    => (int) $task['channel_id'],
        'assignees'     => array_map('intval', (array) $assignees),
        'creator_id'    => (int) $task['creator_id'],
        'parent'        => ((int) ($task['parent_task_id'] ?? 0) > 0) ? (int) $task['parent_task_id'] : null,
    ) + ws_task_stage_fields($task);
}

/**
 * The agent channels a task can sit in, keyed by id: each agent channel
 * (agent_channel.php) and each discussion under one, as rows with
 * agent_channel 1, a name and, for a discussion, parent_id. Empty before the
 * upgrade, so nothing is left out then.
 *
 * @return array[]
 */
function ws_tasks_agent_channels()
{
    static $rows = null;

    if ($rows !== null) {
        return $rows;
    }

    $rows = array();

    if (!function_exists('ws_agent_channel_ready') || !ws_agent_channel_ready()) {
        return $rows;
    }

    foreach ((array) db_items("SELECT id, name, kind FROM ws_channels WHERE agent_channel = 1 AND kind IN ('public', 'private', 'guest')") as $row) {
        $rows[(int) $row['id']] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'kind' => (string) $row['kind'], 'agent_channel' => 1, 'parent_id' => 0);
    }

    if (!empty($rows)) {
        foreach ((array) db_items("SELECT channel_id, parent_channel_id FROM ws_threads
            WHERE parent_channel_id IN (" . implode(',', array_keys($rows)) . ")") as $row) {
            $parent = $rows[(int) $row['parent_channel_id']];
            $rows[(int) $row['channel_id']] = array('id' => (int) $row['channel_id'], 'name' => $parent['name'], 'kind' => 'thread', 'agent_channel' => 1, 'parent_id' => $parent['id']);
        }
    }

    return $rows;
}

/**
 * The agent channels a reader may read, id => name, discussions under them
 * included (named after their channel): what draws the "Agent channels"
 * toggle and the channel's name on a task row.
 *
 * @param array $viewer
 * @return string[]
 */
function ws_tasks_agent_readable($viewer)
{
    $out = array();
    $agents = ws_tasks_agent_channels();

    foreach ($agents as $id => $row) {
        if (($row['parent_id'] === 0) && ws_can_read_channel($viewer, ws_channel($id))) {
            $out[$id] = $row['name'];
        }
    }

    foreach ($agents as $id => $row) {
        if (($row['parent_id'] > 0) && isset($out[$row['parent_id']])) {
            $out[$id] = $row['name'];
        }
    }

    return $out;
}

/**
 * How many agent channels (discussions not counted) a reader may read.
 *
 * @param string[] $readable ws_tasks_agent_readable()
 * @return int
 */
function ws_tasks_agent_count($readable)
{
    $agents = ws_tasks_agent_channels();

    return count(array_filter(array_keys((array) $readable), function ($id) use ($agents) {
        return isset($agents[$id]) && ($agents[$id]['parent_id'] === 0);
    }));
}

/**
 * The agent channel filter over tasks, from the one rule
 * ws_agent_channel_filter(): an agent channel's tasks are left out unless
 * asked for (include | only) or the channel is named. My Tasks' own scope
 * keeps a task assigned to the reader whatever its channel; only narrows it
 * to the agent channels' tasks there too.
 *
 * @param array[] $agents ws_tasks_agent_channels()
 * @param string  $mode   '' | include | only
 * @param int     $named  the channel the request names, 0 for none
 * @param bool    $mine   the list is the reader's own tasks (scope mine)
 * @return array|null null: nothing to filter; else only (bool: the ids are
 *                    the tasks' channels) and ids (int[]: kept when only,
 *                    left out otherwise)
 */
function ws_tasks_agent_rule($agents, $mode, $named = 0, $mine = false)
{
    $mode = ws_agent_channel_mode($mode);

    if ($mine && ($mode === '')) {
        return null;
    }

    $kept = ws_agent_channel_filter((array) $agents, $mode, $named);

    if ($mode === 'only') {
        $ids = array_map('intval', array_keys($kept));

        if (((int) $named > 0) && !in_array((int) $named, $ids, true)) {
            $ids[] = (int) $named;
        }

        return array('only' => true, 'ids' => $ids);
    }

    $left = array_values(array_map('intval', array_diff(array_keys((array) $agents), array_keys($kept))));

    return empty($left) ? null : array('only' => false, 'ids' => $left);
}

/**
 * ws_tasks_agent_rule() as an SQL condition on a task's channel column.
 *
 * @param array|null $rule
 * @param string     $column
 * @return string '' when nothing is filtered
 */
function ws_tasks_agent_sql($rule, $column = 't.channel_id')
{
    if (!is_array($rule)) {
        return '';
    }

    $ids = array_map('intval', $rule['ids']);

    if ($rule['only']) {
        return empty($ids) ? '0 = 1' : $column . ' IN (' . implode(',', $ids) . ')';
    }

    return empty($ids) ? '' : $column . ' NOT IN (' . implode(',', $ids) . ')';
}

/**
 * The condition that leaves agent channels' tasks out of a count of other
 * people's tasks (the dashboard's figures), as the task lists leave them out
 * by default; '' when there is nothing to leave out.
 *
 * @param string     $column the task's channel column
 * @param array[]|null $agents ws_tasks_agent_channels(); null reads them
 * @return string
 */
function ws_tasks_agent_out_sql($column = 't.channel_id', $agents = null)
{
    return ws_tasks_agent_sql(ws_tasks_agent_rule(($agents === null) ? ws_tasks_agent_channels() : $agents, ''), $column);
}

/**
 * A count of the rows a condition keeps, for a SELECT that counts other rows
 * beside it: COUNT(*) when there is no condition. Pure.
 *
 * @param string $condition ws_tasks_agent_out_sql(), '' for none
 * @return string
 */
function ws_tasks_agent_count_sql($condition)
{
    return ((string) $condition === '') ? 'COUNT(*)' : 'COALESCE(SUM(CASE WHEN ' . $condition . ' THEN 1 ELSE 0 END), 0)';
}

/**
 * Whether ws_tasks_agent_rule() keeps a task in this channel (a task in no
 * channel is no agent channel's task).
 *
 * @param array|null $rule
 * @param int        $channel_id
 * @return bool
 */
function ws_tasks_agent_keeps($rule, $channel_id)
{
    if (!is_array($rule)) {
        return true;
    }

    $in = in_array((int) $channel_id, array_map('intval', $rule['ids']), true);

    return $rule['only'] ? $in : !$in;
}

/**
 * Whether ws_tasks.app_id is there: files land before the upgrade, and until
 * then every task reads as a person's.
 *
 * @return bool
 */
function ws_task_app_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_tasks', 'app_id');
    }

    return $ready;
}

/**
 * The application the request writes as: an application key or an OAuth
 * connection; 0 for the panel, a scheduled run and a person's own device.
 *
 * @return int
 */
function ws_task_request_app()
{
    if (!function_exists('api_current_app') || !is_array(api_current_app()) || !function_exists('ws_api_writer_app_id')) {
        return 0;
    }

    return max(0, (int) ws_api_writer_app_id());
}

/**
 * The application a new task is marked with. Pure. A route that knows it
 * names it in app_id (a flow run an application started, an assistant's
 * proposal, a repeating task's copy), 0 for a person; otherwise the request's.
 *
 * @param array $data        the fields ws_task_create() takes
 * @param int   $request_app ws_task_request_app()
 * @return int
 */
function ws_task_app_of($data, $request_app)
{
    $app_id = array_key_exists('app_id', (array) $data) ? (int) $data['app_id'] : (int) $request_app;

    return max(0, $app_id);
}

/**
 * The "Made by agents" filter as given: '' (all), people (without them) or
 * apps (them alone). Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_task_made_by_mode($value)
{
    $value = is_string($value) ? $value : '';

    return in_array($value, array('people', 'apps'), true) ? $value : '';
}

/**
 * The filter as an SQL condition. Pure. "Created by me" lists an
 * application's task only when they alone are asked for: the person did not
 * write it. Before the upgrade every task is a person's.
 *
 * @param string $mode   ws_task_made_by_mode()
 * @param string $scope  the list's scope
 * @param bool   $ready  ws_task_app_ready()
 * @param string $column
 * @return string '' when nothing is filtered
 */
function ws_task_made_by_sql($mode, $scope, $ready, $column = 't.app_id')
{
    $mode = ws_task_made_by_mode($mode);

    if (!$ready) {
        return ($mode === 'apps') ? '0 = 1' : '';
    }

    if (($mode === '') && ($scope === 'created')) {
        $mode = 'people';
    }

    if ($mode === 'people') {
        return $column . ' = 0';
    }

    return ($mode === 'apps') ? $column . ' > 0' : '';
}

/**
 * The names of a set of applications, in one query; a deleted one is
 * missing.
 *
 * @param int[] $app_ids
 * @return string[] id => name
 */
function ws_task_app_names($app_ids)
{
    static $cache = array();

    $ids = array();

    foreach ((array) $app_ids as $app_id) {
        if (((int) $app_id > 0) && !array_key_exists((int) $app_id, $cache)) {
            $ids[(int) $app_id] = (int) $app_id;
        }
    }

    if (!empty($ids)) {
        foreach ($ids as $app_id) {
            $cache[$app_id] = null;
        }

        foreach ((array) db_items("SELECT id, name FROM api_apps WHERE id IN (" . implode(',', $ids) . ")") as $row) {
            $cache[(int) $row['id']] = (string) $row['name'];
        }
    }

    $out = array();

    foreach ((array) $app_ids as $app_id) {
        if (isset($cache[(int) $app_id])) {
            $out[(int) $app_id] = $cache[(int) $app_id];
        }
    }

    return $out;
}

/**
 * The application that created a task, as the API and the screens carry it.
 * Pure.
 *
 * @param int      $app_id ws_tasks.app_id
 * @param string[] $names  ws_task_app_names()
 * @return array|null id, name (null for a deleted application); null for a person
 */
function ws_task_app_present($app_id, $names)
{
    if ((int) $app_id <= 0) {
        return null;
    }

    return array('id' => (int) $app_id, 'name' => isset($names[(int) $app_id]) ? (string) $names[(int) $app_id] : null);
}

/**
 * "Made by <application>" beside the creator. Pure but for lang().
 *
 * @param array|null $app ws_task_app_present()
 * @return string '' for a person's task
 */
function ws_task_app_label($app)
{
    if (!is_array($app)) {
        return '';
    }

    if ((string) ($app['name'] ?? '') === '') {
        return lang('Made by an application');
    }

    return lang(array('string' => 'Made by {var:1}', 'vars' => (string) $app['name']));
}

/**
 * The conditions of ws_tasks_list()'s filters that do not depend on its
 * scope, the agent channels or "Made by agents", as SQL on t: shared with
 * the views' counts (ws_tasks_view_counts()) so a count reads what its list
 * would. Pure but for the readiness checks.
 *
 * @param array $filters ws_tasks_list()'s filters
 * @return array join (string), where (string[])
 */
function ws_tasks_filters_sql($filters)
{
    $where = array();
    $join = '';

    if (array_key_exists('ids', $filters)) {
        $only = array_values(array_filter(array_map('intval', (array) $filters['ids'])));
        $where[] = empty($only) ? '0 = 1' : "t.id IN (" . implode(',', $only) . ")";
    }

    $status = (string) ($filters['status'] ?? 'open');

    if ($status === 'open') {
        $where[] = "t.status IN ('todo', 'doing', 'waiting')";
    } elseif ($status === 'closed') {
        $where[] = "t.status IN ('done', 'cancelled')";
    } elseif (isset(ws_task_statuses()[$status])) {
        $where[] = "t.status = '" . e($status) . "'";
    }

    if (!empty($filters['from']) && (ws_date_or_null($filters['from']) !== false)) {
        $where[] = "t.due_date >= '" . e(ws_date_or_null($filters['from'])) . "'";
    }

    if (!empty($filters['to']) && (ws_date_or_null($filters['to']) !== false)) {
        $where[] = "t.due_date <= '" . e(ws_date_or_null($filters['to'])) . "'";
    }

    if (!empty($filters['ref_type']) && !empty($filters['ref_id'])) {
        $join .= " INNER JOIN ws_refs r ON r.source_type = 'task' AND r.source_id = t.id
            AND r.ref_type = '" . e($filters['ref_type']) . "' AND r.ref_id = '" . (int) $filters['ref_id'] . "'";
    }

    // Beside another scope than their own.
    foreach (array('in_department' => 't.department_id', 'in_channel' => 't.channel_id') as $key => $column) {
        if ((int) ($filters[$key] ?? 0) > 0) {
            $where[] = $column . " = '" . (int) $filters[$key] . "'";
        }
    }

    if (!empty($filters['updated_since'])) {
        $where[] = "t.updated_at >= '" . (int) $filters['updated_since'] . "'";
    }

    // Every word in the title, as the messages' search finds them
    // (search_words.php), or the task whose number was typed.
    if (trim((string) ($filters['search'] ?? '')) !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_numbers.php');

        $number = ws_task_number_asked($filters['search']);
        $titled = ws_search_words_sql((string) $filters['search'], array(array('sql' => 't.title')));
        $where[] = ($number > 0) ? '(' . $titled . " OR t.id = '" . $number . "')" : $titled;
    }

    // How pressing: one priority, or "hot" for urgent and high together.
    $priority = (string) ($filters['priority'] ?? '');

    if ($priority === 'hot') {
        $where[] = "t.priority IN ('urgent', 'high')";
    } elseif (isset(ws_task_priorities()[$priority])) {
        $where[] = "t.priority = '" . e($priority) . "'";
    }

    // Carrying a label, or none (labels.php).
    $label = (int) ($filters['label'] ?? 0);

    if ($label !== 0) {
        $where[] = ws_labels_ready() ? ws_tasks_label_sql($label) : (($label > 0) ? '0 = 1' : '1 = 1');
    }

    // Holding a value of one of the channel's own fields (task_fields.php).
    if (!empty($filters['field'])) {
        $where[] = ws_tasks_field_sql($filters['field']);
    }

    // Given to each of these people (-1: to nobody; 0 is no condition).
    foreach (array_filter(array_map('intval', (array) ($filters['people'] ?? array()))) as $person) {
        $where[] = ws_tasks_person_sql($person);
    }

    // Standing in one column of a channel's own board (channel_stages.php).
    if (!empty($filters['stage'])) {
        $where[] = ws_tasks_stage_sql($filters['stage'], (array) ($filters['stages'] ?? array()));
    }

    // Made of an item of one task's checklist (subtasks.php).
    if ((int) ($filters['parent'] ?? 0) > 0) {
        $where[] = ws_subtasks_ready() ? "t.parent_task_id = '" . (int) $filters['parent'] . "'" : '0 = 1';
    }

    // After the place the previous page ended on, in the list's order.
    if (!empty($filters['after'])) {
        $where[] = ws_tasks_after_sql($filters['after']);
    }

    // Handed to an assistant (delegation.php): to any, to none, or to one.
    $delegate = (string) ($filters['delegate'] ?? '');

    if (($delegate !== '') && ws_delegation_ready()) {
        if ($delegate === 'none') {
            $where[] = "t.delegate = ''";
        } elseif ($delegate === 'any') {
            $where[] = "t.delegate <> ''";
        } else {
            $where[] = "t.delegate = '" . e($delegate) . "'";
        }
    } elseif (($delegate !== '') && ($delegate !== 'none')) {
        $where[] = '0 = 1';
    }

    // Coming up: due within so many days from the reader's day (today, when
    // handed in), the overdue ones with them.
    if ((int) ($filters['soon'] ?? 0) > 0) {
        $where[] = "t.due_date IS NOT NULL AND t.due_date > '0000-00-00' AND t.due_date <= '" . e(ws_tasks_soon_last_day((int) $filters['soon'], (string) ($filters['today'] ?? ''))) . "'";
    }

    return array('join' => $join, 'where' => $where);
}

/**
 * Tasks for a list, filtered, with only what the reader may see.
 *
 * @param array $viewer
 * @param array $filters scope (mine | created | department | channel | all),
 *                       status (open | done | all | a status), department_id,
 *                       channel_id (each read by its own scope;
 *                       in_department and in_channel narrow any scope),
 *                       from, to (due date range), ref_type, ref_id,
 *                       updated_since, delegate (any | none | an assistant's
 *                       key), limit, agent_channels ('' | include |
 *                       only; only the readers that pass it leave agent
 *                       channels' tasks out: ws_tasks_agent_rule()),
 *                       made_by ('' | people | apps: ws_task_made_by_sql()),
 *                       today (Y-m-d: the reader's day the due labels and
 *                       "overdue" read; the site's day when left out),
 *                       ids (int[]: these tasks alone; none when empty),
 *                       search (words of the title, or a number: T-41), priority (a priority
 *                       or hot), label (a label id; -1 none), people
 *                       (int[]: user ids that are all on the task; -1
 *                       nobody is, 0 no condition), stage (a
 *                       column row with its board's stages: ws_tasks_stage_sql()),
 *                       parent (the task whose item it was made of),
 *                       after (a place in the list: ws_tasks_after_sql()),
 *                       field (ws_task_field_filter_check()'s filter),
 *                       seen_sql (string[]: conditions that leave out what a
 *                       reader held to a second person's may not see:
 *                       ws_api_tasks_both_sql())
 * @param array|null $more set to the place of the last row read when more
 *                         rows may follow it (ws_tasks_place()), else null
 * @return array[] briefs
 */
function ws_tasks_list($viewer, $filters, &$more = null)
{
    $more = null;
    $where = array();
    $join = '';
    $me = (int) $viewer['id'];
    $scope = (string) ($filters['scope'] ?? 'mine');

    switch ($scope) {
        case 'created':
            $where[] = "t.creator_id = '" . $me . "'";
            break;

        case 'department':
            $department_id = (int) ($filters['department_id'] ?? 0);

            if ($department_id > 0) {
                $where[] = "t.department_id = '" . $department_id . "'";
            } else {
                $mine = ws_user_department_ids($me);
                $where[] = empty($mine) ? '0 = 1' : "t.department_id IN (" . implode(',', $mine) . ")";
            }
            break;

        case 'channel':
            $where[] = "t.channel_id = '" . (int) ($filters['channel_id'] ?? 0) . "'";
            break;

        case 'all':
            break;

        default:
            $join = " INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . $me . "'";
            break;
    }

    $narrowed = ws_tasks_filters_sql($filters);
    $join .= $narrowed['join'];
    $where = array_merge($where, $narrowed['where'], (array) ($filters['seen_sql'] ?? array()));

    // An agent channel's tasks stay apart, for the readers that ask
    // (My Tasks, GET /workspace/tasks).
    if (array_key_exists('agent_channels', $filters)) {
        $agent_sql = ws_tasks_agent_sql(ws_tasks_agent_rule(ws_tasks_agent_channels(), $filters['agent_channels'], (int) ($filters['channel_id'] ?? 0), $scope === 'mine'));

        if ($agent_sql !== '') {
            $where[] = $agent_sql;
        }
    }

    // Made by agents: all, without them, or them alone ("Created by me"
    // leaves them out unless they alone are asked for).
    $made_by_sql = ws_task_made_by_sql($filters['made_by'] ?? '', $scope, ws_task_app_ready());

    if ($made_by_sql !== '') {
        $where[] = $made_by_sql;
    }

    $limit = max(1, min(500, (int) ($filters['limit'] ?? 200)));

    $where[] = ws_task_live_sql('t');

    // One row past the rows read tells whether more follow them.
    $rows = (array) db_items("SELECT DISTINCT t.* FROM ws_tasks t" . $join
        . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where))
        . " ORDER BY (t.status IN ('done', 'cancelled')), t.due_date IS NULL, t.due_date, FIELD(t.priority, 'urgent', 'high', 'normal', 'low'), t.id DESC
        LIMIT " . ($limit * 2 + 1));
    $beyond = (count($rows) > $limit * 2);
    $rows = array_slice($rows, 0, $limit * 2);

    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
    }

    $assignees = ws_task_assignees_map($ids);
    $before = ws_tasks_ahead($viewer, $rows);
    ws_people($assignees ? array_merge(...array_values($assignees)) : array());
    $rows = ws_tasks_with_parts($rows);
    $out = array();
    $read = 0;

    foreach ($rows as $row) {
        $task_id = (int) $row['id'];
        $read++;

        if (!ws_can_see_task($viewer, $row, $assignees[$task_id] ?? array())) {
            continue;
        }

        $row['_ws_today'] = (string) ($filters['today'] ?? '');

        $brief = ws_task_brief($row, $assignees[$task_id] ?? array());
        $brief['can_edit'] = ws_can_edit_task($viewer, $row, $assignees[$task_id] ?? array());
        // "Delete" in the row's menu (ws_task_bin.php).
        $brief['can_delete'] = ws_task_can_delete($viewer, $row);
        $out[] = $brief;

        if (count($out) >= $limit) {
            break;
        }
    }

    ws_tasks_ahead_end($before);

    // Rows past the last one read, hidden ones included, are the next page.
    if (($read > 0) && (($read < count($rows)) || $beyond)) {
        $more = ws_tasks_place($rows[$read - 1]);
    }

    return $out;
}

/**
 * Whether "Made by agents" keeps a task in a view: ws_task_made_by_sql() on
 * one task. Pure.
 *
 * @param string $mode  ws_task_made_by_mode()
 * @param string $scope the view
 * @param bool   $ready ws_task_app_ready()
 * @param bool   $app   an application made the task
 * @return bool
 */
function ws_task_made_by_keeps($mode, $scope, $ready, $app)
{
    $mode = ws_task_made_by_mode($mode);

    if (!$ready) {
        return $mode !== 'apps';
    }

    if (($mode === '') && ($scope === 'created')) {
        $mode = 'people';
    }

    if ($mode === 'people') {
        return !$app;
    }

    return ($mode === 'apps') ? (bool) $app : true;
}

/**
 * My Tasks' views counted from grouped task rows: what each view would list
 * with the filters set, and how many agent channels' tasks the pressed view
 * holds whether the "Agent channels" toggle is on or off. The reader may see
 * a group's tasks as ws_can_see_task() decides. Pure.
 *
 * @param array[] $groups channel_id, department_id, assigned (the reader is
 *                        on it), created (the reader made it), app (an
 *                        application made it), n
 * @param array   $context scopes (the views counted), pressed (the view
 *                         shown), department_id (the department filter),
 *                         my_departments, lead_departments (int[]), board
 *                         (bool), readable (channel id => bool), agents
 *                         (ws_tasks_agent_channels()), agent_mode,
 *                         made_by, app_ready
 * @return array views (view => count), agents (int)
 */
function ws_tasks_view_counts_tally($groups, $context)
{
    $scopes = (array) ($context['scopes'] ?? array());
    $pressed = (string) ($context['pressed'] ?? '');
    $department = (int) ($context['department_id'] ?? 0);
    $mine = array_map('intval', (array) ($context['my_departments'] ?? array()));
    $lead = array_map('intval', (array) ($context['lead_departments'] ?? array()));
    $readable = (array) ($context['readable'] ?? array());
    $agents = (array) ($context['agents'] ?? array());
    $mode = (string) ($context['agent_mode'] ?? '');
    $views = array_fill_keys($scopes, 0);
    $agent_count = 0;
    $rules = array();

    foreach ($scopes as $scope) {
        $rules[$scope] = ws_tasks_agent_rule($agents, $mode, 0, $scope === 'mine');
    }

    foreach ((array) $groups as $group) {
        $channel = (int) ($group['channel_id'] ?? 0);
        $dept = (int) ($group['department_id'] ?? 0);
        $assigned = !empty($group['assigned']);
        $created = !empty($group['created']);
        $n = (int) ($group['n'] ?? 0);

        if ($assigned || $created) {
            $visible = true;
        } elseif ($channel > 0) {
            $visible = !empty($readable[$channel]);
        } else {
            $visible = !empty($context['board']) || (($dept > 0) && in_array($dept, $lead, true));
        }

        if (!$visible || ($n <= 0)) {
            continue;
        }

        foreach ($scopes as $scope) {
            switch ($scope) {
                case 'mine':
                    $in = $assigned;
                    break;

                case 'created':
                    $in = $created;
                    break;

                case 'department':
                    $in = ($department > 0) ? ($dept === $department) : in_array($dept, $mine, true);
                    break;

                case 'all':
                    $in = !empty($context['board']);
                    break;

                default:
                    $in = false;
            }

            if (!$in || !ws_task_made_by_keeps($context['made_by'] ?? '', $scope, !empty($context['app_ready']), !empty($group['app']))) {
                continue;
            }

            if (ws_tasks_agent_keeps($rules[$scope], $channel)) {
                $views[$scope] += $n;
            }

            if (($scope === $pressed) && ($channel > 0) && isset($agents[$channel])) {
                $agent_count += $n;
            }
        }
    }

    return array('views' => $views, 'agents' => $agent_count);
}

/**
 * The counts of My Tasks' views (ws_tasks_view_counts_tally()), read with
 * the list's filters in one grouped query.
 *
 * @param array    $viewer
 * @param array    $filters ws_tasks_list()'s filters, label included
 * @param string[] $scopes  the views counted (mine, created, department, all)
 * @return array views (view => count), agents (int)
 */
function ws_tasks_view_counts($viewer, $filters, $scopes)
{
    $me = (int) $viewer['id'];
    $board = !empty($viewer['board']);
    $scopes = array_values(array_filter((array) $scopes, function ($scope) use ($board) {
        return in_array($scope, array('mine', 'created', 'department'), true) || (($scope === 'all') && $board);
    }));
    $department = (int) ($filters['department_id'] ?? 0);
    $my_departments = ws_user_department_ids($me);
    $narrowed = ws_tasks_filters_sql(array_diff_key((array) $filters, array_flip(array('ids', 'after', 'stage', 'parent', 'ref_type', 'ref_id'))));
    $where = $narrowed['where'];
    $where[] = ws_task_live_sql('t');

    // Every row a counted view can hold: the whole site for the board
    // holder's "Everyone", else the reader's own and their departments'.
    if (!$board) {
        $departments = array_values(array_unique(array_merge($my_departments, ($department > 0) ? array($department) : array())));
        $where[] = "(a.task_id IS NOT NULL OR t.creator_id = '" . $me . "'"
            . (empty($departments) ? '' : " OR t.department_id IN (" . implode(',', $departments) . ")") . ")";
    }

    $app = ws_task_app_ready() ? '(t.app_id > 0)' : '0';
    $groups = (array) db_items("SELECT t.channel_id, t.department_id, (a.task_id IS NOT NULL) AS assigned,
        (t.creator_id = '" . $me . "') AS created, " . $app . " AS app, COUNT(*) AS n
        FROM ws_tasks t LEFT JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . $me . "'" . $narrowed['join'] . "
        WHERE " . implode(' AND ', $where) . "
        GROUP BY t.channel_id, t.department_id, assigned, created, app");

    // Whether the reader may read each channel the groups name, read at once.
    $channel_ids = array_values(array_unique(array_filter(array_map('intval', array_column($groups, 'channel_id')))));
    $readable = array();

    if (!empty($channel_ids)) {
        foreach ((array) db_items("SELECT * FROM ws_channels WHERE id IN (" . implode(',', $channel_ids) . ")") as $channel) {
            $readable[(int) $channel['id']] = ws_can_read_channel($viewer, $channel);
        }
    }

    return ws_tasks_view_counts_tally($groups, array(
        'scopes'           => $scopes,
        'pressed'          => (string) ($filters['scope'] ?? 'mine'),
        'department_id'    => $department,
        'my_departments'   => $my_departments,
        'lead_departments' => $board ? array() : ws_lead_task_departments($me),
        'board'            => $board,
        'readable'         => $readable,
        'agents'           => ws_tasks_agent_channels(),
        'agent_mode'       => (string) ($filters['agent_channels'] ?? ''),
        'made_by'          => (string) ($filters['made_by'] ?? ''),
        'app_ready'        => ws_task_app_ready(),
    ));
}

/**
 * Where a task row stands in ws_tasks_list()'s order: finished last, no due
 * date after a due date, the due date, the priority, the newest first. Pure.
 *
 * @param array $row a ws_tasks row
 * @return array c (finished), n (no due date), d (the due date), p (the
 *               priority's rank, 0 for one not known), i (the id)
 */
function ws_tasks_place($row)
{
    $rank = array_search((string) ($row['priority'] ?? ''), array('urgent', 'high', 'normal', 'low'), true);
    $due = (string) ($row['due_date'] ?? '');

    return array(
        'c' => in_array((string) ($row['status'] ?? ''), array('done', 'cancelled'), true) ? 1 : 0,
        'n' => ($row['due_date'] ?? null) === null ? 1 : 0,
        'd' => ($row['due_date'] ?? null) === null ? '' : $due,
        'p' => ($rank === false) ? 0 : $rank + 1,
        'i' => (int) ($row['id'] ?? 0),
    );
}

/**
 * A place as a cursor a client hands back, and back again: null for one
 * that is not readable. Pure.
 *
 * @param array $place ws_tasks_place()
 * @return string
 */
function ws_tasks_cursor_encode($place)
{
    return rtrim(strtr(base64_encode(json_encode(array_values(array(
        (int) $place['c'], (int) $place['n'], (string) $place['d'], (int) $place['p'], (int) $place['i'],
    )))), '+/', '-_'), '=');
}

/**
 * @param string $cursor
 * @return array|null ws_tasks_place()'s shape
 */
function ws_tasks_cursor_decode($cursor)
{
    $raw = base64_decode(strtr((string) $cursor, '-_', '+/'), true);
    $parts = ($raw === false) ? null : json_decode($raw, true);

    if (!is_array($parts) || (count($parts) !== 5) || !is_int($parts[0]) || !is_int($parts[1]) || !is_string($parts[2]) || !is_int($parts[3]) || !is_int($parts[4])) {
        return null;
    }

    $date = $parts[2];

    if (!in_array($parts[0], array(0, 1), true) || !in_array($parts[1], array(0, 1), true) || ($parts[3] < 0) || ($parts[3] > 4) || ($parts[4] <= 0)
        || (($parts[1] === 0) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) || (($parts[1] === 1) && ($date !== ''))) {
        return null;
    }

    return array('c' => $parts[0], 'n' => $parts[1], 'd' => $date, 'p' => $parts[3], 'i' => $parts[4]);
}

/**
 * The rows after a place in ws_tasks_list()'s order, as SQL on t. Pure.
 *
 * @param array $place ws_tasks_place()
 * @return string
 */
function ws_tasks_after_sql($place)
{
    $finished = "(t.status IN ('done', 'cancelled'))";
    $undated = '(t.due_date IS NULL)';
    $rank = "FIELD(t.priority, 'urgent', 'high', 'normal', 'low')";
    $p = (int) $place['p'];
    $tail = '(' . $rank . ' > ' . $p . ' OR (' . $rank . ' = ' . $p . " AND t.id < '" . (int) $place['i'] . "'))";

    if ((int) $place['n'] === 1) {
        $dated = '(' . $undated . ' = 1 AND ' . $tail . ')';
    } else {
        $d = "'" . e((string) $place['d']) . "'";
        $dated = '(' . $undated . ' = 1 OR (' . $undated . ' = 0 AND (t.due_date > ' . $d . ' OR (t.due_date = ' . $d . ' AND ' . $tail . '))))';
    }

    $c = (int) $place['c'];

    return '(' . $finished . ' > ' . $c . ' OR (' . $finished . ' = ' . $c . ' AND ' . $dated . '))';
}

/**
 * The tasks carrying a label, or none for -1, as SQL on t. Pure.
 *
 * @param int $label
 * @return string
 */
function ws_tasks_label_sql($label)
{
    $label = (int) $label;

    if ($label < 0) {
        return 'NOT EXISTS (SELECT 1 FROM ws_task_labels tl WHERE tl.task_id = t.id)';
    }

    return "EXISTS (SELECT 1 FROM ws_task_labels tl WHERE tl.task_id = t.id AND tl.label_id = '" . $label . "')";
}

/**
 * The tasks a person is on, or those nobody is on for -1, as SQL on t. Pure.
 *
 * @param int $person a user id or -1
 * @return string
 */
function ws_tasks_person_sql($person)
{
    $person = (int) $person;

    if ($person < 0) {
        return 'NOT EXISTS (SELECT 1 FROM ws_task_assignees ta WHERE ta.task_id = t.id)';
    }

    return "EXISTS (SELECT 1 FROM ws_task_assignees ta WHERE ta.task_id = t.id AND ta.user_id = '" . $person . "')";
}

/**
 * The tasks standing in a column of a channel's own board, as SQL on t:
 * those of its channel and status that name it, and for the first column of
 * a status those that name no other column of that status, as
 * ws_channel_stage_of_task() places them. Pure.
 *
 * @param array   $stage  id, channel_id, status
 * @param array[] $stages the channel's columns in the board's order
 * @return string
 */
function ws_tasks_stage_sql($stage, $stages)
{
    $id = (int) $stage['id'];
    $status = (string) $stage['status'];
    $sql = "t.channel_id = '" . (int) $stage['channel_id'] . "' AND t.status = '" . e($status) . "'";
    $first = ws_channel_stage_first($stages, $status);

    if (($first === null) || ((int) $first['id'] !== $id)) {
        return '(' . $sql . " AND t.stage_id = '" . $id . "')";
    }

    $others = array();

    foreach ((array) $stages as $row) {
        if (((string) $row['status'] === $status) && ((int) $row['id'] !== $id)) {
            $others[] = (int) $row['id'];
        }
    }

    return '(' . $sql . (empty($others) ? '' : ' AND t.stage_id NOT IN (' . implode(',', $others) . ')') . ')';
}

/**
 * The cards of tasks inside a channel, what they are drawn from read for all
 * of them at once. Who may see and change each is asked a task at a time.
 *
 * @param array   $viewer
 * @param array[] $rows ws_tasks rows
 * @return array task id => html (ws_task_card_html()), can_delete
 *               (ws_task_can_delete())
 */
function ws_task_cards($viewer, $rows)
{
    if (empty($rows)) {
        return array();
    }

    $assignees = ws_task_assignees_map(array_column($rows, 'id'));
    $before = ws_tasks_ahead($viewer, $rows);
    ws_people($assignees ? array_merge(...array_values($assignees)) : array());
    $covers = ws_task_covers_map($viewer, $rows);
    $cards = array();

    foreach (ws_tasks_with_parts($rows) as $task) {
        $task_id = (int) $task['id'];
        $task['_ws_cover'] = $covers[$task_id] ?? null;
        $cards[$task_id] = array(
            'html'       => ws_task_card_html($viewer, $task, $assignees[$task_id] ?? array()),
            'can_delete' => ws_task_can_delete($viewer, $task),
        );
    }

    ws_tasks_ahead_end($before);

    return $cards;
}

/**
 * A task as a card inside a channel: title, people, due date and the buttons
 * that move it along, drawn for this reader.
 *
 * @param array $viewer
 * @param array $task
 * @param int[] $assignees
 * @return string
 */
function ws_task_card_html($viewer, $task, $assignees)
{
    if (!ws_can_see_task($viewer, $task, $assignees)) {
        return '<div class="ws-task-card ws-task-card-hidden">' . h(ws_task_number($task['id'])) . '</div>';
    }

    $brief = ws_task_brief(array('_ws_today' => ws_task_reader_today()) + $task, $assignees);
    $can_edit = ws_can_edit_task($viewer, $task, $assignees);

    $people = '';

    foreach ($brief['assignees'] as $person) {
        $people .= '<span class="ws-task-person" title="' . h($person['name']) . '">' . pg_avatar_markup(array('name' => '') + $person) . h($person['name']) . '</span>';
    }

    if ($people === '') {
        $people = '<span class="fg-secondary">' . h(lang('Nobody yet')) . '</span>';
    }

    $progress = '';

    if ($brief['progress'] !== null) {
        $share = $brief['progress'];
        $share_label = lang(array('string' => '{var:1} of {var:2} item{suffix:2} done', 'vars' => array($share['done'], $share['total']), 'suffix' => array('', ((int) $share['total'] === 1) ? '' : 's')));

        // The bar is named with the sentence; the wrapper's title only
        // serves the mouse.
        $progress = '<div class="ws-task-progress' . ($share['complete'] ? ' ws-task-progress-full' : '') . '" title="' . h($share_label) . '">'
            . '<div class="progress" role="progressbar" aria-label="' . h($share_label) . '" aria-valuenow="' . (int) $share['percent'] . '" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width: ' . (int) $share['percent'] . '%"></div></div>'
            . '<span>' . h($share['done'] . '/' . $share['total'] . ' · ' . lang(array('string' => '{var:1}%', 'vars' => $share['percent']))) . '</span>'
            . '</div>';

        if ($share['complete'] && $brief['open']) {
            $progress .= '<div class="ws-task-progress-hint"><i class="bi bi-check2-all me-1"></i>' . h(lang('Every item is done.')) . '</div>';
        }
    }

    if ((int) ($task['notes_count'] ?? 0) > 0) {
        $progress .= '<div class="ws-task-card-notes"><i class="bi bi-journal-text me-1"></i>' . h(lang(array('string' => '{var:1} note{suffix:1}', 'vars' => (int) $task['notes_count'], 'suffix' => ((int) $task['notes_count'] === 1) ? '' : 's'))) . '</div>';
    }

    // Waiting for open tasks (task_links.php): said on the card, and asked
    // about before it is started.
    $waits = '';

    if ($brief['open'] && !empty($brief['blocked_by'])) {
        $numbers = array();

        foreach ($brief['blocked_by'] as $blocker) {
            $numbers[] = $blocker['number'];
        }

        $waits = implode(', ', $numbers);
        $progress .= '<div class="ws-task-card-blocked"><i class="bi bi-lock me-1"></i>' . h(lang(array('string' => 'Waiting for {var:1}', 'vars' => $waits))) . '</div>';
    }

    // The foot: Start and Done follow the status; Open always. Each shows a
    // short word, its full name in aria-label and title.
    $foot_parts = array(
        'start' => array('pg-button-quiet', ' data-ws-task-status="doing" data-ws-task="' . (int) $task['id'] . '"' . (($waits !== '') ? ' data-ws-blocked="' . h($waits) . '"' : ''), 'bi-play-circle', lang('Begin'), lang('Start work')),
        'done'  => array('pg-button-ghost', ' data-ws-task-status="done" data-ws-task="' . (int) $task['id'] . '"', 'bi-check2-circle', lang('Done'), lang('Mark done')),
        'open'  => array('pg-button-ghost ws-card-push', ' data-ws-task-open="' . (int) $task['id'] . '"', 'bi-box-arrow-up-right', lang('Open it'), lang('Open task')),
    );
    $buttons = '';

    foreach (ws_task_card_foot_buttons((string) $task['status'], $can_edit, (bool) $brief['open']) as $key) {
        $part = $foot_parts[$key];
        $buttons .= '<button type="button" class="pg-button pg-button-sm ' . $part[0] . '"' . $part[1] . ' title="' . h($part[4]) . '" aria-label="' . h($part[4]) . '">'
            . '<i class="bi ' . $part[2] . '" aria-hidden="true"></i>' . h($part[3]) . '</button>';
    }

    // The cover the Board shows (ws_task_files.php), handed in by
    // ws_task_cards(); hidden where the browser turned the Board's "Show
    // covers" off.
    $cover = array_key_exists('_ws_cover', $task) ? $task['_ws_cover'] : (ws_task_covers_map($viewer, array($task))[(int) $task['id']] ?? null);
    $cover = $cover ? '<img class="ws-task-card-cover" src="' . h($cover['url']) . '" alt="" loading="lazy">' : '';

    // The status pill reads the channel's own column where it is named apart
    // from its status (channel_stages.php), the status in its title.
    $status_pill = '<span class="pg-pill pg-tone-gray ws-task-status"' . ((($brief['stage_chip'] ?? '') !== '') ? ' title="' . h($brief['status_label']) . '">' . h($brief['stage_chip']) : '>' . h($brief['status_label'])) . '</span>';
    // High amber, urgent rose: the Today card's and the task lists' badge.
    $priority_pill = ($task['priority'] === 'urgent' || $task['priority'] === 'high')
        ? '<span class="pg-pill ' . (($task['priority'] === 'urgent') ? 'pg-tone-rose' : 'pg-tone-amber') . ' ws-task-priority">' . h(ws_task_priorities()[$task['priority']]) . '</span>'
        : '';

    // One shell with the channel's other cards: the tile, the number before
    // the title, due date and people in the quiet line, the pills, the foot.
    return '<div class="ws-task-card ws-card ws-task-' . h($task['status']) . ' ws-priority-' . h($task['priority']) . '" data-ws-task-card="' . (int) $task['id'] . '" data-ws-status="' . h($task['status']) . '" data-ws-due="' . h((string) $brief['due_date']) . '" data-ws-updated="' . (int) $task['updated_at'] . '">
            ' . $cover . '
            <div class="ws-card-head">
                <span class="ws-card-tile"><i class="bi bi-check2-square" aria-hidden="true"></i></span>
                <div class="ws-card-heading">
                    <div class="ws-card-title"><span class="ws-card-num ws-task-number">' . h($brief['number']) . '</span><span class="ws-task-card-title text-break">' . h($brief['title']) . '</span></div>
                    <div class="ws-card-sub ws-task-card-meta">
                        <span class="' . ($brief['overdue'] ? 'fg-danger' : '') . '"><i class="bi bi-calendar-event me-1" aria-hidden="true"></i>' . h($brief['due_label']) . '</span>
                        ' . (($brief['estimate_label'] !== '') ? '<span><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>' . h($brief['estimate_label']) . '</span>' : '') . '
                        ' . (($brief['time_label'] !== '') ? '<span class="ws-task-time-tag" title="' . h(lang('Time spent')) . '"><i class="bi bi-stopwatch me-1" aria-hidden="true"></i>' . h($brief['time_label']) . '</span>' : '') . '
                        ' . ($brief['recurring'] ? '<span title="' . h(lang('Repeating task')) . '"><i class="bi bi-arrow-repeat"></i></span>' : '') . '
                        ' . $people . '
                    </div>
                </div>
            </div>
            ' . ws_task_label_chips_html($brief['labels']) . '
            ' . ws_task_field_badges_html($brief['field_line']) . '
            ' . $progress . '
            <div class="ws-card-pills">' . $status_pill . $priority_pill . '</div>
            <div class="ws-card-foot">' . $buttons . '</div>
        </div>';
}

/**
 * Which buttons a task card's foot gets: Start while it is to do, Done
 * while it is open, both only for a reader who may change it; Open always.
 *
 * @param string $status   the task's status
 * @param bool   $can_edit whether the reader may change it
 * @param bool   $open     whether the task is still open
 * @return string[] start, done, open in their order
 */
function ws_task_card_foot_buttons($status, $can_edit, $open)
{
    $keys = array();

    if ($can_edit && $open) {
        if ($status === 'todo') {
            $keys[] = 'start';
        }

        $keys[] = 'done';
    }

    $keys[] = 'open';

    return $keys;
}

/**
 * What "New task" starts with when a task is duplicated from its menu.
 * Nothing is written: the form opens filled and the copy is made only by
 * "Create the task". The title, the description (its checklist unticked,
 * given by the caller), the people, the priority, the department, the
 * channel, the column, the labels and the channel's task field values
 * come along; dates, notes, time spent,
 * the repeat and sub-tasks do not. The tags of the description come with
 * their names, so the form draws them as chips and lists the records under
 * "Tagged records"; the chosen cover comes along while the copy tags it.
 *
 * @param array $task        the ws_tasks row
 * @param string $description the description with its checklist unticked
 * @param int[] $assignees   the people on the task
 * @param int[] $labels      the task's label ids
 * @param array $refs        ws_refs_resolve() of the description's tags
 * @param array $fields      ws_task_field_values() of the task
 * @return array the defaults the task drawer reads
 */
function ws_task_duplicate_defaults($task, $description, $assignees, $labels = array(), $refs = array(), $fields = array())
{
    $ids = function ($list) {
        $out = array();

        foreach ((array) $list as $id) {
            if ((int) $id > 0 && !in_array((int) $id, $out, true)) {
                $out[] = (int) $id;
            }
        }

        return $out;
    };

    $priority = (string) ($task['priority'] ?? 'normal');

    if (!array_key_exists($priority, ws_task_priorities())) {
        $priority = 'normal';
    }

    $defaults = array(
        'copy_of'       => (int) ($task['id'] ?? 0),
        'copy_number'   => ws_task_number((int) ($task['id'] ?? 0)),
        'title'         => (string) ($task['title'] ?? ''),
        'description'   => (string) $description,
        'assignees'     => $ids($assignees),
        'priority'      => $priority,
        'department_id' => max(0, (int) ($task['department_id'] ?? 0)),
        'channel_id'    => max(0, (int) ($task['channel_id'] ?? 0)),
        'labels'        => $ids($labels),
        'description_labels' => array(),
        'refs'          => array(),
    );

    // The names of the tags, as ws_task_detail() gives them to the drawer;
    // records only (not people) for "Tagged records", each once.
    foreach (ws_tokens($defaults['description']) as $token) {
        $key = $token['type'] . ':' . $token['id'];
        $tag = '<' . $token['sigil'] . $key . '>';

        if (!isset($refs[$key]) || isset($defaults['description_labels'][$tag])) {
            continue;
        }

        $defaults['description_labels'][$tag] = (string) $refs[$key]['label'];

        if ($token['sigil'] === '#') {
            $defaults['refs'][] = $refs[$key] + array('token' => $tag);
        }
    }

    $cover = ws_task_duplicate_cover($task['cover_file_id'] ?? 0, $defaults['description']);

    if ($cover !== 0) {
        $defaults['cover_file_id'] = $cover;
    }

    // The channel's own task fields' values go along (task_fields.php);
    // the copy writes them once it is made.
    if (!empty($fields) && $defaults['channel_id'] > 0) {
        $defaults['fields'] = (object) $fields;
    }

    // The column only counts in the channel the copy goes to.
    if ((int) ($task['stage_id'] ?? 0) > 0 && $defaults['channel_id'] > 0) {
        $defaults['stage_id'] = (int) $task['stage_id'];
    }

    return $defaults;
}

/**
 * ws_task_duplicate_defaults() of a task as it is now, for a copy made
 * without the form: a label moved to the archive is not given again.
 *
 * @param array $viewer
 * @param array $task the ws_tasks row
 * @return array
 */
function ws_task_duplicate_read($viewer, $task)
{
    $id = (int) $task['id'];
    $description = ws_recurrence_description($task);
    $labels = array();

    foreach ((array) (ws_task_labels_map(array($id))[$id] ?? array()) as $label) {
        if (!is_array($label) || empty($label['archived'])) {
            $labels[] = is_array($label) ? (int) ($label['id'] ?? 0) : (int) $label;
        }
    }

    return ws_task_duplicate_defaults(
        $task,
        $description,
        ws_task_assignees_map(array($id))[$id] ?? array(),
        $labels,
        ws_refs_resolve($viewer, ws_tokens($description)),
        ws_task_field_values($task)
    );
}

/**
 * What a new task gets once its row is there, for the API and an
 * assistant's proposal: its labels, its values of the channel's own fields,
 * a copy's cover (ws_task_duplicate_cover()) and its card in its channel.
 *
 * @param array $viewer
 * @param int   $task_id
 * @param array $parts  labels (ids), fields (id => value, checked),
 *                      cover (0 automatic), channel_id (0 for no card)
 * @param int   $app_id the application writing for its owner, 0 for the person
 * @return array|null what the task's tags woke (ws_task_ask_tags()), null without a card
 */
function ws_task_made_write($viewer, $task_id, $parts, $app_id = 0)
{
    $task_id = (int) $task_id;

    if (!empty($parts['labels'])) {
        ws_task_labels_write(ws_task($task_id), $parts['labels']);
    }

    if (!empty($parts['fields'])) {
        ws_task_fields_write(ws_task($task_id), $parts['fields']);
    }

    if (((int) ($parts['cover'] ?? 0) !== 0) && ws_task_cover_ready()) {
        db("UPDATE ws_tasks SET cover_file_id = '" . (int) $parts['cover'] . "' WHERE id = '" . $task_id . "'");
    }

    if ((int) ($parts['channel_id'] ?? 0) <= 0) {
        return null;
    }

    $sent = ws_message_send($viewer, ws_channel($parts['channel_id']), '', array('kind' => 'task', 'task_id' => $task_id, 'app_id' => (int) $app_id));

    if (!$sent['ok']) {
        return null;
    }

    db("UPDATE ws_tasks SET source_message_id = '" . (int) $sent['message_id'] . "' WHERE id = '" . $task_id . "'");
    $made = ws_task($task_id);

    return ws_task_ask_tags($viewer, $made, '', ws_task_tag_text($made), (int) $app_id > 0);
}

/**
 * The cover a duplicate starts with: -1 (none) as it was, a chosen picture
 * only while the copy's description still tags that file, else 0
 * (automatic). Pure.
 *
 * @param int    $cover_file_id the source's ws_tasks.cover_file_id
 * @param string $description   the copy's description
 * @return int
 */
function ws_task_duplicate_cover($cover_file_id, $description)
{
    $cover_file_id = (int) $cover_file_id;

    if ($cover_file_id === -1) {
        return -1;
    }

    if ($cover_file_id > 0) {
        foreach (ws_tokens($description) as $token) {
            if (($token['type'] === 'file') && ((int) $token['id'] === $cover_file_id)) {
                return $cover_file_id;
            }
        }
    }

    return 0;
}
