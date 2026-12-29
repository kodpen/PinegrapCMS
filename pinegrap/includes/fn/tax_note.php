<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Tax included" beside a price of the shop window, where the shop's prices
 * hold their tax (the setting, tax_inside.php):
 *
 *   pg_tax_note_html()        the note of one product's price
 *   pg_tax_note_range_html()  the note of a group's price range
 *   pg_tax_note_cart_html()   the note of a cart line's unit price
 *   pg_typed_price_label()    a panel label of a price somebody types
 *   pg_product_price_tax_rate()  the rate a product's price holds
 *
 * A product that holds no tax (not taxable, a rate or class of 0, a donation,
 * a shop with no rate of its own) gets no note: the words would name a tax
 * nobody takes. The rate asked is the shop's own, the one a buyer who pays no
 * tax gets taken off.
 *
 * With the setting off nothing here writes a word, and one read of the
 * setting is all a page costs.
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
 * The rate of the tax a product's price holds where the shop's prices hold
 * their tax, 0 for a product that holds none: not taxable, a rate or class of
 * 0, a donation, a shop in no tax zone. Pure.
 *
 * @param array $own     pg_shop_own_tax_state()
 * @param array $product taxable, tax_rate, selection_type, and tax_class where the column exists
 * @return float percent
 */
function pg_product_price_tax_rate($own, $product)
{
    if (($own['zone_rate'] === false) || (($product['selection_type'] ?? '') === 'donation')) {
        return 0.0;
    }

    $rate = pg_shop_own_product_rate($own, $product['tax_rate'] ?? null, (string) ($product['tax_class'] ?? 'standard'));

    return pg_order_line_tax_rate(true, !empty($product['taxable']), $rate, $own['zone_rate']);
}

/**
 * Whether a product's typed price holds a tax. Pure.
 *
 * @param bool  $include whether the shop's prices hold their tax
 * @param bool  $tax_on  pg_tax_switched_on()
 * @param array $own     pg_shop_own_tax_state()
 * @param array $product taxable, tax_rate, selection_type, and tax_class where the column exists
 * @return bool
 */
function pg_product_price_holds_tax($include, $tax_on, $own, $product)
{
    return $include && $tax_on && (pg_product_price_tax_rate($own, $product) > 0);
}

/**
 * Whether the shop states its prices with the tax inside, read once a request:
 * for what a page or an answer says of a price, never for pricing a cart.
 *
 * @return bool
 */
function pg_tax_note_setting()
{
    static $include = null;

    if ($include === null) {
        $include = pg_prices_include_tax();
    }

    return $include;
}

/**
 * Which of some products' prices hold a tax. Products asked for before are
 * not read again, so a list asks for all of its products first
 * (pg_market_prices_read()) and each price then costs no query.
 *
 * @param array $ids product ids
 * @return array id => bool, for the ids given
 */
function pg_tax_note_products($ids)
{
    static $known = array();

    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    $missing = array_diff($ids, array_keys($known));

    if ($missing) {
        $known += array_fill_keys($missing, false);
        $own = pg_shop_own_tax_state();

        foreach ((array) db_items("SELECT id, taxable, tax_rate, selection_type" . pg_shop_tax_class_sql() . "
            FROM products WHERE id IN (" . implode(', ', $missing) . ")") as $product) {
            $known[(int) $product['id']] = pg_product_price_holds_tax(true, pg_tax_switched_on(), $own, $product);
        }
    }

    return array_intersect_key($known, array_flip($ids));
}

/**
 * Reads what a list's notes need, before the list asks price by price.
 * Nothing while the shop's prices hold no tax.
 *
 * @param array $ids product ids
 * @return void
 */
function pg_tax_note_read($ids)
{
    if (pg_tax_note_setting()) {
        pg_tax_note_products($ids);
    }
}

/**
 * Whether one of some products' prices holds a tax the page is to say.
 *
 * @param int|array $ids a product id, or several
 * @return bool
 */
function pg_tax_note_due($ids)
{
    return pg_tax_note_setting() && in_array(true, pg_tax_note_products((array) $ids), true);
}

/**
 * The note itself, after a price on its line: a small text that goes under
 * the price as a whole where the line is short. Its size is its own, so a
 * price set as a heading does not make it one. Pure but for lang().
 *
 * @param bool $due
 * @return string HTML, '' where no note is due
 */
function pg_tax_note_markup($due)
{
    return $due
        ? ' <small class="pg-tax-included" style="display: inline-block; font-size: max(.8125rem, 13px); font-weight: 400; line-height: 1.4; white-space: nowrap">' . h(lang('Tax included')) . '</small>'
        : '';
}

/**
 * The note beside a product's price, or beside one price or range of several
 * products: due when any of them holds a tax.
 *
 * @param int|array $ids a product id, or several
 * @return string HTML, '' for none
 */
function pg_tax_note_html($ids)
{
    return pg_tax_note_markup(pg_tax_note_due($ids));
}

/**
 * The note beside a product group's price.
 *
 * @param array $range get_price_range()
 * @return string HTML, '' for none
 */
function pg_tax_note_range_html($range)
{
    return pg_tax_note_markup(!empty($range['non_donation_products_exist']) && !empty($range['holds_tax']));
}

/**
 * A classic list's price box (<div class="price">…</div>) with the group's
 * price per kilo, litre, metre or piece and its note at its end. An empty box
 * stays empty.
 *
 * @param string $box          HTML
 * @param array  $range        get_price_range()
 * @param string $display_type product_groups.display_type
 * @return string HTML
 */
function pg_tax_note_range_box($box, $range, $display_type = '')
{
    $note = pg_unit_price_range_html($range, $display_type) . pg_tax_note_range_html($range);
    $end = strrpos($box, '</div>');

    return (($note === '') || ($end === false)) ? $box : substr($box, 0, $end) . $note . substr($box, $end);
}

/**
 * The note beside a cart line's unit price: the order's own rule, and none on
 * a line whose buyer pays no tax, which stands at the price without it.
 *
 * @param int $order_id
 * @param int $order_item_id
 * @param int $product_id
 * @return string HTML, '' for none
 */
function pg_tax_note_cart_html($order_id, $order_item_id, $product_id)
{
    static $include = array();

    $order_id = (int) $order_id;

    if (!isset($include[$order_id])) {
        $include[$order_id] = pg_order_include_tax($order_id);
    }

    return pg_tax_note_markup($include[$order_id]
        && !isset(pg_cart_untaxed_lines($order_id)[(int) $order_item_id])
        && in_array(true, pg_tax_note_products(array($product_id)), true));
}

/**
 * The label of a box a price is typed in: it says "with tax" where the shop's
 * prices hold their tax and the shop charges one, else it is as given.
 *
 * @param string $label  as shown while the tax is added
 * @param string $with   the same label, saying the tax
 * @return string plain text
 */
function pg_typed_price_label($label, $with)
{
    return (pg_tax_switched_on() && pg_tax_note_setting()) ? $with : $label;
}
