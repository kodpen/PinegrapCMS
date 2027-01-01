<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the Tax Report (includes/fn/tax_report.php): the tax of a period's
 * orders by country, name and rate, what the refunds of the period gave back,
 * and that the table adds up to the orders' tax.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The report of November 2026 over these rows, its table held against the orders' tax.
function tax_report_run(array $case, $tax)
{
	$case += array('from' => '2026-11-01', 'to' => '2026-11-30', 'products' => array(array('id' => 1)));
	$printed = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_report_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
	$answer = json_decode($printed, true);
	pg_assert_true(is_array($answer), 'the run answers: ' . substr($printed, 0, 600));
	pg_assert_same($tax, $answer['total']['tax'], "the table adds up to the orders' tax");
	pg_assert_same($tax, array_sum(array_column($answer['rows'], 'tax')), 'and so do its rows');

	$answer['short'] = array();

	foreach ($answer['rows'] as $row) {
		$answer['short'][trim($row['country'] . ' ' . $row['name'] . ' ' . $row['rate'])] = array($row['taxable'], $row['tax'], $row['charges'], $row['back'], $row['rest']);
	}

	return $answer;
}

function tax_report_day($day)
{
	return (new DateTime($day, new DateTimeZone('America/Toronto')))->getTimestamp();
}

// An order of 100.00 taxed 5 % and 9.975 %, and 50.00 without tax.
function tax_report_quebec(array $order = array(), array $charges = array())
{
	$parts = array(
		array('order_id' => 1, 'order_item_id' => 11, 'name' => 'GST', 'rate' => '5.000', 'amount' => 500, 'position' => 0),
		array('order_id' => 1, 'order_item_id' => 11, 'name' => 'QST', 'rate' => '9.975', 'amount' => 998, 'position' => 1),
	);

	return array(
		'orders' => array($order + array('id' => 1, 'order_date' => tax_report_day('2026-11-10 12:00'), 'tax' => 1498, 'total' => 16498)),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'price' => 5000, 'quantity' => 2, 'tax_total' => 1498, 'tax_rate' => '14.975', 'tax_country' => ''),
			array('id' => 12, 'order_id' => 1, 'price' => 5000, 'quantity' => 1, 'tax_total' => 0, 'tax_rate' => '0.000', 'tax_country' => ''),
		),
		'order_tax_parts' => array_merge($parts, $charges),
	);
}

function tax_report_refund($day, $amount, array $more = array())
{
	return $more + array('order_id' => 1, 'amount_cents' => $amount, 'refund_type' => 'refund', 'notes' => null, 'created_at' => $day . ' 10:00:00');
}

function test_tax_report_names_and_untaxed_goods()
{
	$answer = tax_report_run(tax_report_quebec(), 1498);

	pg_assert_same(array(
		'CA GST 5.000' => array(10000, 500, 0, 0, 500),
		'CA QST 9.975' => array(10000, 998, 0, 0, 998),
		'CA  0.000' => array(5000, 0, 0, 0, 0),
	), $answer['short']);
	pg_assert_same(15000, $answer['total']['taxable'], 'an amount under two taxes counts once in the total');
}

function test_tax_report_discount()
{
	// 10 % off: 90.00 taxed 13.48.
	$answer = tax_report_run(tax_report_quebec(array('discount' => 1500, 'tax' => 1348, 'total' => 14848)), 1348);

	pg_assert_same(array(9000, 450, 0, 0, 450), $answer['short']['CA GST 5.000']);
	pg_assert_same(array(9000, 898, 0, 0, 898), $answer['short']['CA QST 9.975']);
	pg_assert_same(array(4500, 0, 0, 0, 0), $answer['short']['CA  0.000']);
}

function test_tax_report_tax_in_charges_stands_apart()
{
	$case = tax_report_quebec(array('shipping' => 1150, 'total' => 17648), array(
		array('order_id' => 1, 'order_item_id' => null, 'name' => 'GST', 'rate' => '5.000', 'amount' => 35),
		array('order_id' => 1, 'order_item_id' => null, 'name' => 'QST', 'rate' => '9.975', 'amount' => 70),
	));
	$answer = tax_report_run($case, 1498);

	pg_assert_same(array(10000, 500, 35, 0, 535), $answer['short']['CA GST 5.000']);
	pg_assert_same(105, $answer['total']['charges']);
	pg_assert_same(1603, $answer['total']['rest']);

	// Only the taxed goods come back; the shipping stays with the shop.
	$answer = tax_report_run($case + array(
		'order_refunds' => array(tax_report_refund('2026-11-20', 11498, array('refund_type' => 'return_manual', 'notes' => 'Return request #5'))),
		'order_return_items' => array(array('return_id' => 5, 'order_item_id' => 11, 'quantity' => 2)),
	), 1498);
	pg_assert_same(array(10000, 500, 35, 500, 35), $answer['short']['CA GST 5.000']);
}

