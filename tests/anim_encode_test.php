<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the server's GIF, APNG and animated WebP writers
 * (includes/fn/anim_encode.php): each file read back chunk by chunk (frame
 * count, delays, loop count, changed rectangles), opened by GD where it
 * reads the format, and written byte for byte as the browser's writers in
 * pg_image_editor_encode.js write it when Node is installed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/anim_encode.php');

// Runs $script under Node with the browser's encoder as E; main() answers
// through out(value). Null without Node.
function anim_encode_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pganimenc') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var E = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_encode.js') . ');' . "\n"
		. 'function out(v) { console.log(JSON.stringify(v)); }' . "\n"
		. 'function b64(u) { return Buffer.from(u).toString("base64"); }' . "\n"
		. 'function run(enc, frames) { var p = Promise.resolve(); frames.forEach(function (f) { p = p.then(function () { return enc.frame(f); }); }); return p.then(function () { return enc.end(); }); }' . "\n"
		. $script . "\n"
		. 'main().then(null, function (e) { out({ error: String(e && e.stack || e) }); });');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The chunks of a PNG as list(type, data), each CRC checked.
function anim_encode_test_png_chunks($png)
{
	pg_assert_same("\x89PNG\r\n\x1A\n", substr($png, 0, 8), 'PNG signature');
	$chunks = array();
	$at = 8;

	while ($at + 12 <= strlen($png)) {
		$n = unpack('N', substr($png, $at, 4));
		$type = substr($png, $at + 4, 4);
		$data = (string) substr($png, $at + 8, $n[1]);
		$crc = unpack('N', substr($png, $at + 8 + $n[1], 4));
		pg_assert_same(crc32($type . $data), $crc[1], $type . ' CRC');
		$chunks[] = array($type, $data);
		$at += 12 + $n[1];
	}

	pg_assert_same(strlen($png), $at, 'chunks fill the file');

	return $chunks;
}

// The frame frame(w, h, n, alpha) of the Node tests as RGBA bytes.
function anim_encode_test_frame($w, $h, $n, $alpha = false)
{
	$out = '';

	for ($y = 0; $y < $h; $y++) {
		for ($x = 0; $x < $w; $x++) {
			$out .= chr(($x * 8 + $n * 40) & 255) . chr(($y * 8) & 255) . chr(($n * 60) & 255) . chr(($alpha && ($x < 4)) ? 0 : 255);
		}
	}

	return $out;
}

// Frame $base with pixel (x, y) given colour $rgba.
function anim_encode_test_set($base, $w, $x, $y, $rgba)
{
	return substr_replace($base, $rgba, 4 * ($y * $w + $x), 4);
}

// Four 30 x 20 frames: a, a with two pixels changed, the same again, a.
function anim_encode_test_frames()
{
	$a = anim_encode_test_frame(30, 20, 0);
	$b = anim_encode_test_set(anim_encode_test_set($a, 30, 9, 7, "\xFF\x00\x00\xFF"), 30, 12, 8, "\x00\x00\xFF\xFF");

	return array($a, $b, $b, $a);
}

// The blocks of a GIF: the screen, the loop count and each frame's
// disposal, delay, rectangle and decoded byte count.
function anim_encode_test_gif_parse($gif)
{
	pg_assert_same('GIF89a', substr($gif, 0, 6), 'GIF signature');
	$screen = unpack('vw/vh/Cflags', substr($gif, 6, 5));
	$at = 13 + (($screen['flags'] & 0x80) ? 3 * (2 << ($screen['flags'] & 7)) : 0);
	$out = array('w' => $screen['w'], 'h' => $screen['h'], 'loop' => null, 'frames' => array());
	$gce = null;

	while ($at < strlen($gif)) {
		$tag = ord($gif[$at]);

		if ($tag === 0x3B) {
			$out['end'] = $at + 1;
			break;
		}

		if ($tag === 0x21) {
			$label = ord($gif[$at + 1]);
			$at += 2;
			$blocks = '';

			while (($n = ord($gif[$at])) > 0) {
				$blocks .= substr($gif, $at + 1, $n);
				$at += 1 + $n;
			}

			$at++;

			if ($label === 0xFF && substr($blocks, 0, 11) === 'NETSCAPE2.0') {
				$loop = unpack('v', substr($blocks, 12, 2));
				$out['loop'] = $loop[1];
			} elseif ($label === 0xF9) {
				$gce = unpack('Cflags/vdelay/Ctrans', $blocks);
			}

			continue;
		}

		pg_assert_same(0x2C, $tag, 'image descriptor');
		$d = unpack('vx/vy/vw/vh/Cflags', substr($gif, $at + 1, 9));
		$at += 11;

		while (($n = ord($gif[$at])) > 0) {
			$at += 1 + $n;
		}

		$at++;
		$out['frames'][] = array(($gce['flags'] >> 2) & 7, $gce['delay'], $d['x'], $d['y'], $d['w'], $d['h']);
	}

	pg_assert_same(strlen($gif), isset($out['end']) ? $out['end'] : -1, 'the trailer ends the file');

	return $out;
}

