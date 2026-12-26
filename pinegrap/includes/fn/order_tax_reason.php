<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Why an order line was sold without tax (order_items.tax_reason): a short
 * code written with the line's tax and rate, in the same statement. An empty
 * code says nothing: the line is taxed, its tax was never worked out (Tax
 * switched off, a fee order, a marketplace's order), or it is older than the
 * column. pg_order_tax_reasons() is the one list of the codes and
 * pg_order_tax_reason() the one place that picks one.
 *
 * pg_orders_tax_reason_lines() is the one place that reads it back, for the
 * papers of an order.
 *
 * Not loaded by functions.php: what writes a line's tax requires it
 * (update_order_item_taxes(), pg_local_order_complete(), the renewal order),
 * and what reads the reason (pg_vat_order_outside_countries(),
 * erp_india_invoice_titles()).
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
 * The codes, in the order they are asked: when two are true of a line at
 * once, the first one stands. The goods come before the buyer and the buyer
 * before the address, because a paper's title follows the goods, and the
 * exemption and the reverse charge are asked before the address when the rate
 * is worked out (pg_buyer_line_tax_rate()).
 *
 * A code is stored: it is never renamed and its meaning never changes. At
 * most 16 characters, the column's length. Pure.
 *
 * @return array code => what it means (for developers, not shown to anybody)
 */
function pg_order_tax_reasons()
{
    return array(
        'goods_exempt'   => 'the product is not taxable',
        'goods_zero'     => 'the product is taxed at 0 %: its own rate, or its rate class where the EU list sets the rate',
        'buyer_exempt'   => 'the order is Tax-Exempt: the box, or a certificate that holds where the line is taxed',
        'reverse_charge' => 'the reverse charge of a VAT id VIES confirmed',
        'no_zone'        => 'the address is in no tax zone and no rate list stands for it',
        'zone_zero'      => 'the address is in a tax zone of 0 %',
    );
}

/**
 * Why a line is charged no tax, from the facts its rate is worked out on.
 * '' for a taxed line, with Tax switched off, for an address not known yet,
 * and where none of the facts explains the 0 (a product deleted since). A
 * line whose rate is above 0 is a taxed one, though its tax may come to
 * nothing: a gift, or an amount too small. Pure but for the EU list.
 *
 * @param array $product taxable, tax_rate, tax_class; taxable null or not
 *                       there for a product that is gone
 * @param array $sale    tax_on       pg_tax_switched_on()
 *                       rate         the rate the line is charged at
 *                       mode         pg_vat_order_tax_mode(), as it holds for
 *                                    the line's place (pg_tax_mode_at())
 *                       ship_to_id   0 for a line without a recipient
 *                       country      ISO code the line is taxed on
 *                       site_country ISO code of the shop
 *                       zone_rate    pg_tax_rate_for_buyer_address(), false in no zone
 *                       list_country the state whose list sets the rate, '' under a zone
 *                       date         Y-m-d
 * @return string a code of pg_order_tax_reasons(), or ''
 */
function pg_order_tax_reason(array $product, array $sale)
{
    if (empty($sale['tax_on']) || ((float) $sale['rate'] > 0)) {
        return '';
    }

    if (isset($product['taxable'])) {
        if (!(int) $product['taxable']) {
            return 'goods_exempt';
        }

        // What the goods are taxed at where tax is due: under a zone that
        // charges, only the product itself can bring a 0.
        if (pg_tax_class_line_rate(true, 1, $product['tax_rate'] ?? null, 100, $sale['list_country'] ?? '', (string) ($product['tax_class'] ?? 'standard'), $sale['date']) <= 0) {
            return 'goods_zero';
        }
    }

    if ($sale['mode'] === 'exempt') {
        return 'buyer_exempt';
    }

    if (($sale['mode'] === 'reverse_charge') && pg_vat_line_reverse_charged($sale['ship_to_id'], $sale['country'], $sale['site_country'])) {
        return 'reverse_charge';
    }

    if (trim((string) $sale['country']) === '') {
        return '';
    }

    if (($sale['zone_rate'] === false) || ($sale['zone_rate'] === null)) {
        return 'no_zone';
    }

    return ((float) $sale['zone_rate'] <= 0) ? 'zone_zero' : '';
}

/**
 * Whether the database has the column: its update may not have run.
 *
 * @return bool
 */
function pg_order_tax_reason_ready()
{
    return (bool) pg_schema_has('order_items', 'tax_reason');
}

/**
 * The code as a further column of an UPDATE's SET list, so that a line taxed
 * again loses its reason in the statement that gives it its tax. '' before
 * the column exists.
 *
 * @param string $reason
 * @return string
 */
function pg_order_tax_reason_set_sql($reason)
{
    return pg_order_tax_reason_ready() ? ", tax_reason = '" . escape($reason) . "'" : '';
}

/**
 * The SET part for an order the Tax-Exempt box frees as a whole, whose lines
 * are cleared of tax in one statement: the goods' own reason for the lines
 * that have one, the buyer's for the others.
 *
 * @param int    $order_id
 * @param array  $ship_to_addresses ship_to_id => [country, state] taken
 *                                  instead of the stored ones, as in
 *                                  update_order_item_taxes()
 * @param string $date              Y-m-d
 * @return string
 */
function pg_order_tax_reason_exempt_sql($order_id, array $ship_to_addresses, $date)
{
    if (!pg_order_tax_reason_ready()) {
        return '';
    }

    $with_class = pg_schema_has('products', 'tax_class');
    $rows = db_items("SELECT order_items.id, order_items.ship_to_id, ship_tos.country, ship_tos.state, orders.billing_country, orders.billing_state,
            products.taxable, products.tax_rate" . ($with_class ? ', products.tax_class' : '') . "
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . (int) $order_id . "'");
    $cases = '';

    foreach ((array) $rows as $row) {
        $ship_to_id = (int) $row['ship_to_id'];
        $place = ($ship_to_id > 0) ? ($ship_to_addresses[$ship_to_id] ?? $row) : array('country' => $row['billing_country'], 'state' => $row['billing_state']);
        $list_country = '';

        // Only a rate class asks whose list sets the rate.
        if (((string) ($row['tax_class'] ?? 'standard') !== 'standard') && pg_tax_by_country_on()) {
            pg_tax_rate_for_buyer_address((string) ($place['country'] ?? ''), (string) ($place['state'] ?? ''), $date, $list_country);
        }

        $reason = pg_order_tax_reason($row, array(
            'tax_on' => pg_tax_switched_on(),
            'rate' => 0,
            'mode' => 'exempt',
            'list_country' => (string) $list_country,
            'date' => $date,
        ));

        if ($reason !== 'buyer_exempt') {
            $cases .= " WHEN " . (int) $row['id'] . " THEN '" . escape($reason) . "'";
        }
    }

    return ($cases === '') ? pg_order_tax_reason_set_sql(pg_tax_switched_on() ? 'buyer_exempt' : '') : ", tax_reason = CASE id" . $cases . " ELSE 'buyer_exempt' END";
}

/**
 * The reason on a subscription's renewal line, taken anew for the renewal's
 * day as its member state is (pg_subscription_renewal_tax_country()): the
 * product, the zone and the buyer's exemption may have changed since the
 * first order. An amount kept without tax that nothing explains today (a
 * notice has not come to its date) keeps an empty code.
 *
 * @param array  $order      the first order with the tax columns this renewal
 *                           takes (tax_exempt, vat_id)
 * @param int    $product_id
 * @param int    $ship_to_id 0 for a line without a recipient
 * @param array  $place      [country, state] that taxes the line
 * @param float  $rate       the rate the renewal is charged at
 * @param string $date       Y-m-d
 * @return string
 */
function pg_order_tax_reason_renewal($order, $product_id, $ship_to_id, array $place, $rate, $date)
{
    if (!pg_tax_switched_on() || ((float) $rate > 0)) {
        return '';
    }

    $product = db_item("SELECT taxable, tax_rate" . (pg_schema_has('products', 'tax_class') ? ', tax_class' : '') . "
        FROM products WHERE id = '" . (int) $product_id . "'");
    $list_country = '';
    $zone_rate = pg_tax_rate_for_buyer_address($place[0], $place[1], $date, $list_country);

    return pg_order_tax_reason(is_array($product) ? $product : array(), array(
        'tax_on' => true,
        'rate' => $rate,
        'mode' => pg_vat_order_tax_mode($order['tax_exempt'] ?? '', (string) ($order['vat_id'] ?? '')),
        'ship_to_id' => (int) $ship_to_id,
        'country' => $place[0],
        'site_country' => (string) pg_erp_store_country(),
        'zone_rate' => $zone_rate,
        'list_country' => $list_country,
        'date' => $date,
    ));
}

/**
 * The active lines of orders with why each was sold without tax, and what a
 * paper asks beside it: the product's and the line's own tax fields, where
 * the line went and whether it was collected at the shop. One query for all
 * of them.
 *
 * @param array $order_ids
 * @return array order id => rows in the order of the lines: tax_reason ('' too before the column exists), price,
 *               tax_rate, tax_total, tax_country, ship_to_id, taxable,
 *               product_rate, tax_class, product_start, ship_country,
 *               ship_state, pickup, recurring_payment_period,
 *               recurring_start_date
 */
function pg_orders_tax_reason_lines(array $order_ids)
{
    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));

    if (!$order_ids) {
        return array();
    }

    $pickup = pg_schema_has('shipping_methods', 'stock_location_id');

    $lines = array();

    foreach ((array) db_items(
        "SELECT order_items.order_id, order_items.price, order_items.tax_rate, order_items.tax_total, order_items.ship_to_id,
            order_items.recurring_payment_period, order_items.recurring_start_date,
            " . (pg_order_tax_reason_ready() ? 'order_items.tax_reason' : "'' AS tax_reason") . ",
            " . (pg_schema_has('order_items', 'tax_country') ? 'order_items.tax_country' : "'' AS tax_country") . ",
            products.taxable, products.tax_rate AS product_rate, products.start AS product_start,
            " . (pg_schema_has('products', 'tax_class') ? 'products.tax_class' : "'' AS tax_class") . ",
            ship_tos.country AS ship_country, ship_tos.state AS ship_state,
            " . ($pickup ? 'shipping_methods.stock_location_id' : '0') . " AS pickup
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id" . ($pickup ? "
        LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id" : '') . "
        WHERE order_items.order_id IN (" . implode(', ', $order_ids) . ")" . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $line) {
        $lines[(int) $line['order_id']][] = $line;
    }

    return $lines;
}

/**
 * Whether the goods themselves are the reason: not taxable, or taxed at 0 %.
 * Pure.
 *
 * @param string $reason
 * @return bool
 */
function pg_order_tax_reason_is_goods($reason)
{
    return in_array((string) $reason, array('goods_exempt', 'goods_zero'), true);
}

/**
 * The foreign countries an order's lines went to without tax because the
 * address was in no tax zone, by the reason kept on the lines: each named
 * once in the order of the lines. null when no line has a reason, so the
 * order cannot tell. A line collected at the shop was delivered nowhere, a
 * line that costs nothing owes no explanation, and the shop's own country is
 * not outside. Pure.
 *
 * @param array  $lines           an order's, of pg_orders_tax_reason_lines()
 * @param string $billing_country ISO code, for a line without a recipient
 * @param string $site_country    ISO code of the seller
 * @return array|null ISO codes
 */
function pg_order_tax_reason_countries(array $lines, $billing_country, $site_country)
{
    $site_country = strtoupper(trim((string) $site_country));
    $countries = array();
    $told = false;

    foreach ($lines as $line) {
        $reason = (string) ($line['tax_reason'] ?? '');
        $told = $told || ($reason !== '');

        if (($reason !== 'no_zone') || ((int) $line['price'] <= 0) || !empty($line['pickup'])) {
            continue;
        }

        $country = strtoupper(trim((string) (((int) $line['ship_to_id'] > 0) ? $line['ship_country'] : $billing_country)));

        if (($country !== '') && ($site_country !== '') && ($country !== $site_country) && !in_array($country, $countries, true)) {
            $countries[] = $country;
        }
    }

    return $told ? $countries : null;
}
