<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - profit and loss, by month, product and account.
 *
 * A management view, not the accountant's books: what was sold, what the goods
 * cost, what else was spent, and what is left. Every figure is in the base
 * currency and without VAT.
 *
 * - Sales: the issued sales invoices of the period, less the returns issued
 *   in it; a cancelled document counts for nothing. A foreign document's
 *   lines add up to its net in the VAT report, and the return that completes
 *   a foreign invoice takes the rounding rest with it (erp_vat_return_rest()).
 * - Cost of goods: what the stock moves recorded for each line sold or taken
 *   back (includes/erp/stock.php). A line with a product but no move - an
 *   invoice issued before stock was kept - or a move of no cost - the product
 *   had no cost yet when it was sold - is costed at the product's average
 *   cost today, and the report says how much of the cost was estimated so;
 *   with no average either, at the buy price a supplier feed gives today, as
 *   on the order's Profit card (erp_profit_supplier_units()), estimated too
 *   and counted apart; with none, the line counts as of unknown cost, but for a
 *   donation, a service or a digital product, which then costs nothing
 *   (includes/erp/profit_costless.php). A line with no product (shipping, a
 *   text typed by hand) has no cost of goods.
 * - Goods lost: goods thrown away or missing, at their cost
 *   (includes/erp/profit_goods_lost.php), returned ones by the same rule as
 *   their sale. They belong to no product and no account of the report: By
 *   product and By account say what was earned on what was sold.
 * - Goods sent again: what the orders made at no price by "Send again" took
 *   out of the stock (includes/erp/profit_goods_sent_again.php), beside the
 *   cost of what was sold and, like the goods lost, of no product and no
 *   account.
 * - Costs from purchase invoices: the lines of purchase invoices that carry no
 *   product (a service bought on an invoice), less what went back.
 * - Expenses: the expense receipts of the period (includes/erp/expenses.php),
 *   at their net, plus the VAT that is not taken back.
 * - The realised exchange difference: what the rates did to money that has
 *   moved (erp_profit_exchange_by_month()). An open document or a till is not
 *   valued again at today's rate.
 * - On request, the completed orders no invoice has been raised for yet, by
 *   their order date: the lines the invoice would carry (erp_order_lines()),
 *   the goods costed at today's average. A store that invoices elsewhere, or
 *   later, otherwise sees almost no sales here. Units given back before they
 *   were sent cost nothing: they stay with the shop or were never bought.
 * - A gift card's line is left out of all of it: the card's money counts when
 *   the card is spent, in the order it pays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_cost.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fiscal_year.php');

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit_goods_lost.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit_goods_sent_again.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit_costless.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit_on_behalf.php');

/**
 * The first and last year a report period may reach. A date outside them is
 * a typing slip, and the month loops must never run towards year 10000.
 */
const ERP_PROFIT_FIRST_YEAR = 1970;
const ERP_PROFIT_LAST_YEAR = 2100;

/**
 * Which of these products are gift cards, by the product as it is now. One
 * deleted since is a gift card when a card was issued from an order line of it.
 *
 * @param int[]      $product_ids
 * @param array|null $products  erp_profit_products() of them, when read before
 * @return array product id => true
 */
function erp_profit_gift_card_products($product_ids, $products = null)
{
    $products = ($products === null) ? erp_profit_products($product_ids) : $products;
    $left = array();
    $cards = array();

    foreach ((array) $product_ids as $id) {
        $id = (int) $id;

        if (!isset($products[$id])) {
            $left[$id] = $id;
        } elseif ((int) $products[$id]['gift_card'] === 1) {
            $cards[$id] = true;
        }
    }

    foreach (erp_profit_id_lists($left) as $list) {
        foreach ((array) db_values("SELECT DISTINCT order_items.product_id FROM order_items
            INNER JOIN gift_cards ON gift_cards.order_item_id = order_items.id
            WHERE order_items.product_id IN (" . $list . ")") as $id) {
            $cards[(int) $id] = true;
        }
    }

    return $cards;
}

/**
 * Order lines with gift_card on each: whether its product is a gift card
 * (erp_profit_gift_card_products()).
 *
 * @param array $items  order_items rows with product_id
 * @return array
 */
function erp_profit_mark_gift_cards($items)
{
    $items = (array) $items;
    $cards = erp_profit_gift_card_products(array_column($items, 'product_id'));

    foreach ($items as $key => $item) {
        $items[$key]['gift_card'] = isset($cards[(int) $item['product_id']]);
    }

    return $items;
}

/**
 * A period from what the screen sent: a month, a quarter, a year or two
 * dates; this month when nothing usable was sent, and this month with an
 * error when a date falls outside ERP_PROFIT_FIRST_YEAR - ERP_PROFIT_LAST_YEAR.
 *
 * A year is the firm's fiscal year, named by erp_fiscal_year_key(); the
 * running one when none is named. A year of another start, from an address
 * older than the setting, keeps its days and comes back as two dates.
 *
 * @param array       $input  range (month|quarter|year|dates), month (Y-m),
 *                            quarter (Y-Qn), year (Y or its first day), from, to
 * @param string|null $today  Y-m-d, today when null
 * @param int|null    $start  the day the year starts on, month times 100 plus day; the firm's when null
 * @return array ['from', 'to', 'range', 'error']
 */
function erp_profit_period($input, $today = null, $start = null)
{
    $range = (string) ($input['range'] ?? 'month');
    $today = (is_string($today) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $today)) ? $today : date('Y-m-d');
    $this_month = array('from' => substr($today, 0, 8) . '01', 'to' => date('Y-m-t', strtotime($today)), 'range' => 'month', 'error' => '');
    $in_bounds = function ($year) {
        return ((int) $year >= ERP_PROFIT_FIRST_YEAR) && ((int) $year <= ERP_PROFIT_LAST_YEAR);
    };
    $refused = $this_month;
    $refused['error'] = lang('Please enter a valid date.');

    switch ($range) {
        case 'quarter':
            if (preg_match('/^(\d{4})-Q([1-4])$/', (string) ($input['quarter'] ?? ''), $parts)) {
                if (!$in_bounds($parts[1])) {
                    return $refused;
                }
                $first = sprintf('%04d-%02d-01', (int) $parts[1], ((int) $parts[2] - 1) * 3 + 1);
                return array('from' => $first, 'to' => date('Y-m-t', strtotime($first . ' +2 month')), 'range' => 'quarter', 'error' => '');
            }
            break;

        case 'year':
            $start = ($start === null) ? erp_fiscal_year_start() : $start;
            $key = (string) ($input['year'] ?? '');
            $year = erp_fiscal_year_of_key(($key === '') ? erp_fiscal_year_key(erp_fiscal_year_of($today, $start)) : $key);

            if ($year !== null) {
                if (!$in_bounds($year['first']) || !$in_bounds($year['last'])) {
                    return $refused;
                }
                return array('from' => $year['first'], 'to' => $year['last'], 'range' => ($year['start'] === $start) ? 'year' : 'dates', 'error' => '');
            }
            break;

        case 'dates':
            $from = (string) ($input['from'] ?? '');
            $to = (string) ($input['to'] ?? '');
            $valid = function ($date) use ($in_bounds) {
                return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) && $in_bounds($parts[1]);
            };

            if (!$valid($from) || !$valid($to)) {
                return $refused;
            }
            // Dates given the other way round are swapped, then capped like
            // any other pair: returning the swapped pair here would skip the
            // two-year limit below.
            if ($from > $to) {
                list($from, $to) = array($to, $from);
            }
            // Two years at most: the report reads every line of the period.
            if ($to > date('Y-m-d', strtotime($from . ' +2 year -1 day'))) {
                return array('from' => $from, 'to' => date('Y-m-d', strtotime($from . ' +2 year -1 day')), 'range' => 'dates', 'error' => lang('The report covers at most two years at a time; the end date was brought forward.'));
            }
            return array('from' => $from, 'to' => $to, 'range' => 'dates', 'error' => '');

        default:
            if (preg_match('/^(\d{4})-(\d{2})$/', (string) ($input['month'] ?? ''), $parts) && ((int) $parts[2] >= 1) && ((int) $parts[2] <= 12)) {
                if (!$in_bounds($parts[1])) {
                    return $refused;
                }
                $first = $parts[1] . '-' . $parts[2] . '-01';
                return array('from' => $first, 'to' => date('Y-m-t', strtotime($first)), 'range' => 'month', 'error' => '');
            }
    }

    return $this_month;
}

/**
 * Every month from the month of $from to the month of $to, in order, as
 * 'Y-m'. Counted as year * 12 + month, never by comparing strings: after
 * '9999-12' a date string turns into '10000-01', which sorts before it.
 *
 * @param string $from Y-m-d (or Y-m)
 * @param string $to   Y-m-d (or Y-m)
 * @return string[]
 */
function erp_profit_months($from, $to)
{
    $months = array();

    if (!preg_match('/^(\d{4})-(\d{2})/', (string) $from, $start) || !preg_match('/^(\d{4})-(\d{2})/', (string) $to, $end)) {
        return $months;
    }

    $first = (int) $start[1] * 12 + (int) $start[2] - 1;
    $last = (int) $end[1] * 12 + (int) $end[2] - 1;

    for ($index = $first; $index <= $last; $index++) {
        $months[] = sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }

    return $months;
}

/**
 * The choices of the period picker's month, quarter and year lists: the
 * last 24 months, 8 quarters and 6 fiscal years, plus the period shown when
 * it is older or newer than those, so the list always shows it selected and
 * a submit keeps it.
 *
 * @param array       $period erp_profit_period()
 * @param string|null $today  Y-m-d, today when null
 * @param int|null    $start  the day the year starts on; the firm's when null
 * @return array ['month' => ['Y-m' => bool selected], 'quarter' => ['Y-Qn' => bool], 'year' => [erp_fiscal_year_key() => bool]]
 */
