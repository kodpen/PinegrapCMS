<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's photo frames: the frame shapes (the four own
 * ones and the element set's filled badges), a frame placed on the board, a
 * picture put in it, the photo's place inside (cover, zoom, moved within its
 * edges, a turned frame), emptied again, the save's pictures, and the frames
 * part on an editor (run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and the shipped elements file as F and
// answers its JSON; null without Node.
function image_editor_frames_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieframes');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var F = JSON.parse(require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/canvas/elements.json') . ', "utf8"));' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The shapes: circle, rounded square, arch and blob first, then the element
// set's filled badges but its circle; a stroked or other set's element and
// an unchecked list add nothing.
function test_image_editor_frame_shapes()
{
	$r = image_editor_frames_node(
		'var all = M.frameShapes(M.elementSets(F));'
		. 'console.log(JSON.stringify({ ids: all.map(function (s) { return s.id; }), first: all[0], labels: all.map(function (s) { return s.label; }),'
		. ' none: M.frameShapes(null).map(function (s) { return s.id; }),'
		. ' odd: M.frameShapes([{ id: "x", set: "badges", label: "elementX", w: 10, h: 10, d: "M0 0 Z", stroke: 2 }, { id: "y", set: "blobs", label: "elementY", w: 10, h: 10, d: "M0 0 Z", stroke: 0 }]).length }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('circle', 'rounded', 'arch', 'blob', 'badge-seal', 'badge-burst', 'badge-shield', 'badge-hexagon', 'badge-rosette'), $r['ids'], 'own shapes, then the filled badges but the circle');
	pg_assert_same(array('circle', 'rounded', 'arch', 'blob'), $r['none'], 'the own four with no elements file');
	pg_assert_same(4, $r['odd'], 'a stroked badge or a blob element is no frame');
	pg_assert_same(array('id', 'label', 'w', 'h', 'd'), array_keys($r['first']), 'a shape is an id, a label and a path in its box');

	$strings = pg_image_editor_strings_frames() + pg_image_editor_strings_elements();

	foreach ($r['labels'] as $label) {
		pg_assert_true(isset($strings[$label]), $label . ' is labelled');
	}
}

// A placed frame: the one frame layer type, the shape's path and box, fitted
// into a share of the board about the point given, empty.
function test_image_editor_frame_layer()
{
	$r = image_editor_frames_node(
		'var arch = M.frameShapes([])[2];'
		. 'console.log(JSON.stringify({ l: M.frameLayer(arch, { x: 0, y: 0, w: 1000, h: 500 }, [500, 250]), arch: arch }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$l = $r['l'];
	pg_assert_same(array('type' => 'frame', 'shape' => 'arch', 'd' => $r['arch']['d'], 'vw' => $r['arch']['w'], 'vh' => $r['arch']['h']),
		array('type' => $l['type'], 'shape' => $l['shape'], 'd' => $l['d'], 'vw' => $l['vw'], 'vh' => $l['vh']), 'the shape is kept in the layer');
	pg_assert_true(abs($l['h'] - 225) < 1e-9, 'its height is the board\'s share');
	pg_assert_true(abs($l['w'] / $l['h'] - $r['arch']['w'] / $r['arch']['h']) < 1e-9, 'the shape\'s proportions');
	pg_assert_true(abs($l['x'] + $l['w'] / 2 - 500) < 1e-9 && abs($l['y'] + $l['h'] / 2 - 250) < 1e-9, 'its middle on the point');
	pg_assert_same(array(0, 1), array($l['rot'], $l['opacity']), 'upright, opaque');
	pg_assert_false(isset($l['src']), 'empty');
}

// A picture put in a frame covers it, centred; zoom grows it from the
// middle; a move stays within the photo's edges, along the frame's own
// axes when it is turned; emptied, the frame keeps its place.
function test_image_editor_frame_fit_move_zoom()
{
	$r = image_editor_frames_node(
		'var f = { id: "l1", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 100, y: 50, w: 200, h: 200, rot: 0, opacity: 1, fileName: "old.png" };'
		. 'var a = M.frameFill(f, { src: "/a.jpg", w: 800, h: 400, fileId: 7 }), b = M.frameFill(f, { src: "data:image/png;base64,AA", w: 100, h: 300, fileName: "p.png" });'
		. 'var right = Object.assign({}, a, M.frameMove(a, 50, 0)), far = Object.assign({}, a, M.frameMove(a, 500, 30));'
		. 'var turned = Object.assign({}, a, { rot: 90 }), down = M.frameMove(turned, 0, 50);'
		. 'var zoom = Object.assign({}, a, M.frameZoom(a, 2)), big = M.frameZoom(a, 9), small = M.frameZoom(a, 0.2);'
		. 'console.log(JSON.stringify({ a: a, b: b, fitA: M.frameFit(a), fitB: M.frameFit(b), empty: M.frameFit(f), right: M.frameFit(right), far: far.fx, farY: far.fy,'
		. ' down: down, zoom: M.frameFit(zoom), big: big, small: small, clear: M.frameClear(a), still: M.frameMove(b, 0, 40), range: M.FRAME_ZOOM }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('/a.jpg', 800, 400, 1, 0, 0, 7), array($r['a']['src'], $r['a']['pw'], $r['a']['ph'], $r['a']['zoom'], $r['a']['fx'], $r['a']['fy'], $r['a']['fileId']), 'a file picture, its size, centred');
	pg_assert_false(isset($r['a']['fileName']), 'a file picture drops a name from this computer');
	pg_assert_same(array('p.png', false), array($r['b']['fileName'], isset($r['b']['fileId'])), 'a picture from this computer is named');
	pg_assert_same(array('x' => 0, 'y' => 50, 'w' => 400, 'h' => 200), $r['fitA'], 'a wide picture covers the frame by its height, centred');
	pg_assert_same(array('x' => 100, 'y' => -150, 'w' => 200, 'h' => 600), $r['fitB'], 'a tall one by its width');
	pg_assert_same(null, $r['empty'], 'an empty frame has no photo');
	pg_assert_same(50, $r['right']['x'], 'moved right by 50');
	pg_assert_same(array(1, 0), array($r['far'], $r['farY']), 'never past its edge, nor across a side it covers exactly');
	pg_assert_same(array('fx' => 0.5, 'fy' => 0), $r['down'], 'a turned frame moves along its own axes');
	pg_assert_same(array('x' => -200, 'y' => -50, 'w' => 800, 'h' => 400), $r['zoom'], 'zoomed about the middle');
	pg_assert_same(array('zoom' => 8), $r['big'], 'zoom at most eight');
	pg_assert_same(array('zoom' => 1), $r['small'], 'never under covering the frame');
	pg_assert_same(array(1, 8), $r['range'], 'the zoom range');
	pg_assert_same(array('fx' => 0, 'fy' => 0.2), $r['still'], 'a fraction of the room it has');

	$clear = $r['clear'];
	pg_assert_false(isset($clear['src']) || isset($clear['pw']) || isset($clear['zoom']) || isset($clear['fileId']) || isset($clear['fx']), 'emptied');
	pg_assert_same(array(100, 50, 200, 200, 'circle'), array($clear['x'], $clear['y'], $clear['w'], $clear['h'], $clear['shape']), 'in its place');
}

// A save into Files sends a frame's picture from this computer, as a
// picture layer's, and points the frame at the file it was kept as.
function test_image_editor_frame_save_pictures()
{
	$r = image_editor_frames_node(
		'var doc = { layers: [{ id: "l1", type: "frame", src: "data:image/jpeg;base64,AA", fileName: "a.jpg" }, { id: "l2", type: "frame", src: "/x.png", fileId: 3 }, { id: "l3", type: "frame" }] };'
		. 'var list = M.animPictures(doc); M.picturesTaken(doc, { l1: { id: 9, url: "/a.jpg" } });'
		. 'console.log(JSON.stringify({ list: list, l1: doc.layers[0] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('id' => 'l1', 'data' => 'data:image/jpeg;base64,AA', 'name' => 'a.jpg')), $r['list'], 'only the picture with no file yet');
	pg_assert_same(array('id' => 'l1', 'type' => 'frame', 'src' => '/a.jpg', 'fileId' => 9), $r['l1'], 'pointed at its file');
}

// The part is listed and bundled after the elements, its labels there.
function test_image_editor_frames_part()
{
	pg_assert_true(in_array('frames', pg_image_editor_parts(), true), 'the part is listed');

	$strings = pg_image_editor_strings_frames();

	foreach (array('elementSet_frames', 'framePicture', 'frameChoose', 'frameMove', 'frameMoving', 'frameZoom', 'frameRemove', 'frameError', 'frameCircle', 'frameRounded', 'frameArch', 'frameBlob') as $key) {
		pg_assert_true(isset($strings[$key]), $key . ' is labelled');
	}

	$bundles = pg_js_bundles();
	$files = $bundles['assets/js/pg_image_editor.min.js'];
	$at = array_search('assets/js/pg_image_editor_frames.js', $files, true);

	pg_assert_true($at !== false, 'bundled');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_elements.js', $files, true), 'after the elements');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_starts.js', $files, true), 'after the "Your picture" box');
}

// On an editor: a tile press puts an empty frame, selected, in one step; a
// picture from Files picked for it fills it; a double press enters the
// photo's moving, a drag moves the photo in one step, the zoom slider's
// value zooms it, Escape ends; a picture dropped on a frame fills it.
function test_image_editor_frames_editor()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_frames_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["sticker"], mini: false }; e.tool = "select";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.doc = M.newDocument({ blank: { width: 1000, height: 500 } }); e.doc.layers = [];' . "\n"
		. 'e.sel = []; e.steps = 0; e.history = { key: null }; e.render = e.renderView = e.renderPanel = none; e.view = { k: 1 };' . "\n"
		. 'e.change = function (fn, key) { if (!key || key !== this.history.key) { this.steps++; } this.history.key = key || null; fn(this.doc); };' . "\n"
		. 'e.select = function (ids) { this.sel = ids; }; e.stickerCentre = function () { return [500, 250]; };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'e.picture = function (src) { return Promise.resolve({ naturalWidth: 800, naturalHeight: 400, src: src }); };' . "\n"
		. 'e.toDoc = function (x, y) { return [x, y]; }; e.stage = { setPointerCapture: none };' . "\n"
		. 'var out = {};' . "\n"
		. 'e.addFrame(M.frameShapes([])[0]); var l = e.doc.layers[0];' . "\n"
		. 'out.add = { steps: e.steps, sel: e.sel, type: l.type, name: l.name, empty: !l.src };' . "\n"
		. 'e.sheetOpen = false; e.layersOpen = true; e.framePick(l.id); out.pick = [e.tool, e.frameTarget, e.sheetOpen, e.layersOpen];' . "\n"
		. 'e.addFilePicture({ id: 5, url: "/f.jpg", name: "f.jpg" });' . "\n"
		. 'setTimeout(function () {' . "\n"
		. '  l = e.doc.layers[0]; out.fill = { steps: e.steps, src: l.src, fileId: l.fileId, pw: l.pw, count: e.doc.layers.length, target: e.frameTarget };' . "\n"
		. '  e.tool = "select"; var c = [l.x + l.w / 2, l.y + l.h / 2];' . "\n"
		. '  out.edit = Editor.layerTypes.frame.edit.call(e, l) !== false && e.frameEdit === l.id;' . "\n"
		. '  var ev = function (x, y) { return { clientX: x, clientY: y, pointerId: 1, preventDefault: none, type: "pointerup" }; };' . "\n"
		. '  var before = e.steps; Editor.pointers.select.down.call(e, ev(c[0], c[1])); Editor.pointers.select.move.call(e, ev(c[0] + 10, c[1])); Editor.pointers.select.move.call(e, ev(c[0] + 20, c[1])); Editor.pointers.select.up.call(e, ev(c[0] + 20, c[1]));' . "\n"
		. '  out.move = { steps: e.steps - before, fx: e.doc.layers[0].fx, x: l.x };' . "\n"
		. '  e.frameZoomTo(l.id, 2); out.zoom = e.doc.layers[0].zoom;' . "\n"
		. '  out.esc = Editor.escapes.some(function (fn) { return fn.call(e); }) && !e.frameEdit;' . "\n"
		. '  e.doc.layers.push({ id: "l9", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 0, y: 0, w: 100, h: 100, rot: 0, opacity: 1 });' . "\n"
		. '  e.frameDropAt(50, 50); global.FileReader = function () { var r = this; r.readAsDataURL = function () { r.result = "data:image/png;base64,AA"; r.onload(); }; };' . "\n"
		. '  e.addPicture({ name: "drop.png", type: "image/png" });' . "\n"
		. '  setTimeout(function () { var d = e.doc.layers[1]; out.drop = { src: d.src, name: d.fileName, pw: d.pw, count: e.doc.layers.length }; console.log(JSON.stringify(out)); }, 20);' . "\n"
		. '}, 20);'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('steps' => 1, 'sel' => array('l0'), 'type' => 'frame', 'name' => '[frameCircle]', 'empty' => true), $r['add'], 'an empty frame, named, selected, one step');
	pg_assert_same(array('image', 'l0', true, false), $r['pick'], 'Choose a picture opens the Image panel with Picture from Files, though the rail has no Image, and shows it on a phone');
	pg_assert_same(array('steps' => 2, 'src' => '/f.jpg', 'fileId' => 5, 'pw' => 800, 'count' => 1, 'target' => null), $r['fill'], 'the file fills the frame in one step');
	pg_assert_true($r['edit'], 'a double press on a filled frame moves its photo');
	pg_assert_same(1, $r['move']['steps'], 'a drag is one step');
	pg_assert_true($r['move']['fx'] > 0, 'the photo moved right');
	pg_assert_same(2, $r['zoom'], 'zoomed');
	pg_assert_true($r['esc'], 'Escape ends the moving');
	pg_assert_same(array('src' => 'data:image/png;base64,AA', 'name' => 'drop.png', 'pw' => 800, 'count' => 2), $r['drop'], 'a picture dropped on a frame fills it');
}

