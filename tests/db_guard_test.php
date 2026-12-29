<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the database availability guard (includes/db_guard.php): the
 * breaker's state file in a temporary directory, the length an outage is
 * reported with, the one-line-a-minute error log, a state file that cannot be
 * removed, and the answer a browser, an API client and a cron run get while
 * the breaker is open.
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
require_once(PG_FUNCTIONS_DIR . '/includes/db_guard.php');

// A fresh, empty state directory; the guard reads it from the override.
function db_guard_test_dir()
{
	$dir = sys_get_temp_dir() . '/pg_db_guard_test_' . getmypid() . '_' . mt_rand();
	@mkdir($dir, 0700, true);
	$GLOBALS['pg_db_guard_dir'] = $dir;
	pg_db_guard_tripped_at(true);
	pg_db_guard_outage(true);
	unset($GLOBALS['pg_db_guard_recovered_from']);

	return $dir;
}

function db_guard_test_done($dir)
{
	foreach ((array) glob($dir . '/*') as $file) {
		@chmod($file, 0600);
		@unlink($file);
	}

	@chmod($dir, 0700);
	@rmdir($dir);
	unset($GLOBALS['pg_db_guard_dir'], $GLOBALS['pg_db_guard_recovered_from']);
	pg_db_guard_tripped_at(true);
	pg_db_guard_outage(true);
}

// The override points every state file at the given directory.
function test_db_guard_dir_override()
{
	$dir = db_guard_test_dir();

	pg_assert_same($dir, pg_db_guard_dir());

	pg_db_guard_trip(1040);
	pg_assert_true(is_file($dir . '/db_unavailable'), 'the trip file is in the override');
	pg_assert_true(pg_db_guard_is_open(), 'open after a trip');
	pg_assert_same(1040, pg_db_guard_outage()[1], 'the error that opened it');

	db_guard_test_done($dir);
}

// A re-trip of an open breaker keeps the outage's start, and the mtime the
// window is measured from is the new write's, not the request's first stat.
function test_db_guard_retrip_reads_the_fresh_mtime()
{
	$dir = db_guard_test_dir();
	$file = $dir . '/db_unavailable';
	$start = time() - 20;

	file_put_contents($file, $start . " 1203\n");
	touch($file, $start + 10);
	pg_db_guard_tripped_at(true);
	pg_db_guard_outage(true);

	pg_assert_same($start + 10, pg_db_guard_tripped_at(), 'the first stat');

	pg_db_guard_trip(2006);

	// A file's time may be a moment behind the clock.
	pg_assert_true(pg_db_guard_tripped_at() >= $start + 19, 'the window moves with the failed probe');
	pg_assert_same(array($start, 1203), pg_db_guard_outage(), 'same outage, same start and error');

	db_guard_test_done($dir);
}

// The outage's length: up to now while the breaker is open, up to the last
// failure once it had run out with nobody asking.
function test_db_guard_outage_seconds()
{
	$now = 1700000000;

	pg_assert_same(40, pg_db_guard_outage_seconds($now - 40, $now - 2, $now, 30), 'a probe brought it back');
	pg_assert_same(25, pg_db_guard_outage_seconds($now - 3600, $now - 3575, $now, 30), 'expired an hour later: up to the last failure');
	pg_assert_same(1, pg_db_guard_outage_seconds($now - 7200, $now - 7200, $now, 30), 'one failure, then a quiet night');
	pg_assert_same(1, pg_db_guard_outage_seconds($now, $now, $now, 30), 'never under one second');
	pg_assert_same(5, pg_db_guard_outage_seconds($now - 5, $now + 600, $now, 30), 'a last failure in the future is not believed');
}

// Clearing an expired breaker records the outage up to its last failure,
// not the hours nobody visited.
function test_db_guard_clear_records_length_to_last_failure()
{
	$dir = db_guard_test_dir();
	$file = $dir . '/db_unavailable';
	$start = time() - 3600;

	file_put_contents($file, $start . " 1040\n");
	touch($file, $start + 12);
	pg_db_guard_tripped_at(true);
	pg_db_guard_outage(true);

	pg_db_guard_clear();

	pg_assert_false(is_file($file), 'the file is gone');
	pg_assert_same(array($start, 1040, 12), $GLOBALS['pg_db_guard_recovered_from']);

	db_guard_test_done($dir);
}

