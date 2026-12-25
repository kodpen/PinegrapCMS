<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a PayTR payment made in an earlier attempt of the same order
 * (includes/payments/paytr.php, includes/payments/callback.php): the visitor
 * opened the payment frame twice and paid in the first, whose merchant_oid
 * the order no longer keeps. The order is found by the "PG<id>T" prefix and
 * completed when the payment is for its total, in its currency.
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
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

function payment_paytr_earlier_test_answer($changes = array())
{
	$post = array_merge(array(
		'merchant_oid'   => 'PG42T1761720000',
		'status'         => 'success',
		'total_amount'   => '12350',
		'payment_amount' => '12350',
		'currency'       => 'TL',
		'test_mode'      => '0',
		'payment_type'   => 'card',
	), $changes);
	$post['hash'] = pg_payment_paytr_callback_hash($post, 'KEYkey', 'SALTsalt');
	$settings = array('merchant_id' => '123456', 'merchant_key' => 'KEYkey', 'merchant_salt' => 'SALTsalt');

	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(http_build_query($post), $settings));
	$answer['raw']['attempt_started'] = 'yes';

	return $answer;
}

// The order keeps the later attempt's merchant_oid.
function payment_paytr_earlier_test_order($changes = array())
{
	return array_merge(array('id' => '42', 'status' => 'incomplete', 'transaction_id' => 'PG42T1761730000', 'payment_method' => 'PayTR', 'total' => '12350', 'paid_at' => 0), $changes);
}

// The notification names the order its merchant_oid was made for, so the
// order can be found when it keeps another attempt's id.
function test_payment_paytr_earlier_attempt_names_its_order()
{
	pg_assert_same(42, pg_payment_notify_attempt_order_id(payment_paytr_earlier_test_answer()));
	pg_assert_same(0, pg_payment_notify_attempt_order_id(array('transaction_id' => 'pi_3Abc', 'raw' => array())), 'another driver');
	pg_assert_same(0, pg_payment_notify_attempt_order_id(array('raw' => array('attempt_order_id' => '42'))), 'not an integer');
}

// Paid in the first frame, for the order's total: the order completes.
function test_payment_paytr_earlier_attempt_completes_the_order()
{
	$answer = payment_paytr_earlier_test_answer();
	$outcome = pg_payment_notify_outcome('paytr', $answer, payment_paytr_earlier_test_order(), 'TRY');

	pg_assert_same('complete', $outcome['status']);
	pg_assert_true($outcome['complete']);
	pg_assert_same('OK', pg_payment_callback_reply($answer, $outcome));
}

// Anything that does not match completes nothing; the store is told.
function test_payment_paytr_earlier_attempt_that_does_not_match()
{
	$answer = payment_paytr_earlier_test_answer();

	pg_assert_same('alerted', pg_payment_notify_outcome('paytr', $answer, payment_paytr_earlier_test_order(array('total' => '12000')), 'TRY')['status'], 'another amount');
	pg_assert_same('alerted', pg_payment_notify_outcome('paytr', $answer, payment_paytr_earlier_test_order(), 'EUR')['status'], 'another currency');
	pg_assert_same('unknown_order', pg_payment_notify_outcome('paytr', $answer, payment_paytr_earlier_test_order(array('id' => '43')), 'TRY')['status'], 'another order');
	pg_assert_same('alerted', pg_payment_notify_outcome('paytr', $answer, payment_paytr_earlier_test_order(array('status' => 'complete')), 'TRY')['status'], 'already completed');
	pg_assert_same('alerted', pg_payment_notify_outcome('paytr', $answer, payment_paytr_earlier_test_order(array('status' => 'cancelled')), 'TRY')['status'], 'cancelled');
}

// What the callback does with a paid attempt of order 42: "completes", or
// "back" when its money goes back. $let_go_at is when the order let go of a
// payment, null for never.
function payment_paytr_earlier_test_settled($attempt_at, $order, $let_go_at)
{
	$answer = payment_paytr_earlier_test_answer(array('merchant_oid' => 'PG42T' . $attempt_at));
	$found = pg_payment_let_go_find($answer, $order, array(
		'row'     => function () { return null; },
		'started' => function () { return 'yes'; },
		'since'   => function ($order_id, $since) use ($let_go_at) { return ($order_id === 42) && ($let_go_at !== null) && ($let_go_at > $since); },
	));

	return ($found !== null) ? 'back' : (pg_payment_notify_outcome('paytr', $answer, $order, 'TRY')['complete'] ? 'completes' : 'nothing');
}

// Every attempt since the cart was last opened is one run: any of them pays
// the order while it holds one of them, for its total, in its currency.
function test_payment_paytr_an_attempt_of_the_same_run_completes_the_order()
{
	$order = payment_paytr_earlier_test_order();

	pg_assert_same('completes', payment_paytr_earlier_test_settled(1761720000, $order, null), 'nobody opened the cart');
	pg_assert_same('completes', payment_paytr_earlier_test_settled(1761720000, $order, 1761710000), 'the cart was opened before this run');
	pg_assert_same('nothing', payment_paytr_earlier_test_settled(1761720000, array('total' => '12000') + $order, null), 'another amount');
}

// Once the order let go, no attempt of the run before pays it, though the
// buyer who opened the cart is the one who started them.
function test_payment_paytr_no_attempt_before_a_let_go_completes_the_order()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

	foreach (array('somebody else' => false, 'the buyer' => true) as $who => $mine) {
		$order = payment_paytr_earlier_test_order(array('order_number' => null));
		$let_go = array();

		pg_assert_same('free', pg_order_under_payment(42, array(
			'now'    => 1761733000,
			'lock'   => function () { return true; },
			'unlock' => function () {},
			'order'  => function () use (&$order) { return $order; },
			'look'   => function () { return pg_payment_answer('look', array('success' => true, 'status' => 'none')); },
			'kept'   => function () { return ''; },
			'keep'   => function () { return true; },
			'mine'   => function () use ($mine) { return $mine; },
			'let_go' => function ($held) use (&$order, &$let_go) { $let_go[] = $held['transaction_id']; $order['transaction_id'] = ''; return true; },
		), false, true), $who);
		pg_assert_same(array('PG42T1761730000'), $let_go, $who);

		foreach (array('no new attempt' => '', 'a new attempt' => 'PG42T1761740000') as $label => $held) {
			foreach (array(1761720000, 1761730000) as $attempt_at) {
				pg_assert_same('back', payment_paytr_earlier_test_settled($attempt_at, array('transaction_id' => $held) + $order, 1761733000), $who . ', ' . $label);
			}
		}

		pg_assert_same('completes', payment_paytr_earlier_test_settled(1761740000, array('transaction_id' => 'PG42T1761741000') + $order, 1761733000), $who . ': an attempt of the new run');
	}
}
