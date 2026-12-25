<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for 3D drawings on the canvases of a talk and a channel (includes/
 * workspace/canvas_ai_design3d.php and what joins it): what an outline tells
 * of a drawing, the canvas a draft is drawn for, a drawing beneath an svg,
 * one added, drawn again and written on by an edit, what a person set by
 * hand, a loop and a turning object after it, the limits of an answer, the
 * pixels and their files. The address is the stand-in for sandboxes.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');

const CANVAS_AI_DESIGN3D_SCENE = '{"size":[1600,800],"stage":"lilac","items":[{"id":"cup","object":"sneaker"},{"id":"tag","object":"price-tag","blank":true,"colors":{}}]}';
const CANVAS_AI_DESIGN3D_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="400"><text x="40" y="80" font-size="40" fill="#112233">Kahve</text></svg>';

// Runs $test(row, draw, context) with a request that has no open canvas;
// draw is draw_3d for the canvas in $doc, message 5.
function canvas_ai_design3d_test_request($test, &$doc = null)
{
	$id = 1900000000 + random_int(1, 9999999);
	$row = array('id' => $id, 'requested_by' => 3, 'channel_id' => 4);
	$context = array('design' => function ($row, $message_id) use (&$doc) {
		return ($message_id === 0) ? array() : (($message_id === 5) ? array('doc' => $doc) : array('error' => 'There is no such message in this channel.'));
	}) + canvas_ai_drawing3d_test_context();
	$state = canvas_ai_drawing3d_test_state();

	try {
		$test($row, function ($args) use ($row, &$state, $context) {
			return ws_canvas_ai_drawing_run($row, $state, 'draw_3d', $args, $context);
		}, $context);
	} finally {
		@unlink(ws_talk_work_path($id));
	}
}

// What an edit knows, its letters the stub's.
function canvas_ai_design3d_test_known($row, $context)
{
	return array('layout' => 'drawing_3d_words_test_layout') + ws_canvas_design3d_known($row['id'], array(array('op' => 'redraw')), $context);
}

// A cover with its title and a price on the tag, as draw_canvas makes it, its
// pixels standing as files.
function canvas_ai_design3d_test_cover($row, $draw, $context)
{
	$told = $draw(array('as' => 'ground', 'scene' => CANVAS_AI_DESIGN3D_SCENE));
	pg_assert_same('d1', $told['drawing'] ?? json_encode($told));
	$made = ws_canvas_design3d_made(array('drawing' => 'd1', 'svg' => CANVAS_AI_DESIGN3D_SVG, 'operations' => '[{"op":"add","type":"text","text":"-20 %","name":"Price","on":{"drawing":"d1","item":"tag"}}]'), canvas_ai_design3d_test_known($row, $context));
	pg_assert_same('', $made['error']);
	$pixels = ws_canvas_design3d_pixels($made['doc'], $context);
	pg_assert_true(ws_canvas_design3d_files($made['doc'], $pixels, 9, array('id' => 3), function () {
		return array('id' => 71, 'url' => '/cover.png');
	}));

	return array(json_decode(json_encode($made['doc']), true), $told, $pixels);
}

function canvas_ai_design3d_test_layer($doc, $name)
{
	foreach ($doc['layers'] as $layer) {
		if ((($layer['name'] ?? '') === $name) || ($layer['id'] === $name)) {
			return $layer;
		}
	}

	return null;
}

// ── What is told ─────────────────────────────────────────────────────────────

