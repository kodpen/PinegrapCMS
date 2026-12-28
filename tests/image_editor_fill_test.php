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

// Ready gradients: six from the site's colours (none without them, fewer
// colours mixed out to three), six fixed; a chosen one is found again.
function test_image_editor_fill_ready()
{
	$r = image_editor_fill_node(
		'var one = M.gradFromSite(["#3e5c76"]), three = M.gradFromSite(["#3E5C76", "#0f766e", "#e53935", "#000000"]);'
		. 'console.log(JSON.stringify({'
		. ' none: M.gradFromSite([]), bad: M.gradFromSite(["red", 7]), one: one, three: three,'
		. ' fixed: M.GRAD_READY.length, fixedOk: M.GRAD_READY.every(function (g) { return !!M.gradNorm(g); }),'
		. ' same: M.gradSame(M.GRAD_READY[0], JSON.parse(JSON.stringify(M.GRAD_READY[0]))), other: M.gradSame(M.GRAD_READY[0], M.GRAD_READY[1])'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_same(array(), $r['none'], 'no site colours, no row');
	pg_assert_same(array(), $r['bad'], 'no usable colour, no row');
	pg_assert_same(6, count($r['one']), 'one colour makes six');
	pg_assert_same(6, count($r['three']), 'four colours make six');
	pg_assert_same(array('kind' => 'linear', 'angle' => 135, 'stops' => array(array('at' => 0, 'color' => '#3e5c76'), array('at' => 1, 'color' => '#0f766e'))), $r['three'][0], 'the first runs from the first colour to the second');
	pg_assert_same(array('at' => 0, 'color' => '#3e5c76'), $r['one'][0]['stops'][0], 'one colour starts its own gradient');
	pg_assert_same('#95a5b4', $r['one'][0]['stops'][1]['color'], 'a missing second colour is the first made lighter');
	pg_assert_same('radial', $r['three'][2]['kind'], 'the third is radial');
	pg_assert_same(6, $r['fixed'], 'six fixed');
	pg_assert_true($r['fixedOk'], 'each fixed one draws');
	pg_assert_true($r['same'], 'a gradient equal to a ready one is it');
	pg_assert_same(false, $r['other'], 'two ready ones differ');
}

// Blobs: kept as seed, three to five colours and softness; the circles
// come from the seed alone, so the stage, a save and a frame agree.
function test_image_editor_fill_blobs()
{
	$r = image_editor_fill_node(
		'var g = { kind: "blobs", seed: 42, colors: ["#7C3AED", "#ec4899", "#f59e0b", "#22d3ee"], soft: 70 };'
		. 'var a = M.gradBlobs({ w: 1080, h: 1350 }, g), b = M.gradBlobs({ w: 1080, h: 1350 }, JSON.parse(JSON.stringify(g)));'
		. 'var c = M.gradBlobs({ w: 1080, h: 1350 }, Object.assign({}, g, { seed: 43 }));'
		. 'var inside = a.circles.every(function (o) { return o.x >= 0 && o.x <= 1080 && o.y >= 0 && o.y <= 1350 && o.r > 0; });'
		. 'console.log(JSON.stringify({'
		. ' same: JSON.stringify(a) === JSON.stringify(b), moved: JSON.stringify(a.circles) !== JSON.stringify(c.circles),'
		. ' count: a.circles.length, colors: a.circles.map(function (o) { return o.color; }), inside: inside, base: a.base,'
		. ' hard: M.gradBlobs({ w: 10, h: 10 }, Object.assign({}, g, { soft: 0 })).hold, soft: M.gradBlobs({ w: 10, h: 10 }, Object.assign({}, g, { soft: 100 })).hold,'
		. ' norm: M.blobsNorm({ kind: "blobs", seed: -3.5, colors: ["#000000", "#ffffff", "#ff0000", "#00ff00", "#0000ff", "#111111", "x"], soft: 140 }),'
		. ' two: M.blobsNorm({ kind: "blobs", seed: 1, colors: ["#000000", "#ffffff"] }), plain: M.blobsNorm({ kind: "linear" }),'
		. ' shuffle: [M.blobsShuffle(42) === M.blobsShuffle(42), M.blobsShuffle(42) !== 42, M.blobsShuffle(42) >= 1]'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_true($r['same'], 'the same seed gives the same circles');
	pg_assert_true($r['moved'], 'another seed moves them');
	pg_assert_same(4, $r['count'], 'a circle per colour');
	pg_assert_same(array('#7c3aed', '#ec4899', '#f59e0b', '#22d3ee'), $r['colors'], 'in the colours\' order, lower case');
	pg_assert_true($r['inside'], 'each centre lies on the board');
	pg_assert_same(1, preg_match('/^#[0-9a-f]{6}$/', $r['base']), 'a deep base colour under them');
	pg_assert_true($r['hard'] > $r['soft'], 'softer blobs fade from nearer the centre');
	pg_assert_same(0, $r['soft'], 'full softness fades from the centre');
	pg_assert_same(array('kind' => 'blobs', 'seed' => 3, 'colors' => array('#000000', '#ffffff', '#ff0000', '#00ff00', '#0000ff'), 'soft' => 100), $r['norm'], 'five colours at most, softness 0-100, a whole positive seed');
	pg_assert_same(null, $r['two'], 'two colours are no blobs');
	pg_assert_same(null, $r['plain'], 'another kind is no blobs');
	pg_assert_same(array(true, true, true), $r['shuffle'], 'Shuffle gives a new seed, the same every time');
}

// A ground: its colour as today, a gradient or blobs from doc.artboard.grad
// as the stage's CSS; the grad travels with its scene and keeps a .pptx
// scene one picture.
function test_image_editor_fill_ground()
{
	$r = image_editor_fill_node(
		'var lin = { kind: "linear", angle: 90, stops: [{ at: 0, color: "#000000" }, { at: 1, color: "#ffffff" }] };'
		. 'var blobs = { kind: "blobs", seed: 7, colors: ["#ff0000", "#00ff00", "#0000ff"], soft: 50 };'
		. 'var d = { artboard: { width: 200, height: 100, background: "#ffffff", grad: lin }, layers: [] };'
		. 'M.sceneAdd(d, false); var second = M.sceneList(d)[1]; d.artboard.grad = blobs; delete d.artboard.grad; M.sceneOpen(d, "s1");'
		. 'console.log(JSON.stringify({'
		. ' color: M.groundCss({ width: 10, height: 10, background: "#ABCDEF" }), clear: M.groundCss({ width: 10, height: 10, background: "transparent" }),'
		. ' lin: M.groundCss({ width: 10, height: 10, background: "#ffffff", grad: lin }),'
		. ' blobs: M.groundCss({ width: 200, height: 100, background: "#ffffff", grad: blobs }),'
		. ' badGrad: M.groundCss({ width: 10, height: 10, background: "#ffffff", grad: { kind: "linear", stops: [] } }),'
		. ' ground: [M.groundGrad({ grad: lin }).kind, M.groundGrad({ grad: blobs }).kind, M.groundGrad({ background: "#fff" })],'
		. ' copied: second.grad ? second.grad.kind : null, back: d.artboard.grad ? d.artboard.grad.kind : null,'
		. ' view: M.sceneView(d, 0).artboard.grad.kind, other: M.sceneView(d, 1).artboard.grad || null,'
		. ' slide: M.slideBoxes({ artboard: { width: 10, height: 10, background: "#ffffff", grad: lin }, layers: [] })'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_same('#abcdef', $r['color'], 'a colour as today');
	pg_assert_same('', $r['clear'], 'transparent paints nothing (the checker shows)');
	pg_assert_same('linear-gradient(90deg, #000000 0%, #ffffff 100%)', $r['lin'], 'a gradient as CSS');
	pg_assert_same(1, preg_match('/^radial-gradient\(.+, #[0-9a-f]{6}$/', $r['blobs']), 'blobs: radial gradients over the base colour');
	pg_assert_same(3, substr_count($r['blobs'], 'radial-gradient('), 'one per colour');
	pg_assert_same('#ffffff', $r['badGrad'], 'a gradient without stops leaves the colour');
	pg_assert_same(array('linear', 'blobs', null), $r['ground'], 'the ground\'s gradient, or none');
	pg_assert_same('linear', $r['copied'], 'a new scene takes the open one\'s ground');
	pg_assert_same('linear', $r['back'], 'reopened, the scene\'s ground comes back');
	pg_assert_same('linear', $r['view'], 'a scene drawn alone keeps its ground');
	pg_assert_same(null, $r['other'], 'a scene without a gradient draws its colour');
	pg_assert_same(null, $r['slide'], 'a gradient ground keeps the slide one picture');
}

// The assistant's flat colour or none takes a gradient away: a shape's
// grad, a text's bgGrad, the ground's grad (a gradient only under a
// gradient fill).
function test_image_editor_fill_assistant_flat()
{
	$r = image_editor_fill_node(
		'var g = { kind: "linear", angle: 90, stops: [{ at: 0, color: "#000000" }, { at: 1, color: "#ffffff" }] };'
		. 'var doc = M.newDocument({ blank: { width: 100, height: 100, background: "#ffffff" } }); doc.artboard.grad = g;'
		. 'doc.layers = [{ id: "r", type: "rect", x: 0, y: 0, w: 10, h: 10, rot: 0, color: "#000000", fill: "gradient", grad: g },'
		. ' { id: "s", type: "rect", x: 0, y: 0, w: 10, h: 10, rot: 0, color: "#000000", fill: "gradient", grad: g },'
		. ' { id: "t", type: "text", text: "A", x: 0, y: 0, w: 10, h: 10, rot: 0, color: "#000000", font: "sans", size: 20, bg: "#ffffff", bgGrad: g }];'
		. 'var req = { scope: "canvas", sel: [] }, make = { name: function (l) { return l.type; } };'
		. 'M.assistApply(doc, { op: "style", layer: "r", fill: "#ff0000" }, req, make);'
		. 'M.assistApply(doc, { op: "style", layer: "s", fill: "none" }, req, make);'
		. 'M.assistApply(doc, { op: "style", layer: "t", fill: "#00ff00" }, req, make);'
		. 'M.assistApply(doc, { op: "background", color: "#112233" }, req, make);'
		. 'console.log(JSON.stringify({ r: [doc.layers[0].fill, "grad" in doc.layers[0]], s: [doc.layers[1].fill, "grad" in doc.layers[1]],'
		. ' t: [doc.layers[2].bg, "bgGrad" in doc.layers[2]], ground: [doc.artboard.background, "grad" in doc.artboard] }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_same(array('solid', false), $r['r'], 'a colour makes the shape solid, its gradient gone');
	pg_assert_same(array('none', false), $r['s'], 'no fill leaves no gradient');
	pg_assert_same(array('#00ff00', false), $r['t'], 'a text\'s flat background drops its gradient');
	pg_assert_same(array('#112233', false), $r['ground'], 'a flat ground drops its gradient');
}

// Played on the stage, a closed scene shows its own ground: a plain
// scene after a gradient one paints its colour, not the open board's
// gradient (#16729), the same ground M.sceneView() hands to a save.
function test_image_editor_fill_played_scene_ground()
{
	$r = image_editor_fill_node(
		'function Editor() {} Editor.panels = { motion: null }; Editor.pointers = { motion: {} }; Editor.keys = []; Editor.menuItems = []; Editor.views = []; Editor.stillNotes = []; Editor.inits = []; Editor.motionDocks = [];'
		. 'global.window = { PgImageEditor: { parts: { Editor: Editor, M: M, icons: {}, t: function (k) { return k; } } } };'
		. 'require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_scenes.js') . ');'
		. 'var lin = { kind: "linear", angle: 90, stops: [{ at: 0, color: "#ff0000" }, { at: 1, color: "#0000ff" }] };'
		. 'var blobs = { kind: "blobs", seed: 3, colors: ["#ff0000", "#00ff00", "#0000ff"], soft: 50 };'
		. 'var doc = { artboard: { width: 100, height: 100, background: "#ffffff", grad: lin }, layers: [], scene: "a",'
		. ' scenes: [{ id: "a" }, { id: "b", layers: [], background: "#00ff00", duration: 2000 }, { id: "c", layers: [], background: "#000000", grad: blobs, duration: 2000 }] };'
		. 'var painted = [], ed = new Editor(); ed.doc = doc; ed.sceneShown = null; ed.layerGroups = null; ed.sceneGroups = null;'
		. 'ed.renderLayers = function () {}; ed.paintGround = function (a) { painted.push(a); };'
		. 'ed.sceneShow(1); var plain = painted.pop(); ed.sceneShow(2); var other = painted.pop(); ed.sceneShow(null); var back = painted.pop();'
		. 'console.log(JSON.stringify({'
		. ' plain: M.groundCss(plain), plainSave: M.groundCss(M.sceneView(doc, 1).artboard), plainGrad: plain.grad || null,'
		. ' other: M.groundCss(other) === M.groundCss(M.sceneView(doc, 2).artboard), otherKind: other.grad.kind,'
		. ' back: back.grad.kind, kept: doc.artboard.grad.kind'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	pg_assert_same('#00ff00', $r['plain'], 'a plain scene shows its own colour');
	pg_assert_same($r['plainSave'], $r['plain'], 'the stage paints what the save draws');
	pg_assert_same(null, $r['plainGrad'], 'no gradient left from the open scene');
	pg_assert_same(true, $r['other'], 'a scene with its own blobs shows them');
	pg_assert_same('blobs', $r['otherKind'], 'its own ground kind');
	pg_assert_same('linear', $r['back'], 'back on the open scene, its gradient again');
	pg_assert_same('linear', $r['kept'], 'the open board keeps its gradient');
}

// A stop's opacity and a radial gradient's centre: kept only where they
// change the drawing, so an older gradient's value comes out as it was.
function test_image_editor_fill_see_through_norm()
{
	$r = image_editor_fill_node(
		'var s = function (a, b) { return [Object.assign({ at: 0, color: "#ffffff" }, a), Object.assign({ at: 1, color: "#000000" }, b)]; };'
		. 'console.log(JSON.stringify({'
		. ' old: M.gradNorm({ kind: "radial", angle: 180, stops: s() }),'
		. ' alpha: M.gradNorm({ stops: s({ alpha: 0.4 }, { alpha: 0 }) }).stops,'
		. ' odd: M.gradNorm({ stops: s({ alpha: 1 }, { alpha: "x" }) }).stops, none: M.gradNorm({ stops: s({ alpha: null }, { alpha: -3 }) }).stops,'
		. ' centre: M.gradNorm({ kind: "radial", cx: 0.25, stops: s() }), cut: M.gradNorm({ kind: "radial", cx: -1, cy: 7, stops: s() }),'
		. ' middle: M.gradNorm({ kind: "radial", cx: 0.5, cy: 0.5, stops: s() }), linear: M.gradNorm({ kind: "linear", cx: 0.2, cy: 0.2, stops: s() }),'
		. ' same: [M.gradSame({ stops: s() }, { stops: s({ alpha: 1 }) }), M.gradSame({ stops: s() }, { stops: s({ alpha: 0.5 }) })],'
		. ' open: [M.gradSeeThrough({ stops: s() }), M.gradSeeThrough({ stops: s({ alpha: 0.5 }) }), M.gradSeeThrough(null)]'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	$stops = array(array('at' => 0, 'color' => '#ffffff'), array('at' => 1, 'color' => '#000000'));

	pg_assert_same(array('kind' => 'radial', 'angle' => 180, 'stops' => $stops), $r['old'], 'an older gradient gains no field');
	pg_assert_same(array(array('at' => 0, 'color' => '#ffffff', 'alpha' => 0.4), array('at' => 1, 'color' => '#000000', 'alpha' => 0)), $r['alpha'], 'the opacity is kept');
	pg_assert_same($stops, $r['odd'], 'opaque or no number: no field');
	pg_assert_same(array($stops[0], array('at' => 1, 'color' => '#000000', 'alpha' => 0)), $r['none'], 'null is opaque, under 0 is 0');
	pg_assert_same(array(0.25, 0.5), array($r['centre']['cx'], $r['centre']['cy']), 'one side given: the other is the middle');
	pg_assert_same(array(0, 1), array($r['cut']['cx'], $r['cut']['cy']), 'cut to 0-1');
	pg_assert_true(!array_key_exists('cx', $r['middle']) && !array_key_exists('cy', $r['middle']), 'the middle is no field');
	pg_assert_true(!array_key_exists('cx', $r['linear']), 'a linear gradient has no centre');
	pg_assert_same(array(true, false), $r['same'], 'the opacity counts in the comparison');
	pg_assert_same(array(false, true, false), $r['open'], 'see-through with a stop under 1');
}

// The centre moves the circle, whose edge stays on the farthest corner; the
// CSS says the same; between two stops the CSS mixes as SVG and a canvas do.
function test_image_editor_fill_see_through_drawn()
{
	$r = image_editor_fill_node(
		'var s = [{ at: 0, color: "#ffffff" }, { at: 1, color: "#000000" }], fade = [{ at: 0, color: "#ff0000" }, { at: 1, color: "#ff0000", alpha: 0 }], mix = [{ at: 0, color: "#ff0000" }, { at: 1, color: "#0000ff", alpha: 0 }];'
		. 'var g = { kind: "linear", angle: 90, stops: [{ at: 0, color: "#ff0000", alpha: 0.2 }, { at: 1, color: "#ff0000", alpha: 0.8 }] };'
		. 'console.log(JSON.stringify({'
		. ' line: M.gradLine({ w: 80, h: 80 }, { kind: "radial", cx: 0.25, cy: 0.5, stops: s }), css: M.gradCss({ kind: "radial", cx: 0.25, cy: 0.5, stops: s }),'
		. ' fade: M.gradCss({ angle: 90, stops: fade }), mix: M.gradCss({ angle: 90, stops: mix }), over: M.gradCss({ angle: 90, stops: fade }, true, 8), solid: M.gradCss({ angle: 90, stops: s }, true, 8),'
		. ' at: [M.gradAlphaAt(g.stops, 0.5), M.gradAlphaAt(s, 0.5), M.gradAlphaAt(g.stops, 2)], add: M.gradAdd(g.stops, 0.5), rev: M.gradReverse({ kind: "radial", cx: 0.2, cy: 0.3, stops: g.stops }),'
		. ' ground: M.groundCss({ background: "#112233", grad: { angle: 90, stops: fade } }), clear: M.groundCss({ background: "transparent", grad: { angle: 90, stops: fade } }),'
		. ' old: M.groundCss({ background: "#112233", grad: { angle: 90, stops: s } })'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	$fade = 'linear-gradient(90deg, #ff0000 0%, rgba(255, 0, 0, 0) 100%)';

	pg_assert_same(array(20, 40), array($r['line']['cx'], $r['line']['cy']), 'the centre in the box');
	pg_assert_true(abs($r['line']['r'] - hypot(60, 40)) < 0.0001, 'the circle reaches the farthest corner');
	pg_assert_same('radial-gradient(circle farthest-corner at 25% 50%, #ffffff 0%, #000000 100%)', $r['css'], 'the centre in CSS');
	pg_assert_same($fade, $r['fade'], 'one colour fading out');
	pg_assert_contains('rgba(128, 0, 128, 0.5) 50%', $r['mix'], 'two colours mix as SVG mixes them');
	pg_assert_contains($fade . ', conic-gradient(', $r['over'], 'the bar shows the checker through it');
	pg_assert_same('linear-gradient(90deg, #ffffff 0%, #000000 100%)', $r['solid'], 'no checker under an opaque one');
	pg_assert_same(array(0.5, 1, 0.8), $r['at'], 'the opacity at a place');
	pg_assert_same(array('at' => 0.5, 'color' => '#ff0000', 'alpha' => 0.5), $r['add']['stops'][1], 'an added stop takes the opacity found there');
	pg_assert_same(array(array('at' => 0, 'color' => '#ff0000', 'alpha' => 0.8), array('at' => 1, 'color' => '#ff0000', 'alpha' => 0.2)), $r['rev']['stops'], 'reversed with its opacity');
	pg_assert_same(array(0.2, 0.3), array($r['rev']['cx'], $r['rev']['cy']), 'the centre stays');
	pg_assert_same($fade . ', #112233', $r['ground'], 'the ground\'s colour lies under a see-through gradient');
	pg_assert_contains($fade . ', conic-gradient(', $r['clear'], 'the checker under one on a transparent ground');
	pg_assert_same('linear-gradient(90deg, #ffffff 0%, #000000 100%)', $r['old'], 'an opaque ground is drawn as before');
}

// The point on a shape: where it stands and what a drag of it stores, on a
// turned and a mirrored shape too; it holds to the middle when near it.
function test_image_editor_fill_centre_point()
{
	$r = image_editor_fill_node(
		'var s = [{ at: 0, color: "#ffffff" }, { at: 1, color: "#000000", alpha: 0 }];'
		. 'var l = { type: "rect", x: 100, y: 50, w: 200, h: 100, rot: 0, fill: "gradient", grad: { kind: "radial", cx: 0.25, cy: 0.5, stops: s } };'
		. 'var m = Object.assign({}, l, { mirror: true }), turned = Object.assign({}, l, { rot: 90 });'
		. 'console.log(JSON.stringify({'
		. ' at: M.gradPoint(l), mirror: M.gradPoint(m), linear: M.gradPoint(Object.assign({}, l, { grad: { kind: "linear", stops: s } })), solid: M.gradPoint(Object.assign({}, l, { fill: "solid" })),'
		. ' drag: M.gradPointDrag(l, 120, 60, 0), mdrag: M.gradPointDrag(m, 120, 60, 0), tdrag: M.gradPointDrag(turned, 200, 40, 0), out: M.gradPointDrag(l, 0, 999, 0), snap: M.gradPointDrag(l, 203, 98, 5)'
		. ' }));'
	);

	if ($r === null) {
		pg_test_skip('Node is not available');
		return;
	}

	$centre = function ($g) {
		return array(isset($g['cx']) ? $g['cx'] : null, isset($g['cy']) ? $g['cy'] : null);
	};

	pg_assert_same(array('x' => 50, 'y' => 50), $r['at'], 'in the box from its corner');
	pg_assert_same(array('x' => 150, 'y' => 50), $r['mirror'], 'mirrored with the shape');
	pg_assert_same(null, $r['linear'], 'none on a linear gradient');
	pg_assert_same(null, $r['solid'], 'none on a flat fill');
	pg_assert_same(array(0.1, 0.1), $centre($r['drag']), 'where it is let go');
	pg_assert_same(array(0.9, 0.1), $centre($r['mdrag']), 'on a mirrored shape');
	pg_assert_same(array(0.2, 0.5), $centre($r['tdrag']), 'on a turned shape');
	pg_assert_same(array(0, 1), $centre($r['out']), 'it stays in the box');
	pg_assert_same(array(null, null), $centre($r['snap']), 'near the middle it is the middle');
	pg_assert_same(0, $r['drag']['stops'][1]['alpha'], 'the stops stay');
}

// The editor's exported gradient keeps its opacity and centre through the
// SVG cleaner; the server's own drawing leaves such a fill to a browser.
function test_image_editor_fill_see_through_kept()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php';

	$svg = pg_svg_sanitize('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="60"><g><radialGradient id="pgie-gr-1" gradientUnits="userSpaceOnUse" cx="25" cy="18" r="86">'
		. '<stop offset="0" stop-color="#ffffff" stop-opacity="0.4"/><stop offset="1" stop-color="#000000" stop-opacity="0"/></radialGradient><path d="M0 0H100V60H0Z" fill="url(#pgie-gr-1)"/></g></svg>');

	foreach (array('stop-opacity="0.4"', 'stop-opacity="0"', 'cx="25"', 'cy="18"', 'url(#pgie-gr-1)') as $kept) {
		pg_assert_contains($kept, (string) $svg);
	}

	$doc = array(
		'v'        => 1,
		'artboard' => array('width' => 100, 'height' => 60, 'background' => '#ffffff'),
		'layers'   => array(array('id' => 'a', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 50, 'h' => 50, 'rot' => 0, 'opacity' => 1, 'color' => '#000000', 'stroke' => 0, 'fill' => 'gradient',
			'grad' => array('kind' => 'radial', 'angle' => 180, 'stops' => array(array('at' => 0, 'color' => '#ffffff', 'alpha' => 0.4), array('at' => 1, 'color' => '#000000')), 'cx' => 0.2, 'cy' => 0.5))),
	);
	$plan = pg_image_draw_plan($doc, array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array(), 'paused' => 0, 'engine' => ''));

	pg_assert_same('kind', $plan['error'], 'waits for a browser, never drawn wrong');
}

// A tile's name breaks between its words alone; a tile whose longest word
// needs more than a quarter of the row takes it from the others.
function test_image_editor_fill_tiles_keep_a_word_whole()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_image_editor.src.css');

	pg_assert_same(1, preg_match('/^\.pgie-ratios\.pgie-kinds4 \{([^}]*)\}/m', $css, $row), 'the row has a rule');
	pg_assert_contains('repeat(4, minmax(min-content, 1fr))', $row[1]);
	pg_assert_same(1, preg_match('/^\.pgie \.pgie-kinds4 \.pgie-ratio > span:last-child \{([^}]*)\}/m', $css, $name), 'the name has a rule');
	pg_assert_same(false, strpos($name[1], 'anywhere'), 'no break inside a word');
	pg_assert_contains('overflow: visible', $name[1], 'the word widens its tile');
}
