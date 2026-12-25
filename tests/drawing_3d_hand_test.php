<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a 3D drawing changed by hand (includes/fn/drawing_3d_hand.php,
 * assets/js/pg_image_editor_drawing3dhand.js): what the catalogue says of a
 * thing, a draft stopped, what the controls show and write of a recipe, the
 * draft ordered after the last touch, undo, redo and Reset over several
 * touches, a refusal, the day used up, a copy and another page, a save. The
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

require_once(__DIR__ . '/drawing_3d_layer_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_hand.php');

// The six largest places in order, the name in the panel's language.
function test_drawing_3d_hand_about()
{
	$catalogue = drawing_3d_test_answers()->catalogue;
	$about = pg_drawing_3d_about($catalogue, array('phone', 'shopping-bag', 'gone', array('x'), ''), 'tr');

	pg_assert_same(array('phone', 'shopping-bag'), array_keys($about));
	pg_assert_same(array('Telefon, ekranında bir sayfa', true, 6), array($about['phone']['label'], $about['phone']['bars'], count($about['phone']['places'])));
	pg_assert_same(array('label' => 'Alışveriş çantası', 'bars' => false, 'places' => array(
		array('place' => 'main', 'color' => '#7740ff'), array('place' => 'second', 'color' => '#4f1fc0'), array('place' => 'third', 'color' => '#ffffff'),
	)), $about['shopping-bag']);

	$own = json_decode('{"things":{"cup":{"names":{"de":"Tasse"},"places":{"a":{"color":"#111111","share":5},"b":{"color":"#22AAFF","share":70},"c":{"color":"red","share":90},"d":{"color":"#333333","share":5}}},"rope":{"en":"Rope"}}}');
	$about = pg_drawing_3d_about($own, array('cup', 'rope'), 'en');
	pg_assert_same(array('b', 'a', 'd'), array_column($about['cup']['places'], 'place'), 'the largest first, one without a colour left out');
	pg_assert_same(array('Tasse', '#22aaff'), array($about['cup']['label'], $about['cup']['places'][0]['color']));
	pg_assert_same(array(), $about['rope']['places']);
	pg_assert_same(array(), pg_drawing_3d_about(null, array('cup'), 'en'));
	pg_assert_same(array(), pg_drawing_3d_about($own, 'cup', 'en'));
}

// A running draft is stopped and is not drawn anew by a late question; one
// that has ended stays for whoever fetches its picture.
function test_drawing_3d_hand_stop()
{
	$context = drawing_3d_layer_test_context(array('slow' => 60));
	$scene = drawing_3d_layer_test_scene('shopping-bag');
	$change = '{"items":{"one":{"colors":{"main":"#c8102e"}}}}';

	pg_assert_same(false, pg_drawing_3d_hand_stop($scene, $change, $context), 'nothing was ordered');

	$read = pg_drawing_3d_order('draft', $scene, array('change' => $change), 0, $context);
	pg_assert_same('running', $read['result']);
	pg_assert_same(false, pg_drawing_3d_hand_stop($scene, '{"light":"warm"}', $context), 'another change is another drawing');
	pg_assert_same(true, pg_drawing_3d_hand_stop($scene, $change, $context));
	pg_assert_same('missing', pg_drawing_3d_read($read['id'], 0, $context)['result']);
	pg_assert_same(false, pg_drawing_3d_hand_stop('no recipe', null, $context));

	$context = drawing_3d_layer_test_context(array('slow' => 0));
	$read = pg_drawing_3d_order('draft', $scene, array('change' => $change), 0, $context);
	pg_assert_same('done', $read['result']);
	pg_assert_same(false, pg_drawing_3d_hand_stop($scene, $change, $context));
	pg_assert_same('done', pg_drawing_3d_read($read['id'], 0, $context)['result']);
}

// Both actions count a person's calls and hold no session; the file is
// loaded where the editor is, not by every request.
function test_drawing_3d_hand_actions()
{
	foreach (array('about', 'stop') as $name) {
		$source = pg_test_function_source('pg_image_editor_action_drawing3d_' . $name);
		pg_assert_contains('waf_rate_exceeded(', $source);
		pg_assert_contains('session_write_close()', $source);
	}

	$parts = pg_image_editor_parts();
	pg_assert_same(array_search('drawing3d', $parts, true) + 1, array_search('drawing3dhand', $parts, true), 'its labels go with it');

	$bundle = pg_js_bundles()['assets/js/pg_image_editor.min.js'];
	pg_assert_same(array_search('assets/js/pg_image_editor_drawing3d.js', $bundle, true) + 1, array_search('assets/js/pg_image_editor_drawing3dhand.js', $bundle, true), 'bundled after the drawings');

	$load = "require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_hand.php');";
	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');
	pg_assert_contains('    ' . $load, pg_test_function_source('pg_image_editor_strings'));
	pg_assert_contains('    ' . $load, pg_test_function_source('pg_image_editor_api'));
	pg_assert_same(false, strpos($file, "\n" . $load));
}

