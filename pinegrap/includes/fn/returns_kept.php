<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the parts of a returned set that the buyer kept take off the refund.
 *
 * A set sold for 150 with parts of 100, 60 and 40 comes back without the 40:
 * the refund is lowered by the part's share of what the set comes to, by the
 * parts' own prices at the sale. The amount is worked out once, when staff
 * say what came back, and stands on the part's row
 * (order_return_item_parts.kept_amount); the suggested refund and the return
 * invoice both read it there, so they agree to the cent.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

/**
 * The price each part of a set is weighed by: its price at the sale when
 * every part has one, else the prices of the day, else one for each, which
 * counts the units. Only the proportion between the parts matters. Pure.
 *
 * @param array $parts product id => sold (0: not known), today
 * @return array product id => weight of one unit
 */
function pg_return_kept_prices(array $parts)
{
    $sold = array();
    $today = array();

    foreach ($parts as $product_id => $part) {
        $sold[$product_id] = max(0, (int) $part['sold']);
        $today[$product_id] = max(0, (int) $part['today']);
    }

    if ($sold && (min($sold) > 0)) {
        return $sold;
    }

    return (array_sum($today) > 0) ? $today : array_map(function () {
        return 1;
    }, $today);
}

/**
 * What the kept units of returned sets take off the refund, part by part:
 * their value over the value of all units, times what the sets come to. The
 * amount is rounded once and shared out by largest remainder, so the parts
 * add up to it, and all units kept take off all of it. Pure.
 *
 * @param int   $worth  what the refund gives for the returned sets, tax
 *                      included, minor units
 * @param array $parts  product id => quantity (units in the returned sets),
 *                      kept_quantity, sold, today (prices of one unit)
 * @param int   $step   the currency's smallest unit in hundredths
 * @return array product id => amount, never below zero
 */
function pg_return_kept_amounts($worth, array $parts, $step = 1)
{
    $worth = max(0, (int) $worth);
    $prices = pg_return_kept_prices($parts);
    $kept = array();
    $all = 0;

    foreach ($parts as $product_id => $part) {
        $units = max(0, (int) $part['quantity']);
        $kept[$product_id] = min($units, max(0, (int) $part['kept_quantity'])) * $prices[$product_id];
        $all += $units * $prices[$product_id];
    }

    $value = array_sum($kept);

    if (($worth === 0) || ($value <= 0) || ($all <= 0)) {
        return array_map(function () {
            return 0;
        }, $kept);
    }

    $total = ($value === $all) ? $worth : min($worth, (int) pg_round_to_step((int) round($worth * ($value / $all)), $step));

    return pg_tax_spread($total, $kept, $step);
}

/**
 * Whether every unit of every part of the returned sets was kept: the goods
 * of the line did not come back at all. Pure.
 *
 * @param array $parts product id => quantity, kept_quantity
 * @return bool
 */
function pg_return_kept_whole(array $parts)
{
    $units = 0;

    foreach ($parts as $part) {
        if ((int) $part['kept_quantity'] < (int) $part['quantity']) {
            return false;
        }

        $units += (int) $part['quantity'];
    }

    return $units > 0;
}

/**
 * The prices of a returned set's parts: what each cost by itself at the sale
 * (order_item_components.unit_price) and what it costs today, both in the
 * order's currency.
 *
 * @param int   $order_item_id
 * @param int[] $product_ids
 * @return array product id => sold, today
 */
