<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words of a task's repeat on its chip: the box of
 * assets/js/workspace_recurrence.js drawn in Node, and repeatText() of
 * assets/js/workspace_task_read.js, which a rule of one's own ("every second
 * Tuesday") read as the pick list's "Custom…"; and for what the box says the
 * next copy takes from this one. The Node parts are skipped where Node cannot
 * run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What a task due on Tue 29.12.2026 says of the repeats given to it: on its
// chip, or with $notice in the box and in the line under the chips, as somebody who may change
// the task sees it or who may only read it. $pick is chosen in the list
// first. Null without Node.
function workspace_repeat_words_test_run($recurrences, $notice = false, $editable = true, $pick = null)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgrepeat') : false;

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	preg_match('/\n    function repeatText\([^)]*\) \{\n.*?\n    \}\n/s', $page = str_replace("\r\n", "\n", (string) file_get_contents($js . 'workspace_task_read.js')), $reader);
	preg_match('/\n    function nextTakes\([^)]*\) \{\n.*?\n    \}\n/s', $page, $line);
	$config = array('strings' => array(
		'repeat_none'        => 'Does not repeat',
		'repeat_weekly_on'   => 'Every week on {1}',
		'repeat_n_weeks_on'  => 'Every {1} weeks on {2}',
		'repeat_custom'      => 'Custom…',
		'repeat_follows_date' => 'FOLLOWS',
		'repeat_next_takes'  => 'TAKES',
	), 'recurrence' => array(
		'weekdays'      => array('1' => 'Mon', '2' => 'Tue', '3' => 'Wed', '4' => 'Thu', '5' => 'Fri', '6' => 'Sat', '7' => 'Sun'),
		'weekday_names' => array('1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday', '7' => 'Sunday'),
		'months'        => array(),
		'today'         => '2026-12-25',
	));

	file_put_contents($file, '
function El(tag) { this.tagName = tag; this.childNodes = []; this.attrs = {}; this.handlers = {}; this.value = ""; this.hidden = false;
	this.classList = { add: function () {}, remove: function () {}, toggle: function () {} }; }
El.prototype.appendChild = function (node) { this.childNodes.push(node); return node; };
El.prototype.setAttribute = function (name, value) { this.attrs[name] = value; };
El.prototype.addEventListener = function (name, run) { this.handlers[name] = run; };
El.prototype.all = function () { return this.childNodes.reduce(function (list, node) { return list.concat([node], node.all ? node.all() : []); }, []); };
El.prototype.querySelectorAll = function (what) { return this.all().filter(function (node) { return (what === "input:checked") ? node.checked : (what.indexOf(node.tagName) !== -1); }); };
El.prototype.querySelector = function (what) { return this.querySelectorAll(what)[0] || null; };
Object.defineProperty(El.prototype, "options", { get: function () { return this.childNodes; } });
Object.defineProperty(El.prototype, "text", { get: function () { return this.textContent; } });
Object.defineProperty(El.prototype, "selectedIndex", { get: function () { var value = this.value; return this.childNodes.findIndex(function (node) { return node.value === value; }); } });
var config = { textContent: ' . json_encode(json_encode($config)) . ' };
global.window = global;
global.document = { getElementById: function () { return config; }, createElement: function (tag) { return new El(tag); }, createTextNode: function (text) { return { textContent: text }; } };
' . file_get_contents($js . 'workspace_dates.js') . "\n" . file_get_contents($js . 'workspace_recurrence.js') . ($reader[0] ?? '') . ($line[0] ?? 'function nextTakes() { return null; }') . '
console.log(JSON.stringify(' . json_encode($recurrences) . '.map(function (recurrence) {
	var start = new El("input"); var due = new El("input"); due.value = "2026-12-29";
	var box = window.PGWsRecurrence.field({ id: 1, recurrence: recurrence }, {}, ' . json_encode($editable) . ', { dateField: function () {} },
		{ start: start, due: due, startRow: new El("div"), dueRow: new El("div"), department: new El("select") });
	var pick = ' . json_encode($pick) . ';
	if (pick) { var choice = box.node.querySelector("select"); choice.value = pick; choice.handlers.change(); }
	if (' . json_encode((bool) $notice) . ') {
		var h = { el: function (tag, name, said) { var node = new El(tag); node.textContent = said || ""; return node; }, icon: function () { return new El("i"); } };
		var line = nextTakes({ h: h, drawer: { fields: { repeat: box } } });
		return (line ? "line " + line.all().map(function (node) { return node.textContent || ""; }).join("") + ": " : "") + box.node.all().map(function (node) { return node.textContent || ""; }).filter(function (said) { return /TAKES|FOLLOWS/.test(said); }).join("|");
	}
	return repeatText({ drawer: { fields: { repeat: box } } });
})));
');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : implode("\n", array_slice($out, -12));
}

