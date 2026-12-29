<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the surface looks of the Artifact Canvas, run under Node with a
 * stand-in document and canvases that record what is painted on them: a
 * shadow on a resized canvas, a fading, wiped, growing or turning layer with
 * its shadow, a layer drawn on, a moving layer's texture, a layer of several
 * parts under one opacity and a coloured picture's inner light.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the parts loaded: M the model, Editor, Node the stand-in
// element, fake(layers) a bare editor on a 100 x 100 blank canvas, frame(e, t)
// what its canvas got at t ms. Answers the JSON given to out(), null
// without Node.
function image_editor_surface_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiesl');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor';
	$head = <<<'JS'
function Node(tag) { this.localName = tag; this.nodeType = 1; this.childNodes = []; this.attrs = {}; this.style = {}; this.classList = { add: function () {}, remove: function () {}, toggle: function () {} }; }
Node.prototype = {
	setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return (k in this.attrs) ? this.attrs[k] : null; }, removeAttribute: function (k) { delete this.attrs[k]; },
	appendChild: function (n) { if (n.parentNode) { n.parentNode.removeChild(n); } this.childNodes.push(n); n.parentNode = this; return n; },
	insertBefore: function (n, b) { var i = this.childNodes.indexOf(b); this.childNodes.splice(i < 0 ? this.childNodes.length : i, 0, n); n.parentNode = this; return n; },
	removeChild: function (n) { this.childNodes.splice(this.childNodes.indexOf(n), 1); n.parentNode = null; return n; },
	cloneNode: function () { var c = new Node(this.localName); Object.assign(c.attrs, this.attrs); this.childNodes.forEach(function (n) { c.appendChild(n.cloneNode()); }); return c; },
	addEventListener: function () {}, removeEventListener: function () {}, toDataURL: function () { return 'data:,'; },
	is: function (s) { return (s[0] === '.') ? ((' ' + (this.attrs['class'] || '') + ' ').indexOf(' ' + s.slice(1) + ' ') >= 0) : (this.localName === s); },
	all: function () { return this.childNodes.reduce(function (a, n) { return a.concat([n], n.all()); }, []); },
	querySelectorAll: function (s) { var names = s.split(', '); return this.all().filter(function (n) { return names.some(function (k) { return n.is(k); }); }); }, querySelector: function (s) { return this.querySelectorAll(s)[0] || null; },
	closest: function (s) { for (var n = this; n; n = n.parentNode) { if (n.is(s)) { return n; } } return null; },
	get firstChild() { return this.childNodes[0] || null; }, get lastChild() { return this.childNodes[this.childNodes.length - 1] || null; },
	get textContent() { return this.text || ''; }, set textContent(v) { this.text = String(v); this.childNodes.forEach(function (n) { n.parentNode = null; }); this.childNodes = []; },
	getContext: function () { return this.ctx || (this.ctx = new Ctx(this)); }
};
function make(t) { return new Node(t); }
global.window = global;
Object.defineProperty(global, 'navigator', { value: { platform: 'Linux' }, configurable: true });
global.document = { activeElement: null, addEventListener: function () {}, createElement: make, createElementNS: function (ns, t) { return make(t); }, createTextNode: make };
global.Path2D = function (d) { this.d = d; };
global.DOMMatrix = function (m) { this.m = m; };
// A canvas is the list of what was painted on it (ops): each with the
// opacity, the transform, the shadow and whether a cut was on then.
function Ctx(c) { this.canvas = c; c.ops = []; this.st = { globalAlpha: 1, m: [1, 0, 0, 1, 0, 0], globalCompositeOperation: 'source-over' }; this.kept = []; }
Ctx.prototype = {
	save: function () { this.kept.push(Object.assign({}, this.st)); }, restore: function () { this.st = this.kept.pop() || this.st; },
	getTransform: function () { var m = this.st.m; return { a: m[0], b: m[1], c: m[2], d: m[3], e: m[4], f: m[5] }; },
	setTransform: function (a, b, c, d, e, f) { this.st.m = (typeof a === 'object') ? [a.a, a.b, a.c, a.d, a.e, a.f] : [a, b, c, d, e, f]; },
	transform: function (a, b, c, d, e, f) { this.st.m = M.mul(this.st.m, [a, b, c, d, e, f]); },
	translate: function (x, y) { this.transform(1, 0, 0, 1, x, y); }, scale: function (x, y) { this.transform(x, 0, 0, y, 0, 0); },
	rotate: function (r) { this.transform(Math.cos(r), Math.sin(r), -Math.sin(r), Math.cos(r), 0, 0); },
	beginPath: function () {}, rect: function (x, y, w, h) { this.box = [x, y, w, h]; }, clip: function () { this.st.cut = this.box; }, setLineDash: function () {}, moveTo: function () {}, lineTo: function () {},
	clearRect: function () {}, createImageData: function (w, h) { return { data: [] }; }, putImageData: function () {},
	createPattern: function () { var c = this.canvas; return { setTransform: function () {} }; },
	put: function (what, more) { var s = this.st; this.canvas.ops.push(Object.assign({ what: what, alpha: Math.round(s.globalAlpha * 1000) / 1000, m: s.m.map(function (n) { return Math.round(n * 1000) / 1000 + 0; }), cut: s.cut || null, shadow: (s.shadowColor && (s.shadowColor !== 'transparent')) ? [s.shadowBlur, s.shadowOffsetX, s.shadowOffsetY].map(function (n) { return Math.round(n * 100) / 100 + 0; }) : null }, more || {})); },
	fill: function () { this.put('fill'); }, stroke: function () { this.put('stroke'); }, fillRect: function () { this.put('fillRect'); },
	drawImage: function (c) { this.put('image', { of: (c.ops || []).slice(), name: c.name || '' }); }
};
['globalAlpha', 'globalCompositeOperation', 'shadowColor', 'shadowBlur', 'shadowOffsetX', 'shadowOffsetY', 'fillStyle', 'strokeStyle', 'lineWidth', 'lineCap', 'lineJoin'].forEach(function (k) {
	Object.defineProperty(Ctx.prototype, k, { get: function () { return this.st[k]; }, set: function (v) { this.st[k] = v; } });
});

