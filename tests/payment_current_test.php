<?php
/**
 *
 * Pinegrap - Kodpen Web Solution Framework
 *
 * Tests for the rule that money is taken only for the payment an order holds
 * now (includes/fn/payment_current.php): opening a cart lets go of a payment
 * that ran out, a return with another reference takes nothing, a late message
 * never pays the order, and two requests at once leave one payment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
require_once(__DIR__ . '/payment_paypal_test.php');
require_once(__DIR__ . '/payment_stripe_test.php');

// Every shipped driver: the reference the order holds, what the visit kept,
// what is posted back.
function payment_current_test_drivers()
{
	return array(
		'paypal'          => array('5O190127TN364715T', array('paypal_order' => '5O190127TN364715T', 'order_id' => '438', 'amount' => 4714), array()),
		'stripe'          => array('pi_3Abc', array('payment_intent' => 'pi_3Abc', 'order_id' => '438', 'amount' => 4714), array()),
		'iyzico'          => array('iyzico-bank-123456789-1023', array('installment' => 1, 'order_id' => 438), array('conversationId' => '123456789', 'paymentId' => '24680')),
		'pay_with_iyzico' => array('iyzico-page-7c1a', array('token' => '7c1a', 'order_id' => 438), array('token' => '7c1a')),
	);
}

// A shop of one order in memory: the row, the references let go of, the lock.
function payment_current_test_shop($transaction_id, $order = array())
{
	$shop = new stdClass();
	$shop->order = $order + array('id' => '438', 'status' => 'incomplete', 'order_number' => null, 'transaction_id' => $transaction_id, 'payment_method' => 'PayPal Checkout', 'total' => '4714', 'reference_code' => 'AB12CD34EF');
	$shop->let_go = array();
	$shop->locked = '';
	$shop->log = array();
	$shop->io = function ($who, $look = array('success' => true, 'status' => 'none')) use ($shop) {
		return array(
			'now'     => 1761720000,
			'lock'    => function () use ($shop, $who) {
				if (($shop->locked !== '') && ($shop->locked !== $who)) {
					return false;
				}

				$shop->locked = $who;

				return true;
			},
			'unlock'  => function () use ($shop) { $shop->locked = ''; },
			'order'   => function () use ($shop) { return $shop->order; },
			'look'    => function () use ($look) { return pg_payment_answer('look', $look); },
			// As iyzico's does: the reference is off the row before the cart opens.
			'earlier' => function () use ($shop) { $shop->order['transaction_id'] = ''; return array('answer' => null, 'log' => array()); },
			'kept'    => function () { return ''; },
			'keep'    => function () { return true; },
			'log'     => function () {},
			'let_go'  => function ($order) use ($shop) {
				return pg_payment_let_go($order, array(
					'mark'   => function ($id, $reference) use ($shop) { $shop->let_go[] = pg_payment_reference_key($reference); },
					'change' => function ($id, $from, $to) use ($shop) {
						if ($shop->order['transaction_id'] !== $from) {
							return false;
						}

						$shop->order['transaction_id'] = $to;

						return true;
					},
					'held'   => function () use ($shop) { return $shop->order['transaction_id']; },
					'log'    => function ($line) use ($shop) { $shop->log[] = $line; },
				));
			},
		);
	};
	$shop->was = function ($reference) use ($shop) {
		return in_array(pg_payment_reference_key($reference), $shop->let_go, true);
	};

	return $shop;
}

/* ---------------------------------------------------------------------------
   Opening a cart
   --------------------------------------------------------------------------- */

function test_payment_current_opening_a_cart_lets_go_of_the_payment()
{
	foreach (payment_current_test_drivers() + array('paytr' => array('PG438T1761710000', array(), array())) as $driver => $case) {
		foreach (array(array(), array('raw' => array('withdraw' => true))) as $more) {
			$shop = payment_current_test_shop($case[0]);

			pg_assert_same('free', pg_order_under_payment(438, call_user_func($shop->io, 'opener', array('success' => true, 'status' => 'none') + $more), false, true), $driver);
			pg_assert_same('', $shop->order['transaction_id'], $driver . ': the reference is cleared');
			pg_assert_same(array(pg_payment_reference_key($case[0])), $shop->let_go, $driver . ': and kept as let go of');
			pg_assert_same(1, count($shop->log), $driver);
			pg_assert_same('opener', $shop->locked, $driver . ': the lock is held for the opener\'s write');
		}
	}
}

