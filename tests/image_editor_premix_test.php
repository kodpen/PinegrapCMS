<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's premixed overlay (premixNeeded(),
 * premixPixel() and premixRows() in the BLEND section of
 * assets/js/pg_image_editor_model.js, run under Node): a blend over a photo
 * saved as an overlay the server lays on with plain alpha.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M; answers its JSON, null without Node.
function image_editor_premix_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiepremix');

	if ($file === false) {
		return null;
	}

	$head = 'global.window = global;' . "\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// One channel of a W3C separable blend mode, 0-1 backdrop b and source s.
function image_editor_premix_mode($mode, $b, $s)
{
	switch ($mode) {
		case 'multiply':
			return $b * $s;
		case 'screen':
			return $b + $s - $b * $s;
		case 'overlay':
			return ($b <= 0.5) ? 2 * $b * $s : 1 - 2 * (1 - $b) * (1 - $s);
		case 'soft-light':
			if ($s <= 0.5) {
				return $b - (1 - 2 * $s) * $b * (1 - $b);
			}

			$d = ($b <= 0.25) ? ((16 * $b - 12) * $b + 4) * $b : sqrt($b);

			return $b + (2 * $s - 1) * ($d - $b);
	}

	return $s;
}

// The stage's pixel: source s (alpha a) in mode over an opaque backdrop b.
function image_editor_premix_full($mode, $b, $s)
{
	$k = $s[3] / 255;
	$f = array();

	for ($c = 0; $c < 3; $c++) {
		$f[] = (int) round(255 * ((1 - $k) * $b[$c] / 255 + $k * image_editor_premix_mode($mode, $b[$c] / 255, $s[$c] / 255)));
	}

	$f[] = 255;

	return $f;
}

// Each mode, opaque and half alpha: the overlay laid on the base with plain
// alpha gives the stage's pixel again (within the overlay's 8-bit rounding).
function test_image_editor_premix_pixel_modes()
{
	$cases = array();
	$bases = array(array(200, 100, 50, 255), array(30, 140, 230, 255));
	$sources = array(array(100, 200, 255, 255), array(240, 60, 10, 128));

	foreach (array('multiply', 'screen', 'overlay', 'soft-light') as $mode) {
		foreach ($bases as $b) {
			foreach ($sources as $s) {
				$cases[] = array('mode' => $mode, 'b' => $b, 's' => $s, 'f' => image_editor_premix_full($mode, $b, $s));
			}
		}
	}

	$r = image_editor_premix_node('var cases = ' . json_encode($cases) . ';' . "\n"
		. 'console.log(JSON.stringify(cases.map(function (c) { return M.premixPixel(c.b, c.s, c.f); })));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');

	foreach ($cases as $i => $case) {
		$o = $r[$i];
		$k = $o[3] / 255;

		pg_assert_same($case['s'][3], $o[3], $case['mode'] . ' keeps the plain alpha');

		for ($c = 0; $c < 3; $c++) {
			$laid = $k * $o[$c] + (1 - $k) * $case['b'][$c];

			pg_assert_true(abs($laid - $case['f'][$c]) <= 1, $case['mode'] . ' case ' . $i . ' channel ' . $c . ': laid ' . $laid . ' against ' . $case['f'][$c]);
		}
	}

	// Opaque multiply is the stage's pixel itself.
	pg_assert_same(array(78, 78, 50, 255), $r[0], 'opaque multiply');
}

