<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the modern looks an assistant or an agent gives a canvas
 * (includes/workspace/canvas_look_fields.php): each value checked against
 * the editor's ranges, the looks a layer's kind takes, the layer's own
 * fields written as the panels write them, change_canvas's new fields and
 * operations (device, layout, look, the ground), an agent's style and
 * background, the drawing guide's Looks part, and the canvas applying the
 * looks under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/svg_sanitize.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_look_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');

// A canvas of a text, a rectangle, a picture and an svg layer, scope Canvas.
function canvas_look_fields_asked()
{
	$layers = array();

	foreach (array(array('l1', 'text', 'Title'), array('l2', 'rect', 'Box'), array('l3', 'image', 'Photo'), array('l4', 'svg', 'Logo')) as $l) {
		$layers[] = array('id' => $l[0], 'kind' => $l[1], 'name' => $l[2], 'box' => array(0, 0, 10, 10), 'text' => '', 'fill' => '');
	}

	return ws_talk_canvas_asked_of(ws_talk_canvas_check(array('size' => array('w' => 1080, 'h' => 1350), 'scope' => 'canvas', 'layers' => $layers))['outline']);
}

// Values within the editor's ranges pass, made sound.
function test_canvas_look_fields_values_kept()
{
	$grad = ws_canvas_look_value('gradient', array('kind' => 'linear', 'angle' => 135, 'stops' => array(array('at' => 1, 'color' => '#FF6B4A'), array('at' => 0, 'color' => '#7c5cff'))));
	pg_assert_true($grad['ok']);
	pg_assert_same(array('kind' => 'linear', 'angle' => 135.0, 'stops' => array(array('at' => 0, 'color' => '#7c5cff'), array('at' => 1, 'color' => '#ff6b4a'))), $grad['value'], 'stops sorted, colours lower-cased');

	$blobs = ws_canvas_look_value('gradient', array('kind' => 'blobs', 'colors' => array('#111111', '#222222', '#333333')), true);
	pg_assert_same(array('kind' => 'blobs', 'seed' => 1, 'colors' => array('#111111', '#222222', '#333333'), 'soft' => 70), $blobs['value'], 'blobs on a ground, defaults filled');

	pg_assert_same(array('blur' => 12, 'tint' => array('color' => '#ffffff', 'amount' => 20), 'edge' => true), ws_canvas_look_value('glass', array())['value'], 'an empty glass is the default');
	pg_assert_same(array('kind' => 'grain', 'amount' => 30, 'size' => 2, 'seed' => 1), ws_canvas_look_value('texture', array('kind' => 'grain', 'amount' => 30))['value']);
	pg_assert_same(array('color' => '#000000', 'alpha' => 0.35, 'blur' => 24, 'dx' => 0, 'dy' => 8), ws_canvas_look_value('shadow', array('blur' => 24, 'dy' => 8))['value']);
	pg_assert_same(array('#1b1b3a', '#f2e8cf'), ws_canvas_look_value('duotone', array('#1B1B3A', '#f2e8cf'))['value']);
	pg_assert_same(array('count' => 3, 'dx' => 0.05, 'dy' => 0.05), ws_canvas_look_value('echo', array('dx' => 0.05, 'dy' => 0.05))['value']);
	pg_assert_same(array('dx' => 0.06, 'dy' => 0, 'color' => '#ff0000'), ws_canvas_look_value('splice', array('dx' => 0.06, 'color' => '#ff0000'))['value']);
	pg_assert_same(array(array('from' => 0, 'to' => 4, 'kind' => 'brush')), ws_canvas_look_value('marks', array(array('from' => 0, 'to' => 4, 'kind' => 'brush')))['value']);
	pg_assert_same(-120, ws_canvas_look_value('arc', -120)['value']);

	// Taking a look away answers null.
	foreach (array(array('gradient', 'none'), array('texture', null), array('blend', 'normal'), array('arc', 0), array('hollow', false), array('marks', array())) as $off) {
		$got = ws_canvas_look_value($off[0], $off[1]);
		pg_assert_true($got['ok'], $off[0]);
		pg_assert_same(null, $got['value'], $off[0] . ' taken away');
	}
}

