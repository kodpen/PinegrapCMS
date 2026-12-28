<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The open Artifact Canvas takes an assistant's operations while the
 * assistant works: the server's side (includes/workspace/canvas_live.php:
 * the ask, who takes it, the wait and its ends, what the assistant is told)
 * and the canvas's (assets/js/pg_image_editor_assistlive.js, under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_live.php');

function assistant_canvas_live_outline($scope = 'canvas', $layers = array('l1' => 'Title', 'l2' => 'Logo'))
{
	$list = array();

	foreach ($layers as $id => $name) {
		$list[] = array('id' => $id, 'kind' => 'text', 'name' => $name, 'box' => array(10, 20, 300, 40), 'text' => $name, 'fill' => '#111111');
	}

	return ws_talk_canvas_check(array('name' => 'a.png', 'size' => array('w' => 800, 'h' => 600), 'scenes' => array(), 'scene' => '', 'scope' => $scope,
		'chosen' => ($scope === 'selection') ? count($list) : 0, 'layers' => $list, 'left_out' => 0, 'photo' => false))['outline'];
}

function assistant_canvas_live_file($ops = null, $scope = 'canvas')
{
	$file = array('lines' => array(), 'canvas_asked' => ws_talk_canvas_asked_of(array('live' => true) + assistant_canvas_live_outline($scope)));

	return ws_canvas_live_asked($file, 5, 40, $ops ?: array(array('op' => 'box', 'layer' => 'l1', 'x' => 5), array('op' => 'remove', 'layer' => 'l2')), 100.0);
}

function assistant_canvas_live_said($more = array())
{
	return $more + array('rows' => array(array('ok' => true, 'text' => ''), array('ok' => false, 'text' => 'Not done: Logo is locked.')), 'asked' => null, 'found' => array(), 'was' => array(), 'touched' => array(), 'picture' => null);
}

// Only a canvas that said so is waited for.
function test_assistant_canvas_live_only_where_the_canvas_takes_them()
{
	pg_assert_same(false, ws_canvas_live_on(array('canvas_asked' => ws_talk_canvas_asked_of(assistant_canvas_live_outline()))), 'a canvas opened before this existed');

	$file = assistant_canvas_live_file();
	pg_assert_same(true, ws_canvas_live_on($file));
	pg_assert_same(false, ws_canvas_live_on(ws_canvas_live_left($file)), 'once it failed to answer, no later call waits');

	$sent = array('place' => 'canvas', 'canvas' => json_encode(array('size' => array('w' => 10, 'h' => 10), 'layers' => array(), 'scope' => 'canvas')));
	pg_assert_same(false, isset(pg_assistant_talk_canvas($sent)['outline']['live']));
	pg_assert_same(true, pg_assistant_talk_canvas($sent + array('canvas_live' => 1))['outline']['live']);
}

// Two canvases ask: one gets the operations; asked again by the same one,
// whose answer was lost on the way, they come again.
function test_assistant_canvas_live_taken_once()
{
	$file = assistant_canvas_live_file();

	pg_assert_same(null, ws_canvas_live_take($file, '5:2', 'canvasone', 101.0), 'another ask');
	$one = ws_canvas_live_take($file, '5:1', 'canvasone', 101.0);
	pg_assert_same(array(2, true), array(count($one['operations']), $one['first']));
	pg_assert_same(null, ws_canvas_live_take($file, '5:1', 'canvastwo', 101.0), 'the second canvas gets nothing');
	pg_assert_same(2, count(ws_canvas_live_take($file, '5:1', 'canvasone', 102.0)['operations']));
	pg_assert_same(101.0, $file['canvas_ask']['taken_at'], 'its time runs from the first');

	pg_assert_same(false, ws_canvas_live_done($file, '5:1', 'canvastwo', assistant_canvas_live_said()));
	pg_assert_same(true, ws_canvas_live_done($file, '5:1', 'canvasone', assistant_canvas_live_said()));
	pg_assert_same(false, ws_canvas_live_done($file, '5:1', 'canvasone', assistant_canvas_live_said()), 'said once');
	pg_assert_same(null, ws_canvas_live_take($file, '5:1', 'canvasone', 103.0));
	pg_assert_same(array(), ws_talk_canvas_line_ops($file), 'the answer carries nothing of what was run');
	pg_assert_same(2, $file['canvas_ran']['n'], 'they count in the sixty of a request');
}

