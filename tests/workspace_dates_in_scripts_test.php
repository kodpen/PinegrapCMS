<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dates the Workspace's scripts write in digits
 * (assets/js/workspace_dates.js): the site's date order and clock whatever
 * the panel's language is, in copied messages, a board rule's runs, a page
 * card's versions, a Data table card, My highlights, a channel's memory and
 * the conversation timeline. Skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_dates_in_scripts_source($name)
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/' . $name . '.js';

	return is_file($file) ? (string) pg_test_read_source($file) : '';
}

// "function name(" of a script, up to the closing brace at its own indent.
function workspace_dates_in_scripts_function($script, $name)
{
	pg_assert_same(1, preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', workspace_dates_in_scripts_source($script), $match), $script . ' has ' . $name . '()');

	return $match[0];
}

// What every place writes for a site's picker formats and a panel language;
// null without Node. The browser stands in UTC, the site in Istanbul.
function workspace_dates_in_scripts_run($locale, $date_format, $time_format)
{
	$lines = array();
	$code = 1;
	@exec('node --version 2>&1', $lines, $code);

	if ($code !== 0) {
		return null;
	}

	pg_assert_same(1, preg_match('/\n        copySelected: (function \(\) \{\n.*?\n        \}),\n/s', workspace_dates_in_scripts_source('workspace'), $copy));
	pg_assert_same(1, preg_match('/\n            (var when = [^\n]*row\.message_at[^\n]*;)\n/', workspace_dates_in_scripts_source('workspace_highlights'), $highlight));

	$timeline = '';

	foreach (array('dayKey', 'dayBefore', 'written', 'relativeDay', 'when', 'dayWords') as $name) {
		$timeline .= workspace_dates_in_scripts_function('workspace_conversation_timeline', $name);
	}

	$script = 'var window = {}, PICKER = ' . json_encode(array('dateFormat' => $date_format, 'timeFormat' => $time_format)) . ', datetimepicker_options = PICKER;
' . workspace_dates_in_scripts_source('workspace_dates') . '
// The clock stands at 2026-12-23 15:00 in Istanbul.
Date.now = function () { return Date.UTC(2026, 11, 23, 12, 0); };
var RealDate = Date;
Date = function (value) { return new RealDate(arguments.length ? value : RealDate.now()); };
Date.UTC = RealDate.UTC; Date.now = RealDate.now; Date.parse = RealDate.parse;
var CFG = { locale: ' . json_encode($locale) . ', timezone: "Europe/Istanbul" };
var h = { cfg: CFG, t: function (key, value) { return key + (value ? " " + value : ""); } };
window.PGWsKit = h;
var evening = Date.UTC(2026, 11, 21, 21, 5) / 1000, noon = Date.UTC(2026, 11, 22, 9, 45) / 1000;
var today = Date.UTC(2026, 11, 23, 6, 5) / 1000, older = Date.UTC(2025, 11, 24, 13, 5) / 1000;
var out = {};
(function () {
	var copied = "";
	function copyText(text) { copied = text; }
	function readableText(html) { return html; }
	function t(key) { return key; }
	var screen = { selectedMessages: function () { return [{ timestamp: noon, html: "Hi", sender: { name: "Ada" } }]; }, endSelect: function () {}, copy: ' . $copy[1] . ' };
	screen.copy();
	out.copied = copied;
})();
(function () {
	function kit() { return h; }
	' . workspace_dates_in_scripts_function('workspace_board_channel', 'runTime') . '
	out.run = [runTime(today), runTime(noon), runTime(older)];
})();
(function () {
	' . workspace_dates_in_scripts_function('workspace_page_card', 'formatTime') . '
	out.page = formatTime(evening, h);
})();
(function () {
	' . workspace_dates_in_scripts_function('workspace_table_card', 'dayText') . '
	out.table = dayText(h)(evening);
})();
(function () {
	var row = { message_at: evening };
	' . $highlight[1] . '
	out.highlight = when;
})();
(function () {
	' . workspace_dates_in_scripts_function('workspace_memory', 'day') . workspace_dates_in_scripts_function('workspace_memory', 'dayShown') . '
	out.memory = [dayShown(evening), day(evening)];
})();
(function () {
	var dayFormat = null;
	' . $timeline . '
	out.timeline = [when(today, h), when(noon, h), when(evening - 86400, h), when(older, h)];
	out.days = [dayWords(today, h).full, dayWords(evening - 86400, h).full, dayWords(evening - 86400, h).short, dayWords(older, h).full];
})();
(function () {
	' . workspace_dates_in_scripts_function('workspace_recurrence', 'parse') . workspace_dates_in_scripts_function('workspace_recurrence', 'dayLabel') . workspace_dates_in_scripts_function('workspace_recurrence', 'shortLabel') . workspace_dates_in_scripts_function('workspace_recurrence', 'rangeLabel') . '
	out.copies = [rangeLabel("2027-04-03", "2027-04-03"), rangeLabel("2027-04-03", "2027-04-05"), rangeLabel("2026-12-31", "2027-01-02"), dayLabel(""), shortLabel("x")];
})();
(function () {
	var LANG = "en";
	' . workspace_dates_in_scripts_function('workspace_task_read', 'dateName') . workspace_dates_in_scripts_function('workspace_task_read', 'dayText') . workspace_dates_in_scripts_function('workspace_task_read', 'clockText') . '
	out.due = [dayText("2027-04-03"), clockText("16:05"), clockText("00:05"), clockText("")];
})();
(function () {
	' . workspace_dates_in_scripts_function('workspace', 'dmy') . '
	out.dmy = [dmy("2027-04-03"), dmy("2026-12-31"), dmy(""), dmy(null), dmy("x")];
})();
if (window.PGWsDates) {
	var text = window.PGWsDates.text;
	out.parts = ["date_and_time", "date", "day", "day_and_time", "time"].map(function (part) { return text(older, part, CFG.timezone); });
	out.edges = [text(evening, "time", CFG.timezone), text(0), text("x"), text(noon, "date_and_time", "Nowhere/Else"), text(evening, "iso", CFG.timezone)];
	datetimepicker_options = undefined;
	out.bare = text(older, "date_and_time", CFG.timezone);
}
console.log(JSON.stringify(out));';

	$file = tempnam(sys_get_temp_dir(), 'pgwsdates');
	file_put_contents($file, $script);
	$lines = array();
	@exec('TZ=UTC node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	$result = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($result), implode("\n", $lines));

	return $result;
}

function test_workspace_dates_in_scripts_month_first_twelve_hours_turkish_panel()
{
	$out = workspace_dates_in_scripts_run('tr', 'm/d/yy', 'h:mm TT');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'copied'    => "[12/22/2026 12:45 PM] Ada:\nHi",
		'run'       => array('9:05 AM', '12/22 12:45 PM', '12/24/2025 4:05 PM'),
		'page'      => '12/22/2026 12:05 AM',
		'table'     => '12/22/2026',
		'highlight' => '12/22/2026',
		'memory'    => array('12/22/2026', '2026-12-22'),
		'timeline'  => array('ctl_today_at 9:05 AM', 'ctl_yesterday_at 12:45 PM', '12/21 12:05 AM', '12/24/2025 4:05 PM'),
		'days'      => array('ctl_today', '12/21', '21', '12/24'),
		'copies'    => array('04/03/2027', '04/03–04/05/2027', '12/31/2026–01/02/2027', '', ''),
		'due'       => array('Sat 04/03', '4:05 PM', '12:05 AM', ''),
		'dmy'       => array('04/03/2027', '12/31/2026', '', '', ''),
		'parts'     => array('12/24/2025 4:05 PM', '12/24/2025', '12/24', '12/24 4:05 PM', '4:05 PM'),
		'edges'     => array('12:05 AM', '', '', '12/22/2026 9:45 AM', '2026-12-22'),
		'bare'      => '24.12.2025 16:05',
	), $out);
}

