<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an animated picture as a clip of the image editor (the model's
 * picAnim(), clipNew(), clipLength() and clipPictureLength(), run under
 * Node; pg_image_editor_clip_format()): the pictures and times of a
 * GIF, an APNG and a WebP, a still or a broken file, a file shorter than
 * the shortest timeline, the layer's mark and the canvas's length.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and pic(base64) answering picAnim() of
// those bytes; its JSON, or null without Node.
function image_editor_animated_picture_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgiepic') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'function pic(s) { return M.picAnim(new Uint8Array(Buffer.from(s, "base64"))); }' . "\n"
		. 'function short(s) { var r = pic(s); return r && { kind: r.kind, type: r.type, w: r.width, h: r.height, ms: r.duration, frames: r.frames, ts: r.samples.map(function (p) { return p.ts / 1000; }), at: r.samples.map(function (p) { return p.frame; }) }; }' . "\n"
		. $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A GIF of 300 x 2 px, a picture per delay (1/100 s), with a colour table
// and a loop extension.
function image_editor_animated_picture_gif($delays)
{
	$bytes = 'GIF89a' . pack('vv', 300, 2) . "\x80\x00\x00" . str_repeat("\x00", 6) . "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";

	foreach ($delays as $delay) {
		$bytes .= "\x21\xF9\x04\x00" . pack('v', $delay) . "\x00\x00" . "\x2C" . pack('vvvv', 0, 0, 300, 2) . "\x80" . str_repeat("\x2C", 6) . "\x02\x02\x4C\x01\x00";
	}

	return $bytes . "\x3B";
}

function image_editor_animated_picture_chunk($type, $data)
{
	return pack('N', strlen($data)) . $type . $data . pack('N', 0);
}

// An APNG of 40 x 30 px, a picture per delay (numerator, denominator);
// $animated false leaves the acTL out.
function image_editor_animated_picture_png($delays, $animated = true)
{
	$bytes = "\x89PNG\r\n\x1a\n" . image_editor_animated_picture_chunk('IHDR', pack('NN', 40, 30) . "\x08\x06\x00\x00\x00");
	$bytes .= $animated ? image_editor_animated_picture_chunk('acTL', pack('NN', count($delays), 0)) : '';

	foreach ($delays as $i => $delay) {
		$bytes .= image_editor_animated_picture_chunk('fcTL', pack('NNNNN', $i, 40, 30, 0, 0) . pack('nn', $delay[0], $delay[1]) . "\x00\x00");
		$bytes .= image_editor_animated_picture_chunk($i ? 'fdAT' : 'IDAT', 'data');
	}

	return $bytes . image_editor_animated_picture_chunk('IEND', '');
}

// A WebP of 600 x 400 px, a picture per delay (ms); $flags is VP8X's.
function image_editor_animated_picture_webp($delays, $flags = 0x12)
{
	$three = function ($n) { return substr(pack('V', $n), 0, 3); };
	$body = 'VP8X' . pack('V', 10) . chr($flags) . "\x00\x00\x00" . $three(599) . $three(399) . 'ANIM' . pack('V', 6) . str_repeat("\x00", 6);

	foreach ($delays as $delay) {
		// An odd size is padded to an even one.
		$body .= 'ANMF' . pack('V', 21) . $three(0) . $three(0) . $three(599) . $three(399) . $three($delay) . "\x00" . 'VP8Lx' . "\x00";
	}

	return 'RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . $body;
}

