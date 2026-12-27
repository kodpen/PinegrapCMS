<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The storefront API's scopes and customer token: what may be granted to
 * whom, the token's shape and checks, the refresh token's exchange and its
 * sixty seconds, the eviction of the eleventh sign-in, the stored
 * idempotency answer, and the routes' own marks. The parts that need a
 * database run over an in-memory copy of auth_tokens
 * (helpers/storefront_session_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/devices.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/idempotency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/route_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/storefront_session.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

const PG_STOREFRONT_TEST_SCOPES = array('storefront:read', 'storefront:cart', 'storefront:checkout', 'storefront:customer');

// The five routes of this step, by id.
function _storefront_session_routes()
{
	$routes = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'storefront.customer.') === 0) {
			$routes[substr($route['id'], strlen('storefront.customer.'))] = $route;
		}
	}

	return $routes;
}

function _storefront_session_run()
{
	static $got = false;

	if ($got === false) {
		$got = null;

		if (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_session_run.php') . ' 2>&1', $lines);
			$got = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));
		}
	}

	return is_array($got) ? $got : null;
}

function test_storefront_scopes_are_four_rows_and_imply_nothing()
{
	foreach (PG_STOREFRONT_TEST_SCOPES as $scope) {
		pg_assert_true(api_scope_is_valid($scope), $scope . ' is a scope');
		pg_assert_same(array($scope), api_scopes_expand(array($scope)), $scope . ' brings no other');
	}

	$others = array_values(array_diff(api_scopes_all(), PG_STOREFRONT_TEST_SCOPES));
	pg_assert_same(array(), array_values(array_intersect(api_scopes_expand($others), PG_STOREFRONT_TEST_SCOPES)), 'no other scope brings one');
}

function test_storefront_scopes_need_the_store_right()
{
	if (!defined('ECOMMERCE')) {
		define('ECOMMERCE', true);
	}

	if (ECOMMERCE !== true) {
		return;
	}

	$owner = array('id' => 5, 'username' => 'x', 'role' => 3, 'manage_ecommerce' => false, 'manage_contacts' => true, 'manage_forms' => true);
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	$start = strpos($source, 'if ($store_is_on && $manages_commerce) {');
	$block = substr($source, $start, strpos($source, 'if ($manages_contacts)', $start) - $start);

	foreach (PG_STOREFRONT_TEST_SCOPES as $scope) {
		pg_assert_contains("\$scopes[] = '" . $scope . "';", $block, $scope . ' sits behind the store right');
		pg_assert_same(1, substr_count($source, "\$scopes[] = '" . $scope . "'"), $scope . ' is given in no other place');
		pg_assert_same('ecommerce', api_scope_module_off($scope, false, true), $scope . ': the shop switched off is said as that');
	}
}

function test_a_device_session_never_holds_a_storefront_scope()
{
	$granted = array_merge(PG_STOREFRONT_TEST_SCOPES, array('orders:read'));
	pg_assert_same(array('account:read', 'account:write', 'orders:read'), api_device_scopes_adjust($granted, $granted));
}

function test_an_assistant_is_offered_no_storefront_scope()
{
	$assistant = api_assistant_scopes(api_scope_groups(), api_assistant_scopes_left_out());
	$plugin = api_plugin_scopes(api_scope_groups());

	pg_assert_same(array(), array_values(array_intersect(PG_STOREFRONT_TEST_SCOPES, array_merge($assistant, $plugin))));
}

function test_the_five_routes_and_their_marks()
{
	$routes = _storefront_session_routes();
	$paths = array(
		'sign_in'        => '/storefront/customer/sign-in',
		'sign_up'        => '/storefront/customer/sign-up',
		'refresh'        => '/storefront/customer/refresh',
		'sign_out'       => '/storefront/customer/sign-out',
		'password_reset' => '/storefront/customer/password-reset',
	);

	foreach ($paths as $key => $path) {
		pg_assert_true(isset($routes[$key]), $key . ' is a route');
		$route = $routes[$key];
		pg_assert_same(array('POST', $path, 'storefront:customer'), array($route['method'], $route['path'], $route['scope']), $key);
		pg_assert_true(empty($route['public']), $key . ' is called by a known application');
		pg_assert_true(empty($route['dry_run']), $key . ' has no rehearsal');
		pg_assert_false(pg_mcp_route_is_offered($route), $key . ' is no tool: a password is not typed to a model');
		pg_assert_same($key === 'sign_out', !empty($route['customer_token']), $key . ': the customer token');

		foreach ($route['params'] as $param) {
			if (in_array($param['name'], array('password', 'otp', 'refresh_token'), true)) {
				pg_assert_true(!empty($param['secret']), $key . ': ' . $param['name'] . ' enters no fingerprint readable');
			}
		}
	}
}

