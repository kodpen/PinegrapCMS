<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 3D mode of the Artifact Canvas
 * (includes/fn/drawing_3d_things.php, the mode's part of
 * assets/js/pg_image_editor_drawing3d.js): the search of ready things, a
 * page of them with its pictures, what is told while nobody can draw, and a
 * thing placed, refused, taken back or drawn after its page was left. The
 * address is the stand-in for sandboxes, without a socket; the editor runs
 * under Node.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_things.php');

function drawing_3d_things_test_catalogue()
{
	return json_decode('{"groups":{"goods":"goods and toys","sea":"boats and ships"},"things":{'
		. '"bottle":{"en":"Bottle","tr":"Şişe","group":"goods","words":"water su"},'
		. '"iron":{"en":"Iron","tr":"Ütü","group":"goods"},'
		. '"light-house":{"names":{"de":"Leuchtturm"},"group":"sea","words":"ILIK fener"},'
		. '"rope":{"group":"sea"},'
		. '"cap":{"en":"Bottle cap","tr":"Kapak","group":"goods"},'
		. '"Bad Name":{"en":"Bottle"},"odd":"no"}}');
}

function drawing_3d_things_test_names($q, $group = '', $language = 'tr')
{
	return array_column(pg_drawing_3d_find(drawing_3d_things_test_catalogue(), $q, $group, $language)['things'], 'name');
}

// Every name, the further words and the group, whatever the accents, the
// case and the Turkish i's.
function test_drawing_3d_things_search()
{
	foreach (array('şişe', 'sise', 'ŞİŞE', 'SISE', 'Şıse', "s\u{0327}is\u{0327}e") as $q) {
		pg_assert_same(array('bottle'), drawing_3d_things_test_names($q), $q);
	}

	pg_assert_same(array('bottle', 'cap'), drawing_3d_things_test_names('bottle'), 'another language\'s name');
	pg_assert_same(array('light-house'), drawing_3d_things_test_names('ılık'));
	pg_assert_same(array('light-house'), drawing_3d_things_test_names('leucht'));
	pg_assert_same(array('light-house', 'rope'), drawing_3d_things_test_names('boats'), 'a group\'s words');
	pg_assert_same(array('bottle', 'iron', 'cap'), drawing_3d_things_test_names(lang('Goods and toys')), 'a group\'s name in the panel\'s language');
	pg_assert_same(array('bottle'), drawing_3d_things_test_names(' water  şişe '), 'every word');
	pg_assert_same(array(), drawing_3d_things_test_names('zebra'));
	pg_assert_same(array(), drawing_3d_things_test_names('bottle', 'sea'));
	pg_assert_same(array('rope'), drawing_3d_things_test_names('rope', 'sea'));
	pg_assert_same(5, count(drawing_3d_things_test_names('')), 'an entry that is no thing is left out');
}

// The name in the panel's language, else English, else what there is; the
// groups with the software's own names where it knows them.
function test_drawing_3d_things_names()
{
	$labels = function ($language) {
		return array_column(pg_drawing_3d_find(drawing_3d_things_test_catalogue(), '', '', $language)['things'], 'label', 'name');
	};

	pg_assert_same(array('bottle' => 'Şişe', 'iron' => 'Ütü', 'light-house' => 'Leuchtturm', 'rope' => 'rope', 'cap' => 'Kapak'), $labels('tr'));
	pg_assert_same('Bottle', $labels('de')['bottle']);
	pg_assert_same('Şişe', $labels('tr-TR')['bottle']);
	pg_assert_same(array(array('key' => 'goods', 'label' => lang('Goods and toys')), array('key' => 'sea', 'label' => 'Boats and ships')), pg_drawing_3d_find(drawing_3d_things_test_catalogue(), 'iron', '', 'en')['groups'], 'all groups whatever is searched for');
	pg_assert_same(array('things' => array(), 'groups' => array()), pg_drawing_3d_find(null, 'x', '', 'en'));

	$groups = get_object_vars(drawing_3d_test_answers()->catalogue->groups);
	pg_assert_same(18, count($groups));

	foreach ($groups as $key => $words) {
		pg_assert_same(lang(($key === 'tools') ? 'Hand tools' : ucfirst($words)), pg_drawing_3d_group_name($key, 'x'), 'the software knows ' . $key);
	}
}

