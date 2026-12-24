<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Application Access's list and drawer helpers
 * (includes/api/app_access.php), that need no database: which OAuth
 * application the site serves and which rows it does not, the refusal of a
 * second active OAuth application, the per-application log query, and the
 * log's time label.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/app_access.php');
require_once(PG_FUNCTIONS_DIR . '/waf.php');

// The served OAuth application is the oldest active one, as pg_oauth_app()
// reads it; an expired oldest one means none is served, not the next.
function test_api_app_access_oauth_served_id()
{
	$now = 1800000000;

	$rows = array(
		array('id' => 9, 'kind' => 'oauth', 'status' => 'active', 'expires_at' => 0),
		array('id' => 4, 'kind' => 'oauth', 'status' => 'active', 'expires_at' => 0),
		array('id' => 2, 'kind' => 'oauth', 'status' => 'disabled', 'expires_at' => 0),
		array('id' => 1, 'kind' => 'server', 'status' => 'active', 'expires_at' => 0)
	);

	pg_assert_same(4, api_app_oauth_served_id($rows, $now), 'oldest active OAuth row');

	pg_assert_same(0, api_app_oauth_served_id(array(), $now), 'no rows');

	$rows[1]['expires_at'] = $now - 10;

	pg_assert_same(0, api_app_oauth_served_id($rows, $now), 'oldest active is expired: none served');

	$rows[1]['expires_at'] = $now + 10;

	pg_assert_same(4, api_app_oauth_served_id($rows, $now), 'not yet expired');
}

// Only an active OAuth row other than the served one is "not in use".
function test_api_app_access_oauth_unused()
{
	pg_assert_true(api_app_oauth_unused(array('id' => 9, 'kind' => 'oauth', 'status' => 'active'), 4), 'newer active row');
	pg_assert_false(api_app_oauth_unused(array('id' => 4, 'kind' => 'oauth', 'status' => 'active'), 4), 'the served row');
	pg_assert_false(api_app_oauth_unused(array('id' => 9, 'kind' => 'oauth', 'status' => 'disabled'), 4), 'a switched-off row');
	pg_assert_false(api_app_oauth_unused(array('id' => 9, 'kind' => 'server', 'status' => 'active'), 4), 'an application key');
	pg_assert_true(api_app_oauth_unused(array('id' => 9, 'kind' => 'oauth', 'status' => 'active'), 0), 'none served (the oldest expired)');
}

// A second OAuth application is refused while one is active, naming it.
function test_api_app_access_oauth_create_refusal()
{
	pg_assert_same('', api_app_oauth_create_refusal('server', 'erwer'), 'an application key is never refused');
	pg_assert_same('', api_app_oauth_create_refusal('device', 'erwer'), 'team devices are never refused here');
	pg_assert_same('', api_app_oauth_create_refusal('oauth', ''), 'no active OAuth application');

	$refusal = api_app_oauth_create_refusal('oauth', 'erwer <b>');

	pg_assert_contains('erwer &lt;b&gt;', $refusal, 'names the existing one, escaped');
	pg_assert_contains('change its scopes there', $refusal, 'says where to change the scopes');
}

// Every application gets its own bounded list from the index on
// (app_id, timestamp), and the errors list is that application's own errors.
function test_api_app_access_log_sql()
{
	pg_assert_same('', api_app_log_sql(array(), 15), 'no applications, no query');

	$sql = api_app_log_sql(array(3, '7', 0, 3), 15);

	pg_assert_same(4, substr_count($sql, '(SELECT '), 'two lists per distinct application, zero left out');
	pg_assert_same(3, substr_count($sql, 'UNION ALL'), 'one query');
	pg_assert_contains("WHERE app_id = '3' ORDER BY timestamp DESC, id DESC LIMIT 15", $sql, 'latest of application 3');
	pg_assert_contains("WHERE app_id = '7' AND status_code >= 400 ORDER BY timestamp DESC, id DESC LIMIT 15", $sql, 'latest errors of application 7');
	pg_assert_false(strpos($sql, 'app_id > 0') !== false, 'no site-wide window');
}