// A full size still to come keeps what was changed and is not drawn yet.
function test_drawing_3d_hand_settle_keeps_change()
{
	$doc = drawing_3d_layer_test_doc(array(drawing_3d_layer_test_layer('l1', true)));
	$doc->layers[0]->drawing3d->change = '{"light":"warm"}';
	pg_assert_same(1, pg_drawing_3d_settle($doc, function () {
		return array('id' => 1, 'url' => '/x.png');
	}, 20, drawing_3d_layer_test_context()));
	pg_assert_same(array('/x.png', '{"light":"warm"}'), array($doc->layers[0]->src, $doc->layers[0]->drawing3d->change));
}

// ── The editor, under Node ───────────────────────────────────────────────────

// drawing_3d_layer_test_node() with a bag and a tag drawn in l1. orders lists
// each draft's change; a draft answers with the recipe the change gives,
// its id "n1", "n2"…; touch(value) sets the bag's colour.
function drawing_3d_hand_test_node($script)
{
	return drawing_3d_layer_test_node(<<<'JS'
var recipe = { stage: { transparent: true }, items: [{ id: 'bag', object: 'bag', at: [0, 0], colors: {}, empty: {} }, { id: 'tag', object: 'tag', at: [1, 0], turn: 20 }] };
var write = function (y) { return { bag: { box: [10, 10, 60, 90], write: [{ middle: [30, y], width: 40, height: 20, angle: 0, ground: '#ffffff', ink: '#111111' }] }, tag: { box: [20, 20, 40, 50] } }; };
e.doc.layers[0] = Object.assign(drawing('l1'), { rot: 0, drawing3d: field('d1', 'draft', { scene: JSON.stringify(recipe), items: write(50), size: [160, 84] }) });
e.doc.scenes = [];
e.cropping = function () { return !!this.isCropping; };
e.render = e.renderView = function () { Editor.views[0].call(this); Editor.views[1].call(this); };
var orders = [], stops = [], n = 0, state = null, slow = 0;
answers = function (body) {
	if (body.action === 'drawing3d_stop') { stops.push(body.change); return {}; }
	if (body.action !== 'drawing3d_order') { return {}; }
	if (body.kind === 'final') { return Object.assign(done('f' + (++n), 'final'), { field: field('f' + n, 'final', { scene: body.scene, items: write(50), size: [160, 84] }) }); }
	orders.push(body.change);
	if (state) { return state; }
	var id = 'n' + (++n), a = done(id, 'draft');
	a.field = field(id, 'draft', { scene: JSON.stringify(M.drawing3dWanted({ scene: body.scene, change: body.change })), items: write(70), size: [160, 84] });
	return slow ? wait(slow).then(function () { return a; }) : a;
};
function bag(l) { var r = M.drawing3dWanted((l || e.doc.layers[0]).drawing3d); return (r.items[0].colors || {}).main || ''; }
function at(l) { l = l || e.doc.layers[0]; return [l.drawing3d.id, l.src.replace('data:image/png;base64,', ''), bag(l), l.drawing3d.change ? 1 : 0]; }
function touch(value, live) { e.drawing3dHand('l1', { what: 'color', item: 'bag', place: 'main', value: value, own: '#7740ff' }, live); }
e.sel = ['l1'];
e.render();
JS
	. "\n" . $script);
}