JS;
	$head .= 'var M = window.PgImageEditorModel = require(' . json_encode($js . '_model.js') . ');' . "\n";

	foreach (array('', '_layers', '_draw', '_fill', '_texture', '_motion', '_render', '_frames', '_layeradjust', '_shadow', '_light') as $part) {
		$head .= 'require(' . json_encode($js . $part . '.js') . ');' . "\n";
	}

	$head .= <<<'JS'
var X = window.PgImageEditor.parts, Editor = X.Editor;
var SH = { color: 'rgba(0,0,0,0.5)', blur: 8, dx: 10, dy: 0 }, GRAIN = { kind: 'grain', amount: 50, size: 2, seed: 1 };
function fake(layers) {
	var e = Object.create(Editor.prototype);
	e.doc = M.newDocument({ width: 100, height: 100 });
	e.doc.artboard = { width: 100, height: 100, background: '#ffffff' };
	e.doc.layers = layers; e.doc.motion = { duration: 2000 }; e.sel = []; e.time = null; e.opts = {}; e.pictures = {}; e.layerColorKept = []; e.fxId = 'fx'; e.layersSvg = make('svg');
	return e;
}
function layer(type, extra) { return Object.assign({ id: 'a', type: type, x: 20, y: 20, w: 40, h: 40, rot: 0, opacity: 1, stroke: 0, fill: 'solid', color: '#ff0000', src: 'p' }, extra || {}); }
// The painter of a type stands in: one op with the layer's name.
function plain(type) { Editor.layerTypes[type].paint = function (g, l) { g.put(l.id); }; }
function frame(e, time) { var c = make('canvas'); c.width = c.height = 100; e.frameTime = time; e.paintLayers(c.getContext('2d'), { x: 0, y: 0, w: 100, h: 100 }, 100, 100, time, false); return c.ops; }
function still(st) { return Object.assign({ x: 0, y: 0, rot: 0, scale: 1, opacity: 1, clip: null, chars: null, draw: 1 }, st); }
function round(n) { return Math.round(Number(n) * 100) / 100 + 0; }
function out(v) { console.log(JSON.stringify(v)); }

