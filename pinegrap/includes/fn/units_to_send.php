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
 * - A counter sale was handed over as it was paid; of a line sold on
 *   pre-order with a typed quantity (counter_handover.php), that many were.
 * - Where a shipped quantity was typed, that many left, 0 too; where none
 *   was, all of the line left once its address has a parcel that left
 *   (pg_shipment_left_shop()), and none before. The orders' Shipped pill reads the same.
 * - Nothing recorded for the line: a new order's units are still here; of an
 *   order older than $waiting_days nobody knows. A line sold on pre-order
 *   counts from its own day, or the later one its product was put off to, on
 *   an order no older than PG_PREORDER_ORDER_DAYS, and with it the other
 *   lines of its address: they wait to leave together. So does a line whose
 *   address asked for a later day (the requested arrival date), from that day.
 * - ship_date and delivery_date are not read: the checkout fills them in as
 *   an estimate.
 * - A unit refunded without a return never left while an unsent one is
 *   there; a returned one had been sent, as far as so many were: a return
 *   may name goods that never left, and they are not sent after their money
 *   went back. A return that kept how many of its units never left when its
 *   money went back is read by that figure, whatever was sent since; one with
 *   money and the figure names other units than a refund by lines.
 * - A number typed alone speaks for what was in the shop until then: a unit
 *   refunded before the parcel left stayed there. A return recorded without
 *   money names the unit refunded before it, which had been sent after all.
 *
 * @param array $order        type (orders.type), order_date (unix time)
 * @param array $lines        rows of id, ship_to_id, quantity, shipped_quantity,
 *                            show_shipped_quantity (a quantity was typed),
 *                            tracked (its address has a parcel that left),
 *                            refunded (units the order screen's refunds gave
 *                            back), refunded_before (those of them noted
 *                            before the address's first parcel left),
 *                            returned (units of refunded returns), recorded
 *                            (those of them without money), unsent (those of
 *                            the returned that had not left when their money
 *                            went back), apart (units of the returns with
 *                            money that kept that figure),
 *                            preorder_date (Y-m-d) of a line sold on pre-order,
 *                            arrival_date (Y-m-d) its address asked for,
 *                            moved (its product's day lies within $waiting_days
 *                            or ahead)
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
    $advance = function ($line) use ($placed, $since, $now) {
        $day = (string) ($line['preorder_date'] ?? '');
        $from = date('Y-m-d', $since);

        return ((($day !== '') && (($day >= $from) || !empty($line['moved']))) || ((string) ($line['arrival_date'] ?? '') >= $from)) && ($placed >= (int) $now - PG_PREORDER_ORDER_DAYS * 86400);
    };
    $waiting = array();

    foreach (($placed < $since) ? array_filter($lines, $advance) : array() as $line) {
        $waiting[(int) ($line['ship_to_id'] ?? 0)] = true;
    }

    unset($waiting[0]);

    foreach ($lines as $line) {
        $ordered = max(0, (int) ($line['quantity'] ?? 0));
        $sent = min($ordered, max(0, (int) ($line['shipped_quantity'] ?? 0)));
        $typed = !empty($line['show_shipped_quantity']) || ($sent > 0);
        $known = true;
        $day = (string) ($line['preorder_date'] ?? '');
        $old = ($placed < $since) && !$advance($line) && !isset($waiting[(int) ($line['ship_to_id'] ?? 0)]);

        if ((string) ($order['type'] ?? '') === 'local') {
            $sent = (($day !== '') && !empty($line['show_shipped_quantity'])) ? $sent : $ordered;
        } elseif (!$typed) {
            $sent = !empty($line['tracked']) ? $ordered : 0;
            $known = !empty($line['tracked']) || !$old;
        }

        // A refund by lines and a return may name the same unit.
        $returned = max(0, (int) ($line['returned'] ?? 0));
        $unsent = min($returned, max(0, (int) ($line['unsent'] ?? 0)));
        $given = max($returned, (int) ($line['apart'] ?? 0) + (int) ($line['refunded'] ?? 0));
        $refunded = min($ordered - $sent, $given - min($returned - $unsent, $sent));

        if (!$typed && !empty($line['tracked']) && ((string) ($order['type'] ?? '') !== 'local')) {
            $stayed = $unsent + max(0, (int) ($line['refunded_before'] ?? 0) - (int) ($line['recorded'] ?? 0));
            $refunded = max(0, min($stayed, $ordered - $returned + $unsent));
            $sent = $ordered - $refunded;
        }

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
 * The units of a line the order screen's refunds gave back before a time.
 * Pure.
 *
 * @param array $notes   pg_orders_refund_notes() of the order
 * @param int   $line_id
 * @param int   $time    unix time; 0 when it is not known, which is before
 *                       nothing
 * @return int
 */
function pg_units_refunded_before(array $notes, $line_id, $time)
{
    $units = 0;

    foreach ($notes as $note) {
        if (($note['at'] > 0) && ($note['at'] < (int) $time)) {
            $units += (int) ($note['lines'][(int) $line_id] ?? 0);
        }
    }

    return $units;
}

/**
 * When a parcel left, in SQL: when its number was recorded, or the earlier
 * day it is said to have left. A corrected number is a row of its own that
 * keeps the first one's day. For MySQL and SQLite both.
 *
 * @param string $alias the shipping_tracking_numbers row of the query
 * @return string
 */
function pg_shipment_left_time_sql($alias)
{
    return "(CASE WHEN " . $alias . ".shipped_at > 0 AND " . $alias . ".shipped_at < " . $alias . ".created_at"
        . " THEN " . $alias . ".shipped_at ELSE " . $alias . ".created_at END)";
}

/**
 * The words behind the Shipping pills (pg_order_view_states()) of a few
 * orders, read together: for a page of them or for one.
 *
 * @param array $orders order id => orders.status
 * @return array order id => shipping (none, partial, shipped, delivered,
 *               returned; null where no pill is drawn), addresses (ship_to_id
 *               => such a word); an order with no line to an address is absent
 */
function pg_orders_shipping_states(array $orders)
{
    $ids = pg_order_list_ids(array_keys($orders));
    $addresses = $ids ? pg_order_addresses_refunded(pg_order_list_addresses(
        (array) db_items(pg_order_list_ship_lines_sql($ids)),
        (array) db_items(pg_order_list_parcels_sql($ids, pg_shipment_rows_ready())))) : array();
    $states = array();

    foreach ($addresses as $order_id => $of_order) {
        $states[(int) $order_id] = pg_order_view_states(array('status' => (string) $orders[$order_id]), $of_order, '')['states'];
    }

    return $states;
}

/**
 * The orders whose Shipping pill reads Partially shipped.
 *
 * @param int[] $order_ids
 * @return int[]
 */
function pg_orders_part_shipped(array $order_ids)
{
    return array_keys(array_filter(pg_orders_shipping_states(array_fill_keys($order_ids, 'complete')), function ($state) {
        return $state['shipping'] === 'partial';
    }));
}

/**
 * Whether a unit of a line's rest is in the shop, of a line sent in part, in
 * SQL: the line took more from the stock than it sent (a bundle: every
 * component does), or its product tracks no stock and is out. A line with no
 * stock record, one from before the units taken were kept, says no: nobody
 * knows of its rest, and it may be years old. pg_units_parcel_carries() reads
 * the same of one line. For MySQL and SQLite both.
 *
 * @param string    $line     the order_items row's alias in the query
 * @param string    $today    Y-m-d
 * @param bool|null $taken    the lines and the bundles' components keep the
 *                            units they took; null asks the schema
 * @param bool|null $preorder pg_preorder_address_ready(), read when null
 * @return string
 */
function pg_units_rest_here_sql($line, $today, $taken = null, $preorder = null)
{
    if (!(($taken === null) ? pg_schema_has('order_items', 'stock_taken') : $taken)) {
        return '(1 = 0)';
    }

    $parts = ($taken === null) ? pg_schema_has('order_item_components', 'stock_taken') : (bool) $taken;
    $out = (($preorder === null) ? pg_preorder_address_ready() : $preorder) ? 'NOT ' . pg_preorder_line_waits_sql($today, false, true) : '1';

    return "EXISTS (SELECT 1 FROM order_items LEFT JOIN products ON products.id = order_items.product_id WHERE order_items.id = " . $line . ".id AND CASE"
        . ($parts ? " WHEN EXISTS (SELECT 1 FROM order_item_components AS part WHERE part.order_item_id = order_items.id)"
            . " THEN NOT EXISTS (SELECT 1 FROM order_item_components AS part LEFT JOIN products AS part_product ON part_product.id = part.product_id"
            . " WHERE part.order_item_id = order_items.id AND (part.stock_taken IS NULL"
            . " OR (part_product.inventory = 1 AND part.stock_taken < part.quantity * (order_items.shipped_quantity + 1))))" : '')
        . " WHEN order_items.stock_taken IS NULL THEN 0"
        . " WHEN products.inventory = 1 THEN order_items.stock_taken > order_items.shipped_quantity"
        . " ELSE " . $out . " END)";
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
 * pg_units_to_send() of an order's lines, by the address they go to.
 *
 * @param int        $order_id
 * @param array|null $units    pg_orders_units_to_send() of this order's lines
 *                             (its row of the answer), for a screen that read
 *                             them; null reads them now
 * @return array ship_to id => list of units
 */
function pg_order_address_units($order_id, $units = null)
{
    $order_id = (int) $order_id;
    $units = is_array($units) ? $units : (($order_id > 0) ? (pg_orders_units_to_send(array($order_id))[$order_id] ?? array()) : array());
    $addresses = array();

    if (!$units) {
        return $addresses;
    }

    foreach ((array) db_items("SELECT id, ship_to_id FROM order_items WHERE (order_id = '" . $order_id . "') AND (ship_to_id > 0)") as $line) {
        if (isset($units[(int) $line['id']])) {
            $addresses[(int) $line['ship_to_id']][] = $units[(int) $line['id']];
        }
    }

    return $addresses;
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
    return array_keys(array_filter(pg_order_address_units($order_id), 'pg_units_part_sent'));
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
 * @param array    $more      order id => line id => units to count as refunded
 *                            by lines beside the recorded ones: a refund that
 *                            is only planned, below 0 for one to leave out
 * @return array order id => pg_units_to_send()
 */
function pg_orders_units_to_send(array $order_ids, $now = null, array $more = array())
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

        // The later days asked for count only where the order's own is past.
        $older = array_filter($orders, function ($order) use ($now) {
            return (int) $order['order_date'] < $now - PG_PICK_WAITING_DAYS * 86400;
        });
        $wanted = array();

        foreach ($older ? (array) db_items("SELECT id, arrival_date FROM ship_tos WHERE (order_id IN (" . implode(',', array_keys($older)) . ")) AND " . pg_arrival_day_recent_sql(PG_PICK_WAITING_DAYS, $now)) : array() as $address) {
            $wanted[(int) $address['id']] = $address['arrival_date'];
        }

        // An address with a parcel that left, and when the first did; one on
        // no address speaks for the whole order.
        $tracked = array();
        $first_left = pg_shipment_rows_ready() ? 'MIN(' . pg_shipment_left_time_sql('parcel') . ')' : '0';

        foreach ((array) db_items("SELECT parcel.order_id, parcel.ship_to_id, " . $first_left . " AS first_left FROM shipping_tracking_numbers AS parcel WHERE (parcel.order_id IN (" . $in . ")) AND " . pg_shipment_left_shop_sql('parcel') . " GROUP BY parcel.order_id, parcel.ship_to_id") as $parcel) {
            $tracked[(int) $parcel['order_id']][(int) $parcel['ship_to_id']] = (int) $parcel['first_left'];
        }

        $refunds = pg_orders_units_refunded($chunk);
        $notes = pg_orders_refund_notes(array_keys(array_intersect_key($refunds, $tracked)));

        foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.ship_to_id, order_items.quantity, order_items.shipped_quantity, order_items.show_shipped_quantity" . (pg_order_item_preorder_ready() ? ', order_items.preorder_date, ' . pg_preorder_line_moved_sql(date('Y-m-d', $now - PG_PICK_WAITING_DAYS * 86400)) . ' AS moved' : '') . "
            FROM order_items
            WHERE (order_items.order_id IN (" . $in . "))" . pg_order_item_active_sql() . "
            ORDER BY order_items.id") as $line) {
            $order_id = (int) $line['order_id'];
            $left = array_intersect_key($tracked[$order_id] ?? array(), array((int) $line['ship_to_id'] => true, 0 => true));
            $line['tracked'] = (bool) $left;
            $line['arrival_date'] = $wanted[(int) $line['ship_to_id']] ?? '';
            $line['refunded_before'] = ($left && isset($notes[$order_id])) ? pg_units_refunded_before($notes[$order_id], $line['id'], min($left)) : 0;
            $line += $refunds[$order_id][(int) $line['id']] ?? array('refunded' => 0, 'returned' => 0);
            $line['refunded'] = max(0, (int) $line['refunded'] + (int) ($more[$order_id][(int) $line['id']] ?? 0));
            $lines[$order_id][] = $line;
        }

        foreach ($orders as $order_id => $order) {
            $out[$order_id] = pg_units_to_send($order, $lines[$order_id] ?? array(), $now, PG_PICK_WAITING_DAYS);
        }
    }

    return $out;
}

/**
 * The units of the orders' lines that money went back for: by the order
 * screen's refunds by lines, and by returns
 * (pg_credit_points_orders_counted() reads both). An order with neither is
 * not in the answer.
 *
 * @param int[] $order_ids whole numbers above 0
 * @return array order id => line id => refunded, returned, recorded (those of
 *               the returned without money); with unsent and apart
 *               (pg_orders_units_unsent()) where a return kept them
 */
function pg_orders_units_refunded(array $order_ids)
{
    $out = array();

    foreach (pg_credit_points_orders_counted($order_ids) as $order_id => $lines) {
        foreach ($lines as $line_id => $kinds) {
            $out[$order_id][(int) $line_id] = array(
                'refunded' => (int) ($kinds['screen'] ?? 0),
                'returned' => (int) ($kinds['paid'] ?? 0) + (int) ($kinds['recorded'] ?? 0),
                'recorded' => (int) ($kinds['recorded'] ?? 0),
            );
        }
    }

    $with_returns = array_filter($out, function ($lines) {
        return array_sum(array_column($lines, 'returned')) > 0;
    });

    foreach (pg_orders_units_unsent(array_keys($with_returns)) as $order_id => $lines) {
        foreach (array_intersect_key($lines, $out[$order_id]) as $line_id => $figures) {
            $out[$order_id][$line_id] += $figures;
        }
    }

    return $out;
}

/**
 * Whether a returned line keeps how many of its units had not left the shop
 * when its money went back (order_return_items.unsent_quantity).
 *
 * @return bool
 */
function pg_return_unsent_ready()
{
    return pg_returns_ready() && pg_schema_has('order_return_items', 'unsent_quantity');
}

/**
 * What the refunded returns of the orders kept about their units that had not
 * left the shop. A line whose returns kept nothing is not in the answer.
 *
 * @param int[] $order_ids whole numbers above 0
 * @return array order id => line id => unsent (such units), apart (all units
 *               of the returns with money that kept the figure)
 */
function pg_orders_units_unsent(array $order_ids)
{
    if (!$order_ids || !pg_return_unsent_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    $out = array();

    foreach ((array) db_items("SELECT rt.order_id, ri.order_item_id, SUM(ri.unsent_quantity) AS unsent,
            SUM(CASE WHEN " . pg_return_only_recorded_sql('rt') . " THEN 0 ELSE ri.quantity END) AS apart
        FROM order_returns AS rt
        INNER JOIN order_return_items AS ri ON ri.return_id = rt.id
        WHERE (rt.order_id IN (" . implode(',', array_map('intval', $order_ids)) . ")) AND (rt.refunded_at > 0) AND (ri.unsent_quantity IS NOT NULL)
        GROUP BY rt.order_id, ri.order_item_id") as $row) {
        $out[(int) $row['order_id']][(int) $row['order_item_id']] = array('unsent' => (int) $row['unsent'], 'apart' => (int) $row['apart']);
    }

    return $out;
}

/**
 * The orders' refunds by lines from the order screen, each with its time.
 *
 * @param int[] $order_ids whole numbers above 0
 * @return array order id => list of at (unix time), lines (line id => units)
 */
function pg_orders_refund_notes(array $order_ids)
{
    if (!$order_ids || !pg_schema_has('order_refunds', 'notes')) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT order_id, notes, UNIX_TIMESTAMP(created_at) AS noted_at FROM order_refunds
        WHERE (order_id IN (" . implode(',', array_map('intval', $order_ids)) . ")) AND (refund_type = 'refund') AND (notes LIKE '%lines:%')
        ORDER BY id") as $row) {
        $out[(int) $row['order_id']][] = array('at' => (int) $row['noted_at'], 'lines' => pg_credit_points_screen_noted(array($row['notes'])));
    }

    return $out;
}
