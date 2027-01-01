<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP on: money of a receipt put on an invoice, taken off it or moved to
 * another one after the receipt was written. Xero and QuickBooks follow it:
 * an invoice reads what the ERP says was paid of it, and a cancelled invoice
 * is voided. Sent to books kept in memory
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

// Invoices 50 and 51 of orders 1 and 2, 100.00 each, in the service, then the steps, then the books.
function accounting_moved_books($service, array $steps)
{
	$all = array_merge(array(
		array('erp_on'),
		array('order', 1, array('total' => 10000, 'order_date' => 1000, 'paid_at' => 1000), array()),
		array('order', 2, array('total' => 10000, 'order_date' => 1000, 'paid_at' => 1000), array()),
		array('mark'),
		array('note', 50, array('doc_type' => 'invoice', 'full_number' => 'F50', 'grand_total' => 10000)),
		array('note', 51, array('doc_type' => 'invoice', 'full_number' => 'F51', 'grand_total' => 10000, 'order_id' => 2)),
		array('run'),
	), $steps, array(array('books')));
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/accounting_exchange_run.php') . ' ' . escapeshellarg($service) . ' '
		. escapeshellarg((string) json_encode($all)) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), $service . ' is sent to: ' . mb_substr($text, 0, 900));

	return is_array($out) ? end($out) : array('invoices' => array(), 'clearing' => null, 'rows' => array(), 'records' => array());
}

function accounting_moved_receipt(array $settlements, $amount = 10000, $order_id = 1)
{
	return array('receipt', 9, array('amount' => $amount, 'order_id' => $order_id), $settlements);
}

// A deposit, or money that waited on the account, set against an invoice later.
function test_accounting_moved_money_set_against_an_invoice_later()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$books = accounting_moved_books($service, array(accounting_moved_receipt(array()), array('run'), array('settle', 9, array(1 => array(50, 6000))), array('run'), array('run')));
		pg_assert_same(array(array(10000, 6000), array(10000, 0)), $books['invoices'], $service . ': the invoice reads what was set against it');
		pg_assert_same(6000, $books['clearing'], $service . ': once');
	}
}

function test_accounting_moved_second_invoice_later()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$books = accounting_moved_books($service, array(accounting_moved_receipt(array(1 => array(50, 10000)), 15000), array('run'),
			array('settle', 9, array(1 => array(50, 10000), 2 => array(51, 5000))), array('run'), array('run')));
		pg_assert_same(array(array(10000, 10000), array(10000, 5000)), $books['invoices'], $service . ': both invoices');
		pg_assert_same(15000, $books['clearing'], $service . ': the receipt\'s money once');
	}
}

// Taken off one invoice and put on the other, and back, with the keys kept.
function test_accounting_moved_to_another_invoice_and_back()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$moved = array(accounting_moved_receipt(array(1 => array(50, 10000))), array('run'), array('settle', 9, array()), array('settle', 9, array(2 => array(51, 10000))), array('run'));
		$books = accounting_moved_books($service, $moved);
		pg_assert_same(array(array(10000, 0), array(10000, 10000)), $books['invoices'], $service . ': paid where the ERP says');

		$books = accounting_moved_books($service, array_merge($moved, array(array('settle', 9, array(3 => array(50, 4000), 4 => array(51, 6000))), array('run'),
			array('settle', 9, array(3 => array(50, 3000), 4 => array(51, 6000))), array('run'), array('run'))));
		pg_assert_same(array(array(10000, 3000), array(10000, 6000)), $books['invoices'], $service . ': a later change too');
		pg_assert_same(9000, $books['clearing'], $service);

		$books = accounting_moved_books($service, array_merge($moved, array(array('receipt_cancel', 9), array('run'), array('run'))));
		pg_assert_same(array(array(10000, 0), array(10000, 0)), $books['invoices'], $service . ': then the receipt is cancelled');
		pg_assert_same(0, $books['clearing'], $service);
	}
}

// The order screen's step: the allocation goes, then the invoice, and a restored order's new invoice takes the same money.
function test_accounting_moved_invoice_cancelled_and_written_again()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$cancel = array(accounting_moved_receipt(array(1 => array(50, 10000))), array('run'), array('invoice_cancel', 50, array(1), array(9)), array('run'), array('run'), array('run'));
		$books = accounting_moved_books($service, $cancel);
		pg_assert_same(array(array(10000, 0)), $books['invoices'], $service . ': the cancelled invoice is voided: ' . json_encode($books['rows']));
		pg_assert_same(0, $books['clearing'], $service . ': and its payment taken back');

		$books = accounting_moved_books($service, array_merge($cancel, array(array('payout', 10, array('amount' => 10000)), array('run'), array('run'))));
		pg_assert_same('', $books['rows']['payment erp_cash_transactions 10'] ?? '', $service . ': the refund of money the service no longer holds writes no row');

		$books = accounting_moved_books($service, array_merge($cancel, array(array('note', 52, array('doc_type' => 'invoice', 'full_number' => 'F52', 'grand_total' => 10000)),
			array('settle', 9, array(7 => array(52, 10000))), array('run'), array('run'))));
		pg_assert_same(array(array(10000, 0), array(10000, 10000)), $books['invoices'], $service . ': the new invoice is paid');
		pg_assert_same(10000, $books['clearing'], $service);
	}
}

// The receipt and its invoice cancelled before the next pass: the payment goes first.
function test_accounting_moved_receipt_and_invoice_cancelled_together()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$books = accounting_moved_books($service, array(accounting_moved_receipt(array(1 => array(50, 10000))), array('run'), array('receipt_cancel', 9),
			array('invoice_cancel', 50, array(1), array()), array('run'), array('run'), array('run')));
		pg_assert_same(array(array(10000, 0)), $books['invoices'], $service . ': ' . json_encode($books['rows']));
		pg_assert_same(0, $books['clearing'], $service);
	}
}

// An invoice from before the connection is never in the service, so it holds nothing up.
function test_accounting_moved_leaves_out_an_invoice_from_before()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$books = accounting_moved_books($service, array(accounting_moved_receipt(array(1 => array(50, 4000), 2 => array(49, 6000))), array('run'), array('run')));
		pg_assert_same(array(array(10000, 4000), array(10000, 0)), $books['invoices'], $service . ': the part of the invoice that is there');
		pg_assert_same('sent ', $books['rows']['payment erp_cash_transactions 9'], $service);
	}
}

function test_accounting_moved_lost_answer()
{
	foreach (array(array('xero', 'Payments undo'), array('xero', 'Payments'), array('quickbooks', 'payment undo'), array('quickbooks', 'payment')) as $case) {
		$books = accounting_moved_books($case[0], array(accounting_moved_receipt(array(1 => array(50, 10000))), array('run'), array('settle', 9, array(2 => array(51, 10000))),
			array('lose', $case[1]), array('run'), array('again'), array('run'), array('run')));
		pg_assert_same(array(array(10000, 0), array(10000, 10000)), $books['invoices'], implode(' ', $case) . ': ' . json_encode($books['rows']));
		pg_assert_same(10000, $books['clearing'], implode(' ', $case));
	}
}

// Every place that moves an allocation tells the sync.
function test_accounting_moved_is_announced()
{
	foreach (array('erp_receipt.php' => 2, 'edit_erp_invoice.php' => 1, 'includes/erp/api_allocations.php' => 2, 'includes/erp/held_deposit.php' => 1,
		'includes/erp/auto_receipt_writer.php' => 1, 'includes/erp/cheques.php' => 1) as $file => $times) {
		pg_assert_true(substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'erp_event_receipt_allocated(') >= $times, $file);
	}
}
