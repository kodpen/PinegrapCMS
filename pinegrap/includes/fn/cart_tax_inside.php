<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A cart whose prices hold their tax (the setting, tax_inside.php). The cart
 * keeps the rule it is priced by in its own row, orders.prices_include_tax,
 * and the order is placed with it: every total asks pg_order_include_tax()
 * and never the setting. A changed setting reaches an open cart at its next
 * pass (pg_cart_tax_rule_follow()), and the buyer is told.
 *
 * A buyer who pays no tax (tax-exempt, the reverse charge, an address no tax
 * is taken on) is charged the price without the shop's own rate for the
 * product. update_order_item_prices() writes that unit price to the line and
 * the typed one back once the buyer pays tax again; the session keeps which
 * lines they are, so the offers weigh such a line at the price it stands at
 * (pg_cart_line_price()) and the pages say how much tax was taken out.
 *
 * With the setting off, and while no cart was priced with it on, nothing
 * here changes a figure.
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
 * The rule an order's amounts are read by: whether its prices hold their tax.
 *
 * @param int $order_id a placed order or an open cart
 * @return int 1 the tax is inside, 0 it is added
 */
function pg_order_include_tax($order_id)
{
    if (((int) $order_id < 1) || !pg_schema_has('orders', 'prices_include_tax')) {
        return 0;
    }

    return ((int) db_value("SELECT prices_include_tax FROM orders WHERE id = '" . (int) $order_id . "'") === 1) ? 1 : 0;
}

/**
 * Whether the cart is being paid at a payment service: it completes under
 * the rule and at the prices it was sent with.
 *
 * @return bool
 */
function pg_cart_tax_waits()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');

    return pg_cart_payment_waits($_SESSION['ecommerce'] ?? null, $_SERVER['REQUEST_METHOD'] ?? '', pg_payment_is_return_mode($_GET['mode'] ?? ''));
}

/**
 * Whether a cart moving to another rule is a change its buyer has seen: the
 * cart was priced under the old one before, and it holds a line that is
 * taxed. A new cart takes the rule without a word. Pure.
 *
 * @param int   $from   the cart's rule until now
 * @param bool  $priced this session priced the cart before
 * @param array $lines  the active lines: taxable, tax_total, selection_type
 * @return bool
 */
function pg_cart_tax_rule_told($from, $priced, $lines)
{
    $taxable = false;
    $taxed = false;

    foreach ((array) $lines as $line) {
        if (!empty($line['taxable']) && (($line['selection_type'] ?? '') !== 'donation')) {
            $taxable = true;
            $taxed = $taxed || ((int) ($line['tax_total'] ?? 0) !== 0);
        }
    }

    return $taxable && (((int) $from === 1) || $priced || $taxed);
}

/**
 * Brings an open cart to the shop's rule of now and answers the rule it is
 * priced by. The change is kept for the buyer (pg_cart_tax_rule_notices()).
 *
 * @param int $order_id
 * @return int 1 or 0
 */
