<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the small drawing of a look (_sdLookDrawing() in
 * style_designer.src.js, run under Node): every look has every key the
 * drawing reads, each key changes the drawing, and the drawing is one small
 * SVG in currentColor.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The previews drawn: Plain Bootstrap, every look, and a few edge rows.
function design_look_drawing_test_previews()
{
	$rows = array('plain' => pg_design_plain_look_preview());
	foreach (pg_design_looks() as $key => $look) {
		$rows[$key] = $look['preview'];
	}
	$rows['edge-big'] = array('radius' => 40, 'btn_radius' => 30, 'shadow' => 'glow', 'border' => 5, 'heading' => 'mono', 'weight' => 950, 'caps' => true);
	$rows['edge-unknown'] = array('radius' => 3, 'btn_radius' => 1, 'shadow' => 'neon', 'border' => 0, 'heading' => 'script', 'weight' => 50, 'caps' => false);
	$rows['edge-empty'] = array();
	return $rows;
}

function test_design_look_drawing_every_look_has_every_key()
{
	$keys = array_keys(pg_design_plain_look_preview());
	foreach (pg_design_looks() as $key => $look) {
		foreach ($keys as $field) {
			pg_assert_true(isset($look['preview']) && array_key_exists($field, $look['preview']), 'preview of ' . $key . ' has ' . $field);
		}
	}
}

// The rows tried one key at a time against Plain Bootstrap.
function design_look_drawing_test_changes()
{
	$base = pg_design_plain_look_preview();
	$rows = array();
	$changes = array(
		'radius'     => 20,
		'btn_radius' => 99,
		'shadow'     => 'hard',
		'border'     => 0,
		'heading'    => 'serif',
		'weight'     => 800,
		'caps'       => true,
	);
	foreach ($changes as $field => $value) {
		$pv = $base;
		$pv[$field] = $value;
		$rows['change-' . $field] = $pv;
	}
	$pv = $base;
	$pv['radius'] = 0;
	$pv['btn_radius'] = 0;
	$rows['square'] = $pv;
	return $rows;
}

// Every row drawn by _sdLookDrawing() under Node, plus '@null' for no
// preview; null when Node is missing (CI has it).
function design_look_drawing_test_draw()
{
	static $got = false;
	if ($got !== false) return $got;
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return $got = null;
	$js = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cut = function ($from, $to) use ($js) {
		$start = strpos($js, $from);
		$end = $start === false ? false : strpos($js, $to, $start);
		pg_assert_true($start !== false && $end !== false, 'the core holds ' . trim($from));
		return ($start === false || $end === false) ? '' : substr($js, $start, $end - $start + strlen($to));
	};
	$rows = array_merge(design_look_drawing_test_previews(), design_look_drawing_test_changes());
	$script = "'use strict';\n"
		. $cut('    var _SD_PLAIN_LOOK_PREVIEW = {', "};\n")
		. $cut('    function _sdLookDrawing(pv) {', "\n    }\n")
		. 'var rows = ' . json_encode($rows) . ";\n"
		. "var out = {};\n"
		. "Object.keys(rows).forEach(function (k) { out[k] = _sdLookDrawing(Array.isArray(rows[k]) ? {} : rows[k]); });\n"
		. "out['@null'] = _sdLookDrawing(null);\n"
		. "process.stdout.write(JSON.stringify(out));\n";
	$file = tempnam(sys_get_temp_dir(), 'pglook');
	file_put_contents($file, $script);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true($code === 0 && is_array($got), 'the drawing runs: ' . substr(implode("\n", $lines), 0, 300));
	return $got = is_array($got) ? $got : array();
}

function test_design_look_drawing_is_one_small_svg()
{
	$got = design_look_drawing_test_draw();
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the drawing is checked in CI');
		return;
	}
	foreach (array_keys(design_look_drawing_test_previews()) as $key) {
		$svg = isset($got[$key]) ? (string)$got[$key] : '';
		pg_assert_same(0, strpos($svg, '<svg class="pg-look-drawing" viewBox="0 0 48 32"'), $key . ' starts as the 48×32 drawing');
		pg_assert_same(1, substr_count($svg, '</svg>'), $key . ' is one SVG');
		pg_assert_true(substr($svg, -6) === '</svg>', $key . ' ends with the SVG');
		pg_assert_true(!preg_match('/NaN|INF|undefined|null|-0[^.]/', $svg), $key . ' has no broken number');
		pg_assert_true(strpos($svg, '#') === false, $key . ' is drawn in currentColor only');
	}
	pg_assert_same(isset($got['plain']) ? $got['plain'] : '', isset($got['@null']) ? $got['@null'] : null, 'no preview draws Plain Bootstrap');
}

function test_design_look_drawing_follows_each_key()
{
	$got = design_look_drawing_test_draw();
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the drawing is checked in CI');
		return;
	}
	$plain = isset($got['plain']) ? $got['plain'] : '';
	foreach (array_keys(design_look_drawing_test_changes()) as $key) {
		if (strpos($key, 'change-') !== 0) continue;
		pg_assert_true(isset($got[$key]) && $got[$key] !== $plain, substr($key, 7) . ' changes the drawing');
	}
	pg_assert_contains('a2.5 2.5 0 0 1 2.5 2.5', isset($got['change-btn_radius']) ? $got['change-btn_radius'] : '', 'a pill button has round ends');
	$square = isset($got['square']) ? $got['square'] : '';
	pg_assert_contains('rx="0"', $square, 'a square look draws a square card');
	pg_assert_contains('M9 19h15v5h-15z', $square, 'a square look draws a square button');
}

// The template chooser's look pills went with the theme picker, whose look
// cards draw a small page (PGThemePicker.page()); the Themes tab keeps the
// drawing.
function test_design_look_drawing_is_shown_in_the_themes_tab()
{
	$picker = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_true(strpos($picker, 'pg-look-drawing') === false, 'the template chooser wears the theme picker');
	$themes = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php');
	pg_assert_true(strpos($themes, 'function pg_design_look_drawing(') === false, 'the PHP drawing went with the template chooser\'s look pills');
	$part = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_theme.js');
	pg_assert_contains("_sdLookDrawingOf(_sdThemeValue('look'))", $part, 'the Themes tab head row draws the design\'s look');
	pg_assert_true(strpos($part, 'bi-brush sd-theme-head-icon') === false, 'the brush icon gave way to the drawing');
}
