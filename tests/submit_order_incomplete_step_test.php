<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where an order that is missing its shipping or billing information sends
 * the shopper from the order preview, when the page kept in the session was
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

// Submits the order preview on checkout_next_site() without the pages in
// $without. $recipient: the incomplete recipient, 0 for incomplete billing.
// $mode: the payment return, '' for the page's own Purchase button.
// Answers the address and the forms that carry the error.
function submit_order_step($recipient, $shipping_id, $billing_id, $without = array(), $mode = null)
{
	$site = checkout_next_site() + array(60 => array('preview', 'order preview', 1));

	foreach ($without as $id) {
		unset($site[$id]);
	}

	return checkout_next_run($site, array(), '
		$GLOBALS["marked"] = array();
		class liveform {
			private $name;
			public function __construct($name) { $this->name = $name; }
			public function mark_error($field, $message) { $GLOBALS["marked"][] = $this->name; }
			public function assign_field_value($field, $value) {}
		}
		function db($sql) { return (strpos($sql, "FROM ship_tos") !== false) ? ' . (int) $recipient . ' : 0; }
		function go($url) { echo json_encode(array($url, $GLOBALS["marked"])); exit; }
		function log_activity($message) {}
		function pg_log_lang($text) { return $text["string"]; }
		function check_banned_ip_addresses($action) {}
		function pg_payment_posted_secret($name) { return ""; }
		function pg_payment_is_return_mode($mode) { return $mode !== ""; }
		function pg_payment_return_method($mode) { return ""; }
		function pg_payment_return_gate($type_value, $mode) {}
		function pg_order_checkout_page_id($page_id) { return 0; }
		function pg_page_off_site_folder_ids() { return array(9); }
		function pg_page_tree_json($page_id) { return ""; }
		function pg_sw_tree_shared_ids($tree) { return array(); }
		function pg_seo_rendering($on = null) { return false; }
		function db_item($sql) { return null; }
		function pg_ship_to_active_sql() { return ""; }
		function pg_sw_cart_url() { return "/shop/cart"; }
		$_GET["mode"] = "' . (($mode !== null) ? $mode : ($recipient ? '' : 'iyzipay_threeds_return')) . '";
		$_SESSION = array("ecommerce" => array("order_id" => 7, "shopping_cart_page_id" => 5,
			"shipping_address_and_arrival_page_id" => ' . (int) $shipping_id . ', "billing_information_page_id" => ' . (int) $billing_id . '));
		require PG_FUNCTIONS_DIR . "/submit_order.php";
		submit_order("order preview");');
}

function test_incomplete_order_goes_to_a_live_step()
{
	$live = submit_order_step(8, 11, 20);

	if ($live === null) {
		return;
	}

	pg_assert_same(array('/shop/shipping?ship_to_id=8', array('shipping_address_and_arrival')), $live, 'the kept shipping page');
	pg_assert_same(array('/shop/billing', array('billing_information')), submit_order_step(0, 11, 20), 'the kept billing page');

	// 10 is in the bin, 99 was deleted for good.
	foreach (array(10, 99) as $gone) {
		pg_assert_same($live, submit_order_step(8, $gone, 20), 'another shipping page for ' . $gone);
		pg_assert_same(array('/shop/billing', array('billing_information')), submit_order_step(0, 11, $gone), 'another billing page for ' . $gone);
	}
}

function test_incomplete_order_without_a_page_of_the_step()
{
	$express = submit_order_step(8, 10, 99, array(11, 20));

	if ($express === null) {
		return;
	}

	// An express order page takes every recipient itself.
	pg_assert_same(array('/shop/express', array('express_order')), $express, 'shipping: the express order page');
	pg_assert_same(array('/shop/express', array('express_order')), submit_order_step(0, 10, 99, array(11, 20)), 'billing: the express order page');
	pg_assert_same(array('/shop/cart', array('shopping_cart')), submit_order_step(8, 10, 99, array(11, 20, 31)), 'neither: the cart');
}

// A saved cart opened again through its link has no billing details; the order
// preview page opened from a bookmark must not place it without them.
function test_purchase_without_billing_details_goes_to_the_billing_step()
{
	$answer = submit_order_step(0, 11, 20, array(), '');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('/shop/billing', array('billing_information')), $answer, 'the billing page');
	pg_assert_same(array('/shop/shipping?ship_to_id=8', array('shipping_address_and_arrival')), submit_order_step(8, 11, 20, array(), ''), 'the shipping goes first');
	pg_assert_same(array('/shop/express', array('express_order')), submit_order_step(0, 11, 20, array(20), ''), 'an express order page takes them too');

	// Past the check the submit goes on to the signed-in customer.
	$on = submit_order_step(0, 11, 20, array(20, 31), '');
	pg_assert_contains('USER_LOGGED_IN', (string) ($on['error'] ?? ''), 'a site without such a page sells as before');
}

// The way back from a payment is asked the same question as the way out: the
// payment was started without billing details, so its return is not refused
// for them.
function test_payment_return_without_a_page_for_billing_details_goes_on()
{
	$out = submit_order_step(0, 11, 20, array(20, 31), '');

	if ($out === null) {
		return;
	}

	foreach (array('iyzipay_threedsecure_return', 'pay_with_iyzico_return', 'stripe_return', 'paypal_return', 'paypal_express_checkout_return') as $mode) {
		$back = submit_order_step(0, 11, 20, array(20, 31), $mode);
		pg_assert_contains('USER_LOGGED_IN', (string) ($back['error'] ?? ''), $mode . ': goes on past the check');

		pg_assert_same(array('/shop/billing', array('billing_information')), submit_order_step(0, 11, 20, array(), $mode), $mode . ': a billing page is still asked for');
		pg_assert_same(array('/shop/express', array('express_order')), submit_order_step(0, 11, 20, array(20), $mode), $mode . ': an express order page is still asked for');
		pg_assert_same(array('/shop/cart', array('shopping_cart')), submit_order_step(8, 10, 99, array(11, 20, 31), $mode), $mode . ': the shipping is still asked for');
	}
}

// The cart's or the shipping method's next page may be the order preview
// itself: the session then keeps that page as the billing step's.
function test_order_preview_kept_as_the_billing_step_takes_no_billing_details()
{
	foreach (array(60 => 'the order preview', 50 => 'a page without the form') as $kept => $name) {
		$on = submit_order_step(0, 11, $kept, array(20, 31), '');

		if ($on === null) {
			return;
		}

		pg_assert_contains('USER_LOGGED_IN', (string) ($on['error'] ?? ''), $name . ', no billing page: the order goes on');

		$back = submit_order_step(0, 11, $kept, array(20, 31), 'stripe_return');
		pg_assert_contains('USER_LOGGED_IN', (string) ($back['error'] ?? ''), $name . ', no billing page: so does its payment');

		pg_assert_same(array('/shop/billing', array('billing_information')), submit_order_step(0, 11, $kept, array(), ''), $name . ': the site\'s billing page asks');
		pg_assert_same(array('/shop/express', array('express_order')), submit_order_step(0, 11, $kept, array(20), ''), $name . ': else its express order page');
	}
}
