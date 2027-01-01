<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Tax Report's figures: the tax the orders of a period charged and the
 * tax its refunds gave back, by country, tax name and rate. The panel's
 * table and its CSV read the same rows. What a line and a charge hold under
 * each name is worked out in tax_parts_order.php. Loaded by the page that
 * needs it with require_once.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_state.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_report_exchanges.php');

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
 * The orders a report holds, as a condition on the orders table: the completed
 * and exported ones, and a cancelled one whose money went back or still waits
 * to be given back (pg_order_refund_waits()). Such an order stays in the
 * period of its own day, so a return filed for it stands; the money is taken
 * off in the period it went back. A cancelled order whose goods
 * were exchanged for others stays too, a cancelled exchange order does not.
 *
 * @return string SQL
 */
function pg_tax_report_orders_sql()
{
    $gone = array_merge(
        pg_schema_has('order_refunds', 'refund_type') ? array("EXISTS (SELECT 1 FROM order_refunds WHERE order_refunds.order_id = orders.id AND order_refunds.amount_cents > 0)") : array(),
        pg_schema_has('orders', 'refunded_at') ? array("orders.refund_status IN ('refunded', 'manual_required', 'failed', 'pending')") : array(),
        pg_order_return_paid_ready() ? array(pg_order_exchanged_away_sql() . ' > 0') : array()
    );

    return "(orders.status IN ('complete', 'exported')" . ($gone ? " OR (orders.status = 'cancelled' AND (" . implode(' OR ', $gone) . ")" . pg_tax_report_exchange_kept_sql() . ")" : '') . ")";
}

/**
 * The refunds the report reads, as a condition on order_refunds: those that
 * gave money back, and those of 0 whose units were taken off an order nobody
 * had paid for them (pg_order_refund_till_money()). Left out are the record
 * of the reward points a cancellation took, and a refund that failed at the
 * payment service after it was accepted (pg_refund_attempt_came_back()): the
 * amount it gets back, or the refund given in its place, counts instead.
 *
 * @return string SQL
 */
function pg_tax_report_refunds_sql()
{
    if (!pg_schema_has('order_refunds', 'notes')) {
        return 'order_refunds.amount_cents > 0';
    }

    return "(order_refunds.amount_cents > 0 OR (order_refunds.amount_cents = 0 AND order_refunds.refund_type = 'refund' AND order_refunds.notes LIKE '%lines:%'"
        . (pg_schema_has('order_refund_attempts') ? " AND NOT EXISTS (SELECT 1 FROM order_refund_attempts WHERE order_refund_attempts.order_id = order_refunds.order_id AND order_refund_attempts.order_refund_id = order_refunds.id)" : '') . "))";
}

/**
 * Amounts of an order in the base currency, adding up to their sum in it. Pure.
 *
 * @param int[]  $amounts  key => minor units of the order's currency
 * @param array  $order    orders row
 * @param string $base     BASE_CURRENCY_CODE
 * @return int[]
 */
function pg_tax_report_in_base(array $amounts, array $order, $base)
{
    $sum = array_sum($amounts);
    $in_base = pg_order_base_amount($sum, $order, $base);

    if ($in_base === $sum) {
        return $amounts;
    }

    if (($sum > 0) && (min($amounts) >= 0)) {
        return pg_tax_spread($in_base, $amounts, pg_currency_minor_step($base));
    }

    return array_map(function ($amount) use ($order, $base) {
        return pg_order_base_amount($amount, $order, $base);
    }, $amounts);
}

/**
 * One order's tax as the report counts it, in the base currency: an entry for
 * each name of each line, for a line whose tax has no names one at its rate
 * with an empty name, and the tax inside its charges. The entries that are not
 * a charge's add up to orders.tax: what the lines leave of it stands in an
 * entry without a rate.
 *
 * The charges' tax of an order with names was written when it was placed; that
 * of an order without them is counted here by the same rule, the one its
 * invoice follows (pg_order_charge_taxes()).
 *
 * @param array  $order  orders row: discount, tax, total, shipping, surcharge, installment_charges, billing_country,
 *                       prices_include_tax, charged_currency, charged_rate, gift_card_redeemed
 * @param array  $lines  the lines charged with it, as pg_order_tax_lines_settled() takes them, with quantity, country
 *                       and apart (pg_orders_shipping_apart())
 * @param array  $parts  pg_order_tax_parts() rows of its charges; null for an order whose tax has no names
 * @param string $base   BASE_CURRENCY_CODE
 * @return array  entries => [country, name, rate (string|null), line (int|null), charge (bool), taxable, tax,
 *                other (bool: taxed without a name in an order that has named taxes)],
 *                lines => id => [taxable, tax, quantity], charges, paid, step
 */
