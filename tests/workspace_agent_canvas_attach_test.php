<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an agent's Attach to, Follow and Detach sound on a canvas
 * (includes/workspace/canvas_keys.php through ws_canvas_edit_apply()):
 * attach and detach with their refusals and the carry at rest, follow's
 * points as keys, detach_sound into doc.sounds, the read (attached, clip,
 * sounds), the motion route's row and the assistants' tool text, and the
 * same steps run through the image editor's model (pg_image_editor_model.js)
 * in Node giving the same document. The Node part is skipped where Node
 * cannot run.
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

function workspace_canvas_attach_doc()
{
	return array(
		'v'        => 1,
		'artboard' => array('width' => 800, 'height' => 450, 'background' => '#ffffff'),
		'motion'   => array('duration' => 6000),
		'layers'   => array(
			array('id' => 'v', 'type' => 'video', 'name' => 'clip', 'src' => '/files/sea.mp4', 'fileId' => 7, 'x' => 0, 'y' => 0, 'w' => 640, 'h' => 360, 'width' => 1280, 'height' => 720, 'length' => 10000, 'from' => 1000, 'to' => 7000, 'start' => 500, 'sound' => true),
			array('id' => 'a', 'type' => 'rect', 'name' => 'ship', 'x' => 100, 'y' => 100, 'w' => 40, 'h' => 20),
			array('id' => 'b', 'type' => 'text', 'text' => 'Hi', 'size' => 24, 'x' => 150, 'y' => 100, 'w' => 30, 'h' => 30),
			array('id' => 'c', 'type' => 'rect', 'x' => 10, 'y' => 300, 'w' => 20, 'h' => 20, 'grp' => array('g1')),
			array('id' => 'd', 'type' => 'rect', 'x' => 40, 'y' => 300, 'w' => 20, 'h' => 20, 'grp' => array('g1')),
			array('id' => 'e', 'type' => 'erase', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10),
			array('id' => 'k', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 5, 'h' => 5, 'locked' => true),
		),
	);
}

// The points Follow's tracker would give: the centre in the video's own
// pixels, a little noise so thinning keeps some of them.
function workspace_canvas_attach_points()
{
	$points = array();

	for ($i = 0; $i <= 60; $i++) {
		$points[] = array('t' => 600 + $i * 33, 'x' => 400 + 6 * $i + (($i % 7) ? 0 : 1.5), 'y' => 300 + (($i < 30) ? 2 * $i : 60 - ($i - 30)));
	}

	return $points;
}

// The steps the tests and the Node twin both run, one change each.
function workspace_canvas_attach_steps()
{
	return array(
		array('op' => 'attach', 'layer' => 'b', 'to' => 'ship'),
		array('op' => 'box', 'layer' => 'a', 'x' => 200, 'y' => 150),
		array('op' => 'box', 'layer' => 'a', 'w' => 80, 'h' => 40, 'rot' => 30),
		array('op' => 'attach', 'layer' => 'a', 'to' => 'group:g1'),
		array('op' => 'box', 'layer' => 'c', 'x' => 15),
		array('op' => 'follow', 'layer' => 'ship', 'video' => 'clip', 'points' => workspace_canvas_attach_points()),
		array('op' => 'detach', 'layer' => 'b'),
		array('op' => 'detach_sound', 'layer' => 'clip'),
	);
}