// A clear overlay stays clear; over a see-through base the plain pixel is
// kept; a colour past 0-255 is cut.
function test_image_editor_premix_pixel_edges()
{
	$r = image_editor_premix_node('console.log(JSON.stringify({'
		. 'clear: M.premixPixel([10, 20, 30, 255], [90, 90, 90, 0], [10, 20, 30, 255]),'
		. 'hole: M.premixPixel([0, 0, 0, 0], [90, 80, 70, 128], [45, 40, 35, 128]),'
		. 'half: M.premixPixel([0, 0, 0, 200], [90, 80, 70, 255], [10, 10, 10, 255]),'
		. 'low: M.premixPixel([255, 255, 255, 255], [0, 0, 0, 26], [0, 0, 0, 255]),'
		. 'high: M.premixPixel([0, 0, 0, 255], [0, 0, 0, 26], [255, 255, 255, 255])'
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array(0, 0, 0, 0), $r['clear'], 'a clear overlay stays clear');
	pg_assert_same(array(90, 80, 70, 128), $r['hole'], 'a clear base keeps the plain pixel');
	pg_assert_same(array(90, 80, 70, 255), $r['half'], 'a see-through base keeps the plain pixel');
	pg_assert_same(array(0, 0, 0, 26), $r['low'], 'cut at 0');
	pg_assert_same(array(255, 255, 255, 26), $r['high'], 'cut at 255');
}

// Strips of two rows over five: three strips, the same pixels as one pass.
function test_image_editor_premix_rows()
{
	$r = image_editor_premix_node('var w = 2, h = 5, n = w * h * 4, base = [], plain = [], full = [], i;' . "\n"
		. 'for (i = 0; i < n; i += 4) { base.push(200, (i * 3) % 256, 40, 255); plain.push(i % 256, 50, 255, (i * 7) % 256); full.push(100, (i * 5) % 256, 60, 255); }' . "\n"
		. 'var whole = []; for (i = 0; i < n; i += 4) { whole = whole.concat(M.premixPixel(base.slice(i, i + 4), plain.slice(i, i + 4), full.slice(i, i + 4))); }' . "\n"
		. 'var got = new Array(n), strips = [];' . "\n"
		. 'M.premixRows(function (y0, y1) { var a = y0 * w * 4, b = y1 * w * 4; return { base: base.slice(a, b), plain: plain.slice(a, b), full: full.slice(a, b) }; },' . "\n"
		. ' function (y0, y1, px) { strips.push([y0, y1]); for (var j = 0; j < px.length; j++) { got[y0 * w * 4 + j] = px[j]; } }, h, 2);' . "\n"
		. 'console.log(JSON.stringify({ strips: strips, same: JSON.stringify(got) === JSON.stringify(whole) }));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array(array(0, 2), array(2, 4), array(4, 5)), $r['strips'], 'three strips, the last short');
	pg_assert_true($r['same'], 'the strips give the pixels of one pass');
}

// Premixed only on a photo with a visible blended layer or a blended group.
function test_image_editor_premix_needed()
{
	$r = image_editor_premix_node('function L(id, extra) { return Object.assign({ id: id, type: "rect", x: 0, y: 0, w: 10, h: 10, rot: 0, opacity: 1 }, extra || {}); }' . "\n"
		. 'var photo = { version: 1, layers: [] }, board = { version: 1, artboard: { width: 10, height: 10 }, layers: [L("a", { blend: "multiply" })] };' . "\n"
		. 'console.log(JSON.stringify({'
		. 'none: M.premixNeeded(Object.assign({}, photo, { layers: [L("a")] })),'
		. 'odd: M.premixNeeded(Object.assign({}, photo, { layers: [L("a", { blend: "hue" })] })),'
		. 'own: M.premixNeeded(Object.assign({}, photo, { layers: [L("a"), L("b", { blend: "screen" })] })),'
		. 'hidden: M.premixNeeded(Object.assign({}, photo, { layers: [L("a", { blend: "screen", hidden: true })] })),'
		. 'group: M.premixNeeded(Object.assign({}, photo, { layers: [L("a", { grp: ["g1"], gfx: { g1: { blend: "overlay" } } })] })),'
		. 'board: M.premixNeeded(board)'
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(false, $r['none'], 'all normal');
	pg_assert_same(false, $r['odd'], 'an unknown mode is normal');
	pg_assert_same(true, $r['own'], 'a layer\'s own mode');
	pg_assert_same(false, $r['hidden'], 'a hidden layer');
	pg_assert_same(true, $r['group'], 'a group\'s mode');
	pg_assert_same(false, $r['board'], 'a blank canvas paints its whole picture');
}
