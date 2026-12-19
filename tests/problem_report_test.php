<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the problem report (includes/fn/problem_report.php): how a
 * message is folded, how a file and a function are named, how log lines
 * become counted signatures, how panel screens and a failed upgrade step are
 * read, and the gate: a log seeded with an e-mail address, an IP address and
 * a full path gives a report that carries none of them, and so does a panel
 * JavaScript error seeded with a URL, a query string and an e-mail address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/js_errors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report.php');

// A log line as pg_error_write() writes it.
function problem_report_test_line($time, array $entry)
{
	return pg_error_format_line($entry + array(
		'level' => 'warning',
		'type' => 'E_WARNING',
		'message' => '',
		'file' => '',
		'line' => 0,
		'request_id' => 'abc123def456',
		'method' => 'POST',
		'url' => '/pinegrap/edit_user.php?id=7&email=ada@example.com',
		'user_id' => 12,
		'ip' => '203.0.113.9',
		'trace' => array(),
	), $time);
}

// The plan's own example, and numbers.
function test_problem_report_fold_quoted_and_numbers()
{
	pg_assert_same("Duplicate entry '?' for key N", pg_problem_report_fold_message("Duplicate entry 'a@b.c' for key 5"));
	pg_assert_same('Allowed memory size of N bytes exhausted (tried to allocate N bytes)', pg_problem_report_fold_message('Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes)'));
	pg_assert_same('Undefined array key "?"', pg_problem_report_fold_message('Undefined array key "first_name"'));
}

// Addresses, URLs and paths go; a file of the software keeps its relative name.
function test_problem_report_fold_addresses_and_paths()
{
	$roots = array('/var/www/site/pinegrap');

	pg_assert_same('Mail to <email> from <ip> failed', pg_problem_report_fold_message('Mail to ada@example.com from 203.0.113.9 failed'));
	pg_assert_same('Connect to <ip> refused', pg_problem_report_fold_message('Connect to 2001:db8::1 refused'));
	pg_assert_same('Fetching <url> timed out', pg_problem_report_fold_message('Fetching https://example.com/page?token=abc timed out'));
	pg_assert_same('include(includes/fn/x.php): Failed to open stream', pg_problem_report_fold_message('include(/var/www/site/pinegrap/includes/fn/x.php): Failed to open stream', $roots));
	pg_assert_same('fopen(<path>): Permission denied', pg_problem_report_fold_message('fopen(/home/ada/tmp/upload.csv): Permission denied', $roots));
	pg_assert_same('fopen(<path>): Permission denied', pg_problem_report_fold_message('fopen(C:\\Users\\Ada\\site\\file.txt): Permission denied', $roots));
}

// What is no data stays readable.
function test_problem_report_fold_keeps_names()
{
	pg_assert_same('Call to undefined function pg_seo_schema_ready()', pg_problem_report_fold_message('Call to undefined function pg_seo_schema_ready()'));
	pg_assert_same('Database::query(): Argument #N must be of type string', pg_problem_report_fold_message('Database::query(): Argument #1 must be of type string'));
	pg_assert_same('Uncaught Error: oops', pg_problem_report_fold_message("Uncaught Error: oops\nStack trace:\n#0 /var/www/x.php(3): f('secret')"));
	pg_assert_same('token X expired', pg_problem_report_fold_message('token 9f86d081884c7d659a2f expired'));
}

// A file under the software directory by its relative name, anything else "<outside>".
function test_problem_report_file_names()
{
	$roots = array('/var/www/site/pinegrap', 'C:\\site\\pinegrap');

	pg_assert_same('includes/fn/seo.php', pg_problem_report_file('/var/www/site/pinegrap/includes/fn/seo.php', $roots));
	pg_assert_same('includes/fn/seo.php', pg_problem_report_file('C:\\site\\pinegrap\\includes\\fn\\seo.php', $roots));
	pg_assert_same('<outside>', pg_problem_report_file('/usr/share/php/Foo.php', $roots));
	pg_assert_same('', pg_problem_report_file('', $roots));
}

// The function around the error line; an exception's first frame.
function test_problem_report_trace_function()
{
	$trace = array(
		'/s/pinegrap/includes/fn/seo.php:40 strpos()',
		'/s/pinegrap/edit_page.php:12 pg_seo_check()',
		'/s/pinegrap/index.php:3 include()',
	);

	pg_assert_same('pg_seo_check', pg_problem_report_trace_function($trace, '/s/pinegrap/includes/fn/seo.php', 40));
	pg_assert_same('Store->load', pg_problem_report_trace_function(array('/s/pinegrap/a.php:9 Store->load()'), '/s/pinegrap/b.php', 70));
	pg_assert_same('', pg_problem_report_trace_function(array(), '/s/x.php', 1));
	pg_assert_same('', pg_problem_report_trace_function(array('/s/a.php:1 evil name()'), '/s/b.php', 2));
}

