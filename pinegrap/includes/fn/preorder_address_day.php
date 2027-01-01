<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ship and delivery day of an address that still waits for goods on
 * pre-order. The order keeps the days it was placed with, or those a person
 * typed; while the address waits, its product's day of now is told in their
 * place once the pre-order was moved. Whether an address waits, and for which
 * day, is pg_preorder_address_wait()'s to say (includes/fn/preorder.php);
 * pg_preorder_address_moved_sql() is the same for a whole list.
 *
 * Loaded by its caller.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

/**
 * A date as Y-m-d, '' for none.
 *
 * @param string|null $date
 * @return string
 */
function pg_preorder_address_date($date)
{
    $date = substr((string) $date, 0, 10);

    return ($date === '0000-00-00') ? '' : $date;
}

/**
 * The days to tell of an address: while it waits, its ship date is no earlier
 * than the day its goods can be sent from, as the right of withdrawal reads
 * it (pg_return_dates_not_out()), and the delivery keeps its distance to it.
 * A later date, a person's or the handling days' of the sale, stands, and an
 * address without a date keeps none. Where other goods of the address ship
 * now, the ship date is theirs and only the delivery waits. Pure;
 * pg_preorder_address_moved_sql() asks the same of a list's ship dates.
 *
 * @param string|null $ship_date     ship_tos.ship_date
 * @param string|null $delivery_date ship_tos.delivery_date
 * @param array       $wait          pg_preorder_address_wait()
 * @return array ship_date, delivery_date (Y-m-d, or as they came when nothing
 *               waits), estimated (bool: the address waits)
 */
function pg_preorder_address_dates($ship_date, $delivery_date, array $wait)
{
    $day = pg_preorder_address_date($wait['day'] ?? '');

    if ($day === '') {
        return array('ship_date' => $ship_date, 'delivery_date' => $delivery_date, 'estimated' => false);
    }

    $planned = pg_preorder_address_date($ship_date);
    $delivery = pg_preorder_address_date($delivery_date);
    $ship = (($planned !== '') && !empty($wait['all'])) ? max($planned, $day) : $planned;
    $from = !empty($wait['all']) ? $ship : $day;

    if (($delivery !== '') && ($delivery < $from)) {
        // Noon in UTC: no day of these is 23 or 25 hours long.
        $days = (!empty($wait['all']) && ($planned !== '')) ? max(0, strtotime($delivery . ' 12:00 UTC') - strtotime($planned . ' 12:00 UTC')) : 0;
        $delivery = gmdate('Y-m-d', strtotime($from . ' 12:00 UTC') + $days);
    }

    return array('ship_date' => $ship, 'delivery_date' => $delivery, 'estimated' => ($ship !== '') || ($delivery !== ''));
}

/**
 * The addresses whose ship date lies before the day their goods can be sent
 * from now: ship_to_id and day. All of what is left of them waits
 * (pg_preorder_address_wait()'s all), and no parcel left that stands for
 * lines with no quantity typed. It starts at the products on pre-order, few
 * in any shop, and the lines sold of them.
 *
 * @param string    $today        YYYY-MM-DD in the site's time zone
 * @param bool|null $status_ready as for pg_shipment_left_shop_sql()
 * @return string '' when no pre-order runs: no date is another than the stored one
 */
function pg_preorder_address_moved_sql($today, $status_ready = null)
{
    if (!pg_preorder_address_ready()
        || !db_value("SELECT 1 FROM products WHERE preorder = 1 AND preorder_date > '" . e($today) . "' LIMIT 1")) {
        return '';
    }

    $waits = pg_preorder_line_waits_sql($today);
    $unsent = "advance.ship_to_id > 0 AND advance.preorder_date IS NOT NULL AND advance.shipped_quantity < advance.quantity";
    $running = "FROM products AS ahead";
    $ahead = " WHERE ahead.preorder = 1 AND ahead.preorder_date > '" . e($today) . "' AND " . $unsent;
    $addresses = "SELECT advance.ship_to_id " . $running . "
                STRAIGHT_JOIN order_items AS advance ON advance.product_id = ahead.id" . $ahead;

    if (pg_schema_has('order_item_components')) {
        $addresses .= "
                UNION SELECT advance.ship_to_id " . $running . "
                INNER JOIN order_item_components AS ahead_part ON ahead_part.product_id = ahead.id
                INNER JOIN order_items AS advance ON advance.id = ahead_part.order_item_id" . $ahead;
    }

    return "SELECT waiting.ship_to_id, waiting.day
        FROM (SELECT order_items.ship_to_id, MAX(" . pg_preorder_line_day_sql() . ") AS day,
                MAX(CASE WHEN order_items.show_shipped_quantity <> 0 OR order_items.shipped_quantity > 0 THEN 1 ELSE 0 END) AS typed
            FROM (" . $addresses . ") AS asked
            STRAIGHT_JOIN order_items ON order_items.ship_to_id = asked.ship_to_id
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE " . pg_order_line_units_left_sql('order_items') . pg_order_item_active_sql() . "
            GROUP BY order_items.ship_to_id
            HAVING MIN(" . $waits . ") = 1) AS waiting
        INNER JOIN ship_tos AS planned ON planned.id = waiting.ship_to_id
        WHERE planned.ship_date + 0 > 0 AND planned.ship_date < waiting.day
            AND (waiting.typed = 1 OR NOT EXISTS (SELECT 1 FROM shipping_tracking_numbers AS moved_parcel WHERE moved_parcel.ship_to_id = waiting.ship_to_id AND " . pg_shipment_left_shop_sql('moved_parcel', $status_ready) . "))";
}

/**
 * The addresses with a ship date in a period, as a condition on ship_tos: by
 * the stored date, or by the day a moved pre-order can be sent from. What was
 * already sent to an address that waits for the rest went on the stored date,
 * so such an address is under both, as the Shipping Report counts its units;
 * asked for what is unshipped, only under the day of the rest.
 *
 * @param string    $first     Y-m-d
 * @param string    $last      Y-m-d
 * @param bool      $unshipped only units still to send are asked for
 * @param string    $moved     pg_preorder_address_moved_sql()
 * @param bool|null $status_ready as for pg_shipment_left_shop_sql()
 * @return string
 */
function pg_preorder_ship_date_between_sql($first, $last, $unshipped, $moved, $status_ready = null)
{
    $stored = "(ship_tos.ship_date >= '" . e($first) . "') AND (ship_tos.ship_date <= '" . e($last) . "')";

    if ($moved === '') {
        return $stored;
    }

    $kept = "ship_tos.id NOT IN (SELECT moved.ship_to_id FROM (" . $moved . ") AS moved)";

    if (!$unshipped) {
        $kept = "(" . $kept . " OR EXISTS (SELECT 1 FROM order_items AS sent_line WHERE sent_line.ship_to_id = ship_tos.id
            AND (sent_line.shipped_quantity > 0 OR (sent_line.show_shipped_quantity = 0 AND sent_line.quantity > 0
                AND EXISTS (SELECT 1 FROM shipping_tracking_numbers AS sent_parcel WHERE sent_parcel.ship_to_id = ship_tos.id AND " . pg_shipment_left_shop_sql('sent_parcel', $status_ready) . ")))))";
    }

    return "((" . $stored . " AND " . $kept . ")
        OR ship_tos.id IN (SELECT moved.ship_to_id FROM (" . $moved . ") AS moved WHERE moved.day >= '" . e($first) . "' AND moved.day <= '" . e($last) . "'))";
}
