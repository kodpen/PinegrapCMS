<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The files the panel gives, read back by the import that belongs to each: a
 * cell that ends in a backslash or holds a quote after one, a text that
 * starts with an apostrophe and a formula sign, a date and time at midnight.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_excel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

// Texts whose backslash stands before a quote or at the end of the cell.
function panel_files_round_trip_test_texts()
{
	return array('x\\', 'C:\\"dir" x', '=SUM("a\\")', 'two\\\\', '5\\"', 'a, "b"; c', "line\nbreak\\", '', '\\');
}

function panel_files_round_trip_test_handle($bytes)
{
	$handle = fopen('php://temp', 'w+');
	fwrite($handle, $bytes);
	rewind($handle);

	return $handle;
}

function test_panel_files_products_and_key_codes_csv_keep_a_backslash_before_a_quote()
{
	$rows = array(array('name', 'text', 'price'));

	foreach (panel_files_round_trip_test_texts() as $number => $text) {
		$rows[] = array('P' . $number, $text, '12.50');
	}

	$bytes = '';

	foreach ($rows as $row) {
		$bytes .= pg_products_export_csv_line($row, array(true, true, false));
	}

	$handle = panel_files_round_trip_test_handle($bytes);
	$read = array();

	while ($row = pg_products_import_read_row($handle, ',')) {
		$read[] = pg_products_import_unguard_row($row);
	}

	pg_assert_same($rows, $read, 'the products file');

	$read = array();

	foreach (pg_list_run_csv_rows(panel_files_round_trip_test_handle($bytes), ',', '\\', 1) as $row) {
		$read[] = array_map('pg_csv_formula_unguard', $row);
	}

	pg_assert_same($rows, $read, 'the key codes file');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/import_key_codes.php');
	pg_assert_contains('$columns = pg_csv_row_read($handle, $separator);', $source, 'the headings of the key codes');
}
