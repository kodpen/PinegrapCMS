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
