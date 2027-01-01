<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One invoice of several orders, one of them paid through a payment service:
 * when the service's money counts beside the receipts of the invoice. Three
 * orders of 120.00, 84.00 and 65.40 on an invoice of 269.40, the 84.00 paid
 * through the service on 10 December. What is asked for, the credit limit,
 * the late fee and the held money follow the note of the order's ERP card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/ledger.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/credit_paid_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/held_money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');

// The orders as erp_overdue_orders() gives them. A receipt is its day and
// amount; a third value is the day it was taken back.
function erp_shared_invoice_service_money_test_orders($receipts, $changes = array(), $totals = array(1 => 12000, 2 => 8400, 3 => 6540))
{
	$moves = array();
	$orders = array();

	foreach ($receipts as $number => $receipt) {
		$moves[] = array('receipt' => $number, 'date' => $receipt[0], 'amount' => $receipt[1]);

		if (isset($receipt[2])) {
			$moves[] = array('receipt' => $number, 'date' => $receipt[2], 'amount' => -$receipt[1]);
		}
	}

	$changes += array(2 => array('paid_at' => strtotime('2026-12-10 12:00:00')));

	foreach ($totals as $id => $total) {
		$orders[] = ($changes[$id] ?? array()) + array('id' => $id, 'status' => 'complete', 'paid_at' => 0, 'total' => $total,
			'returned' => 0, 'returns' => array(), 'invoices' => array(5), 'receipts' => array(5 => $moves));
	}

	return $orders;
}

// What each reader says at the end: asked for, the paid part of the credit
// limit, what the late fee and the held money still count, and whether the
// card of order 2 says that its receipt is missing.
function erp_shared_invoice_service_money_test_read($orders)
{
	$moves = $orders[0]['receipts'][5];
	$total = array_sum(array_column($orders, 'total'));
	$open = $total - array_sum(array_column($moves, 'amount'));
	$row = array('id' => 5, 'order_id' => 0, 'open' => $open, 'open_base' => $open);
	$asked = erp_overdue_unpaid_documents(array($row), $orders);
	$parts = $asked ? erp_credit_paid_parts(array($row), $orders, array()) : array(5 => $row);
	$booked = array_map(function ($move) {
		return array('date' => $move['date'], 'amount' => $move['amount']);
	}, $moves);
	$credits = array_map(function ($move) {
		return array('invoice_id' => 5, 'day' => $move['date'], 'amount' => $move['amount']);
	}, $moves);
	$fee = erp_late_fee_order_facts(array(array('id' => 5, 'order_id' => 0, 'effective_due' => '2026-12-01', 'grand_total' => $total, 'reductions' => $booked)), $orders, array());
	$held = erp_held_money_paid_credits(array(array('id' => 5, 'order_id' => 0, 'grand_total' => $total)), $orders, '2026-12-31', $credits);

	return array(
		'asked' => $asked ? $asked[0]['open'] : 0,
		'limit' => $open - ($parts[5]['open'] ?? 0),
		'fee' => $total - array_sum(array_column($fee[0]['reductions'], 'amount')),
		'held' => $open - array_sum(array_column($held, 'amount')),
		'card' => isset(erp_auto_receipt_shared_waiting($orders, erp_auto_receipt_shared_receipts($moves))[2]),
	);
}

function erp_shared_invoice_service_money_test_same($asked, $card, $orders, $label)
{
	pg_assert_same(array('asked' => $asked, 'limit' => $asked, 'fee' => $asked, 'held' => $asked, 'card' => $card),
		erp_shared_invoice_service_money_test_read($orders), $label);
}

function test_erp_shared_invoice_service_money_is_not_asked_for_again()
{
	$orders = 'erp_shared_invoice_service_money_test_orders';
	$same = 'erp_shared_invoice_service_money_test_same';

	$same(18540, true, $orders(array()), 'before any receipt');
	$same(0, true, $orders(array(array('2026-12-15', 18540))), 'the customer paid all they were asked for');
	$same(18540, false, $orders(array(array('2026-12-12', 8400))), 'the receipt of the service first');
	$same(8540, true, $orders(array(array('2026-12-15', 10000))), 'a part of the rest');
	$same(8540, false, $orders(array(array('2026-12-15', 10000), array('2026-12-20', 8400))), 'the receipt of the service after a part');
	$same(0, false, $orders(array(array('2026-12-15', 18540), array('2026-12-20', 8400))), 'both: the invoice is closed');
	$same(0, true, $orders(array(array('2026-12-15', 26940))), 'one receipt of all of it');
}

