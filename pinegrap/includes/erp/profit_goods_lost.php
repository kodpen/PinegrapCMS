<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the goods lost in the profit and loss report: goods that left the
 * shop without a sale. Read from what is stored whenever the report is, so a
 * past month has the line too; nothing is booked.
 *
 * - Returns: the units a return said are not fit for sale, thrown away or
 *   kept at a location closed to sale, in the month the goods were received:
 *   "Lost on unfit goods" of the Returns screen (pg_return_goods_figures()).
 *   Units whose cost still stands in the cost of goods sold are taken off:
 *   the sale is in the report and no return invoice took its cost back, so
 *   they would be counted twice. An order without an invoice holds no cost of
 *   a unit given back before it was sent.
 * - Returns refunded without the goods (pg_return_goods_not_back()): every
 *   unit, in the month of the refund, less the same units whose cost still
 *   stands in the cost of goods sold.
 *   The units of an order whose goods were sent again at no price are in
 *   neither: the whole cost of what that order took is in a line of its own
 *   (includes/erp/profit_goods_sent_again.php).
 * - Stock counts: the differences of the counts applied, in the month they
 *   were applied, as the count's screen values them (stock_count_value.php).
 *   Pieces found lower the line.
 * - Short picks: the shelf counted while an order is packed, the only moves
 *   of the stock history with the reason "count".
 *
 * No other reason of the stock history counts (pg_stock_reasons()): sales,
 * cancellations, transfers and documents are not losses, and a stock figure
 * typed, imported or sent by another system is how a shop also enters a
 * delivery or a sale made elsewhere, so what it lost cannot be told apart.
 *
 * All at the average cost of today, as both screens work it out, in the base
 * currency's smallest unit. Returned goods without one are at the buy price a
 * supplier feed gives today, as their sale is (pg_return_goods_line_fed());
 * counts and short picks are not: what a feed's product holds at the default
 * location is the supplier's. Nothing before the day the books start counts:
 * the sales and purchases of that time are not in the report either.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_value.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit_goods_sent_again.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_kept_later.php');

/**
 * What the goods lost in a period are worked out from.
 *
 * @param string $from   Y-m-d
 * @param string $to     Y-m-d
 * @param bool   $orders the report counts the completed orders without an
 *                       invoice, their cost of goods included
 * @return array lines, counts, picks: erp_profit_goods_lost_fold()'s
 */
