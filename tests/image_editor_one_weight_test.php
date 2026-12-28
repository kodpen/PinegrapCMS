<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the weight a canvas text is drawn in when its font has no bold
 * (assets/js/pg_image_editor_model.js, run under Node): the font's heaviest,
 * never one the browser thickens by itself.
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
function image_editor_one_weight_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgieone');
	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_image_editor_one_weight_of_the_computers_fonts()
{
	$result = image_editor_one_weight_node('
		var has = function (names) { return function (n) { return names.indexOf(n) >= 0; }; };
		console.log(JSON.stringify({
			windows: M.textStackRange("display", has(["Impact", "Arial", "Segoe UI"])),
			linux: M.textStackRange("display", has(["Roboto"])),
			second: M.textStackRange("display", has(["Haettenschweiler"])),
			sans: M.textStackRange("sans", has(["Arial", "Impact"])),
			unknown: M.textStackRange("nope", has(["Impact"]))
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array('min' => 400, 'max' => 400), $result['windows'], 'Poster on a computer with Impact has one weight');
	pg_assert_same(array('min' => 400, 'max' => 400), $result['second'], 'and with the next family of the stack');
	pg_assert_same(null, $result['linux'], 'with none of them the sans-serif at the end keeps its bold');
	pg_assert_same(null, $result['sans'], 'a stack without such a family is not touched');
	pg_assert_same(null, $result['unknown'], 'an unknown font draws in the sans stack');
}

function test_image_editor_one_weight_of_a_web_font()
{
	$result = image_editor_one_weight_node('
		var f = function (family, weight, style, status) { return { family: family, weight: weight, style: style || "normal", status: status || "loaded" }; };
		var faces = [f("\"Bebas Neue\"", "400"), f("Inter", "100 900"), f("Lato", "normal"), f("Lato", "bold"), f("Slant", "700"), f("Slant", "400", "italic"), f("Broken", "400", "normal", "error")];
		console.log(JSON.stringify({
			one: M.textFaceRange(faces, "Bebas Neue", false),
			oneItalic: M.textFaceRange(faces, "bebas neue", true),
			variable: M.textFaceRange(faces, "Inter", false),
			names: M.textFaceRange(faces, "Lato", false),
			upright: M.textFaceRange(faces, "Slant", false),
			italic: M.textFaceRange(faces, "Slant", true),
			broken: M.textFaceRange(faces, "Broken", false),
			none: M.textFaceRange(faces, "Other", false)
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array('min' => 400, 'max' => 400), $result['one'], 'one face');
	pg_assert_same(array('min' => 400, 'max' => 400), $result['oneItalic'], 'a missing slant is drawn from the upright faces');
	pg_assert_same(array('min' => 100, 'max' => 900), $result['variable'], 'a variable face');
	pg_assert_same(array('min' => 400, 'max' => 700), $result['names'], 'weights by name');
	pg_assert_same(array('min' => 700, 'max' => 700), $result['upright'], 'the upright faces alone');
	pg_assert_same(array('min' => 400, 'max' => 400), $result['italic'], 'the italic faces alone');
	pg_assert_same(null, $result['broken'], 'a face that failed is not one');
	pg_assert_same(null, $result['none'], 'a family not linked is not known');
}

function test_image_editor_one_weight_is_measured_and_drawn_alike()
{
	$result = image_editor_one_weight_node('
		var before = M.textFont({ font: "display", weight: 700, size: 20 });
		M.textRangeFrom(function (font, italic) {
			return (font === "display") ? { min: 400, max: 400 } : ((font === "g:Mid") ? { min: 300, max: 500 } : ((font === "g:Semi") ? { min: 400, max: 600 } : null));
		});
		var asked = [], l = { text: "Poster", font: "display", weight: 900, size: 20, lineHeight: 1.2 };
		M.textLayout(l, function (font, s) { asked.push(font); return s.length * 10; });
		var drawn = function (font, weight) { return M.textWeightDrawn({ font: font, weight: weight }); };
		console.log(JSON.stringify({
			before: before, measured: asked[0], kept: l.weight,
			display: [300, 400, 700, 900].map(function (w) { return drawn("display", w); }),
			mid: drawn("g:Mid", 700), semi: drawn("g:Semi", 800), other: drawn("sans", 700)
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_true(strpos($result['before'], '700 20px Impact') === 0, 'without a browser to ask, the weight stands');
	pg_assert_true(strpos($result['measured'], '400 20px Impact') === 0, 'the letters are measured in the weight they are drawn in: ' . $result['measured']);
	pg_assert_same(900, $result['kept'], 'the layer keeps the weight chosen');
	pg_assert_same(array(300, 400, 400, 400), $result['display'], 'no bold is made up; a lighter ask is left alone');
	pg_assert_same(500, $result['mid'], 'the heaviest the font has');
	pg_assert_same(800, $result['semi'], 'a font with a semi-bold is not thickened, so nothing changes');
	pg_assert_same(700, $result['other'], 'a font with a bold');
}

// A slide names one family for a text box: Impact asks no bold there.
function test_image_editor_one_weight_slide_asks_no_bold()
{
	$result = image_editor_one_weight_node('
		var box = function (font, weight) {
			var l = { id: "t", type: "text", x: 0, y: 0, w: 300, h: 60, rot: 0, opacity: 1, text: "Hi", font: font, size: 48, weight: weight, color: "#000000" };
			return M.slideBoxes({ artboard: { width: 600, height: 400, background: "#ffffff" }, layers: [l] }).items[0];
		};
		var p = box("display", 900), s = box("sans", 700);
		console.log(JSON.stringify([p.font, p.bold, s.bold]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('Impact', false, true), $result, 'the poster font is not bold on a slide, sans is');
}

// Every place that writes a weight by itself asks the font.
function test_image_editor_one_weight_places_that_draw()
{
	$dir = PG_FUNCTIONS_DIR . '/assets/js/';
	$text = file_get_contents($dir . 'pg_image_editor_text.js');
	$data = file_get_contents($dir . 'pg_image_editor_data.js');
	$sticker = file_get_contents($dir . 'pg_image_editor_sticker.js');
	$svg = file_get_contents($dir . 'pg_image_editor_svg.js');

	pg_assert_same(1, substr_count($text, "Number(l.weight) || 400) : M.textWeightDrawn(l)"), 'only a saved SVG gets the weight kept');
	pg_assert_true(strpos($text, "setProperty('font-synthesis-weight', 'none')") !== false, 'which forbids a made-up bold itself');
	pg_assert_true(strpos($text, "M.textWeightDrawn(l) + ' ' + (lay.size * k)") !== false, 'the typing box is as the stage');
	pg_assert_same(2, substr_count($data, 'drawnWeight(l, m)' . (')')) + substr_count($data, 'drawnWeight(l, m) + '), 'a chart draws both its ways in it');
	pg_assert_true(strpos($sticker, 'FONTS = M.TEXT_FONTS') !== false, 'a sticker reads the text list');
	pg_assert_true(strpos($svg, '(word.weight >= 600) && (facts.weight < 600)') !== false, "an svg layer's words are not thickened");
}

function test_image_editor_one_weight_svg_property_survives_the_check()
{
	$out = pg_svg_sanitize('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><text font-weight="700" style="white-space: pre; font-synthesis-weight: none;">A</text></svg>');

	pg_assert_true(strpos(json_encode($out), 'font-synthesis-weight') !== false, 'a saved SVG keeps the property');
}
