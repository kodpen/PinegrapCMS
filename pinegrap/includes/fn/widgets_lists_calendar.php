<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the calendar view's month and week grid as
// lists (widgets_lists.php), so a designer builds the grid from elements of
// their own instead of the server-built month_grid section:
//
//   calendar.weekdays  the seven column heads, in the widget's week order;
//   calendar.weeks     the weeks the grid shows (a month: four to six);
//   calendar.days      the days of one week, or of the whole grid;
//   calendar.events    the events of one day, an event lasting several days
//                      on each of them.
//
// A grid nests them: weeks > days > events. The first three read
// ^^__week_key^^: 0 outside a weeks list (the static value: the whole
// grid), the week's number in the grid inside one, so a days list there
// lists that week's days; an events list reads its day's ^^__day_key^^
// (Ymd). The renderer
// publishes the rows (_render_system_widget_calendar_view()); the monthly
// and weekly views fill them, the upcoming view has none; the daily view
// gives the seven days of its strip and the events of its day alone. Days of the
// neighbouring months pad the first and last week of a month and hold no
// events, as in the classic grid.
//
// Loaded by functions.php through require_once, never on its own.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The calendar sources, in pg_sw_list_sources()'s shape. The events list
// carries the calendar's own event tokens, so an element bound in the event
// loop binds the same way in the grid.
function pg_sw_list_calendar_sources()
{
    return array(
        'calendar.weekdays' => array(
            'family'       => 'calendar',
            'key'          => '__week_key',
            'label'        => lang('Days of the week'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__weekday_name', lang('Day name')),
                array('__weekday_short', lang('Short day name')),
            ),
        ),
        'calendar.weeks' => array(
            'family'       => 'calendar',
            'key'          => '__week_key',
            'label'        => lang('Weeks of the calendar'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__week_key', lang('Week in the calendar')),
                array('__week_number', lang('Week number')),
            ),
        ),
        'calendar.days' => array(
            'family'       => 'calendar',
            'key'          => '__week_key',
            'label'        => lang('Days of the calendar'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__day_key', lang('Day key')),
                array('__day_number', lang('Day number')),
                array('__day_date', lang('Date')),
                array('__day_weekday', lang('Weekday')),
                array('__day_is_today', lang('Today (1 or empty)')),
                array('__day_is_outside', lang('Day of another month (1 or empty)')),
                array('__day_event_count', lang('Number of events')),
                array('__day_weekday_short', lang('Short day name')),
                array('__day_long_date', lang('Date with the day of the week')),
                array('__day_url', lang('Address that opens the day')),
                array('__day_is_picked', lang('The day shown (1 or empty)')),
            ),
        ),
        'calendar.events' => array(
            'family'       => 'calendar',
            'key'          => '__day_key',
            'label'        => lang('Events of the day'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__event_title', lang('Event title')),
                array('__event_url', lang('Event detail URL')),
                array('__event_excerpt', lang('Event summary')),
                array('__event_date', lang('Event date')),
                array('__event_day', lang('Day of the month')),
                array('__event_month', lang('Month name')),
                array('__event_weekday', lang('Day of the week')),
                array('__event_time', lang('Start time')),
                array('__event_end_time', lang('End time')),
                array('__event_time_range', lang('Time range ("All day" for all-day events)')),
                array('__event_date_range', lang('Full date and time range')),
                array('__event_location', lang('Location')),
                array('__event_calendar_names', lang('Calendars')),
                array('__event_is_all_day', lang('All-day event (1 or empty)')),
                array('__event_ical_url', lang('Add to my calendar — .ics file (href)')),
                array('__event_places_text', lang('Places left in words ("12 left" or "Full")')),
                array('__event_is_full', lang('Full (1 or empty)')),
                array('__event_is_bookable', lang('Can be reserved now (1 or empty)')),
                array('__event_began_earlier', lang('Began on an earlier day (1 or empty)')),
            ),
        ),
    );
}

// The tokens that hold an address on the event's own page: both are empty
// where the site has no such page, and a link to either is then drawn as text
// (pg_sw_lists_unlink()), by the event loop and by the events list.
function pg_sw_calendar_event_addresses()
{
    return array('__event_url', '__event_ical_url');
}

