<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A parcel sent on an order long after its goods left: the repaired piece
 * going back to the customer, a spare part, a replacement. It is recorded on
 * the order like any parcel and the customer gets its number, but it is not
 * the shipment of the sale: what a sale's shipment starts once (the invoice,
 * the review request, the delivery message) does not start again for it.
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

// Days between the goods and a parcel from which the parcel is one sent
// later. Wide enough for a part of the order that was out of stock.
if (!defined('PG_SHIPMENT_LATER_DAYS')) {
    define('PG_SHIPMENT_LATER_DAYS', 60);
}

/**
 * When a parcel left, as its row says: the time kept for it, else the moment
 * its number was saved. 0 when neither is known, and for a number a carrier
 * label brought whose parcel nobody has reported on yet: a label can be made
 * long before the goods leave. Pure.
 *
 * @param  array $parcel shipping_tracking_numbers: shipped_at, created_at,
 *                       delivered_at, source, status
 * @return int unix time
 */
function pg_shipment_later_left($parcel)
{
    if (((string) ($parcel['source'] ?? '') === 'carrier') && ((int) ($parcel['delivered_at'] ?? 0) === 0)
        && in_array((string) ($parcel['status'] ?? ''), array('', 'created'), true)) {
        return 0;
    }

    return ((int) ($parcel['shipped_at'] ?? 0) > 0) ? (int) $parcel['shipped_at'] : (int) ($parcel['created_at'] ?? 0);
}

/**
 * Whether the goods of an address had all left more than
 * PG_SHIPMENT_LATER_DAYS ago, so that a parcel recorded now is one sent
 * later. Pure.
 *
 * A ship date alone says nothing: checkout writes its estimate there. It
 * counts beside a parcel number, or beside lines marked shipped in full. A
 * line marked shipped in part has goods still to leave.
 *
 * @param  array  $parcels   the address's numbered parcels before the save
 * @param  array  $items     its order lines before the save: quantity,
 *                           shipped_quantity, show_shipped_quantity
 * @param  string $ship_date the address's ship date before the save
 * @param  int    $now       unix time
 * @return bool
 */
function pg_shipment_later_send($parcels, $items, $ship_date, $now)
{
    $shown = 0;

    foreach ((array) $items as $item) {
        if (empty($item['show_shipped_quantity'])) {
            continue;
        }

        if ((int) $item['shipped_quantity'] < (int) $item['quantity']) {
            return false;
        }

        $shown++;
    }

    $left = 0;
    $sent = ($shown > 0) && ($shown === count((array) $items));

    foreach ((array) $parcels as $parcel) {
        $time = pg_shipment_later_left($parcel);
        $left = max($left, $time);
        // A row older than the times has none; its number is the proof.
        $sent = $sent || ($time > 0) || ((string) ($parcel['source'] ?? '') !== 'carrier');
    }

    $day = pg_shipment_date((string) $ship_date);

    if (($left === 0) && $sent && ($day !== '')) {
        $left = (int) strtotime($day . ' 12:00:00');
    }

    return $sent && ($left > 0) && ($left < (int) $now - PG_SHIPMENT_LATER_DAYS * 86400);
}

/**
 * Whether a parcel recorded now is one sent later, as the address is stored:
 * goods recorded as sent were announced as delivered, or
 * pg_shipment_later_send() says so of an address without that time. A
 * delivery date alone records nothing as sent: the number typed after it is
 * the sale's. Read before a save writes the parcel.
 *
 * @param  int $ship_to_id
 * @return bool
 */
function pg_shipment_later_read($ship_to_id)
{
    $ship_to_id = (int) $ship_to_id;

    if ($ship_to_id <= 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');

    $parcels = pg_shipment_later_parcels($ship_to_id);
    $items = (array) db_items("SELECT quantity, shipped_quantity, show_shipped_quantity FROM order_items WHERE ship_to_id = '" . $ship_to_id . "'");

    if (pg_delivery_told($ship_to_id) > 0) {
        return $parcels || (array_sum(array_column($items, 'shipped_quantity')) > 0);
    }

    return pg_shipment_later_send(
        $parcels,
        $items,
        (string) db_value("SELECT ship_date FROM ship_tos WHERE id = '" . $ship_to_id . "'"),
        time());
}

/**
 * The numbered parcels of an address with what the functions here read.
 *
 * @param  int $ship_to_id
 * @return array list of id, shipped_at, created_at, delivered_at, source, status
 */
function pg_shipment_later_parcels($ship_to_id)
{
    return (array) db_items(
        "SELECT id, " . (pg_shipment_rows_ready() ? 'shipped_at, created_at, delivered_at, source, status' : "0 AS shipped_at, 0 AS created_at, 0 AS delivered_at, '' AS source, '' AS status") . "
        FROM shipping_tracking_numbers
        WHERE (ship_to_id = '" . (int) $ship_to_id . "') AND (TRIM(number) != '')
        ORDER BY id ASC");
}

/**
 * The parcels of an address that were sent later: those behind the last gap
 * of more than PG_SHIPMENT_LATER_DAYS between two parcels. None while every
 * parcel left within that time of the one before. A row whose time is not
 * known counts with the first ones. Pure.
 *
 * @param  array $parcels pg_shipment_later_parcels()
 * @return int[] ids
 */
function pg_shipment_later_ids($parcels)
{
    $times = array();

    foreach ((array) $parcels as $parcel) {
        $times[(int) $parcel['id']] = pg_shipment_later_left($parcel);
    }

    asort($times);
    $later = array();
    $before = 0;

    foreach ($times as $id => $time) {
        if (($before > 0) && ($time - $before > PG_SHIPMENT_LATER_DAYS * 86400)) {
            $later = array();
            $later[] = $id;
        } elseif ($later) {
            $later[] = $id;
        }

        $before = max($before, $time);
    }

    sort($later);

    return $later;
}

/**
 * The shipment of the sale on an address that was sent something later: the
 * dates its own goods left and were due, and the parcels that are not the
 * sale's. Those are all behind the first gap of more than
 * PG_SHIPMENT_LATER_DAYS, so a piece repaired twice leaves the sale where it
 * was both times (pg_shipment_later_ids() names the newest shipment alone).
 * Pure.
 *
 * The address's ship date may be the later parcel's, saved with it, so the
 * day the sale's own last parcel left stands in for it. Its delivery date
 * stays while it lies before the first later parcel left: only then can it
 * be about the goods.
 *
 * @param  array  $parcels       pg_shipment_later_parcels()
 * @param  string $delivery_date the address's delivery date
 * @return array|null later (int[] ids), ship_date and delivery_date (Y-m-d,
 *                    or ''); null when nothing was sent later
 */
function pg_shipment_later_sale($parcels, $delivery_date)
{
    $times = array();

    foreach ((array) $parcels as $parcel) {
        $times[(int) $parcel['id']] = pg_shipment_later_left($parcel);
    }

    asort($times);
    $later = array();
    $left = 0;
    $next = 0;

    foreach ($times as $id => $time) {
        if ($later || (($left > 0) && ($time - $left > PG_SHIPMENT_LATER_DAYS * 86400))) {
            $next = $later ? $next : $time;
            $later[] = $id;
        } else {
            $left = max($left, $time);
        }
    }

    if (!$later) {
        return null;
    }

    sort($later);
    $delivery_date = pg_shipment_date((string) $delivery_date);

    return array(
        'later'         => $later,
        'ship_date'     => date('Y-m-d', $left),
        'delivery_date' => (($delivery_date !== '') && (strcmp($delivery_date, date('Y-m-d', $next)) < 0)) ? $delivery_date : '',
    );
}
