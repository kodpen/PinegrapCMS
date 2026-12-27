<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what the Tax Report takes back for exchanged goods
 * (includes/fn/tax_report_exchanges.php): they are a return of their own
 * order on the day the exchange order was made, once, and a cancelled
 * exchange counts nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/tax_report_test.php';

// Order 1 (100.00 + 8.25) of November 10th, returned with request 5 and
// exchanged on November 20th for order 2 (110.00 + 9.08).
function tax_exchange_case(array $exchange = array(), array $first = array())
{
	return array(
		'orders' => array(
			$first + array('id' => 1, 'order_date' => tax_report_day('2026-11-10 12:00'), 'tax' => 825, 'total' => 10825),
			$exchange + array('id' => 2, 'order_date' => tax_report_day('2026-11-20 12:00'), 'tax' => 908, 'total' => 11908, 'follows_order_id' => 1, 'follows_kind' => 'exchange', 'return_paid' => 10825, 'gift_card_short' => 1083),
		),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'price' => 10000, 'quantity' => 1, 'tax_total' => 825, 'tax_rate' => '8.250', 'tax_country' => ''),
			array('id' => 21, 'order_id' => 2, 'price' => 11000, 'quantity' => 1, 'tax_total' => 908, 'tax_rate' => '8.250', 'tax_country' => ''),
		),
		'order_returns' => array(array('id' => 5, 'order_id' => 1, 'exchange_order_id' => 2)),
		'order_return_items' => array(array('return_id' => 5, 'order_item_id' => 11, 'quantity' => 1)),
	);
}

function tax_exchange_rest($day, $amount)
{
	return tax_report_refund($day, $amount, array('refund_type' => 'return_manual', 'notes' => 'Return request #5'));
}

// tax, back, rest of the period.
function tax_exchange_figures(array $case, $tax, $month = '11')
{
	$total = tax_report_run($case + array('from' => '2026-' . $month . '-01', 'to' => '2026-' . $month . '-30'), $tax)['total'];

	return array($total['tax'], $total['back'], $total['rest']);
}

function test_tax_report_exchange_leaves_the_new_goods_tax_alone()
{
	pg_assert_same(array(1733, 825, 908), tax_exchange_figures(tax_exchange_case(), 1733));

	$equal = tax_exchange_case(array('tax' => 825, 'total' => 10825, 'gift_card_short' => 0));
	$equal['order_items'][1] = array('price' => 10000, 'tax_total' => 825) + $equal['order_items'][1];
	pg_assert_same(array(1650, 825, 825), tax_exchange_figures($equal, 1650), 'equal worth');
}

function test_tax_report_exchange_stands_on_the_exchange_orders_day()
{
	$case = tax_exchange_case(array('order_date' => tax_report_day('2026-12-02 12:00')));

	pg_assert_same(array(825, 0, 825), tax_exchange_figures($case, 825), "the first order's month keeps its figure");
	pg_assert_same(array(908, 825, 83), tax_exchange_figures($case, 908, '12'));
}

function test_tax_report_exchange_for_cheaper_goods_takes_the_tax_once()
{
	// Goods of 50.00 + 4.13; the return's other 54.12 is money back.
	$case = tax_exchange_case(array('tax' => 413, 'total' => 5413, 'return_paid' => 5413, 'gift_card_short' => 0));
	$case['order_items'][1] = array('price' => 5000, 'tax_total' => 413) + $case['order_items'][1];

	pg_assert_same(array(1238, 413, 825), tax_exchange_figures($case, 1238), 'before the money goes back');

	$same = $case + array('order_refunds' => array(tax_exchange_rest('2026-11-25', 5412)));
	pg_assert_same(array(1238, 825, 413), tax_exchange_figures($same, 1238), 'the tax of the new goods is left');

	$later = $case + array('order_refunds' => array(tax_exchange_rest('2026-12-05', 5412)));
	pg_assert_same(array(1238, 413, 825), tax_exchange_figures($later, 1238));
	pg_assert_same(array(0, 412, -412), tax_exchange_figures($later, 0, '12'), 'the rest alone');
}

