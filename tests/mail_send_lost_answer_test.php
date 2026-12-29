<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a mail, a WhatsApp and an SMS answer of the E-mails screen whose
 * answer was lost after the server queued it (formPost() in
 * assets/js/workspace_mail.js, includes/panel/sent_once.php): sent again it
 * is the same one. The Node part is skipped without Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');
require_once(__DIR__ . '/workspace_agent_card_js_test.php');

function test_mail_send_lost_answer_server_keeps_the_answer()
{
	foreach (array('ws_mail_new', 'ws_mail_reply', 'ws_sms_reply', 'ws_whatsapp_reply') as $action) {
		pg_assert_true(pg_panel_sent_once_slot($action, array('send_key' => str_repeat('ab', 16)), 7) !== '', $action);
	}
}

function test_mail_send_lost_answer_is_sent_under_one_key()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js'));
	$from = strpos($source, "    // Mails without an answer");
	$from = ($from === false) ? strpos($source, '    function formPost(') : $from;
	$to = strpos($source, "\n    // options.channel:", $from);
	$seen = workspace_agent_card_js_test_node('process.on("uncaughtException", function (e) { console.log(JSON.stringify({ error: String(e) })); process.exit(0); });
var window = { PGWsSendKey: require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/workspace_send_key.js') . ') };
var real = setTimeout; setTimeout = function (run) { return real(run, 1); };
var h = { cfg: { token: "t", api_url: "api.php" }, t: function (key) { return key; } };
var keys = [], answers = [];
function FormData() { this.all = {}; }
FormData.prototype.append = FormData.prototype.set = function (name, value) { this.all[name] = value; };
function fetch(url, options) { keys.push(options.body.all.send_key || ""); return answers.shift()(); }
function lost() { return Promise.reject(new TypeError("Failed to fetch")); }
function gateway() { return Promise.resolve({ status: 504, json: function () { return Promise.reject(new SyntaxError("html")); } }); }
function said(json) { return function () { return Promise.resolve({ status: 200, json: function () { return Promise.resolve(json); } }); }; }
var ok = said({ status: "success", data: { state: "sent" } });
' . substr($source, $from, $to - $from) . '
function send(text) { return formPost(h, "ws_mail_new", { to: "a@example.test", text: text }, []).then(function (d) { return d.state; }, function (e) { return e.message; }); }
(async function () {
	var told = [];
	answers = [lost, gateway, ok]; told.push(await send("one")); told.push(await send("one"));
	answers = [ok]; told.push(await send("one"));
	answers = [lost, ok]; told.push(await send("two"));
	answers = [said({ status: "error", code: "still_running", message: "wait" }), ok]; told.push(await send("three"));
	answers = [said({ status: "error", code: "unknown_domain", message: "domain" })]; told.push(await send("four"));
	console.log(JSON.stringify({ told: told, keys: keys.map(function (key) { return keys.indexOf(key); }), long: /^[0-9a-f]{32}$/.test(keys[0]) }));
}());');

	if ($seen === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('told' => array('error_no_answer', 'sent', 'sent', 'sent', 'sent', 'domain'), 'keys' => array(0, 0, 0, 3, 4, 4, 6, 6, 8), 'long' => true), $seen);
}
