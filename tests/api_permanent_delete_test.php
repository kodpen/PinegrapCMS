<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of who may delete for good over the API
 * (includes/api/permanent_delete.php): an application connected by sign-in
 * only with the permission of its own, on every route with a field
 * permanent, by the value the route itself reads; an application key and a
 * team devices session as before; what the answer and the tool say.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('PG_MCP_ENTRY', 'PG_API_ENTRY', 'PG_API_PANEL', 'PG_INIT_LOADED') as $api_permanent_delete_test_gate) {
	if (!defined($api_permanent_delete_test_gate)) {
		define($api_permanent_delete_test_gate, true);
	}
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/dry_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/permanent_delete.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

// The routes with a field permanent, by id.
function api_permanent_delete_test_routes()
{
	$found = array();

	foreach (array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes()) as $route) {
		if (in_array('permanent', array_column($route['params'] ?? array(), 'name'), true)) {
			$found[$route['id']] = $route;
		}
	}

	return $found;
}

function api_permanent_delete_test_callers()
{
	return array(
		'key'         => array('id' => 1, 'kind' => 'server'),
		'team device' => array('id' => 2, 'device' => array('id' => 4, 'oauth_client_id' => 0)),
		'sign-in'     => array('id' => 3, 'device' => array('id' => 9, 'oauth_client_id' => '12'))
	);
}

// Runs $work as one of the callers, and leaves no caller behind.
function api_permanent_delete_test_as($caller, $scopes, $work)
{
	api_current_app(api_permanent_delete_test_callers()[$caller]);
	api_current_scopes($scopes);

	try {
		return $work();
	} finally {
		api_current_app(false);
		api_current_scopes(array());
		api_permanent_withheld(false);
	}
}

// What the handler is given of $input.
function api_permanent_delete_test_values($route, $arguments)
{
	$split = pg_mcp_arguments($route, $arguments);
	$checked = api_validate_collect(array('path_values' => $split['path']) + $route, $split['input'], $split['body_keys']);

	return empty($checked['errors']) ? api_permanent_gate($route, $checked['values']) : null;
}

function test_api_permanent_delete_who_may()
{
	$callers = api_permanent_delete_test_callers();

	pg_assert_true(api_permanent_allowed($callers['key'], array()), 'a key is not asked for the permission');
	pg_assert_true(api_permanent_allowed($callers['team device'], array()), 'nor a team devices session');
	pg_assert_true(api_permanent_allowed(null, array()), 'nor a run without an application');
	pg_assert_false(api_permanent_allowed($callers['sign-in'], array('products:write', 'pages:write')), 'a write permission is not enough');
	pg_assert_true(api_permanent_allowed($callers['sign-in'], array('records:delete_permanently')));

	foreach ($callers as $name => $app) {
		pg_assert_same(pg_mcp_money_open($app['device'] ?? null), api_permanent_allowed($app, array()), $name . ': the caller is told as for the money tools');
	}
}

// Every route that declares the field falls under the rule by itself, for
// every value the route reads as true, in the query and the body form.
function test_api_permanent_delete_holds_every_route_and_value()
{
	$routes = api_permanent_delete_test_routes();

	foreach (array('products.delete', 'product_groups.delete', 'pages.delete', 'short_links.delete') as $id) {
		pg_assert_true(isset($routes[$id]) && isset($routes[$id . '_post']), $id . ' and its twin');
	}

	$values = array(true, 'true', 'TRUE', ' True ', 1, '1', 1.0, 'yes', 'on', 'enabled', false, 'false', 0, '0', 'no', 'off', 'disabled', null, '', 'maybe', 2, 'evet', array(true));

	foreach ($routes as $id => $route) {
		$param = array_column($route['params'], null, 'name')['permanent'];

		pg_assert_same('bool', $param['type'], $id . ': permanent is a switch');
		pg_assert_true(empty($param['default']) && ($route['method'] !== 'GET'), $id . ' does not delete for good by default');

		$true = 0;

		foreach ($values as $value) {
			$what = $id . ' ' . var_export($value, true);
			$read = function () use ($route, $value) {
				return api_permanent_delete_test_values($route, array('id' => 3, 'permanent' => $value));
			};

			$key = api_permanent_delete_test_as('key', array(), $read);
			$true += !empty($key['permanent']) ? 1 : 0;

			pg_assert_same($key, api_permanent_delete_test_as('team device', array(), $read), $what . ': a team device as a key');
			pg_assert_same($key, api_permanent_delete_test_as('sign-in', array('records:delete_permanently'), $read), $what . ': with the permission as a key');

			$without = api_permanent_delete_test_as('sign-in', array('products:write', 'pages:write'), $read);

			pg_assert_true(empty($without['permanent']), $what . ': never for good without it');
			pg_assert_same($key === null, $without === null, $what . ': refused or read alike');
		}

		pg_assert_same(10, $true, $id . ': the ten values of true');
	}
}

