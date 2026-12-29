<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the workflow table's Excel download: what each kind of cell
 * becomes (ws_wtable_export_cell()), the heading and the rows
 * (ws_wtable_export_sheet()), the file name, and the shared workbook
 * writer's dates, cells and file (includes/fn/xlsx_write.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');

function test_wtable_export_cells_keep_numbers_as_numbers()
{
	$money = array('type' => 'money', 'options' => array('currency' => 'TRY', 'decimals' => 2));

	pg_assert_same(1250.5, ws_wtable_export_cell($money, 125050), 'money as its figure');
	pg_assert_same(-0.07, ws_wtable_export_cell($money, -7), 'small negative money');
	pg_assert_same(300, ws_wtable_export_cell(array('type' => 'money', 'options' => array('decimals' => 0)), 300), 'money without decimals');
	pg_assert_same(12, ws_wtable_export_cell(array('type' => 'number'), 12), 'a whole number');
	pg_assert_same(2.5, ws_wtable_export_cell(array('type' => 'number'), '2.5'), 'a figure kept as text');
	pg_assert_same('abc', ws_wtable_export_cell(array('type' => 'number'), 'abc'), 'text the store did not check');
	pg_assert_same(0.1, ws_wtable_export_cell(array('type' => 'formula'), 0.1), 'a formula result');
	pg_assert_same('#DIV0', ws_wtable_export_cell(array('type' => 'formula'), null, array(), 'div0'), 'a failed formula');
	pg_assert_same('', ws_wtable_export_cell(array('type' => 'number'), null), 'an empty cell');
}

function test_wtable_export_cells_word_the_rest()
{
	$status = array('type' => 'status', 'options' => array('choices' => array(array('key' => 'a1', 'label' => 'Open'))));
	$people = array(7 => array('name' => 'Ayşe Kaya'));

	pg_assert_same(array('date' => '2026-11-09'), ws_wtable_export_cell(array('type' => 'date'), '2026-11-09'), 'a date');
	pg_assert_same(array('date' => '2026-11-09 14:30'), ws_wtable_export_cell(array('type' => 'date'), '2026-11-09 14:30'), 'a date and time');
	pg_assert_same('soon', ws_wtable_export_cell(array('type' => 'date'), 'soon'), 'a date that is no date');
	pg_assert_same('Ayşe Kaya', ws_wtable_export_cell(array('type' => 'person'), 7, $people), 'a person by name');
	pg_assert_same('Open', ws_wtable_export_cell($status, 'a1'), 'a status by its label');
	pg_assert_same(lang('Yes'), ws_wtable_export_cell(array('type' => 'checkbox'), true), 'a ticked box');
	pg_assert_same(lang('No'), ws_wtable_export_cell(array('type' => 'checkbox'), null), 'an empty box');
	pg_assert_same('order #12', ws_wtable_export_cell(array('type' => 'link'), array('kind' => 'order', 'id' => 12)), 'a record link as the screen shows it');
	pg_assert_same("two\nlines", ws_wtable_export_cell(array('type' => 'text'), "two\nlines"), 'text as it is');
}

// A list cell reads in the file as on the screen, its items joined with a
// comma and a space; the import splits it back into the same items, and
// still reads the one-item-a-line cells of older downloads.
function test_wtable_export_list_cell_joins_as_the_screen_and_reads_back()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

	$texts = array('type' => 'list', 'options' => array('of' => 'text'));
	$numbers = array('type' => 'list', 'options' => array('of' => 'number'));

	pg_assert_same('Ceket, Pantolon', ws_wtable_export_cell($texts, array('Ceket', 'Pantolon')), 'choices joined as the screen shows them');
	pg_assert_same(ws_wtable_screen_cell_text($texts, array('Ceket', 'Pantolon')), ws_wtable_export_cell($texts, array('Ceket', 'Pantolon')));
	pg_assert_same('Ceket', ws_wtable_export_cell($texts, array('Ceket')), 'one item');
	pg_assert_same("Paris, France\nRome", ws_wtable_export_cell($texts, array('Paris, France', 'Rome')), 'an item holding a comma and a space keeps one a line');

	foreach (array(array('Ceket', 'Pantolon'), array('Paris, France', 'Rome'), array('a,b', 'c'), array('x')) as $items) {
		pg_assert_same($items, ws_wtable_import_cell($texts, (string) ws_wtable_export_cell($texts, $items)), 'round trip of ' . implode('|', $items));
	}

	pg_assert_same(array('1234.5', '2'), ws_wtable_import_cell($numbers, '1.234,5, 2'), 'a decimal comma stays in its number');
	pg_assert_same(array('Ceket', 'Pantolon'), ws_wtable_import_cell($texts, "Ceket\nPantolon"), 'a file written the old way');
	pg_assert_same(array('Ceket', 'Pantolon'), ws_wtable_import_list_items('Ceket,  Pantolon , '), 'spaces and an empty item dropped');
}

