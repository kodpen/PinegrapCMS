<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's service worker (sw.js), run under Node on small
 * fakes of the worker's surroundings: a renewed push subscription reaches
 * the site with the session's form token.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the worker loaded: fire(type, event) calls its listener
// and waits for what it was asked to wait for, W holds what the fakes saw.
// The script sets out. null without Node.
function _panel_worker_node($script)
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

	$file = tempnam(sys_get_temp_dir(), 'pgw');
	file_put_contents($file, '
"use strict";
var fs = require("fs"), vm = require("vm");
var W = {posts: [], shown: [], opened: [], store: {}, answers: {}, subscription: null, made: null, old: "OLDKEY"};
var on = {};
function clone(v) { return v === undefined ? undefined : JSON.parse(JSON.stringify(v)); }
var self = {
	location: {href: "https://site.example/pinegrap/sw.js?v=1"},
	addEventListener: function (type, fn) { on[type] = fn; },
	skipWaiting: function () {},
	clients: {matchAll: function () { return Promise.resolve([]); }, claim: function () {}, openWindow: function (url) { W.opened.push(url); return Promise.resolve(null); }},
	registration: {
		scope: "https://site.example/pinegrap/",
		showNotification: function (title, options) { W.shown.push({title: title, tag: options.tag, data: clone(options.data)}); return Promise.resolve(); },
		pushManager: {
			getSubscription: function () { return Promise.resolve(W.subscription); },
			subscribe: function (options) { W.made = options; return Promise.resolve(sub("https://push.example/made")); }
		}
	}
};
function sub(endpoint) { return {endpoint: endpoint, options: {applicationServerKey: W.old}, toJSON: function () { return {endpoint: endpoint, keys: {p256dh: "p", auth: "a"}}; }}; }
function Response_(body) { this.body = body; }
Response_.prototype.json = function () { return Promise.resolve(JSON.parse(this.body)); };
var caches = {open: function (name) { return Promise.resolve({
	match: function (key) { var v = W.store[name + " " + key]; return Promise.resolve(v === undefined ? undefined : new Response_(v)); },
	put: function (key, response) { W.store[name + " " + key] = response.body; return Promise.resolve(); }
}); }};
function fetch_(url, options) {
	var body = JSON.parse(options.body);
	W.posts.push(body);
	var answer = W.answers[body.action];
	return Promise.resolve({ok: true, json: function () { return Promise.resolve(clone(answer === undefined ? {status: "error"} : answer)); }});
}
vm.runInNewContext(fs.readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/sw.js') . ', "utf8"), {
	self: self, caches: caches, fetch: fetch_, Request: function (u) { this.url = u; }, Response: Response_, URL: URL,
	Promise: Promise, JSON: JSON, Date: Date, setTimeout: function () {}, console: console
});
function fire(type, event) {
	var waits = [];
	event = event || {};
	event.waitUntil = function (p) { waits.push(p); };
	on[type](event);
	return Promise.all(waits);
}
var out = null;
(async function () { ' . $script . ' })().then(function () { console.log(JSON.stringify(out)); }, function (e) { console.log(JSON.stringify({error: String(e && e.stack || e)})); });
');

	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$answer = json_decode((string) end($out), true);

	return is_array($answer) ? $answer : array('error' => implode("\n", $out));
}

function _panel_worker_ran($r)
{
	if ($r === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return false;
	}

	pg_assert_false(isset($r['error']) ? $r['error'] : false, 'the worker ran');

	return !isset($r['error']);
}

// -- a renewed subscription ---------------------------------------------------

function test_panel_worker_renewal_carries_the_form_token()
{
	$r = _panel_worker_node('
		W.answers = {session_token: {status: "success", data: {token: "T1"}}, push_subscribe: {status: "success"}};
		await fire("pushsubscriptionchange", {oldSubscription: sub("https://push.example/old"), newSubscription: sub("https://push.example/new")});
		out = W.posts;');

	if (_panel_worker_ran($r)) {
		pg_assert_same(array('session_token', 'push_subscribe'), array_column($r, 'action'));
		pg_assert_same('T1', $r[1]['token'] ?? null);
		pg_assert_same('https://push.example/new', $r[1]['subscription']['endpoint'] ?? null);
		pg_assert_same('https://push.example/old', $r[1]['old_endpoint'] ?? null);
	}
}

// A browser that ends the old subscription and makes none itself.
function test_panel_worker_renewal_makes_a_subscription_with_the_old_key()
{
	$r = _panel_worker_node('
		W.answers = {session_token: {status: "success", data: {token: "T1"}}, push_subscribe: {status: "success"}};
		await fire("pushsubscriptionchange", {oldSubscription: sub("https://push.example/old"), newSubscription: null});
		out = {posts: W.posts, made: W.made};');

	if (_panel_worker_ran($r)) {
		pg_assert_same(array('userVisibleOnly' => true, 'applicationServerKey' => 'OLDKEY'), $r['made']);
		pg_assert_same('https://push.example/made', $r['posts'][1]['subscription']['endpoint'] ?? null);
	}
}

function test_panel_worker_renewal_signed_out_sends_nothing()
{
	$r = _panel_worker_node('
		await fire("pushsubscriptionchange", {oldSubscription: sub("https://push.example/old"), newSubscription: sub("https://push.example/new")});
		W.old = null;
		await fire("pushsubscriptionchange", {oldSubscription: null, newSubscription: null});
		out = W.posts;');

	if (_panel_worker_ran($r)) {
		pg_assert_same(array('session_token'), array_column($r, 'action'), 'no token, no write; no subscription, nothing asked');
	}
}
