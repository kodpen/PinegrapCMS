<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the site's calendars (Calendars in the main menu) as a layer on
 * the Work Calendar and My calendar: read-only, off until the reader switches
 * it on, and only the calendars they may open in the panel. An event opens
 * its own panel screen; nothing here is a plan item, so it is never dragged,
 * edited, or written to a person's Google or Outlook calendar or their
 * calendar subscription.
 *
 * A site event holds the site's clock time (DATETIME), while the Workspace
 * keeps moments, so an event is laid on the days by its dates and clock texts
 * and never through a timestamp: a clock change moves nothing.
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
 * Which of the site's calendars a reader may open in the panel, as
 * validate_calendars_access() and validate_calendar_access() decide it.
 * Pure.
 *
 * @param array $viewer     ws_viewer()
 * @param bool  $feature_on Calendars is switched on for the site
 * @return string all (roles 0 to 2), own (a user with Calendars: the ones
 *                given to them) or '' for none
 */
function ws_site_calendars_reach($viewer, $feature_on)
{
    if (!$feature_on || empty($viewer['member']) || empty($viewer['calendars'])) {
        return '';
    }

    return ((int) ($viewer['role'] ?? 3) < 3) ? 'all' : 'own';
}

/**
 * The query of the calendars a reach covers. Pure.
 *
 * @param string $reach   all | own
 * @param int    $user_id
 * @return string
 */
function ws_site_calendars_sql($reach, $user_id)
{
    return "SELECT id, name FROM calendars"
        . (($reach === 'all') ? '' : " WHERE id IN (SELECT calendar_id FROM users_calendars_xref WHERE user_id = '" . (int) $user_id . "')")
        . " ORDER BY name, id";
}

/**
 * The site's calendars the reader may open.
 *
 * @param array $viewer ws_viewer()
 * @return array calendar id => name
 */
function ws_site_calendars($viewer)
{
    $reach = ws_site_calendars_reach($viewer, !defined('CALENDARS') || (CALENDARS === true));
    $out = array();

    if ($reach !== '') {
        foreach ((array) db_items(ws_site_calendars_sql($reach, (int) $viewer['id'])) as $row) {
            $out[(int) $row['id']] = (string) $row['name'];
        }
    }

    return $out;
}

/**
 * The words of the layer's switch, for the two screens' scripts; null when
 * the reader may open no calendar, and then no switch is drawn.
 *
 * @param array $viewer ws_viewer()
 * @return array|null label, help
 */
function ws_site_calendars_switch($viewer)
{
    if (!ws_site_calendars($viewer)) {
        return null;
    }

    return array(
        'label' => lang('Site calendars'),
        'help'  => lang('Events of the site\'s calendars you may open. They are changed on their own screen.'),
    );
}

/**
 * Whether the event's own screen (edit_calendar_event.php) opens for the
 * reader: a user who may not publish events is refused a published one, and
 * the panel's calendar does not link it either. Pure.
 *
 * @param int  $role
 * @param bool $publishes the reader may publish events
 * @param bool $published the event is published
 * @return bool
 */
function ws_site_calendar_event_opens($role, $publishes, $published)
{
    return ((int) $role < 3) || $publishes || !$published;
}

/**
 * The events that may stand on the days, from the calendars the reader may
 * open: single ones that touch them, and every repeating one begun by then.
 *
 * @param array  $viewer ws_viewer()
 * @param string $from   Y-m-d, first day drawn
 * @param string $to     Y-m-d, last day drawn
 * @return array[] calendar_events rows with calendars (names), removed
 *                 (occurrence numbers) and opens
 */
function ws_site_calendar_events($viewer, $from, $to)
{
    $calendars = ws_site_calendars($viewer);

    if (!$calendars) {
        return array();
    }

    $events = array();
    $rows = (array) db_items("SELECT e.id, e.name, e.published, e.all_day, e.start_time, e.end_time,
            e.recurrence_number, e.recurrence_type, e.recurrence_month_type, e.recurrence_day_sun, e.recurrence_day_mon,
            e.recurrence_day_tue, e.recurrence_day_wed, e.recurrence_day_thu, e.recurrence_day_fri, e.recurrence_day_sat,
            x.calendar_id
        FROM calendar_events e
        INNER JOIN calendar_events_calendars_xref x ON x.calendar_event_id = e.id
        WHERE x.calendar_id IN (" . implode(',', array_keys($calendars)) . ")
        AND e.start_time <= '" . e($to) . " 23:59:59'
        AND (e.start_time >= '" . e($from) . " 00:00:00' OR e.end_time >= '" . e($from) . " 00:00:00' OR e.recurrence_number > 0)
        ORDER BY e.start_time, e.id");
    $publishes = ((int) $viewer['role'] < 3) || ws_change_person((int) $viewer['id'])['publish_events'];

    foreach ($rows as $row) {
        $id = (int) $row['id'];

        // An event in two calendars stands once, named by both.
        if (!isset($events[$id])) {
            $events[$id] = $row + array(
                'calendars' => array(),
                'removed'   => array(),
                'opens'     => ws_site_calendar_event_opens((int) $viewer['role'], $publishes, (int) $row['published'] === 1),
            );
        }

        $events[$id]['calendars'][(int) $row['calendar_id']] = $calendars[(int) $row['calendar_id']];
    }

    if ($events) {
        foreach ((array) db_items("SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions
            WHERE calendar_event_id IN (" . implode(',', array_keys($events)) . ")") as $row) {
            $events[(int) $row['calendar_event_id']]['removed'][] = (int) $row['recurrence_number'];
        }
    }

    return array_values($events);
}

/**
 * The times of an event up to a day: each date it repeats on, the removed
 * ones left out, with the day that time ends. Pure.
 *
 * @param array  $event ws_site_calendar_events() row
 * @param string $to    Y-m-d
 * @return array[] occurrence number => array(first day, last day), Y-m-d
 */
function ws_site_calendar_times($event, $to)
{
    if (!function_exists('pg_calendar_event_recurrence_dates')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');
    }

    $start = substr((string) $event['start_time'], 0, 10);

    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $start, $match) || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
        return array();
    }

    $weekdays = array();

    foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
        $weekdays[$day] = (int) ($event['recurrence_day_' . $day] ?? 0);
    }

    $repeats = pg_calendar_repeat_count($event['recurrence_number'] ?? 0, $event['recurrence_type'] ?? '');
    $removed = ($repeats > 0) ? array_map('intval', (array) ($event['removed'] ?? array())) : array();
    $times = array();

    foreach (pg_calendar_event_recurrence_dates($start, $repeats, (string) ($event['recurrence_type'] ?? ''), $weekdays, (string) ($event['recurrence_month_type'] ?? ''), $to) as $number => $date) {
        if (!in_array((int) $number, $removed, true)) {
            $window = pg_calendar_occurrence_window($date, $event['start_time'], $event['end_time']);
            $times[(int) $number] = array($date, max($date, date('Y-m-d', $window[1])));
        }
    }

    return $times;
}

