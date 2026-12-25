<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a store that changed its payment provider: a refund or a void of
 * a payment the earlier provider took is refused in words that name the
 * right place, with nothing sent to the new one, and Disconnect on a
 * provider's page of Connections says what still needs its keys.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');

function payment_provider_changed_test_order($transaction_id)
{
	return array('id' => '438', 'transaction_id' => $transaction_id, 'total' => '10000', 'refunded_amount' => '0', 'charged_currency' => '');
}

function payment_provider_changed_test_settings()
{
	return array(
		'secret_key' => 'sk_test_1', 'currency' => 'try', 'capture' => 'automatic', 'locale' => 'tr', 'methods' => array(), 'link' => false,
		'api_key' => 'k', 'base_url' => 'https://127.0.0.1:1', 'protected_currency' => '', 'protected_rate' => 0.0,
	);
}

function test_provider_changed_stripe_refuses_the_earlier_providers_payment()
{
	$asked = 0;
	$http = function () use (&$asked) {
		$asked++;

		return array('status' => 500, 'body' => null, 'error' => '');
	};

	$refund = pg_payment_stripe_refund_with(payment_provider_changed_test_order('12345678'), 1000, payment_provider_changed_test_settings(), $http);
	$cancel = pg_payment_stripe_cancel_with(payment_provider_changed_test_order('12345678'), '12345678', payment_provider_changed_test_settings(), $http);

	foreach (array($refund, $cancel) as $answer) {
		pg_assert_false($answer['success']);
		pg_assert_true(empty($answer['unclear']), 'nothing was sent, so nothing is unclear');
		pg_assert_contains('Payment 12345678 was not taken by Stripe', $answer['error']);
		pg_assert_contains('on that provider\'s own screen', $answer['error']);
		pg_assert_contains('Payment 12345678 was not taken by Stripe', $answer['raw']['message'], 'the site log reads it too');
	}

	pg_assert_same(0, $asked, 'Stripe is not asked');
}

function test_provider_changed_iyzico_refuses_the_earlier_providers_payment()
{
	// base_url answers nobody: an answer that names the payment as another
	// provider's came without a request.
	$refund = pg_payment_iyzico_card_refund_with(payment_provider_changed_test_order('pi_3Abc'), 1000, payment_provider_changed_test_settings());
	$cancel = pg_payment_iyzico_cancel_with(payment_provider_changed_test_order('pi_3Abc'), 'pi_3Abc', payment_provider_changed_test_settings());

	foreach (array($refund, $cancel) as $answer) {
		pg_assert_false($answer['success']);
		pg_assert_contains('Payment pi_3Abc was not taken by iyzico', $answer['error']);
		pg_assert_contains('Payment pi_3Abc was not taken by iyzico', $answer['raw']['message']);
	}
}

function test_provider_changed_iyzico_knows_its_own_ids()
{
	pg_assert_false(pg_payment_iyzico_foreign_payment('12345678'));
	pg_assert_false(pg_payment_iyzico_foreign_payment(' 12345678 '));
	pg_assert_false(pg_payment_iyzico_foreign_payment(''), 'no payment is not another provider\'s');
	pg_assert_true(pg_payment_iyzico_foreign_payment('pi_3Abc'));
	pg_assert_true(pg_payment_iyzico_foreign_payment('ch_1Old'));
	pg_assert_true(pg_payment_iyzico_foreign_payment('V19A2B3C4D5E'));
}

function test_provider_changed_disconnect_says_what_still_needs_the_keys()
{
	pg_assert_same('', pg_connections_disconnect_leftovers(0, false));

	$both = pg_connections_disconnect_leftovers(12, true);
	pg_assert_contains('Running subscriptions charged through it: 12.', $both);
	pg_assert_contains('can no longer be refunded from here', $both);

	pg_assert_false(strpos(pg_connections_disconnect_leftovers(0, true), 'subscriptions'), 'none runs, none is named');
}

function test_provider_changed_both_pages_name_the_subscriptions_left()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/connections.php');

	pg_assert_same(2, substr_count($source, '. h(pg_connections_disconnect_leftovers($running, '), 'both Disconnect buttons say it');
	pg_assert_same(2, substr_count($source, '. connections_subscriptions_use_row($running, $connected);'), 'both pages list them');
}
