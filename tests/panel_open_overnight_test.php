<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A panel screen left open until its session is gone: a script that keeps a
 * form token of its own sends through the page's keeper of it (window.pgPanelToken,
 * assets/js/pg_token_retry.js), so what was typed or drawn is saved with the
 * renewed token. The keeper and the senders run in Node; which endpoint
 * names a stale token is pinned in source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function panel_overnight_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// One function of a script, by its line and indent, to its closing brace.
function panel_overnight_function($source, $name, $indent)
{
	$start = strpos($source, "\n" . $indent . 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	return substr($source, $start, strpos($source, "\n" . $indent . '}', $start) - $start + strlen($indent) + 2);
}

// Runs $script with a page whose session holds the token "new" and whose
// scripts hold "old"; answers its JSON, null without Node.
function panel_overnight_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpovernight');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var R = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_token_retry.js') . ');' . "\n"
		. 'var window = {}, renewals = 0, signedIn = true, sent = [];' . "\n"
		. 'window.pgPanelToken = R.keeper(function () { renewals++; return Promise.resolve(signedIn ? { status: "success", data: { token: "new" } } : { status: "error", code: "session", message: "ended" }); });' . "\n"
		. $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The canvas: a save, a file's bytes and a picture asked for are each sent
// again with the renewed token, the file whole.
function test_panel_open_overnight_canvas_saves_with_the_renewed_token()
{
	$post = panel_overnight_function(panel_overnight_source('assets/js/pg_image_editor.js'), 'post', '    ');
	pg_assert_true($post !== '', 'the canvas has one way to its server');

	$answer = 'var fetch = function (url, o) {'
		. ' return (typeof o.body === "string" ? Promise.resolve(o.body) : o.body.text()).then(function (text) {'
		. ' var head = JSON.parse(text.split("\n")[0]); sent.push(url + " " + head.token + " " + (head.action || "") + (text.split("\n")[1] ? " " + text.split("\n")[1] : ""));'
		. ' if (head.token !== "new") { return new Response(JSON.stringify({ status: "error", code: "token", message: "stale" }), { status: 403, headers: { "Content-Type": "application/json" } }); }'
		. ' return new Response("pixels", { headers: { "Content-Type": "image/png" } }); }); };' . "\n"
		. 'window.pgImageEditorConfig = { api: "api", token: "old" }; function config() { return window.pgImageEditorConfig; } var tokenHeld = false;' . "\n"
		. $post . "\n";

	$r = panel_overnight_node($answer
		. 'post({ action: "save" }).then(function (res) { return res.text(); }).then(function (a) {'
		. ' return post({ action: "file" }, "other", new Blob(["bytes"])).then(function () {'
		. ' console.log(JSON.stringify({ a: a, sent: sent, renewals: renewals, token: config().token })); }); });');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('a' => 'pixels', 'sent' => array('api old save', 'api new save', 'other new file bytes'), 'renewals' => 1, 'token' => 'new'), $r, 'renewed once, kept for the next request');

	$r = panel_overnight_node($answer . 'signedIn = false;'
		. 'post({ action: "file" }, "", new Blob(["bytes"])).then(function (res) { return res.json().then(function (a) {'
		. ' console.log(JSON.stringify({ ok: res.ok, message: a.message, sent: sent })); }); });');
	pg_assert_same(array('ok' => false, 'message' => 'ended', 'sent' => array('api old file bytes')), $r, 'the sign-in ended meanwhile: its own sentence, as a refused answer');

	$r = panel_overnight_node($answer . 'window.pgPanelToken = undefined;'
		. 'post({ action: "save" }).then(function (res) { return res.json(); }).then(function (a) { console.log(JSON.stringify({ message: a.message, sent: sent })); });');
	pg_assert_same(array('message' => 'stale', 'sent' => array('api old save')), $r, 'a page without the keeper: the refusal can still be read');
}

