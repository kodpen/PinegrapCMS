<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's draft laid out and patched through the external API:
 * boxes sent without a place laid out (ws_flow_draft_place(), by
 * POST /workspace/flows, its change and a proposed flow), POST
 * /workspace/flows/{id}/patch made with ws_flow_patch_apply(), and a
 * proposed flow's frames and leave rules kept to the flow its card opens.
 * Nothing here reads the database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

function workspace_api_flow_patch_places($graph)
{
	$out = array();

	foreach ($graph['nodes'] as $node) {
		$out[$node['id']] = array($node['x'], $node['y']);
	}

	return $out;
}

function workspace_api_flow_patch_chain()
{
	return array(
		'nodes' => array(
			array('id' => 'start', 'kind' => 'manual'),
			array('id' => 'say', 'kind' => 'notify', 'config' => array('text' => 'Hello')),
			array('id' => 'done', 'kind' => 'end'),
		),
		'edges' => array(
			array('from' => 'start', 'to' => 'say', 'on' => 'next'),
			array('from' => 'say', 'to' => 'done'),
		),
	);
}

function workspace_api_flow_patch_code($function)
{
	$code = '';

	foreach (pg_test_source_tokens(pg_test_function_source($function)) as $token) {
		$code .= pg_test_source_text($token);
	}

	return $code;
}

// Boxes sent with no place are laid out in columns from the start, one
// column per step, as Tidy up does; the same x and y on every box too.
function test_ws_flow_draft_place_none_placed()
{
	$step = WS_FLOW_LAYOUT_STEP_X;
	$origin = WS_FLOW_LAYOUT_ORIGIN;
	$places = workspace_api_flow_patch_places(ws_flow_draft_place(workspace_api_flow_patch_chain()));

	pg_assert_same(array('start' => array($origin, $origin), 'say' => array($origin + $step, $origin), 'done' => array($origin + 2 * $step, $origin)), $places, 'a column per step');

	$piled = workspace_api_flow_patch_chain();

	foreach ($piled['nodes'] as $index => $node) {
		$piled['nodes'][$index] += array('x' => 400, 'y' => 400);
	}

	pg_assert_same($places, workspace_api_flow_patch_places(ws_flow_draft_place($piled)), 'all in one place, laid out the same');

	$one = ws_flow_draft_place(array('nodes' => array(array('id' => 'start', 'kind' => 'manual'))));

	pg_assert_same(array('start' => array($origin, $origin)), workspace_api_flow_patch_places($one), 'a single box with none');
}

// Boxes all sent with places of their own come back as sent; one sent
// without among them goes after the box it follows.
function test_ws_flow_draft_place_some_placed()
{
	$graph = workspace_api_flow_patch_chain();
	$graph['nodes'][0] += array('x' => 1000, 'y' => 640);
	$graph['nodes'][1] += array('x' => 1400, 'y' => 640);
	$graph['nodes'][2] += array('x' => 1800, 'y' => 800);

	pg_assert_same($graph, ws_flow_draft_place($graph), 'all placed: as sent');

	unset($graph['nodes'][2]['x'], $graph['nodes'][2]['y']);
	$places = workspace_api_flow_patch_places(ws_flow_draft_place($graph));

	pg_assert_same(array(1000, 640), $places['start'], 'a placed box keeps its place');
	pg_assert_same(array(1400, 640), $places['say'], 'and so does the other');
	pg_assert_same(array(1400 + WS_FLOW_LAYOUT_STEP_X, 640), $places['done'], 'the open one after the box it follows');
}

// POST /workspace/flows and its change lay out the boxes sent; a change that
// sends no boxes leaves the draft's places alone.
function test_ws_api_flow_input_places_boxes()
{
	$data = ws_api_flow_input(array('name' => 'Hello') + workspace_api_flow_patch_chain());
	$places = workspace_api_flow_patch_places($data['graph']);

	pg_assert_same(array(WS_FLOW_LAYOUT_ORIGIN + 2 * WS_FLOW_LAYOUT_STEP_X, WS_FLOW_LAYOUT_ORIGIN), $places['done'], 'laid out on a new flow');

	$current = array('draft' => json_encode(array('nodes' => array(array('id' => 'start', 'kind' => 'manual', 'x' => 0, 'y' => 0), array('id' => 'done', 'kind' => 'end', 'x' => 0, 'y' => 0)))));
	$renamed = ws_api_flow_input(array('edges' => array(array('from' => 'start', 'to' => 'done'))), $current);

	pg_assert_same(array('start' => array(0, 0), 'done' => array(0, 0)), workspace_api_flow_patch_places($renamed['graph']), 'boxes not sent keep their places');
}

