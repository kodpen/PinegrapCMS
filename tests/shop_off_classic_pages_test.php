<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the classic shop pages and their endpoints while the shop is
 * switched off (Site Settings > Features): the pages draw nothing and the
 * endpoints refuse before they write an order, a line or a session value
 * (includes/fn/shop_switch.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_shop_off_reads_the_switch()
{
	pg_assert_true(pg_shop_off(false), 'switched off');
	pg_assert_false(pg_shop_off(true), 'switched on');
	pg_assert_same(!(defined('ECOMMERCE') && (ECOMMERCE === true)), pg_shop_off(), 'the site\'s own switch');
}

// Every classic shop page returns nothing before it reads its settings,
// writes the session or prints a price.
function test_shop_off_classic_pages_draw_nothing()
{
	$pages = array('get_order_form', 'get_express_order', 'get_shopping_cart', 'get_catalog', 'get_catalog_detail',
		'get_shipping_address_and_arrival', 'get_shipping_method', 'get_billing_information', 'get_order_preview');

	foreach ($pages as $page) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $page . '.php');
		$found = preg_match('/^function ' . $page . '\(\$properties\)\s*\{\s*(?:\/\/[^\n]*\s*)*if \(pg_shop_off\(\)\) \{\s*return \'\';/m', $source);
		pg_assert_same(1, $found, $page . '() does not start with the shop check');
	}
}

// The endpoints refuse as the first thing after init.php.
function test_shop_off_endpoints_refuse_first()
{
	$endpoints = array('order_form', 'shopping_cart', 'cart_action', 'catalog_detail', 'shipping_address_and_arrival',
		'shipping_method', 'billing_information');

	foreach ($endpoints as $endpoint) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $endpoint . '.php');
		$found = preg_match('/^include\(\'init\.php\'\);\s*(?:require_once\([^\n]*\s*)*(?:\/\/[^\n]*\s*)*pg_shop_off_refuse\(\);/m', $source);
		pg_assert_same(1, $found, $endpoint . '.php does not start with the shop check');
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/add_to_cart.php');
	$check = strpos($source, 'if (pg_shop_off()) {');
	pg_assert_true($check !== false, 'add_to_cart() does not check the shop');
	pg_assert_true($check < strpos($source, 'initialize_order()'), 'add_to_cart() checks after the order is opened');
}

// The two checkout endpoints a payment service sends the visitor back to:
// a submit is refused at once, a return only when there is no order to finish.
function test_shop_off_checkout_endpoints_keep_the_payment_return()
{
	foreach (array('express_order', 'order_preview') as $endpoint) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $endpoint . '.php');
		$refuse = strpos($source, "    pg_shop_off_refuse();\n");
		$return = strpos($source, "pg_shop_off_refuse_return('" . $endpoint . "', \$_GET['mode'] ?? '');");

		pg_assert_true($refuse !== false, $endpoint . '.php: a submit is not refused');
		pg_assert_true($refuse < strpos($source, 'validate_token_field();'), $endpoint . '.php: refused after the token');
		pg_assert_true($return !== false, $endpoint . '.php: a return is not checked');
		pg_assert_true($return < strpos($source, "\ninitialize_order();"), $endpoint . '.php: a return is checked after an order is opened');
	}
}

function test_shop_off_return_goes_on_only_with_an_unfinished_order()
{
	pg_assert_true(pg_shop_off_return_goes_on(12, 'incomplete'), 'an order waiting for its payment');
	pg_assert_false(pg_shop_off_return_goes_on(12, 'complete'), 'completed by the service\'s message');
	pg_assert_false(pg_shop_off_return_goes_on(12, ''), 'a deleted order');
	pg_assert_false(pg_shop_off_return_goes_on(0, ''), 'no order in the session');
}
