<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Stripe call refused over the shop's key (401, 403, a key of the
 * other mode): the visitor at the checkout reads the site's own sentence,
 * the log and raw keep Stripe's words for the shop, and an ordinary refusal
 * reads as before. Stripe is a stand-in (the fixtures of
 * payment_stripe_test.php); every key string is made up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/payment_stripe_test.php');

// Stripe's answers about the key: status, error.
function payment_stripe_key_test_refusals()
{
	return array(
		'401'  => array(401, array('type' => 'invalid_request_error', 'message' => 'Invalid API Key provided: sk_test_***456')),
		'401 expired' => array(401, array('type' => 'invalid_request_error', 'code' => 'api_key_expired', 'message' => 'Expired API Key provided: sk_test_***456')),
		'403'  => array(403, array('type' => 'invalid_request_error', 'message' => 'The provided key \'rk_test_***456\' does not have the required permissions for this endpoint.')),
		'test key' => array(400, array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such confirmationtoken: \'ctoken_1Xyz\'; a similar object exists in live mode, but a test mode key was used to make this request.')),
		'live key' => array(400, array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such confirmationtoken: \'ctoken_1Xyz\'; a similar object exists in test mode, but a live mode key was used to make this request.')),
	);
}

// Every checkout call a visitor waits for: name => function (Stripe's answer) that gives the driver's.
function payment_stripe_key_test_callers()
{
	$customer = array(200, array('id' => 'cus_Q1'));
	$save = function ($answers) {
		return pg_payment_answer('save_card', pg_payment_stripe_save_card_with(
			payment_stripe_test_order(array('transaction_id' => '')),
			payment_stripe_test_payment(array('customer_id' => 12)),
			payment_stripe_test_settings(),
			payment_stripe_test_http($answers)));
	};

	return array(
		'payment' => function ($answer) {
			return payment_stripe_test_authorize(array('POST /v1/payment_intents' => $answer));
		},
		'subscription start' => function ($answer) {
			return payment_stripe_test_authorize(array('POST /v1/customers' => $answer), array(), array('recurring' => true));
		},
		'subscription payment' => function ($answer) use ($customer) {
			return payment_stripe_test_authorize(array('POST /v1/customers' => $customer, 'POST /v1/payment_intents' => $answer), array(), array('recurring' => true));
		},
		'BLIK' => function ($answer) {
			return payment_stripe_test_authorize(array('POST /v1/payment_intents' => $answer), array('currency' => 'pln', 'locale' => 'pl', 'methods' => array('blik' => true)), array('blik_code' => '123456'));
		},
		'card saved, customer' => function ($answer) use ($save) {
			return $save(array('POST /v1/customers' => $answer));
		},
		'card saved' => function ($answer) use ($save, $customer) {
			return $save(array('POST /v1/customers' => $customer, 'POST /v1/setup_intents' => $answer));
		},
	);
}

function test_payment_stripe_key_refusal_is_not_read_by_the_visitor()
{
	foreach (payment_stripe_key_test_callers() as $caller => $call) {
		foreach (payment_stripe_key_test_refusals() as $name => $refusal) {
			$answer = $call(array($refusal[0], array('error' => $refusal[1])));
			$where = $caller . ', ' . $name;

			pg_assert_false($answer['success'], $where);
			pg_assert_same(lang('This payment method is not available.'), $answer['error'], $where . ': the site\'s sentence');
			pg_assert_same($refusal[1]['message'], $answer['raw']['message'], $where . ': raw keeps Stripe\'s words');
			pg_assert_same($refusal[1]['code'] ?? '', $answer['raw']['code'], $where . ': and its code');
			pg_assert_same(1, count($answer['log']), $where . ': one line');
			pg_assert_contains(rtrim($refusal[1]['message'], '.'), $answer['log'][0], $where . ': the log too');
		}
	}
}

function test_payment_stripe_other_refusals_read_as_before()
{
	$refusals = array(
		array(402, array('type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'Your card has insufficient funds.'), lang('Your card has insufficient funds.')),
		array(402, array('type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'pickup_card', 'message' => 'Your card cannot be used.'), 'Your card cannot be used.'),
		array(400, array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such confirmationtoken: \'ctoken_1Xyz\''), 'No such confirmationtoken: \'ctoken_1Xyz\''),
	);

	foreach (payment_stripe_key_test_callers() as $caller => $call) {
		foreach ($refusals as $refusal) {
			if (($caller === 'BLIK') && ($refusal[0] === 402)) {
				// BLIK has sentences of its own for a declined payment.
				continue;
			}

			$answer = $call(array($refusal[0], array('error' => $refusal[1])));
			pg_assert_same($refusal[2], $answer['error'], $caller . ': ' . $refusal[1]['message']);
		}
	}

	// Not Stripe's own refusal: a proxy on the way.
	$proxy = payment_stripe_test_authorize(array('POST /v1/payment_intents' => array(403, null)));
	pg_assert_same(lang('The payment was not accepted.'), $proxy['error']);
}

// Read by the staff, in the subscription's history: the cause stays.
function test_payment_stripe_renewal_keeps_the_cause_for_the_staff()
{
	$message = 'Invalid API Key provided: sk_test_***456';
	$answer = payment_stripe_test_renew(array(
		'GET /v1/customers/cus_Q1a/payment_methods' => payment_stripe_test_wallet(array('pm_1Old')),
		'POST /v1/payment_intents'                   => array(401, array('error' => array('type' => 'invalid_request_error', 'message' => $message))),
	));

	pg_assert_same($message, $answer['error']);
	pg_assert_same('refused', $answer['raw']['keys']);
}
