<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel JavaScript error record (includes/fn/js_errors.php):
 * the folding of a message, the script and screen kept, the first stack
 * frame, the signature, the session cap and the counting store.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report.php');

// Numbers, quoted values and Chrome's "Uncaught " fold away.
function test_js_errors_fold_numbers_quotes_and_uncaught()
{
	pg_assert_same(
		"TypeError: Cannot read properties of undefined (reading '?')",
		pg_js_error_fold_message("Uncaught TypeError: Cannot read properties of undefined (reading 'title')"),
		'quoted property'
	);
	pg_assert_same('Error: Row N of N failed', pg_js_error_fold_message('Error: Row 12 of 340 failed'), 'numbers');
	pg_assert_same('Error: a', pg_js_error_fold_message('Uncaught (in promise) Error: a'), 'promise prefix');
	pg_assert_same('Error: "?" and `?`', pg_js_error_fold_message('Error: "x y" and `z`'), 'double quotes and backticks');
}

// No e-mail address, IP address, URL or server path survives the fold.
function test_js_errors_fold_removes_personal_and_server_data()
{
	$folded = pg_js_error_fold_message('Error: mail ali.veli@example.com from 203.0.113.9 and 2001:db8::1 at https://shop.example.com/a?b=c in /home/site/public_html/pinegrap/x.php and C:\\inetpub\\wwwroot\\a.js');

	pg_assert_false(strpos($folded, 'example.com'), 'no e-mail or host: ' . $folded);
	pg_assert_false(strpos($folded, '203.0'), 'no IPv4');
	pg_assert_false(strpos($folded, 'db8'), 'no IPv6');
	pg_assert_false(strpos($folded, 'home/site'), 'no unix path');
	pg_assert_false(strpos($folded, 'inetpub'), 'no windows path');
	pg_assert_contains('<email>', $folded, 'e-mail placeholder');
	pg_assert_contains('<ip>', $folded, 'ip placeholder');
	pg_assert_contains('<url>', $folded, 'url placeholder');
	pg_assert_contains('<path>', $folded, 'path placeholder');
}

// An e-mail address inside quotes goes as the quote does.
function test_js_errors_fold_quoted_email()
{
	pg_assert_same("Error: Duplicate entry '?' for key N", pg_js_error_fold_message("Error: Duplicate entry 'a@b.c' for key 5"), 'duplicate entry');
}

// One line, valid UTF-8, at most 300 characters; empty stays empty.
function test_js_errors_fold_bounds()
{
	$folded = pg_js_error_fold_message("Error: " . str_repeat('ç', 400) . "\nnext \xC3\x28");

	pg_assert_true(preg_match('//u', $folded) === 1, 'valid UTF-8');
	pg_assert_same(300, preg_match_all('/./us', $folded), 'cut at 300 characters');
	pg_assert_false(strpos($folded, "\n"), 'one line');
	pg_assert_same('', pg_js_error_fold_message(array('x')), 'not a string');
	pg_assert_same('', pg_js_error_fold_message('   '), 'blank');
}

// A script under the software directory is a relative path without its
// query; elsewhere on the site "(site)"; another host its host; an
// extension refused.
function test_js_errors_source()
{
	pg_assert_same('assets/js/backend.min.js', pg_js_error_source('https://shop.example.com/pinegrap/assets/js/backend.min.js?v=123#x', '/pinegrap', 'shop.example.com'), 'bundle');
	pg_assert_same('view_log.php', pg_js_error_source('https://shop.example.com/pinegrap/view_log.php?start_month=1&email=a@b.c', '/pinegrap', 'shop.example.com'), 'inline script of a screen');
	pg_assert_same('(site)', pg_js_error_source('https://shop.example.com/about-us', '/pinegrap', 'shop.example.com'), 'site page');
	pg_assert_same('cdn.jsdelivr.net', pg_js_error_source('https://cdn.jsdelivr.net/npm/x@1/dist/x.js', '/pinegrap', 'shop.example.com'), 'other host');
	pg_assert_same(false, pg_js_error_source('chrome-extension://abcdef/content.js', '/pinegrap', 'shop.example.com'), 'extension');
	pg_assert_same('', pg_js_error_source('', '/pinegrap', 'shop.example.com'), 'none');
	pg_assert_same('(site)', pg_js_error_source('https://shop.example.com/pinegrap/../etc/passwd', '/pinegrap', 'shop.example.com'), 'no climbing');
}

