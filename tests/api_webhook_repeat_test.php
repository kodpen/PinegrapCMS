<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one webhook subscription not made twice
 * (includes/api/resources/webhooks.php): which stored subscription a new one
 * would repeat, and that the API and the panel both ask before they write.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/webhooks.php');

function api_webhook_repeat_test_row($set = array())
{
	return $set + array('id' => '3', 'url' => 'https://example.com/h', 'events' => '["order.created","order.paid"]', 'status' => 'active', 'channel_group_id' => '0');
}

function test_api_webhook_same_id()
{
	$url = 'https://example.com/h';
	$events = array('order.paid', 'order.created');
	$one = array(api_webhook_repeat_test_row());

	pg_assert_same(3, api_webhook_same_id($one, $url, $events, 0), 'the order of the events does not matter');
	pg_assert_same(0, api_webhook_same_id($one, $url, array('order.paid'), 0), 'fewer events');
	pg_assert_same(0, api_webhook_same_id($one, $url, array('order.paid', 'order.created', 'order.cancelled'), 0), 'more events');
	pg_assert_same(0, api_webhook_same_id($one, $url . '/2', $events, 0), 'another address');
	pg_assert_same(0, api_webhook_same_id($one, 'https://example.com/H', $events, 0), 'a path is read with its case');
	pg_assert_same(0, api_webhook_same_id($one, $url, $events, 5), 'another group of channels');
	pg_assert_same(0, api_webhook_same_id(array(), $url, $events, 0));
	pg_assert_same(0, api_webhook_same_id(array(api_webhook_repeat_test_row(array('status' => 'disabled'))), $url, $events, 0), 'switched off');
	pg_assert_same(3, api_webhook_same_id(array(api_webhook_repeat_test_row(array('status' => 'failing'))), $url, $events, 0), 'a failing one is still sent to');
	pg_assert_same(4, api_webhook_same_id(array(api_webhook_repeat_test_row(array('status' => 'disabled')), api_webhook_repeat_test_row(array('id' => '4', 'channel_group_id' => '5'))), $url, $events, 5));

	// Before the upgrade that added the column every row is a whole-site one.
	$old = api_webhook_repeat_test_row();
	unset($old['channel_group_id']);
	pg_assert_same(3, api_webhook_same_id(array($old), $url, $events, 0));
}

// The look and the row stand under one lock, for the application's own rows,
// at both callers.
function test_api_webhook_hold_before_every_store()
{
	$route = new ReflectionFunction('api_webhooks_create');
	$lines = pg_test_read_source_lines($route->getFileName());

	$sources = array(
		'route' => implode('', array_slice($lines, $route->getStartLine() - 1, $route->getEndLine() - $route->getStartLine() + 1)),
		'panel' => (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/api_settings.php'),
	);

	foreach ($sources as $name => $source) {
		$hold = strpos($source, '= api_webhook_hold_new(');
		pg_assert_true(($hold !== false) && ($hold < strpos($source, '= api_webhook_store(') || $hold < strpos($source, '? api_webhook_store(')), $name . ' asks before it writes');
	}

	$hold = new ReflectionFunction('api_webhook_hold_new');
	$source = implode('', array_slice($lines, $hold->getStartLine() - 1, $hold->getEndLine() - $hold->getStartLine() + 1));

	pg_assert_true(strpos($source, 'GET_LOCK(') < strpos($source, 'FROM api_webhooks'), 'the lock comes first');
	pg_assert_contains("WHERE app_id = '", $source, 'only the application\'s own subscriptions');
	pg_assert_contains('api_webhook_exists_refusal(', $source);
	pg_assert_false((strpos($source, 'DELETE') !== false) || (strpos($source, 'UPDATE') !== false), 'pairs that exist are left as they are');
}

// An application that subscribes at every start reads the id of the one it has
// from the answer, not out of a translated sentence.
function test_api_webhook_exists_answer_carries_the_first_id()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');

	$refusal = api_webhook_exists_refusal(7);

	pg_assert_same(array(409, 'webhook_exists', 7), array($refusal['status'], $refusal['code'], $refusal['id']));
	pg_assert_contains('7', $refusal['message']);

	api_send_capture(true);

	try {
		api_webhook_fail($refusal);
		pg_assert_true(false, 'the refusal answers');
	} catch (ApiAnswerCaptured $answer) {
		pg_assert_same(409, $answer->status);
		pg_assert_same(7, $answer->body['error']['id']);
	} finally {
		api_send_capture(false);
	}
}
