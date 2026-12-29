<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a canvas that was only opened loads before one of its frames is drawn
 * outside a save (layersLoaded(), assets/js/pg_image_editor_render.js, under
 * Node): the picture an assistant's line carries, the eyedropper, a scene's
 * transition and the preview of the animation dialog.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs a script with the editor's parts loaded. A picture's address says
 * what becomes of it: "ok…" loads at once, "late…" when loadLate() is
 * called, "bad…" fails, "never…" does nothing. setTimeout() keeps the long
 * waits in the list timers.
 *
 * @param string $script prints one JSON object
 * @return array|null null without Node
 */
function image_editor_layers_loaded_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgiell') : false;

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor';
	$head = <<<'JS'
global.window = global;
global.navigator = { platform: "Linux" };
var loadLate, timers = [], wait = global.setTimeout, late = new Promise(function (go) { loadLate = go; });
global.setTimeout = function (fn, ms) { if (ms >= 1000) { timers.push(fn); return 0; } return wait(fn, ms); };
function el() { return { style: {}, classList: { add: function () {}, remove: function () {} }, appendChild: function () {}, remove: function () {}, addEventListener: function () {}, removeEventListener: function () {}, setAttribute: function () {}, getContext: function () { return { fillRect: function () {}, drawImage: function (c) { drawn.push(c.shown); } }; }, toDataURL: function () { return "data:image/jpeg;base64,AAAA"; } }; }
global.document = { activeElement: null, addEventListener: function () {}, createElement: el, createElementNS: el, createTextNode: el };
global.Image = function () {
	var self = this;
	Object.defineProperty(this, "src", { set: function (v) {
		if (v.indexOf("ok") === 0) { wait(function () { self.complete = true; self.onload(); }, 0); }
		if (v.indexOf("bad") === 0) { wait(function () { self.onerror(new Error("gone")); }, 0); }
		if (v.indexOf("late") === 0) { late.then(function () { self.complete = true; self.onload(); }); }
	} });
};
var drawn = [];
JS;
	$head .= "\n" . 'var M = window.PgImageEditorModel = require(' . json_encode($js . '_model.js') . ');' . "\n";

	foreach (array('', '_layers', '_draw', '_fill', '_motion', '_style', '_render', '_scenes', '_assistant') as $part) {
		$head .= 'require(' . json_encode($js . $part . '.js') . ');' . "\n";
	}

	$head .= <<<'JS'

var Editor = window.PgImageEditor.parts.Editor;
function photo(id, src, more) { return Object.assign({ id: id, type: "image", src: src, x: 0, y: 0, w: 50, h: 50, rot: 0, opacity: 1 }, more || {}); }
function fake(layers) { var e = Object.create(Editor.prototype); e.doc = M.newDocument({ width: 100, height: 100 }); e.doc.artboard = { width: 100, height: 100, background: "#ffffff" }; e.doc.layers = layers; e.sel = []; e.time = null; e.pictures = {}; e.ready = true; e.assistSceneMark = function () { return "s"; }; e.frame = e.layersSvg = e.stage = el(); e.view = { k: 1, x: 0, y: 0 }; e.viewRect = function () { return { x: 0, y: 0, w: 100, h: 100 }; };
	// A frame holds the pictures loaded by the time it is painted.
	e.renderFrame = function () { var c = el(); c.shown = Object.keys(e.pictures).filter(function (k) { return e.pictures[k].complete; }).sort(); return Promise.resolve(c); };
	return e; }
function rest() { return new Promise(function (go) { wait(go, 15); }); }
function out(v) { console.log(JSON.stringify(v)); }
JS;

	file_put_contents($file, $head . "\n(async function () {\n" . $script . "\n}()).catch(function (e) { console.log(e.stack); process.exit(1); });\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$r = ($code === 0) ? json_decode(implode("\n", $out), true) : null;
	pg_assert_true(is_array($r), 'runs: ' . implode("\n", array_slice($out, 0, 12)));

	return is_array($r) ? $r : array();
}

