<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Tax Report's figures: the tax the orders of a period charged and the
 * tax its refunds gave back, by country, tax name and rate. The panel's
 * table and its CSV read the same rows. Loaded by the page that needs it
 * with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_state.php');

/**
 * The period the report covers: pg_oss_period()'s quarter or month, or a year
 * ('2026'). Pure.
 *
 * @param string $range 'year', 'quarter' or 'month'
 * @param string $value
 * @param string $today Y-m-d
 * @return array range, value, from, to (Y-m-d), error ('' or an English text for lang())
 */
function pg_tax_report_period($range, $value, $today)
{
    if ($range !== 'year') {
        return pg_oss_period($range, $value, $today);
    }

    $value = trim((string) $value);
    $read = (preg_match('/^\d{4}$/', $value) === 1) && ((int) $value >= 2000);
    $year = $read ? $value : substr((string) $today, 0, 4);

    return array('range' => 'year', 'value' => $year, 'from' => $year . '-01-01', 'to' => $year . '-12-31',
        'error' => ($read || ($value === '')) ? '' : 'The period could not be read; the current one is shown.');
}

/**
 * The periods offered in the picker, newest first. Pure.
 *
 * @param string $range 'year', 'quarter' or 'month'
 * @param string $today Y-m-d
 * @return string[] values as pg_tax_report_period() reads them
 */
function pg_tax_report_period_values($range, $today)
{
    if ($range === 'year') {
        $year = (int) substr((string) $today, 0, 4);

        return array_map('strval', range($year, $year - 6));
    }

    return pg_oss_period_values($range, $today, ($range === 'month') ? 24 : 12);
}

/**
 * The country a line is reported under: the one it keeps, else its
 * recipient's, else the billing country. A line kept without a country was
 * taxed in no member state of the EU, and its address says where. Pure.
 *
 * @param string|null $stored          order_items.tax_country
 * @param int         $ship_to_id      order_items.ship_to_id
 * @param string      $ship_country    ship_tos.country
 * @param string      $billing_country orders.billing_country
 * @return string  '' when nothing names one
 */
function pg_tax_report_country($stored, $ship_to_id, $ship_country, $billing_country)
{
    $country = strtoupper(trim((string) $stored));

    if ($country === '') {
        $country = strtoupper(trim((string) (((int) $ship_to_id > 0) ? $ship_country : $billing_country)));
    }

    return ($country === 'EL') ? 'GR' : $country;
}

/**
 * One order's tax as the report counts it, in the base currency: an entry for
 * each name of each line, for a line whose tax has no names one at its rate
 * with an empty name, and the names of the tax inside its charges. The
 * entries that are not a charge's add up to orders.tax: what the lines leave
 * of it stands in an entry without a rate. Pure.
 *
 * @param array  $order  orders row: discount, tax, total, shipping, surcharge, installment_charges, billing_country,
 *                       prices_include_tax, charged_currency, charged_rate, day (Y-m-d), gift_card_redeemed
 * @param array  $lines  order_items id => amount, rate, tax, quantity, alone, country, donation, as pg_oss_order_in_base() takes them
 * @param array  $parts  pg_order_tax_parts() rows of the order
 * @param string $base   BASE_CURRENCY_CODE
 * @return array  entries => [country, name, rate (string|null), line (int|null), charge (bool), taxable, tax],
 *                lines => id => [taxable, tax, quantity], charges, paid, step
 */