// The three kinds: size, length, and when each picture starts.
function test_image_editor_animated_picture_read()
{
	$r = image_editor_animated_picture_node('console.log(JSON.stringify({'
		. 'gif: short(' . json_encode(base64_encode(image_editor_animated_picture_gif(array(50, 100, 0)))) . '),'
		. 'png: short(' . json_encode(base64_encode(image_editor_animated_picture_png(array(array(1, 2), array(70, 0))))) . '),'
		. 'webp: short(' . json_encode(base64_encode(image_editor_animated_picture_webp(array(400, 5, 700)))) . ') }));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('kind' => 'gif', 'type' => 'image/gif', 'w' => 300, 'h' => 2, 'ms' => 1600, 'frames' => 3, 'ts' => array(0, 500, 1500), 'at' => array(0, 1, 2)), $r['gif'], 'a GIF, a delay of 0 as 100 ms');
	pg_assert_same(array('kind' => 'png', 'type' => 'image/png', 'w' => 40, 'h' => 30, 'ms' => 1200, 'frames' => 2, 'ts' => array(0, 500), 'at' => array(0, 1)), $r['png'], 'an APNG, a denominator of 0 as 100');
	pg_assert_same(array('kind' => 'webp', 'type' => 'image/webp', 'w' => 600, 'h' => 400, 'ms' => 1200, 'frames' => 3, 'ts' => array(0, 400, 500), 'at' => array(0, 1, 2)), $r['webp'], 'a WebP, 5 ms as 100');
}

// A still file, another kind and a file cut short.
function test_image_editor_animated_picture_still()
{
	$gif = image_editor_animated_picture_gif(array(50, 60, 70));
	$b = array(
		'gif'  => image_editor_animated_picture_gif(array(50)),
		'png'  => image_editor_animated_picture_png(array(array(1, 2), array(1, 2)), false),
		'webp' => image_editor_animated_picture_webp(array(400, 400), 0x10),
		'jpeg' => "\xff\xd8\xff\xe0" . str_repeat("\x00", 60),
		'none' => '',
		'cut'  => substr($gif, 0, strlen($gif) - 4),
		'stub' => substr($gif, 0, 40),
	);
	$script = array();

	foreach ($b as $name => $bytes) {
		$script[] = $name . ': short(' . json_encode(base64_encode($bytes)) . ')';
	}

	$r = image_editor_animated_picture_node('console.log(JSON.stringify({ ' . implode(', ', $script) . ' }));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');

	foreach (array('gif', 'png', 'webp', 'jpeg', 'none', 'stub') as $name) {
		pg_assert_same(null, $r[$name], $name . ' is no clip');
	}

	pg_assert_same(2, $r['cut']['frames'], 'a file cut short gives the pictures it holds whole');
}

// Shorter than the shortest timeline (1 s): whole rounds until it fills it.
function test_image_editor_animated_picture_rounds()
{
	$r = image_editor_animated_picture_node('console.log(JSON.stringify(short(' . json_encode(base64_encode(image_editor_animated_picture_gif(array(20, 20)))) . ')));');

	if ($r === null) {
		return;
	}

	pg_assert_same(1200, $r['ms'], 'three rounds of 0.4 s');
	pg_assert_same(array(0, 1, 0, 1, 0, 1), $r['at'], 'the same pictures again');
	pg_assert_same(array(0, 200, 400, 600, 800, 1000), $r['ts']);
}

// The layer's mark, and the length of the canvas it is put on.
function test_image_editor_animated_picture_layer()
{
	$r = image_editor_animated_picture_node(<<<'JS'
var box = { x: 0, y: 0, w: 100, h: 100 };
var l = M.clipNew({ id: 7, name: "a.gif", url: "/a.gif" }, { length: 1230, width: 10, height: 10, sound: false, picture: true }, box, 0);
var late = Object.assign(M.clipNew({ id: 7 }, { length: 9230, width: 10, height: 10, picture: true }, box, 0), { id: "p" });
var v = Object.assign(M.clipNew({ id: 8 }, { length: 3210, width: 10, height: 10, sound: true }, box, 0), { id: "v" });
var still = { id: "t", type: "text" }, moving = { id: "t", type: "text", anim: { in: { kind: "fade", ms: 500 } } };
l.id = "l";
console.log(JSON.stringify({
	picture: l.picture, sound: l.sound, type: l.type, src: l.src, video: "picture" in v,
	alone: M.clipPictureLength({ layers: [still] }, l),
	long: M.clipPictureLength({ layers: [] }, late),
	beside: M.clipPictureLength({ layers: [v], motion: { duration: 4000 } }, l),
	motion: M.clipPictureLength({ layers: [moving], motion: { duration: 4000 } }, l),
	sound: M.clipPictureLength({ layers: [], sounds: [{}], motion: { duration: 4000 } }, l),
	last: M.clipLength({ layers: [late, v] }), first: M.clipLength({ layers: [l, v] })
}));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(true, $r['picture'], 'the layer is marked');
	pg_assert_same('video', $r['type'], 'a clip as a video is');
	pg_assert_same('/a.gif', $r['src']);
	pg_assert_same(false, $r['video'], 'a video keeps the fields it had');
	pg_assert_same(1230, $r['alone'], 'nothing else moves: as long as the picture');
	pg_assert_same(9230, $r['long'], 'longer than the canvas: the canvas grows');
	pg_assert_same(4000, $r['beside'], 'a video beside it: never shorter');
	pg_assert_same(4000, $r['motion'], 'a moving layer beside it: never shorter');
	pg_assert_same(4000, $r['sound'], 'a sound: never shorter');
	pg_assert_same(9230, $r['last'], 'the picture ends last: no blank tail');
	pg_assert_same(3300, $r['first'], 'a video ends last: a tenth of a second up');
}

// The uploads a clip takes, told by their bytes.
function test_image_editor_animated_picture_upload()
{
	pg_assert_same('gif', pg_image_editor_clip_format(image_editor_animated_picture_gif(array(50, 50))));
	pg_assert_same('png', pg_image_editor_clip_format(image_editor_animated_picture_png(array(array(1, 2), array(1, 2)))));
	pg_assert_same('webp', pg_image_editor_clip_format(image_editor_animated_picture_webp(array(50, 50))));
	pg_assert_same('mp4', pg_image_editor_clip_format("\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2"));
	pg_assert_same('', pg_image_editor_clip_format(image_editor_animated_picture_png(array(array(1, 2)), false)), 'a still PNG');
	pg_assert_same('', pg_image_editor_clip_format(image_editor_animated_picture_webp(array(50), 0x10)), 'a still WebP');
	pg_assert_same('', pg_image_editor_clip_format("\xff\xd8\xff\xe0"), 'a JPEG');
}