// What the controls show of a recipe, and what is the assistant's.
function test_drawing_3d_hand_shown()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var about = { bag: { label: 'Bag', bars: true, places: [{ place: 'main', color: '#7740ff' }, { place: 'second', color: '#ffffff' }] } };
var show = function (scene, item, change) { return M.drawing3dShown({ scene: JSON.stringify(scene), change: change }, item || '', about); };
tell({
	plain: show({ stage: { transparent: true }, items: [{ id: 'a', object: 'bag' }] }),
	set: show({ stage: '#AABBCC', light: 'warm', camera: { space: 'left', height: 30 }, items: [{ id: 'a', object: 'bag' }, { id: 'b', object: 'bag', turn: [10, -5, 270], blank: true, colors: { second: '#C8102E', main: 'orange' } }] }, 'b'),
	odd: show({ stage: ['#fff', '#000'], light: { power: 3 }, camera: 'above', items: [{ id: 'n', shapes: [], turn: [120, 60, 'x'] }] }),
	gone: show({ items: [{ object: 'bag' }] }),
	whole: show({ items: [{ id: 'a', object: 'bag', color: '#123456' }] }).colors,
	changed: show({ items: [{ id: 'a', object: 'bag' }, { id: 'b', object: 'bag' }] }, 'b', '{"light":"night","items":{"a":null,"b":{"turn":[0,0,20]}}}'),
	broken: show('x', '', '{')
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('things' => array(array('id' => 'a', 'object' => 'bag')), 'item' => 'a', 'colors' => array(array('place' => 'main', 'color' => '#7740ff'), array('place' => 'second', 'color' => '#ffffff')),
		'turn' => array(0, 0, 0), 'bars' => true, 'blank' => false, 'ground' => 'transparent', 'light' => 'day', 'above' => 4.5), $r['plain']);
	pg_assert_same(array(array(array('place' => 'main', 'color' => null), array('place' => 'second', 'color' => '#c8102e')), array(10, -5, -90), true, '#aabbcc', 'warm', 30),
		array($r['set']['colors'], $r['set']['turn'], $r['set']['blank'], $r['set']['ground'], $r['set']['light'], $r['set']['above']));
	pg_assert_same(array(null, array(null, null, null), false, null, null, null), array($r['odd']['colors'], $r['odd']['turn'], $r['odd']['bars'], $r['odd']['ground'], $r['odd']['light'], $r['odd']['above']));
	pg_assert_same(array('', array()), array($r['gone']['item'], $r['gone']['things']), 'a thing without an id cannot be named in a change');
	pg_assert_same(array(array('place' => 'main', 'color' => null), array('place' => 'second', 'color' => null)), $r['whole']);
	pg_assert_same(array('b', 1, 20, 'night'), array($r['changed']['item'], count($r['changed']['things']), $r['changed']['turn'][2], $r['changed']['light']));
	pg_assert_same('', $r['broken']['item']);
}

// The change is small, holds what a later replacement must not lose, and
// goes once a value is back at what is drawn.
function test_drawing_3d_hand_touch()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var f = { scene: JSON.stringify({ stage: '#aabbcc', camera: { space: 'left', height: 30 }, items: [{ id: 'a', object: 'bag', turn: -14, colors: { second: '#19b89f' }, blank: false }] }) };
var go = function (touches) { return touches.reduce(function (g, x) { return Object.assign({}, g, { change: M.drawing3dTouch(g, Object.assign({ item: 'a' }, x)) }); }, f).change; };
var red = { what: 'color', place: 'main', value: '#c8102e', own: '#7740ff' };
tell({
	color: go([red]),
	back: go([red, { what: 'color', place: 'main', value: '#7740ff', own: '#7740ff' }]),
	turn: go([{ what: 'turn', axis: 0, value: 8 }]),
	turnBack: go([{ what: 'turn', axis: 2, value: 8 }, { what: 'turn', axis: 2, value: -14 }]),
	blank: [go([{ what: 'blank', value: true }]), go([{ what: 'blank', value: true }, { what: 'blank', value: false }])],
	scene: go([{ what: 'light', value: 'warm' }, { what: 'above', value: 78 }, { what: 'ground', value: 'transparent' }]),
	sceneBack: go([{ what: 'light', value: 'warm' }, { what: 'light', value: 'day' }, { what: 'above', value: 78 }, { what: 'above', value: 30 }, { what: 'ground', value: '#000000' }, { what: 'ground', value: '#aabbcc' }]),
	gone: go([{ what: 'turn', axis: 0, value: 8, item: 'zz' }]),
	joined: M.drawing3dJoined('{"light":"warm","items":{"a":{"turn":[0,0,1]},"b":null}}', '{"items":{"a":{"blank":true},"c":{"turn":2}}}'),
	alone: [M.drawing3dJoined('', '{"light":"cool"}'), M.drawing3dJoined('{"light":"cool"}')]
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same('{"items":{"a":{"colors":{"second":"#19b89f","main":"#c8102e"}}}}', $r['color'], 'the colours it had go along');
	pg_assert_same(array('', '', ''), array($r['back'], $r['turnBack'], $r['sceneBack']));
	pg_assert_same('{"items":{"a":{"turn":[8,0,-14]}}}', $r['turn']);
	pg_assert_same(array('{"items":{"a":{"blank":true}}}', ''), $r['blank']);
	pg_assert_same('{"light":"warm","camera":{"space":"left","height":78},"stage":{"transparent":true}}', $r['scene']);
	pg_assert_same('', $r['gone']);
	pg_assert_same('{"light":"warm","items":{"a":{"turn":[0,0,1],"blank":true},"b":null,"c":{"turn":2}}}', $r['joined']);
	pg_assert_same(array('{"light":"cool"}', '{"light":"cool"}'), $r['alone']);
}

// The thing under a click, on a turned, a mirrored and a small box.
function test_drawing_3d_hand_thing_at()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var l = { type: 'image', src: 'x', x: 0, y: 0, w: 100, h: 100, rot: 0, drawing3d: { items: { big: { box: [10, 10, 80, 90] }, small: { box: [20, 20, 40, 40] }, none: {} } } };
var turned = Object.assign({}, l, { rot: 90 }), mirrored = Object.assign({}, l, { mirror: true });
tell([M.drawing3dThingAt(l, 30, 30), M.drawing3dThingAt(l, 60, 60), M.drawing3dThingAt(l, 95, 95), M.drawing3dThingAt(turned, 70, 30), M.drawing3dThingAt(turned, 30, 30), M.drawing3dThingAt(mirrored, 70, 30)]);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('small', 'big', '', 'small', 'big', 'small'), $r);
}

