<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI's 3D drawings on the open canvas (includes/workspace/
 * canvas_ai_drawing3d.php and what joins it): when the tools are offered and
 * what is told when they are not, the guide in one answer with the nearest
 * examples, a draft from a recipe and from a change, the board's shape,
 * refusals and the limits of an answer, a drawing and what is laid on its
 * things as operations of change_canvas, the drafts the model is shown; then
 * the canvas's side under Node. The address is the stand-in for sandboxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/drawing_3d_words_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_drawing3d.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_keys.php');

const CANVAS_AI_DRAWING3D_SCENE = '{"size":"cover","stage":"lilac","items":[{"id":"cup","object":"sneaker","at":[0.7,0]},{"id":"tag","object":"price-tag","at":[-0.6,0],"blank":true,"colors":{}}]}';

// A line from a canvas of 800 x 400 with a title and a 3D drawing, whose
// recipe came along.
function canvas_ai_drawing3d_test_outline(array $more = array())
{
	return $more + array(
		'size'     => array('w' => 800, 'h' => 400),
		'scope'    => 'canvas',
		'layers'   => array(
			array('id' => 'l1', 'kind' => 'image', 'name' => 'Box', 'box' => array(500, 100, 200, 200), 'text' => '', 'fill' => '', 'drawing3d' => true),
			array('id' => 'l2', 'kind' => 'text', 'name' => 'Title', 'box' => array(10, 10, 100, 20), 'text' => 'Kahve', 'fill' => ''),
		),
		'drawings' => array(
			'l1' => array('scene' => '{"items":[{"id":"box","object":"parcel","colors":{}}]}', 'items' => array('box' => array('box' => array(10, 10, 90, 90), 'write' => array(array('middle' => array(50, 50), 'width' => 40, 'height' => 20)))), 'free' => array(), 'beside' => array()),
			'l2' => array('scene' => '{}'),
		),
	);
}

// Runs $test with a request whose work file holds the canvas, and takes the
// file away again.
function canvas_ai_drawing3d_test_request($test, array $outline = array())
{
	$id = 1900000000 + random_int(1, 9999999);
	ws_talk_work_file_change($id, function ($file) use ($outline) {
		return array('canvas_asked' => ws_talk_canvas_asked_of(ws_talk_canvas_check(canvas_ai_drawing3d_test_outline($outline))['outline'])) + $file;
	});

	try {
		$test(array('id' => $id, 'requested_by' => 3, 'channel_id' => 0));
	} finally {
		@unlink(ws_talk_work_path($id));
	}
}

function canvas_ai_drawing3d_test_context(array $options = array())
{
	return drawing_3d_layer_test_context($options, array('rate' => function () {
		return false;
	}));
}

function canvas_ai_drawing3d_test_state($words = 'Kahve fincanı olan bir kapak')
{
	return array('request' => $words, 'messages' => array(array('role' => 'system', 'content' => ''), array('role' => 'user', 'content' => $words)));
}

// ── When it is offered ───────────────────────────────────────────────────────

