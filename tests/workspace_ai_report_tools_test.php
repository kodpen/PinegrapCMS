<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI's report tool (includes/workspace/report_ai.php):
 * read_report is named, offered and handled; its reports are the API's
 * report routes under their own scopes; the periods and each route's query;
 * the rights (a person without the report's panel right, a channel closed to
 * Pinegrap AI, a scope the key lacks); the route run in this request with its
 * state put back; figures only; nothing written.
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

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

function workspace_ai_report_tools_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

// A route answering as a report handler does, for the run below.
function workspace_ai_report_tools_fake_handler($params)
{
	api_ok(array('from' => $params['from'] ?? null, 'scopes' => api_current_scopes(), 'method' => api_request_method()));
}

function workspace_ai_report_tools_fake_error($params)
{
	throw new Error('broken');
}

// The tool is Pinegrap AI's, offered by ws_ai_tools() and handled by
// ws_ai_tool_run(), with flat arguments.
function test_workspace_ai_report_tools_named_offered_handled()
{
	$tools = workspace_ai_report_tools_source('includes/workspace/ai.php', 'ws_ai_tools');
	$run = workspace_ai_report_tools_source('includes/workspace/ai.php', 'ws_ai_tool_run');

	pg_assert_true(in_array('read_report', ws_ai_tool_names(), true), 'read_report is named');
	pg_assert_contains("case 'read_report':", $run, 'handled');
	pg_assert_contains('ws_report_ai_tools($tool, ws_report_ai_offered($row, $asker))', $tools, 'offered behind its gate');

	$tool = function ($name, $description, $properties, $required) {
		return array('name' => $name, 'description' => $description, 'properties' => $properties, 'required' => $required);
	};

	pg_assert_same(array(), ws_report_ai_tools($tool, array()), 'no report, no tool');

	$made = ws_report_ai_tools($tool, array('sales', 'vat'));

	pg_assert_same(1, count($made));
	pg_assert_same('read_report', $made[0]['name']);
	pg_assert_same(array('report', 'period', 'by', 'order', 'page_id'), array_keys($made[0]['properties']), 'its arguments');
	pg_assert_same(array('sales', 'vat'), $made[0]['properties']['report']['enum'], 'the enum is the reports offered');
	pg_assert_same(array('report'), $made[0]['required']);
	pg_assert_contains('Figures only', $made[0]['description']);
	pg_assert_contains('Nothing is changed', $made[0]['description']);

	foreach ($made[0]['properties'] as $key => $property) {
		pg_assert_true(in_array($property['type'], array('string', 'integer', 'boolean'), true), $key . ' is flat');
	}
}

// Each report is one of the API's report routes, under the scope that route
// declares; the step's list is whole.
function test_workspace_ai_report_tools_routes_and_scopes()
{
	$routes = array();

	foreach (array_merge(api_schema(), erp_api_routes()) as $route) {
		$routes[$route['id']] = $route;
	}

	$catalogue = ws_report_ai_catalogue();

	pg_assert_same(array('sales', 'products_sold', 'visitors', 'traffic', 'search', 'top_content', 'page_clicks', 'page', 'lead_sources', 'cart_recovery', 'customer_value', 'delivery', 'vitals', 'seo_issues', 'not_found', 'aging', 'vat', 'profit', 'cash_flow', 'erp_dashboard', 'cash_forecast'), array_keys($catalogue));

	foreach ($catalogue as $key => $report) {
		pg_assert_true(isset($routes[$report['route']]), $key . ': ' . $report['route'] . ' is declared');
		pg_assert_same('GET', $routes[$report['route']]['method'] ?? '', $key . ' is a read');
		pg_assert_same($routes[$report['route']]['scope'] ?? '', $report['scope'], $key . ' reads under its route\'s scope');
		pg_assert_true(function_exists($routes[$report['route']]['handler'] ?? ''), $key . ': the handler is loaded');
	}
}

