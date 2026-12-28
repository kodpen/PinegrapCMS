<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The turning object of a 3D drawing: how it is ordered and asked after
 * against the stand-in address, its files, the views kept beside a canvas,
 * and the editor's part under Node: ordered when the drawing is left and
 * again only for a thing that looks different, nothing at all without the
 * switch, the slider's views and the 3D file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_turning.php');
require_once(__DIR__ . '/drawing_3d_hand_test.php');

function drawing_3d_turning_test_scene(array $item = array())
{
	return json_encode(array('camera' => array('height' => 20), 'stage' => array('transparent' => true), 'items' => array($item + array('id' => 'one', 'object' => 'price-tag'), array('id' => 'two', 'object' => 'sneaker', 'turn' => 9))));
}

// A set of 36 views of 160 pixels, six in a row, as the save carries it.
function drawing_3d_turning_test_set($id, array $more = array())
{
	$context = drawing_3d_layer_test_context(array('slow' => 0));
	$order = pg_drawing_3d_turning_order(drawing_3d_turning_test_scene(), 'one', 160);
	$read = pg_drawing_3d_order('turn', $order['scene'], $order['more'], 0, $context);
	$file = pg_drawing_3d_turning_file($read['id'], 'turn', $context);

	return $more + array('id' => $id, 'data' => 'data:image/webp;base64,' . base64_encode($file['bytes']), 'frames' => 36, 'columns' => 6, 'name' => 'Etiket');
}

function test_drawing_3d_turning_side()
{
	foreach (array(array(array('file_resize_trigger' => 2560), 426), array(array('file_resize_trigger' => 2560, 'upload_max_dimension' => 1920), 320), array(array('file_resize_trigger' => 6000), 512), array(array('file_resize_trigger' => 600), 160), array(array(), 426)) as $case) {
		pg_assert_same($case[1], pg_drawing_3d_turning_side($case[0]));
	}
}

function test_drawing_3d_turning_order()
{
	$order = pg_drawing_3d_turning_order(drawing_3d_turning_test_scene(array('turn' => array(0, 0, 40))), 'one', 426);
	pg_assert_same(array('only' => 'one', 'frames' => 36, 'side' => 426, 'height' => 20), $order['more']);
	pg_assert_same(json_encode(json_decode(drawing_3d_turning_test_scene())), json_encode($order['scene']), 'its own turn asks for nothing new');
	pg_assert_same(4.5, pg_drawing_3d_turning_order('{"items":[{"id":"a"}]}', 'a', 160)['more']['height']);

	foreach (array(array('{', 'one'), array('{"items":3}', 'one'), array(drawing_3d_turning_test_scene(), 'six'), array('{"items":[{"id":""}]}', '')) as $case) {
		pg_assert_same(null, pg_drawing_3d_turning_order($case[0], $case[1], 160));
	}
}

// How far it is, never waited for; done with its grid; its two files.
function test_drawing_3d_turning_told()
{
	$context = drawing_3d_layer_test_context(array('slow' => 4));
	$order = pg_drawing_3d_turning_order(drawing_3d_turning_test_scene(), 'one', 160);
	$told = pg_drawing_3d_turning_told(pg_drawing_3d_order('turn', $order['scene'], $order['more'], 0, $context), $context);
	pg_assert_same('running', $told['state']);
	pg_assert_same(36, $told['step'][1]);
	$steps = array();

	for ($n = 0; ($n < 8) && ($told['state'] === 'running'); $n++) {
		$steps[] = $told['step'][0];
		$told = pg_drawing_3d_turning_told(pg_drawing_3d_read($told['id'], 0, $context), $context);
	}

	pg_assert_true((count($steps) > 1) && ($steps[1] > $steps[0]), implode(' ', $steps));
	pg_assert_same(array('done', array('frames' => 36, 'columns' => 6, 'side' => 160)), array($told['state'], $told['turn']));

	$turn = pg_drawing_3d_turning_file($told['id'], 'turn', $context);
	$size = getimagesizefromstring($turn['bytes']);
	pg_assert_same(array('ok', 'image/webp', 960, 960), array($turn['result'], $turn['type'], $size[0], $size[1]));
	$model = pg_drawing_3d_turning_file($told['id'], 'model', $context);
	pg_assert_same(array('ok', 'model/gltf-binary', 'glTF'), array($model['result'], $model['type'], substr($model['bytes'], 0, 4)));
	pg_assert_same('failed', pg_drawing_3d_turning_file($told['id'], 'loop', $context)['result']);
}

