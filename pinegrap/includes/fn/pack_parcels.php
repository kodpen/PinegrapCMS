<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An address that leaves in more than one parcel: each has a pack
 * (order_packs) of its own, with what it counted into its box. Which pack an
 * address is at, when the next one may start, which order lines a pack holds,
 * which packs left, and which one a label is made for.
 *
 * A pack closed with nothing missing but units that are not in the shop yet
 * is packed and keeps those units in "missing"; one that holds the whole rest
 * keeps none. Units that left before an address's first pack was begun stand
 * in its scan_lines as "apart".
 *
 * A parcel's number (parcel_no) is a name: nothing here reads it as the order
 * the parcels leave in, and each pack may leave from a place of its own.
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
 * Whether the order of an address may leave in packs of their own while a part
 * of it is not in the shop: not a marketplace's order, whose package is
 * accepted whole, nor one paid at the door, whose first label collects the
 * whole amount, nor a counter sale.
 *
 * @param int $ship_to_id
 * @return bool
 */
function pg_pack_parts_allowed($ship_to_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');

    return (bool) db_value("SELECT orders.id FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE (ship_tos.id = '" . (int) $ship_to_id . "')
            AND (orders.type NOT IN ('local', 'marketplace'))
            AND NOT " . pg_order_is_cod_sql(pg_cod_event_on(), pg_schema_has('orders', 'erp_on_account'))
            . (pg_schema_has('marketplace_order_map') ? " AND NOT EXISTS (SELECT 1 FROM marketplace_order_map WHERE marketplace_order_map.order_id = orders.id)" : ''));
}

/**
 * The packs of addresses, each address's in the order they were begun.
 *
 * @param int[] $ship_to_ids
 * @param bool  $parts only addresses with a second pack, or with one that
 *                     left units for a further parcel
 * @return array ship_to_id => list of order_packs rows with status as an
 *               integer, scans (product id => units in the box), later
 *               (product id => units left for a further parcel) and apart
 *               (product id => units that left outside any pack)
 */
function pg_pack_rows(array $ship_to_ids, $parts = false)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ship_to_ids))));
    $out = array();

    if (!$ids || !pg_pick_waves_ready()) {
        return $out;
    }

    foreach (array_chunk($ids, 500) as $chunk) {
        foreach ((array) db_items("SELECT * FROM order_packs WHERE ship_to_id IN (" . implode(',', $chunk) . ")"
            . ($parts ? " AND ship_to_id IN (SELECT ship_to_id FROM order_packs WHERE status = '" . PG_PACK_PACKED . "' AND missing IS NOT NULL)" : '') . "
            ORDER BY id") as $row) {
            $out[(int) $row['ship_to_id']][] = pg_pack_row($row);
        }
    }

    return $out;
}

/**
 * One stored pack with its lists read. Pure.
 *
 * @param array $row an order_packs row
 * @return array
 */
function pg_pack_row(array $row)
{
    $row['status'] = (int) $row['status'];
    $row['scans'] = array();
    $row['apart'] = array();
    $row['later'] = ($row['status'] === PG_PACK_PACKED) ? pg_pack_missing_decode($row['missing']) : array();

    foreach ((array) json_decode((string) $row['scan_lines'], true) as $line) {
        $id = is_array($line) ? (int) ($line['product_id'] ?? 0) : 0;

        if ($id > 0) {
            $row['scans'][$id] = ($row['scans'][$id] ?? 0) + max(0, (int) ($line['scanned'] ?? 0));

            if ((int) ($line['apart'] ?? 0) > 0) {
                $row['apart'][$id] = (int) $line['apart'];
            }
        }
    }

    return $row;
}

/**
 * Whether the packs of an address left units for a further parcel: some are
 * packed, and none of them held the whole rest. Pure.
 *
 * @param array $packs pg_pack_rows() of one address
 * @return bool
 */
function pg_pack_rows_rest(array $packs)
{
    $packed = array_filter($packs, function ($pack) {
        return $pack['status'] === PG_PACK_PACKED;
    });

    return $packed && (count(array_filter(array_column($packed, 'later'))) === count($packed));
}