function test_canvas_ai_drawing3d_closed()
{
	$context = canvas_ai_drawing3d_test_context();
	pg_assert_same('', ws_canvas_ai_drawing_closed($context), 'offered: no reason');

	foreach (array('demonstration' => array('demo' => true), 'no licence key' => array('key' => ''), 'switched off' => array('on' => false)) as $why => $more) {
		pg_assert_contains($why, ws_canvas_ai_drawing_closed($more + $context), $why);
	}

	pg_drawing_3d_state_set(array('used_until' => array('draft' => DRAWING_3D_TEST_NOW + 3600)), $context);
	pg_assert_same('today\'s 3D drawings of the licence are used up; they start again at ' . gmdate('H:i', DRAWING_3D_TEST_NOW + 3600), ws_canvas_ai_drawing_closed($context));
	pg_drawing_3d_state_set(array('used_site' => array('draft' => true)), $context);
	pg_assert_contains('this site\'s share', ws_canvas_ai_drawing_closed($context));

	pg_drawing_3d_state_set(array('enabled' => false), $context);
	pg_assert_contains('does not include', ws_canvas_ai_drawing_closed($context));
	pg_assert_contains('not known yet', ws_canvas_ai_drawing_closed(array('path' => $context['path'] . '/none') + $context));

	// The tools, with nothing asked of a site that has no key.
	pg_assert_same(array(), ws_canvas_ai_drawing_tools(function ($name) {
		return $name;
	}));
	pg_assert_same('draw_3d', implode(' ', array_intersect(array('draw_3d'), call_user_func_array('array_merge', array_values(ws_assistant_abilities())))), 'the list the Connections page reads');

	// The reason is told only to a request that names a 3D drawing.
	foreach (array('3D bir fincan çiz', 'Üç boyutlu bir kupa', 'A cup in 3-D', 'Zeichne eine dreidimensionale Tasse', 'a 3d render') as $words) {
		pg_assert_contains('no licence key', implode(' ', ws_canvas_ai_drawing_closed_told($words, 'no licence key')), $words);
		pg_assert_same(array(), ws_canvas_ai_drawing_closed_told($words, ''), 'nothing where it is offered');
	}

	pg_assert_same(array(), ws_canvas_ai_drawing_closed_told('Başlığı büyüt', 'no licence key'));
}

function test_canvas_ai_drawing3d_group()
{
	$tools = array_map(function ($name) {
		return array('function' => array('name' => $name));
	}, array('answer', 'read_3d_guide', 'draw_3d'));
	$names = function ($words, $loaded = array()) use ($tools) {
		return array_map(function ($tool) {
			return $tool['function']['name'];
		}, ws_ai_tools_pick($tools, ws_ai_tool_groups_called($words, false, $loaded)));
	};

	foreach (array('Kapak için bir kahve fincanı, başlık solda', 'A cover with a coffee cup', 'Ein Deckblatt mit einer Tasse in 3D', 'bir görsel çiz', 'Ürün MAKETİ hazırla', 'bir hikâye görseli') as $words) {
		pg_assert_true(in_array('draw_3d', $names($words), true) && in_array('read_3d_guide', $names($words), true), $words);
	}

	pg_assert_same(array('answer', 'load_tools'), $names('Başlığı kırmızı yap'), 'named by load_tools alone');
	pg_assert_true(in_array('draw_3d', $names('Kutuyu yeşil yap', array('drawing3d')), true), 'a canvas that holds a drawing');
	pg_assert_contains("['drawings']", pg_test_function_source('ws_ai_tools_offered'));

	pg_assert_same(8000, ws_ai_step_room(array(), $tools), 'the room of a long recipe');
	pg_assert_true(ws_ai_holds_answer('draw_3d', array('error' => 'x')) && ws_ai_holds_answer('draw_3d', null), 'no answer tells of a drawing that is not there');
	pg_assert_false(ws_ai_holds_answer('draw_3d', array('drawing' => 'd1')));
}

// ── The guide ────────────────────────────────────────────────────────────────