// A fake SVG document: enough of createElementNS for the stage's layers.
function image_editor_frames_dom()
{
	return 'global.document = { activeElement: null, addEventListener: function () {}, createElementNS: function (ns, name) {'
		. ' var n = { localName: name, attrs: {}, childNodes: [], firstChild: null,'
		. ' setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return this.attrs[k]; },'
		. ' appendChild: function (c) { this.childNodes.push(c); this.firstChild = this.childNodes[0]; return c; },'
		. ' removeChild: function (c) { this.childNodes.splice(this.childNodes.indexOf(c), 1); this.firstChild = this.childNodes[0] || null; return c; } };'
		. ' return n; } };' . "\n";
}

// While "Move the photo" is on, the faint rest of the photo shows round the
// frame on the stage only: an SVG save or a scene's thumbnail drawn then
// (layerNode() outside the stage's drawing) holds the photo cut to the
// shape alone.
function test_image_editor_frames_faint_photo_stage_only()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.navigator = { platform: "Linux" };' . "\n" . image_editor_frames_dom()
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_frames_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor;' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["sticker", "image"] }; e.tool = "select";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var l = { id: "l0", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 0, y: 0, w: 100, h: 100, rot: 0, opacity: 1, src: "/p.jpg", pw: 200, ph: 100, zoom: 1, fx: 0, fy: 0 };' . "\n"
		. 'e.doc = { layers: [l] }; e.frameEdit = "l0"; e.layersDirty = true; e.layersSvg = document.createElementNS("", "svg");' . "\n"
		. 'var images = function (n) { return (n.localName === "image" ? 1 : 0) + n.childNodes.reduce(function (s, c) { return s + images(c); }, 0); };' . "\n"
		. 'Editor.views.filter(function (fn) { return fn === Editor.prototype.renderLayers; })[0].call(e); var stage = images(e.layersSvg);' . "\n"
		. 'var saved = images(e.layerNode(l));' . "\n"
		. 'console.log(JSON.stringify({ stage: stage, saved: saved }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(2, $r['stage'], 'the stage shows the faint photo and the cut one');
	pg_assert_same(1, $r['saved'], 'a drawing outside the stage holds the cut photo only');
}

