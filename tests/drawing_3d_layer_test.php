<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a 3D drawing as a picture layer
 * (includes/fn/drawing_3d_layer.php, assets/js/pg_image_editor_drawing3d.js):
 * the field a finished drawing gives, what a person is told, the full sizes
 * a document waits for over its scenes, what keeps and drops a recipe, the
 * full size in the draft's place without an undo step of its own, a save
 * that waits and one that gives up. The address is the stand-in for
 * sandboxes (tools/drawing_3d_stand_in.php), without a socket; the editor
 * runs under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/drawing_3d_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_layer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');

// A context asking a stand-in that has $options.
function drawing_3d_layer_test_context(array $options = array(), array $more = array())
{
	$context = drawing_3d_test_stand_in(drawing_3d_test_context(array(array()), $calls), $options);

	return $more + $context + array('session' => false, 'clock' => function ($time) {
		return gmdate('H:i', $time);
	});
}

function drawing_3d_layer_test_scene($object = 'price-tag')
{
	return '{"size":[800,420],"stage":{"transparent":true},"items":[{"id":"one","object":"' . $object . '","colors":{}}]}';
}

// A picture layer that shows a draft and waits for its full size.
function drawing_3d_layer_test_layer($id, $want, $object = 'price-tag')
{
	$field = array('scene' => drawing_3d_layer_test_scene($object), 'kind' => 'draft', 'id' => str_repeat('d', 32));

	return array('id' => $id, 'type' => 'image', 'src' => '/draft.png', 'fileId' => 3, 'x' => 1, 'y' => 2, 'w' => 80, 'h' => 42,
		'drawing3d' => $field + ($want ? array('want' => str_repeat('a', 32)) : array()));
}

function drawing_3d_layer_test_doc(array $layers, array $scenes = array())
{
	return json_decode((string) json_encode(array('v' => 1, 'layers' => $layers, 'scenes' => $scenes)));
}

// The field: the recipe as text with its empty objects, the name by
// language, the places; a recipe past the limit gives none.
function test_drawing_3d_layer_field()
{
	$catalogue = drawing_3d_test_answers()->catalogue;
	$result = json_decode('{"scene":' . drawing_3d_layer_test_scene() . ',"items":{"one":{"box":[1,2,3,4]}},"free":{"left":30}}');
	$field = pg_drawing_3d_field('ab', 'final', $result, $catalogue);

	pg_assert_same(drawing_3d_layer_test_scene(), $field['scene'], 'word for word, {} stays {}');
	pg_assert_same(array('final', 'ab'), array($field['kind'], $field['id']));
	pg_assert_same($catalogue->things->{'price-tag'}->tr, $field['name']->tr);
	pg_assert_same('{"one":{"box":[1,2,3,4]}}', json_encode($field['items']));
	pg_assert_same('{}', json_encode($field['beside']), 'a part left out is an empty object');

	$names = json_decode('{"things":{"cup":{"names":{"en":"Cup","de":"Tasse","x y":"no"},"en":"Old"}}}');
	pg_assert_same('{"en":"Cup","de":"Tasse"}', json_encode(pg_drawing_3d_name(json_decode('{"items":[{"shapes":[]},{"object":"cup"}]}'), $names)), 'names by language where the catalogue has them');
	pg_assert_same(null, pg_drawing_3d_name(json_decode('{"items":[{"object":"gone"}]}'), $names));
	pg_assert_same(null, pg_drawing_3d_name(null, null));

	$result->scene->long = str_repeat('x', PG_DRAWING_3D_SCENE_BYTES);
	pg_assert_same(null, pg_drawing_3d_field('ab', 'draft', $result));
	pg_assert_same(null, pg_drawing_3d_field('ab', 'draft', null));
}

