<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the empty picture frames an agent's or an assistant's answer
 * warns of (includes/workspace/canvas_empty_frames.php): which frames count,
 * by scene, held to the image editor's own count (M.framesEmpty(), run under
 * Node), the sentences, and the canvas read that carries them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_empty_frames.php');

function workspace_canvas_empty_frame($id, $extra = array())
{
	return $extra + array('id' => $id, 'type' => 'frame', 'shape' => 'circle', 'd' => 'M0 0 Z', 'vw' => 100, 'vh' => 100,
		'x' => 100, 'y' => 100, 'w' => 200, 'h' => 100, 'rot' => 0, 'opacity' => 1);
}

// A board of 1000 x 500 whose frames show every case.
function workspace_canvas_empty_frames_doc()
{
	return array(
		'v' => 1,
		'artboard' => array('width' => 1000, 'height' => 500, 'background' => '#ffffff'),
		'layers' => array(
			workspace_canvas_empty_frame('empty', array('name' => 'Front')),
			workspace_canvas_empty_frame('filled', array('src' => '/p.jpg', 'pw' => 800, 'ph' => 400)),
			workspace_canvas_empty_frame('sizeless', array('src' => '/p.jpg')),
			workspace_canvas_empty_frame('hidden', array('hidden' => true)),
			workspace_canvas_empty_frame('locked', array('locked' => true)),
			workspace_canvas_empty_frame('outside', array('x' => 1000)),
			workspace_canvas_empty_frame('edge', array('x' => 999)),
			// A turn takes its corner onto the board, or its box off it.
			workspace_canvas_empty_frame('turnedin', array('x' => 1010, 'y' => 200, 'w' => 20, 'h' => 200, 'rot' => 90)),
			workspace_canvas_empty_frame('turnedout', array('x' => -190, 'y' => 200, 'w' => 200, 'h' => 20, 'rot' => 90)),
			array('id' => 'pic', 'type' => 'image', 'src' => '', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10),
		),
	);
}

function test_workspace_canvas_empty_frames_which_count()
{
	$doc = workspace_canvas_empty_frames_doc();
	$empty = ws_canvas_empty_frames($doc);

	pg_assert_same(array('empty', 'sizeless', 'locked', 'edge', 'turnedin'), array_column($empty, 'layer'), 'a filled, a hidden and an outside frame do not count');
	pg_assert_same(array('layer' => 'empty', 'name' => 'Front', 'scene' => null), $empty[0], 'a frame with its name, no scene on a canvas of one');
	pg_assert_same($empty, ws_canvas_empty_frames(json_decode(json_encode($doc))), 'a document as an object reads the same');

	foreach (array(null, '', array(), array('layers' => 'x'), array('layers' => array(null, 'x'))) as $odd) {
		pg_assert_same(array(), ws_canvas_empty_frames($odd), 'nothing to read: ' . json_encode($odd));
	}
}

// The open scene is read from the document, not from its older entry.
function test_workspace_canvas_empty_frames_by_scene()
{
	$doc = workspace_canvas_empty_frames_doc();
	$doc['layers'] = array(workspace_canvas_empty_frame('l1'));
	$doc['scene'] = 's2';
	$doc['scenes'] = array(
		array('id' => 's1', 'name' => 'Cover', 'layers' => array(workspace_canvas_empty_frame('l1'), workspace_canvas_empty_frame('l2'))),
		array('id' => 's2', 'layers' => array(workspace_canvas_empty_frame('old'), workspace_canvas_empty_frame('older'))),
		array('id' => 's3', 'layers' => array(workspace_canvas_empty_frame('full', array('src' => '/p.jpg', 'pw' => 8, 'ph' => 4)))),
	);

	pg_assert_same(array('s1/l1', 's1/l2', 's2/l1'), array_map(function ($f) {
		return $f['scene'] . '/' . $f['layer'];
	}, ws_canvas_empty_frames($doc)), 'every scene, in playing order');
}

function test_workspace_canvas_empty_frames_twin()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$one = workspace_canvas_empty_frames_doc();
	$two = $one;
	$two['scene'] = 's1';
	$two['scenes'] = array(array('id' => 's1', 'layers' => array()), array('id' => 's2', 'layers' => array_reverse($one['layers'])));

	foreach (array($one, $two) as $doc) {
		$file = tempnam(sys_get_temp_dir(), 'pgieempty');
		file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');'
			. 'console.log(JSON.stringify(M.framesEmpty(' . json_encode($doc) . ').reduce(function (all, s) { return all.concat(s.ids); }, [])));');
		$out = array();
		exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
		unlink($file);

		pg_assert_same(array_column(ws_canvas_empty_frames($doc), 'layer'), json_decode(implode('', $out), true), 'the editor counts the same frames');
	}
}

function test_workspace_canvas_empty_frames_in_the_answers()
{
	$read = ws_canvas_read(workspace_canvas_empty_frames_doc(), array());

	pg_assert_same(5, count($read['empty_frames']), 'the read lists them');
	pg_assert_same(array(1, 3), array(count(preg_grep('/5/', $read['warnings'])), count(preg_grep('/\[(outside|turnedout|pic)\]/', $read['warnings']))),
		'and warns in one sentence, then names the frames outside the board and the picture without one');
	pg_assert_contains('5', $read['warnings'][0]);
	pg_assert_same($read['warnings'], ws_canvas_ai_present($read, 4, 6)['warnings'], 'the assistant\'s read too');

	$clean = ws_canvas_read(array('artboard' => array('width' => 100, 'height' => 100), 'layers' => array()), array());
	pg_assert_same(array(array(), array()), array($clean['empty_frames'], $clean['warnings']), 'no frame, no warning');

	pg_assert_same(array(), ws_canvas_empty_frames_told(0), 'a tool answer without one');
	pg_assert_contains('One picture frame is empty', ws_canvas_empty_frames_told(1)['warning']);
	pg_assert_contains('3 picture frames are empty', ws_canvas_empty_frames_told(3)['warning']);

	pg_assert_same(5, ws_canvas_empty_frames_laid(array(
		array('op' => 'add', 'type' => 'layout', 'cells' => array(array(), array(), array(), array())),
		array('op' => 'add', 'type' => 'device', 'device' => 'phone'),
		array('op' => 'add', 'type' => 'text'),
		array('op' => 'remove', 'layer' => 'l1'),
	)), 'a layout\'s cells and a device');
}