// Many at once through the stand-in: $asked counts the pictures of a call.
function drawing_3d_things_test_context(array $options, &$asked, $lost = array())
{
	$context = drawing_3d_layer_test_context($options);
	$asked = array();
	$context['many'] = function (array $calls) use ($context, &$asked, $lost) {
		$asked[] = array_keys($calls);
		$answers = array();

		foreach ($calls as $name => $call) {
			$answers[$name] = in_array($name, $lost, true) ? array('status' => 0, 'errno' => 28) : call_user_func($context['transport'], $call[0], $call[1], $call[2]);
		}

		return $answers;
	};

	return $context;
}

// A page with its pictures, asked for side by side once and kept; one that
// does not come takes neither the others nor the drawing away.
function test_drawing_3d_things_page()
{
	$context = drawing_3d_things_test_context(array(), $asked, array('phone'));
	list($answer, $status) = pg_drawing_3d_things_answer(array(), 'tr', $context);

	pg_assert_same(array('success', 200, 24, false, null), array($answer['status'], $status, count($answer['things']), $answer['more'], $answer['held']));
	pg_assert_same(array(24), array_map('count', $asked), 'one call for all of them');
	pg_assert_same(array(array('name' => 'phone', 'label' => 'Telefon, ekranında bir sayfa', 'group' => 'web', 'picture' => '')), array_slice($answer['things'], 0, 1));
	pg_assert_same('RIFF', substr(base64_decode(substr($answer['things'][1]['picture'], strlen('data:image/webp;base64,'))), 0, 4));
	pg_assert_same(0, pg_drawing_3d_state($context)['away_until'], 'the address is not taken for away');

	pg_drawing_3d_things_answer(array('q' => 'telefon'), 'tr', $context);
	pg_assert_same(array('phone'), $asked[1], 'the kept ones are not asked for again');

	list($answer) = pg_drawing_3d_things_answer(array('page' => 2), 'tr', $context);
	pg_assert_same(array(array(), false), array($answer['things'], $answer['more']));
	pg_assert_same(2, count($asked));

	list($answer) = pg_drawing_3d_things_answer(array('q' => array('x'), 'group' => 'food', 'page' => 'x'), 'en', $context);
	pg_assert_same(array('Serving plate', 'Hamburger', 'Table knife'), array_column($answer['things'], 'label'));
}

// More than a page.
function test_drawing_3d_things_more()
{
	$context = drawing_3d_things_test_context(array(), $asked);
	$body = json_decode((string) json_encode(drawing_3d_test_answers()->catalogue));

	for ($i = 0; $i < 30; $i++) {
		$body->things->{'cup-' . $i} = (object) array('en' => 'Cup ' . $i, 'group' => 'food');
	}

	$kept = function ($age) use ($context, $body) {
		pg_drawing_3d_keep('catalogue.json', (string) json_encode(array('asked' => DRAWING_3D_TEST_NOW - $age, 'etag' => '', 'body' => $body)), $context);
	};
	$kept(60);
	list($first) = pg_drawing_3d_things_answer(array('q' => 'cup'), 'en', $context);
	list($second) = pg_drawing_3d_things_answer(array('q' => 'cup', 'page' => 2), 'en', $context);
	pg_assert_same(array(24, true, 6, false), array(count($first['things']), $first['more'], count($second['things']), $second['more']));

	// Older than its time, and the address does not answer: still used.
	$kept(PG_PROBLEM_REPORT_DAY * 3);
	$context['transport'] = function () {
		return array('status' => 0, 'errno' => 7);
	};
	list($old) = pg_drawing_3d_things_answer(array('q' => 'cup'), 'en', $context);
	pg_assert_same(array('success', 24), array($old['status'], count($old['things'])));
	pg_assert_same('away', $old['held']['state'], 'and nothing can be drawn meanwhile');
}

// Nothing kept and no answer; 3D not offered: nothing is asked.
function test_drawing_3d_things_refused()
{
	$context = drawing_3d_things_test_context(array(), $asked);
	$calls = 0;
	$context['transport'] = function () use (&$calls) {
		$calls++;

		return array('status' => 0, 'errno' => 7);
	};
	list($answer) = pg_drawing_3d_things_answer(array(), 'en', $context);
	pg_assert_same(array('status' => 'error', 'message' => lang('3D things cannot be loaded for now. Try again later.')), $answer);

	$calls = 0;
	list($answer) = pg_drawing_3d_things_answer(array(), 'en', array('on' => false) + $context);
	pg_assert_same(array('error', 'off', 0, array()), array($answer['status'], $answer['code'], $calls, $asked));
}

