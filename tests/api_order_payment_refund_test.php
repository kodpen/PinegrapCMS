<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site API records about an order's money
 * (includes/api/resources/order_payment_refund.php): which payment a call
 * records, what it refuses, what a repeat answers, what the customer hears,
 * and that the routes write through the order screen's own functions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

// An order that waits for a bank transfer, as the routes read it.
function api_order_payment_refund_test_order($over = array())
{
	return array_merge(array(
		'id' => 9, 'order_number' => '1009', 'status' => 'complete', 'type' => 'online',
		'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0,
		'order_date' => 1766000000, 'total' => 125050, 'gift_card_short' => 0,
		'refunded_amount' => 0, 'refund_status' => '', 'charged_currency' => '',
		'billing_email_address' => 'buyer@example.test', 'user_id' => 0,
		'received' => 0, 'returned' => 0,
	), $over);
}

function test_api_order_payment_records_the_awaited_payment_whole()
{
	$order = api_order_payment_refund_test_order();

	$plan = api_order_payment_decide($order, array(), 'USD');
	pg_assert_same('record', $plan['do']);
	pg_assert_same(array('part' => 'payment', 'amount' => 125050), $plan['awaited']);

	pg_assert_same('record', api_order_payment_decide($order, array('amount' => 125050, 'currency' => 'usd'), 'USD')['do']);
}

function test_api_order_payment_another_amount_records_nothing()
{
	$order = api_order_payment_refund_test_order();

	foreach (array(60000, 125051, 1250) as $amount) {
		$plan = api_order_payment_decide($order, array('amount' => $amount), 'USD');
		pg_assert_same('refuse', $plan['do'], 'amount ' . $amount);
		pg_assert_same(409, $plan['http']);
		pg_assert_same('amount_mismatch', $plan['code']);
		pg_assert_contains('125050', $plan['message'], 'the awaited amount is named');
	}

	$plan = api_order_payment_decide($order, array('amount' => 125050, 'currency' => 'EUR'), 'USD');
	pg_assert_same('currency_mismatch', $plan['code'], 'the same number in another currency');
}

// Amounts are hundredths whatever the currency: 5000 yen is 500000, and the
// smallest unit of yen a bank feed sends is refused, not taken for 50 yen.
function test_api_order_payment_amounts_are_hundredths_in_every_currency()
{
	$yen = api_order_payment_refund_test_order(array('total' => 500000, 'charged_currency' => 'JPY'));
	pg_assert_same('record', api_order_payment_decide($yen, array('amount' => 500000), 'JPY')['do']);
	pg_assert_same('amount_mismatch', api_order_payment_decide($yen, array('amount' => 5000), 'JPY')['code']);

	$dinar = api_order_payment_refund_test_order(array('total' => 1234, 'charged_currency' => 'KWD'));
	pg_assert_same('record', api_order_payment_decide($dinar, array('amount' => 1234), 'KWD')['do']);
	pg_assert_same('amount_mismatch', api_order_payment_decide($dinar, array('amount' => 12340), 'KWD')['code']);
}

// What receipts on the ERP invoice brought is not waited for any more.
function test_api_order_payment_awaits_the_rest_of_a_part_payment()
{
	$order = api_order_payment_refund_test_order(array('received' => 40000));
	pg_assert_same(85050, api_order_payment_awaited($order)['amount']);
	pg_assert_same('amount_mismatch', api_order_payment_decide($order, array('amount' => 125050), 'USD')['code']);
}

function test_api_order_payment_repeat_changes_nothing()
{
	$paid = api_order_payment_refund_test_order(array('paid_at' => 1766000100));
	pg_assert_same('unchanged', api_order_payment_decide($paid, array(), 'USD')['do']);
	pg_assert_same('unchanged', api_order_payment_decide($paid, array('amount' => 125050), 'USD')['do']);

	$free = api_order_payment_refund_test_order(array('total' => 0));
	pg_assert_same('unchanged', api_order_payment_decide($free, array(), 'USD')['do'], 'nothing was to be paid');

	// The gift cards' part recorded, the transfer still awaited.
	$rest = api_order_payment_refund_test_order();
	pg_assert_same('unchanged', api_order_payment_decide($rest, array('part' => 'gift_card_short'), 'USD')['do']);
}

