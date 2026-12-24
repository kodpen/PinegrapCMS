<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for device sessions (includes/api/devices.php): the scope adjustments
 * on top of a device's ceiling (api_device_scopes_adjust()), and the pair a
 * device refresh token is exchanged for (api_device_token_next()): the same
 * token always gives the same pair, so exchanges that run together agree on it.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/devices.php');

// Four exchanges of one refresh token, arriving together, hand out one pair:
// whichever answer the app keeps is the pair on the row.
function test_api_devices_same_refresh_token_gives_the_same_pair()
{
	$key = 'k-0123456789abcdef';
	$token = 'pgrt_' . str_repeat('ab', 24);

	pg_assert_same(api_device_token_next('refresh', $token, $key), api_device_token_next('refresh', $token, $key), 'refresh');
	pg_assert_same(api_device_token_next('access', $token, $key), api_device_token_next('access', $token, $key), 'access');
	pg_assert_same(api_device_token_next('refresh', $token, $key), api_device_token_next('refresh', ' ' . $token . "\n", $key), 'read trimmed, as its hash is');
}

// The derived tokens look like fresh ones: the prefix names the kind, then 48
// hex digits.
function test_api_devices_next_token_has_the_shape_of_a_fresh_one()
{
	$token = 'pgrt_' . str_repeat('01', 24);

	$refresh = api_device_token_next('refresh', $token, 'k');
	$access = api_device_token_next('access', $token, 'k');

	pg_assert_true((bool)preg_match('/^pgrt_[0-9a-f]{48}$/', $refresh), 'refresh: ' . $refresh);
	pg_assert_true((bool)preg_match('/^pgat_[0-9a-f]{48}$/', $access), 'access: ' . $access);
	pg_assert_same(strlen(api_device_token_new('refresh')), strlen($refresh), 'same length as a fresh refresh token');
	pg_assert_same(strlen(api_device_token_new('access')), strlen($access), 'same length as a fresh access token');
}

// The two tokens of a pair differ, the next token differs from the one
// presented, and another token or another site key gives another pair.
function test_api_devices_next_token_depends_on_kind_token_and_key()
{
	$token = 'pgrt_' . str_repeat('cd', 24);

	$refresh = api_device_token_next('refresh', $token, 'k1');

	pg_assert_true(substr($refresh, 5) !== substr(api_device_token_next('access', $token, 'k1'), 5), 'access and refresh of one pair');
	pg_assert_true($refresh !== $token, 'not the token presented');
	pg_assert_true($refresh !== api_device_token_next('refresh', 'pgrt_' . str_repeat('ce', 24), 'k1'), 'another token');
	pg_assert_true($refresh !== api_device_token_next('refresh', $token, 'k2'), 'another site key');
	pg_assert_true(api_device_token_next('refresh', $refresh, 'k1') !== $refresh, 'the next exchange moves on');
}

// A device session's scope adjustments (api_device_scopes_adjust()): never
// webhooks:manage, always the person's own account, and with workspace:write
// the mail and personal plans scopes, each within the owner's rights.
function test_api_devices_scopes_adjust_adds_workspace_scopes_with_write()
{
	$owner = array('workspace:read', 'workspace:write', 'workspace:mail_send', 'workspace:personal_plans', 'account:read', 'account:write', 'meta:read');

	pg_assert_same(
		array('account:read', 'account:write', 'meta:read', 'workspace:mail_send', 'workspace:personal_plans', 'workspace:read', 'workspace:write'),
		api_device_scopes_adjust(array('workspace:write', 'workspace:read', 'meta:read', 'webhooks:manage'), $owner),
		'write brings mail and personal plans; webhooks:manage is removed'
	);

	pg_assert_same(
		array('account:read', 'account:write', 'meta:read', 'workspace:read'),
		api_device_scopes_adjust(array('workspace:read', 'meta:read'), $owner),
		'read alone brings neither'
	);
}

function test_api_devices_scopes_adjust_stays_within_the_owner_rights()
{
	pg_assert_same(
		array('account:read', 'account:write', 'workspace:write'),
		api_device_scopes_adjust(array('workspace:write'), array('workspace:write', 'account:read', 'account:write')),
		'an owner without the two scopes gets neither'
	);

	pg_assert_same(
		array('account:read', 'account:write', 'workspace:personal_plans', 'workspace:write'),
		api_device_scopes_adjust(array('workspace:write', 'workspace:personal_plans'), array('workspace:write', 'workspace:personal_plans')),
		'a scope already held is not listed twice'
	);
}

