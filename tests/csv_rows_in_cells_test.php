<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The products CSV file as spreadsheets save it again
 * (tests/fixtures/spreadsheet_saved/): each file is opened as an import opens
 * it and comes back with the export's rows, or is refused with the line.
 *
 * The libreoffice-* files and the workbook were saved by LibreOffice 24. The
 * excel-* and google-sheets files were written by hand, byte for byte as those
 * programs are known to save: windows line ends, quotes only where a cell
 * needs them, the list separator of the computer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

// The rows of a saved file as the import reads them, or the refusal.
function pg_test_saved_rows($name, &$read = null, $encoding = '')
{
	$path = is_file($name) ? $name : __DIR__ . '/fixtures/spreadsheet_saved/' . $name;
	$handle = pg_csv_open($path, $error, $encoding, $read);

	if (!$handle) {
		return $error;
	}

	$separator = pg_csv_read_separator($handle);
	$rows = array();

	while ($row = pg_products_import_read_row($handle, $separator)) {
		$rows[] = $row;
	}

	fclose($handle);

	return $rows;
}

function pg_test_saved_text($text, &$read = null)
{
	$path = tempnam(sys_get_temp_dir(), 'pgr');
	file_put_contents($path, $text);
	$rows = pg_test_saved_rows($path, $read);
	unlink($path);

	return $rows;
}

// The export's rows with the one price the person changed.
function pg_test_saved_expected()
{
	$rows = pg_test_saved_rows('export.csv');
	pg_assert_same('12.50', $rows[1][5], 'the exported price');
	$rows[1][5] = '15.75';

	return $rows;
}

function test_a_file_with_each_row_in_one_cell_comes_back_whole()
{
	foreach (array('excel-semicolon.csv' => '', 'excel-semicolon-windows-1254.csv' => 'windows-1254', 'excel-semicolon-unicode-text.txt' => '') as $name => $encoding) {
		pg_assert_same(pg_test_saved_expected(), pg_test_saved_rows($name, $read, $encoding), $name);
		pg_assert_same('', $read['error'], $name);
	}
}

function test_a_text_of_more_than_one_line_is_put_together_again()
{
	$rows = pg_test_saved_rows('excel-semicolon-lines.csv');

	pg_assert_same(3, count($rows));
	pg_assert_same(array('SILGI', '1', 'Silgi', "<p>a</p>\n\n<p class=\"x\">b</p>", '', '15.75', '1', '', '', '', '0'), $rows[1]);
	pg_assert_same('5.10', $rows[2][5]);
}

function test_a_row_that_may_have_changed_refuses_the_file_with_its_line()
{
	// The line may have ended with a semicolon: the sheet's empty cells hide it.
	pg_assert_same('rows', pg_test_saved_rows('excel-semicolon-lines-doubt.csv', $read));
	pg_assert_same(3, $read['line'], 'the line the product begins on');
	pg_assert_contains('.xlsx', pg_csv_open_message('rows', $read));
	pg_assert_contains('3', pg_csv_open_message('rows', $read));

	$head = "\"name,\"\"text\"\",\"\"price\"\"\"\r\n";

	foreach (array(
		'a comma in the first cell, whose quotes are gone' => "\"A,B,\"\"x\"\",\"\"1.00\"\"\"\r\n",
		'typed beside the row' => "\"A,\"\"x\"\",\"\"1.00\"\"\";15\r\n",
		'a line that began with a quote' => "\"A,\"\"x\"\r\n\"Hello\"\"\"\" he said\"\r\n\"b\"\",\"\"1.00\"\"\"\r\n",
		'a line that was a formula' => "\"A,\"\"x\"\r\n#AD?\r\n\"b\"\",\"\"1.00\"\"\"\r\n",
		'a line that was a number' => "\"A,\"\"x\"\r\n9,05E+11\r\n\"b\"\",\"\"1.00\"\"\"\r\n",
		'a quote lost after a semicolon' => "\"A,\"\"x&nbsp\";\"Hello\"\"\"\" he said\"\",\"\"1.00\"\"\"\r\n",
		'a text that never ends' => "\"A,\"\"x\"\r\n",
		'a cell too few' => "\"A,\"\"x\"\"\"\r\n",
	) as $why => $row) {
		pg_assert_same('rows', pg_test_saved_text($head . $row, $read), $why);
	}
}

function test_a_quote_the_sheet_took_is_put_back_only_inside_an_attribute()
{
	$head = "\"name,\"\"text\"\",\"\"price\"\"\"\r\n";

	foreach (array(
		'<p style="color:red;">a</p>' => array('<p style=""color:red', '>a</p>'),
		'<p style="color:red;" class="x">a</p>' => array('<p style=""color:red', ' class=""x"">a</p>'),
		'<p style="color:red; margin:0">a</p>' => array('<p style=""color:red', ' margin:0"">a</p>'),
		'<p style="a:b; c:d;">e</p>' => array('<p style=""a:b', ' c:d', '>e</p>'),
		'x&nbsp;<b class="y">z</b>' => array('x&nbsp', '<b class=""y"">z</b>'),
	) as $text => $pieces) {
		$line = 'A,"' . implode("\1", $pieces) . '","1.00"';
		$cells = array_map(function ($cell) {
			return '"' . str_replace('"', '""', $cell) . '"';
		}, explode("\1", $line));
		pg_assert_same(array('A', $text, '1.00'), pg_test_saved_text($head . implode(';', $cells) . "\r\n")[1], $text);
	}
}

function test_libreoffice_with_the_wrong_separator_is_refused_not_guessed()
{
	pg_assert_same('rows', pg_test_saved_rows('libreoffice-one-cell.csv', $read));
	pg_assert_same(1, $read['line']);
}

