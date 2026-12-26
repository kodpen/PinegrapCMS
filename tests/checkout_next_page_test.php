<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the next page of a classic checkout step
 * (includes/fn/checkout_next_page.php): which step follows which, when a set
 * next page counts as missing, the order a missing one is looked for in, and
 * that no step handler redirects to an empty page name (the site's home
 * page).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_checkout_next_page_step_map()
{
	$map = pg_checkout_next_step_map();
	pg_assert_same('shipping_method', $map['shipping_address_and_arrival']['widget'], 'shipping address goes on to shipping method');
	pg_assert_same('shipping method', $map['shipping_address_and_arrival']['page_type'], 'its classic type');
	pg_assert_same('billing_information', $map['shipping_method']['widget'], 'shipping method goes on to billing information');
	pg_assert_same('billing information', $map['shipping_method']['page_type'], 'its classic type');
	pg_assert_same('order_preview', $map['billing_information']['widget'], 'billing information goes on to order preview');
	pg_assert_same('order preview', $map['billing_information']['page_type'], 'its classic type');
	pg_assert_same('shipping address and arrival', $map['shopping_cart_shipping']['page_type'], 'a cart with something to ship goes on to shipping address');
	pg_assert_same('billing information', $map['shopping_cart']['page_type'], 'any other cart goes on to billing information');
	pg_assert_same('order_view', $map['order']['widget'], 'a placed order goes on to its receipt');
	pg_assert_same('order receipt', $map['order']['page_type'], 'its classic type');
	pg_assert_same(6, count($map), 'the cart, the three steps that post a next page and the placed order');
}

function test_checkout_next_page_missing_rule()
{
	pg_assert_true(pg_checkout_next_page_missing(0, false, false), 'not set');
	pg_assert_true(pg_checkout_next_page_missing('', false, false), 'posted empty');
	pg_assert_true(pg_checkout_next_page_missing(-3, true, false), 'a negative id');
	pg_assert_true(pg_checkout_next_page_missing(12, false, false), 'deleted');
	pg_assert_true(pg_checkout_next_page_missing(12, true, true), 'in the Recycle Bin');
	pg_assert_false(pg_checkout_next_page_missing(12, true, false), 'a live page');
}

function test_checkout_next_page_pick_order()
{
	pg_assert_same(12, pg_checkout_next_page_pick(12, false, 30, 40), 'the set page wins while it is live');
	pg_assert_same(30, pg_checkout_next_page_pick(12, true, 30, 40), 'a missing set page: the designed page first');
	pg_assert_same(30, pg_checkout_next_page_pick(0, false, 30, 40), 'none set: the designed page first');
	pg_assert_same(40, pg_checkout_next_page_pick(0, true, 0, 40), 'no designed page: the classic page');
	pg_assert_same(0, pg_checkout_next_page_pick(0, true, 0, 0), 'nothing found');
}

function test_checkout_next_page_handlers_never_redirect_to_an_empty_name()
{
	foreach (array(
		'shipping_address_and_arrival.php' => "pg_checkout_next_page_id('shipping_address_and_arrival'",
		'shipping_method.php'              => "pg_checkout_posted_next_page_id('shipping_method'",
		'billing_information.php'          => "pg_checkout_posted_next_page_id('billing_information'",
	) as $file => $call) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($src, $call) !== false, $file . ' finds a missing next page');
		pg_assert_false(strpos($src, "get_page_name(\$_POST['next_page_id'])") !== false, $file . ' never redirects to the posted id unchecked');
		pg_assert_false(strpos($src, 'next_page.page_name') !== false, $file . ' never joins the next page name unchecked');
		$guard = strpos($src, "if (\$pg_next_page_name === '')");
		$go = strpos($src, "PATH . \$pg_next_page_name");
		pg_assert_true($guard !== false && $go !== false && $guard < $go, $file . ' checks the name before the redirect');
		$back = substr($src, $guard, $go - $guard);
		pg_assert_true(strpos($back, 'pg_checkout_next_page_missing_message()') !== false, $file . ' tells the visitor why');
		pg_assert_true(strpos($back, 'exit();') !== false, $file . ' stops after sending the visitor back');
	}
}

function test_checkout_next_page_widgets_use_it()
{
	foreach (array('widgets_shipping_address.php', 'widgets_shipping_method.php', 'widgets_billing_information.php') as $file) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_true(strpos($src, 'pg_checkout_next_page_id(') !== false, $file . ' finds a missing next page');
		pg_assert_true(strpos($src, 'pg_checkout_next_page_staff_warning(') !== false, $file . ' warns staff');
	}
}
