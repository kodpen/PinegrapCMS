<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant plugin is offered: every MCP tool name keeps
 * within the 64 characters Claude's directory allows and names one route,
 * and no route marked 'moves_money' sits under a scope of
 * api_plugin_scopes().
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

// Every route of the core and of the modules, switched on or not.
function api_plugin_scopes_test_routes()
{
	return array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes());
}

// Scope groups the way api_scope_groups() writes them, built from the scopes
// the routes use, so every module's groups are in it without a database.
function api_plugin_scopes_test_groups()
{
	$groups = array();

	foreach (api_plugin_scopes_test_routes() as $route) {
		$scope = isset($route['scope']) ? (string) $route['scope'] : '';

		if (strpos($scope, ':') === false) {
			continue;
		}

		list($key, $half) = explode(':', $scope, 2);

		// A scope beside a group's read and write (workspace:mail_send,
		// workspace:commands) is a group of its own, as api_scope_groups() has it.
		if (!in_array($half, array('read', 'write'), true)) {
			$key .= '_' . $half;
		}

		if (!isset($groups[$key])) {
			$groups[$key] = array('read' => '', 'write' => '');
		}

		$groups[$key][($half === 'read') ? 'read' : 'write'] = $scope;
	}

	return $groups;
}

function test_api_plugin_scopes_tool_names_fit_and_are_unique()
{
	$long = array();
	$seen = array();
	$twice = array();

	foreach (api_plugin_scopes_test_routes() as $route) {
		if (!pg_mcp_route_is_offered($route)) {
			continue;
		}

		$id = (string) $route['id'];

		if (strlen(preg_replace('/[^A-Za-z0-9_\-]/', '_', $id)) > 64) {
			$long[] = $id;
		}

		$name = pg_mcp_tool_name($id);

		if (isset($seen[$name]) && ($seen[$name] !== $id)) {
			$twice[] = $seen[$name] . ' / ' . $id;
		}

		$seen[$name] = $id;
	}

	pg_assert_same(array(), $long, 'route ids whose tool name would pass 64 characters');
	pg_assert_same(array(), $twice, 'routes that become the same tool name');
	pg_assert_true(count($seen) > 100, 'the routes were read');
}

function test_api_plugin_scopes_hold_no_money_route()
{
	$scopes = api_plugin_scopes(api_plugin_scopes_test_groups());
	$inside = array();
	$marked = 0;

	foreach (api_plugin_scopes_test_routes() as $route) {
		if (empty($route['moves_money'])) {
			continue;
		}

		$marked++;

		if (in_array((string) $route['scope'], $scopes, true)) {
			$inside[] = $route['id'] . ' (' . $route['scope'] . ')';
		}
	}

	pg_assert_same(array(), $inside, 'money routes under a plugin scope');
	pg_assert_false(in_array('campaigns:sms', $scopes, true), 'the release of an SMS campaign is not the plugin\'s');
	pg_assert_true(in_array('campaigns:write', $scopes, true), 'its drafts are');
	pg_assert_true($marked > 0, 'some route is marked');
}

// The routes known to move money or make a cost keep their mark, so taking
// it off one cannot slip a money route past the test above.
function test_api_plugin_scopes_known_money_routes_are_marked()
{
	$known = array(
		'campaigns.sms.schedule', 'commissions.update', 'customers.credit.issue', 'customers.credit.void',
		'customers.subscriptions.resume', 'customers.subscriptions.unskip', 'erp.cash_transfers.create', 'erp.cheques.create',
		'erp.cheques.step', 'erp.expenses.pay', 'erp.invoices.close_remainder', 'erp.invoices.reopen_remainder', 'erp.receipts.cancel', 'erp.receipts.create',
		'gift_cards.create', 'gift_cards.delete', 'gift_cards.delete_post', 'gift_cards.update', 'orders.create',
		'orders.labels.cancel', 'orders.labels.create', 'orders.send_again', 'returns.exchange_order', 'returns.update'
	);

	$marked = array();

	foreach (api_plugin_scopes_test_routes() as $route) {
		if (!empty($route['moves_money'])) {
			$marked[] = (string) $route['id'];
		}
	}

	pg_assert_same(array(), array_values(array_diff($known, $marked)), 'known money routes without the mark');
}