// A state file the request cannot remove leaves no recovery mark, or every
// healthy request would write a firewall row.
function test_db_guard_clear_without_removal_marks_nothing()
{
	if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
		return; // root removes files from a read-only directory
	}

	$dir = db_guard_test_dir();
	$file = $dir . '/db_unavailable';

	file_put_contents($file, (time() - 100) . " 1040\n");
	touch($file, time() - 90);
	chmod($dir, 0500);
	pg_db_guard_tripped_at(true);
	pg_db_guard_outage(true);

	pg_db_guard_clear();

	pg_assert_true(is_file($file), 'still there');
	pg_assert_true(empty($GLOBALS['pg_db_guard_recovered_from']), 'no recovery row for a file left behind');

	db_guard_test_done($dir);
}

// One error-log line a minute, decided from the stamp inside the file.
function test_db_guard_log_due()
{
	$now = 1700000000;

	pg_assert_true(pg_db_guard_log_due(0, $now), 'never logged');
	pg_assert_false(pg_db_guard_log_due($now - 59, $now), 'inside the minute');
	pg_assert_true(pg_db_guard_log_due($now - 60, $now), 'a minute on');
	pg_assert_true(pg_db_guard_log_due($now + 3600, $now), 'a clock that moved back does not silence the log');
}

// The second line inside a minute is not written; the stamp is the content.
function test_db_guard_log_writes_once_a_minute()
{
	$dir = db_guard_test_dir();
	$log = $dir . '/php_errors_test.log';
	$previous = ini_set('error_log', $log);

	pg_db_guard_log('database unavailable (1040): first');
	pg_db_guard_log('database unavailable (1040): second');

	ini_set('error_log', (string) $previous);

	$written = (string) @file_get_contents($log);
	pg_assert_contains('first', $written);
	pg_assert_false(strpos($written, 'second') !== false, 'the second line waits a minute');
	pg_assert_same(1, preg_match('/^\d+$/', trim((string) file_get_contents($dir . '/db_unavailable_logged'))), 'a time stamp inside');

	db_guard_test_done($dir);
}

// A browser gets HTML, an API or AJAX caller JSON, a cron run plain text.
function test_db_guard_answer_kind()
{
	pg_assert_same('text', pg_db_guard_answer_kind('cli', array()));
	pg_assert_same('html', pg_db_guard_answer_kind('fpm-fcgi', array('HTTP_ACCEPT' => 'text/html,application/xhtml+xml,*/*;q=0.8')));
	pg_assert_same('html', pg_db_guard_answer_kind('fpm-fcgi', array()));
	pg_assert_same('json', pg_db_guard_answer_kind('fpm-fcgi', array('HTTP_ACCEPT' => 'application/json')));
	pg_assert_same('json', pg_db_guard_answer_kind('fpm-fcgi', array('HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest')));
	pg_assert_same('json', pg_db_guard_answer_kind('apache2handler', array('SCRIPT_NAME' => '/pinegrap/api.php')));
	pg_assert_same('api', pg_db_guard_answer_kind('apache2handler', array('SCRIPT_NAME' => '/pinegrap/mcp.php')));
	pg_assert_same('html', pg_db_guard_answer_kind('apache2handler', array('SCRIPT_NAME' => '/pinegrap/api_docs.php')));
}

// A script's fetch() sends a wildcard Accept and no X-Requested-With; the
// browser names it with Sec-Fetch-Dest. One that asks for a page gets a page.
function test_db_guard_answer_kind_plain_fetch()
{
	$fetch = array('HTTP_ACCEPT' => '*/*', 'HTTP_SEC_FETCH_DEST' => 'empty');

	pg_assert_same('json', pg_db_guard_answer_kind('fpm-fcgi', $fetch + array('SCRIPT_NAME' => '/pinegrap/my_reviews.php')));
	pg_assert_same('json', pg_db_guard_answer_kind('fpm-fcgi', array('HTTP_SEC_FETCH_DEST' => 'empty')));
	pg_assert_same('api', pg_db_guard_answer_kind('fpm-fcgi', $fetch + array('SCRIPT_NAME' => '/pinegrap/integration.php')));
	pg_assert_same('html', pg_db_guard_answer_kind('fpm-fcgi', array('HTTP_ACCEPT' => 'text/html,*/*') + $fetch));
	pg_assert_same('html', pg_db_guard_answer_kind('fpm-fcgi', array('HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_ACCEPT' => '*/*')));
	pg_assert_same('html', pg_db_guard_answer_kind('fpm-fcgi', array('HTTP_SEC_FETCH_DEST' => 'iframe', 'HTTP_ACCEPT' => '*/*')));
}

