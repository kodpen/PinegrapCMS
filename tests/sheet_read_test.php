<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the importers' sheet reader (includes/fn/sheet_read.php): the
 * fixture files read with the new reader, compared cell by cell with what
 * PHPExcel read from them when the importers used it (frozen in
 * tests/fixtures/sheet_read/phpexcel_cells.json); then the reader's own
 * rules: typed cells, the product importer's text, no preview limits on a
 * .xlsx, the .ods ceilings and a damaged .xls refused without hanging.
 *
 * The fixtures (tests/fixtures/sheet_read/) were written by LibreOffice
 * 24.2 from one openpyxl workbook (book.*: text, numbers, booleans, dates,
 * a time, a formula of each result kind, empty and sparse rows, merged
 * cells, a second sheet), by PHPExcel's Excel5 writer from that workbook
 * (book_phpexcel.xls: BOOLERR booleans and UTF-16 number formats), and by
 * LibreOffice from a workbook counting its days from 1904 (mac1904.*).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// -- helpers ---------------------------------------------------------------

/**
 * Every row of a sheet as the new reader gives it, and the error.
 */
function sheet_read_test_all($path, $kind, $sheet = 0)
{
	$error = 'not run';
	$rows = array();

	foreach (pg_sheet_rows($path, $kind, $error, $sheet) as $number => $row) {
		$rows[$number] = $row;
	}

	return array($rows, $error);
}

/**
 * A sheet as PHPExcel read it, frozen in tests/fixtures/sheet_read/
 * phpexcel_cells.json before the library was removed: row => column =>
 * [type, value], type s, n, b or d (a date by its cell format, as a Unix
 * time); keyed file#sheet.
 */
function sheet_read_test_phpexcel($file, $sheet)
{
	static $frozen = null;

	if ($frozen === null) {
		$frozen = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/sheet_read/phpexcel_cells.json'), true);
	}

	$key = basename($file) . '#' . (int) $sheet;

	return (is_array($frozen) && isset($frozen[$key])) ? $frozen[$key] : null;
}

/**
 * Writes a zip of the given parts and returns its path.
 */
function sheet_read_test_zip($parts, $extension)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_read') . '.' . $extension;
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

	foreach ($parts as $name => $content) {
		$zip->addFromString($name, $content);
	}

	$zip->close();

	return $path;
}

/**
 * A .xlsx of one sheet, its rows' XML given, with a shared string table.
 */
function sheet_read_test_xlsx($sheet_data, $strings = array())
{
	$string_xml = '';

	foreach ($strings as $string) {
		$string_xml .= '<si><t>' . htmlspecialchars($string, ENT_XML1) . '</t></si>';
	}

	return sheet_read_test_zip(array(
		'[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>',
		'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="S" sheetId="1" r:id="rId1"/></sheets></workbook>',
		'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
		'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheet_data . '</sheetData></worksheet>',
		'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $string_xml . '</sst>',
	), 'xlsx');
}

/**
 * An .ods whose first sheet holds the given rows' XML (and a second sheet).
 */
function sheet_read_test_ods($rows_xml)
{
	$content = '<?xml version="1.0" encoding="UTF-8"?><office:document-content'
		. ' xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
		. ' xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"'
		. ' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"'
		. ' xmlns:dc="http://purl.org/dc/elements/1.1/" office:version="1.2">'
		. '<office:body><office:spreadsheet>'
		. '<table:table table:name="One"><table:table-column table:number-columns-repeated="3"/>' . $rows_xml . '</table:table>'
		. '<table:table table:name="Two"><table:table-row><table:table-cell office:value-type="string"><text:p>two</text:p></table:table-cell></table:table-row></table:table>'
		. '</office:spreadsheet></office:body></office:document-content>';

	return sheet_read_test_zip(array(
		'mimetype' => 'application/vnd.oasis.opendocument.spreadsheet',
		'content.xml' => $content,
		'meta.xml' => '<?xml version="1.0" encoding="UTF-8"?><office:document-meta xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" office:version="1.2"><office:meta/></office:document-meta>',
	), 'ods');
}

/**
 * A row's cells as [type, value] pairs, gaps as null.
 */
function sheet_read_test_pairs($row)
{
	$out = array();

	foreach ($row as $column => $cell) {
		$out[$column] = ($cell === null) ? null : array($cell['t'], $cell['v']);
	}

	return $out;
}

// -- the same files, PHPExcel (frozen) and the new reader ------------------

// The cells PHPExcel read wrong, and the new reader right: an .ods
// paragraph's text:s spaces are dropped by PHPExcel (it read only the
// paragraph's own text nodes).
function sheet_read_test_known_differences()
{
	return array(
		'book.ods#0!8:4' => array(array('s', 'spaced '), array('s', '  spaced  ')),
	);
}

