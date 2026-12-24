<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Calendars card: five weeks from the Monday of this week with the days
 * that have events marked, an event over several days on each of them, the
 * next three events to start, and how many calendars
 * the reader may see. Events are those of the calendars widget 20 shows
 * (validate_calendar_access()), expanded with their recurrences by
 * get_calendar() a month at a time: the rows the Calendars screen draws.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/team.php');

/**
 * Whether the card shows an occurrence get_calendar() handed back: one with
 * a day in the card's five weeks, not a removed repeat (the panel's
 * calendar draws those struck through, the card would count and list them
 * as taking place). Pure.
 *
 * @param array  $event a get_calendar() row: event_start_date, event_end_date,
 *                       hidden_exception
 * @param string $from  the first day, Y-m-d
 * @param string $to    the last day, Y-m-d
 * @return bool
 */
function pg_dashboard_v2_calendar_shown(array $event, $from, $to)
{
    if ((string) ($event['hidden_exception'] ?? '0') === '1') {
        return false;
    }

    $day = (string) ($event['event_start_date'] ?? '');

    return ((string) ($event['event_end_date'] ?? $day) >= $from) && ($day <= $to);
}

/**
 * The occurrences the card shows, each once: get_calendar() hands back a
 * month's whole weeks, so two months share days. Pure.
 *
 * @param array[] $rows get_calendar() rows
 * @param string  $from the first day, Y-m-d
 * @param string  $to   the last day, Y-m-d
 * @return array[]
 */
function pg_dashboard_v2_calendar_occurrences(array $rows, $from, $to)
{
    $events = array();

    foreach ($rows as $row) {
        if (pg_dashboard_v2_calendar_shown($row, $from, $to)) {
            $events[(int) $row['id'] . '-' . (int) ($row['recurrence_number'] ?? 0)] = $row;
        }
    }

    return array_values($events);
}

/**
 * How many events stand on each day of the card. Pure.
 *
 * @param array[] $events pg_dashboard_v2_calendar_occurrences()
 * @param string  $from   the first day, Y-m-d
 * @param string  $to     the last day, Y-m-d
 * @return array Y-m-d => events on that day; a day without any is left out
 */
function pg_dashboard_v2_calendar_counts(array $events, $from, $to)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_month.php');

    $dates = array();

    for ($date = $from; $date <= $to; $date = date('Y-m-d', strtotime($date . ' 12:00:00 +1 day'))) {
        $dates[] = $date;
    }

    return array_map('count', pg_calendar_occurrences_by_day($events, $dates));
}

/**
 * Where an event coming up opens: Edit Calendar Event on that occurrence, as
 * the calendar links it, so a repeat with its own places shows its own
 * Remaining Spots; nowhere for a user whom that screen refuses. Pure.
 *
 * @param array $event a get_calendar() row: id, recurrence_number, published
 * @param array $user  role, publish_calendar_events
 * @return string '' when the user may not open it
 */
function pg_dashboard_v2_calendar_event_url(array $event, array $user)
{
    if (!pg_calendar_event_panel_rights($event, $user)['opens']) {
        return '';
    }

    $url = 'edit_calendar_event.php?id=' . (int) $event['id'];

    if ((int) ($event['recurrence_number'] ?? 0) > 0) {
        $url .= '&recurrence_number=' . (int) $event['recurrence_number'];
    }

    return $url;
}

/**
 * An occurrence's start time. An event's date and time are the site's: read
 * in the person's own zone, the time stood beside the site's day.
 *
 * @param int $start
 * @return string plain text
 */
function pg_dashboard_v2_calendar_time($start)
{
    return get_absolute_time(array('timestamp' => $start, 'type' => 'time', 'timezone_type' => 'site', 'format' => 'plain_text'));
}

function pg_dashboard_v2_card_calendars($user, $period, $compare)
{
    if (!defined('CALENDARS') || (CALENDARS !== true) || (validate_calendars_access($user, true) == false)) {
        return array('status' => 'denied');
    }

    $calendars = array();

    foreach ((array) db_items("SELECT id, name FROM calendars ORDER BY name") as $row) {
        if (validate_calendar_access($row['id']) == true) {
            $calendars[] = $row;
        }
    }

    if (empty($calendars)) {
        return array('status' => 'success', 'data' => array(
            'empty' => lang('There are no calendars, so no calendar events could be displayed.'),
        ));
    }

    $now = time();
    $first = pg_dashboard_v2_week_start($now);
    $last = mktime(0, 0, 0, (int) date('n', $first), (int) date('j', $first) + 34, (int) date('Y', $first));
    $from = date('Y-m-d', $first);
    $to = date('Y-m-d', $last);

    // get_calendar() expands recurrences month by month; five weeks span two
    // or three months.
    $rows = array();
    $month = mktime(0, 0, 0, (int) date('n', $first), 1, (int) date('Y', $first));

    while ($month <= $last) {
        foreach ((array) get_calendar('', $calendars, 'monthly', '', $user, date('m-01-Y', $month), '', '', 'array') as $row) {
            $rows[] = $row;
        }

        $month = mktime(0, 0, 0, (int) date('n', $month) + 1, 1, (int) date('Y', $month));
    }

    $events = pg_dashboard_v2_calendar_occurrences($rows, $from, $to);
    $counts = pg_dashboard_v2_calendar_counts($events, $from, $to);
    $coming = array();
    $today = date('Y-m-d', $now);

    foreach ($events as $event) {
        $all_day = !empty($event['all_day']);
        $start = strtotime($event['event_start_date'] . ' ' . ($all_day ? '00:00:00' : $event['event_start_time']));

        // Still to come: today's all-day events, the timed ones not started;
        // one that began on an earlier day is marked on its days only.
        if (($event['event_start_date'] < $today) || (!$all_day && ($start < $now))) {
            continue;
        }

        $coming[] = array(
            'sort' => $start,
            'date' => pg_dashboard_v2_short_date($start),
            'text' => (string) $event['name'],
            'note' => $all_day
                ? lang('All day')
                : pg_dashboard_v2_calendar_time($start),
            'url'  => pg_dashboard_v2_calendar_event_url($event, $user),
        );
    }

    usort($coming, function ($a, $b) {
        return $a['sort'] - $b['sort'];
    });

    $coming = array_slice($coming, 0, 3);

    foreach ($coming as $key => $item) {
        unset($coming[$key]['sort']);
    }

    $range = pg_date_day_month($first) . ' – ' . pg_date_day_month($last);

    return array('status' => 'success', 'data' => array(
        'range'    => $range,
        'count'    => (count($calendars) === 1)
            ? lang('One calendar')
            : lang(array('string' => '{var:1} calendars', 'vars' => pg_format_number(count($calendars), 0))),
        'weekdays' => array_map(function ($day) {
            return $day['name'];
        }, array_slice(pg_dashboard_v2_days($first, 7, array(), $now), 0, 7)),
        'days'     => pg_dashboard_v2_days($first, 35, $counts, $now),
        'items'    => $coming,
        'none'     => lang('No events coming up.'),
        'url'      => 'calendars.php',
        'url_text' => lang('Go to calendars'),
    ));
}