function pg_tax_report_sale(array $order, array $lines, array $parts, $base)
{
    $include = $order['prices_include_tax'] ?? 0;
    $named = array();

    foreach ($parts as $part) {
        $named[(int) $part['order_item_id']][] = $part;
    }

    // A recurring line that starts later was not charged with the order.
    $lines = array_filter($lines, function ($line) {
        return empty($line['alone']);
    });

    // Before the amounts leave the order's currency, which its totals are in.
    $charges = 0;

    foreach (array('shipping', 'surcharge', 'installment_charges') as $name) {
        $charges += pg_order_base_amount((int) ($order[$name] ?? 0), $order, $base);
    }

    $paid = pg_order_base_amount((int) ($order['total'] ?? 0) + pg_order_refund_cards_gave($order), $order, $base);

    foreach ($named[0] ?? array() as $key => $part) {
        $named[0][$key]['amount'] = pg_order_base_amount($part['amount'], $order, $base);
    }

    list($order, $lines) = pg_oss_order_in_base($order, $lines, $base);
    $discount = max(0, (int) $order['discount']);
    $taxes = pg_order_line_charged_taxes($lines, $discount, (int) $order['tax'], 1, $include);
    $shares = pg_order_discount_shares($discount, $lines);
    $step = pg_money_step_kept(pg_currency_minor_step($base), array_merge(array((int) $order['tax']), array_column($lines, 'charged_tax') ?: $taxes));
    $sale = array('entries' => array(), 'lines' => array(), 'charges' => $charges, 'paid' => $paid, 'step' => $step);
    $left = (int) $order['tax'];
    $countries = array();

    foreach ($lines as $id => $line) {
        $tax = (int) ($line['charged_tax'] ?? $taxes[$id]);
        $taxable = pg_line_amount_without_tax($include, (int) $line['amount'] - (int) ($line['share'] ?? $shares[$id]), $tax);
        $sale['lines'][$id] = array('taxable' => $taxable, 'tax' => $tax, 'quantity' => max(1, (int) $line['quantity']));
        $split = isset($named[$id]) ? pg_tax_parts_share($named[$id], $tax, $step) : array();

        // Names that hold nothing cannot take a tax.
        if (!$split || (array_sum(array_column($split, 'amount')) !== $tax)) {
            $split = array(array('name' => '', 'rate' => pg_tax_report_line_rate($line, $include, (string) $order['day']), 'amount' => $tax));
        }

        foreach ($split as $part) {
            $rate = number_format((float) $part['rate'], 3, '.', '');
            $countries += array($part['name'] . '|' . $rate => $line['country']);
            $sale['entries'][] = array('country' => $line['country'], 'name' => (string) $part['name'], 'rate' => $rate, 'line' => $id, 'charge' => false, 'taxable' => $taxable, 'tax' => (int) $part['amount']);
        }

        $left -= $tax;
    }

    if ($left !== 0) {
        $sale['entries'][] = array('country' => pg_tax_report_country('', 0, '', $order['billing_country'] ?? ''), 'name' => '', 'rate' => null, 'line' => null, 'charge' => false, 'taxable' => 0, 'tax' => $left);
    }

    // The charges' tax stands where the goods taxed under its name went.
    foreach ($named[0] ?? array() as $part) {
        $rate = number_format((float) $part['rate'], 3, '.', '');
        $country = $countries[$part['name'] . '|' . $rate] ?? (reset($lines)['country'] ?? '');
        $sale['entries'][] = array('country' => $country, 'name' => (string) $part['name'], 'rate' => $rate, 'line' => null, 'charge' => true, 'taxable' => 0, 'tax' => (int) $part['amount']);
    }

    return $sale;
}

/**
 * The rate of a line whose tax has no names: the one it keeps, else the one
 * its tax stands for (pg_oss_line_rate()). A line kept with its zone's rate
 * and sold without tax (an exempt order) is at 0. Pure.
 *
 * @param array  $line     amount, tax, rate, quantity, country
 * @param mixed  $include  orders.prices_include_tax
 * @param string $day      Y-m-d
 * @return float
 */
function pg_tax_report_line_rate(array $line, $include, $day)
{
    $amount = pg_line_amount_without_tax($include, (int) $line['amount'], (int) $line['tax']);

    if (!isset($line['rate']) || ($line['rate'] === '')) {
        return pg_oss_line_rate($amount, (int) $line['tax'], (int) $line['quantity'], (string) $line['country'], $day);
    }

    return (((int) $line['tax'] === 0) && (pg_tax_apply_rate($amount, (float) $line['rate']) !== 0)) ? 0.0 : (float) $line['rate'];
}