// A canvas opened again had its photo on the stage alone: the assistant got
// a picture white in its place and told the person their photo did not show.
function test_image_editor_assistant_picture_has_the_photo_of_an_opened_canvas()
{
	$r = image_editor_layers_loaded_node(<<<'JS'
var r = {}, e = fake([photo("a", "ok.jpg"), photo("b", "bad.jpg"), photo("c", "ok2.jpg"), photo("d", "ok3.jpg", { hidden: true })]);
e.assistPictureDraw(); await rest(); r.first = drawn; r.pic = !!e.assistPic; r.doc = e.doc.layers.length;

// One that never answers: the line goes with the others after the limit.
drawn = []; timers = []; e = fake([photo("a", "ok.jpg"), photo("b", "late.jpg")]); e.assistPictureSoon = function () { r.asked = (r.asked || 0) + 1; };
e.assistPictureDraw(); await rest(); r.held = drawn.length; timers[0](); await rest(); r.limit = drawn; r.none = r.asked || 0; loadLate(); await rest(); r.after = r.asked;

// Changed while it loaded: the drawing under way stops.
drawn = []; e = fake([photo("a", "ok.jpg")]); e.assistPictureDraw(); e.assistPicTurn++; await rest(); r.newer = drawn.length;
out(r);
JS
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(array('ok.jpg', 'ok2.jpg')), $r['first'], 'every visible picture that loads, one that does not beside them');
	pg_assert_same(array(true, 4), array($r['pic'], $r['doc']), 'the line has its picture, the canvas is as it was');
	pg_assert_same(0, $r['held'], 'waits for a picture on its way');
	pg_assert_same(array(array('ok.jpg')), $r['limit'], 'not longer than the limit');
	pg_assert_same(array(0, 1), array($r['none'], $r['after']), 'drawn anew once the late one is there');
	pg_assert_same(0, $r['newer'], 'a newer drawing wins after the wait');
}

// The eyedropper, a transition and the animation dialog's preview draw the
// same frame of a canvas nothing has loaded the pictures of.
function test_image_editor_other_frames_have_the_photo_too()
{
	$r = image_editor_layers_loaded_node(<<<'JS'
var r = {}, e = fake([photo("a", "ok.jpg")]), frame, base = e.renderFrame, seen = [];
function watch(x) { var f = x.renderFrame; x.renderFrame = function () { return f.apply(x, arguments).then(function (c) { seen.push(c.shown); c.width = c.height = 10; return c; }); }; return x; }
watch(e); e.eyedrop = {}; e.layerGroups = {}; e.eyedropDraw(); await rest(); r.eyedrop = seen;

seen = []; e = watch(fake([photo("a", "ok.jpg")])); e.animPreview = function () {}; e.animPreviewAt({ w: 100, h: 100 }); await rest(); r.preview = seen;

seen = []; e = watch(fake([photo("a", "ok.jpg")])); e.doc.scenes = [{ id: "s1", name: "" }, { id: "s2", name: "", layers: [photo("b", "ok2.jpg")] }]; e.doc.scene = "s1"; e.time = 10; e.sceneFxState = { el: null, busy: false, want: false };
e.sceneFx(true); await rest(); r.scenes = seen; r.hidden = e.layersSvg.style.visibility;

// Left and come back while the pictures load: the new one is drawn.
seen = []; e.layersSvg.style.visibility = ""; e.sceneFx(false); e.sceneFx(true); e.sceneFx(false); e.sceneFx(true); await rest(); r.back = seen.length; r.again = e.layersSvg.style.visibility;
out(r);
JS
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(array('ok.jpg')), $r['eyedrop'], 'the eyedropper');
	pg_assert_same(array(array('ok.jpg')), $r['preview'], 'the animation dialog\'s preview');
	pg_assert_same(array(array('ok.jpg', 'ok2.jpg')), $r['scenes'], 'a transition, both scenes');
	pg_assert_same('hidden', $r['hidden'], 'the stage\'s layers give way to the frame');
	pg_assert_same(array(1, 'hidden'), array($r['back'], $r['again']), 'the frame of the canvas put up last');
}
