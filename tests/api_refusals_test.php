<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refused calls report (includes/fn/api_refusals.php and
 * GET /reports/api-refusals): ids folded out of paths by the route they
 * reached, rows added up by route, code and application, the guide section
 * of each code, the one read's shape and the answer's totals.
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

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_refusals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/system.php');

function api_refusals_test_routes()
{
	return array(
		array('id' => 'orders.get', 'method' => 'GET', 'path' => '/orders/{id}',
			'params' => array(array('name' => 'id', 'in' => 'path', 'type' => 'int'))),
		array('id' => 'orders.list', 'method' => 'GET', 'path' => '/orders', 'params' => array()),
		array('id' => 'pages.update', 'method' => 'POST', 'also_accepts' => array('PATCH'), 'path' => '/pages/{id}',
			'params' => array(array('name' => 'id', 'in' => 'path', 'type' => 'int'))),
		array('id' => 'files.get', 'method' => 'GET', 'path' => '/files/{name}',
			'params' => array(array('name' => 'name', 'in' => 'path', 'type' => 'string')))
	);
}

function api_refusals_test_row($method, $path, $code, $app, $status, $count, $last, $name = '')
{
	return array('method' => $method, 'path' => $path, 'error_code' => $code, 'app_id' => (string)$app,
		'status_code' => (string)$status, 'refusals' => (string)$count, 'last_at' => (string)$last, 'app_name' => $name);
}

// A path is folded to the pattern of the route it reached; an int id takes
// digits only, a method the route also accepts counts, and an address no
// route takes loses its numbers.
function test_api_refusals_fold_path()
{
	$patterns = pg_api_refusals_patterns(api_refusals_test_routes());

	pg_assert_same(array('orders.get', '/orders/{id}'), pg_api_refusals_fold_path('GET', '/orders/12', $patterns), 'int id');
	pg_assert_same(array('orders.list', '/orders'), pg_api_refusals_fold_path('get', '/orders', $patterns), 'no id, method case');
	pg_assert_same(array('pages.update', '/pages/{id}'), pg_api_refusals_fold_path('PATCH', '/pages/4', $patterns), 'also accepted method');
	pg_assert_same(array('files.get', '/files/{name}'), pg_api_refusals_fold_path('GET', '/files/logo.png', $patterns), 'string placeholder');
	pg_assert_same(array('', '/orders/abc'), pg_api_refusals_fold_path('GET', '/orders/abc', $patterns), 'an int placeholder takes no word');
	pg_assert_same(array('', '/orders/{id}'), pg_api_refusals_fold_path('DELETE', '/orders/12', $patterns), 'wrong method keeps no route');
	pg_assert_same(array('', '/nope/{id}/x/{id}'), pg_api_refusals_fold_path('GET', '/nope/12/x/7', $patterns), 'unknown address');
	pg_assert_same(array('', '/v2'), pg_api_refusals_fold_path('GET', '/v2', $patterns), 'a number inside a word stays');
}

// A tool called over MCP is logged as /mcp and the route's own path
// (pg_mcp_route_run()): it folds to the route it ran, the /mcp kept so the
// MCP rows stay apart from the REST ones.
function test_api_refusals_fold_path_of_an_mcp_call()
{
	$patterns = pg_api_refusals_patterns(api_refusals_test_routes());

	pg_assert_same(array('orders.get', '/mcp/orders/{id}'), pg_api_refusals_fold_path('GET', '/mcp/orders/12', $patterns), 'an MCP tool call');
	pg_assert_same(array('pages.update', '/mcp/pages/{id}'), pg_api_refusals_fold_path('POST', '/mcp/pages/4', $patterns), 'an MCP write');
	pg_assert_same(array('', '/mcp'), pg_api_refusals_fold_path('POST', '/mcp', $patterns), 'a refusal of the protocol itself');
	pg_assert_same(array('', '/mcp/nope/{id}'), pg_api_refusals_fold_path('GET', '/mcp/nope/3', $patterns), 'no route behind /mcp');
	pg_assert_same(array('', '/mcpx/orders/{id}'), pg_api_refusals_fold_path('GET', '/mcpx/orders/12', $patterns), 'only the /mcp segment');
}