function test_erp_shared_invoice_service_money_waits_again_for_a_receipt_taken_back()
{
	erp_shared_invoice_service_money_test_same(18540, true,
		erp_shared_invoice_service_money_test_orders(array(array('2026-12-12', 8400, '2026-12-14'))), 'the receipt of the service');
	erp_shared_invoice_service_money_test_same(18540, true,
		erp_shared_invoice_service_money_test_orders(array(array('2026-12-15', 18540, '2026-12-18'))), 'the receipt of the rest: asked for as before it');
}

function test_erp_shared_invoice_service_money_of_two_orders_paid_out_together()
{
	$paid = array(3 => array('paid_at' => strtotime('2026-12-11 12:00:00')));

	erp_shared_invoice_service_money_test_same(0, true, erp_shared_invoice_service_money_test_orders(array(array('2026-12-15', 12000)), $paid), 'both wait');
	erp_shared_invoice_service_money_test_same(12000, false, erp_shared_invoice_service_money_test_orders(array(array('2026-12-15', 14940)), $paid), 'one receipt of their sum');
	erp_shared_invoice_service_money_test_same(12000, false, erp_shared_invoice_service_money_test_orders(array(array('2026-12-15', 8400)), $paid), 'the other of the two still waits');
}

// Known limits, kept as they are: a receipt names no order, and the amount is
// all there is to tell it by.
function test_erp_shared_invoice_service_money_known_limits()
{
	erp_shared_invoice_service_money_test_same(14940, false,
		erp_shared_invoice_service_money_test_orders(array(array('2026-12-15', 8400)), array(), array(1 => 8400, 2 => 8400, 3 => 6540)),
		'the customer paid another order of the same amount: taken for the money of the service, so 84.00 too much is asked for');
	erp_shared_invoice_service_money_test_same(10340, true,
		erp_shared_invoice_service_money_test_orders(array(array('2026-12-15', 8200))),
		'the money of the service booked without its commission of 2.00: counted twice, so 82.00 too little is asked for');
}

function test_erp_shared_invoice_service_money_day_by_day()
{
	$days = function ($receipts, $changes = array()) {
		$orders = erp_shared_invoice_service_money_test_orders($receipts, $changes);
		$booked = $orders[0]['receipts'][5];
		$rows = array_merge($booked, erp_overdue_shared_reductions(erp_overdue_shared_orders($orders)[5], $booked, '2026-12-01'));
		$left = array();

		foreach (array('2026-12-09', '2026-12-10', '2026-12-15', '2026-12-20') as $day) {
			$left[] = 26940 - array_sum(array_column(array_filter($rows, function ($row) use ($day) {
				return $row['date'] <= $day;
			}), 'amount'));
		}

		return $left;
	};

	pg_assert_same(array(26940, 18540, 18540, 18540), $days(array()), 'from the day the service took it');
	pg_assert_same(array(26940, 18540, 0, 0), $days(array(array('2026-12-15', 18540))), 'the rest paid: no day after it earns a fee');
	pg_assert_same(array(26940, 18540, 18540, 18540), $days(array(array('2026-12-15', 8400))), 'not from the day its receipt was written');
	pg_assert_same(array(26940, 18540, 8540, 8540), $days(array(array('2026-12-15', 10000), array('2026-12-20', 8400))), 'a part, then the receipt of the service');
	pg_assert_same(array(16940, 8540, 8540, 8540), $days(array(array('2026-12-05', 10000))), 'a part before the service took its money');
	pg_assert_same(array(26940, 18540, 18540, 18540), $days(array(array('2026-12-12', 8400, '2026-12-18'))), 'its receipt taken back');
}

