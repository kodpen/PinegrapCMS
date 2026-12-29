<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A reply or a file sent from the panel's chat whose answer was lost: the
 * screen says so, and the same words sent again are the same message
 * (send_key, includes/panel/sent_once.php), not a second one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php';

// Runs sentOnce() of chat_backend.src.js in Node with the real
// workspace_send_key.js. $script sets out. null without Node.
function _chat_reply_lost_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/chat_backend.src.js');
	$start = strpos($source, '    var sentKeys = ');
	$end = ($start === false) ? false : strpos($source, "\n    }\n", $start);

	$file = tempnam(sys_get_temp_dir(), 'pgc');
	file_put_contents($file, '
"use strict";
var KEY = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/workspace_send_key.js') . ');
var window = {PGWsSendKey: {keeper: function () { return KEY.keeper({again: 1}); }}};
var S = {up: true, lose: 0, keys: [], messages: 0, answers: {}};
// A server that keeps its answer by the key, and loses the first S.lose answers.
function api(action, data, done, fail) {
	S.keys.push(data.send_key);
	if (!S.up) { return void setImmediate(fail); }
	if (!S.answers[data.send_key]) { S.messages++; S.answers[data.send_key] = {status: "success", data: S.messages}; }
	if (S.lose > 0) { S.lose--; return void setImmediate(fail); }
	setImmediate(function () { done(S.answers[data.send_key]); });
}
' . (($end === false) ? '' : substr($source, $start, $end - $start + 6)) . '
function say(sign, words) { return new Promise(function (r) { sentOnce("chat_send", {body: words}, sign, function (a) { r(a.status); }, function () { r("failed"); }); }); }
var out = null;
(async function () { ' . $script . ' })().then(function () { console.log(JSON.stringify(out)); }, function (e) { console.log(JSON.stringify({error: String(e)})); });
');

	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	return json_decode((string) end($out), true);
}

function test_chat_reply_lost_answer_is_one_message()
{
	$r = _chat_reply_lost_node('
		S.lose = 1; var itself = await say("5|Merhaba", "Merhaba"); var one = S.messages;
		S.lose = 2; var told = await say("5|Kargoda", "Kargoda"); var again = await say("5|Kargoda", "Kargoda"); var two = S.messages;
		await say("5|Kargoda", "Kargoda"); var meant = S.messages;
		out = {itself: itself, one: one, told: told, again: again, two: two, meant: meant};
	');

	if ($r === null) {
		return;
	}

	pg_assert_same('success', $r['itself'], 'one lost answer: asked again by itself');
	pg_assert_same(1, $r['one'], 'and is one message');
	pg_assert_same('failed', $r['told'], 'still no answer: the person is told');
	pg_assert_same('success', $r['again'], 'Send pressed again');
	pg_assert_same(2, $r['two'], 'is the same message, not a second one');
	pg_assert_same(3, $r['meant'], 'the same words after an answer are a new message');
}

function test_chat_reply_lost_answer_is_wired()
{
	foreach (array('chat_send', 'chat_attach') as $action) {
		pg_assert_true(in_array($action, pg_panel_sent_once_actions(), true), $action . ' keeps its answer');
	}

	pg_assert_contains('pg_panel_sent_once($action', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/chat.php'), 'the chat asks for the kept answer');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/chat_backend.src.js');
	pg_assert_contains("sentOnce('chat_send'", $script, 'a reply');
	pg_assert_contains("sentOnce('chat_attach'", $script, 'a file, a recording');
	pg_assert_contains('window.alert(STR.no_answer)', $script, 'a reply that did not go is said');
	pg_assert_contains('window.confirm(STR.file_no_answer)', $script, 'a file that did not go is offered again');
}