// One draft after the last touch; each touch is an undo step; an undo to a
// touch never drawn draws it, one drawn before is shown at once.
function test_drawing_3d_hand_undo()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var out = {};
touch('#111111');
touch('#222222', true);
touch('#333333', true);
touch('#333333');
out.waiting = [orders.length, e.history.past.length, at()];
wait(30).then(function () {
	out.drawn = [orders.slice(), at(), e.history.past.length, e.doc.layers[0].fileId === undefined];
	e.undo();
	out.first = [at(), orders.length];
	return wait(30);
}).then(function () {
	out.asked = [at(), orders.length];
	e.undo();
	out.start = at();
	e.redo();
	out.again = [at(), orders.length];
	e.redo();
	out.last = [at(), orders.length];
	touch('#7740ff');
	out.own = JSON.parse(e.doc.layers[0].drawing3d.change);
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(0, 2, array('d1', '/draft.png', '#333333', 1)), $r['waiting'], 'the pixels are still the old ones');
	pg_assert_same(array(array('{"items":{"bag":{"colors":{"main":"#333333"}}}}'), array('n1', 'n1', '#333333', 0), 2, true), $r['drawn'], 'one draft, no undo step of its own');
	pg_assert_same(array(array('d1', '/draft.png', '#111111', 1), 1), $r['first']);
	pg_assert_same(array(array('n2', 'n2', '#111111', 0), 2), $r['asked']);
	pg_assert_same(array('d1', '/draft.png', '', 0), $r['start']);
	pg_assert_same(array(array('n2', 'n2', '#111111', 0), 2), $r['again']);
	pg_assert_same(array(array('n1', 'n1', '#333333', 0), 2), $r['last']);
	pg_assert_same(array('items' => array('bag' => array('colors' => array('main' => '#7740ff')))), $r['own']);
}

// Moved again while a draft is made: the older is stopped and never lands;
// taken back by an undo, nothing lands.
function test_drawing_3d_hand_newer()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var out = {};
slow = 40;
touch('#111111');
wait(15).then(function () {
	out.going = [orders.length, e.drawing3dJob(e.doc.layers[0]).state];
	touch('#222222');
	out.stopped = stops.slice();
	return wait(40);
}).then(function () {
	out.older = at();
	return wait(60);
}).then(function () {
	out.newer = [at(), orders.length];
	touch('#333333');
	return wait(15);
}).then(function () {
	e.undo();
	return wait(80);
}).then(function () {
	out.undone = [at(), stops.length];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(1, 'running'), $r['going']);
	pg_assert_same(array('{"items":{"bag":{"colors":{"main":"#111111"}}}}'), $r['stopped']);
	pg_assert_same(array('d1', '/draft.png', '#222222', 1), $r['older'], 'the older answer lands nowhere');
	pg_assert_same(array(array('n2', 'n2', '#222222', 0), 2), $r['newer']);
	pg_assert_same(array(array('n2', 'n2', '#222222', 0), 2), $r['undone']);
}

