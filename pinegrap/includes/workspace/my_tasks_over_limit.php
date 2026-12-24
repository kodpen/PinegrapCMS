<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - My Tasks of a person with more tasks than one reading holds
 * (WS_CHANNEL_BOARD_READ_LIMIT), the way a channel's Board and List views go
 * past it (channel_board.php): the List is read batch by batch, each column
 * of the Board counts every task in SQL and reads its own first cards where
 * the first reading left some out, and the List's date groups count every
 * task. A shorter My Tasks asks none of these queries.
 *
 * The tasks themselves always come through ws_tasks_list(), which drops what
 * the reader may not see; the counts carry the same rule as SQL
 * (ws_my_tasks_visible_sql()).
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
 * A batch of My Tasks. A batch of which the reader may see no task is
 * stepped over, so an empty one is the end.
 *
 * @param array  $viewer
 * @param array  $filters ws_tasks_list()'s filters
 * @param string $after   the after of the batch before, '' for the first
 * @return array tasks (briefs), after ('' when nothing follows)
 */
function ws_my_tasks_page($viewer, $filters, $after = '')
{
    $place = ws_tasks_cursor_decode((string) $after);

    do {
        $more = null;
        $tasks = ws_tasks_list($viewer, (($place !== null) ? array('after' => $place) : array()) + $filters, $more);
        $place = $more;
    } while (empty($tasks) && ($place !== null));

    return array('tasks' => $tasks, 'after' => ($place !== null) ? ws_tasks_cursor_encode($place) : '');
}

/**
 * The tasks a reader may see among those a condition keeps, as SQL on t: the
 * twin of ws_can_see_task().
 *
 * @param array  $viewer
 * @param string $where  SQL on t: what the view lists before the rights
 * @return string
 */
function ws_my_tasks_visible_sql($viewer, $where)
{
    $me = (int) $viewer['id'];
    $any = array("t.creator_id = '" . $me . "'", ws_tasks_person_sql($me));
    $channel_ids = array_filter(array_map('intval', (array) db_values('SELECT DISTINCT t.channel_id FROM ws_tasks t WHERE ' . $where . ' AND ' . ws_task_live_sql('t'))));
    $readable = array();

    if (!empty($channel_ids)) {
        foreach ((array) db_items('SELECT * FROM ws_channels WHERE id IN (' . implode(',', $channel_ids) . ')') as $channel) {
            if (ws_can_read_channel($viewer, $channel)) {
                $readable[] = (int) $channel['id'];
            }
        }
    }

    if (!empty($readable)) {
        $any[] = 't.channel_id IN (' . implode(',', $readable) . ')';
    }

    if (!empty($viewer['board'])) {
        $any[] = 't.channel_id = 0';
    } elseif ($lead = ws_lead_task_departments($me)) {
        $any[] = '(t.channel_id = 0 AND t.department_id IN (' . implode(',', array_map('intval', $lead)) . '))';
    }

    return '(' . implode(' OR ', $any) . ')';
}

/**
 * The tasks a view of My Tasks lists with the filters set, only those the
 * reader may see, as SQL on t: the conditions of ws_tasks_list() without a
 * join, for ws_channel_board_tally(). Each query over it adds
 * ws_task_live_sql() itself, as over ws_channel_board_where().
 *
 * @param array $viewer
 * @param array $filters scope (mine, created, department or all) and the rest
 *                       of ws_tasks_list()'s filters
 * @return string
 */
function ws_my_tasks_where($viewer, $filters)
{
    $me = (int) $viewer['id'];
    $scope = (string) ($filters['scope'] ?? 'mine');
    $where = ws_tasks_filters_sql(array_diff_key((array) $filters, array_flip(array('ids', 'after', 'ref_type', 'ref_id'))))['where'];

    if ($scope === 'created') {
        $where[] = "t.creator_id = '" . $me . "'";
    } elseif ($scope === 'department') {
        $departments = ((int) ($filters['department_id'] ?? 0) > 0) ? array((int) $filters['department_id']) : ws_user_department_ids($me);
        $where[] = empty($departments) ? '0 = 1' : 't.department_id IN (' . implode(',', $departments) . ')';
    } elseif ($scope !== 'all') {
        $scope = 'mine';
        $where[] = ws_tasks_person_sql($me);
    }

    $where[] = ws_tasks_agent_sql(ws_tasks_agent_rule(ws_tasks_agent_channels(), $filters['agent_channels'] ?? '', 0, $scope === 'mine'));
    $where[] = ws_task_made_by_sql($filters['made_by'] ?? '', $scope, ws_task_app_ready());
    // "Everyone" with no filter narrows nothing.
    $where = implode(' AND ', array_filter($where, 'strlen')) ?: '1 = 1';

    // The reader's own tasks and those they made are theirs to see.
    return in_array($scope, array('department', 'all'), true) ? $where . ' AND ' . ws_my_tasks_visible_sql($viewer, $where) : $where;
}

/**
 * How many finished and cancelled tasks a search of the open ones would have
 * found, of those the reader may see: the screen names them and shows them on
 * a press, by the status filter "Finished tasks".
 *
 * @param array $viewer
 * @param array $filters
 * @return int 0 without a search, or when the view holds them already
 */
