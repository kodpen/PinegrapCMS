<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the rows a list of inbox lines names, read together. The bell,
 * its count and the Workspace inbox ask of every line whether its person may
 * still see it (ws_inbox_row_visible()) and what it says
 * (ws_inbox_describe()); both read the line's channel, message, task, note or
 * plan one at a time. ws_inbox_rows_ahead() reads them for the whole list,
 * one query a kind, and the readers of one row (ws_task(), ws_message() and
 * the like) answer from what was read. The rules themselves are asked as
 * ever and know nothing of it.
 *
 * What was read stands only until ws_rows_ahead_forget(): a caller that goes
 * on to other work forgets it, so no write is followed by an old row.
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
 * Keeps rows as read ahead.
 *
 * @param string $kind
 * @param int[]  $ids   every id asked for
 * @param array  $rows  id => row, of those that are there
 * @param mixed  $none  what an id with no row answers
 */
function ws_rows_ahead_keep($kind, $ids, $rows, $none = null)
{
    $store = &ws_rows_ahead_store();

    foreach ($ids as $id) {
        $store[$kind][(int) $id] = $rows[(int) $id] ?? $none;
    }
}

/**
 * The numbers above zero, each once.
 *
 * @param array $values
 * @return int[]
 */
function ws_rows_ahead_ids($values)
{
    return array_values(array_unique(array_filter(array_map('intval', $values), function ($id) {
        return $id > 0;
    })));
}

/**
 * Reads rows by their numbers and keeps them as read ahead.
 *
 * @param string $kind
 * @param string $select the query up to its WHERE
 * @param string $column the column the numbers are of, as the query names it
 * @param array  $ids
 * @param string $and    more of the condition
 * @param string $key    the column's name in a row read
 * @return array id => row
 */
function ws_rows_ahead_read($kind, $select, $column, $ids, $and = '', $key = 'id')
{
    $ids = ws_rows_ahead_ids($ids);
    $rows = array();

    if (empty($ids)) {
        return $rows;
    }

    foreach ((array) db_items($select . " WHERE " . $column . " IN (" . implode(',', $ids) . ")" . $and) as $row) {
        $rows[(int) $row[$key]] = $row;
    }

    ws_rows_ahead_keep($kind, $ids, $rows);

    return $rows;
}

/**
 * The last few rows of each of several records in one query: each record's
 * own read with its LIMIT, 50 to a statement, joined with UNION ALL, so that
 * each still walks its index.
 *
 * @param string[] $reads   key => SELECT with its ORDER BY and LIMIT
 * @param string[] $columns the columns it is ordered by, the largest first
 * @return array key => rows in that order, an empty list for none
 */
function ws_rows_ahead_last($reads, $columns)
{
    $out = array_fill_keys(array_keys($reads), array());

    foreach (array_chunk($reads, 50, true) as $chunk) {
        $parts = array();

        foreach ($chunk as $key => $sql) {
            $parts[] = "SELECT '" . (int) $key . "' AS read_for, r.* FROM (" . $sql . ") AS r";
        }

        foreach ((array) db_items(implode(' UNION ALL ', $parts)) as $row) {
            $out[(int) $row['read_for']][] = $row;
        }
    }

    // The order inside a derived table is not promised to the outer read.
    foreach ($out as $key => $rows) {
        usort($rows, function ($a, $b) use ($columns) {
            foreach ($columns as $column) {
                if ((int) $a[$column] !== (int) $b[$column]) {
                    return ((int) $a[$column] > (int) $b[$column]) ? -1 : 1;
                }
            }

            return 0;
        });

        $out[$key] = $rows;
    }

    return $out;
}

/**
 * The rows of several numbers when all of them were read ahead.
 *
 * @param string $kind
 * @param int[]  $ids
 * @return array|null id => row, of those that are there; null when one was
 *                    not read ahead
 */
function ws_rows_ahead_all($kind, $ids)
{
    $rows = array();

    foreach ($ids as $id) {
        $row = ws_row_ahead($kind, $id);

        if ($row === false) {
            return null;
        }

        if ($row !== null) {
            $rows[(int) $id] = $row;
        }
    }

    // In the order the database gives them.
    ksort($rows);

    return $rows;
}

/**
 * Reads what these inbox lines name, so that asking each line reads nothing
 * more. Only while no such row is written; ws_rows_ahead_forget() ends it.
 *
 * @param array   $viewer   whose lines they are
 * @param array[] $rows     ws_inbox rows
 * @param bool    $describe the lines are drawn too, not asked alone
 * @return bool true when this call read ahead and its caller forgets it;
 *              false when the caller outside it already did
 */
