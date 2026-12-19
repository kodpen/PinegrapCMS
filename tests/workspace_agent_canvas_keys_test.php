<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an agent's animation keys on a canvas
 * (includes/workspace/canvas_keys.php through ws_canvas_edit_apply()): a
 * layer's keys and a group's own keys set, moved and removed, the
 * refusals, the read (keys, groups, motion), the motion route's row and
 * the assistants' tool text, and the same steps run through the image
 * editor's model (pg_image_editor_model.js) in Node giving the same
 * layers. The Node part is skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');

function workspace_canvas_keys_doc()
{
	$layers = array();

	foreach (array('a', 'b', 'c', 'd') as $i => $id) {
		$layers[] = array('id' => $id, 'type' => 'rect', 'x' => 10 * $i, 'y' => 10, 'w' => 20, 'h' => 20);
	}

	$layers[0]['name'] = 'logo';
	$layers[1]['grp'] = array('g1');
	$layers[2]['grp'] = array('g1');
	$layers[2]['gfx'] = array('g1' => array('opacity' => 0.5));
	$layers[1]['gfx'] = array('g1' => array('opacity' => 0.5));
	$layers[3]['anim'] = array('in' => array('kind' => 'fade', 'ms' => 600));

	return array('v' => 1, 'artboard' => array('width' => 400, 'height' => 300, 'background' => '#ffffff'), 'motion' => array('duration' => 4000), 'layers' => $layers);
}

// The steps the tests and the Node twin both run.
function workspace_canvas_keys_steps()
{
	return array(
		array('op' => 'key', 'layer' => 'logo', 't' => 1004, 'x' => 120, 'opacity' => 0.25, 'ease' => 'bounce'),
		array('op' => 'key', 'layer' => 'a', 't' => 3000, 'y' => -40, 'scale' => 1.5),
		array('op' => 'key', 'layer' => 'a', 't' => 2000),
		array('op' => 'key', 'layer' => 'a', 't' => 3003, 'rot' => 90),
		array('op' => 'key_move', 'layer' => 'a', 't' => 2000, 'new_t' => 2500),
		array('op' => 'key', 'group' => 'g1', 't' => 1500, 'x' => 60, 'ease' => 'out'),
		array('op' => 'key', 'group' => 'g1', 't' => 3000, 'rot' => 45),
		array('op' => 'key_remove', 'group' => 'g1', 't' => 1500),
		array('op' => 'key', 'layer' => 'd', 't' => 0, 'scale' => 2),
		array('op' => 'key_remove', 'layer' => 'd'),
	);
}

