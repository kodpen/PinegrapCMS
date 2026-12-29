<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the problem report's send (includes/fn/problem_report_send.php):
 * the headers of an anonymous and of a "with domain" send, the 256 KB cap,
 * what each answer of the Kodpen API does to the state file, the installation
 * id, and that Off, hosted and demo mode send nothing. The API is never
 * called: a stand-in transport answers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_settings_open.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php');

// A state file of its own for each test.
function problem_report_send_test_path()
{
	$path = sys_get_temp_dir() . '/pg_problem_report_test_' . bin2hex(random_bytes(6)) . '.json';
	register_shutdown_function(function () use ($path) {
		@unlink($path);
	});

	return $path;
}

// A transport that records each call and answers with $answer.
function problem_report_send_test_transport(array $answer, array &$calls)
{
	return function ($method, $url, $options) use ($answer, &$calls) {
		$calls[] = array('method' => $method, 'url' => $url, 'options' => $options);

		return $answer + array('ok' => false, 'status' => 0, 'body' => '', 'headers' => '');
	};
}

// The header names of a request, lower case.
function problem_report_send_test_header_names(array $options)
{
	$names = array();

	foreach ($options['headers'] as $line) {
		$names[] = strtolower(trim(substr($line, 0, strpos($line, ':'))));
	}

	return $names;
}

function problem_report_send_test_report()
{
	return array('format' => 1, 'php_errors' => array('lines' => 1, 'signatures' => array(array('id' => 'abc', 'count' => 1)), 'more' => 0));
}

// The gate: an anonymous send carries the installation id and nothing that
// names the site, the machine, an account or a session.
function test_problem_report_send_anonymous_headers()
{
	$calls = array();
	$sent = pg_problem_report_send(true, array(
		'now' => 1765000000, 'mode' => 1, 'allowed' => true, 'path' => problem_report_send_test_path(),
		'report' => problem_report_send_test_report(), 'site' => 'shop.example.com',
		'transport' => problem_report_send_test_transport(array('status' => 202), $calls),
	));

	pg_assert_same('sent', $sent['result']);
	pg_assert_same(1, count($calls), 'one call');
	pg_assert_same('POST', $calls[0]['method']);
	pg_assert_same('/reports', substr($calls[0]['url'], -8));

	$options = $calls[0]['options'];
	$names = problem_report_send_test_header_names($options);

	pg_assert_same(array('accept', 'content-type', 'x-pinegrap-install'), $names);
	pg_assert_true(in_array('X-Pinegrap-Install: ' . $sent['state']['install_id'], $options['headers'], true), 'the id goes out');
	pg_assert_same(1, preg_match('/\A[0-9a-f]{32}\z/', $sent['state']['install_id']));

	foreach (array('x-pinegrap-site', 'x-pinegrap-env', 'authorization', 'cookie') as $name) {
		pg_assert_false(in_array($name, $names, true), $name);
	}

	pg_assert_false(strpos(implode("\n", $options['headers']), 'shop.example.com') !== false, 'the hostname is nowhere');
	pg_assert_false(strpos($options['body'], 'shop.example.com') !== false, 'nor in the body');

	// What cURL is given: no cookie option, the plain User-Agent.
	$curl = pg_curl_run_options('POST', $calls[0]['url'], $options, array('user_agent' => 'Pinegrap 2026.11.0 (shop.example.com)', 'proxy' => '', 'resolve' => ''));

	foreach (array_keys($curl) as $option) {
		pg_assert_false(stripos($option, 'COOKIE') !== false, $option);
	}

	pg_assert_same(0, preg_match('/shop\.example\.com/', $curl['CURLOPT_USERAGENT']), 'no hostname in the User-Agent');
	pg_assert_same(1, preg_match('#\APinegrap(/[0-9.]+)?\z#', $curl['CURLOPT_USERAGENT']));
	pg_assert_false(isset($curl['CURLOPT_FOLLOWLOCATION']) && $curl['CURLOPT_FOLLOWLOCATION'], 'no redirect');
}