// The routes that move money on one path only ('moves_money_path' => true):
// the route stays a tool of a connection by sign-in, and its own code refuses
// the till path to a caller the money tools are closed to. The list is pinned
// so a mark cannot be dropped, nor a whole-route mark be expected beside it.
function test_api_plugin_scopes_money_path_routes_are_pinned()
{
	$marked = array();

	foreach (api_plugin_scopes_test_routes() as $route) {
		if (!empty($route['moves_money_path'])) {
			$marked[] = (string) $route['id'];
			pg_assert_true(empty($route['moves_money']), $route['id'] . ' is not also marked as a whole');
			pg_assert_contains('sign-in', (string) $route['description'], $route['id'] . ' says its paid path is closed to a sign-in connection');
		}
	}

	sort($marked);

	pg_assert_same(array('erp.expenses.cancel', 'erp.expenses.create', 'erp.invoices.edocument.refresh', 'erp.invoices.return', 'erp.orders.invoice', 'erp.receipts.allocate', 'erp.waybills.invoice', 'orders.payment.record', 'orders.refund.record', 'orders.update'), $marked, 'routes that move money on one path');
}

// The body of an ERP API handler, read from its file.
function api_plugin_scopes_test_erp_source($function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, ($end === false) ? strlen($source) : ($end - $start));
}

// Each money-path handler asks the gate where the till would be touched,
// before its other checks of the till and before the dry run stops.
function test_api_plugin_scopes_money_path_handlers_ask_the_gate()
{
	$create = api_plugin_scopes_test_erp_source('erp_api_expenses_create');
	$gate = strpos($create, "erp_api_till_path_gate('cash_account_id')");

	pg_assert_true($gate !== false, 'a paid expense on creation asks the gate');
	pg_assert_true($gate > strpos($create, 'if ($pay) {'), 'only the paid path asks it');
	pg_assert_true($gate < strpos($create, 'erp_api_expense_cash_gate()'), 'before the cash right is read');
	pg_assert_true($gate < strpos($create, 'api_dry_run_stop('), 'before the dry run stops');

	$cancel = api_plugin_scopes_test_erp_source('erp_api_expenses_cancel');
	$paid = strpos($cancel, "if ((string) \$row['status'] === 'paid') {");
	$gate = strpos($cancel, "erp_api_till_path_gate('id')");

	pg_assert_true(($paid !== false) && ($gate !== false), 'cancelling a paid expense asks the gate');
	pg_assert_true(($gate > $paid) && ($gate < strpos($cancel, 'erp_api_expense_cash_gate()')), 'inside the paid branch, before the cash right');
	pg_assert_true($gate < strpos($cancel, 'api_dry_run_stop('), 'before the dry run stops');
}

// A cancelled order's refund as store credit, and a refund through the payment
// service, ask the gate before the order is read and before the dry run stops;
// the manual record never asks it.
function test_api_plugin_scopes_order_store_credit_asks_the_gate()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');
	$start = strpos($source, 'function api_orders_refund_record(');
	$body = substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);
	$gate = strpos($body, 'api_order_refund_money_gate()');

	pg_assert_true(($start !== false) && ($gate !== false), 'store credit asks the gate');
	pg_assert_true($gate > strpos($body, 'if ($credit || $service) {'), 'only the store credit and the service path ask it');
	pg_assert_true($gate < strpos($body, 'api_orders_refund_service($params)'), 'before the service refund starts');
	pg_assert_same(1, substr_count($source, 'api_orders_refund_service($params);'), 'and nothing else starts it');
	pg_assert_true($gate < strpos($body, 'api_order_money_row('), 'before the order is read');
	pg_assert_true($gate < strpos($body, 'api_dry_run_stop('), 'before the dry run stops');
}

// Recording the payment of an order asks the gate for the gift cards it would
// make, before the dry run stops; an order without any passes.
function test_api_plugin_scopes_order_payment_asks_the_gate_for_gift_cards()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');
	$start = strpos($source, 'function api_orders_payment_record(');
	$body = substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);
	$gate = strpos($body, 'api_orders_payment_cards_gate($id)');

	pg_assert_true(($start !== false) && ($gate !== false), 'the payment asks the gate');
	pg_assert_true($gate > strpos($body, 'api_order_payment_refuse_if($decision)'), 'once a payment would be recorded');
	pg_assert_true($gate < strpos($body, 'api_dry_run_stop('), 'before the dry run stops');
}

