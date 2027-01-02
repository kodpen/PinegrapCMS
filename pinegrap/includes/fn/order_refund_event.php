<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The order.refunded event: money given back on an order, told once for each
 * booking, and money that came back to the shop, told with an amount below 0.
 *
 * Whoever changes orders.refunded_amount announces it here, so the sum of the
 * amounts told is the order's refunded amount.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * What order.refunded carries. id is the order's, as in every order.* event.
 * Pure.
 *
 * @param array $order     id, order_number and refunded_amount (after the
 *                         booking) of an orders row
 * @param int   $amount    this booking, minor units; below 0 for money that
 *                         came back to the shop
 * @param array $units     order item id => quantity, empty when the booking
 *                         names no line
 * @param int   $return_id 0 when it did not come through a return
 * @return array
 */
function pg_order_refund_event_payload(array $order, $amount, array $units = array(), $return_id = 0)
{
    $items = array();

    foreach ($units as $item_id => $quantity) {
        if (((int) $item_id > 0) && ((int) $quantity > 0)) {
            $items[] = array('order_item_id' => (int) $item_id, 'quantity' => (int) $quantity);
        }
    }

    return array(
        'id'              => (int) $order['id'],
        'order_number'    => (string) $order['order_number'],
        'amount'          => (int) $amount,
        'refunded_amount' => (int) $order['refunded_amount'],
        'return_id'       => ((int) $return_id > 0) ? (int) $return_id : null,
        'items'           => $items,
    );
}

/**
 * Announces a booking on orders.refunded_amount. Called once it is committed
 * and while the order's payment refund lock is still held: the refunded
 * amount read here is then the one this booking left, and two bookings are
 * told in the order they were made. The event is queued, never sent here.
 *
 * @param int   $order_id
 * @param int   $amount    as pg_order_refund_event_payload(); 0 tells nothing
 * @param array $units     order item id => quantity
 * @param int   $return_id
 * @return void
 */
function pg_order_refund_announce($order_id, $amount, array $units = array(), $return_id = 0)
{
    if ((int) $amount === 0) {
        return;
    }

    $order = db_item("SELECT id, order_number, COALESCE(refunded_amount, 0) AS refunded_amount FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || !$order) {
        return;
    }

    pg_announce('order.refunded', pg_order_refund_event_payload($order, $amount, $units, $return_id), array('listeners' => false));
}

/**
 * The lines a booked refund was for, for one that came back or was sent
 * again: its return's, else those its order_refunds row notes.
 *
 * @param array $attempt order_refund_attempts row: order_refund_id, return_id
 * @return array order item id => quantity, empty when it names none
 */
function pg_order_refund_attempt_units(array $attempt)
{
    if ((int) $attempt['return_id'] > 0) {
        $return = pg_return_load((int) $attempt['return_id']);

        return is_array($return) ? pg_order_refund_return_units($return) : array();
    }

    return pg_schema_has('order_refunds', 'notes')
        ? pg_credit_points_screen_noted(array((string) db_value("SELECT notes FROM order_refunds WHERE id = '" . (int) $attempt['order_refund_id'] . "'")))
        : array();
}

/**
 * A return's lines. Pure.
 *
 * @param array $return pg_return_load()
 * @return array order item id => quantity
 */
function pg_order_refund_return_units(array $return)
{
    $units = array();

    foreach ((array) ($return['items'] ?? array()) as $item) {
        $units[(int) $item['order_item_id']] = ($units[(int) $item['order_item_id']] ?? 0) + (int) $item['quantity'];
    }

    return $units;
}