// The English day names from the first day of the week ('monday' or
// 'sunday').
function _pg_sw_list_calendar_day_names($week_start)
{
    return ($week_start === 'sunday')
        ? array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday')
        : array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday');
}

// The midnights of the calendar days from $start's day to $end's, at most
// $max of them. Each day is made from its date, not by adding a day to the
// one before: where clocks jump forward at midnight (America/Santiago,
// Asia/Beirut) that day starts at 01:00, a step of a day keeps the hour,
// and every later day would pass the closing midnight, losing the last.
function pg_sw_calendar_grid_days($start, $end, $max)
{
    $last = date('Ymd', (int)$end);
    $y = (int)date('Y', (int)$start);
    $m = (int)date('n', (int)$start);
    $d = (int)date('j', (int)$start);
    $days = array();
    for ($i = 0; $i < (int)$max; $i++) {
        $ts = mktime(0, 0, 0, $m, $d + $i, $y);
        if (date('Ymd', $ts) > $last) break;
        $days[] = $ts;
    }
    return $days;
}

// The first day the monthly and weekly views read back to (Y-m-d): an
// occurrence starting up to 62 days (two months) before the range's first
// day $first_day is read, so one that runs into the range is shown there.
// Made from the date, so a clock change does not move it.
function pg_sw_calendar_lookback_day($first_day)
{
    $ts = strtotime((string)$first_day . ' 12:00:00');
    return date('Y-m-d', mktime(12, 0, 0, (int)date('n', $ts), (int)date('j', $ts) - 62, (int)date('Y', $ts)));
}

// The last day (Y-m-d) of an occurrence starting on $start_date and ending
// at $end_ts (false when unknown: its start day). An end at midnight closes
// the day before; never a day before the start.
function pg_sw_calendar_occurrence_last_day($start_date, $end_ts)
{
    $first = date('Y-m-d', strtotime((string)$start_date));
    if (!$end_ts) return $first;
    if (date('H:i:s', (int)$end_ts) === '00:00:00') $end_ts = (int)$end_ts - 1;
    $last = date('Y-m-d', (int)$end_ts);
    return ($last > $first) ? $last : $first;
}

// The events whose times pg_sw_calendar_view_occurrences() needs: those of
// the occurrences starting in the look-back before $first_day, once each.
function pg_sw_calendar_view_earlier_ids($occurrences, $first_day)
{
    $lookback = pg_sw_calendar_lookback_day($first_day);
    $ids = array();
    foreach ((array)$occurrences as $ev) {
        $d = date('Y-m-d', strtotime($ev['event_start_date']));
        if ($d >= $lookback && $d < $first_day) $ids[(int)$ev['id']] = (int)$ev['id'];
    }
    return array_values($ids);
}

// The occurrences a monthly or weekly view lists, from get_calendar()'s rows
// of the months from the look-back to $last_day: those starting in the range
// ($first_day..$last_day, Y-m-d), and before them those starting in the
// look-back whose last day falls in the range or after it, each once, in
// get_calendar()'s order (by start). $event_times: event id => its stored
// start_time and end_time, for the earlier ones only; an earlier occurrence
// whose event is not there stays out (it ends on its start day).
function pg_sw_calendar_view_occurrences($occurrences, $first_day, $last_day, $event_times)
{
    $lookback = pg_sw_calendar_lookback_day($first_day);
    $before = array();
    $within = array();
    $seen = array();
    foreach ((array)$occurrences as $ev) {
        $key = (int)$ev['id'] . '-' . (isset($ev['recurrence_number']) ? (int)$ev['recurrence_number'] : 0);
        if (isset($seen[$key])) continue;
        $d = date('Y-m-d', strtotime($ev['event_start_date']));
        if ($d >= $first_day && $d <= $last_day) {
            $seen[$key] = true;
            $within[] = $ev;
            continue;
        }
        if ($d < $lookback || $d >= $first_day || !isset($event_times[(int)$ev['id']])) continue;
        $times = $event_times[(int)$ev['id']];
        list(, $end_ts) = pg_calendar_occurrence_window($d, $times['start_time'], $times['end_time']);
        if (pg_sw_calendar_occurrence_last_day($d, $end_ts) >= $first_day) {
            $seen[$key] = true;
            $before[] = $ev;
        }
    }
    return array_merge($before, $within);
}

