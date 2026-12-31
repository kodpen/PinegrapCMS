<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a second try after a payment nobody knows the result of: the
 * first payment is asked about, and no second charge is made while the
 * service does not say. No service is reached: a stand-in keeps the
 * payments, takes the money and loses the answers it is told to lose.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_order_payment.php');

// One confirm over the storefront API; $order is the row it reads and writes.
function payment_second_try_test_pay($stripe, &$order, $token, &$did, array $io = array())
{
	$did = array();
	$note = function ($what) use (&$did) {
		return function () use (&$did, $what) { $did[] = $what; return true; };
	};

	return pg_api_order_pay(438, array(
		'method' => 'Credit/Debit Card', 'driver' => 'stripe', 'totals' => array('total' => 4714), 'acceptance' => '', 'address' => '', 'token' => $token,
		'return_to' => '', 'app_id' => 7, 'customer_id' => 0,
	), $io + array(
		'order'     => function () use (&$order) { return $order; },
		'write'     => function ($id, $totals, $method, $driver, $acceptance, $address, $transaction_id) use (&$order) {
			$order = array('transaction_id' => $transaction_id, 'payment_method' => $method) + $order;
		},
		'charge'    => function ($driver, $row, $amount, $request) use ($stripe) {
			return pg_payment_answer('authorize', pg_payment_stripe_authorize_with($row, $amount, $request, payment_stripe_test_settings(), $stripe->http()));
		},
		'recurring' => function () { return false; },
		'address'   => function ($token) { return 'https://shop.example/payment_return.php?to=' . $token; },
		'key'       => function () { return 'key'; },
		'complete'  => function ($row, $answer) use (&$order) {
			$order['status'] = 'complete';

			return array('status' => 'completed');
		},
		'record'    => $note('record'),
		'fee'       => $note('fee'),
		'log'       => $note('log'),
		'alert'     => $note('alert'),
		'unhold'    => $note('release'),
		'unsure'    => $note('kept'),
		'forget'    => $note('forget'),
		'let_go'    => $note('let go'),
	));
}

function payment_second_try_test_order()
{
	return payment_stripe_test_order(array('status' => 'incomplete', 'transaction_id' => '', 'payment_method' => '', 'total' => '4714'));
}

function test_payment_second_try_lost_charge_is_not_charged_again()
{
	$stripe = new Payment_Second_Try_Stripe();
	$order = payment_second_try_test_order();
	$stripe->lose = array('#^POST /v1/payment_intents/pi_\w+/confirm$#', '#^GET #');
	$first = payment_second_try_test_pay($stripe, $order, 'ctoken_1First', $did);

	pg_assert_same('unclear', $first['status']);
	pg_assert_false(in_array('release', $did, true), 'the units stay held');

	$stripe->lose = array();
	payment_second_try_test_pay($stripe, $order, 'ctoken_2Second', $did);
	pg_assert_same(1, $stripe->charged, 'a new card token is no new payment');
}

function test_payment_second_try_order_that_does_not_keep_the_payment_is_not_charged()
{
	foreach (array('completed meanwhile' => array('status' => 'complete', 'transaction_id' => 'pi_other'), 'the id was not written' => array(), 'gone' => null) as $label => $meanwhile) {
		$stripe = new Payment_Second_Try_Stripe();
		$order = payment_second_try_test_order();
		$answer = payment_second_try_test_pay($stripe, $order, 'ctoken_1First', $did, array(
			// As pg_order_placing_figures(): true, also when no row was changed.
			'write' => function ($id, $totals, $method, $driver, $acceptance, $address, $transaction_id) use (&$order, $meanwhile) {
				if ($transaction_id !== '') {
					$order = ($meanwhile === null) ? null : $meanwhile + $order;
				}

				return true;
			},
		));

		pg_assert_same('declined', $answer['status'], $label);
		pg_assert_same(0, $stripe->charged, $label);
		pg_assert_same(array(), preg_grep('#/confirm$#', $stripe->calls), $label . ': no confirm is sent');
		pg_assert_same(1, count(preg_grep('#/cancel$#', $stripe->calls)), $label . ': the opened payment is cancelled');
	}
}

