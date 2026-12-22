<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the cells of the shared xlsx writer (includes/fn/xlsx_write.php) that
 * made Excel refuse or repair a workbook: bytes that are no UTF-8, the
 * non-characters U+FFFE and U+FFFF, a text over 32,767 characters and a
 * number that is not finite. Also the report workbooks' dates, written as
 * date cells rather than text, and the days Excel counts its own way or has
 * no number for (before March 1900).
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

// The rows of a one-sheet workbook as the importers' reader gives them.
function xlsx_write_cells_test_read($path)
{
	$error = '';
	$rows = array();

	foreach (pg_sheet_rows($path, 'xlsx', $error, 0) as $cells) {
		$rows[] = array_map('pg_sheet_cell_text', $cells);
	}

	pg_assert_same('', $error, 'the workbook is read');

	return $rows;
}

// Excel has no number for a day before 1900 and counts a 29 February 1900
// that never was: 1890-05-06 was written as the number of 1909-08-25.
function test_xlsx_write_cells_old_dates_read_back()
{
	pg_assert_same(null, pg_xlsx_date_serial('1890-05-06'), 'no number before 1900');
	pg_assert_same(null, pg_xlsx_date_serial('1899-12-31 23:59'), 'nor with a time');
	pg_assert_same(1, pg_xlsx_date_serial('1900-01-01'), "Excel's day 1");
	pg_assert_same(1.5, pg_xlsx_date_serial('1900-01-01 12:00'), 'its noon');
	pg_assert_same(59, pg_xlsx_date_serial('1900-02-28'), "Excel's day 59");
	pg_assert_same(61, pg_xlsx_date_serial('1900-03-01'), "Excel's day 61");

	if (!class_exists('ZipArchive')) {
		return;
	}

	$days = array('1890-05-06', '1899-12-31', '1900-01-01', '1900-02-28', '1900-03-01', date('Y-m-d'), '1890-05-06 10:30:00', '1900-01-01 10:30:00', date('Y-m-d') . ' 10:30:00');
	$expected = array_map(function ($day) {
		return array($day);
	}, $days);
	$path = tempnam(sys_get_temp_dir(), 'pgxd');

	$rows = array_map(function ($day) {
		return array(array('date' => $day));
	}, $days);
	pg_assert_true(pg_xlsx_write_plain(array('Day'), $rows, $path, 'Days'), 'the plain sheet is written');
	pg_assert_same(array_merge(array(array('Day')), $expected), xlsx_write_cells_test_read($path), 'the plain sheet');

	pg_assert_true(pg_xlsx_write_layout(array('first_row' => 1, 'columns' => 1), $rows, $path), 'the laid out sheet is written');
	pg_assert_same($expected, xlsx_write_cells_test_read($path), 'the laid out sheet');

	pg_assert_true(pg_xlsx_write_book(array(array('name' => 'Days')), function () use ($days) {
		foreach ($days as $index => $day) {
			yield $index + 1 => array(pg_xlsx_date_cell($day));
		}
	}, $path), 'the typed sheet is written');
	pg_assert_same($expected, xlsx_write_cells_test_read($path), 'the typed sheet');

	@unlink($path);
}

// A cell the reader gave is written back as the number it was read from: a
// copy of an .xls moved each day before March 1900 one day on.
function test_xlsx_write_cells_reader_day_keeps_its_number()
{
	foreach (array('1', '1.5', '59', '61', '46335', '46335.25', '0.5') as $number) {
		$cell = array('t' => 'd', 'v' => pg_sheet_excel_serial($number));

		pg_assert_true(strpos(pg_xlsx_typed_cell('A1', $cell), '<v>' . $number . '</v>') !== false, $number);
	}
}

function test_xlsx_write_cells_date_cell()
{
	pg_assert_same(array('t' => 'd', 'v' => '46335'), pg_xlsx_date_cell('2026-11-09'), 'a day');
	pg_assert_same(array('t' => 'd', 'v' => '46335', 'f' => 'datetime'), pg_xlsx_date_cell('2026-11-09 00:00:00'), 'a midnight keeps its time format');
	pg_assert_same(array('t' => 's', 'v' => '1890-05-06'), pg_xlsx_date_cell('1890-05-06'), 'a day with no number is text');
	pg_assert_same(null, pg_xlsx_date_cell(''), 'no date, no cell');
	pg_assert_same(null, pg_xlsx_date_cell('0000-00-00'), 'an unset date, no cell');
}

// One old date in a report or a list stays in its own cell; the other dates
// of the column are date cells.
function test_xlsx_write_cells_old_date_keeps_to_its_cell()
{
	$week = array('needed' => 2, 'filled' => 1, 'no_show' => 0, 'late' => 0, 'minutes' => 60);
	$sheets = pg_volunteer_report_sheets(array(
		'weeks' => array('1899-12-25' => $week, '2026-11-09' => $week),
		'roles' => array(),
		'volunteers' => array(),
		'total' => $week,
	), array('active' => 1, 'left' => 0), array('from' => '1899-12-25', 'to' => '2026-11-15'), array());

	pg_assert_same(array('t' => 's', 'v' => '1899-12-25'), $sheets[1]['rows'][2][0], 'the old week as text');
	pg_assert_same(array('t' => 'd', 'v' => '46335'), $sheets[1]['rows'][3][0], 'the other week a date');
}
