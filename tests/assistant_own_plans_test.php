<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI reading a person's own plans in their own talk
 * (includes/workspace/ai_own_plans.php): the switch off until pressed, the
 * rule of the tool, a call refused outside it, what the model is told of a
 * plan, and nothing of it carried into a channel.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_personal_plans.php');

function assistant_own_plans_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Off for everybody; the session keeps it, and only Pinegrap AI's talk has it.
function test_assistant_own_plans_switch_lives_in_the_session()
{
	$kept = $_SESSION['pg_assistant_panel_plans'] ?? null;
	unset($_SESSION['pg_assistant_panel_plans']);

	pg_assert_false(ws_ai_own_plans_on(), 'off until the person turns it on');
	pg_assert_true(ws_ai_own_plans_keep_switch(true));
	pg_assert_true(ws_ai_own_plans_on(), 'kept');
	pg_assert_false(ws_ai_own_plans_keep_switch(false));
	pg_assert_same(null, ws_ai_own_plans_view('claude'), 'Claude reads plans through the person\'s own connection');

	if ($kept !== null) {
		$_SESSION['pg_assistant_panel_plans'] = $kept;
	} else {
		unset($_SESSION['pg_assistant_panel_plans']);
	}
}

// Every condition of the rule, each one missing in turn.
function test_assistant_own_plans_offered_only_in_the_own_talk_with_the_switch_on()
{
	$row = array('id' => 5, 'requested_by' => 7, 'channel_id' => 40, 'message_id' => 90, 'status' => 'running', 'agent' => 'ai');
	$talk = array('id' => 40, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 7);
	$asker = array('id' => 7, 'member' => true);
	$on = array('own_plans' => 1);
	$team = array(7, 8);

	pg_assert_true(ws_ai_own_plans_allowed($row, $talk, $asker, $on, $team), 'the own talk, the switch on, on the team');
	pg_assert_false(ws_ai_own_plans_allowed($row, $talk, $asker, array(), $team), 'the switch off');
	pg_assert_false(ws_ai_own_plans_allowed($row, $talk, $asker, $on, array(8)), 'off the team');
	pg_assert_false(ws_ai_own_plans_allowed($row, $talk, null, $on, $team), 'nobody');
	pg_assert_false(ws_ai_own_plans_allowed($row, $talk, array('id' => 8), $on, $team), 'for somebody else');
	pg_assert_false(ws_ai_own_plans_allowed(array('requested_by' => 8) + $row, $talk, array('id' => 8), $on, $team), 'another person\'s talk');
	pg_assert_false(ws_ai_own_plans_allowed($row, array('kind' => 'channel', 'assistant' => '') + $talk, $asker, $on, $team), 'a channel');
	pg_assert_false(ws_ai_own_plans_allowed($row, array('kind' => 'thread', 'assistant' => '') + $talk, $asker, $on, $team), 'a discussion');
	pg_assert_false(ws_ai_own_plans_allowed($row, array('assistant' => 'claude') + $talk, $asker, $on, $team), 'Claude\'s talk');
	pg_assert_false(ws_ai_own_plans_allowed($row, null, $asker, $on, $team), 'no channel');
	pg_assert_false(ws_ai_own_plans_allowed(array('status' => 'answered') + $row, $talk, $asker, $on, $team), 'a closed request');

	foreach (array('note_id', 'task_id', 'page_id', 'assist_job_id', 'mcp_server_id') as $column) {
		pg_assert_false(ws_ai_own_plans_allowed(array($column => 3) + $row, $talk, $asker, $on, $team), $column);
	}
}

// A call written as text is read as a call, and refused by the same rule.
function test_assistant_own_plans_written_call_is_refused()
{
	$calls = ws_ai_text_calls('functions.read_my_plans({"from": "2026-12-22"})');

	pg_assert_same('read_my_plans', $calls[0]['name'] ?? '', 'read as a call');

	$told = ws_ai_own_plans_tool_run(array('id' => 0, 'requested_by' => 7, 'channel_id' => 3, 'status' => 'running'), array('id' => 7), array('from' => '2026-12-22'));

	pg_assert_contains('only in their own talk', $told['error'] ?? '', 'where the plans are read');
	pg_assert_contains('Read my plans', $told['error'], 'and how');
	pg_assert_same(array('error'), array_keys($told), 'nothing else');
	pg_assert_same(array(), ws_ai_own_plans_tools(function () {
		return array('offered');
	}, array('id' => 0, 'requested_by' => 7), array('id' => 7)), 'not offered either');
}