// What the exchange and the later refunds take under each name adds up to that
// name's own tax, whatever each of them rounds to.
function test_tax_report_exchange_and_the_rest_add_up_under_each_name()
{
	foreach (array(1, 333, 5413, 7777, 10824) as $paid) {
		$case = tax_exchange_case(array('return_paid' => $paid, 'gift_card_short' => 0));

		foreach (array(array('State', '6.250', 625), array('County', '0.500', 50), array('City', '1.500', 150)) as $position => $part) {
			$case['order_tax_parts'][] = array('order_id' => 1, 'order_item_id' => 11, 'name' => $part[0], 'rate' => $part[1], 'amount' => $part[2], 'position' => $position);
		}

		$case['order_refunds'] = array(tax_exchange_rest('2026-12-05', 10825 - $paid));
		$first = tax_report_run($case + array('from' => '2026-11-01', 'to' => '2026-11-30'), 1733)['short'];
		$then = tax_report_run($case + array('from' => '2026-12-01', 'to' => '2026-12-31'), 0)['short'];

		foreach (array('CA State 6.250' => 625, 'CA County 0.500' => 50, 'CA City 1.500' => 150) as $row => $tax) {
			pg_assert_same($tax, ($first[$row][3] ?? 0) + ($then[$row][3] ?? 0), $row . ' after ' . $paid . ' paid');
		}
	}
}

function test_tax_report_exchange_then_a_refund_smaller_than_the_rest()
{
	// 54.12 is left of the return and 20.00 goes back: 8.25 * 20.00 / 108.25.
	$case = tax_exchange_case(array('tax' => 413, 'total' => 5413, 'return_paid' => 5413, 'gift_card_short' => 0));
	$case['order_items'][1] = array('price' => 5000, 'tax_total' => 413) + $case['order_items'][1];
	$case['order_refunds'] = array(tax_exchange_rest('2026-12-05', 2000));

	pg_assert_same(array(1238, 413, 825), tax_exchange_figures($case, 1238));
	pg_assert_same(array(0, 152, -152), tax_exchange_figures($case, 0, '12'));
}

function test_tax_report_exchange_of_some_lines()
{
	$case = tax_exchange_case(array(), array('tax' => 1650, 'total' => 26650));
	$case['order_items'][] = array('id' => 12, 'order_id' => 1, 'price' => 10000, 'quantity' => 1, 'tax_total' => 825, 'tax_rate' => '8.250', 'tax_country' => '');
	$case['order_items'][] = array('id' => 13, 'order_id' => 1, 'price' => 5000, 'quantity' => 1, 'tax_total' => 0, 'tax_rate' => '0.000', 'tax_country' => '');
	pg_assert_same(array(2558, 825, 1733), tax_exchange_figures($case, 2558));

	// The line without tax is the one exchanged.
	$case['order_return_items'][0]['order_item_id'] = 13;
	$case['orders'][1] = array('tax' => 0, 'total' => 5000, 'return_paid' => 5000, 'gift_card_short' => 0) + $case['orders'][1];
	$case['order_items'][1] = array('price' => 5000, 'tax_total' => 0, 'tax_rate' => '0.000') + $case['order_items'][1];
	pg_assert_same(array(1650, 0, 1650), tax_exchange_figures($case, 1650), 'no tax was charged, none comes back');
}

function test_tax_report_exchange_of_a_set_with_a_kept_part()
{
	// 32.48 of the set stayed with the buyer: the return paid 75.77.
	$case = tax_exchange_case(array('return_paid' => 7577, 'gift_card_short' => 4331));
	pg_assert_same(array(1733, 577, 1156), tax_exchange_figures($case, 1733));
}

function test_tax_report_exchange_takes_each_name_its_part()
{
	$case = tax_exchange_case();

	foreach (array(array('State', '6.250', 625), array('County', '0.500', 50), array('City', '1.500', 150)) as $position => $part) {
		$case['order_tax_parts'][] = array('order_id' => 1, 'order_item_id' => 11, 'name' => $part[0], 'rate' => $part[1], 'amount' => $part[2], 'position' => $position);
	}

	$short = tax_report_run($case, 1733)['short'];

	pg_assert_same(array(10000, 625, 0, 625, 0), $short['CA State 6.250']);
	pg_assert_same(array(10000, 50, 0, 50, 0), $short['CA County 0.500']);
	pg_assert_same(array(10000, 150, 0, 150, 0), $short['CA City 1.500']);
	pg_assert_same(array(11000, 908, 0, 0, 908), $short['CA  8.250']);
}

