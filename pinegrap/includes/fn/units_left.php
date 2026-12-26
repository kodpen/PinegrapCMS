<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a parcel carries of an order line the shop holds only a part of: a
 * line sold on back order, before its day or beyond the stock. Its label
 * declares those units, and once the parcel left they are written as the
 * line's shipped quantity, so the rest goes on waiting for its goods.
 *
 * The figure is stored because it cannot be read afterwards: when the rest
 * comes in the line has taken all of its units (order_items.stock_taken), and
 * the first parcel would read as if it had carried them.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');

/**
 * The units of a line the next parcel carries, when they are fewer than those
 * still to send. Pure.
 *
 * @param int      $to_send units of the line still to send
 * @param int      $sent    units of it that left before
 * @param array    $parts   what the line takes from the stock, the product
 *                          itself or a bundle's components: each (units in
 *                          one of the line), taken (stock_taken, null when not
 *                          recorded), tracked (the product tracks its stock)
 * @param int|null $packed  units of it in the box where a pack counted them,
 *                          null without a count
 * @return int|null null when nothing is short: the line goes whole
 */
function pg_units_parcel_carries($to_send, $sent, array $parts, $packed = null)
{
    $held = null;

    foreach ($parts as $part) {
        if (empty($part['tracked']) || !isset($part['taken'])) {
            continue;
        }

        $each = max(1, (int) $part['each']);
        $units = max(0, intdiv((int) $part['taken'], $each) - max(0, (int) $sent));
        $held = ($held === null) ? $units : min($held, $units);
    }

    if (($held === null) || ($held >= (int) $to_send)) {
        return null;
    }

    $carries = ($packed === null) ? $held : max(0, (int) $packed);

    return ($carries < (int) $to_send) ? $carries : null;
}

/**
 * The lines of an address the shop holds only a part of, with the units its
 * next parcel carries. None for a counter sale, a marketplace's order or one
 * paid at the door: their parcels go as the order says.
 *
 * @param int  $ship_to_id
 * @param bool $left the parcel left already: a line with a shipped quantity
 *                   is not asked, any other is read as it stood before
 * @return array order_items.id => units, only the lines that are short
 */