function test_sheet_read_matches_phpexcel_cell_by_cell()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$directory = dirname(__FILE__) . '/fixtures/sheet_read';
	$files = array(
		'book.xlsx' => 2, 'book.ods' => 2, 'book.xls' => 2, 'book_phpexcel.xls' => 2,
		'mac1904.xlsx' => 1, 'mac1904.xls' => 1,
	);

	// The search index's fixture, written by PHPExcel's Excel5 writer.
	if (is_file(dirname(__FILE__) . '/fixtures/excel_reader2/products.xls')) {
		$files['../excel_reader2/products.xls'] = 2;
	}

	$known = sheet_read_test_known_differences();
	$compared = 0;

	foreach ($files as $file => $sheets) {
		$path = $directory . '/' . $file;

		for ($sheet = 0; $sheet < $sheets; $sheet++) {
			$label = basename($file) . '#' . $sheet;
			$expected = sheet_read_test_phpexcel($file, $sheet);

			if (!pg_assert_true(is_array($expected) && !empty($expected), $label . ' read by PHPExcel')) {
				continue;
			}

			list($rows, $error) = sheet_read_test_all($path, pg_sheet_kind($path), $sheet);
			pg_assert_same('', $error, $label . ' error');
			$actual = array();

			foreach ($rows as $number => $row) {
				foreach ($row as $column => $cell) {
					if (($cell !== null) && !(($cell['t'] === 's') && ($cell['v'] === ''))) {
						$actual[$number][$column] = $cell;
					}
				}
			}

			pg_assert_same(array_keys($expected), array_keys($actual), $label . ' rows');

			foreach ($expected as $number => $columns) {
				pg_assert_same(array_keys($columns), isset($actual[$number]) ? array_keys($actual[$number]) : array(), $label . ' row ' . $number . ' columns');

				foreach ($columns as $column => $want) {
					$where = $label . '!' . $number . ':' . $column;
					$cell = isset($actual[$number][$column]) ? $actual[$number][$column] : null;

					if ($cell === null) {
						continue;
					}

					$compared++;

					if (isset($known[$where])) {
						pg_assert_same($known[$where][0], $want, $where . ' PHPExcel');
						pg_assert_same($known[$where][1], array($cell['t'], $cell['v']), $where . ' reader');
						continue;
					}

					switch ($want[0]) {
						case 'n':
							pg_assert_same('n', $cell['t'], $where . ' type');
							pg_assert_true(abs((float) $cell['v'] - $want[1]) <= 1e-9 * max(1, abs($want[1])), $where . ' ' . $cell['v'] . ' is ' . $want[1]);
							break;

						case 'd':
							pg_assert_same('d', $cell['t'], $where . ' type');
							$stamp = (int) round(((float) $cell['v'] - 25569) * 86400);

							// A time alone: PHPExcel gave it today's date (or
							// 1 January 1970 from an .ods); the reader keeps it
							// a fraction of a day. The time of day is the same.
							if (((float) $cell['v'] < 1) && ((float) $cell['v'] >= 0)) {
								pg_assert_same((($want[1] % 86400) + 86400) % 86400, (($stamp % 86400) + 86400) % 86400, $where . ' time');
							} else {
								pg_assert_same($want[1], $stamp, $where . ' date');
							}
							break;

						case 'b':
							pg_assert_same(array('b', $want[1]), array($cell['t'], $cell['v']), $where);
							break;

						default:
							// An error result is text to PHPExcel.
							pg_assert_same($want[1], $cell['v'], $where);
							pg_assert_true(in_array($cell['t'], array('s', 'e'), true), $where . ' type');
					}
				}
			}
		}
	}

	pg_assert_true($compared > 150, 'cells compared: ' . $compared);
}

// -- typed cells and the importer's text -----------------------------------

function test_sheet_read_typed_cells_of_each_format()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$directory = dirname(__FILE__) . '/fixtures/sheet_read';

	foreach (array('book.xlsx', 'book.ods', 'book.xls', 'book_phpexcel.xls') as $file) {
		list($rows, $error) = sheet_read_test_all($directory . '/' . $file, pg_sheet_kind($file));
		pg_assert_same('', $error, $file);

		// Row 3 is empty, so it is not given; row 6 holds only column G.
		pg_assert_same(array(1, 2, 4, 5, 6, 7, 8, 9, 10, 11), array_keys($rows), $file . ' rows');
		pg_assert_same(array(null, null, null, null, null, null, array('s', 'far')), sheet_read_test_pairs($rows[6]), $file . ' sparse row');

		$texts = array();

		foreach (array($rows[2], $rows[4], $rows[8], $rows[10]) as $row) {
			$texts[] = implode('|', array_map('pg_sheet_cell_text', $row));
		}

		pg_assert_same(array(
			'Çay ğüş|12.5|1|2026-11-17|2026-11-17 10:30:00|3',
			'Kahve|0|0|2024-02-29||-7|25',
			'AB|1|1899-12-30 12:30:00|#DIV/0!|  spaced  ',
		), array_slice($texts, 0, 3), $file . ' text');

		pg_assert_same(array('b', '1'), array($rows[2][2]['t'], $rows[2][2]['v']), $file . ' boolean');
		pg_assert_same('e', $rows[8][3]['t'], $file . ' error');
		pg_assert_same(-0.01, (float) $rows[10][0]['v'], $file . ' minus a cent');
		pg_assert_same(-1234.5, (float) $rows[10][1]['v'], $file . ' a negative amount');
		pg_assert_same('2026-11-17 10:30', pg_sheet_cell_text($rows[2][4], 'Y-m-d H:i'), $file . ' bank time format');
		pg_assert_same("line1\nline2", $rows[9][0]['v'], $file . ' two paragraphs');

		// The merged title stands in its first cell only.
		pg_assert_same(array('s', 'Merged title'), array($rows[5][0]['t'], $rows[5][0]['v']), $file . ' merged');
		pg_assert_same(null, $rows[5][1], $file . ' merged covered');

		list($second, $error) = sheet_read_test_all($directory . '/' . $file, pg_sheet_kind($file), 1);
		pg_assert_same('', $error, $file . ' second sheet');
		pg_assert_same(array(1 => array(array('s', 'second'), array('n', '42')), 3 => array(array('b', '1'))), array_map('sheet_read_test_pairs', $second), $file . ' second sheet');

		list($none, $error) = sheet_read_test_all($directory . '/' . $file, pg_sheet_kind($file), 2);
		pg_assert_same(array('sheet', array()), array($error, $none), $file . ' no third sheet');
	}

	// A workbook counting from 1904 gives the same dates.
	foreach (array('mac1904.xlsx', 'mac1904.xls') as $file) {
		list($rows, $error) = sheet_read_test_all($directory . '/' . $file, pg_sheet_kind($file));
		pg_assert_same(array('2026-11-17', '2020-02-29 23:59:00', '7'), array_map('pg_sheet_cell_text', $rows[1]), $file);
	}
}

