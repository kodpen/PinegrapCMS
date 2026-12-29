<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one reader of a file's cells (includes/fn/import_cell.php) against the
 * two readers it took the place of, over a range of values: what the Data
 * tables' import and Import Submitted Forms read right is read the same, and
 * every value read otherwise is listed here with its reason.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

// The table import's date reader as it was: day first on every site.
function import_cell_test_old_table_date($text)
{
	$text = trim((string) $text);
	$time = '(?:[ T]([0-9]{1,2}):([0-9]{2})(?::[0-9]{2})?)?';

	if (preg_match('#^([0-9]{4})[-/]([0-9]{1,2})[-/]([0-9]{1,2})' . $time . '$#', $text, $parts)) {
		list($year, $month, $day) = array((int) $parts[1], (int) $parts[2], (int) $parts[3]);
	} elseif (preg_match('#^([0-9]{1,2})[./]([0-9]{1,2})[./]([0-9]{4})' . $time . '$#', $text, $parts)) {
		list($year, $month, $day) = array((int) $parts[3], (int) $parts[2], (int) $parts[1]);
	} else {
		return null;
	}

	if (!checkdate($month, $day, $year)) {
		return null;
	}

	$clock = '';

	if (isset($parts[4]) && ($parts[4] !== '')) {
		if (((int) $parts[4] > 23) || ((int) $parts[5] > 59)) {
			return null;
		}

		$clock = sprintf('%02d:%02d', (int) $parts[4], (int) $parts[5]);
	}

	return array('date' => sprintf('%04d-%02d-%02d', $year, $month, $day), 'time' => $clock);
}

// Import Submitted Forms' reader of the three date types as it was.
function import_cell_test_old_form_value($value, $type)
{
	$value = trim((string) $value);

	if ($value === '') {
		return '';
	}

	if ($type === 'date') {
		$date = pg_date_input_iso($value);
		return ($date !== '') ? $date : null;
	}

	if ($type === 'time') {
		return validate_time($value) ? (string) prepare_form_data_for_input($value, 'time') : null;
	}

	if (!preg_match('/^(\S+?)(?:T|\s+)(\d.*)$/u', $value, $parts)) {
		return null;
	}

	$date = pg_date_input_iso($parts[1]);

	if (($date === '') || !validate_time($parts[2])) {
		return null;
	}

	return $date . ' ' . prepare_form_data_for_input($parts[2], 'time');
}

// The table import's number reader as it was; $comma is the site's mark.
function import_cell_test_old_table_number($text, $comma)
{
	if (preg_match('/[.,]\s+[-+]?[0-9]/u', (string) $text)) {
		return null;
	}

	$text = str_replace(array(' ', "\xC2\xA0", "'"), '', trim((string) $text));

	if (!preg_match('/^[-+]?[0-9.,]+$/', $text) || !preg_match('/[0-9]/', $text)) {
		return null;
	}

	$last_dot = strrpos($text, '.');
	$last_comma = strrpos($text, ',');

	if (($last_dot !== false) && ($last_comma !== false)) {
		$mark = ($last_dot > $last_comma) ? '.' : ',';
		$text = str_replace(($mark === '.') ? ',' : '.', '', $text);
	} else {
		$mark = ($last_dot !== false) ? '.' : (($last_comma !== false) ? ',' : '');

		if (($mark !== '') && (substr_count($text, $mark) > 1)) {
			if (!preg_match('/^[-+]?[1-9][0-9]{0,2}(?:' . preg_quote($mark, '/') . '[0-9]{3})+$/', $text)) {
				return null;
			}

			$text = str_replace($mark, '', $text);
			$mark = '';
		} elseif (($mark !== '') && ($mark !== ($comma ? ',' : '.'))
			&& preg_match('/^[-+]?[1-9][0-9]{0,2}[.,][0-9]{3}$/', $text)) {
			$text = str_replace($mark, '', $text);
			$mark = '';
		}
	}

	$text = ltrim(($mark === ',') ? str_replace(',', '.', $text) : $text, '+');

	return preg_match('/^-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/', $text) ? $text : null;
}

