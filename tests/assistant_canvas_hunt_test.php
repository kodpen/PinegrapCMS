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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');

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

// A layer named by its name goes to the canvas by its id: the canvas would
// take the first layer of that name, one outside the outline included.
function test_assistant_canvas_hunt_layer_by_name()
{
	$asked = assistant_canvas_hunt_asked(array(array('l1', 'text', 'Title'), array('l2', 'rect', 'Card'), array('l5', 'rect', 'Card'), array('l7', 'text', str_repeat('Uzun ', 18))));
	$run = function ($ops) use ($asked) { return ws_talk_canvas_ops_check($ops, $asked); };

	pg_assert_same('l1', $run(array(array('op' => 'remove', 'layer' => 'Title')))['operations'][0]['layer'] ?? null);
	pg_assert_same('l5', $run(array(array('op' => 'remove', 'layer' => 'l5')))['operations'][0]['layer'] ?? null, 'an id stays');
	pg_assert_same('l7', $run(array(array('op' => 'remove', 'layer' => $asked['layers']['l7'])))['operations'][0]['layer'] ?? null, 'a name the block shows cut');

	$two = $run(array(array('op' => 'remove', 'layer' => 'Card')));
	pg_assert_false($two['ok'], 'two layers of that name');
	pg_assert_contains('l2, l5', $two['error']);

	// A new layer given the name of one the canvas has: which is meant is unknown.
	$new = array('op' => 'add', 'type' => 'text', 'text' => 'Yaz', 'name' => 'Title');
	pg_assert_false($run(array($new, array('op' => 'style', 'layer' => 'Title', 'size' => 40)))['ok']);
	$new['name'] = 'Headline';
	pg_assert_same('Headline', $run(array($new, array('op' => 'style', 'layer' => 'Headline', 'size' => 40)))['operations'][1]['layer'] ?? null, 'a layer the answer added keeps its name');
}

// The browser cuts a text at 200 UTF-16 units: an emoji at the cut leaves
// half of itself, which JSON carries as a lone surrogate.
function test_assistant_canvas_hunt_cut_emoji()
{
	$json = '{"size":{"w":800,"h":600},"scope":"canvas","layers":[{"id":"l1","kind":"text","name":"C:\\\\ud83d","box":[0,0,10,10],"text":"Yaz \ud83c\udf1e indirimi \ud83d","fill":""}]}';
	$got = ws_talk_canvas_check($json);

	pg_assert_true($got['ok'], 'half an emoji does not refuse the line');
	pg_assert_same("Yaz \u{1F31E} indirimi", $got['outline']['layers'][0]['text'] ?? null, 'the half gone, a whole one kept');
	pg_assert_same('C:\\ud83d', $got['outline']['layers'][0]['name'] ?? null, 'a typed backslash is no escape');
	pg_assert_false(ws_talk_canvas_check('{"size":')['ok'], 'broken JSON is still refused');
}

// An outline within the layers' and the texts' limits fits whatever its
// script: an Arabic letter takes two bytes, a Japanese one three.
function test_assistant_canvas_hunt_long_scripts()
{
	foreach (array('a', "\u{0639}", "\u{65E5}") as $letter) {
		$outline = assistant_canvas_hunt_outline(array_map(function ($n) use ($letter) {
			return array('l' . $n, 'text', str_repeat($letter, 80));
		}, range(1, WS_TALK_CANVAS_LAYERS)));

		foreach ($outline['layers'] as $n => $layer) {
			$outline['layers'][$n]['text'] = str_repeat($letter, WS_TALK_CANVAS_TEXT);
		}

		$got = ws_talk_canvas_check((string) json_encode($outline, JSON_UNESCAPED_UNICODE));
		pg_assert_true($got['ok'], $letter);
		pg_assert_true(ws_talk_canvas_of(array('ai_state' => ws_talk_canvas_state($got['outline']))) !== null, 'read back: ' . $letter);
	}
}

// A free photo added with a look keeps it on its way to the
// canvas: the check accepts them, as it does on a picture of Files.
function test_assistant_canvas_hunt_photo_looks()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');
	ws_canvas_ai_photo_load();
	$record = ws_canvas_photo_unsplash_record(array('id' => 'Ab_9-x', 'width' => 3000, 'height' => 2000, 'alt_description' => 'a pine forest',
		'urls' => array('regular' => 'https://images.unsplash.com/photo-1?w=1080', 'small' => 'https://images.unsplash.com/photo-1?w=400'),
		'links' => array('html' => 'https://unsplash.com/photos/Ab_9-x', 'download_location' => 'https://api.unsplash.com/photos/Ab_9-x/download?ixid=1'),
		'user' => array('name' => 'Grace', 'links' => array('html' => 'https://unsplash.com/@grace'))));
	$op = array('op' => 'add', 'type' => 'photo', 'source' => 'unsplash', 'id' => 'Ab_9-x', 'w' => 400, 'blend' => 'multiply', 'duotone' => array('#101010', '#fafafa'));
	$checked = ws_talk_canvas_ops_check(array($op), assistant_canvas_hunt_asked(array()));
	pg_assert_same('', $checked['error']);

	$step = ws_talk_canvas_photo_step($checked['operations'][0], 'unsplash', $record);
	pg_assert_same(array('image', 400), array($step['type'], $step['w']));
	pg_assert_same(array('multiply', array('#101010', '#fafafa')), array($step['blend'] ?? null, $step['duotone'] ?? null));
	pg_assert_same(false, isset($step['source']) || isset($step['id']));
	pg_assert_contains('ws_talk_canvas_photo_step(', pg_test_function_source('ws_talk_canvas_photo_steps'));
}