function test_canvas_ai_design3d_told()
{
	$items = array();

	for ($n = 1; $n <= 15; $n++) {
		$items['thing-' . $n] = array('box' => array(10.4, 10, 50.6, 90)) + (($n === 1) ? array('write' => array(array(), array())) : array());
	}

	$field = array('scene' => '{"secret":1}', 'items' => $items + array('odd' => array('box' => 'x')), 'free' => array('left' => 45, 'right' => 5));
	$told = ws_canvas_design3d_told($field);
	pg_assert_same(array('id' => 'thing-1', 'box' => array(10, 10, 51, 90), 'words' => 2), $told['things'][0]);
	pg_assert_same(array(12, 3, array('left' => 45)), array(count($told['things']), $told['more'], $told['free']), 'a long one is cut, a full side left out');
	pg_assert_true(strlen(json_encode($told)) < 800, 'short: ' . strlen(json_encode($told)));
	pg_assert_same(false, strpos(json_encode($told), 'secret'), 'never the recipe');
	pg_assert_true(strlen(ws_canvas_design3d_line($field)) < 450, 'the line: ' . strlen(ws_canvas_design3d_line($field)));

	$read = ws_canvas_read(array('artboard' => array('width' => 800, 'height' => 400), 'layers' => array(drawing_3d_words_test_drawing(), drawing_3d_words_test_text())), array());
	pg_assert_same(array(array('id' => 'tag', 'box' => array(30, 30, 70, 70), 'words' => 1)), $read['layers'][0]['drawing3d']['things']);
	pg_assert_same(null, $read['layers'][1]['drawing3d']);

	// The open canvas's outline tells the same beside the layer.
	$outline = ws_talk_canvas_check(canvas_ai_drawing3d_test_outline())['outline'];
	pg_assert_contains('[3D drawing] (its things in percent of it: box 10,10,90,90 (words: 1))', ws_talk_canvas_text($outline));
	unset($outline['drawings']);
	pg_assert_same(false, strpos(ws_talk_canvas_text($outline), 'percent of it'));
	pg_assert_contains("'drawings'", pg_test_function_source('ws_talk_canvas_parts'));
}

// ── A new canvas ─────────────────────────────────────────────────────────────

function test_canvas_ai_design3d_cover()
{
	canvas_ai_design3d_test_request(function ($row, $draw, $context) {
		list($doc, $told, $pixels) = canvas_ai_design3d_test_cover($row, $draw, $context);
		pg_assert_same(array(1600, 800), $told['board'], 'the recipe\'s size');
		pg_assert_same(array(80, 80), array($told['room']['x'] * 2, $told['room']['y'] * 2), 'the room in that board');
		pg_assert_same(array(1600, 800), array($doc['artboard']['width'], $doc['artboard']['height']));

		$ground = $doc['layers'][0];
		pg_assert_same(array('image', 0, 0, 1600, 800, '/cover.png', 71, 'final'), array($ground['type'], (int) $ground['x'], (int) $ground['y'], (int) $ground['w'], (int) $ground['h'], $ground['src'], $ground['fileId'], $ground['drawing3d']['kind']), 'the full size, beneath');
		pg_assert_false(isset($ground['drawing3d']['want']), 'nothing left to wait for');
		pg_assert_same(1, count($pixels), 'no draft kept as a file for nothing');

		$title = array_values(array_filter($doc['layers'], function ($layer) {
			return ($layer['text'] ?? '') === 'Kahve';
		}));
		pg_assert_same(1, count($title), 'the title is a text layer');
		pg_assert_true(abs($title[0]['size'] - 80) < 1, 'the svg is fitted to the board');

		$price = canvas_ai_design3d_test_layer($doc, 'Price');
		$place = pg_drawing_3d_place($ground, 'tag');
		pg_assert_same(array($ground['id'], 'tag', 0, true), array($price['on']['layer'], $price['on']['item'], $price['on']['n'], $price['on']['fit']));
		pg_assert_same(array($ground['id'], 'center', '#1d1836', ''), array($price['att'], $price['align'], $price['color'], $price['bg']), 'in the ink that reads there');
		pg_assert_true((abs($price['x'] + $price['w'] / 2 - $place['x'] - $place['w'] / 2) < 0.1) && ($price['w'] <= $place['w'] + 0.01) && ($price['h'] <= $place['h'] + 0.01), 'inside its place');
	});
}

