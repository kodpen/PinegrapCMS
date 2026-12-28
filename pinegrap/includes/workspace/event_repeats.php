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
