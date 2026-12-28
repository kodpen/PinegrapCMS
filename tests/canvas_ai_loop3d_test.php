<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a 3D drawing an assistant makes move (includes/workspace/
 * canvas_ai_loop3d.php and what joins it): seconds of draw_3d and its
 * refusals, the loop on the open canvas and on a talk's design, the piece
 * that waits for it, its file and layer on the design, a drawing changed
 * meanwhile, a loop that cannot be had; the server's layer against the
 * editor's, and a drawing swapped on the open canvas in one undo step. The
 * address is the stand-in for sandboxes; the editor runs under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/canvas_ai_design3d_test.php');
require_once(__DIR__ . '/drawing_3d_loop_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_loop3d.php');

const CANVAS_AI_LOOP3D_SCENE = '{"size":[1600,800],"stage":"lilac","items":[{"id":"cup","object":"sneaker","move":"float"},{"id":"tag","object":"price-tag","blank":true,"colors":{}}]}';
const CANVAS_AI_LOOP3D_CLEAR = '{"items":[{"id":"cup","object":"sneaker","move":"float","colors":{}}]}';
const CANVAS_AI_LOOP3D_USER = 900000031;

// A request whose drafts are for a canvas that has Files.
function canvas_ai_loop3d_test_request($test, &$doc = null)
{
	canvas_ai_design3d_test_request(function ($row, $draw, $context) use ($test) {
		$context += array('files' => true);
		$state = canvas_ai_drawing3d_test_state();
		$test($row, function ($args, array $more = array()) use ($row, &$state, $context) {
			return ws_canvas_ai_drawing_run($row, $state, 'draw_3d', $args, $more + $context);
		}, $context);
	}, $doc);
}

// A cover whose drawing moves, kept as draw_canvas keeps it: its document as
// objects and the ids of its loops.
function canvas_ai_loop3d_test_cover($row, $draw, $context, $scene = CANVAS_AI_LOOP3D_SCENE, $as = 'ground')
{
	$told = $draw(array('as' => $as, 'scene' => $scene, 'seconds' => 3));
	pg_assert_same('d1', $told['drawing'] ?? json_encode($told));
	$made = ws_canvas_design3d_made(array('drawing' => 'd1', 'svg' => CANVAS_AI_DESIGN3D_SVG), canvas_ai_design3d_test_known($row, $context));
	pg_assert_same('', $made['error']);
	ws_canvas_design3d_files($made['doc'], ws_canvas_design3d_pixels($made['doc'], $context), 9, array('id' => 3), function () {
		return array('id' => 71, 'url' => '/cover.png');
	});

	return array($made['doc'], ws_canvas_loop3d_order($made['doc'], $context));
}

// Runs the pieces of a design in $canvas (doc, version, folder, name) until
// the list is empty or $times is over; the work list's lines.
function canvas_ai_loop3d_test_wait($row, $ids, &$canvas, $context, $times = 20)
{
	ws_canvas_loop3d_wait($row, array('id' => 5, 'channel_id' => 4, 'file_id' => 71), CANVAS_AI_LOOP3D_USER, $ids);
	$puts = array();
	$context += array(
		'canvas' => function () use (&$canvas) {
			return ($canvas === null) ? null : array('doc' => json_decode(json_encode($canvas['doc'])), 'version' => $canvas['version'], 'source' => 'agent', 'folder' => 9, 'name' => 'Cover.png');
		},
		'keep'   => function ($user_id, $piece, $now) use (&$canvas) {
			if ($now['version'] !== $canvas['version']) {
				return false;
			}

			$canvas = array('doc' => $now['doc'], 'version' => $now['version'] + 1);

			return true;
		},
		'most'   => 0,
		'put'    => function ($id, $bytes, $type, $stem, $folder, $user, $still) use (&$puts) {
			$puts[] = array($type, $stem, $folder, $user['id'], $still !== '');

			return array('id' => 90, 'name' => $stem . '-loop.' . $type, 'url' => '/' . $stem . '-loop.' . $type);
		},
	);
	$now = time();

	try {
		for ($i = 0; ($i < $times) && ws_talk_pieces_read(CANVAS_AI_LOOP3D_USER); $i++) {
			ws_canvas_loop3d_run(CANVAS_AI_LOOP3D_USER, array('now' => $now + 60 * $i) + $context);
		}

		return array('left' => ws_talk_pieces_read(CANVAS_AI_LOOP3D_USER), 'lines' => array_column(ws_talk_work_read($row['id']), 'tool'), 'puts' => $puts);
	} finally {
		@unlink(ws_talk_pieces_path(CANVAS_AI_LOOP3D_USER));
	}
}

