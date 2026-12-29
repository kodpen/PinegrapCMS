<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Adjust on a canvas: which layers take it, the colour numbers of
 * a picture layer or a filled frame (Adjust's matrix and gamma, the filters
 * as their fixed values, no vignette and no sharpening), the same numbers on
 * the stage and on a save, a layer without the fields drawing as before, the
 * panel scoped to the selected picture and its one line with nothing to
 * adjust, and the server's drawing leaving such a layer to a browser (run
 * under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_canvas_adjust_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieadj');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The editor's parts on a small stand-in DOM: elements keep attributes,
// children, text and listeners; a canvas paints into a 1 x 1 pixel.
function image_editor_canvas_adjust_head()
{
	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.navigator = { platform: "Linux" }; global.Path2D = function () {};' . "\n"
		. 'var node = function (name) { var n = { localName: name, attrs: {}, childNodes: [], firstChild: null, on: {}, style: { setProperty: function () {} }, textContent: "", className: "",'
		. ' classList: { list: [], add: function (c) { this.list.push(c); }, remove: function () {}, toggle: function () {}, contains: function (c) { return this.list.indexOf(c) >= 0; } },'
		. ' setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return this.attrs[k]; }, removeAttribute: function (k) { delete this.attrs[k]; },'
		. ' addEventListener: function (k, fn) { this.on[k] = fn; }, querySelector: function () { return null; },'
		. ' querySelectorAll: function (name) { return [].concat.apply([], this.childNodes.map(function (c) { return ((c.localName === name) ? [c] : []).concat(c.querySelectorAll ? c.querySelectorAll(name) : []); })); },'
		. ' insertBefore: function (c) { this.childNodes.unshift(c); this.firstChild = c; return c; },'
		. ' appendChild: function (c) { this.childNodes.push(c); this.firstChild = this.childNodes[0]; return c; } };' . "\n"
		. ' if (name === "canvas") { n.getContext = function () { var px = new Uint8ClampedArray([200, 120, 40, 255]); return { drawImage: function () {}, '
		. ' getImageData: function () { return { data: new Uint8ClampedArray(px) }; }, putImageData: function (d) { n.pixel = Array.from(d.data); } }; }; }'
		. ' return n; };' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createElementNS: function (ns, name) { return node(name); },'
		. ' createElement: node, createTextNode: function (s) { var n = node("#text"); n.textContent = s; return n; } };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_crop', '_adjust', '_layers', '_sticker', '_area', '_svg', '_glyph', '_elements', '_frames', '_layercrop', '_layeradjust') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	return $head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var texts = function (n) { return [n.textContent].concat.apply(n.textContent ? [n.textContent] : [], n.childNodes.map(texts)).filter(Boolean); };' . "\n"
		. 'var find = function (n, fn) { if (fn(n)) { return n; } for (var i = 0; i < n.childNodes.length; i++) { var f = find(n.childNodes[i], fn); if (f) { return f; } } return null; };' . "\n"
		. 'var editor = function (layers, sel) { var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "photos", "crop", "adjust", "frame"] }; e.tool = "adjust"; e.ready = true;' . "\n"
		. ' Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. ' e.doc = { artboard: { width: 800, height: 600 }, layers: layers }; e.sel = sel; e.steps = 0; e.history = { key: null };' . "\n"
		. ' e.render = e.renderView = e.renderPanel = none;' . "\n"
		. ' e.change = function (fn) { this.steps++; var doc = M.clone(this.doc); fn(doc); this.doc = doc; };' . "\n"
		. ' e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. ' e.selected = function () { var self = this; return this.sel.map(function (id) { return self.layer(id); }).filter(Boolean); };' . "\n"
		. ' e.pictures = { "/a.jpg": { naturalWidth: 4, naturalHeight: 2, complete: true } }; return e; };' . "\n";
}

