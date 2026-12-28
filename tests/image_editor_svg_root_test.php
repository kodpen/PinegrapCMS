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
