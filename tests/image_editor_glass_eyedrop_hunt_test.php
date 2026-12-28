<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's glass and eyedropper used with its other
 * tools, the editor's parts run under Node on a stand-in document: glass
 * with a blend mode finding what lies under it on a canvas, glass keeping
 * its backdrop in place as its layer moves, and the eyedropper reading the
 * stage as it is now and leaving with its tool.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the parts loaded: M the model, Editor, Node the
// stand-in element, fake(layers) a bare editor on a 100 x 100 blank canvas.
// Answers the JSON given to out(), null without Node.
function image_editor_glass_eyedrop_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieged');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor';
	$head = 'function Node(tag) { this.localName = tag; this.nodeType = 1; this.childNodes = []; this.attrs = {}; this.style = {}; this.listeners = {}; this.classList = { add: function () {}, remove: function () {}, toggle: function () {} }; }' . "\n"
		. 'Node.prototype = {' . "\n"
		. ' setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return (k in this.attrs) ? this.attrs[k] : null; }, removeAttribute: function (k) { delete this.attrs[k]; },' . "\n"
		. ' appendChild: function (n) { this.childNodes.push(n); n.parentNode = this; return n; }, insertBefore: function (n, b) { var i = this.childNodes.indexOf(b); this.childNodes.splice(i < 0 ? this.childNodes.length : i, 0, n); n.parentNode = this; return n; },' . "\n"
		. ' removeChild: function (n) { this.childNodes.splice(this.childNodes.indexOf(n), 1); n.parentNode = null; return n; },' . "\n"
		. ' addEventListener: function (k, fn) { this.listeners[k] = fn; }, removeEventListener: function (k) { delete this.listeners[k]; }, getBoundingClientRect: function () { return { left: 0, top: 0, width: 100, height: 100 }; },' . "\n"
		. ' all: function () { return this.childNodes.reduce(function (a, n) { return a.concat([n], n.all ? n.all() : []); }, []); },' . "\n"
		. ' querySelectorAll: function (s) { var names = s.split(", "); return this.all().filter(function (n) { return names.indexOf(n.localName) >= 0; }); }, querySelector: function (s) { return this.querySelectorAll(s)[0] || null; },' . "\n"
		. ' closest: function (s) { for (var n = this; n; n = n.parentNode) { if ((n.localName === s) || (s === "." + (n.attrs && n.attrs["class"]))) { return n; } } return null; },' . "\n"
		. ' get firstChild() { return this.childNodes[0] || null; }, get lastChild() { return this.childNodes[this.childNodes.length - 1] || null; },' . "\n"
		. ' get textContent() { return this.text || ""; }, set textContent(v) { this.text = String(v); this.childNodes = []; }' . "\n"
		. '};' . "\n"
		. 'function make(t) { return new Node(t); }' . "\n"
		. 'global.window = global; global.navigator = { platform: "Linux" };' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createElement: make, createElementNS: function (ns, t) { return make(t); }, createTextNode: make };' . "\n"
		. 'var M = window.PgImageEditorModel = require(' . json_encode($js . '_model.js') . ');' . "\n";

	foreach (array('', '_layers', '_draw', '_fill', '_texture', '_glass', '_motion', '_style') as $part) {
		$head .= 'require(' . json_encode($js . $part . '.js') . ');' . "\n";
	}

	$head .= 'var X = window.PgImageEditor.parts, Editor = X.Editor;' . "\n"
		. 'function fake(layers) { var e = Object.create(Editor.prototype); e.doc = M.newDocument({ width: 100, height: 100 }); e.doc.artboard = { width: 100, height: 100, background: "#ffffff" }; e.doc.layers = layers; e.sel = []; e.time = null; return e; }' . "\n"
		. 'function box(id, extra) { return Object.assign({ id: id, type: "rect", x: 0, y: 0, w: 100, h: 100, rot: 0, opacity: 1, stroke: 0, fill: "solid", color: "#ff0000" }, extra || {}); }' . "\n"
		. 'function out(v) { console.log(JSON.stringify(v)); }' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$r = ($code === 0) ? json_decode(implode("\n", $out), true) : null;
	pg_assert_true(is_array($r), 'runs: ' . implode("\n", array_slice($out, 0, 12)));

	return is_array($r) ? $r : array();
}