function test_payment_current_a_payment_is_kept_while_nobody_takes_the_cart()
{
	$shop = payment_current_test_shop('pi_3Abc');
	pg_assert_same('free', pg_order_under_payment(438, call_user_func($shop->io, 'buyer'), true));
	pg_assert_same('pi_3Abc', $shop->order['transaction_id'], 'the buyer who signs in');

	$shop->locked = '';
	pg_assert_same('open', pg_order_under_payment(438, call_user_func($shop->io, 'opener', array('success' => true, 'status' => 'waiting')), false, true));
	pg_assert_same(array('pi_3Abc', array()), array($shop->order['transaction_id'], $shop->let_go), 'a payment that may still come');
}

// The order got another payment since it was read (a server that cannot lock).
function test_payment_current_letting_go_never_clears_another_payment()
{
	$io = array('mark' => function () {}, 'change' => function () { return false; }, 'log' => function () {});

	pg_assert_false(pg_payment_let_go(array('id' => 438, 'transaction_id' => 'pi_1'), $io + array('held' => function () { return 'pi_2'; })));
	pg_assert_true(pg_payment_let_go(array('id' => 438, 'transaction_id' => 'pi_1'), $io + array('held' => function () { return ''; })));
	pg_assert_true(pg_payment_let_go(array('id' => 438, 'transaction_id' => ''), array()), 'nothing to let go of');
}

/* ---------------------------------------------------------------------------
   A return
   --------------------------------------------------------------------------- */

function test_payment_current_return_counts_by_its_reference()
{
	foreach (payment_current_test_drivers() as $driver => $case) {
		$reference = pg_payment_return_reference($driver, $case[1], $case[2]);
		$let_go = function ($asked) use ($reference) { return $asked === $reference; };
		$never = function () { return false; };
		$order = array('id' => '438', 'status' => 'incomplete', 'transaction_id' => $case[0], 'total' => '4714');

		pg_assert_true($reference !== '', $driver);
		pg_assert_true(pg_payment_return_stands($order, $reference, $never), $driver . ': the order\'s own');
		// The customer and the contents are the same: only the reference differs.
		pg_assert_false(pg_payment_return_stands(array('transaction_id' => 'pi_other') + $order, $reference, $never), $driver . ': another payment by now');
		pg_assert_false(pg_payment_return_stands(array('transaction_id' => '') + $order, $reference, $let_go), $driver . ': let go of, no new payment yet');
		pg_assert_false(pg_payment_return_stands(array('status' => 'complete', 'transaction_id' => 'X') + $order, $reference, $let_go), $driver . ': paid by another payment');
		pg_assert_false(pg_payment_return_stands(null, $reference, $never), $driver . ': the cart is gone');
		pg_assert_true(pg_payment_return_stands(array('status' => 'complete', 'transaction_id' => '24680') + $order, $reference, $never), $driver . ': its own message was first, the receipt is shown');
		pg_assert_true(pg_payment_return_stands(array('transaction_id' => '') + $order, $reference, $never), $driver . ': a payment the order never wrote down');
	}

	pg_assert_same('seti_1', pg_payment_return_reference('stripe', array('setup_intent' => 'seti_1'), array()));
	pg_assert_same('', pg_payment_return_reference('iyzico', array(), array('conversationId' => array('1'))));
}

// Through the one call every checkout, form fee and deposit makes.
function test_payment_current_no_driver_is_asked_to_take_another_payment()
{
	foreach (array('paypal', 'iyzico') as $driver) {
		$case = payment_current_test_drivers()[$driver];
		$answer = pg_payment_call($driver, 'complete', array(array('id' => '438', 'status' => 'incomplete', 'transaction_id' => 'pi_other', 'total' => '4714'), 4714, $case[2], $case[1]));

		pg_assert_false($answer['success'], $driver);
		pg_assert_true(!empty($answer['raw']['not_current']), $driver . ': refused before the driver');
		pg_assert_same(pg_payment_not_current_sentence(), $answer['error'], $driver);
		pg_assert_same(array(), $answer['state'], $driver . ': no return is waited for');
	}
}

