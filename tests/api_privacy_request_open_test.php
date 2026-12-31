<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for POST /privacy/requests (includes/api/resources/privacy.php): an
 * application opens an erasure request that a person decides in the Privacy
 * centre. The row and who is told, a request already open, what is refused, a
 * rehearsal, the scope and who may hold it, and the words of such a request.
 * The handler runs over SQLite in tests/helpers/api_privacy_request_run.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

function _api_privacy_request_open_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/api_privacy_request_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = ((count($parts) === 2) && (trim($parts[0]) === '')) ? json_decode($parts[1], true) : null;

		if (!is_array($result)) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function _api_privacy_request_open_route()
{
	foreach (api_schema() as $route) {
		if ($route['id'] === 'privacy.requests.create') {
			return $route;
		}
	}

	return null;
}

function test_api_privacy_request_open_writes_one_row()
{
	$run = _api_privacy_request_open_run();
	$row = $run['row'];

	pg_assert_same(201, $run['opened'][0]);
	pg_assert_same(array('erasure', 'open', 'api', 'dora@example.com', 'Dora Muster', 'Please erase me.'), array($row['kind'], $row['status'], $row['source'], $row['email'], $row['name'], $row['message']));
	pg_assert_same(array(0, 0, 0, 0), array((int) $row['verified_at'], (int) $row['created_by'], (int) $row['assigned_user_id'], (int) $row['closed_at']), 'nobody checked who asks');
	pg_assert_same(41, (int) $row['contact_id'], 'tied to the contact of the address');
	pg_assert_same(array($run['day'], $run['day'] + 30 * 86400), array((int) $row['received_at'], (int) $row['due_at']), 'the 30 days start on the day it came');

	$answer = $run['opened'][1];
	pg_assert_same(array(1, 'erasure', 'open', 'api', null, 'dora@example.com', 27), array($answer['id'], $answer['kind'], $answer['status'], $answer['source'], $answer['verified_at'], $answer['email'], $answer['days_left']));
	pg_assert_true(!array_key_exists('message', $answer) && !array_key_exists('answer', $answer), 'no text in the answer');

	pg_assert_same(201, $run['short'][0]);
	pg_assert_same(array($run['now'], $run['now'] + 30 * 86400), array((int) $run['short row']['received_at'], (int) $run['short row']['due_at']), 'without a day they start now');
}

// One audit line without the person and one bell line; no mail to anybody.
function test_api_privacy_request_open_tells_staff_once()
{
	$run = _api_privacy_request_open_run();

	pg_assert_same(array('audit', 'bell'), array_column($run['told'], 0), 'no mail leaves');
	pg_assert_same(array('audit', 'create', 'privacy_request', 1), array_slice($run['told'][0], 0, 4));
	pg_assert_true(strpos(json_encode($run['told'][0]), 'ora') === false, 'the line names no person');
	pg_assert_same(array('bell', 'privacy_request', '1', 'api', 'system'), $run['told'][1]);
}

function test_api_privacy_request_open_a_rehearsal_writes_nothing()
{
	$run = _api_privacy_request_open_run();

	pg_assert_same(array('dry run', 'created', 'privacy_request'), array_slice($run['rehearsed'][0], 0, 3));
	pg_assert_same(array(0, array()), array($run['rehearsed'][1], $run['rehearsed'][2]));
	pg_assert_same(array(200, 1, array()), $run['again rehearsed'], 'an open request is answered as the call answers it');
}

function test_api_privacy_request_open_answers_the_open_one()
{
	$run = _api_privacy_request_open_run();

	pg_assert_same(array(200, 1), array($run['again'][0][0], $run['again'][0][1]['id']));
	pg_assert_same(array(1, array()), array($run['again'][1], $run['again'][2]), 'nothing written, nobody told');

	foreach (array('form', 'account', 'staff', 'marketplace') as $source) {
		pg_assert_same(array(200, 1, 1, 0), $run['on file'][$source], $source);
	}

	foreach (array('other kind', 'answered', 'unproven', 'other') as $name) {
		pg_assert_same(array(201, 2, 2, 2), $run['on file'][$name], $name . ' is not in the way');
	}

	pg_assert_same(200, $run['held'][0]);
	pg_assert_true(strpos(json_encode($run['held']), 'ora') === false, 'an erasure under way names no person');

	pg_assert_same(array(200, 1, array()), $run['meanwhile'], 'two calls side by side open one');
	pg_assert_same(array(array(503, 'service_unavailable', null), 0, array()), $run['busy']);
}

