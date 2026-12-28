<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answer a visitor gets whose browser keeps no cookie: the
 * endpoints a page's script or a small form posts to refuse with the reason
 * (pg_session_refusal_message()), not with "Reload the page", which cannot
 * help there; the favourite hearts stay hidden; and the add to cart button
 * of add_to_cart.src.js writes no order that nobody can reach.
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

function visitor_cookies_refused_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_visitor_cookies_refused_message()
{
	pg_assert_true(pg_request_sent_no_cookies(array()), 'no cookie at all');
	pg_assert_same(false, pg_request_sent_no_cookies(array('pg_ret' => '1.1.1')), 'any cookie proves the browser keeps them');

	$refused = pg_session_refusal_message(array());
	pg_assert_contains('cookies', $refused, 'names the cookies');
	pg_assert_same($refused, pg_session_refusal_message(array(), true), 'the reason comes before signing in again');

	// The session cookie alone was lost: reloading does help.
	$lost = array('pg_ret' => '1.1.1');
	pg_assert_same('Your session has expired. Reload the page and try again.', pg_session_refusal_message($lost));
	pg_assert_same('Your session has expired. Reload the page and sign in again.', pg_session_refusal_message($lost, true));
}

function test_visitor_cookies_refused_endpoints_ask_for_the_message()
{
	foreach (array('wishlist.php', 'comment_like.php', 'comment_own.php', 'record_like.php', 'stock_notify.php', 'address_suggest.php',
		'sms_code.php', 'track_shipment.php', 'withdraw.php', 'passkey.php', 'application_juror.php') as $path) {
		$source = visitor_cookies_refused_source($path);
		pg_assert_contains('pg_session_refusal_message($_COOKIE', $source, $path);
		pg_assert_same(0, preg_match('/lang\(\'Your session (has )?expired\. Reload/', $source), $path . ': a session refusal of its own');
	}
}

function test_visitor_cookies_refused_data_rows()
{
	$visitor = pg_data_rows_token_refused(array(), 0);
	pg_assert_same(403, $visitor['status']);
	pg_assert_same('token', $visitor['body']['error'], 'the code the script starts again on stays');
	pg_assert_same(pg_session_refusal_message(array()), $visitor['body']['message']);

	$kept = pg_data_rows_token_refused(array('pg_ret' => '1'), 0);
	pg_assert_same('The page has been open too long. Reload it and try again.', $kept['body']['message']);
}

function visitor_cookies_refused_node($script)
{
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgvc');
	file_put_contents($file, $script);
	$out = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);

	return trim($out);
}

// A document whose browser keeps cookies or drops them. navigator.cookieEnabled
// stays true either way, as it does in Chromium with every cookie blocked.
function visitor_cookies_refused_jar()
{
	return 'Object.defineProperty(globalThis, "navigator", { value: { cookieEnabled: true }, configurable: true });
		function jar(doc, keeps) {
			var kept = {};
			Object.defineProperty(doc, "cookie", {
				get: function () { return Object.keys(kept).map(function (k) { return k + "=" + kept[k]; }).join("; "); },
				set: function (c) {
					var p = c.split(";")[0].split("=");
					if (!keeps()) return;
					if (/max-age=0/i.test(c)) delete kept[p[0]]; else kept[p[0]] = p[1];
				}
			});
			return doc;
		}
		';
}

function test_visitor_cookies_refused_hearts_stay_hidden()
{
	$path = json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_wishlist.js');
	$out = visitor_cookies_refused_node(visitor_cookies_refused_jar() . 'var W = require(' . $path . ');
		function run(enabled) {
			var asked = 0;
			var heart = { getAttribute: function () { return "5"; }, setAttribute: function () {} };
			var doc = jar({ querySelectorAll: function () { return [heart]; }, addEventListener: function () {}, getElementById: function () { return null; } }, function () { return enabled; });
			var win = { addEventListener: function () {}, navigator: navigator };
			W.create({ document: doc, window: win, config: { url: "/w.php" }, fetch: function () { asked++; return Promise.reject(new Error("x")); } }).start();
			return asked + doc.cookie;
		}
		console.log(run(false) + " " + run(true));');

	if ($out !== null) {
		pg_assert_same('0 1', $out, 'state requests with cookies refused, then kept');
	}
}

function test_visitor_cookies_refused_add_to_cart_script()
{
	foreach (array('src', 'min') as $kind) {
		$out = visitor_cookies_refused_node(visitor_cookies_refused_jar() . 'var press, sent = [], said = [], done = [];
			var keeps = false, document = jar({}, function () { return keeps; });
			var window = { alert: function (t) { said.push(t); } };
			var software = {}, software_path = "/", software_directory = "p";
			var button = { data: function () { return 7; }, click: function (f) { press = f; }, fadeIn: function () {} };
			function software_$(x) { return (typeof x === "string") ? { each: function (f) { f.call(button); } } : button; }
			software_$.ajax = function (o) { var b = JSON.parse(o.data); sent.push(b.cookies); return { done: function (f) {
				f(b.cookies === false ? { status: "error", code: "cookies", message: "why" } : { status: "success" }); } }; };
			' . visitor_cookies_refused_source('add_to_cart.' . $kind . '.js') . '
			software.add_to_cart.init({ complete: function (r) { done.push(r.status); } });
			press(); keeps = true; press();
			console.log(JSON.stringify([sent, said, done, document.cookie]));');

		if ($out !== null) {
			pg_assert_same('[[false,null],["why"],["error","success"],""]', $out, 'add_to_cart.' . $kind . '.js');
		}
	}
}

function test_visitor_cookies_refused_add_to_cart_writes_no_order()
{
	$source = visitor_cookies_refused_source('add_to_cart.php');
	$refusal = strpos($source, "(\$request['cookies'] ?? null) === false) && pg_request_sent_no_cookies(\$_COOKIE)");
	pg_assert_true($refusal !== false, 'the refusal');
	pg_assert_true($refusal < strpos($source, 'initialize_order();'), 'before the order is written');
}