function test_tax_report_return_takes_its_own_goods_tax()
{
	$return = function ($line, $quantity, array $amounts) {
		$refunds = array();

		foreach ($amounts as $type => $amount) {
			$refunds[] = tax_report_refund('2026-11-20', $amount, array('refund_type' => $type, 'notes' => 'Return request #5'));
		}

		return tax_report_run(tax_report_quebec() + array('order_refunds' => $refunds, 'order_return_items' => array(array('return_id' => 5, 'order_item_id' => $line, 'quantity' => $quantity))), 1498)['total']['back'];
	};

	pg_assert_same(0, $return(12, 1, array('return' => 5000)), 'goods sold without tax give none back');
	pg_assert_same(749, $return(11, 1, array('return' => 5749)), 'one of two pieces: half');
	pg_assert_same(749, $return(11, 1, array('return' => 3000, 'return_gift_card' => 2749)), 'paid back in two parts: once');
	pg_assert_same(375, $return(11, 1, array('return' => 2875)), 'half of the price: half of its tax');
}

function test_tax_report_part_refund_goes_by_money()
{
	$case = tax_report_quebec();
	$case['order_refunds'] = array(tax_report_refund('2026-11-12', 5499), tax_report_refund('2026-11-13', 5500));
	$answer = tax_report_run($case, 1498);

	pg_assert_same((int) round(1498 * 10999 / 16498), $answer['total']['back'], 'two thirds of the money, two thirds of the tax');

	$case['order_refunds'][] = tax_report_refund('2026-11-14', 5499);
	$answer = tax_report_run($case, 1498);
	pg_assert_same(array(10000, 998, 0, 998, 0), $answer['short']['CA QST 9.975'], 'all the money back: every name is at nothing');
	pg_assert_same(0, $answer['total']['rest']);

	// The order's page names the lines a refund is of.
	$case['order_refunds'] = array(tax_report_refund('2026-11-12', 5000, array('notes' => 'lines:12=1')));
	pg_assert_same(0, tax_report_run($case, 1498)['total']['back']);
}

function test_tax_report_refund_stands_on_its_own_day()
{
	$case = tax_report_quebec();
	$case['order_refunds'] = array(tax_report_refund('2026-11-30', 8249), tax_report_refund('2026-12-01', 8249));

	$november = tax_report_run($case, 1498);
	$december = tax_report_run($case + array('from' => '2026-12-01', 'to' => '2026-12-31'), 0);

	pg_assert_same(array(1498, 749), array($november['total']['tax'], $november['total']['back']));
	pg_assert_same(array(0, 0, 749, -749), array($december['total']['taxable'], $december['total']['tax'], $december['total']['back'], $december['total']['rest']), 'an order of an earlier period');
	pg_assert_same(0, $december['orders']);

}

function test_tax_report_cancelled_order_waiting_for_its_refund_stays()
{
	// The money is with the shop until somebody gives it back by hand: the
	// period filed for the order must not lose it and get it back later.
	foreach (array('manual_required', 'failed', 'pending') as $status) {
		$answer = tax_report_run(tax_report_quebec(array('status' => 'cancelled', 'refund_status' => $status)), 1498);
		pg_assert_same(array(0, 1498), array($answer['total']['back'], $answer['total']['rest']), $status);
	}

	pg_assert_same(array(), tax_report_run(tax_report_quebec(array('status' => 'cancelled', 'refund_status' => '')), 0)['rows'], 'never paid: in no period');
}

