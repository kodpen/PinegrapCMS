<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP money reports: the cash flow period's length counted in
 * calendar days whatever the site's time zone (includes/erp/cashflow.php),
 * the by-till table keeping a passive till that still holds money, and the
 * VAT report's By rate figures adding up to the document's own figures in a
 * foreign currency (includes/erp/vat_report.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/vat_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cashflow.php');

// A month that crosses a daylight saving change has all its days: the
// seconds between its ends are an hour short of whole days there.
function test_erp_cashflow_options_days_across_dst()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	$options = erp_cashflow_options(array('from' => '2026-03-01', 'to' => '2026-03-31', 'group' => 'day'));
	pg_assert_same(31, $options['days'], 'March in Berlin');

	$options = erp_cashflow_options(array('from' => '2023-01-01', 'to' => '2026-11-30', 'group' => 'month'));
	pg_assert_same(ERP_CASHFLOW_MAX_DAYS, $options['days'], 'capped');
	pg_assert_same('2023-11-27', $options['from'], 'the cap counts calendar days');

	date_default_timezone_set($zone);
}

// A passive till that moved nothing is left out only when it holds nothing:
// its opening is in the period's opening, so the tills' closings add up to
// the period's closing.
function test_erp_cashflow_till_listed()
{
	pg_assert_true(erp_cashflow_till_listed(true, 0, 0), 'active');
	pg_assert_true(erp_cashflow_till_listed(false, 3, 0), 'passive with movements');
	pg_assert_true(erp_cashflow_till_listed(false, 0, 50000), 'passive holding money');
	pg_assert_true(erp_cashflow_till_listed(false, 0, -100), 'passive below zero');
	pg_assert_false(erp_cashflow_till_listed(false, 0, 0), 'passive and empty');
}

// The tax by rate of a foreign-currency document adds up to the document's
// tax in the base currency: rounding each line on its own drifted from it.
function test_erp_vat_add_document_rounds_like_the_document()
{
	$document = array('id' => 7, 'currency' => 'EUR', 'exchange_rate' => '1.5', 'withholding_total' => 0, 'grand_total' => 0, 'grand_total_base' => 0);
	$line = array('tax_rate' => '20.000', 'line_total' => 5, 'discount_amount' => 0, 'tax_total' => 1, 'withholding_code' => '', 'withholding_rate' => 0, 'withholding_amount' => 0, 'tax2_rate' => 0, 'tax2_amount' => 0);
	$lines = array($line, $line, $line);

	$bucket = erp_vat_bucket();
	erp_vat_add_document($bucket, 'sales', $document, $lines);
	$figures = erp_accountant_document_figures($document, $lines);

	pg_assert_same($figures['vat_base'], $bucket['vat']['sales|vat|20.000']['tax_amount'], 'tax');
	pg_assert_same($figures['net_base'], $bucket['vat']['sales|vat|20.000']['net'], 'net');

	// Two rates: the groups together give the document's figure.
	$other = $line;
	$other['tax_rate'] = '10.000';
	$lines = array($line, $other, $line, $other, $line);
	$bucket = erp_vat_bucket();
	erp_vat_add_document($bucket, 'sales', $document, $lines);
	$figures = erp_accountant_document_figures($document, $lines);

	pg_assert_same($figures['vat_base'], $bucket['vat']['sales|vat|20.000']['tax_amount'] + $bucket['vat']['sales|vat|10.000']['tax_amount'], 'two rates');

	// The base currency is never converted.
	$document['currency'] = erp_base_currency();
	$bucket = erp_vat_bucket();
	erp_vat_add_document($bucket, 'sales', $document, array($line, $line, $line));
	pg_assert_same(3, $bucket['vat']['sales|vat|20.000']['tax_amount'], 'base currency');
}