function test_workspace_dates_in_scripts_day_first_twenty_four_hours_english_panel()
{
	$out = workspace_dates_in_scripts_run('en', 'd/m/yy', 'HH:mm');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'copied'    => "[22.12.2026 12:45] Ada:\nHi",
		'run'       => array('09:05', '22.12 12:45', '24.12.2025 16:05'),
		'page'      => '22.12.2026 00:05',
		'table'     => '22.12.2026',
		'highlight' => '22.12.2026',
		'memory'    => array('22.12.2026', '2026-12-22'),
		'timeline'  => array('ctl_today_at 09:05', 'ctl_yesterday_at 12:45', '21.12 00:05', '24.12.2025 16:05'),
		'days'      => array('ctl_today', '21.12', '21', '24.12'),
		'copies'    => array('03.04.2027', '03.04–05.04.2027', '31.12.2026–02.01.2027', '', ''),
		'due'       => array('Sat 03.04', '16:05', '00:05', ''),
		'dmy'       => array('03.04.2027', '31.12.2026', '', '', ''),
		'parts'     => array('24.12.2025 16:05', '24.12.2025', '24.12', '24.12 16:05', '16:05'),
		'edges'     => array('00:05', '', '', '22.12.2026 09:45', '2026-12-22'),
		'bare'      => '24.12.2025 16:05',
	), $out);
}

// The helper is in the bundle, and no script that calls it asks the browser
// for a language's date again.
function test_workspace_dates_in_scripts_wiring()
{
	pg_assert_true(in_array('assets/js/workspace_dates.js', pg_js_bundles()['assets/js/backend.min.js'], true), 'the helper is on every panel screen');

	foreach (array('workspace_page_card', 'workspace_table_card', 'workspace_highlights', 'workspace_memory', 'workspace_board_channel', 'workspace_conversation_timeline') as $script) {
		pg_assert_same(0, preg_match('/toLocale(Date|Time)?String\(/', workspace_dates_in_scripts_source($script)), $script . ' writes its dates with PGWsDates.text()');
	}
}

