<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The stock of a received return: how many units of each line are fit for
 * sale and which location takes them, and whether the others are kept at a
 * location closed to sale (a repair shelf, returns to a supplier) or nowhere.
 *
 * Nothing said is nothing written: order_return_items.fit_quantity stays
 * NULL and no stock moves. What is said is kept on the line (fit_quantity,
 * fit_location_id) and in the stock history: every unit goes through
 * pg_stock_change() with the reason "return" and a reference that names the
 * return and its line (pg_return_stock_ref()), so where the units stand is
 * read back from there and a correction moves only the difference.
 *
 * Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * Whether the columns of a line's fit units are there (step 11.0.373).
 *
 * @return bool
 */
function pg_return_stock_ready()
{
    return pg_returns_ready() && pg_schema_has('order_return_items', 'fit_quantity') && pg_schema_has('order_return_items', 'fit_location_id');
}

/**
 * Whether what came back of a returned set can be kept part by part
 * (order_return_item_parts, step 11.0.414).
 *
 * @return bool
 */
function pg_return_stock_parts_ready()
{
    return pg_return_stock_ready() && pg_schema_has('order_return_item_parts');
}

/**
 * The parts of returned sets as they were written: a part's units in the
 * returned sets, those the buyer kept and those fit for sale (null: it moved
 * no stock). One read for any number of returns.
 *
 * @param int[] $return_ids
 * @return array return id => order line id => product id => product_id,
 *               quantity, kept_quantity, fit_quantity, kept_amount (what the
 *               kept units take off the refund, minor units of the order's
 *               currency); a set nobody has said anything of, or received
 *               before the table, has no entry
 */
