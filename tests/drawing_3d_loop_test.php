<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a 3D drawing that moves (includes/fn/drawing_3d_loop.php,
 * includes/fn/picture_loop.php, assets/js/pg_image_editor_drawing3dloop.js):
 * what is ordered, how a loop is told, its file kept past the address's day
 * and laid beside a canvas, the video layer over the drawing and what ends
 * it, undo, a stop, two at once, the canvas opened again, a clip that starts
 * again, the still on a page. The address is the stand-in for sandboxes; the
 * editor runs under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/drawing_3d_layer_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_loop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_clip.php');

function drawing_3d_loop_test_scene($clear)
{
	return '{"size":[800,420],"stage":' . ($clear ? '{"transparent":true}' : '"#cfc4f9"') . ',"items":[{"id":"one","object":"price-tag","colors":{},"move":"float"}]}';
}

function drawing_3d_loop_test_order($clear, array $context, $seconds = 4)
{
	$scene = drawing_3d_loop_test_scene($clear);

	return pg_drawing_3d_order('loop', $scene, pg_drawing_3d_loop_fields(json_decode($scene), $seconds), 0, $context);
}

// The address draws at most 144 pictures; a person asks for 2 to 8 seconds.
function test_drawing_3d_loop_fields()
{
	$ground = json_decode(drawing_3d_loop_test_scene(false));
	$clear = json_decode(drawing_3d_loop_test_scene(true));

	pg_assert_same(array('seconds' => 4, 'fps' => 24, 'side' => 1280), pg_drawing_3d_loop_fields($ground, 4));
	pg_assert_same(array('seconds' => 4, 'fps' => 16, 'side' => 640, 'clear' => true), pg_drawing_3d_loop_fields($clear, 4));
	pg_assert_same(array(2, 8, 2), array(pg_drawing_3d_loop_fields($ground, 1)['seconds'], pg_drawing_3d_loop_fields($ground, 99)['seconds'], pg_drawing_3d_loop_fields(null, 'x')['seconds']));

	for ($seconds = 2; $seconds <= 8; $seconds++) {
		foreach (array($ground, $clear) as $scene) {
			$fields = pg_drawing_3d_loop_fields($scene, $seconds);
			pg_assert_true(($fields['fps'] >= 8) && ($fields['fps'] * $seconds <= 144), 'at ' . $seconds . ' seconds');
		}
	}
}

// Never waited for: running with its count, then done with its size.
function test_drawing_3d_loop_told()
{
	$context = drawing_3d_layer_test_context(array('slow' => 60));
	$read = drawing_3d_loop_test_order(false, $context);
	pg_assert_same('running', $read['result']);
	pg_assert_same(null, pg_drawing_3d_loop_told($read, $context)['step'], 'nothing is drawn yet');

	$read['body']->step = array(12, 96);
	pg_assert_same(array('running', array(12, 96)), array_values(array_intersect_key(pg_drawing_3d_loop_told($read, $context), array('state' => 1, 'step' => 1))));
	$read['body']->step = array(97, 96);
	pg_assert_same(null, pg_drawing_3d_loop_told($read, $context)['step']);

	$context = drawing_3d_layer_test_context(array('slow' => 0));
	$told = pg_drawing_3d_loop_told(drawing_3d_loop_test_order(false, $context), $context);
	pg_assert_same(array('done', array('seconds' => 4.0, 'width' => 1280, 'height' => 672, 'clear' => false)), array($told['state'], $told['loop']));

	$told = pg_drawing_3d_loop_told(drawing_3d_loop_test_order(true, $context), $context);
	pg_assert_same(array('done', true), array($told['state'], $told['loop']['clear']));

	$context = drawing_3d_layer_test_context(array('refuse' => true, 'slow' => 0));
	pg_assert_same('refused', pg_drawing_3d_loop_told(drawing_3d_loop_test_order(false, $context), $context)['state']);

	$context = drawing_3d_layer_test_context(array('used' => true));
	$told = pg_drawing_3d_loop_told(drawing_3d_loop_test_order(false, $context), $context);
	pg_assert_same('used', $told['state']);
	pg_assert_true($told['message'] !== '');
}

