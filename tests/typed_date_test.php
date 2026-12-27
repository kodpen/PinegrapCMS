<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A typed date is read by one reader (includes/fn/typed_date.php): a slash in
 * the site's order, a dot day first, the year first always; and every place
 * that takes one says the same day: the / commands, the date fields of tasks
 * and of the API, a Data table's filter, the search of invoices.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

// Reads in a fresh PHP (DATE_FORMAT is a constant a test run cannot define
// twice); null when PHP cannot be started again.
function typed_date_test_run($date_format, $language = 'en', $time_format = 'twelve_hours')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgtyped');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
foreach (array('URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'site.test', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap') as $name => $value) {
	defined($name) || define($name, $value);
}
date_default_timezone_set('America/New_York');
class db { public static $con = null; }
require $pg_dir . '/functions.php';
require $pg_dir . '/includes/workspace/bootstrap.php';
require_once $pg_dir . '/includes/workspace/commands.php';
require_once $pg_dir . '/includes/workspace/app_commands.php';
require_once $pg_dir . '/includes/workspace/wtable_query.php';
require_once $pg_dir . '/includes/workspace/wtable_screen_bar.php';
defined('PG_ERP_ENTRY') || define('PG_ERP_ENTRY', true);
require_once $pg_dir . '/includes/erp/invoice_search.php';

$column = array('id' => 4, 'name' => 'Day', 'type' => 'date', 'options' => array());
$places = function ($text) use ($column) {
	return array(
		'command' => ws_parse_date_word($text, '2026-12-24'),
		'field'   => ws_date_or_null($text),
		'table'   => ws_wtable_query_screen_value($column, $text, array(), DATE_FORMAT),
		'invoice' => erp_invoice_search_date($text),
	);
};
$out = array();

foreach (array('01/08/2027', '01/08/27', '08.01.2027', '2027-01-08', '2027/01/08', '2027.01.08.', '13/08/2027', '08/13/2027', "\u{0660}\u{0661}/\u{0660}\u{0668}/\u{0662}\u{0660}\u{0662}\u{0667}", '01-08-2027') as $text) {
	$out[$text] = $places($text);
}

$out['no_year'] = ws_parse_date_word('01/08', '2026-12-24');
$out['pair'] = ws_parse_date_pair('12/30', '1/2', '2026-12-24', true);

if (function_exists('ws_day_words')) {
	$out['words'] = ws_day_words('2027-01-08');
	$out['due'] = ws_task_due_label(array('due_date' => '2099-01-08', 'due_time' => '16:05', 'status' => 'todo'), '', true);
	$out['moment'] = ws_scheduled_moment(mktime(16, 5, 0, 1, 8, 2099), true);
	$out['today'] = ws_scheduled_moment(strtotime('today 16:05'), true);
	$out['remind'] = ws_command_remind_line(array('title' => 'Call', 'start' => '2099-01-08', 'start_time' => '16:05'));
	$out['away'] = ws_command_event_span(array('kind' => 'leave', 'start' => '2099-01-08', 'end' => '2099-01-09'));
	$out['wake'] = ws_agent_wake_sentence(array('handle' => 'bot', 'wake_every' => 0, 'wake_next_at' => mktime(16, 5, 0, 1, 8, 2099), 'wake_note' => ''));
	$out['app'] = ws_app_command_days(array(array('name' => 'on', 'kind' => 'date'), array('name' => 'days', 'kind' => 'date'), array('name' => 'to', 'kind' => 'text')),
		array('on' => '2027-01-08', 'days' => array('2027-01-09'), 'to' => '2027-01-10'));
	$screen = array('typed' => array(array('column' => 4, 'op' => 'eq', 'value' => '01/08/2027')), 'join' => 'all', 'sort' => 0, 'dir' => 'asc');
	$out['tag'] = ws_wtable_screen_query_tags(array('4' => $column), $screen, array(), 'x.php?id=7', false)[0]['text'];
}

echo "\n==JSON==" . json_encode($out);
PHP;

	file_put_contents($file, "<?php\nerror_reporting(E_ALL);\nini_set('display_errors', '1');\n"
		. "define('SOFTWARE_LANGUAGE', " . var_export($language, true) . ");\n"
		. "define('DATE_FORMAT', " . var_export($date_format, true) . ");\n"
		. "define('TIME_FORMAT', " . var_export($time_format, true) . ");\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script);

	$out = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);
	$parts = explode('==JSON==', implode("\n", $out), 2);
	$read = json_decode($parts[1] ?? '', true);

	return is_array($read) ? $read : array('failed' => implode("\n", $out));
}