function pg_return_stock_part_rows(array $return_ids)
{
    $ids = array_filter(array_unique(array_map('intval', $return_ids)));
    $rows = array();

    if (!$ids || !pg_return_stock_parts_ready()) {
        return $rows;
    }

    foreach (db_items("SELECT order_return_items.return_id, order_return_items.order_item_id,
            order_return_item_parts.product_id, order_return_item_parts.quantity,
            order_return_item_parts.kept_quantity, order_return_item_parts.fit_quantity, order_return_item_parts.kept_amount
        FROM order_return_items
        INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
        WHERE order_return_items.return_id IN (" . implode(',', $ids) . ")
        ORDER BY order_return_item_parts.id") as $row) {
        $rows[(int) $row['return_id']][(int) $row['order_item_id']][(int) $row['product_id']] = array(
            'product_id'    => (int) $row['product_id'],
            'quantity'      => (int) $row['quantity'],
            'kept_quantity' => (int) $row['kept_quantity'],
            'fit_quantity'  => ($row['fit_quantity'] === null) ? null : (int) $row['fit_quantity'],
            'kept_amount'   => (int) $row['kept_amount'],
        );
    }

    return $rows;
}

/**
 * The reference a stock move of a return carries. Pure.
 *
 * @param int  $return_id
 * @param int  $item_id the order line
 * @param bool $fit     the units are fit for sale
 * @return string
 */
function pg_return_stock_ref($return_id, $item_id, $fit)
{
    return ($fit ? 'return:' : 'return_unfit:') . (int) $return_id . ':' . (int) $item_id;
}

/**
 * pg_return_stock_ref() read back. Pure.
 *
 * @param mixed $ref
 * @return array|null return_id, item_id, fit
 */
function pg_return_stock_ref_read($ref)
{
    if (preg_match('/^return(_unfit)?:(\d{1,10}):(\d{1,10})$/', (string) $ref, $match) !== 1) {
        return null;
    }

    return array('return_id' => (int) $match[2], 'item_id' => (int) $match[3], 'fit' => ($match[1] === ''));
}

/* ---------------------------------------------------------------------------
   Reading
   --------------------------------------------------------------------------- */

/**
 * Whether an order's cancel put back the units a return names: it gave some
 * of the row back and holds fewer than the return names. The cancel of an
 * order sent in part leaves the sent units out, and those come back by their
 * return. A restored order is asked the same: the units its restore could not
 * take again are still in stock_returned. Pure.
 *
 * @param mixed $returned the row's stock_returned
 * @param mixed $taken    the row's stock_taken: what is still out, less the
 *                        units other returns of the line settled
 * @param int   $units    units of the product the return names
 * @return bool
 */
function pg_return_stock_cancelled($returned, $taken, $units)
{
    return ((int) $returned > 0) && ((int) $taken < (int) $units);
}

/**
 * pg_return_stock_cancelled() in SQL, false for a row no cancel gave back.
 *
 * @param string $row   order_items or order_item_components, as the query names it
 * @param string $units the units the return names, an SQL expression
 * @param string $settled the units other returns of the line settled, an SQL
 *                      expression (pg_return_stock_settled_sql())
 * @return string
 */
function pg_return_stock_cancelled_sql($row, $units, $settled = '0')
{
    return "((COALESCE(" . $row . ".stock_returned, 0) > 0) AND (COALESCE(" . $row . ".stock_taken, 0) < (" . $units . " + " . $settled . ")))";
}

/**
 * The lines of a return with what can be said of their stock and where their
 * units stand now.
 *
 * @param array $return a row of pg_return_load(); for goods not recorded yet
 *                      (a counter sale's form) id 0 and items alone
 * @return array pg_return_stock_lines_of(), array() before the columns exist
 */
function pg_return_stock_lines(array $return)
{
    $items = isset($return['items']) ? (array) $return['items'] : array();
    $ids = array_filter(array_map('intval', array_column($items, 'order_item_id')));

    if (!$ids || !pg_return_stock_ready()) {
        return array();
    }

    $in = implode(',', $ids);
    $orders = array();
    $contents = array();
    $product_ids = array();
    $settled = null;

    // Units another return of the order settled are still counted as taken,
    // and are out no more. Asked only of an order whose cancel gave some back.
    $out = function ($row, $line_id, $order_id, $each) use ($return, &$settled) {
        if ((int) $row['stock_returned'] > 0) {
            $settled = ($settled === null) ? pg_return_stock_settled(array($order_id), (int) ($return['id'] ?? 0)) : $settled;
            $row['stock_taken'] = max(0, (int) $row['stock_taken'] - max(1, (int) $each) * ($settled[(int) $line_id] ?? 0));
        }

        return $row;
    };

    foreach (db_items("SELECT id, order_id, product_id, product_name, " . (pg_stock_returned_ready('order_items') ? 'stock_returned, stock_taken' : 'NULL AS stock_returned, NULL AS stock_taken') . " FROM order_items WHERE id IN (" . $in . ")") as $row) {
        $orders[(int) $row['id']] = $out($row, $row['id'], $row['order_id'], 1);
        $product_ids[] = (int) $row['product_id'];
    }

    if (pg_bundles_ready()) {
        foreach (db_items("SELECT order_item_id, product_id, quantity, " . (pg_order_part_title_ready() ? 'product_title' : "''") . " AS product_title, " . (pg_stock_returned_ready('order_item_components') ? 'stock_returned, stock_taken' : 'NULL AS stock_returned, NULL AS stock_taken') . " FROM order_item_components WHERE order_item_id IN (" . $in . ") ORDER BY id") as $row) {
            $contents[(int) $row['order_item_id']][] = $out($row, $row['order_item_id'], $orders[(int) $row['order_item_id']]['order_id'] ?? 0, $row['quantity']);
            $product_ids[] = (int) $row['product_id'];
        }
    }

    $rows = null;

    if (pg_return_stock_parts_ready()) {
        $rows = pg_return_stock_part_rows(array($return['id']));
        $rows = isset($rows[(int) $return['id']]) ? $rows[(int) $return['id']] : array();

        foreach ($rows as $parts) {
            $product_ids = array_merge($product_ids, array_keys($parts));
        }
    }

    $products = array();
    $product_ids = array_filter(array_unique($product_ids));

    if ($product_ids) {
        foreach (db_items("SELECT id, name, short_description, inventory, "
            . (pg_bundles_ready() ? 'bundle' : '0 AS bundle') . ", " . (pg_catalog_bin_ready() ? 'recycled' : '0 AS recycled') . "
            FROM products WHERE id IN (" . implode(',', $product_ids) . ")") as $row) {
            $products[(int) $row['id']] = $row;
        }
    }

    $places = pg_stock_has_locations();
    $moves = array();

    if ($places && $products && ((int) $return['id'] > 0)) {
        $refs = array();

        foreach ($ids as $id) {
            $refs[] = "'" . pg_return_stock_ref($return['id'], $id, true) . "'";
            $refs[] = "'" . pg_return_stock_ref($return['id'], $id, false) . "'";
        }

        // The products first: the history has no index on the reference.
        $moves = db_items("SELECT product_id, location_id, delta, ref, note FROM stock_moves
            WHERE (product_id IN (" . implode(',', array_keys($products)) . ")) AND (reason = 'return') AND (ref IN (" . implode(',', $refs) . "))
            ORDER BY id");
    }

    // Units that came back before the first location was added are in the
    // total alone, which the first location took over.
    $since = $places ? (int) db_value("SELECT MIN(created_at) FROM stock_locations") : 0;
    $kept = $places && ((int) (isset($return['received_at']) ? $return['received_at'] : time()) >= $since);

    return pg_return_stock_lines_of($items, $orders, $contents, $products, $moves, $places ? pg_stock_default_location() : 0, $kept, $rows);
}

/**
 * pg_return_stock_lines() from the rows it read. Pure but for the names.
 *
 * A line's state says whether its units can be asked for: 'ask'; 'none' (its
 * product tracks no stock); 'bundle' (a set sold before its contents were
 * kept: which parts it held is not guessed); 'cancelled' (the order's cancel
 * put its goods back already, all or some of them: 'out' has the units of
 * each part it did not); 'final' (a set received before its parts were
 * kept, into a stock without locations: no row and no move says how many of
 * each); 'unsent' (its goods never left the shop, and the refund settled their
 * stock: return_refund_unsent.php). A set none of whose parts tracks stock is
 * asked what the buyer kept.
 *
 * A set with rows of its own is read from them, contents included: the
 * order's copy of them may be gone (a marketplace that dropped the line).
 * Kept parts of a set that come back later (returns_kept_later.php) are asked
 * like one set made of them alone, and are said once their line has a figure.
 *
 * @param array $items      order_item_id, quantity, name, fit_quantity,
 *                          fit_location_id, unsent_quantity
 * @param array $orders     order line id => product_id, stock_returned, stock_taken
 * @param array $contents   order line id => the parts of a set as sold:
 *                          product_id, quantity (in one set), stock_returned,
 *                          stock_taken, product_title (the name it was sold
 *                          under)
 * @param array $products   id => name, short_description, inventory, bundle,
 *                          recycled
 * @param array $moves      the return's stock moves, oldest first
 * @param int   $default_id the default location, 0 without locations
 * @param bool  $kept       the history holds every move of this return
 * @param array|null $rows  order line id => pg_return_stock_part_rows()'s of
 *                          one return; null before the table exists
 * @return array order line id => order_item_id, name, quantity, fit_quantity
 *               (null: nobody has said, or no part of the set moves stock),
 *               said, fit_location_id, bundle, later, state, unfit_location_id,
 *               reason, parts (product id => product_id, name, each, units,
 *               asks, why ('' | 'gone' | 'untracked' | 'recycled'), fit and
 *               unfit (location id => units), kept and fit_said (its row's
 *               figures, null without one)), and of a 'cancelled' line out
 *               (product id => units, without the parts that have none)
 */
function pg_return_stock_lines_of(array $items, array $orders, array $contents, array $products, array $moves, $default_id, $kept, $rows = null)
{
    $lines = array();

    foreach ($items as $item) {
        $id = (int) $item['order_item_id'];
        $order = isset($orders[$id]) ? $orders[$id] : array('product_id' => 0, 'stock_returned' => null, 'stock_taken' => null);
        $quantity = (int) $item['quantity'];
        $said = isset($item['fit_quantity']) ? (int) $item['fit_quantity'] : null;
        $own = isset($rows[$id]) ? $rows[$id] : array();
        $set = $own || isset($contents[$id]);
        $later = $own && ($quantity <= 0);
        $quantity = $later ? 1 : $quantity;

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

        $titles = array_column(array_reverse($contents[$id] ?? array()), 'product_title', 'product_id');

        if ($own) {
            $sold = array_map(function ($row) use ($quantity) {
                return array('product_id' => $row['product_id'], 'quantity' => intdiv($row['quantity'], max(1, $quantity)), 'stock_returned' => null, 'stock_taken' => null);
            }, array_values($own));
        } else {
            $sold = $set ? $contents[$id] : array(array('product_id' => $order['product_id'], 'quantity' => 1, 'stock_returned' => $order['stock_returned'], 'stock_taken' => $order['stock_taken'] ?? null));
        }

        $parts = array();
        $out = array();
        $cancelled = false;
        $asks = false;

        foreach ($sold as $part) {
            $product_id = (int) $part['product_id'];
            $product = isset($products[$product_id]) ? $products[$product_id] : null;
            $units = max(1, (int) $part['quantity']) * $quantity;
            $cancelled = $cancelled || pg_return_stock_cancelled($part['stock_returned'], $part['stock_taken'] ?? null, $units);
            $out[$product_id] = ($out[$product_id] ?? 0) + min($units, (int) ($part['stock_taken'] ?? $units));

            if (isset($parts[$product_id])) {
                $parts[$product_id]['each'] += max(1, (int) $part['quantity']);
                $parts[$product_id]['units'] = $parts[$product_id]['each'] * $quantity;
                continue;
            }

            if ($product === null) {
                $why = 'gone';
            } elseif ((int) $product['recycled'] === 1) {
                $why = 'recycled';
            } else {
                $why = pg_stock_row_moves_stock($product['inventory'], $product['bundle']) ? '' : 'untracked';
            }

            $asks = $asks || ($why === '');
            $parts[$product_id] = array(
                'product_id' => $product_id,
                'name'       => $set
                    ? pg_order_part_name((($titles[$product_id] ?? '') !== '') ? $titles[$product_id] : ($product['short_description'] ?? ''), $product['name'] ?? '')
                    : (string) $item['name'],
                'each'       => max(1, (int) $part['quantity']),
                'units'      => max(1, (int) $part['quantity']) * $quantity,
                'asks'       => ($why === ''),
                'why'        => $why,
                'fit'        => array(),
                'unfit'      => array(),
                'kept'       => isset($own[$product_id]) ? $own[$product_id]['kept_quantity'] : null,
                'fit_said'   => isset($own[$product_id]) ? $own[$product_id]['fit_quantity'] : null,
            );
        }

        $line = array(
            'order_item_id'     => $id,
            'name'              => (string) pg_return_later_shown($item)['name'],
            'quantity'          => $quantity,
            'fit_quantity'      => $said,
            'said'              => ($said !== null) || ($own && !$later),
            'fit_location_id'   => isset($item['fit_location_id']) ? (int) $item['fit_location_id'] : 0,
            'bundle'            => $set,
            'later'             => $later,
            'state'             => ($asks || ($set && ($rows !== null))) ? 'ask' : 'none',
            'unfit_location_id' => 0,
            'reason'            => '',
            'parts'             => $parts,
        );

        foreach ($moves as $move) {
            $ref = pg_return_stock_ref_read($move['ref']);
            $product_id = (int) $move['product_id'];

            if (($ref === null) || ($ref['item_id'] !== $id) || !isset($line['parts'][$product_id])) {
                continue;
            }

            $kind = $ref['fit'] ? 'fit' : 'unfit';
            $at = &$line['parts'][$product_id][$kind];
            $at[(int) $move['location_id']] = (isset($at[(int) $move['location_id']]) ? $at[(int) $move['location_id']] : 0) + (int) $move['delta'];
            unset($at);

            if (!$ref['fit'] && ((int) $move['delta'] > 0)) {
                $line['reason'] = (string) $move['note'];
            }
        }

        // What the history does not hold came into the total, which the
        // default location took over; the line keeps the figure as it is now.
        foreach ($kept ? array() : $line['parts'] as $product_id => $part) {
            $units = $set ? $part['fit_said'] : $said;

            if ($units > 0) {
                $at = $part['fit'];
                $at[(int) $default_id] = (isset($at[(int) $default_id]) ? $at[(int) $default_id] : 0) + $units - (int) array_sum($at);
                $line['parts'][$product_id]['fit'] = $at;
                $line['fit_location_id'] = $line['fit_location_id'] ? $line['fit_location_id'] : (int) $default_id;
            }
        }

        foreach ($line['parts'] as $product_id => $part) {
            $line['parts'][$product_id]['fit'] = array_filter($part['fit']);
            $line['parts'][$product_id]['unfit'] = array_filter($part['unfit']);

            foreach ($line['parts'][$product_id]['unfit'] as $location_id => $units) {
                $line['unfit_location_id'] = (int) $location_id;
            }
        }

        $product = isset($products[(int) $order['product_id']]) ? $products[(int) $order['product_id']] : null;

        if (!$set && $product && ((int) $product['bundle'] === 1)) {
            $line['state'] = 'bundle';
        } elseif (($line['state'] === 'ask') && !$line['said'] && ($quantity > 0) && ((int) ($item['unsent_quantity'] ?? 0) >= $quantity)) {
            $line['state'] = 'unsent';
        } elseif (($line['state'] === 'ask') && ($said === null) && $cancelled) {
            $line['state'] = 'cancelled';
            $line['out'] = array_filter(array_intersect_key($out, array_filter(array_column($line['parts'], 'asks', 'product_id'))));
        } elseif (($line['state'] === 'ask') && ($said !== null) && $set && !$own && !$kept) {
            $line['state'] = 'final';
        }

        $lines[$id] = $line;
    }

    return $lines;
}

/**
 * Whether a line has a product whose units go into stock; a set without one
 * is asked only what the buyer kept. Pure.
 *
 * @param array $line pg_return_stock_lines()
 * @return bool
 */
function pg_return_stock_tracked(array $line)
{
    return in_array(true, array_column($line['parts'], 'asks'), true);
}

/**
 * Why nothing is asked for a line. Plain text, '' for a line that is asked.
 *
 * @param array $line pg_return_stock_lines()
 * @return string
 */
function pg_return_stock_state_text(array $line)
{
    switch ($line['state']) {
        case 'bundle':
            return lang('This is a set and the order does not say which products it held, so nothing is put into stock here. Add the parts on their own product screens.');
        case 'cancelled':
            $out = array();

            foreach ($line['out'] as $product_id => $units) {
                $out[] = pg_format_number($units, 0) . ' × ' . $line['parts'][$product_id]['name'];
            }

            return $out
                ? lang(array('string' => 'Some of these goods went back into stock when the order was cancelled. Only these did not: {var:1}. Add those by hand on the product\'s own screen.', 'vars' => array(implode(', ', $out))))
                : lang('These goods went back into stock when the order was cancelled. If other goods came back, correct the stock by hand on the product\'s own screen.');
        case 'unsent':
            return lang('These goods had not left the shop when they were refunded, so there is nothing to put into stock here.');
        case 'final':
            return lang('How many of each part went into stock was not kept. Correct it on the parts\' own product screens.');
        case 'none':
            $part = reset($line['parts']);

            if ($line['bundle'] || ($part['why'] === 'untracked')) {
                return lang('The stock of this product is not tracked.');
            }

            return ($part['why'] === 'recycled')
                ? lang('The product is in the Recycle Bin, so its stock stays as it is.')
                : lang('The product was deleted, so it has no stock.');
    }

    return '';
}

/**
 * A mark of what a screen showed, sent back with its form: a return whose
 * stock was changed by somebody else meanwhile has another one. Pure.
 *
 * @param array $lines pg_return_stock_lines()
 * @return string
 */
function pg_return_stock_seen(array $lines)
{
    $seen = array();

    foreach ($lines as $id => $line) {
        $seen[$id] = array($line['fit_quantity'], $line['fit_location_id'], array_map(function ($part) {
            ksort($part['fit']);
            ksort($part['unfit']);

            return array($part['fit'], $part['unfit'], $part['kept'], $part['fit_said']);
        }, $line['parts']));
    }

    return md5((string) json_encode($seen));
}

/**
 * The units of order lines whose return says where they went, in stock or
 * not, or was refunded without them: a cancel or a deletion of the order never
 * puts them back as well. A return whose goods went back to the customer no
 * longer counts. Of one refunded without its goods, the units that had not
 * left the shop are not among them: they are here.
 *
 * @param int[] $order_ids
 * @param int   $but       a return that is left out, 0 for none
 * @return array order line id => units of the line
 */
function pg_return_stock_settled(array $order_ids, $but = 0)
{
    $ids = array_filter(array_map('intval', $order_ids));
    $settled = array();

    if (!$ids || !pg_return_stock_ready()) {
        return $settled;
    }

    foreach (db_items("SELECT settled_items.order_item_id, SUM(" . pg_return_stock_settled_units_sql() . ") AS units
        " . pg_return_stock_settled_rows_sql() . "
            AND (settled_returns.order_id IN (" . implode(',', $ids) . "))" . (((int) $but > 0) ? " AND (settled_returns.id <> '" . (int) $but . "')" : '') . "
        GROUP BY settled_items.order_item_id") as $row) {
        $settled[(int) $row['order_item_id']] = (int) $row['units'];
    }

    return $settled;
}

/**
 * The units of one row of pg_return_stock_settled_rows_sql().
 *
 * @return string
 */
function pg_return_stock_settled_units_sql()
{
    return pg_schema_has('order_return_items', 'unsent_quantity')
        ? "settled_items.quantity - (CASE WHEN settled_items.fit_quantity IS NULL THEN COALESCE(settled_items.unsent_quantity, 0) ELSE 0 END)"
        : "settled_items.quantity";
}

/**
 * The FROM and WHERE of the return lines pg_return_stock_settled() counts.
 * Pure.
 *
 * @return string
 */
function pg_return_stock_settled_rows_sql()
{
    return "FROM order_return_items AS settled_items
        INNER JOIN order_returns AS settled_returns ON settled_returns.id = settled_items.return_id
        WHERE (settled_returns.status != 'given_back')
            AND ((settled_items.fit_quantity IS NOT NULL) OR ((settled_returns.refunded_at > 0) AND (settled_returns.received_at = 0)))";
}

/**
 * pg_return_stock_settled() of one order line in SQL.
 *
 * @param string $line the order line's id, an SQL expression
 * @param string $but  the id of the return that is left out, the same
 * @return string
 */
function pg_return_stock_settled_sql($line, $but)
{
    return "(SELECT COALESCE(SUM(" . pg_return_stock_settled_units_sql() . "), 0) " . pg_return_stock_settled_rows_sql() . "
            AND (settled_items.order_item_id = " . $line . ") AND (settled_returns.id <> " . $but . "))";
}

/* ---------------------------------------------------------------------------
   What was said, checked and planned
   --------------------------------------------------------------------------- */

/**
 * The locations units fit for sale may go to, or the others: open to sale,
 * or closed to it. Pure but for the labels.
 *
 * @param array $locations pg_stock_locations()
 * @param bool  $fit
 * @param int   $stored    the location chosen before, kept in the list
 * @return array location id => label (plain text)
 */
function pg_return_stock_places(array $locations, $fit, $stored = 0)
{
    $places = array();

    foreach ($locations as $location) {
        $on = !isset($location['enabled']) || ((int) $location['enabled'] === 1);

        if (((int) $location['id'] === (int) $stored) || ($fit ? pg_stock_location_sells($location) : ($on && pg_stock_location_is_closed($location)))) {
            $places[(int) $location['id']] = $fit ? pg_stock_location_label($location) : (string) $location['name'];
        }
    }

    return $places;
}

/**
 * What was said of a return's lines, checked against them. A line nobody
 * says anything of stays as it is.
 *
 * @param array $lines     pg_return_stock_lines()
 * @param array $said      order line id => fit_quantity (units of the line,
 *                         sets for a set), parts (product id => units, over
 *                         the figure before), kept (product id => units of a
 *                         set's part the buyer kept, in no stock, also of a
 *                         part that tracks none), location, unfit_location
 *                         (ids, 0 for none), reason
 * @param array $locations pg_stock_locations(), array() without locations
 * @return array ok, error, field (fit_quantity, parts, location,
 *               unfit_location, line), item (the line refused), targets
 *               (order line id => fit_quantity (the complete sets fit for
 *               sale of a set, null when no part of it moves stock),
 *               location, unfit_location, reason, parts: product id => fit units, kept: product id =>
 *               units the buyer kept, a part with some alone)
 */
function pg_return_stock_check(array $lines, array $said, array $locations)
{
    $refuse = function ($error, $field, $item) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'item' => (int) $item, 'targets' => array());
    };

    $blank = function ($value) {
        return ($value === null) || (is_string($value) && (trim($value) === ''));
    };

    $targets = array();

    foreach ($said as $id => $answer) {
        if (!isset($lines[$id])) {
            return $refuse(lang('One of the lines is not in this return.'), 'line', $id);
        }

        $line = $lines[$id];
        $figure = isset($answer['fit_quantity']) ? $answer['fit_quantity'] : null;
        $figures = isset($answer['parts']) ? (array) $answer['parts'] : array();
        $location = isset($answer['location']) ? (int) $answer['location'] : 0;
        $unfit_location = isset($answer['unfit_location']) ? (int) $answer['unfit_location'] : 0;
        $reason = pg_return_text(isset($answer['reason']) ? $answer['reason'] : '', PG_STOCK_NOTE_LENGTH);
        $figures = array_filter($figures, function ($value) use ($blank) {
            return !$blank($value);
        });
        $kept = array_filter(isset($answer['kept']) ? (array) $answer['kept'] : array(), function ($value) use ($blank) {
            return !$blank($value);
        });

        $tracked = pg_return_stock_tracked($line);

        if ($blank($figure) && !$figures && !$kept) {
            if (($location > 0) || ($unfit_location > 0) || ($reason !== '') || $line['said']) {
                return $refuse(!$tracked && $line['bundle'] ? lang(array('string' => '{var:1}: say how many units the buyer kept, 0 when everything came back.', 'vars' => array($line['name']))) : lang(array('string' => '{var:1}: enter how many units are fit for sale.', 'vars' => array($line['name']))), 'fit_quantity', $id);
            }

            continue;
        }

        if ($line['state'] !== 'ask') {
            return $refuse($line['name'] . ': ' . pg_return_stock_state_text($line), 'line', $id);
        }

        if (array_diff_key($figures + $kept, $line['parts']) || (($figures || $kept) && !$line['bundle'])) {
            return $refuse(lang(array('string' => '{var:1}: one of the parts is not in this set.', 'vars' => array($line['name']))), 'parts', $id);
        }

        // No part of the set moves stock: only what was kept can be said.
        if (!$tracked && !$kept) {
            return $refuse($line['name'] . ': ' . lang('The stock of this product is not tracked.'), 'fit_quantity', $id);
        }

        $sets = $blank($figure) ? null : pg_stock_clean_quantity($figure);

        if (!$blank($figure) && (($sets === null) || ($sets > $line['quantity']))) {
            return $refuse(lang(array('string' => '{var:1}: the units fit for sale are a whole number from 0 to {var:2}.', 'vars' => array($line['name'], $line['quantity']))), 'fit_quantity', $id);
        }

        $target = array('fit_quantity' => $tracked ? $line['quantity'] : null, 'location' => $location, 'unfit_location' => 0, 'reason' => $reason, 'parts' => array(), 'kept' => array());
        $fit_units = 0;
        $unfit_units = 0;

        foreach ($line['parts'] as $product_id => $part) {
            $kept_units = isset($kept[$product_id]) ? pg_stock_clean_quantity($kept[$product_id]) : 0;

            if (($kept_units === null) || ($kept_units > $part['units'])) {
                return $refuse(lang(array('string' => '{var:1}: the units the buyer kept are a whole number from 0 to {var:2}.', 'vars' => array($part['name'], $part['units']))), 'parts', $id);
            }

            if ($kept_units > 0) {
                $target['kept'][$product_id] = $kept_units;
            }

            // A part without stock can only be missing from a set.
            if (!$part['asks']) {
                if ($tracked && ($kept_units > 0)) {
                    $target['fit_quantity'] = min($target['fit_quantity'], intdiv($part['units'] - $kept_units, $part['each']));
                }

                continue;
            }

            // Nothing of a part that was kept whole came back to be fit.
            if (!isset($figures[$product_id]) && ($kept_units === $part['units'])) {
                $figures[$product_id] = 0;
            }

            if (!isset($figures[$product_id]) && ($sets === null)) {
                return $refuse(lang(array('string' => '{var:1}: enter how many units are fit for sale.', 'vars' => array($part['name']))), 'parts', $id);
            }

            $units = isset($figures[$product_id]) ? pg_stock_clean_quantity($figures[$product_id]) : $sets * $part['each'];

            if (($units === null) || ($units > $part['units'])) {
                return $refuse(lang(array('string' => '{var:1}: the units fit for sale are a whole number from 0 to {var:2}.', 'vars' => array($part['name'], $part['units']))), 'parts', $id);
            }

            if (($kept_units > 0) && ($units + $kept_units > $part['units'])) {
                return $refuse(lang(array('string' => '{var:1}: the units fit for sale and those the buyer kept are more than the {var:2} of this return.', 'vars' => array($part['name'], $part['units']))), 'parts', $id);
            }

            $target['parts'][$product_id] = $units;
            $target['fit_quantity'] = min($target['fit_quantity'], (int) floor($units / $part['each']));
            $fit_units += $units;
            $unfit_units += $part['units'] - $units - $kept_units;
        }

        if ($fit_units === 0) {
            $target['location'] = 0;
        } elseif ($locations && !isset(pg_return_stock_places($locations, true, $line['fit_location_id'])[$location])) {
            return $refuse(lang(array('string' => '{var:1}: choose the location, open to sale, that takes the units fit for sale.', 'vars' => array($line['name']))), 'location', $id);
        } elseif (!$locations && ($location > 0)) {
            return $refuse(lang('This site keeps no stock locations.'), 'location', $id);
        }

        if ($unfit_units > 0) {
            if (($unfit_location > 0) && !isset(pg_return_stock_places($locations, false, $line['unfit_location_id'])[$unfit_location])) {
                return $refuse(lang(array('string' => '{var:1}: units not fit for sale can only go to a location closed to sale.', 'vars' => array($line['name']))), 'unfit_location', $id);
            }

            $target['unfit_location'] = $unfit_location;
        }

        $targets[$id] = $target;
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'item' => 0, 'targets' => $targets);
}

/**
 * The units fit for sale typed into one box, read with the site's own
 * separators (pg_cart_posted_quantity()). Anything that is no whole number
 * is false, never the typed text: pg_stock_clean_quantity() would take
 * "1.000" as 1. Pure when given the separators.
 *
 * @param array      $post
 * @param string     $name       the box
 * @param array|null $separators pg_number_separators() (null: the site's)
 * @return string|false the figure's digits, '' for an empty or missing box,
 *                      false for what cannot be read
 */
function pg_return_stock_figure(array $post, $name, $separators = null)
{
    if (!isset($post[$name])) {
        return '';
    }

    if (is_scalar($post[$name]) && (trim((string) $post[$name]) === '')) {
        return '';
    }

    $count = is_scalar($post[$name]) ? pg_cart_posted_quantity((string) $post[$name], $separators) : null;

    return ($count === null) ? false : (string) $count;
}

/**
 * What the return's screen posted, as pg_return_stock_check() takes it: each
 * line's fit_<line> (a set's part_<line>_<product> and kept_<line>_<product>
 * boxes), fit_into_<line>,
 * unfit_into_<line> and unfit_reason_<line>. A line whose boxes are not in
 * the form is left out. Pure when given the separators.
 *
 * @param array      $lines      pg_return_stock_lines()
 * @param array      $post
 * @param array|null $separators pg_number_separators() (null: the site's)
 * @return array
 */
function pg_return_stock_posted(array $lines, array $post, $separators = null)
{
    $text = function ($name) use ($post) {
        return (isset($post[$name]) && is_scalar($post[$name])) ? trim((string) $post[$name]) : '';
    };

    $said = array();

    foreach ($lines as $id => $line) {
        // A set none of whose parts moves stock has the kept boxes alone.
        if (($line['state'] !== 'ask') || (!isset($post['unfit_reason_' . $id]) && !isset($post['kept_' . $id . '_' . key($line['parts'])]))) {
            continue;
        }

        $answer = array(
            'location'       => (int) $text('fit_into_' . $id),
            'unfit_location' => (int) $text('unfit_into_' . $id),
            'reason'         => $text('unfit_reason_' . $id),
        );

        if ($line['bundle']) {
            foreach ($line['parts'] as $product_id => $part) {
                $answer['parts'][$product_id] = pg_return_stock_figure($post, 'part_' . $id . '_' . $product_id, $separators);
                $answer['kept'][$product_id] = pg_return_stock_figure($post, 'kept_' . $id . '_' . $product_id, $separators);
            }
        } else {
            $answer['fit_quantity'] = pg_return_stock_figure($post, 'fit_' . $id, $separators);
        }

        $said[$id] = $answer;
    }

    return $said;
}

/**
 * What the form of a return received at once says of the stock, in its short form: one place
 * for everything fit for sale (fit_into: '' for not into stock, "stock" on a
 * site without locations, else a location's id), one for the others
 * (unfit_into, unfit_reason), and a box a line (fit_<line>) only where not
 * all of it is fit. A set names its parts, each with a box for the units the
 * buyer kept (kept_<line>_<product>); one without a tracked part has those
 * boxes alone and is said when one of them is filled. Checked before the
 * return is written.
 *
 * @param int    $order_id
 * @param array  $quantities order line id => units to return, as typed
 * @param string $reason     the return's reason code
 * @param array  $post
 * @return array ok, error, field, said (pg_return_stock_check()'s, array()
 *               when nothing was said)
 */
function pg_return_stock_short($order_id, array $quantities, $reason, array $post)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $into = (isset($post['fit_into']) && is_scalar($post['fit_into'])) ? trim((string) $post['fit_into']) : '';
    $unfit_into = (isset($post['unfit_into']) && is_scalar($post['unfit_into'])) ? (int) $post['unfit_into'] : 0;
    $why = (isset($post['unfit_reason']) && is_scalar($post['unfit_reason'])) ? trim((string) $post['unfit_reason']) : '';
    $order_lines = pg_return_staff_lines($order_id, 0);
    $items = array();
    $boxes = array();

    foreach ($quantities as $id => $quantity) {
        $quantity = (int) pg_stock_clean_quantity($quantity);

        if (($quantity > 0) && isset($order_lines[$id])) {
            $items[] = array('order_item_id' => (int) $id, 'quantity' => $quantity, 'name' => $order_lines[$id]['name']);
            $boxes[$id] = pg_return_stock_figure($post, 'fit_' . $id);
        }
    }

    $answer = array('ok' => true, 'error' => '', 'field' => '', 'said' => array());

    // The kept boxes of these lines, whatever set they belong to.
    $keeps = array();

    foreach (array_keys($post) as $name) {
        if ((preg_match('/^kept_(\d{1,10})_(\d{1,10})$/', (string) $name, $match) === 1) && isset($boxes[(int) $match[1]])) {
            $figure = pg_return_stock_figure($post, $name);

            if ($figure !== '') {
                $keeps[(int) $match[1]][(int) $match[2]] = $figure;
            }
        }
    }

    $placed = ($into !== '') || ($unfit_into !== 0) || ($why !== '') || (count(array_keys($boxes, '', true)) !== count($boxes));

    if (!$placed && !$keeps) {
        return $answer;
    }

    $return = array('id' => 0, 'items' => $items, 'reason' => (string) $reason);

    $lines = pg_return_stock_lines($return);

    $answers = pg_return_stock_short_said($lines, $boxes, $keeps, $placed, array('location' => (int) $into, 'unfit_location' => $unfit_into, 'reason' => $why));

    if (($into === '') && $answers['asks_place']) {
        return array('ok' => false, 'error' => lang('Choose where the units fit for sale go, or enter 0 for each product none of which is.'), 'field' => 'fit_into') + $answer;
    }

    $answer['said'] = $answers['said'];
    $checked = pg_return_stock_prepare($return, $answer['said']);

    if (!$checked['ok']) {
        $fields = array('location' => 'fit_into', 'unfit_location' => 'unfit_into');

        return array('ok' => false, 'error' => $checked['error'], 'said' => array(),
            'field' => isset($fields[$checked['field']]) ? $fields[$checked['field']] : 'fit_' . $checked['item']) + $answer;
    }

    return $answer;
}