// The Site API and the MCP server answer their own envelope whatever the
// caller accepts: curl, requests and generated SDKs send */* or nothing.
function test_db_guard_answer_kind_api_entries()
{
	$any = array('HTTP_ACCEPT' => '*/*');

	pg_assert_same('api', pg_db_guard_answer_kind('fpm-fcgi', $any + array('SCRIPT_NAME' => '/pinegrap/integration.php', 'PATH_INFO' => '/meta')));
	pg_assert_same('api', pg_db_guard_answer_kind('fpm-fcgi', array('SCRIPT_NAME' => '/pinegrap/integration.php')));
	pg_assert_same('api', pg_db_guard_answer_kind('fpm-fcgi', array('SCRIPT_NAME' => '/pinegrap/integration.php', 'HTTP_ACCEPT' => 'application/json')));
	pg_assert_same('api', pg_db_guard_answer_kind('fpm-fcgi', $any + array('SCRIPT_NAME' => '/pinegrap/mcp.php')));
	pg_assert_same('api', pg_db_guard_answer_kind('fpm-fcgi', $any + array('SCRIPT_NAME' => '/pinegrap/mcp_compact.php')));

	// The site-root address reaches mcp.php through the router.
	pg_assert_same('api', pg_db_guard_answer_kind('fpm-fcgi', $any + array('SCRIPT_NAME' => '/pinegrap/router.php', 'REQUEST_URI' => '/mcp.php')));
	pg_assert_same('api', pg_db_guard_answer_kind('fpm-fcgi', $any + array('SCRIPT_NAME' => '/index.php', 'REQUEST_URI' => '/MCP_Compact.php?x=1')));
	pg_assert_same('html', pg_db_guard_answer_kind('fpm-fcgi', $any + array('SCRIPT_NAME' => '/pinegrap/router.php', 'REQUEST_URI' => '/about-us')));
	pg_assert_same('html', pg_db_guard_answer_kind('fpm-fcgi', $any + array('SCRIPT_NAME' => '/pinegrap/router.php', 'REQUEST_URI' => '/mcp.php/../about-us')));

	// The panel's own endpoint keeps the guard's flat JSON.
	pg_assert_same('json', pg_db_guard_answer_kind('fpm-fcgi', $any + array('SCRIPT_NAME' => '/pinegrap/api.php')));
}

// The Site API's error envelope, as api_error_catalogue() documents
// database_unavailable: code, message and request id, nothing else.
function test_db_guard_api_envelope()
{
	$body = json_decode(pg_db_guard_unavailable_body('api', 'ABCDEF123456', 30, '0123456789abcdef0123456789abcdef'), true);

	pg_assert_same(array('error'), array_keys($body));
	pg_assert_same(array('code', 'message', 'request_id'), array_keys($body['error']));
	pg_assert_same('database_unavailable', $body['error']['code']);
	pg_assert_same('0123456789abcdef0123456789abcdef', $body['error']['request_id']);
	pg_assert_same(32, strlen(pg_db_guard_request_id()));
	pg_assert_same(1, preg_match('/^[0-9a-f]{32}$/', pg_db_guard_request_id()));
}

// Each body carries the reference and nothing about the server.
function test_db_guard_unavailable_bodies()
{
	$json = json_decode(pg_db_guard_unavailable_body('json', 'ABCDEF123456', 30), true);
	pg_assert_same('error', $json['status']);
	pg_assert_same(30, $json['retry_after']);
	pg_assert_same('ABCDEF123456', $json['reference']);

	$text = pg_db_guard_unavailable_body('text', 'ABCDEF123456', 30);
	pg_assert_same(1, substr_count($text, "\n"), 'one line for cron');
	pg_assert_contains('ABCDEF123456', $text);

	$html = pg_db_guard_unavailable_body('html', 'ABCDEF123456', 30);
	pg_assert_contains('<!DOCTYPE html>', $html);
	pg_assert_contains('Temporarily unavailable', $html);
	pg_assert_contains('ABCDEF123456', $html);
}

