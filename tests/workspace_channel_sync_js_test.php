<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel screen's look (sync() in workspace.js, the
 * ws_sync answer): an answer that comes back after another channel was
 * opened, or after the discussion panel was closed, is left unused, so the
 * open channel never gets another channel's messages, last id or marks.
 * The Node part is skipped where Node cannot run.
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

// The sync method of the channel screen, from its name to its closing brace.
function workspace_channel_sync_js_test_method()
{
	return preg_match('/\n        sync: function \(scroll, timed\) \{\n.*?\n        \},\n/s', workspace_agent_card_js_test_source(), $match) ? $match[0] : '';
}

// Runs sync() on a stand-in screen: the look is asked for channel 1, then
// $switch runs before the answer comes back. Answers what the screen holds.
function workspace_channel_sync_js_test_run($method, $switch)
{
	$body = preg_replace('/^\s*sync: function/', 'var sync = function', rtrim($method, ",\n")) . ";\n";
	// The pure helpers sync() calls, from workspace.js itself.
	$body = workspace_agent_card_js_test_function('summaryLookDue') . $body;

	return workspace_agent_card_js_test_node('
var CFG = { calls: false, api_url: "", me: 0 };
var BOOT = { channels: ["before"] };
var window = {};
var document = { hasFocus: function () { return true; } };
var asked = null, answer = null;
function api(action, args) { asked = { action: action, channel_id: args.channel_id }; return new Promise(function (resolve) { answer = resolve; }); }
function soundOn() { return false; }
function toast() {}
function t(key) { return key; }
function playMotion() {}
function callHooks() { return {}; }
function scheduledTick() {}
' . $body . '
var called = [];
var known = { channel: { id: 1 }, tab: "messages", messages: [], lastId: 50, sinceTs: 7, era: null, isThread: false, syncing: false, pane: { querySelector: function () { return null; }, lastElementChild: null } };
var self = new Proxy(known, { get: function (target, name) {
	if (name in target) { return target[name]; }
	return function () { called.push(String(name)); return null; };
} });
sync.call(self, false, true);
// Only what the answer does is counted, not what asking for it reads.
called = [];
' . $switch . '
answer({ messages: [{ id: 99, mine: false, kind: "message" }], changed: [], now: 123, channels: ["after"], groups: [], threads: [], notices: 0 });
setTimeout(function () {
	console.log(JSON.stringify({ asked: asked, syncing: known.syncing, lastId: known.lastId, sinceTs: known.sinceTs, messages: known.messages.length, channels: BOOT.channels, called: called }));
}, 0);');
}

function test_workspace_channel_sync_js_late_answer()
{
	$method = workspace_channel_sync_js_test_method();

	pg_assert_true($method !== '', 'sync() is in workspace.js');

	$other = workspace_channel_sync_js_test_run($method, 'known.channel = { id: 2 }; known.lastId = 80; known.messages = [{ id: 80 }];');

	if ($other === null) {
		return;
	}

	pg_assert_same(array('action' => 'ws_sync', 'channel_id' => 1), $other['asked'], 'the look is asked for the open channel');
	pg_assert_same(false, $other['syncing'], 'the look is over');
	pg_assert_same(80, $other['lastId'], 'the channel opened meanwhile keeps its own last id');
	pg_assert_same(7, $other['sinceTs'], 'and its own time mark');
	pg_assert_same(1, $other['messages'], 'the other channel\'s message is not added');
	pg_assert_same(array('before'), $other['channels'], 'the answer is left unused as a whole');
	pg_assert_same(array('afterSync'), $other['called'], 'only the next look is arranged');

	$closed = workspace_channel_sync_js_test_run($method, 'known.channel = null;');
	pg_assert_same(array('afterSync'), $closed['called'], 'a discussion panel closed meanwhile draws nothing');
	pg_assert_same(false, $closed['syncing']);

	$same = workspace_channel_sync_js_test_run($method, '');
	pg_assert_same(99, $same['lastId'], 'the channel still open takes its answer');
	pg_assert_same(1, $same['messages']);
	pg_assert_same(array('after'), $same['channels']);
}