// The first frame as Chrome and as Firefox write it.
function test_js_errors_first_frame()
{
	$chrome = pg_js_error_first_frame("TypeError: x is null\n    at pgListTable.render (https://s.test/pinegrap/assets/js/pg_list_table.min.js:1:2345)\n    at HTMLDocument.<anonymous> (https://s.test/x.js:3:4)");

	pg_assert_same('pgListTable.render', $chrome['function'], 'chrome name');
	pg_assert_same('https://s.test/pinegrap/assets/js/pg_list_table.min.js', $chrome['url'], 'chrome url');
	pg_assert_same(1, $chrome['line'], 'chrome line');
	pg_assert_same(2345, $chrome['column'], 'chrome column');

	$firefox = pg_js_error_first_frame("pgSave@https://s.test/pinegrap/assets/js/backend.min.js:10:20\n@https://s.test/y.js:1:1");

	pg_assert_same('pgSave', $firefox['function'], 'firefox name');
	pg_assert_same(10, $firefox['line'], 'firefox line');

	$anonymous = pg_js_error_first_frame("Error: a\n    at https://s.test/pinegrap/a.js:5:6");

	pg_assert_same('', $anonymous['function'], 'anonymous');
	pg_assert_same(5, $anonymous['line'], 'anonymous line');
	pg_assert_same('', pg_js_error_first_frame(null)['function'], 'no stack');
}

// The screen is the script name only.
function test_js_errors_screen()
{
	pg_assert_same('view_log.php', pg_js_error_screen('/pinegrap/view_log.php'), 'script');
	pg_assert_same('edit_page.php', pg_js_error_screen('/pinegrap/edit_page.php?id=4'), 'query dropped');
	pg_assert_same('', pg_js_error_screen('/pinegrap/'), 'folder');
	pg_assert_same('', pg_js_error_screen('/members/ali.veli@example.com'), 'not a script');
}

// A report becomes a record; a rejection without a file takes its stack's.
function test_js_errors_record()
{
	$record = pg_js_error_record(array(
		'kind'    => 'error',
		'message' => "Uncaught TypeError: Cannot read properties of null (reading 'value')",
		'file'    => 'https://s.test/pinegrap/assets/js/backend.min.js?v=9',
		'line'    => 1,
		'column'  => 5000,
		'stack'   => "TypeError: x\n    at pgSettingsSave (https://s.test/pinegrap/assets/js/backend.min.js:1:5000)",
		'screen'  => '/pinegrap/settings.php',
	), '/pinegrap', 's.test');

	pg_assert_same(array(
		'k'  => 'error',
		'm'  => "TypeError: Cannot read properties of null (reading '?')",
		's'  => 'assets/js/backend.min.js',
		'fn' => 'pgSettingsSave',
		'ln' => '1:5000',
		'sc' => 'settings.php',
	), $record, 'error record');

	$rejection = pg_js_error_record(array(
		'kind'    => 'rejection',
		'message' => 'Error: Request 42 failed',
		'stack'   => "pgLoad@https://s.test/pinegrap/assets/js/workspace.min.js:7:8",
	), '/pinegrap', 's.test');

	pg_assert_same('rejection', $rejection['k'], 'kind');
	pg_assert_same('assets/js/workspace.min.js', $rejection['s'], 'file from the stack');
	pg_assert_same('7:8', $rejection['ln'], 'line from the stack');

	pg_assert_same(false, pg_js_error_record(array('message' => 'Script error.'), '/pinegrap', 's.test'), 'cross-origin script');
	pg_assert_same(false, pg_js_error_record(array('message' => 'x', 'file' => 'moz-extension://a/b.js'), '/pinegrap', 's.test'), 'extension');
	pg_assert_same(false, pg_js_error_record(array('message' => ''), '/pinegrap', 's.test'), 'empty');
	pg_assert_same(false, pg_js_error_record('text', '/pinegrap', 's.test'), 'not an object');
}

// The signature leaves the line out and the kind, message, script and
// function in.
function test_js_errors_signature()
{
	$a = array('k' => 'error', 'm' => 'TypeError: a', 's' => 'x.js', 'fn' => 'f', 'ln' => '1:2', 'sc' => 'a.php');
	$b = array('ln' => '90:1', 'sc' => 'b.php') + $a;

	pg_assert_same(pg_js_error_signature($a), pg_js_error_signature($b), 'line and screen ignored');
	pg_assert_true(pg_js_error_signature($a) !== pg_js_error_signature(array('fn' => 'g') + $a), 'function counts');
	pg_assert_true(pg_js_error_signature($a) !== pg_js_error_signature(array('k' => 'rejection') + $a), 'kind counts');
}

