<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form sent to a flow's web address (waf_form_is_signed()): with the flow's
 * own key its fields are not judged by the firewall's scan, whatever they
 * say; anything less than that key leaves the scan as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/waf.php');

function waf_flow_form_test_run($script)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/waf_flow_form_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$at = strpos($output, '@@RESULT@@');
	$results = ($at === false) ? null : json_decode(substr($output, $at + 10), true);
	pg_assert_true(is_array($results), $script . ': ' . substr($output, 0, 500));

	return (array) $results;
}

function test_waf_flow_form_only_a_valid_key_opens_it()
{
	$results = waf_flow_form_test_run('flow_start.php');

	foreach ($results as $case => $result) {
		if (in_array($case, array('key', 'key in the header'), true)) {
			pg_assert_same(array(0, array()), $result, $case);
		} elseif (in_array($case, array('key, query', 'key, cookie', 'key, referrer'), true)) {
			$rest = array('key, query' => 'ARGS:x', 'key, cookie' => 'COOKIE:c', 'key, referrer' => 'REFERER');
			pg_assert_same(array($rest[$case]), $result[1], $case . ': the rest of the request is scanned');
		} else {
			pg_assert_true($result[0] >= WAF_THRESHOLD_MEDIUM, $case . ' scored ' . $result[0]);
			pg_assert_same(array(($case === 'a list') ? 'BODY:text:0' : 'BODY:text'), $result[1], $case);
		}
	}

	pg_assert_same(21, count($results));
}

// The same form with the same key sent to another script is a form like any
// other.
function test_waf_flow_form_only_at_the_flows_address()
{
	$results = waf_flow_form_test_run('custom_form.php');
	pg_assert_same(array('BODY:text'), $results['key'][1]);
	pg_assert_same(array('BODY:text'), $results['key in the header'][1]);
}