// Every road to a handler validates with api_validate_input(), which ends in
// the gate.
function test_api_permanent_delete_stands_in_the_validation()
{
	$router = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/router.php');
	$start = strpos($router, 'function api_validate_input(');
	$body = substr($router, $start, strpos($router, "\n}\n", $start) - $start);

	pg_assert_contains('return api_permanent_gate($route, $checked[\'values\']);', $body);

	foreach (array('includes/api/bootstrap.php', 'includes/mcp/tools.php') as $file) {
		pg_assert_contains('= api_validate_input($route, ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_api_permanent_delete_the_answer_says_so()
{
	$route = api_permanent_delete_test_routes()['short_links.delete'];

	$before = count((array) api_answer_warnings());

	api_permanent_delete_test_as('key', array(), function () use ($route) {
		return api_permanent_delete_test_values($route, array('id' => 3, 'permanent' => true));
	});

	pg_assert_same($before, count((array) api_answer_warnings()), 'nothing to say to a key');

	$held = api_permanent_delete_test_as('sign-in', array(), function () use ($route) {
		api_permanent_delete_test_values($route, array('id' => 3, 'permanent' => true));

		return array(api_permanent_withheld(), api_permanent_fail_message('already_recycled', 'In the bin.'), api_permanent_fail_message('not_found', 'None.'));
	});

	$said = (array) api_answer_warnings();
	$said = end($said);

	pg_assert_contains('goes to the Recycle Bin and is not deleted', $said);
	pg_assert_contains('delete it from the Recycle Bin in the panel, or connect the application again', $said);
	pg_assert_same(true, $held[0]);
	pg_assert_contains('In the bin. It stays there', $held[1], 'a record already in the bin');
	pg_assert_same('None.', $held[2], 'another refusal is left alone');

	$plain = api_permanent_delete_test_as('sign-in', array(), function () use ($route) {
		api_permanent_delete_test_values($route, array('id' => 3));

		return array(api_permanent_withheld(), api_permanent_fail_message('already_recycled', 'In the bin.'), api_permanent_fail_message('recycle_bin_unavailable', 'Send permanent=true.'));
	});

	pg_assert_same(array(false, 'In the bin.'), array_slice($plain, 0, 2), 'a call for the bin is answered as ever');
	pg_assert_true(strpos($plain[2], 'permanent=true') === false, 'no advice that would change nothing');

	$key = api_permanent_delete_test_as('key', array(), function () {
		return api_permanent_fail_message('recycle_bin_unavailable', 'Send permanent=true.');
	});

	pg_assert_same('Send permanent=true.', $key);
}

// The field is no part of the tool of a caller who may not use it, and
// nothing else of the tool speaks of deleting for good.
function test_api_permanent_delete_the_tool_hides_the_field()
{
	foreach (api_permanent_delete_test_routes() as $id => $route) {
		$tool = function () use ($route) {
			return pg_mcp_tool_from_route($route);
		};

		foreach (array(array('key', array()), array('team device', array()), array('sign-in', array('records:delete_permanently'))) as $open) {
			$shown = (array) api_permanent_delete_test_as($open[0], $open[1], $tool)['inputSchema']['properties'];

			pg_assert_true(isset($shown['permanent']), $id . ': shown to ' . $open[0]);
		}

		$hidden = api_permanent_delete_test_as('sign-in', array('products:write'), $tool);

		pg_assert_same(0, preg_match('/permanent|outright|cannot be undone/i', (string) pg_mcp_json_encode($hidden)), $id . ': not a word of it without the permission');
	}
}