function test_payment_second_try_waits_while_the_service_does_not_say()
{
	$stripe = new Payment_Second_Try_Stripe();
	$order = payment_second_try_test_order();
	$stripe->lose = array('#^POST /v1/payment_intents/pi_\w+/confirm$#', '#^GET #');
	payment_second_try_test_pay($stripe, $order, 'ctoken_1First', $did);
	$second = payment_second_try_test_pay($stripe, $order, 'ctoken_2Second', $did);

	pg_assert_same('unclear', $second['status']);
	pg_assert_true(in_array('kept', $did, true), 'no charge was sent, and the units stay held at the cart too');
	pg_assert_true($stripe->charged <= 1, 'charged ' . $stripe->charged . ' times');
}

function test_payment_second_try_answer_that_does_not_match_is_unclear()
{
	foreach (array('amount' => array('amount' => 4700), 'currency' => array('currency' => 'eur'), 'status' => array('status' => 'something_new')) as $label => $change) {
		$stripe = new Payment_Second_Try_Stripe();
		$order = payment_second_try_test_order();
		$stripe->change = $change;
		$first = payment_second_try_test_pay($stripe, $order, 'ctoken_1First', $did);

		pg_assert_same('unclear', $first['status'], $label);
		pg_assert_false(in_array('release', $did, true), $label . ': the units stay held');
		pg_assert_true(in_array('alert', $did, true), $label . ': the staff are told');
	}
}

function test_payment_second_try_after_a_refusal_is_a_new_payment()
{
	$stripe = new Payment_Second_Try_Stripe();
	$order = payment_second_try_test_order();
	$stripe->refuse = true;
	pg_assert_same('declined', payment_second_try_test_pay($stripe, $order, 'ctoken_1First', $did)['status']);

	$stripe->refuse = false;
	pg_assert_same('placed', payment_second_try_test_pay($stripe, $order, 'ctoken_2Second', $did)['status']);
	pg_assert_same(1, $stripe->charged);
}

function test_payment_second_try_keeps_the_method_of_the_payment_it_waits_for()
{
	$order = payment_stripe_test_order(array('status' => 'incomplete', 'transaction_id' => '5O190127TN364715T', 'payment_method' => 'PayPal Checkout', 'total' => '4714'));
	pg_assert_same('paypal', pg_payment_earlier_driver($order));

	pg_api_order_pay(438, array('method' => 'Credit/Debit Card', 'driver' => 'stripe', 'totals' => array('total' => 4714), 'acceptance' => '', 'address' => '', 'token' => 'ctoken_1First', 'return_to' => '', 'app_id' => 7, 'customer_id' => 0), array(
		'order'  => function () use (&$order) { return $order; },
		'before' => function ($row) {
			return array('answer' => pg_payment_answer('earlier', array('success' => false, 'unclear' => true, 'error' => 'no answer')), 'driver' => 'paypal', 'method' => 'PayPal Checkout', 'log' => array(), 'order' => $row);
		},
		'write'  => function ($id, $totals, $method, $driver, $acceptance, $address, $transaction_id) use (&$order) {
			$order = array('transaction_id' => $transaction_id, 'payment_method' => $method) + $order;
		},
		'charge' => function () { pg_assert_true(false, 'nothing is charged'); },
		'log'    => function () {},
		'alert'  => function () { return true; },
		'unhold' => function () {},
		'unsure' => function () {},
	));

	pg_assert_same('paypal', pg_payment_earlier_driver($order), 'the next try still finds whom to ask');
}