// A save long after the address let the loop go still has its file.
function test_drawing_3d_loop_file_is_kept()
{
	$context = drawing_3d_layer_test_context(array('slow' => 0));
	$told = pg_drawing_3d_loop_told(drawing_3d_loop_test_order(true, $context), $context);
	$gone = array('transport' => function () {
		return array('status' => 0, 'errno' => 7);
	}) + $context;

	foreach (array('loop', 'still') as $what) {
		$file = pg_drawing_3d_loop_file($told['id'], $what, $gone);
		pg_assert_same('ok', $file['result'], $what);
		pg_assert_true(pg_drawing_3d_file_fits($file['bytes'], 'image/webp'));
	}

	pg_assert_same('missing', pg_drawing_3d_loop_file(str_repeat('a', 32), 'loop', $gone)['result']);

	// The file it became is remembered for each folder, the answer with it.
	pg_assert_same(0, pg_drawing_3d_loop_placed($told['id'], 5, null, $gone));
	pg_drawing_3d_loop_placed($told['id'], 5, 77, $gone);
	pg_assert_same(array(77, 0), array(pg_drawing_3d_loop_placed($told['id'], 5, null, $gone), pg_drawing_3d_loop_placed($told['id'], 6, null, $gone)));
	pg_assert_same('ok', pg_drawing_3d_loop_file($told['id'], 'loop', $gone)['result']);
}

// A save lays each finished loop once, in every scene; one of an older
// picture of the drawing is left, one no longer to be had is said.
function test_drawing_3d_loop_saved()
{
	$context = drawing_3d_layer_test_context(array('slow' => 0));
	$id = pg_drawing_3d_loop_told(drawing_3d_loop_test_order(true, $context), $context)['id'];
	$layer = function ($name, $of, $made) {
		$layer = drawing_3d_layer_test_layer($name, false);
		$layer['drawing3d']['loop'] = array('of' => $of, 'made' => $made);

		return $layer;
	};
	$film = function ($of, $id) {
		return array('id' => $of . '-loop', 'type' => 'video', 'loop3d' => $of, 'src' => 'loop3d:' . $id, 'fileId' => 0, 'name' => '', 'picture' => true);
	};
	$now = str_repeat('d', 32);
	$put = array();
	$context['put'] = function ($id, $bytes, $type, $stem, $folder, $user, $still) use (&$put) {
		$put[] = array($id, $type, $stem, $folder, strlen($bytes) > 0, strlen($still) > 0);

		return array('id' => 40 + count($put), 'name' => $stem . '-loop.webp', 'url' => '/' . $stem . '-loop.webp');
	};
	$doc = drawing_3d_layer_test_doc(
		array($layer('a', $now, array('id' => $id, 'clear' => true)), $film('a', $id), $layer('old', 'other', array('id' => $id, 'clear' => true)), $layer('ground', $now, array('id' => $id))),
		array(array('id' => 's2', 'layers' => array($layer('b', $now, array('id' => $id, 'clear' => true)), $film('b', $id), $layer('gone', $now, array('id' => str_repeat('b', 32), 'clear' => true)), $film('gone', str_repeat('b', 32)))))
	);
	$request = array('doc_object' => $doc);
	$record = pg_drawing_3d_loops_saved(array(array('status' => 'success', 'name' => 'Cover.png'), 200), $request, 9, array('id' => 1), $context);

	pg_assert_same(array(array($id, 'webp', 'Cover', 9, true, true)), $put, 'one file for both');
	pg_assert_same(array(41, 41), array($doc->layers[0]->drawing3d->loop->made->fileId, $doc->scenes[0]->layers[0]->drawing3d->loop->made->fileId));
	pg_assert_same(false, isset($doc->layers[2]->drawing3d->loop->made->fileId));

	foreach (array($doc->layers[1], $doc->scenes[0]->layers[1]) as $laid) {
		pg_assert_same(array('/Cover-loop.webp', 41, 'Cover-loop.webp'), array($laid->src, $laid->fileId, $laid->name), 'the layer plays from the file');
	}

	pg_assert_same(array('b', 'b-loop', 'gone'), array_column($doc->scenes[0]->layers, 'id'), 'the layer of one no longer to be had goes');
	pg_assert_same(false, isset($doc->scenes[0]->layers[2]->drawing3d->loop->made));
	pg_assert_same(array('Cover-loop.webp', false), array($record[0]['loops']->{$id}['name'], $record[0]['loops']->{str_repeat('b', 32)}));

	$again = pg_drawing_3d_loops_saved(array(array('status' => 'success', 'name' => 'Cover.png'), 200), $request, 9, array('id' => 1), $context);
	pg_assert_same(array(1, false), array(count($put), isset($again[0]['loops'])), 'the next save lays no second one');

	$failed = array(array('status' => 'error'), 200);
	pg_assert_same($failed, pg_drawing_3d_loops_saved($failed, $request, 9, array('id' => 1), $context));
}

