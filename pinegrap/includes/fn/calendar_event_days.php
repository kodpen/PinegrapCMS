<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The dates a repeating calendar event takes place on, as one sentence for a
 * reader that has no calendar in front of it: the external API's repeat rule
 * and the reads of an assistant. The dates are those of the calendar's own
 * walk (pg_calendar_event_dates()), less the ones removed from the calendar.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most dates the sentence lists; of a longer series it names the first and the last. */
const PG_CALENDAR_EVENT_DAYS_LISTED = 12;

/**
 * The most repeats whose dates are worked out. The event form takes 999; a
 * larger count stored before that limit is told as a number alone.
 */
const PG_CALENDAR_EVENT_DAYS_WALKED = 2000;

/**
 * How a stored event repeats and on which dates it takes place. Pure.
 *
 * @param array $event   calendar_events row: start_time, recurrence,
 *                       recurrence_number, recurrence_type,
 *                       recurrence_month_type, recurrence_day_sun..sat
 * @param array $removed the numbers removed from the calendar
 *                       (calendar_event_exceptions), 0 for the first date
 * @return array|null null for an event that does not repeat or has no start, else rule (day,
 *                    weekdays, week, month, month_weekday or year), weekdays
 *                    (sun..sat, the chosen ones), start (the stored first
 *                    date), dates (Y-m-d; null when the count is too large
 *                    to work them out), count and removed
 */
function pg_calendar_event_days_facts(array $event, array $removed)
{
    if ((int) ($event['recurrence'] ?? 0) !== 1) {
        return null;
    }

    $type = (string) ($event['recurrence_type'] ?? '');
    $repeats = pg_calendar_repeat_count($event['recurrence_number'] ?? 0, $type);

    $start = substr((string) ($event['start_time'] ?? ''), 0, 10);

    if (($repeats === 0) || ((int) $start === 0)) {
        return null;
    }

    $weekdays = ($type === 'day') ? array_keys(array_filter(pg_calendar_event_repeat_days($event))) : array();
    $rule = $type;

    if (($type === 'day') && (count($weekdays) < 7)) {
        $rule = 'weekdays';
    } elseif (($type === 'month') && ((string) ($event['recurrence_month_type'] ?? '') === 'day_of_the_week')) {
        $rule = 'month_weekday';
    }

    $facts = array('rule' => $rule, 'weekdays' => $weekdays, 'start' => $start, 'dates' => null, 'count' => $repeats + 1, 'removed' => 0);

    if ($repeats > PG_CALENDAR_EVENT_DAYS_WALKED) {
        return $facts;
    }

    $all = pg_calendar_event_dates($event, $facts['start']);
    $left = array_diff_key($all, array_flip(array_map('intval', $removed)));

    return array('dates' => array_values($left), 'count' => count($left), 'removed' => count($all) - count($left)) + $facts;
}

/**
 * The sentence an API client or a model reads: the rule, how many dates the
 * event has, the dates or the first and the last of them, and what the start
 * and the end beside it stand for. English, as the rest of what they read.
 * Pure.
 *
 * @param array $event   as pg_calendar_event_days_facts() takes it
 * @param array $removed
 * @return string '' for an event that does not repeat
 */
function pg_calendar_event_days_told(array $event, array $removed)
{
    $facts = pg_calendar_event_days_facts($event, $removed);

    if ($facts === null) {
        return '';
    }

    $rules = array(
        'day'           => 'daily',
        'weekdays'      => 'daily on ' . implode(', ', array_map('ucfirst', $facts['weekdays'])),
        'week'          => 'weekly',
        'month'         => 'monthly',
        'month_weekday' => 'monthly on the same weekday of the month',
        'year'          => 'yearly',
    );
    $told = 'Repeats ' . $rules[$facts['rule']] . ': ';
    $dates = $facts['dates'];

    if ($dates === null) {
        $told .= $facts['count'] . ' dates in all, less those removed, counted from ' . $facts['start'] . '.';
    } elseif (!$dates) {
        return $told . 'every date was removed from the calendar, so it takes place on none.';
    } else {
        $told .= $facts['count'] . (($facts['count'] === 1) ? ' date' : ' dates') . ' in all, '
            . ((count($dates) <= PG_CALENDAR_EVENT_DAYS_LISTED) ? implode(', ', $dates) : 'the first on ' . $dates[0] . ', the last on ' . end($dates)) . '.';
    }

    if ($facts['removed'] > 0) {
        $told .= ' ' . $facts['removed'] . ' more ' . (($facts['removed'] === 1) ? 'was' : 'were') . ' removed from the calendar and ' . (($facts['removed'] === 1) ? 'is' : 'are') . ' not counted.';
    }

    $first = (($dates === null) || ($dates[0] === $facts['start'])) ? 'the first date' : $facts['start'] . ', which was removed';

    return $told . ' The start and the end given are those of ' . $first . '; a change of them applies to every date.';
}

/**
 * The dates of a repeating event that touch a range of time: its first date
 * and the later ones alike, the removed ones left out. A date of several days
 * touches it with each day it covers; a timed one that ends at midnight is
 * over the day before. Of a count too large to work out
 * (PG_CALENDAR_EVENT_DAYS_WALKED) the first date alone is looked at. Pure but
 * for the clock's time zone.
 *
 * @param array $event   as pg_calendar_event_days_facts() takes it, with
 *                       end_time and all_day
 * @param array $removed the numbers removed from the calendar
 * @param int   $start   timestamp, 0 when open
 * @param int   $end     timestamp, exclusive, 0 when open
 * @return array[] the date's number (0 for the first) => array(first day,
 *                 last day), Y-m-d; empty for an event that does not repeat
 */
