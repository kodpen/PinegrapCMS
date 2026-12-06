<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a canvas holding the most sounds (run under Node): Split the
 * sound and Duplicate add a sound, so with 20 they are off and change
 * nothing; the last sound never drops out of the list.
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

// 20 sounds of 4 s each, the playhead inside the first: Split and
// Duplicate leave the 20 as they were, no undo step, and their tiles are
// off; with 19 both work.
function test_image_editor_sound_full_split_duplicate()
{
	$r = image_editor_groups_fx_node(
		image_editor_detach_place_dom()
		. 'window.location = { origin: "" }; window.matchMedia = function () { return { matches: false }; };' . "\n"
		. 'function S(i) { return { id: "s" + i, src: "/a" + i + ".mp3", name: "a" + i + ".mp3", length: 8000, start: 0, from: 0, to: 4000, volume: 1, fadeIn: 0, fadeOut: 0, muted: false }; }' . "\n"
		. 'var e = clipEditor([]), out = {}, all = [];' . "\n"
		. 'for (var i = 1; i <= M.SOUND_MAX; i++) { all.push(S(i)); }' . "\n"
		. 'e.doc.sounds = all; e.time = 2000; e.steps = [];' . "\n"
		. 'function tiles() { var b = N("div"); e.soundPanel(b, e.sounds()[0]); return find(b, "pgie-sndtiles")[0].kids.map(function (n) { return !!n.disabled; }); }' . "\n"
		. 'out.fullTiles = tiles();' . "\n"
		. 'e.soundSplit(e.sounds()[0]); e.soundDuplicate(e.sounds()[0]);' . "\n"
		. 'out.full = [e.sounds().length, e.sounds()[e.sounds().length - 1].id, (e.doc.sounds || []).length, e.steps.length];' . "\n"
		. 'e.doc.sounds = all.slice(0, M.SOUND_MAX - 1); e.steps = [];' . "\n"
		. 'out.roomTiles = tiles();' . "\n"
		. 'e.soundSplit(e.sounds()[0]); out.room = [e.sounds().length, e.steps.length];' . "\n"
		. 'console.log(JSON.stringify(out));',
		true,
		array('_artboard', '_sound')
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(true, true, false), $r['fullTiles'], 'with 20 sounds: Split and Duplicate off, Delete on');
	pg_assert_same(array(20, 's20', 20, 0), $r['full'], 'nothing added, the last sound still there, no undo step');
	pg_assert_same(array(false, false, false), $r['roomTiles'], 'with 19: all three on');
	pg_assert_same(array(20, 1), $r['room'], 'Split makes the twentieth in one undo step');
}
