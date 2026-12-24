<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a payment that was started is asked about before
 * its order is closed (includes/fn/payment_earlier.php): PayTR's status
 * inquiry, what Stripe and PayPal answer while the money cannot be given back
 * or nobody knows, and the doors beside the checkout: a form's fee, a
 * booking's deposit and the deletion of an open order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/paytr.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/paypal.php');

function payment_close_test_order($changes = array())
{
	return $changes + array('id' => '42', 'status' => 'incomplete', 'transaction_id' => 'PG42T1761720000', 'payment_method' => 'PayTR', 'total' => '12350');
}

// PayTR's answer to each endpoint; $asked collects what was sent.
function payment_close_test_paytr($answers, &$asked = null, $amount = 12350, $order = array())
{
	$asked = array();
	$settings = array('merchant_id' => '1', 'merchant_key' => 'KEYkey', 'merchant_salt' => 'SALTsalt', 'currency' => 'TRY', 'test_mode' => '0', 'time' => 1761720900);

	return pg_payment_answer('earlier', pg_payment_paytr_earlier_with(payment_close_test_order($order), $amount, $settings, function ($fields, $endpoint) use ($answers, &$asked) {
		$asked[] = $endpoint;

		if ($endpoint === 'status') {
			pg_assert_same(base64_encode(hash_hmac('sha256', '1' . 'PG42T1761720000' . 'SALTsalt', 'KEYkey', true)), $fields['paytr_token']);
		}

		return isset($answers[$endpoint])
			? array('status' => 200, 'body' => $answers[$endpoint], 'error' => '', 'errno' => 0)
			: array('status' => 0, 'body' => null, 'error' => 'timed out', 'errno' => 28);
	}));
}

function payment_close_test_paid($changes = array())
{
	return $changes + array('status' => 'success', 'payment_amount' => '123.50', 'payment_total' => '123.50', 'currency' => 'TL', 'taksit' => '0', 'returns' => array());
}

function test_payment_close_paytr_payment_for_the_total_pays_the_order()
{
	$answer = payment_close_test_paytr(array('status' => payment_close_test_paid()), $asked);

	pg_assert_same(array(true, 'paid', 'PG42T1761720000', 12350), array($answer['success'], $answer['status'], $answer['transaction_id'], $answer['amount']));
	pg_assert_same(array('status'), $asked);

	$answer = payment_close_test_paytr(array('status' => payment_close_test_paid(array('payment_total' => '130.00', 'taksit' => '3'))));
	pg_assert_same(array('paid', 13000, 3), array($answer['status'], $answer['amount'], $answer['installments']), 'with an instalment difference');
}

function test_payment_close_paytr_payment_for_another_total_is_given_back()
{
	foreach (array('total' => 9900, 'nothing left to pay' => 0) as $label => $amount) {
		$answer = payment_close_test_paytr(array('status' => payment_close_test_paid(), 'refund' => array('status' => 'success', 'return_amount' => '123.50')), $asked, $amount);
		pg_assert_same(array(true, 'none', array('status', 'refund')), array($answer['success'], $answer['status'], $asked), $label);
		pg_assert_contains('PG42T1761720000', $answer['log'][0], $label);
	}

	foreach (array('refused' => array('refund' => array('status' => 'error', 'err_msg' => 'no balance')), 'no answer' => array()) as $label => $refund) {
		$answer = payment_close_test_paytr(array('status' => payment_close_test_paid()) + $refund, $asked, 9900);
		pg_assert_same(array(false, true, true), array($answer['success'], $answer['unclear'], $answer['raw']['kept']), $label);
		pg_assert_contains('#42', pg_payment_unclear_line('paytr', 42, $answer), $label);
	}
}

function test_payment_close_paytr_unpaid_or_given_back_starts_anew()
{
	pg_assert_same('none', payment_close_test_paytr(array('status' => array('status' => 'error', 'err_no' => '004', 'err_msg' => 'x')))['status'], 'not paid');
	pg_assert_same('none', payment_close_test_paytr(array('status' => payment_close_test_paid(array('returns' => array(array('return_amount' => '123.50'))))))['status'], 'given back');
	pg_assert_true(payment_close_test_paytr(array('status' => payment_close_test_paid(array('returns' => array(array('return_amount' => '20.00'))))))['unclear'], 'given back in part');
	pg_assert_same('none', payment_close_test_paytr(array(), $asked, 12350, array('id' => '43'))['status'], 'another order\'s number');
	pg_assert_same(array(), $asked);
}