// The server's own full size keeps the movements and the loop.
function test_drawing_3d_loop_settle_keeps_it()
{
	$doc = drawing_3d_layer_test_doc(array(drawing_3d_layer_test_layer('l1', true)));
	$doc->layers[0]->drawing3d->loop = json_decode('{"move":{"one":"spin"},"of":"' . str_repeat('d', 32) . '"}');
	pg_drawing_3d_settle($doc, function () {
		return array('id' => 1, 'url' => '/x.png');
	}, 20, drawing_3d_layer_test_context());
	$field = $doc->layers[0]->drawing3d;
	pg_assert_same(array('final', 'spin', $field->id), array($field->kind, $field->loop->move->one, $field->loop->of));
}

// The names, and which still belongs to a loop.
function test_drawing_3d_loop_names()
{
	pg_assert_same(array('Lamp-loop.webp', 'Lamp-loop.webp', 'Lamp-loop.mp4', 'drawing-loop.webp'),
		array(pg_picture_loop_file_name('Lamp'), pg_picture_loop_file_name('Lamp-loop[2]'), pg_picture_loop_file_name('Lamp', 'mp4'), pg_picture_loop_file_name(' ')));
	pg_assert_true(strlen(pg_picture_loop_still(str_replace('.webp', '[12].webp', pg_picture_loop_file_name(str_repeat('x', 200))))) <= 100);
	pg_assert_same(array('Lamp-loop-still.webp', 'Lamp-loop[1]-still.webp', '', '', ''), array_map('pg_picture_loop_still', array('Lamp-loop.webp', 'Lamp-loop[1].webp', 'Lamp-loop-still.webp', 'Lamp-loop.mp4', 'Lamp.webp')));
}

// A page: the still named where there is one, one script, markup and the
// text of a script left as written.
function test_drawing_3d_loop_page()
{
	$known = function ($names) {
		return array('a-loop-still.webp' => array('id' => 1), 'b-loop-still.webp' => false);
	};
	$html = '<body><div class="ratio"><img class="x" src="/a-loop.webp?v=3" alt="A"></div><img src="/b-loop.webp"><img src="https://else.example/a-loop.webp"><script>var a = \'<img src="/a-loop.webp">\';</script></body>';
	$page = pg_picture_loop_page($html, $known);

	pg_assert_same(1, substr_count($page, 'data-pg-still="'));
	pg_assert_contains('<img data-pg-still="/a-loop-still.webp" class="x" src="/a-loop.webp?v=3" alt="A">', $page);
	pg_assert_same(1, substr_count($page, '<script data-pg-loop>'));
	pg_assert_contains('</script>' . "\n" . '</body>', $page);
	pg_assert_same('<p>a-loop</p><img src="/c.webp">', pg_picture_loop_page('<p>a-loop</p><img src="/c.webp">', $known));
	pg_assert_same($page, pg_picture_loop_page($page, function () { return array('a-loop-still.webp' => array('id' => 1)); }), 'done once');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php');
	pg_assert_same(false, strpos($source, 'picture_loop'), 'loaded only for such a page');
	pg_assert_same(false, strpos($source, 'drawing_3d_loop'));
}

