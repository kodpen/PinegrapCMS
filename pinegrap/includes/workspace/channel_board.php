<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's tasks as a board: cards in columns, on a tab of the
 * channel beside the conversation. The cards are grouped by status (to do,
 * in progress, waiting, done), by the people on them or by when they are
 * due. The board holds tasks only: decisions, files, the pinned message and
 * the summary have their own tabs.
 *
 * The tasks are the channel's tasks as ws_tasks_list() gives them, so a card
 * is shown only to somebody who may see the task. A finished task stays
 * on the board for WS_CHANNEL_BOARD_DONE_DAYS days, the older ones a click
 * away. Cards are sorted by priority, then by due date; "By status" then
 * puts the cards dropped at a place by hand under the others, in the order
 * they were put (board_place.php), the same for every reader.
 *
 * Moving a card is done by the actions that already change a task
 * (ws_task_status, ws_task_save, ws_task_move), with their checks and their
 * questions; what is here only reads. The screen side is
 * assets/js/workspace_board_channel.js.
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
 * How many days a finished task stays in the Done column.
 */
define('WS_CHANNEL_BOARD_DONE_DAYS', 14);

/**
 * The ways the board groups its cards; the first is the one it opens with.
 *
 * @return array key => label
 */
function ws_channel_board_groupings()
{
    return array(
        'status' => lang('By status'),
        'person' => lang('By person'),
        'date'   => lang('By date'),
        'label'  => lang('By label'),
    );
}

/**
 * Has this channel a board? Not a discussion beside a channel, and not a
 * room a guest talks in.
 *
 * @param array $channel
 * @return bool
 */
function ws_channel_board_available($channel)
{
    return is_array($channel) && !in_array((string) $channel['kind'], array('thread', 'guest'), true);
}

/**
 * The icon of each task status, wherever a status is drawn as a column or a
 * mark: a channel's Board, My Tasks' Board, the dashboard's tasks. Pure.
 *
 * @return array status (ws_task_statuses()) => Bootstrap icon class
 */
function ws_task_status_icons()
{
    return array(
        'todo'      => 'bi-circle',
        'doing'     => 'bi-play-circle',
        'waiting'   => 'bi-pause-circle',
        'done'      => 'bi-check2-circle',
        'cancelled' => 'bi-x-circle',
    );
}

/**
 * The last day of the week a day falls in, by the language's first day
 * (pg_list_period_week_first_day()), as ws_task_due_group() ends it: a
 * Saturday in English, a Sunday in Turkish.
 *
 * @param string $today Y-m-d
 * @return string Y-m-d
 */
function ws_channel_board_week_end($today)
{
    $week = pg_list_period_week(strtotime($today . ' 12:00:00'), 0, pg_list_period_week_first_day());

    return $week['stop_year'] . '-' . $week['stop_month'] . '-' . $week['stop_day'];
}

/**
 * The date column a due date falls in: the date group My Tasks puts it
 * under, on the given day.
 *
 * @param string|null $due   Y-m-d, or empty for none
 * @param string      $today Y-m-d
 * @return string overdue | today | week (after today, to the week's last
 *                day) | later | none
 */
function ws_channel_board_date_bucket($due, $today)
{
    return ws_task_due_group($due, $today, pg_list_period_week_first_day());
}

/**
 * The due date a card dropped on a date column gets: today, tomorrow (while
 * tomorrow is still this week), the first day after this week, or none.
 * Null where nothing can be dropped: the overdue column, and this week on
 * its last day.
 *
 * @param string $bucket
 * @param string $today  Y-m-d
 * @return string|null Y-m-d, '' to take the due date off
 */
function ws_channel_board_drop_date($bucket, $today)
{
    $noon = strtotime($today . ' 12:00:00');
    $end = ws_channel_board_week_end($today);

    switch ($bucket) {
        case 'today':
            return $today;

        case 'week':
            $tomorrow = date('Y-m-d', strtotime('+1 day', $noon));

            return ($tomorrow <= $end) ? $tomorrow : null;

        case 'later':
            return date('Y-m-d', strtotime('+1 day', strtotime($end . ' 12:00:00')));

        case 'none':
            return '';
    }

    return null;
}

/**
 * How many days back "Done in the last 7 days" counts.
 */
define('WS_CHANNEL_BOARD_FIGURE_DONE_DAYS', 7);

/**
 * The four figures above the board, in the order they stand: open tasks,
 * due this week (today to the week's last day), overdue, done in the last seven days.
 *
 * @return string[]
 */
function ws_channel_board_figure_keys()
{
    return array('open', 'week', 'overdue', 'done');
}

/**
 * The figures a card counts in. Pure.
 *
 * @param array  $card  status, open, due_date (Y-m-d or empty), completed_at
 * @param string $today Y-m-d
 * @param int    $now   timestamp
 * @return string[] keys of ws_channel_board_figure_keys()
 */
function ws_channel_board_card_figures($card, $today, $now)
{
    $out = array();

    if (!empty($card['open'])) {
        $out[] = 'open';
        $bucket = ws_channel_board_date_bucket($card['due_date'] ?? '', $today);

        if (($bucket === 'today') || ($bucket === 'week')) {
            $out[] = 'week';
        } elseif ($bucket === 'overdue') {
            $out[] = 'overdue';
        }
    } elseif (((string) ($card['status'] ?? '') === 'done')
        && ((int) ($card['completed_at'] ?? 0) >= ((int) $now - (WS_CHANNEL_BOARD_FIGURE_DONE_DAYS * 86400)))) {
        $out[] = 'done';
    }

    return $out;
}

/**
 * The four figures of a set of cards. Pure.
 *
 * @param array[] $cards
 * @param string  $today Y-m-d
 * @param int     $now   timestamp
 * @return array key => count
 */
function ws_channel_board_figures($cards, $today, $now)
{
    $counts = array_fill_keys(ws_channel_board_figure_keys(), 0);

    foreach ($cards as $card) {
        foreach (ws_channel_board_card_figures($card, $today, $now) as $key) {
            $counts[$key]++;
        }
    }

    return $counts;
}

/**
 * The cards a figure chosen as a filter keeps; an empty or unknown figure
 * keeps them all. Pure.
 *
 * @param array[] $cards
 * @param string  $figure
 * @param string  $today  Y-m-d
 * @param int     $now    timestamp
 * @return array[] a list
 */
function ws_channel_board_figure_filter($cards, $figure, $today, $now)
{
    if (!in_array((string) $figure, ws_channel_board_figure_keys(), true)) {
        return array_values($cards);
    }

    return array_values(array_filter($cards, function ($card) use ($figure, $today, $now) {
        return in_array($figure, ws_channel_board_card_figures($card, $today, $now), true);
    }));
}

/**
 * The cards "By person", "By date" and "By label" place: the open tasks,
 * as those groupings are about work still to do; with "Done in the last 7
 * days" chosen, the figure's finished tasks, so the board shows what the
 * figure counts. Pure.
 *
 * @param array[] $cards  the board's cards, already narrowed to the figure
 * @param string  $figure a key of ws_channel_board_figure_keys(), or ''
 * @return array[] a list
 */
function ws_channel_board_grouped_cards($cards, $figure)
{
    if ((string) $figure === 'done') {
        return array_values(array_filter((array) $cards, function ($card) { return !$card['open']; }));
    }

    return array_values(array_filter((array) $cards, function ($card) { return $card['open']; }));
}

/**
 * The columns of "By person": one for each member, then the people on the
 * cards who are not members, then "Nobody yet". A card stands in the column
 * of each person on it. Pure.
 *
 * @param array[] $members faces (ws_channel_board_face()) of the members
 * @param array[] $cards   ws_channel_board_grouped_cards()
 * @return array[] columns: key, title, icon, drop, add, items, more, person
 */
function ws_channel_board_person_columns($members, $cards)
{
    $faces = array();

    foreach ((array) $members as $face) {
        $faces[(int) $face['id']] = $face;
    }

    foreach ((array) $cards as $card) {
        foreach ((array) $card['assignees'] as $face) {
            if (!isset($faces[(int) $face['id']])) {
                $faces[(int) $face['id']] = $face;
            }
        }
    }

    $columns = array();

    foreach ($faces as $user_id => $face) {
        $items = array_filter((array) $cards, function ($card) use ($user_id) {
            return in_array($user_id, array_map(function ($person) { return (int) $person['id']; }, (array) $card['assignees']), true);
        });

        $columns[] = array('key' => 'person:' . $user_id, 'title' => $face['name'], 'icon' => 'bi-person', 'drop' => $user_id,
            'add' => array('assignees' => array($user_id)), 'items' => array_values($items), 'more' => 0, 'person' => $face);
    }

    $columns[] = array('key' => 'person:0', 'title' => lang('Nobody yet'), 'icon' => 'bi-person-dash', 'drop' => 0,
        'add' => array('assignees' => array()), 'items' => array_values(array_filter((array) $cards, function ($card) {
            return empty($card['assignees']);
        })), 'more' => 0);

    return $columns;
}