/**
 * The pack that is not closed as packed, null without one. Pure.
 *
 * @param array $packs pg_pack_rows() of one address
 * @return array|null
 */
function pg_pack_rows_unfinished(array $packs)
{
    foreach (array_reverse($packs) as $pack) {
        if ($pack['status'] !== PG_PACK_PACKED) {
            return $pack;
        }
    }

    return null;
}

/**
 * The units of an address's products that are in no question for one of its
 * packs: in the box of another packed one, or gone outside any. Pure.
 *
 * @param array $packs pg_pack_rows() of one address
 * @param int   $own   the pack asked about, 0 for one not begun
 * @param array $apart product id => units, for a pack not begun
 * @return array product id => units
 */
function pg_pack_rows_elsewhere(array $packs, $own, array $apart = array())
{
    $out = array();

    foreach ($packs as $pack) {
        foreach ($pack['apart'] as $id => $units) {
            $apart[$id] = max($apart[$id] ?? 0, $units);
        }

        if (($pack['status'] === PG_PACK_PACKED) && ((int) $pack['id'] !== (int) $own)) {
            foreach ($pack['scans'] as $id => $units) {
                $out[$id] = ($out[$id] ?? 0) + $units;
            }
        }
    }

    foreach ($apart as $id => $units) {
        $out[$id] = ($out[$id] ?? 0) + $units;
    }

    return array_filter($out);
}

/**
 * The units of an address's products that left while no pack counted them.
 * Pure.
 *
 * @param array $items lines as pg_pack_items() gives them: sold_id, sent
 * @param array $packs pg_pack_rows() of one address
 * @return array product id => units
 */
function pg_pack_rows_apart(array $items, array $packs)
{
    $sent = array();

    foreach ($items as $item) {
        $sent[(int) $item['sold_id']] = ($sent[(int) $item['sold_id']] ?? 0) + (int) $item['sent'];
    }

    foreach ($packs as $pack) {
        foreach (($pack['status'] === PG_PACK_PACKED) ? $pack['scans'] : array() as $id => $units) {
            $sent[$id] = ($sent[$id] ?? 0) - $units;
        }
    }

    return array_filter($sent, function ($units) {
        return $units > 0;
    });
}

/**
 * An address's lines less the units that are elsewhere: those sent are taken
 * first, then those still to send, then those refunded, which stand in the
 * other box. Pure.
 *
 * @param array $items     lines with sold_id, quantity, to_send, sent, refunded
 * @param array $elsewhere pg_pack_rows_elsewhere()
 * @return array items (want is what is to send now), over (product id =>
 *               refunded units in the other box)
 */
function pg_pack_items_without(array $items, array $elsewhere)
{
    $over = array();

    foreach (array('sent', 'to_send', 'refunded') as $from) {
        foreach ($items as $i => $item) {
            $id = (int) $item['sold_id'];
            $units = min((int) ($item[$from] ?? 0), $elsewhere[$id] ?? 0);

            if ($units <= 0) {
                continue;
            }

            $elsewhere[$id] -= $units;
            $items[$i][$from] -= $units;
            $items[$i]['quantity'] -= $units;

            if ($from === 'refunded') {
                $over[$id] = ($over[$id] ?? 0) + $units;
            }
        }
    }

    foreach ($items as $i => $item) {
        $items[$i]['want'] = (int) $item['to_send'];
    }

    return array('items' => $items, 'over' => $over);
}

/**
 * Whole units of order lines out of a pool of products, the first lines
 * first; a bundle only with all of its components. Pure.
 *
 * @param array $left  line id => units still open
 * @param array $parts line id => product id => pieces in one unit
 * @param array $pool  product id => pieces, less what was taken
 * @return array line id => units taken
 */