// A connection error that waiting does not fix is logged for the operator
// and its text (user name, host) stays off the public page.
function test_db_guard_hard_failure_is_logged_not_shown()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	$router = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/router.php');

	pg_assert_false(strpos($core, "h(\$err)") !== false, 'db_connect() prints no mysqli error text');
	pg_assert_contains("pg_db_guard_log('database connection failed (' . \$connect_errno", $core);
	pg_assert_contains("pg_db_guard_log('database connection failed (' . \$router_connect_errno", $router);
}

// A connection that dies while a request is being answered: every answer but
// a redirect becomes a 503, so neither a search engine nor a payment service
// takes the half-made answer for a finished one.
function test_db_guard_lost_status()
{
	foreach (array(2006, 2013, 1053, 1927, 4031) as $errno) {
		pg_assert_same(503, pg_db_guard_lost_status($errno, 200), 'a 200 after error ' . $errno);
	}

	pg_assert_same(503, pg_db_guard_lost_status(2006, 401), 'a key that could not be read is not a refusal');
	pg_assert_same(503, pg_db_guard_lost_status(2006, 404), 'a record that could not be read is not missing');
	pg_assert_same(503, pg_db_guard_lost_status(2006, 500));
	pg_assert_same(0, pg_db_guard_lost_status(2006, 302), 'a redirect keeps its status');
	pg_assert_same(0, pg_db_guard_lost_status(2006, 304));
	pg_assert_same(0, pg_db_guard_lost_status(0, 200), 'a healthy connection changes nothing');
	pg_assert_same(0, pg_db_guard_lost_status(1064, 200), 'a wrong statement is not an outage');
	pg_assert_same(0, pg_db_guard_lost_status(1213, 500), 'a deadlock is not an outage');
}

// PHP keeps one header callback, so the shared list has to run the guard's
// as well, and after the others: they may still set cookies or a status.
function test_db_guard_lost_hook_is_registered()
{
	$guard = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/db_guard.php');
	$cache = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php');

	pg_assert_true(strpos($guard, "header_register_callback('pg_db_guard_lost_hook')") !== false, 'the guard registers its hook');

	$run = substr($cache, strpos($cache, 'function pg_header_callbacks_run()'), 700);
	pg_assert_true(strpos($run, 'pg_db_guard_lost_hook') > strpos($run, 'foreach'), 'the shared list ends with the guard\'s hook');
}

// After a payment the connection may be gone: the wait answers whether it is
// back, and asks nothing more of a connection that is alive.
function test_db_guard_wait_back()
{
	$run = function ($alive, $fails, $seconds) {
		$log = array('connects' => 0, 'slept' => 0);
		$back = pg_db_guard_wait_back($seconds, array(
			'alive' => function () use ($alive) {
				return $alive;
			},
			'connect' => function () use (&$log, $fails) {
				return (++$log['connects'] > $fails);
			},
			'sleep' => function ($pause) use (&$log) {
				$log['slept'] += $pause;
			},
		));

		return array($back, $log['connects'], $log['slept']);
	};

	pg_assert_same(array(true, 0, 0), $run(true, 0, 20), 'a living connection is left alone');
	pg_assert_same(array(true, 1, 0), $run(false, 0, 20), 'back at once: no pause');

	list($back, $connects, $slept) = $run(false, 4, 20);
	pg_assert_true($back, 'back after four refusals');
	pg_assert_same(5, $connects);
	pg_assert_true($slept <= 20);

	list($back, $connects, $slept) = $run(false, 1000, 20);
	pg_assert_false($back, 'a server that stays away');
	pg_assert_true(($slept >= 18) && ($slept <= 20), 'the whole wait is used and no more');
	pg_assert_true($connects <= 15, 'a server that is down is not hammered');
}

// Nothing to wait for where no connection was ever opened (this test run).
function test_db_guard_wait_back_without_a_connection()
{
	pg_assert_true(pg_db_guard_wait_back(5));
}

// A cron run that lost the database half way ends with a failure code, as a
// run that could not connect does; every shutdown function still runs.
function test_db_guard_cron_run_that_lost_the_database_fails()
{
	$script = sys_get_temp_dir() . '/pg_db_guard_cli_' . getmypid() . '.php';
	$run = function ($errno) use ($script) {
		file_put_contents($script, '<?php require ' . var_export(PG_FUNCTIONS_DIR . '/includes/db_guard.php', true) . ';'
			. 'function errno() { return ' . (int) $errno . '; }'
			. 'pg_db_guard_cli_watch("errno");'
			. 'register_shutdown_function(function () { echo "released"; });');
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script), $output, $code);

		return array(implode('', $output), $code);
	};

	$lost = $run(2006);
	$fine = $run(0);
	@unlink($script);

	pg_assert_same(array('released', 1), $lost);
	pg_assert_same(array('released', 0), $fine);
}