// Not taken in time, they go with the answer, each naming its ask; said
// after that, they leave it.
function test_assistant_canvas_live_neither_lost_nor_twice()
{
	$file = assistant_canvas_live_file();
	pg_assert_same(array('5:1', '5:1'), array_column(ws_talk_canvas_line_ops($file), 'ask'), 'a wait cut off with its process loses none');

	$left = ws_canvas_live_left($file);
	pg_assert_same(array('5:1', '5:1'), array_column(ws_talk_canvas_line_ops($left), 'ask'));
	pg_assert_same(2, count(ws_talk_canvas_line_ops(ws_canvas_live_left($left))), 'left once');
	pg_assert_same(null, ws_canvas_live_take($left, '5:1', 'canvasone', 120.0), 'not given to a canvas as well');

	ws_canvas_live_take($file, '5:1', 'canvasone', 101.0);
	$late = ws_canvas_live_left($file);
	$late['canvas'][] = array('op' => 'name', 'layer' => 'l1', 'name' => 'Later');
	pg_assert_same(true, ws_canvas_live_done($late, '5:1', 'canvasone', assistant_canvas_live_said()));
	pg_assert_same(array(array('op' => 'name', 'layer' => 'l1', 'name' => 'Later')), ws_talk_canvas_line_ops($late));
}

// The canvas as it is now is what the next call is checked against.
function test_assistant_canvas_live_new_layers_known()
{
	$file = assistant_canvas_live_file();
	$new = assistant_canvas_live_outline('canvas', array('l1' => 'Title', 'l3' => 'Price'));
	pg_assert_same(array('l1 · text · "Title" · 10, 20, 300 x 40', 'l3 · text · "Price" · 10, 20, 300 x 40'), ws_canvas_live_touched($new, $file['canvas_asked'], $file['canvas_ask']['ops']));

	ws_canvas_live_take($file, '5:1', 'canvasone', 101.0);
	ws_canvas_live_done($file, '5:1', 'canvasone', assistant_canvas_live_said(array('asked' => ws_talk_canvas_asked_of($new))));
	pg_assert_same(array('l1' => 'Title', 'l3' => 'Price'), $file['canvas_asked']['layers']);
	pg_assert_same(true, ws_canvas_live_on($file));
	pg_assert_same('l3', ws_talk_canvas_ops_check('[{"op":"box","layer":"Price","x":4}]', $file['canvas_asked'])['operations'][0]['layer'] ?? null);

	// A line about the layers chosen never becomes one about the canvas.
	$file = assistant_canvas_live_file(null, 'selection');
	ws_canvas_live_take($file, '5:1', 'canvasone', 101.0);
	ws_canvas_live_done($file, '5:1', 'canvasone', assistant_canvas_live_said(array('asked' => ws_talk_canvas_asked_of($new))));
	pg_assert_same(array('selection', array('l1', 'l2')), array($file['canvas_asked']['scope'], $file['canvas_asked']['chosen']));
}

function assistant_canvas_live_kept($request_id, $file)
{
	return ws_talk_work_file_change($request_id, function () use ($file) {
		return $file;
	});
}

