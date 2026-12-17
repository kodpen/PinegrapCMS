<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the push rows a team device or OAuth connection registered
 * (auth_selector 'api:<device id>'): the sender wakes one only while its
 * session can still call the site (pg_push_api_device_id(),
 * pg_push_api_device_wakeable() in includes/push.php), and POST
 * /push/subscribe takes away a replaced endpoint only when it is the
 * caller's own browser row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/push.php');

function api_devices_push_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1)));
}

function test_api_devices_push_selector_names_the_device()
{
	pg_assert_same(42, pg_push_api_device_id('api:42'));
	pg_assert_same(0, pg_push_api_device_id(''), 'a browser without remember me');
	pg_assert_same(0, pg_push_api_device_id('0123456789abcdef01234567'), 'a remember-me selector');
	pg_assert_same(0, pg_push_api_device_id('api:'));
	pg_assert_same(0, pg_push_api_device_id('api:0'));
	pg_assert_same(0, pg_push_api_device_id('api:4x'));
	pg_assert_same(0, pg_push_api_device_id(null));
}

function test_api_devices_push_live_device_is_woken()
{
	$now = 1766000000;

	pg_assert_true(pg_push_api_device_wakeable(array(
		'refresh_expires' => $now + 3600, 'app_status' => 'active', 'app_expires_at' => 0
	), $now));

	pg_assert_true(pg_push_api_device_wakeable(array(
		'refresh_expires' => $now + 3600, 'app_status' => 'active', 'app_expires_at' => $now + 60
	), $now), 'an application with a later expiry');
}

function test_api_devices_push_ended_device_is_not_woken()
{
	$now = 1766000000;

	pg_assert_false(pg_push_api_device_wakeable(null, $now), 'signed out: no row');
	pg_assert_false(pg_push_api_device_wakeable(array(
		'refresh_expires' => $now - 1, 'app_status' => 'active', 'app_expires_at' => 0
	), $now), 'refresh token ran out');
	pg_assert_false(pg_push_api_device_wakeable(array(
		'refresh_expires' => $now + 3600, 'app_status' => 'disabled', 'app_expires_at' => 0
	), $now), 'Team devices switched off');
	pg_assert_false(pg_push_api_device_wakeable(array(
		'refresh_expires' => $now + 3600, 'app_status' => 'active', 'app_expires_at' => $now - 1
	), $now), 'application expired');
	pg_assert_false(pg_push_api_device_wakeable(array(
		'refresh_expires' => $now + 3600, 'app_status' => null, 'app_expires_at' => null
	), $now), 'application deleted');
}

// The sender asks before it sends, for every row a device registered.
function test_api_devices_push_sender_asks_the_device_first()
{
	$notify = api_devices_push_test_source('pg_push_notify_user');

	pg_assert_contains('pg_push_api_device_id(', $notify);
	pg_assert_true(strpos($notify, 'pg_push_api_device_wakeable(') < strpos($notify, 'pg_push_send_to_subscription('), 'checked before the send');
	pg_assert_contains('auth_selector', api_devices_push_test_source('pg_push_subscriptions_for_user'));
}

// A replaced endpoint is somebody's browser address: only the caller's own
// browser row goes, as POST /push/unsubscribe already rules.
function test_api_devices_push_replaced_endpoint_is_the_callers_own()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/account.php');

	$subscribe = api_devices_push_test_source('api_push_subscribe');
	$replaced = substr($subscribe, strpos($subscribe, "'old_endpoint'"));
	$replaced = substr($replaced, 0, strpos($replaced, 'pg_push_subscription_save('));

	pg_assert_false(strpos($replaced, 'pg_push_subscription_delete(') !== false, 'no delete by the endpoint alone');
	pg_assert_contains("user_id = '\" . (int)\$app['owner']['id']", $replaced);
	pg_assert_contains("provider = ''", $replaced, 'a native row goes through the broker, not here');
}
