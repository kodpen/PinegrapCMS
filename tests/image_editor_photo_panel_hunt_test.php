<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults met in the Artifact Canvas's photo panel: Crop on a
 * canvas layer, Adjust on a canvas layer and the free photos, each run on
 * an editor made of the model and the parts it needs (run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script after the model (M) and the editor parts named in $parts
// (file suffixes after pg_image_editor) are loaded under a small document
// stand-in; answers its JSON, null without Node.
function image_editor_photo_panel_run(array $parts, $script)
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

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . ');' . "\n"
		. 'global.window = global; global.navigator = { platform: "Linux" }; global.Path2D = function () {};' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createElementNS: function (ns, name) {'
		. ' return { localName: name, attrs: {}, childNodes: [], setAttribute: function (k, v) { this.attrs[k] = String(v); },'
		. ' getAttribute: function (k) { return this.attrs[k]; }, appendChild: function (c) { this.childNodes.push(c); return c; } }; } };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach ($parts as $part) {
		// A part given as "js:<code>" is code run at that place instead.
		if (strpos($part, 'js:') === 0) {
			$head .= substr($part, 3) . "\n";
			continue;
		}

		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgiephoto');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $head . 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The parts a canvas crop runs on.
function image_editor_photo_panel_crop_parts()
{
	return array('', '_crop', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames', '_layercrop');
}

// The top bar's Undo and Redo buttons during a canvas crop step through the
// crop's own changes as Ctrl+Z and Ctrl+Y do: before, they undid the
// document's step before Crop (the photo just placed went away) and threw
// the crop box away.
function test_image_editor_photo_panel_crop_undo_button()
{
	$r = image_editor_photo_panel_run(image_editor_photo_panel_crop_parts(),
		'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "crop"] }; e.tool = "crop"; e.ready = true;' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var pic = { id: "l1", type: "image", src: "/a.jpg", x: 0, y: 0, w: 400, h: 200 };' . "\n"
		. 'e.doc = { layers: [pic] }; e.sel = ["l1"]; e.history = new M.History(); e.history.push({ layers: [] });' . "\n"
		. 'e.render = e.renderView = e.renderPanel = none; e.pictures = {};' . "\n"
		. 'e.restore = function (d) { if (d) { this.doc = d; } };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'var b = function () { var x = e.layerCrop.box; return [x.x, x.y, x.w, x.h]; };' . "\n"
		. 'e.layerCropSync(); var whole = b();' . "\n"
		. 'e.layerCropDrag = { id: 1, box: e.layerCrop.box, was: e.layerCropState() }; e.layerCropBox({ x: 100, y: 0, w: 300, h: 200 }); e.endLayerCropDrag({ pointerId: 1 });' . "\n"
		. 'var dragged = b(), out = { whole: whole, dragged: dragged };' . "\n"
		. 'e.undo(); out.undo = [e.doc.layers.length, !!e.layerCrop && b()];' . "\n"
		. 'e.undo(); out.again = [e.doc.layers.length, !!e.layerCrop && b()];' . "\n"
		. 'e.redo(); out.redo = [e.doc.layers.length, !!e.layerCrop && b()];' . "\n"
		. 'e.cancelLayerCrop(); e.undo(); out.after = e.doc.layers.length;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(1, $r['whole']), $r['undo'], 'Undo takes back the drag and keeps the photo and the crop');
	pg_assert_same(array(1, $r['whole']), $r['again'], 'at the crop\'s first state Undo does nothing more');
	pg_assert_same(array(1, $r['dragged']), $r['redo'], 'Redo brings the drag back');
	pg_assert_same(0, $r['after'], 'outside the crop Undo is the document\'s again');
}

// From Unsplash picked while a canvas crop is under way (Import's menu
// stays open over the mode) keeps the crop, as any other tool does: before,
// the switch to Select went past pickTool() and the box was thrown away.
function test_image_editor_photo_panel_unsplash_keeps_crop()
{
	$parts = array_merge(image_editor_photo_panel_crop_parts(), array('js:window.PgImageEditor.parts.Editor.importItems = [];', '_unsplash'));
	$r = image_editor_photo_panel_run($parts,
		'X.config = function () { return { unsplash: { key: "k", scripts: [] } }; }; window.pgUI = { dialog: function () {} };' . "\n"
		. 'window.pgUnsplash = { open: function () { return Promise.resolve({ src: "https://images.unsplash.com/p.jpg", width: 800, height: 600, name: "Ada",'
		. ' profile: "https://unsplash.com/@ada", page: "https://unsplash.com/photos/p" }); } };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "crop", "photos"] }; e.tool = "crop"; e.ready = true;' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var pic = { id: "l1", type: "image", src: "/a.jpg", x: 0, y: 0, w: 400, h: 200 };' . "\n"
		. 'e.doc = { layers: [pic] }; e.sel = ["l1"]; e.history = { key: null }; e.steps = 0;' . "\n"
		. 'e.render = e.renderView = e.renderPanel = none; e.pictures = { "/a.jpg": { naturalWidth: 400, naturalHeight: 200, complete: true } };' . "\n"
		. 'e.change = function (fn) { this.steps++; fn(this.doc); };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'e.picture = function () { return Promise.resolve({ naturalWidth: 800, naturalHeight: 600 }); };' . "\n"
		. 'e.viewRect = function () { return { x: 0, y: 0, w: 1000, h: 1000 }; };' . "\n"
		. 'e.addLayers = function (list) { var d = this.doc; list.forEach(function (l, i) { l.id = "n" + i; d.layers.push(l); }); };' . "\n"
		. 'e.layerCropSync(); e.layerCropBox({ x: 100, y: 0, w: 300, h: 200 });' . "\n"
		. 'e.openUnsplash();' . "\n"
		. 'setTimeout(function () { var f = e.doc.layers[0]; e.layerCropSync();'
		. ' console.log(JSON.stringify({ tool: e.tool, type: f.type, w: f.w, layers: e.doc.layers.length, crop: e.layerCrop })); }, 50);'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('tool' => 'select', 'type' => 'frame', 'w' => 300, 'layers' => 2, 'crop' => null), $r, 'the crop is applied before the Unsplash photo comes in');
}