function test_workspace_canvas_keys_on_a_layer()
{
	$made = ws_canvas_edit_apply(workspace_canvas_keys_doc(), array_slice(workspace_canvas_keys_steps(), 0, 1));
	pg_assert_same('', $made['error'], 'a key set');
	pg_assert_same(array(
		array('t' => 0, 'x' => 0, 'y' => 0, 'scale' => 1, 'rot' => 0, 'opacity' => 1, 'ease' => 'in-out'),
		array('t' => 1000, 'x' => 120, 'y' => 0, 'scale' => 1, 'rot' => 0, 'opacity' => 0.25, 'ease' => 'bounce'),
	), $made['doc']['layers'][0]['anim']['keys'], 'the first key away from 0 brings a key at rest at 0; the time lands on 10 ms');

	$made = ws_canvas_edit_apply($made['doc'], array(array('op' => 'key', 'layer' => 'a', 't' => 1003, 'y' => 5)));
	pg_assert_same(array(0, 1000), array_column($made['doc']['layers'][0]['anim']['keys'], 't'), 'a key within 5 ms is the one changed');
	pg_assert_same(array(120, 5, 'bounce'), array($made['doc']['layers'][0]['anim']['keys'][1]['x'], $made['doc']['layers'][0]['anim']['keys'][1]['y'], $made['doc']['layers'][0]['anim']['keys'][1]['ease']), 'the rest of it kept');

	$made = ws_canvas_edit_apply($made['doc'], array(array('op' => 'key', 'layer' => 'a', 't' => 500)));
	pg_assert_same(array(0, 500, 1000), array_column($made['doc']['layers'][0]['anim']['keys'], 't'), 'a new key between two');
	pg_assert_same('in-out', $made['doc']['layers'][0]['anim']['keys'][1]['ease'], 'a new key eases in-out');
	pg_assert_true(($made['doc']['layers'][0]['anim']['keys'][1]['x'] > 0) && ($made['doc']['layers'][0]['anim']['keys'][1]['x'] < 120), 'from where the layer stands then');

	$made = ws_canvas_edit_apply($made['doc'], array(array('op' => 'key_move', 'layer' => 'a', 't' => 500, 'new_t' => 1000)));
	pg_assert_same(array(0, 1000), array_column($made['doc']['layers'][0]['anim']['keys'], 't'), 'a key moved onto another takes its place');

	$made = ws_canvas_edit_apply($made['doc'], array(array('op' => 'key_remove', 'layer' => 'a', 't' => 0), array('op' => 'key_remove', 'layer' => 'a', 't' => 1000)));
	pg_assert_same('', $made['error'], 'removed one by one');
	pg_assert_false(isset($made['doc']['layers'][0]['anim']), 'an anim with nothing left goes');

	$made = ws_canvas_edit_apply(workspace_canvas_keys_doc(), array(array('op' => 'key', 'layer' => 'd', 't' => 1000, 'x' => 5), array('op' => 'key_remove', 'layer' => 'd')));
	pg_assert_same(array('in' => array('kind' => 'fade', 'ms' => 600)), $made['doc']['layers'][3]['anim'], 'every key removed, the In motion kept');
	pg_assert_same('pending', $made['doc']['picture'], 'a new version to draw');
}

function test_workspace_canvas_keys_on_a_group()
{
	$made = ws_canvas_edit_apply(workspace_canvas_keys_doc(), array(array('op' => 'key', 'group' => 'g1', 't' => 2000, 'x' => 60)));
	pg_assert_same('', $made['error'], 'a group key set');

	$keys = array(
		array('t' => 0, 'x' => 0, 'y' => 0, 'scale' => 1, 'rot' => 0, 'opacity' => 1, 'ease' => 'in-out'),
		array('t' => 2000, 'x' => 60, 'y' => 0, 'scale' => 1, 'rot' => 0, 'opacity' => 1, 'ease' => 'in-out'),
	);

	pg_assert_same(array('opacity' => 0.5, 'keys' => $keys), $made['doc']['layers'][1]['gfx']['g1'], 'kept on a member, beside the group\'s opacity');
	pg_assert_same($made['doc']['layers'][1]['gfx'], $made['doc']['layers'][2]['gfx'], 'the same on every member');
	pg_assert_false(isset($made['doc']['layers'][1]['anim']), 'a member\'s own keys untouched');

	$made = ws_canvas_edit_apply($made['doc'], array(array('op' => 'key_remove', 'group' => 'g1')));
	pg_assert_same(array('g1' => array('opacity' => 0.5)), $made['doc']['layers'][2]['gfx'], 'removed, the opacity kept');

	$doc = workspace_canvas_keys_doc();
	unset($doc['layers'][1]['gfx'], $doc['layers'][2]['gfx']);
	$made = ws_canvas_edit_apply($doc, array(array('op' => 'key', 'group' => 'g1', 't' => 2000, 'x' => 60), array('op' => 'key_remove', 'group' => 'g1')));
	pg_assert_false(isset($made['doc']['layers'][1]['gfx']), 'nothing left at opacity 1 without keys');
}