// Which layers take Adjust on a canvas, and their numbers: Adjust's own
// matrix and gamma, a filter's fixed values added, no vignette or
// sharpening, nothing for a layer without the fields.
function test_image_editor_canvas_adjust_numbers()
{
	$r = image_editor_canvas_adjust_node(
		'var pic = { type: "image", src: "/a.jpg", adjust: { brightness: 20, contrast: -10, gamma: 15 }, filter: "warm" };' . "\n"
		. 'var frame = { type: "frame", shape: "rect", src: "/a.jpg", adjust: { saturation: -40 } };' . "\n"
		. 'console.log(JSON.stringify({'
		. ' takes: [M.layerAdjustable(pic), M.layerAdjustable(frame), M.layerAdjustable({ type: "frame", shape: "circle" }), M.layerAdjustable({ type: "video" }),'
		. ' M.layerAdjustable({ type: "svg" }), M.layerAdjustable({ type: "text" }), M.layerAdjustable({ type: "image", locked: true }), M.layerAdjustable(null)],'
		. ' pic: M.layerColor(pic), doc: M.colorMatrix(M.colorValues({ adjust: pic.adjust, filter: "warm" })),'
		. ' frame: M.layerColor(frame), frameDoc: M.colorMatrix(M.colorValues({ adjust: frame.adjust })),'
		. ' sepia: M.layerColor({ type: "image", filter: "sepia" }), sepiaDoc: M.colorMatrix(M.colorValues({ filter: "sepia" })),'
		. ' plain: M.layerColor({ type: "image", src: "/a.jpg" }), zero: M.layerColor({ type: "image", adjust: { brightness: 0 }, filter: "none" }),'
		. ' looks: M.layerColor({ type: "image", adjust: { vignette: 80, sharpen: 60 } }), empty: M.layerColor({ type: "frame", adjust: { brightness: 50 } }),'
		. ' text: M.layerColor({ type: "text", adjust: { brightness: 50 } }) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(true, true, false, false, false, false, false, false), $r['takes'], 'a picture and a filled frame take Adjust; an empty frame, a video, an svg drawing, a text and a locked picture do not');
	pg_assert_same($r['doc'], $r['pic'], 'a picture layer\'s numbers are Adjust\'s, its filter added');
	pg_assert_same($r['frameDoc'], $r['frame'], 'a filled frame\'s too');
	pg_assert_same($r['sepiaDoc'], $r['sepia'], 'a filter alone is its fixed values');
	pg_assert_same(20, count($r['pic']['matrix']), 'feColorMatrix\'s twenty numbers');
	pg_assert_true($r['pic']['gamma'] < 1, 'with the gamma');
	pg_assert_same(null, $r['plain'], 'a layer without the fields changes nothing');
	pg_assert_same(null, $r['zero'], 'nor one set back to nothing');
	pg_assert_same(null, $r['looks'], 'no vignette and no sharpening on a layer');
	pg_assert_same(null, $r['empty'], 'an empty frame has no picture to colour');
	pg_assert_same(null, $r['text'], 'another layer kind has no colour step');
}

// The part is listed after the canvas crop, labelled, and the canvas
// profile's Photo item holds Adjust.
function test_image_editor_canvas_adjust_part()
{
	pg_assert_true(in_array('layeradjust', pg_image_editor_parts(), true), 'the part is listed');

	$strings = pg_image_editor_strings_layeradjust();

	pg_assert_true(isset($strings['layerAdjustNone']), 'the line is labelled');

	$bundles = pg_js_bundles();
	$files = $bundles['assets/js/pg_image_editor.min.js'];
	$at = array_search('assets/js/pg_image_editor_layeradjust.js', $files, true);

	pg_assert_true($at !== false, 'bundled');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_layercrop.js', $files, true), 'after the canvas crop');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_area.js', $files, true), 'after Adjust inside');
}

// The server's drawing knows no colour step on a picture: a layer with it
// waits for a browser, as a crop does.
function test_image_editor_canvas_adjust_server()
{
	$image = array('type' => 'image', 'src' => '/f/a.png', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10);
	$can = array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png', 'jpeg', 'webp'), 'paused' => 0, 'engine' => 'test');
	$file = function () {
		return PG_FUNCTIONS_DIR . '/assets/images/icon_notice.png';
	};
	$doc = function ($layer) {
		return array('artboard' => array('width' => 100, 'height' => 60, 'background' => '#ffffff'), 'layers' => array($layer));
	};

	pg_assert_same('', pg_image_draw_plan($doc($image), $can, $file)['error'], 'a plain picture is drawn by the server');
	pg_assert_same('picture', pg_image_draw_plan($doc(array('adjust' => array('brightness' => 20)) + $image), $can, $file)['error'], 'one with adjustments waits for a browser');
	pg_assert_same('picture', pg_image_draw_plan($doc(array('filter' => 'sepia') + $image), $can, $file)['error'], 'one with a filter too');
	pg_assert_same('picture', pg_image_draw_plan($doc(array('filter' => 'duotone', 'duo' => array('#1e1b4b', '#f9a8d4')) + $image), $can, $file)['error'], 'one with a duotone too');
}

