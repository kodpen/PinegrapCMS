<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in an assistant job's calls on the external API and
 * the MCP server (includes/workspace/api_assist_jobs.php): the job's token
 * sent beside a compact tool's arguments, and the job's change limit held
 * under two calls at once.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_assist_jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Two routes as pg_mcp_routes() holds them: one reads, one writes.
function workspace_assist_job_api_hunt_routes()
{
	return array(
		'products_list' => array('id' => 'products.list', 'method' => 'GET', 'path' => '/products', 'scope' => 'products:read', 'params' => array(
			array('name' => 'limit', 'in' => 'query', 'type' => 'int'),
		)),
		'workspace_assist_jobs_changes_propose' => array('id' => WS_ASSIST_API_PROPOSE_ROUTE, 'method' => 'POST', 'path' => '/workspace/assist-jobs/{id}/changes', 'scope' => 'workspace:write', 'dry_run' => true, 'params' => array(
			array('name' => 'id', 'in' => 'path', 'type' => 'int'),
			array('name' => 'changes', 'in' => 'body', 'type' => 'list'),
		)),
	);
}

// The job's token sent beside name and arguments of tools_read and
// tools_write reaches the route it runs, as on the tool called by its name.
function test_workspace_assist_job_api_hunt_compact_carries_the_token()
{
	$routes = workspace_assist_job_api_hunt_routes();
	$token = 'pgj_5_' . str_repeat('a', 64);

	$read = pg_mcp_compact_target($routes, 'tools_read', array('name' => 'products_list', 'arguments' => array('limit' => 5), 'job' => $token));
	$split = pg_mcp_arguments($read['route'], $read['arguments']);

	pg_assert_same($token, $split['job'], 'a read carries the job');
	pg_assert_same(array('limit' => 5), $split['input'], 'the token is no input of the route');

	$write = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'workspace_assist_jobs_changes_propose', 'arguments' => array('id' => 5, 'changes' => array()), 'job' => $token));

	pg_assert_same($token, pg_mcp_arguments($write['route'], $write['arguments'])['job'], 'the job\'s change route gets its token');

	$inner = pg_mcp_compact_target($routes, 'tools_read', array('name' => 'products_list', 'arguments' => array('job' => 'pgj_inner'), 'job' => $token));

	pg_assert_same('pgj_inner', pg_mcp_arguments($inner['route'], $inner['arguments'])['job'], 'a token inside arguments is the one sent');

	$none = pg_mcp_compact_target($routes, 'tools_read', array('name' => 'products_list', 'arguments' => array('limit' => 5)));

	pg_assert_same(array('limit' => 5), $none['arguments'], 'a call without a token is left as it was');
	pg_assert_same('', pg_mcp_arguments($none['route'], $none['arguments'])['job']);

	$routes['products_list']['params'][] = array('name' => 'job', 'in' => 'query', 'type' => 'string');
	$own = pg_mcp_compact_target($routes, 'tools_read', array('name' => 'products_list', 'arguments' => array(), 'job' => $token));

	pg_assert_same(array(), $own['arguments'], 'a route with a parameter of that name is not handed the token');
}

// The job's changes are counted and kept under one lock per job and site.
function test_workspace_assist_job_api_hunt_changes_locked()
{
	pg_assert_same("CONCAT('pg_ws_assist_job_', MD5(CONCAT(DATABASE(), ':', 7)))", ws_assist_api_changes_lock_sql(7));
	pg_assert_same("CONCAT('pg_ws_assist_job_', MD5(CONCAT(DATABASE(), ':', 0)))", ws_assist_api_changes_lock_sql('x\' OR 1'), 'only a number reaches the SQL');

	$source = pg_test_function_source('ws_assist_api_changes_propose');
	$lock = strpos($source, 'GET_LOCK');
	$count = strpos($source, 'SELECT COUNT(*) FROM ws_ai_changes');
	$store = strpos($source, 'ws_changes_store(');
	$release = strrpos($source, 'RELEASE_LOCK');

	pg_assert_true(($lock !== false) && ($count !== false) && ($lock < $count), 'the lock is taken before the job\'s changes are counted');
	pg_assert_true(($store !== false) && ($release !== false) && ($store < $release), 'the lock is let go once the changes are kept');
	pg_assert_same(4, substr_count($source, 'RELEASE_LOCK'), 'every way out after the lock lets it go: limit, dry run, trial, store');
}
