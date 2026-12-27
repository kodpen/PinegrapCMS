<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Claude's 3D drawings on the open canvas (includes/workspace/
 * api_claude_drawing3d.php): its three routes and their gate, what its brief
 * says while 3D is offered and while it is not, a draft and the guide as the
 * routes answer them, each refusal's status, a draft's picture, and the
 * limits of an answer held for calls sent at once. The address is the
 * stand-in for sandboxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/canvas_ai_drawing3d_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_drawing3d_answers.php');

function claude_drawing3d_test_routes()
{
	return array_column(ws_claude_api_routes(), null, 'id');
}

// Claude's own draft: it can always look at it.
function claude_drawing3d_test_draw($row, $args, $context, &$shown = null)
{
	$state = array();
	$told = ws_canvas_ai_drawing_answer($row, $state, 'draw_3d', $args, array('sees' => true) + $context);
	$shown = !empty($state['images_asked']);

	return $told;
}

function test_claude_drawing3d_routes()
{
	$routes = claude_drawing3d_test_routes();
	$want = array(
		'drawing_guide'   => array('GET', '3d-guide', 'workspace:read'),
		'drawing_draft'   => array('POST', '3d-drafts', 'workspace:write'),
		'drawing_picture' => array('GET', '3d-drafts/{n}/picture', 'workspace:read'),
	);

	foreach ($want as $name => $is) {
		$id = 'workspace.claude.requests.' . $name;
		$route = $routes[$id] ?? array();
		pg_assert_same(array($is[0], '/workspace/claude/requests/{id}/' . $is[1], $is[2], false), array($route['method'] ?? '', $route['path'] ?? '', $route['scope'] ?? '', $route['mcp'] ?? null), $id);
		pg_assert_true(in_array($id, ws_api_claude_session_routes(), true), $id . ' answers the asker\'s session');
		pg_assert_contains("ws_api_claude_drawing_request(\$params, '" . $id . "')", pg_test_function_source($route['handler']), 'gated by its own id');
		pg_assert_contains('409', $route['description']);
	}

	$gate = pg_test_function_source('ws_api_claude_drawing_request');

	foreach (array('ws_api_claude_guard(', 'ws_api_claude_talk_request(') as $part) {
		pg_assert_contains($part, $gate);
	}

	pg_assert_true(!empty($routes['workspace.claude.requests.drawing_draft']['dry_run']));
	pg_assert_true(!empty($routes['workspace.claude.requests.drawing_picture']['binary']));

	// What it drew is placed over canvas-steps, whose own check knows every
	// field: none is told as unread.
	$steps = array_column($routes['workspace.claude.requests.canvas_steps']['params'], null, 'name')['operations'];
	pg_assert_true(isset($steps['of']['drawing'], $steps['of']['cover'], $steps['of']['on']) && !empty($steps['more_fields']));

	// A design of the talk is read in the talk's own answer, through Claude's
	// application.
	pg_assert_contains("ws_talk_answering(\$asked['channel']", pg_test_function_source('ws_api_claude_drawing_run'));
	pg_assert_contains("'app' => ws_claude_app()", pg_test_function_source('ws_api_claude_drawing_run'));
	pg_assert_true(isset(array_column($routes['workspace.claude.requests.canvas']['params'], null, 'name')['drawing']), 'the ground of a new design');
	pg_assert_same(array('svg' => 's', 'drawing' => 'd1', 'operations' => array(array('op' => 'add'))), ws_api_claude_canvas_args(array('action' => 'draw', 'svg' => 's', 'drawing' => 'd1', 'operations' => array(array('op' => 'add'))))['args']);
	pg_assert_contains('POST /workspace/claude/requests/57/3d-drafts', ws_api_claude_canvas_error_text('ask for it with draw_3d', 57));

	// Every field of draw_3d is a field of the route.
	preg_match_all("/^            '([a-z_]+)' +=> array\\('type'/m", substr(pg_test_function_source('ws_canvas_ai_drawing_tools'), (int) strpos(pg_test_function_source('ws_canvas_ai_drawing_tools'), "\$tool('draw_3d'")), $fields);
	pg_assert_same(array('as', 'scene', 'from', 'change', 'turning', 'seconds'), $fields[1]);

	// Each is handed on, and one that turns is kept so.
	foreach ($fields[1] as $field) {
		pg_assert_contains("'" . $field . "' => 1", pg_test_function_source('ws_api_claude_drawing_draft'));
	}

	pg_assert_same(array('id', 'as', 'scene', 'from', 'change', 'message_id', 'turning', 'seconds'), array_column($routes['workspace.claude.requests.drawing_draft']['params'], 'name'));

	// Paid in the register of both assistants.
	pg_assert_same('workspace.claude.requests.drawing_guide', ws_ai_parity_tools()['read_3d_guide']);
	pg_assert_same('workspace.claude.requests.drawing_draft', ws_ai_parity_tools()['draw_3d']);
}

