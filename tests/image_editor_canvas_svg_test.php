<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cleaning of a kept image editor document's SVG
 * (includes/fn/image_editor.php): an svg layer's markup, the document's
 * svgDefs and svgRootId pass through pg_svg_sanitize() before the document
 * is stored and when it is handed back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A canvas document (decoded as objects) with the given layers and SVG.
function image_editor_canvas_svg_doc($layers, $defs = null, $root = null)
{
	$doc = array(
		'v'        => 1,
		'artboard' => array('width' => 200, 'height' => 100, 'background' => 'transparent'),
		'layers'   => $layers);

	if ($defs !== null) {
		$doc['svgDefs'] = $defs;
	}

	if ($root !== null) {
		$doc['svgRootId'] = $root;
	}

	return json_decode(json_encode($doc));
}

// An svg layer with its markup.
function image_editor_canvas_svg_layer($markup, $id = 'l1')
{
	return array('id' => $id, 'type' => 'svg', 'kind' => 'g', 'markup' => $markup, 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'rot' => 0);
}

// An event handler in a layer's markup is gone, the drawing stays.
function test_image_editor_canvas_svg_layer_handler()
{
	$doc = image_editor_canvas_svg_doc(array(image_editor_canvas_svg_layer('<g><image href="x" onerror="alert(1)"/><rect x="1" y="2" width="3" height="4" fill="#ff0000" onclick="alert(2)"/></g>')));
	$out = pg_image_editor_doc_svg_clean($doc);
	$markup = $out->layers[0]->markup;

	pg_assert_false(stripos($markup, 'onerror') !== false, 'no onerror');
	pg_assert_false(stripos($markup, 'onclick') !== false, 'no onclick');
	pg_assert_false(stripos($markup, 'alert') !== false, 'no handler code');
	pg_assert_contains('<rect x="1" y="2" width="3" height="4" fill="#ff0000"/>', $markup, 'rect kept');

	// The document given is not changed.
	pg_assert_contains('onerror', $doc->layers[0]->markup, 'input untouched');

	foreach (array('<script>alert(1)</script>', '<foreignObject><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject>', 'not markup <', '') as $bad) {
		$clean = pg_image_editor_doc_svg_clean(image_editor_canvas_svg_doc(array(image_editor_canvas_svg_layer($bad))));
		pg_assert_same('<g/>', $clean->layers[0]->markup, 'nothing left draws an empty group: ' . $bad);
	}
}

// Stored and opened documents both go through the cleaning.
function test_image_editor_canvas_svg_doc_json()
{
	$doc = image_editor_canvas_svg_doc(array(image_editor_canvas_svg_layer('<circle cx="5" cy="5" r="5" onload="alert(1)"/>')), '<defs><style>path{display:none}</style></defs>', 'x" onload="a');
	$json = pg_image_editor_canvas_doc_json($doc);

	pg_assert_true($json !== '', 'canvas kept');
	pg_assert_false(stripos($json, 'onload') !== false, 'canvas: no onload');
	pg_assert_false(strpos($json, 'display') !== false, 'canvas: no unscoped rule');

	$json = pg_image_editor_animation_doc_json($doc, 0, 0, 'gif');
	pg_assert_true($json !== '', 'animation kept');
	pg_assert_false(stripos($json, 'onload') !== false, 'animation: no onload');

	// A photo's document, kept in a save row.
	$doc->source = (object) array('fileId' => 5);
	$json = pg_file_versions_doc_json($doc, 2);
	pg_assert_true($json !== '', 'version kept');
	pg_assert_false(stripos($json, 'onload') !== false, 'version: no onload');

}

