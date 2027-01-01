<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order's refund paid back with the ERP module on: the payment goes to
 * Xero or QuickBooks as the payment of the order's credit note
 * (includes/fn/accounting_sync_payout.php), and with the module off the
 * refund's own row takes it. Sent to books kept in memory
 * (tests/helpers/accounting_exchange_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_log.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_payout.php');

function accounting_payout_sent($service, array $steps)
{
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/accounting_exchange_run.php') . ' ' . escapeshellarg($service) . ' '
		. escapeshellarg((string) json_encode($steps)) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), $service . ' is sent to: ' . mb_substr($text, 0, 900));

	return is_array($out) ? $out : array();
}

// An order of 100.00 invoiced and in the service, then the steps, then the books.
function accounting_payout_books($service, array $steps)
{
	$out = accounting_payout_sent($service, array_merge(array(
		array('erp_on'),
		array('order', 1, array('total' => 10000, 'order_date' => 1000, 'paid_at' => 1000), array()),
		array('mark'),
		array('note', 50, array('doc_type' => 'invoice', 'full_number' => 'F50', 'grand_total' => 10000)),
		array('run'),
	), $steps, array(array('books'))));

	return $out[count($out) - 1];
}

function accounting_payout_row(array $books, $id)
{
	return $books['rows']['payment erp_cash_transactions ' . $id] ?? '';
}

// What Xero and QuickBooks are sent for a payment, the module on.
function test_accounting_payout_payloads_erp_on()
{
	$steps = array(array('note', 60, array('grand_total' => 10000)), array('payout', 9, array('amount' => 10000)), array('run'));
	$books = accounting_payout_books('xero', $steps);

	pg_assert_same(1, count($books['sent']), 'one payment');
	$sent = $books['sent'][0];
	pg_assert_same(array('CreditNote', 'Account', 'Date', 'Amount', 'Reference'), array_keys($sent), 'of the credit note, not of an invoice');
	pg_assert_same(array('clearing', '2026-01-05', 100, 'Refund for order N1'), array($sent['Account']['AccountID'], $sent['Date'], $sent['Amount'], $sent['Reference']));
	pg_assert_same(array(array(10000, 10000)), $books['paid'], 'the credit note is paid');
	pg_assert_same(-10000, $books['clearing'], 'the money left the clearing account');
	pg_assert_same('sent ', accounting_payout_row($books, 9));

	$books = accounting_payout_books('quickbooks', $steps);

	pg_assert_same(2, count($books['sent']), 'the money out, then its link to the credit memo');
	pg_assert_same(array(
		'PaymentType' => 'Cash',
		'AccountRef' => array('value' => 'clearing'),
		'EntityRef' => array('value' => '7', 'type' => 'Customer'),
		'TxnDate' => '2026-01-05',
		'Line' => array(array('Amount' => 100, 'DetailType' => 'AccountBasedExpenseLineDetail', 'AccountBasedExpenseLineDetail' => array('AccountRef' => array('value' => '84')))),
		'CurrencyRef' => array('value' => 'USD'),
		'PrivateNote' => 'Refund for order N1',
	), $books['sent'][0], 'an expense on accounts receivable, the customer named');
	$link = $books['sent'][1];
	pg_assert_same(array(0, '7', '2026-01-05'), array($link['TotalAmt'], $link['CustomerRef']['value'], $link['TxnDate']), 'a payment of nothing');
	pg_assert_same(array('CreditMemo', 'Expense'), array($link['Line'][0]['LinkedTxn'][0]['TxnType'], $link['Line'][1]['LinkedTxn'][0]['TxnType']), 'that links the two');
	pg_assert_same(array(100, 100), array_column($link['Line'], 'Amount'));
	pg_assert_same(array(array(10000, 10000)), $books['paid'], 'the credit memo is used up');
	pg_assert_same(-10000, $books['clearing'], 'the money left the clearing account');
	pg_assert_same('sent ', accounting_payout_row($books, 9));
}

