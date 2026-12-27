<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A row sent to Xero again after its Idempotency-Key ran out: what the
 * earlier try made is found and taken, and no second record is written. The
 * rows go through the driver to books kept in memory
 * (helpers/accounting_exchange_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/accounting_sync_exchange_test.php');

/** Order 1, 175.00 by card, queued as a sale and a payment. */
function xero_late_order()
{
	return array_slice(accounting_exchange_shop(13500, 13500), 0, 2);
}

/** The write's answer is lost, the key runs out and the row goes again. */
function xero_late_steps(array $before, $call, $nth = 1, array $between = array(), array $after = array())
{
	return array_merge($before, array(array('lose', $call, $nth), array('run'), array('forget')), $between, array(array('run'), array('run')), $after, array(array('books')));
}

function xero_late_check($out, $records, array $payments, $what)
{
	pg_assert_true($out[0]['lost'], $what . ': an answer was lost');
	pg_assert_same($records, count($out[0]['records']), $what . ': no second document');
	pg_assert_same($payments, $out[0]['payments'], $what . ': no second payment');
	pg_assert_same(array('sent '), array_values(array_unique($out[0]['rows'])), $what . ': every row is sent');
}

function test_xero_late_order_sale_and_payment()
{
	xero_late_check(accounting_exchange_sent('xero', xero_late_steps(xero_late_order(), 'Invoices')), 1, array(17500), 'an order\'s sale');
	xero_late_check(accounting_exchange_sent('xero', xero_late_steps(xero_late_order(), 'Payments')), 1, array(17500), 'an order\'s payment');
	xero_late_check(accounting_exchange_sent('xero', xero_late_steps(xero_late_order(), 'Invoices', 1, array(array('again')))), 1, array(17500), 'a sale by Try again');

	$out = accounting_exchange_sent('xero', array_merge(xero_late_order(), array(array('run'), array('books'))));
	pg_assert_same(array(), $out[0]['lists'], 'a first try looks for nothing');
}

// One typed by hand has the order's number and even its total.
function test_xero_late_sale_leaves_other_invoices()
{
	$typed = array(array('typed', array('Reference' => 'N1'), 17500));
	$out = accounting_exchange_sent('xero', array_merge($typed, xero_late_order(), array(array('again'), array('run'), array('run'), array('books'))));
	pg_assert_same(array('typed', 'Invoices'), array_column($out[0]['records'], 'type'), 'the order has its own invoice');
	pg_assert_same(17500, $out[0]['clearing'], 'which is the one paid');
	pg_assert_true(in_array('Invoices Reference', $out[0]['lists'], true), 'it was looked for');
}

// Two the app made that the sale can be: neither is taken, and the row says so.
function test_xero_late_sale_twice_there()
{
	$out = accounting_exchange_sent('xero', array_merge(xero_late_order(), array(array('lose', 'Invoices'), array('run'), array('forget'),
		array('typed', array('Reference' => 'N1'), 17500, false), array('run'), array('books'))));
	pg_assert_same(2, count($out[0]['records']), 'no third invoice');
	pg_assert_same(array(), $out[0]['payments'], 'neither is paid');
	pg_assert_same('failed Xero has more than one invoice of this order: void the extra one there, then choose Try again.', $out[0]['rows']['sale orders 1'], 'the row says it');
}

// Voided or deleted at Xero since: the record is made again.
function test_xero_late_voided_is_not_taken()
{
	$out = accounting_exchange_sent('xero', xero_late_steps(xero_late_order(), 'Invoices', 1, array(array('undone', 'Invoices'))));
	xero_late_check($out, 1, array(17500), 'a voided invoice');
	pg_assert_same(2, count(array_keys($out[0]['calls'], 'Invoices', true)), 'the sale is written again');

	foreach (array('CreditNotes', 'Payments') as $kind) {
		$out = accounting_exchange_sent('xero', xero_late_steps(accounting_exchange_shop(13500, 13500), $kind, ($kind === 'Payments') ? 2 : 1, array(array('undone', str_replace('Payments', 'Payment', $kind)))));
		xero_late_check($out, 3, array(17500, 13500, 13500), 'undone by hand, ' . $kind);
	}
}

// A look-up without an answer is not "nothing there".
function test_xero_late_look_up_fails()
{
	foreach (array('sale' => array(xero_late_order(), 'Invoices'), 'payment' => array(xero_late_order(), 'Payments'), 'refund' => array(array(array('erp', 3, 'refund', array('full_number' => 'R1'), array(accounting_exchange_line(1, 1, 10000, 20, 2000)))), 'CreditNotes')) as $kind => $case) {
		foreach (array(-1, 429, 500, 503) as $status) {
			$out = accounting_exchange_sent('xero', array_merge($case[0], array(array('lose', $case[1]), array('run'), array('forget'), array('refuse_read', $status), array('run'), array('books'),
				array('run'), array('run'), array('books'))));
			$state = implode(' ', preg_grep('/^sent/', $out[0]['rows'], PREG_GREP_INVERT));
			pg_assert_same(1, count(array_keys($out[0]['calls'], $case[1], true)), $kind . ', ' . $status . ': nothing is written');
			pg_assert_true(strpos($state, 'waiting') === 0, $kind . ', ' . $status . ': the row waits, ' . $state);
			pg_assert_same(1, count(array_keys($out[1]['calls'], $case[1], true)), $kind . ', ' . $status . ': the next run takes what is there');
			pg_assert_same(array('sent '), array_values(array_unique($out[1]['rows'])), $kind . ', ' . $status . ': and the row is sent');
		}
	}
}

function test_xero_late_refund()
{
	$refunds = array_merge(xero_late_order(), array(array('run'), array('refund', 7, 1, 2000, 'cash', '', '2026-01-02 00:00:00'), array('refund', 8, 1, 2000, 'cash', '', '2026-01-02 00:00:00')));

	// Two refunds of one amount: each has its own note and payout.
	foreach (array('CreditNotes', 'Payments') as $call) {
		foreach (array(1, 2) as $nth) {
			$out = accounting_exchange_sent('xero', xero_late_steps($refunds, $call, $nth));
			xero_late_check($out, 3, array(17500, 2000, 2000), 'refund ' . $nth . ', ' . $call);
			pg_assert_same(3, count(array_unique($out[0]['references'])), 'each note has a mark of its own');
			pg_assert_same(1, preg_match('/^N1 pg-[0-9a-f]{12}$/', $out[0]['references'][1]), 'the order\'s number and the mark');
		}
	}
}

function test_xero_late_exchange()
{
	$cancel = array(array('set', 'orders', 2, array('status' => 'cancelled', 'cancelled_at' => 3000)), array('changed', 2), array('again'));

	foreach (array('CreditNotes' => 1, 'Payments' => 2) as $call => $nth) {
		$out = accounting_exchange_sent('xero', xero_late_steps(accounting_exchange_shop(13500, 13500), $call, $nth));
		xero_late_check($out, 3, array(17500, 13500, 13500), 'exchanged goods, ' . $call);
	}

	// Cancelled before the late try: the note made unseen is voided.
	$out = accounting_exchange_sent('xero', xero_late_steps(accounting_exchange_shop(13500, 13500), 'CreditNotes', 1, $cancel));
	xero_late_check($out, 3, array(17500, 13500, 13500), 'exchange cancelled');
	pg_assert_same('Refund of order N2', $out[0]['records'][2]['text'], 'the sale is given back');

	// The look-up refused says nothing of the note: its state is kept.
	$out = accounting_exchange_sent('xero', xero_late_steps(accounting_exchange_shop(13500, 13500), 'CreditNotes', 1, array(array('refuse_read', 429), array('run')), array()));
	xero_late_check($out, 3, array(17500, 13500, 13500), 'look-up refused');
	$out = accounting_exchange_sent('xero', xero_late_steps(accounting_exchange_shop(13500, 13500), 'CreditNotes', 1, array_merge(array(array('refuse_read', 429), array('run')), $cancel)));
	xero_late_check($out, 3, array(17500, 13500, 13500), 'look-up refused, then cancelled');
	pg_assert_same('Refund of order N2', $out[0]['records'][2]['text'], 'the first state\'s note is not taken for the second\'s');
}

function test_xero_late_erp_documents()
{
	$line = array(accounting_exchange_line(1, 1, 10000, 20, 2000));

	foreach (array('sale' => 'Invoices', 'refund' => 'CreditNotes') as $kind => $call) {
		$erp = array(array('erp', 3, $kind, array('full_number' => 'ABC2026000000001'), $line));
		xero_late_check(accounting_exchange_sent('xero', xero_late_steps($erp, $call)), 1, array(), 'an ERP ' . $kind);

		$out = accounting_exchange_sent('xero', xero_late_steps($erp, $call, 1, array(array('erp_cancel', 3, $kind))));
		pg_assert_same(array(), $out[0]['records'], 'an ERP ' . $kind . ' cancelled after a lost answer is voided');
		pg_assert_same(array('sent '), array_values($out[0]['rows']), 'and its row is done');

		$out = accounting_exchange_sent('xero', xero_late_steps($erp, 'Contacts'));
		pg_assert_same(1, count(array_keys($out[0]['calls'], 'Contacts', true)), 'a buyer without an e-mail is made once');
	}
}

function test_xero_late_pure()
{
	pg_assert_false(pg_accounting_sync_xero_tried(array('attempts' => 0, 'created_at' => 5, 'updated_at' => 5)), 'a new row');
	pg_assert_true(pg_accounting_sync_xero_tried(array('attempts' => 1, 'created_at' => 5, 'updated_at' => 5)), 'an attempt counted');
	pg_assert_true(pg_accounting_sync_xero_tried(array('attempts' => 0, 'created_at' => 5, 'updated_at' => 6)), 'put back, its attempts cleared');

	pg_assert_same('Reference=="N1"', pg_accounting_sync_xero_where('Reference', 'N1'), 'a filter');
	pg_assert_same('', pg_accounting_sync_xero_where('Reference', 'a" OR "'), 'a text with a quote is not asked for');
	pg_assert_same('N1 pg-0123456789ab', pg_accounting_sync_xero_mark('N"1\\', 'pg-0123456789abcdef'), 'a mark without quotes');

	$id = '00000000-0000-4000-8000-00000000000A';
	$record = array('InvoiceID' => $id, 'Reference' => 'N1', 'Total' => 120.01, 'Status' => 'PAID');
	$same = function (array $change, $total = null, $room = 0) use ($record) {
		return count(pg_accounting_sync_xero_same(array($change + $record), 'InvoiceID', 'Reference', 'N1', $total, $room));
	};
	pg_assert_same(array(strtolower($id)), pg_accounting_sync_xero_same(array($record), 'InvoiceID', 'Reference', 'N1'), 'the id');
	pg_assert_same(array(0, 0, 0, 1, 0), array($same(array('Reference' => 'N12')), $same(array('Status' => 'VOIDED')), $same(array(), 12000), $same(array(), 12000, 1),
		$same(array('InvoiceID' => 'x'))), 'what is passed over');
}
