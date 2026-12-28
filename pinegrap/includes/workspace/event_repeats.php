<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what is said of a calendar event that repeats: beside the
 * fields an assistant reads, which hold the start and the end of its first
 * date alone, and on the card of a change that gives it another start or
 * end or deletes it, which reaches every date
 * (includes/fn/calendar_event_days.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_days.php');

/**
 * The dates removed from the calendar, by event.
 *
 * @param int[] $ids
 * @return array[] an event's id => the numbers of its removed dates; none for
 *                 an event that has all its dates
 */
function ws_event_repeats_removed($ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));
    $removed = array();

    if ($ids) {
        foreach ((array) db_items("SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id IN (" . implode(', ', $ids) . ")") as $exception) {
            $removed[(int) $exception['calendar_event_id']][] = (int) $exception['recurrence_number'];
        }
    }

    return $removed;
}

/**
 * What an assistant is told of the dates of the events it reads.
 *
 * @param array[] $rows calendar_events rows
 * @return string[] an event's id => the sentence, the repeating ones only
 */
function ws_event_repeats_told($rows)
{
    $repeating = array();

    foreach ((array) $rows as $row) {
        if ((int) ($row['recurrence'] ?? 0) === 1) {
            $repeating[(int) $row['id']] = $row;
        }
    }

    if (!$repeating) {
        return array();
    }

    $removed = ws_event_repeats_removed(array_keys($repeating));
    $told = array();

    foreach ($repeating as $id => $row) {
        $told[$id] = pg_calendar_event_days_told($row, $removed[$id] ?? array());
    }

    return array_filter($told, 'strlen');
}

/**
 * ws_event_repeats_told() by the events' ids.
 *
 * @param int[] $ids
 * @return string[] an event's id => the sentence, the repeating ones only
 */
function ws_event_repeats_of($ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));

    return $ids ? ws_event_repeats_told(db_items("SELECT * FROM calendar_events WHERE id IN (" . implode(', ', $ids) . ") AND recurrence = 1")) : array();
}

/**
 * What the card of a new start or end says of the dates the event has once
 * it is applied, by the calendar's own walk from the new start: every date of
 * a short series, else how many, the first and the last. Pure.
 *
 * @param array  $record  calendar_events row as stored
 * @param string $start   the new start, Y-m-d H:i:s
 * @param array  $removed the numbers removed from the calendar now
 * @param bool   $clears  whether the write puts those back
 *                        (ws_change_calendar_event_clears_dates())
 * @return string '' when it has one date, or too many to work out
 */
function ws_event_repeats_move_result($record, $start, $removed, $clears)
{
    $facts = pg_calendar_event_days_facts(array('start_time' => (string) $start) + (array) $record, $clears ? array() : (array) $removed);

    if (($facts === null) || ($facts['dates'] === null) || ($facts['count'] < 2)) {
        return '';
    }

    if (!$clears) {
        return lang('Its dates stay the same.');
    }

    $dates = $facts['dates'];

    if ($facts['count'] <= PG_CALENDAR_EVENT_DAYS_LISTED) {
        return lang(array('string' => 'After the change it has {var:1} dates: {var:2}.', 'vars' => array($facts['count'], implode(', ', array_map('ws_customer_date_text', $dates)))));
    }

    return lang(array('string' => 'After the change it has {var:1} dates, the first on {var:2}, the last on {var:3}.', 'vars' => array($facts['count'], ws_customer_date_text($dates[0]), ws_customer_date_text(end($dates)))));
}

/**
 * The new days of the dates that take place again once a move is applied. Pure.
 *
 * @param array  $record  calendar_events row as stored
 * @param string $start   the new start, Y-m-d H:i:s
 * @param array  $removed the numbers the move puts back
 * @return string '' for none, for more than a list takes, or when the dates
 *                are too many to work out
 */
function ws_event_repeats_back_said($record, $start, $removed)
{
    $facts = pg_calendar_event_days_facts(array('start_time' => (string) $start) + (array) $record, array());

    if (($facts === null) || ($facts['dates'] === null)) {
        return '';
    }

    // With none removed the dates stand under their own numbers.
    $back = array_intersect_key($facts['dates'], array_flip(array_map('intval', (array) $removed)));

    if (!$back || (count($back) > PG_CALENDAR_EVENT_DAYS_LISTED)) {
        return '';
    }

    $days = implode(', ', array_map('ws_customer_date_text', $back));

    return (count($back) === 1)
        ? lang(array('string' => 'The date that is no longer cancelled falls on {var:1}.', 'vars' => $days))
        : lang(array('string' => 'The dates that are no longer cancelled fall on {var:1}.', 'vars' => $days));
}

/**
 * What the card of a new start or end says of the event's other dates: the
 * rule, how many dates it has now and the last of them. Pure.
 *
 * @param array $record  calendar_events row as stored
 * @param array $removed the numbers removed from the calendar
 * @return string '' when it has no other date
 */
function ws_event_repeats_move_said($record, $removed)
{
    $facts = pg_calendar_event_days_facts((array) $record, (array) $removed);

    if (($facts === null) || ($facts['count'] < 2)) {
        return '';
    }

    if ($facts['dates'] === null) {
        return lang('This event repeats, and the change applies to all its dates.');
    }

    $vars = array($facts['count'], ws_customer_date_text(end($facts['dates'])));

    switch ($facts['rule']) {
        case 'day':
            return lang(array('string' => 'This event repeats daily: {var:1} dates in all, the last now on {var:2}. The change applies to all of them.', 'vars' => $vars));

        case 'weekdays':
            return lang(array('string' => 'This event repeats on chosen days of the week: {var:1} dates in all, the last now on {var:2}. The change applies to all of them.', 'vars' => $vars));

        case 'week':
            return lang(array('string' => 'This event repeats weekly: {var:1} dates in all, the last now on {var:2}. The change applies to all of them.', 'vars' => $vars));

        case 'year':
            return lang(array('string' => 'This event repeats yearly: {var:1} dates in all, the last now on {var:2}. The change applies to all of them.', 'vars' => $vars));
    }

    return lang(array('string' => 'This event repeats monthly: {var:1} dates in all, the last now on {var:2}. The change applies to all of them.', 'vars' => $vars));
}

/**
 * What the card of a deletion says of the event's other dates: that they go
 * with it, how many there are now and the last of them. Pure.
 *
 * @param array $record  calendar_events row as stored
 * @param array $removed the numbers removed from the calendar
 * @return string '' when it has no other date
 */
function ws_event_repeats_delete_said($record, $removed)
{
    $facts = pg_calendar_event_days_facts((array) $record, (array) $removed);

    if (($facts === null) || ($facts['count'] < 2)) {
        return '';
    }

    if ($facts['dates'] === null) {
        return lang('This event repeats, and all its dates are deleted.');
    }

    return lang(array('string' => 'This event repeats: all its {var:1} dates are deleted, the last now on {var:2}.', 'vars' => array($facts['count'], ws_customer_date_text(end($facts['dates'])))));
}

/**
 * ws_event_repeats_delete_said() of a stored event.
 *
 * @param int $event_id
 * @return string '' for an event of one date, or one that is gone
 */
function ws_event_repeats_delete_warning($event_id)
{
    $record = db_item("SELECT * FROM calendar_events WHERE id = '" . (int) $event_id . "' AND recurrence = 1");

    return is_array($record) ? ws_event_repeats_delete_said($record, ws_event_repeats_removed(array($event_id))[(int) $event_id] ?? array()) : '';
}
