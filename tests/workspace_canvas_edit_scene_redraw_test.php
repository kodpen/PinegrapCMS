<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the svg and chart operations of a canvas edit
 * (ws_canvas_edit_apply()) on a canvas of two scenes or more: only the open
 * scene is drawn anew, fitted to the board and centred, the board and the
 * other scenes kept; a canvas of one scene is replaced as a whole.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');

// A 600 x 300 canvas of two scenes: the first holds two layers, the second,
// open, is empty on a dark background.
function workspace_canvas_redraw_doc()
{
	$doc = array(
		'v'        => 1,
		'artboard' => array('width' => 600, 'height' => 300, 'background' => '#ffffff'),
		'layers'   => array(
			array('id' => 'l0', 'type' => 'svg', 'kind' => 'g', 'x' => 0, 'y' => 0, 'w' => 600, 'h' => 300, 'markup' => '<rect width="600" height="300" fill="#eeeeee"/>', 'vb' => array(0, 0, 600, 300)),
			array('id' => 'l1', 'type' => 'rect', 'x' => 200, 'y' => 100, 'w' => 80, 'h' => 40),
		),
	);
	$made = ws_canvas_edit_apply($doc, array(array('op' => 'scene', 'action' => 'add', 'name' => 'Second'), array('op' => 'background', 'background' => '#112233')));
	pg_assert_same('', $made['error'], 'two scenes made');

	return $made['doc'];
}

function test_workspace_canvas_redraw_svg_open_scene_only()
{
	$doc = workspace_canvas_redraw_doc();
	$open = $doc['scene'];
	$first = $doc['scenes'][0];

	$made = ws_canvas_edit_apply($doc, array(array('op' => 'svg', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="#ff0000"/></svg>')));
	pg_assert_same('', $made['error'], 'svg on a presentation');
	$new = $made['doc'];

	pg_assert_same(2, count($new['scenes']), 'both scenes stay');
	pg_assert_same($open, $new['scene'], 'the same scene stays open');
	pg_assert_same($first, $new['scenes'][0], 'the other scene is untouched');
	pg_assert_same(array(600, 300), array($new['artboard']['width'], $new['artboard']['height']), 'the board keeps its size');
	pg_assert_same('#112233', $new['artboard']['background'], 'the open scene keeps its background when none is given');
	pg_assert_same(1, count($new['layers']), 'the open scene holds the new drawing alone');
	pg_assert_same(array(150, 0, 300, 300), array($new['layers'][0]['x'], $new['layers'][0]['y'], $new['layers'][0]['w'], $new['layers'][0]['h']), 'fitted to the board and centred');
	pg_assert_same('pending', $new['picture'], 'the picture waits to be drawn');

	$wide = ws_canvas_edit_apply($doc, array(array('op' => 'svg', 'background' => '#000000', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="300"><rect width="1200" height="300"/></svg>')));
	pg_assert_same('#000000', $wide['doc']['artboard']['background'], 'a background given is the open scene\'s');
	pg_assert_same(array(0, 75, 600, 150), array($wide['doc']['layers'][0]['x'], $wide['doc']['layers'][0]['y'], $wide['doc']['layers'][0]['w'], $wide['doc']['layers'][0]['h']), 'a wider drawing is made smaller and centred');

	$split = ws_canvas_edit_apply($doc, array(array('op' => 'svg', 'layers' => 'split', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="150"><rect id="a" width="100" height="50"/><rect id="b" x="200" y="100" width="100" height="50"/></svg>')));
	pg_assert_same('', $split['error'], 'split on a presentation');
	pg_assert_same(2, count($split['doc']['layers']), 'a layer per element');
	pg_assert_same(2, count($split['doc']['scenes']), 'split keeps the scenes');
	pg_assert_same(array(0, 0, 200, 100), array($split['doc']['layers'][0]['x'], $split['doc']['layers'][0]['y'], $split['doc']['layers'][0]['w'], $split['doc']['layers'][0]['h']), 'the first element scaled by the fit');
	pg_assert_same(array(400, 200), array($split['doc']['layers'][1]['x'], $split['doc']['layers'][1]['y']), 'the second element where the fit puts it');

	pg_assert_same('empty', ws_canvas_edit_apply($doc, array(array('op' => 'svg', 'svg' => '')))['error'], 'nothing to draw is still refused');
}

function test_workspace_canvas_redraw_chart_open_scene_only()
{
	$doc = workspace_canvas_redraw_doc();
	$made = ws_canvas_edit_apply($doc, array(array('op' => 'chart', 'kind' => 'bar', 'title' => 'Sales', 'labels' => array('Mon', 'Tue', 'Wed'), 'values' => array(3, 5, 4))));
	pg_assert_same('', $made['error'], 'chart on a presentation');
	$new = $made['doc'];

	pg_assert_same(2, count($new['scenes']), 'both scenes stay');
	pg_assert_same($doc['scenes'][0], $new['scenes'][0], 'the other scene is untouched');
	pg_assert_same(array(600, 300), array($new['artboard']['width'], $new['artboard']['height']), 'the board keeps its size');
	pg_assert_true(count($new['layers']) > 3, 'the chart split into layers');

	foreach ($new['layers'] as $layer) {
		if (isset($layer['x'], $layer['w'])) {
			pg_assert_true(($layer['x'] >= -0.5) && ($layer['x'] + $layer['w'] <= 600.5) && ($layer['y'] >= -0.5) && ($layer['y'] + $layer['h'] <= 300.5), 'a layer inside the board: ' . $layer['id']);
		}
	}
}

function test_workspace_canvas_redraw_one_scene_replaced()
{
	$doc = array('v' => 1, 'artboard' => array('width' => 600, 'height' => 300, 'background' => '#ffffff'), 'layers' => array());
	$made = ws_canvas_edit_apply($doc, array(array('op' => 'svg', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="80"><rect width="100" height="80"/></svg>')));
	pg_assert_same('', $made['error'], 'svg on one scene');
	pg_assert_same(array(100, 80), array($made['doc']['artboard']['width'], $made['doc']['artboard']['height']), 'the whole canvas anew, at the drawing\'s size');
	pg_assert_true(!isset($made['doc']['scenes']), 'no scenes');
}