function test_canvas_ai_design3d_cover_refused()
{
	canvas_ai_design3d_test_request(function ($row, $draw, $context) {
		$draw(array('as' => 'ground', 'scene' => CANVAS_AI_DESIGN3D_SCENE));
		$made = function ($args) use ($row, $context) {
			return ws_canvas_design3d_made($args + array('drawing' => 'd1'), canvas_ai_design3d_test_known($row, $context))['error'];
		};
		$ground = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="400"><defs><rect id="a" width="9" height="9"/></defs><rect width="100%%" height="400" %s/><circle cx="9" cy="9" r="5"/></svg>';

		foreach (array(
			'the name draw_3d gave: d1.' => array('drawing' => 'd7'),
			'not under a chart'          => array('chart' => '{"kind":"bar"}'),
			'paints its whole ground'    => array('svg' => sprintf($ground, 'fill="#ffffff"')),
			'JSON list'                  => array('operations' => '{"a"'),
			'Operation 0: words have no place on "cup"' => array('operations' => '[{"op":"add","type":"text","text":"a","on":{"drawing":"d1","item":"cup"}}]'),
		) as $why => $args) {
			pg_assert_contains($why, $made($args));
		}

		foreach (array('fill="none"', 'fill="#fff" opacity="0.4"', 'fill="url(#a)"') as $look) {
			pg_assert_same('', $made(array('svg' => sprintf($ground, $look))), $look);
		}

		pg_assert_same('', $made(array()), 'a drawing alone');
	});
}

// ── A canvas changed ─────────────────────────────────────────────────────────

function test_canvas_ai_design3d_redraw()
{
	$doc = null;
	canvas_ai_design3d_test_request(function ($row, $draw, $context) use (&$doc) {
		list($doc) = canvas_ai_design3d_test_cover($row, $draw, $context);
		$id = $doc['layers'][0]['id'];
		$price = canvas_ai_design3d_test_layer($doc, 'Price');
		$doc['layers'][0] = array('x' => 100, 'opacity' => 0.5, 'alt' => 'My words') + $doc['layers'][0];
		$doc = ws_canvas_attach_keep(array('layers' => array_merge(array(array('x' => 0) + $doc['layers'][0]), array_slice($doc['layers'], 1))) + $doc, $doc);

		// "Make it green and take the cup away": the tag stands elsewhere then.
		$told = $draw(array('message_id' => 5, 'from' => $id, 'change' => '{"items":{"cup":null,"tag":{"colors":{"main":"#00aa55"}}}}'));
		pg_assert_same('d2', $told['drawing'] ?? json_encode($told));
		pg_assert_false(isset($told['board']), 'that canvas has its own');

		$edit = function ($operations) use (&$doc, $row, $context) {
			return ws_canvas_edit_apply($doc, $operations, null, null, '', null, canvas_ai_design3d_test_known($row, $context));
		};
		$redraw = array('op' => 'redraw', 'layer' => $id, 'drawing' => 'd2');
		$got = $edit(array($redraw));
		pg_assert_same('', $got['error']);
		$new = $got['doc']['layers'][0];
		pg_assert_same(array($id, 100, 0.5, 'My words'), array($new['id'], $new['x'], $new['opacity'], $new['alt']), 'its place, looks and words stay');
		pg_assert_contains('#00aa55', $new['drawing3d']['scene']);
		pg_assert_same(array('draft', false), array($new['drawing3d']['kind'], isset($new['fileId'])));
		pg_assert_same(32, strlen($new['drawing3d']['want']));

		$moved = canvas_ai_design3d_test_layer($got['doc'], 'Price');
		$place = pg_drawing_3d_place($new, 'tag');
		pg_assert_same(array('-20 %', true), array($moved['text'], $moved['on']['fit']));
		pg_assert_true((abs($moved['x'] - $price['x']) > 50) && (abs($moved['x'] + $moved['w'] / 2 - $place['x'] - $place['w'] / 2) < 0.1), 'the price follows its tag');

		// Its thing gone: the words stay where they stood, tied to nothing.
		$draw(array('message_id' => 5, 'from' => $id, 'change' => '{"items":{"tag":null}}'));
		$left = canvas_ai_design3d_test_layer($edit(array(array('drawing' => 'd3') + $redraw))['doc'], 'Price');
		pg_assert_false(isset($left['on']), 'let go');
		pg_assert_same('-20 %', $left['text']);

		foreach (array(
			'layer'                          => array('layer' => 'none') + $redraw,
			'is no 3D drawing'               => array('layer' => $price['id']) + $redraw,
			'not made from this drawing'     => array('drawing' => 'd1') + $redraw,
			'redraw takes layer and drawing' => array('drawing' => 'd9') + $redraw,
			'field:x'                        => $redraw + array('x' => 4),
		) as $why => $op) {
			$refused = $edit(array($op));
			pg_assert_contains($why, $refused['error']);
			pg_assert_same(null, $refused['doc']);
		}

		$locked = $doc;
		$locked['layers'][0]['locked'] = true;
		pg_assert_same('locked', ws_canvas_edit_apply($locked, array($redraw), null, null, '', null, canvas_ai_design3d_test_known($row, $context))['error']);

		// Twice from one state: the second would take back the first.
		pg_assert_contains('not made from this drawing', $edit(array($redraw, $redraw))['error']);

		// Without an answer's drafts an edit knows nothing of it, as before.
		pg_assert_same('op', ws_canvas_edit_apply($doc, array($redraw))['error']);
		pg_assert_same('type', ws_canvas_edit_apply($doc, array(array('op' => 'add', 'type' => 'drawing3d', 'drawing' => 'd1')))['error']);
		pg_assert_same('field:on', ws_canvas_edit_apply($doc, array(array('op' => 'add', 'type' => 'text', 'text' => 'a', 'on' => array())))['error']);
	}, $doc);
}