/**
 * The columns of "By date": Overdue, Today, This week, Later and No due
 * date, which are about work still to do. With "Done in the last 7 days"
 * chosen a finished task is none of those, so one column "Done" holds the
 * figure's cards in their place; nothing is dropped or added there. Pure.
 *
 * @param array[] $cards  ws_channel_board_grouped_cards()
 * @param string  $figure a key of ws_channel_board_figure_keys(), or ''
 * @param string  $today  Y-m-d
 * @return array[] columns: key, title, icon, drop, add, items, more
 */
function ws_channel_board_date_columns($cards, $figure, $today)
{
    if ((string) $figure === 'done') {
        return array(array('key' => 'date:done', 'title' => lang('Done'), 'icon' => 'bi-check2-circle', 'drop' => null,
            'add' => null, 'items' => array_values((array) $cards), 'more' => 0));
    }

    $titles = array(
        'overdue' => array(lang('Overdue'), 'bi-exclamation-circle'),
        'today'   => array(lang('Today'), 'bi-calendar-day'),
        'week'    => array(lang('This week'), 'bi-calendar-week'),
        'later'   => array(lang('Later'), 'bi-calendar-plus'),
        'none'    => array(lang('No due date'), 'bi-calendar-x'),
    );
    $columns = array();

    foreach ($titles as $bucket => $title) {
        $drop = ws_channel_board_drop_date($bucket, $today);
        $items = array_filter((array) $cards, function ($card) use ($bucket, $today) {
            return ws_channel_board_date_bucket($card['due_date'], $today) === $bucket;
        });

        $columns[] = array('key' => 'date:' . $bucket, 'title' => $title[0], 'icon' => $title[1], 'drop' => $drop,
            'add' => ($drop === null) ? null : array('due_date' => $drop), 'items' => array_values($items), 'more' => 0);
    }

    return $columns;
}

/**
 * What the List view reads, a batch of the board's own limit at a time: the
 * status chosen, or for a figure chosen above it the statuses and the days
 * that figure can hold (it looks past the open or closed chosen); "done" also
 * only the tasks changed within its days, as a task is changed when it is
 * finished. Pure.
 *
 * @param string $figure a key of ws_channel_board_figure_keys(), or ''
 * @param string $status the List view's choice: open, closed or all
 * @param int    $now    timestamp
 * @param string $today  Y-m-d, the day the figures are read on; '' the
 *                       site's day at $now
 * @return array ws_tasks_list() filters: status, limit, from, to,
 *               updated_since
 */
function ws_channel_board_list_read($figure, $status, $now, $today = '')
{
    if (!in_array((string) $figure, ws_channel_board_figure_keys(), true)) {
        return array('status' => (string) $status, 'limit' => WS_CHANNEL_BOARD_READ_LIMIT);
    }

    $today = ((string) $today !== '') ? (string) $today : date('Y-m-d', (int) $now);

    if ($figure === 'week') {
        return array('status' => 'open', 'limit' => WS_CHANNEL_BOARD_READ_LIMIT, 'from' => $today, 'to' => ws_channel_board_week_end($today));
    }

    if ($figure === 'overdue') {
        return array('status' => 'open', 'limit' => WS_CHANNEL_BOARD_READ_LIMIT, 'to' => date('Y-m-d', strtotime('-1 day', strtotime($today . ' 12:00:00'))));
    }

    if ($figure === 'open') {
        return array('status' => 'open', 'limit' => WS_CHANNEL_BOARD_READ_LIMIT);
    }

    return array('status' => 'done', 'limit' => WS_CHANNEL_BOARD_READ_LIMIT, 'updated_since' => (int) $now - (WS_CHANNEL_BOARD_FIGURE_DONE_DAYS * 86400));
}

/**
 * The day a read of the board calls today: the one its caller hands over
 * (the screen the reader's, ws_task_reader_today(), as My Tasks), else the
 * site's (the API, a board's share link).
 *
 * @param array $options today
 * @return string Y-m-d
 */
function ws_channel_board_today($options)
{
    $today = (string) ($options['today'] ?? '');

    return (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $today) === 1) ? $today : date('Y-m-d');
}

/**
 * What the toolbar narrows the channel's tasks to, as ws_tasks_list()
 * filters, and the day their due texts are read on; the status, the figure
 * and the limit are the caller's.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $options q, priority, person (a user id, -1 nobody), mine,
 *                       label (a label id, -1 the tasks without one), field
 *                       and field_value (ws_task_field_filter_check()); a
 *                       field or a value that is not there any more narrows
 *                       nothing; today (ws_channel_board_today())
 * @return array
 */
function ws_channel_board_filters($viewer, $channel, $options)
{
    return array(
        'scope'      => 'channel',
        'channel_id' => (int) $channel['id'],
        'today'      => ws_channel_board_today($options),
        'search'     => (string) ($options['q'] ?? ''),
        'priority'   => (string) ($options['priority'] ?? ''),
        'people'     => array((int) ($options['person'] ?? 0), !empty($options['mine']) ? (int) $viewer['id'] : 0),
        'label'      => (int) ($options['label'] ?? 0),
        'field'      => empty($options['field']) ? null
            : ws_task_field_filter_check(ws_task_fields((int) $channel['id']), (int) $options['field'], $options['field_value'] ?? '')['filter'],
    );
}

/**
 * The tasks of the Board tab's List view, and of the Tasks tab of a room
 * without a board, narrowed as the board is, a batch at a time. Everything
 * but the finishing time of "Done in the last 7 days" narrows the read
 * itself, so a batch holds only the tasks asked for.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $options status (open, closed or all), q, priority, person (a
 *                       user id, -1 nobody), mine, label (a label id, -1 the
 *                       tasks without one), field, field_value, figure,
 *                       after (the after of the batch before), today
 *                       (ws_channel_board_today())
 * @return array tasks (briefs), total (every task the view holds, in this
 *               batch or not), after ('' when nothing follows)
 */
function ws_channel_board_list($viewer, $channel, $options)
{
    $figure = in_array((string) ($options['figure'] ?? ''), ws_channel_board_figure_keys(), true) ? (string) $options['figure'] : '';
    $now = time();
    $today = ws_channel_board_today($options);
    $filters = ws_channel_board_list_read($figure, (string) ($options['status'] ?? 'all'), $now, $today) + ws_channel_board_filters($viewer, $channel, $options);
    $place = ws_tasks_cursor_decode((string) ($options['after'] ?? ''));
    $paged = ($place !== null);

    // A batch can hold none of "Done in the last 7 days" (tasks finished
    // before and changed since): the next one is read in its place.
    do {
        $more = null;
        $tasks = ws_channel_board_list_figure(ws_tasks_list($viewer, $filters + (($place !== null) ? array('after' => $place) : array()), $more), $figure, $today);
        $place = $more;
    } while (empty($tasks) && ($place !== null));

    $total = count($tasks);

    if (($paged || ($place !== null)) && ws_can_read_channel($viewer, $channel)) {
        $where = ws_channel_board_where(array('status' => ($figure !== '') ? 'all' : $filters['status']) + ws_channel_board_filters($viewer, $channel, $options));
        $total = ws_channel_board_tally($where, array('total' => ws_channel_board_figure_sql($figure, $today, $now)))['total'];
    }

    return array('tasks' => $tasks, 'total' => $total, 'after' => ($place !== null) ? ws_tasks_cursor_encode($place) : '');
}

/**
 * Task briefs (ws_tasks_list()) narrowed to a figure, for the List view;
 * when the figure is "done" their finishing time is read, which the brief
 * does not carry.
 *
 * @param array[] $briefs
 * @param string  $figure
 * @param string  $today  Y-m-d
 * @return array[]
 */
function ws_channel_board_list_figure($briefs, $figure, $today)
{
    $briefs = array_values((array) $briefs);

    if (empty($briefs) || !in_array((string) $figure, ws_channel_board_figure_keys(), true)) {
        return $briefs;
    }

    $finished = array();

    if ($figure === 'done') {
        $ids = array_map(function ($brief) { return (int) $brief['id']; }, $briefs);

        foreach ((array) db_items("SELECT id, completed_at FROM ws_tasks WHERE id IN (" . implode(',', $ids) . ") AND " . ws_task_live_sql()) as $row) {
            $finished[(int) $row['id']] = (int) $row['completed_at'];
        }
    }

    $now = time();

    return array_values(array_filter($briefs, function ($brief) use ($figure, $finished, $today, $now) {
        $brief['completed_at'] = $finished[(int) $brief['id']] ?? 0;

        return in_array($figure, ws_channel_board_card_figures($brief, $today, $now), true);
    }));
}

/**
 * The tone of a card's due chip: gray for a later day, "soon" (amber) for
 * today and tomorrow, "late" (rose) with the days late, "done" (green) on a
 * closed task. Pure.
 *
 * @param string|null $due   Y-m-d, or empty for none
 * @param bool        $open
 * @param string      $today Y-m-d
 * @return array tone ('', soon, late, done), late (days)
 */
