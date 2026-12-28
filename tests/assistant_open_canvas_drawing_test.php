<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A drawing asked from an open Artifact Canvas goes on that canvas
 * (includes/workspace/canvas_own_file.php): draw_canvas is held back until
 * it is loaded by name, both doors refuse it otherwise, and an answer that
 * left the open canvas as it was says so.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_new_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_own_file.php');

function assistant_open_canvas_drawing_tools()
{
	return array_map(function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => $name . '.'));
	}, array('answer', 'change_canvas', 'draw_canvas', 'read_canvas', 'edit_canvas', 'find_photos'));
}

// The tools a step is sent, name => description.
function assistant_open_canvas_drawing_sent($words, $loaded = array(), $open = true)
{
	$groups = $open ? ws_canvas_own_groups(ws_ai_tool_groups()) : ws_ai_tool_groups();
	$called = ws_ai_tool_groups_called($words, false, $loaded, $groups);
	$tools = assistant_open_canvas_drawing_tools();

	return array_column(array_column(ws_ai_tools_pick($open ? ws_canvas_own_tools($tools, $called) : $tools, $called, $groups), 'function'), 'description', 'name');
}

function test_assistant_open_canvas_drawing_tools_offered()
{
	foreach (array('Buraya bir kahve fincanı çiz', 'Draw a poster with a sun', 'Bir diyagram ekle') as $words) {
		$sent = assistant_open_canvas_drawing_sent($words);

		pg_assert_same(array('answer', 'change_canvas', 'read_canvas', 'edit_canvas', 'find_photos', 'load_tools'), array_keys($sent), $words);
		pg_assert_contains('draw_canvas (draw a file of its own, only when the person asks', $sent['load_tools'], 'named for the wish');
		pg_assert_contains(ws_canvas_guide_text(), $sent['change_canvas'], 'the guide goes with the tool that draws');
	}

	$plain = assistant_open_canvas_drawing_sent('Teşekkürler');
	pg_assert_same('change_canvas.', $plain['change_canvas'], 'no guide where nothing is drawn');

	// Anywhere else the list is as it was.
	$else = assistant_open_canvas_drawing_sent('Draw a poster', array(), false);
	pg_assert_same(array('answer', 'change_canvas', 'draw_canvas', 'read_canvas', 'edit_canvas', 'find_photos'), array_keys($else));
	pg_assert_same('change_canvas.', $else['change_canvas']);

	// The step and load_tools ask the same groups.
	pg_assert_contains('ws_canvas_own_groups(', pg_test_function_source('ws_ai_tools_offered'));
	pg_assert_contains('ws_canvas_own_groups(', pg_test_function_source('ws_ai_load_tools_run'));
	pg_assert_same(8000, ws_ai_step_room(array(), array(array('function' => array('name' => 'change_canvas')))), 'a drawing written as SVG has its room');
}

// "A new file beside it": loaded by name, offered from the next step on.
function test_assistant_open_canvas_drawing_own_file_is_loaded()
{
	$names = array_column(array_column(assistant_open_canvas_drawing_tools(), 'function'), 'name');
	$done = ws_ai_load_tools_groups(array('draw_canvas'), $names, array(), ws_canvas_own_groups(ws_ai_tool_groups()));

	pg_assert_same(array('loaded' => array('own_file'), 'names' => array('draw_canvas')), $done);

	$sent = assistant_open_canvas_drawing_sent('Bunu ayrı bir dosyada çiz', $done['loaded']);
	pg_assert_true(isset($sent['draw_canvas']) && isset($sent['change_canvas']), 'both, the open canvas stays');
	pg_assert_same('change_canvas.', $sent['change_canvas'], 'the guide is not sent twice');
	pg_assert_same('', ws_canvas_own_refusal(array('tools_loaded' => $done['loaded'])));
}

function test_assistant_open_canvas_drawing_refused_at_the_runner()
{
	$told = ws_canvas_own_refusal(array());
	pg_assert_contains('nothing was drawn', $told);
	pg_assert_contains('change_canvas', $told);
	pg_assert_contains('load draw_canvas with load_tools', $told);
	pg_assert_contains('change_canvas', ws_canvas_own_refusal(array('tools_loaded' => array('canvas'))), 'the canvas group alone does not bring it');

	// Told over the API with its routes.
	$routed = ws_api_claude_canvas_error_text($told, 57);
	pg_assert_contains('/workspace/claude/requests/57/canvas-steps', $routed);
	pg_assert_contains('new_file true', $routed);
	pg_assert_same(false, strpos($routed, 'load_tools'));

	// One gate for both doors, before anything is made.
	$run = pg_test_function_source('ws_canvas_ai_tool_run');
	pg_assert_true(strpos($run, 'ws_canvas_own_refusal($state)') < strpos($run, 'ws_canvas_from_svg('));
	pg_assert_contains("array('tools_loaded' => array('own_file'))", pg_test_function_source('ws_api_claude_canvas'));

	foreach (ws_claude_api_routes() as $route) {
		if ($route['id'] === 'workspace.claude.requests.canvas') {
			pg_assert_same('bool', array_column($route['params'], 'type', 'name')['new_file'] ?? '');
		}
	}
}

function test_assistant_open_canvas_drawing_answer_says_where()
{
	$open = array('canvas_asked' => array('scope' => 'canvas'));
	$design = array('designs' => array(array('file_id' => 4, 'message_id' => 9)));
	$op = array(array('op' => 'remove', 'layer' => 'l1'));

	pg_assert_same(true, ws_canvas_own_only($open + $design), 'a file, and nothing on the canvas');
	pg_assert_same(true, ws_canvas_own_only($open + array('pictures' => array(array('file_id' => 4)))), 'a picture the same');
	pg_assert_same(false, ws_canvas_own_only($open + array('pictures' => array(array('file_id' => 4, 'failed' => 'draw_picture_picture')))), 'one that failed is in no file');
	pg_assert_same(false, ws_canvas_own_only($open), 'an answer in words');
	pg_assert_same(false, ws_canvas_own_only($design), 'a talk with no canvas open');
	pg_assert_same(false, ws_canvas_own_only($open + $design + array('canvas' => $op)), 'operations go with the answer');
	pg_assert_same(false, ws_canvas_own_only($open + $design + array('canvas_ran' => array('n' => 1))), 'operations ran while it worked');

	$id = 1900000000 + random_int(1, 9999999);
	ws_talk_work_file_change($id, function ($file) use ($open, $design) {
		return $open + $design + $file;
	});

	try {
		$text = ws_canvas_own_worded($id, 'Fincanı tuvale ekledim.');
		pg_assert_contains("Fincanı tuvale ekledim.\n\n", $text);
		pg_assert_contains(lang('Nothing was changed on the open canvas: the drawing is in the file under this answer.'), $text);
		pg_assert_true(mb_strlen(ws_canvas_own_worded($id, str_repeat('a', 3900))) <= WS_MESSAGE_MAX, 'a long answer still fits a message');
	} finally {
		@unlink(ws_talk_work_path($id));
	}

	pg_assert_same('Tamam.', ws_canvas_own_worded($id, 'Tamam.'), 'any other answer as it is');

	// Both doors, before the line is sent.
	foreach (array('ws_ai_deliver', 'ws_api_claude_answer') as $door) {
		$source = pg_test_function_source($door);
		$at = strpos($source, 'ws_canvas_own_worded(');
		pg_assert_true(($at !== false) && ($at < strpos($source, '$sent = ws_talk_answer_send(')), $door);
	}
}
