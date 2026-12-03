<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what payment_callback.php does with a refund a payment service
 * reports (includes/payments/callback.php pg_payment_notify_outcome()): a
 * refund the order already records (the order screen's own, a return's) is
 * acknowledged without an alert; one for more than the order records, or on
 * an order that records none, still alerts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

// Stripe's charge.refunded answer: amount is the charge's amount_refunded,
// everything refunded so far, in hundredths.
function payment_callback_refund_test_answer($amount)
{
	return array(
		'success'         => true,
		'status'          => 'refunded',
		'transaction_id'  => 'pi_3Abc',
		'order_reference' => '438',
		'amount'          => $amount,
		'installments'    => 0,
		'log'             => array('Stripe reports that 500.00 TRY of payment pi_3Abc was refunded on Stripe'),
		'raw'             => array('currency' => 'TRY'),
	);
}

function payment_callback_refund_test_order($refunded, $changes = array())
{
	return $changes + array('id' => '438', 'status' => 'cancelled', 'transaction_id' => 'pi_3Abc', 'payment_method' => 'Credit/Debit Card', 'total' => '50000', 'paid_at' => '1761600000', 'refunded_amount' => $refunded);
}

// The order screen refunded the whole order (cancelled, refunded_amount =
// total), then Stripe's message for the same amount arrives.
function test_payment_callback_refund_equal_to_the_recorded_refund_is_known()
{
	$outcome = pg_payment_notify_outcome('stripe', payment_callback_refund_test_answer(50000), payment_callback_refund_test_order('50000'), 'TRY');

	pg_assert_same('nothing', $outcome['status']);
	pg_assert_same(200, $outcome['http']);
	pg_assert_same('', $outcome['alert'], 'no alert');
	pg_assert_false($outcome['mark_paid']);
	pg_assert_false($outcome['complete']);
	pg_assert_same(
		array('Stripe reports that 500.00 TRY of payment pi_3Abc was refunded on Stripe for order #438. The order already records this refund: the store made it itself. The order was not changed.'),
		$outcome['log']
	);
}

// A part refunded from the screen twice: the first message (cumulative 100)
// arrives after both are recorded (300), and so does the second (300).
function test_payment_callback_refund_below_the_recorded_refund_is_known()
{
	foreach (array(10000, 30000) as $amount) {
		$outcome = pg_payment_notify_outcome('stripe', payment_callback_refund_test_answer($amount), payment_callback_refund_test_order(30000, array('status' => 'complete')), 'TRY');

		pg_assert_same('nothing', $outcome['status'], (string) $amount);
		pg_assert_same('', $outcome['alert'], (string) $amount);
		pg_assert_same(1, count($outcome['log']), (string) $amount . ': a log line');
	}
}

// More than the order records: a refund made on Stripe's own screen.
function test_payment_callback_refund_above_the_recorded_refund_alerts()
{
	$outcome = pg_payment_notify_outcome('stripe', payment_callback_refund_test_answer(40000), payment_callback_refund_test_order('30000', array('status' => 'complete')), 'TRY');

	pg_assert_same('alerted', $outcome['status']);
	pg_assert_same(200, $outcome['http']);
	pg_assert_same(
		'Stripe reports that 500.00 TRY of payment pi_3Abc was refunded on Stripe for order #438. The order was not changed.',
		$outcome['alert']
	);
	pg_assert_same(array($outcome['alert']), $outcome['log']);
}

// An order that records no refund, or a site before the column (the order
// row has no refunded_amount), or a message with no amount: alerted.
function test_payment_callback_refund_unknown_to_the_order_alerts()
{
	$cases = array(
		'refunded_amount 0'  => array(payment_callback_refund_test_answer(50000), payment_callback_refund_test_order(0, array('status' => 'complete'))),
		'refunded_amount 0, amount 0' => array(payment_callback_refund_test_answer(0), payment_callback_refund_test_order('0', array('status' => 'complete'))),
		'no column'          => array(payment_callback_refund_test_answer(50000), array('id' => '438', 'status' => 'complete', 'transaction_id' => 'pi_3Abc', 'total' => '50000')),
		'no amount'          => array(payment_callback_refund_test_answer(null), payment_callback_refund_test_order('50000')),
		'refunded_amount NULL' => array(payment_callback_refund_test_answer(100), payment_callback_refund_test_order(null, array('status' => 'complete'))),
	);

	foreach ($cases as $case => $args) {
		$outcome = pg_payment_notify_outcome('stripe', $args[0], $args[1], 'TRY');

		pg_assert_same('alerted', $outcome['status'], $case);
		pg_assert_true($outcome['alert'] !== '', $case);
	}
}