function test_tax_report_exchange_leaves_the_shipping_tax()
{
	// Delivery of 10.00 with its tax inside: the return gives none of it back.
	$case = tax_exchange_case(array(), array('shipping' => 1000, 'total' => 11825));
	$total = tax_report_run($case, 1733)['total'];
	pg_assert_true($total['charges'] > 0, 'the delivery holds tax');
	pg_assert_same(825, $total['back'], 'the goods alone');
}

function test_tax_report_exchange_in_another_currency()
{
	$money = array('charged_currency' => 'EUR', 'charged_rate' => '2.00000000');
	pg_assert_same(array(3466, 1650, 1816), tax_exchange_figures(tax_exchange_case($money, $money), 3466));
}

function test_tax_report_cancelled_exchange_counts_nothing()
{
	$cancelled = array('status' => 'cancelled', 'cancelled_at' => tax_report_day('2026-11-22 12:00'));
	$case = tax_exchange_case($cancelled);
	pg_assert_same(array(825, 0, 825), tax_exchange_figures($case, 825));
	pg_assert_same(1, tax_report_run($case, 825)['orders']);

	$case['order_refunds'] = array(tax_exchange_rest('2026-11-25', 10825));
	pg_assert_same(array(825, 825, 0), tax_exchange_figures($case, 825), 'the refund counts once');

	// The difference was paid and went back with the cancellation.
	$paid = tax_exchange_case($cancelled + array('gift_card_short' => 0, 'refunded_amount' => 1083));
	$paid['order_refunds'] = array(tax_report_refund('2026-11-22', 1083, array('order_id' => 2)));
	pg_assert_same(array(825, 0, 825), tax_exchange_figures($paid, 825));

	// Exchanged again: the new order alone.
	$paid['orders'][] = array('id' => 3) + tax_exchange_case()['orders'][1];
	$paid['order_items'][] = array('id' => 31, 'order_id' => 3) + $paid['order_items'][1];
	$paid['order_returns'][0]['exchange_order_id'] = 3;
	pg_assert_same(array(1733, 825, 908), tax_exchange_figures($paid, 1733));
}

function test_tax_report_cancelled_exchange_whose_worth_was_given_back_by_hand()
{
	// All 119.08 went back in December, the return's 108.25 among it.
	$case = tax_exchange_case(array('status' => 'cancelled', 'gift_card_short' => 0, 'refunded_amount' => 11908));
	$case['order_refunds'] = array(tax_report_refund('2026-12-03', 11908, array('order_id' => 2)));

	pg_assert_same(array(825, 0, 825), tax_exchange_figures($case, 825));
	pg_assert_same(array(0, 825, -825), tax_exchange_figures($case, 0, '12'), 'on the day the money went');
}

function test_tax_report_first_order_cancelled_after_its_exchange()
{
	$case = tax_exchange_case(array(), array('status' => 'cancelled'));
	pg_assert_same(array(1733, 825, 908), tax_exchange_figures($case, 1733), 'its goods were sold and came back');
}

function test_tax_report_without_an_exchange_reads_as_before()
{
	// The same order returned for money, with and without the columns of the exchanges.
	$case = tax_exchange_case();
	$case['orders'] = array($case['orders'][0]);
	unset($case['order_items'][1]);
	$case['order_returns'][0]['exchange_order_id'] = 0;
	$case['order_refunds'] = array(tax_exchange_rest('2026-11-25', 10825));
	$now = tax_report_run($case, 825);
	pg_assert_same(array(825, 825, 0), array($now['total']['tax'], $now['total']['back'], $now['total']['rest']));

	$before = tax_report_run($case + array('without' => array('orders' => array('follows_order_id', 'follows_kind', 'return_paid', 'gift_card_short'))) + array(), 825);
	pg_assert_same($now['rows'], $before['rows'], 'a site whose update has not run yet');
}

function test_tax_report_goods_sent_again_take_nothing_back()
{
	$case = tax_exchange_case(array('follows_kind' => 'resend_lost', 'tax' => 0, 'total' => 0, 'return_paid' => 0, 'gift_card_short' => 0));
	$case['order_items'][1] = array('price' => 0, 'tax_total' => 0) + $case['order_items'][1];
	$case['order_returns'] = $case['order_return_items'] = array();
	pg_assert_same(array(825, 0, 825), tax_exchange_figures($case, 825));
}
