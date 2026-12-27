<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site API, MCP and Pinegrap AI take and give of a flow's
 * top to bottom layout, its variables and its return arrows: the draft write
 * (ws_api_flow_input()), the graph as the API hands it out, the draft patch
 * (ws_flow_patch_apply(): connect with back, declare), a proposed flow
 * (ws_flow_draft_proposal_input()), propose_flow's schema and graph, a
 * template beside a layout, and the routes' parameters, descriptions and
 * MCP offer.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

// A small flow: a start, a step that may be returned to, a check, an end.
function workspace_flow_api_audit_graph($extra = array())
{
	return ws_flow_graph_normalize($extra + array(
		'nodes' => array(
			array('id' => 'start', 'kind' => 'manual', 'x' => 96, 'y' => 96),
			array('id' => 'ask', 'kind' => 'post', 'x' => 384, 'y' => 96, 'config' => array('channel_id' => 3, 'body' => 'Hi')),
			array('id' => 'check', 'kind' => 'post', 'x' => 672, 'y' => 96, 'config' => array('channel_id' => 3, 'body' => 'Again?')),
			array('id' => 'done', 'kind' => 'end', 'x' => 960, 'y' => 96),
		),
		'edges' => array(
			array('from' => 'start', 'to' => 'ask', 'on' => 'next'),
			array('from' => 'ask', 'to' => 'check', 'on' => 'done'),
			array('from' => 'check', 'to' => 'done', 'on' => 'done'),
		),
	));
}

// The route of an id, from the Workspace's list.
function workspace_flow_api_audit_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

// A parameter of a route, by name.
function workspace_flow_api_audit_param($route, $name)
{
	foreach ((array) $route['params'] as $param) {
		if ($param['name'] === $name) {
			return $param;
		}
	}

	return null;
}

function workspace_flow_api_audit_keys()
{
	return ws_flow_ai_setting_keys(ws_flow_kind_catalogue());
}

// The draft write takes the layout as a part of its own: down kept, right
// (or any other word) the left to right that is no key; left out, the
// draft's own is kept, also when boxes are replaced.
function test_workspace_flow_api_layout_part()
{
	$current = array('draft' => json_encode(workspace_flow_api_audit_graph(array('layout' => 'down'))));

	$kept = ws_api_flow_input(array('nodes' => array(array('id' => 'start', 'kind' => 'manual'))), $current);
	pg_assert_same('down', $kept['graph']['layout'] ?? '', 'boxes replaced, the layout kept');

	$right = ws_api_flow_input(array('layout' => 'right'), $current);
	pg_assert_false(array_key_exists('layout', $right['graph']), 'right is left to right, no key');
	pg_assert_same(4, count($right['graph']['nodes']), 'the boxes kept');

	$down = ws_api_flow_input(array('layout' => 'down'));
	pg_assert_same('down', ws_flow_graph_normalize($down['graph'])['layout'] ?? '', 'a new flow top to bottom');

	$odd = ws_api_flow_input(array('layout' => array('down')), $current);
	pg_assert_false(array_key_exists('layout', $odd['graph']), 'a list is no layout');
}

// The API names the layout on every graph it hands out, and its schema
// names it and a return arrow's back.
function test_workspace_flow_api_graph_present_layout_and_back()
{
	$graph = workspace_flow_api_audit_graph();
	$graph['edges'][] = array('from' => 'check', 'to' => 'ask', 'on' => 'done', 'back' => 3);
	$graph = ws_flow_graph_normalize($graph);

	$right = ws_api_flow_graph_present($graph, true);
	pg_assert_same('right', $right['layout'], 'left to right named');
	pg_assert_same(3, $right['edges'][3]['back'], 'the count of a return arrow');

	$graph['layout'] = 'down';
	pg_assert_same('down', ws_api_flow_graph_present($graph, true)['layout'], 'top to bottom');

	$schema = ws_api_flow_graph_schema();
	pg_assert_same('string', $schema['layout'], 'the schema names the layout');
	pg_assert_same('integer', $schema['edges'][0]['back'], 'and back on an arrow');
}

// The routes take what the graph keeps, and say so.
function test_workspace_flow_api_routes_take_the_new_parts()
{
	$create = workspace_flow_api_audit_route('workspace.flows.create');
	$update = workspace_flow_api_audit_route('workspace.flows.update');

	foreach (array($create, $update) as $route) {
		$layout = workspace_flow_api_audit_param($route, 'layout');
		pg_assert_same(array('right', 'down'), $layout['values'] ?? null, $route['id'] . ' takes the layout');

		$edges = workspace_flow_api_audit_param($route, 'edges');
		pg_assert_same('integer', $edges['of']['back'] ?? null, $route['id'] . ': back on an arrow');

		$nodes = workspace_flow_api_audit_param($route, 'nodes');
		pg_assert_contains('GET /workspace/flow-kinds', $nodes['description'], 'the kinds are the catalogue\'s');
		pg_assert_false(strpos($nodes['description'], 'record_get, ai or end') !== false, 'no list of kinds that goes stale');

		pg_assert_contains('set_variable, which changes one', $route['details'], 'the details name the box');
		pg_assert_contains('layout: down', $route['details']);
		pg_assert_contains('bad_return', $route['details']);
	}

	pg_assert_true(workspace_flow_api_audit_param($update, 'variables') !== null, 'the update takes variables');
	pg_assert_same(null, workspace_flow_api_audit_param($create, 'variables'), 'the create leaves them to the update');
	pg_assert_contains('Leave rules and variables are written to the draft it makes', $create['details']);

	$get = workspace_flow_api_audit_route('workspace.flows.get');

	foreach (array('bad_reference', 'bad_variable', 'bad_return', 'member_kind') as $code) {
		pg_assert_contains($code, $get['details'], 'problem code ' . $code);
	}

	$patch = workspace_flow_api_audit_route('workspace.flows.patch');
	pg_assert_contains('{op: declare, variable: {name, kind, start}}', $patch['description']);
	pg_assert_contains('{op: connect, from, to, on, back}', $patch['description']);
	pg_assert_same('integer', workspace_flow_api_audit_param($patch, 'changes')['of']['back']);
}

