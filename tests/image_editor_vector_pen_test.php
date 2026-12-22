<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's vector pen as a person uses it
 * (assets/js/pg_image_editor_vector.js with the core and tool parts, run
 * under Node on an editor without a page): presses, taps and fingers
 * placing points, the keys while a path is drawn or its points edited,
 * undo under Edit points and the scissors on a path of many contours.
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

// Runs $script with the model as M, the editor's core and tool parts
// loaded, Editor its class, fake() a bare editor in the Vector tool on a
// 200 x 100 canvas at 1:1, ev() a pointer event, tap() and click() a press
// and its release, line() three corner points placed with the mouse.
// Answers the script's JSON, null without Node.
function image_editor_vector_pen_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiepen');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n";

	foreach (array('', '_layers', '_draw', '_text', '_area', '_artboard', '_vector') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$head .= 'var Editor = window.PgImageEditor.parts.Editor, none = function () {};' . "\n"
		. 'window.cancelAnimationFrame = none;' . "\n"
		. 'function fake() {' . "\n"
		. ' var e = Object.create(Editor.prototype);' . "\n"
		. ' Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. ' e.doc = M.newDocument({ width: 200, height: 100 }); e.doc.layers = [];' . "\n"
		. ' e.tool = "vector"; e.sel = []; e.pointers = {}; e.view = { k: 1, x: 0, y: 0 }; e.history = {}; e.ready = true; e.board = {}; e.steps = 0;' . "\n"
		. ' e.stage = { setPointerCapture: none, classList: { add: none, remove: none } }; e.toDoc = function (x, y) { return [x, y]; };' . "\n"
		. ' e.render = e.renderView = e.renderLayers = e.renderPanel = e.applyMotion = e.updateBar = e.startPan = none;' . "\n"
		. ' e.change = function (fn) { this.steps++; fn(this.doc); }; e.select = function (ids) { this.sel = ids; };' . "\n"
		. ' return e;' . "\n"
		. '}' . "\n"
		. 'function ev(type, x, y, keys) {' . "\n"
		. ' var o = { type: type, clientX: x, clientY: y, button: 0, pointerId: 1, pointerType: "mouse", shiftKey: false, altKey: false, ctrlKey: false, metaKey: false, target: { getAttribute: function () { return null; } }, preventDefault: none };' . "\n"
		. ' Object.keys(keys || {}).forEach(function (k) { o[k] = keys[k]; });' . "\n"
		. ' return o;' . "\n"
		. '}' . "\n"
		. 'var FINGER = { pointerType: "touch" };' . "\n"
		. 'function click(e, x, y, keys) { e.onDown(ev("pointerdown", x, y, keys)); e.onUp(ev("pointerup", x, y, keys)); return e; }' . "\n"
		. 'function tap(e, x, y) { click(e, x, y, FINGER); return e; }' . "\n"
		. 'function line(e) { click(e, 10, 10); click(e, 110, 10); click(e, 110, 60); return e; }' . "\n";

	file_put_contents($file, $head . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A double tap ends a path where its first tap put the last point: the
// second tap, a finger's width beside it, adds none. Two mouse clicks a
// few pixels apart stay two points.
function test_image_editor_vector_pen_double_tap_ends()
{
	$r = image_editor_vector_pen_node(
		'var e = fake();' . "\n"
		. '[[10, 10], [60, 10], [60, 60]].forEach(function (p) { tap(e, p[0], p[1]); e.tap = null; });' . "\n"
		. 'tap(e, 100, 60); tap(e, 112, 66);' . "\n"
		. 'var l = e.doc.layers[0], last = M.pathKnots(l).pop();' . "\n"
		. 'var m = fake(); click(m, 10, 10); click(m, 60, 10); click(m, 70, 10); m.vectorDouble(ev("dblclick", 70, 10));' . "\n"
		. 'console.log(JSON.stringify({ knots: l ? l.knots.length : 0, last: [Math.round(last.x + l.x), Math.round(last.y + l.y)], mouse: m.doc.layers[0].knots.length }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(4, $r['knots'], 'the double tap\'s second tap adds no point');
	pg_assert_same(array(100, 60), $r['last'], 'the path ends where the first tap was');
	pg_assert_same(3, $r['mouse'], 'a mouse keeps points 10 px apart');
}

// A second finger while a path is drawn pans or pinches the view: the
// point the first finger just put down goes away again, the points before
// stay.
function test_image_editor_vector_pen_second_finger()
{
	$r = image_editor_vector_pen_node(
		'var e = fake(); tap(e, 10, 10); e.tap = null;' . "\n"
		. 'e.onDown(ev("pointerdown", 50, 50, { pointerType: "touch", pointerId: 1 }));' . "\n"
		. 'e.onDown(ev("pointerdown", 90, 50, { pointerType: "touch", pointerId: 2 }));' . "\n"
		. 'var f = fake();' . "\n"
		. 'f.onDown(ev("pointerdown", 50, 50, { pointerType: "touch", pointerId: 1 }));' . "\n"
		. 'f.onDown(ev("pointerdown", 90, 50, { pointerType: "touch", pointerId: 2 }));' . "\n"
		. 'console.log(JSON.stringify({ knots: e.vdraft ? e.vdraft.knots.map(function (k) { return [k.x, k.y]; }) : null, drag: e.drag, first: f.vdraft }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array(10, 10)), $r['knots'], 'the first finger\'s new point is dropped, the one before kept');
	pg_assert_same(null, $r['drag'], 'the press ends');
	pg_assert_same(null, $r['first'], 'a pinch at the start draws nothing');
}

// Enter on a focused button presses it: Cancel drops the path being drawn
// and Smooth acts while the points are edited; Enter on the stage still
// ends the path or the editing.
function test_image_editor_vector_pen_enter_on_a_button()
{
	$r = image_editor_vector_pen_node(
		'var btn = { tagName: "BUTTON", type: "button", getAttribute: function () { return null; } }, stage = { tagName: "DIV", getAttribute: function () { return null; } };' . "\n"
		. 'var key = function (e, target) { return Editor.keys.some(function (fn) { return fn.call(e, { key: "Enter", target: target, preventDefault: none }, false, "Enter"); }); };' . "\n"
		. 'var a = fake(); click(a, 10, 10); click(a, 60, 10); var aTaken = key(a, btn);' . "\n"
		. 'var b = fake(); click(b, 10, 10); click(b, 60, 10); var bTaken = key(b, stage);' . "\n"
		. 'var c = line(fake()); c.finishPath(false); c.editPoints(c.doc.layers[0].id); var cTaken = key(c, btn);' . "\n"
		. 'console.log(JSON.stringify({ aTaken: aTaken, aDraft: !!a.vdraft, aLayers: a.doc.layers.length, bTaken: bTaken, bLayers: b.doc.layers.length, cTaken: cTaken, cEditing: !!c.nodeEdit }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_false($r['aTaken'], 'Enter on a focused button is the button\'s');
	pg_assert_true($r['aDraft'], 'the path being drawn stays for the button');
	pg_assert_same(0, $r['aLayers'], 'and is not finished');
	pg_assert_true($r['bTaken'], 'Enter on the stage ends the path');
	pg_assert_same(1, $r['bLayers'], 'as a layer');
	pg_assert_false($r['cTaken'], 'Enter on a focused button while editing points is the button\'s');
	pg_assert_true($r['cEditing'], 'the editing goes on');
}

// A finger reaches as far as M.touchReach() gives it: a tap 14 px from the
// first point closes the path; under Edit points a press 10 px off the
// line holds the editing and a double tap there adds a point; a double tap
// 10 px off a path starts editing it. A mouse keeps its own reach.
function test_image_editor_vector_pen_finger_reach()
{
	$r = image_editor_vector_pen_node(
		'var a = fake(); [[10, 10], [60, 10], [60, 60]].forEach(function (p) { tap(a, p[0], p[1]); a.tap = null; }); tap(a, 22, 18);' . "\n"
		. 'var am = fake(); [[10, 10], [60, 10], [60, 60]].forEach(function (p) { click(am, p[0], p[1]); }); click(am, 22, 18);' . "\n"
		. 'var b = line(fake()); b.finishPath(false); b.editPoints(b.doc.layers[0].id); b.startDrag = function () { this.dragged = true; };' . "\n"
		. 'b.onDown(ev("pointerdown", 60, 20, FINGER));' . "\n"
		. 'var bm = line(fake()); bm.finishPath(false); bm.editPoints(bm.doc.layers[0].id); bm.onDown(ev("pointerdown", 60, 20));' . "\n"
		. 'var c = line(fake()); c.finishPath(false); c.editPoints(c.doc.layers[0].id); var n = c.doc.layers[0].knots.length; c.vectorDouble(ev("pointerup", 60, 22, FINGER));' . "\n"
		. 'var d = line(fake()); d.finishPath(false); d.editPoints(null); d.vectorDouble(ev("pointerup", 60, 20, FINGER));' . "\n"
		. 'console.log(JSON.stringify({ closed: a.doc.layers.length ? a.doc.layers[0].closed : null, mouseDraft: am.vdraft ? am.vdraft.knots.length : 0,'
		. ' held: !!b.nodeEdit, dragged: !!b.dragged, mouseHeld: !!bm.nodeEdit, added: c.doc.layers[0].knots.length - n, editing: d.nodeEdit === d.doc.layers[0].id }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['closed'], 'a finger closes the path 14 px from its first point');
	pg_assert_same(4, $r['mouseDraft'], 'a mouse there places a fourth point');
	pg_assert_true($r['held'], 'a finger 10 px off the line keeps editing the points');
	pg_assert_true($r['dragged'], 'and moves the path');
	pg_assert_false($r['mouseHeld'], 'a mouse press there ends the editing');
	pg_assert_same(1, $r['added'], 'a double tap 12 px off the line adds a point');
	pg_assert_true($r['editing'], 'a double tap 10 px off a path edits its points');
}

// An undo under Edit points that turns the path back into a shape (or
// takes it away) ends the editing: Delete then removes the selected
// shape, not a point it has no more. A chosen point an undo took away is
// no longer chosen, and Delete adds no empty undo step.
function test_image_editor_vector_pen_undo_under_edit_points()
{
	$r = image_editor_vector_pen_node(
		'var del = function (e) { return Editor.keys[0].call(e, { key: "Delete", target: null, preventDefault: none }, false, "Delete"); };' . "\n"
		. 'var a = line(fake()); a.finishPath(false); var id = a.doc.layers[0].id; a.editPoints(id); a.knot = 1;' . "\n"
		. 'a.doc.layers[0] = { id: id, type: "rect", x: 10, y: 10, w: 100, h: 50, rot: 0 };' . "\n"
		. 'var aTaken = del(a);' . "\n"
		. 'var b = line(fake()); b.finishPath(false); b.editPoints(b.doc.layers[0].id); b.knot = 2;' . "\n"
		. 'b.doc.layers[0].knots = b.doc.layers[0].knots.slice(0, 2); var steps = b.steps, bTaken = del(b);' . "\n"
		. 'var c = line(fake()); c.finishPath(false); c.editPoints(c.doc.layers[0].id); c.doc.layers = [];' . "\n"
		. 'c.hint = { textContent: "" }; c.ready = false; c.viewRect = function () { return { x: 0, y: 0, w: 200, h: 100 }; }; c.renderVector();' . "\n"
		. 'console.log(JSON.stringify({ aTaken: aTaken, aEditing: a.nodeEdit, bSteps: b.steps - steps, bKnot: b.knot, cEditing: c.nodeEdit, cHint: c.hint.textContent }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_false($r['aTaken'], 'Delete goes on to the selection');
	pg_assert_same(null, $r['aEditing'], 'the editing of a path turned back into a shape ends');
	pg_assert_same(0, $r['bSteps'], 'no empty undo step for a point that is gone');
	pg_assert_same(null, $r['bKnot'], 'the gone point is no longer chosen');
	pg_assert_same(null, $r['cEditing'], 'the editing of a path undone away ends when the view is drawn');
	pg_assert_same('', $r['cHint'], 'and its hint is not shown');
}

// The scissors on a path of more contours (outlined letters): its other
// contours stay with the first piece only, where they were; the other
// pieces do not carry a copy of them.
function test_image_editor_vector_pen_scissors_keep_contours_once()
{
	$r = image_editor_vector_pen_node(
		'var k = function (x, y) { return { x: x, y: y, ix: x, iy: y, ox: x, oy: y, s: false }; };' . "\n"
		. 'var e = fake(), l = Object.assign({ id: "p", type: "path", stroke: 2, color: "#000000", fill: "solid" }, M.pathLayer([k(10, 10), k(60, 10), k(60, 60), k(10, 60)], true));' . "\n"
		. 'var sub = [k(100, 10), k(150, 10), k(150, 60)].map(function (o) { return M.moveKnot(o, o.x - l.x, o.y - l.y); });' . "\n"
		. 'Object.assign(l, M.refitPath(l, M.pathKnots(l), [{ knots: sub, closed: true }])); e.doc.layers = [l];' . "\n"
		. 'var before = M.subKnots(l)[0].knots.map(function (o) { return [Math.round(o.x + l.x), Math.round(o.y + l.y)]; });' . "\n"
		. 'e.lineCut([35, 0], [35, 80]);' . "\n"
		. 'var at = function (p) { return M.subKnots(p).map(function (s) { return s.knots.map(function (o) { var q = M.drawnPoint(p, o.x, o.y); return [Math.round(q[0]), Math.round(q[1])]; }); }); };' . "\n"
		. 'console.log(JSON.stringify({ pieces: e.doc.layers.length, subs: e.doc.layers.map(function (p) { return (p.subs || []).length; }), first: at(e.doc.layers[0])[0], before: before }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(2, $r['pieces'], 'the square is cut in two');
	pg_assert_same(array(1, 0), $r['subs'], 'the other contour stays with the first piece only');
	pg_assert_same($r['before'], $r['first'], 'where it was');
}