// The one sentence of a JSON answer is shown in a toast as it is; the page
// carries both languages, a toast has room for the reader's.
function test_db_guard_json_sentence_is_in_the_readers_language()
{
	$body = function ($accept) {
		$answer = json_decode(pg_db_guard_unavailable_body('json', 'AB12', 30, '', $accept), true);

		return $answer['message'];
	};
	$english = 'The server is busy. Please try again in a few seconds.';
	$turkish = "Sunucu \u{15F}u anda yo\u{11F}un. L\u{FC}tfen birka\u{E7} saniye sonra tekrar deneyin.";

	pg_assert_same($turkish, $body('tr-TR,tr;q=0.9,en;q=0.8'));
	pg_assert_same($turkish, $body('TR'));
	pg_assert_same($english, $body('en-US,tr;q=0.5'));
	pg_assert_same($english, $body('trv'));
	pg_assert_same($english, $body(''));
	pg_assert_contains('Sunucu', pg_db_guard_unavailable_body('html', 'AB12', 30), 'the page keeps both');
}

// A connection lost while the site starts is a busy site, not one that is
// not installed or has a broken query: the error pages of the front door ask
// the guard first.
function test_db_guard_error_pages_ask_whether_the_connection_was_lost()
{
	$source = function ($file, $from, $to) {
		$text = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$start = (int) strpos($text, $from);

		return substr($text, $start, (int) strpos($text, $to, $start) - $start);
	};

	pg_assert_contains('pg_db_guard_stop_if_lost();', $source('router.php', 'function router_output_error(', 'http_response_code(500)'));
	pg_assert_contains('pg_db_guard_stop_if_lost();', $source('get_file.php', 'function output_error(', 'http_response_code('));
	pg_assert_contains('pg_db_guard_stop_if_lost();', $source('init.php', '$query = "SELECT * FROM config";', '$config_error = lang('));

	// Without a lost connection it returns.
	pg_db_guard_stop_if_lost();
}

// Only a page a browser opened with GET tries again by itself: a form would
// be sent twice, and an API client or a script cannot use it.
function test_db_guard_only_an_opened_page_tries_again()
{
	$get = array('REQUEST_METHOD' => 'GET');

	pg_assert_true(pg_db_guard_retries_itself('html', $get, array()));
	pg_assert_true(pg_db_guard_retries_itself('html', $get + array('HTTP_SEC_FETCH_MODE' => 'navigate'), array()));
	pg_assert_false(pg_db_guard_retries_itself('html', $get + array('HTTP_SEC_FETCH_MODE' => 'cors'), array()), 'a fetch of the page');
	pg_assert_false(pg_db_guard_retries_itself('html', array('REQUEST_METHOD' => 'POST'), array()), 'a sent form');
	pg_assert_false(pg_db_guard_retries_itself('html', array(), array()), 'an unknown method');

	foreach (array('json', 'api', 'text') as $kind) {
		pg_assert_false(pg_db_guard_retries_itself($kind, $get, array()), $kind);
		pg_assert_false(strpos(pg_db_guard_unavailable_body($kind, 'AB12', 30, '', '', true), '<script'), $kind . ' never holds a script');
	}

	// What a POST gets is the page as it was.
	$post = pg_db_guard_unavailable_body('html', 'AB12', 30);
	pg_assert_false(strpos($post, '<script'));
	pg_assert_false(strpos($post, 'by itself'));
	pg_assert_contains('<script', pg_db_guard_unavailable_body('html', 'AB12', 30, '', '', true));
}