// ── The draft ────────────────────────────────────────────────────────────────

function test_canvas_ai_loop3d_draft()
{
	canvas_ai_loop3d_test_request(function ($row, $draw, $context) {
		$told = $draw(array('as' => 'ground', 'scene' => CANVAS_AI_LOOP3D_SCENE, 'seconds' => 3));
		pg_assert_contains('A loop of 3 seconds', $told['loop'] ?? json_encode($told));
		pg_assert_contains('beneath the words', $told['loop']);
		$kept = $draw(array('from' => 'd1', 'change' => '{"items":{"tag":{"turn":20}}}'));
		pg_assert_contains('A loop of 3 seconds', $kept['loop'] ?? json_encode($kept), 'a change of the draft keeps it');
		$still = $draw(array('as' => 'ground', 'scene' => str_replace('lilac', 'mint', CANVAS_AI_LOOP3D_SCENE)));
		pg_assert_false(isset($still['loop']), 'a move alone orders no loop');
		$clear = $draw(array('as' => 'thing', 'scene' => CANVAS_AI_LOOP3D_CLEAR, 'seconds' => 8));
		pg_assert_contains('plays on the canvas', $clear['loop'] ?? json_encode($clear));
		pg_assert_contains('a file beside the canvas too', $clear['loop']);

		$drawn = ws_canvas_ai_drawings_drawn(ws_talk_work_file($row['id']), $context);
		$loop = $drawn['d1']['field']['loop'];
		pg_assert_same(array(3, $drawn['d1']['id']), array($loop['seconds'], $loop['of']));
		pg_assert_same(1, preg_match('/\Anew-[0-9a-f]{12}\z/', $loop['want']), 'ordered once it is placed');
		pg_assert_false(isset($drawn['d3']['field']['loop']));
	});
}

// Said before anything is drawn: no Files, a length out of reach, nothing
// that moves, the day's loops used up.
function test_canvas_ai_loop3d_refusals()
{
	canvas_ai_loop3d_test_request(function ($row, $draw, $context) {
		$ask = array('as' => 'ground', 'scene' => CANVAS_AI_LOOP3D_SCENE, 'seconds' => 3);
		pg_assert_contains('Promise no loop', $draw($ask, array('files' => false))['error']);
		pg_assert_contains('from 2 to 8', $draw(array('seconds' => 9) + $ask)['error']);
		pg_assert_contains('from 2 to 8', $draw(array('seconds' => '4 s') + $ask)['error']);
		pg_assert_contains('Nothing in this recipe moves', $draw(array('scene' => CANVAS_AI_DESIGN3D_SCENE) + $ask)['error']);
		pg_assert_false(isset(ws_talk_work_file($row['id'])['drawings3d']), 'no draft was spent');

		// Known only once it is drawn: the draft stands, the loop does not.
		$draw(array('as' => 'ground', 'scene' => CANVAS_AI_DESIGN3D_SCENE));
		$told = $draw(array('from' => 'd1', 'change' => '{"items":{"cup":{"turn":5}}}', 'seconds' => 3));
		pg_assert_contains('Nothing in this recipe moves', $told['loop'] ?? json_encode($told));
		pg_assert_false(isset(ws_talk_work_file($row['id'])['drawings3d']['d2']['seconds']));

		pg_drawing_3d_state_set(array('used_until' => array('long' => DRAWING_3D_TEST_NOW + 3600)), $context);
		pg_assert_contains(pg_drawing_3d_used_text('licence'), $draw($ask)['error']);
		pg_assert_contains('as a still', $draw($ask)['error']);
		pg_assert_false(isset($draw(array('scene' => str_replace('lilac', 'mint', CANVAS_AI_LOOP3D_SCENE), 'as' => 'ground'))['error']), 'stills are still drawn');
	});

	// The open canvas says whether it lies in Files.
	$asked = function ($outline) {
		return ws_talk_canvas_asked_of(ws_talk_canvas_check(canvas_ai_drawing3d_test_outline($outline))['outline'])['files'];
	};
	pg_assert_same(array(true, false, false), array($asked(array('files' => true)), $asked(array()), $asked(array('files' => 'yes'))));
	pg_assert_true(ws_canvas_loop3d_files(array(), array('files' => true)));
	pg_assert_false(ws_canvas_loop3d_files(array(), array('files' => false)));
}