// Ten sends a session, then none.
function test_js_errors_session_cap()
{
	pg_assert_same(10, pg_js_error_session_limit(), 'limit');
	pg_assert_true(pg_js_error_cap_allows(0, 10), 'first');
	pg_assert_true(pg_js_error_cap_allows(9, 10), 'tenth');
	pg_assert_false(pg_js_error_cap_allows(10, 10), 'eleventh');
	pg_assert_false(pg_js_error_cap_allows(-1, 10), 'negative');
	pg_assert_true(pg_js_error_cap_allows(null, 10), 'none yet');
}

// Counting: a repeat adds one and takes the latest line, an old signature
// goes after thirty days, at most 200 are kept, the least seen go first.
function test_js_errors_merge()
{
	$record = array('k' => 'error', 'm' => 'TypeError: a', 's' => 'x.js', 'fn' => 'f', 'ln' => '1:2', 'sc' => 'a.php');
	$store = pg_js_error_merge(null, $record, 1000);
	$store = pg_js_error_merge($store, array('ln' => '3:4') + $record, 2000);
	$entry = $store['entries'][pg_js_error_signature($record)];

	pg_assert_same(2, $entry['n'], 'counted twice');
	pg_assert_same('3:4', $entry['ln'], 'latest line');
	pg_assert_same(1000, $entry['f'], 'first seen');
	pg_assert_same(2000, $entry['l'], 'last seen');

	$later = pg_js_error_merge($store, array('m' => 'Error: b') + $record, 2000 + (31 * 86400));

	pg_assert_same(1, count($later['entries']), 'old signature dropped');

	$many = array('entries' => array());

	for ($i = 0; $i < 205; $i++) {
		$many = pg_js_error_merge($many, array('m' => 'Error: e' . $i) + $record, 5000 + $i);
	}

	$many = pg_js_error_merge($many, array('m' => 'Error: e0') + $record, 6000);

	pg_assert_same(200, count($many['entries']), 'capped');
	pg_assert_true(isset($many['entries'][pg_js_error_signature(array('m' => 'Error: e0') + $record)]), 'most seen kept');
}

// The store and read round trip through a file.
function test_js_errors_store_and_read()
{
	$file = sys_get_temp_dir() . '/pg_js_errors_test_' . getmypid() . '.json';
	@unlink($file);

	$record = array('k' => 'error', 'm' => 'TypeError: a', 's' => 'x.js', 'fn' => 'f', 'ln' => '1:2', 'sc' => 'a.php');

	pg_assert_true(pg_js_error_store($record, $file), 'stored');
	pg_assert_true(pg_js_error_store($record, $file), 'stored again');
	pg_assert_true(pg_js_error_store(array('m' => 'Error: b') + $record, $file), 'another');

	$entries = pg_js_error_read($file);

	pg_assert_same(2, count($entries), 'two signatures');
	pg_assert_same('TypeError: a', $entries[0]['m'], 'most seen first');
	pg_assert_same(2, $entries[0]['n'], 'count');

	@unlink($file);

	pg_assert_same(array(), pg_js_error_read($file), 'no file');
}

// A query string without a scheme or a leading slash goes too.
function test_js_errors_fold_query_strings()
{
	pg_assert_same('Error: GET view_log.php?<query> failed', pg_js_error_fold_message('Error: GET view_log.php?search=john+smith failed'));
	pg_assert_same('Error: Is it ready? Yes', pg_js_error_fold_message('Error: Is it ready? Yes'));
}

// A token of letters and digits and a licence key go; a name stays.
function test_js_errors_fold_tokens_and_licence_keys()
{
	pg_assert_same('Error: Invalid token X given', pg_js_error_fold_message('Error: Invalid token aZ9kQ2mN7pL4xR8tY1uW3vB6 given'));
	pg_assert_same('Error: Invalid token X given', pg_js_error_fold_message('Error: Invalid token 7f3a9b2c1d4e5f60718293a4b5c6d7e8 given'));
	pg_assert_same('Error: Licence <key> refused', pg_js_error_fold_message('Error: Licence abcd-efgh-jkmn-pqrs refused'));
	pg_assert_same('TypeError: pgLicenseKeyMask is not a function', pg_js_error_fold_message('TypeError: pgLicenseKeyMask is not a function'));
}