function test_workspace_canvas_keys_refusals()
{
	$doc = workspace_canvas_keys_doc();
	$doc['layers'][] = array('id' => 'r', 'type' => 'redact', 'x' => 0, 'y' => 0, 'w' => 5, 'h' => 5);
	$doc['layers'][] = array('id' => 'k', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 5, 'h' => 5, 'locked' => true);

	$refused = array(
		'key'       => array(
			array('op' => 'key', 't' => 100),
			array('op' => 'key', 'layer' => 'a', 'group' => 'g1', 't' => 100),
			array('op' => 'key', 'layer' => 'a'),
			array('op' => 'key', 'layer' => 'a', 't' => 4001),
			array('op' => 'key', 'layer' => 'a', 't' => -1),
			array('op' => 'key', 'layer' => 'a', 't' => '100'),
			array('op' => 'key', 'layer' => 'a', 't' => 100, 'scale' => 0.01),
			array('op' => 'key', 'layer' => 'a', 't' => 100, 'scale' => 11),
			array('op' => 'key', 'layer' => 'a', 't' => 100, 'opacity' => 1.5),
			array('op' => 'key', 'layer' => 'a', 't' => 100, 'x' => 16001),
			array('op' => 'key', 'layer' => 'a', 't' => 100, 'rot' => 3601),
			array('op' => 'key', 'layer' => 'a', 't' => 100, 'x' => '5'),
			array('op' => 'key', 'layer' => 'a', 't' => 100, 'ease' => 'wobble'),
			array('op' => 'key_move', 'layer' => 'a', 't' => 100),
		),
		'key_none'  => array(
			array('op' => 'key_move', 'layer' => 'a', 't' => 100, 'new_t' => 200),
			array('op' => 'key_remove', 'layer' => 'a', 't' => 100),
		),
		'key_group' => array(
			array('op' => 'key', 'group' => 'g9', 't' => 100),
			array('op' => 'key', 'group' => array('g1'), 't' => 100),
		),
		'layer'     => array(array('op' => 'key', 'layer' => 'zz', 't' => 100)),
		'locked'    => array(array('op' => 'key', 'layer' => 'k', 't' => 100)),
		'still'     => array(array('op' => 'key', 'layer' => 'r', 't' => 100)),
	);

	foreach ($refused as $error => $ops) {
		foreach ($ops as $op) {
			$made = ws_canvas_edit_apply($doc, array($op));
			pg_assert_same($error, $made['error'], json_encode($op));
			pg_assert_true(ws_canvas_edit_error_text($error) !== '', 'a sentence for ' . $error);
		}
	}

	$doc['layers'][1]['locked'] = true;
	pg_assert_same('locked', ws_canvas_edit_apply($doc, array(array('op' => 'key', 'group' => 'g1', 't' => 100)))['error'], 'a group with a locked layer');
	pg_assert_same('', ws_canvas_edit_apply($doc, array(array('op' => 'key', 'layer' => 'a', 't' => 4000)))['error'], 'the end itself is a time');
}

function test_workspace_canvas_keys_list_cleans_as_the_editor()
{
	pg_assert_same(array(
		array('t' => 0, 'x' => 0, 'y' => 0, 'scale' => 0.05, 'rot' => 0, 'opacity' => 1, 'ease' => 'in-out'),
		array('t' => 200, 'x' => 3, 'y' => 0, 'scale' => 10, 'rot' => 0, 'opacity' => 0, 'ease' => 'back'),
	), ws_canvas_key_list(array(array('t' => 200, 'x' => '3', 'scale' => 99, 'opacity' => -1, 'ease' => 'back'), 'no', array('t' => -5, 'scale' => 0, 'ease' => 'wobble'))), 'objects only, numbers, limits, in time order');
	pg_assert_same(array(), ws_canvas_key_list(null), 'none');
	pg_assert_same(array(0.0, 1.0), array(ws_canvas_key_ease_at('in-out', 0) + 0.0, ws_canvas_key_ease_at('bounce', 1) + 0.0), 'the eases run from 0 to 1');
}