function pg_pack_lines_take(array $left, array $parts, array &$pool)
{
    $out = array();

    foreach ($left as $line => $units) {
        foreach ($parts[$line] as $id => $each) {
            $units = min($units, intdiv(max(0, $pool[$id] ?? 0), max(1, $each)));
        }

        foreach ($parts[$line] as $id => $each) {
            $pool[$id] = ($pool[$id] ?? 0) - $units * $each;
        }

        $out[$line] = $units;
    }

    return $out;
}

/**
 * The units of each order line in each packed pack. Pure.
 *
 * @param array $lines line id => units (ordered less refunded before sending)
 * @param array $parts line id => product id => pieces in one unit
 * @param array $packs pg_pack_rows() of one address
 * @return array apart (line id => units), packs (pack id => line id => units)
 */
function pg_pack_parcels_split(array $lines, array $parts, array $packs)
{
    $pool = array();

    foreach ($packs as $pack) {
        foreach ($pack['apart'] as $id => $units) {
            $pool[$id] = max($pool[$id] ?? 0, $units);
        }
    }

    $out = array('apart' => pg_pack_lines_take($lines, $parts, $pool), 'packs' => array());
    $less = function ($lines, $units) {
        foreach ($units as $line => $count) {
            $lines[$line] -= $count;
        }

        return $lines;
    };
    $lines = $less($lines, $out['apart']);

    foreach ($packs as $pack) {
        if ($pack['status'] !== PG_PACK_PACKED) {
            continue;
        }

        foreach ($pack['scans'] as $id => $units) {
            $pool[$id] = ($pool[$id] ?? 0) + $units;
        }

        // The pack that left nothing for a further parcel holds the rest.
        $units = $pack['later'] ? pg_pack_lines_take($lines, $parts, $pool) : $lines;
        $out['packs'][(int) $pack['id']] = $units;
        $lines = $less($lines, $units);
    }

    return $out;
}

/**
 * The packs of a split whose goods left: those whose label's parcel did, and
 * as far as the units sent reach, the others. Pure.
 *
 * @param array $split pg_pack_parcels_split()
 * @param array $sent  line id => units sent
 * @param int[] $left  the packs whose label's parcel left
 * @return int[] pack ids
 */
function pg_pack_parcels_gone(array $split, array $sent, array $left = array())
{
    $rest = array();

    foreach ($sent as $line => $units) {
        $rest[$line] = (int) $units - ($split['apart'][$line] ?? 0);
    }

    $gone = array_values(array_intersect(array_keys($split['packs']), array_map('intval', $left)));

    foreach ($gone as $id) {
        foreach ($split['packs'][$id] as $line => $units) {
            $rest[$line] = max(0, ($rest[$line] ?? 0) - $units);
        }
    }

    foreach (array_diff_key($split['packs'], array_flip($gone)) as $id => $lines) {
        $lines = array_filter($lines);

        foreach ($lines as $line => $units) {
            if (($rest[$line] ?? 0) < $units) {
                continue 2;
            }
        }

        if ($lines) {
            $gone[] = $id;

            foreach ($lines as $line => $units) {
                $rest[$line] -= $units;
            }
        }
    }

    return $gone;
}

/**
 * The parcels of an address that leaves in more than one, null for any other
 * address.
 *
 * @param int $ship_to_id
 * @return array|null apart, packs (pg_pack_parcels_split()), units (line id =>
 *                    pg_units_to_send() row), labels (tracking number row id
 *                    => pack id, by the label a pack was given), left (the
 *                    packs whose label's parcel left), parts (line id =>
 *                    product id => pieces in one unit), scans (pack id =>
 *                    product id => units in the box)
 */
