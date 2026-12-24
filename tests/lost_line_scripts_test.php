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
