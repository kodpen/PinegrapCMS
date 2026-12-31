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

require_once(__DIR__ . '/helpers/stripe_stand_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/paypal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');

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
		'cancelled'          => array(200, payment_silent_test_stripe_old(array('status' => 'canceled'))),
		'not on this account' => array(404, array('error' => array('code' => 'resource_missing', 'message' => 'No such payment_intent'))),
	);

	foreach ($cases as $label => $old) {
		$answer = payment_silent_test_stripe_again($charge + array('GET /v1/payment_intents/pi_1Old' => $old));

		pg_assert_true($answer['success'], $label);
		pg_assert_same('pi_3Abc', $answer['transaction_id'], $label . ': the new card is charged');
		pg_assert_same(array('GET /v1/payment_intents/pi_1Old', 'POST /v1/payment_intents', 'POST /v1/payment_intents/pi_3Abc/confirm'), payment_silent_test_stripe_paths(), $label);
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
		pg_assert_same(array('POST /v1/payment_intents', 'POST /v1/payment_intents/pi_3Abc/confirm'), payment_silent_test_stripe_paths());
	}
}

/* ---------------------------------------------------------------------------
   Stripe: the charge itself is not answered
   --------------------------------------------------------------------------- */

// The confirmation, and the look after it, answer what $charges holds, in turn;
// the last one stays.
function payment_silent_test_stripe_charge($charges, $payment = null, $settings = array())
{
	$GLOBALS['payment_silent_test_keys'] = array();

	$http = function ($secret_key, $method, $path, $params, $idempotency_key) use (&$charges) {
		$opened = payment_stripe_test_opened($method, $path, $params);

		if ($opened !== null) {
			return array('status' => 200, 'body' => $opened, 'error' => '');
		}

		$GLOBALS['payment_silent_test_keys'][] = $method . ' ' . $path;

		return (count($charges) > 1) ? array_shift($charges) : $charges[0];
	};

	return pg_payment_answer('authorize', pg_payment_stripe_authorize_with(
		payment_stripe_test_order(array('status' => 'incomplete', 'transaction_id' => '')),
		4714,
		($payment === null) ? payment_stripe_test_payment() : $payment,
		payment_stripe_test_settings($settings),
		$http));
}