// ── A design of a talk ───────────────────────────────────────────────────────

// Ordered as the design is kept, laid as a version of it: a locked video
// layer over the drawing, under the words.
function test_canvas_ai_loop3d_design()
{
	canvas_ai_loop3d_test_request(function ($row, $draw, $context) {
		list($doc, $loops) = canvas_ai_loop3d_test_cover($row, $draw, $context);
		$loop = $doc->layers[0]->drawing3d->loop;
		pg_assert_same(array(array($loop->want), $doc->layers[0]->drawing3d->id, 'final'), array($loops['ids'], $loop->of, $doc->layers[0]->drawing3d->kind), 'of the full size');
		pg_assert_contains('still to come', $loops['told']);
		pg_assert_same('awaited', ws_canvas_design3d_told($doc->layers[0]->drawing3d)['loop']);

		$canvas = array('doc' => $doc, 'version' => 1);
		$ran = canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, $context);
		pg_assert_same(array(), $ran['left']);
		pg_assert_same(array('piece_drawn_loop'), array_slice($ran['lines'], -1));
		pg_assert_same(array(array('mp4', 'Cover', 9, CANVAS_AI_LOOP3D_USER, false)), $ran['puts']);

		$layers = $canvas['doc']->layers;
		pg_assert_same(array('image', 'video', 'text'), array_column($layers, 'type'), 'under the words');
		pg_assert_same(array($layers[0]->id, true, '/Cover-loop.mp4', 1600, 800, 90), array($layers[1]->loop3d, $layers[1]->locked, $layers[1]->src, (int) $layers[1]->w, (int) $layers[1]->h, $layers[1]->fileId));
		pg_assert_same(array(2, 3000), array($canvas['version'], $canvas['doc']->motion->duration));
		pg_assert_false(isset($layers[0]->drawing3d->loop->want));
		pg_assert_same('on the canvas', ws_canvas_design3d_told($layers[0]->drawing3d)['loop']);
	});
}

// Without a ground: the WebP plays over the drawing, and it and its still lie
// beside the design.
function test_canvas_ai_loop3d_design_clear()
{
	canvas_ai_loop3d_test_request(function ($row, $draw, $context) {
		list($doc, $loops) = canvas_ai_loop3d_test_cover($row, $draw, $context, CANVAS_AI_LOOP3D_CLEAR, 'thing');
		$canvas = array('doc' => $doc, 'version' => 1);
		$ran = canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, $context);
		pg_assert_same(array(array('webp', 'Cover', 9, CANVAS_AI_LOOP3D_USER, true)), $ran['puts']);
		$film = $canvas['doc']->layers[1];
		pg_assert_same(array($canvas['doc']->layers[0]->id, 'video', true, true, '/Cover-loop.webp', 90), array($film->loop3d, $film->type, $film->locked, $film->picture, $film->src, $film->fileId));
		$field = $canvas['doc']->layers[0]->drawing3d;
		$made = $field->loop->made;
		pg_assert_same('on the canvas', ws_canvas_design3d_told($field)['loop']);
		pg_assert_same('made', ws_canvas_design3d_told($field, false)['loop'], 'faded, it is the file alone');
		pg_assert_same(array(true, 90, 'Cover-loop.webp'), array($made->clear, $made->fileId, $made->name));
		pg_assert_same(array(), pg_drawing_3d_loops_waiting($canvas['doc']), 'a save of the canvas lays no second one');
	});
}

