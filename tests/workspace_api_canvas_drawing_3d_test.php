<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for 3D drawings over MCP and on a channel's canvas over the API
 * (includes/mcp/tools.php, includes/workspace/api_canvas_drawing3d.php,
 * includes/api/resources/file_drawings_3d.php): the tools a site without 3D
 * does not list, a draft's look in a tool's answer, a draft made from a
 * canvas's drawing and laid in its place, whose drafts a name means, the
 * share of the day applications may draw (includes/fn/drawing_3d_share.php).
 * The address is the stand-in for sandboxes; the requests were made on a
 * sandbox.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/api_drawing_3d_test.php');
require_once(__DIR__ . '/canvas_ai_design3d_test.php');
require_once(__DIR__ . '/assistant_canvas_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas_drawing3d.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_share.php');

// ── The tools ────────────────────────────────────────────────────────────────

function api_canvas_drawing_3d_test_tools(array $modules)
{
	$schema = array_merge(api_schema(), ws_api_routes());
	$tools = array();

	foreach (pg_mcp_routes_for($schema, array('files:read', 'files:write', 'workspace:read', 'workspace:write'), false, true, $modules) as $name => $route) {
		$tools[$name] = pg_mcp_tool_from_route($route);
	}

	return $tools;
}

function test_mcp_drawing_3d_tools_are_listed_where_it_is_offered()
{
	$on = api_canvas_drawing_3d_test_tools(array('workspace', 'drawing_3d'));
	$off = api_canvas_drawing_3d_test_tools(array('workspace'));
	$names = array('files_drawings_3d_guide', 'files_drawings_3d_drafts_create', 'files_drawings_3d_drafts_get', 'files_drawings_3d_drafts_picture');

	pg_assert_same($names, array_values(array_intersect(array_keys($on), $names)));
	pg_assert_same(array(), array_values(array_intersect(array_keys($off), $names)), 'a site that makes none');
	pg_assert_same(array_values(array_diff(array_keys($on), $names)), array_keys($off), 'every other tool stays');

	// Not a word of it in the tools that take a drawing.
	foreach (array('files_drawings_create' => array('drawing', 'operations'), 'workspace_channels_canvases_create' => array('drawing', 'operations'), 'workspace_messages_canvas_edit' => array()) as $name => $fields) {
		pg_assert_same(0, preg_match('/3-?d\b/i', (string) json_encode($off[$name])), $name . ' says nothing of 3D');
		pg_assert_same(1, preg_match('/3d/i', (string) json_encode($on[$name])), $name . ' names it');

		foreach ($fields as $field) {
			pg_assert_true(isset($on[$name]['inputSchema']['properties']->{$field}) && !isset($off[$name]['inputSchema']['properties']->{$field}), $name . ' ' . $field);
		}
	}

	pg_assert_contains('drawing', $on['workspace_channels_canvases_create']['description']);
	pg_assert_contains('redraw', $on['workspace_messages_canvas_edit']['inputSchema']['properties']->operations['description']);

	// Nor does a caller without the permission hear of a tool that is not there.
	pg_assert_contains('pg_mcp_route_on_site($route, $modules) === null', pg_test_function_source('pg_mcp_missing_tools'));
}

