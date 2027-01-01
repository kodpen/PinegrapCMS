<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * When an address of an order was announced as delivered: the time its last
 * goods arrived, kept in ship_tos.delivered_told_at (0 while it was not
 * announced). The one rule of when an address is delivered, the one write
 * that announces it, and the one reader of the time.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

/**
 * @return bool ship_tos.delivered_told_at exists
 */
function pg_delivery_told_ready()
{
    return pg_schema_has('ship_tos', 'delivered_told_at');
}

/**
 * The columns a query over ship_tos adds for pg_delivery_told().
 *
 * @return string
 */
function pg_delivery_told_column()
{
    return pg_delivery_told_ready() ? 'ship_tos.delivered_told_at' : '0 AS delivered_told_at';
}

/**
 * When an address was announced as delivered: what every reader of "this
 * order was delivered" asks. 0 while it was not, and for an older address or
 * one sent without tracking that has no such time; those are read from their
 * parcels and dates as before.
 *
 * @param  array|int $ship_to a ship_tos row with delivered_told_at, or an id
 * @return int unix time
 */
function pg_delivery_told($ship_to)
{
    if (is_array($ship_to)) {
        return max(0, (int) ($ship_to['delivered_told_at'] ?? 0));
    }

    if (((int) $ship_to <= 0) || !pg_delivery_told_ready()) {
        return 0;
    }

    return max(0, (int) db_value("SELECT delivered_told_at FROM ship_tos WHERE id = '" . (int) $ship_to . "'"));
}

/**
 * When a whole order was delivered, in SQL: the latest of its addresses'
 * times, 0 while one that has goods keeps none. For MySQL and SQLite both.
 *
 * @param bool|null $ready pg_delivery_told_ready(), read when null
 * @return string over an orders row
 */
function pg_delivery_told_order_sql($ready = null)
{
    if (!(($ready === null) ? pg_delivery_told_ready() : $ready)) {
        return '0';
    }

    return "COALESCE((SELECT CASE WHEN MIN(told.delivered_told_at) > 0 THEN MAX(told.delivered_told_at) ELSE 0 END
        FROM ship_tos AS told
        WHERE (told.order_id = orders.id)
            AND (told.id IN (SELECT told_line.ship_to_id FROM order_items AS told_line WHERE told_line.order_id = orders.id))), 0)";
}

/**
 * What the delivery of an address still waits for. Pure.
 *
 * - An order cancelled or refunded in full waits for nothing.
 * - Every numbered parcel has to arrive. One that came back to the sender
 *   waits for the parcel sent after it, as the Shipped pill does
 *   (pg_shipment_made_good()).
 * - Every unit to deliver has to be sent (pg_units_to_send()); one refunded
 *   before it left is none. Where nothing is recorded as sent and no parcel
 *   arrived, a delivery date alone says that all of it did.
 *
 * @param  array $parcels the numbered parcels: status, status_at,
 *                        shipped_at, delivered_at
 * @param  array $units   pg_units_to_send() of the address's lines
 * @param  bool  $closed  the order is cancelled or refunded in full
 * @return string '' for nothing, on_road, returned or unsent
 */
function pg_delivery_told_waits($parcels, $units, $closed)
{
    if ($closed) {
        return '';
    }

    $arrived = false;
    $returned = false;

    foreach (pg_shipment_without_made_good($parcels) as $parcel) {
        if ((int) $parcel['delivered_at'] > 0) {
            $arrived = true;
        } elseif ((string) $parcel['status'] === 'returned') {
            $returned = true;
        } else {
            return 'on_road';
        }
    }

    if ($returned) {
        return 'returned';
    }

    $left = array_sum(array_column((array) $units, 'to_send'));

    return (($left > 0) && ($arrived || pg_units_part_sent((array) $units))) ? 'unsent' : '';
}

/**
 * Whether a parcel of an address is on its way while another has arrived:
 * the return period, which runs from the last goods, has not begun. One
 * recorded more than PG_SHIPMENT_LATER_DAYS ago is not waited for here:
 * nobody recorded its arrival. Pure.
 *
 * @param  array  $parcels rows of status, created_at, delivered_at
 * @param  string $today   Y-m-d
 * @return bool
 */