// What a person set in the panel and was not drawn yet goes into the draft;
// what they set after it was drawn is never lost.
function test_canvas_ai_design3d_by_hand()
{
	$doc = null;
	canvas_ai_design3d_test_request(function ($row, $draw, $context) use (&$doc) {
		list($doc) = canvas_ai_design3d_test_cover($row, $draw, $context);
		$id = $doc['layers'][0]['id'];
		$doc['layers'][0]['drawing3d']['change'] = '{"light":"night","items":{"tag":{"turn":30}}}';
		$draw(array('message_id' => 5, 'from' => $id, 'change' => '{"items":{"cup":{"turn":5}}}'));
		$redraw = array(array('op' => 'redraw', 'layer' => $id, 'drawing' => 'd2'));
		$known = canvas_ai_design3d_test_known($row, $context);
		$field = ws_canvas_edit_apply($doc, $redraw, null, null, '', null, $known)['doc']['layers'][0]['drawing3d'];
		$scene = json_decode($field['scene']);
		pg_assert_same(array('night', 30, 5), array($scene->light, $scene->items[1]->turn, $scene->items[0]->turn));
		pg_assert_same('{}', json_encode($scene->items[1]->colors), 'an empty object is not made a list');
		pg_assert_false(isset($field['change']), 'drawn now');

		$doc['layers'][0]['drawing3d']['change'] = '{"light":"warm"}';
		pg_assert_contains('what a person changed in it would be lost', ws_canvas_edit_apply($doc, $redraw, null, null, '', null, $known)['error']);

		// A draft of that draft is still one of the layer; another shape is none.
		$doc['layers'][0]['drawing3d']['change'] = '{"light":"night","items":{"tag":{"turn":30}}}';
		$draw(array('from' => 'd2', 'change' => '{"light":"cool"}'));
		$draw(array('message_id' => 5, 'from' => $id, 'change' => '{"size":[600,900]}'));
		$known = canvas_ai_design3d_test_known($row, $context);
		pg_assert_same('', ws_canvas_edit_apply($doc, array(array('drawing' => 'd3') + $redraw[0]), null, null, '', null, $known)['error']);
		pg_assert_contains('another shape', ws_canvas_edit_apply($doc, array(array('drawing' => 'd4') + $redraw[0]), null, null, '', null, $known)['error']);
	}, $doc);
}

