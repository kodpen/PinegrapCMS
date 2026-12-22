<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace screens on a slow or broken line
 * (assets/js/workspace.js, workspace_wtable_grid.js, the header's quick
 * note in backend.src.js): a late answer never empties another channel's box
 * nor the words typed since, never puts one channel's older lines into
 * another, never opens the note pressed before the last one, and a lost
 * answer is said in words. The Node parts are skipped without Node.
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

// A method of the channel screen as "var name = function …".
function workspace_slow_line_test_method($name)
{
	$found = preg_match('/\n        ' . $name . ': (function \([^)]*\) \{\n.*?\n        \}),\n/s', workspace_agent_card_js_test_source(), $match) ? 'var ' . $name . ' = ' . $match[1] . ";\n" : '';
	pg_assert_true($found !== '', $name . '() is a method of the channel screen');

	return $found;
}

// Runs a script; one that throws answers its error, so it fails the test
// instead of reading as "no Node here".
function workspace_slow_line_test_node($script)
{
	return workspace_agent_card_js_test_node('process.on("uncaughtException", function (e) { console.log(JSON.stringify({ error: String(e) })); process.exit(0); });' . "\n" . $script);
}

function test_workspace_slow_line_box_keeps_words_typed_since()
{
	$seen = workspace_slow_line_test_node(workspace_slow_line_test_method('clearSent') . '
function box(text) {
	return { text: text, tokens: function (t) { return t; }, inputText: function () { return this.text; }, draftLabels: function () { return {}; },
		clearInput: function () { this.text = ""; }, putDraft: function (d) { this.text = d.raw; }, typed: function () {}, keepDraft: function () {} };
}
function after(text, sent) { var b = box(text); clearSent.call(b, sent); return b.text; }
console.log(JSON.stringify([after("slow one", "slow one"), after("slow one and more", "slow one"), after("slow ones", "slow one"), after("another", "slow one"), after("a card", "")]));');

	if ($seen !== null) {
		pg_assert_same(array('', 'and more', 'slow ones', 'another', 'a card'), $seen);
	}
}

function test_workspace_slow_line_send_belongs_to_its_channel()
{
	$seen = workspace_slow_line_test_node(workspace_slow_line_test_method('sending') . '
var screen = { channel: { id: 1 }, busy: false };
var first = sending.call(screen);
screen.channel = { id: 2 };
screen.busy = false;
var second = sending.call(screen);
var out = [first(), !!screen.busy, second(), screen.busy];
console.log(JSON.stringify(out));');

	if ($seen !== null) {
		// The first send's end neither speaks for channel 2 nor frees its send.
		pg_assert_same(array(false, true, true, false), $seen);
	}
}

function test_workspace_slow_line_lost_answer_is_said_in_words()
{
	$once = workspace_agent_card_js_test_function('apiOnce');

	pg_assert_contains("}, function () {\n            throw noAnswer();", $once);
	pg_assert_contains("t('error_no_answer')", workspace_agent_card_js_test_function('noAnswer'));
	pg_assert_contains("'error_no_answer'        => lang('The site did not answer. Check the connection and try again.')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php'));
}