function test_payment_silent_stripe_lost_charge_is_asked_about_and_not_sent_again()
{
	$lost = array('status' => 0, 'body' => null, 'error' => 'Operation timed out');

	foreach (array('timeout' => $lost, 'server error' => array('status' => 502, 'body' => null, 'error' => '')) as $label => $first) {
		$answer = payment_silent_test_stripe_charge(array($first, array('status' => 200, 'body' => payment_stripe_test_intent(), 'error' => '')));

		pg_assert_true($answer['success'], $label . ': the first charge\'s result is read');
		pg_assert_same('pi_3Abc', $answer['transaction_id'], $label);
		pg_assert_same(array('POST /v1/payment_intents/pi_3Abc/confirm', 'GET /v1/payment_intents/pi_3Abc'), $GLOBALS['payment_silent_test_keys'], $label . ': one charge at Stripe');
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
	pg_assert_contains('"id, order_number, status, transaction_id, reference_code, payment_method, total, "', $source, 'the receiver reads the code');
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

/* ---------------------------------------------------------------------------
   iyzico: the card payment is not answered
   --------------------------------------------------------------------------- */

function payment_silent_test_iyzico_curl($errno = 28, $message = 'Operation timed out after 30001 milliseconds with 0 bytes received')
{
	return array('status' => 'failure', 'errorCode' => 'curl_' . $errno, 'errorMessage' => 'cURL: ' . $message);
}

// Every way an answer is lost after the request went out. The SDK's mapper
// fails with a TypeError on the last two.
function payment_silent_test_iyzico_lost()
{
	return array(
		'timeout'             => payment_silent_test_iyzico_curl(),
		'dropped connection'  => payment_silent_test_iyzico_curl(56, 'Recv failure: Connection reset by peer'),
		'empty reply'         => payment_silent_test_iyzico_curl(52, 'Empty reply from server'),
		'a gateway\'s JSON'   => array('message' => 'Bad gateway'),
		'a gateway\'s page'   => '<html><head><title>502 Bad Gateway</title></head></html>',
		'an empty body'       => '',
	);
}

// What iyzico's payment detail answers about the payment that was made.
function payment_silent_test_iyzico_detail($changes = array())
{
	return payment_iyzico_test_success(array_merge(array(
		'paymentId' => '24680', 'paymentStatus' => 'SUCCESS', 'fraudStatus' => 1, 'cardAssociation' => 'MASTER_CARD',
		'lastFourDigits' => '0008', 'installment' => 1, 'paidPrice' => 107.14, 'basketId' => '1023'), $changes));
}

function payment_silent_test_iyzico_card($answers, &$http = null)
{
	$http = payment_iyzico_test_http($answers);

	return payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment());
}

// The answer of a payment nobody knows the result of: the shopper is asked
// not to pay again, one log line names the order, nothing of the card is told.
function payment_silent_test_iyzico_unclear($answer, $label, $payment_id = '-')
{
	pg_assert_false($answer['success'], $label);
	pg_assert_true($answer['unclear'], $label);
	pg_assert_same(lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'), $answer['error'], $label);
	pg_assert_same(1, count($answer['log']), $label);
	pg_assert_contains('#438', $answer['log'][0], $label);
	pg_assert_contains('payment ' . $payment_id . ',', $answer['log'][0], $label);

	// The conversation id is nine random digits: the card's digits may stand
	// inside it, so they are looked for as numbers of their own.
	foreach (array('5528', '0008', 'TypeError', 'must be') as $text) {
		pg_assert_same(0, preg_match('/(?<![0-9])' . $text . '(?![0-9])/', $answer['log'][0]), $label . ': ' . $text);
	}
}

function test_payment_silent_iyzico_lost_card_payment_is_read_back()
{
	foreach (payment_silent_test_iyzico_lost() as $label => $lost) {
		$answer = payment_silent_test_iyzico_card(array('/payment/auth' => $lost, '/payment/detail' => payment_silent_test_iyzico_detail()), $http);

		pg_assert_true($answer['success'], $label);
		pg_assert_same('24680', $answer['transaction_id'], $label);
		pg_assert_same(10714, $answer['amount'], $label);
		pg_assert_same(array('/payment/auth', '/payment/detail'), array_column($http->posts, 'path'), $label . ': charged once');
		pg_assert_same((string) $http->posts[0]['body']['conversationId'], $http->posts[1]['body']['paymentConversationId'], $label . ': this payment is asked about');
	}
}

function test_payment_silent_iyzico_lost_card_payment_nobody_knows()
{
	$details = payment_silent_test_iyzico_lost() + array(
		'not found'       => array('status' => 'failure', 'errorCode' => '5115', 'errorMessage' => 'Odeme bulunamadi'),
		'no result yet'   => payment_silent_test_iyzico_detail(array('paymentStatus' => null)),
		'no payment id'   => payment_silent_test_iyzico_detail(array('paymentId' => null)),
		'another amount'  => payment_silent_test_iyzico_detail(array('paidPrice' => 99.00)),
		'another basket'  => payment_silent_test_iyzico_detail(array('basketId' => '77')),
		'refused, another basket' => payment_silent_test_iyzico_detail(array('paymentStatus' => 'FAILURE', 'basketId' => '77')),
	);

	foreach ($details as $label => $detail) {
		$answer = payment_silent_test_iyzico_card(array('/payment/auth' => payment_silent_test_iyzico_curl(), '/payment/detail' => $detail), $http);

		payment_silent_test_iyzico_unclear($answer, $label);
		pg_assert_contains((string) $http->posts[0]['body']['conversationId'], $answer['log'][0], $label);
		pg_assert_same(array('/payment/auth', '/payment/detail'), array_column($http->posts, 'path'), $label . ': nothing is charged or cancelled');
	}
}

function test_payment_silent_iyzico_card_payment_refused_or_unsent_may_be_tried_again()
{
	// Refused at iyzico.
	$answer = payment_silent_test_iyzico_card(array('/payment/auth' => payment_silent_test_iyzico_curl(), '/payment/detail' => payment_silent_test_iyzico_detail(array('paymentStatus' => 'FAILURE'))));
	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_same(lang('Payment failed. Please try again.'), $answer['error']);
	pg_assert_contains('#438', $answer['log'][0]);

	// Taken, and refused as fraud.
	$answer = payment_silent_test_iyzico_card(array('/payment/auth' => payment_silent_test_iyzico_curl(), '/payment/detail' => payment_silent_test_iyzico_detail(array('fraudStatus' => -1))));
	pg_assert_same(lang('Payment was found to be risky and rejected.'), $answer['error']);

	// Never left the server, or answered by iyzico: nothing is asked.
	foreach (array(payment_silent_test_iyzico_curl(6, 'Could not resolve host'), array('status' => 'failure', 'errorCode' => '11', 'errorMessage' => 'Gecersiz istek')) as $refused) {
		$answer = payment_silent_test_iyzico_card(array('/payment/auth' => $refused, '/payment/detail' => payment_silent_test_iyzico_detail()), $http);
		pg_assert_false($answer['success']);
		pg_assert_false($answer['unclear']);
		pg_assert_same(1, count($http->posts));
	}
}

// The 3-D Secure payment of three instalments, its answer lost.
function payment_silent_test_iyzico_threeds($lost, $detail, $changes = array(), &$http = null)
{
	$http = payment_iyzico_test_http(array(
		'/payment/3dsecure/auth' => $lost,
		'/payment/detail'        => $detail,
		'/payment/cancel'        => payment_iyzico_test_success(array('paymentId' => '24680')),
	));

	return payment_iyzico_threeds_return_test_complete(payment_iyzico_threeds_return_test_post(), array('installment' => 3), $store, $changes);
}

function test_payment_silent_iyzico_lost_threeds_payment()
{
	$taken = array('installment' => 3, 'paidPrice' => 110.35);

	foreach (payment_silent_test_iyzico_lost() as $label => $lost) {
		$answer = payment_silent_test_iyzico_threeds($lost, payment_silent_test_iyzico_detail($taken), array(), $http);

		pg_assert_true($answer['success'], $label);
		pg_assert_same('24680', $answer['transaction_id'], $label);
		pg_assert_same(11035, $answer['amount'], $label);
		pg_assert_same(array('/payment/3dsecure/auth', '/payment/detail'), array_column($http->posts, 'path'), $label);
		pg_assert_same('123456789', $http->posts[1]['body']['paymentConversationId'], $label);
		pg_assert_false(isset($http->posts[1]['body']['paymentId']), $label . ': the posted payment id is compared, not asked for');
	}

	$unknown = array(
		'detail lost too' => payment_silent_test_iyzico_curl(),
		'at the bank'     => payment_silent_test_iyzico_detail(array('paymentStatus' => 'CALLBACK_THREEDS') + $taken),
		'another payment' => payment_silent_test_iyzico_detail(array('paymentId' => '11111') + $taken),
		'another amount'  => payment_silent_test_iyzico_detail(array('installment' => 3, 'paidPrice' => 99.00)),
	);

	foreach ($unknown as $label => $detail) {
		$answer = payment_silent_test_iyzico_threeds(payment_silent_test_iyzico_curl(), $detail, array(), $http);

		payment_silent_test_iyzico_unclear($answer, $label, '24680');
		pg_assert_same(array('/payment/3dsecure/auth', '/payment/detail'), array_column($http->posts, 'path'), $label . ': a payment that is not this one is not cancelled');
	}

	$answer = payment_silent_test_iyzico_threeds(payment_silent_test_iyzico_curl(), payment_silent_test_iyzico_detail(array('paymentStatus' => 'FAILURE') + $taken));
	pg_assert_false($answer['unclear']);
	pg_assert_same(lang('Payment could not be verified. Please try again.'), $answer['error']);

	// Read back, but the cart changed meanwhile: this payment is cancelled.
	$answer = payment_silent_test_iyzico_threeds(payment_silent_test_iyzico_curl(), payment_silent_test_iyzico_detail($taken), array('total' => 12000), $http);
	pg_assert_false($answer['success']);
	pg_assert_same('/payment/cancel', $http->posts[2]['path']);
	pg_assert_same('24680', $http->posts[2]['body']['paymentId']);
}

/* ---------------------------------------------------------------------------
   Pay With Iyzico: the result cannot be read on the return
   --------------------------------------------------------------------------- */

function payment_silent_test_pwi_path()
{
	return '/payment/iyzipos/checkoutform/auth/ecom/detail';
}

function payment_silent_test_pwi_return($total = 10714)
{
	return pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), $total, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));
}

