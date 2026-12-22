<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a visitor who signs in half way: what a session keeps when
 * another account signs in to it (includes/authentication.php), the cart a
 * sign-in binds to the account (connect_user_to_order.php) and prices again
 * (includes/fn/market_cart.php), and whose draft a stepped form shows
 * (includes/fn/custom_form_steps.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// ── Another account in the same session ────────────────────────────────

function _test_half_way_session($user_id)
{
	return array(
		'sessionuserid' => $user_id,
		'sessionusername' => $user_id ? 'ayse' : '',
		'ecommerce' => array(
			'order_id' => 7, 'completed_order_id' => 6, 'recipients' => array('Mum'),
			'special_offer_code' => 'TEN', 'currency_id' => 3, 'market_country' => 'TR',
		),
		'chat' => array('conversation' => 4),
		'software' => array(
			'token' => 'old', 'visitor_id' => 12, 'utm_source' => 'mail', 'device_type' => 'desktop',
			'signin_opened' => 9, 'auth_selector' => '0123456789abcdef01234567', 'auth_user_id' => 9,
			'submitted_form_reference_codes' => array('ABC'), 'added_comments' => array(5), 'ghost' => true,
			'api_new_credentials' => 'secret',
			'liveforms' => array(
				'set_password' => array('k' => 'x'),
				'billing_information' => array('billing_first_name' => 'Ayse'),
			),
		),
	);
}

function test_half_way_other_account_starts_clean()
{
	// A password reset link opened in a browser somebody else is signed in
	// to: the cart, its billing details and the last receipt were shown to
	// the person who signed in.
	$_SESSION = _test_half_way_session(5);
	pg_session_sign_in(9, 'bora');

	pg_assert_same(9, $_SESSION['sessionuserid']);
	pg_assert_same(array('currency_id' => 3, 'market_country' => 'TR'), $_SESSION['ecommerce'], 'no cart, receipt or recipient of the account before');
	pg_assert_true(!isset($_SESSION['chat']), 'nor its chat');

	foreach (array('submitted_form_reference_codes', 'added_comments', 'ghost', 'api_new_credentials') as $key) {
		pg_assert_true(!isset($_SESSION['software'][$key]), 'nor ' . $key);
	}

	pg_assert_same(array('set_password'), array_keys($_SESSION['software']['liveforms']), 'only the sign-in screens keep their form');
	pg_assert_same(12, $_SESSION['software']['visitor_id'], 'the visit goes on');
	pg_assert_same('mail', $_SESSION['software']['utm_source']);
	pg_assert_same(9, $_SESSION['software']['signin_opened'], 'what the sign-in under way left for itself stays');
	pg_assert_same('0123456789abcdef01234567', $_SESSION['software']['auth_selector'], 'the device token just made for the new account too');
	$_SESSION = array();
}

function test_half_way_guest_and_same_account_keep_the_session()
{
	foreach (array(0, 9) as $before) {
		$_SESSION = _test_half_way_session($before);
		pg_session_sign_in(9, 'bora');
		pg_assert_same(7, $_SESSION['ecommerce']['order_id'], 'the cart goes on');
		pg_assert_same(array('Mum'), $_SESSION['ecommerce']['recipients']);
		pg_assert_true(isset($_SESSION['software']['liveforms']['billing_information']), 'and what was typed');
	}
	$_SESSION = array();
}

// ── The guest's cart at the sign-in ────────────────────────────────────

function test_half_way_cart_past_billing_joins_the_account()
{
	// The billing step gives a guest's order a contact. The sign-in then
	// left the order as it was: not in the account's order history, and lost
	// with the session.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');

	pg_assert_true(pg_order_joins_at_sign_in(array('user_id' => '0', 'contact_id' => '0')), 'a cart before the billing step');
	pg_assert_true(pg_order_joins_at_sign_in(array('user_id' => '0', 'contact_id' => '7')), 'a cart past it');
	pg_assert_true(!pg_order_joins_at_sign_in(array('user_id' => '5', 'contact_id' => '7')), 'never an order that has an account');
	pg_assert_true(!pg_order_joins_at_sign_in(null), 'nor one that is gone');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/connect_user_to_order.php'), 'if (!pg_order_joins_at_sign_in($order)) {') !== false, 'every sign-in path asks it');
}
