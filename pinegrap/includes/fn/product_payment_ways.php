<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The payment methods the checkout would offer a visitor who buys a product
 * now, for the product page's Checkout Options table. The answer is the
 * checkout's own (pg_payment_checkout_methods(), pg_offline_payment_offered()),
 * asked before there is an order to ask about. Loaded by its callers.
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
 * How long the kept list of pages answers, in seconds, for what changes it
 * without raising the content generation: the settings row a checkout page
 * gets at its first view.
 */
define('PG_OFFLINE_ALWAYS_PAGES_TTL', 600);

/**
 * The payment methods the visitor's order would be offered with this product
 * in it. The cart counts too: a subscription in it takes the redirect methods
 * away from the whole order.
 *
 * @param array $product id, recurring, price, selection_type; empty when the
 *                       page names no product
 * @return array checkout methods (pg_payment_method_values()), then
 *               'On Account' and 'Cash on Delivery', an offline payment of
 *               goods handed over while its texted code is on
 */
function pg_product_payment_ways($product)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_on_account.php');

    $order_id = (isset($_SESSION['ecommerce']['order_id']) && is_scalar($_SESSION['ecommerce']['order_id'])) ? (int) $_SESSION['ecommerce']['order_id'] : 0;
    $recurring = pg_product_line_recurring($product) || pg_payment_order_recurring($order_id);

    $methods = pg_payment_checkout_methods(array(
        'card_brands' => true,
        'recurring' => $recurring,
        'offline_allowed' => pg_offline_payment_would_offer($order_id),
        'order' => array('charged_currency' => pg_product_order_currency()),
    ));

    if (pg_checkout_on_account_choice(pg_erp_open_account_option(), $recurring, null) !== null) {
        $methods[] = 'On Account';
    }

    if (in_array('Offline Payment', $methods, true) && pg_sms_code_on('cod') && pg_product_hands_over((int) ($product['id'] ?? 0), $order_id)) {
        $methods[] = 'Cash on Delivery';
    }

    return $methods;
}

/**
 * Whether the product's line would be charged again later, as
 * pg_payment_order_recurring() asks it of an order: a recurring product with
 * a price. A donation's price is typed by the visitor. Pure.
 *
 * @param array $product recurring, price, selection_type
 * @return bool
 */
function pg_product_line_recurring($product)
{
    return !empty($product['recurring'])
        && (((int) ($product['price'] ?? 0) > 0) || ((string) ($product['selection_type'] ?? '') === 'donation'));
}

/**
 * The currency the visitor's cart is charged in, as pg_market_cart_point()
 * writes it on the order; '' for the base one.
 *
 * @return string
 */
function pg_product_order_currency()
{
    if (!defined('VISITOR_MARKET_ID') || ((int) VISITOR_MARKET_ID < 1) || !pg_market_cart_ready()) {
        return '';
    }

    $place = pg_market_cart_place();
    $target = pg_market_cart_target($place['market_id'], $place['code'], $place['exchange_rate'], defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');

    return $target['currency'];
}

/**
 * Whether the visitor's order would hand goods over (pg_order_hands_over()):
 * this product does, or a line of the cart.
 *
 * @param int $product_id
 * @param int $order_id
 * @return bool
 */
function pg_product_hands_over($product_id, $order_id)
{
    $goods = pg_return_counter_goods_sql(!defined('ECOMMERCE_SHIPPING') || (ECOMMERCE_SHIPPING == true), 'products');

    return (((int) $product_id > 0) && ((int) db_value("SELECT COUNT(*) FROM products WHERE id = '" . (int) $product_id . "' AND " . $goods) > 0))
        || pg_order_hands_over($order_id);
}

/**
 * Whether the visitor's order would be offered offline payment, before its
 * checkout is opened: pg_offline_payment_offered() with the cart's own
 * permission, else with a checkout page the visitor may open that offers it
 * on every order. The cart and the pages are read only when they decide.
 *
 * @param int $order_id the visitor's cart, 0 for none
 * @return bool
 */
function pg_offline_payment_would_offer($order_id)
{
    if (pg_offline_payment_offered(0, 0)) {
        return true;
    }

    // Offline payments are off: no page and no permission changes that.
    if (!pg_offline_payment_offered(1, 1)) {
        return false;
    }

    if (((int) $order_id > 0) && pg_offline_payment_offered(0, db_value("SELECT offline_payment_allowed FROM orders WHERE id = '" . (int) $order_id . "'"))) {
        return true;
    }

    foreach (pg_offline_payment_always_pages_kept() as $page) {
        // A folder that asks for a sign-in is open to whoever registers.
        if (pg_preview_as_page_view_access($page['page_id'], $page['page_folder'], true)) {
            return pg_offline_payment_offered(1, 0);
        }
    }

    return false;
}

/**
 * pg_offline_payment_always_pages(), kept in data/cache/ under the page
 * cache's generation, which every save of a page, a layout, a component or a
 * setting raises. Reading it draws each page that was a checkout once, too
 * much for every view of a product.
 *
 * @return array rows of page_id, page_folder
 */
function pg_offline_payment_always_pages_kept()
{
    static $pages = null;

    if ($pages !== null) {
        return $pages;
    }

    // Read before the content: a write meanwhile raises the number past the
    // one the answer is kept under.
    $generation = pg_page_cache_generation();
    $file = PG_FUNCTIONS_DIR . '/data/cache/offline-payment-pages.json';
    $raw = is_file($file) ? @file_get_contents($file) : false;
    $entry = is_string($raw) ? json_decode($raw, true) : null;

    if (pg_offline_payment_always_pages_fresh($entry, $generation, VERSION, time())) {
        return $pages = $entry['pages'];
    }

    $pages = array();

    foreach (pg_offline_payment_always_pages() as $page) {
        $pages[] = array('page_id' => (int) $page['page_id'], 'page_folder' => (int) $page['page_folder']);
    }

    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0775, true);
    }

    // The request may hold the lock of the stored page it draws again. One
    // that does not get this lock answers from its own reading.
    $held = pg_page_cache_held_lock();

    if (pg_page_cache_lock($file)) {
        pg_page_cache_write($file, json_encode(array(
            'created' => time(), 'generation' => $generation, 'version' => VERSION, 'pages' => $pages,
        )));
        pg_page_cache_unlock();
        pg_page_cache_held_lock($held);
    }

    return $pages;
}

/**
 * Whether the kept list still answers: whole, of this content generation and
 * version, and not too old. Pure.
 *
 * @param mixed  $entry      created, generation, version, pages
 * @param int    $generation pg_page_cache_generation()
 * @param string $version
 * @param int    $now
 * @return bool
 */
function pg_offline_payment_always_pages_fresh($entry, $generation, $version, $now)
{
    if (!is_array($entry) || !isset($entry['created'], $entry['generation'], $entry['version'], $entry['pages']) || !is_array($entry['pages'])) {
        return false;
    }

    foreach ($entry['pages'] as $page) {
        if (!is_array($page) || !isset($page['page_id'], $page['page_folder'])) {
            return false;
        }
    }

    $age = (int) $now - (int) $entry['created'];

    return ((int) $entry['generation'] === (int) $generation) && ((string) $entry['version'] === (string) $version)
        && ($age > -60) && ($age < PG_OFFLINE_ALWAYS_PAGES_TTL);
}