function pg_cart_tax_rule_follow($order_id)
{
    $order_id = (int) $order_id;
    $from = pg_order_include_tax($order_id);

    if (($order_id < 1) || !pg_schema_has('orders', 'prices_include_tax') || pg_cart_tax_waits()) {
        return $from;
    }

    $to = pg_prices_include_tax() ? 1 : 0;

    if ($to === $from) {
        return $from;
    }

    db_q("UPDATE orders SET prices_include_tax = ? WHERE id = ? AND status = 'incomplete'", array($to, $order_id));

    $lines = pg_tax_switched_on()
        ? (array) db_items("SELECT order_items.tax_total, products.taxable, products.selection_type
            FROM order_items
            INNER JOIN products ON products.id = order_items.product_id
            WHERE order_items.order_id = '" . $order_id . "'" . pg_order_item_active_sql())
        : array();

    if (pg_cart_tax_rule_told($from, isset($_SESSION['ecommerce']['priced_as'][$order_id]), $lines)) {
        // Turned back before the buyer was told: nothing changed for them.
        if (isset($_SESSION['ecommerce']['tax_rule_changed'][$order_id])) {
            unset($_SESSION['ecommerce']['tax_rule_changed']);
        } else {
            $_SESSION['ecommerce']['tax_rule_changed'] = array($order_id => $to);
        }
    }

    return pg_order_include_tax($order_id);
}

/**
 * What the buyer reads where the shop's rule changed under their cart. HTML.
 * Told once.
 *
 * @param int $order_id
 * @return string[]
 */
function pg_cart_tax_rule_notices($order_id)
{
    $to = $_SESSION['ecommerce']['tax_rule_changed'][(int) $order_id] ?? null;
    unset($_SESSION['ecommerce']['tax_rule_changed']);

    if ($to === null) {
        return array();
    }

    return array($to
        ? lang('Our prices now include tax, so the total of your order has changed. Please check the total before you continue.')
        : lang('Tax is now added to our prices, so the total of your order has changed. Please check the total before you continue.'));
}

/**
 * The shop's own rate that comes out of a line's price, 0 where the price
 * stands as typed: the buyer's address is known and gives the line no tax,
 * and the product holds the shop's. A donation is the amount the buyer
 * typed. Pure.
 *
 * @param array $line today_rate and today_known (pg_cart_tax_lines_today()), taxable,
 *                    tax_rate, tax_class and selection_type of the product
 * @param array $own  pg_shop_own_tax_state()
 * @return float percent
 */
function pg_cart_line_untaxed_rate($line, $own)
{
    if (($own['zone_rate'] === false) || empty($line['today_known']) || ((float) ($line['today_rate'] ?? 0) > 0)
        || (($line['selection_type'] ?? '') === 'donation')) {
        return 0.0;
    }

    return max(0.0, (float) pg_order_line_tax_rate(true, $line['taxable'] ?? 0,
        pg_shop_own_product_rate($own, $line['tax_rate'] ?? null, (string) ($line['tax_class'] ?? 'standard')), $own['zone_rate']));
}

/**
 * The lines of an open cart whose buyer pays no tax on them, each with the
 * rate its price is to be without.
 *
 * @param int        $order_id
 * @param array|null $addresses ship_to_id => [country, state] in place of the stored ones;
 *                              null: pg_order_tax_addresses()
 * @param array|null $lines     id => ship_to_id, product_id of lines not in the cart yet; null
 *                              reads the cart's
 * @return array id => float percent
 */
function pg_cart_untaxed_rates($order_id, $addresses = null, $lines = null)
{
    $own = pg_shop_own_tax_state();

    if (((int) $order_id < 1) || !pg_tax_switched_on() || ($own['zone_rate'] === false)) {
        return array();
    }

    $columns = "products.taxable, products.tax_rate, products.selection_type" . pg_shop_tax_class_sql('products.');

    if ($lines === null) {
        $lines = array_column((array) db_items("SELECT order_items.id, order_items.ship_to_id, " . $columns . "
            FROM order_items
            INNER JOIN products ON products.id = order_items.product_id
            WHERE order_items.order_id = '" . (int) $order_id . "'"), null, 'id');
    } else {
        foreach ($lines as $id => $line) {
            $lines[$id] += (array) db_item("SELECT " . $columns . " FROM products WHERE id = '" . (int) $line['product_id'] . "'");
        }
    }

    $rates = array();

    pg_widget_load('cart');
    foreach (pg_cart_tax_lines_today($lines, $order_id, ($addresses === null) ? pg_order_tax_addresses() : $addresses) as $id => $line) {
        $rate = pg_cart_line_untaxed_rate($line, $own);

        if ($rate > 0) {
            $rates[$id] = $rate;
        }
    }

    return $rates;
}

/**
 * The cart's lines that stand at a price without tax, as the last price pass
 * left them; or, with $lines, keeps them.
 *
 * @param int        $order_id
 * @param array|null $lines  id => ['rate' => float percent, 'typed' => int the unit price
 *                           with its tax, null on a line an offer prices]
 * @return array
 */
function pg_cart_untaxed_lines($order_id, $lines = null)
{
    if ($lines !== null) {
        unset($_SESSION['ecommerce']['untaxed_lines']);

        if ($lines) {
            $_SESSION['ecommerce']['untaxed_lines'] = array((int) $order_id => $lines);
        }
    }

    $kept = $_SESSION['ecommerce']['untaxed_lines'][(int) $order_id] ?? array();

    return is_array($kept) ? $kept : array();
}

/**
 * A price of the shop as a line of the session's cart is charged it: without
 * the tax on a line whose buyer pays none, else as it is.
 *
 * @param int|string       $order_item_id
 * @param int|string|float $price  minor units of the cart's currency
 * @return int|string|float
 */
function pg_cart_line_price($order_item_id, $price)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $rate = pg_cart_untaxed_lines($order_id)[(int) $order_item_id]['rate'] ?? 0;

    return ($rate > 0) ? pg_price_without_tax((int) round((float) $price), $rate, pg_order_money_step($order_id)) : $price;
}

/**
 * pg_cart_line_price() for a product about to become a line of the session's
 * cart.
 *
 * @param int|string $product_id
 * @param int|string $ship_to_id 0 for a line without a recipient
 * @param int|string $price
 * @return int|string
 */
function pg_cart_new_line_price($product_id, $ship_to_id, $price)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if (!pg_order_include_tax($order_id)) {
        return $price;
    }

    $rate = pg_cart_untaxed_rates($order_id, null, array(array('ship_to_id' => (int) $ship_to_id, 'product_id' => (int) $product_id)))[0] ?? 0;

    return ($rate > 0) ? pg_price_without_tax((int) $price, $rate, pg_order_money_step($order_id)) : $price;
}

/**
 * A cart line's row for the offers: its product's price in the cart's
 * currency (pg_market_cart_offer_row()), as the line is charged it.
 *
 * @param array $row id (order_items.id), product_price
 * @return array
 */
function pg_cart_line_offer_row($row)
{
    $row = pg_market_cart_offer_row($row);

    if (isset($row['product_price'])) {
        $row['product_price'] = pg_cart_line_price($row['id'], $row['product_price']);
    }

    return $row;
}

/**
 * A member's agreed price (pg_market_cart_member_prices()) as a line is
 * charged it, the list price and the terms it is weighed by with it.
 *
 * @param int|string $order_item_id
 * @param array      $member price, list, terms
 * @return array
 */
function pg_cart_line_member_price($order_item_id, $member)
{
    foreach (array('price', 'list') as $key) {
        if (isset($member[$key])) {
            $member[$key] = pg_cart_line_price($order_item_id, $member[$key]);
        }
    }

    // A price of 0 in the terms means "none agreed" and stays 0.
    if (isset($member['terms']['price'])) {
        $member['terms']['price'] = pg_cart_line_price($order_item_id, $member['terms']['price']);
    }

    return $member;
}

/**
 * The price a line would hold now had the shop changed nothing: what
 * pg_cart_line_price_moved() compares with, so a price that moves only
 * because its buyer became, or stopped being, one who pays no tax is not
 * told as the shop's change. Pure.
 *
 * @param int        $held     order_items.price
 * @param array|null $before   the line in pg_cart_untaxed_lines() before this pass
 * @param int        $typed    the shop's price of now
 * @param int        $price    the price the line gets now
 * @return int
 */
function pg_cart_line_price_was($held, $before, $typed, $price)
{
    $was = isset($before['typed']) ? (int) $before['typed'] : (int) $held;

    return ($was === (int) $typed) ? (int) $price : (int) $held;
}

/**
 * Brings the cart's prices to the rule and the addresses its tax is about to
 * be taken by, before update_order_item_taxes() takes it: an address the
 * checkout has only now can make a line one without tax. Offers are weighed
 * again on the prices it leaves. Nothing while the order is being paid.
 *
 * @param int   $order_id
 * @param array $addresses ship_to_id => [country, state] taken instead of the stored ones
 * @return void
 */
function pg_cart_prices_settle($order_id, $addresses)
{
    static $settling = false;

    $order_id = (int) $order_id;

    if ($settling || ($order_id < 1) || !pg_schema_has('orders', 'prices_include_tax')) {
        return;
    }

    $include = pg_prices_include_tax() ? 1 : 0;
    $kept = pg_cart_untaxed_lines($order_id);

    // Before the setting is ever on, no more than its row is read.
    if ((!$include && !$kept && !pg_order_include_tax($order_id)) || pg_cart_tax_waits()) {
        return;
    }

    if (($include === pg_order_include_tax($order_id))
        && (($include ? pg_cart_untaxed_rates($order_id, $addresses) : array()) == array_map(function ($line) { return (float) $line['rate']; }, $kept))) {
        return;
    }

    $settling = true;
    update_order_item_prices();
    apply_offers_to_cart();
    $settling = false;
}

/**
 * The tax the prices of the lines sold without tax no longer hold. Pure.
 *
 * @param array $lines per line: price (as charged), quantity, rate (taken out), typed
 *                     (the price with its tax, null where an offer made the price)
 * @param int   $step  the cart currency's smallest unit in hundredths
 * @return int minor units
 */
function pg_cart_tax_taken_out($lines, $step = 1)
{
    $sum = 0;

    foreach ((array) $lines as $line) {
        $price = (int) $line['price'];
        $quantity = max(1, (int) $line['quantity']);
        $typed = $line['typed'] ?? null;

        // An offer's price is its own: the tax it would have held is taken by the rate.
        $sum += (($typed !== null) && ($price === (int) pg_price_without_tax((int) $typed, $line['rate'], $step)))
            ? ((int) $typed - $price) * $quantity
            : (int) pg_tax_by_rate(array(array('amount' => $price * $quantity, 'rate' => $line['rate'])), $step)[0];
    }

    return $sum;
}

/**
 * The cart's line about the tax taken out of its prices.
 *
 * @param int $order_id
 * @return string plain text, not escaped; '' where nothing is taken out
 */
function pg_cart_tax_taken_out_text($order_id)
{
    $lines = pg_order_include_tax($order_id) ? pg_cart_untaxed_lines($order_id) : array();

    if (!$lines) {
        return '';
    }

    $rows = array();

    foreach ((array) db_items("SELECT id, price, quantity FROM order_items
        WHERE order_id = '" . (int) $order_id . "' AND id IN (" . implode(', ', array_map('intval', array_keys($lines))) . ")" . pg_order_item_active_sql()) as $row) {
        $rows[] = $row + $lines[(int) $row['id']];
    }

    $taken_out = pg_cart_tax_taken_out($rows, pg_order_money_step($order_id));

    return ($taken_out > 0)
        ? lang(array('string' => '{var:1} of tax taken out', 'vars' => array(pg_visitor_money_text($taken_out / 100))))
        : '';
}

/**
 * pg_cart_tax_taken_out_text() as a small line under a figure.
 *
 * @param int $order_id
 * @return string HTML, '' where nothing is taken out
 */
function pg_cart_tax_taken_out_html($order_id)
{
    $text = pg_cart_tax_taken_out_text($order_id);

    return ($text === '') ? ''
        : '<small class="pg-tax-taken-out" style="display: block; text-align: end; opacity: .75">' . h($text) . '</small>';
}

/**
 * An order's tax as one of its papers prints it: the amount as it is where
 * the tax was added, "... included" where the prices hold it. Pure.
 *
 * @param mixed      $include orders.prices_include_tax
 * @param int|string $tax     minor units
 * @param string     $amount  the tax as the paper writes amounts, HTML or plain text
 * @return string the same kind of text
 */
function pg_order_tax_words($include, $tax, $amount)
{
    return (pg_order_tax_added($include, 1) || ((int) $tax === 0)) ? $amount
        : lang(array('string' => '{var:1} included', 'vars' => array($amount)));
}

/**
 * pg_order_tax_words() for an HTML table of totals, kept on one line: the
 * column is as narrow as its amounts. Pure.
 *
 * @param mixed      $include orders.prices_include_tax
 * @param int|string $tax     minor units
 * @param string     $amount  HTML
 * @return string HTML
 */
function pg_order_tax_words_html($include, $tax, $amount)
{
    $words = pg_order_tax_words($include, $tax, $amount);

    return ($words === $amount) ? $amount : '<span style="white-space: nowrap">' . $words . '</span>';
}

/**
 * The tax as a total whose prices hold it says it. Pure.
 *
 * @param mixed      $include pg_order_include_tax()
 * @param int|string $tax     minor units
 * @return string plain text; '' where the tax is added, or is none
 */
function pg_order_tax_included_text($include, $tax)
{
    return (pg_order_tax_added($include, 1) || ((int) $tax === 0)) ? ''
        : pg_order_tax_words($include, $tax, pg_visitor_money_text((int) $tax / 100));
}

/**
 * An open order's tax as its totals print it: the amount alone where it is
 * added; "included" where the prices hold it, with the line about a tax taken
 * out of them under it.
 *
 * @param int        $order_id
 * @param string     $amount the formatted amount, HTML
 * @param int|string $tax    minor units
 * @param bool       $whole  the whole order's tax; false for a part's (a renewal's), which
 *                           has no line about the tax taken out and names no taxes
 * @param array|null $lines  the tax by name (pg_tax_lines_sum()) where the page has it or names it
 *                           itself; null reads what the checkout's tax pass wrote
 * @return string HTML
 */
function pg_order_tax_amount_html($order_id, $amount, $tax, $whole = true, $lines = null)
{
    $included = pg_order_tax_included_text(pg_order_include_tax($order_id), $tax);
    $taken_out = $whole ? pg_cart_tax_taken_out_html($order_id) : '';
    $html = ($included === '') ? $amount : h($included);

    if ($whole) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');
        $html = pg_tax_lines_html($lines ?? pg_order_tax_lines($order_id, $tax, (int) ($_SESSION['ecommerce']['order_discount'] ?? 0)), $html, function ($cents) {
            return h(pg_visitor_money_text($cents / 100));
        });
    }

    return ($taken_out === '') ? $html
        : '<span style="display: block; text-align: end">' . $html . '</span>' . $taken_out;
}