function test_payment_silent_pay_with_iyzico_unread_result_keeps_the_wait()
{
	$path = payment_silent_test_pwi_path();

	foreach (payment_silent_test_iyzico_lost() as $label => $lost) {
		$http = payment_iyzico_test_http(array($path => $lost));
		$answer = payment_silent_test_pwi_return();

		payment_silent_test_iyzico_unclear($answer, $label);
		pg_assert_same(array($path, $path), array_column($http->posts, 'path'), $label . ': read once more');
		pg_assert_same(payment_iyzico_test_pwi_state(), $answer['state'], $label . ': the same return can still finish the order');
	}
}

// The second read answers: the order can be completed.
function test_payment_silent_pay_with_iyzico_second_read()
{
	$answers = array(array(), array(payment_silent_test_pwi_path() => payment_iyzico_test_success(array('paymentId' => '9001', 'paymentStatus' => 'SUCCESS'))));
	$read = pg_payment_pay_with_iyzico_read(function () use (&$answers) {
		payment_iyzico_test_http(array_shift($answers));

		return \Iyzipay\Model\PayWithIyzico::retrieve(new \Iyzipay\Request\RetrievePayWithIyzicoRequest(), pg_payment_iyzico_options(payment_iyzico_test_settings()));
	});

	pg_assert_same('9001', $read['payment']->getPaymentId());
}