// After a day the address has forgotten the drawing: its files are missing,
// and the same order draws it again under the same id, then gives them.
function test_drawing_3d_turning_gone()
{
	$context = drawing_3d_layer_test_context(array('slow' => 2));
	$order = pg_drawing_3d_turning_order(drawing_3d_turning_test_scene(), 'one', 160);
	$ask = function () use ($order, $context) {
		return pg_drawing_3d_turning_told(pg_drawing_3d_order('turn', $order['scene'], $order['more'], 0, $context), $context);
	};
	$end = function ($told) use ($context) {
		for ($n = 0; ($n < 6) && ($told['state'] === 'running'); $n++) {
			$told = pg_drawing_3d_turning_told(pg_drawing_3d_read($told['id'], 0, $context), $context);
		}

		return $told['state'];
	};
	$told = $ask();
	$id = $told['id'];
	pg_assert_same('done', $end($told));
	pg_drawing_3d_call('POST', '/3d/drawings/' . $id . '/delete', array('named' => true, 'stops' => true), $context);
	pg_assert_same('missing', pg_drawing_3d_turning_file($id, 'model', $context)['result']);
	$told = $ask();
	pg_assert_same(array($id, 'running'), array($told['id'], $told['state']));
	pg_assert_same('done', $end($told));
	pg_assert_same('ok', pg_drawing_3d_turning_file($id, 'model', $context)['result']);
}

// Every refusal has its sentence, the same as a drawing's.
function test_drawing_3d_turning_refused()
{
	$order = pg_drawing_3d_turning_order(drawing_3d_turning_test_scene(), 'one', 160);

	foreach (array('refuse' => array('refused', 'This drawing cannot be made.'), 'used' => array('used', 'are used up'), 'away' => array('away', 'Try again later'), 'off' => array('off', '')) as $option => $want) {
		$context = drawing_3d_layer_test_context(array($option => true, 'slow' => 0));
		$told = pg_drawing_3d_turning_told(pg_drawing_3d_order('turn', $order['scene'], $order['more'], 0, $context), $context);
		pg_assert_same($want[0], $told['state'], $option);
		pg_assert_true(($want[1] === '') || (strpos($told['message'], $want[1]) !== false), $option . ': ' . $told['message']);
	}

	foreach (array('drawing3d_turning', 'drawing3d_turning_read', 'drawing3d_turning_views', 'drawing3d_turning_model') as $action) {
		pg_assert_true(preg_match('/^[a-z][a-z0-9_]{0,30}$/D', $action) === 1);
		pg_assert_true(function_exists('pg_image_editor_action_' . $action));
	}

	$asked = pg_test_function_source('pg_drawing_3d_turning_asked');
	pg_assert_contains("waf_rate_exceeded('drawing_3d|' . (int) \$user['id'], 'drawing_3d', PG_DRAWING_3D_PER_MINUTE, 60)", $asked);
}

