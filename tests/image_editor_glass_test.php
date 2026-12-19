<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's glass (the GLASS section of
 * assets/js/pg_image_editor_model.js, run under Node): glassNorm() and
 * glassOf(), the blur's length, the tint, the cut shape, boxBlur() and the
 * three-pass blur a canvas without filter uses, and a glass layer over a
 * photo asking for the premixed save (premixNeeded()).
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
function image_editor_glass_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieglass');

	if ($file === false) {
		return null;
	}

	$head = 'global.window = global;' . "\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var px = function (list) { return Array.prototype.slice.call(list); };' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A glass value is cut to its ranges; a missing blur or tint takes the
// default's, a missing edge is off; only a rect or an ellipse filled with
// glass is glass.
function test_image_editor_glass_norm()
{
	$r = image_editor_glass_node('console.log(JSON.stringify({' . "\n"
		. '  bare: M.glassNorm({}),' . "\n"
		. '  cut: M.glassNorm({ blur: 99, tint: { color: "#ABC", amount: 80 }, edge: true }),' . "\n"
		. '  low: M.glassNorm({ blur: -4, tint: { color: "red", amount: -1 }, edge: "yes" }),' . "\n"
		. '  text: M.glassNorm({ blur: "7.6", tint: { amount: "33" } }),' . "\n"
		. '  none: M.glassNorm(null),' . "\n"
		. '  rect: M.glassOf({ type: "rect", fill: "glass" }),' . "\n"
		. '  ellipse: M.glassOf({ type: "ellipse", fill: "glass", glass: { blur: 3, edge: false } }),' . "\n"
		. '  star: M.glassOf({ type: "star", fill: "glass" }),' . "\n"
		. '  solid: M.glassOf({ type: "rect", fill: "solid", glass: { blur: 3 } })' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array('blur' => 12, 'tint' => array('color' => '#ffffff', 'amount' => 20), 'edge' => false), $r['bare'], 'a bare value takes the defaults, the edge off');
	pg_assert_same(array('blur' => 40, 'tint' => array('color' => '#aabbcc', 'amount' => 60), 'edge' => true), $r['cut'], 'blur and tint are cut to 40 and 60 %');
	pg_assert_same(array('blur' => 0, 'tint' => array('color' => '#ffffff', 'amount' => 0), 'edge' => false), $r['low'], 'below the range is 0; a bad colour is white; only true lights the edge');
	pg_assert_same(array('blur' => 8, 'tint' => array('color' => '#ffffff', 'amount' => 33), 'edge' => false), $r['text'], 'numbers given as text are read and rounded');
	pg_assert_same(null, $r['none'], 'nothing is no glass');
	pg_assert_same(array('blur' => 12, 'tint' => array('color' => '#ffffff', 'amount' => 20), 'edge' => true), $r['rect'], 'a glass fill without a value draws the default');
	pg_assert_same(3, $r['ellipse']['blur'], 'an ellipse keeps its own value');
	pg_assert_same(null, $r['star'], 'a star is never glass');
	pg_assert_same(null, $r['solid'], 'a value under another fill draws nothing');
}