// The reports a key's scopes reach; the ERP's only while it runs; none to
// an MCP server's alias or a flow's job.
function test_workspace_ai_report_tools_offered()
{
	pg_assert_same(array(), ws_report_ai_keys_for(array('workspace:read', 'tasks:read'), true), 'a key reading no report');
	pg_assert_same(array('seo_issues', 'not_found'), ws_report_ai_keys_for(array('seo:read'), true));
	pg_assert_same(array('aging', 'vat', 'profit', 'erp_dashboard'), ws_report_ai_keys_for(array('erp:read'), true), 'the cash flow needs its own scope');
	pg_assert_same(array('cash_flow', 'cash_forecast'), ws_report_ai_keys_for(array('erp_cash:read'), true));
	pg_assert_same(array(), ws_report_ai_keys_for(array('erp:read', 'erp_cash:read'), false), 'the ERP switched off');
	pg_assert_same(array('sales', 'products_sold', 'cart_recovery', 'customer_value', 'delivery'), ws_report_ai_keys_for(array('orders:read'), false));
	pg_assert_true(in_array('page', ws_report_ai_keys_for(array('visitors:read'), false), true), 'one page\'s figures under the visitor right');

	$asker = array('id' => 1, 'member' => true);

	pg_assert_same(array(), ws_report_ai_offered(array('mcp_server_id' => 0), null), 'no asker');
	pg_assert_same(array(), ws_report_ai_offered(array('mcp_server_id' => 3), $asker), 'an MCP server\'s alias');
	pg_assert_same(array(), ws_report_ai_offered(array('assist_job_id' => 3), $asker), 'a flow\'s job');
}

// The periods, the last day never after today.
function test_workspace_ai_report_tools_period()
{
	$today = '2026-03-10';

	pg_assert_same(array('from' => '2026-02-09', 'to' => '2026-03-10', 'name' => 'last_30_days'), ws_report_ai_period('', $today), 'last 30 days when left out');
	pg_assert_same(array('from' => '2026-03-04', 'to' => '2026-03-10', 'name' => 'last_7_days'), ws_report_ai_period('Last_7_Days', $today));
	pg_assert_same(array('from' => '2026-03-01', 'to' => '2026-03-10', 'name' => 'this_month'), ws_report_ai_period('this_month', $today));
	pg_assert_same(array('from' => '2026-02-01', 'to' => '2026-02-28', 'name' => 'last_month'), ws_report_ai_period('last_month', $today));
	pg_assert_same(array('from' => '2026-01-01', 'to' => '2026-03-10', 'name' => 'this_year'), ws_report_ai_period('this_year', $today));
	pg_assert_same(array('from' => '2025-01-01', 'to' => '2025-12-31', 'name' => 'last_year'), ws_report_ai_period('last_year', $today));
	pg_assert_same(array('from' => '2025-12-01', 'to' => '2025-12-31', 'name' => '2025-12'), ws_report_ai_period('2025-12', $today), 'a month');
	pg_assert_same(array('from' => '2026-03-01', 'to' => '2026-03-10', 'name' => '2026-03'), ws_report_ai_period('2026-03', $today), 'this month as a month');
	pg_assert_same(array('from' => '2025-12-01', 'to' => '2025-12-31', 'name' => 'last_month'), ws_report_ai_period('last_month', '2026-01-31'), 'last month across a year');

	pg_assert_true(isset(ws_report_ai_period('2026-04', $today)['error']), 'a month to come');
	pg_assert_true(isset(ws_report_ai_period('2026-13', $today)['error']), 'no such month');
	pg_assert_true(isset(ws_report_ai_period('yesterday', $today)['error']), 'not a period');
	pg_assert_true(isset(ws_report_ai_period(array('x'), $today)['error']) === false, 'an array is left out');
}

// Each route's query, as a client would send it.
function test_workspace_ai_report_tools_query()
{
	$month = array('from' => '2026-03-01', 'to' => '2026-03-10');
	$year = array('from' => '2025-01-01', 'to' => '2025-12-31');

	pg_assert_same(array('from' => '2026-03-01', 'to' => '2026-03-10', 'interval' => 'day'), ws_report_ai_query('sales', $month, ''));
	pg_assert_same('month', ws_report_ai_query('sales', $year, '')['interval'], 'a year by month');
	pg_assert_same(array('from' => '2026-03-01', 'to' => '2026-03-10', 'group_by' => 'payment_method', 'limit' => '12'), ws_report_ai_query('sales', $month, 'payment_method'), 'sales by one of the route\'s groups');
	pg_assert_same('channel', ws_report_ai_query('visitors', $month, '')['by'], 'visitors by channel when left out');
	pg_assert_same('country', ws_report_ai_query('visitors', $month, 'country')['by']);
	pg_assert_same(array('from' => '2026-03-01', 'to' => '2026-03-10'), ws_report_ai_query('lead_sources', $month, ''));
	pg_assert_same(array('month' => '2026-03', 'period' => 'month'), ws_report_ai_query('delivery', $month, ''));
	pg_assert_same(array('month' => '2025-12', 'period' => 'year'), ws_report_ai_query('delivery', $year, ''));
	pg_assert_same(array('since' => '2026-03-01', 'sort' => 'hits', 'limit' => '30'), ws_report_ai_query('not_found', $month, ''));
	pg_assert_same(array('direction' => 'sales', 'as_of' => '2026-03-10'), ws_report_ai_query('aging', $month, ''));
	pg_assert_same('purchase', ws_report_ai_query('aging', $month, 'purchase')['direction']);
	pg_assert_same(array('from' => '2026-03-01', 'to' => '2026-03-10', 'page_id' => '12', 'limit' => '1'), ws_report_ai_query('page', $month, '', 12), 'one page');
	pg_assert_same(array(), ws_report_ai_query('customer_value', $month, ''), 'its own periods');
	pg_assert_same(array('limit' => '20'), ws_report_ai_query('seo_issues', $month, ''), 'no period; 20 findings, not the route\'s 50, which pass the tool answer\'s 12,000 characters');
	pg_assert_same($month, ws_report_ai_query('cash_flow', $month, ''));
}