function test_tax_report_order_cancelled_by_its_refund_stays_in_its_period()
{
	$case = tax_report_quebec(array('status' => 'cancelled'));
	$december = array('from' => '2026-12-01', 'to' => '2026-12-31');
	pg_assert_same(array(), tax_report_run($case, 0)['rows'], 'cancelled with no money given back: in no period');

	// Store credit points taken back write a row of no money.
	pg_assert_same(array(), tax_report_run($case + array('order_refunds' => array(tax_report_refund('2026-11-20', 0))), 0)['rows']);

	$figures = function ($answer) {
		return array($answer['total']['tax'], $answer['total']['back'], $answer['total']['rest']);
	};
	$refunded = $case + array('order_refunds' => array(tax_report_refund('2026-12-03', 16498)));
	pg_assert_same(array(1498, 0, 1498), $figures(tax_report_run($refunded, 1498)), 'the period filed for the order keeps its figure');
	pg_assert_same(array(0, 1498, -1498), $figures(tax_report_run($refunded + $december, 0)), 'the money is taken off on its own day');

	// A payment voided at the cancellation has no refund row, only the order's own mark.
	$case['orders'][0] = array('refund_status' => 'refunded', 'refunded_at' => tax_report_day('2026-12-03 09:00')) + $case['orders'][0];
	pg_assert_same(array(1498, 0, 1498), $figures(tax_report_run($case, 1498)));
	pg_assert_same(array(0, 1498, -1498), $figures(tax_report_run($case + $december, 0)));

	// Beside a row, the mark stands for the rest of the money alone.
	$case['order_refunds'] = array(tax_report_refund('2026-11-20', 8249));
	pg_assert_same(array(1498, 749, 749), $figures(tax_report_run($case, 1498)));
	pg_assert_same(array(0, 749, -749), $figures(tax_report_run($case + $december, 0)));

	// The rows hold all the money: the mark adds nothing.
	$case['order_refunds'] = array(tax_report_refund('2026-11-20', 16498));
	pg_assert_same(array(1498, 1498, 0), $figures(tax_report_run($case, 1498)));
	pg_assert_same(array(0, 0, 0), $figures(tax_report_run($case + $december, 0)));

	// Both in one period: nothing is left, and the order is still seen.
	unset($case['order_refunds']);
	$case['orders'][0]['refunded_at'] = tax_report_day('2026-11-25 09:00');
	$both = tax_report_run($case, 1498);
	pg_assert_same(array(1498, 1498, 0), $figures($both));
	pg_assert_same(1, $both['orders']);
	pg_assert_same(array(10000, 500, 0, 500, 0), $both['short']['CA GST 5.000']);
}

function test_tax_report_order_marked_refunded()
{
	$figures = function ($answer) {
		return array($answer['total']['tax'], $answer['total']['back'], $answer['total']['rest'], $answer['orders']);
	};
	$december = array('from' => '2026-12-01', 'to' => '2026-12-31');

	foreach (array('complete', 'cancelled') as $status) {
		// "Mark refund as processed": the day of the mark.
		$case = tax_report_quebec(array('status' => $status, 'refund_status' => 'refunded', 'refunded_at' => tax_report_day('2026-12-03 09:00')));
		pg_assert_same(array(1498, 0, 1498, 1), $figures(tax_report_run($case, 1498)));
		pg_assert_same(array(0, 1498, -1498, 0), $figures(tax_report_run($case + $december, 0)));

		// A mark without a day: on the order's own day, so the order is seen.
		foreach (array(0, null) as $day) {
			$case['orders'][0]['refunded_at'] = $day;
			pg_assert_same(array(1498, 1498, 0, 1), $figures(tax_report_run($case, 1498)));
			pg_assert_same(array(0, 0, 0, 0), $figures(tax_report_run($case + $december, 0)));
		}
	}
}

function test_tax_report_shipping_apart_of_many_orders_is_that_of_each()
{
	$case = array('orders' => array(), 'order_items' => array(), 'ship_tos' => array(), 'texts' => array('shipping_apart_since' => '1'), 'apart' => true);

	// Goods sent abroad without tax beside taxed goods at home; the third order has taxed goods alone.
	foreach (array(1 => array('0.000', '5.000'), 2 => array('5.000', '0.000'), 3 => array('5.000', '5.000')) as $id => $rates) {
		$case['orders'][] = array('id' => $id, 'order_date' => tax_report_day('2026-11-10 12:00'), 'shipping' => 2000, 'tax' => 0, 'total' => 22000);

		foreach ($rates as $n => $rate) {
			$case['ship_tos'][] = array('id' => $id * 10 + $n, 'order_id' => $id, 'country' => ((float) $rate > 0) ? 'CA' : 'US', 'shipping_cost' => 1000 + $id);
			$case['order_items'][] = array('id' => $id * 10 + $n, 'order_id' => $id, 'ship_to_id' => $id * 10 + $n, 'price' => 10000, 'tax_rate' => $rate);
		}
	}

	$apart = tax_report_run($case, 0)['apart'];
	pg_assert_same($apart['alone'], $apart['many']);
	pg_assert_same(1001, $apart['many'][1][10]['apart'] ?? null, 'the shipping of the goods without tax');
	pg_assert_false(isset($apart['many'][3][30]['apart']));
}