// The rows of the calendar lists, as pg_sw_list_publish('calendar') files
// them: source => key => rows (raw values; the pass escapes them once).
// $grid_start and $grid_end are midnights of the first and last day drawn,
// whole weeks; $focus_month (1-12) marks the days of other months, null
// (a week) marks none. $events_by_day: Y-m-d => the event values of
// _pg_sw_calendar_event_values() for each event that day. $today: Y-m-d.
// A grid over more than six weeks is cut at six, as no month needs more.
// $day_url: a function giving the address that opens a day (a midnight), null
// for none. $picked: the one day (Y-m-d) whose events are read, '' when the
// whole grid's are; its strip may start on any day of the week.
function pg_sw_list_calendar_rows($grid_start, $grid_end, $focus_month, $events_by_day, $week_start, $date_format, $today, $day_url = null, $picked = '')
{
    $names = _pg_sw_list_calendar_day_names($week_start);
    if ($picked !== '') {
        $names = array();
        foreach (pg_sw_calendar_grid_days($grid_start, $grid_end, 7) as $ts) $names[] = date('l', $ts);
        $week_start = strtolower($names[0]);
    }
    $weekdays = array();
    foreach ($names as $name) {
        // The dictionary's own short names (Pzt, Cmt …), as the classic
        // grid's heads: three letters of the long name would make Pazartesi
        // and Pazar the same.
        $weekdays[] = array('__weekday_name' => lang($name), '__weekday_short' => lang(substr($name, 0, 3)));
    }

    $weeks  = array();
    $days   = array(0 => array());
    $events = array();
    foreach (pg_sw_calendar_grid_days($grid_start, $grid_end, 42) as $i => $ts) {
        $week = intdiv($i, 7) + 1;
        if ($i % 7 === 0) {
            // The ISO week of the week's Monday: a Sunday-first week's
            // Sunday still belongs to the week before.
            // A Saturday-first week's Saturday does too.
            $to_monday = array('sunday' => 1, 'saturday' => 2);
            $monday  = isset($to_monday[$week_start]) ? strtotime('+' . $to_monday[$week_start] . ' day', $ts) : $ts;
            $weeks[] = array('__week_key' => (string)$week, '__week_number' => (string)(int)date('W', $monday));
            $days[$week] = array();
        }
        $key     = date('Y-m-d', $ts);
        $day_key = (int)date('Ymd', $ts);
        $outside = ($focus_month !== null && (int)date('n', $ts) !== (int)$focus_month);
        $list    = array();
        if (!$outside && isset($events_by_day[$key]) && is_array($events_by_day[$key])) {
            foreach ($events_by_day[$key] as $vals) {
                // As the event loop draws it: an event without a page is
                // text, not a link.
                if (isset($vals['__event_url']) && $vals['__event_url'] === '') $vals['unlinked'] = pg_sw_calendar_event_addresses();
                $list[] = $vals;
            }
        }
        if ($list) $events[$day_key] = $list;
        $row = array(
            '__day_key'         => (string)$day_key,
            '__day_number'      => date('j', $ts),
            '__day_date'        => _pg_sw_short_date($ts, $date_format),
            '__day_weekday'     => lang(date('l', $ts)),
            '__day_is_today'    => ($key === $today) ? '1' : '',
            '__day_is_outside'  => $outside ? '1' : '',
            // The other days of a strip are not read.
            '__day_event_count' => ($picked !== '' && $key !== $picked) ? '' : (string)count($list),
            '__day_weekday_short' => lang(substr(date('l', $ts), 0, 3)),
            '__day_long_date'   => _pg_sw_long_date($ts),
            '__day_url'         => $day_url ? (string)$day_url($ts) : '',
            '__day_is_picked'   => ($picked !== '' && $key === $picked) ? '1' : '',
        );
        $days[$week][] = $row;
        $days[0][]     = $row;
    }

    return array(
        'calendar.weekdays' => array(0 => $weekdays),
        'calendar.weeks'    => array(0 => $weeks),
        'calendar.days'     => $days,
        'calendar.events'   => $events,
    );
}
