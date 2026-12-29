<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The counter sale (assets/js/add_order.js) after a request without an
 * answer: whether the server took the scan is not known, so the screen says
 * the cart may be out of date, takes no further product, and says "reloaded"
 * only once the cart really was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the part of the script from refresh() to showSession(), and addItem(),
// in Node with fakes. $script sets out. null without Node.
function _add_order_lost_line_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/add_order.js');
	$cut = function ($from, $to) use ($source) {
		$start = strpos($source, $from);
		$end = ($start === false) ? false : strpos($source, $to, $start);

		return ($end === false) ? '' : substr($source, $start, $end - $start);
	};

	$file = tempnam(sys_get_temp_dir(), 'pgl');
	file_put_contents($file, '
"use strict";
var S = {up: false, foot: [], sent: [], applied: 0, timers: [], beeps: 0}, on = {};
var t = {offline: "reloaded", badAnswer: "unreadable, reloaded", behind: "may be out of date"};
var state = {cartId: 7}, el = {qty: {value: 1}};
var window = {addEventListener: function (type, fn) { on[type] = fn; }, setTimeout: setLater, clearTimeout: function () { S.timers = []; }};
function setLater(fn) { S.timers.push(fn); return S.timers.length; }
var setTimeout = setLater, clearTimeout = window.clearTimeout;
function getJson() { return S.up ? Promise.resolve({cart: {}}) : Promise.reject(new Error("down")); }
function apply() { S.applied++; }
function productError(text) { S.foot.push(text); }
function beep() { S.beeps++; }
function newSale() {}
function qtyOk() { return true; }
function askDate() {}
function send(action) { S.sent.push(action); return Promise.resolve(null); }
' . $cut('    // The screen may no longer match the server', '    function showSession(') . "\n" . $cut('    function addItem(', '    /* A small combobox') . '
function rest() { return new Promise(function (r) { setImmediate(r); }); }
async function tick() { var due = S.timers; S.timers = []; due.forEach(function (fn) { fn(); }); await rest(); }
function said() { return S.foot[S.foot.length - 1]; }
var out = null;
(async function () { ' . $script . ' })().then(function () { console.log(JSON.stringify(out)); }, function (e) { console.log(JSON.stringify({error: String(e && e.stack || e)})); });
');

	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	return json_decode((string) end($out), true);
}

function test_add_order_lost_line_says_reloaded_once_it_is()
{
	$r = _add_order_lost_line_node('
		fault({kind: "offline"}); await rest();
		var dead = said();
		await tick(); var still = said();
		addItem({product_id: 1}); var refused = S.sent.length; await rest();
		S.up = true; await tick(); var back = said();
		addItem({product_id: 1});
		out = {dead: dead, still: still, refused: refused, back: back, applied: S.applied, sent: S.sent, left: S.timers.length};
	');

	if ($r === null) {
		return;
	}

	pg_assert_same('may be out of date', $r['dead'], 'the reload went over the same dead line');
	pg_assert_same('may be out of date', $r['still'], 'asked again, still nothing');
	pg_assert_same(0, $r['refused'], 'a product scanned meanwhile is not sent: the last one may already be in the cart');
	pg_assert_same('reloaded', $r['back'], 'the cart came: now it says so');
	pg_assert_same(1, $r['applied'], 'and shows it');
	pg_assert_same(array('add_item'), $r['sent'], 'products are taken again');
	pg_assert_same(0, $r['left'], 'nothing goes on asking');
}

function test_add_order_lost_line_short_break()
{
	$r = _add_order_lost_line_node('
		S.up = true; fault({kind: "bad"}); await rest(); var bad = said();
		S.up = false; fault({kind: "offline"}); await rest(); fault({kind: "offline"}); await rest();
		var loops = S.timers.length;
		S.up = true; on.online && on.online(); await rest();
		out = {bad: bad, loops: loops, back: said()};
	');

	if ($r === null) {
		return;
	}

	pg_assert_same('unreadable, reloaded', $r['bad'], 'the line holds: its own sentence, as before');
	pg_assert_same(1, $r['loops'], 'two faults, one loop');
	pg_assert_same('reloaded', $r['back'], 'the device is online: asked at once');
}