function test_workspace_canvas_keys_in_the_read()
{
	$made = ws_canvas_edit_apply(workspace_canvas_keys_doc(), array(
		array('op' => 'key', 'layer' => 'a', 't' => 1000, 'x' => 10),
		array('op' => 'key', 'group' => 'g1', 't' => 2000, 'y' => 20),
	));
	$read = ws_canvas_read($made['doc'], array());

	pg_assert_same(array(0, 1000), array_column($read['layers'][0]['keys'], 't'), 'a layer\'s keys');
	pg_assert_same(null, $read['layers'][3]['keys'], 'null without');
	pg_assert_same(array(array('id' => 'g1', 'layers' => array('b', 'c'), 'opacity' => 0.5, 'keys' => $made['doc']['layers'][1]['gfx']['g1']['keys'])), $read['groups'], 'a group with its layers, opacity and keys');
	pg_assert_same(array('duration' => 4000, 'loop' => 0, 'base' => 'none'), $read['motion'], 'the animation\'s length');
	pg_assert_same(array(), ws_canvas_read(array('layers' => array()), array())['groups'], 'no groups');

	$shown = ws_canvas_ai_present($read, 5);
	pg_assert_false(array_key_exists('keys', $shown['layers'][3]), 'the model reads only what a layer has');
	pg_assert_true(isset($shown['layers'][0]['keys'], $shown['groups'], $shown['motion']), 'and reads the keys, groups and motion');

	$returns = ws_api_canvas_returns();
	pg_assert_true(isset($returns['layers'][0]['keys'], $returns['groups'], $returns['motion']), 'declared in the answer');
}

function test_workspace_canvas_keys_rows_and_tool_text()
{
	pg_assert_same(array('key', 'key_move', 'key_remove'), array_values(array_intersect(ws_canvas_edit_ops(), ws_canvas_key_ops())), 'an edit takes them');

	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	pg_assert_true(isset($routes['workspace.messages.canvas.motion']), 'the motion route');

	$route = $routes['workspace.messages.canvas.motion'];
	pg_assert_same(array('POST', '/workspace/messages/{id}/canvas/motion', 'workspace:write', 'ws_api_canvas_motion', true), array($route['method'], $route['path'], $route['scope'], $route['handler'], $route['dry_run']), 'its row');
	pg_assert_false(array_key_exists('mcp', $route), 'an MCP tool: an edit of the agent\'s canvas');

	$operations = array_column($route['params'], null, 'name')['operations'];

	foreach (array('op', 'layer', 'group', 't', 'new_t', 'x', 'y', 'scale', 'rot', 'opacity', 'ease') as $field) {
		pg_assert_true(isset($operations['of'][$field]), 'an operation takes ' . $field);
	}

	pg_assert_true(strpos($routes['workspace.messages.canvas.edit']['details'], 'key_move') !== false, 'the edit route names them');
	pg_assert_true(strpos($routes['workspace.messages.canvas.get']['details'], 'groups') !== false, 'the read says what it gives');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');
	pg_assert_true((strpos($source, 'key_move (t, new_t)') !== false) && (strpos($source, 'motion (duration') !== false), 'the assistants\' tools name them');

	$api = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');
	pg_assert_true(preg_match('/function ws_api_canvas_motion\(.*?\n}\n/s', $api, $match) === 1, 'the handler is found');
	pg_assert_true(strpos($match[0], 'api_fail_validation(') < strpos($match[0], 'ws_api_canvas_edit($params)'), 'other operations refused before the edit\'s path');
}