function pg_pack_parcels($ship_to_id)
{
    $ship_to_id = (int) $ship_to_id;
    $packs = pg_pack_rows(array($ship_to_id), true)[$ship_to_id] ?? array();

    if (!$packs) {
        return null;
    }

    $order_id = (int) db_value("SELECT order_id FROM ship_tos WHERE id = '" . $ship_to_id . "'");
    $units = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();
    $lines = array();
    $parts = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.product_id FROM order_items
        WHERE (order_items.ship_to_id = '" . $ship_to_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $line) {
        $id = (int) $line['id'];

        if (isset($units[$id])) {
            $lines[$id] = $units[$id]['ordered'] - $units[$id]['refunded'];
            $parts[$id] = array((int) $line['product_id'] => 1);
        }
    }

    foreach (pg_pick_pack_goods(pg_pick_pack_bundle_components(array_keys($lines))) as $id => $components) {
        $parts[$id] = array();

        foreach ($components as $part) {
            $product_id = (int) $part['product_id'];
            $parts[$id][$product_id] = ($parts[$id][$product_id] ?? 0) + max(1, (int) $part['quantity']);
        }
    }

    $out = pg_pack_parcels_split($lines, $parts, $packs) + array('units' => array_intersect_key($units, $lines), 'labels' => array(), 'left' => array(),
        'parts' => $parts, 'scans' => array_column($packs, 'scans', 'id'));

    if (pg_shipment_labels_ready() && pg_schema_has('shipment_labels', 'pack_id')) {
        foreach ((array) db_items("SELECT parcel.id, shipment_labels.pack_id, " . pg_shipment_left_shop_sql('parcel') . " AS gone
            FROM shipment_labels
            INNER JOIN shipping_tracking_numbers AS parcel ON parcel.ship_to_id = shipment_labels.ship_to_id AND parcel.number = shipment_labels.number
            WHERE (shipment_labels.ship_to_id = '" . $ship_to_id . "') AND (shipment_labels.pack_id > 0) AND (shipment_labels.state = 'active') AND (shipment_labels.is_return = 0)") as $label) {
            $out['labels'][(int) $label['id']] = (int) $label['pack_id'];

            if (!empty($label['gone'])) {
                $out['left'][] = (int) $label['pack_id'];
            }
        }
    }

    return $out;
}

/**
 * The components of bundles that left with a pack while their bundle waits
 * for another one: in the boxes that left, beyond the bundles counted as
 * sent. Pure.
 *
 * @param array $split pg_pack_parcels_split()'s packs
 * @param array $parts line id => product id => pieces in one unit
 * @param array $scans pack id => product id => units in the box
 * @param int[] $gone  the packs that left
 * @param array $open  line id => units still to send, bundle lines alone
 * @return array line id => product id => pieces
 */
function pg_pack_parcels_loose(array $split, array $parts, array $scans, array $gone, array $open)
{
    $pool = array();

    foreach ($gone as $pack) {
        foreach ($scans[$pack] ?? array() as $id => $pieces) {
            $pool[$id] = ($pool[$id] ?? 0) + $pieces;
        }

        foreach ($split[$pack] ?? array() as $line => $units) {
            foreach ($parts[$line] as $id => $each) {
                $pool[$id] = ($pool[$id] ?? 0) - $units * $each;
            }
        }
    }

    $out = array();

    foreach ($open as $line => $units) {
        foreach ($parts[$line] ?? array() as $id => $each) {
            $pieces = min(max(0, (int) $units) * $each, max(0, $pool[$id] ?? 0));

            if ($pieces > 0) {
                $out[$line][$id] = $pieces;
                $pool[$id] -= $pieces;
            }
        }
    }

    return $out;
}

/**
 * pg_pack_parcels_loose() of stored orders. Every pack of an address left
 * once it has as many parcels that did.
 *
 * @param int[] $order_ids
 * @return array order_items.id => product id => pieces
 */
function pg_pack_orders_loose(array $order_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));
    $out = array();

    if (!$ids || !pg_pick_waves_ready() || !pg_schema_has('order_item_components')) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');

    foreach (array_chunk($ids, 500) as $chunk) {
        $in = implode(',', $chunk);
        $bundles = array();

        foreach ((array) db_items("SELECT DISTINCT order_items.id, order_items.ship_to_id FROM order_items
            INNER JOIN order_item_components ON order_item_components.order_item_id = order_items.id
            WHERE (order_items.order_id IN (" . $in . ")) AND order_items.ship_to_id IN (SELECT ship_to_id FROM order_packs
                WHERE (order_id IN (" . $in . ")) AND (status = '" . PG_PACK_PACKED . "') AND (missing IS NOT NULL))") as $line) {
            $bundles[(int) $line['ship_to_id']][(int) $line['id']] = true;
        }

        foreach ($bundles as $ship_to_id => $lines) {
            $parcels = pg_pack_parcels($ship_to_id);

            if (!$parcels) {
                continue;
            }

            $gone = (count(pg_units_parcels_left($ship_to_id)) >= count($parcels['packs']))
                ? array_keys($parcels['packs'])
                : pg_pack_parcels_gone($parcels, array_map(function ($units) {
                    return $units['sent'];
                }, $parcels['units']), $parcels['left']);
            $open = array_map(function ($units) {
                return $units['ordered'] - $units['refunded'] - $units['sent'];
            }, array_intersect_key($parcels['units'], $lines));

            $out += pg_pack_parcels_loose($parcels['packs'], $parcels['parts'], $parcels['scans'], $gone, $open);
        }
    }

    return $out;
}

