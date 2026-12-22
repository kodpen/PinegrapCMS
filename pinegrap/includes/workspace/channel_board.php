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
 * The last day of the week a day falls in (Sunday; the week starts on
 * Monday).
 *
 * @param string $today Y-m-d
 * @return string Y-m-d
 */
function ws_channel_board_week_end($today)
{
    $noon = strtotime($today . ' 12:00:00');

    return date('Y-m-d', strtotime('+' . (7 - (int) date('N', $noon)) . ' days', $noon));
}

/**
 * The date column a due date falls in.
 *
 * @param string|null $due   Y-m-d, or empty for none
 * @param string      $today Y-m-d
 * @return string overdue | today | week (after today, to Sunday) | later | none
 */
function ws_channel_board_date_bucket($due, $today)
{
    $due = (string) $due;

    if (($due === '') || ($due === '0000-00-00')) {
        return 'none';
    }

    if ($due < $today) {
        return 'overdue';
    }

    if ($due === $today) {
        return 'today';
    }

    return ($due <= ws_channel_board_week_end($today)) ? 'week' : 'later';
}

/**
 * The due date a card dropped on a date column gets: today, tomorrow (while
 * tomorrow is still this week), the Monday after this week, or none. Null
 * where nothing can be dropped: the overdue column, and this week on a
 * Sunday.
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
 * due this week (today to Sunday), overdue, done in the last seven days.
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
 * What the List view reads, up to the board's own limit: the status chosen,
 * or for a figure chosen above it the statuses that figure can hold (it
 * looks past the open or closed chosen); "done" also only the tasks changed
 * within its days, as a task is changed when it is finished. Pure.
 *
 * @param string $figure a key of ws_channel_board_figure_keys(), or ''
 * @param string $status the List view's choice: open, closed or all
 * @param int    $now    timestamp
 * @return array ws_tasks_list() filters: status, limit, updated_since
 */
function ws_channel_board_list_read($figure, $status, $now)
{
    if (!in_array((string) $figure, ws_channel_board_figure_keys(), true)) {
        return array('status' => (string) $status, 'limit' => WS_CHANNEL_BOARD_READ_LIMIT);
    }

    if ($figure !== 'done') {
        return array('status' => 'open', 'limit' => WS_CHANNEL_BOARD_READ_LIMIT);
    }

    return array('status' => 'done', 'limit' => WS_CHANNEL_BOARD_READ_LIMIT, 'updated_since' => (int) $now - (WS_CHANNEL_BOARD_FIGURE_DONE_DAYS * 86400));
}

/**
 * The tasks of the Board tab's List view, and of the Tasks tab of a room
 * without a board, narrowed as the board is. Everything but the figure
 * narrows the read itself, so the limit counts only the tasks asked for.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $options status (open, closed or all), q, priority, person (a
 *                       user id, -1 nobody), mine, label (a label id, -1 the
 *                       tasks without one), figure
 * @return array[] briefs
 */
function ws_channel_board_list($viewer, $channel, $options)
{
    $figure = (string) ($options['figure'] ?? '');

    return ws_channel_board_list_figure(ws_tasks_list($viewer, ws_channel_board_list_read($figure, (string) ($options['status'] ?? 'all'), time()) + array(
        'scope'      => 'channel',
        'channel_id' => (int) $channel['id'],
        'search'     => (string) ($options['q'] ?? ''),
        'priority'   => (string) ($options['priority'] ?? ''),
        'people'     => array((int) ($options['person'] ?? 0), !empty($options['mine']) ? (int) $viewer['id'] : 0),
        'label'      => (int) ($options['label'] ?? 0),
    )), $figure);
}

/**
 * Task briefs (ws_tasks_list()) narrowed to a figure, for the List view;
 * when the figure is "done" their finishing time is read, which the brief
 * does not carry.
 *
 * @param array[] $briefs
 * @param string  $figure
 * @return array[]
 */
function ws_channel_board_list_figure($briefs, $figure)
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

    $today = date('Y-m-d');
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
 * How many tasks of a channel the board reads at most.
 */
define('WS_CHANNEL_BOARD_READ_LIMIT', 500);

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
        // Its labels as chips (labels.php), the team's first.
        'labels'          => array_values((array) ($brief['labels'] ?? array())),
        // The channel's fields marked "On the card", the Board's alone
        // (ws_task_field_card_parts()).
        'field_line'      => array_values((array) ($extra['field_line'] ?? array())),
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
    $icons = array('todo' => 'bi-circle', 'doing' => 'bi-play-circle', 'waiting' => 'bi-pause-circle', 'done' => 'bi-check2-circle', 'cancelled' => 'bi-x-circle');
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
 * The channel's tasks as cards, filtered.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $options priority, person (a user id, -1 nobody), mine, q,
 *                       label (a label id, -1 the tasks without one)
 * @return array[]
 */