function test_mcp_picture_in_an_answer()
{
	$path = sys_get_temp_dir() . '/pg_mcp_look_' . bin2hex(random_bytes(4)) . '.png';
	$bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
	file_put_contents($path, $bytes);

	$block = pg_mcp_picture_block($path);
	pg_assert_same(array('type' => 'image', 'data' => base64_encode($bytes), 'mimeType' => 'image/png'), $block);
	$answer = pg_mcp_tool_answer(200, array('id' => 'a'), $block)['result'];
	pg_assert_same(array('text', 'image'), array_column($answer['content'], 'type'), 'after the text');
	pg_assert_same(array('id' => 'a'), $answer['structuredContent']);
	pg_assert_same(1, count(pg_mcp_tool_answer(200, array('id' => 'a'))['result']['content']), 'every other tool as before');

	file_put_contents($path, 'no picture');
	pg_assert_same(null, pg_mcp_picture_block($path));
	file_put_contents($path, $bytes . str_repeat("\0", PG_MCP_PICTURE_BYTES));
	pg_assert_same(null, pg_mcp_picture_block($path), 'too large for an answer');
	@unlink($path);
	pg_assert_same(null, pg_mcp_picture_block($path));

	// A refusal reaches the model with every field it carries, such as when
	// the day's number starts again.
	$error = array('error' => array('code' => 'quota_exceeded', 'message' => 'Used up.', 'limit' => 100, 'resets_at' => '2026-12-27T00:00:00Z'));
	$refused = pg_mcp_tool_answer(429, $error)['result'];
	pg_assert_same(array(true, $error, $error), array($refused['isError'], $refused['structuredContent'], json_decode($refused['content'][0]['text'], true)));

	// Only the routes of a draft have a look.
	$with = array();

	foreach (array_merge(api_schema(), ws_api_routes()) as $route) {
		if (isset($route['mcp_look'])) {
			$with[] = $route['id'];
			pg_assert_true(is_callable($route['mcp_look']), $route['id']);
		}
	}

	pg_assert_same(array('files.drawings.3d_drafts.create', 'files.drawings.3d_drafts.get', 'files.drawings.3d_drafts.picture'), $with);
}

// ── A draft made from a canvas's drawing ─────────────────────────────────────

function test_api_canvas_drawing_3d_redraw()
{
	canvas_ai_design3d_test_request(function ($row, $draw, $context) {
		list($doc) = canvas_ai_design3d_test_cover($row, $draw, $context);
		$ground = $doc['layers'][0]['id'];
		$app = api_drawing_3d_test_app();
		$context = array('secret' => 'k', 'site_log' => function () {
		}, 'canvas' => function ($message_id) use (&$doc) {
			pg_assert_same(5, $message_id);

			return ws_canvas_design3d_asked($doc);
		}) + $context;
		$known = function (array $ids) use ($app, $context) {
			$drawn = array();

			foreach ($ids as $id) {
				$drawn[$id] = api_file_drawing_3d_drawn($id, $app, $context) + array('as' => '');
			}

			return array('drawn' => $drawn, 'placed' => 0, 'layout' => 'drawing_3d_words_test_layout');
		};

		$none = api_drawing_3d_test_draw(array('message_id' => 5, 'from' => 'l99', 'change' => '{"light":"warm"}'), $app, $context);
		pg_assert_same(array('missing', 'from'), array($none['code'], $none['field']), 'no such drawing there');

		$green = api_drawing_3d_test_draw(array('message_id' => 5, 'from' => $ground, 'change' => '{"items":{"tag":{"colors":{"body":"#00aa00"}}}}'), $app, $context);
		pg_assert_same(array('done', 104), array($green['state'], strlen($green['id'])));
		pg_assert_same('', api_file_drawing_3d_named($green['id'], api_drawing_3d_test_app(5), 'k'), 'another application\'s');
		pg_assert_same('', api_file_drawing_3d_named(substr_replace($green['id'], str_repeat('0', 40), 32, 40), $app, 'k'), 'the state it was made from cannot be written by hand');
		pg_assert_same($green['id'], api_file_drawing_3d_state($green['id'], $app, $context)['id'], 'asked for again it stays the same draft');

		$op = array('op' => 'redraw', 'layer' => $ground, 'drawing' => $green['id']);
		$edited = ws_canvas_edit_apply($doc, array($op), null, null, '', null, $known(array($green['id'])));
		pg_assert_same('', $edited['error']);
		$layer = canvas_ai_design3d_test_layer($edited['doc'], $ground);
		pg_assert_contains('#00aa00', $layer['drawing3d']['scene']);
		pg_assert_same(count($doc['layers']), count($edited['doc']['layers']));
		pg_assert_true(canvas_ai_design3d_test_layer($edited['doc'], 'Price')['on']['fit'], 'the price stays on its tag');

		// A draft of its own, not made from that drawing, would lose what a
		// person changed there.
		$other = api_drawing_3d_test_draw(array('scene' => CANVAS_AI_DESIGN3D_SCENE), $app, $context);
		$refused = ws_canvas_edit_apply($doc, array(array('drawing' => $other['id']) + $op), null, null, '', null, $known(array($other['id'])));
		pg_assert_contains('not made from this drawing', $refused['error']);

		// Nor one made before the drawing was changed.
		$doc['layers'][0]['drawing3d']['change'] = '{"light":"night"}';
		$stale = ws_canvas_edit_apply($doc, array($op), null, null, '', null, $known(array($green['id'])));
		pg_assert_contains('as it is now', $stale['error']);
		$said = ws_api_canvas_drawing_said(ws_canvas_edit_error_text($stale['error']), 0);
		pg_assert_contains('POST /files/drawings/3d-drafts', $said);
		pg_assert_same(0, preg_match('/draw_3d|_canvas/', $said), $said);
	});
}