// A name pair of hexadecimal letters is no IPv6 address.
function test_js_errors_fold_static_call_is_no_ip()
{
	pg_assert_same('TypeError: Feed::add is not a function', pg_js_error_fold_message('TypeError: Feed::add is not a function'));
	pg_assert_same('Error: connect <ip> refused', pg_js_error_fold_message('Error: connect fe80::1 refused'));
	pg_assert_same('Error: connect <ip> refused', pg_js_error_fold_message('Error: connect ::1 refused'));
}

// A token whose letters and digits are joined by underscores or dashes (an
// API key, a JWT's parts, a session id) goes too; a script's name stays.
function test_js_errors_fold_joined_tokens()
{
	pg_assert_same('Error: Invalid key X given', pg_js_error_fold_message('Error: Invalid key sk_live_51H8xQ2LkE9vRt4yZ given'));
	pg_assert_same('Error: session X ended', pg_js_error_fold_message('Error: session abc_DEF123ghi456jkl789mno ended'));
	pg_assert_same('Error: JWT X.X.X failed', pg_js_error_fold_message('Error: JWT eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.dozjgNryP4J3jVmNHl0w5N_XgL0n3I9PlFUP0THsR8U failed'));
	pg_assert_same('Error: record X missing', pg_js_error_fold_message('Error: record 550e8400-e29b-41d4-a716-446655440000 missing'));
	pg_assert_same('ReferenceError: render_widget_v2 is not defined', pg_js_error_fold_message('ReferenceError: render_widget_v2 is not defined'));
	pg_assert_same('TypeError: pg_js_error_fold_message_handler is not a function', pg_js_error_fold_message('TypeError: pg_js_error_fold_message_handler is not a function'));
}

// A name=value pair outside a query string keeps its name, not its value.
function test_js_errors_fold_name_value_pairs()
{
	pg_assert_same('Error: bad token=? &x=?', pg_js_error_fold_message('Error: bad token=abcdefsecret &x=1'));
	pg_assert_same('TypeError: a=>b is not callable', pg_js_error_fold_message('TypeError: a=>b is not callable'));
	pg_assert_same('Error: x == N', pg_js_error_fold_message('Error: x == 5'));
}

// A site served on a port of its own (HTTP_HOST "localhost:8080") keeps
// the script's path: the port is no other origin's host.
function test_js_errors_source_on_a_port()
{
	pg_assert_same('assets/js/backend.min.js', pg_js_error_source('https://localhost:8080/pinegrap/assets/js/backend.min.js', '/pinegrap', 'localhost:8080'));
	pg_assert_same('assets/js/backend.min.js', pg_js_error_source('http://[::1]:8080/pinegrap/assets/js/backend.min.js', '/pinegrap', '[::1]:8080'));
	pg_assert_same('cdn.example.net', pg_js_error_source('https://cdn.example.net:8080/a.js', '/pinegrap', 'localhost:8080'));
}

// A full store still counts a new fault: the signature just seen is never
// the one the cap drops.
function test_js_errors_merge_full_store_keeps_new_signature()
{
	$record = array('k' => 'error', 'm' => 'TypeError: a', 's' => 'x.js', 'fn' => 'f', 'ln' => '1:2', 'sc' => 'a.php');
	$store = array('entries' => array());

	for ($i = 0; $i < 200; $i++) {
		$store = pg_js_error_merge($store, array('m' => 'Error: e' . $i) + $record, 5000 + $i);
		$store = pg_js_error_merge($store, array('m' => 'Error: e' . $i) + $record, 5000 + $i);
	}

	$new = array('m' => 'Error: new') + $record;
	$store = pg_js_error_merge($store, $new, 9000);

	pg_assert_same(200, count($store['entries']), 'still capped');
	pg_assert_true(isset($store['entries'][pg_js_error_signature($new)]), 'the new fault is counted');
}