// Lines become signatures: the same fault on two lines counts once; old lines are out.
function test_problem_report_signatures_count()
{
	$roots = array('/var/www/site/pinegrap');
	$now = mktime(12, 0, 0, 12, 4, 2026);
	$file = '/var/www/site/pinegrap/includes/fn/orders.php';

	$lines = array(
		problem_report_test_line($now - 90000, array('message' => 'Too old', 'file' => $file, 'line' => 1)),
		problem_report_test_line($now - 600, array('message' => "Duplicate entry 'x1' for key 2", 'file' => $file, 'line' => 10)),
		problem_report_test_line($now - 500, array('message' => "Duplicate entry 'y2' for key 2", 'file' => $file, 'line' => 14)),
		problem_report_test_line($now - 400, array('message' => "Duplicate entry 'z3' for key 2", 'file' => $file, 'line' => 10)),
		problem_report_test_line($now - 300, array('level' => 'fatal', 'type' => 'Error', 'message' => 'Call to undefined function f()', 'file' => $file, 'line' => 3)),
		'not a log line',
	);

	$found = pg_problem_report_php_signatures($lines, $now - 86400, $roots);

	pg_assert_same(4, $found['lines']);
	pg_assert_same(2, count($found['signatures']));
	pg_assert_same(0, $found['more']);

	$top = $found['signatures'][0];
	pg_assert_same(3, $top['count']);
	pg_assert_same("Duplicate entry '?' for key N", $top['message']);
	pg_assert_same('includes/fn/orders.php', $top['file']);
	pg_assert_same(array(10, 14), $top['lines']);
	pg_assert_same('Error', $found['signatures'][1]['type']);

	$limited = pg_problem_report_php_signatures($lines, $now - 86400, $roots, 1);
	pg_assert_same(1, count($limited['signatures']));
	pg_assert_same(1, $limited['more']);
}

// Panel screens by script; a label that is no script name is left out.
function test_problem_report_screens()
{
	$screens = pg_problem_report_screens(array(
		array('label' => '/pinegrap/view_orders.php', 'hits' => 10, 'slow_hits' => 2, 'total_ms' => 5000, 'max_ms' => 3000),
		array('label' => '/sub/pinegrap/view_orders.php', 'hits' => 10, 'slow_hits' => 1, 'total_ms' => 3000, 'max_ms' => 1500),
		array('label' => '/pinegrap/edit_page.php', 'hits' => 4, 'slow_hits' => 4, 'total_ms' => 8000, 'max_ms' => 2500),
		array('label' => '/pinegrap/fast.php', 'hits' => 4, 'slow_hits' => 0, 'total_ms' => 40, 'max_ms' => 20),
		array('label' => '/users/ada@example.com', 'hits' => 1, 'slow_hits' => 1, 'total_ms' => 2000, 'max_ms' => 2000),
	));

	pg_assert_same(array(
		array('script' => 'edit_page.php', 'hits' => 4, 'slow' => 4, 'average_ms' => 2000, 'max_ms' => 2500),
		array('script' => 'view_orders.php', 'hits' => 20, 'slow' => 3, 'average_ms' => 400, 'max_ms' => 3000),
	), $screens);
}

// A failed upgrade step: version, MySQL error number, folded message; never the statement.
function test_problem_report_upgrade()
{
	pg_assert_same(array(), pg_problem_report_upgrade(null));
	pg_assert_same(array(), pg_problem_report_upgrade(array('version' => '')));

	$failed = pg_problem_report_upgrade(array(
		'version' => '2026.11.0',
		'message' => "MySQL error 1062: Duplicate entry 'ada@example.com' for key 'email'",
		'statement' => "INSERT INTO user (email) VALUES ('ada@example.com')",
		'time' => 2000000000,
	));

	pg_assert_same('2026.11.0', $failed['version']);
	pg_assert_same(1062, $failed['mysql_error']);
	pg_assert_same("MySQL error N: Duplicate entry '?' for key '?'", $failed['message']);
	pg_assert_false(isset($failed['statement']));
}

// The scrub folds a string that still leaks and leaves the rest alone.
function test_problem_report_scrub()
{
	$roots = array('/var/www/site/pinegrap');
	$report = pg_problem_report_scrub(array(
		'environment' => array('php' => '8.3.6', 'web_server' => 'Apache/2.4.58', 'git_ref' => 'a1b2c3d4e5f6'),
		'odd' => array('note' => 'seen at /var/www/site/pinegrap/data/x by 198.51.100.4'),
	), $roots);

	pg_assert_same('8.3.6', $report['environment']['php']);
	pg_assert_same('Apache/2.4.58', $report['environment']['web_server']);
	pg_assert_same('a1b2c3d4e5f6', $report['environment']['git_ref']);
	pg_assert_same('seen at data/x by <ip>', $report['odd']['note']);
	pg_assert_same(array(), pg_problem_report_leaks(json_encode($report, JSON_UNESCAPED_SLASHES), $roots));
}

