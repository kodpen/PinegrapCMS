<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an affiliate's own order (includes/fn/order_completion.php,
 * includes/fn/referral.php): the buyer who is the affiliate by account,
 * contact or folded e-mail earns no commission, another customer still does,
 * and both order paths and the renewal pass the buyer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An approved affiliate as pg_order_affiliate_row() returns it.
function affiliate_own_order_test_row($changes = array())
{
	return array_merge(array(
		'contact_id'                => 41,
		'email_address'             => 'Ayse.Kaya+shop@gmail.com',
		'affiliate_commission_rate' => '12.50',
		'user_id'                   => 7,
		'user_email'                => 'ayse@example.com',
	), $changes);
}

function test_affiliate_own_order_same_account()
{
	pg_assert_same(null, pg_order_affiliate_rate_of(affiliate_own_order_test_row(), array('user_id' => 7, 'contact_id' => 99, 'email' => 'other@example.com')), 'same account');
}

function test_affiliate_own_order_same_contact()
{
	pg_assert_same(null, pg_order_affiliate_rate_of(affiliate_own_order_test_row(), array('user_id' => 0, 'contact_id' => 41, 'email' => 'other@example.com')), 'same contact, guest');
}

function test_affiliate_own_order_same_email_folded()
{
	$row = affiliate_own_order_test_row();

	pg_assert_same(null, pg_order_affiliate_rate_of($row, array('user_id' => 0, 'contact_id' => 0, 'email' => ' AYSE@Example.com ')), 'account e-mail, other case');
	pg_assert_same(null, pg_order_affiliate_rate_of($row, array('user_id' => 0, 'contact_id' => 0, 'email' => 'aysekaya@googlemail.com')), 'contact e-mail, Gmail dots and +tag');
	pg_assert_same(null, pg_order_affiliate_rate_of($row, array('user_id' => 0, 'contact_id' => 0, 'email' => 'ayse+gift@example.com')), 'account e-mail with a +tag');
}

function test_affiliate_own_order_other_customer_earns()
{
	if (!defined('AFFILIATE_DEFAULT_COMMISSION_RATE')) {
		define('AFFILIATE_DEFAULT_COMMISSION_RATE', 10);
	}

	$buyer = array('user_id' => 9, 'contact_id' => 52, 'email' => 'friend@example.com');

	pg_assert_same('12.50', pg_order_affiliate_rate_of(affiliate_own_order_test_row(), $buyer), 'own rate');
	pg_assert_same(AFFILIATE_DEFAULT_COMMISSION_RATE, pg_order_affiliate_rate_of(affiliate_own_order_test_row(array('affiliate_commission_rate' => '0.00')), $buyer), 'default rate');

	// An affiliate without an account and a buyer without ids match nothing.
	$row = affiliate_own_order_test_row(array('user_id' => 0, 'user_email' => ''));
	pg_assert_same('12.50', pg_order_affiliate_rate_of($row, array('user_id' => 0, 'contact_id' => 0, 'email' => '')), 'no ids, no e-mail');
}

// The referral check reads the same comparison.
function test_affiliate_own_order_shared_with_referral_self()
{
	$owner = array('user_id' => 7, 'contact_id' => 41, 'email' => 'ayse@example.com', 'contact_email' => 'Ayse.Kaya@gmail.com');

	pg_assert_true(pg_referral_is_self(array('email' => 'aysekaya@gmail.com'), $owner), 'folded contact e-mail');
	pg_assert_false(pg_referral_is_self(array('user_id' => 9, 'contact_id' => 52, 'email' => 'friend@example.com'), $owner), 'a friend');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/referral.php');
	$check = substr($source, strpos($source, 'function pg_referral_check('));
	pg_assert_contains('pg_referral_is_self(', substr($check, 0, strpos($check, "return 'self';")), 'the self arm calls the shared function');
}

// Both order paths and the renewal pass the order's buyer.
function test_affiliate_own_order_paths_pass_the_buyer()
{
	$submit = file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$completion = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$renewal = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');

	pg_assert_contains('pg_order_affiliate_rate($affiliate_code, array(', $submit, 'submit_order.php');
	pg_assert_contains("pg_order_affiliate_rate(\$order['affiliate_code'], array(", $completion, 'pg_order_complete_from_payment()');
	pg_assert_contains("pg_subscription_renewal_is_own_order((string) \$profile['affiliate_code'], \$order_id)", $renewal, 'renewal commission');
}