function ws_channel_board_due_chip($due, $open, $today)
{
    $due = (string) $due;

    if (($due === '') || ($due === '0000-00-00')) {
        return array('tone' => '', 'late' => 0);
    }

    if (!$open) {
        return array('tone' => 'done', 'late' => 0);
    }

    $bucket = ws_channel_board_date_bucket($due, $today);

    if ($bucket === 'overdue') {
        $days = (int) round((strtotime($today . ' 12:00:00') - strtotime($due . ' 12:00:00')) / 86400);

        return array('tone' => 'late', 'late' => max(1, $days));
    }

    $tomorrow = date('Y-m-d', strtotime('+1 day', strtotime($today . ' 12:00:00')));

    return array('tone' => (($due === $today) || ($due === $tomorrow)) ? 'soon' : '', 'late' => 0);
}

/**
 * The order of the cards in a column: the more pressing first, then the
 * sooner due (those without a date last), then the newer.
 *
 * @param array $a a card: priority, due_date, id
 * @param array $b
 * @return int
 */
function ws_channel_board_compare($a, $b)
{
    $rank = array('urgent' => 0, 'high' => 1, 'normal' => 2, 'low' => 3);
    $pa = $rank[$a['priority'] ?? 'normal'] ?? 2;
    $pb = $rank[$b['priority'] ?? 'normal'] ?? 2;

    if ($pa !== $pb) {
        return $pa <=> $pb;
    }

    $da = (string) ($a['due_date'] ?? '');
    $db = (string) ($b['due_date'] ?? '');

    if ($da !== $db) {
        if ($da === '') {
            return 1;
        }

        if ($db === '') {
            return -1;
        }

        return strcmp($da, $db);
    }

    return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
}

/**
 * Something that changes whenever a card or a column of the board would:
 * the channel's tasks, its columns, the labels it offers (its own and the
 * team's) and its task fields, the parts workspace.board.changed speaks of.
 * The channel screen's look (ws_sync) and GET /workspace/sync carry it, and
 * the board is read again when it moves. Indexed reads of a few rows each.
 *
 * @param array $channel
 * @return string
 */
function ws_channel_board_stamp($channel)
{
    $channel_id = (int) $channel['id'];

    $tasks = db_item("SELECT COUNT(*) AS n, COALESCE(MAX(updated_at), 0) AS t FROM ws_tasks WHERE channel_id = '" . $channel_id . "' AND " . ws_task_live_sql());
    $parts = array((int) ($tasks['n'] ?? 0), (int) ($tasks['t'] ?? 0));

    // Whole rows: a label and a field keep no time of their last change.
    if (ws_channel_stages_ready()) {
        $parts[] = serialize((array) db_items("SELECT id, name, status, position, tone, work_limit, updated_at FROM ws_channel_stages WHERE channel_id = '" . $channel_id . "' ORDER BY id"));
    }

    if (function_exists('ws_labels_ready') && ws_labels_ready()) {
        $parts[] = serialize((array) db_items("SELECT id, channel_id, name, tone, position, archived_at FROM ws_labels WHERE channel_id IN (0, '" . $channel_id . "') ORDER BY id"));
    }

    if (function_exists('ws_task_fields_ready') && ws_task_fields_ready()) {
        $parts[] = serialize((array) db_items("SELECT id, name, type, options, position FROM ws_channel_task_fields WHERE channel_id = '" . $channel_id . "' ORDER BY id"));
    }

    return ws_channel_board_stamp_of($parts);
}

/**
 * The stamp of what ws_channel_board_stamp() read. Pure.
 *
 * @param array $parts
 * @return string
 */
function ws_channel_board_stamp_of($parts)
{
    return md5(implode(':', array_map('strval', (array) $parts)));
}

/**
 * A person as a card shows them.
 *
 * @param array $person ws_people() row
 * @return array
 */
function ws_channel_board_face($person)
{
    return array(
        'id'          => (int) $person['id'],
        'name'        => (string) $person['name'],
        'avatar'      => (string) $person['avatar'],
        'avatar_kind' => (string) ($person['avatar_kind'] ?? ''),
    );
}

/**
 * How many tasks of a channel the board reads at once. A channel with more
 * has its figures and column counts read in SQL, and each column holding
 * more than was read reads its own first cards
 * (ws_channel_board_column_ids()).
 */
define('WS_CHANNEL_BOARD_READ_LIMIT', 500);

/**
 * How many cards a column shows at least when the board holds more tasks
 * than it reads at once; "Show more" at its foot asks for the next ones.
 */
define('WS_CHANNEL_BOARD_COLUMN_CARDS', 50);

/**
 * The conditions of a channel's tasks under a set of ws_tasks_list()
 * filters, as SQL on t: what the counts of a view longer than its read are
 * read with, each query adding ws_task_live_sql() itself. In a channel the
 * reader may read, every live task is theirs to see (ws_can_see_task()), so
 * a count over these is the count of that list; the caller asks
 * ws_can_read_channel() first.
 *
 * @param array $filters ws_channel_board_filters() plus status
 * @return string
 */
function ws_channel_board_where($filters)
{
    return implode(' AND ', array_merge(
        array("t.channel_id = '" . (int) $filters['channel_id'] . "'"),
        ws_tasks_filters_sql($filters)['where']
    ));
}

/**
 * How many tasks meet each condition, all of them read in one query.
 *
 * @param string $where      ws_channel_board_where()
 * @param array  $conditions name => SQL on t
 * @return array name => count
 */
function ws_channel_board_tally($where, $conditions)
{
    $names = array_keys((array) $conditions);
    $sums = array();

    foreach ($names as $index => $name) {
        $sums[] = 'SUM(CASE WHEN ' . $conditions[$name] . ' THEN 1 ELSE 0 END) AS c' . $index;
    }

    $row = empty($sums) ? array() : (array) db_item('SELECT ' . implode(', ', $sums) . ' FROM ws_tasks t WHERE ' . $where . ' AND ' . ws_task_live_sql('t'));
    $out = array();

    foreach ($names as $index => $name) {
        $out[$name] = (int) ($row['c' . $index] ?? 0);
    }

    return $out;
}

/**
 * The open tasks, as ws_task_is_open() has them, as SQL on t. Pure.
 *
 * @return string
 */
function ws_channel_board_open_sql()
{
    return "t.status IN ('todo', 'doing', 'waiting')";
}

/**
 * The tasks whose due date falls in a date column, as SQL on t: the twin of
 * ws_channel_board_date_bucket(). A 0000-00-00 due date is none; a strict
 * server refuses it as a literal, so the first year MySQL keeps stands for
 * it. Pure.
 *
 * @param string $bucket overdue | today | week | later | none
 * @param string $today  Y-m-d
 * @return string
 */
function ws_channel_board_date_sql($bucket, $today)
{
    $end = ws_channel_board_week_end($today);

    switch ($bucket) {
        case 'overdue':
            return "(t.due_date >= '1000-01-01' AND t.due_date < '" . e($today) . "')";

        case 'today':
            return "t.due_date = '" . e($today) . "'";

        case 'week':
            return "(t.due_date > '" . e($today) . "' AND t.due_date <= '" . e($end) . "')";

        case 'later':
            return "t.due_date > '" . e($end) . "'";
    }

    return "(t.due_date IS NULL OR t.due_date < '1000-01-01')";
}

/**
 * The tasks a figure counts, as SQL on t: the twin of
 * ws_channel_board_card_figures(). Every task for '' or an unknown figure.
 * Pure.
 *
 * @param string $figure a key of ws_channel_board_figure_keys(), or ''
 * @param string $today  Y-m-d
 * @param int    $now    timestamp
 * @return string
 */
function ws_channel_board_figure_sql($figure, $today, $now)
{
    switch ((string) $figure) {
        case 'open':
            return ws_channel_board_open_sql();

        case 'week':
            return '(' . ws_channel_board_open_sql() . ' AND (' . ws_channel_board_date_sql('today', $today) . ' OR ' . ws_channel_board_date_sql('week', $today) . '))';

        case 'overdue':
            return '(' . ws_channel_board_open_sql() . ' AND ' . ws_channel_board_date_sql('overdue', $today) . ')';

        case 'done':
            return "(t.status = 'done' AND t.completed_at >= '" . ((int) $now - (WS_CHANNEL_BOARD_FIGURE_DONE_DAYS * 86400)) . "')";
    }

    return '1 = 1';
}

/**
 * The tasks standing in a column of the board, as SQL on t: the twin of the
 * columns built from the cards read. Pure.
 *
 * @param array $column a column of ws_channel_board()
 * @param array $facts  channel_id, figure, today, cutoff (when "finished earlier" ends, 0
 *                      to keep every finished task), stages (the channel's
 *                      own columns in the board's order), labels (the ids of
 *                      the labels that have a column)
 * @return string
 */
