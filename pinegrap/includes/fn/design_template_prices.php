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
