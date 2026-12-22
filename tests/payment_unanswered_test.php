<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a payment service that does not answer, answers late or answers
 * twice (includes/payments/): a charge whose answer was lost is asked about
 * before the shopper is charged again, the shopper reads that the money may
 * have been taken, and a second payment of one order is told to the staff.
 * No service is reached: the stand-ins of payment_stripe_test.php,
 * payment_paypal_test.php and payment_iyzico_test.php answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/paypal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

/* ---------------------------------------------------------------------------
   Stripe: the shopper pays again after a return whose answer was lost
   --------------------------------------------------------------------------- */

// The order as the redirect to the bank left it: incomplete, with the first
// PaymentIntent.
function payment_silent_test_stripe_again($answers, $amount = 4714, $order = array())
{
	return pg_payment_answer('authorize', pg_payment_stripe_authorize_with(
		payment_stripe_test_order($order + array('status' => 'incomplete', 'transaction_id' => 'pi_1Old', 'total' => '4714')),
		$amount,
		payment_stripe_test_payment(),
		payment_stripe_test_settings(),
		payment_stripe_test_http($answers)));
}

function payment_silent_test_stripe_paths()
{
	return array_map(function ($call) {
		return $call['method'] . ' ' . $call['path'];
	}, payment_stripe_test_calls());
}

function payment_silent_test_stripe_old($changes = array())
{
	return payment_stripe_test_intent($changes + array('id' => 'pi_1Old', 'latest_charge' => array('id' => 'ch_1', 'refunded' => false, 'amount_refunded' => 0)));
}

function test_payment_silent_stripe_paid_order_is_not_charged_again()
{
	foreach (array('succeeded' => 'paid', 'requires_capture' => 'authorized', 'processing' => 'pending') as $status => $expected) {
		$answer = payment_silent_test_stripe_again(array(
			'GET /v1/payment_intents/pi_1Old' => array(200, payment_silent_test_stripe_old(array('status' => $status))),
			'POST /v1/payment_intents'        => array(200, payment_stripe_test_intent()),
		));

		pg_assert_true($answer['success'], $status);
		pg_assert_same($expected, $answer['status'], $status);
		pg_assert_same('pi_1Old', $answer['transaction_id'], $status);
		pg_assert_same(array('GET /v1/payment_intents/pi_1Old'), payment_silent_test_stripe_paths(), $status . ': no second charge');
		pg_assert_contains('pi_1Old', $answer['log'][0], $status);
	}
}

function test_payment_silent_stripe_earlier_payment_that_is_no_payment_of_the_order()
{
	$charge = array('POST /v1/payment_intents' => array(200, payment_stripe_test_intent()));

	$cases = array(
		'given back already' => array(200, payment_silent_test_stripe_old(array('latest_charge' => array('id' => 'ch_1', 'refunded' => true, 'amount_refunded' => 4714)))),
		'another order'      => array(200, payment_silent_test_stripe_old(array('metadata' => array('order_id' => '439')))),
		'declined'           => array(200, payment_silent_test_stripe_old(array('status' => 'requires_payment_method'))),
		'not on this account' => array(404, array('error' => array('code' => 'resource_missing', 'message' => 'No such payment_intent'))),
	);

	foreach ($cases as $label => $old) {
		$answer = payment_silent_test_stripe_again($charge + array('GET /v1/payment_intents/pi_1Old' => $old));

		pg_assert_true($answer['success'], $label);
		pg_assert_same('pi_3Abc', $answer['transaction_id'], $label . ': the new card is charged');
		pg_assert_same(array('GET /v1/payment_intents/pi_1Old', 'POST /v1/payment_intents'), payment_silent_test_stripe_paths(), $label);
	}
}

function test_payment_silent_stripe_earlier_payment_unknown_stops_the_charge()
{
	foreach (array('no answer' => array(), 'server error' => array('GET /v1/payment_intents/pi_1Old' => array(503, null))) as $label => $answers) {
		$answer = payment_silent_test_stripe_again($answers + array('POST /v1/payment_intents' => array(200, payment_stripe_test_intent())));

		pg_assert_false($answer['success'], $label);
		pg_assert_same(lang('The payment service could not be reached.'), $answer['error'], $label);
		pg_assert_same(array('GET /v1/payment_intents/pi_1Old'), payment_silent_test_stripe_paths(), $label);
		pg_assert_same(array('payment_intent' => 'pi_1Old', 'order_id' => '438', 'amount' => 4714), $answer['state'], $label . ': the bank\'s return can still finish it');
	}
}

