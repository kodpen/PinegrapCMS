<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP off: an order whose money changed after its sale was sent to Xero or
 * QuickBooks: its payment taken back and recorded again, a cancellation that
 * gave the payment back, a refund the payment service returned to the store
 * and one sent again. Sent to books kept in memory
 * (tests/helpers/accounting_exchange_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function accounting_order_line($id, $net, $rate, $tax)
{
	return array('order_item_id' => $id, 'product_id' => 0, 'description' => 'Cup', 'quantity' => 1, 'unit_price' => $net, 'line_total' => $net,
		'discount_amount' => 0, 'tax_rate' => $rate, 'tax_total' => $tax);
}

// An order of 33.33 + 6.67 at 20 % and 20.05 + 2.01 at 10 %, 62.06 paid and in the service, then the steps, then the books.
function accounting_order_books($service, array $steps, $method = 'Credit/Debit Card')
{
	$all = array_merge(array(
		array('order', 1, array('total' => 6206, 'payment_method' => $method, 'order_date' => 1000, 'paid_at' => 1000), array(accounting_order_line(11, 3333, 20, 667), accounting_order_line(12, 2005, 10, 201))),
		array('paid', 1), array('run'),
	), $steps, array(array('books')));
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/accounting_exchange_run.php') . ' ' . escapeshellarg($service) . ' '
		. escapeshellarg((string) json_encode($all)) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), $service . ' is sent to: ' . mb_substr($text, 0, 900));

	return is_array($out) ? end($out) : array('clearing' => null, 'bank' => null, 'tax' => null, 'records' => array(), 'rows' => array());
}

function accounting_order_again()
{
	return array(array('set', 'orders', 1, array('paid_at' => 5000)), array('orders'), array('run'), array('run'));
}

// Payment Received pressed on the wrong order: the books give the sale back.
function test_accounting_order_payment_taken_back()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$undo = array(array('unpaid', 1), array('orders'), array('run'), array('run'), array('orders'), array('run'));
		$books = accounting_order_books($service, $undo, 'Offline Payment');
		pg_assert_same(array(0, 0, array()), array($books['bank'], $books['tax'], $books['records']), $service . ': no sale is left: ' . json_encode($books['rows']));

		$books = accounting_order_books($service, array_merge($undo, accounting_order_again()), 'Offline Payment');
		pg_assert_same(array(6206, 868, 1), array($books['bank'], $books['tax'], count($books['records'])), $service . ': paid again, one sale again: ' . json_encode($books['rows']));

		$books = accounting_order_books($service, array_merge($undo, accounting_order_again(), $undo, accounting_order_again()), 'Offline Payment');
		pg_assert_same(array(6206, 1), array($books['bank'], count($books['records'])), $service . ': and once more');
	}
}

// Taken back before the sale was sent, and recorded again before the next pass.
function test_accounting_order_payment_taken_back_in_between()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$order = array(array('order', 2, array('total' => 1000, 'payment_method' => 'Offline Payment', 'order_date' => 1000, 'paid_at' => 1000), array(accounting_order_line(21, 1000, 0, 0))), array('paid', 2), array('unpaid', 2));
		$books = accounting_order_books($service, array_merge($order, array(array('orders'), array('run'), array('orders'), array('run'))));
		pg_assert_same(array(6206, 0), array($books['clearing'], $books['bank']), $service . ': an unpaid order is not sent');

		$books = accounting_order_books($service, array_merge($order, array(array('run'), array('set', 'orders', 2, array('paid_at' => 3000)), array('orders'), array('run'), array('run'))));
		pg_assert_same(1000, $books['bank'], $service . ': paid again, it goes');

		$books = accounting_order_books($service, array(array('unpaid', 1), array('set', 'orders', 1, array('paid_at' => 3000)), array('orders'), array('run')));
		pg_assert_same(array(6206, 1), array($books['clearing'], count($books['records'])), $service . ': nothing to do');
	}
}