// "With domain" adds the site header and nothing else.
function test_problem_report_send_with_domain_headers()
{
	$options = pg_problem_report_request_options(2, str_repeat('a', 32), '{}', 'shop.example.com', '2026.11.0');

	pg_assert_same(array('accept', 'content-type', 'x-pinegrap-install', 'x-pinegrap-site'), problem_report_send_test_header_names($options));
	pg_assert_true(in_array('X-Pinegrap-Site: shop.example.com', $options['headers'], true));
	pg_assert_same('Pinegrap/2026.11.0', $options['user_agent']);

	// Anonymous with the same input: no site header.
	$anonymous = pg_problem_report_request_options(1, str_repeat('a', 32), '{}', 'shop.example.com', '2026.11.0');
	pg_assert_same(array('accept', 'content-type', 'x-pinegrap-install'), problem_report_send_test_header_names($anonymous));
}

// Over the cap: the longest list loses its least seen signatures, its more
// counts them, and nothing is cut in the middle.
function test_problem_report_send_fit_to_cap()
{
	$long = array();
	$short = array();

	for ($i = 0; $i < 40; $i++) {
		$long[] = array('id' => 'p' . $i, 'message' => str_repeat('x', 200), 'count' => 100 - $i);
	}

	for ($i = 0; $i < 5; $i++) {
		$short[] = array('id' => 'j' . $i, 'message' => str_repeat('y', 200), 'count' => 1);
	}

	$report = array('format' => 1, 'php_errors' => array('lines' => 999, 'signatures' => $long, 'more' => 2), 'js_errors' => array('reports' => 5, 'signatures' => $short, 'more' => 0));
	$max = 6000;
	$fit = pg_problem_report_fit($report, $max);

	pg_assert_true(strlen(pg_problem_report_body($fit)) <= $max, 'fits');
	pg_assert_true(strlen(pg_problem_report_body($fit)) > $max - 300, 'no more dropped than needed');

	$kept = count($fit['php_errors']['signatures']);
	pg_assert_same(2 + (40 - $kept), $fit['php_errors']['more'], 'more counts the dropped');
	pg_assert_same('p0', $fit['php_errors']['signatures'][0]['id'], 'the most seen stays');
	pg_assert_same('p' . ($kept - 1), $fit['php_errors']['signatures'][$kept - 1]['id'], 'the least seen went');
	pg_assert_same(str_repeat('x', 200), $fit['php_errors']['signatures'][0]['message'], 'never cut in the middle');
	pg_assert_same(999, $fit['php_errors']['lines']);

	// A report under the cap goes as it is; the default cap is 256 KB.
	pg_assert_same($report, pg_problem_report_fit($report));
	pg_assert_same(262144, PG_PROBLEM_REPORT_MAX_BYTES);

	// Lists that run level: each step takes from the one that is longest then.
	$even = array('format' => 1, 'a' => array('signatures' => array_slice($long, 0, 10), 'more' => 0), 'b' => array('signatures' => array_slice($long, 0, 10), 'more' => 0));
	$fit = pg_problem_report_fit($even, strlen(pg_problem_report_body($even)) - 1000);
	pg_assert_true(abs(count($fit['a']['signatures']) - count($fit['b']['signatures'])) <= 1, 'both lists shrink');

	// Nothing left to drop and still too large.
	pg_assert_same(null, pg_problem_report_fit(array('format' => 1, 'environment' => array('x' => str_repeat('z', 500))), 100));
}

// 202: sent; Last sent written; the next pass a day later.
function test_problem_report_send_answer_accepted()
{
	$state = pg_problem_report_after_answer(pg_problem_report_state_normalize(array('install_id' => str_repeat('b', 32), 'id_mode' => 1)), array('status' => 202), 1000);

	pg_assert_same('sent', $state['last_result']);
	pg_assert_same(1000, $state['last_sent']);
	pg_assert_same(202, $state['last_status']);
	pg_assert_same(1000 + 86400, $state['next_try']);
	pg_assert_same(0, $state['hold_until']);
}