// ── The brief ────────────────────────────────────────────────────────────────

function test_claude_drawing3d_brief()
{
	$context = canvas_ai_drawing3d_test_context();
	$source = pg_test_function_source('ws_canvas_ai_drawing_tools');
	$tools = array('read_3d_guide' => 'Read it once, before the first draw_3d.', 'draw_3d' => 'read_3d_guide first; look at it (it is shown to you with the next turn); place it with change_canvas');
	$told = implode("\n", ws_canvas_ai_drawing_brief(57, $tools, $context));

	foreach (array('GET /workspace/claude/requests/57/3d-guide', 'POST /workspace/claude/requests/57/3d-drafts', 'GET /workspace/claude/requests/57/3d-drafts/{n}/picture', 'POST /workspace/claude/requests/57/canvas-steps') as $route) {
		pg_assert_contains($route, $told);
	}

	pg_assert_same(0, preg_match('/draw_3d|read_3d_guide|change_canvas|next turn/', $told), 'no tool Claude does not have');
	pg_assert_contains('(it is shown to you with the next turn)', $source, 'the words the picture\'s address stands for');

	// Not offered: nothing, and nothing once the day is used up.
	foreach (array(array('key' => ''), array('on' => false), array('demo' => true)) as $more) {
		pg_assert_same(array(), ws_canvas_ai_drawing_brief(57, $tools, $more + $context), json_encode($more));
	}

	pg_drawing_3d_state_set(array('used_until' => array('draft' => DRAWING_3D_TEST_NOW + 3600)), $context);
	pg_assert_same(array(), ws_canvas_ai_drawing_brief(57, $tools, $context), 'the day used up: no route');
	pg_assert_same(array(), ws_canvas_design3d_brief(57, $context));

	// The reason stands beside the request, one sentence from one function
	// for both assistants, for a request that names 3D.
	$closed = ws_canvas_ai_drawing_closed($context);
	pg_assert_contains('used up; they start again at', implode('', ws_canvas_ai_drawing_closed_told('3D bir kapak', $closed)));
	$brief = pg_test_function_source('ws_ai_briefing');
	pg_assert_contains('$asked = array_merge($asked, ws_talk_canvas_no_drawing($row, $request_text));', $brief);

	// This site has no key: a brief from an open canvas has no word of 3D.
	canvas_ai_drawing3d_test_request(function ($row) {
		$outline = canvas_ai_drawing3d_test_outline();
		unset($outline['layers'][0]['drawing3d']);
		$row['ai_state'] = ws_talk_canvas_state(ws_talk_canvas_check($outline)['outline']);
		$told = implode("\n", ws_talk_canvas_parts($row, true));
		pg_assert_contains('/canvas-steps', $told);
		pg_assert_same(0, preg_match('/3-?d\b/i', $told), $told);
		pg_assert_contains('ws_talk_canvas_drawing_parts($row)', pg_test_function_source('ws_talk_canvas_parts'));
	});

	pg_assert_same(0, preg_match('/3d-|3D d/', ws_claude_routine_text('', '')), 'nothing in the general instruction');
}

// ── The answers ──────────────────────────────────────────────────────────────