function pg_calendar_event_days_between(array $event, array $removed, $start, $end)
{
    $repeats = pg_calendar_repeat_count($event['recurrence_number'] ?? 0, $event['recurrence_type'] ?? '');
    $first = substr((string) ($event['start_time'] ?? ''), 0, 10);

    if (((int) ($event['recurrence'] ?? 0) !== 1) || ($repeats === 0) || ((int) $first === 0)) {
        return array();
    }

    $dates = ($repeats > PG_CALENDAR_EVENT_DAYS_WALKED)
        ? array($first)
        : pg_calendar_event_dates($event, $first, ($end > 0) ? date('Y-m-d', $end - 1) : null);
    $whole_days = ((int) ($event['all_day'] ?? 0) === 1);
    $found = array();

    // A date this far before the range is over before it, whatever a clock
    // change does: its times need not be worked out.
    $length = pg_calendar_occurrence_window($first, (string) $event['start_time'], (string) ($event['end_time'] ?? ''));
    $over = ($start > 0) ? date('Y-m-d', $start - ($length[1] - $length[0]) - 3 * 86400) : '';

    // Nor those of a date that ends on its own day, well inside the range.
    $one_day = ($length[1] < strtotime($first . ' 23:59:59') + 1);
    $inside = array(($start > 0) ? date('Y-m-d', $start) : '', ($end > 0) ? date('Y-m-d', $end - 1) : '9999-12-31');

    foreach (array_diff_key($dates, array_flip(array_map('intval', $removed))) as $number => $date) {
        if (strcmp($date, $over) < 0) {
            continue;
        }

        if ($one_day && (strcmp($date, $inside[0]) > 0) && (strcmp($date, $inside[1]) < 0)) {
            $found[(int) $number] = array($date, $date);
            continue;
        }

        list($from, $to) = pg_calendar_occurrence_window($date, (string) $event['start_time'], (string) ($event['end_time'] ?? ''));

        // The last moment that belongs to it.
        $last = $whole_days ? $to : max($from, $to - 1);

        if ((($start <= 0) || ($last >= $start)) && (($end <= 0) || ($from < $end))) {
            $found[(int) $number] = array($date, date('Y-m-d', $last));
        }
    }

    return $found;
}

/**
 * A date with its day of the week, "2027-01-04 (Monday)": a model that is
 * given the date alone works the day out itself, and not always right.
 * English, as the sentences it stands in. Pure.
 *
 * @param string $date Y-m-d
 * @return string
 */
function pg_calendar_event_day_named($date)
{
    return $date . ' (' . gmdate('l', (int) strtotime($date . ' 12:00:00 UTC')) . ')';
}

/**
 * The sentence a model reads of the dates on the days it asked for, beside
 * pg_calendar_event_days_told(). English. Pure.
 *
 * @param array[] $days   pg_calendar_event_days_between()
 * @param bool    $walked false for a count too large to work out, of which
 *                        the first date alone was looked at
 * @return string '' for no date
 */
function pg_calendar_event_days_between_told(array $days, $walked = true)
{
    if (!$days) {
        return '';
    }

    $dates = array_values(array_map(function ($day) {
        return pg_calendar_event_day_named($day[0]) . (($day[0] === $day[1]) ? '' : ' to ' . pg_calendar_event_day_named($day[1]));
    }, $days));

    return 'On the days asked for it takes place on '
        . ((count($dates) <= PG_CALENDAR_EVENT_DAYS_LISTED) ? implode(', ', $dates) : count($dates) . ' dates, the first on ' . $dates[0] . ', the last on ' . end($dates))
        . '. Name these as the dates asked for; the start given is that of its first date.'
        . ($walked ? '' : ' It has too many dates to work out: which others are on these days is not known.');
}

/**
 * The SQL condition of a calendar event that has more than one date. Pure.
 *
 * @return string
 */
function pg_calendar_event_repeats_sql()
{
    return "(recurrence = 1 AND recurrence_number > 0 AND recurrence_type <> '')";
}

/**
 * The SQL condition of a repeating calendar event that can still be running
 * at a moment: its latest possible end is at or after it. That end is never
 * too early (a daily repeat on some days of the week takes a week for that
 * many repeats, a monthly one may fall later in its month), so which dates
 * there are is left to pg_calendar_event_days_between(). A count that is not
 * walked reaches no further than the first date. Pure.
 *
 * @param int $start timestamp
 * @return string
 */
function pg_calendar_event_reaches_sql($start)
{
    $ends = 'GREATEST(start_time, end_time)';
    $weekdays = array('recurrence_day_sun', 'recurrence_day_mon', 'recurrence_day_tue', 'recurrence_day_wed', 'recurrence_day_thu', 'recurrence_day_fri', 'recurrence_day_sat');

    return "CASE WHEN recurrence_number > " . PG_CALENDAR_EVENT_DAYS_WALKED . " THEN " . $ends . "
            WHEN recurrence_type = 'day' THEN DATE_ADD(" . $ends . ", INTERVAL CEIL(recurrence_number / GREATEST(1, " . implode(' + ', $weekdays) . ")) * 7 DAY)
            WHEN recurrence_type = 'week' THEN DATE_ADD(" . $ends . ", INTERVAL recurrence_number * 7 DAY)
            WHEN recurrence_type = 'month' THEN DATE_ADD(" . $ends . ", INTERVAL recurrence_number + 1 MONTH)
            ELSE DATE_ADD(" . $ends . ", INTERVAL recurrence_number * 12 + 1 MONTH) END >= '" . date('Y-m-d H:i:s', (int) $start) . "'";
}