function ws_channel_board_column_sql($column, $facts)
{
    $key = (string) $column['key'];
    $recent = ($facts['cutoff'] > 0) ? " AND t.completed_at >= '" . (int) $facts['cutoff'] . "'" : '';

    if (strpos($key, ':') === false) {
        return "(t.status = '" . e($key) . "'" . (($key === 'done') ? $recent : '') . ')';
    }

    list($kind, $value) = explode(':', $key, 2);

    if ($kind === 'stage') {
        foreach ((array) $facts['stages'] as $stage) {
            if ((int) $stage['id'] === (int) $value) {
                return '(' . ws_tasks_stage_sql(array('channel_id' => (int) $facts['channel_id']) + $stage, $facts['stages']) . (((string) $stage['status'] === 'done') ? $recent : '') . ')';
            }
        }

        return '0 = 1';
    }

    // The other groupings hold the open tasks, or the finished ones of
    // "Done in the last 7 days" (ws_channel_board_grouped_cards()).
    $held = ((string) $facts['figure'] === 'done') ? "t.status = 'done'" : ws_channel_board_open_sql();

    if ($kind === 'person') {
        return '(' . $held . ' AND ' . ws_tasks_person_sql(((int) $value > 0) ? (int) $value : -1) . ')';
    }

    if ($kind === 'label') {
        if ((int) $value > 0) {
            return '(' . $held . ' AND ' . ws_tasks_label_sql((int) $value) . ')';
        }

        $offered = array_filter(array_map('intval', (array) $facts['labels']));

        return '(' . $held . (empty($offered) ? '' : ' AND NOT EXISTS (SELECT 1 FROM ws_task_labels tl WHERE tl.task_id = t.id AND tl.label_id IN (' . implode(',', $offered) . '))') . ')';
    }

    return ($value === 'done') ? '(' . $held . ')' : '(' . $held . ' AND ' . ws_channel_board_date_sql($value, $facts['today']) . ')';
}

/**
 * The first tasks of a column in the order its cards are drawn: by priority,
 * due date and age (ws_channel_board_compare()), under "By status" the ones
 * put at a place by hand after the others (ws_board_place_order()).
 *
 * @param string $where  ws_channel_board_where(), the figure and the column
 * @param int    $count
 * @param bool   $placed whether a card's own place counts
 * @return int[]
 */