/**
 * The tax an order's refunds from a moment on gave back, entry by entry.
 *
 * A refund that names its lines (a return, a refund by lines from the order's
 * page) takes the tax of those pieces, by the part of their price that came
 * back; money above their price is taken from the charges. A refund that
 * names none takes the tax by money back / paid, as
 * pg_order_tax_parts_back() does. No entry gives back more than it holds,
 * and the pieces of an order add up to what it charged. Pure.
 *
 * @param array  $sale     pg_tax_report_sale()
 * @param array  $refunds  all the order's refunds, oldest first: amount (base, minor units), created_at,
 *                         lines (order_items id => quantity; empty when it names none), group (rows with
 *                         one group are one refund paid in parts)
 * @param string $from     Y-m-d H:i:s; what an earlier refund gave back is taken off but not returned
 * @return array  entry key => int
 */
function pg_tax_report_back(array $sale, array $refunds, $from)
{
    $entries = $sale['entries'];
    $left = array_column($entries, 'tax');
    $back = array_fill_keys(array_keys($entries), 0);
    $given = array();
    $groups = array();
    $money = 0;
    // The money rule counts from here: what was left to give back, and of how much.
    $mark = array('tax' => array_sum($left), 'paid' => (int) $sale['paid'], 'money' => 0, 'taken' => 0);

    foreach ($refunds as $number => $refund) {
        $amount = max(0, (int) $refund['amount']);
        $pieces = array_intersect_key($refund['lines'], $sale['lines']);
        $take = array_fill_keys(array_keys($entries), 0);

        if ($pieces) {
            $group = (string) ($refund['group'] ?? '') . (isset($refund['group']) ? '' : '#' . $number);

            if (!isset($groups[$group])) {
                $groups[$group] = pg_tax_report_pieces($sale, $pieces, $given) + array('money' => 0, 'taken' => $take);

                foreach ($pieces as $id => $quantity) {
                    $given[$id][] = (int) $quantity;
                }
            }

            $groups[$group]['money'] += $amount;
            $goods = $groups[$group]['price'];
            $part = ($goods > 0) ? min(1, $groups[$group]['money'] / $goods) : 0;
            $charges = ($sale['charges'] > 0) ? min(1, max(0, $groups[$group]['money'] - $goods) / $sale['charges']) : 0;

            foreach ($entries as $key => $entry) {
                $upto = $entry['charge'] ? $entry['tax'] * $charges : ($groups[$group]['tax'][$key] ?? 0) * $part;
                $take[$key] = (int) pg_round_to_step((int) round($upto), $sale['step']) - $groups[$group]['taken'][$key];
                $groups[$group]['taken'][$key] += $take[$key];
            }
        } elseif ($mark['paid'] > 0) {
            $mark['money'] += $amount;
            $upto = (int) pg_round_to_step((int) round($mark['tax'] * min($mark['money'], $mark['paid']) / $mark['paid']), $sale['step']);
            $take = pg_tax_spread($upto - $mark['taken'], array_map('abs', $left), $sale['step']);
            $mark['taken'] = $upto;
        }

        $money += $amount;

        // All the money is back: so is all the tax.
        if (($sale['paid'] > 0) && ($money >= $sale['paid'])) {
            $take = $left;
        }

        foreach ($take as $key => $tax) {
            $tax = ($left[$key] < 0) ? 0 : max(0, min($left[$key], $tax));
            $left[$key] -= $tax;

            if ((string) $refund['created_at'] >= $from) {
                $back[$key] += $tax;
            }
        }

        if ($pieces) {
            $mark = array('tax' => array_sum($left), 'paid' => (int) $sale['paid'] - $money, 'money' => 0, 'taken' => 0);
        }
    }

    return $back;
}

/**
 * What the pieces of a refund cost with their tax, and their tax entry by
 * entry, after the pieces given back before. Pure.
 *
 * @param array $sale    pg_tax_report_sale()
 * @param array $pieces  order_items id => quantity
 * @param array $given   order_items id => int[], the quantities given back before
 * @return array  price => int, tax => entry key => int
 */
