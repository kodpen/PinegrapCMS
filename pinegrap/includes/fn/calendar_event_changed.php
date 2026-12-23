<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A calendar event that changes after places on it were reserved: whether a
 * reserved date still takes place, and the messages that wait for it (the
 * campaign profiles of the "calendar event reserved" action), which
 * are cancelled when their date no longer takes place.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');

/**
 * Whether a reserved date of an event no longer takes place: the event is
 * deleted, the date was removed from the calendar, or the series was cut
 * short before it or no longer repeats. Whole series, reserved on date 0,
 * are gone when no date is left. An event that is only unpublished is not
 * gone: the general job unpublishes every old event. Pure.
 *
 * @param array|false|null $event      get_calendar_event() of the date
 * @param int              $number     the reserved date's number
 * @param array            $exceptions the event's removed date numbers
 * @return bool
 */
function pg_calendar_event_date_gone($event, $number, array $exceptions)
{
    if (!is_array($event)) {
        return true;
    }

    $number = max(0, (int) $number);

    if ((int) ($event['recurrence'] ?? 0) !== 1) {
        return $number > 0;
    }

    $dates = pg_event_ticket_series_numbers($event['total_recurrence_number'] ?? 0, $exceptions);

    if (($number === 0) && ((int) ($event['separate_reservations'] ?? 0) !== 1)) {
        return !$dates;
    }

    return !in_array($number, $dates, true);
}

/**
 * pg_calendar_event_date_gone() with the event and its removed dates read.
 *
 * @param int $event_id
 * @param int $number
 * @return bool
 */
function pg_calendar_event_date_gone_now($event_id, $number)
{
    $exceptions = array_map('intval', array_column(
        (array) db_items("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . (int) $event_id . "'"),
        'recurrence_number'));

    return pg_calendar_event_date_gone(get_calendar_event((int) $event_id, (int) $number), $number, $exceptions);
}

/**
 * Cancels the messages that are due for a reserved date that no longer
 * takes place. Asked by the campaign job before it picks recipients, so a
 * date put back before its message is due loses nothing.
 *
 * @param string $log_user
 * @return int how many were cancelled
 */
function pg_calendar_event_messages_cancel_gone($log_user)
{
    $cancelled = 0;

    $dates = (array) db_items(
        "SELECT DISTINCT action_item_id, calendar_event_recurrence_number
        FROM email_campaigns
        WHERE
            (status = 'ready')
            AND (action = 'calendar_event_reserved')
            AND (start_time <= NOW())");

    foreach ($dates as $date) {
        $event_id = (int) $date['action_item_id'];
        $number = (int) $date['calendar_event_recurrence_number'];

        if (!pg_calendar_event_date_gone_now($event_id, $number)) {
            continue;
        }

        $result = db_q(
            "UPDATE email_campaigns
            SET status = 'cancelled', last_modified_user_id = '', last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE
                (status = 'ready')
                AND (action = 'calendar_event_reserved')
                AND (action_item_id = ?)
                AND (calendar_event_recurrence_number = ?)
                AND (start_time <= NOW())",
            array((string) $event_id, (string) $number));
        $count = $result ? (int) mysqli_affected_rows(db::$con) : 0;

        if ($count > 0) {
            $cancelled += $count;
            $name = (string) db_value("SELECT name FROM calendar_events WHERE id = '" . $event_id . "'");

            log_activity(lang(array(
                'string' => '{var:1} message{suffix:1} about the event "{var:2}" cancelled: the reserved date no longer takes place.',
                'vars'   => array($count, ($name !== '') ? $name : lang('Deleted')),
                'suffix' => array(($count === 1) ? '' : 's'),
            )), $log_user);
        }
    }

    return $cancelled;
}
