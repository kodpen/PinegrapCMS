<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the month calendar: the work falling due on each day, the plan
 * items, the channels opened and how much was talked about, with the month's
 * figures beside it (who carries the most work, who the least, what is late).
 *
 * The planning board answers "who has what this week"; this answers "what did
 * this month hold". Everything is filtered for the reader: a task they may not
 * see is not counted, a channel they may not read neither.
 *
 * The coming copies of repeating tasks are drawn on their due days as well,
 * marked as coming; they are not counted in the month's figures, which are
 * about work that exists.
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
 * The month a request names ("2026-09"), or this month.
 *
 * @param string $month
 * @return string Y-m
 */
function ws_calendar_month($month)
{
    $month = (string) $month;

    if (preg_match('/^([0-9]{4})-([0-9]{2})$/', $month, $match) && checkdate((int) $match[2], 1, (int) $match[1])) {
        return $month;
    }

    return date('Y-m');
}

/**
 * The month's name as a person reads it: "Eylül 2026".
 *
 * @param string $month Y-m
 * @return string
 */
function ws_calendar_month_label($month)
{
    $names = array(
        1 => lang('January'), 2 => lang('February'), 3 => lang('March'), 4 => lang('April'),
        5 => lang('May'), 6 => lang('June'), 7 => lang('July'), 8 => lang('August'),
        9 => lang('September'), 10 => lang('October'), 11 => lang('November'), 12 => lang('December'),
    );

    $time = strtotime($month . '-01 12:00:00');

    return $names[(int) date('n', $time)] . ' ' . date('Y', $time);
}

/**
 * The weekday heads over a calendar's columns: the short names of the first
 * seven days drawn, so they follow the day the week starts on.
 *
 * @param string[] $dates the days drawn, in order (Y-m-d)
 * @return string[]
 */
function ws_calendar_weekday_heads($dates)
{
    $names = ws_weekday_short_names();
    $heads = array();

    foreach (array_slice($dates, 0, 7) as $date) {
        $heads[] = $names[(int) date('N', strtotime($date . ' 12:00:00'))];
    }

    return $heads;
}

/**
 * Everything the month screen draws.
 *
 * @param array  $viewer
 * @param string $month         Y-m
 * @param int    $person_id     only this person's work (0: everyone in view)
 * @param int    $department_id only this department's (0: all)
 * @param string|null $agent_channels '' leaves agent channels' tasks and
 *                    conversations out, include takes them too, only takes
 *                    them alone; null shows every one
 * @param bool   $site_calendars the site's calendars the reader may open are
 *                    laid on the days too (site_calendars.php)
 * @return array
 */
