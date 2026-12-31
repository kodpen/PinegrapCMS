<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what the reports do with money paid on the customer's behalf
 * (includes/erp/on_behalf.php): a court fee, a duty, passed on without earning
 * on it. A marked sales line is no sale and a marked purchase line or expense
 * no cost; Profit and loss, Profitability and an order's Profit card show them
 * in one row of their own under the sales: invoiced, paid on, still to pay on.
 *
 * Invoiced is the marked sales lines' net, returns taken off (they carry no
 * tax). Paid on is what went to the supplier or the office, its tax with it,
 * since that tax is the customer's and never taken back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

/**
 * The mark as a column to read beside others, empty until the site has it.
 *
 * @param string $table
 * @param string $alias  the table's alias in the query, '' for none
 * @return string  SQL, with its leading comma
 */
function erp_profit_on_behalf_column($table = 'erp_invoice_items', $alias = '')
{
    return erp_on_behalf_ready($table) ? ', ' . (($alias !== '') ? $alias . '.' : '') . 'on_behalf' : '';
}

/**
 * No money paid on yet: the set the reports fill. count is how many lines and
 * expenses are in it.
 *
 * @return array
 */
function erp_profit_on_behalf_blank()
{
    return array('count' => 0, 'invoiced' => 0, 'paid' => 0);
}

/**
 * The set with what is still to pay on, below zero when more was paid than
 * invoiced yet. Pure.
 *
 * @param array $set  erp_profit_on_behalf_blank() shape
 * @return array  the same with 'left'
 */
function erp_profit_on_behalf_finish($set)
{
    $set['left'] = (int) $set['invoiced'] - (int) $set['paid'];

    return $set;
}

/**
 * What the row says of the difference, never with a bare minus sign. Pure.
 *
 * @param array $set  erp_profit_on_behalf_finish()
 * @return array ['label' => string, 'amount' => int, zero or more]
 */
function erp_profit_on_behalf_left($set)
{
    $left = (int) $set['left'];

    return array('label' => ($left < 0) ? lang('Paid ahead') : lang('Still to pay on'), 'amount' => abs($left));
}

/**
 * What the row is, in one sentence.
 *
 * @return string
 */
function erp_profit_on_behalf_help()
{
    return lang('Money paid for a customer and passed on, a fee or a duty: it is neither a sale nor a cost.');
}

/**
 * The lines of shop orders with on_behalf on each. An invoiced order's line is
 * read through the invoice line made from it, which keeps the mark it was sold
 * with; an order without an invoice by the product as it is now, and only
 * where the order charged no tax on the line (erp_on_behalf_order_lines()).
 *
 * @param array      $items     order_items rows: id, order_id, product_id, tax_total, gift_card
 *                              (erp_profit_mark_gift_cards()), in line order
 * @param array|null $invoices  order id => its erp_invoice_id; null reads them
 * @param bool       $aside     also set gift_card on a marked line: whatever leaves a gift card out
 *                              of revenue, costs and refunds then leaves the marked line out too
 * @return array  the same rows; a gift card is never marked
 */
