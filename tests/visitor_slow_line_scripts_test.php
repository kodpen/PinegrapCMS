<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Scripts of the visitor pages on a slow line, each in its source and its
 * hand-kept minified twin, run by Node: the related products
 * (cross_sell.*.js) and the site chat (chat_site.*.js).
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

// What the script prints as JSON; null when Node is not there.
function visitor_slow_line_node($script)
{
	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgslowline');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A named function of a script, to its closing brace; for functions whose
// strings hold braces in pairs.
function visitor_slow_line_function($source, $name)
{
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	for ($end = strpos($source, '{', $start), $depth = 0; $end < strlen($source); $end++) {
		$depth += ($source[$end] === '{') ? 1 : (($source[$end] === '}') ? -1 : 0);

		if ($depth === 0) {
			break;
		}
	}

	return substr($source, $start, $end - $start + 1);
}

function test_visitor_slow_line_cross_sell_keeps_the_newest_answer()
{
	foreach (array('src', 'min') as $kind) {
		$got = visitor_slow_line_node("
			var window = {}, software = {}, software_path = '/', software_directory = 'p', sent = [], fades = [];
			function jq() { return jq.one; }
			jq.one = {};
			['hide', 'empty', 'fadeIn', 'append', 'prop', 'on', 'html', 'click'].forEach(function (n) { jq.one[n] = function () { return jq.one; }; });
			jq.one.fadeOut = function () { fades.push(1); return { promise: function () { return { done: function () {} }; } }; };
			jq.each = function () {};
			jq.ajax = function (o) { var r = { data: o.data }; r.done = function (f) { r.ok = f; return r; }; r.fail = function (f) { r.no = f; return r; }; sent.push(r); return r; };
			var software_\$ = jq;
			" . pg_test_read_source(PG_FUNCTIONS_DIR . '/cross_sell.' . $kind . '.js') . "
			var c = software.cross_sell.init({ products: [1] });
			c.products = [2]; c.update();
			sent[1].ok({ items: [2] }); sent[0].ok({ items: [1] });
			var kept = c.api_response;
			c.products = [3]; c.update(); if (sent[2].no) { sent[2].no(); } c.update();
			console.log(JSON.stringify([kept, sent.length]));");

		if ($got === null) {
			return;
		}

		pg_assert_same('{"items":[2]}', $got[0], $kind . ': the late answer of the earlier choice is dropped');
		pg_assert_same(4, $got[1], $kind . ': a request that failed is asked again');
	}
}

function test_visitor_slow_line_chat_keeps_the_text_typed_meanwhile()
{
	foreach (array('src' => array('clearSent', 'textarea', 'state', 'autoGrow', 'refreshSendState'), 'min' => array('pgSent', 'V', 'o', 'xe', 'Ce')) as $kind => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/chat_site.' . $kind . '.js');
		$function = visitor_slow_line_function($source, $names[0]);
		pg_assert_true($function !== '', $kind . ': the sent text is taken out by a function');

		if ($function === '') {
			continue;
		}

		$got = visitor_slow_line_node("var " . $names[1] . " = {}, " . $names[2] . " = {}; function " . $names[3] . "() {} function " . $names[4] . "() {}\n"
			. $function . "
			console.log(JSON.stringify([['Hello', 'Hello'], ['  Hello\\nand one more', 'Hello'], ['Another text', 'Hello']].map(function (c) {
				" . $names[1] . ".value = c[0]; " . $names[0] . "(c[1]); return " . $names[1] . ".value;
			})));");

		if ($got === null) {
			return;
		}

		pg_assert_same(array('', 'and one more', 'Another text'), $got, $kind);
	}
}

function test_visitor_slow_line_chat_says_that_the_connection_failed()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/chat_site.src.js');
	$min = pg_test_read_source(PG_FUNCTIONS_DIR . '/chat_site.min.js');

	foreach (array('src' => array($source, 'api', 'STR', 'config'), 'min' => array($min, 'de', 'i', 'a')) as $kind => $names) {
		$got = visitor_slow_line_node("var " . $names[2] . " = { connection: 'words' }, " . $names[3] . " = { token: 't', api_url: '/api' };
			var document = { documentElement: { getAttribute: function () { return null; } } }, reply = '';
			function XMLHttpRequest() {}
			XMLHttpRequest.prototype = { open: function () {}, setRequestHeader: function () {}, send: function () { this.readyState = 4; this.responseText = reply; this.onreadystatechange(); } };
			" . visitor_slow_line_function($names[0], $names[1]) . "
			console.log(JSON.stringify(['', '<html>', '{\"status\":\"success\"}'].map(function (r) { var said; reply = r; " . $names[1] . "('x', { op: 1 }, function (e) { said = [e.status, e.message]; }); return said; })));");

		if ($got === null) {
			return;
		}

		pg_assert_same(array(array('error', 'words'), array('error', 'words'), array('success', null)), $got, $kind . ': no answer is a refusal with words');
	}

	pg_assert_same(2, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php'), "'connection' => lang("), 'both the visitor and the member have the words');
	pg_assert_same(3, substr_count($source, 'clearSent(message.body)') + substr_count($source, 'clearSent(body);'), 'both sends and the poll use it');
	pg_assert_contains('!u&&o.lostBody&&a.body===o.lostBody&&pgSent(a.body)', $min, 'a message that did arrive leaves the text area');
}