/**
 * The boxes of the short form as pg_return_stock_check() takes them: an empty
 * fit box is everything that came back, so of a set each part's units without
 * those the buyer kept. Pure.
 *
 * @param array $lines  pg_return_stock_lines()
 * @param array $boxes  order line id => the fit box read, '' for an empty one,
 *                      false for what cannot be read
 * @param array $keeps  order line id => product id => the kept box read, the
 *                      filled ones alone
 * @param bool  $placed something was said of the stock; without it only the
 *                      sets whose kept boxes are filled are
 * @param array $places location, unfit_location, reason
 * @return array said, asks_place (units fit for sale that need a place)
 */
function pg_return_stock_short_said(array $lines, array $boxes, array $keeps, $placed, array $places)
{
    $said = array();
    $asks_place = false;

    // A figure that cannot be read is refused by the check, before a missing
    // place is asked for.
    $unread = false;

    foreach ($lines as $id => $line) {
        $kept = isset($keeps[$id]) ? $keeps[$id] : array();
        $tracked = pg_return_stock_tracked($line);

        if (($line['state'] !== 'ask') || (!$kept && (!$placed || !$tracked))) {
            continue;
        }

        $answer = array('kept' => $kept) + $places;
        $unread = $unread || ($boxes[$id] === false) || in_array(false, $kept, true);

        if (!$tracked) {
            $said[$id] = array('kept' => $kept);
            continue;
        }

        if (!$line['bundle'] || ($boxes[$id] !== '')) {
            $answer['fit_quantity'] = ($boxes[$id] === '') ? $line['quantity'] : $boxes[$id];
            $asks_place = $asks_place || ((string) $answer['fit_quantity'] !== '0');
        } else {
            foreach ($line['parts'] as $product_id => $part) {
                if (!$part['asks']) {
                    continue;
                }

                $answer['parts'][$product_id] = max(0, $part['units'] - (int) (isset($kept[$product_id]) ? $kept[$product_id] : 0));
                $asks_place = $asks_place || ($answer['parts'][$product_id] > 0);
            }
        }

        $said[$id] = $answer;
    }

    return array('said' => $said, 'asks_place' => $asks_place && !$unread);
}

