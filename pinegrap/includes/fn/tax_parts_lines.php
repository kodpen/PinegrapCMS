<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order's tax as a page, a paper or a mail prints it: one line a named tax
 * with its rate ("GST 5%", "QST 9.975%") where one tax line stood, from the
 * order's own rows (tax_parts.php), and from the zone's names for a cart that
 * has not been through the checkout. Loaded where one of them is printed.
 *
 *   pg_order_tax_lines()   the lines of one order
 *   pg_orders_tax_lines()  of several orders and their goods, for a list
 *   pg_cart_tax_lines()    of a cart before the checkout
 *   pg_tax_part_name()     a tax's name, and the word for one without a name
 *   pg_tax_line_name()     a line's name with its rate
 *   pg_tax_lines_html()    the lines under a tax amount
 *   pg_tax_rows()          the lines as rows of a table of totals
 *   pg_tax_lines_text()    the lines in one text, for a file
 *
 * The lines always come to the tax they stand for: that of the goods, less
 * the order discount's share. The tax inside a shipping charge is in that
 * charge's own figure and in no line here. Tax of goods whose zone has no
 * names stands last, in a line without a name. An order without named taxes
 * gives an empty list, and its one tax line is printed as it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The taxes of some lines gathered by name and rate, in the order they stand
 * on the lines, coming to $tax. Pure.
 *
 * @param array $lines  of ['tax' => int, 'rate' => float|string|null, 'parts' => array]
 * @param int   $tax    minor units, the figure printed as the tax
 * @param int   $step   the currency's smallest unit in hundredths
 * @return array  of ['name' => string, 'rate' => string, 'amount' => int]; empty where no line has names
 */
function pg_tax_lines_sum(array $lines, $tax, $step = 1)
{
    if (((int) $tax <= 0) || !array_filter(array_column($lines, 'parts'))) {
        return array();
    }

    $sums = array();
    $bare = array();

    foreach ($lines as $line) {
        if (!$line['parts'] && ((int) $line['tax'] !== 0)) {
            $rate = (($line['rate'] ?? null) === null) ? '' : pg_tax_parts_rate_text(pg_tax_parts_units($line['rate']));
            $bare[$rate] = array('name' => '', 'rate' => $rate, 'amount' => ($bare[$rate]['amount'] ?? 0) + (int) $line['tax']);
        }

        foreach ($line['parts'] as $part) {
            $key = $part['name'] . '/' . $part['rate'];
            $sums[$key] = array('name' => (string) $part['name'], 'rate' => (string) $part['rate'], 'amount' => ($sums[$key]['amount'] ?? 0) + (int) $part['amount']);
        }
    }

    // A zone's tax at 0 % that took nothing says nothing.
    $sums = array_values(array_filter(array_merge(array_values($sums), array_values($bare)), function ($sum) {
        return ($sum['amount'] !== 0) || (pg_tax_parts_units($sum['rate']) > 0);
    }));
    $amounts = array_column($sums, 'amount');

    return ($sums && (array_sum($amounts) !== (int) $tax))
        ? pg_tax_parts_share($sums, $tax, pg_money_step_kept($step, array_merge(array((int) $tax), $amounts)))
        : $sums;
}

/**
 * The tax lines of one order.
 *
 * @param int      $order_id
 * @param int      $tax       minor units, the figure printed as the order's tax
 * @param int|null $discount  the order discount of an order that is not placed yet; null for a placed one
 * @return array  pg_tax_lines_sum()
 */
