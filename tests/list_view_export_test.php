<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the pure core of "Export this view to Excel" on the panel lists
 * (includes/fn/list_view_export.php): which columns are in the file, the
 * text of a cell's HTML, the typed value a row function gives a cell, the
 * file name, and a written workbook read back with the sheet reader.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');

// A list's columns: a name, a hidden number, an image, a date and the
// actions.
function list_view_export_test_columns()
{
	return pg_list_table_columns(array(
		'name' => array('heading' => 'Name'),
		'code' => array('heading' => 'Code', 'hidden' => true),
		'photo' => array('heading' => 'Photo', 'kind' => 'image'),
		'price' => array('heading' => 'Price', 'kind' => 'money'),
		'created' => array('heading' => 'Created', 'kind' => 'date'),
		'actions' => array('heading' => 'Actions', 'kind' => 'actions'),
	));
}

function test_list_view_export_columns_follow_the_asked_order()
{
	$columns = list_view_export_test_columns();

	pg_assert_same(array('name', 'created', 'code'), array_keys(pg_list_view_export_columns($columns, array('name', 'created', 'code'))), 'the asked order, a hidden column the browser shows kept');
	pg_assert_same(array('price', 'name'), array_keys(pg_list_view_export_columns($columns, array('price', 'nope', 'name', 'price'))), 'an unknown key and a repeat dropped');
	pg_assert_same(array('name', 'price'), array_keys(pg_list_view_export_columns($columns, array('photo', 'price', 'actions'))), 'image and actions dropped, the first column put in front');
	pg_assert_same(array('name', 'created'), array_keys(pg_list_view_export_columns($columns, 'name,created')), 'a comma list');
}

function test_list_view_export_columns_without_a_usable_key()
{
	$columns = list_view_export_test_columns();
	$shown = array('name', 'price', 'created');

	pg_assert_same($shown, array_keys(pg_list_view_export_columns($columns, array())), 'nothing asked: the shown columns');
	pg_assert_same($shown, array_keys(pg_list_view_export_columns($columns, array('nope', 'actions'))), 'nothing usable asked');
	pg_assert_same($shown, array_keys(pg_list_view_export_columns($columns, array(array('x'), 5))), 'no string asked');
	pg_assert_same(array(), pg_list_view_export_columns(array(), array('name')), 'a list with no column');
}

// A list whose first column is a picture (Contacts, Duplicate Products):
// the picture is never written, so it is not put in front either.
function test_list_view_export_columns_first_column_a_picture()
{
	$columns = pg_list_table_columns(array(
		'picture' => array('heading' => 'Image', 'kind' => 'image'),
		'name' => array('heading' => 'Name'),
		'email' => array('heading' => 'Email'),
	));

	pg_assert_same(array('name', 'email'), array_keys(pg_list_view_export_columns($columns, array('picture', 'name', 'email'))), 'the picture the browser shows is not written');
	pg_assert_same(array('email'), array_keys(pg_list_view_export_columns($columns, array('email'))), 'the picture is not put in front');
}

// Badges and chips drawn side by side are separate words in the file.
function test_list_view_export_text_of_side_by_side_elements()
{
	pg_assert_same('Red Blue', pg_list_view_export_text('<span class="badge me-1">Red</span><span class="badge me-1">Blue</span>'), 'two badges');
	pg_assert_same('Cart over 100 → Free shipping', pg_list_view_export_text('<span class="badge"><i class="bi bi-funnel" aria-hidden="true"></i> Cart over 100</span><span class="small">→</span><span class="badge"><i class="bi bi-truck" aria-hidden="true"></i> Free shipping</span>'), 'chips and an arrow');
	pg_assert_same('m2', pg_list_view_export_text('m<sup>2</sup>'), 'a raised figure stays on its word');
	pg_assert_same('Blue shirt', pg_list_view_export_text('<strong>Blue</strong> shirt'), 'text after an element as it is');
}