function test_claude_drawing3d_draft()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context();
		$told = claude_drawing3d_test_draw($row, array('as' => 'ground', 'scene' => CANVAS_AI_DRAWING3D_SCENE), $context, $shown);
		pg_assert_true($shown, 'its look is there, whatever Pinegrap AI\'s model reads');
		$answer = ws_api_claude_drawing_draft_answer($told, $shown, 57);

		pg_assert_same(array('d1', 1, 'done'), array($answer['drawing'], $answer['n'], $answer['state']));
		pg_assert_same('/workspace/claude/requests/57/3d-drafts/1/picture', $answer['picture']);
		pg_assert_true(isset($answer['items']->tag->write, $answer['notes']) && is_array($answer['room']), 'places, notes and the room');
		pg_assert_same(array_keys(claude_drawing3d_test_routes()['workspace.claude.requests.drawing_draft']['returns']), array_keys($answer), 'as the route\'s description says');

		// The picture: this request's own drafts alone, kept or gone.
		$path = ws_api_claude_drawing_picture_path($row['id'], 1, $context);
		pg_assert_true(pg_drawing_3d_file_fits((string) file_get_contents($path), 'image/jpeg'), 'a JPEG');
		pg_assert_same('', ws_api_claude_drawing_picture_path($row['id'], 2, $context), 'a number it has not drawn');
		pg_assert_same('', ws_api_claude_drawing_picture_path($row['id'] + 1, 1, $context), 'another request');
		pg_assert_same($path, ws_api_claude_drawing_picture_path($row['id'], 1, array('on' => false) + $context), '3D switched off since');
		unlink($path);
		pg_assert_same($path, ws_api_claude_drawing_picture_path($row['id'], 1, $context), 'asked for once more');
		unlink($path);
		unlink(dirname($path) . '/' . basename($path, '.jpg') . '.json');
		pg_assert_same('', ws_api_claude_drawing_picture_path($row['id'], 1, $context), 'expired');
		pg_assert_contains('Cache-Control: private, no-store', pg_test_function_source('api_send_file'), 'kept by nobody else');

		// Without a look it says so.
		$answer = ws_api_claude_drawing_draft_answer(array('drawing' => 'd2', 'look' => 'You cannot see this draft.', 'room' => 'no side'), false, 57);
		pg_assert_same(array('', null, 'You cannot see this draft.', '{}'), array($answer['picture'], $answer['room'], $answer['note'], json_encode($answer['items'])));

		$answer = ws_api_claude_drawing_draft_answer(array('drawing' => 'd2', 'state' => 'running', 'note' => 'place it with change_canvas'), false, 57);
		pg_assert_same(array('running', 'place it with POST /workspace/claude/requests/57/canvas-steps'), array($answer['state'], $answer['note']));
	});
}

function test_claude_drawing3d_guide()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context();
		$state = array('request' => 'Kahve fincanı olan bir kapak');
		$read = function ($args) use ($row, &$state, $context) {
			return ws_canvas_ai_drawing_answer($row, $state, 'read_3d_guide', $args, $context);
		};

		$guide = ws_api_claude_drawing_guide_answer($read(array()), 57);
		pg_assert_contains('Its recipe: {', $guide['text']);
		pg_assert_same(array_keys(claude_drawing3d_test_routes()['workspace.claude.requests.drawing_guide']['returns']), array_keys($guide));

		$layer = ws_api_claude_drawing_guide_answer($read(array('layer' => 'Box')), 57);
		pg_assert_same('{"items":[{"id":"box","object":"parcel","colors":{}}]}', $layer['scene'], 'an empty object is not made a list');
		pg_assert_same('', $layer['text']);
		pg_assert_contains('/3d-drafts', $layer['note']);
		pg_assert_same(array(422, 'validation_failed', 'layer'), array_slice(array_values(ws_api_claude_drawing_refusal($read(array('layer' => 'Title')))), 0, 3), 'a layer that is no drawing here');
	});
}

// ── Refusals ─────────────────────────────────────────────────────────────────