function test_sheet_read_cell_text_and_dates()
{
	pg_assert_same('', pg_sheet_cell_text(null));
	pg_assert_same('1', pg_sheet_cell_text(array('t' => 'b', 'v' => '1')));
	pg_assert_same('0', pg_sheet_cell_text(array('t' => 'b', 'v' => '0')));
	pg_assert_same('1.5', pg_sheet_cell_text(array('t' => 'n', 'v' => '1.5')));
	pg_assert_same('2026-11-17', pg_sheet_cell_text(array('t' => 'd', 'v' => '46343')));
	pg_assert_same('2026-11-17 06:00:00', pg_sheet_cell_text(array('t' => 'd', 'v' => '46343.25')));
	pg_assert_same('2026-11-17 06:00', pg_sheet_date_text('46343.25', 'Y-m-d H:i'));

	pg_assert_same('46343', pg_sheet_iso_serial('2026-11-17'));
	pg_assert_same('46343.4375', pg_sheet_iso_serial('2026-11-17T10:30:00'));
	pg_assert_same(null, pg_sheet_iso_serial('17.11.2026'));
	pg_assert_same('0.5', pg_sheet_ods_time_serial('PT12H00M00S'));
	pg_assert_same('1.5', pg_sheet_ods_time_serial('P1DT12H'));
	pg_assert_same('-0.25', pg_sheet_ods_time_serial('-PT6H'));
	pg_assert_same(null, pg_sheet_ods_time_serial('12:00'));
	pg_assert_same(null, pg_sheet_ods_time_serial('P'));

	pg_assert_same('0.1', pg_sheet_float_text(0.1));
	pg_assert_same('0.30000000000000004', pg_sheet_float_text(0.1 + 0.2));

	pg_assert_same('xlsx', pg_sheet_kind('Ürünler.XLSM'));
	pg_assert_same('ods', pg_sheet_kind('a.ods'));
	pg_assert_same('xls', pg_sheet_kind('a.xls'));
	pg_assert_same('', pg_sheet_kind('a.csv'));
}

function test_sheet_read_unknown_or_unreadable_files()
{
	list($rows, $error) = sheet_read_test_all(__FILE__, 'csv');
	pg_assert_same(array('read', array()), array($error, $rows), 'unknown kind');

	foreach (array('xlsx', 'ods', 'xls') as $kind) {
		list($rows, $error) = sheet_read_test_all(__FILE__, $kind);
		pg_assert_same(array('read', array()), array($error, $rows), 'not a workbook: ' . $kind);
		list($rows, $error) = sheet_read_test_all('/nonexistent/file.' . $kind, $kind);
		pg_assert_same(array('read', array()), array($error, $rows), 'missing: ' . $kind);
	}
}

// -- .xlsx: no preview limits ------------------------------------------------

function test_sheet_read_xlsx_has_no_preview_limits()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	// More rows than the preview shows, a cell past its column limit,
	// cells without references, an inline string in runs, a strict date.
	$data = '';

	for ($row = 1; $row <= PG_OFFICE_MAX_ROWS + 500; $row++) {
		$data .= '<row r="' . $row . '"><c r="A' . $row . '"><v>' . $row . '</v></c></row>';
	}

	$data .= '<row><c t="s"><v>0</v></c><c t="inlineStr"><is><r><t>a</t></r><r><t>b</t></r></is></c><c t="d"><v>2026-11-17T10:30:00</v></c><c r="KN' . (PG_OFFICE_MAX_ROWS + 501) . '" t="b"><v>1</v></c></row>';
	$path = sheet_read_test_xlsx($data, array('first'));
	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);

	pg_assert_same('', $error);
	pg_assert_same(PG_OFFICE_MAX_ROWS + 501, count($rows), 'every row');
	$last = $rows[PG_OFFICE_MAX_ROWS + 501];
	pg_assert_same(300, count($last), 'past the preview column limit');
	pg_assert_same(array(array('s', 'first'), array('s', 'ab'), array('d', '46343.4375')), array_slice(sheet_read_test_pairs($last), 0, 3));
	pg_assert_same(array('b', '1'), array($last[299]['t'], $last[299]['v']));

	// A reference past column ZZZ is a damaged file, not a row to pad out.
	$path = sheet_read_test_xlsx('<row r="1"><c r="A1"><v>1</v></c></row><row r="2"><c r="ZZZZ2"><v>1</v></c></row>');
	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);
	pg_assert_same('read', $error, 'past ZZZ');
}

function test_sheet_read_xlsx_strings_without_the_preview_limit()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$strings = array();

	for ($index = 0; $index <= PG_OFFICE_MAX_STRINGS; $index++) {
		$strings[] = 's';
	}

	$path = sheet_read_test_xlsx('<row r="1"><c r="A1" t="s"><v>' . PG_OFFICE_MAX_STRINGS . '</v></c></row>', $strings);

	// The preview keeps its limit; the importers' read has none.
	pg_assert_same(null, pg_office_xlsx_strings($path, 'xl/sharedStrings.xml'), 'preview limit');
	pg_assert_same(PG_OFFICE_MAX_STRINGS + 1, count((array) pg_office_xlsx_strings($path, 'xl/sharedStrings.xml', false)), 'no limit');

	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);
	pg_assert_same(array('', array(1 => array(array('s', 's')))), array($error, array_map('sheet_read_test_pairs', $rows)));
}