JS;

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$r = ($code === 0) ? json_decode(implode("\n", $out), true) : null;
	pg_assert_true(is_array($r), 'runs: ' . implode("\n", array_slice($out, 0, 12)));

	return is_array($r) ? $r : array();
}

// A canvas made at another size keeps a shadow's proportion to its layer; a
// text's shadow is a share of its letters and follows them already.
function test_image_editor_surface_resized_shadow()
{
	$r = image_editor_surface_node(
		'var text = layer("text", { id: "t", text: "Hi", size: 20, shadow: { color: "#000000", blur: 0.1, dx: 0.05, dy: 0 } }), e = fake([layer("rect", { shadow: SH }), layer("image", { id: "b", shadow: { color: "#000000", blur: 4, dx: 0, dy: -6 } }), text]);'
		. 'e.doc.scene = "s1"; e.doc.scenes = [{ id: "s1", layers: [] }, { id: "s2", layers: [layer("rect", { shadow: SH })] }];'
		. 'var d = M.resizeDoc(e.doc, 300, 200).doc; out({ rect: d.layers[0].shadow, image: d.layers[1].shadow, text: d.layers[2].shadow, scene: d.scenes[1].layers[0].shadow, kept: e.doc.layers[0].shadow });'
	);

	if (!$r) {
		return;
	}

	$twice = array('color' => 'rgba(0,0,0,0.5)', 'blur' => 16, 'dx' => 20, 'dy' => 0);
	pg_assert_same($twice, $r['rect'], 'twice the size, twice the shadow');
	pg_assert_same(array('color' => '#000000', 'blur' => 8, 'dx' => 0, 'dy' => -12), $r['image']);
	pg_assert_same($twice, $r['scene'], 'in every scene');
	pg_assert_same(0.1, $r['text']['blur'], 'a text\'s is a share of its size');
	pg_assert_same(8, $r['kept']['blur'], 'the open canvas is not changed');
}

// In a frame a fading layer is painted whole, its shadow under it, and laid
// on once at its opacity; a wipe cuts the shadow too, and a growing layer's
// shadow grows with it, as on the stage.
function test_image_editor_surface_moving_shadow()
{
	$r = image_editor_surface_node(
		'plain("image");'
		. 'function at(st) { M.groupMotionAt = function () { return still(st); }; return frame(fake([layer("image", { shadow: SH })]), 500); }'
		. 'out({ fade: at({ opacity: 0.5 }), wipe: at({ clip: { side: "left", f: 0.25 } }), grow: at({ scale: 0.5 }), gone: at({ opacity: 0 }).length });'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(1, 0.5, null), array(count($r['fade']), $r['fade'][0]['alpha'], $r['fade'][0]['shadow']), 'laid on once at the opacity');
	$in = $r['fade'][0]['of'][0] ?? array();
	pg_assert_same(array(1, array(8, 10, 0), 1), array($in['alpha'] ?? null, $in['shadow'] ?? null, $in['of'][0]['alpha'] ?? null), 'the shadow under an opaque layer');
	pg_assert_same(array(20, 20, 10, 40), $r['wipe'][0]['cut'], 'the wipe cuts what is laid on, shadow and all');
	pg_assert_same(null, $r['wipe'][0]['of'][0]['cut'], 'the shadow falls from the whole layer');
	pg_assert_same(array(4, 5, 0), $r['grow'][0]['shadow'], 'half the layer, half the shadow');
	pg_assert_same(0, $r['gone']);
}