// ── Whose draft a name means ─────────────────────────────────────────────────

function test_api_canvas_drawing_names()
{
	pg_assert_same(array('a', 'b', 'c'), ws_api_canvas_drawing_names('a', array(array('op' => 'redraw', 'drawing' => 'b'), array('on' => array('drawing' => 'c')), array('on' => array('layer' => 'l1')), array('drawing' => 'a'), 'x', array('drawing' => array()))));
	pg_assert_same(array(), ws_api_canvas_drawing_names('', null));

	$requests = array(array('id' => 7, 'message_id' => 70, 'drafts' => array('d1', 'd2')), array('id' => 8, 'message_id' => 80, 'drafts' => array('d1')));
	pg_assert_same(8, ws_api_canvas_drawing_request($requests, array('d1'), 80), 'the request a new canvas answers');
	pg_assert_same('none', ws_api_canvas_drawing_request($requests, array('d2'), 80), 'another request\'s draft is not taken');
	pg_assert_same(7, ws_api_canvas_drawing_request($requests, array('d2'), 0));
	pg_assert_same('several', ws_api_canvas_drawing_request($requests, array('d1'), 0), 'never a guess');
	pg_assert_same(7, ws_api_canvas_drawing_request($requests, array(), 0), 'words on a drawing of the canvas name no draft');
	pg_assert_same('none', ws_api_canvas_drawing_request(array(), array('d1'), 0));
}

function test_api_canvas_drawing_3d_operations()
{
	foreach (array(array('op' => 'redraw'), array('op' => 'add', 'type' => 'drawing3d'), array('op' => 'add', 'type' => 'text', 'on' => array())) as $op) {
		pg_assert_true(ws_api_canvas_edit_three_d(array(array('op' => 'remove'), $op)), json_encode($op));
	}

	foreach (array(null, 'x', array(), array('x'), array(array('op' => 'add', 'type' => 'text'))) as $none) {
		pg_assert_false(ws_api_canvas_edit_three_d($none), json_encode($none));
	}

	// Every check stands before the rehearsal's stop, the pixels after it,
	// and nothing is posted before they are there.
	$create = pg_test_function_source('ws_api_canvases_create');
	pg_assert_true((strpos($create, 'ws_api_canvas_drawing_made(') < strpos($create, 'api_dry_run_stop(')) && (strpos($create, 'api_dry_run_stop(') < strpos($create, 'ws_api_canvas_drawing_pixels(')) && (strpos($create, 'ws_api_canvas_drawing_pixels(') < strpos($create, 'ws_message_send_file_bytes($viewer')));
	$edit = pg_test_function_source('ws_api_canvas_edit');
	pg_assert_true((strpos($edit, 'api_dry_run_stop(') < strpos($edit, 'ws_api_canvas_drawing_pixels(')) && (strpos($edit, 'pg_file_versions_newest(') < strpos($edit, 'ws_api_canvas_drawing_count(')) && (strpos($edit, 'ws_api_canvas_drawing_count(') < strpos($edit, 'ws_api_canvas_drawing_files(')), 'the version is asked again before a file is made');
}