function test_typed_date_every_place_reads_the_same_day()
{
	$all = function ($day) {
		return array('command' => $day, 'field' => $day, 'table' => $day, 'invoice' => $day);
	};

	foreach (array('month_day' => array('2027-01-08', '2027-01-08'), 'day_month' => array('2027-08-01', null)) as $format => $want) {
		$read = typed_date_test_run($format);

		if ($read === null) {
			return;
		}

		pg_assert_false(isset($read['failed']), $format . ': ' . ($read['failed'] ?? ''));
		pg_assert_same($all($want[0]), $read['01/08/2027'], $format . ' 01/08/2027');
		pg_assert_same($all($want[0]), $read['01/08/27'], $format . ' 01/08/27');
		pg_assert_same($all($want[0]), $read['01-08-2027'], $format . ' 01-08-2027');
		pg_assert_same($all($want[0]), $read["\u{0660}\u{0661}/\u{0660}\u{0668}/\u{0662}\u{0660}\u{0662}\u{0667}"], $format . ' Arabic digits');
		pg_assert_same($want[0], $read['no_year'], $format . ' 01/08');
		pg_assert_same($all('2027-08-13'), $read['13/08/2027'], $format . ' 13/08/2027');
		pg_assert_same($all('2027-08-13'), $read['08/13/2027'], $format . ' 08/13/2027');

		foreach (array('08.01.2027', '2027-01-08', '2027/01/08', '2027.01.08.') as $text) {
			pg_assert_same($all('2027-01-08'), $read[$text], $format . ' ' . $text);
		}
	}
}

function test_typed_date_answers_say_the_month_in_words()
{
	$us = typed_date_test_run('month_day');

	if ($us === null) {
		return;
	}

	pg_assert_same('Fri Jan 8 2027', $us['words'] ?? '');
	pg_assert_same('Thu Jan 8 2099 4:05 PM', $us['due']);
	pg_assert_same('Thu Jan 8 2099 4:05 PM', $us['moment']);
	pg_assert_same('Today 4:05 PM', $us['today']);
	pg_assert_same('Will remind you: “Call” · Thu Jan 8 2099 4:05 PM', $us['remind']);
	pg_assert_same('Thu Jan 8 2099 – Fri Jan 9 2099', $us['away']);
	pg_assert_same('@bot is woken once, at Thu Jan 8 2099 4:05 PM.', $us['wake']);
	pg_assert_same('Fri Jan 8 2027, Sat Jan 9 2027', $us['app']);
	pg_assert_same(true, strpos($us['tag'], 'Fri Jan 8 2027') !== false, $us['tag']);

	$german = typed_date_test_run('day_month', 'de', 'twenty_four_hours');
	pg_assert_same('Fr., 8. Jan. 2027', $german['words']);
	pg_assert_same('Do., 8. Jan. 2099 16:05', $german['moment']);
	pg_assert_same(true, strpos($german['tag'], 'So., 1. Aug. 2027') !== false, $german['tag']);
}