// Dates in every way of writing, each day-month pair of three years' edges,
// with and without a time.
function import_cell_test_dates()
{
	$dates = array('', 'soon', '2026', '12.10', '1/2/26', '2026-13-01', '0000-01-01', '1.2.0000', '20261029', '2026-10/29');

	foreach (array('1899', '2024', '2026') as $year) {
		foreach (array(1, 2, 4, 12, 13) as $month) {
			foreach (array(1, 5, 12, 13, 29, 31) as $day) {
				foreach (array('%1$04d-%2$02d-%3$02d', '%1$04d-%2$d-%3$d', '%1$04d/%2$02d/%3$02d', '%3$02d.%2$02d.%1$04d', '%3$d/%2$d/%1$04d', '%3$d-%2$d-%1$04d', '%3$d,%2$d,%1$04d', '%3$d. %2$d. %1$04d') as $form) {
					$dates[] = sprintf($form, $year, $month, $day);
				}
			}
		}
	}

	return $dates;
}

function import_cell_test_times()
{
	return array('', ' 00:00', ' 00:00:00', ' 9:05', ' 14:30', 'T14:30', ' 14:30:15', '  14:30', ' 23:59', ' 24:00', ' 14:60', ' 14:30:75', ' 14', ' 5:05 PM', ' 12:00 AM', ' 13:00 PM', ' 5:05:09 PM +03', ' 5:05 PM CEST', ' 5:00 PM - 6:00 PM', ' noon');
}

// Every value of the range one reader and the other answer differently,
// as "import|kind of difference" => values. Run once for each date order.
function import_cell_test_differences()
{
	$found = array();
	$same = 0;
	$note = function ($import, $text, $old, $new) use (&$found, &$same) {
		if ($old === $new) {
			$same += ($old !== null) ? 1 : 0;
			return;
		}

		$found[$import . '|' . (($old === null) ? 'now read' : (($new === null) ? 'now refused' : 'read otherwise'))][] = $text;
	};

	foreach (import_cell_test_dates() as $date) {
		foreach (import_cell_test_times() as $time) {
			$text = $date . $time;
			$note('table', $text, import_cell_test_old_table_date($text), pg_import_cell_date($text));

			foreach (array('date', 'date and time') as $type) {
				$note($type, $text, import_cell_test_old_form_value($text, $type), pg_submitted_form_import_value($text, $type));
			}
		}
	}

	foreach (import_cell_test_times() as $time) {
		$note('time', $time, import_cell_test_old_form_value($time, 'time'), pg_submitted_form_import_value($time, 'time'));
	}

	return array('same' => $same, 'found' => $found);
}

// The comparison in a fresh PHP whose site writes dates in $order (a
// constant a test run cannot define twice), null when none can be started.
function import_cell_test_run($order)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || (($file = @tempnam(sys_get_temp_dir(), 'pgcell')) === false)) {
		return null;
	}

	file_put_contents($file, "<?php\n"
		. "define('PG_TEST_RUNNER', true);\ndefine('SOFTWARE_LANGUAGE', 'en');\ndefine('TIME_FORMAT', 'twenty_four_hours');\n"
		. "define('DATE_FORMAT', '" . $order . "');\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. 'require ' . var_export(__FILE__, true) . ";\n"
		. "echo json_encode(import_cell_test_differences());\n");

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines);
	@unlink($file);
	$result = json_decode(implode("\n", $lines), true);

	return is_array($result) ? $result : array('error' => implode("\n", $lines));
}

// The values of one kind of difference that $why does not explain.
function import_cell_test_unexplained($result, $kind, $why)
{
	return array_values(array_filter($result['found'][$kind] ?? array(), function ($text) use ($why) {
		return !preg_match($why, $text);
	}));
}

// The differences the form import has on every site.
function import_cell_test_check_form($result, $order)
{
	$allowed = array(
		// A year-first date with slashes, and a midnight after a date; in a
		// date and time field also a workbook's midnight, the day alone.
		'date|now read' => '#^\d{4}[-/]\d{1,2}[-/]\d{1,2}(?:$|[ T])|[ ]0?0:00(?::00)?$| 12:00 AM$#',
		'date and time|now read' => '#^\d{4}-\d{2}-\d{2}$|^\d{4}[-/]\d{1,2}/\d{1,2}[ T]|^ 00:00(?::00)?$#',
		// Two times are no time; the first was taken and the second lost.
		'date and time|now refused' => '# - 6:00 PM$#',
		'time|now refused' => '# - 6:00 PM$#',
	);

	foreach (array('date', 'date and time', 'time') as $type) {
		foreach (array('now read', 'now refused', 'read otherwise') as $kind) {
			pg_assert_same(array(), import_cell_test_unexplained($result, $type . '|' . $kind, $allowed[$type . '|' . $kind] ?? '/^(?!)/'), $order . ', a ' . $type . ' field, ' . $kind);
		}
	}
}