// Rows of one route, code and application are added up whatever the id;
// the busiest comes first; each code carries its guide section.
function test_api_refusals_fold_rows()
{
	$rows = array(
		api_refusals_test_row('GET', '/orders/12', 'not_found', 3, 404, 2, 100, 'Shop sync'),
		api_refusals_test_row('GET', '/orders/13', 'not_found', 3, 404, 3, 250, 'Shop sync'),
		api_refusals_test_row('GET', '/orders/13', 'not_found', 4, 404, 1, 90, 'Other'),
		api_refusals_test_row('POST', '/pages/4', 'validation_failed', 3, 422, 4, 80, 'Shop sync'),
		api_refusals_test_row('GET', '/orders', 'unauthorized', 0, 401, 1, 300, null)
	);

	$folded = pg_api_refusals_fold($rows, api_refusals_test_routes(), array('validation_failed' => 'start#calls'));

	pg_assert_same(4, count($folded), 'four groups');

	pg_assert_same('orders.get', $folded[0]['route'], 'busiest first');
	pg_assert_same(5, $folded[0]['refusals'], 'ids added up');
	pg_assert_same(250, $folded[0]['last_at'], 'latest kept');
	pg_assert_same(3, $folded[0]['app_id'], 'per application');
	pg_assert_same('', $folded[0]['guide'], 'a code without a hint');

	pg_assert_same('validation_failed', $folded[1]['error_code'], 'second');
	pg_assert_same('start#calls', $folded[1]['guide'], 'guide by code');

	pg_assert_same(0, $folded[2]['app_id'], 'ties broken by the latest');
	pg_assert_same('', $folded[2]['app_name'], 'no name for an unknown key');
	pg_assert_same(4, $folded[3]['app_id'], 'another application is its own row');
}

// The Refused calls card links a code's guide section only to a topic the
// viewer may read (agent_guide.php answers 404 for any other): a manager
// sees a designer's design_* refusals but not the designer topic.
function test_api_refusals_guide_topic_for_the_viewer()
{
	pg_assert_same('designer', pg_api_refusals_guide_topic('designer#page', array('start', 'designer', 'panel')), 'listed');
	pg_assert_same('', pg_api_refusals_guide_topic('designer#page', array('start', 'content', 'panel')), 'not listed: no link');
	pg_assert_same('start', pg_api_refusals_guide_topic('start#calls', array('start')), 'start');
	pg_assert_same('', pg_api_refusals_guide_topic('', array('start')), 'no guide');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');

	$routes = array(
		array('id' => 'design.pages.get', 'scope' => 'design:read'),
		array('id' => 'pages.get', 'scope' => 'pages:read'),
		array('id' => 'guide.read', 'scope' => '')
	);

	pg_assert_same(array('pages.get', 'guide.read'), pg_agent_guide_route_ids($routes, array('pages:read')), 'the routes the scopes cover');

	$listed = pg_agent_guide_listed(pg_agent_guide_registry(), pg_agent_guide_route_ids($routes, array('pages:read')), array());

	pg_assert_same('', pg_api_refusals_guide_topic('designer#page', $listed), 'a manager\'s scopes: no designer link');
}

// The one read takes refused rows in the window, grouped, busiest first,
// capped; and every code in the hints registry has a guide.
function test_api_refusals_sql_and_guides()
{
	$sql = pg_api_refusals_sql(1700000000);

	pg_assert_contains('api_request_log.timestamp >= 1700000000', $sql, 'window');
	pg_assert_contains('status_code >= 400', $sql, 'refused only');
	pg_assert_contains('GROUP BY api_request_log.method, api_request_log.path, api_request_log.error_code, api_request_log.app_id', $sql, 'grouped');
	pg_assert_contains('LIMIT ' . pg_api_refusals_read_max(), $sql, 'capped');

	$guides = pg_api_refusals_guides();

	pg_assert_same('designer#page', $guides['design_node_unknown'], 'from the hints registry');
}

// The answer: totals over every row, data cut at limit, nulls for what a row
// does not have.
function test_api_refusals_answer()
{
	$rows = pg_api_refusals_fold(array(
		api_refusals_test_row('GET', '/orders/12', 'not_found', 3, 404, 5, 1700000000, 'Shop sync'),
		api_refusals_test_row('GET', '/x', '', 0, 404, 2, 1700000100),
		api_refusals_test_row('POST', '/pages/4', 'validation_failed', 9, 422, 1, 1700000200)
	), api_refusals_test_routes(), array('validation_failed' => 'start#calls'));

	$answer = api_refusals_answer($rows, 30, 2, 1700086400);

	pg_assert_same(8, $answer['total'], 'every refusal');
	pg_assert_same(3, $answer['rows'], 'every row');
	pg_assert_same(2, count($answer['data']), 'cut at limit');
	pg_assert_same('2023-10-16T22:13:20Z', $answer['from'], 'from');
	pg_assert_same(30, $answer['days'], 'days');

	pg_assert_same('orders.get', $answer['data'][0]['route'], 'route');
	pg_assert_same(3, $answer['data'][0]['application_id'], 'application');
	pg_assert_same('Shop sync', $answer['data'][0]['application_name'], 'name');
	pg_assert_same(null, $answer['data'][0]['guide'], 'no guide');

	pg_assert_same(null, $answer['data'][1]['route'], 'no route');
	pg_assert_same(null, $answer['data'][1]['error_code'], 'no code');
	pg_assert_same(null, $answer['data'][1]['application_id'], 'unknown key');

	$schema = api_refusals_report_schema();

	pg_assert_same(array_keys($schema['data'][0]), array_keys($answer['data'][0]), 'declared fields');
	pg_assert_same(array_keys($schema), array_keys($answer), 'declared top level');
}