function test_wtable_export_sheet_heads_and_orders_the_rows()
{
	$columns = array(
		3 => array('name' => 'Item', 'type' => 'text', 'options' => array()),
		5 => array('name' => 'Price', 'type' => 'money', 'options' => array('currency' => 'EUR', 'decimals' => 2)),
		9 => array('name' => 'Total', 'type' => 'formula', 'options' => array()),
	);
	$rows = array(
		array('cells' => array(3 => 'Pen', 5 => 150, 9 => 3.0), 'formula_errors' => array()),
		array('cells' => array(5 => 200), 'formula_errors' => array(9 => 'ref')),
	);

	pg_assert_same(array(
		'headings' => array('Item', 'Price (EUR)', 'Total'),
		'rows' => array(array('Pen', 1.5, 3.0), array('', 2.0, '#REF')),
	), ws_wtable_export_sheet($columns, $rows));
}

// A lookup of a checkbox says Yes or No of the linked row; a row that links
// to none, or to one that is gone, has nothing to say.
function test_wtable_export_lookup_checkbox_without_a_linked_row_is_empty()
{
	$columns = array(
		'1' => array('id' => 1, 'name' => 'Customer', 'type' => 'row', 'options' => array('table' => 9)),
		'2' => array('id' => 2, 'name' => 'VIP', 'type' => 'lookup', 'options' => array('link' => 1, 'column' => 5)),
		'3' => array('id' => 3, 'name' => 'Paid', 'type' => 'checkbox', 'options' => array()),
	);
	$people = ws_wtable_people_with_lookups(
		ws_wtable_people_with_links(array(), array(40 => 'Ada', 41 => '')),
		array('2' => array('id' => 5, 'name' => 'VIP', 'type' => 'checkbox', 'options' => array()))
	);
	$sheet = ws_wtable_export_sheet($columns, array(
		array('cells' => array('1' => 40, '2' => true)),
		array('cells' => array('1' => 41)),
		array('cells' => array()),
		array('cells' => array('1' => 42)),
	), $people);

	pg_assert_same(array(lang('Yes'), lang('No'), '', ''), array_column($sheet['rows'], 1), 'ticked, unticked, no link, the linked row gone');
	pg_assert_same(array(lang('No'), lang('No'), lang('No'), lang('No')), array_column($sheet['rows'], 2), 'a box of the table itself is always yes or no');
}

