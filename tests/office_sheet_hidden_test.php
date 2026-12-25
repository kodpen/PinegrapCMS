<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rows and columns hidden in an Excel file, in its preview:
 * what the readers tell of them (.xlsx and .xls: hidden by hand, by a stored
 * filter, a size of 0), a cell saved below a hidden row, and the grid
 * (assets/js/pg_office_view.js), which leaves them out of the order, find,
 * the value list and the CSV, and counts them. The grid's part is skipped
 * where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A workbook on disk: Liste has row 2 hidden by its stored filter, row 3
// hidden by hand, row 4 of height 0, columns B and D hidden, E of width 0;
// Düz hides nothing.
function office_sheet_hidden_test_book()
{
	$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$rns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
	$rows = '';

	foreach (array(1 => '', 2 => ' hidden="1"', 3 => ' hidden="true" ht="20" customHeight="1"', 4 => ' ht="0" customHeight="1"', 5 => ' hidden="0"', 6 => '') as $number => $attributes) {
		$rows .= '<row r="' . $number . '"' . $attributes . '>';

		foreach (array('A', 'B', 'C', 'D', 'E', 'F') as $column) {
			$rows .= '<c r="' . $column . $number . '"><v>' . (ord($column) - 64) . $number . '</v></c>';
		}

		$rows .= '</row>';
	}

	$parts = array(
		'[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
		'xl/workbook.xml' => $head . '<workbook xmlns="' . $ns . '" xmlns:r="' . $rns . '"><sheets><sheet name="Liste" sheetId="1" r:id="rId1"/><sheet name="Düz" sheetId="2" r:id="rId2"/></sheets></workbook>',
		'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rns . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $rns . '/worksheet" Target="worksheets/sheet2.xml"/></Relationships>',
		'xl/worksheets/sheet1.xml' => $head . '<worksheet xmlns="' . $ns . '"><cols><col min="2" max="2" width="12" hidden="1" customWidth="1"/><col min="3" max="3" width="14" customWidth="1"/><col min="4" max="4" width="9" hidden="true"/><col min="5" max="5" width="0" customWidth="1"/></cols>'
			. '<sheetData>' . $rows . '</sheetData><autoFilter ref="A1:F6"><filterColumn colId="0"><filters><filter val="13"/></filters></filterColumn></autoFilter></worksheet>',
		'xl/worksheets/sheet2.xml' => $head . '<worksheet xmlns="' . $ns . '"><cols><col min="1" max="1" width="12" customWidth="1"/></cols><sheetData><row r="1" ht="20" customHeight="1"><c r="A1"><v>1</v></c></row></sheetData></worksheet>',
	);

	$path = tempnam(sys_get_temp_dir(), 'pg_office_hidden_test_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);

	foreach ($parts as $name => $xml) {
		$zip->addFromString($name, $xml);
	}

	$zip->close();

	return $path;
}

// The numbers of a sheet's hidden rows.
function office_sheet_hidden_test_rows($sheet)
{
	$out = array();

	foreach ($sheet['rows'] as $row) {
		if (!empty($row['hide'])) {
			$out[] = $row['n'];
		}
	}

	return $out;
}

function test_office_sheet_hidden_xlsx_reader()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		return;
	}

	$path = office_sheet_hidden_test_book();
	$book = pg_office_read($path, 'liste.xlsx');
	unlink($path);

	pg_assert_true($book['ok'], 'read: ' . $book['error']);
	list($sheet, $plain) = $book['sheets'];

	pg_assert_same(array(2, 3, 4), office_sheet_hidden_test_rows($sheet), 'hidden by the filter, by hand and by a height of 0');
	pg_assert_same(6, count($sheet['rows']), 'every row is still read');
	pg_assert_same('13', $sheet['rows'][2]['cells'][0], 'with its cells');
	pg_assert_same(array(1, 3, 4), $sheet['sizes']['hidden'], 'B, D and E, whose width is 0');
	pg_assert_same(array(1 => 12.0, 2 => 14.0, 3 => 9.0), $sheet['sizes']['widths'], 'a width of 0 is no width to draw');

	pg_assert_same(array(), office_sheet_hidden_test_rows($plain), 'no hidden row on the other sheet');
	pg_assert_false(isset($plain['sizes']['hidden']), 'nor a hidden column');
}

