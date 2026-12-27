<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for plans that pass midnight (includes/workspace/plan_night.php): a
 * plan from 22:00 to 06:00 ends on the next day on the shared plan, on a
 * person's own, over the API and in the drawers, over a clock change too.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_day.php');

function test_ws_plan_night_moves_the_end_to_the_next_day()
{
	pg_assert_same('2026-12-25', ws_plan_end_day('2026-12-24', '2026-12-24', '22:00', '06:00'));
	pg_assert_same('2027-01-01', ws_plan_end_day('2026-12-31', '2026-12-31', '22:00', '00:00'), 'until midnight, over the year');
	pg_assert_same('2026-12-25', ws_plan_end_day('2026-12-24', '2026-12-24', '9:00', '09:00'), 'the same hour, as /meeting reads it');
	pg_assert_same('2026-12-24', ws_plan_end_day('2026-12-24', '2026-12-24', '9:30', '10:00'), 'a day stays a day');
	pg_assert_same('2026-12-26', ws_plan_end_day('2026-12-24', '2026-12-26', '22:00', '06:00'), 'a day chosen stands');
	pg_assert_same('2026-12-23', ws_plan_end_day('2026-12-24', '2026-12-23', '22:00', '06:00'), 'a day before the start stays wrong');
	pg_assert_same('2026-12-24', ws_plan_end_day('2026-12-24', '2026-12-24', '22:00', ''), 'without an end');
}

// The nights the clocks change in New York: 06:00 stays 06:00.
function test_ws_plan_night_keeps_the_hour_over_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('America/New_York');

	foreach (array(array('2026-10-31', '2026-11-01', 9), array('2027-03-13', '2027-03-14', 7), array('2026-12-24', '2026-12-25', 8)) as $night) {
		$shared = ws_event_ends_at($night[0], $night[0], '22:00', '06:00');
		$own = ws_personal_plan_clean(array('title' => 'Night shift', 'start' => $night[0], 'end' => $night[0], 'start_time' => '22:00', 'end_time' => '06:00'));

		pg_assert_same($night[1] . ' 06:00', date('Y-m-d H:i', $shared), 'on the shared plan');
		pg_assert_same($shared, $own['ends_at'] ?? null, 'on one\'s own plan');
		pg_assert_same($night[2] * 3600, $shared - $own['starts_at'], 'the hours of that night');
	}

	date_default_timezone_set($zone);
}

function test_ws_plan_night_day_goes_with_the_night()
{
	$night = array('start' => '2026-12-24', 'end' => '2026-12-25', 'start_time' => '22:00', 'end_time' => '06:00');

	pg_assert_same('2026-12-29', ws_plan_kept_end_day($night, '2026-12-28', '22:00', '06:00'), 'moved: still a night');
	pg_assert_same('2026-12-24', ws_plan_kept_end_day($night, '2026-12-24', '09:00', '10:00'), 'a day again');
	pg_assert_same('2026-12-25', ws_plan_kept_end_day($night, '2026-12-24', '', ''), 'made whole days: both');
	pg_assert_same('2026-12-30', ws_plan_kept_end_day(array('end' => '2026-12-26') + $night, '2026-12-28', '09:00', '10:00'), 'a longer plan keeps its days');
	pg_assert_same('2026-12-25', ws_plan_kept_end_day(array('start_time' => '09:00', 'end_time' => '10:00') + $night, '2026-12-24', '11:00', '12:00'), 'two days chosen stay two');
}

function test_ws_api_plan_item_takes_a_night()
{
	$current = array('id' => 5, 'kind' => 'meeting', 'scope' => 'people', 'department_id' => 0, 'people' => array(3), 'title' => 'Night', 'note' => '',
		'starts_at' => strtotime('2026-12-24 22:00:00'), 'ends_at' => strtotime('2026-12-25 06:00:00'), 'all_day' => 0);
	$ends = function ($params, $current = null) {
		$data = ws_api_plan_item_input($params, $current);

		return date('Y-m-d H:i', ws_event_ends_at($data['start'], ($data['end'] !== '') ? $data['end'] : $data['start'], $data['start_time'], $data['end_time']));
	};

	pg_assert_same('2026-12-25 06:00', $ends(array('start_date' => '2026-12-24', 'start_time' => '22:00', 'end_time' => '06:00')), 'a new one');
	pg_assert_same('2026-12-29 06:00', $ends(array('start_date' => '2026-12-28'), $current), 'moved');
	pg_assert_same('2026-12-24 10:00', $ends(array('start_time' => '09:00', 'end_time' => '10:00'), $current), 'to the daytime');
	pg_assert_same('2026-12-25 07:00', $ends(array('end_time' => '07:00'), $current), 'a later end');
	pg_assert_same('2026-12-26 06:00', $ends(array('end_date' => '2026-12-26'), $current), 'a day named stands');
}

