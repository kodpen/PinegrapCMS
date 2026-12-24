<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a visitor's page does when a request of its script gets no
 * answer (a lost line): the passkey sign-in's words
 * (assets/js/pg_passkey.js) and the survey score of an e-mail's link
 * (assets/js/feedback_answer.js). The scripts run under Node on a fake
 * page; skipped when there is no Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Runs JavaScript under Node and returns the JSON it prints; null without
// Node.
function lost_line_scripts_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglost');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $code);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The words the passkey button shows after a press; $fetch is the body of
// the page's fetch().
function lost_line_scripts_test_passkey($fetch)
{
	return lost_line_scripts_test_node(<<<'JS'
var notice = { hidden: true, textContent: '' };
var press = null;
var button = {
	disabled: false,
	attrs: { 'data-texts': JSON.stringify({ cancelled: 'CANCELLED', failed: 'FAILED', network: 'NETWORK' }) },
	getAttribute: function (n) { return this.attrs[n] || null; },
	setAttribute: function (n, v) { this.attrs[n] = v; },
	addEventListener: function (type, fn) { press = fn; },
	parentNode: { hidden: true, querySelector: function () { return notice; } }
};
var window = {
	Promise: Promise,
	PublicKeyCredential: function () {},
	FormData: function () { this.append = function () {}; },
	navigator: { credentials: { get: function () {}, create: function () {} } },
	document: {
		readyState: 'complete',
		documentElement: { getAttribute: function () { return null; } },
		querySelectorAll: function () { return [button]; }
	},
	fetch: function () {
JS
		. $fetch . "\n}\n};\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_passkey.js')
		. "\npress();\nsetTimeout(function () { console.log(JSON.stringify({ text: notice.textContent, hidden: notice.hidden, disabled: button.disabled })); }, 20);\n");
}

// A press while the line is gone: the page's own sentence about the
// connection, never the browser's English "Failed to fetch".
function test_lost_line_passkey_says_the_connection_in_the_pages_words()
{
	$lost = lost_line_scripts_test_passkey("return Promise.reject(new TypeError('Failed to fetch'));");

	if ($lost === null) {
		return;
	}

	pg_assert_same(array('text' => 'NETWORK', 'hidden' => false, 'disabled' => false), $lost, 'the connection sentence, and the button works again');

	// The server's own refusal keeps its words, and one without any the
	// general sentence.
	$refused = lost_line_scripts_test_passkey("return Promise.resolve({ status: 200, json: function () { return Promise.resolve({ ok: false, error: 'x', message: 'SERVER' }); } });");
	pg_assert_same('SERVER', $refused['text'], 'the server\'s words');

	$page = lost_line_scripts_test_passkey("return Promise.resolve({ status: 500, json: function () { return Promise.reject(new SyntaxError('Unexpected token')); } });");
	pg_assert_same('FAILED', $page['text'], 'an answer that is not JSON');
}

// Every place that shows a passkey failure has the connection sentence.
function test_lost_line_passkey_sentence_is_on_every_screen()
{
	$network = "'network'\s*=> lang\('The site did not answer\. Check the connection and try again\.'\)";
	$passkeys = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/passkeys.php');
	$mfa = pg_test_read_source(PG_FUNCTIONS_DIR . '/mfa.php');

	pg_assert_same(2, preg_match_all('/' . $network . '/', $passkeys), 'the sign-in button and the add a passkey forms');
	pg_assert_same(1, preg_match_all('/' . $network . '/', $mfa), 'the second step');

	foreach (array('passkeys.php' => array($passkeys, 4), 'mfa.php' => array($mfa, 1)) as $name => $file) {
		pg_assert_same($file[1], preg_match_all('/code === "network"\)+ \? texts\.network/', $file[0]), $name . ': shown at each failure');
	}
}

// The survey page opened from an e-mail's score link: $answers is what each
// request meets ('lost', or a status), $steps the JavaScript run after the
// first one. Returns the scores sent and the options of the first request.
function lost_line_scripts_test_feedback($answers, $steps)
{
	return lost_line_scripts_test_node('var answers = ' . json_encode($answers) . ";\n" . <<<'JS'
var sent = [], options = null, on = {}, timers = [];
function listen(type, fn) { (on[type] = on[type] || []).push(fn); }
function fire(type) { (on[type] || []).slice().forEach(function (fn) { fn({}); }); }
function tick() { return new Promise(function (r) { setTimeout(r, 0); }); }
function runTimers() { timers.splice(0).forEach(function (t) { if (t.fn) t.fn(); }); return tick(); }
var form = {
	elements: { token: { value: 'T' }, t: { value: 'link' } },
	getAttribute: function (n) { return n === 'data-pg-feedback-autosave' ? '1' : '/feedback.php'; },
	querySelector: function () { return { value: '9' }; },
	addEventListener: listen
};
var document = { getElementById: function () { return form; } };
function FormData() { this.values = {}; }
FormData.prototype.append = function (n, v) { this.values[n] = v; };
var window = {
	FormData: FormData,
	addEventListener: listen,
	setTimeout: function (fn) { timers.push({ fn: fn }); return timers[timers.length - 1]; },
	clearTimeout: function (t) { if (t) t.fn = null; },
	fetch: function (url, o) {
		var answer = answers.length ? answers.shift() : 'lost';
		options = options || { keepalive: o.keepalive };
		sent.push(o.body.values.score);
		return answer === 'lost' ? Promise.reject(new TypeError('Failed to fetch')) : Promise.resolve({ ok: answer === 200, status: answer });
	}
};
JS
		. "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/feedback_answer.js')
		. "\ntick().then(async function () {\n" . $steps . "\nconsole.log(JSON.stringify({ sent: sent, options: options }));\n});\n");
}

// The score of the link is sent again when its request found no line: as
// the line comes back, or after a while; once it is through, no more.
function test_lost_line_feedback_score_is_sent_again()
{
	$back = lost_line_scripts_test_feedback(array('lost', 200), "fire('online'); await tick(); fire('online'); await runTimers();");

	if ($back === null) {
		return;
	}

	pg_assert_same(array('9', '9'), $back['sent'], 'once more as the line comes back, then no more');
	pg_assert_same(array('keepalive' => true), $back['options'], 'outlives the page');

	$wait = lost_line_scripts_test_feedback(array('lost', 'lost', 200), 'await runTimers(); await runTimers(); await runTimers();');
	pg_assert_same(3, count($wait['sent']), 'after a while without the browser\'s word');

	$refused = lost_line_scripts_test_feedback(array(403), "fire('online'); await runTimers();");
	pg_assert_same(1, count($refused['sent']), 'a refusal is an answer');
}

// The person's own Send carries the score, and a line that never comes back
// is not asked for ever.
function test_lost_line_feedback_score_stops()
{
	$send = lost_line_scripts_test_feedback(array('lost'), "fire('submit'); fire('online'); await runTimers();");

	if ($send === null) {
		return;
	}

	pg_assert_same(1, count($send['sent']), 'the form was sent');

	$never = lost_line_scripts_test_feedback(array(), 'for (var i = 0; i < 40; i++) { await runTimers(); }');
	pg_assert_true(count($never['sent']) <= 10, 'an end: ' . count($never['sent']));
}
