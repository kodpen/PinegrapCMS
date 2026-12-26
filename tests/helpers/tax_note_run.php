<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws prices of the shop window in a shop given as JSON (its setting, its
 * own rate, its products) in a PHP of its own, so its stubs meet no other
 * test's functions: a product, a donation, a group, a cart line and a panel
 * label, with the queries they cost. Prints one JSON object for
 * tests/tax_note_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$shop = json_decode((string) $argv[1], true);
$queries = array('setting' => 0, 'products' => 0);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('DB_CONNECTED', true);
define('ECOMMERCE_TAX', $shop['tax']);
define('BASE_CURRENCY_CODE', $shop['currency']);
define('VISITOR_CURRENCY_CODE', $shop['currency']);
define('VISITOR_CURRENCY_CODE_FOR_OUTPUT', '');
define('VISITOR_CURRENCY_SYMBOL', '');
define('VISITOR_CURRENCY_EXCHANGE_RATE', 1);

$_SESSION = array();

function pg_schema_has($table, $column = null)
{
    return true;
}

function pg_config_text_ahead($names)
{
}

function pg_config_text($name)
{
    return db_value("SELECT value FROM config_text WHERE name = '" . $name . "'");
}

function db_value($sql)
{
    global $shop, $queries;

    if (strpos($sql, 'ecommerce_prices_include_tax') !== false) {
        $queries['setting']++;

        return $shop['include'] ? '1' : '0';
    }

    if (strpos($sql, 'SELECT prices_include_tax FROM orders') !== false) {
        return $shop['cart'];
    }

    return (strpos($sql, 'FROM countries') !== false) ? 'XX' : '';
}

function db_items($sql)
{
    global $shop, $queries;

    if (strpos($sql, 'taxable') === false) {
        return array();
    }

    $queries['products']++;
    preg_match('/IN \(([^)]*)\)/', $sql, $ids);
    $rows = array();

    foreach (array_intersect_key($shop['products'], array_flip(array_map('trim', explode(',', $ids[1])))) as $id => $product) {
        $rows[] = array('id' => $id) + $product + array('taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard', 'selection_type' => 'quantity');
    }

    return $rows;
}

function h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function lang($text)
{
    return is_array($text) ? $text['string'] : $text;
}

function get_currency_amount($amount, $exchange_rate)
{
    return $amount * $exchange_rate;
}

foreach (array('order_currency', 'markets', 'ecommerce', 'market_cart', 'market_prices', 'markets_site', 'tax_eu_rates', 'tax_shop_rate', 'tax_inside', 'cart_tax_inside', 'tax_note') as $module) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

function get_tax_rate_for_address($country, $state)
{
    global $shop;

    return $shop['rate'];
}

$note = function ($html) {
    return strpos($html, 'Tax included') !== false;
};

$ids = array_keys($shop['products']);
pg_market_prices_read($ids);
$out = array('html' => array(), 'plain' => array());

foreach ($ids as $id) {
    $out['html'][$id] = $note(pg_product_price_output($id, 12900, false, '', 'html'));
    $out['plain'][$id] = $note(pg_product_price_output($id, 12900, false, '', 'plain_text'));
}

$range = function ($holds) {
    return array('smallest_price' => 100, 'largest_price' => 200, 'original_price' => 0, 'number_of_products' => 2,
        'non_donation_products_exist' => true, 'discounted_products_exist' => false, 'holds_tax' => $holds, 'market' => null);
};
$group = array('type' => 'product group', 'display_type' => 'browse');
$out['group'] = $note(get_price_info(array('item' => $group + array('price_range' => $range(pg_tax_note_due($ids))), 'discounted_product_prices' => array())));
$out['group none'] = $note(get_price_info(array('item' => $group + array('price_range' => $range(false)), 'discounted_product_prices' => array())));

pg_cart_untaxed_lines(9, array(32 => array('rate' => 19.0, 'typed' => 12900)));
$out['cart line'] = $note(pg_tax_note_cart_html(9, 31, $ids[0]));
$out['cart line of a buyer who pays no tax'] = $note(pg_tax_note_cart_html(9, 32, $ids[0]));
$out['label'] = pg_typed_price_label('Price', 'Price (with tax)');
$out['queries'] = $queries;

echo json_encode($out);
