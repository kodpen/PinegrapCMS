<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account drawer of Add order: the answer of the account
 * opened before never lands in the drawer of the one opened now. The click
 * handler is taken from the page's script and run under node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_add_order_account_drawer_drops_the_answer_of_the_account_before()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/add_order.js');
	$from = strpos($source, '/* ── The account drawer');
	$to = strpos($source, '/* ── Payment controls');

	pg_assert_same(true, ($from !== false) && ($to > $from), 'the account drawer\'s code is found');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgsaleledger') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, '
var nodes = {}, press, asked = [];
function byId(id) {
	return nodes[id] = nodes[id] || { attributes: {}, setAttribute: function (n, v) { this.attributes[n] = v; }, removeAttribute: function (n) { delete this.attributes[n]; }, classList: { add: function () {}, remove: function () {} }, querySelector: function () { return {}; }, firstChild: {} };
}
var root = { addEventListener: function (type, does) { press = does; } };
var t = { loading: "Loading", loadFailed: "Failed" }, cfg = { drawerUrl: "x" };
var pgUI = { drawer: { show: function () {} } }, window = { pgUI: pgUI };
function fetch() { return new Promise(function (yes, no) { asked.push({ yes: yes, no: no }); }); }
function open(id) { press({ target: { closest: function () { return { getAttribute: function () { return id; } }; } } }); }
function answer(name) { return { json: function () { return { title: name, url: name, html: name }; } }; }
' . substr($source, $from, $to - $from) . '
function wait() { return new Promise(function (done) { setTimeout(done, 5); }); }
(async function () {
	var seen = [];
	open("1"); open("2");
	asked[1].yes(answer("second")); await wait();
	asked[0].yes(answer("first")); await wait();
	seen.push(nodes.erp_drawer_title.textContent, nodes.erp_drawer_body.innerHTML);
	open("3"); open("4");
	asked[2].no(new Error("lost")); await wait();
	seen.push(nodes.erp_drawer_title.textContent, "aria-busy" in nodes.erp_drawer.attributes);
	console.log(JSON.stringify(seen));
}());');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(array('second', 'second', 'Loading', true), json_decode(implode("\n", $out), true), 'the account opened last stands, and a lost answer of the one before says nothing');
}