// GIF: the first frame whole, then the changed rectangles (a repeat is a
// one-pixel frame, as the browser writes it), delays in hundredths with the
// rounding carried, the loop count the repeats after the first play.
function test_anim_encode_gif()
{
	$r = pg_anim_encode('gif', anim_encode_test_frames(), array('width' => 30, 'height' => 20, 'fps' => 15, 'loop' => 3));
	pg_assert_same('image/gif', $r['mime'], 'mime');
	pg_assert_same(4, $r['frames'], 'frames given');

	$gif = anim_encode_test_gif_parse($r['bytes']);
	pg_assert_same(array(30, 20, 2), array($gif['w'], $gif['h'], $gif['loop']), 'screen and loop count');
	pg_assert_same(array(
		array(1, 7, 0, 0, 30, 20),
		array(1, 6, 9, 7, 4, 2),
		array(1, 7, 0, 0, 1, 1),
		array(1, 7, 9, 7, 4, 2),
	), $gif['frames'], 'frames');

	$image = imagecreatefromstring($r['bytes']);
	pg_assert_true($image !== false, 'GD reads it');

	$file = tempnam(sys_get_temp_dir(), 'pganimgif');
	file_put_contents($file, $r['bytes']);
	pg_assert_true(pg_image_is_animated_gif($file), 'animated');
	@unlink($file);

	$once = pg_anim_encode('gif', anim_encode_test_frames(), array('width' => 30, 'height' => 20, 'fps' => 15, 'loop' => 1));
	$once = anim_encode_test_gif_parse($once['bytes']);
	pg_assert_same(null, $once['loop'], 'one play writes no loop extension');
}

// A see-through GIF writes each frame whole after clearing, index 0 the
// transparent one, and GD reads the clear pixels back.
function test_anim_encode_gif_alpha()
{
	$frames = array(anim_encode_test_frame(12, 6, 0, true), anim_encode_test_frame(12, 6, 1, true));
	$r = pg_anim_encode('gif', $frames, array('width' => 12, 'height' => 6, 'fps' => 10, 'loop' => 0));
	$gif = anim_encode_test_gif_parse($r['bytes']);
	pg_assert_same(0, $gif['loop'], 'forever');
	pg_assert_same(array(array(2, 10, 0, 0, 12, 6), array(2, 10, 0, 0, 12, 6)), $gif['frames'], 'whole frames, disposal 2');

	$image = imagecreatefromstring($r['bytes']);
	$c = imagecolorsforindex($image, imagecolorat($image, 1, 1));
	pg_assert_same(127, $c['alpha'], 'a see-through pixel');
	$c = imagecolorsforindex($image, imagecolorat($image, 8, 1));
	pg_assert_same(0, $c['alpha'], 'an opaque pixel');
}

// Frames timed in milliseconds: GIF hundredths carried over the elapsed
// time, APNG delays over 1000, WebP the milliseconds, repeats merged.
function test_anim_encode_milliseconds()
{
	$f = anim_encode_test_frames();
	$frames = array(array('image' => $f[0], 'ms' => 125), array('image' => $f[1], 'ms' => 125), array('image' => $f[2], 'ms' => 40), array('image' => $f[3], 'ms' => 15));
	$opts = array('width' => 30, 'height' => 20);

	$gif = anim_encode_test_gif_parse(pg_anim_encode('gif', $frames, $opts)['bytes']);
	pg_assert_same(array(13, 12, 4, 2), array_column($gif['frames'], 1), 'hundredths, never under 2');

	if (function_exists('gzcompress')) {
		$fctl = array();

		foreach (anim_encode_test_png_chunks(pg_anim_encode('apng', $frames, $opts)['bytes']) as $c) {
			if ($c[0] === 'fcTL') {
				$d = unpack('Nseq/Nw/Nh/Nx/Ny/nnum/nden', $c[1]);
				$fctl[] = array($d['num'], $d['den']);
			}
		}

		pg_assert_same(array(array(125, 1000), array(165, 1000), array(15, 1000)), $fctl, 'APNG delays');
	}

	$still = anim_encode_test_still();
	$webp = pg_anim_encode('webp', $frames, $opts + array('webp' => $still));
	$ms = array();

	foreach (array_slice(pg_anim_webp_chunks($webp['bytes']), 2) as $c) {
		$d = unpack('V', substr($c[1], 12, 3) . "\x00");
		$ms[] = $d[1];
	}

	pg_assert_same(array(125, 165, 15), $ms, 'WebP durations');
}