function pg_units_parcel_short($ship_to_id, $left = false)
{
    $ship_to_id = (int) $ship_to_id;

    if (($ship_to_id <= 0) || !pg_stock_taken_ready('order_items')) {
        return array();
    }

    $order_id = (int) db_value("SELECT orders.id FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE (ship_tos.id = '" . $ship_to_id . "')
            AND (orders.status IN ('complete', 'exported'))
            AND (orders.type NOT IN ('local', 'marketplace'))
            AND NOT " . pg_order_is_cod_sql(pg_cod_event_on(), pg_schema_has('orders', 'erp_on_account')));

    if ($order_id <= 0) {
        return array();
    }

    $lines = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.quantity, order_items.shipped_quantity, order_items.show_shipped_quantity,
            order_items.stock_taken AS taken, products.inventory AS tracked
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.ship_to_id = '" . $ship_to_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $line) {
        $line['parts'] = array(array('each' => 1, 'taken' => $line['taken'], 'tracked' => $line['tracked']));
        $lines[(int) $line['id']] = $line;
    }

    if ($lines && pg_schema_has('order_item_components') && pg_stock_taken_ready('order_item_components')) {
        $parts = array();

        foreach ((array) db_items("SELECT order_item_components.order_item_id, order_item_components.quantity AS each_units,
                order_item_components.stock_taken AS taken, products.inventory AS tracked
            FROM order_item_components
            INNER JOIN products ON products.id = order_item_components.product_id
            WHERE order_item_components.order_item_id IN (" . implode(',', array_keys($lines)) . ")") as $part) {
            $parts[(int) $part['order_item_id']][] = array('each' => $part['each_units'], 'taken' => $part['taken'], 'tracked' => $part['tracked']);
        }

        foreach ($parts as $id => $list) {
            $lines[$id]['parts'] = $list;
        }
    }

    $units = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();
    $asked = array();
    $short = array();

    foreach ($lines as $id => $line) {
        $state = $units[$id] ?? array('ordered' => 0, 'refunded' => 0, 'sent' => 0, 'to_send' => 0);
        $typed = !empty($line['show_shipped_quantity']) || ((int) $line['shipped_quantity'] > 0);

        if ($left) {
            // The parcel makes a line with no quantity read as sent whole.
            $asked[$id] = $typed ? array(0, 0) : array((int) $state['ordered'] - (int) $state['refunded'], 0);
        } else {
            $asked[$id] = array((int) $state['to_send'], (int) $state['sent']);
        }

        $carries = pg_units_parcel_carries($asked[$id][0], $asked[$id][1], $line['parts']);

        if ($carries !== null) {
            $short[$id] = $carries;
        }
    }

    // The pack is read only for an address with a short line.
    $packed = $short ? pg_units_parcel_packed($ship_to_id, $lines, $asked) : array();

    foreach (array_intersect_key($packed, $short) as $id => $in_box) {
        $short[$id] = pg_units_parcel_carries($asked[$id][0], $asked[$id][1], $lines[$id]['parts'], $in_box);
    }

    return array_filter($short, 'is_int');
}

/**
 * The units of an address's lines its pack counted into the box: all of them
 * once it is packed, less what a pack closed short with something scanned
 * left out. A pack that is open counted nothing yet.
 *
 * @param int   $ship_to_id
 * @param array $lines order_items.id => row with quantity
 * @param array $asked order_items.id => array(units to send, sent before)
 * @return array order_items.id => units; none without a count
 */
function pg_units_parcel_packed($ship_to_id, array $lines, array $asked)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_import.php');

    $status = pg_schema_has('order_packs') ? db_value("SELECT status FROM order_packs WHERE ship_to_id = '" . (int) $ship_to_id . "'") : null;
    $left_out = array();

    if ((int) $status === PG_PACK_SHORT) {
        $pack = pg_shipping_sent_pack($ship_to_id);

        if (!$pack || ($pack['scanned'] <= 0)) {
            return array();
        }

        $items = array();

        foreach ($lines as $id => $line) {
            $items[] = array('id' => $id, 'quantity' => $asked[$id][0]);
        }

        $left_out = pg_shipping_sent_left_out(pg_shipping_sent_lines_parts($items), $pack['missing']);
    } elseif ((int) $status !== PG_PACK_PACKED) {
        return array();
    }

    $out = array();

    foreach ($asked as $id => $units) {
        $out[$id] = $units[0] - ($left_out[$id] ?? 0);
    }

    return $out;
}

/**
 * A label's lines (pg_pack_address_units()) with the units its parcel can
 * hold. An address the shop holds nothing of keeps them: its label is made
 * ahead of the goods. Pure.
 *
 * @param array $lines line id => units, with want
 * @param array $short pg_units_parcel_short()
 * @return array
 */
function pg_units_parcel_label_lines(array $lines, array $short)
{
    $out = $lines;

    foreach ($short as $id => $units) {
        if (isset($out[$id])) {
            $out[$id]['want'] = min((int) $out[$id]['want'], (int) $units);
        }
    }

    return (array_sum(array_column($out, 'want')) > 0) ? $out : $lines;
}

/**
 * Whether a parcel of the address left the shop (pg_shipment_left_shop()), one
 * recorded on no address of the order among them.
 *
 * @param int  $ship_to_id
 * @param bool $labels a bought label that has not moved counts too: for a
 *                     save that records the arrival of what it is on
 * @return bool
 */