// The blur in board units, the tint as a fill, the edge's width, the cut
// shape, and the premixed save over a photo.
function test_image_editor_glass_lengths_and_cut()
{
	$r = image_editor_glass_node('var l = { id: "a", type: "rect", x: 10, y: 20, w: 300, h: 100, rot: 30, mirror: true, radius: 12, fill: "glass", glass: { blur: 20 }, color: "#ff0000", stroke: 6, dash: "dashed", shadow: { color: "#000000", blur: 4 }, opacity: 0.5, erase: [] };' . "\n"
		. 'var cut = M.glassCut(l);' . "\n"
		. 'var photo = { source: { width: 800, height: 600 }, layers: [l] };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. '  blur: M.glassBlurPx(M.glassOf(l), { x: 0, y: 0, w: 1920, h: 1080 }),' . "\n"
		. '  blurNone: M.glassBlurPx(null, { w: 100, h: 100 }),' . "\n"
		. '  tint: M.glassTint(M.glassNorm({ tint: { color: "#336699", amount: 25 } })),' . "\n"
		. '  clear: M.glassTint(M.glassNorm({ tint: { amount: 0 } })),' . "\n"
		. '  edge: M.glassEdgeWidth(l), edgeSmall: M.glassEdgeWidth({ w: 20, h: 30 }),' . "\n"
		. '  cut: cut, kept: l.fill === "glass" && l.stroke === 6,' . "\n"
		. '  photo: M.premixNeeded(photo),' . "\n"
		. '  hidden: M.premixNeeded({ source: {}, layers: [Object.assign({}, l, { hidden: true })] }),' . "\n"
		. '  blank: M.premixNeeded({ artboard: { width: 10, height: 10 }, layers: [l] }),' . "\n"
		. '  any: M.glassAny(photo), anyNot: M.glassAny({ layers: [{ type: "rect", fill: "solid" }] }),' . "\n"
		. '  hit: M.hitShape({ type: "rect", x: 0, y: 0, w: 100, h: 100, fill: "glass", stroke: 2 }, [50, 50], 1)' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(21.6, $r['blur'], 'a blur of 20 is 20 thousandths of the board\'s shorter side');
	pg_assert_same(0, $r['blurNone'], 'no glass blurs nothing');
	pg_assert_same('rgba(51, 102, 153, 0.25)', $r['tint'], 'the tint is its colour at its amount');
	pg_assert_same('none', $r['clear'], 'a tint of 0 % fills nothing');
	pg_assert_same(1.2, $r['edge'], 'the edge is 1.2 % of the shorter side');
	pg_assert_same(1, $r['edgeSmall'], 'the edge is at least 1');
	pg_assert_same(array('id' => 'a', 'type' => 'rect', 'x' => 10, 'y' => 20, 'w' => 300, 'h' => 100, 'rot' => 30, 'mirror' => true, 'radius' => 12, 'fill' => 'solid', 'color' => '#ffffff', 'stroke' => 0, 'opacity' => 1, 'erase' => array()), $r['cut'], 'the cut is the shape alone, opaque white, its box, turn, corners and eraser kept');
	pg_assert_true($r['kept'], 'the layer itself is not changed');
	pg_assert_true($r['photo'], 'a glass layer over a photo saves through the premix');
	pg_assert_true(!$r['hidden'], 'a hidden glass layer does not');
	pg_assert_true(!$r['blank'], 'a blank canvas never premixes');
	pg_assert_true($r['any'] && !$r['anyNot'], 'glassAny() finds a glass layer only');
	pg_assert_true($r['hit'], 'a press inside a glass shape hits it');
}

// One box blur: the mean of 2r + 1 values across and down, a pixel off the
// picture counting as clear; radius 0 leaves the pixels.
function test_image_editor_glass_box_blur()
{
	$r = image_editor_glass_node('var one = function (w, h, at, v) { var a = new Uint8ClampedArray(w * h * 4); a[at * 4] = v; a[at * 4 + 3] = v; return a; };' . "\n"
		. 'var row = new Uint8ClampedArray(5 * 3 * 4); [2, 7, 12].forEach(function (i) { row[i * 4] = row[i * 4 + 3] = 255; }); M.boxBlur(row, 5, 3, 1);' . "\n"
		. 'var sq = one(3, 3, 4, 90); M.boxBlur(sq, 3, 3, 1);' . "\n"
		. 'var flat = new Uint8ClampedArray(4 * 4 * 4).fill(200); M.boxBlur(flat, 4, 4, 1);' . "\n"
		. 'var same = one(3, 1, 1, 255); M.boxBlur(same, 3, 1, 0);' . "\n"
		. 'var sum = function (a) { var s = 0, i; for (i = 3; i < a.length; i += 4) { s += a[i]; } return s; };' . "\n"
		. 'var wide = one(41, 7, 3 * 41 + 20, 255), before = sum(wide); M.boxBlur(wide, 41, 7, 3);' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. '  row: [5, 6, 7, 8, 9].map(function (i) { return row[i * 4]; }), top: row[7 * 4 - 20],' . "\n"
		. '  sq: [0, 1, 2, 3, 4, 5, 6, 7, 8].map(function (i) { return sq[i * 4]; }),' . "\n"
		. '  middle: flat[(1 * 4 + 1) * 4], corner: flat[0],' . "\n"
		. '  same: px(same), kept: Math.abs(sum(wide) - before) <= before * 0.05,' . "\n"
		. '  r: [0, 1, 2, 5, 10, 21.6].map(M.boxBlurRadius)' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array(0, 85, 85, 85, 0), $r['row'], 'a lit column spreads to its neighbours as a third');
	pg_assert_same(57, $r['top'], 'down, the row off the picture counts as clear (170 / 3)');
	pg_assert_same(array(10, 10, 10, 10, 10, 10, 10, 10, 10), $r['sq'], 'across and down: a ninth of the middle in every pixel of a 3 x 3');
	pg_assert_same(200, $r['middle'], 'a flat colour stays inside');
	pg_assert_same(89, $r['corner'], 'at the edge the clear pixels outside count (200 x 4 / 9)');
	pg_assert_same(array(0, 0, 0, 0, 255, 0, 0, 255, 0, 0, 0, 0), $r['same'], 'radius 0 leaves the pixels');
	pg_assert_true($r['kept'], 'a blur away from the edge keeps the light it spreads, within rounding');
	pg_assert_same(array(0, 1, 2, 5, 10, 21), $r['r'], 'three box blurs of this radius come close to the Gaussian');
}

// The three-pass blur over unpremultiplied pixels: a flat colour keeps its
// colour while its alpha fades at a clear edge; a hard edge becomes a
// ramp; sigma 0 changes nothing.
function test_image_editor_glass_blur_pixels()
{
	$r = image_editor_glass_node('var w = 40, h = 21, a = new Uint8ClampedArray(w * h * 4), i, y;' . "\n"
		. 'var at = function (x) { return (10 * w + x) * 4; };' . "\n"
		. 'for (y = 0; y < h; y++) { for (i = 0; i < w; i++) { a[(y * w + i) * 4 + ((i < 20) ? 0 : 2)] = 255; a[(y * w + i) * 4 + 3] = 255; } }' . "\n"
		. 'var b = new Uint8ClampedArray(a); M.glassBlurPixels(b, w, h, 2);' . "\n"
		. 'var c = new Uint8ClampedArray(w * h * 4); for (y = 0; y < h; y++) { for (i = 10; i < 30; i++) { c[(y * w + i) * 4 + 1] = 200; c[(y * w + i) * 4 + 3] = 255; } } M.glassBlurPixels(c, w, h, 2);' . "\n"
		. 'var d = new Uint8ClampedArray(a); M.glassBlurPixels(d, w, h, 0);' . "\n"
		. 'var ramp = true; for (i = 13; i < 27; i++) { if (b[at(i + 1)] > b[at(i)]) { ramp = false; } }' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. '  ends: [b[at(12)], b[at(12) + 2], b[at(27)], b[at(27) + 2]], mid: [b[at(19)], b[at(20)]], ramp: ramp,' . "\n"
		. '  green: [c[at(20) + 1], c[at(11) + 1], c[at(8) + 1]], alpha: [c[at(20) + 3], c[at(10) + 3] < 255, c[at(8) + 3] > 0, c[at(0) + 3]],' . "\n"
		. '  same: px(d).join() === px(a).join()' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true(($r['ends'][0] >= 180) && ($r['ends'][1] <= 75) && ($r['ends'][3] >= 180) && ($r['ends'][2] <= 75), 'far from the seam each side keeps most of its colour: ' . implode(',', $r['ends']));
	pg_assert_true(($r['mid'][0] > 64) && ($r['mid'][0] < 192) && ($r['mid'][1] > 64) && ($r['mid'][1] < 192), 'at the seam the two mix: ' . implode(',', $r['mid']));
	pg_assert_true($r['ramp'], 'red falls step by step across the seam');
	pg_assert_true(max(array_map(function ($v) { return abs($v - 200); }, $r['green'])) <= 1, 'a flat colour keeps its colour where its alpha fades (premultiplied), within a level: ' . implode(',', $r['green']));
	pg_assert_same(array(255, true, true, 0), $r['alpha'], 'its alpha fades at the clear edge and spreads into it');
	pg_assert_true($r['same'], 'sigma 0 changes nothing');
}
