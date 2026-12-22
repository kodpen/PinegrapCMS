<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Send feedback (includes/fn/vendor_feedback.php): the body, the
 * headers by the "Include this site's address" check, what each answer does
 * to the window and the state file, feedback's own installation id apart
 * from the problem report's, and where the Feedback row is drawn. The API is never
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_feedback.php');

// A state file of its own for each test.
function vendor_feedback_test_path()
{
	$path = sys_get_temp_dir() . '/pg_vendor_feedback_test_' . bin2hex(random_bytes(6)) . '.json';
	register_shutdown_function(function () use ($path) {
		@unlink($path);
	});

	return $path;
}

// A transport that records each call and answers with $answer.
function vendor_feedback_test_transport(array $answer, array &$calls)
{
	return function ($method, $url, $options) use ($answer, &$calls) {
		$calls[] = array('method' => $method, 'url' => $url, 'options' => $options);

		return $answer + array('ok' => false, 'status' => 0, 'body' => '', 'headers' => '');
	};
}

// The header names of a request, lower case.
function vendor_feedback_test_header_names(array $options)
{
	$names = array();

	foreach ($options['headers'] as $line) {
		$names[] = strtolower(trim(substr($line, 0, strpos($line, ':'))));
	}

	return $names;
}

function vendor_feedback_test_context(array $answer, array &$calls, array $more = array())
{
	return $more + array(
		'now'       => 1765000000,
		'path'      => vendor_feedback_test_path(),
		'url'       => 'https://api.example.test/v1/feedback',
		'site'      => 'shop.example.com',
		'version'   => '2026.11.0',
		'language'  => 'tr',
		'transport' => vendor_feedback_test_transport($answer, $calls),
	);
}

// The gate: with the box unchecked no site header goes out, and the hostname
// is nowhere in the request.
function test_vendor_feedback_unchecked_sends_no_site()
{
	$calls = array();
	$sent = pg_vendor_feedback_send(
		array('text' => 'The list is slow.', 'screen' => 'view_pages.php', 'include_site' => false),
		vendor_feedback_test_context(array('status' => 202), $calls)
	);

	pg_assert_same('sent', $sent['result']);
	pg_assert_same(1, count($calls), 'one call');
	pg_assert_same('POST', $calls[0]['method']);
	pg_assert_same('https://api.example.test/v1/feedback', $calls[0]['url']);

	$options = $calls[0]['options'];
	$names = vendor_feedback_test_header_names($options);

	pg_assert_same(array('accept', 'content-type', 'x-pinegrap-install'), $names);

	foreach (array('x-pinegrap-site', 'x-pinegrap-env', 'authorization', 'cookie') as $name) {
		pg_assert_false(in_array($name, $names, true), $name);
	}

	pg_assert_false(strpos(implode("\n", $options['headers']), 'shop.example.com') !== false, 'the hostname is nowhere');
	pg_assert_false(strpos($options['body'], 'shop.example.com') !== false, 'nor in the body');
	pg_assert_same('Pinegrap/2026.11.0', $options['user_agent']);
	pg_assert_same(0, $options['follow'], 'no redirect');
}

// Ticked, the site header is added and nothing else.
function test_vendor_feedback_checked_sends_site()
{
	$options = pg_vendor_feedback_request_options(str_repeat('a', 32), '{}', 'shop.example.com', true, '2026.11.0');

	pg_assert_same(array('accept', 'content-type', 'x-pinegrap-install', 'x-pinegrap-site'), vendor_feedback_test_header_names($options));
	pg_assert_true(in_array('X-Pinegrap-Site: shop.example.com', $options['headers'], true));
	pg_assert_true(in_array('X-Pinegrap-Install: ' . str_repeat('a', 32), $options['headers'], true));

	$unchecked = pg_vendor_feedback_request_options(str_repeat('a', 32), '{}', 'shop.example.com', false, '2026.11.0');
	pg_assert_false(in_array('x-pinegrap-site', vendor_feedback_test_header_names($unchecked), true), 'unchecked');

	$no_site = pg_vendor_feedback_request_options(str_repeat('a', 32), '{}', '', true, '');
	pg_assert_false(in_array('x-pinegrap-site', vendor_feedback_test_header_names($no_site), true), 'no hostname to send');
	pg_assert_same('Pinegrap', $no_site['user_agent']);
}