// A value outside the editor's ranges is refused with its reason.
function test_canvas_look_fields_values_refused()
{
	$bad = array(
		array('gradient', array('stops' => array(array('at' => 0, 'color' => '#000000')))),
		array('gradient', array('kind' => 'blobs', 'colors' => array('#111111', '#222222', '#333333'))),
		array('gradient', array('kind' => 'linear', 'angle' => 400, 'stops' => array(array('at' => 0, 'color' => '#000000'), array('at' => 1, 'color' => '#ffffff')))),
		array('glass', array('blur' => 41)),
		array('glass', array('tint' => array('amount' => 61))),
		array('blend', 'darken'),
		array('texture', array('kind' => 'wood')),
		array('texture', array('kind' => 'grain', 'amount' => 0)),
		array('texture', array('kind' => 'grain', 'size' => 5)),
		array('shadow', array('color' => '#000000')),
		array('shadow', array('blur' => 10, 'alpha' => 2)),
		array('duotone', array('#000000')),
		array('arc', 361),
		array('hollow', 'yes'),
		array('echo', array('count' => 6, 'dx' => 0.1)),
		array('echo', array('dx' => 1.5)),
		array('splice', array('dx' => 0, 'dy' => 0)),
		array('marks', array(array('from' => 4, 'to' => 2))),
		array('marks', array(array('from' => 0, 'to' => 2, 'kind' => 'circle'))),
	);

	foreach ($bad as $case) {
		$got = ws_canvas_look_value($case[0], $case[1]);
		pg_assert_true(!$got['ok'], $case[0] . ' ' . json_encode($case[1]));
		pg_assert_contains('"' . $case[0] . '"', $got['error']);
	}
}

// Each kind takes only the looks its panels offer.
function test_canvas_look_fields_kinds()
{
	pg_assert_true(in_array('arc', ws_canvas_look_kind_keys('text'), true));
	pg_assert_true(in_array('glass', ws_canvas_look_kind_keys('ellipse'), true));
	pg_assert_true(!in_array('glass', ws_canvas_look_kind_keys('star'), true), 'glass on a box or an ellipse only');
	pg_assert_true(in_array('duotone', ws_canvas_look_kind_keys('image'), true));
	pg_assert_true(!in_array('gradient', ws_canvas_look_kind_keys('svg'), true));
	pg_assert_same(array('blend', 'texture'), ws_canvas_look_kind_keys('video'));

	$got = ws_canvas_look_fields(array('arc' => 40), 'rect');
	pg_assert_true(!$got['ok']);
	pg_assert_contains('does not apply to a rect layer', $got['error']);
}

// The layer's own fields, as the panels write them.
function test_canvas_look_fields_patch()
{
	$grad = ws_canvas_look_value('gradient', array('stops' => array(array('at' => 0, 'color' => '#000000'), array('at' => 1, 'color' => '#ffffff'))))['value'];
	$box = ws_canvas_look_patch(array('type' => 'rect', 'fill' => 'glass', 'glass' => array('blur' => 4)), array('gradient' => $grad, 'blend' => 'multiply'));
	pg_assert_same('gradient', $box['fill']);
	pg_assert_true(!isset($box['glass']), 'a gradient fill drops the glass');
	pg_assert_same('multiply', $box['blend']);

	$back = ws_canvas_look_patch($box, array('gradient' => null, 'blend' => null));
	pg_assert_same('solid', $back['fill'], 'no gradient: a solid fill');
	pg_assert_true(!isset($back['grad']) && !isset($back['blend']));

	// A text's shadow in parts of its size; one effect at a time.
	$text = ws_canvas_look_patch(array('type' => 'text', 'size' => 100, 'echo' => array('count' => 2, 'dx' => 0.1, 'dy' => 0)), array('shadow' => array('color' => '#000000', 'alpha' => 0.5, 'blur' => 20, 'dx' => 0, 'dy' => 10)));
	pg_assert_same(array('color' => 'rgba(0,0,0,0.5)', 'blur' => 0.2, 'dx' => 0.0, 'dy' => 0.1), $text['shadow']);
	pg_assert_true(!isset($text['echo']), 'a shadow drops the echo');

	$text = ws_canvas_look_patch($text, array('splice' => array('dx' => 0.06, 'dy' => 0.06)));
	pg_assert_true(!isset($text['shadow']) && isset($text['splice']), 'a splice drops the shadow');

	$hollow = ws_canvas_look_patch(array('type' => 'text', 'grad' => $grad), array('hollow' => true));
	pg_assert_true($hollow['hollow'] && !isset($hollow['grad']), 'hollow letters drop the gradient');

	$photo = ws_canvas_look_patch(array('type' => 'image'), array('duotone' => array('#111111', '#eeeeee')));
	pg_assert_same(array('duotone', array('#111111', '#eeeeee')), array($photo['filter'], $photo['duo']));
	pg_assert_same(array('type' => 'image'), ws_canvas_look_patch($photo, array('duotone' => null)));
}

