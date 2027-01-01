<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping of a buyer who pays no tax. Where a shop's charges hold their
 * tax (pg_order_charges_taxed()), a recipient whose goods are all without tax
 * - the tax-exempt box, a reverse charge, an address in no tax zone and on no
 * list in use, a zone of 0 % that taxes none of them - is charged the shipping
 * without the tax inside it: what the invoice of a buyer in the shop's own
 * country shows as its net for the same goods. The cart keeps the cost as the method gives it (ship_tos), as the
 * buyer's tax may change until the order is placed; every total asks
 * pg_order_shipping_costs(), and the placed order keeps what was charged
 * (pg_order_shipping_costs_store()).
 *
 * The card surcharge and the instalment charge are a share of what is paid.
 * That amount is without tax for such a buyer, so they are too, and nothing
 * is taken out of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The settings text that keeps when the checkout first held an order
// with a part of its shipping without tax (pg_order_shipping_apart()).
define('PG_SHIPPING_APART_SINCE', 'shipping_apart_since');

// The settings text that keeps when the checkout first held an order with a
// line sent to nobody beside goods that are sent, at another rate: from then
// on the shipping is shared by the goods that are sent alone.
define('PG_SHIPPING_SENT_SINCE', 'shipping_sent_since');

// The settings text that keeps when the checkout first held an order whose
// goods come to nothing: from then on its shipping is shared by what the
// goods came to before the discount.
define('PG_SHIPPING_WHOLE_SINCE', 'shipping_whole_since');

/**
 * A charge without the tax it holds, as the order's invoice splits it at
 * these goods (erp_order_charge_lines()): shared between their rates, the tax
 * of each taken with its goods on their sum. Pure.
 *
 * @param int   $gross  minor units, tax inside
 * @param array $lines  key => ['amount' => int after the order discount, 'rate' => the shop's own rate,
 *                      'whole' => int before it, where it left nothing of the order]
 * @param bool  $settle the checkout keeps each rate's total reachable (pg_order_charges_settle_rates())
 * @param int   $step   the order currency's smallest unit in hundredths
 * @return int
 */
function pg_charge_without_tax($gross, array $lines, $settle = false, $step = 1)
{
    $gross = (int) $gross;
    $step = max(1, (int) $step);

    if ($gross <= 0) {
        return $gross;
    }

    if ($step > 1) {
        $whole = (($gross % $step) === 0);

        foreach ($lines as $key => $line) {
            $whole = $whole && (((int) $line['amount'] % $step) === 0);
            $lines[$key]['amount'] = (int) round((int) $line['amount'] / $step);
        }

        return $whole
            ? pg_charge_without_tax(intdiv($gross, $step), $lines) * $step
            : min($gross, (int) pg_round_to_step(pg_charge_without_tax((int) round($gross / $step), $lines) * $step, $step));
    }

    if ($settle) {
        $gross = pg_order_charges_reachable($lines, 0, array('shipping' => $gross))['shipping'];
    }

    $taxes = pg_tax_by_rate($lines);
    $goods = array();
    $groups = array();

    foreach ($lines as $key => $line) {
        $rate = max(0, (float) $line['rate']);
        $group = number_format($rate, 3, '.', '');
        $goods[$group]['net'] = ($goods[$group]['net'] ?? 0) + (int) $line['amount'];
        $goods[$group]['total'] = ($goods[$group]['total'] ?? 0) + (int) $line['amount'] + (int) $taxes[$key];

        if ((int) $line['amount'] > 0) {
            $groups[$group] = array('rate' => $rate, 'net' => ($groups[$group]['net'] ?? 0) + (int) $line['amount'], 'total' => 0);
        }
    }

    if (!$groups) {
        $groups = pg_order_charge_whole_groups($lines)[0];
    }

    if (!$groups) {
        return $gross;
    }

    foreach (array_keys($groups) as $group) {
        $groups[$group]['total'] = $goods[$group]['total'];
    }

    $net = 0;

    foreach (pg_order_charge_shares($gross, $groups) as $group => $share) {
        $rate = $groups[$group]['rate'];

        if (($rate <= 0) || ($share <= 0)) {
            $net += $share;
            continue;
        }

        $part = pg_tax_rate_amount($share, $rate) ?? (int) round($share * 100 / (100 + $rate));
        $amount = pg_tax_rate_amount($groups[$group]['total'] + $share, $rate);
        $move = ($amount === null) ? 0 : ($amount - $goods[$group]['net'] - $part);

        if ((abs($move) <= 2) && ($part + $move >= 0) && ($part + $move <= $share)) {
            $part += $move;
        }

        $net += $part;
    }

    return $net;
}

