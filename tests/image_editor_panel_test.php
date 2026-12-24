<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas side panel's parts (the PANEL section of
 * assets/js/pg_image_editor_model.js): the slider's fill from 0, the number
 * field's parsing, steps and letter drag, the ruler's offset and angle, and
 * a ratio tile's shape. They run the model under Node and are skipped where
 * there is no Node.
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
function image_editor_panel_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiepanel');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The fill runs from 0 to the value: to the right above it, to the left
// below it; a range that does not hold 0 fills from its nearer end, with no
// notch.
function test_image_editor_panel_slide_fill()
{
	$r = image_editor_panel_node(
		'console.log(JSON.stringify({ zero: M.slideFill(0, -100, 100), plus: M.slideFill(12, -100, 100), minus: M.slideFill(-20, -100, 100),'
		. ' up: M.slideFill(35, 0, 100), over: M.slideFill(140, -100, 100), high: M.slideFill(30, 20, 40) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('from' => 50, 'len' => 0, 'at' => 50, 'zero' => 50, 'notch' => true), $r['zero'], 'at 0 the knob stands on the notch with no fill');
	pg_assert_same(array('from' => 50, 'len' => 6, 'at' => 56, 'zero' => 50, 'notch' => true), $r['plus'], 'a plus value fills to the right of 0');
	pg_assert_same(array('from' => 40, 'len' => 10, 'at' => 40, 'zero' => 50, 'notch' => true), $r['minus'], 'a minus value fills to the left of 0');
	pg_assert_same(array('from' => 0, 'len' => 35, 'at' => 35, 'zero' => 0, 'notch' => false), $r['up'], 'a range from 0 fills from its start and has no notch');
	pg_assert_same(100, $r['over']['at'], 'a value past the end keeps the knob at the end');
	pg_assert_same(array('from' => 0, 'len' => 50, 'at' => 50, 'zero' => 0, 'notch' => false), $r['high'], 'a range above 0 fills from its lower end');
}

// A typed number takes the panel's separator, a typographic minus, a plus
// and its unit; the field shows its value back the same way.
function test_image_editor_panel_num_parse_and_text()
{
	$r = image_editor_panel_node(
		'console.log(JSON.stringify({ comma: M.numParse("\u22127,5", ","), dot: M.numParse("-7.5", "."), plus: M.numParse("+12", "."),'
		. ' unit: M.numParse("350 px", "."), deg: M.numParse("3,5°", ","), secs: [M.numParse("2,5 sn", ","), M.numParse("1.5s", ".")], word: isNaN(M.numParse("abc", ".")), empty: isNaN(M.numParse("", ".")),'
		. ' textMinus: M.numText(-7.5, ","), textPlus: M.numText(12, ".", true), textZero: M.numText(0, ".", true), textPlain: M.numText(350, ".") }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(-7.5, $r['comma'], 'a typographic minus and a decimal comma are read');
	pg_assert_same(-7.5, $r['dot'], 'a hyphen minus and a point are read');
	pg_assert_same(12, $r['plus'], 'a plus sign is read');
	pg_assert_same(350, $r['unit'], 'the unit after the number is read past');
	pg_assert_same(3.5, $r['deg'], 'a degree sign is read past');
	pg_assert_same(array(2.5, 1.5), $r['secs'], 'a time slider\'s seconds unit is read past');
	pg_assert_true($r['word'] && $r['empty'], 'a word or nothing is no number');
	pg_assert_same("\u{2212}7,5", $r['textMinus'], 'a minus value shows the typographic minus and the panel separator');
	pg_assert_same('+12', $r['textPlus'], 'a signed field shows a plus above 0');
	pg_assert_same('0', $r['textZero'], '0 has no sign');
	pg_assert_same('350', $r['textPlain'], 'an unsigned field shows the number alone');
}

// The arrows step by one, by ten with Shift, kept in range and to the
// step's decimals; dragging the letter steps a value a pixel.
function test_image_editor_panel_num_step_and_scrub()
{
	$r = image_editor_panel_node(
		'console.log(JSON.stringify({ up: M.numStep(350, 1, false, 1, 1, 8000), shift: M.numStep(350, -1, true, 1, 1, 8000), floor: M.numStep(3, -1, true, 1, 1, 8000),'
		. ' half: M.numStep(0.5, 1, false, 0.5, -45, 45), tail: M.numStep(0.1, 1, false, 0.1), cap: M.numStep(44.5, 1, true, 0.5, -45, 45),'
		. ' scrub: M.numScrub(350, 30, false, 1, 1, 8000), scrubShift: M.numScrub(350, -4.4, true, 1, 1, 8000), still: M.numScrub(350, 0.3, false, 1, 1, 8000) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(351, $r['up'], 'an arrow steps by one');
	pg_assert_same(340, $r['shift'], 'Shift steps by ten');
	pg_assert_same(1, $r['floor'], 'a step stops at the least value');
	pg_assert_same(1, $r['half'], 'a half-degree field steps by its step');
	pg_assert_same(0.2, $r['tail'], 'a decimal step leaves no binary tail');
	pg_assert_same(45, $r['cap'], 'a step stops at the greatest value');
	pg_assert_same(380, $r['scrub'], 'dragging the letter 30 px right adds 30 steps');
	pg_assert_same(310, $r['scrubShift'], 'with Shift a pixel is ten steps');
	pg_assert_same(350, $r['still'], 'less than a pixel changes nothing');
}

// The ruler slides 4 px a degree, the other way from the angle; a drag
// gives the angle in half degrees, kept in range.
function test_image_editor_panel_ruler()
{
	$r = image_editor_panel_node(
		'console.log(JSON.stringify({ px: M.RULER_PX, zero: M.rulerOffset(0), minus: M.rulerOffset(-7.5), plus: M.rulerOffset(10),'
		. ' right: M.rulerAngle(0, 40, -45, 45, 0.5), left: M.rulerAngle(-5, -21, -45, 45, 0.5), far: M.rulerAngle(40, -400, -45, 45, 0.5) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(4, $r['px'], 'a tick every 2 degrees 8 px apart is 4 px a degree');
	pg_assert_same(0, $r['zero'], 'at 0 the ruler stands still');
	pg_assert_same(30, $r['minus'], 'at -7.5 degrees the ruler has slid 30 px to the right');
	pg_assert_same(-40, $r['plus'], 'a plus angle slides it to the left');
	pg_assert_same(-10, $r['right'], 'dragging it 40 px right turns 10 degrees back');
	pg_assert_same(0.5, $r['left'], 'a drag lands on half degrees');
	pg_assert_same(45, $r['far'], 'a drag stops at the greatest angle');
}

// A ratio tile draws its ratio inside 26 x 22 px; free draws the box of
// the drawing.
function test_image_editor_panel_tile_shape()
{
	$r = image_editor_panel_node(
		'console.log(JSON.stringify({ free: M.tileShape(0), square: M.tileShape(1), r43: M.tileShape(4 / 3), r32: M.tileShape(3 / 2),'
		. ' wide: M.tileShape(16 / 9), r45: M.tileShape(4 / 5), tall: M.tileShape(9 / 16) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('w' => 26, 'h' => 20), $r['free'], 'free draws a 26 x 20 box');
	pg_assert_same(array('w' => 22, 'h' => 22), $r['square'], '1:1 is 22 px square');
	pg_assert_same(array('w' => 26, 'h' => 20), $r['r43'], '4:3 is 26 x 20');
	pg_assert_same(array('w' => 26, 'h' => 17), $r['r32'], '3:2 is 26 x 17');
	pg_assert_same(array('w' => 26, 'h' => 15), $r['wide'], '16:9 is 26 x 15');
	pg_assert_same(array('w' => 18, 'h' => 22), $r['r45'], '4:5 is 18 x 22');
	pg_assert_same(array('w' => 12, 'h' => 22), $r['tall'], '9:16 is 12 x 22');
}

// The colour control's head: a typed code is six or three hex digits, with
// or without the hash; the head shows a hex colour's six digits in
// capitals and nothing for none or another kind of colour.
function test_image_editor_panel_hex_code()
{
	$r = image_editor_panel_node(
		'console.log(JSON.stringify({ six: M.hexParse("3E5C76"), hash: M.hexParse(" #3e5c76 "), three: M.hexParse("#FA0"), bad: M.hexParse("12345"),'
		. ' word: M.hexParse("red"), empty: M.hexParse(""), text: M.hexText("#3e5c76"), none: M.hexText("transparent"), rgba: M.hexText("rgba(0,0,0,0.5)"),'
		. ' blank: M.hexText(null) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('#3e5c76', $r['six'], 'six digits without the hash are a colour');
	pg_assert_same('#3e5c76', $r['hash'], 'the hash and spaces are allowed');
	pg_assert_same('#ffaa00', $r['three'], 'three digits are doubled');
	pg_assert_same(null, $r['bad'], 'five digits are not a colour');
	pg_assert_same(null, $r['word'], 'a colour name is not a code');
	pg_assert_same(null, $r['empty'], 'nothing typed is no colour');
	pg_assert_same('3E5C76', $r['text'], 'the head shows the digits in capitals');
	pg_assert_same('', $r['none'], 'none shows an empty field');
	pg_assert_same('', $r['rgba'], 'a colour that is not a hex code shows an empty field');
	pg_assert_same('', $r['blank'], 'no colour shows an empty field');
}

// A focused number field has one ring, its wrapper's: the input inside
// drops the editor's shared ring, by a rule that outranks it.
function test_image_editor_panel_number_field_one_ring()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_image_editor.src.css');

	pg_assert_true(preg_match('/\n\.pgie \.pgie-num > input:focus-visible \{\s*outline: 0;\s*\}/', $css) === 1, 'the input draws no ring');
	pg_assert_true(preg_match('/\.pgie-num:focus-within,\s*\.pgie-num\.is-focus \{\s*box-shadow: 0 0 0 2px var\(--pgie-sel\);/', $css) === 1, 'the wrapper draws it');
	pg_assert_true(preg_match('/forced-colors: active\) \{\s*\.pgie-num:focus-within \{\s*outline: 2px solid Highlight;/', $css) === 1, 'forced colours, which drop a shadow, keep a ring');
}