// 400, 413, 422: refused; Last sent kept; the report is not tried again.
function test_problem_report_send_answer_refused()
{
	foreach (array(400, 413, 422) as $status) {
		$state = pg_problem_report_after_answer(pg_problem_report_state_normalize(array('last_sent' => 500)), array('status' => $status), 1000);

		pg_assert_same('refused', $state['last_result'], (string) $status);
		pg_assert_same(500, $state['last_sent'], (string) $status);
		pg_assert_same($status, $state['last_status']);
		pg_assert_same(1000 + 86400, $state['next_try'], 'the next day brings a new report');
		pg_assert_same(0, $state['hold_until']);
	}
}

// 429: the wait of Retry-After, in seconds or as a date; a day without one.
function test_problem_report_send_answer_retry_after()
{
	$state = pg_problem_report_after_answer(pg_problem_report_state_normalize(array()), array('status' => 429, 'headers' => "HTTP/1.1 429 Too Many Requests\r\nRetry-After: 7200\r\n\r\n"), 1000);
	pg_assert_same('waiting', $state['last_result']);
	pg_assert_same(1000 + 7200, $state['hold_until']);
	pg_assert_same(1000 + 86400, $state['next_try'], 'never earlier than the daily pass');

	$state = pg_problem_report_after_answer(pg_problem_report_state_normalize(array()), array('status' => 429, 'headers' => "retry-after: 200000\r\n"), 1000);
	pg_assert_same(1000 + 200000, $state['hold_until']);
	pg_assert_same(1000 + 200000, $state['next_try'], 'a longer wait moves the daily pass');

	$now = 1765000000;
	$state = pg_problem_report_after_answer(pg_problem_report_state_normalize(array()), array('status' => 429, 'headers' => 'Retry-After: ' . gmdate('D, d M Y H:i:s', $now + 3600) . " GMT\r\n"), $now);
	pg_assert_same($now + 3600, $state['hold_until'], 'an HTTP date');

	$state = pg_problem_report_after_answer(pg_problem_report_state_normalize(array()), array('status' => 429, 'headers' => "Content-Type: application/problem+json\r\n"), 1000);
	pg_assert_same(1000 + 86400, $state['hold_until'], 'a day when absent');

	pg_assert_same(30 * 86400, pg_problem_report_retry_after('Retry-After: 99999999', 0), 'thirty days at most');
	pg_assert_same(86400, pg_problem_report_retry_after('Retry-After: soon', 0), 'unreadable');
}

// 403, 5xx, any other status, no answer: failed, tried on the next day's pass.
function test_problem_report_send_answer_failed()
{
	foreach (array(403, 500, 503, 302, 0) as $status) {
		$state = pg_problem_report_after_answer(pg_problem_report_state_normalize(array('last_sent' => 500)), array('status' => $status), 1000);

		pg_assert_same('failed', $state['last_result'], (string) $status);
		pg_assert_same(500, $state['last_sent']);
		pg_assert_same(1000 + 86400, $state['next_try']);
		pg_assert_same(0, $state['hold_until']);
	}

	$state = pg_problem_report_after_answer(pg_problem_report_state_normalize(array()), array(), 1000);
	pg_assert_same('failed', $state['last_result'], 'no answer at all');
}

