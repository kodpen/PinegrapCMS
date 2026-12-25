<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's panel tiles dragged onto the stage and the
 * Photos mode's selection: a layer a tile adds lands on the drop point
 * (tileDrop, alive only during the dropped tile's press and taken by that
 * tile's own add in pg_image_editor_layers.js), a press in the Photos mode
 * selects as Select's does, run under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the editor's core, its tool parts and the Free photos
// part loaded; fake(tool) is a bare editor on a 200 x 100 canvas with two
// pictures (7 at 10..50, 8 at 120..160). Answers the script's JSON, null
// without Node.
function image_editor_tile_drag_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgietile');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n";

	foreach (array('', '_layers', '_draw', '_text', '_area', '_artboard', '_sticker', '_openverse') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$head .= 'var Editor = window.PgImageEditor.parts.Editor, none = function () {};' . "\n"
		. 'window.cancelAnimationFrame = none;' . "\n"
		. 'function picture(id, x, y, w, h) { return { id: id, type: "image", src: "a.png", x: x, y: y, w: w, h: h, rot: 0, opacity: 1 }; }' . "\n"
		. 'function fake(tool) {' . "\n"
		. ' var e = Object.create(Editor.prototype);' . "\n"
		. ' Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. ' e.doc = M.newDocument({ width: 200, height: 100 }); e.doc.layers = [picture(7, 10, 10, 40, 40), picture(8, 120, 10, 40, 40)];' . "\n"
		. ' e.tool = tool || "select"; e.sel = []; e.pointers = {}; e.view = { k: 1, x: 0, y: 0 }; e.history = {}; e.ready = true; e.board = {}; e.log = [];' . "\n"
		. ' e.stage = { setPointerCapture: none, classList: { add: none, remove: none } }; e.toDoc = function (x, y) { return [x, y]; };' . "\n"
		. ' e.render = e.renderView = e.renderLayers = e.renderPanel = e.applyMotion = e.updateBar = none; e.change = function (fn) { fn(this.doc); };' . "\n"
		. ' e.pictureOn = function () { return false; }; e.motionEnd = function () { return 3000; }; e.motionStart = function () { return 0; };' . "\n"
		. ' e.dropPlace = function (spot, w, h) { return { x: spot.at[0] - w / 2, y: spot.at[1] - h / 2 }; };' . "\n"
		. ' return e;' . "\n"
		. '}' . "\n"
		. 'function ev(type, x, y) {' . "\n"
		. ' return { type: type, clientX: x, clientY: y, button: 0, pointerId: 1, pointerType: "mouse", shiftKey: false, altKey: false, ctrlKey: false, metaKey: false, target: { getAttribute: function () { return null; } }, preventDefault: none };' . "\n"
		. '}' . "\n"
		. 'function press(e, x, y) { e.onDown(ev("pointerdown", x, y)); e.onUp(ev("pointerup", x, y)); return e; }' . "\n";

	file_put_contents($file, $head . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The Photos mode shows the selection and takes Select's press: a picture
// added there comes selected with its handles, and a click on a layer
// selects it, a click on an empty spot clears the selection.
function test_image_editor_photos_mode_selects()
{
	$r = image_editor_tile_drag_node(
		'var a = fake("photos"); a.addLayers([picture(0, 60, 20, 30, 30)], 0);' . "\n"
		. 'var b = press(fake("photos"), 20, 20), c = fake("photos"); c.sel = [7]; press(c, 90, 90);' . "\n"
		. 'console.log(JSON.stringify({ shows: Editor.selectTools.indexOf("photos") >= 0, own: Editor.pointers.photos === Editor.pointers.select,'
		. ' added: a.sel.length === 1 && a.sel[0] === a.doc.layers[2].id, pressed: b.sel, empty: c.sel }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['shows'], 'the Photos mode shows the selection and takes its keys');
	pg_assert_true($r['own'], 'a press in the Photos mode is Select\'s');
	pg_assert_true($r['added'], 'a photo added from the panel is selected');
	pg_assert_same(array(7), $r['pressed'], 'a click on a picture selects it');
	pg_assert_same(array(), $r['empty'], 'a click on an empty spot clears the selection');
}

// A tile dropped on the stage: the layer its press adds is centred on the
// drop point, once, its size kept; a later add keeps its own place, and a
// drop handed to addLayers() places that add alone.
function test_image_editor_tile_drop_places_layer()
{
	$r = image_editor_tile_drag_node(
		'var a = fake("photos"); a.tileDrop = { at: [150, 70] };' . "\n"
		. 'a.addLayers([picture(0, 0, 0, 40, 20)], 0); var first = a.doc.layers[2];' . "\n"
		. 'a.addLayers([picture(0, 5, 5, 10, 10)], 0); var second = a.doc.layers[3];' . "\n"
		. 'var b = fake("sticker"); b.addLayers([picture(0, 3, 4, 10, 10)], 0, { at: [50, 50] }); b.addLayers([picture(0, 3, 4, 10, 10)], 0);' . "\n"
		. 'console.log(JSON.stringify({ first: [first.x, first.y, first.w, first.h], sel: a.sel[0] === first.id ? false : a.sel[0] === second.id,'
		. ' second: [second.x, second.y], left: a.tileDrop, handed: [b.doc.layers[2].x, b.doc.layers[2].y], after: [b.doc.layers[3].x, b.doc.layers[3].y] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(130, 60, 40, 20), $r['first'], 'centred on the drop point, its size kept');
	pg_assert_same(array(5, 5), $r['second'], 'the next add keeps its own place');
	pg_assert_true($r['sel'], 'the layer added last is selected');
	pg_assert_true($r['left'] === null, 'the drop is taken once');
	pg_assert_same(array(45, 45), $r['handed'], 'a drop handed to addLayers() places that add');
	pg_assert_same(array(3, 4), $r['after'], 'the add after it keeps its own place');
}

// The panel and the stage as bindTileDrag() binds them, and a tile whose
// press runs onClick; drop(e, tile) drags the tile onto the stage at
// (150, 70) through the real listeners.
function image_editor_tile_drag_stage_js()
{
	return 'function target() { var on = {}; return { on: on, addEventListener: function (type, fn) { on[type] = fn; } }; }' . "\n"
		. 'function tile(onClick) { var t = { draggable: false, disabled: false, classList: { contains: function () { return false; } }, getAttribute: function () { return ""; }, querySelector: function () { return null; } };'
		. ' t.closest = function () { return t; }; t.click = function () { onClick(); }; return t; }' . "\n"
		. 'function staged(tool) { var e = fake(tool); e.panel = target(); e.stage = target(); e.dropPoint = function () { return [150, 70]; }; e.dropOpen = function () { return true; };'
		. ' e.messages = []; e.showMessage = function (m) { e.messages.push(m); }; e.drawOpenverse = none; e.viewRect = function () { return { x: 0, y: 0, w: 200, h: 100 }; };'
		. ' e.stickerCentre = function () { return [100, 50]; }; e.bindTileDrag(); return e; }' . "\n"
		. 'function drop(e, t) { e.panel.on.dragstart({ target: t, dataTransfer: { setData: none } });'
		. ' e.stage.on.drop({ preventDefault: none, dataTransfer: {} }); }' . "\n"
		. 'function later() { return new Promise(function (ok) { setTimeout(ok, 20); }); }' . "\n"
		. 'function duplicate(e) { e.addLayers(e.doc.layers.filter(function (l) { return l.id === 7; }), 10); var l = e.doc.layers[e.doc.layers.length - 1]; return [l.x, l.y]; }' . "\n";
}

// A dropped tile whose picture fails to load (a free photo, a site's
// picture) adds nothing and leaves no drop point: the next Duplicate lands
// 10 px off its original, not on the failed drop.
function test_image_editor_tile_drop_failed_load_leaves_no_point()
{
	$r = image_editor_tile_drag_node(
		image_editor_tile_drag_stage_js()
		. 'window.fetch = function () { return Promise.resolve({ ok: false }); };' . "\n"
		. 'var a = staged("photos"); drop(a, tile(function () { a.pickOpenverse({ id: "p1", keep: "copy", thumb: "t.jpg", license: "cc0" }); }));' . "\n"
		. 'var b = staged("sticker"); b.picture = function () { return Promise.reject(new Error("404")); };' . "\n"
		. 'drop(b, tile(function () { b.addFilePicture({ id: 3, url: "gone.jpg" }); }));' . "\n"
		. 'later().then(function () {' . "\n"
		. ' console.log(JSON.stringify({ photo: duplicate(a), photoLayers: a.doc.layers.length, photoSaid: a.messages.length, site: duplicate(b), siteLayers: b.doc.layers.length, siteSaid: b.messages.length }));' . "\n"
		. '});'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(1, $r['photoSaid'], 'the failed free photo says so');
	pg_assert_same(array(20, 20), $r['photo'], 'Duplicate after a failed free photo drop lands 10 px off');
	pg_assert_same(3, $r['photoLayers'], 'the failed free photo adds no layer');
	pg_assert_same(1, $r['siteSaid'], 'the failed site picture says so');
	pg_assert_same(array(20, 20), $r['site'], 'Duplicate after a failed site picture drop lands 10 px off');
	pg_assert_same(3, $r['siteLayers'], 'the failed site picture adds no layer');
}

// The drop belongs to the dropped tile's own add: a Duplicate made while
// its photo still loads keeps +10 px, and the photo then lands on the drop
// point. A press without a drag adds in the middle as before; a sticker
// (added at its press) dropped lands on the point.
function test_image_editor_tile_drop_tied_to_its_add()
{
	$r = image_editor_tile_drag_node(
		image_editor_tile_drag_stage_js()
		. 'window.fetch = function () { return Promise.resolve({ ok: true, headers: { get: function () { return "image/jpeg"; } }, blob: function () { return Promise.resolve({ type: "image/jpeg" }); } }); };' . "\n"
		. 'function loads(e) { e.readPicture = function () { return Promise.resolve({ src: "data:image/png;base64,AA", w: 40, h: 20 }); }; e.picture = function () { return Promise.resolve({ naturalWidth: 40, naturalHeight: 20 }); }; return e; }' . "\n"
		. 'var a = loads(staged("photos")); drop(a, tile(function () { a.pickOpenverse({ id: "p1", keep: "copy", thumb: "t.jpg", license: "cc0" }); }));' . "\n"
		. 'var copy = duplicate(a);' . "\n"
		. 'var b = loads(staged("photos")), pressB = tile(function () { b.pickOpenverse({ id: "p2", keep: "copy", thumb: "t.jpg", license: "cc0" }); }); pressB.click();' . "\n"
		. 'var c = loads(staged("sticker")); drop(c, tile(function () { c.addFilePicture({ id: 4, url: "ok.jpg" }); }));' . "\n"
		. 'var d = staged("sticker"); drop(d, tile(function () { d.addLayers([picture(0, 0, 0, 20, 20)], 0); })); var dl = d.doc.layers[2];' . "\n"
		. 'later().then(function () {' . "\n"
		. ' var pa = a.doc.layers[a.doc.layers.length - 1], pb = b.doc.layers[2], pc = c.doc.layers[2];' . "\n"
		. ' console.log(JSON.stringify({ copy: copy, photo: [pa.x + pa.w / 2, pa.y + pa.h / 2], plain: [pb.x + pb.w / 2, pb.y + pb.h / 2], site: [pc.x + pc.w / 2, pc.y + pc.h / 2],'
		. ' sticker: [dl.x, dl.y], left: [a.tileDrop, b.tileDrop, c.tileDrop, d.tileDrop] }));' . "\n"
		. '});'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(20, 20), $r['copy'], 'a Duplicate while the dropped photo loads lands 10 px off');
	pg_assert_same(array(150, 70), $r['photo'], 'the dropped photo lands on the drop point once loaded');
	pg_assert_same(array(100, 50), $r['plain'], 'a pressed photo lands in the middle');
	pg_assert_same(array(150, 70), $r['site'], 'a dropped site picture lands on the drop point');
	pg_assert_same(array(140, 60), $r['sticker'], 'a tile added at its press lands on the drop point');
	pg_assert_same(array(null, null, null, null), $r['left'], 'no drop point is left behind');
}
