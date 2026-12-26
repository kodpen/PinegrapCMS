<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A parcel nobody collected, which the carrier brought back to the shop
 * (status returned), beside the address's other parcels: which of them a date
 * typed for the address, an e-mail and a second label speak of, and when the
 * parcel sent in its place has made it good.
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
 * The parcels of an address that are still about the buyer: without those
 * that came back, as long as there is another one. When every parcel came
 * back all of them stay, so that a person can still say the carrier was
 * wrong. Pure.
 *
 * @param  array $rows shipping_tracking_numbers rows with status (absent
 *                     before the parcel columns exist)
 * @return array the rows kept, as a list
 */
function pg_shipment_without_returned($rows)
{
    $rows = array_values((array) $rows);
    $kept = array_values(array_filter($rows, function ($row) {
        return (string) ($row['status'] ?? '') !== 'returned';
    }));

    return $kept ? $kept : $rows;
}

/**
 * Whether a parcel that came back was made good: another one of its address
 * arrived that was sent after it came back. One that travelled beside it made
 * nothing good. A day's slack, because a typed ship date is kept as that
 * day's noon. pg_shipment_made_good_sql() is the same rule. Pure.
 *
 * @param  array $row  status, status_at
 * @param  array $rows the address's parcels: status, shipped_at
 * @return bool
 */
function pg_shipment_made_good($row, $rows)
{
    $back = (int) ($row['status_at'] ?? 0);

    if (((string) ($row['status'] ?? '') !== 'returned') || ($back <= 0)) {
        return false;
    }

    foreach ((array) $rows as $other) {
        if (((string) ($other['status'] ?? '') === 'delivered')
            && ((int) ($other['shipped_at'] ?? 0) + 86400 > $back)) {
            return true;
        }
    }

    return false;
}

/**
 * The parcels that say how far an address is: without those made good. Pure.
 *
 * @param  array $rows status, status_at, shipped_at
 * @return array the rows kept, with their keys
 */
function pg_shipment_without_made_good($rows)
{
    $rows = (array) $rows;

    return array_filter($rows, function ($row) use ($rows) {
        return !pg_shipment_made_good($row, $rows);
    });
}

/**
 * pg_shipment_made_good() in SQL, for MySQL and SQLite both.
 *
 * @param  string $alias the shipping_tracking_numbers row asked about
 * @return string
 */
function pg_shipment_made_good_sql($alias)
{
    return "(" . $alias . ".status = 'returned' AND " . $alias . ".status_at > 0 AND EXISTS (SELECT 1 FROM shipping_tracking_numbers AS again"
        . " WHERE again.order_id = " . $alias . ".order_id AND again.ship_to_id = " . $alias . ".ship_to_id"
        . " AND TRIM(again.number) <> '' AND again.status = 'delivered' AND again.shipped_at + 86400 > " . $alias . ".status_at))";
}

/**
 * Whether the checkout's estimate is about a parcel that came back: another
 * one left after the estimated day, so the day says nothing of that one. Pure.
 *
 * @param  string $delivery_date Y-m-d
 * @param  array  $rows          the address's parcels: status, shipped_at
 * @return bool
 */
function pg_shipment_estimate_passed($delivery_date, $rows)
{
    if (!in_array('returned', array_column((array) $rows, 'status'), true)) {
        return false;
    }

    $day = pg_shipment_date($delivery_date);

    foreach (pg_shipment_without_returned($rows) as $row) {
        if (((string) ($row['status'] ?? '') !== 'returned') && ((int) ($row['shipped_at'] ?? 0) > 0)
            && ($day < date('Y-m-d', (int) $row['shipped_at']))) {
            return true;
        }
    }

    return false;
}

/**
 * An address's goods arrived, as a date staff type or a marketplace's
 * delivered package says it: pg_shipment_delivered() of the address, which a
 * parcel that came back is left out of while another one is there.
 *
 * @param  int   $ship_to_id
 * @param  int   $time
 * @param  array $opts as pg_shipment_delivered(), without parcel
 * @return bool true when the delivery was announced
 */
function pg_shipment_delivered_address($ship_to_id, $time, $opts = array())
{
    $rows = pg_shipment_rows_ready()
        ? (array) db_items("SELECT id, status, delivered_at FROM shipping_tracking_numbers
            WHERE (ship_to_id = '" . (int) $ship_to_id . "') AND (TRIM(number) != '')
            ORDER BY id")
        : array();
    $kept = pg_shipment_without_returned($rows);

    if (count($kept) === count($rows)) {
        return pg_shipment_delivered($ship_to_id, $time, $opts);
    }

    $announced = false;
    $open = array_filter($kept, function ($row) {
        return (int) $row['delivered_at'] === 0;
    });

    // With none on its way the date is about goods that have no number: the
    // last parcel is named, so that the returned one stays returned.
    foreach ($open ? $open : (!empty($opts['first']) ? array_slice($kept, -1) : array()) as $row) {
        $announced = pg_shipment_delivered($ship_to_id, $time, array('parcel' => (int) $row['id']) + (array) $opts) || $announced;
    }

    return $announced;
}

/**
 * Whether every parcel sent to an address came back.
 *
 * @param  int $ship_to_id
 * @return bool
 */
function pg_shipment_address_returned($ship_to_id)
{
    return ((int) $ship_to_id > 0) && pg_shipment_rows_ready()
        && pg_shipment_parcels_returned((array) db_items("SELECT status FROM shipping_tracking_numbers
            WHERE (ship_to_id = '" . (int) $ship_to_id . "') AND (TRIM(number) != '')"));
}

/**
 * The condition that a label's parcel came back: the label did its work, and
 * its address may be given another.
 *
 * @return string SQL over a shipment_labels row
 */
function pg_shipment_label_returned_sql()
{
    return "EXISTS (SELECT 1 FROM shipping_tracking_numbers AS back
        WHERE (back.ship_to_id = shipment_labels.ship_to_id) AND (back.number = shipment_labels.number) AND (back.status = 'returned'))";
}

/**
 * Whether nothing of an order is with its buyer: every parcel came back, and
 * no address was marked shipped without a parcel.
 *
 * @param  int $order_id
 * @return bool
 */
function pg_shipment_order_returned($order_id)
{
    $order = "order_id = '" . (int) $order_id . "'";

    return pg_shipment_rows_ready()
        && pg_shipment_parcels_returned((array) db_items("SELECT status FROM shipping_tracking_numbers WHERE (" . $order . ") AND (TRIM(number) != '')"))
        && !db_value("SELECT id FROM order_items
            WHERE (" . $order . ") AND (shipped_quantity > 0)
                AND (ship_to_id NOT IN (SELECT ship_to_id FROM shipping_tracking_numbers WHERE (" . $order . ") AND (TRIM(number) != '')))
            LIMIT 1");
}

/**
 * The carrier brought a parcel back: once nothing of the order is with the
 * buyer, the review request still waiting lets go of the order, and the
 * parcel sent next asks again (pg_review_request_start()).
 *
 * @param  int $order_id
 * @return void
 */
function pg_shipment_returned_reported($order_id)
{
    if (!pg_shipment_order_returned($order_id)) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php');
    db(pg_shipment_correction_withdraw_sql($order_id, array('order_review_request'), 0, time()));
}