function test_payment_second_try_paypal_answer_that_cannot_be_read_starts_nothing()
{
	$order = array('id' => '438', 'status' => 'incomplete', 'transaction_id' => '5O190127TN364715T', 'payment_method' => 'PayPal Checkout', 'total' => '4714');

	foreach (array('no status' => array('id' => '5O190127TN364715T'), 'completed without its capture' => array('id' => '5O190127TN364715T', 'status' => 'COMPLETED', 'purchase_units' => array(array('custom_id' => '438')))) as $label => $body) {
		$answer = pg_payment_paypal_earlier_with($order, 4714, array('currency' => 'TRY', 'mode' => 'sandbox'), function () use ($body) {
			return array('status' => 200, 'body' => $body, 'error' => '');
		}, 'token');

		pg_assert_true(is_array($answer) && !empty($answer['unclear']), $label);
	}
}

/**
 * Stripe's message completes the order while the confirm is under way: a
 * server that cannot lock lets both run.
 */
function payment_second_try_test_message_first($stripe, &$order, &$did, $message_id = '')
{
	$stand_in = $stripe->http();
	$http = function ($secret, $method, $path, $params, $key) use ($stand_in, &$order, $message_id) {
		$answer = $stand_in($secret, $method, $path, $params, $key);

		if (preg_match('#/confirm$#', $path) === 1) {
			$order = array('status' => 'complete', 'order_number' => '1001') + $order;
			$order['transaction_id'] = ($message_id !== '') ? $message_id : $order['transaction_id'];
		}

		return $answer;
	};

	return payment_second_try_test_pay($stripe, $order, 'ctoken_1First', $did, array(
		'charge'   => function ($driver, $row, $amount, $request) use ($http) {
			return pg_payment_answer('authorize', pg_payment_stripe_authorize_with($row, $amount, $request, payment_stripe_test_settings(), $http));
		},
		'complete' => function () {
			return array('status' => 'nothing');
		},
	));
}

function test_payment_second_try_message_that_comes_first_is_the_same_order()
{
	$stripe = new Payment_Second_Try_Stripe();
	$order = payment_second_try_test_order();
	$answer = payment_second_try_test_message_first($stripe, $order, $did);

	pg_assert_same('placed', $answer['status']);
	pg_assert_same('1001', $answer['order_number']);
	pg_assert_same(1, $stripe->charged);
	pg_assert_false(in_array('alert', $did, true));

	// The confirm's answer and the look at the payment are both lost.
	$stripe = new Payment_Second_Try_Stripe();
	$stripe->lose = array('#/confirm$#', '#^GET #');
	$order = payment_second_try_test_order();
	$answer = payment_second_try_test_message_first($stripe, $order, $did);

	pg_assert_same(array('status' => 'ordered', 'order_number' => '1001'), $answer);
	pg_assert_same(1, $stripe->charged);
	pg_assert_same(array(), array_values(array_intersect(array('alert', 'kept', 'release'), $did)), 'nobody is sent to look for it and no unit is held again');
}

function test_payment_second_try_order_completed_by_another_payment_stays_unclear()
{
	$stripe = new Payment_Second_Try_Stripe();
	$stripe->lose = array('#/confirm$#', '#^GET #');
	$order = payment_second_try_test_order();

	pg_assert_same('unclear', payment_second_try_test_message_first($stripe, $order, $did, 'pi_9Other')['status']);
	pg_assert_true(in_array('alert', $did, true), 'this one may be a second payment');
}

// The website: the receipt, before the staff are told and the stock is marked.
function test_payment_second_try_website_shows_the_receipt_of_an_order_completed_meanwhile()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$asked = strpos($source, "pg_payment_call(\$payment_driver, 'authorize'");
	$receipt = strpos($source, 'pg_payment_unclear_settled(', $asked);

	pg_assert_true($receipt !== false);
	pg_assert_same(1, preg_match('/^[^}]*\$show_receipt\(\);/', substr($source, $receipt, 300)));
	pg_assert_true($receipt < strpos($source, 'pg_payment_unclear_alert(', $asked));
	pg_assert_true($receipt < strpos($source, 'pg_stock_hold_unclear(', $asked));
}