// Drawn again meanwhile, the design gone, laid by an open canvas, a save in
// between, one that asks after it now.
function test_canvas_ai_loop3d_meanwhile()
{
	canvas_ai_loop3d_test_request(function ($row, $draw, $context) {
		list($doc, $loops) = canvas_ai_loop3d_test_cover($row, $draw, $context);
		$start = function () use ($doc) {
			return array('doc' => json_decode(json_encode($doc)), 'version' => 1);
		};

		$canvas = $start();
		$canvas['doc']->layers[0]->drawing3d->id = str_repeat('e', 32);
		$ran = canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, $context);
		pg_assert_same(array(array('piece_stopped_loop'), array(), 1), array(array_slice($ran['lines'], -1), $ran['puts'], $canvas['version']), 'never on another drawing');
		pg_assert_same(null, pg_drawing_3d_kept($loops['ids'][0], $context), 'stopped at the address');

		$canvas = null;
		pg_assert_same(array('piece_stopped_loop'), array_slice(canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, $context)['lines'], -1));

		$canvas = $start();
		$loop = $canvas['doc']->layers[0]->drawing3d->loop;
		unset($loop->want);
		$loop->made = (object) array('id' => $loops['ids'][0]);
		$ran = canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, $context);
		pg_assert_same(array(array('piece_drawn_loop'), array(), 1), array(array_slice($ran['lines'], -1), $ran['puts'], $canvas['version']), 'an open canvas laid it');

		$canvas = $start();
		pg_drawing_3d_loop_watched($loops['ids'][0], true, $context);
		$again = ws_canvas_loop3d_order(json_decode(json_encode($doc)), $context);
		pg_assert_same(array(), $again['ids'], 'ordered once');
		pg_drawing_3d_order('loop', pg_drawing_3d_loop_scene($doc->layers[0]->drawing3d), pg_drawing_3d_loop_fields(pg_drawing_3d_loop_scene($doc->layers[0]->drawing3d), 3), 0, $context);
		$ran = canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, $context, 2);
		pg_assert_same(array(1, 1), array(count($ran['left']), $canvas['version']), 'left to the canvas that asks after it');
		touch($context['path'] . '/' . $loops['ids'][0] . '-watched', time() - WS_CANVAS_LOOP3D_WATCHED - 5);

		$stale = true;
		$canvas = $start();
		$ran = canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, array('keep' => function ($user_id, $piece, $now) use (&$canvas, &$stale) {
			if ($stale) {
				$stale = false;
				$canvas['doc']->layers[] = (object) array('id' => 'mine', 'type' => 'text');

				return false;
			}

			$canvas = array('doc' => $now['doc'], 'version' => 3);

			return true;
		}) + $context);
		pg_assert_same(array(array('piece_drawn_loop'), 'mine'), array(array_slice($ran['lines'], -1), end($canvas['doc']->layers)->id), 'a save in between is not lost');
	});
}

// One that cannot be had: before the design is kept, and after.
function test_canvas_ai_loop3d_not_made()
{
	canvas_ai_loop3d_test_request(function ($row, $draw, $context) {
		list($doc, $loops) = canvas_ai_loop3d_test_cover($row, $draw, $context);
		$ordered = json_decode(json_encode($doc));
		$ordered->layers[0]->drawing3d->loop->want = 'new-1';
		$used = ws_canvas_loop3d_order($ordered, drawing_3d_layer_test_context(array('used' => true)));
		pg_assert_same(array(), $used['ids']);
		pg_assert_contains('No loop is made: ' . pg_drawing_3d_used_text('licence'), $used['told']);
		pg_assert_same(array('seconds'), array_keys(get_object_vars($ordered->layers[0]->drawing3d->loop)), 'it waits for nothing');

		$ordered->layers[0]->drawing3d->loop = (object) array('seconds' => 3, 'want' => 'new-2');
		$ordered->layers[0]->mirror = 'h';
		pg_assert_contains('stays a still', ws_canvas_loop3d_order($ordered, $context)['told']);

		$canvas = array('doc' => $doc, 'version' => 1);
		$ran = canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, array('put' => function () {
			return null;
		}) + $context, 30);
		pg_assert_same(array(array(), array('piece_failed_loop'), 2), array($ran['left'], array_slice($ran['lines'], -1), $canvas['version']));
		pg_assert_false(isset($canvas['doc']->layers[0]->drawing3d->loop->want), 'opened again it is not asked for once more');
	});
}