function test_import_cell_dates_day_first_site()
{
	$result = import_cell_test_run('day_month');

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same('', $result['error'] ?? '', 'the comparison ran');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_true($result['same'] > 2000, 'many values are read by both: ' . $result['same']);
	pg_assert_same(array(), $result['found']['table|read otherwise'] ?? array(), 'no date a table read is read as another');
	pg_assert_same(array(), import_cell_test_unexplained($result, 'table|now refused', '/ 14:30:75$/'), 'only a time with 75 seconds is refused');
	pg_assert_same(array(), import_cell_test_unexplained($result, 'table|now read', '/^\d+(?:-\d+-|,\d+,|\. \d+\. )\d{4}|(?:AM|PM)|  14:30/'), 'the form import\'s separators and 12-hour times');
	import_cell_test_check_form($result, 'day first');
}

function test_import_cell_dates_month_first_site()
{
	$result = import_cell_test_run('month_day');

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same('', $result['error'] ?? '', 'the comparison ran');

	if (isset($result['error'])) {
		return;
	}

	$day_and_month = '#^\d{1,2}[./]\d{1,2}[./]\d{4}#';
	pg_assert_same(array(), import_cell_test_unexplained($result, 'table|read otherwise', $day_and_month), 'only a date without its year first follows the site');
	pg_assert_same(array(), import_cell_test_unexplained($result, 'table|now refused', '#^\d{1,2}[./]\d{1,2}[./]\d{4}| 14:30:75$#'), 'and only such a date is refused');
	pg_assert_true(in_array('5/4/2026', $result['found']['table|read otherwise'], true), '5/4/2026 is 4 May');
	pg_assert_true(in_array('29.01.2026', $result['found']['table|now refused'], true), 'there is no month 29');
	import_cell_test_check_form($result, 'month first');
}

// A workbook's cell formatted as a time reaches the importers on day 0.
function test_import_cell_time_of_a_workbook()
{
	$cell = pg_sheet_cell_text(array('t' => 'd', 'v' => (17 * 60 + 5) / 1440));

	pg_assert_same('1899-12-30 17:05:00', $cell, 'as the sheet reader writes it');
	pg_assert_same('17:05', pg_import_cell_time($cell));
	pg_assert_same('17:05', pg_submitted_form_import_value($cell, 'time'), 'a form\'s time field');
	pg_assert_same(null, pg_import_cell_time('2026-10-29 17:05:00'), 'a real day is no time');
}

function import_cell_test_numbers()
{
	$numbers = array('', ' ', '.', '-', '5.', '5,', '+.5', '-,5', '12a', '1.234, 2', '1, 2', '1 500', "1'500", "1\xC2\xA0500,25", '192.168.1.10', '1.2.3', '1.234.567', '1,234,567.8', '1.234.567,8', '0.250', '0,250', '1234.567', '1e5', str_repeat('9', 31));

	foreach (array('', '-', '+') as $sign) {
		foreach (array('0', '7', '12', '007', '999', '1234') as $whole) {
			foreach (array('', '5', '50', '500', '000', '1234') as $part) {
				foreach (($part === '') ? array('') : array('.', ',') as $mark) {
					$numbers[] = $sign . $whole . $mark . $part;
					$numbers[] = $sign . '1.' . str_pad($whole, 3, '0', STR_PAD_LEFT) . (($part === '') ? '' : ',' . $part);
					$numbers[] = $sign . '1,' . str_pad($whole, 3, '0', STR_PAD_LEFT) . (($part === '') ? '' : '.' . $part);
				}
			}
		}
	}

	return array_unique($numbers);
}

function test_import_cell_numbers_of_a_table_are_read_as_before()
{
	foreach (import_cell_test_numbers() as $text) {
		pg_assert_same(import_cell_test_old_table_number($text, true), pg_import_cell_number($text, '.'), 'decimal comma: "' . $text . '"');
		pg_assert_same(import_cell_test_old_table_number($text, false), pg_import_cell_number($text, ','), 'decimal point: "' . $text . '"');
	}
}

