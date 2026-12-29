<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the unit prices of a cart given as JSON (the visitor's currency, the
 * currency the order is kept in, its lines and products) in a PHP of its own,
 * so its stubs meet no other test's functions. Prints one JSON object for
 * tests/unit_price_cart_line_test.php.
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

$cart = json_decode((string) $argv[1], true);
$queries = 0;

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('DB_CONNECTED', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('VISITOR_MARKET_ID', $cart['market']);
define('VISITOR_CURRENCY_CODE', $cart['currency']);
define('VISITOR_CURRENCY_CODE_FOR_OUTPUT', '');
define('VISITOR_CURRENCY_SYMBOL', $cart['symbol']);
define('VISITOR_CURRENCY_EXCHANGE_RATE', $cart['rate']);

$_SESSION = array();

function pg_schema_has($table, $column = null)
{
    global $cart;

    return $cart['upgraded'] || (strpos((string) $column, 'content_') !== 0);
}

function db_items($sql)
{
    global $cart, $queries;

    if (strpos($sql, 'content_amount') === false) {
        return array();
    }

    $queries++;
    $rows = array();

    if (strpos($sql, 'order_items') !== false) {
        foreach (array_unique($cart['lines']) as $id) {
            $rows[] = array('id' => $id) + ($cart['products'][$id] ?? array())
                + array('content_amount' => null, 'content_unit' => null, 'gift_card' => null, 'selection_type' => null);
        }

        return $rows;
    }

    preg_match('/IN \(([^)]*)\)/', $sql, $ids);

    foreach (array_intersect_key($cart['products'], array_flip(array_map('trim', explode(',', $ids[1])))) as $id => $product) {
        if (isset($product['content_amount'])) {
            $rows[] = array('id' => $id) + $product + array('gift_card' => 0, 'selection_type' => 'quantity');
        }
    }

    return $rows;
}

function db_value($sql)
{
    return '';
}

function e($text)
{
    return addslashes((string) $text);
}

function h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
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

foreach (array('config_text', 'order_currency', 'markets', 'ecommerce', 'market_cart', 'market_prices', 'markets_site', 'unit_price') as $module) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

if ($cart['kept']) {
    pg_order_display($cart['kept']);
}

$out = array('html' => array(), 'text' => array(), 'tokens' => array());

foreach ($cart['lines'] as $line => $id) {
    $price = $cart['prices'][$line];
    preg_match('/<small class="pg-unit-price"[^>]*>(.*?)<\/small>/', pg_unit_price_cart_html(9, $id, $price), $found);
    $out['html'][$line] = $found[1] ?? '';
    $out['text'][$line] = pg_unit_price_line_text($id, $price);
    $out['tokens'][$line] = pg_unit_price_tokens($id, $price);
}

$out['queries'] = $queries;

echo json_encode($out);
