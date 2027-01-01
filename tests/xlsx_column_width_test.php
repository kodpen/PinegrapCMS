<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The columns of an Excel export are as wide as their amounts and dates: a
 * number that does not fit its column is shown as a row of # signs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/pinegrap/includes/fn/xlsx_write.php';
require_once dirname(__DIR__) . '/pinegrap/includes/fn/sheet_read.php';

/** The column widths of a written workbook's sheet: column letter => width. */
function xlsx_column_width_test_read($path, $sheet = 1)
{
	$zip = new ZipArchive();
	$zip->open($path);
	$xml = (string) $zip->getFromName('xl/worksheets/sheet' . $sheet . '.xml');
	$zip->close();

	$document = new DOMDocument();
	pg_assert_true($document->loadXML($xml), 'the sheet is well formed');
	$found = array();

	foreach ($document->getElementsByTagName('col') as $column) {
		$found[pg_xlsx_column_letter((int) $column->getAttribute('min') - 1)] = (float) $column->getAttribute('width');
	}

	return $found;
}

function test_xlsx_column_width_of_a_list()
{
	$path = tempnam(sys_get_temp_dir(), 'pgw');

	pg_assert_true(pg_xlsx_write_plain(array('Day', 'Name', 'Amount', 'Seen', 'No'), array(
		array(array('date' => '2027-01-01'), 'Ada', array('money' => 6754200126.42), array('date' => '2027-01-01 07:59'), 3),
		array(array('date' => '2027-01-02'), str_repeat('x', 90), array('money' => 1.5), '', 4),
	), $path, 'Orders'), 'written');
	$widths = xlsx_column_width_test_read($path);
	unlink($path);

	pg_assert_true(($widths['A'] ?? 0) >= strlen('01.01.2027') + 1, 'a date fits');
	pg_assert_true(($widths['C'] ?? 0) >= strlen('6,754,200,126.42') + 1, 'billions fit');
	pg_assert_true(($widths['D'] ?? 0) >= strlen('01.01.2027 07:59') + 1, 'a date with its time fits');
	pg_assert_false(isset($widths['B']), 'a text column keeps the sheet\'s own width');
	pg_assert_false(isset($widths['E']), 'so does a short number');
}

function test_xlsx_column_width_of_a_book()
{
	$path = tempnam(sys_get_temp_dir(), 'pgw');
	$rows = array(
		1 => array(array('t' => 's', 'v' => 'Name'), array('t' => 's', 'v' => 'Total')),
		2 => array(array('t' => 's', 'v' => 'Ada'), array('t' => 'n', 'v' => '12345678.9', 'f' => 'money'), pg_xlsx_date_cell('2027-01-01 09:30')),
	);

	pg_assert_true(pg_xlsx_write_book(array(array('name' => 'List', 'heading' => true), array('name' => 'Words')), function ($index) use ($rows) {
		return ($index === 0) ? $rows : array(1 => $rows[1]);
	}, $path), 'written');
	$widths = xlsx_column_width_test_read($path);

	pg_assert_same(array('B', 'C'), array_keys($widths), 'the amount and the date');
	pg_assert_true($widths['B'] >= strlen('12,345,678.90') + 1, 'the amount fits');
	pg_assert_true($widths['C'] >= strlen('01.01.2027 09:30') + 1, 'the date with its time fits');
	pg_assert_same(array(), xlsx_column_width_test_read($path, 2), 'a sheet of words names no width');
	unlink($path);
}

function test_xlsx_column_width_of_the_accountants_workbook()
{
	if (!defined('PG_ERP_ENTRY')) {
		define('PG_ERP_ENTRY', true);
	}

	require_once dirname(__DIR__) . '/pinegrap/includes/erp/export.php';
	require_once dirname(__DIR__) . '/pinegrap/includes/erp/accountant.php';

	$path = tempnam(sys_get_temp_dir(), 'pgw');
	pg_assert_true(erp_accountant_write_workbook(array(array(
		'title' => 'Sales invoices',
		'columns' => array(
			array('label' => 'Date', 'type' => 'date', 'width' => 11),
			array('label' => 'Net', 'type' => 'money', 'width' => 14),
			array('label' => 'VAT', 'type' => 'money', 'width' => 12),
			array('label' => 'Figure', 'type' => 'text', 'width' => 22),
		),
		'rows' => array(
			array('2027-01-01', 562850010535, 1200, array('v' => 999999999999999, 't' => 'money_bold')),
		),
	)), $path), 'written');
	$widths = xlsx_column_width_test_read($path);
	unlink($path);

	pg_assert_true($widths['B'] >= strlen('5,628,500,105.35') + 1, 'billions fit');
	pg_assert_same(12.0, $widths['C'], 'a small amount keeps the column as it is laid out');
	pg_assert_true($widths['D'] >= strlen('9,999,999,999,999.99') + 1, 'a cell with a type of its own');
	pg_assert_same(11.0, $widths['A'], 'a date keeps its column');
}