/**
 * The rate a buyer is charged on one line, the one answer to whether goods
 * sent to this address are taxed: the checkout's tax pass writes it to the
 * line (update_order_item_taxes()) and the shipping follows it
 * (pg_recipient_pays_no_tax()). Pure but for the EU list.
 *
 * @param array       $product      taxable, tax_rate and tax_class of the product
 * @param string      $mode         pg_vat_order_tax_mode()
 * @param int         $ship_to_id   0 for a line without a recipient
 * @param string      $country      ISO code the line is taxed on
 * @param string      $site_country ISO code of the shop
 * @param mixed       $zone_rate    pg_tax_rate_for_buyer_address(), false in no zone
 * @param string      $list_country the state whose list sets the rate, '' under a zone
 * @param string      $date         Y-m-d
 * @param bool        $tax_on       pg_tax_switched_on()
 * @return float
 */
function pg_buyer_line_tax_rate($product, $mode, $ship_to_id, $country, $site_country, $zone_rate, $list_country, $date, $tax_on)
{
    if (($mode === 'exempt') || (($mode === 'reverse_charge') && pg_vat_line_reverse_charged($ship_to_id, $country, $site_country))) {
        return 0.0;
    }

    return pg_tax_class_line_rate($tax_on, $product['taxable'] ?? 0, $product['tax_rate'] ?? null, $zone_rate, $list_country,
        (string) ($product['tax_class'] ?? 'standard'), $date);
}

/**
 * Whether a recipient pays no tax: the whole order is exempt, the reverse
 * charge holds for the address, it is outside the shop's tax area, or its
 * zone's rate is 0 and none of its goods is taxed. A zone of 0 % still taxes
 * a product at a rate of its own, and the invoice then shares the shipping
 * between the goods' rates. An address not known yet pays. Pure.
 *
 * @param string  $mode         pg_vat_order_tax_mode()
 * @param int     $ship_to_id
 * @param string  $country      ISO code of the address
 * @param string  $site_country ISO code of the shop
 * @param mixed   $zone_rate    pg_tax_rate_for_buyer_address(), false in no zone
 * @param float[] $rates        pg_buyer_line_tax_rate() of its goods charged today
 * @return bool
 */
function pg_recipient_pays_no_tax($mode, $ship_to_id, $country, $site_country, $zone_rate, array $rates)
{
    if ($mode === 'exempt') {
        return true;
    }

    $country = strtoupper(trim((string) $country));

    if ($country === '') {
        return false;
    }

    if (($mode === 'reverse_charge') && pg_vat_line_reverse_charged($ship_to_id, $country, $site_country)) {
        return true;
    }

    if ($zone_rate === false) {
        return $country !== strtoupper(trim((string) $site_country));
    }

    return ((float) $zone_rate <= 0) && (max($rates ?: array(0)) <= 0);
}

/**
 * The addresses the page shows in place of the stored ones: the express order
 * form's, which reach ship_tos only with the order. update_order_item_taxes()
 * hands over the ones it took the tax on.
 *
 * @param array|null $addresses ship_to_id => [country, state]; null reads them
 * @return array
 */
function pg_order_tax_addresses($addresses = null)
{
    static $kept = array();

    if ($addresses !== null) {
        $kept = (array) $addresses;
    }

    return $kept;
}