function test_payment_close_paytr_that_does_not_say_starts_nothing()
{
	foreach (array('no answer' => array(), 'refused' => array('status' => array('status' => 'error', 'err_no' => '001', 'err_msg' => 'token')), 'unreadable' => array('status' => array('status' => 'success'))) as $label => $answers) {
		$answer = payment_close_test_paytr($answers, $asked);
		pg_assert_same(array(false, true, array('status')), array($answer['success'], $answer['unclear'], $asked), $label);
		pg_assert_contains('#42', $answer['log'][0], $label);
		// A refused inquiry has its own alert, once a day for the account.
		pg_assert_same($label !== 'refused', pg_payment_unclear_line('paytr', 42, $answer) !== '', $label);
	}
}

function test_payment_close_refused_inquiry_is_told_for_the_account()
{
	$told = array();
	$refused = pg_payment_earlier_unknown('PayTR', 42, 'PG42T1761720000', 'token');
	$refused['raw']['alert'] = 'refused';

	foreach (array('42', '43') as $id) {
		$earlier = pg_payment_earlier(payment_close_test_order(array('id' => $id)), 12350, '', array(), array(
			'call'  => function () use ($refused) {
				return pg_payment_answer('earlier', $refused);
			},
			'alert' => function ($line, $subject) use (&$told) {
				$told[] = array($line, $subject);
			},
		));
		pg_assert_false($earlier['answer']['success']);
	}

	pg_assert_same(array(array('refused', 'inquiry_paytr'), array('refused', 'inquiry_paytr')), $told, 'one subject, whichever order');
}

// PayPal without keys: only a capture nobody answered keeps the order waiting.
function test_payment_close_paypal_that_can_no_longer_be_asked()
{
	$order = array('id' => '42', 'status' => 'incomplete', 'transaction_id' => '5O190127TN364715T', 'payment_method' => 'PayPal Checkout', 'order_date' => '1761720000');
	$line = pg_payment_return_unanswered('PayPal', 42, 'timed out', array())['log'][0];
	$logged = function ($lines) {
		return function ($pattern, $since) use ($lines) {
			pg_assert_same(1761720000, $since);

			return (bool) preg_grep('/^' . str_replace('%', '.*', preg_quote($pattern, '/')) . '$/', $lines);
		};
	};

	$answer = pg_payment_answer('earlier', pg_payment_paypal_earlier_unasked($order, 'no keys', $logged(array())));
	pg_assert_same(array(true, 'none'), array($answer['success'], $answer['status']), 'never captured');
	pg_assert_contains('5O190127TN364715T', $answer['log'][0]);

	$answer = pg_payment_answer('earlier', pg_payment_paypal_earlier_unasked($order, 'no keys', $logged(array($line))));
	pg_assert_same(array(false, true), array($answer['success'], $answer['unclear']), 'a capture nobody answered');
}

function test_payment_close_paytr_is_asked_by_the_one_function()
{
	pg_assert_same('paytr', pg_payment_earlier_driver(payment_close_test_order()));
	pg_assert_same('paytr', pg_payment_earlier_driver(payment_close_test_order(array('transaction_id' => pg_payment_paytr_merchant_oid(42, 1761720000, 'site')))), 'with the store\'s mark');
	pg_assert_true(pg_payment_can('paytr', 'earlier'));
}

// Stripe: the money that cannot be given back, or keys that are refused, stop the new payment.
function test_payment_close_stripe_that_cannot_give_back_or_say()
{
	$settings = array('secret_key' => 'sk_test_x', 'publishable_key' => 'pk_test_x', 'currency' => 'try', 'capture' => 'automatic');
	$order = array('id' => '42', 'status' => 'incomplete', 'transaction_id' => 'pi_1Old', 'total' => '9900');
	$taken = array('id' => 'pi_1Old', 'status' => 'succeeded', 'amount' => 12350, 'currency' => 'try', 'metadata' => array('order_id' => '42'), 'latest_charge' => array('id' => 'ch_1', 'amount_refunded' => 0));

	foreach (array(
		'refund refused' => array(array('GET' => array(200, $taken), 'POST' => array(400, array('error' => array('message' => 'no balance')))), true),
		'keys refused'   => array(array('GET' => array(401, array('error' => array('message' => 'Invalid API Key')))), false),
	) as $label => $case) {
		$http = function ($secret_key, $method) use ($case) {
			$answer = $case[0][$method] ?? array(0, null);

			return array('status' => $answer[0], 'body' => $answer[1], 'error' => '');
		};
		$answer = pg_payment_stripe_earlier_with($order, 9900, $settings, $http)['answer'];

		pg_assert_true(is_array($answer), $label);
		$answer = pg_payment_answer('earlier', $answer);
		pg_assert_same(array(false, true, $case[1]), array($answer['success'], $answer['unclear'], !empty($answer['raw']['kept'])), $label);
		pg_assert_contains('#42', pg_payment_unclear_line('stripe', 42, $answer), $label);
	}
}

/* ---------------------------------------------------------------------------
   Deleting an open order
   --------------------------------------------------------------------------- */