// A drawing's loop starts again, shows nothing at rest or over a hidden
// drawing; any other clip is as before. The model gives the same.
function test_drawing_3d_loop_clip()
{
	$clip = array('id' => 'v', 'type' => 'video', 'length' => 4000, 'from' => 0, 'to' => 4000, 'start' => 1000);
	$loop = array('loop3d' => 'd') + $clip;
	$times = array(null, 0, 1000, 2500, 4999, 5000, 9500, 60000);
	$sets = array('loop' => array(array('id' => 'd', 'type' => 'image'), $loop), 'hidden' => array(array('id' => 'd', 'type' => 'image', 'hidden' => true), $loop), 'clip' => array(array('id' => 'd', 'type' => 'image'), $clip));
	$php = array();

	foreach ($sets as $name => $layers) {
		foreach ($times as $time) {
			$at = pg_picture_clip_show_at($layers, 1, $time)['at'];
			$php[$name][] = ($at === null) ? null : (int) $at;
		}
	}

	pg_assert_same(array(null, null, 0, 1500, 3999, 0, 500, 3000), $php['loop']);
	pg_assert_same(array_fill(0, 8, null), $php['hidden']);
	pg_assert_same(array(0, null, 0, 1500, 3999, null, null, null), $php['clip']);

	$r = drawing_3d_loop_test_node('var sets = ' . json_encode($sets) . ', times = ' . json_encode($times) . ', out = {};
Object.keys(sets).forEach(function (k) { out[k] = times.map(function (x) { return M.clipShowAt(sets[k], sets[k][1], x).at; }); });
tell(out);');

	if ($r !== null) {
		drawing_3d_layer_test_ran($r);
		pg_assert_same($php, $r);
	}

	// The server's still is the drawing alone; the film takes the layer.
	$plan = pg_image_draw_plan(array('artboard' => array('width' => 100, 'height' => 50, 'background' => '#ffffff'), 'layers' => array($loop + array('x' => 0, 'y' => 0, 'w' => 10, 'h' => 10))), array('svg' => true, 'shapes' => true));
	pg_assert_same(array('', array()), array($plan['error'], $plan['items']));
	pg_assert_same(array(10, 10), pg_image_draw_film_clip_box($loop + array('x' => 0, 'y' => 0, 'w' => 10, 'h' => 10)));
}

// ── The editor, under Node ───────────────────────────────────────────────────

// drawing_3d_layer_test_node() with a drawing on a ground in l1, a thing
// "bag" that moves; orders, stops and places are what the site was asked.
// say: how the site answers an order or a question (state, step).
function drawing_3d_loop_test_node($script)
{
	return drawing_3d_layer_test_node('Editor.motionDocks = []; require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_drawing3dloop.js') . ');
e.d3loop = null; Editor.inits[Editor.inits.length - 1].call(e);
' . <<<'JS'
var ID = 'abcdef0123456789abcdef0123456789', OTHER = '0123456789abcdef0123456789abcdef';
function ground(clear) { return JSON.stringify({ stage: clear ? { transparent: true } : '#cfc4f9', items: [{ id: 'bag', object: 'bag', empty: {}, move: 'float' }, { id: 'tag', object: 'tag', move: ['spin', 'float'] }] }); }
function base(id, more) { return Object.assign({ id: id, type: 'image', src: '/draft.png', fileId: 7, x: 10, y: 20, w: 80, h: 42, rot: 5, opacity: 1, drawing3d: field('d1', 'final', { scene: ground(false) }) }, more || {}); }
e.doc.layers = [base('l1'), M.clone(photo)];
e.doc.scenes = [];
e.importApi = function () { return true; };
e.showMessage = function (m) { this.log.push(m); };
e.opts = { fileId: 3, fileName: 'Cover.png' };
e.render = e.renderView = function () { Editor.views[0].call(this); Editor.views[1].call(this); Editor.views[2].call(this); };
var orders = [], stops = [], places = [], reads = 0, state = 'done', refuse = null, clear = false;
var fetched = window.fetch;
window.fetch = function (url, o) {
	var body = JSON.parse(o.body);
	if (body.action !== 'drawing3d_loop_place') { return fetched(url, o); }
	places.push([body.id, body.file_id, body.name]);
	return Promise.resolve({ ok: true, json: function () { return Promise.resolve(refuse || { status: 'success', id: 90, name: 'Cover-loop.mp4', url: '/Cover-loop.mp4' }); } });
};
answers = function (body) {
	var id = ID;
	if (body.action === 'drawing3d_loop_stop') { stops.push(body.id); return {}; }
	if (body.action === 'drawing3d_loop') { orders.push([body.scene, body.seconds]); id = (orders.length > 1 && body.scene !== orders[0][0]) ? OTHER : ID; }
	else if (body.action === 'drawing3d_loop_read') { reads++; id = body.id; }
	else { return (body.kind === 'draft') ? done('n1', 'draft') : done('f2', 'final'); }
	if (state === 'running') { return { id: id, state: 'running', wait: 0, step: [3, 96] }; }
	if (state !== 'done') { return { id: id, state: state, wait: 0, message: 'no', details: '' }; }
	return { id: id, state: 'done', wait: 0, message: '', details: '', loop: { seconds: 4, width: 1280, height: 672, clear: clear } };
};
function film() { return e.doc.layers.filter(function (l) { return l.type === 'video'; }).map(function (l) { return [l.loop3d, l.src, l.x, l.y, l.w, l.h, l.rot]; }); }
function loop(l) { return (l || e.doc.layers[0]).drawing3d.loop || null; }
JS
	. "\n" . $script);
}