// The daily digest and a flow's job name no such tool.
function test_assistant_own_plans_not_in_other_requests()
{
	pg_assert_false(strpos(assistant_own_plans_test_source('includes/workspace/digest_ai.php'), 'read_my_plans') !== false);
	pg_assert_false(strpos(assistant_own_plans_test_source('includes/workspace/assist_jobs.php'), 'read_my_plans') !== false);
	pg_assert_contains("'- ' . ws_ai_own_plans_rule(),", assistant_own_plans_test_source('includes/workspace/ai.php'), 'every request is told where plans are read');
}

// Both reads end at the gate that leaves another person's plan out.
function test_assistant_own_plans_only_the_askers_own()
{
	$source = assistant_own_plans_test_source('includes/workspace/ai_own_plans.php');

	pg_assert_contains('ws_personal_plans_between($me, $span[0], $span[1], false, true)', $source, 'the own plans alone');
	pg_assert_same(2, substr_count($source, 'ws_personal_plan_can_edit($me, $plan)'), 'the list and the one plan ask whose it is');
	pg_assert_same(2, substr_count($source, 'ws_personal_plan_for_reader($me, $plan)'), 'read as its owner reads it');
	pg_assert_false(ws_personal_plan_can_edit(7, array('id' => 1, 'user_id' => 8, 'visibility' => 'team'), array(7, 8)), 'one opened to the team is not theirs');
	pg_assert_false((bool) preg_match('/\b(INSERT|UPDATE|DELETE)\b/', $source), 'nothing is written');
}

function test_assistant_own_plans_line()
{
	$plan = array('id' => 4, 'title' => 'Dentist', 'note' => str_repeat('a', 400), 'all_day' => false, 'start' => '2026-12-23', 'end' => '2026-12-23', 'start_time' => '10:00', 'end_time' => '10:30', 'visibility' => 'people', 'people' => array(8), 'repeat' => '');
	$line = ws_ai_own_plans_line($plan, array(), false);

	pg_assert_same('2026-12-23 10:00', $line['start']);
	pg_assert_same('2026-12-23 10:30', $line['end']);
	pg_assert_same(WS_AI_OWN_PLANS_NOTE, mb_strlen($line['note']), 'a long note is cut in a list');
	pg_assert_same(400, mb_strlen(ws_ai_own_plans_line($plan, array(), true)['note']), 'whole for one plan');
	pg_assert_false(isset($line['people']) || isset($line['times']), 'who else sees it is not told');

	$weekly = ws_ai_own_plans_line(array('repeat' => 'weekly', 'repeat_every' => 2, 'all_day' => true, 'start_time' => '', 'end_time' => '') + $plan,
		array(array('start' => '2026-12-23', 'start_time' => ''), array('start' => '2027-01-06', 'start_time' => '')), false);
	pg_assert_same('2026-12-23', $weekly['start'], 'days alone');
	pg_assert_same(array('2026-12-23', '2027-01-06'), $weekly['times']);
	pg_assert_same(2, $weekly['repeat_every']);
}

// A request that read plans proposes nothing a channel's members get.
function test_assistant_own_plans_stay_out_of_channels()
{
	$read = array('own_plans_read' => 1);

	foreach (ws_ai_own_plans_channel_kinds() as $kind) {
		pg_assert_true(ws_ai_own_plans_kept_in($read, 'propose_change', array('type' => $kind)) !== '', $kind);
	}

	pg_assert_true(ws_ai_own_plans_kept_in($read, 'propose_change', array('type' => ' Channel_File ')) !== '', 'however it is written');
	pg_assert_same('', ws_ai_own_plans_kept_in($read, 'propose_change', array('type' => 'product')), 'another record');
	pg_assert_same('', ws_ai_own_plans_kept_in($read, 'read_channel', array()), 'a read');
	pg_assert_same('', ws_ai_own_plans_kept_in(array('own_plans' => 1), 'propose_change', array('type' => 'channel_file')), 'no plan read');
	pg_assert_same('', ws_ai_own_plans_kept_in($read, 'propose_change', array('type' => array('x'))), 'a malformed kind');
}