function test_tax_report_order_without_names_answers_the_same_figures()
{
	foreach (array(0, 1500) as $discount) {
		$named = tax_report_quebec(array('shipping' => 1150, 'surcharge' => 230, 'discount' => $discount, 'tax' => $discount ? 1348 : 1498, 'total' => ($discount ? 14848 : 16498) + 1380));
		$plain = $named;
		$plain['order_tax_parts'] = array();
		$tax = $named['orders'][0]['tax'];
		$counted = tax_report_run($plain, $tax)['total'];
		pg_assert_true($counted['charges'] > 0, 'the tax inside its charges is counted');

		// The names as the order's placing writes them.
		$gst = (int) round($counted['charges'] * 5 / 14.975);
		$named['order_tax_parts'][] = array('order_id' => 1, 'order_item_id' => null, 'name' => 'GST', 'rate' => '5.000', 'amount' => $gst);
		$named['order_tax_parts'][] = array('order_id' => 1, 'order_item_id' => null, 'name' => 'QST', 'rate' => '9.975', 'amount' => $counted['charges'] - $gst);
		$written = tax_report_run($named + array('written' => true), $tax);
		pg_assert_same($written['written'], $counted['charges'], 'what the placing writes');
		pg_assert_same($written['total'], $counted);

		$plain['order_refunds'] = $named['order_refunds'] = array(tax_report_refund('2026-11-20', 5000));
		pg_assert_same(tax_report_run($named, $tax)['total'], tax_report_run($plain, $tax)['total'], 'and gives the same back');

		foreach (array('lines:11=1', '') as $note) {
			$plain['order_refunds'][0]['notes'] = $named['order_refunds'][0]['notes'] = $note;
			pg_assert_same(tax_report_run($named, $tax)['total']['back'], tax_report_run($plain, $tax)['total']['back']);
		}

		$none = tax_report_run($plain + array('config' => array(array('erp_shipping_tax' => 'none'))), $tax);
		pg_assert_same(0, $none['total']['charges'], 'a shop whose charges carry no tax');
	}
}

function test_tax_report_refund_of_lines_on_the_orders_page_is_a_return()
{
	$case = tax_report_quebec();

	foreach (array($case['order_tax_parts'], array()) as $parts) {
		$case['order_tax_parts'] = $parts;
		$back = function (array $refund, array $items = array()) use ($case) {
			return tax_report_run($case + array('order_refunds' => array($refund), 'order_return_items' => $items), 1498)['total']['back'];
		};

		pg_assert_same(749, $back(tax_report_refund('2026-11-20', 5749, array('notes' => 'lines:11=1'))));
		pg_assert_same(749, $back(tax_report_refund('2026-11-20', 5749, array('refund_type' => 'return', 'notes' => 'Return request #5')), array(array('return_id' => 5, 'order_item_id' => 11, 'quantity' => 1))));
	}
}

// An unpaid order of 2 x 100.00 and 3 x 40.00 taxed 10 %, and its refunds.
function tax_report_unpaid(array $refunds, array $order = array())
{
	return array(
		'orders' => array($order + array('id' => 1, 'type' => 'local', 'order_date' => tax_report_day('2026-11-10 12:00'), 'tax' => 3200, 'total' => 35200)),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'price' => 10000, 'quantity' => 2, 'tax_total' => 2000, 'tax_rate' => '10.000', 'tax_country' => ''),
			array('id' => 12, 'order_id' => 1, 'price' => 4000, 'quantity' => 3, 'tax_total' => 1200, 'tax_rate' => '10.000', 'tax_country' => ''),
		),
		'order_refunds' => $refunds,
	);
}

// The tax, the tax given back and what is left of a month of 2026.
function tax_report_month(array $case, $tax, $month = '11')
{
	$total = tax_report_run(array('from' => '2026-' . $month . '-01', 'to' => '2026-' . $month . '-30') + $case, $tax)['total'];

	return array($total['back'], $total['rest']);
}

function test_tax_report_units_taken_off_an_unpaid_order_take_their_tax()
{
	$one = tax_report_refund('2026-11-20', 0, array('notes' => 'lines:12=1'));

	pg_assert_same(array(400, 2800), tax_report_month(tax_report_unpaid(array($one)), 3200), "the order's own lines");
	pg_assert_same(array(400, 2800), tax_report_month(tax_report_unpaid(array(array('notes' => 'lines@7:31=1 points-lines:12=1') + $one)), 3200), "the invoice's lines");
	pg_assert_same(array(400, 2800), tax_report_month(tax_report_unpaid(array(array('notes' => 'Reward points taken back: 5 lines:12=1') + $one)), 3200), "the units' reward points went back with them");
	pg_assert_same(array(1200, 2000), tax_report_month(tax_report_unpaid(array($one, array('notes' => 'lines:12=2') + $one, $one)), 3200), 'never more than the line holds');
	pg_assert_same(array(3200, 0), tax_report_month(tax_report_unpaid(array(array('notes' => 'lines:11=2,12=3') + $one)), 3200), 'every unit');
}

