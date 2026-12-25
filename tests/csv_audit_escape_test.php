<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the Audit Trail and the ERP Audit Trail write their CSV with
 * the escape character Export to Excel reads it back with
 * (pg_csv_escape_char()): a Before, After or Details value is JSON, and a
 * quote inside it is stored as \" , which fputcsv() with a backslash escape
 * left undoubled, so the cell broke in Excel and in Export to Excel.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// A JSON value holding a quote is read back whole, and the cell after it too.
function test_csv_escape_char_keeps_json_with_quotes_whole()
{
	$json = '{"title":"The \"big\" sale","path":"C:\\\\temp"}';
	$handle = fopen('php://memory', 'w+b');
	fputcsv($handle, array('Before', 'After'), ',', '"', pg_csv_escape_char());
	fputcsv($handle, array($json, 'next'), ',', '"', pg_csv_escape_char());
	rewind($handle);

	$table = pg_list_excel_table($handle, array(), 'month_day');

	pg_assert_same(array(array($json, 'next')), $table['rows'], 'the JSON cell and the one after it');
}

// Both audit exports write with it.
function test_csv_audit_exports_write_with_the_reader_escape()
{
	$audit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/audit_view.php');
	$start = strpos($audit, 'function pg_audit_view_csv_write(');
	pg_assert_true($start !== false, 'pg_audit_view_csv_write() exists');
	$block = substr($audit, $start, strpos($audit, "\n}\n", $start) - $start);
	pg_assert_same(0, substr_count($block, "'\"', '\\\\')"), 'pg_audit_view_csv_write() has no backslash escape');
	pg_assert_same(2, substr_count($block, "'\"', pg_csv_escape_char())"), 'pg_audit_view_csv_write() heading and lines');

	$erp = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');
	$start = strpos($erp, 'function erp_audit_csv(');
	pg_assert_true($start !== false, 'erp_audit_csv() exists');
	$block = substr($erp, $start, strpos($erp, "\n}\n", $start) - $start);
	pg_assert_same(0, substr_count($block, "'\"', '\\\\')"), 'erp_audit_csv() has no backslash escape');
	pg_assert_same(2, substr_count($block, "'\"', pg_csv_escape_char())"), 'erp_audit_csv() heading and lines');
}