// A later line of the same conversation is told the answer that named a
// plan: its request is kept in as the one that read it, until New
// conversation.
function test_assistant_own_plans_later_lines_are_kept_in_too()
{
	$requests = array(
		array('id' => 1, 'message_id' => 5),
		array('id' => 2, 'message_id' => 8),
		array('id' => 3, 'message_id' => 11),
	);
	$read = function ($request_id) {
		return ($request_id >= 2) ? array('own_plans_read' => 1) : array();
	};

	pg_assert_same(8, ws_ai_own_plans_first($requests, $read), 'the line whose request read a plan first, answered or not');
	pg_assert_same(0, ws_ai_own_plans_first($requests, function () {
		return array('own_plans' => 1);
	}), 'the switch on, no plan read');
	pg_assert_same(0, ws_ai_own_plans_first(array(), $read), 'a new conversation');

	$source = assistant_own_plans_test_source('includes/workspace/ai_own_plans.php');
	$keep = substr($source, strpos($source, 'function ws_ai_own_plans_keep('), 1600);
	$run = substr($source, strpos($source, 'function ws_ai_own_plans_tool_run('), 4200);

	pg_assert_contains('ws_ai_own_plans_since(', $keep, 'a line sent after a plan was read');
	pg_assert_contains('ws_ai_own_plans_mark_run(', $run, 'a line waiting while a plan is read');
}

// A task's note is written at once, with no card the person approves.
function test_assistant_own_plans_stay_out_of_a_task_note()
{
	$read = array('own_plans_read' => 1);

	pg_assert_contains('task_note', ws_ai_own_plans_kept_in($read, 'add_task_note', array('task_id' => 3, 'text' => 'Dentist at ten')), 'told how it may be proposed');
	pg_assert_same('', ws_ai_own_plans_kept_in(array('own_plans' => 1), 'add_task_note', array('task_id' => 3, 'text' => 'x')), 'no plan read');
	pg_assert_same('', ws_ai_own_plans_kept_in($read, 'propose_change', array('type' => 'task_note')), 'on a card the person approves');
}

// A daily plan has more times on a quarter than its line tells: it says so,
// and one read by its id tells the times that come.
function test_assistant_own_plans_times_left_out_are_said()
{
	$plan = array('id' => 4, 'title' => 'Run', 'note' => '', 'all_day' => false, 'start' => '2026-10-01', 'end' => '2026-10-01', 'start_time' => '07:00', 'end_time' => '07:30', 'repeat' => 'daily', 'repeat_every' => 1, 'repeat_until' => '');
	$times = array_fill(0, 91, array('start' => '2026-12-23', 'start_time' => '07:00'));
	$line = ws_ai_own_plans_line($plan, $times, false);

	pg_assert_same(31, count($line['times']));
	pg_assert_same(60, $line['more_times'] ?? null, 'the times the line does not hold');
	pg_assert_false(isset(ws_ai_own_plans_line($plan, array_slice($times, 0, 31), false)['more_times']), 'all of them told');

	$row = array('id' => 4, 'starts_at' => strtotime('2026-10-01 07:00'), 'ends_at' => strtotime('2026-10-01 07:30'), 'all_day' => 0, 'repeat_frequency' => 'yearly', 'repeat_interval' => 1, 'repeat_until' => 0);
	list($days, $coming) = ws_ai_own_plans_coming($row, array(), strtotime('2026-12-22 15:00'));
	pg_assert_same('2026-12-22 to 2027-12-22', $days);
	pg_assert_same(array('2027-10-01'), array_column($coming, 'start'), 'the next one, a year away');
	pg_assert_same(array(), ws_ai_own_plans_coming($row, array('2027-10-01'), strtotime('2026-12-22 15:00'))[1], 'one taken out stays out');
	pg_assert_same(array('', array()), ws_ai_own_plans_coming(array('repeat_frequency' => '') + $row, array(), time()), 'a plan that does not repeat');
}