// Each way a drawing ends is told in its own sentence.
function test_drawing_3d_layer_told()
{
	$context = drawing_3d_layer_test_context();
	$read = function ($result, $wait = 0, $body = array(), $fault = '') {
		return array('id' => 'ab', 'result' => $result, 'wait' => $wait, 'body' => (object) $body, 'fault' => $fault);
	};
	$told = function ($read) use ($context) {
		return pg_drawing_3d_told($read, $context);
	};

	pg_assert_same(array('running', ''), array($told($read('running'))['state'], $told($read('running'))['message']));

	$refused = $told($read('refused', 0, array('reason' => 'items[0]: no "text"')));
	pg_assert_same(array('refused', lang('This drawing cannot be made.'), 'items[0]: no "text"'), array($refused['state'], $refused['message'], $refused['details']));

	$used = $told($read('used', 3600));
	pg_assert_same(array('used', 3600), array($used['state'], $used['wait']));
	pg_assert_contains(gmdate('H:i', DRAWING_3D_TEST_NOW + 3600), $used['message']);

	foreach (array('failed', 'stopped', 'missing') as $result) {
		pg_assert_same('failed', $told($read($result))['state'], $result);
	}

	pg_assert_same('failed', $told($read('down', 0, array(), '400 field'))['state'], 'a call built wrong is not asked again');
	pg_assert_same(array('away', 'away', 'busy', 'off'), array($told($read('down'))['state'], $told($read('away', 60))['state'], $told($read('busy', 9))['state'], $told($read('off'))['state']));
	pg_assert_same('refused', $told($read('done'))['state'], 'an answer without a recipe is no drawing');
}

// The full sizes over every scene: one recipe is drawn once for all its
// layers; a layer that waits for nothing stays.
function test_drawing_3d_layer_settle_scenes()
{
	$context = drawing_3d_layer_test_context();
	$kept = array();
	$keep = function ($bytes, $type, $name) use (&$kept) {
		$kept[] = array(substr($bytes, 1, 3), $type, $name);

		return array('id' => 40 + count($kept), 'url' => '/final-' . count($kept) . '.png');
	};
	$doc = drawing_3d_layer_test_doc(array(drawing_3d_layer_test_layer('l1', true), drawing_3d_layer_test_layer('l2', false), array('id' => 't', 'type' => 'text')), array(
		array('id' => 's1', 'name' => 'open'),
		array('id' => 's2', 'layers' => array(drawing_3d_layer_test_layer('l3', true), drawing_3d_layer_test_layer('l4', true, 'sneaker'))),
	));

	pg_assert_same(3, count(pg_drawing_3d_wanted($doc)));
	pg_assert_same(3, pg_drawing_3d_settle($doc, $keep, 20, $context));
	pg_assert_same(array('PNG', 'image/png'), array_slice($kept[0], 0, 2), 'the original of a full size');
	pg_assert_same(2, count($kept), 'the same recipe is one file');
	pg_assert_same(drawing_3d_test_answers()->catalogue->things->sneaker->en, $kept[1][2]);

	$first = $doc->layers[0];
	pg_assert_same(array('/final-1.png', 41, 'final', false, 80), array($first->src, $first->fileId, $first->drawing3d->kind, isset($first->drawing3d->want), $first->w));
	pg_assert_same('/final-1.png', $doc->scenes[1]->layers[0]->src);
	pg_assert_same('/final-2.png', $doc->scenes[1]->layers[1]->src);
	pg_assert_same('/draft.png', $doc->layers[1]->src);
	pg_assert_same(drawing_3d_layer_test_scene(), $first->drawing3d->scene, 'the recipe is the same');
	pg_assert_same(0, pg_drawing_3d_settle($doc, $keep, 20, $context), 'nothing waits any more');
}

