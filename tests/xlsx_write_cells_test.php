<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the cells of the shared xlsx writer (includes/fn/xlsx_write.php) that
 * made Excel refuse or repair a workbook: bytes that are no UTF-8, the
 * non-characters U+FFFE and U+FFFF, a text over 32,767 characters and a
 * number that is not finite. Also the report workbooks' dates, written as
 * date cells rather than text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// True when the XML fragment is well formed, as Excel's parser needs it.
function xlsx_write_cells_test_well_formed($fragment)
{
	$previous = libxml_use_internal_errors(true);
	$document = simplexml_load_string('<sheetData>' . $fragment . '</sheetData>');
	libxml_clear_errors();
	libxml_use_internal_errors($previous);

	return $document !== false;
}

// A value cut inside a letter (substr() of "ş") or an old Latin-1 row is no
// UTF-8: the sheet's XML was not well formed and Excel refused the file.
function test_xlsx_write_cells_text_that_is_no_utf8()
{
	$rows = pg_xlsx_sheet_rows(array(array("Kadık\xC3", "caf\xE9")), 1);

	pg_assert_true(xlsx_write_cells_test_well_formed($rows), 'the plain sheet stays well formed');
	pg_assert_true(xlsx_write_cells_test_well_formed(pg_xlsx_typed_cell('A1', array('t' => 's', 'v' => "Kadık\xC3"))), 'a typed cell stays well formed');
	pg_assert_true(preg_match('//u', pg_xlsx_xml("a\xC3b")) === 1, 'the XML text is UTF-8');
	pg_assert_true(strpos(pg_xlsx_sheet_title("Kadık\xC3"), '?') === false, 'a sheet name holds no question mark, a character Excel refuses there');
}

// U+FFFE and U+FFFF are valid UTF-8 but no XML character.
function test_xlsx_write_cells_non_characters()
{
	pg_assert_same('ab', pg_xlsx_xml("a\xEF\xBF\xBEb\xEF\xBF\xBF"), 'both are dropped');
	pg_assert_true(xlsx_write_cells_test_well_formed(pg_xlsx_sheet_rows(array(array("x\xEF\xBF\xBF")), 1)), 'the sheet stays well formed');
	pg_assert_same("ş\t\n", pg_xlsx_xml("ş\t\n"), 'letters, a tab and a line break stay');
}

// Excel holds at most 32,767 characters in a cell and repairs the file
// otherwise, dropping the cell.
function test_xlsx_write_cells_text_over_the_cell_limit()
{
	$long = str_repeat('ş', 32770);
	$text = function ($xml) {
		return preg_match('#<t xml:space="preserve">(.*)</t>#s', $xml, $match) ? $match[1] : '';
	};

	pg_assert_same(32767, mb_strlen($text(pg_xlsx_sheet_rows(array(array($long)), 1)), 'UTF-8'), 'a plain sheet cell');
	pg_assert_same(32767, mb_strlen($text(pg_xlsx_typed_cell('A1', array('t' => 's', 'v' => $long))), 'UTF-8'), 'a typed cell');
	pg_assert_same(32767, mb_strlen(html_entity_decode($text(pg_xlsx_sheet_rows(array(array(str_repeat('&', 40000))), 1)), ENT_QUOTES, 'UTF-8'), 'UTF-8'), 'counted before escaping');
	pg_assert_same(10, mb_strlen($text(pg_xlsx_sheet_rows(array(array('ğüşiöçĞÜŞİ')), 1)), 'UTF-8'), 'a short text stays whole');
}

// NAN and INF became <v>nan</v> and <v>inf</v>, no number to Excel.
function test_xlsx_write_cells_number_that_is_not_finite()
{
	$rows = pg_xlsx_sheet_rows(array(array(NAN, INF, -INF, array('money' => NAN), 2.5)), 1);

	pg_assert_true(stripos($rows, '<v>nan</v>') === false && stripos($rows, '<v>inf</v>') === false && stripos($rows, '<v>-inf</v>') === false, 'no number cell that is no number');
	pg_assert_true(strpos($rows, '<c r="E1"><v>2.5</v></c>') !== false, 'a finite number stays a number');
	pg_assert_true(strpos($rows, '<t xml:space="preserve">NAN</t>') !== false && strpos($rows, '<t xml:space="preserve">-INF</t>') !== false, 'written as text');
	pg_assert_true(strpos(pg_xlsx_sheet_rows(array(array(array('money' => INF))), 1), '<t xml:space="preserve">INF</t>') !== false, 'money too');
}

// The survey results' Comments sheet wrote when an answer came as text,
// which Excel neither sorts nor filters as a date.
function test_xlsx_write_cells_survey_comment_date()
{
	$rows = pg_feedback_report_sheet(array('Answered', 'Score'), array(array(array('date' => '2026-12-01 14:30'), 9)));

	pg_assert_same(array('t' => 'd', 'v' => pg_xlsx_number_text(pg_xlsx_date_serial('2026-12-01 14:30')), 'f' => 'datetime'), $rows[2][0], 'a date and time cell');
	pg_assert_same(array('t' => 'n', 'v' => '9'), $rows[2][1], 'the score stays a number');
	pg_assert_true(strpos(pg_xlsx_typed_cell('A2', $rows[2][0]), ' s="2"') !== false, 'written in the date and time format');
}

// The volunteer report's Weeks sheet wrote each week's Monday as text.
function test_xlsx_write_cells_volunteer_week_date()
{
	$report = array(
		'weeks' => array('2026-11-09' => array('needed' => 2, 'filled' => 1, 'no_show' => 0, 'late' => 0, 'minutes' => 60)),
		'roles' => array(),
		'volunteers' => array(),
		'total' => array('needed' => 2, 'filled' => 1, 'no_show' => 0, 'late' => 0, 'minutes' => 60),
	);
	$sheets = pg_volunteer_report_sheets($report, array('active' => 1, 'left' => 0), array('from' => '2026-11-09', 'to' => '2026-11-15'), array());

	pg_assert_same(array('t' => 'd', 'v' => (string) pg_xlsx_date_serial('2026-11-09')), $sheets[1]['rows'][2][0], 'a date cell');
	pg_assert_same(array('t' => 'n', 'v' => '2'), $sheets[1]['rows'][2][1], 'the figures stay numbers');
}