function test_canvas_ai_drawing3d_guide()
{
	$example = function ($en, $tr, $shows) {
		return (object) array('request' => (object) array('en' => $en, 'tr' => $tr), 'shows' => $shows, 'scene' => json_decode('{"items":[{"id":"' . substr(md5($en), 0, 6) . '","colors":{}}],"more":"' . str_repeat('x', 1300) . '"}'));
	};
	$list = array(
		$example('A sale with a tag', 'Etiketli bir indirim', 'a tag'),
		$example('A coffee post', 'Bir kahve gönderisi', 'a cup on a saucer'),
		$example('Website security', 'Web sitesi güvenliği', 'a shield'),
		$example('A travel story', 'Bir seyahat hikâyesi', 'a suitcase'),
	);
	$first = function ($words) use ($list) {
		return array_map(function ($one) {
			return $one->request->en;
		}, ws_canvas_ai_drawing_nearest($list, $words));
	};

	pg_assert_same(array('A coffee post', 'A sale with a tag'), $first('Kahveler için, kahvenin yanında fincan'), 'beginnings, without accents');
	pg_assert_same(array('A travel story', 'A sale with a tag'), $first('SEYAHATLER için görsel'));
	pg_assert_same(array('A sale with a tag', 'A coffee post'), $first('xyz'), 'equal: the catalogue\'s order');

	// As long as the address's own: whole in one answer, its end included.
	$catalogue = (object) array('guide' => (object) array('start' => str_repeat("a \"b\"\n", 1083), 'things' => str_repeat("t \"u\"\n", 716), 'shapes' => str_repeat("s \"v\"\n", 733) . 'THE END', 'movement' => 'MOVES'), 'examples' => (object) array('list' => $list));
	$text = ws_canvas_ai_drawing_guide_text($catalogue, 'kahve');
	$message = ws_ai_tool_message('c1', $text, '', 20000)['content'];
	pg_assert_contains('THE END', $message);
	pg_assert_contains(json_encode($list[1]->scene), $message, 'the recipe as it is, an empty object too');
	pg_assert_contains(json_encode($list[0]->scene), $message);
	pg_assert_false(strpos($message, '[cut]') !== false);
	pg_assert_false(strpos($message, 'MOVES') !== false, 'movement is asked for by itself');
	pg_assert_contains("'read_3d_guide') ? 20000 : 12000", pg_test_function_source('ws_ai_step'));

	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context();
		$state = canvas_ai_drawing3d_test_state();
		pg_assert_contains('# How to write the scene', ws_canvas_ai_drawing_run($row, $state, 'read_3d_guide', array(), $context));
		pg_assert_contains('float', ws_canvas_ai_drawing_run($row, $state, 'read_3d_guide', array('part' => 'movement'), $context));

		$recipe = ws_canvas_ai_drawing_run($row, $state, 'read_3d_guide', array('layer' => 'Box'), $context);
		pg_assert_contains('"colors":{}', $recipe['scene'], 'the recipe of a drawing on the canvas');
		pg_assert_same(40, $recipe['items']->box->write[0]->width);
		pg_assert_contains('There is no 3D drawing "Title"', ws_canvas_ai_drawing_run($row, $state, 'read_3d_guide', array('layer' => 'Title'), $context)['error']);

		$away = canvas_ai_drawing3d_test_context(array('away' => true));
		pg_assert_contains('Tell the person', ws_canvas_ai_drawing_run($row, $state, 'draw_3d', array('as' => 'ground', 'scene' => '{"items":[]}'), $away)['error'], 'nobody draws');
	});
}

// ── A draft ──────────────────────────────────────────────────────────────────

function test_canvas_ai_drawing3d_size()
{
	pg_assert_same(array(1600, 800), ws_canvas_ai_drawing_size(array('w' => 800, 'h' => 400)), 'a wide board');
	pg_assert_same(array(900, 1600), ws_canvas_ai_drawing_size(array('w' => 1080, 'h' => 1920)), 'a tall one');
	pg_assert_same(array(1600, 240), ws_canvas_ai_drawing_size(array('w' => 2000, 'h' => 100)), 'no side under the least');

	$scene = json_decode('{"size":[10,10],"items":[]}');
	ws_canvas_ai_drawing_as($scene, 'ground', array('w' => 1080, 'h' => 1920));
	pg_assert_same(array(900, 1600), $scene->size, 'the board, whatever the recipe says');

	$scene = json_decode('{"stage":"lilac","items":[]}');
	ws_canvas_ai_drawing_as($scene, 'thing', array('w' => 1080, 'h' => 1920));
	pg_assert_same('{"stage":{"transparent":true},"items":[],"size":[1200,1200]}', json_encode($scene));
	$scene->size = array(600, 900);
	ws_canvas_ai_drawing_as($scene, 'thing', null);
	pg_assert_same(array(600, 900), $scene->size, 'a thing keeps the size of its recipe');

	$result = json_decode('{"free":{"left":45,"right":5},"beside":{"side":"left","ink":"#1d1836"}}');
	pg_assert_same(array('side' => 'left', 'x' => 20, 'y' => 20, 'w' => 320, 'h' => 360, 'ink' => '#1d1836'), ws_canvas_ai_drawing_room($result, array('x' => 0, 'y' => 0, 'w' => 800, 'h' => 400)));
	$result = json_decode('{"free":{"left":5,"bottom":50},"beside":{}}');
	pg_assert_same(array('side' => 'bottom', 'x' => 120, 'y' => 220, 'w' => 760, 'h' => 160), ws_canvas_ai_drawing_room($result, array('x' => 100, 'y' => 0, 'w' => 800, 'h' => 400)), 'a cropped photo\'s corner');
	pg_assert_same(null, ws_canvas_ai_drawing_room(json_decode('{"free":{"left":5,"right":5}}'), array('x' => 0, 'y' => 0, 'w' => 800, 'h' => 400)), 'both sides nearly full');
}