// A day of the calendar and the drawer's "The reminder goes on ..." on a
// browser far west and far east of Greenwich: a day alone does not move, and
// the typed time is said as it was typed.
function test_workspace_dates_in_scripts_day_alone_in_any_zone()
{
	$lines = array();
	$code = 1;
	@exec('node --version 2>&1', $lines, $code);

	if ($code !== 0) {
		return;
	}

	pg_assert_same(1, preg_match('/\n        function faceText\([^)]*\) \{\n.*?\n        \}\n/s', workspace_dates_in_scripts_source('workspace'), $face), 'the drawer writes the reminder from one place');
	$script = 'var window = {}, datetimepicker_options;' . workspace_dates_in_scripts_source('workspace_dates')
		. workspace_dates_in_scripts_function('workspace', 'dmy') . $face[0] . '
var out = [], at = new Date(2027, 3, 3, 16, 5), night = new Date(2027, 3, 3, 0, 5);
[["m/d/yy", "h:mm TT"], ["d/m/yy", "HH:mm"], ["m/d/yy", "HH:mm"]].forEach(function (site) {
	datetimepicker_options = { dateFormat: site[0], timeFormat: site[1] };
	out.push([dmy("2027-04-03"), faceText(at), faceText(night), faceText(at, "time")]);
});
console.log(JSON.stringify(out));';
	$file = tempnam(sys_get_temp_dir(), 'pgwsday');
	file_put_contents($file, $script);

	foreach (array('Pacific/Honolulu', 'Pacific/Tongatapu', 'UTC') as $zone) {
		$lines = array();
		@exec('TZ=' . $zone . ' node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
		pg_assert_same(array(
			array('04/03/2027', '04/03/2027 4:05 PM', '04/03/2027 12:05 AM', '4:05 PM'),
			array('03.04.2027', '03.04.2027 16:05', '03.04.2027 00:05', '16:05'),
			array('04/03/2027', '04/03/2027 16:05', '04/03/2027 00:05', '16:05'),
		), json_decode(implode("\n", $lines), true), $zone . ' ' . implode("\n", $lines));
	}

	@unlink($file);
}

// The Workspace's main script asks the browser for no date in digits.
function test_workspace_dates_in_scripts_main_script()
{
	$source = workspace_dates_in_scripts_source('workspace');

	pg_assert_same(0, preg_match('/toLocaleDateString\(CFG\.locale \|\| undefined\)/', $source), 'a page\'s day in a list to import');
	pg_assert_contains("t('remind_goes_at', faceText(at))", $source);
	pg_assert_contains("t('remind_day_time', faceText(due, 'time'))", $source);
}

// A conversation's days are cut at the site's midnight, where the time under
// a message is read too, wherever the reader's browser stands.
function test_workspace_dates_in_scripts_day_line_in_the_site_zone()
{
	$source = str_replace("\r\n", "\n", workspace_dates_in_scripts_source('workspace'));
	pg_assert_same(1, preg_match('/\n        dayKey: (function \(message\) \{\n.*?\n        \}),\n/s', $source, $key), 'dayKey()');
	pg_assert_same(1, preg_match('/\n        dayLineText: (function \(timestamp\) \{\n.*?\n        \}),\n/s', $source, $line), 'dayLineText()');

	$script = "var window = { pgSiteDates: { zone: 'Asia/Tokyo' } }, document = { documentElement: { lang: 'tr' } }, CFG = { locale: 'en-GB', timezone: 'America/Chicago' };\n"
		. workspace_dates_in_scripts_source('workspace_dates') . "\nvar key = " . $key[1] . ", line = " . $line[1] . ";\n"
		// 1 January 2027, 23:00 in Chicago: this year there is 2027.
		. "Date.now = function () { return Date.UTC(2027, 0, 2, 5, 0); };\n"
		. "var at = [Date.UTC(2026, 11, 31, 6, 30), Date.UTC(2027, 0, 1, 5, 30), Date.UTC(2027, 0, 1, 6, 10)].map(function (ms) { return ms / 1000; });\n"
		. "console.log(JSON.stringify([key({ timestamp: at[0] }) === key({ timestamp: at[1] }), key({ timestamp: at[1] }) === key({ timestamp: at[2] })].concat(at.map(line))));";
	$file = tempnam(sys_get_temp_dir(), 'pgday');
	file_put_contents($file, $script);

	foreach (array('America/Chicago', 'Asia/Tokyo', 'America/New_York') as $zone) {
		$lines = array();
		$code = 1;
		@exec('TZ=' . $zone . ' node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);

		if ($code === 0) {
			pg_assert_same(array(true, false, 'Thursday, 31 December 2026', 'Thursday, 31 December 2026', 'Friday 1 January'), json_decode(implode('', $lines), true), 'a browser in ' . $zone);
		} else {
			pg_assert_contains('not found', implode('', $lines), 'only a machine without Node skips this');
		}
	}

	@unlink($file);
}