function test_workspace_canvas_attach_and_detach()
{
	$made = ws_canvas_edit_apply(workspace_canvas_attach_doc(), array(array('op' => 'attach', 'layer' => 'b', 'to' => 'ship')));
	pg_assert_same('', $made['error'], 'attached by the target\'s name');
	pg_assert_same('a', $made['doc']['layers'][2]['att'], 'kept as the target\'s id on the follower');
	pg_assert_same(150, $made['doc']['layers'][2]['x'], 'attaching moves nothing');

	$moved = ws_canvas_edit_apply($made['doc'], array(array('op' => 'box', 'layer' => 'a', 'x' => 200, 'y' => 150)));
	pg_assert_same(array(250, 150), array($moved['doc']['layers'][2]['x'], $moved['doc']['layers'][2]['y']), 'a later edit\'s move of the target carries it');

	$both = ws_canvas_edit_apply($made['doc'], array(array('op' => 'box', 'layer' => 'a', 'x' => 200, 'b' => 1), array('op' => 'box', 'layer' => 'b', 'x' => 0)));
	pg_assert_same(0, $both['doc']['layers'][2]['x'], 'moved itself after, it keeps its own place');

	$scaled = ws_canvas_edit_apply($made['doc'], array(array('op' => 'box', 'layer' => 'a', 'x' => 80, 'y' => 90, 'w' => 80, 'h' => 40)));
	pg_assert_same(array(60, 48), array($scaled['doc']['layers'][2]['w'], $scaled['doc']['layers'][2]['size']), 'a size in proportion scales it, a text\'s letters too');

	$skewed = ws_canvas_edit_apply($made['doc'], array(array('op' => 'box', 'layer' => 'a', 'w' => 80)));
	pg_assert_same(array(30, 24), array($skewed['doc']['layers'][2]['w'], $skewed['doc']['layers'][2]['size']), 'a size out of proportion only moves it');

	$gone = ws_canvas_edit_apply($made['doc'], array(array('op' => 'remove', 'layer' => 'a')));
	pg_assert_false(isset($gone['doc']['layers'][1]['att']), 'a removed target lets its follower go');

	$off = ws_canvas_edit_apply($made['doc'], array(array('op' => 'detach', 'layer' => 'b')));
	pg_assert_false(isset($off['doc']['layers'][2]['att']), 'detach lets it go');
	pg_assert_same('', ws_canvas_edit_apply(workspace_canvas_attach_doc(), array(array('op' => 'detach', 'layer' => 'b')))['error'], 'detaching a free layer changes nothing');

	$group = ws_canvas_edit_apply(workspace_canvas_attach_doc(), array(array('op' => 'attach', 'layer' => 'a', 'to' => 'group:g1'), array('op' => 'box', 'layer' => 'c', 'x' => 15)));
	pg_assert_same(100, $group['doc']['layers'][1]['x'], 'one member moved alone carries nothing');

	$doc = $group['doc'];
	$doc['layers'][3]['x'] = 10;
	$doc['layers'][4]['x'] = 40;
	$after = $doc;
	$after['layers'][3]['x'] = 20;
	$after['layers'][4]['x'] = 50;
	pg_assert_same(110, ws_canvas_attach_keep($doc, $after)['layers'][1]['x'], 'the whole group moved carries it');
}

function test_workspace_canvas_attach_refusals()
{
	$doc = workspace_canvas_attach_doc();
	$doc['layers'][1]['att'] = 'b';

	$refused = array(
		'attach' => array(
			array('op' => 'attach', 'layer' => 'a'),
			array('op' => 'attach', 'layer' => 'a', 'to' => ''),
			array('op' => 'attach', 'layer' => 'a', 'to' => 'a'),
			array('op' => 'attach', 'layer' => 'a', 'to' => 'zz'),
			array('op' => 'attach', 'layer' => 'b', 'to' => 'a'),
			array('op' => 'attach', 'layer' => 'c', 'to' => 'group:g1'),
			array('op' => 'attach', 'layer' => 'a', 'to' => 'group:g9'),
			array('op' => 'attach', 'layer' => 'a', 'to' => array('b')),
		),
		'layer'  => array(array('op' => 'attach', 'layer' => 'zz', 'to' => 'a')),
		'locked' => array(array('op' => 'attach', 'layer' => 'k', 'to' => 'a'), array('op' => 'detach', 'layer' => 'k')),
		'fixed'  => array(array('op' => 'attach', 'layer' => 'e', 'to' => 'a')),
	);

	foreach ($refused as $error => $ops) {
		foreach ($ops as $op) {
			pg_assert_same($error, ws_canvas_edit_apply($doc, array($op))['error'], json_encode($op));
			pg_assert_true(ws_canvas_edit_error_text($error) !== '', 'a sentence for ' . $error);
		}
	}

	pg_assert_same('', ws_canvas_edit_apply($doc, array(array('op' => 'attach', 'layer' => 'b', 'to' => 'k')))['error'], 'a locked layer may be a target');
}