function test_canvas_ai_drawing3d_drafts()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context();
		$state = canvas_ai_drawing3d_test_state();
		$draw = function ($args, $with = null) use ($row, &$state, $context) {
			return ws_canvas_ai_drawing_run($row, $state, 'draw_3d', $args, $with ?? $context);
		};
		$sent = function ($name) use ($row, $context) {
			return json_decode(pg_drawing_3d_kept(ws_talk_work_file($row['id'])['drawings3d'][$name]['id'], $context)->sent);
		};

		$first = $draw(array('as' => 'ground', 'scene' => "```json\n" . CANVAS_AI_DRAWING3D_SCENE . "\n```"));
		pg_assert_same('d1', $first['drawing'] ?? json_encode($first));
		pg_assert_true(isset($first['items']->tag->write, $first['free'], $first['notes'], $first['room']), 'places, free sides, notes and the room');
		pg_assert_same(array(1600, 800), $sent('d1')->scene->size, 'the board\'s shape');
		pg_assert_same('draft', $sent('d1')->kind);
		pg_assert_same('d1', $state['images_asked'][0]['name'], 'shown with the next turn');

		pg_assert_same('d1', $draw(array('as' => 'ground', 'scene' => CANVAS_AI_DRAWING3D_SCENE))['drawing'], 'the same recipe is the same draft');

		$second = $draw(array('from' => 'd1', 'change' => '{"size":[300,300],"items":{"tag":null}}'));
		pg_assert_same('d2', $second['drawing'] ?? json_encode($second));
		pg_assert_same('{"items":{"tag":null}}', json_encode($sent('d2')->change), 'a ground keeps the board\'s shape');

		pg_assert_same('d3', $draw(array('from' => 'l1', 'change' => '{"items":{"box":{"turn":20}}}'))['drawing'], 'a drawing on the canvas');
		pg_assert_contains('"colors":{}', json_encode($sent('d3')->scene), 'an empty object is not made a list');

		// Two refusals: the reason word for word, no name, no draft counted.
		$refuses = array('path' => $context['path']) + canvas_ai_drawing3d_test_context(array('refuse' => true));

		foreach (array('{"a":1}', '{"a":2}') as $scene) {
			$refused = $draw(array('as' => 'thing', 'scene' => $scene), $refuses);
			pg_assert_contains('The recipe was refused: items[0]', $refused['error']);
		}

		foreach (array(array(), array('scene' => '{}', 'from' => 'd1'), array('scene' => '{}'), array('scene' => 'no', 'as' => 'thing'), array('from' => 'd1', 'change' => '[1]'), array('from' => 'd9', 'change' => '{}')) as $args) {
			pg_assert_true(isset($draw($args)['error']), json_encode($args));
		}

		pg_assert_same(array('d1', 'd2', 'd3'), array_keys(ws_talk_work_file($row['id'])['drawings3d']));

		foreach (array(4, 5, 6) as $n) {
			pg_assert_same('d' . $n, $draw(array('as' => 'thing', 'scene' => '{"items":[{"id":"i' . $n . '","object":"sneaker"}]}'))['drawing']);
		}

		pg_assert_contains('at most 6 drafts', $draw(array('as' => 'thing', 'scene' => '{"items":[{"id":"i7","object":"sneaker"}]}'))['error']);
		pg_assert_true(isset(ws_canvas_ai_drawing_run(array('id' => 0), $state, 'draw_3d', array())['error']), 'no open canvas');
	});
}

