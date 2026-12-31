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