// The gate: a log seeded with an e-mail address, an IP address and a full path
// gives a report with none of them, nor the request's address, user or id.
function test_problem_report_seeded_log_is_clean()
{
	$roots = array('/var/www/site/pinegrap', 'C:\\inetpub\\site\\pinegrap');
	$now = mktime(12, 0, 0, 12, 4, 2026);

	$lines = array(
		problem_report_test_line($now - 60, array(
			'message' => 'Mail to ada.lovelace@example.com was refused by 192.0.2.17',
			'file' => '/var/www/site/pinegrap/includes/fn/mail_queue.php',
			'line' => 88,
			'trace' => array('/var/www/site/pinegrap/includes/fn/mail_queue.php:88 fsockopen()', '/var/www/site/pinegrap/job.php:20 pg_mail_queue_run()'),
		)),
		problem_report_test_line($now - 50, array(
			'level' => 'fatal',
			'type' => 'RuntimeException',
			'message' => 'Cannot write /var/www/site/data/exports/ada.lovelace@example.com.csv from 2001:db8:85a3::8a2e:370:7334',
			'file' => '/home/ada/vendor/lib/Writer.php',
			'line' => 5,
		)),
		problem_report_test_line($now - 40, array(
			'message' => 'fopen(C:\\inetpub\\site\\pinegrap\\data\\temp\\x.json): Failed for "Ada Lovelace" <ada@example.com>',
			'file' => 'C:\\inetpub\\site\\pinegrap\\includes\\fn\\core.php',
			'line' => 7,
		)),
	);

	$report = array(
		'php_errors' => pg_problem_report_php_signatures($lines, $now - 86400, $roots),
		'upgrade' => array('failed' => pg_problem_report_upgrade(array('version' => '2026.11.0', 'message' => "MySQL error 1062: Duplicate entry 'ada@example.com' for key 'email'"), $roots)),
	);

	$json = pg_problem_report_json(pg_problem_report_scrub($report, $roots));

	pg_assert_same(array(), pg_problem_report_leaks($json, $roots), 'no leak kind found');

	foreach (array('ada', 'Lovelace', '192.0.2.17', '203.0.113.9', '/var/www', 'inetpub', 'abc123def456', 'edit_user', 'user_id', 'request_id', '"ip"', '"url"') as $needle) {
		pg_assert_false(stripos($json, $needle) !== false, 'the report carries ' . $needle);
	}

	pg_assert_same(3, $report['php_errors']['lines']);
	pg_assert_contains('includes/fn/mail_queue.php', $json);
	pg_assert_contains('pg_mail_queue_run', $json);
	pg_assert_contains('<outside>', $json);
}

// Every source named is a function of the module, so a new one is one line.
function test_problem_report_sources_exist()
{
	foreach (pg_problem_report_sources() as $key => $function) {
		pg_assert_true(function_exists($function), $key . ' => ' . $function);
	}
}

// The card's rows say each section's state; an unreadable section says so.
function test_problem_report_card_rows()
{
	$rows = pg_problem_report_rows(array(
		'environment' => array('version' => '2026.11.0', 'php' => '8.3.6', 'database' => '10.11.6-MariaDB', 'build' => ''),
		'php_errors' => array('lines' => 7, 'signatures' => array(array(), array()), 'more' => 1),
		'slow_screens' => array('unreadable' => true),
		'stopped_jobs' => array('jobs' => array('auto_backup')),
		'upgrade' => array('failed' => array()),
		'alerts' => array('codes' => array('error_spike' => 2, 'disk_low' => 1)),
		'integrity' => array('result' => 'success'),
	));

	$lines = array();

	foreach ($rows as $row) {
		$lines[$row['name']] = $row['line'];
	}

	pg_assert_same('7 errors of 3 kinds', $lines['PHP errors']);
	pg_assert_same('Could not be read', $lines['Slow panel screens']);
	pg_assert_same('Stopped: auto_backup', $lines['Scheduled jobs']);
	pg_assert_same('No step failed', $lines['Database upgrade']);
	pg_assert_same('3 told: error_spike, disk_low', $lines['Operations alerts']);
	pg_assert_same('The files match the release', $lines['File integrity']);
	pg_assert_same('Pinegrap 2026.11.0 · PHP 8.3.6 · 10.11.6-MariaDB', $lines['Environment']);
}

// The card shows the JSON escaped and downloads exactly that JSON.
function test_problem_report_card_html()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

	$report = array('format' => 1, 'php_errors' => array('lines' => 1, 'signatures' => array(array('message' => 'a <b> & "?"')), 'more' => 0));
	$html = pg_problem_report_card_html($report, mktime(9, 5, 0, 12, 4, 2026));

	pg_assert_contains('class="pg-value-row"', $html);
	pg_assert_contains('a &lt;b&gt; &amp;', $html);
	pg_assert_false(strpos($html, 'a <b>') !== false, 'the message is escaped');
	pg_assert_contains('download="problem-report-', $html);
	pg_assert_true(preg_match('/href="data:application\/json;charset=utf-8,([^"]*)"/', $html, $match) === 1, 'a data: link');
	pg_assert_same(pg_problem_report_json($report), rawurldecode(html_entity_decode($match[1], ENT_QUOTES)));
}

