<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hour the Work Calendar writes beside an item of several
 * days: none on its later days, in the cell, the card "+N more" opens and the
 * day's drawer, with the days it covers named instead.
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

// The Work Calendar's part of the script.
function workspace_calendar_later_days_script()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	return (string) substr($js, (int) strpos($js, '    function startCalendar('));
}

function test_workspace_calendar_later_days_write_no_hour()
{
	$js = workspace_calendar_later_days_script();

	pg_assert_contains("(eventTime(event) ? eventTime(event) + ' ' : '') + event.title", $js, 'the chip in the cell');
	pg_assert_contains('time: eventTime(event),', $js, 'the card "+N more" opens');
	pg_assert_contains("(eventTime(event) ? eventTime(event) + ' · ' : '') + event.title", $js, 'the day\'s drawer');
	pg_assert_contains("(eventSpan(event) ? '\\n' + eventSpan(event) : '')", $js, 'the chip\'s tooltip names the days');
}

function test_workspace_calendar_later_days_lines()
{
	$js = workspace_calendar_later_days_script();
	$code = '';

	foreach (array('eventTime', 'eventSpan', 'eventSub') as $name) {
		pg_assert_same(1, preg_match('/\n        function ' . $name . '\(.*?\n        \}\n/s', $js, $match), $name . '() is there');
		$code .= $match[0];
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pglater');
	file_put_contents($file, 'var window = { pgSiteDates: { timeFormat: "HH:mm" } };
' . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_dates.js') . '
var CFG = { event_kinds: { meeting: "Meeting" } };
function t(key, from, to) { return from + ">" + to; }
function dmy(day) { return day.slice(8); }
function peopleNames(ids) { return (ids || []).join(", "); }
' . $code . '
var one = { kind: "meeting", time: "09:00", first: "2026-12-21", last: "2026-12-21", continues: false, people: ["Berk"] };
var first = Object.assign({}, one, { last: "2026-12-23" });
var later = Object.assign({}, first, { time: "00:00", continues: true });
var midnight = Object.assign({}, one, { time: "00:00" });
var site = Object.assign({}, later, { readonly: true, layer: "Workshops" });
var bare = { kind: "other", time: "", readonly: true, layer: "Mine" };
console.log(JSON.stringify([one, first, later, midnight, site, bare].map(function (event) { return [eventTime(event), eventSub(event)]; })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same(array(
		array('09:00', 'Meeting · Berk'),
		array('09:00', 'Meeting · 21>23 · Berk'),
		array('', 'Meeting · 21>23 · Berk'),
		array('00:00', 'Meeting · Berk'),
		array('', 'Workshops · 21>23'),
		array('', 'Mine'),
	), json_decode(implode("\n", $out), true), implode("\n", $out));
}