// A proposed flow sent without places is laid out the same way, and its
// frames and leave rules reach the flow its card opens as.
function test_ws_flow_draft_proposal_places_frames_leave()
{
	$frames = array(array('id' => 'f1', 'name' => 'Intake', 'x' => 80, 'y' => 80, 'w' => 320, 'h' => 160, 'folded' => false));
	$leave = array(array('event' => 'workspace.task.done'));
	$input = ws_flow_draft_proposal_input(array('type' => 'flow', 'action' => 'draft', 'data' => array('name' => 'Hello', 'frames' => $frames, 'leave' => $leave) + workspace_api_flow_patch_chain()));

	pg_assert_true($input['ok'], 'taken');
	pg_assert_same(workspace_api_flow_patch_places(ws_flow_draft_place(workspace_api_flow_patch_chain())), workspace_api_flow_patch_places($input['data']['graph']), 'laid out as the API lays them');

	$opened = ws_flow_draft_flow_input(array('data' => array('name' => 'Hello', 'channel_id' => 0, 'graph' => ws_flow_graph_normalize($input['data']['graph']))));

	pg_assert_same($frames, $opened['graph']['frames'], 'frames reach the opened flow');
	pg_assert_same($leave, $opened['graph']['leave'], 'leave rules reach the opened flow');
}

// A patch made on the draft as it is: boxes added after the box they follow,
// a box's settings written over, the rest of the draft kept.
function test_ws_api_flow_patch_made()
{
	$graph = ws_flow_draft_place(workspace_api_flow_patch_chain());
	$graph['frames'] = array(array('id' => 'f1', 'name' => 'Intake', 'x' => 80, 'y' => 80, 'w' => 320, 'h' => 160, 'folded' => false));
	$graph['leave'] = array(array('event' => 'workspace.task.done'));
	$graph['notes'] = array(array('id' => 'n1', 'text' => 'Ask Ayşe', 'x' => 96, 'y' => 400, 'w' => 200, 'h' => 100, 'by' => 'Ayşe', 'day' => '2026-12-08'));
	$flow = array('draft' => json_encode($graph));
	$before = ws_flow_graph_of($flow);

	$made = ws_api_flow_patch_made($flow, array(
		array('op' => 'remove', 'from' => 'say', 'to' => 'done'),
		array('op' => 'add', 'id' => 'tell', 'kind' => 'notify', 'label' => 'Tell', 'settings' => array('text' => 'Done')),
		array('op' => 'connect', 'from' => 'say', 'to' => 'tell'),
		array('op' => 'connect', 'from' => 'tell', 'to' => 'done'),
		array('op' => 'set', 'id' => 'say', 'settings' => array('text' => 'Hi')),
	));

	pg_assert_true($made['ok'], 'made: ' . $made['error']);
	pg_assert_same(array('tell', 'say'), $made['touched'], 'touched');
	pg_assert_same(5, count($made['ops']), 'every change read');

	$places = workspace_api_flow_patch_places($made['graph']);
	$was = workspace_api_flow_patch_places($before);

	pg_assert_same($was['say'], $places['say'], 'a box changed keeps its place');
	pg_assert_same(array($was['say'][0] + WS_FLOW_LAYOUT_STEP_X, $was['say'][1] + WS_FLOW_LAYOUT_STEP_Y), $places['tell'], 'the new box after the one it follows, below the box already there');
	pg_assert_same('Hi', $made['graph']['nodes'][1]['config']['text'], 'settings written over');

	foreach (array('frames', 'leave', 'notes') as $part) {
		pg_assert_same($before[$part], $made['graph'][$part], $part . ' kept');
	}

	$bad = ws_api_flow_patch_made($flow, array(array('op' => 'connect', 'from' => 'say', 'to' => 'done'), array('op' => 'set', 'id' => 'nobody')));

	pg_assert_false($bad['ok'], 'a change that does not fit refuses the patch');
	pg_assert_true(strpos($bad['error'], 'changes[1]') === 0, 'naming the change: ' . $bad['error']);
	pg_assert_false(ws_api_flow_patch_made($flow, array())['ok'], 'no changes refused');
}

// The route: a write of workspace:write with a dry run and an MCP tool, at
// most WS_FLOW_PATCH_MAX changes; its handler checks, stops a dry run, then
// saves, never without a draft_rev.
function test_ws_api_flow_patch_route()
{
	$route = null;

	foreach (ws_api_routes() as $row) {
		if ($row['id'] === 'workspace.flows.patch') {
			$route = $row;
		}
	}

	pg_assert_true(is_array($route), 'declared');
	pg_assert_same(array('POST', '/workspace/flows/{id}/patch', 'workspace:write', true), array($route['method'], $route['path'], $route['scope'], $route['dry_run']), 'a rehearsable write');
	pg_assert_true(!isset($route['mcp']) || ($route['mcp'] !== false), 'a draft never runs: an MCP tool');

	$params = array();

	foreach ($route['params'] as $param) {
		$params[$param['name']] = $param;
	}

	pg_assert_same(WS_FLOW_PATCH_MAX, $params['changes']['max_items'], 'at most the patch limit');
	pg_assert_true(!empty($params['changes']['required']), 'changes required');
	pg_assert_true(empty($params['draft_rev']['required']), 'draft_rev optional');

	$code = workspace_api_flow_patch_code('ws_api_flows_patch');
	$check = strpos($code, 'ws_flow_save_check(');
	$stop = strpos($code, 'api_dry_run_stop(');
	$save = strpos($code, 'ws_flow_save($viewer');

	pg_assert_true(($check !== false) && ($stop > $check) && ($save > $stop), 'checked, dry run stopped, then saved');
	pg_assert_true(strpos($code, "(int) \$flow['draft_rev']") !== false, 'left out, draft_rev is the one the patch was made on');
}
