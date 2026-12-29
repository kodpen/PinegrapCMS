<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units that left the stock with an order and still stand on the shelf,
 * as a stock count keeps them beside the stock: those of orders waiting to
 * be sent and those of orders waiting for their payment. Every completed
 * order takes its stock when it is placed, a bank transfer nobody has paid
 * yet too, so both kinds would turn sellable again if a count left them out.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');

/**
 * The read of the lines that may hold units: active lines of complete or
 * exported orders since $since, with a shipping address or without one,
 * counter sales left out (they were handed over as they were rung up). A
 * line that was sent whole is left out here, so a shop's sent orders are not
 * read one by one. A bundle line with component rows holds on those rows.
 * Pure.
 *
 * @param int[] $product_ids
 * @param int|string $since  unix time, or the condition itself on orders and
 *                           order_items
 * @param array $sql         ready: pg_pick_payment_ready_sql(); active:
 *                           pg_order_item_active_sql(); left:
 *                           pg_shipment_left_shop_sql('parcel'); counter:
 *                           pg_counter_line_waits_sql(); columns:
 *                           more of them on orders and order_items, begun
 *                           with a comma
 * @param bool  $line_taken  order_items has stock_taken
 * @param bool  $components  order_item_components exists
 * @param bool  $parts_taken order_item_components has stock_taken
 * @return string '' when no product is asked
 */
function pg_stock_count_held_sql(array $product_ids, $since, array $sql, $line_taken = true, $components = true, $parts_taken = true)
{
    $ids = array_filter(array_unique(array_map('intval', $product_ids)), function ($id) {
        return $id > 0;
    });

    if (!$ids) {
        return '';
    }

    $in = implode(',', $ids);
    $typed = "(order_items.show_shipped_quantity = 1 OR order_items.shipped_quantity > 0)";
    $order = "order_items.order_id, order_items.id AS order_item_id,
            CASE WHEN " . $sql['ready'] . " THEN 0 ELSE 1 END AS paying" . ($sql['columns'] ?? '');
    $where = "orders.status IN ('complete', 'exported')
            AND (orders.type <> 'local' OR " . ($sql['counter'] ?? '1 = 0') . ")
            AND " . (is_int($since) ? 'orders.order_date >= ' . $since : $since) . $sql['active'] . "
            AND ((" . $typed . " AND order_items.shipped_quantity < order_items.quantity)
                OR (NOT " . $typed . " AND NOT EXISTS (SELECT 1 FROM shipping_tracking_numbers AS parcel
                    WHERE parcel.order_id = order_items.order_id AND parcel.ship_to_id IN (order_items.ship_to_id, 0) AND " . $sql['left'] . ")))";

    $query = "SELECT order_items.product_id, " . $order . ", 1 AS per_unit,
            " . ($line_taken ? 'COALESCE(order_items.stock_taken, order_items.quantity)' : 'order_items.quantity') . " AS taken
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.product_id IN (" . $in . ") AND " . $where;

    if (!$components) {
        return $query;
    }

    return $query . "
            AND NOT EXISTS (SELECT 1 FROM order_item_components AS part WHERE part.order_item_id = order_items.id)
        UNION ALL
        SELECT order_item_components.product_id, " . $order . ", order_item_components.quantity AS per_unit,
            " . ($parts_taken ? 'COALESCE(order_item_components.stock_taken, order_item_components.quantity * order_items.quantity)' : 'order_item_components.quantity * order_items.quantity') . " AS taken
        FROM order_item_components
        INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_item_components.product_id IN (" . $in . ") AND " . $where;
}

/**
 * The units a line still holds on the shelf: what its sale took from the
 * stock less what was sent, never more than what is still to send (units
 * given back before they were sent are free again). Pure.
 *
 * @param int   $taken    units the sale took from the stock
 * @param int   $per_unit units of the product in one unit of the line
 * @param array $state    the line in pg_units_to_send(): sent, to_send
 * @return int
 */
