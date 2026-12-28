<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What picking, packing and labels take from the units still to send
 * (includes/fn/units_to_send.php): the units an address wants, those
 * refunded before they were sent, and those of them already in its box.
 *
 * Nothing here works out what has left the shop: that is the reader's.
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

/**
 * One address from the reader's rows of its lines. A line nobody knows of
 * (an old order without a shipped quantity) is wanted whole. Of an address
 * with nothing left to send but something sent, the lists go on showing what
 * was sent. Pure.
 *
 * @param array $rows line id => pg_units_to_send() row, one address; 'each'
 *                    the units one of a bundle line is picked as (1 without)
 * @return array lines (line id => want, to_send, sent, refunded), and the
 *               same over them in units as they are picked; done (nothing is left
 *               to send), sent_off (done, and something was sent),
 *               all_refunded (done, nothing was sent: all of it was refunded)
 */
function pg_pack_address_units(array $rows)
{
    $lines = array();
    foreach ($rows as $id => $row) {
        $lines[(int) $id] = !empty($row['known'])
            ? array('to_send' => (int) $row['to_send'], 'sent' => (int) $row['sent'], 'refunded' => (int) $row['refunded'])
            : array('to_send' => (int) $row['ordered'], 'sent' => 0, 'refunded' => 0);
    }

    $sent = array_sum(array_column($lines, 'sent'));
    $done = (array_sum(array_column($lines, 'to_send')) === 0) && ($sent + array_sum(array_column($lines, 'refunded')) > 0);
    $out = array('want' => 0, 'to_send' => 0, 'sent' => 0, 'refunded' => 0);

    foreach ($lines as $id => $line) {
        $line['want'] = $lines[$id]['want'] = $done ? $line['sent'] : $line['to_send'];

        foreach (array_keys($out) as $key) {
            $out[$key] += $line[$key] * (int) ($rows[$id]['each'] ?? 1);
        }
    }

    return $out + array(
        'lines' => $lines,
        'done' => $done,
        'sent_off' => $done && $sent > 0,
        'all_refunded' => $done && $sent === 0,
    );
}

/**
 * pg_pack_address_units() of stored addresses.
 *
 * @param int[] $ship_to_ids
 * @return array ship_tos.id => pg_pack_address_units(); an address without a
 *               line of the order is left out
 */
function pg_pack_addresses_units(array $ship_to_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ship_to_ids))));
    $of = array();
    $order_ids = array();

    foreach (array_chunk($ids, 500) as $chunk) {
        foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.ship_to_id, order_items.quantity,
                " . pg_pick_units_sql('order_items', pg_schema_has('order_item_components')) . " AS units
            FROM order_items
            WHERE (order_items.ship_to_id IN (" . implode(',', $chunk) . "))" . pg_order_item_active_sql()) as $line) {
            $quantity = (int) $line['quantity'];
            $of[(int) $line['id']] = array((int) $line['ship_to_id'], ($quantity > 0) ? intdiv((int) $line['units'], $quantity) : 1);
            $order_ids[(int) $line['order_id']] = true;
        }
    }

    $rows = array();

    foreach (pg_orders_units_to_send(array_keys($order_ids)) as $lines) {
        foreach ($lines as $line_id => $line) {
            if (isset($of[$line_id])) {
                $rows[$of[$line_id][0]][$line_id] = $line + array('each' => $of[$line_id][1]);
            }
        }
    }

    return array_map('pg_pack_address_units', $rows);
}

/**
 * An address's order lines with 'refunded', the units given back before they
 * were sent, as the shipping writes take them.
 *
 * @param array      $items      order_items rows of the address: id
 * @param int        $ship_to_id
 * @param array|null $units      the order's lines (pg_orders_units_to_send()),
 *                               for a screen that read them; null reads now
 * @return array
 */
function pg_pack_items_refunded(array $items, $ship_to_id, $units = null)
{
    $lines = is_array($units)
        ? pg_pack_address_units(array_intersect_key($units, array_flip(array_map('intval', array_column($items, 'id')))))['lines']
        : (pg_pack_addresses_units(array((int) $ship_to_id))[(int) $ship_to_id]['lines'] ?? array());

    foreach ($items as $i => $item) {
        $items[$i]['refunded'] = $lines[(int) $item['id']]['refunded'] ?? 0;
    }

    return $items;
}

/**
 * Order lines with the units of their address put beside their quantity:
 * want, to_send, sent and refunded. A line the address's units do not name
 * is wanted whole. pg_pick_pack_expand_bundles() carries them on to a
 * bundle's components. Pure.
 *
 * @param array $items order lines: 'item_id', 'quantity'
 * @param array $lines line id => units (pg_pack_address_units()'s lines, of
 *                     one address or of several)
 * @return array
 */
function pg_pack_items_with_units(array $items, array $lines)
{
    foreach ($items as $i => $item) {
        $quantity = max(0, (int) $item['quantity']);
        $items[$i] = ($lines[(int) $item['item_id']] ?? array('want' => $quantity, 'to_send' => $quantity, 'sent' => 0, 'refunded' => 0)) + $item;
    }

    return $items;
}