// An order that waits for both: a repeat without the part would record the
// payment nobody reported.
function test_api_order_payment_two_payments_need_the_part()
{
	$both = api_order_payment_refund_test_order(array('gift_card_short' => 700));

	$plan = api_order_payment_decide($both, array(), 'USD');
	pg_assert_same(422, $plan['http']);
	pg_assert_same('part', $plan['field']);

	pg_assert_same('gift_card_part_first', api_order_payment_decide($both, array('part' => 'payment'), 'USD')['code']);

	$plan = api_order_payment_decide($both, array('part' => 'gift_card_short', 'amount' => 700), 'USD');
	pg_assert_same('record', $plan['do']);
	pg_assert_same(array('part' => 'gift_card_short', 'amount' => 700), $plan['awaited']);

	// The card was charged, only the gift cards fell short: no part is needed.
	$short = api_order_payment_refund_test_order(array('gift_card_short' => 700, 'paid_at' => 1766000000, 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1'));
	pg_assert_same('gift_card_short', api_order_payment_decide($short, array(), 'USD')['awaited']['part']);
	pg_assert_same('unchanged', api_order_payment_decide($short, array('part' => 'payment'), 'USD')['do'], 'its own payment arrived');
}

function test_api_order_payment_refuses_a_cancelled_order_and_a_basket()
{
	$plan = api_order_payment_decide(api_order_payment_refund_test_order(array('status' => 'cancelled')), array(), 'USD');
	pg_assert_same(array(409, 'order_cancelled'), array($plan['http'], $plan['code']));

	$plan = api_order_payment_decide(api_order_payment_refund_test_order(array('status' => 'incomplete')), array(), 'USD');
	pg_assert_same(array(409, 'order_incomplete'), array($plan['http'], $plan['code']));
}

function test_api_order_payment_notice_follows_the_mail()
{
	$order = api_order_payment_refund_test_order();

	pg_assert_same('email', api_order_payment_notice($order, 'payment', 'shop@example.test'));
	pg_assert_same('none', api_order_payment_notice($order, 'payment', ''), 'no sender address');
	pg_assert_same('none', api_order_payment_notice(array('billing_email_address' => '') + $order, 'payment', 'shop@example.test'));
	pg_assert_same('marketplace', api_order_payment_notice(array('type' => 'marketplace') + $order, 'payment', 'shop@example.test'));

	$both = array('gift_card_short' => 700) + $order;
	pg_assert_same('still_awaiting', api_order_payment_notice($both, 'gift_card_short', 'shop@example.test'));
	pg_assert_same('email', api_order_payment_notice(array('paid_at' => 1766000000) + $both, 'gift_card_short', 'shop@example.test'));
}

function test_api_order_payment_undo_keeps_the_screens_gate()
{
	$paid = api_order_payment_refund_test_order(array('paid_at' => 1766000100));

	pg_assert_same('', api_order_payment_undo_decide($paid, false));
	pg_assert_same('unchanged', api_order_payment_undo_decide(array('paid_at' => 0) + $paid, false), 'a repeat');
	pg_assert_same(pg_order_payment_undo_refusal($paid, true), api_order_payment_undo_decide($paid, true), 'a return');

	$card = array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1') + $paid;
	pg_assert_same(pg_order_payment_undo_refusal($card), api_order_payment_undo_decide($card, false));

	$cancelled = array('status' => 'cancelled') + $paid;
	pg_assert_same(pg_order_payment_undo_refusal($cancelled), api_order_payment_undo_decide($cancelled, false));
}

function test_api_order_refund_only_where_one_is_owed()
{
	$owed = array('payment' => 100000, 'gift_card' => 25050, 'total' => 125050);
	$manual = array('method' => 'manual');

	foreach (array('manual_required', 'failed', 'pending') as $state) {
		$order = api_order_payment_refund_test_order(array('status' => 'cancelled', 'refund_status' => $state));
		pg_assert_same('record', api_order_refund_decide($order, $manual, $owed, 'USD', '')['do'], $state);
		pg_assert_same('amount_mismatch', api_order_refund_decide($order, $manual + array('amount' => 100000), $owed, 'USD', '')['code'], $state);
	}

	$order = api_order_payment_refund_test_order(array('status' => 'cancelled', 'refund_status' => 'refunded'));
	pg_assert_same('unchanged', api_order_refund_decide($order, $manual, $owed, 'USD', '')['do']);
	pg_assert_same(array('payment' => 0, 'gift_card' => 0, 'total' => 0), api_order_refund_owed($order), 'a recorded refund owes nothing');

	$plan = api_order_refund_decide(api_order_payment_refund_test_order(), $manual, $owed, 'USD', '');
	pg_assert_same('no_refund_waiting', $plan['code']);
}

function test_api_order_refund_store_credit_refusals()
{
	$owed = array('payment' => 100, 'gift_card' => 0, 'total' => 100);
	$order = api_order_payment_refund_test_order(array('status' => 'cancelled', 'refund_status' => 'manual_required'));

	pg_assert_same('store_credit_unavailable', api_order_refund_decide($order, array('method' => 'store_credit'), $owed, 'USD', 'No account.')['code']);
	pg_assert_same('reference', api_order_refund_decide($order, array('method' => 'store_credit', 'reference' => 'X1'), $owed, 'USD', '')['field']);
	pg_assert_same('record', api_order_refund_decide($order, array('method' => 'store_credit'), $owed, 'USD', '')['do']);
}

// A refund recorded for another amount than the one shown writes nothing,
// on the screen and over the API alike.
function test_api_order_refund_another_amount_than_shown()
{
	$order = api_order_payment_refund_test_order();

	pg_assert_same('', pg_order_refund_shown_refusal($order, 125050, 125050));
	pg_assert_same('', pg_order_refund_shown_refusal($order, 125050, null), 'a caller that showed none');
	pg_assert_true(pg_order_refund_shown_refusal($order, 100000, 125050) !== '', 'refunded in part since');
	pg_assert_true(pg_order_refund_shown_refusal($order, 125050, -1) !== '', 'a page without the amount');

	$locked = pg_test_function_source('pg_credit_refund_cancelled_order_locked');
	pg_assert_true(strpos($locked, 'pg_order_refund_shown_refusal(') < strpos($locked, 'UPDATE orders'), 'asked before the first write');
}

// One writer each: the routes and the screen call the same functions, and
// neither writes the columns itself.
function test_api_order_payment_refund_write_through_the_screens_functions()
{
	$routes = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');

	foreach (array('pg_order_record_payment(', 'pg_order_unmark_paid(', 'pg_order_refund_mark_processed(', 'pg_credit_refund_cancelled_order(') as $writer) {
		pg_assert_contains($writer, $routes);
		pg_assert_contains($writer, $screen);
	}

	pg_assert_same(0, preg_match('/UPDATE\s+orders/i', $routes), 'the routes write no column');
	pg_assert_same(false, strpos($screen, "refund_status    = 'refunded'"), 'the screen writes no refund state');

	// The part is named to the writer, and the gift cards' part moves the
	// order's modified_at, which GET /orders?modified_since= walks.
	pg_assert_contains("\$decision['awaited']['part']);", pg_test_function_source('api_orders_payment_record'));
	pg_assert_contains('pg_order_touch_sql()', pg_test_function_source('pg_order_gift_card_short_paid'));
	pg_assert_contains("(\$plan !== \$only)", pg_test_function_source('pg_order_record_payment'));
}

// Store credit is money to spend: its path asks the gate first of all, so a
// dry run of an app connected by sign-in is refused too.
function test_api_order_refund_store_credit_asks_the_money_gate_first()
{
	$source = pg_test_function_source('api_orders_refund_record');
	$gate = strpos($source, 'api_order_refund_money_gate()');

	pg_assert_true($gate !== false);
	pg_assert_true($gate < strpos($source, 'api_order_money_row('));
	pg_assert_true($gate < strpos($source, 'api_dry_run_stop('));
	pg_assert_contains('if ($credit) {', substr($source, 0, $gate));
}

function test_api_order_payment_refund_routes()
{
	$routes = array();

	foreach (api_schema() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('orders.payment.record' => '/orders/{id}/payment', 'orders.payment.undo' => '/orders/{id}/payment/undo', 'orders.refund.record' => '/orders/{id}/refund') as $id => $path) {
		pg_assert_same($path, $routes[$id]['path']);
		pg_assert_same('POST', $routes[$id]['method']);
		pg_assert_same('orders:write', $routes[$id]['scope']);
		pg_assert_true($routes[$id]['dry_run']);
		pg_assert_true(function_exists($routes[$id]['handler']));
		pg_assert_true(empty($routes[$id]['moves_money']), $id . ' stays a tool of a sign-in connection');
	}

	pg_assert_true(empty($routes['orders.payment.record']['moves_money_path']), 'it records money that arrived and moves none');
}