function pg_units_address_left($ship_to_id, $labels = false)
{
    return (bool) db_value("SELECT parcel.id FROM shipping_tracking_numbers AS parcel
        INNER JOIN ship_tos ON ship_tos.order_id = parcel.order_id
        WHERE (ship_tos.id = '" . (int) $ship_to_id . "') AND (parcel.ship_to_id IN (0, ship_tos.id))
            AND " . ($labels ? "TRIM(parcel.number) <> ''" : pg_shipment_left_shop_sql('parcel')) . "
        LIMIT 1");
}

/**
 * Order lines of an address with 'held' on those the shop holds only a part
 * of: the shipped quantity such a line has once everything here has left. A
 * door that calls the address shipped counts no line above it
 * (pg_shipping_full_items(), pg_shipping_sent_items()).
 *
 * @param array $items      order_items rows: id, shipped_quantity
 * @param int   $ship_to_id
 * @return array
 */
function pg_units_held_lines(array $items, $ship_to_id)
{
    $short = pg_units_parcel_short($ship_to_id);

    foreach ($items as $i => $item) {
        if (isset($short[(int) $item['id']])) {
            $items[$i]['held'] = (int) $item['shipped_quantity'] + $short[(int) $item['id']];
        }
    }

    return $items;
}

/**
 * The units a door left uncounted because they are not in the shop yet. Pure.
 *
 * @param array $sent list of id, shipped_quantity, waits (units; only on a
 *                    line that is short)
 * @return int
 */
function pg_units_waiting(array $sent)
{
    return (int) array_sum(array_column($sent, 'waits'));
}

/**
 * The sentence for pg_units_waiting(), plain text.
 *
 * @param int $units
 * @return string '' for none
 */
function pg_units_waiting_text($units)
{
    if ((int) $units <= 0) {
        return '';
    }

    return ((int) $units === 1)
        ? lang('1 unit is not in the shop yet and keeps waiting.')
        : lang(array('string' => '{var:1} units are not in the shop yet and keep waiting.', 'vars' => array(pg_format_number((int) $units, 0))));
}

/**
 * Writes what the first parcel of an address carried, as the shipped quantity
 * of each line the shop held only a part of. A line with a quantity keeps it.
 *
 * The caller asks pg_units_address_left() before its own write and calls this
 * once that write made the parcel leave, never for a later parcel: by then
 * the units that came in meanwhile stand on the line too.
 *
 * @param int $order_id
 * @param int $ship_to_id
 * @return array order_items.id => units written
 */
function pg_units_left_record($order_id, $ship_to_id)
{
    return pg_units_left_write($order_id, pg_units_parcel_short($ship_to_id, true));
}

/**
 * Writes the units that left as the shipped quantity of lines the shop holds
 * only a part of, with an audit line and a Site Log line that say the
 * software counted them and why. A quantity is never lowered.
 *
 * @param int   $order_id
 * @param array $units    order_items.id => the line's shipped quantity
 * @param bool  $raise    a line that has a quantity takes a higher one: a
 *                        door that sends what came in since
 * @return array order_items.id => units written
 */
function pg_units_left_write($order_id, array $units, $raise = false)
{
    $written = array();
    $before = array();
    $after = array();
    $told = array();

    foreach ($units as $id => $count) {
        $line = db_item("SELECT id, product_name, quantity, shipped_quantity, show_shipped_quantity FROM order_items WHERE id = '" . (int) $id . "'");
        $typed = $line && (!empty($line['show_shipped_quantity']) || ((int) $line['shipped_quantity'] > 0));

        if (!$line || ($typed && (!$raise || ((int) $line['shipped_quantity'] >= (int) $count)))) {
            continue;
        }

        // A quantity typed since the read stands.
        db("UPDATE order_items SET shipped_quantity = '" . (int) $count . "', show_shipped_quantity = '1'
            WHERE (id = '" . (int) $id . "') AND (show_shipped_quantity = '" . (int) $line['show_shipped_quantity'] . "') AND (shipped_quantity = '" . (int) $line['shipped_quantity'] . "')");

        if ((int) db_value("SELECT ROW_COUNT()") <= 0) {
            continue;
        }

        $written[(int) $id] = (int) $count;
        $field = 'shipped_quantity.' . (int) $id . ' ' . $line['product_name'];
        $before[$field] = $typed ? (string) (int) $line['shipped_quantity'] : '';
        $after[$field] = (string) (int) $count;
        $told[] = $line['product_name'] . ' ' . (int) $count . '/' . (int) $line['quantity'];
    }

    if (!$written) {
        return array();
    }

    $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "'");
    $why = pg_log_lang(array(
        'string' => 'Order {var:1}: the parcel left while the shop held only a part of the goods, so the software recorded as shipped only what the parcel carried ({var:2}).',
        'vars'   => array($order_number, implode(', ', $told)),
    ));

    pg_audit('update', 'order', (int) $order_id, $before + array('note' => ''), $after + array('note' => $why), $order_number);
    log_activity($why);

    return $written;
}