/**
 * The stock changes that lead from where the units stand to what was said:
 * only the differences, a product's decreases before its increases, the
 * products in one order for every return so that two of them never wait for
 * each other. Pure.
 *
 * @param array  $lines   pg_return_stock_lines()
 * @param array  $targets pg_return_stock_check()
 * @param string $reason  the note of units not fit when none was given
 * @return array list of item_id, product_id, name, location_id, delta, fit,
 *               note
 */
function pg_return_stock_plan(array $lines, array $targets, $reason = '')
{
    $changes = array();

    foreach ($targets as $id => $target) {
        foreach ($target['parts'] as $product_id => $units) {
            $part = $lines[$id]['parts'][$product_id];
            $unfit = $part['units'] - $units - (isset($target['kept'][$product_id]) ? $target['kept'][$product_id] : 0);
            $want = array(
                'fit'   => ($units > 0) ? array((int) $target['location'] => $units) : array(),
                'unfit' => (($unfit > 0) && ($target['unfit_location'] > 0)) ? array((int) $target['unfit_location'] => $unfit) : array(),
            );

            if (!empty($target['taken_out'])) {
                $want = array('fit' => array(), 'unfit' => array());
            }

            foreach ($want as $kind => $places) {
                foreach (array_keys($places + $part[$kind]) as $location_id) {
                    $delta = (isset($places[$location_id]) ? $places[$location_id] : 0) - (isset($part[$kind][$location_id]) ? $part[$kind][$location_id] : 0);

                    if ($delta !== 0) {
                        $changes[] = array(
                            'item_id'     => (int) $id,
                            'product_id'  => (int) $product_id,
                            'name'        => $part['name'],
                            'location_id' => (int) $location_id,
                            'delta'       => $delta,
                            'fit'         => ($kind === 'fit'),
                            'note'        => ($kind === 'fit') ? '' : (($target['reason'] !== '') ? $target['reason'] : (string) $reason),
                        );
                    }
                }
            }
        }
    }

    usort($changes, function ($a, $b) {
        foreach (array('product_id', 'delta', 'location_id', 'item_id') as $key) {
            if ($a[$key] !== $b[$key]) {
                return ($a[$key] < $b[$key]) ? -1 : 1;
            }
        }

        return 0;
    });

    return $changes;
}