// Refused: the draft is the picture from then on. The day used up, nobody
// drawing, no time or a session open: it waits on.
function test_drawing_3d_layer_settle_waits()
{
	$keep = function () {
		return array('id' => 1, 'url' => '/x.png');
	};
	$run = function ($options, $more = array(), $seconds = 20) use ($keep) {
		$doc = drawing_3d_layer_test_doc(array(drawing_3d_layer_test_layer('l1', true)));
		$changed = pg_drawing_3d_settle($doc, $keep, $seconds, drawing_3d_layer_test_context($options, $more));

		return array($changed, $doc->layers[0]->src, isset($doc->layers[0]->drawing3d->want));
	};

	pg_assert_same(array(1, '/x.png', false), $run(array()));
	pg_assert_same(array(1, '/draft.png', false), $run(array('refuse' => true)));
	pg_assert_same(array(0, '/draft.png', true), $run(array('used' => true)));
	pg_assert_same(array(0, '/draft.png', true), $run(array('away' => true)));
	pg_assert_same(array(0, '/draft.png', true), $run(array('slow' => 60)), 'not ready in time');
	pg_assert_same(array(0, '/draft.png', true), $run(array(), array('session' => true)), 'a session is not held');
	pg_assert_same(array(0, '/draft.png', true), $run(array(), array('on' => false)), 'switched off: nothing is asked');

	$doc = drawing_3d_layer_test_doc(array(drawing_3d_layer_test_layer('l1', true)));
	pg_assert_same(0, pg_drawing_3d_settle($doc, function () {
		return null;
	}, 20, drawing_3d_layer_test_context()));
	pg_assert_same(true, isset($doc->layers[0]->drawing3d->want), 'a picture that could not be kept is asked for again');
}

// The renderers know the field: the picture is drawn, and told, as before.
function test_drawing_3d_layer_known()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

	pg_assert_true(pg_image_draw_known(drawing_3d_layer_test_layer('l1', true), array('src', 'fileId')));

	$outline = array('size' => array('w' => 10, 'h' => 10), 'scope' => 'canvas', 'layers' => array(
		array('id' => 'l1', 'kind' => 'image', 'name' => 'Tag', 'box' => array(0, 0, 5, 5), 'drawing3d' => true),
		array('id' => 'l2', 'kind' => 'image', 'name' => 'Photo', 'box' => array(0, 0, 5, 5)),
	));
	$checked = ws_talk_canvas_check($outline);
	pg_assert_same(true, $checked['outline']['layers'][0]['drawing3d'] ?? null);
	pg_assert_contains('0, 0, 5 x 5 · [3D drawing]', ws_talk_canvas_text($checked['outline']));
	$outline['layers'][1]['drawing3d'] = 'yes';
	pg_assert_same(false, ws_talk_canvas_check($outline)['ok']);

	$save = pg_test_function_source('ws_canvas_draw_now');
	pg_assert_true(strpos($save, 'ws_canvas_drawings_settle(') < strpos($save, 'pg_image_draw_document('), 'settled before the server draws');
}

// Orders are counted a person, a recipe goes as text and no session is held.
function test_drawing_3d_layer_actions()
{
	$order = pg_test_function_source('pg_image_editor_action_drawing3d_order');

	pg_assert_contains("waf_rate_exceeded('drawing_3d|' . (int) \$user['id'], 'drawing_3d', PG_DRAWING_3D_PER_MINUTE, 60)", $order);
	pg_assert_same(30, PG_DRAWING_3D_PER_MINUTE);
	pg_assert_true(strpos($order, 'session_write_close()') < strpos($order, 'pg_drawing_3d_order('));

	foreach (array('read', 'picture') as $name) {
		pg_assert_contains('session_write_close()', pg_test_function_source('pg_image_editor_action_drawing3d_' . $name));
	}

	pg_assert_true(preg_match('/^[a-z][a-z0-9_]{0,30}$/D', 'drawing3d_order') === 1);
	pg_assert_contains("'/^[a-z][a-z0-9_]{0,30}$/D'", pg_test_function_source('pg_image_editor_api'));
}

// ── The editor, under Node ───────────────────────────────────────────────────