// The tool's answer is cut at 12,000 characters: the plans that fit are
// told whole and the rest counted, never one cut in its middle.
function test_assistant_own_plans_list_fits_the_answer()
{
	$lines = array();

	for ($i = 1; $i <= 40; $i++) {
		$lines[] = array('id' => $i, 'title' => 'Plan "' . $i . '"', 'note' => str_repeat("\"a\"\n", 60));
	}

	$kept = ws_ai_own_plans_fit($lines);
	pg_assert_true((count($kept) > 5) && (count($kept) < 40), 'some of them');
	pg_assert_same(array_slice($lines, 0, count($kept)), $kept, 'the first ones, whole');

	$message = ws_ai_tool_message('c1', array('note' => str_repeat('n', 250), 'days' => '2026-12-22 to 2027-03-22', 'more' => '33 more: read fewer days.',
		'plans' => pg_ai_data_block('my_plans', (string) json_encode($kept, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))));
	pg_assert_false(strpos($message['content'], '[cut]') !== false, 'the answer holds them');

	pg_assert_same(WS_AI_OWN_PLANS_MAX, count(ws_ai_own_plans_fit(array_fill(0, 70, array('id' => 1)))), 'never more than the most');
	pg_assert_same(1, count(ws_ai_own_plans_fit(array(array('note' => str_repeat('x', 20000))))), 'the first one always');
}

// "Remember": a channel reading the talk gets no answer from the first
// one given after a plan was read on; the person's own lines stay.
function test_assistant_own_plans_left_out_of_a_channel_read()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_kept.php');

	$rows = array(
		array('id' => 9, 'sender_kind' => 'app', 'text' => 'later'),
		array('id' => 8, 'sender_kind' => 'user', 'text' => 'mine'),
		array('id' => 7, 'sender_kind' => 'app', 'text' => 'the plan'),
		array('id' => 5, 'sender_kind' => 'app', 'text' => 'before'),
	);

	pg_assert_same(array(8, 5), array_column(ws_talk_kept_rows($rows, 7, array()), 'id'));
	pg_assert_same($rows, ws_talk_kept_rows($rows, 0, array()), 'no plan read');
	pg_assert_true(in_array('own_plans_read', ws_ai_own_marks(), true), 'one of the marks the talk is kept by');
}

function test_assistant_own_plans_register()
{
	$families = ws_ai_parity();

	foreach (array('workspace.personal_plans.list', 'workspace.personal_plans.get') as $route) {
		pg_assert_same('own_plans', ws_ai_parity_family_of($route, $families), $route);
	}

	pg_assert_same('done', ws_ai_parity_state($families['own_plans']));
	pg_assert_true(in_array('read_my_plans', ws_ai_tool_names(), true));
	pg_assert_same('Read your plans', ws_talk_work_label('read_my_plans'), 'its row under the answer');
}

// The script: in the bundle before the talk, the switch only where the
// talk's data carries it, the kept answer followed by every tab.
function test_assistant_own_plans_script()
{
	$list = assistant_own_plans_test_source('includes/asset_lists/js/pg_assistant.txt');
	$script = assistant_own_plans_test_source('assets/js/pg_assistant_plans.js');

	pg_assert_true(strpos($list, 'assets/js/pg_assistant_plans.js') < strpos($list, 'assets/js/pg_assistant_talk.js'), 'loaded first');
	pg_assert_contains('window.pgAssistantPlans && data.plans', assistant_own_plans_test_source('assets/js/pg_assistant_talk.js'));
	pg_assert_contains('"menuitemcheckbox"', $script);
	pg_assert_contains('assistant_talk_plans', $script);
	pg_assert_contains('BroadcastChannel("pg_assistant_plans")', $script);

	// A holder drawn again, with another assistant's talk too, lets go of the
	// talk before it: its switch puts no pill into the new one.
	$talk = assistant_own_plans_test_source('assets/js/pg_assistant_talk.js');
	pg_assert_true((strpos($talk, 'pgAssistantPlans.detach(holder)') !== false)
		&& (strpos($talk, 'pgAssistantPlans.detach(holder)') < strpos($talk, 'pgAssistantContext.attach(')), 'before the Context row is looked for');

	// "Think deeply" is kept in both senders; so is this.
	pg_assert_same(2, substr_count(assistant_own_plans_test_source('includes/fn/assistant_panel.php'), 'ws_ai_own_plans_keep('), 'a line and a file sent');
}

