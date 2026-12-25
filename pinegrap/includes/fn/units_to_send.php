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
 * Whether a parcel says that its address's goods have left the shop. A
 * number staff typed, or one that came by a file, the API, a marketplace or
 * ShipWorks, does at once. A label's own number (source 'carrier') is there
 * from the moment the label is bought, before the box is packed: it says so
 * only once the parcel has moved, by a status past created or a delivery.
 *
 * shipped_at is no proof: pg_shipment_record() fills it with the moment the
 * label is bought. Pure.
 *
 * @param array $parcel shipping_tracking_numbers row: number, source, status,
 *                      delivered_at (before those columns, number alone)
 * @return bool
 */
function pg_shipment_left_shop(array $parcel)
{
    if (trim((string) ($parcel['number'] ?? '')) === '') {
        return false;
    }

    $status = (string) ($parcel['status'] ?? '');

    return ((string) ($parcel['source'] ?? '') !== 'carrier')
        || ((int) ($parcel['delivered_at'] ?? 0) > 0)
        || (($status !== 'created') && in_array($status, pg_shipment_statuses(), true));
}

/**
 * pg_shipment_left_shop() in SQL, for MySQL and SQLite both.
 *
 * @param string    $alias the shipping_tracking_numbers row of the query
 * @param bool|null $ready the parcel columns exist; null asks
 *                         pg_shipment_rows_ready()
 * @return string
 */
function pg_shipment_left_shop_sql($alias, $ready = null)
{
    $number = "TRIM(" . $alias . ".number) <> ''";

    if (!(($ready === null) ? pg_shipment_rows_ready() : $ready)) {
        return "(" . $number . ")";
    }

    return "(" . $number . " AND (" . $alias . ".source <> 'carrier' OR " . $alias . ".delivered_at > 0 OR "
        . $alias . ".status IN ('" . implode("', '", array_diff(pg_shipment_statuses(), array('created'))) . "')))";
}

/**
 * An order's numbered parcels by whether they left the shop: on 'left' the
 * parcels that did, on 'label' those with a bought label that has not moved.
 * A label on an address with units marked as shipped left: somebody said so.
 * Pure.
 *
 * @param array $parcels rows as pg_shipment_left_shop() takes them, with
 *                       marked (units of the address marked as shipped)
 * @return array left, label: lists of the rows
 */
function pg_order_parcels_split(array $parcels)
{
    $out = array('left' => array(), 'label' => array());

    foreach ($parcels as $parcel) {
        if (trim((string) ($parcel['number'] ?? '')) === '') {
            continue;
        }

        $out[(pg_shipment_left_shop($parcel) || ((int) ($parcel['marked'] ?? 0) > 0)) ? 'left' : 'label'][] = $parcel;
    }

    return $out;
}

/**
 * pg_order_parcels_split() of a stored order.
 *
 * @param int $order_id
 * @return array left, label: lists of ship_to_id, number and what the rule reads
 */
