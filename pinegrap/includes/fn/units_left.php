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
 * Of a line that took nothing the figure says nothing about the parcel: back
 * orders are sent from goods the stock never counted. Such a line goes whole,
 * unless it was sold on pre-order and its product is not out yet
 * (pg_preorder_line_waits_sql()), which has not left, or its pack counted it.
 *
 * @param int  $ship_to_id
 * @param bool $left the parcel left already: a line with a shipped quantity
 *                   is not asked, any other is read as it stood before
 * @param array|null $units the order's lines (pg_orders_units_to_send()), for
 *                   a screen that read them; null reads them now
 * @return array order_items.id => units, only the lines that are short
 */
function pg_units_parcel_short($ship_to_id, $left = false, $units = null)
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
    $advance = pg_preorder_address_ready() ? pg_preorder_line_waits_sql(pg_preorder_today()) : '0';

    foreach ((array) db_items("SELECT order_items.id, order_items.quantity, order_items.shipped_quantity, order_items.show_shipped_quantity,
            order_items.stock_taken AS taken, products.inventory AS tracked, " . $advance . " AS advance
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

    $units = is_array($units) ? $units : (pg_orders_units_to_send(array($order_id))[$order_id] ?? array());
    $asked = array();
    $short = array();
    $whole = array();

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

            if (($carries === 0) && !$typed && empty($line['advance'])) {
                $whole[$id] = true;
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
    $parcels = pg_pack_parcels($ship_to_id);

    if ($parcels) {
        $next = pg_pack_parcels_next($parcels, array_map(function ($units) {
            return $units[1];
        }, $asked));

        // The parcel that leaves next is a packed one: it carries what its
        // pack counted, whatever came in since.
        if ($next > 0) {
            return pg_units_parcel_box_short($parcels['packs'][$next], $asked,
                array_diff_key($lines, $short, array_filter(array_column($lines, 'advance', 'id'))));
        }
    }

    // The pack is read only for an address with a short line.
    $packed = $short ? pg_units_parcel_packed($ship_to_id, $lines, $asked) : array();

    foreach (array_intersect_key($packed, $short) as $id => $in_box) {
        $short[$id] = pg_units_parcel_carries($asked[$id][0], $asked[$id][1], $lines[$id]['parts'], $in_box);
    }

    return array_filter(array_diff_key($short, array_diff_key($whole, $packed)), 'is_int');
}

/**
 * The lines a packed box takes fewer units of than are still to send. A box
 * with nothing but parts of sets carries no whole unit of any line: a line
 * whose goods are all in the shop since goes whole beside it. Pure.
 *
 * @param array $box   order_items.id => units in the box
 * @param array $asked order_items.id => array(units to send, sent before)
 * @param array $here  the lines the shop holds all of, by order_items.id
 * @return array order_items.id => units
 */
function pg_units_parcel_box_short(array $box, array $asked, array $here)
{
    $short = array_filter($box, function ($units, $id) use ($asked) {
        return isset($asked[$id]) && ($units < $asked[$id][0]);
    }, ARRAY_FILTER_USE_BOTH);

    return array_filter($box) ? $short : array_diff_key($short, $here);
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

    $packs = pg_schema_has('order_packs') ? (pg_pack_rows(array($ship_to_id))[(int) $ship_to_id] ?? array()) : array();

    // Every packed parcel left, and the rest is in no box yet.
    if (pg_pack_rows_rest($packs) && !pg_pack_rows_unfinished($packs)) {
        return array();
    }

    $status = $packs ? (pg_pack_rows_unfinished($packs) ?: end($packs))['status'] : null;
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
 * The parcels of an address that left the shop (pg_shipment_left_shop()), one
 * recorded on no address of the order among them.
 *
 * @param int  $ship_to_id
 * @param bool $labels a bought label that has not moved counts too: for a
 *                     save that records the arrival of what it is on
 * @return array shipping_tracking_numbers.id => when its label was bought
 *               (unix time), 0 for a number somebody reported
 */
function pg_units_parcels_left($ship_to_id, $labels = false)
{
    $bought = pg_shipment_rows_ready() ? "(CASE WHEN parcel.source = 'carrier' THEN parcel.created_at ELSE 0 END)" : '0';

    return array_map('intval', array_column((array) db_items("SELECT parcel.id, " . $bought . " AS bought FROM shipping_tracking_numbers AS parcel
        INNER JOIN ship_tos ON ship_tos.order_id = parcel.order_id
        WHERE (ship_tos.id = '" . (int) $ship_to_id . "') AND (parcel.ship_to_id IN (0, ship_tos.id))
            AND " . ($labels ? "TRIM(parcel.number) <> ''" : pg_shipment_left_shop_sql('parcel'))), 'bought', 'id'));
}

/**
 * Records what a parcel that just left carried. The first of an address:
 * pg_units_left_record(). A further one, or one after a mark without a number:
 * what the shop holds and has not sent of the lines the software counted
 * itself. A number put in the place of another is no further parcel.
 *
 * @param int   $order_id
 * @param int   $ship_to_id
 * @param array $before pg_units_parcels_left() before the write
 * @param array $after  and after it
 * @return array order_items.id => units a further parcel added
 */
function pg_units_left_new($order_id, $ship_to_id, array $before, array $after)
{
    $new = array_diff_key($after, $before);

    if (!$new || (count($after) <= count($before))) {
        return array();
    }

    $packed = pg_units_left_packed($order_id, $ship_to_id, $before, $new);

    if ($packed !== null) {
        return $packed;
    }

    $first = $before ? array() : pg_units_left_record($order_id, $ship_to_id);

    // A label bought before a line was counted is on the box counted then.
    $bought = in_array(0, $new, true) ? 0 : max($new);
    $marks = array_diff_key(pg_units_left_marks($order_id, $ship_to_id), $first);
    $marks = array_filter($marks, function ($mark) use ($bought) {
        return ($bought === 0) || ($bought > $mark['at']);
    });

    if (!$marks || !db_value("SELECT id FROM orders WHERE (id = '" . (int) $order_id . "') AND (status IN ('complete', 'exported'))")) {
        return array();
    }

    $short = pg_units_parcel_short($ship_to_id);
    $units = pg_orders_units_to_send(array((int) $order_id))[(int) $order_id] ?? array();
    $added = array();

    foreach ($marks as $id => $mark) {
        $carries = (int) ($short[$id] ?? $units[$id]['to_send'] ?? 0);

        if ($carries > 0) {
            $added[$id] = $carries;
        }
    }

    $written = pg_units_left_write($order_id, array_map(function ($id) use ($marks, $added) {
        return $marks[$id]['units'] + $added[$id];
    }, array_combine(array_keys($added), array_keys($added))), true, true);

    return array_intersect_key($added, $written);
}

/**
 * Records what the packs of an address that leaves in several parcels counted,
 * once those parcels left (pg_pack_parcels_leaving()). A line gets the units
 * its pack holds on top of those that left before; one with a quantity that a
 * person typed, and that is not what the packs before it hold, keeps it.
 *
 * @param int   $order_id
 * @param int   $ship_to_id
 * @param array $before pg_units_parcels_left() before the write
 * @param array $new    those that left with it
 * @return array|null as pg_units_left_new(); null when no pack says what left
 */
function pg_units_left_packed($order_id, $ship_to_id, array $before, array $new)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');

    if (!db_value("SELECT id FROM orders WHERE (id = '" . (int) $order_id . "') AND (status IN ('complete', 'exported'))")) {
        return null;
    }

    $parcels = pg_pack_parcels($ship_to_id);

    if (!$parcels) {
        return null;
    }

    $lines = array_column((array) db_items("SELECT id, shipped_quantity, show_shipped_quantity FROM order_items
        WHERE ship_to_id = '" . (int) $ship_to_id . "'"), null, 'id');
    $wanted = array();
    $sent = array();
    $typed = array();

    foreach ($parcels['units'] as $id => $units) {
        $wanted[$id] = $units['ordered'] - $units['refunded'];
        $typed[$id] = !empty($lines[$id]['show_shipped_quantity']) || ((int) ($lines[$id]['shipped_quantity'] ?? 0) > 0);
        // A parcel made a line without a quantity read as sent whole.
        $sent[$id] = $typed[$id] ? (int) $lines[$id]['shipped_quantity'] : ($before ? $wanted[$id] : 0);
    }

    $leaving = pg_pack_parcels_leaving($parcels, $sent, array_keys($before), array_keys($new));

    if ($leaving === null) {
        return null;
    }

    $marks = pg_units_left_marks($order_id, $ship_to_id);
    $first = array();
    $further = array();

    foreach ($wanted as $id => $all) {
        $units = 0;
        $had = $parcels['apart'][$id] ?? 0;

        foreach ($leaving['packs'] as $pack) {
            $units += $parcels['packs'][$pack][$id] ?? 0;
        }

        foreach ($leaving['gone'] as $pack) {
            $had += $parcels['packs'][$pack][$id] ?? 0;
        }

        $now = min($all, $sent[$id] + $units);

        if (!$typed[$id]) {
            if ($leaving['packs'] && ($now < $all)) {
                $first[$id] = $now;
            }
        } elseif (($now > $sent[$id]) && (isset($marks[$id]) || ($sent[$id] === $had))) {
            $further[$id] = $now;
        }
    }

    pg_units_left_write($order_id, $first);
    $written = pg_units_left_write($order_id, $further, true, true);

    foreach ($written as $id => $units) {
        $written[$id] = $units - $sent[$id];
    }

    return $written;
}

/**
 * The lines of an address whose shipped quantity was last written by the
 * software (pg_units_left_write()), by the audit trail. One a person typed or
 * a report counted whole is not among them, nor any once the trail is gone.
 *
 * @param int $order_id
 * @param int $ship_to_id 0 for every address of the order
 * @return array order_items.id => units (the quantity now), before (the one it
 *               raised, null for a first count), at (unix time)
 */
function pg_units_left_marks($order_id, $ship_to_id = 0)
{
    if (!pg_audit_ready()) {
        return array();
    }

    $last = array();

    foreach ((array) db_items("SELECT created_at, before_json, after_json FROM audit_log
        WHERE (entity_type = 'order') AND (entity_id = '" . (int) $order_id . "') AND (after_json LIKE '%shipped_quantity.%')
        ORDER BY id") as $row) {
        $after = (array) json_decode((string) $row['after_json'], true);
        $before = (array) json_decode((string) $row['before_json'], true);

        foreach ($after as $field => $value) {
            if (preg_match('/^shipped_quantity\.(\d+) /', (string) $field, $line)) {
                $was = (string) ($before[$field] ?? '');
                $last[(int) $line[1]] = !array_key_exists('note', $after) ? null
                    : array('units' => (int) $value, 'before' => ($was === '') ? null : (int) $was, 'at' => (int) $row['created_at']);
            }
        }
    }

    $last = array_filter($last);

    if (!$last) {
        return array();
    }

    $stored = array_column((array) db_items("SELECT id, shipped_quantity FROM order_items
        WHERE (order_id = '" . (int) $order_id . "') AND (show_shipped_quantity = 1)"
        . (((int) $ship_to_id > 0) ? " AND (ship_to_id = '" . (int) $ship_to_id . "')" : '')), 'shipped_quantity', 'id');

    return array_filter($last, function ($mark, $id) use ($stored) {
        return isset($stored[$id]) && ((int) $stored[$id] === $mark['units']);
    }, ARRAY_FILTER_USE_BOTH);
}

/**
 * The sentence beside a line a further parcel raised, with the way back for a
 * number that was a spare part's. Plain text.
 *
 * @param array|null $mark pg_units_left_marks() of the line
 * @return string '' when there is nothing to say
 */
function pg_units_left_added_text($mark)
{
    if (!$mark || ($mark['before'] === null)) {
        return '';
    }

    $added = $mark['units'] - $mark['before'];

    return lang(array(
        'string' => ($added === 1)
            ? '{var:1} unit was counted as shipped with the last parcel. If it carried something else, type {var:2} in the Shipped box.'
            : '{var:1} units were counted as shipped with the last parcel. If it carried something else, type {var:2} in the Shipped box.',
        'vars'   => array(pg_format_number($added, 0), pg_format_number($mark['before'], 0)),
    ));
}

/**
 * The sentence of a save whose number was a further parcel's, plain text.
 *
 * @param int $units pg_units_left_new(), added up
 * @return string '' for none
 */
function pg_units_left_saved_text($units)
{
    if ((int) $units <= 0) {
        return '';
    }

    return lang(array(
        'string' => ((int) $units === 1)
            ? '{var:1} unit was counted as shipped with the new tracking number.'
            : '{var:1} units were counted as shipped with the new tracking number.',
        'vars'   => array(pg_format_number((int) $units, 0)),
    ));
}

/**
 * Order lines of an address with 'held' on those the shop holds only a part
 * of: the shipped quantity such a line has once everything here has left. A
 * door that calls the address shipped counts no line above it
 * (pg_shipping_full_items(), pg_shipping_sent_items()).
 *
 * @param array      $items      order_items rows: id, shipped_quantity
 * @param int        $ship_to_id
 * @param array|null $units      as pg_units_parcel_short() takes them
 * @return array
 */
function pg_units_held_lines(array $items, $ship_to_id, $units = null)
{
    $short = pg_units_parcel_short($ship_to_id, false, $units);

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
 * Called by pg_units_left_new() once a write made the first parcel leave,
 * never for a later one: by then the units that came in meanwhile stand on
 * the line too.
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
 * @param bool  $further  a further parcel's: the lines may be whole now
 * @return array order_items.id => units written
 */
function pg_units_left_write($order_id, array $units, $raise = false, $further = false)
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
        'string' => $further
            ? 'Order {var:1}: a further parcel left, so the software recorded as shipped what the shop held and had not sent yet ({var:2}).'
            : 'Order {var:1}: the parcel left while the shop held only a part of the goods, so the software recorded as shipped only what the parcel carried ({var:2}).',
        'vars'   => array($order_number, implode(', ', $told)),
    ));

    pg_audit('update', 'order', (int) $order_id, $before + array('note' => ''), $after + array('note' => $why), $order_number);
    log_activity($why);

    return $written;
}
