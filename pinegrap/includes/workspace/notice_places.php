<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - where a notification is counted in the Workspace list of the
 * main menu: a channel's unread notification lines (ws_inbox rows with a
 * channel) on that channel's row, a discussion's on the discussion's row;
 * one "My discussions" does not list gets a row of its own while the line
 * stands, when its parent channel is a row of the list.
 * A line with no channel counts on the cell of the tools dock whose screen it
 * opens (ws_notice_tool_kinds()): a task, a note or a flow as one record
 * however many lines name it, anything else line by line. The sum of what was
 * placed is the count the list and the menu show.
 *
 * The bell is not changed by this: ws_inbox_unread_count() keeps counting
 * every line.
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

/**
 * The reader's unread notification lines that belong to a channel, counted
 * per channel (a discussion is a channel of its own).
 *
 * @param int $user_id
 * @return int[] channel id => count
 */
function ws_notice_lines($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT channel_id, COUNT(*) AS lines_count
        FROM ws_inbox
        WHERE user_id = '" . $user_id . "' AND read_at = 0 AND channel_id > 0
        GROUP BY channel_id") as $row) {
        $out[(int) $row['channel_id']] = (int) $row['lines_count'];
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The tools dock's cells
   --------------------------------------------------------------------------- */

/**
 * The cells of the tools dock a notification can count on.
 *
 * @return array key => true
 */
function ws_notice_tool_cells()
{
    return array('tasks' => true, 'notes' => true, 'wtables' => true, 'flows' => true, 'calendar' => true, 'my_calendar' => true);
}

/**
 * Every kind of line ws_notify() writes, and the cell of the tools dock its
 * line counts on when it names no channel: the cell of the screen the line
 * opens (ws_inbox_describe()). '' is the bell alone: a line about a channel
 * counts on the channel's row, an e-mail's in Communication, a scheduled
 * message's on the scheduled screen. A failed scheduled action opens the
 * flow list when Flows lists the scheduled actions (ws_flows_scheduled()),
 * else the scheduled screen. Pure.
 *
 * @param bool $scheduled_on_flows does the flow list end with the reader's
 *                                 scheduled actions?
 * @return array kind => cell key or ''
 */
function ws_notice_tool_kinds($scheduled_on_flows = true)
{
    return array(
        // A task's page (workspace_tasks.php?task=…).
        'assigned'           => 'tasks',
        'task_taken'         => 'tasks',
        'work_handed'        => 'tasks',
        'completed'          => 'tasks',
        'note'               => 'tasks',
        'unblocked'          => 'tasks',
        'task_note'          => 'tasks',
        'task_reminder'      => 'tasks',
        'task_overdue'       => 'tasks',
        'task_assistant'     => 'tasks',
        'calendar_refused'   => 'tasks',
        'timer_kept'         => 'tasks',
        // A note, or the notes screen.
        'note_shared'        => 'notes',
        'note_updated'       => 'notes',
        'note_answer'        => 'notes',
        'note_answer_ai'     => 'notes',
        'note_group_added'   => 'notes',
        'note_group_shared'  => 'notes',
        'wtable_shared'      => 'wtables',
        'wtable_taken'       => 'wtables',
        // A run on the canvas, or the flow list.
        'flow_finished'      => 'flows',
        'flow_shared'        => 'flows',
        'flows_stopped'      => 'flows',
        'flow_taken_over'    => 'flows',
        'scheduled_failed'   => $scheduled_on_flows ? 'flows' : '',
        'meeting_soon'       => 'calendar',
        'leave_entered'      => 'calendar',
        'leave_changed'      => 'calendar',
        'leave_removed'      => 'calendar',
        'plan_reminder'      => 'my_calendar',
        // The bell alone.
        'ack_reminder'       => '',
        'agent_answer'       => '',
        'approval_answered'  => '',
        'approval_decided'   => '',
        'approval_reminder'  => '',
        'approval_requested' => '',
        'assist_decide'      => '',
        'call'               => '',
        'canvas_edited'      => '',
        'change_said'        => '',
        'guest_message'      => '',
        'invited'            => '',
        'mail_app_limit'     => '',
        'mail_assigned'      => '',
        'mail_customer'      => '',
        'mail_held'          => '',
        'mail_no_answer'     => '',
        'mail_remind'        => '',
        'mail_unheld'        => '',
        'mail_unsent'        => '',
        'mention'            => '',
        'owner'              => '',
        'question_asked'     => '',
        'removed'            => '',
        'scheduled_message'  => '',
        'scheduled_notice'   => '',
        'stand_in_moved'     => '',
        'stand_in_named'     => '',
        'stand_in_released'  => '',
        'thread'             => '',
    );
}

/**
 * The tables a line's record is read through: a note line's note (gone once
 * deleted), and a finished run's flow (ws_inbox_flow_run(); gone once binned).
 *
 * @return array note (bool), flow (bool)
 */
function ws_notice_joins()
{
    static $joins = null;

    if ($joins === null) {
        $joins = array(
            'note' => pg_schema_has('ws_inbox', 'note_id') && pg_schema_has('ws_notes'),
            'flow' => pg_schema_has('ws_scheduled_notices', 'inbox_id') && pg_schema_has('ws_flow_runs')
                && pg_schema_has('ws_flows', 'binned_at'),
        );
    }

    return $joins;
}

/**
 * The joins of ws_notice_joins() as SQL, on ws_inbox i: nt the note, f the
 * flow of a flow_finished line. Pure.
 *
 * @param array $joins ws_notice_joins()
 * @return string
 */
function ws_notice_join_sql(array $joins)
{
    $sql = '';

    if (!empty($joins['note'])) {
        $sql .= " LEFT JOIN ws_notes nt ON nt.id = i.note_id";
    }

    if (!empty($joins['flow'])) {
        $sql .= " LEFT JOIN ws_scheduled_notices sn ON sn.inbox_id = i.id AND sn.action_id > 0 AND i.kind = 'flow_finished'
        LEFT JOIN ws_flow_runs r ON r.id = sn.action_id
        LEFT JOIN ws_flows f ON f.id = r.flow_id AND f.binned_at = 0";
    }

    return $sql;
}

/**
 * The reader's unread lines with no channel, grouped by kind and by the
 * record they name: the task, the note while it is there, the flow of a
 * finished run while it is there (0 for none).
 *
 * @param int $user_id
 * @return array[] kind, task_id, note_id, flow_id, lines_count
 */
function ws_notice_tool_lines($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_ready()) {
        return array();
    }

    $joins = ws_notice_joins();
    $note = !empty($joins['note']) ? 'COALESCE(nt.id, 0)' : '0';
    $flow = !empty($joins['flow']) ? 'COALESCE(f.id, 0)' : '0';

    return (array) db_items("SELECT i.kind, i.task_id, " . $note . " AS note_id, " . $flow . " AS flow_id, COUNT(*) AS lines_count
        FROM ws_inbox i" . ws_notice_join_sql($joins) . "
        WHERE i.user_id = '" . $user_id . "' AND i.read_at = 0 AND i.channel_id = 0
        GROUP BY i.kind, i.task_id, " . $note . ", " . $flow);
}

/**
 * Sorts the lines with no channel on the cells drawn into the records a tool
 * lists as a row and the rest. A task is a record however many lines name it,
 * and a line of a task kind that names none has no place; so is a note that
 * is there, and the flow of a finished run; any other line counts on its
 * cell one by one. Pure.
 *
 * @param array $tools ws_notice_tool_lines()
 * @param array $cells the cells drawn: key => true
 * @param array $kinds ws_notice_tool_kinds()
 * @return array 'records' (tasks, notes, flows: id => unread lines), 'plain'
 *               (cell key => lines that name no such record)
 */
function ws_notice_tool_sort(array $tools, array $cells, array $kinds)
{
    $records = array('tasks' => array(), 'notes' => array(), 'flows' => array());
    $plain = array();

    foreach ($tools as $row) {
        $kind = (string) ($row['kind'] ?? '');
        $key = (string) ($kinds[$kind] ?? '');
        $count = (int) ($row['lines_count'] ?? 0);
        $id = 0;

        if (($key === '') || empty($cells[$key]) || ($count <= 0)) {
            continue;
        }

        if ($key === 'tasks') {
            $id = (int) ($row['task_id'] ?? 0);

            if ($id <= 0) {
                continue;
            }
        } elseif ($key === 'notes') {
            $id = (int) ($row['note_id'] ?? 0);
        } elseif (($key === 'flows') && ($kind === 'flow_finished')) {
            $id = (int) ($row['flow_id'] ?? 0);
        }

        if ($id > 0) {
            $records[$key][$id] = ($records[$key][$id] ?? 0) + $count;
        } else {
            $plain[$key] = ($plain[$key] ?? 0) + $count;
        }
    }

    return array('records' => $records, 'plain' => $plain);
}

/**
 * Counts the lines with no channel on the cells drawn: the records of
 * ws_notice_tool_sort() one each, the other lines one by one. Pure.
 *
 * @param array $tools ws_notice_tool_lines()
 * @param array $cells the cells drawn: key => true
 * @param array $kinds ws_notice_tool_kinds()
 * @return int[] cell key => count (only cells with one)
 */
function ws_notice_tool_counts(array $tools, array $cells, array $kinds)
{
    $sorted = ws_notice_tool_sort($tools, $cells, $kinds);
    $out = array();

    foreach (array_keys(ws_notice_tool_cells()) as $key) {
        $count = count($sorted['records'][$key] ?? array()) + ($sorted['plain'][$key] ?? 0);

        if ($count > 0) {
            $out[$key] = $count;
        }
    }

    return $out;
}

/**
 * The records that hold a notification the reader's tool cells count: the
 * rows My Tasks, the Notes list and the Flows list mark with the unread dot,
 * as many as the cell says. One query, kept for the request.
 *
 * @param array $viewer ws_rights()
 * @return array tasks, notes, flows: id => the record's unread lines
 */
function ws_notice_records($viewer)
{
    static $cache = array();

    $user_id = (int) ($viewer['id'] ?? 0);
    $none = array('tasks' => array(), 'notes' => array(), 'flows' => array());

    if (($user_id <= 0) || empty($viewer['member'])) {
        return $none;
    }

    if (!isset($cache[$user_id])) {
        $cells = ws_notice_cells($viewer);
        $sorted = ws_notice_tool_sort(ws_notice_tool_lines($user_id), $cells, ws_notice_tool_kinds(ws_notice_scheduled_on_flows($viewer, $cells)));
        $cache[$user_id] = $sorted['records'];
    }

    return $cache[$user_id];
}

/**
 * Each row with 'notice': the unread lines its record holds (0 for none),
 * the number the row's unread dot is named with. Pure.
 *
 * @param array[] $rows    rows with 'id'
 * @param int[]   $records ws_notice_records()[tasks|notes|flows]
 * @return array[]
 */
function ws_notice_mark_rows(array $rows, array $records)
{
    foreach ($rows as $i => $row) {
        $rows[$i]['notice'] = (int) ($records[(int) ($row['id'] ?? 0)] ?? 0);
    }

    return $rows;
}

/**
 * The cells of the tools dock the reader's list draws (ws_nav_groups()) that
 * a notification can count on. Off the Workspace screens the modules that
 * answer for notes, data and flows may not be loaded; then their tables
 * answer, and for flows that the reader is in the team.
 *
 * @param array $viewer ws_rights()
 * @return array key => true
 */
function ws_notice_cells($viewer)
{
    $cells = array('tasks' => true, 'calendar' => true, 'my_calendar' => true);

    if (ws_notes_ready()) {
        $cells['notes'] = true;
    }

    if (function_exists('ws_wtables_ready') ? ws_wtables_ready() : (pg_schema_has('ws_wtables') && pg_schema_has('ws_wtable_shares'))) {
        $cells['wtables'] = true;
    }

    if (function_exists('ws_flows_nav_visible')
        ? ws_flows_nav_visible($viewer)
        : (!empty($viewer['member']) && pg_schema_has('ws_flow_run_steps') && pg_schema_has('ws_scheduled_actions', 'flow_id'))) {
        $cells['flows'] = true;
    }

    return $cells;
}

/**
 * Does the flow list end with the reader's scheduled actions
 * (ws_flows_scheduled())? Then a failed one counts on Flows.
 *
 * @param array $viewer ws_rights()
 * @param array $cells  ws_notice_cells()
 * @return bool
 */
function ws_notice_scheduled_on_flows($viewer, array $cells)
{
    return !empty($cells['flows']) && !empty($viewer['member']) && ((int) ($viewer['role'] ?? 3) < 3)
        && pg_schema_has('ws_scheduled_actions') && pg_schema_has('ws_scheduled_runs');
}

/**
 * One count of the reader's lines with no channel as ws_notice_tool_counts()
 * places them, for the menu: a SELECT of one value, '' when no cell drawn
 * takes a kind. Pure.
 *
 * @param int   $user_id
 * @param array $cells the cells drawn: key => true
 * @param array $kinds ws_notice_tool_kinds()
 * @param array $joins ws_notice_joins()
 * @return string
 */
function ws_notice_tool_count_sql($user_id, array $cells, array $kinds, array $joins)
{
    $by = array();

    foreach ($kinds as $kind => $key) {
        if (($key !== '') && !empty($cells[$key])) {
            $by[$key][] = $kind;
        }
    }

    if (empty($by)) {
        return '';
    }

    $parts = array();

    foreach ($by as $key => $list) {
        $in = "i.kind IN ('" . implode("', '", $list) . "')";

        if ($key === 'tasks') {
            $parts[] = "COUNT(DISTINCT IF(" . $in . " AND i.task_id > 0, i.task_id, NULL))";
        } elseif (($key === 'notes') && !empty($joins['note'])) {
            $parts[] = "COUNT(DISTINCT IF(" . $in . " AND nt.id IS NOT NULL, nt.id, NULL))";
            $parts[] = "COALESCE(SUM(" . $in . " AND nt.id IS NULL), 0)";
        } elseif (($key === 'flows') && !empty($joins['flow']) && in_array('flow_finished', $list, true)) {
            $parts[] = "COUNT(DISTINCT IF(i.kind = 'flow_finished' AND f.id IS NOT NULL, f.id, NULL))";
            $parts[] = "COALESCE(SUM(" . $in . " AND f.id IS NULL), 0)";
        } else {
            $parts[] = "COALESCE(SUM(" . $in . "), 0)";
        }
    }

    return "SELECT " . implode(' + ', $parts) . "
        FROM ws_inbox i" . ws_notice_join_sql($joins) . "
        WHERE i.user_id = '" . (int) $user_id . "' AND i.read_at = 0 AND i.channel_id = 0";
}

/**
 * The kinds of line a cell's screen reads when it is opened: 'always' are
 * read by the screen, 'gone' only when the record they name is no longer
 * there (a note line whose note was deleted, a finished run whose flow was
 * binned); a task, a note and a flow that are there are read when opened
 * themselves. My Tasks reads nothing: each task does. Pure.
 *
 * @param string $key                a cell key
 * @param bool   $scheduled_on_flows ws_notice_scheduled_on_flows()
 * @return array always (kinds), gone (kinds)
 */
function ws_notice_tool_read_kinds($key, $scheduled_on_flows = true)
{
    switch ((string) $key) {
        case 'notes':
            return array('always' => array('note_group_shared'), 'gone' => array('note_shared', 'note_updated', 'note_answer', 'note_answer_ai', 'note_group_added'));

        case 'flows':
            return array('always' => $scheduled_on_flows ? array('flow_shared', 'flows_stopped', 'flow_taken_over', 'scheduled_failed') : array('flow_shared', 'flows_stopped', 'flow_taken_over'), 'gone' => array('flow_finished'));

        case 'wtables':
            return array('always' => array('wtable_shared', 'wtable_taken'), 'gone' => array());

        case 'calendar':
            return array('always' => array('meeting_soon', 'leave_entered', 'leave_changed', 'leave_removed'), 'gone' => array());

        case 'my_calendar':
            return array('always' => array('plan_reminder'), 'gone' => array());
    }

    return array('always' => array(), 'gone' => array());
}

/**
 * The reader opened a cell's screen: the lines it reads
 * (ws_notice_tool_read_kinds()) are read, in the bell as well. Called by the
 * screen's first load, never by a poll.
 *
 * @param array  $viewer ws_viewer()
 * @param string $key    a cell key
 */
function ws_notice_tool_read($viewer, $key)
{
    $user_id = (int) ($viewer['id'] ?? 0);

    if (($user_id <= 0) || empty($viewer['member']) || !ws_ready()) {
        return;
    }

    $read = ws_notice_tool_read_kinds($key, ws_notice_scheduled_on_flows($viewer, array('flows' => true)));
    $joins = ws_notice_joins();
    $gone = ($key === 'notes') ? 'nt' : 'f';
    $joined = !empty($joins[($key === 'notes') ? 'note' : 'flow']);
    $where = array();

    if (!empty($read['always'])) {
        $where[] = "i.kind IN ('" . implode("', '", $read['always']) . "')";
    }

    // Without the table that tells, every such line is read with the screen.
    if (!empty($read['gone'])) {
        $where[] = "(i.kind IN ('" . implode("', '", $read['gone']) . "')" . ($joined ? " AND " . $gone . ".id IS NULL" : '') . ")";
    }

    if (empty($where)) {
        return;
    }

    $ids = array_map('intval', (array) db_values("SELECT i.id FROM ws_inbox i" . ws_notice_join_sql($joins) . "
        WHERE i.user_id = '" . $user_id . "' AND i.read_at = 0 AND i.channel_id = 0
        AND (" . implode(' OR ', $where) . ")
        LIMIT 500"));

    if (!empty($ids)) {
        ws_inbox_mark_read($user_id, $ids);
    }
}

/**
 * The reader opened a flow: what their inbox said of its finished runs is
 * read, in the bell as well.
 *
 * @param int $user_id
 * @param int $flow_id
 */
function ws_notice_flow_read($user_id, $flow_id)
{
    $user_id = (int) $user_id;
    $flow_id = (int) $flow_id;
    $joins = ws_notice_joins();

    if (($user_id <= 0) || ($flow_id <= 0) || empty($joins['flow'])) {
        return;
    }

    $ids = array_map('intval', (array) db_values("SELECT i.id FROM ws_inbox i
        JOIN ws_scheduled_notices sn ON sn.inbox_id = i.id AND sn.action_id > 0
        JOIN ws_flow_runs r ON r.id = sn.action_id
        WHERE i.user_id = '" . $user_id . "' AND i.read_at = 0 AND i.kind = 'flow_finished'
        AND r.flow_id = '" . $flow_id . "'
        LIMIT 500"));

    if (!empty($ids)) {
        ws_inbox_mark_read($user_id, $ids);
    }
}

/**
 * One cell's count, for the answer of the screen that read it.
 *
 * @param array  $viewer ws_viewer()
 * @param string $key    a cell key
 * @return int
 */
function ws_notice_cell_count($viewer, $key)
{
    if (empty($viewer['member'])) {
        return 0;
    }

    $cells = array((string) $key => true);
    $counts = ws_notice_tool_counts(ws_notice_tool_lines((int) ($viewer['id'] ?? 0)), $cells, ws_notice_tool_kinds(ws_notice_scheduled_on_flows($viewer, array('flows' => true))));

    return (int) ($counts[(string) $key] ?? 0);
}

/**
 * The main menu's Workspace count after a screen read its cell's lines, for
 * a page whose list is not loaded: the row is painted from it alone, so it
 * holds the row's direct messages and chat too (ws_notice_row_rest()). Null
 * when the screen read nothing ($cell null).
 *
 * @param array    $viewer ws_rights_for_id()
 * @param int|null $cell   the cell's count the answer carries
 * @return int|null
 */
function ws_notice_menu_count($viewer, $cell = 0)
{
    if ($cell === null) {
        return null;
    }

    $user_id = (int) ($viewer['id'] ?? 0);

    return ws_notice_count($user_id, $viewer) + ws_notice_row_rest($user_id);
}

/**
 * What the menu's Workspace row counts beside the notifications the list
 * places, as the menu draws it (fn/output.php): the person's unread direct
 * messages and the chat's unread conversations.
 *
 * @param int $user_id
 * @return int
 */
function ws_notice_row_rest($user_id)
{
    $rest = function_exists('ws_direct_unread_count') ? ws_direct_unread_count((int) $user_id) : 0;

    if (function_exists('pg_chat_menu_row')) {
        $chat = pg_chat_menu_row();
        $rest += ($chat !== null) ? (int) $chat['badge'] : 0;
    }

    return $rest;
}

/**
 * What a screen's answer carries once it read its cell's lines: the cell's
 * count and the menu's.
 *
 * @param array  $viewer ws_rights_for_id()
 * @param string $key    a ws_notice_tool_cells() key
 * @return array cell_notices, menu_notices
 */
function ws_notice_cell_answer($viewer, $key)
{
    $cell = ws_notice_cell_count($viewer, $key);

    return array('cell_notices' => $cell, 'menu_notices' => ws_notice_menu_count($viewer, $cell));
}

/* ---------------------------------------------------------------------------
   Placing
   --------------------------------------------------------------------------- */

/**
 * Places the counted lines on the rows the list draws. A line of a channel
 * row counts there; one of a discussion row there; one of a discussion the
 * list does not draw, on its parent's row when the list draws that; any
 * other line has no place and is left out. A line with no channel counts on
 * its cell (ws_notice_tool_counts()).
 *
 * @param array      $lines    ws_notice_lines(): channel id => count
 * @param array      $channels the list's channel rows (each with 'id')
 * @param array      $threads  the list's discussion rows (each with 'id')
 * @param array      $parents  discussion id => parent channel id, for the
 *                             discussions the list does not draw
 * @param array      $tools    ws_notice_tool_lines(): the lines with no channel
 * @param array      $cells    the tools dock's cells drawn: key => true
 * @param array|null $kinds    ws_notice_tool_kinds(); null: its default
 * @return array 'channels' (id => count), 'threads' (id => count),
 *               'tools' (cell key => count), 'sum'
 */
function ws_notice_places(array $lines, array $channels, array $threads, array $parents, array $tools = array(), array $cells = array(), $kinds = null)
{
    $channel_ids = array();
    $thread_ids = array();

    foreach ($channels as $row) {
        $channel_ids[(int) ($row['id'] ?? 0)] = true;
    }

    foreach ($threads as $row) {
        $thread_ids[(int) ($row['id'] ?? 0)] = true;
    }

    $out = array('channels' => array(), 'threads' => array(), 'tools' => ws_notice_tool_counts($tools, $cells, is_array($kinds) ? $kinds : ws_notice_tool_kinds()), 'sum' => 0);
    $out['sum'] = array_sum($out['tools']);

    foreach ($lines as $id => $count) {
        $id = (int) $id;
        $count = (int) $count;

        if (($id <= 0) || ($count <= 0)) {
            continue;
        }

        if (isset($channel_ids[$id])) {
            $out['channels'][$id] = ($out['channels'][$id] ?? 0) + $count;
        } elseif (isset($thread_ids[$id])) {
            $out['threads'][$id] = ($out['threads'][$id] ?? 0) + $count;
        } elseif (isset($parents[$id]) && isset($channel_ids[(int) $parents[$id]]) && ((int) $parents[$id] > 0)) {
            $parent = (int) $parents[$id];
            $out['channels'][$parent] = ($out['channels'][$parent] ?? 0) + $count;
        } else {
            continue;
        }

        $out['sum'] += $count;
    }

    return $out;
}

/**
 * Is a discussion a place of its own for its notification lines: open (not
 * concluded, so not archived), with a parent channel, and one the reader is
 * in or, as staff, may join? The one condition the list's discussion rows
 * (ws_notice_thread_rows()), their parents (ws_notice_thread_parents()) and
 * the bell's line of a discussion the reader is not in
 * (ws_notice_thread_join_line()) read. Pure.
 *
 * @param array $thread channel_id, parent_channel_id, archived_at, joined
 * @param bool  $staff  the reader is staff (may join a discussion)
 * @return bool
 */
function ws_notice_thread_is_place(array $thread, $staff)
{
    return ((int) ($thread['channel_id'] ?? 0) > 0) && ((int) ($thread['parent_channel_id'] ?? 0) > 0)
        && ((int) ($thread['archived_at'] ?? 0) === 0) && (!empty($thread['joined']) || $staff);
}

/**
 * Is a channel a row of the list, as ws_channels_for() reads them: not
 * archived, not a discussion, mailbox room, direct message or talk with an
 * assistant, and public or with the reader in it? Pure.
 *
 * @param array $channel ws_channels row (kind, archived_at)
 * @param bool  $member  the reader is in it
 * @return bool
 */
function ws_notice_parent_is_row(array $channel, $member)
{
    $kind = (string) ($channel['kind'] ?? '');

    return ((int) ($channel['archived_at'] ?? 0) === 0)
        && !in_array($kind, array('thread', 'mailbox', 'direct', 'assistant'), true)
        && (($kind === 'public') || $member);
}

/**
 * Does the bell show a line of a discussion the reader is not in? Only when
 * the list draws the discussion's own row for it (ws_notice_thread_rows()):
 * the reader is staff, the discussion is open and its parent is a channel
 * row. Opening the line joins the discussion first, as the row does. Pure.
 *
 * @param array      $viewer        ws_viewer() / ws_rights(): member, role
 * @param array      $channel       the discussion's ws_channels row
 * @param array|null $parent        the channel it is about
 * @param bool       $joined        the reader is in the discussion
 * @param bool       $parent_joined the reader is in the parent channel
 * @return bool
 */
function ws_notice_thread_join_line($viewer, array $channel, $parent, $joined, $parent_joined)
{
    if (empty($viewer['member']) || ((string) ($channel['kind'] ?? '') !== 'thread') || !is_array($parent) || $joined) {
        return false;
    }

    return ws_notice_parent_is_row($parent, (bool) $parent_joined)
        && ws_notice_thread_is_place(array(
            'channel_id'        => (int) ($channel['id'] ?? 0),
            'parent_channel_id' => (int) ($parent['id'] ?? 0),
            'archived_at'       => (int) ($channel['archived_at'] ?? 0),
            'joined'            => false,
        ), ((int) ($viewer['role'] ?? 3) < 3));
}

/**
 * ws_notice_thread_join_line() for a discussion as it is now: its parent and
 * the reader's memberships are read. A parent the reader may not read stops
 * it as well.
 *
 * @param array      $viewer
 * @param array|null $channel the discussion's ws_channels row
 * @return bool
 */
function ws_notice_thread_joinable($viewer, $channel)
{
    if (empty($viewer['member']) || !is_array($channel) || ((string) ($channel['kind'] ?? '') !== 'thread')) {
        return false;
    }

    $parent = ws_thread_parent_channel($channel);

    return is_array($parent) && ws_can_read_channel($viewer, $parent)
        && ws_notice_thread_join_line(
            $viewer,
            $channel,
            $parent,
            (bool) ws_channel_membership($channel['id'], $viewer['id']),
            (bool) ws_channel_membership($parent['id'], $viewer['id'])
        );
}

/**
 * The address a joinable discussion's line opens: its parent channel with
 * the discussion beside it, joined first (join=1, workspace.js threadGo()).
 * Pure.
 *
 * @param string $base   the panel's address with its trailing slash
 * @param int    $parent the parent channel's id
 * @param int    $thread the discussion's id
 * @return string
 */
function ws_notice_thread_join_url($base, $parent, $thread)
{
    return (string) $base . 'workspace.php?channel=' . (int) $parent . '&thread=' . (int) $thread . '&join=1';
}

/**
 * The rows of "My discussions" for discussions the list does not hold but a
 * notification line of the reader names, in ws_threads_for()'s format: only
 * those whose parent channel is a row of the list (so the reader may read
 * it), none already listed, none archived. 'unread' is 0: the row stands for
 * its notice. 'mine' says the reader is in it; one they are not in is drawn
 * only when they may join it (staff, as ws_thread_can_join() allows), and
 * 'can_join' makes opening it join first, since only its people read it.
 * Pure.
 *
 * @param array[] $found    discussions read for the lines: channel_id,
 *                          parent_channel_id, message_id, name,
 *                          last_message_at, archived_at, joined
 * @param array[] $channels the list's channel rows (id, name)
 * @param array[] $threads  the list's discussion rows (id)
 * @param bool    $staff    the reader is staff (may join a discussion)
 * @return array[]
 */
function ws_notice_thread_rows(array $found, array $channels, array $threads, $staff = false)
{
    $parents = array();
    $listed = array();

    foreach ($channels as $row) {
        $parents[(int) ($row['id'] ?? 0)] = (string) ($row['name'] ?? '');
    }

    foreach ($threads as $row) {
        $listed[(int) ($row['id'] ?? 0)] = true;
    }

    $out = array();

    foreach ($found as $row) {
        $id = (int) ($row['channel_id'] ?? 0);
        $parent = (int) ($row['parent_channel_id'] ?? 0);

        $mine = !empty($row['joined']);

        if (isset($listed[$id]) || !isset($parents[$parent]) || !ws_notice_thread_is_place($row, $staff)) {
            continue;
        }

        $listed[$id] = true;
        $out[] = array(
            'id'              => $id,
            'title'           => (string) ($row['name'] ?? ''),
            'channel_id'      => $parent,
            'channel'         => $parents[$parent],
            'message_id'      => (int) ($row['message_id'] ?? 0),
            'unread'          => 0,
            'last_message_at' => (int) ($row['last_message_at'] ?? 0),
            'mine'            => $mine,
            'can_join'        => !$mine,
        );
    }

    return $out;
}

/**
 * The parent channel of each discussion read for the lines that may be a
 * place of its own: open (not concluded, so not archived) and one the reader
 * is in, or staff may join. A discussion left out is no place at all: its
 * lines are not counted on the parent's row, which opening never reads them
 * from. Pure.
 *
 * @param array[] $found discussions as ws_notice_thread_rows() takes them
 * @param bool    $staff the reader is staff (may join a discussion)
 * @return int[] discussion id => parent channel id
 */
function ws_notice_thread_parents(array $found, $staff = false)
{
    $out = array();

    foreach ($found as $row) {
        $id = (int) ($row['channel_id'] ?? 0);
        $parent = (int) ($row['parent_channel_id'] ?? 0);

        if (!ws_notice_thread_is_place($row, $staff)) {
            continue;
        }

        $out[$id] = $parent;
    }

    return $out;
}

/**
 * Discussion rows newest first, as ws_threads_for() orders them (the last
 * message, then the id). Pure.
 *
 * @param array[] $threads
 * @return array[]
 */
function ws_notice_thread_order(array $threads)
{
    usort($threads, function ($a, $b) {
        $at = (int) ($b['last_message_at'] ?? 0) - (int) ($a['last_message_at'] ?? 0);

        return ($at !== 0) ? $at : ((int) ($b['id'] ?? 0) - (int) ($a['id'] ?? 0));
    });

    return $threads;
}

/**
 * The list's channel and discussion rows with 'notices' on every row (0 when
 * none), the tools dock's cells with theirs, and their sum. The parents are
 * read only for the lines whose channel is neither a channel row nor a
 * discussion row, in one query.
 *
 * @param array      $viewer   ws_viewer()
 * @param array      $channels ws_channels_for()
 * @param array      $threads  ws_threads_for()
 * @param array|null $tools    the dock's cells as the list draws them
 *                             (ws_nav_groups()['tools']); null: the cells
 *                             ws_notice_cells() gives
 * @return array 'channels', 'threads', 'tools' (the cells given, each with
 *               'notices'), 'tool_notices' (cell key => count for every cell
 *               drawn that can have one), 'sum'
 */
function ws_notice_apply($viewer, array $channels, array $threads, $tools = null)
{
    $member = !empty($viewer['member']);
    $lines = $member ? ws_notice_lines((int) ($viewer['id'] ?? 0)) : array();
    $tool_lines = $member ? ws_notice_tool_lines((int) ($viewer['id'] ?? 0)) : array();
    $parents = array();

    if (!empty($lines)) {
        $known = array();

        foreach (array_merge($channels, $threads) as $row) {
            $known[(int) ($row['id'] ?? 0)] = true;
        }

        $missing = array();

        foreach (array_keys($lines) as $id) {
            if (!isset($known[(int) $id])) {
                $missing[] = (int) $id;
            }
        }

        // A discussion the list does not hold (closed, past the newest 50,
        // or one the reader is no member of) gets its own row while a notice
        // of it stands, when its parent is a channel row: opening it reads
        // the notice, and the next sync leaves the row out.
        if (!empty($missing) && ws_threads_ready()) {
            $found = (array) db_items("SELECT t.channel_id, t.parent_channel_id, t.message_id, c.name, c.last_message_at, c.archived_at,
                    IF(m.user_id IS NULL, 0, 1) AS joined
                FROM ws_threads t
                INNER JOIN ws_channels c ON c.id = t.channel_id
                LEFT JOIN ws_channel_members m ON m.channel_id = t.channel_id AND m.user_id = '" . (int) ($viewer['id'] ?? 0) . "'
                WHERE t.channel_id IN (" . implode(',', $missing) . ")");

            $staff = ((int) ($viewer['role'] ?? 3) < 3);
            $parents = ws_notice_thread_parents($found, $staff);
            $added = ws_notice_thread_rows($found, $channels, $threads, $staff);

            if (!empty($added)) {
                $threads = ws_notice_thread_order(array_merge($threads, $added));
            }
        }
    }

    $cells = array();

    if (is_array($tools)) {
        foreach ($tools as $item) {
            $cells[(string) ($item['key'] ?? '')] = true;
        }
    } else {
        $cells = ws_notice_cells($viewer);
    }

    $cells = array_intersect_key($cells, ws_notice_tool_cells());
    $places = ws_notice_places($lines, $channels, $threads, $parents, $tool_lines, $cells, ws_notice_tool_kinds(ws_notice_scheduled_on_flows($viewer, $cells)));

    foreach ($channels as $i => $row) {
        $channels[$i]['notices'] = $places['channels'][(int) ($row['id'] ?? 0)] ?? 0;
    }

    foreach ($threads as $i => $row) {
        $threads[$i]['notices'] = $places['threads'][(int) ($row['id'] ?? 0)] ?? 0;
    }

    $tool_notices = array();

    foreach (array_keys($cells) as $key) {
        $tool_notices[$key] = $places['tools'][$key] ?? 0;
    }

    if (is_array($tools)) {
        foreach ($tools as $i => $item) {
            $tools[$i]['notices'] = $places['tools'][(string) ($item['key'] ?? '')] ?? 0;
        }
    }

    return array(
        'channels'     => $channels,
        'threads'      => $threads,
        'tools'        => is_array($tools) ? $tools : array(),
        'tool_notices' => $tool_notices,
        'sum'          => (int) $places['sum'],
    );
}

/**
 * The sum of the reader's placed notifications, for a page that draws no
 * list: one query. A line of a channel counts when its channel, or for a
 * discussion the channel it is about, is not archived, is not a mailbox room,
 * and is public or has the reader as a member - the channels
 * ws_channels_for() gives. A line with no channel counts as the tools dock's
 * cells count it (ws_notice_tool_count_sql()), on the cells the reader's
 * rights draw.
 *
 * @param int        $user_id
 * @param array|null $viewer  ws_rights() of that person when the caller has
 *                            it; null reads it
 * @return int
 */
function ws_notice_count($user_id, $viewer = null)
{
    static $cache = array();

    $user_id = (int) $user_id;

    if (isset($cache[$user_id])) {
        return $cache[$user_id];
    }

    if (($user_id <= 0) || !ws_ready()) {
        return $cache[$user_id] = 0;
    }

    if (!is_array($viewer)) {
        $viewer = function_exists('ws_rights_for_id') ? ws_rights_for_id($user_id) : array('id' => $user_id, 'member' => false);
    }

    $tools = '';

    if (!empty($viewer['member'])) {
        $cells = ws_notice_cells($viewer);
        $tools = ws_notice_tool_count_sql($user_id, $cells, ws_notice_tool_kinds(ws_notice_scheduled_on_flows($viewer, $cells)), ws_notice_joins());
    }

    $cache[$user_id] = (int) db_value("SELECT (" . ws_notice_channel_count_sql($user_id, ws_threads_ready(), ((int) ($viewer['role'] ?? 3) < 3)) . ")"
        . (($tools !== '') ? " + (" . $tools . ")" : ''));

    return $cache[$user_id];
}

/**
 * The count of the reader's unread lines of a channel that the list places:
 * the channel, or for a discussion the channel it is about, is not archived,
 * is not a mailbox room, and is public or has the reader as a member - the
 * channels ws_channels_for() gives; a discussion is open and one the reader
 * is in, or staff may join (ws_notice_thread_parents()). Pure.
 *
 * @param int  $user_id
 * @param bool $threads discussions are there (ws_threads_ready())
 * @param bool $staff   the reader is staff
 * @return string
 */
function ws_notice_channel_count_sql($user_id, $threads, $staff = false)
{
    $user_id = (int) $user_id;

    // A discussion the reader is not in counts for staff alone.
    $mt = ($threads && !$staff) ? "
        LEFT JOIN ws_channel_members mt ON mt.channel_id = c.id AND mt.user_id = '" . $user_id . "'" : '';
    $thread = $threads ? " AND c.archived_at = 0" . ($staff ? '' : " AND (c.kind <> 'thread' OR mt.user_id IS NOT NULL)") : '';

    // Without discussions every line's channel is its own place.
    $parent = $threads ? "
        LEFT JOIN ws_threads t ON c.kind = 'thread' AND t.channel_id = c.id" : '';
    $parent_id = $threads ? "IF(c.kind = 'thread', t.parent_channel_id, c.id)" : 'c.id';

    return "SELECT COUNT(*) FROM ws_inbox i
        INNER JOIN ws_channels c ON c.id = i.channel_id" . $parent . "
        INNER JOIN ws_channels p ON p.id = " . $parent_id . $mt . "
        LEFT JOIN ws_channel_members m ON m.channel_id = p.id AND m.user_id = '" . $user_id . "'
        WHERE i.user_id = '" . $user_id . "' AND i.read_at = 0 AND i.channel_id > 0
        AND p.archived_at = 0 AND p.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')
        AND (p.kind = 'public' OR m.user_id IS NOT NULL)" . $thread;
}