// Module off: the refund's own row is the credit note and its payment.
function test_accounting_payout_payloads_erp_off()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_payout_sent($service, array(
			array('order', 1, array('total' => 10000, 'order_date' => 1000, 'paid_at' => 1000), array(array('order_item_id' => 1, 'product_id' => 0, 'description' => 'Cup', 'quantity' => 1,
				'unit_price' => 10000, 'line_total' => 10000, 'tax_rate' => 0, 'tax_total' => 0))),
			array('paid', 1), array('run'), array('refund', 3, 1, 4000, 'refund', '', '1970-01-01 01:00:00'),
			array('payout', 9, array('amount' => 4000)), array('run'), array('run'), array('books')));
		$books = $out[0];

		pg_assert_same('', accounting_payout_row($books, 9), $service . ': the ERP payment writes no row');
		pg_assert_same(($service === 'xero') ? 2 : 0, count($books['sent']), $service . ': the sale\'s payment and the refund\'s, or none beside the receipts');
		$last = end($books['records']);
		pg_assert_same(array(($service === 'xero') ? 'CreditNotes' : 'RefundReceipt', 4000), array($last['type'], $last['total']), $service);
		pg_assert_true(isset($books['rows']['refund order_refunds 3']), $service . ': by the refund\'s own row');
	}
}

function test_accounting_payout_order_of_the_two()
{
	foreach (array('xero', 'quickbooks') as $service) {
		// The payment's row is read before the credit note's.
		$books = accounting_payout_books($service, array(array('payout', 9, array('amount' => 10000)), array('note', 60, array('grand_total' => 10000)), array('run')));
		pg_assert_same(array(), $books['sent'], $service . ': no payment before its credit note');
		pg_assert_contains('waiting', accounting_payout_row($books, 9), $service);

		$books = accounting_payout_books($service, array(array('payout', 9, array('amount' => 10000)), array('note', 60, array('grand_total' => 10000)), array('run'), array('run'), array('run'), array('again'), array('run')));
		pg_assert_same(array(array(10000, 10000)), $books['paid'], $service . ': then once, however often it runs');
		pg_assert_same(-10000, $books['clearing'], $service);

		// Paid back before the return was issued.
		$books = accounting_payout_books($service, array(array('payout', 9, array('amount' => 10000)), array('run')));
		pg_assert_contains('failed The order has no credit note', accounting_payout_row($books, 9), $service . ': listed with its reason');
		$books = accounting_payout_books($service, array(array('payout', 9, array('amount' => 10000)), array('run'), array('note', 60, array('grand_total' => 10000)), array('run'), array('run')));
		pg_assert_same(-10000, $books['clearing'], $service . ': the return issued sends it');
	}
}

// The answer lost on the way, the service's keys kept or run out.
function test_accounting_payout_lost_answer()
{
	foreach (array(array('xero', 'Payments'), array('quickbooks', 'purchase'), array('quickbooks', 'payment')) as $case) {
		$books = accounting_payout_books($case[0], array(array('note', 60, array('grand_total' => 10000)), array('payout', 9, array('amount' => 10000)),
			array('lose', $case[1]), array('run'), array('again'), array('run')));
		pg_assert_true($books['lost'], implode(' ', $case) . ': the answer was lost');
		pg_assert_same(array(-10000, array(array(10000, 10000))), array($books['clearing'], $books['paid']), implode(' ', $case) . ': one payment');
	}
}