function test_tax_report_units_taken_off_an_unpaid_order_stand_on_their_own_day()
{
	$case = tax_report_unpaid(array(tax_report_refund('2026-12-03', 0, array('notes' => 'lines:12=1'))));

	pg_assert_same(array(0, 3200), tax_report_month($case, 3200));
	pg_assert_same(array(400, -400), tax_report_month($case, 0, '12'));
}

function test_tax_report_other_refunds_of_nothing_count_nothing()
{
	foreach (array(
		'a record of store credit points' => array('refund_type' => 'points', 'notes' => 'Reward points taken by the cancellation: 5 user:3'),
		'one that names units' => array('refund_type' => 'points', 'notes' => 'Reward points taken by the cancellation: 5 user:3 lines:12=1'),
		'no units' => array('notes' => null),
		'no goods' => array('notes' => 'lines:-1=1'),
		'a unit of another order' => array('notes' => 'lines:99=1'),
	) as $what => $row) {
		pg_assert_same(array(0, 3200), tax_report_month(tax_report_unpaid(array(tax_report_refund('2026-11-20', 0, $row))), 3200), $what);
	}

	// A paid refund that failed at the payment service keeps its units with 0.
	$case = tax_report_unpaid(array(tax_report_refund('2026-11-20', 0, array('id' => 8, 'notes' => 'lines:12=1'))), array('refunded_amount' => 0));
	$case['order_refund_attempts'] = array(array('order_id' => 1, 'order_refund_id' => 8, 'amount' => 4400, 'status' => 'refused'));
	pg_assert_same(array(0, 3200), tax_report_month($case, 3200), 'the money came back to the store');

	$case['order_refunds'][] = tax_report_refund('2026-11-21', 4400, array('id' => 9));
	pg_assert_same(array(400, 2800), tax_report_month($case, 3200), 'and was given another way');

	// A site without the notes of its refunds.
	$case = tax_report_unpaid(array()) + array('without' => array('order_refunds' => array('notes')));
	$case['order_refunds'] = array(array('order_id' => 1, 'amount_cents' => 0, 'refund_type' => 'refund', 'created_at' => '2026-11-20 10:00:00'));
	pg_assert_same(array(0, 3200), tax_report_month($case, 3200), 'no notes column');
}

function test_tax_report_unpaid_order_cancelled_later_stays_out()
{
	foreach (array('2026-11-20' => '11', '2026-12-03' => '12') as $day => $month) {
		$case = tax_report_unpaid(array(tax_report_refund($day, 0, array('notes' => 'lines:12=1'))), array('status' => 'cancelled'));
		pg_assert_same(array(0, 0), tax_report_month($case, 0, $month));
		pg_assert_same(array(), tax_report_run($case + array('from' => '2026-11-01', 'to' => '2026-12-31'), 0)['rows']);
	}
}

function test_tax_report_units_taken_off_before_the_payment_count_once()
{
	$off = tax_report_refund('2026-11-20', 0, array('notes' => 'lines:12=1'));
	$rest = array('status' => 'cancelled', 'refund_status' => 'refunded', 'refunded_at' => tax_report_day('2026-12-03 12:00'));

	// 308.00 was left to pay and was paid: half of it back is half of its tax.
	pg_assert_same(array(1800, 1400), tax_report_month(tax_report_unpaid(array($off, tax_report_refund('2026-11-25', 15400))), 3200), 'money of what was paid later');
	pg_assert_same(array(3200, 0), tax_report_month(tax_report_unpaid(array($off, tax_report_refund('2026-11-25', 30800))), 3200), 'all that was paid later');
	pg_assert_same(array(800, 2400), tax_report_month(tax_report_unpaid(array($off, tax_report_refund('2026-11-25', 4400, array('notes' => 'lines:12=1')))), 3200), 'a second unit, paid');

	// Cancelled after the payment: the two months add up to the order's tax.
	$case = tax_report_unpaid(array($off, tax_report_refund('2026-12-03', 30800)), $rest);
	pg_assert_same(array(400, 2800), tax_report_month($case, 3200));
	pg_assert_same(array(2800, -2800), tax_report_month($case, 0, '12'));
	pg_assert_same(array(2800, -2800), tax_report_month(tax_report_unpaid(array($off), $rest), 0, '12'), 'a payment voided');
}