function test_list_view_export_text_of_html()
{
	pg_assert_same('Blue shirt (XL)', pg_list_view_export_text('<a href="#"><strong>Blue</strong> shirt</a> <span class="text-muted">(XL)</span>'), 'nested tags');
	pg_assert_same('Tom & Jerry "quoted" café', pg_list_view_export_text('Tom &amp; Jerry &quot;quoted&quot; caf&eacute;'), 'entities decoded');
	pg_assert_same('one two three four', pg_list_view_export_text("one<br>two<br />three<div>four</div>"), 'a break and a block read as a space');
	pg_assert_same('a b', pg_list_view_export_text("<p>a</p>\n\n<p>  b&nbsp;</p>"), 'white space collapsed');
	pg_assert_same('kept', pg_list_view_export_text('<script>alert(1)</script><style>.x{}</style>kept'), 'scripts and styles dropped');
	pg_assert_same('Yes', pg_list_view_export_text('<span class="material-icons" role="img" aria-label="Yes">task_alt</span>'), 'an icon reads as its text when it has one');
	pg_assert_same('Published', pg_list_view_export_text('<i class="bi bi-check" aria-label="Published"></i>'), 'an empty icon reads as its aria-label');
	pg_assert_same('Draft & more', pg_list_view_export_text('<i class="bi" title="Draft &amp; more"></i><i aria-label="Second"></i>'), 'the first aria-label or title');
	pg_assert_same('', pg_list_view_export_text('<img src="x.png" alt="">'), 'nothing at all');
	pg_assert_same('4059-4366-4285-0475', pg_list_view_export_text('<a href="#"><span class="badge">4059-4366-4285-0475</span></a><span hidden>4059436642850475</span>'), 'a part the screen hides (a search aid) is not written');
	pg_assert_same('Shown', pg_list_view_export_text('Shown<div class="small d-none">kept for the phone</div>'), 'd-none hides too');
	pg_assert_same('Shown kept', pg_list_view_export_text('Shown <span class="visually-hidden">kept</span><span data-hidden="1"></span>'), 'text for assistive technology is kept');
}

function test_list_view_export_cell_export_value()
{
	$cell = pg_list_cell('<b>1.250,50 TL</b>');

	pg_assert_same(array('type' => 'money', 'value' => 125050), pg_list_cell_export($cell, 'money', 125050)['export'], 'money in minor units');
	pg_assert_same(array('type' => 'money', 'value' => 125051), pg_list_cell_export($cell, 'money', 125050.6)['export'], 'minor units rounded, not cut');
	pg_assert_same(array('type' => 'number', 'value' => 12), pg_list_cell_export($cell, 'number', '12')['export'], 'a numeric text is a number');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-08'), pg_list_cell_export($cell, 'date', '2026-12-08')['export'], 'a date');
	pg_assert_same(array('type' => 'datetime', 'value' => '2026-12-08 09:05:00'), pg_list_cell_export($cell, 'datetime', '2026-12-08 09:05')['export'], 'a date and time');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1796000000)), pg_list_cell_export($cell, 'datetime', 1796000000)['export'], 'a moment in the site time zone');
	pg_assert_same(array('type' => 'text', 'value' => ''), pg_list_cell_export($cell, 'date', null)['export'], 'no value is an empty cell');
	pg_assert_same(array('type' => 'text', 'value' => '00123'), pg_list_cell_export($cell, 'text', '00123')['export'], 'text');
	pg_assert_false(isset(pg_list_cell_export($cell, 'number', 'abc')['export']), 'a value that is no number is not typed');
	pg_assert_false(isset(pg_list_cell_export($cell, 'date', '2026-02-30')['export']), 'no such date');
	pg_assert_false(isset(pg_list_cell_export($cell, 'colour', 'red')['export']), 'an unknown type');
	pg_assert_same('<b>1.250,50 TL</b>', pg_list_cell_export($cell, 'money', 1)['html'], 'the cell is drawn as before');
}