// A layer turned by its animation keeps its shadow falling the same way, on
// the stage and in a layer with an inner light.
function test_image_editor_surface_turning_shadow()
{
	$r = image_editor_surface_node(
		'var l = layer("rect", { shadow: SH }), e = fake([l]), g = make("g"), d; e.motionNow = function () { return 500; }; e.motionEnd = function () { return 2000; }; g.appendChild(e.layerNode(l));'
		. 'var x0 = Number(g.querySelector("filter").getAttribute("x")); d = g.querySelector("feDropShadow");'
		. 'function now(rot) { e.motionGroup(g, l, still({ rot: rot })); return [round(d.getAttribute("dx")), round(d.getAttribute("dy"))]; }'
		. 'var r = { quarter: now(90), half: now(180), room: Number(g.querySelector("filter").getAttribute("x")) <= x0 - 10, back: now(0), area: Number(g.querySelector("filter").getAttribute("x")) === x0 };'
		. 'var lit = layer("rect", { shadow: SH, innerLight: { light: 50, shade: 50, size: 10, angle: 0 } }), c = make("canvas"), cg; c.width = c.height = 100; cg = c.getContext("2d"); cg.translate(50, 50); cg.rotate(Math.PI / 2); cg.translate(-50, -50); cg.filter = "none"; Object.defineProperty(Ctx.prototype, "filter", { value: "", writable: true });'
		. 'fake([lit]).lightPaint(cg, lit, function (to) { to.put("own"); }); r.lit = c.ops[0].of.filter(function (o) { return o.shadow; }).map(function (o) { return o.shadow.map(round); }); out(r);'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(array(0, -10), array(-10, 0)), array($r['quarter'], $r['half']), 'turned back in the layer\'s space');
	pg_assert_true($r['room'], 'room for the shadow on its new side');
	pg_assert_same(array(array(10, 0), true), array($r['back'], $r['area']), 'at rest as before');
	pg_assert_same(array(array(8, 0, -10)), $r['lit'], 'under an inner light too');
}

// A layer drawn on: its picture holds its opacity once and leaves the shadow
// that paintLayers() lays under it.
function test_image_editor_surface_drawn_on()
{
	$r = image_editor_surface_node(
		'var got = null; global.Image = function () {}; Object.defineProperty(Image.prototype, "src", { set: function () { this.onload(); } }); global.XMLSerializer = function () {}; XMLSerializer.prototype.serializeToString = function (n) { got = n; return ""; };'
		. 'Editor.layerTypes.svg = Editor.layerTypes.svg || {}; Editor.layerTypes.svg.node = function (l) { var n = make("path"); n.setAttribute("opacity", l.opacity); return n; }; Editor.layerTypes.svg.paint = function () {};'
		. 'M.groupMotionAt = function () { return still({ draw: 0.5 }); };'
		. '(async function () { var l = layer("svg", { shadow: SH, opacity: 0.4 }), e = fake([l]), ops; e.frameCuts = await e.frameCutsAt(500, 1); e.frameCuts.a.img.name = "cut"; ops = frame(e, 500);'
		. ' var deep = function (o) { return o.reduce(function (a, p) { return a.concat([p], deep(p.of || [])); }, []); }, all = deep(ops), cut = all.filter(function (o) { return o.name === "cut"; })[0];'
		. ' out({ drops: got.querySelectorAll("feDropShadow").length, own: got.querySelector("path").getAttribute("opacity"), laid: cut.alpha, above: all.filter(function (o) { return o.alpha < 1; }).length, shadows: all.filter(function (o) { return o.shadow; }).length }); }());'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(0, 1), array($r['drops'], $r['shadows']), 'one shadow');
	pg_assert_same(array('0.4', 1, 0), array($r['own'], $r['laid'], $r['above']), 'the opacity once');
}

// The texture of a moving layer moves with it in a frame, as on the stage;
// at rest its tile stays at the board's origin.
function test_image_editor_surface_moving_texture()
{
	$r = image_editor_surface_node(
		'plain("image"); var tile = []; Ctx.prototype.createPattern = function () { return { setTransform: function () {} }; }; Ctx.prototype.fillRect = function () { tile.push(this.st.m.map(round)); };'
		. 'function at(st) { tile = []; if (st) { M.groupMotionAt = function () { return still(st); }; } frame(fake([layer("image", { texture: GRAIN })]), st ? 500 : null); return tile; }'
		. 'out({ rest: at(null), moved: at({ x: 7, y: 5 }), turned: at({ rot: 90 }) });'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(array(1, 0, 0, 1, 0, 0)), $r['rest']);
	pg_assert_same(array(array(1, 0, 0, 1, 7, 5)), $r['moved'], 'goes with the layer');
	pg_assert_same(array(array(0, 1, -1, 0, 80, 0)), $r['turned'], 'turns about the layer\'s middle');
}