// APNG: CRCs, sequence numbers, the real frame count and the plays in acTL,
// the first frame in IDAT, the changed rectangles in fdAT; GD opens it.
function test_anim_encode_apng()
{
	if (!function_exists('gzcompress')) {
		return;
	}

	$r = pg_anim_encode('apng', anim_encode_test_frames(), array('width' => 30, 'height' => 20, 'fps' => 15, 'loop' => 2));
	pg_assert_same('image/png', $r['mime'], 'mime');

	$chunks = anim_encode_test_png_chunks($r['bytes']);
	pg_assert_same(array('IHDR', 'acTL', 'fcTL', 'IDAT', 'fcTL', 'fdAT', 'fcTL', 'fdAT', 'IEND'), array_column($chunks, 0), 'chunk order');

	$ihdr = unpack('Nw/Nh/Cdepth/Ctype', $chunks[0][1]);
	pg_assert_same(array(30, 20, 8, 2), array_values($ihdr), 'RGB without a see-through sample');
	pg_assert_same(array(1 => 3, 2 => 2), unpack('N2', $chunks[1][1]), 'three frames, two plays');

	$fctl = array();
	$seq = array();

	foreach ($chunks as $c) {
		if ($c[0] === 'fcTL') {
			$d = unpack('Nseq/Nw/Nh/Nx/Ny/nnum/nden/Cdispose/Cblend', $c[1]);
			$seq[] = $d['seq'];
			$fctl[] = array($d['x'], $d['y'], $d['w'], $d['h'], $d['num'], $d['den'], $d['dispose'], $d['blend']);
		} elseif ($c[0] === 'fdAT') {
			$d = unpack('Nseq', $c[1]);
			$seq[] = $d['seq'];
		}
	}

	pg_assert_same(array(0, 1, 2, 3, 4), $seq, 'one sequence');
	pg_assert_same(array(
		array(0, 0, 30, 20, 1, 15, 0, 0),
		array(9, 7, 4, 2, 2, 15, 0, 0),
		array(9, 7, 4, 2, 1, 15, 0, 0),
	), $fctl, 'rectangles and delays, the repeat merged');

	pg_assert_same((4 * 3 + 1) * 2, strlen(gzuncompress(substr($chunks[5][1], 4))), 'a filtered row of the rectangle');

	$image = imagecreatefromstring($r['bytes']);
	pg_assert_true($image !== false, 'GD reads the default image');
	pg_assert_same(0x080000, imagecolorat($image, 1, 0) & 0xFFFFFF, 'a pixel of the first frame');

	$file = tempnam(sys_get_temp_dir(), 'pganimpng');
	file_put_contents($file, $r['bytes']);
	pg_assert_true(pg_image_is_animated_png($file), 'animated');
	@unlink($file);

	$alpha = pg_anim_encode('apng', array(anim_encode_test_frame(9, 5, 0, true), anim_encode_test_frame(9, 5, 1, true)), array('width' => 9, 'height' => 5, 'fps' => 15));
	$ihdr = unpack('Nw/Nh/Cdepth/Ctype', anim_encode_test_png_chunks($alpha['bytes'])[0][1]);
	pg_assert_same(6, $ihdr['type'], 'RGBA with a see-through sample');
}

// A still WebP of one colour from GD, for every frame, or null without it.
function anim_encode_test_still()
{
	return function ($rgba, $w, $h) {
		$image = imagecreatetruecolor($w, $h);
		imagefill($image, 0, 0, imagecolorallocate($image, ord($rgba[0]), ord($rgba[1]), ord($rgba[2])));
		ob_start();
		imagewebp($image, null, 90);

		return ob_get_clean();
	};
}