// The views become a file once, every drawing that shows them points at it,
// and nothing but a set of square views is taken.
function test_drawing_3d_turning_kept()
{
	$id = str_repeat('a', 32);
	$other = str_repeat('b', 32);
	$set = drawing_3d_turning_test_set($id);
	$doc = json_decode(json_encode(array('layers' => array(
		array('id' => 'l1', 'drawing3d' => array('turn' => array('item' => 'one', 'of' => 'x', 'id' => $id))), array('id' => 'l2'),
	), 'scenes' => array(array('id' => 's1'), array('id' => 's2', 'layers' => array(array('id' => 'l3', 'drawing3d' => array('turn' => array('item' => 'one', 'id' => $id)))))))));
	$stored = array();
	$store = function ($bytes, $name, $frames) use (&$stored) {
		$stored[] = array($bytes, $name, $frames);

		return array('id' => 70 + count($stored), 'url' => '/etiket-turn36.webp');
	};

	pg_assert_same(array($id => array('id' => 71, 'url' => '/etiket-turn36.webp')), pg_drawing_3d_turns_keep($doc, array($set, array('id' => $other) + $set), $store));
	pg_assert_same(array(array(base64_decode(substr($set['data'], 23)), 'Etiket', 36)), $stored, 'the bytes as they came, one no layer shows left out');
	pg_assert_same(array(71, '/etiket-turn36.webp', 71), array($doc->layers[0]->drawing3d->turn->fileId, $doc->layers[0]->drawing3d->turn->src, $doc->scenes[1]->layers[0]->drawing3d->turn->fileId));

	$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

	foreach (array(
		'no list' => 'x', 'no id' => array(array('id' => '../a') + $set), 'text' => array('a'), 'another type' => array(array('data' => 'data:image/png;base64,' . base64_encode($png)) + $set),
		'called a WebP' => array(array('data' => 'data:image/webp;base64,' . base64_encode($png)) + $set), 'no base64' => array(array('data' => 'data:image/webp;base64,%%') + $set),
		'another grid' => array(array('columns' => 5) + $set), 'too many views' => array(array('frames' => 73) + $set), 'too many sets' => array_fill(0, 21, $set),
	) as $why => $turns) {
		pg_assert_same(array(), pg_drawing_3d_turns_keep($doc, $turns, $store), $why);
	}

	pg_assert_same(1, count($stored));
	pg_assert_same(array(), pg_drawing_3d_turns_keep(null, array($set), $store));

	$store = pg_test_function_source('pg_drawing_3d_turn_store');
	pg_assert_contains('pg_turning_object_file_name(', $store);
	pg_assert_contains('pg_upload_name_blocked(', $store);
	pg_assert_true((strpos($store, 'pg_image_upload_cap_apply') === false) && (strpos($store, 'pg_process_image_file') === false), 'never drawn anew');
	$saved = pg_test_function_source('pg_drawing_3d_turns_saved');
	pg_assert_true((strpos($saved, 'check_edit_access(') !== false) && (strpos($saved, 'pg_folder_binned(') !== false));
}

// ── The editor, under Node ───────────────────────────────────────────────────

// drawing_3d_hand_test_node()'s canvas with the answers of a turning object:
// turns lists the orders, st says how the next one ends, turned() the first
// layer's turn.
function drawing_3d_turning_test_node($script)
{
	return drawing_3d_hand_test_node(<<<'JS'
var turns = [], models = [], given = [], st = { end: null, model: null, runs: 1 }, ids = 0, reads = 0, before = answers, post = X.post;
global.FileReader = function () { this.readAsDataURL = function (b) { this.result = 'data:image/webp;base64,' + b.id; this.onload(); }; };
URL.createObjectURL = function (b) { return 'blob:' + b.id; };
answers = function (body) {
	if (body.action === 'drawing3d_turning') { turns.push(body); reads = 0; return st.end || { id: 't' + (++ids), state: 'running', wait: 1, message: '', details: '', step: [1, 36] }; }
	if (body.action === 'drawing3d_turning_read') { return (++reads < st.runs) ? { id: body.id, state: 'running', step: [reads * 12, 36] } : { id: body.id, state: 'done', wait: 0, message: '', turn: { frames: 36, columns: 6, side: 160 } }; }
	return before(body);
};
X.post = function (body) {
	if (body.action === 'drawing3d_turning_views') { return Promise.resolve({ ok: true, headers: { get: function () { return 'image/webp'; } }, blob: function () { return Promise.resolve({ id: body.id }); } }); }
	if (body.action === 'drawing3d_turning_model') {
		models.push(body.id);
		var gone = (st.model !== null) && (body.id !== st.model.id);
		return Promise.resolve({ ok: true, headers: { get: function () { return gone ? 'application/json' : 'model/gltf-binary'; } }, blob: function () { return Promise.resolve({ id: body.id }); }, json: function () { return Promise.resolve({ status: 'success', drawing: st.model }); } });
	}
	return post.apply(this, arguments);
};
e.drawing3dGive = function (blob, name) { given.push([blob.id, name]); };
function field1() { return e.doc.layers[0].drawing3d; }
function turned() { var t = field1().turn; return t ? [t.item, t.id || '', t.frames || 0, t.src || ''] : null; }
function on(item) { e.change(function (doc) { doc.layers[0].drawing3d.turn = { item: item || 'bag' }; }); e.render(); }
function leave() { e.sel = ['l1']; e.render(); e.sel = []; e.render(); }
JS
	. "\n" . $script);
}