/**
 * A pack's lines as they stand after a refund. While the pack is open or
 * short a line wants what is still to send, with what a short pack already
 * holds; a packed one, and one sent in full, shows what was ordered less
 * what was refunded. A line refunded whole leaves the lines. Pure.
 *
 * @param array $lines    pg_pack_lines_build() of items with their units;
 *                        'in_box' is what was scanned
 * @param int   $status   PG_PACK_*
 * @param int   $short_at order_packs.short_at
 * @param bool  $sent_off pg_pack_address_units()
 * @param array $later    product id => units a packed pack left for a further
 *                        parcel: it wants what it counted, and each line gets
 *                        'later', those of them still to come
 * @return array lines, refunded (product id => units left out of the pack),
 *               over (product id => refunded units still in the box; none
 *               once the address was sent)
 */
function pg_pack_lines_after_refunds(array $lines, $status, $short_at, $sent_off, array $later = array())
{
    $out = array('lines' => array(), 'refunded' => array(), 'over' => array());

    foreach ($lines as $line) {
        if (!isset($line['to_send'])) {
            $out['lines'][] = $line;
            continue;
        }

        $id = (int) $line['product_id'];
        $in_box = (int) $line['in_box'];
        $over = $sent_off ? 0 : min($line['refunded'], max(0, $in_box - $line['to_send'] - $line['sent']));

        if ($later) {
            $wanted = max(0, $line['quantity'] - $line['refunded']);
            $quantity = min($wanted, $in_box);
            $line['later'] = min($later[$id] ?? 0, $wanted - $quantity);
            $later[$id] = ($later[$id] ?? 0) - $line['later'];
        } elseif ((int) $status === PG_PACK_PACKED || $sent_off) {
            $quantity = max(0, $line['quantity'] - $line['refunded']);
        } else {
            $quantity = $line['to_send'] + (((int) $short_at > 0) ? min($in_box, $line['sent']) : 0);
        }

        if ($over > 0) {
            $out['over'][$id] = ($out['over'][$id] ?? 0) + $over;
        }

        if ($line['refunded'] > $over) {
            $out['refunded'][$id] = ($out['refunded'][$id] ?? 0) + $line['refunded'] - $over;
        }

        if ($quantity > 0 || !empty($line['later'])) {
            $line['quantity'] = $quantity;
            $line['scanned'] = min($quantity, $in_box);
            $line['over'] = $over;
            $out['lines'][] = $line;
        }
    }

    return $out;
}

/**
 * What is missing from a short pack now: what it was closed without, less
 * what was refunded since. Pure.
 *
 * @param array $missing product id => units (pg_pack_missing_decode())
 * @param array $lines   the pack's lines now
 * @return array product id => units
 */
function pg_pack_missing_now(array $missing, array $lines)
{
    $left = pg_pack_missing($lines);
    $out = array();

    foreach ($missing as $id => $units) {
        $units = min((int) $units, $left[$id] ?? 0);

        if ($units > 0) {
            $out[$id] = $units;
        }
    }

    return $out;
}

/**
 * Why an address is no longer in its wave, from how its order and its units
 * stand now. Pure.
 *
 * @param string     $status orders.status
 * @param array|null $units  pg_pack_address_units(), null when it has none
 * @param bool       $proof  a line of it waits for its proof
 * @return string 'cancelled', 'sent', 'refunded', 'proof', '' when nothing
 *                says so
 */
function pg_pick_wave_left_reason($status, $units, $proof = false)
{
    if (pg_pick_order_cancelled($status)) {
        return 'cancelled';
    }

    if (!$units || !$units['done']) {
        return $proof ? 'proof' : '';
    }

    return $units['sent_off'] ? 'sent' : 'refunded';
}

// The words of units refunded before they were sent, plain text.
function pg_pack_refunded_text($units)
{
    return lang(array('string' => '{var:1} refunded before sending', 'vars' => array((int) $units)));
}

/**
 * The products of a wave nothing is picked of any more, in one line for its
 * pick list, plain text.
 *
 * @param array $gone pg_pick_wave_lines()'s refunded rows: name, units
 * @return string '' for none
 */
function pg_pick_refunded_text(array $gone)
{
    $list = array();

    foreach ($gone as $row) {
        $list[] = $row['name'] . ' × ' . (int) $row['units'];
    }

    return $list ? lang(array('string' => 'Refunded before sending, not picked: {var:1}', 'vars' => array(implode(', ', $list)))) : '';
}

/**
 * The refunded units standing in an address's box, and whether there is
 * anything left to send to it: what its label and its "sent" mark ask about.
 *
 * @param int $ship_to_id
 * @return array over (product id => units), units (their sum),
 *               all_refunded (everything was refunded before it was sent),
 *               names (product id => name of the units over)
 */
function pg_pack_box_refunded($ship_to_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
    $pack = pg_pack_read(array('ship_to_id' => (int) $ship_to_id, 'order_id' => 0, 'wave_id' => 0));

    return array('over' => $pack['over'], 'units' => (int) array_sum($pack['over']), 'all_refunded' => $pack['all_refunded'],
        'names' => pg_pack_product_names(array_keys($pack['over']), $pack['lines']));
}

/**
 * The sentence for the units pg_pack_box_refunded() found, plain text.
 *
 * @param array $box pg_pack_box_refunded()
 * @return string '' when nothing stands in the way
 */
function pg_pack_box_refunded_text(array $box)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');

    if ($box['units'] > 0) {
        return lang(array('string' => '{var:1} refunded before sending: take them out of the box ({var:2}).', 'vars' => array(
            $box['units'],
            implode(', ', pg_pack_missing_list($box['over'], $box['names'] ?? pg_pack_product_names(array_keys($box['over'])), lang('A removed product'))),
        )));
    }

    return $box['all_refunded'] ? lang('Everything on this address was refunded before sending.') : '';
}