// The wait's ends: answered, not taken, taken and silent, closed, stopped.
function test_assistant_canvas_live_wait_ends()
{
	$id = 990000000 + (getmypid() % 100000);

	if (!assistant_canvas_live_kept($id, assistant_canvas_live_file())) {
		pg_assert_true(true, 'the work files cannot be written here');
		return;
	}

	try {
		pg_assert_same('late', ws_canvas_live_wait($id, null, 0, 0)['state']);
		pg_assert_same(2, count(ws_talk_canvas_line_ops(ws_talk_work_file($id))));
		pg_assert_same('shut', ws_canvas_live_wait($id, null, 5, 5)['state'], 'given up before: at once');

		$file = assistant_canvas_live_file();
		ws_canvas_live_take($file, '5:1', 'canvasone', 101.0);
		assistant_canvas_live_kept($id, $file);
		pg_assert_same('taken', ws_canvas_live_wait($id, null, 0, 0)['state']);

		ws_canvas_live_done($file, '5:1', 'canvasone', assistant_canvas_live_said());
		assistant_canvas_live_kept($id, $file);
		$said = ws_canvas_live_wait($id, null, 0, 0);
		pg_assert_same(array('done', 'Not done: Logo is locked.'), array($said['state'], $said['rows'][1]['text']));

		assistant_canvas_live_kept($id, assistant_canvas_live_file());
		$from = microtime(true);
		pg_assert_same('over', ws_canvas_live_wait($id, function () {
			return false;
		}, 30, 30)['state'], 'a request that was stopped');
		pg_assert_true(microtime(true) - $from < 10);
	} finally {
		@unlink(ws_talk_work_path($id));
	}
}

// What the canvas sends is read as data of the known shape.
function test_assistant_canvas_live_what_the_canvas_sends()
{
	pg_assert_same(array(array('ok' => true, 'text' => ''), array('ok' => false, 'text' => 'No')), ws_canvas_live_rows(array(array('ok' => true, 'text' => 'Moved'), array('ok' => false, 'text' => "No"), array('ok' => false)), 2));
	pg_assert_same(array(), ws_canvas_live_rows('x', 2));
	pg_assert_same(null, ws_canvas_live_found('{"layers":[]}'), 'a photo has no artboard to check');
	pg_assert_same(null, ws_canvas_live_found(str_repeat('x', WS_CANVAS_LIVE_DOC + 1)));

	$text = array('id' => 'l1', 'type' => 'text', 'name' => 'Title', 'text' => 'Hi', 'x' => 700, 'y' => 10, 'w' => 300, 'h' => 40, 'size' => 20, 'measured' => array(300, 40));
	$doc = array('artboard' => array('width' => 800, 'height' => 600), 'layers' => array($text, array('id' => array('x'), 'type' => array(), 'text' => array('y')), 'junk'));
	pg_assert_same(array('edge'), array_values(array_intersect(array_column(ws_canvas_live_found(json_encode($doc)), 'kind'), array('edge'))), 'words measured by the canvas, past the edge');

	$doc['layers'][0]['measured'] = array(60, 40);
	pg_assert_same(false, in_array('edge', array_column(ws_canvas_live_found(json_encode($doc)), 'kind'), true), 'its own measure counts, not an estimate');
}

// What the assistant is told: the refusals and why, the check, and a
// picture only for one that sees.
function test_assistant_canvas_live_told()
{
	$fault = array('kind' => 'edge', 'layer' => 'l1', 'name' => 'Title', 'words' => '', 'scene' => null, 'other' => '', 'other_name' => '', 'by' => 200);
	$sees = ws_look_taken(array(), 'open:40', 'canvas', 1, array($fault), true)['last'];
	$told = ws_canvas_live_told($sees, array('Operation 1: Not done: Logo is locked.'), true, true, true, 0);
	pg_assert_contains('refused', $told['look']);
	pg_assert_contains('shown to you with the next turn', $told['look']);
	pg_assert_contains('Mend it now with change_canvas', $told['look']);
	pg_assert_contains('[l1]', $told['faults'][0]);
	pg_assert_same(true, ws_ai_holds_answer('change_canvas', $told), 'words written before the canvas answered are held back');

	$blind = ws_look_taken(array(), 'open:40', 'canvas', 1, array($fault), false)['last'];
	$told = ws_canvas_live_told($blind, array(), true, true, false, 0);
	pg_assert_contains('You cannot see this canvas: its layers were checked for you.', $told['look']);
	pg_assert_same(false, isset($told['shown']));
	pg_assert_same(true, isset($told['faults']));

	$claude = ws_canvas_live_told($sees, array(), true, true, true, 5);
	pg_assert_contains('GET /workspace/claude/requests/5/canvas-picture', $claude['look']);
	pg_assert_contains('POST /workspace/claude/requests/5/canvas-steps', $claude['look']);
	pg_assert_false(strpos($claude['look'], 'change_canvas'));

	$looks = array('rounds' => 1, 'things' => array('open:40' => array('of' => 'canvas', 'version' => 2, 'open' => true, 'found' => array($fault), 'old' => array(), 'mended' => 0)));
	$told = ws_canvas_live_told(ws_look_taken($looks, 'open:40', 'canvas', 3, array($fault), true)['last'], array('Operation 0: No'), true, true, true, 0);
	pg_assert_contains('Both rounds', $told['look']);
	pg_assert_contains('Say so in your answer', $told['look']);

	foreach (array('late' => 'when your answer arrives', 'taken' => 'Do not send them again', 'shut' => 'closed the canvas', 'over' => 'Do not send them again') as $why => $words) {
		pg_assert_contains($words, ws_canvas_live_unheard($why));
	}
}