// A step the canvas would report as done while it changes nothing, or does
// the opposite, is refused with what it takes.
function test_assistant_canvas_hunt_empty_steps()
{
	$asked = assistant_canvas_hunt_asked(array(array('l1', 'text', 'Title'), array('l2', 'rect', 'Card')));
	$refused = array(
		'lock without locked unlocks' => array('op' => 'lock', 'layer' => 'l2'),
		'box without a side'          => array('op' => 'box', 'layer' => 'l2'),
		'box of no width'             => array('op' => 'box', 'layer' => 'l2', 'x' => 5, 'w' => 0),
		'box of a negative height'    => array('op' => 'box', 'layer' => 'l2', 'h' => -20),
		'a width on a text'           => array('op' => 'box', 'layer' => 'Title', 'w' => 400),
		'style without a field'       => array('op' => 'style', 'layer' => 'l2'),
		'text without text'           => array('op' => 'text', 'layer' => 'l1', 'color' => '#ffffff'),
		'text of spaces'              => array('op' => 'text', 'layer' => 'l1', 'text' => " \u{00A0}"),
		'name without name'           => array('op' => 'name', 'layer' => 'l1'),
		'add text without text'       => array('op' => 'add', 'type' => 'text', 'x' => 10),
		'add of no height'            => array('op' => 'add', 'type' => 'shape', 'w' => 20, 'h' => 0),
	);

	foreach ($refused as $why => $op) {
		$got = ws_talk_canvas_ops_check(array($op), $asked);
		pg_assert_false($got['ok'], $why);
		pg_assert_contains('Nothing was changed.', $got['error'], $why);
	}

	$kept = ws_talk_canvas_ops_check(array(
		array('op' => 'lock', 'layer' => 'l2', 'locked' => false),
		array('op' => 'box', 'layer' => 'l1', 'x' => 0, 'rot' => -8),
		array('op' => 'box', 'layer' => 'l2', 'w' => 300),
		array('op' => 'style', 'layer' => 'l2', 'opacity' => 0),
		array('op' => 'text', 'layer' => 'l1', 'text' => '0'),
	), $asked);
	pg_assert_same('', $kept['error']);
}

// The canvas passes over a font it does not have and an alignment it does
// not know: refused here with the ones there are, and told beforehand.
function test_assistant_canvas_hunt_font_align()
{
	$asked = assistant_canvas_hunt_asked(array(array('l1', 'text', 'Title')));

	foreach (array('Playfair Display', 'g:Inter', 'Serif') as $font) {
		$got = ws_talk_canvas_ops_check(array(array('op' => 'add', 'type' => 'text', 'text' => 'Yaz', 'font' => $font)), $asked);
		pg_assert_false($got['ok'], $font);
		pg_assert_contains('sans, serif, hand, display, mono', $got['error']);
		pg_assert_false(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'l1', 'font' => $font, 'size' => 40)), $asked)['ok'], $font);
	}

	pg_assert_contains('left, center or right', ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'l1', 'align' => 'justify')), $asked)['error']);
	pg_assert_same('', ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'l1', 'font' => 'display', 'align' => 'right')), $asked)['error']);
	pg_assert_contains('font (sans, serif, hand, display, mono)', ws_talk_canvas_ops_text());

	// The canvas's own list.
	$model = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js');
	preg_match('/var TEXT_FONTS = \{(.*?)\n    \};/s', $model, $list);
	preg_match_all('/^\s+([a-z]+):/m', $list[1] ?? '', $names);
	pg_assert_same($names[1], ws_canvas_write_stacks());
}

// A line, an arrow and a pen stroke have no inside: a fill on them changes
// nothing on the canvas, so the assistant is sent to the colour.
function test_assistant_canvas_hunt_fill_on_line()
{
	$asked = assistant_canvas_hunt_asked(array(array('l1', 'line', 'Rule'), array('l2', 'arrow', 'Arrow'), array('l3', 'pen', 'Pen'), array('l4', 'path', 'Path'), array('l5', 'star', 'Star')));

	foreach (array('l1', 'l2', 'l3') as $layer) {
		pg_assert_false(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => $layer, 'fill' => '#ff0000', 'stroke' => 4)), $asked)['ok'], $layer);
		pg_assert_same('', ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => $layer, 'color' => '#ff0000')), $asked)['error'], $layer);
	}

	foreach (array('l4', 'l5') as $layer) {
		pg_assert_same('', ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => $layer, 'fill' => '#ff0000')), $asked)['error'], $layer);
	}

	$line = array('op' => 'add', 'type' => 'shape', 'shape' => 'line', 'x' => 0, 'y' => 0, 'x2' => 90, 'y2' => 0);
	pg_assert_false(ws_talk_canvas_ops_check(array($line + array('fill' => '#ff0000')), $asked)['ok']);
	pg_assert_same('', ws_talk_canvas_ops_check(array($line + array('color' => '#ff0000')), $asked)['error']);
}