// Grouping keeps each application's two lists apart.
function test_api_app_access_log_group()
{
	$rows = array(
		array('app_id' => 3, 'list' => 'all', 'method' => 'GET', 'path' => '/meta', 'status_code' => 200, 'error_code' => '', 'duration_ms' => 5, 'timestamp' => 100),
		array('app_id' => 3, 'list' => 'errors', 'method' => 'GET', 'path' => '/x', 'status_code' => 403, 'error_code' => 'forbidden', 'duration_ms' => 2, 'timestamp' => 90),
		array('app_id' => 7, 'list' => 'all', 'method' => 'POST', 'path' => '/y', 'status_code' => 201, 'error_code' => '', 'duration_ms' => 9, 'timestamp' => 80)
	);

	$grouped = api_app_log_group($rows, function ($timestamp) { return 't' . $timestamp; });

	pg_assert_same(1, count($grouped[3]['all']), 'application 3 latest');
	pg_assert_same(1, count($grouped[3]['errors']), 'application 3 errors');
	pg_assert_same(403, $grouped[3]['errors'][0]['status'], 'error status');
	pg_assert_same('t100', $grouped[3]['all'][0]['time'], 'time label from the callback');
	pg_assert_same(array(), $grouped[7]['errors'], 'application 7 has no errors list rows');
}

// A request from today shows the time; an older one the date as well, with
// the year only when it is not this year's.
function test_api_app_access_log_time_type()
{
	$now = mktime(10, 0, 0, 10, 31, 2026);

	pg_assert_same(array('type' => 'time', 'year' => false), api_app_log_time_type(mktime(0, 5, 0, 10, 31, 2026), $now), 'today');
	pg_assert_same(array('type' => '', 'year' => false), api_app_log_time_type(mktime(23, 50, 0, 10, 30, 2026), $now), 'yesterday');
	pg_assert_same(array('type' => '', 'year' => true), api_app_log_time_type(mktime(12, 0, 0, 12, 31, 2025), $now), 'last year');
}

// The day is told in the zone the label is printed in: a person whose own
// zone is behind the site's saw a call made late yesterday (their time) as
// a time alone, read as today's.
function test_api_app_access_log_time_type_in_the_label_zone()
{
	$now = gmmktime(10, 0, 0, 11, 26, 2026);
	$late_yesterday = gmmktime(2, 0, 0, 11, 26, 2026);

	pg_assert_same(array('type' => 'time', 'year' => false), api_app_log_time_type($late_yesterday, $now, 'Europe/Istanbul'), 'today in Istanbul');
	pg_assert_same(array('type' => '', 'year' => false), api_app_log_time_type($late_yesterday, $now, 'America/New_York'), 'yesterday in New York');
	pg_assert_same(array('type' => '', 'year' => true), api_app_log_time_type(gmmktime(3, 0, 0, 1, 1, 2027), gmmktime(6, 0, 0, 1, 1, 2027), 'America/New_York'), 'last year in New York');
}

// Application Access reads its log per application and refuses a second
// active OAuth application before api_app_create() runs.
function test_api_app_access_screen_wiring()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_false(strpos($screen, 'LIMIT 300') !== false, 'no site-wide 300-row window');
	pg_assert_contains('api_app_log_sql(', $screen, 'per-application log query');
	pg_assert_contains('current.log_errors', $screen, 'Errors only reads the errors list');
	pg_assert_true(strpos($screen, 'api_app_oauth_create_refusal(') < strpos($screen, '$made = api_app_create('), 'refused before the row is made');
	pg_assert_contains('api_app_oauth_unused(', $screen, 'an unused OAuth row is marked');
}

// The drawer's text fields are refused when longer than their api_apps
// column (name 190, description 500, ip_allowlist 500): the non-strict
// session would cut them in silence, and an allow list cut inside its last
// range (10.0.0.0/16 -> 10.0.0.0/1) admits half of IPv4.
function test_api_app_access_text_too_long()
{
	$list = str_repeat('192.168.100.200, ', 30) . '10.0.0.0/16';

	pg_assert_true(strlen($list) > 500, 'the list is longer than the column');
	pg_assert_same('ip_allowlist', api_app_text_too_long(array('name' => 'Shop', 'ip_allowlist' => $list)), 'long allow list refused');
	pg_assert_same('', api_app_text_too_long(array('name' => str_repeat('ş', 190), 'description' => str_repeat('a', 500), 'ip_allowlist' => substr($list, 0, 500))), 'at the limit, counted in characters');
	pg_assert_same('name', api_app_text_too_long(array('name' => str_repeat('a', 191))), 'long name refused');
	pg_assert_same('description', api_app_text_too_long(array('description' => str_repeat('a', 501))), 'long description refused');
	pg_assert_same('', api_app_text_too_long(array('other' => str_repeat('a', 900))), 'unknown fields are not measured');
}

// The update refuses a too-long field before the row is written.
function test_api_app_access_update_checks_length()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');

	$check = strpos($screen, 'api_app_text_too_long(');

	pg_assert_true($check !== false, 'update measures its text fields');
	pg_assert_true($check < strpos($screen, 'db("UPDATE api_apps SET'), 'measured before the row is written');
}