function test_tax_report_units_taken_off_an_order_in_another_currency()
{
	$case = tax_report_unpaid(array(tax_report_refund('2026-11-20', 0, array('notes' => 'lines:12=1'))), array('charged_currency' => 'USD', 'charged_rate' => '1.5'));
	$figures = tax_report_run($case, 4800)['total'];
	pg_assert_same(array(600, 4200), array($figures['back'], $figures['rest']));
}

function test_tax_report_answers_what_each_order_answers_alone()
{
	$case = array('alone' => true, 'orders' => array(), 'order_items' => array(), 'order_tax_parts' => array(), 'order_refunds' => array());
	mt_srand(11);
	$tax = 0;

	for ($id = 1; $id <= 20; $id++) {
		$discount = ($id % 2) ? mt_rand(1, 3000) : 0;
		$charged = $discount ? (int) round(1498 * (15000 - $discount) / 15000) : 1498;
		$one = tax_report_quebec(array('id' => $id, 'discount' => $discount, 'tax' => $charged, 'shipping' => 1150, 'total' => 15000 - $discount + $charged + 1150));
		$case['orders'][] = $one['orders'][0];

		foreach ($one['order_items'] as $item) {
			$case['order_items'][] = array('id' => $id * 100 + $item['id'], 'order_id' => $id) + $item;
		}

		foreach ($one['order_tax_parts'] as $part) {
			$case['order_tax_parts'][] = array('order_id' => $id, 'order_item_id' => $id * 100 + $part['order_item_id']) + $part;
		}

		$case['order_tax_parts'][] = array('order_id' => $id, 'order_item_id' => null, 'name' => 'GST', 'rate' => '5.000', 'amount' => 35);
		$case['order_tax_parts'][] = array('order_id' => $id, 'order_item_id' => null, 'name' => 'QST', 'rate' => '9.975', 'amount' => 70);
		$tax += $charged;
	}

	$answer = tax_report_run($case, $tax);

	foreach (array('CA GST 5.000', 'CA QST 9.975') as $name) {
		pg_assert_same($answer['one']['charged'][$name], $answer['short'][$name][1] + $answer['short'][$name][2], $name);
	}

	// Money given back without saying for which goods.
	foreach (array(1, 4999, 8249, 16498) as $money) {
		$one = tax_report_quebec(array('refunded_amount' => $money)) + array('alone' => true, 'order_refunds' => array(tax_report_refund('2026-11-20', $money)));
		$answer = tax_report_run($one, 1498);
		pg_assert_same(array_sum($answer['one']['back']), $answer['total']['back'], $money . ' given back');
		pg_assert_same($answer['one']['back']['CA GST 5.000'] ?? 0, $answer['short']['CA GST 5.000'][3], $money . ' given back, GST');
	}
}

function test_tax_report_orders_without_names()
{
	$day = tax_report_day('2026-11-10 12:00');
	$answer = tax_report_run(array(
		'orders' => array(
			array('id' => 1, 'order_date' => $day, 'tax' => 1300, 'total' => 11300),
			array('id' => 2, 'order_date' => $day, 'tax' => 1900, 'total' => 11900, 'billing_country' => 'EL'),
			array('id' => 3, 'order_date' => $day, 'tax' => 250, 'total' => 5250, 'billing_country' => 'US'),
			array('id' => 4, 'order_date' => $day, 'tax' => 0, 'total' => 10000, 'tax_exempt' => 1),
		),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'price' => 10000, 'tax_total' => 1300, 'tax_rate' => '13.000', 'tax_country' => ''),
			array('id' => 21, 'order_id' => 2, 'price' => 10000, 'tax_total' => 1900, 'tax_rate' => '19.000', 'tax_country' => 'DE'),
			// An order from before the rate and the country were kept.
			array('id' => 31, 'order_id' => 3, 'price' => 5000, 'tax' => 200, 'tax_total' => 200, 'ship_to_id' => 9),
			array('id' => 41, 'order_id' => 4, 'price' => 10000, 'tax_total' => 0, 'tax_rate' => '13.000', 'tax_country' => ''),
		),
		'ship_tos' => array(array('id' => 9, 'country' => 'MX')),
	), 3450);

	pg_assert_same(array(
		'CA  0.000' => array(10000, 0, 0, 0, 0),
		'CA  13.000' => array(10000, 1300, 0, 0, 1300),
		'DE  19.000' => array(10000, 1900, 0, 0, 1900),
		'MX  4.000' => array(5000, 200, 0, 0, 200),
		// What the order's own tax holds beyond its lines.
		'US' => array(0, 50, 0, 0, 50),
	), $answer['short']);
}

