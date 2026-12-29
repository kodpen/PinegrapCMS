<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a workflow table import reads from a file
 * (includes/workspace/wtable_import.php): a CSV saved as UTF-16, figures
 * too large for a number column, the tick words Turkish Excel writes,
 * amounts too large for a money column, and a download read back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/blocks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

function test_workspace_wtable_import_values_utf16()
{
	$text = "Ad\tŞehir\r\nAyşe\t\"İzmir, Konak\"\r\n";
	$path = tempnam(sys_get_temp_dir(), 'pg_test_');
	$expected = array(array('Ad', 'Şehir'), array('Ayşe', 'İzmir, Konak'));

	// Excel's "Unicode Text" and other exporters write UTF-16 with a BOM.
	file_put_contents($path, "\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'));
	pg_assert_same($expected, ws_wtable_import_file_table($path, 'list.csv', 10)['table'], 'UTF-16 little-endian is read as text');

	file_put_contents($path, "\xFE\xFF" . mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'));
	pg_assert_same($expected, ws_wtable_import_file_table($path, 'list.tsv', 10)['table'], 'UTF-16 big-endian is read as text');

	unlink($path);

	pg_assert_same("Ad\n", ws_wtable_import_utf16("\xFF\xFE" . mb_convert_encoding("Ad\n", 'UTF-16LE', 'UTF-8')));
	pg_assert_same(null, ws_wtable_import_utf16("\xEF\xBB\xBFAd\n"), 'UTF-8 is left to the reader');
	pg_assert_same(null, ws_wtable_import_utf16("Ad;Soyad\n"));
}

function test_workspace_wtable_import_values_large_figures()
{
	// Order, card and package numbers of 16 digits: a number column refuses
	// them (out_of_range) and a float would change their last digits.
	$guess = ws_wtable_import_guess(array('1234567890123456', '2234567890123456', '3'));
	pg_assert_same('text', $guess['type'], 'a figure past the number column\'s range keeps the column text');
	pg_assert_same('number', ws_wtable_import_guess(array('999999999999999', '3'))['type'], 'fifteen digits are still a number');
	pg_assert_same('number', ws_wtable_import_guess(array('1.234.567,89', '12'))['type']);
}

function test_workspace_wtable_import_values_turkish_ticks()
{
	// Turkish Excel writes TRUE and FALSE as DOĞRU and YANLIŞ in a CSV.
	pg_assert_same(true, ws_wtable_import_checkbox('DOĞRU'));
	pg_assert_same(false, ws_wtable_import_checkbox('YANLIŞ'));
	pg_assert_same(false, ws_wtable_import_checkbox('yanlış'));
	pg_assert_same('checkbox', ws_wtable_import_guess(array('DOĞRU', 'YANLIŞ', 'DOĞRU', 'YANLIŞ'))['type']);
	pg_assert_same(false, ws_wtable_import_cell(array('type' => 'checkbox', 'options' => array()), 'YANLIŞ'));
}

function test_workspace_wtable_import_values_money_range()
{
	$column = array('type' => 'money', 'options' => array('decimals' => 2));

	pg_assert_same(1234567, ws_wtable_import_cell($column, '12.345,67 TL'));

	// Past the store's range the amount goes as a float, which the cell
	// check refuses (out_of_range), never as an integer cut to garbage.
	$cell = ws_wtable_import_cell($column, '99999999999999999999 TL');
	pg_assert_true(is_float($cell), 'an amount past the range is no integer');
	pg_assert_same('out_of_range', ws_wtable_cell_check($column, $cell)['error'] ?? '', 'the store refuses it by its range');
}

// A table's download read back by the import: cells and headings that start
// like a formula go out behind an apostrophe in the CSV and come back as
// they are stored, so each finds its column, its key row and its value.
function test_workspace_wtable_import_values_download_round_trip()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_keys.php');

	$columns = array(
		1 => array('id' => 1, 'name' => '@Code', 'type' => 'text', 'options' => array('key' => true)),
		2 => array('id' => 2, 'name' => 'Phone', 'type' => 'text', 'options' => array()),
		3 => array('id' => 3, 'name' => '-Note', 'type' => 'text', 'options' => array()),
		4 => array('id' => 4, 'name' => '=Sum', 'type' => 'number', 'options' => array('decimals' => 1)),
		5 => array('id' => 5, 'name' => '+Tags', 'type' => 'list', 'options' => array('of' => 'text')),
		6 => array('id' => 6, 'name' => 'Who', 'type' => 'person', 'options' => array()),
	);
	$people = array(7 => array('name' => '@Ada'));
	$by_name = array(ws_fold('@Ada') => 7);
	$cells = array(
		array(1 => '-A1', 2 => '+90 532 123 45 67', 3 => '=1+1', 4 => -2.5, 5 => array('+90 1', '-x', 'y'), 6 => 7),
		array(1 => '=A2', 2 => '-', 3 => "@home\nsay \"hi\"", 4 => 3.0, 5 => array('=a, b', '@c'), 6 => 7),
		array(1 => 'A3', 2 => "'quoted'", 3 => "''+1", 4 => null, 5 => null, 6 => null),
	);
	$rows = array_map(function ($row) { return array('cells' => $row); }, $cells);
	$sheet = ws_wtable_export_sheet($columns, $rows, $people);
	$path = tempnam(sys_get_temp_dir(), 'pg_test_');
	$files = array('table.csv' => ws_wtable_export_csv($sheet));

	if (class_exists('ZipArchive')) {
		pg_assert_true(pg_xlsx_write_plain($sheet['headings'], $sheet['rows'], $path, 'Table'), 'the workbook is written');
		$files['table.xlsx'] = file_get_contents($path);
	}

	foreach ($files as $name => $bytes) {
		file_put_contents($path, $bytes);
		$table = ws_wtable_import_file_table($path, $name, 10)['table'];
		$match = ws_wtable_import_match(ws_wtable_import_names($table[0]), $columns);

		pg_assert_same(array('@Code', 'Phone', '-Note', '=Sum', '+Tags', 'Who'), $table[0], $name . ': the headings');
		pg_assert_same(array(), $match['unmatched'], $name . ': every heading finds its column');

		foreach ($cells as $i => $stored) {
			$checked = ws_wtable_row_cells_input($columns, ws_wtable_import_row_cells($table[$i + 1], $match['map'], $columns, $by_name));
			$read = $checked['ok'] ? $checked['cells'] : $checked['errors'];

			foreach ($stored as $id => $value) {
				// A workbook has no guard, so an apostrophe before a sign reads as one.
				$expected = (($value === "''+1") && ($name === 'table.xlsx')) ? "'+1" : $value;
				pg_assert_same($expected, $read[$id] ?? null, $name . ', row ' . ($i + 1) . ': ' . $columns[$id]['name']);
			}
		}

		// Every key of the table is held already: the rows change, none is added.
		$held = array();

		foreach ($cells as $stored) {
			$held[ws_wtable_key_value($columns[1], $stored[1])] = true;
		}

		$report = ws_wtable_import_rows_check($columns, $match['map'], array_slice($table, 1), 10, $by_name, array('column' => $columns[1], 'values' => $held));
		pg_assert_same(array(0, 3, 0), array($report['rows'], $report['updated'], $report['refused_count']), $name . ': each row is found by its key');
	}

	// One apostrophe typed before a formula sign reads as the guard, as in
	// the other importers; before any other text it stays.
	file_put_contents($path, "Name,Note\n'+1,'tis\n");
	pg_assert_same(array('+1', "'tis"), ws_wtable_import_file_table($path, 'list.csv', 10)['table'][1]);

	unlink($path);
}

// A tick column downloaded from a panel in any offered language comes back
// ticked and unticked as it was, whatever the panel speaks at the import.
function test_workspace_wtable_import_values_ticks_of_every_language()
{
	$column = array('id' => 1, 'name' => 'Done', 'type' => 'checkbox', 'options' => array());

	foreach (array_keys(pg_software_languages()) as $code) {
		$yes = lang(array('string' => 'Yes', 'language' => $code));
		$no = lang(array('string' => 'No', 'language' => $code));

		pg_assert_same(true, ws_wtable_import_cell($column, $yes), $code . ': ' . $yes);
		pg_assert_same(false, ws_wtable_import_cell($column, $no), $code . ': ' . $no);
		pg_assert_same('checkbox', ws_wtable_import_guess(array($yes, $no, $yes, $no))['type'], $code . ': a new table gets a tick column');
	}
}

// A money column downloads as "Price (EUR)": the heading finds the column
// again, never one in another currency.
function test_workspace_wtable_import_values_money_heading()
{
	$known = array('EUR', 'USD');
	$money = function ($name, $currency) {
		return array('name' => $name, 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => $currency));
	};
	$columns = array(3 => $money('Price', 'EUR'), 4 => $money('Fee', ''), 5 => array('name' => 'Weight', 'type' => 'number', 'options' => array()));

	$match = ws_wtable_import_match(array('price (eur)', 'Fee', 'Weight (USD)'), $columns, $known);
	pg_assert_same(array(0 => 3, 1 => 4), $match['map'], 'found by the name before the currency');
	pg_assert_same(array(), $match['reasons'], 'a number column has no currency to differ');

	$match = ws_wtable_import_match(array('Price (USD)', 'Fee (EUR)', 'Price (NET)'), $columns, $known);
	pg_assert_same(array(), $match['map'], 'dollars never fall into a euro column');
	pg_assert_same(array('Price (USD)', 'Fee (EUR)', 'Price (NET)'), $match['unmatched']);
	pg_assert_same(array(
		0 => array('column' => 'Price', 'currency' => 'USD', 'column_currency' => 'EUR'),
		1 => array('column' => 'Fee', 'currency' => 'EUR', 'column_currency' => ''),
	), $match['reasons'], 'the reason is told for a currency, not for any three letters');
	pg_assert_true(strpos(ws_wtable_import_reason_text($match['reasons'][0]), 'USD') !== false);

	$named = array(6 => $money('Price', 'EUR'), 7 => array('name' => 'Price (EUR)', 'type' => 'text', 'options' => array()));
	pg_assert_same(array(0 => 7), ws_wtable_import_match(array('Price (EUR)'), $named, $known)['map'], 'a column really called so wins');
	$headings = ws_wtable_export_sheet($named, array())['headings'];
	pg_assert_same(array('Price', 'Price (EUR)'), $headings, 'the download keeps the two apart');
	pg_assert_same(array(0 => 6, 1 => 7), ws_wtable_import_match($headings, $named, $known)['map']);

	$two = array(8 => $money('Price', 'USD'), 9 => $money('Price', 'EUR'));
	pg_assert_same(array(0 => 9, 1 => 8), ws_wtable_import_match(array('Price (EUR)', 'Price (USD)'), $two, $known)['map'], 'one name in two currencies');
}