function test_accounting_payout_in_parts()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$steps = array(array('note', 60, array('grand_total' => 10000)), array('payout', 9, array('amount' => 3000)), array('payout', 10, array('amount' => 5000)), array('run'));
		$books = accounting_payout_books($service, $steps);
		pg_assert_same(array(array(10000, 8000)), $books['paid'], $service . ': two parts of one credit note; the gift card\'s part is no money');
		pg_assert_same(-8000, $books['clearing'], $service);

		$books = accounting_payout_books($service, array_merge($steps, array(array('payout', 11, array('amount' => 2001)), array('run'))));
		pg_assert_contains('failed The payment is more than what is open', accounting_payout_row($books, 11), $service . ': more than is left');
		pg_assert_same(-8000, $books['clearing'], $service . ': and nothing went');
	}
}

function test_accounting_payout_several_notes()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$notes = array(array('note', 60, array('grand_total' => 3000)), array('note', 61, array('grand_total' => 5000)));
		$books = accounting_payout_books($service, array_merge($notes, array(array('payout', 9, array('amount' => 5000)), array('payout', 10, array('amount' => 3000)), array('run'))));
		pg_assert_same(array(array(3000, 3000), array(5000, 5000)), $books['paid'], $service . ': each to the one of its amount');

		$books = accounting_payout_books($service, array_merge($notes, array(array('payout', 9, array('amount' => 8000)), array('payout', 10, array('amount' => 1000)), array('run'))));
		pg_assert_same(array(), $books['sent'], $service . ': none is guessed');
		pg_assert_contains('failed It is not clear', accounting_payout_row($books, 9), $service . ': over the two');
		pg_assert_contains('failed It is not clear', accounting_payout_row($books, 10), $service . ': fits both');
	}
}

function test_accounting_payout_cancelled_or_gone()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$steps = array(array('note', 60, array('grand_total' => 10000)), array('payout', 9, array('amount' => 10000)));
		$books = accounting_payout_books($service, array_merge($steps, array(array('run'), array('payout_cancel', 9), array('run'), array('run'))));
		pg_assert_same(array(0, array(array(10000, 0))), array($books['clearing'], $books['paid']), $service . ': taken back, the credit note is open again');
		pg_assert_same('sent ', accounting_payout_row($books, 9), $service);

		$books = accounting_payout_books($service, array_merge($steps, array(array('run'), array('payout_cancel', 9), array('payout', 10, array('amount' => 10000)), array('run'), array('run'))));
		pg_assert_same(array(-10000, array(array(10000, 10000))), array($books['clearing'], $books['paid']), $service . ': the one recorded instead goes');

		$books = accounting_payout_books($service, array_merge($steps, array(array('payout_cancel', 9), array('run'))));
		pg_assert_same(array(), $books['sent'], $service . ': cancelled before it went');

		$books = accounting_payout_books($service, array_merge($steps, array(array('payout_gone', 9), array('run'))));
		pg_assert_same(array(), $books['sent'], $service . ': deleted before it went');
		pg_assert_contains('failed The receipt is gone.', accounting_payout_row($books, 9), $service);

		// The return cancelled before the payment went.
		$books = accounting_payout_books($service, array($steps[0], array('run'), array('note_cancel', 60), $steps[1], array('run')));
		pg_assert_contains('failed The order has no credit note', accounting_payout_row($books, 9), $service . ': a cancelled return takes no payment');
	}
}

// The return cancelled after its payment went: Xero voids no credit note that is paid out.
function test_accounting_payout_of_a_return_cancelled_later()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$steps = array(array('note', 60, array('grand_total' => 10000)), array('payout', 9, array('amount' => 10000)), array('run'), array('note_cancel', 60), array('run'), array('run'), array('run'));
		$books = accounting_payout_books($service, $steps);
		pg_assert_same(array(), $books['paid'], $service . ': the credit note is gone: ' . json_encode($books['rows']));
		pg_assert_same('sent ', $books['rows']['refund erp_invoices 60'], $service);

		$books = accounting_payout_books($service, array_merge($steps, array(array('note', 61, array('grand_total' => 10000)), array('run'), array('run'))));
		pg_assert_same(-10000, $books['clearing'], $service . ': the money went out once, whatever return it is of');

		if ($service === 'xero') {
			pg_assert_same(array(array(10000, 10000)), $books['paid'], 'paid on the return written instead');
		}
	}
}