// The variables' two routes are MCP tools now, each within the budget.
function test_workspace_flow_api_variables_are_tools()
{
	foreach (array('workspace.flow_variables.list', 'workspace.flow_variables.update') as $id) {
		$route = workspace_flow_api_audit_route($id);

		pg_assert_false(array_key_exists('mcp', $route), $id . ' is offered');
		pg_assert_same(array(), pg_mcp_tool_over_budget(pg_mcp_tool_from_route($route)), $id . ' fits');
	}

	pg_assert_true(!empty(workspace_flow_api_audit_route('workspace.flow_variables.update')['dry_run']), 'the correction rehearses');
}

// A template's graph is its own: a layout sent beside it is refused, as
// boxes are.
function test_workspace_flow_api_template_refuses_a_layout()
{
	$made = ws_api_flow_from_template(array(), array('template' => 'x', 'layout' => 'down'), array());

	pg_assert_false($made['ok']);
	pg_assert_same('template', $made['field']);
}

// The patch draws a return arrow with its count, sets the count of one
// there, and takes it away when connect comes without one; remove never
// reads back.
function test_workspace_flow_api_patch_return_arrow()
{
	$keys = workspace_flow_api_audit_keys();
	$made = ws_flow_patch_apply(workspace_flow_api_audit_graph(), array(
		array('op' => 'connect', 'from' => 'check', 'to' => 'ask', 'on' => 'done', 'back' => 3),
	), $keys);

	pg_assert_true($made['ok'], $made['error']);
	pg_assert_same(array('from' => 'check', 'to' => 'ask', 'on' => 'done', 'back' => 3), $made['graph']['edges'][3], 'the return arrow kept');
	pg_assert_same(3, $made['ops'][0]['back'], 'the op kept as read');
	pg_assert_same(array(), array_values(array_filter(ws_flow_problems($made['graph']), function ($problem) {
		return in_array($problem['code'], array('cycle', 'bad_return'), true);
	})), 'a counted return is no cycle');

	$again = ws_flow_patch_apply($made['graph'], array(array('op' => 'connect', 'from' => 'check', 'to' => 'ask', 'on' => 'done', 'back' => '5')), $keys);
	pg_assert_same(4, count($again['graph']['edges']), 'the same arrow, not a second');
	pg_assert_same(5, $again['graph']['edges'][3]['back'], 'its count set');

	$plain = ws_flow_patch_apply($made['graph'], array(array('op' => 'connect', 'from' => 'check', 'to' => 'ask', 'on' => 'done')), $keys);
	pg_assert_false(array_key_exists('back', $plain['graph']['edges'][3]), 'connect without back takes the count away');

	$removed = ws_flow_patch_apply($made['graph'], array(array('op' => 'remove', 'from' => 'check', 'to' => 'ask', 'back' => 3)), $keys);
	pg_assert_true($removed['ok'], $removed['error']);
	pg_assert_same(3, count($removed['graph']['edges']), 'removed');
	pg_assert_false(array_key_exists('back', $removed['ops'][0]), 'remove keeps no back');

	$zero = ws_flow_ai_edge(array('from' => 'a', 'to' => 'b', 'back' => 0));
	pg_assert_false(array_key_exists('back', $zero), '0 is an arrow that leads on');
	pg_assert_same(0, ws_flow_ai_edge(array('from' => 'a', 'to' => 'b', 'back' => 'x'))['back'], 'a count that is no number is kept for the check');
}

