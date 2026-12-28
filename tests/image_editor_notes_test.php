<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notes pinned on the Artifact Canvas for the assistant, the
 * editor's side (assets/js/pg_image_editor_notes.js): under Node, what the
 * notes hold and what the outline of a line carries of them.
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
 * The answer (out) of a script run under Node with the real model (M), the
 * Assistant tab's part and the notes' part on an editor with the core's
 * change() and undo; null when Node is not available. e holds a canvas of
 * 800 x 600 with A (l1) and B (l2, locked); pin(place, words) pins a note
 * as a person does, line() is the outline the next line would carry, send(id)
 * sends one, open(file, store) is an editor opened on a file with what the
 * session storage holds.
 */
function image_editor_notes_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$file = tempnam(sys_get_temp_dir(), 'pgnotes');
	file_put_contents($file, 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . ');
var store = {};
var window = global.window = { pgAssistantTalk: { mount: function () {} }, sessionStorage: {
    getItem: function (k) { return store.hasOwnProperty(k) ? store[k] : null; }, setItem: function (k, v) { store[k] = v; }, removeItem: function (k) { delete store[k]; }
} };
function Editor() {}
Editor.inits = [];
Editor.views = [];
Editor.keptHooks = [];
Editor.escapes = [];
Editor.layerTypes = {};
Editor.prototype = {
    constructor: Editor,
    render: function () {}, renderView: function () {}, renderPanel: function () {},
    attachFit: function (o, c) { return c; },
    layerName: function (l) { return l.name; },
    change: function (mutate, key) {
        var before = M.clone(this.doc);
        this.history.push(before, key);
        mutate(this.doc);
    },
    restore: function (snapshot) { this.doc = snapshot; },
    undo: function () { this.restore(this.history.undo(M.clone(this.doc))); }
};
var words = { notesOne: "1 note", notesMany: "{n} notes", notesLayer: "{name} layer", notesLayers: "{n} layers", notesArea: "area", notesPoint: "point", notesGone: "gone", sceneName: "Scene {n}" };
var X = { Editor: Editor, M: M, icons: {}, t: function (k) { return words[k] || ((k.indexOf("notes") === 0) ? k + " {n}" : k); }, el: function (tag, attrs, children) { return { tag: tag, attrs: attrs || {}, children: children || [] }; },
    config: function () { return { assistant: { who: 7 } }; }, find: function (doc, id) { return doc.layers.filter(function (l) { return l.id === id; })[0] || null; } };
window.PgImageEditor = { parts: X };
require(' . json_encode($js . 'pg_image_editor_assistant.js') . ');
require(' . json_encode($js . 'pg_image_editor_notes.js') . ');
var N = X.notes;
// What is drawn is not tried here.
Editor.prototype.renderNotes = function () { this.noteFollow(); this.noteSave(); };
Editor.prototype.noteOpen = function () {};
var open = function (file) {
    var e = new Editor();
    Editor.inits.forEach(function (f) { f.call(e); });
    e.opts = { fileId: file };
    e.sel = [];
    e.ready = true;
    e.history = new M.History(100);
    e.doc = M.newDocument({ blank: { width: 800, height: 600, background: "#ffffff" } });
    var rect = function (id, name, x) { return { id: id, type: "rect", name: name, x: x, y: 0, w: 50, h: 50, rot: 0, color: "#123456", fill: "solid" }; };
    e.doc.layers = [rect("l1", "A", 10), rect("l2", "B", 100)];
    e.doc.layers[1].locked = true;
    e.renderNotes();
    return e;
};
var e = open(0);
var pin = function (place, text) { e.noteAdd(place); var note = e.pins[e.pins.length - 1]; note.text = text; e.noteChanged(); return note; };
var line = function (goOn) { return JSON.parse(e.assistExtra(goOn).canvas); };
var send = function (id) { var told = line(); e.assistLineSent(id, e.assistAsked); return told; };
var out = {};
' . $script . '
console.log(JSON.stringify(out));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A note's words: one line; its characters counted as the server counts
// them, an emoji being one; a mark with nothing to read has no words.
function test_image_editor_notes_words()
{
	$got = image_editor_notes_test_node('out = [N.text("  a \n b\u0007 "), N.length("😀".repeat(500)), N.said("\u200b "), N.said("ş")];');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array('a b', 500, false, true), $got);
}