function erp_profit_period_choices($period, $today = null, $start = null)
{
    $start = ($start === null) ? erp_fiscal_year_start() : $start;
    $today = (is_string($today) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $today)) ? $today : date('Y-m-d');
    $year = (int) substr($today, 0, 4);
    $month = (int) substr($today, 5, 2);
    $range = (string) ($period['range'] ?? '');
    $from = (string) ($period['from'] ?? '');
    $choices = array('month' => array(), 'quarter' => array(), 'year' => array());

    $index = $year * 12 + $month - 1;
    for ($i = 0; $i < 24; $i++, $index--) {
        $choices['month'][sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1)] = false;
    }

    $index = $year * 4 + intdiv($month - 1, 3);
    for ($i = 0; $i < 8; $i++, $index--) {
        $choices['quarter'][sprintf('%04d-Q%d', intdiv($index, 4), $index % 4 + 1)] = false;
    }

    $running = erp_fiscal_year_of($today, $start);
    for ($i = 0; $i < 6; $i++) {
        $choices['year'][erp_fiscal_year_key(erp_fiscal_year($running['year'] - $i, $start))] = false;
    }

    $shown = '';
    if ($range === 'year') {
        $shown = erp_fiscal_year_key(array('first' => $from));
    } elseif (isset($choices[$range]) && preg_match('/^(\d{4})-(\d{2})-01$/', $from, $parts)) {
        $shown = $parts[1] . (($range === 'month') ? '-' . $parts[2] : '-Q' . (intdiv((int) $parts[2] - 1, 3) + 1));
    }

    if ($shown !== '') {
        $choices[$range][$shown] = true;
        krsort($choices[$range], SORT_STRING);
    }

    return $choices;
}

/**
 * A calendar quarter named by its months, "Jul – Sep 2026", for a firm whose
 * fiscal year does not start on 1 January: its third quarter is not the one
 * the number says.
 *
 * @param string $quarter  Y-Qn
 * @return string plain text, '' for a firm whose year starts on 1 January
 */
function erp_profit_quarter_months($quarter)
{
    if (erp_fiscal_year_start() === ERP_FISCAL_YEAR_DEFAULT) {
        return '';
    }

    $names = array_values(pg_short_month_names());
    $first = ((int) substr($quarter, 6, 1) - 1) * 3;

    return $names[$first] . ' – ' . $names[$first + 2] . ' ' . substr($quarter, 0, 4);
}

/**
 * The <option> lists of the period picker, from erp_profit_period_choices().
 *
 * @param array    $period erp_profit_period()
 * @param int|null $start  the day the year starts on; the firm's when null
 * @return array ['month' => html, 'quarter' => html, 'year' => html]
 */
function erp_profit_period_options($period, $start = null)
{
    $html = array('month' => '', 'quarter' => '', 'year' => '');

    foreach (erp_profit_period_choices($period, null, $start) as $range => $values) {
        foreach ($values as $value => $selected) {
            $value = (string) $value;

            if ($range === 'month') {
                $label = get_month_name_from_number(substr($value, 5, 2)) . ' ' . substr($value, 0, 4);
            } elseif ($range === 'quarter') {
                $label = erp_profit_quarter_months($value);
                if ($label === '') {
                    $label = lang(array('string' => '{var:1} / Q{var:2}', 'vars' => array(substr($value, 0, 4), substr($value, 6, 1))));
                }
            } else {
                $label = erp_fiscal_year_of_key($value)['name'];
            }

            $html[$range] .= '<option value="' . h($value) . '"' . ($selected ? ' selected' : '') . '>' . h($label) . '</option>';
        }
    }

    return $html;
}

/**
 * A period as a person reads it, for a heading: "October 2026" for a whole
 * month, "Year 2026" for a whole calendar year, "Year 2026-27" for a whole
 * fiscal year that spans two, "Jul – Sep 2026" for a calendar quarter where
 * erp_profit_quarter_months() names it, else the two dates in the site's
 * format. The period picker names its choices the same way.
 * erp_accountant_period_label() is the file-name form of the same period.
 *
 * @param string   $from  Y-m-d
 * @param string   $to    Y-m-d
 * @param int|null $start the day the year starts on; the firm's when null
 * @return string plain text
 */
function erp_profit_period_title($from, $to, $start = null)
{
    $from = (string) $from;
    $to = (string) $to;

    foreach (array(ERP_FISCAL_YEAR_DEFAULT, ($start === null) ? erp_fiscal_year_start() : $start) as $year_start) {
        $year = erp_fiscal_year_of($from, $year_start);

        if (($year !== null) && ($year['first'] === $from) && ($year['last'] === $to)) {
            return lang(array('string' => 'Year {var:1}', 'vars' => $year['name']));
        }
    }

    if ((substr($from, 8, 2) === '01') && ($to === date('Y-m-t', strtotime($from)))) {
        return get_month_name_from_number(substr($from, 5, 2)) . ' ' . substr($from, 0, 4);
    }

    if (preg_match('/^(\d{4})-(01|04|07|10)-01$/D', $from, $parts) && ($to === date('Y-m-t', strtotime($from . ' +2 month')))) {
        $months = erp_profit_quarter_months($parts[1] . '-Q' . (intdiv((int) $parts[2] - 1, 3) + 1));
        if ($months !== '') {
            return $months;
        }
    }

    return prepare_form_data_for_output($from, 'date', false) . ' – ' . prepare_form_data_for_output($to, 'date', false);
}

/**
 * Whether the completed orders without an invoice count in the report: the
 * choice the form sent, kept in this browser for a year, or the one kept.
 *
 * @param string|null $asked  '1' / '0' from the form, or null to read
 * @return bool
 */
function erp_profit_orders_choice($asked = null)
{
    $name = 'pg_erp_profit_orders';

    if ($asked !== null) {
        $on = ((string) $asked === '1');

        // The positional form: the options array needs PHP 7.3.
        if (!headers_sent()) {
            setcookie($name, $on ? '1' : '0', time() + 365 * 86400, '/', '', !empty($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] !== 'off'), true);
        }

        return $on;
    }

    return ((string) ($_COOKIE[$name] ?? '') === '1');
}

/**
 * An empty set of figures.
 *
 * @return array
 */
function erp_profit_blank()
{
    return array(
        'sales' => 0,
        'order_sales' => 0,
        'returns' => 0,
        'revenue' => 0,
        'cogs' => 0,
        'cogs_estimated' => 0,
        'goods_lost' => 0,
        'goods_sent_again' => 0,
        'gross' => 0,
        'purchase_costs' => 0,
        'expenses' => 0,
        'given_up' => 0,
        'exchange_difference' => 0,
        'cash_rounding' => 0,
        'net' => 0,
    );
}

/**
 * The figures of one By product row once its lines are added up: the quantity
 * at the places a line is stored with, as the sum of decimal quantities
 * carries a remainder (11.500000000000002 hours), the cost rounded as in
 * erp_profit_finish(), the profit and the margin. Pure.
 *
 * @param array $product quantity, revenue, cost
 * @param int   $unit    the base currency's smallest unit (erp_home_unit())
 * @return array the row with quantity, cost, profit, margin
 */
function erp_profit_product_figures($product, $unit)
{
    $product['quantity'] = erp_quantity_round($product['quantity']);
    $product['cost'] = pg_round_to_step($product['cost'], $unit);
    $product['profit'] = $product['revenue'] - $product['cost'];
    $product['margin'] = erp_profit_margin($product['profit'], $product['revenue']);

    return $product;
}

/**
 * Work out the derived figures of one set. The cost of the goods, a unit cost
 * times a quantity, is added up exact and rounded here once: a currency
 * without decimals shows none.
 *
 * @param array $figures
 * @param int   $unit     the base currency's smallest unit (erp_home_unit())
 * @return array
 */
function erp_profit_finish($figures, $unit = 1)
{
    $figures['cogs'] = pg_round_to_step($figures['cogs'], $unit);
    $figures['cogs_estimated'] = pg_round_to_step($figures['cogs_estimated'], $unit);
    $figures['revenue'] = $figures['sales'] + $figures['order_sales'] - $figures['returns'];
    $figures['gross'] = $figures['revenue'] - $figures['cogs'] - $figures['goods_lost'] - $figures['goods_sent_again'];
    $figures['net'] = $figures['gross'] - $figures['purchase_costs'] - $figures['expenses'] - $figures['given_up']
        + $figures['exchange_difference'] + $figures['cash_rounding'];

    return $figures;
}

/**
 * The realised exchange difference of a period by month, above 0 a gain: the
 * one reader of both kinds.
 *
 * - The differences written on accounts (kind fx_diff), whatever wrote them.
 *   A debit is a gain for a customer and a supplier alike
 *   (erp_fx_post_difference()). The row that takes one back counts on its own
 *   date, so a month already closed keeps its figure.
 * - The transfers between tills of two currencies: what arrived less what
 *   left (erp_transfer_sides()). They write no account row, so nothing is
 *   counted twice. One without a difference is left out.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array  'Y-m' => ['amount' => minor units, 'rows' => int]
 */