// A query string goes whole, after a path or after a bare script name, and the
// scrub catches one another source left in.
function test_problem_report_fold_query_strings()
{
	$roots = array('/var/www/site/pinegrap');

	pg_assert_same('Page not found <path>?<query>', pg_problem_report_fold_message('Page not found /shop/cart.php?email=ada&user=john', $roots));
	pg_assert_same('GET view_log.php?<query> failed', pg_problem_report_fold_message('GET view_log.php?search=john+smith failed', $roots));
	pg_assert_same(array('query'), pg_problem_report_leaks('edit_user.php?user=john', $roots));
	pg_assert_same(array(), pg_problem_report_leaks('Is it ready? Yes', $roots));
}

// A token of letters and digits and a licence key go; a class name stays.
function test_problem_report_fold_tokens_and_licence_keys()
{
	pg_assert_same('Invalid token X given', pg_problem_report_fold_message('Invalid token aZ9kQ2mN7pL4xR8tY1uW3vB6 given'));
	pg_assert_same('Bearer X.X.abc refused', pg_problem_report_fold_message('Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0In0.abc refused'));
	pg_assert_same('Licence <key> refused', pg_problem_report_fold_message('Licence ABCD-EFGH-JKMN-PQRS refused'));
	pg_assert_same('Licence <key> refused', pg_problem_report_fold_message('Licence ABCDEFGHJKMNPQRS refused'));
	pg_assert_same('Class PinegrapVendorApiClient not found', pg_problem_report_fold_message('Class PinegrapVendorApiClient not found'));
}

// A path with a non-ASCII folder name goes whole, not up to its first letter
// outside ASCII; the leak check sees it.
function test_problem_report_fold_non_ascii_path()
{
	pg_assert_same('fopen(<path>): failed', pg_problem_report_fold_message('fopen(/home/kullanıcı/public_html/x.csv): failed'));
	pg_assert_same(array('path'), pg_problem_report_leaks('in /home/çağrı/x.csv'));
}

// The MySQL error number is the one before the colon, never a step file's line
// or a year; a step that failed without MySQL gives 0.
function test_problem_report_upgrade_mysql_error_number()
{
	$failed = pg_problem_report_upgrade(array('version' => '2026.11.0', 'message' => 'Call to undefined function x() (step.php:1234)', 'time' => 1));
	pg_assert_same(0, $failed['mysql_error'], 'a line number is no MySQL error');

	$failed = pg_problem_report_upgrade(array('version' => '2026.11.0', 'message' => 'Table holds rows from 2025, cannot convert', 'time' => 1));
	pg_assert_same(0, $failed['mysql_error'], 'a year is no MySQL error');

	$failed = pg_problem_report_upgrade(array('version' => '2026.11.0', 'message' => "MySQL hatası 1146: Table 'x' doesn't exist", 'time' => 1));
	pg_assert_same(1146, $failed['mysql_error'], 'translated message');
}

// A class and method of hexadecimal letters is no IPv6 address.
function test_problem_report_fold_static_call_is_no_ip()
{
	pg_assert_same('Call to undefined method Feed::add()', pg_problem_report_fold_message('Call to undefined method Feed::add()'));
	pg_assert_same('Connect to <ip> refused', pg_problem_report_fold_message('Connect to fe80::1 refused'));
	pg_assert_same('Connect to <ip> refused', pg_problem_report_fold_message('Connect to ::1 refused'));
}

// An e-mail address with letters outside ASCII, in its name or its domain,
// goes whole; the leak check sees it.
function test_problem_report_fold_non_ascii_email()
{
	pg_assert_same('Mail to <email> failed', pg_problem_report_fold_message('Mail to ayşe.yılmaz@example.com failed'));
	pg_assert_same('Mail to <email> failed', pg_problem_report_fold_message('Mail to ali@çiçek.com failed'));
	pg_assert_same(array('email'), pg_problem_report_leaks('to ali@çiçek.com'));
}

// A colon-separated list of paths (open_basedir, include_path) loses every path, not only the first.
function test_problem_report_fold_path_lists()
{
	$roots = array('/var/www/site/pinegrap');

	pg_assert_same('is_readable(): open_basedir restriction in effect. File(<path>) is not within the allowed path(s): (<path>:<path>:<path>)', pg_problem_report_fold_message('is_readable(): open_basedir restriction in effect. File(/home/ada/x) is not within the allowed path(s): (/var/www/site:/tmp:/home/ada/lib)', $roots));
	pg_assert_same('include_path=.:<path>:<path>', pg_problem_report_fold_message('include_path=.:/usr/share/php:/home/ada/lib', $roots));
	pg_assert_same(array('path'), pg_problem_report_leaks('allowed path(s): (<path>:/home/ada/lib/)', $roots));
}

// The last check finds an IPv6 address in its compressed form too.
function test_problem_report_leaks_compressed_ipv6()
{
	pg_assert_same(array('ip'), pg_problem_report_leaks('connect to fe80::1 failed'));
	pg_assert_same(array('ip'), pg_problem_report_leaks('from 2001:db8::7334'));
	pg_assert_same(array('ip'), pg_problem_report_leaks('server ::1 refused'));
	pg_assert_same(array(), pg_problem_report_leaks('Feed::add() failed'));
	pg_assert_same(array(), pg_problem_report_leaks('2026-12-05T10:00:00Z'));
	pg_assert_same('connect to <ip> failed', pg_problem_report_scrub(array('m' => 'connect to fe80::1 failed'), array())['m']);
}