// One picking at a time: Choose a picture for a frame after one for a
// "Your picture" box (or the other way round) ends the first, so the next
// picture does not replace the box nobody is picking for any more.
function test_image_editor_frames_one_picking()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_artboard', '_svg', '_glyph', '_elements', '_starts', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_frames_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["sticker", "image"] }; e.tool = "select";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.doc = { layers: [{ id: "s1", type: "svg", kind: "g", slot: true, markup: "<g/>", x: 0, y: 0, w: 100, h: 100 },'
		. ' { id: "f1", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 200, y: 0, w: 100, h: 100, rot: 0, opacity: 1 }] };' . "\n"
		. 'e.sel = []; e.history = { key: null }; e.render = e.renderView = e.renderPanel = none;' . "\n"
		. 'e.change = function (fn) { fn(this.doc); }; e.select = function (ids) { this.sel = ids; };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'e.picture = function (src) { return Promise.resolve({ naturalWidth: 800, naturalHeight: 400, src: src }); };' . "\n"
		. 'var added = 0, filled = 0; Editor.prototype.addLayers = function () { added++; }; e.slotFill = function () { filled++; }; e.showMessage = none; e.viewRect = function () { return { x: 0, y: 0, w: 1000, h: 500 }; }; e.stickerCentre = function () { return [500, 250]; };' . "\n"
		. 'var out = {};' . "\n"
		. 'e.slotPick("s1"); e.tool = "sticker"; e.framePick("f1"); out.afterFrame = [e.slotTarget, e.frameTarget];' . "\n"
		. 'e.addFilePicture({ id: 5, url: "/f.jpg", name: "f.jpg" });' . "\n"
		. 'e.addFilePicture({ id: 6, url: "/g.jpg", name: "g.jpg" });' . "\n"
		. 'setTimeout(function () {' . "\n"
		. '  out.slot = filled; out.frame = e.doc.layers[1].fileId; out.added = added;' . "\n"
		. '  e.framePick("f1"); e.slotPick("s1"); out.afterSlot = [e.slotTarget, e.frameTarget];' . "\n"
		. '  console.log(JSON.stringify(out));' . "\n"
		. '}, 20);'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(null, 'f1'), $r['afterFrame'], 'picking for the frame ends the box\'s picking');
	pg_assert_same(5, $r['frame'], 'the first picture fills the frame');
	pg_assert_same(0, $r['slot'], 'the box nobody picks for stays a box');
	pg_assert_same(1, $r['added'], 'the next picture is added as a layer');
	pg_assert_same(array('s1', null), $r['afterSlot'], 'picking for the box ends the frame\'s picking');
}