function test_office_sheet_hidden_size_note()
{
	$sizes = pg_office_size_empty();
	pg_office_size_note($sizes, 'col', array('min' => '3', 'max' => '16384', 'hidden' => '1'));
	pg_office_size_note($sizes, 'col', array('min' => '5', 'max' => '5', 'width' => '9'));
	$out = pg_office_size_out($sizes);

	pg_assert_same(PG_OFFICE_MAX_COLUMNS - 3, count($out['hidden']), 'cut to the grid\'s columns, a later entry wins');
	pg_assert_same(array(2, 3, 5), array_slice($out['hidden'], 0, 3), 'a list in order');
}

// A cell typed below hidden rows lands in its own row, and what the file
// hides stays hidden.
function test_office_sheet_hidden_after_save()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		return;
	}

	$path = office_sheet_hidden_test_book();
	$saved = pg_office_xlsx_save($path, array(array('sheet' => 0, 'name' => 'Liste', 'cell' => 'C5', 'value' => '99')), pg_office_version($path), sys_get_temp_dir());
	@unlink(sys_get_temp_dir() . '/office_edit_' . sha1($path) . '.lock');
	pg_assert_true($saved['ok'], 'saved: ' . $saved['error']);

	$sheet = pg_office_read($path, 'liste.xlsx', true)['sheets'][0];
	unlink($path);

	pg_assert_same('99', $sheet['rows'][4]['cells'][2], 'C5 holds what was typed');
	pg_assert_same('32', $sheet['rows'][1]['cells'][2], 'the hidden C2 as it was');
	pg_assert_same(array(2, 3, 4), office_sheet_hidden_test_rows($sheet), 'the rows are still hidden');
	pg_assert_same(array(1, 3, 4), $sheet['sizes']['hidden'], 'the columns too');
}

// LibreOffice's book.xls with the ROW record of row 2 flagged hidden, row 4
// (its second record from there) given a height of 0, and its COLINFO
// narrowed to column B and flagged hidden.
function test_office_sheet_hidden_xls_reader()
{
	$bytes = (string) file_get_contents(dirname(__FILE__) . '/fixtures/sheet_read/book.xls');
	$row = strpos($bytes, "\x08\x02\x10\x00\x01\x00");
	$flat = strpos($bytes, "\x08\x02\x10\x00\x03\x00");
	$column = strpos($bytes, "\x7D\x00\x0C\x00\x00\x00\x00\x01");

	pg_assert_true(($row !== false) && ($flat !== false) && ($column !== false), 'the records are in the fixture');

	$bytes[$row + 4 + 12] = chr(ord($bytes[$row + 4 + 12]) | 0x20);
	$bytes[$flat + 4 + 6] = "\x00";
	$bytes[$flat + 4 + 7] = "\x00";
	$bytes = substr_replace($bytes, "\x01\x00\x01\x00", $column + 4, 4);
	$bytes[$column + 4 + 8] = "\x01";

	$path = tempnam(sys_get_temp_dir(), 'pg_office_hidden_test_');
	file_put_contents($path, $bytes);
	$book = pg_office_read($path, 'book.xls');
	unlink($path);

	pg_assert_true($book['ok'], 'read: ' . $book['error']);
	pg_assert_same(array(2, 4), office_sheet_hidden_test_rows($book['sheets'][0]), 'the flagged row and the one of height 0');
	pg_assert_same(array(1), $book['sheets'][0]['sizes']['hidden'], 'the hidden column');
	pg_assert_same(array(), office_sheet_hidden_test_rows($book['sheets'][1]), 'nothing on the other sheet');
	pg_assert_false(isset($book['sheets'][1]['sizes']), 'no sizes on it either');

	$error = '';
	$rows = iterator_to_array(pg_sheet_rows(dirname(__FILE__) . '/fixtures/sheet_read/book.xls', 'xls', $error, 0, $hidden));
	pg_assert_same(array('rows' => array(), 'columns' => array()), $hidden, 'the fixture itself hides nothing');
	pg_assert_true(count($rows) > 3, 'and gives its rows');
}

