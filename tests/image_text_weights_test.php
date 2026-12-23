<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a text layer's weights (includes/fn/image_text_weights.php) and
 * for the place of its letters with letter spacing: the editor's model
 * (assets/js/pg_image_editor_model.js, run under Node) and the lists the
 * server reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_text_weights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');

// Runs $script with the model as M and answers its JSON; null without Node.
function image_text_weights_node($script)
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

	$file = tempnam(sys_get_temp_dir(), 'pgweights');
	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// "Tarih" with round letter widths, the pair "Ta" 5.5 px closer than its
// letters alone.
function test_image_text_spacing_keeps_kerning()
{
	$r = image_text_weights_node('
		var wide = { T: 32, a: 30, r: 21, i: 14, h: 32 };
		var measure = function (font, s) {
			var w = 0;
			Array.from(s).forEach(function (c) { w += wide[c]; });
			return w - (s.indexOf("Ta") >= 0 ? 5.5 : 0);
		};
		var l = { text: "Tarih", font: "g:Inter", weight: 700, size: 52, spacing: 0.05 };
		var at = function (o) { return M.textLayout(Object.assign({}, l, o || {}), measure).lines[0]; };
		console.log(JSON.stringify({ line: at(), curved: at({ arc: 60 }), marked: at({ marks: [{ from: 1, to: 3, kind: "marker", color: "#ff0000" }] }), units: at({ spacing: 0, marks: [{ from: 1, to: 3, kind: "marker", color: "#ff0000" }] }) }));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), 'the layout runs: ' . ($r['error'] ?? ''));

	$less = array();

	foreach ($r['line']['chars'] as $j => $char) {
		$less[] = round($char[1] - $j * 2.6, 2);
	}

	pg_assert_same(array(0.0, 26.5, 56.5, 77.5, 91.5), $less, 'the "a" stands at 26.5 before the spacing, not at 32, and the rest follow it');
	pg_assert_same(round(129 - 5.5 + 4 * 2.6, 2), round($r['line']['width'], 2), 'the line is as wide as before');
	pg_assert_same(29.1, $r['curved']['chars'][1][1], 'a curved text\'s letters stand alike');
	pg_assert_same(array(0, 29.1), array_slice($r['marked']['stops'], 0, 2), 'a highlight begins where its letter does');
	pg_assert_same(26.5, $r['units']['stops'][1], 'without spacing too');
}

function test_image_text_weights_are_one_list()
{
	$all = array(300, 400, 500, 600, 700, 800, 900);

	pg_assert_same($all, pg_image_text_weights(), 'the server\'s list');

	$r = image_text_weights_node('console.log(JSON.stringify(M.TEXT_WEIGHTS));');

	if ($r !== null) {
		pg_assert_same($all, $r, 'the editor\'s list is the same');
	}

	$near = array(100 => 300, 330 => 300, 350 => 400, 450 => 400, 500 => 500, 620 => 600, 790 => 800, 800 => 800, 950 => 900);

	foreach ($near as $weight => $want) {
		pg_assert_same($want, pg_image_text_weight_near($weight), $weight . ' is snapped to ' . $want);
	}
}

// The editor asks the font for every weight it offers, in the ascending
// order Google Fonts takes.
function test_image_text_weights_font_link()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_text.js');

	pg_assert_contains("M.TEXT_WEIGHTS.map(function (w) { return '0,' + w; }).concat(['1,400', '1,700']).join(';')", $source, 'the link names the list\'s weights, upright before italic');
	pg_assert_false(strpos($source, '0,300;0,400') !== false, 'no list of its own');
}

function test_image_text_weights_500_and_800_are_kept()
{
	pg_assert_same(array(500, 800), array(ws_canvas_write_weight(500), ws_canvas_write_weight(800)), 'an agent\'s operation');
	pg_assert_contains('Weights 300, 400, 500, 600, 700, 800, 900 only.', ws_canvas_guide_text(), 'the drawing guide names them');

	foreach (array(500, 800) as $weight) {
		$pairs = ws_canvas_styles_font_pairs(array('pairs' => array(array('id' => 'a',
			'head' => array('family' => 'Inter', 'weight' => $weight, 'text' => 'fontPairAHead'),
			'line' => array('family' => 'Inter', 'weight' => 400, 'text' => 'fontPairALine')))), array('inter' => 'Inter'));
		pg_assert_same($weight, $pairs[0]['head']['weight'], 'a font pair, ' . $weight);

		$made = ws_canvas_from_svg('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 200"><text x="20" y="50" font-family="Inter" font-size="24" font-weight="' . $weight . '" fill="#123456">Tarih</text></svg>', '', true);
		$layers = json_decode(json_encode($made['doc'] ?? array()), true)['layers'] ?? array();
		pg_assert_same(array('text', $weight), array($layers[0]['type'] ?? '', $layers[0]['weight'] ?? 0), 'a text of a split SVG, ' . $weight);
	}

	pg_assert_contains('/assets/fonts/roboto/Roboto-Medium.ttf', pg_image_draw_font_file('g:Roboto', 500, false), 'the server has the bundled 500');
	pg_assert_true(pg_image_draw_font_fits(pg_image_draw_font_file('g:Roboto', 500, false), 500, false, 'Tarih'), 'and it is that face');
	pg_assert_same('', pg_image_draw_font_file('g:Roboto', 500, true), 'italic 500 is not in the font link');
}
