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

// An as-of date with nothing open says so instead of drawing headings over
// a row of zeros. The sentence stands in the table's place: a message row
// spanning every column sat in the middle of a table wider than a phone and
// was cut off at its edge.
function test_erp_aging_screen_says_nothing_is_open()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_aging.php');
	pg_assert_contains("\$output_table = (\$output_rows === '')", $source, 'empty state replaces the table');
	pg_assert_contains("lang('No invoices were open on this date.')", $source, 'empty message');
	pg_assert_same(false, strpos($source, 'colspan='), 'no message row inside the table');
}

// The cash flow's empty tables say so in the table's place too.
function test_erp_cashflow_empty_tables_keep_their_message_in_view()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_cashflow.php');
	pg_assert_contains("(\$output_till_rows === '') ? \$output_empty(lang('There are no tills yet.'))", $source, 'by till');
	pg_assert_contains("(\$output_method_rows === '') ? \$output_empty(lang('No movements in this period.'))", $source, 'by payment method');
	pg_assert_contains("(\$output_item_rows === '')", $source, 'expected movements');
	pg_assert_same(false, strpos($source, 'colspan="6"'), 'no message row in the expected movements');
	pg_assert_same(false, strpos($source, 'colspan="8"'), 'no message row in the by-till table');
}