function test_tax_report_other_currency()
{
	$case = tax_report_quebec(array('charged_currency' => 'USD', 'charged_rate' => '1.400000'));
	$answer = tax_report_run($case, 2097);

	pg_assert_same(array(14000, 700), array_slice($answer['short']['CA GST 5.000'], 0, 2));
	pg_assert_same(array(14000, 1397), array_slice($answer['short']['CA QST 9.975'], 0, 2));

	$case['order_refunds'] = array(tax_report_refund('2026-11-12', 8249));
	pg_assert_same(1049, tax_report_run($case, 2097)['total']['back'], 'half of the money, in the order\'s currency');
}

function test_tax_report_period_is_cut_in_the_sites_zone()
{
	$orders = array();
	$items = array();

	foreach (array('2026-10-31 23:59:59', '2026-11-01 00:00:00', '2026-11-30 23:59:59', '2026-12-01 00:00:00') as $id => $day) {
		$orders[] = array('id' => $id + 1, 'order_date' => tax_report_day($day), 'tax' => 10 ** $id, 'total' => 0);
		$items[] = array('id' => $id + 1, 'order_id' => $id + 1, 'price' => 100000, 'tax_total' => 10 ** $id, 'tax_rate' => '5.000');
	}

	pg_assert_same(2, tax_report_run(array('orders' => $orders, 'order_items' => $items), 110)['orders']);
}

function test_tax_report_csv_is_the_table()
{
	$case = tax_report_quebec();
	$answer = tax_report_run($case, 1498);

	pg_assert_same(array(
		array('Country', 'Name', 'Rate', 'Taxable', 'Tax', 'Back', 'Left'),
		array('CA', 'GST', '5', '100.00', '5.00', '0.00', '5.00'),
		array('CA', 'QST', '9.975', '100.00', '9.98', '0.00', '9.98'),
		array('CA', 'VAT', '0', '50.00', '0.00', '0.00', '0.00'),
		array('Total', '', '', '150.00', '14.98', '0.00', '14.98'),
	), $answer['csv']);

	// The charges' column stands only where a charge holds tax.
	$case['order_tax_parts'][] = array('order_id' => 1, 'order_item_id' => null, 'name' => '', 'rate' => '5.000', 'amount' => 35);
	pg_assert_same(array('CA', 'Other tax', '5', '0.00', '0.00', '0.35', '0.00', '0.35'), tax_report_run($case, 1498)['csv'][3], 'a charge\'s tax without a name beside named ones');

	// A name a spreadsheet would run as a formula is written as text.
	$case['order_tax_parts'][] = array('order_id' => 1, 'order_item_id' => null, 'name' => '=1+1', 'rate' => '5.000', 'amount' => 35);
	pg_assert_contains("'=1+1", json_encode(tax_report_run($case, 1498)['csv']), 'a formula in a name is guarded');
}

function test_tax_report_words_of_a_tax_without_a_name()
{
	// One order with names, its last goods from a zone without them; one order that keeps no name at all.
	$case = tax_report_quebec(array('tax' => 1748, 'total' => 16748));
	$case['order_items'][1] = array('tax_total' => 250, 'tax_rate' => '5.000') + $case['order_items'][1];
	$named = tax_report_run($case, 1748);
	pg_assert_same(array('GST', 'QST', 'Other tax', ''), array_column(array_slice($named['csv'], 1), 1));
	pg_assert_same(false, $named['unnamed'], 'every order of the period keeps its names');

	$case['orders'][] = array('id' => 2, 'order_date' => tax_report_day('2026-11-11 12:00'), 'tax' => 500, 'total' => 10500);
	$case['order_items'][] = array('id' => 21, 'order_id' => 2, 'price' => 10000, 'quantity' => 1, 'tax_total' => 500, 'tax_rate' => '5.000', 'tax_country' => '');
	$both = tax_report_run($case, 2248);
	pg_assert_same(array(
		array('CA', 'GST', '5', '100.00', '5.00', '0.00', '5.00'),
		array('CA', 'QST', '9.975', '100.00', '9.98', '0.00', '9.98'),
		array('CA', 'Other tax', '5', '50.00', '2.50', '0.00', '2.50'),
		array('CA', 'VAT', '5', '100.00', '5.00', '0.00', '5.00'),
		array('Total', '', '', '250.00', '22.48', '0.00', '22.48'),
		array('The line about VAT', '', '', '', '', '', ''),
	), array_slice($both['csv'], 1));
	pg_assert_same(true, $both['unnamed']);

	// Goods sold without tax have no name to miss.
	$case = array('orders' => array(array('id' => 1, 'order_date' => tax_report_day('2026-11-10 12:00'), 'total' => 5000)), 'order_items' => array(array('id' => 11, 'order_id' => 1, 'price' => 5000, 'tax_rate' => '0.000')));
	pg_assert_same(false, tax_report_run($case, 0)['unnamed']);

	// The refund of such an order in a later period is told as well.
	$case = array('from' => '2026-12-01', 'to' => '2026-12-31', 'orders' => array(array('id' => 1, 'order_date' => tax_report_day('2026-11-10 12:00'), 'tax' => 500, 'total' => 10500)),
		'order_items' => array(array('id' => 11, 'order_id' => 1, 'price' => 10000, 'tax_total' => 500, 'tax_rate' => '5.000')), 'order_refunds' => array(tax_report_refund('2026-12-03', 10500)));
	pg_assert_same(true, tax_report_run($case, 0)['unnamed']);
}

