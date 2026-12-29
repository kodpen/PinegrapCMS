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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_redirects.php');

foreach (array('PG_MCP_ENTRY', 'PG_API_PANEL', 'PG_ERP_ENTRY') as $panel_files_gate) {
	defined($panel_files_gate) || define($panel_files_gate, true);
}

foreach (array('workspace/refs', 'workspace/commands', 'workspace/wtables', 'workspace/wtable_screen', 'workspace/render', 'workspace/blocks', 'workspace/calc', 'workspace/wtable_import', 'erp/import', 'erp/export') as $panel_files_module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/' . $panel_files_module . '.php');
}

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

// The export writes a backslash as a spreadsheet does, so the file reads
// right in Excel and LibreOffice, in Export to Excel and in its own import.
function test_panel_files_export_line_reads_right_in_a_spreadsheet_and_in_its_import()
{
	$texts = panel_files_round_trip_test_texts();
	$bytes = pg_csv_export_line($texts, array_keys($texts)) . pg_csv_export_line(array_reverse($texts), array_keys($texts));

	foreach (array('a spreadsheet', 'the import') as $reader) {
		$handle = panel_files_round_trip_test_handle($bytes);

		foreach (array($texts, array_reverse($texts)) as $row) {
			$read = ($reader === 'the import') ? pg_csv_row_read($handle, ',', count($row)) : fgetcsv($handle, 0, ',', '"', "\0");
			pg_assert_same($row, array_map('pg_csv_formula_unguard', $read), $reader);
		}
	}

	$translations = pg_tr_csv_build(array(array('hash' => 'h', 'format' => 'text', 'status' => 'reviewed', 'source_text' => 'C:\\', 'text' => 'say \\"x"')), 'tr');
	$handle = panel_files_round_trip_test_handle(substr($translations, 3));
	fgetcsv($handle, 0, ';', '"', "\0");
	$read = fgetcsv($handle, 0, ';', '"', "\0");
	pg_assert_same(array('C:\\', 'say \\"x"'), array($read[3], $read[4]), 'the translations file');
}

function test_panel_files_importers_read_a_backslash_written_either_way()
{
	foreach (array('import_email_campaign_profiles.php' => 2, 'includes/workspace/wtable_import.php' => 1, 'includes/translate/jobs.php' => 2) as $file => $count) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, substr_count($source, 'pg_csv_row_read($handle, '), $file);
		pg_assert_same(0, substr_count($source, 'fgetcsv($handle'), $file . ' has no reader of one way alone');
	}
}

// A cell of the file's last row closing on a backslash is a quote open to the
// file's end for the backslash escape, which PHP before 7.4 answers false to.
function test_panel_files_a_backslash_in_the_last_row_loses_no_row()
{
	foreach (array('', "\n") as $end) {
		$handle = panel_files_round_trip_test_handle('/a,"C:\\",1' . "\n" . '/b,"D:\\",2' . $end);

		pg_assert_same(array('/a', 'C:\\', '1'), pg_csv_row_read($handle, ',', 3), 'the first row');
		pg_assert_same(array('/b', 'D:\\', '2'), pg_csv_row_read($handle, ',', 3), 'the last row');
	}
}

// A workbook's text loses the CSV's guard, but a text that itself starts with
// an apostrophe and a sign keeps one: the import takes one off.
function test_panel_files_workbook_keeps_a_text_that_starts_with_an_apostrophe_and_a_sign()
{
	foreach (array("'=quoted", "''-5", '=SUM(A1)', '+90 532', "'plain", '-') as $text) {
		$cell = pg_list_excel_cell(pg_csv_formula_guard($text), 'text', ',', 'day_month');
		pg_assert_same($text, pg_csv_formula_unguard($cell), $text);
	}

	$path = tempnam(sys_get_temp_dir(), 'pgpf');
	pg_products_export_sheet(array('headings' => array('name', 'details'), 'rows' => array(array("'=quoted", '=SUM(A1)')), 'count' => 1), $path);
	$sheet = (string) file_get_contents($path);
	unlink($path);
	pg_assert_contains(">''=quoted</t>", $sheet, 'the products workbook');
	pg_assert_contains('>=SUM(A1)</t>', $sheet, 'and a formula as typed');

	pg_assert_same('=SUM(A1)', pg_list_excel_cell("'=SUM(A1)", 'text', ',', 'day_month'), 'a formula is shown as typed');
}