function test_accounting_payout_second_currency()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$books = accounting_payout_books($service, array(array('note', 60, array('grand_total' => 10000, 'currency' => 'EUR')), array('payout', 9, array('amount' => 10000, 'currency' => 'EUR')), array('run')));
		pg_assert_same(-10000, $books['clearing'], $service . ': in the credit note\'s currency');

		$books = accounting_payout_books($service, array(array('note', 60, array('grand_total' => 10000, 'currency' => 'EUR')), array('payout', 9, array('amount' => 10000)), array('run')));
		pg_assert_same(array(), $books['sent'], $service);
		pg_assert_contains('failed The order\'s credit notes are not in the payment\'s currency (USD)', accounting_payout_row($books, 9), $service . ': never another currency\'s number');
	}
}

function test_accounting_payout_accounts_receivable()
{
	$steps = array(array('note', 60, array('grand_total' => 10000)), array('payout', 9, array('amount' => 10000)), array('run'));
	$books = accounting_payout_books('quickbooks', array_merge(array(array('receivable', array('84' => 'EUR', '85' => 'USD'))), $steps));
	pg_assert_same('85', $books['sent'][0]['Line'][0]['AccountBasedExpenseLineDetail']['AccountRef']['value'] ?? '', 'the one of the memo\'s currency');

	$books = accounting_payout_books('quickbooks', array_merge(array(array('receivable', array('84' => 'USD', '85' => 'USD'))), $steps));
	pg_assert_same(array(), $books['sent'], 'two of one currency: not guessed');
	pg_assert_contains('failed QuickBooks has more than one accounts receivable', accounting_payout_row($books, 9));

	$books = accounting_payout_books('quickbooks', array_merge(array(array('receivable', array('84' => 'EUR'))), $steps));
	pg_assert_contains('failed QuickBooks has no accounts receivable', accounting_payout_row($books, 9));
}

// Money out that is no refund of an order in the service.
function test_accounting_payout_writes_no_row()
{
	foreach (array(array('order_id' => 0), array('order_id' => 2), array('account_id' => 5), array('doc_type' => 'collection', 'direction' => 'in')) as $columns) {
		$books = accounting_payout_books('xero', array(array('payout', 9, $columns + array('amount' => 100)), array('run')));
		pg_assert_same('', accounting_payout_row($books, 9), json_encode($columns));
	}
}

// A payment recorded before the rule goes only when a person sends it.
function test_accounting_payout_past()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$steps = array(
			array('erp_on'),
			array('order', 1, array('total' => 10000, 'order_date' => 1000, 'paid_at' => 1000), array()),
			array('note', 50, array('doc_type' => 'invoice', 'grand_total' => 10000)),
			array('note', 60, array('grand_total' => 4000)),
			array('payout', 8, array('amount' => 1000), true), array('payout_cancel', 8),
			array('payout', 9, array('amount' => 4000), true),
			array('mark'), array('run'), array('run'),
		);
		$books = accounting_payout_sent($service, array_merge($steps, array(array('books'))))[0];
		pg_assert_same(array(), $books['sent'], $service . ': not sent by itself');
		pg_assert_contains('failed This refund was paid before', accounting_payout_row($books, 9), $service . ': listed with its reason');
		pg_assert_same('', accounting_payout_row($books, 8), $service . ': a cancelled one is not');

		// A return issued later and the job's next passes leave it.
		$books = accounting_payout_sent($service, array_merge($steps, array(array('note', 61, array('grand_total' => 2000)), array('mark'), array('run'), array('books'))))[0];
		pg_assert_same(array(), $books['sent'], $service . ': nor later');

		$books = accounting_payout_sent($service, array_merge($steps, array(array('retry', 9), array('run'), array('mark'), array('run'), array('books'))))[0];
		pg_assert_same(-4000, $books['clearing'], $service . ': sent once a person sends it');

		$books = accounting_payout_sent($service, array_merge($steps, array(array('note', 61, array('grand_total' => 2000)), array('payout', 10, array('amount' => 2000)), array('mark'), array('run'), array('books'))))[0];
		pg_assert_same(-2000, $books['clearing'], $service . ': one recorded after the rule goes by itself');
	}
}

