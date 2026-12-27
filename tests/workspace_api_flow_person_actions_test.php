<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for flow templates saved on the site and the person's actions
 * through the external API: a draft saved as a template, renamed and
 * binned (tools), and Run now of a timed flow, a job stopped, its question
 * answered, its run undone and a change undone (the person's own team
 * devices session only, no MCP tools). Each handler meets the panel's
 * checks before its rehearsal stops and writes through the panel's own
 * function. Nothing here reads the database.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

function workspace_api_flow_person_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function workspace_api_flow_person_code($function)
{
	$code = '';

	foreach (pg_test_source_tokens(pg_test_function_source($function)) as $token) {
		$code .= pg_test_source_text($token);
	}

	return $code;
}

// The saved templates' routes: rehearsable writes and MCP tools, since a
// template holds no secret and never runs.
function test_ws_api_flow_templates_saved_routes()
{
	$expected = array(
		'workspace.flow_templates.create'      => array('POST', '/workspace/flows/{id}/template', 'ws_api_flow_templates_create'),
		'workspace.flow_templates.update'      => array('POST', '/workspace/flow-templates/{key}', 'ws_api_flow_templates_update'),
		'workspace.flow_templates.delete'      => array('DELETE', '/workspace/flow-templates/{key}', 'ws_api_flow_templates_delete'),
		'workspace.flow_templates.delete_post' => array('POST', '/workspace/flow-templates/{key}/delete', 'ws_api_flow_templates_delete'),
	);

	foreach ($expected as $id => $shape) {
		$route = workspace_api_flow_person_route($id);

		pg_assert_true(is_array($route), $id . ' declared');
		pg_assert_same($shape, array($route['method'], $route['path'], $route['handler']), $id);
		pg_assert_same('workspace:write', $route['scope'], $id . ' writes');
		pg_assert_true(!empty($route['dry_run']), $id . ' rehearses');
		// The POST twin of a delete is for servers refusing DELETE, no tool.
		pg_assert_same(substr($id, -5) !== '_post', pg_mcp_route_is_offered($route), $id . ' is a tool');
		pg_assert_same('WorkspaceFlowTemplate', $route['returns'], $id);
	}

	pg_assert_same(array('PATCH'), workspace_api_flow_person_route('workspace.flow_templates.update')['also_accepts']);
	pg_assert_same(201, workspace_api_flow_person_route('workspace.flow_templates.create')['status']);
}

// The person's actions: own team devices session only, no MCP tool, a
// rehearsal; the guard comes first in each handler.
function test_ws_api_flow_person_action_routes()
{
	$expected = array(
		'workspace.flow_runs.now'      => array('POST', '/workspace/flows/{id}/run-now', 'ws_api_flow_runs_now'),
		'workspace.assist_jobs.stop'   => array('POST', '/workspace/assist-jobs/{id}/stop', 'ws_assist_api_job_stop'),
		'workspace.assist_jobs.answer' => array('POST', '/workspace/assist-jobs/{id}/questions/{item_id}/answer', 'ws_assist_api_job_answer_question'),
		'workspace.assist_jobs.undo'   => array('POST', '/workspace/assist-jobs/{id}/undo', 'ws_assist_api_job_undo'),
		'workspace.changes.undo'       => array('POST', '/workspace/changes/{id}/undo', 'ws_api_changes_undo'),
	);

	foreach ($expected as $id => $shape) {
		$route = workspace_api_flow_person_route($id);

		pg_assert_true(is_array($route), $id . ' declared');
		pg_assert_same($shape, array($route['method'], $route['path'], $route['handler']), $id);
		pg_assert_same('workspace:write', $route['scope'], $id . ' writes');
		pg_assert_true(!empty($route['dry_run']), $id . ' rehearses');
		pg_assert_same(false, $route['mcp'], $id . ' is no tool');
		pg_assert_false(pg_mcp_route_is_offered($route), $id . ' is not offered');

		$code = workspace_api_flow_person_code($shape[2]);
		$guard = strpos($code, 'ws_api_own_words_only(');

		pg_assert_true(($guard !== false) && ($guard < strpos($code, 'ws_api_viewer()')), $id . ': the person\'s own session first');
	}
}