// The clip of a loop and the views of a turning object show the old drawing.
function test_canvas_ai_design3d_moving()
{
	$scene = function ($color, $turn) {
		return json_encode(array('items' => array(array('id' => 'cup', 'turn' => $turn, 'colors' => array('main' => $color)))));
	};
	$drawing = array('scene' => $scene('#111111', 0), 'kind' => 'final', 'id' => 'a1', 'size' => array(800, 420),
		'loop' => array('move' => array('cup' => 'spin'), 'seconds' => 4, 'of' => 'a1', 'made' => array('fileId' => 5)), 'turn' => array('item' => 'cup', 'of' => 'x', 'fileId' => 6));
	$doc = array('artboard' => array('width' => 800, 'height' => 420), 'layers' => array(
		array('id' => 'd', 'type' => 'image', 'src' => '/d.png', 'x' => 0, 'y' => 0, 'w' => 800, 'h' => 420, 'drawing3d' => $drawing),
		array('id' => 'v', 'type' => 'video', 'src' => '/d.mp4', 'loop3d' => 'd'),
	));
	$redraw = function ($color, $turn, $item = 'cup') use ($doc, $drawing, $scene) {
		$drawn = array('sum' => ws_canvas_design3d_sum($drawing), 'field' => array('scene' => str_replace('"cup"', '"' . $item . '"', $scene($color, $turn)), 'kind' => 'draft', 'id' => 'b2', 'size' => array(960, 504)));

		return ws_canvas_design3d_redraw($doc, array('op' => 'redraw', 'layer' => 'd', 'drawing' => 'd2'), $drawn)['doc'];
	};
	$got = $redraw('#222222', 0);
	pg_assert_same(array('d'), array_column($got['layers'], 'id'), 'the clip goes');
	pg_assert_same(array('move' => array('cup' => 'spin'), 'seconds' => 4), $got['layers'][0]['drawing3d']['loop'], 'the movements stay');
	pg_assert_same(array('item' => 'cup'), $got['layers'][0]['drawing3d']['turn'], 'another colour: the views are asked for anew');
	pg_assert_same($drawing['turn'], $redraw('#111111', 40)['layers'][0]['drawing3d']['turn'], 'only turned: they still show it');
	pg_assert_false(isset($redraw('#111111', 0, 'pot')['layers'][0]['drawing3d']['turn']), 'the thing gone');
}

function test_canvas_ai_design3d_add()
{
	$doc = null;
	canvas_ai_design3d_test_request(function ($row, $draw, $context) use (&$doc) {
		list($doc) = canvas_ai_design3d_test_cover($row, $draw, $context);
		$told = $draw(array('message_id' => 5, 'as' => 'thing', 'scene' => '{"items":[{"id":"shoe","object":"sneaker"}]}'));
		pg_assert_same('d2', $told['drawing'] ?? json_encode($told));
		$edit = function ($operations, $more = array()) use (&$doc, $row, $context) {
			return ws_canvas_edit_apply($doc, $operations, null, null, '', null, $more + canvas_ai_design3d_test_known($row, $context));
		};
		$add = array('op' => 'add', 'type' => 'drawing3d', 'drawing' => 'd2');
		$got = $edit(array(array('x' => 900, 'y' => 40, 'w' => 300, 'name' => 'Shoe') + $add));
		pg_assert_same('', $got['error']);
		$shoe = end($got['doc']['layers']);
		pg_assert_same(array('Shoe', 900, 40, 300, 300), array($shoe['name'], (int) $shoe['x'], (int) $shoe['y'], (int) $shoe['w'], (int) $shoe['h']), 'its own shape kept');

		// Over the board: above the ground there, beneath the words.
		$got = $edit(array(array('cover' => true) + $add));
		pg_assert_same('drawing3d:', substr($got['doc']['layers'][1]['src'], 0, 10));
		pg_assert_same(-400, (int) $got['doc']['layers'][1]['y'], 'another shape hangs over the edge');

		foreach (array(
			'box'                     => array('x' => 'left') + $add,
			'leave x, y, w and h out' => array('cover' => true, 'x' => 4) + $add,
			'field:shadow'            => array('shadow' => 1) + $add,
		) as $why => $op) {
			pg_assert_contains($why, $edit(array($op))['error']);
		}

		pg_assert_contains('at most 3 3D drawings', $edit(array($add), array('placed' => 3))['error'], 'placed by earlier calls');
		pg_assert_contains('at most 3 3D drawings', $edit(array($add, $add, $add, $add))['error']);

		// Words of the assistant's own that would stand on a thing of the
		// ground this answer laid, known though the full size has another id.
		$text = array('op' => 'add', 'type' => 'text', 'text' => 'Kahve', 'size' => 60, 'x' => 700, 'y' => 300);
		pg_assert_contains('would stand on "cup" of d1. The free room is', $edit(array($text))['error']);
		pg_assert_same('', $edit(array(array('x' => 60) + $text))['error']);
		pg_assert_same('text', $edit(array(array('text' => array('a')) + $text))['error'], 'a value of the wrong kind');

		$doc['layers'][0]['drawing3d']['more'] = str_repeat('x', WS_CANVAS_DESIGN3D_ROOM);
		pg_assert_contains('as many 3D drawings as it can keep', $edit(array($add))['error']);
	}, $doc);
}