function test_api_privacy_request_open_refusals()
{
	$run = _api_privacy_request_open_run();
	$fields = array('other kind' => 'kind', 'no address' => 'email', 'blank' => 'email', 'no mail' => 'email', 'future' => 'received_on', 'no day' => 'received_on', 'before 1970' => 'received_on');

	foreach ($fields as $name => $field) {
		foreach ($run['refused'][$name] as $said) {
			pg_assert_same(array(array(422, 'validation_failed', $field), 0, array()), $said, $name);
		}
	}

	pg_assert_same(array(array(503, 'service_unavailable', null), array()), $run['no table']);
}

function test_api_privacy_request_open_route()
{
	$route = _api_privacy_request_open_route();
	pg_assert_true(is_array($route), 'declared');
	pg_assert_same(array('POST', '/privacy/requests', 'privacy:write', 'api_privacy_request_open', true, 'PrivacyRequest', array(201, 200)),
		array($route['method'], $route['path'], $route['scope'], $route['handler'], $route['dry_run'], $route['returns'], $route['status']));

	$params = array_column($route['params'], null, 'name');
	pg_assert_same(array('email', 'name', 'message', 'received_on', 'kind'), array_keys($params));
	pg_assert_same(true, $params['email']['required']);
	pg_assert_same(array('erasure'), $params['kind']['values'], 'another kind is refused on the field');
	pg_assert_same(array(100, 100, 10000, 10), array($params['email']['max_length'], $params['name']['max_length'], $params['message']['max_length'], $params['received_on']['max_length']));
	pg_assert_contains('erases nothing', $route['description']);

	foreach (api_schema() as $other) {
		if ($other['id'] === 'customers.delete') {
			pg_assert_contains('POST /privacy/requests', $other['description'], 'the road for an erasure request');
		}
	}
}

// Manager and up may hand it on, and only an administrator's tick gives it:
// it is on no assistant's or plugin's key and in no preset of the consent
// screen.
function test_api_privacy_request_open_scope()
{
	$groups = api_scope_groups();
	pg_assert_same('privacy:write', $groups['privacy']['write']);

	foreach (array(0 => true, 1 => true, 2 => true, 3 => false) as $role => $offered) {
		$owner = array('role' => $role, 'manage_ecommerce' => true, 'manage_contacts' => true, 'manage_forms' => true);
		$scopes = api_effective_scopes(array('privacy:write'), $owner);
		pg_assert_same($offered, api_has_scope($scopes, 'privacy:write'), 'role ' . $role . ' (without it: 403)');
	}

	pg_assert_false(in_array('privacy:write', api_plugin_writes(), true), 'plugin writes');
	pg_assert_false(in_array('privacy:write', api_plugin_scopes($groups), true), 'plugin');
	pg_assert_false(in_array('privacy:write', api_assistant_scopes($groups, api_assistant_scopes_left_out()), true), 'assistant');

	require_once(PG_FUNCTIONS_DIR . '/includes/oauth/rules.php');

	foreach (pg_oauth_consent_presets($groups, api_assistant_scopes($groups, api_assistant_scopes_left_out())) as $key => $preset) {
		pg_assert_false(in_array('privacy:write', $preset['scopes'], true), 'preset ' . $key);
	}
}

// How the panel words it: never as an address that was proven.
function test_api_privacy_request_open_words()
{
	pg_assert_same(lang('Application'), pg_privacy_request_labels()['sources']['api']);
	pg_assert_same(lang('Sent by an application, not proven'), pg_privacy_request_source_text('api', 'address'));
	pg_assert_same(lang('An application sent this request. Nobody here checked who asks: check before you answer.'), pg_privacy_request_source_text('api', 'hint'));

	// The columns are kept as they are for the other sources.
	pg_assert_same(lang('Proven by its link'), pg_privacy_request_source_text('form', 'address'));
	pg_assert_same(lang('Typed in by staff'), pg_privacy_request_source_text('staff', 'address'));
}

function test_api_privacy_request_open_bell()
{
	$line = array('id' => 9, 'action' => 'privacy_request', 'title' => '7', 'order_total' => 'api', 'order_id' => 0, 'type' => 'warning', 'user' => 'system');
	$shown = pg_notification_display($line, 2);

	pg_assert_same(h(lang('An application sent an erasure request')), $shown['title']);
	pg_assert_same(lang('Erasure request'), $shown['short']);
	pg_assert_same('privacy_centre.php?view=requests&request=7', $shown['url']);
	pg_assert_contains('Data requests', $shown['description']);

	// The time left of an older line is worded as before.
	pg_assert_same(h(lang('A privacy request must be answered within a day.')), pg_notification_display(array('order_total' => '1') + $line, 2)['title']);
}