// Through the state file: a 429 holds Send now as well as the daily pass;
// a refused and a failed send leave Send now free.
function test_problem_report_send_state_file_through_answers()
{
	$path = problem_report_send_test_path();
	$calls = array();
	$base = array('mode' => 2, 'allowed' => true, 'path' => $path, 'report' => problem_report_send_test_report(), 'site' => 'shop.example.com');

	$sent = pg_problem_report_send(true, $base + array('now' => 1000, 'transport' => problem_report_send_test_transport(array('status' => 429, 'headers' => "Retry-After: 600\r\n"), $calls)));
	pg_assert_same('waiting', $sent['result']);

	$read = pg_problem_report_state_read($path);
	pg_assert_same(1600, $read['hold_until'], 'written to the file');
	pg_assert_same(2, $read['id_mode']);

	$again = pg_problem_report_send(false, $base + array('now' => 1300, 'transport' => problem_report_send_test_transport(array('status' => 202), $calls)));
	pg_assert_same('hold', $again['result'], 'Send now waits too');
	pg_assert_same(1, count($calls), 'nothing went out');

	$daily = pg_problem_report_send(true, $base + array('now' => 1700, 'transport' => problem_report_send_test_transport(array('status' => 202), $calls)));
	pg_assert_same('not_due', $daily['result'], 'the daily pass keeps its day');

	$now = pg_problem_report_send(false, $base + array('now' => 1700, 'transport' => problem_report_send_test_transport(array('status' => 503), $calls)));
	pg_assert_same('failed', $now['result'], 'Send now after the wait');
	pg_assert_same(2, count($calls));

	$read = pg_problem_report_state_read($path);
	pg_assert_same('failed', $read['last_result']);
	pg_assert_same(503, $read['last_status']);
	pg_assert_same(1700 + 86400, $read['next_try']);

	$ok = pg_problem_report_send(true, $base + array('now' => 1700 + 86400, 'transport' => problem_report_send_test_transport(array('status' => 202), $calls)));
	pg_assert_same('sent', $ok['result'], 'the next day\'s pass');
	pg_assert_same(1700 + 86400, pg_problem_report_state_read($path)['last_sent']);
}

// A state file that cannot be written holds no next try, so nothing goes out:
// the daily pass of every tick and each Send now would otherwise send again,
// each time under a new id.
function test_problem_report_send_unwritable_state_sends_nothing()
{
	$path = sys_get_temp_dir() . '/pg_problem_report_missing_' . bin2hex(random_bytes(6)) . '/problem_report.json';
	$calls = array();
	$base = array('mode' => 1, 'allowed' => true, 'path' => $path, 'report' => problem_report_send_test_report(),
		'transport' => problem_report_send_test_transport(array('status' => 202), $calls));

	$daily = pg_problem_report_send(true, $base + array('now' => 1000));
	pg_assert_same('no_state', $daily['result'], 'the daily pass');
	pg_assert_same('no_state', pg_problem_report_send(true, $base + array('now' => 1060))['result'], 'the next tick');
	pg_assert_same('no_state', pg_problem_report_send(false, $base + array('now' => 1120))['result'], 'Send now');
	pg_assert_same(0, count($calls), 'no call');

	$message = pg_problem_report_send_message('no_state');
	pg_assert_same('error', $message['status']);
	pg_assert_true(strpos($message['message'], 'data/problem_report.json') !== false, 'names the file');
}

// Off, hosted and demo mode: nothing goes out, from the pass or Send now.
function test_problem_report_send_off_hosted_send_nothing()
{
	$calls = array();
	$transport = problem_report_send_test_transport(array('status' => 202), $calls);
	$path = problem_report_send_test_path();
	$base = array('now' => 1000, 'path' => $path, 'report' => problem_report_send_test_report(), 'transport' => $transport);

	pg_assert_same('off', pg_problem_report_send(true, $base + array('mode' => 0, 'allowed' => true))['result']);
	pg_assert_same('off', pg_problem_report_send(false, $base + array('mode' => 0, 'allowed' => true))['result']);
	pg_assert_same('hosted', pg_problem_report_send(true, $base + array('mode' => 2, 'allowed' => false))['result']);
	pg_assert_same('hosted', pg_problem_report_send(false, $base + array('mode' => 1, 'allowed' => false))['result']);
	pg_assert_same(0, count($calls), 'no call');
	pg_assert_false(is_file($path), 'no id made while off');

	// Hosted mode (demo mode is hosted too: pg_hosted()) closes it.
	pg_assert_false(pg_problem_report_allowed(true));
	pg_assert_true(pg_problem_report_allowed(false));

	// The test run is neither hosted nor demo: without the settings table the site's
	// choice reads as off.
	pg_assert_same(0, pg_problem_report_mode());
	pg_assert_same(0, pg_problem_report_mode_value('7'));
	pg_assert_same(0, pg_problem_report_mode_value(null));
	pg_assert_same(2, pg_problem_report_mode_value('2'));

	// The card offers no choice in hosted mode.
	$html = pg_problem_report_send_html(2, pg_problem_report_state_normalize(array()), 1000, false, true);
	pg_assert_false(strpos($html, 'type="radio"') !== false, 'no choice');
	pg_assert_false(strpos($html, 'data-pg-tool') !== false, 'no Send now');
}