function test_workspace_canvas_follow()
{
	$made = ws_canvas_edit_apply(workspace_canvas_attach_doc(), array(array('op' => 'follow', 'layer' => 'ship', 'video' => 'clip', 'points' => workspace_canvas_attach_points())));
	pg_assert_same('', $made['error'], 'followed');

	$keys = $made['doc']['layers'][1]['anim']['keys'];
	pg_assert_same(array('t' => 600, 'x' => 0, 'y' => 0, 'scale' => 1, 'rot' => 0, 'opacity' => 1, 'ease' => 'linear'), $keys[0], 'from where it stands at the first point, no key at 0 before it');
	pg_assert_same('linear', $keys[1]['ease'], 'plain linear keys');
	pg_assert_true((count($keys) > 2) && (count($keys) < 61), 'thinned: ' . count($keys));

	$last = end($keys);
	pg_assert_same(2580, $last['t'], 'the last point on the 10 ms grid');
	pg_assert_same(array(179.25, 15), array($last['x'], $last['y']), 'moved as the point moved, through the video\'s half size');
	pg_assert_same(array(1590, 89.25, 30), array($keys[1]['t'], $keys[1]['x'], $keys[1]['y']), 'the turn kept, the even runs thinned away');

	$doc = workspace_canvas_attach_doc();
	$doc['layers'][1]['anim'] = array('keys' => array(array('t' => 0, 'x' => 0, 'y' => 0, 'scale' => 2), array('t' => 5000, 'x' => 50, 'y' => 0, 'scale' => 2)));
	$kept = ws_canvas_edit_apply($doc, array(array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array(array('t' => 1000, 'x' => 0, 'y' => 0), array('t' => 2000, 'x' => 100, 'y' => 0)))));
	pg_assert_same(array(0, 1000, 2000, 5000), array_column($kept['doc']['layers'][1]['anim']['keys'], 't'), 'keys outside the span kept');
	pg_assert_same(array(1.6, 51.6, 2), array(round($kept['doc']['layers'][1]['anim']['keys'][1]['x'], 6), $kept['doc']['layers'][1]['anim']['keys'][2]['x'], $kept['doc']['layers'][1]['anim']['keys'][2]['scale']), 'from the place there (an in-out key: 1.6 at a fifth), the size kept');

	$doc = workspace_canvas_attach_doc();
	$doc['layers'][0]['mirror'] = true;
	$mirror = ws_canvas_edit_apply($doc, array(array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array(array('t' => 1000, 'x' => 0, 'y' => 0), array('t' => 2000, 'x' => 100, 'y' => 0)))));
	pg_assert_same(array(1000, 2000), array_column($mirror['doc']['layers'][1]['anim']['keys'], 't'), 'no key at rest at 0: the layer stood there');
	pg_assert_same(-50, $mirror['doc']['layers'][1]['anim']['keys'][1]['x'], 'a mirrored video mirrors the move');
}

function test_workspace_canvas_follow_refusals()
{
	$doc = workspace_canvas_attach_doc();
	$doc['layers'][] = array('id' => 'r', 'type' => 'redact', 'x' => 0, 'y' => 0, 'w' => 5, 'h' => 5);
	$two = array(array('t' => 1000, 'x' => 0, 'y' => 0), array('t' => 2000, 'x' => 10, 'y' => 0));

	$refused = array(
		'follow'      => array(
			array('op' => 'follow', 'layer' => 'a', 'video' => 'b', 'points' => $two),
			array('op' => 'follow', 'layer' => 'clip', 'video' => 'clip', 'points' => $two),
			array('op' => 'follow', 'layer' => 'a', 'points' => $two),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array_slice($two, 0, 1)),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array_reverse($two)),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array(array('t' => 1000, 'x' => 0, 'y' => 0), array('t' => '2000', 'x' => 1, 'y' => 0))),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array(array('t' => 1000, 'x' => 0, 'y' => 0), array('t' => 2000, 'x' => '1', 'y' => 0))),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array(array('t' => 1000, 'x' => 0, 'y' => 0), array('t' => 2000, 'x' => 200000, 'y' => 0))),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array_fill(0, 1801, array('t' => 1, 'x' => 0, 'y' => 0))),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => 'no'),
		),
		'follow_span' => array(
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array(array('t' => 400, 'x' => 0, 'y' => 0), array('t' => 900, 'x' => 0, 'y' => 0))),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array(array('t' => 5900, 'x' => 0, 'y' => 0), array('t' => 5950, 'x' => 0, 'y' => 0))),
			array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => array(array('t' => 1000, 'x' => 0, 'y' => 0), array('t' => 6100, 'x' => 0, 'y' => 0))),
		),
		'layer'       => array(array('op' => 'follow', 'layer' => 'zz', 'video' => 'v', 'points' => $two)),
		'locked'      => array(array('op' => 'follow', 'layer' => 'k', 'video' => 'v', 'points' => $two)),
		'fixed'       => array(array('op' => 'follow', 'layer' => 'e', 'video' => 'v', 'points' => $two)),
		'still'       => array(array('op' => 'follow', 'layer' => 'r', 'video' => 'v', 'points' => $two)),
	);

	foreach ($refused as $error => $ops) {
		foreach ($ops as $op) {
			pg_assert_same($error, ws_canvas_edit_apply($doc, array($op))['error'], json_encode(array_slice($op, 0, 3)));
			pg_assert_true(ws_canvas_edit_error_text($error) !== '', 'a sentence for ' . $error);
		}
	}

	$doc['layers'][0]['hidden'] = true;
	pg_assert_same('follow', ws_canvas_edit_apply($doc, array(array('op' => 'follow', 'layer' => 'a', 'video' => 'v', 'points' => $two)))['error'], 'a hidden video is not followed');
}

