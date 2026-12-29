<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a Workspace question asked while another is open or closing
 * waits its turn (ask(), askNext() and askClosed() in
 * assets/js/workspace.js): none is written over, each is answered for
 * itself, in the order asked. Run in Node over a dialog that opens and
 * closes as Bootstrap's does; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs $body, an async function's body that returns a value, beside the
 * question's own code. text() is the question on screen ('' for none), ok()
 * and esc() answer it, settle() waits until nothing moves; dropShow makes the
 * dialog ignore its next show, as one still in its transition does.
 *
 * @param string $body
 * @return mixed null where Node cannot run
 */
function workspace_questions_queue_run($body)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$from = (int) strpos($source, "    var dialog = null;\n    var askUp = false;");
	$to = (int) strpos($source, '    function absoluteUrl(url) {', $from);
	pg_assert_true(($from > 0) && ($to > $from), 'the question\'s code is found');

	$world = <<<'JS'
var window = { setTimeout: setTimeout }, parts = {}, handlers = [], shown = false, dropShow = false, log = [];
function node() {
	return {
		textContent: '', kids: [], classList: { add: function () {}, remove: function () {} }, setAttribute: function () {}, removeAttribute: function () {}, getAttribute: function () { return null; },
		appendChild: function (kid) { this.kids.push(kid); return kid; }, addEventListener: function () {}, focus: function () {}, querySelector: function (s) { return parts[s] || (parts[s] = node()); }
	};
}
function el() { return node(); }
function button() { return node(); }
function clear(box) { box.kids = []; return box; }
function t(key) { return key; }
function fail(error) { log.push('corner ' + error.message); }
function hasName() { return true; }
function fire(name) {
	handlers.slice().forEach(function (one) {
		if (one.name === name) {
			if (one.once) { handlers.splice(handlers.indexOf(one), 1); }
			one.fn();
		}
	});
}
var document = { body: node() };
var pgUI = { dialog: {
	on: function (target, name, fn, how) { handlers.push({ name: name, fn: fn, once: !!(how && how.once) }); },
	get: function () { return { show: function () {
		if (shown || dropShow) { dropShow = false; return; }
		fire('show');
		shown = true;
	} }; },
	hide: function () { fire('hide'); setTimeout(function () { shown = false; fire('hidden'); log.push('focus back'); }, 5); }
} };
function text() { return shown ? parts['[data-ws-ask-text]'].textContent : ''; }
function ok() { parts['[data-ws-ask-ok]'].onclick(); }
function esc() { pgUI.dialog.hide(); }
function settle() { return new Promise(function (done) { setTimeout(done, 30); }); }
function put(name, options) { return ask(name, 'ok', false, null, options).then(function (yes) { log.push(name + ' ' + yes); return yes; }); }
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgask');
	file_put_contents($file, $world . "\n" . substr($source, $from, $to - $from) . "\n(async function () {" . $body . "}()).then(function (value) { console.log(JSON.stringify(value)); });");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode((string) end($out), true);
}

function test_workspace_questions_queue_each_is_asked_in_order()
{
	$got = workspace_questions_queue_run('
		put("one"); put("two"); put("three");
		var seen = [text()];
		ok(); await settle(); seen.push(text());
		esc(); await settle(); seen.push(text());
		ok(); await settle(); seen.push(text());
		return { seen: seen, log: log };');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('one', 'two', 'three', ''), $got['seen'], 'one after the other');
	pg_assert_same(array('one true', 'focus back', 'focus back', 'two false', 'three true', 'focus back'), $got['log'], 'each answered for itself, the focus back before the next opens');
}

// Asked as the answer of the one before, or while it fades out: behind the
// ones already waiting, and never dropped.
function test_workspace_questions_queue_follow_up_goes_last()
{
	$got = workspace_questions_queue_run('
		put("one").then(function () { return askClosed(); }).then(function () { put("after one"); });
		put("two");
		var seen = [text()];
		ok(); put("while closing");
		for (var i = 0; i < 4; i++) { await settle(); seen.push(text()); if (text()) { ok(); } }
		return seen;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('one', 'two', 'while closing', 'after one', ''), $got);
}

// A question that sends from itself stays until the server took it.
function test_workspace_questions_queue_waits_for_a_question_that_sends()
{
	$got = workspace_questions_queue_run('
		var took;
		put("send", { run: function () { return new Promise(function (done) { took = done; }); } }); put("next");
		ok(); await settle();
		var seen = [text()];
		took(); await settle(); seen.push(text());
		return seen;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('send', 'next'), $got);
}

function test_workspace_questions_queue_free_dialog_opens_at_once()
{
	$got = workspace_questions_queue_run('
		put("one"); var seen = [text()]; ok(); await settle();
		put("two"); seen.push(text()); ok(); await settle();
		await askClosed(); seen.push("free");
		dropShow = true; put("dropped"); put("three"); seen.push(text());
		return seen;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('one', 'two', 'free', 'three'), $got, 'before ask() returns, also after a dialog that did not open');
}

// ask() may return before its dialog is its own: no caller writes into it.
function test_workspace_questions_queue_no_caller_writes_into_the_dialog()
{
	$flow = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_contains("return K.ask(t('fl_run_cancel_ask'), t('fl_run_cancel'), true, null, { cancel: t('fl_run_keep') });", $flow);
	pg_assert_same(false, strpos($flow, '[data-ws-ask-cancel]'), 'the other answer\'s words are handed in');
}
