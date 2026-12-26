<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Prices that hold their tax. A shop may state its prices with the tax
 * inside: the price typed is the price paid, and the tax is worked out of it
 * instead of being added at the checkout. This module is the one place that
 * knows the difference; whoever prices a cart or reads an order calls:
 *
 *   pg_prices_include_tax()       whether the shop's prices hold their tax now
 *   pg_order_tax_added()          what an order's tax adds to its total
 *   pg_line_amount_without_tax()  a line's amount without its tax
 *   pg_line_amount_without_tax_sql()  the same in a query that adds lines up
 *   pg_tax_lines_by_rule()        the taxes of an order's lines, either rule
 *   pg_price_without_tax()        the unit price of a buyer who pays no tax
 *
 * $include is the rule: orders.prices_include_tax for a placed order,
 * pg_prices_include_tax() only while a cart is priced. Empty is the tax on
 * top, and every function then answers what the shop charged before the rule
 * existed. The setting is the config_text row ecommerce_prices_include_tax;
 * nothing but pg_prices_include_tax() reads that row.
 *
 * A rate is always handed in: the module looks none up and does not know
 * where the shop's own rate or the buyer's comes from. That is the caller's,
 * the cart's price pass.
 *
 * Amounts are whole hundredths, rounded once, half away from zero, on the
 * exact quotient. $step is the currency's smallest unit in hundredths
 * (pg_currency_minor_step()).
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
 * Whether the shop states its prices with the tax inside: the config_text row
 * ecommerce_prices_include_tax holds '1'. No row, any other value or a
 * database without the table is the tax on top. For pricing a cart only; a
 * placed order keeps its own rule in orders.prices_include_tax.
 *
 * Read from the database at every call, not through pg_config_text(), which
 * keeps its first answer for the whole request and would give the old rule
 * after a save. Read it once for a cart and hand it on, so no cart is priced
 * half under each rule.
 *
 * @return bool
 */
function pg_prices_include_tax()
{
    return pg_schema_has('config_text')
        && ((string) db_value("SELECT value FROM config_text WHERE name = 'ecommerce_prices_include_tax'") === '1');
}

/**
 * What an order's tax adds to its total: nothing when the prices hold it, the
 * tax itself otherwise. The total is the lines less the discount, plus this,
 * plus the fees. Also for a part of an order, such as a refund's. Pure.
 *
 * @param mixed $include  orders.prices_include_tax
 * @param int   $tax      the tax charged, orders.tax
 * @return int
 */
function pg_order_tax_added($include, $tax)
{
    return empty($include) ? (int) $tax : 0;
}

/**
 * A line's amount without its tax, for an invoice, a report or the API. The
 * amount and the tax must be of one kind: both before the order discount
 * (price times quantity and order_items.tax_total) or both after it. Pure.
 *
 * @param mixed $include  orders.prices_include_tax
 * @param int   $amount   minor units
 * @param int   $tax      the line's tax, minor units
 * @return int
 */
function pg_line_amount_without_tax($include, $amount, $tax)
{
    return (int) $amount - (empty($include) ? 0 : (int) $tax);
}

/**
 * pg_line_amount_without_tax() for a query that adds amounts up: each order in
 * it is read by its own mark. Pure when $ready is given.
 *
 * @param string    $amount  SQL of the amount
 * @param string    $tax     SQL of the tax, of the amount's kind
 * @param string    $orders  the orders table's name or alias
 * @param bool|null $ready   orders.prices_include_tax exists; null asks the schema
 * @return string  SQL
 */
function pg_line_amount_without_tax_sql($amount, $tax, $orders = 'orders', $ready = null)
{
    if (!(($ready === null) ? pg_schema_has('orders', 'prices_include_tax') : $ready)) {
        return $amount;
    }

    // Signed: an unsigned column less another is refused below zero.
    return '(' . $amount . ' - (CASE WHEN ' . $orders . '.prices_include_tax = 1 THEN CAST(COALESCE(' . $tax . ', 0) AS SIGNED) ELSE 0 END))';
}

/**
 * The order's mark on each row of an order_items query, as a select list tail:
 * ", (…) AS prices_include_tax", '' while the column is not there.
 *
 * @param string $items  the order_items table's name or alias
 * @return string  SQL
 */
