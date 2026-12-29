<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refund of a return whose order is paid in part
 * (pg_return_refund_most(), includes/fn/returns.php): what was received less
 * what the goods kept come to, on the card, in the save and in the API.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/returns.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// 1,545.00: 900.00 and 600.00 of goods, 45.00 shipping.
function return_refund_part_paid_most($value, array $money = array(), array $order = array())
{
	return pg_return_refund_most($order + array('total' => 154500, 'refunded_amount' => 0, 'gift_card_short' => 0),
		$money + array('received' => 46350, 'closed' => 0, 'returned' => 0, 'gift_card' => 0, 'gift_card_owed' => 0), $value);
}

function test_return_refund_part_paid_gives_back_what_the_kept_goods_leave()
{
	$one = return_refund_part_paid_most(90000);
	pg_assert_same(0, $one['remaining'], '645.00 is kept and 463.50 came');
	pg_assert_same(array(46350, 64500, 108150), array($one['received'], $one['kept'], $one['open']));

	pg_assert_same(41850, return_refund_part_paid_most(150000)['remaining'], 'both back: the shipping stays');
	pg_assert_same(46350, return_refund_part_paid_most(154500)['remaining'], 'the return invoice gave the shipping back');
}

// 1,500.00 in three pieces with 1,200.00 received, one back at a time.
function test_return_refund_part_paid_second_return()
{
	$order = array('total' => 150000);
	$money = array('received' => 120000);

	pg_assert_same(20000, return_refund_part_paid_most(50000, $money, $order)['remaining']);
	pg_assert_same(50000, return_refund_part_paid_most(100000, $money, array('refunded_amount' => 20000) + $order)['remaining'], 'less what went back');
	pg_assert_same(50000, return_refund_part_paid_most(150000, $money, array('refunded_amount' => 70000) + $order)['remaining']);
	pg_assert_same(0, return_refund_part_paid_most(150000, $money, array('refunded_amount' => 120000) + $order)['remaining'], 'all of it went back');
	pg_assert_same(0, return_refund_part_paid_most(100000, $money, array('refunded_amount' => 130000) + $order)['remaining'], 'never below 0');
}

// 1,000.00: a gift card gave 400.00, 300.00 of the other 600.00 came.
function test_return_refund_part_paid_gift_card_part()
{
	$order = array('total' => 60000);
	$money = array('received' => 30000, 'gift_card' => 40000, 'gift_card_owed' => 40000);

	$half = return_refund_part_paid_most(50000, $money, $order);
	pg_assert_same(array(20000, 0, 70000, 50000), array($half['remaining'], $half['gift_card_owed'], $half['received'], $half['kept']), 'payment money first');

	$all = return_refund_part_paid_most(100000, $money, $order);
	pg_assert_same(array(30000, 40000), array($all['remaining'], $all['gift_card_owed']), 'everything back: all that came');

	$rest = return_refund_part_paid_most(100000, array('gift_card_owed' => 35000) + $money, array('refunded_amount' => 30000) + $order);
	pg_assert_same(array(0, 35000), array($rest['remaining'], $rest['gift_card_owed']), 'what is left of the card part');

	pg_assert_same(110000 - 50000, return_refund_part_paid_most(50000, $money, array('gift_card_short' => 10000) + $order)['kept'], 'what the cards left short is owed too');
}

// 1,000.00 with 999.50 received and the last 0.50 closed by the shop.
function test_return_refund_part_paid_closed_remainder()
{
	$money = array('received' => 99950, 'closed' => 50);

	pg_assert_same(50000, return_refund_part_paid_most(50000, $money, array('total' => 100000))['remaining'], 'the closed part is not asked for again');
	pg_assert_same(99950, return_refund_part_paid_most(100000, $money, array('total' => 100000))['remaining'], 'nor given back: it never came');
}

function return_refund_part_paid_plan($value, array $money = array(), array $order = array())
{
	$part = return_refund_part_paid_most($value, $money, $order);

	return array('driver' => '', 'remaining' => $part['remaining'], 'gift_card_owed' => $part['gift_card_owed'], 'payment_waiting' => false, 'suggested' => 0,
		'part' => $part, 'order' => array('id' => 5, 'status' => 'complete', 'charged_currency' => ''));
}

function test_return_refund_part_paid_text_names_both_amounts()
{
	$plan = return_refund_part_paid_plan(90000);
	$text = pg_return_refund_waiting_text($plan);

	pg_assert_contains(pg_return_money_text(46350, $plan['order']), $text);
	pg_assert_contains(pg_return_money_text(64500, $plan['order']), $text);
	pg_assert_contains('enter 0', $text);
	pg_assert_contains('record its receipt first', $text);
	pg_assert_true(strpos($text, 'Payment Received') === false);

	pg_assert_contains(pg_return_money_text(41850, $plan['order']), pg_return_refund_waiting_text(return_refund_part_paid_plan(150000)), 'the most is named');
	pg_assert_true(strpos(pg_return_refund_waiting_text(return_refund_part_paid_plan(154500, array('returned' => 154500))), 'record its receipt') === false, 'the invoice asks for nothing more');
}

