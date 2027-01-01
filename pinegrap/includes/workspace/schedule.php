<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the plan: how much of each person's day is already spoken for,
 * and what a new piece of work would do to it.
 *
 * A task's estimate is spread evenly over the working days between its start
 * and its due date (the due day alone when it has no start). A task with no
 * estimate counts the site's default. Leave takes the day away; a meeting or a
 * visit takes its hours. Holidays - company-wide, or for one department - are
 * not working days at all.
 *
 * The board never refuses anything by itself. It says what an assignment
 * would do - "Ayşe is at 140% on Thursday" - and leaves the choice to the
 * person handing out the work. Only a clash with somebody's leave is a hard
 * stop, and even that is one a board holder may override.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Who hears of a leave entered, changed or removed.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/leave_told.php');

/**
 * The days from one date to another, inclusive, as Y-m-d.
 *
 * @param string $from
 * @param string $to
 * @return string[]
 */
function ws_days($from, $to)
{
    $days = array();
    $cursor = strtotime($from . ' 12:00:00');
    $end = strtotime($to . ' 12:00:00');

    if (($cursor === false) || ($end === false)) {
        return $days;
    }

    // DST-safe: stepping by a day from noon never lands on the wrong date.
    for ($guard = 0; ($cursor <= $end) && ($guard < 400); $guard++) {
        $days[] = date('Y-m-d', $cursor);
        $cursor = strtotime('+1 day', $cursor);
    }

    return $days;
}

/**
 * Does a person work on this weekday?
 *
 * @param string $date
 * @param int    $mask Monday = bit 0
 * @return bool
 */
function ws_is_workday($date, $mask)
{
    $weekday = (int) date('N', strtotime($date . ' 12:00:00'));

    return (bool) ($mask & (1 << ($weekday - 1)));
}

/**
 * A moment moved by whole years, on the same day and at the same time; a
 * 29 February lands on the 28th in a year without one.
 *
 * @param int $time
 * @param int $years
 * @return int
 */
function ws_event_in_year($time, $years)
{
    $year = (int) date('Y', $time) + (int) $years;
    $month = (int) date('n', $time);
    $day = min((int) date('j', $time), (int) date('t', mktime(12, 0, 0, $month, 1, $year)));

    return mktime((int) date('G', $time), (int) date('i', $time), (int) date('s', $time), $month, $day, $year);
}

/**
 * The events that touch a range of days, and who each one is for.
 *
 * An item marked yearly (a holiday on the same day every year) is brought
 * into every later year of the range too, with the same id: opening it opens
 * the item itself.
 *
 * @param string $from
 * @param string $to
 * @return array[] with people (ids) filled in for scope = people
 */
function ws_events_between($from, $to)
{
    $start = strtotime($from . ' 00:00:00');
    $end = strtotime($to . ' 23:59:59');

    // A day read from a calendar and left out is not a day off anywhere.
    $counted = (function_exists('ws_holiday_skip_ready') && ws_holiday_skip_ready()) ? ' AND skipped = 0' : '';

    $rows = (array) db_items("SELECT * FROM ws_events
        WHERE starts_at <= '" . (int) $end . "' AND ends_at >= '" . (int) $start . "'" . $counted . "
        ORDER BY starts_at");

    if (function_exists('ws_workdays_ready') && ws_workdays_ready()) {
        $first_year = (int) date('Y', $start);
        $last_year = (int) date('Y', $end);

        foreach ((array) db_items("SELECT * FROM ws_events WHERE yearly = 1 AND starts_at <= '" . (int) $end . "'" . $counted) as $row) {
            $base_year = (int) date('Y', (int) $row['starts_at']);

            for ($year = max($first_year - 1, $base_year + 1); $year <= $last_year; $year++) {
                $copy = $row;
                $copy['starts_at'] = ws_event_in_year((int) $row['starts_at'], $year - $base_year);
                $copy['ends_at'] = ws_event_in_year((int) $row['ends_at'], $year - $base_year);

                if (($copy['starts_at'] <= $end) && ($copy['ends_at'] >= $start)) {
                    $rows[] = $copy;
                }
            }
        }

        usort($rows, function ($a, $b) {
            return ((int) $a['starts_at'] - (int) $b['starts_at']) ?: ((int) $a['id'] - (int) $b['id']);
        });
    }

    if (empty($rows)) {
        return array();
    }

    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
    }

    $people = array();

    foreach ((array) db_items("SELECT event_id, user_id FROM ws_event_people WHERE event_id IN (" . implode(',', $ids) . ")") as $row) {
        $people[(int) $row['event_id']][] = (int) $row['user_id'];
    }

    foreach ($rows as $index => $row) {
        $rows[$index]['people'] = $people[(int) $row['id']] ?? array();
    }

    return $rows;
}

/**
 * Is this event about this person?
 *
 * @param array $event
 * @param int   $user_id
 * @param int[] $departments the person's departments
 * @return bool
 */
function ws_event_applies($event, $user_id, $departments)
{
    if ($event['scope'] === 'company') {
        return true;
    }

    if ($event['scope'] === 'department') {
        return in_array((int) $event['department_id'], $departments, true);
    }

    return in_array((int) $user_id, $event['people'], true);
}

/**
 * Does a plan item belong in a calendar narrowed to a person and/or a
 * department? A person sees what applies to them (ws_event_applies()); a
 * department sees company items, its own items and items naming one of
 * its members. 0 is no filter. Pure.
 *
 * @param array $event               scope, department_id, people
 * @param int   $person_id
 * @param int[] $person_departments  the person's departments
 * @param int   $department_id
 * @param int[] $department_people   the department's members
 * @return bool
 */
function ws_event_in_view($event, $person_id, $person_departments, $department_id, $department_people)
{
    if (((int) $person_id > 0) && !ws_event_applies($event, (int) $person_id, array_map('intval', (array) $person_departments))) {
        return false;
    }

    if ((int) $department_id <= 0) {
        return true;
    }

    if ($event['scope'] === 'company') {
        return true;
    }

    if ($event['scope'] === 'department') {
        return (int) $event['department_id'] === (int) $department_id;
    }

    return (bool) array_intersect(array_map('intval', (array) $event['people']), array_map('intval', (array) $department_people));
}

/**
 * Minutes of an event that fall on one day, bounded by the working day.
 *
 * @param array  $event
 * @param string $date
 * @param int    $day_minutes
 * @return int
 */
function ws_event_minutes_on($event, $date, $day_minutes)
{
    $day_start = strtotime($date . ' 00:00:00');
    $day_end = strtotime($date . ' 00:00:00 +1 day');

    // An all-day item fills every day it touches, and only those.
    if ((int) $event['all_day'] === 1) {
        return (((int) $event['starts_at'] < $day_end) && ((int) $event['ends_at'] >= $day_start)) ? (int) $day_minutes : 0;
    }

    $from = max($day_start, (int) $event['starts_at']);
    $to = min($day_end, (int) $event['ends_at']);

    return ($to > $from) ? min($day_minutes, (int) round(($to - $from) / 60)) : 0;
}

/**
 * The hour a task is due on a day ("HH:MM"), '' on any other day and for a
 * task without an hour. Pure.
 *
 * @param array  $task a ws_tasks row
 * @param string $date Y-m-d
 * @return string
 */
function ws_task_due_hour($task, $date)
{
    $due = (string) ($task['due_date'] ?? '');

    return (($due !== '') && ($due === (string) $date)) ? substr((string) ($task['due_time'] ?? ''), 0, 5) : '';
}

/**
 * The window a task sits in: [start, due], the due day alone when there is no
 * start, the start day alone when there is no due date. Null when the task
 * has no date at all - it is not on the board.
 *
 * @param array $task start_date, due_date
 * @return array|null [start, end]
 */
function ws_task_window($task)
{
    $start = (string) ($task['start_date'] ?? '');
    $due = (string) ($task['due_date'] ?? '');

    $start = (($start === '') || ($start === '0000-00-00')) ? '' : $start;
    $due = (($due === '') || ($due === '0000-00-00')) ? '' : $due;

    if (($start === '') && ($due === '')) {
        return null;
    }

    if ($due === '') {
        return array($start, $start);
    }

    if (($start === '') || ($start > $due)) {
        return array($due, $due);
    }

    return array($start, $due);
}

/**
 * The days a person is away or has a holiday, within a range: the days a
 * task's estimate is never spread over. Pure.
 *
 * @param array[] $events      ws_events_between() rows
 * @param int     $user_id
 * @param int[]   $departments the person's departments
 * @param string  $from
 * @param string  $to
 * @return array date => true
 */
function ws_plan_off_days($events, $user_id, $departments, $from, $to)
{
    $off = array();

    foreach ((array) $events as $event) {
        if (!in_array((string) $event['kind'], array('leave', 'holiday'), true) || !ws_event_applies($event, $user_id, $departments)) {
            continue;
        }

        $first = max((string) $from, date('Y-m-d', (int) $event['starts_at']));
        $last = min((string) $to, date('Y-m-d', (int) $event['ends_at']));

        if ($first > $last) {
            continue;
        }

        foreach (ws_days($first, $last) as $date) {
            if (ws_event_minutes_on($event, $date, 1) > 0) {
                $off[$date] = true;
            }
        }
    }

    ksort($off);

    return $off;
}