// WebP: VP8X with the animation flag, ANIM with the plays, an ANMF per
// changed frame at even offsets with its milliseconds and no blending;
// GD's own still encoder writes frames the file holds.
function test_anim_encode_webp()
{
	if (!pg_anim_encode_formats()['webp']) {
		$r = pg_anim_encode('webp', anim_encode_test_frames(), array('width' => 30, 'height' => 20, 'fps' => 15));
		pg_assert_same(array('error' => 'unavailable'), $r, 'a host without WebP says so');

		return;
	}

	$r = pg_anim_encode('webp', anim_encode_test_frames(), array('width' => 30, 'height' => 20, 'fps' => 15, 'loop' => 0));
	pg_assert_same('image/webp', $r['mime'], 'mime');

	$webp = $r['bytes'];
	$size = unpack('V', substr($webp, 4, 4));
	pg_assert_same(strlen($webp) - 8, $size[1], 'RIFF size');

	$chunks = pg_anim_webp_chunks($webp);
	pg_assert_same(array('VP8X', 'ANIM', 'ANMF', 'ANMF', 'ANMF'), array_column($chunks, 0), 'chunk order');
	pg_assert_same(0x02, ord($chunks[0][1][0]) & 0x12, 'animation flag, no alpha');

	$anim = unpack('Vbg/vloop', $chunks[1][1]);
	pg_assert_same(0, $anim['loop'], 'forever');

	$frames = array();

	foreach (array_slice($chunks, 2) as $c) {
		$d = unpack('V5', substr($c[1], 0, 3) . "\0" . substr($c[1], 3, 3) . "\0" . substr($c[1], 6, 3) . "\0" . substr($c[1], 9, 3) . "\0" . substr($c[1], 12, 3) . "\0");
		$frames[] = array(2 * $d[1], 2 * $d[2], $d[3] + 1, $d[4] + 1, $d[5], ord($c[1][15]), substr($c[1], 16, 4));
	}

	pg_assert_same(array(0, 0, 30, 20, 67, 2), array_slice($frames[0], 0, 6), 'first frame whole, not blended');
	pg_assert_same(array(8, 6, 5, 3, 133, 2), array_slice($frames[1], 0, 6), 'the changed rectangle at even offsets, the repeat merged');
	pg_assert_same(array(8, 6, 5, 3, 67, 2), array_slice($frames[2], 0, 6), 'back to the first');
	pg_assert_same('VP8 ', $frames[0][6], 'a picture chunk, no VP8X inside');

	$file = tempnam(sys_get_temp_dir(), 'pganimwebp');
	file_put_contents($file, $webp);
	pg_assert_true(pg_image_is_animated_webp($file), 'animated');
	@unlink($file);

	$alpha = pg_anim_encode('webp', array(anim_encode_test_frame(9, 5, 0, true)), array('width' => 9, 'height' => 5, 'fps' => 15));
	pg_assert_same(0x12, ord(pg_anim_webp_chunks($alpha['bytes'])[0][1][0]), 'alpha flag from an ALPH chunk');
}

// Refusals: a frame of the wrong size, a still encoder that answers no
// WebP, an unknown format.
function test_anim_encode_refusals()
{
	pg_assert_same(array('error' => 'size'), pg_anim_encode('gif', array('abcd'), array('width' => 2, 'height' => 2, 'fps' => 10)), 'wrong size');
	pg_assert_same(array('error' => 'still'), pg_anim_encode('webp', array(anim_encode_test_frame(2, 2, 0)), array('width' => 2, 'height' => 2, 'fps' => 10, 'webp' => function () { return 'PNG'; })), 'no WebP still');
	pg_assert_same(array('error' => 'unavailable'), pg_anim_encode('bmp', array(), array()), 'unknown format');
	pg_assert_same(array('gif', 'apng', 'webp'), array_keys(pg_anim_encode_formats()), 'formats');
}

// A GD image is read as RGBA, its 7-bit alpha widened as GD's PNG widens it.
function test_anim_encode_gd_frames()
{
	$image = imagecreatetruecolor(2, 1);
	imagealphablending($image, false);
	imagesetpixel($image, 0, 0, imagecolorallocatealpha($image, 10, 20, 30, 0));
	imagesetpixel($image, 1, 0, imagecolorallocatealpha($image, 40, 50, 60, 127));
	pg_assert_same("\x0A\x14\x1E\xFF\x28\x32\x3C\x00", pg_anim_encode_rgba($image, 2, 1), 'RGBA');
	pg_assert_same(null, pg_anim_encode_rgba($image, 3, 1), 'wrong size');

	$r = pg_anim_encode('gif', array($image, $image), array('width' => 2, 'height' => 1, 'fps' => 10));
	pg_assert_same(2, count(anim_encode_test_gif_parse($r['bytes'])['frames']), 'GD frames');
}