// An IPv6 address that ends in "::" goes whole, not number by number.
function test_problem_report_fold_ipv6_ending_in_colons()
{
	pg_assert_same('allow <ip> denied', pg_problem_report_fold_message('allow 2a02:4780:12:: denied'));
	pg_assert_same('route <ip>/N', pg_problem_report_fold_message('route 2001:db8::/32'));
	pg_assert_same('Feed:: is abstract', pg_problem_report_fold_message('Feed:: is abstract'));
	pg_assert_same(array('ip'), pg_problem_report_leaks('allow 2a02:4780:12:: denied'));
}

// A step that stopped without a MySQL error (a timeout, a fatal error) is not told as "MySQL error 0".
function test_problem_report_card_upgrade_without_mysql_error()
{
	$failed = pg_problem_report_upgrade(array('version' => '2026.11.0', 'message' => 'The upgrade stopped before it finished.'));
	$lines = array();

	foreach (pg_problem_report_rows(array('upgrade' => array('failed' => $failed))) as $row) {
		$lines[$row['name']] = $row['line'];
	}

	pg_assert_same('2026.11.0 stopped', $lines['Database upgrade']);

	$failed = pg_problem_report_upgrade(array('version' => '2026.11.0', 'message' => 'MySQL error 1062: Duplicate entry'));
	$lines = array();

	foreach (pg_problem_report_rows(array('upgrade' => array('failed' => $failed))) as $row) {
		$lines[$row['name']] = $row['line'];
	}

	pg_assert_same('2026.11.0 stopped with MySQL error 1062', $lines['Database upgrade']);
}

// A counted panel JavaScript error as js_errors.json holds it.
function problem_report_test_js_entry($message, $count, $last, array $extra = array())
{
	return $extra + array(
		'k' => 'error',
		'm' => $message,
		's' => 'assets/js/backend.min.js',
		'fn' => 'pgSave',
		'ln' => '12:5',
		'sc' => 'edit_page.php',
		'n' => $count,
		'f' => $last - 3600,
		'l' => $last,
	);
}

// Panel JavaScript errors: only those seen in the period, the most seen first
// (the newest first among equals), a cap, and the rest counted under "more".
function test_problem_report_js_signatures_order_cap_more()
{
	$roots = array('/var/www/site/pinegrap');
	$now = mktime(12, 0, 0, 12, 4, 2026);
	$since = $now - 86400;

	$entries = array(
		problem_report_test_js_entry('a is not defined', 2, $now - 60),
		problem_report_test_js_entry('b is not defined', 9, $now - 600),
		problem_report_test_js_entry('c is not defined', 2, $now - 30),
		problem_report_test_js_entry('d is not defined', 40, $now - (2 * 86400)),
		problem_report_test_js_entry('e is not defined', 1, $now - 120),
	);

	$section = pg_problem_report_js_signatures($entries, $since, $roots, 3);

	pg_assert_same(14, $section['reports'], 'the old signature is not counted');
	pg_assert_same(array('b is not defined', 'c is not defined', 'a is not defined'), array_map(function ($signature) {
		return $signature['message'];
	}, $section['signatures']));
	pg_assert_same(1, $section['more']);

	$top = $section['signatures'][0];

	pg_assert_same(12, strlen($top['id']));
	pg_assert_same('error', $top['kind']);
	pg_assert_same('assets/js/backend.min.js', $top['script']);
	pg_assert_same('pgSave', $top['function']);
	pg_assert_same('12:5', $top['line']);
	pg_assert_same('edit_page.php', $top['screen']);
	pg_assert_same(9, $top['count']);
	pg_assert_same(gmdate('Y-m-d\TH:i:s\Z', $now - 600), $top['last']);

	$all = pg_problem_report_js_signatures($entries, $since, $roots);

	pg_assert_same(4, count($all['signatures']));
	pg_assert_same(0, $all['more']);
	pg_assert_same(array('reports' => 0, 'signatures' => array(), 'more' => 0), pg_problem_report_js_signatures(array(), $since, $roots));
}