function test_db_guard_adds_no_script_a_policy_cuts()
{
	$cuts = function ($policy, $name = 'Content-Security-Policy') {
		return pg_db_guard_policy_cuts_inline(array('Retry-After: 30', $name . ': ' . $policy));
	};

	pg_assert_false(pg_db_guard_policy_cuts_inline(array()));
	pg_assert_false($cuts("default-src 'self'; script-src 'self' 'unsafe-inline'"));
	pg_assert_false($cuts("frame-ancestors 'none'"), 'says nothing about scripts');
	pg_assert_false($cuts("script-src 'self'", 'Content-Security-Policy-Report-Only'), 'only reports');
	pg_assert_true($cuts("script-src 'self'"));
	pg_assert_true($cuts("default-src 'self'", 'content-security-policy'));
	pg_assert_true($cuts("script-src 'unsafe-inline'; script-src-elem 'self'"), 'the narrower directive decides');
	pg_assert_true($cuts("script-src 'unsafe-inline' 'nonce-abc'"), 'a nonce switches unsafe-inline off');
	pg_assert_true($cuts('sandbox'));
	pg_assert_false($cuts('sandbox allow-scripts allow-same-origin'));
	pg_assert_false(pg_db_guard_retries_itself('html', array('REQUEST_METHOD' => 'GET'), array("Content-Security-Policy: script-src 'self'")));
}

// The script itself, run in Node against a made-up browser.
function test_db_guard_page_tries_twice_and_stops()
{
	if (trim((string) @shell_exec('command -v node 2>/dev/null')) === '') {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgr');
	file_put_contents($file, 'var code = ' . json_encode(pg_db_guard_retry_script(30)) . ';' . <<<'JS'

		var vm = require('vm'), out = {}, store = {}, clock = 1e12;
		function open(o) {
			o = o || {};
			var b = { reloads: 0, wait: null, shown: {}, listeners: [] };
			function el(id) { return { set hidden(v) { b.shown[id] = !v; } }; }
			var win = {
				Date: { now: function () { return clock; } },
				Math: Object.assign(Object.create(Math), { floor: Math.floor, max: Math.max, random: function () { return o.random || 0; } }),
				setTimeout: function (f, ms) { b.wait = ms / 1000; b.due = f; },
				location: { pathname: o.path || '/a', search: '', reload: function () { b.reloads++; } },
				document: {
					hidden: !!o.hidden,
					getElementById: el,
					addEventListener: function (n, f) { b.listeners.push(f); },
					removeEventListener: function (n, f) { b.listeners = b.listeners.filter(function (x) { return x !== f; }); }
				}
			};
			Object.defineProperty(win, 'sessionStorage', { get: function () {
				if (o.refused) { throw new Error('refused'); }
				return {
					getItem: function (k) { return k in store ? store[k] : null; },
					setItem: function (k, v) { if (!o.deaf) { store[k] = String(v); } }
				};
			} });
			win.window = win;
			b.win = win;
			vm.runInNewContext(code, win);
			return b;
		}
		function brief(b) { return [b.wait, b.reloads, !!b.shown['pg-retry'], !!b.shown['pg-again']]; }

		var a = open(); a.due(); out.first = brief(a);
		clock += 31000; a = open({ random: 0.999 }); a.due(); out.second = brief(a);
		clock += 41000; out.third = brief(open());
		out.other = brief(open({ path: '/b' }));
		clock += 11 * 60000; out.later = brief(open());
		out.refused = brief(open({ refused: true, path: '/c' }));
		out.deaf = brief(open({ deaf: true, path: '/d' }));

		a = open({ hidden: true, path: '/e' }); a.due(); out.hidden = brief(a);
		a.listeners.slice().forEach(function (f) { f(); }); out.stillHidden = brief(a);
		a.win.document.hidden = false; a.listeners.slice().forEach(function (f) { f(); }); out.seen = brief(a);
		out.left = a.listeners.length;
		console.log(JSON.stringify(out));
JS
	);
	$raw = (string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$got = json_decode($raw, true);
	pg_assert_true(is_array($got), $raw);

	// Seconds to the next try, reloads, the sentence, the link.
	pg_assert_same(array(30, 1, true, false), $got['first']);
	pg_assert_same(array(40, 1, true, false), $got['second'], 'up to ten seconds more');
	pg_assert_same(array(null, 0, false, true), $got['third'], 'then it stops and offers the link');
	pg_assert_same(array(30, 0, true, false), $got['other'], 'each address counts for itself');
	pg_assert_same(array(30, 0, true, false), $got['later'], 'a later outage starts again');
	pg_assert_same(array(null, 0, false, false), $got['refused'], 'without storage it stays as it was');
	pg_assert_same(array(null, 0, false, false), $got['deaf'], 'storage that keeps nothing would never stop');
	pg_assert_same(0, $got['hidden'][1], 'a hidden tab waits');
	pg_assert_same(0, $got['stillHidden'][1]);
	pg_assert_same(1, $got['seen'][1], 'and tries when it is shown');
	pg_assert_same(0, $got['left']);
}
