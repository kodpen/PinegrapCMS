<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an SVG's root and its sizes say when it becomes layers of
 * the Artifact Canvas (pg_image_editor_model.js, includes/workspace/
 * canvas_svg.php): the look a root hands down, how its view box is fitted,
 * lengths in per cent and in units. Each case is asked of the server's
 * function and of the editor's own.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');

// The answers of the editor's function M[$name] to each list of arguments;
// null where node is not there.
function image_editor_svg_root_node($name, $cases)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgsvgroot') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { return M.' . $name . '.apply(null, c); })));');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$got = ($code === 0) ? json_decode(implode("\n", $out), true) : null;

	pg_assert_true(is_array($got), ($code === 0) ? 'node answered' : implode("\n", $out));

	return $got;
}

// A drawing's one imported layer, its markup.
function image_editor_svg_root_markup($svg)
{
	$made = ws_canvas_svg_layer(pg_svg_sanitize($svg));

	return $made ? $made['layer']['markup'] : '';
}

// What the root says of its look: its attributes, over them the rules that
// name it, over those its style attribute.
function test_image_editor_svg_root_look()
{
	$cases = array(
		array(array('fill' => 'red', 'width' => '10', 'style' => 'fill: none; stroke: #0a0'), ''),
		array(array('id' => 'r', 'class' => 'icon big', 'fill' => 'red'), '#r .icon{fill: none; stroke: #00f}' . "\n" . '.icon.big{stroke: #0f0}' . "\n" . '.icon.other, .icon path{fill: #111}'),
		array(array('id' => 'r', 'opacity' => '0.3', 'clip-path' => 'url(#c)'), '#r{letter-spacing: 4px !important}'),
		array(array('style' => 'fill-rule:evenodd;clip-rule:evenodd;transform-origin:center'), ''),
		array(array('viewBox' => '0 0 1 1'), ''),
	);
	$want = array(
		array('fill' => 'none', 'stroke' => '#0a0'),
		array('fill' => 'none', 'stroke' => '#0f0'),
		array('opacity' => '0.3', 'clip-path' => 'url(#c)', 'letter-spacing' => '4px'),
		array('fill-rule' => 'evenodd', 'clip-rule' => 'evenodd'),
		array(),
	);
	$node = image_editor_svg_root_node('svgRootLook', $cases);

	foreach ($cases as $i => $case) {
		$got = ws_canvas_svg_root_look($case[0], $case[1]);
		ksort($got);
		ksort($want[$i]);
		pg_assert_same($want[$i], $got, 'the server reads the look of root ' . $i);

		if ($node !== null) {
			ksort($node[$i]);
			pg_assert_same($want[$i], $node[$i], 'the editor reads the look of root ' . $i);
		}
	}
}

function test_image_editor_svg_root_look_reaches_the_layer()
{
	$open = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40" ';
	$markup = image_editor_svg_root_markup($open . 'style="fill:none;stroke:#0a0" opacity="0.5"><path d="M0 0H9V9Z"/></svg>');

	pg_assert_true((strpos($markup, 'fill="none"') !== false) && (strpos($markup, 'stroke="#0a0"') !== false), 'the root\'s style is on the imported layer');
	pg_assert_true(strpos($markup, 'opacity="0.5"') !== false, 'and its opacity');

	$markup = image_editor_svg_root_markup($open . 'class="icon"><style>.icon{fill:none;stroke:#00f}</style><path d="M0 0H9V9Z"/></svg>');

	pg_assert_true((strpos($markup, 'fill="none"') !== false) && (strpos($markup, 'stroke="#00f"') !== false), 'and what a rule on its class says');

	$got = ws_canvas_split_layers(pg_svg_sanitize($open . 'style="fill:none;stroke:#0a0" opacity="0.5"><path d="M0 0H9V9Z"/><path fill="red" d="M0 0H9V9Z"/></svg>'));

	pg_assert_true(strpos($got['layers'][0]['markup'], 'fill="none"') !== false, 'each part takes the root\'s style');
	pg_assert_true(strpos($got['layers'][1]['markup'], 'fill="red"') !== false, 'but keeps a colour of its own');
	pg_assert_same(array(0.5, 0.5), array_column($got['layers'], 'opacity'), 'and the root\'s opacity is the layer\'s');
}