// Still being drawn after both waits, asked for again later.
function test_canvas_ai_drawing3d_slow()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context(array('slow' => 4));
		$state = canvas_ai_drawing3d_test_state();
		$told = ws_canvas_ai_drawing_run($row, $state, 'draw_3d', array('as' => 'ground', 'scene' => CANVAS_AI_DRAWING3D_SCENE), $context);

		if (($told['state'] ?? '') === 'running') {
			pg_assert_true(empty($state['images_asked']), 'nothing to show yet');
			pg_assert_contains('not finished', ws_talk_canvas_ops_check('[{"op":"add","type":"drawing3d","drawing":"d1","cover":true}]', ws_talk_canvas_asked($row['id']) + array('drawn' => ws_canvas_ai_drawings_drawn(ws_talk_work_file($row['id']), $context)))['error']);
		}

		for ($i = 0; ($i < 4) && (($told['state'] ?? '') === 'running'); $i++) {
			$told = ws_canvas_ai_drawing_run($row, $state, 'draw_3d', array('from' => 'd1'), $context);
		}

		pg_assert_same('d1', $told['drawing'] ?? json_encode($told));
		pg_assert_true(isset($told['items']), 'finished');
	});
}

// ── Its operations ───────────────────────────────────────────────────────────

function test_canvas_ai_drawing3d_operations()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context();
		$state = canvas_ai_drawing3d_test_state();
		ws_canvas_ai_drawing_run($row, $state, 'draw_3d', array('as' => 'ground', 'scene' => CANVAS_AI_DRAWING3D_SCENE), $context);
		ws_canvas_ai_drawing_run($row, $state, 'draw_3d', array('from' => 'd1', 'change' => '{"items":{"tag":null}}'), $context);
		$asked = ws_talk_canvas_asked($row['id']) + array('drawn' => ws_canvas_ai_drawings_drawn(ws_talk_work_file($row['id']), $context));
		$check = function ($ops, $before = array()) use ($asked) {
			return ws_talk_canvas_ops_check($ops, $asked, null, $before);
		};
		$place = array('op' => 'add', 'type' => 'drawing3d', 'drawing' => 'd1', 'cover' => true);
		$text = array('op' => 'add', 'type' => 'text', 'text' => '%20', 'on' => array('drawing' => 'd1', 'item' => 'tag'));

		$got = $check(array($place, $text));
		pg_assert_same('', $got['error']);
		pg_assert_same($asked['drawn']['d1']['id'], $got['operations'][0]['drawing3d']['id']);
		pg_assert_same(array('id' => $asked['drawn']['d1']['id'], 'item' => 'tag', 'n' => 0), $got['operations'][1]['on']);
		pg_assert_true($check(array($text), $got['operations'])['ok'], 'placed in an earlier call');
		pg_assert_same(array('layer' => 'l1', 'item' => 'box', 'n' => 0), $check(array(array('on' => array('layer' => 'Box', 'item' => 'box')) + $text))['operations'][0]['on']);

		foreach (array(
			'is not on the canvas'          => array($text),
			'nothing' . ''                  => array(array('drawing' => 'd9') + $place),
			'leave x, y, w and h out'       => array(array('x' => 4) + $place),
			'on takes the place of x'       => array($place, array('x' => 4, 'y' => 4) + $text),
			'words have no place on "tag"'  => array(array('drawing' => 'd2') + $place, array('on' => array('drawing' => 'd2', 'item' => 'tag')) + $text),
			'words have no place 3 on'      => array($place, array('on' => array('drawing' => 'd1', 'item' => 'tag', 'n' => 3)) + $text),
			'is no 3D drawing whose places' => array(array('on' => array('layer' => 'Title', 'item' => 'box')) + $text),
			'on is {"drawing"'              => array($place, array('on' => 'd1') + $text),
			'on is for a text or a picture' => array($place, array('op' => 'add', 'type' => 'shape', 'on' => array('drawing' => 'd1', 'item' => 'tag'))),
			'drawing is a drawing3d\'s'     => array(array('op' => 'add', 'type' => 'text', 'text' => 'a', 'drawing' => 'd1')),
			'at most 3 3D drawings'         => array($place, $place, $place, $place),
		) as $why => $ops) {
			$got = $check($ops);
			pg_assert_false($got['ok'], $why);
			pg_assert_contains(($why === 'nothing') ? 'the name draw_3d gave: d1, d2.' : $why, $got['error']);
		}

		// Words of the assistant's own that would stand on a thing.
		$asked['drawn']['d1']['field'] = json_decode('{"id":"a1","scene":"{}","items":{"cup":{"box":[50,10,90,90]}},"free":{"left":45},"beside":{"side":"left"}}', true);
		$title = array('op' => 'add', 'type' => 'text', 'text' => 'Taze kahve', 'size' => 40, 'x' => 420, 'y' => 100);
		pg_assert_contains('would stand on "cup" of d1. The free room is x 20, y 20, w 320, h 360', $check(array($place, $title))['error'] . ws_talk_canvas_ops_check(array($place, $title), $asked)['error']);
		pg_assert_true(ws_talk_canvas_ops_check(array($place, array('x' => 20) + $title), $asked)['ok'], 'in the free room');
		pg_assert_true(ws_talk_canvas_ops_check(array($title), $asked)['ok'], 'nothing placed');
	});

	// Free photos keep what they are laid on; the work list tells the drawing.
	pg_assert_contains("array('on')", pg_test_function_source('ws_talk_canvas_photo_step'));
	pg_assert_same('place_3d', ws_talk_work_line('change_canvas', array(), array('ok' => true, 'placed' => 1), 1)['tool']);
	pg_assert_same('change_canvas', ws_talk_work_line('change_canvas', array(), array('ok' => true), 1)['tool']);
	pg_assert_same(array(lang('Drew a 3D draft'), lang('Placed a 3D drawing')), array(ws_talk_work_label('draw_3d'), ws_talk_work_label('place_3d')));
}