// The day used up and nobody drawing are told before a tile is pressed.
function test_drawing_3d_things_held()
{
	$context = drawing_3d_layer_test_context();
	pg_assert_same(null, pg_drawing_3d_held($context));

	pg_drawing_3d_state_set(array('daily' => array('draft' => array('used' => 100, 'most' => 100)), 'resets_at' => DRAWING_3D_TEST_NOW + 3600), $context);
	$held = pg_drawing_3d_held($context);
	pg_assert_same(array('used', 3600), array($held['state'], $held['wait']));
	pg_assert_contains(gmdate('H:i', DRAWING_3D_TEST_NOW + 3600), $held['message']);
	pg_assert_same(null, pg_drawing_3d_held(array('now' => DRAWING_3D_TEST_NOW + 3600) + $context), 'a new day');

	pg_drawing_3d_state_set(array('daily' => array('draft' => array('used' => 1, 'most' => 100)), 'available' => false), $context);
	$held = pg_drawing_3d_held($context);
	pg_assert_same(array('away', PG_DRAWING_3D_PAUSE), array($held['state'], $held['wait']), 'asked again in a minute');

	pg_drawing_3d_state_set(array('available' => true, 'used_until' => array('final' => DRAWING_3D_TEST_NOW + 900)), $context);
	pg_assert_same(null, pg_drawing_3d_held($context), 'drafts are still drawn');
}

// Several calls on the wire keep their keys and tell each its own end.
function test_drawing_3d_things_side_by_side()
{
	if (!function_exists('curl_init')) {
		return;
	}

	$options = array('timeout' => 2, 'response_headers' => true);
	$answers = pg_curl_run_many(array('a' => array('GET', 'https://127.0.0.1:1/a', $options), 'b' => array('GET', 'http://127.0.0.1:1/b', $options)));

	pg_assert_same(array('a', 'b'), array_keys($answers));
	pg_assert_same(array(false, 0, '', ''), array($answers['a']['ok'], $answers['a']['status'], $answers['a']['body'], $answers['a']['headers']));
	pg_assert_true(($answers['a']['errno'] > 0) && ($answers['a']['error'] !== ''));
	pg_assert_same(1, $answers['b']['errno'], 'https alone');
	pg_assert_same(array(), pg_curl_run_many(array()));
}

// ── The mode, under Node ─────────────────────────────────────────────────────

// drawing_3d_layer_test_node() with the mode open on a canvas of 1000 x 500
// whose page s1 is empty; orders lists the drafts asked for, open(name)
// presses a tile.
function drawing_3d_things_test_node($script)
{
	return drawing_3d_layer_test_node(<<<'JS'
window.pgImageEditorConfig.drawing3d = { lang: 'tr' };
e.doc = M.newDocument({ blank: { width: 1000, height: 500 } });
e.doc.layers = [];
e.doc.scenes = [{ id: 's1' }, { id: 's2', layers: [] }];
e.doc.scene = 's1';
e.history = new M.History(100);
e.tools = M.resolveTools('canvas');
e.tool = 'drawing3d';
e.view = { k: 1, x: 0, y: 0 };
e.dropSeen = function () { return e.viewRect(); };
e.dropPlace = function (spot, w, h) { return M.dropPlace({ box: this.viewRect(), seen: this.dropSeen(), w: w, h: h, at: spot.at, n: spot.n, step: 24 }); };
e.takeTileDrop = Editor.prototype.takeTileDrop;
e.picture = function () { return Promise.resolve({ naturalWidth: 960, naturalHeight: 960 }); };
e.root = { contains: function () { return false; } };
e.cropping = function () { return false; };
e.stage = null;
e.render = e.renderView = none;
e.renderTools = none;
e.said = [];
e.showMessage = function (m) { this.said.push(m); };
var orders = [], n = 0, end = function (body) { return done('d' + (++n), 'draft'); };
answers = function (body) { if (body.action !== 'drawing3d_order') { return {}; } orders.push(JSON.parse(body.scene).items[0].object); return end(body); };
function press(name) { e.drawing3dPlace({ name: name, label: name, picture: 'data:t' }); }
function boxes() { return e.doc.layers.map(function (l) { return [l.x, l.y, l.w, l.h, l.drawing3d ? l.drawing3d.kind : '']; }); }
JS
	. "\n" . $script);
}