// A full store of faults each seen twice: two new faults in a row both stay,
// and both reach the Site Log card and the problem report, which show 50.
function test_js_errors_full_store_two_new_faults_are_kept_and_shown()
{
	$record = array('k' => 'error', 'm' => 'TypeError: a', 's' => 'x.js', 'fn' => 'f', 'ln' => '1:2', 'sc' => 'a.php');
	$store = array('entries' => array());

	for ($i = 0; $i < 200; $i++) {
		$store = pg_js_error_merge($store, array('m' => 'Error: e' . $i) + $record, 5000 + $i);
		$store = pg_js_error_merge($store, array('m' => 'Error: e' . $i) + $record, 5000 + $i);
	}

	$first = array('m' => 'Error: new one') + $record;
	$second = array('m' => 'Error: new two') + $record;
	$store = pg_js_error_merge($store, $first, 9000);
	$store = pg_js_error_merge($store, $second, 9001);

	pg_assert_same(200, count($store['entries']), 'still capped');
	pg_assert_true(isset($store['entries'][pg_js_error_signature($first)]), 'the first new fault stays');
	pg_assert_true(isset($store['entries'][pg_js_error_signature($second)]), 'the second new fault stays');

	$entries = array_values($store['entries']);
	usort($entries, 'pg_js_error_compare');

	$card = array_map(function ($entry) {
		return $entry['m'];
	}, array_values(pg_js_error_pick($entries, 50)));

	pg_assert_same(50, count($card), 'the card shows 50');
	pg_assert_true(in_array('Error: new one', $card, true), 'the first new fault is on the card');
	pg_assert_true(in_array('Error: new two', $card, true), 'the second new fault is on the card');
	pg_assert_same('Error: e199', $card[0], 'the most counted, newest among equals, still lead');

	$report = array_map(function ($signature) {
		return $signature['message'];
	}, pg_problem_report_js_signatures($entries, 0, array(), 50)['signatures']);

	pg_assert_same(50, count($report), 'the report keeps 50');
	pg_assert_true(in_array('Error: new one', $report, true), 'the first new fault is in the report');
	pg_assert_true(in_array('Error: new two', $report, true), 'the second new fault is in the report');
}

// The pick: the newest faults (first seen) hold a fifth of the places, the
// most counted the rest, in the card's order; a short list is only sorted.
function test_js_errors_pick()
{
	$entry = function ($message, $count, $first) {
		return array('m' => $message, 'n' => $count, 'f' => $first, 'l' => $first + 10);
	};

	$entries = array(
		$entry('old big', 9, 100),
		$entry('old mid', 5, 200),
		$entry('old small', 3, 300),
		$entry('old least', 2, 400),
		$entry('new', 1, 900),
	);

	pg_assert_same(array('old big', 'old mid', 'old small', 'new'), array_map(function ($kept) {
		return $kept['m'];
	}, array_values(pg_js_error_pick($entries, 4))));
	pg_assert_same(array('old big', 'old mid', 'old small', 'old least', 'new'), array_map(function ($kept) {
		return $kept['m'];
	}, array_values(pg_js_error_pick($entries, 10))));
	pg_assert_same(array(), pg_js_error_pick($entries, 0));
}

// The two sentences a browser says when it puts a resize off to the next
// frame are no fault; an error thrown inside an observer's function is.
function test_js_errors_resize_observer_notice_is_no_record()
{
	$report = function ($message, $more = array()) {
		return pg_js_error_record($more + array(
			'kind'    => 'error',
			'message' => $message,
			'file'    => 'https://s.test/pinegrap/workspace.php?channel=2',
			'line'    => 0,
			'column'  => 0,
			'stack'   => '',
			'screen'  => '/pinegrap/workspace.php',
		), '/pinegrap', 's.test');
	};

	pg_assert_same(false, $report('ResizeObserver loop completed with undelivered notifications.'), 'today\'s sentence');
	pg_assert_same(false, $report('ResizeObserver loop limit exceeded'), 'the older sentence');

	foreach (array(
		"Uncaught TypeError: Failed to execute 'observe' on 'ResizeObserver': parameter 1 is not of type 'Element'.",
		'Uncaught ReferenceError: ResizeObserver is not defined',
		'Uncaught Error: ResizeObserver loop limit exceeded in pgChart',
		'Uncaught Error: ResizeObserver loop limit exceeded',
	) as $message) {
		pg_assert_true(is_array($report($message, array('line' => 5))), 'a fault: ' . $message);
	}
}

// Notices recorded before they were left out are not listed; the rest is.
function test_js_errors_read_leaves_recorded_notices_out()
{
	$file = sys_get_temp_dir() . '/pg_js_errors_notice_test_' . getmypid() . '.json';
	$record = array('k' => 'error', 'm' => 'TypeError: a', 's' => 'workspace.php', 'fn' => '', 'ln' => '0', 'sc' => 'workspace.php');

	pg_js_error_store(array('m' => 'ResizeObserver loop completed with undelivered notifications.') + $record, $file);
	pg_js_error_store(array('m' => 'ResizeObserver loop limit exceeded') + $record, $file);
	pg_js_error_store($record, $file);

	$entries = pg_js_error_read($file);
	@unlink($file);

	pg_assert_same(array('TypeError: a'), array_column($entries, 'm'));
}