function test_workspace_canvas_detach_sound()
{
	$made = ws_canvas_edit_apply(workspace_canvas_attach_doc(), array(array('op' => 'detach_sound', 'layer' => 'clip')));
	pg_assert_same('', $made['error'], 'detached');
	pg_assert_same(array(array(
		'id' => 's1', 'fileId' => 7, 'name' => 'clip', 'src' => '/files/sea.mp4', 'length' => 10000, 'start' => 500, 'from' => 1000, 'to' => 7000,
		'volume' => 1, 'fadeIn' => 0, 'fadeOut' => 0, 'muted' => false,
	)), $made['doc']['sounds'], 'the clip\'s sound as a sound of its own, the same file and times');
	pg_assert_true($made['doc']['layers'][0]['muted'], 'the clip muted');

	$doc = workspace_canvas_attach_doc();
	$doc['scenes'] = array(array('id' => 's1', 'duration' => 4000, 'layers' => array()), array('id' => 's2'));
	$doc['scene'] = 's2';
	$doc['sounds'] = array(array('id' => 's1', 'src' => 'https://elsewhere.example/x.mp3'), array('id' => 's3', 'src' => '/files/a.mp3', 'length' => 900, 'to' => 2000));
	$made = ws_canvas_edit_apply($doc, array(array('op' => 'detach_sound', 'layer' => 'v')));
	pg_assert_same(array('s3', 's2'), array_column($made['doc']['sounds'], 'id'), 'another site\'s sound left out, the first free id');
	pg_assert_same(array(900, 4500), array($made['doc']['sounds'][0]['to'], $made['doc']['sounds'][1]['start']), 'numbers in range; placed on the whole timeline after the first scene');

	$refused = array(
		'sound'       => array(array('op' => 'detach_sound', 'layer' => 'a')),
		'layer'       => array(array('op' => 'detach_sound', 'layer' => 'zz')),
	);
	$doc = workspace_canvas_attach_doc();
	$done = ws_canvas_edit_apply($doc, array(array('op' => 'detach_sound', 'layer' => 'v')))['doc'];
	$done['layers'][0]['muted'] = false;
	pg_assert_same('sound_done', ws_canvas_edit_apply($done, array(array('op' => 'detach_sound', 'layer' => 'v')))['error'], 'already a sound of its own');

	$slow = $doc;
	$slow['layers'][0]['speed'] = 0.6;
	pg_assert_same('sound_speed', ws_canvas_edit_apply($slow, array(array('op' => 'detach_sound', 'layer' => 'v')))['error'], 'off 1x');

	$quiet = $doc;
	unset($quiet['layers'][0]['sound']);
	pg_assert_same('sound', ws_canvas_edit_apply($quiet, array(array('op' => 'detach_sound', 'layer' => 'v')))['error'], 'no sound track');

	$full = $doc;
	$full['sounds'] = array();

	for ($i = 1; $i <= 20; $i++) {
		$full['sounds'][] = array('id' => 'x' . $i, 'src' => '/files/' . $i . '.mp3', 'length' => 1000);
	}

	pg_assert_same('sound_full', ws_canvas_edit_apply($full, array(array('op' => 'detach_sound', 'layer' => 'v')))['error'], 'twenty sounds');

	$locked = $doc;
	$locked['layers'][0]['locked'] = true;
	pg_assert_same('locked', ws_canvas_edit_apply($locked, array(array('op' => 'detach_sound', 'layer' => 'v')))['error'], 'a locked clip');

	foreach ($refused as $error => $ops) {
		foreach ($ops as $op) {
			pg_assert_same($error, ws_canvas_edit_apply($doc, array($op))['error'], json_encode($op));
		}
	}

	foreach (array('sound', 'sound_speed', 'sound_done', 'sound_full') as $error) {
		pg_assert_true(ws_canvas_edit_error_text($error) !== '', 'a sentence for ' . $error);
	}
}