// A sheet in svgDefs keeps only rules scoped to the root's id, or naming
// the sanitizer's prefixed names; ids are not renamed.
function test_image_editor_canvas_svg_defs_sheet()
{
	$defs = '<defs><style>path{display:none} body .btn{color:red} #art rect{fill:red} #art{stroke:blue} #art > g .a{fill:green}'
		. ' .pgsvg-0123456789-cls-1{fill:blue} #i1-pgsvg-0123456789-star{stroke:red} .pgsvg-0123456789-cls-1 path{fill:red}'
		. ' #art a[href]{fill:red} #art:hover{fill:red} @import url(x.css); @media all{#art rect{fill:red}} #art rect{fill:url(https://evil.example/x)}</style>'
		. '<linearGradient id="g1"><stop offset="0" stop-color="#000"/></linearGradient></defs>';
	$out = pg_image_editor_doc_svg_clean(image_editor_canvas_svg_doc(array(), $defs, 'art'));
	$sheet = $out->svgDefs;

	pg_assert_contains('#art rect{fill: red}', $sheet, 'scoped rule kept');
	pg_assert_contains('#art{stroke: blue}', $sheet, 'root rule kept');
	pg_assert_contains('#art &gt; g .a{fill: green}', $sheet, 'child combinator kept');
	pg_assert_contains('.pgsvg-0123456789-cls-1{fill: blue}', $sheet, 'prefixed class kept unscoped');
	pg_assert_contains('#i1-pgsvg-0123456789-star{stroke: red}', $sheet, 'renamed prefixed id kept');
	pg_assert_false(strpos($sheet, 'display') !== false, 'unscoped name rule dropped');
	pg_assert_false(strpos($sheet, 'btn') !== false, 'unscoped class rule dropped');
	pg_assert_false(strpos($sheet, '.pgsvg-0123456789-cls-1 path') !== false, 'half prefixed rule dropped');
	pg_assert_false(strpos($sheet, 'href') !== false, 'attribute selector dropped');
	pg_assert_false(strpos($sheet, 'hover') !== false, 'pseudo-class dropped');
	pg_assert_false(stripos($sheet, '@') !== false, 'at-rules dropped');
	pg_assert_false(strpos($sheet, 'evil') !== false, 'outside url dropped');
	pg_assert_contains('<linearGradient id="g1">', $sheet, 'gradient id not renamed');

	// Without a root id only the prefixed rules stay.
	$out = pg_image_editor_doc_svg_clean(image_editor_canvas_svg_doc(array(), $defs));
	pg_assert_false(strpos($out->svgDefs, '#art') !== false, 'no scope without a root id');
	pg_assert_contains('.pgsvg-0123456789-cls-1{fill: blue}', $out->svgDefs, 'prefixed rule kept without a root id');

	// Hostile definitions.
	$out = pg_image_editor_doc_svg_clean(image_editor_canvas_svg_doc(array(), '<defs><filter id="f" onload="alert(1)"/></defs><script>alert(2)</script>', 'art'));
	pg_assert_false(strpos($out->svgDefs, 'alert') !== false, 'defs handlers and scripts gone');
	pg_assert_same('', pg_image_editor_doc_svg_clean(image_editor_canvas_svg_doc(array(), array('x'), 'art'))->svgDefs, 'defs not a string');
}

// An imported layer's own sheet may be scoped to its own group's id.
function test_image_editor_canvas_svg_layer_sheet()
{
	$markup = '<g id="i1-svg"><g transform="matrix(1 0 0 1 0 0)"><style>#i1-svg path{fill:red} path{display:none} #other path{fill:red}</style><path d="M0 0L1 1"/></g></g>';
	$out = pg_image_editor_doc_svg_clean(image_editor_canvas_svg_doc(array(image_editor_canvas_svg_layer($markup)), null, 'art'));
	$clean = $out->layers[0]->markup;

	pg_assert_contains('#i1-svg path{fill: red}', $clean, 'own scope kept');
	pg_assert_false(strpos($clean, 'display') !== false, 'unscoped dropped');
	pg_assert_false(strpos($clean, '#other') !== false, 'other scope dropped');
	pg_assert_contains('<g id="i1-svg">', $clean, 'group id kept');
}

// svgRootId keeps a plain id only.
function test_image_editor_canvas_svg_root_id()
{
	pg_assert_same('art-1_x', pg_image_editor_svg_root_id('art-1_x'), 'plain id');

	foreach (array('x" onload="a', '1abc', '', 'a b', str_repeat('a', 65), array('a'), null, 12) as $bad) {
		pg_assert_same('', pg_image_editor_svg_root_id($bad), 'refused: ' . json_encode($bad));
	}

	$out = pg_image_editor_doc_svg_clean(image_editor_canvas_svg_doc(array(), null, 'x" onload="a'));
	pg_assert_same('', $out->svgRootId, 'bad root id cleared');
}

// A clean document, scenes included, comes through unchanged; cleaning
// twice gives the same document.
function test_image_editor_canvas_svg_clean_unchanged()
{
	$layers = array(
		image_editor_canvas_svg_layer('<g id="i1-svg"><style>#i1-svg path{fill: red}</style><path d="M0 0L1 1" fill="url(#g1)"/></g>'),
		array('id' => 'l2', 'type' => 'text', 'text' => '<b onclick="x">not svg</b>'));
	$doc = image_editor_canvas_svg_doc($layers, '<defs><style>#art rect{fill: red}</style><linearGradient id="g1"><stop offset="0" stop-color="#000"/></linearGradient></defs>', 'art');
	$doc->scenes = json_decode(json_encode(array(array('id' => 's1', 'name' => ''), array('id' => 's2', 'name' => '', 'layers' => $layers))));
	$doc->scene = 's1';

	$out = pg_image_editor_doc_svg_clean($doc);
	pg_assert_same(json_encode($doc), json_encode($out), 'clean document unchanged');
	pg_assert_same(json_encode($out), json_encode(pg_image_editor_doc_svg_clean($out)), 'idempotent');

	$doc->scenes[1]->layers[0]->markup = '<rect width="1" height="1" onmouseover="x"/>';
	$out = pg_image_editor_doc_svg_clean($doc);
	pg_assert_same('<rect width="1" height="1"/>', $out->scenes[1]->layers[0]->markup, 'closed scene cleaned');

	pg_assert_same('x', pg_image_editor_doc_svg_clean('x'), 'not a document');
	$photo = json_decode('{"source":{"fileId":5},"layers":[]}');
	pg_assert_same(json_encode($photo), json_encode(pg_image_editor_doc_svg_clean($photo)), 'no svg members added');
}