function erp_profit_goods_lost_read($from, $to, $orders)
{
    $start = max((int) strtotime($from . ' 00:00:00'), function_exists('erp_books_start_time') ? erp_books_start_time(erp_books_start_date()) : 0);
    $end = (int) strtotime($to . ' 23:59:59');
    $lines = array();
    $counts = array();
    $picks = array();

    if (($start <= $end) && function_exists('erp_stock_ready') && erp_stock_ready()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php');

        // The returns whose goods came back, and the ones refunded without them.
        $read = function ($from, $where, $to) {
            return array_merge(pg_return_goods_figures($from, true, $where, $to)['lines'], pg_return_goods_not_back($from, true, $where, $to)['lines']);
        };
        $lines = $read($start, 'NOT ' . erp_profit_goods_sent_again_sql(), $end);
        $sales = erp_profit_goods_lost_sales(array_column($lines, 'order_id'), $orders);

        // Return invoices take units back at any time: the returns received
        // before the period use up their share first.
        $taken_of = array_keys(array_intersect($sales['sales'], array_keys($sales['taken'])));
        $earlier = array();

        foreach (array_chunk($taken_of, 500) as $chunk) {
            $earlier = array_merge($earlier, $read(0, 'orders.id IN (' . implode(',', $chunk) . ')', $start - 1));
        }

        $lines = array_slice(erp_profit_goods_lost_held(array_merge($earlier, $lines), $sales), count($earlier));

        if (function_exists('erp_stock_counts_ready') && erp_stock_counts_ready()) {
            foreach ((array) db_items("SELECT id, applied_at FROM erp_stock_counts
                WHERE status = 'applied' AND applied_at BETWEEN '" . $start . "' AND '" . $end . "'
                ORDER BY applied_at ASC, id ASC") as $count) {
                $counts[] = array('id' => (int) $count['id'], 'at' => (int) $count['applied_at']) + erp_stock_count_applied_totals($count);
            }
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');
        $picks = !pg_stock_ready() ? array() : (array) db_items("SELECT m.delta, m.created_at, " . pg_stock_cost_columns('avg_cost', 'c') . "
            FROM stock_moves m
            LEFT JOIN erp_product_costs c ON c.product_id = m.product_id
            WHERE m.created_at BETWEEN '" . $start . "' AND '" . $end . "' AND m.reason = 'count' AND m.delta <> 0
                AND NOT " . pg_stock_supplier_held_where('m.product_id', 'm.location_id'));
    }

    return array('lines' => $lines, 'counts' => $counts, 'picks' => $picks);
}

/**
 * For the orders of returned goods, whose sale has its cost of goods in the
 * report: the invoice that stands for the order, or the order itself while
 * it has none and the report counts such orders. And what the return
 * invoices took back of each, a set by its parts; of an order without an
 * invoice, the returned units its cost of goods leaves out.
 *
 * @param int[] $order_ids
 * @param bool  $orders   erp_profit_goods_lost_read()'s
 * @return array ['sales' => order id => erp_profit_goods_lost_sale(), or 'o' and the order's id,
 *                'taken' => the same => product id => units]
 */
function erp_profit_goods_lost_sales(array $order_ids, $orders)
{
    $found = array('sales' => array(), 'taken' => array());

    if (!waf_table_has_column('orders', 'erp_invoice_id')) {
        return $found;
    }

    $components = function_exists('erp_stock_bundles_ready') && erp_stock_bundles_ready();

    foreach (array_chunk(array_values(array_unique(array_filter(array_map('intval', $order_ids)))), 500) as $chunk) {
        $in = implode(',', $chunk);
        $invoices = array();

        foreach ((array) db_items("SELECT orders.id, i.id AS invoice_id, " . (!erp_invoice_line_orders_ready() ? '0' : "(i.order_id = 0 AND EXISTS (SELECT 1 FROM erp_invoice_items l
                WHERE l.invoice_id = i.id AND l.order_id = orders.id))") . " AS shared
            FROM orders
            INNER JOIN erp_invoices i ON i.id = orders.erp_invoice_id
            WHERE orders.id IN (" . $in . ") AND i.status NOT IN ('draft', 'cancelled')") as $row) {
            $found['sales'][(int) $row['id']] = erp_profit_goods_lost_sale($row['invoice_id'], $row['shared'] ? $row['id'] : 0);
            $invoices[(int) $row['invoice_id']] = (int) $row['invoice_id'];
        }

        if ($orders) {
            $open = (array) db_items("SELECT orders.id, " . erp_profit_given_back_sql() . " AS refunded_amount
                FROM orders WHERE orders.id IN (" . $in . ") AND " . erp_profit_order_open_sql());

            foreach ($open as $order) {
                $found['sales'][(int) $order['id']] = 'o' . (int) $order['id'];
            }

            $found['taken'] += erp_profit_goods_lost_unsent($open);
        }

        if (!$invoices) {
            continue;
        }

        // A kept part of a set that came back later is its own product.
        foreach ((array) db_items("SELECT i.parent_invoice_id, " . erp_profit_goods_lost_order_sql() . " AS shared_order, COALESCE(c.product_id, IF(" . erp_return_part_sql('back', 'sold') . ", back.product_id, sold.product_id)) AS product_id,
                SUM(back.quantity * COALESCE(c.quantity, 1)) AS units
            FROM erp_invoices i
            INNER JOIN erp_invoice_items back ON back.invoice_id = i.id
            INNER JOIN erp_invoice_items sold ON sold.id = back.parent_line_id
            LEFT JOIN " . ($components
                ? "erp_invoice_item_components c ON c.line_id = sold.id AND NOT " . erp_return_part_sql('back', 'sold')
                : "(SELECT 0 AS line_id, 0 AS product_id, 0 AS quantity) c ON 1 = 0") . "
            WHERE i.parent_invoice_id IN (" . implode(',', $invoices) . ") AND i.doc_type = 'return' AND i.status NOT IN ('draft', 'cancelled')
            GROUP BY i.parent_invoice_id, shared_order, COALESCE(c.product_id, IF(" . erp_return_part_sql('back', 'sold') . ", back.product_id, sold.product_id))") as $row) {
            $found['taken'][erp_profit_goods_lost_sale($row['parent_invoice_id'], $row['shared_order'])][(int) $row['product_id']] = erp_profit_goods_lost_units($row['units']);
        }

        if (!$components || !erp_stock_ready()) {
            continue;
        }

        foreach (erp_profit_goods_lost_kept($invoices) as $sale => $kept) {
            foreach ($kept as $product_id => $units) {
                $found['taken'][$sale][$product_id] = max(0, ($found['taken'][$sale][$product_id] ?? 0) - $units);
            }
        }
    }

    return $found;
}

/**
 * The units the lines of return invoices add up to. A return invoice may
 * credit a part of a unit (a few wet bags of a pallet), and that part alone
 * left the cost of goods sold. Pure.
 *
 * @param mixed $quantity a sum of erp_invoice_items.quantity, four places
 * @return int|float a whole number as an int
 */
function erp_profit_goods_lost_units($quantity)
{
    $units = round((float) $quantity, 4);

    return ($units === floor($units)) ? (int) $units : $units;
}

/**
 * What stands for the sale of an order that has an invoice: the invoice, and
 * on an invoice of several orders the order beside it, or the units one order
 * gave back would cover the lost goods of another. Pure.
 *
 * @param int $invoice_id
 * @param int $order_id   0 unless the invoice is of several orders
 * @return int|string
 */
function erp_profit_goods_lost_sale($invoice_id, $order_id)
{
    return ((int) $order_id > 0) ? (int) $invoice_id . ':' . (int) $order_id : (int) $invoice_id;
}

/**
 * The order of a sold line (sold) that a return invoice (i) gives back, when
 * the invoice is of several orders, else 0. A return keeps its invoice's
 * header.
 *
 * @return string SQL expression
 */
function erp_profit_goods_lost_order_sql()
{
    return erp_invoice_line_orders_ready() ? 'IF(i.order_id = 0, sold.order_id, 0)' : '0';
}

/**
 * The units of returned sets the buyer kept, by the return invoices of these
 * invoices: what the sale's own move sent out for the returned sets, less what
 * the return's moves took back. A return line without any move was issued
 * before stock was kept and says nothing.
 *
 * @param int[] $invoices sales invoice ids, not empty
 * @return array erp_profit_goods_lost_sale() => product id => units
 */
function erp_profit_goods_lost_kept(array $invoices)
{
    $kept = array();

    foreach ((array) db_items("SELECT i.parent_invoice_id, " . erp_profit_goods_lost_order_sql() . " AS shared_order, sale.product_id,
            SUM(sale.quantity * back.quantity / sold.quantity
                - COALESCE((SELECT SUM(m.quantity) FROM erp_stock_moves m
                    WHERE m.line_id = back.id AND m.kind = 'sales_return' AND m.product_id = sale.product_id), 0)) AS units
        FROM erp_invoices i
        INNER JOIN erp_invoice_items back ON back.invoice_id = i.id
        INNER JOIN erp_invoice_items sold ON sold.id = back.parent_line_id AND sold.quantity > 0
        INNER JOIN erp_stock_moves sale ON sale.line_id = sold.id AND sale.kind = 'sale'
        WHERE i.parent_invoice_id IN (" . implode(',', array_map('intval', $invoices)) . ") AND i.doc_type = 'return' AND i.status NOT IN ('draft', 'cancelled')
            AND EXISTS (SELECT 1 FROM erp_invoice_item_components c WHERE c.line_id = sold.id)
            AND NOT " . erp_return_part_sql('back', 'sold') . "
            AND EXISTS (SELECT 1 FROM erp_stock_moves r WHERE r.line_id = back.id AND r.kind = 'sales_return')
        GROUP BY i.parent_invoice_id, shared_order, sale.product_id") as $row) {
        $units = erp_profit_goods_lost_units($row['units']);

        if ($units > 0) {
            $kept[erp_profit_goods_lost_sale($row['parent_invoice_id'], $row['shared_order'])][(int) $row['product_id']] = $units;
        }
    }

    return $kept;
}

/**
 * The returned units of orders without an invoice that never left the shop:
 * erp_profit_order_lines() takes them off the cost of goods, so no sale holds
 * their cost. A unit the order screen refunded with no return is not one of
 * them, nor one a return refunded without its goods says had never left: the
 * lost goods do not name it (pg_return_goods_not_back()). A set by its parts.
 *
 * @param array $orders orders rows: id, refunded_amount
 * @return array 'o' and the order's id => product id => units
 */
function erp_profit_goods_lost_unsent(array $orders)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

    // One read answers both: what never left, and what did.
    $sent = array();
    $orders = erp_order_profit_with_unsent($orders, function (array $ids) use (&$sent) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
        $sent = pg_orders_units_to_send($ids, 1);

        return $sent;
    });
    $unsent = array_filter(array_column($orders, 'unsent', 'id'));

    if (!$unsent) {
        return array();
    }

    $back = array();
    $stayed = !pg_return_unsent_ready() ? array() : array_column((array) db_items("SELECT order_return_items.order_item_id, SUM(COALESCE(order_return_items.unsent_quantity, 0)) AS units
        FROM order_return_items
        INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
        WHERE order_returns.order_id IN (" . implode(',', array_map('intval', array_keys($unsent))) . ") AND order_returns.refunded_at > 0 AND order_returns.received_at = 0
        GROUP BY order_return_items.order_item_id"), 'units', 'order_item_id');

    foreach (pg_orders_units_refunded(array_map('intval', array_keys($unsent))) as $order_id => $lines) {
        foreach ($lines as $line_id => $units) {
            // The units that left are the first a return brings back.
            $back[$line_id] = max(0, min((int) ($unsent[$order_id][$line_id] ?? 0),
                max((int) ($units['unsent'] ?? 0), $units['returned'] - (int) ($sent[$order_id][$line_id]['sent'] ?? 0))) - (int) ($stayed[$line_id] ?? 0));
        }
    }

    $back = array_filter($back);
    $taken = array();

    if (!$back) {
        return $taken;
    }

    $sets = pg_schema_has('order_item_components');

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id, " . ($sets
            ? "COALESCE(c.product_id, order_items.product_id) AS product_id, COALESCE(c.quantity, 1) AS each_set"
            : "order_items.product_id, 1 AS each_set") . "
        FROM order_items" . ($sets ? "
        LEFT JOIN order_item_components c ON c.order_item_id = order_items.id" : '') . "
        WHERE order_items.id IN (" . implode(',', array_keys($back)) . ")") as $row) {
        $sale = 'o' . (int) $row['order_id'];
        $product_id = (int) $row['product_id'];
        $taken[$sale][$product_id] = ($taken[$sale][$product_id] ?? 0) + $back[(int) $row['id']] * max(1, (int) $row['each_set']);
    }

    return $taken;
}

/**
 * The lost lines of the returns with the units whose cost still stands in the
 * cost of goods sold (held): the sale is in the report and its return
 * invoices took fewer units of the product back. The oldest return is covered
 * first, so the lines of returns before the period come with them. Pure.
 *
 * @param array $lines pg_return_goods_fold()'s lines, a list
 * @param array $sales erp_profit_goods_lost_sales()
 * @return array the lines, held on each
 */
function erp_profit_goods_lost_held(array $lines, array $sales)
{
    $left = $sales['taken'];
    $order = array_column($lines, 'received_at');
    asort($order);

    foreach (array_keys($order) as $key) {
        $line = $lines[$key];
        $sale = $sales['sales'][$line['order_id']] ?? null;
        $free = ($sale === null) ? $line['units'] : min($line['units'], max(0, $left[$sale][$line['product_id']] ?? 0));

        if (($sale !== null) && ($free > 0)) {
            $left[$sale][$line['product_id']] -= $free;
        }

        $lines[$key]['held'] = $line['units'] - $free;
    }

    return $lines;
}

/**
 * The line's figures. Above 0 is a loss. Pure but for the time zone.
 *
 * @param array  $lines    erp_profit_goods_lost_held()
 * @param array  $counts   the counts applied: id, at, and erp_stock_count_value_totals()
 * @param array  $picks    the moves of short picks: delta, created_at, avg_cost
 * @param string $currency the books' currency code
 * @param array  $suppliers erp_profit_supplier_units(), for the lines alone
 * @return array months ('Y-m' => amount), total, uncosted (lines of products
 *               without a cost, counted as nothing), supplier (lines costed
 *               at a supplier feed's price, but for those the cost of goods
 *               sold holds in full), returns (amount, rows:
 *               returns, unfit: all of them as Returns shows it, held: the
 *               part of it left to the cost of goods sold), not_back (the
 *               same of the returns refunded without the goods), counts (amount,
 *               rows: counts, id: of the only one, else 0), picks (amount,
 *               rows: moves)
 */
function erp_profit_goods_lost_fold(array $lines, array $counts, array $picks, $currency, array $suppliers = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php');

    $lost = array(
        'months' => array(), 'total' => 0, 'uncosted' => 0, 'supplier' => 0,
        'returns' => array('amount' => 0, 'rows' => 0, 'unfit' => 0, 'held' => 0),
        'not_back' => array('amount' => 0, 'rows' => 0, 'unfit' => 0, 'held' => 0),
        'counts' => array('amount' => 0, 'rows' => 0, 'id' => 0),
        'picks' => array('amount' => 0, 'rows' => count($picks)),
    );
    $add = function ($part, $at, $amount) use (&$lost) {
        $month = date('Y-m', (int) $at);
        $lost[$part]['amount'] += $amount;
        $lost['total'] += $amount;
        $lost['months'][$month] = ($lost['months'][$month] ?? 0) + $amount;
    };

    $returns = array();
    $step = pg_currency_minor_step($currency);

    foreach ($lines as $line) {
        $line = pg_return_goods_line_fed($line, $suppliers, $step);
        $held = ($line['held'] >= $line['units']) ? $line['lost']
            : (int) pg_round_to_step(is_int($line['held']) ? pg_stock_cost_total($line['cost'], $line['held']) : round($line['lost'] * $line['held'] / $line['units']), $step);
        $part = empty($line['without_goods']) ? 'returns' : 'not_back';
        $returns[$part][$line['return_id']] = true;
        $lost[$part]['rows'] = count($returns[$part]);
        $lost[$part]['unfit'] += $line['lost'];
        $lost[$part]['held'] += $held;
        $lost['uncosted'] += ($line['cost'] > 0) ? 0 : 1;
        $lost['supplier'] += (!empty($line['supplier']) && ($line['lost'] !== $held)) ? 1 : 0;
        $add($part, $line['received_at'], $line['lost'] - $held);
    }

    foreach ($counts as $count) {
        // A count that found every piece in its place has nothing to say.
        if (((int) $count['missing'] === 0) && ((int) $count['more'] === 0) && ((int) $count['uncosted'] === 0)) {
            continue;
        }

        $lost['counts']['rows']++;
        $lost['counts']['id'] = ($lost['counts']['rows'] === 1) ? (int) $count['id'] : 0;
        $lost['uncosted'] += (int) $count['uncosted'];
        $add('counts', $count['at'], -(int) $count['net']);
    }

    foreach ($picks as $pick) {
        $value = erp_stock_count_value($pick, (int) $pick['delta'], $currency);
        $lost['uncosted'] += ($value === null) ? 1 : 0;
        $add('picks', $pick['created_at'], -(int) $value);
    }

    return $lost;
}

/**
 * The parts of the line that have something in them, for the screen and the
 * workbook.
 *
 * @param array $lost erp_profit_goods_lost_fold()
 * @return array part => ['label', 'note' ('' without one), 'amount']
 */
function erp_profit_goods_lost_parts(array $lost)
{
    $parts = array();

    if ($lost['returns']['rows'] > 0) {
        $parts['returns'] = array(
            'label' => lang('Returned goods not fit for sale'),
            'note' => ($lost['returns']['held'] !== 0) ? lang(array(
                'string' => 'Lost on unfit goods: {var:1}. {var:2} of it is still in Cost of goods sold, as no return invoice has taken it back.',
                'vars' => array(erp_money_out($lost['returns']['unfit']), erp_money_out($lost['returns']['held'])),
            )) : '',
            'amount' => $lost['returns']['amount'],
        );
    }

    if ($lost['not_back']['rows'] > 0) {
        $parts['not_back'] = array(
            'label' => lang('Refunded without the goods'),
            'note' => ($lost['not_back']['held'] !== 0) ? lang(array(
                'string' => '{var:1} of it is still in Cost of goods sold, as no return invoice has taken it back.',
                'vars' => array(erp_money_out($lost['not_back']['held'])),
            )) : '',
            'amount' => $lost['not_back']['amount'],
        );
    }

    if ($lost['counts']['rows'] > 0) {
        $parts['counts'] = array('label' => lang('Missing in stock counts, less what was found'), 'note' => '', 'amount' => $lost['counts']['amount']);
    }

    if ($lost['picks']['rows'] > 0) {
        $parts['picks'] = array('label' => lang('Counted while packing an order'), 'note' => '', 'amount' => $lost['picks']['amount']);
    }

    return $parts;
}