// The body: format 1, the text, and the known fields only.
function test_vendor_feedback_body()
{
	$built = pg_vendor_feedback_body(" Too slow.\n", 'view_pages.php', '2026.11.0', 'tr', 'ada@example.com');
	pg_assert_same('', $built['error']);
	pg_assert_same(array('format' => 1, 'text' => 'Too slow.', 'screen' => 'view_pages.php', 'version' => '2026.11.0', 'language' => 'tr', 'reply_email' => 'ada@example.com'), json_decode($built['body'], true));

	$bare = pg_vendor_feedback_body('Hi', '', '', '', '');
	pg_assert_same(array('format' => 1, 'text' => 'Hi'), json_decode($bare['body'], true), 'unknown fields stay out');

	pg_assert_same('text', pg_vendor_feedback_body("  \n", 'a.php', '', '', '')['error'], 'empty');
	pg_assert_same('', pg_vendor_feedback_body(str_repeat('ş', 2000), '', '', '', '')['error'], '2,000 letters');
	pg_assert_same('long', pg_vendor_feedback_body(str_repeat('ş', 2001), '', '', '', '')['error'], 'one over');
	pg_assert_same('email', pg_vendor_feedback_body('Hi', '', '', '', 'not an address')['error']);
	pg_assert_same('email', pg_vendor_feedback_body('Hi', '', '', '', str_repeat('a', 180) . '@example.com')['error'], 'over 190');
	pg_assert_true(strlen(pg_vendor_feedback_body(str_repeat('ş', 2000), 'a.php', '2026.11.0', 'tr', 'a@b.co')['body']) <= 16384, 'within 16 KB');
}

// The screen: a panel file's name, nothing else.
function test_vendor_feedback_screen()
{
	pg_assert_same('view_pages.php', pg_vendor_feedback_screen('view_pages.php'));
	pg_assert_same('welcome.php', pg_vendor_feedback_screen('/pinegrap/welcome.php'));
	pg_assert_same('', pg_vendor_feedback_screen('view_pages.php?id=3'));
	pg_assert_same('', pg_vendor_feedback_screen('View.php'));
	pg_assert_same('', pg_vendor_feedback_screen('page.html'));
	pg_assert_same('', pg_vendor_feedback_screen(str_repeat('a', 61) . '.php'), 'over 64');
	pg_assert_same('', pg_vendor_feedback_screen(array()));
}

// Each answer: what the window says and whether a wait is kept.
function test_vendor_feedback_answers()
{
	pg_assert_same(array('result' => 'sent', 'hold_until' => 0), pg_vendor_feedback_answer(array('status' => 202), 100));

	foreach (array(400, 403, 413, 422) as $status) {
		pg_assert_same('refused', pg_vendor_feedback_answer(array('status' => $status), 100)['result'], (string) $status);
	}

	pg_assert_same(array('result' => 'waiting', 'hold_until' => 160), pg_vendor_feedback_answer(array('status' => 429, 'headers' => "Retry-After: 60\r\n"), 100));

	foreach (array(500, 503, 302, 0) as $status) {
		pg_assert_same(array('result' => 'failed', 'hold_until' => 0), pg_vendor_feedback_answer(array('status' => $status), 100), (string) $status);
	}
}

// 500 and 503 are tried once: the person sends again, nothing retries.
function test_vendor_feedback_no_retry_on_server_error()
{
	foreach (array(500, 503) as $status) {
		$calls = array();
		$sent = pg_vendor_feedback_send(array('text' => 'Hi'), vendor_feedback_test_context(array('status' => $status), $calls));
		pg_assert_same('failed', $sent['result']);
		pg_assert_same(1, count($calls), $status . ': one call');
		pg_assert_same('error', pg_vendor_feedback_message($sent['result'], 0, 1765000000)['status']);
	}
}

// A 429's wait is kept in the state file and refuses Send until it passes,
// without a call.
function test_vendor_feedback_wait_kept()
{
	$calls = array();
	$context = vendor_feedback_test_context(array('status' => 429, 'headers' => "Retry-After: 120\r\n"), $calls);
	$sent = pg_vendor_feedback_send(array('text' => 'Hi'), $context);

	pg_assert_same('waiting', $sent['result']);
	pg_assert_same(1765000120, pg_problem_report_state_read($context['path'])['feedback_hold_until']);

	$again = pg_vendor_feedback_send(array('text' => 'Hi'), array('now' => 1765000060) + $context);
	pg_assert_same('hold', $again['result']);
	pg_assert_same(1, count($calls), 'no second call while the wait holds');

	$later = pg_vendor_feedback_send(array('text' => 'Hi'), array('now' => 1765000121) + $context);
	pg_assert_same('waiting', $later['result'], 'tried once the wait passed');
	pg_assert_same(2, count($calls));
}

// Feedback has an installation id of its own in the state file, made at the
// first feedback and kept after; the problem report's id is never made,
// read or changed by it.
function test_vendor_feedback_own_id()
{
	$calls = array();
	$context = vendor_feedback_test_context(array('status' => 202), $calls);
	pg_vendor_feedback_send(array('text' => 'Hi'), $context);

	$state = pg_problem_report_state_read($context['path']);
	pg_assert_same(1, preg_match('/\A[0-9a-f]{32}\z/', $state['feedback_id']), 'made');
	pg_assert_same('', $state['install_id'], 'the report\'s id is not made');
	pg_assert_same(0, $state['id_mode'], 'the report stays off');
	pg_assert_true(in_array('X-Pinegrap-Install: ' . $state['feedback_id'], $calls[0]['options']['headers'], true));

	pg_vendor_feedback_send(array('text' => 'Again'), $context);
	pg_assert_same($state['feedback_id'], pg_problem_report_state_read($context['path'])['feedback_id'], 'kept');
	pg_assert_true(in_array('X-Pinegrap-Install: ' . $state['feedback_id'], $calls[1]['options']['headers'], true));
}

