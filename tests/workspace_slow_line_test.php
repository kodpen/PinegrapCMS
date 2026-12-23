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

// Runs loadOlder() with an answer that comes after $meanwhile.
function workspace_slow_line_test_older($answer, $meanwhile)
{
	return workspace_slow_line_test_node(workspace_slow_line_test_method('loadOlder') . '
var told = 0, settle;
function fail() { told++; }
function api() { return new Promise(function (resolve, reject) { settle = { resolve: resolve, reject: reject }; }); }
var screen = { channel: { id: 1 }, era: null, messages: [{ id: 50 }], pane: { scrollHeight: 10, scrollTop: 0 }, leaveEnd: function () {}, drawMessages: function () {} };
var button = { disabled: false };
loadOlder.call(screen, button);
' . $meanwhile . '
settle.' . $answer . ';
setTimeout(function () { console.log(JSON.stringify([screen.messages.map(function (m) { return m.id; }), button.disabled, told])); }, 5);');
}

function test_workspace_slow_line_older_messages()
{
	$answer = 'resolve({ messages: [{ id: 49 }], has_more: false })';
	$plain = workspace_slow_line_test_older($answer, '');

	if ($plain === null) {
		return;
	}

	pg_assert_same(array(array(49, 50), true, 0), $plain, 'put before the ones shown');
	pg_assert_same(array(array(90), true, 0), workspace_slow_line_test_older($answer, 'screen.channel = { id: 2 }; screen.messages = [{ id: 90 }];'), 'another channel opened meanwhile');
	pg_assert_same(array(array(50), false, 1), workspace_slow_line_test_older('reject(new Error("line"))', ''), 'the button can be pressed again');
}

function test_workspace_slow_line_last_pressed_channel_opens()
{
	$source = workspace_agent_card_js_test_source();
	$from = (int) strpos($source, "\n        open: function (channelId, messageId, eraId) {");
	$open = substr($source, $from, (int) strpos($source, "\n        },\n", $from) - $from);

	pg_assert_contains('var opening = self.opening = (self.opening || 0) + 1;', $open);
	pg_assert_same(2, substr_count($open, 'if (opening !== self.opening) {'), 'an answer and a failure of an earlier press');
	pg_assert_contains('if (error && error.lost && self.channel) {', $open, 'the channel on the screen stays when no answer came');
}

function test_workspace_slow_line_notes()
{
	$source = workspace_agent_card_js_test_source();
	$notes = substr($source, (int) strpos($source, "\n    function startNotes(root)"));

	pg_assert_same(2, substr_count($notes, 'var mine = ++opening;'), 'openNote() and New note');
	pg_assert_contains('if (!data || (mine !== opening)) {', $notes, 'an older answer opens nothing');
	pg_assert_contains('var sent = (!force && note.unanswered) || payload(force);', $notes, 'a save without an answer goes first, as it was');
	pg_assert_contains("apiUpload('ws_note_file', { note_id: note.id, name: file.name }", $notes, 'the file goes to the note it was dropped on');
	pg_assert_contains('fileIntoClosed(note.id, data.file);', $notes, 'and its link too, when another note is open');
}

function test_workspace_slow_line_lost_answer_is_said_in_words()
{
	$once = workspace_agent_card_js_test_function('apiOnce');

	pg_assert_contains("}, function () {\n            throw noAnswer();", $once);
	pg_assert_contains("t('error_no_answer')", workspace_agent_card_js_test_function('noAnswer'));
	pg_assert_contains("'error_no_answer'        => lang('The site did not answer. Check the connection and try again.')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php'));
}

function test_workspace_slow_line_table_cell_knows_its_own_save()
{
	pg_assert_contains('function ownChange(kind, before, now, stored, sent) {', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_wtable_grid.js'));

	$seen = workspace_slow_line_test_node('globalThis.window = {}; var G = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/workspace_wtable_grid.js') . ');
console.log(JSON.stringify([
	G.ownChange("text", 4, 5, "Ada", "Ada"),
	G.ownChange("text", 4, 5, "Bora", "Ada"),
	G.ownChange("text", 4, 6, "Ada", "Ada"),
	G.ownChange("text", 4, 5, null, "")
]));');

	if ($seen !== null) {
		pg_assert_same(array(true, false, false, false), $seen, 'one change since, with the value sent');
	}
}

function test_workspace_slow_line_quick_note()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$from = (int) strpos($source, 'function pg_quick_note_init()');
	$note = substr($source, $from, (int) strpos($source, "\n}\n", $from) - $from);

	pg_assert_contains("body: body, send_key: key }", $note, 'pressed again after a lost answer it is the same note');
	pg_assert_true(strpos($note, "text.value = '';") === false, 'words typed meanwhile are not wiped');
}