// Places are whole pixels on the canvas: an area is cut to it, a mark moved
// past its edge stops there, an area moved keeps its size.
function test_image_editor_notes_places()
{
	$got = image_editor_notes_test_node(<<<'JS'
var b = N.board({ x: 100, y: 50, w: 400.4, h: 300 });
out.point = [N.point([90, 60.6], b), N.point([900, 900], b)];
out.area = [N.area([600, 400], [300.4, 200], b), N.area([0, 0], [100, 50], b)];
out.moved = [N.moved({ at: [120, 60] }, -50, 10, b), N.moved({ box: [120, 60, 100, 80] }, 1000, -1000, b)];
out.sized = [N.sized([120, 60, 100, 80], -500, 10, b), N.sized([120, 60, 100, 80], 5000, 5000, b)];
// Beside the mark, left of it at the right edge, under it on a phone.
out.box = [N.boxPlace({ x: 100, y: 100 }, { w: 280, h: 140 }, { w: 900, h: 600 }), N.boxPlace({ x: 800, y: 590 }, { w: 280, h: 140 }, { w: 900, h: 600 }), N.boxPlace({ x: 180, y: 30 }, { w: 280, h: 140 }, { w: 390, h: 300 })];
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array(array(100, 61), array(500, 350)), $got['point']);
	pg_assert_same(array(array(300, 200, 200, 150), null), $got['area']);
	pg_assert_same(array(array('at' => array(100, 70)), array('box' => array(400, 50, 100, 80))), $got['moved']);
	pg_assert_same(array(array(120, 60, 1, 90), array(120, 60, 380, 290)), $got['sized']);
	pg_assert_same(array(array('x' => 122, 'y' => 78), array('x' => 498, 'y' => 452), array('x' => 40, 'y' => 52)), $got['box']);
}