function test_workspace_wtable_import_values_money_heading_new_table()
{
	$known = array('EUR', 'USD');
	$plan = function ($names, $rows, $types = array()) use ($known) {
		return ws_wtable_import_plan($names, $rows, $types, $known);
	};

	pg_assert_same(array(array('index' => 0, 'name' => 'Price', 'type' => 'money', 'currency' => 'EUR')), $plan(array('Price (EUR)'), array(array('12.5'), array('8'))));
	pg_assert_same('Price (NET)', $plan(array('Price (NET)'), array(array('12.5')))[0]['name'], 'no currency');
	pg_assert_same('number', $plan(array('Price (NET)'), array(array('12.5')))[0]['type']);
	pg_assert_same(array('Price (EUR)', 'text'), array_values(array_intersect_key($plan(array('Price (EUR)'), array(array('n/a')))[0], array('name' => 1, 'type' => 1))), 'no amounts');
	pg_assert_same('Price (EUR)', $plan(array('Price (EUR)'), array(array('12.5')), array('Price (EUR)' => 'number'))[0]['name'], 'as a number the name keeps the currency');
	pg_assert_same('Price (EUR)', $plan(array('Price (EUR)'), array(array('$12.5')))[0]['name'], 'amounts in another currency');
	pg_assert_same(array('Price (EUR)', 'Price (USD)'), array_column($plan(array('Price (EUR)', 'Price (USD)'), array(array('1', '2'))), 'name'), 'two currencies keep their names');
	pg_assert_same(array('decimals' => 2, 'currency' => 'EUR'), ws_wtable_import_options('money', array('12.5', '8'), 'EUR'));
	pg_assert_same(array('decimals' => 3, 'currency' => 'USD'), ws_wtable_import_options('money', array('$1.2340', '8'), 'EUR'), 'the amounts\' own currency, three decimals kept');
}