// change_canvas takes the looks, devices, layouts, a look and a ground.
function test_canvas_look_fields_change_canvas()
{
	$asked = canvas_look_fields_asked();
	$ops = array(
		array('op' => 'background', 'gradient' => array('kind' => 'blobs', 'colors' => array('#7c5cff', '#2ee6c5', '#ff5c8a'), 'seed' => 4), 'texture' => array('kind' => 'grain', 'amount' => 30)),
		array('op' => 'style', 'layer' => 'Title', 'gradient' => array('kind' => 'linear', 'angle' => 90, 'stops' => array(array('at' => 0, 'color' => '#ffffff'), array('at' => 1, 'color' => '#2ee6c5'))), 'marks' => array(array('from' => 0, 'to' => 3, 'kind' => 'marker'))),
		array('op' => 'style', 'layer' => 'Box', 'glass' => array('blur' => 20), 'shadow' => 'none'),
		array('op' => 'style', 'layer' => 'Photo', 'duotone' => array('#12131a', '#f4f1ea'), 'blend' => 'screen'),
		array('op' => 'add', 'type' => 'device', 'device' => 'browser', 'tone' => 'light', 'address' => 'pinegrap.com', 'w' => 600),
		array('op' => 'add', 'type' => 'layout', 'grid' => 'bento-quad', 'gap' => 20, 'corners' => 30),
		array('op' => 'add', 'type' => 'text', 'text' => 'Sale', 'arc' => 120, 'echo' => array('count' => 2, 'dx' => 0.04, 'dy' => 0.04)),
		array('op' => 'look', 'look' => 'night'),
	);
	$got = ws_talk_canvas_ops_check($ops, $asked);

	pg_assert_same('', $got['error']);
	pg_assert_same(8, count($got['operations']));
	pg_assert_same('blobs', $got['operations'][0]['gradient']['kind']);
	pg_assert_same(null, $got['operations'][2]['shadow'], 'none is written as null');
	pg_assert_same(array(0, 0, 0.5, 0.5), $got['operations'][5]['cells'][0], 'the layout\'s cells come from the Layouts file');

	$refused = array(
		array(array('op' => 'style', 'layer' => 'Logo', 'gradient' => array('stops' => array())), 'does not apply to the svg layer'),
		array(array('op' => 'style', 'layer' => 'Box', 'arc' => 90), 'does not apply to the rect layer'),
		array(array('op' => 'style', 'layer' => 'Title', 'echo' => array('count' => 9, 'dx' => 0.1)), '"echo"'),
		array(array('op' => 'add', 'type' => 'device', 'device' => 'watch'), 'device phone, tablet'),
		array(array('op' => 'add', 'type' => 'layout', 'grid' => 'nope'), 'bento-quad'),
		array(array('op' => 'add', 'type' => 'shape', 'shape' => 'rectangle', 'grid' => 'bento-quad'), 'use type layout'),
		array(array('op' => 'add', 'type' => 'layout', 'grid' => 'bento-quad', 'gap' => 150), 'gap is 0 to 100'),
		array(array('op' => 'look', 'look' => 'neon'), 'look takes look sunset'),
		array(array('op' => 'background'), 'background takes color, gradient or texture'),
		array(array('op' => 'background', 'texture' => array('kind' => 'grain', 'size' => 9)), '"texture"'),
	);

	foreach ($refused as $case) {
		$no = ws_talk_canvas_ops_check(array($case[0]), $asked);
		pg_assert_true(!$no['ok'], json_encode($case[0]));
		pg_assert_contains($case[1], $no['error']);
	}

	// Both assistants are told the looks and their ranges.
	$text = ws_talk_canvas_ops_text();

	foreach (array('glass {blur 0-40', 'texture {kind grain|paper|dots', 'type device', 'type layout with grid (bento-quad', 'look (look sunset', 'glass only over a busy ground') as $words) {
		pg_assert_contains($words, $text);
	}
}

