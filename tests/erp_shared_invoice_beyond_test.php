<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One invoice of several orders where the site starts from the invoice or the
 * account: the late fee, the reminders, the invoice's e-mail, the bank lines
 * and a payment taken back. Three orders of 120, 240 and 410 on an invoice of
 * 770. Each figure is the one three invoices of one order would give.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/own_debt.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/mail.php');

// The orders as erp_overdue_orders() gives them, all on invoice 5; $changes
// by order id.
function erp_shared_invoice_beyond_test_orders($changes = array())
{
	$orders = array();

	foreach (array(1 => 12000, 2 => 24000, 3 => 41000) as $id => $total) {
		$orders[] = ($changes[$id] ?? array())
			+ array('id' => $id, 'status' => 'complete', 'paid_at' => 0, 'total' => $total, 'returned' => 0, 'returns' => array(), 'invoices' => array(5));
	}

	return $orders;
}

// What is off the invoice on a day: the orders' own part and what is booked.
function erp_shared_invoice_beyond_test_off($orders, $booked, $day, $cancelled_on = '')
{
	$sum = 0;

	foreach (array_merge($booked, erp_overdue_shared_reductions($orders, $booked, $cancelled_on)) as $row) {
		$sum += ($row['date'] <= $day) ? $row['amount'] : 0;
	}

	return $sum;
}

function test_erp_shared_invoice_beyond_goods_that_go_back_later_leave_the_order_off()
{
	$back = array('date' => '2026-12-20', 'amount' => 24000, 'returned' => true);
	$returned = array('returned' => 24000, 'returns' => array(array('date' => '2026-12-20', 'amount' => 24000)));
	$off = function ($orders, $booked, $cancelled_on = '') {
		return array_map(function ($day) use ($orders, $booked, $cancelled_on) {
			return erp_shared_invoice_beyond_test_off($orders, $booked, $day, $cancelled_on);
		}, array('2026-12-01', '2026-12-10', '2026-12-19', '2026-12-20', '2026-12-31'));
	};

	$paid = erp_shared_invoice_beyond_test_orders(array(2 => $returned + array('paid_at' => strtotime('2026-12-10 12:00:00'))));
	pg_assert_same(array(0, 24000, 24000, 24000, 24000), $off($paid, array($back)), 'paid on the 10th, back on the 20th');

	$cancelled = erp_shared_invoice_beyond_test_orders(array(2 => $returned + array('status' => 'cancelled')));
	pg_assert_same(array(24000, 24000, 24000, 24000, 24000), $off($cancelled, array($back), '2026-12-01'), 'cancelled: off from the due day, not from the return');

	$part = array('returned' => 5000, 'returns' => array(array('date' => '2026-12-20', 'amount' => 5000)));
	$paid = erp_shared_invoice_beyond_test_orders(array(2 => $part + array('paid_at' => strtotime('2026-12-10 12:00:00'))));
	pg_assert_same(array(0, 24000, 24000, 24000, 24000), $off($paid, array(array('amount' => 5000) + $back)), 'a part of the goods');

	$before = array('returned' => 5000, 'returns' => array(array('date' => '2026-12-05', 'amount' => 5000)));
	$paid = erp_shared_invoice_beyond_test_orders(array(2 => $before + array('paid_at' => strtotime('2026-12-10 12:00:00'))));
	pg_assert_same(array(0, 24000, 24000, 24000, 24000), $off($paid, array(array('date' => '2026-12-05', 'amount' => 5000) + $back)), 'goods back before the payment');
}

function test_erp_shared_invoice_beyond_a_receipt_still_counts_once_beside_a_return()
{
	$returned = array('returned' => 24000, 'returns' => array(array('date' => '2026-12-20', 'amount' => 24000)));
	$orders = erp_shared_invoice_beyond_test_orders(array(2 => $returned + array('status' => 'cancelled')));
	$booked = array(array('date' => '2026-12-10', 'amount' => 77000), array('date' => '2026-12-20', 'amount' => 24000, 'returned' => true));

	pg_assert_same(24000, erp_shared_invoice_beyond_test_off($orders, $booked, '2026-12-09', '2026-12-01'));
	pg_assert_same(77000, erp_shared_invoice_beyond_test_off($orders, $booked, '2026-12-19', '2026-12-01'), 'the receipt of all of them holds the cancelled one too');
}