/**
 * The recipients of an open order who pay no tax, each with what the tax is
 * taken out of a charge by: its goods charged today, after their share of the
 * order discount, at the shop's own rates (pg_shop_own_tax_state()).
 *
 * @param int        $order_id
 * @param array|null $addresses ship_to_id => [country, state] in place of the stored ones;
 *                              null: pg_order_tax_addresses()
 * @param int|null   $discount  the order discount, minor units; null: the visitor's cart's
 * @return array ship_to_id => ['lines' => array, 'settle' => bool, 'step' => int];
 *               empty where the shop's charges hold no tax
 */
function pg_order_untaxed_recipients($order_id, $addresses = null, $discount = null)
{
    $order_id = (int) $order_id;

    if (($order_id < 1) || !pg_tax_switched_on() || !pg_order_charges_taxed()) {
        return array();
    }

    $own = pg_shop_own_tax_state();

    // A shop without a rate of its own has no tax to take out.
    if ($own['zone_rate'] === false) {
        return array();
    }

    $order = db_item("SELECT status, tax_exempt" . (pg_vat_order_ready() ? ', vat_id' : '') . (pg_schema_has('orders', 'follows_order_id') ? ', follows_order_id' : '') . " FROM orders WHERE id = '" . $order_id . "'");

    if (!is_array($order) || ((string) $order['status'] !== 'incomplete')) {
        return array();
    }

    $addresses = ($addresses === null) ? pg_order_tax_addresses() : $addresses;
    $mode = pg_vat_order_tax_mode($order['tax_exempt'], (string) ($order['vat_id'] ?? ''));
    // An exchange stands on the first order's exemption, line by line, not on
    // the certificates of today.
    $follows = ($mode === 'exempt') && ((int) ($order['follows_order_id'] ?? 0) > 0);
    $taxed = $follows ? array_flip(array_map('intval', array_column(array_filter((array) db_items("SELECT ship_to_id, tax_total FROM order_items WHERE order_id = '" . $order_id . "'"), function ($line) {
        return (int) $line['tax_total'] > 0;
    }), 'ship_to_id'))) : array();
    $exempt_places = $follows ? null : pg_checkout_exempt_places($mode, $order_id);
    $today = date('Y-m-d');
    $site_country = (string) pg_erp_store_country();
    $recipients = array();

    foreach ((array) db_items("SELECT id, country, state FROM ship_tos WHERE order_id = '" . $order_id . "'") as $ship_to) {
        $address = $addresses[(int) $ship_to['id']] ?? $ship_to;
        $country = (string) ($address['country'] ?? '');
        $list_country = '';
        $zone_rate = pg_tax_rate_for_buyer_address($country, (string) ($address['state'] ?? ''), $today, $list_country);

        $its_mode = isset($taxed[(int) $ship_to['id']]) ? 'taxed' : pg_tax_mode_at($mode, $exempt_places, $country, (string) ($address['state'] ?? ''));

        // Its goods can only make it pay: without them it is no candidate either.
        if (pg_recipient_pays_no_tax($its_mode, (int) $ship_to['id'], $country, $site_country, $zone_rate, array())) {
            $recipients[(int) $ship_to['id']] = array('mode' => $its_mode, 'country' => $country, 'zone_rate' => $zone_rate, 'list_country' => $list_country, 'rates' => array());
        }
    }

    if (!$recipients) {
        return array();
    }

    $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
    $lines = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.ship_to_id, order_items.price, order_items.quantity, order_items.recurring_start_date,
            products.taxable, products.tax_rate, products.recurring, products.start, products.selection_type" . pg_shop_tax_class_sql('products.') . "
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . $order_id . "'" . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $item) {
        if (!pg_order_line_charged_today($item['recurring'], $item['recurring_start_date'], $item['start'], $today, $clearcommerce)) {
            continue;
        }

        $lines[(int) $item['id']] = array(
            'amount' => (int) $item['price'] * max(1, (int) $item['quantity']),
            'rate' => pg_order_line_tax_rate(true, $item['taxable'], pg_shop_own_product_rate($own, $item['tax_rate'], (string) ($item['tax_class'] ?? 'standard')), $own['zone_rate']),
            'donation' => ($item['selection_type'] === 'donation'),
            'ship_to_id' => (int) $item['ship_to_id'],
        );

        if (isset($recipients[(int) $item['ship_to_id']])) {
            $to = $recipients[(int) $item['ship_to_id']];
            $recipients[(int) $item['ship_to_id']]['rates'][] = pg_buyer_line_tax_rate($item, $to['mode'], (int) $item['ship_to_id'],
                $to['country'], $site_country, $to['zone_rate'], $to['list_country'], $today, true);
        }
    }

    $untaxed = array();

    foreach ($recipients as $ship_to_id => $to) {
        if (pg_recipient_pays_no_tax($to['mode'], $ship_to_id, $to['country'], $site_country, $to['zone_rate'], $to['rates'])) {
            $untaxed[$ship_to_id] = array();
        }
    }

    if (!$untaxed) {
        return array();
    }

    if ($discount === null) {
        $discount = ((int) ($_SESSION['ecommerce']['order_id'] ?? 0) === $order_id) ? ($_SESSION['ecommerce']['order_discount'] ?? 0) : 0;
    }

    $discount = pg_order_charged_discount($discount, min(array_sum(array_column($lines, 'amount')), array_sum(pg_order_discount_amounts($lines))));

    $before = array_map(function ($line) {
        return $line['amount'];
    }, $lines);
    $free = pg_order_goods_free($lines, $discount);

    foreach (pg_order_discount_shares($discount, $lines) as $id => $share) {
        $lines[$id]['amount'] -= (int) $share;
    }

    $settle = pg_order_charges_settle_rates();
    $step = pg_order_money_step($order_id);

    foreach (array_keys($untaxed) as $ship_to_id) {
        $its_lines = array_filter($lines, function ($line) use ($ship_to_id) {
            return $line['ship_to_id'] === $ship_to_id;
        });

        if ($free) {
            foreach (pg_order_charge_whole_weights(array_intersect_key($before, $its_lines)) as $id => $whole) {
                $its_lines[$id]['whole'] = $whole;
            }
        }

        $untaxed[$ship_to_id] = array(
            'lines' => $its_lines,
            'settle' => $settle,
            'step' => $step,
        );
    }

    return $untaxed;
}