/**
 * The days a task's estimate is spread over: the working days of its whole
 * window that are not off, or its due day alone when there is none - the
 * work still has to be done by then, so it lands there rather than
 * disappearing. Pure.
 *
 * @param array $window [start, end] of ws_task_window()
 * @param int   $mask   the person's working weekdays, Monday = bit 0
 * @param array $off    date => true, ws_plan_off_days()
 * @return string[]
 */
function ws_task_spread($window, $mask, $off)
{
    $days = array();

    foreach (ws_days($window[0], $window[1]) as $date) {
        if (ws_is_workday($date, $mask) && empty($off[$date])) {
            $days[] = $date;
        }
    }

    return empty($days) ? array($window[1]) : $days;
}

/**
 * The plan for a set of people over a range of days.
 *
 * For each person and day: the minutes planned (tasks and timed events), the
 * capacity, whether it is a working day, whether they are on leave, and the
 * tasks and events that make up the day.
 *
 * @param int[]  $user_ids
 * @param string $from
 * @param string $to
 * @param array  $extra   a task that does not exist yet (or a changed one), as
 *                        [task row, int[] people], to see what it would do
 * @param int    $exclude_task_id leave this task out (it is being changed)
 * @param bool   $upcoming also the coming copies of repeating tasks, which
 *                         weigh on the days they will run (the planning board)
 * @param array|null $agent_rule ws_tasks_agent_rule(): the planning board
 *                         leaves agent channels' tasks out; null weighs all
 * @return array user id => [days => [date => cell], unscheduled => int]
 */
