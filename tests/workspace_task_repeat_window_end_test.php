<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A repeating task with a last day whose due date is changed in its window:
 * the last day the window shows and sends moves as the Planning Board moves
 * it, so as many copies follow as before (assets/js/workspace_recurrence.js,
 * the twin of ws_recurrence_moved_end()).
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

// What the window sends after each case's steps, null without Node. A case:
// recurrence (the repeat as the server gives it), due, and steps, each
// array(field, value) with the field due, until, ends or choice.
function workspace_task_repeat_window_end_sent($cases)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgwinend') : false;

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$config = array('strings' => array(), 'recurrence' => array('today' => '2027-01-01', 'weekdays' => array('1' => 'Mo', '2' => 'Tu', '3' => 'We', '4' => 'Th', '5' => 'Fr', '6' => 'Sa', '7' => 'Su'), 'weekday_names' => array(), 'months' => array()));

	file_put_contents($file, '
function El(tag) { this.tagName = tag; this.childNodes = []; this.handlers = {}; this.value = "";
	this.classList = { add: function () {}, remove: function () {}, toggle: function () {} }; }
El.prototype.appendChild = function (node) { this.childNodes.push(node); return node; };
El.prototype.setAttribute = function () {};
El.prototype.addEventListener = function (name, run) { (this.handlers[name] = this.handlers[name] || []).push(run); };
El.prototype.tell = function (name) { (this.handlers[name] || []).forEach(function (run) { run(); }); };
El.prototype.all = function () { return this.childNodes.reduce(function (list, node) { return list.concat([node], node.all ? node.all() : []); }, []); };
El.prototype.querySelectorAll = function () { return this.all().filter(function (node) { return (node.tagName === "input") && node.checked; }); };
El.prototype.querySelector = function () { return null; };
var config = { textContent: ' . json_encode(json_encode($config)) . ' };
global.window = global;
global.document = { getElementById: function () { return config; }, createElement: function (tag) { return new El(tag); }, createTextNode: function (text) { return { textContent: text }; } };
' . file_get_contents($js . 'workspace_dates.js') . "\n" . file_get_contents($js . 'workspace_recurrence.js') . '
window.PGWsDates.text = function (stamp) { return new Date(stamp * 1000).toISOString().slice(0, 10); };
console.log(JSON.stringify(' . json_encode(array_values($cases)) . '.map(function (item) {
	var at = { start: new El("input"), due: new El("input") };
	at.due.value = item.due;
	var box = window.PGWsRecurrence.field({ id: 7, recurrence: item.recurrence }, {}, true, { dateField: function () {} },
		{ start: at.start, due: at.due, startRow: new El("div"), dueRow: new El("div"), department: new El("select") });
	var lists = box.node.all().filter(function (node) { return node.tagName === "select"; });
	var holds = function (value) { return lists.filter(function (node) { return node.childNodes.some(function (option) { return option.value === value; }); })[0]; };
	at.choice = holds("custom");
	at.ends = holds("never");
	at.until = box.node.all().filter(function (node) { return (node.tagName === "input") && !node.type; })[0];
	item.steps.forEach(function (step) { at[step[0]].value = step[1]; at[step[0]].tell("change"); });
	return box.value();
})));
');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : implode("\n", array_slice($out, -12));
}

function workspace_task_repeat_window_end_case($rule, $due, $steps, $stands_for = '')
{
	return array(
		'recurrence' => $rule + array('active' => true, 'latest' => true, 'interval' => 1, 'weekdays' => array(), 'anchor_date' => $due, 'end_date' => null,
			'base_date' => ($stands_for !== '') ? $stands_for : $due, 'moved_from' => ($stands_for !== '') ? $stands_for : null, 'lead_days' => 0, 'upcoming' => array(), 'label' => ''),
		'due'        => $due,
		'steps'      => $steps,
	);
}

