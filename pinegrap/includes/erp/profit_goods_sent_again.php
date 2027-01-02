<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the goods sent again in the profit and loss report: what the orders
 * made at no price by "Send again" (orders.follows_kind = resend_*) took out
 * of the stock. No invoice waits for such an order, so nothing else holds
 * its cost. Read from what is stored whenever the report is; nothing is
 * booked.
 *
 * - The units are those the order's lines hold as taken from stock
 *   (stock_taken, a set by its parts): a cancel that put them back lowers
 *   them, goods taken later for an order that waited raise them. The month is
 *   the one of the stock move; on a site without stock locations, which keeps
 *   no moves, the month of the order.
 * - A product whose stock is not tracked took none: its units are those of the
 *   order's line, as an ordinary sale without an invoice counts them
 *   (erp_profit_order_lines()): in the month of the order, less the units
 *   given back before they were sent, none on a cancelled order.
 * - Units a return brought back fit for sale come off in the month they were
 *   received. A unit thrown away, or never sent back, stays: its cost is
 *   here, so the goods lost leave the order out
 *   (includes/erp/profit_goods_lost.php).
 * - An order with an issued invoice is left out: the cost of goods sold holds
 *   it then. The orders without an invoice the report can count leave these
 *   orders out as well (erp_profit_order_open_sql()).
 *
 * All at the average cost of today, or without one at the buy price a supplier
 * feed gives today (erp_profit_supplier_units()), but for a set's part, which
 * has none as on the order's Profit card; in the base currency's smallest
 * unit, whatever the order's currency. Nothing before the day the books start.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_cost.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/books_start.php');

/** Orders the statement names one by one; the rest share a row. */
define('ERP_PROFIT_SENT_AGAIN_ROWS', 50);

/**
 * The orders whose cost stands in the line, as a condition over orders.
 *
 * @return string
 */
function erp_profit_goods_sent_again_sql()
{
    if (!pg_schema_has('orders', 'follows_order_id') || !pg_schema_has('order_items', 'stock_taken')) {
        return '(1 = 0)';
    }

    return "((orders.follows_order_id > 0) AND " . erp_order_sent_again_sql('orders') . " AND NOT " . erp_order_before_books_sql('orders')
        . (!waf_table_has_column('orders', 'erp_invoice_id') ? '' : " AND NOT EXISTS (SELECT 1 FROM erp_invoices
            WHERE erp_invoices.id = orders.erp_invoice_id AND erp_invoices.status NOT IN ('draft', 'cancelled'))") . ')';
}

/**
 * What the goods sent again in a period are worked out from.
 *
 * @param string $from Y-m-d
 * @param string $to   Y-m-d
 * @return array orders, taken, moves, back, start, end: erp_profit_goods_sent_again_fold()'s
 */
