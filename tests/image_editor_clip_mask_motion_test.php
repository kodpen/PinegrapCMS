<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's clipping mask while an animation plays:
 * a saved frame's canvas (paintLayers() with a time), the stage's clipPath
 * at the playhead and a saved SVG's motion cut with the mask where its own
 * keys, its groups' keys and its Attach to target put it at that moment.
 * Run under Node on a canvas of plain pixels; skipped where there is none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/image_editor_clip_mask_test.php';

// Runs $script on an editor with the motion and render parts and a canvas
// that fills boxes: B(id, x, y, w, h, more) a layer drawn as its box,
// clipped(pic, mask) the two as clipping group g1, keys(list) an anim of
// [t, x, y, scale, rot] keys that run evenly, at(doc, time, points) whether
// each point is painted in that moment's frame (null: at rest).
function image_editor_clip_mask_motion_node($script)
{
	$js = PG_FUNCTIONS_DIR . '/assets/js/';

	return image_editor_clip_mask_node(
		'function Ctx(c) { this.canvas = c; this.m = [1, 0, 0, 1, 0, 0]; this.globalAlpha = 1; this.globalCompositeOperation = "source-over"; this.cut = null; this.stack = []; }' . "\n"
		. 'Ctx.prototype = {' . "\n"
		. ' save: function () { this.stack.push([this.m, this.globalAlpha, this.globalCompositeOperation, this.cut]); },' . "\n"
		. ' restore: function () { var s = this.stack.pop(); this.m = s[0]; this.globalAlpha = s[1]; this.globalCompositeOperation = s[2]; this.cut = s[3]; },' . "\n"
		. ' getTransform: function () { var m = this.m; return { a: m[0], b: m[1], c: m[2], d: m[3], e: m[4], f: m[5] }; },' . "\n"
		. ' setTransform: function (a, b, c, d, e, f) { this.m = (typeof a === "object") ? [a.a, a.b, a.c, a.d, a.e, a.f] : [a, b, c, d, e, f]; },' . "\n"
		. ' transform: function (a, b, c, d, e, f) { this.m = M.mul(this.m, [a, b, c, d, e, f]); },' . "\n"
		. ' translate: function (x, y) { this.m = M.mul(this.m, M.translate(x, y)); }, rotate: function (r) { this.m = M.mul(this.m, M.rotate(r * 180 / Math.PI)); }, scale: function (x, y) { this.m = M.mul(this.m, M.scale(x, y)); },' . "\n"
		. ' beginPath: function () {}, rect: function (x, y, w, h) { this.r = [x, y, w, h]; }, clip: function () { this.cut = { m: M.inv(this.m), r: this.r }; },' . "\n"
		. ' put: function (alpha) { var w = this.canvas.width, px = this.canvas.px(), keep = (this.globalCompositeOperation === "destination-in"); for (var i = 0; i < px.length; i++) { var a = alpha((i % w) + 0.5, Math.floor(i / w) + 0.5, i); px[i] = keep ? px[i] * a : a + px[i] * (1 - a); } },' . "\n"
		. ' box: function (l) { var inside = function (m, r, x, y) { var p = M.apply(m, x, y); return (p[0] >= r[0]) && (p[1] >= r[1]) && (p[0] < r[0] + r[2]) && (p[1] < r[1] + r[3]); }, m = M.inv(this.m), cut = this.cut, a = this.globalAlpha; this.put(function (x, y) { return (inside(m, [l.x, l.y, l.w, l.h], x, y) && (!cut || inside(cut.m, cut.r, x, y))) ? a : 0; }); },' . "\n"
		. ' drawImage: function (c) { var from = c.px(), a = this.globalAlpha; this.put(function (x, y, i) { return from[i] * a; }); }' . "\n"
		. '};' . "\n"
		. 'function Canvas() { this.width = 200; this.height = 100; } Canvas.prototype = { getContext: function () { return this.g || (this.g = new Ctx(this)); }, px: function () { return this.data || (this.data = new Float64Array(this.width * this.height)); } };' . "\n"
		. 'document.createElement = function () { return new Canvas(); };' . "\n"
		. 'function N(name) { return { localName: name, attrs: {}, childNodes: [], nodeType: 1, setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return (k in this.attrs) ? this.attrs[k] : null; }, removeAttribute: function (k) { delete this.attrs[k]; }, appendChild: function (c) { this.childNodes.push(c); return c; }, replaceChild: function (a, b) { this.childNodes[this.childNodes.indexOf(b)] = a; return b; }, cloneNode: function () { var c = N(this.localName); c.attrs = Object.assign({}, this.attrs); return c; },' . "\n"
		. ' querySelector: function (s) { return this.querySelectorAll(s)[0] || null; }, querySelectorAll: function (s) { var out = []; (function walk(n) { n.childNodes.forEach(function (c) { if (s.split(/, */).indexOf(c.localName) >= 0) { out.push(c); } walk(c); }); }(this)); return out; } }; }' . "\n"
		. 'document.createElementNS = function (ns, name) { return N(name); };' . "\n"
		. '["_motion", "_render"].forEach(function (p) { require(' . json_encode($js) . ' + "pg_image_editor" + p + ".js"); });' . "\n"
		. '["rect", "image", "redact", "path"].forEach(function (k) { Editor.layerTypes[k] = { paint: function (g, l) { g.box(l); }, node: function (l) { var n = N("rect"); n.attrs.x = l.x; return n; } }; });' . "\n"
		. 'function B(id, x, y, w, h, more) { return Object.assign({ id: id, type: "rect", x: x, y: y, w: w, h: h, rot: 0, opacity: 1 }, more); }' . "\n"
		. 'function clipped(pic, mask) { return M.clipMake([pic, mask], [pic.id, mask.id], "g1"); }' . "\n"
		. 'function keys(list) { return list.map(function (k) { return { t: k[0], x: k[1] || 0, y: k[2] || 0, scale: k[3] || 1, rot: k[4] || 0, opacity: 1, ease: "linear" }; }); }' . "\n"
		. 'function groupKeys(layers, gid, list) { return M.groupFxSet(layers, gid, { keys: keys(list) }); }' . "\n"
		. 'function doc(layers) { var d = M.newDocument({ width: 200, height: 100 }); d.artboard = { width: 200, height: 100, background: "#ffffff" }; d.motion = { duration: 4000, loop: 0 }; d.layers = layers; return d; }' . "\n"
		. 'function at(d, time, points, box) { var e = fake([]), c = new Canvas(); e.doc = d; e.paintLayers(c.getContext(), box || { x: 0, y: 0, w: 200, h: 100 }, 200, 100, time); return points.map(function (p) { return Math.round(c.px()[p[1] * 200 + p[0]] * 100) / 100; }); }' . "\n"
		. 'var out = {};' . "\n"
		. $script . "\n"
		. 'console.log(JSON.stringify(out));',
		true
	);
}