/**
 * The packed parcel of an address that leaves next, 0 when every one left. A
 * box that holds only parts of a set has no unit to be told as sent by, so the
 * one that makes the set whole goes before it. Pure.
 *
 * @param array $parcels pg_pack_parcels()
 * @param array $sent    line id => units sent
 * @return int pack id
 */
function pg_pack_parcels_next(array $parcels, array $sent)
{
    $gone = pg_pack_parcels_gone($parcels, $sent, $parcels['left']);

    $open = array_diff_key($parcels['packs'], array_flip($gone));
    $whole = array_filter($open, 'array_filter');

    return (int) (array_keys($whole ?: $open)[0] ?? 0);
}

/**
 * The packs that left with the parcels that are new, and what of each line
 * they take along. Pure.
 *
 * A parcel with a pack's label is that pack's. Any other number is the first
 * packed one's that did not leave, unless the units of as many packs as there
 * are numbers were counted before it: it is then the number of one of those.
 *
 * @param array $parcels pg_pack_parcels()
 * @param array $sent    line id => units sent before the new parcels
 * @param int[] $before  tracking number row ids that had left
 * @param int[] $new     those that left now
 * @return array|null packs (pack ids), gone (those that had left before);
 *                    null when a number belongs to no pack
 */
function pg_pack_parcels_leaving(array $parcels, array $sent, array $before, array $new)
{
    $had = array_values(array_intersect_key($parcels['labels'], array_flip($before)));
    $gone = pg_pack_parcels_gone($parcels, $sent, $had);
    $labelled = array_diff_key($parcels['labels'], array_flip($before));
    $out = array('packs' => array(), 'gone' => $gone);

    foreach ($new as $id) {
        $pack = $parcels['labels'][$id] ?? 0;

        if ($pack === 0) {
            if (count($gone) >= count($before) + count($new)) {
                continue;
            }

            $open = array_diff(array_keys($parcels['packs']), $gone, $out['packs']);
            $pack = (int) (array_values(array_diff($open, $labelled))[0] ?? array_values($open)[0] ?? 0);

            if ($pack === 0) {
                return null;
            }
        }

        if (isset($parcels['packs'][$pack]) && !in_array($pack, $gone, true) && !in_array($pack, $out['packs'], true)) {
            $out['packs'][] = $pack;
        }
    }

    return $out;
}

/**
 * The pack a new outbound label is for: the first packed one without a label,
 * else the one being packed, null when each has one. A label made for no pack
 * stands for the first pack without one, unless its goods left before that
 * pack was begun. Pure.
 *
 * @param array $packs  pg_pack_rows() of one address
 * @param array $labels its active outbound labels: pack_id, created_at
 * @return array|null
 */