// A picture from Files dragged from the side panel onto a frame fills the
// frame, as a file dropped there does, instead of lying over it as a new
// layer; dropped beside the frame it is a layer at the drop point.
function test_image_editor_frames_tile_dropped_on_frame()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_artboard', '_svg', '_glyph', '_elements', '_starts', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_frames_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["sticker", "image"] }; e.tool = "image";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.doc = { layers: [{ id: "f1", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 200, y: 0, w: 100, h: 100, rot: 0, opacity: 1 }] };' . "\n"
		. 'e.sel = []; e.history = { key: null }; e.render = e.renderView = e.renderPanel = none;' . "\n"
		. 'e.change = function (fn) { fn(this.doc); }; e.select = function (ids) { this.sel = ids; };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'e.picture = function (src) { return Promise.resolve({ naturalWidth: 800, naturalHeight: 400, src: src }); };' . "\n"
		. 'var drops = []; Editor.prototype.addLayers = function (list, off, drop) { drops.push(drop || null); }; e.showMessage = none;' . "\n"
		. 'e.viewRect = function () { return { x: 0, y: 0, w: 1000, h: 500 }; }; e.stickerCentre = function () { return [500, 250]; };' . "\n"
		. 'e.dropPlace = function (spot, w, h) { return { x: spot.at[0] - w / 2, y: spot.at[1] - h / 2 }; };' . "\n"
		. 'var out = {};' . "\n"
		. 'e.tileDrop = { at: [250, 50] }; e.addFilePicture({ id: 5, url: "/f.jpg", name: "f.jpg" }); out.left = e.tileDrop;' . "\n"
		. 'setTimeout(function () {' . "\n"
		. '  out.frame = e.doc.layers[0].fileId || null; out.added = drops.length;' . "\n"
		. '  e.tileDrop = { at: [600, 300] }; e.addFilePicture({ id: 6, url: "/g.jpg", name: "g.jpg" });' . "\n"
		. '  setTimeout(function () { out.beside = drops; out.still = e.doc.layers[0].fileId || null; console.log(JSON.stringify(out)); }, 20);' . "\n"
		. '}, 20);'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(5, $r['frame'], 'the tile dropped on the frame fills it');
	pg_assert_same(0, $r['added'], 'no layer over the frame');
	pg_assert_same(null, $r['left'], 'the drop point is taken, none left for the next add');
	pg_assert_same(array(array('at' => array(600, 300))), $r['beside'], 'beside the frame: a layer at the drop point');
	pg_assert_same(5, $r['still'], 'the frame keeps its picture');
}

