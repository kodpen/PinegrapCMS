<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's shadow (the SHADOW section of
 * assets/js/pg_image_editor_model.js, run under Node): shadowNorm(), the
 * tile a shadow shows (shadowKind()), the ready shadows at a unit, the
 * Text panel's saved shadows read back, the colour's parts, distance and
 * angle, and the stage filter's region.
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
function image_editor_shadow_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieshadow');

	if ($file === false) {
		return null;
	}

	$head = 'global.window = global;' . "\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var same = function (a, b) { return JSON.stringify(a) === JSON.stringify(b); };' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// shadowNorm(): a shadow as drawn, cut to range; none without a colour,
// with a clear one, or with no blur and no offset.
function test_image_editor_shadow_norm()
{
	$r = image_editor_shadow_node('console.log(JSON.stringify({' . "\n"
		. ' plain: same(M.shadowNorm({ color: "#000000", blur: 8, dx: 2, dy: -3 }), { color: "#000000", blur: 8, dx: 2, dy: -3 }),' . "\n"
		. ' loose: same(M.shadowNorm({ color: "rgba(0,0,0,0.5)", blur: "4", dx: "1" }), { color: "rgba(0,0,0,0.5)", blur: 4, dx: 1, dy: 0 }),' . "\n"
		. ' negativeBlur: M.shadowNorm({ color: "#000000", blur: -5, dx: 3 }).blur,' . "\n"
		. ' none: M.shadowNorm(null),' . "\n"
		. ' noColor: M.shadowNorm({ blur: 4 }),' . "\n"
		. ' badColor: M.shadowNorm({ color: "url(x)", blur: 4 }),' . "\n"
		. ' clear: M.shadowNorm({ color: "rgba(0,0,0,0)", blur: 4 }),' . "\n"
		. ' nothing: M.shadowNorm({ color: "#000000", blur: 0, dx: 0, dy: 0 }),' . "\n"
		. ' text: M.shadowNorm("soft")' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true($r['plain'], 'a full shadow stays as it is');
	pg_assert_true($r['loose'], 'numbers given as text read as numbers, a missing one as 0');
	pg_assert_true($r['negativeBlur'] == 0, 'a blur under 0 is 0');

	foreach (array('none', 'noColor', 'badColor', 'clear', 'nothing', 'text') as $key) {
		pg_assert_same(null, $r[$key], 'no shadow: ' . $key);
	}
}

// The tiles: the Text panel's saved shadows show their own tile at any
// size; a changed one keeps its tile by its shape.
function test_image_editor_shadow_kind_and_ready()
{
	$r = image_editor_shadow_node('var text = {' . "\n"
		. '  soft: { color: "rgba(0,0,0,0.55)", blur: 0.12, dx: 0.03, dy: 0.05 },' . "\n"
		. '  hard: { color: "rgba(0,0,0,0.8)", blur: 0, dx: 0.05, dy: 0.06 },' . "\n"
		. '  glow: { color: "rgba(255,255,255,0.9)", blur: 0.18, dx: 0, dy: 0 } };' . "\n"
		. 'var out = { kinds: M.SHADOW_KINDS };' . "\n"
		. 'M.SHADOW_KINDS.forEach(function (k) {' . "\n"
		. '  out[k] = { saved: M.shadowKind(text[k]), unitOne: same(M.shadowReady(k, 1), text[k]), at40: M.shadowKind(M.shadowReady(k, 40)), px: M.shadowReady(k, 40) };' . "\n"
		. '});' . "\n"
		. 'out.none = M.shadowKind(null);' . "\n"
		. 'out.unknown = M.shadowReady("long", 40);' . "\n"
		. 'out.bluredHard = M.shadowKind({ color: "#000000", blur: 3, dx: 0, dy: 5 });' . "\n"
		. 'console.log(JSON.stringify(out));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array('soft', 'hard', 'glow'), $r['kinds'], 'three ready shadows');

	foreach (array('soft', 'hard', 'glow') as $kind) {
		pg_assert_same($kind, $r[$kind]['saved'], 'a text saved with the ' . $kind . ' shadow shows its tile');
		pg_assert_true($r[$kind]['unitOne'], 'the ' . $kind . ' shadow at a unit of 1 is the text\'s saved one');
		pg_assert_same($kind, $r[$kind]['at40'], 'the ' . $kind . ' shadow in px shows its tile');
	}

	pg_assert_true(($r['soft']['px']['blur'] == 4.8) && ($r['soft']['px']['dx'] == 1.2) && ($r['soft']['px']['dy'] == 2), 'soft at 40 px: blur 4.8, offset 1.2, 2');
	pg_assert_same('none', $r['none'], 'no shadow, no tile');
	pg_assert_same(null, $r['unknown'], 'no ready shadow of an unknown kind');
	pg_assert_same('soft', $r['bluredHard'], 'a blurred offset shadow is soft');
}

// shadowUnit(): a text's size; another layer's shorter side, at most a
// third of the board's shorter side. shadowScale() turns a text's parts
// into px and back.
function test_image_editor_shadow_unit_and_scale()
{
	$r = image_editor_shadow_node('var board = { x: 0, y: 0, w: 1080, h: 1350 };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. ' text: M.shadowUnit({ type: "text", size: 64, w: 500, h: 90 }, board),' . "\n"
		. ' box: M.shadowUnit({ type: "rect", w: 200, h: 120 }, board),' . "\n"
		. ' photo: M.shadowUnit({ type: "image", w: 1080, h: 1350 }, board),' . "\n"
		. ' tiny: M.shadowUnit({ type: "sticker", w: 0, h: 0 }, board),' . "\n"
		. ' back: same(M.shadowScale(M.shadowScale({ color: "#000000", blur: 0.12, dx: 0.03, dy: 0.05 }, 64), 1 / 64), { color: "#000000", blur: 0.12, dx: 0.03, dy: 0.05 }),' . "\n"
		. ' px: M.shadowScale({ color: "#000000", blur: 0.12, dx: 0.03, dy: 0.05 }, 50),' . "\n"
		. ' none: M.shadowScale(null, 4)' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true($r['text'] == 64, 'a text\'s unit is its size');
	pg_assert_true($r['box'] == 120, 'a box\'s unit is its shorter side');
	pg_assert_true($r['photo'] == 360, 'a full-board picture\'s unit is a third of the board\'s shorter side');
	pg_assert_true($r['tiny'] == 1, 'a unit is at least 1');
	pg_assert_true($r['back'], 'a text\'s shadow to px and back is the same');
	pg_assert_true(($r['px']['blur'] == 6) && ($r['px']['dx'] == 1.5) && ($r['px']['dy'] == 2.5), 'parts of 50 px in px');
	pg_assert_same(null, $r['none'], 'no shadow stays none');
}

// The colour control's parts of a shadow colour, and the colour again.
function test_image_editor_shadow_color()
{
	$r = image_editor_shadow_node('console.log(JSON.stringify({' . "\n"
		. ' rgba: M.shadowHex("rgba(0, 0, 0, 0.55)"),' . "\n"
		. ' rgb: M.shadowHex("rgb(255,128,0)"),' . "\n"
		. ' hex: M.shadowHex("#1E88E5"),' . "\n"
		. ' bad: M.shadowHex("red"),' . "\n"
		. ' half: M.shadowColor("#e53935", 0.55),' . "\n"
		. ' opaque: M.shadowColor("#e53935", 1),' . "\n"
		. ' again: M.shadowHex(M.shadowColor("#1e88e5", 0.9))' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true(($r['rgba']['hex'] === '#000000') && ($r['rgba']['alpha'] == 0.55), 'rgba gives its hex and alpha');
	pg_assert_true(($r['rgb']['hex'] === '#ff8000') && ($r['rgb']['alpha'] == 1), 'rgb is opaque');
	pg_assert_true(($r['hex']['hex'] === '#1e88e5') && ($r['hex']['alpha'] == 1), 'a hex code is opaque, in lower case');
	pg_assert_same(null, $r['bad'], 'a colour by name is not read');
	pg_assert_same('rgba(229,57,53,0.55)', $r['half'], 'a picked colour keeps the shadow\'s alpha');
	pg_assert_same('#e53935', $r['opaque'], 'an opaque colour is its hex');
	pg_assert_true(($r['again']['hex'] === '#1e88e5') && ($r['again']['alpha'] == 0.9), 'the colour reads back');
}

// Distance and angle from the offset and back; the filter's region holds
// the layer and its blurred, offset copy.
function test_image_editor_shadow_polar_and_region()
{
	$r = image_editor_shadow_node('var s = { color: "#000000", blur: 6, dx: 0, dy: 10 };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. ' down: M.shadowPolar(s),' . "\n"
		. ' left: M.shadowPolar({ dx: -4, dy: 0 }),' . "\n"
		. ' up: M.shadowPolar({ dx: 0, dy: -2 }).angle,' . "\n"
		. ' none: M.shadowPolar({ dx: 0, dy: 0 }),' . "\n"
		. ' right: M.shadowAt(s, 5, 0),' . "\n"
		. ' turned: same(M.shadowPolar(M.shadowAt(s, 12, 135)), { distance: 12, angle: 135 }),' . "\n"
		. ' keeps: M.shadowAt(s, 5, 0).blur,' . "\n"
		. ' region: M.shadowRegion({ x: 100, y: 50, w: 200, h: 100 }, { blur: 6, dx: 0, dy: 10 }),' . "\n"
		. ' leftUp: M.shadowRegion({ x: 0, y: 0, w: 10, h: 10 }, { blur: 0, dx: -5, dy: -5 })' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true(($r['down']['distance'] == 10) && ($r['down']['angle'] == 90), 'down is 90 degrees');
	pg_assert_true(($r['left']['distance'] == 4) && ($r['left']['angle'] == 180), 'left is 180 degrees');
	pg_assert_true($r['up'] == 270, 'up is 270 degrees, never minus');
	pg_assert_true(($r['none']['distance'] == 0) && ($r['none']['angle'] == 60), 'no offset: distance 0, the angle a new one falls at');
	pg_assert_true(($r['right']['dx'] == 5) && ($r['right']['dy'] == 0), '5 px at 0 degrees falls right');
	pg_assert_true($r['turned'], 'an offset set by distance and angle reads back');
	pg_assert_true($r['keeps'] == 6, 'moving the shadow keeps its blur');
	pg_assert_true(($r['region']['x'] == 90) && ($r['region']['y'] == 40) && ($r['region']['w'] == 220) && ($r['region']['h'] == 130), 'the region holds the box and its copy 10 px down, grown by the blur');
	pg_assert_true(($r['leftUp']['x'] == -6) && ($r['leftUp']['y'] == -6) && ($r['leftUp']['w'] == 17) && ($r['leftUp']['h'] == 17), 'a shadow up and left grows the region that way');
}
