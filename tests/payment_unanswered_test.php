<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a payment service that does not answer, answers late or answers
 * twice (includes/payments/): a charge whose answer was lost is asked about
 * before the shopper is charged again, the shopper reads that the money may
 * have been taken, and a second payment of one order is told to the staff.
 * No service is reached: the stand-ins of payment_stripe_test.php and
 * payment_paypal_test.php answer.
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

	foreach (array('lost twice' => array(array($lost), null, array()), 'still running' => array(array($lost, $still_running), null, array()), 'BLIK' => array(array($lost), $blik, array('currency' => 'pln', 'methods' => array('blik' => true)))) as $label => $case) {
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

/* ---------------------------------------------------------------------------
   Stripe: a refund whose answer does not say whether it was made
   --------------------------------------------------------------------------- */

function test_payment_silent_stripe_refund_without_a_clear_answer_is_unclear()
{
	$cases = array(
		'server error'  => array(array(502, null), true),
		'no status'     => array(array(200, array('id' => 're_1')), true),
		'still running' => array(array(409, array('error' => array('code' => 'idempotency_key_in_use', 'message' => 'in progress'))), true),
		// Made, and waiting for the customer's bank details.
		'waits for the customer' => array(array(200, array('id' => 're_1', 'status' => 'requires_action')), true),
		'succeeded, no id' => array(array(200, array('status' => 'succeeded')), true),
		'pending, no id' => array(array(200, array('status' => 'pending')), true),
		'a page of a proxy' => array(array(403, null), true),
		'JSON not Stripe\'s' => array(array(404, array('message' => 'no route')), true),
		'canceled'      => array(array(200, array('id' => 're_1', 'status' => 'canceled')), false),
		'refused'       => array(array(400, array('error' => array('code' => 'charge_already_refunded', 'message' => 'Charge has already been refunded.'))), false),
		'failed'        => array(array(200, array('id' => 're_1', 'status' => 'failed')), false),
	);

	foreach ($cases as $label => $case) {
		$answer = pg_payment_answer('refund', pg_payment_stripe_refund_with(payment_stripe_test_order(), 1250, payment_stripe_test_settings(), payment_stripe_test_http(array('POST /v1/refunds' => $case[0]))));

		pg_assert_false($answer['success'], $label);
		pg_assert_same($case[1], $answer['unclear'], $label);
	}
}

/* ---------------------------------------------------------------------------
   PayPal: the shopper pays again after a capture whose answer was lost
   --------------------------------------------------------------------------- */

function payment_silent_test_paypal_again($answers, $amount = 12345, $order = array())
{
	return pg_payment_answer('authorize', pg_payment_paypal_authorize_with(
		payment_paypal_test_order($order + array('status' => 'incomplete', 'transaction_id' => '5O190127TN364715T', 'total' => '12345')),
		$amount,
		array('return_url' => 'https://shop.example/pinegrap/express_order.php?mode=paypal_return&page_id=1023'),
		payment_paypal_test_settings(),
		payment_paypal_test_http($answers + array('POST /v2/checkout/orders' => array(200, payment_paypal_test_fixture('order_created'))))));
}

function test_payment_silent_paypal_captured_order_is_not_paid_again()
{
	$answer = payment_silent_test_paypal_again(array('GET /v2/checkout/orders/5O190127TN364715T' => array(200, payment_paypal_test_fixture('order_captured'))));

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same('paid', $answer['status'], 'no second PayPal order to approve');
	pg_assert_same('3C679366HH908993F', $answer['transaction_id'], 'the capture that was made');
	pg_assert_same(array('POST /v1/oauth2/token', 'GET /v2/checkout/orders/5O190127TN364715T'), payment_paypal_test_paths());
	pg_assert_contains('3C679366HH908993F', $answer['log'][0]);
}

function test_payment_silent_paypal_capture_for_another_total_is_given_back()
{
	$answer = payment_silent_test_paypal_again(array(
		'GET /v2/checkout/orders/5O190127TN364715T'             => array(200, payment_paypal_test_fixture('order_captured')),
		'POST /v2/payments/captures/3C679366HH908993F/refund' => array(201, payment_paypal_test_fixture('refund_completed')),
	), 15000);

	pg_assert_false($answer['success']);
	pg_assert_contains('The payment was cancelled.', $answer['error']);
	pg_assert_same(3, count(payment_paypal_test_calls()), 'nothing new is started in the same step');
}

function test_payment_silent_paypal_goes_on_when_nothing_was_taken()
{
	$refunded = payment_paypal_test_fixture('order_captured');
	$refunded['purchase_units'][0]['payments']['captures'][0]['status'] = 'REFUNDED';

	$cases = array(
		'approved, never captured' => array(200, payment_paypal_test_fixture('order_approved')),
		'given back already'       => array(200, $refunded),
		'another order'            => array(200, payment_paypal_test_fixture('order_captured', array('purchase_units' => array(array('custom_id' => '439'))))),
		'expired at PayPal'        => array(404, array('name' => 'RESOURCE_NOT_FOUND')),
	);

	foreach ($cases as $label => $old) {
		$answer = payment_silent_test_paypal_again(array('GET /v2/checkout/orders/5O190127TN364715T' => $old));
		pg_assert_same('redirect', $answer['status'], $label);
	}

	foreach (array(array('status' => 'complete'), array('transaction_id' => ''), array('transaction_id' => 'pi_1Old')) as $order) {
		payment_silent_test_paypal_again(array(), 12345, $order);
		pg_assert_same(array('POST /v1/oauth2/token', 'POST /v2/checkout/orders'), payment_paypal_test_paths());
	}
}

function test_payment_silent_paypal_unknown_capture_starts_no_second_payment()
{
	foreach (array('no answer' => array(), 'server error' => array('GET /v2/checkout/orders/5O190127TN364715T' => array(503, null))) as $label => $answers) {
		$answer = payment_silent_test_paypal_again($answers);

		pg_assert_false($answer['success'], $label);
		pg_assert_same(lang('The payment service could not be reached.'), $answer['error'], $label);
		pg_assert_same(payment_paypal_test_state(), $answer['state'], $label . ': the return can still finish it');
		pg_assert_same(2, count(payment_paypal_test_calls()), $label);
	}
}

/* ---------------------------------------------------------------------------
   The callback: a second payment of one order
   --------------------------------------------------------------------------- */

function payment_silent_test_stripe_message($type = 'payment_intent.succeeded', $changes = array())
{
	return payment_stripe_webhook_test_notify(payment_stripe_webhook_test_event($type, payment_stripe_webhook_test_intent($changes)));
}

function test_payment_silent_second_payment_of_an_order_is_told_to_the_staff()
{
	$order = array('id' => '438', 'reference_code' => 'AB12CD34EF', 'transaction_id' => 'pi_9Second', 'total' => '4714', 'paid_at' => '1760950000');

	foreach (array('complete', 'exported', 'incomplete', 'cancelled') as $status) {
		$outcome = pg_payment_notify_outcome('stripe', payment_silent_test_stripe_message(), $order + array('status' => $status), 'TRY');

		pg_assert_same('alerted', $outcome['status'], $status);
		pg_assert_same(200, $outcome['http'], $status);
		pg_assert_contains('pi_3Abc', $outcome['alert'], $status);
		pg_assert_contains('pi_9Second', $outcome['alert'], $status . ': both payments are named');
		pg_assert_contains('#438', $outcome['alert'], $status);
		pg_assert_false($outcome['complete'], $status);
		pg_assert_false($outcome['mark_paid'], $status);
	}

	// Another shop on the same account, by its order's reference code; a
	// declined first try; a message without the code.
	$complete = $order + array('status' => 'complete');
	pg_assert_same('unknown_order', pg_payment_notify_outcome('stripe', payment_silent_test_stripe_message(), array('reference_code' => 'ZZ99ZZ99ZZ') + $complete, 'TRY')['status']);
	pg_assert_same('unknown_order', pg_payment_notify_outcome('stripe', payment_silent_test_stripe_message('payment_intent.payment_failed'), $complete, 'TRY')['status']);
	pg_assert_same('unknown_order', pg_payment_notify_outcome('stripe', payment_silent_test_stripe_message('payment_intent.succeeded', array('metadata' => array('order_id' => '438'))), $complete, 'TRY')['status']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
	pg_assert_contains('"id, status, transaction_id, reference_code, payment_method, total, "', $source, 'the receiver reads the code');
}

/* ---------------------------------------------------------------------------
   The callback: the message comes while the checkout still writes the order
   --------------------------------------------------------------------------- */

// A card charged without the bank's page: Stripe's message can be here before
// the shopper's own request has written the payment on the order.
function test_payment_silent_message_waits_for_the_checkout_that_is_writing()
{
	$answer = payment_silent_test_stripe_message();
	$writing = array('id' => '438', 'status' => 'incomplete', 'transaction_id' => '', 'total' => '0', 'reference_code' => 'AB12CD34EF', 'paid_at' => '0');
	$placed = array('status' => 'complete', 'transaction_id' => 'pi_3Abc', 'total' => '4714', 'paid_at' => '1760950000') + $writing;
	$rows = array($writing, $writing, $placed);
	$pauses = 0;

	$order = pg_payment_notify_wait_placed($answer, $writing, function () use (&$rows) {
		return array_shift($rows);
	}, function () use (&$pauses) {
		$pauses++;
	});

	pg_assert_same(3, $pauses);
	pg_assert_same('nothing', pg_payment_notify_outcome('stripe', $answer, $order, 'TRY')['status'], 'no false alert for a payment the checkout took');

	// The checkout never writes it (its own answer was lost): the alert comes.
	$pauses = 0;
	$order = pg_payment_notify_wait_placed($answer, $writing, function () use ($writing) {
		return $writing;
	}, function () use (&$pauses) {
		$pauses++;
	});
	pg_assert_same(pg_payment_notify_refund_wait(), $pauses);
	pg_assert_same('alerted', pg_payment_notify_outcome('stripe', $answer, $order, 'TRY')['status']);

	// Nothing to wait for.
	$never = function () {
		throw new \RuntimeException('waited');
	};

	foreach (array($placed, array('transaction_id' => 'pi_3Abc') + $writing, null) as $row) {
		pg_assert_same($row, pg_payment_notify_wait_placed($answer, $row, $never, $never));
	}

	pg_assert_same($writing, pg_payment_notify_wait_placed(payment_silent_test_stripe_message('payment_intent.payment_failed'), $writing, $never, $never), 'a declined card');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
	pg_assert_true(strpos($source, '$order = pg_payment_notify_wait_placed(') < strpos($source, '$outcome = pg_payment_notify_outcome($key'), 'the receiver waits before it decides');
}