function ws_plan_grid($user_ids, $from, $to, $extra = null, $exclude_task_id = 0, $upcoming = false, $agent_rule = null)
{
    $user_ids = array_values(array_unique(array_map('intval', (array) $user_ids)));
    $days = ws_days($from, $to);
    $grid = array();

    if (empty($user_ids) || empty($days)) {
        return $grid;
    }

    $events = ws_events_between($from, $to);
    $departments = array();

    foreach ((array) db_items("SELECT user_id, department_id FROM ws_department_members
        WHERE user_id IN (" . implode(',', $user_ids) . ")") as $row) {
        $departments[(int) $row['user_id']][] = (int) $row['department_id'];
    }

    $agent_sql = ws_tasks_agent_sql($agent_rule);

    // Open tasks of these people whose window touches the range: a task that
    // started before the range and is due inside it still weighs on the days
    // in view.
    $rows = (array) db_items("SELECT t.*, a.user_id AS assignee_id
        FROM ws_tasks t
        INNER JOIN ws_task_assignees a ON a.task_id = t.id
        WHERE a.user_id IN (" . implode(',', $user_ids) . ")
        AND t.status IN ('todo', 'doing', 'waiting') AND " . ws_task_live_sql('t') . "
        AND t.id <> '" . (int) $exclude_task_id . "'
        AND (t.due_date IS NOT NULL OR t.start_date IS NOT NULL)
        AND COALESCE(t.start_date, t.due_date) <= '" . e($to) . "'
        AND COALESCE(t.due_date, t.start_date) >= '" . e($from) . "'"
        . (($agent_sql !== '') ? ' AND ' . $agent_sql : ''));

    $tasks_by_person = array();

    foreach ($rows as $row) {
        $tasks_by_person[(int) $row['assignee_id']][] = $row;
    }

    // The newest copies of running series: dragging one of them on the board
    // may take the copies after it along (ws_recurrence_moved()).
    $newest = array();

    if ($upcoming && function_exists('ws_recurrence_ready') && ws_recurrence_ready()) {
        $series_ids = array();

        foreach ($rows as $row) {
            if ((int) ($row['recurrence_id'] ?? 0) > 0) {
                $series_ids[(int) $row['recurrence_id']] = true;
            }
        }

        if (!empty($series_ids)) {
            foreach ((array) db_items("SELECT last_task_id FROM ws_task_recurrences
                WHERE status = 'active' AND id IN (" . implode(',', array_keys($series_ids)) . ")") as $series) {
                $newest[(int) $series['last_task_id']] = true;
            }
        }
    }

    // A coming copy runs like the task it repeats: from its start to its due
    // date, with the same estimate. While the newest copy is overdue it waits
    // for that copy, and says so.
    if ($upcoming && function_exists('ws_recurrence_projections')) {
        foreach (ws_recurrence_projections($from, $to) as $item) {
            if (!ws_tasks_agent_keeps($agent_rule, (int) ($item['task']['channel_id'] ?? 0))) {
                continue;
            }

            foreach (array_intersect($item['people'], $user_ids) as $user_id) {
                foreach ($item['copies'] as $copy) {
                    $tasks_by_person[(int) $user_id][] = array(
                        'start_date'  => ($copy['start'] !== $copy['due']) ? $copy['start'] : null,
                        'due_date'    => $copy['due'],
                        'status'      => 'todo',
                        'assignee_id' => (int) $user_id,
                        '_upcoming'   => true,
                        '_repeat'     => ws_recurrence_label($item['series']),
                        '_moved'      => !empty($copy['moved']) ? $copy['date'] : '',
                        '_waits'      => !empty($item['late']) ? ws_task_number($item['task']['id']) : '',
                    ) + $item['task'];
                }
            }
        }
    }

    if (is_array($extra) && isset($extra[0])) {
        foreach ((array) $extra[1] as $user_id) {
            $tasks_by_person[(int) $user_id][] = $extra[0] + array('assignee_id' => (int) $user_id, '_new' => true);
        }
    }

    $unscheduled = array();

    foreach ((array) db_items("SELECT a.user_id, COUNT(*) AS n
        FROM ws_tasks t INNER JOIN ws_task_assignees a ON a.task_id = t.id
        WHERE a.user_id IN (" . implode(',', $user_ids) . ")
        AND t.status IN ('todo', 'doing', 'waiting') AND " . ws_task_live_sql('t') . "
        AND t.due_date IS NULL AND t.start_date IS NULL"
        . (($agent_sql !== '') ? ' AND ' . $agent_sql : '') . "
        GROUP BY a.user_id") as $row) {
        $unscheduled[(int) $row['user_id']] = (int) $row['n'];
    }

    // Leave and holidays over every task's whole window, which may reach
    // past the days in view.
    $span_from = $from;
    $span_to = $to;

    foreach ($tasks_by_person as $person_tasks) {
        foreach ($person_tasks as $task) {
            $window = ws_task_window($task);

            if ($window !== null) {
                $span_from = min($span_from, $window[0]);
                $span_to = max($span_to, $window[1]);
            }
        }
    }

    $span_events = (($span_from !== $from) || ($span_to !== $to)) ? ws_events_between($span_from, $span_to) : $events;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');

    foreach ($user_ids as $user_id) {
        $capacity = ws_capacity($user_id);
        $person_departments = $departments[$user_id] ?? array();
        $off = ws_plan_off_days($span_events, $user_id, $person_departments, $span_from, $span_to);
        $cells = array();

        foreach ($days as $date) {
            $cells[$date] = array(
                'date'     => $date,
                'workday'  => ws_is_workday($date, $capacity['workdays']),
                'holiday'  => false,
                'leave'    => false,
                'capacity' => 0,
                'minutes'  => 0,
                'tasks'    => array(),
                'events'   => array(),
            );
        }

        foreach ($events as $event) {
            if (!ws_event_applies($event, $user_id, $person_departments)) {
                continue;
            }

            foreach ($days as $date) {
                $minutes = ws_event_minutes_on($event, $date, $capacity['day_minutes']);

                if ($minutes <= 0) {
                    continue;
                }

                if ($event['kind'] === 'holiday') {
                    $cells[$date]['holiday'] = true;
                } elseif ($event['kind'] === 'leave') {
                    $cells[$date]['leave'] = true;
                } else {
                    $cells[$date]['minutes'] += $minutes;
                }

                $placed = ws_calendar_event_days($event, strtotime($date . ' 00:00:00'));

                // The hour stands on the first day only: on the later days
                // it would be the day's midnight.
                $cells[$date]['events'][] = array(
                    'id'    => (int) $event['id'],
                    'kind'  => (string) $event['kind'],
                    'title' => (string) $event['title'],
                    'time'  => (((int) $event['all_day'] === 1) || $placed['continues']) ? '' : date('H:i', (int) $event['starts_at']),
                    'minutes' => $minutes,
                    'meeting_url' => (string) ($event['meeting_url'] ?? ''),
                );
            }
        }

        foreach ($cells as $date => $cell) {
            $available = $cell['workday'] && !$cell['holiday'] && !$cell['leave'];
            $cells[$date]['capacity'] = $available ? $capacity['day_minutes'] : 0;
        }

        foreach ($tasks_by_person[$user_id] ?? array() as $task) {
            $window = ws_task_window($task);

            if ($window === null) {
                continue;
            }

            // The working days of the task's whole window, not only the ones
            // in view: a two-week task seen through one week is half on it,
            // and leave or a holiday next week still takes its day out.
            $window_days = ws_task_spread($window, $capacity['workdays'], $off);

            $total = ((int) $task['estimate_minutes'] > 0) ? (int) $task['estimate_minutes'] : (int) WS_DEFAULT_TASK_MINUTES;
            $share = (int) ceil($total / count($window_days));

            foreach ($window_days as $date) {
                if (!isset($cells[$date])) {
                    continue;
                }

                $cells[$date]['minutes'] += $share;
                $cells[$date]['tasks'][] = array(
                    'id'       => (int) ($task['id'] ?? 0),
                    'title'    => (string) $task['title'],
                    'time'     => ws_task_due_hour($task, $date),
                    'minutes'  => $share,
                    'status'   => (string) ($task['status'] ?? 'todo'),
                    'priority' => (string) ($task['priority'] ?? 'normal'),
                    'due'      => ($date === $window[1]),
                    'new'      => !empty($task['_new']),
                    'estimated' => ((int) $task['estimate_minutes'] > 0),
                    'due_date' => (string) ($task['due_date'] ?? ''),
                    'progress' => empty($task['_upcoming']) ? ws_task_progress($task) : null,
                    'upcoming' => !empty($task['_upcoming']),
                    'repeat'   => (string) ($task['_repeat'] ?? ''),
                    'moved_from' => (string) ($task['_moved'] ?? ''),
                    'waits_for' => (string) ($task['_waits'] ?? ''),
                    'series_latest' => empty($task['_upcoming']) && isset($newest[(int) ($task['id'] ?? 0)]),
                    // "Made by <application>" for a task an application created.
                    'made_by'  => ((int) ($task['app_id'] ?? 0) > 0) ? ws_task_app_label(ws_task_app_present((int) $task['app_id'], ws_task_app_names(array((int) $task['app_id'])))) : '',
                );
            }
        }

        foreach ($cells as $date => $cell) {
            $cells[$date]['load'] = ($cell['capacity'] > 0)
                ? (int) round(($cell['minutes'] * 100) / $cell['capacity'])
                : (($cell['minutes'] > 0) ? 999 : 0);
        }

        $grid[$user_id] = array('days' => $cells, 'unscheduled' => $unscheduled[$user_id] ?? 0);
    }

    return $grid;
}

/**
 * The tasks of a plan day as a reader may be told them: one they may not see
 * keeps its place and its share of the day, so the load stays explained, and
 * tells nothing else. Pure.
 *
 * @param array[] $tasks a cell's tasks
 * @param array   $seen  task id => true, the tasks the reader may see
 * @return array[]
 */
function ws_plan_tasks_told($tasks, $seen)
{
    foreach ($tasks as $index => $task) {
        if (!empty($seen[(int) $task['id']])) {
            continue;
        }

        $tasks[$index] = array(
            'title'         => lang('A task you cannot see'),
            'time'          => '',
            'status'        => 'todo',
            'priority'      => 'normal',
            'estimated'     => true,
            'progress'      => null,
            'repeat'        => '',
            'moved_from'    => '',
            'waits_for'     => '',
            'series_latest' => false,
            'made_by'       => '',
            'unseen'        => true,
        ) + $task;
    }

    return $tasks;
}

/**
 * ws_plan_grid() as a reader may be told it: a board holder or a lead sees
 * how full their people's days are, not the name of a task in a private
 * channel they are not in (ws_can_see_task()).
 *
 * @param array $viewer
 * @param array $grid ws_plan_grid()
 * @return array the grid
 */
function ws_plan_grid_told($viewer, $grid)
{
    $ids = array();

    foreach ($grid as $row) {
        foreach ($row['days'] as $cell) {
            foreach ($cell['tasks'] as $task) {
                $ids[(int) $task['id']] = (int) $task['id'];
            }
        }
    }

    if (empty($ids)) {
        return $grid;
    }

    $people = ws_task_assignees_map(array_values($ids));
    $seen = array();
    // A task neither made by nor given to the reader is decided by its
    // channel and its department alone, so each pair is asked once.
    $places = array();

    foreach ((array) db_items("SELECT id, creator_id, channel_id, department_id FROM ws_tasks WHERE id IN (" . implode(',', $ids) . ") AND " . ws_task_live_sql()) as $task) {
        $on_it = $people[(int) $task['id']] ?? array();
        $place = (((int) $task['creator_id'] === (int) $viewer['id']) || in_array((int) $viewer['id'], $on_it, true))
            ? 'own' : (int) $task['channel_id'] . '-' . (int) $task['department_id'];

        if (!isset($places[$place])) {
            $places[$place] = ws_can_see_task($viewer, $task, $on_it);
        }

        if ($places[$place]) {
            $seen[(int) $task['id']] = true;
        }
    }

    foreach ($grid as $user_id => $row) {
        foreach ($row['days'] as $date => $cell) {
            $grid[$user_id]['days'][$date]['tasks'] = ws_plan_tasks_told($cell['tasks'], $seen);
        }
    }

    return $grid;
}

/**
 * How a day of the plan grid reads: away, holiday, off (work falls on a day
 * with no working hours, whose load is the internal 999 marker, never shown
 * as a percentage), over (above 100%), full (80% or more) or ok.
 *
 * @param array $cell a cell of ws_plan_grid()
 * @return string
 */
function ws_plan_day_state($cell)
{
    if (!empty($cell['leave'])) {
        return 'away';
    }

    if (!empty($cell['holiday'])) {
        return 'holiday';
    }

    if (((int) ($cell['capacity'] ?? 0) <= 0) && ((int) ($cell['minutes'] ?? 0) > 0)) {
        return 'off';
    }

    $load = (int) ($cell['load'] ?? 0);

    return ($load > 100) ? 'over' : (($load >= 80) ? 'full' : 'ok');
}

/**
 * What a day of the window means for a new assignment: 'leave' (the person
 * is away: a hard stop), 'off' (the work lands on a day with no working
 * hours), 'over' (above 100%) or '' (nothing to say). A holiday is not a
 * working day, like a weekend: the work is spread past it, and only when the
 * new work still lands on it is it told, as a day off. Pure.
 *
 * @param array $cell a cell of ws_plan_grid() with the new work in it
 * @return string
 */
function ws_assignment_day_verdict($cell)
{
    $state = ws_plan_day_state($cell);

    if ($state === 'away') {
        return 'leave';
    }

    if ($state === 'holiday') {
        foreach ((array) ($cell['tasks'] ?? array()) as $item) {
            if (!empty($item['new'])) {
                return 'off';
            }
        }

        return '';
    }

    return (($state === 'off') || ($state === 'over')) ? $state : '';
}

/**
 * The people offered as somebody lighter: team members of the pool other
 * than the assignees, each one the viewer may give work to. Somebody the
 * viewer may not assign is left out alone, never the whole list. Pure.
 *
 * @param int[]    $pool
 * @param int[]    $user_ids the assignees
 * @param int[]    $team_ids ws_team_ids()
 * @param callable $can      user id => may the viewer assign to them
 * @return int[]
 */
function ws_assignment_pool($pool, $user_ids, $team_ids, $can)
{
    $out = array();

    foreach (array_unique(array_map('intval', (array) $pool)) as $user_id) {
        if (in_array($user_id, array_map('intval', (array) $team_ids), true)
            && !in_array($user_id, array_map('intval', (array) $user_ids), true)
            && $can($user_id)) {
            $out[] = $user_id;
        }
    }

    return $out;
}

/**
 * Whose days a change of a task is checked against: everybody on it when it
 * is new, was closed, or its dates, estimate or department change; otherwise
 * only the people the change brings on. Somebody already on it whose leave
 * was planned later stops no change of its words, and handing part of it to
 * a colleague is not refused for the one who stays on it. Pure.
 *
 * @param array|null $current the stored task, null for a new one
 * @param int[]      $before  the people on it now
 * @param array      $task    the task as it would be
 * @param int[]      $after   the people on it then
 * @return int[]
 */
function ws_assignment_told($current, $before, $task, $after)
{
    $after = array_values(array_map('intval', (array) $after));

    if (!is_array($current) || !ws_task_is_open((string) $current['status'])) {
        return $after;
    }

    foreach (array('start_date', 'due_date') as $field) {
        if (ws_task_date_value($current[$field] ?? null) !== ws_task_date_value($task[$field] ?? null)) {
            return $after;
        }
    }

    foreach (array('estimate_minutes', 'department_id') as $field) {
        if ((int) ($current[$field] ?? 0) !== (int) ($task[$field] ?? 0)) {
            return $after;
        }
    }

    return array_values(array_diff($after, array_map('intval', (array) $before)));
}

/**
 * Days as ranges: those that follow one another make one. Pure.
 *
 * @param string[] $dates Y-m-d
 * @return array[] [first day, last day], oldest first
 */
function ws_day_ranges($dates)
{
    $dates = array_values(array_unique(array_map('strval', (array) $dates)));
    $ranges = array();

    sort($dates);

    foreach ($dates as $date) {
        $last = count($ranges) - 1;

        // Counted on UTC's clock, where no day is shorter than another.
        if (($last >= 0) && (gmdate('Y-m-d', strtotime($ranges[$last][1] . ' UTC') + 86400) === $date)) {
            $ranges[$last][1] = $date;
        } else {
            $ranges[] = array($date, $date);
        }
    }

    return $ranges;
}

/**
 * A range of days in the site's date order: "Wed 12/23 – Tue 01/12", or the
 * day alone. Both days carry their year when one of them is of another year
 * than this one.
 *
 * @param string   $first Y-m-d
 * @param string   $last  Y-m-d
 * @param int|null $now   null for this moment
 * @return string
 */
function ws_day_range_label($first, $last, $now = null)
{
    $this_year = date('Y', ($now === null) ? time() : (int) $now);
    $year = (substr((string) $first, 0, 4) !== $this_year) || (substr((string) $last, 0, 4) !== $this_year);

    return ws_day_label($first, $year) . (((string) $first !== (string) $last) ? ' – ' . ws_day_label($last, $year) : '');
}

/**
 * Days as a sentence says them: a range for days in a row, a comma between
 * those apart.
 *
 * @param string[] $dates Y-m-d
 * @return string
 */
function ws_days_told($dates)
{
    return implode(', ', array_map(function ($range) {
        return ws_day_range_label($range[0], $range[1]);
    }, ws_day_ranges($dates)));
}

/**
 * Days with how full each would be: a range names the lowest and the highest
 * load of its days, once when they are the same.
 *
 * @param array $loads Y-m-d => percent
 * @return string
 */
function ws_day_loads_told($loads)
{
    $told = array();

    foreach (ws_day_ranges(array_keys((array) $loads)) as $range) {
        $within = array_filter((array) $loads, function ($date) use ($range) {
            return ($date >= $range[0]) && ($date <= $range[1]);
        }, ARRAY_FILTER_USE_KEY);
        $low = min($within);
        $high = max($within);

        $told[] = ws_day_range_label($range[0], $range[1]) . ' ' . (($low === $high)
            ? lang(array('string' => '{var:1}%', 'vars' => $low))
            : lang(array('string' => '{var:1}–{var:2}%', 'vars' => array($low, $high))));
    }

    return implode(', ', $told);
}

/**
 * What handing a piece of work to these people would do to their days. For a
 * task that exists, only what the change itself brings (ws_assignment_told()).
 *
 * @param array $viewer
 * @param array $task        the task as it would be: title, start_date, due_date,
 *                           estimate_minutes, department_id (id when it exists)
 * @param int[] $user_ids
 * @return array hard (bool), items (warnings), suggestions (lighter people)
 */
function ws_assignment_check($viewer, $task, $user_ids)
{
    $user_ids = array_values(array_unique(array_filter(array_map('intval', (array) $user_ids))));
    $out = array('hard' => false, 'items' => array(), 'suggestions' => array());
    $window = ws_task_window($task);
    $department_id = (int) ($task['department_id'] ?? 0);

    if (empty($user_ids)) {
        return $out;
    }

    $told = $user_ids;

    if ((int) ($task['id'] ?? 0) > 0) {
        $told = ws_assignment_told(ws_task((int) $task['id']), ws_task_assignee_ids((int) $task['id']), $task, $user_ids);

        if (empty($told)) {
            return $out;
        }
    }

    $names = ws_people($user_ids);

    if ($department_id > 0) {
        $department = ws_department($department_id);
        $members = ws_department_member_ids($department_id);

        foreach ($told as $user_id) {
            if (!in_array($user_id, $members, true)) {
                $out['items'][] = array(
                    'user_id' => $user_id,
                    'type'    => 'department',
                    'level'   => 'info',
                    'message' => lang(array('string' => '{var:1} is not in the {var:2} department.', 'vars' => array($names[$user_id]['name'] ?? '', $department['name'] ?? ''))),
                );
            }
        }
    }

    if ($window === null) {
        return $out;
    }

    $grid = ws_plan_grid($user_ids, $window[0], $window[1],
        array($task + array('status' => 'todo', 'priority' => 'normal'), $user_ids),
        (int) ($task['id'] ?? 0));

    $today = date('Y-m-d');

    if ($window[1] < $today) {
        $out['items'][] = array(
            'user_id' => 0,
            'type'    => 'past',
            'level'   => 'info',
            'message' => lang('The due date has already passed.'),
        );
    }

    foreach ($told as $user_id) {
        $name = $names[$user_id]['name'] ?? '';
        $over = array();
        $leave = array();
        $off = array();
        $free = 0;

        foreach ($grid[$user_id]['days'] ?? array() as $date => $cell) {
            $verdict = ws_assignment_day_verdict($cell);

            if ($verdict === 'leave') {
                $leave[] = $date;
                continue;
            }

            if ($verdict === 'off') {
                $off[] = $date;
            } elseif ($verdict === 'over') {
                $over[$date] = (int) $cell['load'];
            }

            $free += max(0, $cell['capacity'] - $cell['minutes']);
        }

        if (!empty($leave)) {
            $out['hard'] = true;
            $out['items'][] = array(
                'user_id' => $user_id,
                'type'    => 'leave',
                'level'   => 'hard',
                'message' => lang(array('string' => '{var:1} is away on {var:2}.', 'vars' => array($name, ws_days_told($leave)))),
            );
        }

        if (!empty($off)) {
            $out['items'][] = array(
                'user_id' => $user_id,
                'type'    => 'day_off',
                'level'   => 'warning',
                'message' => lang(array('string' => 'Not a working day for {var:1}: {var:2}.', 'vars' => array($name, ws_days_told($off)))),
            );
        }

        if (!empty($over)) {
            $out['items'][] = array(
                'user_id' => $user_id,
                'type'    => 'capacity',
                'level'   => 'warning',
                'message' => lang(array('string' => '{var:1} would be over their day: {var:2}.', 'vars' => array($name, ws_day_loads_told($over)))),
            );
        }
    }

    // Somebody lighter, for the button beside the warning: the people who
    // share the task's department - or the assignees' own departments - with
    // the most free time across the window.
    if (!empty($out['items'])) {
        $pool = ($department_id > 0) ? ws_department_member_ids($department_id) : array();

        if (empty($pool)) {
            foreach ($user_ids as $user_id) {
                foreach (ws_user_department_ids($user_id) as $id) {
                    $pool = array_merge($pool, ws_department_member_ids($id));
                }
            }
        }

        $pool = ws_assignment_pool($pool, $user_ids, ws_team_ids(), function ($user_id) use ($viewer) {
            return ws_can_assign_to($viewer, array($user_id));
        });

        if (!empty($pool)) {
            $candidates = ws_plan_grid($pool, $window[0], $window[1]);
            $ranked = array();

            foreach ($candidates as $user_id => $row) {
                $capacity = 0;
                $minutes = 0;
                $blocked = false;

                foreach ($row['days'] as $cell) {
                    $capacity += $cell['capacity'];
                    $minutes += $cell['minutes'];
                    $blocked = $blocked || $cell['leave'];
                }

                if (!$blocked && ($capacity > 0)) {
                    $ranked[$user_id] = (int) round(($minutes * 100) / $capacity);
                }
            }

            asort($ranked);

            $people = ws_people(array_keys($ranked));

            foreach (array_slice($ranked, 0, 3, true) as $user_id => $load) {
                $out['suggestions'][] = array(
                    'user_id' => (int) $user_id,
                    'name'    => $people[$user_id]['name'] ?? '',
                    'load'    => (int) $load,
                    'label'   => lang(array('string' => '{var:1} ({var:2}% busy)', 'vars' => array($people[$user_id]['name'] ?? '', (int) $load))),
                );
            }
        }
    }

    return $out;
}

/**
 * ws_assignment_check() of a task that is open, with whether the person may
 * hand it over all the same (may_override) and, when somebody on it is away
 * and they may not, why not (refusal). A task is handed to somebody who is
 * away only by a lead of its department or somebody with the team board,
 * however it is moved: every place that writes a task's people or days asks
 * here. The department is the one the task has after the change.
 *
 * @param array $viewer
 * @param array $task     the task as it would be, as ws_assignment_check()
 *                        takes it, and its status (none = open)
 * @param int[] $user_ids
 * @return array hard, items, suggestions, may_override, refusal ('' for none)
 */
function ws_task_handover($viewer, $task, $user_ids)
{
    $check = ws_task_is_open((string) ($task['status'] ?? 'todo'))
        ? ws_assignment_check($viewer, $task, $user_ids)
        : array('hard' => false, 'items' => array(), 'suggestions' => array());
    $check['may_override'] = ws_may_override($viewer, (int) ($task['department_id'] ?? 0));
    $check['refusal'] = ($check['hard'] && !$check['may_override'])
        ? lang('Somebody on this task is away then. Only a lead or somebody with the team board can hand it over anyway.')
        : '';

    return $check;
}

/**
 * Why a person may not hand a task over so, '' when they may.
 *
 * @param array $viewer
 * @param array $task     as ws_task_handover() takes it
 * @param int[] $user_ids
 * @return string
 */
function ws_task_handover_refusal($viewer, $task, $user_ids)
{
    return ws_task_handover($viewer, $task, $user_ids)['refusal'];
}

/**
 * Who is away and when, as the sentences of a check that says so: what the
 * API answers a write with until it is sent again with force. Pure.
 *
 * @param array $check ws_task_handover()
 * @return string '' when nobody on the task is away
 */
function ws_task_handover_away($check)
{
    $messages = array();

    foreach ((array) ($check['items'] ?? array()) as $item) {
        if ((string) $item['level'] === 'hard') {
            $messages[] = (string) $item['message'];
        }
    }

    return implode(' ', $messages);
}

/**
 * The open tasks whose work falls on a day somebody on them is away, from
 * today on, as the plan's list of clashes counts them (ws_plan_grid()): the
 * work is spread past a leave while a working day of the task is left, and
 * lands on its due day when none is. Pure.
 *
 * @param array[] $rows        task_id, user_id, start_date, due_date: a row
 *                             for each person on a task
 * @param array[] $events      ws_events_between() over the tasks' days
 * @param array   $departments user id => department ids
 * @param array   $workdays    user id => working weekdays, Monday = bit 0
 * @param string  $today       Y-m-d
 * @return array count (tasks), from (the first such day, '' for none),
 *               user_ids (the people away)
 */
function ws_tasks_away_count($rows, $events, $departments, $workdays, $today)
{
    $leaves = array_filter((array) $events, function ($event) {
        return ((string) $event['kind'] === 'leave');
    });
    $windows = array();
    $first = '';
    $last = '';

    foreach ((array) $rows as $row) {
        $window = ws_task_window($row);

        if (($window === null) || ($window[1] < (string) $today)) {
            continue;
        }

        $windows[(int) $row['user_id']][] = array((int) $row['task_id'], $window);
        $first = ($first === '') ? $window[0] : min($first, $window[0]);
        $last = max($last, $window[1]);
    }

    $tasks = array();
    $people = array();
    $from = '';

    foreach ($windows as $user_id => $items) {
        $own = $departments[$user_id] ?? array();
        $away = ws_plan_off_days($leaves, $user_id, $own, $first, $last);

        if (empty($away)) {
            continue;
        }

        $off = ws_plan_off_days($events, $user_id, $own, $first, $last);

        foreach ($items as $item) {
            list($task_id, $window) = $item;

            // Only the due day can take work on a day off, so most tasks
            // are settled without walking their days.
            if (empty($away[$window[1]]) || !in_array($window[1], ws_task_spread($window, (int) ($workdays[$user_id] ?? WS_WORKDAYS), $off), true)) {
                continue;
            }

            $tasks[$task_id] = true;
            $people[$user_id] = $user_id;
            $from = ($from === '') ? $window[1] : min($from, $window[1]);
        }
    }

    return array('count' => count($tasks), 'from' => $from, 'user_ids' => array_values($people));
}

/**
 * How many of the tasks just made in a channel fall on days their person is
 * away, for what makes many at once and asks nobody (a template applied, a
 * board imported), in one read of the tasks and one of the plan.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param int[]|null $task_ids null for every task of the channel
 * @return array count, text (the sentence, '' for none), url (the plan's list
 *               of clashes from the first such day, from the root of the site;
 *               '' for none, or where the person's own plan does not show
 *               everybody concerned)
 */
function ws_tasks_away_told($viewer, $channel, $task_ids = null)
{
    $none = array('count' => 0, 'text' => '', 'url' => '');
    $task_ids = ($task_ids === null) ? null : array_filter(array_map('intval', (array) $task_ids));

    if ($task_ids === array()) {
        return $none;
    }

    $today = date('Y-m-d');
    $rows = (array) db_items("SELECT t.id AS task_id, a.user_id, t.start_date, t.due_date
        FROM ws_tasks t INNER JOIN ws_task_assignees a ON a.task_id = t.id
        WHERE t.channel_id = '" . (int) $channel['id'] . "'
        AND t.status IN ('todo', 'doing', 'waiting') AND " . ws_task_live_sql('t') . "
        AND COALESCE(t.due_date, t.start_date) >= '" . e($today) . "'"
        . (($task_ids === null) ? '' : ' AND t.id IN (' . implode(',', $task_ids) . ')'));

    $workdays = array();
    $first = $today;
    $last = $today;

    foreach ($rows as $row) {
        $window = ws_task_window($row);
        $first = min($first, $window[0]);
        $last = max($last, $window[1]);
        $workdays[(int) $row['user_id']] = 0;
    }

    if (empty($workdays)) {
        return $none;
    }

    $departments = array();

    foreach ((array) db_items("SELECT user_id, department_id FROM ws_department_members
        WHERE user_id IN (" . implode(',', array_keys($workdays)) . ")") as $row) {
        $departments[(int) $row['user_id']][] = (int) $row['department_id'];
    }

    foreach (array_keys($workdays) as $user_id) {
        $workdays[$user_id] = (int) ws_capacity($user_id)['workdays'];
    }

    $found = ws_tasks_away_count($rows, ws_events_between($first, $last), $departments, $workdays, $today);

    if ($found['count'] === 0) {
        return $none;
    }

    $scope = ws_board_scope($viewer);
    $seen = ($scope === true) || !array_diff($found['user_ids'], array_map('intval', $scope));

    return array(
        'count' => $found['count'],
        'text'  => lang(array('string' => 'New tasks that fall on days their person is away: {var:1}.', 'vars' => $found['count'])),
        // The board leaves an agent channel's tasks out unless asked.
        'url'   => $seen ? PATH . SOFTWARE_DIRECTORY . '/workspace_board.php?from=' . $found['from'] . '&clashes=1' . (ws_agent_channel_is($channel) ? '&agents=1' : '') : '',
    );
}

/**
 * How a day of the plan grid reads in the conflicts list: 'leave' when there
 * is work on it - a task, or a meeting's or visit's hours - while the person
 * is away or it is a holiday; 'capacity' when it is above 100%; '' else.
 * Pure.
 *
 * @param array $cell a cell of ws_plan_grid()
 * @return string
 */
function ws_conflict_type($cell)
{
    if (!empty($cell['leave']) || !empty($cell['holiday'])) {
        return (!empty($cell['tasks']) || ((int) ($cell['minutes'] ?? 0) > 0)) ? 'leave' : '';
    }

    return ((int) ($cell['load'] ?? 0) > 100) ? 'capacity' : '';
}

/**
 * The order of the conflicts list: by day, then by the person's name in the
 * current language's order. Pure.
 *
 * @param array $a a row of ws_conflicts()
 * @param array $b
 * @return int
 */
function ws_conflict_order($a, $b)
{
    return strcmp($a['date'], $b['date']) ?: pg_geo_label_compare($a['name'], $b['name']);
}

/**
 * The plan items a line of the conflicts list names: what the person is to
 * do that day, without the leave or holiday the line's type already tells.
 * The hour is '' for a whole day and for an item begun on an earlier day.
 * Pure.
 *
 * @param array $cell a cell of ws_plan_grid()
 * @return array[] title, time ("HH:MM" or '')
 */
function ws_conflict_events($cell)
{
    $out = array();

    foreach ($cell['events'] as $event) {
        if (!in_array($event['kind'], array('leave', 'holiday'), true)) {
            $out[] = array('title' => $event['title'], 'time' => $event['time']);
        }
    }

    return $out;
}

/**
 * Everyone who is over their day, or has work while away, in a range - the
 * list a lead reads on Monday morning.
 *
 * @param array  $viewer
 * @param string $from
 * @param string $to
 * @param string|null $agent_channels which tasks weigh, as in ws_board()
 * @return array[]
 */
function ws_conflicts($viewer, $from, $to, $agent_channels = null)
{
    $agent_rule = ($agent_channels === null) ? null : ws_tasks_agent_rule(ws_tasks_agent_channels(), $agent_channels);
    $scope = ws_board_scope($viewer);
    $user_ids = ($scope === true) ? ws_team_ids() : $scope;
    $grid = ws_plan_grid_told($viewer, ws_plan_grid($user_ids, $from, $to, null, 0, false, $agent_rule));
    $people = ws_people($user_ids);
    $out = array();

    foreach ($grid as $user_id => $row) {
        foreach ($row['days'] as $date => $cell) {
            $type = ws_conflict_type($cell);

            if ($type === 'leave') {
                $out[] = array(
                    'user_id' => $user_id,
                    'name'    => $people[$user_id]['name'] ?? '',
                    'date'    => $date,
                    'day'     => ws_day_label_told($date),
                    'type'    => 'leave',
                    'load'    => $cell['load'],
                    'events'  => ws_conflict_events($cell),
                    'tasks'   => $cell['tasks'],
                );
            } elseif ($type === 'capacity') {
                $out[] = array(
                    'user_id' => $user_id,
                    'name'    => $people[$user_id]['name'] ?? '',
                    'date'    => $date,
                    'day'     => ws_day_label_told($date),
                    'type'    => 'capacity',
                    'load'    => $cell['load'],
                    'day_off' => (ws_plan_day_state($cell) === 'off'),
                    'events'  => ws_conflict_events($cell),
                    'tasks'   => $cell['tasks'],
                );
            }
        }
    }

    usort($out, 'ws_conflict_order');

    return $out;
}

/**
 * Whether the person may write this plan item: the checks of
 * ws_event_save(), made on their own so that the API's dry run meets the
 * same refusals.
 *
 * @param array $viewer
 * @param array $data see ws_event_save()
 * @return array ok, error, field, event_id, item (the row as it would be
 *               written: kind, scope, department_id, people, title,
 *               starts_at, ends_at, all_day, meeting_url, contact_id,
 *               current)
 */
function ws_event_save_check($viewer, $data)
{
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'event_id' => 0, 'item' => array());
    };

    if (!$viewer['member']) {
        return $fail(lang('Access denied.'), '');
    }

    $kinds = array('meeting', 'visit', 'leave', 'holiday', 'other');
    $kind = in_array(($data['kind'] ?? ''), $kinds, true) ? $data['kind'] : 'meeting';
    $scope = in_array(($data['scope'] ?? ''), array('people', 'department', 'company'), true) ? $data['scope'] : 'people';

    // Holidays and company-wide items are the settings holder's to write; a
    // department's are its lead's too.
    if (($scope === 'company') && !$viewer['settings']) {
        return $fail(lang('Only somebody who manages the workspace settings can plan for the whole company.'), 'scope');
    }

    $department_id = (int) ($data['department_id'] ?? 0);

    // A department item that names no department applies to nobody.
    if (($scope === 'department') && (($department_id <= 0) || !ws_department($department_id))) {
        return $fail(lang('Choose the department.'), 'department_id');
    }

    if (($scope === 'department') && !$viewer['settings'] && !in_array($department_id, ws_lead_departments($viewer['id']), true)) {
        return $fail(lang('Only the department\'s lead can plan for the whole department.'), 'scope');
    }

    $people = array();

    if ($scope === 'people') {
        // Somebody who left the team stays on an item that names them until
        // the save takes them off: the item never passes to whoever saves it.
        $named = ((int) ($data['id'] ?? 0) > 0) ? ws_event_named_ids((int) $data['id']) : array();
        $team = ws_team_ids();

        $asked = ws_people_asked($data['people'] ?? array(), $named, $team);

        // Only people who left the team were named (a board still open, a
        // request with an old id): never written for the writer instead.
        if (empty($asked['people']) && !empty($asked['refused'])) {
            return $fail(lang('That person is not in the team.'), 'people');
        }

        foreach ($asked['people'] as $user_id) {
            $people[$user_id] = $user_id;
        }

        if (empty($people)) {
            $people[(int) $viewer['id']] = (int) $viewer['id'];
        }

        if (!ws_can_assign_to($viewer, array_values(array_intersect($people, $team)))) {
            return $fail(lang('You may only plan for yourself or for the people in the departments you lead.'), 'people');
        }
    }

    $title = mb_substr(trim((string) ($data['title'] ?? '')), 0, 255);

    if ($title === '') {
        $labels = ws_event_kinds();
        $title = $labels[$kind];
    }

    $start_day = ws_date_or_null($data['start'] ?? '');
    $end_day = ws_date_or_null(($data['end'] ?? '') !== '' ? $data['end'] : ($data['start'] ?? ''));

    if (!$start_day || !$end_day) {
        return $fail(lang('Write the date as day.month.year.'), 'start');
    }

    $all_day = !empty($data['all_day']) || in_array($kind, array('leave', 'holiday'), true);

    if ($all_day) {
        $starts_at = strtotime($start_day . ' 00:00:00');
        $ends_at = strtotime($end_day . ' 23:59:59');
    } else {
        $start_time = preg_match('/^[0-9]{1,2}:[0-9]{2}$/', (string) ($data['start_time'] ?? '')) ? $data['start_time'] : '09:00';
        $starts_at = strtotime($start_day . ' ' . $start_time . ':00');
        $ends_at = ws_event_ends_at($start_day, $end_day, $start_time, $data['end_time'] ?? '');
    }

    if (($starts_at === false) || ($ends_at === false) || ($ends_at <= $starts_at)) {
        return $fail(lang('The end has to come after the start.'), 'end');
    }

    // The video call (2026.4.10, 10.86): checked before anything is written.
    $meeting_url = null;

    if (array_key_exists('meeting_url', $data) && ws_meetings_ready()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');

        $meeting_url = ws_meeting_url_clean($data['meeting_url']);

        if ($meeting_url === false) {
            return $fail(lang('The meeting link is not a web address.'), 'meeting_url');
        }
    }

    $event_id = (int) ($data['id'] ?? 0);
    $current = null;

    if ($event_id > 0) {
        $current = db_item("SELECT * FROM ws_events WHERE id = '" . $event_id . "'");

        if (!is_array($current) || !ws_can_edit_event($viewer, $current)) {
            return $fail(ws_event_closed_reason(), '');
        }

        // The person a leave is about and their lead correct that leave; they
        // turn it into nothing else and give it to nobody else.
        if (ws_event_edit_right_of($viewer, $current) === 'leave') {
            $about = ws_event_named_ids($event_id);

            if (!ws_leave_kept($kind, $scope, $people, $about)) {
                return $fail(ws_leave_kept_reason(), ($kind !== 'leave') ? 'kind' : 'people');
            }
        }
    }

    // A leave that makes nobody away on one day more would stand beside the
    // first, and removing one would say the leave is gone.
    if (($kind === 'leave') && ($scope === 'people')) {
        $covered = ws_leave_covered_refusal(array_intersect($people, $team), $start_day, $end_day, $current);

        if ($covered !== '') {
            return $fail($covered, 'start');
        }
    }

    // The customer of a visit (2026.11.0, 11.0.118): only a contact the
    // person may open; one they may not is refused as one that is not there.
    $contact_id = 0;

    if (ws_event_contacts_ready()) {
        $asked = (int) ($data['contact_id'] ?? 0);
        $open = array();

        if (($asked > 0) && ($kind === 'visit') && ($asked !== (int) ($current['contact_id'] ?? 0))
            && db_value("SELECT id FROM contacts WHERE id = '" . $asked . "'")) {
            $open = ws_viewer_contacts_open($viewer, array($asked));
        }

        $picked = ws_event_contact_pick($kind, $data, $current, $open);

        if (!$picked['ok']) {
            return $fail(lang('That customer could not be found.'), 'contact_id');
        }

        $contact_id = $picked['contact_id'];
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'event_id' => $event_id, 'item' => array(
        'kind'          => $kind,
        'scope'         => $scope,
        'department_id' => $department_id,
        'people'        => $people,
        'title'         => $title,
        'starts_at'     => $starts_at,
        'ends_at'       => $ends_at,
        'all_day'       => $all_day,
        'meeting_url'   => $meeting_url,
        'contact_id'    => $contact_id,
        'current'       => $current,
    ));
}

/**
 * When a timed plan item ends. Without an end time it takes an hour, so a
 * start late in the evening ends on the next day; with a later end day named
 * it ends on that day, at the hour after the start's. An end at or before
 * the start on one day is the next day's (ws_plan_end_day()). Pure.
 *
 * @param string $start_day  Y-m-d
 * @param string $end_day    Y-m-d, the start day when none was named
 * @param string $start_time HH:MM
 * @param mixed  $end_time   HH:MM, anything else for none
 * @return int|false false when the start or the end is no time
 */
function ws_event_ends_at($start_day, $end_day, $start_time, $end_time)
{
    if (preg_match('/^[0-9]{1,2}:[0-9]{2}$/', (string) $end_time)) {
        return strtotime(ws_plan_end_day($start_day, $end_day, $start_time, (string) $end_time) . ' ' . $end_time . ':00');
    }

    $starts_at = strtotime($start_day . ' ' . $start_time . ':00');

    if ($starts_at === false) {
        return false;
    }

    $ends_at = $starts_at + 3600;

    return ($end_day === $start_day) ? $ends_at : strtotime($end_day . ' ' . date('H:i', $ends_at) . ':00');
}

/**
 * Whether a plan item can name its customer: ws_events.contact_id is there
 * (2026.11.0, 11.0.118). Files land before the upgrade runs.
 *
 * @return bool
 */
function ws_event_contacts_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_events', 'contact_id');
    }

    return $ready;
}