// The gate for JavaScript errors: a message, script and screen holding a URL,
// a query string and an e-mail address give a report that carries none.
function test_problem_report_seeded_js_error_is_clean()
{
	$roots = array('/var/www/site/pinegrap');
	$now = mktime(12, 0, 0, 12, 4, 2026);

	$entries = array(
		problem_report_test_js_entry('Failed to fetch https://shop.example.com/api/cart?token=s3cr3t&email=ada@example.com for ada.lovelace@example.com', 3, $now - 60, array(
			's' => 'https://cdn.example.com/lib.js?user=ada@example.com',
			'fn' => 'ada@example.com',
			'sc' => '/pinegrap/edit_user.php?id=7&email=ada@example.com',
			'ln' => '1:2 ada@example.com',
		)),
		problem_report_test_js_entry('Cannot read /var/www/site/pinegrap/data/x.json from 192.0.2.17', 1, $now - 50, array(
			's' => 'mailto:ada@example.com',
			'sc' => 'https://shop.example.com/?q=ada',
		)),
	);

	$report = array('js_errors' => pg_problem_report_js_signatures($entries, $now - 86400, $roots));
	$json = pg_problem_report_json(pg_problem_report_scrub($report, $roots));

	pg_assert_same(array(), pg_problem_report_leaks($json, $roots), 'no leak kind found');

	foreach (array('ada', 'Lovelace', 'example.com', 'token', 's3cr3t', 'https:', '192.0.2.17', '/var/www', '?q=', 'email=', 'id=7') as $needle) {
		pg_assert_false(stripos($json, $needle) !== false, 'the report carries ' . $needle);
	}

	pg_assert_same(4, $report['js_errors']['reports']);
	pg_assert_same(2, count($report['js_errors']['signatures']));
	pg_assert_same('edit_user.php', $report['js_errors']['signatures'][0]['screen'], 'the screen keeps its script name only');
	pg_assert_same('', $report['js_errors']['signatures'][0]['function']);
	pg_assert_same('', $report['js_errors']['signatures'][0]['line']);
}

// The card has a row for panel JavaScript errors.
function test_problem_report_card_js_row()
{
	$find = function (array $report) {
		foreach (pg_problem_report_rows($report) as $row) {
			if ($row['name'] === 'Panel JavaScript errors') {
				return $row['line'];
			}
		}

		return null;
	};

	pg_assert_same('No panel JavaScript error recorded', $find(array('js_errors' => array('reports' => 0, 'signatures' => array(), 'more' => 0))));
	pg_assert_same('5 errors of 3 kinds', $find(array('js_errors' => array('reports' => 5, 'signatures' => array(array(), array()), 'more' => 1))));
	pg_assert_same('Could not be read', $find(array('js_errors' => array('unreadable' => true))));
}

// A host name goes as <host> in every report, whatever the report names the
// site by, so the same fault on two sites gives one signature.
function test_problem_report_fold_host_names()
{
	pg_assert_same('php_network_getaddresses: getaddrinfo for <host> failed: Name or service not known', pg_problem_report_fold_message('php_network_getaddresses: getaddrinfo for db.mysite.com failed: Name or service not known'));
	pg_assert_same('cURL error N: Could not resolve host: <host>', pg_problem_report_fold_message('cURL error 6: Could not resolve host: shop.mysite.com'));
	pg_assert_same('cURL error N: Could not resolve host: <host>', pg_problem_report_fold_message('cURL error 6: Could not resolve host: mysite.com'));
	pg_assert_same('stream_socket_client(): Unable to connect to <host>:N (Connection timed out)', pg_problem_report_fold_message('stream_socket_client(): Unable to connect to mail.mysite.com.tr:587 (Connection timed out)'));
	pg_assert_same('SSL: no alternative certificate subject name matches target host name <host>', pg_problem_report_fold_message('SSL: no alternative certificate subject name matches target host name www.My-Site.co.uk'));
	pg_assert_same('getaddrinfo for <host> failed', pg_problem_report_fold_message('getaddrinfo for çiçek.com.tr failed'));
	pg_assert_same('getaddrinfo for <host> failed', pg_problem_report_fold_message('getaddrinfo for mysite.co.id failed'));
	pg_assert_same('getaddrinfo for <host> failed', pg_problem_report_fold_message('getaddrinfo for db1.mysite.online failed'));
	pg_assert_same('Lookup of <host>. failed', pg_problem_report_fold_message('Lookup of mysite.com. failed'));
	pg_assert_same('Mail to <email> via <host> failed', pg_problem_report_fold_message('Mail to ada@mysite.com via smtp.mysite.com failed'));
	pg_assert_same('Fetching <url> timed out', pg_problem_report_fold_message('Fetching https://shop.mysite.com/feed timed out'));
}

// File names, PHP and JavaScript names, versions, decimals and IP addresses
// are no host names.
function test_problem_report_fold_keeps_names_that_are_no_host()
{
	$roots = array('/var/www/site/pinegrap');

	foreach (array(
		'include(includes/fn/feed.class.php): Failed to open stream',
		'Call to undefined method Feed::add()',
		'Class "App\\Models\\Feed" not found',
		'Class App\\Models\\Feed not found',
		'Failed loading assets/js/jquery.min.js and assets/css/backend.min.css',
		'Unable to load dynamic library redis.so',
		'Cannot read README.md, data.json, page.html, style.css, x.tpl, x.inc, x.ini, x.xml, x.txt, x.log, x.csv, x.sql, x.zip, x.svg, x.png',
		'TypeError: this.form.submit is not a function',
		'TypeError: e.target.id is undefined',
		'TypeError: arr.at is not a function',
		'TypeError: window.ga is not a function',
		'TypeError: jQuery.fn.init is not a function',
		'TypeError: console.log is not a function',
		'PHP Startup: Unable to load module',
		'include(includes/mysite.com.php): Failed to open stream',
	) as $message) {
		pg_assert_same($message === 'Class "App\\Models\\Feed" not found' ? 'Class "?" not found' : $message, pg_problem_report_fold_message($message, $roots), $message);
	}

	pg_assert_same('PHP N is older than N', pg_problem_report_fold_message('PHP 8.3.6 is older than 8.4'));
	pg_assert_same('Price N is not N', pg_problem_report_fold_message('Price 12.50 is not 12,5'));
	pg_assert_same('Connect to <ip> refused', pg_problem_report_fold_message('Connect to 192.0.2.17 refused'));
	pg_assert_same('Server N-MariaDB-N+deb12u1', pg_problem_report_fold_message('Server 10.11.6-MariaDB-0+deb12u1'));
}