function erp_profit_mark_on_behalf($items, $invoices = null, $aside = false)
{
    $items = (array) $items;
    $orders = array();

    foreach ($items as $key => $item) {
        $items[$key]['on_behalf'] = false;
        $orders[(int) $item['order_id']][] = $key;
    }

    if (empty($orders) || !erp_on_behalf_ready()) {
        return $items;
    }

    if ($invoices === null) {
        $invoices = array_column((array) db_items("SELECT id, erp_invoice_id FROM orders
            WHERE id IN (" . implode(',', array_keys($orders)) . ") AND erp_invoice_id > 0"), 'erp_invoice_id', 'id');
    }

    $invoices = array_filter(array_map('intval', (array) $invoices));
    $lines = array();
    $marked = array();

    if (!empty($invoices)) {
        $with = array_map('intval', (array) db_values("SELECT DISTINCT invoice_id FROM erp_invoice_items
            WHERE invoice_id IN (" . implode(',', $invoices) . ") AND on_behalf = 1"));

        if (!empty($with)) {
            foreach ((array) db_items("SELECT id, invoice_id, product_id, on_behalf" . (erp_invoice_line_orders_ready() ? ', order_id' : '') . " FROM erp_invoice_items
                WHERE invoice_id IN (" . implode(',', $with) . ") ORDER BY invoice_id ASC, line_no ASC, id ASC") as $line) {
                $lines[(int) $line['invoice_id']][] = $line;
            }
        }
    }

    $open = array();

    foreach ($orders as $order_id => $keys) {
        if (empty($invoices[$order_id])) {
            foreach ($keys as $key) {
                $open[$key] = array('product_id' => $items[$key]['product_id'], 'tax_total' => $items[$key]['tax_total']);
            }
        } elseif (isset($lines[$invoices[$order_id]])) {
            // An invoice of several orders holds each one's lines.
            $order_lines = array_values(array_filter($lines[$invoices[$order_id]], function ($line) use ($order_id) {
                return in_array((int) ($line['order_id'] ?? 0), array(0, (int) $order_id), true);
            }));
            $map = erp_order_profit_return_map($order_lines, array_intersect_key($items, array_flip($keys)));

            foreach ($order_lines as $line) {
                if (erp_on_behalf_marked($line) && isset($map[(int) $line['id']])) {
                    $marked[$map[(int) $line['id']]] = true;
                }
            }
        }
    }

    foreach (erp_on_behalf_order_lines($open, erp_on_behalf_products(array_column($open, 'product_id'))) as $key => $line) {
        if (erp_on_behalf_marked($line)) {
            $marked[(int) $items[$key]['id']] = true;
        }
    }

    foreach ($items as $key => $item) {
        if (isset($marked[(int) $item['id']]) && empty($item['gift_card'])) {
            $items[$key]['on_behalf'] = true;
            $items[$key]['gift_card'] = $aside || !empty($item['gift_card']);
        }
    }

    return $items;
}

/**
 * What shop orders took for their lines paid on the customer's behalf, less
 * what a refund gave back, in the base currency.
 *
 * @param int[] $ids  orders
 * @return int
 */
function erp_profit_on_behalf_orders($ids)
{
    $invoiced = 0;

    foreach (erp_profit_order_lines('', '', (array) $ids) as $line) {
        $invoiced += $line['on_behalf'] ? $line['net'] : 0;
    }

    return $invoiced;
}

/**
 * The sentence under an amount of orders alone: what is paid on hangs on no
 * order, so it is told where the whole period is.
 *
 * @return string
 */
function erp_profit_on_behalf_invoiced_words()
{
    return lang('Invoiced to be passed on: neither a sale nor a cost. What was paid on is in Profit and loss.');
}

/**
 * What the row says under its label: what was invoiced and what was paid on.
 *
 * @param array $set  erp_profit_on_behalf_finish()
 * @return string
 */
function erp_profit_on_behalf_words($set)
{
    return lang(array('string' => 'Invoiced {var:1}, paid on {var:2}.', 'vars' => array(erp_money_out((int) $set['invoiced']), erp_money_out((int) $set['paid']))));
}

/**
 * The row of a statement table, under the sales; nothing where no line and no
 * expense is marked.
 *
 * @param array    $set    erp_profit_on_behalf_finish()
 * @param callable $money  minor units => HTML
 * @return string  HTML
 */
function erp_profit_on_behalf_row($set, $money)
{
    if ((int) ($set['count'] ?? 0) === 0) {
        return '';
    }

    $left = erp_profit_on_behalf_left($set);

    return '<tr class="pg-report-detail"><th scope="row" class="ps-7 fg-secondary fw-normal text-wrap">' . h(lang('Paid on the customer\'s behalf'))
        . '<div class="pg-text-meta fg-secondary text-wrap">' . h(erp_profit_on_behalf_words($set) . ' ' . erp_profit_on_behalf_help()) . '</div></th>
                <td class="text-end fg-secondary"><div class="pg-text-meta">' . h($left['label']) . '</div>' . $money($left['amount']) . '</td></tr>';
}

/**
 * The marked expenses of a period, by category and by month, in the base
 * currency; a cancelled one counts for nothing. A category that is gone is 0,
 * as in erp_expense_totals() these are taken off.
 *
 * @param string $from
 * @param string $to
 * @return array ['count' => int, 'paid' => int, 'months' => Y-m => cost,
 *                'categories' => id => erp_expense_totals() figures]
 */
function erp_profit_on_behalf_expenses($from, $to)
{
    $marked = array('count' => 0, 'paid' => 0, 'months' => array(), 'categories' => array());

    if (!function_exists('erp_expenses_ready') || !erp_expenses_ready() || !erp_on_behalf_ready('erp_expenses')) {
        return $marked;
    }

    foreach ((array) db_items("SELECT DATE_FORMAT(e.expense_date, '%Y-%m') AS month, COALESCE(c.id, 0) AS category_id, COUNT(*) AS count,
            SUM(e.net_base) AS net, SUM(e.tax_base) AS tax, SUM(IF(e.tax_deductible = 1, e.tax_base, 0)) AS deductible_tax,
            SUM(e.total_base) AS total, SUM(IF(e.status = 'unpaid', e.total_base, 0)) AS unpaid
        FROM erp_expenses e
        LEFT JOIN erp_expense_categories c ON c.id = e.category_id
        WHERE e.on_behalf = 1 AND e.status <> 'cancelled' AND e.expense_date BETWEEN '" . escape((string) $from) . "' AND '" . escape((string) $to) . "'
        GROUP BY DATE_FORMAT(e.expense_date, '%Y-%m'), COALESCE(c.id, 0)") as $row) {
        $category = (int) $row['category_id'];
        $row['cost'] = (int) $row['total'] - (int) $row['deductible_tax'];
        $marked['count'] += (int) $row['count'];
        $marked['paid'] += (int) $row['total'];
        $marked['months'][(string) $row['month']] = ($marked['months'][(string) $row['month']] ?? 0) + $row['cost'];

        foreach (array('count', 'net', 'tax', 'deductible_tax', 'total', 'cost', 'unpaid') as $name) {
            $marked['categories'][$category][$name] = ($marked['categories'][$category][$name] ?? 0) + (int) $row[$name];
        }
    }

    return $marked;
}

/**
 * The expense totals of a period without its marked expenses: a category of
 * nothing else has no cost and no row. Pure.
 *
 * @param array $totals      erp_expense_totals()
 * @param array $categories  erp_profit_on_behalf_expenses()['categories']
 * @return array  erp_expense_totals() shape
 */
function erp_profit_expenses_without_on_behalf($totals, $categories)
{
    if (empty($categories)) {
        return $totals;
    }

    $kept = array();

    foreach ((array) $totals['categories'] as $category) {
        foreach ($categories[(int) $category['category_id']] ?? array() as $name => $amount) {
            $category[$name] -= $amount;
            $totals['total'][$name] -= $amount;
        }

        if ((int) $category['count'] > 0) {
            $kept[] = $category;
        }
    }

    usort($kept, function ($a, $b) {
        return $b['total'] <=> $a['total'];
    });

    $totals['categories'] = $kept;

    return $totals;
}

/**
 * What the expense list says of its marked expenses: they were spent, but are
 * no cost to the business, as in Profit and loss. Pure.
 *
 * @param array $totals  erp_expense_totals()
 * @param array $marked  erp_profit_on_behalf_expenses() of the same period
 * @return array ['cost' => what the others cost, 'note' => how much was passed on, '' without a marked one]
 */
function erp_profit_on_behalf_expense_list($totals, $marked)
{
    $own = erp_profit_expenses_without_on_behalf($totals, $marked['categories']);

    return array(
        'cost' => (int) $own['total']['cost'],
        'note' => ((int) $marked['count'] === 0) ? '' : lang(array(
            'string' => 'of which {var:1} paid on the customer\'s behalf',
            'vars' => erp_money_out((int) $marked['paid']),
        )),
    );
}