// A free photo dragged from the side panel onto a frame fills it
// with the photo and its credit, in one change; dropped beside the frame, or
// on one deleted while the photo loads, it is a layer at the drop point, and a
// press with the frame only selected adds a layer, as a site picture's does.
// The credit leaves the frame with its photo.
function test_image_editor_frames_free_photo_dropped_on_frame()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_artboard', '_svg', '_glyph', '_elements', '_starts', '_frames', '_openverse') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_frames_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'window.fetch = function () { return Promise.resolve({ ok: true, headers: { get: function () { return "image/jpeg"; } }, blob: function () { return Promise.resolve({ type: "image/jpeg" }); } }); };' . "\n"
		. 'var frame = function () { return { id: "f1", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 200, y: 0, w: 100, h: 100, rot: 0, opacity: 1 }; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["photos", "sticker", "image"] }; e.tool = "photos";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var changes = 0, drops = [], said = 0;' . "\n"
		. 'e.doc = { layers: [frame()] }; e.sel = []; e.history = { key: null }; e.render = e.renderView = e.renderPanel = none;' . "\n"
		. 'e.change = function (fn) { changes++; fn(this.doc); }; e.select = function (ids) { this.sel = ids; };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'e.readPicture = function () { return Promise.resolve({ src: "data:image/jpeg;base64,AA", w: 800, h: 400 }); };' . "\n"
		. 'e.picture = function (src) { return Promise.resolve({ naturalWidth: 800, naturalHeight: 400, src: src }); };' . "\n"
		. 'e.addLayers = function (list, off, drop) { drops.push([list[0].type, drop || null]); }; e.showMessage = function () { said++; };' . "\n"
		. 'e.viewRect = function () { return { x: 0, y: 0, w: 1000, h: 500 }; };' . "\n"
		. 'var info = M.openverseRecord({ id: "4bc43a04-ef46-4544-a0c1-63c63f56e276", title: "Fern", creator: "Ada", license: "cc0", page: "https://example.org/1", thumb: "https://example.org/t.jpg", keep: "copy", width: 800, height: 400 });' . "\n"
		. 'var out = {}, wait = function () { return new Promise(function (r) { setTimeout(r, 10); }); };' . "\n"
		. 'e.tileDrop = { at: [250, 50] }; var p = e.placeOpenverse(info); out.left = e.tileDrop;' . "\n"
		. 'p.then(function () {' . "\n"
		. '  out.settled = !!e.doc.layers[0].src; out.filled = M.clone(e.doc.layers[0]); out.shown = M.openverseCredit(e.doc.layers[0]); out.added = drops.length; out.changes = changes; out.sel = e.sel;' . "\n"
		. '  e.tileDrop = { at: [600, 300] }; return e.placeOpenverse(info);' . "\n"
		. '}).then(function () { return e.placeOpenverse(info); }).then(function () {' . "\n"
		. '  e.tileDrop = { at: [250, 50] }; var gone = e.placeOpenverse(info); e.doc.layers = []; return gone;' . "\n"
		. '}).then(function () {' . "\n"
		. '  out.drops = drops; e.doc.layers = [Object.assign(frame(), out.filled)]; e.frameFillFrom("f1", "/site.jpg", { fileId: 5 }); return wait();' . "\n"
		. '}).then(function () {' . "\n"
		. '  out.replaced = e.doc.layers[0]; e.doc.layers = [Object.assign(frame(), out.filled)]; e.frameRemove("f1"); out.emptied = e.doc.layers[0]; out.said = said;' . "\n"
		. '  console.log(JSON.stringify(out));' . "\n"
		. '});'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['settled'], 'the promise settles once the frame is filled');
	pg_assert_same(0, $r['added'], 'no layer over the frame');
	pg_assert_same(1, $r['changes'], 'one undo step');
	pg_assert_same(array('f1'), $r['sel'], 'the frame is selected');
	pg_assert_same(null, $r['left'], 'the drop point is taken');
	pg_assert_same('data:image/jpeg;base64,AA', $r['filled']['src'] ?? null);
	pg_assert_same('Fern', $r['filled']['fileName'] ?? null, 'the save names the file by the photo');
	pg_assert_same('Fern', $r['filled']['alt'] ?? null);
	pg_assert_same('Ada', $r['shown']['creator'] ?? null, 'the frame\'s panel shows the credit');
	pg_assert_same('https://example.org/1', $r['shown']['page'] ?? null);
	pg_assert_same(array(
		array('image', array('at' => array(600, 300))),
		array('image', null),
		array('image', array('at' => array(250, 50))),
	), $r['drops'], 'beside the frame, a press, and a frame deleted meanwhile: a layer');
	pg_assert_same(5, $r['replaced']['fileId'] ?? null);
	pg_assert_false(isset($r['replaced']['credit']) || isset($r['replaced']['alt']), 'another picture does not carry the credit');
	pg_assert_false(isset($r['emptied']['credit']) || isset($r['emptied']['alt']), 'an emptied frame has no credit');
	pg_assert_same(0, $r['said'], 'nothing is refused');
}