// A blended layer or group is painted on a clear canvas of its own; glass
// there blurs what lies beneath it on the board, not that empty canvas.
function test_image_editor_glass_blend_sees_below()
{
	$r = image_editor_glass_eyedrop_node(
		// A canvas is the list of what was painted on it.
		'function Ctx(c) { this.canvas = c; c.ops = []; }' . "\n"
		. '["save", "restore", "setTransform"].forEach(function (k) { Ctx.prototype[k] = function () {}; });' . "\n"
		. 'Ctx.prototype.drawImage = function (c) { this.canvas.ops = this.canvas.ops.concat(c.ops); };' . "\n"
		. 'Node.prototype.getContext = function () { return this.ctx || (this.ctx = new Ctx(this)); };' . "\n"
		. 'Editor.layerTypes.rect.paint = function (g, l) { g.canvas.ops.push(l.id); };' . "\n"
		. 'var glass = { fill: "glass", glass: { blur: 10 } };' . "\n"
		. 'function run(layers) { var e = fake(layers), g = make("canvas").getContext("2d"), seen = {}; e.blendHere = e.glassHere = function () { return true; }; e.textureHere = function () { return false; }; e.layerShadow = null;' . "\n"
		. ' e.glassPaint = function (to, gl, mode, l, cut, under) { seen[l.id] = (under || to.canvas).ops.slice(); }; e.paintLayers(g, { x: 0, y: 0, w: 100, h: 100 }, 100, 100, null, false); return [seen, g.canvas.ops]; }' . "\n"
		. 'var fx = { grp: ["g1"], gfx: { g1: { blend: "multiply" } } };' . "\n"
		. 'out({ plain: run([box("a"), box("b", glass)]), own: run([box("a"), box("b", Object.assign({ blend: "multiply" }, glass)), box("c")]),'
		. ' group: run([box("a"), box("m", fx), box("b", Object.assign({}, glass, fx))]),'
		. ' both: run([box("a"), box("m", fx), box("b", Object.assign({ blend: "screen" }, glass, fx))]) });'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(array('b' => array('a')), array('a', 'b')), $r['plain'], 'no blend: the canvas itself');
	pg_assert_same(array(array('b' => array('a')), array('a', 'b', 'c')), $r['own'], 'a blend of its own');
	pg_assert_same(array(array('b' => array('a', 'm')), array('a', 'm', 'b')), $r['group'], 'in a blended group: the board and the group so far');
	pg_assert_same(array(array('b' => array('a', 'm')), array('a', 'm', 'b')), $r['both'], 'both');
}

// A moving glass layer's shape moves over what lies beneath: the backdrop's
// <use> undoes the group's transform, and a drawn stroke keeps it.
function test_image_editor_glass_moves_over_its_backdrop()
{
	$r = image_editor_glass_eyedrop_node(
		'var l = box("b", { x: 20, y: 10, w: 40, h: 40, fill: "glass", glass: { blur: 10 } }), e = fake([box("a"), l]);' . "\n"
		. 'var use = make("use"), shown = make("g"), node = make("g"), g = make("g"), defs = make("defs"), blur = make("feGaussianBlur"), behind = make("rect"), own = make("rect");' . "\n"
		. 'node.setAttribute("class", "pgie-glass"); blur.setAttribute("stdDeviation", "1"); defs.appendChild(blur); defs.appendChild(behind); shown.appendChild(use); node.appendChild(defs); node.appendChild(shown); g.appendChild(node); g.appendChild(own); g.pgGlass = node;' . "\n"
		. 'e.layerNode = function () { return make("rect"); }; e.motionClip = function () {}; e.motionNow = function () { return 0; };' . "\n"
		. 'function mat(s) { var m = [1, 0, 0, 1, 0, 0]; String(s || "").replace(/(\w+)\(([^)]*)\)/g, function (all, f, a) { var n = a.split(/[ ,]+/).map(Number), r = n[0] * Math.PI / 180, k = { translate: [1, 0, 0, 1, n[0], n[1]], scale: [n[0], 0, 0, n[0], 0, 0], rotate: [Math.cos(r), Math.sin(r), -Math.sin(r), Math.cos(r), 0, 0] }[f]; m = M.mul(m, k); }); return m; }' . "\n"
		. 'function still(st) { e.motionGroup(g, l, Object.assign({ x: 0, y: 0, rot: 0, scale: 1, opacity: 1, clip: null, chars: null, draw: 1 }, st)); return M.mul(mat(g.attrs.transform), mat(use.attrs.transform)).map(function (n) { return Math.round(n * 1e6) / 1e6 + 0; }); }' . "\n"
		. 'var r = { slide: still({ x: 30, y: -12 }), all: still({ x: 5, y: 7, rot: 33, scale: 0.5 }), grown: Number(blur.attrs.stdDeviation) };' . "\n"
		. 'r.rest = still({}); r.full = Number(blur.attrs.stdDeviation); r.left = use.attrs.transform || ""; still({ draw: 0.25 });' . "\n"
		. 'r.kept = g.childNodes.indexOf(node); r.count = g.childNodes.length; r.shown = shown.attrs.opacity; r.behind = behind.attrs["stroke-dasharray"] || ""; r.own = g.childNodes[1] ? g.childNodes[1].attrs["stroke-dasharray"] : ""; still({}); r.back = shown.attrs.opacity; out(r);'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(1, 0, 0, 1, 0, 0), $r['slide'], 'a slide leaves the backdrop in place');
	pg_assert_same(array(1, 0, 0, 1, 0, 0), $r['all'], 'moved, turned and scaled too');
	pg_assert_same(array(1, 0, 0, 1, 0, 0), $r['rest']);
	pg_assert_same('', $r['left'], 'no transform at rest');
	pg_assert_true(abs($r['grown'] - $r['full'] / 2) < 1e-9 && $r['full'] > 0, 'the blur scales with the layer');
	pg_assert_same(array(0, 2), array($r['kept'], $r['count']), 'a drawn stroke keeps the backdrop under it');
	pg_assert_same(array('0.25', '1'), array($r['shown'], $r['back']), 'fading in with the fill');
	pg_assert_same(array('', '1 1'), array($r['behind'], $r['own']), 'only the layer is drawn on');
}