// The last check counts a host name as a leak and folds it; a version, a
// file or a name stays.
function test_problem_report_leaks_host_names()
{
	pg_assert_same(array('host'), pg_problem_report_leaks('getaddrinfo for db.mysite.com failed'));
	pg_assert_same(array('host'), pg_problem_report_leaks('resolve mysite.com.tr'));
	pg_assert_same(array('host'), pg_problem_report_leaks('cdn.mysite.com'));

	foreach (array('includes/fn/x.php', 'assets/js/backend.min.js', '8.3.6', '2026.11.0', 'Feed::add() failed', 'Apache/2.4.58', '10.11.6-MariaDB-0+deb12u1', '8.0.36-0ubuntu0.22.04.1', 'this.form.submit is not a function', 'edit_page.php') as $text) {
		pg_assert_same(array(), pg_problem_report_leaks($text), $text);
	}

	pg_assert_same('resolve <host> failed', pg_problem_report_scrub(array('m' => 'resolve shop.mysite.com failed'), array())['m']);
}

// The same fault on two sites gives one PHP signature, and one JavaScript
// signature when the script came from another host.
function test_problem_report_host_names_collapse_signatures()
{
	$roots = array('/var/www/site/pinegrap');
	$now = mktime(12, 0, 0, 12, 4, 2026);
	$lines = array();

	foreach (array('db.mysite.com', 'db.othersite.net') as $i => $host) {
		$lines[] = problem_report_test_line($now - 60 + $i, array(
			'message' => 'mysqli::real_connect(): php_network_getaddresses: getaddrinfo for ' . $host . ' failed',
			'file' => '/var/www/site/pinegrap/includes/fn/db.php',
			'line' => 12,
		));
	}

	$section = pg_problem_report_php_signatures($lines, $now - 86400, $roots);

	pg_assert_same(1, count($section['signatures']), 'one signature');
	pg_assert_same(2, $section['signatures'][0]['count']);
	pg_assert_same('mysqli::real_connect(): php_network_getaddresses: getaddrinfo for <host> failed', $section['signatures'][0]['message']);

	$js = pg_problem_report_js_signatures(array(
		problem_report_test_js_entry('Script error.', 1, $now - 60, array('s' => 'cdn.mysite.com')),
		problem_report_test_js_entry('Script error.', 1, $now - 50, array('s' => 'static.othersite.net')),
	), $now - 86400, $roots);

	pg_assert_same('<host>', $js['signatures'][0]['script']);
	pg_assert_same($js['signatures'][0]['id'], $js['signatures'][1]['id'], 'the same id');
}

// The site's own names, from its addresses: lower case, no scheme, port or
// path, the www. and bare forms of each, longest first; an IP address or a
// name without a dot is no own name.
function test_problem_report_own_hosts()
{
	pg_assert_same(
		array('www.shop.example.xyz123', 'www.panel.example.lan2', 'shop.example.xyz123', 'panel.example.lan2'),
		pg_problem_report_own_hosts(array('https://Shop.Example.XYZ123/', 'shop.example.xyz123:8443', 'www.panel.example.lan2.', 'localhost', '127.0.0.1', '[2001:db8::1]', '', 'db'))
	);
	pg_assert_same(array(), pg_problem_report_own_hosts(array()));
}