// Money shown from another table is a bare figure in its cell as well, so
// its heading names the currency too, unless another column is called that.
function test_wtable_export_joined_money_names_its_currency()
{
	$columns = array(
		'1' => array('id' => 1, 'name' => 'Customer', 'type' => 'row', 'options' => array('table' => 9)),
		'2' => array('id' => 2, 'name' => 'Credit', 'type' => 'lookup', 'options' => array('link' => 1, 'column' => 5)),
		'3' => array('id' => 3, 'name' => 'Orders', 'type' => 'rollup', 'options' => array('op' => 'count')),
		'4' => array('id' => 4, 'name' => 'Unread', 'type' => 'lookup', 'options' => array('link' => 1, 'column' => 6)),
		'5' => array('id' => 5, 'name' => 'Spent', 'type' => 'rollup', 'options' => array('op' => 'sum')),
		'6' => array('id' => 6, 'name' => 'Limit', 'type' => 'lookup', 'options' => array('link' => 1, 'column' => 7)),
		'7' => array('id' => 7, 'name' => 'limit (eur)', 'type' => 'text', 'options' => array()),
	);
	$euro = array('type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'EUR'));
	$people = ws_wtable_people_with_lookups(ws_wtable_people_with_links(array(), array(40 => 'Ada')), array(
		'2' => $euro,
		'3' => array('type' => 'number', 'options' => array()),
		'5' => array('type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'USD')),
		'6' => $euro,
	));
	$sheet = ws_wtable_export_sheet($columns, array(array('cells' => array('1' => 40, '2' => 1250, '3' => 2, '5' => 300))), $people);

	pg_assert_same(array('Customer', 'Credit (EUR)', 'Orders', 'Unread', 'Spent (USD)', 'Limit', 'limit (eur)'), $sheet['headings']);
	pg_assert_same(array('Ada', 12.5, 2, '', 3.0, '', ''), $sheet['rows'][0]);
}

function test_wtable_export_file_name_is_ascii()
{
	pg_assert_same('Musteri_listesi_2026.xlsx', ws_wtable_export_file_name('Müşteri listesi / 2026', 4));
	pg_assert_same('DDD.xlsx', ws_wtable_export_file_name('ДДД', 4));
	pg_assert_same('table-4.xlsx', ws_wtable_export_file_name('表', 4), 'nothing of the name is left');
	pg_assert_same('Orders.csv', ws_wtable_export_file_name('Orders', 4, 'csv'), 'a CSV file');
	pg_assert_same('Orders.xlsx', ws_wtable_export_file_name('Orders', 4, 'pdf'), 'an unknown format falls back to Excel');
}

// The CSV: a byte order mark for Excel, the heading line, every cell quoted;
// numbers as figures with a dot, a date as ISO, text behind the formula guard
// (numbers and dates never), a line break kept inside its cell.
function test_wtable_export_csv_lines()
{
	$sheet = array(
		'headings' => array('Item', 'Price (EUR)', '=Due'),
		'rows' => array(
			array('Pen', 1.5, array('date' => '2026-11-09')),
			array("=1+1\nsay \"hi\"", -2, array('date' => '2026-11-09 14:30')),
			array('', 0, ''),
		),
	);

	pg_assert_same("\xEF\xBB\xBF" . '"Item","Price (EUR)","\'=Due"' . "\n"
		. '"Pen","1.5","2026-11-09"' . "\n"
		. '"\'=1+1' . "\n" . 'say ""hi""","-2","2026-11-09 14:30"' . "\n"
		. '"","0",""' . "\n", ws_wtable_export_csv($sheet));
}

// The Download entries of the table's "⋯": Excel and CSV, and both again with
// the screen's query while a filter is on.
function test_wtable_export_menu()
{
	$plain = ws_wtable_export_menu('workspace_wtables.php?id=4', '');

	pg_assert_same(lang('Download'), $plain[0]['header'] ?? null, 'the entries stand under Download');
	pg_assert_same(array('workspace_wtables.php?id=4&download=xlsx', 'workspace_wtables.php?id=4&download=csv'), array_column(array_slice($plain, 1), 'href'));
	pg_assert_same(array(lang('Excel'), lang('CSV')), array_column(array_slice($plain, 1), 'label'));
	pg_assert_true(!empty($plain[1]['download']) && !empty($plain[2]['download']), 'each a download');

	$filtered = ws_wtable_export_menu('workspace_wtables.php?id=4', '&q%5B0%5D%5Bc%5D=3&sort=3');

	pg_assert_same(5, count($filtered));
	pg_assert_same('workspace_wtables.php?id=4&download=xlsx&q%5B0%5D%5Bc%5D=3&sort=3', $filtered[3]['href']);
	pg_assert_same('workspace_wtables.php?id=4&download=csv&q%5B0%5D%5Bc%5D=3&sort=3', $filtered[4]['href']);
	pg_assert_same(lang('Filtered Excel'), $filtered[3]['label']);
	pg_assert_same(lang('Filtered CSV'), $filtered[4]['label']);
}

function test_xlsx_date_serials()
{
	pg_assert_same(1, pg_xlsx_date_serial('1900-01-01'));
	pg_assert_same(46335, pg_xlsx_date_serial('2026-11-09'));
	pg_assert_same(46335.5, pg_xlsx_date_serial('2026-11-09 12:00'));
	pg_assert_same(null, pg_xlsx_date_serial('2026-02-30'));
	pg_assert_same(null, pg_xlsx_date_serial('tomorrow'));
}

function test_xlsx_sheet_rows_type_the_cells()
{
	pg_assert_same(
		'<row r="2"><c r="A2"><v>3</v></c><c r="B2" t="inlineStr"><is><t xml:space="preserve">a &amp; b</t></is></c><c r="D2" s="2"><v>46335</v></c><c r="E2" s="3"><v>46335.25</v></c><c r="F2" t="inlineStr"><is><t xml:space="preserve">soon</t></is></c></row>',
		pg_xlsx_sheet_rows(array(array(3, 'a & b', '', array('date' => '2026-11-09'), array('date' => '2026-11-09 06:00'), array('date' => 'soon'))), 2));
	pg_assert_same('AA', pg_xlsx_column_letter(26));
	pg_assert_same('Sheet1', pg_xlsx_sheet_title(' / '));
}

function test_xlsx_write_plain_makes_a_workbook()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$path = tempnam(sys_get_temp_dir(), 'pgxlsx');
	pg_assert_true(pg_xlsx_write_plain(array('Name', 'When'), array(array('Pen', array('date' => '2026-11-09'))), $path, 'Stock: [main]'), 'written');

	$zip = new ZipArchive();
	pg_assert_true($zip->open($path) === true, 'a zip');
	pg_assert_true(strpos((string) $zip->getFromName('xl/workbook.xml'), 'name="Stock   main"') !== false, 'the sheet name has no forbidden letter');
	pg_assert_true(strpos((string) $zip->getFromName('xl/worksheets/sheet1.xml'), '<c r="A1" s="1" t="inlineStr">') !== false, 'a bold heading');
	pg_assert_true(strpos((string) $zip->getFromName('xl/styles.xml'), 'numFmtId="14"') !== false, 'a date format');
	$zip->close();
	@unlink($path);
}