// ── Limits, places, pixels ───────────────────────────────────────────────────

function test_canvas_ai_design3d_place()
{
	$doc = null;
	canvas_ai_design3d_test_request(function ($row, $draw, $context) use (&$doc) {
		list($doc) = canvas_ai_design3d_test_cover($row, $draw, $context);
		$doc['artboard']['height'] = 1600;
		$told = $draw(array('message_id' => 5, 'as' => 'ground', 'scene' => CANVAS_AI_DESIGN3D_SCENE));
		pg_assert_same(array(960, 960), $told['size'], 'a ground takes the board of the canvas it is for');
		pg_assert_contains('There is no 3D drawing "Kahve" here', $draw(array('message_id' => 5, 'from' => 'Kahve'))['error']);

		// A message of another channel, and a request nobody may draw for.
		$state = array();
		$told = ws_canvas_ai_drawing_answer($row, $state, 'read_3d_guide', array('message_id' => 6, 'layer' => 'l0'), $context);
		pg_assert_same(array('missing', 'message_id'), array($told['code'], $told['field']));
		$told = ws_canvas_ai_drawing_answer($row, $state, 'draw_3d', array(), array('design' => function () {
			return null;
		}) + $context);
		pg_assert_same('not_canvas', $told['code']);

		// The words that call for a drawing need not call for a canvas: the
		// tools that lay it there come with the draft, not by load_tools.
		$state = array();
		ws_canvas_ai_drawing_answer($row, $state, 'draw_3d', array('as' => 'thing', 'scene' => '{"items":[{"id":"shoe","object":"sneaker"}]}'), $context);
		pg_assert_same(array('canvas', 'drawing3d'), $state['tools_loaded'] ?? null);
		pg_assert_contains("array('drawing3d')", pg_test_function_source('ws_canvas_ai_tool_run'));

		$told = ws_canvas_ai_drawing_answer($row, $state, 'read_3d_guide', array('message_id' => 5, 'layer' => $doc['layers'][0]['id']), $context);
		pg_assert_contains('"price-tag"', $told['scene'] ?? json_encode($told));
	}, $doc);

	$source = pg_test_function_source('ws_canvas_design3d_place');

	foreach (array("array('talk', 'canvas', 'channel')", 'ws_canvas_ai_offered(', 'ws_canvas_ai_target(ws_ai_request_channel(') as $gate) {
		pg_assert_contains($gate, $source);
	}
}

function test_canvas_ai_design3d_counted()
{
	canvas_ai_design3d_test_request(function ($row) {
		pg_assert_same(array('', '', ''), array(ws_canvas_design3d_placed($row['id'], 0), ws_canvas_design3d_placed($row['id'], 2), ws_canvas_design3d_placed($row['id'], 1)));
		pg_assert_contains('at most 3', ws_canvas_design3d_placed($row['id'], 1));
		ws_canvas_design3d_placed($row['id'], -1);
		pg_assert_same(2, ws_talk_work_file($row['id'])['placed3d'], 'taken back');
		pg_assert_false(ws_canvas_ai_drawing_near($row['id'], array(array('op' => 'box'))));
		pg_assert_true(ws_canvas_ai_drawing_near($row['id'], array(array('op' => 'redraw'))));
		pg_assert_same(null, ws_canvas_design3d_known($row['id'], array(array('op' => 'text'))));
	});
}