// A new id when first switched on and whenever the identity changes;
// switching off keeps it.
function test_problem_report_send_install_id()
{
	$a = str_repeat('a', 32);
	$b = str_repeat('b', 32);
	$c = str_repeat('c', 32);

	$state = pg_problem_report_state_for_mode(pg_problem_report_state_normalize(array()), 0, $a);
	pg_assert_same('', $state['install_id'], 'off makes none');

	$state = pg_problem_report_state_for_mode($state, 1, $a);
	pg_assert_same($a, $state['install_id']);

	$state['next_try'] = 5000;
	$off = pg_problem_report_state_for_mode($state, 0, $b);
	pg_assert_same($a, $off['install_id'], 'off keeps it');
	pg_assert_same($a, pg_problem_report_state_for_mode($off, 1, $b)['install_id'], 'back on as before');

	$domain = pg_problem_report_state_for_mode($state, 2, $b);
	pg_assert_same($b, $domain['install_id'], 'anonymous to domain');
	pg_assert_same(0, $domain['next_try'], 'sent on the next pass');
	pg_assert_same($c, pg_problem_report_state_for_mode($domain, 1, $c)['install_id'], 'domain to anonymous');

	pg_assert_same('', pg_problem_report_state_normalize(array('install_id' => 'not hex'))['install_id']);
}

// The card: no choice of its own (it is asked under Update Channel), the
// choice's state and a link to it; Last sent and Send now only while it is on.
function test_problem_report_send_card()
{
	$off = pg_problem_report_send_html(0, pg_problem_report_state_normalize(array()), 1000, true, true);
	pg_assert_false(strpos($off, 'type="radio"') !== false, 'the choice is asked under Update Channel only');
	pg_assert_contains('href="#settings/maintenance/pgset-channel"', $off);
	pg_assert_false(strpos($off, 'data-pg-tool') !== false, 'no Send now while off');

	$on = pg_problem_report_send_html(1, pg_problem_report_state_normalize(array('install_id' => str_repeat('a', 32), 'id_mode' => 1)), 1000, true, true);
	pg_assert_contains('Anonymous', $on);
	pg_assert_contains('data-pg-tool="problem_report_send"', $on);
	pg_assert_contains('id="pgset_tool_problem_report_send_result"', $on);
	pg_assert_contains('With domain', pg_problem_report_send_html(2, pg_problem_report_state_normalize(array()), 1000, true, true));

	pg_assert_same('', pg_problem_report_send_html(1, pg_problem_report_state_normalize(array()), 1000, true, false), 'nothing before the upgrade');

	pg_assert_same('success', pg_problem_report_send_message('sent')['status']);
	pg_assert_same('error', pg_problem_report_send_message('hold')['status']);
	pg_assert_same('error', pg_problem_report_send_message('failed')['status']);
}

