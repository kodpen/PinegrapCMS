<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a correction made on an order's shipping details does to the parcels
 * the first entry was recorded on: the delivery date, the tracking number and
 * the ship date, and the ship date the order's ERP invoice states. Used by
 * update_order(), so the order screen, the API, the Workspace and the imports
 * follow one rule; a marketplace poll (mp_order_mark_dates()) uses the
 * invoice's part. A time a carrier reported is never moved by a typed day. Also
 * the audit trail's line of the change.
 *
 * Loaded by update_order.php and includes/api/outbound/orders.php, not by
 * functions.php.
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
 * Whether a parcel's delivery is the one staff entered as the address's
 * delivery date, not one a carrier or a marketplace reported: it lies on
 * that day, and is either the day's noon (an earlier day entered) or the
 * moment the row was stamped (the same day entered), which is how
 * pg_shipment_day_time() writes a typed day. Pure.
 *
 * @param  array  $row shipping_tracking_numbers: status_at, delivered_at
 * @param  string $day the delivery date stored on the address
 * @return bool
 */
function pg_shipment_correction_entered($row, $day)
{
    $day = pg_shipment_date($day);
    $delivered_at = (int) ($row['delivered_at'] ?? 0);

    if (($day === '') || ($delivered_at <= 0) || (date('Y-m-d', $delivered_at) !== $day)) {
        return false;
    }

    return ($delivered_at === strtotime($day . ' 12:00:00'))
        || (abs((int) ($row['status_at'] ?? 0) - $delivered_at) <= 2);
}

/**
 * The delivery times a changed delivery date corrects: the parcels whose
 * delivery staff entered with the old date take the new day, or lose the
 * delivery (0) when the date is cleared or set to a day to come. Pure.
 *
 * While a parcel of the address is still on its way, a new day that has come
 * is that parcel's arrival (pg_shipment_delivered() records it) and the ones
 * that arrived before keep theirs.
 *
 * @param  array  $rows   the address's numbered parcels: id, status_at,
 *                        delivered_at
 * @param  string $before the delivery date before the save
 * @param  string $after  the delivery date the save writes
 * @param  int    $now    unix time
 * @return array parcel id => delivered_at
 */
function pg_shipment_correction_delivery($rows, $before, $after, $now)
{
    $before = pg_shipment_date($before);
    $after = pg_shipment_date($after);

    if (($before === '') || ($before === $after)) {
        return array();
    }

    $arrived = ($after !== '') && ($after <= date('Y-m-d', (int) $now));
    $times = array();

    foreach ((array) $rows as $row) {
        if ($arrived && ((int) $row['delivered_at'] === 0)) {
            return array();
        }

        // A cleared date says nothing has arrived, so it also takes back a
        // parcel entered with an earlier date than the one stored last.
        $entered = pg_shipment_correction_entered($row, $before)
            || (($after === '') && ((int) $row['delivered_at'] > 0)
                && ((int) $row['delivered_at'] === strtotime(date('Y-m-d', (int) $row['delivered_at']) . ' 12:00:00')));

        if ($entered) {
            $times[(int) $row['id']] = $arrived ? pg_shipment_day_time($after, $now) : 0;
        }
    }

    return $times;
}

/**
 * The numbered parcels of an address with the times a correction reads. An
 * empty list before the parcel columns exist: there is no time to correct.
 *
 * @param  int $ship_to_id
 * @return array list of id, number, status, status_at, shipped_at,
 *               delivered_at, created_at
 */