function pg_line_include_tax_select_sql($items = 'order_items')
{
    return pg_schema_has('orders', 'prices_include_tax')
        ? ', (SELECT marked.prices_include_tax FROM orders AS marked WHERE marked.id = ' . $items . '.order_id) AS prices_include_tax' : '';
}

/**
 * The taxes of an order's lines under its rule: pg_tax_by_rate() for a tax on
 * top of the price, pg_tax_inside_by_rate() for one inside it. Pure.
 *
 * @param mixed $include
 * @param array $lines  key => ['amount' => int minor units, 'rate' => float|string percent]
 * @param int   $step
 * @return array  key => int tax, in the order given
 */
function pg_tax_lines_by_rule($include, $lines, $step = 1)
{
    return empty($include) ? pg_tax_by_rate($lines, $step) : pg_tax_inside_by_rate($lines, $step);
}

/**
 * The unit price a buyer who pays no tax is charged where the prices hold
 * their tax: price x 100 / (100 + rate). The rate is the shop's own, the one
 * its country's tax zone gives the product, not the buyer's. Pure.
 *
 * @param int              $price  minor units
 * @param float|string|null $rate  percent
 * @param int              $step
 * @return int
 */
function pg_price_without_tax($price, $rate, $step = 1)
{
    $units = pg_tax_inside_units($rate);

    return ($units === 0) ? (int) $price : pg_tax_inside_part($price, 100000, $units, $step);
}

/**
 * The tax held in an amount: amount x rate / (100 + rate). Pure.
 *
 * @param int              $amount  minor units
 * @param float|string|null $rate   percent
 * @param int              $step
 * @return int
 */
function pg_tax_inside($amount, $rate, $step = 1)
{
    $units = pg_tax_inside_units($rate);

    return ($units === 0) ? 0 : pg_tax_inside_part($amount, $units, $units, $step);
}

/**
 * The tax held in an order's lines, worked out once a rate on the sum of its
 * lines and shared over them (pg_tax_spread()): pg_tax_by_rate()'s twin, with
 * its lines, its keys and its rule that a negative amount stands alone. Pure.
 *
 * @param array $lines  key => ['amount' => int minor units, 'rate' => float|string percent]
 * @param int   $step
 * @return array  key => int tax, in the order given
 */
function pg_tax_inside_by_rate($lines, $step = 1)
{
    $step = max(1, (int) $step);
    $taxes = array();
    $groups = array();

    foreach ((array) $lines as $key => $line) {
        $amount = (int) ($line['amount'] ?? 0);
        $units = pg_tax_inside_units($line['rate'] ?? 0);
        $taxes[$key] = 0;

        if ($amount < 0) {
            $taxes[$key] = pg_tax_inside($amount, $line['rate'] ?? 0, $step);
        } elseif ($units > 0) {
            $groups[$units][$key] = $amount;
        }
    }

    foreach ($groups as $units => $members) {
        $tax = pg_tax_inside_part(array_sum($members), $units, $units, $step);

        // Shared out in whole units of the currency.
        foreach (pg_tax_spread(intdiv($tax, $step), $members) as $key => $share) {
            $taxes[$key] = $share * $step;
        }
    }

    return $taxes;
}

/**
 * A rate as whole thousandths of a percent, the scale the rates are kept at;
 * 0 for none or less. Pure.
 *
 * @param float|string|null $rate
 * @return int
 */
function pg_tax_inside_units($rate)
{
    return max(0, (int) pg_decimal_units($rate, 3));
}

/**
 * amount x $part / (100000 + $units) in whole units of $step. The step is
 * part of the divisor, so the quotient is rounded once and not first to
 * hundredths and then to whole units. Pure.
 *
 * @param int $amount
 * @param int $part   100000 for the price, the rate's units for the tax
 * @param int $units  pg_tax_inside_units()
 * @param int $step
 * @return int
 */
function pg_tax_inside_part($amount, $part, $units, $step)
{
    $step = max(1, (int) $step);

    return (int) pg_multiply_units((int) $amount, $part, (100000 + $units) * $step) * $step;
}