// A turning object: only where the assistant was asked for one, kept through a
// change and put on a cut-out's first thing; every other drawing is as it was.
function test_canvas_ai_drawing3d_turning()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context();
		$state = canvas_ai_drawing3d_test_state();
		$draw = function ($args) use ($row, &$state, $context) {
			return ws_canvas_ai_drawing_run($row, $state, 'draw_3d', $args, $context);
		};
		$shoe = '{"items":[{"id":"shoe","object":"sneaker"}]}';
		$draw(array('as' => 'thing', 'scene' => $shoe));
		$draw(array('as' => 'thing', 'scene' => str_replace('shoe', 'boot', $shoe), 'turning' => true));
		$draw(array('from' => 'd2', 'change' => '{"items":{"boot":{"turn":30}}}'));
		$draw(array('from' => 'd2', 'change' => '{"items":{"boot":{"turn":40}}}', 'turning' => false));
		pg_assert_contains('turning is for a cut-out', json_encode($draw(array('as' => 'ground', 'scene' => $shoe, 'turning' => true))));

		$file = ws_talk_work_file($row['id']);
		$drawn = ws_canvas_ai_drawings_drawn($file, $context);
		pg_assert_same(array('id', 'as'), array_keys($file['drawings3d']['d1']), 'kept as before');
		pg_assert_same(array(null, array('item' => 'boot'), array('item' => 'boot'), null), array_map(function ($name) use ($drawn) {
			return $drawn[$name]['field']['turn'] ?? null;
		}, array('d1', 'd2', 'd3', 'd4')));
	});
	pg_assert_same('', ws_canvas_ai_drawing_turning_item(json_decode('{"scene":{"items":[{"id":"a"}]}}')), 'one with a ground');
}

