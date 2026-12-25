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
		$hold = strpos($source, '= api_webhook_hold(');
		pg_assert_true(($hold !== false) && ($hold < strpos($source, '= api_webhook_store(') || $hold < strpos($source, '? api_webhook_store(')), $name . ' asks before it writes');
	}

	$hold = new ReflectionFunction('api_webhook_hold');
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

// A change is held to the rule of a new one: another address, other events, a
// group, or a stopped one switched on again.
function test_api_webhook_change_same_id()
{
	$url = 'https://example.com/h';
	$events = array('order.paid', 'order.created');
	$rows = array(
		api_webhook_repeat_test_row(),
		api_webhook_repeat_test_row(array('id' => '4', 'url' => 'https://example.com/other')),
		api_webhook_repeat_test_row(array('id' => '5', 'events' => '["order.paid"]')),
		api_webhook_repeat_test_row(array('id' => '6', 'status' => 'disabled')),
		api_webhook_repeat_test_row(array('id' => '7', 'channel_group_id' => '5')),
	);

	pg_assert_same(3, api_webhook_change_same_id($rows, 0, array('url' => $url, 'events' => $events)), 'a new one');
	pg_assert_same(3, api_webhook_change_same_id($rows, 4, array('url' => $url)), 'its address moved');
	pg_assert_same(3, api_webhook_change_same_id($rows, 5, array('events' => array('order.created', 'order.paid'))), 'its events changed');
	pg_assert_same(3, api_webhook_change_same_id($rows, 6, array('status' => 'active')), 'switched on again');
	pg_assert_same(3, api_webhook_change_same_id($rows, 7, array('channel_group_id' => 0)), 'its group taken off');
	pg_assert_same(0, api_webhook_change_same_id($rows, 6, array('url' => $url)), 'one that stays off');
	pg_assert_same(0, api_webhook_change_same_id($rows, 6, array('status' => 'active', 'url' => $url . '/2')), 'switched on at another address');
	pg_assert_same(0, api_webhook_change_same_id($rows, 3, array('url' => $url, 'events' => $events, 'status' => 'active')), 'saved as it is');
	pg_assert_same(0, api_webhook_change_same_id($rows, 3, array('status' => 'disabled')), 'stopped');
	pg_assert_same(0, api_webhook_change_same_id($rows, 99, array('url' => $url)), 'gone since it was read');
}

// Two that are alike already stay: either is saved, stopped and named, and
// only a change that makes a new pair is refused.
function test_api_webhook_pairs_that_exist_stay_and_are_named()
{
	$rows = array(
		api_webhook_repeat_test_row(array('app_id' => '1')),
		api_webhook_repeat_test_row(array('app_id' => '1', 'id' => '4', 'status' => 'failing')),
		api_webhook_repeat_test_row(array('app_id' => '1', 'id' => '5', 'url' => 'https://example.com/other')),
		api_webhook_repeat_test_row(array('app_id' => '2', 'id' => '6')),
		api_webhook_repeat_test_row(array('app_id' => '1', 'id' => '8', 'status' => 'disabled')),
	);

	pg_assert_same(0, api_webhook_change_same_id($rows, 4, array('status' => 'active')), 'a failing one of a pair is sent to again');
	pg_assert_same(5, api_webhook_change_same_id($rows, 4, array('url' => 'https://example.com/other')), 'a new pair');

	pg_assert_same(api_webhook_exists_refusal(4)['message'], api_webhook_twin_text($rows, $rows[0]));
	pg_assert_same(api_webhook_exists_refusal(3)['message'], api_webhook_twin_text($rows, $rows[1]));
	pg_assert_same('', api_webhook_twin_text($rows, $rows[2]), 'one of a kind');
	pg_assert_same('', api_webhook_twin_text($rows, $rows[3]), 'the same of another application');
	pg_assert_same('', api_webhook_twin_text($rows, $rows[4]), 'a stopped one');
}

// Every write that changes a subscription or switches one on asks first.
function test_api_webhook_changes_ask_before_they_write()
{
	foreach (array('api_webhooks_update', 'api_webhooks_retry') as $name) {
		$function = new ReflectionFunction($name);
		$source = implode('', array_slice(pg_test_read_source_lines($function->getFileName()), $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
		$hold = strpos($source, '= api_webhook_hold(');

		pg_assert_true(($hold !== false) && ($hold < strpos($source, 'api_dry_run_stop(')) && ($hold < strpos($source, 'UPDATE api_webhooks')), $name);
	}

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/api_settings.php');

	foreach (array('webhook_status', 'webhook_retry') as $action) {
		$source = substr($panel, strpos($panel, "\$action === '" . $action . "'"));
		$hold = strpos($source, ' api_webhook_hold(');

		pg_assert_true(($hold !== false) && ($hold < strpos($source, 'UPDATE api_webhooks')), $action);
	}
}
