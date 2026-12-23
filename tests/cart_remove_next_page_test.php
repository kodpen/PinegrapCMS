<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where the cart's Remove link (remove_item_from_cart.php) sends the shopper
 * when a page kept in the session, or the page the link stood on, was
 * deleted or lies in the Recycle Bin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/checkout_cart_order_next_page_test.php');

// Runs $body on checkout_next_site() plus an order preview page (60 in the
// bin, 61 live) and a second cart page in the bin (6).
function cart_remove_run($body, $without = array())
{
	$site = checkout_next_site() + array(
		6  => array('pgbin_6_basket', 'shopping cart', 9),
		60 => array('pgbin_60_preview', 'order preview', 9),
		61 => array('preview', 'order preview', 1),
	);

	foreach ($without as $id) {
		unset($site[$id]);
	}

	return checkout_next_run($site, array(), 'function pg_sw_cart_url() { return "/shop/cart"; }
		function pg_safe_redirect_path($url) { return ($url === "") ? PATH : $url; }
		function kept($cart, $address, $billing, $preview, $express) { return array("shopping_cart_page_id" => $cart, "shipping_address_and_arrival_page_id" => $address, "billing_information_page_id" => $billing, "order_preview_page_id" => $preview, "express_order_page_id" => $express); }
		' . $body);
}

function test_cart_remove_keeps_the_kept_pages_while_they_are_live()
{
	$found = cart_remove_run('echo json_encode(array(
		pg_cart_remove_next_url(kept(5, 11, 20, 61, 0), 8, true, false),
		pg_cart_remove_next_url(kept(5, 11, 20, 61, 31), 0, false, false),
		pg_cart_remove_next_url(kept(5, 11, 20, 61, 0), 0, true, false),
		pg_cart_remove_next_url(kept(5, 11, 20, 61, 0), 0, true, true),
		pg_cart_remove_next_url(kept(5, 11, 20, 61, 0), 0, false, false)));');

	if ($found === null) {
		return;
	}

	pg_assert_same(array('/shop/shipping?ship_to_id=8', '/shop/express', '/shop/billing', '/shop/preview', '/shop/cart'), $found);
}

function test_cart_remove_finds_another_page_for_a_missing_one()
{
	// 10, 30 and 60 are in the bin, 99 was deleted for good.
	$found = cart_remove_run('echo json_encode(array(
		pg_cart_remove_next_url(kept(5, 10, 20, 61, 0), 8, true, false),
		pg_cart_remove_next_url(kept(5, 11, 20, 61, 30), 0, true, false),
		pg_cart_remove_next_url(kept(5, 11, 20, 61, 99), 0, false, false),
		pg_cart_remove_next_url(kept(5, 11, 99, 61, 0), 0, true, false),
		pg_cart_remove_next_url(kept(5, 11, 20, 60, 0), 0, true, true),
		pg_cart_remove_next_url(kept(6, 11, 20, 61, 0), 0, false, false),
		pg_cart_remove_next_url(array(), 0, true, false)));');

	if ($found === null) {
		return;
	}

	pg_assert_same(array('/shop/shipping?ship_to_id=8', '/shop/express', '/shop/cart', '/shop/billing', '/shop/preview', '/shop/cart', '/shop/billing'), $found);
}

function test_cart_remove_on_a_site_without_the_step()
{
	$body = 'echo json_encode(array(
		pg_cart_remove_next_url(kept(5, 10, 20, 60, 0), 8, true, false),
		pg_cart_remove_next_url(kept(5, 10, 20, 60, 0), 0, true, true)));';
	$found = cart_remove_run($body, array(11, 61));

	if ($found === null) {
		return;
	}

	pg_assert_same(array('/shop/express', '/shop/billing'), $found, 'an express order page takes every recipient; no preview: billing');
	pg_assert_same(array('/shop/cart', '/shop/cart'), cart_remove_run($body, array(11, 20, 31, 61)), 'neither: the cart');
}

function test_cart_remove_goes_back_to_the_page_of_the_link()
{
	$found = cart_remove_run('echo json_encode(array(
		pg_cart_remove_back_path("/shop/cart?a=1", "shopping_cart", kept(5, 0, 0, 0, 0)),
		pg_cart_remove_back_path("/shop/basket?a=1", "shopping_cart", kept(6, 0, 0, 0, 0)),
		pg_cart_remove_back_path("/shop/old", "express_order", kept(0, 0, 0, 0, 99)),
		pg_cart_remove_back_path("/shop/my%20receipt/item", "shopping_cart", kept(6, 0, 0, 0, 0)),
		pg_cart_remove_back_path("/shop/", "shopping_cart", kept(6, 0, 0, 0, 0)),
		pg_cart_remove_back_path("/shop/en/other", "shopping_cart", kept(5, 0, 0, 0, 0)),
		pg_cart_remove_back_path("/shop/method?ship_to_id=3", "shipping_method", kept(6, 0, 0, 0, 30)),
		pg_cart_remove_back_path("/shop/pgbin_6_basket", "shopping_cart", kept(6, 0, 0, 0, 0)),
		pg_cart_remove_back_path("", array(), array())));');

	if ($found === null) {
		return;
	}

	pg_assert_same(array('/shop/cart?a=1', '/shop/cart', '/shop/cart', '/shop/my%20receipt/item', '/shop/', '/shop/en/other', '/shop/method?ship_to_id=3', '/shop/cart', '/shop/'), $found);
}

function test_the_remove_link_follows_no_unchecked_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/remove_item_from_cart.php');

	pg_assert_false(strpos($source, 'get_page_name('), 'no stored name is followed');
	pg_assert_contains('pg_cart_remove_next_url(', $source);
	pg_assert_contains('pg_cart_remove_back_path(', $source);
}
