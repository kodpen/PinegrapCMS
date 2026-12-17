<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the ERP VAT report's workbook (erp_vat_report.php): a workbook
 * that could not be written went back to the bare address, so the screen
 * said so over this month's figures instead of the period asked for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_erp_vat_report_failed_workbook_keeps_the_period()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_vat_report.php');
	$failed = strpos($source, "lang('The workbook could not be written.')");

	pg_assert_true($failed !== false, 'the failure is told');
	$back = substr($source, $failed, 300);
	pg_assert_true(strpos($back, "'from' => \$period['from'], 'to' => \$period['to']") !== false, 'it goes back to the period asked for');
}