function test_accounting_payout_choose()
{
	pg_assert_same(array('id' => 5, 'why' => ''), pg_accounting_sync_payout_choose(array(5 => 1000), 400), 'a part of the only one');
	pg_assert_same(array('id' => 0, 'why' => 'larger'), pg_accounting_sync_payout_choose(array(5 => 1000), 1001));
	pg_assert_same(array('id' => 6, 'why' => ''), pg_accounting_sync_payout_choose(array(5 => 1000, 6 => 400), 400), 'the one of its amount');
	pg_assert_same(array('id' => 5, 'why' => ''), pg_accounting_sync_payout_choose(array(5 => 1000, 6 => 400), 600), 'the only one it fits');
	pg_assert_same(array('id' => 5, 'why' => ''), pg_accounting_sync_payout_choose(array(6 => 400, 5 => 400), 400), 'two alike: the older');
	pg_assert_same(array('id' => 0, 'why' => 'unclear'), pg_accounting_sync_payout_choose(array(5 => 1000, 6 => 900), 400));
	pg_assert_same(array('id' => 0, 'why' => 'unclear'), pg_accounting_sync_payout_choose(array(5 => 1000, 6 => 900), 1900));
	pg_assert_same(array('id' => 0, 'why' => 'larger'), pg_accounting_sync_payout_choose(array(5 => 1000, 6 => 0), 1001), 'one paid in full is no choice');
}

function test_accounting_payout_log()
{
	foreach (array(pg_accounting_sync_log_sql(5), pg_accounting_sync_counts_sql(0, 1)) as $sql) {
		pg_assert_contains("local_table <> 'erp_payouts'", $sql, 'which credit note a payment took is no send');
	}

	$item = pg_accounting_sync_log_item(array('kind' => 'payment', 'local_table' => 'erp_cash_transactions', 'local_id' => 9, 'order_id' => 4, 'number' => '1004', 'status' => 'failed', 'last_error' => 'x'));
	pg_assert_same('view_order.php?id=4', $item['link'], 'a payment of an order leads to it');
}

