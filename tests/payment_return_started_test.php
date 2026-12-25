<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a return from a payment page belongs to a payment
 * this visit started for this order (includes/fn/payments.php
 * pg_payment_return_started(), pg_payment_return_gate()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function payment_return_started_test_find($conversation_id)
{
	return ($conversation_id === 'conv7') ? array('id' => 1, 'order_id' => '7', 'payment_id' => '') : null;
}

function test_payment_return_of_a_started_payment_goes_on()
{
	foreach (array(
		'stripe_return'          => array('stripe' => array('payment_intent' => 'pi_1', 'order_id' => '7', 'amount' => 100)),
		'paypal_return'          => array('paypal' => array('paypal_order' => 'P1', 'order_id' => '7', 'amount' => 100)),
		'pay_with_iyzico_return' => array('pay_with_iyzico' => array('token' => 't', 'order_id' => 7, 'base_total_cents' => 100)),
	) as $mode => $states) {
		pg_assert_true(pg_payment_return_started($mode, array('order_id' => 7, 'payment_state' => $states), array()), $mode);
		pg_assert_true(pg_payment_return_started($mode, array('order_id' => '7', 'payment_state' => $states), array()), $mode . ', the order id as text');
		pg_assert_false(pg_payment_return_started($mode, array('order_id' => 8, 'payment_state' => $states), array()), $mode . ', another order');
		pg_assert_false(pg_payment_return_started($mode, array('payment_state' => $states), array()), $mode . ', no order');
		pg_assert_false(pg_payment_return_started($mode, array('order_id' => 7), array()), $mode . ', no started payment');
		pg_assert_false(pg_payment_return_started($mode, null, array()), $mode . ', an empty visit');
	}

	pg_assert_false(pg_payment_return_started('stripe_return', array('order_id' => 7, 'payment_state' => array('paypal' => array('order_id' => 7))), array()), 'started at another service');
	pg_assert_false(pg_payment_return_started('stripe_return', array('order_id' => 7, 'payment_state' => array('stripe' => array('amount' => 1))), array()), 'a state that names no order');

	foreach (array('', 'nosuch_return', 'paytr_return', array('stripe_return')) as $mode) {
		pg_assert_false(pg_payment_return_started($mode, array('order_id' => 7, 'payment_state' => array('stripe' => array('order_id' => 7))), array()), 'no driver returns so');
	}
}

function test_payment_return_from_the_banks_page_is_known_by_its_row()
{
	$mode = 'iyzipay_threedsecure_return';
	$find = 'payment_return_started_test_find';

	pg_assert_true(pg_payment_return_started($mode, array('order_id' => 7, 'payment_state' => array('iyzico' => array('installment' => 1))), array('conversationId' => 'conv7'), $find), 'the return');
	pg_assert_true(pg_payment_return_started($mode, array('order_id' => 7), array('conversationId' => 'conv7'), $find), 'the other of two pages opened for the order');
	pg_assert_false(pg_payment_return_started($mode, array('order_id' => 8), array('conversationId' => 'conv7'), $find), 'another order');
	pg_assert_false(pg_payment_return_started($mode, array('order_id' => 7), array('conversationId' => 'conv9'), $find), 'no such payment');
	pg_assert_false(pg_payment_return_started($mode, array('order_id' => 7, 'payment_state' => array('iyzico' => array('installment' => 1, 'order_id' => 7))), array(), $find), 'no conversation posted');
	pg_assert_false(pg_payment_return_started($mode, array('order_id' => 7), array('conversationId' => array('conv7')), $find), 'a conversation sent as a list');
}

function test_payment_return_of_a_payment_started_before_the_update()
{
	$earlier = array('order_id' => 7, 'pay_with_iyzico_token' => 't', 'pay_with_iyzico_order_id' => 7);

	pg_assert_true(pg_payment_return_started('pay_with_iyzico_return', $earlier, array()), 'the earlier keys');
	pg_assert_false(pg_payment_return_started('pay_with_iyzico_return', array('order_id' => 8) + $earlier, array()), 'another order');
}

function test_payment_return_state_names_the_order()
{
	$sent = pg_payment_answer('authorize', array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://bank.example/', 'state' => array('installment' => 3)));

	pg_assert_same(array('installment' => 3, 'order_id' => 7), pg_payment_return_state($sent, 'x_return', 7), 'added to the driver\'s own state');
	pg_assert_same(array('installment' => 3), pg_payment_return_state($sent, '', 7), 'a driver with no return');
	$sent['state'] = array('order_id' => '7');
	pg_assert_same(array('order_id' => '7'), pg_payment_return_state($sent, 'x_return', 7), 'the driver\'s own order id stays');
	$sent['state'] = array();
	pg_assert_same(array('order_id' => 7), pg_payment_return_state($sent, 'x_return', 7), 'a driver that keeps nothing');
	$paid = pg_payment_answer('complete', array('success' => true, 'status' => 'paid', 'transaction_id' => 'p1', 'amount' => 100));
	pg_assert_same(array(), pg_payment_return_state($paid, 'x_return', 7), 'nothing is waited for after a payment');
}

// The service a return comes from is the one that is asked about it.
function test_payment_return_is_finished_by_its_own_driver()
{
	pg_assert_same('stripe', pg_payment_checkout_driver('Credit/Debit Card', '', 'stripe_return'));
	pg_assert_same('iyzico', pg_payment_checkout_driver('Credit/Debit Card', '', 'iyzipay_threedsecure_return'));
	pg_assert_same('', pg_payment_checkout_driver('Credit/Debit Card', '', ''), 'no return');
	pg_assert_same('', pg_payment_checkout_driver('PayPal Express Checkout', '', 'paypal_express_checkout_return'));
}

// The gate stands first.
function test_payment_return_gate_comes_first()
{
	$submit = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$gate = strpos($submit, 'pg_payment_return_gate($type_value, $_GET[\'mode\'] ?? \'\');');

	pg_assert_true($gate !== false, 'submit_order() asks');
	pg_assert_true($gate < strpos($submit, 'assign_field_value('), 'before the payment method is taken from the mode');
	pg_assert_true($gate < strpos($submit, 'pg_payment_is_return_mode('), 'before the return is read');

	$payments = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
	$receipt = substr($payments, (int) strpos($payments, 'function pg_payment_return_receipt('), 1200);
	pg_assert_contains('pg_payment_return_gate($type_value, $mode);', $receipt, 'both screens ask before they open an order');
}