// A duotone layer: M.layerColor() gives the document's duotone matrix to the
// stage's filter and to the save's paint, and the saved pixel is the pair's
// colour at the pixel's luma.
function test_image_editor_canvas_adjust_duotone()
{
	if (!function_exists('exec')) {
		return;
	}

	$r = image_editor_canvas_adjust_node(image_editor_canvas_adjust_head()
		. 'var pic = { id: "l1", type: "image", src: "/a.jpg", x: 10, y: 20, w: 400, h: 200, filter: "duotone", duo: ["#1e1b4b", "#f9a8d4"] };' . "\n"
		. 'var e = editor([pic], ["l1"]), c = M.layerColor(pic), got = [];' . "\n"
		. 'Editor.layerTypes.image.paint.call(e, { translate: none, rotate: none, scale: none, clip: none, drawImage: function (i) { got.push(i); } }, pic);' . "\n"
		. 'var g = e.layerNode(pic), f = g.childNodes[0];' . "\n"
		. 'console.log(JSON.stringify({ c: c, doc: M.colorMatrix(M.colorValues({ filter: "duotone", duo: pic.duo })), values: f.childNodes[0].attrs.values.split(" ").map(Number),'
		. ' gamma: Number(f.childNodes[1].childNodes[0].attrs.exponent), pixel: got[0].pixel, noPair: M.layerColor({ type: "image", src: "/a.jpg", filter: "duotone" }) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same($r['doc'], $r['c'], 'a duotone layer\'s numbers are the document\'s duotone');
	pg_assert_same($r['c']['matrix'], $r['values'], 'the stage\'s filter takes them');
	$span = (0xf9 - 0x1e) / 255;

	foreach (array(0 => 0.2126 * $span, 1 => 0.7152 * $span, 2 => 0.0722 * $span, 4 => 0x1e / 255) as $n => $value) {
		pg_assert_true(abs($r['values'][$n] - $value) < 1e-5, 'red row ' . $n . ': luma onto the pair (' . $r['values'][$n] . ')');
	}
	pg_assert_same(1, $r['gamma'], 'with no gamma');

	$luma = (0.2126 * 200 + 0.7152 * 120 + 0.0722 * 40) / 255;
	$expect = array();

	foreach (array(array(0x1e, 0xf9), array(0x1b, 0xa8), array(0x4b, 0xd4)) as $c) {
		$expect[] = (int) round($c[0] + $luma * ($c[1] - $c[0]));
	}

	pg_assert_same(array_merge($expect, array(255)), $r['pixel'], 'the saved pixel is dark + luma x (light - dark)');
	pg_assert_same(null, $r['noPair'], 'a duotone without its pair paints as before');
}