// An agent's background takes a ground's gradient and texture.
function test_canvas_look_fields_agent_ground()
{
	$doc = array('artboard' => array('width' => 1080, 'height' => 1080, 'background' => '#ffffff'), 'layers' => array());
	$got = ws_canvas_board_background($doc, array('gradient' => array('kind' => 'radial', 'stops' => array(array('at' => 0, 'color' => '#ff6b4a'), array('at' => 1, 'color' => '#c2416b'))), 'texture' => array('kind' => 'paper')));

	pg_assert_true(is_array($got));
	pg_assert_same('radial', $got['artboard']['grad']['kind']);
	pg_assert_same('paper', $got['artboard']['texture']['kind']);
	pg_assert_same('#ffffff', $got['artboard']['background'], 'the colour kept when none is given');

	$flat = ws_canvas_board_background($got, array('background' => '#000000', 'texture' => 'none'));
	pg_assert_true(!isset($flat['artboard']['grad']) && !isset($flat['artboard']['texture']), 'a flat colour drops the gradient; none the texture');
	pg_assert_same('look', ws_canvas_board_background($doc, array('texture' => array('kind' => 'wood'))));
	pg_assert_same('background', ws_canvas_board_background($doc, array()));

	// The agent's style runs the looks through the same check and patch.
	$source = pg_test_function_source('ws_canvas_edit_apply');
	pg_assert_contains('ws_canvas_look_fields(', $source);
	pg_assert_contains('ws_canvas_look_patch(', $source);
}

// The drawing guide names the looks, when each serves and what the
// server's own drawing leaves to a browser.
function test_canvas_look_fields_guide()
{
	$text = ws_canvas_guide_text();

	foreach (array('Looks, for a post', 'one grainy gradient or blob ground', 'one accent colour, big type', 'Glass only over a busy ground', 'A canvas the server must draw', 'An edit\'s add takes them', 'blend normal|multiply|screen|overlay|soft-light') as $words) {
		pg_assert_contains($words, $text);
	}
}