// The same frames give the same bytes as the browser's GIF and WebP writers
// and the same APNG chunks and filtered rows (zlib's output may differ).
function test_anim_encode_twin()
{
	$frames = anim_encode_test_frames();
	$frames[] = anim_encode_test_frame(30, 20, 2);
	$alpha = array(anim_encode_test_frame(30, 20, 0, true), anim_encode_test_frame(30, 20, 3, true));
	$still = anim_encode_test_still();
	$stills = array();

	foreach (array_merge($frames, $alpha) as $f) {
		$stills[] = base64_encode($still($f, 1, 1));
	}

	$r = anim_encode_test_node(
		'var frames = ' . json_encode(array_map('base64_encode', $frames)) . '.map(function (s) { return new Uint8ClampedArray(Buffer.from(s, "base64")); });' . "\n"
		. 'var alpha = ' . json_encode(array_map('base64_encode', $alpha)) . '.map(function (s) { return new Uint8ClampedArray(Buffer.from(s, "base64")); });' . "\n"
		. 'function make(opts, list) { var enc = E.create(opts); list.forEach(function (f) { enc.sample(f); }); return run(enc, list).then(b64); }' . "\n"
		. 'function still(rgba) { return Promise.resolve(new Uint8Array(Buffer.from(' . json_encode($stills) . '[0], "base64"))); }' . "\n"
		. 'function main() { var o = {};' . "\n"
		. ' return make({ width: 30, height: 20, fps: 15, loop: 3 }, frames).then(function (v) { o.gif = v; return make({ width: 30, height: 20, fps: 12, loop: 0 }, alpha); })' . "\n"
		. ' .then(function (v) { o.gifAlpha = v; return make({ width: 30, height: 20, fps: 15, loop: 0, dither: true }, frames); })' . "\n"
		. ' .then(function (v) { o.gifDither = v; return make({ format: "apng", width: 30, height: 20, fps: 15, loop: 2 }, frames); })' . "\n"
		. ' .then(function (v) { o.apng = v; return make({ format: "apng", width: 30, height: 20, fps: 20, loop: 0 }, alpha); })' . "\n"
		. ' .then(function (v) { o.apngAlpha = v; return make({ format: "webp", width: 30, height: 20, fps: 15, loop: 4, webp: still }, frames); })' . "\n"
		. ' .then(function (v) { o.webp = v; out(o); }); }'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$php = function ($format, $list, $opts) {
		$opts['samples'] = range(0, count($list) - 1);

		return pg_anim_encode($format, $list, $opts)['bytes'];
	};

	pg_assert_same(base64_decode($r['gif']), $php('gif', $frames, array('width' => 30, 'height' => 20, 'fps' => 15, 'loop' => 3)), 'GIF bytes');
	pg_assert_same(base64_decode($r['gifAlpha']), $php('gif', $alpha, array('width' => 30, 'height' => 20, 'fps' => 12, 'loop' => 0)), 'see-through GIF bytes');
	pg_assert_same(base64_decode($r['gifDither']), $php('gif', $frames, array('width' => 30, 'height' => 20, 'fps' => 15, 'loop' => 0, 'dither' => true)), 'dithered GIF bytes');

	$fixed = function () use ($stills) {
		return base64_decode($stills[0]);
	};

	pg_assert_same(base64_decode($r['webp']), $php('webp', $frames, array('width' => 30, 'height' => 20, 'fps' => 15, 'loop' => 4, 'webp' => $fixed)), 'WebP bytes');

	if (!function_exists('gzcompress')) {
		return;
	}

	foreach (array(array('apng', $frames, 15, 2), array('apngAlpha', $alpha, 20, 0)) as $case) {
		$js = anim_encode_test_png_chunks(base64_decode($r[$case[0]]));
		$ours = anim_encode_test_png_chunks($php('apng', $case[1], array('width' => 30, 'height' => 20, 'fps' => $case[2], 'loop' => $case[3])));
		pg_assert_same(array_column($js, 0), array_column($ours, 0), $case[0] . ' chunk order');

		foreach ($js as $i => $c) {
			if (in_array($c[0], array('IDAT', 'fdAT'), true)) {
				$skip = ($c[0] === 'fdAT') ? 4 : 0;
				pg_assert_same(substr($c[1], 0, $skip) . gzuncompress(substr($c[1], $skip)), substr($ours[$i][1], 0, $skip) . gzuncompress(substr($ours[$i][1], $skip)), $case[0] . ' ' . $c[0] . ' ' . $i);
			} else {
				pg_assert_same($c[1], $ours[$i][1], $case[0] . ' ' . $c[0] . ' ' . $i);
			}
		}
	}
}
