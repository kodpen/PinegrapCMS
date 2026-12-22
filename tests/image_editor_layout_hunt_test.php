<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's layout grids and copied style used with
 * its other tools, the model run under Node: a laid group turned as one, a
 * small one with its sliders moved up and back, one with a locked frame,
 * and a line or an open path given a filled shape's style.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/image_editor_layout_test.php';

// A laid group turned as one keeps its size when it is laid again: upright,
// about the same middle.
function test_image_editor_layout_hunt_turned()
{
	$r = image_editor_layout_node(
		'var grid = { id: "bento-feature", kind: "bento", cells: [[0, 0, 0.6, 1], [0.6, 0, 0.4, 0.5], [0.6, 0.5, 0.4, 0.5]] };'
		. 'var f = M.layoutFrames(grid, { x: 0, y: 0, w: 1000, h: 500 }, { gap: 40, radius: 20, margin: 40 }, 500, "g1"), out = {};'
		. 'f.forEach(function (l, i) { l.id = "l" + i; });'
		. '[90, 37, -120].forEach(function (deg) {'
		. 'var a = deg * Math.PI / 180, turned = f.map(function (l) { var c = M.clone(l), x = l.x + l.w / 2 - 500, y = l.y + l.h / 2 - 250;'
		. 'c.x = 500 + x * Math.cos(a) - y * Math.sin(a) - l.w / 2; c.y = 250 + x * Math.sin(a) + y * Math.cos(a) - l.h / 2; c.rot = deg; return c; });'
		. 'var g = M.layoutLay(turned, "g1", {}, 500), c = M.layoutChange(turned, "g1", grid, 500);'
		. 'out[deg] = [g, c].map(function (list) { return list.every(function (l, i) { return near(l.x, f[i].x) && near(l.y, f[i].y) && near(l.w, f[i].w) && near(l.h, f[i].h) && !l.rot; }); }); });'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');

	foreach (array(90, 37, -120) as $deg) {
		pg_assert_same(array(true, true), $r[$deg], 'turned by ' . $deg . ', laid again and changed: the same frames, upright');
	}
}

// A margin or a gap larger than a small group has room for is held to what
// it draws, so moving the slider back gives the group it was.
function test_image_editor_layout_hunt_small()
{
	$r = image_editor_layout_node(
		'var grid = { id: "bento-feature", kind: "bento", cells: [[0, 0, 0.6, 1], [0.6, 0, 0.4, 0.5], [0.6, 0.5, 0.4, 0.5]] };'
		. 'var f = M.layoutFrames(grid, { x: 10, y: 20, w: 150, h: 100 }, { gap: 16, radius: 24, margin: 40 }, 800, "g1"), out = {};'
		. 'var same = function (g) { return g.every(function (l, i) { return Math.abs(l.x - f[i].x) < 1 && Math.abs(l.y - f[i].y) < 1 && Math.abs(l.w - f[i].w) < 1 && Math.abs(l.h - f[i].h) < 1; }); };'
		. 'var m = M.layoutLay(f, "g1", { margin: 200 }, 800), g = M.layoutLay(f, "g1", { gap: 100 }, 800);'
		. 'out.margin = same(M.layoutLay(m, "g1", { margin: 40 }, 800)); out.gap = same(M.layoutLay(g, "g1", { gap: 16 }, 800));'
		. 'out.seen = [m, g].map(function (list) { return list.every(function (l) { return l.w >= 1 && l.h >= 1; }); });'
		. 'out.held = [M.layoutOf(m, "g1").margin < 200, M.layoutOf(m, "g1").gap, M.layoutOf(g, "g1").gap < 100, M.layoutOf(g, "g1").margin];'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['margin'], 'the margin up and back gives the same frames');
	pg_assert_true($r['gap'], 'the gap up and back too');
	pg_assert_same(array(true, true), $r['seen'], 'every frame stays to be seen');
	pg_assert_same(array(true, 16, true, 40), $r['held'], 'only the slider that was moved is held');
}

// A group with a locked frame is not laid again, as it has no corners to
// drag.
function test_image_editor_layout_hunt_locked()
{
	$r = image_editor_layout_node(
		'var grid = { id: "bento-feature", kind: "bento", cells: [[0, 0, 0.6, 1], [0.6, 0, 0.4, 0.5], [0.6, 0.5, 0.4, 0.5]] };'
		. 'var f = M.layoutFrames(grid, { x: 0, y: 0, w: 1000, h: 500 }, { gap: 40, radius: 20, margin: 40 }, 500, "g1");'
		. 'f.forEach(function (l, i) { l.id = "l" + i; }); var ids = ["l0", "l1", "l2"], out = { free: M.layoutPicked(f, ids) };'
		. 'f[1].locked = true; out.locked = M.layoutPicked(f, ids); f[1].locked = false; out.again = M.layoutPicked(f, ids);'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('free' => 'g1', 'locked' => '', 'again' => 'g1'), $r, 'the Layout part shows while no frame is locked');
}

// A filled shape's zero stroke does not empty a line, an arrow or an open
// path; a closed shape takes it, and a line takes any other stroke.
function test_image_editor_style_hunt_line()
{
	$r = image_editor_layout_node(
		'var st = { family: "shape", color: "#ff0000", stroke: 0, fill: "solid" }, thick = Object.assign({}, st, { stroke: 9 });'
		. 'var line = { type: "line", x: 0, y: 0, w: 200, h: 6, stroke: 6, color: "#000000" }, open = { type: "path", d: "M0 0L10 10", vw: 10, vh: 10, open: true, x: 0, y: 0, w: 100, h: 100, stroke: 4, color: "#000000" };'
		. 'var rect = { type: "rect", x: 0, y: 0, w: 100, h: 100, stroke: 4, color: "#000000", fill: "none" };'
		. 'console.log(JSON.stringify({ line: [M.styleOnto(line, st).stroke, M.styleOnto(line, st).color, M.styleOnto(line, thick).stroke], arrow: M.styleOnto(Object.assign({}, line, { type: "arrow" }), st).stroke,'
		. 'open: M.styleOnto(open, st).stroke, rect: M.styleOnto(rect, st).stroke }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(6, '#ff0000', 9), $r['line'], 'a line keeps its stroke, takes the colour');
	pg_assert_same(6, $r['arrow'], 'an arrow too');
	pg_assert_same(4, $r['open'], 'an open path too');
	pg_assert_same(0, $r['rect'], 'a box takes the zero');
}