// Runs $script under Node with the canvas's model as M; null without Node.
function canvas_look_fields_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgielooks');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The canvas writes the looks as the panels do.
function test_canvas_look_fields_browser()
{
	$got = canvas_look_fields_node(<<<'JS'
var doc = M.newDocument({ blank: { width: 1000, height: 1000, background: '#ffffff' } });
doc.layers = [
    { id: 'l1', type: 'text', text: 'Big sale', x: 0, y: 0, w: 300, h: 100, rot: 0, size: 100, color: '#111111', font: 'sans', weight: 700, align: 'left' },
    { id: 'l2', type: 'rect', x: 0, y: 0, w: 100, h: 60, rot: 0, color: '#123456', fill: 'solid', stroke: 2, radius: 0 },
    { id: 'l3', type: 'image', src: '/a.png', x: 0, y: 0, w: 100, h: 100, rot: 0, opacity: 1 }
];
var request = { scope: 'canvas', sel: [] }, make = { name: function (l) { return l.name || l.type; } };
function run(op, d) { var c = M.clone(d || doc); var r = M.assistApply(c, op, request, make); return { r: r, doc: c, last: c.layers[c.layers.length - 1] }; }
var grad = { kind: 'linear', angle: 90, stops: [{ at: 0, color: '#ffffff' }, { at: 1, color: '#2ee6c5' }] };
var glass = run({ op: 'style', layer: 'l2', glass: { blur: 20, tint: { color: '#ffffff', amount: 30 }, edge: true }, blend: 'multiply' });
var gradBox = run({ op: 'style', layer: 'l2', gradient: grad }, glass.doc);
var shadow = run({ op: 'style', layer: 'l1', shadow: { color: '#000000', alpha: 0.5, blur: 20, dx: 0, dy: 10 } });
var echo = run({ op: 'style', layer: 'l1', echo: { count: 2, dx: 0.05, dy: 0.05 } }, shadow.doc);
var textLooks = run({ op: 'style', layer: 'l1', gradient: grad, arc: 90, marks: [{ from: 0, to: 3, kind: 'brush' }], texture: { kind: 'grain', amount: 30, size: 2, seed: 1 } });
var duo = run({ op: 'style', layer: 'l3', duotone: ['#111111', '#eeeeee'] });
var noArc = run({ op: 'style', layer: 'l2', arc: 90 });
var ground = run({ op: 'background', gradient: { kind: 'blobs', colors: ['#7c5cff', '#2ee6c5', '#ff5c8a'], seed: 4, soft: 70 }, texture: { kind: 'grain', amount: 30, size: 2, seed: 1 } });
var flat = run({ op: 'background', color: '#000000' }, ground.doc);
var device = run({ op: 'add', type: 'device', device: 'phone', tone: '#ff0000', w: 200, x: 10, y: 20, name: 'Phone' });
var layout = run({ op: 'add', type: 'layout', grid: 'bento-quad', cells: [[0, 0, 0.5, 0.5], [0.5, 0, 0.5, 0.5], [0, 0.5, 0.5, 0.5], [0.5, 0.5, 0.5, 0.5]], gap: 20, corners: 30, margin: 0 });
var look = run({ op: 'look', look: 'night' });
var unknownLook = run({ op: 'look', look: 'neon' });
console.log(JSON.stringify({
    glass: [glass.doc.layers[1].fill, glass.doc.layers[1].glass.blur, glass.doc.layers[1].blend],
    gradBox: [gradBox.doc.layers[1].fill, !!gradBox.doc.layers[1].glass, gradBox.doc.layers[1].grad.stops.length],
    shadow: shadow.doc.layers[0].shadow,
    echo: [!!echo.doc.layers[0].shadow, echo.doc.layers[0].echo.count],
    textLooks: [textLooks.doc.layers[0].grad.kind, textLooks.doc.layers[0].arc, textLooks.doc.layers[0].marks.length, textLooks.doc.layers[0].texture.kind],
    duo: [duo.doc.layers[2].filter, duo.doc.layers[2].duo],
    noArc: noArc.r.reason,
    ground: [ground.doc.artboard.grad.kind, ground.doc.artboard.texture.kind],
    flat: [flat.doc.artboard.background, !!flat.doc.artboard.grad, !!flat.doc.artboard.texture],
    device: [device.r.ok, device.last.type, device.last.shape, device.last.tone, device.last.w, device.last.x, device.last.y, device.last.name],
    layout: [layout.r.ok, layout.doc.layers.length, layout.last.type, layout.last.layout.gap, layout.last.layout.id, layout.last.grp.length],
    look: [look.r.ok, look.r.did, look.doc.artboard.background],
    unknownLook: unknownLook.r.reason
}));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('glass', 20, 'multiply'), $got['glass']);
	pg_assert_same(array('gradient', false, 2), $got['gradBox'], 'a gradient fill drops the glass');
	pg_assert_same(array('color' => 'rgba(0,0,0,0.5)', 'blur' => 0.2, 'dx' => 0, 'dy' => 0.1), $got['shadow'], 'a text\'s shadow in parts of its size');
	pg_assert_same(array(false, 2), $got['echo'], 'one text effect at a time');
	pg_assert_same(array('linear', 90, 1, 'grain'), $got['textLooks']);
	pg_assert_same(array('duotone', array('#111111', '#eeeeee')), $got['duo']);
	pg_assert_same('nofit', $got['noArc'], 'a look the kind does not take is not shown as done');
	pg_assert_same(array('blobs', 'grain'), $got['ground']);
	pg_assert_same(array('#000000', false, true), $got['flat'], 'a flat colour drops the gradient, the texture stays');
	pg_assert_same(array(true, 'frame', 'phone', '#ff0000', 200, 10, 20, 'Phone'), $got['device']);
	pg_assert_same(array(true, 7, 'frame', 20, 'bento-quad', 1), $got['layout'], 'four frames in one group');
	pg_assert_same(array(true, 'look', '#12131a'), $got['look'], 'the night look\'s ground');
	pg_assert_same('nofit', $got['unknownLook']);
}