// A site whose report has an id sends feedback with a different one, and the
// report's state is left alone.
function test_vendor_feedback_id_apart_from_report()
{
	$own = str_repeat('b', 32);
	$path = vendor_feedback_test_path();
	pg_problem_report_state_write(array('install_id' => $own, 'id_mode' => 1, 'next_try' => 5, 'last_result' => 'sent'), $path);
	$calls = array();
	pg_vendor_feedback_send(array('text' => 'Hi'), array('path' => $path) + vendor_feedback_test_context(array('status' => 202), $calls));

	$state = pg_problem_report_state_read($path);
	pg_assert_same(1, preg_match('/\A[0-9a-f]{32}\z/', $state['feedback_id']));
	pg_assert_true($state['feedback_id'] !== $own, 'an id of its own');
	pg_assert_true(in_array('X-Pinegrap-Install: ' . $state['feedback_id'], $calls[0]['options']['headers'], true));
	pg_assert_false(in_array('X-Pinegrap-Install: ' . $own, $calls[0]['options']['headers'], true), 'never the report\'s id');
	pg_assert_same($own, $state['install_id'], 'the report\'s own id');
	pg_assert_same(1, $state['id_mode']);
	pg_assert_same(5, $state['next_try'], 'the report\'s state is left alone');
	pg_assert_same('sent', $state['last_result']);
}

// The report switched on after a feedback makes its own id; the feedback id
// stays as it was through the report's writes.
function test_vendor_feedback_id_kept_when_report_switched_on()
{
	$calls = array();
	$context = vendor_feedback_test_context(array('status' => 202), $calls);
	pg_vendor_feedback_send(array('text' => 'Hi'), $context);
	$feedback_id = pg_problem_report_state_read($context['path'])['feedback_id'];

	$report_id = str_repeat('c', 32);
	pg_problem_report_state_write(pg_problem_report_state_for_mode(pg_problem_report_state_read($context['path']), 1, $report_id), $context['path']);

	$state = pg_problem_report_state_read($context['path']);
	pg_assert_same($report_id, $state['install_id'], 'the report\'s fresh id');
	pg_assert_same(1, $state['id_mode']);
	pg_assert_same($feedback_id, $state['feedback_id'], 'the feedback id is kept');
}

// A text refused on the site goes nowhere.
function test_vendor_feedback_invalid_not_sent()
{
	$calls = array();
	pg_assert_same('text', pg_vendor_feedback_send(array('text' => ' '), vendor_feedback_test_context(array('status' => 202), $calls))['result']);
	pg_assert_same('email', pg_vendor_feedback_send(array('text' => 'Hi', 'reply_email' => 'x'), vendor_feedback_test_context(array('status' => 202), $calls))['result']);
	pg_assert_same('no_address', pg_vendor_feedback_send(array('text' => 'Hi'), array('url' => '') + vendor_feedback_test_context(array('status' => 202), $calls))['result']);
	pg_assert_same(0, count($calls));
}

// The row: never under a private label, never in demo mode.
function test_vendor_feedback_shown()
{
	pg_assert_true(pg_vendor_feedback_shown(false, false));
	pg_assert_false(pg_vendor_feedback_shown(true, false), 'private label');
	pg_assert_false(pg_vendor_feedback_shown(false, true), 'demo mode');
}

// The window: one required text area of at most 2,000, the optional address,
// the unticked check, the line of what goes with it; no Microsoft form left.
function test_vendor_feedback_dialog()
{
	$html = pg_vendor_feedback_dialog();

	pg_assert_contains('<dialog class="drawer drawer-end"', $html);
	pg_assert_contains('id="pg_feedback"', $html);
	pg_assert_same(1, preg_match('/<textarea[^>]*\brequired\b[^>]*maxlength="2000"|<textarea[^>]*maxlength="2000"[^>]*\brequired\b/', $html), 'required, 2,000');
	pg_assert_same(1, preg_match('/<input type="email"[^>]*id="pg_feedback_email"/', $html));
	pg_assert_same(1, preg_match('/<input type="checkbox"[^>]*id="pg_feedback_site"/', $html));
	pg_assert_same(0, preg_match('/id="pg_feedback_site"[^>]*checked/', $html), 'unticked');
	pg_assert_contains('pg-button pg-button-fill', $html);
	pg_assert_contains('feedback_send', $html);

	$output = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_false(strpos($output, 'forms.office.com') !== false, 'the Microsoft form is gone');
}

// The Privacy centre's row: what the person writes and the optional address,
// sent only when Send is pressed.
function test_vendor_feedback_privacy_transfer()
{
	$row = pg_vendor_feedback_transfer();

	pg_assert_same('Pinegrap feedback', $row['name']);
	pg_assert_same('TR', $row['country']);
	pg_assert_same(array('contact', 'messages'), $row['data']);
	pg_assert_true($row['personal']);
	pg_assert_true($row['listed']);
	pg_assert_contains('Send feedback', $row['note']);
	pg_assert_contains('90 days', $row['note']);
	pg_assert_contains('no IP address', $row['note']);
}