function test_workspace_task_repeat_window_end_moves_as_on_the_board()
{
	$cases = array(
		'the last copy but one'        => array(array('frequency' => 'weekly', 'end_date' => '2027-01-13'), '2027-01-06', '2027-01-07', '2027-01-14'),
		'kept on its weekday'          => array(array('frequency' => 'weekly', 'weekdays' => array(3), 'end_date' => '2027-01-13'), '2027-01-06', '2027-01-07', '2027-01-14'),
		'the same weekday a week on'   => array(array('frequency' => 'weekly', 'weekdays' => array(3), 'end_date' => '2027-01-27'), '2027-01-06', '2027-01-13', '2027-02-03'),
		'a day back'                   => array(array('frequency' => 'weekly', 'end_date' => '2027-02-03'), '2027-01-06', '2027-01-05', '2027-02-02'),
		'every day'                    => array(array('frequency' => 'daily', 'end_date' => '2027-01-20'), '2027-01-16', '2027-01-18', '2027-01-22'),
		'every 3 days'                 => array(array('frequency' => 'daily', 'interval' => 3, 'end_date' => '2027-01-20'), '2027-01-16', '2027-01-18', '2027-01-22'),
		'every month'                  => array(array('frequency' => 'monthly', 'end_date' => '2027-04-16'), '2027-01-16', '2027-01-20', '2027-04-20'),
		'31 January a day back'        => array(array('frequency' => 'monthly', 'end_date' => '2027-04-30'), '2027-01-31', '2027-01-30', '2027-04-30'),
		'a February cut from the 31st' => array(array('frequency' => 'monthly', 'anchor_date' => '2027-01-31', 'end_date' => '2027-03-31'), '2027-02-28', '2027-03-01', '2027-04-01'),
		'every 2 months'               => array(array('frequency' => 'monthly', 'interval' => 2, 'end_date' => '2027-06-01'), '2027-01-16', '2027-01-20', '2027-05-20'),
		'every year'                   => array(array('frequency' => 'yearly', 'end_date' => '2029-05-02'), '2027-05-02', '2027-05-03', '2029-05-03'),
		'no copy left'                 => array(array('frequency' => 'monthly', 'end_date' => '2027-02-10'), '2027-01-16', '2027-01-20', '2027-01-20'),
		'no last day'                  => array(array('frequency' => 'weekly'), '2027-01-06', '2027-01-07', ''),
		'put off to a Monday'          => array(array('frequency' => 'weekly', 'weekdays' => array(6), 'anchor_date' => '2027-01-16', 'end_date' => '2027-02-06'), '2027-02-01', '2027-01-31', '2027-02-07', '2027-01-30'),
	);
	$run = array();

	foreach ($cases as $name => $case) {
		$run[$name] = workspace_task_repeat_window_end_case($case[0], $case[1], array(array('due', $case[2])), $case[4] ?? '');

		// The board's own answer to the same move.
		$series = array('id' => 9, 'status' => 'active', 'last_task_id' => 7, 'frequency' => $case[0]['frequency'], 'interval_count' => $case[0]['interval'] ?? 1,
			'weekdays' => ws_recurrence_days_mask($case[0]['weekdays'] ?? array()), 'anchor_date' => $case[0]['anchor_date'] ?? $case[1], 'end_date' => $case[0]['end_date'] ?? null);
		$before = array('id' => 7, 'start_date' => null, 'due_date' => $case[1], 'recurrence_date' => $case[4] ?? '');
		$rule = ws_recurrence_moved_rule($series, $before, array('due_date' => $case[2]) + $before, true);

		pg_assert_same($case[3], $rule['end_date'], $name . ': on the board');
	}

	$sent = workspace_task_repeat_window_end_sent($run);

	if ($sent === null) {
		return;
	}

	pg_assert_true(is_array($sent), 'the window runs: ' . (is_string($sent) ? $sent : ''));

	foreach (array_keys($cases) as $i => $name) {
		pg_assert_same($cases[$name][3], $sent[$i]['end_date'], $name . ': in the window');
	}
}

function test_workspace_task_repeat_window_end_left_alone()
{
	$weekly = array('frequency' => 'weekly', 'end_date' => '2027-01-13');
	$cases = array(
		'the old day chosen again'     => array(workspace_task_repeat_window_end_case($weekly, '2027-01-06', array(array('due', '2027-01-07'), array('due', '2027-01-06'))), '2027-01-13'),
		'a last day typed before'      => array(workspace_task_repeat_window_end_case($weekly, '2027-01-06', array(array('until', '2027-03-03'), array('due', '2027-01-07'))), '2027-03-03'),
		'a last day typed after'       => array(workspace_task_repeat_window_end_case($weekly, '2027-01-06', array(array('due', '2027-01-07'), array('until', '2027-03-03'), array('due', '2027-01-08'))), '2027-03-03'),
		'the end taken off'            => array(workspace_task_repeat_window_end_case($weekly, '2027-01-06', array(array('ends', 'never'), array('due', '2027-01-07'))), ''),
		'another rule chosen'          => array(workspace_task_repeat_window_end_case($weekly, '2027-01-06', array(array('due', '2027-01-07'), array('choice', 'daily'))), '2027-01-13'),
		'days chosen by name'          => array(workspace_task_repeat_window_end_case(array('weekdays' => array(3, 6)) + $weekly, '2027-01-06', array(array('due', '2027-01-07'))), '2027-01-13'),
		'every working day'            => array(workspace_task_repeat_window_end_case(array('weekdays' => array(1, 2, 3, 4, 5)) + $weekly, '2027-01-06', array(array('due', '2027-01-07'))), '2027-01-13'),
		'a repeat that ended'          => array(workspace_task_repeat_window_end_case(array('active' => false) + $weekly, '2027-01-06', array(array('due', '2027-01-07'), array('choice', 'weekly'))), ''),
	);
	$sent = workspace_task_repeat_window_end_sent(array_column($cases, 0));

	if ($sent === null) {
		return;
	}

	pg_assert_true(is_array($sent), 'the window runs: ' . (is_string($sent) ? $sent : ''));

	foreach (array_keys($cases) as $i => $name) {
		pg_assert_same($cases[$name][1], $sent[$i]['end_date'], $name);
	}
}
