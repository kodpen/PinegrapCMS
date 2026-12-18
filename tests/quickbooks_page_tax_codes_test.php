<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the help line under Tax codes on QuickBooks' Connections page:
 * it names each EU state's standard and reduced rates, as the list holds
 * both, with the same key as Xero's Tax rates line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_quickbooks_page_tax_codes_help_line()
{
	$line = 'The rates of the tax zones, the products\\\' own rates, 0% for an untaxed sale, the rates of the sales and refunds waiting to be sent and, with Rates by the buyer\\\'s country on, each EU state\\\'s standard and reduced rates.';
	$quickbooks = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks_page.php');
	$xero = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/xero_page.php');

	pg_assert_true(strpos($quickbooks, "lang('" . $line . "')") !== false, 'QuickBooks names the reduced rates and the waiting sales\' rates');
	pg_assert_true(strpos($xero, "lang('" . $line . "')") !== false, 'the same key as Xero');
	pg_assert_true(strpos($quickbooks, 'the EU standard rates.') === false, 'the old line is gone');
}