// Stripe takes the money itself: what it took is given back, a step still
// open is cancelled, and no answer is told as one.
function test_payment_current_stripe_gives_back_what_it_took()
{
	$ask = function ($answers) {
		$http = payment_stripe_test_http($answers);

		return pg_payment_answer('complete', pg_payment_not_current_answer('stripe', array('id' => '438', 'transaction_id' => 'pi_2', 'status' => 'incomplete', 'total' => '4714'), 438, 'pi_3Abc', function ($key, $operation, $args) use ($http) {
			pg_assert_same(array('stripe', 'earlier', 'pi_3Abc'), array($key, $operation, $args[0]['transaction_id']));
			$earlier = pg_payment_stripe_earlier_with($args[0], $args[1], payment_stripe_test_settings(), $http);

			return pg_payment_answer('earlier', ($earlier['answer'] !== null) ? $earlier['answer'] : array('success' => true, 'status' => 'none', 'log' => $earlier['log']));
		}));
	};
	$called = function () {
		return array_map(function ($call) { return $call['method'] . ' ' . $call['path']; }, $GLOBALS['payment_stripe_test_calls']);
	};
	$taken = payment_stripe_test_intent(array('latest_charge' => array('amount_refunded' => 0, 'refunded' => false)));

	$answer = $ask(array('GET /v1/payment_intents/pi_3Abc' => array(200, $taken), 'POST /v1/refunds' => array(200, array('id' => 're_1', 'status' => 'succeeded'))));
	pg_assert_false($answer['success']);
	pg_assert_same(pg_payment_not_current_sentence(true), $answer['error']);
	pg_assert_true(in_array('POST /v1/refunds', $called(), true));

	$answer = $ask(array('GET /v1/payment_intents/pi_3Abc' => array(200, payment_stripe_test_intent(array('status' => 'canceled')))));
	pg_assert_same(pg_payment_not_current_sentence(), $answer['error'], 'ended when the cart was opened');
	pg_assert_same(array('GET /v1/payment_intents/pi_3Abc'), $called());

	$answer = $ask(array('GET /v1/payment_intents/pi_3Abc' => array(200, $taken), 'POST /v1/refunds' => array(400, array('error' => array('message' => 'no')))));
	pg_assert_true($answer['unclear'], 'money that stayed there is told to the staff');
	pg_assert_contains('MANUAL REFUND REQUIRED', (string) end($answer['log']));
}

/* ---------------------------------------------------------------------------
   Two requests at once
   --------------------------------------------------------------------------- */

function test_payment_current_two_requests_leave_one_payment()
{
	foreach (payment_current_test_drivers() as $driver => $case) {
		$reference = pg_payment_return_reference($driver, $case[1], $case[2]);

		// The cart is opened first: the return waits for the lock, then finds
		// that the order let go of its payment, before and after a new one.
		$shop = payment_current_test_shop($case[0]);
		$opener = call_user_func($shop->io, 'opener');
		$return = call_user_func($shop->io, 'return');
		pg_assert_same('free', pg_order_under_payment(438, $opener, false, true), $driver);
		pg_assert_false($return['lock'](), $driver . ': the return waits');
		$opener['unlock']();
		pg_assert_true($return['lock'](), $driver);
		pg_assert_false(pg_payment_return_stands($shop->order, $reference, $shop->was), $driver);
		$shop->order['transaction_id'] = 'NEW1';
		pg_assert_false(pg_payment_return_stands($shop->order, $reference, $shop->was), $driver);

		// The return is first: the cart stays closed, then it is ordered.
		$shop = payment_current_test_shop($case[0]);
		$return = call_user_func($shop->io, 'return');
		pg_assert_true($return['lock'](), $driver);
		pg_assert_true(pg_payment_return_stands($shop->order, $reference, $shop->was), $driver);
		pg_assert_same('open', pg_order_under_payment(438, call_user_func($shop->io, 'opener'), false, true), $driver);
		$shop->order = array('status' => 'complete', 'order_number' => '1001') + $shop->order;
		$return['unlock']();
		pg_assert_same('taken', pg_order_under_payment(438, call_user_func($shop->io, 'opener'), false, true), $driver);
		pg_assert_same(array(), $shop->let_go, $driver);
	}
}

