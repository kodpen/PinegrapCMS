<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the /withdrawals routes (includes/api/resources/withdrawals.php)
 * and the order.withdrawal.* events: one statement recorded, read, listed and
 * answered, what each refusal says, and who may call them. The handlers run
 * over SQLite in tests/helpers/api_withdrawals_run.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/withdrawals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_owed.php');

function _api_withdrawals_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/api_withdrawals_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = ((count($parts) === 2) && (trim($parts[0]) === '')) ? json_decode($parts[1], true) : null;

		if (!is_array($result)) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_api_withdrawals_recorded_once()
{
	$run = _api_withdrawals_run();
	$two = array(array('order_item_id' => 11, 'quantity' => 2));

	pg_assert_same(array(array('dry run', 'created', array('order_id' => 5, 'whole' => false, 'email' => 'home@example.com', 'items' => $two)), array(0, 0), array()), $run['rehearsed'], 'a rehearsal writes and tells nothing');
	pg_assert_same(201, $run['recorded'][0]);
	pg_assert_same(array('Zoe Weiss', 'home@example.com', 'api', 'received', $two), array($run['recorded'][1]['name'], $run['recorded'][1]['email'], $run['recorded'][1]['source'], $run['recorded'][1]['status'], $run['recorded'][1]['items']));
	pg_assert_same(0, $run['account'], 'the application\'s owner is not the buyer: an erasure of theirs must not take the statement');
	pg_assert_same(array(
		'mail: home@example.com We received your withdrawal from order #1005',
		'event: order.withdrawal.received',
		'bell: order_withdrawal 1 stated',
		'mail: orders@example.test Withdrawal from order #1005',
		'log: Withdrawal 1 from order 1005 was recorded through the API by the application Till (key pk_1).',
	), $run['told'], 'the receipt, one event, the shop, and no line that says it was made online');
	pg_assert_same(array(200, array(1, 0), array()), $run['again'], 'sent again: the first one, and nobody is told twice');
}

function test_api_withdrawals_event_names_no_person()
{
	$run = _api_withdrawals_run();
	$declared = api_webhook_event_payloads();

	foreach (array('received', 'handled', 'refused') as $status) {
		$event = 'order.withdrawal.' . $status;
		pg_assert_same(array_keys($declared[$event]['fields']), array_keys($run['payload']), $event);
		pg_assert_same($status, $declared[$event]['sample']['status']);
		pg_assert_true(isset(api_webhook_core_events()[$event]), $event . ' is offered');
		pg_assert_true(in_array($event, pg_event_workspace_events(), true), $event . ' may start a flow');
	}

	pg_assert_false(strpos(json_encode($run['payload']), 'example.com'), 'no address');
	pg_assert_false(strpos(json_encode($run['payload']), 'Zoe'), 'no name');
}

function test_api_withdrawals_read()
{
	$run = _api_withdrawals_run();
	$one = $run['read'][1];

	pg_assert_same(array_keys(api_withdrawal_schema()), array_keys($one));
	pg_assert_same(array_keys(api_withdrawal_period_schema()), array_keys($one['period']));
	pg_assert_same(array_keys(api_withdrawal_moves_schema()), array_keys($one['moves']));
	pg_assert_same(array('2026-12-24', true), array($one['refund_due_by'], $one['refund_may_wait']));
	pg_assert_same(array(array('ship_to_id' => 9, 'items' => array(array('order_item_id' => 11, 'quantity' => 2)))), $one['moves']['open_return']);
	pg_assert_same(array_merge($one, array('period' => null, 'moves' => null, 'done' => null)), $run['listed'][1][0], 'a list leaves out what reads the order');
	pg_assert_same(array(array(array(3, 2), '0-2'), array(array(1), null), array(array(2), $run['pages'][2][1]), array(array(3), null)), $run['pages']);
	pg_assert_same(0, strpos($run['pages'][2][1], 'm.'));
	pg_assert_same(array(0, 3), $run['of status']);
	pg_assert_same(6, $run['list queries'], 'three rows or two hundred');
}

