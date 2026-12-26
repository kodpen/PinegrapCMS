<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A running translation holds only its own request: translations_action.php
 * lets the session go before it asks an engine, scans the site or reads a CSV
 * file, so the panel's other requests of the same browser do not wait.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * One request to the page itself (tests/helpers/translation_session_run.php).
 *
 * @return array|null error, answer, calls, lock_free, session; null when PHP
 *                    cannot be started again
 */
function translation_run_session_test_run($case, $token = 'form-token')
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/translation_session_run.php') . ' ' . escapeshellarg($case) . ' ' . escapeshellarg($token) . ' 2>&1', $lines);
	$parts = explode('@@RESULT@@', implode("\n", $lines), 2);
	$result = isset($parts[1]) ? json_decode($parts[1], true) : null;

	pg_assert_true(is_array($result), $case . ' ran: ' . $parts[0]);

	if (!is_array($result)) {
		return null;
	}

	pg_assert_same('', $result['error'], $case . ': no fatal error');
	pg_assert_same('', trim($parts[0]), $case . ': no warning');
	pg_assert_same('untouched', $result['session']['software']['cart'] ?? null, $case . ': the rest of the session stays');

	return $result;
}

/**
 * The session was free during the call, and afterwards it holds what another
 * request wrote meanwhile and what this one wrote after letting it go.
 */
function translation_run_session_test_let_go($result, $call, $case)
{
	pg_assert_same(array($call), $result['calls'], $case . ': the call is made once');
	pg_assert_same(array(true), $result['lock_free'], $case . ': the session is free meanwhile');
	pg_assert_same('kept', $result['session']['other_request'] ?? null, $case . ': the write of another request stays');
	pg_assert_same('written', $result['session']['software']['late'] ?? null, $case . ': a write of this request is stored');
}

function test_translation_run_session_long_calls_let_it_go()
{
	foreach (array('run', 'package', 'results', 'update', 'retry', 'again') as $action) {
		if (($result = translation_run_session_test_run($action)) === null) {
			return;
		}

		translation_run_session_test_let_go($result, $action, $action);
		pg_assert_same('success', $result['answer']['status'] ?? null, $action . ': answered');
	}
}

function test_translation_run_session_progress_line_figures()
{
	if (($result = translation_run_session_test_run('run')) === null) {
		return;
	}

	pg_assert_same(3, $result['answer']['job']['done_count'] ?? null, 'the texts done');
	pg_assert_same(false, $result['answer']['finished'] ?? null, 'the screen asks for the next round');
}

function test_translation_run_session_wrong_token_asks_no_engine()
{
	if (($result = translation_run_session_test_run('run', 'another')) === null) {
		return;
	}

	pg_assert_same(array(), $result['calls'], 'no engine is asked');
	pg_assert_same('token', $result['answer']['code'] ?? null, 'refused for the token');
}

function test_translation_run_session_import_report_is_stored()
{
	if (($result = translation_run_session_test_run('import')) === null) {
		return;
	}

	translation_run_session_test_let_go($result, 'import', 'import');
	pg_assert_same(1, count($result['session']['software']['liveforms']['translations'][0]['notices'] ?? array()), 'the counts wait for the screen');

	$refused = translation_run_session_test_run('import_refused');
	translation_run_session_test_let_go($refused, 'import', 'refused import');
	pg_assert_same(array('Not a CSV file.'), $refused['session']['software']['liveforms']['translations'][0]['errors'] ?? null, 'the reason waits for the screen');
	pg_assert_same('Not a CSV file.', $refused['session']['software']['liveforms']['translations'][0]['import_refused']['value'] ?? null, 'the dialog opens again');
}
