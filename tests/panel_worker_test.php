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

// -- which banners a wake-up draws --------------------------------------------

function test_panel_worker_draws_each_piece_of_news_once()
{
	$r = _panel_worker_node('
		var item = function (id, at) { return {id: String(id), tag: "pg-notification-" + id, title: "N" + id, timestamp: at}; };
		var wake = async function (data) { W.shown = []; W.answers.push_pending = {status: "success", data: data}; await fire("push", {data: null}); return W.shown.map(function (s) { return s.title; }); };
		out = {};
		out.first = await wake([item(5, 50), item(4, 40), item(3, 30), item(2, 20), item(1, 10)]);
		out.next = await wake([item(6, 60), item(5, 50), item(4, 40), item(3, 30), item(2, 20), item(1, 10)]);
		out.again = await wake([item(6, 60), item(5, 50)]);
		out.later = await wake([item(6, 60), item(5, 70)]);
		out.held = await wake([item(6, 60), item(5, 70), item(9, 35)]);
		out.none = await wake([]);');

	if (_panel_worker_ran($r)) {
		pg_assert_same(array('N5', 'N4', 'N3'), $r['first'], 'the three newest of a burst');
		pg_assert_same(array('N6'), $r['next'], 'then only what is new, not the rest of the burst');
		pg_assert_same(array('N6'), $r['again'], 'nothing new: a push must show something, the newest');
		pg_assert_same(array('N5'), $r['later'], 'sent again at a later time');
		pg_assert_same(array('N9'), $r['held'], 'older news held back until now');
		pg_assert_same(array('Notification'), $r['none']);
	}
}

// Storage refused (a private window, a full disk): the banners still come.
function test_panel_worker_draws_without_its_store()
{
	$r = _panel_worker_node('
		caches.open = function () { return Promise.reject(new Error("no storage")); };
		W.answers.push_pending = {status: "success", data: [{id: "1", tag: "a", title: "N1", timestamp: 1}]};
		await fire("push", {data: null});
		out = W.shown.map(function (s) { return s.title; });');

	if (_panel_worker_ran($r)) {
		pg_assert_same(array('N1'), $r);
	}
}

// The worker can tell held news from old only if the panel names more rows
// than it draws.
function test_panel_worker_is_named_more_than_it_draws()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	if (!defined('PG_PANEL_ACTIONS')) {
		define('PG_PANEL_ACTIONS', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');

	pg_assert_same(20, PG_PUSH_PENDING_MAX);
	pg_assert_contains('count($array) >= PG_PUSH_PENDING_MAX', pg_test_function_source('pg_panel_push_pending'));
}

// -- a tapped banner ----------------------------------------------------------

function test_panel_worker_tap_reads_the_bell_row()
{
	$r = _panel_worker_node('
		var tap = async function (id) {
			W.posts = []; W.opened = [];
			await fire("notificationclick", {notification: {close: function () {}, data: {id: id, url: "view_order.php?id=7"}}});
			return {posts: W.posts.slice(), opened: W.opened};
		};
		W.answers = {session_token: {status: "success", data: {token: "T1"}}, edit_notifications: {status: "success"}};
		out = {bell: await tap("12"), chat: await tap("chat-5"), generic: await tap(undefined)};
		W.answers = {};
		out.signed_out = await tap("12");
		W.answers.push_pending = {status: "success", data: [{id: "12", tag: "a", title: "N", timestamp: 1, url: "view_order.php?id=7"}]};
		await fire("push", {data: null});
		out.data = W.shown[0].data;');

	if (_panel_worker_ran($r)) {
		$open = array('https://site.example/pinegrap/view_order.php?id=7');

		pg_assert_same(array(
			array('action' => 'session_token'),
			array('action' => 'edit_notifications', 'do_action' => 'mark_read', 'id' => 12, 'token' => 'T1'),
		), $r['bell']['posts']);
		pg_assert_same($open, $r['bell']['opened']);

		pg_assert_same(array(), $r['chat']['posts'], 'a conversation is read by its own screen');
		pg_assert_same(array(), $r['generic']['posts']);

		pg_assert_same(array('session_token'), array_column($r['signed_out']['posts'], 'action'));
		pg_assert_same($open, $r['signed_out']['opened'], 'the page opens all the same');

		pg_assert_same(array('url' => 'view_order.php?id=7', 'id' => '12'), $r['data'], 'a drawn banner knows its row');
	}
}