function test_a_workbook_saved_with_each_row_in_one_cell()
{
	$path = pg_products_import_to_csv(__DIR__ . '/fixtures/spreadsheet_saved/one-cell-workbook.xlsx', 'one-cell-workbook.xlsx', $error);
	pg_assert_same('', $error);
	pg_assert_same(pg_test_saved_expected(), pg_test_saved_rows($path));
	unlink($path);
}

function test_files_split_in_cells_are_read_as_they_were()
{
	foreach (array('excel-comma.csv', 'google-sheets.csv') as $name) {
		$rows = pg_test_saved_rows($name);
		pg_assert_same(array(4, 'KALEM-01', '15.75'), array(count($rows), $rows[1][0], $rows[1][5]), $name);
		pg_assert_same(11, count($rows[0]), $name);
	}
}

function test_other_files_keep_their_rows()
{
	foreach (array(
		'one quoted heading with commas' => array("\"Last, First\"\n\"Doe, Jane\"\n", array(array('Last, First'), array('Doe, Jane'))),
		'a quoted heading' => array("\"Size \"\"L\"\"\"\n\"a, \"\"b\"\"\"\n", array(array('Size "L"'), array('a, "b"'))),
		'a short row that holds a list' => array("a,b,c\n\"x, \"\"y\"\"\"\n", array(array('a', 'b', 'c'), array('x, "y"'))),
		'one column' => array("code\n1\n", array(array('code'), array('1'))),
		'semicolons' => array("a;b\n\"x\";\"y,\"\"z\"\"\"\n", array(array('a', 'b'), array('x', 'y,"z"'))),
		'a backslash' => array("\"a\",\"b\"\n\"x\\\",\"y\"\n", null),
	) as $why => $case) {
		$rows = pg_test_saved_text($case[0], $read);
		pg_assert_same('', $read['error'], $why);

		if ($case[1] !== null) {
			pg_assert_same($case[1], $rows, $why);
		}
	}
}

function test_headings_without_quotes_are_told_by_a_row_below()
{
	foreach (array('id,text', '"id,text"', 'id,text;', '"id,text";') as $header) {
		pg_assert_same(array(array('id', 'text'), array('1', 'a, b'), array('2', 'c')),
			pg_test_saved_text($header . "\r\n\"1,\"\"a, b\"\"\"\r\n\"2,c\"\r\n"), $header);
	}
}

function test_a_price_that_became_a_date_is_no_amount()
{
	foreach (array('Ara.50', '05.Eki', 'Dec-50', '5-Oct', 'Dez 50', '05. Okt', 'déc-50', 'Ağu.25', '10/05/2026', '2026-05-10') as $cell) {
		pg_assert_true(pg_sheet_date_cell($cell), $cell);
		pg_assert_same(null, pg_products_import_price_cents($cell), $cell);
	}

	foreach (array('', '12,50', '1.234,56', '1.234.567', '15,00 TL', '₺15,00', 'MAD 15', 'MAR-AB', 'KALEM-01', '10-12') as $cell) {
		pg_assert_false(pg_sheet_date_cell($cell), '"' . $cell . '" is none');
	}

	$turkish = pg_test_saved_rows('excel-text-to-columns.csv');
	pg_assert_same(array(1575, true), array(pg_products_import_price_cents($turkish[1][5]), pg_products_import_price_is_date($turkish[3], array(5))));
	$office = pg_test_saved_rows('libreoffice-turkish.csv');
	pg_assert_same(array(false, true), array(pg_products_import_price_is_date($office[1], array(5)), pg_products_import_price_is_date($office[3], array(5))));
}

function test_a_changed_barcode_or_code_keeps_the_stored_one()
{
	$stored = array('gtin' => '0012345678905', 'mpn' => '10-12');

	foreach (array('excel-comma.csv' => array('gtin'), 'excel-text-to-columns.csv' => array('gtin', 'mpn'), 'google-sheets.csv' => array('gtin'),
		'libreoffice-turkish.csv' => array('gtin', 'mpn'), 'libreoffice-english.csv' => array('gtin'), 'excel-semicolon.csv' => array()) as $name => $kept) {
		pg_assert_same($kept, pg_products_import_damaged_numbers(pg_test_saved_rows($name)[1], array('gtin' => 8, 'mpn' => 9), $stored), $name);
	}

	pg_assert_false(pg_sheet_damaged_date('10-13', '10-12'), 'another code');
	pg_assert_false(pg_sheet_damaged_date('3-Dec', 'AB-3'), 'a stored code no sheet takes for a date');
}

function test_a_description_broken_into_rows_is_found()
{
	$path = __DIR__ . '/fixtures/spreadsheet_saved/excel-text-to-columns-broken.csv';
	$broken = function ($path, $names) {
		$handle = pg_csv_open($path, $error);
		$separator = pg_csv_read_separator($handle);
		pg_products_import_read_row($handle, $separator);
		$at = ftell($handle);
		$row = pg_products_import_broken_row($handle, $separator, $names);
		pg_assert_same($at, ftell($handle), 'the handle stays');
		fclose($handle);

		return $row;
	};
	$names = array(0 => 'name', 5 => 'shippable', 6 => 'recurring', 9 => 'gift_card', 10 => 'minimum_quantity');

	pg_assert_same(5, $broken($path, $names));
	pg_assert_same(0, $broken($path, array(0 => 'name', 5 => 'price')), 'a file without the columns of the export');
	pg_assert_same(0, $broken(__DIR__ . '/fixtures/spreadsheet_saved/export.csv', $names), 'a code that ends with a quote');
}