// The newest picture of the open canvas is the one sent, whichever turn asks.
function test_assistant_canvas_live_picture_shown()
{
	$kept = ws_ai_images_kept(array(array('message_id' => 40, 'file_id' => 0, 'name' => 'canvas', 'after' => 2)));
	pg_assert_same(2, $kept[0]['after']);
	pg_assert_contains('the open canvas as it is after your changes', ws_ai_images_lines(array('shown' => $kept, 'not_shown' => array()))[0]);
	pg_assert_same(1, ws_ai_images_count(array('images' => array(array('files' => array(array('canvas' => 1), $kept[0]))))), 'it takes no place of the request\'s pictures');
	pg_assert_contains("['canvas_now']", pg_test_function_source('ws_ai_images_messages'));
}

// The work's list: done on the canvas, or not done.
function test_assistant_canvas_live_work_line()
{
	pg_assert_same(array('changed_canvas', true), array_values(array_intersect_key(ws_talk_work_line('change_canvas', array(), array('ok' => true, 'operations' => 1, 'look' => 'x'), 1), array('tool' => 1, 'ok' => 1))));
	pg_assert_same(false, ws_talk_work_line('change_canvas', array(), array('ok' => true, 'operations' => 0, 'refused' => array('a'), 'look' => 'x'), 1)['ok']);
	pg_assert_same('change_canvas', ws_talk_work_line('change_canvas', array(), array('ok' => true, 'operations' => 1, 'note' => 'x'), 1)['tool']);
	pg_assert_same(lang('Changed the open canvas'), ws_talk_work_label('changed_canvas'));
}

// The action is behind the session, the token and the person's own request.
function test_assistant_canvas_live_doors()
{
	$source = pg_test_function_source('ws_canvas_live_request');
	pg_assert_contains("requested_by = '\" . (int) \$viewer['id']", $source);
	pg_assert_contains("status IN ('queued', 'sent', 'running')", $source);
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', $source);
	pg_assert_contains('requested_by', pg_test_function_source('ws_canvas_live_gone'));
	pg_assert_same(null, ws_canvas_live_action(array('id' => 1), array('do' => 'take', 'key' => "1' OR 1", 'by' => 'canvasone')));

	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_same(1, preg_match("/'assistant_talk_canvas' => array\\([^\\n]*'token' => true, 'write' => true\\)/", $panel));
	$general = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php') . file_get_contents(PG_FUNCTIONS_DIR . '/functions.php');
	pg_assert_false(strpos($general, 'canvas_live.php'), 'loaded by its callers alone');
}

/* ---------------------------------------------------------------------------
   The canvas's side
   ------------------------------------------------------------------------ */