// An order cancelled on an invoice of several: the customer is not asked for
// it, so the money on the account pays what they are asked for first.
function test_erp_shared_invoice_beyond_held_money_pays_the_orders_that_stand_first()
{
	$orders = erp_shared_invoice_beyond_test_orders(array(3 => array('status' => 'cancelled')));
	$row = function ($id, $open, $order_id = 0) use ($orders) {
		$row = array('id' => $id, 'order_id' => $order_id, 'account_id' => 3, 'currency' => 'USD', 'exchange_rate' => 1, 'open' => $open, 'open_base' => $open, 'phase' => 'new', 'title' => 'A');

		return $row + array('cancelled_open' => erp_overdue_cancelled_open($row, $orders));
	};
	$asked = function ($held, $rows) use ($orders) {
		$sorted = erp_overdue_notify_sort($rows, array(3 => array('USD' => array('amount' => $held, 'amount_base' => $held))));

		return array_column(erp_overdue_asked_of_customer($sorted['new'], $orders), 'money_left', 'id');
	};

	pg_assert_same(41000, $row(5, 77000)['cancelled_open']);
	pg_assert_same(30000, $row(5, 30000)['cancelled_open'], 'never more than is open');
	pg_assert_same(0, $row(6, 5000, 9)['cancelled_open'], 'an invoice of one order');
	pg_assert_same(array(5 => 36000), $asked(0, array($row(5, 77000))));
	pg_assert_same(array(5 => 16000), $asked(20000, array($row(5, 77000))), '360 asked for, 200 held');
	pg_assert_same(array(), $asked(36000, array($row(5, 77000))), 'all they are asked for is there: nobody is written to');
	pg_assert_same(array(5 => 0, 6 => 1000), $asked(40000, array($row(5, 77000), $row(6, 5000, 9))), 'the rest pays the next document, not the cancelled order');
}

function test_erp_shared_invoice_beyond_a_paid_and_cancelled_order_is_no_cancelled_part()
{
	$orders = erp_shared_invoice_beyond_test_orders(array(3 => array('status' => 'cancelled', 'paid_at' => 1000)));

	pg_assert_same(0, erp_overdue_cancelled_open(array('id' => 5, 'order_id' => 0, 'open' => 77000), $orders));

	$all = erp_shared_invoice_beyond_test_orders(array_fill_keys(array(1, 2, 3), array('status' => 'cancelled')));

	pg_assert_same(0, erp_overdue_cancelled_open(array('id' => 5, 'order_id' => 0, 'open' => 77000), $all), 'every order cancelled: the document itself is weighed last');
}

// Orders of the invoice paid through a service: the invoice waits for the
// receipt, and its e-mail asks for the unpaid ones alone, as My Invoices does.
function test_erp_shared_invoice_beyond_the_invoice_mail_asks_for_the_unpaid_orders()
{
	$due = function ($paid, $more = array()) {
		$row = $more + array('id' => 5, 'order_id' => 0, 'grand_total' => 77000, 'paid_total' => 0, 'returned_total' => 0);
		$row = erp_mail_invoice_orders_asked($row, erp_shared_invoice_beyond_test_orders(array_fill_keys($paid, array('paid_at' => 1000))));

		return array(erp_mail_invoice_amount_due($row), !empty($row['order_paid']));
	};

	pg_assert_same(array(77000, false), $due(array()));
	pg_assert_same(array(53000, false), $due(array(2)), 'one of them paid');
	pg_assert_same(array(0, true), $due(array(1, 2, 3)), 'all of them: the mail says paid');
	pg_assert_same(array(47000, false), $due(array(), array('paid_total' => 30000)), 'a part receipt alone');
	pg_assert_same(array(13000, false), $due(array(2), array('paid_total' => 64000)), 'never more than is open');
}
