<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's Soft edge and Inner light (the LIGHT
 * section of assets/js/pg_image_editor_model.js, run under Node): the
 * values as drawn, their lengths as shares of the layer, the tile a value
 * shows, how far they reach, and what glass, a clipping mask, a copied
 * style, a text made a shape and a slide do with them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M; answers its JSON, null without Node.
function image_editor_light_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgielight');

	if ($file === false) {
		return null;
	}

	$head = 'global.window = global;' . "\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var same = function (a, b) { return JSON.stringify(a) === JSON.stringify(b); };' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Asserts that every named check of a Node run is true.
function image_editor_light_checks($script)
{
	$r = image_editor_light_node('console.log(JSON.stringify({' . "\n" . $script . "\n" . '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');

	foreach ($r as $name => $value) {
		pg_assert_true($value === true, $name);
	}
}

// softOf() and innerNorm(): cut to their ranges, none where nothing is
// drawn; a missing part of an inner light is the ready one's.
function test_image_editor_light_values()
{
	image_editor_light_checks(<<<'JS'
 'no field is 0': M.softOf({}) === 0,
 'over 100 is 100': M.softOf({ soft: 140 }) === 100,
 'a whole number': M.softOf({ soft: 12.4 }) === 12,
 'no number is 0': M.softOf({ soft: 'x' }) === 0,
 'an empty light is the ready one': same(M.innerNorm({}), M.INNER_READY.light),
 'a full light stays': same(M.innerNorm({ light: 10, shade: 0, size: 5, angle: 90 }), { light: 10, shade: 0, size: 5, angle: 90 }),
 'cut to range': same(M.innerNorm({ light: 200, shade: -4, size: 0, angle: 450 }), { light: 100, shade: 0, size: 1, angle: 90 }),
 'an angle under 0 turns round': M.innerNorm({ angle: -45 }).angle === 315,
 'no strength is none': M.innerNorm({ light: 0, shade: 0 }) === null,
 'null is none': M.innerNorm(null) === null,
 'the depth of a star is no light': M.innerNorm(0.48) === null,
 'a list is none': M.innerNorm([]) === null
JS
	);
}

// The tile of an inner light: a changed ready one keeps its tile.
function test_image_editor_light_kinds()
{
	image_editor_light_checks(<<<'JS'
 none: M.innerKind(null) === 'none',
 light: M.innerKind(M.INNER_READY.light) === 'light',
 strong: M.innerKind(M.INNER_READY.strong) === 'strong',
 'a wider light one': M.innerKind(Object.assign({}, M.INNER_READY.light, { size: 90, angle: 10 })) === 'light',
 'a narrower strong one': M.innerKind(Object.assign({}, M.INNER_READY.strong, { size: 5 })) === 'strong'
JS
	);
}

// The lengths are shares of the layer: its shorter side, a text's size, a
// level line's thickness. The light side is the one the angle names.
function test_image_editor_light_lengths()
{
	image_editor_light_checks(<<<'JS'
 'the shorter side': M.lightUnit({ type: 'rect', w: 400, h: 100 }) === 100,
 'the size of a text': M.lightUnit({ type: 'text', size: 40, w: 300, h: 50 }) === 40,
 'the thickness of a level line': M.lightUnit({ type: 'pen', w: 300, h: 0, stroke: 6 }) === 6,
 'a blur of 30 % at 100': M.softPx({ type: 'rect', w: 400, h: 100, soft: 100 }) === 30,
 'half at 50': M.softPx({ type: 'rect', w: 400, h: 100, soft: 50 }) === 15,
 'half as wide on a picture': M.softPx({ type: 'image', w: 400, h: 100, soft: 100 }) === 15,
 'grows with the layer': M.softPx({ type: 'rect', w: 800, h: 200, soft: 50 }) === 30,
 'a picture keeps its inside': M.softInside('image') && M.softInside('frame') && !M.softInside('rect') && !M.softInside('text'),
 'no light': M.innerPx({ type: 'rect', w: 10, h: 10 }) === null,
 'toward the right at 0': (function (p) { return (p.dx > 0) && (p.dy === 0); }(M.innerPx({ type: 'rect', w: 100, h: 100, innerLight: { angle: 0 } }))),
 'toward the bottom at 90': (function (p) { return (p.dx === 0) && (p.dy > 0); }(M.innerPx({ type: 'rect', w: 100, h: 100, innerLight: { angle: 90 } }))),
 'above left at first': (function (p) { return (p.dx < 0) && (p.dy < 0); }(M.innerPx({ type: 'rect', w: 100, h: 100, innerLight: {} }))),
 'a wider light reaches further': M.innerPx({ type: 'rect', w: 100, h: 100, innerLight: { size: 80 } }).sd > M.innerPx({ type: 'rect', w: 100, h: 100, innerLight: { size: 20 } }).sd
JS
	);
}