// An allow list entry that is no address, range or wildcard is named; it
// would match nothing and so refuse every call made with the key.
function test_api_app_access_ip_allowlist_bad()
{
	pg_assert_same('', api_app_ip_allowlist_bad(''), 'empty list admits everyone');
	pg_assert_same('', api_app_ip_allowlist_bad("1.2.3.4, 10.0.0.0/8; 192.168.1.*\n2001:db8::/32"), 'addresses, ranges and wildcards');
	pg_assert_same('pg-test', api_app_ip_allowlist_bad('pg-test, 1.2.3.4/33'), 'the first bad entry');
	pg_assert_same('1.2.3.4/33', api_app_ip_allowlist_bad('1.2.3.4, 1.2.3.4/33'), 'a prefix too long for IPv4');
	pg_assert_same('', api_app_ip_allowlist_bad(array('1.2.3.4')), 'a list is not judged here');
	pg_assert_same(array('pg-test', '1.2.3.4/33'), api_app_ip_allowlist_bad_all('pg-test, 1.2.3.4, 1.2.3.4/33'), 'every bad entry, in order');
	pg_assert_same(array(), api_app_ip_allowlist_bad_all('1.2.3.4'), 'a good list: none');
	pg_assert_same(array(), api_app_ip_allowlist_bad_all(array('x')), 'a list is not judged here either');
}

// An empty rate box keeps the stored limit; anything outside 1-6000 or not a
// whole number is refused, never stored as 1 a minute.
function test_api_app_access_rate_limit_in()
{
	pg_assert_same(null, api_app_rate_limit_in(''), 'empty keeps the stored value');
	pg_assert_same(null, api_app_rate_limit_in(' '), 'blank keeps the stored value');
	pg_assert_same(120, api_app_rate_limit_in(' 120 '));
	pg_assert_same(6000, api_app_rate_limit_in('6000'));

	foreach (array('0', '6001', '12,50', '-5', 'abc', '1e3') as $text) {
		pg_assert_same(false, api_app_rate_limit_in($text), 'refused: ' . $text);
	}

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_true(strpos($screen, 'api_app_rate_limit_in(') < strpos($screen, 'db("UPDATE api_apps SET'), 'checked before the row is written');
	pg_assert_same(false, strpos($screen, 'if ($rate < 1) { $rate = 1; }'), 'no silent clamp to 1');
}

// The state a row shows. A key whose owner is disabled or deleted is
// refused on every call (401, 403 owner_unavailable), so it is not listed
// as Active; a device or OAuth application calls as the person who signs
// in, so its owner does not matter.
function test_api_app_access_state()
{
	$now = 1800000000;

	$key = array('id' => 3, 'kind' => 'server', 'status' => 'active', 'expires_at' => 0, 'owner_username' => 'ayse', 'owner_disabled_at' => 0);

	pg_assert_same('on', api_app_state($key, $now, 0), 'an active key');
	pg_assert_same('off', api_app_state(array_merge($key, array('status' => 'disabled')), $now, 0), 'a switched-off key');
	pg_assert_same('expired', api_app_state(array_merge($key, array('expires_at' => $now - 1)), $now, 0), 'an expired key');
	pg_assert_same('on', api_app_state(array_merge($key, array('expires_at' => $now + 60)), $now, 0), 'not yet expired');

	pg_assert_same('owner', api_app_state(array_merge($key, array('owner_disabled_at' => $now - 5)), $now, 0), 'the owner is disabled');
	pg_assert_same('owner', api_app_state(array_merge($key, array('owner_username' => null)), $now, 0), 'the owner was deleted');
	pg_assert_same('on', api_app_state(array('id' => 3, 'kind' => 'server', 'status' => 'active', 'expires_at' => 0, 'owner_username' => 'ayse'), $now, 0), 'no disabled column yet');
	pg_assert_same('off', api_app_state(array_merge($key, array('status' => 'disabled', 'owner_username' => null)), $now, 0), 'switched off says so first');
	pg_assert_same('expired', api_app_state(array_merge($key, array('expires_at' => $now - 1, 'owner_disabled_at' => 1)), $now, 0), 'expired says so first');

	$device = array_merge($key, array('kind' => 'device', 'owner_disabled_at' => 1));
	pg_assert_same('on', api_app_state($device, $now, 0), 'a device application calls as who signs in');

	$oauth = array_merge($key, array('id' => 9, 'kind' => 'oauth', 'owner_username' => null));
	pg_assert_same('on', api_app_state($oauth, $now, 9), 'the served OAuth application');
	pg_assert_same('unused', api_app_state($oauth, $now, 4), 'an OAuth application not served');
}