// The answer names the days the route read, not the period asked: the
// carrier scorecard reads whole months, the 404 log up to now, aging one day.
function test_workspace_ai_report_tools_period_read()
{
	$thirty = ws_report_ai_period('last_30_days', '2026-03-10');
	$year = ws_report_ai_period('this_year', '2026-03-10');
	$last = ws_report_ai_period('last_month', '2026-03-10');
	$said = function ($key, $period) {
		return ws_report_ai_period_read($key, $period, ws_report_ai_query($key, $period, ''));
	};

	pg_assert_same('2026-02-09 to 2026-03-10', $said('sales', $thirty), 'a window as asked');
	pg_assert_same('the month 2026-03', $said('delivery', $thirty), 'the scorecard reads the month of the last day');
	pg_assert_same('the twelve months 2025-04 to 2026-03', $said('delivery', $year), 'or the twelve months ending with it');
	pg_assert_same('the month 2026-02', $said('delivery', $last));
	pg_assert_same('2026-02-01 up to now (the log keeps 90 days)', $said('not_found', $last), 'the 404 log has no last day');
	pg_assert_same('open on 2026-02-28', $said('aging', $last), 'aging is one day\'s position');
	pg_assert_same('as it is now', $said('customer_value', $thirty));
	pg_assert_same('as it is now', $said('seo_issues', $thirty));
}

// Figures only: no customer, account or referring address; no cursor.
function test_workspace_ai_report_tools_figures_only()
{
	$value = ws_report_ai_figures('customer_value', array('customers' => 4, 'names_shown' => true, 'top' => array('all' => array(array('name' => 'Ayşe')))));

	pg_assert_same(array('customers' => 4), $value, 'top customers left out');

	pg_assert_same(array('total' => 10), ws_report_ai_figures('aging', array('total' => 10, 'accounts' => array(array('title' => 'Acme')))), 'aging accounts left out');
	pg_assert_same(array('products' => array()), ws_report_ai_figures('profit', array('products' => array(), 'accounts' => array(array('title' => 'Acme')))), 'profit accounts left out');

	$missing = ws_report_ai_figures('not_found', array('data' => array(array('path' => '/old', 'hits' => 3, 'referrer' => 'https://x.example/?mail=a@b.c')), 'page' => array('has_more' => true, 'next_cursor' => 'abc')));

	pg_assert_same(array('data' => array(array('path' => '/old', 'hits' => 3)), 'has_more' => true), $missing, 'referrer and cursor left out');
	pg_assert_same(array('periods' => array()), ws_report_ai_figures('sales', array('periods' => array())), 'a report of figures as it is');
}

// Sales by a group: every value of the route is told to the model, and the
// longest answer (twelve groups, the one without a value and the rest, each
// in three currencies) stays under the tool answer's 12,000 characters.
function test_workspace_ai_report_tools_sales_by_group()
{
	$tool = function ($name, $description, $properties, $required) {
		return $properties;
	};
	$by = ws_report_ai_tools($tool, array('sales'))[0]['by']['description'];

	foreach (array_keys(api_reports_sales_levels()) as $value) {
		pg_assert_contains($value, $by, 'by names ' . $value);
	}

	$rows = array();

	for ($number = 0; $number < 14; $number++) {
		foreach (array('EUR', 'SEK', 'PLN') as $currency) {
			$rows[$number . $currency] = array_merge(
				array('group' => 'summer-campaign-' . $number, 'name' => 'summer-campaign-' . $number, 'country' => null, 'currency' => $currency, 'rest' => false, 'orders' => 1234),
				array_fill_keys(array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'installment_charges', 'total', 'gift_cards_sold', 'net_sales', 'base_total', 'base_net_sales'), 12345678)
			);
		}
	}

	$body = ws_report_ai_figures('sales', array('groups' => array_values($rows)));
	pg_assert_same(array('name', 'country', 'currency', 'rest', 'orders', 'subtotal', 'discount', 'tax', 'total', 'net_sales', 'base_total'), array_keys($body['groups'][0]));
	pg_assert_true(strlen(json_encode($body)) < 11000, 'the longest answer fits: ' . strlen(json_encode($body)));
}