function test_sheet_read_rows_come_one_at_a_time()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$path = sheet_read_test_xlsx('<row r="1"><c r="A1"><v>1</v></c></row><row r="2"><c r="A2"><v>2</v></c></row>');
	$error = 'not run';
	$rows = pg_sheet_rows($path, 'xlsx', $error);

	pg_assert_true($rows instanceof Generator);
	pg_assert_same('not run', $error, 'nothing read before the first row is asked for');
	pg_assert_same(1, $rows->key());
	pg_assert_same('1', $rows->current()[0]['v']);
	$rows->next();
	pg_assert_same(2, $rows->key());
	$rows->next();
	pg_assert_false($rows->valid());
	pg_assert_same('', $error);
	unlink($path);
}

// -- .ods: text, repeats and the ceilings ----------------------------------

function test_sheet_read_ods_text_and_repeats()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$rows = '<table:table-header-rows><table:table-row>'
		. '<table:table-cell office:value-type="string"><text:p>a<text:s text:c="3"/>b<text:tab/>c<text:line-break/>d <text:span>e</text:span> <text:a>link</text:a></text:p>'
		. '<office:annotation><dc:creator>x</dc:creator><text:p>comment</text:p></office:annotation></table:table-cell>'
		. '<table:table-cell office:value-type="float" office:value="2"/>'
		. '<table:table-cell office:value-type="boolean" office:boolean-value="true"><text:p>DOĞRU</text:p></table:table-cell>'
		. '</table:table-row></table:table-header-rows>'
		. '<table:table-row table:number-rows-repeated="100000"/>'
		. '<table:table-row table:number-rows-repeated="2">'
		. '<table:table-cell table:number-columns-repeated="1073741824"/>'
		. '</table:table-row>'
		. '<table:table-row table:number-rows-repeated="2"><table:table-cell table:number-columns-repeated="2"/>'
		. '<table:table-cell office:value-type="currency" office:currency="TRY" office:value="-0.01" table:number-columns-repeated="2"><text:p>-0,01 ₺</text:p></table:table-cell>'
		. '<table:covered-table-cell/><table:table-cell office:value-type="date" office:date-value="2026-11-17T10:30:00"><text:p>x</text:p></table:table-cell>'
		. '</table:table-row>';
	$path = sheet_read_test_ods($rows);
	list($read, $error) = sheet_read_test_all($path, 'ods');
	list($second, $second_error) = sheet_read_test_all($path, 'ods', 1);
	list($none, $none_error) = sheet_read_test_all($path, 'ods', 2);
	unlink($path);

	pg_assert_same('', $error);
	pg_assert_same(array(1, 100004, 100005), array_keys($read), 'empty runs stepped over');
	pg_assert_same(array(array('s', "a   b\tc\nd e link"), array('n', '2'), array('b', '1')), sheet_read_test_pairs($read[1]), 'text, a value without paragraphs, a boolean by its value');
	pg_assert_same(array(null, null, array('n', '-0.01'), array('n', '-0.01'), null, array('d', '46343.4375')), sheet_read_test_pairs($read[100004]), 'repeats');
	pg_assert_same($read[100004], $read[100005], 'repeated row');
	pg_assert_same(array('', array(1 => array(array('s', 'two')))), array($second_error, array_map('sheet_read_test_pairs', $second)), 'second sheet');
	pg_assert_same('sheet', $none_error, 'no third sheet');
}

function test_sheet_read_ods_ceilings()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$value = '<table:table-cell office:value-type="float" office:value="1"><text:p>1</text:p></table:table-cell>';

	// A repeated value: one cell past the ceiling, and exactly at it.
	$side = (int) sqrt(PG_SHEET_ODS_MAX_CELLS);
	$over = '<table:table-row table:number-rows-repeated="' . ($side + 1) . '">' . str_replace('<table:table-cell ', '<table:table-cell table:number-columns-repeated="' . $side . '" ', $value) . '</table:table-row>';
	$path = sheet_read_test_ods($over);
	list($rows, $error) = sheet_read_test_all($path, 'ods');
	unlink($path);
	pg_assert_same('large', $error, 'cell ceiling');

	$at = '<table:table-row table:number-rows-repeated="' . $side . '">' . str_replace('<table:table-cell ', '<table:table-cell table:number-columns-repeated="' . $side . '" ', $value) . '</table:table-row>';
	$path = sheet_read_test_ods($at);
	list($rows, $error) = sheet_read_test_all($path, 'ods');
	unlink($path);
	pg_assert_same(array('', $side, $side), array($error, count($rows), count($rows[1])), 'at the cell ceiling');

	// One value far down and one far right: the used range is too large.
	$range = '<table:table-row>' . $value . '</table:table-row><table:table-row table:number-rows-repeated="2000"/>'
		. '<table:table-row><table:table-cell table:number-columns-repeated="600"/>' . $value . '</table:table-row>';
	$path = sheet_read_test_ods($range);
	list($rows, $error) = sheet_read_test_all($path, 'ods');
	unlink($path);
	pg_assert_same('large', $error, 'range ceiling');

	// A content.xml declaring more than the ceiling is not opened.
	$path = sheet_read_test_zip(array('content.xml' => str_repeat(' ', PG_SHEET_ODS_MAX_PART + 1)), 'ods');
	list($rows, $error) = sheet_read_test_all($path, 'ods');
	unlink($path);
	pg_assert_same('large', $error, 'part ceiling');
}