function test_api_withdrawals_moves()
{
	$run = _api_withdrawals_run();

	pg_assert_same(array('dry run', array(1, 0)), $run['return rehearsed']);
	pg_assert_same(array('action' => 'open_return', 'return_id' => 1, 'return_approved' => true, 'buyer_mailed' => true, 'message' => null), $run['returned'][1]['done']);
	pg_assert_same(array('handled', array(1), 7, '2026-12-24', true), array($run['returned'][1]['status'], $run['returned'][1]['return_ids'], $run['returned'][1]['handled_by'], $run['returned'][1]['refund_due_by'], $run['returned'][1]['refund_may_wait']), 'the day stays while the money is not paid');
	pg_assert_same(array(null, null), array($run['turned down'][1]['refund_due_by'], $run['turned down'][1]['refund_may_wait']), 'nothing is due of a refused one');
	pg_assert_same(1, count(array_keys($run['returned told'], 'event: order.withdrawal.handled', true)));
	pg_assert_same(array(array(409, 'withdrawal_changed'), array(409, 'withdrawal_changed')), $run['answered already']);
	pg_assert_same(array('refused', 'Worn', true), array($run['turned down'][1]['status'], $run['turned down'][1]['staff_note'], $run['turned down'][1]['done']['buyer_mailed']));
	pg_assert_true(in_array('event: order.withdrawal.refused', $run['turned down told'], true));
	pg_assert_same(array('route' => 'orders.update', 'method' => 'POST', 'path' => '/orders/5', 'order_id' => 5, 'order_number' => '1005', 'status' => 'cancelled'), $run['cancel']['cancel_order']);
	pg_assert_same(array(409, 'nothing_to_return'), $run['nothing to return']);
	pg_assert_same(array(422, 'ship_to_id'), $run['which'], 'two deliveries: the caller names one');

	foreach (api_schema() as $route) {
		if ($route['id'] === $run['cancel']['cancel_order']['route']) {
			pg_assert_same(array('POST', '/orders/{id}'), array($route['method'], $route['path']), 'the call it names is there');
			pg_assert_true(in_array('cancelled', array_column($route['params'], 'values', 'name')['status'], true));
		}
	}
}

function test_api_withdrawals_refusals()
{
	$run = _api_withdrawals_run();

	pg_assert_same(array(
		'both' => array(422, 'items'), 'neither' => array(422, 'items'), 'line twice' => array(422, 'items'), 'too many' => array(422, 'items'),
		'a wrong mail' => array(422, 'email'), 'no order' => array(404, 'Order'), 'none such' => array(404, 'Withdrawal'), 'wrong field' => array(422, 'carrier'),
		'no note' => array(422, 'note'), 'no reason' => array(422, 'note'), 'other address' => array(409, 'nothing_to_return'), 'other cursor' => array(400, 'invalid_cursor'),
		'left' => array(1, 0),
	), $run['refused']);
	pg_assert_same(array(409, 'order_not_withdrawable'), $run['nothing left']);
	pg_assert_same(array(array(409, 'withdrawals_off'), 200), $run['off'], 'switched off: none is taken, those there are read');
	pg_assert_same(array_fill(0, 4, array(503, 'service_unavailable')), $run['before the update'], 'never an empty list');
}

function test_api_withdrawals_who_may()
{
	$scopes = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'withdrawals.') === 0) {
			$scopes[$route['id']] = $route['scope'];

			if ($route['id'] === 'withdrawals.list') {
				pg_assert_same(pg_withdrawal_statuses(), array_column($route['params'], 'values', 'name')['status'], 'the model\'s statuses');
			}
		}
	}

	pg_assert_same(array('withdrawals.list' => 'orders:read', 'withdrawals.get' => 'orders:read', 'withdrawals.create' => 'orders:write', 'withdrawals.update' => 'orders:write'), $scopes);
	pg_assert_true(pg_shop_owed_writes('withdrawals.create') && pg_shop_owed_writes('withdrawals.update'), 'a shop that closed still owes its buyers this');
}

// The export finds a statement as the erasure does.
function test_api_withdrawals_export_finds_what_the_erasure_finds()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
	$at = strpos($source, '$withdrawal_where = ');
	$query = substr($source, $at, strpos($source, ';', $at) - $at);

	foreach (array_keys(pg_privacy_erase_tables()['order_withdrawals']['find']) as $column) {
		// An address may be shared: the persons chosen are asked with it.
		pg_assert_contains(($column === 'email') ? "pg_privacy_address_where('order_withdrawals', 'email', \$emails, \$meant)" : "_pg_privacy_export_in('" . $column . "', ", $query);
	}
}