// Why nothing leaves the site for a subscription: the dispatcher's own rule
// (api_webhook_app_usable()) with its reason. The screen read only the
// status, so a subscription of an expired application read "Active" while
// nothing was sent to it.
function test_api_app_access_hooks_blocked()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

	$now = 1800000000;

	$cases = array(
		array(null, 'gone'),
		array(array('status' => 'active', 'expires_at' => 0), ''),
		array(array('status' => 'active', 'expires_at' => $now), ''),
		array(array('status' => 'active', 'expires_at' => $now + 60), ''),
		array(array('status' => 'active', 'expires_at' => $now - 1), 'expired'),
		array(array('status' => 'disabled', 'expires_at' => 0), 'off'),
		array(array('status' => 'disabled', 'expires_at' => $now - 1), 'expired'),
		array(array('status' => 'revoked', 'expires_at' => '0'), 'off'),
		array(array('status' => 'active', 'expires_at' => 0, 'kind' => 'server', 'owner_username' => 'ayse', 'owner_disabled_at' => 5), 'owner'),
		array(array('status' => 'active', 'expires_at' => 0, 'kind' => 'server', 'owner_username' => null), 'owner'),
		array(array('status' => 'disabled', 'expires_at' => 0, 'kind' => 'server', 'owner_username' => null), 'off'),
		array(array('id' => 9, 'status' => 'active', 'expires_at' => 0, 'kind' => 'oauth', 'owner_username' => null), '')
	);

	foreach ($cases as $i => $case) {

		$reason = api_app_hooks_blocked($case[0], $now);

		pg_assert_same($case[1], $reason, 'case ' . $i);

		$usable = is_array($case[0]) && api_webhook_app_usable($case[0], $now);

		pg_assert_same($usable, ($reason === ''), 'case ' . $i . ' agrees with the dispatcher');
	}
}

// The columns the state is told from are read by every query that asks it:
// one left out would read as an available owner.
function test_api_app_access_state_columns()
{
	$columns = api_app_state_columns('app_');

	foreach (array('app_status', 'app_expires_at', 'app_kind', 'app_owner_username', 'app_owner_disabled_at') as $name) {
		pg_assert_contains(' AS ' . $name, $columns);
	}

	pg_assert_contains('LEFT JOIN user ON', api_app_state_join(), 'an application without an owner row is kept');
	pg_assert_same(
		array('status' => 'active', 'expires_at' => '0', 'kind' => 'server', 'owner_username' => null, 'owner_disabled_at' => null),
		api_app_state_row(array('id' => 7, 'status' => 'failing', 'app_status' => 'active', 'app_expires_at' => '0', 'app_kind' => 'server', 'app_owner_username' => null, 'app_owner_disabled_at' => null), 'app_')
	);

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_same(2, substr_count($screen, 'api_app_state_join()'), 'the refusal of Send again and the site-wide card read the owner');

	foreach (array('messages', 'app_commands', 'app_handles') as $file) {
		pg_assert_contains('api_app_state_join()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'), $file . ' reads the owner');
	}
}

// The body of one POST branch of api_settings.php, from its action test to
// the next one.
function api_app_access_test_branch($action)
{
	$source = (string)file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');

	$start = strpos($source, "\$action === '" . $action . "'");

	if ($start === false) {
		return '';
	}

	$tail = substr($source, $start + 1);

	return preg_match('/\} elseif \((in_array\()?\$action\b/', $tail, $next, PREG_OFFSET_CAPTURE)
		? substr($source, $start, $next[0][1] + 1)
		: substr($source, $start);
}

// Send again and Send a sample promise a delivery: the dispatcher deleted
// what they queued while the application was switched off or expired, so
// Send again threw the held events away. Both are refused by name.
function test_api_app_access_retry_and_sample_ask_whether_delivered()
{
	foreach (array('webhook_retry', 'webhook_sample') as $action) {

		$body = api_app_access_test_branch($action);

		pg_assert_true($body !== '', $action . ' branch found');
		pg_assert_true(strpos($body, 'api_settings_hooks_blocked(') !== false, $action . ' asks api_settings_hooks_blocked()');
	}
}

// The Webhooks tile on System Status is cached for ten minutes; every branch
// that changes or removes a subscription clears it.
function test_api_app_access_hook_writes_forget_system_status()
{
	foreach (array('webhook_status', 'webhook_retry', 'webhook_delete', 'webhook_create', 'delete') as $action) {

		$body = api_app_access_test_branch($action);

		pg_assert_true(strpos($body, 'pg_system_status_forget()') !== false, $action . ' clears the System Status cache');
	}
}
