<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the counter sale's cart stays in the store's base currency:
 * the market sync leaves a local order alone, and the counter marks its
 * cart a local order in base currency before the first line is priced.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An incomplete site cart follows the visitor's market; a counter cart and
// an order that left the cart never do.
function test_local_sale_currency_sync_skips_local_orders()
{
	pg_assert_same(true, pg_market_cart_follows(array('status' => 'incomplete', 'type' => '')), 'a site cart');
	pg_assert_same(true, pg_market_cart_follows(array('status' => 'incomplete')), 'a site without the type column');
	pg_assert_same(false, pg_market_cart_follows(array('status' => 'incomplete', 'type' => 'local')), 'a counter cart');
	pg_assert_same(false, pg_market_cart_follows(array('status' => 'complete', 'type' => '')), 'a placed order');
	pg_assert_same(false, pg_market_cart_follows(null), 'no order');
}

// The counter's writer marks a new cart before add_order_item() prices its
// first line, so the sync inside it already reads a local order.
function test_local_sale_currency_cart_marked_before_pricing()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/local_sale.php');
	$marked = strpos($source, 'local_sale_mark_cart(');
	$priced = strpos($source, "return add_order_item(\$product['id'], \$quantity, (int) \$product['price'], 'myself', '');");

	pg_assert_true(($marked !== false) && ($priced !== false) && ($marked < $priced), 'the cart is marked before its line is priced');
	pg_assert_contains("currency_code = '\" . escape(BASE_CURRENCY_CODE) . \"'", $source, 'the counter cart is in base currency');
	pg_assert_contains('if (!pg_market_cart_follows($row))', file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/market_cart.php'), 'the sync asks first');
}