/**
 * The targets that take every unit of a return out of the stock again, for
 * goods that go back to the customer. Pure.
 *
 * @param array $lines pg_return_stock_lines()
 * @return array as pg_return_stock_check()'s, fit_quantity null
 */
function pg_return_stock_taken_out(array $lines)
{
    $targets = array();

    foreach ($lines as $id => $line) {
        if (!$line['said']) {
            continue;
        }

        $target = array('fit_quantity' => null, 'location' => 0, 'unfit_location' => 0, 'reason' => '', 'parts' => array(), 'taken_out' => true);

        foreach ($line['parts'] as $product_id => $part) {
            if ($part['asks']) {
                $target['parts'][$product_id] = 0;
            }
        }

        $targets[$id] = $target;
    }

    return $targets;
}

/**
 * What a call says of a return's stock, checked and planned; nothing is
 * written.
 *
 * @param array $return pg_return_load()
 * @param array $said   pg_return_stock_check()'s
 * @return array pg_return_stock_check()'s answer, plus lines and changes
 */
function pg_return_stock_prepare(array $return, array $said)
{
    $lines = pg_return_stock_lines($return);

    if (!pg_return_stock_ready()) {
        return array('ok' => false, 'error' => lang('The database has not been upgraded yet. Run the software update first.'), 'field' => 'line', 'item' => 0, 'targets' => array(), 'lines' => array(), 'changes' => array());
    }

    $checked = pg_return_stock_check($lines, $said, pg_stock_has_locations() ? pg_stock_locations() : array());

    if ($checked['ok']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
        $checked = pg_return_later_stock_check($checked, $lines, $checked['targets'] ? pg_return_later_of_order((int) ($return['order_id'] ?? 0)) : array());
    }

    $reasons = pg_return_reasons();
    $reason = isset($return['reason'], $reasons[$return['reason']]) ? $reasons[$return['reason']] : '';

    return $checked + array('lines' => $lines, 'changes' => pg_return_stock_plan($lines, $checked['targets'], $reason));
}

/* ---------------------------------------------------------------------------
   Writing
   --------------------------------------------------------------------------- */

/**
 * Write planned changes and what was said, inside the caller's transaction:
 * the caller called pg_stock_closed_hold() right after opening it, commits
 * when this answers ok and calls pg_return_stock_undone() after a rollback.
 *
 * @param int   $return_id
 * @param array $plan      pg_return_stock_prepare(): lines, targets, changes
 * @param int   $user_id
 * @param bool  $what_is_there take only the units still at a location (goods
 *                             that go back to the customer)
 * @return array ok, error (a sentence), done (the changes made, each with
 *               total_before, total)
 */