function pg_tax_report_sale(array $order, array $lines, $parts, $base)
{
    $step = pg_currency_minor_step(pg_order_amount_currency($order, $base));
    $lines = pg_order_tax_lines_settled($order, $lines, $step);
    $taxes = pg_tax_report_in_base(array_map(function ($line) {
        return (int) $line['tax'];
    }, $lines), $order, $base);
    $left = pg_order_base_amount((int) $order['tax'], $order, $base);
    $named = ($parts !== null);

    if (!$named) {
        $parts = array();

        foreach (pg_order_charge_taxes($lines, pg_order_charges_with_tax($order, $lines), $step) as $rate => $tax) {
            $parts[] = array('name' => '', 'rate' => $rate, 'amount' => $tax);
        }
    }

    $kept = pg_money_step_kept(pg_currency_minor_step($base), array_merge(array($left), $taxes));
    $sale = array('entries' => array(), 'lines' => array(), 'charges' => 0, 'step' => $kept,
        'paid' => pg_order_base_amount((int) ($order['total'] ?? 0) + pg_order_refund_cards_gave($order), $order, $base));
    $countries = array();

    foreach (array('shipping', 'surcharge', 'installment_charges') as $name) {
        $sale['charges'] += pg_order_base_amount((int) ($order[$name] ?? 0), $order, $base);
    }

    foreach ($lines as $id => $line) {
        $tax = $taxes[$id];
        $taxable = pg_order_base_amount((int) $line['amount'], $order, $base);
        $sale['lines'][$id] = array('taxable' => $taxable, 'tax' => $tax, 'quantity' => max(1, (int) $line['quantity']));
        $split = $line['parts'] ? pg_tax_parts_share($line['parts'], $tax, $kept) : array();

        // Names that hold nothing cannot take a tax.
        if (!$split || (array_sum(array_column($split, 'amount')) !== $tax)) {
            $split = array(array('name' => '', 'rate' => $line['rate'], 'amount' => $tax));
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
    foreach (pg_tax_report_in_base(array_map('intval', array_column($parts, 'amount')), $order, $base) as $key => $tax) {
        $rate = number_format((float) $parts[$key]['rate'], 3, '.', '');
        $country = $countries[$parts[$key]['name'] . '|' . $rate] ?? (reset($lines)['country'] ?? '');
        $sale['entries'][] = array('country' => $country, 'name' => (string) $parts[$key]['name'], 'rate' => $rate, 'line' => null, 'charge' => true, 'taxable' => 0, 'tax' => $tax);
    }

    foreach ($sale['entries'] as $key => $entry) {
        $sale['entries'][$key]['other'] = $named && ($entry['name'] === '') && ($entry['rate'] !== '0.000');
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
 * pg_order_tax_parts_back() does. Lines taken off before they were paid
 * (unpaid) came off what was owed: they count with their whole price, and only
 * the rest of the order can still be paid and given back. No entry gives back
 * more than it holds, and the pieces of an order add up to what it charged.
 * Pure.
 *
 * @param array  $sale     pg_tax_report_sale()
 * @param array  $refunds  all the order's refunds, oldest first: amount (base, minor units), created_at,
 *                         lines (order_items id => quantity; empty when it names none), group (rows with
 *                         one group are one refund paid in parts), parts (order_items id => what kept parts
 *                         of its returned sets, back later, are worth), unpaid (bool: a refund of 0
 *                         whose lines nobody had paid for)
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
        $parts = array_intersect_key($refund['parts'] ?? array(), $pieces);
        $take = array_fill_keys(array_keys($entries), 0);

        if ($pieces) {
            $group = (string) ($refund['group'] ?? '') . (isset($refund['group']) ? '' : '#' . $number);

            if (!isset($groups[$group])) {
                $groups[$group] = pg_tax_report_parts($sale, $parts, pg_tax_report_pieces($sale, $pieces, $given)) + array('money' => 0, 'taken' => $take);

                foreach ($pieces as $id => $quantity) {
                    $given[$id][] = (int) $quantity;
                }
            }

            $amount = !empty($refund['unpaid']) ? $groups[$group]['price'] : $amount;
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
            $upto = pg_order_tax_of_money_back($mark['tax'], $mark['money'], $mark['paid'], $sale['step']);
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
 * pg_tax_report_pieces() with the kept parts of returned sets that come back
 * with them: each holds its line's taxes by its share of the line. Pure.
 *
 * @param array $sale   pg_tax_report_sale()
 * @param array $parts  order_items id => what its parts are worth
 * @param array $pieces price, tax
 * @return array  price, tax
 */
function pg_tax_report_parts(array $sale, array $parts, array $pieces)
{
    foreach ($parts as $id => $worth) {
        $line = $sale['lines'][$id];
        $gross = $line['taxable'] + $line['tax'];
        $pieces['price'] += (int) $worth;

        foreach (($gross > 0) ? $sale['entries'] : array() as $key => $entry) {
            if ($entry['line'] === $id) {
                $pieces['tax'][$key] = ($pieces['tax'][$key] ?? 0) + $entry['tax'] * min(1, (int) $worth / $gross);
            }
        }
    }

    return $pieces;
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
        $row = $entry['country'] . '|' . $entry['name'] . '|' . $entry['rate'] . '|' . (int) $entry['other'];
        $report['rows'] += array($row => array('country' => $entry['country'], 'name' => $entry['name'], 'other' => $entry['other'], 'rate' => $entry['rate'], 'taxable' => 0, 'tax' => 0, 'charges' => 0, 'back' => 0));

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
 * @return array  rows => [country, name, other, rate, taxable, tax, charges, back, rest][], total => the same figures,
 *                figures => string[], unnamed => whether a row holds tax of orders stored without tax names
 */
function pg_tax_report_rows(array $report)
{
    $rows = array();
    $unnamed = false;
    $total = array('taxable' => $report['taxable'], 'tax' => 0, 'charges' => 0, 'back' => 0, 'rest' => 0);

    foreach ($report['rows'] as $row) {
        if (!$row['taxable'] && !$row['tax'] && !$row['charges'] && !$row['back']) {
            continue;
        }

        $row['rest'] = $row['tax'] + $row['charges'] - $row['back'];
        $rows[] = $row;
        $unnamed = $unnamed || (($row['name'] === '') && !$row['other'] && ($row['tax'] || $row['charges'] || $row['back']));

        foreach (array('tax', 'charges', 'back', 'rest') as $name) {
            $total[$name] += $row[$name];
        }
    }

    // The tax without a name after the named ones of its country, that of
    // orders without any name last.
    usort($rows, function ($a, $b) {
        return array($a['country'], $a['name'] === '', !$a['other'], $a['name'], (float) $a['rate']) <=> array($b['country'], $b['name'] === '', !$b['other'], $b['name'], (float) $b['rate']);
    });

    $charges = array_filter(array_column($rows, 'charges')) ? array('charges') : array();

    return array('rows' => $rows, 'total' => $total, 'figures' => array_merge(array('taxable', 'tax'), $charges, array('back', 'rest')), 'unnamed' => $unnamed);
}

/**
 * The name a row stands under: the tax's own, "Other tax" beside the named
 * ones of its order, else the shop's tax name of today. Pure but for lang().
 *
 * @param array  $row   pg_tax_report_rows()
 * @param string $word  pg_store_tax_word()
 * @return string  plain text, not escaped
 */
function pg_tax_report_name(array $row, $word)
{
    return (($row['name'] === '') && !$row['other']) ? (string) $word : pg_tax_part_name($row['name']);
}

/**
 * The CSV's rows: the table's, with plain amounts, its total, and the line
 * about orders without tax names where the table holds some. Pure but for
 * lang().
 *
 * @param array $table   pg_tax_report_rows()
 * @param array $labels  country, name, rate and a word for each figure; word (pg_store_tax_word()), total,
 *                       unnamed (the line)
 * @return array of rows
 */
function pg_tax_report_csv_rows(array $table, array $labels)
{
    $csv = array(array($labels['country'], $labels['name'], $labels['rate']));

    foreach ($table['figures'] as $name) {
        $csv[0][] = $labels[$name];
    }

    foreach (array_merge($table['rows'], array($table['total'] + array('country' => $labels['total'], 'name' => null, 'other' => false, 'rate' => null))) as $row) {
        $line = array(
            pg_csv_formula_guard($row['country']),
            ($row['name'] === null) ? '' : pg_csv_formula_guard(pg_tax_report_name($row, $labels['word'])),
            ($row['rate'] === null) ? '' : pg_oss_rate_text($row['rate']),
        );

        foreach ($table['figures'] as $name) {
            $line[] = pg_oss_amount_text($row[$name]);
        }

        $csv[] = $line;
    }

    if ($table['unnamed']) {
        $csv[] = array_pad(array($labels['unnamed']), count($csv[0]), '');
    }

    return $csv;
}

/**
 * Reads a period: its orders (pg_tax_report_orders_sql()), and the refunds made
 * in it, whatever period their order is from.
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
    $period = "order_date >= '" . (int) strtotime($from . ' 00:00:00') . "' AND order_date <= '" . (int) strtotime($to . ' 23:59:59') . "'";

    if (pg_schema_has('order_refunds', 'refund_type')) {
        // created_at is NOW() of a connection kept in the site's time zone.
        $refunded = array_flip(array_map('intval', (array) db_values(
            "SELECT DISTINCT order_id FROM order_refunds
             WHERE " . pg_tax_report_refunds_sql() . " AND created_at >= '" . e($from) . " 00:00:00' AND created_at <= '" . e($to) . " 23:59:59'")));
    }

    if (pg_schema_has('orders', 'refunded_at')) {
        $refunded += array_flip(array_map('intval', (array) db_values(
            "SELECT id FROM orders WHERE refund_status = 'refunded'
                AND ((refunded_at >= '" . (int) strtotime($from . ' 00:00:00') . "' AND refunded_at <= '" . (int) strtotime($to . ' 23:59:59') . "')
                    OR (COALESCE(refunded_at, 0) = 0 AND " . $period . "))")));
    }

    $refunded += array_flip(pg_tax_report_exchanged_ids($from, $to));
    $sold = array_map('intval', (array) db_values("SELECT id FROM orders WHERE " . $period . " AND " . pg_tax_report_orders_sql() . " ORDER BY id"));

    foreach (array(array($sold, true), array(array_keys(array_diff_key($refunded, array_flip($sold))), false)) as $side) {
        foreach (array_chunk($side[0], 500) as $ids) {
            $refunds = pg_tax_report_refunds(array_values(array_filter($ids, function ($id) use ($refunded) {
                return isset($refunded[$id]);
            })));

            foreach (pg_tax_report_orders($ids) as $id => $order) {
                $order['row'] += $refunds[$id]['cards'] ?? array();
                $sale = pg_tax_report_sale($order['row'], $order['lines'], $order['parts'], $base);
                $back = isset($refunds[$id])
                    ? pg_tax_report_back($sale, pg_tax_report_refunds_until($order['row'], $refunds[$id]['rows'], $to, $base), $from . ' 00:00:00')
                    : array();

                $report = pg_tax_report_add($report, $sale, $side[1], $back);
            }
        }
    }

    return $report;
}

/**
 * An order's refunds up to a day in the base currency, the whole of a refund
 * paid in parts in it as well. An order marked refunded gave back all it was
 * paid with: what its refund rows do not hold (a payment voided at the
 * cancellation, a refund made by hand) went back when it was marked, or on the
 * order's own day where the mark has no day. Pure.
 *
 * @param array  $order  orders row: total, order_date, gift_card_redeemed, refund_status, refunded_at, charged_currency, charged_rate
 * @param array  $rows   all its refunds, as pg_tax_report_refunds() reads them
 * @param string $to     Y-m-d
 * @param string $base   BASE_CURRENCY_CODE
 * @return array  oldest first, as pg_tax_report_back() takes them
 */
function pg_tax_report_refunds_until(array $order, array $rows, $to, $base)
{
    if (($order['refund_status'] ?? '') === 'refunded') {
        $rest = (int) $order['total'] + pg_order_refund_cards_gave($order) - array_sum(array_column($rows, 'amount'));

        if ($rest > 0) {
            $rows[] = array('amount' => $rest, 'created_at' => date('Y-m-d H:i:s', (int) ($order['refunded_at'] ?? 0) ?: (int) $order['order_date']), 'lines' => array());
            $places = array_keys($rows);
            array_multisort(array_column($rows, 'created_at'), $places, $rows);
        }
    }

    $sum = 0;
    $refunds = array();

    foreach ($rows as $row) {
        if ($row['created_at'] <= $to . ' 23:59:59') {
            $before = pg_order_base_amount($sum, $order, $base);
            $sum += $row['amount'];
            $refunds[] = array('amount' => pg_order_base_amount($sum, $order, $base) - $before) + $row;
        }
    }

    return $refunds;
}

/**
 * The orders of the report among these, with the lines charged with them and
 * the names of their tax. The queries do not grow with the orders.
 *
 * @param int[] $ids
 * @return array  orders id => row, lines, parts (the charges'), as pg_tax_report_sale() takes them
 */
function pg_tax_report_orders(array $ids)
{
    $orders = array();

    if (!$ids) {
        return $orders;
    }

    $in = implode(',', array_map('intval', $ids));
    $columns = 'id, status, discount, tax, total, order_date, billing_country';

    foreach (array('shipping', 'surcharge', 'installment_charges', 'prices_include_tax', 'refund_status', 'refunded_at') as $column) {
        $columns .= pg_schema_has('orders', $column) ? ', ' . $column : '';
    }

    foreach ((array) db_items("SELECT " . $columns . (pg_order_charged_ready() ? ", charged_currency, charged_rate" : "") . "
        FROM orders WHERE id IN (" . $in . ") AND " . pg_tax_report_orders_sql() . " ORDER BY id") as $row) {
        $row['day'] = date('Y-m-d', (int) $row['order_date']);
        $orders[(int) $row['id']] = array('row' => $row, 'lines' => array(), 'parts' => null);
    }

    $parts = array();

    foreach (pg_orders_tax_parts(array_keys($orders)) as $id => $rows) {
        foreach ($rows as $part) {
            $parts[$id][(int) $part['order_item_id']][] = $part;
        }

        $orders[$id]['parts'] = $parts[$id][0] ?? array();
    }

    $with_rate = pg_schema_has('order_items', 'tax_rate');
    $with_country = pg_schema_has('order_items', 'tax_country');
    $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && (ECOMMERCE_CREDIT_DEBIT_CARD == true)
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');

    foreach ((array) db_items(
        "SELECT order_items.order_id, order_items.id, order_items.price, order_items.quantity, order_items.tax, order_items.tax_total,
                order_items.ship_to_id, order_items.recurring_payment_period, order_items.recurring_start_date,
                ship_tos.country AS ship_country, products.start, products.selection_type" . ($with_rate ? ", order_items.tax_rate" : "") . ($with_country ? ", order_items.tax_country" : "") . "
         FROM order_items
         LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
         LEFT JOIN products ON products.id = order_items.product_id
         WHERE order_items.order_id IN (" . $in . ")" . pg_order_item_active_sql() . "
         ORDER BY order_items.id") as $item) {
        $id = (int) $item['order_id'];
        $order = $orders[$id]['row'] ?? null;

        // A recurring line that starts later was not charged with the order.
        if (($order === null) || !pg_order_line_charged_today((string) $item['recurring_payment_period'] !== '', $item['recurring_start_date'], $item['start'], $order['day'], $clearcommerce)) {
            continue;
        }

        $line = array(
            'amount' => (int) $item['price'] * max(1, (int) $item['quantity']),
            'rate' => $with_rate ? $item['tax_rate'] : null,
            'tax' => pg_order_item_line_tax($item['tax_total'], $item['tax'], $item['quantity']),
            'quantity' => (int) $item['quantity'],
            'country' => pg_tax_report_country($with_country ? $item['tax_country'] : '', $item['ship_to_id'], $item['ship_country'], $order['billing_country']),
            'donation' => ($item['selection_type'] === 'donation') && pg_order_discount_spares_donations($order['status'], $order['order_date'], pg_order_discount_donation_since()),
            'parts' => $parts[$id][(int) $item['id']] ?? array(),
        );

        if (!$line['parts']) {
            $line['rate'] = pg_tax_report_line_rate($line, $order['prices_include_tax'] ?? 0, $order['day']);
        }

        $orders[$id]['lines'][(int) $item['id']] = $line;
    }

    foreach (pg_order_line_discounts(array_keys($orders)) as $id => $held) {
        $orders[$id]['lines'] = pg_order_discount_own_lines($orders[$id]['lines'], $held);
    }

    // The shipping of a recipient who pays no tax holds none, and a line
    // sent to nobody has no share of it. Goods the discount took whole weigh
    // what they came to before it.
    $shipped = array_filter($orders, function ($order) {
        return ($order['parts'] === null) && ((int) ($order['row']['shipping'] ?? 0) > 0);
    });

    foreach (pg_orders_shipping_apart(array_map(function ($order) {
        return $order['lines'];
    }, $shipped), 'rate', array_map(function ($order) {
        return (int) $order['row']['discount'];
    }, $shipped)) as $id => $lines) {
        $orders[$id]['lines'] = $lines;
    }

    return $orders;
}

/**
 * The refunds of these orders and what their goods paid of exchange orders
 * (tax_report_exchanges.php), oldest first, with the lines they name, and
 * the part of each order its cards paid.
 *
 * @param int[] $ids
 * @return array  orders id => cards (gift_card_redeemed, gift_card_owed), rows as pg_tax_report_back() takes them,
 *                amounts in the order's currency
 */
function pg_tax_report_refunds(array $ids)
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
        WHERE order_id IN (" . $in . ") AND " . pg_tax_report_refunds_sql() . "
        ORDER BY created_at, id") as $row) {
        $id = (int) $row['order_id'];
        $refund = array('amount' => (int) $row['amount_cents'], 'created_at' => (string) $row['created_at'], 'lines' => array());

        if ((strpos((string) $row['refund_type'], 'return') === 0) && preg_match('/^Return request #(\d+)/', (string) $row['notes'], $found)) {
            $refund['group'] = 'return ' . (int) $found[1];
            $returns[(int) $found[1]][] = array($id, count($refunds[$id]['rows'] ?? array()));
        } elseif ($row['refund_type'] === 'refund') {
            $refund['lines'] = pg_credit_points_screen_noted(array($row['notes']));
        }

        $refund += ($refund['amount'] === 0) ? array('unpaid' => true) : array();

        // One of 0 that names no goods took nothing off.
        if (isset($refunds[$id]) && (($refund['amount'] > 0) || $refund['lines'])) {
            $refunds[$id]['rows'][] = $refund;
        }
    }

    if ($returns && pg_schema_has('order_return_items')) {
        foreach ((array) db_items("SELECT return_id, order_item_id, quantity FROM order_return_items WHERE return_id IN (" . implode(',', array_keys($returns)) . ")") as $row) {
            foreach ($returns[(int) $row['return_id']] as $place) {
                $refunds[$place[0]]['rows'][$place[1]]['lines'][(int) $row['order_item_id']] = (int) $row['quantity'];
            }
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

        foreach (pg_return_later_amounts(array_keys($returns)) as $return_id => $parts) {
            foreach ($returns[$return_id] as $place) {
                $refunds[$place[0]]['rows'][$place[1]]['parts'] = $parts;
            }
        }
    }

    return pg_tax_report_exchanges_add($refunds);
}
