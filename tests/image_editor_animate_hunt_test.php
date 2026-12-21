<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Animate tool as a person uses it (run under Node): Follow
 * with a group picked keys the group, Record takes a finger's press near a
 * small armed layer's edge, and Record and Follow are never armed at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/image_editor_group_record_test.php';

// The editor with the record and follow parts, a run of Follow as
// followStart() leaves it (f), a clip as wide as the document.
function image_editor_animate_hunt_node($script)
{
	return image_editor_groups_fx_node(
		image_editor_group_record_dom()
		. 'function V() { return { id: "v", type: "video", x: 0, y: 0, w: 200, h: 100, width: 200, height: 100, rot: 0, src: 1 }; }' . "\n"
		. 'function run(e, l, points) { return { phase: "running", id: l.id, clip: V(), start: M.clone(l), before: M.clone(e.doc), end: 5000, from: 0, to: 5000, size: { k: 1, small: false }, points: points, times: [], next: 0, stats: { started: 0 }, px: 1 }; }' . "\n"
		. $script,
		true,
		array('_record', '_follow')
	);
}

// Follow with a group picked: the run keys the group (one motion for every
// member, one undo step) and the members stay picked. Before, the group's
// id named no layer, so the whole run was thrown away without a word.
function test_image_editor_animate_hunt_follow_group()
{
	$r = image_editor_animate_hunt_node(
		'var e = anim(fake([V(), L("a", ["g1"], 0), L("b", ["g1"], 3)])), out = {}, l, f;' . "\n"
		. 'e.time = 0; e.sel = ["a", "b"]; e.showMessage = none; l = e.followLayer(); out.target = l ? l.id : null;' . "\n"
		. 'f = run(e, l, [{ t: 0, x: 50, y: 50 }, { t: 1000, x: 60, y: 50 }, { t: 2000, x: 70, y: 50 }]); e.follow = f;' . "\n"
		. 'e.followShow(f); out.live = M.groupFx(e.doc.layers, "g1").keys.length;' . "\n"
		. 'e.followFinish(f, null);' . "\n"
		. 'out.keys = M.groupFx(e.doc.layers, "g1").keys.map(function (k) { return [k.t, near(k.x)]; });' . "\n"
		. 'out.own = e.doc.layers.map(function (x) { return !!(x.anim && x.anim.keys); });' . "\n"
		. 'out.pushed = e.pushed; out.sel = e.sel.slice();' . "\n"
		. 'e.doc.layers[0].grp = ["g2"]; e.doc.layers[1].grp = ["g2"]; e.sel = ["v", "a"]; out.withClip = e.followLayer() ? e.followLayer().id : null;' . "\n"
		. 'e.sel = ["a"]; e.doc.layers[1].grp = null; out.alone = e.followLayer() ? e.followLayer().id : null;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('group:g1', $r['target'], 'a picked group is what Follow moves, as Record');
	pg_assert_true($r['live'] > 0, 'the group moves on the stage while Follow runs');
	pg_assert_same(array(array(0, 0), array(2000, 20)), $r['keys'], 'the run keys the group');
	pg_assert_same(array(false, false, false), $r['own'], 'no keys on the members or the clip');
	pg_assert_same(1, $r['pushed'], 'one undo step');
	pg_assert_same(array('a', 'b'), $r['sel'], 'the group stays picked');
	pg_assert_same(null, $r['withClip'], 'a group holding the clip is not offered: the clip would move with it');
	pg_assert_same('a', $r['alone'], 'a single layer still follows');
}

// Record armed on a small layer: a finger pressed just outside its box,
// inside the reach a key drag takes (keyHit() with the pointer, #10500),
// starts the take. Before, Record asked for a press 4 px inside the box
// whatever the pointer, so the press fell through to a key drag.
function test_image_editor_animate_hunt_record_touch_reach()
{
	$r = image_editor_animate_hunt_node(
		'var e = anim(fake([L("a", null, 0), L("c", null, 8)])), out = {}, p;' . "\n"
		. 'e.time = 1000; e.sel = ["c"]; e.recArm();' . "\n"
		. 'p = ev(93, 15, null, { pointerType: "mouse" }); out.mouse = e.recDown(p);' . "\n"
		. 'p = ev(93, 15, null, { pointerType: "touch" }); out.touch = e.recDown(p); out.id = e.recording ? e.recording.id : null;' . "\n"
		. 'e.recCancel(); e.recArm(); p = ev(85, 15, null, { pointerType: "mouse" }); out.inside = e.recDown(p);' . "\n"
		. 'e.recCancel(); e.recArm(); p = ev(140, 15, null, { pointerType: "touch" }); out.far = e.recDown(p);' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_false($r['mouse'], 'a mouse 3 px outside the box does not start the take');
	pg_assert_true($r['touch'], 'a finger within reach of the armed layer starts the take');
	pg_assert_same('c', $r['id'], 'the armed layer is the one recorded');
	pg_assert_true($r['inside'], 'a mouse inside the box still starts it');
	pg_assert_false($r['far'], 'a finger far from the layer does not');
}

// Record pressed while Follow is armed or running ends Follow first (the
// document as it was), as Follow's own arming ends Record. Before, both
// stayed armed: the next press drew Follow's box and both pills showed.
function test_image_editor_animate_hunt_record_ends_follow()
{
	$r = image_editor_animate_hunt_node(
		'var e = anim(fake([V(), L("a", null, 0)])), out = {}, l, f;' . "\n"
		. 'e.time = 0; e.sel = ["a"];' . "\n"
		. 'e.follow = { phase: "armed" }; e.recArm(); out.armed = [e.recArmed, !!e.follow];' . "\n"
		. 'e.recDisarm(); l = e.layer("a"); f = run(e, l, [{ t: 0, x: 50, y: 50 }, { t: 1000, x: 60, y: 50 }]); e.follow = f; e.followShow(f);' . "\n"
		. 'out.moving = !!(e.layer("a").anim && e.layer("a").anim.keys);' . "\n"
		. 'e.recToggle(); out.running = [e.recArmed, !!e.follow, !!(e.layer("a").anim && e.layer("a").anim.keys), e.pushed];' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(true, false), $r['armed'], 'Record armed ends an armed Follow');
	pg_assert_true($r['moving'], 'the run shows its keys while it runs');
	pg_assert_same(array(true, false, false, 0), $r['running'], 'Record ends a running Follow: its keys go, no undo step');
}
