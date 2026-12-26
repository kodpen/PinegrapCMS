<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the check of a canvas's drawing
 * (includes/workspace/canvas_check.php): what counts as a fault, what is
 * drawn so on purpose, how a layer is named and the sentences made of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check.php');

function workspace_canvas_check_layer($type, $id, $box, $extra = array())
{
	$own = array(
		'rect' => array('color' => '#224466', 'fill' => 'solid', 'stroke' => 0),
		'ellipse' => array('color' => '#224466', 'fill' => 'solid', 'stroke' => 0),
		'text' => array('text' => 'Hello', 'font' => 'g:Roboto', 'size' => 20, 'weight' => 400, 'align' => 'left', 'color' => '#000000'),
	);

	return $extra + array('id' => $id, 'type' => $type, 'x' => $box[0], 'y' => $box[1], 'w' => $box[2], 'h' => $box[3], 'rot' => 0, 'opacity' => 1) + ($own[$type] ?? array());
}

function workspace_canvas_check_doc($layers, $extra = array())
{
	return $extra + array('v' => 1, 'artboard' => array('width' => 1000, 'height' => 500, 'background' => '#ffffff'), 'layers' => $layers);
}

// Every letter ten pixels wide: the figures below are counted by hand.
function workspace_canvas_check_measure($layer)
{
	$lines = explode("\n", $layer['text']);

	return array(max(array_map('mb_strlen', $lines)) * 10.0, count($lines) * 25.0);
}

function workspace_canvas_check_kinds($layers, $extra = array())
{
	return array_map(function ($f) {
		return $f['kind'] . ':' . $f['layer'];
	}, ws_canvas_check(workspace_canvas_check_doc($layers, $extra), 'workspace_canvas_check_measure'));
}