function pg_delivery_told_on_road($parcels, $today)
{
    $since = (int) strtotime($today) - PG_SHIPMENT_LATER_DAYS * 86400;
    $road = array_filter((array) $parcels, function ($parcel) use ($since) {
        return ((int) $parcel['delivered_at'] === 0) && ((string) $parcel['status'] !== 'returned') && ((int) $parcel['created_at'] >= $since);
    });

    return $road && (pg_delivery_told_time($parcels) > 0);
}

/**
 * The time an address's last goods arrived: its last parcel's arrival, or
 * the time a caller names for goods that have no parcel. Pure.
 *
 * @param  array $parcels rows with delivered_at
 * @param  int   $time    unix time, 0 for none
 * @return int 0 when nothing arrived
 */
function pg_delivery_told_time($parcels, $time = 0)
{
    return max(array_merge(array(0, (int) $time), array_map('intval', array_column((array) $parcels, 'delivered_at'))));
}

/**
 * Whether an order is cancelled or its money went back in full.
 *
 * @param  int $order_id
 * @return bool
 */
function pg_delivery_told_closed($order_id)
{
    $columns = array('id', 'status', 'total', 'payment_method', 'transaction_id', 'order_date');

    foreach (array('refund_status', 'refunded_amount', 'paid_at', 'type') as $column) {
        if (pg_schema_has('orders', $column)) {
            $columns[] = $column;
        }
    }

    $refunds = pg_schema_has('order_refunds', 'refund_type');
    $order = db_item(
        "SELECT " . implode(', ', $columns) . ",
            " . pg_order_gift_card_came_sql('orders.id', $refunds) . " AS gift_card_redeemed,
            " . pg_order_gift_card_owed_sql('orders.id', $refunds) . " AS gift_card_owed
        FROM orders
        WHERE id = '" . (int) $order_id . "'");

    return is_array($order) && $order
        && (in_array((string) $order['status'], array('cancelled', 'canceled'), true) || pg_order_refunded_in_full($order));
}

/**
 * What the delivery of every address of an order asks of the order, for a
 * screen that draws them all.
 *
 * @param  int        $order_id
 * @param  array|null $units    as pg_order_address_units() takes them
 * @return array units (ship_to id => list of units), closed
 */
function pg_delivery_told_order_read($order_id, $units = null)
{
    return array('units' => pg_order_address_units($order_id, $units), 'closed' => pg_delivery_told_closed($order_id));
}

/**
 * Where the delivery of an address stands.
 *
 * @param  int        $order_id
 * @param  int        $ship_to_id
 * @param  array|null $read       pg_delivery_told_order_read() of a screen
 *                                that draws every address; null reads it now
 * @return array told (pg_delivery_told()), parcels (numbered rows), units
 *               (pg_units_to_send() of its lines), waits
 *               (pg_delivery_told_waits()), arrived (pg_delivery_told_time())
 */
function pg_delivery_told_state($order_id, $ship_to_id, $read = null)
{
    $read = is_array($read) ? $read : pg_delivery_told_order_read($order_id);
    $parcels = pg_delivery_told_parcels($ship_to_id);
    $units = $read['units'][(int) $ship_to_id] ?? array();

    return array(
        'told'    => pg_delivery_told((int) $ship_to_id),
        'parcels' => $parcels,
        'units'   => $units,
        'waits'   => pg_delivery_told_waits($parcels, $units, $read['closed']),
        'arrived' => pg_delivery_told_time($parcels),
    );
}

/**
 * The numbered parcels of an address with what the functions here read; none
 * before the parcel columns exist.
 *
 * @param  int $ship_to_id
 * @return array list of id, status, status_at, shipped_at, delivered_at,
 *               created_at, source
 */
function pg_delivery_told_parcels($ship_to_id)
{
    if (!pg_shipment_rows_ready()) {
        return array();
    }

    return (array) db_items(
        "SELECT id, status, status_at, shipped_at, delivered_at, created_at, source
        FROM shipping_tracking_numbers
        WHERE (ship_to_id = '" . (int) $ship_to_id . "') AND (TRIM(number) != '')
        ORDER BY id ASC");
}

/**
 * Announces an address as delivered once nothing of it is waited for any
 * more, and keeps the time its last goods arrived. Of several calls at the
 * same moment the one whose write changes the row from 0 announces.
 *
 * @param  int  $order_id
 * @param  int  $ship_to_id
 * @param  int  $time   when goods without a parcel arrived, 0 for none
 * @param  bool $notify also tell the customer; the event goes out either way
 * @param  bool $by_staff staff say that nothing more will be sent
 * @return bool true when this call announced the delivery
 */
function pg_delivery_told_settle($order_id, $ship_to_id, $time, $notify, $by_staff = false)
{
    if (!pg_delivery_told_ready()) {
        return false;
    }

    $state = pg_delivery_told_state($order_id, $ship_to_id);
    $at = pg_delivery_told_time($state['parcels'], $time);

    if (($state['told'] > 0) || ($at <= 0) || (($state['waits'] !== '') && (!$by_staff || ($state['waits'] === 'on_road')))) {
        return false;
    }

    db("UPDATE ship_tos SET delivered_told_at = '" . (int) $at . "'
        WHERE (id = '" . (int) $ship_to_id . "') AND (delivered_told_at = 0)");

    if (mysqli_affected_rows(db::$con) < 1) {
        return false;
    }

    pg_shipment_delivered_announce($ship_to_id, $at, $notify);

    return true;
}

/**
 * The addresses of an order whose rest was refunded or cancelled after goods
 * of it arrived: each is delivered since its last arrival. Webhooks and flows
 * hear of it, the customer gets no message.
 *
 * @param  int $order_id
 * @return int how many addresses
 */
function pg_delivery_told_order($order_id)
{
    if (((int) $order_id <= 0) || !pg_delivery_told_ready() || !pg_shipment_rows_ready()) {
        return 0;
    }

    $told = 0;

    foreach ((array) db_values(
        "SELECT ship_tos.id
        FROM ship_tos
        WHERE
            (ship_tos.order_id = '" . (int) $order_id . "')
            AND (ship_tos.delivered_told_at = 0)
            AND EXISTS (
                SELECT 1 FROM shipping_tracking_numbers AS parcel
                WHERE (parcel.ship_to_id = ship_tos.id) AND (TRIM(parcel.number) != '') AND (parcel.delivered_at > 0))
        ORDER BY ship_tos.id ASC") as $ship_to_id) {
        // A repaired piece's arrival is not the order's.
        if (!pg_shipment_later_ids(pg_delivery_told_parcels($ship_to_id))) {
            $told += pg_delivery_told_settle($order_id, (int) $ship_to_id, 0, false) ? 1 : 0;
        }
    }

    return $told;
}

/**
 * A restored order waits again for what its cancellation gave up: the time
 * goes from an address with such goods, and their arrival announces it.
 * A parcel sent after the time is not one of them.
 *
 * @param  int $order_id
 * @return void
 */
function pg_delivery_told_restored($order_id)
{
    if (!pg_delivery_told_ready()) {
        return;
    }

    foreach ((array) db_values("SELECT id FROM ship_tos WHERE (order_id = '" . (int) $order_id . "') AND (delivered_told_at > 0)") as $ship_to_id) {
        $state = pg_delivery_told_state($order_id, (int) $ship_to_id);
        $sale = array_filter($state['parcels'], function ($parcel) use ($state) {
            return !pg_delivery_told_parcel_after($parcel, $state['told']);
        });

        if (pg_delivery_told_waits($sale, $state['units'], false) !== '') {
            db("UPDATE ship_tos SET delivered_told_at = 0 WHERE id = '" . (int) $ship_to_id . "'");
        }
    }

    pg_shop_off_delivery_changed();
}

/**
 * Whether a parcel was sent after its address was announced as delivered: a
 * spare part or a replacement. One that had arrived by then is the sale's,
 * whenever its number was typed. Pure.
 *
 * @param  array $parcel pg_delivery_told_parcels() row
 * @param  int   $told   pg_delivery_told()
 * @return bool
 */
function pg_delivery_told_parcel_after($parcel, $told)
{
    $arrived = (int) $parcel['delivered_at'];

    return !(($arrived > 0) && ($arrived <= (int) $told)) && (pg_shipment_later_left($parcel) > (int) $told);
}

/**
 * Whether the delivery date a save writes is about such a parcel, and no
 * correction of the delivery. An emptied date takes the delivery back. Pure.
 *
 * @param  int    $told          pg_delivery_told()
 * @param  array  $parcels       pg_delivery_told_parcels()
 * @param  string $delivery_date the delivery date the save writes
 * @return bool
 */
function pg_delivery_told_sent_after($told, $parcels, $delivery_date)
{
    if (((int) $told <= 0) || (pg_shipment_date($delivery_date) === '')) {
        return false;
    }

    foreach ((array) $parcels as $parcel) {
        if (pg_delivery_told_parcel_after($parcel, $told)) {
            return true;
        }
    }

    return false;
}

/**
 * The time an address keeps after a save of its parcels and dates. Pure.
 *
 * The sale's own parcels are those that had arrived by the time kept. One
 * taken back, or replaced by a number that has not arrived, clears it; one
 * whose day was corrected, or whose number was removed, moves it to the last
 * arrival left. Goods without a parcel follow the delivery date staff typed.
 *
 * @param  int    $told   the time before the save
 * @param  array  $before pg_delivery_told_parcels() before the save
 * @param  array  $after  the same after it
 * @param  string $day    the delivery date before the save
 * @param  string $new    the delivery date the save writes
 * @param  bool   $later  pg_delivery_told_sent_after()
 * @param  int    $now    unix time
 * @return int 0 when the delivery was taken back
 */
function pg_delivery_told_corrected($told, $before, $after, $day, $new, $later, $now)
{
    $told = (int) $told;

    if ($told <= 0) {
        return 0;
    }

    $day = pg_shipment_date($day);
    $new = pg_shipment_date($new);

    // Emptied: staff say that it was not delivered.
    if (($new === '') && ($day === date('Y-m-d', $told))) {
        return 0;
    }

    $own = array_filter(array_map('intval', array_column((array) $before, 'delivered_at', 'id')), function ($time) use ($told) {
        return ($time > 0) && ($time <= $told);
    });
    $stored = array_map('intval', array_column((array) $after, 'delivered_at', 'id'));
    $added = array_diff_key($stored, array_column((array) $before, 'id', 'id'));
    $kept = array_intersect_key($stored, $own);
    $typed = !in_array($told, $own, true);

    if ($kept != $own) {
        $removed = (count($kept) < count($own));

        if (in_array(0, $kept, true) || ($removed && in_array(0, $added, true))) {
            return 0;
        }

        $last = max(array_merge(array(0), $kept, $removed ? array_values($added) : array()));

        if (!$typed) {
            return $last;
        }
    }

    // The day of goods that had no parcel to keep it on.
    if ($typed && !$later && ($new !== $day) && ($day === date('Y-m-d', $told))) {
        return (($new !== '') && ($new <= date('Y-m-d', (int) $now))) ? max(array_merge(array(pg_shipment_day_time($new, $now)), array_values($kept))) : 0;
    }

    return $told;
}

/**
 * Writes pg_delivery_told_corrected() for an address. Nobody is told: a
 * delivery taken back is announced when it comes again.
 *
 * @param  int    $ship_to_id
 * @param  int    $told   the time before the save
 * @param  array  $before pg_delivery_told_parcels() before the save
 * @param  string $day    the delivery date before the save
 * @param  string $new    the delivery date the save writes
 * @param  bool   $later  pg_delivery_told_sent_after()
 * @return void
 */
function pg_delivery_told_follow($ship_to_id, $told, $before, $day, $new, $later)
{
    if ((int) $told <= 0) {
        return;
    }

    $at = pg_delivery_told_corrected($told, $before, pg_delivery_told_parcels($ship_to_id), $day, $new, $later, time());

    if ($at !== (int) $told) {
        db("UPDATE ship_tos SET delivered_told_at = '" . (int) $at . "'
            WHERE (id = '" . (int) $ship_to_id . "') AND (delivered_told_at = '" . (int) $told . "')");
        pg_shop_off_delivery_changed();
    }
}

/**
 * Whether View Order offers "Mark as delivered" for an address and why its
 * delivery was not announced: goods arrived, nothing is on its way, and what
 * is left is something only staff know will not come. A part refund typed as
 * an amount names no line, so such an address would wait for ever. Pure but
 * for lang().
 *
 * @param  array $state pg_delivery_told_state()
 * @return string the reason, plain text; '' when it is not offered
 */
function pg_delivery_told_reason($state)
{
    if (($state['told'] > 0) || ($state['arrived'] <= 0) || ($state['waits'] === 'on_road')) {
        return '';
    }

    if ($state['waits'] === 'unsent') {
        return lang(array(
            'string' => 'What was sent has arrived, but units not recorded as sent: {var:1}. The delivery is announced once they arrive too. If they will not be sent, because you refunded an amount for them for example, mark this address as delivered.',
            'vars'   => array((int) array_sum(array_column($state['units'], 'to_send'))),
        ));
    }

    return ($state['waits'] === 'returned')
        ? lang('A parcel of this address came back to the sender. The delivery is announced once it is sent again and arrives. If it will not be sent again, mark this address as delivered.')
        : lang('Every parcel of this address has arrived, but its delivery was not announced.');
}

/**
 * The reason and the button on View Order's shipment card. The state comes
 * from the database; nothing is drawn on a cancelled or incomplete order.
 *
 * @param  int        $order_id
 * @param  int        $ship_to_id
 * @param  string     $status orders.status
 * @param  array|null $read   as pg_delivery_told_state() takes it
 * @return string HTML
 */
function pg_delivery_told_card($order_id, $ship_to_id, $status, $read = null)
{
    if (!pg_delivery_told_ready() || in_array((string) $status, array('incomplete', 'cancelled', 'canceled'), true)) {
        return '';
    }

    $state = pg_delivery_told_state($order_id, $ship_to_id, $read);
    $reason = pg_shipment_later_ids($state['parcels']) ? '' : pg_delivery_told_reason($state);

    if ($reason === '') {
        return '';
    }

    $help = 'pg_delivered_mark_help_' . (int) $ship_to_id;

    return '<div class="pg-shipment-mark pg-print-none mt-5">
            <button type="submit" name="submit_mark_delivered" value="' . (int) $ship_to_id . '" class="pg-button pg-button-quiet pg-button-sm" aria-describedby="' . $help . '"><i class="bi bi-box-seam me-1" aria-hidden="true"></i>' . h(lang('Mark as delivered')) . '</button>
            <p class="form-text fg-secondary mb-0 mt-2" id="' . $help . '">' . h($reason) . ' ' . h(lang('The day the last parcel arrived counts. The customer gets no message.')) . '</p>
        </div>';
}

/**
 * "Mark as delivered" on View Order: staff say that nothing more will be
 * sent. Checked again here, since the screen may be older than the address.
 * The day goes into the delivery date, which staff empty to take it back.
 *
 * @param  int $order_id
 * @param  int $ship_to_id
 * @return bool false when the address no longer waits for it
 */
function pg_delivery_told_mark($order_id, $ship_to_id)
{
    $order = db_item(
        "SELECT orders.order_number, orders.status
        FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE (ship_tos.id = '" . (int) $ship_to_id . "') AND (ship_tos.order_id = '" . (int) $order_id . "')");

    if (!$order || (pg_delivery_told_card($order_id, $ship_to_id, $order['status']) === '')
        || !pg_delivery_told_settle($order_id, $ship_to_id, 0, false, true)) {
        return false;
    }

    db("UPDATE ship_tos SET delivery_date = '" . date('Y-m-d', pg_delivery_told((int) $ship_to_id)) . "' WHERE id = '" . (int) $ship_to_id . "'");

    log_activity(lang(array('string' => 'An address of order ({var:1}) was marked as delivered.', 'vars' => array($order['order_number']))));

    return true;
}

/**
 * The time the upgrade keeps for an address of before the column: its last
 * arrival, where nothing of it is waited for. The return period runs from
 * that time, so 0, read as before, stays where it would be wrong: a part is
 * still to come (the period would end before it), or a parcel left more than
 * PG_SHIPMENT_LATER_DAYS after the one before (a repaired piece would open
 * the return of an old sale again). Pure.
 *
 * @param  array $parcels pg_delivery_told_parcels()
 * @param  array $units   pg_units_to_send() of its lines
 * @param  bool  $closed  the order is cancelled or refunded in full
 * @return int unix time
 */
function pg_delivery_told_older($parcels, $units, $closed)
{
    return ((pg_shipment_later_sale($parcels, '') === null) && (pg_delivery_told_waits($parcels, $units, $closed) === ''))
        ? pg_delivery_told_time($parcels)
        : 0;
}
