<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a press on the Artifact Canvas while the playhead stands between
 * two keys (keyHit() through pressHit() and M.hitLayer()'s moment): the
 * layer drawn there then is taken, a clipping mask counted where it stands
 * at that moment. Run under Node; skipped where there is none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/image_editor_select_press_test.php';

// Runs $script on an editor under Node: P(id, x, y, w, h, more) a picture,
// R(...) a filled rectangle, keys(list) an anim of [t, x, y, scale, rot]
// keys that run evenly, on(layers, time) an Animate editor with the playhead
// at time (null: at rest), hits(e, points, pointer) the ids a press takes.
function image_editor_key_press_node($script)
{
	$r = image_editor_select_press_node(
		'function P(id, x, y, w, h, more) { return Object.assign(picture(id, x, y, w, h), more); }' . "\n"
		. 'function R(id, x, y, w, h, more) { return Object.assign({ id: id, type: "rect", x: x, y: y, w: w, h: h, rot: 0, opacity: 1, fill: "solid", color: "#000000", stroke: 2 }, more); }' . "\n"
		. 'function keys(list) { return { keys: list.map(function (k) { return { t: k[0], x: k[1] || 0, y: k[2] || 0, scale: (k[3] === undefined) ? 1 : k[3], rot: k[4] || 0, opacity: 1, ease: "linear" }; }) }; }' . "\n"
		. 'function clip(list, gid) { return M.clipMake(list, list.map(function (l) { return l.id; }), gid); }' . "\n"
		. 'function on(layers, time) { var e = fake("motion"); e.doc.layers = layers; e.time = time; return e; }' . "\n"
		. 'function hits(e, points, pointer) { return points.map(function (p) { var h = e.keyHit(p, 0, pointer || "mouse"); return h ? h.id : null; }); }' . "\n"
		. 'var out = {};' . "\n"
		. $script . "\n"
		. 'console.log(JSON.stringify(out));',
		true
	);

	if ($r !== null) {
		pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	}

	return (($r === null) || isset($r['error'])) ? null : $r;
}

// A clipping group carried by its keys over a wide layer: half way the
// press takes the clipped picture inside the moved mask only, the layer
// below everywhere the mask hides it, and never the mask itself.
function test_image_editor_key_press_group_mask()
{
	$r = image_editor_key_press_node(
		'var g = clip([P("pic", 0, 0, 100, 100), R("mask", 40, 40, 20, 20)], "g1"); g = M.groupFxSet(g, "g1", { keys: keys([[0], [2000, 80]]).keys });' . "\n"
		. 'var layers = [P("below", 0, 0, 200, 100)].concat(g), points = [[90, 50], [50, 50], [90, 20]];' . "\n"
		. 'out.half = hits(on(layers, 1000), points); out.pen = hits(on(layers, 1000), points, "pen"); out.touch = hits(on(layers, 1000), points, "touch");' . "\n"
		. 'out.start = hits(on(layers, 0), [[50, 50], [90, 50]]);' . "\n"
		. 'var e = on(layers, 1000); press(e, 50, 50); out.press = [e.sel, e.time];' . "\n"
		. 'e = on(layers, 1000); e.sel = ["pic"]; out.reach = hits(e, [[90, 65], [98, 50]], "touch");'
	);

	if ($r === null) {
		return;
	}

	foreach (array('half', 'pen', 'touch') as $k) {
		pg_assert_same(array('pic', 'below', 'below'), $r[$k], $k . ': the picture inside the moved mask, else the layer below');
	}

	pg_assert_same(array('pic', 'below'), $r['start'], 'the playhead at 0: the mask at its first key');
	pg_assert_same(array(array('below'), 1000), $r['press'], 'a press selects the layer seen, the playhead stays');
	pg_assert_same(array('below', 'pic'), $r['reach'], 'a selected picture is not reached past its mask');
}

// A mask with keys of its own that turns and grows, a picture sliding under
// a mask that stands still, and one mask inside another.
function test_image_editor_key_press_own_keys_nested()
{
	$r = image_editor_key_press_node(
		'var below = P("below", 0, 0, 200, 100);' . "\n"
		. 'var own = [below].concat(clip([P("pic", 0, 0, 200, 100), R("mask", 40, 45, 40, 10, { anim: keys([[0], [2000, 80, 0, 3, 180]]) })], "g1"));' . "\n"
		. 'out.own = hits(on(own, 1000), [[100, 50], [100, 85], [130, 50], [60, 50]]);' . "\n"
		. 'var slide = [below].concat(clip([P("pic", 0, 0, 40, 100, { anim: keys([[0], [2000, 160]]) }), R("mask", 80, 0, 20, 100)], "g1"));' . "\n"
		. 'out.slide = hits(on(slide, 1000), [[90, 50], [110, 50]]);' . "\n"
		. 'var inner = clip([P("pic", 0, 0, 200, 100), R("in", 20, 20, 60, 60, { anim: keys([[0], [2000, 40]]) })], "g1");' . "\n"
		. 'var both = [below].concat(clip(inner.concat([R("out", 60, 0, 60, 100, { anim: keys([[0], [2000, 40]]) })]), "g2"));' . "\n"
		. 'out.nested = hits(on(both, 1000), [[90, 50], [60, 50], [120, 50], [90, 10]]);' . "\n"
		. 'var none = [below].concat(clip([P("pic", 0, 0, 200, 100), R("mask", 40, 40, 20, 20, { anim: keys([[0], [1000, 0, 0, 0], [2000]]) })], "g1"));' . "\n"
		. 'out.none = hits(on(none, 1000), [[57, 50]]);'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('pic', 'pic', 'below', 'below'), $r['own'], 'the mask upright and twice as large half way');
	pg_assert_same(array('pic', 'below'), $r['slide'], 'the picture passes under the still mask');
	pg_assert_same(array('pic', 'below', 'below', 'below'), $r['nested'], 'only inside both masks');
	pg_assert_same(array('below'), $r['none'], 'a mask shrunk to its smallest hides what it showed');
}

// Hidden and locked layers, and an adjusted area, leave the press to the
// layer below, as at rest; a shape without a fill is taken on its line, or
// inside it where nothing else lies.
function test_image_editor_key_press_same_test_as_rest()
{
	$r = image_editor_key_press_node(
		'var move = keys([[0], [2000, 40]]), below = P("below", 0, 0, 100, 100), at = [[70, 50]];' . "\n"
		. '["hidden", "locked"].forEach(function (k) { var o = { anim: move }; o[k] = true; out[k] = hits(on([below, P("top", 40, 40, 20, 20, o)], 1000), at); });' . "\n"
		. 'var ring = R("ring", 40, 20, 40, 40, { fill: "none", anim: move });' . "\n"
		. 'out.ring = [hits(on([below, ring], 1000), [[80, 40], [63, 40]]), hits(on([ring], 1000), [[80, 40], [50, 40]])];' . "\n"
		. 'var line = R("line", 20, 60, 40, 2, { type: "line", anim: move }); out.line = hits(on([below, line], 1000), [[70, 61], [70, 70]]);' . "\n"
		. 'var e = on([below, ring], 1000); e.sel = ["ring"]; out.handle = [e.keyHit([61, 21], 10), e.keyHit([80, 40], 10)].map(function (h) { return h ? h.id : null; });' . "\n"
		. 'var layers = [below, ring], e = on(layers, null); e.tool = "select"; press(e, 60, 40); out.rest = e.sel;'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('below'), $r['hidden'], 'a hidden layer');
	pg_assert_same(array('below'), $r['locked'], 'a locked layer');
	pg_assert_same(array(array('below', 'ring'), array('ring', null)), $r['ring'], 'a shape without a fill, moved 20 px');
	pg_assert_same(array('line', 'below'), $r['line'], 'a thin line with the mouse');
	pg_assert_same(array('below', 'below'), $r['handle'], 'a handle press asks for 10 px inside the box');
	pg_assert_same(array('below'), $r['rest'], 'the same press at rest');
}