/**
 * The department a plan item is for, as its form names it. The departments in
 * use are read by everybody on the team; the name of an archived one goes only
 * to a person who may change the item, whose form sends it back. Pure.
 *
 * @param string     $scope    the item's
 * @param array|null $row      ws_department()
 * @param bool       $can_edit ws_can_edit_event()
 * @return array|null id, name
 */
function ws_event_department_of($scope, $row, $can_edit)
{
    if (((string) $scope !== 'department') || !is_array($row) || (((int) $row['archived'] === 1) && !$can_edit)) {
        return null;
    }

    return array('id' => (int) $row['id'], 'name' => (string) $row['name']);
}

/**
 * The customer a plan item names, as its form shows it: the contact's name
 * (else its company, else its e-mail address) when the person may open it;
 * hidden when they may not, so the form keeps it without telling who it is.
 *
 * @param array $viewer
 * @param array $event the row of an item or of a plan; only contact_id
 *                     for a contact just picked, which has no day
 * @return array|null id, label, hidden; null when it names nobody, or an
 *                    earlier holder of the contact's number
 */
function ws_event_contact_of($viewer, $event)
{
    $contact_id = (int) ($event['contact_id'] ?? 0);

    if (isset($event['created_at']) && !pg_contact_since_holds($contact_id, (int) $event['created_at'])) {
        return null;
    }

    $row = ($contact_id > 0) ? db_item("SELECT id, first_name, last_name, company, email_address, business_country FROM contacts WHERE id = '" . $contact_id . "'") : null;

    if (!is_array($row)) {
        return null;
    }

    if (!in_array($contact_id, ws_viewer_contacts_open($viewer, array($contact_id)), true)) {
        return array('id' => 0, 'label' => '', 'hidden' => true);
    }

    return array('id' => $contact_id, 'label' => pg_contact_heading_name($row), 'hidden' => false);
}