function test_return_refund_part_paid_api_refuses_more()
{
	$row = array('id' => 5, 'order_id' => 13, 'status' => 'received');
	$ask = function ($amount) use ($row) {
		return api_return_action_check($row, array('action' => 'refund', 'method' => 'manual', 'amount' => $amount), array('plan' => return_refund_part_paid_plan(150000)));
	};

	$refused = $ask(41851);
	pg_assert_same(false, $refused['ok']);
	pg_assert_contains(pg_return_money_text(41850), $refused['message']);
	pg_assert_same(true, $ask(41850)['ok']);
}

// Goods kept: the sale stands, and so does its commission.
function test_return_refund_part_paid_completes_only_with_nothing_kept()
{
	$split = array('payment' => 41850, 'gift_card' => 0);
	pg_assert_same(false, pg_return_refund_completes_order(return_refund_part_paid_plan(150000), $split));
	pg_assert_same(true, pg_return_refund_completes_order(return_refund_part_paid_plan(154500), array('payment' => 46350, 'gift_card' => 0)));
}

// 98.75: a gift card gave 30.00, the transfer of 68.75 has not arrived. Goods
// worth 39.18 come back, so 59.57 is kept, more than the card paid.
function test_return_refund_part_paid_gift_card_alone()
{
	$order = array('status' => 'complete', 'payment_method' => 'Offline Payment', 'total' => 6875, 'paid_at' => 0, 'transaction_id' => '');

	pg_assert_same(true, pg_return_gift_card_alone($order, 3000), 'the card is all that came');
	pg_assert_same(false, pg_return_gift_card_alone($order, 0), 'nothing came');
	pg_assert_same(false, pg_return_gift_card_alone(array('paid_at' => 1798000000) + $order, 3000), 'marked paid: the payment came too');
	pg_assert_same(false, pg_return_gift_card_alone(array('total' => 0) + $order, 3000), 'the card paid all of it');
	pg_assert_contains('pg_return_gift_card_alone($order', pg_test_function_source('pg_return_part_received'));

	$money = array('received' => 0, 'gift_card' => 3000, 'gift_card_owed' => 3000);
	$some = return_refund_part_paid_most(3918, $money, $order);
	pg_assert_same(array(0, 0, 5957), array($some['remaining'], $some['gift_card_owed'], $some['kept']), 'the kept goods use the card up');
	pg_assert_same(3000, return_refund_part_paid_most(9875, $money, $order)['gift_card_owed'], 'everything back: the whole card part');
	pg_assert_same(1000, return_refund_part_paid_most(7875, $money, $order)['gift_card_owed'], 'what the card paid beyond the kept goods');
}

function test_return_refund_part_paid_which_orders()
{
	$order = array('id' => 0, 'type' => 'web', 'payment_method' => 'Offline Payment', 'total' => 154500, 'erp_invoice_id' => 0, 'paid_at' => 0);

	pg_assert_same(null, pg_return_part_received($order), 'no invoice: no receipt is known');

	$source = pg_test_function_source('pg_return_part_received');
	pg_assert_contains('!ERP_ENABLED', $source);
	pg_assert_contains("(\$order['erp_on_account'] ?? 0) === 1", $source);
	pg_assert_contains('pg_return_received($order)', pg_test_function_source('pg_return_counter_received'), 'a counter sale reads the same money');
	pg_assert_contains('pg_return_refund_most($order', pg_test_function_source('pg_return_refund_plan'), 'the card, the save and the API read the plan');
	pg_assert_contains('pg_order_part_payment_receipt_url(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'));
}

// Money went back, so the goods kept are covered: nothing is still to be paid.
function test_return_refund_part_paid_nothing_owed_after_it()
{
	$order = array('id' => 5, 'status' => 'complete', 'payment_method' => 'Offline Payment', 'paid_at' => 0, 'total' => 154500, 'refunded_amount' => 41850);

	$part = pg_order_part_payment($order, 46350);
	pg_assert_same(array('state' => 'waiting', 'received' => 46350, 'left' => 0), $part);
	pg_assert_same('', pg_order_part_payment_question($order, $part), 'no sum is asked for');
	pg_assert_same('', pg_order_part_payment_notice($part, 'strval'));
	pg_assert_true(strpos(pg_order_part_payment_rows($order, $part), lang('Still to be paid')) === false);
	pg_assert_same(array(lang('Partially paid'), 'amber'), pg_order_view_states($order + array('part_payment' => $part), array(), '2026-11-22')['payment']);
	pg_assert_same(null, pg_order_part_payment(array('paid_at' => 5) + $order, 46350));
	pg_assert_same(108150, pg_order_part_payment(array('refunded_amount' => 0) + $order, 46350)['left'], 'a refund of 0: the return invoice takes the goods off');
}

function test_return_refund_part_paid_told_as_not_arrived_in_full()
{
	// 154.94 with 77.47 received, one of three goods back: 0.00 is recorded,
	// and part of the payment did arrive.
	$return = array('status' => 'refunded', 'refund_method' => 'manual', 'refund_amount' => '0', 'refunded_at' => '1790000000');
	$order = array('total' => '15494', 'status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => '0', 'refunded_amount' => '0');

	pg_assert_same(true, pg_return_without_money($return, $order), 'no money was given back');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_contains("lang('No money was given back: the payment of this order had not arrived in full.')", $screen, 'true of a payment that came in part and of one that did not come');
	pg_assert_same(false, strpos($screen, 'the payment of this order had not arrived.'), 'part of it may have');
}
