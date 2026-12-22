<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults of a talk's work on the open Artifact Canvas
 * (includes/workspace/assistant_talk_canvas.php): steps that could not be
 * kept, a layer named by a name two layers carry, an outline cut inside an
 * emoji or long in a script of several bytes a letter, a free photo's
 * looks, and steps the canvas would pass over in silence.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/svg_sanitize.php');

// An outline of layers given as id, kind and name, over a photo.
function assistant_canvas_hunt_outline($layers, $scope = 'canvas')
{
	return array('size' => array('w' => 1600, 'h' => 1068), 'scope' => $scope, 'chosen' => 0, 'photo' => true, 'layers' => array_map(function ($l) {
		return array('id' => $l[0], 'kind' => $l[1], 'name' => $l[2], 'box' => array(0, 0, 10, 10), 'text' => '', 'fill' => '');
	}, $layers));
}

function assistant_canvas_hunt_asked($layers, $scope = 'canvas')
{
	return ws_talk_canvas_asked_of(ws_talk_canvas_check(assistant_canvas_hunt_outline($layers, $scope))['outline']);
}

// Steps whose work file could not be written are never told as kept: the
// answer's line would carry none of them.
function test_assistant_canvas_hunt_not_kept()
{
	$op = array('op' => 'remove', 'layer' => 'l1');

	// No request, no file to write: the write fails.
	pg_assert_contains('Nothing was changed', ws_talk_canvas_ops_keep(0, array($op), 0));

	$run = pg_test_function_source('ws_talk_canvas_tool_run');
	pg_assert_contains('ws_talk_canvas_ops_keep(', $run);
	pg_assert_true(strpos($run, 'ws_talk_canvas_ops_keep(') < strpos($run, "['canvas_done']"), 'told as done only after they are kept');
}