/**
 * What a recipient is charged of a shipping cost: the cost, or without its
 * tax for one who pays none.
 *
 * @param int        $cost    minor units, as the method gives it
 * @param array|null $untaxed the recipient's entry of pg_order_untaxed_recipients(), null for none
 * @return int
 */
function pg_recipient_shipping_cost($cost, $untaxed)
{
    return $untaxed ? pg_charge_without_tax((int) $cost, $untaxed['lines'], $untaxed['settle'], $untaxed['step']) : (int) $cost;
}

/**
 * The shipping each recipient of an order is charged. A placed order's as it
 * was charged.
 *
 * @param int      $order_id
 * @param int|null $discount the order discount, minor units; null: the visitor's cart's
 * @return array ship_to_id => ['cost', 'original' (before a shipping offer, 0 without one),
 *               'stored', 'stored_original' => int, 'untaxed' => bool, the tax is taken out]
 */
function pg_order_shipping_costs($order_id, $discount = null)
{
    $untaxed = pg_order_untaxed_recipients($order_id, null, $discount);
    $costs = array();

    foreach ((array) db_items("SELECT id, shipping_cost, original_shipping_cost FROM ship_tos WHERE order_id = '" . (int) $order_id . "' ORDER BY id") as $row) {
        $recipient = $untaxed[(int) $row['id']] ?? null;
        $costs[(int) $row['id']] = array(
            'cost' => pg_recipient_shipping_cost($row['shipping_cost'], $recipient),
            'original' => pg_recipient_shipping_cost($row['original_shipping_cost'], $recipient),
            'stored' => (int) $row['shipping_cost'],
            'stored_original' => (int) $row['original_shipping_cost'],
            // Its goods at 0 for every buyer leave a charge as it is.
            'untaxed' => (pg_recipient_shipping_cost(1000000, $recipient) < 1000000),
        );
    }

    return $costs;
}

