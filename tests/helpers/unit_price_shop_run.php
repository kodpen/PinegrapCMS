<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws unit prices of the shop window for a visitor given as JSON (market,
 * currency, rate, products, offers, groups) in a PHP of its own, so its stubs
 * meet no other test's functions. Prints one JSON object for
 * tests/unit_price_shop_window_test.php.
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
$queries = 0;

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('DB_CONNECTED', true);
define('ECOMMERCE_TAX', $shop['tax']);
define('BASE_CURRENCY_CODE', $shop['base']);
define('VISITOR_MARKET_ID', $shop['market']);
define('VISITOR_MARKET_ROUNDING', 'none');
define('VISITOR_CURRENCY_CODE', $shop['currency']);
define('VISITOR_CURRENCY_CODE_FOR_OUTPUT', '');
define('VISITOR_CURRENCY_SYMBOL', '$');
define('VISITOR_CURRENCY_EXCHANGE_RATE', $shop['rate']);

$_SESSION = array();

function pg_schema_has($table, $column = null)
{
    global $shop;

    return $shop['upgraded'] || (strpos((string) $column, 'content_') !== 0);
}

function db_value($sql)
{
    global $shop;

    return ($shop['tax'] && (strpos($sql, 'ecommerce_prices_include_tax') !== false)) ? '1' : '';
}

function db_items($sql)
{
    global $shop, $queries;

    if (strpos($sql, 'FROM market_prices') !== false) {
        $rows = array();

        foreach ($shop['fixed'] as $id => $price) {
            $rows[] = array('product_id' => $id, 'price' => $price);
        }

        return $rows;
    }

    if (strpos($sql, 'FROM products') === false) {
        return array();
    }

    $content = strpos($sql, 'content_amount') !== false;
    $queries += $content ? 1 : 0;
    preg_match('/IN \(([^)]*)\)/', $sql, $ids);
    $rows = array();

    foreach (array_intersect_key($shop['products'], array_flip(array_map('trim', explode(',', $ids[1])))) as $id => $product) {
        if ($content && !isset($product['content_amount'])) {
            continue;
        }

        $rows[] = array('id' => $id) + $product + array('taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard',
            'selection_type' => 'quantity', 'gift_card' => 0, 'content_amount' => null, 'content_unit' => '');
    }

    return $rows;
}

function h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function e($text)
{
    return addslashes((string) $text);
}

function lang($text)
{
    if (!is_array($text)) {
        return $text;
    }

    foreach (array_values((array) $text['vars']) as $i => $value) {
        $text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']);
    }

    return $text['string'];
}

function get_currency_amount($amount, $exchange_rate)
{
    return $amount * $exchange_rate;
}

$ecommerce = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

foreach (array('get_discounted_product_prices', 'pg_page_offer_prices', 'pg_erp_member_prices', 'get_tax_rate_for_address') as $name) {
    $ecommerce = str_replace('function ' . $name . '(', 'function pg_test_real_' . $name . '(', $ecommerce);
}

eval('?>' . $ecommerce);

function get_discounted_product_prices($for_member = true)
{
    global $shop;

    return $shop['offers'];
}

function pg_erp_member_prices()
{
    global $shop;

    return $shop['members'];
}

function get_tax_rate_for_address($country, $state)
{
    return 20;
}

foreach (array('config_text', 'order_currency', 'markets', 'market_cart', 'market_prices', 'markets_site', 'tax_eu_rates', 'tax_shop_rate', 'tax_inside', 'cart_tax_inside', 'tax_note', 'unit_price', 'withdrawal_links') as $module) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

pg_market_visitor_offers(true, $shop['market_offers']);

// The text of the unit price line, and whether it stands before the tax line.
$line = function ($html) {
    if (preg_match('/<small class="pg-unit-price"[^>]*>([^<]*)<\/small>/', $html, $found) !== 1) {
        return '';
    }

    $tax = strpos($html, 'pg-tax-included');

    return $found[1] . ((($tax !== false) && ($tax < strpos($html, 'pg-unit-price'))) ? ' after the tax' : '');
};

$ids = array_keys($shop['products']);
pg_market_prices_read($ids);
$out = array('html' => array(), 'plain' => array(), 'groups' => array(), 'cards' => array());

foreach ($shop['products'] as $id => $product) {
    $offer = $shop['offers'][$id] ?? null;
    $out['html'][$id] = $line(pg_product_price_output($id, $product['price'], $offer !== null, ($offer !== null) ? $offer : '', 'html'));
    $out['plain'][$id] = $line(pg_product_price_output($id, $product['price'], $offer !== null, ($offer !== null) ? $offer : '', 'plain_text'));
}

$read = array('groups' => $shop['below'], 'products' => array());

foreach ($shop['groups'] as $group => $members) {
    foreach ($members as $id) {
        $read['products'][$group][] = array('id' => $id, 'price' => $shop['products'][$id]['price']);
    }
}

foreach (array_keys($shop['groups'] + $shop['below']) as $group) {
    $range = get_price_range($group, $shop['offers'], $read);

    foreach (array('select', 'browse') as $type) {
        $out['groups'][$group][$type] = $line(get_price_info(array('item' => array('type' => 'product group', 'display_type' => $type, 'price_range' => $range), 'discounted_product_prices' => $shop['offers'])));
    }

    $out['groups'][$group]['box'] = $line(pg_tax_note_range_box('<div class="price">1</div>', pg_price_range_shown($range), 'select'));
}

$js = pg_market_js_products(array_map(function ($id) use ($shop) {
    return array('id' => $id, 'price' => $shop['products'][$id]['price']);
}, $ids), $shop['offers']);
$out['js'] = array();

foreach ($js['products'] as $product) {
    $out['js'][$product['id']] = $line($product['unit_price_note'] ?? '');
}

$out['queries'] = $queries;

echo json_encode($out);