function pg_tax_report_pieces(array $sale, array $pieces, array $given)
{
    $price = 0;
    $taxes = array();

    foreach ($pieces as $id => $quantity) {
        $line = $sale['lines'][$id];
        $sold = $line['quantity'];
        $before = min($sold, array_sum($given[$id] ?? array()));
        $count = min($sold - $before, max(0, (int) $quantity));
        $price += (int) round(($line['taxable'] + $line['tax']) * $count / $sold);
        $keys = array_keys(array_filter($sale['entries'], function ($entry) use ($id) {
            return $entry['line'] === $id;
        }));
        $parts = array_map(function ($key) use ($sale) {
            return array('amount' => $sale['entries'][$key]['tax']);
        }, $keys);

        foreach (pg_line_tax_parts_back($parts, $sold, $count, $given[$id] ?? array(), $sale['step']) as $place => $part) {
            $taxes[$keys[$place]] = $part['amount'];
        }
    }

    return array('price' => $price, 'tax' => $taxes);
}

/**
 * An empty report. 'taxable' counts a line's amount once, though it stands in
 * the row of each of its taxes.
 *
 * @return array rows, taxable, orders
 */
function pg_tax_report_empty()
{
    return array('rows' => array(), 'taxable' => 0, 'orders' => 0);
}

/**
 * Adds one order to the report. Pure.
 *
 * @param array $report
 * @param array $sale  pg_tax_report_sale()
 * @param bool  $sold  the order is of the period; else only what it gave back counts
 * @param array $back  pg_tax_report_back(); empty for none
 * @return array the report
 */
function pg_tax_report_add(array $report, array $sale, $sold, array $back)
{
    foreach ($sale['entries'] as $key => $entry) {
        $row = $entry['country'] . '|' . $entry['name'] . '|' . $entry['rate'];
        $report['rows'] += array($row => array('country' => $entry['country'], 'name' => $entry['name'], 'rate' => $entry['rate'], 'taxable' => 0, 'tax' => 0, 'charges' => 0, 'back' => 0));

        if ($sold) {
            $report['rows'][$row]['taxable'] += $entry['taxable'];
            $report['rows'][$row][$entry['charge'] ? 'charges' : 'tax'] += $entry['tax'];
        }

        $report['rows'][$row]['back'] += $back[$key] ?? 0;
    }

    if ($sold) {
        $report['taxable'] += array_sum(array_column($sale['lines'], 'taxable'));
        $report['orders']++;
    }

    return $report;
}

/**
 * The report's rows by country, name and rate, each with what is left of its
 * tax, their total, and the figures a table of them shows: the charges' tax
 * only when there is some. A row with no figure is left out. Pure.
 *
 * @param array $report
 * @return array  rows => [country, name, rate, taxable, tax, charges, back, rest][], total => the same figures,
 *                figures => string[]
 */
function pg_tax_report_rows(array $report)
{
    $rows = array();
    $total = array('taxable' => $report['taxable'], 'tax' => 0, 'charges' => 0, 'back' => 0, 'rest' => 0);

    foreach ($report['rows'] as $row) {
        if (!$row['taxable'] && !$row['tax'] && !$row['charges'] && !$row['back']) {
            continue;
        }

        $row['rest'] = $row['tax'] + $row['charges'] - $row['back'];
        $rows[] = $row;

        foreach (array('tax', 'charges', 'back', 'rest') as $name) {
            $total[$name] += $row[$name];
        }
    }

    // The tax without a name after the named ones of its country.
    usort($rows, function ($a, $b) {
        return array($a['country'], $a['name'] === '', $a['name'], (float) $a['rate']) <=> array($b['country'], $b['name'] === '', $b['name'], (float) $b['rate']);
    });

    $charges = array_filter(array_column($rows, 'charges')) ? array('charges') : array();

    return array('rows' => $rows, 'total' => $total, 'figures' => array_merge(array('taxable', 'tax'), $charges, array('back', 'rest')));
}

/**
 * The CSV's rows: the table's, with plain amounts, and its total. Pure.
 *
 * @param array $table   pg_tax_report_rows()
 * @param array $labels  country, name, rate and a word for each figure; word (the site's for a tax without a name), total
 * @return array of rows
 */
