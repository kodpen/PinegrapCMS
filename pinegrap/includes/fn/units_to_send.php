<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How many units of an order's lines have left the shop and how many are
 * still to send: the one reader of what the order screen, the bulk mark, the
 * parcels, the counter sale and the refunds record about it.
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
 * The units of an order's lines: sent, given back before they were sent, and
 * still to send. Pure.
 *
 * - A counter sale was handed over as it was paid.
 * - Where a shipped quantity was typed, that many left, 0 too; where none
 *   was, all of the line left once its address has a tracking number, and
 *   none before. The orders' Shipped pill reads the same.
 * - Nothing recorded for the line: a new order's units are still here; of an
 *   order older than $waiting_days nobody knows.
 * - ship_date and delivery_date are not read: the checkout fills them in as
 *   an estimate.
 * - A unit refunded without a return never left while an unsent one is
 *   there; a returned one had been sent.
 *
 * @param array $order        type (orders.type), order_date (unix time)
 * @param array $lines        rows of id, quantity, shipped_quantity,
 *                            show_shipped_quantity (a quantity was typed),
 *                            tracked (its address has a tracking number),
 *                            refunded (units the order screen's refunds gave
 *                            back), returned (units of refunded returns)
 * @param int   $now          unix time
 * @param int   $waiting_days how long an order with nothing recorded counts
 *                            as waiting
 * @return array line id => ordered, refunded (before sending), sent,
 *               to_send (ordered less both; 0 when not known), known (bool)
 */
function pg_units_to_send(array $order, array $lines, $now, $waiting_days)
{
    $old = ((int) ($order['order_date'] ?? 0) < (int) $now - (int) $waiting_days * 86400);
    $out = array();

    foreach ($lines as $line) {
        $ordered = max(0, (int) ($line['quantity'] ?? 0));
        $sent = min($ordered, max(0, (int) ($line['shipped_quantity'] ?? 0)));
        $typed = !empty($line['show_shipped_quantity']) || ($sent > 0);
        $known = true;

        if ((string) ($order['type'] ?? '') === 'local') {
            $sent = $ordered;
        } elseif (!$typed) {
            $sent = !empty($line['tracked']) ? $ordered : 0;
            $known = !empty($line['tracked']) || !$old;
        }

        $refunded = min($ordered - $sent, max(0, (int) ($line['refunded'] ?? 0) - max(0, (int) ($line['returned'] ?? 0))));

        $out[(int) $line['id']] = array(
            'ordered'  => $ordered,
            'refunded' => $refunded,
            'sent'     => $sent,
            'to_send'  => $known ? $ordered - $sent - $refunded : 0,
            'known'    => $known,
        );
    }

    return $out;
}

/**
 * pg_units_to_send() of stored orders: their lines in the order (not those
 * saved for later).
 *
 * @param int[]    $order_ids
 * @param int|null $now
 * @return array order id => pg_units_to_send()
 */
function pg_orders_units_to_send(array $order_ids, $now = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');

    $now = ($now === null) ? time() : (int) $now;
    $order_ids = array_filter(array_unique(array_map('intval', $order_ids)), function ($id) {
        return $id > 0;
    });
    $out = array();

    foreach (array_chunk($order_ids, 500) as $chunk) {
        $in = implode(',', $chunk);
        $orders = array();
        $lines = array();

        foreach ((array) db_items("SELECT id, type, order_date FROM orders WHERE id IN (" . $in . ")") as $order) {
            $orders[(int) $order['id']] = $order;
        }

        // An address with a tracking number; a number on no address speaks
        // for the whole order.
        $tracked = array();

        foreach ((array) db_items("SELECT DISTINCT order_id, ship_to_id FROM shipping_tracking_numbers WHERE (order_id IN (" . $in . ")) AND (TRIM(number) <> '')") as $parcel) {
            $tracked[(int) $parcel['order_id']][(int) $parcel['ship_to_id']] = true;
        }

        $refunds = pg_orders_units_refunded($chunk);

        foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.ship_to_id, order_items.quantity, order_items.shipped_quantity, order_items.show_shipped_quantity
            FROM order_items
            WHERE (order_items.order_id IN (" . $in . "))" . pg_order_item_active_sql() . "
            ORDER BY order_items.id") as $line) {
            $order_id = (int) $line['order_id'];
            $line['tracked'] = isset($tracked[$order_id][(int) $line['ship_to_id']]) || isset($tracked[$order_id][0]);
            $lines[$order_id][] = $line + ($refunds[$order_id][(int) $line['id']] ?? array('refunded' => 0, 'returned' => 0));
        }

        foreach ($orders as $order_id => $order) {
            $out[$order_id] = pg_units_to_send($order, $lines[$order_id] ?? array(), $now, PG_PICK_WAITING_DAYS);
        }
    }

    return $out;
}

/**
 * The units of the orders' lines that money went back for: by the order
 * screen's refunds by lines, and by returns (pg_credit_points_lines_counted()
 * reads both). An order with neither is left out before it is asked.
 *
 * @param int[] $order_ids whole numbers above 0
 * @return array order id => line id => refunded, returned
 */
function pg_orders_units_refunded(array $order_ids)
{
    $in = implode(',', array_map('intval', $order_ids));

    if ($in === '') {
        return array();
    }

    $asked = pg_schema_has('order_refunds', 'notes')
        ? (array) db_values("SELECT DISTINCT order_id FROM order_refunds WHERE (order_id IN (" . $in . ")) AND (notes LIKE '%lines:%')")
        : array();

    if (pg_returns_ready()) {
        $asked = array_merge($asked, (array) db_values("SELECT DISTINCT order_id FROM order_returns WHERE order_id IN (" . $in . ")"));
    }

    $out = array();

    foreach (array_unique(array_map('intval', $asked)) as $order_id) {
        foreach (pg_credit_points_lines_counted($order_id) as $line_id => $kinds) {
            $out[$order_id][(int) $line_id] = array(
                'refunded' => (int) ($kinds['screen'] ?? 0),
                'returned' => (int) ($kinds['paid'] ?? 0) + (int) ($kinds['recorded'] ?? 0),
            );
        }
    }

    return $out;
}