function pg_pack_label_pack(array $packs, array $labels)
{
    $has = array_flip(array_filter(array_map('intval', array_column($labels, 'pack_id'))));
    $loose = array_filter($labels, function ($label) {
        return (int) $label['pack_id'] === 0;
    });
    $open = array();

    foreach ($packs as $pack) {
        if (isset($has[(int) $pack['id']])) {
            continue;
        }

        foreach ($loose as $i => $label) {
            if (!$pack['apart'] || ((int) $label['created_at'] > (int) $pack['started_at'])) {
                unset($loose[$i]);
                continue 2;
            }
        }

        if ($pack['status'] === PG_PACK_PACKED) {
            return $pack;
        }

        $open[] = $pack;
    }

    return $open ? end($open) : null;
}

/**
 * Whether a pack belongs to a wave: begun in it, still being packed, or packed
 * since the wave was made. In SQL over order_packs, pick_waves and a wave's
 * address row.
 *
 * @param string $row the pick_wave_orders alias
 * @return string
 */
function pg_pack_of_wave_sql($row = 'wave_row')
{
    return "(order_packs.ship_to_id = " . $row . ".ship_to_id AND (order_packs.wave_id = " . $row . ".wave_id"
        . " OR order_packs.status <> '" . PG_PACK_PACKED . "' OR order_packs.packed_at > pick_waves.created_at))";
}

/**
 * The open wave an address waits in, 0 for none: one whose parcel is packed
 * holds it no longer.
 *
 * @param int $ship_to_id
 * @return int
 */
