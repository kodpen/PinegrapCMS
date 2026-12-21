<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found on the ERP Aging (erp_aging.php) and Cash Flow
 * (erp_cashflow.php) report screens: a period longer than the report covers
 * was cut from the start without a word, and an aging date with nothing
 * open drew a table of headings over a zero total.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/cashflow.php');

// A period longer than the report covers is cut from the start, and the
// options say so, so the screen can tell why Start moved.
function test_erp_cashflow_options_report_a_trimmed_period()
{
	$options = erp_cashflow_options(array('from' => '2020-01-01', 'to' => '2026-11-30', 'group' => 'month'));
	pg_assert_same(ERP_CASHFLOW_MAX_DAYS, $options['days'], 'cut to the longest period');
	pg_assert_true($options['trimmed'], 'trimmed is reported');

	$options = erp_cashflow_options(array('from' => '2026-01-01', 'to' => '2026-11-30', 'group' => 'month'));
	pg_assert_false($options['trimmed'], 'a period that fits is not trimmed');

	$options = erp_cashflow_options(array());
	pg_assert_false($options['trimmed'], 'the default period is not trimmed');
}

// The screen names the cut under the period table.
function test_erp_cashflow_screen_notes_a_trimmed_period()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_cashflow.php');
	pg_assert_contains("if (\$options['trimmed'])", $source, 'the note is conditional on the cut');
	pg_assert_contains("'The report covers at most {var:1} days at a time.'", $source, 'the note names the limit');
}

// An as-of date with nothing open says so in the table instead of drawing
// headings over a row of zeros; the message row stays put when sorting.
function test_erp_aging_screen_says_nothing_is_open()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_aging.php');
	pg_assert_contains("if (\$output_rows === '')", $source, 'empty state');
	pg_assert_contains("lang('No invoices were open on this date.')", $source, 'empty message');
	pg_assert_contains('<tr data-pg-sort-fixed><td colspan="' . "' . (count(\$buckets) + 2) . '" . '"', $source, 'spans every column and is not sorted');
}
