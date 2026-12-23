<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the days of early 1900 in a workbook as the product import
 * (import_products_f.php) and the file preview (includes/fn/office.php) read
 * them. Excel takes 1900 for a leap year, so its days 1 to 59 are a day
 * later than a count from 30 December 1899 makes them: both readers gave
 * 1899-12-31 for its 1900-01-01.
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

/**
 * A .xlsx of one row of date cells (style 1: a day, style 2: a time of day).
 *
 * @param string[] $days     day counts shown as a day
 * @param string[] $times    day counts shown as a time of day
 * @param bool     $date1904 the workbook counts its days from 1904
 * @return string its path
 */
function xlsx_early_1900_dates_test_book($days, $times = array(), $date1904 = false)
{
	$main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$package = 'http://schemas.openxmlformats.org/package/2006/relationships';
	$head = '<?xml version="1.0" encoding="UTF-8"?>';
	$cells = '';

	foreach ($days as $day) {
		$cells .= '<c s="1"><v>' . $day . '</v></c>';
	}

	foreach ($times as $time) {
		$cells .= '<c s="2"><v>' . $time . '</v></c>';
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_early_1900_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
	$zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
	$zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="' . $package . '"><Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
	$zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="' . $main . '" xmlns:r="' . $office . '"><workbookPr' . ($date1904 ? ' date1904="1"' : '') . '/><sheets><sheet name="S" sheetId="1" r:id="rId1"/></sheets></workbook>');
	$zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="' . $package . '"><Relationship Id="rId1" Type="' . $office . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $office . '/styles" Target="styles.xml"/></Relationships>');
	$zip->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="' . $main . '"><cellXfs count="3"><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="20"/></cellXfs></styleSheet>');
	$zip->addFromString('xl/worksheets/sheet1.xml', $head . '<worksheet xmlns="' . $main . '"><sheetData><row r="1">' . $cells . '</row></sheetData></worksheet>');
	$zip->close();

	return $path;
}

/**
 * An .ods of one row of dates, written as dates.
 *
 * @param string[] $dates
 * @return string its path
 */
function xlsx_early_1900_dates_test_ods($dates)
{
	$cells = '';

	foreach ($dates as $date) {
		$cells .= '<table:table-cell office:value-type="date" office:date-value="' . $date . '"><text:p>' . $date . '</text:p></table:table-cell>';
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_early_1900_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
	$zip->addFromString('mimetype', 'application/vnd.oasis.opendocument.spreadsheet');
	$zip->addFromString('content.xml', '<?xml version="1.0" encoding="UTF-8"?><office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" office:version="1.2"><office:body><office:spreadsheet><table:table table:name="S"><table:table-row>' . $cells . '</table:table-row></table:table></office:spreadsheet></office:body></office:document-content>');
	$zip->close();

	return $path;
}

/**
 * The first row the product import makes of a file, or its error.
 *
 * @param string $path
 * @param string $name
 * @return array|string
 */
function xlsx_early_1900_dates_test_import($path, $name)
{
	$error = '';
	$csv = pg_products_import_to_csv($path, $name, $error);

	if ($csv === '') {
		return $error;
	}

	$handle = fopen($csv, 'r');
	$row = pg_products_import_read_row($handle, ',');
	fclose($handle);
	unlink($csv);

	return $row;
}

/**
 * The first row the preview draws of a read workbook, or its error.
 *
 * @param array $book
 * @return array|string
 */
function xlsx_early_1900_dates_test_shown($book)
{
	return isset($book['sheets'][0]['rows'][0]['cells']) ? $book['sheets'][0]['rows'][0]['cells'] : (string) $book['error'];
}

// Day 60, Excel's 29 February 1900, is no day of the calendar: it reads as
// the 28th, the last day of that February, as in the importers' sheet reader.
function test_xlsx_early_1900_dates_as_excel_shows_them()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$path = xlsx_early_1900_dates_test_book(array('1', '32.25', '59', '60', '61', '46378'), array('0.4375'));
	$import = xlsx_early_1900_dates_test_import($path, 'dates.xlsx');
	$shown = xlsx_early_1900_dates_test_shown(pg_office_xlsx_read($path));
	$reader = array();
	$error = '';

	foreach (pg_sheet_rows($path, 'xlsx', $error) as $row) {
		$reader = array_map('pg_sheet_cell_text', $row);
	}

	unlink($path);

	$want = array('1900-01-01', '1900-02-01 06:00:00', '1900-02-28', '1900-02-28', '1900-03-01', '2026-12-22', '1899-12-30 10:30:00');

	pg_assert_same($want, $import, 'the product import');
	pg_assert_same($want, $reader, 'as the sheet reader');
	pg_assert_same(array('1900-01-01', '1900-02-01 06:00', '1900-02-28', '1900-02-28', '1900-03-01', '2026-12-22', '10:30'), $shown, 'the preview');
}

// A workbook counting from 1904 has no day that never was, so none of its
// days is moved by one: each is 1,462 days before the same date's count from
// 1900. A time alone, under one day, stays as it is.
function test_xlsx_early_1900_dates_of_a_1904_workbook()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$path = xlsx_early_1900_dates_test_book(array('1', '59', '60', '44916', '44916.25', '46378'), array('0.4375'), true);
	$import = xlsx_early_1900_dates_test_import($path, 'dates.xlsx');
	$shown = xlsx_early_1900_dates_test_shown(pg_office_xlsx_read($path));
	$reader = array();
	$error = '';

	foreach (pg_sheet_rows($path, 'xlsx', $error) as $row) {
		$reader = array_map('pg_sheet_cell_text', $row);
	}

	unlink($path);

	$want = array('1904-01-02', '1904-02-29', '1904-03-01', '2026-12-22', '2026-12-22 06:00:00', '2030-12-23', '1899-12-30 10:30:00');

	pg_assert_same($want, $import, 'the product import');
	pg_assert_same($want, $reader, 'as the sheet reader');
	pg_assert_same(array('1904-01-02', '1904-02-29', '1904-03-01', '2026-12-22', '2026-12-22 06:00', '2030-12-23', '10:30'), $shown, 'the preview');
}

// An .ods writes its dates as dates, and the sheet reader hands them on as
// day counts already right: they are not moved again.
function test_xlsx_early_1900_dates_leave_an_ods()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$dates = array('1899-12-31', '1900-01-01', '1900-02-28', '1900-03-01', '2026-12-22');
	$path = xlsx_early_1900_dates_test_ods($dates);
	$import = xlsx_early_1900_dates_test_import($path, 'dates.ods');
	$shown = xlsx_early_1900_dates_test_shown(pg_office_ods_read($path));
	unlink($path);

	pg_assert_same($dates, $import, 'the product import');
	pg_assert_same($dates, $shown, 'the preview');
}