function pg_pack_open_wave($ship_to_id)
{
    return (int) db_value(
        "SELECT wave_row.wave_id FROM pick_wave_orders AS wave_row
        INNER JOIN pick_waves ON pick_waves.id = wave_row.wave_id
        WHERE wave_row.ship_to_id = '" . (int) $ship_to_id . "' AND wave_row.removed_at = 0 AND pick_waves.status <> '" . PG_WAVE_CLOSED . "'
            AND NOT EXISTS (SELECT 1 FROM order_packs WHERE order_packs.status = '" . PG_PACK_PACKED . "' AND " . pg_pack_of_wave_sql() . ")
        ORDER BY wave_row.wave_id DESC LIMIT 1");
}

/**
 * The pack a wave shows for an address, null without one: the one begun in it,
 * else the first that belongs to it. Pure.
 *
 * @param array $packs   pg_pack_rows() of one address
 * @param int   $wave_id
 * @param int   $made_at pick_waves.created_at
 * @return array|null
 */
function pg_pack_of_wave(array $packs, $wave_id, $made_at)
{
    $found = null;

    foreach ($packs as $pack) {
        if ((int) $pack['wave_id'] === (int) $wave_id) {
            return $pack;
        }

        if (($found === null) && (($pack['status'] !== PG_PACK_PACKED) || ((int) $pack['packed_at'] > (int) $made_at))) {
            $found = $pack;
        }
    }

    return $found;
}

/**
 * The lines of an address with several parcels as one wave holds them: what
 * its packed parcel counted, else what is in no box yet. Pure.
 *
 * @param array $items lines with sold_id, quantity, want, to_send, sent, refunded
 * @param array $packs pg_pack_rows() of the address
 * @param array|null $own pg_pack_of_wave()
 * @return array the lines with want and refunded
 */
function pg_pack_wave_items(array $items, array $packs, $own)
{
    if (!$own || ($own['status'] !== PG_PACK_PACKED)) {
        return pg_pack_items_without($items, pg_pack_rows_elsewhere($packs, $own ? $own['id'] : 0))['items'];
    }

    $scans = $own['scans'];

    foreach ($items as $i => $item) {
        $id = (int) $item['sold_id'];
        $items[$i]['want'] = min((int) $item['quantity'] - (int) $item['refunded'], $scans[$id] ?? 0);
        $items[$i]['refunded'] = 0;
        $scans[$id] = ($scans[$id] ?? 0) - $items[$i]['want'];
    }

    return $items;
}

/**
 * The pieces in an address's packed boxes that are not told as sent. A box
 * that left is known by the units sent alone, so the parts of a set that is
 * not whole yet are among them, fetched or not. Nothing waits in an address
 * with no unit left to send. Pure.
 *
 * @param array $items lines as pg_pack_items() gives them: sold_id, sent, to_send
 * @param array $packs pg_pack_rows() of one address
 * @return array product id => pieces
 */
function pg_pack_rows_closed(array $items, array $packs)
{
    $boxed = array();
    $apart = array();
    $sent = array();
    $open = array();

    foreach ($packs as $pack) {
        foreach ($pack['apart'] as $id => $units) {
            $apart[$id] = max($apart[$id] ?? 0, $units);
        }

        foreach (($pack['status'] === PG_PACK_PACKED) ? $pack['scans'] : array() as $id => $units) {
            $boxed[$id] = ($boxed[$id] ?? 0) + $units;
        }
    }

    foreach ($items as $item) {
        $id = (int) $item['sold_id'];
        $sent[$id] = ($sent[$id] ?? 0) + (int) $item['sent'];
        $open[$id] = ($open[$id] ?? 0) + (int) $item['to_send'];
    }

    foreach ($boxed as $id => $units) {
        $boxed[$id] = min($open[$id] ?? 0, $units - max(0, ($sent[$id] ?? 0) - ($apart[$id] ?? 0)));
    }

    return array_filter($boxed, function ($units) {
        return $units > 0;
    });
}

/**
 * Whether a parcel of an order is closed for the customer to fetch at the
 * shop: packed, for a pickup method, and not told as gone. A short pack waits
 * to be finished and is none, as no label is made for it either.
 *
 * @param int $order_id
 * @return bool
 */
function pg_pack_order_pickup_closed($order_id)
{
    if (!pg_pick_waves_ready()) {
        return false;
    }

    $methods = array_column((array) db_items("SELECT ship_tos.id, ship_tos.shipping_method_id FROM ship_tos
        WHERE (ship_tos.order_id = '" . (int) $order_id . "')
            AND EXISTS (SELECT 1 FROM order_packs WHERE (order_packs.ship_to_id = ship_tos.id) AND (order_packs.status = '" . PG_PACK_PACKED . "'))"), 'shipping_method_id', 'id');
    $pickups = $methods ? pg_stock_pickup_method_locations($methods) : array();
    $ids = array_keys(array_filter($methods, function ($method) use ($pickups) {
        return isset($pickups[(int) $method]);
    }));

    if (!$ids) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
    $units = pg_pack_addresses_units($ids);

    foreach (pg_pack_rows($ids) as $id => $packs) {
        if (pg_pack_rows_closed(pg_pack_items($id, $units[$id]['lines'] ?? array()), $packs)) {
            return true;
        }
    }

    return false;
}

/**
 * What is left of addresses whose packed parcels left units for a further one.
 *
 * @param int[] $ship_to_ids
 * @return array ship_to_id => units (in no box yet), here (those of them in
 *               the shop); an address without such a rest is absent
 */
function pg_pack_rest(array $ship_to_ids)
{
    $rest = array_filter(pg_pack_rows($ship_to_ids, true), 'pg_pack_rows_rest');

    if (!$rest) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
    $units = pg_pack_addresses_units(array_keys($rest));
    $out = array();

    foreach ($rest as $id => $packs) {
        $items = pg_pack_items($id, $units[$id]['lines'] ?? array());
        $wants = array();

        foreach (pg_pack_items_without($items, pg_pack_rows_elsewhere($packs, 0))['items'] as $item) {
            $wants[(int) $item['sold_id']] = ($wants[(int) $item['sold_id']] ?? 0) + $item['want'];
        }

        $waits = array();

        foreach (array_sum($wants) ? pg_pack_line_states(array($id)) : array() as $state) {
            $waits[$state['product_id']] = ($waits[$state['product_id']] ?? 0) + $state['waits'];
        }

        $out[$id] = array('units' => array_sum($wants), 'here' => 0);

        foreach ($wants as $product_id => $want) {
            $out[$id]['here'] += max(0, $want - ($waits[$product_id] ?? 0));
        }
    }

    return $out;
}