// A return or a message decides on the row it reads under the lock.
function test_payment_current_the_lock_comes_before_the_look()
{
	$read = function ($file, $from) {
		$code = pg_test_checkout_source($file);

		return substr($code, (int) strpos($code, $from));
	};

	foreach (array(
		array('includes/fn/payment_current.php', 'function pg_payment_return_hold(', 'pg_payment_order_lock($order_id)', 'SELECT * FROM orders', 'pg_payment_return_stands('),
		array('includes/fn/form_payment_step.php', 'function pg_form_payment_return(', 'pg_payment_order_lock(', 'SELECT * FROM orders', "'complete', array("),
		array('includes/fn/booking_deposit_pay.php', 'function pg_booking_pay_return(', 'pg_payment_order_lock(', 'SELECT * FROM orders', "'complete', array("),
		array('includes/payments/callback.php', '$locked_id = ', 'pg_payment_order_lock($locked_id', 'pg_payment_notify_order($answer)', 'pg_payment_let_go_notified('),
		array('includes/fn/payments.php', 'function pg_payment_return_receipt(', 'pg_payment_return_hold(', 'pg_payment_return_shows_receipt(', 'pg_payment_return_gate('),
		array('submit_order.php', '', 'pg_payment_return_gate(', 'INSERT INTO contacts', 'UPDATE orders'),
	) as $place) {
		$code = $read($place[0], $place[1] === '' ? '<?php' : $place[1]);
		$at = array_map(function ($text) use ($code) { return strpos($code, $text); }, array_slice($place, 2));
		pg_assert_true(!in_array(false, $at, true) && ($at[0] < $at[1]) && ($at[1] < $at[2]), $place[0] . ' ' . $place[1]);
	}
}

/* ---------------------------------------------------------------------------
   A message that comes late
   --------------------------------------------------------------------------- */

function payment_current_test_messages()
{
	$paid = array('success' => true, 'status' => 'paid', 'amount' => 4714, 'installments' => 1, 'log' => array('Payment taken 47.14 TRY'));

	return array(
		'paypal' => $paid + array('transaction_id' => '3C679366HH908993F', 'order_reference' => '438', 'raw' => array('order_id' => '5O190127TN364715T', 'currency' => 'TRY')),
		'stripe' => $paid + array('transaction_id' => 'pi_3Abc', 'order_reference' => '438', 'raw' => array('reference_code' => 'AB12CD34EF', 'currency' => 'TRY')),
		'paytr'  => $paid + array('transaction_id' => 'PG438T1761710000', 'order_reference' => 'PG438T1761710000', 'raw' => array('attempt_order_id' => 438, 'attempt_at' => 1761710000, 'attempt_marked' => true, 'currency' => 'TRY')),
	);
}

function test_payment_current_a_late_message_gives_the_money_back_once()
{
	foreach (payment_current_test_messages() as $driver => $answer) {
		$answer = pg_payment_answer('notify', $answer);

		foreach (array('no payment yet' => array('transaction_id' => ''), 'a new payment' => array('transaction_id' => 'NEW1'), 'ordered' => array('transaction_id' => 'NEW1', 'status' => 'complete', 'order_number' => '1001'), 'gone' => null) as $label => $changes) {
			$order = is_array($changes) ? $changes + array('id' => '438', 'status' => 'incomplete', 'total' => '4714', 'reference_code' => 'AB12CD34EF') : null;
			$row = array('id' => 7, 'order_id' => 438, 'payment_id' => PG_PAYMENT_LET_GO);
			$did = array();
			$io = array(
				'can'     => function ($key, $operation) { return pg_payment_can($key, $operation); },
				'call'    => function ($key, $operation, $args) use (&$did) {
					$did[] = array($operation, $args[0]['transaction_id']);

					return pg_payment_answer($operation, array('success' => true, 'status' => ($operation === 'cancel') ? 'cancelled' : 'refunded', 'amount' => 4714));
				},
				'settled' => function () use (&$row) { $row['payment_id'] = PG_PAYMENT_LET_GO_SETTLED; },
			);
			$outcome = pg_payment_let_go_notified($driver, $answer, $row, $order, $io);

			pg_assert_same(array(false, false, 200), array($outcome['complete'], $outcome['mark_paid'], $outcome['http']), $driver . ' ' . $label);
			pg_assert_same(array(array(($driver === 'paytr') ? 'refund' : 'cancel', $answer['transaction_id'])), $did, $driver . ' ' . $label);
			pg_assert_same(1, count($outcome['log']), $driver . ' ' . $label . ': one line');
			pg_assert_same($outcome['log'][0], $outcome['alert'], $driver . ' ' . $label);

			$again = pg_payment_let_go_notified($driver, $answer, $row, $order, $io);
			pg_assert_same(array('nothing', '', 1), array($again['status'], $again['alert'], count($did)), $driver . ' ' . $label . ': sent again');
		}
	}
}