function test_list_view_export_value_not_sent_to_the_browser()
{
	$columns = list_view_export_test_columns();
	$row = array('id' => '7', 'cells' => array('name' => pg_list_cell_export(pg_list_cell('Shirt'), 'text', 'Shirt'), 'price' => pg_list_cell_export(pg_list_cell('12,50'), 'money', 1250)));
	$data = pg_list_table_row_data($row, $columns);

	pg_assert_same(array('html', 'class'), array_keys($data['cells']['price']), 'only the drawn cell');
	pg_assert_false(strpos(json_encode($data), 'export') !== false, 'no export value in the rows answer');
}

function test_list_view_export_check_cell()
{
	pg_assert_same(array('type' => 'text', 'value' => lang('Yes')), pg_list_table_check_cell(true)['export'], 'on is Yes');
	pg_assert_same(array('type' => 'text', 'value' => ''), pg_list_table_check_cell(false)['export'], 'off is empty');
}

function test_list_view_export_writer_cell()
{
	$columns = list_view_export_test_columns();

	pg_assert_same(array('t' => 'n', 'v' => '1250.50', 'f' => 'money'), pg_list_view_export_cell(pg_list_cell_export(pg_list_cell('x'), 'money', 125050), $columns['price']), '125050 minor units is 1250.50');
	pg_assert_same(array('t' => 'n', 'v' => '-0.05', 'f' => 'money'), pg_list_view_export_cell(pg_list_cell_export(pg_list_cell('x'), 'money', -5), $columns['price']), 'a small negative amount');
	pg_assert_same(array('t' => 'n', 'v' => '3.5'), pg_list_view_export_cell(pg_list_cell_export(pg_list_cell('x'), 'number', 3.5), $columns['name']), 'a number');
	pg_assert_same(array('t' => 'd', 'v' => '46364'), pg_list_view_export_cell(pg_list_cell_export(pg_list_cell('x'), 'date', '2026-12-08'), $columns['created']), 'a date as its serial');
	pg_assert_same(array('t' => 'd', 'v' => '46364', 'f' => 'datetime'), pg_list_view_export_cell(pg_list_cell_export(pg_list_cell('x'), 'datetime', '2026-12-08 00:00:00'), $columns['created']), 'midnight stays a date and time');
	pg_assert_same(array('t' => 's', 'v' => '6/5/1890'), pg_list_view_export_cell(pg_list_cell_export(pg_list_cell('6/5/1890'), 'date', '1890-05-06'), $columns['created']), 'a date before 1900 is its shown text');
	pg_assert_same('<c r="A1" s="1"><v>1</v></c>', pg_xlsx_typed_cell('A1', pg_list_view_export_cell(pg_list_cell_export(pg_list_cell('x'), 'date', '1900-01-01'), $columns['created'])), "Excel's own first day");
	pg_assert_same(array('t' => 's', 'v' => '00123'), pg_list_view_export_cell(pg_list_cell('00123'), $columns['price']), 'a code keeps its leading zero');
	pg_assert_same(array('t' => 's', 'v' => '1.250,00'), pg_list_view_export_cell(pg_list_cell('1.250,00'), $columns['price']), 'shown text is never read as a number');
	pg_assert_same(array('t' => 's', 'v' => '=1+1'), pg_list_view_export_cell(pg_list_cell('=1+1'), $columns['name']), 'a formula stays text');
	pg_assert_same(null, pg_list_view_export_cell(pg_list_cell(''), $columns['name']), 'an empty cell');
	pg_assert_same(null, pg_list_view_export_cell(pg_list_cell_export(pg_list_cell('x'), 'text', ''), $columns['name']), 'an empty export value');
	pg_assert_same(null, pg_list_view_export_cell(array(), $columns['name']), 'no cell');
}

