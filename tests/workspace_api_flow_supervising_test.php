<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for supervising flows over the API: a flow's last_run, next_run and
 * changed (GET /workspace/flows, GET /workspace/flows/{id}), the runs of
 * every flow (GET /workspace/flow-runs), and the read mark of a flow's
 * finished-run lines, given only from the person's own session.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

// The source of a function, as written.
function ws_api_flow_supervising_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// The routes, by id.
function ws_api_flow_supervising_test_routes()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	return $routes;
}

// A draft differs from its live version when anything in it does, and a
// flow never published always holds something new.
function test_ws_flow_draft_changed()
{
	$graph = ws_flow_graph_normalize(array(
		'nodes' => array(array('id' => 'start', 'kind' => 'manual'), array('id' => 'stop', 'kind' => 'end')),
		'edges' => array(array('from' => 'start', 'to' => 'stop')),
	));
	$moved = $graph;
	$moved['nodes'][1]['x'] = (int) ($moved['nodes'][1]['x'] ?? 0) + 40;

	pg_assert_false(ws_flow_draft_changed($graph, $graph), 'the same graph');
	pg_assert_true(ws_flow_draft_changed($moved, $graph), 'a box moved');
	pg_assert_true(ws_flow_draft_changed($graph, null), 'never published');
	pg_assert_true(ws_flow_draft_changed(ws_flow_graph_empty(), $graph), 'emptied');

	// The flow screen says it the same way.
	pg_assert_true(strpos(ws_api_flow_supervising_test_source('ws_flow_detail'), 'ws_flow_draft_changed($draft, $live)') !== false, 'the screen asks the same');
}

// The status filter of both run lists.
function test_ws_flow_runs_status_where()
{
	pg_assert_same(array("status IN ('running', 'waiting')"), ws_flow_runs_status_where('open'));
	pg_assert_same(array("status = 'failed'"), ws_flow_runs_status_where('failed'));
	pg_assert_same(array("status = 'left'"), ws_flow_runs_status_where('left'));
	pg_assert_same(array(), ws_flow_runs_status_where(''));
	pg_assert_same(array(), ws_flow_runs_status_where("x' OR 1=1"), 'nothing outside the statuses');

	foreach (array('ws_flow_runs_list', 'ws_flow_runs_across') as $name) {
		$source = ws_api_flow_supervising_test_source($name);

		pg_assert_true(strpos($source, 'ws_flow_runs_status_where(') !== false, $name . ' filters the same way');
		pg_assert_true(strpos($source, 'ws_flow_runs_scan(') !== false, $name . ' pages the same way');
		pg_assert_true(strpos($source, 'ws_flow_run_access($viewer, $flow, $run)') !== false, $name . ' reads each run with its own flow');
	}
}

// No flow, no read and no runs.
function test_ws_flow_runs_across_without_flows()
{
	pg_assert_same(array('rows' => array(), 'next' => null), ws_flow_runs_across(array('id' => 1, 'member' => true), array()));
}

// A flow carries last_run, next_run and changed, in the list and alone.
function test_ws_api_flow_supervising_fields()
{
	$schema = ws_api_flow_schema();

	pg_assert_same('WorkspaceFlowRun?', $schema['last_run']);
	pg_assert_same('datetime?', $schema['next_run']);
	pg_assert_same('boolean?', $schema['changed']);

	foreach (array('ws_api_flows_list', 'ws_api_flow_answer') as $name) {
		pg_assert_true(strpos(ws_api_flow_supervising_test_source($name), 'ws_api_flows_supervision($viewer, ') !== false, $name . ' fills them');
	}

	$source = ws_api_flow_supervising_test_source('ws_api_flows_supervision');

	pg_assert_true(strpos($source, 'ws_flow_last_runs($viewer, $rows)') !== false, 'the panel\'s last run');
	pg_assert_true(strpos($source, 'ws_flows_next_runs(ws_flows_next_run_ids(') !== false, 'the panel\'s next run');
	pg_assert_true(strpos($source, "'edit') ? !empty(\$changed[\$id]) : null") !== false, 'changed only for whoever may change it');
	pg_assert_same(array(), ws_api_flows_changed(array(array('id' => 3, 'access' => 'run'))), 'no read for a flow they may not change');
	pg_assert_same(array(), ws_api_flow_version_numbers(array(array('version_id' => 0))), 'no read without a version');
}

// GET /workspace/flow-runs: a read tool beside the runs of one flow.
function test_ws_api_flow_runs_all_route()
{
	$routes = ws_api_flow_supervising_test_routes();
	$route = $routes['workspace.flow_runs.all'];

	pg_assert_same('GET', $route['method']);
	pg_assert_same('/workspace/flow-runs', $route['path']);
	pg_assert_same('workspace:read', $route['scope']);
	pg_assert_same(array('list' => 'WorkspaceFlowRun'), $route['returns']);
	pg_assert_true(pg_mcp_route_is_offered($route), 'a tool');

	$params = array();

	foreach ($route['params'] as $param) {
		$params[$param['name']] = $param;
	}

	pg_assert_same(array('status', 'cursor', 'limit', 'request'), array_keys($params));

	foreach ($route['params'] as $param) {
		if ($param['name'] === 'status') {
			pg_assert_same(array('open', 'running', 'waiting', 'done', 'failed', 'cancelled', 'left'), $param['values'], 'the statuses of one flow\'s list');
		}
	}

	pg_assert_same($routes['workspace.flow_runs.list']['params'][1]['values'], $params['status']['values'], 'the same as one flow\'s list');
}

// Only the person's own team devices session marks a flow's finished-run
// lines read: a key or a connection reading it leaves them unread.
function test_ws_api_flows_get_read_mark_is_the_persons()
{
	$source = ws_api_flow_supervising_test_source('ws_api_flows_get');

	pg_assert_true(strpos($source, 'ws_api_device_writes_as_person(') !== false, 'the team devices session only');
	pg_assert_true(strpos($source, 'ws_api_device_writes_as_person(') < strpos($source, 'ws_notice_flow_read('), 'asked before the mark');
	pg_assert_true(strpos($source, 'ws_api_is_assistant()') === false, 'not only the assistants are kept out');

	pg_assert_false(ws_api_device_writes_as_person(null), 'an application key');
	pg_assert_false(ws_api_device_writes_as_person(array('id' => 4, 'oauth_client_id' => 2)), 'an OAuth connection');
	pg_assert_true(ws_api_device_writes_as_person(array('id' => 4, 'oauth_client_id' => 0)), 'the team devices session');
}