// A stop's opacity and a radial gradient's centre: kept as given, refused
// outside 0-1, left out where they change nothing.
function test_canvas_look_fields_see_through_gradient()
{
	$stops = array(array('at' => 0, 'color' => '#ffffff', 'alpha' => 0.6), array('at' => 1, 'color' => '#ffffff', 'alpha' => 0));
	$got = ws_canvas_look_value('gradient', array('kind' => 'radial', 'cx' => 0.3, 'cy' => 0.2, 'stops' => $stops));

	pg_assert_true($got['ok'], $got['error']);
	pg_assert_same($stops, $got['value']['stops']);
	pg_assert_same(array(0.3, 0.2), array($got['value']['cx'], $got['value']['cy']));

	$one = ws_canvas_look_value('gradient', array('kind' => 'radial', 'cy' => 0, 'stops' => $stops))['value'];
	pg_assert_same(array(0.5, 0), array($one['cx'], $one['cy']), 'one side given: the other is the middle');

	$opaque = array(array('at' => 0, 'color' => '#ffffff'), array('at' => 1, 'color' => '#000000'));
	$plain = ws_canvas_look_value('gradient', array('kind' => 'radial', 'cx' => 0.5, 'cy' => 0.5, 'stops' => array(array('at' => 0, 'color' => '#ffffff', 'alpha' => 1), $opaque[1])))['value'];
	pg_assert_same($opaque, $plain['stops'], 'an opaque stop has no field');
	pg_assert_true(!isset($plain['cx']) && !isset($plain['cy']), 'the middle has no field');

	$ground = ws_canvas_look_value('gradient', array('kind' => 'radial', 'cx' => 1, 'stops' => $stops), true);
	pg_assert_true($ground['ok'], 'a ground takes both');

	foreach (array(
		array('stops' => array(array('at' => 0, 'color' => '#ffffff', 'alpha' => 1.2), $opaque[1])),
		array('stops' => array(array('at' => 0, 'color' => '#ffffff', 'alpha' => '0.5'), $opaque[1])),
		array('kind' => 'radial', 'cx' => -0.1, 'stops' => $opaque),
		array('kind' => 'radial', 'cy' => '0.2', 'stops' => $opaque),
		array('kind' => 'linear', 'cx' => 0.2, 'stops' => $opaque),
	) as $bad) {
		$got = ws_canvas_look_value('gradient', $bad);
		pg_assert_true(!$got['ok'] && ($got['error'] !== ''), json_encode($bad));
	}

	pg_assert_contains('alpha', ws_canvas_look_text());
	pg_assert_contains('cx', ws_canvas_look_text());
}

