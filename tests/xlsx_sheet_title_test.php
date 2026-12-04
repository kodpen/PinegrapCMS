<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the sheet names of the shared xlsx writer (pg_xlsx_sheet_title(),
 * includes/fn/xlsx_write.php): Excel takes no name that starts or ends with
 * an apostrophe and reports the workbook as damaged, so a workflow table
 * named "'26 budget" or a copied .xls sheet named so lost its file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_xlsx_sheet_title_has_no_apostrophe_at_its_ends()
{
	pg_assert_same('26 budget', pg_xlsx_sheet_title("'26 budget"), 'a leading apostrophe');
	pg_assert_same('Sales', pg_xlsx_sheet_title("'Sales'"), 'apostrophes at both ends');
	pg_assert_same("Ali's list", pg_xlsx_sheet_title("Ali's list"), 'an apostrophe inside stays');
	pg_assert_same('Sheet1', pg_xlsx_sheet_title("''"), 'nothing left');
	pg_assert_same('Plan', pg_xlsx_sheet_title(" 'Plan' "), 'spaces around the apostrophes');
}

// Cut to 31 characters, the name does not end in an apostrophe either.
function test_xlsx_sheet_title_cut_does_not_end_in_an_apostrophe()
{
	$title = pg_xlsx_sheet_title(str_repeat('a', 30) . "'b");

	pg_assert_same(str_repeat('a', 30), $title, 'the cut name');
}

// A copy's suffix keeps a name Excel takes.
function test_xlsx_write_book_sheet_names_have_no_apostrophe_at_their_ends()
{
	$path = tempnam(sys_get_temp_dir(), 'pgt');
	$written = pg_xlsx_write_book(array(array('name' => "'Q1'"), array('name' => 'q1')), function ($index) {
		return array(1 => array(array('t' => 's', 'v' => 'x')));
	}, $path);
	$zip = new ZipArchive();
	$zip->open($path);
	$workbook = (string) $zip->getFromName('xl/workbook.xml');
	$zip->close();
	@unlink($path);

	pg_assert_true($written, 'written');
	pg_assert_contains('<sheet name="Q1" sheetId="1"', $workbook, 'first sheet');
	pg_assert_contains('<sheet name="q1 (2)" sheetId="2"', $workbook, 'second sheet keeps apart');
}
