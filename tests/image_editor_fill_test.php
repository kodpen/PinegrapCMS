<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's gradient fill (the FILL section of
 * assets/js/pg_image_editor_model.js, run under Node): the stops kept in
 * range and order, the gradient's line in a shape's box as CSS draws it,
 * its CSS text, the gradient bar's sums, and a drawn layer's fill.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_fill_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiefill');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var r3 = function (v) { return Math.round(v * 1000) / 1000; };' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Stops are sorted, cut to 0-1 and to five; a bad colour is left out;
// fewer than two leave no gradient.
function test_image_editor_fill_stops()
{
	$r = image_editor_fill_node(
		'console.log(JSON.stringify({'
		. ' sorted: M.gradStops([{ at: 1, color: "#00FF00" }, { at: -0.5, color: "#ff0000" }, { at: 0.5, color: "red" }, { at: 0.25, color: "#0000ff" }]),'
		. ' many: M.gradStops([0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6].map(function (a) { return { at: a, color: "#000000" }; })).length,'
		. ' one: M.gradStops([{ at: 0, color: "#000000" }]), none: M.gradStops("x"),'
		. ' norm: M.gradNorm({ kind: "conic", angle: -90, stops: [{ at: 0, color: "#000000" }, { at: 1, color: "#ffffff" }] }),'
		. ' bad: M.gradNorm({ stops: [] })'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_same(array(array('at' => 0, 'color' => '#ff0000'), array('at' => 0.25, 'color' => '#0000ff'), array('at' => 1, 'color' => '#00ff00')), $r['sorted'], 'sorted, cut, bad colour left out');
	pg_assert_same(5, $r['many'], 'five at most');
	pg_assert_same(null, $r['one'], 'one stop is no gradient');
	pg_assert_same(null, $r['none'], 'no list');
	pg_assert_same(array('kind' => 'linear', 'angle' => 270, 'stops' => array(array('at' => 0, 'color' => '#000000'), array('at' => 1, 'color' => '#ffffff'))), $r['norm'], 'an unknown kind is linear, the angle turned into 0-359');
	pg_assert_same(null, $r['bad'], 'no stops, no gradient');
}

// The line of a linear gradient as CSS draws it: through the box's centre,
// its ends where the far corners fall; a radial one from the centre to the
// farthest corner.
function test_image_editor_fill_line()
{
	$r = image_editor_fill_node(
		'var s = [{ at: 0, color: "#000000" }, { at: 1, color: "#ffffff" }];'
		. 'var f = function (g) { return Object.keys(g).reduce(function (o, k) { o[k] = (typeof g[k] === "number") ? r3(g[k]) : g[k]; return o; }, {}); };'
		. 'console.log(JSON.stringify({'
		. ' down: f(M.gradLine({ w: 200, h: 100 }, { kind: "linear", angle: 180, stops: s })),'
		. ' right: f(M.gradLine({ w: 200, h: 100 }, { kind: "linear", angle: 90, stops: s })),'
		. ' diag: f(M.gradLine({ w: 100, h: 100 }, { kind: "linear", angle: 45, stops: s })),'
		. ' wide: f(M.gradLine({ w: 200, h: 100 }, { kind: "linear", angle: 135, stops: s })),'
		. ' radial: f(M.gradLine({ w: 60, h: 80 }, { kind: "radial", stops: s }))'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_same(array('kind' => 'linear', 'x0' => 100, 'y0' => 0, 'x1' => 100, 'y1' => 100), $r['down'], '180 degrees runs top to bottom');
	pg_assert_same(array('kind' => 'linear', 'x0' => 0, 'y0' => 50, 'x1' => 200, 'y1' => 50), $r['right'], '90 degrees runs left to right');
	pg_assert_same(array('kind' => 'linear', 'x0' => 0, 'y0' => 100, 'x1' => 100, 'y1' => 0), $r['diag'], '45 degrees from corner to corner of a square');
	// 135 degrees over 200 x 100: length 200 sin + 100 cos = 212.132.
	pg_assert_same(array('kind' => 'linear', 'x0' => 25, 'y0' => -25, 'x1' => 175, 'y1' => 125), $r['wide'], 'the corners fall on the line\'s ends');
	pg_assert_same(array('kind' => 'radial', 'cx' => 30, 'cy' => 40, 'r' => 50), $r['radial'], 'radial to the farthest corner');
}

// The CSS text, the bar's flat one, and the bar's sums: a stop's place
// from a pointer, the colour found there, a stop added, the stops reversed.
function test_image_editor_fill_css_and_bar()
{
	$r = image_editor_fill_node(
		'var g = { kind: "linear", angle: 135, stops: [{ at: 0, color: "#7c3aed" }, { at: 0.55, color: "#ec4899" }, { at: 1, color: "#f59e0b" }] };'
		. 'console.log(JSON.stringify({'
		. ' css: M.gradCss(g), flat: M.gradCss(Object.assign({}, g, { kind: "radial" }), true), radial: M.gradCss({ kind: "radial", stops: g.stops }),'
		. ' at: [M.gradBarAt(14, 228), M.gradBarAt(0, 228), M.gradBarAt(114, 228), M.gradBarAt(300, 228)],'
		. ' mid: M.gradColorAt([{ at: 0, color: "#000000" }, { at: 1, color: "#ffffff" }], 0.5), end: M.gradColorAt(g.stops, 1),'
		. ' add: M.gradAdd(g.stops, 0.25), full: M.gradAdd([0, 0.2, 0.4, 0.6, 1].map(function (a) { return { at: a, color: "#000000" }; }), 0.5),'
		. ' rev: M.gradReverse(g)'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_same('linear-gradient(135deg, #7c3aed 0%, #ec4899 55%, #f59e0b 100%)', $r['css'], 'CSS text');
	pg_assert_same('linear-gradient(90deg, #7c3aed 0%, #ec4899 55%, #f59e0b 100%)', $r['flat'], 'the bar paints left to right whatever the kind');
	pg_assert_same('radial-gradient(circle farthest-corner, #7c3aed 0%, #ec4899 55%, #f59e0b 100%)', $r['radial'], 'radial CSS');
	pg_assert_same(array(0, 0, 0.5, 1), $r['at'], 'stops lie 14 px in from each end');
	pg_assert_same('#808080', $r['mid'], 'the colour half way');
	pg_assert_same('#f59e0b', $r['end'], 'the last stop at the end');
	pg_assert_same(1, $r['add']['index'], 'the added stop is the second');
	pg_assert_same(array('at' => 0.25, 'color' => '#af40c7'), $r['add']['stops'][1], 'added in the colour found there');
	pg_assert_same(null, $r['full'], 'five stops take no sixth');
	pg_assert_same(array(array('at' => 0, 'color' => '#f59e0b'), array('at' => 0.45, 'color' => '#ec4899'), array('at' => 1, 'color' => '#7c3aed')), $r['rev']['stops'], 'reversed');
	pg_assert_same(135, $r['rev']['angle'], 'the angle stays');
}

// A drawn layer's gradient only on a closed shape with a fill of
// 'gradient' and stops to draw; its absence is today's fill.
function test_image_editor_fill_layer()
{
	$r = image_editor_fill_node(
		'var g = { kind: "radial", stops: [{ at: 0, color: "#000000" }, { at: 1, color: "#ffffff" }] };'
		. 'var box = { x: 0, y: 0, w: 10, h: 10, color: "#ff0000" };'
		. 'console.log(JSON.stringify({'
		. ' rect: M.gradFill(Object.assign({ type: "rect", fill: "gradient", grad: g }, box)),'
		. ' line: M.gradFill(Object.assign({ type: "line", fill: "gradient", grad: g }, box)),'
		. ' solid: M.gradFill(Object.assign({ type: "rect", fill: "solid", grad: g }, box)),'
		. ' empty: M.gradFill(Object.assign({ type: "rect", fill: "gradient" }, box)),'
		. ' color: M.fillFor(Object.assign({ type: "rect", fill: "gradient", grad: g }, box)),'
		. ' hit: M.hitShape(Object.assign({ type: "rect", fill: "gradient", grad: g, stroke: 1 }, box), [5, 5], 0)'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_same('radial', $r['rect']['kind'], 'a box takes a gradient');
	pg_assert_same(null, $r['line'], 'a line has no fill');
	pg_assert_same(null, $r['solid'], 'a solid fill keeps its colour');
	pg_assert_same(null, $r['empty'], 'no stops, no fill');
	pg_assert_same('none', $r['color'], 'no flat colour under a gradient');
	pg_assert_true($r['hit'], 'a press inside a gradient shape hits it');
}