// One column of each type out and back, where the decimal mark is a dot and
// where it is a comma: 1.234 came back as 1234 on a comma site, and a date
// before 1900 as another day from the workbook.
function test_workspace_wtable_import_values_every_type_round_trip()
{
	$columns = array(
		1 => array('name' => 'Name', 'type' => 'text', 'options' => array()),
		2 => array('name' => 'Qty', 'type' => 'number', 'options' => array('decimals' => 3)),
		3 => array('name' => 'Price', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'EUR')),
		4 => array('name' => 'Fuel', 'type' => 'money', 'options' => array('decimals' => 3, 'currency' => 'USD')),
		5 => array('name' => 'Due', 'type' => 'date', 'options' => array('time' => false)),
		6 => array('name' => 'At', 'type' => 'date', 'options' => array('time' => true)),
		7 => array('name' => 'Done', 'type' => 'checkbox', 'options' => array()),
		8 => array('name' => 'State', 'type' => 'status', 'options' => array('choices' => array(array('key' => 's1', 'label' => 'Open', 'color' => ''), array('key' => 's2', 'label' => 'Shut', 'color' => '')))),
		9 => array('name' => 'Who', 'type' => 'person', 'options' => array()),
		10 => array('name' => 'Record', 'type' => 'link', 'options' => array()),
		11 => array('name' => 'Sizes', 'type' => 'list', 'options' => array('of' => 'number')),
		12 => array('name' => 'Large', 'type' => 'number', 'options' => array('decimals' => 2)),
		13 => array('name' => 'Sum', 'type' => 'formula', 'options' => array()),
	);
	$cells = array(
		array(1 => 'C:\\dir\\', 2 => 1.234, 3 => 125050, 4 => 1234, 5 => '1890-05-06', 6 => '2026-10-29 09:07', 7 => true, 8 => 's1', 9 => 7, 10 => array('kind' => 'product', 'id' => 5), 11 => array(1.234, 2), 12 => 123456789012.34, 13 => 1.125),
		array(1 => "line\nline 2", 2 => -12.345, 3 => -5, 4 => -1005, 5 => '1900-02-28', 6 => '2026-10-29 00:00', 7 => false, 8 => 's2', 9 => 7, 10 => array('kind' => 'form', 'id' => 8), 11 => array(2.5), 12 => 0.07, 13 => 2.5),
		array(1 => '0532', 2 => 0.001, 3 => 99999999999999, 4 => 1234567, 5 => '2026-02-28', 6 => '1899-01-01 10:00', 7 => false, 8 => null, 9 => null, 10 => null, 11 => array(1234.567), 12 => 1000000.5, 13 => 3),
	);
	$options = array('Qty' => array('decimals' => 3), 'Price' => array('decimals' => 2, 'currency' => 'EUR'), 'Fuel' => array('decimals' => 3, 'currency' => 'USD'), 'Large' => array('decimals' => 2), 'Sum' => array('decimals' => 3));
	$types = array('Name' => 'text', 'Qty' => 'number', 'Price' => 'money', 'Fuel' => 'money', 'Due' => 'date', 'At' => 'date', 'Done' => 'checkbox', 'State' => 'text', 'Who' => 'text', 'Record' => 'text', 'Sizes' => 'text', 'Large' => 'number', 'Sum' => 'number');
	$path = tempnam(sys_get_temp_dir(), 'pg_test_');
	$comma_before = ws_calc_decimal_comma();

	foreach (array('dot' => false, 'comma' => true) as $mark => $comma) {
		ws_calc_decimal_comma($comma);
		$sheet = ws_wtable_export_sheet($columns, array_map(function ($row) { return array('cells' => $row); }, $cells), array(7 => array('name' => 'Ada')));
		$files = array('table.csv' => ws_wtable_export_csv($sheet));

		if (class_exists('ZipArchive')) {
			pg_xlsx_write_plain($sheet['headings'], $sheet['rows'], $path, 'Table');
			$files['table.xlsx'] = file_get_contents($path);
		}

		foreach ($files as $file => $bytes) {
			$at = $file . ', decimal ' . $mark . ': ';
			file_put_contents($path, $bytes);
			$table = ws_wtable_import_file_table($path, $file, 10)['table'];
			$names = ws_wtable_import_names(array_shift($table));
			$match = ws_wtable_import_match($names, $columns, array('EUR', 'USD'));
			pg_assert_same(array('Sum'), $match['unmatched'], $at . 'only the formula is left out');

			foreach ($cells as $i => $stored) {
				$checked = ws_wtable_row_cells_input($columns, ws_wtable_import_row_cells($table[$i], $match['map'], $columns, array('ada' => 7)));

				foreach (array_diff_key($stored, array(13 => 1)) as $id => $value) {
					pg_assert_same($value, $checked['cells'][$id] ?? null, $at . $columns[$id]['name'] . ' of row ' . ($i + 1) . ' ' . json_encode($checked['errors'] ?? array()));
				}
			}

			foreach (ws_wtable_import_plan($names, $table, array(), array('EUR', 'USD')) as $column) {
				if (isset($types[$column['name']])) {
					pg_assert_same($types[$column['name']], $column['type'], $at . 'a new column ' . $column['name']);
				}

				if (isset($options[$column['name']])) {
					pg_assert_same($options[$column['name']], ws_wtable_import_options($column['type'], array_column($table, $column['index']), $column['currency'] ?? ''), $at . 'the options of ' . $column['name']);
				}
			}
		}
	}

	ws_calc_decimal_comma($comma_before);
	unlink($path);
}

// A laboratory's limits below 0,0001: Excel saves 0,00004 to a CSV as 4E-05,
// and to a workbook as 4.0000000000000003E-5. Both were refused, or made the
// whole column text.
function test_workspace_wtable_import_values_small_figures()
{
	$own = ws_calc_decimal_comma();

	foreach (array(true, false) as $comma) {
		ws_calc_decimal_comma($comma);
		$mark = $comma ? ',' : '.';

		pg_assert_same('0.00004', ws_wtable_import_number('4E-05'), 'a small figure');
		pg_assert_same('0.0000412', ws_wtable_import_number('4' . $mark . '12E-05'), 'with decimals');
		pg_assert_same('-0.0015', ws_wtable_import_number('-1' . $mark . '5E-03'), 'below nought');
		pg_assert_same(null, ws_wtable_import_number('12E-05'), 'a code is no figure');
		pg_assert_same(null, ws_wtable_import_number('4E+05'), 'a shortened long number is no figure');

		$guess = ws_wtable_import_guess(array('4E-05', '0' . $mark . '01'));
		pg_assert_same('number', $guess['type'], 'the column stays a number');
		pg_assert_same(5, $guess['options']['decimals'], 'with its decimals');
	}

	ws_calc_decimal_comma($own);
}
