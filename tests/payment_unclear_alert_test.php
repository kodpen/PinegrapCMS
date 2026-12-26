<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the operations alert of a payment the service never answered at
 * the checkout (submit_order.php, pg_payment_unclear_*() in
 * includes/fn/payments.php): which answers raise it, what it says, that one
 * payment is told once, and that nothing of the card reaches it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A service that does not answer: the driver's HTTP layer throws, with what
// was sent in its message.
function pg_payment_pgsilent_authorize($order, $amount, $payment)
{
	throw new \RuntimeException('timed out sending ' . json_encode($payment));
}

function pg_payment_pgsilent_complete($order, $amount, $request, $state)
{
	throw new \RuntimeException('timed out');
}

function pg_payment_pgsilent_capabilities()
{
	return array();
}

function payment_unclear_alert_test_register()
{
	static $done = false;

	if (!$done) {
		$done = true;
		pg_payment_driver_register('pgsilent', array('label' => 'Silent Pay', 'kind' => 'redirect', 'method' => 'Pay With Silent', 'file' => __FILE__));
	}
}

// Runs the alert against stand-in reads and collects what would be sent.
function payment_unclear_alert_test_run($line, $order, $return, $now_order, array $told, array &$sent, $number_taken = false)
{
	return pg_payment_unclear_alert($line, $order, $return, array(
		'order' => function ($id) use ($now_order) {
			return $now_order;
		},
		'told'  => function () use ($told) {
			return $told;
		},
		'number_taken' => function ($id) use ($number_taken) {
			return $number_taken;
		},
		'alert' => function ($code, $detail, $subject) use (&$sent) {
			$sent[] = array($code, $detail, $subject);

			return array('sent' => true);
		},
	));
}

// A payment call that got no answer names the service and the order, for the
// two steps of the checkout, and never what was sent.
function test_payment_unclear_line_of_a_service_that_does_not_answer()
{
	payment_unclear_alert_test_register();

	$order = array('id' => '438');
	$card = array('card_number' => '4242424242424242', 'card_verification_number' => '987');

	foreach (array('authorize' => array($order, 1000, $card), 'complete' => array($order, 1000, array(), array())) as $operation => $args) {
		$answer = pg_payment_call('pgsilent', $operation, $args);

		pg_assert_true($answer['unclear'], $operation);

		$line = pg_payment_unclear_line('pgsilent', 438, $answer);

		pg_assert_contains('Silent Pay', $line, $operation);
		pg_assert_contains('#438', $line, $operation);
		pg_assert_same(false, strpos($line, '4242'), 'no card number');
		pg_assert_same(false, strpos($line, '987'), 'no security code');
	}
}

// The driver's own line is used; one about an earlier payment stands before it.
function test_payment_unclear_line_is_the_drivers_last()
{
	$answer = pg_payment_answer('authorize', array('success' => false, 'unclear' => true, 'error' => 'x', 'log' => array('Earlier payment cancelled.', 'Stripe did not answer order #438.')));

	pg_assert_same('Stripe did not answer order #438.', pg_payment_unclear_line('stripe', 438, $answer));
}

// A refusal and a success are not unclear.
function test_payment_unclear_line_only_of_an_unclear_answer()
{
	pg_assert_same('', pg_payment_unclear_line('stripe', 438, pg_payment_answer('authorize', array('success' => false, 'error' => 'Declined', 'log' => array('Declined.')))));
	pg_assert_same('', pg_payment_unclear_line('stripe', 438, pg_payment_answer('authorize', array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 1000))));
}

// One alert, kept apart by order: another order's payment is told the same day.
function test_payment_unclear_alert_is_the_orders_own()
{
	$sent = array();
	$incomplete = array('status' => 'incomplete', 'transaction_id' => '');

	pg_assert_true(payment_unclear_alert_test_run('Line #438.', array('id' => '438'), false, $incomplete, array(), $sent));
	pg_assert_true(payment_unclear_alert_test_run('Line #439.', array('id' => '439'), false, $incomplete, array('Line #438.'), $sent));

	pg_assert_same(array(
		array('payment_notice', 'Line #438.', 'order_438'),
		array('payment_notice', 'Line #439.', 'order_439'),
	), $sent);
	pg_assert_true(pg_ops_alert_key('payment_notice', 'order_438') !== pg_ops_alert_key('payment_notice', 'order_439'));
	pg_assert_true(isset(pg_ops_alert_codes()['payment_notice']));
}