function test_payment_current_money_that_stays_is_told()
{
	$answer = pg_payment_answer('notify', payment_current_test_messages()['stripe']);
	$row = array('id' => 7, 'order_id' => 438, 'payment_id' => PG_PAYMENT_LET_GO);
	$ask = function ($back, $answer, $can = true) use ($row) {
		return pg_payment_let_go_notified('stripe', $answer, $row, null, array(
			'can' => function () use ($can) { return $can; }, 'settled' => function () {},
			'call' => function ($key, $operation) use ($back) { return pg_payment_answer($operation, $back); },
		));
	};

	pg_assert_contains('MANUAL REFUND REQUIRED', $ask(pg_payment_failure('no balance'), $answer)['alert']);
	pg_assert_contains('no balance', $ask(pg_payment_failure('no balance'), $answer)['alert']);
	pg_assert_contains('MANUAL REFUND REQUIRED', $ask(array(), $answer, false)['alert'], 'a driver that cannot');
	pg_assert_contains('No clear answer', $ask(pg_payment_unclear('timed out'), $answer)['alert']);

	// The refund's own message, a refusal and a saved card ask for nothing; a
	// dispute has a last day.
	foreach (array('refunded', 'cancelled', 'saved') as $status) {
		pg_assert_same('nothing', $ask(array(), array('status' => $status) + $answer)['status'], $status);
	}

	$dispute = array('status' => 'pending', 'raw' => array('dispute' => 'dp_1')) + $answer;
	pg_assert_same('alerted', $ask(array(), $dispute)['status']);
}

function test_payment_current_which_message_was_let_go_of()
{
	$messages = array_map(function ($answer) { return pg_payment_answer('notify', $answer); }, payment_current_test_messages());
	$order = function ($transaction_id) { return array('id' => '438', 'status' => 'incomplete', 'transaction_id' => $transaction_id); };
	$io = function ($let_go, $since = 0, $started = 'yes') {
		return array(
			'row'     => function ($references) use ($let_go) { return array_intersect($references, $let_go) ? array('id' => 7) : null; },
			'since'   => function ($order_id, $at) use ($since) { return $since > $at; },
			'started' => function () use ($started) { return $started; },
		);
	};

	pg_assert_same(7, pg_payment_let_go_find($messages['paypal'], $order(''), $io(array('5O190127TN364715T')))['id'], 'a capture by its PayPal order');
	pg_assert_same(7, pg_payment_let_go_find($messages['stripe'], $order('pi_2'), $io(array('pi_3Abc')))['id']);
	pg_assert_same(null, pg_payment_let_go_find($messages['stripe'], $order('pi_3Abc'), $io(array())), 'the order\'s own');
	pg_assert_same(null, pg_payment_let_go_find($messages['stripe'], $order(''), $io(array())), 'a payment the order never wrote down');

	// PayTR: an attempt before the one the order let go of went with it; the
	// same buyer's earlier attempt still pays the order.
	$found = pg_payment_let_go_find($messages['paytr'], $order('PG438T1761719000'), $io(array(), 1761715000));
	pg_assert_same(array(0, 438, 'PG438T1761710000'), array($found['id'], $found['order_id'], $found['conversation_id']));
	pg_assert_same(null, pg_payment_let_go_find($messages['paytr'], $order('PG438T1761719000'), $io(array())), 'nobody opened the cart');
	pg_assert_same(null, pg_payment_let_go_find($messages['paytr'], $order(''), $io(array(), 1761715000, 'no')), 'another shop\'s');
}