// ── Claude in a channel ──────────────────────────────────────────────────────

function test_claude_draws_in_3d_in_a_channel()
{
	pg_assert_true(in_array('channel', ws_assistant_claude_routes()['workspace.claude.requests.drawing_draft']['kinds'], true));
	pg_assert_contains("array('talk', 'studio', 'channel')", pg_test_function_source('ws_api_claude_drawing_request'));
	pg_assert_contains('ws_api_is_claude()', pg_test_function_source('ws_api_claude_drawing_request'));

	$text = 'read_3d_guide first; draw_3d; then draw_canvas with drawing, read_canvas, edit_canvas or change_canvas';
	$told = ws_api_claude_drawing_routed($text, 57, 'channel');

	foreach (array('GET /workspace/claude/requests/57/3d-guide', 'POST /workspace/claude/requests/57/3d-drafts', 'POST /workspace/channels/{id}/canvases', 'GET /workspace/messages/{id}/canvas', 'POST /workspace/messages/{id}/canvas') as $route) {
		pg_assert_contains($route, $told);
	}

	pg_assert_same(0, preg_match('~requests/57/canvas~', $told), 'the talk\'s own canvas routes refuse a channel');
	pg_assert_contains('requests/57/canvas (action draw)', ws_api_claude_drawing_routed($text, 57), 'a talk as before');
	pg_assert_contains('ws_api_canvas_drawing_brief($row)', pg_test_function_source('ws_ai_briefing'));
}

// ── The share of the day ─────────────────────────────────────────────────────

function api_canvas_drawing_3d_test_share($most, $share, &$asked, array $options = array())
{
	$context = api_drawing_3d_test_context($asked, $options, array('applications' => true, 'share' => $share));
	$count = array('used' => 0, 'most' => $most, 'site_used' => 0, 'site_most' => $most * 2);
	pg_drawing_3d_state_set(array('daily' => array('draft' => $count, 'final' => $count), 'resets_at' => DRAWING_3D_TEST_NOW + 7200), $context);

	return $context;
}

function api_canvas_drawing_3d_test_scene($n)
{
	return array('scene' => str_replace('[0.7,0]', '[0.' . $n . ',0]', API_DRAWING_3D_SCENE));
}

function test_drawing_3d_share_figures()
{
	$state = pg_drawing_3d_state_normalize(array(), '');
	pg_assert_same(null, pg_drawing_3d_share_most($state, 'draft', 50), 'no number of the day known');
	pg_assert_same(0, pg_drawing_3d_share_most($state, 'draft', 0), 'none is none all the same');
	$state['daily']['draft'] = array('used' => 0, 'most' => 100);
	pg_assert_same(50, pg_drawing_3d_share_most($state, 'draft', PG_DRAWING_3D_SHARE));
	$state['daily']['draft'] += array('site_used' => 0, 'site_most' => 25);
	pg_assert_same(13, pg_drawing_3d_share_most($state, 'draft', 50), 'of the site\'s own share, the smaller one');

	foreach (array(array(30, 30), array(0, 0), array(100, 100), array(101, 50), array(-1, 50), array('7', 50)) as $is) {
		pg_assert_same($is[1], pg_drawing_3d_share(array('share' => $is[0])), json_encode($is[0]));
	}

	// Another day: counted from nothing, until the next end of a day.
	$state['resets_at'] = 1000;
	$state['applications'] = array('until' => 1000, 'draft' => 9, 'final' => 1, 'long' => 0);
	pg_assert_same(9, pg_drawing_3d_share_used($state, 999)['draft']);
	pg_assert_same(array('until' => 87400, 'draft' => 0, 'final' => 0, 'long' => 0), pg_drawing_3d_share_used($state, 1000));
}