// Whatever answers with a session keeps both tokens out of the record.
function test_no_stored_answer_holds_a_token()
{
	$seen = 0;

	foreach (_storefront_session_routes() as $key => $route) {
		// A file's bytes declare no shape.
		if (($route['returns'] ?? '') !== 'StorefrontSession') {
			continue;
		}

		$seen++;
		api_route_load($route);
		$answer = array('customer_token' => 'cu1.a.b.c', 'refresh_token' => 'a:b', 'session_id' => 'a');
		pg_assert_same(array('customer_token' => null, 'refresh_token' => null, 'session_id' => 'a'),
			api_idempotency_redacted($answer, $route['idempotency_redact']), $key);
		pg_assert_true(function_exists($route['idempotency_restore']), $key . ': read back for a retry');
	}

	pg_assert_same(3, $seen, 'sign-in, sign-up and refresh');

	$secret = array('password' => 'Secret-1234', 'otp' => '123456', 'email' => 'a@example.com');
	$input = api_idempotency_secret_input(_storefront_session_routes()['sign_in'], $secret, 'k');
	pg_assert_same('a@example.com', $input['email']);
	pg_assert_same(0, strpos($input['password'], 'hmac:'));
	pg_assert_same(0, strpos($input['otp'], 'hmac:'));
}

function test_the_access_token_is_bound_to_its_application_and_hour()
{
	$sel = str_repeat('ab', 12);
	$token = api_storefront_access_token($sel, 7, 5000, 'key');

	pg_assert_same(1, preg_match('/^cu1\.' . $sel . '\.5000\.[0-9a-f]{64}$/', $token), 'cu1.<selector>.<exp>.<mac>');
	pg_assert_same(array('state' => 'ok', 'selector' => $sel), api_storefront_access_read($token, 7, 5000, 'key'));
	pg_assert_same('expired', api_storefront_access_read($token, 7, 5001, 'key')['state']);
	pg_assert_same('invalid', api_storefront_access_read($token, 8, 4000, 'key')['state'], 'another application');
	pg_assert_same('invalid', api_storefront_access_read($token, 7, 4000, 'other')['state'], 'another key');
	pg_assert_same('invalid', api_storefront_access_read(str_replace('.5000.', '.9000.', $token), 7, 4000, 'key')['state'], 'a later hour written in');
	pg_assert_same('invalid', api_storefront_access_read(str_replace($sel, str_repeat('cd', 12), $token), 7, 4000, 'key')['state'], 'another session written in');

	foreach (array('', 'cu1', 'cu1.a.b.c', $token . '.x', $token . "\n", strtoupper($token), $sel . ':' . str_repeat('a', 64)) as $bad) {
		pg_assert_same(array('state' => 'invalid', 'selector' => ''), api_storefront_access_read($bad, 7, 4000, 'key'), var_export($bad, true));
	}
}

function test_the_refresh_token_is_exchanged_once_and_repeated_for_a_minute()
{
	$sel = str_repeat('ab', 12);
	$life = api_storefront_refresh_lifetime();
	pg_assert_same(30 * 86400, $life);

	$first = str_repeat('1', 64);
	$second = api_storefront_refresh_next($sel, $first, 7, 'key');
	$third = api_storefront_refresh_next($sel, $second, 7, 'key');
	pg_assert_same(1, preg_match('/^[0-9a-f]{64}$/', $second));
	pg_assert_true(($second !== $first) && ($third !== $second));

	$row = function ($validator, $expires) use ($sel) {
		return array('selector' => $sel, 'kind' => 'customer', 'validator_hash' => api_storefront_refresh_hash($validator, 7, 'key'), 'expires_at' => $expires);
	};
	$ask = function ($row, $validator, $now, $app = 7) {
		return api_storefront_refresh_decision($row, $validator, $app, $now, 'key');
	};

	// Exchanged at 1000: the row holds the second token until 1000 + 30 days.
	pg_assert_same('rotate', $ask($row($first, 1000 + $life), $first, 1500));
	pg_assert_same('expired', $ask($row($first, 1000), $first, 1001));
	pg_assert_same('again', $ask($row($second, 1000 + $life), $first, 1060), 'the old one, sixty seconds on');
	pg_assert_same('reused', $ask($row($second, 1000 + $life), $first, 1061), 'and a second later');
	pg_assert_same('invalid', $ask($row($third, 1000 + $life), $first, 1010), 'two exchanges back');
	pg_assert_same('invalid', $ask($row($first, 1000 + $life), $first, 1010, 8), 'another application');
	pg_assert_same('invalid', $ask(null, $first, 1010));
	pg_assert_same('invalid', $ask(array('kind' => 'web') + $row($first, 1000 + $life), $first, 1010), 'a website session');
}

function test_the_shopper_names_the_idempotency_key()
{
	pg_assert_same('k', api_idempotency_scoped_key(array('id' => 7), 'k', ''));
	pg_assert_same(hash('sha256', 'device:4:k'), api_idempotency_scoped_key(array('id' => 7, 'device' => array('id' => 4)), 'k', ''), 'a device as before');

	$one = api_idempotency_scoped_key(array('id' => 7), 'k', 'aa');
	pg_assert_true(($one !== 'k') && ($one !== api_idempotency_scoped_key(array('id' => 7), 'k', 'bb')), 'two shoppers behind one application');
	pg_assert_true($one !== api_idempotency_scoped_key(array('id' => 7, 'device' => array('id' => 4)), 'k', 'aa'), 'and behind two connections');
	pg_assert_same('', api_idempotency_scoped_key(array('id' => 7), '', 'aa'));
}