// How far a layer's looks need room, and whether a layer has one.
function test_image_editor_light_reach()
{
	image_editor_light_checks(<<<'JS'
 'none without': M.lightReach({ type: 'rect', w: 100, h: 100 }) === 0,
 'three deviations of the blur': M.lightReach({ type: 'rect', w: 100, h: 100, soft: 100 }) >= 90,
 'the shift and the blur of a light': (function (l, p) { return M.lightReach(l) >= Math.hypot(p.dx, p.dy) + 3 * p.sd - 0.01; }({ type: 'rect', w: 100, h: 100, innerLight: {} }, M.innerPx({ type: 'rect', w: 100, h: 100, innerLight: {} }))),
 'a plain layer has none': !M.lightOn({ type: 'rect', w: 10, h: 10, soft: 0 }),
 'a soft one has': M.lightOn({ type: 'text', size: 10, soft: 5 }),
 'a table takes none': !M.lightOn({ type: 'data', w: 10, h: 10, soft: 50 }),
 'a video takes none': !M.lightOn({ type: 'video', w: 10, h: 10, innerLight: {} })
JS
	);
}

// Glass's cut keeps the soft edge, so what shows through fades with the
// shape; a clipping mask is its bare shape on the stage and in a save.
function test_image_editor_light_cuts()
{
	image_editor_light_checks(<<<'JS'
 'glass keeps the soft edge': M.glassCut({ type: 'rect', w: 9, h: 9, soft: 20, innerLight: {} }).soft === 20,
 'glass leaves the light out': M.glassCut({ type: 'rect', w: 9, h: 9, soft: 20, innerLight: {} }).innerLight === undefined,
 'a mask has neither': (function (c) { return (c.soft === undefined) && (c.innerLight === undefined); }(M.clipSolid({ type: 'rect', w: 9, h: 9, soft: 20, innerLight: {} })))
JS
	);
}

// Copy style carries both; a style without them takes them away. A layer
// of an older document gains no field.
function test_image_editor_light_style()
{
	image_editor_light_checks(<<<'JS'
 'onto a shape': (function (l) { return (l.soft === 30) && same(l.innerLight, M.INNER_READY.strong); }(M.styleOnto({ type: 'ellipse', w: 9, h: 9, fill: 'solid' }, M.styleOf({ type: 'rect', w: 9, h: 9, fill: 'solid', soft: 30, innerLight: M.INNER_READY.strong })))),
 'from a text to a shape': M.styleOnto({ type: 'rect', w: 9, h: 9, fill: 'solid' }, M.styleOf({ type: 'text', size: 9, soft: 30 })).soft === 30,
 'taken away': (function (l) { return !('soft' in l) && !('innerLight' in l); }(M.styleOnto({ type: 'rect', w: 9, h: 9, fill: 'solid', soft: 4, innerLight: {} }, M.styleOf({ type: 'rect', w: 9, h: 9, fill: 'solid' })))),
 'the depth of a star stays': M.styleOnto({ type: 'star', w: 9, h: 9, fill: 'solid', inner: 0.4 }, M.styleOf({ type: 'rect', w: 9, h: 9, fill: 'solid', innerLight: {} })).inner === 0.4
JS
	);
}

// A text made a shape looks the same: the shares of its size become
// shares of the shape's shorter side, no more than 100.
function test_image_editor_light_outline()
{
	image_editor_light_checks(<<<'JS'
 'the same length': (function (o) { return Math.abs(M.softPx(o) - M.softPx({ type: 'text', size: 40, soft: 50 })) < 0.5; }(M.lightOnto({ type: 'path', w: 300, h: 80 }, { type: 'text', size: 40, soft: 50 }))),
 'the same light': (function (o) { return Math.abs(M.innerPx(o).sd - M.innerPx({ type: 'text', size: 40, innerLight: {} }).sd) < 0.5; }(M.lightOnto({ type: 'path', w: 300, h: 80 }, { type: 'text', size: 40, innerLight: {} }))),
 'no more than 100': M.lightOnto({ type: 'path', w: 300, h: 10 }, { type: 'text', size: 40, soft: 90 }).soft === 100,
 'nothing from a plain text': same(M.lightOnto({ type: 'path', w: 3, h: 1 }, { type: 'text', size: 4 }), { type: 'path', w: 3, h: 1 })
JS
	);
}

// The part's file is in the bundle after every layer type it wraps, and
// each label it asks for is there.
function test_image_editor_light_bundled()
{
	$list = array_values(array_filter(array_map('trim', file(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/pg_image_editor.txt'))));
	$at = array_search('assets/js/pg_image_editor_light.js', $list, true);
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_light.js');

	foreach (array('draw', 'vector', 'text', 'layers', 'sticker', 'glyph', 'svg', 'frames', 'layeradjust', 'shadow') as $part) {
		pg_assert_true(array_search('assets/js/pg_image_editor_' . $part . '.js', $list, true) < $at, $part);
	}

	preg_match_all("/\\bt\\('(\\w+)'\\)/", $source, $keys);
	$labels = pg_image_editor_strings();

	foreach (array_unique($keys[1]) as $key) {
		pg_assert_true(!empty($labels[$key]), $key);
	}
}