// The assistant's redraw: seconds again keep it moving, without them its
// movements stay and the clip goes; the movements by hand are told.
function test_canvas_ai_loop3d_redraw()
{
	$doc = null;
	canvas_ai_loop3d_test_request(function ($row, $draw, $context) use (&$doc) {
		list($made, $loops) = canvas_ai_loop3d_test_cover($row, $draw, $context);
		$canvas = array('doc' => $made, 'version' => 1);
		canvas_ai_loop3d_test_wait($row, $loops['ids'], $canvas, $context);
		$doc = json_decode(json_encode($canvas['doc']), true);
		$doc['layers'][0]['drawing3d']['loop']['move'] = array('tag' => 'swing');
		$id = $doc['layers'][0]['id'];
		pg_assert_contains('"id":"tag","object":"price-tag","blank":true,"colors":{},"move":"swing"', ws_canvas_design3d_asked($doc)['drawings'][$id]['scene']);

		$redraw = function ($name) use ($row, $context, $id, &$doc) {
			return ws_canvas_edit_apply($doc, array(array('op' => 'redraw', 'layer' => $id, 'drawing' => $name)), null, null, '', null, canvas_ai_design3d_test_known($row, $context));
		};
		$draw(array('message_id' => 5, 'from' => $id, 'change' => '{"items":{"cup":{"turn":10}}}'));
		$still = $redraw('d2');
		pg_assert_same('', $still['error']);
		pg_assert_same(array(array('image', 'text'), array('seconds' => 3, 'move' => array('tag' => 'swing'))), array(array_column($still['doc']['layers'], 'type'), $still['doc']['layers'][0]['drawing3d']['loop']));

		pg_assert_contains('is gone', ws_canvas_loop3d_order(json_decode(json_encode($still['doc'])), $context, $doc)['told']);
		pg_assert_same('', ws_canvas_loop3d_order(json_decode(json_encode($still['doc'])), $context, $still['doc'])['told']);

		$draw(array('message_id' => 5, 'from' => $id, 'change' => '{"items":{"cup":{"turn":12}}}', 'seconds' => 6));
		$moving = $redraw('d3')['doc']['layers'][0]['drawing3d']['loop'];
		pg_assert_same(array(6, array('tag' => 'swing'), 'new-'), array($moving['seconds'], $moving['move'], substr($moving['want'], 0, 4)));
	}, $doc);

	pg_assert_same(array('item' => 'a', 'of' => 1), ws_canvas_design3d_turning(array('scene' => '{"items":[{"id":"a"}]}', 'turn' => array('item' => 'a', 'of' => 1)), array('scene' => '{"items":[{"id":"a","move":"spin"}]}')), 'a movement asks for no new views');
}

// ── The work list ────────────────────────────────────────────────────────────

function test_canvas_ai_loop3d_rows()
{
	$piece = array('id' => 'a1', 'kind' => 'loop', 'way' => 'address', 'state' => 'waiting', 'channel' => 4, 'made' => 100, 'done' => 0, 'count' => 0);
	$rows = ws_talk_piece_rows(array($piece, array('done' => 12, 'count' => 72) + $piece), 4, 100);
	pg_assert_same(array(lang('The loop is waiting for its turn…'), true, false), array($rows[0]['text'], $rows[0]['wait'], $rows[0]['run']));
	pg_assert_contains('12', $rows[1]['text']);
	pg_assert_contains('72', $rows[1]['text']);
	pg_assert_same(array(), ws_talk_pieces_offered(array($piece), 4, 100), 'no tab draws it');
	$labels = array_map('ws_talk_work_label', array('piece_drawn_loop', 'piece_stopped_loop', 'piece_used_loop', 'piece_failed_loop'));
	pg_assert_same(4, count(array_unique($labels)));
	pg_assert_same($labels[3], ws_talk_work_label('piece_ended_loop'));
}

// ── The canvas ───────────────────────────────────────────────────────────────

