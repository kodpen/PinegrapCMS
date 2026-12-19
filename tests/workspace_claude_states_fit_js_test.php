<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for fitting the agent status lines under Workspace messages
 * (workspace.js, claudeStatesFit() and its observer): every line is put
 * back, then all are measured, then the cut ones are marked, so a width
 * change costs one layout for all of them. One observer serves every box;
 * while a panel edge is dragged the boxes resized wait and are fitted once
 * when it is let go. The Node part is skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_agent_card_js_test.php');

// Stand-in lines: each logs its class writes and label reads into ops; a
// line whose label is wider than its box is cut.
function workspace_claude_states_fit_js_test_lines()
{
	return '
var ops = [];
function line(name, cut, since) {
	var set = {};
	var label = {};
	Object.defineProperty(label, "scrollWidth", { get: function () { ops.push("read " + name); return cut ? 200 : 100; } });
	Object.defineProperty(label, "clientWidth", { get: function () { return 100; } });
	return {
		name: name,
		set: set,
		classList: { add: function (c) { ops.push("add " + name); set[c] = true; }, remove: function (c) { ops.push("remove " + name); delete set[c]; } },
		querySelector: function (selector) { return selector === ".ws-claude-label" ? label : (since ? {} : null); }
	};
}
';
}

function test_workspace_claude_states_fit_js_reads_together()
{
	$fit = workspace_agent_card_js_test_function('claudeStatesFit');

	pg_assert_true($fit !== '', 'claudeStatesFit() is in workspace.js');

	$result = workspace_agent_card_js_test_node(workspace_claude_states_fit_js_test_lines() . $fit . '
var a = line("a", true, true), b = line("b", false, true), c = line("c", true, true), d = line("d", true, false);
c.set["ws-claude-tight"] = true;
claudeStatesFit([a, b, c, d]);
console.log(JSON.stringify({ ops: ops, tight: [a, b, c, d].map(function (item) { return !!item.set["ws-claude-tight"]; }) }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('remove a', 'remove b', 'remove c', 'read a', 'read b', 'read c', 'add a', 'add c'), $result['ops'], 'all put back, then all read, then the cut ones marked');
	pg_assert_same(array(true, false, true, false), $result['tight'], 'a cut label drops the word; a line without "since" is left alone');
}

function test_workspace_claude_states_fit_js_one_observer_held_while_dragging()
{
	$code = '';

	foreach (array('claudeStatesFit', 'claudeStatesFitBoxes', 'claudeStatesWatch', 'claudeStatesHold') as $name) {
		$found = workspace_agent_card_js_test_function($name);
		pg_assert_true($found !== '', $name . '() is in workspace.js');
		$code .= $found;
	}

	$result = workspace_agent_card_js_test_node(workspace_claude_states_fit_js_test_lines() . '
var observers = [], observed = [], unobserved = [];
var window = { ResizeObserver: function (fn) { observers.push(fn); this.observe = function (box) { observed.push(box.name); }; this.unobserve = function (box) { unobserved.push(box.name); }; } };
var claudeStatesSizes = null;
var claudeStatesHeld = null;
' . $code . '
function box(name, lines) { return { name: name, isConnected: true, children: lines }; }
var one = box("one", [line("a", true, true)]), two = box("two", [line("b", false, true)]), gone = box("gone", [line("c", true, true)]);
[one, two, gone].forEach(claudeStatesWatch);
var resized = observers[0];
resized([{ target: one }, { target: two }]);
var live = ops.filter(function (op) { return op.indexOf("read") === 0; });
ops = [];
claudeStatesHold(true);
resized([{ target: one }]);
resized([{ target: one }, { target: two }]);
var whileHeld = ops.length;
gone.isConnected = false;
resized([{ target: gone }]);
claudeStatesHold(false);
var released = ops.filter(function (op) { return op.indexOf("read") === 0; });
ops = [];
resized([{ target: two }]);
console.log(JSON.stringify({ observers: observers.length, observed: observed, live: live, whileHeld: whileHeld, unobserved: unobserved, released: released, after: ops.filter(function (op) { return op.indexOf("read") === 0; }) }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(1, $result['observers'], 'one observer for every box');
	pg_assert_same(array('one', 'two', 'gone'), $result['observed']);
	pg_assert_same(array('read a', 'read b'), $result['live'], 'the boxes resized in a frame are fitted together');
	pg_assert_same(0, $result['whileHeld'], 'nothing is measured while the edge is dragged');
	pg_assert_same(array('gone'), $result['unobserved'], 'a box taken off the page is let go');
	pg_assert_same(array('read a', 'read b'), $result['released'], 'letting go fits each box resized once');
	pg_assert_same(array('read b'), $result['after'], 'then each resize is fitted again at once');
}