/**
 * The customer a plan item is saved with. Only a visit names one; any other
 * kind keeps none. Left out of the request, an item keeps the one it has, so
 * a write that does not know of the field (an older form, the API) never
 * drops it. Kept as it is, it needs no new check; a new one must be among
 * the contacts the person may open.
 *
 * @param string     $kind    the kind being saved
 * @param array      $data    the request (contact_id, optional)
 * @param array|null $current the item as it is, null for a new one
 * @param int[]      $open    the asked contact when the person may open it
 *                            (ws_viewer_contacts_open()), else empty
 * @return array ok, contact_id
 */
function ws_event_contact_pick($kind, $data, $current, $open)
{
    $kept = (int) ($current['contact_id'] ?? 0);

    if ($kind !== 'visit') {
        return array('ok' => true, 'contact_id' => 0);
    }

    if (!array_key_exists('contact_id', (array) $data)) {
        return array('ok' => true, 'contact_id' => $kept);
    }

    $asked = max(0, (int) $data['contact_id']);

    if (($asked === 0) || ($asked === $kept) || in_array($asked, array_map('intval', (array) $open), true)) {
        return array('ok' => true, 'contact_id' => $asked);
    }

    return array('ok' => false, 'contact_id' => 0);
}

/**
 * A plan item form's request laid over the item as it is stored now: a field
 * the person left as the form opened it takes the stored value, so a time,
 * a person or a note a colleague changed meanwhile stays. The form sends its
 * opening values as 'was'; without them the request stays as it is. The hours
 * belong together, as do the two days and the scope with its department. Pure.
 *
 * @param array $request
 * @param array $stored the item now, in the form's fields
 * @return array
 */