// A workbook writes a date and time at midnight as the day alone.
function test_panel_files_a_date_and_time_at_midnight_comes_back()
{
	pg_assert_same('2044-12-31 00:00', pg_submitted_form_import_value('2044-12-31', 'date and time'));
	pg_assert_same(null, pg_submitted_form_import_value('31.12.2044', 'date and time'), 'a day typed by hand still needs its time');
}

function test_panel_files_data_table_workbook_keeps_an_apostrophe_before_a_sign()
{
	$columns = array(
		1 => array('name' => "'=Name", 'type' => 'text', 'options' => array()),
		2 => array('name' => 'Note', 'type' => 'text', 'options' => array()),
		3 => array('name' => 'Quantity', 'type' => 'number', 'options' => array('decimals' => 0)),
	);
	$rows = array(array('cells' => array(1 => "'-5", 2 => '=SUM(A1)', 3 => -7)), array('cells' => array(1 => "'plain", 2 => '+90 532', 3 => 0)));
	$sheet = ws_wtable_export_workbook_sheet(ws_wtable_export_sheet($columns, $rows, array()));
	$path = tempnam(sys_get_temp_dir(), 'pgpf');
	pg_xlsx_write_plain($sheet['headings'], $sheet['rows'], $path, 'Table');
	$read = ws_wtable_import_file_table($path, 'table.xlsx', 100);
	unlink($path);

	$table = $read['table'];
	$match = ws_wtable_import_match(ws_wtable_import_names(array_shift($table)), $columns);
	pg_assert_same(array(), $match['unmatched'], 'every heading finds its column');

	foreach ($rows as $index => $row) {
		$cells = ws_wtable_row_cells_input($columns, ws_wtable_import_row_cells($table[$index], $match['map'], $columns, array()));
		pg_assert_same($row['cells'], $cells['cells']);
	}
}

function test_panel_files_erp_accounts_csv_keeps_a_backslash_before_a_quote()
{
	$rows = array();

	foreach (panel_files_round_trip_test_texts() as $text) {
		$rows[] = array('Example', $text, 'Customer');
	}

	$path = tempnam(sys_get_temp_dir(), 'pgpf');
	$handle = fopen($path, 'w');

	foreach (array_merge(array(array('Name', 'Notes', 'Type')), $rows) as $row) {
		erp_export_csv_put($handle, $row, ';');
	}

	fclose($handle);
	$bytes = (string) file_get_contents($path);
	$read = erp_import_read($path, ';');
	pg_assert_contains('C:\\""dir"" x', $bytes, 'the quotes are doubled, as a spreadsheet reads them');

	foreach ($rows as $index => $row) {
		pg_assert_same($row, $read['rows'][$index]['cells']);
	}

	// A file an earlier version wrote.
	$handle = fopen($path, 'w');
	fputcsv($handle, array('Name', 'Notes', 'Type'), ';', '"', '\\');
	fputcsv($handle, array('Example', 'C:\\"dir" x', 'Customer'), ';', '"', '\\');
	fclose($handle);
	$read = erp_import_read($path, ';');
	unlink($path);
	pg_assert_same(array('Example', 'C:\\"dir" x', 'Customer'), $read['rows'][0]['cells']);
}

function test_panel_files_short_links_csv_keeps_a_backslash_before_a_quote()
{
	$links = array();

	foreach (array('https://example.com/?q=C:\\"dir" x', 'https://example.com/?q=a\\', 'https://example.com/?q=a,b"c') as $index => $url) {
		$links[] = array('name' => 'link-' . $index, 'destination_type' => 'url', 'url' => $url, 'redirect_code' => 302, 'link_mode' => 'permanent', 'expires_at' => 0);
	}

	$rows = pg_short_link_csv_rows(pg_short_link_csv($links));

	foreach ($links as $index => $link) {
		pg_assert_same($link['url'], $rows[$index]['to']);
		pg_assert_same('302', $rows[$index]['code']);
	}
}
