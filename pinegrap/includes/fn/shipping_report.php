<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The query of the Shipping Report (view_shipping_report.php): its columns
 * "Before", "After" and "Total" stand for every order of the shop, so the
 * database adds the lines up and the screen reads the sums. What a column is
 * and how the sums become rows: pg_shipping_report_column() and
 * pg_shipping_report_count() (includes/fn/store_lookups.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_address_day.php');

/**
 * The query of the Shipping Report: the units of a status, summed by
 * product, name the order kept and column, so a shop's whole history comes
 * as a few thousand rows.
 *
 * A line of an order with no refund by lines and no refunded return has sent
 * its shipped quantity, or all of it once its address has a parcel that left,
 * and the rest is still to send: one look at the parcels, and none for "any",
 * where both sides add up to the line. Only the lines of the other orders ask
 * pg_order_line_shipped_units_sql() and pg_order_item_units_to_send_sql(),
 * which read the refunds and returns several times a line.
 *
 * Units still to send to an address that waits for a pre-order whose day was
 * moved stand under the day of now (pg_preorder_address_moved_sql()); units
 * that were sent stay under the address's own ship date.
 *
 * @param string    $status       'unshipped', 'shipped' or 'any'
 * @param string    $start_date   the period's first day, YYYY-MM-DD
 * @param string    $end_date     the period's last day, YYYY-MM-DD
 * @param bool|null $status_ready the parcel columns exist; null asks the schema
 * @param bool|null $refunds_known the refunds' notes and the returns can be
 *                                read; null asks the schema for each
 * @param string|null $moved      pg_preorder_address_moved_sql(), null asks it
 * @return string
 */
function pg_shipping_report_sql($status, $start_date, $end_date, $status_ready = null, $refunds_known = null, $moved = null)
{
    // What was sent has left: no day of now is asked for it.
    if ($status === 'shipped') {
        $moved = '';
    } elseif ($moved === null) {
        $moved = pg_preorder_address_moved_sql(pg_preorder_today(), $status_ready);
    }

    $notes_known = ($refunds_known === null) ? pg_schema_has('order_refunds', 'notes') : (bool) $refunds_known;
    $returns_known = pg_order_returns_known($refunds_known);
    $start_date = escape((string) $start_date);
    $end_date = escape((string) $end_date);
    // The addresses a parcel left for are read once as a set, not once a line.
    $gone = "(order_items.order_id, order_items.ship_to_id) %sIN (SELECT left_parcel.order_id, left_parcel.ship_to_id FROM shipping_tracking_numbers AS left_parcel WHERE "
        . str_replace('%', '%%', pg_shipment_left_shop_sql('left_parcel', $status_ready)) . ")";

    switch ($status) {
        case 'unshipped':
            $units = 'order_items.quantity - order_items.shipped_quantity';
            $counted = "(order_items.quantity > order_items.shipped_quantity) AND (order_items.show_shipped_quantity <> 0 OR order_items.shipped_quantity > 0 OR " . sprintf($gone, 'NOT ') . ")";
            $asked = pg_order_item_units_to_send_sql($status_ready, $refunds_known);
            break;

        case 'shipped':
            $units = "(CASE WHEN order_items.show_shipped_quantity = 0 AND order_items.shipped_quantity = 0 THEN order_items.quantity ELSE order_items.shipped_quantity END)";
            $counted = "((order_items.shipped_quantity > 0) OR (order_items.show_shipped_quantity = 0 AND order_items.quantity > 0 AND " . sprintf($gone, '') . "))";
            $asked = pg_order_line_shipped_units_sql($status_ready, $refunds_known);
            break;

        default:
            $units = '(CASE WHEN order_items.shipped_quantity > order_items.quantity THEN order_items.shipped_quantity ELSE order_items.quantity END)';
            $counted = "((order_items.quantity > 0) OR (order_items.shipped_quantity > 0))";
            $asked = pg_order_line_shipped_units_sql($status_ready, $refunds_known) . ' + ' . pg_order_item_units_to_send_sql($status_ready, $refunds_known);
            break;
    }

    // The day a line stands under. Every line "unshipped" counts is still to
    // send; of "any" those that were sent are told apart, without the refunds
    // where the order has none.
    $dated = function ($refunded) use ($moved, $status, $notes_known, $refunds_known, $status_ready) {
        if ($moved === '') {
            return 'ship_tos.ship_date';
        }

        $sent = ($status === 'unshipped') ? '' : " WHEN NOT (" . ($refunded ? pg_order_line_units_left_sql('order_items', $notes_known, $refunds_known) : 'order_items.quantity > order_items.shipped_quantity') . ") THEN ship_tos.ship_date"
            . " WHEN order_items.show_shipped_quantity = 0 AND order_items.shipped_quantity = 0 AND EXISTS (SELECT 1 FROM shipping_tracking_numbers AS moved_left WHERE moved_left.ship_to_id = order_items.ship_to_id AND " . pg_shipment_left_shop_sql('moved_left', $status_ready) . ") THEN ship_tos.ship_date";

        return "(CASE WHEN moved.day IS NULL THEN ship_tos.ship_date" . $sent . " ELSE moved.day END)";
    };
    // A zero date compared as a date is an error under some sql_modes.
    $column = function ($date) use ($start_date, $end_date) {
        return "(CASE WHEN " . $date . " IS NULL OR " . $date . " + 0 = 0 THEN 'no_date'"
            . " WHEN " . $date . " < '" . $start_date . "' THEN 'before'"
            . " WHEN " . $date . " > '" . $end_date . "' THEN 'after'"
            . " ELSE CAST(" . $date . " AS CHAR) END)";
    };
    $joins = "
            STRAIGHT_JOIN orders ON orders.id = order_items.order_id
            STRAIGHT_JOIN ship_tos ON ship_tos.id = order_items.ship_to_id" . (($moved === '') ? '' : "
            LEFT JOIN (" . $moved . ") AS moved ON moved.ship_to_id = order_items.ship_to_id") . "
            WHERE (order_items.ship_to_id > 0) AND (orders.status IN ('complete', 'exported'))";
    // The name is compared byte by byte, as PHP does for a deleted product.
    $sum = function ($alias, $from) {
        return "SELECT product_id, MIN(product_name) AS product_name, report_column, SUM(units) AS units,
            MIN(ship_date) AS first_ship_date, MAX(ship_date) AS last_ship_date, MIN(order_date) AS first_order_date, MAX(order_date) AS last_order_date
            FROM (" . $from . ") AS " . $alias . "
            GROUP BY product_id, CAST(product_name AS BINARY), report_column";
    };
    $line = function ($units, $refunded = true) use ($column, $dated) {
        $date = $dated($refunded);

        return "SELECT order_items.product_id, order_items.product_name, " . $column($date) . " AS report_column, " . $units . " AS units, " . $date . " AS ship_date, COALESCE(orders.order_date, 0) AS order_date";
    };
    // The orders whose refunds or returns take units off a line. What was sent
    // changes with a refund by lines, and with a return that kept how many of
    // its units had not left.
    $touched = array();

    if ($notes_known) {
        $touched[] = "SELECT order_refunds.order_id FROM order_refunds WHERE order_refunds.refund_type = 'refund' AND order_refunds.notes LIKE '%lines:%'";

        if ($returns_known && (($status !== 'shipped') || ($returns_known === 'unsent'))) {
            $touched[] = "SELECT order_returns.order_id FROM order_returns WHERE order_returns.refunded_at > 0";
        }
    }

    // The GROUP BY keeps the server from merging the lines into the sum, where
    // their units would be worked out again for every use.
    $worked_out = function ($units, $from) use ($line) {
        return "SELECT * FROM (" . $line($units) . " FROM " . $from . " GROUP BY order_items.id) AS asked_lines WHERE units > 0";
    };

    if ($status === 'unshipped') {
        // Few lines of a shop wait to be sent: they are picked from the lines
        // and the parcels before an order or an address is read. Without the
        // LIMIT the server merges the pick into the join and asks for the
        // parcel last.
        $picked = "(SELECT id, order_id, ship_to_id, product_id, product_name, quantity, show_shipped_quantity, shipped_quantity FROM order_items
            WHERE (order_items.ship_to_id > 0) AND " . $counted . " LIMIT 18446744073709551615) AS order_items" . $joins;

        if ($touched) {
            $units = "(CASE WHEN order_items.order_id IN (" . implode(') OR order_items.order_id IN (', $touched) . ") THEN " . $asked . " ELSE " . $units . " END)";
        }

        $sums = $sum('waiting_lines', $worked_out($units, $picked));
    } else {
        $plain = $line($units, false) . " FROM order_items" . $joins . " AND " . $counted;

        foreach ($touched as $orders) {
            $plain .= " AND order_items.order_id NOT IN (" . $orders . ")";
        }

        $sums = $sum('plain_lines', $plain);

        if ($touched) {
            $sums .= " UNION ALL " . $sum('touched_lines', $worked_out($asked, "(" . implode(' UNION ', $touched) . ") AS touched
            STRAIGHT_JOIN order_items ON order_items.order_id = touched.order_id" . $joins . " AND " . $counted));
        }
    }

    return "SELECT sums.product_id, sums.product_name, sums.units, sums.first_order_date AS order_date, sums.last_order_date,
            CASE WHEN sums.report_column = 'after' THEN sums.last_ship_date ELSE sums.first_ship_date END AS ship_date,
            products.id AS live_product_id, products.name, products.short_description
        FROM (" . $sums . ") AS sums
        LEFT JOIN products ON products.id = sums.product_id
        ORDER BY COALESCE(products.name, sums.product_name) ASC, sums.product_id ASC, sums.report_column ASC";
}
