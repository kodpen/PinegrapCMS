<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The switch "Prices include tax" of Site Settings > Commerce: the question
 * asked before it is turned, with a price of the shop before and after, and
 * the save. What the setting means is includes/fn/tax_inside.php; turning it
 * rewrites no price.
 *
 * Loaded by the Commerce settings (includes/settings/commerce.php and
 * commerce.save.php).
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
 * The product the question names: the first of the products given whose price
 * holds a tax under the shop's own rate. Pure.
 *
 * @param array $products rows: name, short_description, price, taxable, tax_rate,
 *                        selection_type, and tax_class where the column exists
 * @param bool  $tax_on   pg_tax_switched_on()
 * @param array $own      pg_shop_own_tax_state()
 * @return array|null name, price (as typed), added (with the tax on top), in minor units
 */
function pg_prices_with_tax_example($products, $tax_on, $own)
{
    foreach ((array) $products as $product) {
        if (!pg_product_price_holds_tax(true, $tax_on, $own, $product)) {
            continue;
        }

        $price = (int) $product['price'];
        $rate = pg_order_line_tax_rate(true, 1,
            pg_shop_own_product_rate($own, $product['tax_rate'] ?? null, (string) ($product['tax_class'] ?? 'standard')), $own['zone_rate']);
        $tax = (int) pg_tax_lines_by_rule(0, array(array('amount' => $price, 'rate' => $rate)))[0];

        if ($tax > 0) {
            $name = trim((string) ($product['short_description'] ?? ''));

            return array(
                'name' => ($name !== '') ? $name : (string) ($product['name'] ?? ''),
                'price' => $price,
                'added' => $price + $tax,
            );
        }
    }

    return null;
}

/**
 * pg_prices_with_tax_example() of this shop, from products on sale.
 *
 * @return array|null
 */