function ws_inbox_rows_ahead($viewer, $rows, $describe = false)
{
    $store = &ws_rows_ahead_store();

    if (isset($store['channels_before'])) {
        return false;
    }

    $store['channels_before'] = ws_channel_rows_held();
    $rows = array_filter((array) $rows, 'is_array');

    // Nobody outside the team sees a line: nothing is read for them.
    if (empty($viewer['member']) || empty($rows)) {
        return true;
    }

    $me = (int) $viewer['id'];
    $of = function ($kinds) use ($rows) {
        return array_filter($rows, function ($row) use ($kinds) {
            return in_array((string) $row['kind'], $kinds, true);
        });
    };

    ws_rows_ahead_read('message', "SELECT * FROM ws_messages", 'id', array_column($rows, 'message_id'));

    $tasks = ws_rows_ahead_read('task', "SELECT * FROM ws_tasks", 'id', array_column($rows, 'task_id'), " AND " . ws_task_live_sql());
    ws_rows_ahead_keep('task_people', array_keys($tasks), $tasks ? ws_task_assignees_map(array_keys($tasks)) : array(), array());

    $note_channels = function_exists('ws_notes_ahead') ? ws_notes_ahead(array_column($rows, 'note_id')) : array();

    if (function_exists('ws_personal_plans_ahead')) {
        ws_personal_plans_ahead(array_column($of(array('plan_reminder')), 'plan_id'));
    }

    ws_rows_ahead_read('event', "SELECT * FROM ws_events", 'id', array_column($of(array_merge(array('meeting_soon'), $describe ? ws_leave_kinds() : array())), 'event_id'));

    $channel_ids = array_merge(array_column($rows, 'channel_id'), array_column($tasks, 'channel_id'), $note_channels);

    if ($describe) {
        $channel_ids = array_merge($channel_ids, ws_inbox_words_ahead($rows, $of));
        ws_inbox_titles_ahead($viewer);
    }

    $channel_ids = ws_rows_ahead_ids($channel_ids);

    if ($channel_ids && function_exists('ws_threads_ready') && ws_threads_ready()) {
        $threads = ws_rows_ahead_read('thread', "SELECT * FROM ws_threads", 'channel_id', $channel_ids, '', 'channel_id');
        $channel_ids = array_merge($channel_ids, array_column($threads, 'parent_channel_id'));
    }

    ws_channels_hold($channel_ids, $me);
    ws_rows_ahead_keep('channel', array_diff($channel_ids, array_keys(ws_channel_rows_held())), array());

    // The records these lines' own words tag (notice_words.php).
    $worded = $describe ? array_column($of(array('scheduled_notice', 'flow_finished')), 'id') : array();

    if ($worded) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_words.php');
        ws_notice_refs_ahead($viewer, $worded);
        ws_notice_runs_ahead($viewer, array_column($of(array('flow_finished')), 'id'));
    }

    return true;
}

/**
 * Reads what the sentences of these lines need beside the records they name:
 * the people, the approval of a message, the words and the run kept beside a
 * line, and what bell_words_ahead.php reads for the other kinds.
 *
 * @param array[]  $rows ws_inbox rows
 * @param callable $of   the rows of some kinds
 * @return int[] the channels those words point at
 */
function ws_inbox_words_ahead($rows, $of)
{
    ws_people(array_column($rows, 'actor_id'));

    $asked = $of(array('approval_requested', 'approval_decided', 'approval_reminder', 'approval_answered'));

    if ($asked && function_exists('ws_approvals_ready') && ws_approvals_ready()) {
        ws_rows_ahead_read('approval', "SELECT * FROM ws_approvals", 'message_id', array_column($asked, 'message_id'), '', 'message_id');
    }

    $channel_ids = ws_inbox_notices_ahead($of);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bell_words_ahead.php');

    return array_merge($channel_ids, ws_bell_words_ahead($of));
}

/**
 * Reads the titles of requests to approve a change that these lines tell, and
 * the messages that hold one, for this reader (ws_titles_as_read()), all at
 * once: ws_app_texts_as_read() keeps what it answered.
 *
 * @param array $viewer
 */
function ws_inbox_titles_ahead($viewer)
{
    $store = &ws_rows_ahead_store();
    $titles = array_values(array_filter($store['approval'] ?? array()));

    if ($titles) {
        ws_titles_as_read($viewer, $titles);
    }

    $messages = array_values(array_filter($store['message'] ?? array()));

    if ($messages) {
        ws_titles_as_read($viewer, $messages, 'body');
    }
}

/**
 * Reads the words that stand beside these lines and the runs they tell of.
 *
 * @param callable $of the rows of some kinds
 * @return int[] the channels those words point at
 */
function ws_inbox_notices_ahead($of)
{
    if (!function_exists('ws_scheduled_chains_ready') || !ws_scheduled_chains_ready()) {
        return array();
    }

    // The kinds whose words stand beside the line.
    $noted = array_column($of(array_merge(ws_leave_kinds(),
        array('scheduled_notice', 'flow_finished', 'flow_shared', 'flows_stopped', 'flow_taken_over', 'wtable_shared', 'wtable_taken', 'note_group_shared', 'mail_app_limit', 'task_taken', 'work_handed'))), 'id');
    $notices = ws_rows_ahead_read('notice', "SELECT n.inbox_id, n.action_id, n.text, a.name, a.channel_id, a.message_id
        FROM ws_scheduled_notices n
        LEFT JOIN ws_scheduled_actions a ON a.id = n.action_id", 'n.inbox_id', $noted, '', 'inbox_id');
    $ended = array_column($of(array('flow_finished')), 'id');

    if ($ended && function_exists('ws_flows_ready') && ws_flows_ready()) {
        ws_rows_ahead_read('flow_run', "SELECT n.inbox_id, r.id, r.flow_id, r.status
            FROM ws_scheduled_notices n
            JOIN ws_flow_runs r ON r.id = n.action_id", 'n.inbox_id', $ended, " AND n.action_id > 0", 'inbox_id');
    }

    return array_column($notices, 'channel_id');
}

/**
 * Forgets everything read ahead: from here on each row is read again.
 */
function ws_rows_ahead_forget()
{
    $store = &ws_rows_ahead_store();

    if (isset($store['channels_before'])) {
        $held = &ws_channel_rows_held();
        $held = $store['channels_before'];
    }

    $store = array();
}
