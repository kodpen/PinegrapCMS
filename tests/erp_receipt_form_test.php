<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP receipt and expense forms and the receipt cancel: amount
 * boxes filled with a plain figure (erp_money_input()), an invoice the
 * movement cannot close refused before the form is drawn, a cancelled
 * invoice named as cancelled, and a cancelled payment worded as a payment.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

function erp_receipt_form_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The box holds the figure only; its adornment names the currency.
function test_erp_money_input_has_no_symbol()
{
	$separators = erp_number_separators();
	$expected = number_format(5536.40, 2, $separators['decimal'], $separators['thousands']);

	pg_assert_same($expected, erp_money_input(553640), 'a plain figure with the store separators');
	pg_assert_same($expected, erp_money_input(-553640), 'no minus either');
	pg_assert_same(erp_kurus($expected), 553640, 'erp_kurus() reads it back');
}

function test_erp_amount_boxes_are_filled_without_a_symbol()
{
	foreach (array('add_erp_receipt.php', 'add_erp_expense.php') as $file) {
		$src = erp_receipt_form_source($file);

		pg_assert_false((bool) preg_match("/assign_field_value\\('(amount|tax_amount)', erp_money_out_currency\\(/", $src), $file . ': no amount box takes the symbol text');
		pg_assert_contains("assign_field_value('amount', erp_money_input(", $src, $file . ': the amount box takes the plain figure');
	}
}

// The boxes of the amounts to allocate are written as the site writes money,
// and take a decimal comma or a point.
function test_erp_receipt_allocate_boxes_follow_the_site()
{
	$src = erp_receipt_form_source('erp_receipt.php');

	pg_assert_true((bool) preg_match('/name="allocate\[.*? value="\' \. (.*?) \. \'" \/>/', $src, $box), 'the box is found');
	pg_assert_contains("h(erp_money_input(\$proposed, (string) \$receipt['currency']))", $box[1], 'the amount proposed takes the site separators');
	pg_assert_contains("erp_kurus((string) \$text, (string) \$receipt['currency'])", $src, 'what is typed is read with the same currency');

	foreach (array('1048,92', '1048.92', '1.048,92', '1,048.92', "1\u{00A0}048,92", "1\u{202F}048,92", erp_money_input(104892, 'TRY')) as $typed) {
		pg_assert_same(104892, erp_kurus($typed, 'TRY'), $typed . ' is read');
		pg_assert_same('', pg_money_thousandth_refusal('Amount', $typed, 'TRY'), $typed . ' is not refused');
	}
}

// A cancelled invoice is named as cancelled, before "already closed".
function test_erp_receipt_invoice_refusal_names_a_cancelled_invoice()
{
	$invoice = array('account_id' => 7, 'status' => 'cancelled', 'doc_type' => 'invoice', 'direction' => 'sales',
		'currency' => 'TRY', 'grand_total' => 1000, 'paid_total' => 0);

	pg_assert_same(lang('That invoice has been cancelled.'), erp_receipt_invoice_refusal($invoice, 7, 'TRY', true), 'cancelled');
}

// The form opened from an invoice asks the save's refusal before drawing.
function test_erp_receipt_form_refuses_an_invoice_it_cannot_close()
{
	$src = erp_receipt_form_source('add_erp_receipt.php');
	$refusal = (int) strpos($src, '$preset_refusal = ');

	pg_assert_true($refusal > 0, 'the form works out a refusal');
	pg_assert_contains('erp_receipt_invoice_refusal($preset_invoice, ', substr($src, $refusal, 300), 'with the save\'s own check');
	pg_assert_true($refusal < (int) strpos($src, '<form name="form" action="add_erp_receipt.php"'), 'before the form is drawn');
}

// A cancelled payment is stored as a payment's cancellation.
function test_erp_receipt_cancel_words_a_payment_as_a_payment()
{
	$src = erp_receipt_form_source('includes/erp/cash.php');
	$cancel = substr($src, (int) strpos($src, 'function erp_receipt_cancel('));

	pg_assert_contains("'Cancellation of payment {var:1} dated {var:2}: {var:3}'", $cancel, 'the payment wording');
	pg_assert_contains("((string) \$receipt['direction'] === 'out')", $cancel, 'chosen by the money\'s direction');
}

// The invoice's settlement icon names a payment as a payment.
function test_erp_invoice_settlement_icon_names_a_payment()
{
	$src = erp_receipt_form_source('edit_erp_invoice.php');

	pg_assert_contains("(((string) \$settlement['source_type'] === 'payment') ? lang('Payment') : lang('Receipt'))", $src, 'the tooltip follows the source');
}

// Opened for an account made passive since (its last cents come in, a refund
// goes back), the form keeps that account chosen: the list offers active ones
// only, so it opened on "Choose an account" and nothing said why.
function test_erp_receipt_form_keeps_a_passive_account()
{
	$src = erp_receipt_form_source('add_erp_receipt.php');
	$list = (int) strpos($src, "erp_accounts(array('status' => 'active'))");
	$keep = (int) strpos($src, '$account_options = erp_invoice_form_keep_account($account_options, ');

	pg_assert_true($list > 0, 'the active accounts are listed');
	pg_assert_true($keep > $list, 'the chosen account is added after them');
	pg_assert_true($keep < (int) strpos($src, "'data-pg-combobox' => ''"), 'before the list is drawn');
	pg_assert_contains("/includes/erp/invoice_form.php'", $src, 'the file of that helper is loaded');
}

// With foreign currencies off a refund takes the currency and rate of the
// order's own invoice; a receipt, a movement without an order and one in the
// home currency ask no invoice they do not name.
function test_erp_receipt_money_invoice_of_a_refund()
{
	$named = array('id' => 5, 'currency' => 'EUR', 'exchange_rate' => '1.10');
	$refund = array('direction' => 'payment', 'order_id' => 3, 'account_id' => 7, 'currency' => 'EUR');

	pg_assert_same($named, erp_receipt_money_invoice($refund, $named, false), 'the invoice named goes first');
	pg_assert_same(null, erp_receipt_money_invoice($refund, null, true), 'with foreign currencies on the rate is asked');
	pg_assert_same(null, erp_receipt_money_invoice(array('direction' => 'collection') + $refund, null, false), 'a receipt');
	pg_assert_same(null, erp_receipt_money_invoice(array('order_id' => 0) + $refund, null, false), 'no order');
	pg_assert_same(null, erp_receipt_money_invoice(array('currency' => erp_base_currency()) + $refund, null, false), 'the home currency');

	$money = erp_receipt_money(array('exchange_rate' => 0) + $refund, $named + array('exchange_rate_date' => '2026-12-01', 'exchange_rate_source' => 'order'), false);
	pg_assert_same(array('EUR', 1.10), array($money['currency'], $money['exchange_rate']), 'at the invoice\'s rate');
}

// Money into a card terminal is a card payment: the form no longer says
// "Cash" until somebody notices.
function test_erp_receipt_method_follows_the_till()
{
	pg_assert_same(array('cash', 'card', 'card', 'transfer', 'cash'),
		array_map('erp_till_usual_method', array('cash', 'pos', 'credit_card', 'bank', '')));

	foreach (array('cash', 'pos', 'credit_card', 'bank') as $kind) {
		pg_assert_true(in_array(erp_till_usual_method($kind), erp_cash_payment_methods(), true), $kind);
	}

	$source = erp_receipt_form_source('add_erp_receipt.php');
	pg_assert_contains("erp_till_usual_method(\$till['kind'])", $source, 'each till with its method');
	pg_assert_contains('id="erp_receipt_till_methods"', $source, 'read by the script');
}
