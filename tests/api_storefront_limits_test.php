<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How often a shopper may try over the storefront API: the address a front
 * end states, whose counters are used, that the firewall is told nothing,
 * and the website's doors the routes go through. The counters run over an
 * array (helpers/storefront_limits_run.php).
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

function _storefront_limits_run()
{
	static $got = null;

	if ($got === null) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_limits_run.php') . ' 2>&1', $lines);
		$got = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));
	}

	return (array) $got;
}

function test_storefront_only_one_public_address_is_believed()
{
	$got = _storefront_limits_run();

	pg_assert_same('8.8.8.8', $got['stated']['8.8.8.8']);
	pg_assert_same('8.8.8.8', $got['stated']['::ffff:8.8.8.8'], 'written as the firewall writes it');
	pg_assert_same('2a00:1450::1', $got['stated']['2A00:1450:0:0::1']);

	foreach (array('', 'x', '10.0.0.1', '127.0.0.1', '192.168.1.4', '::1', 'fc00::1', '::ffff:10.1.1.1', '8.8.8.8, 9.9.9.9', '8.8.8.8 9.9.9.9', '8.8.8.8:80') as $none) {
		pg_assert_same('', $got['stated'][$none], 'counts as none: ' . $none);
	}

	pg_assert_same('192.0.2.9', $got['address_without'], 'the calling address counts');
	pg_assert_same('8.8.8.8', $got['address_with']);
}

function test_storefront_address_counters_are_its_own()
{
	$got = _storefront_limits_run();

	pg_assert_same(array('failu', 'sfi'), $got['scopes_after_failure'], 'the account on the website\'s counter, the address on the storefront\'s');
	pg_assert_same('429 3600', $got['account_locked'], 'the account locks after its allowance');
	pg_assert_same('429 3600', $got['account_locked_other_app'], 'whatever application asks');
	pg_assert_same(true, $got['account_lock_is_the_websites']);
	pg_assert_same('429 900', $got['address_used_up']);
	pg_assert_same('', $got['address_stated']);
	pg_assert_same('', $got['address_other_app'], 'another application is not held to it');
	pg_assert_same('', $got['throttle_off']);
}

function test_storefront_sign_ups_are_five_an_hour()
{
	$got = _storefront_limits_run();

	pg_assert_same(array('', '', '', '', '', '429 3600'), $got['sign_ups']);
	pg_assert_same('', $got['sign_up_stated']);
}

// Nothing a shopper does here reaches the firewall or the website's own
// address counters.
function test_storefront_tells_the_firewall_nothing()
{
	foreach (array('storefront_limits.php', 'storefront_session.php', 'resources/storefront_customer.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/' . $file);
		$code = '';

		foreach (token_get_all($source) as $token) {
			$code .= is_array($token) ? (in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true) ? '' : $token[1]) : $token;
		}

		foreach (array('waf_register_offence', 'waf_log_event', 'waf_text_log', 'api_offence', 'pg_login_throttle_guard', 'pg_login_throttle_deny',
			'pg_login_record_failure', 'pg_mfa_attempt_blocked', 'pg_password_reset_guard', 'pg_password_reset_deny') as $call) {
			pg_assert_false(strpos($code, $call), $file . ' calls no ' . $call);
		}

		// The stated address is read by the limits alone.
		if ($file !== 'storefront_limits.php') {
			pg_assert_false(strpos($code, 'shopper_address'), $file);
		}
	}

	$auth = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	$wait = substr($auth, strpos($auth, 'function pg_password_reset_target_wait('), 1100);
	pg_assert_false(strpos($wait, 'pwreset-ip'), 'a reset counts by mailbox only');
	pg_assert_contains("'pwreset-to'", $wait);

	$mfa = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mfa.php');
	pg_assert_contains("'mfa-u', 5, 600)", $mfa, 'the code allowance is the one storefront_limits.php names');
}

// One door for a password over the API, one registration, one reset.
function test_storefront_goes_through_the_websites_doors()
{
	$handlers = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_customer.php');
	$account = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/account.php');
	$forgot = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/forgot_password.php');
	$auth = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');

	pg_assert_contains('api_auth_password_door(', $handlers);
	pg_assert_same(1, substr_count($account, 'validate_login('), 'the password is checked in the door alone');
	pg_assert_contains('pg_member_register($form', $handlers);
	pg_assert_contains("'without_browser' => true", $handlers);
	pg_assert_contains('pg_password_reset_request(', $handlers);
	pg_assert_contains('pg_password_reset_request(', $forgot);
	pg_assert_contains('pg_password_reset_guard($email);', $forgot, 'the page keeps both of its limits');

	foreach (array('INSERT INTO user', 'password_verify(', 'UPDATE user') as $copy) {
		pg_assert_false(strpos($handlers, $copy), 'no copy of the website\'s writes: ' . $copy);
	}

	// A caller without a browser leaves before the session and the cookie.
	$register = substr($auth, strpos($auth, 'function pg_member_register_write('));
	$register = substr($register, 0, strpos($register, "\n}\n"));
	$leaves = strrpos($register, "if (!empty(\$opts['without_browser'])) {");
	pg_assert_true(($leaves > strpos($register, "\$answers['contract:kvkk'] = true;")) && ($leaves < strpos($register, 'setcookie(')) && ($leaves < strpos($register, 'pg_session_sign_in(')));
}

function test_storefront_reset_answers_one_thing()
{
	$handlers = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_customer.php');
	$reset = substr($handlers, strpos($handlers, 'function api_storefront_customer_password_reset('));
	$reset = substr($reset, 0, strpos($reset, "\n}\n"));

	pg_assert_same(1, substr_count($reset, 'api_ok('), 'one answer');
	pg_assert_contains("\tpg_password_reset_request(", $reset);
	pg_assert_false(strpos($reset, '= pg_password_reset_request('), 'and nothing is read back');

	$request = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/password_reset_request.php');
	pg_assert_contains('pg_account_email_reset_unsent($reset_email);', $request, 'an unknown address costs the same drawing');
	pg_assert_contains("'secret' => true", $request);
}