function payment_close_test_delete($answer, $completed = array('status' => 'completed', 'order_number' => '1009'), $order = array())
{
	$did = array('log' => array(), 'alert' => array(), 'completed' => 0, 'asked' => 0);
	$result = pg_payment_earlier_before_delete(payment_close_test_order($order), array(
		'earlier'  => function ($order, $amount) use ($answer, &$did) {
			$did['asked']++;
			pg_assert_same(12350, $amount);

			return array('answer' => ($answer === null) ? null : pg_payment_answer('earlier', $answer), 'driver' => 'paytr', 'method' => 'PayTR', 'log' => array('given back'), 'order' => $order);
		},
		'complete' => function () use ($completed, &$did) {
			$did['completed']++;

			return $completed;
		},
		'log'      => function ($line) use (&$did) {
			$did['log'][] = $line;
		},
		'alert'    => function ($line) use (&$did) {
			$did['alert'][] = $line;
		},
	));

	return $result + $did;
}

function test_payment_close_deletion_of_a_paid_order_completes_it()
{
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'PG42T1761720000', 'amount' => 12350, 'log' => array('paid'));

	$done = payment_close_test_delete($paid);
	pg_assert_same(array(false, 1, array()), array($done['delete'], $done['completed'], $done['alert']));
	pg_assert_contains('1009', $done['message']);

	$done = payment_close_test_delete($paid, array('status' => 'refused', 'reason' => 'items changed'));
	pg_assert_same(array(false, 1), array($done['delete'], count($done['alert'])), 'taken, but the order changed');
	pg_assert_contains('#42', $done['alert'][0]);
}

function test_payment_close_deletion_goes_on_with_nothing_or_something_unknown()
{
	$done = payment_close_test_delete(null);
	pg_assert_same(array(true, '', array('given back'), array()), array($done['delete'], $done['message'], $done['log'], $done['alert']), 'nothing left of it');

	$done = payment_close_test_delete(null, array(), array('transaction_id' => ''));
	pg_assert_same(array(true, 0), array($done['delete'], $done['asked']), 'never sent to pay');

	$done = payment_close_test_delete(null, array(), array('status' => 'complete'));
	pg_assert_same(array(true, 0), array($done['delete'], $done['asked']), 'a placed order');

	$done = payment_close_test_delete(pg_payment_earlier_kept(42, array('MANUAL REFUND REQUIRED'), ''));
	pg_assert_same(array(true, 1), array($done['delete'], count($done['alert'])), 'cannot be given back');
	pg_assert_contains('#42', $done['alert'][0]);
	pg_assert_contains('PG42T1761720000', $done['message']);

	$unknown = pg_payment_earlier_unknown('PayTR', 42, 'PG42T1761720000', 'timed out');
	$done = payment_close_test_delete($unknown);
	pg_assert_same(array(true, 1, 1), array($done['delete'], $done['asked'], count($done['alert'])), 'nobody knows');
	pg_assert_contains('PG42T1761720000', $done['message']);

	$done = payment_close_test_delete($unknown);
	pg_assert_same(array(true, 0, 1), array($done['delete'], $done['asked'], count($done['alert'])), 'a silent service is not asked for every order');
}

/* ---------------------------------------------------------------------------
   Every door asks
   --------------------------------------------------------------------------- */

function test_payment_close_every_door_asks_first()
{
	foreach (array('pg_form_payment_charge' => 'pg_form_payment_finish(', 'pg_booking_pay_charge' => 'pg_form_payment_finish(') as $function => $end) {
		$source = pg_test_function_source($function);
		$asked = strpos($source, 'pg_form_payment_earlier($order, $key, $pending)');

		pg_assert_true(($asked !== false) && ($asked < strpos($source, $end)) && ($asked < strpos($source, "'authorize'")), $function);
	}

	pg_assert_contains('pg_payment_earlier(', pg_test_function_source('pg_form_payment_earlier'));

	$delete = (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_order.php');
	pg_assert_true(strpos($delete, 'pg_payment_earlier_before_delete(') < strpos($delete, 'DELETE FROM orders WHERE id'));

	$checkout = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_true(strpos($checkout, 'pg_payment_earlier(') < strpos($checkout, 'pg_order_complete('));
}

function test_payment_close_bulk_deletion_tells_of_payments()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_bulk.php');
	$answers = array(
		1 => array('status' => 'success', 'payment_note' => 'unknown'),
		2 => array('status' => 'error', 'paid' => true, 'message' => 'taken'),
		3 => array('status' => 'success', 'payment_note' => ''),
	);
	$out = pg_order_bulk_delete(array(1, 2, 3), function ($request) use ($answers) {
		return $answers[$request['order']['id']];
	});

	pg_assert_same(array(2, 0, array('unknown', 'taken')), array($out['deleted'], $out['gone'], $out['payments']));
}