function pg_tax_report_csv_rows(array $table, array $labels)
{
    $csv = array(array($labels['country'], $labels['name'], $labels['rate']));

    foreach ($table['figures'] as $name) {
        $csv[0][] = $labels[$name];
    }

    foreach (array_merge($table['rows'], array($table['total'] + array('country' => $labels['total'], 'name' => null, 'rate' => null))) as $row) {
        $line = array(
            pg_csv_formula_guard($row['country']),
            pg_csv_formula_guard(($row['name'] === '') ? $labels['word'] : (string) $row['name']),
            ($row['rate'] === null) ? '' : pg_oss_rate_text($row['rate']),
        );

        foreach ($table['figures'] as $name) {
            $line[] = pg_oss_amount_text($row[$name]);
        }

        $csv[] = $line;
    }

    return $csv;
}

/**
 * Reads a period: its completed and exported orders, and the refunds made in
 * it, whatever period their order is from.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array  pg_tax_report_empty() filled
 */
function pg_tax_report_read($from, $to)
{
    $report = pg_tax_report_empty();
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $refunded = array();

    if (pg_schema_has('order_refunds', 'refund_type')) {
        // created_at is NOW() of a connection kept in the site's time zone.
        $refunded = array_flip(array_map('intval', (array) db_values(
            "SELECT DISTINCT order_id FROM order_refunds
             WHERE amount_cents > 0 AND created_at >= '" . e($from) . " 00:00:00' AND created_at <= '" . e($to) . " 23:59:59'")));
    }

    $period = "order_date >= '" . (int) strtotime($from . ' 00:00:00') . "' AND order_date <= '" . (int) strtotime($to . ' 23:59:59') . "'";
    $sold = array_map('intval', (array) db_values("SELECT id FROM orders WHERE status IN ('complete', 'exported') AND " . $period . " ORDER BY id"));

    foreach (array(array($sold, true), array(array_keys(array_diff_key($refunded, array_flip($sold))), false)) as $side) {
        foreach (array_chunk($side[0], 500) as $ids) {
            $refunds = pg_tax_report_refunds(array_values(array_filter($ids, function ($id) use ($refunded) {
                return isset($refunded[$id]);
            })), $to);

            foreach (pg_tax_report_orders($ids) as $id => $order) {
                $order['row'] += $refunds[$id]['cards'] ?? array();
                $sale = pg_tax_report_sale($order['row'], $order['lines'], $order['parts'], $base);
                $back = array();

                if (isset($refunds[$id])) {
                    foreach ($refunds[$id]['rows'] as $key => $refund) {
                        $refunds[$id]['rows'][$key]['amount'] = pg_order_base_amount($refund['amount'], $order['row'], $base);
                    }

                    $back = pg_tax_report_back($sale, $refunds[$id]['rows'], $from . ' 00:00:00');
                }

                $report = pg_tax_report_add($report, $sale, $side[1], $back);
            }
        }
    }

    return $report;
}

/**
 * The completed and exported orders among these, with their lines and the
 * names of their tax: three queries, however many orders.
 *
 * @param int[] $ids
 * @return array  orders id => row, lines, parts, as pg_tax_report_sale() takes them
 */
function pg_tax_report_orders(array $ids)
{
    $orders = array();

    if (!$ids) {
        return $orders;
    }

    $in = implode(',', array_map('intval', $ids));
    $columns = 'id, discount, tax, total, order_date, billing_country';

    foreach (array('shipping', 'surcharge', 'installment_charges', 'prices_include_tax') as $column) {
        $columns .= pg_schema_has('orders', $column) ? ', ' . $column : '';
    }

    foreach ((array) db_items("SELECT " . $columns . (pg_order_charged_ready() ? ", charged_currency, charged_rate" : "") . "
        FROM orders WHERE id IN (" . $in . ") AND status IN ('complete', 'exported') ORDER BY id") as $row) {
        $row['day'] = date('Y-m-d', (int) $row['order_date']);
        $orders[(int) $row['id']] = array('row' => $row, 'lines' => array(), 'parts' => array());
    }

    $with_rate = pg_schema_has('order_items', 'tax_rate');
    $with_country = pg_schema_has('order_items', 'tax_country');
    $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && (ECOMMERCE_CREDIT_DEBIT_CARD == true)
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');

    foreach ((array) db_items(
        "SELECT order_items.order_id, order_items.id, order_items.price, order_items.quantity, order_items.tax, order_items.tax_total,
                order_items.ship_to_id, order_items.recurring_payment_period, order_items.recurring_start_date,
                ship_tos.country AS ship_country, products.selection_type" . ($with_rate ? ", order_items.tax_rate" : "") . ($with_country ? ", order_items.tax_country" : "") . "
         FROM order_items
         LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
         LEFT JOIN products ON products.id = order_items.product_id
         WHERE order_items.order_id IN (" . $in . ")" . pg_order_item_active_sql() . "
         ORDER BY order_items.id") as $item) {
        $id = (int) $item['order_id'];

        if (!isset($orders[$id])) {
            continue;
        }

        $orders[$id]['lines'][(int) $item['id']] = array(
            'amount' => (int) $item['price'] * max(1, (int) $item['quantity']),
            'rate' => $with_rate ? $item['tax_rate'] : null,
            'tax' => pg_order_item_line_tax($item['tax_total'], $item['tax'], $item['quantity']),
            'quantity' => (int) $item['quantity'],
            'alone' => !pg_order_line_charged_today((string) $item['recurring_payment_period'] !== '', $item['recurring_start_date'], 0, $orders[$id]['row']['day'], $clearcommerce),
            'country' => pg_tax_report_country($with_country ? $item['tax_country'] : '', $item['ship_to_id'], $item['ship_country'], $orders[$id]['row']['billing_country']),
            'donation' => ($item['selection_type'] === 'donation'),
        );
    }

    foreach (pg_orders_tax_parts(array_keys($orders)) as $id => $parts) {
        $orders[$id]['parts'] = $parts;
    }

    foreach ($orders as $id => $order) {
        $orders[$id]['lines'] = pg_order_discount_order_lines($order['lines'], $id);
    }

    return $orders;
}

/**
 * The refunds of these orders up to a day, oldest first, with the lines they
 * name, and the cards' part of what each order paid.
 *
 * @param int[]  $ids
 * @param string $to  Y-m-d
 * @return array  orders id => cards (gift_card_redeemed, gift_card_owed), rows as pg_tax_report_back() takes them,
 *                amounts in the order's currency
 */
function pg_tax_report_refunds(array $ids, $to)
{
    $refunds = array();

    if (!$ids) {
        return $refunds;
    }

    $in = implode(',', array_map('intval', $ids));

    foreach ((array) db_items("SELECT orders.id, " . pg_order_refund_cards_select_sql(true) . " FROM orders WHERE orders.id IN (" . $in . ")") as $row) {
        $refunds[(int) $row['id']] = array('cards' => array_diff_key($row, array('id' => true)), 'rows' => array());
    }

    $returns = array();

    foreach ((array) db_items("SELECT order_id, amount_cents, refund_type, " . (pg_schema_has('order_refunds', 'notes') ? "notes" : "'' AS notes") . ", created_at
        FROM order_refunds
        WHERE order_id IN (" . $in . ") AND amount_cents > 0 AND created_at <= '" . e($to) . " 23:59:59'
        ORDER BY created_at, id") as $row) {
        $id = (int) $row['order_id'];
        $refund = array('amount' => (int) $row['amount_cents'], 'created_at' => (string) $row['created_at'], 'lines' => array());

        if ((strpos((string) $row['refund_type'], 'return') === 0) && preg_match('/^Return request #(\d+)/', (string) $row['notes'], $found)) {
            $refund['group'] = 'return ' . (int) $found[1];
            $returns[(int) $found[1]][] = array($id, count($refunds[$id]['rows'] ?? array()));
        } elseif ($row['refund_type'] === 'refund') {
            $refund['lines'] = pg_credit_points_screen_noted(array($row['notes']));
        }

        if (isset($refunds[$id])) {
            $refunds[$id]['rows'][] = $refund;
        }
    }

    if ($returns && pg_schema_has('order_return_items')) {
        foreach ((array) db_items("SELECT return_id, order_item_id, quantity FROM order_return_items WHERE return_id IN (" . implode(',', array_keys($returns)) . ")") as $row) {
            foreach ($returns[(int) $row['return_id']] as $place) {
                $refunds[$place[0]]['rows'][$place[1]]['lines'][(int) $row['order_item_id']] = (int) $row['quantity'];
            }
        }
    }

    return $refunds;
}