function test_panel_open_overnight_canvas_parts_send_through_it()
{
	foreach (array('artboard', 'outline', 'render', 'upload', 'versions') as $part) {
		$source = panel_overnight_source('assets/js/pg_image_editor_' . $part . '.js');
		pg_assert_contains('X.post(', $source, $part);
		pg_assert_false(strpos($source, 'cfg.token'), $part . ' keeps no token of its own');
	}

	$api = panel_overnight_source('image_editor_api.php');
	pg_assert_contains("\$image_editor_payload['code'] = 'token';", $api, 'the editor\'s endpoint names a stale token');
	pg_assert_contains("lang('You are signed out, so nothing was saved.", $api, 'signed out: how to keep the drawing');

	$save = panel_overnight_source('workspace_file_save.php');
	pg_assert_contains("403, 'token');", $save, 'the Workspace\'s save names a stale token');
	pg_assert_true(strpos($save, "'code' => 'session'") < strpos($save, '$user = validate_user();'), 'signed out is answered in JSON, not with the sign-in page');
}

function test_panel_open_overnight_chat_sends_with_the_renewed_token()
{
	$api = panel_overnight_function(panel_overnight_source('assets/js/chat_backend.src.js'), 'api', '    ');
	pg_assert_true($api !== '', 'the chat has one way to its server');

	$page = 'var config = { api_url: "api", token: "old" }, tokenHeld = false, down = false;' . "\n"
		. 'var $ = { ajax: function (o) { var b = JSON.parse(o.data); sent.push(b.action + " " + b.token + " " + (b.body || ""));'
		. ' var p = down ? Promise.reject(new Error("down")) : Promise.resolve((b.token === "new") ? { status: "success" } : { status: "error", code: "token", message: "stale" });'
		. ' p.done = function (f) { p.then(f, function () {}); return p; }; p.fail = function (f) { p.catch(f); return p; }; return p; } };' . "\n"
		. $api . "\n";

	$r = panel_overnight_node($page
		. 'api("chat_send", { body: "typed" }, function (a) { api("chat_poll", {}, function () { down = true;'
		. ' api("chat_poll", {}, null, function () { console.log(JSON.stringify({ status: a.status, sent: sent, renewals: renewals })); }); }); });');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'status' => 'success',
		'sent' => array('chat_send old typed', 'chat_send new typed', 'chat_poll new ', 'chat_poll new '),
		'renewals' => 1,
	), $r, 'the message goes out, the polls go on, a lost connection is told');
}

// The screens with an endpoint of their own: the token is read as each
// request leaves, and the endpoint names a stale one before it works.
function test_panel_open_overnight_own_endpoints()
{
	foreach (array(
		'assets/js/translations.js' => 'translations_action.php',
		'assets/js/add_order.js' => 'add_order.php',
		'assets/js/pack.js' => 'pack.php',
		'assets/js/marketplace_products.js' => 'marketplace_products.php',
		'assets/js/pick_waves.js' => 'pick_wave.php',
		'assets/js/event_check_in.js' => 'event_check_in.php',
		'assets/js/erp_account_quick.js' => 'erp_account_quick.php',
		'includes/erp/account_form.php' => 'erp_taxpayer_lookup.php',
	) as $script => $endpoint) {
		$source = panel_overnight_source($script);
		pg_assert_true((bool) preg_match('/pgPanelToken\.ask\(function \(\) \{\s*(body\.set\([\'"]token[\'"], |payload\.token = )window\.software_token/', $source), $script . ' sends through the page\'s token keeper');
		pg_assert_false(strpos($source, "append('token'"), $script . ' keeps no token of its own');
		pg_assert_contains("'code' => 'token'", panel_overnight_source($endpoint), $endpoint . ' names a stale token');
	}
}

function test_panel_open_overnight_pack_scan_counts_with_the_renewed_token()
{
	$post = panel_overnight_function(panel_overnight_source('assets/js/pack.js'), 'post', '    ');
	$r = panel_overnight_node('window.software_token = "old"; window.pgPanelToken.hold(function (t) { window.software_token = t; });'
		. 'var fetch = function (url, o) { sent.push(o.body); var ok = o.body.indexOf("token=new") >= 0;'
		. ' return Promise.resolve(new Response(JSON.stringify(ok ? { ok: true } : { ok: false, code: "token", message: "stale" }), { status: ok ? 200 : 403 })); };' . "\n"
		. $post . "\n"
		. 'post({ code: "869" }).then(function (a) { return post({ code: "870" }).then(function (b) {'
		. ' console.log(JSON.stringify({ a: a.ok, b: b.ok, sent: sent, renewals: renewals })); }); });');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('a' => true, 'b' => true, 'sent' => array('code=869&token=old', 'code=869&token=new', 'code=870&token=new'), 'renewals' => 1), $r, 'one renewal, each scan counted once');
}