function ws_my_tasks_finished_found($viewer, $filters)
{
    if ((trim((string) ($filters['search'] ?? '')) === '') || !in_array((string) ($filters['status'] ?? 'open'), array('open', 'todo', 'doing', 'waiting'), true)) {
        return 0;
    }

    return (int) db_value('SELECT COUNT(*) FROM ws_tasks t WHERE ' . ws_my_tasks_where($viewer, array('status' => 'closed') + $filters) . ' AND ' . ws_task_live_sql('t'));
}

/**
 * The first tasks of a status in the order "Mine" draws its column
 * (ws_channel_board_compare(), the ones the reader put at a place after the
 * others): ws_channel_board_column_ids() by the reader's own places.
 *
 * @param int    $user_id
 * @param string $where   ws_my_tasks_where() and the status
 * @param int    $count
 * @return int[]
 */
function ws_my_tasks_mine_ids($user_id, $where, $count)
{
    return array_map('intval', (array) db_values("SELECT t.id FROM ws_tasks t
        INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . (int) $user_id . "' WHERE " . $where . " AND " . ws_task_live_sql('t') . "
        ORDER BY (a.position > 0), a.position, FIELD(t.priority, 'urgent', 'high', 'normal', 'low'), t.due_date IS NULL, t.due_date, t.id DESC
        LIMIT " . max(1, (int) $count)));
}

/**
 * The tasks the Board layout draws: those of the first batch, and where more
 * follow it the first ones of each status it left some out of.
 *
 * @param array $viewer
 * @param array $filters
 * @param array $page    the first batch (ws_my_tasks_page())
 * @param array $asked   status => how many of its cards "Show more" asked for
 * @return array tasks (briefs), totals (status => every task in it; none
 *               when the batch holds them all)
 */
function ws_my_tasks_columns($viewer, $filters, $page, $asked = array())
{
    $tasks = $page['tasks'];

    if ($page['after'] === '') {
        return array('tasks' => $tasks, 'totals' => array());
    }

    $where = ws_my_tasks_where($viewer, $filters);
    $conditions = array();

    foreach (array_keys(ws_task_statuses()) as $status) {
        $conditions[$status] = "t.status = '" . e($status) . "'";
    }

    $totals = ws_channel_board_tally($where, $conditions);
    $read = array_count_values(array_column($tasks, 'status'));
    $have = array_flip(array_map('intval', array_column($tasks, 'id')));
    $mine = ((string) ($filters['scope'] ?? 'mine') === 'mine') && ws_board_mine_ready();
    $wanted = array();

    foreach ($totals as $status => $total) {
        if (($read[$status] ?? 0) >= $total) {
            continue;
        }

        $count = max(WS_CHANNEL_BOARD_COLUMN_CARDS, (int) ($asked[$status] ?? 0));
        $column = $where . ' AND ' . $conditions[$status];

        foreach ($mine ? ws_my_tasks_mine_ids($viewer['id'], $column, $count) : ws_channel_board_column_ids($column, $count, false) as $id) {
            if (!isset($have[$id])) {
                $wanted[] = $id;
            }
        }
    }

    foreach (array_chunk($wanted, WS_CHANNEL_BOARD_READ_LIMIT) as $batch) {
        $tasks = ws_channel_board_merge_briefs($tasks, ws_tasks_list($viewer, array('ids' => $batch, 'limit' => WS_CHANNEL_BOARD_READ_LIMIT) + $filters));
    }

    return array('tasks' => $tasks, 'totals' => $totals);
}

/**
 * The Board layout with every column's whole count (total), its card drawn
 * or not. Pure.
 *
 * @param array $board  ws_tasks_status_board()
 * @param array $totals ws_my_tasks_columns()'s
 * @return array
 */
function ws_my_tasks_board_totals($board, $totals)
{
    foreach ($board['columns'] as $index => $column) {
        $board['columns'][$index]['total'] = max(count($column['items']), (int) ($totals[$column['key']] ?? 0));
    }

    return $board;
}

/**
 * The last day of the week the reader's day falls in, as ws_task_due_group()
 * ends it. Pure.
 *
 * @param string $today     Y-m-d
 * @param int    $first_day the day the week starts on
 * @return string Y-m-d
 */
function ws_my_tasks_week_end($today, $first_day)
{
    $noon = strtotime($today . ' 12:00:00 UTC');
    $end = (string) $today;

    for ($days = 1; $days < 7; $days++) {
        $day = gmdate('Y-m-d', $noon + ($days * 86400));

        if (ws_task_due_group($day, $today, $first_day) !== 'week') {
            break;
        }

        $end = $day;
    }

    return $end;
}

/**
 * How many tasks of the view stand in each date group of the List, read or
 * not: the twin of ws_task_due_group() in SQL.
 *
 * @param array $viewer
 * @param array $filters   today among them
 * @param int   $first_day the day the week starts on
 * @return array overdue, today, week, later, none => count
 */
function ws_my_tasks_due_counts($viewer, $filters, $first_day)
{
    $today = (string) $filters['today'];
    $end = e(ws_my_tasks_week_end($today, $first_day));

    return ws_channel_board_tally(ws_my_tasks_where($viewer, $filters), array(
        'overdue' => ws_channel_board_date_sql('overdue', $today),
        'today'   => ws_channel_board_date_sql('today', $today),
        'week'    => "(t.due_date > '" . e($today) . "' AND t.due_date <= '" . $end . "')",
        'later'   => "t.due_date > '" . $end . "'",
        'none'    => ws_channel_board_date_sql('none', $today),
    ));
}