// On an editor: the stage puts a filter of its numbers on the
// layer's picture, a save paints the picture through the same numbers, a layer
// without the fields draws and paints as before; a frame the same way.
function test_image_editor_canvas_adjust_drawing()
{
	if (!function_exists('exec')) {
		return;
	}

	$r = image_editor_canvas_adjust_node(image_editor_canvas_adjust_head()
		. 'var pic = { id: "l1", type: "image", src: "/a.jpg", x: 10, y: 20, w: 400, h: 200, rot: 30, adjust: { brightness: 30, saturation: -50, gamma: 20 }, filter: "cool" };' . "\n"
		. 'var plain = { id: "l2", type: "image", src: "/a.jpg", x: 10, y: 20, w: 400, h: 200, rot: 30 };' . "\n"
		. 'var frame = Object.assign(M.cropLayer(pic, M.cropPhoto(pic), { x: 50, y: 20, w: 100, h: 100 }), { id: "l3" });' . "\n"
		. 'var e = editor([pic, plain, frame], ["l1"]), c = M.layerColor(pic), out = {};' . "\n"
		. 'var drawn = function (l, type) { var got = []; Editor.layerTypes[type].paint.call(e, { translate: none, rotate: none, scale: none, clip: none,'
		. ' drawImage: function (i, x, y, w, h) { got.push(i); } }, l); return got[0]; };' . "\n"
		. 'var g = e.layerNode(pic), f = g.childNodes[0];' . "\n"
		. 'out.stage = { wrap: g.localName, filter: g.childNodes[1].attrs.filter === "url(#" + f.attrs.id + ")", space: f.attrs["color-interpolation-filters"],'
		. ' values: f.childNodes[0].attrs.values.split(" ").map(Number), gamma: f.childNodes[1].childNodes.map(function (n) { return Number(n.attrs.exponent); }), inner: g.childNodes[1].localName };' . "\n"
		. 'var shown = { matrix: out.stage.values, gamma: out.stage.gamma[0] };' . "\n"
		. 'var saved = drawn(pic, "image");' . "\n"
		. 'out.save = { coloured: saved !== e.pictures["/a.jpg"], pixel: saved.pixel, expect: Array.from(M.applyColor(new Uint8ClampedArray([200, 120, 40, 255]), shown)), size: [saved.width, saved.height] };' . "\n"
		. 'out.matrix = [c.matrix, c.gamma];' . "\n"
		. 'out.plain = { stage: e.layerNode(plain).localName, attrs: e.layerNode(plain).attrs, save: drawn(plain, "image") === e.pictures["/a.jpg"] };' . "\n"
		. 'out.frame = { carried: [frame.type, frame.filter, frame.adjust.brightness], stage: e.layerNode(frame).querySelectorAll("image").map(function (n) { return !!n.attrs.filter; }), save: drawn(frame, "frame").pixel };' . "\n"
		. 'out.kept = e.layerColorKept.length;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('wrap' => 'g', 'filter' => true, 'space' => 'sRGB'), array_slice($r['stage'], 0, 3), 'the stage draws the picture with its sRGB filter, in a group beside it');
	pg_assert_same('image', $r['stage']['inner'], 'the picture as drawn before');
	pg_assert_same($r['matrix'][0], $r['stage']['values'], 'the filter\'s matrix is the layer\'s numbers');
	pg_assert_same(array($r['matrix'][1], $r['matrix'][1], $r['matrix'][1]), $r['stage']['gamma'], 'its gamma too');
	pg_assert_true($r['save']['coloured'], 'a save paints a coloured copy of the picture');
	pg_assert_same($r['save']['expect'], $r['save']['pixel'], 'through the numbers the stage shows');
	pg_assert_same(array(4, 2), $r['save']['size'], 'at the picture\'s own size');
	pg_assert_same('image', $r['plain']['stage'], 'a picture without the fields draws as before');
	pg_assert_same(array('href' => '/a.jpg', 'x' => '10', 'y' => '20', 'width' => '400', 'height' => '200', 'preserveAspectRatio' => 'none', 'transform' => 'rotate(30 210 120)'), $r['plain']['attrs'], 'with the same attributes');
	pg_assert_true($r['plain']['save'], 'and paints the loaded picture');
	pg_assert_same(array('frame', 'cool', 30), $r['frame']['carried'], 'a crop carries the numbers onto the frame');
	pg_assert_same(array(true), $r['frame']['stage'], 'the frame draws its picture with its filter');
	pg_assert_same($r['save']['expect'], $r['frame']['save'], 'and paints through the same numbers');
	pg_assert_same(1, $r['kept'], 'the coloured picture is made once for both');
}

// The panel (Adjust's labels are read when its part loads, so they
// show as their keys): Adjust's own for the selected picture, its sliders and
// filters writing the layer's fields (no vignette or sharpening); Reset
// and a filter set back to None leave no fields; one line with nothing to
// adjust; a press on a picture selects it.
function test_image_editor_canvas_adjust_panel()
{
	if (!function_exists('exec')) {
		return;
	}

	$r = image_editor_canvas_adjust_node(image_editor_canvas_adjust_head()
		. 'var pic = { id: "l1", type: "image", src: "/a.jpg", x: 0, y: 0, w: 400, h: 200 };' . "\n"
		. 'var e = editor([pic, { id: "l2", type: "text", text: "Hi", x: 0, y: 300, w: 100, h: 40 }], []), out = {}, body;' . "\n"
		. 'body = node("div"); Editor.panels.adjust.call(e, body); out.none = texts(body);' . "\n"
		. 'e.sel = ["l2"]; body = node("div"); Editor.panels.adjust.call(e, body); out.text = texts(body);' . "\n"
		. 'e.sel = ["l1"]; out.target = e.adjustTarget(e.doc) === e.doc.layers[0];' . "\n"
		. 'e.setAdjust("brightness", 25); e.setAdjust("contrast", -10); e.setAdjust("contrast", 0);' . "\n"
		. 'out.fields = [e.doc.layers[0].adjust, e.doc.adjust || null];' . "\n"
		. 'e.adjustMore = true; body = node("div"); Editor.panels.adjust.call(e, body); out.sliders = texts(body).filter(function (s) { return /^adj_/.test(s); });' . "\n"
		. 'var reset = find(body, function (n) { return n.textContent === "reset"; });' . "\n"
		. 'e.adjustTab = "filters"; body = node("div"); Editor.panels.adjust.call(e, body);' . "\n"
		. 'var tile = function (name) { var b = find(body, function (n) { return (n.localName === "button") && n.childNodes.some(function (c) { return c.textContent === "filter_" + name; }); }); b.on.click(); };' . "\n"
		. 'tile("sepia"); out.filter = e.doc.layers[0].filter; body = node("div"); Editor.panels.adjust.call(e, body); tile("none"); out.filterNone = ("filter" in e.doc.layers[0]);' . "\n"
		. 'reset.on.click(); out.reset = [("adjust" in e.doc.layers[0]), ("filter" in e.doc.layers[0])];' . "\n"
		. 'e.sel = []; e.toDoc = function () { return [50, 50]; }; Editor.pointers.adjust.down.call(e, { clientX: 0, clientY: 0 }); out.pressed = e.sel;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('[layerAdjustNone]'), $r['none'], 'with nothing selected the panel is one line');
	pg_assert_same(array('[layerAdjustNone]'), $r['text'], 'and with a layer that has no picture');
	pg_assert_true($r['target'], 'the sliders change the selected picture');
	pg_assert_same(array(array('brightness' => 25), null), $r['fields'], 'its own field, a value set back to 0 dropped, the document untouched');
	pg_assert_same(array('adj_brightness', 'adj_contrast', 'adj_saturation', 'adj_exposure', 'adj_temperature', 'adj_gamma'), $r['sliders'], 'the six colour sliders, no vignette or sharpening');
	pg_assert_same('sepia', $r['filter'], 'a filter tile sets the layer\'s filter');
	pg_assert_false($r['filterNone'], 'None leaves no field');
	pg_assert_same(array(false, false), $r['reset'], 'Reset leaves the layer as it was drawn before');
	pg_assert_same(array('l1'), $r['pressed'], 'a press on a picture in the mode selects it');
}

// A reopened canvas has no loaded picture yet: the Filters tab asks for it
// once and draws the panel again when it arrives (not the stage), only while
// the same layer is still picked under Filters; then the tiles are filled.
function test_image_editor_canvas_adjust_thumbs_load()
{
	if (!function_exists('exec')) {
		return;
	}

	$r = image_editor_canvas_adjust_node(image_editor_canvas_adjust_head()
		. 'var plain = document.createElement; document.createElement = function (name) { var n = plain(name); if (name === "canvas") { var g = n.getContext(); g.createImageData = function () { return { data: new Uint8ClampedArray(4) }; };'
		. ' n.getContext = function () { return g; }; n.toDataURL = function () { return "data:x"; }; } return n; };' . "\n"
		. 'var run = function (after, done) { var e = editor([{ id: "l1", type: "image", src: "/b.jpg", x: 0, y: 0, w: 400, h: 200 }, { id: "l2", type: "image", src: "/c.jpg", x: 0, y: 300, w: 40, h: 40 }], ["l1"]), res;' . "\n"
		. ' e.pictures = {}; e.adjustTab = "filters"; e.asked = []; e.panels = 0; e.renderPanel = function () { this.panels++; this.filterThumbs(); }; e.render = function () { throw new Error("stage painted"); };' . "\n"
		. ' e.picture = function (src) { var self = this; this.asked.push(src); if (!this.pictures[src]) { this.pictures[src] = new Promise(function (ok) { res = function () { self.pictures[src] = { naturalWidth: 4, naturalHeight: 2, complete: true }; ok(self.pictures[src]); }; }); } return Promise.resolve(this.pictures[src]); };' . "\n"
		. ' var first = e.filterThumbs(); e.filterThumbs(); after(e); if (res) { res(); } setTimeout(function () { done({ first: Object.keys(first).length, asked: e.asked, panels: e.panels, tiles: Object.keys(e.filterThumbs()).length }); }, 5); };' . "\n"
		. 'var out = {};' . "\n"
		. 'run(none, function (a) { out.same = a; run(function (e) { e.sel = ["l2"]; }, function (b) { out.other = b; run(function (e) { e.adjustTab = "adjust"; }, function (c) { out.tab = c; console.log(JSON.stringify(out)); }); }); });'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(0, $r['same']['first'], 'before the picture loads the tiles are empty');
	pg_assert_same(array('/b.jpg'), $r['same']['asked'], 'the tiles ask for the layer\'s picture once');
	pg_assert_same(1, $r['same']['panels'], 'its arrival draws the panel again once, not the stage');
	pg_assert_same(9, $r['same']['tiles'], 'then the nine tiles show the picture');
	pg_assert_same(0, $r['other']['panels'], 'another layer picked meanwhile: no redraw');
	pg_assert_same(0, $r['tab']['panels'], 'Adjustments open meanwhile: no redraw');
}

// The Duotone group under the filters on a picture layer: six ready pairs
// and Custom; a pair sets filter and duo, Custom adds the two colour
// controls, a colour sets its half, another filter and Reset take duo away.
function test_image_editor_canvas_adjust_duotone_panel()
{
	if (!function_exists('exec')) {
		return;
	}

	$r = image_editor_canvas_adjust_node(image_editor_canvas_adjust_head()
		. 'var e = editor([{ id: "l1", type: "image", src: "/a.jpg", x: 0, y: 0, w: 400, h: 200 }], ["l1"]), out = {}, body;' . "\n"
		. 'var panel = function () { body = node("div"); e.adjustTab = "filters"; Editor.panels.adjust.call(e, body); return body; };' . "\n"
		. 'var press = function (text) { find(panel(), function (n) { return (n.localName === "button") && n.childNodes.some(function (c) { return c.textContent === text; }); }).on.click(); };' . "\n"
		. 'out.tiles = texts(panel()).filter(function (s) { return /^duo/.test(s); });' . "\n"
		. 'press("duotone 2"); out.pair = [e.doc.layers[0].filter, e.doc.layers[0].duo]; out.on = texts(panel()).indexOf("duoDark") >= 0;' . "\n"
		. 'press("duoCustom"); out.custom = texts(panel()).filter(function (s) { return /^duo(Dark|Light)$/.test(s); });' . "\n"
		. 'e.duoColor(e.doc.layers[0].duo, 1, "x").childNodes[1].firstChild.firstChild.on.click(); out.light = e.doc.layers[0].duo;' . "\n"
		. 'press("filter_sepia"); out.sepia = [e.doc.layers[0].filter, "duo" in e.doc.layers[0]];' . "\n"
		. 'press("duotone 1"); var reset = find(panel(), function (n) { return n.textContent === "reset"; }); reset.on.click(); out.reset = ["filter" in e.doc.layers[0], "duo" in e.doc.layers[0]];' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('duotone', 'duotone 1', 'duotone 2', 'duotone 3', 'duotone 4', 'duotone 5', 'duotone 6', 'duoCustom'), $r['tiles'], 'the group\'s head, six ready pairs and Custom');
	pg_assert_same(array('duotone', array('#0f172a', '#fde047')), $r['pair'], 'a ready pair sets the layer\'s filter and duo');
	pg_assert_false($r['on'], 'a ready pair shows no colour controls');
	pg_assert_same(array('duoDark', 'duoLight'), $r['custom'], 'Custom shows Dark color and Light color');
	pg_assert_same('#0f172a', $r['light'][0], 'a colour of the light half keeps the dark one');
	pg_assert_same('#ffffff', $r['light'][1], 'and sets the light one');
	pg_assert_same(array('sepia', false), $r['sepia'], 'another filter takes the pair away');
	pg_assert_same(array(false, false), $r['reset'], 'Reset leaves no filter and no pair');
}
