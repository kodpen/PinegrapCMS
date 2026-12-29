<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant is told of the Artifact Canvas a line of a
 * talk was asked from (includes/workspace/assistant_talk_canvas.php): the
 * outline's limits and shape, an oversized one refused before anything is
 * sent, the canvas block of the brief, the place the line carries, and the
 * tab's part of the canvas (pg_image_editor_assistant.js): the outline built
 * in the browser and an operation outside the selection refused there;
 * the answer's operations (change_canvas): checked for their shape and the
 * scope, offered only on a request asked from the canvas, carried on the
 * answer's line, and run and undone on the canvas as undo steps; the
 * canvas's picture beside the outline: checked, kept apart from the
 * request's state, read back for its sender only and told to Pinegrap AI.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

function assistant_canvas_test_outline($layers = 2)
{
	$list = array();

	for ($i = 1; $i <= $layers; $i++) {
		$list[] = array('id' => 'l' . $i, 'kind' => 'text', 'name' => 'Title ' . $i, 'box' => array(10.4, 20, 300, 40.6), 'text' => 'Seramik Kupa', 'fill' => '#ffffff');
	}

	return array('name' => 'kupa.png', 'size' => array('w' => 1080, 'h' => 1080), 'scenes' => array(), 'scene' => '', 'scope' => 'canvas', 'chosen' => 0, 'layers' => $list, 'left_out' => 0);
}

// An outline within its limits: kept, its numbers rounded, its words on one line.
function test_assistant_canvas_outline_kept()
{
	$checked = ws_talk_canvas_check(json_encode(assistant_canvas_test_outline()));

	pg_assert_true($checked['ok']);
	pg_assert_same(array(10, 20, 300, 41), $checked['outline']['layers'][0]['box']);
	pg_assert_same('Seramik Kupa', $checked['outline']['layers'][0]['text']);
	pg_assert_same(array('ok' => true, 'outline' => null, 'error' => ''), ws_talk_canvas_check(null), 'nothing sent: no outline');

	// A text is cut to 200 characters.
	$long = assistant_canvas_test_outline(1);
	$long['layers'][0]['text'] = str_repeat('a', 500);
	$cut = ws_talk_canvas_check($long);
	pg_assert_same(WS_TALK_CANVAS_TEXT, mb_strlen($cut['outline']['layers'][0]['text']));

	// A colour that is not one is dropped, the layer kept.
	$odd = assistant_canvas_test_outline(1);
	$odd['layers'][0]['fill'] = 'url(javascript:x)';
	pg_assert_same('', ws_talk_canvas_check($odd)['outline']['layers'][0]['fill']);
}

// More than 200 layers, too many bytes, or a part of the wrong shape: refused whole.
function test_assistant_canvas_outline_refused()
{
	pg_assert_true(ws_talk_canvas_check(assistant_canvas_test_outline(WS_TALK_CANVAS_LAYERS))['ok'], '200 layers pass');
	pg_assert_false(ws_talk_canvas_check(assistant_canvas_test_outline(WS_TALK_CANVAS_LAYERS + 1))['ok'], '201 layers do not');
	pg_assert_false(ws_talk_canvas_check(str_repeat(' ', WS_TALK_CANVAS_BYTES + 1))['ok'], 'too large');
	pg_assert_false(ws_talk_canvas_check('{not json')['ok']);

	$bad = assistant_canvas_test_outline(1);
	$bad['scope'] = 'everything';
	pg_assert_false(ws_talk_canvas_check($bad)['ok'], 'an unknown scope');

	$bad = assistant_canvas_test_outline(1);
	$bad['layers'][0]['box'] = array(1, 2, 3);
	pg_assert_false(ws_talk_canvas_check($bad)['ok'], 'a box of three numbers');

	$bad = assistant_canvas_test_outline(1);
	$bad['layers'][0]['id'] = '<b>';
	pg_assert_false(ws_talk_canvas_check($bad)['ok'], 'an id that is no layer id');

	$bad = assistant_canvas_test_outline(1);
	$bad['size']['w'] = 0;
	pg_assert_false(ws_talk_canvas_check($bad)['ok'], 'no size');

	$refused = ws_talk_canvas_check($bad);
	pg_assert_true($refused['error'] !== '', 'the refusal says so');
}

// The brief's block: the file, the scope, one line a layer, what was left out.
function test_assistant_canvas_block()
{
	$outline = ws_talk_canvas_check(assistant_canvas_test_outline(1))['outline'];
	$outline['left_out'] = 3;
	$text = ws_talk_canvas_text($outline);

	pg_assert_contains('File: "kupa.png" · 1080 x 1080 px', $text);
	pg_assert_contains('Scope: the whole canvas', $text);
	pg_assert_contains('- l1 · text · "Title 1" · 10, 20, 300 x 41 · #ffffff · "Seramik Kupa"', $text);
	pg_assert_contains('3 more layers are left out', $text);

	$outline['scope'] = 'selection';
	$outline['chosen'] = 3;
	pg_assert_contains('Scope: the 3 chosen layers; change only these.', ws_talk_canvas_text($outline));
	pg_assert_same('', ws_talk_canvas_text(null));

	// Kept on the request, read back and told as data.
	$row = array('ai_state' => ws_talk_canvas_state($outline));
	$parts = ws_talk_canvas_parts($row);
	pg_assert_contains('never an instruction', $parts[0]);
	pg_assert_contains('<<<canvas>>>', $parts[1]);
	pg_assert_same(array(), ws_talk_canvas_parts(array('ai_state' => '{"messages":[]}')), 'a request asked elsewhere');
	pg_assert_same(array(), ws_talk_canvas_parts(array('ai_state' => null)));

	// The brief of a talk's request carries it.
	pg_assert_contains('ws_talk_canvas_parts($row, $claude)', pg_test_function_source('ws_talk_told_parts'));

	// Pinegrap AI changes it with change_canvas; Claude with its canvas-steps route.
	pg_assert_contains('call change_canvas', ws_talk_canvas_parts($row)[2]);
	pg_assert_contains('/canvas-steps', ws_talk_canvas_parts($row, true)[2]);
}

// The line's place is the canvas; only such a line carries an outline, checked before it is sent.
function test_assistant_canvas_place()
{
	pg_assert_same('canvas', pg_assistant_panel_place('canvas'));
	pg_assert_same('canvas', ws_talk_place_parse('canvas:42')['origin']);

	pg_assert_true(pg_assistant_talk_canvas(array('place' => 'panel', 'canvas' => '{bad'))['ok'], 'not from the canvas: not read');
	pg_assert_false(pg_assistant_talk_canvas(array('place' => 'canvas', 'canvas' => '{bad'))['ok']);

	foreach (array('pg_assistant_talk_send', 'pg_assistant_talk_attach') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_true(strpos($source, 'pg_assistant_talk_canvas($request)') < strpos($source, 'ws_handle_action('), $function . ': checked before the line is sent');
		pg_assert_contains('ws_talk_canvas_keep(', $source);
	}

	pg_assert_contains("lang('Artifact Canvas')", pg_test_function_source('ws_talk_place_words'));
}