function pg_return_stock_write($return_id, array $plan, $user_id, $what_is_there = false)
{
    $done = array();

    foreach ($plan['changes'] as $change) {
        $places = pg_stock_has_locations();

        if (($change['delta'] < 0) && $what_is_there) {
            $rows = $places ? pg_stock_rows($change['product_id']) : array(0 => (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . $change['product_id'] . "'"));
            $there = isset($rows[$change['location_id']]) ? (int) $rows[$change['location_id']] : 0;
            $change['missing'] = max(0, -$change['delta'] - $there);
            $change['delta'] = -min(-$change['delta'], $there);
        }

        if ($change['delta'] !== 0) {
            $changed = pg_stock_change($change['product_id'], $change['location_id'], $change['delta'], 'return',
                pg_return_stock_ref($return_id, $change['item_id'], $change['fit']),
                array('transaction' => false, 'note' => $change['note'], 'user_id' => (int) $user_id));

            if (!$changed['ok']) {
                return array('ok' => false, 'error' => pg_return_stock_write_error($changed['error'], $change), 'done' => $done);
            }

            $change['total_before'] = (int) $changed['total_before'];
            $change['total'] = (int) $changed['total'];
        }

        $done[] = $change;
    }

    foreach ($plan['targets'] as $id => $target) {
        // No set comes back with kept parts: a figure says they were asked.
        if (!empty($plan['lines'][$id]['later']) && empty($target['taken_out'])) {
            $target['fit_quantity'] = 0;
        }

        db("UPDATE order_return_items
            SET fit_quantity = " . (($target['fit_quantity'] === null) ? 'NULL' : "'" . (int) $target['fit_quantity'] . "'") . ", fit_location_id = '" . (int) $target['location'] . "'
            WHERE (return_id = '" . (int) $return_id . "') AND (order_item_id = '" . (int) $id . "')");

        if (!empty($plan['lines'][$id]['bundle']) && !pg_return_stock_parts_write($return_id, $plan['lines'][$id], $target)) {
            return array('ok' => false, 'error' => lang('The stock could not be written. Nothing was changed. Try again.'), 'done' => $done);
        }
    }

    return array('ok' => true, 'error' => '', 'done' => $done);
}

/**
 * The rows of a set's parts for what was said of the set, one a part, in the
 * order of its contents. Pure.
 *
 * @param array $line   one of pg_return_stock_lines(), a set
 * @param array $target what pg_return_stock_check() made of it
 * @return array product id => quantity, kept_quantity, fit_quantity (null for
 *               a part that moves no stock and never moved any)
 */
function pg_return_stock_part_values(array $line, array $target)
{
    $values = array();

    foreach ($line['parts'] as $product_id => $part) {
        $kept = isset($target['kept'][$product_id]) ? (int) $target['kept'][$product_id] : 0;
        $fit = isset($target['parts'][$product_id]) ? (int) $target['parts'][$product_id] : null;

        // The stock of the part was switched off since it was said: what went
        // in then stands, as far as the units came back at all.
        if (($fit === null) && ($part['fit_said'] !== null)) {
            $fit = min($part['fit_said'], $part['units'] - $kept);
        }

        $values[(int) $product_id] = array('quantity' => (int) $part['units'], 'kept_quantity' => $kept, 'fit_quantity' => $fit);
    }

    return $values;
}

/**
 * Write a returned set's parts, each with what its kept units take off the
 * refund (pg_return_kept_amounts()), or take their rows away when its goods went
 * back to the customer; kept parts that came back later keep theirs, which
 * say what the return is of, and take nothing off. Inside pg_return_stock_write()'s transaction.
 *
 * @param int   $return_id
 * @param array $line
 * @param array $target
 * @return bool false: a query failed, the caller rolls back
 */
function pg_return_stock_parts_write($return_id, array $line, array $target)
{
    if (!pg_return_stock_parts_ready()) {
        return true;
    }

    $item_id = (int) db_value("SELECT id FROM order_return_items
        WHERE (return_id = '" . (int) $return_id . "') AND (order_item_id = '" . (int) $line['order_item_id'] . "')
        LIMIT 1");

    if ($item_id === 0) {
        return false;
    }

    if (!empty($target['taken_out'])) {
        return db((!empty($line['later']) ? "UPDATE order_return_item_parts SET fit_quantity = NULL" : "DELETE FROM order_return_item_parts") . " WHERE return_item_id = '" . $item_id . "'") !== false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');

    $values = pg_return_stock_part_values($line, $target);
    $amounts = !empty($line['later']) ? array_fill_keys(array_keys($values), 0) : pg_return_kept_of_values($return_id, (int) $line['order_item_id'], $values);

    foreach ($values as $product_id => $value) {
        if (db("INSERT INTO order_return_item_parts (return_item_id, product_id, quantity, kept_quantity, kept_amount, fit_quantity)
            VALUES ('" . $item_id . "', '" . $product_id . "', '" . $value['quantity'] . "', '" . $value['kept_quantity'] . "', '" . $amounts[$product_id] . "', " . (($value['fit_quantity'] === null) ? 'NULL' : "'" . $value['fit_quantity'] . "'") . ")
            ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), kept_quantity = VALUES(kept_quantity), kept_amount = VALUES(kept_amount), fit_quantity = VALUES(fit_quantity)") === false) {
            return false;
        }
    }

    return true;
}

/**
 * After the rollback of a write that was refused halfway: a products table
 * still on MyISAM keeps what was written through it. With locations the
 * total is counted again from the rows; without them the change is turned
 * round where the table has no transactions.
 *
 * @param array $done pg_return_stock_write()'s
 * @return void
 */
function pg_return_stock_undone(array $done)
{
    if (!$done) {
        return;
    }

    if (pg_stock_has_locations()) {
        db(pg_stock_sum_sql(array_values(array_unique(array_column($done, 'product_id')))));
        return;
    }

    $engine = (string) db_value("SELECT ENGINE FROM information_schema.TABLES WHERE (TABLE_SCHEMA = DATABASE()) AND (TABLE_NAME = 'products')");

    if (strcasecmp($engine, 'InnoDB') === 0) {
        return;
    }

    foreach ($done as $change) {
        pg_stock_change($change['product_id'], 0, -$change['delta'], 'return');
    }
}

/**
 * The sentence of a change the stock refused.
 *
 * @param string $error  pg_stock_change()'s
 * @param array  $change
 * @return string
 */
function pg_return_stock_write_error($error, array $change)
{
    if ($error === 'not_enough') {
        return $change['location_id']
            ? lang(array('string' => '{var:1}: the units this return put into {var:2} are no longer all there, so they cannot be taken out. Nothing was changed. Correct the stock of {var:2} on the product\'s screen first.', 'vars' => array($change['name'], pg_stock_location_name($change['location_id']))))
            : lang(array('string' => '{var:1}: the units this return put into stock are no longer all there, so they cannot be taken out. Nothing was changed.', 'vars' => array($change['name'])));
    }

    if ($error === 'too_many') {
        return lang(array('string' => '{var:1}: the stock would be larger than the software can keep. Nothing was changed.', 'vars' => array($change['name'])));
    }

    return lang(array('string' => '{var:1}: the stock could not be written. Nothing was changed. Try again.', 'vars' => array($change['name'])));
}

/**
 * After the commit: the orders that already wait take their units, then each
 * product whose total is another than before is announced once. Units put
 * right from one location to another leave the total as it was: the bundles,
 * pages and marketplaces that count by location are told all the same.
 *
 * @param array $done pg_return_stock_write()'s
 * @return void
 */
function pg_return_stock_announce(array $done)
{
    $products = array();

    foreach ($done as $change) {
        if (!isset($change['total'])) {
            continue;
        }

        $id = $change['product_id'];

        if (!isset($products[$id])) {
            $products[$id] = array('before' => $change['total_before'], 'after' => $change['total'], 'location' => 0, 'raised' => false);
        }

        if ($change['total'] !== $change['total_before']) {
            $products[$id]['location'] = $change['location_id'];
            $products[$id]['raised'] = $products[$id]['raised'] || ($change['total'] > $change['total_before']);
        }

        $products[$id]['after'] = $change['total'];
    }

    foreach ($products as $id => $product) {
        // No location open to sale changed.
        if (!$product['raised'] && ($product['after'] === $product['before'])) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

        if (pg_stock_give_waiting($id, $product['before'], $product['raised']) > 0) {
            $product['after'] = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . $id . "'");
        }

        pg_stock_refresh_out_of_stock($id);

        if ((($product['after'] <= 0) !== ($product['before'] <= 0)) && function_exists('pg_page_cache_mark_dirty')) {
            pg_page_cache_mark_dirty();
        }

        if ($product['after'] !== $product['before']) {
            $rows = $product['location'] ? pg_stock_rows($id) : array();

            pg_product_stock_changed($id, $product['before'], $product['after'], 'return', $product['location'] ? array(
                'id'       => $product['location'],
                'name'     => pg_stock_location_name($product['location']),
                'quantity' => isset($rows[$product['location']]) ? (int) $rows[$product['location']] : 0,
            ) : null);
        } elseif ($product['location']) {
            pg_stock_web_moved($id);
        }
    }
}

/**
 * What was moved, a sentence a change, then what the waiting orders took.
 * Plain text.
 *
 * @param array $done    pg_return_stock_write()'s, or planned changes
 * @param bool  $written false: nothing was written yet
 * @return string[]
 */
function pg_return_stock_texts(array $done, $written = true)
{
    $texts = array();

    foreach ($done as $change) {
        $vars = array($change['name'], pg_format_number(abs($change['delta']), 0), $change['location_id'] ? pg_stock_location_name($change['location_id']) : '');

        if ($change['delta'] > 0) {
            if (!$change['location_id']) {
                $texts[] = lang(array('string' => '{var:1}: {var:2} added to the stock.', 'vars' => $vars));
            } elseif ($change['fit']) {
                $texts[] = lang(array('string' => '{var:1}: {var:2} into {var:3}, for sale.', 'vars' => $vars));
            } else {
                $texts[] = lang(array('string' => '{var:1}: {var:2} into {var:3}, not for sale.', 'vars' => $vars));
            }
        } elseif ($change['delta'] < 0) {
            $texts[] = $change['location_id']
                ? lang(array('string' => '{var:1}: {var:2} taken out of {var:3} again.', 'vars' => $vars))
                : lang(array('string' => '{var:1}: {var:2} taken out of the stock again.', 'vars' => $vars));
        }

        if (!empty($change['left'])) {
            $texts[] = $change['name'] . ': ' . $change['left'];
        }

        if (!empty($change['missing'])) {
            $texts[] = lang(array('string' => '{var:1}: {var:2} were no longer in stock and could not be taken out.', 'vars' => array($change['name'], pg_format_number($change['missing'], 0))));
        }
    }

    if ($written && $texts && function_exists('pg_stock_waiting_texts')) {
        $texts = array_merge($texts, pg_stock_waiting_texts());
    }

    return $texts;
}

/**
 * What a returned set line held when it was sold, counted for the units that
 * come back: "Contents: 2 × Cup, 1 × Pot". Plain text, '' for a line that is
 * no set, or was sold before the contents were kept.
 *
 * @param array $line pg_return_stock_lines()
 * @param bool  $told say beside each part how many are for sale and how many
 *                    the buyer kept, where its row holds it
 * @return string
 */
function pg_return_stock_contents_text(array $line, $told = false)
{
    if (!$line['bundle'] || (!empty($line['later']) && !$told)) {
        return '';
    }

    return lang('Contents') . ': ' . implode(', ', array_map(function ($part) use ($told) {
        $words = array();

        if ($told && ($part['fit_said'] !== null)) {
            $words[] = lang(array('string' => '{var:1} for sale', 'vars' => array($part['fit_said'])));
        }

        if ($told && ($part['kept'] > 0)) {
            $words[] = lang(array('string' => '{var:1} kept by the buyer', 'vars' => array($part['kept'])));
        }

        return pg_format_number($part['units'], 0) . ' × ' . $part['name'] . ($words ? ' (' . implode(', ', $words) . ')' : '');
    }, $line['parts']));
}

/**
 * How many units of a set's part the buyer kept: its row's figure. For a
 * return received before the rows, as far as the stock moves say it: units not fit all go to one place, so what is in neither stock was
 * kept. Null while none stands at a closed location: the rest was kept or
 * thrown away, and no row says which. Pure.
 *
 * @param array $line pg_return_stock_lines()
 * @param array $part one of its parts
 * @return int|null
 */
function pg_return_stock_kept(array $line, array $part)
{
    if ($part['kept'] !== null) {
        return $part['kept'];
    }

    $left = $part['units'] - array_sum($part['fit']) - array_sum($part['unfit']);

    if (!$line['bundle'] || ($line['fit_quantity'] === null) || ($line['state'] === 'final')) {
        return 0;
    }

    return (($left <= 0) || $line['unfit_location_id']) ? max(0, $left) : null;
}

/**
 * Where a line's units stand, in words, for the screen and the audit trail.
 * Plain text, '' while nobody has said. The reason stands beside the units
 * that are not fit for sale, never beside a set's part that is.
 *
 * @param array  $line   pg_return_stock_lines()
 * @param string $reason the reason of units that went nowhere, which no
 *                       stock move carries
 * @param array  $kept   product id => units the buyer kept, where it was just
 *                       said (null: pg_return_stock_kept())
 * @return string
 */
function pg_return_stock_line_text(array $line, $reason = '', $kept = null)
{
    if (!$line['said']) {
        return '';
    }

    if ($line['unfit_location_id']) {
        $reason = $line['reason'];
    }

    $beside = ((string) $reason !== '') ? ' (' . $reason . ')' : '';
    $told = false;
    $texts = array();

    foreach ($line['parts'] as $product_id => $part) {
        $words = array();
        $in = 0;

        // Of a part that moves no stock only the kept units are known.
        if (!$part['asks'] || (($part['kept'] !== null) && ($part['fit_said'] === null))) {
            $by_buyer = is_array($kept) ? (isset($kept[$product_id]) ? (int) $kept[$product_id] : 0) : (int) $part['kept'];

            if ($by_buyer > 0) {
                $texts[] = $part['name'] . ': ' . lang(array('string' => '{var:1} kept by the buyer', 'vars' => array($by_buyer)));
            }

            continue;
        }

        foreach (array('fit', 'unfit') as $kind) {
            foreach ($part[$kind] as $location_id => $units) {
                $in += $units;
                $vars = array($units, $location_id ? pg_stock_location_name($location_id) : '');

                if (!$location_id) {
                    $words[] = lang(array('string' => '{var:1} for sale', 'vars' => $vars));
                } elseif ($kind === 'fit') {
                    $words[] = lang(array('string' => '{var:1} for sale at {var:2}', 'vars' => $vars));
                } else {
                    $words[] = lang(array('string' => '{var:1} not for sale at {var:2}', 'vars' => $vars)) . $beside;
                    $told = true;
                }
            }
        }

        $by_buyer = is_array($kept) ? (isset($kept[$product_id]) ? (int) $kept[$product_id] : 0) : pg_return_stock_kept($line, $part);

        if ($by_buyer === null) {
            $words[] = lang(array('string' => '{var:1} in no stock: kept by the buyer or thrown away', 'vars' => array($part['units'] - $in)));
            $in = $part['units'];
        } elseif ($by_buyer > 0) {
            $words[] = lang(array('string' => '{var:1} kept by the buyer', 'vars' => array($by_buyer)));
            $in += $by_buyer;
        }

        if (($in < $part['units']) && ($line['state'] !== 'final')) {
            $words[] = lang(array('string' => '{var:1} not fit for sale, in no stock', 'vars' => array($part['units'] - $in))) . $beside;
            $told = true;
        }

        if ($words) {
            $texts[] = ($line['bundle'] ? $part['name'] . ': ' : '') . implode(', ', $words);
        }
    }

    if ($line['state'] === 'final') {
        $texts = array(lang(array('string' => '{var:1} of {var:2} sets complete and for sale', 'vars' => array($line['fit_quantity'], $line['quantity']))));
        $told = false;

        // No stock move keeps a set's parts here: the one place that names
        // the kept ones is the text written as they are said.
        foreach (is_array($kept) ? array_filter($kept) : array() as $product_id => $units) {
            if (isset($line['parts'][$product_id])) {
                $texts[] = $line['parts'][$product_id]['name'] . ': ' . lang(array('string' => '{var:1} kept by the buyer', 'vars' => array((int) $units)));
            }
        }
    }

    if (!$texts && $line['bundle'] && in_array(0, array_column($line['parts'], 'kept'), true)) {
        return lang('Every part came back.');
    }

    return implode('; ', $texts) . ($told ? '' : $beside);
}

/**
 * The audit trail's field of a return's stock, for before and after.
 *
 * @param array $lines   pg_return_stock_lines()
 * @param array $targets what was said, for the reason of units that went
 *                       nowhere (no stock move carries it)
 * @return array stock => order line id => text; array() while nothing is said
 */
function pg_return_stock_audit(array $lines, array $targets = array())
{
    $texts = array();

    foreach ($lines as $id => $line) {
        $reason = (isset($targets[$id]['reason']) && ($line['fit_quantity'] < $line['quantity'])) ? $targets[$id]['reason'] : '';
        $text = pg_return_stock_line_text($line, $reason, isset($targets[$id]) ? (isset($targets[$id]['kept']) ? $targets[$id]['kept'] : array()) : null);

        if ($text !== '') {
            $texts[$id] = $text;
        }
    }

    return $texts ? array('stock' => $texts) : array();
}

/**
 * Take the locks a write of a return's stock runs under, in this order: the
 * order's return lock, then its cancel lock, so that a cancel or a deletion
 * of the order never puts the same units back at the same moment.
 *
 * @param int $order_id
 * @return bool false: neither is held
 */
function pg_return_stock_lock($order_id)
{
    $lock = pg_return_lock_name($order_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return false;
    }

    if (!pg_order_cancel_lock($order_id)) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

        return false;
    }

    return true;
}

/**
 * Let go of pg_return_stock_lock()'s locks.
 *
 * @param int $order_id
 * @return void
 */
function pg_return_stock_unlock($order_id)
{
    pg_order_cancel_unlock($order_id);
    db_value("SELECT RELEASE_LOCK('" . e(pg_return_lock_name($order_id)) . "')");
}

/**
 * Whether the stock of a return can be said or put right now: its goods are
 * here. Pure.
 *
 * @param array $return an order_returns row
 * @return bool
 */
function pg_return_stock_open(array $return)
{
    return in_array((string) $return['status'], array('received', 'refunded', 'closed'), true) && ((int) $return['received_at'] > 0);
}

/**
 * Say, or put right, where the units of a return that was received went. Only
 * the difference to what stands is moved. The same call twice moves nothing
 * the second time; a call from a screen that showed another state is refused.
 *
 * The caller has checked the person's commerce rights.
 *
 * @param int   $return_id
 * @param array $said    pg_return_stock_check()'s
 * @param int   $user_id
 * @param array $options seen (pg_return_stock_seen() of the lines the screen
 *                       showed; left out, nothing is compared), log_user
 * @return array ok, error, code ('' | 'not_found' | 'busy' | 'changed'
 *               | 'not_received' | 'stock'), field, item, done, texts
 */
function pg_return_stock_save($return_id, array $said, $user_id, array $options = array())
{
    $refuse = function ($error, $code, $field = '', $item = 0) {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'field' => $field, 'item' => $item, 'done' => array(), 'texts' => array());
    };

    $return = pg_return_load($return_id);

    if (!$return) {
        return $refuse(lang('The return could not be found.'), 'not_found');
    }

    $order_id = (int) $return['order_id'];

    if (!pg_return_stock_lock($order_id)) {
        return $refuse(lang('Another return is being saved for this order. Try again in a moment.'), 'busy');
    }

    // Read again under the locks.
    $return = pg_return_load($return_id);
    $refused = null;

    if (!$return || !pg_return_stock_open($return)) {
        $refused = $refuse(lang('Only goods that were received can go into stock.'), 'not_received');
    } else {
        $plan = pg_return_stock_prepare($return, $said);

        if (isset($options['seen']) && !hash_equals(pg_return_stock_seen($plan['lines']), (string) $options['seen'])) {
            $refused = $refuse(lang('The return was changed in the meantime. Open it again.'), 'changed');
        } elseif (!$plan['ok']) {
            $refused = $refuse($plan['error'], 'stock', $plan['field'], $plan['item']);
        }
    }

    if ($refused !== null) {
        pg_return_stock_unlock($order_id);

        return $refused;
    }

    db("START TRANSACTION");
    $written = (pg_stock_closed_hold() === null)
        ? array('ok' => false, 'error' => lang('The stock could not be written. Nothing was changed. Try again.'), 'done' => array())
        : pg_return_stock_write($return['id'], $plan, $user_id);

    if ($written['ok'] && $plan['targets']) {
        db("UPDATE order_returns SET id = id" . pg_return_touch_sql() . " WHERE id = '" . (int) $return['id'] . "'");
    }

    db($written['ok'] ? "COMMIT" : "ROLLBACK");

    if (!$written['ok']) {
        pg_return_stock_undone($written['done']);
    }

    $after = $written['ok'] ? pg_return_stock_lines(pg_return_load($return['id'])) : array();
    pg_return_stock_unlock($order_id);

    if (!$written['ok']) {
        return $refuse($written['error'], 'stock');
    }

    pg_return_stock_announce($written['done']);
    $texts = pg_return_stock_texts($written['done']);
    $before = pg_return_stock_audit($plan['lines']);
    $now = pg_return_stock_audit($after, $plan['targets']);

    if ($before !== $now) {
        pg_return_stock_record($return, $before, $now, isset($options['log_user']) ? (string) $options['log_user'] : '');
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'field' => '', 'item' => 0, 'done' => $written['done'], 'texts' => $texts);
}