// Soft edge and inner light: ranges, what takes one away, which kinds take
// them, and the layer's own fields.
function test_canvas_look_fields_soft_edge_and_inner_light()
{
	$value = function ($key, $given) {
		return ws_canvas_look_value($key, $given);
	};

	pg_assert_same(40, $value('soft', 40)['value']);
	pg_assert_same(3, $value('soft', 2.6)['value'], 'a whole number');
	pg_assert_same(array('light' => 45, 'shade' => 30, 'size' => 40, 'angle' => 225), $value('inner', array())['value'], 'an empty one is the slight one');
	pg_assert_same(array('light' => 80, 'shade' => 0, 'size' => 40, 'angle' => 0), $value('inner', array('light' => 80, 'shade' => 0, 'angle' => 0))['value']);

	foreach (array(array('soft', 0), array('soft', null), array('soft', 'none'), array('inner', null), array('inner', 'none')) as $off) {
		$got = $value($off[0], $off[1]);
		pg_assert_true($got['ok'] && ($got['value'] === null), 'none: ' . json_encode($off));
	}

	foreach (array(
		array('soft', 101), array('soft', -1), array('soft', '20'), array('soft', array('blur' => 4)),
		array('inner', array('light' => 101)), array('inner', array('light' => 0, 'shade' => 0)), array('inner', array('size' => 0)),
		array('inner', array('angle' => 360)), array('inner', array('color' => '#ffffff')), array('inner', 0.48), array('inner', 'strong'),
	) as $bad) {
		$got = $value($bad[0], $bad[1]);
		pg_assert_true(!$got['ok'], json_encode($bad));
		pg_assert_contains('"' . $bad[0] . '"', $got['error']);
	}

	foreach (array('text', 'rect', 'star', 'line', 'path', 'svg', 'sticker', 'glyph', 'image', 'frame') as $kind) {
		pg_assert_same(array(), array_values(array_diff(array('soft', 'inner'), ws_canvas_look_kind_keys($kind))), $kind);
	}

	pg_assert_false(ws_canvas_look_fields(array('soft' => 4), 'data')['ok'], 'a table takes neither');

	$star = ws_canvas_look_patch(array('type' => 'star', 'inner' => 0.4), array('soft' => 20, 'inner' => $value('inner', array())['value']));
	pg_assert_same(array(0.4, 20, 225), array($star['inner'], $star['soft'], $star['innerLight']['angle']), 'the depth of a star\'s points stays');
	pg_assert_same(array('type' => 'star', 'inner' => 0.4), ws_canvas_look_patch($star, array('soft' => null, 'inner' => null)));

	foreach (array('soft 0-100', 'inner {light, shade 0-100, size 1-100, angle 0-359') as $words) {
		pg_assert_contains($words, ws_canvas_look_text());
		pg_assert_contains($words, ws_canvas_guide_looks_text());
	}
}

// The editor writes the two as the server does, with the same defaults.
function test_canvas_look_fields_soft_edge_and_inner_light_browser()
{
	$got = canvas_look_fields_node(<<<'JS'
var doc = M.newDocument({ blank: { width: 100, height: 100, background: '#ffffff' } });
doc.layers = [{ id: 'l1', type: 'star', x: 0, y: 0, w: 50, h: 50, rot: 0, color: '#123456', fill: 'solid', stroke: 0, points: 5, inner: 0.4 }];
var make = { name: function (l) { return l.name || l.type; } }, request = { scope: 'canvas', sel: [] };
var on = M.clone(doc), r = M.assistApply(on, { op: 'style', layer: 'l1', soft: 20, inner: {} }, request, make), off = M.clone(on);
M.assistApply(off, { op: 'style', layer: 'l1', soft: null, inner: null }, request, make);
console.log(JSON.stringify({ ok: r.ok, soft: on.layers[0].soft, innerLight: on.layers[0].innerLight, inner: on.layers[0].inner, same: JSON.stringify(off.layers) === JSON.stringify(doc.layers) }));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_true(!isset($got['error']), $got['error'] ?? '');
	pg_assert_same(array(true, 20, 0.4, true), array($got['ok'], $got['soft'], $got['inner'], $got['same']));
	pg_assert_same(ws_canvas_look_value('inner', array())['value'], $got['innerLight'], 'one set of defaults');
}