// The address keeps a drawing a day, the site what it ordered two: on the
// second day its picture is drawn anew.
function test_drawing_3d_layer_picture_a_day_later()
{
	if (!function_exists('imagewebp')) {
		return;
	}

	$context = drawing_3d_layer_test_context(array('slow' => 0));
	$id = pg_drawing_3d_order('draft', drawing_3d_layer_test_scene(), array(), 0, $context)['id'];
	pg_assert_same('ok', pg_drawing_3d_picture($id, $context)['result']);

	$next = drawing_3d_test_stand_in($context, array('slow' => 0));
	$picture = pg_drawing_3d_picture($id, $next);
	pg_assert_same(array('ok', true), array($picture['result'], pg_drawing_3d_file_fits($picture['bytes'], $picture['type'])));

	// Still being drawn: said so, and there at the next question.
	$slow = drawing_3d_test_stand_in($context, array('slow' => 2));
	pg_assert_same('running', pg_drawing_3d_picture($id, $slow)['result']);
	pg_assert_same(false, isset(pg_drawing_3d_kept($id, $context)->answer), 'its earlier files are not asked for again');
	pg_drawing_3d_read($id, 0, $slow);
	pg_drawing_3d_read($id, 0, $slow);
	pg_assert_same('ok', pg_drawing_3d_picture($id, $slow)['result']);

	// One nobody ordered here is not drawn.
	pg_assert_same('missing', pg_drawing_3d_picture(str_repeat('0', 32), $next)['result']);
}

// Runs $script with an editor e on a canvas with a draft (l1), a copy of it
// in a closed scene, and a photo (l2). answers(body) gives each action's
// answer; asked lists the bodies. Answers the script's JSON; null without
// Node.
function drawing_3d_layer_test_node($script)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; Object.defineProperty(global, "navigator", { value: { platform: "Linux" }, configurable: true });' . "\n"
		// A save's twenty seconds pass in a tenth.
		. 'var later = setTimeout; global.setTimeout = function (fn, ms) { return later(fn, (ms || 0) / 200); };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_frames', '_shadow', '_drawing3d', '_drawing3dhand', '_drawing3dturning') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$head .= <<<'JS'