function pg_return_kept_part_prices($order_item_id, array $product_ids)
{
    $prices = array();
    $ids = array_filter(array_unique(array_map('intval', $product_ids)));

    foreach ($ids as $id) {
        $prices[$id] = array('sold' => 0, 'today' => 0);
    }

    if (!$ids) {
        return $prices;
    }

    if (pg_schema_has('order_item_components', 'unit_price')) {
        foreach ((array) db_items("SELECT product_id, MAX(unit_price) AS unit_price FROM order_item_components
            WHERE order_item_id = '" . (int) $order_item_id . "'
            GROUP BY product_id") as $row) {
            if (isset($prices[(int) $row['product_id']])) {
                $prices[(int) $row['product_id']]['sold'] = (int) $row['unit_price'];
            }
        }
    }

    if (min(array_column($prices, 'sold')) > 0) {
        return $prices;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundles.php');

    $order = db_item("SELECT orders.* FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        WHERE order_items.id = '" . (int) $order_item_id . "'
        LIMIT 1");

    foreach ((array) db_items("SELECT id, price FROM products WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        $prices[(int) $row['id']]['today'] = pg_bundle_part_unit_price((int) $row['price'], $order);
    }

    return $prices;
}

/**
 * What each part of a returned set takes off the refund, for the rows
 * pg_return_stock_parts_write() is about to write.
 *
 * @param int   $return_id
 * @param int   $order_item_id
 * @param array $values pg_return_stock_part_values()
 * @return array product id => kept_amount
 */
function pg_return_kept_of_values($return_id, $order_item_id, array $values)
{
    if (array_sum(array_column($values, 'kept_quantity')) <= 0) {
        return array_fill_keys(array_keys($values), 0);
    }

    $return = pg_return_load((int) $return_id);
    $order = $return ? db_item("SELECT * FROM orders WHERE id = '" . (int) $return['order_id'] . "'") : null;

    if (!$order) {
        return array_fill_keys(array_keys($values), 0);
    }

    $figures = pg_return_refund_figures((int) $return['id'], pg_order_in_move($order), pg_return_refund_quantities($return));

    foreach (pg_return_kept_part_prices($order_item_id, array_keys($values)) as $product_id => $price) {
        $values[$product_id] += $price;
    }

    $amounts = pg_return_kept_amounts($figures['worth']((int) $order_item_id), $values, $figures['step']);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    // What went back for the return already, an exchange order it paid included.
    $given = (((int) ($return['refunded_at'] ?? 0) > 0) ? (int) ($return['refund_amount'] ?? 0) : 0)
        + pg_order_return_paid_now((int) ($return['exchange_order_id'] ?? 0));

    if ($given <= 0) {
        return $amounts;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    $rows = pg_return_stock_part_rows(array($return['id']))[(int) $return['id']] ?? array();
    $left_out = (int) $figures['estimate'] - $given
        + pg_return_later_of_return((int) $order['id'], (int) $return['id'], $figures['step'])['amount'];

    foreach (array_diff_key($rows, array((int) $order_item_id => true)) as $parts) {
        $left_out -= array_sum(array_column($parts, 'kept_amount'));
    }

    return pg_return_kept_after_refund($amounts, $values, $rows[(int) $order_item_id] ?? array(), $left_out, $figures['step']);
}

/**
 * What the kept parts of a set take off once the money of its return went
 * back: no more than that refund left out, since this is what a later return
 * of the parts gives back. Units that did not change keep their amounts. Pure.
 *
 * @param array $amounts  pg_return_kept_amounts() of what is said now
 * @param array $values   product id => kept_quantity, as said now
 * @param array $stored   product id => kept_quantity, kept_amount as they stand
 * @param int   $left_out what the refund left out of the return's worth, minor units
 * @param int   $step     the currency's smallest unit in hundredths
 * @return array product id => amount
 */
function pg_return_kept_after_refund(array $amounts, array $values, array $stored, $left_out, $step = 1)
{
    $changed = array_filter(array_keys($values), function ($product_id) use ($values, $stored) {
        return !isset($stored[$product_id]) || ((int) $stored[$product_id]['kept_quantity'] !== (int) $values[$product_id]['kept_quantity']);
    });

    if (!$changed) {
        return array_map(function ($product_id) use ($stored) {
            return (int) $stored[$product_id]['kept_amount'];
        }, array_combine(array_keys($values), array_keys($values)));
    }

    $left_out = max(0, (int) $left_out);

    return (array_sum($amounts) > $left_out) ? pg_tax_spread($left_out, $amounts, $step) : $amounts;
}

/**
 * What the kept parts of a return take off once what its exchange order takes
 * of it changed: no more than that leaves out. A line of which a part came
 * back and was settled since keeps its amounts, as that part gave what they
 * said then. Pure.
 *
 * @param array $natural  order item id => product id => amount, what the kept
 *                        units come to (pg_return_kept_amounts())
 * @param array $stored   order item id => product id => amount, as they stand
 * @param int[] $settled  the lines (order item ids) that keep their amounts
 * @param int   $left_out what the exchange order and the refund leave out of
 *                        the return's worth, minor units
 * @param int   $step     the currency's smallest unit in hundredths
 * @return array order item id => product id => amount, only what changes
 */
function pg_return_kept_anew(array $natural, array $stored, array $settled, $left_out, $step = 1)
{
    $changed = array();

    foreach (array_intersect_key($stored, array_fill_keys($settled, true)) as $amounts) {
        $left_out -= array_sum($amounts);
    }

    foreach (array_diff_key($natural, array_fill_keys($settled, true)) as $item_id => $amounts) {
        $most = max(0, (int) $left_out);
        $amounts = (array_sum($amounts) > $most) ? pg_tax_spread($most, $amounts, $step) : $amounts;
        $left_out -= array_sum($amounts);

        if ($amounts != ($stored[$item_id] ?? array())) {
            $changed[$item_id] = $amounts;
        }
    }

    return $changed;
}

/**
 * An exchange order was cancelled or restored: the parts the buyer kept of
 * the return that paid it are worth what the order leaves of the return now.
 * Made before the goods came back, the order had taken their part as well;
 * cancelled, the return would give that part back though the buyer has it.
 * A return whose return invoice stands gives what that paper credits.
 *
 * The return reads as changed either way: its answer in the API names the
 * exchange order only while that one stands.
 *
 * @param int $order_id the exchange order
 * @return int returns whose amounts changed
 */
function pg_return_kept_exchange_changed($order_id)
{
    if (((int) $order_id <= 0) || !pg_schema_has('order_returns', 'exchange_order_id')) {
        return 0;
    }

    db("UPDATE order_returns SET id = id" . pg_return_touch_sql() . " WHERE exchange_order_id = '" . (int) $order_id . "'");

    if (!pg_return_stock_parts_ready()) {
        return 0;
    }

    $count = 0;

    foreach ((array) db_values("SELECT DISTINCT order_returns.id FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
        WHERE (order_returns.exchange_order_id = '" . (int) $order_id . "') AND (order_return_items.quantity > 0)
            AND (order_return_item_parts.kept_quantity > 0)") as $return_id) {
        $changed = pg_return_kept_of_exchange((int) $return_id)['changed'];

        foreach ($changed as $item_id => $amounts) {
            foreach ($amounts as $product_id => $amount) {
                db("UPDATE order_return_item_parts
                    INNER JOIN order_return_items ON order_return_items.id = order_return_item_parts.return_item_id
                    SET order_return_item_parts.kept_amount = '" . (int) $amount . "'
                    WHERE (order_return_items.return_id = '" . (int) $return_id . "') AND (order_return_items.order_item_id = '" . (int) $item_id . "')
                        AND (order_return_item_parts.product_id = '" . (int) $product_id . "')");
            }
        }

        if ($changed) {
            $count++;
        }
    }

    return $count;
}

/**
 * What an exchange order leaves the kept parts of the return that paid it.
 *
 * @param int $return_id
 * @return array changed (pg_return_kept_anew()), worth (what the returned
 *               sets come to), later (what kept parts that came back since
 *               gave of it)
 */
function pg_return_kept_of_exchange($return_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    $none = array('changed' => array(), 'worth' => 0, 'later' => 0);
    $return = pg_return_load((int) $return_id);
    $order = $return ? db_item("SELECT * FROM orders WHERE id = '" . (int) $return['order_id'] . "'") : null;

    if (!$order) {
        return $none;
    }

    $figures = pg_return_refund_figures((int) $return['id'], pg_order_in_move($order), pg_return_refund_quantities($return));

    if ($figures['credited'] !== null) {
        return $none;
    }

    $natural = array();
    $stored = array();
    $settled = array();
    $later = 0;
    $states = pg_return_later_of_order((int) $order['id']);

    foreach (pg_return_stock_part_rows(array($return['id']))[(int) $return['id']] ?? array() as $item_id => $parts) {
        if (array_sum(array_column($parts, 'kept_quantity')) <= 0) {
            continue;
        }

        foreach (pg_return_kept_part_prices($item_id, array_keys($parts)) as $product_id => $price) {
            $parts[$product_id] += $price;
        }

        $natural[$item_id] = pg_return_kept_amounts($figures['worth']((int) $item_id), $parts, $figures['step']);
        $stored[$item_id] = array_map('intval', array_column($parts, 'kept_amount', 'product_id'));

        foreach (array_intersect_key($states[$item_id] ?? array(), $parts) as $state) {
            foreach ($state['later'] as $later_id => $one) {
                if (($one['refunded_at'] > 0) && ($one['paid'] > 0)) {
                    $settled[] = $item_id;
                    $later += pg_return_later_worth($state, $later_id, $figures['step']);
                }
            }
        }
    }

    $given = (((int) ($return['refunded_at'] ?? 0) > 0) ? (int) ($return['refund_amount'] ?? 0) : 0)
        + pg_order_return_paid_now((int) ($return['exchange_order_id'] ?? 0));

    return array(
        'changed' => pg_return_kept_anew($natural, $stored, array_unique($settled), (int) $figures['estimate'] - $given, $figures['step']),
        'worth'   => (int) $figures['estimate'],
        'later'   => $later,
    );
}

/**
 * Returned sets whose buyer kept something, as pieces of their order lines:
 * those of the order's refunded returns, the oldest refund first, or of one
 * return alone. A kept part that came back since is still one of them: what it
 * gave back is pg_return_later_given().
 *
 * @param int  $order_id
 * @param int  $return_id 0: every refunded return of the order
 * @param bool $received  with those whose goods are here and whose refund is
 *                        still to come, after the refunded ones
 * @return array order item id => list of quantity (returned sets), whole
 *               (nothing of them came back), kept (units), amount, parts (product id =>
 *               quantity, kept_quantity, kept_amount); a line without a kept
 *               part has its pieces too, with an amount of 0
 */
function pg_return_kept_pieces($order_id, $return_id = 0, $received = false)
{
    $pieces = array();

    if (!pg_return_stock_parts_ready()) {
        return $pieces;
    }

    $rows = (array) db_items("SELECT order_return_items.return_id, order_return_items.order_item_id, order_return_items.quantity
        FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE (order_returns.order_id = '" . (int) $order_id . "')
            AND (order_return_items.quantity > 0)
            AND " . (((int) $return_id > 0) ? "(order_returns.id = '" . (int) $return_id . "')"
                : ("((order_returns.refunded_at > 0)" . ($received ? " OR (order_returns.status IN ('received', 'closed') AND (order_returns.received_at > 0))" : "") . ")")) . "
        ORDER BY (order_returns.refunded_at = 0), order_returns.refunded_at, order_returns.id, order_return_items.id");
    $parts = pg_return_stock_part_rows(array_column($rows, 'return_id'));

    foreach ($rows as $row) {
        $of_line = $parts[(int) $row['return_id']][(int) $row['order_item_id']] ?? array();
        $pieces[(int) $row['order_item_id']][] = array(
            'quantity' => (int) $row['quantity'],
            'whole'    => pg_return_kept_whole($of_line),
            'kept'     => array_sum(array_column($of_line, 'kept_quantity')),
            'amount'   => array_sum(array_column($of_line, 'kept_amount')),
            'parts'    => $of_line,
        );
    }

    return $pieces;
}

/**
 * What was kept of $count units of an order line, the first $from units
 * having gone back before: the pieces are laid one after another, those of
 * which nothing came back last, since no return invoice carries them. A piece
 * taken in part gives its share. Pure.
 *
 * @param array     $pieces one line's of pg_return_kept_pieces()
 * @param float|int $from
 * @param float|int $count
 * @param int       $step
 * @return array amount, whole (units of which nothing came back), parts
 *               (product id => units, amount; only the kept ones)
 */
function pg_return_kept_over(array $pieces, $from, $count, $step = 1)
{
    $kept = array('amount' => 0, 'whole' => 0, 'parts' => array());
    $start = 0;
    $end = (float) $from + (float) $count;
    $came = array_filter($pieces, function ($piece) {
        return empty($piece['whole']);
    });

    foreach (array_merge($came, array_filter($pieces, function ($piece) {
        return !empty($piece['whole']);
    })) as $piece) {
        $units = (float) $piece['quantity'];
        $over = min($end, $start + $units) - max((float) $from, $start);
        $start += $units;

        if (($over <= 0.00001) || ($units <= 0)) {
            continue;
        }

        $share = min(1, $over / $units);
        $amounts = array();

        foreach ($piece['parts'] as $product_id => $part) {
            if ((int) $part['kept_quantity'] > 0) {
                $amounts[$product_id] = (int) $part['kept_amount'];
            }
        }

        if (($share < 0.99999) && (array_sum($amounts) > 0)) {
            $amounts = pg_tax_spread((int) pg_round_to_step((int) round(array_sum($amounts) * $share), $step), $amounts, $step);
        }

        foreach ($amounts as $product_id => $amount) {
            $before = $kept['parts'][$product_id] ?? array('units' => 0, 'amount' => 0);
            $kept['parts'][$product_id] = array(
                'units'  => $before['units'] + (int) round($piece['parts'][$product_id]['kept_quantity'] * $share),
                'amount' => $before['amount'] + $amount,
            );
            $kept['amount'] += $amount;
        }

        $kept['whole'] += !empty($piece['whole']) ? $over : 0;
    }

    return $kept;
}

/**
 * The kept parts of a return with what each takes off its refund, one entry
 * a part of a line, for the return's screen, the API and the assistant.
 *
 * @param int $order_id
 * @param int $return_id
 * @return array amount (all of them), whole (order item id => amount, the
 *               lines of which nothing came back), parts (list of
 *               order_item_id, product_id, name, units, amount)
 */
function pg_return_kept_of_return($order_id, $return_id)
{
    $kept = array('amount' => 0, 'whole' => array(), 'parts' => array());

    foreach (((int) $return_id > 0) ? pg_return_kept_pieces($order_id, $return_id) : array() as $item_id => $pieces) {
        foreach ($pieces as $piece) {
            $kept['amount'] += $piece['amount'];

            if ($piece['whole']) {
                $kept['whole'][$item_id] = $piece['amount'];
            }

            foreach ($piece['parts'] as $product_id => $part) {
                if ($part['kept_quantity'] > 0) {
                    $kept['parts'][] = array('order_item_id' => $item_id, 'product_id' => $product_id, 'units' => $part['kept_quantity'], 'amount' => $part['kept_amount']);
                }
            }
        }
    }

    $names = pg_return_kept_names(array_column($kept['parts'], 'product_id'), $order_id);

    foreach ($kept['parts'] as $index => $part) {
        $kept['parts'][$index]['name'] = $names[$part['product_id']];
    }

    return $kept;
}

/**
 * The names the parts of an order's sets are written with: those they were
 * sold under (pg_order_part_name()).
 *
 * @param int[] $product_ids
 * @param int   $order_id
 * @return array product id => name, plain text
 */
function pg_return_kept_names(array $product_ids, $order_id)
{
    $ids = array_filter(array_unique(array_map('intval', $product_ids)));
    $names = array();

    if (!$ids) {
        return $names;
    }

    // A set sold before its contents were kept has no row here.
    $titles = !pg_order_part_title_ready() ? array() : array_column((array) db_items("SELECT order_item_components.product_id, order_item_components.product_title
        FROM order_item_components
        INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (order_item_components.product_title != '')
            AND (order_item_components.product_id IN (" . implode(',', $ids) . "))"), 'product_title', 'product_id');
    $products = array_column((array) db_items("SELECT id, name, short_description FROM products WHERE id IN (" . implode(',', $ids) . ")"), null, 'id');

    foreach ($ids as $id) {
        $names[$id] = pg_order_part_name($titles[$id] ?? ($products[$id]['short_description'] ?? ''), $products[$id]['name'] ?? '');
    }

    return $names;
}

/**
 * The kept parts of a line as every text names them: the return invoice, the
 * e-mails and My Account. Pure.
 *
 * @param array $parts list of units, name
 * @return string "1 × Mug, 2 × Tea", '' for none; plain text
 */
function pg_return_kept_list(array $parts)
{
    return implode(', ', array_map(function ($part) {
        return (int) $part['units'] . ' × ' . (string) $part['name'];
    }, $parts));
}

/**
 * Returns whose lines say what came back of a set. One read for the parts of
 * any number of returns, and one for the names of a return with a kept part.
 *
 * @param array $returns rows with id, order_id and items (order_item_id)
 * @return array the same rows, keys kept; a set staff have said something of
 *               has parts (list of pg_return_stock_part_rows()), and where
 *               the buyer kept some of it kept (list of product_id, units,
 *               name) and kept_whole (nothing of it came back)
 */
function pg_return_rows_parts(array $returns)
{
    $rows = $returns ? pg_return_stock_part_rows(array_column($returns, 'id')) : array();

    foreach ($returns as $key => $return) {
        $of_return = $rows[(int) $return['id']] ?? array();
        $kept = array();

        foreach ($of_return as $item_id => $parts) {
            $kept[$item_id] = array_filter($parts, function ($part) {
                return $part['kept_quantity'] > 0;
            });
        }

        $kept = array_filter($kept);
        $names = $kept ? pg_return_kept_names(array_merge(...array_map('array_keys', array_values($kept))), $return['order_id']) : array();

        foreach ($of_return ? (array) ($return['items'] ?? array()) : array() as $index => $item) {
            $id = (int) $item['order_item_id'];

            if (isset($of_return[$id])) {
                $returns[$key]['items'][$index]['parts'] = array_values($of_return[$id]);
            }

            if (isset($kept[$id])) {
                $returns[$key]['items'][$index]['kept_whole'] = pg_return_kept_whole($of_return[$id]);
                $returns[$key]['items'][$index]['kept'] = array_values(array_map(function ($part) use ($names) {
                    return array('product_id' => $part['product_id'], 'units' => $part['kept_quantity'], 'name' => $names[$part['product_id']]);
                }, $kept[$id]));
            }
        }
    }

    return $returns;
}

/**
 * A line's kept parts, and those that come back later, named in the language
 * held at the moment, as its own name is (pg_tr_data_text()).
 *
 * @param array $line a line of pg_return_rows_parts()
 * @return array the same line
 */
function pg_return_kept_translated(array $line)
{
    foreach (array('kept', 'coming') as $list) {
        foreach ($line[$list] ?? array() as $index => $part) {
            $line[$list][$index]['name'] = (string) pg_tr_data_text((string) $part['name']);
        }
    }

    return $line;
}

/**
 * The share of each returned line the buyer kept, by value: 1 for a line of
 * which nothing came back.
 *
 * @param int $order_id
 * @param int $return_id
 * @return array order item id => 0..1, only the lines with a kept part
 */
function pg_return_kept_shares($order_id, $return_id)
{
    if ((int) $return_id <= 0) {
        return array();
    }

    $shares = array();
    $figures = null;
    $of_lines = pg_return_kept_pieces($order_id, (int) $return_id);

    foreach ($of_lines as $item_id => $pieces) {
        $amount = array_sum(array_column($pieces, 'amount'));

        if ($pieces[0]['whole'] || ($amount <= 0)) {
            $shares += $pieces[0]['whole'] ? array($item_id => 1.0) : array();
            continue;
        }

        if ($figures === null) {
            $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");
            $figures = pg_return_refund_figures((int) $return_id, pg_order_in_move($order), array_map(function ($of_line) {
                return array_sum(array_column($of_line, 'quantity'));
            }, $of_lines));
        }

        $worth = $figures['worth']($item_id);
        $shares[$item_id] = ($worth > 0) ? min(1.0, $amount / $worth) : 0.0;
    }

    return $shares;
}

/**
 * How many units of each order line a return holds. A line of which only a
 * kept part comes back (pg_return_later_items()) has none. Pure.
 *
 * @param array $return pg_return_load()
 * @return array order item id => quantity
 */
function pg_return_refund_quantities(array $return)
{
    $quantities = array();

    foreach ($return['items'] as $item) {
        if ((int) $item['quantity'] <= 0) {
            continue;
        }

        $quantities[(int) $item['order_item_id']] = ($quantities[(int) $item['order_item_id']] ?? 0) + (int) $item['quantity'];
    }

    return $quantities;
}

/**
 * What returned units of an order come to, before a kept part is taken off:
 * the figure the order screen's refund has for the same lines
 * (erp_order_refund_rest()), or pg_return_refund_estimate() where the lines
 * cannot be read or matched. Earlier refunds of the order are counted, the
 * return's own is not.
 *
 * @param int   $return_id  left out of the earlier refunds, 0 for none
 * @param array $order      the orders row, pg_order_in_move()
 * @param array $quantities order item id => quantity
 * @return array lines (order item id => row, as the estimate takes them),
 *               step, source (erp_order_refund_lines(), null), map
 *               (pg_return_erp_line_map(), null), estimate, erp (invoice_id,
 *               invoice_number, quantities; empty once the return has its
 *               return invoice), credited (what that invoice credits for
 *               the return, kept parts off; null without one), worth (order
 *               item id => what the units of that line alone come to)
 */
function pg_return_refund_figures($return_id, array $order, array $quantities)
{
    $order_id = (int) $order['id'];
    $rows = db_items(
        "SELECT order_items.id, order_items.product_id, order_items.price, order_items.quantity, order_items.tax_total,
            " . (pg_schema_has('order_items', 'tax_rate') ? "order_items.tax_rate," : "") . " products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "') AND (order_items.saved_for_later = 0)
        ORDER BY order_items.id");
    $lines = array();
    $products = array();

    foreach ($rows as $row) {
        $lines[(int) $row['id']] = $row + array('donation' => ($row['selection_type'] === 'donation'));
        $products[(int) $row['id']] = (int) $row['product_id'];
    }

    $lines = pg_order_discount_order_lines($lines, $order_id);
    $step = pg_order_money_step($order_id);
    $earlier = pg_return_refunded_quantities($order_id, (int) $return_id);
    $of = function (array $units) use ($lines, $order, $step, $earlier) {
        return pg_return_refund_estimate($lines, $units, isset($order['discount']) ? (int) $order['discount'] : 0, $step,
            (int) ($order['tax'] ?? 0), $earlier, $order['prices_include_tax'] ?? 0);
    };
    $figures = array(
        'lines'    => $lines,
        'step'     => $step,
        'source'   => null,
        'map'      => null,
        'estimate' => $of($quantities),
        'credited' => null,
        'erp'      => array('invoice_id' => 0, 'invoice_number' => '', 'quantities' => array()),
    );
    $built = array('error' => 'none', 'lines' => array());

    // The order screen prices its refund by lines on the same lines: figures
    // of another kind left a cent or two of an order given back by both.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_lines.php');

    if (pg_order_refund_erp_on() || pg_schema_has('order_refunds', 'notes')) {
        $source = pg_order_refund_lines($order_id, (int) $return_id);
        $map = ($source !== null) ? pg_return_erp_line_map($products, $source) : null;
        $figures['source'] = $source;
        $figures['map'] = $map;
        $chosen = array();
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_invoice_found.php');
        // The document stands already: the refund that follows it, after a
        // cancelled exchange, gives what it credits.
        $paper = (is_array($source) && ($source['source'] === 'invoice')) ? pg_return_invoice_paper($return_id, $source) : null;
        $figures['credited'] = ($paper !== null) ? pg_return_invoice_credit($paper) : null;

        foreach ($quantities as $item_id => $count) {
            if (($map === null) || !isset($map[$item_id])) {
                $chosen = array();
                break;
            }

            $chosen[$map[$item_id]] = $count;
        }

        if (!empty($chosen)) {
            $built = erp_order_refund_rest($source, $chosen);

            if ($built['error'] === '') {
                $figures['estimate'] = (int) $built['amount'];

                if (($source['source'] === 'invoice') && ($paper === null)) {
                    $figures['erp'] = array(
                        'invoice_id'     => (int) $source['invoice_id'],
                        'invoice_number' => (string) $source['invoice_number'],
                        'quantities'     => $built['quantities'],
                    );
                }
            }
        }
    }

    $figures['worth'] = function ($item_id) use ($figures, $built, $quantities, $of) {
        $line = $figures['map'][$item_id] ?? 0;

        return (($built['error'] === '') && isset($built['lines'][$line]))
            ? max(0, (int) $built['lines'][$line])
            : $of(array($item_id => $quantities[$item_id] ?? 0));
    };

    return $figures;
}