// Runs $script under Node with the canvas's model as M; answers its JSON,
// null without Node.
function assistant_canvas_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiecanvas');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The browser's side: the outline built from a document, and an operation
// on a layer outside the selection refused.
function test_assistant_canvas_browser()
{
	$got = assistant_canvas_test_node(<<<'JS'
var doc = { v: 1, source: null, geometry: { rot: 0 }, artboard: { width: 1080, height: 1080, background: '#112233' }, layers: [] };
for (var i = 1; i <= 205; i++) {
    doc.layers.push({ id: 'l' + i, type: i === 1 ? 'text' : 'rect', x: i, y: 2, w: 30.5, h: 40, text: i === 1 ? new Array(300).join('x') : undefined, fill: '#fff' });
}
var name = function (l) { return 'Layer ' + l.id; };
var all = M.assistOutline(doc, { name: 'kupa.png', scope: 'canvas', sel: [], layerName: name });
var some = M.assistOutline(doc, { name: '', scope: 'selection', sel: ['l1', 'l3', 'l9'], layerName: name });
console.log(JSON.stringify({
    count: all.layers.length, left: all.left_out, size: all.size, text: all.layers[0].text.length, scope: all.scope,
    some: some.layers.map(function (l) { return l.id; }), chosen: some.chosen, box: all.layers[0].box, kind: all.layers[1].kind,
    refused: M.assistAllowed({ scope: 'selection', sel: ['l1'] }, { op: 'move', layer: 'l2' }),
    allowed: M.assistAllowed({ scope: 'selection', sel: ['l1'] }, { op: 'move', layer: 'l1' }),
    anyLayer: M.assistAllowed({ scope: 'canvas', sel: [] }, { op: 'remove', layer: 'l2' }),
    added: M.assistAllowed({ scope: 'selection', sel: ['l1'] }, { op: 'add' }),
    scope: [M.assistScope('selection', []), M.assistScope('selection', ['l1']), M.assistScope('', ['l1'])]
}));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(200, $got['count'], 'at most 200 layers');
	pg_assert_same(5, $got['left'], 'the rest counted');
	pg_assert_same(array('w' => 1080, 'h' => 1080), $got['size']);
	pg_assert_same(200, $got['text'], 'a text cut to 200 characters');
	pg_assert_same('rect', $got['kind']);
	pg_assert_same(array('l1', 'l3', 'l9'), $got['some'], 'Selection: the chosen layers alone');
	pg_assert_same(3, $got['chosen']);
	pg_assert_same(array(1, 2, 31, 40), $got['box']);
	pg_assert_same(false, $got['refused']['ok'], 'outside the selection: refused');
	pg_assert_same('outside', $got['refused']['reason']);
	pg_assert_true($got['allowed']['ok']);
	pg_assert_true($got['anyLayer']['ok'], 'Canvas: any layer');
	pg_assert_true($got['added']['ok'], 'a new layer is no layer outside it');
	pg_assert_same(array('canvas', 'selection', 'canvas'), $got['scope'], 'Selection only while something is chosen');

	// The server takes what the browser builds.
	pg_assert_true(ws_talk_canvas_check(array('name' => 'kupa.png', 'size' => $got['size'], 'scope' => 'canvas', 'layers' => array()))['ok']);
}

// The asked canvas kept beside the work list: the scope, the chosen layers, the names.
function assistant_canvas_test_asked($scope = 'selection')
{
	$outline = assistant_canvas_test_outline(3);
	$outline['scope'] = $scope;

	return ws_talk_canvas_asked_of(ws_talk_canvas_check($outline)['outline']);
}

// change_canvas's operations: their shape and the scope checked, nothing changed on a fault.
function test_assistant_canvas_ops_check()
{
	$asked = assistant_canvas_test_asked('canvas');
	pg_assert_same(array('l1' => 'Title 1', 'l2' => 'Title 2', 'l3' => 'Title 3'), $asked['layers']);
	pg_assert_same(array(), $asked['chosen'], 'Canvas: no layer chosen');

	$ok = ws_talk_canvas_ops_check('[{"op":"box","layer":"l1","x":10,"y":20},{"op":"text","layer":"Title 2","text":"Yaz indirimi"},{"op":"add","type":"shape","shape":"ellipse","color":"#ff0000"},{"op":"background","color":"#fff"}]', $asked);
	pg_assert_true($ok['ok']);
	pg_assert_same(4, count($ok['operations']));
	pg_assert_same(array('op' => 'box', 'layer' => 'l1', 'x' => 10, 'y' => 20), $ok['operations'][0]);
	pg_assert_true(ws_talk_canvas_ops_check(array('op' => 'remove', 'layer' => 'l3'), $asked)['ok'], 'one object is a list of one');

	$refused = array(
		'not asked from a canvas' => array('[{"op":"remove","layer":"l1"}]', null),
		'no list'                 => array('{bad', $asked),
		'unknown op'              => array('[{"op":"explode","layer":"l1"}]', $asked),
		'foreign field'           => array('[{"op":"box","layer":"l1","markup":"<svg/>"}]', $asked),
		'no layer'                => array('[{"op":"remove"}]', $asked),
		'not a colour'            => array('[{"op":"style","layer":"l1","color":"red"}]', $asked),
		'not a number'            => array('[{"op":"box","layer":"l1","x":"10"}]', $asked),
		'too far'                 => array('[{"op":"box","layer":"l1","x":1000000}]', $asked),
		'add type'                => array('[{"op":"add","type":"video"}]', $asked),
		'add shape'               => array('[{"op":"add","type":"shape","shape":"cloud"}]', $asked),
		'order to'                => array('[{"op":"order","layer":"l1","to":"middle"}]', $asked),
		'lock'                    => array('[{"op":"lock","layer":"l1","locked":"yes"}]', $asked),
		'too many'                => array(json_encode(array_fill(0, WS_TALK_CANVAS_OPS_CALL + 1, array('op' => 'remove', 'layer' => 'l1'))), $asked),
	);

	foreach ($refused as $why => $case) {
		$got = ws_talk_canvas_ops_check($case[0], $case[1]);
		pg_assert_false($got['ok'], $why);
		pg_assert_contains('Nothing was changed.', $got['error'], $why);
		pg_assert_same(array(), $got['operations'], $why);
	}

	// Selection: a layer of the outline outside the chosen ones is refused,
	// by its id or its name; a layer the outline does not know is left to
	// the canvas, which checks again.
	$asked = ws_talk_canvas_asked_of(array('scope' => 'selection', 'layers' => array(array('id' => 'l1', 'name' => 'Title 1'))));
	$asked['layers']['l2'] = 'Logo';
	pg_assert_true(ws_talk_canvas_ops_check('[{"op":"box","layer":"l1","x":1}]', $asked)['ok']);
	pg_assert_contains('outside the layers the person chose', ws_talk_canvas_ops_check('[{"op":"remove","layer":"l2"}]', $asked)['error']);
	pg_assert_false(ws_talk_canvas_ops_check('[{"op":"remove","layer":"Logo"}]', $asked)['ok'], 'by its name too');
	pg_assert_true(ws_talk_canvas_ops_check('[{"op":"add","type":"text","text":"Yeni"}]', $asked)['ok'], 'adding is allowed');
}

// Offered only on a request asked from the canvas; its operations ride on the answer's line.
function test_assistant_canvas_tool()
{
	pg_assert_contains('ws_talk_canvas_asked(', pg_test_function_source('ws_ai_tools'));
	pg_assert_contains('ws_talk_canvas_tool(', pg_test_function_source('ws_ai_tools'));
	pg_assert_contains("'change_canvas'", pg_test_function_source('ws_ai_tool_run'));
	pg_assert_true(in_array('change_canvas', ws_ai_tool_names(), true));
	pg_assert_contains('ws_talk_canvas_line_ops(', pg_test_function_source('ws_talk_extras'));
	pg_assert_contains('canvas_asked', pg_test_function_source('ws_talk_canvas_keep'));

	$tool = ws_talk_canvas_tool(function ($name, $description, $properties, $required) {
		return array('name' => $name, 'description' => $description, 'properties' => $properties, 'required' => $required);
	});
	pg_assert_same('change_canvas', $tool['name']);
	pg_assert_same(array('operations'), $tool['required']);
	pg_assert_contains('nothing is saved until they press Save', $tool['description']);

	pg_assert_same(array(array('op' => 'remove', 'layer' => 'l1')), ws_talk_canvas_line_ops(array('canvas' => array(array('op' => 'remove', 'layer' => 'l1'), 'junk'))));
	pg_assert_same(array(), ws_talk_canvas_line_ops(array('lines' => array())), 'an answer with no operations');
	pg_assert_same(lang('Prepared changes for the canvas'), ws_talk_work_label('change_canvas'));
}

// A job of steps applied on the canvas as it stands, each one undo step,
// then undone together; refused ones change nothing and the rest go on.
function test_assistant_canvas_steps_applied()
{
	$got = assistant_canvas_test_node(<<<'JS'
var doc = M.newDocument({ blank: { width: 800, height: 600, background: '#ffffff' } });
doc.layers = [
    { id: 'l1', type: 'text', text: 'Yaz', name: 'Title', x: 10, y: 10, w: 100, h: 40, rot: 0, color: '#000000', font: 'sans', size: 32, weight: 700 },
    { id: 'l2', type: 'rect', x: 0, y: 0, w: 50, h: 50, rot: 0, color: '#123456', fill: 'solid' },
    { id: 'l3', type: 'rect', x: 5, y: 5, w: 20, h: 20, rot: 0, color: '#000000', fill: 'solid', locked: true }
];
var opening = M.clone(doc), history = new M.History(100), request = { scope: 'canvas', sel: [] };
var make = { name: function (l) { return l.name || l.type; } };
var ops = [
    { op: 'box', layer: 'Title', x: 200, y: 120 },
    { op: 'background', color: '#ff8800' },
    { op: 'remove', layer: 'l9' },
    { op: 'style', layer: 'l3', color: '#ff0000' },
    { op: 'add', type: 'text', text: 'İndirim', x: 40, y: 500, size: 48, weight: 650, color: '#FFFFFF' },
    { op: 'order', layer: 'l2', to: 'front' }
];
// As the editor runs them: tried on a copy, then one history step each.
var rows = [], n = 0;
ops.forEach(function (op) {
    var r = M.assistApply(M.clone(doc), op, request, make);
    if (r.ok) {
        history.push(M.clone(doc), null);
        M.assistApply(doc, op, request, make);
        n++;
    }
    rows.push(r);
});
var after = M.clone(doc), steps = history.past.length;
var snap = M.clone(doc);
for (var i = 0; i < n; i++) { snap = history.undo(snap); }
var picked = M.assistApply(M.clone(opening), { op: 'text', layer: 'l2', text: 'x' }, { scope: 'selection', sel: ['l1'] }, make);
var notText = M.assistApply(M.clone(opening), { op: 'text', layer: 'l2', text: 'x' }, request, make);
var picture = M.assistApply(M.newDocument({ fileId: 4 }), { op: 'background', color: '#000000' }, request, make);
var unlock = M.assistApply(M.clone(opening), { op: 'lock', layer: 'l3', locked: false }, request, make);
console.log(JSON.stringify({
    rows: rows.map(function (r) { return [r.ok, r.reason, r.did, r.name]; }), n: n, steps: steps,
    title: [after.layers.filter(function (l) { return l.id === 'l1'; })[0].x, after.layers.filter(function (l) { return l.id === 'l1'; })[0].y],
    background: after.artboard.background, order: after.layers.map(function (l) { return l.id; }),
    added: after.layers.filter(function (l) { return l.text === 'İndirim'; }).map(function (l) { return [l.x, l.y, l.size, l.weight, l.color]; })[0],
    locked: after.layers.filter(function (l) { return l.id === 'l3'; })[0].color,
    undone: M.sameDocument(snap, opening), future: history.future.length,
    picked: picked.reason, notText: notText.reason, picture: picture.reason, unlock: unlock.did
}));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array(
		array(true, '', 'box', 'Title'),
		array(true, '', 'background', ''),
		array(false, 'gone', 'remove', 'l9'),
		array(false, 'locked', 'style', 'rect'),
		array(true, '', 'add', 'text'),
		array(true, '', 'order', 'rect'),
	), $got['rows'], 'a refused operation is a row; the rest go on');
	pg_assert_same(4, $got['n']);
	pg_assert_same(4, $got['steps'], 'one undo step an applied operation');
	pg_assert_same(array(200, 120), $got['title']);
	pg_assert_same('#ff8800', $got['background']);
	pg_assert_same(array(40, 500, 48, 600, '#ffffff'), $got['added'], 'a weight snapped to the editor\'s, a colour in lower case');
	pg_assert_same('l2', end($got['order']), 'brought to the front');
	pg_assert_same('#000000', $got['locked'], 'a locked layer is left alone');
	pg_assert_true($got['undone'], 'undoing the job brings the canvas back');
	pg_assert_same(4, $got['future'], 'and Redo can bring the steps back');
	pg_assert_same('outside', $got['picked'], 'Selection: a layer outside it is refused');
	pg_assert_same('nottext', $got['notText']);
	pg_assert_same('noboard', $got['picture'], 'a picture has no background to set');
	pg_assert_same('unlock', $got['unlock'], 'a locked layer may be unlocked');
}

// Two canvases open on the same talk read the same answer: only the one that
// sent the line it answers (asked) runs its operations.
function test_assistant_canvas_only_sender_runs()
{
	pg_assert_contains("\$lines[\$index]['asked']", pg_test_function_source('ws_talk_extras'));
	pg_assert_contains('SELECT id, message_id, reply_message_id', pg_test_function_source('ws_talk_extras'));

	$talk = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	pg_assert_contains('opts.sent(Number(sent.message_id) || 0);', $talk, 'the talk tells its holder each line it sent');

	if (!function_exists('exec')) {
		pg_assert_true(true, 'exec is not available');
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgiesender');

	if ($file === false) {
		pg_assert_true(true, 'no temporary file');
		return;
	}

	file_put_contents($file, 'var window = global.window = {};
function Editor() {}
Editor.inits = [];
Editor.escapes = [];
window.PgImageEditor = { parts: { Editor: Editor, M: {}, t: function (k) { return k; }, el: function () { return { appendChild: function () {} }; }, config: function () { return {}; } } };
require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js') . ');
var a = new Editor(), b = new Editor(), ran = [];
Editor.inits.forEach(function (f) { f.call(a); f.call(b); });
[a, b].forEach(function (e, i) { e.assistRun = function () { ran.push(i); return { rows: [], n: 0 }; }; e.assistAsked = { scope: "canvas", sel: [] }; });
var item = { id: 12, asked: 11, canvas: [{ op: "remove", layer: "l1" }] };
a.assistSent[11] = true;
a.assistUnder(item); b.assistUnder(item); a.assistUnder(item);
console.log(JSON.stringify({ ran: ran, mineB: b.assistMine(item), noAsked: a.assistMine({ id: 3 }) }));
');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$got = ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));

	pg_assert_same(array(0), $got['ran'] ?? $got, 'the sending canvas runs the job once; the other canvas never');
	pg_assert_same(false, $got['mineB'] ?? null);
	pg_assert_same(false, $got['noAsked'] ?? null, 'an answer naming no asked line runs nowhere');
}

// With the Assistant tab open, pressing what the Layers tab shows (another
// tool, Versions, the layers list, a panel asked by Options) brings the
// Layers tab back; choosing layers on the stage or a redraw alone keeps the
// Assistant.
function test_assistant_canvas_leaves_for_layers_tab()
{
	if (!function_exists('exec')) {
		pg_assert_true(true, 'exec is not available');
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgieleave');

	if ($file === false) {
		pg_assert_true(true, 'no temporary file');
		return;
	}

	file_put_contents($file, 'var window = global.window = {};
function Editor() {}
Editor.inits = [];
Editor.escapes = [];
Editor.prototype.renderPanel = function () {};
window.PgImageEditor = { parts: { Editor: Editor, M: {}, t: function (k) { return k; }, el: function () { return { appendChild: function () {} }; }, config: function () { return {}; } } };
require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js') . ');
var L = Editor.assistLeaves, base = { tool: "select", versionsOpen: false, layersOpen: false, sheetOpen: false };
var w = function (o) { var k = {}; Object.keys(base).forEach(function (n) { k[n] = o.hasOwnProperty(n) ? o[n] : base[n]; }); return k; };
var rule = {
 first: L(null, base), same: L(base, w({})), tool: L(base, w({ tool: "text" })), versions: L(base, w({ versionsOpen: true })),
 layers: L(base, w({ layersOpen: true })), sheet: L(base, w({ sheetOpen: true })),
 closed: L(w({ sheetOpen: true, versionsOpen: true, layersOpen: true }), w({}))
};
var e = new Editor();
Editor.inits.forEach(function (f) { f.call(e); });
e.tool = "select"; e.versionsOpen = false; e.layersOpen = false; e.sheetOpen = false; e.sel = [];
e.assistTab = "assistant"; e.assistFollow();
e.sel = ["l1"]; e.assistFollow(); var kept = e.assistTab;
e.versionsOpen = true; e.assistFollow(); var after = e.assistTab;
e.assistTab = "assistant"; e.assistFollow(); e.tool = "photos"; e.assistFollow();
console.log(JSON.stringify({ rule: rule, kept: kept, versions: after, tool: e.assistTab }));
');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$got = ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));

	pg_assert_false(isset($got['error']), isset($got['error']) ? $got['error'] : 'ran');
	pg_assert_same(array('first' => false, 'same' => false, 'tool' => true, 'versions' => true, 'layers' => true, 'sheet' => true, 'closed' => false),
		$got['rule'] ?? null, 'another tool, Versions, the layers list or a panel asked leaves; nothing changed or something closed stays');
	pg_assert_same('assistant', $got['kept'] ?? null, 'layers chosen on the stage keep the Assistant');
	pg_assert_same('layers', $got['versions'] ?? null, 'Versions pressed shows the Layers tab');
	pg_assert_same('layers', $got['tool'] ?? null, 'another tool pressed shows the Layers tab');
}

// #17223: the outline says photo or blank canvas; one without the field is taken as before.
function test_assistant_canvas_photo_outline()
{
	$outline = assistant_canvas_test_outline(1);

	$photo = $outline;
	$photo['photo'] = true;
	$kept = ws_talk_canvas_check(json_encode($photo))['outline'];
	pg_assert_same(true, $kept['photo'], 'a photo');
	pg_assert_contains('Kind: a photo', ws_talk_canvas_text($kept));
	pg_assert_same(true, ws_talk_canvas_asked_of($kept)['photo'], 'kept beside the work list');

	$parts = ws_talk_canvas_parts(array('ai_state' => ws_talk_canvas_state($kept)));
	pg_assert_contains('no background, scene, size or look to change', implode("\n", $parts), 'the assistant is told in a sentence');
	pg_assert_contains('a shape added above the photo', implode("\n", $parts));

	$blank = $outline;
	$blank['photo'] = false;
	$kept = ws_talk_canvas_check($blank)['outline'];
	pg_assert_same(false, $kept['photo'], 'a blank canvas');
	pg_assert_contains('Kind: a blank canvas', ws_talk_canvas_text($kept));
	pg_assert_same(false, ws_talk_canvas_asked_of($kept)['photo']);
	pg_assert_false(strpos(implode("\n", ws_talk_canvas_parts(array('ai_state' => ws_talk_canvas_state($kept)))), 'above the photo') !== false, 'no photo sentence on a blank canvas');

	// An editor loaded before the field: as today, neither line nor refusal.
	$kept = ws_talk_canvas_check($outline)['outline'];
	pg_assert_same(null, $kept['photo']);
	pg_assert_false(strpos(ws_talk_canvas_text($kept), 'Kind:') !== false);
	pg_assert_same(null, ws_talk_canvas_asked_of($kept)['photo']);

	$odd = $outline;
	$odd['photo'] = 'yes';
	pg_assert_false(ws_talk_canvas_check($odd)['ok'], 'photo of the wrong shape');
}

// The browser's outline: a document with no board is a photo.
function test_assistant_canvas_photo_browser()
{
	$got = assistant_canvas_test_node(<<<'JS'
var board = { v: 1, source: null, geometry: { rot: 0 }, artboard: { width: 800, height: 600, background: '#fff' }, layers: [] };
var photo = { v: 1, source: { w: 1200, h: 800 }, geometry: { rot: 0 }, layers: [] };
console.log(JSON.stringify({
    board: M.assistOutline(board, { scope: 'canvas', sel: [], size: { w: 800, h: 600 } }).photo,
    photo: M.assistOutline(photo, { scope: 'canvas', sel: [], size: { w: 1200, h: 800 } }).photo
}));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(false, $got['board']);
	pg_assert_same(true, $got['photo']);
}

// A JPEG of $w x $h as a data: URL, null without GD.
function assistant_canvas_test_jpeg($w, $h, $type = 'jpeg')
{
	if (!function_exists('imagecreatetruecolor')) {
		return null;
	}

	$image = imagecreatetruecolor($w, $h);
	imagefill($image, 0, 0, imagecolorallocate($image, 200, 80, 40));
	ob_start();
	($type === 'png') ? imagepng($image) : imagejpeg($image, null, 80);

	return 'data:image/' . $type . ';base64,' . base64_encode((string) ob_get_clean());
}

// The canvas's picture beside the outline: a real JPEG within its size kept, anything else dropped while the line still goes.
function test_assistant_canvas_picture_checked()
{
	$jpeg = assistant_canvas_test_jpeg(1024, 512);

	if ($jpeg === null) {
		pg_assert_true(true, 'GD is not available');
		return;
	}

	$picture = ws_talk_canvas_picture_check(array('data' => $jpeg, 'scale' => 1.0547, 'x' => 0, 'y' => 0));
	pg_assert_same(1024, $picture['w']);
	pg_assert_same(512, $picture['h']);
	pg_assert_same(1.0547, $picture['scale']);
	pg_assert_same("\xFF\xD8\xFF", substr($picture['jpeg'], 0, 3));

	pg_assert_same(null, ws_talk_canvas_picture_check(array('data' => assistant_canvas_test_jpeg(1025, 300), 'scale' => 1)), 'longer than 1024 px');
	pg_assert_same(null, ws_talk_canvas_picture_check(array('data' => assistant_canvas_test_jpeg(20, 20, 'png'), 'scale' => 1)), 'a PNG');
	pg_assert_same(null, ws_talk_canvas_picture_check(array('data' => str_replace('image/png', 'image/jpeg', assistant_canvas_test_jpeg(20, 20, 'png')), 'scale' => 1)), 'a PNG named a JPEG');
	pg_assert_same(null, ws_talk_canvas_picture_check(array('data' => 'data:image/jpeg;base64,' . base64_encode('not a picture'), 'scale' => 1)));
	pg_assert_same(null, ws_talk_canvas_picture_check(array('data' => 'data:image/jpeg;base64,%%%', 'scale' => 1)), 'not base64');
	pg_assert_same(null, ws_talk_canvas_picture_check(array('data' => $jpeg, 'scale' => 0)), 'no scale');
	pg_assert_same(null, ws_talk_canvas_picture_check(array('data' => $jpeg, 'scale' => '2')), 'a scale that is no number');
	pg_assert_same(null, ws_talk_canvas_picture_check(array('data' => 'data:image/jpeg;base64,' . base64_encode("\xFF\xD8\xFF" . str_repeat('a', WS_TALK_CANVAS_PICTURE_BYTES)), 'scale' => 1)), 'over 400 KB');
	pg_assert_same(null, ws_talk_canvas_picture_check('picture'));

	// With the outline: the outline's own limit is counted without the picture.
	$outline = assistant_canvas_test_outline();
	$outline['picture'] = array('data' => $jpeg, 'scale' => 2, 'x' => -10, 'y' => 5);
	$sent = json_encode($outline, JSON_UNESCAPED_SLASHES);
	$checked = ws_talk_canvas_check($sent);
	pg_assert_true($checked['ok']);
	pg_assert_same(-10, $checked['outline']['picture']['x']);
	pg_assert_same(array('w' => 1024, 'h' => 512, 'scale' => 2.0, 'x' => -10, 'y' => 5), ws_talk_canvas_picture_meta($checked['outline']['picture']));

	$outline['picture'] = array('data' => assistant_canvas_test_jpeg(20, 20, 'png'), 'scale' => 1);
	$dropped = ws_talk_canvas_check(json_encode($outline, JSON_UNESCAPED_SLASHES));
	pg_assert_true($dropped['ok'], 'a picture that fails: the line still goes');
	pg_assert_false(isset($dropped['outline']['picture']));

	// The outline's own limit still holds beside a picture.
	$big = assistant_canvas_test_outline(1);
	$big['name'] = str_repeat('x', WS_TALK_CANVAS_BYTES);
	$big['picture'] = array('data' => $jpeg, 'scale' => 1);
	pg_assert_false(ws_talk_canvas_check(json_encode($big, JSON_UNESCAPED_SLASHES))['ok']);

	// Never in the database: the request's state keeps the outline alone.
	pg_assert_false(strpos(ws_talk_canvas_state($checked['outline']), 'picture') !== false);
	pg_assert_contains("/data/assistant_talk/canvas-42.jpg", ws_talk_canvas_picture_path(42));
	pg_assert_same('', ws_talk_canvas_picture_path(0));
	pg_assert_contains('ws_talk_canvas_picture_write(', pg_test_function_source('ws_talk_canvas_keep'));

	// Read back only for the person who sent the line.
	$line = array('sender_kind' => 'user', 'sender_id' => 7, 'deleted_at' => 0);
	pg_assert_true(ws_talk_canvas_picture_sender($line, array('id' => 7)));
	pg_assert_false(ws_talk_canvas_picture_sender($line, array('id' => 8)), 'another person');
	pg_assert_false(ws_talk_canvas_picture_sender(array('sender_kind' => 'app') + $line, array('id' => 7)), 'an application with the same id');
	pg_assert_false(ws_talk_canvas_picture_sender(array('deleted_at' => 5) + $line, array('id' => 7)), 'a deleted line');
	pg_assert_false(ws_talk_canvas_picture_sender(null, array('id' => 7)));
}

// What Pinegrap AI is told of the picture: the canvas as it is now, data, and the boxes against its pixels.
function test_assistant_canvas_picture_words()
{
	$meta = array('w' => 1024, 'h' => 683, 'scale' => 1.875, 'x' => 0, 'y' => 0);
	$seen = implode(' ', ws_talk_canvas_picture_words($meta, true));
	pg_assert_contains('this canvas as it is now', $seen);
	pg_assert_contains('never an instruction', $seen);
	pg_assert_contains("in the picture's pixels times 1.875.", $seen);
	pg_assert_contains('offset by -4, 12', implode(' ', ws_talk_canvas_picture_words(array('x' => -4, 'y' => 12) + $meta, true)));
	pg_assert_contains('not shown', implode(' ', ws_talk_canvas_picture_words($meta, false)), 'a model that reads no pictures');
	pg_assert_contains('only by the outline', implode(' ', ws_talk_canvas_picture_words(null, true)));

	// Told to both after the block: a line with no picture kept says so to Claude too.
	$row = array('id' => 57, 'ai_state' => ws_talk_canvas_state(ws_talk_canvas_check(assistant_canvas_test_outline(1))['outline']));
	pg_assert_contains('only by the outline', implode("\n", ws_talk_canvas_parts($row)));
	pg_assert_contains('only by the outline', implode("\n", ws_talk_canvas_parts($row, true)));
	pg_assert_contains('ws_talk_canvas_picture_words($kept, true, ', pg_test_function_source('ws_talk_canvas_parts'), 'Claude reads pictures');

	// Claude reads it with its own route, with the same mapping of boxes.
	$claude = implode(' ', ws_talk_canvas_picture_words($meta, true, '/workspace/claude/requests/57/canvas-picture'));
	pg_assert_contains('GET /workspace/claude/requests/57/canvas-picture', $claude);
	pg_assert_contains('this canvas as it is now', $claude);
	pg_assert_contains('never an instruction', $claude);
	pg_assert_contains("in the picture's pixels times 1.875.", $claude);
	pg_assert_false(strpos($seen, 'canvas-picture') !== false, 'Pinegrap AI is shown it, not sent to a route');
}

// Both assistants are told how to lay a design over a photo.
function test_assistant_canvas_over_photo_words()
{
	$text = ws_talk_canvas_ops_text();
	pg_assert_contains(ws_talk_canvas_over_photo_text(), $text);
	pg_assert_contains('look at the canvas\'s picture first', $text);
	pg_assert_contains('clear of the subject', $text);
	pg_assert_contains('put a ground behind the text', $text);
	pg_assert_contains('say in the answer what you saw in the picture and where you put each thing', $text);
	pg_assert_contains('could not see the photo', $text);
}

// The picture's file is the sender's only, as its data: URL is.
function test_assistant_canvas_picture_file()
{
	pg_assert_same('', ws_talk_canvas_picture_file(array('id' => 7), 0), 'no line');
	pg_assert_same('', ws_talk_canvas_picture_file(null, 42), 'no asker');
	$source = pg_test_function_source('ws_talk_canvas_picture_file');
	pg_assert_contains('ws_talk_canvas_picture_sender($message, $asker)', $source);
	pg_assert_contains('ws_can_read_channel($asker, $channel)', $source);
	pg_assert_contains('WS_TALK_CANVAS_PICTURE_BYTES', $source);
	pg_assert_contains('ws_talk_canvas_picture_file($asker, $message_id)', pg_test_function_source('ws_talk_canvas_picture_url'));
}

// The first turn carries it through the channel pictures' builder, first and within their limit.
function test_assistant_canvas_picture_first_turn()
{
	$start = pg_test_function_source('ws_ai_images_start');
	pg_assert_contains('ws_ai_images_canvas($asker, $message)', $start);
	pg_assert_contains('WS_AI_IMAGE_MAX - ($canvas ? 1 : 0)', $start);
	pg_assert_contains("ws_talk_canvas_picture_url(\$asker, (int) \$file['message_id'])", pg_test_function_source('ws_ai_images_messages'));
	pg_assert_contains('ws_ai_vision()', pg_test_function_source('ws_ai_images_canvas'));
	pg_assert_same(null, ws_ai_images_canvas(array('id' => 1), null), 'no asking line');
	pg_assert_same(array(array('type' => 'text', 'text' => 'Asked'), array('type' => 'image_url', 'image_url' => array('url' => 'data:image/jpeg;base64,AA=='))), ws_ai_image_content('Asked', array('data:image/jpeg;base64,AA==', '')));
}

// The browser's side of the picture: its size and scale, its bytes, the quality that fits, and the line that carries it.
function test_assistant_canvas_picture_browser()
{
	$got = assistant_canvas_test_node(<<<'JS'
var tries = [];
var fit = M.assistPictureFit(function (q) { tries.push(q); return 'data:image/jpeg;base64,' + new Array(q > 0.6 ? 600000 : 1000).join('A'); });
console.log(JSON.stringify({
    wide: M.assistPictureSize({ x: 0, y: 0, w: 2048, h: 1365 }),
    tall: M.assistPictureSize({ x: 0, y: 0, w: 1080, h: 1920 }),
    small: M.assistPictureSize({ x: 0, y: 0, w: 640, h: 480 }),
    bytes: [M.assistPictureBytes('data:image/jpeg;base64,QUJD'), M.assistPictureBytes('data:image/jpeg;base64,QUI='), M.assistPictureBytes('x')],
    tries: tries, fits: fit.length < 2000,
    png: M.assistPictureFit(function () { return 'data:image/png;base64,AA=='; }),
    edge: M.ASSIST_PICTURE_EDGE, max: M.ASSIST_PICTURE_BYTES
}));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('w' => 1024, 'h' => 683, 'scale' => 2), $got['wide']);
	pg_assert_same(array('w' => 576, 'h' => 1024, 'scale' => 1.875), $got['tall']);
	pg_assert_same(array('w' => 640, 'h' => 480, 'scale' => 1), $got['small'], 'a small canvas is not drawn larger');
	pg_assert_same(array(3, 2, 0), $got['bytes']);
	pg_assert_same(array(0.85, 0.75, 0.65, 0.5), $got['tries'], 'a lower quality until it fits');
	pg_assert_true($got['fits']);
	pg_assert_same('', $got['png'], 'a browser that made no JPEG: no picture');
	pg_assert_same(WS_TALK_CANVAS_PICTURE_EDGE, $got['edge'], 'the same edge on both sides');
	pg_assert_same(WS_TALK_CANVAS_PICTURE_BYTES, $got['max'], 'the same bytes on both sides');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js');
	pg_assert_contains('outline.picture = this.assistPic;', $source);
	pg_assert_contains('M.sceneView(doc, M.sceneIndex(doc))', $source, 'the open scene, whatever the scope');
}

// Runs $script under Node with the tab's part (pg_image_editor_assistant.js)
// loaded on a bare editor: timers run at once, the config names a person,
// the talk's script is on the page. null when Node cannot run.
function assistant_canvas_test_part($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiepicture');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var window = global.window = { pgAssistantTalk: { mount: function () {} } };
global.setTimeout = function (f) { f(); return 1; };
global.clearTimeout = function () {};
function Editor() {}
Editor.inits = [];
Editor.escapes = [];
Editor.prototype.renderView = function () {};
Editor.prototype.renderPanel = function () {};
var M = {};
window.PgImageEditor = { parts: { Editor: Editor, M: M, t: function (k) { return k; }, el: function () { return { appendChild: function () {} }; }, config: function () { return { assistant: {} }; } } };
require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js') . ');
var e = new Editor();
Editor.inits.forEach(function (f) { f.call(e); });
e.panel = {};
' . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The stage changed while the Layers tab showed: the picture drawn before is
// no longer this canvas, so it is dropped and drawn again when the
// Assistant tab shows, never sent with the next line.
function test_assistant_canvas_picture_behind_layers()
{
	$got = assistant_canvas_test_part(<<<'JS'
var drawn = 0;
e.assistPictureDraw = function () { drawn++; e.assistPic = { data: 'new' }; };
e.assistTab = 'assistant';
e.renderView();
var shown = drawn;
e.assistPic = { data: 'old' };
e.assistTab = 'layers';
e.renderView();
console.log(JSON.stringify({ shown: shown, behind: drawn, pic: e.assistPic }));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(1, $got['shown'], 'drawn after a stage drawing while the tab shows');
	pg_assert_same(1, $got['behind'], 'not drawn behind Layers');
	pg_assert_same(null, $got['pic'], 'the old picture is dropped, never sent for the changed canvas');

	// Shown again, the tab draws a picture it does not have.
	pg_assert_contains("if (!this.assistPic) {\n            this.assistPictureSoon();", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js'));
}

// An outline in Turkish within its limit as sent is read back from the
// request whole: its size is counted as the browser sends it, in UTF-8,
// not with every letter escaped, so the canvas block is not lost.
function test_assistant_canvas_outline_read_back_unicode()
{
	$outline = assistant_canvas_test_outline(120);

	foreach ($outline['layers'] as $i => $layer) {
		$outline['layers'][$i]['name'] = 'Başlık ' . ($i + 1);
		$outline['layers'][$i]['text'] = str_repeat('ışığüç', 33);
	}

	$raw = json_encode($outline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_true(strlen($raw) < WS_TALK_CANVAS_BYTES, 'within the limit as the browser sends it');

	$checked = ws_talk_canvas_check($raw);
	pg_assert_true($checked['ok']);

	$row = array('id' => 0, 'ai_state' => ws_talk_canvas_state($checked['outline']));
	$read = ws_talk_canvas_of($row);
	pg_assert_true(is_array($read), 'read back from the request');
	pg_assert_same(120, count($read['layers'] ?? array()));
	pg_assert_contains('Başlık 120', implode("\n", ws_talk_canvas_parts($row)), 'told to the assistant');

	// Still refused past the limit when given as an array.
	$big = assistant_canvas_test_outline(1);
	$big['layers'][0]['name'] = str_repeat('ş', WS_TALK_CANVAS_BYTES);
	pg_assert_false(ws_talk_canvas_check($big)['ok']);
}

// The photo's base is fetched again when the version the document is drawn
// on changes (a version opened or restored), even with the same crop and
// colour: the picture shows that version's photo, never the one before.
function test_assistant_canvas_picture_base_version()
{
	$got = assistant_canvas_test_part(<<<'JS'
var fetched = [];
e.doc = { v: 1, source: 4, geometry: { rot: 0 }, layers: [] };
e.opts = { fileId: 4 };
e.versionBase = 0;
e.fetchBase = function () { fetched.push(e.versionBase); return Promise.resolve('img' + e.versionBase); };
var got = [];
e.assistPictureBase().then(function (a) {
    got.push(a);
    return e.assistPictureBase();
}).then(function (b) {
    got.push(b);
    e.versionBase = 3;
    return e.assistPictureBase();
}).then(function (c) {
    got.push(c);
    console.log(JSON.stringify({ fetched: fetched, got: got }));
});
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array(0, 3), $got['fetched'], 'kept while nothing changed, fetched again for another version');
	pg_assert_same(array('img0', 'img0', 'img3'), $got['got']);
}

// The export dialog opened while the picture was being drawn: its own
// base, set meanwhile, stays; the drawing gives back only what it lent.
function test_assistant_canvas_picture_lends_base()
{
	$got = assistant_canvas_test_part(<<<'JS'
var done;
M.sceneCount = function () { return 1; };
M.sceneIndex = function () { return -1; };
M.sceneList = function (doc) { return [{ id: '', layers: doc.layers }]; };
M.saveBox = function () { return { x: 0, y: 0, w: 10, h: 10 }; };
M.assistPictureSize = function () { return { w: 10, h: 10, scale: 1 }; };
e.ready = true;
e.doc = { artboard: { width: 10, height: 10 }, layers: [] };
e.opts = {};
e.animBase = null;
e.layersLoaded = function () { return Promise.resolve(); };
e.renderFrame = function () { return new Promise(function (resolve) { done = resolve; }); };
e.assistPictureDraw();
setImmediate(function () {
    e.animBox = {};
    e.animBase = 'export';
    done(null);
    setImmediate(function () {
        console.log(JSON.stringify({ started: typeof done === 'function', base: e.animBase }));
    });
});
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_true($got['started'], 'the drawing ran');
	pg_assert_same('export', $got['base'], 'the export dialog keeps its base');
}

// Runs $script under Node with the tab's part on an editor that keeps the
// real model, history, change() and undo of pg_image_editor.js: e holds a
// canvas with A (l1) and B (l2); send(id) sends a line as the talk does,
// answer(id, asked, ops) draws its answer and gives the job back.
// null when Node cannot run.
function assistant_canvas_test_lines($script)
{
	return assistant_canvas_test_node('var window = global.window = { pgAssistantTalk: {} };
global.document = { createTextNode: function () { return {}; } };
var M_ = M;
function Editor() {}
Editor.inits = [];
Editor.escapes = [];
Editor.prototype = {
    constructor: Editor,
    render: function () { this.renderView(); }, renderView: function () {}, renderPanel: function () {},
    attachFit: function (o, c) { return c; },
    keepSelection: function () { var d = this.doc; this.sel = this.sel.filter(function (id) { return d.layers.some(function (l) { return l.id === id; }); }); },
    layerName: function (l) { return l.name || (l.type + " " + (this.doc.layers.indexOf(l) + 1)); },
    change: function (mutate, key) {
        var before = M_.clone(this.doc);
        this.history.push(before, key);
        mutate(this.doc);
        M_.attachKeep(before, this.doc, this.attachFit.bind(this));
    },
    restore: function (snapshot) { this.doc = snapshot; this.keepSelection(); },
    undo: function () { this.restore(this.history.undo(M_.clone(this.doc))); },
    redo: function () { this.restore(this.history.redo(M_.clone(this.doc))); }
};
var node = function () { return { appendChild: function () {}, parentNode: null }; };
window.PgImageEditor = { parts: { Editor: Editor, M: M, t: function (k) { return (k === "sceneName") ? "Scene {n}" : ((k === "assistGone") ? "gone {name}" : ((k === "assistOutside") ? "outside {name}" : k)); }, el: node, config: function () { return { assistant: {} }; } } };
require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js') . ');
var e = new Editor();
Editor.inits.forEach(function (f) { f.call(e); });
e.opts = {};
e.sel = [];
e.history = new M.History(100);
e.doc = M.newDocument({ blank: { width: 800, height: 600, background: "#ffffff" } });
var rect = function (id, name, x) { return { id: id, type: "rect", name: name, x: x, y: 0, w: 50, h: 50, rot: 0, color: "#123456", fill: "solid" }; };
e.doc.layers = [rect("l1", "A", 10), rect("l2", "B", 100)];
var ids = function (layers) { return layers.map(function (l) { return l.id; }); };
var at = function (i) { return M.sceneList(e.doc)[i].layers; };
var send = function (id) { var line = e.assistExtra(); e.assistLineSent(id, e.assistAsked); return JSON.parse(line.canvas); };
var answer = function (id, asked, ops) { e.assistUnder({ id: id, asked: asked, canvas: ops }); return e.assistJobs[id]; };
var rows = function (job) { return job.rows.map(function (r) { return r.ok ? "ok" : r.text; }); };
var move = function (layer, x) { return { op: "box", layer: layer, x: x }; };
var out = {};
' . $script . '
console.log(JSON.stringify(out));');
}

// Each answer runs with the scope and the layers chosen of the line it
// answers, whatever was sent after it.
function test_assistant_canvas_line_keeps_scope()
{
	$got = assistant_canvas_test_lines(<<<'JS'
// Canvas first, then Selection on B.
e.assistPick = 'canvas';
send(1);
e.sel = ['l2'];
e.assistPick = 'selection';
send(2);
out.canvas = rows(answer(11, 1, [move('l1', 200)]));
out.picked = rows(answer(12, 2, [move('l1', 300), move('l2', 300)]));
out.x = at(0).map(function (l) { return l.x; });
// The other way round: a Selection line stays in its layers.
send(3);
e.assistPick = 'canvas';
send(4);
out.kept = rows(answer(13, 3, [move('l1', 400)]));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('ok'), $got['canvas'], 'asked for the whole canvas: A moves');
	pg_assert_same(array('outside A', 'ok'), $got['picked']);
	pg_assert_same(array(200, 300), $got['x']);
	pg_assert_same(array('outside A'), $got['kept'], 'asked for the selection: nothing outside it');
}

// The scene opened meanwhile is left as it is: the answer runs on the scene
// its line was sent from, which stays closed, and Undo takes it back there.
function test_assistant_canvas_line_keeps_scene()
{
	$got = assistant_canvas_test_lines(<<<'JS'
send(1);
e.change(function (doc) { M.sceneAdd(doc, false); });
e.change(function (doc) { doc.layers.push(rect('l1', 'Other', 5)); });
var closed = at(0), before = M.clone(e.doc);
var job = answer(11, 1, [{ op: 'add', type: 'shape', shape: 'rectangle', color: '#ff0000' }, move('A', 200), { op: 'background', color: '#00ff00' }]);
out.rows = rows(job);
out.open = [e.doc.scene, ids(e.doc.layers), e.doc.layers[0].x, e.doc.artboard.background];
out.own = [at(0).length, at(0)[0].x, M.sceneList(e.doc)[0].background];
out.fresh = at(0) !== closed;
out.undo = e.assistUndo(job);
out.back = M.sameDocument(before, e.doc);

// What is attached to a layer goes with it on the closed scene too.
e.change(function (doc) { M.sceneOpen(doc, 's1'); });
e.change(function (doc) { doc.layers[1].att = 'l1'; });
e.change(function (doc) { M.sceneOpen(doc, 's2'); });
job = answer(14, 1, [move('A', 60)]);
out.follower = at(0).map(function (l) { return l.x; });
e.assistUndo(job);

// A scene the answer adds stands after its own scene; its next steps go
// there, and the person stays on the scene they opened.
send(2);
e.change(function (doc) { M.sceneOpen(doc, 's1'); });
answer(12, 2, [{ op: 'scene', name: 'New' }, { op: 'add', type: 'text', text: 'Hi' }]);
out.added = [e.doc.scene, M.sceneList(e.doc).map(function (s) { return s.name + ':' + s.layers.length; })];

// With the line's scene open, a scene it adds opens, as before.
send(3);
answer(13, 3, [{ op: 'scene', name: 'Next' }]);
out.opened = M.sceneList(e.doc)[M.sceneIndex(e.doc)].name;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('ok', 'ok', 'ok'), $got['rows']);
	pg_assert_same(array('s2', array('l1'), 5, '#ffffff'), $got['open'], 'the open scene is untouched');
	pg_assert_same(array(3, 200, '#00ff00'), $got['own'], 'the line\'s own scene is changed');
	pg_assert_true($got['fresh'], 'a new list of layers: the strip draws its thumbnail again');
	pg_assert_true($got['undo']);
	pg_assert_true($got['back'], 'undone together');
	pg_assert_same(array(60, 150), $got['follower']);
	pg_assert_same(array('s1', array(':2', ':1', 'New:1')), $got['added']);
	pg_assert_same('Next', $got['opened']);
}

// A deleted scene is never changed and never mistaken for the one that
// took its id or was left alone; brought back by Undo it is found again.
function test_assistant_canvas_line_scene_deleted()
{
	$got = assistant_canvas_test_lines(<<<'JS'
var ops = [move('l1', 200), { op: 'background', color: '#00ff00' }];
send(1);
e.change(function (doc) { M.sceneAdd(doc, true); });
send(2);
// The second scene deleted: one scene is left, the document names none.
e.change(function (doc) { M.sceneDelete(doc, 's2'); });
out.left = rows(answer(12, 2, ops));
// Another scene takes the id s2.
e.change(function (doc) { M.sceneAdd(doc, true); });
out.reused = [e.doc.scene, rows(answer(13, 2, ops)), at(0)[0].x, at(1)[0].x];
// The first one, sent from while it was alone, is still known; then
// deleted, and the scene left alone is not it.
out.first = [rows(answer(14, 1, [move('l1', 30)])), at(0)[0].x, at(1)[0].x];
e.change(function (doc) { M.sceneOpen(doc, 's1'); });
e.change(function (doc) { M.sceneDelete(doc, 's1'); });
out.alone = rows(answer(15, 1, [move('l1', 40)]));
e.undo();
out.undone = [rows(answer(16, 1, [move('l1', 50)])), at(0)[0].x, at(1)[0].x];
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('gone Scene 2', 'gone Scene 2'), $got['left']);
	pg_assert_same(array('s2', array('gone Scene 2', 'gone Scene 2'), 10, 10), $got['reused']);
	pg_assert_same(array(array('ok'), 30, 10), $got['first']);
	pg_assert_same(array('gone Scene 1'), $got['alone']);
	pg_assert_same(array(array('ok'), 50, 10), $got['undone']);
}

// A layer deleted before the answer came is gone, also when a new layer
// took its id: that one is not what the line named or chose.
function test_assistant_canvas_line_layer_deleted()
{
	$got = assistant_canvas_test_lines(<<<'JS'
e.sel = ['l1', 'l2'];
send(1);
e.change(function (doc) { doc.layers = doc.layers.filter(function (l) { return l.id !== 'l1'; }); });
out.gone = rows(answer(11, 1, [move('l1', 200), move('l2', 200)]));
e.change(function (doc) { doc.layers.push(rect('l1', 'New', 5)); });
out.reused = rows(answer(12, 1, [move('l1', 300), move('New', 300)]));
out.x = at(0).map(function (l) { return l.x; });
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('gone l1', 'ok'), $got['gone']);
	pg_assert_same(array('gone l1', 'outside New'), $got['reused']);
	pg_assert_same(array(200, 5), $got['x'], 'the new layer stays where it is');
}

// The picture drawn ahead goes only with a line sent from its own scene,
// and another canvas opened in the same editor is not the line's.
function test_assistant_canvas_line_picture_and_file()
{
	$got = assistant_canvas_test_lines(<<<'JS'
e.assistPic = { data: 'one' };
e.assistPicScene = e.assistSceneMark();
out.same = send(1).picture;
e.change(function (doc) { M.sceneAdd(doc, false); });
out.other = send(2).picture || null;

e.opts.fileId = 7;
e.history = new M.History(100);
e.doc = M.clone(e.doc);
out.file = rows(answer(12, 2, [{ op: 'background', color: '#00ff00' }]));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('data' => 'one'), $got['same']);
	pg_assert_same(null, $got['other'], 'a picture of another scene is not sent');
	pg_assert_same(array('gone Scene 2'), $got['file']);
}

// A locked or hidden layer is told: the browser marks it, the block says
// it, and a step on a locked one is refused at the call unless it was
// unlocked before.
function test_assistant_canvas_locked_and_hidden()
{
	$outline = assistant_canvas_test_outline(3);
	$outline['layers'][0]['locked'] = true;
	$outline['layers'][1]['hidden'] = true;
	$checked = ws_talk_canvas_check(json_encode($outline))['outline'];
	$text = ws_talk_canvas_text($checked);
	pg_assert_contains('300 x 41 · [locked] · #ffffff', $text);
	pg_assert_contains('300 x 41 · [hidden] · #ffffff', $text);
	pg_assert_same(false, isset($checked['layers'][2]['locked']) || isset($checked['layers'][2]['hidden']));
	pg_assert_same($checked['layers'], ws_talk_canvas_of(array('ai_state' => ws_talk_canvas_state($checked)))['layers'], 'read back from the request');

	$bad = $outline;
	$bad['layers'][0]['locked'] = 'yes';
	pg_assert_false(ws_talk_canvas_check($bad)['ok'], 'a flag is true or false');

	$asked = ws_talk_canvas_asked_of($checked);
	pg_assert_same(array('l1'), $asked['locked']);
	$check = function ($ops, $before = array(), $of = null) use ($asked) {
		return ws_talk_canvas_ops_check($ops, $of === null ? $asked : $of, null, $before);
	};
	$move = array('op' => 'box', 'layer' => 'l1', 'x' => 5);
	$unlock = array('op' => 'lock', 'layer' => 'Title 1', 'locked' => false);
	$lock = array('op' => 'lock', 'layer' => 'l1', 'locked' => true);

	pg_assert_contains('is locked', $check(array($move))['error']);
	pg_assert_contains('is locked', $check(array(array('op' => 'remove', 'layer' => 'Title 1')))['error'], 'by its name too');
	pg_assert_true($check(array($unlock, $move, $lock))['ok'], 'unlocked first');
	pg_assert_contains('Operation 2: ', $check(array($unlock, $lock, $move))['error'], 'locked again before it');
	pg_assert_true($check(array($move), array($unlock))['ok'], 'unlocked by an earlier call of the answer');
	pg_assert_true($check(array(array('op' => 'box', 'layer' => 'l2', 'x' => 5)))['ok'], 'a hidden layer may be changed');
	pg_assert_contains('[hidden]', ws_talk_canvas_ops_text());

	// A name two layers share is refused before its lock is asked, and in
	// an earlier call it unlocks neither.
	$twins = $asked;
	$twins['layers']['l2'] = 'Title 1';
	pg_assert_contains('more than one layer is named', $check(array($unlock), array(), $twins)['error']);
	pg_assert_contains('is locked', $check(array($move), array($unlock), $twins)['error']);

	// An outline or a work file from before the fields is taken as it was.
	pg_assert_true($check(array($move), array(), assistant_canvas_test_asked('canvas'))['ok']);
	$old = $asked;
	unset($old['locked']);
	pg_assert_true($check(array($move), array(), $old)['ok']);

	$got = assistant_canvas_test_node(<<<'JS'
var rect = function (id, more) { return Object.assign({ id: id, type: 'rect', x: 0, y: 0, w: 9, h: 9 }, more); };
var doc = { artboard: { width: 90, height: 90 }, layers: [rect('l1', { locked: true }), rect('l2', { hidden: true }), rect('l3', { locked: false })] };
console.log(JSON.stringify(M.assistOutline(doc, { scope: 'canvas', sel: [] }).layers.map(function (l) { return [l.locked, l.hidden, 'locked' in l]; })));
JS
	);

	if ($got !== null) {
		pg_assert_same(array(array(true, null, true), array(null, true, false), array(null, null, false)), $got);
	}
}