// "Move the photo" through the stage's own pointer handlers (onDown(),
// onMove(), onUp() of the core), as a mouse drags it: the photo follows the
// drag in one undo step and the drag ends with the button.
function test_image_editor_frames_photo_moves_through_the_stage()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_frames_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["sticker"], mini: false }; e.tool = "select";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var l = { id: "l0", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 0, y: 0, w: 100, h: 100, rot: 0, opacity: 1, src: "/p.jpg", pw: 200, ph: 100, zoom: 1, fx: 0, fy: 0 };' . "\n"
		. 'e.doc = { layers: [l] }; e.sel = ["l0"]; e.steps = 0; e.history = { key: null }; e.render = e.renderView = e.renderPanel = none;' . "\n"
		. 'e.pointers = {}; e.ready = true; e.view = { k: 1, x: 0, y: 0 }; e.stage = { setPointerCapture: none };' . "\n"
		. 'e.cropping = function () { return false; }; e.onTap = none; e.holdSelectKey = none;' . "\n"
		. 'e.change = function (fn, key) { if (!key || key !== this.history.key) { this.steps++; } this.history.key = key || null; fn(this.doc); };' . "\n"
		. 'e.select = function (ids) { this.sel = ids; };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (o) { return o.id === id; })[0] || null; };' . "\n"
		. 'e.toDoc = function (x, y) { return [x, y]; };' . "\n"
		. 'var ev = function (type, x, y) { return { type: type, clientX: x, clientY: y, button: 0, pointerId: 1, pointerType: "mouse", shiftKey: false, altKey: false, ctrlKey: false, metaKey: false, target: {}, preventDefault: none }; };' . "\n"
		. 'e.frameEditStart("l0");' . "\n"
		. 'e.onDown(ev("pointerdown", 50, 50)); e.onMove(ev("pointermove", 60, 50)); e.onMove(ev("pointermove", 70, 50)); e.onUp(ev("pointerup", 70, 50));' . "\n"
		. 'var fx = e.doc.layers[0].fx, steps = e.steps, after = !!(e.drag || e.frameDrag);' . "\n"
		. 'e.onMove(ev("pointermove", 90, 50));' . "\n"
		. 'console.log(JSON.stringify({ fx: fx, steps: steps, after: after, still: e.doc.layers[0].fx === fx, editing: e.frameEdit }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['fx'] > 0, 'the photo followed the drag');
	pg_assert_same(1, $r['steps'], 'one undo step');
	pg_assert_false($r['after'], 'the drag ended with the button');
	pg_assert_true($r['still'], 'a move after it changes nothing');
	pg_assert_same('l0', $r['editing'], 'the moving goes on');
}

// With a caller's own save (the Workspace), where Files cannot be listed, a
// frame is still filled from this computer: its panel's Choose a picture and
// Replace picture and a double press open the Image tool, whose "Choose an
// image from this computer" fills it. Before, only a drop filled it, which a
// touch screen cannot make.
function test_image_editor_frames_choose_without_files()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.navigator = { platform: "Linux" };' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createTextNode: function (s) { return { text: s, kids: [] }; },'
		. ' createElementNS: function () { return { setAttribute: function () {}, appendChild: function () {} }; }, createElement: function (tag) {'
		. ' return { tag: tag, kids: [], on: {}, style: { setProperty: function () {} }, classList: { add: function () {}, toggle: function () {} }, setAttribute: function () {}, appendChild: function (c) { this.kids.push(c); },'
		. ' addEventListener: function (type, fn) { this.on[type] = fn; } }; } };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_frames_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'window.pgImageEditorConfig = { api: "/api" };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["sticker", "image"], mini: false }; e.tool = "select"; e.saveMode = "callback";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var empty = { id: "f1", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 0, y: 0, w: 100, h: 100, rot: 0, opacity: 1 };' . "\n"
		. 'var full = { id: "f2", type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 200, y: 0, w: 100, h: 100, rot: 0, opacity: 1, src: "/p.jpg", pw: 200, ph: 100, zoom: 1, fx: 0, fy: 0 };' . "\n"
		. 'e.doc = { layers: [empty, full] }; e.sel = []; e.history = { key: null }; e.render = e.renderView = e.renderPanel = none;' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (o) { return o.id === id; })[0] || null; }; e.select = function (ids) { this.sel = ids; };' . "\n"
		. 'var words = function (n) { return (n.text || n.textContent || "") + " " + (n.kids || []).map(words).join(" "); };' . "\n"
		. 'var body = document.createElement("div"); e.framePanel(body, empty); var emptyPanel = words(body);' . "\n"
		. 'body = document.createElement("div"); e.framePanel(body, full); var fullPanel = words(body);' . "\n"
		. 'Editor.layerTypes.frame.edit.call(e, empty);' . "\n"
		. 'console.log(JSON.stringify({ choose: emptyPanel.indexOf("frameChoose") >= 0, replace: fullPanel.indexOf("frameReplace") >= 0, tool: e.tool, target: e.frameTarget }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['choose'], 'an empty frame offers Choose a picture');
	pg_assert_true($r['replace'], 'a filled one offers Replace picture');
	pg_assert_same('image', $r['tool'], 'a double press opens the Image tool');
	pg_assert_same('f1', $r['target'], 'for that frame');
}