function test_workspace_canvas_keys_match_the_editors_model()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$made = ws_canvas_edit_apply(workspace_canvas_keys_doc(), workspace_canvas_keys_steps());
	pg_assert_same('', $made['error'], 'the server\'s steps apply');

	// The same steps as the editor's setKey() and editKeys() take them.
	$script = 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var doc = ' . json_encode(workspace_canvas_keys_doc()) . ', end = M.docMotion(doc).duration;' . "\n"
		. 'function find(id) { return doc.layers.filter(function (l) { return l.id === id || l.name === id; })[0]; }' . "\n"
		. 'function put(l, keys) { if (keys.length) { l.anim = Object.assign({}, l.anim || {}, { keys: keys }); return; } if (!l.anim) { return; } delete l.anim.keys; if (!l.anim["in"] && !l.anim.loop && !l.anim.out) { delete l.anim; } }' . "\n"
		. 'function pick(o) { var p = {}; ["x", "y", "scale", "rot", "opacity", "ease"].forEach(function (k) { if (k in o) { p[k] = o[k]; } }); return p; }' . "\n"
		. 'var steps = ' . json_encode(workspace_canvas_keys_steps()) . ';' . "\n"
		. 'steps.forEach(function (s) {' . "\n"
		. '  var keys = s.group ? M.groupFx(doc.layers, s.group).keys : M.keyList(find(s.layer));' . "\n"
		. '  if (s.op === "key") { keys = M.keySet({ anim: { keys: keys } }, s.t, pick(s), end); }' . "\n"
		. '  else if (s.op === "key_move") { keys = M.keyMove(keys, s.t, s.new_t, end); }' . "\n"
		. '  else { keys = ("t" in s) ? M.keyDrop(keys, s.t) : []; }' . "\n"
		. '  if (s.group) { doc.layers = M.groupFxSet(doc.layers, s.group, { keys: keys }); } else { put(find(s.layer), keys); }' . "\n"
		. '});' . "\n"
		. 'console.log(JSON.stringify(doc.layers));';

	$file = @tempnam(sys_get_temp_dir(), 'pgkeys');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the model ran: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(json_decode(implode("\n", $out), true), $made['doc']['layers'], 'the editor\'s model makes the same layers');
}

function test_workspace_canvas_keys_read_numbers_as_javascript_does()
{
	// Number() of a stored value: blank text is 0, 0x, 0b and 0o are read,
	// JavaScript's own spaces trimmed, a list of one element is its text.
	pg_assert_same(0, ws_canvas_key_number(' ', 1), 'blank text is 0');
	pg_assert_same(16, ws_canvas_key_number('0x10', 1), 'a hexadecimal number');
	pg_assert_same(3, ws_canvas_key_number('0b11', 1), 'a binary number');
	pg_assert_same(7, ws_canvas_key_number('0O7', 1), 'an octal number');
	pg_assert_same(1, ws_canvas_key_number('-0x10', 1), 'a sign before 0x is no number');
	pg_assert_same(1, ws_canvas_key_number('0x', 1), '0x alone is no number');
	pg_assert_same(12, ws_canvas_key_number("\u{a0}12\u{3000}", 1), 'a no-break space trimmed');
	pg_assert_same(1000, ws_canvas_key_number(' 1e3 ', 1), 'an exponent');
	pg_assert_same(5000, ws_canvas_key_number('5.e3', 1), 'a point before the exponent');
	pg_assert_same(1, ws_canvas_key_number('Infinity', 1), 'no finite number');
	pg_assert_same(1, ws_canvas_key_number('1e999', 1), 'too large');
	pg_assert_same(1, ws_canvas_key_number('12px', 1), 'text after the number');
	pg_assert_same(5, ws_canvas_key_number(array(5), 1), 'a list of one number');
	pg_assert_same(0.5, ws_canvas_key_number(array('0.5'), 1), 'a list of one text');
	pg_assert_same(0, ws_canvas_key_number(array(), 1), 'an empty list');
	pg_assert_same(0, ws_canvas_key_number(array(null), 1), 'a list of null');
	pg_assert_same(9, ws_canvas_key_number(array(1, 2), 9), 'a list of two is no number');
	pg_assert_same(9, ws_canvas_key_number(array('a' => 1), 9), 'an object is no number');

	pg_assert_same(array(
		array('t' => 1500, 'x' => 5, 'y' => 0, 'scale' => 0.05, 'rot' => 0, 'opacity' => 0.5, 'ease' => 'in-out'),
	), ws_canvas_key_list(array(array('t' => array(1500), 'x' => array(5), 'scale' => array(), 'opacity' => array(0.5)))), 'keys read as the editor reads them');
	pg_assert_same(array(
		array('t' => 16, 'x' => 3, 'y' => 0, 'scale' => 7, 'rot' => 0, 'opacity' => 0, 'ease' => 'in-out'),
	), ws_canvas_key_list(array(array('t' => '0x10', 'x' => '0b11', 'scale' => '0o7', 'opacity' => ' '))), 'and their text');
}