/* ---------------------------------------------------------------------------
   iyzico: the cancel of a payment for another total
   --------------------------------------------------------------------------- */

function test_payment_silent_iyzico_failed_cancel_is_not_told_as_cancelled()
{
	$cancelled = lang('The order total changed while the payment was being verified. The payment was cancelled. Please review your order and try again.');
	$failed = lang('The order total changed while the payment was being verified, and the payment could not be undone automatically. The store will refund it. Please review your order before paying again.');

	$cancels = payment_silent_test_iyzico_lost() + array(
		'refused' => array('status' => 'failure', 'errorMessage' => 'Iptal suresi gecti'),
		'done'    => payment_iyzico_test_success(array('paymentId' => '24680')),
	);

	foreach ($cancels as $label => $cancel) {
		$told = ($label === 'done') ? $cancelled : $failed;

		payment_iyzico_test_http(array(
			payment_silent_test_pwi_path() => payment_iyzico_test_success(array('paymentId' => '9004', 'installment' => 1, 'paidPrice' => 107.14)),
			'/payment/3dsecure/auth'       => payment_iyzico_threeds_return_test_paid(),
			'/payment/cancel'              => $cancel,
		));

		$answers = array(
			'Pay With Iyzico, ' => payment_silent_test_pwi_return(12000),
			'3-D Secure, '      => payment_iyzico_threeds_return_test_complete(payment_iyzico_threeds_return_test_post(), array('installment' => 3), $store, array('total' => 12000)),
		);

		foreach ($answers as $way => $answer) {
			pg_assert_false($answer['success'], $way . $label);
			pg_assert_same($told, $answer['error'], $way . $label);
			pg_assert_same($label !== 'done', strpos($answer['log'][1], 'MANUAL REFUND REQUIRED') !== false, $way . $label);
			pg_assert_same($label === 'done', strpos($answer['log'][1], 'was cancelled') !== false, $way . $label);
		}
	}
}

