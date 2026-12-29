<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's offline notice (offline.html) goes back to the page asked for
 * by itself once the site can be reached: an installed panel has no address
 * bar to load it from. The worker (sw.js) hands it the address it asks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the notice's own script in Node: reach says whether the site answers,
// hidden whether the panel is out of sight. $script sets out.
function _panel_offline_notice_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgo');
	file_put_contents($file, '
"use strict";
var html = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/offline.html') . ', "utf8");
var code = (html.match(/<script>([\s\S]*?)<\/script>/) || ["", ""])[1].replace("{{state}}", "/pinegrap/session_state.php");
var S = {reach: false, asked: [], loaded: 0, tick: null, every: 0}, on = {};
var document = {hidden: false, addEventListener: function (type, fn) { on[type] = fn; }};
var window = {addEventListener: function (type, fn) { on[type] = fn; }, setInterval: function (fn, ms) { S.tick = fn; S.every = ms; }};
require("vm").runInNewContext(code, {
	window: window, document: document, location: {reload: function () { S.loaded++; }},
	fetch: function (url) { S.asked.push(url); return S.reach ? Promise.resolve({status: 200}) : Promise.reject(new Error("down")); }
});
async function fire(type) { if (type === "tick") { S.tick && S.tick(); } else { on[type] && on[type](); } await new Promise(function (r) { setImmediate(r); }); }
var out = null;
(async function () { ' . $script . ' })().then(function () { console.log(JSON.stringify(out)); }, function (e) { console.log(JSON.stringify({error: String(e)})); });
');

	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	return json_decode((string) end($out), true);
}

function test_panel_offline_notice_comes_back_by_itself()
{
	$r = _panel_offline_notice_node('
		await fire("online");
		var down = S.loaded;
		S.reach = true;
		document.hidden = true; await fire("tick"); var unseen = S.loaded;
		document.hidden = false; await fire("tick");
		out = {down: down, unseen: unseen, loaded: S.loaded, asked: S.asked, every: S.every};
	');

	if ($r === null) {
		return;
	}

	pg_assert_same(0, $r['down'], 'the device has a line, the site does not answer: the notice stays');
	pg_assert_same(0, $r['unseen'], 'nothing is asked while the panel is out of sight');
	pg_assert_same(1, $r['loaded'], 'the site answers again: the page asked for is loaded, without an online event');
	pg_assert_same(array('/pinegrap/session_state.php', '/pinegrap/session_state.php'), $r['asked'], 'the small address is asked, not the page');
	pg_assert_true($r['every'] >= 10000, 'not a stream of requests on a weak line');
}

function test_panel_offline_notice_is_handed_its_address()
{
	$worker = (string) file_get_contents(PG_FUNCTIONS_DIR . '/sw.js');
	$notice = (string) file_get_contents(PG_FUNCTIONS_DIR . '/offline.html');

	preg_match_all('/\{\{(\w+)\}\}/', substr($notice, strpos($notice, '<html')), $marks);
	pg_assert_true(preg_match('/\\\\\{\\\\\{\(([a-z|]+)\)\\\\\}\\\\\}/', $worker, $known) === 1, 'the worker names the marks it fills');
	pg_assert_same(array(), array_values(array_diff(array_unique($marks[1]), explode('|', $known[1]))), 'every mark of the notice is filled');
	pg_assert_contains("new URL('session_state.php', self.registration.scope)", $worker, 'the address stands beside the worker, whatever page was asked for');
}