function pg_stock_count_held_units($taken, $per_unit, array $state)
{
    $per_unit = max(1, (int) $per_unit);

    return max(0, min(
        (int) $taken - $per_unit * max(0, (int) ($state['sent'] ?? 0)),
        $per_unit * max(0, (int) ($state['to_send'] ?? 0))
    ));
}

/**
 * The read's rows with 'units', those each still holds. Pure.
 *
 * @param array $rows  pg_stock_count_held_sql()
 * @param array $units pg_orders_units_to_send() of their orders
 * @return array
 */
function pg_stock_count_held_rows(array $rows, array $units)
{
    foreach ($rows as $i => $row) {
        $rows[$i]['units'] = pg_stock_count_held_units(
            $row['taken'],
            $row['per_unit'],
            $units[(int) $row['order_id']][(int) $row['order_item_id']] ?? array()
        );
    }

    return $rows;
}

/**
 * The read's rows added up by product. Pure.
 *
 * @param array $rows  pg_stock_count_held_sql()
 * @param array $units pg_orders_units_to_send() of their orders
 * @param array $loose pg_pack_orders_loose() of them: components that left
 *                     before the bundle they belong to
 * @return array product id => sending (units of orders waiting to be sent),
 *               paying (of orders waiting for their payment)
 */
function pg_stock_count_held_of(array $rows, array $units, array $loose = array())
{
    $held = array();

    foreach ($rows as $i => $row) {
        $rows[$i]['taken'] = (int) $row['taken'] - ($loose[(int) $row['order_item_id']][(int) $row['product_id']] ?? 0);
    }

    foreach (pg_stock_count_held_rows($rows, $units) as $row) {
        $product_id = (int) $row['product_id'];
        $held[$product_id] = $held[$product_id] ?? array('sending' => 0, 'paying' => 0);
        $held[$product_id][!empty($row['paying']) ? 'paying' : 'sending'] += $row['units'];
    }

    return $held;
}

/**
 * The stored lines that may hold units of products (pg_stock_count_held_sql()).
 *
 * @param int[] $product_ids at most 500
 * @param array $more        columns: as pg_stock_count_held_sql() takes them
 * @return array
 */
function pg_stock_count_held_read(array $product_ids, array $more = array())
{
    $query = pg_stock_count_held_sql($product_ids, pg_preorder_line_recent_sql(PG_PICK_WAITING_DAYS, time()), array(
        'ready' => pg_pick_payment_ready_sql(),
        'active' => pg_order_item_active_sql(),
        'left' => pg_shipment_left_shop_sql('parcel'),
        'counter' => pg_counter_line_waits_sql(),
    ) + $more, pg_schema_has('order_items', 'stock_taken'),
        pg_schema_has('order_item_components'), pg_schema_has('order_item_components', 'stock_taken'));

    return ($query === '') ? array() : (array) db_items($query);
}

/**
 * The units of products that orders hold on the shelf, over every stock
 * location: what a shelf count finds beyond the product's stock.
 *
 * @param int[] $product_ids
 * @return array product id => sending, paying; every asked product is in it
 */
function pg_stock_count_held(array $product_ids)
{
    $held = array();

    foreach ($product_ids as $id) {
        $held[(int) $id] = array('sending' => 0, 'paying' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');

    foreach (array_chunk(array_keys($held), 500) as $chunk) {
        $rows = pg_stock_count_held_read($chunk);

        if ($rows) {
            $orders = array_column($rows, 'order_id');
            $held = pg_stock_count_held_of($rows, pg_orders_units_to_send($orders), pg_pack_orders_loose($orders)) + $held;
        }
    }

    return $held;
}

/**
 * Both kinds of one product together: what a count's line keeps beside the
 * stock.
 *
 * @param int $product_id
 * @return int
 */
function pg_stock_count_held_total($product_id)
{
    return array_sum(pg_stock_count_held(array((int) $product_id))[(int) $product_id]);
}
