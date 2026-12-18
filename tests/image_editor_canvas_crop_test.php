<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Crop on a canvas: which layers it takes, the crop numbers (a
 * picture layer turned into a rectangle frame showing the box, the photo
 * staying where it was, turned or not), the whole photo a picture layer
 * again, the zoom limit, the same numbers on the stage and on a save, and
 * a layer without crop fields drawing as before (run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_canvas_crop_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiecrop');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Rounds every number of a decoded answer to $places; -0 is 0.
function image_editor_canvas_crop_round($v, $places = 3)
{
	if (is_array($v)) {
		return array_map(function ($x) use ($places) {
			return image_editor_canvas_crop_round($x, $places);
		}, $v);
	}

	if (!is_int($v) && !is_float($v)) {
		return $v;
	}

	$v = round($v, $places);

	// A whole number compares as the integer the expectation writes.
	return (floor($v) == $v) ? intval($v) : $v;
}

// A picture layer, a filled rectangle frame the crop made, and the layers
// it refuses: a video, an svg layer, an Unsplash photo, a locked or empty
// one, another frame's shape.
function test_image_editor_canvas_crop_refusal()
{
	$r = image_editor_canvas_crop_node(
		'var pic = { type: "image", src: "/a.jpg", x: 0, y: 0, w: 100, h: 50 };' . "\n"
		. 'var rect = M.cropLayer(pic, M.cropPhoto(pic), { x: 10, y: 0, w: 50, h: 50 });' . "\n"
		. 'console.log(JSON.stringify([M.cropRefusal(pic), M.cropRefusal(rect), M.cropRefusal({ type: "video" }), M.cropRefusal({ type: "svg" }),'
		. ' M.cropRefusal({ type: "image", src: "https://images.unsplash.com/x", credit: { source: "unsplash" } }), M.cropRefusal({ type: "image", locked: true }),'
		. ' M.cropRefusal(null), M.cropRefusal({ type: "text" }), M.cropRefusal(Object.assign({}, rect, { shape: "circle" })), M.cropRefusal(M.frameClear(rect)),'
		. ' M.cropRefusal({ type: "image", src: "/o.jpg", credit: { source: "openverse" } })]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('', '', 'video', 'svg', 'unsplash', 'none', 'none', 'none', 'none', 'none', ''), $r, 'a picture and the crop\'s frame are cropped; the line names a video, an svg layer and an Unsplash photo');
}

// Apply makes a rectangle frame whose box is the crop box and whose photo
// stays where the picture was: frameFit() of the frame is the picture's
// box; the picture's size is kept as pw, ph; the other fields are carried;
// cropping the frame again starts from the whole photo and its box.
function test_image_editor_canvas_crop_numbers()
{
	$r = image_editor_canvas_crop_node(
		'var pic = { id: "l1", type: "image", src: "/a.jpg", fileId: 7, alt: "A", credit: { source: "openverse", title: "T" }, name: "Photo", x: 100, y: 50, w: 400, h: 200, rot: 0, opacity: 0.8, anim: { in: { kind: "fade" } } };' . "\n"
		. 'var photo = M.cropPhoto(pic), box = { x: 100, y: 20, w: 150, h: 100 }, f = M.cropLayer(pic, photo, box, { w: 1600, h: 800 });' . "\n"
		. 'var again = M.cropPhoto(f);' . "\n"
		. 'var odd = M.cropLayer(pic, photo, box, { w: 1000, h: 800 });' . "\n"
		. 'console.log(JSON.stringify({ photo: photo, f: f, fit: M.frameFit(f), oddFit: M.frameFit(odd), oddSize: [odd.pw, odd.ph], again: again,'
		. ' same: M.cropLayer(pic, photo, photo.box), back: M.cropLayer(f, again, { x: 0, y: 0, w: 400, h: 200 }) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$r = image_editor_canvas_crop_round($r);
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 400, 'h' => 200), $r['photo']['box'], 'a picture layer\'s box is its whole photo');
	pg_assert_same(array('frame', 'rect', 200, 70, 150, 100, 0), array($r['f']['type'], $r['f']['shape'], $r['f']['x'], $r['f']['y'], $r['f']['w'], $r['f']['h'], $r['f']['rot']), 'the frame is the crop box');
	pg_assert_same(array(1600, 800), array($r['f']['pw'], $r['f']['ph']), 'the picture\'s own size is kept');
	pg_assert_same(array('x' => 100, 'y' => 50, 'w' => 400, 'h' => 200), $r['fit'], 'the photo stays where the picture was');
	pg_assert_same(array('x' => 100, 'y' => 50, 'w' => 400, 'h' => 200), $r['oddFit'], 'a stretched picture stays as drawn');
	pg_assert_same(array(400, 200), $r['oddSize'], 'its drawn size is kept when the picture\'s shape differs');
	pg_assert_same(array('l1', '/a.jpg', 7, 'A', 'openverse', 'Photo', 0.8, 'fade'), array($r['f']['id'], $r['f']['src'], $r['f']['fileId'], $r['f']['alt'], $r['f']['credit']['source'], $r['f']['name'], $r['f']['opacity'], $r['f']['anim']['in']['kind']), 'id, picture, file, alt, credit, name, opacity and motion are carried');
	pg_assert_same(array('x' => 100, 'y' => 20, 'w' => 150, 'h' => 100), $r['again']['box'], 'Crop on the frame starts from its box in the whole photo');
	pg_assert_same(array(100, 50, 400, 200), array($r['again']['x'], $r['again']['y'], $r['again']['w'], $r['again']['h']), 'with the whole photo');
	pg_assert_same(array('image', 100, 50, 400, 200), array($r['same']['type'], $r['same']['x'], $r['same']['y'], $r['same']['w'], $r['same']['h']), 'the whole photo leaves a picture layer as it was');
	pg_assert_false(isset($r['same']['zoom']) || isset($r['same']['pw']), 'with no frame fields');
	pg_assert_same(array('image', 100, 50, 400, 200, '/a.jpg'), array($r['back']['type'], $r['back']['x'], $r['back']['y'], $r['back']['w'], $r['back']['h'], $r['back']['src']), 'Reset and Apply on the frame make the picture layer again');
	pg_assert_false(isset($r['back']['shape']) || isset($r['back']['fx']), 'without the frame\'s fields');
}