// The rule for "the site's device application" when no key is named: active
// and not past expires_at, so an older expired application does not hide a
// newer usable one (the switch counts the newer one as on).
function test_api_devices_usable_app_where_skips_expired()
{
	$where = api_device_app_usable_where(1800000000);

	pg_assert_contains("status = 'active'", $where, 'active');
	pg_assert_contains('expires_at <= 0', $where, 'no expiry passes');
	pg_assert_contains('expires_at >= 1800000000', $where, 'not yet expired passes');
	pg_assert_same($where, api_device_app_usable_where('1800000000abc'), 'time is cast to an integer');
}

// Sign-in without a key (and with it the discovery document) and pairing read
// the same rule, so all three agree on one application.
function test_api_devices_sign_in_and_pairing_share_the_usable_rule()
{
	$sources = array(
		'api_device_app' => pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/devices.php'),
		'api_pairing_device_app' => pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/pairing.php'),
	);

	foreach ($sources as $function => $source) {
		$start = strpos($source, 'function ' . $function . '(');
		pg_assert_true($start !== false, $function . ' found');
		$end = strpos($source, "\n}\n", $start);
		$body = substr($source, $start, $end - $start);
		pg_assert_contains('api_device_app_usable_where(', $body, $function . ' uses the shared rule');
	}

	$discovery = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/discovery.php');
	pg_assert_contains("api_device_app('')", $discovery, 'discovery reads api_device_app()');
}

// Ending a person's devices also removes the OAuth codes they were issued and
// that no token request has exchanged yet, so a code handed out just before
// cannot open a new connection afterwards. Exchanged codes stay: the token
// endpoint reads them to recognise one that is presented again.
function test_api_devices_revoke_user_forgets_pending_oauth_codes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');

	pg_assert_same("DELETE FROM oauth_codes WHERE user_id = '42' AND used_timestamp = 0",
		pg_oauth_codes_forget_user_sql(42), 'only the codes of that person not yet exchanged');
	pg_assert_same("DELETE FROM oauth_codes WHERE user_id = '7' AND used_timestamp = 0",
		pg_oauth_codes_forget_user_sql('7abc'), 'the id is read as a number');
	pg_assert_same('', pg_oauth_codes_forget_user_sql(0), 'no statement without a person');
	pg_assert_same('', pg_oauth_codes_forget_user_sql(-3), 'no statement for a negative id');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/devices.php');
	$start = strpos($source, 'function api_devices_revoke_user(');
	pg_assert_true($start !== false, 'api_devices_revoke_user found');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_contains('pg_oauth_codes_forget_user(', $body, 'ending every device forgets the pending codes');
	pg_assert_true(strpos($body, 'pg_oauth_codes_forget_user(') < strpos($body, 'api_devices_ready()'),
		'before the early return for a site without the device table');
}

// Who may hold a team device's session: a right of the panel, or a folder
// they may edit.
function test_api_devices_account_needs_a_right_of_the_panel()
{
	$own = array('account:read', 'account:write', 'meta:read', 'content_review:read', 'content_review:write');

	pg_assert_false(api_device_rights_suffice($own, 3, false), 'a member');
	pg_assert_false(api_device_rights_suffice(array(), 3, false));
	pg_assert_true(api_device_rights_suffice($own, 3, true), 'a user who may edit a folder, with no other right');
	pg_assert_true(api_device_rights_suffice(array_merge($own, array('forms:read')), 3, false), 'a user with a right of their own');

	foreach (array(0, 1, 2) as $role) {
		pg_assert_true(api_device_rights_suffice($own, $role, false), 'role ' . $role);
	}

	pg_assert_false(api_device_rights_suffice($own, 4, true), 'no role of the panel');
	pg_assert_false(api_device_rights_suffice($own, -1, true));
}

// The folders are read only for a user nothing else speaks for, by the
// function the content review rule reads, and once a request.
function test_api_devices_account_reads_folders_last_and_once()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/devices.php');
	$start = strpos($source, 'function api_device_account_has_rights(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	$first = strpos($body, 'api_device_rights_suffice($scopes, $role, false)');
	$role = strpos($body, 'if ($role !== 3)');
	$read = strpos($body, 'get_folders_that_user_has_access_to(');

	pg_assert_true(($first !== false) && ($role !== false) && ($read !== false) && ($first < $role) && ($role < $read), 'the folders come last');
	pg_assert_contains('static $edits = array();', $body, 'once a request');
}
