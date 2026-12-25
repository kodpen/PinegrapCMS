<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which applications an outgoing event is queued for and delivered
 * to (includes/api/outbound/webhooks.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

// The body of one function in the webhook source, for the checks that a
// path asks the pure helper.
function webhook_delivery_test_function_body($name)
{
	$source = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// An application whose key is past its expiry date is refused by the API
// (api_authenticate()), but it kept being queued for and sent every event
// its subscriptions listen to, as only its status was read.
function test_webhook_app_usable_follows_status_and_expiry()
{
	pg_assert_true(api_webhook_app_usable(array('status' => 'active', 'expires_at' => 0), 1000), 'active, no expiry');
	pg_assert_true(api_webhook_app_usable(array('status' => 'active', 'expires_at' => '1000'), 1000), 'expires this second: still usable, as the API answers');
	pg_assert_true(api_webhook_app_usable(array('status' => 'active', 'expires_at' => 2000), 1000), 'expires later');
	pg_assert_false(api_webhook_app_usable(array('status' => 'active', 'expires_at' => 999), 1000), 'expired');
	pg_assert_false(api_webhook_app_usable(array('status' => 'disabled', 'expires_at' => 0), 1000), 'switched off');
	pg_assert_false(api_webhook_app_usable(array('status' => 'revoked', 'expires_at' => 0), 1000), 'revoked');
	pg_assert_false(api_webhook_app_usable(array('status' => null, 'expires_at' => 0), 1000), 'application gone');
}

// "Owner unavailable" (api_app_state()): a key whose owner is disabled or
// deleted is sent nothing, as a switched-off one. A device or OAuth
// application calls as the person who signs in, so its owner is not asked.
function test_webhook_app_usable_follows_the_owner()
{
	$key = array('kind' => 'server', 'status' => 'active', 'expires_at' => 0, 'owner_username' => 'ayse', 'owner_disabled_at' => 0);

	pg_assert_true(api_webhook_app_usable($key, 1000), 'the owner signs in');
	pg_assert_false(api_webhook_app_usable(array('owner_disabled_at' => 900) + $key, 1000), 'the owner is disabled');
	pg_assert_false(api_webhook_app_usable(array('owner_username' => null) + $key, 1000), 'the owner was deleted');
	pg_assert_true(api_webhook_app_usable(array('kind' => 'device', 'owner_disabled_at' => 900) + $key, 1000), 'a device application');
	pg_assert_true(api_webhook_app_usable(array('id' => 4, 'kind' => 'oauth', 'owner_username' => null) + $key, 1000), 'an OAuth application');
}

function test_webhook_queue_and_delivery_ask_whether_the_app_is_usable()
{
	foreach (array('api_webhook_enqueue', 'api_webhook_deliver') as $name) {

		$body = webhook_delivery_test_function_body($name);

		// The queue asks it through api_webhook_hook_refusal().
		$asks = (strpos($body, 'api_webhook_hook_refusal(') !== false) ? webhook_delivery_test_function_body('api_webhook_hook_refusal') : $body;

		pg_assert_true(strpos($asks, 'api_webhook_app_usable(') !== false, $name . ' asks api_webhook_app_usable()');
		pg_assert_true(strpos($body, "api_app_state_columns('app_')") !== false, $name . ' reads what the state is told from');
		pg_assert_true(strpos($body, 'api_app_state_join()') !== false, $name . ' reads the owner');
	}
}

// A row is queued while its application holds the scope that reads the
// event's data. It used to be sent whatever the application held when it
// went out: a retry ladder runs for hours and rows held for a failing
// subscription wait a week for Send again, so an application whose
// permission was taken away in between was still sent that data.
function test_webhook_scope_lost()
{
	$map = array('order.created' => 'orders:read', 'customer.created' => 'customers:read');

	pg_assert_same('', api_webhook_scope_lost(array('orders:read', 'webhooks:manage'), 'order.created', $map), 'both held');
	pg_assert_same('', api_webhook_scope_lost(array('orders:write', 'webhooks:manage'), 'order.created', $map), 'the write gives the read');
	pg_assert_same('customers:read', api_webhook_scope_lost(array('orders:read', 'webhooks:manage'), 'customer.created', $map), 'scope taken away: named');
	pg_assert_same('webhooks:manage', api_webhook_scope_lost(array('orders:read'), 'order.created', $map), 'the subscription\'s own permission');
	pg_assert_same('webhooks:manage', api_webhook_scope_lost(null, 'order.created', $map), 'no scopes');
	pg_assert_same('', api_webhook_scope_lost(array('webhooks:manage'), 'webhook.test', $map), 'the test event carries no site data');
}

function test_webhook_deliver_asks_for_the_scope()
{
	pg_assert_true(strpos(webhook_delivery_test_function_body('api_webhook_deliver'), 'api_webhook_scope_lost(api_webhook_app_scopes(') !== false, 'api_webhook_deliver asks for the permissions in force');
}