function test_pg_typed_date()
{
	$cases = array(
		// typed, day first, month first
		array('01/08/2027', '2027-08-01', '2027-01-08'),
		array('1/8/27', '2027-08-01', '2027-01-08'),
		array('13/08/2027', '2027-08-13', '2027-08-13'),
		array('08/13/2027', '2027-08-13', '2027-08-13'),
		array('01.08.2027', '2027-08-01', '2027-08-01'),
		array('01.08.27', '2027-08-01', '2027-08-01'),
		array('8. 1. 2027', '2027-01-08', '2027-01-08'),
		array('08.01.2027.', '2027-01-08', '2027-01-08'),
		array('12.31.2026', '2026-12-31', '2026-12-31'),
		array('2.15.26', '', ''),
		array('01-08-2027', '2027-08-01', '2027-01-08'),
		array('01-08-27', '', ''),
		array('29/02/2028', '2028-02-29', '2028-02-29'),
		array('02/29/2028', '2028-02-29', '2028-02-29'),
		array('29/02/2027', '', ''),
		array('29.02.2027', '', ''),
		array('31/31/2027', '', ''),
		array('2027-01-08', '2027-01-08', '2027-01-08'),
		array('2027/01/08', '2027-01-08', '2027-01-08'),
		array('2027/1/8', '2027-01-08', '2027-01-08'),
		array('2027.01.08.', '2027-01-08', '2027-01-08'),
		array('2027. 1. 8.', '2027-01-08', '2027-01-08'),
		array('2027-13-08', '', ''),
		array('2026.11.1', '', ''),
		array('2026.11.0', '', ''),
		array('1/8/027', '', ''),
		array('01/08', '', ''),
		array('1.2/2027', '', ''),
		array('next', '', ''),
		array('', '', ''),
		array("\u{06F2}\u{06F0}\u{06F2}\u{06F7}/\u{06F0}\u{06F1}/\u{06F0}\u{06F8}", '2027-01-08', '2027-01-08'),
		array("\u{200F}\u{0660}\u{0661}/\u{0660}\u{0668}/\u{0662}\u{0660}\u{0662}\u{0667}", '2027-08-01', '2027-01-08'),
		array('２０２７／０１／０８', '2027-01-08', '2027-01-08'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[1], pg_typed_date($case[0], 'day_month'), $case[0] . ' day first');
		pg_assert_same($case[2], pg_typed_date($case[0], 'month_day'), $case[0] . ' month first');
	}
}

function test_typed_date_words_of_a_command()
{
	$today = '2026-12-24';
	$cases = array(
		array('01/08', '2027-08-01', '2027-01-08'),
		array('13/08', '2027-08-13', '2027-08-13'),
		array('08/13', '2027-08-13', '2027-08-13'),
		array('1.2', '2027-02-01', '2027-02-01'),
		array('1.30', '', ''),
		array('29/02', '2028-02-29', '2028-02-29'),
		array('2/29', '2028-02-29', '2028-02-29'),
		array('31/31', '', ''),
		// "Round the clock" is no 24 July, unless the site writes it so.
		array('24/7', '2027-07-24', ''),
		array('7/24', '', '2027-07-24'),
		array("01/08'e", '2027-08-01', '2027-01-08'),
		array('01/08/2027,', '2027-08-01', '2027-01-08'),
		array('2027.01.08.', '2027-01-08', '2027-01-08'),
		array('15.12-18.12', '', ''),
		array('friday', '2026-12-25', '2026-12-25'),
		array("+\u{0663}d", '2026-12-27', '2026-12-27'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[1], ws_parse_date_word($case[0], $today, 'day_month'), $case[0] . ' day first');
		pg_assert_same($case[2], ws_parse_date_word($case[0], $today, 'month_day'), $case[0] . ' month first');
	}

	$ranges = array(
		array('30.12-2.1', array('2026-12-30', '2027-01-02'), array('2026-12-30', '2027-01-02')),
		array('24.12.-27.12.', array('2026-12-24', '2026-12-27'), array('2026-12-24', '2026-12-27')),
		array('12/30-1/2', array('2026-12-30', '2027-01-02'), array('2026-12-30', '2027-01-02')),
		array('30/12-2/1', array('2026-12-30', '2027-01-02'), array('2026-12-30', '2027-01-02')),
		array('1/8-1/10', array('2027-08-01', '2027-10-01'), array('2027-01-08', '2027-01-10')),
		array('12/30-1/2/2027', array('2026-12-30', '2027-01-02'), array('2026-12-30', '2027-01-02')),
		array('2027/01/08-2027/01/10', array('2027-01-08', '2027-01-10'), array('2027-01-08', '2027-01-10')),
		array('2027-01-08', null, null),
		array('555-1234', null, null),
	);

	foreach ($ranges as $case) {
		pg_assert_same($case[1], ws_parse_date_range_word($case[0], $today, 'day_month'), $case[0] . ' day first');
		pg_assert_same($case[2], ws_parse_date_range_word($case[0], $today, 'month_day'), $case[0] . ' month first');
	}
}

function test_ws_date_or_null_keeps_its_three_answers()
{
	foreach (array('', '  ', '0000-00-00', null) as $empty) {
		pg_assert_same(null, ws_date_or_null($empty));
	}

	foreach (array('soon', '01/08', '2027-02-30', '2027-01-08 10:00') as $none) {
		pg_assert_same(false, ws_date_or_null($none), $none);
	}

	pg_assert_same('2027-01-08', ws_date_or_null('2027-01-08'));
}
