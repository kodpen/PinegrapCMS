<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day of the month a repeating task keeps when its rule is
 * changed while the newest copy sits on a short month's last day:
 * ws_recurrence_kept_anchor() in includes/workspace/recurrence.php and its
 * twin in the task drawer (assets/js/workspace_recurrence.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');

// name => array(anchor, frequency, interval, newest copy's day, new
// frequency, new interval, the first three dates after the change)
function workspace_task_repeat_kept_day_cases()
{
	return array(
		'31st cut by February'          => array('2027-01-31', 'monthly', 1, '2027-02-28', 'monthly', 1, array('2027-03-31', '2027-04-30', '2027-05-31')),
		'30th cut by February'          => array('2027-01-30', 'monthly', 1, '2027-02-28', 'monthly', 1, array('2027-03-30', '2027-04-30', '2027-05-30')),
		'29th cut by February'          => array('2027-01-29', 'monthly', 1, '2027-02-28', 'monthly', 1, array('2027-03-29', '2027-04-29', '2027-05-29')),
		'31st in a leap February'       => array('2028-01-31', 'monthly', 1, '2028-02-29', 'monthly', 1, array('2028-03-31', '2028-04-30', '2028-05-31')),
		'29th in a leap February'       => array('2028-01-29', 'monthly', 1, '2028-02-29', 'monthly', 1, array('2028-03-29', '2028-04-29', '2028-05-29')),
		'31st cut by April'             => array('2027-01-31', 'monthly', 1, '2027-04-30', 'monthly', 1, array('2027-05-31', '2027-06-30', '2027-07-31')),
		'every 2 months from February'  => array('2027-01-31', 'monthly', 1, '2027-02-28', 'monthly', 2, array('2027-04-30', '2027-06-30', '2027-08-31')),
		'every 12 months from February' => array('2027-01-31', 'monthly', 1, '2027-02-28', 'monthly', 12, array('2028-02-29', '2029-02-28', '2030-02-28')),
		'every 2 months to every month' => array('2026-12-31', 'monthly', 2, '2027-02-28', 'monthly', 1, array('2027-03-31', '2027-04-30', '2027-05-31')),
		'yearly on 29 February'         => array('2024-02-29', 'yearly', 1, '2027-02-28', 'yearly', 1, array('2028-02-29', '2029-02-28', '2030-02-28')),
		'a full month needs nothing'    => array('2027-01-31', 'monthly', 1, '2027-03-31', 'monthly', 1, array('2027-04-30', '2027-05-31', '2027-06-30')),
		'truly the 28th'                => array('2027-01-28', 'monthly', 1, '2027-02-28', 'monthly', 1, array('2027-03-28', '2027-04-28', '2027-05-28')),
		'truly the 28th, first copy'    => array('2027-02-28', 'monthly', 1, '2027-02-28', 'monthly', 1, array('2027-03-28', '2027-04-28', '2027-05-28')),
		'a day off the series'          => array('2027-01-31', 'monthly', 2, '2027-02-28', 'monthly', 2, array('2027-04-28', '2027-06-28', '2027-08-28')),
		'monthly made yearly'           => array('2027-01-31', 'monthly', 1, '2027-02-28', 'yearly', 1, array('2028-02-28', '2029-02-28', '2030-02-28')),
		'every day'                     => array('2027-01-31', 'daily', 1, '2027-02-28', 'daily', 2, array('2027-03-02', '2027-03-04', '2027-03-06')),
		'every week'                    => array('2027-01-31', 'weekly', 1, '2027-02-28', 'weekly', 1, array('2027-03-07', '2027-03-14', '2027-03-21')),
	);
}

function test_workspace_task_repeat_kept_day_on_the_server()
{
	foreach (workspace_task_repeat_kept_day_cases() as $name => $case) {
		$series = array('status' => 'active', 'anchor_date' => $case[0], 'frequency' => $case[1], 'interval_count' => $case[2], 'weekdays' => 0);
		$rule = array('frequency' => $case[4], 'interval_count' => $case[5], 'weekdays' => 0);
		$rule['anchor_date'] = ws_recurrence_kept_anchor($series, $rule, $case[3]);
		$date = $case[3];
		$k = 0;
		$dates = array();

		for ($i = 0; $i < 3; $i++) {
			$date = ws_recurrence_next($rule, $date, $k);
			$dates[] = $date;
		}

		pg_assert_same($case[6], $dates, $name);
	}
}

function test_workspace_task_repeat_kept_day_needs_a_running_series()
{
	$rule = array('frequency' => 'monthly', 'interval_count' => 1, 'weekdays' => 0);
	$series = $rule + array('status' => 'ended', 'anchor_date' => '2027-01-31');

	pg_assert_same('2027-02-28', ws_recurrence_kept_anchor(null, $rule, '2027-02-28'), 'a task that did not repeat');
	pg_assert_same('2027-02-28', ws_recurrence_kept_anchor($series, $rule, '2027-02-28'), 'a stopped repeat set again');
	pg_assert_same('2027-02-28', ws_recurrence_kept_anchor(array('status' => 'active', 'anchor_date' => null) + $series, $rule, '2027-02-28'), 'a series with no anchor');
	pg_assert_same('2027-01-31', ws_recurrence_kept_anchor(array('status' => 'active') + $series, $rule, '2027-02-28'), 'a running one keeps the 31st');
}

// The words and the next dates the drawer shows once the end date is set;
// null without Node.
function workspace_task_repeat_kept_day_drawer($cases)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgkept') : false;

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$config = array('strings' => array('repeat_monthly_on' => 'day {1}'), 'recurrence' => array('today' => '2027-02-01', 'weekdays' => array(), 'weekday_names' => array(), 'months' => array()));

	file_put_contents($file, '
function El(tag) { this.tagName = tag; this.childNodes = []; this.handlers = {}; this.value = "";
	this.classList = { add: function () {}, remove: function () {}, toggle: function () {} }; }
El.prototype.appendChild = function (node) { this.childNodes.push(node); return node; };
El.prototype.setAttribute = function () {};
El.prototype.addEventListener = function (name, run) { this.handlers[name] = run; };
El.prototype.all = function () { return this.childNodes.reduce(function (list, node) { return list.concat([node], node.all ? node.all() : []); }, []); };
El.prototype.querySelectorAll = function () { return []; };
var config = { textContent: ' . json_encode(json_encode($config)) . ' };
global.window = global;
global.document = { getElementById: function () { return config; }, createElement: function (tag) { return new El(tag); }, createTextNode: function (text) { return { textContent: text }; } };
' . file_get_contents($js . 'workspace_dates.js') . "\n" . file_get_contents($js . 'workspace_recurrence.js') . '
window.PGWsDates.text = function (stamp) { return new Date(stamp * 1000).toISOString().slice(0, 10); };
console.log(JSON.stringify(' . json_encode($cases) . '.map(function (item) {
	var start = new El("input"); var due = new El("input"); due.value = item.due;
	var box = window.PGWsRecurrence.field({ id: 1, recurrence: item.recurrence }, {}, true, { dateField: function () {} },
		{ start: start, due: due, startRow: new El("div"), dueRow: new El("div"), department: new El("select") });
	if (item.typed) { due.value = item.typed; }
	var ends = box.node.all().filter(function (node) { return (node.tagName === "select") && node.childNodes.some(function (option) { return option.value === "never"; }); })[0];
	var until = box.node.all().filter(function (node) { return (node.tagName === "input") && !node.type; })[0];
	ends.value = "on"; until.value = "2040-12-31"; ends.handlers.change();
	// The stand-in page keeps the dates drawn before: the last three count.
	return { words: box.words().split(" · ")[0], dates: box.node.all().filter(function (node) { return String(node.className || "").indexOf("ws-when-date") === 0; })
		.map(function (node) { return node.childNodes[node.childNodes.length - 1].textContent; }).slice(-3) };
})));
');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : implode("\n", array_slice($out, -12));
}

function test_workspace_task_repeat_kept_day_in_the_drawer()
{
	$cases = array();
	$names = array();
	$expected = array();

	foreach (workspace_task_repeat_kept_day_cases() as $name => $case) {
		// The drawer opens on the saved rule: only its end is changed here.
		if (($case[1] !== $case[4]) || ($case[2] !== $case[5])) {
			continue;
		}

		$cases[] = array('due' => $case[3], 'recurrence' => array('active' => true, 'latest' => true, 'frequency' => $case[1], 'interval' => $case[2],
			'weekdays' => array(), 'end_date' => null, 'anchor_date' => $case[0], 'base_date' => $case[3], 'moved_from' => null, 'upcoming' => array(), 'label' => 'saved'));
		$names[] = $name;
		$expected[] = $case[6];
	}

	$cases[] = array('typed' => '2027-02-20') + $cases[0];
	$said = workspace_task_repeat_kept_day_drawer($cases);

	if ($said === null) {
		return;
	}

	pg_assert_true(is_array($said), 'the box is drawn: ' . (is_array($said) ? '' : (string) $said));

	foreach ($names as $i => $name) {
		pg_assert_same($expected[$i], $said[$i]['dates'], $name . ', in the drawer');
	}

	pg_assert_same('day 31', $said[0]['words'], 'the rule in words keeps the 31st');
	pg_assert_same(array('2027-03-20', '2027-04-20', '2027-05-20'), $said[count($names)]['dates'], 'a due day typed is the new day');
}
