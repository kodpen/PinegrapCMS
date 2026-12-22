<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's Select area tool on a bare editor
 * (assets/js/pg_image_editor_area.js with the core, run under Node without a
 * page): the press of the stage after the subject's brushes lost their
 * subject, Remove background on an inverted subject selection, Keep only
 * with a selection that lies off the picture, and how far a soft edge
 * reaches in a cut-out, a save's mask and Keep only's crop.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M, Select area's pointers as P and a bare
// editor from fake(): a 200 x 100 photo with the Select area tool and no
// selection. drag(e, a, b) presses at a, moves to b and lets go. Answers
// the script's JSON, null without Node.
function image_editor_area_tools_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieareat');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor.js') . '); require(' . json_encode($js . 'pg_image_editor_layers.js') . ');' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor_area.js') . ');' . "\n"
		. 'var Editor = window.PgImageEditor.parts.Editor, P = Editor.pointers.area, none = function () {};' . "\n"
		. 'function fake() {' . "\n"
		. ' var e = Object.create(Editor.prototype), doc = M.newDocument({ fileId: 1 });' . "\n"
		. ' doc.source.width = 200; doc.source.height = 100; e.doc = doc;' . "\n"
		. ' e.tool = "area"; e.sel = []; e.view = { k: 1, x: 0, y: 0 }; e.history = {}; e.ready = true; e.tools = { list: [] };' . "\n"
		. ' e.areaDefaults = { kind: "rect", mode: "new", tolerance: 20, contiguous: true, brush: 24 };' . "\n"
		. ' e.stage = { setPointerCapture: none }; e.toDoc = function (x, y) { return [x, y]; };' . "\n"
		. ' e.render = e.renderView = e.renderMeta = e.fit = none; e.change = function (fn) { fn(this.doc); };' . "\n"
		. ' return e;' . "\n"
		. '}' . "\n"
		. 'function ev(x, y) { return { clientX: x, clientY: y, button: 0, pointerId: 1, pointerType: "mouse", shiftKey: false, altKey: false, preventDefault: none }; }' . "\n"
		. 'function drag(e, a, b) { P.down.call(e, ev(a[0], a[1])); P.move.call(e, ev(b[0], b[1])); P.up.call(e, ev(b[0], b[1])); }' . "\n";

	file_put_contents($file, $head . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The Keep or Remove brush left picked after its subject went (Deselect, a
// new shape, undo) gives the stage back to the shapes: a drag draws a
// rectangle instead of doing nothing, and the panel shows that tile again.
function test_image_editor_area_brush_without_subject_draws_shape()
{
	$r = image_editor_area_tools_node(
		'var out = {}, e = fake();' . "\n"
		. 'e.areaDefaults.kind = "keep";' . "\n"
		. 'drag(e, [20, 20], [60, 50]);' . "\n"
		. 'out.ops = e.doc.selection ? e.doc.selection.ops.length : 0; out.kind = e.doc.selection ? e.doc.selection.ops[0].kind : null; out.tool = e.areaDefaults.kind;' . "\n"
		. 'e = fake(); e.areaDefaults.kind = "remove"; e.doc.selection = { ops: [{ op: "add", kind: "subject", rings: [M.areaRect([20, 20], [70, 70])], box: [1, 1, 9, 9], edge: 4 }], invert: false, feather: 0 };' . "\n"
		. 'e.subjectStroke = function () { out.stroke = true; };' . "\n"
		. 'drag(e, [30, 30], [40, 40]); out.kept = e.areaDefaults.kind;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(1, $r['ops'], 'a drag with a brush and no subject draws a shape');
	pg_assert_same('rect', $r['kind'], 'the shape is a rectangle');
	pg_assert_same('rect', $r['tool'], 'the Rectangle tile is picked again');
	pg_assert_true(!empty($r['stroke']), 'with a subject the brush still paints a stroke');
	pg_assert_same('remove', $r['kept'], 'with a subject the brush stays picked');
}

// Remove background on a subject selection that was inverted (the
// background selected) still keeps the subject as the piece, not the
// background.
function test_image_editor_area_remove_background_inverted_keeps_subject()
{
	$r = image_editor_area_tools_node(
		'var out = {}, e = fake();' . "\n"
		. 'e.doc.selection = { ops: [{ op: "add", kind: "subject", rings: [M.areaRect([20, 20], [70, 70])], box: [1, 1, 9, 9], edge: 4 }], invert: true, feather: 0 };' . "\n"
		. 'e.areaCutout = function (rings, soft) { out.area = M.ringsArea(rings); out.soft = soft; return { type: "image", src: "data:", x: 0, y: 0, w: 1, h: 1, rot: 0, opacity: 1 }; };' . "\n"
		. 'e.areaRemoveBackground();' . "\n"
		. 'out.selection = !!e.doc.selection; out.layers = e.doc.layers.map(function (l) { return l.type; });' . "\n"
		. 'e = fake(); e.doc.selection = { ops: [{ op: "add", kind: "subject", rings: [M.areaRect([20, 20], [70, 70])], box: [1, 1, 9, 9], edge: 4 }], invert: false, feather: 0 };' . "\n"
		. 'e.areaCutout = function (rings) { out.plain = M.ringsArea(rings); return { type: "image", src: "data:", x: 0, y: 0, w: 1, h: 1, rot: 0, opacity: 1 }; };' . "\n"
		. 'e.areaRemoveBackground();' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true(abs($r['area'] - 2500) < 1, 'the inverted selection\'s subject is the piece, not the background (' . $r['area'] . ')');
	pg_assert_same(4, $r['soft'], 'the piece keeps the subject\'s soft edge');
	pg_assert_false($r['selection'], 'the selection goes');
	pg_assert_same(array('erase', 'image'), $r['layers'], 'the picture erased whole under the piece');
	pg_assert_true(abs($r['plain'] - 2500) < 1, 'a plain subject selection is the piece as before');
}

// Keep only with a selection drawn beside the picture keeps the picture
// as it is: no crop to a pixel, no erase.
function test_image_editor_area_keep_only_off_picture()
{
	$r = image_editor_area_tools_node(
		'var out = {}, e = fake();' . "\n"
		. 'var before = JSON.stringify(e.doc.geometry.crop || null);' . "\n"
		. 'e.doc.selection = { ops: [{ op: "add", kind: "rect", ring: M.areaRect([230, 20], [280, 70]) }], invert: false, feather: 0 };' . "\n"
		. 'e.areaKeep();' . "\n"
		. 'out.same = JSON.stringify(e.doc.geometry.crop || null) === before; out.layers = e.doc.layers.length; out.selection = !!e.doc.selection;' . "\n"
		. 'e = fake(); e.doc.selection = { ops: [{ op: "add", kind: "rect", ring: M.areaRect([150, 20], [280, 70]) }], invert: false, feather: 0 };' . "\n"
		. 'e.areaKeep(); out.crop = e.doc.geometry.crop;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['same'], 'the crop stays as it was');
	pg_assert_same(0, $r['layers'], 'nothing is erased');
	pg_assert_true($r['selection'], 'the selection stays for another try');
	pg_assert_same(array('x' => 150, 'y' => 20, 'w' => 50, 'h' => 50), $r['crop'], 'a selection half on the picture crops to the part on it');
}

// A cut-out of a selection with a soft edge or a feather is drawn on a
// canvas wider than the outline's box by how far the edge spreads, so the
// spread is not cut off flat at the box's sides (seen on Remove background
// of a disc: flat at top, left, right and bottom).
function test_image_editor_area_cutout_keeps_soft_edge()
{
	$r = image_editor_area_tools_node(
		'var sizes = [];' . "\n"
		. 'function ctx(c) { return new Proxy({}, { get: function (o, k) {' . "\n"
		. ' if (k === "getImageData") { return function (x, y, w, h) { return { data: new Uint8ClampedArray(w * h * 4) }; }; }' . "\n"
		. ' return (k in o) ? o[k] : function () {}; }, set: function (o, k, v) { o[k] = v; return true; } }); }' . "\n"
		. 'document.createElement = function () { var c = { getContext: function () { return ctx(c); }, toDataURL: function () { sizes.push([c.width, c.height]); return "data:image/png;base64,"; } }; return c; };' . "\n"
		. 'window.PgImageEditor.parts.areaShapes = { paint: function () {} };' . "\n"
		. 'var out = {}, e = fake(); e.img = { naturalWidth: 200, naturalHeight: 100, src: "a.png" };' . "\n"
		. 'var ring = M.areaRect([40, 20], [100, 80]);' . "\n"
		. 'out.hard = e.areaCutout([ring], 0); out.hardSize = sizes[0];' . "\n"
		. 'out.soft = e.areaCutout([ring], 4); out.softSize = sizes[1];' . "\n"
		. 'e.doc.selection = { ops: [{ op: "add", kind: "rect", ring: ring }], invert: false, feather: 6 };' . "\n"
		. 'out.feather = e.areaCutout(); out.featherSize = sizes[2];' . "\n"
		. 'var box = function (p) { return [p.x, p.y, p.w, p.h]; }; out.hard = box(out.hard); out.soft = box(out.soft); out.feather = box(out.feather);' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(40, 20, 60, 60), $r['hard'], 'a hard edge keeps the outline\'s box');
	pg_assert_same(array(60, 60), $r['hardSize'], 'its canvas is the box');
	pg_assert_same(array(32, 12, 76, 76), $r['soft'], 'a soft edge of 4 widens the piece by 8 a side (the filter averages twice)');
	pg_assert_same(array(76, 76), $r['softSize'], 'its canvas takes the spread in');
	pg_assert_same(array(31, 11, 78, 78), $r['feather'], 'a feather of 6 widens it by 9 (three sigma of half the feather) a side');
	pg_assert_same(array(78, 78), $r['featherSize'], 'its canvas takes the feather in');
}

// A save's mask of an area with a subject's soft edge holds the whole edge:
// drawn over its own box it is the same as drawn over the whole picture.
// The canvas is a small one of its own (alpha only, a disc's outline filled
// by the even-odd rule) and the picture one flat colour, where the guided
// filter spreads farthest. At full size and at a small output, where the
// filter's radius is rounded up to one pixel.
function test_image_editor_area_mask_keeps_soft_edge()
{
	$r = image_editor_area_tools_node(
		'var made = [];' . "\n"
		. 'document.createElement = function () { var c = { width: 0, height: 0, px: null }, t = [1, 0, 0, 1, 0, 0];' . "\n"
		. ' var g = { canvas: c, at: function () { return t; }, setTransform: function () { t = Array.prototype.slice.call(arguments); },' . "\n"
		. '  getImageData: function (x, y, w, h) { c.px = c.px || new Uint8ClampedArray(w * h * 4); return { data: c.px }; }, putImageData: function (d) { c.px = d.data; } };' . "\n"
		. ' c.getContext = function () { return g; }; c.toDataURL = function () { made.push(c); return "data:image/png;base64,"; }; return c; };' . "\n"
		. 'window.PgImageEditor.parts.areaShapes = { paint: function (g, l) { var c = g.canvas, t = g.at(), rings = M.areaPoints(l), px = c.px = new Uint8ClampedArray(c.width * c.height * 4);' . "\n"
		. ' for (var y = 0; y < c.height; y++) { for (var x = 0; x < c.width; x++) { var u = (x + 0.5 - t[4]) / t[0], v = (y + 0.5 - t[5]) / t[3], on = false;' . "\n"
		. '  rings.forEach(function (r) { for (var i = 0, j = r.length - 1; i < r.length; j = i++) { if ((r[i][1] > v) !== (r[j][1] > v) && u < (r[j][0] - r[i][0]) * (v - r[i][1]) / (r[j][1] - r[i][1]) + r[i][0]) { on = !on; } } });' . "\n"
		. '  px[(y * c.width + x) * 4 + 3] = on ? 255 : 0; } } } };' . "\n"
		. 'function flat(w, h) { return new Uint8ClampedArray(w * h * 4).fill(90); }' . "\n"
		. 'function worst(type, size, matte) { var e = fake(), l = Object.assign({ id: "a", type: type, matte: matte }, M.areaLayer([M.areaEllipse([70, 20], [130, 80])]));' . "\n"
		. ' if (type === "adjust") { l.adjust = { brightness: 40 }; }' . "\n"
		. ' if (size) { e.doc.geometry.output = size; }' . "\n"
		. ' e.doc.layers = [l]; e.areaGuide = flat; made = [];' . "\n"
		. ' var at = e.areaMasks()[0], c = made[0], region = M.redactRegion;' . "\n"
		. ' M.redactRegion = function (x, box, w, h) { return { x: 0, y: 0, w: w, h: h }; }; made = []; e.areaMasks(); M.redactRegion = region;' . "\n"
		. ' var full = made[0], most = 0;' . "\n"
		. ' for (var y = 0; y < full.height; y++) { for (var x = 0; x < full.width; x++) { var i = x - at.x, j = y - at.y, in_ = i >= 0 && j >= 0 && i < c.width && j < c.height;' . "\n"
		. '  most = Math.max(most, Math.abs(full.px[(y * full.width + x) * 4 + 3] - (in_ ? c.px[(j * c.width + i) * 4 + 3] : 0))); } }' . "\n"
		. ' return { most: most, small: c.width < full.width }; }' . "\n"
		. 'console.log(JSON.stringify({ erase: worst("erase", null, 4), adjust: worst("adjust", null, 4), large: worst("erase", { w: 400, h: 200 }, 4), tiny: worst("erase", { w: 50, h: 25 }, 1), hard: worst("erase", null, 0) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');

	foreach (array('erase', 'adjust', 'large', 'tiny', 'hard') as $case) {
		pg_assert_true($r[$case]['small'], $case . ': the mask is still only the area\'s box');
		pg_assert_true($r[$case]['most'] <= 4, $case . ': no pixel of the edge is lost at the box (of 255: ' . $r[$case]['most'] . ')');
	}
}

// Keep only crops to the selection's box and, for a subject with a soft
// edge, to how far that edge reaches, inside the picture; a hard selection
// keeps the box itself.
function test_image_editor_area_keep_only_soft_edge()
{
	$r = image_editor_area_tools_node(
		'function crop(edge, a, b, feather) { var e = fake(); e.doc.selection = { ops: [{ op: "add", kind: "subject", rings: [M.areaEllipse(a, b)], edge: edge }], invert: false, feather: feather || 0 };' . "\n"
		. ' e.areaShow = none; e.areaKeep(); var c = e.doc.geometry.crop; return [Math.round(c.x), Math.round(c.y), Math.round(c.w), Math.round(c.h), e.doc.layers.length, e.doc.layers[0].matte || 0]; }' . "\n"
		. 'console.log(JSON.stringify({ hard: crop(0, [70, 20], [130, 80]), soft: crop(4, [70, 20], [130, 80]), side: crop(4, [70, 40], [130, 100]) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(70, 20, 60, 60, 1, 0), $r['hard'], 'a hard subject is cropped to its box');
	pg_assert_same(array(62, 12, 76, 76, 1, 4), $r['soft'], 'a soft edge of 4 keeps 8 more a side');
	pg_assert_same(array(62, 32, 76, 68, 1, 4), $r['side'], 'never past the picture');
}