// The route is declared once and read with system:read.
function test_api_refusals_route_declared()
{
	$found = null;

	foreach (api_schema() as $route) {
		if ($route['id'] === 'reports.api_refusals') {
			$found = $route;
		}
	}

	pg_assert_true(is_array($found), 'route exists');
	pg_assert_same('system:read', $found['scope'], 'scope');
	pg_assert_same('/reports/api-refusals', $found['path'], 'path');
	pg_assert_true(function_exists($found['handler']), 'handler');
}

// A refusal logged without an error code (the MCP endpoint's own answers:
// 401 with no token, 400 for a body that is no JSON-RPC) is told apart by
// its status: a 401 and a 400 of one path stay two rows, each with its own
// status, instead of one row with the highest.
function test_api_refusals_rows_without_a_code_kept_apart_by_status()
{
	$folded = pg_api_refusals_fold(array(
		api_refusals_test_row('POST', '/mcp', '', 0, 401, 7, 100),
		api_refusals_test_row('POST', '/mcp', '', 0, 400, 2, 200),
		api_refusals_test_row('GET', '/orders/12', 'not_found', 3, 404, 1, 50),
		api_refusals_test_row('GET', '/orders/13', 'not_found', 3, 404, 1, 60)
	), api_refusals_test_routes(), array());

	pg_assert_same(3, count($folded), 'one row per status when there is no code');
	pg_assert_same(401, $folded[0]['status'], 'the 401s');
	pg_assert_same(7, $folded[0]['refusals'], 'counted alone');
	pg_assert_same(400, $folded[1]['status'], 'the 400s');
	pg_assert_same(2, $folded[1]['refusals'], 'counted alone too');
	pg_assert_same(2, $folded[2]['refusals'], 'a coded row still adds up its ids');

	pg_assert_contains('api_request_log.app_id, api_request_log.status_code', pg_api_refusals_sql(1700000000), 'the read keeps statuses apart');
}

// total counts every refusal in the window, also those the capped read left
// out: a client walking thousands of ids writes more raw groups than
// pg_api_refusals_read_max(), and the rows hold only the busiest of them.
function test_api_refusals_total_counts_past_the_read_cap()
{
	$sql = pg_api_refusals_total_sql(1700000000);

	pg_assert_contains('COUNT(*)', $sql, 'one count');
	pg_assert_contains('timestamp >= 1700000000', $sql, 'same window');
	pg_assert_contains('status_code >= 400', $sql, 'refused only');
	pg_assert_true(strpos($sql, 'LIMIT') === false && strpos($sql, 'GROUP BY') === false, 'not capped, not grouped');

	$rows = pg_api_refusals_fold(array(
		api_refusals_test_row('GET', '/orders/12', 'not_found', 3, 404, 1, 1700000000)
	), api_refusals_test_routes(), array());

	pg_assert_same(5000, api_refusals_answer($rows, 30, 50, 1700086400, 5000)['total'], 'the counted total');
	pg_assert_same(1, api_refusals_answer($rows, 30, 50, 1700086400)['total'], 'the rows\' sum when none is given');
	pg_assert_same(1, api_refusals_answer($rows, 30, 50, 1700086400, 0)['total'], 'never below the rows');
}

// The Refused calls card names an application as the Applications list
// does: the documentation screen's trial credential (__test__<user id>),
// which that list hides, by what it is rather than by its internal name.
function test_api_refusals_application_label()
{
	pg_assert_same('Shop sync', pg_api_refusals_app_label(3, 'Shop sync'), 'an application by its name');
	pg_assert_same('Calls tried on the documentation screen', pg_api_refusals_app_label(7, '__test__12'), 'the trial credential');
	pg_assert_same('A removed application', pg_api_refusals_app_label(5, ''), 'a removed application');
	pg_assert_same('Before the key was known', pg_api_refusals_app_label(0, ''), 'no application');
}
