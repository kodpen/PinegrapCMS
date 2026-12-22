<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's modern looks as the stage draws them
 * (assets/js/pg_image_editor_draw.js, _layers.js and _text.js run under
 * Node on a stand-in DOM): a drawn layer's shadow filter holding the
 * layer and its shadow, and a clipping mask cut by its solid shape.
 * Skipped where there is no Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M, the core, the layers, draw and text
// parts loaded on a stand-in DOM, Editor the editor class and find(n,
// name) the first node of that name under n. Answers the script's JSON,
// null without Node.
function image_editor_looks_hunt_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgielooks');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'function Node(tag) { this.localName = tag; this.tagName = tag.toUpperCase(); this.nodeType = 1; this.childNodes = []; this.children = this.childNodes; this.attrs = {}; this.style = {}; this.classList = { add: function () {}, remove: function () {}, toggle: function () {}, contains: function () { return false; } }; this.listeners = {}; }' . "\n"
		. 'Node.prototype.setAttribute = function (k, v) { this.attrs[k] = String(v); };' . "\n"
		. 'Node.prototype.getAttribute = function (k) { return (k in this.attrs) ? this.attrs[k] : null; };' . "\n"
		. 'Node.prototype.removeAttribute = function (k) { delete this.attrs[k]; };' . "\n"
		. 'Node.prototype.appendChild = function (n) { this.childNodes.push(n); n.parentNode = this; return n; };' . "\n"
		. 'Node.prototype.insertBefore = function (n, ref) { var i = this.childNodes.indexOf(ref); this.childNodes.splice((i < 0) ? this.childNodes.length : i, 0, n); n.parentNode = this; return n; };' . "\n"
		. 'Node.prototype.removeChild = function (n) { this.childNodes.splice(this.childNodes.indexOf(n), 1); return n; };' . "\n"
		. 'Node.prototype.addEventListener = function () {};' . "\n"
		. 'Node.prototype.getContext = function () { return { font: "", measureText: function (s) { return { width: String(s).length * 10 }; } }; };' . "\n"
		. 'Node.prototype.cloneNode = function (deep) { var c = new Node(this.localName); c.attrs = Object.assign({}, this.attrs); c.text = this.text; if (deep) { this.childNodes.forEach(function (k) { c.appendChild(k.cloneNode(true)); }); } return c; };' . "\n"
		. 'Object.defineProperty(Node.prototype, "firstChild", { get: function () { return this.childNodes[0] || null; } });' . "\n"
		. 'Object.defineProperty(Node.prototype, "nextSibling", { get: function () { var p = this.parentNode, i = p ? p.childNodes.indexOf(this) : -1; return (i >= 0) ? (p.childNodes[i + 1] || null) : null; } });' . "\n"
		. 'Object.defineProperty(Node.prototype, "textContent", { get: function () { return this.text || ""; }, set: function (v) { this.text = String(v); this.childNodes = []; this.children = this.childNodes; } });' . "\n"
		. 'global.window = global; global.navigator = { platform: "Linux" };' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createElement: function (t) { return new Node(t); }, createElementNS: function (ns, t) { return new Node(t); }, createTextNode: function (t) { var n = new Node("#text"); n.text = t; return n; } };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n";

	foreach (array('', '_layers', '_draw', '_text') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$head .= 'var Editor = window.PgImageEditor.parts.Editor;' . "\n"
		. 'function find(n, name) { if (!n) { return null; } if (n.localName === name) { return n; } for (var i = 0; i < (n.childNodes || []).length; i++) { var f = find(n.childNodes[i], name); if (f) { return f; } } return null; }' . "\n"
		. 'function fake(layers) { var e = Object.create(Editor.prototype); e.doc = M.newDocument({ width: 400, height: 300 }); e.doc.layers = layers || []; e.sel = []; e.textFonts = {}; e.pictures = {}; return e; }' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A text clipping mask filled with a gradient or a picture cuts by its
// letters on the stage and in the SVG save, as the save's canvas cuts
// (M.clipSolid()): its fill's cover rect and picture are no part of the
// mask, and the letters drawn only inside the fill's own clip path still
// cut. A hollow text, an echo and a splice cut by the letters alone on
// the save's canvas too.
function test_image_editor_looks_hunt_text_mask_cuts_by_letters()
{
	$r = image_editor_looks_hunt_node(
		'var pic = { id: "p", type: "rect", x: 0, y: 0, w: 400, h: 300, color: "#ff0000", fill: "solid", stroke: 0, grp: ["g1"] };' . "\n"
		. 'var mask = { id: "t", type: "text", text: "HI", x: 50, y: 50, w: 300, h: 200, size: 100, font: "Arial", color: "#000000", grp: ["g1"], clipMask: "g1" };' . "\n"
		. 'var shapes = function (extra) { var m = Object.assign({}, mask, extra), e = fake([pic, m]), n = e.clipNode(pic, new Node("rect")), cp = find(n, "clipPath");' . "\n"
		. ' return cp ? cp.childNodes.map(function (c) { return c.localName; }) : null; };' . "\n"
		. 'var grad = { kind: "linear", angle: 90, stops: [{ at: 0, color: "#00ff00" }, { at: 1, color: "#0000ff" }] };' . "\n"
		. 'var solid = M.clipSolid(Object.assign({}, mask, { hollow: true, pic: { fileId: 3, src: "/a.png" }, echo: { count: 2, dx: 0.1, dy: 0.1 }, splice: { dx: 0.1, dy: 0.1 } }));' . "\n"
		. 'console.log(JSON.stringify({ plain: shapes({}), grad: shapes({ grad: grad }), pic: shapes({ pic: { fileId: 3, src: "/a.png", name: "a" } }),' . "\n"
		. ' solid: [solid.hollow, solid.pic, solid.echo, solid.splice], fill: M.textFill(solid).kind }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('text'), $r['plain'], 'a plain text mask cuts by its letters');
	pg_assert_same(array('text'), $r['grad'], 'a gradient text mask cuts by its letters, not by the gradient\'s cover rect');
	pg_assert_same(array('text'), $r['pic'], 'a picture text mask cuts by its letters, not by nothing');
	pg_assert_same(array(null, null, null, null), $r['solid'], 'the solid mask has no hollow, picture, echo or splice');
	pg_assert_same('color', $r['fill'], 'the solid mask\'s letters are filled');
}

// A drawn layer's shadow filter on the stage covers the layer and its
// shadow in the layer's own space: a box of the filter's bounding box
// cut a thin shape's shadow, and a level line (a bounding box of no
// height) disappeared with its shadow.
function test_image_editor_looks_hunt_drawn_shadow_region()
{
	$r = image_editor_looks_hunt_node(
		'var e = fake([]), region = function (l) { var f = find(Editor.layerTypes[l.type].node.call(e, l), "filter"); return f ? { units: f.attrs.filterUnits || null, x: +f.attrs.x, y: +f.attrs.y, w: +f.attrs.width, h: +f.attrs.height } : null; };' . "\n"
		. 'var line = { id: "l", type: "line", x: 50, y: 100, w: 300, h: 8, rot: 0, color: "#0000ff", stroke: 8, shadow: { color: "#ff0000", blur: 0, dx: 0, dy: 40 } };' . "\n"
		. 'var rect = { id: "r", type: "rect", x: 50, y: 100, w: 300, h: 10, rot: 0, color: "#0000ff", fill: "solid", stroke: 0, shadow: { color: "#ff0000", blur: 6, dx: -20, dy: 40 } };' . "\n"
		. 'console.log(JSON.stringify({ line: region(line), rect: region(rect) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('userSpaceOnUse', $r['line']['units'], 'the line\'s filter is in its own space, not its bounding box');
	pg_assert_true(($r['line']['y'] <= 100 - 4) && ($r['line']['y'] + $r['line']['h'] >= 148 + 4), 'the line\'s filter holds its stroke and its shadow 40 px down');
	pg_assert_true(($r['rect']['x'] <= 30 - 9) && ($r['rect']['x'] + $r['rect']['w'] >= 350 + 9), 'the rect\'s filter holds its shadow 20 px left and its blur');
	pg_assert_true(($r['rect']['y'] <= 100 - 9) && ($r['rect']['y'] + $r['rect']['h'] >= 150 + 9), 'the rect\'s filter holds its shadow 40 px down and its blur');
}

// A text with a shadow and an opacity under 1 is saved as the stage draws
// it: the shadow falls from the opaque text and the opacity covers both,
// so the shadow never shows through the letters. Each drawImage of the
// text with a shadow is recorded with the alpha it was put on with.
function test_image_editor_looks_hunt_text_shadow_under_opacity()
{
	$r = image_editor_looks_hunt_node(
		'var puts = [];' . "\n"
		. 'function ctx(canvas) { var o = { canvas: canvas, globalAlpha: 1, shadowColor: "transparent", font: "", m: { a: 1, b: 0, c: 0, d: 1, e: 0, f: 0 },' . "\n"
		. ' getTransform: function () { return this.m; }, setTransform: function () {}, measureText: function (s) { return { width: String(s).length * 10 }; },' . "\n"
		. ' drawImage: function () { if (this.shadowColor !== "transparent") { puts.push({ alpha: this.globalAlpha, main: this.main === true }); } } };' . "\n"
		. ' return new Proxy(o, { get: function (t, k) { return (k in t) ? t[k] : function () {}; } }); }' . "\n"
		. 'Node.prototype.getContext = function () { return this.ctx || (this.ctx = ctx(this)); };' . "\n"
		. 'var e = fake([]), main = document.createElement("canvas"); main.width = 400; main.height = 300; var g = main.getContext("2d"); g.main = true;' . "\n"
		. 'var l = { id: "t", type: "text", text: "Hello", x: 60, y: 80, w: 280, h: 100, size: 64, font: "Arial", color: "#222222", opacity: 0.5, shadow: { color: "#ff0000", blur: 0.1, dx: 0.05, dy: 0.05 } };' . "\n"
		. 'g.globalAlpha = 0.5; Editor.layerTypes.text.paint.call(e, g, l);' . "\n"
		. 'var solid = puts.splice(0); g.globalAlpha = 1; Editor.layerTypes.text.paint.call(e, g, Object.assign({}, l, { opacity: 1 }));' . "\n"
		. 'console.log(JSON.stringify({ half: solid, full: puts }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('alpha' => 1, 'main' => false)), $r['half'], 'a half-clear text\'s shadow is cast at full alpha on a canvas of its own, then laid on at its opacity');
	pg_assert_same(array(array('alpha' => 1, 'main' => true)), $r['full'], 'an opaque text casts its shadow straight onto the picture');
}

// Glass chosen in the Fill part with a box and a star picked: the box
// takes glass, the star (which glass does not take) the Tint fill, as a
// new star drawn with the tool's glass fill does; its old gradient goes.
function test_image_editor_looks_hunt_glass_fill_on_mixed_pick()
{
	$r = image_editor_looks_hunt_node(
		'var box = { id: "b", type: "rect", x: 0, y: 0, w: 50, h: 50, color: "#ff0000", fill: "solid", stroke: 2 };' . "\n"
		. 'var star = { id: "s", type: "star", x: 60, y: 0, w: 50, h: 50, color: "#00ff00", fill: "gradient", grad: { kind: "linear", angle: 90, stops: [{ at: 0, color: "#000000" }, { at: 1, color: "#ffffff" }] }, stroke: 2 };' . "\n"
		. 'var e = fake([box, star]), set = null; e.drawDefaults = { color: "#000000", width: "medium", fill: "none", dash: "solid", opacity: 1, grad: M.clone(M.GRAD_DEFAULT), glass: M.clone(M.GLASS_DEFAULT) };' . "\n"
		. 'e.history = { key: null }; e.render = e.renderPanel = function () {}; e.change = function (fn) { fn(this.doc); };' . "\n"
		. 'e.fillPart = function (label, shown, s) { set = s; return []; };' . "\n"
		. 'try { e.drawStyle(new Node("div"), [box, star], "rect"); } catch (err) { if (!set) { throw err; } }' . "\n"
		. 'if (!set) { throw new Error("no fill setter"); }' . "\n"
		. 'set("fill", "glass", false);' . "\n"
		. 'var b = e.doc.layers[0], s = e.doc.layers[1];' . "\n"
		. 'console.log(JSON.stringify({ box: [b.fill, !!b.glass], star: [s.fill, !!s.glass, !!s.grad] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('glass', true), $r['box'], 'the box takes glass');
	pg_assert_same(array('soft', false, false), $r['star'], 'the star takes the Tint fill and drops its gradient');
}