// Refused: the controls are back at what is drawn, the reason is told and
// no empty undo step stays. The day used up: the change waits and is drawn
// after it. Failed: "Draw again".
function test_drawing_3d_hand_not_drawn()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var out = {}, l = function () { return e.doc.layers[0]; };
state = { id: 'x', state: 'refused', wait: 0, message: 'cannot', details: 'why' };
touch('#111111');
wait(30).then(function () {
	out.refused = [at(), e.drawing3dJob(l()).message, e.drawing3dJob(l()).details, e.history.past.length, e.undoBtn.disabled];
	state = { id: '', state: 'used', wait: 20, message: 'used', details: '' };
	touch('#222222');
	out.told = e.drawing3dJob(l());
	return wait(30);
}).then(function () {
	out.used = [at(), e.drawing3dJob(l()).state, e.drawing3dJob(l()).message, orders.length, e.drawing3dHold() === null];
	state = null;
	return wait(150);
}).then(function () {
	out.later = [at(), e.d3things.held, orders.length];
	state = { id: '', state: 'away', wait: 0, message: 'later' };
	touch('#333333');
	return wait(30);
}).then(function () {
	out.failed = [at(), e.drawing3dJob(l()).state];
	state = null;
	e.drawing3dAgain(l());
	return wait(20);
}).then(function () {
	out.again = at();
	state = { id: '', state: 'off', wait: 0, message: 'gone' };
	touch('#444444');
	return wait(30);
}).then(function () {
	out.off = [e.drawing3dOffered(), at()];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(array('d1', '/draft.png', '', 0), 'cannot', 'why', 0, true), $r['refused']);
	pg_assert_same(null, $r['told'], 'a new touch takes the sentence away');
	pg_assert_same(array(array('d1', '/draft.png', '#222222', 1), 'held', 'used', 2), array_slice($r['used'], 0, 4), 'nothing is lost');
	pg_assert_same(array(array('n1', 'n1', '#222222', 0), null, 3), $r['later'], 'drawn once it may be');
	pg_assert_same(array(array('n1', 'n1', '#333333', 1), 'away'), $r['failed']);
	pg_assert_same(array('n2', 'n2', '#333333', 0), $r['again']);
	pg_assert_same(array(false, array('n2', 'n2', '#444444', 1)), $r['off'], 'a picture like any other, what was wanted kept');
}

// Reset: as when the panel opened, also after a save; opened again, from
// then.
function test_drawing_3d_hand_reset()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var out = {};
touch('#111111');
e.drawing3dReset();
out.untouched = [at(), e.doc.layers[0].fileId];
touch('#111111');
wait(30).then(function () {
	M.picturesTaken(e.doc, { l1: { id: 9, url: '/kept.png' } });
	e.render();
	touch('#222222');
	return wait(30);
}).then(function () {
	out.before = at();
	e.drawing3dReset();
	out.reset = [at(), e.doc.layers[0].fileId, orders.length];
	e.undo();
	out.undone = at();
	e.sel = [];
	e.render();
	e.sel = ['l1'];
	e.render();
	touch('#333333');
	return wait(30);
}).then(function () {
	e.drawing3dReset();
	out.opened = [at()[2], e.doc.layers[0].drawing3d.kind];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(array('d1', '/draft.png', '', 0), 7), $r['untouched']);
	pg_assert_same(array('n2', 'n2', '#222222', 0), $r['before']);
	pg_assert_same(array(array('d1', '/draft.png', '', 0), 7, 2), $r['reset'], 'its own file, nothing drawn');
	pg_assert_same(array('n2', 'n2', '#222222', 0), $r['undone']);
	pg_assert_same('#222222', $r['opened'][0]);
}

// A full size of the older recipe that arrives while a touch waits keeps
// the touch; the full size of a changed drawing comes once it is left.
function test_drawing_3d_hand_full_size()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var out = {}, id = '';
e.doc.layers[0].drawing3d.want = 'f0';
e.drawing3d.ended.d1 = { src: 'data:image/png;base64,F', field: field('F', 'final', { scene: e.doc.layers[0].drawing3d.scene, items: write(50) }), name: '' };
e.doc.layers[0].drawing3d.change = '{"light":"warm"}';
e.render();
out.kept = [e.doc.layers[0].drawing3d.kind, e.doc.layers[0].drawing3d.change];
wait(30).then(function () {
	out.draft = [e.doc.layers[0].drawing3d.kind, orders.length];
	touch('#111111');
	e.sel = [];
	e.render();
	out.left = asked.filter(function (b) { return b.kind === 'final'; }).length;
	return wait(60);
}).then(function () {
	out.full = [e.doc.layers[0].drawing3d.kind, bag(), JSON.parse(asked.filter(function (b) { return b.kind === 'final'; })[0].scene).light];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('final', '{"light":"warm"}'), $r['kept']);
	pg_assert_same(array('draft', 1), $r['draft']);
	pg_assert_same(0, $r['left'], 'the old recipe is not drawn in full');
	pg_assert_same(array('final', '#111111', 'warm'), $r['full']);
}