function pg_order_parcels_left($order_id)
{
    return pg_order_parcels_split((array) db_items(
        "SELECT parcel.ship_to_id, parcel.number" . (pg_shipment_rows_ready() ? ", parcel.source, parcel.status, parcel.delivered_at" : "") . ",
            (SELECT COALESCE(SUM(order_items.shipped_quantity), 0) FROM order_items
                WHERE (order_items.order_id = parcel.order_id) AND (order_items.ship_to_id = parcel.ship_to_id)) AS marked
        FROM shipping_tracking_numbers AS parcel
        WHERE (parcel.order_id = '" . (int) $order_id . "') AND (TRIM(parcel.number) != '')
        ORDER BY parcel.id"));
}

/**
 * The word the Shipped pill (pg_order_view_address_shipping()) reads for a
 * parcel: its status, or 'label' for one that has not left the shop. Pure.
 *
 * @param array $parcel as pg_shipment_left_shop() takes it
 * @return string
 */
function pg_shipment_pill_word(array $parcel)
{
    $status = (string) ($parcel['status'] ?? '');

    if (!pg_shipment_left_shop($parcel)) {
        return 'label';
    }

    return in_array($status, pg_shipment_statuses(), true) ? $status : 'created';
}

/**
 * The units of an order's lines: sent, given back before they were sent, and
 * still to send. Pure.
 *
 * - A counter sale was handed over as it was paid.
 * - Where a shipped quantity was typed, that many left, 0 too; where none
 *   was, all of the line left once its address has a parcel that left
 *   (pg_shipment_left_shop()), and none before. The orders' Shipped pill reads the same.
 * - Nothing recorded for the line: a new order's units are still here; of an
 *   order older than $waiting_days nobody knows. A line sold on pre-order
 *   counts from its own day, on an order no older than PG_PREORDER_ORDER_DAYS.
 * - ship_date and delivery_date are not read: the checkout fills them in as
 *   an estimate.
 * - A unit refunded without a return never left while an unsent one is
 *   there; a returned one had been sent, as far as so many were: a return
 *   may name goods that never left, and they are not sent after their money
 *   went back.
 *
 * @param array $order        type (orders.type), order_date (unix time)
 * @param array $lines        rows of id, quantity, shipped_quantity,
 *                            show_shipped_quantity (a quantity was typed),
 *                            tracked (its address has a parcel that left),
 *                            refunded (units the order screen's refunds gave
 *                            back), returned (units of refunded returns),
 *                            preorder_date (Y-m-d) of a line sold on pre-order
 * @param int   $now          unix time
 * @param int   $waiting_days how long an order with nothing recorded counts
 *                            as waiting
 * @return array line id => ordered, refunded (before sending), sent,
 *               to_send (ordered less both; 0 when not known), known (bool)
 */
function pg_units_to_send(array $order, array $lines, $now, $waiting_days)
{
    $placed = (int) ($order['order_date'] ?? 0);
    $since = (int) $now - (int) $waiting_days * 86400;
    $out = array();

    foreach ($lines as $line) {
        $ordered = max(0, (int) ($line['quantity'] ?? 0));
        $sent = min($ordered, max(0, (int) ($line['shipped_quantity'] ?? 0)));
        $typed = !empty($line['show_shipped_quantity']) || ($sent > 0);
        $known = true;
        $day = (string) ($line['preorder_date'] ?? '');
        $old = ($placed < $since)
            && (($day === '') || ($day < date('Y-m-d', $since)) || ($placed < (int) $now - PG_PREORDER_ORDER_DAYS * 86400));

        if ((string) ($order['type'] ?? '') === 'local') {
            $sent = $ordered;
        } elseif (!$typed) {
            $sent = !empty($line['tracked']) ? $ordered : 0;
            $known = !empty($line['tracked']) || !$old;
        }

        // A refund by lines and a return may name the same unit.
        $returned = max(0, (int) ($line['returned'] ?? 0));
        $refunded = min($ordered - $sent, max($returned, (int) ($line['refunded'] ?? 0)) - min($returned, $sent));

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
 * Whether some of these lines' units have left the shop while others are
 * still to send. Pure.
 *
 * False where nothing is recorded as sent: a shop that types a delivery date
 * alone says that all of it arrived.
 *
 * @param array $units pg_units_to_send(), the lines asked about
 * @return bool
 */
function pg_units_part_sent(array $units)
{
    return (array_sum(array_column($units, 'sent')) > 0) && (array_sum(array_column($units, 'to_send')) > 0);
}

/**
 * The addresses of an order that got a part of their goods and wait for the
 * rest (pg_units_part_sent()).
 *
 * @param int $order_id
 * @return int[] ship_tos ids
 */
function pg_order_part_sent_addresses($order_id)
{
    $order_id = (int) $order_id;
    $units = ($order_id > 0) ? (pg_orders_units_to_send(array($order_id))[$order_id] ?? array()) : array();

    if (!pg_units_part_sent($units)) {
        return array();
    }

    $addresses = array();

    foreach ((array) db_items("SELECT id, ship_to_id FROM order_items WHERE (order_id = '" . $order_id . "') AND (ship_to_id > 0)") as $line) {
        if (isset($units[(int) $line['id']])) {
            $addresses[(int) $line['ship_to_id']][] = $units[(int) $line['id']];
        }
    }

    return array_keys(array_filter($addresses, 'pg_units_part_sent'));
}

/**
 * @param int $order_id
 * @param int $ship_to_id
 * @return bool this address waits for the rest of its goods
 */
function pg_ship_to_part_sent($order_id, $ship_to_id)
{
    return in_array((int) $ship_to_id, pg_order_part_sent_addresses($order_id), true);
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

        // An address with a parcel that left; one on no address speaks
        // for the whole order.
        $tracked = array();

        foreach ((array) db_items("SELECT DISTINCT parcel.order_id, parcel.ship_to_id FROM shipping_tracking_numbers AS parcel WHERE (parcel.order_id IN (" . $in . ")) AND " . pg_shipment_left_shop_sql('parcel')) as $parcel) {
            $tracked[(int) $parcel['order_id']][(int) $parcel['ship_to_id']] = true;
        }

        $refunds = pg_orders_units_refunded($chunk);

        foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.ship_to_id, order_items.quantity, order_items.shipped_quantity, order_items.show_shipped_quantity" . (pg_order_item_preorder_ready() ? ', order_items.preorder_date' : '') . "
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