// The recipes beside the outline: kept with the request, never in its state.
function test_canvas_ai_drawing3d_outline()
{
	$got = ws_talk_canvas_check(json_encode(canvas_ai_drawing3d_test_outline()));
	pg_assert_same(array('l1'), array_keys($got['outline']['drawings']), 'only a 3D drawing\'s');
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 800, 'h' => 400), ws_talk_canvas_asked_of($got['outline'])['size']);
	pg_assert_false(strpos(ws_talk_canvas_state($got['outline']), 'parcel') !== false, 'the state holds no recipe');

	$large = canvas_ai_drawing3d_test_outline();
	$large['drawings']['l1']['scene'] = '{"a":"' . str_repeat('x', WS_CANVAS_AI_RECIPES) . '"}';
	$got = ws_talk_canvas_check(json_encode($large));
	pg_assert_true($got['ok'] && !isset($got['outline']['drawings']), 'past the room: told without its recipe');
	$large['drawings'] = 'x';
	pg_assert_true(ws_talk_canvas_check(json_encode($large))['ok']);
}

// Of the drafts the model is sent the last two; they take no picture's place.
function test_canvas_ai_drawing3d_looks()
{
	$file = function ($n) {
		return array('message_id' => 0, 'file_id' => 0, 'name' => 'd' . $n, 'drawing3d' => str_repeat((string) $n, 32));
	};

	pg_assert_same(array($file(1)), ws_ai_images_kept(array($file(1))));
	pg_assert_contains('your 3D draft d1', ws_ai_images_lines(array('shown' => array($file(1)), 'not_shown' => array()))[0]);
	pg_assert_same(1, ws_ai_images_count(array('images_asked' => array($file(1), array('message_id' => 5)), 'images' => array(array('files' => array($file(2)))))));
	pg_assert_contains('$drafts-- <= 2', pg_test_function_source('ws_ai_images_messages'));
	pg_assert_same('', ws_canvas_ai_drawing_look_url('../state', array('path' => '/none')));
}

// ── The server's own edit of a canvas ────────────────────────────────────────

function test_canvas_ai_drawing3d_server_edit()
{
	$drawing = drawing_3d_words_test_drawing();
	$before = array('layers' => array($drawing, drawing_3d_words_test_text()));
	$moved = $before;
	$moved['layers'][0] = array('x' => 200, 'rot' => 90) + $drawing;
	$text = ws_canvas_attach_keep($before, $moved)['layers'][1];
	$place = pg_drawing_3d_place($moved['layers'][0], 'tag');
	pg_assert_true((abs($text['x'] + $text['w'] / 2 - $place['x'] - $place['w'] / 2) < 0.1) && (abs($text['rot'] - 90) < 0.1), 'goes with its place, once');
	pg_assert_same('d', $text['att']);
	pg_assert_true($text['on']['fit']);

	$gone = array('layers' => array($before['layers'][1]));
	$text = ws_canvas_attach_keep($before, $gone)['layers'][0];
	pg_assert_false(isset($text['on']) || isset($text['att']), 'the drawing deleted: it stays where it stands');
	pg_assert_same($before['layers'][1]['x'], $text['x']);

	$free = $before;
	unset($free['layers'][1]['att']);
	pg_assert_false(isset(ws_canvas_attach_keep($before, $free)['layers'][1]['on']), 'detached');
}

// ── The canvas ───────────────────────────────────────────────────────────────

const CANVAS_AI_DRAWING3D_JS = <<<'JS'
var place = { middle: [50, 50], width: 40, height: 20, angle: 0, ground: '#ffffff', ink: '#1d1836' };
function step(id, more) { return Object.assign({ op: 'add', type: 'drawing3d', drawing: 'd1', natural: [160, 80], src: 'data:d', drawing3d: field(id, 'draft', { size: [160, 80], items: { tag: { box: [30, 30, 70, 70], write: [place] } } }) }, more || {}); }
JS;

