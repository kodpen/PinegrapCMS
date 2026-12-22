<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the period the Planning Board and the Work Calendar stand on
 * while an answer is awaited (startBoard() and startCalendar() in
 * assets/js/workspace.js, run whole in Node over a stand-in page): quick
 * arrow presses all count, only the answer to the latest question is drawn,
 * and a failed one leaves the arrows at the period on the screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the steps on one of the two screens and returns what they noted;
// null without Node. The steps read: step(-1|0|1) presses an arrow or
// "Today", asked() lists the periods asked for, answer(n) and refuse(n)
// settle the nth question, shown() is the period the bar names, errors the
// failures told.
function workspace_board_calendar_steps_run($screen, $steps)
{
	if (!function_exists('exec')) {
		return null;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$start = strpos($source, "\n    function " . $screen . '(');
	$body = substr($source, $start, strpos($source, "\n    }\n", $start) - $start + 7);

	$script = 'process.env.TZ = "UTC";
var SCREEN = ' . json_encode($screen) . ', BODY = ' . json_encode($body) . ';
// Any part of the page the steps do not look at: callable, every property
// another of its kind.
function part() {
	var held = {};
	return new Proxy(function () {}, {
		get: function (target, key) {
			if (key === Symbol.toPrimitive) { return function () { return ""; }; }
			if (typeof key === "symbol") { return undefined; }
			if (!(key in held)) { held[key] = part(); }
			return held[key];
		},
		set: function (target, key, value) { held[key] = value; return true; },
		apply: function () { return part(); }
	});
}
var questions = [], conflicts = [], errors = [], controls = [], onStep, name = part(), moved = null;
var known = {
	CFG: { board_from: "2030-01-07", urls: { calendar: "calendar" }, event_kinds: {} },
	BOOT: { people: [], me: { id: 1 }, priorities: {}, statuses: {} },
	params: function () { return SCREEN === "startCalendar" ? { month: "2030-01" } : {}; },
	window: {}, history: {},
	fail: function (error) { errors.push(error.message); },
	el: function (tag, className) { return /ws-bar-range|ws-cal-title/.test(className || "") ? name : part(); },
	barSteps: function (before, now, after, press) { onStep = press; return part(); },
	eventForm: function (event, defaults, done) { moved = done; },
	lookButton: function (className) {
		var node = part();
		node.addEventListener = function (type, run) { if (/pg-button-fill/.test(className)) { controls.add = run; } };
		return node;
	},
	formParts: {
		seg: function (label, options, pick) { controls.span = pick; return { node: part(), items: { 7: part(), 14: part(), tasks: part(), talk: part(), events: part() } }; },
		switchRow: function () { return { input: part(), row: part() }; },
		select: function () {
			var node = part();
			node.addEventListener = function (type, run) { if (!node.heard) { node.run = run; node.heard = true; } };
			node.heard = false;
			controls.push(node);
			return node;
		}
	},
	api: function (action, sent) {
		return new Promise(function (resolve, reject) {
			(action === "ws_conflicts" ? conflicts : questions).push({ sent: JSON.parse(JSON.stringify(sent)), resolve: resolve, reject: reject });
		});
	}
};
var page = new Proxy(known, {
	has: function (target, key) { return (typeof key === "string") && ((key in target) || !(key in globalThis)); },
	get: function (target, key) { if (typeof key === "symbol") { return undefined; } if (!(key in target)) { target[key] = part(); } return target[key]; }
});
function settled() { return new Promise(function (done) { setTimeout(done, 0); }); }
function step(way) { onStep(way); }
function asked() { return questions.map(function (one) { return one.sent.from || one.sent.month; }); }
function shown() { return String(name.textContent); }
function answer(index) {
	var sent = questions[index].sent;
	var month = sent.month || "2030-06";
	questions[index].resolve(SCREEN === "startBoard"
		? { from: sent.from, days: [{ label: sent.from }, { label: sent.days }], rows: [], person_id: sent.person_id }
		: { month: month, label: month, weekdays: [], weeks: [], totals: {}, people: [], top_channels: [], person_id: sent.person_id });
	return settled();
}
function refuse(index) { questions[index].reject(new Error("refused " + index)); return settled(); }
new Function("page", "with (page) { " + BODY + "; " + SCREEN + "(part()); }")(page);
(async function () {
	var out = {};
	' . $steps . '
	console.log(JSON.stringify(out));
})().catch(function (error) { console.log(JSON.stringify({ error: error.stack })); });';

	$file = @tempnam(sys_get_temp_dir(), 'pgstepsjs');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code === 127) {
		return null;
	}

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function workspace_board_calendar_steps_check($screen, $steps, $expected, $why)
{
	$result = workspace_board_calendar_steps_run($screen, $steps);

	if ($result !== null) {
		pg_assert_same($expected, $result, $why);
	}
}

function test_workspace_board_calendar_steps_two_quick_presses_both_count()
{
	$steps = 'await answer(0); step(1); step(1); out.asked = asked(); await answer(2); out.second = shown(); await answer(1); out.late = shown(); step(-1); out.next = asked().pop();';

	workspace_board_calendar_steps_check('startCalendar', $steps, array(
		'asked' => array('2030-01', '2030-02', '2030-03'), 'second' => '2030-03', 'late' => '2030-03', 'next' => '2030-02',
	), 'the Work Calendar goes two months on and stays there');
	workspace_board_calendar_steps_check('startBoard', $steps, array(
		'asked' => array('2030-01-07', '2030-01-14', '2030-01-21'), 'second' => '2030-01-21 – 7', 'late' => '2030-01-21 – 7', 'next' => '2030-01-14',
	), 'the Planning Board goes two weeks on and stays there');
}

function test_workspace_board_calendar_steps_go_over_the_year_and_before_the_first_answer()
{
	workspace_board_calendar_steps_check('startCalendar', 'step(-1); step(-1); step(1); step(1); step(1); out.asked = asked();', array(
		'asked' => array('2030-01', '2029-12', '2029-11', '2029-12', '2030-01', '2030-02'),
	), 'a press before the first answer counts, over the turn of the year');
}

// "Today" pressed while a step is awaited: the step's late answer stays off
// the screen, and an arrow pressed after it counts from today.
function test_workspace_board_calendar_steps_today_wins_over_a_late_step()
{
	workspace_board_calendar_steps_check('startBoard', 'await answer(0); step(1); step(0); await answer(2); await answer(1); out.shown = shown(); step(0); step(1); out.next = asked().pop();', array(
		'shown' => '2030-01-07 – 7', 'next' => '2030-01-14',
	), 'the Planning Board');
	workspace_board_calendar_steps_check('startCalendar', 'await answer(0); step(1); step(0); await answer(2); await answer(1); out.shown = shown(); step(0); step(1); out.next = asked().pop();', array(
		'shown' => '2030-06', 'next' => '2030-07',
	), 'the Work Calendar, from the month the server calls this one');
	workspace_board_calendar_steps_check('startCalendar', 'var now = new Date(); step(0); step(1); out.months = (parseInt(asked().pop().slice(0, 4), 10) * 12 + parseInt(asked().pop().slice(5), 10)) - (now.getFullYear() * 12 + now.getMonth() + 1);', array(
		'months' => 1,
	), 'before the server has said which month it is, the reader\'s clock does');
}

// A filter changed and a plan item saved while a step is awaited ask for the
// period stepped to, and the answers before them are dropped, the person
// they name with them.
function test_workspace_board_calendar_steps_filters_and_writes_keep_the_period_asked_for()
{
	$steps = 'await answer(0); step(1); controls[0].value = "5"; controls[0].run(); out.filter = [asked().pop(), questions[2].sent.person_id];
		await answer(1); out.waits = shown(); %s out.write = [asked().pop(), questions[3].sent.person_id]; await answer(2); await answer(3); out.shown = shown();';

	workspace_board_calendar_steps_check('startBoard', sprintf($steps, 'controls.add(); moved();'), array(
		'filter' => array('2030-01-14', 5), 'waits' => '2030-01-07 – 7', 'write' => array('2030-01-14', 5), 'shown' => '2030-01-14 – 7',
	), 'the Planning Board');
	workspace_board_calendar_steps_check('startCalendar', sprintf($steps, 'controls[0].run();'), array(
		'filter' => array('2030-02', 5), 'waits' => '2030-01', 'write' => array('2030-02', 5), 'shown' => '2030-02',
	), 'the Work Calendar');
}

// The latest question refused: it is told, and the arrow asks for the same
// period again. An older one refused says nothing and moves nothing.
function test_workspace_board_calendar_steps_a_failed_answer_goes_back_to_the_period_shown()
{
	$steps = 'await answer(0); step(1); await refuse(1); out.told = errors.slice(); step(1); out.again = asked().pop();
		step(1); await refuse(2); out.older = errors.length; await answer(3); out.shown = shown();';

	workspace_board_calendar_steps_check('startBoard', $steps, array(
		'told' => array('refused 1'), 'again' => '2030-01-14', 'older' => 1, 'shown' => '2030-01-21 – 7',
	), 'the Planning Board');
	workspace_board_calendar_steps_check('startCalendar', $steps, array(
		'told' => array('refused 1'), 'again' => '2030-02', 'older' => 1, 'shown' => '2030-03',
	), 'the Work Calendar');
}

// The clash count follows the weeks on the screen: counted again when a step
// failed, and an older count's failure does not hide the newer one.
function test_workspace_board_calendar_steps_clashes_follow_the_board()
{
	workspace_board_calendar_steps_check('startBoard', 'await answer(0); step(1); await refuse(1); out.counted = conflicts.map(function (one) { return one.sent.from; });', array(
		'counted' => array('2030-01-07', '2030-01-14', '2030-01-07'),
	), 'the clashes of the week that stayed');
}