// A turned picture: the frame turns as the picture did, and every corner
// of the photo stays on the same point of the board.
function test_image_editor_canvas_crop_turned()
{
	$r = image_editor_canvas_crop_node(
		'function corners(l, fit) { var a = (l.rot || 0) * Math.PI / 180, cx = l.x + l.w / 2, cy = l.y + l.h / 2;' . "\n"
		. ' return [[fit.x, fit.y], [fit.x + fit.w, fit.y + fit.h]].map(function (p) { var dx = p[0] - cx, dy = p[1] - cy;'
		. ' return [cx + dx * Math.cos(a) - dy * Math.sin(a), cy + dx * Math.sin(a) + dy * Math.cos(a)]; }); }' . "\n"
		. 'var pic = { type: "image", src: "/a.jpg", x: 100, y: 50, w: 400, h: 200, rot: 30 };' . "\n"
		. 'var photo = M.cropPhoto(pic), f = M.cropLayer(pic, photo, { x: 20, y: 30, w: 100, h: 60 });' . "\n"
		. 'var p = M.cropPoint(photo, 300, 150), q = M.cropPlace(photo, { x: 0, y: 0, w: 400, h: 200 });' . "\n"
		. 'console.log(JSON.stringify({ before: corners(pic, pic), after: corners(f, M.frameFit(f)), rot: f.rot, middle: p, whole: q }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$r = image_editor_canvas_crop_round($r, 2);
	pg_assert_same($r['before'], $r['after'], 'the turned photo stays where it was');
	pg_assert_same(30, $r['rot'], 'the frame turns as the picture did');
	pg_assert_same(array(200, 100), $r['middle'], 'the middle of the board\'s picture is the middle of the photo');
	pg_assert_same(array('x' => 100, 'y' => 50, 'w' => 400, 'h' => 200, 'rot' => 30), $r['whole'], 'the whole photo\'s place is the layer\'s');
}

// The box stops where the frame's zoom stops: at most FRAME_ZOOM's top on
// the axis that zooms least.
function test_image_editor_canvas_crop_held()
{
	$r = image_editor_canvas_crop_node(
		'var photo = M.cropPhoto({ type: "image", x: 0, y: 0, w: 800, h: 400 });' . "\n"
		. 'console.log(JSON.stringify([M.FRAME_ZOOM[1], M.cropHeld(photo, { x: 0, y: 0, w: 100, h: 50 }), M.cropHeld(photo, { x: 0, y: 0, w: 99, h: 49 }),'
		. ' M.cropHeld(photo, { x: 0, y: 0, w: 99, h: 400 }), M.cropHeld(photo, { x: 0, y: 0, w: 0, h: 10 }),'
		. ' M.cropLayer({ type: "image", x: 0, y: 0, w: 800, h: 400 }, photo, { x: 0, y: 0, w: 100, h: 50 }).zoom]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(8, true, false, true, false, 8), $r, 'an eighth of the photo is the smallest box');
}