/**
 * The audit trail line and the site log line of a return's stock.
 *
 * @param array  $return
 * @param array  $before pg_return_stock_audit()
 * @param array  $after
 * @param string $log_user '' is the signed-in person
 * @return void
 */
function pg_return_stock_record(array $return, array $before, array $after, $log_user = '')
{
    $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $return['order_id'] . "'");
    $vars = array((int) $return['id'], ($order_number !== '') ? $order_number : (string) (int) $return['order_id']);

    pg_audit('update', 'order_return', (int) $return['id'], $before, $after, lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => $vars)));

    $vars[] = implode('; ', isset($after['stock']) ? $after['stock'] : array());

    log_activity(lang(array('string' => 'Stock of return request {var:1} of order {var:2}: {var:3}.', 'vars' => $vars)), $log_user);
}

/**
 * A status move of a return together with its stock, in one transaction:
 * goods received go where was said, goods given back to the customer leave
 * the stock, as many as are still there. Called by pg_return_staff_move()
 * under the order's return lock; the order's cancel lock is taken here.
 *
 * @param int      $return_id
 * @param string   $to        received or given_back
 * @param array    $said      pg_return_stock_check()'s, with received
 * @param callable $move      makes the status move: pg_return_move()'s answer
 * @param int      $user_id
 * @return array moved (pg_return_move()'s answer, null after a refusal of
 *               the stock), error, code, field, item, done, before, after
 *               (pg_return_stock_audit())
 */