// Cancelling an order over the API asks the gate as soon as the move is
// known to be a cancel: before the other checks and before the dry run stops,
// so nothing is written and a dry run is refused too.
function test_api_plugin_scopes_order_cancel_asks_the_gate()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
	$start = strpos($source, 'function api_orders_update(');
	$end = strpos($source, "\n}\n", $start);
	$update = substr($source, $start, $end - $start);
	$cancelling = strpos($update, "\$cancelling = (\$move === 'cancel');");
	$gate = strpos($update, 'api_orders_cancel_money_gate($id);');

	pg_assert_true(($cancelling !== false) && ($gate !== false), 'a cancel asks the gate');
	pg_assert_true($gate > $cancelling, 'once the move is known to be a cancel');
	pg_assert_true($gate < strpos($update, 'api_dry_run_stop('), 'before the dry run stops');
	pg_assert_true($gate < strpos($update, 'process_order_cancellation('), 'before the order is cancelled');
}

// A cancel is refused to a closed caller only when it would void the payment.
function test_api_plugin_scopes_order_cancel_refund_is_closed()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php';
	$card = function ($refunded, $auto_refund, $driver) {
		return pg_order_cancel_payment_plan(10000, $refunded, 'Credit/Debit Card', 'tx-1', $driver, $auto_refund) + array('asks' => false);
	};
	$paid = $card(0, true, 'iyzipay');
	$unpaid = pg_order_cancel_payment_plan(10000, 0, 'Offline Payment', '', 'iyzipay', true, 0);

	pg_assert_true(api_orders_cancel_money_refused(true, $paid), 'a paid order with auto refund on is refused to a sign-in connection');
	pg_assert_false(api_orders_cancel_money_refused(true, $card(0, false, 'iyzipay')), 'the same order with auto refund off passes');
	pg_assert_false(api_orders_cancel_money_refused(true, $unpaid), 'an unpaid order passes');
	pg_assert_false(api_orders_cancel_money_refused(true, $card(0, true, '')), 'a payment no driver can void passes');
	pg_assert_false(api_orders_cancel_money_refused(true, $card(10000, true, 'iyzipay')), 'an order refunded in full passes');
	pg_assert_false(api_orders_cancel_money_refused(true, pg_order_cancel_plan_paid_back($paid, 4000)), 'a payment a till paid a part of back is not voided: passes');
	pg_assert_true(api_orders_cancel_money_refused(true, array('action' => 'manual', 'asks' => true) + $paid), 'one that is voided once somebody confirms is refused');
	pg_assert_false(api_orders_cancel_money_refused(false, $paid), 'an application key or a team devices session keeps the refunding cancel');
}

// Who the till path is closed to: what the money tools are closed to.
function test_api_plugin_scopes_money_closed_callers()
{
	pg_assert_false(pg_mcp_money_closed(null), 'an application key keeps the till path');
	pg_assert_false(pg_mcp_money_closed(array('id' => 4, 'oauth_client_id' => 0)), 'a team devices session keeps it');
	pg_assert_true(pg_mcp_money_closed(array('id' => 9, 'oauth_client_id' => 3)), 'a connection by sign-in is refused it');
}

// A route that runs the handler of a marked route does the same thing under
// another address (the POST .../delete twin of a DELETE route), so it moves
// money too and carries the mark; else an OAuth connection is offered the
// twin over MCP while the marked route is closed to it.
function test_api_plugin_scopes_handler_twins_of_money_routes_are_marked()
{
	$routes = api_plugin_scopes_test_routes();

	$money_handlers = array();

	foreach ($routes as $route) {
		if (!empty($route['moves_money']) && isset($route['handler']) && is_string($route['handler'])) {
			$money_handlers[$route['handler']] = true;
		}
	}

	$unmarked = array();

	foreach ($routes as $route) {
		if (empty($route['moves_money']) && isset($route['handler']) && is_string($route['handler']) && isset($money_handlers[$route['handler']])) {
			$unmarked[] = (string) $route['id'];
		}
	}

	pg_assert_same(array(), $unmarked, 'routes running a money handler without the mark');
}