function pg_order_tax_lines($order_id, $tax, $discount = null)
{
    if (((int) $order_id < 1) || ((int) $tax <= 0)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_order.php');
    $sale = pg_orders_tax_parts_sales(array($order_id), ($discount === null) ? array()
        : array((int) $order_id => array('discount' => (int) $discount, 'tax' => (int) $tax)))[(int) $order_id] ?? null;

    return ($sale === null) ? array() : pg_tax_lines_sum($sale['lines'], $tax, $sale['step']);
}

/**
 * The tax lines of several placed orders and of their goods.
 *
 * @param int[] $order_ids
 * @return array  order id => ['order' => coming to orders.tax, 'sold' => order_items id => coming to
 *                the line's own tax_total, 'charged' => order_items id => to its tax after the order
 *                discount]; the orders with named taxes alone
 */
function pg_orders_tax_lines(array $order_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_order.php');
    $orders = array();

    foreach (pg_orders_tax_parts_sales($order_ids) as $order_id => $sale) {
        $sold = array();
        $charged = array();

        foreach ($sale['sold'] as $line_id => $parts) {
            $sold[$line_id] = pg_tax_lines_sum(array(array('tax' => 0, 'parts' => $parts)), array_sum(array_column($parts, 'amount')), $sale['step']);
            $line = $sale['lines'][$line_id] ?? null;
            // A line that is charged later takes no share of the discount.
            $charged[$line_id] = ($line === null) ? $sold[$line_id] : pg_tax_lines_sum(array($line), $line['tax'], $sale['step']);
        }

        $orders[$order_id] = array('order' => pg_tax_lines_sum($sale['lines'], $sale['order']['tax'], $sale['step']), 'sold' => $sold, 'charged' => $charged);
    }

    return $orders;
}

/**
 * The tax lines of a cart before the checkout: the estimated tax of each line
 * (pg_cart_estimate_line_taxes()) split over the names of the zone it is
 * estimated in, the order discount off. One query while no zone has names.
 *
 * @param int   $order_id
 * @param array $lines     as for pg_cart_estimate_tax(), each with its ship_to_id
 * @param int   $tax       what pg_cart_estimate_tax() gave
 * @param array $estimate  the rest of its arguments, in their order: default rate, order discount,
 *                         today, clearcommerce, step, include
 * @return array  pg_tax_lines_sum()
 */
function pg_cart_tax_lines($order_id, array $lines, $tax, array $estimate)
{
    pg_widget_load('cart');
    list($default_rate, $discount, $today, $clearcommerce, $step, $include) = $estimate;

    if (((int) $tax <= 0) || !pg_zone_taxes_by_zone()) {
        return array();
    }

    $billing = db_item("SELECT billing_country AS country, billing_state AS state FROM orders WHERE id = '" . (int) $order_id . "'");
    $recipients = array_column((array) db_items("SELECT id, country, state FROM ship_tos WHERE order_id = '" . (int) $order_id . "'"), null, 'id');
    // Without an address the estimate is the shop's own rate.
    $places = array(array('country' => (string) pg_shop_own_tax_state()['country'], 'state' => pg_shop_state()));

    if (is_array($billing) && (trim((string) $billing['country']) !== '')) {
        array_unshift($places, $billing);
    }

    $taxes = pg_cart_estimate_line_taxes($lines, $default_rate, $today, $clearcommerce, $step, $include);
    $placed = array();
    $order_lines = array();

    foreach ($lines as $key => $line) {
        $place = $recipients[(int) ($line['ship_to_id'] ?? 0)] ?? array();
        $place = (trim((string) ($place['country'] ?? '')) !== '') ? $place : $places[0];
        $placed[$key] = array('rate' => $taxes[$key]['rate'], 'place' => array((string) $place['country'], (string) $place['state']));
        $order_lines[$key] = array(
            'amount' => (int) $line['price'] * max(1, (int) $line['quantity']),
            'rate' => $taxes[$key]['rate'],
            'tax' => $taxes[$key]['tax'],
            'donation' => (($line['selection_type'] ?? '') === 'donation'),
            'alone' => !pg_order_line_charged_today(!empty($line['recurring']), (string) ($line['recurring_start_date'] ?? ''), (int) ($line['start_days'] ?? 0), $today, $clearcommerce),
        );
    }

    $parts = pg_tax_parts_of_lines($placed, array_map(function ($line) {
        return $line['tax'];
    }, $taxes), $step);
    $charged = pg_order_line_charged_taxes($order_lines, max(0, (int) $discount), null, $step, $include);

    foreach ($order_lines as $key => $line) {
        $order_lines[$key]['tax'] = $charged[$key];
        $order_lines[$key]['parts'] = pg_tax_parts_share($parts[$key] ?? array(), $charged[$key], $step);
    }

    return pg_tax_lines_sum($order_lines, $tax, $step);
}

/**
 * The name of a tax beside the order's named ones: its own, or the one word
 * for the tax of goods whose zone has no names, in the reader's language.
 * Pure but for lang().
 *
 * @param string $name  order_tax_parts.name
 * @return string  plain text, not escaped
 */
function pg_tax_part_name($name)
{
    return ((string) $name === '') ? lang('Other tax') : (string) $name;
}

/**
 * A line's name with its rate ("QST 9.975%"), as the tax zone list writes it.
 * Pure but for lang().
 *
 * @param array $line  pg_tax_lines_sum()
 * @return string  plain text, not escaped
 */
function pg_tax_line_name(array $line)
{
    $name = pg_tax_part_name($line['name']);

    return ($line['rate'] === '') ? $name : pg_zone_taxes_text(array(array('name' => $name, 'rate' => $line['rate'])));
}

/**
 * The lines as small text under the amount of an order's tax, for a place
 * whose label is not ours to write: a designed page, a site's own layout. One
 * name stands alone, as its amount is the one above it. Pure but for lang().
 *
 * @param array    $lines  pg_tax_lines_sum()
 * @param string   $total  the tax as it is printed, HTML
 * @param callable $money  minor units => the amount as the place writes it, HTML
 * @return string  HTML; $total alone for an order without named taxes
 */
function pg_tax_lines_html(array $lines, $total, $money)
{
    if (!$lines) {
        return $total;
    }

    $html = '<span style="display: block; text-align: end">' . $total . '</span>';

    foreach ($lines as $line) {
        $html .= '<small class="pg-tax-line" style="display: block; text-align: end; min-width: 9em; overflow-wrap: anywhere"><bdi>' . h(pg_tax_line_name($line)) . '</bdi>'
            . ((count($lines) > 1) ? ' <bdi style="white-space: nowrap">' . $money($line['amount']) . '</bdi>' : '') . '</small>';
    }

    return $html;
}

/**
 * The tax as rows of a table of totals: one a name, then the total under its
 * own label when there are two or more. Pure but for lang().
 *
 * @param array    $lines  pg_tax_lines_sum()
 * @param string   $label  the total's label, plain text
 * @param string   $total  the total as it is printed
 * @param callable $money  minor units => a line's amount as it is printed
 * @return array  of ['label' => plain text, not escaped, 'label_html' => the same, escaped, 'amount' =>
 *                as $total]; the total alone for an order without named taxes
 */
function pg_tax_rows(array $lines, $label, $total, $money)
{
    $rows = array();

    foreach ($lines as $line) {
        $name = pg_tax_line_name($line);
        $rows[] = array(
            'label' => $name,
            'label_html' => '<bdi style="overflow-wrap: anywhere">' . h($name) . '</bdi>',
            'amount' => (count($lines) === 1) ? $total : $money($line['amount']),
        );
    }

    if (count($lines) !== 1) {
        $rows[] = array('label' => $label, 'label_html' => h($label), 'amount' => $total);
    }

    return $rows;
}

/**
 * The lines in one text, "GST 5%: 5.00; QST 9.975%: 9.98", the amounts as the
 * files write them. Pure but for lang().
 *
 * @param array $lines  pg_tax_lines_sum()
 * @return string  plain text, not escaped
 */
function pg_tax_lines_text(array $lines)
{
    return implode('; ', array_map(function ($line) {
        return pg_tax_line_name($line) . ': ' . sprintf('%01.2F', $line['amount'] / 100);
    }, $lines));
}