// The script run on a holder of its own: Pinegrap AI's talk, then Claude's in
// the same holder, then the switch turned on in another tab.
function test_assistant_own_plans_pill_stays_out_of_the_next_talk()
{
	$node = function_exists('exec') ? 0 : 1;
	$version = array();

	if ($node === 0) {
		@exec('node --version 2>&1', $version, $node);
	}

	$file = ($node === 0) ? @tempnam(sys_get_temp_dir(), 'pgassplans') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, <<<'JS'
function Node(tag) {
	this.tagName = String(tag || "").toUpperCase();
	this.className = "";
	this.children = [];
	this.parentNode = null;
	this.isConnected = true;
	this.classList = {toggle: function () {}, add: function () {}, remove: function () {}};
}
Node.prototype = {
	setAttribute: function () {},
	addEventListener: function () {},
	appendChild: function (node) { return this.insertBefore(node, null); },
	insertBefore: function (node, before) {
		var at = before ? this.children.indexOf(before) : -1;
		node.parentNode = this;
		this.children.splice((at < 0) ? this.children.length : at, 0, node);
		return node;
	},
	remove: function () {
		if (this.parentNode) {
			this.parentNode.children.splice(this.parentNode.children.indexOf(this), 1);
			this.parentNode = null;
		}
	},
	querySelector: function (selector) {
		var name = selector.split(" ")[0].replace(".", "");
		if (selector.indexOf(" ") > 0) {
			return null;
		}
		for (var i = 0; i < this.children.length; i++) {
			var child = this.children[i];
			var found = (child.className.split(" ").indexOf(name) >= 0) ? child : child.querySelector(selector);
			if (found) {
				return found;
			}
		}
		return null;
	}
};
Object.defineProperty(Node.prototype, "firstElementChild", {get: function () { return this.children[0] || null; }});
Object.defineProperty(Node.prototype, "firstChild", {get: function () { return this.children[0] || null; }});
var tab = null;
var document = {createElement: function (tag) { return new Node(tag); }};
var window = {BroadcastChannel: true};
function BroadcastChannel() { tab = this; }

JS
	. assistant_own_plans_test_source('assets/js/pg_assistant_plans.js') . <<<'JS'

var plans = function (on) { return {on: on, label: "l", help: "h", reading: "r", stop: "s"}; };
var pill = function (holder) { return !!holder.querySelector(".pg-assistant-reading-plans"); };
var row = function (holder) { return !!holder.querySelector(".pg-assistant-context"); };
var out = [];

// The panel's column: its Context row is its own.
var column = new Node("div");
var context = new Node("div");
context.className = "pg-assistant-context";
column.appendChild(context);
window.pgAssistantPlans.attach({holder: column, plans: plans(false), send: function () {}});
tab.onmessage({data: {on: true}});
out.push(pill(column));
window.pgAssistantPlans.detach(column);
out.push(pill(column));
tab.onmessage({data: {on: false}});
tab.onmessage({data: {on: true}});
out.push(pill(column), row(column));

// A holder with no Context row: the one made for the pill goes too.
var canvas = new Node("div");
window.pgAssistantPlans.attach({holder: canvas, plans: plans(true), send: function () {}});
out.push(pill(canvas), row(canvas));
window.pgAssistantPlans.detach(canvas);
out.push(pill(canvas), row(canvas));

// The switch of the past conversations beside it: each follows its own
// action alone, and it draws no pill.
var both = new Node("div");
window.pgAssistantPlans.attach({holder: both, plans: plans(false), send: function () {}});
window.pgAssistantPlans.attach({holder: both, plans: {action: "assistant_talk_past", on: true, label: "l", help: "h"}, send: function () {}});
out.push(pill(both));
tab.onmessage({data: {on: true, action: "assistant_talk_past"}});
out.push(pill(both));
tab.onmessage({data: {on: true, action: "assistant_talk_plans"}});
out.push(pill(both));
console.log(JSON.stringify(out));
JS
	);
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array(true, false, false, true, true, true, false, false, false, false, true), json_decode(end($out), true));
}
