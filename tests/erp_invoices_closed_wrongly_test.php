<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the warning above the ERP invoice list: invoices once closed
 * with the same figure in the home currency, 95.20 EUR with 95.20 USD
 * (includes/erp/fx.php, erp_fx_same_figure_settlement() and
 * erp_fx_same_figure_summary(); erp_invoices.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

// An allocation as the query reads it: 95.20 of home money taken off an
// invoice of 95.20 in another currency, worth 119.00 at home.
function erp_closed_wrongly_test_row($over = array())
{
	return $over + array(
		'invoice_id' => 5, 'amount' => 9520, 'amount_base' => 9520, 'doc_date' => '2026-11-03',
		'invoice_currency' => erp_closed_wrongly_test_code(), 'invoice_rate' => '1.25000000',
		'money_currency' => erp_base_currency(), 'money_rate' => '1.00000000',
		'money_type' => 'collection', 'reversal_id' => 0,
	);
}

// A currency that is never the runner's base.
function erp_closed_wrongly_test_code()
{
	return (erp_base_currency() === 'EUR') ? 'GBP' : 'EUR';
}

function test_erp_closed_wrongly_same_figure_in_home_money_counts()
{
	pg_assert_true(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row()), '95.20 EUR closed with 95.20 USD');
	pg_assert_true(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('money_type' => 'payment'))), 'a supplier payment');
	pg_assert_true(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('amount' => 5000, 'amount_base' => 5000))), 'a part of the invoice');
	pg_assert_true(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('money_currency' => erp_base_currency() === 'TRY' ? 'USD' : 'TRY'))), 'home money an old version wrote under a fixed code at rate 1');
}

function test_erp_closed_wrongly_converted_sum_does_not_count()
{
	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('amount_base' => 11900))), '119.00 USD for 95.20 EUR');
	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('amount' => 0, 'amount_base' => 0))), 'nothing taken off');
}

function test_erp_closed_wrongly_one_currency_does_not_count()
{
	$base = erp_base_currency();
	$code = erp_closed_wrongly_test_code();

	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('invoice_currency' => $base, 'invoice_rate' => '1.00000000'))), 'both in the home currency');
	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('money_currency' => $code, 'money_rate' => '1.25000000', 'amount_base' => 11900))), 'both in the invoice currency');
	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('money_currency' => $code, 'money_rate' => '1.25000000'))), 'money that is not home money');
}

// Old versions wrote TRY at rate 1 on every row, whatever the home currency.
function test_erp_closed_wrongly_fixed_code_at_rate_one_does_not_count()
{
	$fixed = (erp_base_currency() === 'TRY') ? 'USD' : 'TRY';

	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('invoice_currency' => $fixed, 'invoice_rate' => '1.00000000'))), 'the invoice alone');
	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('invoice_currency' => $fixed, 'invoice_rate' => '1.00000000', 'money_currency' => $fixed))), 'the invoice and its receipt');
}

function test_erp_closed_wrongly_cancelled_receipt_and_gift_card_do_not_count()
{
	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('reversal_id' => 12))), 'a cancelled receipt');
	pg_assert_false(erp_fx_same_figure_settlement(erp_closed_wrongly_test_row(array('money_type' => 'gift_card'))), 'a gift card credit is no receipt');
}

// Two receipts of one invoice are one invoice; one receipt inside the lock is
// enough for the row to speak of it.
function test_erp_closed_wrongly_summary()
{
	$rows = array(
		erp_closed_wrongly_test_row(array('invoice_id' => 5, 'doc_date' => '2026-09-10')),
		erp_closed_wrongly_test_row(array('invoice_id' => 5, 'doc_date' => '2026-11-10')),
		erp_closed_wrongly_test_row(array('invoice_id' => 8, 'doc_date' => '2026-11-12')),
		erp_closed_wrongly_test_row(array('invoice_id' => 9, 'doc_date' => '2026-01-01', 'reversal_id' => 3)),
	);

	pg_assert_same(array('ids' => array(5, 8), 'first_date' => '2026-09-10'), erp_fx_same_figure_summary($rows), 'each invoice once, the earliest receipt that counts');
	pg_assert_same(array('ids' => array(), 'first_date' => ''), erp_fx_same_figure_summary(array()), 'none');
}

// The screen only reads: one warning row, only above zero, and the link that
// narrows the same list, kept with the rest of the address.
function test_erp_closed_wrongly_screen()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoices.php');

	pg_assert_contains("'edoc', 'closed', 'search')", $source, 'the view is part of the address');
	pg_assert_contains("if (!empty(\$same_figure['ids'])) {", $source, 'no row without such an invoice');
	pg_assert_contains("erp_locked(\$same_figure['first_date'])", $source, 'the period lock is named when it holds a receipt');
	pg_assert_contains("array('closed' => 'other_currency')", $source, 'the link');
}

// The query starts from the invoices in another currency. Without the fixed
// order the whole ledger is joined at every opening of the list.
function test_erp_closed_wrongly_query_starts_from_the_invoices()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

	pg_assert_contains('SELECT STRAIGHT_JOIN s.invoice_id', $source);
	pg_assert_contains("FROM erp_invoices i\n        INNER JOIN erp_settlements s", str_replace("\r", '', $source));
}