/**
 * The shipping an order is charged, minor units (pg_order_shipping_costs()).
 *
 * @param int $order_id
 * @return int
 */
function pg_order_shipping_sum($order_id)
{
    return (int) array_sum(array_column(pg_order_shipping_costs($order_id), 'cost'));
}

/**
 * ship_tos rows of a page with the costs their recipients are charged.
 *
 * @param int   $order_id
 * @param array $rows  each with id, shipping_cost and original_shipping_cost
 * @param int   $unit  what one of the rows' amounts is in minor units: 100 where they are divided
 * @return array
 */
function pg_order_ship_to_rows($order_id, array $rows, $unit = 1)
{
    $costs = $rows ? pg_order_shipping_costs($order_id) : array();

    foreach ($rows as $key => $row) {
        $cost = $costs[(int) ($row['id'] ?? 0)] ?? null;

        if ($cost && $cost['untaxed']) {
            $rows[$key]['shipping_cost'] = $cost['cost'] / $unit;
            $rows[$key]['original_shipping_cost'] = $cost['original'] / $unit;
        }
    }

    return $rows;
}

/**
 * Writes the costs an order was charged to its recipients as it is placed. A
 * compare-and-set on the cost read, on an order still open: the payment
 * service's message and the visitor's return may both come this far.
 *
 * @param int   $order_id
 * @param array $costs pg_order_shipping_costs()
 * @return void
 */
function pg_order_shipping_costs_store($order_id, array $costs)
{
    foreach ($costs as $ship_to_id => $cost) {
        if (($cost['cost'] === $cost['stored']) && ($cost['original'] === $cost['stored_original'])) {
            continue;
        }

        db_q(
            "UPDATE ship_tos SET shipping_cost = ?, original_shipping_cost = ?
            WHERE id = ? AND order_id = ? AND shipping_cost = ?
                AND EXISTS (SELECT 1 FROM orders WHERE orders.id = ship_tos.order_id AND orders.status = 'incomplete')",
            array((string) $cost['cost'], (string) $cost['original'], (string) $ship_to_id, (string) (int) $order_id, (string) $cost['stored'])) or output_error('Query failed.');
    }
}

/**
 * The recipients whose shipping stands without tax beside goods that are
 * taxed, in an order that has both: sent abroad, or where a tax exemption
 * certificate holds, every line at 0. Pure.
 *
 * @param array  $lines        rows: ship_to_id, rate (as charged), country (the recipient's), exempt
 *                             (true: a taxed product a certificate left without tax)
 * @param string $site_country ISO code of the shop
 * @return int[] ship_to ids, empty for an order all taxed or all without tax
 */
function pg_order_recipients_apart(array $lines, $site_country)
{
    $apart = array();
    $taxed = array();

    foreach ($lines as $line) {
        $id = (int) $line['ship_to_id'];
        $country = strtoupper(trim((string) ($line['country'] ?? '')));

        if (!isset($line['rate']) || ($line['rate'] === '')) {
            return array();
        }

        if ((float) $line['rate'] > 0) {
            $taxed[$id] = true;
        } elseif (($id > 0) && (!empty($line['exempt']) || (($country !== '') && ($country !== strtoupper(trim((string) $site_country)))))) {
            $apart[$id] = true;
        }
    }

    return $taxed ? array_keys(array_diff_key($apart, $taxed)) : array();
}

/**
 * The lines of an order that are sent to nobody - a gift card, a download, a
 * donation - beside goods that go to a recipient. Pure.
 *
 * @param array $lines  order_items id => ['ship_to_id', 'rate' (as charged)]
 * @return int[] order_items ids, empty where nothing or everything is sent
 */