// A colour is no reference, though an element has its letters as an id.
function test_image_editor_svg_root_colour_named_as_an_id()
{
	$markup = image_editor_svg_root_markup('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect id="add" width="9" height="9" fill="#add"/><use href="#add" x="9" stroke="#add"/></svg>');

	pg_assert_true(strpos($markup, 'fill="#add"') !== false, 'the fill keeps its colour');
	pg_assert_true(strpos($markup, 'stroke="#add"') !== false, 'and the stroke its own');
	pg_assert_true(strpos($markup, 'href="#i1-add"') !== false, 'while the reference follows the new id');

	$cases = array(array('#add', array('add' => 'i1-add'), false), array('#add', array('add' => 'i1-add'), true), array('url(#add)', array('add' => 'i1-add'), false));
	$want = array('#add', '#i1-add', 'url(#i1-add)');
	$node = image_editor_svg_root_node('svgRenameValue', $cases);

	foreach ($cases as $i => $case) {
		pg_assert_same($want[$i], ws_canvas_svg_rename_value($case[0], $case[1], $case[2]), 'the server renames case ' . $i);
	}

	if ($node !== null) {
		pg_assert_same($want, $node, 'and the editor renames alike');
	}
}

// How a view box of another ratio than the picture is fitted.
function test_image_editor_svg_root_fits_the_view_box_as_told()
{
	$cases = array(
		array('400', '100', '0 0 100 100', ''),
		array('400', '100', '0 0 100 100', 'none'),
		array('400', '100', '0 0 100 100', 'xMinYMid'),
		array('400', '100', '0 0 100 100', ' xMaxYMax meet '),
		array('400', '100', '0 0 100 100', 'xMidYMin slice'),
		array('400', '100', '0 0 100 100', 'xMidYMid slice'),
		array('400', '100', '10 0 100 100', 'none'),
		array('400', '100', '0 0 100 100', 'defer nonsense'),
	);
	$want = array('matrix(1 0 0 1 150 0)', 'matrix(4 0 0 1 0 0)', 'matrix(1 0 0 1 0 0)', 'matrix(1 0 0 1 300 0)', 'matrix(4 0 0 4 0 0)', 'matrix(4 0 0 4 0 -150)', 'matrix(4 0 0 1 -40 0)', 'matrix(1 0 0 1 150 0)');
	$node = image_editor_svg_root_node('svgRoot', $cases);

	foreach ($cases as $i => $case) {
		$got = ws_canvas_svg_root($case[0], $case[1], $case[2], $case[3]);
		pg_assert_same($want[$i], ws_canvas_svg_matrix_text($got['m']), 'the server fits case ' . $i);

		if ($node !== null) {
			pg_assert_same($want[$i], ws_canvas_svg_matrix_text($node[$i]['m']), 'the editor fits case ' . $i);
		}
	}

	$markup = image_editor_svg_root_markup('<svg xmlns="http://www.w3.org/2000/svg" width="400" height="100" viewBox="0 0 100 100" preserveAspectRatio="none"><rect width="100" height="100"/></svg>');

	pg_assert_true(strpos($markup, 'matrix(4 0 0 1 0 0)') !== false, 'an imported file is stretched as it asks');
}

// Lengths in per cent and in units as plain numbers, one or a list.
function test_image_editor_svg_root_lengths_in_units()
{
	$cases = array(
		array('50%', 80), array(' -12.5% ', 80), array('1in', 80), array('1cm 2px, 50%', 200), array('0.5pc', null), array('50%', null),
		array('12', 80), array('2em', 80), array('auto', 80), array('', 80), array('1e1mm', 80), array('30 60', 80),
	);
	$want = array('40', '-10', '96', '37.795276 2 100', '8', '50%', '12', '2em', 'auto', '', '37.795276', '30 60');
	$node = image_editor_svg_root_node('svgPlain', $cases);

	foreach ($cases as $i => $case) {
		pg_assert_same($want[$i], ws_canvas_svg_units($case[0], $case[1]), 'the server reads length ' . $i);
	}

	if ($node !== null) {
		pg_assert_same($want, $node, 'and the editor reads them alike');
	}
}

