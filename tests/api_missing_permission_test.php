<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the permission a caller lacks for a tool
 * (includes/api/missing_permission.php): which one, where it is ticked, and
 * how tools_find, tools_describe, a call by name and the agent guide say it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/dry_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

function api_missing_test_schema()
{
	return array_merge(api_schema(), ws_api_routes());
}

// A connection by sign-in on a site with the Workspace on.
function api_missing_test_facts($more = array())
{
	$groups = api_scope_groups() + ws_scope_groups();
	$all = array();

	foreach ($groups as $group) {
		$all = array_merge($all, array_values(array_filter(array($group['read'], $group['write']), 'strlen')));
	}

	return $more + array('kind' => 'oauth', 'groups' => $groups, 'off' => array(), 'ceiling' => $all, 'owner' => $all, 'screen' => 'Application Access');
}

// The owner's connection: the Workspace without the Tasks.
function api_missing_test_scopes()
{
	return array('workspace:read', 'workspace:write');
}

function api_missing_test_map($more = array(), $money = false)
{
	return api_missing_map(api_missing_test_schema(), api_missing_test_scopes(), api_missing_test_facts($more), $money);
}

function test_api_missing_permission_where_it_is_ticked()
{
	$facts = api_missing_test_facts();
	$without = array_values(array_diff($facts['ceiling'], array('tasks:write')));

	pg_assert_same('tasks:write', api_missing_test_map()['workspace.tasks.create']['permission']);
	pg_assert_same('Tasks · Read and write', api_missing_test_map()['workspace.tasks.create']['label'], 'as the consent screen writes it');

	pg_assert_same('The person connects this application again and ticks it on the consent screen.', api_missing_where('tasks:write', $facts));
	pg_assert_contains('"Application Access" screen; then the person connects', api_missing_where('tasks:write', array('ceiling' => $without) + $facts), 'the site first');
	pg_assert_contains('no such right', api_missing_where('tasks:write', array('owner' => $without) + $facts), 'the account first');
	pg_assert_contains('ticks it for this application', api_missing_where('tasks:write', array('kind' => 'server') + $facts), 'a key is ticked on the panel');
}

// What nobody can tick for this caller is not named as missing.
function test_api_missing_permission_leaves_out_what_cannot_be_given()
{
	$map = api_missing_test_map(array('off' => array('products:read', 'products:write')));

	pg_assert_false(isset($map['products.list']), 'the shop is off');
	pg_assert_false(isset($map['workspace.messages.create']), 'a held permission');

	foreach (api_missing_test_schema() as $route) {
		if (!empty($route['moves_money']) || !empty($route['makes_media']) || (isset($route['mcp']) && ($route['mcp'] !== true)) || ($route['scope'] ?? '') === 'webhooks:manage') {
			pg_assert_false(isset($map[$route['id']]), $route['id'] . ' is not named');
		}
	}
}

function test_api_missing_permission_tools_find_names_it()
{
	$schema = api_missing_test_schema();
	$routes = pg_mcp_routes_for($schema, api_missing_test_scopes(), false, false);
	$missing = pg_mcp_missing_tools($schema, api_missing_test_map());

	$answer = pg_mcp_compact_target($routes, 'tools_find', array('words' => 'create task'), null, $missing)['answer'];
	pg_assert_same('tasks:write', $answer['missing'][0]['permission']);
	pg_assert_true(in_array('workspace_tasks_create', $answer['missing'][0]['tools'], true), 'the tool is named');
	pg_assert_contains('consent screen', $answer['missing'][0]['where']);

	$area = pg_mcp_compact_target($routes, 'tools_find', array('area' => 'products'), null, $missing);
	pg_assert_true(!empty($area['answer']['missing']), 'an area the connection holds no tool of answers what is missing');

	$held = pg_mcp_compact_target($routes, 'tools_find', array('words' => 'write a message'), null, array());
	pg_assert_false(isset($held['answer']['missing']), 'a caller that lacks nothing sees no such key');

	$names = array();

	foreach ($schema as $route) {
		$names[pg_mcp_tool_name($route['id'])] = true;
	}

	foreach ($missing as $name => $route) {
		pg_assert_true(isset($names[$name]) && !isset($routes[$name]), $name . ' exists and is not held');
	}
}

function test_api_missing_permission_describe_and_call()
{
	$schema = api_missing_test_schema();
	$routes = pg_mcp_routes_for($schema, api_missing_test_scopes(), false, false);
	$missing = pg_mcp_missing_tools($schema, api_missing_test_map());

	$described = pg_mcp_compact_describe($routes, array('workspace_tasks_create', 'nope'), $missing);
	pg_assert_same(array('nope'), $described['unknown'], 'only a name that is no tool');
	pg_assert_same(array('workspace_tasks_create'), $described['missing'][0]['tools']);

	$refusal = pg_mcp_missing_tool_refusal($missing, 'workspace_tasks_create', 'name');
	pg_assert_same(array(403, 'insufficient_scope'), array($refusal[0], $refusal[1]));
	pg_assert_contains('Tasks · Read and write (tasks:write)', $refusal[2]);
	pg_assert_same(null, pg_mcp_missing_tool_refusal($missing, 'nope'));
	pg_assert_same(null, pg_mcp_missing_tool_refusal($missing, 'orders_create'), 'a money tool keeps its own refusal');
}

function test_api_missing_permission_guide_names_it()
{
	$registry = pg_agent_guide_registry();
	$modules = array('workspace', 'store');
	$ids = api_guide_route_ids_for(api_missing_test_schema(), api_missing_test_scopes(), false);
	$listed = pg_agent_guide_listed($registry, $ids, $modules);

	$topic = pg_agent_guide_answer($registry, $listed, $modules, 'workspace', '', $ids, api_missing_test_map())['body']['text'];
	pg_assert_contains('## Not on this connection', $topic);
	pg_assert_contains('Tasks · Read and write (tasks:write): workspace_tasks_create', $topic);
	pg_assert_contains('consent screen', $topic);

	$list = pg_agent_guide_answer($registry, $listed, $modules, '', '', $ids, api_missing_test_map())['body']['text'];
	pg_assert_contains('# Permissions this connection lacks', $list);
	pg_assert_contains('Tasks (read, write)', $list);

	$whole = pg_agent_guide_answer($registry, $listed, $modules, 'workspace', '', $ids)['body']['text'];
	pg_assert_false(strpos($whole, 'Not on this connection'), 'a caller that lacks nothing reads the topic alone');
}

// A proposal's answer says where the person finds the card.
function test_api_proposal_answer_links_to_the_card()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_proposals.php');

	pg_assert_contains('/workspace.php?channel=7&message=31', ws_api_proposal_url(7, 31, 0), 'in a channel');
	pg_assert_contains('/workspace_tasks.php?task=12', ws_api_proposal_url(0, 0, 12), 'on a task');
	pg_assert_same('string', ws_api_proposal_schema()['url']);
}