// Words go along with the draft in the touch's own undo step; those whose
// place is gone stay as they stand and are tied again by an undo.
function test_drawing_3d_hand_words()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var out = {}, inner = answers, w = function () { var l = e.doc.layers[2]; return [l.y, !!l.on]; };
Editor.prototype.textLayout = e.textLayout = function (l) { return { w: 10, h: 5 }; };
e.doc.layers.push({ id: 'p1', type: 'image', src: '/logo.png', x: 18, y: 36.8, w: 32, h: 8.4, rot: 0, att: 'l1', on: { layer: 'l1', item: 'bag', n: 0, fit: true } });
out.first = w();
touch('#111111');
wait(30).then(function () {
	out.moved = [w(), e.history.past.length];
	e.undo();
	out.back = w();
	e.redo();
	out.redone = w();
	answers = function (body) {
		return Promise.resolve(inner(body)).then(function (a) {
			if (a.field) { a.field.items = { bag: { box: [10, 10, 60, 90] } }; }
			return a;
		});
	};
	e.drawing3dHand('l1', { what: 'blank', item: 'bag', value: true });
	return wait(30);
}).then(function () {
	out.gone = w();
	e.undo();
	out.tied = w();
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	$near = function ($a, $b) {
		pg_assert_true(abs($a - $b) < 0.02, $a . ' is not ' . $b);
	};
	$near($r['moved'][0][0] - $r['first'][0], 8.4);
	pg_assert_same(1, $r['moved'][1]);
	$near($r['back'][0], $r['first'][0]);
	$near($r['redone'][0], $r['moved'][0][0]);
	pg_assert_same(array($r['moved'][0][0], false), $r['gone']);
	pg_assert_same(true, $r['tied'][1]);
}

// A copy with the same change shares its draft and is then its own; one on
// a closed page takes its draft too; nothing lands during a crop.
function test_drawing_3d_hand_copies()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var out = {};
e.doc.scene = 's1';
touch('#111111');
var copy = Object.assign(M.clone(e.doc.layers[0]), { id: 'l3' });
e.doc.layers.push(copy);
e.doc.scenes = [{ id: 's1' }, { id: 's2', layers: [Object.assign(M.clone(e.doc.layers[0]), { id: 'l1' })] }];
wait(30).then(function () {
	out.shared = [orders.length, at(), at(e.doc.layers[2]), at(e.doc.scenes[1].layers[0])];
	e.isCropping = true;
	touch('#222222');
	return wait(30);
}).then(function () {
	out.crop = at();
	e.isCropping = false;
	e.render();
	out.after = [at(), at(e.doc.layers[2])[2], at(e.doc.scenes[1].layers[0])[2]];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	$one = array('n1', 'n1', '#111111', 0);
	pg_assert_same(array(1, $one, $one, $one), $r['shared']);
	pg_assert_same(1, $r['crop'][3]);
	pg_assert_same(array('#222222', '#111111', '#111111'), array($r['after'][0][2], $r['after'][1], $r['after'][2]));
}

// A save pressed at once orders the draft and goes with the full size of
// what was asked for.
function test_drawing_3d_hand_save()
{
	$r = drawing_3d_hand_test_node(<<<'JS'
var out = {}, hold;
touch('#111111');
hold = e.drawing3dHold();
e.saving = true;
e.drawing3d.holding = true;
out.now = orders.length;
hold.then(function () {
	out.held = [e.doc.layers[0].drawing3d.kind, bag(), orders.length, e.doc.layers[0].drawing3d.change || ''];
	e.saving = false;
	e.drawing3d.holding = false;
	out.nothing = e.drawing3dHold() === null;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(1, $r['now']);
	pg_assert_same(array('final', '#111111', 1, ''), $r['held']);
	pg_assert_same(true, $r['nothing']);
}