// The question under Update Channel: off until switched on, the identity
// opening on Anonymous; what it saves is the choice the card and the daily
// pass read.
function test_problem_report_question_opens_and_saves()
{
	pg_assert_same(array('on' => false, 'identity' => '1'), pg_problem_report_question_open(0), 'off, the identity on Anonymous');
	pg_assert_same(array('on' => true, 'identity' => '1'), pg_problem_report_question_open(1));
	pg_assert_same(array('on' => true, 'identity' => '2'), pg_problem_report_question_open(2));
	pg_assert_same(array('on' => false, 'identity' => '1'), pg_problem_report_question_open('9'), 'an unknown value is off');

	pg_assert_same(0, pg_problem_report_question_mode(null, '1'), 'an unticked switch posts nothing: off');
	pg_assert_same(0, pg_problem_report_question_mode(null, '2'), 'off whatever the identity');
	pg_assert_same(1, pg_problem_report_question_mode('1', '1'));
	pg_assert_same(1, pg_problem_report_question_mode('1', null), 'no identity posted: anonymous');
	pg_assert_same(1, pg_problem_report_question_mode('1', 'x'), 'an unknown identity: anonymous');
	pg_assert_same(2, pg_problem_report_question_mode('1', '2'));
	pg_assert_same(0, pg_problem_report_question_mode(array('1'), '2'), 'an array is no tick');

	foreach (array(0, 1, 2) as $mode) {
		$open = pg_problem_report_question_open($mode);
		pg_assert_same($mode, pg_problem_report_question_mode($open['on'] ? '1' : null, $open['identity']), 'what it opens on saves back unchanged: ' . $mode);
	}
}

// The question's markup: the switch, the identity on Anonymous, the marker
// the save reads, and the consent words; nothing in hosted mode or before
// the upgrade.
function test_problem_report_question_html()
{
	$off = pg_problem_report_question_html(0, true, true);
	pg_assert_contains('name="problem_report_question"', $off);
	pg_assert_contains('id="problem_report_on" name="problem_report_on"', $off);
	pg_assert_false(strpos($off, 'id="problem_report_on" name="problem_report_on" checked') !== false, 'off until switched on');
	pg_assert_contains('id="problem_report_identity_1" name="problem_report_identity" checked="checked"', $off);
	pg_assert_contains('90 days', $off);
	pg_assert_contains('no IP address', $off);
	pg_assert_contains('not erased', $off);

	$domain = pg_problem_report_question_html(2, true, true);
	pg_assert_contains('checked="checked" id="problem_report_on"', $domain);
	pg_assert_contains('id="problem_report_identity_2" name="problem_report_identity" checked="checked"', $domain);

	pg_assert_same('', pg_problem_report_question_html(1, false, true), 'hosted and demo mode: no question');
	pg_assert_same('', pg_problem_report_question_html(1, true, false), 'before the upgrade: no question');
}

// The Privacy centre's row: to Kodpen, once a day, what is sent by the
// choice, 90 days, no IP address; none while off.
function test_problem_report_privacy_transfer()
{
	pg_assert_same(null, pg_problem_report_transfer(0), 'off: not listed');

	foreach (array(1 => 'random installation id', 2 => 'Hostname') as $mode => $what) {
		$row = pg_problem_report_transfer($mode);
		pg_assert_same('Pinegrap problem report', $row['name']);
		pg_assert_same('other', $row['group']);
		pg_assert_same('TR', $row['country']);
		pg_assert_same(array(), $row['data'], 'no personal data');
		pg_assert_false($row['personal']);
		pg_assert_false($row['abroad']);
		pg_assert_false($row['unknown']);
		pg_assert_true($row['listed'], 'listed although no personal data');
		pg_assert_contains('Kodpen', $row['note']);
		pg_assert_contains('once a day', $row['note']);
		pg_assert_contains('90 days', $row['note']);
		pg_assert_contains('no IP address', $row['note']);
		pg_assert_contains($what, $row['note']);
	}
}

// A report sent before the server's clock was set carries a time of the
// first day of 1970: no day to print, and not a fault to report either.
function test_problem_report_last_line_prints_no_1970()
{
	$state = pg_problem_report_state_normalize(array('last_sent' => 40, 'last_result' => 'sent'));

	pg_assert_same(lang('Never'), pg_problem_report_last_line($state, 1700000000));

	$state = pg_problem_report_state_normalize(array('last_sent' => 1700000000, 'last_result' => 'sent'));

	pg_assert_contains('2023', pg_problem_report_last_line($state, 1700000100));
}
