<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a locked clip in the Artifact Canvas (run under Node): its
 * Clip tab's sliders, speeds and mute are off as its Effects are, and a
 * drag of its bar or grips on the tracks selects it without moving or
 * trimming it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/image_editor_detach_place_test.php';

// The Clip tab of a locked clip: every slider, speed and the mute off;
// an unlocked clip's on.
function test_image_editor_clip_locked_panel()
{
	$r = image_editor_groups_fx_node(
		image_editor_detach_place_dom()
		. 'window.location = { origin: "" }; window.matchMedia = function () { return { matches: false }; };' . "\n"
		. 'var e = clipEditor([C("a", { locked: true }), C("b", { start: 4000 })]), out = {};' . "\n"
		. 'e.importApi = function () { return false; }; e.tracksShown = function () { return false; };' . "\n"
		. 'function offs(l) { var b = N("div"); e.clipPanel(b, l, true); var speeds = find(b, "pgie-clipspeeds")[0]; return { ranges: find(b, "pgie-trackin").map(function (n) { return n.getAttribute("disabled") !== null; }), speeds: [speeds.getAttribute("disabled") !== null], mute: !!find(b, "pgie-sndmute")[0].disabled }; }' . "\n"
		. 'out.locked = offs(e.doc.layers[0]); out.open = offs(e.doc.layers[1]);' . "\n"
		. 'console.log(JSON.stringify(out));',
		true,
		array('_artboard', '_sound', '_video', '_clip')
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true(count($r['locked']['ranges']) >= 5, 'source in, out, start, corners and volume');
	pg_assert_same(array(), array_values(array_filter($r['locked']['ranges'], function ($off) { return !$off; })), 'a locked clip: every slider off');
	pg_assert_same(array(), array_values(array_filter($r['locked']['speeds'], function ($off) { return !$off; })), 'a locked clip: every speed off');
	pg_assert_true($r['locked']['mute'], 'a locked clip: the mute off');
	pg_assert_same(array(), array_values(array_filter($r['open']['ranges'])), 'an unlocked clip: every slider on');
	pg_assert_false($r['open']['mute'], 'an unlocked clip: the mute on');
}

// A drag on a locked clip's bar selects it and changes nothing: no undo
// step, the start and the source in as they were; an unlocked clip moves.
function test_image_editor_clip_locked_drag()
{
	$r = image_editor_groups_fx_node(
		image_editor_detach_place_dom()
		. 'window.location = { origin: "" };' . "\n"
		. 'var e = clipEditor([C("a", { locked: true, from: 1000, to: 4000 }), C("b", { from: 0, to: 2000, start: 6000, row: "b" })]), out = {};' . "\n"
		. 'e.motionEnd = function () { return 10000; }; e.clipsUpdate = e.clipDraw = none; document.removeEventListener = none;' . "\n"
		. 'function drag(l, grip) { var bar = N("span"), lane = N("div"), bars = {}; bars[l.id] = N("span"); e.clipDown({ button: 0, pointerId: 1, clientX: 100, preventDefault: none }, l, grip, bar, lane, bars); fire(bar, "pointermove", { clientX: 150 }); fire(bar, "pointerup", { clientX: 150 }); }' . "\n"
		. 'e.hint = N("span"); e.steps = [];' . "\n"
		. 'drag(e.doc.layers[0], "move"); drag(e.doc.layers[0], "start");' . "\n"
		. 'out.locked = [e.doc.layers[0].start, e.doc.layers[0].from, e.steps.length, e.sel];' . "\n"
		. 'drag(e.doc.layers[1], "move"); out.open = [e.doc.layers[1].start > 6000, e.steps.length];' . "\n"
		. 'console.log(JSON.stringify(out));',
		true,
		array('_artboard', '_sound', '_video', '_clip')
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(0, 1000, 0, array('a')), $r['locked'], 'a locked clip: selected, neither moved nor trimmed, no undo step');
	pg_assert_same(array(true, 1), $r['open'], 'an unlocked clip moves in one undo step');
}
