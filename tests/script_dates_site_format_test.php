<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dates written by scripts outside the Workspace
 * (window.PGWsDates, assets/js/workspace_dates.js): digits in the site's
 * order and clock, letters in the panel's language, both in the zone the
 * server's texts use; no script lets the browser choose; the date examples of
 * a form's variables and the shipped templates follow the site too. The Node
 * parts are skipped where Node cannot run.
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

function script_dates_site_format_source($name)
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $name . '.js'));
}

// "function name(" of a script, up to the closing brace at its own indent.
function script_dates_site_format_function($script, $name)
{
	pg_assert_same(1, preg_match('/\n( +)function ' . $name . '\([^)]*\) \{\n.*?\n\1\}\n/s', script_dates_site_format_source($script), $match), $script . ' has ' . $name . '()');

	return $match[0] ?? '';
}

// What each place writes for a site's settings and a panel language; null
// without Node. The browser's process runs in Kiritimati (UTC+14), the site
// in Istanbul.
function script_dates_site_format_run($lang, $month_first, $twelve)
{
	$lines = array();
	$code = 1;
	@exec('node --version 2>&1', $lines, $code);

	if ($code !== 0) {
		return null;
	}

	$site = array('dateFormat' => $month_first ? 'm/d/yy' : 'd/m/yy', 'timeFormat' => $twelve ? 'h:mm TT' : 'HH:mm', 'zone' => 'Europe/Istanbul');
	$part = 'script_dates_site_format_function';
	$script = 'var window = { pgSiteDates: ' . json_encode($site) . ' }, document = { documentElement: { lang: ' . json_encode($lang) . ' } };
' . script_dates_site_format_source('workspace_dates') . script_dates_site_format_source('pg_designer_activity') . '
// The clock stands at 2026-12-24 15:00 in Istanbul, already the 25th in the browser.
Date.now = function () { return Date.UTC(2026, 11, 24, 12, 0); };
var now = Date.now() / 1000, morning = Date.UTC(2026, 11, 24, 6, 5) / 1000, april = Date.UTC(2026, 3, 3, 20, 5) / 1000, older = Date.UTC(2025, 3, 3, 20, 5) / 1000;
var DAY = { day: "numeric", month: "long", year: "numeric" };
function _sdT(text) { return text; }
var out = {};
(function () {
' . $part('designer_ai', 'day') . '
	out.ai = [day(0), day(morning), day(april)];
})();
(function () {
' . $part('pg_picker', 'formatDate') . '
	out.picker = [formatDate(0), formatDate(april)];
})();
(function () {
' . $part('queue_reads', 'moment') . '
	out.queue = [moment(new Date(morning * 1000), new Date(now * 1000)), moment(new Date(april * 1000), new Date(now * 1000))];
})();
(function () {
' . $part('pg_proto_comments', 'when') . $part('pg_proto_comments', 'day') . '
	out.proto = [when(0), when(april), day(april)];
})();
(function () {
' . $part('style_designer_activity', 'dayHead') . $part('style_designer_activity', 'hour') . '
	var D = window.PgDesignerActivity;
	out.activity = [morning, morning - 86400, april, older].map(function (at) { return dayHead(D.day(at, now * 1000)); }).concat(hour(april));
})();
(function () {
' . $part('style_designer_cleanup', '_cuDay') . '
	out.cleanup = [_cuDay(april), _cuDay(older)];
})();
(function () {
' . $part('style_designer_comments', 'when') . $part('style_designer_comments', 'whenDay') . '
	out.comments = [when(0), when(april), whenDay(april)];
})();
(function () {
	var R = { doc: { documentElement: { lang: "de" } } };
' . $part('style_designer_recordedit', 'dateText') . '
	out.record = [dateText("2026-04-03"), dateText("x")];
})();
(function () {
' . $part('style_designer_styleguide', 'today') . '
	out.guide = today();
})();
(function () {
' . $part('style_designer.src', '_sdRevisionWhen') . $part('style_designer.src', '_pgScheduleLabel') . '
	out.designer = [_sdRevisionWhen(april), _pgScheduleLabel("2026-04-03T09:30"), _pgScheduleLabel("x")];
})();
(function () {
' . $part('pg_assistant_feedback', 'clock') . '
	out.feedback = clock();
})();
(function () {
	var CFG = { timezone: "Europe/Istanbul" };
' . $part('workspace', 'clockText') . '
	out.message = clockText(april);
})();
out.unknown = [window.PGWsDates.words(april, DAY, "Nowhere/Else", "en"), window.PGWsDates.words("x", DAY)];
console.log(JSON.stringify(out));';

	$file = tempnam(sys_get_temp_dir(), 'pgdates');
	file_put_contents($file, $script);
	$lines = array();
	@exec('TZ=Pacific/Kiritimati LC_ALL=fr_FR.UTF-8 node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	$result = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($result), implode("\n", $lines));

	return $result;
}

function test_script_dates_site_format_month_first_twelve_hours()
{
	$got = script_dates_site_format_run('tr', true, true);

	if (!is_array($got)) {
		return;
	}

	pg_assert_same(array('', '9:05 AM', '04/03/2026'), $got['ai'], 'the assistant\'s list');
	pg_assert_same(array('', '04/03/2026 11:05 PM'), $got['picker']);
	pg_assert_same(array('9:05 AM', '3 Nisan, 11:05 PM'), $got['queue'], 'the month in the panel\'s language, the clock the site\'s');
	pg_assert_same(array('', '04/03/2026 11:05 PM', '04/03/2026'), $got['proto']);
	pg_assert_same(array('Today', 'Yesterday', '3 Nisan Cuma', '3 Nisan 2025 Perşembe', '11:05 PM'), $got['activity'], 'days of the site\'s zone, not the browser\'s');
	pg_assert_same(array('3 Nisan', '3 Nisan 2025'), $got['cleanup']);
	pg_assert_same(array('', '04/03/2026 11:05 PM', '04/03/2026'), $got['comments']);
	pg_assert_same(array('3. April 2026', 'x'), $got['record'], 'the page\'s own language');
	pg_assert_same('24 Aralık 2026', $got['guide']);
	pg_assert_same(array('04/03/2026 11:05 PM', '04/03/2026 9:30 AM', 'x'), $got['designer'], 'a schedule\'s wall clock stays as set');
	pg_assert_same('3:00 PM', $got['feedback']);
	pg_assert_same('11:05 PM', $got['message']);
	pg_assert_same(array('April 4, 2026', ''), $got['unknown'], 'an unknown zone falls back to the browser\'s');
}

function test_script_dates_site_format_day_first_twenty_four_hours()
{
	$got = script_dates_site_format_run('en', false, false);

	if (!is_array($got)) {
		return;
	}

	pg_assert_same(array('', '09:05', '03.04.2026'), $got['ai']);
	pg_assert_same(array('', '03.04.2026 23:05'), $got['picker']);
	pg_assert_same(array('09:05', 'April 3, 23:05'), $got['queue']);
	pg_assert_same(array('', '03.04.2026 23:05', '03.04.2026'), $got['proto']);
	pg_assert_same(array('Today', 'Yesterday', 'Friday, April 3', 'Thursday, April 3, 2025', '23:05'), $got['activity']);
	pg_assert_same(array('April 3', 'April 3, 2025'), $got['cleanup']);
	pg_assert_same(array('', '03.04.2026 23:05', '03.04.2026'), $got['comments']);
	pg_assert_same('December 24, 2026', $got['guide']);
	pg_assert_same(array('03.04.2026 23:05', '03.04.2026 09:30', 'x'), $got['designer']);
	pg_assert_same('15:00', $got['feedback']);
	pg_assert_same('23:05', $got['message']);
}

// Every page with such a script says the site's order, clock and zone.
function test_script_dates_site_format_pages_print_the_settings()
{
	$dates = pg_site_dates();
	pg_assert_same(array('dateFormat', 'timeFormat', 'zone'), array_keys($dates));
	pg_assert_same(date_default_timezone_get(), $dates['zone'], 'nobody signed in: the site\'s zone');
	pg_assert_same(pg_picker_time_format(), $dates['timeFormat']);
	pg_assert_same($dates, json_decode(substr(pg_site_dates_js(), strlen('window.pgSiteDates = '), -1), true));

	foreach (array('output', 'image_editor', 'prototype') as $file) {
		pg_assert_contains('pg_site_dates_js()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'), $file . '.php prints them');
	}

	$bundles = pg_js_bundles();

	foreach (array('backend', 'pg_image_editor', 'pg_proto_comments') as $bundle) {
		pg_assert_contains('assets/js/workspace_dates.js', $bundles['assets/js/' . $bundle . '.min.js'], $bundle . ' brings the shared functions');
	}
}