function ws_channel_board_column_ids($where, $count, $placed)
{
    return array_map('intval', (array) db_values('SELECT t.id FROM ws_tasks t WHERE ' . $where . ' AND ' . ws_task_live_sql('t') . '
        ORDER BY ' . ($placed ? '(t.board_position > 0), t.board_position, ' : '')
        . "FIELD(t.priority, 'urgent', 'high', 'normal', 'low'), t.due_date IS NULL, t.due_date, t.id DESC
        LIMIT " . max(1, (int) $count)));
}

/**
 * Task briefs with those of a second read added, each task once, in the
 * order the first read gave and the new ones after it. Pure.
 *
 * @param array[] $briefs
 * @param array[] $more
 * @return array[]
 */
function ws_channel_board_merge_briefs($briefs, $more)
{
    $out = array();

    foreach (array_merge(array_values((array) $briefs), array_values((array) $more)) as $brief) {
        $id = (int) ($brief['id'] ?? 0);

        if (($id > 0) && !isset($out[$id])) {
            $out[$id] = $brief;
        }
    }

    return array_values($out);
}

/**
 * A task as a board card draws it, from its ws_tasks_list() brief. What the
 * brief does not carry (the reminder, when it was finished, whether it is
 * the newest copy of a series) comes in $extra. Pure but for the words.
 *
 * @param array  $brief      ws_task_brief() plus can_edit
 * @param string $today      Y-m-d, the day the due chip is read on
 * @param array  $priorities ws_task_priorities()
 * @param array  $extra      series_latest, reminder, completed_at, board_position
 * @return array
 */
function ws_channel_board_task_card($brief, $today, $priorities, $extra = array())
{
    $chip = ws_channel_board_due_chip($brief['due_date'] ?? null, !empty($brief['open']), $today);

    return array(
        'kind'           => 'task',
        'id'             => (int) $brief['id'],
        'number'         => (string) $brief['number'],
        'title'          => (string) $brief['title'],
        'status'         => (string) $brief['status'],
        'status_label'   => (string) $brief['status_label'],
        // The channel's column it stands in, 0 when the channel made none
        // (channel_stages.php).
        'stage_id'       => (int) ($brief['stage_id'] ?? 0),
        // Where the card stands outside its own column: the column's name
        // and tone as a quiet chip ('' when named as its status).
        'stage_chip'     => (string) ($brief['stage_chip'] ?? ''),
        'stage_tone'     => (string) ($brief['stage_tone'] ?? ''),
        'priority'       => (string) $brief['priority'],
        'priority_label' => (string) ($priorities[$brief['priority']] ?? ''),
        'open'           => (bool) $brief['open'],
        // The Timeline view's bar runs from the start to the due date.
        'start_date'     => $brief['start_date'] ?? null,
        'due_date'       => $brief['due_date'] ?? null,
        'due_label'      => (string) ($brief['due_label'] ?? ''),
        'overdue'        => !empty($brief['overdue']),
        'due_tone'       => $chip['tone'],
        'due_late'       => $chip['late'],
        'assignees'      => array_map('ws_channel_board_face', (array) ($brief['assignees'] ?? array())),
        'progress'       => $brief['progress'] ?? null,
        'notes_count'    => (int) ($brief['notes_count'] ?? 0),
        // The paper clip's count; the cover is put on by the boards that
        // read it (ws_tasks_with_covers()), '' elsewhere.
        'files_count'    => (int) ($brief['files_count'] ?? 0),
        'cover_file_id'  => (int) ($brief['cover_file_id'] ?? 0),
        'cover'          => '',
        'recurring'      => !empty($brief['recurring']),
        'series_latest'  => !empty($extra['series_latest']),
        'reminder'       => !empty($extra['reminder']),
        'completed_at'   => (int) ($extra['completed_at'] ?? 0),
        // Its place in its column on the channel's Board, 0 never placed
        // by hand (board_place.php).
        'board_position' => (int) ($extra['board_position'] ?? 0),
        'can_edit'       => !empty($brief['can_edit']),
        'can_delete'     => !empty($brief['can_delete']),
        // The task's unread notification lines (My Tasks' dot).
        'notice'         => (int) ($brief['notice'] ?? 0),
        // The assistant or agent holding the task (delegation.php).
        'delegate'        => (string) ($brief['delegate'] ?? ''),
        'delegate_name'   => (string) ($brief['delegate_name'] ?? ''),
        'delegate_icon'   => (string) ($brief['delegate_icon'] ?? ''),
        'delegate_avatar' => (string) ($brief['delegate_avatar'] ?? ''),
        'delegate_avatar_kind' => (string) ($brief['delegate_avatar_kind'] ?? ''),
        // Its labels as chips (labels.php), the team's first.
        'labels'          => array_values((array) ($brief['labels'] ?? array())),
        // Its channel's fields marked "On the card" (ws_task_field_lines()).
        'field_line'      => array_values((array) ($brief['field_line'] ?? array())),
        // The task whose checklist item it was made of (subtasks.php).
        'parent'          => isset($brief['parent']['id']) ? $brief['parent'] : null,
    );
}

/**
 * Cards with their covers: the url of each card's cover in the reader's
 * ws_task_covers_map(), the card's own '' where the reader has none. Pure.
 *
 * @param array[] $cards  each with id and cover
 * @param array   $covers ws_task_covers_map(): task id => (url)
 * @return array[]
 */
function ws_tasks_with_covers($cards, $covers)
{
    foreach ((array) $cards as $index => $card) {
        if (isset($covers[(int) $card['id']]['url'])) {
            $cards[$index]['cover'] = (string) $covers[(int) $card['id']]['url'];
        }
    }

    return $cards;
}

/**
 * My Tasks' Board layout (workspace_tasks.php): the tasks the bar chose, as
 * cards in a column a status, each column a place a card is put to change
 * its status. Cancelled stands only when the list holds closed tasks. A
 * card wears the cover the reader's ws_task_covers_map() gives it, as on a
 * channel's Board. Under "Mine" the reader's own places order a column
 * (board_place.php) and a card may be dropped between two; the other views
 * keep the board's order, where rank says the place a card takes in any
 * column. Pure but for the words.
 *
 * @param array[] $briefs ws_tasks_list() rows, in any order
 * @param string  $status the list's status filter: open, closed or all
 * @param string  $today  Y-m-d, the reader's day
 * @param array   $covers ws_task_covers_map() read with the reader's rights
 * @param array|null $places under "Mine" ws_board_mine_places(), else null
 * @return array group_by, columns (key, title, icon, dot, drop, add, items,
 *               more), can_post, can_place, ranked
 */
function ws_tasks_status_board($briefs, $status, $today, $covers = array(), $places = null)
{
    $priorities = ws_task_priorities();
    $icons = ws_task_status_icons();
    $cards = array();

    foreach ((array) $briefs as $brief) {
        $cards[] = ws_channel_board_task_card($brief, $today, $priorities, array('board_position' => (int) ($places[(int) $brief['id']] ?? 0)));
    }

    $cards = ws_tasks_with_covers($cards, $covers);

    usort($cards, 'ws_channel_board_compare');

    if ($places !== null) {
        $cards = ws_board_place_order($cards);
    }

    foreach ($cards as $rank => $card) {
        $cards[$rank]['rank'] = $rank;
    }

    $columns = array();

    foreach (ws_task_statuses() as $key => $label) {
        if (($key === 'cancelled') && ($status === 'open')) {
            continue;
        }

        $items = array_values(array_filter($cards, function ($card) use ($key) { return $card['status'] === $key; }));

        $columns[] = array(
            'key'   => $key,
            'title' => $label,
            'icon'  => $icons[$key] ?? 'bi-circle',
            'dot'   => true,
            'drop'  => $key,
            'add'   => null,
            'items' => $items,
            'more'  => 0,
        );
    }

    return array('group_by' => 'status', 'columns' => $columns, 'can_post' => false, 'can_place' => ($places !== null), 'ranked' => ($places === null));
}

/**
 * The channel's tasks as cards, up to the board's limit. Every filter
 * narrows the read itself, so the limit counts only the tasks asked for.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $options priority, person (a user id, -1 nobody), mine, q,
 *                       label (a label id, -1 the tasks without one),
 *                       field, field_value, today
 * @param bool  $part    set to whether the channel may hold more tasks than
 *                       were read
 * @return array[]
 */
function ws_channel_board_tasks($viewer, $channel, $options, &$part = null)
{
    $filters = array('status' => 'all', 'limit' => WS_CHANNEL_BOARD_READ_LIMIT) + ws_channel_board_filters($viewer, $channel, $options);
    $briefs = ws_tasks_list($viewer, $filters);
    $part = false;

    // The list puts the closed tasks last, by due date, so a full read can
    // leave out the ones finished lately; those are read on their own.
    if (count($briefs) >= WS_CHANNEL_BOARD_READ_LIMIT) {
        $part = true;
        // Finished lately is a length of time and counted from the site's
        // day (the cutoff of ws_channel_board()), whoever reads.
        $briefs = ws_channel_board_merge_briefs($briefs, ws_tasks_list($viewer, array(
            'status'        => 'closed',
            'updated_since' => strtotime('-' . WS_CHANNEL_BOARD_DONE_DAYS . ' days', strtotime(date('Y-m-d') . ' 00:00:00')),
        ) + $filters));
    }

    return ws_channel_board_cards($channel, $briefs, $filters['today']);
}

/**
 * The cards of some of the channel's tasks, named by id: each batch goes
 * through ws_tasks_list(), which keeps the ones the reader may see.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int[]  $ids
 * @param string $today  Y-m-d, '' for the site's day
 * @return array[]
 */
function ws_channel_board_tasks_by_id($viewer, $channel, $ids, $today = '')
{
    $today = ws_channel_board_today(array('today' => $today));
    $briefs = array();

    foreach (array_chunk(array_values(array_unique(array_map('intval', (array) $ids))), WS_CHANNEL_BOARD_READ_LIMIT) as $batch) {
        $briefs = array_merge($briefs, ws_tasks_list($viewer, array(
            'scope'      => 'channel',
            'channel_id' => (int) $channel['id'],
            'status'     => 'all',
            'ids'        => $batch,
            'today'      => $today,
            'limit'      => WS_CHANNEL_BOARD_READ_LIMIT,
        )));
    }

    return ws_channel_board_cards($channel, $briefs, $today);
}

/**
 * Task briefs of a channel as its board's cards.
 *
 * @param array   $channel
 * @param array[] $briefs ws_tasks_list() rows
 * @param string  $today  Y-m-d, the day the due chips are read on
 * @return array[]
 */
function ws_channel_board_cards($channel, $briefs, $today)
{
    if (empty($briefs)) {
        return array();
    }

    // What the brief does not carry: when it was finished, the reminder and
    // the series it belongs to.
    $ids = array_map(function ($brief) { return (int) $brief['id']; }, $briefs);
    $rows = array();

    foreach ((array) db_items("SELECT * FROM ws_tasks WHERE id IN (" . implode(',', $ids) . ") AND " . ws_task_live_sql()) as $row) {
        $rows[(int) $row['id']] = $row;
    }

    // The newest copies of running series: moving one to another day asks
    // whether the copies after it go along (ws_recurrence_moved()).
    $newest = array();
    $series = array();

    foreach ($rows as $row) {
        if ((int) ($row['recurrence_id'] ?? 0) > 0) {
            $series[(int) $row['recurrence_id']] = true;
        }
    }

    if (!empty($series) && function_exists('ws_recurrence_ready') && ws_recurrence_ready()) {
        foreach ((array) db_values("SELECT last_task_id FROM ws_task_recurrences
            WHERE status = 'active' AND id IN (" . implode(',', array_keys($series)) . ")") as $task_id) {
            $newest[(int) $task_id] = true;
        }
    }

    $priorities = ws_task_priorities();
    $out = array();

    foreach ($briefs as $brief) {
        $row = $rows[(int) $brief['id']] ?? array();
        $out[] = ws_channel_board_task_card($brief, $today, $priorities, array(
            'series_latest' => isset($newest[(int) $brief['id']]),
            'reminder'      => (($row['remind_minutes'] ?? null) !== null) && ((int) ($row['remind_at'] ?? 0) > 0),
            'completed_at'  => (int) ($row['completed_at'] ?? 0),
            'board_position' => (int) ($row['board_position'] ?? 0),
        ));
    }

    return $out;
}

/**
 * The columns of a grouping, each holding its cards among those read.
 *
 * @param array[] $tasks    the cards, narrowed to the figure
 * @param array   $grouping group_by, figure, today, cutoff (when "finished
 *                          earlier" ends), cancelled, done_all, stages (the
 *                          channel's own columns), totals (column id => its
 *                          tasks), members (faces), labels (ws_label_present()
 *                          shape)
 * @return array columns, done_hidden
 */
function ws_channel_board_columns($tasks, $grouping)
{
    $columns = array();
    $done_hidden = 0;

    usort($tasks, 'ws_channel_board_compare');

    switch ($grouping['group_by']) {
        case 'status':
            // A channel that made its own columns draws them, each tied to
            // a status (channel_stages.php).
            if (!empty($grouping['stages'])) {
                $drawn = ws_channel_board_stage_columns($grouping['stages'], $tasks, ws_task_statuses(), array(
                    'cancelled' => $grouping['cancelled'],
                    'done_all'  => $grouping['done_all'],
                    'cutoff'    => $grouping['cutoff'],
                    'totals'    => $grouping['totals'],
                ));
                $columns = $drawn['columns'];
                $done_hidden = $drawn['done_hidden'];
                break;
            }

            $icons = ws_task_status_icons();

            foreach (ws_task_statuses() as $status => $label) {
                if (($status === 'cancelled') && !$grouping['cancelled']) {
                    continue;
                }

                $items = array_filter($tasks, function ($task) use ($status) { return $task['status'] === $status; });
                $more = 0;

                if (($status === 'done') && !$grouping['done_all']) {
                    $cutoff = $grouping['cutoff'];
                    $recent = array_filter($items, function ($task) use ($cutoff) { return $task['completed_at'] >= $cutoff; });
                    $more = count($items) - count($recent);
                    $items = $recent;
                    $done_hidden = $more;
                }

                $columns[] = array(
                    'key'      => $status,
                    'title'    => $label,
                    'icon'     => $icons[$status],
                    'drop'     => $status,
                    'add'      => ws_task_is_open($status) ? array('status' => $status, 'column' => array('name' => (string) $label, 'status' => (string) $status)) : null,
                    'items'    => array_values($items),
                    'more'     => $more,
                    'rule_key' => $status,
                    // Its menu writes the channel's five columns first.
                    'stage'    => ws_channel_board_default_stage($status, $label),
                );
            }
            break;

        case 'person':
            $columns = ws_channel_board_person_columns($grouping['members'], ws_channel_board_grouped_cards($tasks, $grouping['figure']));
            break;

        case 'date':
            $columns = ws_channel_board_date_columns(ws_channel_board_grouped_cards($tasks, $grouping['figure']), $grouping['figure'], $grouping['today']);
            break;

        // A column a label offered on the channel's tasks, then "No label"
        // (labels.php); a drop puts the column's label on the task.
        case 'label':
            $columns = ws_channel_board_label_columns($grouping['labels'], ws_channel_board_grouped_cards($tasks, $grouping['figure']));
            break;
    }

    // "By status": the cards put at a place by hand under the others
    // (board_place.php).
    if ($grouping['group_by'] === 'status') {
        foreach ($columns as $index => $entry) {
            $columns[$index]['items'] = ws_board_place_order($entry['items']);
        }
    }

    return array('columns' => $columns, 'done_hidden' => $done_hidden);
}

/**
 * The people on a channel's tasks who are not among the members, as faces:
 * "By person" gives each a column, their tasks among those read or not.
 *
 * @param string  $where   ws_channel_board_where() and the figure
 * @param array[] $members faces
 * @return array[]
 */
function ws_channel_board_other_people($where, $members)
{
    $known = array_map(function ($face) { return (int) $face['id']; }, (array) $members);
    $ids = array_map('intval', (array) db_values('SELECT DISTINCT ta.user_id FROM ws_tasks t
        INNER JOIN ws_task_assignees ta ON ta.task_id = t.id WHERE ' . $where . ' AND ' . ws_task_live_sql('t') . ' ORDER BY ta.user_id'));

    return array_map('ws_channel_board_face', array_values(ws_people(array_values(array_diff($ids, $known)))));
}

/**
 * The columns of a board longer than its read: every column with its whole
 * count, and its first cards read on their own where the read left some out.
 *
 * @param array   $viewer
 * @param array   $channel
 * @param array[] $tasks    the cards read, narrowed to the figure
 * @param array   $grouping ws_channel_board_columns()'s
 * @param string  $where    ws_channel_board_where()
 * @param int     $now      timestamp
 * @param array   $asked    column key => how many cards "Show more" asked for
 * @return array columns (each with total), done_hidden, open (the open tasks
 *               of the figure)
 */
function ws_channel_board_whole_columns($viewer, $channel, $tasks, $grouping, $where, $now, $asked)
{
    $where .= ' AND ' . ws_channel_board_figure_sql($grouping['figure'], $grouping['today'], $now);

    if ($grouping['group_by'] === 'person') {
        $held = ($grouping['figure'] === 'done') ? '1 = 1' : ws_channel_board_open_sql();
        $grouping['members'] = array_merge($grouping['members'], ws_channel_board_other_people($where . ' AND ' . $held, $grouping['members']));
    }

    $drawn = ws_channel_board_columns($tasks, $grouping);
    $facts = array(
        'channel_id' => (int) $channel['id'],
        'figure'     => $grouping['figure'],
        'today'      => $grouping['today'],
        'cutoff'     => $grouping['done_all'] ? 0 : $grouping['cutoff'],
        'stages'     => ws_channel_board_stage_order($grouping['stages'], ws_task_statuses()),
        'labels'     => array_map(function ($label) { return (int) $label['id']; }, $grouping['labels']),
    );
    $conditions = array('open' => ws_channel_board_open_sql());

    foreach ($drawn['columns'] as $column) {
        $conditions['in ' . $column['key']] = ws_channel_board_column_sql($column, $facts);
        $conditions['all ' . $column['key']] = ws_channel_board_column_sql($column, array('cutoff' => 0) + $facts);
    }

    $tally = ws_channel_board_tally($where, $conditions);
    $placed = ($grouping['group_by'] === 'status') && ws_board_place_ready();
    $have = array();
    $wanted = array();
    $whole = array();

    foreach ($tasks as $task) {
        $have[(int) $task['id']] = true;
    }

    foreach ($drawn['columns'] as $column) {
        $key = $column['key'];

        if (count($column['items']) >= $tally['in ' . $key]) {
            continue;
        }

        $count = max(WS_CHANNEL_BOARD_COLUMN_CARDS, (int) ($asked[$key] ?? 0));
        $whole[$key] = ($count >= $tally['in ' . $key]);

        foreach (ws_channel_board_column_ids($where . ' AND ' . $conditions['in ' . $key], $count, $placed) as $id) {
            if (!isset($have[$id])) {
                $wanted[$id] = $id;
            }
        }
    }

    if (!empty($wanted)) {
        $cards = ws_channel_board_tasks_by_id($viewer, $channel, $wanted, $grouping['today']);
        $cards = ws_tasks_with_covers($cards, ws_task_covers_map($viewer, $cards));
        $drawn = ws_channel_board_columns(array_merge($tasks, $cards), $grouping);
    }

    $done_hidden = 0;

    foreach ($drawn['columns'] as $index => $column) {
        $key = $column['key'];
        $shown = count($column['items']);

        // A column read to its end holds what it shows.
        $drawn['columns'][$index]['total'] = !empty($whole[$key]) ? $shown : max($shown, $tally['in ' . $key]);
        $drawn['columns'][$index]['more'] = max(0, $tally['all ' . $key] - $tally['in ' . $key]);
        $done_hidden += $drawn['columns'][$index]['more'];
    }

    return array('columns' => $drawn['columns'], 'done_hidden' => $done_hidden, 'open' => $tally['open']);
}

/**
 * The board of a channel.
 *
 * @param array $viewer
 * @param array $channel  one the person may read
 * @param array $options  group_by, priority, person, mine, q, label, field,
 *                        field_value, cancelled (show the cancelled tasks),
 *                        done_all (every finished task), figure (a key of ws_channel_board_figure_keys(): only
 *                        its tasks), figures_only (the figures and the stamp,
 *                        for the List view), rows (column key => how many of
 *                        its cards to show, where it holds more than were
 *                        read), today (ws_channel_board_today())
 * @return array group_by, figure, figures, columns (key, title, icon, drop, add, items, more, total: every
 *               task in it, its card among the items or not), counts, members, stamp,
 *               filter_fields (the fields "Filter" offers), field_kept (whether
 *               the field asked for narrowed the read)
 */
function ws_channel_board($viewer, $channel, $options = array())
{
    $group_by = (string) ($options['group_by'] ?? 'status');

    if (!isset(ws_channel_board_groupings()[$group_by])) {
        $group_by = 'status';
    }

    $q = trim(mb_substr((string) ($options['q'] ?? ''), 0, 100));
    $options['q'] = $q;
    $today = ws_channel_board_today($options);
    $now = time();
    $part = false;
    $tasks = ws_channel_board_tasks($viewer, $channel, $options, $part);
    // Counts read in SQL are the reader's only in a channel they read.
    $part = $part && ws_can_read_channel($viewer, $channel);
    $where = $part ? ws_channel_board_where(array('status' => 'all') + ws_channel_board_filters($viewer, $channel, $options)) : '';

    // The figures count what the toolbar lets through; the figure chosen
    // then narrows the cards, so the other figures keep their counts.
    if ($part) {
        $figures = array();

        foreach (ws_channel_board_figure_keys() as $key) {
            $figures[$key] = ws_channel_board_figure_sql($key, $today, $now);
        }

        $figures = ws_channel_board_tally($where, $figures);
    } else {
        $figures = ws_channel_board_figures($tasks, $today, $now);
    }

    $figure = in_array((string) ($options['figure'] ?? ''), ws_channel_board_figure_keys(), true) ? (string) $options['figure'] : '';

    // What "Filter" offers of the channel's fields now, and whether the one
    // asked for is still among them: the screen drops a filter whose field
    // or choice was deleted while it was set.
    $fields = array(
        'filter_fields' => ws_task_fields_filterable(ws_task_fields((int) $channel['id'])),
        'field_kept'    => !empty(ws_channel_board_filters($viewer, $channel, $options)['field']),
    );

    if (!empty($options['figures_only'])) {
        return $fields + array('figure' => $figure, 'figures' => $figures, 'stamp' => ws_channel_board_stamp($channel),
            'task_fields' => ws_task_fields_ready() && ws_can_manage_channel($viewer, $channel));
    }

    $tasks = ws_channel_board_figure_filter($tasks, $figure, $today, $now);

    // The cards' covers (ws_task_files.php), read for all of them at once.
    $tasks = ws_tasks_with_covers($tasks, ws_task_covers_map($viewer, $tasks));

    $member_ids = array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' ORDER BY role = 'owner' DESC, joined_at"));
    $members = array_map('ws_channel_board_face', array_values(ws_people($member_ids)));

    $own_stages = (($group_by === 'status') && ws_channel_stages_ready()) ? ws_channel_stages($channel['id']) : array();
    $can_manage = ws_channel_stages_ready() && ws_can_manage_channel($viewer, $channel);
    $grouping = array(
        'group_by'  => $group_by,
        'figure'    => $figure,
        'today'     => $today,
        // From the site's day, so every reader has the same finished tasks.
        'cutoff'    => strtotime('-' . WS_CHANNEL_BOARD_DONE_DAYS . ' days', strtotime(date('Y-m-d', $now) . ' 00:00:00')),
        'cancelled' => !empty($options['cancelled']),
        'done_all'  => !empty($options['done_all']),
        'stages'    => $own_stages,
        'totals'    => (!empty($own_stages) && $can_manage) ? ws_channel_board_stage_totals($channel, $own_stages) : array(),
        'members'   => $members,
        'labels'    => ($group_by === 'label') ? array_map('ws_label_present', ws_labels_offered($viewer, (int) $channel['id'])) : array(),
    );

    if ($part) {
        $drawn = ws_channel_board_whole_columns($viewer, $channel, $tasks, $grouping, $where, $now, (array) ($options['rows'] ?? array()));
    } else {
        $drawn = ws_channel_board_columns($tasks, $grouping);
        $drawn['open'] = count(array_filter($tasks, function ($task) { return $task['open']; }));
    }

    $columns = $drawn['columns'];

    // "By status" also feeds the Timeline view: each card names the tasks
    // on the board it waits for (task_links.php), its arrows.
    if ($group_by === 'status') {
        $ids = array();

        foreach ($columns as $entry) {
            foreach ($entry['items'] as $item) {
                $ids[] = (int) $item['id'];
            }
        }

        $columns = ws_channel_board_with_links($columns, ws_task_links_map($ids));
    }

    $counts = array('tasks' => $drawn['open'], 'done_hidden' => $drawn['done_hidden']);

    foreach ($columns as $index => $entry) {
        $columns[$index]['total'] = (int) ($entry['total'] ?? count($entry['items']));
        $counts[$entry['key']] = $columns[$index]['total'];
    }

    return $fields + array(
        'group_by' => $group_by,
        'figure'   => $figure,
        'figures'  => $figures,
        'today'    => $today,
        // The day the week starts on, 0 (Sunday) to 6: the Timeline view's
        // weeks on a phone end where "Due this week" does.
        'first_day' => pg_list_period_week_first_day(),
        'columns'  => $columns,
        'counts'   => $counts,
        'members'  => $members,
        'can_post' => ws_can_post_channel($viewer, $channel),
        // A card dropped between two keeps that place ("By status" only).
        'can_place' => ($group_by === 'status') && ws_board_place_ready(),
        // What the column menu and "Add a column" need ("By status" only).
        'stages'   => ($group_by === 'status') ? ws_channel_board_stage_options($can_manage, !empty($own_stages) ? count($own_stages) : count(ws_task_statuses())) : null,
        'stamp'    => ws_channel_board_stamp($channel),
        // "Task fields" in the board's menu "⋯", for who may define them
        // (task_fields.php).
        'task_fields' => ws_task_fields_ready() && ws_can_manage_channel($viewer, $channel),
    );
}

/**
 * Puts on each card of the columns the tasks it waits for, keeping only
 * those on the board, so the Timeline view draws an arrow for each. Pure.
 *
 * @param array[] $columns ws_channel_board() columns
 * @param array   $links   ws_task_links_map(): task id => blocked_by, blocks
 * @return array[] the columns, each card with blocked_by (int[])
 */
function ws_channel_board_with_links($columns, $links)
{
    $shown = array();

    foreach ($columns as $column) {
        foreach ((array) $column['items'] as $item) {
            $shown[(int) $item['id']] = true;
        }
    }

    foreach ($columns as $c => $column) {
        foreach ((array) $column['items'] as $i => $item) {
            $columns[$c]['items'][$i]['blocked_by'] = array_values(array_filter(array_map('intval', (array) ($links[(int) $item['id']]['blocked_by'] ?? array())), function ($id) use ($shown) {
                return isset($shown[$id]);
            }));
        }
    }

    return $columns;
}

/**
 * The board's columns in the order "By status" draws them: the statuses in
 * their fixed order, inside a status by the column's place. Pure.
 *
 * @param array[] $stages   a channel's columns
 * @param array   $statuses status => label (ws_task_statuses())
 * @return array[]
 */
function ws_channel_board_stage_order($stages, $statuses)
{
    $rank = array_flip(array_keys((array) $statuses));
    $stages = ws_channel_stages_sorted($stages);
    $place = array();

    foreach ($stages as $index => $stage) {
        $place[(int) $stage['id']] = $index;
    }

    usort($stages, function ($a, $b) use ($rank, $place) {
        $by = ($rank[$a['status']] ?? 99) - ($rank[$b['status']] ?? 99);

        return ($by !== 0) ? $by : ($place[(int) $a['id']] - $place[(int) $b['id']]);
    });

    return $stages;
}

/**
 * "By status" over a channel's own columns: a column a row, its cards those
 * whose task stands in it (ws_channel_stage_of_task()). Every "Done" column
 * keeps its own "n finished earlier"; "Cancelled" stands only when the
 * cancelled tasks are shown. Pure but for the words.
 *
 * @param array[] $stages   a channel's columns
 * @param array[] $tasks    ws_channel_board_task_card() cards
 * @param array   $statuses status => label (ws_task_statuses())
 * @param array   $options  cancelled, done_all, cutoff (when "earlier"
 *                          starts), totals (column id => its tasks, for the
 *                          question before a delete)
 * @return array columns, done_hidden
 */
function ws_channel_board_stage_columns($stages, $tasks, $statuses, $options)
{
    $icons = ws_task_status_icons();
    $ordered = ws_channel_board_stage_order($stages, $statuses);
    $by_status = array();
    $cards = array();

    foreach ($ordered as $stage) {
        $by_status[$stage['status']][] = (int) $stage['id'];
        $cards[(int) $stage['id']] = array();
    }

    foreach ((array) $tasks as $task) {
        $stage = ws_channel_stage_of_task($ordered, $task['status'], $task['stage_id'] ?? 0);

        if ($stage !== null) {
            $cards[(int) $stage['id']][] = $task;
        }
    }

    $columns = array();
    $done_hidden = 0;
    $cutoff = (int) ($options['cutoff'] ?? 0);

    foreach ($ordered as $stage) {
        $id = (int) $stage['id'];
        $status = (string) $stage['status'];

        if (($status === 'cancelled') && empty($options['cancelled'])) {
            continue;
        }

        $items = $cards[$id];
        $more = 0;

        if (($status === 'done') && empty($options['done_all'])) {
            $recent = array_filter($items, function ($task) use ($cutoff) { return (int) $task['completed_at'] >= $cutoff; });
            $more = count($items) - count($recent);
            $items = $recent;
            $done_hidden += $more;
        }

        $siblings = $by_status[$status];
        $heir = ws_channel_stage_heir($ordered, $id);
        $open = ws_task_is_open($status);

        $columns[] = array(
            'key'   => 'stage:' . $id,
            'title' => (string) $stage['name'],
            'icon'  => $icons[$status] ?? 'bi-circle',
            'drop'  => $id,
            // column: what New task's column chip reads (workspace_task_read.js).
            'add'   => $open ? array('status' => $status, 'stage' => $id, 'column' => array('name' => (string) $stage['name'], 'tone' => (string) $stage['tone'])) : null,
            'items' => array_values($items),
            'more'  => $more,
            // The rule lines of a status stand under its first column.
            'rule_key' => ($siblings[0] === $id) ? $status : '',
            'stage' => array(
                'id'           => $id,
                'ref'          => $id,
                'status'       => $status,
                'status_label' => (string) ($statuses[$status] ?? $status),
                'tone'         => (string) $stage['tone'],
                'work_limit'   => (int) $stage['work_limit'],
                'takes_limit'  => ws_channel_stage_takes_limit($status),
                'single'       => in_array($status, ws_channel_stage_single_statuses(), true),
                'first'        => $siblings[0] === $id,
                'last'         => $siblings[count($siblings) - 1] === $id,
                'heir'         => ($heir !== null) ? (string) $heir['name'] : '',
                'tasks'        => (int) ($options['totals'][$id] ?? 0),
            ),
        );
    }

    return array('columns' => $columns, 'done_hidden' => $done_hidden);
}

/**
 * The column menu's facts of a status column on a board that made no
 * column yet: its status key names it (ws_channel_stage_find()), and as the
 * only column of its status it neither moves nor goes. Pure.
 *
 * @param string $status
 * @param string $label
 * @return array
 */
function ws_channel_board_default_stage($status, $label)
{
    return array(
        'id'           => 0,
        'ref'          => (string) $status,
        'status'       => (string) $status,
        'status_label' => (string) $label,
        'tone'         => ws_channel_stage_status_tone($status),
        'work_limit'   => 0,
        'takes_limit'  => ws_channel_stage_takes_limit($status),
        'single'       => in_array((string) $status, ws_channel_stage_single_statuses(), true),
        'first'        => true,
        'last'         => true,
        'heir'         => '',
        'tasks'        => 0,
    );
}

/**
 * How many tasks stand in each of a channel's columns, whatever the
 * toolbar shows: what the question before a delete names.
 *
 * @param array   $channel
 * @param array[] $stages the channel's columns
 * @return array column id => count
 */
function ws_channel_board_stage_totals($channel, $stages)
{
    $totals = array();

    foreach ((array) db_items("SELECT status, stage_id, COUNT(*) AS n FROM ws_tasks
        WHERE channel_id = '" . (int) $channel['id'] . "' AND " . ws_task_live_sql() . " GROUP BY status, stage_id") as $row) {
        $stage = ws_channel_stage_of_task($stages, (string) $row['status'], (int) $row['stage_id']);

        if ($stage !== null) {
            $totals[(int) $stage['id']] = ($totals[(int) $stage['id']] ?? 0) + (int) $row['n'];
        }
    }

    return $totals;
}

/**
 * What the Board tab needs to manage the columns: whether the person may,
 * whether one more fits, the statuses "Add a column" offers and the tones.
 * Pure but for the words.
 *
 * @param bool $can_manage ws_can_manage_channel() and the upgrade in place
 * @param int  $count      the columns the board draws now
 * @return array can_manage, can_add, max, statuses (key, label, tone), tones
 */
function ws_channel_board_stage_options($can_manage, $count)
{
    $statuses = array();

    foreach (ws_task_statuses() as $key => $label) {
        if (!in_array($key, ws_channel_stage_single_statuses(), true)) {
            $statuses[] = array('key' => $key, 'label' => $label, 'tone' => ws_channel_stage_status_tone($key));
        }
    }

    return array(
        'can_manage' => (bool) $can_manage,
        'can_add'    => $can_manage && ($count < WS_CHANNEL_STAGES_MAX),
        'max'        => WS_CHANNEL_STAGES_MAX,
        'statuses'   => $statuses,
        'tones'      => ws_channel_stage_tones(),
    );
}

/**
 * The words the channel board needs (assets/js/workspace_board_channel.js).
 *
 * @return array key => text
 */
function ws_channel_board_js_strings()
{
    $strings = array(
        'tab_board'        => lang('Board'),
        'cb_group'         => lang('Group the cards'),
        'cb_view'          => lang('Board, list or timeline'),
        'cb_view_board'    => lang('Board'),
        'cb_view_list'     => lang('List'),
        'cb_view_timeline' => lang('Timeline'),
        // The Timeline view (assets/js/workspace_board_timeline.js).
        'cb_tl_scale'      => lang('Time scale'),
        'cb_tl_scale_week' => lang('Week'),
        'cb_tl_scale_month' => lang('Month'),
        'cb_tl_scale_quarter' => lang('Quarter'),
        'cb_tl_today'      => lang('Today'),
        'cb_tl_back'       => lang('Earlier'),
        'cb_tl_next'       => lang('Later'),
        'cb_tl_no_date'    => lang('No date'),
        'cb_tl_no_date_line' => lang('Tasks with neither a start nor a due date'),
        'cb_tl_more'       => lang('Show more'),
        'cb_tl_empty'      => lang('No task has a date yet'),
        'cb_tl_empty_line' => lang('Give a task a start or a due date to see it here.'),
        'cb_tl_early'      => ws_js_template('Starts before {var:1} ends', 1),
        'cb_tl_day'        => lang('1 day'),
        'cb_tl_days'       => ws_js_template('{var:1} day{suffix:1}', 1),
        'cb_tl_due'        => ws_js_template('Due {var:1}', 1),
        'cb_tl_start'      => ws_js_template('Starts {var:1}', 1),
        'cb_tl_keys'       => lang('Left and Right move the task a day, with Shift its due date, with Alt its start date. Enter opens it.'),
        'cb_tl_keys_one'   => lang('Left and Right move the task a day. Enter opens it.'),
        'cb_tl_keys_row'   => lang('Space picks the row up, up and down arrows choose its place.'),
        'cb_tl_lifted'     => ws_js_template('{var:1} picked up. Up and down arrows choose a place, Enter puts it down, Esc leaves it where it was.', 1),
        'cb_tl_week_last'  => lang('Last week'),
        'cb_tl_week_this'  => lang('This week'),
        'cb_tl_week_next'  => lang('Next week'),
        'cb_all_people'    => lang('Everybody'),
        'cb_nobody'        => lang('Nobody on it'),
        'cb_mine'          => lang('Only mine'),
        'cb_search'        => lang('Search the cards'),
        'cb_cancelled'     => lang('Show the cancelled ones'),
        'cb_covers'        => lang('Show covers'),
        'cb_more_done'     => ws_js_template('{var:1} finished earlier', 1),
        // A column, the Timeline or the List showing a part of its tasks.
        'cb_part'          => ws_js_template('{var:1} of {var:2} task{suffix:2}', 2),
        'cb_part_more'     => lang('Show more'),
        'cb_empty'         => lang('Nothing here.'),
        'cb_add'           => lang('New task in this column'),
        'cb_column'        => lang('Column'),
        'cb_reminder'      => lang('A reminder is set'),
        'cb_repeating'     => lang('Repeating task'),
        'cb_no_drop'       => lang('A card cannot be put in this column.'),
        'cb_no_date_repeat' => lang('A repeating task keeps its due date: change its repeat in the task instead.'),
        'cb_lifted'        => ws_js_template('{var:1} picked up. Left and right arrows choose a column, Enter puts it down, Esc leaves it where it was.', 1),
        'cb_target'        => ws_js_template('Over the column {var:1}', 1),
        'cb_dropped'       => ws_js_template('Put in the column {var:1}', 1),
        'cb_cancel_move'   => lang('Left where it was.'),
        // A drop between two cards ("By status", board_place.php).
        'cb_lifted_place'  => ws_js_template('{var:1} picked up. Left and right arrows choose a column, up and down a place in it, Enter puts it down, Esc leaves it where it was.', 1),
        'cb_place_at'      => ws_js_template('Place {var:1} of {var:2}', 2),
        'cb_move_up'       => lang('Move up'),
        'cb_move_down'     => lang('Move down'),
        'cb_count'         => ws_js_template('{var:1} card{suffix:1}', 1),
        'cb_figures'       => lang('What the board holds'),
        'cb_figure_help'   => lang('Show only these tasks. Press again to show them all.'),
        'cb_fig_open'      => lang('Open tasks'),
        'cb_fig_week'      => lang('Due this week'),
        'cb_fig_overdue'   => lang('Overdue'),
        'cb_fig_done'      => lang('Done in the last 7 days'),
        'cb_late'          => ws_js_template('{var:1} days late', 1),
        'cb_late_one'      => lang('1 day late'),
        'cb_done'          => lang('Done'),
        'cb_drop_status'   => ws_js_template('Drop here: status becomes “{var:1}”', 1),
        // A channel's own columns (channel_stages.php).
        'cb_drop_stage'    => ws_js_template('Drop here: goes to “{var:1}”', 1),
        'cb_limit_count'   => ws_js_template('{var:1} task{suffix:1}, work limit {var:2}', 2),
        'cb_stage_menu'    => ws_js_template('Column menu: {var:1}', 1),
        'cb_stage_name'    => lang('Column name'),
        'cb_stage_status'  => lang('Status'),
        'cb_stage_colour'  => lang('Colour'),
        'cb_stage_limit'   => lang('Work limit'),
        'cb_stage_no_limit'   => lang('No limit'),
        'cb_stage_limit_less' => lang('Lower the work limit'),
        'cb_stage_limit_more' => lang('Raise the work limit'),
        'cb_stage_left'    => lang('Move left'),
        'cb_stage_right'   => lang('Move right'),
        'cb_stage_delete'  => lang('Delete the column'),
        'cb_stage_last'    => lang('The last column of a status stays'),
        'cb_stage_delete_ask'  => ws_js_template('Delete the column “{var:1}”?', 1),
        'cb_stage_delete_line' => ws_js_template('Its {var:1} tasks go to “{var:2}”.', 2),
        'cb_stage_delete_line_one' => ws_js_template('Its 1 task goes to “{var:1}”.', 1),
        'cb_stage_delete_ok'   => lang('Delete'),
        'cb_stage_deleted' => lang('The column is deleted.'),
        'cb_stage_add'     => lang('Add a column'),
        'cb_stage_add_ok'  => lang('Add'),
        'cb_tone_gray'     => lang('Gray'),
        'cb_tone_blue'     => lang('Blue'),
        'cb_tone_teal'     => lang('Teal'),
        'cb_tone_green'    => lang('Green'),
        'cb_tone_amber'    => lang('Amber'),
        'cb_tone_orange'   => lang('Orange'),
        'cb_tone_rose'     => lang('Rose'),
        'cb_tone_violet'   => lang('Violet'),
        'cb_drop_person'   => ws_js_template('Drop here: goes to {var:1}', 1),
        'cb_drop_nobody'   => lang('Drop here: nobody on it'),
        'cb_drop_date'     => ws_js_template('Drop here: due date becomes “{var:1}”', 1),
        'cb_drop_no_date'  => lang('Drop here: no due date'),
        // The Automations drawer (channel_board_rules.php).
        'cb_auto'          => lang('Automations'),
        'cb_auto_on'       => ws_js_template('{var:1} rules are on', 1),
        'cb_auto_on_one' => lang('1 rule is on'),
        'cb_auto_title'    => lang('Board automations'),
        'cb_auto_lead'     => lang('Choose what happens when a task gets somewhere.'),
        'cb_auto_ready'    => lang('Ready rules'),
        'cb_auto_flows'    => lang('Flows of this channel'),
        'cb_auto_own'      => lang('Your own rule'),
        'cb_auto_build'    => lang('Build your own flow'),
        'cb_auto_build_line' => lang('Opens Flows with this channel chosen'),
        'cb_auto_ran'      => ws_js_template('Ran {var:1} times this week', 1),
        'cb_auto_ran_one'  => lang('Ran once this week'),
        'cb_auto_turn_on'  => lang('Turn on'),
        'cb_auto_choose'   => lang('Choose a person'),
        'cb_auto_open'     => ws_js_template('Open in Flows: {var:1}', 1),
        'cb_auto_draft'    => lang('Not published yet: open it in Flows to publish it.'),
        'cb_auto_owner'    => lang('Only its owner can turn it on or off.'),
        'cb_auto_runs'     => lang('Last runs'),
        'cb_auto_no_runs'  => lang('No rule has run yet.'),
        'cb_auto_archived' => lang('This channel is archived: its automations are shown here, do not run and cannot be changed.'),
    );

    foreach (ws_channel_board_groupings() as $key => $label) {
        $strings['cb_by_' . $key] = $label;
    }

    return $strings;
}