// Order 3 cancelled unpaid. The days are the 1st, 5th, 10th, 15th and 20th of
// December, the invoice due on the 1st.
function test_erp_shared_invoice_service_money_beside_an_order_cancelled_unpaid()
{
	$days = function ($receipts, $cancelled_at, $changes = array(), $cancelled_on = '2026-12-01') {
		$orders = erp_shared_invoice_service_money_test_orders($receipts, $changes
			+ array(2 => array(), 3 => array('status' => 'cancelled', 'cancelled_at' => $cancelled_at ? strtotime($cancelled_at . ' 12:00:00') : null)));
		$booked = $orders[0]['receipts'][5];
		$rows = array_merge($booked, erp_overdue_shared_reductions(erp_overdue_shared_orders($orders)[5], $booked, $cancelled_on));

		return array_map(function ($day) use ($rows) {
			return 26940 - array_sum(array_column(array_filter($rows, function ($row) use ($day) {
				return $row['date'] <= $day;
			}), 'amount'));
		}, array('2026-12-01', '2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20'));
	};
	$rest = array(array('2026-12-10', 20400));

	pg_assert_same(array(20400, 20400, 0, 0, 0), $days($rest, '2026-12-05'), 'cancelled, then the others paid');
	pg_assert_same(array(20400, 20400, 0, 0, 0), $days($rest, '2026-11-20'), 'cancelled before the invoice was due');
	pg_assert_same(array(20400, 20400, 6540, 0, 0), $days($rest, '2026-12-15'), 'the days before the cancel keep their figure');
	pg_assert_same(array(20400, 20400, 6540, 6540, 6540), $days($rest, ''), 'no day of the cancel kept: none is made up');
	pg_assert_same(array(20400, 20400, 15400, 15400, 15400), $days(array(array('2026-12-10', 5000)), '2026-12-05'), 'a part receipt pays the orders that stand');
	pg_assert_same(array(15400, 15400, 15400, 0, 0), $days(array(array('2026-11-28', 5000), array('2026-12-15', 15400)), '2026-11-30'), 'a part came before the cancel');
	pg_assert_same(array(20400, 20400, 0, 0, 0), $days(array(array('2026-12-10', 26940)), '2026-12-05'), 'the cancelled one paid for too: no day below nothing');
	pg_assert_same(array(20400, 20400, 0, 20400, 20400), $days(array(array('2026-12-10', 20400, '2026-12-15')), '2026-12-05'), 'the receipt taken back');

	$service = array(2 => array('paid_at' => strtotime('2026-12-05 12:00:00')));
	pg_assert_same(array(20400, 12000, 12000, 0, 0), $days(array(array('2026-12-15', 12000)), '2026-12-05', $service), 'one of the others paid through a service');

	$all = array_fill_keys(array(1, 2), array('status' => 'cancelled', 'cancelled_at' => strtotime('2026-12-05 12:00:00')));
	pg_assert_same(array(0, 0, 0, 0, 0), $days(array(array('2026-12-10', 5000)), '2026-12-05', $all), 'every order cancelled');

	$two = array(2 => array('status' => 'cancelled', 'cancelled_at' => strtotime('2026-12-15 12:00:00')));
	pg_assert_same(array(12000, 12000, 8400, 0, 0), $days(array(array('2026-12-10', 12000)), '2026-12-05', $two), 'two cancelled, each from its own day');

	$restored = array(3 => array('status' => 'complete', 'cancelled_at' => null));
	pg_assert_same(array(26940, 26940, 6540, 6540, 6540), $days($rest, '', $restored), 'restored: owed like any other');
	pg_assert_same(array(26940, 26940, 6540, 6540, 6540), $days($rest, '2026-12-05', array(), ''), 'a reader that keeps the cancelled ones');
}

// The credit note of the cancelled order takes its amount off once.
function test_erp_shared_invoice_service_money_beside_a_cancelled_order_that_went_back()
{
	$left = function ($back, $receipts) {
		$returns = array(array('date' => '2026-12-15', 'amount' => $back));
		$orders = erp_shared_invoice_service_money_test_orders($receipts, array(2 => array(), 3 => array('status' => 'cancelled',
			'cancelled_at' => strtotime('2026-12-05 12:00:00'), 'returned' => $back, 'returns' => $returns)));
		$booked = array_merge($orders[0]['receipts'][5], array(array('returned' => true) + $returns[0]));
		$rows = array_merge($booked, erp_overdue_shared_reductions(erp_overdue_shared_orders($orders)[5], $booked, '2026-12-01'));

		return array_map(function ($day) use ($rows) {
			return 26940 - array_sum(array_column(array_filter($rows, function ($row) use ($day) {
				return $row['date'] <= $day;
			}), 'amount'));
		}, array('2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20'));
	};

	pg_assert_same(array(20400, 20400, 20400, 20400), $left(6540, array()), 'nothing paid');
	pg_assert_same(array(20400, 15400, 15400, 15400), $left(6540, array(array('2026-12-10', 5000))), 'a part paid');
	pg_assert_same(array(20400, 15400, 15400, 15400), $left(4000, array(array('2026-12-10', 5000))), 'a part of it went back');
	pg_assert_same(array(20400, 0, 0, 0), $left(6540, array(array('2026-12-10', 20400))), 'the others paid');
}