function test_workspace_canvas_attach_in_the_read()
{
	$made = ws_canvas_edit_apply(workspace_canvas_attach_doc(), array(array('op' => 'attach', 'layer' => 'b', 'to' => 'a'), array('op' => 'attach', 'layer' => 'ship', 'to' => 'group:g1'), array('op' => 'detach_sound', 'layer' => 'v')));
	$read = ws_canvas_read($made['doc'], array());

	pg_assert_same(array(null, 'group:g1', 'a', null), array_slice(array_column($read['layers'], 'attached'), 0, 4), 'what each layer moves with');
	pg_assert_same(array('start' => 500, 'from' => 1000, 'to' => 7000, 'speed' => 1, 'sound' => true, 'muted' => true), $read['layers'][0]['clip'], 'a video\'s timing');
	pg_assert_same(null, $read['layers'][1]['clip'], 'null for another layer');
	pg_assert_same(array(array('id' => 's1', 'name' => 'clip', 'start' => 500, 'from' => 1000, 'to' => 7000, 'volume' => 1, 'muted' => false)), $read['sounds'], 'the sounds');
	pg_assert_same(array(), ws_canvas_read(array('layers' => array()), array())['sounds'], 'none');

	$shown = ws_canvas_ai_present($read, 5);
	pg_assert_true(isset($shown['layers'][2]['attached'], $shown['layers'][0]['clip'], $shown['sounds']), 'the model reads them');
	pg_assert_false(array_key_exists('attached', $shown['layers'][0]), 'and only what a layer has');

	$returns = ws_api_canvas_returns();
	pg_assert_true(isset($returns['layers'][0]['attached'], $returns['layers'][0]['clip'], $returns['sounds']), 'declared in the answer');
}

function test_workspace_canvas_attach_rows_and_tool_text()
{
	foreach (array('attach', 'detach', 'follow', 'detach_sound') as $op) {
		pg_assert_true(in_array($op, ws_canvas_edit_ops(), true) && in_array($op, ws_canvas_motion_ops(), true), 'an edit and the motion route take ' . $op);
	}

	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	$route = $routes['workspace.messages.canvas.motion'];
	pg_assert_false(array_key_exists('mcp', $route), 'an MCP tool: an edit of a canvas, never the person\'s own words');

	$operations = array_column($route['params'], null, 'name')['operations'];

	foreach (array('to', 'video', 'points') as $field) {
		pg_assert_true(isset($operations['of'][$field]), 'an operation takes ' . $field);
	}

	pg_assert_same(array(array('t' => 'integer', 'x' => 'number', 'y' => 'number')), $operations['of']['points'], 'points are t, x, y');

	foreach (array('attach', 'follow', 'detach_sound') as $word) {
		pg_assert_true(strpos($route['description'], $word) !== false, 'the motion route names ' . $word);
		pg_assert_true(strpos($routes['workspace.messages.canvas.edit']['details'], $word) !== false, 'the edit route names ' . $word);
	}

	pg_assert_true(mb_strlen($route['description']) <= 600, 'the description fits the MCP budget');
	pg_assert_true(strpos($routes['workspace.messages.canvas.get']['details'], 'sounds lists') !== false, 'the read says what it gives');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');
	pg_assert_true((strpos($source, 'attach (layer, to:') !== false) && (strpos($source, 'detach_sound (layer:') !== false) && (strpos($source, 'attached (what a layer moves with)') !== false), 'the assistants\' tools name them');
}