// Without the switch: the same document, the same requests, the same save.
function test_drawing_3d_turning_only_when_asked()
{
	$r = drawing_3d_turning_test_node(<<<'JS'
var body = {}, was = JSON.stringify(e.doc);
leave();
e.render();
out = { same: JSON.stringify(e.doc) === was };
touch('#111111');
wait(40).then(function () { leave(); return wait(40); }).then(function () {
	Editor.saveHooks.forEach(function (fn) { fn.call(e, body, 'replace'); });
	out.actions = asked.map(function (b) { return b.action; }).filter(function (a, i, l) { return l.indexOf(a) === i; }).sort();
	out.turns = turns.length;
	out.field = 'turn' in field1();
	out.body = 'turns' in body;
	tell(out);
});
var out;
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('same' => true, 'actions' => array('drawing3d_order', 'drawing3d_picture'), 'turns' => 0, 'field' => false, 'body' => false), $r);
}

// Ordered when the drawing is left, once; turned by hand it stays, a new
// colour asks again, and taking the colour back brings the first set back.
function test_drawing_3d_turning_ordered()
{
	$r = drawing_3d_turning_test_node(<<<'JS'
var out = {}, first;
on();
out.on = [turned(), turns.length, e.history.past.length];
leave();
wait(60).then(function () {
	e.render();
	out.there = [turned(), turns.length, turns[0].item, Object.keys(turns[0]).filter(function (k) { return k !== 'token'; }).sort(), e.history.past.length];
	first = field1().turn.of;
	e.drawing3dHand('l1', { what: 'turn', axis: 2, item: 'bag', value: 90 });
	return wait(40);
}).then(function () { leave(); return wait(60); }).then(function () {
	out.turnedByHand = [turned(), turns.length, field1().turn.of === first, JSON.parse(field1().scene).items[0].turn];
	e.sel = ['l1'];
	e.render();
	touch('#111111');
	out.waits = turned();
	return wait(40);
}).then(function () {
	out.changed = [turned(), turns.length];
	leave();
	return wait(60);
}).then(function () {
	e.render();
	out.anew = [turned(), turns.length];
	e.undo();
	e.render();
	out.back = turned();
	leave();
	return wait(60);
}).then(function () {
	out.end = turns.length;
	e.change(function (doc) { delete doc.layers[0].drawing3d.turn; });
	leave();
	out.off = [turned(), turns.length];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(array('bag', '', 0, ''), 0, 1), $r['on'], 'not while it is chosen');
	pg_assert_same(array(array('bag', 't1', 36, ''), 1, 'bag', array('action', 'item', 'scene'), 1), $r['there'], 'no undo step of its own');
	pg_assert_same(array(array('bag', 't1', 36, ''), 1, true, array(0, 0, 90)), $r['turnedByHand']);
	pg_assert_same(array('bag', 't1', 36, ''), $r['waits'], 'until the change is drawn');
	pg_assert_same(array(array('bag', '', 0, ''), 1), $r['changed'], 'still open: asked for when it is left');
	pg_assert_same(array(array('bag', 't2', 36, ''), 2), $r['anew']);
	pg_assert_same(array('bag', 't1', 36, ''), $r['back']);
	pg_assert_same(2, $r['end']);
	pg_assert_same(array(null, 2), $r['off']);
}

// Not drawn: said, asked once more only by hand; the drawings go on.
function test_drawing_3d_turning_refusal()
{
	$r = drawing_3d_turning_test_node(<<<'JS'
var out = {};
st.end = { id: '', state: 'used', wait: 40000, message: 'used up', details: '' };
on();
leave();
wait(40).then(function () {
	leave();
	var job = e.d3turn.jobs[field1().turn.of];
	out.used = [turns.length, job.state, job.message, !!e.d3things.held];
	var says = function () { return e.drawing3dTurnSaid(e.doc.layers[0], 'used up'); };
	var d = e.doc.layers[0].drawing3d, kind = d.kind;
	out.said = [says()];
	d.kind = 'draft';
	e.drawing3d.jobs[d.id] = { state: 'used', message: 'used up' };
	out.said.push(says());
	e.drawing3d.jobs[d.id].message = 'another';
	out.said.push(says());
	delete e.drawing3d.jobs[d.id];
	d.kind = kind;
	st.end = null;
	e.drawing3dTurning(e.doc.layers[0], true);
	return wait(60);
}).then(function () {
	e.render();
	out.again = [turns.length, turned()];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(1, 'used', 'used up', false), $r['used']);
	pg_assert_same(array(false, true, false), $r['said'], 'one sentence when the full size was refused with the same');
	pg_assert_same(array(2, array('bag', 't1', 36, '')), $r['again']);
}

// A save does not wait: it orders what is lacking, carries what is there,
// once a set, and takes the file; the next save carries nothing.
function test_drawing_3d_turning_save()
{
	$r = drawing_3d_turning_test_node(<<<'JS'
var out = {}, save = function (mode, more) { var b = Object.assign({}, more); Editor.saveHooks.forEach(function (fn) { fn.call(e, b, mode || 'replace'); }); return b.turns || null; };
on();
out.first = save();
wait(60).then(function () {
	e.render();
	e.doc.layers.push(Object.assign(M.clone(e.doc.layers[0]), { id: 'l5' }));
	out.carried = [turns.length, save()];
	out.copy = save('copy', { mode: 'copy', export: {} });
	e.takePictures({}, { t1: { id: 9, url: '/bag-turn36.webp' } });
	out.kept = [turned(), field1().turn.fileId, e.doc.layers[2].drawing3d.turn.src, save()];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(null, $r['first']);
	pg_assert_same(1, $r['carried'][0]);
	pg_assert_same(1, count($r['carried'][1]));
	pg_assert_same(array('t1', 'data:image/webp;base64,t1', 36, 6), array_map(function ($name) use ($r) {
		return $r['carried'][1][0][$name];
	}, array('id', 'data', 'frames', 'columns')));
	pg_assert_same(null, $r['copy']);
	pg_assert_same(array(array('bag', 't1', 36, '/bag-turn36.webp'), 9, '/bag-turn36.webp', null), $r['kept']);
}

// The slider over the views: which one, where, and no draft until it is let
// go.
function test_drawing_3d_turning_slider()
{
	$r = drawing_3d_turning_test_node(<<<'JS'
var out = {}, d = { scene: JSON.stringify(recipe), turn: { item: 'tag' } };
out.view = [{ turn: 90 }, { turn: [0, 0, -10] }, { turn: [10, 0, 90] }, { turn: 90, colors: {} }].map(function (slot) { d.change = JSON.stringify({ items: { tag: slot } }); return M.drawing3dTurnView(d, 36); });
d.change = '{"light":"warm"}';
out.view.push(M.drawing3dTurnView(d, 36));
var pixels = new Uint8Array(4 * 4 * 4);
[5, 6, 9, 10].forEach(function (i) { pixels[i * 4 + 3] = 255; });
out.filled = [M.drawing3dTurnFilled(pixels, 4), M.drawing3dTurnFilled(new Uint8Array(64), 4)];
out.placed = M.drawing3dTurnPlaced({ x: 100, y: 0, w: 200, h: 100, drawing3d: { turn: { item: 'a' }, items: { a: { box: [25, 25, 75, 75] } } } }, out.filled[0]);
on();
leave();
wait(60).then(function () {
	e.render();
	e.d3hand.busy = true;
	e.drawing3dHand('l1', { what: 'turn', axis: 2, item: 'bag', value: 40 }, true);
	return wait(40);
}).then(function () {
	out.held = orders.length;
	e.d3hand.busy = false;
	e.drawing3dHand('l1', { what: 'turn', axis: 2, item: 'bag', value: 50 });
	return wait(40);
}).then(function () {
	out.gone = orders.length;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(array('view' => 9, 'drawn' => 2), array('view' => 35, 'drawn' => 2), null, null, null), $r['view']);
	pg_assert_same(array(array('x' => 0.5, 'y' => 0.5, 'h' => 0.5), null), $r['filled']);
	pg_assert_same(array('x' => 150, 'y' => 0, 'side' => 100), $r['placed'], 'as high as in the drawing, round the same middle');
	pg_assert_same(array(0, 1), array($r['held'], $r['gone']));
}

// The 3D file, and one the address no longer has: drawn again, then given.
function test_drawing_3d_turning_model()
{
	$r = drawing_3d_turning_test_node(<<<'JS'
var out = {};
window.pgImageEditorConfig.strings = { drawing3dTurningAnew: 'drawn again' };
on();
leave();
wait(60).then(function () { e.render(); return e.drawing3dModel(e.doc.layers[0]); }).then(function () {
	out.there = [models.slice(), given.slice(), e.d3turn.model.message];
	st.model = { id: 't7', state: 'running', step: [2, 36] };
	st.runs = 2;
	reads = 0;
	var over = e.drawing3dModel(e.doc.layers[0]);
	return wait(4).then(function () { out.says = e.d3turn.model.message; return over; });
}).then(function () {
	out.anew = [models.slice(1), given.slice(1).map(function (g) { return g[0]; }), e.d3turn.model.message];
	st.model = { id: '', state: 'used', message: 'used up' };
	return e.drawing3dModel(e.doc.layers[0]);
}).then(function () {
	out.refused = [given.length, e.d3turn.model.message];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('t1'), $r['there'][0]);
	pg_assert_same('t1', $r['there'][1][0][0]);
	pg_assert_contains('.glb', $r['there'][1][0][1]);
	pg_assert_same('drawn again', $r['says']);
	pg_assert_same(array(array('t1', 't7'), array('t7'), ''), $r['anew']);
	pg_assert_same(array(2, 'used up'), $r['refused']);
}

// One drawing with both: its loop and its views come beside each other, a
// movement asks for no new views, the views and a draft's full size keep the
// loop, and a new colour ends the loop and lets the views go.
function test_drawing_3d_turning_beside_a_loop()
{
	$r = drawing_3d_turning_test_node('Editor.motionDocks = []; require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_drawing3dloop.js') . ');
Editor.inits[Editor.inits.length - 1].call(e);
' . <<<'JS'
var out = {}, films = [], known = answers, ID = 'abcdef0123456789abcdef0123456789', of;
e.opts = { fileId: 3 };
e.importApi = function () { return true; };
e.showMessage = function () {};
e.render = e.renderView = function () { for (var i = 0; i < 3; i++) { Editor.views[i].call(this); } };
answers = function (body) {
	if (body.action !== 'drawing3d_loop') { return known(body); }
	films.push(JSON.parse(body.scene).items[0].move);
	return { id: ID, state: 'done', wait: 0, message: '', details: '', loop: { seconds: 4, width: 640, height: 336, clear: true } };
};
function both() { var d = field1(), l = d.loop || {}; return [turned(), l.made ? l.made.id : '', l.of === d.id, (l.move || {}).bag || '']; }
on();
leave();
wait(80).then(function () {
	e.sel = ['l1'];
	e.render();
	of = field1().turn.of;
	e.drawing3dMove('l1', 'bag', 'spin');
	e.drawing3dLoopMake('l1');
	e.render();
	return wait(80);
}).then(function () {
	e.render();
	leave();
	return wait(80);
}).then(function () {
	out.both = [both(), films, turns.length, field1().turn.of === of];
	out.moving = M.drawing3dTurnOf('{"items":[{"id":"bag","object":"bag","move":"spin"}]}', 'bag') === M.drawing3dTurnOf('{"items":[{"id":"bag","object":"bag"}]}', 'bag');
	e.sel = ['l1'];
	e.render();
	touch('#111111');
	return wait(80);
}).then(function () {
	out.changed = [both(), films.length, turns.length];
	leave();
	return wait(80);
}).then(function () {
	e.render();
	out.anew = [both(), films.length, turns.length];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	$loop = 'abcdef0123456789abcdef0123456789';
	pg_assert_same(array(array(array('bag', 't1', 36, ''), $loop, true, 'spin'), array('spin'), 1, true), $r['both']);
	pg_assert_true($r['moving'], 'a movement is not a look');
	pg_assert_same(array(array(array('bag', '', 0, ''), $loop, false, 'spin'), 1, 1), $r['changed'], 'of the older drawing by now');
	pg_assert_same(array(array(array('bag', 't2', 36, ''), $loop, false, 'spin'), 1, 2), $r['anew'], 'the views come by themselves, a loop when asked for');
}

// The server's own full size keeps both.
function test_drawing_3d_turning_settle_beside_a_loop()
{
	$doc = drawing_3d_layer_test_doc(array(drawing_3d_layer_test_layer('l1', true)));
	$doc->layers[0]->drawing3d->turn = (object) array('item' => 'one', 'of' => 'x');
	$doc->layers[0]->drawing3d->loop = (object) array('move' => (object) array('one' => 'spin'));
	pg_drawing_3d_settle($doc, function () {
		return array('id' => 1, 'url' => '/x.png');
	}, 20, drawing_3d_layer_test_context());
	$field = $doc->layers[0]->drawing3d;
	pg_assert_same(array('final', 'one', 'spin'), array($field->kind, $field->turn->item, $field->loop->move->one));
}