function ws_channel_board_tasks($viewer, $channel, $options)
{
    $filters = array(
        'scope'      => 'channel',
        'channel_id' => (int) $channel['id'],
        'status'     => 'all',
        'search'     => (string) ($options['q'] ?? ''),
        'priority'   => (string) ($options['priority'] ?? ''),
        'limit'      => WS_CHANNEL_BOARD_READ_LIMIT,
    );
    $briefs = ws_tasks_list($viewer, $filters);

    // The list puts the closed tasks last, by due date, so a full read can
    // leave out the ones finished lately; those are read on their own.
    if (count($briefs) >= WS_CHANNEL_BOARD_READ_LIMIT) {
        $briefs = ws_channel_board_merge_briefs($briefs, ws_tasks_list($viewer, array(
            'status'        => 'closed',
            'updated_since' => strtotime('-' . WS_CHANNEL_BOARD_DONE_DAYS . ' days', strtotime(date('Y-m-d') . ' 00:00:00')),
        ) + $filters));
    }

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

    $me = (int) $viewer['id'];
    $person = (int) ($options['person'] ?? 0);
    $priorities = ws_task_priorities();
    $today = date('Y-m-d');
    $out = array();

    // The quiet line of the fields marked "On the card" (task_fields.php).
    $field_lines = ws_task_field_board_lines($channel, $briefs);

    foreach ($briefs as $brief) {
        $row = $rows[(int) $brief['id']] ?? array();
        $people = array_map('ws_channel_board_face', $brief['assignees']);
        $people_ids = array_map(function ($face) { return $face['id']; }, $people);

        if (!empty($options['mine']) && !in_array($me, $people_ids, true)) {
            continue;
        }

        if ((($person > 0) && !in_array($person, $people_ids, true)) || (($person < 0) && !empty($people_ids))) {
            continue;
        }

        $out[] = ws_channel_board_task_card($brief, $today, $priorities, array(
            'series_latest' => isset($newest[(int) $brief['id']]),
            'reminder'      => (($row['remind_minutes'] ?? null) !== null) && ((int) ($row['remind_at'] ?? 0) > 0),
            'completed_at'  => (int) ($row['completed_at'] ?? 0),
            'board_position' => (int) ($row['board_position'] ?? 0),
            'field_line'    => $field_lines[(int) $brief['id']] ?? array(),
        ));
    }

    // The toolbar's "Label" (labels.php).
    return ws_tasks_for_label($out, (int) ($options['label'] ?? 0));
}

/**
 * The board of a channel.
 *
 * @param array $viewer
 * @param array $channel  one the person may read
 * @param array $options  group_by, priority, person, mine, q, label, cancelled (show
 *                        the cancelled tasks), done_all (every finished task),
 *                        figure (a key of ws_channel_board_figure_keys(): only
 *                        its tasks), figures_only (the figures and the stamp,
 *                        for the List view)
 * @return array group_by, figure, figures, columns (key, title, icon, drop, add, items, more), counts, members, stamp
 */
