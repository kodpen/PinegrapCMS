<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's texture (the TEXTURE section of
 * assets/js/pg_image_editor_model.js, run under Node): textureTile()'s
 * bytes from a seed, textureNorm(), textureCell(), and a textured layer
 * over a photo asking for the premixed save (premixNeeded()).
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
function image_editor_texture_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgietexture');

	if ($file === false) {
		return null;
	}

	$head = 'global.window = global;' . "\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var sum = function (b) { var s = 0, i; for (i = 0; i < b.length; i++) { s += b[i]; } return s; };' . "\n"
		. 'var same = function (a, b) { var i; if (a.length !== b.length) { return false; } for (i = 0; i < a.length; i++) { if (a[i] !== b[i]) { return false; } } return true; };' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The same kind, size and seed give the same bytes; another seed, size or
// kind other bytes; each tile is 256 x 256 grey bytes around 128.
function test_image_editor_texture_tile_from_seed()
{
	$r = image_editor_texture_node('var out = {};' . "\n"
		. 'M.TEXTURE_KINDS.forEach(function (k) { [1, 2, 3, 4].forEach(function (s) {' . "\n"
		. '  var a = M.textureTile(k, s, 7), b = M.textureTile(k, s, 7), c = M.textureTile(k, s, 8);' . "\n"
		. '  out[k + s] = { len: a.length, again: same(a, b), seed: !same(a, c), mean: sum(a) / a.length, bytes: a instanceof Uint8Array };' . "\n"
		. '}); });' . "\n"
		. 'out.kinds = !same(M.textureTile("grain", 2, 7), M.textureTile("paper", 2, 7));' . "\n"
		. 'out.size = !same(M.textureTile("grain", 1, 7), M.textureTile("grain", 2, 7));' . "\n"
		. 'out.unknown = M.textureTile("stone", 2, 7);' . "\n"
		. 'out.loose = same(M.textureTile("grain", "2", "7"), M.textureTile("grain", 2, 7));' . "\n"
		. 'console.log(JSON.stringify(out));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');

	foreach (array('grain', 'paper', 'dots') as $kind) {
		foreach (array(1, 2, 3, 4) as $size) {
			$o = $r[$kind . $size];
			pg_assert_same(65536, $o['len'], $kind . ' ' . $size . ' is a 256 px tile');
			pg_assert_true($o['bytes'], $kind . ' ' . $size . ' answers bytes');
			pg_assert_true($o['again'], $kind . ' ' . $size . ': the same seed gives the same bytes');
			pg_assert_true($o['seed'], $kind . ' ' . $size . ': another seed gives other bytes');
			pg_assert_true(abs($o['mean'] - 128) < 10, $kind . ' ' . $size . ' keeps a colour\'s tone on average: ' . $o['mean']);
		}
	}

	pg_assert_true($r['kinds'], 'grain and paper differ');
	pg_assert_true($r['size'], 'another size gives other bytes');
	pg_assert_same(null, $r['unknown'], 'an unknown kind has no tile');
	pg_assert_true($r['loose'], 'a size and a seed given as text read as numbers');
}

// The tile repeats without a seam: dots keep their spacing across the edge.
function test_image_editor_texture_tile_seamless()
{
	$r = image_editor_texture_node('var d = M.textureTile("dots", 1, 3), n = 256, ok = true, x, y;' . "\n"
		. 'for (y = 0; y < n; y++) { for (x = 0; x < n; x++) { if (d[y * n + x] !== d[((y + 8) % n) * n + ((x + 8) % n)]) { ok = false; } } }' . "\n"
		. 'console.log(JSON.stringify({ ok: ok }));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true($r['ok'], 'dots of size 1 repeat every 8 px, across the tile\'s edge too');
}

// textureNorm(): defaults, ranges, none; textureCell(): a quarter of the
// shorter side.
function test_image_editor_texture_norm_and_cell()
{
	$r = image_editor_texture_node('console.log(JSON.stringify({' . "\n"
		. ' plain: M.textureNorm({ kind: "grain" }),' . "\n"
		. ' cut: M.textureNorm({ kind: "paper", amount: 250, size: 9, seed: -3 }),' . "\n"
		. ' zero: M.textureNorm({ kind: "dots", amount: 0 }),' . "\n"
		. ' unknown: M.textureNorm({ kind: "stone", amount: 50 }),' . "\n"
		. ' none: M.textureNorm(null),' . "\n"
		. ' cell: M.textureCell({ w: 1080, h: 1920 }),' . "\n"
		. ' small: M.textureCell({ w: 20, h: 20 })' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array('kind' => 'grain', 'amount' => 40, 'size' => 2, 'seed' => 1), $r['plain'], 'a bare kind takes the defaults');
	pg_assert_same(array('kind' => 'paper', 'amount' => 100, 'size' => 4, 'seed' => 1), $r['cut'], 'values are cut to their ranges');
	pg_assert_same(null, $r['zero'], 'an amount of 0 is no texture');
	pg_assert_same(null, $r['unknown'], 'an unknown kind is no texture');
	pg_assert_same(null, $r['none'], 'nothing is no texture');
	pg_assert_same(270, $r['cell'], 'a tile covers a quarter of the shorter side');
	pg_assert_same(16, $r['small'], 'a tile never covers less than 16');
}

// A visible textured layer over a photo asks for the premixed save; a
// hidden one, a blank canvas and a plain photo do not.
function test_image_editor_texture_premix_needed()
{
	$r = image_editor_texture_node('var tx = { kind: "grain", amount: 40, size: 2, seed: 1 };' . "\n"
		. 'var layer = { id: "a", type: "rect", x: 0, y: 0, w: 10, h: 10, texture: tx };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. ' photo: M.premixNeeded({ layers: [layer] }),' . "\n"
		. ' hidden: M.premixNeeded({ layers: [Object.assign({}, layer, { hidden: true })] }),' . "\n"
		. ' board: M.premixNeeded({ artboard: { width: 10, height: 10 }, layers: [layer] }),' . "\n"
		. ' zero: M.premixNeeded({ layers: [Object.assign({}, layer, { texture: { kind: "grain", amount: 0 } })] }),' . "\n"
		. ' plain: M.premixNeeded({ layers: [{ id: "b", type: "rect", x: 0, y: 0, w: 10, h: 10 }] })' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true($r['photo'], 'a textured layer over a photo is premixed');
	pg_assert_false($r['hidden'], 'a hidden textured layer is not');
	pg_assert_false($r['board'], 'a blank canvas never is');
	pg_assert_false($r['zero'], 'a texture of amount 0 is not');
	pg_assert_false($r['plain'], 'a plain layer is not');
}