// The cancelled amount stands on the account until the shop takes it out: off
// the open invoices alone, the money the customer holds there read as less.
function test_erp_shared_invoice_service_money_held_keeps_an_order_cancelled_unpaid()
{
	$orders = erp_shared_invoice_service_money_test_orders(array(), array(2 => array(), 3 => array('status' => 'cancelled', 'cancelled_at' => strtotime('2026-12-05 12:00:00'))));

	$doc = array('id' => 5, 'order_id' => 0, 'direction' => 'sales', 'currency' => 'USD', 'exchange_rate' => 1, 'issue_date' => '2026-11-20',
		'effective_due' => '2026-12-01', 'grand_total' => 26940, 'reductions' => array());
	$credits = erp_held_money_paid_credits(array($doc), $orders, '2026-12-31');
	pg_assert_same(array(), $credits);

	// 100.00 came in on the 10th and is matched to no invoice.
	$held = erp_held_money_day_sums(array(
		array('day' => '2026-11-20', 'currency' => 'USD', 'at_par' => 1, 'position' => 26940),
		array('day' => '2026-12-10', 'currency' => 'USD', 'at_par' => 1, 'position' => -10000),
	), array($doc), $credits, 'USD', false)['held'];
	pg_assert_same(array('2026-12-10' => array('USD' => 10000)), $held, 'all of it is held');

	$covered = erp_held_money_cover(erp_late_fee_order_facts(array($doc), $orders, array()), $held, 'USD', false);
	pg_assert_same(10400, 26940 - array_sum(array_column($covered[0]['reductions'], 'amount')), 'the fee counts what the reminder asks: 204.00 less 100.00');
}

// What the reminder asks on the last day is what that day's fee counts.
function test_erp_shared_invoice_service_money_the_fee_and_the_reminder_ask_the_same()
{
	foreach (array(0, 5000, 12000, 20400, 23000, 26940) as $received) {
		foreach (array(0, strtotime('2026-12-06 12:00:00')) as $paid_at) {
			$orders = erp_shared_invoice_service_money_test_orders($received ? array(array('2026-12-10', $received)) : array(), array(
				2 => array('paid_at' => $paid_at),
				3 => array('status' => 'cancelled', 'cancelled_at' => strtotime('2026-12-05 12:00:00')),
			));
			$row = array('id' => 5, 'order_id' => 0, 'account_id' => 3, 'currency' => 'USD', 'exchange_rate' => 1,
				'open' => 26940 - $received, 'open_base' => 26940 - $received, 'phase' => 'new', 'title' => 'A');
			$asked = 0;

			if ($row['open'] > 0) {
				$sorted = erp_overdue_notify_sort(array($row + array('cancelled_open' => erp_overdue_cancelled_open($row, $orders))), array());
				$asked = (int) array_sum(array_column(erp_overdue_asked_of_customer($sorted['new'], $orders), 'money_left'));
			}

			pg_assert_same($asked, erp_shared_invoice_service_money_test_read($orders)['fee'], $received . ' received, ' . ($paid_at ? 'one' : 'none') . ' paid through a service');
		}
	}
}

function test_erp_shared_invoice_service_money_of_a_cancelled_order()
{
	$gone = array(2 => array('status' => 'cancelled', 'paid_at' => strtotime('2026-12-10 12:00:00')));
	$read = erp_shared_invoice_service_money_test_read(erp_shared_invoice_service_money_test_orders(array(array('2026-12-15', 18540)), $gone));

	pg_assert_same(array(0, 0, 0, 0), array($read['asked'], $read['limit'], $read['fee'], $read['held']), 'paid through the service, then cancelled');

	$orders = array(
		array('id' => 4, 'status' => 'cancelled', 'paid_at' => 500, 'total' => 8400),
		array('id' => 9, 'status' => 'complete', 'paid_at' => 900, 'total' => 8400),
	);
	pg_assert_same(array(4 => true), erp_auto_receipt_shared_waiting($orders, array(8400)), 'the one that stands has its receipt first, as its card says');
}

function test_erp_shared_invoice_service_money_goes_with_the_button()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_receipt.php');
	pg_assert_contains("(\$preset_amount > 0) ? min(\$preset_amount, \$preset_open) : \$preset_open", $form, 'the form takes the amount it is opened with');
}