// Whether the run gave an answer; a script error fails the test.
function image_editor_clip_mask_motion_ran($r)
{
	if ($r === null) {
		return false;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');

	return !isset($r['error']);
}

// A clipping group carried by its keys: in a frame the mask cuts at its
// moved place and nothing is left at its rest place; a frame without a time
// is the rest.
function test_image_editor_clip_mask_motion_group_keys()
{
	$r = image_editor_clip_mask_motion_node(
		'var d = doc(groupKeys(clipped(B("pic", 0, 20, 60, 60), B("star", 20, 40, 20, 20)), "g1", [[0], [1000, 40], [2000, 80], [3000, 120, 0, 1, 90]]));' . "\n"
		. 'var p = [[30, 50], [70, 50], [110, 50], [150, 50], [130, 50]];' . "\n"
		. 'out.rest = at(d, null, p); out.t0 = at(d, 0, p); out.t1 = at(d, 1000, p); out.t2 = at(d, 2000, p); out.t3 = at(d, 3000, p);' . "\n"
		. 'out.cropped = at(d, 2000, [[30, 50], [140, 60], [110, 50]], { x: 40, y: 20, w: 100, h: 50 });'
	);

	if (!image_editor_clip_mask_motion_ran($r)) {
		return;
	}

	pg_assert_same(array(1, 0, 0, 0, 0), $r['rest'], 'at rest');
	pg_assert_same(array(1, 0, 0, 0, 0), $r['t0'], 'at 0 s');
	pg_assert_same(array(0, 1, 0, 0, 0), $r['t1'], 'at 1 s the mask is 40 px on');
	pg_assert_same(array(0, 0, 1, 0, 0), $r['t2'], 'at 2 s 80 px on');
	pg_assert_same(array(0, 0, 0, 1, 0), $r['t3'], 'at 3 s 120 px on and turned; the picture beside the mask stays hidden');
	pg_assert_same(array(0, 1, 0), $r['cropped'], 'a picture cropped to a part, drawn twice as large');
}

// A mask with keys of its own over a picture that stands still, a picture
// with keys under a mask that stands still, a mask attached to a layer that
// moves, and a clipping group in a group that moves.
function test_image_editor_clip_mask_motion_own_attached_nested()
{
	$r = image_editor_clip_mask_motion_node(
		'var k = [[0], [2000, 80], [4000, 80, 0, 2]], p = [[30, 50], [110, 50], [70, 50], [94, 50]];' . "\n"
		. 'var own = doc(clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 20, 20, { anim: { keys: keys(k) } })));' . "\n"
		. 'out.own = [at(own, 0, p), at(own, 1000, p), at(own, 2000, p), at(own, 4000, p)];' . "\n"
		. 'var pic = doc(clipped(B("pic", 0, 20, 40, 60, { anim: { keys: keys(k.slice(0, 2)) } }), B("star", 20, 40, 20, 20)));' . "\n"
		. 'out.pic = [at(pic, 0, p), at(pic, 2000, p)];' . "\n"
		. 'var att = doc([B("car", 0, 0, 10, 10, { anim: { keys: keys(k.slice(0, 2)) } })].concat(clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 20, 20, { att: "car" }))));' . "\n"
		. 'out.att = at(att, 2000, p);' . "\n"
		. 'var both = clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 20, 20, { anim: { keys: keys([[0], [2000, 40]]) } }));' . "\n"
		. 'both = M.groupMake(both.concat([B("other", 0, 90, 5, 5)]), ["pic", "star", "other"], "g2"); both = groupKeys(both, "g2", [[0], [2000, 40]]);' . "\n"
		. 'out.nested = [both[0].grp, at(doc(both), 2000, p)];' . "\n"
		. 'var inner = M.clipMake(clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 40, 20)).concat([B("wide", 40, 40, 40, 20, { anim: { keys: keys(k.slice(0, 2)) } })]), ["pic", "star", "wide"], "g3");' . "\n"
		. 'out.masks = [at(doc(inner), 0, [[50, 50], [30, 50], [70, 50]]), at(doc(inner), 2000, [[50, 50], [30, 50], [130, 50]])];'
	);

	if (!image_editor_clip_mask_motion_ran($r)) {
		return;
	}

	pg_assert_same(array(array(1, 0, 0, 0), array(0, 0, 1, 0), array(0, 1, 0, 0), array(0, 1, 0, 1)), $r['own'], 'the mask travels over the still picture, then grows');
	pg_assert_same(array(array(1, 0, 0, 0), array(0, 0, 0, 0)), $r['pic'], 'the picture leaves the still mask, which stays');
	pg_assert_same(array(0, 1, 0, 0), $r['att'], 'the mask goes with the layer it is attached to');
	pg_assert_same(array(array('g2', 'g1'), array(0, 1, 0, 0)), $r['nested'], 'its own keys and the outer group\'s');
	pg_assert_same(array(array(1, 0, 0), array(0, 0, 0)), $r['masks'], 'two masks: only where both stand at that moment');
}

// A mask cuts with its whole shape: a fade, a wipe or an end of its own
// takes nothing away, and past its end it stays where it stood. A pop or a
// slide moves and sizes it. A redaction stays under its mask at rest.
function test_image_editor_clip_mask_motion_whole_shape()
{
	$r = image_editor_clip_mask_motion_node(
		'var with_ = function (anim) { return doc(clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 20, 20, { anim: anim }))); }, p = [[22, 50], [30, 50], [38, 50], [110, 50]];' . "\n"
		. 'var on = { delay: 0, ms: 1000, ease: "linear" };' . "\n"
		. 'out.fade = at(with_({ in: Object.assign({ kind: "fade" }, on), out: Object.assign({ kind: "fade" }, on) }), 0, p);' . "\n"
		. 'out.wipe = at(with_({ in: Object.assign({ kind: "wipe", dir: "left" }, on) }), 500, p);' . "\n"
		. 'out.pop = at(with_({ in: Object.assign({ kind: "pop" }, on) }), 0, p);' . "\n"
		. 'var ends = with_({ keys: keys([[0], [1000, 80]]), out: { kind: "fade", ms: 500, delay: 0, ease: "linear", at: 2000 } });' . "\n"
		. 'out.ended = [at(ends, 1900, p), at(ends, 2500, p)];' . "\n"
		. 'var red = doc(groupKeys(clipped(B("pic", 0, 20, 200, 60, { type: "redact" }), B("star", 20, 40, 20, 20)), "g1", [[0], [1000, 80]]));' . "\n"
		. 'out.redact = at(red, 1000, p);'
	);

	if (!image_editor_clip_mask_motion_ran($r)) {
		return;
	}

	pg_assert_same(array(1, 1, 1, 0), $r['fade'], 'a fade');
	pg_assert_same(array(1, 1, 1, 0), $r['wipe'], 'a wipe');
	pg_assert_same(array(0, 1, 0, 0), $r['pop'], 'a pop starts small');
	pg_assert_same(array(array(0, 0, 0, 1), array(0, 0, 0, 1)), $r['ended'], 'after its end it stays where it was');
	pg_assert_same(array(1, 1, 1, 0), $r['redact'], 'a redaction does not move, nor its mask');
}

// Two scenes with the same clipping group: each scene's frame cuts with its
// own layers and its own time.
function test_image_editor_clip_mask_motion_scenes()
{
	$r = image_editor_clip_mask_motion_node(
		'var make = function (x) { return groupKeys(clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 20, 20)), "g1", [[0], [2000, x]]); };' . "\n"
		. 'var d = doc(make(40)); d.scene = "s1"; d.scenes = [{ id: "s1" }, { id: "s2", duration: 4000, layers: make(120) }];' . "\n"
		. 'var p = [[30, 50], [70, 50], [150, 50]], list = M.sceneList(d).length;' . "\n"
		. 'out.count = list; out.one = at(M.sceneView(d, 0), 2000, p); out.two = at(M.sceneView(d, 1), 2000, p);'
	);

	if (!image_editor_clip_mask_motion_ran($r)) {
		return;
	}

	pg_assert_same(2, $r['count'], 'two scenes');
	pg_assert_same(array(0, 1, 0), $r['one'], 'the open scene');
	pg_assert_same(array(0, 0, 1), $r['two'], 'the closed one');
}

// The stage: the clipPath lies in the clipped layer's group, so it takes
// the mask's move with the layer's undone; none where the two move alike.
function test_image_editor_clip_mask_motion_stage()
{
	$r = image_editor_clip_mask_motion_node(
		'var stage = function (layers, time) { var e = fake([]), g = N("g"), l, cp; e.doc = doc(layers); l = e.doc.layers.filter(function (o) { return o.id === "pic"; })[0]; g.appendChild(e.layerNode(l)); e.layerGroups = { pic: g }; e.layersSvg = N("svg"); e.time = time; e.motionBase = none; e.applyMotion(); cp = g.querySelector("clipPath"); return [g.attrs.transform ? 1 : 0, cp.attrs.transform || null]; };' . "\n"
		. 'var k = { anim: { keys: keys([[0], [2000, 80]]) } };' . "\n"
		. 'var alike = groupKeys(clipped(B("pic", 0, 20, 60, 60), B("star", 20, 40, 20, 20)), "g1", [[0], [2000, 80, 0, 2, 30]]);' . "\n"
		. 'out.alike = stage(alike, 2000);' . "\n"
		. 'out.own = stage(clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 20, 20, k)), 2000);' . "\n"
		. 'out.pic = stage(clipped(B("pic", 0, 20, 60, 60, k), B("star", 20, 40, 20, 20)), 2000);' . "\n"
		. 'out.rest = stage(clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 20, 20, k)), null);'
	);

	if (!image_editor_clip_mask_motion_ran($r)) {
		return;
	}

	pg_assert_same(array(1, null), $r['alike'], 'moved by one group: the clip lies still in the layer');
	pg_assert_same(array(0, 'matrix(1 0 0 1 80 0)'), $r['own'], 'the mask moves over the still picture');
	pg_assert_same(array(1, 'matrix(1 0 0 1 -80 0)'), $r['pic'], 'the picture moves under the still mask');
	pg_assert_same(array(0, null), $r['rest'], 'at rest');
}

// A saved SVG: layer and mask moving alike stay in the one group; else the
// layer's entry is deep and the moving mask has one of its own, drawn by
// <use> elements of its class, and the server's rule reaches into the file.
function test_image_editor_clip_mask_motion_svg()
{
	$r = image_editor_clip_mask_motion_node(
		'var k = { anim: { keys: keys([[0], [2000, 80]]) } }, short = function (d) { var m = M.svgMotion(d, [d.layers[0]]); return m ? m.layers.map(function (e) { return [e.n, !!e.deep, e.mask || null, e.frames[e.frames.length - 1][2]]; }) : null; };' . "\n"
		. 'out.alike = short(doc(groupKeys(clipped(B("pic", 0, 20, 60, 60), B("star", 20, 40, 20, 20)), "g1", [[0], [2000, 80]])));' . "\n"
		. 'var own = doc(clipped(B("pic", 0, 20, 200, 60), B("star", 20, 40, 20, 20, k)));' . "\n"
		. 'out.own = short(own); out.pic = short(doc(clipped(B("pic", 0, 20, 60, 60, k), B("star", 20, 40, 20, 20)))); out.still = short(doc(clipped(B("pic", 0, 20, 60, 60), B("star", 20, 40, 20, 20))));' . "\n"
		. 'var e = fake([]), n; e.doc = own; n = e.clipNode(own.layers[0], N("rect"), null, function (m) { return "pgm-7"; });' . "\n"
		. 'var use = n.querySelector("clipPath").childNodes[0], shape = n.querySelector("defs").childNodes[0]; out.use = [use.localName, use.attrs.class, use.attrs.href === "#" + shape.attrs.id, shape.localName];'
	);

	if (!image_editor_clip_mask_motion_ran($r)) {
		return;
	}

	pg_assert_same(array(array(0, false, null, 80)), $r['alike'], 'one group for both');
	pg_assert_same(array(array(1, true, 'star', 80)), $r['own'], 'the mask alone moves');
	pg_assert_same(array(array(0, true, null, 80)), $r['pic'], 'the picture alone moves, inside the mask');
	pg_assert_same(null, $r['still'], 'nothing moves');
	pg_assert_same(array('use', 'pgm-7', true, 'rect'), $r['use'], 'the mask\'s shape shown by a <use>');

	require_once PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php';

	$entry = array('n' => 1, 'cx' => 0, 'cy' => 0, 'frames' => array(array(0, 1, 0, 0, 1, 0), array(100, 1, 9, 0, 1, 0)));
	$css = pg_image_editor_svg_motion_css(array('duration' => 2000, 'loop' => 0, 'layers' => array($entry, array('n' => 2, 'deep' => true) + $entry)), 'logo');
	pg_assert_true(strpos($css, '#logo > .pgm-1{') !== false, 'a layer at the top');
	pg_assert_true(strpos($css, '#logo .pgm-2{') !== false, 'a deep one anywhere in the file');
}