function test_api_plugin_scopes_reads_and_chosen_writes()
{
	$groups = api_plugin_scopes_test_groups();
	$scopes = api_plugin_scopes($groups);

	foreach (api_plugin_writes() as $write) {
		pg_assert_true(in_array($write, array_column($groups, 'write'), true), 'a route uses ' . $write);
		pg_assert_true(in_array($write, $scopes, true), $write . ' is offered');
	}

	foreach (api_assistant_scopes_left_out() as $left) {
		pg_assert_true(!in_array($left, $scopes, true), $left . ' is left out');
	}

	foreach (array('orders:write', 'gift_cards:write', 'erp_cash:write', 'commissions:write', 'customers:write', 'webhooks:manage', 'account:write', 'users:write') as $never) {
		pg_assert_true(!in_array($never, $scopes, true), $never . ' is not offered');
	}

	pg_assert_true(in_array('orders:read', $scopes, true), 'orders are read');
	pg_assert_true(in_array('erp_cash:read', $scopes, true), 'cash is read');
}

function test_api_plugin_scopes_skip_a_missing_group()
{
	$scopes = api_plugin_scopes(array(
		'pages'      => array('read' => 'pages:read', 'write' => 'pages:write'),
		'gift_cards' => array('read' => 'gift_cards:read', 'write' => 'gift_cards:write'),
		'webhooks'   => array('read' => '', 'write' => 'webhooks:manage'),
	));

	pg_assert_same(array('pages:read', 'pages:write'), $scopes);
}

// The routes that make a picture, a video or a sound with an AI model
// ('makes_media' => true): closed to an app connected by sign-in over MCP,
// as the money routes are. The list is pinned so the mark cannot be dropped.
function test_api_plugin_scopes_media_routes_are_pinned()
{
	$marked = array();

	foreach (api_plugin_scopes_test_routes() as $route) {
		if (!empty($route['makes_media'])) {
			$marked[] = (string) $route['id'];
		}
	}

	sort($marked);

	pg_assert_same(array('workspace.messages.voice'), $marked, 'routes that make media with a model');
}

// A connection by sign-in is offered no media tool; called by its name it is
// refused with its own code, naming the Workspace. An application key keeps it.
function test_api_plugin_scopes_media_tool_closed_to_sign_in()
{
	if (!function_exists('lang')) {
		function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
	}

	$all = api_plugin_scopes_test_routes();
	$scopes = array('workspace:read', 'workspace:write', 'orders:write', 'products:read');

	$open = pg_mcp_routes_for($all, $scopes, false, true);
	$closed = pg_mcp_routes_for($all, $scopes, false, false);

	pg_assert_true(isset($open['workspace_messages_voice']), 'an application key keeps the voice tool');
	pg_assert_true(!isset($closed['workspace_messages_voice']), 'a connection by sign-in is offered no voice tool');
	pg_assert_true(isset($closed['workspace_messages_create']), 'a text message stays');

	$refusal = pg_mcp_closed_tool_refusal($all, $scopes, false, 'workspace_messages_voice', 'name');

	pg_assert_same(403, $refusal[0]);
	pg_assert_same('makes_media_closed', $refusal[1]);
	pg_assert_contains('Workspace', $refusal[2]);
	pg_assert_same('name', $refusal[3]);

	$money = pg_mcp_closed_tool_refusal($all, $scopes, false, 'orders_create');

	pg_assert_same('moves_money_closed', $money[1], 'a money tool keeps its own code');
	pg_assert_same(null, pg_mcp_closed_tool_refusal($all, $scopes, false, 'products_list'), 'an open tool is not refused');
	pg_assert_same(null, pg_mcp_closed_tool_refusal($all, array('products:read'), false, 'workspace_messages_voice'), 'without the scope it is unknown, not closed');

	$is_closed = function ($name) use ($all, $scopes) {
		return pg_mcp_closed_tool_refusal($all, $scopes, false, $name, 'name');
	};

	$target = pg_mcp_compact_target($closed, 'tools_write', array('name' => 'workspace_messages_voice', 'arguments' => array()), $is_closed);

	pg_assert_same('makes_media_closed', $target['refuse'][1], 'refused on the compact address too');

	pg_assert_same('tools_write', pg_mcp_compact_run_with($open['workspace_messages_voice']), 'an application key runs it through tools_write');
}