function test_drawing_3d_share_of_applications()
{
	$context = api_canvas_drawing_3d_test_share(4, 50, $asked);
	$app = api_drawing_3d_test_app();
	$drawn = function () use ($context) {
		return pg_drawing_3d_state($context)['applications']['draft'];
	};

	$first = api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(1), $app, $context);
	pg_assert_same(array('done', 1), array($first['state'], $drawn()));
	api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(1), $app, $context);
	api_file_drawing_3d_state($first['id'], $app, $context);
	pg_assert_same(1, $drawn(), 'the same recipe counts once');

	// All applications together.
	api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(2), api_drawing_3d_test_app(5), $context);
	$before = $asked;
	$third = api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(3), $app, $context);
	$told = ws_api_claude_drawing_refusal($third);
	pg_assert_same(array(429, 'quota_exceeded', 7200, 2, $before), array($told['status'], $told['code'], $told['wait'], $drawn(), $asked), 'past it nobody is asked');
	pg_assert_contains('applications', $third['error']);
	pg_assert_same('used', api_file_drawing_3d_shut(true, $context)['code'], 'told before a recipe is read');
	pg_assert_contains(gmdate('H:i', DRAWING_3D_TEST_NOW + 7200), api_file_drawing_3d_shut(true, $context)['error']);
	pg_assert_same(null, api_file_drawing_3d_shut(false, $context), 'the guide and a draft are still read');

	// Said as theirs, with their number and the moment in UTC; a draft's
	// answer counts down to it.
	$at = gmdate('Y-m-d\TH:i:s\Z', DRAWING_3D_TEST_NOW + 7200);

	foreach (array($third, api_file_drawing_3d_shut(true, $context)) as $refusal) {
		$told = api_file_drawing_3d_used_told($refusal, $context);
		pg_assert_same(array('limit' => 2, 'resets_at' => $at), $told['more']);
		pg_assert_contains(pg_drawing_3d_used_text('applications', $at), $told['error']);
	}

	pg_assert_same(array(1, 0), array($first['left_today'], api_file_drawing_3d_left($context)));
	pg_drawing_3d_state_set(array('used_until' => array('draft' => DRAWING_3D_TEST_NOW + 7200)), $context);
	pg_assert_contains(pg_drawing_3d_used_text('licence', $at), api_file_drawing_3d_used_told($third, $context)['error'], 'the licence\'s own number is used up too: nobody draws');
	pg_drawing_3d_state_set(array('used_until' => array('draft' => 0)), $context);

	// What is there already costs nothing, and a person still draws.
	pg_assert_same('done', api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(1), $app, $context)['state']);
	pg_assert_true('used' !== pg_drawing_3d_order('draft', api_canvas_drawing_3d_test_scene(4)['scene'], array(), 10, array('applications' => false) + $context)['result'], 'a person');
	pg_assert_same('', ws_canvas_ai_drawing_closed($context), 'the assistants\' tools stay');

	// The next day.
	$later = array('now' => DRAWING_3D_TEST_NOW + 7201) + $context;
	pg_assert_same(0, pg_drawing_3d_share_wait('draft', $later));

	// None at all.
	pg_assert_same(0, api_file_drawing_3d_left(array('share' => 0) + $context));
	pg_assert_same('used', api_file_drawing_3d_shut(true, array('share' => 0) + $context)['code']);
}

function test_drawing_3d_share_gives_back()
{
	foreach (array('refuse', 'away') as $option) {
		$context = api_canvas_drawing_3d_test_share(4, 50, $asked, array($option => true));
		pg_assert_true(isset(api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(1), api_drawing_3d_test_app(), $context)['error']));
		pg_assert_same(0, pg_drawing_3d_state($context)['applications']['draft'], $option . ': nothing was drawn');
	}

	// One that is still being drawn is counted, once.
	$context = api_canvas_drawing_3d_test_share(4, 50, $asked, array('slow' => 5));
	$app = api_drawing_3d_test_app();
	$told = api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(1), $app, $context);
	pg_assert_same('running', $told['state']);
	api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(1), $app, $context);

	for ($try = 0; $try < 8 && ($told['state'] === 'running'); $try++) {
		$told = api_file_drawing_3d_state($told['id'], $app, $context);
	}

	pg_assert_same(array('done', 1), array($told['state'], pg_drawing_3d_state($context)['applications']['draft']));
}