function workspace_canvas_check_svg($inside, $id = 'art', $extra = array())
{
	return $extra + array('id' => $id, 'type' => 'svg', 'kind' => 'art', 'x' => 0, 'y' => 0, 'w' => 1000, 'h' => 500, 'rot' => 0, 'opacity' => 1,
		'vb' => array('x' => 0, 'y' => 0, 'w' => 1000, 'h' => 500), 'markup' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 500">' . $inside . '</svg>');
}

function test_workspace_canvas_check_a_layer_outside_the_artboard()
{
	pg_assert_same(array('outside:gone', 'outside:above'), workspace_canvas_check_kinds(array(
		workspace_canvas_check_layer('rect', 'gone', array(1010, 100, 50, 50)),
		workspace_canvas_check_layer('text', 'above', array(100, -80, 50, 25)),
	)), 'wholly outside, a shape and words');
	pg_assert_same(array(), workspace_canvas_check_kinds(array(
		workspace_canvas_check_layer('ellipse', 'bleed', array(-200, -200, 500, 500)),
		workspace_canvas_check_layer('rect', 'corner', array(995, 495, 200, 200)),
		// A turn of a quarter brings it onto the board.
		workspace_canvas_check_layer('rect', 'turned', array(1010, 200, 20, 200), array('rot' => 90)),
		workspace_canvas_check_layer('rect', 'hidden', array(2000, 0, 10, 10), array('hidden' => true)),
		workspace_canvas_check_layer('rect', 'moves', array(1200, 0, 10, 10), array('anim' => array('keys' => array(array('t' => 0))))),
	)), 'a bleed over the edge, a hidden layer and one that moves are no faults');
}

function test_workspace_canvas_check_words_past_the_edge()
{
	$long = str_repeat('a', 40);

	pg_assert_same(array('edge:right', 'edge:below'), workspace_canvas_check_kinds(array(
		workspace_canvas_check_layer('text', 'right', array(700, 100, 100, 25), array('text' => $long)),
		workspace_canvas_check_layer('text', 'below', array(10, 460, 100, 25), array('text' => "a\nb\nc")),
	)), 'words are measured, their written box is not believed');
	// The free side moves with the alignment: 40 letters are 400 wide.
	pg_assert_same(array(), workspace_canvas_check_kinds(array(
		workspace_canvas_check_layer('text', 'r', array(700, 100, 200, 25), array('text' => $long, 'align' => 'right')),
		workspace_canvas_check_layer('text', 'c', array(700, 200, 200, 25), array('text' => $long, 'align' => 'center')),
		workspace_canvas_check_layer('text', 'faint', array(700, 300, 200, 25), array('text' => $long, 'opacity' => 0.1)),
	)), 'aligned words, and faint giant letters laid as a ground');
}

function test_workspace_canvas_check_words_wider_than_their_box()
{
	$button = workspace_canvas_check_layer('rect', 'button', array(100, 100, 200, 50), array('name' => 'Button'));
	$found = ws_canvas_check(workspace_canvas_check_doc(array($button, workspace_canvas_check_layer('text', 'label', array(120, 112, 100, 25), array('text' => str_repeat('a', 30))))), 'workspace_canvas_check_measure');

	pg_assert_same(1, count($found));
	pg_assert_same(array('wide', 'label', 'button', 'Button', 120), array($found[0]['kind'], $found[0]['layer'], $found[0]['other'], $found[0]['other_name'], $found[0]['by']));

	pg_assert_same(array('tall:label'), workspace_canvas_check_kinds(array($button, workspace_canvas_check_layer('text', 'label', array(120, 105, 100, 25), array('text' => "aaaa\nbbbb\ncccc")))));
	pg_assert_same(array(), workspace_canvas_check_kinds(array($button, workspace_canvas_check_layer('text', 'label', array(120, 112, 100, 25), array('text' => 'aaaaaaaaaa')))), 'words that fit');
}

function test_workspace_canvas_check_shapes_behind_words_that_are_no_box()
{
	$title = array('text' => str_repeat('a', 40));

	pg_assert_same(array(), workspace_canvas_check_kinds(array(workspace_canvas_check_layer('rect', 'marker', array(100, 105, 160, 14)), workspace_canvas_check_layer('text', 't', array(100, 100, 100, 25), $title))), 'a marker stroke behind some words');
	pg_assert_same(array(), workspace_canvas_check_kinds(array(workspace_canvas_check_layer('rect', 'stripe', array(290, 80, 30, 120)), workspace_canvas_check_layer('text', 't', array(100, 100, 400, 25), $title))), 'a stripe behind their middle');
	pg_assert_same(array(), workspace_canvas_check_kinds(array(workspace_canvas_check_layer('rect', 'half', array(0, 0, 400, 500)), workspace_canvas_check_layer('text', 't', array(200, 100, 400, 25), $title))), 'half of a split ground the title runs across');
	pg_assert_same(array(), workspace_canvas_check_kinds(array(workspace_canvas_check_layer('ellipse', 'sun', array(80, 80, 60, 60)), workspace_canvas_check_layer('text', 't', array(100, 100, 400, 25), $title))), 'a dot at their start');
}

function test_workspace_canvas_check_a_covered_layer()
{
	$small = workspace_canvas_check_layer('text', 'small', array(120, 112, 100, 25), array('text' => 'aaaa', 'name' => 'Price'));
	$card = workspace_canvas_check_layer('rect', 'card', array(100, 100, 300, 200));
	$found = ws_canvas_check(workspace_canvas_check_doc(array($small, $card)), 'workspace_canvas_check_measure');

	pg_assert_same(array('covered', 'small', 'Price', 'card'), array($found[0]['kind'], $found[0]['layer'], $found[0]['name'], $found[0]['other']));
	pg_assert_same(array(), workspace_canvas_check_kinds(array($card, $small)), 'the words on the card');

	foreach (array('glass' => array('opacity' => 0.6), 'line' => array('fill' => 'none', 'stroke' => 2), 'soft' => array('fill' => 'soft'),
		'group' => array('grp' => array('g'), 'gfx' => array('g' => array('opacity' => 0.5))), 'blend' => array('blend' => 'multiply'), 'round' => array('radius' => 150),
		'moves' => array('anim' => array('in' => array('type' => 'fade'))), 'hidden' => array('hidden' => true)) as $why => $extra) {
		pg_assert_same(array(), workspace_canvas_check_kinds(array($small, $extra + $card)), $why . ' covers nothing');
	}

	pg_assert_same(array(), workspace_canvas_check_kinds(array(workspace_canvas_check_layer('rect', 'ground', array(0, 0, 1000, 500)), workspace_canvas_check_layer('rect', 'over', array(-5, -5, 1010, 510)))), 'a ground laid over a ground hides nothing drawn');
	pg_assert_same(array(), workspace_canvas_check_kinds(array(workspace_canvas_check_layer('rect', 'ground', array(0, 0, 1000, 500)), $card, $small)), 'a ground under everything');
}

function test_workspace_canvas_check_a_mask_is_no_fault()
{
	// The top layer of a masked group is its shape; what it cuts runs over it.
	pg_assert_same(array(), workspace_canvas_check_kinds(array(
		workspace_canvas_check_layer('image', 'photo', array(-900, 50, 1800, 400), array('src' => '/p.jpg', 'grp' => array('g'))),
		workspace_canvas_check_layer('text', 'cut', array(120, 120, 100, 25), array('text' => str_repeat('a', 200), 'grp' => array('g'))),
		workspace_canvas_check_layer('rect', 'mask', array(100, 100, 200, 100), array('grp' => array('g'), 'clipMask' => 'g')),
	)));
	pg_assert_same(array(), workspace_canvas_check_kinds(array(
		workspace_canvas_check_svg('<defs><clipPath id="c"><rect width="40" height="40"/></clipPath></defs><g clip-path="url(#c)"><text x="990" y="50" font-size="20">Words that a clip path cuts on purpose</text></g><circle r="9"/>'),
	)));
}

function test_workspace_canvas_check_an_empty_layer()
{
	pg_assert_same(array('empty:words', 'empty:picture', 'empty:flat', 'empty:bare', 'empty:clear', 'empty:nothing'), workspace_canvas_check_kinds(array(
		workspace_canvas_check_layer('text', 'words', array(10, 10, 100, 25), array('text' => " \n")),
		workspace_canvas_check_layer('image', 'picture', array(10, 10, 100, 25), array('src' => '')),
		workspace_canvas_check_layer('rect', 'flat', array(10, 10, 100, 0)),
		workspace_canvas_check_layer('rect', 'bare', array(10, 10, 100, 50), array('fill' => 'none')),
		workspace_canvas_check_layer('rect', 'clear', array(10, 10, 100, 50), array('opacity' => 0)),
		workspace_canvas_check_svg('<g><title>Leaf</title></g>', 'nothing'),
	)));
	pg_assert_same(array(), workspace_canvas_check_kinds(array(
		workspace_canvas_check_layer('line', 'rule', array(10, 10, 100, 0), array('stroke' => 2)),
		workspace_canvas_check_layer('frame', 'frame', array(10, 10, 100, 100)),
		workspace_canvas_check_layer('text', 'box', array(10, 10, 100, 25), array('text' => '', 'bg' => '#ff0000')),
	)), 'a rule, a frame (told apart as an empty frame) and a text box drawn by its ground');
}

function test_workspace_canvas_check_reads_the_words_of_a_drawing()
{
	$button = '<rect x="100" y="100" width="200" height="50" rx="8" fill="#224466"/>';
	$found = ws_canvas_check(workspace_canvas_check_doc(array(workspace_canvas_check_svg('<style>.l{font-size:20px}</style>' . $button . '<text class="l" x="120" y="130">' . str_repeat('a', 30) . '</text>'))));

	pg_assert_same(array('wide', 'art', str_repeat('a', 30)), array($found[0]['kind'], $found[0]['layer'], $found[0]['words']));
	pg_assert_same(1, count($found));
	pg_assert_same(array(), ws_canvas_check(workspace_canvas_check_doc(array(workspace_canvas_check_svg($button . '<text x="200" y="130" text-anchor="middle" font-size="20" fill="#fff">Buy now</text>')))), 'a label in its button');

	$run = ws_canvas_check(workspace_canvas_check_doc(array(workspace_canvas_check_svg('<g transform="translate(600 0)"><text x="120" y="130" font-size="40">' . str_repeat('a', 30) . '</text></g>'))));
	pg_assert_same(array('edge'), array_column($run, 'kind'), 'past the board, through the groups\' moves');

	// Its words taken out as a layer of their own, the box left in the art;
	// and a style rule kept beside the layers.
	$apart = array(workspace_canvas_check_svg($button), workspace_canvas_check_layer('text', 'l', array(120, 112, 100, 25), array('text' => str_repeat('a', 30))));
	pg_assert_same(array('wide:l'), workspace_canvas_check_kinds($apart));
	pg_assert_same(array('wide:art'), workspace_canvas_check_kinds(array(workspace_canvas_check_svg($button . '<text class="k" x="120" y="130">twelve chars</text>')),
		array('svgDefs' => '<style>#root .k{font-size:36px}</style>', 'svgRootId' => 'root')));

	$under = ws_canvas_check(workspace_canvas_check_doc(array(workspace_canvas_check_svg('<text x="120" y="130" font-size="20">Under</text>' . $button))));
	pg_assert_same(array('covered'), array_column($under, 'kind'), 'words under a box drawn after them');

	pg_assert_same(array(), ws_canvas_check(workspace_canvas_check_doc(array(workspace_canvas_check_svg($button . '<text transform="translate(120 440) rotate(-90)" font-size="20">Turned words over a small box</text>')))), 'turned words are not judged against a box');
	pg_assert_same(array(), ws_canvas_check(workspace_canvas_check_doc(array(workspace_canvas_check_svg('<rect width="4" height="4"', 'broken')))), 'markup nobody can read is not guessed at');
}

function test_workspace_canvas_check_every_scene_and_its_name()
{
	$gone = workspace_canvas_check_layer('rect', 'gone', array(1010, 100, 50, 50));
	$found = ws_canvas_check(json_decode(json_encode(workspace_canvas_check_doc(array($gone), array('scene' => 'b', 'scenes' => array(
		array('id' => 'a', 'name' => 'Opening', 'layers' => array($gone)), array('id' => 'b', 'layers' => array()),
	))))));

	pg_assert_same(array('a', 'b'), array_column($found, 'scene'), 'an object, scene by scene, the open one\'s layers read from the board');
	pg_assert_same(array(), ws_canvas_check(null));
	pg_assert_same(array(), ws_canvas_check(array('layers' => 'x')));
}

function test_workspace_canvas_check_names_a_layer_as_the_outline_does()
{
	$layers = array(
		workspace_canvas_check_layer('rect', 'l12', array(0, 0, 10, 10)),
		workspace_canvas_check_layer('rect', 'l3', array(0, 0, 10, 10)),
		workspace_canvas_check_layer('text', 'l1', array(0, 0, 10, 10)),
		workspace_canvas_check_layer('text', 'l2', array(0, 0, 10, 10), array('name' => 'Title')),
	);

	pg_assert_same('Box 2', ws_canvas_check_layer_name($layers[0], $layers), 'numbered by the ids\' numbers, not by the order');
	pg_assert_same('Box 1', ws_canvas_check_layer_name($layers[1], $layers));
	pg_assert_same('Hello', ws_canvas_check_layer_name($layers[2], $layers), 'a text by its words');
	pg_assert_same('Text 1', ws_canvas_check_layer_name(array('text' => '') + $layers[2], $layers));
	pg_assert_same('Title', ws_canvas_check_layer_name($layers[3], $layers));
	pg_assert_same('Text', ws_canvas_check_layer_name(array('text' => '') + $layers[2], array($layers[2])), 'the only one has no number');
}

function test_workspace_canvas_check_says_it_in_sentences()
{
	$found = ws_canvas_check(workspace_canvas_check_doc(array(
		workspace_canvas_check_layer('rect', 'b', array(100, 100, 200, 50), array('name' => 'Button')),
		workspace_canvas_check_layer('text', 'l', array(120, 112, 100, 25), array('text' => str_repeat('a', 30), 'name' => 'Label')),
		workspace_canvas_check_layer('rect', 'gone', array(1010, 100, 50, 50), array('name' => 'Leaf')),
	)), 'workspace_canvas_check_measure');

	pg_assert_same(array('Label: the words are 120 px wider than their box (Button).', 'Leaf: it lies outside the artboard.'), ws_canvas_check_lines($found));
	pg_assert_same(array('Label [l]: the words are 120 px wider than their box (Button).', 'Leaf [gone]: it lies outside the artboard.'), ws_canvas_check_lines($found, true), 'with the ids for whoever mends it');

	$many = array_fill(0, 30, $found[1]);
	pg_assert_same(13, count(ws_canvas_check_lines($many)), 'a dozen, then how many more');
}