function pg_order_lines_unsent(array $lines)
{
    $unsent = array();

    foreach ($lines as $id => $line) {
        if (!isset($line['rate']) || ($line['rate'] === '')) {
            return array();
        }

        if ((int) $line['ship_to_id'] <= 0) {
            $unsent[] = (int) $id;
        }
    }

    return (count($unsent) < count($lines)) ? $unsent : array();
}

/**
 * Whether nothing is left of an order's lines: the order discount, or prices
 * of nothing, took them whole. One minor unit left is not. Pure.
 *
 * @param array $lines     key => ['amount' => int minor units, or 'line_total', or 'price' and 'quantity',
 *                         and 'donation' => bool]
 * @param int   $discount  the order discount still to come off them, minor units
 * @return bool  false for lines without an amount
 */
function pg_order_goods_free(array $lines, $discount = 0)
{
    foreach ($lines as $key => $line) {
        if (isset($line['amount']) || isset($line['line_total'])) {
            $lines[$key]['amount'] = (int) round($line['amount'] ?? $line['line_total']);
        } elseif (isset($line['price'])) {
            $lines[$key]['amount'] = (int) $line['price'] * max(1, (int) ($line['quantity'] ?? 1));
        } else {
            return false;
        }
    }

    foreach (pg_order_discount_shares((int) round((float) $discount), $lines) as $key => $share) {
        if ($lines[$key]['amount'] > (int) $share) {
            return false;
        }
    }

    return (bool) $lines;
}

/**
 * An order's lines marked for how its shipping is shared between their rates
 * (pg_order_charges_reachable(), erp_order_charge_lines()). 'apart', on the
 * goods of a recipient whose shipping holds no tax, is that shipping on the
 * recipient's first line and 0 on its others; read only for an order with
 * taxed and untaxed lines. 'unsent' is true on a line sent to nobody beside
 * goods that are sent, which has no share of the shipping. 'whole', on every
 * line of an order of which nothing is left (pg_order_goods_free()), is what
 * the line came to before the discount without tax, by which its charges are
 * shared. An order placed before its shipping was taken so stays as it was
 * invoiced.
 *
 * @param int    $order_id
 * @param array  $lines    order_items id => line, with its amount as pg_order_goods_free() reads it
 * @param string $rate_key the key of the line's rate
 * @param int    $discount the order discount still to come off the amounts, minor units
 * @return array
 */
function pg_order_shipping_apart($order_id, array $lines, $rate_key = 'rate', $discount = 0)
{
    return pg_orders_shipping_apart(array((int) $order_id => $lines), $rate_key, array((int) $order_id => $discount))[(int) $order_id];
}

/**
 * pg_order_shipping_apart() of several orders; the queries do not grow with
 * the placed ones.
 *
 * @param array  $orders    order id => $lines
 * @param string $rate_key  the key of the line's rate
 * @param array  $discounts order id => the order discount still to come off the amounts
 * @return array  $orders with the lines marked
 */
