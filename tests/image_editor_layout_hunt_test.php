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