function test_the_new_error_codes_are_in_the_catalogue()
{
	$catalogue = api_error_catalogue();

	foreach (array('sign_in_failed', 'customer_token_required', 'customer_token_invalid', 'customer_token_expired') as $code) {
		pg_assert_same(401, $catalogue[$code][0] ?? 0, $code);
	}

	pg_assert_false(isset($catalogue['email_taken']), 'a 409 is described on its route');
	pg_assert_contains('email_taken', _storefront_session_routes()['sign_up']['description']);
}

function test_the_document_names_the_customer_token_header()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
	$headers = api_openapi_shopper_headers(array('customer_token' => true));
	pg_assert_same(array(array('Pinegrap-Customer-Token', 'header', true)), array_map(function ($header) { return array($header['name'], $header['in'], $header['required']); }, $headers));
}

// The application's owner is never the shopper.
function test_no_storefront_file_takes_the_owner_for_the_shopper()
{
	foreach (array('storefront.php', 'storefront_session.php', 'storefront_cart.php', 'resources/storefront_customer.php', 'resources/storefront_cart.php', 'resources/storefront_cart_shipping.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/' . $file);
		pg_assert_true($source !== '', $file);
		pg_assert_false(strpos($source, "['owner']"), $file);
		pg_assert_false(strpos($source, 'owner_user_id'), $file);
	}
}

// --- over a table ------------------------------------------------------------

function test_storefront_needs_a_key_of_the_sites_own()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_session_run.php') . ' shipped 2>&1', $lines);
	pg_assert_same(array(
		'ready' => 'service_unavailable', 'token' => 'customer_token_invalid', 'refresh' => 'invalid',
		'restore' => array('session_id' => str_repeat('a', 24)),
	), json_decode(implode("\n", $lines), true), implode(' ', $lines));
}

function test_a_session_lives_in_one_customer_row()
{
	$got = _storefront_session_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array('kind' => 'customer', 'user_id' => 2, 'user_agent' => 'Shop app'), $got['row'], 'the row names the person, its kind and the application');
	pg_assert_same(array(), $got['clear_in_row'], 'neither token is in the table');
	pg_assert_same(array(3600, 2592000), $got['lifetimes']);
	pg_assert_same(array('kind' => 'customer', 'user_id' => 2, 'contact_id' => 12, 'order_id' => 0), $got['shopper']);
	pg_assert_same('customer_token_invalid', $got['other_application']);
	pg_assert_same('customer_token_invalid', $got['web_row'], 'a website session is no customer token');
	pg_assert_same('customer_token_invalid', $got['revoked'], 'a row that is gone works at once');
	pg_assert_same('customer_token_invalid', $got['disabled'], 'a disabled account');
	pg_assert_same('customer_token_required', $got['none']);
	pg_assert_same('customer_token_expired', $got['expired']);
	pg_assert_same('guest', $got['guest']['kind'], 'no token: nobody, never the owner');
}

function test_a_refresh_over_the_table()
{
	$got = _storefront_session_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_true($got['refresh_changes'], 'a new pair');
	pg_assert_true($got['refresh_twice_same'], 'the old token again: the same refresh token');
	pg_assert_same('', $got['refresh_twice_error']);
	pg_assert_same('', $got['refresh_race_error'], 'an exchange that lost the race gets the winner\'s pair');
	pg_assert_true($got['refresh_race_same']);
	pg_assert_same('invalid', $got['refresh_late_error'], 'after the minute');
	pg_assert_same(0, $got['refresh_late_rows'], 'and the session ends');
	pg_assert_same('expired', $got['refresh_expired_error']);
	pg_assert_same('invalid', $got['refresh_disabled_error']);
	pg_assert_same('setup', $got['refresh_factor_error'], 'a role that now needs a second step');
}

function test_ten_customer_rows_a_person()
{
	$got = _storefront_session_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(10, $got['kept'], 'ten customer rows');
	pg_assert_false($got['least_used_kept'], 'the least recently used gives way');
	pg_assert_true($got['oldest_but_used_kept'], 'not the oldest one still in use');
	pg_assert_same(1, $got['web_kept'], 'a website session is not counted');
	pg_assert_same(1, $got['other_person_kept']);
}

function test_a_retry_reads_the_first_tokens_back()
{
	$got = _storefront_session_run();

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_true($got['restored_refresh'], 'the first refresh token');
	pg_assert_true($got['restored_access'], 'and an access token that works');
	pg_assert_same(array(null, null), $got['restored_after_refresh'], 'not after it was exchanged');
	pg_assert_same(array(null, null), $got['restored_after_sign_out'], 'nor after the session ended');
	pg_assert_same(array(null, null), $got['restored_other_application']);
}