// Each handler checks with the panel's check, stops the rehearsal, then
// writes through the panel's own function.
function test_ws_api_flow_person_handlers_order()
{
	$handlers = array(
		'ws_api_flow_templates_create'      => array('ws_flow_template_save_check(', 'ws_flow_template_save($viewer'),
		'ws_api_flow_templates_update'      => array('ws_flow_template_update_check(', 'ws_flow_template_update($viewer'),
		'ws_api_flow_templates_delete'      => array('ws_api_flow_template_saved_or_404(', 'ws_flow_template_bin($viewer'),
		'ws_api_flow_runs_now'              => array('ws_flow_run_now_check(', 'ws_flow_run_now($viewer'),
		'ws_assist_api_job_stop'            => array('ws_assist_card_stop_check(', 'ws_assist_card_stop($viewer'),
		'ws_assist_api_job_answer_question' => array('ws_assist_answer_check(', 'ws_assist_answer($viewer'),
		'ws_assist_api_job_undo'            => array('ws_assist_undo_run_offered(', 'ws_assist_undo_run($viewer'),
		'ws_api_changes_undo'               => array('ws_agent_change_undo_check(', 'ws_agent_change_undo($viewer'),
	);

	foreach ($handlers as $function => $steps) {
		$code = workspace_api_flow_person_code($function);
		$check = strpos($code, $steps[0]);
		$stop = strpos($code, 'api_dry_run_stop(');
		$write = strpos($code, $steps[1]);

		pg_assert_true(($check !== false) && ($stop !== false) && ($write !== false), $function . ': every step is there');
		pg_assert_true(($check < $stop) && ($stop < $write), $function . ': checked, rehearsed, then written');
	}
}

// The panel's functions go through the same checks the API rehearses.
function test_ws_flow_person_panel_functions_use_checks()
{
	$pairs = array(
		'ws_flow_template_save'   => 'ws_flow_template_save_check(',
		'ws_flow_template_update' => 'ws_flow_template_update_check(',
		'ws_flow_run_now'         => 'ws_flow_run_now_check(',
		'ws_assist_card_stop'     => 'ws_assist_card_stop_check(',
		'ws_assist_answer'        => 'ws_assist_answer_check(',
		'ws_agent_change_undo'    => 'ws_agent_change_undo_check(',
	);

	foreach ($pairs as $function => $check) {
		pg_assert_contains($check, workspace_api_flow_person_code($function), $function);
	}
}

// A saved template reads as saved, with its own group, its flow and whether
// the reader may rename it; a built-in one as not saved.
function test_ws_api_flow_template_present_saved()
{
	$graph = ws_flow_graph_normalize(array('nodes' => array(array('id' => 'start', 'kind' => 'manual'), array('id' => 'done', 'kind' => 'end')),
		'edges' => array(array('from' => 'start', 'to' => 'done', 'on' => 'next'))));
	$saved = array('key' => 'site_7', 'category' => 'saved', 'title' => 'Mine', 'help' => '', 'start' => 'manual', 'boxes' => 2, 'threads' => 0,
		'settings' => array(), 'graph' => $graph, 'saved' => array('id' => 7, 'category' => 'sales', 'created_by' => 5, 'source' => 12, 'updated_at' => 1, 'edit' => true));
	$present = ws_api_flow_template_present($saved);

	pg_assert_same(array_keys(ws_api_flow_template_schema()), array_keys($present));
	pg_assert_same(array(true, 'sales', 12, true), array($present['saved'], $present['saved_category'], $present['source_flow_id'], $present['may_change']));

	unset($saved['saved']);
	$present = ws_api_flow_template_present($saved);

	pg_assert_same(array(false, null, null, false), array($present['saved'], $present['saved_category'], $present['source_flow_id'], $present['may_change']));
}

// Only the title, help and category sent reach the template's checks.
function test_ws_api_flow_template_fields()
{
	pg_assert_same(array('title' => 'A', 'category' => 'site'), ws_api_flow_template_fields(array('id' => 3, 'title' => 'A', 'category' => 'site', 'graph' => array())));
	pg_assert_same(array(), ws_api_flow_template_fields(array('key' => 'site_1')));
}