function pg_shipment_correction_rows($ship_to_id)
{
    if (!pg_shipment_rows_ready()) {
        return array();
    }

    return (array) db_items(
        "SELECT id, number, status, status_at, shipped_at, delivered_at, created_at
        FROM shipping_tracking_numbers
        WHERE (ship_to_id = '" . (int) $ship_to_id . "') AND (TRIM(number) != '')
        ORDER BY id ASC");
}

/**
 * Writes pg_shipment_correction_delivery() for an address. A parcel whose
 * delivery is taken back is on its way again, so the carrier is asked about
 * it again and its arrival is announced when it comes. Nobody is told of the
 * correction itself.
 *
 * @param  int    $ship_to_id
 * @param  string $before the delivery date before the save
 * @param  string $after  the delivery date the save writes
 * @return void
 */
function pg_shipment_correction_delivery_write($ship_to_id, $before, $after)
{
    $now = time();

    foreach (pg_shipment_correction_delivery(pg_shipment_correction_rows($ship_to_id), $before, $after, $now) as $id => $time) {
        db("UPDATE shipping_tracking_numbers
            SET
                delivered_at = '" . (int) $time . "',
                status = '" . (($time > 0) ? 'delivered' : 'created') . "',
                status_at = '" . $now . "'
            WHERE (id = '" . (int) $id . "') AND (ship_to_id = '" . (int) $ship_to_id . "') AND (delivered_at > 0)");
    }
}

/**
 * What a corrected tracking number takes over from the number it replaces.
 * Pure.
 *
 * A save that takes one number out and puts one in corrects a mistyped
 * number: the parcel is the same one, so it keeps the day it left and the
 * delivery staff entered. A delivery a carrier reported was about the wrong
 * number and is not carried over. A parcel that came back or met a problem
 * was sent again under its new number, and begins anew.
 *
 * @param  array  $before        pg_shipment_correction_rows() before the save
 * @param  array  $after         the same after its numbers were written
 * @param  string $delivery_date the address's delivery date before the save
 * @return array|null id of the new row, shipped_at, delivered_at, status_at;
 *                    null when no number was corrected
 */
function pg_shipment_correction_number($before, $after, $delivery_date)
{
    $before = array_column((array) $before, null, 'id');
    $after = array_column((array) $after, null, 'id');
    $removed = array_values(array_diff_key($before, $after));
    $added = array_values(array_diff_key($after, $before));

    if ((count($removed) !== 1) || (count($added) !== 1)
        || in_array((string) ($removed[0]['status'] ?? ''), array('returned', 'exception'), true)) {
        return null;
    }

    $entered = pg_shipment_correction_entered($removed[0], $delivery_date);

    return array(
        'id'           => (int) $added[0]['id'],
        'shipped_at'   => (int) $removed[0]['shipped_at'],
        'delivered_at' => $entered ? (int) $removed[0]['delivered_at'] : 0,
        'status_at'    => $entered ? (int) $removed[0]['status_at'] : 0,
    );
}

/**
 * Writes pg_shipment_correction_number() for an address.
 *
 * @param  int    $ship_to_id
 * @param  array  $before        pg_shipment_correction_rows() before the save
 * @param  string $delivery_date the address's delivery date before the save
 * @param  int    $shipped_at    pg_shipment_correction_ship_time() of the
 *                               save: a ship date it states wins over the
 *                               one the old number had
 * @return bool true when the corrected number's parcel had already arrived
 */
function pg_shipment_correction_number_write($ship_to_id, $before, $delivery_date, $shipped_at = 0)
{
    if (!$before) {
        return false;
    }

    $kept = pg_shipment_correction_number($before, pg_shipment_correction_rows($ship_to_id), $delivery_date);

    if ($kept === null) {
        return false;
    }

    // A row from before the time was kept has none to hand over.
    if (($kept['shipped_at'] > 0) && ((int) $shipped_at === 0)) {
        db("UPDATE shipping_tracking_numbers SET shipped_at = '" . $kept['shipped_at'] . "' WHERE id = '" . $kept['id'] . "'");
    }

    if ($kept['delivered_at'] <= 0) {
        return false;
    }

    db("UPDATE shipping_tracking_numbers
        SET status = 'delivered', status_at = '" . $kept['status_at'] . "', delivered_at = '" . $kept['delivered_at'] . "'
        WHERE (id = '" . $kept['id'] . "') AND (delivered_at = 0)");

    return true;
}

/**
 * The time a save states the goods left: the ship date it enters or changes,
 * when that day has come; 0 for none. Pure.
 *
 * The date an address already holds is checkout's estimate until someone
 * changes it, and a day to come is one still, so neither says when a parcel
 * left.
 *
 * @param  string $before the ship date before the save
 * @param  string $after  the ship date the save writes
 * @param  int    $now    unix time
 * @return int
 */
function pg_shipment_correction_ship_time($before, $after, $now)
{
    $after = pg_shipment_date($after);

    if (($after === '') || ($after === pg_shipment_date($before)) || ($after > date('Y-m-d', (int) $now))) {
        return 0;
    }

    return pg_shipment_day_time($after, $now);
}

/**
 * The parcels a corrected ship date moves: those that left on the day the
 * address held before, and an address's only parcel when its time is just
 * the moment its number was saved, which nobody stated. A parcel of several
 * that left on another day keeps it. Pure.
 *
 * @param  array  $rows   pg_shipment_correction_rows()
 * @param  string $before the ship date before the save
 * @return array parcel ids
 */
function pg_shipment_correction_shipped($rows, $before)
{
    $rows = (array) $rows;
    $before = pg_shipment_date($before);
    $ids = array();

    foreach ($rows as $row) {
        $shipped_at = (int) $row['shipped_at'];

        if (($shipped_at > 0) && ((date('Y-m-d', $shipped_at) === $before)
            || ((count($rows) === 1) && ($shipped_at === (int) $row['created_at'])))) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * Writes pg_shipment_correction_shipped() for an address.
 *
 * @param  int    $ship_to_id
 * @param  string $before     the ship date before the save
 * @param  int    $shipped_at pg_shipment_correction_ship_time() of the save
 * @return void
 */
function pg_shipment_correction_shipped_write($ship_to_id, $before, $shipped_at)
{
    foreach (pg_shipment_correction_shipped(pg_shipment_correction_rows($ship_to_id), $before) as $id) {
        db("UPDATE shipping_tracking_numbers SET shipped_at = '" . (int) $shipped_at . "' WHERE id = '" . $id . "'");
    }
}

/**
 * An order's shipping details as its audit trail line compares them, a flat
 * list of fields. With more than one address each field names its address
 * (ship_to_<id>.ship_date). Pure.
 *
 * @param  array $ship_tos rows: id, ship_date, delivery_date
 * @param  array $parcels  rows: ship_to_id, number, carrier
 * @param  array $items    rows: id, ship_to_id, product_name,
 *                         shipped_quantity, show_shipped_quantity
 * @return array field => value
 */
function pg_shipment_correction_audit_fields($ship_tos, $parcels, $items)
{
    $fields = array();

    foreach ((array) $ship_tos as $ship_to) {
        $id = (int) $ship_to['id'];
        $prefix = (count($ship_tos) > 1) ? 'ship_to_' . $id . '.' : '';
        $numbers = array();

        foreach ((array) $parcels as $parcel) {
            if ((int) $parcel['ship_to_id'] === $id) {
                $carrier = trim((string) ($parcel['carrier'] ?? ''));
                $numbers[] = $parcel['number'] . (($carrier !== '') ? ' (' . $carrier . ')' : '');
            }
        }

        $fields[$prefix . 'ship_date'] = pg_shipment_date((string) $ship_to['ship_date']);
        $fields[$prefix . 'delivery_date'] = pg_shipment_date((string) $ship_to['delivery_date']);
        $fields[$prefix . 'tracking_numbers'] = implode(', ', $numbers);

        foreach ((array) $items as $item) {
            if ((int) $item['ship_to_id'] === $id) {
                $fields[$prefix . 'shipped_quantity.' . (int) $item['id'] . ' ' . $item['product_name']] = !empty($item['show_shipped_quantity'])
                    ? (string) (int) $item['shipped_quantity']
                    : '';
            }
        }
    }

    return $fields;
}

/**
 * pg_shipment_correction_audit_fields() of an order as it is stored now.
 *
 * @param  int $order_id
 * @return array
 */
function pg_shipment_correction_audit_read($order_id)
{
    $order = "order_id = '" . (int) $order_id . "'";

    return pg_shipment_correction_audit_fields(
        (array) db_items("SELECT id, ship_date, delivery_date FROM ship_tos WHERE " . $order . " ORDER BY id"),
        (array) db_items("SELECT ship_to_id, number, " . (pg_shipment_rows_ready() ? 'carrier' : "'' AS carrier") . "
            FROM shipping_tracking_numbers WHERE (" . $order . ") AND (TRIM(number) != '') ORDER BY id"),
        (array) db_items("SELECT id, ship_to_id, product_name, shipped_quantity, show_shipped_quantity
            FROM order_items WHERE (" . $order . ") AND (ship_to_id > 0) ORDER BY id"));
}

/**
 * Whether an order has an ERP invoice standing, with the ERP loaded when it
 * does.
 *
 * @param  int $order_id
 * @return bool
 */
function pg_shipment_correction_invoiced($order_id)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED
        || !db_value("SELECT id FROM erp_invoices WHERE order_id = '" . (int) $order_id . "' AND status <> 'cancelled' LIMIT 1")) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return true;
}

/**
 * The ship date an order's ERP invoice would state now, read before a save
 * writes the addresses (pg_shipment_correction_invoice_follow()).
 *
 * @param  int $order_id
 * @return string|null 'Y-m-d' or '0000-00-00', null for an order without an
 *                     invoice
 */
function pg_shipment_correction_invoice_date($order_id)
{
    return pg_shipment_correction_invoiced($order_id) ? erp_order_shipment((int) $order_id)['shipment_date'] : null;
}

/**
 * Carries the ship date just written on an order onto its ERP invoice
 * (erp_invoice_ship_date_follow()). The order is saved by then and stays
 * saved whatever goes wrong here.
 *
 * @param  int    $order_id
 * @param  string $before   pg_shipment_correction_invoice_date() before the save
 * @return void
 */
function pg_shipment_correction_invoice_follow($order_id, $before)
{
    try {
        if (pg_shipment_correction_invoiced($order_id)) {
            erp_invoice_ship_date_follow((int) $order_id, (string) $before);
        }
    } catch (Throwable $error) {
        pg_error_write(pg_error_entry('error', get_class($error),
            'Ship date of the invoice of order ' . (int) $order_id . ': ' . $error->getMessage(),
            $error->getFile(), $error->getLine(), pg_error_trace_short($error->getTrace())));
    }
}