// Orders 1 and 2 on one invoice: the service holds one document that names
// both, and what is paid back for either order finds the return that gave it
// back.
function test_accounting_payout_of_a_shared_invoice()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$start = array(
			array('erp_on'),
			array('order', 1, array('total' => 10000, 'order_date' => 1000, 'paid_at' => 1000), array()),
			array('order', 2, array('total' => 10000, 'order_date' => 1000, 'paid_at' => 1000), array()),
			array('order', 3, array('total' => 10000, 'order_date' => 1000, 'paid_at' => 1000), array()),
		);
		$sale = array('note', 50, array('doc_type' => 'invoice', 'full_number' => 'F50', 'grand_total' => 20000), array(1, 2));
		$books = function (array $steps) use ($service, $start, $sale) {
			return accounting_payout_sent($service, array_merge($start, array(array('mark'), $sale, array('run')), $steps, array(array('books'))))[0];
		};

		$one = $books(array(array('run')));
		pg_assert_same(array(20000), array_column($one['records'], 'total'), $service . ': one document of the whole');
		pg_assert_same(($service === 'xero') ? array('N1, N2') : array('Orders: N1, N2'), $one[($service === 'xero') ? 'references' : 'notes'], $service . ': it names every order');

		$lost = accounting_payout_sent($service, array_merge($start, array(array('mark'), $sale, array('lose', ($service === 'xero') ? 'Invoices' : 'invoice', 1), array('run'), array('again'), array('run'), array('books'))))[0];
		pg_assert_same(array(20000), array_column($lost['records'], 'total'), $service . ': a second try makes no second one');

		// The second order's payment, and its return.
		$second = $books(array(array('note', 60, array('grand_total' => 4000), array(2)), array('payout', 9, array('amount' => 4000, 'order_id' => 2)), array('run'), array('run')));
		pg_assert_same(array(array(4000, 4000)), $second['paid'], $service . ': paid on the return of its order');

		// Paid back first, the return later; and the wait of an order with no invoice there.
		$late = $books(array(array('payout', 9, array('amount' => 4000, 'order_id' => 2)), array('run'), array('note', 60, array('grand_total' => 4000), array(2)), array('run'), array('run')));
		pg_assert_same(-4000, $late['clearing'], $service . ': the return calls its order\'s payment');
		pg_assert_same('', accounting_payout_row($books(array(array('payout', 9, array('amount' => 4000, 'order_id' => 3)), array('run'))), 9), $service . ': another order\'s payment is not this invoice\'s');

		// One return of both orders, paid by each.
		$both = $books(array(array('note', 60, array('grand_total' => 10000), array(1, 2)), array('payout', 9, array('amount' => 6000, 'order_id' => 1)), array('payout', 10, array('amount' => 4000, 'order_id' => 2)), array('run'), array('run')));
		pg_assert_same(-10000, $both['clearing'], $service . ': both on the one return');
		$over = $books(array(array('note', 60, array('grand_total' => 10000), array(1, 2)), array('payout', 9, array('amount' => 6000, 'order_id' => 1)), array('run'), array('payout', 10, array('amount' => 6000, 'order_id' => 2)), array('run')));
		pg_assert_same(-6000, $over['clearing'], $service . ': not more than is left of it');

		// A return of the first order takes no payment of the second.
		$other = $books(array(array('note', 60, array('grand_total' => 4000), array(1)), array('payout', 9, array('amount' => 4000, 'order_id' => 2)), array('run')));
		pg_assert_same(array(), $other['sent'], $service . ': never another order\'s return');

		// Before the rule: every order of the invoice is looked at.
		$past = accounting_payout_sent($service, array_merge($start, array($sale, array('payout', 8, array('amount' => 1000, 'order_id' => 1), true), array('payout', 9, array('amount' => 4000, 'order_id' => 2), true),
			array('payout', 10, array('amount' => 4000, 'order_id' => 3), true), array('mark'), array('run'), array('books'))))[0];
		pg_assert_same(array(true, true, false), array(accounting_payout_row($past, 8) !== '', accounting_payout_row($past, 9) !== '', accounting_payout_row($past, 10) !== ''), $service);
	}
}

// Whole numbers only, and how many were left out.
function test_accounting_order_numbers()
{
	pg_assert_same('', pg_accounting_sync_order_numbers(array(), 200));
	pg_assert_same('N1', pg_accounting_sync_order_numbers(array('N1'), 200), 'one as it is');
	pg_assert_same('N1, N2, N3', pg_accounting_sync_order_numbers(array(5 => 'N1', 'N2', 'N3'), 10), 'to the last character');
	pg_assert_same('N1 +2', pg_accounting_sync_order_numbers(array('N1', 'N2', 'N3'), 8));
	pg_assert_same('N1, N2 +2', pg_accounting_sync_order_numbers(array('N1', 'N2', 'N3', 'N4'), 9));

	$fifty = array_map(function ($n) { return 'ORD-2026-' . $n; }, range(1001, 1050));
	$text = pg_accounting_sync_order_numbers($fifty, 200);
	pg_assert_true(mb_strlen($text) <= 200, 'within the field');
	pg_assert_same(50, substr_count($text, 'ORD-') + (int) substr($text, strrpos($text, '+') + 1), 'every order is counted');
}