// -- .xls: damaged files ---------------------------------------------------

function test_sheet_read_xls_damaged_files_are_refused()
{
	$source = (string) file_get_contents(dirname(__FILE__) . '/fixtures/sheet_read/book.xls');
	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_read') . '.xls';
	$started = microtime(true);

	// Cut short at several points, and with its block chains broken.
	foreach (array(600, 1600, 3000, 5000, strlen($source) - 600) as $length) {
		file_put_contents($path, substr($source, 0, $length));
		list($rows, $error) = sheet_read_test_all($path, 'xls');
		pg_assert_same('read', $error, 'cut at ' . $length);
	}

	$looping = $source;

	// Every chain table entry pointing at block 0: a chain that loops.
	for ($pos = 512; $pos < 1024; $pos += 4) {
		$looping = substr_replace($looping, "\0\0\0\0", $pos, 4);
	}

	file_put_contents($path, $looping);
	list($rows, $error) = sheet_read_test_all($path, 'xls');
	pg_assert_same('read', $error, 'looping chain');

	// A header claiming more chain blocks than the file holds.
	file_put_contents($path, substr_replace($source, "\xff\xff\xff\x7f", 0x2c, 4));
	list($rows, $error) = sheet_read_test_all($path, 'xls');
	pg_assert_same('read', $error, 'made-up count');

	unlink($path);
	pg_assert_true(microtime(true) - $started < 10, 'refused without hanging');
}

// -- number formats that show leading zeros ----------------------------------

/**
 * A .xlsx of one sheet whose styles.xml holds the given custom number
 * formats (id => code) and cell styles (each a numFmtId).
 */
function sheet_read_test_xlsx_styled($sheet_data, $formats, $xfs)
{
	$path = sheet_read_test_xlsx($sheet_data, array('text'));
	$format_xml = '';
	$xf_xml = '';

	foreach ($formats as $id => $code) {
		$format_xml .= '<numFmt numFmtId="' . (int) $id . '" formatCode="' . htmlspecialchars($code, ENT_XML1 | ENT_COMPAT) . '"/>';
	}

	foreach ($xfs as $id) {
		$xf_xml .= '<xf numFmtId="' . (int) $id . '" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>';
	}

	$zip = new ZipArchive();
	$zip->open($path);
	$zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
		. '<numFmts count="' . count($formats) . '">' . $format_xml . '</numFmts><cellXfs count="' . count($xfs) . '">' . $xf_xml . '</cellXfs></styleSheet>');
	$zip->close();

	return $path;
}

function test_sheet_read_zero_format_digits()
{
	pg_assert_same(5, pg_sheet_zero_digits('00000'));
	pg_assert_same(11, pg_sheet_zero_digits('00000000000'));
	pg_assert_same(4, pg_sheet_zero_digits('"TR"0000'));
	pg_assert_same(4, pg_sheet_zero_digits('\T\R0000'));
	pg_assert_same(9, pg_sheet_zero_digits('00000-0000'));
	pg_assert_same(9, pg_sheet_zero_digits('000\-00\-0000'));

	foreach (array('', 'General', '0', '0.00', '#,##0', '000.0', '00000;-00000', '[Red]0000', 'dd.mm.yyyy', '@', '0%', '00E+00', '# ?/?') as $code) {
		pg_assert_same(0, pg_sheet_zero_digits($code), $code);
	}

	pg_assert_same(array('t' => 's', 'v' => '06100'), pg_sheet_zero_pad(array('t' => 'n', 'v' => '6100'), 5));
	pg_assert_same(array('t' => 's', 'v' => '-0042'), pg_sheet_zero_pad(array('t' => 'n', 'v' => '-42'), 4));
	pg_assert_same(array('t' => 'n', 'v' => '61000'), pg_sheet_zero_pad(array('t' => 'n', 'v' => '61000'), 5), 'no zero to add');
	pg_assert_same(array('t' => 'n', 'v' => '12.5'), pg_sheet_zero_pad(array('t' => 'n', 'v' => '12.5'), 5), 'not a whole number');
	pg_assert_same(array('t' => 'd', 'v' => '46343'), pg_sheet_zero_pad(array('t' => 'd', 'v' => '46343'), 11), 'a date');
	pg_assert_same(null, pg_sheet_zero_pad(null, 5));
}

// A phone, post code or tax ID typed as a number under a format of zeros is
// read as the sheet shows it; every other format reads as before.
function test_sheet_read_xlsx_keeps_a_formats_leading_zeros()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$cells = array(
		'<c r="A1" s="1"><v>5321234567</v></c>',
		'<c r="B1" s="2"><v>123</v></c>',
		'<c r="C1" s="1"><v>12345678901</v></c>',
		'<c r="D1" s="0"><v>6100</v></c>',
		'<c r="E1" s="3"><v>5</v></c>',
		'<c r="F1" s="4"><v>46343</v></c>',
		'<c r="G1" s="1"><v>12.5</v></c>',
		'<c r="H1" s="5"><v>7</v></c>',
		'<c r="I1" s="1" t="s"><v>0</v></c>',
		'<c r="J1" s="6"><v>6100</v></c>',
	);
	$path = sheet_read_test_xlsx_styled('<row r="1">' . implode('', $cells) . '</row>',
		array(164 => '00000000000', 165 => '"TR"0000', 166 => '0.00', 167 => 'dd.mm.yyyy', 168 => '00000;[Red]-00000'),
		array(0, 164, 165, 166, 167, 1, 168));
	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);

	pg_assert_same('', $error);
	pg_assert_same(array(
		array('s', '05321234567'),
		array('s', '0123'),
		array('n', '12345678901'),
		array('n', '6100'),
		array('n', '5'),
		array('d', '46343'),
		array('n', '12.5'),
		array('n', '7'),
		array('s', 'text'),
		array('n', '6100'),
	), sheet_read_test_pairs($rows[1]));
}