function ws_event_form_request($request, $stored)
{
    if (!isset($request['was']) || !is_array($request['was'])) {
        return $request;
    }

    $was = $request['was'];
    $changed = ws_form_changes($request, $was);
    unset($request['was']);

    foreach (array(array('kind'), array('title'), array('note'), array('meeting_url'), array('start', 'end'),
        array('all_day', 'start_time', 'end_time'), array('scope', 'department_id')) as $group) {
        if (!array_intersect_key($changed, array_flip($group))) {
            $request = array_intersect_key($stored, array_flip($group)) + $request;
        }
    }

    // Another scope starts its list of people anew.
    if (!array_key_exists('scope', $changed) && (($request['scope'] ?? '') === 'people')) {
        $request['people'] = ws_form_list($stored['people'], array_map('intval', (array) ($was['people'] ?? array())),
            array_map('intval', (array) ($request['people'] ?? array())));
    }

    return $request;
}

/**
 * A stored plan item in its form's fields (ws_event_form_request()).
 *
 * @param array $event  a ws_events row
 * @param int[] $people the people it names
 * @return array
 */
function ws_event_form_stored($event, $people)
{
    $stored = array(
        'kind'          => (string) $event['kind'],
        'title'         => (string) $event['title'],
        'note'          => (string) $event['note'],
        'scope'         => (string) $event['scope'],
        'department_id' => (int) $event['department_id'],
        'people'        => array_map('intval', $people),
        'start'         => date('Y-m-d', (int) $event['starts_at']),
        'end'           => date('Y-m-d', (int) $event['ends_at']),
        'all_day'       => (int) $event['all_day'],
        'start_time'    => date('H:i', (int) $event['starts_at']),
        'end_time'      => date('H:i', (int) $event['ends_at']),
    );

    return array_key_exists('meeting_url', $event) ? $stored + array('meeting_url' => (string) $event['meeting_url']) : $stored;
}

