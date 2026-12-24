<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the deposit an open invoice names (includes/erp/open_deposits.php):
 * the invoice read as if nothing had been paid ahead while the account held a
 * receipt no invoice had taken, so the customer was asked for it twice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/open_deposits.php');

function erp_open_deposits_test_row($id, $date, $left)
{
	return array('id' => $id, 'doc_date' => $date, 'left_amount' => $left, 'cash_id' => $id + 100, 'description' => 'Row ' . $id);
}

// id => named amount, in the order named.
function erp_open_deposits_test_named($rows)
{
	$named = array();
	foreach ($rows as $row) {
		$named[$row['id']] = $row['named'];
	}

	return $named;
}

function test_erp_open_deposit_credit_is_what_the_open_invoices_do_not_explain()
{
	// Invoice of 10,260 with 6,000 collected, and 1,000 paid before it.
	pg_assert_same(100000, erp_open_deposit_credit(326000, 426000, 0, true), 'the deposit, although the balance is a debt');
	pg_assert_same(0, erp_open_deposit_credit(426000, 426000, 0, true), 'a deposit already paid back is no credit');
	pg_assert_same(0, erp_open_deposit_credit(476000, 426000, 0, true), 'a debt without an invoice is not a credit');
	pg_assert_same(100000, erp_open_deposit_credit(276000, 426000, 50000, true), 'what the shop owes the account on a purchase is not a deposit');
}

function test_erp_open_deposit_credit_on_a_purchase_is_the_advance_to_the_supplier()
{
	pg_assert_same(100000, erp_open_deposit_credit(-326000, 0, 426000, false), 'paid ahead of the supplier\'s invoice');
	pg_assert_same(0, erp_open_deposit_credit(-326000, 0, 426000, true), 'and it is nothing a customer left');
	pg_assert_same(0, erp_open_deposit_credit(-426000, 0, 426000, false), 'nothing paid ahead');
}

function test_erp_open_deposit_pick_names_no_more_than_the_credit()
{
	$receipts = array(
		erp_open_deposits_test_row(1, '2026-01-05', 100000),
		erp_open_deposits_test_row(2, '2026-02-05', 30000),
	);

	pg_assert_same(array(2 => 30000, 1 => 100000), erp_open_deposits_test_named(erp_open_deposit_pick($receipts, array(), 200000)), 'each with what it has left, the newest first');
	pg_assert_same(array(2 => 30000, 1 => 20000), erp_open_deposits_test_named(erp_open_deposit_pick($receipts, array(), 50000)), 'the last one only up to the credit');
	pg_assert_same(array(), erp_open_deposit_pick($receipts, array(), 0), 'no credit, nothing named');
	pg_assert_same(array(), erp_open_deposit_pick(array(), array(), 50000), 'a credit without a receipt names none');
}

function test_erp_open_deposit_pick_leaves_the_receipt_paid_back_to_the_last()
{
	$receipts = array(
		erp_open_deposits_test_row(1, '2026-01-05', 30000),
		erp_open_deposits_test_row(2, '2026-02-05', 100000),
	);
	$paid_back = array(erp_open_deposits_test_row(3, '2026-02-10', 100000));

	pg_assert_same(array(1 => 30000), erp_open_deposits_test_named(erp_open_deposit_pick($receipts, $paid_back, 30000)), 'the newer receipt went back, the older one is still held');

	$before = array(erp_open_deposits_test_row(3, '2026-02-01', 100000));
	pg_assert_same(array(2 => 30000), erp_open_deposits_test_named(erp_open_deposit_pick($receipts, $before, 30000)), 'money that went out before a receipt did not give it back');

	$twice = array(
		erp_open_deposits_test_row(1, '2026-01-05', 100000),
		erp_open_deposits_test_row(2, '2026-02-05', 100000),
		erp_open_deposits_test_row(4, '2026-03-05', 40000),
	);
	$both = array(erp_open_deposits_test_row(5, '2026-01-10', 100000), erp_open_deposits_test_row(6, '2026-02-10', 100000));
	pg_assert_same(array(4 => 40000), erp_open_deposits_test_named(erp_open_deposit_pick($twice, $both, 40000)), 'each return gives back one receipt');
}

function erp_open_deposits_test_held($count = 1)
{
	$row = erp_open_deposits_test_row(1, '2026-02-05', 100000);

	return array('count' => $count, 'total' => 100000, 'named' => 100000, 'rows' => array($row + array('named' => 100000, 'order_id' => 12, 'order_number' => '1024')));
}