// The bar is whole where the stage is lower than it.
function test_image_editor_notes_bar_on_a_low_stage()
{
	$out = image_editor_notes_test_node('out = [N.barPlace(500, 0), N.barPlace(500, 440), N.barPlace(43, 0)];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('low' => false, 'bottom' => 10), array('low' => true, 'bottom' => 442), array('low' => true, 'bottom' => 2)), $out);
	pg_assert_contains('.pgie-notelow .pgie-act > svg', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_image_editor.src.css'), 'its labels alone');
}

// A line with notes: scope Canvas with every layer, each note with its one
// place and the topmost layer under it, a locked one too; the server takes
// it as it is. "Go on" carries none, and keeps the scope the person picked.
function test_image_editor_notes_outline()
{
	$got = image_editor_notes_test_node(<<<'JS'
e.sel = ['l1'];
e.assistPick = 'selection';
out.before = [line().scope, line().notes || null];
pin({ at: [120, 20] }, 'şura şöyle olsun');
pin({ box: [300, 300, 100, 50] }, 'bura böyle olsun');
pin({ layers: ['l1', 'l2'] }, 'same height');
out.line = line();
out.goOn = [line(true).scope, line(true).layers.length, line(true).notes || null];
out.places = e.pins.map(function (note) { return e.notePlace(note); });
out.stops = e.noteStops();
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array('selection', null), $got['before']);
	pg_assert_same('canvas', $got['line']['scope']);
	pg_assert_same(2, count($got['line']['layers']));
	pg_assert_same(array(
		array('n' => 1, 'text' => 'şura şöyle olsun', 'scene' => '', 'at' => array(120, 20), 'layer' => 'l2'),
		array('n' => 2, 'text' => 'bura böyle olsun', 'scene' => '', 'box' => array(300, 300, 100, 50)),
		array('n' => 3, 'text' => 'same height', 'scene' => '', 'layers' => array('l1', 'l2')),
	), $got['line']['notes']);
	pg_assert_same(array('selection', 1, null), $got['goOn']);
	pg_assert_same(array('B layer', 'area', '2 layers'), $got['places']);
	pg_assert_same('', $got['stops']);

	define_image_editor_notes_server();
	$checked = ws_talk_canvas_check(json_encode($got['line']));
	pg_assert_same('', $checked['error']);
	pg_assert_same($got['line']['notes'], array_map(function ($note) {
		return array_merge(array('n' => 0, 'text' => '', 'scene' => ''), $note);
	}, $checked['outline']['notes']));
}

function define_image_editor_notes_server()
{
	defined('PG_API_ENTRY') || define('PG_API_ENTRY', true);
	require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
}

// Over 200 layers those a note stands on go first, the others from the
// bottom, all in their own order; more noted layers than fit stop the line.
function test_image_editor_notes_many_layers()
{
	$got = image_editor_notes_test_node(<<<'JS'
e.doc.layers = [];
for (var i = 1; i <= 230; i++) {
    e.doc.layers.push({ id: 'l' + i, type: 'rect', name: 'R' + i, x: (i === 230) ? 500 : 0, y: 0, w: 10, h: 10, rot: 0 });
}
pin({ at: [505, 5] }, 'the last one');
pin({ layers: ['l210'] }, 'and this one');
var ids = line().layers.map(function (l) { return l.id; });
out.ids = [ids.length, ids[0], ids[197], ids[198], ids[199]];
out.left = line().left_out;
out.stops = e.noteStops();
pin({ layers: e.doc.layers.map(function (l) { return l.id; }) }, 'all of them');
out.all = e.noteStops();
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array(200, 'l1', 'l198', 'l210', 'l230'), $got['ids']);
	pg_assert_same(30, $got['left']);
	pg_assert_same('', $got['stops']);
	pg_assert_same('notesNoLayer 3', $got['all']);
}

// Said before anything is sent: a layer deleted (also when a new one has
// its id), a note on layers of a closed scene, a scene deleted, a place no
// longer on the canvas, words too long. A pin on a closed scene goes, with
// that scene's name and no layer.
function test_image_editor_notes_refused_before_sending()
{
	$got = image_editor_notes_test_node(<<<'JS'
var note = pin({ layers: ['l1'] }, 'bigger');
e.change(function (doc) { doc.layers.shift(); });
out.gone = [e.noteStops(), e.notePlace(note)];
e.change(function (doc) { doc.layers.push(Object.assign({}, doc.layers[0], { id: 'l1', name: 'New' })); });
out.reused = e.noteStops();
e.undo();
e.undo();
out.undone = e.noteStops();
e.change(function (doc) { M.sceneAdd(doc, true); });
out.closed = [e.noteStops(), e.notePlace(note)];
e.noteDrop(note);
var first = e.doc.scenes[0].id;
e.change(function (doc) { M.sceneOpen(doc, first); });
note = pin({ at: [20, 20] }, 'here');
e.change(function (doc) { M.sceneOpen(doc, doc.scenes[1].id); });
out.pin = [e.noteStops(), line().notes, line().scenes, e.notePlace(note)];
e.doc.scenes[0].name = e.doc.scenes[1].name = 'Same';
out.twin = e.noteStops();
e.change(function (doc) { M.sceneDelete(doc, first); });
out.scene = [e.noteStops(), e.notePlace(note)];
e.noteDrop(note);
note = pin({ at: [790, 590] }, 'corner');
e.change(function (doc) { doc.artboard.width = 400; });
out.outside = e.noteStops();
note.at = [1, 1];
note.text = 'x'.repeat(501);
out.long = e.noteStops();
note.text = '😀'.repeat(500);
out.emoji = e.noteStops();
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array('notesNoLayer 1', 'gone'), $got['gone']);
	pg_assert_same('notesNoLayer 1', $got['reused']);
	pg_assert_same('', $got['undone']);
	pg_assert_same(array('notesClosed 1', 'A layer · Scene 1'), $got['closed']);
	pg_assert_same(array('', array(array('n' => 1, 'text' => 'here', 'scene' => '1', 'at' => array(20, 20))), array('1', '2'), 'point · Scene 1'), $got['pin']);
	pg_assert_same('notesTwin 1', $got['twin']);
	pg_assert_same(array('notesNoScene 1', 'gone'), $got['scene']);
	pg_assert_same('notesOutside 1', $got['outside']);
	pg_assert_same('notesLong 1', $got['long']);
	pg_assert_same('', $got['emoji']);
}

// A cropped photo's canvas starts at its crop: a pin there is on it, in
// the layers' own places, and the server knows where it starts.
function test_image_editor_notes_cropped_photo()
{
	$got = image_editor_notes_test_node(<<<'JS'
e.doc = M.newDocument({});
e.doc.source = { width: 2000, height: 1000 };
e.doc.geometry.crop = { x: 1000, y: 400, w: 300, h: 200 };
pin({ at: N.point([1290, 590], e.noteBoard()) }, 'brighter');
out.stops = e.noteStops();
out.line = line();
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same('', $got['stops']);
	pg_assert_same(array(1000, 400), $got['line']['origin']);
	define_image_editor_notes_server();
	$checked = ws_talk_canvas_check(json_encode($got['line']));
	pg_assert_same('', $checked['error']);
	pg_assert_same(array(1290, 590), $checked['outline']['notes'][0]['at']);
	pg_assert_contains('Its top left corner is the point 1000, 400', ws_talk_canvas_text($checked['outline']));
	$got['line']['notes'][0]['at'] = array(10, 10);
	pg_assert_same(false, ws_talk_canvas_check(json_encode($got['line']))['ok'], 'beside the crop');
	$got['line']['origin'] = array('x', 0);
	pg_assert_same(false, ws_talk_canvas_check(json_encode($got['line']))['ok'], 'no numbers');
}

// A note is no part of the design: the document, its undo steps and what a
// save or an export draws stay as they were.
function test_image_editor_notes_not_in_the_document()
{
	$got = image_editor_notes_test_node(<<<'JS'
var before = JSON.stringify(e.doc), was = M.clone(e.doc);
var note = pin({ at: [5, 5] }, 'SECRETWORDS');
pin({ box: [5, 5, 50, 50] }, 'SECRETWORDS');
Object.assign(note, N.moved(note, 10, 10, e.noteBoard()));
e.noteChanged();
line();
out.same = [before === JSON.stringify(e.doc), M.sameDocument(was, e.doc), e.history.canUndo()];
e.change(function (doc) { doc.layers[0].x = 99; });
out.steps = JSON.stringify(e.history.past).indexOf('SECRETWORDS');
e.undo();
out.stay = e.pins.length;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array(true, true, false), $got['same']);
	pg_assert_same(-1, $got['steps']);
	pg_assert_same(2, $got['stay'], 'undo of a change takes no note away');

	// The marks stand beside the frame an export and a thumbnail are drawn
	// from the document of, never in its layers.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_notes.js');
	pg_assert_contains('this.stage.appendChild(ui.root)', $source);
	pg_assert_same(false, strpos($source, '.change('), 'no undo step');
	pg_assert_same(false, strpos($source, 'layersSvg'), 'nothing among the layers');
}

// Sent, the notes that went leave the canvas; one changed while the line
// was under way stays. A number is not given twice while notes are left.
function test_image_editor_notes_leave_once_sent()
{
	$got = image_editor_notes_test_node(<<<'JS'
pin({ at: [5, 5] }, 'one');
e.noteDrop(pin({ at: [6, 6] }, 'two'));
pin({ at: [7, 7] }, 'three');
out.numbers = e.pins.map(function (note) { return note.n; });
line();
e.pins[1].text = 'three, and more';
pin({ at: [8, 8] }, 'four');
e.assistLineSent(1, e.assistAsked);
out.left = e.pins.map(function (note) { return note.text; });
out.scope = e.assistScope();
send(2);
out.none = e.pins.length;
out.again = pin({ at: [9, 9] }, 'five').n;
var own = e.assistOwn({ notes: [{ n: 4, text: 'a', at: [1, 1], name: 'Title', scene: '' }, { n: 5, text: 'b', layers: ['l1', 'l2', 'l3'], name: 'A', scene: 'Intro' }] });
out.own = own.children.map(function (li) { return li.children[0].attrs.text + ' ' + li.children[1].children.map(function (c) { return c.attrs.text; }).join(' | '); });
out.bare = e.assistOwn({ html: 'x' });
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array(1, 3), $got['numbers']);
	pg_assert_same(array('three, and more', 'four'), $got['left']);
	pg_assert_same('canvas', $got['scope']);
	pg_assert_same(0, $got['none']);
	pg_assert_same(1, $got['again']);
	pg_assert_same(array('4 a | Title layer', '5 b | 3 layers · Intro'), $got['own']);
	pg_assert_same(null, $got['bare']);
}

// Kept for the person and the file until sent: another file has its own, a
// save under a new file takes them along, a canvas never saved keeps none.
function test_image_editor_notes_kept_for_the_canvas()
{
	$got = image_editor_notes_test_node(<<<'JS'
pin({ at: [5, 5] }, 'before the first save');
out.unsaved = Object.keys(store);
e.opts.fileId = 12;
e.renderNotes();
out.saved = Object.keys(store);
pin({ layers: ['l2'] }, 'on B');
e = open(12);
out.back = e.pins.map(function (note) { return [note.n, note.text, e.notePlace(note)]; });
out.stops = e.noteStops();
out.other = open(13).pins.length;
e.opts.fileId = 14;
e.renderNotes();
out.copy = Object.keys(store);
send(1);
out.sent = Object.keys(store);
store['pgie.notes.7.12'] = '{"notes":[{"n":1,"text":"a"},{"n":2,"text":"b","at":[1,"x"]},{"n":0,"text":"c","at":[1,1]},{"n":3,"text":"d","at":[1,1]},{"n":3,"text":"e","at":[1,1]}]}';
out.bad = open(12).pins.map(function (note) { return note.text; });
store['pgie.notes.7.12'] = 'nonsense';
out.nonsense = open(12).pins.length;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array(), $got['unsaved']);
	pg_assert_same(array('pgie.notes.7.12'), $got['saved']);
	pg_assert_contains('Editor.keptHooks.push(proto.renderNotes)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_notes.js'), 'at the save itself');
	pg_assert_same(array(array(1, 'before the first save', 'point'), array(2, 'on B', 'B layer')), $got['back']);
	pg_assert_same('', $got['stops']);
	pg_assert_same(0, $got['other']);
	pg_assert_same(array('pgie.notes.7.14'), $got['copy']);
	pg_assert_same(array(), $got['sent']);
	pg_assert_same(array('d'), $got['bad']);
	pg_assert_same(0, $got['nonsense']);
}

// The browser's limits are the server's.
function test_image_editor_notes_limits()
{
	define_image_editor_notes_server();
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_notes.js');
	pg_assert_contains('MOST = ' . WS_TALK_CANVAS_NOTES . ', TEXT_MAX = ' . WS_TALK_CANVAS_NOTE_TEXT . ', NUMBER_MAX = ' . WS_TALK_CANVAS_NOTE_NUMBER . ';', $source);
}

// Where a place of the canvas stands in the picture an assistant gets: its
// pixels are the canvas's through the picture's size, from the corner of the
// part drawn (a cropped photo's starts past 0, 0).
function test_image_editor_notes_place_in_the_picture()
{
	$got = image_editor_notes_test_node(<<<'JS'
var box = { x: 1000, y: 400, w: 2048, h: 1024 };
out = [N.pictured([1000, 400], box, M.assistPictureSize(box)), N.pictured([2024, 912, 512, 256], box, M.assistPictureSize(box)), N.pictured([30, 40], { x: 0, y: 0, w: 640, h: 480 }, { w: 640, h: 480 })];
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array(array('x' => 0, 'y' => 0, 'w' => 0, 'h' => 0), array('x' => 512, 'y' => 256, 'w' => 256, 'h' => 128), array('x' => 30, 'y' => 40, 'w' => 0, 'h' => 0)), $got);
}

// The numbers in the picture: one size whatever the canvas's, whole inside
// it, none over another or over a point; a place off the picture has none.
function test_image_editor_notes_marks_in_the_picture()
{
	$got = image_editor_notes_test_node(<<<'JS'
var size = { w: 1024, h: 768 }, at = function (n, x, y, w, h) { return { n: n, point: w === undefined, place: { x: x, y: y, w: w || 0, h: h || 0 } }; };
var rows = [];
for (var i = 1; i <= 20; i++) { rows.push(i % 2 ? at(i, 0, 0) : at(i, 0, 0, 1024, 768)); }
var many = N.placed(rows, size);
var over = 0, out_ = 0, dots = 0;
many.forEach(function (a, i) {
    var b = a.badge;
    out_ += ((b.x - b.w / 2 < 0) || (b.y - b.h / 2 < 0) || (b.x + b.w / 2 > size.w) || (b.y + b.h / 2 > size.h)) ? 1 : 0;
    many.forEach(function (c, j) {
        over += ((j > i) && (Math.abs(b.x - c.badge.x) < (b.w + c.badge.w) / 2) && (Math.abs(b.y - c.badge.y) < b.h)) ? 1 : 0;
        dots += (c.dot && (Math.abs(b.x - c.dot.x) < b.w / 2) && (Math.abs(b.y - c.dot.y) < b.h / 2)) ? 1 : 0;
    });
});
out.many = [many.length, over, out_, dots];
out.n = many.map(function (m) { return m.n; }).join();
var one = N.placed([at(1, 500, 300), at(2, 100, 100, 200, 50), at(3, -200, 10, 50, 50), at(120, 700, 20)], size);
out.shown = one.map(function (m) { return m.n; });
out.dot = one[0].dot;
out.frame = one[1].frame;
out.corner = [one[1].badge.x, one[1].badge.y];
out.sizes = [one[0].badge.h, one[2].badge.w > one[0].badge.w];
var banner = N.placed([at(1, 5, 5), at(2, 20, 0, 10, 16)], { w: 468, h: 16 });
out.banner = banner.every(function (m) { return m.badge.h > 0 && m.badge.y === 8; });
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array(20, 0, 0, 0), $got['many'], 'twenty at one corner: each whole and apart');
	pg_assert_same(implode(',', range(1, 20)), $got['n']);
	pg_assert_same(array(1, 2, 120), $got['shown'], 'a layer beside the canvas is not in the picture');
	pg_assert_same(array('x' => 500, 'y' => 300), $got['dot']);
	pg_assert_same(array('x' => 100, 'y' => 100, 'w' => 200, 'h' => 50), $got['frame']);
	pg_assert_same(array(100, 100), $got['corner'], 'at the frame\'s top left corner');
	pg_assert_same(array(30, true), $got['sizes']);
	pg_assert_true($got['banner'], 'a very low picture');
}

// The picture a line carries: with notes a marked copy that names the notes
// it shows, without notes and on "Go on" the very picture drawn before.
function test_image_editor_notes_picture_of_the_line()
{
	$got = image_editor_notes_test_node(<<<'JS'
var painted = [], drew = [], fits = true;
global.document = { createElement: function () {
    var g = { beginPath: function () {}, moveTo: function () {}, lineTo: function () {}, stroke: function () {}, arc: function () {}, closePath: function () {}, fill: function () {}, setLineDash: function () {},
        rect: function (x, y, w, h) { drew.push([x, y, w, h].map(Math.round)); }, drawImage: function (c) { painted.push('base ' + c.name); }, fillText: function (words) { painted.push(words); } };
    return { getContext: function () { return g; }, toDataURL: function () { return fits ? 'data:image/jpeg;base64,TUFSS0VE' : 'data:image/png;base64,AA=='; } };
} };
var pic = { data: 'data:image/jpeg;base64,Q0xFQU4=', scale: 2, x: 0, y: 0 };
e.assistPic = pic;
e.assistPicScene = e.assistSceneMark();
e.assistPicFlat = { canvas: { name: 'flat', width: 400, height: 300 }, box: { x: 0, y: 0, w: 800, h: 600 } };
out.none = line().picture;
out.untouched = painted.length;
// A layer turned by 90 degrees: the frame goes round it as it is drawn.
e.doc.layers[0] = Object.assign(e.doc.layers[0], { x: 100, y: 100, w: 200, h: 40, rot: 90 });
pin({ at: [400, 300] }, 'one');
pin({ box: [600, 400, 100, 80] }, 'two');
pin({ layers: ['l1'] }, 'three');
out.with = line().picture;
out.painted = painted.slice();
out.frames = drew.filter(function (r, i) { return i % 3 === 0; });
painted = [];
out.goOn = line(true);
out.goOnPainted = painted.length;
out.kept = e.assistPic === pic && !pic.marks;
// The copy does not fit: the plain picture goes, with no marks named.
fits = false;
out.unfit = line().picture;
fits = true;
// A note of a closed scene has no place in the picture of the open one.
e.change(function (doc) { M.sceneAdd(doc, false); });
e.assistPicScene = e.assistSceneMark();
pin({ at: [10, 10] }, 'four');
out.scene = line().picture.marks;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	$plain = array('data' => 'data:image/jpeg;base64,Q0xFQU4=', 'scale' => 2, 'x' => 0, 'y' => 0);
	pg_assert_same($plain, $got['none']);
	pg_assert_same(0, $got['untouched'], 'nothing is drawn without notes');
	pg_assert_same(array('data' => 'data:image/jpeg;base64,TUFSS0VE', 'scale' => 2, 'x' => 0, 'y' => 0, 'marks' => array(1, 2, 3)), $got['with']);
	pg_assert_same(array('base flat', '1', '2', '3'), $got['painted'], 'the numbers told beside the message');
	pg_assert_same(array(array(300, 200, 50, 40), array(90, 10, 20, 100)), $got['frames']);
	pg_assert_same($plain, $got['goOn']['picture']);
	pg_assert_false(isset($got['goOn']['notes']));
	pg_assert_same(0, $got['goOnPainted']);
	pg_assert_true($got['kept']);
	pg_assert_same($plain, $got['unfit']);
	pg_assert_same(array(4), $got['scene']);

	// Only the line's picture is marked: no other part of the editor draws one.
	foreach ((array) glob(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor*.js') as $file) {
		if ((substr($file, -7) !== '.min.js') && !in_array(basename($file), array('pg_image_editor_notes.js', 'pg_image_editor_assistant.js'), true)) {
			pg_assert_false(strpos((string) file_get_contents($file), 'notePicture') !== false, basename($file));
		}
	}
}

// Where a sent note stood: known by the marks kept with its line, or, on a
// canvas opened again, by its file, scene and layers; its layers deleted or
// its point off the canvas, it is gone; of another canvas, not known.
function test_image_editor_notes_where_a_sent_one_stood()
{
	$got = image_editor_notes_test_node(<<<'JS'
pin({ layers: ['l1'] }, 'on A');
pin({ at: [700, 500] }, 'a point');
send(9);
var row = { n: 1, text: 'on A', layers: ['l1'], scene: '' }, spot = { n: 2, text: 'a point', at: [700, 500], scene: '' };
var gone = function (item, r) { var note = e.noteWent(item, r); return note ? e.noteWentFacts(note).gone : null; };
out.here = [gone({ id: 9 }, row), gone({ id: 9 }, spot)];
e.change(function (doc) { doc.layers.shift(); });
out.deleted = gone({ id: 9 }, row);
// A new layer with the deleted one's id is not the noted one.
e.change(function (doc) { doc.layers.push({ id: 'l1', type: 'rect', name: 'C', x: 0, y: 0, w: 9, h: 9, rot: 0 }); });
out.reused = gone({ id: 9 }, row);
e.undo();
e.undo();
out.undone = gone({ id: 9 }, row);
e.change(function (doc) { doc.artboard.width = 300; });
out.off = gone({ id: 9 }, spot);
out.unknown = gone({ id: 3 }, row);

e = open(12);
out.file = [gone({ id: 9, notes_file: 12 }, row), gone({ id: 9, notes_file: 13 }, row), gone({ id: 9, notes_file: 0 }, row), gone({ id: 9, notes_file: 12 }, { n: 1, layers: ['l7'], scene: '' })];
e.change(function (doc) { M.sceneAdd(doc, false); doc.scenes[0].name = 'Intro'; doc.scenes[1].name = 'End'; });
var point = function (scene) { return { n: 1, at: [1, 1], scene: scene }; };
out.scenes = ['Intro', 'End', 'Middle', ''].map(function (name) { return gone({ id: 9, notes_file: 12 }, point(name)); });
out.closed = e.noteWentFacts(e.noteWent({ id: 9, notes_file: 12 }, point('Intro'))).open;
e.doc.scenes[1].name = 'Intro';
out.twin = gone({ id: 9, notes_file: 12 }, point('Intro'));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');

		return;
	}

	pg_assert_same(array(false, false), $got['here']);
	pg_assert_true($got['deleted']);
	pg_assert_true($got['reused']);
	pg_assert_same(false, $got['undone']);
	pg_assert_true($got['off'], 'the canvas made smaller');
	pg_assert_same(null, $got['unknown'], 'a canvas never saved has no file to know it by');
	pg_assert_same(array(false, null, null, true), $got['file']);
	pg_assert_same(array(false, false, true, null), $got['scenes']);
	pg_assert_same(false, $got['closed'], 'its scene is opened first');
	pg_assert_same(null, $got['twin'], 'two scenes of one name are not told apart');
}