function test_sheet_read_ods_keeps_min_integer_digits()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$styles = '<office:automatic-styles>'
		. '<number:number-style style:name="N1"><number:number number:decimal-places="0" number:min-decimal-places="0" number:min-integer-digits="11"/></number:number-style>'
		. '<number:number-style style:name="N2"><number:text>TR</number:text><number:number number:decimal-places="0" number:min-integer-digits="4"/></number:number-style>'
		. '<number:number-style style:name="N3"><number:number number:decimal-places="2" number:min-integer-digits="3"/></number:number-style>'
		. '<number:number-style style:name="N4"><number:number number:decimal-places="0" number:min-integer-digits="5" number:grouping="true"/></number:number-style>'
		. '<number:number-style style:name="N5"><number:number number:decimal-places="0" number:min-integer-digits="5"/></number:number-style>'
		. '<style:style style:name="ce1" style:family="table-cell" style:parent-style-name="Default" style:data-style-name="N1"/>'
		. '<style:style style:name="ce2" style:family="table-cell" style:data-style-name="N2"/>'
		. '<style:style style:name="ce3" style:family="table-cell" style:data-style-name="N3"/>'
		. '<style:style style:name="ce4" style:family="table-cell" style:data-style-name="N4"/>'
		. '<style:style style:name="ce5" style:family="table-cell" style:data-style-name="N5"/>'
		. '<style:style style:name="ce6" style:family="table-cell"/>'
		. '</office:automatic-styles>';
	// Column F takes N5 from its column; a row's own default comes before it.
	$columns = '<table:table-column table:number-columns-repeated="5" table:default-cell-style-name="Default"/>'
		. '<table:table-column table:default-cell-style-name="ce5"/>';
	$float = function ($value, $style = '') {
		return '<table:table-cell' . (($style !== '') ? ' table:style-name="' . $style . '"' : '') . ' office:value-type="float" office:value="' . $value . '"><text:p>x</text:p></table:table-cell>';
	};
	$rows = '<table:table-row>' . $float('5321234567', 'ce1') . $float('123', 'ce2') . $float('5', 'ce3') . $float('61', 'ce4') . $float('6100') . $float('6100') . '</table:table-row>'
		. '<table:table-row>' . $float('12.5', 'ce1') . '<table:table-cell table:style-name="ce1" office:value-type="date" office:date-value="2026-11-17"><text:p>x</text:p></table:table-cell>'
		. '<table:table-cell table:style-name="ce1" office:value-type="percentage" office:value="5"><text:p>x</text:p></table:table-cell>'
		. $float('9', 'ce6') . '<table:table-cell table:number-columns-repeated="1"/>' . $float('42', 'ce6') . '</table:table-row>'
		. '<table:table-row table:default-cell-style-name="ce2"><table:table-cell table:number-columns-repeated="5"/>' . $float('42') . '</table:table-row>';
	$path = sheet_read_test_zip(array(
		'mimetype' => 'application/vnd.oasis.opendocument.spreadsheet',
		'content.xml' => '<?xml version="1.0" encoding="UTF-8"?><office:document-content'
			. ' xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
			. ' xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0"'
			. ' xmlns:number="urn:oasis:names:tc:opendocument:xmlns:datastyle:1.0"'
			. ' xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"'
			. ' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" office:version="1.2">'
			. $styles . '<office:body><office:spreadsheet><table:table table:name="One">' . $columns . $rows . '</table:table>'
			. '</office:spreadsheet></office:body></office:document-content>',
	), 'ods');
	list($read, $error) = sheet_read_test_all($path, 'ods');
	unlink($path);

	pg_assert_same('', $error);
	pg_assert_same(array(array('s', '05321234567'), array('s', '0123'), array('n', '5'), array('n', '61'), array('n', '6100'), array('s', '06100')), sheet_read_test_pairs($read[1]), 'by the cell, by the column');
	pg_assert_same(array(array('n', '12.5'), array('d', '46343'), array('n', '5'), array('n', '9'), null, array('n', '42')), sheet_read_test_pairs($read[2]), 'other values and styles as before');
	pg_assert_same(array(null, null, null, null, null, array('s', '0042')), sheet_read_test_pairs($read[3]), 'the row default before the column');
}

// A time alone is a fraction of a day (10:30 is 0.4375) in a workbook
// counting from 1900. One counting from 1904 (old Mac files) had the 1,462
// days between the two counts added to it as well, so the same time read as
// 1904-01-01 10:30:00 instead of 1899-12-30 10:30:00.
function test_sheet_read_a_time_alone_in_a_1904_workbook()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$path = sheet_read_test_xlsx_styled('<row r="1"><c r="A1" s="1"><v>0.4375</v></c><c r="B1" s="2"><v>45000.5</v></c></row>',
		array(164 => 'hh:mm', 165 => 'dd.mm.yyyy hh:mm'), array(0, 164, 165));
	$zip = new ZipArchive();
	$zip->open($path);
	$zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><workbookPr date1904="1"/><sheets><sheet name="S" sheetId="1" r:id="rId1"/></sheets></workbook>');
	$zip->close();
	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);

	pg_assert_same('', $error);
	pg_assert_same(array(array('d', '0.4375'), array('d', '46462.5')), sheet_read_test_pairs($rows[1]), '.xlsx');
}

