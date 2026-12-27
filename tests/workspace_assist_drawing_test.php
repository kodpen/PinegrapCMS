<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 3D drawings of a "Complete with an assistant" flow box
 * (includes/workspace/assist_drawing.php): what the tools take and say in a
 * job, what comes with them, what is told where the site cannot draw in 3D,
 * and which files a design that is not kept leaves behind.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_assist_drawing_tool($name, $description, $properties, $required)
{
	return array('type' => 'function', 'function' => array('name' => $name, 'description' => $description, 'parameters' => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required)));
}

// A job's designs have an id, and nobody waits for a loop or a turning thing.
function test_workspace_assist_drawing_tools()
{
	$drawing = array(
		workspace_assist_drawing_tool('read_3d_guide', 'Read.', array('layer' => array('type' => 'string', 'description' => 'x')), array()),
		workspace_assist_drawing_tool('draw_3d', 'Draw for the open canvas with change_canvas.', array('scene' => array('type' => 'string', 'description' => 'x'), 'turning' => array('type' => 'boolean', 'description' => 'x'), 'seconds' => array('type' => 'integer', 'description' => 'x')), array()),
	);
	$tools = array_column(array_column(ws_assist_drawing_tools(array(workspace_assist_drawing_tool('draw_canvas', 'Canvas.', array('svg' => array('type' => 'string', 'description' => 'x')), array())), 'workspace_assist_drawing_tool', $drawing), 'function'), null, 'name');

	pg_assert_same(array('draw_canvas', 'read_3d_guide', 'draw_3d'), array_keys($tools));
	pg_assert_same(array('svg', 'drawing', 'operations'), array_keys((array) $tools['draw_canvas']['parameters']['properties']));
	pg_assert_same(array('scene', 'made'), array_keys((array) $tools['draw_3d']['parameters']['properties']));
	pg_assert_same(array('layer', 'made'), array_keys((array) $tools['read_3d_guide']['parameters']['properties']));

	foreach (array('message_id', 'change_canvas', 'open canvas') as $word) {
		pg_assert_same(false, strpos(json_encode($tools), $word), $word . ' means nothing in a job');
	}

	pg_assert_contains('draw_3d with made, from that layer', $tools['draw_3d']['description']);
	$plain = array(workspace_assist_drawing_tool('draw_canvas', 'Canvas.', array(), array()));
	pg_assert_same($plain, ws_assist_drawing_tools($plain, 'workspace_assist_drawing_tool', array()), 'as they were while 3D cannot be drawn');
}

// Every sentence of the windows that names a message is said for a job.
function test_workspace_assist_drawing_said()
{
	foreach (array(ws_canvas_design3d_text(), 'd1 was not made from this drawing. Draw it with draw_3d: message_id, from "l0" and only the change.') as $text) {
		pg_assert_contains('message_id', $text, 'the windows still say it so');
		pg_assert_same(false, strpos(ws_assist_drawing_said($text), 'message_id'));
	}

	pg_assert_contains("ws_assist_drawing_said", pg_test_function_source('ws_assist_drawing_run'));
}

// A design is asked for by its id in the job, and by none another job has.
function test_workspace_assist_drawing_run()
{
	$state = array();
	$told = ws_assist_drawing_run(array('id' => 1), $state, array('made' => array()), array('id' => 3), 'draw_3d', array('made' => 'm1', 'from' => 'l0'));

	pg_assert_same(array('error'), array_keys($told));
	pg_assert_contains('made nothing with that id', $told['error']);
	pg_assert_same(array(), $state, 'nothing is loaded for it');

	$source = pg_test_function_source('ws_assist_making_run');
	pg_assert_true(strpos($source, "'makes')") < strpos($source, "\$name === 'draw_3d'"), 'the area is asked first');
	pg_assert_true(strpos($source, 'ws_assist_trial_held(') < strpos($source, "\$name === 'draw_3d'"), 'a trial orders no draft');
	pg_assert_true(strpos($source, 'return $stop($refusal);') < strpos($source, "\$name === 'draw_3d'"), 'a spent budget orders none');
	pg_assert_same(array('read', 'send'), array(ws_assist_trial_tool_kinds()['read_3d_guide'], ws_assist_trial_tool_kinds()['draw_3d']));
}

function test_workspace_assist_drawing_files()
{
	$drawn = (object) array('type' => 'image', 'fileId' => 7, 'drawing3d' => (object) array('scene' => '{}'));
	$doc = (object) array('layers' => array($drawn, (object) array('type' => 'image', 'fileId' => 8), (object) array('type' => 'image', 'drawing3d' => (object) array('scene' => '{}'))),
		'scenes' => array((object) array('layers' => array((object) (array('fileId' => 9) + get_object_vars($drawn))))));

	pg_assert_same(array(7 => 7, 9 => 9), ws_assist_drawing_files($doc), 'the drawings\' own files, in every scene, and no other picture');
}

// Where 3D is off the instruction that asks for it is answered with why.
function test_workspace_assist_drawing_closed()
{
	pg_assert_true(ws_canvas_ai_drawing_named('Her ürüne 3 boyutlu bir kapak çiz'));
	pg_assert_same(false, ws_canvas_ai_drawing_named('Write the titles anew'));
	$brief = pg_test_function_source('ws_assist_drawing_closed_line');
	pg_assert_contains("'makes'", $brief, 'a job that makes nothing is told nothing');

	$groups = ws_assist_reading_groups();
	pg_assert_true(in_array('drawing3d', ws_ai_tool_groups_called('Draw a 3D cover for the product', false, array(), $groups), true));
	pg_assert_same(false, in_array('drawing3d', ws_ai_tool_groups_called('Design a poster for the sale', false, array(), $groups), true), 'a flat design does not pay for them');
}