function test_workspace_repeat_words_on_the_chip()
{
	$series = array('active' => true, 'latest' => true, 'frequency' => 'weekly', 'weekdays' => array(2), 'end_date' => null, 'upcoming' => array());
	$said = workspace_repeat_words_test_run(array(
		null,
		$series + array('interval' => 1, 'label' => 'Every week on Tuesday'),
		$series + array('interval' => 2, 'label' => 'Every 2 weeks on Tuesday'),
		$series + array('interval' => 2, 'label' => ''),
		array('latest' => false) + $series + array('interval' => 2, 'label' => 'Every 2 weeks on Tuesday'),
		array('active' => false) + $series + array('interval' => 2, 'label' => 'Every 2 weeks on Tuesday'),
	));

	if ($said === null) {
		return;
	}

	pg_assert_true(is_array($said), 'the box is drawn: ' . (is_array($said) ? '' : (string) $said));
	pg_assert_same('', $said[0], 'a task that does not repeat has no chip');
	pg_assert_same('Every week on Tuesday', $said[1], 'every week');
	pg_assert_same('Every 2 weeks on Tuesday', $said[2], 'every second week, as saved');
	pg_assert_same('Every 2 weeks on Tuesday', $said[3], 'every second week, as chosen on the form');
	pg_assert_same('Every 2 weeks on Tuesday', $said[4], 'an earlier copy');
	pg_assert_same('', $said[5], 'a repeat that has ended');
}

// The newest copy is what the next one is made from, so a change made for one
// visit goes on to the later ones: said where it is true, and to somebody who
// can change the task.
function test_workspace_repeat_words_next_copy_takes()
{
	$series = array('active' => true, 'latest' => true, 'frequency' => 'weekly', 'interval' => 1, 'weekdays' => array(2), 'end_date' => null, 'upcoming' => array());
	$repeats = array(
		$series,
		array('latest' => false) + $series,
		array('active' => false) + $series,
		array('end_date' => '2026-12-31') + $series,
		null,
	);
	$said = workspace_repeat_words_test_run($repeats, true);

	if ($said === null) {
		return;
	}

	pg_assert_true(is_array($said), 'the box is drawn: ' . (is_array($said) ? '' : (string) $said));
	pg_assert_same('line TAKES: FOLLOWS TAKES', $said[0], 'the newest copy, under the chips and in the box');
	pg_assert_same('', $said[1], 'an earlier copy: its changes go nowhere');
	pg_assert_same('', $said[2], 'a repeat that has ended');
	pg_assert_same('FOLLOWS', $said[3], 'the end date leaves no next copy');
	pg_assert_same('', $said[4], 'a task that does not repeat');

	$read = workspace_repeat_words_test_run(array($series), true, false);
	pg_assert_same('FOLLOWS', $read[0], 'somebody who may only read');

	$off = workspace_repeat_words_test_run(array($series), true, true, 'none');
	pg_assert_same('', $off[0], 'the repeat switched off in the box');
}