function erp_profit_exchange_by_month($from, $to)
{
    $between = "doc_date BETWEEN '" . escape($from) . "' AND '" . escape($to) . "'";
    $months = array();

    $sums = array_merge(
        (array) db_items("SELECT DATE_FORMAT(doc_date, '%Y-%m') AS month, COUNT(*) AS movements,
                SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END) AS amount
            FROM erp_account_transactions
            WHERE kind = 'fx_diff' AND " . $between . "
            GROUP BY DATE_FORMAT(doc_date, '%Y-%m')"),
        (array) db_items("SELECT DATE_FORMAT(pair.doc_date, '%Y-%m') AS month, COUNT(*) AS movements, SUM(pair.amount) AS amount
            FROM (SELECT doc_id, doc_date, SUM(CASE WHEN direction = 'in' THEN amount_base ELSE -amount_base END) AS amount
                FROM erp_cash_transactions
                WHERE doc_type = 'transfer' AND " . $between . "
                GROUP BY doc_id, doc_date) pair
            WHERE pair.amount <> 0
            GROUP BY DATE_FORMAT(pair.doc_date, '%Y-%m')")
    );

    foreach ($sums as $sum) {
        $month = (string) $sum['month'];
        $months[$month] = array(
            'amount' => ($months[$month]['amount'] ?? 0) + (int) $sum['amount'],
            'rows' => ($months[$month]['rows'] ?? 0) + (int) $sum['movements'],
        );
    }

    return $months;
}

/**
 * The margin of a revenue, as a percentage with one decimal, or null when
 * there was no revenue to measure it against. A revenue below zero (more
 * returned than sold) gives none either: a loss over a negative revenue
 * divides into a positive percentage.
 *
 * @param int $profit
 * @param int $revenue
 * @return float|null
 */
function erp_profit_margin($profit, $revenue)
{
    return ((int) $revenue > 0) ? round(((int) $profit) * 100 / ((int) $revenue), 1) : null;
}

/**
 * The By account row an uninvoiced order joins: its ERP account, else its
 * contact, else its buyer's name, so orders with neither are not all put
 * under the first buyer's name. The name is matched in any capitals, Turkish
 * ones too.
 *
 * @param array $line  erp_profit_order_lines() entry: account_id, contact_id, customer
 * @return int|string
 */
function erp_profit_order_account_key($line)
{
    if ((int) ($line['account_id'] ?? 0) > 0) {
        return (int) $line['account_id'];
    }

    if ((int) ($line['contact_id'] ?? 0) > 0) {
        return 'c' . (int) $line['contact_id'];
    }

    $customer = trim((string) ($line['customer'] ?? ''));

    // Turkish I, İ and ı fold to one letter (pg_list_search_fold()): a plain
    // lower-casing kept AYŞE YILMAZ and Ayşe Yılmaz as two buyers.
    return 'n:' . pg_list_search_fold($customer);
}

/**
 * A bundle's unit cost from its components' unit costs, or null when one of
 * them has none: a sum of the known parts alone would understate the cost
 * and overstate the profit without the "no cost known" note. A part that
 * costs nothing (0) is known.
 *
 * @param array    $components  rows with product_id and quantity
 * @param callable $unit_of     product id => unit cost in minor units, or null
 * @return int|null
 */
function erp_profit_bundle_unit($components, $unit_of)
{
    $unit = 0;

    if (empty($components)) {
        return null;
    }

    foreach ($components as $component) {
        $part = $unit_of((int) $component['product_id']);

        if ($part === null) {
            return null;
        }

        $unit += $part * max(1, (int) $component['quantity']);
    }

    return $unit;
}

/**
 * The estimated unit cost of a line without a costed move: a bundle line by
 * the components it was sold with (erp_invoice_item_components), so a later
 * edit or the deletion of the bundle changes no past month; any other line,
 * and a bundle line that kept none, by its product. Pure.
 *
 * @param int      $product_id
 * @param array    $contents   the line's component rows: product_id, quantity
 * @param callable $unit_of    product id => unit cost, or null
 * @return int|null  in the unit $unit_of answers in
 */
function erp_profit_line_unit($product_id, $contents, $unit_of)
{
    return empty($contents) ? $unit_of((int) $product_id) : erp_profit_bundle_unit($contents, $unit_of);
}

/**
 * The cost each line's stock moves recorded, keyed kind:line_id ('sale:12',
 * 'sales_return:15'). A bundle line has one move per component, added up. A
 * move without a cost was written while its product had none yet
 * (pg_stock_move_costed()): the cost was unknown, not nothing, so a line with
 * such a move is left out and costed the way a line without a move is. Added
 * up with the other components, the part without a cost was dropped and the
 * line's cost understated with no note. Pure.
 *
 * @param array $moves  erp_stock_moves rows: line_id, kind, cost_total, unit_cost
 * @return array  key => kurus, only for lines whose every move has a cost
 */
function erp_profit_move_costs($moves)
{
    $costs = array();
    $unknown = array();

    foreach ((array) $moves as $move) {
        $key = (string) $move['kind'] . ':' . (int) $move['line_id'];

        if (!pg_stock_move_costed($move)) {
            $unknown[$key] = true;
        }

        $costs[$key] = ($costs[$key] ?? 0) + (int) $move['cost_total'];
    }

    return array_diff_key($costs, $unknown);
}

/**
 * A line's net in its document's currency: the line total less its discount.
 *
 * @param array $line  erp_invoice_items row
 * @return int
 */
function erp_profit_line_net($line)
{
    return (int) $line['line_total'] - (int) $line['discount_amount'];
}

/**
 * The rounding rest of a foreign invoice given back in parts, by product:
 * what to add to the net of the return that completed it, so that every
 * product row cancels out and not the total alone. The invoice, the return
 * and the exceptions are erp_vat_return_rest()'s, and the products together
 * come to its net_base; kept apart, a purchase takes the part of its lines
 * without a product, which alone are a cost. A product still open in the
 * documents' own currency has none: that is not rounding. The lines paid on
 * the customer's behalf are kept together, a purchase's with their tax, as
 * erp_profit_lines_paid_on() counts them. Pure.
 *
 * @param array $document  The completing return (currency and rate, those of all the documents, and return_rest with their totals)
 * @param array $ids       erp_vat_return_rest()'s documents: the invoice, then its returns
 * @param array $lines     document id => lines: id, product_id, parent_line_id, line_total, discount_amount
 * @return array  product id (0: no product, -1: paid on the customer's behalf) => base kurus, zeros left out
 */
function erp_profit_return_rest($document, $ids, $lines)
{
    $products = array();
    $own = array();
    $base = array();

    foreach (array_values($ids) as $index => $id) {
        $sign = ($index === 0) ? 1 : -1;
        $document_lines = array_values($lines[(int) $id] ?? array());
        $of = ($document['return_rest']['totals'][(int) $id] ?? array()) + $document;
        $nets = erp_vat_line_bases($of, $document_lines, 'erp_profit_line_net');
        $paid_on = erp_profit_lines_paid_on($of, $document_lines, $nets);

        foreach ($nets as $key => $amount) {
            $line = $document_lines[$key];

            if (erp_on_behalf_marked($line)) {
                $own[-1] = ($own[-1] ?? 0) + $sign * (isset($paid_on[$key]) ? erp_profit_line_gross($line) : erp_profit_line_net($line));
                $base[-1] = ($base[-1] ?? 0) + $sign * ($paid_on[$key] ?? $amount);
                continue;
            }

            $product_id = (int) $line['product_id'];

            if ($index === 0) {
                $products[(int) $line['id']] = $product_id;
            } elseif (($products[(int) $line['parent_line_id']] ?? 0) > 0) {
                // Also of a kept part of a set, which was sold as the set.
                $product_id = $products[(int) $line['parent_line_id']];
            }

            $own[$product_id] = ($own[$product_id] ?? 0) + $sign * erp_profit_line_net($line);
            $base[$product_id] = ($base[$product_id] ?? 0) + $sign * $amount;
        }
    }

    foreach ($own as $product_id => $left) {
        if ($left !== 0) {
            unset($base[$product_id]);
        }
    }

    return array_filter($base);
}

/**
 * A line's own total, its taxes with it. Pure.
 *
 * @param array $line  line_total, discount_amount, tax_total
 * @return int  minor units of the document's currency
 */
function erp_profit_line_gross($line)
{
    return erp_profit_line_net($line) + (int) ($line['tax_total'] ?? 0);
}

/**
 * What the marked lines of a purchase cost, their tax with it: money that went
 * out for a customer (includes/erp/profit_on_behalf.php). Nothing for a sale.
 *
 * @param array $document  erp_vat_line_bases() document, with its direction
 * @param array $lines     its lines, keyed 0..n-1, all of them
 * @param array $nets      erp_vat_line_bases() of their nets
 * @return array  index of a marked line => base kurus
 */
function erp_profit_lines_paid_on($document, $lines, $nets)
{
    $marked = array_filter($lines, 'erp_on_behalf_marked');

    if (empty($marked) || ((string) ($document['direction'] ?? '') !== 'purchase')) {
        return array();
    }

    $taxes = erp_vat_line_bases($document, $lines, function ($line) {
        return (int) $line['tax_total'] - (int) ($line['tax2_amount'] ?? 0);
    }, 'vat');
    $taxes2 = erp_vat_line_bases($document, $lines, function ($line) {
        return (int) ($line['tax2_amount'] ?? 0);
    }, 'tax2');
    $paid = array();

    foreach (array_keys($marked) as $index) {
        $paid[$index] = $nets[$index] + $taxes[$index] + $taxes2[$index];
    }

    return $paid;
}

/**
 * erp_profit_return_rest() for every return of the period that carries a
 * rest. The invoices and the earlier returns may lie outside the period, so
 * their lines are read here.
 *
 * @param array $documents  erp_vat_with_return_rests() rows
 * @return array  return id => (product id => base kurus)
 */
function erp_profit_return_rests($documents)
{
    $ids = array();

    foreach ($documents as $document) {
        foreach ($document['return_rest']['documents'] ?? array() as $id) {
            $ids[(int) $id] = (int) $id;
        }
    }

    $lines = erp_profit_document_lines($ids);
    $rests = array();

    foreach ($documents as $document) {
        if (isset($document['return_rest'])) {
            $rests[(int) $document['id']] = erp_profit_return_rest($document, $document['return_rest']['documents'], $lines);
        }
    }

    return $rests;
}

/**
 * A margin as the screens write it: the sign in front of the percent sign
 * (-%12,5, not %-12,5), or a dash when there is none.
 *
 * @param float|null $margin
 * @return string
 */
function erp_profit_margin_text($margin)
{
    if ($margin === null) {
        return '—';
    }

    return (($margin < 0) ? '-' : '') . erp_percent_text(abs((float) $margin));
}

/**
 * The line under the dashboard's net profit: the margin, how many lines have
 * no known cost and how many are costed at a supplier's list price, as Profit
 * and loss says in its own notes. Without it a month of goods sold before their
 * purchase invoice reads as all profit. Pure.
 *
 * @param float|null $margin          erp_profit_margin()
 * @param int        $uncosted_lines  erp_profit_report()['uncosted_lines']
 * @param int        $supplier_lines  erp_profit_report()['supplier_cost_lines']
 * @return string
 */
function erp_profit_month_note($margin, $uncosted_lines, $supplier_lines = 0)
{
    $text = erp_profit_margin_text($margin);

    $note = ((int) $uncosted_lines > 0)
        ? lang(array('string' => 'Margin {var:1}, too high: no cost known for {var:2} line(s)', 'vars' => array($text, (int) $uncosted_lines)))
        : lang(array('string' => 'Margin {var:1}', 'vars' => $text));

    return $note . (((int) $supplier_lines > 0)
        ? '; ' . lang(array('string' => '{var:1} line(s) costed at a supplier\'s list price', 'vars' => (int) $supplier_lines))
        : '');
}

/**
 * How many of the lines at a supplier's list price are in the cost of goods
 * sold: the rest are goods lost and goods sent again. Pure.
 *
 * @param array $report erp_profit_report()
 * @return int
 */
function erp_profit_cogs_supplier_lines($report)
{
    return (int) ($report['supplier_cost_lines'] ?? 0) - (int) ($report['goods_lost']['supplier'] ?? 0) - (int) ($report['goods_sent_again']['supplier'] ?? 0);
}

/**
 * The ERP accounts among the By account rows. Pure.
 *
 * @param array $accounts  rows with account_id, 0 for a customer without an account
 * @return int[]
 */
function erp_profit_account_ids($accounts)
{
    return array_values(array_unique(array_filter(array_map('intval', array_column($accounts, 'account_id')), function ($id) {
        return $id > 0;
    })));
}

/**
 * The By account rows named by the account card.
 *
 * A row adds up all documents of one account, so it cannot take the name of
 * one of them: a document keeps the name it was issued to, also after the
 * account was renamed. An account that is gone keeps that name. Pure.
 *
 * @param array $accounts  key => row with account_id and title
 * @param array $cards     account id => title
 * @return array
 */
function erp_profit_accounts_titled($accounts, $cards)
{
    foreach ($accounts as $key => $account) {
        $title = (string) ($cards[(int) $account['account_id']] ?? '');

        if ($title !== '') {
            $accounts[$key]['title'] = $title;
        }
    }

    return $accounts;
}

/**
 * The report.
 *
 * @param string $from     Y-m-d
 * @param string $to       Y-m-d
 * @param array  $options  orders (bool): count the completed orders that
 *                         have no invoice yet
 * @return array [
 *     'totals'   => figures,
 *     'months'   => 'Y-m' => figures,
 *     'products' => [...], sorted by gross profit, highest first,
 *     'accounts' => [...], sorted by gross profit, highest first,
 *     'expenses' => erp_expense_totals() of the period,
 *     'purchase_cost_lines' => int,
 *     'estimated_lines' => int, 'uncosted_lines' => int,
 *     'supplier_cost_lines' => int, the estimated lines costed at a supplier
 *                              feed's buy price, the others at the average,
 *     'zero_cost_lines' => int, the lines with a service or a digital product
 *                          that has no cost and counts as costing nothing,
 *     'goods_lost' => erp_profit_goods_lost_fold(), the parts of the goods lost,
 *     'goods_sent_again' => erp_profit_goods_sent_again_fold(), the orders
 *                           behind the goods sent again,
 *     'exchange_rows' => int, how many exchange differences the period has,
 *     'rounding_rows' => int, how many rounded cash payments it has,
 *     'orders' => ['included' => bool, 'count' => int, 'net' => int],
 * ]
 */
function erp_profit_report($from, $to, $options = array())
{
    $from = (string) $from;
    $to = (string) $to;

    $totals = erp_profit_blank();
    $months = array();

    // Every month of the period, in order, so a month with nothing in it is
    // still a row.
    foreach (erp_profit_months($from, $to) as $month) {
        $months[$month] = erp_profit_blank();
    }

    $products = array();
    $accounts = array();
    $estimated_lines = 0;
    $supplier_lines = 0;
    $zero_cost_lines = 0;
    $purchase_cost_lines = 0;

    $documents = erp_vat_with_return_rests((array) db_items("SELECT i.id, i.direction, i.doc_type, i.status, i.parent_invoice_id,
            i.issue_date, i.currency, i.exchange_rate, i.grand_total, i.grand_total_base, i.withholding_total, i.account_id,
            COALESCE(NULLIF(i.account_title, ''), a.title) AS account_title
        FROM erp_invoices i
        LEFT JOIN erp_accounts a ON a.id = i.account_id
        WHERE i.status NOT IN ('draft', 'cancelled') AND i.doc_type IN ('invoice', 'return')
          AND i.issue_date BETWEEN '" . escape($from) . "' AND '" . escape($to) . "'
        ORDER BY i.issue_date ASC, i.id ASC"));

    $by_id = array();
    foreach ($documents as $document) {
        $by_id[(int) $document['id']] = $document;
    }

    $lines = array();
    $sales_lines = array();
    $moved_lines = array('sale' => array(), 'sales_return' => array());
    $by_document = erp_profit_document_lines(array_keys($by_id));
    $parent_ids = array();

    foreach (erp_profit_document_order(array_keys($by_id)) as $document_id) {
        $sales = ((string) $by_id[$document_id]['direction'] === 'sales');
        $kind = ((string) $by_id[$document_id]['doc_type'] === 'return') ? 'sales_return' : 'sale';

        foreach ($by_document[$document_id] ?? array() as $line) {
            $lines[(int) $line['id']] = $line;

            if ($sales) {
                $sales_lines[(int) $line['id']] = $line;
                $moved_lines[$kind][] = (int) $line['id'];
            }

            if ((int) $line['parent_line_id'] > 0) {
                $parent_ids[(int) $line['parent_line_id']] = (int) $line['parent_line_id'];
            }
        }
    }

    // The invoice lines the returns point at; those of an earlier period are
    // read here.
    $parents = array_intersect_key($lines, $parent_ids);
    $earlier = array_values(array_diff_key($parent_ids, $lines));

    foreach (erp_profit_id_lists($earlier) as $list) {
        foreach ((array) db_items("SELECT id, product_id, quantity FROM erp_invoice_items WHERE id IN (" . $list . ")") as $parent) {
            $parents[(int) $parent['id']] = $parent;
        }
    }

    // Each line's net in the base currency, the lines of a document adding up
    // to the document's own net.
    $nets = array();
    $paid_on = array();

    foreach ($by_document as $document_id => $document_lines) {
        $line_nets = erp_vat_line_bases($by_id[$document_id], $document_lines, 'erp_profit_line_net');

        foreach ($line_nets as $index => $amount) {
            $nets[(int) $document_lines[$index]['id']] = $amount;
        }

        foreach (erp_profit_lines_paid_on($by_id[$document_id], $document_lines, $line_nets) as $index => $amount) {
            $paid_on[(int) $document_lines[$index]['id']] = $amount;
        }
    }

    unset($by_document);

    // What the stock moves recorded, for the lines and for the invoice lines
    // the returns point at; a bundle line has one move per component. And what
    // each bundle line was sold with, for its estimate below.
    $move_rows = array();
    $contents = array();
    $stock = function_exists('erp_stock_ready') && erp_stock_ready();

    if ($stock) {
        $move_rows = array_merge(
            erp_profit_line_moves('sale', array_merge($moved_lines['sale'], array_keys($parents))),
            erp_profit_line_moves('sales_return', $moved_lines['sales_return'])
        );

        if (function_exists('erp_stock_bundles_ready') && erp_stock_bundles_ready()) {
            $contents = erp_profit_line_contents(array_merge(array_keys($sales_lines), array_keys($parents)));
        }
    }

    // The completed orders no invoice stands for yet, by their order date.
    $orders_info = erp_profit_uninvoiced_orders($from, $to);
    $orders_info['included'] = !empty($options['orders']);
    $with_orders = $orders_info['included'] && ($orders_info['count'] > 0);

    // Goods thrown away or missing (includes/erp/profit_goods_lost.php), and
    // what the orders at no price took (includes/erp/profit_goods_sent_again.php).
    $lost_read = erp_profit_goods_lost_read($from, $to, $orders_info['included']);
    $sent_read = erp_profit_goods_sent_again_read($from, $to);

    // Read together for the lines below, the orders' lines and these goods.
    $sources = $stock ? erp_profit_cost_sources(array_unique(array_merge(
        erp_profit_products_to_cost($sales_lines, $parents, $move_rows, $contents),
        erp_profit_goods_without_cost($lost_read['lines'], $sent_read['taken']),
        $with_orders ? erp_profit_order_products($from, $to) : array()
    ))) : array();
    $suppliers = $sources['suppliers'] ?? array();
    unset($sales_lines, $moved_lines);

    // A product's average cost today in millionths, for a line whose move is missing. A
    // bundle has no cost of its own: its components' costs add up to it. A
    // product that costs nothing without a cost has 0, and the services among
    // them, with the bundles that hold one, are kept for the report's note.
    $averages = array();
    $services = array();
    $average = function ($product_id) use (&$averages, &$average, &$services, $stock, $sources) {
        $product_id = (int) $product_id;

        if (!array_key_exists($product_id, $averages)) {
            $averages[$product_id] = null;
            $cost = $sources['costs'][$product_id] ?? null;

            if ($stock && !array_key_exists($product_id, $sources['costs'])) {
                $cost = erp_stock_cost($product_id);
            }

            $unit = is_array($cost) ? erp_price_millionths(erp_price_exact($cost, 'avg_cost')) : 0;

            // The last purchase price is a hint for the next purchase, not a cost.
            $unit = ($unit > 0) ? $unit : null;

            if (($unit === null) && !is_array($cost) && function_exists('pg_bundle_items')) {
                $parts = $sources['bundles'][$product_id] ?? pg_bundle_items($product_id);
                $unit = erp_profit_bundle_unit($parts, $average);

                if (array_intersect_key($services, array_flip(array_column($parts, 'product_id')))) {
                    $services[$product_id] = true;
                }
            }

            if ($unit === null) {
                $kind = $sources['kinds'][$product_id] ?? erp_profit_costless_products(array($product_id))[$product_id] ?? '';
                $unit = ($kind !== '') ? 0 : null;

                if ($kind === 'service') {
                    $services[$product_id] = true;
                }
            }

            $averages[$product_id] = $unit;
        }

        return $averages[$product_id];
    };

    // An invoice line's estimated unit cost in millionths: that average, else
    // the feed's buy price. A set's contents take none, in the set or as a part
    // of it that came back alone: they have none on the order's Profit card.
    $line_unit = function ($product_id, $holds, $part, &$supplied) use ($average, $suppliers) {
        $unit = erp_profit_line_unit($product_id, $holds, $average);
        $supplied = !$unit && !$holds && !$part && isset($suppliers[$product_id]);

        return $supplied ? $suppliers[$product_id] : $unit;
    };

    // A line's cost at such a unit cost, in hundredths. What rounding it leaves
    // open goes to the product's next line, so a thousand lines of one screw
    // at 0.0085 come to 8.50 and not to 10.00.
    $rests = array();
    $estimate = function ($product_id, $unit, $quantity) use (&$rests) {
        $exact = $unit * $quantity / 10000 + ($rests[$product_id] ?? 0);
        $cost = (int) round(round($exact, 6));
        $rests[$product_id] = $exact - $cost;

        return $cost;
    };

    // The move of a product that costs nothing says nothing: the other parts
    // of its bundle keep the cost their own moves recorded.
    $moves = erp_profit_move_costs(array_filter($move_rows, function ($move) use ($average) {
        return pg_stock_move_costed($move) || ($average($move['product_id']) !== 0);
    }));
    unset($move_rows);

    $product_ids = array();
    $on_behalf = erp_profit_on_behalf_blank();
    $sold_ids = array_unique(array_merge(array_column($lines, 'product_id'), array_column($parents, 'product_id')));
    $names = erp_profit_products($sold_ids);
    $cards = erp_profit_gift_card_products($sold_ids, $names);

    foreach ($lines as $line) {
        $document = $by_id[(int) $line['invoice_id']];
        $month = substr((string) $document['issue_date'], 0, 7);
        $net = $nets[(int) $line['id']];
        $sales = ((string) $document['direction'] === 'sales');
        $return = ((string) $document['doc_type'] === 'return');
        $product_id = (int) $line['product_id'];
        $quantity = (float) $line['quantity'];

        // Money paid for a customer is neither a sale nor a cost.
        if (erp_on_behalf_marked($line)) {
            $on_behalf['count']++;
            $on_behalf[$sales ? 'invoiced' : 'paid'] += ($return ? -1 : 1) * ($sales ? $net : $paid_on[(int) $line['id']]);
            continue;
        }

        if (!$sales) {
            // A purchase line with a product goes into stock and comes back
            // as cost of goods when sold; one without is a cost now.
            if ($product_id === 0) {
                $amount = $return ? -$net : $net;
                $totals['purchase_costs'] += $amount;
                $months[$month]['purchase_costs'] += $amount;
                $purchase_cost_lines++;
            }
            continue;
        }

        // The cost of the goods on this line.
        $cost = 0;
        $estimated = false;
        $supplied = false;
        $costed = true;

        // A kept part of a set that came back later counts by itself, never as
        // a share of the set's contents.
        $part = false;

        if ($return && ((int) $line['parent_line_id'] > 0) && isset($parents[(int) $line['parent_line_id']])) {
            $parent = $parents[(int) $line['parent_line_id']];
            $part = erp_profit_line_is_part($line, $parent);
            $product_id = ($product_id > 0) ? $product_id : (int) $parent['product_id'];
        }

        $holds = $contents[(int) $line['id']] ?? ($part ? array() : ($contents[(int) $line['parent_line_id']] ?? array()));

        // A gift card is no sale: its money counts in the order it pays.
        if (isset($cards[$product_id])) {
            unset($parent);
            continue;
        }

        if ($product_id > 0) {
            $key = ($return ? 'sales_return:' : 'sale:') . (int) $line['id'];

            // A line with a move of no cost is not in $moves
            // (erp_profit_move_costs()): its cost was unknown, not nothing.
            if (isset($moves[$key])) {
                $cost = $moves[$key];
            } elseif ($return && !$part && isset($parent) && isset($moves['sale:' . (int) $parent['id']]) && ((float) $parent['quantity'] > 0)) {
                $cost = (int) round($moves['sale:' . (int) $parent['id']] * $quantity / (float) $parent['quantity']);
            } elseif (($unit = $line_unit($product_id, $holds, $part, $supplied)) !== null) {
                $cost = $return ? -$estimate($product_id, $unit, -$quantity) : $estimate($product_id, $unit, $quantity);
                $estimated = ($unit > 0);
            } else {
                $costed = false;
            }

            $parts = array_column($holds, 'product_id');
            $zero_cost_lines += (!$supplied && array_intersect_key($services, array_flip($parts ?: array($product_id)))) ? 1 : 0;
        }

        // The money was the set's, and the units are none of it.
        if ($part && ((int) $parent['product_id'] > 0)) {
            $product_id = (int) $parent['product_id'];
            $quantity = 0.0;
        }

        unset($parent);

        if ($estimated) {
            $estimated_lines++;
            $supplier_lines += $supplied ? 1 : 0;
        }

        $sign = $return ? -1 : 1;

        if ($return) {
            $totals['returns'] += $net;
            $months[$month]['returns'] += $net;
        } else {
            $totals['sales'] += $net;
            $months[$month]['sales'] += $net;
        }

        $totals['cogs'] += $sign * $cost;
        $months[$month]['cogs'] += $sign * $cost;

        if ($estimated) {
            $totals['cogs_estimated'] += $sign * $cost;
            $months[$month]['cogs_estimated'] += $sign * $cost;
        }

        // By product; the lines with none share one row.
        $product_key = ($product_id > 0) ? $product_id : 0;

        if (!isset($products[$product_key])) {
            $products[$product_key] = array('product_id' => $product_key, 'quantity' => 0.0, 'revenue' => 0, 'cost' => 0, 'estimated' => 0, 'supplier' => 0, 'uncosted' => 0, 'lines' => 0);
        }

        $products[$product_key]['quantity'] += $sign * $quantity;
        $products[$product_key]['revenue'] += $sign * $net;
        $products[$product_key]['cost'] += $sign * $cost;
        $products[$product_key]['estimated'] += $estimated ? 1 : 0;
        $products[$product_key]['supplier'] += $supplied ? 1 : 0;
        $products[$product_key]['uncosted'] += $costed ? 0 : 1;
        $products[$product_key]['lines']++;

        if ($product_id > 0) {
            $product_ids[$product_id] = $product_id;
        }

        // By account.
        $account_key = (int) $document['account_id'];

        if (!isset($accounts[$account_key])) {
            $accounts[$account_key] = array('account_id' => $account_key, 'title' => (string) $document['account_title'], 'documents' => array(), 'revenue' => 0, 'cost' => 0, 'estimated' => 0);
        }

        $accounts[$account_key]['documents'][(int) $document['id']] = true;
        $accounts[$account_key]['revenue'] += $sign * $net;
        $accounts[$account_key]['cost'] += $sign * $cost;
        $accounts[$account_key]['estimated'] += $estimated ? 1 : 0;
    }

    // The rounding rest of each foreign invoice a return of the period
    // completed. A product an earlier return gave back whole has no line in
    // the completing one: its row is then opened by the rest.
    $document_rests = erp_profit_return_rests($documents);
    $cards = erp_profit_gift_card_products(array_keys(array_replace(array(), ...array_values($document_rests))));

    foreach ($document_rests as $document_id => $rest) {
        $document = $by_id[$document_id];
        $month = substr((string) $document['issue_date'], 0, 7);

        if (isset($rest[-1])) {
            $on_behalf[((string) $document['direction'] === 'sales') ? 'invoiced' : 'paid'] -= $rest[-1];
            unset($rest[-1]);
        }

        foreach ($rest as $product_id => $amount) {
            if ((string) $document['direction'] !== 'sales') {
                if ($product_id === 0) {
                    $totals['purchase_costs'] -= $amount;
                    $months[$month]['purchase_costs'] -= $amount;
                }
                continue;
            }

            if (isset($cards[$product_id])) {
                continue;
            }

            if (!isset($products[$product_id])) {
                $products[$product_id] = array('product_id' => $product_id, 'quantity' => 0.0, 'revenue' => 0, 'cost' => 0, 'estimated' => 0, 'supplier' => 0, 'uncosted' => 0, 'lines' => 0);
            }

            if ($product_id > 0) {
                $product_ids[$product_id] = $product_id;
            }

            $totals['returns'] += $amount;
            $months[$month]['returns'] += $amount;
            $products[$product_id]['revenue'] -= $amount;

            // The document's own lines open the row, unless all are gift cards.
            $account_key = (int) $document['account_id'];

            if (!isset($accounts[$account_key])) {
                $accounts[$account_key] = array('account_id' => $account_key, 'title' => (string) $document['account_title'], 'documents' => array($document_id => true), 'revenue' => 0, 'cost' => 0, 'estimated' => 0);
            }

            $accounts[$account_key]['revenue'] -= $amount;
        }
    }

    // The completed orders no invoice stands for yet.
    if ($with_orders) {
        foreach (erp_profit_order_lines($from, $to) as $line) {
            if ($line['gift_card']) {
                continue;
            }

            if ($line['on_behalf']) {
                $on_behalf['count']++;
                $on_behalf['invoiced'] += $line['net'];
                continue;
            }

            $month = $line['month'];
            $net = $line['net'];
            $product_id = $line['product_id'];
            $quantity = $line['quantity'];
            $cost = 0;
            $supplied = false;
            $costed = true;

            // A line given back whole before it was sent needs no cost.
            if (($product_id > 0) && ($quantity > 0)) {
                $unit = $average($product_id);

                if (!$unit && isset($suppliers[$product_id])) {
                    $unit = $suppliers[$product_id];
                    $supplied = true;
                }

                if ($unit !== null) {
                    $cost = $estimate($product_id, $unit, $quantity);
                } else {
                    $costed = false;
                }

                $zero_cost_lines += (!$supplied && isset($services[$product_id])) ? 1 : 0;
            }

            $totals['order_sales'] += $net;
            $totals['cogs'] += $cost;
            $totals['cogs_estimated'] += $cost;

            if (isset($months[$month])) {
                $months[$month]['order_sales'] += $net;
                $months[$month]['cogs'] += $cost;
                $months[$month]['cogs_estimated'] += $cost;
            }

            $supplied = $supplied && ($cost !== 0);

            if ($cost !== 0) {
                $estimated_lines++;
                $supplier_lines += $supplied ? 1 : 0;
            }

            $product_key = ($product_id > 0) ? $product_id : 0;

            if (!isset($products[$product_key])) {
                $products[$product_key] = array('product_id' => $product_key, 'quantity' => 0.0, 'revenue' => 0, 'cost' => 0, 'estimated' => 0, 'supplier' => 0, 'uncosted' => 0, 'lines' => 0);
            }

            $products[$product_key]['quantity'] += $quantity;
            $products[$product_key]['revenue'] += $net;
            $products[$product_key]['cost'] += $cost;
            $products[$product_key]['estimated'] += ($cost !== 0) ? 1 : 0;
            $products[$product_key]['supplier'] += $supplied ? 1 : 0;
            $products[$product_key]['uncosted'] += $costed ? 0 : 1;
            $products[$product_key]['lines']++;

            if ($product_id > 0) {
                $product_ids[$product_id] = $product_id;
            }

            // An order with an account joins that account's row; one without
            // gets a row of its own customer.
            $account_key = erp_profit_order_account_key($line);

            if (!isset($accounts[$account_key])) {
                $accounts[$account_key] = array('account_id' => max(0, $line['account_id']), 'title' => $line['customer'], 'documents' => array(), 'revenue' => 0, 'cost' => 0, 'estimated' => 0);
            }

            $accounts[$account_key]['documents']['o' . $line['order_id']] = true;
            $accounts[$account_key]['revenue'] += $net;
            $accounts[$account_key]['cost'] += $cost;
            $accounts[$account_key]['estimated'] += ($cost !== 0) ? 1 : 0;
        }
    }

    // Expenses, month by month.
    $expenses = function_exists('erp_expense_totals') ? erp_expense_totals($from, $to) : array('categories' => array(), 'total' => array('cost' => 0));

    $paid_expenses = erp_profit_on_behalf_expenses($from, $to);
    $expenses = erp_profit_expenses_without_on_behalf($expenses, $paid_expenses['categories']);
    $on_behalf['count'] += $paid_expenses['count'];
    $on_behalf['paid'] += $paid_expenses['paid'];

    if (function_exists('erp_expenses_ready') && erp_expenses_ready()) {
        foreach ((array) db_items("SELECT DATE_FORMAT(expense_date, '%Y-%m') AS month,
                SUM(total_base - IF(tax_deductible = 1, tax_base, 0)) AS cost
            FROM erp_expenses
            WHERE status <> 'cancelled' AND expense_date BETWEEN '" . escape($from) . "' AND '" . escape($to) . "'
            GROUP BY DATE_FORMAT(expense_date, '%Y-%m')") as $row) {
            $cost = (int) $row['cost'] - ($paid_expenses['months'][(string) $row['month']] ?? 0);

            if (isset($months[(string) $row['month']])) {
                $months[(string) $row['month']]['expenses'] += $cost;
            }
            $totals['expenses'] += $cost;
        }
    }

    // Small remainders closed on invoices (includes/erp/remainder.php).
    erp_remainder_profit($totals, $months, $from, $to);

    $exchange_rows = 0;

    foreach (erp_profit_exchange_by_month($from, $to) as $month => $exchange) {
        $totals['exchange_difference'] += $exchange['amount'];
        $exchange_rows += $exchange['rows'];

        if (isset($months[$month])) {
            $months[$month]['exchange_difference'] += $exchange['amount'];
        }
    }

    // Cash payments rounded to a coin (includes/erp/cash_rounding.php).
    $rounding_rows = 0;

    foreach (erp_cash_rounding_by_month($from, $to) as $month => $rounding) {
        $totals['cash_rounding'] += $rounding['amount'];
        $rounding_rows += $rounding['rows'];

        if (isset($months[$month])) {
            $months[$month]['cash_rounding'] += $rounding['amount'];
        }
    }

    $goods_lost = erp_profit_goods_lost_fold($lost_read['lines'], $lost_read['counts'], $lost_read['picks'], BASE_CURRENCY_CODE, $suppliers);
    $totals['goods_lost'] = $goods_lost['total'];

    foreach ($goods_lost['months'] as $month => $amount) {
        if (isset($months[$month])) {
            $months[$month]['goods_lost'] += $amount;
        }
    }

    $sent_again = erp_profit_goods_sent_again_fold($sent_read['orders'], $sent_read['taken'], $sent_read['moves'], $sent_read['back'],
        $sent_read['start'], $sent_read['end'], BASE_CURRENCY_CODE, $suppliers);
    $totals['goods_sent_again'] = $sent_again['total'];

    foreach ($sent_again['months'] as $month => $amount) {
        if (isset($months[$month])) {
            $months[$month]['goods_sent_again'] += $amount;
        }
    }

    $unit = erp_home_unit();

    foreach ($months as $key => $figures) {
        $months[$key] = erp_profit_finish($figures, $unit);
    }

    $totals = erp_profit_finish($totals, $unit);

    // Names of the products; those of the lines are read above.
    $names += erp_profit_products(array_diff_key($product_ids, $names));

    foreach ($products as $key => $product) {
        $products[$key]['sku'] = isset($names[$key]) ? (string) $names[$key]['name'] : '';
        $products[$key]['name'] = ($key === 0)
            ? lang('Lines without a product (services, shipping)')
            : (isset($names[$key]) ? (((string) $names[$key]['short_description'] !== '') ? (string) $names[$key]['short_description'] : (string) $names[$key]['name']) : ('#' . $key));
        $products[$key] = erp_profit_product_figures($products[$key], $unit);
    }

    $cards = array();
    foreach (array_chunk(erp_profit_account_ids($accounts), 500) as $chunk) {
        foreach ((array) db_items("SELECT id, title FROM erp_accounts WHERE id IN (" . implode(',', $chunk) . ")") as $card) {
            $cards[(int) $card['id']] = (string) $card['title'];
        }
    }

    $accounts = erp_profit_accounts_titled($accounts, $cards);

    foreach ($accounts as $key => $account) {
        $accounts[$key]['documents'] = count($account['documents']);
        $accounts[$key]['cost'] = pg_round_to_step($account['cost'], $unit);
        $accounts[$key]['profit'] = $account['revenue'] - $accounts[$key]['cost'];
        $accounts[$key]['margin'] = erp_profit_margin($accounts[$key]['profit'], $account['revenue']);

        if ($accounts[$key]['title'] === '') {
            $accounts[$key]['title'] = ((int) $account['account_id'] > 0) ? ('#' . (int) $account['account_id']) : lang('No account');
        }
    }

    $by_profit = function ($a, $b) {
        return ($b['profit'] <=> $a['profit']) ?: ($b['revenue'] <=> $a['revenue']);
    };

    uasort($products, $by_profit);
    uasort($accounts, $by_profit);

    return array(
        'from' => $from,
        'to' => $to,
        'totals' => $totals,
        'months' => $months,
        'products' => array_values($products),
        'accounts' => array_values($accounts),
        'expenses' => $expenses,
        'purchase_cost_lines' => $purchase_cost_lines,
        'estimated_lines' => $estimated_lines + $goods_lost['supplier'] + $sent_again['supplier'],
        'supplier_cost_lines' => $supplier_lines + $goods_lost['supplier'] + $sent_again['supplier'],
        'uncosted_lines' => array_sum(array_column($products, 'uncosted')) + $goods_lost['uncosted'] + $sent_again['uncosted'],
        'zero_cost_lines' => $zero_cost_lines + $sent_again['zero_cost'],
        'goods_lost' => $goods_lost,
        'goods_sent_again' => $sent_again,
        'exchange_rows' => $exchange_rows,
        'rounding_rows' => $rounding_rows,
        'orders' => $orders_info,
        'on_behalf' => erp_profit_on_behalf_finish($on_behalf),
    );
}

/**
 * The SQL that picks the completed orders of a period no invoice stands for:
 * a finished sale (erp_order_billable_sql()) whose invoice link is empty - a
 * cancelled invoice empties it again, and counts for nothing itself.
 *
 * An order placed before the day the books start is left out: the purchases
 * and expenses of that time are not in the books, so its sale alone would read
 * as profit. An order invoiced outside Pinegrap stays in: the mark says who
 * wrote its invoice, not that nothing was sold, and what it cost is here.
 * Goods sent again at no price are no sale: their cost has a line of its own
 * (erp_profit_goods_sent_again_read()).
 *
 * @param string $from
 * @param string $to
 * @return string  WHERE condition over orders
 */
function erp_profit_orders_where($from, $to)
{
    $start = strtotime((string) $from . ' 00:00:00');
    $end = strtotime((string) $to . ' 23:59:59');

    return erp_profit_order_open_sql() . "
        AND orders.order_date BETWEEN '" . (int) $start . "' AND '" . (int) $end . "'";
}

/**
 * erp_profit_orders_where() for an order of any day.
 *
 * @return string  WHERE condition over orders
 */
function erp_profit_order_open_sql()
{
    return erp_order_billable_sql('orders.status') . " AND orders.erp_invoice_id = 0
        AND NOT " . erp_order_before_books_sql('orders') . '
        AND NOT ' . erp_order_sent_again_sql('orders');
}

/**
 * The part of one of an order's amounts that went back with its refunds:
 * orders.refunded_amount is money paid back, tax included, so an amount
 * without tax (or the tax) loses the same share of itself as the order did.
 * An order refunded in full keeps nothing. The order profit takes a refund
 * off its revenue by the same rule (erp_order_profit_revenue()). Pure.
 *
 * @param int   $amount  minor units of the order's currency
 * @param array $order   total, gift_card_discount, refunded_amount (erp_profit_given_back_sql())
 * @return int
 */
function erp_profit_order_refunded($amount, $order)
{
    $gross = (int) ($order['total'] ?? 0) + (int) ($order['gift_card_discount'] ?? 0);
    $refunded = min($gross, (int) ($order['refunded_amount'] ?? 0));

    return (($gross > 0) && ($refunded > 0)) ? (int) round($refunded * (int) $amount / $gross) : 0;
}

/**
 * What an order's returns gave back of the part gift cards or store credit
 * paid, as SQL over the orders row, or '' before the rows exist.
 * orders.refunded_amount holds payment money alone, while the revenue of an
 * order takes in the part the cards paid.
 *
 * @return string
 */
function erp_profit_cards_back_sql()
{
    return pg_schema_has('order_refunds', 'refund_type')
        ? "(SELECT COALESCE(SUM(order_refunds.amount_cents), 0) FROM order_refunds WHERE order_refunds.order_id = orders.id AND order_refunds.refund_type = 'return_gift_card')"
        : '';
}

/**
 * All the money an order gave back, as SQL over the orders row: what the
 * profit figures read as refunded_amount.
 *
 * @return string
 */
function erp_profit_given_back_sql()
{
    $cards = erp_profit_cards_back_sql();

    return '(' . (pg_schema_has('orders', 'refunded_amount') ? 'COALESCE(orders.refunded_amount, 0)' : '0') . (($cards !== '') ? ' + ' . $cards : '') . ')';
}

/**
 * An amount of an order less the part its refunds gave back, in SQL over the
 * orders table: erp_profit_order_refunded() for a sum. Pure.
 *
 * @param string $amount        SQL over one order's amounts
 * @param bool   $has_refunded  orders.refunded_amount exists
 * @param string $exchanged     SQL of what else went back, taken off as a
 *                              refund is: the cards' part
 *                              (erp_profit_cards_back_sql()), what the order's
 *                              returns paid other orders with
 * @return string
 */
function erp_profit_order_left_sql($amount, $has_refunded, $exchanged = '')
{
    if (!$has_refunded) {
        return $amount;
    }

    $gross = '(orders.total + orders.gift_card_discount)';
    $back = 'COALESCE(orders.refunded_amount, 0)' . (($exchanged !== '') ? ' + ' . $exchanged : '');

    return '((' . $amount . ') - COALESCE(ROUND(LEAST(' . $gross . ', GREATEST(0, ' . $back . '))'
        . ' * (' . $amount . ') / NULLIF(' . $gross . ', 0)), 0))';
}

/**
 * How many completed orders of the period have no invoice, and what they
 * come to without tax, less what was refunded on them.
 *
 * @param string $from
 * @param string $to
 * @return array ['count' => int, 'net' => int]
 */
function erp_profit_uninvoiced_orders($from, $to)
{
    if (!function_exists('waf_table_has_column') || !waf_table_has_column('orders', 'erp_invoice_id')) {
        return array('count' => 0, 'net' => 0);
    }

    // An order kept in another currency counts in base units at its rate
    // (includes/fn/order_currency.php).
    $row = db_item("SELECT COUNT(*) AS count, COALESCE(SUM(" . pg_order_base_sql(erp_profit_order_left_sql('orders.total + orders.gift_card_discount - COALESCE(orders.tax, 0)', pg_schema_has('orders', 'refunded_amount'), erp_profit_cards_back_sql())) . "), 0) AS net
        FROM orders WHERE " . erp_profit_orders_where($from, $to));

    $count = is_array($row) ? (int) $row['count'] : 0;
    $net = is_array($row) ? (int) $row['net'] : 0;

    if ($count === 0) {
        return array('count' => $count, 'net' => $net);
    }

    // The gift card lines come off, and an order of nothing else is no sale.
    // So does money paid on the customer's behalf, but its order still waits
    // for an invoice and is counted.
    $ids = (array) db_values("SELECT DISTINCT orders.id FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id AND order_items.saved_for_later = 0
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE " . erp_profit_orders_where($from, $to) . "
            AND (products.gift_card = 1" . (erp_on_behalf_ready('products') ? ' OR products.on_behalf = 1' : '') . " OR (products.id IS NULL
                AND EXISTS (SELECT 1 FROM gift_cards WHERE gift_cards.order_item_id = order_items.id)))");
    $only_cards = array();

    foreach (erp_profit_order_lines($from, $to, $ids) as $line) {
        $only_cards[$line['order_id']] = $line['gift_card'] && ($only_cards[$line['order_id']] ?? true);

        if ($line['gift_card'] || $line['on_behalf']) {
            $net -= $line['net'];
        }
    }

    return array('count' => $count - count(array_filter($only_cards)), 'net' => $net);
}

/**
 * The orders of a list one by one, in the list's order, read a batch at a
 * time. An order the read no longer finds is left out.
 *
 * @param int[]    $ids
 * @param callable $read  gets the ids of a batch, returns id => entry
 * @param int      $size  orders in memory at once
 * @return Generator
 */
function erp_profit_order_batches(array $ids, $read, $size = 500)
{
    foreach (array_chunk($ids, $size) as $batch) {
        $found = $read($batch);

        foreach ($batch as $id) {
            if (isset($found[$id])) {
                yield $found[$id];
            }
        }
    }
}

/**
 * A refund over the lines of an order: the units given back before they were
 * sent are no sale, so it comes off their worth first, and what is more off
 * what is left of every line. Pure.
 *
 * @param int   $refunded  the refund without tax, at most the sum of $nets
 * @param int[] $nets      line => its amount without tax
 * @param array $gone      line => the part of its units given back unsent, 0 to 1
 * @return int[] line => what comes off it
 */
function erp_profit_refund_over_lines($refunded, array $nets, array $gone)
{
    $worth = array();

    foreach (array_intersect_key($gone, $nets) as $index => $part) {
        $worth[$index] = (int) round(max(0, $nets[$index]) * max(0, min(1, $part)));
    }

    $named = max(0, min((int) $refunded, array_sum($worth)));
    $back = ($named > 0) ? erp_allocate($named, $worth) : array();
    $left = array();

    foreach ($nets as $index => $net) {
        $left[$index] = $net - ($back[$index] ?? 0);
    }

    $rest = erp_allocate((int) $refunded - $named, $left);

    foreach ($rest as $index => $amount) {
        $rest[$index] = $amount + ($back[$index] ?? 0);
    }

    return $rest;
}

/**
 * The lines the uninvoiced orders of a period would be invoiced with, one
 * entry per line: order, month, product, quantity, whether it is a gift card
 * (which the report leaves out), whether it was paid on the customer's behalf
 * (erp_on_behalf_order_lines(), left out too) and net (without tax, in the
 * base currency: an order kept in another one is converted at its rate,
 * pg_order_base_amount(); charged_net is in the order's own). Only the lines the checkout
 * charged count (erp_order_charged_items()): a recurring line that starts
 * later took no money, and a refund comes off the lines whose units went back
 * unsent, then off all by their amounts (charged_refund,
 * erp_profit_refund_over_lines()), except that one which names its lines is told apart between
 * a gift card, what was paid on and the goods (erp_order_profit_given_back()),
 * so the sum without the first two meets erp_profit_uninvoiced_orders(). The net
 * of a line paid on takes its refund whole: it was charged without a tax, so
 * no part of the money given back is one. The quantity
 * is what was not given back before it was sent, by the order
 * profit's reader (erp_order_profit_with_unsent()). The lines are given one by
 * one, so a year of a busy shop is never held in memory.
 *
 * @param string     $from
 * @param string     $to
 * @param int[]|null $ids   these orders instead of the period's
 * @return Generator
 */
function erp_profit_order_lines($from, $to, $ids = null)
{
    if ($ids === null) {
        $ids = (array) db_values("SELECT orders.id FROM orders WHERE " . erp_profit_orders_where($from, $to) . "
            ORDER BY orders.order_date ASC, orders.id ASC");
    }

    $ids = array_map('intval', (array) $ids);

    $read = function (array $batch) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

        $in = implode(',', $batch);
        $found = array();
        $discounts = pg_order_line_discounts($batch);

        foreach (erp_order_profit_with_unsent(db_items("SELECT orders.*, " . erp_profit_given_back_sql() . " AS refunded_amount
            FROM orders WHERE orders.id IN (" . $in . ")")) as $order) {
            $order['line_discounts'] = $discounts[(int) $order['id']] ?? array();
            $found[(int) $order['id']] = array('order' => $order, 'items' => array());
        }

        foreach (erp_profit_mark_on_behalf(erp_profit_mark_gift_cards(db_items("SELECT order_items.*, " . pg_order_line_title_sql() . " AS short_description, products.tax_rate AS product_tax_rate,
                products.start AS product_start, products.selection_type AS product_selection_type" . pg_line_include_tax_select_sql() . "
            FROM order_items
            LEFT JOIN products ON order_items.product_id = products.id
            WHERE order_items.order_id IN (" . $in . ") AND order_items.saved_for_later = 0
            ORDER BY order_items.id ASC")), array_map(function ($entry) {
                return (int) $entry['order']['erp_invoice_id'];
            }, $found)) as $item) {
            if (isset($found[(int) $item['order_id']])) {
                $found[(int) $item['order_id']]['items'][] = $item;
            }
        }

        return $found;
    };

    foreach (erp_profit_order_batches($ids, $read) as $entry) {
        $order = $entry['order'];
        $order_items = $entry['items'];

        // The invoice would carry the charged lines alone; an order with only
        // unstarted subscription lines has nothing to count yet.
        $order_items = erp_order_charged_items($order, $order_items);

        if (empty($order_items)) {
            continue;
        }

        $built = erp_order_lines($order, $order_items);
        $cards = array_filter(array_column($order_items, 'gift_card', 'id'));
        $paid_on = array_filter(array_column($order_items, 'on_behalf', 'id'));
        $month = date('Y-m', (int) $order['order_date']);
        $customer = trim((string) $order['billing_company']);
        $customer = ($customer !== '') ? $customer : pg_person_name($order['billing_first_name'], $order['billing_last_name'], $order['billing_country'] ?? '');

        $nets = array();

        $gone = array();

        foreach ($built['lines'] as $index => $line) {
            $nets[$index] = (int) $line['line_total'] - (int) $line['discount_amount'];
            $unsent = (int) ($order['unsent'][(int) ($line['order_item_id'] ?? 0)] ?? 0);

            if (($unsent > 0) && ((float) $line['quantity'] > 0)) {
                $gone[$index] = $unsent / (float) $line['quantity'];
            }
        }

        $refunds = erp_profit_refund_over_lines(erp_profit_order_refunded(array_sum($nets), $order), $nets, $gone);
        $refunded = array_sum($refunds);

        // What is no sale: gift cards, and what was paid on.
        $aside = array('cards' => array(), 'on_behalf' => array());
        $aside_items = array();
        $passed_back = array();

        foreach ($built['lines'] as $index => $line) {
            $item_id = (int) ($line['order_item_id'] ?? 0);

            if (isset($cards[$item_id])) {
                $aside['cards'][$index] = $nets[$index];
                $aside_items['cards'][$item_id] = true;
            } elseif (isset($paid_on[$item_id])) {
                $aside['on_behalf'][$index] = $nets[$index];
                $aside_items['on_behalf'][$item_id] = true;
            }
        }

        if (!empty($aside_items) && ($refunded > 0)) {
            $charge_tax = (int) $order['total'] + (int) ($order['gift_card_discount'] ?? 0) - (int) $order['tax'] - array_sum($nets);
            $back = array();
            $taken = 0;
            $so_far = array();
            $so_far_nets = array();

            // The cards first, then the cards and what was paid on together:
            // the difference is the second's own part of the refund.
            foreach (array_keys($aside_items) as $kind) {
                $so_far += $aside_items[$kind];
                $so_far_nets += $aside[$kind];
                $read_items = $order_items;

                foreach ($read_items as $at => $item) {
                    $read_items[$at]['gift_card'] = isset($so_far[(int) $item['id']]);
                }

                require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_returns.php');
                $goods = erp_order_profit_given_back($order, erp_order_profit_card_refunds_read($order, $read_items), $charge_tax, array_sum($so_far_nets))['amount'];
                $part = max(0, min(array_sum($aside[$kind]), $refunded - $goods - $taken));

                $back += erp_allocate($part, $aside[$kind]);

                if ($kind === 'on_behalf') {
                    // No tax came off this part: it is the money given back
                    // less what the goods gave back with theirs.
                    $goods_net = array_sum($nets) - array_sum($so_far_nets);
                    $goods_gross = (int) $order['total'] + (int) ($order['gift_card_discount'] ?? 0) - array_sum($so_far_nets);
                    $gave = ($goods_net > 0) ? (int) round($goods * $goods_gross / $goods_net) : 0;
                    $passed_back = erp_allocate(max(0, min(array_sum($aside[$kind]), (int) $order['refunded_amount'] - $gave - $taken)), $aside[$kind]);
                }

                $taken += $part;
            }

            $refunds = $back + erp_profit_refund_over_lines($refunded - $taken, array_diff_key($nets, $so_far_nets), $gone);
        }

        foreach ($built['lines'] as $index => $line) {
            $net = $nets[$index] - (int) ($refunds[$index] ?? 0);
            $unsent = (int) ($order['unsent'][(int) ($line['order_item_id'] ?? 0)] ?? 0);

            yield array(
                'order_id' => (int) $order['id'],
                'order_item_id' => (int) ($line['order_item_id'] ?? 0),
                'account_id' => (int) ($order['erp_account_id'] ?? 0),
                'contact_id' => (int) ($order['contact_id'] ?? 0),
                'customer' => ($customer !== '') ? $customer : ('#' . (string) $order['order_number']),
                'month' => $month,
                'product_id' => (int) ($line['product_id'] ?? 0),
                'quantity' => max(0.0, (float) ($line['quantity'] ?? 0) - $unsent),
                'net' => pg_order_base_amount(isset($passed_back[$index]) ? $nets[$index] - $passed_back[$index] : $net, $order),
                'charged_net' => $net,
                'charged_refund' => (int) ($refunds[$index] ?? 0),
                'gift_card' => isset($cards[(int) ($line['order_item_id'] ?? 0)]),
                'on_behalf' => isset($paid_on[(int) ($line['order_item_id'] ?? 0)]),
            );
        }
    }
}

/**
 * The rows of the workbook's first sheet: the period, then every row the
 * statement of erp_profit.php draws, in its order and with its words; a row
 * the screen leaves out is left out here too. The rows the screen draws small
 * open the row above and are no part of the sum: they start with spaces.
 *
 * @param array $report           erp_profit_report()
 * @param int   $gift_cards_sold  pg_gift_card_sales_between() of its days
 * @return array [label, amount, margin where the screen shows one]
 */
function erp_profit_summary_rows($report, $gift_cards_sold)
{
    $totals = $report['totals'];
    $detail = '    ';
    $margin = function ($profit) use ($totals) {
        $value = erp_profit_margin($profit, $totals['revenue']);

        return ($value !== null) ? (float) $value : '';
    };

    $rows = array(
        array(lang('Period'), array('t' => 'date', 'v' => (string) $report['from'])),
        array('', array('t' => 'date', 'v' => (string) $report['to'])),
        array(lang('Sales'), $totals['sales']),
    );

    if (!empty($report['orders']['included'])) {
        $rows[] = array(lang('Completed orders without an invoice'), $totals['order_sales']);
    }

    $rows[] = array(lang('Returns'), -$totals['returns']);
    $rows[] = array(lang('Net sales'), $totals['revenue']);

    if ((int) $gift_cards_sold !== 0) {
        $rows[] = array($detail . lang('Gift cards sold, not in net sales'), (int) $gift_cards_sold);
    }

    if ((int) ($report['on_behalf']['count'] ?? 0) > 0) {
        $left = erp_profit_on_behalf_left($report['on_behalf']);
        $rows[] = array($detail . lang('Paid on the customer\'s behalf') . ': ' . lang('Invoiced'), $report['on_behalf']['invoiced']);
        $rows[] = array($detail . lang('Paid on the customer\'s behalf') . ': ' . lang('Paid on so far'), $report['on_behalf']['paid']);
        $rows[] = array($detail . lang('Paid on the customer\'s behalf') . ': ' . $left['label'], $left['amount']);
    }

    $rows[] = array(lang('Cost of goods sold'), -$totals['cogs']);

    if ((int) $totals['cogs_estimated'] !== 0) {
        $rows[] = array($detail . ((erp_profit_cogs_supplier_lines($report) > 0)
            ? lang('Of the cost of goods, estimated at today\'s average cost or a supplier\'s list price')
            : lang('Of the cost of goods, estimated at today\'s average cost')), $totals['cogs_estimated']);
    }

    $lost_parts = erp_profit_goods_lost_parts($report['goods_lost']);

    if ($lost_parts) {
        $rows[] = array(lang('Goods lost'), -$totals['goods_lost']);

        foreach ($lost_parts as $part) {
            $rows[] = array($detail . $part['label'], -$part['amount']);
        }
    }

    $sent_parts = erp_profit_goods_sent_again_parts($report['goods_sent_again']);

    if ($sent_parts) {
        $rows[] = array(lang('Goods sent again'), -$totals['goods_sent_again']);

        foreach ($sent_parts as $part) {
            $rows[] = array($detail . $part['label'], -$part['amount']);
        }
    }

    $rows[] = array(lang('Gross profit'), $totals['gross'], $margin($totals['gross']));
    $rows[] = array(lang('Costs from purchase invoices'), -$totals['purchase_costs']);
    $rows[] = array(lang('Expenses'), -$totals['expenses']);

    foreach ((array) ($report['expenses']['categories'] ?? array()) as $category) {
        $rows[] = array($detail . trim($category['name'] . ' ' . $category['code']), -$category['cost']);
    }

    if ((int) $totals['given_up'] !== 0) {
        $rows[] = array(lang('Small remainders given up'), -$totals['given_up']);
    }

    if ((int) $report['exchange_rows'] > 0) {
        $rows[] = array(lang('Exchange difference (realised)'), $totals['exchange_difference']);
    }

    if ((int) $report['rounding_rows'] > 0) {
        $rows[] = array(lang('Cash rounding'), $totals['cash_rounding']);
    }

    $rows[] = array(lang('Net profit'), array('t' => 'money_bold', 'v' => $totals['net']), $margin($totals['net']));

    return $rows;
}

/**
 * The report as a workbook: the summary, the months, the products, the
 * accounts and the expense categories.
 *
 * @param array  $report  erp_profit_report()
 * @param string $path    Where to write the .xlsx
 * @return bool
 */
function erp_profit_workbook($report, $path)
{
    $base = erp_base_currency();
    $money = function ($label, $width = 16) use ($base) {
        return array('label' => $label . ' (' . $base . ')', 'type' => 'money', 'width' => $width);
    };

    // The gift cards sold are asked as the screen asks them, for the same days.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_sales.php');
    $summary_rows = erp_profit_summary_rows($report, pg_gift_card_sales_between($report['from'], $report['to']));

    $has_exchange = ((int) $report['exchange_rows'] > 0);
    $has_rounding = ((int) $report['rounding_rows'] > 0);

    if ((int) $report['supplier_cost_lines'] > 0) {
        $at_average = (int) $report['estimated_lines'] - (int) $report['supplier_cost_lines'];

        if ($at_average > 0) {
            $summary_rows[] = array(lang('Lines costed at today\'s average cost (estimated)'), array('t' => 'int', 'v' => $at_average));
        }

        $summary_rows[] = array(lang('Lines costed at a supplier\'s list price (estimated)'), array('t' => 'int', 'v' => (int) $report['supplier_cost_lines']));
    }

    if ((int) $report['uncosted_lines'] > 0) {
        $summary_rows[] = array(lang('Lines of products with no cost known (profit overstated)'), array('t' => 'int', 'v' => (int) $report['uncosted_lines']));
    }

    if ((int) $report['zero_cost_lines'] > 0) {
        $summary_rows[] = array(lang('Lines of services and digital products without a cost (counted as 0)'), array('t' => 'int', 'v' => (int) $report['zero_cost_lines']));
    }

    $sheets = array();

    $sheets['summary'] = array('title' => lang('Profit and loss'), 'columns' => array(
        array('label' => lang('Line item'), 'type' => 'text', 'width' => 44),
        $money(lang('Amount'), 20),
        array('label' => lang('Margin (%)'), 'type' => 'number', 'width' => 12),
    ), 'rows' => $summary_rows, 'filter' => false);

    $month_rows = array();
    foreach ($report['months'] as $month => $figures) {
        $month_rows[] = array_merge(
            array($month, $figures['revenue'], $figures['cogs'], $figures['goods_lost'], $figures['goods_sent_again'], $figures['gross'], $figures['purchase_costs'], $figures['expenses'], $figures['given_up']),
            $has_exchange ? array($figures['exchange_difference']) : array(),
            $has_rounding ? array($figures['cash_rounding']) : array(),
            array($figures['net'])
        );
    }

    $sheets['months'] = array('title' => lang('By month'), 'columns' => array_merge(array(
        array('label' => lang('Month'), 'type' => 'text', 'width' => 10),
        $money(lang('Net sales')),
        $money(lang('Cost of goods sold')),
        $money(lang('Goods lost')),
        $money(lang('Goods sent again')),
        $money(lang('Gross profit')),
        $money(lang('Costs from purchase invoices')),
        $money(lang('Expenses')),
        $money(lang('Small remainders given up')),
    ), $has_exchange ? array($money(lang('Exchange difference (realised)'))) : array(), $has_rounding ? array($money(lang('Cash rounding'))) : array(), array(
        $money(lang('Net profit')),
    )), 'rows' => $month_rows);

    $product_rows = array();
    foreach ($report['products'] as $product) {
        $product_rows[] = array(
            (string) $product['sku'],
            (string) $product['name'],
            (float) $product['quantity'],
            $product['revenue'],
            $product['cost'],
            $product['profit'],
            ($product['margin'] !== null) ? (float) $product['margin'] : '',
            ((int) $product['uncosted'] > 0) ? lang('Not known') : (((int) $product['estimated'] > 0) ? lang('Estimated') : ''),
        );
    }

    $sheets['products'] = array('title' => lang('By product'), 'columns' => array(
        array('label' => lang('Code'), 'type' => 'text', 'width' => 16),
        array('label' => lang('Product'), 'type' => 'text', 'width' => 40),
        array('label' => lang('Quantity'), 'type' => 'number', 'width' => 10),
        $money(lang('Net sales')),
        $money(lang('Cost')),
        $money(lang('Gross profit')),
        array('label' => lang('Margin (%)'), 'type' => 'number', 'width' => 10),
        array('label' => lang('Cost'), 'type' => 'text', 'width' => 12),
    ), 'rows' => $product_rows);

    $account_rows = array();
    foreach ($report['accounts'] as $account) {
        $account_rows[] = array(
            (string) $account['title'],
            (int) $account['documents'],
            $account['revenue'],
            $account['cost'],
            $account['profit'],
            ($account['margin'] !== null) ? (float) $account['margin'] : '',
        );
    }

    $sheets['accounts'] = array('title' => lang('By account'), 'columns' => array(
        array('label' => lang('Account'), 'type' => 'text', 'width' => 40),
        array('label' => lang('Documents'), 'type' => 'int', 'width' => 10),
        $money(lang('Net sales')),
        $money(lang('Cost')),
        $money(lang('Gross profit')),
        array('label' => lang('Margin (%)'), 'type' => 'number', 'width' => 10),
    ), 'rows' => $account_rows);

    $expense_rows = array();
    foreach ((array) ($report['expenses']['categories'] ?? array()) as $category) {
        $expense_rows[] = array((string) $category['name'], (string) $category['code'], (int) $category['count'], $category['net'], $category['tax'], $category['total'], $category['cost']);
    }

    $sheets['expenses'] = array('title' => lang('Expenses'), 'columns' => array(
        array('label' => lang('Category'), 'type' => 'text', 'width' => 32),
        array('label' => lang('Code'), 'type' => 'text', 'width' => 12),
        array('label' => lang('Count'), 'type' => 'int', 'width' => 8),
        $money(lang('Net')),
        $money(erp_tax_label('tax')),
        $money(lang('Total')),
        $money(lang('Cost')),
    ), 'rows' => $expense_rows);

    return erp_accountant_write_workbook($sheets, $path);
}
