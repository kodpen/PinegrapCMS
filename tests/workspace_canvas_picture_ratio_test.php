<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a picture added by a canvas edit with one side only
 * (ws_canvas_box_keep_ratio(), ws_canvas_edit_apply()): the other side
 * follows the picture's own ratio, rounded to a whole pixel as the open
 * canvas does; when that side would pass the 100000 limit, both sides are
 * scaled down together; both sides given are kept as given.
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

function test_workspace_canvas_picture_ratio_pure()
{
	$picture = array('type' => 'image', 'w' => 432, 'h' => 288.36);

	pg_assert_same(array('w' => 500, 'h' => 334), ws_canvas_box_keep_ratio($picture, array('w' => 500)), 'w only: h from the ratio');
	pg_assert_same(array('h' => 334, 'w' => 500), ws_canvas_box_keep_ratio($picture, array('h' => 334)), 'h only: w from the ratio');
	pg_assert_same(array('w' => 500, 'h' => 100), ws_canvas_box_keep_ratio($picture, array('w' => 500, 'h' => 100)), 'both: as given');
	pg_assert_same(array('x' => 5), ws_canvas_box_keep_ratio($picture, array('x' => 5)), 'neither: untouched');
	pg_assert_same(array('w' => 'big'), ws_canvas_box_keep_ratio($picture, array('w' => 'big')), 'no number: left for the box check');
	pg_assert_same(array('w' => -5), ws_canvas_box_keep_ratio($picture, array('w' => -5)), 'not above 0: left for the box check');
	pg_assert_same(array('w' => 1, 'h' => 1), ws_canvas_box_keep_ratio(array('type' => 'image', 'w' => 1000, 'h' => 10), array('w' => 1)), 'never below one pixel');
	pg_assert_same(array('h' => 66750, 'w' => 100000), ws_canvas_box_keep_ratio($picture, array('h' => 100000)), 'h only, w past the limit: both scaled down, ratio kept');
	pg_assert_same(array('w' => 66750, 'h' => 100000), ws_canvas_box_keep_ratio(array('type' => 'image', 'w' => 288.36, 'h' => 432), array('w' => 100000)), 'w only, h past the limit: both scaled down, ratio kept');
	pg_assert_same(array('w' => 100000, 'h' => 66750), ws_canvas_box_keep_ratio($picture, array('w' => 100000)), 'w only, h within the limit: as before');
	pg_assert_same(array('w' => 500), ws_canvas_box_keep_ratio(array('type' => 'rect', 'w' => 80, 'h' => 40), array('w' => 500)), 'not a picture: untouched');
}

function test_workspace_canvas_picture_ratio_edit()
{
	$doc = array('v' => 1, 'artboard' => array('width' => 1080, 'height' => 1080, 'background' => '#ffffff'), 'layers' => array());
	$files = function ($op) {
		return array('id' => 7, 'url' => '/photo.jpg', 'width' => 1600, 'height' => 1068);
	};
	$done = ws_canvas_edit_apply($doc, array(
		array('op' => 'add', 'type' => 'picture', 'file_id' => 7, 'w' => 500),
		array('op' => 'add', 'type' => 'picture', 'file_id' => 7, 'h' => 334),
		array('op' => 'add', 'type' => 'picture', 'file_id' => 7, 'w' => 500, 'h' => 100),
	), null, $files);
	$layers = $done['doc']['layers'];

	pg_assert_same('', $done['error'], 'added');
	pg_assert_same(array(500, 334), array($layers[0]['w'], $layers[0]['h']), 'w only keeps the ratio');
	pg_assert_same(array(500, 334), array($layers[1]['w'], $layers[1]['h']), 'h only keeps the ratio');
	pg_assert_same(array(500, 100), array($layers[2]['w'], $layers[2]['h']), 'both as given');
}