function test_canvas_ai_drawing3d_browser()
{
	$r = drawing_3d_layer_test_node(DRAWING_3D_WORDS_LAYOUT . CANVAS_AI_DRAWING3D_JS . <<<'JS'
function board(layers) { var d = M.newDocument({ blank: { width: 400, height: 200 } }); d.layers = layers || []; return d; }
function run(doc, op, make) { return M.assistApply(doc, op, { scope: 'canvas', sel: [] }, Object.assign({ layout: layout, drawn: {} }, make || {})); }
function box(l) { return [l.x, l.y, l.w, l.h]; }
var out = {}, ground = { id: 'l1', type: 'rect', fill: 'solid', x: 0, y: 0, w: 400, h: 200, rot: 0 }, title = { id: 'l2', type: 'text', text: 'a', x: 5, y: 5, w: 10, h: 10, rot: 0 }, doc = board([ground, title]), r;
r = run(doc, step('a1', { cover: true }));
out.cover = [r.ok, r.layer, doc.layers.map(function (l) { return l.type; }), box(doc.layers[1]), doc.layers[1].drawing3d.id];
doc = board();
run(doc, step('a1', { cover: true, natural: [100, 100] }));
out.crop = box(doc.layers[0]);
run(doc, step('a1', { x: 10, y: 20, w: 80 }));
out.thing = box(doc.layers[1]);
run(doc, step('a1'));
out.middle = box(doc.layers[2]);
r = run(doc, { op: 'add', type: 'text', text: '-20', on: { id: 'a1', item: 'tag', n: 0 } }, { drawn: { a1: doc.layers[1].id } });
out.on = [r.ok, doc.layers[3].att === doc.layers[1].id, doc.layers[3].on.fit, doc.layers[3].color, doc.layers[3].x + doc.layers[3].w / 2, doc.layers[3].y + doc.layers[3].h / 2];
r = run(doc, { op: 'add', type: 'image', src: '/logo.png', natural: [100, 100], on: { layer: doc.layers[1].id, item: 'tag', n: 0 } });
out.logo = [r.ok, doc.layers[4].w, doc.layers[4].h];
out.refused = [run(doc, { op: 'add', type: 'text', text: 'x', on: { layer: doc.layers[1].id, item: 'cup', n: 0 } }).reason, run(doc, { op: 'add', type: 'text', text: 'x', on: { id: 'zz', item: 'tag', n: 0 } }).reason, run(doc, step('a1', { src: '' })).reason, doc.layers.length];
var full = step('a1'); full.drawing3d.scene = '"' + 'x'.repeat(301 * 1024) + '"';
out.full = run(doc, full).reason;
var o = M.assistOutline(doc, { scope: 'canvas', sel: [], size: { w: 400, h: 200 } });
out.told = [Object.keys(o.drawings).length, o.drawings[doc.layers[1].id].scene, Object.keys(o.drawings[doc.layers[1].id]).sort()];
window.pgImageEditorConfig.drawing3d = null;
out.plain = M.assistOutline(doc, { scope: 'canvas', sel: [], size: { w: 400, h: 200 } }).drawings === undefined;
tell(out);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(true, 'l3', array('rect', 'image', 'text'), array(0, 0, 400, 200), 'a1'), $r['cover'], 'over the ground, under the words');
	pg_assert_same(array(0, -100, 400, 400), $r['crop'], 'another shape fills the board, never stretched');
	pg_assert_same(array(10, 20, 80, 40), $r['thing'], 'its height follows');
	pg_assert_same(array(120, 60, 160, 80), $r['middle']);
	pg_assert_same(array(true, true, true, '#1d1836', 50, 40), $r['on'], 'on the thing, in its ink');
	pg_assert_same(array(true, 8, 8), $r['logo'], 'a picture whole');
	pg_assert_same(array('noplace', 'gone', 'nofit', 5), $r['refused'], 'refused, and nothing added');
	pg_assert_same('noroom', $r['full']);
	pg_assert_same(array(3, '{"items":[{"id":"a","at":{}}]}', array('beside', 'free', 'items', 'scene')), $r['told']);
	pg_assert_true($r['plain'], 'nothing of 3D while it is not offered');
}
