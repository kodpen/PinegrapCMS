<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sample prices a design template writes on its pages. A template keeps
 * each as one amount a currency, in major units:
 *
 *   'prices' => array('USD' => 80, 'EUR' => 75, 'GBP' => 65, 'TRY' => 2500),
 *
 * and what is shown, sorted on or booked is the amount of the site's base
 * currency, the dollar's for a currency without its own: nothing is
 * converted. A price inside a lang() text would follow the language instead,
 * and a Turkish site selling in dollars would read lira.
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
 * The amount of the site's base currency.
 *
 * @param array $prices currency code => amount in major units, 'USD' always
 * @return int|float as it stands in $prices
 */
function pg_design_template_price(array $prices)
{
    $code = defined('BASE_CURRENCY_CODE') ? strtoupper((string) BASE_CURRENCY_CODE) : 'USD';

    return isset($prices[$code]) ? $prices[$code] : $prices['USD'];
}

/**
 * The amount as the page shows it, plain text with the currency's sign where
 * the language puts it. An amount written as an integer (2500) shows no
 * decimals; one written with them (2.80, 11.00) shows the decimals its
 * currency has.
 *
 * @param array $prices as in pg_design_template_price()
 * @return string
 */
function pg_design_template_price_text(array $prices)
{
    $price = pg_design_template_price($prices);
    $code = defined('BASE_CURRENCY_CODE') ? strtoupper((string) BASE_CURRENCY_CODE) : 'USD';
    $symbol = html_entity_decode(defined('BASE_CURRENCY_SYMBOL') ? (string) BASE_CURRENCY_SYMBOL : '$', ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return pg_money_placed(is_int($price) ? pg_format_number($price, 0) : pg_money_figure($price, $code), $symbol);
}

/**
 * The lowest price of a list: "From $45". The wording of its own is for a
 * language that inflects the amount, as Turkish does; its suffix fits lira
 * amounts that end in a hundred or a thousand.
 *
 * @param array $prices as in pg_design_template_price()
 * @return string
 */
function pg_design_template_price_from(array $prices)
{
    return sprintf(lang(array('string' => 'From %s (a price)', 'if_known' => true)) ?? lang('From %s'), pg_design_template_price_text($prices));
}

/**
 * A widget that draws a price of the template's own shop where a page's text
 * speaks of it: the figure is the product's, so it follows the shop's price,
 * currency, tax and discount. The sentence beside it says no figure and
 * stands without the widget: nothing is drawn when the shop is off or the
 * product is gone.
 *
 * With a SKU it is that product's price, without one the lowest of the group
 * and $row says "from". The widget belongs to no one page, so several may
 * place it.
 *
 * @param string $slug  the widget's name in the editor, as every template widget has
 * @param string $group key of the catalog group in the template
 * @param array  $row   the node drawn for the product, __price_formatted bound in it;
 *                      a line for the reference price is added to it
 * @param string $sku   the one product's
 * @return array a widget of the template
 */
function pg_design_template_price_widget($slug, $group, array $row, $sku = '')
{
    $config = array(
        'regionType'         => 'catalog_listing',
        'product_group_id'   => '{{product_group:' . $group . '}}',
        'group_navigation'   => 'none',
        'items_per_page'     => 1,
        'max_results'        => 1,
        'order_by_field'     => 'price',
        'order_by_direction' => 'ASC',
        // An empty text would say "No products found.".
        'empty_message'      => ' ',
    );

    if ($sku !== '') {
        $config['items_per_page'] = $config['max_results'] = 100;
        $config['order_by_field'] = 'sort_order';
        $row['props']['_bindings']['show_if'] = '__name';
        $row['props']['_bindParams']['show_if'] = array('op' => 'eq', 'value' => $sku);
    }

    // The old or lowest recent price, as beside every price of the shop.
    $part = function ($label, $class, $props, $children = array()) {
        return array('type' => 'semantic', 'props' => array_merge(array('tag' => 'span', 'cssClass' => $class, '_label' => $label), $props), 'children' => $children);
    };
    $row['children'][] = $part(lang('Reference Price'), 'pg-hide-if-empty d-block small fw-normal text-body-secondary', array(), array(
        $part(lang('Label'), 'me-1', array('text' => '', '_bindings' => array('text' => '__reference_label'))),
        $part(lang('Reference Price'), 'text-nowrap', array('text' => '', '_bindings' => array('text' => '__reference_price'))),
    ));

    return array(
        'page'     => '',
        'requires' => 'ecommerce',
        'slug'     => $slug,
        'config'   => $config,
        'tree'     => array('type' => 'root', 'props' => array(), 'children' => array(
            array('type' => 'loop_area', 'props' => array(), 'children' => array($row)),
        )),
    );
}
