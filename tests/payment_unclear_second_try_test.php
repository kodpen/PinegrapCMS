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

require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/paypal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_order_payment.php');

/**
 * Stripe with a memory. 'lose' answers are dropped after the work is done,
 * 'refuse' declines the card, 'change' alters what an intent is answered with.
 */
class Payment_Second_Try_Stripe
{
	public $intents = array();
	public $by_key = array();
	public $charged = 0;
	public $lose = array();
	public $refuse = false;
	public $change = array();

	public function http()
	{
		return function ($secret, $method, $path, $params, $key) {
			$body = $this->answer($method, $path, $params, $key);

			foreach ($this->lose as $lost) {
				if (preg_match($lost, $method . ' ' . $path) === 1) {
					return array('status' => 0, 'body' => null, 'error' => 'Operation timed out');
				}
			}

			return array('status' => ($body === null) ? 404 : 200, 'body' => $body, 'error' => '');
		};
	}

	private function answer($method, $path, $params, $key)
	{
		if (($method === 'POST') && ($path === '/v1/payment_intents')) {
			if (($key !== '') && isset($this->by_key[$key])) {
				return $this->intents[$this->by_key[$key]];
			}

			$id = 'pi_' . (count($this->intents) + 1) . 'Made';
			$this->by_key[$key] = $id;
			$this->intents[$id] = payment_stripe_test_intent(array('id' => $id, 'amount' => $params['amount'], 'status' => 'requires_payment_method', 'metadata' => $params['metadata']));

			if (!empty($params['confirm'])) {
				$this->confirm($id);
			}

			return $this->intents[$id];
		}

		if (preg_match('#^/v1/payment_intents/(pi_\w+)(/confirm|/cancel)?$#', $path, $part) !== 1 || !isset($this->intents[$part[1]])) {
			return null;
		}

		if (($part[2] ?? '') === '/confirm') {
			$this->confirm($part[1]);
		} elseif (($part[2] ?? '') === '/cancel') {
			$this->intents[$part[1]]['status'] = 'canceled';
		}

		return $this->intents[$part[1]];
	}

	private function confirm($id)
	{
		if ($this->intents[$id]['status'] === 'succeeded') {
			return;
		}

		if ($this->refuse) {
			$this->intents[$id]['last_payment_error'] = array('type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'declined');

			return;
		}

		$this->charged++;
		$this->intents[$id] = $this->change + array('status' => 'succeeded', 'latest_charge' => array('id' => 'ch_1', 'refunded' => false, 'amount_refunded' => 0)) + $this->intents[$id];
	}
}

// One confirm over the storefront API; $order is the row it reads and writes.
function payment_second_try_test_pay($stripe, &$order, $token, &$did)
{
	$did = array();
	$note = function ($what) use (&$did) {
		return function () use (&$did, $what) { $did[] = $what; return true; };
	};

	return pg_api_order_pay(438, array(
		'method' => 'Credit/Debit Card', 'driver' => 'stripe', 'totals' => array('total' => 4714), 'acceptance' => '', 'address' => '', 'token' => $token,
		'return_to' => '', 'app_id' => 7, 'customer_id' => 0,
	), array(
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
	$stripe->lose = array('#^POST /v1/payment_intents#');
	$first = payment_second_try_test_pay($stripe, $order, 'ctoken_1First', $did);

	pg_assert_same('unclear', $first['status']);
	pg_assert_false(in_array('release', $did, true), 'the units stay held');

	$stripe->lose = array();
	payment_second_try_test_pay($stripe, $order, 'ctoken_2Second', $did);
	pg_assert_same(1, $stripe->charged, 'a new card token is no new payment');
}

function test_payment_second_try_waits_while_the_service_does_not_say()
{
	$stripe = new Payment_Second_Try_Stripe();
	$order = payment_second_try_test_order();
	$stripe->lose = array('#^POST /v1/payment_intents#', '#^GET #');
	payment_second_try_test_pay($stripe, $order, 'ctoken_1First', $did);
	$second = payment_second_try_test_pay($stripe, $order, 'ctoken_2Second', $did);

	pg_assert_same('unclear', $second['status']);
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