/**
 * Puts the site's events on the days of a calendar grid: each time of a
 * repeating one on its date, one over several days on each of its days, with
 * the site's own clock times. A timed event that ends at midnight draws
 * nothing on the next day, as a plan item does. Pure.
 *
 * @param array   $days   ws_calendar()'s or ws_my_calendar()'s days, by date
 * @param array[] $events ws_site_calendar_events()
 * @param string  $base   the panel's address, with its last slash
 * @return array
 */
function ws_site_calendar_place($days, $events, $base)
{
    $dates = array_keys($days);

    if (!$dates) {
        return $days;
    }

    $to = max($dates);
    $placed = array_fill_keys($dates, array());

    foreach ($events as $event) {
        $all_day = ((int) $event['all_day'] === 1);
        $starts = substr((string) $event['start_time'], 11, 5);
        $ends = substr((string) $event['end_time'], 11, 5);

        // An end before the start stops at the start.
        if (strcmp((string) $event['end_time'], (string) $event['start_time']) < 0) {
            $ends = $starts;
        }

        $layer = implode(', ', $event['calendars']) . (((int) $event['published'] === 1) ? '' : ' · ' . lang('Unpublished'));

        foreach (ws_site_calendar_times($event, $to) as $number => $time) {
            list($first, $last) = $time;
            // A timed one that ends at midnight is over the day before.
            $shown_last = (!$all_day && ($first < $last) && ($ends === '00:00')) ? date('Y-m-d', strtotime($last . ' 12:00:00 -1 day')) : $last;

            foreach ($dates as $date) {
                if (($date < $first) || ($date > $shown_last)) {
                    continue;
                }

                $placed[$date][] = array(
                    'id'          => (int) $event['id'],
                    'kind'        => 'site',
                    'title'       => (string) $event['name'],
                    'time'        => $all_day ? '' : (($date === $first) ? $starts : '00:00'),
                    'until'       => $all_day ? '' : (($date === $last) ? $ends : '24:00'),
                    'scope'       => 'people',
                    'people'      => array(),
                    'meeting_url' => '',
                    'layer'       => $layer,
                    'readonly'    => true,
                    'url'         => empty($event['opens']) ? '' : $base . 'edit_calendar_event.php?id=' . (int) $event['id'] . pg_calendar_occurrence_query($number),
                    'first'       => $first,
                    'last'        => $shown_last,
                    'continues'   => ($date > $first),
                );
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_calendar.php');

    // In the order of the day, after what the day already holds.
    foreach ($placed as $date => $items) {
        $days[$date]['events'] = array_merge($days[$date]['events'], ws_my_calendar_sort_events($items));
    }

    return $days;
}

/**
 * The layer on a screen's days, read for the reader.
 *
 * @param array $days   by date (Y-m-d)
 * @param array $viewer ws_viewer()
 * @return array
 */
function ws_site_calendar_days($days, $viewer)
{
    $dates = array_keys($days);

    return $dates
        ? ws_site_calendar_place($days, ws_site_calendar_events($viewer, min($dates), max($dates)), OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/')
        : $days;
}

/**
 * The answer of the ws_site_calendars action: what ws_calendar or
 * ws_my_calendar answers, with the layer on it.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request calendar (work | my) and that screen's own fields
 * @return array
 */
function ws_site_calendars_answer($viewer, $request)
{
    if (($request['calendar'] ?? '') === 'my') {
        ws_notice_tool_read($viewer, 'my_calendar');

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_calendar.php');

        return ws_my_calendar($viewer, $request['view'] ?? '', $request['date'] ?? '', true) + ws_notice_cell_answer($viewer, 'my_calendar');
    }

    ws_notice_tool_read($viewer, 'calendar');

    $text = function ($key) use ($request) {
        return is_scalar($request[$key] ?? '') ? (string) ($request[$key] ?? '') : '';
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');

    return ws_calendar($viewer, $text('month'), (int) $text('person_id'), (int) $text('department_id'), ws_agent_channel_mode($request['agent_channels'] ?? ''), true)
        + ws_notice_cell_answer($viewer, 'calendar');
}
