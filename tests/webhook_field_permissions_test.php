<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a field of an event that needs a permission beside the event's
 * own goes out empty without it (api_webhook_event_field_scopes() in
 * includes/api/outbound/webhook_permissions.php): when the event is queued
 * and when a waiting one is sent. The flows get the event as it happened.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');

// Every row names a field the event has, whose description names the
// permission, and a permission other than the event's own.
function test_webhook_field_permissions_map_matches_the_catalogue()
{
	$payloads = api_webhook_event_payloads();
	$own = api_webhook_core_event_scopes();

	foreach (api_webhook_event_field_scopes() as $event => $fields) {
		foreach ($fields as $field => $scope) {
			pg_assert_true(isset($payloads[$event]['fields'][$field]), $event . ' has ' . $field);
			pg_assert_same('string', $payloads[$event]['fields'][$field][0], $field . ' is a text, so it can be empty');
			pg_assert_contains($scope, $payloads[$event]['fields'][$field][1], $event . ' says what ' . $field . ' needs');
			pg_assert_true($own[$event] !== $scope, $event . ' asks for more than its own permission');
		}
	}
}

// Every store credit event of the catalogue that carries a name is in the map.
function test_webhook_field_permissions_cover_the_credit_events()
{
	$map = api_webhook_event_field_scopes();

	foreach (api_webhook_event_payloads() as $event => $payload) {
		if ((strpos($event, 'credit.') === 0) && isset($payload['fields']['name'])) {
			pg_assert_same('customers:read', $map[$event]['name'] ?? '', $event);
		}
	}

	pg_assert_same(3, count($map), 'the events with such a field');
}

function test_webhook_field_permissions_data_by_what_is_held()
{
	$map = api_webhook_event_field_scopes();
	$data = array('id' => 92, 'customer_id' => 884, 'name' => 'Ayşe Demir');
	$empty = array_merge($data, array('name' => ''));

	foreach (array('credit.issued', 'credit.used', 'credit.expired') as $event) {
		pg_assert_same($empty, api_webhook_data_as_held($data, array('gift_cards:read'), $event, $map), $event . ' without');
		pg_assert_same($data, api_webhook_data_as_held($data, array('gift_cards:read', 'customers:read'), $event, $map), $event . ' with');
		pg_assert_same($data, api_webhook_data_as_held($data, array('gift_cards:read', 'customers:write'), $event, $map), $event . ' with the write');
	}

	pg_assert_same($data, api_webhook_data_as_held($data, array(), 'product.created', $map), 'an event outside the map');
	pg_assert_same(array('id' => 1), api_webhook_data_as_held(array('id' => 1), array(), 'credit.issued', $map), 'no field is added');
}

// A waiting body: changed only where a field has to go empty.
function test_webhook_field_permissions_waiting_body()
{
	$map = api_webhook_event_field_scopes();
	$body = '{"event":"credit.issued","created_at":"2027-01-01T00:00:00Z","data":{"id":92,"more":{},"name":"Ayşe Demir"},"test":true}';
	$held = array('gift_cards:read');

	$told = api_webhook_body_as_held($body, $held, 'credit.issued', $map);

	pg_assert_same(str_replace('"Ayşe Demir"', '""', $body), $told, 'the name alone, an empty object stays one');
	pg_assert_same($told, api_webhook_body_as_held($told, $held, 'credit.issued', $map), 'an empty one is left as it is');
	pg_assert_same($body, api_webhook_body_as_held($body, array('customers:read'), 'credit.issued', $map), 'with the permission byte for byte');
	pg_assert_same($body, api_webhook_body_as_held($body, $held, 'product.created', $map), 'another event byte for byte');
	pg_assert_same('{}', api_webhook_body_as_held('{}', $held, 'credit.issued', $map), 'a body without data');
}

// The real queueing, in a process of its own (helpers/webhook_owner_run.php).
function test_webhook_field_permissions_queue_writes_what_is_held()
{
	foreach (array('' => '', 'customers:read' => 'Ayşe Demir', 'customers:write' => 'Ayşe Demir') as $more => $name) {
		$ask = array(
			'role' => 1, 'manages_shop' => true, 'shop' => true, 'kind' => 'server', 'told' => false,
			'scopes' => array_values(array_filter(array('gift_cards:read', 'webhooks:manage', $more))),
			'events' => array('credit.issued'), 'announce' => array('credit.issued'), 'waiting' => '',
			'data' => array('id' => 92, 'customer_id' => 884, 'name' => 'Ayşe Demir')
		);

		$lines = array();

		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/webhook_owner_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1', $lines);

		$run = json_decode(implode("\n", $lines), true);

		pg_assert_same($name, $run['bodies'][0]['data']['name'] ?? null, 'name with "' . $more . '": ' . implode("\n", $lines));
		pg_assert_same(884, $run['bodies'][0]['data']['customer_id'] ?? null, 'the customer\'s number stays');
	}
}

// Sent as it is held now, and signed over the same body.
function test_webhook_field_permissions_asked_when_sent()
{
	$source = pg_test_function_source('api_webhook_deliver');

	$cut = strpos($source, '$body = api_webhook_body_as_held(');
	$signed = strpos($source, 'api_webhook_delivery_headers(');

	pg_assert_true(($cut !== false) && ($signed !== false) && ($cut < $signed), 'before the signature');
	pg_assert_contains("api_http_post(\$hook['url'], \$body, \$headers", $source, 'the signed body is the one sent');
}
