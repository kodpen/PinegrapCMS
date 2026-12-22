<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form another service signs (waf_form_is_signed()): a customer's SMS that
 * Twilio posts to sms_webhook.php is not judged by the firewall's scan when
 * its signature verifies, whatever it says; anything less than that
 * signature leaves the scan as it is.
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

function waf_signed_form_test_run($script)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/waf_signed_form_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$at = strpos($output, '@@RESULT@@');
	$results = ($at === false) ? null : json_decode(substr($output, $at + 10), true);
	pg_assert_true(is_array($results), $script . ': ' . substr($output, 0, 500));

	return (array) $results;
}

function test_waf_signed_form_message_is_received_whatever_it_says()
{
	$results = waf_signed_form_test_run('sms_webhook.php');
	pg_assert_same(array(0, array()), $results['signed']);
}

// The scan's refusal, and so the offence counted with it, stays for every
// post whose signature does not verify.
function test_waf_signed_form_nothing_but_the_signature_opens_it()
{
	$results = waf_signed_form_test_run('sms_webhook.php');

	foreach (array('no signature', 'empty signature', 'wrong signature', 'another token', 'changed field', 'added field', 'another provider', 'no provider', 'switched off', 'no token', 'too large') as $case) {
		pg_assert_true($results[$case][0] >= WAF_THRESHOLD_MEDIUM, $case . ' scored ' . $results[$case][0]);
		pg_assert_same(array('BODY:Body'), $results[$case][1], $case);
	}

	pg_assert_same(array('BODY:Body:0'), $results['a list'][1], 'a list is no field Twilio signs');
}

// The signature covers the form alone.
function test_waf_signed_form_the_rest_of_the_request_is_scanned()
{
	$results = waf_signed_form_test_run('sms_webhook.php');
	pg_assert_same(array('ARGS:x'), $results['signed, query'][1]);
	pg_assert_same(array('REFERER'), $results['signed, referrer'][1]);
}

// The same signed post sent to another script is a form like any other.
function test_waf_signed_form_only_at_the_providers_address()
{
	foreach (array('custom_form.php', 'whatsapp_webhook.php') as $script) {
		$results = waf_signed_form_test_run($script);
		pg_assert_same(array('BODY:Body'), $results['signed'][1], $script);
	}
}

function test_waf_signed_form_checks_exist()
{
	foreach (waf_signed_form_scripts() as $script => $check) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $script), $script);
		pg_assert_contains('function ' . $check[1] . '(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $check[0]), $script);
	}
}