// Runs the script after the view in Node and answers what it printed as
// JSON; null when Node cannot run.
function office_sheet_hidden_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pghr') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js')
		. "\nvar T = window.pgOfficeView.sheetTools, L = window.pgOfficeView.sheetList;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_office_sheet_hidden_grid()
{
	$strings = pg_office_view_strings();
	$result = office_sheet_hidden_test_node('var strings = ' . json_encode($strings) . ";\n" . <<<'JS'
var sheet = { name: 'S', sizes: { hidden: [1, 9] }, rows: [
	{ n: 1, cells: ['secret', 'x', 'y'], hide: true },
	{ n: 2, cells: ['Name', 'Code', 'City'] },
	{ n: 3, cells: ['pear', 'b1', 'Rome'] },
	{ n: 4, cells: ['apple', 'b2', 'Oslo'], hide: true },
	{ n: 6, cells: ['fig', 'b3', 'Bonn'] }
] };
var open = { sort: null, filters: {}, all: true };
var skip = T.hiddenColumns(sheet);
var out = {};
out.order = T.arrange(sheet.rows, null, null);
out.all = T.arrange(sheet.rows, open, null);
out.sorted = T.arrange(sheet.rows, { sort: { column: 0, down: false }, filters: {} }, null);
out.filtered = T.arrange(sheet.rows, { sort: null, filters: { 0: { fig: true } } }, null);
out.csv = T.csvText(sheet.rows, out.order, null, skip);
out.found = T.findCells([sheet], 'b', [out.order], null, null, [skip]).map(function (match) { return match.row + ':' + match.column; });
out.foundAll = T.findCells([sheet], 'b', [out.all], null, null, [{}]).length;
out.counts = T.hiddenCounts(sheet, 3);
out.text = T.hiddenText({ rows: 3, columns: 1 }, strings);
out.one = T.hiddenText({ rows: 1, columns: 0 }, strings);
out.many = T.hiddenText({ rows: 0, columns: 2 }, strings);
out.none = T.hiddenText(T.hiddenCounts({ rows: [{ n: 1, cells: ['a'] }] }, 1), strings);

function shifted(op, axis, at) {
	var book = L.book([sheet], [{ op: op, sheet: 0, axis: axis, at: at }]).sheets[0];
	return [book.rows.filter(function (row) { return row.hide; }).map(function (row) { return row.n; }), book.sizes.hidden || []];
}
out.rowIn = shifted('insert', 'row', 2);
out.columnIn = shifted('insert', 'column', 0);
out.columnOut = shifted('delete', 'column', 1);
out.sized = L.book([sheet], [{ op: 'width', sheet: 0, at: 0, value: 20 }]).sheets[0].sizes.hidden;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(1, 2, 4), $result['order'], 'the hidden rows are left out');
	pg_assert_same(array(0, 1, 2, 3, 4), $result['all'], 'and drawn once asked for');
	pg_assert_same(array(1, 4, 2), $result['sorted'], 'the first row drawn is the header a sort leaves on top');
	pg_assert_same(array(1, 2), $result['filtered'], 'a filter goes over the rows drawn');
	pg_assert_same("\u{FEFF}Name,City\r\npear,Rome\r\nfig,Bonn\r\n", $result['csv'], 'the CSV holds what is drawn');
	pg_assert_same(array('6:2'), $result['found'], 'find leaves the hidden column out');
	pg_assert_same(4, $result['foundAll'], 'and searches it once drawn');
	pg_assert_same(array('rows' => 2, 'columns' => 1), $result['counts'], 'a hidden column past the grid is not counted');
	pg_assert_same(str_replace('{1}', '3', $strings['hidden_rows']) . ', ' . $strings['hidden_column'], $result['text'], 'rows and columns');
	pg_assert_same($strings['hidden_row'], $result['one'], 'one row');
	pg_assert_same(str_replace('{1}', '2', $strings['hidden_columns']), $result['many'], 'columns only');
	pg_assert_same('', $result['none'], 'no line on a sheet that hides nothing');
	pg_assert_same(array(array(1, 5), array(1, 9)), $result['rowIn'], 'a row put in moves the hidden ones under it');
	pg_assert_same(array(array(1, 4), array(2, 10)), $result['columnIn'], 'a column put in moves the hidden ones after it');
	pg_assert_same(array(array(1, 4), array(8)), $result['columnOut'], 'a hidden column deleted is gone');
	pg_assert_same(array(1, 9), $result['sized'], 'a width set keeps them');
}