function ws_calendar($viewer, $month, $person_id = 0, $department_id = 0, $agent_channels = null, $site_calendars = false)
{
    $month = ws_calendar_month($month);
    $first = $month . '-01';
    $last = date('Y-m-t', strtotime($first . ' 12:00:00'));

    // Whole weeks, from the language's first day, so the grid has no ragged edges.
    $dates = pg_list_period_whole_weeks($month);
    $from = $dates[0];
    $to = $dates[count($dates) - 1];
    $from_ts = strtotime($from . ' 00:00:00');
    $to_ts = strtotime($to . ' 23:59:59');
    $month_from_ts = strtotime($first . ' 00:00:00');
    $month_to_ts = strtotime($last . ' 23:59:59');
    $today = date('Y-m-d');

    // The people whose figures this reader may see, narrowed by the filters.
    $scope = ws_board_scope($viewer);
    $people_ids = ($scope === true) ? ws_team_ids() : $scope;

    if ((int) $department_id > 0) {
        $people_ids = array_values(array_intersect($people_ids, ws_department_member_ids($department_id)));
    }

    $person_id = (int) $person_id;

    if (($person_id > 0) && !in_array($person_id, $people_ids, true) && ($person_id !== (int) $viewer['id'])) {
        $person_id = 0;
    }

    $days = array();

    foreach ($dates as $date) {
        $days[$date] = array(
            'date'     => $date,
            'day'      => (int) date('j', strtotime($date . ' 12:00:00')),
            'in_month' => (substr($date, 0, 7) === $month),
            'today'    => ($date === $today),
            'weekend'  => ((int) date('N', strtotime($date . ' 12:00:00')) >= 6),
            'label'    => ws_day_label($date),
            'tasks'    => array(),
            'events'   => array(),
            'channels' => array(),
            'messages' => 0,
            'talk'     => array(),
        );
    }

    // ── Tasks: every day they cover ──
    //
    // A task covers its planned window (ws_task_window(): start to due, the
    // one day it has when only one is set, its creation day when it has
    // neither). One that is still open once that window is behind it runs on
    // to today; a closed one ends on the day it was closed. A task covering a
    // single day sits in that day's list; a longer one is sent once, in
    // `spans`, and the screen lays it across its days. The month's figures
    // still count each task once, on the day it is filed under: due, else
    // start, else creation.

    $rows = (array) db_items("SELECT * FROM ws_tasks
        WHERE " . ws_task_live_sql() . " AND ((due_date BETWEEN '" . e($from) . "' AND '" . e($to) . "')
        OR (start_date BETWEEN '" . e($from) . "' AND '" . e($to) . "')
        OR (due_date IS NULL AND start_date IS NULL AND created_at BETWEEN '" . (int) $from_ts . "' AND '" . (int) $to_ts . "')
        OR (start_date <= '" . e($to) . "' AND due_date >= '" . e($from) . "')
        OR ((COALESCE(start_date, due_date) <= '" . e($to) . "' OR (start_date IS NULL AND due_date IS NULL AND created_at <= '" . (int) $to_ts . "'))
            AND ((status IN ('todo', 'doing', 'waiting') AND '" . e($today) . "' >= '" . e($from) . "') OR completed_at >= '" . (int) $from_ts . "')))
        ORDER BY FIELD(priority, 'urgent', 'high', 'normal', 'low'), id
        LIMIT 3000");

    // An agent channel's tasks stay apart (tasks.php, ws_tasks_agent_rule()).
    $agent_rule = ($agent_channels === null) ? null : ws_tasks_agent_rule(ws_tasks_agent_channels(), $agent_channels);
    $rows = array_values(array_filter($rows, function ($row) use ($agent_rule) {
        return ws_tasks_agent_keeps($agent_rule, (int) $row['channel_id']);
    }));
    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
    }

    $assignees = ws_task_assignees_map($ids);
    $repeating = function_exists('ws_recurrence_projections') ? ws_recurrence_projections($from, $to) : array();
    $before = ws_tasks_ahead($viewer, array_merge($rows, array_column($repeating, 'task')), null, false);
    $dots = function_exists('ws_task_label_dots_map') ? ws_task_label_dots_map($ids) : array();
    $department_people = ((int) $department_id > 0) ? ws_department_member_ids($department_id) : array();
    $month_tasks = array();
    $spans = array();
    $filed = array();

    foreach ($rows as $row) {
        $task_id = (int) $row['id'];
        $people = $assignees[$task_id] ?? array();

        if (!ws_can_see_task($viewer, $row, $people)) {
            continue;
        }

        if (((int) $department_id > 0) && ((int) $row['department_id'] !== (int) $department_id) && empty(array_intersect($people, $department_people))) {
            continue;
        }

        // A picked person narrows the grid and the month's figures; the
        // people beside them keep their own.
        $picked = ($person_id === 0) || in_array($person_id, $people, true);

        $due = (string) ($row['due_date'] ?? '');
        $start = (string) ($row['start_date'] ?? '');
        $due = ($due === '0000-00-00') ? '' : $due;
        $start = ($start === '0000-00-00') ? '' : $start;
        $created = date('Y-m-d', (int) $row['created_at']);
        $date = ($due !== '') ? $due : (($start !== '') ? $start : $created);
        $open = ws_task_is_open($row['status']);

        $window = ws_task_window($row);
        $runs_from = $window ? $window[0] : $created;
        $runs_to = $window ? $window[1] : $runs_from;

        if ($open) {
            if (($runs_to < $today) && ($runs_from <= $today)) {
                $runs_to = $today;
            }
        } elseif ((int) $row['completed_at'] > 0) {
            $runs_to = max($runs_from, date('Y-m-d', (int) $row['completed_at']));
        }

        if (isset($days[$date]) && (substr($date, 0, 7) === $month)) {
            $month_tasks[] = array('row' => $row, 'people' => $people, 'date' => $date, 'open' => $open, 'picked' => $picked);
        }

        if (!$picked) {
            continue;
        }

        if (isset($days[$date])) {
            $filed[$date] = ($filed[$date] ?? 0) + 1;
        }

        if (($runs_from > $to) || ($runs_to < $from)) {
            continue;
        }

        $item = array(
            'id'       => $task_id,
            'number'   => ws_task_number($task_id),
            'title'    => (string) $row['title'],
            'status'   => (string) $row['status'],
            'priority' => (string) $row['priority'],
            'open'     => $open,
            'overdue'  => $open && ($due !== '') && ($due < $today),
            'dated'    => ($due !== ''),
            'due_date' => $due,
            'time'     => ws_task_due_hour($row, $runs_from),
            'people'   => array_values($people),
            'labels'   => $dots[$task_id] ?? array(),
        );

        if ($runs_from === $runs_to) {
            $days[$runs_from]['tasks'][] = $item;
        } else {
            $spans[] = $item + array('span_start' => $runs_from, 'span_end' => $runs_to);
        }
    }

    // ── Coming copies of repeating tasks, on their due days ──

    $upcoming = 0;

    foreach ($repeating as $item) {
        $row = $item['task'];
        $people = $item['people'];

        if (!ws_tasks_agent_keeps($agent_rule, (int) ($row['channel_id'] ?? 0))) {
            continue;
        }

        if (!ws_can_see_task($viewer, $row, $people)) {
            continue;
        }

        if (($person_id > 0) && !in_array($person_id, $people, true)) {
            continue;
        }

        if (((int) $department_id > 0) && ((int) $row['department_id'] !== (int) $department_id) && empty(array_intersect($people, $department_people))) {
            continue;
        }

        foreach ($item['copies'] as $copy) {
            if (!isset($days[$copy['due']])) {
                continue;
            }

            $days[$copy['due']]['tasks'][] = array(
                'id'         => (int) $row['id'],
                'number'     => ws_task_number($row['id']),
                'title'      => (string) $row['title'],
                'status'     => 'todo',
                'priority'   => (string) $row['priority'],
                'open'       => true,
                'overdue'    => false,
                'dated'      => true,
                'due_date'   => $copy['due'],
                'time'       => ws_task_due_hour(array('due_date' => $copy['due']) + $row, $copy['due']),
                'start_date' => ($copy['start'] !== $copy['due']) ? $copy['start'] : '',
                'people'     => $people,
                'upcoming'   => true,
                'repeat'     => ws_recurrence_label($item['series']),
                'moved_from' => !empty($copy['moved']) ? $copy['date'] : '',
                // The newest copy is overdue: this one comes only if that one
                // is done before it starts.
                'waits_for'  => !empty($item['late']) ? ws_task_number($row['id']) : '',
            );

            if (substr($copy['due'], 0, 7) === $month) {
                $upcoming++;
            }
        }
    }

    ws_tasks_ahead_end($before);

    // ── Plan items ──

    $person_departments = ($person_id > 0) ? ws_user_department_ids($person_id) : array();

    foreach (ws_events_between($from, $to) as $event) {
        if (!ws_event_in_view($event, $person_id, $person_departments, (int) $department_id, $department_people)) {
            continue;
        }

        $days = ws_calendar_plan_place($days, $event);
    }

    // ── The reader's own calendars, a read-only layer only they see ──

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_ical.php');

    if (($person_id === 0) || ($person_id === (int) $viewer['id'])) {
        $layer = array_filter(ws_personal_ical_layer((int) $viewer['id']), function ($event) use ($from_ts, $to_ts) {
            return ((int) $event['starts_at'] <= $to_ts) && ((int) $event['ends_at'] >= $from_ts);
        });

        $days = ws_personal_ical_place($days, $layer);
    }

    // ── The person's own confirmed bookings, read from the bookings table ──

    if (($person_id === 0) || ($person_id === (int) $viewer['id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
        $days = ws_booking_calendar_place($days, ws_booking_calendar_events(pg_booking_calendar_items((int) $viewer['id'], $from_ts, $to_ts + 1)));
    }

    // ── The site's calendars, a read-only layer nobody's name is on: the
    // person and department filters leave it as it is ──

    if ($site_calendars) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_calendars.php');

        $days = ws_site_calendar_days($days, $viewer);
    }

    // ── Conversations: channels opened, and how much was said each day ──

    $readable = array();

    foreach (ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP) as $channel) {
        $readable[$channel['id']] = $channel;
    }

    foreach (ws_channels_for($viewer, true, WS_SIDE_UNREAD_CAP) as $channel) {
        $readable[$channel['id']] = $channel;
    }

    // An agent channel's conversations stay apart as its tasks do: the
    // channels opened, the day's talk, the message figure and Most active
    // channels all read this one list.
    $readable = ws_calendar_channels_kept($readable, $agent_rule);

    $channel_filter = function ($channel) use ($department_id) {
        return ((int) $department_id <= 0) || ((int) $channel['department_id'] === (int) $department_id);
    };

    foreach (pg_contact_since_rows('ws_channels', (array) db_items("SELECT id, name, kind, contact_id, department_id, created_at, created_by FROM ws_channels
        WHERE created_at BETWEEN '" . (int) $from_ts . "' AND '" . (int) $to_ts . "' AND kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')
        ORDER BY created_at")) as $channel) {

        if (!isset($readable[(int) $channel['id']]) || !$channel_filter($channel)) {
            continue;
        }

        $date = date('Y-m-d', (int) $channel['created_at']);

        if (isset($days[$date])) {
            $days[$date]['channels'][] = array(
                'id'       => (int) $channel['id'],
                'name'     => (string) $channel['name'],
                'private'  => ($channel['kind'] === 'private'),
                'customer' => ((int) $channel['contact_id'] > 0),
                'by'       => ws_person_name($channel['created_by']),
            );
        }
    }

    // Messages per channel per quarter of an hour, read grouped; the quarter
    // is turned into a day here, in the site's own time zone, not the
    // database's. Every zone's midnight falls on a quarter, not on an hour.
    $talk = array();
    $channel_totals = array();
    $sender_filter = ($person_id > 0) ? " AND sender_kind = 'user' AND sender_id = '" . $person_id . "'" : '';

    foreach ((array) db_items("SELECT channel_id, FLOOR(created_at / 900) AS quarter, COUNT(*) AS n
        FROM ws_messages
        WHERE created_at BETWEEN '" . (int) $from_ts . "' AND '" . (int) $to_ts . "'
        AND deleted_at = 0 AND kind <> 'system'" . $sender_filter . "
        GROUP BY channel_id, quarter") as $row) {

        $channel_id = (int) $row['channel_id'];

        if (!isset($readable[$channel_id]) || !$channel_filter($readable[$channel_id])) {
            continue;
        }

        $date = date('Y-m-d', ((int) $row['quarter']) * 900);

        if (!isset($days[$date])) {
            continue;
        }

        $talk[$date][$channel_id] = ($talk[$date][$channel_id] ?? 0) + (int) $row['n'];

        if (substr($date, 0, 7) === $month) {
            $channel_totals[$channel_id] = ($channel_totals[$channel_id] ?? 0) + (int) $row['n'];
        }
    }

    foreach ($talk as $date => $channels) {
        arsort($channels);

        foreach ($channels as $channel_id => $count) {
            $days[$date]['messages'] += $count;
            $days[$date]['talk'][] = array(
                'id'      => $channel_id,
                'name'    => $readable[$channel_id]['name'],
                'private' => ($readable[$channel_id]['kind'] === 'private'),
                'count'   => $count,
            );
        }
    }

    // ── The month's figures ──

    $per_person = array();

    foreach ($people_ids as $user_id) {
        $per_person[(int) $user_id] = array('total' => 0, 'open' => 0, 'done' => 0, 'overdue' => 0, 'minutes' => 0);
    }

    $totals = array('tasks' => 0, 'open' => 0, 'done' => 0, 'overdue' => 0, 'unassigned' => 0, 'channels' => 0, 'messages' => 0, 'upcoming' => $upcoming);

    foreach ($month_tasks as $item) {
        $row = $item['row'];

        if ($item['picked']) {
            $totals['tasks']++;

            if ($item['open']) {
                $totals['open']++;

                if (($item['date'] < $today) && ((string) ($row['due_date'] ?? '') !== '')) {
                    $totals['overdue']++;
                }
            } elseif ($row['status'] === 'done') {
                $totals['done']++;
            }

            if (empty($item['people'])) {
                $totals['unassigned']++;
            }
        }

        foreach ($item['people'] as $user_id) {
            if (!isset($per_person[$user_id])) {
                continue;
            }

            $per_person[$user_id]['total']++;
            $per_person[$user_id]['minutes'] += ((int) $row['estimate_minutes'] > 0) ? (int) $row['estimate_minutes'] : (int) WS_DEFAULT_TASK_MINUTES;

            if ($item['open']) {
                $per_person[$user_id]['open']++;

                if (($item['date'] < $today) && ((string) ($row['due_date'] ?? '') !== '')) {
                    $per_person[$user_id]['overdue']++;
                }
            } elseif ($row['status'] === 'done') {
                $per_person[$user_id]['done']++;
            }
        }
    }

    $briefs = ws_people(array_keys($per_person));
    $people = array();

    foreach ($per_person as $user_id => $figures) {
        if (!isset($briefs[$user_id])) {
            continue;
        }

        $people[] = array('person' => $briefs[$user_id]) + $figures + array('minutes_label' => ws_minutes_label($figures['minutes']));
    }

    usort($people, function ($a, $b) {
        return ($b['total'] - $a['total']) ?: pg_geo_label_compare($a['person']['name'], $b['person']['name']);
    });

    $busiest = null;

    foreach ($days as $date => $day) {
        if (!$day['in_month']) {
            continue;
        }

        $totals['channels'] += count($day['channels']);
        $totals['messages'] += $day['messages'];

        $existing = (int) ($filed[$date] ?? 0);
        $weight = $existing + $day['messages'];

        if (($weight > 0) && (($busiest === null) || ($weight > $busiest['weight']))) {
            $busiest = array('date' => $date, 'label' => $day['label'], 'weight' => $weight, 'tasks' => $existing, 'messages' => $day['messages']);
        }
    }

    arsort($channel_totals);
    $top_channels = array();

    foreach (array_slice($channel_totals, 0, 5, true) as $channel_id => $count) {
        $top_channels[] = array(
            'id'      => (int) $channel_id,
            'name'    => $readable[$channel_id]['name'],
            'private' => ($readable[$channel_id]['kind'] === 'private'),
            'count'   => (int) $count,
        );
    }

    // Most and least loaded, among the people who are in view; the least is
    // looked for among everyone, those with nothing at all included - they are
    // the first place to hand the next piece of work. A month without any
    // work names neither.
    $loaded = !empty($people) && ($people[0]['total'] > 0);
    $most = $loaded ? $people[0] : null;
    $least = $loaded ? $people[count($people) - 1] : null;

    if ($most && $least && ($most['person']['id'] === $least['person']['id'])) {
        $least = null;
    }

    $weeks = array_chunk(array_values($days), 7);

    return array(
        'month'        => $month,
        'label'        => ws_calendar_month_label($month),
        'prev'         => date('Y-m', strtotime($first . ' 12:00:00 -1 month')),
        'next'         => date('Y-m', strtotime($first . ' 12:00:00 +1 month')),
        'this_month'   => date('Y-m'),
        'weeks'        => $weeks,
        'spans'        => $spans,
        'weekdays'     => ws_calendar_weekday_heads($dates),
        'people'       => $people,
        'most'         => $most,
        'least'        => $least,
        'totals'       => $totals,
        'busiest'      => $busiest,
        'top_channels' => $top_channels,
        'person_id'    => $person_id,
        'scope'        => ($scope === true) ? 'all' : 'limited',
        'agent_channels' => ($agent_channels === null) ? 0 : ws_tasks_agent_count(ws_tasks_agent_readable($viewer)),
    );
}

/**
 * The readable channels the Conversations layer counts, narrowed by the
 * agent channel rule of the task layer (tasks.php, ws_tasks_agent_rule()):
 * left out by default, alone under only, all under include or with no rule.
 * Pure.
 *
 * @param array[]    $readable channel rows keyed by id
 * @param array|null $rule     ws_tasks_agent_rule(), null keeps every one
 * @return array[]
 */
function ws_calendar_channels_kept($readable, $rule)
{
    $out = array();

    foreach ((array) $readable as $id => $channel) {
        if (ws_tasks_agent_keeps($rule, (int) $id)) {
            $out[$id] = $channel;
        }
    }

    return $out;
}

/**
 * Puts one plan item on the days of the calendar grid it touches. Its end is
 * the moment it stops, so a meeting until midnight stays on its own day and
 * draws no "00:00" line on the next; an all-day item ends at 23:59:59 of its
 * last day. Pure.
 *
 * @param array $days  ws_calendar()'s days
 * @param array $event ws_events_between()'s row
 * @return array
 */
function ws_calendar_plan_place($days, $event)
{
    foreach (array_keys($days) as $date) {
        $day_start = strtotime($date . ' 00:00:00');
        $day_end = strtotime($date . ' 00:00:00 +1 day');

        if (((int) $event['starts_at'] >= $day_end) || ((int) $event['ends_at'] <= $day_start)) {
            continue;
        }

        $days[$date]['events'][] = array(
            'id'     => (int) $event['id'],
            'kind'   => (string) $event['kind'],
            'title'  => (string) $event['title'],
            'time'   => ((int) $event['all_day'] === 1) ? '' : date('H:i', max((int) $event['starts_at'], $day_start)),
            'until'  => ws_calendar_until($event, $day_end),
            'scope'  => (string) $event['scope'],
            'people' => array_values($event['people']),
            'meeting_url' => (string) ($event['meeting_url'] ?? ''),
        ) + ws_calendar_event_days($event, $day_start);
    }

    return $days;
}

/**
 * The days an event laid on a day covers, for a screen that names them.
 * 'continues' says it began before this day: its 'time' is then the day's
 * midnight, where it stands, not an hour to write. One that ends exactly at
 * midnight ends the day before. Pure.
 *
 * @param array $event     starts_at, ends_at
 * @param int   $day_start the day's midnight
 * @return array first and last (Y-m-d), continues (bool)
 */
function ws_calendar_event_days($event, $day_start)
{
    $starts = (int) $event['starts_at'];

    return array(
        'first'     => date('Y-m-d', $starts),
        'last'      => date('Y-m-d', max($starts, (int) $event['ends_at'] - 1)),
        'continues' => ($starts < (int) $day_start),
    );
}

/**
 * Where an event laid on a day stops on that day: "H:i", "24:00" when it
 * runs on past the day, '' for a whole-day one. An event that ends before
 * it starts stops at its start. Pure.
 *
 * @param array $event   starts_at, ends_at, all_day
 * @param int   $day_end the next day's midnight
 * @return string
 */
function ws_calendar_until($event, $day_end)
{
    if (!empty($event['all_day'])) {
        return '';
    }

    $ends = max((int) $event['ends_at'], (int) $event['starts_at']);

    return ($ends >= (int) $day_end) ? '24:00' : date('H:i', $ends);
}

/**
 * Bookings (pg_booking_calendar_items()) as calendar events of kind
 * booking: read-only here, opened on the agenda.
 *
 * @param array[] $bookings
 * @return array[] id, kind, title, starts_at, ends_at, all_day, layer, url
 */
function ws_booking_calendar_events($bookings)
{
    $events = array();

    foreach ($bookings as $booking) {
        $events[] = array(
            'id'        => (int) $booking['id'],
            'kind'      => 'booking',
            'title'     => (string) $booking['title'],
            'starts_at' => (int) $booking['starts_at'],
            'ends_at'   => (int) $booking['ends_at'],
            'all_day'   => 0,
            'layer'     => lang('Booking'),
            'url'       => (string) $booking['url'],
        );
    }

    return $events;
}

/**
 * Puts booking events on the days of the calendar grid they touch, the way
 * the reader's own calendars are placed: read-only, with the agenda's
 * address to open them.
 *
 * @param array   $days   ws_calendar()'s days
 * @param array[] $events ws_booking_calendar_events()
 * @return array
 */
function ws_booking_calendar_place($days, $events)
{
    foreach ($events as $event) {
        foreach (array_keys($days) as $date) {
            $day_start = strtotime($date . ' 00:00:00');
            $day_end = strtotime($date . ' 00:00:00 +1 day');

            if (((int) $event['starts_at'] >= $day_end) || ((int) $event['ends_at'] <= $day_start)) {
                continue;
            }

            $zones = ws_booking_calendar_zones($event, $day_start, $day_end);

            $days[$date]['events'][] = array(
                'id'          => (int) $event['id'],
                'kind'        => 'booking',
                'title'       => (string) $event['title'],
                'time'        => date('H:i', max((int) $event['starts_at'], $day_start)),
                'until'       => ws_calendar_until($event, $day_end),
                'time_zone'   => $zones[0],
                'until_zone'  => $zones[1],
                'scope'       => 'people',
                'people'      => array(),
                'meeting_url' => '',
                'layer'       => (string) $event['layer'],
                'readonly'    => true,
                'url'         => (string) $event['url'],
            ) + ws_calendar_event_days($event, $day_start);
        }
    }

    return $days;
}

/**
 * The zone's name for a booking's two times on a day, each '' unless it lies
 * in the hour the clocks repeat (pg_booking_repeated_zone()); a time that is
 * only the day's edge names none. The times beside them stay "H:i", which
 * the week's grid and the sorting read.
 *
 * @param array $event     starts_at, ends_at
 * @param int   $day_start the day's midnight
 * @param int   $day_end   the next day's midnight
 * @return string[] time_zone, until_zone
 */
function ws_booking_calendar_zones($event, $day_start, $day_end)
{
    $starts = (int) $event['starts_at'];
    $ends = max((int) $event['ends_at'], $starts);
    $zone = date_default_timezone_get();

    return array(
        ($starts >= (int) $day_start) ? pg_booking_repeated_zone($starts, $zone) : '',
        ($ends < (int) $day_end) ? pg_booking_repeated_zone($ends, $zone) : '',
    );
}
