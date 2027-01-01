<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The event places of an order that is deleted without having been cancelled.
 * Its tickets go with it, so its guests are let in no more and its places are
 * free again, as after a cancel: first for the date's orders sold without
 * one, then for sale, and the waiting list is told. With Tickets off a cancel
 * gives no place back, and neither does a deletion. Loaded by
 * delete_order.php.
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
 * What a deletion gives back, read before the order's rows go. A cart took no
 * place and a cancelled order gave its places back.
 *
 * @param int    $order_id
 * @param string $order_number
 * @return array places: list of array(event id, date, places, order item id);
 *               dates: the dates a kind's most per date opens; order
 */
function pg_order_delete_places_held($order_id, $order_number)
{
    $order_id = (int) $order_id;
    $held = array('places' => array(), 'dates' => array(), 'order' => array('order_id' => $order_id, 'order_number' => (string) $order_number));
    $status = (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'");

    if (!in_array($status, array('complete', 'exported'), true) || !pg_order_event_places_on()) {
        return $held;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    $asked = pg_order_event_places_lines($order_id);

    if (!$asked) {
        return $held;
    }

    $lines = pg_reservation_lines_to_open($asked, pg_event_tickets_refunded_units($order_id));
    $held['dates'] = pg_event_kind_dates_freed($asked);

    foreach (pg_order_event_places($lines, true) as $place) {
        $held['places'][] = array($place[0], $place[1], $place[2], pg_reservation_giving_line($lines, $place));
    }

    return $held;
}

/**
 * Gives the places back. Called once the order itself is gone, so it no
 * longer counts among the date's orders.
 *
 * @param array $held pg_order_delete_places_held()
 * @return int the dates that have a place again
 */
function pg_order_delete_places_back(array $held)
{
    $freed = $held['dates'];

    foreach ($held['places'] as $place) {
        list($event_id, $date, $places, $order_item_id) = $place;

        // The order that gets a place names the deleted one.
        pg_reservation_line_order($order_item_id, $held['order']);

        if (pg_reservation_spots_write($event_id, $date, 'give', $places, 0, $had, $order_item_id) && !in_array(array($event_id, $date), $freed, true)) {
            $freed[] = array($event_id, $date);
        }
    }

    if ($freed && function_exists('pg_stock_notify_event_freed')) {
        pg_stock_notify_event_freed($freed);
    }

    return count($freed);
}
