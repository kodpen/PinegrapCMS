<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders that held a place of a calendar event when it was deleted. An
 * order line keeps only the event's id, so once the event is gone no screen
 * can tell whose order was for it: its numbers are read before the delete,
 * shown to whoever deletes and kept in the Site Log.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');

/** The most order numbers the message on the screen lists. */
const PG_CALENDAR_EVENT_ORDERS_SHOWN = 30;

/**
 * The orders that hold a place on a date not over yet, each once, in the
 * order the rows come. Pure.
 *
 * @param array $holders pg_calendar_event_notice_holders()
 * @param array $side    pg_calendar_event_notice_side()
 * @param int   $now
 * @return int[]
 */
function pg_calendar_event_orders_ahead(array $holders, array $side, $now)
{
    $orders = array();

    foreach ($holders as $holder) {
        foreach (pg_calendar_event_notice_held($side, (int) $holder['recurrence_number']) as $window) {
            if ($window[1] >= $now) {
                $orders[(int) $holder['order_id']] = true;
                break;
            }
        }
    }

    return array_keys($orders);
}

/**
 * The numbers of the orders that hold a place of an event on a date still to
 * come. Asked before the event is deleted.
 *
 * @param int $event_id
 * @return string[]
 */
function pg_calendar_event_orders_reserved($event_id)
{
    if (defined('ECOMMERCE') && (ECOMMERCE != true)) {
        return array();
    }

    $holders = pg_calendar_event_notice_holders($event_id);
    $orders = $holders ? pg_calendar_event_orders_ahead($holders, pg_calendar_event_notice_side($event_id), time()) : array();

    if (!$orders) {
        return array();
    }

    return array_map('strval', (array) db_values(
        "SELECT order_number FROM orders WHERE id IN (" . implode(', ', $orders) . ") ORDER BY id"));
}

/**
 * Order numbers as one text: "#1001, #1004". Pure.
 *
 * @param string[] $numbers
 * @param int      $most    how many to write before "…", 0 for all
 * @return string
 */
function pg_calendar_event_orders_list(array $numbers, $most = 0)
{
    $shown = ($most > 0) ? array_slice($numbers, 0, $most) : $numbers;

    return ($shown ? '#' . implode(', #', $shown) : '') . ((count($numbers) > count($shown)) ? ' …' : '');
}

/**
 * Keeps the numbers of a deleted event's orders in the Site Log and answers
 * with the sentence for whoever deleted it.
 *
 * @param string   $name     the event's name
 * @param string[] $numbers  pg_calendar_event_orders_reserved()
 * @param string   $log_user
 * @return string plain text, '' when nobody held a place
 */
function pg_calendar_event_orders_kept($name, array $numbers, $log_user)
{
    if (!$numbers) {
        return '';
    }

    log_activity(lang(array(
        'string' => 'Event ({var:1}) was deleted while these orders held places on it: {var:2}.',
        'vars'   => array($name, pg_calendar_event_orders_list($numbers)),
    )), $log_user);

    return lang(array(
        'string' => 'Orders that held places on the deleted event: {var:1}. The Site Log keeps this list.',
        'vars'   => array(pg_calendar_event_orders_list($numbers, PG_CALENDAR_EVENT_ORDERS_SHOWN)),
    ));
}