// Excel's 1900 count takes 1900 for a leap year: day 1 is 1900-01-01 and
// day 60 the 29 February that never was, so a day count before 61 is one
// day later than the count from 30 December 1899 makes it. The reader gave
// 1899-12-31 for Excel's 1900-01-01 and 1900-02-27 for its 1900-02-28.
function test_sheet_read_dates_before_march_1900()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$path = sheet_read_test_xlsx_styled('<row r="1"><c r="A1" s="1"><v>1</v></c><c r="B1" s="1"><v>59</v></c><c r="C1" s="1"><v>61</v></c><c r="D1" s="1"><v>0.5</v></c><c r="E1" s="1"><v>32.25</v></c></row>',
		array(), array(0, 14));
	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);

	pg_assert_same('', $error);
	pg_assert_same(array('1900-01-01', '1900-02-28', '1900-03-01', '1899-12-30 12:00:00', '1900-02-01 06:00:00'), array_map('pg_sheet_cell_text', $rows[1]), '.xlsx');
}

// The row element's r attribute is optional (ECMA-376); a writer leaving it
// out still names each cell (A3), and leaves empty rows out. The row was
// taken for the one after the last, so the rows after a gap moved up, and
// the importers' CSV lost its empty lines; PHPExcel placed a cell by its own
// reference.
function test_sheet_read_xlsx_row_without_its_number()
{
	$path = sheet_read_test_xlsx('<row><c r="A1" t="s"><v>0</v></c></row>'
		. '<row><c r="A3"><v>3</v></c><c r="B3"><v>4</v></c></row>'
		. '<row><c><v>5</v></c></row>'
		. '<row r="7"><c r="A7"><v>7</v></c></row>'
		. '<row><c r="B9"><v>9</v></c></row>', array('Head'));
	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(array(1, 3, 4, 7, 9), array_keys($rows), 'each row where its cells say');
	pg_assert_same(array(null, array('t' => 'n', 'v' => '9')), $rows[9], 'a cell in its column');
}

// A row number no spreadsheet application writes (Excel stops at 1,048,576,
// LibreOffice's largest sheets at 16,777,216) is a damaged file, as a cell
// past column ZZZ is. A 300-byte .xlsx whose second row said r="2000000000"
// had the import write two billion empty lines into its CSV.
function test_sheet_read_xlsx_refuses_a_row_past_any_sheet()
{
	foreach (array('2000000000', '16777217', '0', '-3') as $given) {
		$path = sheet_read_test_xlsx('<row r="1"><c r="A1"><v>1</v></c></row><row r="' . $given . '"><c><v>2</v></c></row>');
		list($rows, $error) = sheet_read_test_all($path, 'xlsx');
		unlink($path);

		pg_assert_same('read', $error, 'row ' . $given . ' refused');
	}

	$path = sheet_read_test_xlsx('<row r="1"><c r="A1"><v>1</v></c></row><row r="16777216"><c><v>2</v></c></row>');
	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);

	pg_assert_same('', $error, 'the last row is read');
	pg_assert_same(array(1, 16777216), array_keys($rows), 'both rows');
}

// -- a number as the sheet holds it, a workbook by its content --------------

// Excel writes a formula's result with 17 significant digits (=B2*1.18 as
// 117.99999999999999, 0.03 as 2.9999999999999999E-2), past the 15 it keeps
// and shows; the importers took that text into the record. A number is
// given to 15 significant digits, as an .xls number is; a whole number and
// one of 15 digits or fewer stay as the file writes them.
function test_sheet_read_numbers_keep_fifteen_significant_digits()
{
	$given = array(
		'117.99999999999999' => '118',
		'2.9999999999999999E-2' => '0.03',
		'0.30000000000000004' => '0.3',
		'1234567.8901234567' => '1234567.89012346',
		'-19.989999999999998' => '-19.99',
		'12.5' => '12.5',
		'0.0000001' => '0.0000001',
		'123456789012345.6' => '123456789012346',
		'1234567890123456789' => '1234567890123456789',
		'2500000000000000' => '2500000000000000',
		'1.5E+20' => '1.5E+20',
		'0.000012345678901234567' => '0.000012345678901234567',
		// Small figures, which the importers read no exponent of.
		'1.2E-2' => '0.012',
		'4.0000000000000003E-5' => '0.00004',
		'-2.5E-3' => '-0.0025',
		'12.5e-1' => '1.25',
		'0E-3' => '0',
		'1E-300' => '1E-300',
	);

	$cells = '';
	$ods_cells = '';
	$column = 0;

	foreach (array_keys($given) as $value) {
		$cells .= '<c r="' . pg_office_xlsx_column_name($column++) . '1"><v>' . $value . '</v></c>';
		$ods_cells .= '<table:table-cell office:value-type="float" office:value="' . $value . '"><text:p>x</text:p></table:table-cell>';
	}

	$xlsx = sheet_read_test_xlsx('<row r="1">' . $cells . '</row>');
	$ods = sheet_read_test_ods('<table:table-row>' . $ods_cells . '</table:table-row>');

	foreach (array('xlsx' => $xlsx, 'ods' => $ods) as $kind => $path) {
		list($rows, $error) = sheet_read_test_all($path, $kind);
		unlink($path);

		pg_assert_same('', $error, $kind . ' read');
		$index = 0;

		foreach ($given as $value => $expected) {
			pg_assert_same(array('t' => 'n', 'v' => $expected), $rows[1][$index++], $kind . ' ' . $value);
		}
	}

	pg_assert_same('1234567.89012346', pg_sheet_number_text('1234567.8901234567'), 'the helper');
	pg_assert_same('abc', pg_sheet_number_text('abc'), 'not a number');
}