// The pages and products of SEO findings become known records.
function test_workspace_ai_report_tools_seen_tags()
{
	$tags = ws_report_ai_seen_tags(array('data' => array(
		array('entity_type' => 'page', 'entity_id' => 4),
		array('entity_type' => 'product', 'entity_id' => 9),
		array('entity_type' => 'page', 'entity_id' => 4),
		array('entity_type' => 'user', 'entity_id' => 2),
	)));

	pg_assert_same('<#page:4> <#product:9>', $tags);
}

// A person without the report's panel right: the key's scopes narrowed to
// what they may delegate leave the report out, and the answer says so.
function test_workspace_ai_report_tools_rights_person()
{
	$key = array('orders:read', 'visitors:read', 'seo:read', 'workspace:write');
	$user = array('id' => 5, 'username' => 'u', 'role' => 3, 'manage_ecommerce' => false, 'manage_contacts' => false, 'manage_forms' => false, 'manage_visitors' => 'no');
	$visitors = $user;
	$visitors['manage_visitors'] = 'yes';

	$scopes = api_effective_scopes($key, $user);

	pg_assert_false(api_has_scope($scopes, 'visitors:read'), 'a user without the visitors right');
	pg_assert_false(api_has_scope($scopes, 'seo:read'), 'a user is not a manager');
	pg_assert_false(api_has_scope($scopes, 'orders:read'), 'a user without the commerce right');
	pg_assert_true(api_has_scope(api_effective_scopes($key, $visitors), 'visitors:read'), 'given the visitors right');

	$refusal = ws_report_ai_refusal(403, null, 'traffic');

	pg_assert_contains('may not open the traffic report in the panel', $refusal);
	pg_assert_contains('do not guess', $refusal);
	pg_assert_contains('could not be read: Choose a month.', ws_report_ai_refusal(422, array('error' => array('message' => 'Choose a month.')), 'vat'));

	$read = workspace_ai_report_tools_source('includes/workspace/report_ai.php', 'ws_report_ai_read');

	pg_assert_contains('api_load_owner((int) $asker[\'id\'])', $read, 'the asker is the caller');
	pg_assert_contains('ws_report_ai_scopes($owner)', $read, 'under the key narrowed to the asker');
	pg_assert_contains('ws_report_ai_route_run(ws_report_ai_route_for($route, $owner, $asker), $query, $scopes)', $read, 'run with the asker as its owner');
	pg_assert_contains('in_array($key, ws_report_ai_offered($row, $asker), true)', $read, 'the gate again at each call');
	pg_assert_contains('api_effective_scopes(', workspace_ai_report_tools_source('includes/workspace/report_ai.php', 'ws_report_ai_scopes'));

	$cash = workspace_ai_report_tools_source('includes/workspace/report_ai.php', 'ws_report_ai_cash_flow');

	pg_assert_contains('erp_api_owner_from($owner)[\'cash\']', $cash, 'the cash right of the asker');
}

// A channel closed to Pinegrap AI, a guest's room: no report.
function test_workspace_ai_report_tools_rights_channel()
{
	pg_assert_true(ws_report_ai_channel_passes(null), 'a note');
	pg_assert_false(ws_report_ai_channel_passes(array('id' => 4, 'kind' => 'channel', 'ai_access' => 2)), 'closed to Pinegrap AI');
	pg_assert_false(ws_report_ai_channel_passes(array('id' => 5, 'kind' => 'guest', 'ai_access' => 1)), 'a guest\'s room');
	pg_assert_same(null, ws_report_ai_request_channel(array('note_id' => 3, 'channel_id' => 9)), 'a note has none');

	$read = workspace_ai_report_tools_source('includes/workspace/report_ai.php', 'ws_report_ai_read');

	pg_assert_contains('ws_report_ai_channel_passes(ws_report_ai_request_channel($row))', $read);
	pg_assert_contains('ws_ai_loop_channel_allowed($channel)', workspace_ai_report_tools_source('includes/workspace/report_ai.php', 'ws_report_ai_channel_passes'), 'and the model assistant answering');
}