// A form's number field: a figure read before keeps its value, but for a
// comma that groups thousands on a site whose decimal mark is the point.
function test_import_cell_numbers_of_a_form_keep_their_value()
{
	foreach (import_cell_test_numbers() as $text) {
		$old = pg_coll_number_value($text);

		if ($old === null) {
			continue;
		}

		pg_assert_same($old, pg_submitted_form_import_number($text, true), 'decimal comma: "' . $text . '"');

		if (preg_match('/^[-+]?[1-9][0-9]{0,2},[0-9]{3}$/', $text)) {
			pg_assert_same(ltrim(str_replace(',', '', $text), '+'), pg_submitted_form_import_number($text, false), 'thousands: "' . $text . '"');
		} else {
			pg_assert_same($old, pg_submitted_form_import_number($text, false), 'decimal point: "' . $text . '"');
		}
	}

	foreach (array(true, false) as $comma) {
		pg_assert_same('1234.50', pg_submitted_form_import_number('1.234,50', $comma), 'thousands and decimals');
		pg_assert_same('1234.50', pg_submitted_form_import_number('1,234.50', $comma));
		pg_assert_same('1.234', pg_submitted_form_import_number('1.234', $comma), 'as the export and a workbook write 1.234');
		pg_assert_same(null, pg_submitted_form_import_number('about ten', $comma));
		pg_assert_same(null, pg_submitted_form_import_number('192.168.1.10', $comma));
	}
}

// Neither import keeps a reader of its own.
function test_import_cell_is_the_one_reader()
{
	$table = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

	pg_assert_contains('return pg_import_cell_date($text);', $table);
	pg_assert_contains('return pg_import_cell_number($text, ', $table);
	pg_assert_contains('pg_import_cell_date($value)', $form);
	pg_assert_contains('pg_import_cell_time($value)', $form);
	pg_assert_contains('pg_import_cell_number($text, ', $form);
	pg_assert_false(strpos($table . $form, 'checkdate('), 'a date is checked in the one reader');
}

// The sentence an import says before saving, and the example read as a cell,
// on a site of $order, in a fresh PHP; null when none can be started.
function import_cell_test_order_text($order, $language)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || (($file = @tempnam(sys_get_temp_dir(), 'pgcell')) === false)) {
		return null;
	}

	file_put_contents($file, "<?php\n"
		. "define('PG_TEST_RUNNER', true);\ndefine('SOFTWARE_LANGUAGE', '" . $language . "');\ndefine('TIME_FORMAT', 'twenty_four_hours');\n"
		. "define('DATE_FORMAT', '" . $order . "');\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php', true) . ";\n"
		. "echo json_encode(array(pg_import_cell_date_order_text(), pg_import_cell_date('05/04/2026')['date']));\n");

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines);
	@unlink($file);
	$result = json_decode(implode("\n", $lines), true);

	return is_array($result) ? $result : array(implode("\n", $lines), '');
}

function test_import_cell_says_the_date_order()
{
	$expected = array(
		array('day_month', 'en', 'Dates are read day first: 05/04/2026 is 5 April 2026.', '2026-04-05'),
		array('month_day', 'en', 'Dates are read month first: 05/04/2026 is 4 May 2026.', '2026-05-04'),
		array('day_month', 'tr', 'Tarihler önce gün olarak okunur: 05/04/2026, 5 Nisan 2026 demektir.', '2026-04-05'),
		array('month_day', 'tr', 'Tarihler önce ay olarak okunur: 05/04/2026, 4 Mayıs 2026 demektir.', '2026-05-04'),
	);

	foreach ($expected as $case) {
		$said = import_cell_test_order_text($case[0], $case[1]);

		if ($said === null) {
			pg_assert_true(true, 'PHP cannot be started again');
			return;
		}

		pg_assert_same(array($case[2], $case[3]), $said, $case[0] . ', ' . $case[1]);
	}
}

// The marks French and Swiss figures group thousands with, as a phone types
// the apostrophe and a page or a workbook prints the narrow space.
function test_import_cell_number_takes_the_typographic_thousands_marks()
{
	foreach (array("100\u{202F}000", "100\u{2009}000", "100\u{2019}000") as $text) {
		pg_assert_same('100000', pg_import_cell_number($text, '.'), json_encode($text));
		pg_assert_same('100000', pg_import_cell_number($text, ','), json_encode($text));
	}
	pg_assert_same('1234567.50', pg_import_cell_number("1\u{202F}234\u{202F}567,50", '.'));
	pg_assert_same(null, pg_import_cell_number("1,\u{202F}2", '.'), 'a list of numbers stays none');
	pg_assert_same(null, pg_import_cell_number("\u{2019}", '.'));
	pg_assert_same(true, ws_wtable_import_code_like("532\u{202F}123\u{202F}45\u{202F}67"), 'a phone number is no quantity');
	pg_assert_same(false, ws_wtable_import_code_like("100\u{202F}000"));
}