function ws_channel_board($viewer, $channel, $options = array())
{
    $group_by = (string) ($options['group_by'] ?? 'status');

    if (!isset(ws_channel_board_groupings()[$group_by])) {
        $group_by = 'status';
    }

    $q = trim(mb_substr((string) ($options['q'] ?? ''), 0, 100));
    $options['q'] = $q;
    $today = date('Y-m-d');
    $now = time();
    $tasks = ws_channel_board_tasks($viewer, $channel, $options);

    // The figures count what the toolbar lets through; the figure chosen
    // then narrows the cards, so the other figures keep their counts.
    $figures = ws_channel_board_figures($tasks, $today, $now);
    $figure = in_array((string) ($options['figure'] ?? ''), ws_channel_board_figure_keys(), true) ? (string) $options['figure'] : '';

    if (!empty($options['figures_only'])) {
        return array('figure' => $figure, 'figures' => $figures, 'stamp' => ws_channel_board_stamp($channel),
            'task_fields' => ws_task_fields_ready() && ws_can_manage_channel($viewer, $channel));
    }

    $tasks = ws_channel_board_figure_filter($tasks, $figure, $today, $now);

    // The cards' covers (ws_task_files.php), read for all of them at once.
    $tasks = ws_tasks_with_covers($tasks, ws_task_covers_map($viewer, $tasks));
    $cutoff = strtotime('-' . WS_CHANNEL_BOARD_DONE_DAYS . ' days', strtotime($today . ' 00:00:00'));
    $done_hidden = 0;

    usort($tasks, 'ws_channel_board_compare');

    $member_ids = array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' ORDER BY role = 'owner' DESC, joined_at"));
    $members = array_map('ws_channel_board_face', array_values(ws_people($member_ids)));

    $open = array_values(array_filter($tasks, function ($task) { return $task['open']; }));
    $columns = array();
    $own_stages = (($group_by === 'status') && ws_channel_stages_ready()) ? ws_channel_stages($channel['id']) : array();
    $can_manage = ws_channel_stages_ready() && ws_can_manage_channel($viewer, $channel);

    $column = function ($key, $title, $icon, $drop, $add, $items) {
        return array('key' => $key, 'title' => $title, 'icon' => $icon, 'drop' => $drop, 'add' => $add, 'items' => array_values($items), 'more' => 0);
    };

    switch ($group_by) {
        case 'status':
            $icons = array('todo' => 'bi-circle', 'doing' => 'bi-play-circle', 'waiting' => 'bi-pause-circle', 'done' => 'bi-check2-circle', 'cancelled' => 'bi-x-circle');

            // A channel that made its own columns draws them, each tied to
            // a status (channel_stages.php).
            if (!empty($own_stages)) {
                $drawn = ws_channel_board_stage_columns($own_stages, $tasks, ws_task_statuses(), array(
                    'cancelled' => !empty($options['cancelled']),
                    'done_all'  => !empty($options['done_all']),
                    'cutoff'    => $cutoff,
                    'totals'    => $can_manage ? ws_channel_board_stage_totals($channel, $own_stages) : array(),
                ));
                $columns = $drawn['columns'];
                $done_hidden = $drawn['done_hidden'];
                break;
            }

            foreach (ws_task_statuses() as $status => $label) {
                if (($status === 'cancelled') && empty($options['cancelled'])) {
                    continue;
                }

                $items = array_filter($tasks, function ($task) use ($status) { return $task['status'] === $status; });
                $more = 0;

                if (($status === 'done') && empty($options['done_all'])) {
                    $recent = array_filter($items, function ($task) use ($cutoff) { return $task['completed_at'] >= $cutoff; });
                    $more = count($items) - count($recent);
                    $items = $recent;
                    $done_hidden = $more;
                }

                $entry = $column($status, $label, $icons[$status], $status, ws_task_is_open($status) ? array('status' => $status, 'column' => array('name' => (string) $label, 'status' => (string) $status)) : null, $items);
                $entry['more'] = $more;
                $entry['rule_key'] = $status;
                // Its menu writes the channel's five columns first.
                $entry['stage'] = ws_channel_board_default_stage($status, $label);
                $columns[] = $entry;
            }
            break;

        case 'person':
            $columns = ws_channel_board_person_columns($members, ws_channel_board_grouped_cards($tasks, $figure));
            break;

        case 'date':
            $columns = ws_channel_board_date_columns(ws_channel_board_grouped_cards($tasks, $figure), $figure, $today);
            break;

        // A column a label offered on the channel's tasks, then "No label"
        // (labels.php); a drop puts the column's label on the task.
        case 'label':
            $columns = ws_channel_board_label_columns(array_map('ws_label_present', ws_labels_offered($viewer, (int) $channel['id'])), ws_channel_board_grouped_cards($tasks, $figure));
            break;
    }

    // "By status": the cards put at a place by hand under the others
    // (board_place.php).
    if ($group_by === 'status') {
        foreach ($columns as $index => $entry) {
            $columns[$index]['items'] = ws_board_place_order($entry['items']);
        }
    }

    // "By status" also feeds the Timeline view: each card names the tasks
    // on the board it waits for (task_links.php), its arrows.
    if ($group_by === 'status') {
        $columns = ws_channel_board_with_links($columns, ws_task_links_map(array_map(function ($task) { return (int) $task['id']; }, $tasks)));
    }

    $counts = array('tasks' => count($open), 'done_hidden' => $done_hidden);

    foreach ($columns as $entry) {
        $counts[$entry['key']] = count($entry['items']);
    }

    return array(
        'group_by' => $group_by,
        'figure'   => $figure,
        'figures'  => $figures,
        'today'    => $today,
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
    $icons = array('todo' => 'bi-circle', 'doing' => 'bi-play-circle', 'waiting' => 'bi-pause-circle', 'done' => 'bi-check2-circle', 'cancelled' => 'bi-x-circle');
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
        'cb_tl_days'       => ws_js_template('{var:1} days', 1),
        'cb_tl_due'        => ws_js_template('Due {var:1}', 1),
        'cb_tl_start'      => ws_js_template('Starts {var:1}', 1),
        'cb_tl_keys'       => lang('Left and Right move the task a day, with Shift its due date, with Alt its start date. Enter opens it.'),
        'cb_tl_keys_one'   => lang('Left and Right move the task a day. Enter opens it.'),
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
        'cb_empty'         => lang('Nothing here.'),
        'cb_add'           => lang('New task in this column'),
        'cb_column'        => lang('Column'),
        'cb_notes'         => ws_js_template('{var:1} notes', 1),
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
        'cb_count'         => ws_js_template('{var:1} cards', 1),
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
        'cb_limit_count'   => ws_js_template('{var:1} tasks, work limit {var:2}', 2),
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