function pg_return_stock_move($return_id, $to, array $said, callable $move, $user_id)
{
    $answer = array('moved' => null, 'error' => '', 'code' => '', 'field' => '', 'item' => 0, 'done' => array(), 'before' => array(), 'after' => array());
    $return = pg_return_load($return_id);
    $back = ($to === 'given_back');

    // Nothing of this return stands in stock: the plain move.
    if ($back && (!$return || !pg_return_stock_taken_out(pg_return_stock_lines($return)))) {
        return array('moved' => $move()) + $answer;
    }

    if (!pg_order_cancel_lock($return['order_id'])) {
        return array('error' => lang('Another return is being saved for this order. Try again in a moment.'), 'code' => 'busy') + $answer;
    }

    if ($back) {
        $lines = pg_return_stock_lines($return);
        $plan = array('ok' => true, 'lines' => $lines, 'targets' => pg_return_stock_taken_out($lines));
        $plan['changes'] = pg_return_stock_plan($lines, $plan['targets']);

        // A set whose parts cannot be taken out here: said, not guessed.
        foreach (array_intersect_key($lines, $plan['targets']) as $id => $line) {
            if ($line['state'] === 'final') {
                $plan['changes'][] = array('item_id' => $id, 'product_id' => 0, 'name' => $line['name'], 'location_id' => 0, 'delta' => 0, 'fit' => true, 'note' => '', 'left' => pg_return_stock_state_text($line));
            }
        }
    } else {
        $plan = pg_return_stock_prepare($return, $said);
    }

    $moved = null;
    $written = array('ok' => false, 'error' => '', 'done' => array());

    // A move the status does not allow is told before the goods are: the
    // move itself refuses it.
    if ($plan['ok'] || !pg_return_can_move((string) $return['status'], $to)) {
        db("START TRANSACTION");
        $held = (pg_stock_closed_hold() !== null);
        $moved = $move();

        if ($moved['ok']) {
            $written = $held
                ? pg_return_stock_write($return_id, $plan, $user_id, $back)
                : array('ok' => false, 'error' => lang('The stock could not be written. Nothing was changed. Try again.'), 'done' => array());
        }

        db($written['ok'] ? "COMMIT" : "ROLLBACK");

        if (!$written['ok']) {
            pg_return_stock_undone($written['done']);
        }
    }

    $after = $written['ok'] ? pg_return_stock_audit(pg_return_stock_lines(pg_return_load($return_id)), $plan['targets']) : array();
    pg_order_cancel_unlock($return['order_id']);

    if ($moved === null) {
        return array('error' => $plan['error'], 'code' => 'stock', 'field' => $plan['field'], 'item' => $plan['item']) + $answer;
    }

    if ($moved['ok'] && !$written['ok']) {
        return array('error' => $written['error'], 'code' => 'stock') + $answer;
    }

    return array('moved' => $moved, 'done' => $written['done'], 'before' => pg_return_stock_audit($plan['lines']), 'after' => $after) + $answer;
}