// The empty frames a save would draw: not a filled, a hidden or an outside
// one; by scene, the open scene alone for a download. A photo's frames are
// held to its crop. Taking them out tidies their groups and lets what is
// attached to them go, and leaves the filled ones.
function test_image_editor_frames_empty_model()
{
	$r = image_editor_frames_node(
		'var f = function (id, more) { return Object.assign({ id: id, type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 100, y: 100, w: 100, h: 100, rot: 0, opacity: 1 }, more); };'
		. 'var full = { src: "/p.jpg", pw: 200, ph: 100 }, flat = function (a) { return a.map(function (s) { return s.id + ":" + s.ids.join(","); }).join(" "); };'
		. 'var doc = M.newDocument({ blank: { width: 1000, height: 500 } }), out = {};'
		. 'doc.layers = [f("a"), f("b", full), f("c", { hidden: true }), f("d", { x: 1000 }), f("e", { locked: true })]; out.one = flat(M.framesEmpty(doc));'
		. 'var photo = M.newDocument({ fileId: 1, width: 1000, height: 500 }); photo.geometry.crop = { x: 400, y: 0, w: 300, h: 300 }; photo.layers = [f("in", { x: 450 }), f("cut")]; out.crop = flat(M.framesEmpty(photo));'
		. 'doc.scenes = [{ id: "s1", name: "Front", layers: [f("g1", { grp: ["g"], layout: { g: "g" } }), f("g2", Object.assign({ grp: ["g"], layout: { g: "g" } }, full)), { id: "t", type: "text", text: "x", x: 0, y: 0, w: 10, h: 10, att: "g1" }] }, { id: "s2", layers: [f("stale")] }]; doc.scene = "s2";'
		. 'out.two = flat(M.framesEmpty(doc)); out.open = flat(M.framesEmpty(doc, true)); out.none = M.framesEmpty(null).length;'
		. 'M.framesDrop(doc, M.framesEmpty(doc)); out.left = doc.layers.map(function (l) { return l.id; }).join(); out.first = doc.scenes[0].layers; out.after = M.framesEmpty(doc).length;'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(':a,e', $r['one'], 'filled, hidden and outside frames do not count');
	pg_assert_same(':in', $r['crop'], 'a photo\'s frame outside its crop does not count');
	pg_assert_same(array('s1:g1 s2:a,e', 's2:a,e', 0), array($r['two'], $r['open'], $r['none']), 'by scene, the open one from the document');
	pg_assert_same(array('b,c,d', 0), array($r['left'], $r['after']), 'only the empty ones went');
	pg_assert_same(array('g2', 't'), array_column($r['first'], 'id'), 'the other scene\'s too');
	pg_assert_false(isset($r['first'][0]['grp']) || isset($r['first'][0]['layout']), 'a group of one is no group');
	pg_assert_false(isset($r['first'][1]['att']), 'what was attached to a removed frame lets go');
}

// The question before an output: asked once, by every way out; the three
// answers, a save over a newer version, Escape, and the help line.
function test_image_editor_frames_empty_asks_before_output()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.navigator = { platform: "Linux" };' . "\n"
		. 'var node = function (tag) { return { tag: tag, childNodes: [], attrs: {}, style: {}, dataset: {}, classList: { add: function () {}, toggle: function () {} },'
		. ' setAttribute: function (k, v) { this.attrs[k] = v; }, addEventListener: function (k, fn) { this["on" + k] = fn; },'
		. ' appendChild: function (c) { this.childNodes.push(c); c.parentNode = this; return c; }, removeChild: function (c) { this.childNodes.splice(this.childNodes.indexOf(c), 1); }, focus: function () { document.activeElement = this; } }; };' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createElement: node, createElementNS: function (ns, n) { return node(n); }, createTextNode: function (s) { return { textContent: s, childNodes: [] }; } };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n" . 'require(' . json_encode($js . 'pg_image_editor.js') . ');' . "\n"
		// Every way out, counted; the frames part wraps these.
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, ran = [];' . "\n"
		. '["writeSave", "saveToFiles", "sendTo", "downloadCanvas", "startAnimation", "resizeMake"].forEach(function (n) { Editor.prototype[n] = function (a) { ran.push(n + (a ? ":" + a : "")); }; });' . "\n";

	foreach (array('_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_frames_node($head
		. 'var none = function () {}, words = ' . json_encode(pg_image_editor_strings_frames() + array('sceneName' => 'Scene {n}')) . '; X.t = function (k) { return words[k] || k; };' . "\n"
		. 'var f = function (id, more) { return Object.assign({ id: id, type: "frame", shape: "circle", d: "M0 0 Z", vw: 100, vh: 100, x: 100, y: 100, w: 100, h: 100, rot: 0, opacity: 1 }, more); };' . "\n"
		. 'var make = function () { var e = Object.create(Editor.prototype); ran.length = 0; e.opts = { fileId: 1 }; e.tools = { list: [] }; e.ready = true; e.saving = false; e.dirty = true; e.time = null; e.saveMode = "replace";' . "\n"
		. ' Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} }); e.root = node("div"); e.stage = node("div"); e.dialog = { contains: function () { return false; } }; e.confirmBox = null; e.steps = 0;' . "\n"
		. ' e.sel = ["a", "b"]; e.tool = "select"; e.render = e.fit = e.renderPanel = none; e.cropping = function () { return false; };' . "\n"
		. ' e.change = function (fn) { this.steps++; fn(this.doc); }; e.openScene = function (id) { this.opened = id; M.sceneOpen(this.doc, id); };' . "\n"
		. ' e.doc = M.newDocument({ blank: { width: 1000, height: 500 } }); e.doc.layers = [f("a"), f("b", { src: "/p.jpg", pw: 200, ph: 100 }), f("c"), f("d")]; return e; };' . "\n"
		. 'var text = function (n) { return (n.textContent || "") + n.childNodes.map(text).join("|"); };' . "\n"
		. 'var find = function (n, tag) { return (n.tag === tag ? [n] : []).concat.apply(n.tag === tag ? [n] : [], n.childNodes.map(function (c) { return find(c, tag); })); };' . "\n"
		. 'var press = function (e, i) { var b = find(e.confirmBox, "button")[i]; b.onclick(); };' . "\n"
		. 'var out = {}, e = make();' . "\n"
		. 'e.save(); out.asked = [ran.length, !!e.confirmBox]; out.title = text(find(e.confirmBox, "h2")[0]); out.lines = find(e.confirmBox, "p").map(text); out.buttons = find(e.confirmBox, "button").map(text); out.focus = text(document.activeElement);' . "\n"
		. 'press(e, 2); out.keep = [ran.join(), e.steps, e.doc.layers.length, !!e.confirmBox];' . "\n"
		. 'e = make(); e.save("replace", true); out.again = [ran.join(), !!e.confirmBox];' . "\n"
		. 'e = make(); e.dirty = false; e.exportRequest = null; e.save(); out.unchanged = [ran.length, !!e.confirmBox];' . "\n"
		. 'e = make(); e.save(); press(e, 1); out.drop = [ran.join(), e.steps, e.doc.layers.map(function (l) { return l.id; }).join(), e.sel.join()];' . "\n"
		. 'e = make(); e.asPresentation = true; e.save("copy"); e.closeConfirm(); out.escape = [ran.length, e.asPresentation, e.steps];' . "\n"
		. 'e = make(); e.asPresentation = true; e.save("copy"); press(e, 2); out.slides = [ran.join(), e.asPresentation];' . "\n"
		. 'out.ways = ["saveToFiles", "sendTo", "downloadCanvas", "startAnimation", "resizeMake"].map(function (n) { e = make(); e[n]("x"); var asked = !ran.length && !!e.confirmBox; press(e, 2); return n + (asked ? " asked " : " not asked ") + ran.join(); });' . "\n"
		. 'e = make(); e.doc.scenes = [{ id: "s1", name: "$& Front", layers: [f("p"), f("q")] }, { id: "s2", layers: [] }]; e.doc.scene = "s2"; out.help = text(e.framesEmptyLine());' . "\n"
		. 'e.save(); out.where = find(e.confirmBox, "p").map(text)[1]; press(e, 0); out.go = [ran.length, e.opened, e.sel.join(), e.steps];' . "\n"
		. 'e = make(); e.doc.scenes = [{ id: "s1", layers: [f("p")] }, { id: "s2", layers: [] }]; e.doc.scene = "s2"; e.doc.layers = []; e.downloadCanvas(); out.still = ran.join();' . "\n"
		. 'e.save(); out.single = [text(find(e.confirmBox, "h2")[0]), find(e.confirmBox, "button").map(text)];' . "\n"
		. 'e = make(); e.doc.layers = [f("b", { src: "/p.jpg", pw: 200, ph: 100 })]; e.save(); out.full = [ran.join(), e.framesEmptyLine()];' . "\n"
		. 'e = make(); e.saving = true; e.saveToFiles("x"); out.busy = !!e.confirmBox;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(0, true), $r['asked'], 'a save waits for the answer');
	pg_assert_same('3 picture frames are still empty', $r['title']);
	pg_assert_same(array('An empty frame comes out as a grey shape with the words “Your picture”.'), $r['lines'], 'no place named on a canvas without scenes');
	pg_assert_same(array('Go to the first one', 'Take the empty ones out', 'Go on as it is'), $r['buttons']);
	pg_assert_same('Go to the first one', $r['focus'], 'Enter leaves the output undone');
	pg_assert_same(array('writeSave:replace', 0, 4, false), $r['keep'], 'Go on as it is saves, once, and changes nothing');
	pg_assert_same(array('writeSave:replace', false), $r['again'], 'a save over a newer version was answered for');
	pg_assert_same(array(0, false), $r['unchanged'], 'nothing to save asks nothing');
	pg_assert_same(array('writeSave:replace', 1, 'b', 'b'), $r['drop'], 'the empty ones go in one undo step, then the save');
	pg_assert_same(array(0, false, 0), $r['escape'], 'Escape saves nothing and forgets the presentation');
	pg_assert_same(array('writeSave:copy', true), $r['slides'], 'a presentation goes on as one');
	pg_assert_same(array('saveToFiles asked saveToFiles:x', 'sendTo asked sendTo:x', 'downloadCanvas asked downloadCanvas:x', 'startAnimation asked startAnimation:x', 'resizeMake asked resizeMake:x'), $r['ways'], 'every way out');
	pg_assert_same('5 picture frames are still empty. An empty frame comes out as a grey shape with the words “Your picture”.', $r['help'], 'the help line');
	pg_assert_same('On: $& Front (2), Scene 2 (3)', $r['where'], 'the scenes by name, or by number');
	pg_assert_same(array(0, 's1', 'p', 0), $r['go'], 'the first one, in its own scene, chosen; nothing saved');
	pg_assert_same('downloadCanvas', $r['still'], 'a download draws the open scene alone');
	pg_assert_same(array('One picture frame is still empty', array('Go to the frame', 'Take it out', 'Go on as it is')), $r['single']);
	pg_assert_same(array('writeSave:replace', null), $r['full'], 'filled frames ask nothing');
	pg_assert_false($r['busy'], 'nothing asked while a save runs');
}
