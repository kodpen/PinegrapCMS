<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the panel search box (backend.src.js) when a request fails: the
 * server's own reason (an ended session: "Your session has expired. Reload
 * the page and sign in again.") is shown instead of a bare "An error
 * occurred.", an answer that is no object does not throw, and the same text
 * typed again is sent again. pgPanelSearchFailText() runs in Node.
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

function panel_search_failure_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
}

// pgPanelSearchFailText() over each case under Node; null without Node or
// without the function.
function panel_search_failure_run($cases)
{
	if (!preg_match('/^window\.pgPanelSearchFailText = function \(resp, fallback\) \{.*?^\};$/ms', panel_search_failure_source(), $m)) {
		return array('error' => 'function not found');
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsf');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var window = {};' . "\n" . $m[0] . "\n"
		. 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { return window.pgPanelSearchFailText(c, "An error occurred."); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$json = json_decode(implode("\n", $out), true);

	return is_array($json) ? $json : array('error' => implode("\n", $out));
}

function test_panel_search_fail_text()
{
	$got = panel_search_failure_run(array(
		array('status' => 'error', 'code' => 'session', 'message' => 'Your session has expired. Reload the page and sign in again.'),
		array('status' => 'error'),
		array('status' => 'error', 'message' => ''),
		null,
		'<html>',
		array('status' => 'error', 'message' => 5),
	));

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		'Your session has expired. Reload the page and sign in again.',
		'An error occurred.',
		'An error occurred.',
		'An error occurred.',
		'An error occurred.',
		'An error occurred.',
	), $got);
}

function test_panel_search_failures_use_the_reason()
{
	$js = panel_search_failure_source();
	$start = strpos($js, 'function runSearch(query, offset) {');
	pg_assert_true($start !== false, 'runSearch found');
	$body = substr($js, $start, 9000);

	pg_assert_contains("if (!resp || resp.status !== 'success') {", $body, 'a first page that is no object or no success is a failure');
	pg_assert_contains('firstPageFailed(resp)', $body, 'first page failure shows the reason');
	pg_assert_contains('firstPageFailed(xhr.responseJSON)', $body, 'an HTTP error shows the JSON reason');
	pg_assert_contains('loadMoreFailed(resp)', $body, 'a later page failure shows the reason');
	pg_assert_contains("currentQuery = '';", substr($js, strpos($js, 'function firstPageFailed('), 600), 'the same text typed again is sent again');
}