function test_workspace_canvas_keys_sounds_read_as_javascript_does()
{
	$doc = array('sounds' => array(
		array('id' => true, 'src' => '/a.mp3', 'name' => 0, 'length' => 5000),
		array('id' => 's2', 'src' => '/b.mp3', 'name' => array('a', 'b'), 'length' => ' 4000 ', 'to' => '0x3e8'),
	));
	$list = ws_canvas_sound_list($doc, '');

	pg_assert_same(array('true', 's2'), array_column($list, 'id'), 'an id as String() writes it');
	pg_assert_same(array('', 'a,b'), array_column($list, 'name'), 'a name as String(name || \'\') writes it');
	pg_assert_same(array(4000, 1000), array($list[1]['length'], $list[1]['to']), 'its numbers as Number() reads them');

	$clip = array('id' => 'v', 'type' => 'video', 'name' => 0, 'src' => '/v.mp4', 'length' => 4000, 'sound' => true, 'start' => 500);
	$made = ws_canvas_sound_detach_op(array('layers' => array($clip)), array('op' => 'detach_sound', 'layer' => 'v'), '');
	pg_assert_same('', $made['sounds'][0]['name'], 'a clip named 0 gives a sound without a name');

	// Scenes, none of them open: the editor counts the open scene's start
	// as 0 (sceneStartAt() at index -1).
	$doc = array('scenes' => array(array('id' => 'x', 'duration' => 3000), array('id' => 'y', 'duration' => 2000)), 'scene' => 'z', 'layers' => array($clip));
	$made = ws_canvas_sound_detach_op($doc, array('op' => 'detach_sound', 'layer' => 'v'), '');
	pg_assert_same(500, $made['sounds'][0]['start'], 'no scene before an open one that is not there');
}

function test_workspace_canvas_keys_odd_values_match_the_editors_model()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$keys = array(
		array(array('t' => ' ', 'x' => ' ', 'scale' => ' ', 'opacity' => ' ')),
		array(array('t' => array(1500), 'x' => array(5), 'scale' => array(), 'opacity' => array(0.5))),
		array(array('t' => '0x10', 'x' => '0b11', 'scale' => '0o7', 'rot' => '-0x1')),
		array(array('t' => 1000, 'x' => true, 'scale' => false, 'opacity' => null)),
		array(array('t' => '1e3', 'x' => "\u{a0}12\u{feff}", 'rot' => ' 5.e1 ')),
		array(array('t' => 2.5), array('t' => -2.5), array('t' => 1.5)),
		array(array('t' => 'Infinity', 'x' => '-Infinity', 'y' => '12px')),
	);
	$sounds = array('sounds' => array(
		array('id' => true, 'src' => '/a.mp3', 'name' => 0, 'length' => 5000, 'volume' => array('0.5')),
		array('id' => 's2', 'src' => '/b.mp3', 'name' => array('a', 'b'), 'length' => ' 4000 ', 'to' => '0x3e8', 'fileId' => '7'),
	));
	$script = 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'console.log(JSON.stringify({ keys: ' . json_encode($keys) . '.map(function (k) { return M.keyList({ anim: { keys: k } }); }), sounds: M.soundList(' . json_encode($sounds) . ', "") }));';
	$file = @tempnam(sys_get_temp_dir(), 'pgkeys');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the model ran: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(json_decode(implode("\n", $out), true), array('keys' => array_map('ws_canvas_key_list', $keys), 'sounds' => ws_canvas_sound_list($sounds, '')), 'odd stored values read as the editor reads them');
}