function test_list_view_export_file_name()
{
	$time = mktime(12, 0, 0, 12, 8, 2026);

	pg_assert_same('products-2026-12-08.xlsx', pg_list_view_export_file_name('view_products', $time), 'the view_ prefix dropped');
	pg_assert_same('erp-accounts-2026-12-08.xlsx', pg_list_view_export_file_name('erp_accounts', $time), 'underscores as hyphens');
	pg_assert_same('list-2026-12-08.xlsx', pg_list_view_export_file_name('', $time), 'no name');
	pg_assert_same('list-2026-12-08.xlsx', pg_list_view_export_file_name('view_', $time), 'only the prefix');
	pg_assert_same('x-2026-12-08.xlsx', pg_list_view_export_file_name('../"X', $time), 'only safe letters');
}

function test_list_view_export_write_reads_back()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$columns = pg_list_view_export_columns(list_view_export_test_columns(), array('name', 'price', 'created', 'code'));
	$rows = array(
		array('id' => '1', 'cells' => array(
			'name' => pg_list_cell('<a href="#">Blue &amp; red</a>'),
			'price' => pg_list_cell_export(pg_list_cell('1.250,50 TL'), 'money', 125050),
			'created' => pg_list_cell_export(pg_list_cell('3 days ago'), 'date', '2026-12-08'),
			'code' => pg_list_cell('00123'),
		)),
		array('id' => '2', 'cells' => array(
			'name' => pg_list_cell('=1+1'),
		)),
	);
	$path = tempnam(sys_get_temp_dir(), 'pg_list_view_export_') . '.xlsx';
	$written = pg_list_view_export_write(array('list' => 'view_products'), $columns, function () use ($rows) {
		foreach ($rows as $row) {
			yield $row;
		}
	}, $path, 'All Products');

	pg_assert_same(2, $written, 'two data rows written');

	$read = array();
	$error = 'not run';

	foreach (pg_sheet_rows($path, 'xlsx', $error) as $number => $cells) {
		$read[$number] = $cells;
	}

	pg_assert_same('', $error, 'read whole');
	pg_assert_same(array('Name', 'Price', 'Created', 'Code'), array_column($read[1], 'v'), 'the headings');
	pg_assert_same(array('s', 'n', 'd', 's'), array_column($read[2], 't'), 'the cell types');
	pg_assert_same('Blue & red', $read[2][0]['v'], 'the name');
	pg_assert_same(1250.5, (float) $read[2][1]['v'], 'the amount');
	pg_assert_same('00123', $read[2][3]['v'], 'the code');
	pg_assert_same('=1+1', $read[3][0]['v'], 'a formula read as text');

	$book = pg_office_read($path, 'products.xlsx');
	pg_assert_same(array('All Products'), array_column($book['sheets'], 'name'), 'the sheet named by the list');

	$zip = new ZipArchive();
	$zip->open($path);
	$sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
	$zip->close();
	pg_assert_true(strpos($sheet, 'state="frozen"') !== false, 'the heading row frozen');
	pg_assert_true(strpos($sheet, '<c r="A1" s="5"') !== false, 'the heading bold');
	pg_assert_true(strpos($sheet, '<c r="B2" s="6"') !== false, 'the amount with two decimals');
	@unlink($path);
}

function test_list_view_export_write_fails_whole()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$columns = list_view_export_test_columns();
	$path = tempnam(sys_get_temp_dir(), 'pg_list_view_export_') . '.xlsx';
	$written = pg_list_view_export_write(array('list' => 'view_products'), $columns, function () {
		yield array('cells' => array('name' => pg_list_cell('a')));
		throw new RuntimeException('query failed');
	}, $path);

	pg_assert_false($written, 'a failed read is no file');
	pg_assert_false(file_exists($path), 'nothing left');
	pg_assert_false(pg_list_view_export_write(array('list' => 'x'), array(), function () {
		yield array();
	}, $path), 'no column is no file');
}