// One fault takes three of a session's ten places, not all of them.
function test_js_errors_repeating_fault_leaves_places()
{
	$sent = array();
	$ask = function ($name) use (&$sent) {
		$allowed = pg_js_error_same_allows($sent, 'signature ' . $name);

		if ($allowed) {
			$sent['signature ' . $name] = ($sent['signature ' . $name] ?? 0) + 1;
		}

		return $allowed;
	};

	pg_assert_same(array(true, true, true, false), array($ask('a'), $ask('a'), $ask('a'), $ask('a')), 'the fourth of the same');
	pg_assert_true($ask('b'), 'another fault');
	pg_assert_true(pg_js_error_same_allows(null, 'x'), 'none sent yet');
}

// The collector: what is not recorded is answered before the session's
// places are looked at, so it takes none.
function test_js_errors_collector_counts_only_what_it_records()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/js_error_report.php');
	$record = strpos($source, '$record = pg_js_error_record(');
	$left = strpos($source, 'if ($record === false)');
	$count = strpos($source, "\$_SESSION['software']['js_error_sends'] = ");

	pg_assert_true(($record !== false) && ($left !== false) && ($count !== false), 'the three steps are there');
	pg_assert_true(($record < $left) && ($left < $count), 'recorded or not is known before a place is taken');
}

// The panel's listener itself, run in Node over several page loads of one
// browser session: which reports are posted.
function test_js_errors_listener_sends()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$at = strpos($js, "(function () {\n    var limit = 10, storageKey = 'pg_js_error_sends'");
	pg_assert_true($at !== false, 'the listener is there');
	$end = strpos($js, "\n})();\n", (int) $at);
	$listener = substr($js, (int) $at, (int) $end + 6 - (int) $at);

	$script = 'const source = ' . json_encode($listener) . ';' . <<<'JS'

function session() {
    const kept = {}, posted = [];
    let handlers;
    const storage = { getItem: (k) => (k in kept ? kept[k] : null), setItem: (k, v) => { kept[k] = String(v); } };

    return {
        posted: posted,
        load() {
            handlers = {};
            const window = {
                sessionStorage: storage,
                location: { pathname: '/pinegrap/workspace.php' },
                addEventListener: (name, handler) => { handlers[name] = handler; },
                fetch: (url, options) => { posted.push(JSON.parse(options.body).message); return Promise.resolve(); }
            };
            new Function('window', 'software_backend_user', 'software_token', 'path', 'software_directory', source)(window, true, 't', '/', 'pinegrap');
        },
        error(message, query) {
            handlers.error({ message: message, filename: 'https://s.test/pinegrap/workspace.php' + (query || ''), lineno: 4, colno: 1, error: null });
        }
    };
}

const out = {};
let s = session();

for (let i = 0; i < 12; i++) {
    s.load();
    s.error('ResizeObserver loop completed with undelivered notifications.', '?channel=' + i);
    s.error('ResizeObserver loop limit exceeded', '?channel=' + i);
}
s.error('Uncaught Error: ResizeObserver loop limit exceeded');
out.notices = s.posted;

s = session();
s.load();
for (let i = 1; i <= 11; i++) { s.error('Uncaught Error: fault ' + i); }
out.eleven = s.posted;

s = session();
for (let i = 0; i < 12; i++) { s.load(); s.error('Uncaught Error: again', '?channel=' + i); }
s.error('Uncaught Error: another');
out.again = s.posted;

console.log(JSON.stringify(out));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgjse');
	file_put_contents($file, $script);
	$out = json_decode((string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	pg_assert_true(is_array($out), 'the listener runs');
	pg_assert_same(array('Uncaught Error: ResizeObserver loop limit exceeded'), $out['notices'], 'a notice is neither sent nor counted');
	pg_assert_same(10, count($out['eleven']), 'the eleventh fault is held back');
	pg_assert_same(array('Uncaught Error: again', 'Uncaught Error: again', 'Uncaught Error: again', 'Uncaught Error: another'), $out['again'], 'a repeating fault leaves places');
}