// The full size of an application's picture counts too; past the share its
// draft stands there and waits, as when the day is used up.
function test_drawing_3d_share_full_size()
{
	$context = api_canvas_drawing_3d_test_share(2, 50, $asked);
	$app = api_drawing_3d_test_app();
	$told = api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(1), $app, $context);
	$keep = function () {
		return array('id' => 71, 'url' => '/drawing.png');
	};
	$lay = function () use ($told, $app, $context, $keep) {
		return pg_picture_drawing_3d_ground(api_drawing_3d_test_doc(1600, 900), api_file_drawing_3d_ground($told['id'], $app, $context), 1, 1, array('keep' => $keep) + $context);
	};
	pg_assert_same(array(true, 1), array($lay()['full'], pg_drawing_3d_state($context)['applications']['final']));

	pg_drawing_3d_state_set(array('applications' => array('final' => 1, 'draft' => 0, 'long' => 0, 'until' => DRAWING_3D_TEST_NOW + 7200)), $context);
	$told = api_drawing_3d_test_draw(api_canvas_drawing_3d_test_scene(2), $app, $context);
	$laid = pg_picture_drawing_3d_ground(api_drawing_3d_test_doc(1600, 900), api_file_drawing_3d_ground($told['id'], $app, $context), 1, 1, array('keep' => $keep) + $context);
	pg_assert_same(array(false, 'draft', true), array($laid['full'], $laid['doc']->layers[0]->drawing3d->kind, isset($laid['doc']->layers[0]->drawing3d->want)));

	// Every route of an application draws with it.
	foreach (array('api_file_drawing_3d_open', 'api_file_drawing_3d_draft', 'api_file_drawing_3d_get', 'api_file_drawings_create') as $name) {
		pg_assert_contains('api_file_drawing_3d_context()', pg_test_function_source($name), $name);
	}

	pg_assert_contains("array('applications' => true)", pg_test_function_source('ws_api_canvas_drawing_pixels'));
}

// ── One Undo brings the old drawing back ─────────────────────────────────────

// The answer takes the old drawing away and lays the new one in its place:
// the person's one Undo gives the old one back, whichever came first.
function test_assistant_canvas_drawing_swap_is_one_undo()
{
	$got = assistant_canvas_test_lines('window.PgImageEditor.parts.icons = {}; Editor.views = []; Editor.layerTypes = {}; Editor.selectTools = []; Editor.panels = {}; Editor.pointers = {}; require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_drawing3d.js') . ');' . <<<'JS'
e.assistDrawn = function () {};
var field = function (id) { return { id: id, kind: 'draft', scene: '{"items":[]}', size: [160, 80], items: {} }; };
var old = { id: 'l9', type: 'image', name: 'Old', src: 'data:o', x: 0, y: 0, w: 800, h: 400, rot: 0, drawing3d: field('a') };
var add = { op: 'add', type: 'drawing3d', drawing: 'd1', natural: [160, 80], src: 'data:d', cover: true, drawing3d: field('b') };
[[{ op: 'remove', layer: 'l9' }, add], [add, { op: 'remove', layer: 'l9' }]].forEach(function (ops, n) {
    e.history = new M.History(100);
    e.doc.layers = [M.clone(old), rect('l1', 'A', 10)];
    var before = M.clone(e.doc);
    send(n + 1);
    var job = answer(n + 11, n + 1, ops);
    var drawings = function () { return e.doc.layers.filter(function (l) { return l.drawing3d; }).map(function (l) { return l.drawing3d.id; }); };
    out['way' + n] = [rows(job), drawings()];
    e.undo();
    out['way' + n].push(drawings(), M.sameDocument(before, e.doc));
});
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);

	foreach (array('way0', 'way1') as $way) {
		pg_assert_same(array(array('ok', 'ok'), array('b'), array('a'), true), $got[$way], $way);
	}
}