// The movements shown and chosen: no draft is ordered for one, and the
// recipe of the order holds them, its empty objects too.
function test_drawing_3d_loop_moves()
{
	$r = drawing_3d_loop_test_node(<<<'JS'
var out = {}, f = function () { return e.doc.layers[0].drawing3d; };
out.own = M.drawing3dMoves(f());
e.drawing3dMove('l1', 'bag', 'hop');
e.drawing3dMove('l1', 'tag', '');
out.set = [M.drawing3dMoves(f()).map(function (o) { return o.move; }), M.drawing3dLoopScene(f()), f().change || ''];
e.drawing3dMove('l1', 'bag', 'float');
out.back = loop().move;
e.drawing3dLoopLength('l1', 7);
out.seconds = [M.drawing3dLoopSeconds(f()), M.drawing3dLoopSeconds({}), M.drawing3dLoopSeconds({ loop: { seconds: 40 } })];
e.undo(); e.undo(); e.undo(); e.undo();
out.undone = loop();
out.plain = [{}, { mirror: 'h' }, { opacity: 0.5 }, { type: 'frame' }, { blend: 'multiply' }, { adjust: {} }, { shadow: { blur: 2 } }].map(function (m) { return M.drawing3dLoopPlain(base('x', m)); });
wait(20).then(function () { out.asked = asked.length; tell(out); });
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('float', null), array_column($r['own'], 'move'), 'a list of movements is the assistant\'s');
	pg_assert_same(array(array('hop', ''), '{"stage":"#cfc4f9","items":[{"id":"bag","object":"bag","empty":{},"move":"hop"},{"id":"tag","object":"tag"}]}', ''), $r['set']);
	pg_assert_same(array('tag' => ''), $r['back'], 'the recipe\'s own again is no choice');
	pg_assert_same(array(7, 4, 8), $r['seconds']);
	pg_assert_same(null, $r['undone']);
	pg_assert_same(array(true, false, false, false, false, true, true), $r['plain']);
	pg_assert_same(0, $r['asked']);
}

