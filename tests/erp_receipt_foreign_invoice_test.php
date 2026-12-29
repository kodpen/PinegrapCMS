<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a receipt against a foreign currency invoice while the ERP's
 * foreign currency switch is off (includes/erp/cash.php, erp_receipt_money();
 * includes/erp/fx.php, erp_fx_money_currency()): an invoice of 95.20 EUR was
 * closed with 95.20 USD, and the account kept the rest of what it is worth.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

// A currency that is never the runner's base.
function erp_receipt_foreign_test_code()
{
	return (erp_base_currency() === 'EUR') ? 'GBP' : 'EUR';
}

function erp_receipt_foreign_test_invoice($currency, $rate)
{
	return array('id' => 5, 'account_id' => 3, 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'issued', 'full_number' => 'A-5',
		'currency' => $currency, 'exchange_rate' => $rate, 'exchange_rate_date' => '2026-11-03', 'exchange_rate_source' => 'order',
		'grand_total' => 9520, 'grand_total_base' => 11900, 'paid_total' => 0);
}

function test_erp_receipt_foreign_money_currency_of_a_row()
{
	$base = erp_base_currency();
	$code = erp_receipt_foreign_test_code();

	pg_assert_same($code, erp_fx_money_currency(array('currency' => strtolower($code), 'exchange_rate' => '1.25000000'), false), 'a foreign row keeps its code');
	pg_assert_same($code, erp_fx_money_currency(array('currency' => $code), false), 'without its rate it is not taken for home money');
	pg_assert_same($base, erp_fx_money_currency(array('currency' => $code, 'exchange_rate' => '1.00000000'), false), 'a fixed code written at rate 1 is home money');
	pg_assert_same($base, erp_fx_money_currency(array('currency' => '', 'exchange_rate' => '1'), false), 'a blank code is home money');
	pg_assert_same($base, erp_fx_money_currency(array('currency' => $base, 'exchange_rate' => '2'), false), 'the home code');
	pg_assert_same($code, erp_fx_money_currency(array('currency' => $code, 'exchange_rate' => '1'), true), 'with the switch on the code decides');
	pg_assert_same('', erp_fx_money_currency(array('currency' => ''), true), 'and a blank one stays blank');
}

function test_erp_receipt_foreign_money_takes_the_invoice_currency_and_rate()
{
	$code = erp_receipt_foreign_test_code();
	$invoice = erp_receipt_foreign_test_invoice($code, '1.25000000');
	$own = array('currency' => $code, 'exchange_rate' => 1.25, 'exchange_rate_date' => '2026-11-03', 'exchange_rate_source' => 'order');

	pg_assert_same($own, erp_receipt_money(array('doc_date' => '2026-12-01'), $invoice, false), 'no currency given');
	pg_assert_same($own, erp_receipt_money(array('doc_date' => '2026-12-01', 'currency' => $code, 'exchange_rate' => 0), $invoice, false), 'its currency without a rate');
	pg_assert_same(11900, erp_to_base(9520, $own['exchange_rate']), 'the money that closes it is worth what was invoiced');

	pg_assert_same(array('currency' => $code, 'exchange_rate' => 1.3, 'exchange_rate_date' => '2026-12-01', 'exchange_rate_source' => 'api'),
		erp_receipt_money(array('doc_date' => '2026-12-01', 'currency' => $code, 'exchange_rate' => 1.3, 'exchange_rate_source' => 'api'), $invoice, false), 'a rate that was given is kept');
}

function test_erp_receipt_foreign_money_in_the_home_currency()
{
	$base = erp_base_currency();
	$code = erp_receipt_foreign_test_code();
	$home = array('currency' => $base, 'exchange_rate' => 1.0, 'exchange_rate_date' => '2026-12-01', 'exchange_rate_source' => 'base');

	pg_assert_same($home, erp_receipt_money(array('doc_date' => '2026-12-01'), null, false), 'no invoice');
	pg_assert_same($home, erp_receipt_money(array('doc_date' => '2026-12-01', 'currency' => $base, 'exchange_rate' => 1), erp_receipt_foreign_test_invoice($code, '1.25'), false), 'home money named for a foreign invoice stays home money');
	pg_assert_same($home, erp_receipt_money(array('doc_date' => '2026-12-01', 'currency' => $code), erp_receipt_foreign_test_invoice($code, '1.00000000'), false), 'an invoice under a fixed code at rate 1');
	pg_assert_same($code, erp_receipt_money(array('currency' => $code, 'exchange_rate' => 1.25), null, false)['currency'], 'a foreign currency without an invoice is not renamed to the home one');
}

function test_erp_receipt_foreign_money_with_the_switch_on()
{
	$base = erp_base_currency();
	$code = erp_receipt_foreign_test_code();
	$invoice = erp_receipt_foreign_test_invoice($code, '1.25');

	pg_assert_same($base, erp_receipt_money(array(), $invoice, true)['currency'], 'no currency given is the home currency');
	pg_assert_same(0.0, erp_receipt_money(array('currency' => $code), $invoice, true)['exchange_rate'], 'the rate has to be given');
	pg_assert_same(1.3, erp_receipt_money(array('currency' => $code, 'exchange_rate' => 1.3), $invoice, true)['exchange_rate'], 'and is taken');
}

function test_erp_receipt_foreign_invoice_is_not_closed_by_home_money()
{
	$base = erp_base_currency();
	$code = erp_receipt_foreign_test_code();

	pg_assert_same(lang(array(
		'string' => 'Invoice {var:1} is in {var:2}; record the receipt in that currency.',
		'vars' => array('A-5', $code),
	)), erp_receipt_invoice_refusal(erp_receipt_foreign_test_invoice($code, '1.25'), 3, $base, true), 'refused with the reason');
}

function test_erp_receipt_foreign_till_refusal_says_how_to_go_on()
{
	$base = erp_base_currency();
	$code = erp_receipt_foreign_test_code();

	pg_assert_same('', erp_receipt_till_currency_refusal($code, $code, $base, false), 'a till in the currency');
	pg_assert_same(lang(array(
		'string' => 'The money is in {var:1} but that till or bank account is kept in {var:2}. Choose one kept in {var:1}, or switch foreign currencies on in Site Settings › Accounting › Foreign currency to open one.',
		'vars' => array($code, $base),
	)), erp_receipt_till_currency_refusal('', $code, $base, false), 'a home till');
	pg_assert_same(lang(array(
		'string' => 'That till or bank account is kept in {var:1}, so it cannot take a movement in {var:2}.',
		'vars' => array($base, $code),
	)), erp_receipt_till_currency_refusal('', $code, $base), 'as before with the switch on');
}

// The exchange difference has a setting of its own; the switch only hides the
// choice of a currency.
function test_erp_receipt_foreign_difference_follows_its_own_setting()
{
	if (!defined('ERP_FX_AUTO_DIFF')) {
		pg_assert_same(true, erp_fx_auto_diff(), 'on when it was never saved, the switch off');
	}
}