// Any driver whose notify() answers refunded, not only Stripe.
function test_payment_callback_refund_known_for_any_driver()
{
	$answer = array('status' => 'refunded', 'transaction_id' => '3C679366HH908993F', 'order_reference' => '3C679366HH908993F', 'log' => array('PayPal reports a refund of 20.00 EUR')) + payment_callback_refund_test_answer(2000);
	$order = array('id' => '440', 'status' => 'complete', 'transaction_id' => '3C679366HH908993F', 'total' => '2000', 'refunded_amount' => '2000');

	$outcome = pg_payment_notify_outcome('paypal', $answer, $order, 'EUR');
	pg_assert_same('nothing', $outcome['status']);
	pg_assert_same('', $outcome['alert']);
}

// A dispute or a cancellation of a placed order still alerts, whatever the
// order records as refunded.
function test_payment_callback_refund_rule_leaves_other_answers_alone()
{
	foreach (array('pending', 'cancelled') as $status) {
		$answer = array('status' => $status) + payment_callback_refund_test_answer(10000);
		$outcome = pg_payment_notify_outcome('stripe', $answer, payment_callback_refund_test_order('50000', array('status' => 'complete')), 'TRY');

		pg_assert_same('alerted', $outcome['status'], $status);
	}
}

// The cancellation voided the payment itself (process_order_cancellation(),
// the driver's cancel()): refund_status 'refunded' with the service's
// reference, refunded_amount untouched. Stripe's message for the whole charge
// is that refund: known up to the order's total.
function test_payment_callback_refund_of_the_cancellation_void_is_known()
{
	$order = payment_callback_refund_test_order('0', array('refund_status' => 'refunded', 'refund_reference' => 're_3Abc'));

	foreach (array(50000, 20000) as $amount) {
		$outcome = pg_payment_notify_outcome('stripe', payment_callback_refund_test_answer($amount), $order, 'TRY');

		pg_assert_same('nothing', $outcome['status'], (string) $amount);
		pg_assert_same('', $outcome['alert'], (string) $amount);
	}

	pg_assert_true(pg_payment_notify_refund_known(payment_callback_refund_test_answer(50000), payment_callback_refund_test_order(null, array('refund_status' => 'refunded', 'refund_reference' => 're_3Abc'))), 'refunded_amount NULL');
}

// What does not count as the cancellation's void: more than the total, an
// order not cancelled, a refund status other than refunded, no reference, or
// a store credit refund (the money went back as credit, not to the card).
function test_payment_callback_refund_not_the_cancellation_void_alerts()
{
	$void = array('refund_status' => 'refunded', 'refund_reference' => 're_3Abc');
	$cases = array(
		'above the total' => array(50001, $void),
		'not cancelled'   => array(50000, array('status' => 'complete') + $void),
		'manual required' => array(50000, array('refund_status' => 'manual_required') + $void),
		'failed'          => array(50000, array('refund_status' => 'failed') + $void),
		'no reference'    => array(50000, array('refund_reference' => '') + $void),
		'store credit'    => array(50000, array('refund_reference' => 'store_credit:12') + $void),
		'no columns'      => array(50000, array()),
	);

	foreach ($cases as $label => $case) {
		$outcome = pg_payment_notify_outcome('stripe', payment_callback_refund_test_answer($case[0]), payment_callback_refund_test_order('0', $case[1]), 'TRY');

		pg_assert_same('alerted', $outcome['status'], $label);
		pg_assert_true($outcome['alert'] !== '', $label . ': alert');
	}
}