function test_erp_open_deposits_note_links_the_receipt_for_a_cash_clerk()
{
	$invoice = array('direction' => 'sales', 'order_id' => 12, 'account_id' => 9);
	$html = erp_open_deposits_html(erp_open_deposits_test_held(), $invoice, '', true, true);

	pg_assert_contains('href="erp_receipt.php?id=101"', $html, 'the receipt screen, where it is allocated');
	pg_assert_true(strpos($html, '1024') === false, 'the invoice\'s own order is not named');
	pg_assert_true(strpos($html, 'edit_erp_account.php') === false, 'nothing more to look up');

	$other = array('order_id' => 13) + $invoice;
	pg_assert_contains('1024', erp_open_deposits_html(erp_open_deposits_test_held(), $other, '', true, true), 'money taken for another order says so');
	pg_assert_contains('edit_erp_account.php?id=9', erp_open_deposits_html(erp_open_deposits_test_held(8), $invoice, '', true, true), 'the rest is on the account');
}

function test_erp_open_deposits_note_has_no_link_without_the_cash_right()
{
	$invoice = array('direction' => 'purchase', 'order_id' => 0, 'account_id' => 9);
	$html = erp_open_deposits_html(erp_open_deposits_test_held(), $invoice, '', false, false);

	pg_assert_true(strpos($html, 'erp_receipt.php') === false, 'no link to "Access denied"');
	pg_assert_contains('#101', $html, 'the payment is still named');
	pg_assert_same('', erp_open_deposits_html(array('count' => 0, 'total' => 0, 'named' => 0, 'rows' => array()), $invoice, '', true, true), 'nothing held, nothing said');
}

function test_erp_open_deposit_currency_sql_reads_a_row_as_the_module_does()
{
	pg_assert_same("t.currency = 'EUR'", erp_open_deposit_currency_sql('t', 'EUR', 'USD', true), 'the stored code');
	pg_assert_contains('t.exchange_rate = 1', erp_open_deposit_currency_sql('t', 'USD', 'USD', false), 'foreign currencies off: a row booked one to one is in the base');
	pg_assert_contains('t.exchange_rate <> 1', erp_open_deposit_currency_sql('t', 'EUR', 'USD', false), 'and one at a rate is in its own');
}

function test_erp_open_deposits_stand_under_the_figures_of_the_invoice()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	$figures = strpos($screen, "\$money(\$open_amount) . '</div>");
	$note = strpos($screen, "' . \$output_open_deposits . '");

	pg_assert_contains('erp_open_deposits_html(erp_open_deposits($invoice)', $screen, 'the screen asks for them');
	pg_assert_true(($figures !== false) && ($note !== false) && ($note > $figures), 'under the figures');
}

function test_erp_open_deposits_total_is_the_credit_also_without_a_receipt()
{
	// An invoice of 100 paid and returned in full beside an open one of 100
	// leaves the balance at 0; an opening balance of 100 in the customer's
	// favour does the same. No receipt has money left in either.
	$credit = erp_open_deposit_credit(0, 10000, 0, true);
	pg_assert_same(array('count' => 0, 'total' => 10000, 'named' => 0, 'rows' => array()), erp_open_deposits_answer($credit, array()), 'the customer\'s credit is told without a receipt');

	$credit = erp_open_deposit_credit(0, 0, 10000, false);
	pg_assert_same(array('count' => 0, 'total' => 10000, 'named' => 0, 'rows' => array()), erp_open_deposits_answer($credit, array()), 'and the shop\'s credit with a supplier');

	$held = erp_open_deposits_answer(30000, erp_open_deposit_pick(array(erp_open_deposits_test_row(1, '2026-02-05', 20000)), array(), 30000));
	pg_assert_same(array(1, 30000, 20000), array($held['count'], $held['total'], $held['named']), 'a receipt names a part of it');
}

function test_erp_open_deposits_note_says_what_has_no_receipt()
{
	$held = array('count' => 0, 'total' => 10000, 'named' => 0, 'rows' => array());

	foreach (array('sales', 'purchase') as $direction) {
		$invoice = array('direction' => $direction, 'order_id' => 0, 'account_id' => 9);

		$html = erp_open_deposits_html($held, $invoice, '', true, true);
		pg_assert_contains('100.00', str_replace(',', '.', $html), 'the note stands without a receipt, ' . $direction);
		pg_assert_contains(h(lang('From a return, an opening balance or another entry on the account, without a receipt or payment to allocate')), $html, 'and says where it comes from');
		pg_assert_true(strpos($html, 'erp_receipt.php') === false, 'no receipt to open');
		pg_assert_true(strpos($html, h(lang('To take it off this invoice, open the receipt and allocate it.'))) === false, 'no allocation is promised');
		pg_assert_true(strpos($html, h(lang('To take it off this invoice, open the payment and allocate it.'))) === false, 'nor for a payment');

		$covered = erp_open_deposits_html(erp_open_deposits_test_held(), $invoice, '', true, true);
		pg_assert_true(strpos($covered, 'erp_open_deposits_rest') === false, 'receipts that cover the credit need no other sentence');

		$part = array('total' => 130000) + erp_open_deposits_test_held();
		pg_assert_contains('erp_open_deposits_rest', erp_open_deposits_html($part, $invoice, '', true, true), 'a part without a receipt is told beside them');
	}
}