function test_image_editor_svg_root_import_keeps_no_percentage()
{
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="400" viewBox="0 0 400 300"><defs>'
		. '<linearGradient id="g" x1="0%" x2="100%"><stop offset="50%" stop-color="red"/></linearGradient>'
		. '<linearGradient id="u" gradientUnits="userSpaceOnUse" x1="0%" x2="50%"><stop offset="0"/></linearGradient>'
		. '<symbol id="s" viewBox="0 0 10 10"><rect id="in" width="50%" height="5"/></symbol>'
		. '<clipPath id="c" clipPathUnits="objectBoundingBox"><rect id="part" width="50%" height="1"/></clipPath></defs>'
		. '<rect id="back" width="100%" height="100%" stroke-width="1%"/><g><text id="t" x="50%" y="1in" style="font-size: 12pt; fill: red">Bir</text></g>'
		. '<circle id="o" cx="25%" cy="50%" r="10%"/><svg id="n" x="50%" width="50%" height="30"><rect id="deep" width="50%" height="10%"/></svg></svg>';
	$markup = image_editor_svg_root_markup($svg);

	foreach (array(
		'id="i1-back" width="400" height="300" stroke-width="3.535534"', 'id="i1-t" x="200" y="96" style="font-size: 16px; fill: red"', 'cx="100" cy="150" r="35.355339"',
		'x1="0%" x2="100%"', 'x1="0" x2="200"', 'offset="50%"', 'id="i1-in" width="5"', 'id="i1-part" width="50%"', 'x="200" width="200" height="30"', 'id="i1-deep" width="100" height="3"',
	) as $piece) {
		pg_assert_true(strpos($markup, $piece) !== false, $piece . ' is in the import: ' . $markup);
	}

	$got = ws_canvas_split_layers(pg_svg_sanitize($svg));

	pg_assert_same(array(800, 400), array($got['w'], $got['h']), 'the canvas has the file\'s size');
	pg_assert_true(($got['layers'][0]['w'] > 530) && ($got['layers'][0]['h'] > 399), 'a background of 100% covers the drawing when it is taken apart');
}

// The opacity a saved element carries: its own times its layer's, written
// where nothing of its style goes over it.
function test_image_editor_svg_root_saved_opacity()
{
	$cases = array(
		array(array(), '', 0.5), array(array('opacity' => '0.5'), '', 0.5), array(array('style' => 'fill:red;opacity:0.8'), '', 0.5),
		array(array('class' => 'k', 'opacity' => '1'), '.k{opacity:50%}', 0.5), array(array('class' => 'k'), '.k{fill:red}', 0.25),
	);
	$node = image_editor_svg_root_node('svgFade', $cases);

	if ($node !== null) {
		pg_assert_same(array(
			array('value' => 0.5, 'style' => false), array('value' => 0.25, 'style' => false), array('value' => 0.4, 'style' => true),
			array('value' => 0.25, 'style' => true), array('value' => 0.25, 'style' => false),
		), $node, 'an element\'s own opacity, however it is written, is kept with the layer\'s');
	}
}

// A drawing inside a drawing, taken apart: its box is where it is drawn.
function test_image_editor_svg_root_nested_drawing_has_its_box()
{
	$got = ws_canvas_split_layers(pg_svg_sanitize('<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200">'
		. '<svg x="200" y="20" width="100" height="100"><rect width="50" height="40"/></svg>'
		. '<svg x="10" width="100" height="100" viewBox="0 0 10 10"><rect x="1" y="1" width="8" height="8"/></svg></svg>'));
	$box = function ($l) {
		return array($l['x'], $l['y'], $l['w'], $l['h']);
	};

	pg_assert_same(array(200, 20, 50, 40), $box($got['layers'][0]), 'one with a place of its own');
	pg_assert_same(array(20, 10, 80, 80), $box($got['layers'][1]), 'and one with a view box');
}

// Whether a colour chosen in the panel must go into the style attribute.
function test_image_editor_svg_root_paint_goes_over_the_style()
{
	$cases = array(
		array('fill:#0a0', '', 'fill'), array('', '.a{stroke:red;fill : #0a0}', 'fill'), array('', '.a{fill-opacity:1}', 'fill'),
		array('fill-rule:evenodd', '', 'fill'), array(null, null, 'stroke'), array('', '.fill{stroke:red}', 'fill'),
	);
	$node = image_editor_svg_root_node('svgStyled', $cases);

	if ($node !== null) {
		pg_assert_same(array(true, true, false, false, false, false), $node, 'a property of the style attribute or of a rule goes over the attribute');
	}
}

// The colour control knows #rrggbb and transparent; a style is read back as
// rgb(), a file writes #0a0 and none.
function test_image_editor_svg_root_paint_as_the_swatches_know_it()
{
	$node = image_editor_svg_root_node('svgSwatch', array(array('rgb(229, 57, 53)'), array('#0a0'), array('none'), array(''), array('url(#g)'), array('#E53935')));

	if ($node !== null) {
		pg_assert_same(array('#e53935', '#00aa00', 'transparent', '', 'url(#g)', '#e53935'), $node, 'a dot is ringed and the code shown');
	}
}