function pg_prices_with_tax_example_read()
{
    if (!pg_tax_switched_on()) {
        return null;
    }

    return pg_prices_with_tax_example((array) db_items("SELECT name, short_description, price, taxable, tax_rate, selection_type" . pg_shop_tax_class_sql() . "
        FROM products
        WHERE enabled = 1 AND taxable = 1 AND price > 0 AND selection_type <> 'donation'" . (pg_schema_has('products', 'recycled') ? " AND recycled = 0" : '') . "
        ORDER BY id ASC
        LIMIT 20"), true, pg_shop_own_tax_state());
}

/**
 * The question before the switch is turned: that no price is rewritten but
 * those a supplier feed writes, what a buyer pays from then on, and what keeps
 * the rule it began under. Pure but for lang().
 *
 * @param bool          $on           it is being turned on
 * @param array|null    $example      pg_prices_with_tax_example()
 * @param bool          $marketplaces the shop sends its prices to a marketplace
 * @param callable|null $money        minor units => text; null writes the base currency
 * @param bool          $feeds        a supplier feed's price rule writes prices
 * @return array title, text, ok; plain text
 */
function pg_prices_with_tax_question($on, $example, $marketplaces, $money = null, $feeds = false)
{
    $money = $money ?: function ($amount) {
        return pg_money_text($amount / 100, BASE_CURRENCY_SYMBOL, '', BASE_CURRENCY_CODE);
    };

    $text = array($on
        ? lang('No price is rewritten: the figure you typed becomes what the buyer pays, with the tax in it.')
        : lang('No price is rewritten: the tax is added to the figure you typed again, at the checkout.'));

    if ($feeds) {
        $text[] = $on
            ? lang('Only the prices a supplier feed writes can change: from its next pull on, its price rule puts the tax in them.')
            : lang('Only the prices a supplier feed writes can change: from its next pull on, its price rule puts no tax in them.');
    }

    if ($example !== null) {
        $text[] = lang(array(
            'string' => '{var:1} at {var:2}: the buyer pays {var:3}, until now {var:4}.',
            'vars' => array(
                $example['name'],
                $money($example['price']),
                $money($on ? $example['price'] : $example['added']),
                $money($on ? $example['added'] : $example['price']),
            ),
        ));
    } else {
        $text[] = $on
            ? lang('A price of 100 that was 100 plus tax is then 100 with the tax in it.')
            : lang('A price of 100 that held its tax is then 100 plus tax.');
    }

    if ($marketplaces) {
        $text[] = lang('The marketplaces are sent their prices again.');
    }

    $text[] = lang('Placed orders and running subscriptions keep their rule; an open cart follows, and its buyer is told that the total changed.');
    $text[] = lang('It takes effect when you save.');

    return array(
        'title' => $on ? lang('Turn on "Prices include tax"?') : lang('Turn off "Prices include tax"?'),
        'text' => implode(' ', $text),
        'ok' => $on ? lang('Turn on') : lang('Turn off'),
    );
}

/**
 * Whether a supplier feed's saved price rule writes the selling prices of the
 * shop: a feed that is on, or paused and going on once it is let. Not while
 * the shop charges no tax: the rule then puts none in either way.
 *
 * @return bool
 */
function pg_prices_with_tax_feeds_read()
{
    if (!pg_tax_switched_on() || !pg_schema_has('supplier_feeds')) {
        return false;
    }

    foreach ((array) db_items("SELECT rules FROM supplier_feeds WHERE status <> 0") as $feed) {
        $rules = json_decode((string) $feed['rules'], true);

        if (is_array($rules) && isset($rules['margin'])) {
            return true;
        }
    }

    return false;
}

/**
 * The switch's row under Tax, with the value it was drawn with beside it.
 *
 * @return string HTML
 */
function pg_prices_with_tax_row()
{
    $on = pg_prices_include_tax();
    $question = pg_prices_with_tax_question(!$on, pg_prices_with_tax_example_read(),
        pg_schema_has('marketplace_accounts', 'push_price') && ((int) db_value("SELECT COUNT(*) FROM marketplace_accounts WHERE push_price = 1 AND status <> 'paused'") > 0),
        null,
        pg_prices_with_tax_feeds_read());

    return pg_commerce_settings_switch(
        'ecommerce_prices_include_tax',
        $on,
        lang('Prices include tax'),
        lang('On, the price you type is what the buyer pays and the tax is worked out of it; off, the tax is added to it at the checkout.'),
        ' data-pg-commerce-asks="' . h($question['text']) . '" data-pg-commerce-asks-title="' . h($question['title']) . '" data-pg-commerce-asks-ok="' . h($question['ok']) . '"',
        '
                        <input type="hidden" name="ecommerce_prices_include_tax_was" value="' . ($on ? '1' : '0') . '"/>'
    );
}

/**
 * What a save writes: nothing unless the switch was turned on the screen that
 * is saved, so a pane opened before somebody else turned it does not turn it
 * back unasked. Pure.
 *
 * @param mixed $was    the value the screen was drawn with, '1' or '0'; anything else: not drawn
 * @param bool  $posted the switch as posted
 * @param bool  $stored the setting now
 * @return bool|null the new value, null to leave it
 */
function pg_prices_with_tax_turned($was, $posted, $stored)
{
    if (!in_array($was, array('0', '1'), true) || (($was === '1') === (bool) $posted) || ((bool) $posted === (bool) $stored)) {
        return null;
    }

    return (bool) $posted;
}

/**
 * Writes the switch as saved from the Commerce settings, with its own line in
 * the Site Log.
 *
 * @param mixed  $was    ecommerce_prices_include_tax_was as posted
 * @param mixed  $posted ecommerce_prices_include_tax as posted
 * @param string $user   who saved
 * @return bool false when it could not be written
 */
function pg_prices_with_tax_save($was, $posted, $user)
{
    $turned = pg_prices_with_tax_turned($was, (string) $posted === '1', pg_prices_include_tax());

    if ($turned === null) {
        return true;
    }

    if (!pg_config_text_save('ecommerce_prices_include_tax', $turned ? '1' : '')) {
        return false;
    }

    log_activity($turned
        ? lang('"Prices include tax" was turned on: a price is what the buyer pays, its tax in it.')
        : lang('"Prices include tax" was turned off: the tax is added to a price at the checkout.'), $user);

    return true;
}
