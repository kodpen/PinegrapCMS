<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's web start address in the external API
 * (includes/workspace/api_flows.php): read and renewed by whoever may edit
 * the flow from their own team devices session only, no MCP tool, since
 * the address starts runs in the owner's name. The handlers reach the
 * panel's own functions (flow_web_start.php). Nothing here reads the
 * database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows_alone.php');

function workspace_api_flow_web_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function workspace_api_flow_web_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1)));
}

// Both routes: the person's own session, no MCP tool; the renewal
// rehearses.
function test_ws_api_flow_web_address_routes()
{
	$expected = array(
		'workspace.flows.web_address'       => array('GET', '/workspace/flows/{id}/web-address', 'workspace:read', 'ws_api_flows_web_address'),
		'workspace.flows.web_address_renew' => array('POST', '/workspace/flows/{id}/web-address/renew', 'workspace:write', 'ws_api_flows_web_address_renew'),
	);

	foreach ($expected as $id => $shape) {
		$route = workspace_api_flow_web_route($id);

		pg_assert_true(is_array($route), $id . ' declared');
		pg_assert_same($shape, array($route['method'], $route['path'], $route['scope'], $route['handler']), $id);
		pg_assert_true(function_exists($route['handler']), $id . ' has its handler');
		pg_assert_false(pg_mcp_route_is_offered($route), $id . ' is no MCP tool');
		pg_assert_same('WorkspaceFlowWebAddress', $route['returns'], $id);
		pg_assert_same($route['method'] === 'POST', !empty($route['dry_run']), $id . ': the write rehearses');
		pg_assert_contains('team devices session', $route['description'], $id . ' says who may call it');
	}

	$objects = ws_openapi_objects();
	pg_assert_same('ws_api_flow_web_address_schema', $objects['WorkspaceFlowWebAddress'] ?? null, 'the object is declared');
	pg_assert_true(isset(ws_flows_alone_openapi_objects()['WorkspaceFlowWebAddress']), 'and goes with the flows alone');
}

// The person's own session first, then the edit right, then the panel's
// own functions; the renewal stops a rehearsal before it writes.
function test_ws_api_flow_web_address_handlers()
{
	$read = workspace_api_flow_web_source('ws_api_flows_web_address');
	$gate = strpos($read, 'ws_api_own_words_only(');
	$edit = strpos($read, 'ws_api_flow_editable(');
	$address = strpos($read, 'ws_flow_web_address(');
	pg_assert_true(($gate !== false) && ($edit !== false) && ($address !== false) && ($gate < $edit) && ($edit < $address), 'read: the session, the edit right, the panel\'s address');

	$renew = workspace_api_flow_web_source('ws_api_flows_web_address_renew');
	$gate = strpos($renew, 'ws_api_own_words_only(');
	$edit = strpos($renew, 'ws_api_flow_editable(');
	$check = strpos($renew, 'ws_flow_web_renew_check(');
	$stop = strpos($renew, 'api_dry_run_stop(');
	$write = strpos($renew, 'ws_flow_web_renew(');
	pg_assert_true(($gate !== false) && ($gate < $edit) && ($edit < $check) && ($check < $stop) && ($stop < $write), 'renew: the session, the edit right, the check, the rehearsal, the write');
	pg_assert_contains('ws_api_as_owner(', $renew, 'the Site Log line carries the person\'s name');
	pg_assert_contains('team devices session (POST /auth/login)', $renew, 'the refusal names the session');

	pg_assert_contains('ws_flow_web_renew_check(', workspace_api_flow_web_source('ws_flow_web_renew_write'), 'the panel runs the same check');
}

function test_ws_api_flow_web_address_present()
{
	$present = ws_api_flow_web_address_present(7, '', false);
	pg_assert_same(array('flow_id' => 7, 'url' => null, 'starts_runs' => false, 'known_before' => false), $present, 'no address yet');

	$present = ws_api_flow_web_address_present(7, 'https://x.test/pg/flow_start.php?flow=7&key=ab', true);
	pg_assert_same('https://x.test/pg/flow_start.php?flow=7&key=ab', $present['url']);
	pg_assert_true($present['starts_runs'], 'live and started by its address');

	pg_assert_same(array_keys($present), array_keys(ws_api_flow_web_address_schema()), 'the object\'s fields');
}

// Whether a call to the address starts a run now: a live flow whose live
// version starts with a web box.
function test_ws_api_flow_web_address_starts_runs()
{
	$web = array('nodes' => array(array('id' => 'n1', 'kind' => 'web', 'config' => array())));
	$hand = array('nodes' => array(array('id' => 'n1', 'kind' => 'manual', 'config' => array())));

	pg_assert_true(ws_flow_web_starts_runs('live', $web), 'live, a web start');
	pg_assert_false(ws_flow_web_starts_runs('paused', $web), 'paused');
	pg_assert_false(ws_flow_web_starts_runs('draft', $web), 'a draft');
	pg_assert_false(ws_flow_web_starts_runs('live', $hand), 'started by hand');
	pg_assert_false(ws_flow_web_starts_runs('live', null), 'no live version');
}
