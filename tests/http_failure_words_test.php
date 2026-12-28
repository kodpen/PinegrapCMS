<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sentence of a call to an outside address that got no answer
 * (api_http_failure_text() in includes/api/outbound/http.php): a time-out, a
 * name that is not found, a refused connection and a certificate fault are
 * said in the reader's language, on a flow's webhook box, its web address
 * check and the Webhooks list.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

function http_failure_words_test_answer($errno, $error, $ms = 0)
{
	return array('ok' => false, 'status' => 0, 'body' => '', 'error' => $error, 'errno' => $errno, 'duration_ms' => $ms);
}

function test_http_failure_words_say_a_late_answer_as_late()
{
	$said = api_http_failure_text(http_failure_words_test_answer(28, 'Operation timed out after 10002 milliseconds with 0 bytes received', 10002), true);

	pg_assert_same('nothing came back within 10 seconds. The call may have been received all the same, so look there before you try again.', $said);
	pg_assert_same('nothing came back within 20 seconds.', api_http_failure_text(http_failure_words_test_answer(28, 'Operation timed out after 20001 milliseconds with 0 bytes received', 20001)), 'a check that only reads');
	pg_assert_same('nothing came back within 10 seconds.', api_http_failure_text(http_failure_words_test_answer(0, 'Operation timed out after 10002 milliseconds with 0 bytes received')), 'kept as text alone');
}

// The connection never stood, so the address cannot have received the call.
function test_http_failure_words_say_no_connection_apart()
{
	foreach (array('Connection timed out after 5001 milliseconds', 'Connection timeout after 5001 ms', 'Failed to connect to a.example port 443 after 5001 ms: Timeout was reached') as $raw) {
		pg_assert_same('no connection could be made within 5 seconds.', api_http_failure_text(http_failure_words_test_answer(28, $raw, 5001), true), $raw);
	}

	pg_assert_same('nothing takes calls at that address at the moment, so no connection could be made.', api_http_failure_text(http_failure_words_test_answer(7, "Failed to connect to a.example port 81 after 0 ms: Couldn't connect to server"), true));
}

function test_http_failure_words_name_the_known_faults()
{
	$name = 'the name of the address was not found. Check how it is written.';
	pg_assert_same($name, api_http_failure_text(http_failure_words_test_answer(6, 'Could not resolve host: a.example'), true));
	pg_assert_same($name, api_http_failure_text(http_failure_words_test_answer(0, 'The address does not resolve.'), true), 'found out before the call');

	$certificate = api_http_failure_text(http_failure_words_test_answer(60, 'SSL certificate problem: self-signed certificate The certificate could not be verified: …'), true);
	pg_assert_contains('the security certificate of the address could not be trusted, so nothing was sent.', $certificate);
	pg_assert_same($certificate, api_http_failure_text(http_failure_words_test_answer(0, 'SSL certificate problem: certificate has expired')), 'kept as text alone');
	pg_assert_same('a secure connection could not be made, so nothing was sent.', api_http_failure_text(http_failure_words_test_answer(35, 'OpenSSL SSL_connect: SSL_ERROR_SYSCALL'), true));
	pg_assert_contains('the connection broke off before an answer came.', api_http_failure_text(http_failure_words_test_answer(52, 'Empty reply from server'), true));
	pg_assert_contains('may have been received', api_http_failure_text(http_failure_words_test_answer(56, 'Recv failure: Connection reset by peer'), true));
}

// Only the text was kept, with this server's hint about certificates behind
// curl's words: the hint does not decide.
function test_http_failure_words_read_the_kept_text_before_its_hint()
{
	$hint = ' The certificate could not be verified: this server is most likely missing an up-to-date CA bundle.';

	pg_assert_same(56, api_http_failure_errno(0, 'Recv failure: Connection reset by peer' . $hint));
	pg_assert_same(35, api_http_failure_errno(0, 'OpenSSL SSL_connect: Connection reset by peer in connection to a.example:443' . $hint));
	pg_assert_same(60, api_http_failure_errno(0, 'SSL certificate problem: unable to get local issuer certificate' . $hint));
	pg_assert_same(7, api_http_failure_errno(0, "Failed to connect to a.example port 81 after 0 ms: Couldn't connect to server"));
	pg_assert_same(28, api_http_failure_errno(28, 'whatever'), 'a number given is kept');
}

// Curl's own words only where nothing better is known; a status is no failure
// of the connection.
function test_http_failure_words_keep_what_is_not_known()
{
	pg_assert_same('Unsupported something', api_http_failure_text(http_failure_words_test_answer(4, 'Unsupported something'), true));
	pg_assert_same('Outgoing addresses must be https.', api_http_failure_text(http_failure_words_test_answer(0, 'Outgoing addresses must be https.'), true));
	pg_assert_same('HTTP 503', api_http_failure_text(http_failure_words_test_answer(0, 'HTTP 503')));
	pg_assert_same('', api_http_failure_text(http_failure_words_test_answer(0, '')));
}

function test_http_failure_words_are_used_where_a_webhook_speaks()
{
	$scheduled = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
	pg_assert_same(2, substr_count($scheduled, 'api_http_failure_text($answer'), 'the webhook box and the web address check');
	pg_assert_contains('no answer from the webhook {var:1}: {var:2}', $scheduled);
	pg_assert_contains('api_http_failure_text(', pg_test_read_source(PG_FUNCTIONS_DIR . '/api_settings.php'), 'the Webhooks list');
}
