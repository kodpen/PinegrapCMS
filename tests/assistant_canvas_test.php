<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant is told of the Artifact Canvas a line of a
 * talk was asked from (includes/workspace/assistant_talk_canvas.php): the
 * outline's limits and shape, an oversized one refused before anything is
 * sent, the canvas block of the brief, the place the line carries, and the
 * tab's part of the canvas (pg_image_editor_assistant.js): the outline built
 * in the browser and an operation outside the selection refused there.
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
	pg_assert_contains('ws_talk_canvas_parts($row)', pg_test_function_source('ws_talk_told_parts'));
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