// Runs $script under Node with a canvas e of two boxes A (l1) and B (l2)
// whose talk sends to a server of its own: api(request) answers what $script
// sets in reply[do], and told holds what was sent. null without Node.
function assistant_canvas_live_node($script)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgielive') : false;

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	file_put_contents($file, 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . ');
var told = [], reply = {}, heard = [];
var window = global.window = {};
window.jQuery = function () { return { on: function (n, f) { heard.push(f); }, off: function (n, f) { heard = heard.filter(function (g) { return g !== f; }); } }; };
window.jQuery.fn = {};
window.pgAssistantTalk = { send: function (request) {
    told.push(request);
    var answer = reply[request.do], done = [], bad = [], p = { done: function (f) { done.push(f); return p; }, fail: function (f) { bad.push(f); return p; } };
    Promise.resolve().then(function () { (answer === "lost" ? bad : done).forEach(function (f) { f(answer); }); });
    return p;
} };
global.document = { createTextNode: function () { return {}; } };
function Editor() {}
Editor.inits = [];
Editor.escapes = [];
Editor.prototype = {
    constructor: Editor, ready: true,
    render: function () {}, renderView: function () {}, renderPanel: function () {}, attachFit: function (o, c) { return c; },
    finish: function () { this.finished = true; },
    keepSelection: function () { var d = this.doc; this.sel = this.sel.filter(function (id) { return d.layers.some(function (l) { return l.id === id; }); }); },
    layerName: function (l) { return l.name || l.type; },
    change: function (mutate, key) { this.history.push(M.clone(this.doc), key); mutate(this.doc); },
    restore: function (snapshot) { this.doc = snapshot; },
    undo: function () { this.restore(this.history.undo(M.clone(this.doc))); }
};
var node = function () { return { appendChild: function () {}, parentNode: null }; };
window.PgImageEditor = { parts: { Editor: Editor, M: M, t: function (k) { return ({ sceneName: "Scene {n}", assistGone: "gone {name}", assistOutside: "outside {name}", assistLocked: "locked {name}" })[k] || k; }, el: node, config: function () { return { assistant: {} }; } } };
require(' . json_encode($js . 'pg_image_editor_assistant.js') . ');
require(' . json_encode($js . 'pg_image_editor_assistlive.js') . ');
var rect = function (id, name, x) { return { id: id, type: "rect", name: name, x: x, y: 0, w: 50, h: 50, rot: 0, color: "#123456", fill: "solid" }; };
function canvas() {
    var e = new Editor();
    Editor.inits.forEach(function (f) { f.call(e); });
    e.opts = {}; e.sel = []; e.history = new M.History(100);
    e.doc = M.newDocument({ blank: { width: 800, height: 600, background: "#ffffff" } });
    e.doc.layers = [rect("l1", "A", 10), rect("l2", "B", 100)];
    e.assistPictureDraw = function () { this.assistPicTurn++; this.assistPicScene = this.assistSceneMark(); this.assistPic = { data: "jpeg", of: this.doc.scene || "" }; };
    e.assistPictureSoon = function () {};
    return e;
}
var e = canvas();
var send = function (c, id) { var f = c.assistExtra(); c.assistLineSent(id, c.assistAsked); return f; };
var sync = function (asks) { heard.slice().forEach(function (f) { f({}, {}, {}, { status: "success", data: { canvas_asks: asks } }); }); };
var gives = function (ops, first) { reply.take = { status: "success", data: { operations: ops, first: !!first } }; reply.done = { status: "success", data: { kept: true } }; };
var wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms || 150); }); };
var of = function (what) { return told.filter(function (r) { return r.do === what; }); };
var xs = function (c) { return c.doc.layers.map(function (l) { return l.x; }); };
var out = {};
(async function () {
' . $script . '
console.log(JSON.stringify(out));
process.exit(0);
}()).catch(function (error) { console.log(String(error && error.stack)); process.exit(1); });
');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_assistant_canvas_live_canvas_runs_and_says()
{
	$got = assistant_canvas_live_node(<<<'JS'
var other = canvas();
out.live = send(e, 7).canvas_live;
e.doc.layers[1].locked = true;
gives([{ op: 'box', layer: 'l1', x: 200 }, { op: 'box', layer: 'l2', x: 300 }, { op: 'add', type: 'shape', shape: 'rectangle', color: '#ff0000', name: 'New' }], true);
sync([{ key: '5:1', message: 7 }]);
sync([{ key: '5:1', message: 7 }]);
await wait();
var said = of('done')[0], after = JSON.parse(said.canvas);
out.takes = of('take').length;
out.x = [xs(e).slice(0, 2), xs(other)];
out.steps = e.history.past.length;
out.rows = said.rows;
out.layers = after.layers.map(function (l) { return l.name; });
out.picture = after.picture.data;
out.was = JSON.parse(said.was).layers.length;
out.doc = JSON.parse(said.doc).layers.length;
// The answer: its rows and one Undo for all, nothing run again.
var item = { id: 20, asked: 7, canvas: [] };
e.assistUnder(item);
var job = e.assistJobs[20];
out.job = [job.rows.length, job.n, e.assistUndoable(job)];
e.assistUndo(job);
out.undone = xs(e);
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(1, $got['live']);
	pg_assert_same(1, $got['takes'], 'named by two readings, taken once');
	pg_assert_same(array(array(200, 100), array(10, 100)), $got['x'], 'the canvas that did not send the line stays as it was');
	pg_assert_same(2, $got['steps'], 'an undo step each, none for the refused one');
	pg_assert_same(array(array('ok' => true, 'text' => ''), array('ok' => false, 'text' => 'locked B'), array('ok' => true, 'text' => '')), $got['rows']);
	pg_assert_same(array('A', 'B', 'New'), $got['layers']);
	pg_assert_same(array('jpeg', 2, 3), array($got['picture'], $got['was'], $got['doc']));
	pg_assert_same(array(3, 2, true), $got['job']);
	pg_assert_same(array(10, 100), $got['undone']);
}

// Lost on the way, late or cut off: run once in every case.
function test_assistant_canvas_live_canvas_runs_once()
{
	$got = assistant_canvas_live_node(<<<'JS'
var ops = [{ op: 'add', type: 'shape', shape: 'rectangle', color: '#ff0000' }], n = function () { return e.doc.layers.length; };
send(e, 7);
// The answer to "take" is lost: taken again at the next reading.
gives(ops); reply.take = 'lost';
sync([{ key: '5:1', message: 7 }]); await wait(20);
out.lost = n();
gives(ops); reply.done = 'lost';
sync([{ key: '5:1', message: 7 }]); await wait();
out.run = n();
// What it said is lost: said again, not run again.
gives(ops);
sync([{ key: '5:1', message: 7 }]); await wait();
out.again = [n(), of('take').length, of('done').length];
// The answer still carries them: passed over, a later one runs.
e.assistUnder({ id: 20, asked: 7, canvas: [Object.assign({ ask: '5:1' }, ops[0]), Object.assign({ ask: '5:2' }, ops[0]), { op: 'box', layer: 'l1', x: 77 }] });
out.answer = [n(), xs(e)[0], e.assistJobs[20].rows.length, e.assistJobs[20].n];
// While something is dragged the canvas waits for the next reading.
send(e, 8); e.drag = {};
sync([{ key: '6:1', message: 8 }]); await wait(20);
out.drag = of('take').length;
e.drag = null;
sync([{ key: '6:1', message: 8 }]); await wait();
out.free = of('take').length;
// A step of the person's between two calls: no Undo that would take it too.
e.change(function (doc) { doc.layers[0].x = 1; });
sync([{ key: '6:2', message: 8 }]); await wait();
e.assistUnder({ id: 21, asked: 8, canvas: [] });
out.between = [e.assistJobs[21].n, e.assistUndoable(e.assistJobs[21])];
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(2, $got['lost']);
	pg_assert_same(3, $got['run']);
	pg_assert_same(array(3, 2, 2), $got['again']);
	pg_assert_same(array(4, 77, 3, 3), $got['answer']);
	pg_assert_same(array(2, 3), array($got['drag'], $got['free']));
	pg_assert_same(array(2, false), $got['between']);
}

// The assistant asks the person something and goes on with a request of its
// own on the same line: each answer shows what its own request ran.
function test_assistant_canvas_live_canvas_two_answers_of_one_line()
{
	$got = assistant_canvas_live_node(<<<'JS'
send(e, 7);
gives([{ op: 'box', layer: 'l1', x: 20 }]);
sync([{ key: '5:1', message: 7 }]); await wait();
e.assistUnder({ id: 20, asked: 7, canvas: [] });
e.assistUnder({ id: 21, asked: 7, canvas: [] });
gives([{ op: 'box', layer: 'l2', x: 120 }, { op: 'name', layer: 'l2', name: 'C' }]);
sync([{ key: '6:1', message: 7 }]); await wait();
// The talk is drawn again before the second answer is there.
e.assistUnder({ id: 20, asked: 7, canvas: [] });
e.assistUnder({ id: 21, asked: 7, canvas: [] });
e.assistUnder({ id: 22, asked: 7, canvas: [] });
out.jobs = [20, 21, 22].map(function (id) { return e.assistJobs[id] ? e.assistJobs[id].n : 0; });
gives([{ op: 'box', layer: 'l1', x: 30 }]);
sync([{ key: '7:1', message: 7 }]); await wait();
e.finish();
out.gone = of('gone')[0].messages;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array(1, 0, 2), $got['jobs']);
	pg_assert_same(array(7), $got['gone']);
}

// The line's own layers and scene, and a canvas that is closed.
function test_assistant_canvas_live_canvas_scope_scene_and_close()
{
	$got = assistant_canvas_live_node(<<<'JS'
e.sel = ['l2']; e.assistPick = 'selection'; send(e, 7);
gives([{ op: 'add', type: 'shape', shape: 'rectangle', color: '#ff0000', name: 'New' }, { op: 'box', layer: 'l1', x: 5 }]);
sync([{ key: '5:1', message: 7 }]); await wait();
var said = of('done')[0], id = e.doc.layers[2].id;
out.first = [said.rows[1].text, JSON.parse(said.canvas).scope, JSON.parse(said.canvas).layers.map(function (l) { return l.name; })];
gives([{ op: 'box', layer: id, x: 9 }]);
sync([{ key: '5:2', message: 7 }]); await wait();
out.own = [of('done')[1].rows[0].ok, xs(e)[2]];
// Every layer chosen taken away: about none, never about the whole canvas.
gives([{ op: 'remove', layer: 'l2' }, { op: 'remove', layer: id }]);
sync([{ key: '5:3', message: 7 }]); await wait();
out.none = [JSON.parse(of('done')[2].canvas).scope, JSON.parse(of('done')[2].canvas).layers.length];
// The person opens another scene: the line's own is changed and shown.
e.assistPick = 'canvas'; send(e, 8);
e.change(function (doc) { M.sceneAdd(doc, false); });
var open = e.doc.scene;
gives([{ op: 'box', layer: 'l1', x: 44 }]);
sync([{ key: '6:1', message: 8 }]); await wait();
said = JSON.parse(of('done')[3].canvas);
out.scene = [e.doc.scene === open, M.sceneList(e.doc)[0].layers[0].x, said.layers[0].box[0], said.picture.of !== open];
// A scene it adds is where the next call goes on.
gives([{ op: 'scene', name: 'Two' }]);
sync([{ key: '6:2', message: 8 }]); await wait();
gives([{ op: 'add', type: 'shape', shape: 'rectangle', color: '#ff0000', name: 'There' }]);
sync([{ key: '6:3', message: 8 }]); await wait();
out.added = M.sceneList(e.doc).filter(function (s) { return s.name === 'Two'; })[0].layers.map(function (l) { return l.name; });
// Closed: said for the line with no answer yet, and nothing is heard after.
e.assistUnder({ id: 30, asked: 7, canvas: [] });
e.finish();
out.gone = of('gone')[0].messages;
out.heard = heard.length;
var before = told.length;
e.finish();
out.quiet = told.length === before;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('outside A', 'selection', array('B', 'New')), $got['first']);
	pg_assert_same(array(true, 9), $got['own'], 'a layer it added is its own to mend');
	pg_assert_same(array('selection', 0), $got['none']);
	pg_assert_same(array(true, 44, 44, true), $got['scene']);
	pg_assert_same(array('There'), $got['added']);
	pg_assert_same(array(8), $got['gone']);
	pg_assert_same(array(0, true), array($got['heard'], $got['quiet']));
}