// A thing in the middle, at most 40 % of the board, chosen, one undo step;
// the same tile twice adds one, two tiles do not hide each other.
function test_drawing_3d_things_placed()
{
	$r = drawing_3d_things_test_node(<<<'JS'
var out = {};
press('star');
press('star');
press('heart');
out.waiting = [e.doc.layers.length, e.history.canUndo(), e.d3things.places.length];
wait(10).then(function () {
	out.orders = orders.slice();
	out.scene = JSON.parse(asked[0].scene);
	out.boxes = boxes();
	out.chosen = e.sel;
	out.steps = e.history.past.length;
	out.layer = [e.doc.layers[0].type, e.doc.layers[0].alt, e.doc.layers[0].src];
	out.left = e.d3things.places.length;
	press('star');
	return wait(10);
}).then(function () {
	out.third = boxes()[2];
	e.undo();
	out.undone = e.doc.layers.length;
	// Taken back while it is drawn: the thing goes, not the step before.
	press('key');
	e.undo();
	return wait(10);
}).then(function () {
	out.back = [e.doc.layers.length, e.d3things.places.length, e.history.past.length];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(0, false, 2), $r['waiting'], 'no layer until it is drawn');
	pg_assert_same(array('star', 'heart'), $r['orders']);
	pg_assert_same(array('size' => array(1200, 1200), 'stage' => array('transparent' => true), 'items' => array(array('id' => 'thing', 'object' => 'star', 'at' => array(0, 0)))), $r['scene']);
	pg_assert_same(array(array(400, 150, 200, 200, 'draft'), array(424, 174, 200, 200, 'draft')), $r['boxes']);
	pg_assert_same(array(array('l1'), 2, 0), array($r['chosen'], $r['steps'], $r['left']));
	pg_assert_same(array('image', 'Etiket', 'data:image/png;base64,d1'), $r['layer']);
	pg_assert_same(448, $r['third'][0], 'past both that stand there');
	pg_assert_same(2, $r['undone']);
	pg_assert_same(array(2, 0, 2), $r['back']);
}

// Refused, failed, the day used up, a licence without 3D, a full document:
// no layer, and the sentence.
function test_drawing_3d_things_not_drawn()
{
	$r = drawing_3d_things_test_node(<<<'JS'
var out = {};
end = function () { return { id: 'x', state: 'refused', wait: 0, message: 'cannot', details: 'why' }; };
press('star');
wait(10).then(function () {
	out.refused = [e.doc.layers.length, e.said.slice(), e.d3things.told.details, e.d3things.held];
	end = function () { return { id: '', state: 'busy', wait: 60, message: 'later', details: '' }; };
	press('star');
	return wait(10);
}).then(function () {
	press('star');
	out.held = [e.doc.layers.length, orders.length, e.d3things.held.message];
	return wait(400);
}).then(function () {
	out.over = e.d3things.held;
	e.doc.layers = [1, 2, 3, 4, 5, 6].map(function (i) { return Object.assign(drawing('b' + i), { drawing3d: field('b' + i, 'final', { scene: 'x'.repeat(60000) }) }); });
	press('star');
	out.room = [orders.length, e.said[e.said.length - 1]];
	e.doc.layers = [];
	end = function () { return { id: '', state: 'off', wait: 0, message: 'gone', details: '' }; };
	press('star');
	return wait(10);
}).then(function () {
	out.off = [e.tools.list.indexOf('drawing3d'), e.tool, M.resolveTools('photo').list.indexOf('drawing3d'), e.doc.layers.length];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(0, array('cannot'), 'why', null), $r['refused']);
	pg_assert_same(array(0, 2, 'later'), $r['held'], 'no order while it waits');
	pg_assert_same(null, $r['over']);
	pg_assert_same(array(2, 'drawing3dNoRoom'), $r['room']);
	pg_assert_same(array(-1, 'photos', -1, 0), $r['off']);
}

// Another page opened meanwhile gets nothing: the thing lands on its own;
// with its page gone, a canvas closed or a crop open nothing lands.
function test_drawing_3d_things_elsewhere()
{
	$r = drawing_3d_things_test_node(<<<'JS'
var out = {}, crop = false, list;
e.cropping = function () { return crop; };
press('star');
M.sceneOpen(e.doc, 's2');
list = e.doc.scenes[0].layers;
wait(10).then(function () {
	out.list = list === e.doc.scenes[0].layers;
	out.own = [e.doc.layers.length, e.doc.scenes[0].layers.length, e.doc.scenes[0].layers[0].id];
	press('heart');
	M.sceneOpen(e.doc, 's1');
	e.doc.scenes.splice(1, 1);
	return wait(10);
}).then(function () {
	out.gone = [e.doc.layers.length, e.d3things.places.length];
	crop = true;
	press('key');
	return wait(10);
}).then(function () {
	out.crop = [e.doc.layers.length, e.d3things.places.length];
	crop = false;
	e.drawing3dLand();
	out.after = e.doc.layers.length;
	press('umbrella');
	e.finished = true;
	return wait(10);
}).then(function () {
	out.closed = e.doc.layers.length;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(0, 1, 'l0'), $r['own']);
	pg_assert_same(false, $r['list'], 'a new list, so the page\'s small picture is drawn anew');
	pg_assert_same(array(1, 0), $r['gone']);
	pg_assert_same(array(array(1, 1), 2), array($r['crop'], $r['after']), 'it waits for the crop to end');
	pg_assert_same(2, $r['closed']);
}

// The mode stands after Photos in both rails while 3D is offered, and in
// none while it is not; its things are asked for when it opens.
function test_drawing_3d_things_rail()
{
	$r = drawing_3d_things_test_node(<<<'JS'
var modes = function (p) { return M.railItems(M.resolveTools(p).list)[1].modes; }, out = { canvas: modes('canvas'), photo: modes('photo').slice(0, 3), named: M.resolveTools('photo', ['drawing3d']).list };
out.asked = asked.length;
window.pgImageEditorConfig.drawing3d = null;
out.off = [modes('canvas'), M.resolveTools('photo').list.indexOf('drawing3d'), M.resolveTools('photo', ['drawing3d']).list];
tell(out);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('photos', 'drawing3d', 'crop', 'adjust', 'frame'), $r['canvas']);
	pg_assert_same(array(array('photos', 'drawing3d', 'crop'), array('drawing3d'), 0), array($r['photo'], $r['named'], $r['asked']));
	pg_assert_same(array(array('photos', 'crop', 'adjust', 'frame'), -1, array('select')), $r['off']);
}

// An answer to the search before is dropped; one had is not asked for
// again; a refused one leaves the things shown.
function test_drawing_3d_things_answers()
{
	$r = drawing_3d_things_test_node(<<<'JS'
var out = {}, held = [], mode = 'ok', seen = [];
window.fetch = function (url, o) {
	var body = JSON.parse(o.body);
	seen.push([body.q, body.group, body.page]);
	return new Promise(function (go) { held.push(function (a) { go({ ok: true, headers: { get: none }, json: function () { return Promise.resolve(a); } }); }); });
};
var page = function (name, more) { return { status: 'success', things: [{ name: name, label: name, group: '', picture: 'data:p' }], more: !!more, groups: [], held: null }; };
var st = e.d3things, shown = function () { return [st.things.map(function (o) { return o.name; }), st.status, st.more]; };
st.search = 'st';
e.drawing3dLoad(1);
st.search = 'star ';
e.drawing3dLoad(1);
held[1](page('star', true));
wait(5).then(function () {
	held[0](page('stone'));
	return wait(5);
}).then(function () {
	out.newer = shown();
	e.drawing3dLoad(2);
	held[2](page('star-2'));
	return wait(5);
}).then(function () {
	out.next = shown();
	st.search = 'st';
	e.drawing3dLoad(1);
	out.kept = [shown(), seen.length];
	st.search = 'zz';
	e.drawing3dLoad(1);
	held[3]({ status: 'error', message: 'no' });
	return wait(5);
}).then(function () {
	out.refused = shown();
	e.drawing3dLoad(1);
	held[4]({ status: 'success', things: [], more: false, groups: [], held: { state: 'away', wait: 60, message: 'later' } });
	return wait(5);
}).then(function () {
	out.none = [shown(), st.held.message];
	out.seen = seen;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(array('star'), '', true), $r['newer']);
	pg_assert_same(array(array('star', 'star-2'), '', false), $r['next']);
	pg_assert_same(array(array(array('stone'), '', false), 3), $r['kept']);
	pg_assert_same(array(array('stone'), 'drawing3dThingsError', false), $r['refused']);
	pg_assert_same(array(array(array(), 'drawing3dNone', false), 'later'), $r['none']);
	pg_assert_same(array(array('st', '', 1), array('star', '', 1), array('star', '', 2), array('zz', '', 1), array('zz', '', 1)), $r['seen']);
}