var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};
window.pgImageEditorConfig = { api: '/api', drawing3d: { lang: 'tr' }, strings: {} };
var asked = [], answers = function () { return {}; };
window.fetch = function (url, o) {
	var body = JSON.parse(o.body), a = answers(body);
	asked.push(body);
	return Promise.resolve(a).then(function (d) {
		return { ok: true, headers: { get: function () { return (body.action === 'drawing3d_picture') ? 'image/png' : 'application/json'; } },
			blob: function () { return Promise.resolve(body.id); }, json: function () { return Promise.resolve({ status: 'success', drawing: d }); } };
	});
};
function field(id, kind, more) { return Object.assign({ scene: '{"items":[{"id":"a","at":{}}]}', kind: kind, id: id, name: { en: 'Tag', tr: 'Etiket' }, items: {}, free: {}, beside: {} }, more || {}); }
function done(id, kind) { return { id: id, state: 'done', wait: 0, message: '', details: '', field: field(id, kind) }; }
function drawing(id, more) { return { id: id, type: 'image', src: '/draft.png', fileId: 7, x: 10, y: 20, w: 80, h: 42, rot: 5, opacity: 1, drawing3d: field('d1', 'draft', more) }; }
var photo = { id: 'l2', type: 'image', src: '/photo.png', x: 0, y: 0, w: 9, h: 9, rot: 0, opacity: 1 };
var e = Object.create(Editor.prototype);
e.opts = {};
e.tools = { list: ['select'] };
Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });
e.doc = M.newDocument({ blank: { width: 200, height: 100 } });
e.doc.layers = [drawing('l1'), M.clone(photo)];
e.doc.scenes = [{ id: 's1' }, { id: 's2', layers: [drawing('l9')] }];
e.history = new M.History(100);
e.tool = 'select';
e.sel = [];
e.ready = true;
e.sheetOpen = true;
e.opening = M.clone(e.doc);
e.undoBtn = {};
e.redoBtn = {};
e.log = [];
e.readPicture = function (id) { return Promise.resolve({ src: 'data:image/png;base64,' + id, w: 160, h: 84 }); };
e.picture = function () { return Promise.resolve({}); };
e.renderMeta = e.hideMessage = e.keepSelection = e.renderPanel = e.showState = none;
e.setReady = none;
e.labelSave = function (w) { this.log.push(w); };
// The part's own views: the first (what is left, what is settled).
e.render = e.renderView = function () { Editor.views[0].call(this); };
var core = window.PgImageEditor;
function wait(ms) { return new Promise(function (r) { later(r, ms); }); }
function look() { return e.doc.layers.concat(e.doc.scenes[1].layers).map(function (l) { return l.drawing3d ? [l.id, l.src, l.fileId || 0, l.drawing3d.kind, l.drawing3d.want || ''] : [l.id, l.src]; }); }
function tell(o) { console.log(JSON.stringify(o)); process.exit(0); }
JS;
	$file = @tempnam(sys_get_temp_dir(), 'pgie3d');
	file_put_contents($file, $head . "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function drawing_3d_layer_test_ran($r)
{
	pg_assert_true(is_array($r) && !isset($r['error']), (string) ($r['error'] ?? 'no answer'));
}

// What keeps the recipe and what drops it, and the room for all of them.
function test_drawing_3d_layer_keeps_and_drops()
{
	$r = drawing_3d_layer_test_node(<<<'JS'
var has = function () { return e.doc.layers.map(function (l) { return !!l.drawing3d; }); }, out = {};
e.change(function (doc) { Object.assign(doc.layers[0], { x: 50, w: 160, rot: 90, opacity: 0.5, shadow: { blur: 4 }, mirror: 'h' }); });
out.moved = has();
e.change(function (doc) { doc.layers.push(Object.assign(M.clone(doc.layers[0]), { id: 'l3' })); });
out.copied = has();
e.change(function (doc) { Object.assign(doc.layers[2], { type: 'frame', d: 'M0 0 Z', pw: 80, ph: 42 }); });
out.cropped = has();
e.change(function (doc) { doc.layers[2] = M.frameClear(doc.layers[2]); });
out.emptied = has();
e.change(function (doc) { doc.layers[0].src = '/other.png'; });
out.replaced = has();
e.undo();
out.undone = has();
e.change(function (doc) { M.drawing3dLaid(doc.layers[0], { src: 'data:x', field: field('d2', 'draft'), name: 'Etiket' }); });
out.redrawn = [has(), e.doc.layers[0].fileId === undefined, e.doc.layers[0].fileName];
// Past 300 KB no further recipe is kept: the copy is a picture.
var big = field('d3', 'draft', { scene: JSON.stringify({ t: 'ğ'.repeat(28000) }) });
e.doc.layers = [Object.assign(drawing('b0'), { drawing3d: big })];
for (var i = 1; i < 8; i++) { (function (n) { e.change(function (doc) { doc.layers.push(Object.assign(M.clone(doc.layers[0]), { id: 'b' + n })); }); }(i)); }
out.room = [e.doc.layers.length, has().filter(Boolean).length, M.drawing3dFits(e.doc, big), M.drawing3dFits(e.doc, field('d4', 'draft'))];
out.names = [M.drawing3dName(field('a', 'draft'), 'tr'), M.drawing3dName(field('a', 'draft'), 'de'), M.drawing3dName({ name: { tr: 'Etiket' } }, 'de'), M.drawing3dName({}, 'tr')];
out.type = Editor.layerTypes.image.name.call(e, drawing('l1'));
out.icon = [e.layerIcon(drawing('l1')), e.layerIcon(photo)];
out.outline = M.assistOutline(e.doc, { scope: 'canvas', sel: [] }).layers[0].drawing3d;
window.pgImageEditorConfig.drawing3d = null;
out.off = [Editor.layerTypes.image.name.call(e, drawing('l1')), e.layerIcon(drawing('l1'))];
tell(out);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(true, false), $r['moved']);
	pg_assert_same(array(true, false, true), $r['copied']);
	pg_assert_same(array(true, false, true), $r['cropped'], 'the frame of a crop keeps it');
	pg_assert_same(array(true, false, false), $r['emptied']);
	pg_assert_same(array(false, false, false), $r['replaced'], 'another picture in its place');
	pg_assert_same(array(true, false, false), $r['undone']);
	pg_assert_same(array(array(true, false, false), true, 'Etiket'), $r['redrawn'], 'its own new pixels keep it');
	pg_assert_same(array(8, 5, false, true), $r['room']);
	pg_assert_same(array('Etiket', 'Tag', 'Etiket', ''), $r['names']);
	pg_assert_same(array('Etiket', array('drawing3d', 'image'), true), array($r['type'], $r['icon'], $r['outline']));
	pg_assert_same(array('', 'image'), $r['off'], 'not offered: a picture like any other');
}

// A drawing that is left is ordered in full size once; it takes the draft's
// place in every scene and in what an undo brings back, with no undo step
// of its own.
function test_drawing_3d_layer_full_size()
{
	$r = drawing_3d_layer_test_node(<<<'JS'
var out = {}, reads = 0;
answers = function (body) {
	if (body.action === 'drawing3d_order') { return { id: 'f1', state: 'running', wait: 0 }; }
	return (++reads < 2) ? { id: 'f1', state: 'running', wait: 0 } : done('f1', 'final');
};
e.sel = ['l1'];
e.render();
e.change(function (doc) { doc.layers[0].x = 30; });
out.stays = asked.length;
e.sel = ['l2'];
e.render();
wait(2).then(function () {
	out.wanted = look();
	return wait(60);
}).then(function () {
	out.drawn = look();
	out.asked = asked.map(function (b) { return [b.action, b.kind || '', typeof b.scene]; });
	out.steps = e.history.past.length;
	e.sel = ['l1'];
	e.render();
	e.sel = [];
	e.render();
	return wait(10);
}).then(function () {
	out.again = asked.length;
	e.undo();
	out.undone = [e.doc.layers[0].x, e.doc.layers[0].drawing3d.kind, e.doc.layers[0].w, e.doc.layers[0].fileName];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(0, $r['stays'], 'nothing is ordered while it is worked on');
	pg_assert_same(array('l1', '/draft.png', 7, 'draft', 'f1'), $r['wanted'][0], 'its id stands in the document meanwhile');
	pg_assert_same(array('l1', 'data:image/png;base64,f1', 0, 'final', ''), $r['drawn'][0]);
	pg_assert_same(array('l9', 'data:image/png;base64,f1', 0, 'final', ''), $r['drawn'][2], 'the copy in a closed scene too');
	pg_assert_same(array('l2', '/photo.png'), $r['drawn'][1]);
	pg_assert_same(array(array('drawing3d_order', 'final', 'string'), array('drawing3d_read', '', 'undefined'), array('drawing3d_read', '', 'undefined'), array('drawing3d_picture', '', 'undefined')), $r['asked']);
	pg_assert_same(array(1, 4), array($r['steps'], $r['again']));
	pg_assert_same(array(10, 'final', 80, 'Etiket'), $r['undone'], 'the undo brings the place back, not the draft');
}

// A document that still waits asks when it opens; refused, the draft stays
// and is not asked for again until "Draw again"; the day used up it waits on.
function test_drawing_3d_layer_opening()
{
	$r = drawing_3d_layer_test_node(<<<'JS'
var out = {}, next = { id: 'f1', state: 'refused', wait: 0, message: 'no', details: 'why' };
answers = function () { return next; };
e.doc.layers[0].drawing3d.want = 'old';
e.doc.scenes[1].layers = [];
e.render();
wait(20).then(function () {
	out.refused = [look()[0], asked.length, e.drawing3d.jobs.d1.message, e.drawing3d.jobs.d1.details];
	e.drawing3dLeave(e.doc.layers[0]);
	return wait(10);
}).then(function () {
	out.quiet = asked.length;
	next = { id: 'f1', state: 'used', wait: 3600, message: 'used' };
	e.drawing3dAgain(e.doc.layers[0]);
	return wait(20);
}).then(function () {
	out.used = [look()[0], asked.length, e.drawing3dHold() === null];
	next = { id: '', state: 'off', wait: 0, message: 'x' };
	e.drawing3dAgain(e.doc.layers[0]);
	return wait(20);
}).then(function () {
	out.off = [e.drawing3dOffered(), look()[0][3]];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(array('l1', '/draft.png', 7, 'draft', ''), 1, 'no', 'why'), $r['refused']);
	pg_assert_same(1, $r['quiet']);
	pg_assert_same(array(array('l1', '/draft.png', 7, 'draft', 'f1'), 2, true), $r['used'], 'a save does not wait for it');
	pg_assert_same(array(false, 'draft'), $r['off']);
}

// A save waits for the full size; one that waited its time goes with the
// draft and what it waits for, and nothing is laid in while it runs.
function test_drawing_3d_layer_save_waits()
{
	$r = drawing_3d_layer_test_node(<<<'JS'
var out = { sent: [] }, slow = false, free = null;
answers = function (body) {
	if (body.action === 'drawing3d_order') { return { id: 'f1', state: 'running', wait: 0 }; }
	return slow ? new Promise(function (r) { free = r; }) : done('f1', 'final');
};
e.saveMode = 'replace';
e.root = { classList: { toggle: none }, setAttribute: none };
e.saveBtn = {};
e.dialog = { contains: function () { return true; } };
e.saveLabel = function () { return 'Save'; };
e.layersReady = function () { return Promise.resolve(); };
e.saveKind = function () { return 'png'; };
e.send = function () { out.sent.push(look()[0].slice(1)); };
var first = M.clone(e.doc);
e.save();
out.label = e.log.slice();
e.save();
wait(30).then(function () {
	out.waited = out.sent.slice();
	out.saving = e.saving;
	e.setSaving(false);
	// The second: the drawing never ends in time.
	e.doc = first;
	e.drawing3d.jobs = {};
	e.drawing3d.ended = {};
	e.dirty = true;
	out.sent = [];
	slow = true;
	e.save();
	return wait(60);
}).then(function () {
	out.early = out.sent.length;
	return wait(120);
}).then(function () {
	out.gaveUp = out.sent.slice();
	slow = false;
	free(done('f1', 'final'));
	return wait(20);
}).then(function () {
	out.during = look()[0][3];
	e.setSaving(false);
	out.after = look()[0][3];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same('drawing3dFinal', $r['label'][1] ?? null, 'the button says what it waits for');
	pg_assert_same(array(array('data:image/png;base64,f1', 0, 'final', '')), $r['waited'], 'once, with the full size');
	pg_assert_same(true, $r['saving']);
	pg_assert_same(0, $r['early']);
	pg_assert_same(array(array('/draft.png', 7, 'draft', 'f1')), $r['gaveUp']);
	pg_assert_same(array('draft', 'final'), array($r['during'], $r['after']), 'laid in once the save is over');
}

// A draft: one undo step with the new recipe; refused, what stood there
// stays; drawn after the layer was left, its full size is ordered.
function test_drawing_3d_layer_draft()
{
	$r = drawing_3d_layer_test_node(<<<'JS'
var out = {}, state = 'done';
answers = function (body) {
	if (body.kind === 'draft') { return (state === 'done') ? done('d2', 'draft') : { id: 'd2', state: state, wait: 0, message: 'no', details: 'why' }; }
	return (body.kind === 'final') ? { id: 'f2', state: 'used', wait: 9000, message: 'used' } : {};
};
e.sel = ['l1'];
e.render();
e.drawing3dDraw('l1', { change: '{"light":"warm"}' }).then(function (ok) {
	out.drawn = [ok, look()[0], e.history.past.length, asked[0].change, asked.length];
	state = 'refused';
	return e.drawing3dDraw('l1', { change: '{}' });
}).then(function (ok) {
	out.refused = [ok, look()[0], e.history.past.length, e.drawing3d.drafts.l1.details];
	state = 'done';
	e.sel = [];
	return e.drawing3dDraw('l1');
}).then(function () { return wait(10); }).then(function () {
	out.left = [asked[asked.length - 1].kind, look()[0][4], e.drawing3d.drafts.l1 === undefined];
	return e.drawing3dDraw('l2');
}).then(function (ok) {
	out.photo = ok;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(true, array('l1', 'data:image/png;base64,d2', 0, 'draft', ''), 1, '{"light":"warm"}', 2), $r['drawn']);
	pg_assert_same(array(false, array('l1', 'data:image/png;base64,d2', 0, 'draft', ''), 1, 'why'), $r['refused']);
	pg_assert_same(array('final', 'f2', true), $r['left']);
	pg_assert_same(false, $r['photo'], 'a photo is no drawing');
}

// The part joins the bundle after Shadow's and the joining lines hold.
function test_drawing_3d_layer_joined()
{
	$parts = pg_image_editor_parts();

	pg_assert_true(array_search('shadow', $parts, true) < array_search('drawing3d', $parts, true));
	pg_assert_same(lang('Picture frame'), pg_image_editor_strings()['layer_frame'] ?? null, 'a cropped drawing\'s panel names what is selected');
	pg_assert_contains("'fileName', 'drawing3d'];", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js'), 'a slide keeps its picture a picture');
	pg_assert_contains("['drawing3d']);", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_template_fill.php'), 'a template filled with another picture');
}

// Every page counts its layers from the start, so l1 of one page and l1 of
// another are two layers: each keeps or drops its own recipe.
function test_drawing_3d_layer_same_id_on_two_pages()
{
	$r = drawing_3d_layer_test_node(<<<'JS'
var has = function () { return [e.doc.layers[0]].concat(e.doc.scenes[1].layers).map(function (l) { return l.drawing3d ? l.drawing3d.id : ''; }); }, out = {};
var other = Object.assign(drawing('l1'), { src: '/other-draft.png', drawing3d: field('d2', 'draft') }), start;
e.doc.layers = [drawing('l1')];
e.doc.scene = 's1';
e.doc.scenes = [{ id: 's1' }, { id: 's2', layers: [other] }];
start = M.clone(e.doc);
e.change(function (doc) { doc.layers[0].src = '/photo.png'; });
out.replaced = has();
// Two copies of one drawing whose files are not the same one.
e.doc = M.clone(start);
e.doc.scenes[1].layers[0].drawing3d.id = 'd1';
e.change(function (doc) { doc.layers[0].x = 90; });
out.moved = has();
// The other page opened: neither has changed.
e.doc = M.clone(start);
e.change(function (doc) { M.sceneOpen(doc, 's2'); });
out.opened = [e.doc.layers[0].drawing3d.id, (e.doc.scenes[0].layers[0].drawing3d || {}).id];
tell(out);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('', 'd2'), $r['replaced'], 'the picture put in its place is an ordinary one');
	pg_assert_same(array('d1', 'd1'), $r['moved'], 'a page with another file of the same drawing takes nothing from it');
	pg_assert_same(array('d2', 'd1'), $r['opened']);
}

// Another page opened is a drawing left as well, also where the layer chosen
// there has the same id.
function test_drawing_3d_layer_left_by_page()
{
	$r = drawing_3d_layer_test_node(<<<'JS'
var out = {}, run = function (sel) {
	e.doc = M.newDocument({ blank: { width: 200, height: 100 } });
	e.doc.layers = [drawing('l1')];
	e.doc.scene = 's1';
	e.doc.scenes = [{ id: 's1' }, { id: 's2', layers: [Object.assign(M.clone(photo), { id: 'l1' }), Object.assign(drawing('l2'), { drawing3d: field('d2', 'final') })] }];
	e.drawing3d.jobs = {};
	e.drawing3d.ended = {};
	e.drawing3d.shown = null;
	asked = [];
	e.sel = ['l1'];
	e.render();
	e.change(function (doc) { M.sceneOpen(doc, 's2'); });
	e.sel = sel;
	e.render();

	return wait(30).then(function () { return asked.map(function (b) { return [b.action, b.kind || '']; })[0] || null; });
};
answers = function (body) { return (body.action === 'drawing3d_order') ? { id: 'f1', state: 'refused', wait: 0 } : {}; };
run([]).then(function (first) {
	out.none = first;

	return run(['l1']);
}).then(function (first) {
	out.same = first;
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array('drawing3d_order', 'final'), $r['none'], 'its full size is ordered from the page it stands on');
	pg_assert_same(array('drawing3d_order', 'final'), $r['same']);
}