// A date a script writes goes through PGWsDates; a place that does not is
// named here with its reason and the most lines it may hold.
function test_script_dates_site_format_no_browser_choice()
{
	$known = array(
		// The shared functions.
		'workspace_dates.js'      => 3,
		// A visitor's page, in the page's language, the month in letters.
		'pg_booking.js'           => 2,
		'pg_course.js'            => 1,
		// The canvas's picture of the booking calendar, as pg_booking.js.
		'style_designer.src.js'   => 3,
		// Parts read by the script itself, never shown.
		'chat_backend.src.js'     => 1,
		'pg_dash.js'              => 2,
		'workspace_conversation_timeline.js' => 1,
		// A planned day in letters in the panel's language, no clock; three
		// parts read by the script itself.
		'workspace.js'            => 4,
		'workspace_board_timeline.js' => 2,
		// The same; and a flow run's moments read the order themselves.
		'workspace_flow.js'       => 3,
		'workspace_task_read.js'  => 1,
	);
	$seen = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/assets/js/*.js') as $file) {
		$name = basename($file);

		if (substr($name, -7) === '.min.js') {
			continue;
		}

		$seen++;
		$lines = preg_grep('/toLocale(Date|Time)String\(|new Intl\.DateTimeFormat\(|(new Date\([^;]*\)|\b(d|at|date|time|when|now|_lmDate))\.toLocaleString\(/', explode("\n", (string) file_get_contents($file)));
		pg_assert_true(count($lines) <= ($known[$name] ?? 0), $name . ' lets the browser write a date; use window.PGWsDates: ' . implode(' | ', array_map('trim', $lines)));
	}

	pg_assert_true($seen > 100, 'the scripts are found');
}

// The date examples a click puts into a form's layout.
function test_script_dates_site_format_variable_examples()
{
	pg_assert_same('m/d/Y g:i A', pg_short_time_pattern('date_and_time', 'month_day', 'twelve_hours'));
	pg_assert_same('d.m.Y H:i', pg_short_time_pattern('date_and_time', 'day_month', 'twenty_four_hours'));
	pg_assert_same('m/d/Y', pg_short_time_pattern('date', 'month_day', 'twenty_four_hours'));

	$help = pg_cf_variables_help_build(array(array('name' => 'birthday', 'label' => 'Birthday', 'type' => 'date'), array('name' => 'meeting', 'label' => 'Meeting', 'type' => 'date and time')), array());
	pg_assert_same('^^birthday^^%%' . pg_short_time_pattern('date') . '%%', $help['fields'][0]['example']);
	pg_assert_same('^^meeting^^%%' . pg_short_time_pattern() . '%%', $help['fields'][1]['example']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_same(0, preg_match('/%%d\.m\.Y/', $source), 'no fixed order');
}

// A template's date takes the site's format: no format of its own in one
// order. A day or a month alone ('d', 'm.Y') reads the same in both.
function test_script_dates_site_format_templates()
{
	$seen = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/design_templates', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$seen++;
		$lines = preg_grep('#[\'"]([dj][./-][mnMF][./-][Yy]|[mn][./-][dj][./-][Yy])\b#', (array) file($file->getPathname()));
		pg_assert_same(array(), array_values($lines), $file->getFilename() . ' writes dates in one fixed order');
	}

	pg_assert_true($seen > 40, 'the templates are found');
}