function test_payment_silent_stripe_open_or_outdated_payment_is_let_go_first()
{
	// The bank's page is still open in another tab: it can no longer be paid.
	$answer = payment_silent_test_stripe_again(array(
		'GET /v1/payment_intents/pi_1Old'         => array(200, payment_silent_test_stripe_old(array('status' => 'requires_action'))),
		'POST /v1/payment_intents/pi_1Old/cancel' => array(200, array('id' => 'pi_1Old', 'status' => 'canceled')),
		'POST /v1/payment_intents'                => array(200, payment_stripe_test_intent()),
	));

	pg_assert_same('pi_3Abc', $answer['transaction_id']);
	pg_assert_same('POST /v1/payment_intents/pi_1Old/cancel', payment_silent_test_stripe_paths()[2]);
	pg_assert_contains('Stripe payment pi_1Old was cancelled.', $answer['log'][0]);

	// Taken for the total before the cart changed: given back, then charged.
	$answer = payment_silent_test_stripe_again(array(
		'GET /v1/payment_intents/pi_1Old' => array(200, payment_silent_test_stripe_old(array('amount' => 4000))),
		'POST /v1/refunds'                => array(200, array('id' => 're_1', 'status' => 'succeeded')),
		'POST /v1/payment_intents'        => array(200, payment_stripe_test_intent()),
	));

	pg_assert_same('pi_3Abc', $answer['transaction_id']);
	pg_assert_contains('Stripe payment pi_1Old was refunded in full (refund re_1).', $answer['log'][0]);
}

function test_payment_silent_stripe_first_payment_asks_nothing_first()
{
	foreach (array(array('transaction_id' => ''), array('status' => 'complete'), array('transaction_id' => '5O190127TN364715T')) as $order) {
		payment_silent_test_stripe_again(array('POST /v1/payment_intents' => array(200, payment_stripe_test_intent())), 4714, $order);
		pg_assert_same(array('POST /v1/payment_intents'), payment_silent_test_stripe_paths());
	}
}

/* ---------------------------------------------------------------------------
   Stripe: the charge itself is not answered
   --------------------------------------------------------------------------- */

// The charge answers what $charges holds, in turn; the last one stays.
function payment_silent_test_stripe_charge($charges, $payment = null, $settings = array())
{
	$GLOBALS['payment_silent_test_keys'] = array();

	$http = function ($secret_key, $method, $path, $params, $idempotency_key) use (&$charges) {
		$GLOBALS['payment_silent_test_keys'][] = $idempotency_key;

		return (count($charges) > 1) ? array_shift($charges) : $charges[0];
	};

	return pg_payment_answer('authorize', pg_payment_stripe_authorize_with(
		payment_stripe_test_order(array('status' => 'incomplete', 'transaction_id' => '')),
		4714,
		($payment === null) ? payment_stripe_test_payment() : $payment,
		payment_stripe_test_settings($settings),
		$http));
}

function test_payment_silent_stripe_lost_charge_is_asked_again_under_its_key()
{
	$lost = array('status' => 0, 'body' => null, 'error' => 'Operation timed out');

	foreach (array('timeout' => $lost, 'server error' => array('status' => 502, 'body' => null, 'error' => '')) as $label => $first) {
		$answer = payment_silent_test_stripe_charge(array($first, array('status' => 200, 'body' => payment_stripe_test_intent(), 'error' => '')));

		pg_assert_true($answer['success'], $label . ': the first charge\'s result is read');
		pg_assert_same('pi_3Abc', $answer['transaction_id'], $label);
		pg_assert_same(2, count($GLOBALS['payment_silent_test_keys']), $label);
		pg_assert_same($GLOBALS['payment_silent_test_keys'][0], $GLOBALS['payment_silent_test_keys'][1], $label . ': one charge at Stripe');
	}
}

function test_payment_silent_stripe_unanswered_charge_does_not_ask_to_pay_again()
{
	$still_running = array('status' => 409, 'body' => array('error' => array('type' => 'idempotency_error', 'code' => 'idempotency_key_in_use', 'message' => 'There is currently another in-progress request')), 'error' => '');
	$lost = array('status' => 0, 'body' => null, 'error' => 'Operation timed out');
	$blik = array('blik_code' => '123456', 'return_url' => 'https://shop.example/pinegrap/express_order.php?mode=stripe_return');

	foreach (array('lost twice' => array(array($lost), null, array()), 'still running' => array(array($lost, $still_running), null, array()), 'BLIK' => array(array($lost), $blik, array('currency' => 'pln', 'methods' => array('blik'), 'method_blik' => true))) as $label => $case) {
		$answer = payment_silent_test_stripe_charge($case[0], $case[1], $case[2]);

		pg_assert_false($answer['success'], $label);
		pg_assert_true($answer['unclear'], $label);
		pg_assert_same(lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'), $answer['error'], $label);
		pg_assert_contains('#438', $answer['log'][0], $label);
		pg_assert_contains('may have been taken', $answer['log'][0], $label . ': the staff are told to look');
	}

	// Nothing left the server: nothing was taken, and nothing is repeated.
	$answer = payment_silent_test_stripe_charge(array(array('status' => 0, 'body' => null, 'error' => 'Could not resolve host', 'unsent' => true)));
	pg_assert_same(lang('The payment service could not be reached.'), $answer['error']);
	pg_assert_false($answer['unclear']);
	pg_assert_same(1, count($GLOBALS['payment_silent_test_keys']));
}