// The payment callback names the order the same way, so the two hold each
// other back for one order and never for another.
function test_payment_unclear_alert_shares_the_callbacks_subject()
{
	pg_assert_same('order_438', pg_payment_alert_subject('438'));

	$callback = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

	pg_assert_contains("pg_ops_alert('payment_notice', \$outcome['alert'], pg_payment_notify_alert_subject(\$outcome, \$answer, \$order));", $callback);
	require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
	pg_assert_same('order_438', pg_payment_notify_alert_subject(array(), array('transaction_id' => 'pi_1', 'raw' => array()), array('id' => '438')));
}

// The service's own message was told while the checkout waited: not again.
function test_payment_unclear_alert_not_after_the_callbacks()
{
	$sent = array();
	$incomplete = array('status' => 'incomplete', 'transaction_id' => '');

	pg_assert_false(payment_unclear_alert_test_run('Line #438.', array('id' => '438'), false, $incomplete, array('Stripe reports pi_1 for order #438, which is still incomplete'), $sent));
	pg_assert_same(array(), $sent);

	pg_assert_true(pg_payment_notice_names_order(array('a', 'for order #438.'), 438));
	pg_assert_false(pg_payment_notice_names_order(array('for order #4381, and #1438'), 438));
	pg_assert_false(pg_payment_notice_names_order(array(), 438));
	pg_assert_false(pg_payment_notice_names_order(array('order #0'), 0));
}

// The service's message completed the order with the payment the visitor went
// away with: nothing is left to check. Any other completion does not say what
// became of this payment.
function test_payment_unclear_alert_not_for_a_settled_payment()
{
	$order = array('id' => '438', 'status' => 'incomplete', 'transaction_id' => 'pi_1');

	foreach (array('complete', 'exported') as $status) {
		pg_assert_true(pg_payment_unclear_settled($order, true, array('status' => $status, 'transaction_id' => 'pi_1')), $status);
	}

	pg_assert_false(pg_payment_unclear_settled($order, true, array('status' => 'incomplete', 'transaction_id' => 'pi_1')), 'still open');
	pg_assert_false(pg_payment_unclear_settled($order, true, array('status' => 'cancelled', 'transaction_id' => 'pi_1')), 'cancelled');
	pg_assert_false(pg_payment_unclear_settled($order, true, array('status' => 'complete', 'transaction_id' => 'pi_2')), 'another payment');
	pg_assert_false(pg_payment_unclear_settled($order, false, array('status' => 'complete', 'transaction_id' => 'pi_1')), 'a new payment');
	pg_assert_false(pg_payment_unclear_settled(array('id' => '438', 'transaction_id' => ''), true, array('status' => 'complete', 'transaction_id' => '')), 'no payment kept');
	pg_assert_false(pg_payment_unclear_settled($order, true, null), 'order not read');

	$sent = array();
	pg_assert_false(payment_unclear_alert_test_run('Line #438.', $order, true, array('status' => 'complete', 'transaction_id' => 'pi_1'), array(), $sent));
	pg_assert_false(payment_unclear_alert_test_run('', $order, false, $order, array(), $sent), 'a clear answer');
	pg_assert_same(array(), $sent);
}

// The checkout writes the line and raises the alert before it sends the
// visitor back.
function test_payment_unclear_alert_in_the_checkout()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$call = strpos($source, "pg_payment_call(\$payment_driver, 'authorize'");
	$line = strpos($source, '$payment_unclear_line = pg_payment_unclear_line(', (int) $call);
	$log = strpos($source, "foreach (\$payment_answer['log'] as \$payment_log_line)", (int) $call);
	$alert = strpos($source, 'pg_payment_unclear_alert($payment_unclear_line, $payment_order, $payment_return)', (int) $call);
	$back = strpos($source, "if (!\$payment_answer['success'])", (int) $call);

	pg_assert_true(($call !== false) && ($line > $call) && ($log > $line) && ($alert > $log) && ($back > $alert));
}

// A message names a placed order by its order number, which can be the row id
// of the order at the checkout: that alert says nothing about this one.
function test_payment_unclear_alert_not_held_by_another_orders_number()
{
	$order = array('id' => '1535', 'transaction_id' => 'pi_9');
	$told = array('Stripe reports a dispute of 10.00 USD on payment pi_1 (reason: fraudulent) for order #1535. The order was not changed.');
	$sent = array();

	pg_assert_true(payment_unclear_alert_test_run('No answer for order #1535.', $order, false, null, $told, $sent, true), 'order number 1535 is another order');
	pg_assert_same(1, count($sent));
	pg_assert_true(!payment_unclear_alert_test_run('No answer for order #1535.', $order, false, null, $told, $sent, false), 'its own alert was told');
	pg_assert_same(1, count($sent));
}