// The server's video layer is the one the editor makes of the same loop.
function test_canvas_ai_loop3d_layer_twin()
{
	$cases = array(array(), array('anim' => array('in' => array('kind' => 'fade'))), array('w' => 80, 'h' => 80), array('opacity' => 0.5), array('type' => 'frame'), array('shadow' => array('blur' => 2)), array('mirror' => 'h'));
	$r = drawing_3d_loop_test_node('var out = [], cases = ' . json_encode($cases) . ';' . <<<'JS'
var made = { id: ID, seconds: 6, width: 1280, height: 672 }, file = { fileId: 90, name: 'C-loop.mp4', url: '/C-loop.mp4' };
// With a ground; without one before a save, after it, and as made earlier.
[file, { clear: true, film: true }, Object.assign({ clear: true, film: true }, file), Object.assign({ clear: true }, file)].forEach(function (kind) { cases.forEach(function (more) {
	var l = base('l1', more), page = { layers: [l, M.clone(photo), { id: 'l1-loop', type: 'text' }] };
	l.drawing3d.loop = { of: 'd1', seconds: 6, made: Object.assign({}, made, kind) };
	var was = M.clone(page);
	M.drawing3dLoopSync(page, null);
	out.push([was, page]);
}); });
tell(out);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	$plain = function ($value) use (&$plain) {
		if (is_array($value)) {
			ksort($value);

			return array_map($plain, $value);
		}

		return is_numeric($value) && !is_string($value) ? round((float) $value, 6) : $value;
	};
	$laid = array();

	foreach ($r as $n => $case) {
		$page = json_decode(json_encode($case[0]));
		$laid[] = pg_drawing_3d_loop_lay($page, $page->layers[0]);
		pg_assert_same($plain($case[1]), $plain(json_decode(json_encode($page), true)), 'case ' . $n);
	}

	$each = array(true, true, true, false, false, true, false);
	pg_assert_same(array_merge($each, $each, $each, array_fill(0, 7, false)), $laid);
}

// "Undo" once after an assistant's new drawing in the old one's place: the
// old one is back, whichever step came first.
function test_canvas_ai_loop3d_swap_is_one_undo()
{
	$r = drawing_3d_layer_test_node('var had = Editor.inits.length; require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js') . '); Editor.inits.slice(had).forEach(function (fn) { fn.call(e); });' . CANVAS_AI_DRAWING3D_JS . <<<'JS'
var out = {}, shown = function () { return e.doc.layers.map(function (l) { return l.drawing3d ? l.drawing3d.id : l.type; }).join(); };
e.assistDrawn = null; e.assistLine = function () { return { scope: 'canvas', sel: [], scene: '', layers: {} }; };
e.assistScene = function () { return { id: '', layers: {} }; };
e.layerName = function () { return 'x'; };
var gone = { op: 'remove', layer: 'l1' }, name = { op: 'name', layer: 'l2', name: 'Photo' }, last = { op: 'name', layer: 'l2', name: 'Basket' };
out.start = shown();
[[gone, step('n1')], [step('n1'), gone], [name, gone, name, step('n1'), last], [gone], [step('n1')]].forEach(function (ops, i) {
	var job = e.assistRun(ops), after = shown(), past = e.history.past.length, steps = [];
	while (e.history.canUndo()) { e.undo(); steps.push(shown()); }
	out[i] = [job.rows.every(function (r) { return r.ok; }), job.n, past, after, steps];
});
var job = e.assistRun([gone, step('n1'), name]);
out.job = [e.assistUndo(job), shown(), e.history.past.length];
e.assistRun([gone, step('n1')]);
e.change(function (doc) { doc.layers = []; });
e.undo();
out.own = shown();
tell(out);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	$old = $r['start'];
	pg_assert_same('d1,image', $old);
	pg_assert_same(array(true, 1, 1, 'image,n1', array($old)), $r[0], 'taken away, then added');
	pg_assert_same(array(true, 1, 1, 'image,n1', array($old)), $r[1], 'added, then taken away');
	pg_assert_same(array(true, 3, 3, 'image,n1', array('image,n1', $old, $old)), $r[2], 'what stands between goes with them');
	pg_assert_same(array(1, 1), array($r[3][1], $r[4][1]));
	pg_assert_same(array(true, $old, 0), $r['job'], 'the button under the answer');
	pg_assert_same('image,n1', $r['own'], 'the person\'s next change is a step of its own');
}