function test_tax_report_period()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/tax_report.php';

	$year = pg_tax_report_period('year', '2025', '2026-02-10');
	pg_assert_same(array('2025', '2025-01-01', '2025-12-31', ''), array($year['value'], $year['from'], $year['to'], $year['error']));
	$bad = pg_tax_report_period('year', '1', '2026-02-10');
	pg_assert_same(array('2026', true), array($bad['value'], $bad['error'] !== ''));
	pg_assert_same('2026-01-01', pg_tax_report_period('quarter', '', '2026-02-10')['from']);
	pg_assert_same(array('2026', '2025'), array_slice(pg_tax_report_period_values('year', '2026-02-10'), 0, 2));
}

function test_tax_report_screen_has_the_store_right()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/tax_report.php');
	$report = strpos($page, 'pg_tax_report_read(');
	$right = strpos($page, 'validate_ecommerce_access($user);');

	pg_assert_true(($right !== false) && ($report !== false) && ($right < $report), 'a person without the right gets neither the table nor the CSV');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/panel_screens.php'), "array('ecommerce', 'Store', 'Tax Report',") !== false, 'the search offers it with the same right');
}

function test_tax_report_queries_do_not_grow_with_the_orders()
{
	$one = tax_report_quebec();
	$one['order_refunds'] = array(tax_report_refund('2026-11-12', 1000));
	$many = $one;

	for ($id = 2; $id <= 40; $id++) {
		$many['orders'][] = array('id' => $id) + $one['orders'][0];
		$many['order_items'][] = array('id' => $id * 100, 'order_id' => $id) + $one['order_items'][0];
		$many['order_refunds'][] = array('order_id' => $id) + $one['order_refunds'][0];
	}

	pg_assert_same(tax_report_run($one, 1498)['queries'], tax_report_run($many, 1498 * 40)['queries']);
}

function test_tax_report_adds_up_over_random_orders()
{
	mt_srand(7);
	$case = array('orders' => array(), 'order_items' => array(), 'order_tax_parts' => array(), 'order_refunds' => array());
	$sum = 0;

	for ($id = 1; $id <= 60; $id++) {
		$tax = 0;
		$goods = 0;

		for ($line = 1; $line <= mt_rand(1, 4); $line++) {
			$price = mt_rand(1, 9999);
			$quantity = mt_rand(1, 3);
			$gst = (int) round($price * $quantity * 0.05);
			$qst = (int) round($price * $quantity * 0.09975);
			$key = $id * 10 + $line;
			$case['order_items'][] = array('id' => $key, 'order_id' => $id, 'price' => $price, 'quantity' => $quantity, 'tax_total' => $gst + $qst, 'tax_rate' => '14.975');
			$case['order_tax_parts'][] = array('order_id' => $id, 'order_item_id' => $key, 'name' => 'GST', 'rate' => '5.000', 'amount' => $gst);
			$case['order_tax_parts'][] = array('order_id' => $id, 'order_item_id' => $key, 'name' => 'QST', 'rate' => '9.975', 'amount' => $qst);
			$tax += $gst + $qst;
			$goods += $price * $quantity;
		}

		$discount = mt_rand(0, 1) ? (int) round($goods / 7) : 0;
		$tax = $discount ? (int) round(($goods - $discount) * 0.14975) : $tax;
		$total = $goods - $discount + $tax;
		$case['orders'][] = array('id' => $id, 'order_date' => tax_report_day('2026-11-10 12:00'), 'discount' => $discount, 'tax' => $tax, 'total' => $total);
		$first = intdiv($total, 3);

		foreach (array($first, $total - $first) as $amount) {
			$case['order_refunds'][] = array('order_id' => $id) + tax_report_refund('2026-11-12', $amount);
		}

		$sum += $tax;
	}

	$answer = tax_report_run($case, $sum);

	foreach ($answer['rows'] as $row) {
		pg_assert_same(0, $row['rest'], 'everything was given back: ' . $row['name']);
	}
}