// A site's own name goes as <host> whatever its top-level domain, a name under
// it too; the same name on another site's report stays to the list rule.
function test_problem_report_fold_own_host_names()
{
	$hosts = pg_problem_report_own_hosts(array('shop.example.xyz123'));

	pg_assert_same('getaddrinfo for <host> failed', pg_problem_report_fold_message('getaddrinfo for shop.example.xyz123 failed', array(), $hosts));
	pg_assert_same('getaddrinfo for <host> failed', pg_problem_report_fold_message('getaddrinfo for WWW.shop.example.xyz123 failed', array(), $hosts));
	pg_assert_same('getaddrinfo for <host>:N failed', pg_problem_report_fold_message('getaddrinfo for cdn.shop.example.xyz123:443 failed', array(), $hosts));
	pg_assert_same('getaddrinfo for shop.example.xyz123 failed', pg_problem_report_fold_message('getaddrinfo for shop.example.xyz123 failed'));
	pg_assert_same('getaddrinfo for myshop.example.xyz123 failed', pg_problem_report_fold_message('getaddrinfo for myshop.example.xyz123 failed', array(), $hosts));
	pg_assert_same('getaddrinfo for example.xyz123 failed', pg_problem_report_fold_message('getaddrinfo for example.xyz123 failed', array(), $hosts));
	pg_assert_same('include(includes/shop.example.xyz123.php): failed', pg_problem_report_fold_message('include(includes/shop.example.xyz123.php): failed', array(), $hosts));

	pg_assert_same(array('host'), pg_problem_report_leaks('resolve shop.example.xyz123', array(), $hosts));
	pg_assert_same(array(), pg_problem_report_leaks('resolve shop.example.xyz123'));
	pg_assert_same('resolve <host>', pg_problem_report_scrub(array('m' => 'resolve shop.example.xyz123'), array(), $hosts)['m']);

	$now = mktime(12, 0, 0, 12, 4, 2026);
	$section = pg_problem_report_php_signatures(array(problem_report_test_line($now - 60, array('message' => 'Could not resolve host: shop.example.xyz123'))), $now - 86400, array(), 50, $hosts);

	pg_assert_same('Could not resolve host: <host>', $section['signatures'][0]['message']);
	pg_assert_same('Could not resolve <host>', pg_problem_report_upgrade(array('version' => '2026.11.0', 'message' => 'Could not resolve shop.example.xyz123'), array(), $hosts)['message']);

	$js = pg_problem_report_js_signatures(array(problem_report_test_js_entry('Failed for shop.example.xyz123', 1, $now - 60, array('s' => 'cdn.shop.example.xyz123'))), $now - 86400, array(), 50, $hosts);

	pg_assert_same('Failed for <host>', $js['signatures'][0]['message']);
	pg_assert_same('<host>', $js['signatures'][0]['script']);
}

// A token joined to its prefix by "_" (tok_…, acct_live_…) is folded like a
// bare token, and so is a long hex run after "_".
function test_problem_report_fold_tokens_after_underscore()
{
	pg_assert_same('Auth failed with tok_X', pg_problem_report_fold_message('Auth failed with tok_Q6C7e42F292c6912E7710c838347Ae178B4a'));
	pg_assert_same('Key acct_live_X rejected', pg_problem_report_fold_message('Key acct_live_9QxyzABCDEF0123456789abcd rejected'));
	pg_assert_same('Session sess_X expired', pg_problem_report_fold_message('Session sess_5f4dcc3b5aa765d61d8327deb882cf99 expired'));
	pg_assert_same('Call to undefined function pg_seo_schema_ready()', pg_problem_report_fold_message('Call to undefined function pg_seo_schema_ready()'));
	pg_assert_same('base64_decode(): failed', pg_problem_report_fold_message('base64_decode(): failed'));
}

// A number after "_" (a temporary file, a cache key) is folded, so the same
// fault on two files gives one signature.
function test_problem_report_fold_numbers_after_underscore()
{
	pg_assert_same('Cannot open data/temp/upload_N.tmp', pg_problem_report_fold_message('Cannot open data/temp/upload_1712345678.tmp'));
	pg_assert_same(
		pg_problem_report_fold_message('Cache key cache_17234 missing'),
		pg_problem_report_fold_message('Cache key cache_98 missing')
	);
	pg_assert_same('utf8mb4_general_ci and sha1() stay', pg_problem_report_fold_message('utf8mb4_general_ci and sha1() stay'));
}

// A path whose folder name holds a space (a person's name on Windows and
// macOS) goes whole, never leaving the name's second word behind.
function test_problem_report_fold_paths_with_spaces()
{
	pg_assert_same('fopen(<path>): failed', pg_problem_report_fold_message('fopen(C:\\Users\\Ada Lovelace\\site\\x.php): failed'));
	pg_assert_same('fopen(<path>): failed', pg_problem_report_fold_message('fopen(/Users/Ada Lovelace/Sites/x.php): failed'));
	pg_assert_same('Run <path> failed', pg_problem_report_fold_message('Run C:\\Program Files\\PHP\\php.exe failed'));
	pg_assert_same('file <path> not found in the list', pg_problem_report_fold_message('file /tmp/x.txt not found in the list'));
	pg_assert_same(array('path'), pg_problem_report_leaks('in /Users/Ada Lovelace/x.php'));
}

// More slow screens than the card's twenty: the count says all of them and
// "more" counts those left out.
function test_problem_report_slow_screens_more()
{
	$rows = array();

	for ($i = 1; $i <= 23; $i++) {
		$rows[] = array('label' => '/pinegrap/screen_' . $i . '.php', 'hits' => 2, 'slow_hits' => $i, 'total_ms' => 4000, 'max_ms' => 3000);
	}

	$section = pg_problem_report_slow_screens($rows);

	pg_assert_same(20, count($section['screens']));
	pg_assert_same(3, $section['more']);
	pg_assert_same('screen_23.php', $section['screens'][0]['script']);

	$lines = array();

	foreach (pg_problem_report_rows(array('slow_screens' => $section)) as $row) {
		$lines[$row['name']] = $row['line'];
	}

	pg_assert_same('23 screens; the most often slow: screen_23.php', $lines['Slow panel screens']);
}
