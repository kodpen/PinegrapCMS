<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's panel tiles dragged onto the stage and the
 * Photos mode's selection: a layer a tile adds lands on the drop point
 * (tileDrop, taken by addLayers() in pg_image_editor_layers.js), a press in
 * the Photos mode selects as Select's does, run under Node.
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
// drop point, once; an expired drop and a later add keep their own place.
function test_image_editor_tile_drop_places_layer()
{
	$r = image_editor_tile_drag_node(
		'var a = fake("photos"); a.tileDrop = { at: [150, 70], until: Date.now() + 1000 };' . "\n"
		. 'a.addLayers([picture(0, 0, 0, 40, 20)], 0); var first = a.doc.layers[2];' . "\n"
		. 'a.addLayers([picture(0, 5, 5, 10, 10)], 0); var second = a.doc.layers[3];' . "\n"
		. 'var b = fake("sticker"); b.tileDrop = { at: [150, 70], until: Date.now() - 1 }; b.addLayers([picture(0, 3, 4, 10, 10)], 0);' . "\n"
		. 'console.log(JSON.stringify({ first: [first.x, first.y, first.w, first.h], sel: a.sel[0] === first.id ? false : a.sel[0] === second.id,'
		. ' second: [second.x, second.y], left: a.tileDrop, old: [b.doc.layers[2].x, b.doc.layers[2].y] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(130, 60, 40, 20), $r['first'], 'centred on the drop point, its size kept');
	pg_assert_same(array(5, 5), $r['second'], 'the next add keeps its own place');
	pg_assert_true($r['sel'], 'the layer added last is selected');
	pg_assert_true($r['left'] === null, 'the drop is taken once');
	pg_assert_same(array(3, 4), $r['old'], 'an expired drop places nothing');
}