function pg_orders_shipping_apart(array $orders, $rate_key = 'rate', array $discounts = array())
{
    $rates = array();
    $free = array();

    foreach ($orders as $order_id => $of_order) {
        $of_order = array_map('floatval', array_column($of_order, $rate_key));

        if (((int) $order_id > 0) && (count(array_unique($of_order, SORT_REGULAR)) > 1)) {
            $rates[(int) $order_id] = $of_order;
        }

        // With every rate at 0 the charges stay at 0, whatever they are shared by.
        if (((int) $order_id > 0) && $of_order && (max($of_order) > 0) && pg_order_goods_free($orders[$order_id], $discounts[$order_id] ?? 0)) {
            $free[(int) $order_id] = true;
        }
    }

    if ((!$rates && !$free) || !pg_order_charges_taxed()) {
        return $orders;
    }

    $since = (int) pg_config_text(PG_SHIPPING_APART_SINCE);
    $sent_since = (int) pg_config_text(PG_SHIPPING_SENT_SINCE);
    $whole_since = $free ? (int) pg_config_text(PG_SHIPPING_WHOLE_SINCE) : 0;
    $open = array();
    $placed = array();
    $by_sent = array();
    $whole = array();

    foreach ((array) db_items("SELECT id, status, order_date, " . ($free && pg_schema_has('orders', 'prices_include_tax') ? 'prices_include_tax, ' : '') . (pg_schema_has('orders', 'type') ? 'type' : "'online' AS type") . " FROM orders WHERE id IN (" . implode(', ', array_keys($rates + $free)) . ")") as $order) {
        if ((string) $order['type'] !== 'online') {
            continue;
        }

        $order_id = (int) $order['id'];
        $is_open = ((string) $order['status'] === 'incomplete');

        if (isset($free[$order_id]) && ($is_open || (($whole_since > 0) && ((int) $order['order_date'] >= $whole_since)))) {
            $whole[$order_id] = (int) ($order['prices_include_tax'] ?? 0);

            // From here on such an order's invoice shares its charges so.
            if ($is_open && ($whole_since <= 0)) {
                $whole_since = time() - 1;
                pg_config_text_claim(PG_SHIPPING_WHOLE_SINCE, '', (string) $whole_since);
            }
        }

        if (!isset($rates[$order_id])) {
            continue;
        }

        if ((max($rates[$order_id]) > 0) && (min($rates[$order_id]) <= 0)) {
            if ($is_open) {
                $open[] = $order_id;
            } elseif (($since > 0) && ((int) $order['order_date'] >= $since)) {
                $placed[] = $order_id;
            }
        }

        if ($is_open || (($sent_since > 0) && ((int) $order['order_date'] >= $sent_since))) {
            $by_sent[$order_id] = $is_open;
        }
    }

    if (!$open && !$placed && !$by_sent && !$whole) {
        return $orders;
    }

    $lines = array();

    foreach (array_unique(array_merge($open, $placed, array_keys($by_sent), array_keys($whole))) as $order_id) {
        $lines += array_fill_keys(array_keys($orders[$order_id]), $order_id);
    }

    $rows = array();
    $before = array();
    $addresses = $open ? pg_order_tax_addresses() : array();
    $in_part = ($open || $placed) ? array_flip(pg_orders_exempt_in_part(array_merge($open, $placed))) : array();
    $own = $in_part ? pg_shop_own_tax_state() : null;

    foreach ((array) db_items("SELECT order_items.id, order_items.ship_to_id, ship_tos.country" . ($whole ? ", order_items.price, order_items.quantity, order_items.tax_total" : '') . ($in_part ? ", products.taxable, products.tax_rate" . pg_shop_tax_class_sql('products.') : '') . "
        FROM order_items
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id" . ($in_part ? "
        LEFT JOIN products ON products.id = order_items.product_id" : '') . "
        WHERE order_items.id IN (" . implode(', ', array_map('intval', array_keys($lines))) . ")") as $row) {
        $order_id = $lines[(int) $row['id']];

        if (isset($whole[$order_id])) {
            $before[$order_id][(int) $row['id']] = pg_line_amount_without_tax($whole[$order_id], (int) $row['price'] * max(1, (int) $row['quantity']), (int) $row['tax_total']);
        }

        $rows[$order_id][(int) $row['id']] = array(
            'ship_to_id' => (int) $row['ship_to_id'],
            'country' => (in_array($order_id, $open, true) ? ($addresses[(int) $row['ship_to_id']]['country'] ?? null) : null) ?? $row['country'],
            'rate' => $orders[$order_id][(int) $row['id']][$rate_key] ?? null,
            'exempt' => isset($in_part[$order_id]) && !empty($row['taxable']) && ($own['zone_rate'] !== false)
                && (pg_order_line_tax_rate(true, 1, pg_shop_own_product_rate($own, $row['tax_rate'], (string) ($row['tax_class'] ?? 'standard')), $own['zone_rate']) > 0),
        );
    }

    foreach ($before as $order_id => $amounts) {
        foreach (pg_order_charge_whole_weights($amounts) as $id => $weight) {
            $orders[$order_id][$id]['whole'] = $weight;
        }
    }

    foreach (array_intersect_key($rows, $by_sent) as $order_id => $of_order) {
        foreach (pg_order_lines_unsent($of_order) as $id) {
            $orders[$order_id][$id]['unsent'] = true;

            // From here on such an order's invoice shares the shipping so.
            if ($by_sent[$order_id] && ($sent_since <= 0)) {
                $sent_since = time() - 1;
                pg_config_text_claim(PG_SHIPPING_SENT_SINCE, '', (string) $sent_since);
            }
        }
    }

    $country = (string) pg_erp_store_country();
    $apart = array_filter(array_map(function ($of_order) use ($country) {
        return array_flip(pg_order_recipients_apart($of_order, $country));
    }, array_intersect_key($rows, array_flip(array_merge($open, $placed)))));

    if (!$apart) {
        return $orders;
    }

    // From here on such an order's invoice keeps the shipping apart.
    if ($since <= 0) {
        pg_config_text_claim(PG_SHIPPING_APART_SINCE, '', (string) (time() - 1));
    }

    $costs = array();

    foreach (array_intersect($open, array_keys($apart)) as $order_id) {
        $costs += array_map(function ($cost) {
            return (int) $cost['cost'];
        }, pg_order_shipping_costs($order_id));
    }

    // A placed order's recipients hold what they were charged.
    if (array_intersect($placed, array_keys($apart))) {
        foreach ((array) db_items("SELECT id, shipping_cost FROM ship_tos WHERE order_id IN (" . implode(', ', array_intersect($placed, array_keys($apart))) . ")") as $row) {
            $costs[(int) $row['id']] = (int) $row['shipping_cost'];
        }
    }

    foreach ($apart as $order_id => $recipients) {
        foreach (array_keys($orders[$order_id]) as $id) {
            $ship_to_id = $rows[$order_id][$id]['ship_to_id'] ?? 0;

            if (isset($recipients[$ship_to_id])) {
                $orders[$order_id][$id]['apart'] = $costs[$ship_to_id] ?? 0;
                $costs[$ship_to_id] = 0;
            }
        }
    }

    return $orders;
}

/**
 * The line under an open order's shipping that says it is without tax, in the
 * words the page gives the reason in. Pure.
 *
 * @param array $costs  pg_order_shipping_costs()
 * @param bool  $picked only recipients whose shipping costs something now; false also counts
 *                      those whose method is still being picked
 * @return string plain text, not escaped; '' where the tax is taken out of nobody's
 */
function pg_order_shipping_untaxed_text(array $costs, $picked = true)
{
    $charged = array_filter($costs, function ($cost) use ($picked) {
        return !$picked || ($cost['cost'] > 0);
    });
    $untaxed = array_filter($charged, function ($cost) {
        return $cost['untaxed'];
    });

    if (!$untaxed) {
        return '';
    }

    return (count($untaxed) === count($charged))
        ? lang('No tax: this charge is without tax.')
        : lang('No tax: a part of this charge is without tax.');
}

/**
 * An open order's shipping as its totals print it: the amount, with
 * pg_order_shipping_untaxed_text() as a small line under it. Both stand at
 * the end of the row, whatever the row is drawn with.
 *
 * @param int    $order_id
 * @param string $amount   the formatted amount, HTML
 * @return string HTML
 */
function pg_order_shipping_amount_html($order_id, $amount)
{
    $text = pg_order_shipping_untaxed_text(pg_order_shipping_costs($order_id));

    return ($text === '') ? $amount
        : '<span style="display: block; text-align: end">' . $amount . '</span>'
            . '<small class="pg-shipping-untaxed" style="display: block; text-align: end; opacity: .75">' . h($text) . '</small>';
}