// A scope the key lacks refuses; a handler's answer is caught, never sent;
// the request's own state is put back.
function test_workspace_ai_report_tools_route_run()
{
	$route = array('id' => 'test.report', 'method' => 'GET', 'path' => '/test/report', 'scope' => 'visitors:read', 'handler' => 'workspace_ai_report_tools_fake_handler',
		'params' => array(array('name' => 'from', 'in' => 'query', 'type' => 'datetime')));

	api_request_method('POST');
	api_current_scopes(array('orders:read'));

	$lacking = ws_report_ai_route_run($route, array('from' => '2026-03-01'), array('orders:read'));

	pg_assert_same(403, $lacking['status'], 'a scope the key lacks');

	$done = ws_report_ai_route_run($route, array('from' => '2026-03-01'), array('visitors:read'));

	pg_assert_same(200, $done['status']);
	pg_assert_same(array('visitors:read'), $done['body']['scopes'], 'run under the scopes given');
	pg_assert_same('GET', $done['body']['method'], 'as a GET');
	pg_assert_true($done['body']['from'] !== null, 'the query validated');
	pg_assert_same('POST', api_request_method(), 'the method put back');
	pg_assert_same(array('orders:read'), api_current_scopes(), 'the scopes put back');
	pg_assert_false(api_send_capture(), 'the capture put back');

	$refused = ws_report_ai_route_run($route, array('from' => 'not a date'), array('visitors:read'));

	pg_assert_same(422, $refused['status'], 'the route\'s own validation');

	$route['handler'] = 'workspace_ai_report_tools_fake_error';
	$broken = ws_report_ai_route_run($route, array(), array('visitors:read'));

	pg_assert_same(500, $broken['status'], 'a fault is an error, not a crash');
	pg_assert_same(array('orders:read'), api_current_scopes());

	api_current_scopes(array());
}

// Nothing is written, and no application is left set on the request.
function test_workspace_ai_report_tools_read_only()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

	pg_assert_same(0, preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE)\s/', $source), 'no write');
	pg_assert_same(0, preg_match('/api_current_app\(\s*\$/', $source), 'api_current_app() never set');
	pg_assert_contains("case 'read_report':\n            return ws_report_ai_read(", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'));
}

// The accounting's first screen and the cash forecast are read with the
// asker as their owner, through the handlers' row functions; the route
// passes its application's. No period; the rows naming an account are
// taken out.
function test_workspace_ai_report_tools_owner_reports()
{
	$routes = array();

	foreach (erp_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('erp_dashboard', 'cash_forecast') as $key) {
		$handler = $routes[ws_report_ai_catalogue()[$key]['route']]['handler'];
		$row = workspace_ai_report_tools_source('includes/erp/api_reports.php', $handler . '_for');

		pg_assert_true($row !== '', $key . ': the row function is there');
		pg_assert_contains('erp_api_owner_from($owner)', $row, $key . ': the owner it is given');
		pg_assert_false(strpos($row, 'erp_api_owner()') !== false, $key . ': no application read');
		pg_assert_contains($handler . "_for((array) (api_current_app()['owner'] ?? array()), \$params);", workspace_ai_report_tools_source('includes/erp/api_reports.php', $handler), $key . ': the route passes its application\'s');
		pg_assert_same($handler . '_for', ws_report_ai_runner($handler), $key . ': read with the row function');
	}

	pg_assert_same('as it is now', ws_report_ai_period_read('erp_dashboard', array('from' => 'x', 'to' => 'y'), array()));

	$month = ws_report_ai_period('this_month', '2026-12-21');

	pg_assert_same(array('horizon' => '90', 'limit' => '1'), ws_report_ai_query('cash_forecast', $month, ''));
	pg_assert_same('the next 90 days from today', ws_report_ai_period_read('cash_forecast', $month, array('horizon' => '90')));
	pg_assert_same(array('total' => 5), ws_report_ai_figures('erp_dashboard', array('receivables' => array('total' => 5, 'top_overdue' => array(array('title' => 'A'))), 'payables' => array('top_overdue' => array())))['receivables'], 'no account named');
	pg_assert_same(array('net' => 3), ws_report_ai_figures('cash_forecast', array('net' => 3, 'items' => array(array('title' => 'A')))), 'no item named');

	$route = ws_report_ai_route_for(array('id' => 'reports.sales', 'handler' => 'api_reports_sales'), array('id' => 1, 'role' => 0), array('id' => 1));

	pg_assert_same('api_reports_sales', $route['handler'], 'a handler that reads no application runs as it is');
}