function test_claude_drawing3d_refusals()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context();
		$told = function ($args, $more = array()) use ($row, $context) {
			$refusal = ws_api_claude_drawing_refusal(claude_drawing3d_test_draw($row, $args, $more + $context));

			return array($refusal['status'], $refusal['code'], $refusal['field']);
		};
		$scene = array('as' => 'thing', 'scene' => '{"items":[{"id":"a","object":"sneaker"}]}');
		$other = function ($options) use ($context) {
			return array('path' => $context['path']) + canvas_ai_drawing3d_test_context($options);
		};

		pg_assert_same(array(403, 'drawing_off', null), $told($scene, array('on' => false)));
		pg_assert_same(array(422, 'validation_failed', 'scene'), $told(array()));
		pg_assert_same(array(422, 'validation_failed', 'as'), $told(array('scene' => '{}')));
		pg_assert_same(array(422, 'validation_failed', 'scene'), $told(array('as' => 'thing', 'scene' => '{"a":"' . str_repeat('x', PG_DRAWING_3D_SCENE_BYTES) . '"}')), 'a recipe too long');
		pg_assert_same(array(422, 'validation_failed', 'change'), $told(array('from' => 'l1', 'change' => '[1]')));
		pg_assert_same(array(422, 'validation_failed', 'turning'), $told(array('as' => 'ground', 'scene' => CANVAS_AI_DRAWING3D_SCENE, 'turning' => true)), 'a ground does not turn');
		pg_assert_same(array(422, 'validation_failed', 'from'), $told(array('from' => 'l9', 'change' => '{}')), 'a layer that is not on this canvas');
		pg_assert_same(array(422, 'validation_failed', 'scene'), $told($scene, $other(array('refuse' => true))), 'refused by the address');
		pg_assert_same(array(429, 'rate_limited', null), $told($scene, array('rate' => function () {
			return true;
		})));
		pg_assert_same(array(500, 'server_error'), array_slice(array_values(ws_api_claude_drawing_refusal(array('error' => 'x'))), 0, 2));

		// A licence that lost 3D in the middle: the order's own answer.
		pg_assert_same(array(403, 'drawing_off', null), $told($scene, $other(array('off' => true))));
		pg_drawing_3d_state_set(array('enabled' => true), $context);

		// The day used up by this order, then before the next.
		$refusal = ws_api_claude_drawing_refusal(claude_drawing3d_test_draw($row, $scene, $other(array('used' => true)) + $context));
		pg_assert_same(array(429, 'quota_exceeded'), array($refusal['status'], $refusal['code']));
		pg_assert_true($refusal['wait'] > 60, 'when it starts again');
		$refusal = ws_api_claude_drawing_refusal(claude_drawing3d_test_draw($row, $scene, $context));
		pg_assert_same(array(429, 'quota_exceeded'), array($refusal['status'], $refusal['code']));
		pg_assert_true($refusal['wait'] > 60);

		pg_assert_true(empty(ws_talk_work_file($row['id'])['drawings3d']), 'none of them is a draft');

		// Pinegrap AI's model is told the sentence alone.
		$state = array();
		pg_assert_same(array('error'), array_keys(ws_canvas_ai_drawing_run($row, $state, 'draw_3d', array(), $context)));
	});
}

// Calls sent at once are each checked before the other is kept.
function test_claude_drawing3d_at_once()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		foreach (range(1, WS_CANVAS_AI_DRAFTS) as $n) {
			pg_assert_same('d' . $n, ws_canvas_ai_drawing_keep($row['id'], str_repeat((string) $n, 32), 'thing'));
		}

		pg_assert_same(null, ws_canvas_ai_drawing_keep($row['id'], str_repeat('7', 32), 'thing'), 'the seventh');
		pg_assert_same('d2', ws_canvas_ai_drawing_keep($row['id'], str_repeat('2', 32), 'thing'), 'one it has');
		pg_assert_same(WS_CANVAS_AI_DRAFTS, count(ws_talk_work_file($row['id'])['drawings3d']));
		pg_assert_same(array(409, 'limit'), array_slice(array_values(ws_api_claude_drawing_refusal(ws_canvas_ai_drawing_full())), 0, 2));

		$place = array('op' => 'add', 'type' => 'drawing3d', 'drawing' => 'd1');
		pg_assert_same('', ws_talk_canvas_ops_keep($row['id'], array($place, $place), 0));
		pg_assert_contains('at most 3 3D drawings', ws_talk_canvas_ops_keep($row['id'], array($place, $place), 0));
		pg_assert_same('', ws_talk_canvas_ops_keep($row['id'], array($place), 0));
		pg_assert_same('', ws_talk_canvas_ops_keep($row['id'], array(array('op' => 'remove', 'layer' => 'l1')), 0), 'other steps go on');
		pg_assert_same(4, count(ws_talk_work_file($row['id'])['canvas']));
	});

	// Written off while it was waited for: not told as drawn.
	$handler = pg_test_function_source('ws_api_claude_drawing_draft');
	pg_assert_true(strpos($handler, "'closed'") > strpos($handler, 'ws_canvas_ai_drawing_answer('));
	pg_assert_contains("ws_talk_work_tool(\$row, 'draw_3d'", $handler);
}