function test_workspace_canvas_attach_match_the_editors_model()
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

	$made = ws_canvas_edit_apply(workspace_canvas_attach_doc(), workspace_canvas_attach_steps());
	pg_assert_same('', $made['error'], 'the server\'s steps apply');

	// The same steps as the editor's change() makes them: the mutation, then
	// M.attachKeep() with the text type's resize (attachFit()).
	$script = 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var doc = ' . json_encode(workspace_canvas_attach_doc()) . ', origin = "";' . "\n"
		. 'function find(id) { return doc.layers.filter(function (l) { return l.id === id || l.name === id; })[0]; }' . "\n"
		. 'function fit(o, c) { var box = { x: c.x, y: c.y, w: c.w, h: c.h }; return (o.type === "text") ? Object.assign(c, M.textResize(o, box, "se"), box) : c; }' . "\n"
		. 'function change(mutate) { var before = M.clone(doc); mutate(doc); M.attachKeep(before, doc, fit); }' . "\n"
		. 'var steps = ' . json_encode(workspace_canvas_attach_steps()) . ';' . "\n"
		. 'steps.forEach(function (s) {' . "\n"
		. '  var l = find(s.layer);' . "\n"
		. '  if (s.op === "attach" || s.op === "detach") { var to = (s.op === "attach") ? ((s.to.indexOf("group:") === 0) ? s.to : find(s.to).id) : ""; change(function (d) { d.layers = M.attachSet(d.layers, l.id, to); }); }' . "\n"
		. '  else if (s.op === "box") { change(function () { ["x", "y", "w", "h", "rot"].forEach(function (k) { if (k in s) { l[k] = s[k]; } }); }); }' . "\n"
		. '  else if (s.op === "follow") { var clip = find(s.video), samples = M.followSamples(l, clip, s.points[0].t, s.points, 1); change(function () { l.anim = Object.assign({}, l.anim || {}, { keys: M.followApply(l, samples, M.docMotion(doc).duration, 1).keys }); }); }' . "\n"
		. '  else if (s.op === "detach_sound") { var snd = M.clipDetach(l, M.soundId(doc), 0); change(function (d) { var list = M.soundList(d, origin); list.push(snd); d.sounds = list; l.muted = true; }); }' . "\n"
		. '});' . "\n"
		. 'console.log(JSON.stringify({ layers: doc.layers, sounds: doc.sounds }));';

	$file = @tempnam(sys_get_temp_dir(), 'pgattach');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the model ran: ' . implode("\n", array_slice($out, 0, 8)));

	$model = json_decode(implode("\n", $out), true);
	pg_assert_same($model['sounds'], $made['doc']['sounds'], 'the editor\'s model makes the same sounds');
	pg_assert_same($model['layers'], $made['doc']['layers'], 'the editor\'s model makes the same layers');
}

// Two scenes sharing layer ids (a copied scene): a is at x 0 in the first
// and at 200 in the second, b is attached to a in both at x 100.
function workspace_canvas_attach_scenes_doc()
{
	$a = array('id' => 'a', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 20, 'h' => 20);
	$b = array('id' => 'b', 'type' => 'rect', 'x' => 100, 'y' => 100, 'w' => 20, 'h' => 20, 'att' => 'a');

	return array(
		'v'        => 1,
		'artboard' => array('width' => 400, 'height' => 300, 'background' => '#ffffff'),
		'motion'   => array('duration' => 4000),
		'scene'    => 's1',
		'scenes'   => array(
			array('id' => 's1', 'name' => '', 'transition' => array('kind' => 'none', 'ms' => 500)),
			array('id' => 's2', 'name' => '', 'transition' => array('kind' => 'none', 'ms' => 500), 'layers' => array(array('x' => 200) + $a, $b), 'background' => '#ffffff', 'duration' => 4000),
		),
		'layers'   => array($a, $b),
	);
}

function test_workspace_canvas_attach_scene_switch_carries_nothing()
{
	$made = ws_canvas_edit_apply(workspace_canvas_attach_scenes_doc(), array(array('op' => 'scene', 'action' => 'choose', 'scene' => 's2')));
	pg_assert_same('', $made['error'], 'the scene opens');
	pg_assert_same(array(200, 100), array($made['doc']['layers'][0]['x'], $made['doc']['layers'][1]['x']), 'a follower of the scene opened stays where it stands: its target stands elsewhere in the scene left, which is no move');

	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	// The editor's openScene(): M.sceneOpen() inside change(), which runs
	// M.attachKeep().
	$script = 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var doc = ' . json_encode(workspace_canvas_attach_scenes_doc()) . ', before = M.clone(doc);' . "\n"
		. 'M.sceneOpen(doc, "s2"); M.attachKeep(before, doc, null);' . "\n"
		. 'console.log(JSON.stringify(doc.layers.map(function (l) { return l.x; })));';

	$file = @tempnam(sys_get_temp_dir(), 'pgattach');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the model ran: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array(200, 100), json_decode(implode("\n", $out), true), 'the editor\'s model carries nothing over a scene switch either');
}