// Made, laid over the drawing and under the words; it goes along with the
// drawing, an undo takes it back and a redo brings it without a new order.
function test_drawing_3d_loop_layer()
{
	$r = drawing_3d_loop_test_node(<<<'JS'
var out = {}, order = function () { return e.doc.layers.map(function (l) { return l.type + (l.locked ? '!' : ''); }); };
e.drawing3dLoopMake('l1');
wait(30).then(function () {
	out.laid = [order(), film(), e.doc.motion.duration, e.history.past.length, loop().want || '', loop().made.fileId];
	out.asked = [orders.length, orders[0][1], places];
	e.change(function (doc) { Object.assign(doc.layers[0], { x: 30, y: 5, w: 40, h: 21, rot: 0, anim: { 'in': { kind: 'fade' } } }); });
	out.moved = [film(), e.doc.layers[1].anim];
	e.undo(); e.undo();
	out.undone = [film(), loop()];
	e.redo();
	out.redone = [film().length, orders.length];
	e.change(function (doc) { doc.layers = doc.layers.filter(function (l) { return l.type !== 'video'; }); });
	out.taken = [film().length, loop()];
	e.undo();
	e.change(function (doc) { doc.layers.shift(); });
	out.gone = order();
	e.undo();
	e.change(function (doc) { doc.layers[0].opacity = 0.5; });
	out.faded = film().length;
	e.undo();
	e.change(function (doc) { doc.layers.push(Object.assign(M.clone(doc.layers[0]), { id: 'l3', x: 0 })); });
	out.copied = film().map(function (f) { return [f[0], f[2]]; });
	out.end = orders.length;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(array('image', 'video!', 'image'), array(array('l1', '/Cover-loop.mp4', 10, 20, 80, 42, 5)), 4000, 1, '', 90), $r['laid'], 'no undo step of its own');
	pg_assert_same(array(1, 4, array(array('abcdef0123456789abcdef0123456789', 3, 'Cover.png'))), $r['asked']);
	pg_assert_same(array(array(array('l1', '/Cover-loop.mp4', 30, 5, 40, 21, 0)), array('in' => array('kind' => 'fade'))), $r['moved']);
	pg_assert_same(array(array(), null), $r['undone']);
	pg_assert_same(array(1, 1), $r['redone']);
	pg_assert_same(array(0, array()), $r['taken'], 'taken out of the layers list it stays out');
	pg_assert_same(array('image'), $r['gone']);
	pg_assert_same(0, $r['faded']);
	pg_assert_same(array(array('l1', 10), array('l3', 0)), $r['copied']);
	pg_assert_same(1, $r['end']);
}

// The drawing changed while its loop is made: the loop is stopped and never
// lands; the change taken back asks for it again. A full size landing in
// between changes nothing.
function test_drawing_3d_loop_changed()
{
	$r = drawing_3d_loop_test_node(<<<'JS'
var out = {};
e.doc.layers[0].drawing3d = field('d1', 'draft', { scene: ground(false) });
state = 'running';
e.drawing3dLoopMake('l1');
wait(10).then(function () {
	out.going = [loop().want === ID, loop().of, e.d3loop.jobs[ID].step];
	e.drawing3d.ended.d1 = { src: 'data:final', field: field('f1', 'final', { scene: ground(false) }), name: '' };
	e.render();
	out.full = [e.doc.layers[0].drawing3d.id, loop().of, loop().want === ID, stops.length];
	e.change(function (doc) { doc.layers[0].drawing3d.change = '{"light":"warm"}'; });
	out.stopped = stops.slice();
	state = 'done';
	return wait(40);
}).then(function () {
	out.late = [film().length, places.length];
	e.d3hand.asks = {};
	e.undo();
	return wait(40);
}).then(function () {
	out.again = film().length;
	e.change(function (doc) { doc.layers[0].drawing3d.id = 'z9'; });
	out.other = [film().length, !!loop().made, M.drawing3dLoopStands(e.doc.layers[0])];
	state = 'running';
	e.drawing3dLoopMake('l1');
	out.old = film().length;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(true, 'd1', array(3, 96)), $r['going']);
	pg_assert_same(array('f1', 'f1', true, 0), $r['full']);
	pg_assert_same(array('abcdef0123456789abcdef0123456789'), $r['stopped']);
	pg_assert_same(array(0, 0), $r['late']);
	pg_assert_same(1, $r['again']);
	pg_assert_same(array(0, true, false), $r['other']);
	pg_assert_same(0, $r['old'], 'the loop of the older picture is not laid over the new one');
}

// Refused, the day used up, or no room for the file: the sentence stands,
// the still stays. Nobody to be had: it is awaited still.
function test_drawing_3d_loop_refused()
{
	$r = drawing_3d_loop_test_node(<<<'JS'
var out = {}, one = function (s, r) {
	state = s;
	refuse = r || null;
	e.drawing3dLoopMake('l1');

	return wait(40).then(function () {
		var jobs = Object.keys(e.d3loop.jobs), job = e.d3loop.jobs[jobs[jobs.length - 1]];

		out[s + (r ? '+' : '')] = [film().length, loop() ? !!loop().want : false, job.message];
	});
};
one('refused').then(function () { return one('used'); }).then(function () { return one('done', { status: 'error', message: 'too large' }); }).then(function () {
	out.many = orders.length;
	return one('done');
}).then(function () { tell(out); });
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(0, false, 'no'), $r['refused']);
	pg_assert_same(array(0, false, 'no'), $r['used']);
	pg_assert_same(array(0, false, 'too large'), $r['done+']);
	pg_assert_same(3, $r['many'], 'each asked for once');
	pg_assert_same(array(1, false, ''), $r['done']);
}

// Two at once, one of them in a closed scene, each its own.
function test_drawing_3d_loop_two_at_once()
{
	$r = drawing_3d_loop_test_node(<<<'JS'
var other = base('l9', { x: 0 });
other.drawing3d = field('d2', 'final', { scene: ground(false).replace('float', 'hop'), loop: { of: 'd2', want: 'new-x' } });
e.doc.scene = 's1';
e.doc.scenes = [{ id: 's1' }, { id: 's2', layers: [other] }];
state = 'running';
e.drawing3dLoopMake('l1');
var out = {};
wait(10).then(function () {
	out.running = [orders.length, stops.length, loop().want === ID, loop(e.doc.scenes[1].layers[0]).want === OTHER];
	e.drawing3dLoopDrop('l1');
	out.stopped = [stops, loop()];
	state = 'done';
	return wait(60);
}).then(function () {
	out.end = [film().length, e.doc.scenes[1].layers.map(function (l) { return l.type; }), e.doc.scenes[1].motion];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(2, 0, true, true), $r['running']);
	pg_assert_same(array(array('abcdef0123456789abcdef0123456789'), null), $r['stopped']);
	pg_assert_same(array(0, array('image', 'video'), array('duration' => 4000)), $r['end']);
}

// The canvas closed while its loop was made: opened again it asks for it by
// its id; one the site no longer knows is ordered anew. Where the canvas
// has no Files nothing is asked.
function test_drawing_3d_loop_opened_again()
{
	$r = drawing_3d_loop_test_node(<<<'JS'
var out = {}, open = function (want) {
	e.d3loop = null; Editor.inits[Editor.inits.length - 1].call(e);
	e.doc.layers = [base('l1'), M.clone(photo)];
	e.doc.layers[0].drawing3d.loop = { of: 'd1', want: want };
	orders = []; reads = 0;
	e.render();

	return wait(40).then(function () { return [reads, orders.length, film().length, e.dirty]; });
};
open(ID).then(function (r) {
	out.known = r;
	var known = answers;
	answers = function (body) { return (body.action === 'drawing3d_loop_read') ? { id: '', state: 'failed', wait: 0, message: 'x' } : known(body); };
	return open(ID);
}).then(function (r) {
	out.gone = r;
	return open('new-abc');
}).then(function (r) {
	out.early = r;
	e.importApi = function () { return false; };
	return open(ID);
}).then(function (r) {
	out.callback = r;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(1, 0, 1, true), $r['known']);
	pg_assert_same(array(1, 1), array_slice($r['gone'], 1, 2));
	pg_assert_same(array(0, 1, 1), array_slice($r['early'], 0, 3));
	pg_assert_same(array(0, 0, 0), array_slice($r['callback'], 0, 3));
}

// Without a ground: the animated picture in the same layer, read from the
// site until a save's answer names its file; gone when that says the loop is
// no longer to be had. One made before it had a layer stays the file it is.
function test_drawing_3d_loop_without_a_ground()
{
	$r = drawing_3d_loop_test_node(<<<'JS'
var out = {};
e.doc.layers[0].drawing3d = field('d1', 'final', { scene: ground(true) });
e.doc.layers[0].shadow = { dx: 1, dy: 2, blur: 3, color: '#000000' };
clear = true;
e.clipSources = {}; e.clipStills = {}; e.clipFailed = {};
var laid = function () { return e.doc.layers.filter(function (l) { return l.loop3d; })[0]; };
e.drawing3dLoopMake('l1');
wait(30).then(function () {
	var answer = function (v) { var r = { status: 'success', loops: {} }; r.loops[ID] = v; return r; };
	out.made = [e.doc.layers.map(function (l) { return l.type; }), places.length, M.clone(loop().made)];
	out.layer = M.clone(laid());
	out.told = [(M.assistOutline(e.doc, { scope: 'canvas', sel: [] }).drawings || {}).l1.loop];
	out.over = [null, 0, 5000].map(function (x) { var f = M.drawing3dFilmOver(e.doc.layers, e.doc.layers[0], x); return f && f.id; });
	e.undo();
	out.undone = [film().length, loop()];
	e.redo();
	e.change(function (doc) { doc.layers.shift(); });
	out.gone = film().length;
	e.undo();
	e.change(function (doc) { doc.layers[0].opacity = 0.5; });
	out.faded = film().length;
	out.told.push((M.assistOutline(e.doc, { scope: 'canvas', sel: [] }).drawings || {}).l1.loop);
	e.undo();
	out.back = film().length;
	var node = { isConnected: true, style: {} };
	e.d3loop.stills = [{ node: node, layer: e.doc.layers[0] }];
	e.motionNow = function () { return this.time; };
	e.clipStates = {};
	out.seen = [[null, 0], [1000, null], [1000, 0], [null, 0]].map(function (x) {
		e.time = x[0];
		e.clipStates[laid().id] = { shown: x[1] };
		Editor.motionDocks.forEach(function (d) { d.update.call(e); });
		return node.style.visibility;
	});
	e.clipSources['loop3d:' + ID] = 'opened';
	try { e.sent(answer({ id: 12, name: 'Cover-loop.webp', url: '/Cover-loop.webp' })); } catch (err) {}
	out.file = [loop().made.fileId, loop().made.name, laid().src, laid().fileId, laid().name, e.clipSources['/Cover-loop.webp']];
	try { e.sent(answer(false), { name: 'copy' }); } catch (err) {}
	out.copy = !!loop().made;
	try { e.sent(answer(false)); } catch (err) {}
	out.lost = [!!loop().made, !!e.d3loop.told.d1, film().length];
	var old = { layers: [base('l1')] };
	old.layers[0].drawing3d.loop = { of: 'd1', made: { id: ID, clear: true, seconds: 4, width: 1280, height: 672, fileId: 12, name: 'Cover-loop.webp', url: '/Cover-loop.webp' } };
	var was = JSON.stringify(old);
	M.drawing3dLoopSync(old, null);
	out.old = JSON.stringify(old) === was;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(array('image', 'video', 'image'), 0, array('id' => 'abcdef0123456789abcdef0123456789', 'clear' => true, 'film' => true, 'seconds' => 4, 'width' => 1280, 'height' => 672)), $r['made']);
	pg_assert_same(array('l1', true, true, 'loop3d:abcdef0123456789abcdef0123456789', 0, 4000, array('dx' => 1, 'dy' => 2, 'blur' => 3, 'color' => '#000000')),
		array($r['layer']['loop3d'], $r['layer']['locked'], $r['layer']['picture'], $r['layer']['src'], $r['layer']['fileId'], $r['layer']['length'], $r['layer']['shadow']));
	pg_assert_same(array(null, 'l1-loop', 'l1-loop'), $r['over'], 'the still at rest');
	pg_assert_same(array('on the canvas', 'made'), $r['told'], 'the outline says where it is');
	pg_assert_same(array(array(0, null), 0, 0, 1), array($r['undone'], $r['gone'], $r['faded'], $r['back']));
	pg_assert_same(array(12, 'Cover-loop.webp', '/Cover-loop.webp', 12, 'Cover-loop.webp', 'opened'), $r['file']);
	pg_assert_same(true, $r['copy']);
	pg_assert_same(array('', '', 'hidden', ''), $r['seen'], 'the still goes as the playhead moves, once the film has a picture');
	pg_assert_same(array(false, true, 0), $r['lost']);
	pg_assert_true($r['old'], 'a canvas saved earlier keeps its file and gains no layer');
}

// The file is loaded where the editor is; its actions hold no session.
function test_drawing_3d_loop_actions()
{
	foreach (array('loop', 'loop_read', 'loop_stop', 'loop_place', 'loop_file') as $name) {
		pg_assert_contains('session_write_close()', pg_test_function_source('pg_image_editor_action_drawing3d_' . $name));
	}

	$refused = pg_image_editor_action_drawing3d_loop_file(array('id' => '../config'), array('id' => 1));
	pg_assert_same('error', $refused[0]['status'] ?? '', 'only a loop by its id');

	$place = pg_test_function_source('pg_image_editor_action_drawing3d_loop_place');
	pg_assert_true(strpos($place, 'check_edit_access(') < strpos($place, 'pg_drawing_3d_loop_file('), 'the right first');
	pg_assert_contains('pg_image_editor_upload_max_mb()', $place);

	$parts = pg_image_editor_parts();
	pg_assert_same(array_search('drawing3dhand', $parts, true) + 1, array_search('drawing3dloop', $parts, true));
	$bundle = pg_js_bundles()['assets/js/pg_image_editor.min.js'];
	pg_assert_same(array_search('assets/js/pg_image_editor_drawing3dhand.js', $bundle, true) + 1, array_search('assets/js/pg_image_editor_drawing3dloop.js', $bundle, true));
}

// A loop is kept in Files: on a canvas of the Workspace, whose save goes to
// an address of its own, none is ordered.
function test_drawing_3d_loop_needs_files()
{
	$r = drawing_3d_loop_test_node(<<<'JS'
var out = [];
[{ fileId: 3 }, { save: { folderId: 5 } }, { save: { mode: 'url', url: '/save' } }].forEach(function (opts) { e.opts = opts; out.push(e.drawing3dLoopKeeps()); });
e.drawing3dLoopMake('l1');
wait(20).then(function () { tell({ keeps: out, orders: orders.length }); });
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(true, true, false), $r['keeps']);
	pg_assert_same(0, $r['orders']);
}