// A workbook whose name says another format than its bytes (a bank's .xls
// that is a .xlsx inside, an .ods saved as .xlsx, an .xls named .xlsx) is
// read by its content: before, every importer that goes by the name said
// "The file could not be read." The sheet names follow the same reader.
function test_sheet_read_a_workbook_by_its_content()
{
	$dir = sys_get_temp_dir() . '/pg_sheet_kind_' . bin2hex(random_bytes(4));
	mkdir($dir);

	$xlsx = sheet_read_test_xlsx('<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1"><v>7</v></c></row>', array('Tarih'));
	$ods = sheet_read_test_ods('<table:table-row><table:table-cell office:value-type="string"><text:p>Tarih</text:p></table:table-cell><table:table-cell office:value-type="float" office:value="7"><text:p>7</text:p></table:table-cell></table:table-row>');
	copy($xlsx, $dir . '/statement.xls');
	copy($ods, $dir . '/book.xlsx');
	copy(dirname(__FILE__) . '/fixtures/sheet_read/book.xls', $dir . '/old.xlsx');
	copy($ods, $dir . '/book.xls');
	unlink($xlsx);
	unlink($ods);

	$expected = array(1 => array(array('t' => 's', 'v' => 'Tarih'), array('t' => 'n', 'v' => '7')));

	foreach (array('statement.xls', 'book.xlsx', 'book.xls') as $name) {
		list($rows, $error) = sheet_read_test_all($dir . '/' . $name, pg_sheet_kind($name));
		pg_assert_same('', $error, $name . ' read by its content');
		pg_assert_same($expected, $rows, $name . ' rows');
	}

	list($rows, $error) = sheet_read_test_all($dir . '/old.xlsx', 'xlsx');
	list($real, $real_error) = sheet_read_test_all(dirname(__FILE__) . '/fixtures/sheet_read/book.xls', 'xls');
	pg_assert_same('', $error, 'an .xls named .xlsx is read');
	pg_assert_same($real, $rows, 'as the .xls itself');

	pg_assert_same(array('S'), pg_sheet_names($dir . '/statement.xls', 'xls', $names_error), 'names of a .xlsx named .xls');
	pg_assert_same(array('One', 'Two'), pg_sheet_names($dir . '/book.xlsx', 'xlsx', $names_error), 'names of an .ods named .xlsx');

	// What the content cannot name keeps the name's reader, which refuses it.
	file_put_contents($dir . '/text.xls', "Tarih\tTutar\n");
	list($rows, $error) = sheet_read_test_all($dir . '/text.xls', 'xls');
	pg_assert_same('read', $error, 'text named .xls');
	pg_assert_same('', pg_sheet_file_kind($dir . '/text.xls', ''), 'an unknown name stays unknown');

	foreach (glob($dir . '/*') as $file) {
		unlink($file);
	}

	rmdir($dir);
}

// A race's results are times without a day. Written out for the importers
// they stood on 30 December 1899, and a text field took that date with them;
// an elapsed time over a day became a day in 1900.
function test_sheet_read_a_time_alone_for_the_importers()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');

	$second = 1 / 86400;
	$cell = function ($column, $style, $seconds) use ($second) {
		return '<c r="' . $column . '1" s="' . $style . '"><v>' . pg_sheet_float_text($seconds * $second) . '</v></c>';
	};
	$path = sheet_read_test_xlsx_styled('<row r="1">' . $cell('A', 1, 7147) . $cell('B', 2, 3547) . $cell('C', 3, 94203) . $cell('D', 1, 94203) . $cell('E', 4, 0) . '<c r="F1" s="5"><v>46343.4375</v></c><c r="G1" s="5"><v>46343</v></c></row>',
		array(164 => '[h]:mm:ss', 165 => 'yyyy-mm-dd hh:mm'), array(0, 46, 45, 164, 21, 165));
	list($rows, $error) = sheet_read_test_all($path, 'xlsx');
	unlink($path);

	pg_assert_same('', $error);
	pg_assert_same(array('01:59:07', '00:59:07', '26:10:03', '26:10:03', '00:00:00', '2026-11-17 10:30:00', '2026-11-17'),
		array_map('pg_sheet_import_cell_text', $rows[1]), 'half marathon, 10 km, over a day, midnight, a real date');
	pg_assert_same('1899-12-30 01:59:07', pg_sheet_cell_text($rows[1][0]), 'the product import keeps its own text');
	pg_assert_same('23:59:59', pg_sheet_import_cell_text(array('t' => 'd', 'v' => '0.999999')), 'no hour 24');
	pg_assert_same('', pg_sheet_import_cell_text(null));
	pg_assert_same('5', pg_sheet_import_cell_text(array('t' => 'n', 'v' => '5')));
	pg_assert_same('01:59', pg_import_cell_time('01:59:07'), 'a form\'s time field reads it');
}

// An elapsed time is not moved by the days-from-1904 count.
function test_sheet_read_an_elapsed_time_is_no_day()
{
	$parts = array('v' => '1.0903125');

	pg_assert_same('26:10:03', pg_sheet_import_cell_text(pg_sheet_xlsx_cell('', $parts, array(), 'hours_s', true)), 'counted from 1904');
	pg_assert_same('1904-01-02 02:10:03', pg_sheet_import_cell_text(pg_sheet_xlsx_cell('', $parts, array(), 'date', true)), 'a date is still one');
}
