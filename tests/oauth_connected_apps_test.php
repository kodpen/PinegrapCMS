<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Connected applications screen says a connection may do
 * (pg_oauth_connection_scopes()): the scopes the API grants it today, not
 * the consent stored when it connected.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');

function oauth_connected_apps_test_app()
{
	return array('scopes' => json_encode(array('customers:write', 'forms:read')));
}

function oauth_connected_apps_test_owner($manage_contacts)
{
	return array(
		'id'               => 0,
		'role'             => 3,
		'manage_ecommerce' => false,
		'manage_contacts'  => $manage_contacts,
		'manage_forms'     => false
	);
}

// The consent, within the ceiling and the person's rights, as the API works
// it out on each request.
function test_oauth_connection_scopes_follow_the_persons_rights()
{
	$connection = array('scopes' => json_encode(array('customers:read')), 'access_scopes' => null);

	pg_assert_same(array('customers:read'),
		pg_oauth_connection_scopes(oauth_connected_apps_test_app(), oauth_connected_apps_test_owner(true), $connection),
		'the right is still held');

	pg_assert_same(array(),
		pg_oauth_connection_scopes(oauth_connected_apps_test_app(), oauth_connected_apps_test_owner(false), $connection),
		'the right was taken away: nothing is left');

	pg_assert_same(array(),
		pg_oauth_scope_lines(pg_oauth_connection_scopes(oauth_connected_apps_test_app(), oauth_connected_apps_test_owner(false), $connection)),
		'no line is drawn for a right taken away');
}

// The set the last refresh narrowed the token to applies as well.
function test_oauth_connection_scopes_keep_the_narrowed_set()
{
	$connection = array(
		'scopes'        => json_encode(array('customers:write')),
		'access_scopes' => json_encode(array('customers:read'))
	);

	pg_assert_same(array('customers:read'),
		pg_oauth_connection_scopes(oauth_connected_apps_test_app(), oauth_connected_apps_test_owner(true), $connection),
		'narrowed by the refresh');

	unset($connection['access_scopes']);

	pg_assert_same(array('customers:read', 'customers:write'),
		pg_oauth_connection_scopes(oauth_connected_apps_test_app(), oauth_connected_apps_test_owner(true), $connection),
		'no column before the upgrade: the consent applies');
}

// OAuth switched off, or an owner who can no longer sign in, may do nothing.
function test_oauth_connection_scopes_empty_without_app_or_owner()
{
	$connection = array('scopes' => json_encode(array('customers:read')), 'access_scopes' => null);

	pg_assert_same(array(), pg_oauth_connection_scopes(null, oauth_connected_apps_test_owner(true), $connection), 'no OAuth application');
	pg_assert_same(array(), pg_oauth_connection_scopes(oauth_connected_apps_test_app(), null, $connection), 'no owner');
}

// A connection the site keeps from working: its client turned off, its client
// gone, or OAuth switched off for the whole site. The card says so instead of
// "the permissions it was given were taken away".
function test_oauth_connection_turned_off_by_the_site()
{
	$on = array('status' => 'active');

	pg_assert_same(false, pg_oauth_connection_turned_off(oauth_connected_apps_test_app(), $on), 'client on, OAuth on');
	pg_assert_same(true, pg_oauth_connection_turned_off(oauth_connected_apps_test_app(), array('status' => 'disabled')), 'client turned off');
	pg_assert_same(true, pg_oauth_connection_turned_off(oauth_connected_apps_test_app(), array('status' => null)), 'client row gone');
	pg_assert_same(true, pg_oauth_connection_turned_off(null, $on), 'OAuth switched off for the site');
}
