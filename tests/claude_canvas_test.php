<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Claude's canvas routes (includes/workspace/api_claude.php):
 * POST /workspace/claude/requests/{id}/canvas draws, reads and edits a
 * design in the person's talk with Pinegrap AI's own runner
 * (ws_canvas_ai_tool_run()), and POST /workspace/claude/requests/{id}/canvas-steps
 * sends steps to the Artifact Canvas the request was asked from
 * (ws_talk_canvas_tool_run()). Both answer the asker's own session too, and
 * 409 outside a talk; the brief, the routine's text and the channel canvas
 * route's refusal in a talk name them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');

function claude_canvas_test_route($id)
{
	foreach (ws_claude_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function claude_canvas_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// The two routes: written, dry-run, kept off MCP, open to the asker's own session.
function test_claude_canvas_routes()
{
	$paths = array(
		'workspace.claude.requests.canvas'       => '/workspace/claude/requests/{id}/canvas',
		'workspace.claude.requests.canvas_steps' => '/workspace/claude/requests/{id}/canvas-steps',
	);

	foreach ($paths as $id => $path) {
		$route = claude_canvas_test_route($id);

		pg_assert_true(is_array($route), $id . ' is a route');
		pg_assert_same($path, $route['path']);
		pg_assert_same('POST', $route['method']);
		pg_assert_same('workspace:write', $route['scope']);
		pg_assert_true(!empty($route['dry_run']), $id . ' takes dry_run');
		pg_assert_false($route['mcp'], $id . ' is no MCP tool');
		pg_assert_contains('409', $route['description']);
		pg_assert_true(in_array($id, ws_api_claude_session_routes(), true), $id . ' answers the asker\'s session');
		pg_assert_true(function_exists($route['handler']), $route['handler']);
	}

	pg_assert_same(20, claude_canvas_test_route('workspace.claude.requests.canvas_steps')['params'][1]['max_items']);
}

// The canvas's picture: a file read, kept off MCP, the asker's own, sent as a JPEG.
function test_claude_canvas_picture_route()
{
	$route = claude_canvas_test_route('workspace.claude.requests.canvas_picture');

	pg_assert_true(is_array($route), 'canvas_picture is a route');
	pg_assert_same('/workspace/claude/requests/{id}/canvas-picture', $route['path']);
	pg_assert_same('GET', $route['method']);
	pg_assert_same('workspace:read', $route['scope']);
	pg_assert_true(!empty($route['binary']), 'its own bytes');
	pg_assert_false($route['mcp']);
	pg_assert_contains('409', $route['description']);
	pg_assert_true(in_array('workspace.claude.requests.canvas_picture', ws_api_claude_session_routes(), true), 'answers the asker\'s session');
	pg_assert_true(function_exists($route['handler']), $route['handler']);

	$handler = claude_canvas_test_source('ws_api_claude_canvas_picture');
	pg_assert_contains('ws_api_claude_talk_request(', $handler);
	pg_assert_contains("api_fail(409, 'not_canvas'", $handler);
	pg_assert_contains("ws_talk_canvas_picture_file(\$talk['asker']", $handler);
	pg_assert_contains("api_fail(404, 'not_found'", $handler);
	pg_assert_contains("ws_talk_answering(\$talk['channel']", $handler, 'read in the talk\'s reach: outside it the application reads no talk and the picture was never found');
	pg_assert_contains("api_send_file(\$path, 'image/jpeg'", $handler);

	// Named in the routine beside the steps route.
	pg_assert_contains('GET /workspace/claude/requests/{id}/canvas-picture', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php'));
}

// The design route runs Pinegrap AI's runner as Claude, inside the talk's answer reach.
function test_claude_canvas_runner()
{
	$handler = claude_canvas_test_source('ws_api_claude_canvas');

	pg_assert_contains('ws_api_claude_talk_request(', $handler);
	pg_assert_contains('ws_canvas_ai_tool_run(', $handler);
	pg_assert_contains('ws_claude_app()', $handler);
	pg_assert_contains('ws_talk_answering(', $handler);
	pg_assert_contains('api_dry_run_stop(', $handler);
	pg_assert_contains('ws_api_claude_made_listed(', $handler);
	pg_assert_contains('ws_talk_work_tool(', claude_canvas_test_source('ws_api_claude_made_listed'));

	$gate = claude_canvas_test_source('ws_api_claude_talk_request');
	pg_assert_contains("api_fail(409, 'closed'", $gate);
	pg_assert_contains("api_fail(409, 'not_talk'", $gate);
	pg_assert_contains('ws_api_claude_request_for_caller(', $gate);
	pg_assert_contains('ws_channel_is_assistant_talk(', $gate);

	// The runner writes as the application it is given, Pinegrap AI's by default.
	$run = new ReflectionFunction('ws_canvas_ai_tool_run');
	pg_assert_same(7, $run->getNumberOfParameters());
	pg_assert_same(5, $run->getNumberOfRequiredParameters());
	pg_assert_same(3, (new ReflectionFunction('ws_canvas_ai_offered'))->getNumberOfParameters());
	pg_assert_same(array('id' => 4, 'kind' => 'claude', 'handle' => 'claude'), ws_canvas_ai_by(null, array('id' => 4, 'kind' => 'claude', 'handle' => 'claude')));
	pg_assert_same(array('id' => 0, 'kind' => 'ai', 'handle' => 'ai'), ws_canvas_ai_by(null));
}

// What each action hands the runner: only its own arguments.
function test_claude_canvas_args()
{
	$draw = ws_api_claude_canvas_args(array('id' => 9, 'action' => 'draw', 'svg' => '<svg/>', 'layers' => 'split', 'name' => 'Fiyat listesi', 'message_id' => 4, 'operations' => array()));
	pg_assert_same('draw_canvas', $draw['name']);
	pg_assert_same(array('svg' => '<svg/>', 'layers' => 'split', 'name' => 'Fiyat listesi'), $draw['args']);

	$chart = ws_api_claude_canvas_args(array('action' => 'draw', 'chart' => array('kind' => 'bar', 'labels' => array('A'), 'values' => array(1))));
	pg_assert_same(array('kind' => 'bar', 'labels' => array('A'), 'values' => array(1)), $chart['args']['chart']);

	$read = ws_api_claude_canvas_args(array('action' => 'read', 'message_id' => 41, 'svg' => '<svg/>'));
	pg_assert_same(array('name' => 'read_canvas', 'args' => array('message_id' => 41)), $read);

	$ops = array(array('op' => 'text', 'layer' => 'l2', 'text' => 'Q4'));
	$edit = ws_api_claude_canvas_args(array('action' => 'edit', 'message_id' => 41, 'version' => 3, 'operations' => $ops));
	pg_assert_same(array('name' => 'edit_canvas', 'args' => array('message_id' => 41, 'version' => 3, 'operations' => $ops)), $edit);

	pg_assert_same(null, ws_api_claude_canvas_args(array('action' => 'paint')));
}

// Steps for the open canvas: the talk's own check and limits, kept for the answer's line.
function test_claude_canvas_steps()
{
	$handler = claude_canvas_test_source('ws_api_claude_canvas_steps');

	pg_assert_contains('ws_api_claude_talk_request(', $handler);
	pg_assert_contains('ws_talk_canvas_asked(', $handler);
	pg_assert_contains("api_fail(409, 'not_canvas'", $handler);
	pg_assert_contains('ws_talk_canvas_tool_run(', $handler);
	pg_assert_contains('api_dry_run_stop(', $handler);
	pg_assert_contains("ws_talk_work_tool(\$row, 'change_canvas'", $handler);
}

// Claude's brief on a request from an open canvas names the steps route, not words.
function test_claude_canvas_brief()
{
	$outline = array('name' => 'kupa.png', 'size' => array('w' => 1080, 'h' => 1080), 'scenes' => array(), 'scene' => '', 'scope' => 'canvas', 'chosen' => 0,
		'layers' => array(array('id' => 'l1', 'kind' => 'text', 'name' => 'Title', 'box' => array(0, 0, 10, 10), 'text' => 'Kupa', 'fill' => '')), 'left_out' => 0);
	$row = array('id' => 57, 'ai_state' => ws_talk_canvas_state($outline));
	$told = implode("\n", ws_talk_canvas_parts($row, true));

	pg_assert_contains('POST /workspace/claude/requests/57/canvas-steps', $told);
	pg_assert_contains('POST /workspace/claude/requests/57/canvas ', $told);
	pg_assert_contains('/workspace/channels/{id}/canvases', $told);
	pg_assert_false(strpos($told, 'cannot change') !== false, 'no "cannot change" left');
	pg_assert_contains('call change_canvas', ws_talk_canvas_parts($row)[2]);
}

// The channel canvas route, called in a talk, names the talk's own routes.
function test_claude_canvas_channel_refusal()
{
	$text = ws_api_claude_talk_canvas_words(57);

	pg_assert_contains('/workspace/claude/requests/57/canvas', $text);
	pg_assert_contains('/workspace/claude/requests/57/canvas-steps', $text);

	pg_assert_contains('ws_api_claude_talk_canvas_stop(', claude_canvas_test_source('ws_api_canvases_create'));
	pg_assert_contains('ws_api_claude_talk_canvas_stop(', claude_canvas_test_source('ws_api_canvas_edit_target'));
	pg_assert_contains("api_fail(409, 'talk'", claude_canvas_test_source('ws_api_claude_talk_canvas_stop'));
}

// The routine's instructions name which route draws where.
function test_claude_canvas_routine()
{
	$text = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');

	pg_assert_contains('POST /workspace/claude/requests/{id}/canvas ', $text);
	pg_assert_contains('POST /workspace/claude/requests/{id}/canvas-steps', $text);
}

function test_claude_canvas_look_names_the_routes_own_words()
{
	$text = ws_api_claude_canvas_look_text('The check found what "faults" lists. Mend it now with edit_canvas on this version.');

	pg_assert_same('The check found what "warnings" lists. Mend it now with the action edit on this version.', $text);
	pg_assert_same('', ws_api_claude_canvas_look_text(''));
}