// A cancellation voids the payment, or staff mark it given back: no refund row is written.
function test_accounting_order_cancelled_and_given_back()
{
	$cancel = array('set', 'orders', 1, array('status' => 'cancelled', 'refund_status' => 'refunded', 'refunded_at' => 9000, 'cancelled_at' => 9000));

	foreach (array('xero', 'quickbooks') as $service) {
		$books = accounting_order_books($service, array($cancel, array('orders'), array('run'), array('run'), array('orders'), array('run')));
		pg_assert_same(array(0, 0, 2), array($books['clearing'], $books['tax'], count($books['records'])), $service . ': the sale and its refund come to nothing, the tax to the cent: ' . json_encode($books['rows']));
		pg_assert_same('sent ', $books['rows']['refund orders_cancelled 1'] ?? '', $service);

		// A part went back before, by its own row.
		$books = accounting_order_books($service, array(array('refund', 3, 1, 1001, 'refund', '', '1970-01-01 01:00:00'), array('run'), array('set', 'orders', 1, array('refunded_amount' => 1001)), $cancel,
			array('orders'), array('run'), array('run')));
		pg_assert_same(array(0, 0), array($books['clearing'], $books['tax']), $service . ': the rest of it');

		// Cancelled, the money still with the store; then restored.
		$waits = array('set', 'orders', 1, array('status' => 'cancelled', 'refund_status' => 'manual_required'));
		$books = accounting_order_books($service, array($waits, array('orders'), array('run')));
		pg_assert_same(array(6206, 1), array($books['clearing'], count($books['records'])), $service . ': nothing before the money goes back');

		// The void failed at the service afterwards, and the order was restored.
		$books = accounting_order_books($service, array($cancel, array('orders'), array('run'), $waits, array('orders'), array('run'), array('run'),
			array('set', 'orders', 1, array('status' => 'complete', 'refund_status' => '')), array('orders'), array('run')));
		pg_assert_same(array(6206, 868, 1), array($books['clearing'], $books['tax'], count($books['records'])), $service . ': a restored order is a sale again');

		$books = accounting_order_books($service, array($cancel, array('orders'), array('run'), $waits, array('orders'), array('run'), $cancel, array('orders'), array('run'), array('run')));
		pg_assert_same(array(0, 0, 2), array($books['clearing'], $books['tax'], count($books['records'])), $service . ': given back at last, once');

		// Refunded in full by its own row: no second refund.
		$books = accounting_order_books($service, array(array('refund', 3, 1, 6206, 'refund', '', '1970-01-01 01:00:00'), array('set', 'orders', 1, array('refunded_amount' => 6206)), $cancel, array('orders'), array('run'), array('run')));
		pg_assert_same(array(0, 2), array($books['clearing'], count($books['records'])), $service . ': the row alone');
	}
}

// The payment service reports later that a refund failed there: its row keeps an amount of 0 until it is sent again.
function test_accounting_order_refund_came_back()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$came_back = array(array('refund', 3, 1, 2000, 'refund', '', '1970-01-01 01:00:00'), array('run'), array('run'), array('set', 'order_refunds', 3, array('amount_cents' => 0)),
			array('set', 'orders', 1, array('refunded_amount' => 0)), array('orders'), array('run'), array('run'));
		$books = accounting_order_books($service, $came_back);
		pg_assert_same(array(6206, 868, 1), array($books['clearing'], $books['tax'], count($books['records'])), $service . ': the money is the store\'s again: ' . json_encode($books['rows']));

		$books = accounting_order_books($service, array_merge($came_back, array(array('set', 'order_refunds', 3, array('amount_cents' => 2000)), array('set', 'orders', 1, array('refunded_amount' => 2000)),
			array('orders'), array('run'), array('run'), array('orders'), array('run'))));
		pg_assert_same(array(4206, 2), array($books['clearing'], count($books['records'])), $service . ': sent again, once');

		// It came back before its row was sent.
		$books = accounting_order_books($service, array(array('refund', 3, 1, 2000, 'refund', '', '1970-01-01 01:00:00'), array('set', 'order_refunds', 3, array('amount_cents' => 0)), array('run')));
		pg_assert_same(array(6206, 1, 'sent '), array($books['clearing'], count($books['records']), $books['rows']['refund order_refunds 3']), $service . ': nothing goes');
	}
}

function test_accounting_order_changes_with_a_lost_answer()
{
	$cancel = array('set', 'orders', 1, array('status' => 'cancelled', 'refund_status' => 'refunded', 'refunded_at' => 9000, 'cancelled_at' => 9000));

	foreach (array(array('xero', 'CreditNotes'), array('xero', 'Payments'), array('quickbooks', 'refundreceipt')) as $case) {
		$books = accounting_order_books($case[0], array($cancel, array('orders'), array('lose', $case[1]), array('run'), array('again'), array('run'), array('run')));
		pg_assert_same(array(0, 2), array($books['clearing'], count($books['records'])), implode(' ', $case) . ': ' . json_encode($books['rows']));
	}

	foreach (array(array('xero', 'Payments undo'), array('xero', 'Invoices undo'), array('quickbooks', 'salesreceipt undo')) as $case) {
		$books = accounting_order_books($case[0], array(array('unpaid', 1), array('orders'), array('lose', $case[1]), array('run'), array('again'), array('run'), array('run')));
		pg_assert_same(array(0, array()), array($books['clearing'], $books['records']), implode(' ', $case) . ': ' . json_encode($books['rows']));
	}
}