function erp_profit_goods_sent_again_read($from, $to)
{
    $start = (int) strtotime($from . ' 00:00:00');
    $end = (int) strtotime($to . ' 23:59:59');
    $orders = array();
    $taken = array();
    $moves = array();
    $back = array();
    $where = erp_profit_goods_sent_again_sql();

    if (($where !== '(1 = 0)') && erp_stock_ready()) {
        // An order of an earlier month can have taken or given back goods in
        // this one, so all up to the end are read; there are few of them.
        foreach ((array) db_items("SELECT orders.id, orders.order_number, orders.order_date FROM orders
            WHERE " . $where . " AND (orders.order_date <= " . $end . ")
            ORDER BY orders.order_date, orders.id") as $order) {
            $orders[(int) $order['id']] = $order;
        }

        foreach (array_chunk(array_keys($orders), 500) as $ids) {
            $part = array_intersect_key($orders, array_flip($ids));
            $units = erp_profit_goods_sent_again_taken($ids);
            $moves += erp_profit_goods_sent_again_moves($part, $units);
            $taken += erp_profit_goods_sent_again_untracked($ids, $units);
            $back += erp_profit_goods_sent_again_back($ids);
        }
    }

    return array('orders' => $orders, 'taken' => $taken, 'moves' => $moves, 'back' => $back, 'start' => $start, 'end' => $end);
}

/**
 * The units these orders' lines hold as taken from stock, a set by its parts.
 *
 * @param int[] $ids order ids, not empty
 * @return array order id => product id => units, cost (of one, 0: not known),
 *               part (some of them are in a set)
 */
function erp_profit_goods_sent_again_taken(array $ids)
{
    $taken = array();
    $tables = array('order_items');

    if (pg_schema_has('order_item_components', 'stock_taken')) {
        $tables[] = 'order_item_components';
    }

    foreach ($tables as $table) {
        foreach ((array) db_items("SELECT line.order_id, line.product_id, SUM(line.stock_taken) AS units,
                MAX(COALESCE(" . pg_stock_cost_sql('avg_cost', 'erp_product_costs') . ", 0)) AS cost
            FROM " . $table . " line
            LEFT JOIN erp_product_costs ON erp_product_costs.product_id = line.product_id
            WHERE line.order_id IN (" . implode(',', array_map('intval', $ids)) . ") AND line.stock_taken > 0
            GROUP BY line.order_id, line.product_id") as $row) {
            $order_id = (int) $row['order_id'];
            $product_id = (int) $row['product_id'];
            $taken[$order_id][$product_id] = array(
                'units' => ($taken[$order_id][$product_id]['units'] ?? 0) + (int) $row['units'],
                'cost' => pg_stock_cost_number($row['cost']),
                'part' => ($table === 'order_item_components') || !empty($taken[$order_id][$product_id]['part']),
            );
        }
    }

    return $taken;
}

/**
 * The units of the products whose stock is not tracked, beside the ones taken
 * from stock: what erp_profit_order_lines() counts of an order's line, a set
 * by its parts. A product the order did take from stock was tracked then and
 * is counted by that alone.
 *
 * @param int[] $ids   order ids, not empty
 * @param array $taken erp_profit_goods_sent_again_taken()
 * @return array $taken with order id => product id => units 0, cost, part,
 *               sold (units), costless ('' or erp_profit_costless_kind())
 */
function erp_profit_goods_sent_again_untracked(array $ids, array $taken)
{
    $sets = pg_schema_has('order_item_components');
    $lines = array();
    $products = array();

    foreach ((array) db_items("SELECT line.id, line.order_id, " . ($sets
            ? "COALESCE(part.product_id, line.product_id) AS product_id, COALESCE(part.quantity, 1) AS each_set, part.product_id AS part_id"
            : "line.product_id, 1 AS each_set, NULL AS part_id") . "
        FROM order_items line
        INNER JOIN orders ON orders.id = line.order_id" . ($sets ? "
        LEFT JOIN order_item_components part ON part.order_item_id = line.id" : '') . "
        LEFT JOIN products ON products.id = " . ($sets ? "COALESCE(part.product_id, line.product_id)" : "line.product_id") . "
        WHERE line.order_id IN (" . implode(',', array_map('intval', $ids)) . ") AND line.product_id > 0 AND line.saved_for_later = 0
            AND COALESCE(products.inventory, 0) <> 1 AND " . erp_order_billable_sql('orders.status')) as $row) {
        if (!isset($taken[(int) $row['order_id']][(int) $row['product_id']])) {
            $lines[(int) $row['order_id']][(int) $row['id']][] = $row;
            $products[(int) $row['product_id']] = array('cost' => 0, 'costless' => '');
        }
    }

    if (!$lines) {
        return $taken;
    }

    foreach (array_chunk(array_keys($products), 500) as $chunk) {
        foreach ((array) db_items("SELECT product_id, " . pg_stock_cost_sql('avg_cost', 'erp_product_costs') . " AS cost
            FROM erp_product_costs WHERE product_id IN (" . implode(',', $chunk) . ")") as $row) {
            $products[(int) $row['product_id']]['cost'] = pg_stock_cost_number($row['cost']);
        }
    }

    foreach (erp_profit_costless_products(array_keys($products)) as $product_id => $kind) {
        $products[$product_id]['costless'] = $kind;
    }

    // A gift card and what is paid on for the customer cost the shop nothing.
    foreach (erp_profit_order_lines('', '', array_keys($lines)) as $line) {
        if ($line['gift_card'] || $line['on_behalf'] || ($line['quantity'] <= 0)) {
            continue;
        }

        foreach ($lines[$line['order_id']][$line['order_item_id']] ?? array() as $row) {
            $product_id = (int) $row['product_id'];
            $entry = $taken[$line['order_id']][$product_id] ?? ($products[$product_id] + array('units' => 0, 'sold' => 0));
            $entry['part'] = !empty($entry['part']) || ($row['part_id'] !== null);
            $entry['sold'] += (int) round($line['quantity'] * max(1, (int) $row['each_set']));
            $taken[$line['order_id']][$product_id] = $entry;
        }
    }

    return $taken;
}

/**
 * The stock moves of these orders, oldest first. Their reference has no
 * index, so the products are named with it.
 *
 * @param array $orders order id => id, order_number, order_date
 * @param array $taken  erp_profit_goods_sent_again_taken()
 * @return array order id => product id => list of at, delta
 */
function erp_profit_goods_sent_again_moves(array $orders, array $taken)
{
    $moves = array();
    $products = array();
    $numbers = array();

    foreach ($taken as $order_id => $units) {
        $products += $units;
        $numbers[(string) $orders[$order_id]['order_number']] = $order_id;
    }

    if (!$products || !pg_stock_has_locations()) {
        return $moves;
    }

    $refs = array_map(function ($number) {
        return "'" . escape((string) $number) . "'";
    }, array_keys($numbers));
    $since = min(array_map('intval', array_column($orders, 'order_date')));

    // An order is completed, cancelled and restored under these reasons.
    foreach (array_chunk(array_keys($products), 500) as $chunk) {
        foreach ((array) db_items("SELECT product_id, ref, delta, created_at FROM stock_moves
            WHERE product_id IN (" . implode(',', array_map('intval', $chunk)) . ") AND created_at >= " . $since . "
                AND reason IN ('checkout', 'panel', 'cancel') AND ref IN (" . implode(',', $refs) . ")
            ORDER BY created_at, id") as $row) {
            if (isset($numbers[(string) $row['ref']])) {
                $moves[$numbers[(string) $row['ref']]][(int) $row['product_id']][] = array('at' => (int) $row['created_at'], 'delta' => (int) $row['delta']);
            }
        }
    }

    return $moves;
}

/**
 * The units of these orders that came back fit for sale: what a return said
 * of its goods, less the unfit units (pg_return_goods_figures()).
 *
 * @param int[] $ids order ids, not empty
 * @return array order id => product id => list of at, units, oldest first
 */
function erp_profit_goods_sent_again_back(array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php');

    if (!pg_return_stock_ready()) {
        return array();
    }

    $which = 'orders.id IN (' . implode(',', array_map('intval', $ids)) . ')';
    $rows = pg_return_stock_parts_ready();
    $sets = pg_bundles_ready();
    $head = "SELECT order_returns.id AS return_id, order_returns.order_id, order_returns.received_at, products.id AS product_id, ";
    $came = "
        FROM order_returns
        INNER JOIN orders ON orders.id = order_returns.order_id
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        INNER JOIN order_items ON order_items.id = order_return_items.order_item_id";
    $open = "
        WHERE (order_returns.status IN ('received', 'refunded', 'closed')) AND (order_returns.received_at > 0) AND (" . $which . ")
            AND (products.inventory = '1')" . ($sets ? " AND (products.bundle <> '1')" : '');
    $said = $open . " AND (order_return_items.fit_quantity IS NOT NULL)"
        . ($rows ? " AND NOT EXISTS (SELECT 1 FROM order_return_item_parts WHERE order_return_item_parts.return_item_id = order_return_items.id)" : '');

    $found = (array) db_items($head . "order_return_items.quantity AS units" . $came . "
        INNER JOIN products ON products.id = order_items.product_id" . $said . ($sets
            ? " AND NOT EXISTS (SELECT 1 FROM order_item_components WHERE order_item_components.order_item_id = order_items.id)" : ''));

    if ($sets) {
        $found = array_merge($found, (array) db_items($head . "order_return_items.quantity * GREATEST(1, order_item_components.quantity) AS units" . $came . "
            INNER JOIN order_item_components ON order_item_components.order_item_id = order_items.id
            INNER JOIN products ON products.id = order_item_components.product_id" . $said));
    }

    if ($rows) {
        $found = array_merge($found, (array) db_items($head . "order_return_item_parts.quantity - order_return_item_parts.kept_quantity AS units" . $came . "
            INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
            INNER JOIN products ON products.id = order_return_item_parts.product_id" . $open . " AND (order_return_item_parts.fit_quantity IS NOT NULL)"));
    }

    if (!$found) {
        return array();
    }

    $fit = array();

    foreach ($found as $row) {
        $key = (int) $row['return_id'] . ':' . (int) $row['product_id'];
        $fit[$key] = $fit[$key] ?? array('order_id' => (int) $row['order_id'], 'product_id' => (int) $row['product_id'], 'at' => (int) $row['received_at'], 'units' => 0);
        $fit[$key]['units'] += max(0, (int) $row['units']);
    }

    foreach (pg_return_goods_figures(0, false, $which)['lines'] as $line) {
        $key = $line['return_id'] . ':' . $line['product_id'];

        if (isset($fit[$key])) {
            $fit[$key]['units'] -= $line['units'];
        }
    }

    usort($fit, function ($a, $b) {
        return $a['at'] <=> $b['at'];
    });
    $back = array();

    foreach ($fit as $row) {
        if ($row['units'] > 0) {
            $back[$row['order_id']][$row['product_id']][] = array('at' => $row['at'], 'units' => $row['units']);
        }
    }

    return $back;
}

/**
 * When the units still out left the stock: a cancel gives back the ones that
 * left last. Units no move tells of left on the day of the order. Pure.
 *
 * @param int   $units the units the lines hold as taken
 * @param array $moves list of at, delta, oldest first
 * @param int   $at    the order's date
 * @return array list of at, units
 */
function erp_profit_goods_sent_again_left($units, array $moves, $at)
{
    $out = array();

    foreach ($moves as $move) {
        if ($move['delta'] < 0) {
            $out[] = array('at' => (int) $move['at'], 'units' => -(int) $move['delta']);
            continue;
        }

        $back = (int) $move['delta'];

        while (($back > 0) && $out) {
            $last = array_pop($out);
            $rest = $last['units'] - $back;
            $back -= $last['units'];

            if ($rest > 0) {
                $out[] = array('at' => $last['at'], 'units' => $rest);
            }
        }
    }

    $left = array();
    $units = (int) $units;

    foreach ($out as $entry) {
        $entry['units'] = min($units, $entry['units']);
        $units -= $entry['units'];

        if ($entry['units'] > 0) {
            $left[] = $entry;
        }
    }

    if ($units > 0) {
        $left[] = array('at' => (int) $at, 'units' => $units);
    }

    return $left;
}

/**
 * The line's figures. Above 0 is a cost. Pure but for the time zone.
 *
 * @param array  $orders   order id => id, order_number, order_date
 * @param array  $taken    erp_profit_goods_sent_again_untracked()
 * @param array  $moves    erp_profit_goods_sent_again_moves()
 * @param array  $back     erp_profit_goods_sent_again_back()
 * @param int    $start    the period's first second
 * @param int    $end      its last
 * @param string $currency the books' currency code
 * @param array  $suppliers erp_profit_supplier_units()
 * @return array months ('Y-m' => amount), total, uncosted (products of an
 *               order without a cost, counted as nothing), supplier (those
 *               costed at a supplier feed's price), zero_cost (services
 *               and digital products among them, which need none), orders (list
 *               of id, number, amount, uncosted; the period's, oldest first)
 */
function erp_profit_goods_sent_again_fold(array $orders, array $taken, array $moves, array $back, $start, $end, $currency, array $suppliers = array())
{
    $sent = array('months' => array(), 'total' => 0, 'uncosted' => 0, 'supplier' => 0, 'zero_cost' => 0, 'orders' => array());
    $step = pg_currency_minor_step($currency);

    foreach ($orders as $order_id => $order) {
        $months = array();
        $uncosted = 0;

        foreach ($taken[$order_id] ?? array() as $product_id => $product) {
            $units = array();
            $entries = erp_profit_goods_sent_again_left($product['units'], $moves[$order_id][$product_id] ?? array(), $order['order_date']);
            $out = $product['units'];

            // Never more back than is out.
            foreach ($back[$order_id][$product_id] ?? array() as $entry) {
                $fit = min($out, $entry['units']);
                $out -= $fit;
                $entries[] = array('at' => $entry['at'], 'units' => -$fit);
            }

            $entries[] = array('at' => (int) $order['order_date'], 'units' => $product['sold'] ?? 0);

            foreach ($entries as $entry) {
                if (($entry['at'] >= $start) && ($entry['at'] <= $end)) {
                    $month = date('Y-m', $entry['at']);
                    $units[$month] = ($units[$month] ?? 0) + $entry['units'];
                }
            }

            $units = array_filter($units);

            if ($units && ($product['cost'] <= 0) && empty($product['part']) && isset($suppliers[$product_id])) {
                $product['cost'] = pg_stock_cost_number($suppliers[$product_id] / 10000);
                $sent['supplier']++;
            }

            if ($units && ($product['cost'] <= 0)) {
                $costless = (string) ($product['costless'] ?? '');
                $uncosted += ($costless === '') ? 1 : 0;
                $sent['zero_cost'] += ($costless === 'service') ? 1 : 0;
                continue;
            }

            foreach ($units as $month => $count) {
                $months[$month] = ($months[$month] ?? 0) + pg_stock_cost_total($product['cost'], $count);
            }
        }

        if (!$months && ($uncosted === 0)) {
            continue;
        }

        $amount = 0;

        foreach ($months as $month => $cost) {
            $cost = (int) pg_round_to_step($cost, $step);
            $amount += $cost;
            $sent['months'][$month] = ($sent['months'][$month] ?? 0) + $cost;
        }

        $sent['total'] += $amount;
        $sent['uncosted'] += $uncosted;
        $sent['orders'][] = array('id' => (int) $order_id, 'number' => (string) $order['order_number'], 'amount' => $amount, 'uncosted' => $uncosted);
    }

    return $sent;
}

/**
 * The orders behind the line, for the screen and the workbook: one row each,
 * those past ERP_PROFIT_SENT_AGAIN_ROWS in one row.
 *
 * @param array $sent erp_profit_goods_sent_again_fold()
 * @return array list of id (0: the row of the rest), label, note ('' without
 *               one), amount
 */
function erp_profit_goods_sent_again_parts(array $sent)
{
    $parts = array();

    foreach (array_slice($sent['orders'], 0, ERP_PROFIT_SENT_AGAIN_ROWS) as $order) {
        $parts[] = array(
            'id' => $order['id'],
            'label' => lang(array('string' => 'Order #{var:1}', 'vars' => $order['number'])),
            'note' => ($order['uncosted'] > 0) ? lang(array('string' => '{var:1} product(s) with no cost known', 'vars' => $order['uncosted'])) : '',
            'amount' => $order['amount'],
        );
    }

    $rest = array_slice($sent['orders'], ERP_PROFIT_SENT_AGAIN_ROWS);

    if ($rest) {
        $parts[] = array(
            'id' => 0,
            'label' => lang(array('string' => '{var:1} more order(s)', 'vars' => count($rest))),
            'note' => '',
            'amount' => (int) array_sum(array_column($rest, 'amount')),
        );
    }

    return $parts;
}
