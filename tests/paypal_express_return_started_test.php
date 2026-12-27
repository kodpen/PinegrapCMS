<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a PayPal Express return belongs to a payment this
 * visit started for this order (includes/fn/payments.php
 * pg_payment_express_return_started(), pg_payment_express_kept(),
 * pg_payment_express_lines_due(), pg_payment_return_gate()).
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

function test_paypal_express_return_of_a_started_payment_goes_on()
{
	$visit = array('order_id' => 7, 'paypal_express' => pg_payment_express_kept(null, 7, 'EC-1'));

	pg_assert_true(pg_payment_express_return_started($visit, 'EC-1', true), 'the return');
	pg_assert_true(pg_payment_express_return_started($visit, 'EC-1', true), 'the same return once more while the order is open');
	pg_assert_true(pg_payment_express_return_started(array('order_id' => '7') + $visit, 'EC-1', true), 'the order id as text');

	$visit['paypal_express'] = pg_payment_express_kept($visit['paypal_express'], 7, 'EC-2');
	pg_assert_true(pg_payment_express_return_started($visit, 'EC-1', true), 'the first of two tabs');
	pg_assert_true(pg_payment_express_return_started($visit, 'EC-2', true), 'the second of two tabs');
}

function test_paypal_express_return_of_no_started_payment_is_not_taken()
{
	$visit = array('order_id' => 7, 'paypal_express' => pg_payment_express_kept(null, 7, 'EC-1'));

	pg_assert_false(pg_payment_express_return_started($visit, 'EC-9', true), 'an unknown token');
	pg_assert_false(pg_payment_express_return_started($visit, '', true), 'no token');
	pg_assert_false(pg_payment_express_return_started($visit, null, true), 'a missing token');
	pg_assert_false(pg_payment_express_return_started($visit, array('EC-1'), true), 'a token sent as a list');
	pg_assert_false(pg_payment_express_return_started(array('order_id' => 8) + $visit, 'EC-1', true), 'another order\'s token');
	pg_assert_false(pg_payment_express_return_started(array('order_id' => 0) + $visit, 'EC-1', true), 'no order');
	pg_assert_false(pg_payment_express_return_started(null, 'EC-1', true), 'an empty visit');
	pg_assert_false(pg_payment_express_return_started(array('order_id' => 7, 'paypal_express' => 'x'), 'EC-1', true), 'a kept value that cannot be read');
}

// PayPal is asked only about an amount due today.
function test_paypal_express_return_with_nothing_due_is_not_taken()
{
	$visit = array('order_id' => 7, 'paypal_express' => pg_payment_express_kept(null, 7, 'EC-1'));

	pg_assert_false(pg_payment_express_return_started($visit, 'EC-1', false), 'a kept token');
	pg_assert_false(pg_payment_express_return_started(array('order_id' => 7), 'EC-1', false), 'no token kept');
	pg_assert_false(pg_payment_express_return_started(array('order_id' => 7), '', false), 'no token at all');
}

// A visitor who was at PayPal while the shop updated has nothing kept: PayPal
// itself is asked about the token.
function test_paypal_express_return_of_a_payment_started_before_the_update()
{
	pg_assert_true(pg_payment_express_return_started(array('order_id' => 7), 'EC-1', true), 'an amount is due');
	pg_assert_false(pg_payment_express_return_started(array('order_id' => 7), '', true), 'no token');
	pg_assert_false(pg_payment_express_return_started(array(), 'EC-1', true), 'no order');
}

function test_paypal_express_keeps_the_last_tokens_of_one_order()
{
	$kept = null;

	for ($i = 1; $i <= 7; $i++) {
		$kept = pg_payment_express_kept($kept, 7, 'EC-' . $i);
	}

	pg_assert_same(array('order_id' => 7, 'tokens' => array('EC-3', 'EC-4', 'EC-5', 'EC-6', 'EC-7')), $kept, 'the last five');
	pg_assert_same($kept, pg_payment_express_kept($kept, 7, 'EC-7'), 'a token is kept once');
	pg_assert_same(array('order_id' => 8, 'tokens' => array('EC-8')), pg_payment_express_kept($kept, 8, 'EC-8'), 'another order starts its own list');
	pg_assert_same($kept, pg_payment_express_kept($kept, 7, ''), 'an answer without a token');
}

function test_paypal_express_lines_due_today()
{
	$later = array('price' => '7995', 'recurring' => '1', 'recurring_start_date' => '2026-12-31', 'start' => '30');
	$now = array('recurring_start_date' => '2026-12-01') + $later;
	$once = array('price' => '100', 'recurring' => '0', 'recurring_start_date' => '0000-00-00', 'start' => '0');

	pg_assert_true(pg_payment_express_lines_due(array($once), 0, '2026-12-24', false), 'a priced line');
	pg_assert_true(pg_payment_express_lines_due(array($now), 0, '2026-12-24', false), 'a subscription that starts today or before');
	pg_assert_true(pg_payment_express_lines_due(array($later, $once), 0, '2026-12-24', false), 'one of the two');
	pg_assert_true(pg_payment_express_lines_due(array(array('price' => '0') + $once), 500, '2026-12-24', false), 'the shipping alone');
	pg_assert_false(pg_payment_express_lines_due(array($later), 0, '2026-12-24', false), 'a subscription that starts later');
	pg_assert_false(pg_payment_express_lines_due(array(array('price' => '0') + $once), 0, '2026-12-24', false), 'a free line');
	pg_assert_false(pg_payment_express_lines_due(array(), 0, '2026-12-24', false), 'no line');
}

function test_paypal_express_return_is_asked_about_where_it_comes_in()
{
	$submit = pg_test_checkout_source('submit_order.php');
	$total = strpos($submit, '$nonrecurring_transaction = FALSE;');
	$asked = strpos($submit, 'pg_payment_return_gate($type_value, $_GET[\'mode\'], $nonrecurring_transaction == TRUE);');

	pg_assert_true($asked !== false, 'asked again once the amount is known');
	pg_assert_true($asked > $total, 'after the total');
	pg_assert_true($asked < strpos($submit, 'pg_stock_hold_place('), 'before the order goes on');

	$kept = strpos($submit, '$_SESSION[\'ecommerce\'][\'paypal_express\'] = pg_payment_express_kept(');
	pg_assert_true($kept !== false, 'the token is kept');
	pg_assert_true($kept < strpos($submit, 'header(\'Location: \' . $paypal_express_checkout_url'), 'before the visitor leaves');

	$payments = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
	$gate = substr($payments, (int) strpos($payments, 'function pg_payment_return_gate('), 1500);
	pg_assert_contains('pg_payment_express_return_started(', $gate, 'the gate asks');
}