/**
 * Writes a plan item: a meeting, a visit, leave or a holiday.
 *
 * @param array $viewer
 * @param array $data id, kind, scope, department_id, people, title, note,
 *                    start (Y-m-d), end (Y-m-d), start_time, end_time, all_day,
 *                    meeting_url, contact_id (each left as it is when not
 *                    sent; a customer only on a visit)
 * @return array ok, error, field, event_id
 */
function ws_event_save($viewer, $data)
{
    $check = ws_event_save_check($viewer, $data);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'field' => $check['field'], 'event_id' => 0);
    }

    $event_id = (int) $check['event_id'];
    $kind = $check['item']['kind'];
    $scope = $check['item']['scope'];
    $department_id = $check['item']['department_id'];
    $people = $check['item']['people'];
    $title = $check['item']['title'];
    $starts_at = $check['item']['starts_at'];
    $ends_at = $check['item']['ends_at'];
    $all_day = $check['item']['all_day'];
    $meeting_url = $check['item']['meeting_url'];
    $current = $check['item']['current'];
    $contact_set = ws_event_contacts_ready() ? ", contact_id = '" . (int) $check['item']['contact_id'] . "'" : '';

    $before = ($current !== null) ? ws_leave_state($current, ws_event_named_ids($event_id)) : null;

    if ($current !== null) {
        db("UPDATE ws_events SET
                kind = '" . $kind . "', scope = '" . $scope . "', department_id = '" . (($scope === 'department') ? $department_id : 0) . "',
                title = '" . e($title) . "', note = '" . e(mb_substr((string) ($data['note'] ?? ''), 0, 500)) . "',
                starts_at = '" . (int) $starts_at . "', ends_at = '" . (int) $ends_at . "', all_day = '" . ($all_day ? 1 : 0) . "'"
                . $contact_set . "
            WHERE id = '" . $event_id . "'");
    } else {
        db("INSERT INTO ws_events (kind, scope, department_id, title, note, starts_at, ends_at, all_day, created_by, created_at)
            VALUES ('" . $kind . "', '" . $scope . "', '" . (($scope === 'department') ? $department_id : 0) . "',
                '" . e($title) . "', '" . e(mb_substr((string) ($data['note'] ?? ''), 0, 500)) . "',
                '" . (int) $starts_at . "', '" . (int) $ends_at . "', '" . ($all_day ? 1 : 0) . "',
                '" . (int) $viewer['id'] . "', '" . time() . "')");

        $event_id = (int) mysqli_insert_id(db::$con);

        if ($contact_set !== '') {
            db("UPDATE ws_events SET contact_id = '" . (int) $check['item']['contact_id'] . "' WHERE id = '" . $event_id . "'");
        }
    }

    // Two saves of one item write their people one after the other: each would
    // take the people of the other away.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');
    $turn = ($current !== null) ? pg_turn_take('ws_event_people:' . $event_id) : '';

    foreach ($people as $user_id) {
        db("INSERT IGNORE INTO ws_event_people (event_id, user_id) VALUES ('" . $event_id . "', '" . (int) $user_id . "')");
    }

    // Whoever was taken off goes last, so a refused write loses nobody.
    if ($current !== null) {
        db("DELETE FROM ws_event_people WHERE (event_id = '" . $event_id . "')" . ($people ? " AND (user_id NOT IN (" . implode(', ', array_map('intval', $people)) . "))" : ''));
    }

    pg_turn_give($turn);

    if (ws_meetings_ready() && ($event_id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');

        ws_meeting_link_set($event_id, $current, ($meeting_url !== null) ? $meeting_url : (string) ($current['meeting_url'] ?? ''), $all_day ? 0 : $starts_at);
    }

    if (($event_id > 0) && (($before !== null) || ($kind === 'leave'))) {
        $saved = db_item("SELECT * FROM ws_events WHERE id = '" . $event_id . "'");

        ws_leave_tell($viewer, $event_id, $before, is_array($saved) ? ws_leave_state($saved, $people) : null);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'event_id' => $event_id);
}

/**
 * The people a plan item names, on the team or no longer.
 *
 * @param int $event_id
 * @return int[]
 */
function ws_event_named_ids($event_id)
{
    return array_map('intval', (array) db_values("SELECT user_id FROM ws_event_people WHERE event_id = '" . (int) $event_id . "'"));
}

/**
 * The right a person has over a plan item. 'full': its maker, somebody who
 * manages the workspace settings, and for a whole department's item the
 * department's lead. 'leave': the person a leave names alone, and the lead
 * of everybody it names; they correct or remove it (ws_leave_kept()). ''
 * for nobody else. Pure.
 *
 * @param array $viewer      id, member, settings
 * @param array $event       a ws_events row
 * @param int[] $people      the people it names
 * @param int[] $led         the people of the departments the viewer leads
 * @param int[] $departments the departments they lead, archived ones left out
 * @return string full, leave or ''
 */
function ws_event_edit_right($viewer, $event, $people, $led, $departments)
{
    $id = (int) $viewer['id'];

    if (((int) $event['created_by'] === $id) || $viewer['settings']) {
        return 'full';
    }

    if ($event['scope'] === 'department') {
        return in_array((int) $event['department_id'], array_map('intval', (array) $departments), true) ? 'full' : '';
    }

    if (($event['kind'] !== 'leave') || ($event['scope'] !== 'people') || empty($viewer['member'])) {
        return '';
    }

    $people = array_map('intval', (array) $people);

    if ($people === array($id)) {
        return 'leave';
    }

    $others = array_diff($people, array($id));

    return (!empty($others) && !array_diff($others, array_map('intval', (array) $led))) ? 'leave' : '';
}

/**
 * ws_event_edit_right() with what it asks read from the database.
 *
 * @param array $viewer
 * @param array $event a ws_events row
 * @return string full, leave or ''
 */
function ws_event_edit_right_of($viewer, $event)
{
    $leave = ($event['kind'] === 'leave') && ($event['scope'] === 'people')
        && ((int) $event['created_by'] !== (int) $viewer['id']) && !$viewer['settings'];

    return ws_event_edit_right($viewer, $event,
        $leave ? ws_event_named_ids($event['id']) : array(),
        $leave ? ws_led_people($viewer['id']) : array(),
        ($event['scope'] === 'department') ? ws_lead_departments($viewer['id']) : array());
}

/**
 * Is a leave saved by somebody whose right is over the leave alone still a
 * leave of the same people? Pure.
 *
 * @param string $kind   the kind being saved
 * @param string $scope  the scope being saved
 * @param int[]  $people the people being saved
 * @param int[]  $about  the people it is about now, those on the team
 * @return bool
 */
function ws_leave_kept($kind, $scope, $people, $about)
{
    $people = array_map('intval', array_values((array) $people));
    $about = array_map('intval', array_values((array) $about));

    sort($people);
    sort($about);

    return ($kind === 'leave') && ($scope === 'people') && !empty($about) && ($people === $about);
}

/**
 * What somebody whose right is over the leave alone may change: the refusal of
 * a save, and the reason beside the fields the form keeps closed.
 *
 * @return string
 */
function ws_leave_kept_reason()
{
    return lang('You can change the days, the title and the note of this leave, not its kind or who it is about.');
}

/**
 * May this person change or remove a plan item? The one place of the rule
 * (ws_event_edit_right()).
 *
 * @param array $viewer
 * @param array $event
 * @return bool
 */
function ws_can_edit_event($viewer, $event)
{
    return ws_event_edit_right_of($viewer, $event) !== '';
}

/**
 * Why somebody ws_can_edit_event() refuses cannot save or delete an item: the
 * refusal of a write, and the line on the form that shows it closed.
 *
 * @return string
 */
function ws_event_closed_reason()
{
    return lang('You cannot change this item.');
}

/**
 * Removes a plan item.
 *
 * @param array $viewer
 * @param int   $event_id
 * @return array ok, error
 */
function ws_event_delete($viewer, $event_id)
{
    $event = db_item("SELECT * FROM ws_events WHERE id = '" . (int) $event_id . "'");

    if (!is_array($event) || !ws_can_edit_event($viewer, $event)) {
        return array('ok' => false, 'error' => ws_event_closed_reason());
    }

    // Its "Starting soon" lines say nothing once it is gone; the badge would
    // go on counting them.
    if (ws_meetings_ready() && function_exists('ws_inbox_delete')) {
        ws_inbox_delete("kind = 'meeting_soon' AND event_id = '" . (int) $event_id . "'");
    }

    $before = ws_leave_state($event, ws_event_named_ids($event_id));

    db("DELETE FROM ws_event_people WHERE event_id = '" . (int) $event_id . "'");
    db("DELETE FROM ws_events WHERE id = '" . (int) $event_id . "'");

    ws_leave_tell($viewer, (int) $event_id, $before, null);

    return array('ok' => true, 'error' => '');
}

/**
 * @return array kind => label
 */
function ws_event_kinds()
{
    return array(
        'meeting' => lang('Meeting'),
        'visit'   => lang('Customer visit'),
        'leave'   => lang('Leave'),
        'holiday' => lang('Holiday'),
        'other'   => lang('Other'),
    );
}

/**
 * The rows of the board: the people the reader may see, narrowed to a
 * department and then to one person. A person who is not among them is not
 * picked, as on the Work Calendar. Pure.
 *
 * @param int[]      $user_ids  the people the reader may see
 * @param int[]|null $members   the department's people, null for every one
 * @param int        $person_id 0 for nobody picked
 * @return array [int[] the people, int the person picked or 0]
 */
function ws_board_people($user_ids, $members, $person_id)
{
    if ($members !== null) {
        $user_ids = array_values(array_intersect($user_ids, $members));
    }

    return (((int) $person_id > 0) && in_array((int) $person_id, $user_ids, true))
        ? array(array((int) $person_id), (int) $person_id)
        : array($user_ids, 0);
}

/**
 * The board: people as rows, days as columns, for the people this viewer may
 * see and, when asked, one department.
 *
 * @param array  $viewer
 * @param string $from
 * @param int    $days
 * @param int    $department_id
 * @param bool   $only_me
 * @param int    $person_id one person's row (someone the viewer may see)
 * @param string|null $agent_channels '' leaves agent channels' tasks out,
 *                    include takes them too, only takes them alone; null
 *                    weighs every task
 * @return array days, people, rows, person_id (the person picked, 0 for
 *               none), agent_channels (how many agent channels the viewer
 *               may read; with a filter only)
 */
function ws_board($viewer, $from, $days = 7, $department_id = 0, $only_me = false, $person_id = 0, $agent_channels = null)
{
    $days = max(1, min(31, (int) $days));
    $from = ws_date_or_null($from) ?: date('Y-m-d', strtotime('monday this week'));
    $to = date('Y-m-d', strtotime($from . ' 12:00:00 +' . ($days - 1) . ' days'));

    $scope = ws_board_scope($viewer);
    $user_ids = ($scope === true) ? ws_team_ids() : $scope;

    list($user_ids, $picked) = ws_board_people($user_ids, ((int) $department_id > 0) ? ws_department_member_ids($department_id) : null, (int) $person_id);

    if ($only_me) {
        $user_ids = array((int) $viewer['id']);
    }

    ws_capacities_ahead($user_ids);
    $agent_rule = ($agent_channels === null) ? null : ws_tasks_agent_rule(ws_tasks_agent_channels(), $agent_channels);
    $grid = ws_plan_grid_told($viewer, ws_plan_grid($user_ids, $from, $to, null, 0, true, $agent_rule));
    $people = ws_people($user_ids);
    $departments = ws_users_department_ids($user_ids);
    $day_list = array();

    foreach (ws_days($from, $to) as $date) {
        $day_list[] = array(
            'date'    => $date,
            'label'   => ws_day_label($date),
            'today'   => ($date === date('Y-m-d')),
            'weekend' => ((int) date('N', strtotime($date . ' 12:00:00')) >= 6),
        );
    }

    $rows = array();

    // Staff see the time spent beside what was planned (task_time.php).
    $spent = ws_task_time_is_manager($viewer) ? ws_task_time_people($user_ids, $from, $to) : null;

    foreach ($user_ids as $user_id) {
        if (!isset($grid[$user_id])) {
            continue;
        }

        $cells = array();
        $planned = 0;

        foreach ($grid[$user_id]['days'] as $cell) {
            $cells[] = $cell;

            foreach ($cell['tasks'] as $item) {
                if (empty($item['upcoming'])) {
                    $planned += (int) $item['minutes'];
                }
            }
        }

        $rows[] = array(
            'person'      => $people[$user_id] ?? array('id' => $user_id, 'name' => ''),
            'capacity'    => ws_capacity($user_id),
            'unscheduled' => $grid[$user_id]['unscheduled'],
            'cells'       => $cells,
            'departments' => $departments[$user_id] ?? array(),
            'time'        => (($spent !== null) && ws_task_time_ready()) ? array(
                'planned'       => $planned,
                'planned_label' => ws_minutes_label($planned),
                'spent'         => (int) ($spent[$user_id] ?? 0),
                'spent_label'   => ws_minutes_label($spent[$user_id] ?? 0),
            ) : null,
        );
    }

    // The tone dots of the tasks' labels, read once for the whole board.
    $task_ids = array();

    foreach ($rows as $row) {
        foreach ($row['cells'] as $cell) {
            foreach ($cell['tasks'] as $item) {
                $task_ids[(int) $item['id']] = (int) $item['id'];
            }
        }
    }

    $dots = function_exists('ws_task_label_dots_map') ? ws_task_label_dots_map(array_values($task_ids)) : array();

    foreach ($rows as $r => $row) {
        foreach ($row['cells'] as $c => $cell) {
            foreach ($cell['tasks'] as $t => $item) {
                $rows[$r]['cells'][$c]['tasks'][$t]['labels'] = empty($item['unseen']) ? ($dots[(int) $item['id']] ?? array()) : array();
            }
        }
    }

    $out = array(
        'from'  => $from,
        'to'    => $to,
        'days'  => $day_list,
        'rows'  => $rows,
        'scope' => ($scope === true) ? 'all' : 'limited',
        'person_id' => $picked,
    );

    if ($agent_channels !== null) {
        $out['agent_channels'] = ws_tasks_agent_count(ws_tasks_agent_readable($viewer));
    }

    return $out;
}