/* ---------------------------------------------------------------------------
   The service cannot be asked at the return
   --------------------------------------------------------------------------- */

// What a return whose service cannot be asked answers.
function payment_silent_test_return($answer, $state, $label)
{
	pg_assert_false($answer['success'], $label);
	pg_assert_true($answer['unclear'], $label . ': the staff are told');
	pg_assert_same(lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'), $answer['error'], $label);
	pg_assert_same($state, $answer['state'], $label . ': the wait goes on');
	pg_assert_same(1, count($answer['log']), $label);
	pg_assert_contains('#438', $answer['log'][0], $label);
}

function test_payment_silent_stripe_return_unanswered_keeps_the_wait()
{
	$state = array('payment_intent' => 'pi_3Abc', 'order_id' => '438', 'amount' => 4714);
	$path = 'GET /v1/payment_intents/pi_3Abc';
	$complete = function ($answers, $settings = array()) use ($state) {
		return pg_payment_answer('complete', pg_payment_stripe_complete_with(payment_stripe_test_order(), 4714, array(), $state, payment_stripe_test_settings($settings), payment_stripe_test_http($answers)));
	};

	foreach (array('no answer' => array(), 'server error' => array($path => array(503, null)), 'refused key' => array($path => array(401, array('error' => array('message' => 'Invalid API Key provided')))), 'too many' => array($path => array(429, null))) as $label => $answers) {
		payment_silent_test_return($complete($answers), $state, $label);
	}

	payment_silent_test_return($complete(array(), array('secret_key' => '')), $state, 'the keys were taken away');
	pg_assert_same(0, count(payment_stripe_test_calls()), 'nobody is asked without a key');

	$paid = $complete(array($path => array(200, payment_stripe_test_intent())));
	pg_assert_same('paid', $paid['status'], 'the same return later');

	$gone = $complete(array($path => array(404, array('error' => array('code' => 'resource_missing', 'message' => 'No such payment_intent')))));
	pg_assert_false($gone['unclear'], 'Stripe knows no such payment');
}

function test_payment_silent_paypal_return_unanswered_keeps_the_wait()
{
	$state = payment_paypal_test_state();
	$order = 'GET /v2/checkout/orders/5O190127TN364715T';
	$capture = 'POST /v2/checkout/orders/5O190127TN364715T/capture';
	$approved = array($order => array(200, payment_paypal_test_fixture('order_approved')));
	$complete = function ($answers, $settings = array()) use ($state) {
		return pg_payment_answer('complete', pg_payment_paypal_complete_with(payment_paypal_test_order(), 12345, array(), $state, payment_paypal_test_settings($settings), payment_paypal_test_http($answers)));
	};

	$cases = array(
		'no token'              => array('POST /v1/oauth2/token' => array(503, null)),
		'the order is not read' => array(),
		'the order, 500'        => array($order => array(500, null)),
		'the capture is lost'   => $approved,
		'the capture, 502'      => $approved + array($capture => array(502, null)),
	);

	foreach ($cases as $label => $answers) {
		payment_silent_test_return($complete($answers), $state, $label);
	}

	payment_silent_test_return($complete(array(), array('client_secret' => '')), $state, 'the keys were taken away');
	pg_assert_same(0, count(payment_paypal_test_calls()));

	pg_assert_same('paid', $complete(array($order => array(200, payment_paypal_test_fixture('order_captured'))))['status'], 'the same return later');
	pg_assert_false($complete(array($order => array(404, array('name' => 'RESOURCE_NOT_FOUND'))))['unclear']);
}

// iyzico's bank return: the row is given back, the payment is read before it
// is asked for again.
function test_payment_silent_iyzico_return_unanswered_is_finished_later()
{
	$taken = array('installment' => 3, 'paidPrice' => 110.35);
	$row = payment_iyzico_threeds_return_test_row();
	$claims = array();
	$complete = function ($answers, $state, $settings = array(), &$http = null) use (&$row, &$claims) {
		$http = payment_iyzico_test_http($answers);

		return pg_payment_answer('complete', pg_payment_iyzico_complete_with(
			payment_iyzico_test_order(), payment_iyzico_test_total(), payment_iyzico_threeds_return_test_post(), $state, $settings + payment_iyzico_test_settings(),
			function () use (&$row) {
				return $row;
			},
			function ($found, $payment_id) use (&$row, &$claims) {
				if ((string) ($row['payment_id'] ?? '') !== '') {
					return false;
				}
				$claims[] = $payment_id;
				$row['payment_id'] = $payment_id;

				return true;
			},
			function ($found, $payment_id) use (&$row) {
				$row['payment_id'] = '';
			}));
	};
	$lost = payment_silent_test_iyzico_curl();
	$waits = array('unanswered' => '24680', 'installment' => 3);

	$first = $complete(array('/payment/3dsecure/auth' => $lost, '/payment/detail' => $lost), array('installment' => 3));
	payment_silent_test_iyzico_unclear($first, 'nobody answers', '24680');
	pg_assert_same($waits, $first['state']);
	pg_assert_same('', $row['payment_id'], 'the row is free again');

	// Not one request left the server.
	$unsent = $complete(array('/payment/3dsecure/auth' => payment_silent_test_iyzico_curl(7, 'Connection refused'), '/payment/detail' => $lost), array('installment' => 3));
	payment_silent_test_iyzico_unclear($unsent, 'iyzico is down', '24680');
	pg_assert_same($waits, $unsent['state']);

	$again = $complete(array('/payment/detail' => $lost), $waits, array(), $http);
	payment_silent_test_iyzico_unclear($again, 'still nobody', '24680');
	pg_assert_same(array('/payment/detail'), array_column($http->posts, 'path'), 'read, never asked for blindly');

	$paid = $complete(array('/payment/detail' => payment_silent_test_iyzico_detail($taken)), $waits, array(), $http);
	pg_assert_true($paid['success'], $paid['error']);
	pg_assert_same(array('/payment/detail'), array_column($http->posts, 'path'), 'taken at the first return: not a second time');
	pg_assert_same('24680', $paid['transaction_id']);
	pg_assert_same(array(), $paid['state']);

	$once = $complete(array(), $waits, array(), $http);
	pg_assert_false($once['success'], 'the row is used up');
	pg_assert_same(0, count($http->posts));

	// iyzico says that the bank confirmed it and nobody took it.
	$row['payment_id'] = '';
	$open = $complete(array(
		'/payment/detail'        => payment_silent_test_iyzico_detail(array('paymentStatus' => 'CALLBACK_THREEDS', 'paidPrice' => null)),
		'/payment/3dsecure/auth' => payment_silent_test_iyzico_detail($taken),
	), $waits, array(), $http);
	pg_assert_true($open['success'], $open['error']);
	pg_assert_same(array('/payment/detail', '/payment/3dsecure/auth'), array_column($http->posts, 'path'));

	// Without keys the row is not touched.
	$row['payment_id'] = '';
	$claimed = count($claims);
	$keyless = $complete(array(), array('installment' => 3), array('secret_key' => ''), $http);
	payment_silent_test_iyzico_unclear($keyless, 'no keys', '24680');
	pg_assert_same(array('installment' => 3), $keyless['state']);
	pg_assert_same($claimed, count($claims));
	pg_assert_same(0, count($http->posts));
}

function test_payment_silent_pay_with_iyzico_refused_keys_keep_the_wait()
{
	payment_iyzico_test_http(array(payment_silent_test_pwi_path() => array('status' => 'failure', 'errorCode' => '1001', 'errorMessage' => 'api bilgileri bulunamadi')));
	$answer = payment_silent_test_pwi_return();

	payment_silent_test_iyzico_unclear($answer, 'the keys are not iyzico\'s');
	pg_assert_same(payment_iyzico_test_pwi_state(), $answer['state']);
	pg_assert_false(pg_payment_iyzico_not_asked('5002'));
}