// The eyedropper reads the stage as it is now: a change draws it again, and
// nothing is taken from the old picture meanwhile.
function test_image_editor_eyedropper_follows_a_change()
{
	$r = image_editor_glass_eyedrop_node(
		'var e = fake([box("a")]), done = [], got = [], tick = function () { return new Promise(function (r) { setTimeout(r, 0); }); };' . "\n"
		. 'Node.prototype.getContext = function () { var c = this; return { clearRect: function () {}, drawImage: function () {}, getImageData: function () { return { data: c.pixel }; } }; };' . "\n"
		. 'e.stage = make("div"); e.view = { k: 1, x: 0, y: 0 }; e.tool = "select"; e.layerGroups = {}; e.renderPanel = e.render = function () {}; e.toDoc = function (x, y) { return [x, y]; }; e.viewRect = function () { return { x: 0, y: 0, w: 100, h: 100 }; };' . "\n"
		. 'e.layersLoaded = function () { return Promise.resolve(); }; e.renderFrame = function () { return new Promise(function (ok) { done.push(function (rgb) { ok({ width: 100, height: 100, pixel: rgb.concat(255), getContext: Node.prototype.getContext }); }); }); };' . "\n"
		. 'var look = function () { Editor.views[Editor.views.length - 1].call(e); }, press = function () { if (e.eyedrop) { e.eyedrop.down({ button: 0, clientX: 5, clientY: 5, preventDefault: function () {}, stopPropagation: function () {} }); } return got.length; };' . "\n"
		. '(async function () { var r = {}; e.eyedropOwn(function (c) { got.push(c); }); await tick(); done[0]([0, 0, 255]); await tick(); look(); r.once = done.length;' . "\n"
		. ' e.layerGroups = {}; look(); await tick(); r.again = done.length; r.early = press(); e.layerGroups = {}; look(); r.queued = done.length; if (done[1]) { done[1]([1, 1, 1]); } await tick(); r.stale = press(); r.last = done.length; if (done[2]) { done[2]([171, 205, 239]); } await tick(); press(); r.got = got;' . "\n"
		. ' e.eyedropOwn(function () {}); e.tool = "text"; look(); r.on = !!e.eyedrop; r.ring = e.stage.childNodes.length; out(r); }());'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(1, $r['once'], 'a redraw with nothing new draws no more');
	pg_assert_same(array(2, 0), array($r['again'], $r['early']), 'a change draws it again, no colour from the old one');
	pg_assert_same(array(2, 0, 3), array($r['queued'], $r['stale'], $r['last']), 'a change meanwhile draws once more after it');
	pg_assert_same(array('#abcdef'), $r['got'], 'the colour now on the stage');
	pg_assert_same(array(false, 0), array($r['on'], $r['ring']), 'another tool leaves the eyedropper, its ring gone');
}