// The same over a person's own plans' routes and in the assistant's proposals.
function test_ws_plan_night_over_the_personal_api_and_the_assistant()
{
	$plan = array('title' => 'Night', 'start' => '2026-12-24', 'end' => '2026-12-25', 'all_day' => '', 'start_time' => '22:00', 'end_time' => '06:00');
	$day = array('end' => '2026-12-24', 'start_time' => '09:00', 'end_time' => '10:00') + $plan;
	$end = function ($params, $current) {
		$clean = ws_personal_plan_clean(ws_api_personal_plan_merge($current, $params));

		return isset($clean['ends_at']) ? date('Y-m-d H:i', $clean['ends_at']) : ($clean['error'] ?? '');
	};

	pg_assert_same('2026-12-29 06:00', $end(array('start' => '2026-12-28'), $plan), 'a night moved');
	pg_assert_same('2026-12-28 10:00', $end(array('start' => '2026-12-28'), $day), 'a day moved');
	pg_assert_same('2026-12-24 10:00', $end(array('start_time' => '09:00', 'end_time' => '10:00'), $plan), 'to the daytime');
	pg_assert_same('2026-12-25 06:00', $end(array('start_time' => '22:00', 'end_time' => '06:00'), $day), 'to the night');
	pg_assert_same('2026-12-27 10:00', $end(array('start' => '2026-12-25'), array('end' => '2026-12-27') + $day), 'a longer plan keeps its last day');
	pg_assert_same('2026-12-25 06:00', $end($plan, null), 'a new one');
	pg_assert_same('2026-12-25 06:00', $end(array('end' => '2026-12-24') + $plan, null), 'a new one with one day named');

	$record = array('id' => 5, 'kind' => 'meeting', 'scope' => 'people', 'department_id' => 0, '__people' => array(3), 'title' => 'Night', 'note' => '', 'all_day' => 0,
		'__start_date' => '2026-12-24', '__end_date' => '2026-12-25', '__start_time' => '22:00', '__end_time' => '06:00');
	$asked = function ($values, $record) {
		$data = ws_ai_pk_plan_data($record, $values);

		return date('Y-m-d H:i', ws_event_ends_at($data['start'], $data['end'], $data['start_time'], $data['end_time']));
	};

	pg_assert_same('2026-12-24 10:00', $asked(array('start_time' => '09:00', 'end_time' => '10:00'), $record), 'the assistant: to the daytime');
	pg_assert_same('2026-12-29 06:00', $asked(array('start_date' => '2026-12-28'), $record), 'the assistant: moved');
	pg_assert_same('2026-12-25 06:00', $asked(array('start_time' => '22:00', 'end_time' => '06:00'), array('__end_date' => '2026-12-24', '__start_time' => '09:00', '__end_time' => '10:00') + $record), 'the assistant: to the night');
}

// The drawers' own rule, run as the browser runs it.
function test_ws_plan_drawers_show_the_day_a_night_took()
{
	$kit = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$mine = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar.js');

	pg_assert_true(strpos($kit, 'part.night(start, end, startTime, endTime, wholeDays)') !== false, '"Add to the plan" uses it');
	pg_assert_true(strpos($mine, 'part.night(first, last, from, until,') !== false, '"New plan" uses it');
	pg_assert_true(isset(ws_js_strings()['plan_next_day']), 'the line has its words');

	if (!preg_match('/\n        night: (function \(first, last, from, until, whole\) \{.*?\n        \}),\n/s', $kit, $match)) {
		pg_assert_true(false, 'formParts.night() is there');
		return;
	}

	if (!function_exists('exec')) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgnight');
	file_put_contents($file, 'process.env.TZ = "America/New_York";
var CFG = { locale: "en-US" };
function dateShown() {}
function t(key, day) { return day; }
function el() { return { textContent: "", hidden: true, setAttribute: function () {}, classList: { toggle: function (name, on) {} } }; }
var night = ' . $match[1] . ';
function run(values, moves) {
	var heard = {}, box = {};
	["first", "last", "from", "until"].forEach(function (name, index) {
		box[name] = { value: values[index], addEventListener: function (type, run) { heard[name] = run; } };
	});
	var whole = false;
	var part = night(box.first, box.last, box.from, box.until, function () { return whole; });
	moves.forEach(function (move) {
		if (move[0] === "whole") { whole = move[1]; part.again(); return; }
		box[move[0]].value = move[1];
		heard[move[0]]();
	});
	return [box.last.value, part.line.textContent];
}
var day = ["2026-12-24", "2026-12-24", "09:00", "10:00"], saved = ["2026-12-24", "2026-12-25", "22:00", "06:00"];
console.log(JSON.stringify([
	run(day, []),
	run(day, [["from", "22:00"], ["until", "06:00"]]),
	run(day, [["from", "22:00"], ["until", "23:00"]]),
	run(saved, []),
	run(saved, [["from", "05:00"]]),
	run(saved, [["whole", true]]),
	run(saved, [["last", "2026-12-26"]]),
	run(["2026-12-24", "2026-12-24", "09:00", "10:00"], [["last", "2026-12-25"], ["from", "11:00"], ["until", "12:00"]]),
	run(["2026-10-31", "2026-10-31", "22:00", "06:00"], []),
	run(["", "", "22:00", "06:00"], [])
]));');
	$lines = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	if ($code === 127) {
		return;
	}

	$friday = 'Friday, December 25';

	pg_assert_same(array(
		array('2026-12-24', ''),
		array('2026-12-25', $friday),
		array('2026-12-24', ''),
		array('2026-12-25', $friday),
		array('2026-12-24', ''),
		array('2026-12-24', ''),
		array('2026-12-26', ''),
		array('2026-12-25', ''),
		array('2026-11-01', 'Sunday, November 1'),
		array('', ''),
	), json_decode(implode('', $lines), true), 'a day; a night; hours typed one after the other; a saved night; to the daytime; whole days; a day chosen; two days chosen; a clock change; no day');
}