// On the stage a layer drawn on or typed keeps its texture, cut to what
// shows of it then.
function test_image_editor_surface_texture_stays()
{
	$r = image_editor_surface_node(
		'var l = layer("rect", { stroke: 4, texture: GRAIN }), e = fake([l]), g = make("g"), n; e.motionNow = function () { return 500; }; e.motionEnd = function () { return 2000; }; n = e.layerNode(l); g.appendChild(n); g.appendChild(e.textureNode(n, GRAIN));'
		. 'function now(st) { e.motionGroup(g, l, still(st)); var tx = g.childNodes.filter(function (c) { return c.is(".pgie-texture"); }), m = tx[0] ? tx[0].querySelector("mask") : null, p = m ? m.querySelector("path") : null, r = tx[0] ? tx[0].lastChild : null;'
		. ' return [g.childNodes.length, tx.length, p ? p.getAttribute("stroke-dashoffset") : "", r ? r.getAttribute("fill-opacity") : ""]; }'
		. 'out({ drawn: now({ draw: 0.25 }), later: now({ draw: 0.75 }), done: now({}), typed: now({ chars: 1 }) });'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(2, 1, '0.75', null), $r['drawn'], 'cut to the line so far, the texture itself not drawn on');
	pg_assert_same(array(2, 1, '0.25', null), $r['later']);
	pg_assert_same(array(2, 1, null, null), $r['done']);
	pg_assert_same(array(2, 1, null, null), $r['typed']);
}

// A shape with a fill and a line, under one opacity: painted opaque, laid on
// once, so the line does not show the fill through; at full opacity it is
// painted straight on.
function test_image_editor_surface_parts_under_one_opacity()
{
	$r = image_editor_surface_node(
		'function at(extra) { return frame(fake([layer("rect", Object.assign({ stroke: 6, line: "#000000" }, extra))]), null).map(function (o) { return [o.what, o.alpha, (o.of || []).map(function (p) { return p.what + p.alpha; })]; }); }'
		. 'out({ half: at({ opacity: 0.5 }), full: at({}) });'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(array('image', 0.5, array('fill1', 'stroke1'))), $r['half']);
	pg_assert_same(array(array('fill', 1, array()), array('stroke', 1, array())), $r['full']);
}

// A picture's colours (duotone, a filter) are its own: its inner light and
// an empty frame keep theirs, on the stage as in the file.
function test_image_editor_surface_colour_leaves_light()
{
	$r = image_editor_surface_node(
		'var duo = { filter: "mono" }, box = { vw: 100, vh: 100, d: "M0 0H100V100H0Z", pw: 10, ph: 10, zoom: 1, fx: 0, fy: 0 };'
		. 'function at(l) { var e = fake([l]), w = make("g"), pic, up = [], n; w.appendChild(e.layerNode(l)); pic = w.querySelector("image"); for (n = pic; n && (n !== w); n = n.parentNode) { if (/pgie-ladj/.test(n.getAttribute("filter") || "")) { up.push("colour"); } if (/pgie-lt/.test(n.getAttribute("filter") || "")) { up.push("light"); } } return [up, w.all().filter(function (c) { return /pgie-ladj/.test(c.getAttribute("filter") || ""); }).length]; }'
		. 'out({ lit: at(layer("image", Object.assign({ innerLight: { light: 50, shade: 50, size: 10, angle: 0 } }, duo))), frame: at(layer("frame", Object.assign({}, box, duo))), empty: at(layer("frame", Object.assign({}, box, duo, { src: "", pw: 0, ph: 0 }))) });'
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(array('colour', 'light'), 1), $r['lit'], 'coloured first, lit over it');
	pg_assert_same(array(array('colour'), 1), $r['frame']);
	pg_assert_same(0, $r['empty'][1], 'nothing to colour');
}