// declare adds a variable or declares the one of its name again, so a
// "Set a variable" box added in the same patch reads a declared one.
function test_workspace_flow_api_patch_declare()
{
	$keys = workspace_flow_api_audit_keys();
	$made = ws_flow_patch_apply(workspace_flow_api_audit_graph(), array(
		array('op' => 'declare', 'variable' => array('name' => 'sent', 'kind' => 'number', 'start' => '2')),
		array('op' => 'add', 'id' => 'count', 'kind' => 'set_variable', 'settings' => array('name' => 'sent', 'op' => 'add', 'value' => '1')),
		array('op' => 'connect', 'from' => 'ask', 'to' => 'count', 'on' => 'done'),
		array('op' => 'connect', 'from' => 'count', 'to' => 'check', 'on' => 'done'),
		array('op' => 'remove', 'from' => 'ask', 'to' => 'check'),
	), $keys);

	pg_assert_true($made['ok'], $made['error']);
	pg_assert_same(array(array('name' => 'sent', 'kind' => 'number', 'start' => '2')), $made['graph']['variables'], 'declared');
	pg_assert_same(array(), ws_flow_problems($made['graph']), 'the box reads a declared variable');
	pg_assert_same(array('op' => 'declare', 'variable' => array('name' => 'sent', 'kind' => 'number', 'start' => '2')), $made['ops'][0], 'kept as read');

	$again = ws_flow_patch_apply($made['graph'], array(
		array('op' => 'declare', 'variable' => array('name' => 'note', 'kind' => 'text')),
		array('op' => 'declare', 'variable' => array('name' => 'sent', 'kind' => 'number', 'start' => '10')),
	), $keys);
	pg_assert_same(array('sent', 'note'), array_column($again['graph']['variables'], 'name'), 'the same name in its place');
	pg_assert_same('10', $again['graph']['variables'][0]['start'], 'declared again');

	foreach (array(array('name' => 'Sent', 'kind' => 'number'), array('name' => 'sent', 'kind' => 'list'), 'sent') as $variable) {
		$refused = ws_flow_patch_apply($made['graph'], array(array('op' => 'declare', 'variable' => $variable)), $keys);
		pg_assert_false($refused['ok'], var_export($variable, true));
		pg_assert_contains('changes[0]: variable is {name, kind, start}', $refused['error']);
	}

	$lines = ws_flow_patch_lines($made['ops'], $made['graph']);
	pg_assert_same('sent', $lines[0]['text'], 'the card names the variable');
}

// A proposed flow keeps its variables and its layout; a layout beside a
// template is refused, as boxes are.
function test_workspace_flow_api_proposal_keeps_variables_and_layout()
{
	$variables = array(array('name' => 'sent', 'kind' => 'number', 'start' => '0'));
	$input = ws_flow_draft_proposal_input(array('type' => 'flow', 'action' => 'draft', 'data' => array(
		'name'      => 'Count',
		'nodes'     => array(array('id' => 'start', 'kind' => 'manual', 'x' => 96, 'y' => 96)),
		'variables' => $variables,
		'layout'    => 'down',
	)));

	pg_assert_true($input['ok'], $input['error']);
	pg_assert_same($variables, ws_flow_graph_normalize($input['data']['graph'])['variables'], 'variables kept');
	pg_assert_same('down', $input['data']['graph']['layout'] ?? '', 'layout kept');

	$listless = ws_flow_draft_proposal_input(array('type' => 'flow', 'data' => array('variables' => 'sent')));
	pg_assert_false($listless['ok'], 'variables is a list');

	$template = ws_flow_draft_proposal_input(array('type' => 'flow', 'data' => array('template' => 'quote_approval', 'layout' => 'down')));
	pg_assert_false($template['ok'], 'a layout beside a template');
}

// propose_flow offers variables and a return arrow's count, and the graph
// it makes keeps both.
function test_workspace_flow_api_propose_flow_variables_and_back()
{
	$tool = ws_flow_ai_tool(ws_flow_kind_catalogue());
	$params = $tool['function']['parameters']['properties'];

	pg_assert_same('integer', $params->arrows['items']['properties']->back['type'], 'back on an arrow');
	pg_assert_same(ws_flow_variable_kinds(), $params->variables['items']['properties']->kind['enum'], 'variables of the kinds');
	pg_assert_true(isset($params->changes['items']['properties']->variable), 'declare carries a variable');
	pg_assert_contains('{{var.NAME}}', $tool['function']['description']);

	$made = ws_flow_ai_graph(array(
		'boxes'     => array(
			array('id' => 'start', 'kind' => 'manual'),
			array('id' => 'count', 'kind' => 'set_variable', 'settings' => array('name' => 'sent', 'op' => 'add', 'value' => '1')),
			array('id' => 'ask', 'kind' => 'post', 'settings' => array('channel_id' => 3, 'body' => 'Sent {{var.sent}}')),
			array('id' => 'done', 'kind' => 'end'),
		),
		'arrows'    => array(
			array('from' => 'start', 'to' => 'count', 'on' => 'next'),
			array('from' => 'count', 'to' => 'ask', 'on' => 'done'),
			array('from' => 'ask', 'to' => 'count', 'on' => 'done', 'back' => 2),
			array('from' => 'ask', 'to' => 'done', 'on' => 'done'),
		),
		'variables' => array(array('name' => 'sent', 'kind' => 'number')),
	), workspace_flow_api_audit_keys());

	pg_assert_true($made['ok'], $made['error']);
	pg_assert_same('sent', $made['graph']['variables'][0]['name'], 'declared');
	pg_assert_same(2, $made['graph']['edges'][2]['back'], 'the return arrow');
	pg_assert_same(array(), ws_flow_problems($made['graph']), 'a flow that may be published');
}
