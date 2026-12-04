<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's clip sound across scenes (run under
 * Node): every scene's clips are heard on the whole timeline, each from
 * where its scene starts, in the play bar and in a saved MP4 or WebM, not
 * only the open scene's.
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

// Three scenes of 4 s, the second open: a clip in each of the first two,
// none in the third. The sounds heard are both clips', the first at 0 s,
// the open one at 4 s; a muted clip in a closed scene stays silent.
function test_image_editor_clip_scenes_sound_every_scene()
{
	$r = image_editor_groups_fx_node(
		image_editor_detach_place_dom()
		. 'window.location = { origin: "" };' . "\n"
		. 'var e = clipEditor([C("b", { src: "/b.mp4", start: 500 })]), out = {};' . "\n"
		. 'e.doc.motion = Object.assign({}, e.doc.motion || {}, { duration: 4000 });' . "\n"
		. 'e.doc.scenes = [{ id: "s1", layers: [C("a", { src: "/a.mp4", start: 1000 }), C("m", { src: "/m.mp4", muted: true })], duration: 4000 }, { id: "s2", layers: [], duration: 4000 }, { id: "s3", layers: [], duration: 4000 }];' . "\n"
		. 'e.doc.scene = "s2";' . "\n"
		. 'e.motionStart = function () { return M.sceneStartAt(this.doc, M.sceneIndex(this.doc)); };' . "\n"
		. 'out.heard = e.soundsMore().map(function (s) { return [s.src, s.start]; }).sort();' . "\n"
		. 'e.doc.scenes = null; e.doc.scene = null; e.motionStart = function () { return 0; };' . "\n"
		. 'out.one = e.soundsMore().map(function (s) { return [s.src, s.start]; });' . "\n"
		. 'console.log(JSON.stringify(out));',
		true,
		array('_artboard', '_sound', '_video', '_clip')
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('/a.mp4', 1000), array('/b.mp4', 4500)), $r['heard'], 'both scenes\' clips, each from its scene\'s start; the muted one silent');
	pg_assert_same(array(array('/b.mp4', 500)), $r['one'], 'without scenes: the document\'s clips as before');
}

// The play bar in a closed scene: the stage shows that scene's layers, so
// its clip asks for the frame of the scene's own time (1.5 s into the
// second scene, its clip from 0.5 s: 1 s of source) and its node is shown;
// in the open scene the open scene's clips as before.
function test_image_editor_clip_scenes_stage_closed_scene()
{
	$r = image_editor_groups_fx_node(
		image_editor_detach_place_dom()
		. 'window.location = { origin: "" };' . "\n"
		. 'var e = clipEditor([C("a", { src: "/a.mp4" })]), out = {}, drawn = [];' . "\n"
		. 'e.doc.motion = Object.assign({}, e.doc.motion || {}, { duration: 4000 });' . "\n"
		. 'e.doc.scenes = [{ id: "s1", duration: 4000 }, { id: "s2", layers: [C("b", { src: "/b.mp4", start: 500 })], duration: 4000 }];' . "\n"
		. 'e.doc.scene = "s1";' . "\n"
		. 'e.motionStart = function () { return M.sceneStartAt(this.doc, M.sceneIndex(this.doc)); };' . "\n"
		. 'e.clipDraw = function (l, ms) { drawn.push([l.id, ms]); };' . "\n"
		. 'var node = N("foreignObject"); node.style.visibility = "hidden"; node.firstChild = null; node.removeAttribute = none; e.clipStates.b = { nodes: [node] };' . "\n"
		. 'e.time = 5500; e.clipsUpdate(); out.closed = drawn.slice(); out.shown = node.style.visibility;' . "\n"
		. 'drawn = []; e.time = 1000; e.clipsUpdate(); out.open = drawn.slice();' . "\n"
		. 'console.log(JSON.stringify(out));',
		true,
		array('_artboard', '_sound', '_video', '_clip')
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('b', 1000)), $r['closed'], 'the closed scene\'s clip at its scene\'s own time');
	pg_assert_same('', $r['shown'], 'and its node shown');
	pg_assert_same(array(array('a', 1000)), $r['open'], 'in the open scene its clips as before');
}

// A scene transition draws the scene leaving at its very end (the scenes
// part's renderFrame()): a clip running to the end shows its last frame
// there instead of nothing; one that ended before stays empty, and inside
// the scene each clip's own frame is asked as before.
function test_image_editor_clip_scenes_last_moment()
{
	$r = image_editor_groups_fx_node(
		image_editor_detach_place_dom()
		. 'window.location = { origin: "" };' . "\n"
		. 'var e = clipEditor([C("a", { src: "/a.mp4", from: 0, to: 4000 }), C("b", { src: "/b.mp4", from: 0, to: 2000 })]), out = {};' . "\n"
		. 'e.doc.motion = Object.assign({}, e.doc.motion || {}, { duration: 4000 });' . "\n"
		. 'var fake = { frameAt: function (ms) { return Promise.resolve({ ms: ms, close: none }); } };' . "\n"
		. 'e.clipFrameSource = function () { return { source: Promise.resolve(fake), queue: Promise.resolve() }; };' . "\n"
		. 'function got(t) { return e.clipFramesAt(t).then(function (f) { var o = {}; Object.keys(f).sort().forEach(function (k) { o[k] = f[k] ? f[k].ms : null; }); return o; }); }' . "\n"
		. 'got(4000).then(function (end) { out.end = end; return got(1000); }).then(function (mid) { out.mid = mid; console.log(JSON.stringify(out)); });',
		true,
		array('_artboard', '_sound', '_video', '_clip')
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('a' => 3999, 'b' => null), $r['end'], 'at the scene\'s end: the clip running to it holds its last frame, the other none');
	pg_assert_same(array('a' => 1000, 'b' => 1000), $r['mid'], 'inside the scene: each clip\'s own frame');
}