function test_canvas_ai_design3d_pixels()
{
	canvas_ai_design3d_test_request(function ($row, $draw, $context) {
		$draw(array('as' => 'ground', 'scene' => CANVAS_AI_DESIGN3D_SCENE));
		$make = function () use ($row, $context) {
			return ws_canvas_design3d_made(array('drawing' => 'd1', 'operations' => '[{"op":"add","type":"drawing3d","drawing":"d1","w":200}]'), canvas_ai_design3d_test_known($row, $context))['doc'];
		};

		// The day's full sizes used up: the draft stands and still waits.
		pg_drawing_3d_state_set(array('used_until' => array('final' => DRAWING_3D_TEST_NOW + 3600)), $context);
		$doc = $make();
		$pixels = ws_canvas_design3d_pixels($doc, $context);
		pg_assert_same(array(1, 'image/webp'), array(count($pixels), reset($pixels)['type']), 'one picture for both layers');
		pg_assert_same(array('draft', true), array($doc->layers[0]->drawing3d->kind, isset($doc->layers[0]->drawing3d->want)));
		$kept = 0;
		$keep = function () use (&$kept) {
			$kept++;

			return array('id' => 8, 'url' => '/a.webp');
		};
		pg_assert_true(ws_canvas_design3d_files($doc, $pixels, 1, array('id' => 3), $keep));
		pg_assert_same(array(1, '/a.webp', 8), array($kept, $doc->layers[1]->src, $doc->layers[1]->fileId));
		pg_assert_false(ws_canvas_design3d_files($make(), $pixels, 1, array('id' => 3), function () {
			return null;
		}));

		// 3D lost in the middle: nothing is placed without its picture.
		pg_assert_same(null, ws_canvas_design3d_pixels($make(), array('on' => false) + $context));
	});
}

// ── The tools and Claude's brief ─────────────────────────────────────────────

function test_canvas_ai_design3d_tools()
{
	$tool = function ($name, $description, $parameters = array()) {
		return array('function' => array('name' => $name, 'description' => $description, 'parameters' => array('properties' => (object) $parameters)));
	};
	$drawing = array($tool('read_3d_guide', 'g'), $tool('draw_3d', 'for the open canvas, place it with change_canvas', array('from' => array())));
	$tools = array($tool('draw_canvas', 'c', array('svg' => array())), $tool('edit_canvas', 'e'));
	$got = array_column(array_column(ws_canvas_design3d_tools($tools, $tool, $drawing), 'function'), null, 'name');
	pg_assert_same(array('draw_canvas', 'edit_canvas', 'read_3d_guide', 'draw_3d'), array_keys($got));
	pg_assert_contains('for a canvas, place it with edit_canvas', $got['draw_3d']['description']);
	pg_assert_contains('"op":"redraw"', $got['draw_3d']['description']);
	pg_assert_true(isset($got['draw_3d']['parameters']['properties']->message_id, $got['read_3d_guide']['parameters']['properties']->message_id, $got['draw_canvas']['parameters']['properties']->drawing, $got['draw_canvas']['parameters']['properties']->operations));

	$tools = array($tool('draw_canvas', 'c'));
	pg_assert_same($tools, ws_canvas_design3d_tools($tools, $tool, array()), 'not offered: no word of it');
	pg_assert_false(isset($tools[0]['function']['parameters']['properties']->drawing));

	// Each sentence said otherwise for a design still stands in the tools.
	$source = pg_test_function_source('ws_canvas_ai_drawing_tools') . pg_test_function_source('ws_canvas_ai_drawing_on');

	foreach (array('for the open canvas', 'change_canvas', 'type image or photo', 'type text, image or photo', 'To put a new drawing in the place of one on the canvas, remove that layer and add the new one at its place. ') as $words) {
		pg_assert_contains($words, $source);
	}

	// The brief is a line; the guide's note tells the rest, in routes.
	$context = canvas_ai_drawing3d_test_context();
	$brief = implode("\n", ws_canvas_design3d_brief(57, $context));
	pg_assert_contains('GET /workspace/claude/requests/57/3d-guide', $brief);
	pg_assert_true(strlen($brief) < 300, 'short');
	pg_assert_same(array(), ws_canvas_design3d_brief(57, array('key' => '') + $context), 'not offered: nothing');
	$how = ws_canvas_design3d_how(57, array('draw_3d' => 'for the open canvas, place it with change_canvas'), $context);
	pg_assert_contains('POST /workspace/claude/requests/57/canvas (action edit)', $how);
	pg_assert_same(0, preg_match('/draw_3d|read_3d_guide|(draw|edit|read|change)_canvas/', $how), $how);
}
