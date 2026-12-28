<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The spacing bands of the designer's canvas guides
 * (assets/js/pg_canvas_bands.js, window.PGCanvasBands): the bands and
 * handles around a frame, a handle's growth, the arrow keys' steps, Shift
 * and Alt, the value label's place and the canvas width's screen size; and
 * the part that draws them (style_designer_bands.js), loaded on first use.
 * Runs in Node; skipped where Node cannot run.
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

// Runs `$code` in Node with window.PGCanvasBands loaded as C; its `out`
// comes back decoded. Null when Node cannot run.
function canvas_bands_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = "var window = {};\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_canvas_bands.js') . "\n"
		. "var C = window.PGCanvasBands, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = @tempnam(sys_get_temp_dir(), 'pgcb');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The drawing's card: a 200 x 120 frame at 120, 44, bottom margin 24,
// padding 16 on every side, at 100 %.
function test_canvas_bands_layout_draws_the_drawing_card()
{
	$res = canvas_bands_test_node('out = C.layout({ left: 120, top: 44, right: 320, bottom: 164 },'
		. ' { top: 0, right: 0, bottom: 24, left: 0 }, { top: 16, right: 16, bottom: 16, left: 16 }, 1, false);');

	if ($res === null) {
		return;
	}

	$outer = array();
	foreach ($res['outer'] as $o) {
		$outer[$o['side']] = $o;
	}
	$inner = array();
	foreach ($res['inner'] as $o) {
		$inner[$o['side']] = $o;
	}

	pg_assert_same(array('t', 'e', 'b', 's'), array_keys($outer), 'four outer sides in order');
	pg_assert_same(array('left' => 120, 'top' => 164, 'right' => 320, 'bottom' => 188), $outer['b']['band'], 'the bottom margin band under the frame');
	pg_assert_same(array('kind' => 'm', 'side' => 'b', 'x' => 220, 'y' => 188, 'axis' => 'x', 'faint' => false), $outer['b']['handle'], 'its handle on the band\'s outer edge');
	pg_assert_true($outer['t']['handle']['faint'], 'no top margin: a faint handle');
	pg_assert_same(44, $outer['t']['handle']['y'], 'on the frame\'s own edge');
	pg_assert_same(320, $outer['e']['handle']['x'], 'the end handle on the right edge');
	pg_assert_same('y', $outer['s']['handle']['axis'], 'a side handle stands upright');
	pg_assert_same(104, $outer['s']['handle']['y'], 'at the middle of the content height');

	pg_assert_same(array('left' => 120, 'top' => 44, 'right' => 320, 'bottom' => 60), $inner['t']['band'], 'the top padding band inside');
	pg_assert_same(60, $inner['t']['handle']['y'], 'its handle on the inner edge');
	pg_assert_same(148, $inner['b']['handle']['y'], 'the bottom one too');
	pg_assert_same(array('left' => 120, 'top' => 60, 'right' => 136, 'bottom' => 148), $inner['s']['band'], 'side bands between the top and bottom bands');
	pg_assert_same(136, $inner['s']['handle']['x'], 'the start handle on its inner edge');
	pg_assert_same(304, $inner['e']['handle']['x'], 'the end handle on its inner edge');
}

// Zoom draws the bands larger; a side with no padding gets a faint handle
// just inside the frame, apart from the faint outer one; RTL swaps start and
// end; a negative margin draws no band.
function test_canvas_bands_layout_zoom_zero_and_rtl()
{
	$res = canvas_bands_test_node('var b = { left: 100, top: 100, right: 300, bottom: 200 };'
		. ' var z = C.layout(b, { top: 8, right: 0, bottom: 0, left: -16 }, {}, 2, false);'
		. ' var r = C.layout(b, { top: 0, right: 0, bottom: 0, left: 24 }, {}, 1, true);'
		. ' out = { zt: z.outer[0].band, zs: z.outer[3], pt: z.inner[0].handle, rs: r.outer[3], re: r.outer[1] };');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('left' => 100, 'top' => 84, 'right' => 300, 'bottom' => 100), $res['zt'], '8 px at 200 % is 16 screen px');
	pg_assert_same(100, $res['zs']['band']['left'], 'a negative margin draws no band');
	pg_assert_true($res['zs']['handle']['faint'], 'and a faint handle');
	pg_assert_true($res['pt']['faint'], 'no padding: faint');
	pg_assert_same(106, $res['pt']['y'], 'the faint inner handle sits one handle inside');
	pg_assert_same('right', $res['rs']['edge'], 'RTL: the start is the right edge');
	pg_assert_true($res['rs']['handle']['faint'], 'the right edge has no margin');
	pg_assert_same('left', $res['re']['edge'], 'RTL: the end is the left edge');
	pg_assert_same(76, $res['re']['handle']['x'], 'the left margin is the end\'s');
}

// An outer handle grows outwards, an inner one inwards, in page pixels.
function test_canvas_bands_growth_by_edge_and_kind()
{
	$res = canvas_bands_test_node('out = ['
		. ' C.growth("m", "bottom", 0, 24, 1),'
		. ' C.growth("m", "top", 0, 24, 1),'
		. ' C.growth("m", "left", -10, 0, 1),'
		. ' C.growth("m", "right", 10, 0, 2),'
		. ' C.growth("p", "top", 0, 8, 1),'
		. ' C.growth("p", "right", 8, 0, 1),'
		. ' C.growth("p", "bottom", 0, 0, 1)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(24, -24, 10, 5, 8, -8, 0), $res, 'growth per edge, kind and zoom');
}

// Arrows step one scale step and stop at 0 and 5; an unknown value starts
// at 0. Shift adds the opposite side, Alt all four.
function test_canvas_bands_keys_and_reach()
{
	$res = canvas_bands_test_node('out = ['
		. ' C.keyStep("3", 1), C.keyStep("3", -1), C.keyStep("5", 1), C.keyStep("0", -1), C.keyStep("auto", 1), C.keyStep("", -1),'
		. ' C.reach("t", false, false), C.reach("b", true, false), C.reach("s", true, false), C.reach("e", true, true)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('4', '2', '5', '0', '1', '0', 'one', 'tb', 'se', 'all'), $res, 'key steps and reach');
}

// The value label goes below right of the pointer and flips at the layer's
// right or bottom edge.
function test_canvas_bands_label_flips_at_the_edge()
{
	$res = canvas_bands_test_node('out = ['
		. ' C.labelAt(100, 100, 60, 20, 400, 300),'
		. ' C.labelAt(380, 100, 60, 20, 400, 300),'
		. ' C.labelAt(100, 290, 60, 20, 400, 300),'
		. ' C.labelAt(5, 5, 60, 20, 50, 20)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('x' => 112, 'y' => 112), $res[0], 'below right');
	pg_assert_same(array('x' => 308, 'y' => 112), $res[1], 'flipped left at the right edge');
	pg_assert_same(array('x' => 112, 'y' => 258), $res[2], 'flipped up at the bottom edge');
	pg_assert_same(array('x' => 0, 'y' => 0), $res[3], 'kept inside a small layer');
}

// The canvas width names Bootstrap's screen size, as the bar's width text.
function test_canvas_bands_size_for_width()
{
	$res = canvas_bands_test_node('out = [375, 575, 576, 768, 991, 992, 1200, 1399, 1400, 1920].map(C.sizeFor);');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('xs', 'xs', 'sm', 'md', 'md', 'lg', 'xl', 'xl', 'xxl', 'xxl'), $res, 'sizes by width');
}

// The scale is Bootstrap 5.3's spacers; the nearest step takes the smaller
// on a tie.
function test_canvas_bands_scale_and_nearest_step()
{
	$res = canvas_bands_test_node('var sc = C.scale(16); out = [sc, C.scale(0)[5], C.nearestStep(48, sc), C.nearestStep(6, sc), C.nearestStep(-5, sc), C.nearestStep(100, sc)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(0, 4, 8, 16, 24, 48), $res[0], 'the six steps at 16 px');
	pg_assert_same(48, $res[1], 'no root size reads as 16');
	pg_assert_same(array('step' => '5', 'px' => 48), $res[2], 'exact step');
	pg_assert_same('1', $res[3]['step'], 'a tie takes the smaller');
	pg_assert_same('0', $res[4]['step'], 'below 0 is 0');
	pg_assert_same('5', $res[5]['step'], 'above the scale is its top');
}

// A side with no spacing, or less than a handle, keeps its inner handle a
// handle's thickness inside the frame, so the outer and inner pills never
// overlap (#11921): at 50 % a 4 px padding is 2 screen px.
function test_canvas_bands_inner_handle_clears_the_outer()
{
	$res = canvas_bands_test_node('var b = { left: 100, top: 100, right: 300, bottom: 200 };'
		. ' var L = C.layout(b, { top: 0, right: 0, bottom: 0, left: 0 }, { top: 4, right: 4, bottom: 4, left: 30 }, 0.5, false);'
		. ' out = { t: L.inner[0].handle, e: L.inner[1].handle, b: L.inner[2].handle, s: L.inner[3].handle, ot: L.outer[0].handle };');

	if ($res === null) {
		return;
	}

	pg_assert_same(106, $res['t']['y'], 'top: one handle inside, not at the 2 px edge');
	pg_assert_false($res['t']['faint'], 'still drawn as set');
	pg_assert_same(294, $res['e']['x'], 'end: one handle inside');
	pg_assert_same(194, $res['b']['y'], 'bottom: one handle inside');
	pg_assert_same(115, $res['s']['x'], 'a wider padding keeps its band edge');
	pg_assert_same(100, $res['ot']['y'], 'the outer handle stays on the frame');
}

// A change starts where the band shows it: a scale step when the value is
// one, an automatic margin as 'auto', any other value as '' (#11921).
function test_canvas_bands_start_step()
{
	$res = canvas_bands_test_node('var sc = C.scale(16); out = [C.startStep(24, sc, false), C.startStep(186, sc, true), C.startStep(12, sc, false), C.startStep(24.3, sc, false), C.startStep(-4, sc, false)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('step' => '4', 'px' => 24), $res[0], 'on the scale');
	pg_assert_same(array('step' => 'auto', 'px' => 186), $res[1], 'automatic');
	pg_assert_same(array('step' => '', 'px' => 12), $res[2], 'off the scale');
	pg_assert_same('4', $res[3]['step'], 'rounding is still the step');
	pg_assert_same(array('step' => '0', 'px' => 0), $res[4], 'below 0 is 0');
}

// A drag from an automatic margin of 186 px keeps 'auto' until a scale step
// is nearer; outwards it stays (#11921).
function test_canvas_bands_nearest_step_from_auto()
{
	$res = canvas_bands_test_node('var sc = C.scale(16), a = { step: "auto", px: 186 };'
		. ' out = [C.nearestStep(186, sc, a), C.nearestStep(240, sc, a), C.nearestStep(126, sc, a), C.nearestStep(110, sc, a), C.nearestStep(117, sc, { step: "4", px: 24 })];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('step' => 'auto', 'px' => 186), $res[0], 'at the start');
	pg_assert_same('auto', $res[1]['step'], 'outwards it stays');
	pg_assert_same('auto', $res[2]['step'], '60 px in it stays');
	pg_assert_same(array('step' => '5', 'px' => 48), $res[3], 'nearer to 48 it takes step 5');
	pg_assert_same('5', $res[4]['step'], 'a scale step as the start adds nothing');
}

// The arrows from a start off the scale go to the next scale step that way;
// none that way keeps it (#11921).
function test_canvas_bands_key_step_from()
{
	$res = canvas_bands_test_node('var sc = C.scale(16), a = { step: "auto", px: 186 }, o = { step: "", px: 12 };'
		. ' out = [C.keyStepFrom(a, -1, sc), C.keyStepFrom(a, 1, sc), C.keyStepFrom(o, 1, sc), C.keyStepFrom(o, -1, sc), C.keyStepFrom({ step: "3", px: 16 }, 1, sc)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('step' => '5', 'px' => 48), $res[0], 'inwards from auto: step 5');
	pg_assert_same(array('step' => 'auto', 'px' => 186), $res[1], 'outwards from auto: stays');
	pg_assert_same(array('step' => '3', 'px' => 16), $res[2], '12 up: 16');
	pg_assert_same(array('step' => '2', 'px' => 8), $res[3], '12 down: 8');
	pg_assert_same(array('step' => '4', 'px' => 24), $res[4], 'a scale step steps as before');
}

// The bands are a part of their own: the modules first, the part last; the
// core only asks it to draw or hide, handing it a host.
function test_canvas_bands_are_a_part()
{
	$parts = pg_designer_parts();
	$bundles = pg_js_bundles();
	pg_assert_same('assets/js/style_designer_bands.min.js', isset($parts['bands']) ? $parts['bands'] : null, 'bands is a part');
	$files = $bundles['assets/js/style_designer_bands.min.js'];
	pg_assert_true(in_array('assets/js/pg_canvas_bands.js', $files, true), 'the band module is in it');
	pg_assert_false(in_array('assets/js/pg_spacing_box.js', $files, true), 'what the Spacing box writes comes with its own part');
	pg_assert_false(in_array('assets/js/pg_canvas_guides.js', $files, true), 'the guides\' geometry belongs to the Measure part');
	pg_assert_same('assets/js/style_designer_bands.js', end($files), 'the part last');

	pg_assert_same('always', pg_designer_part_files()['bands']['when'], 'the screen hands the part over');

	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("_sdPartCall('bands', 'draw', [_sdBandsHost(node)])", $core, 'the core draws through the part');
	pg_assert_contains("_sdPartLoad('spacing').then(", $core, 'after the Spacing box\'s part, which brings PGSpacingBox');
	pg_assert_contains("_sdPartApis.bands.hide()", $core, 'and hides it once loaded');
}

// The part may run before the Spacing box's part (the Side by side mirrors
// load it at start): it reads PGSpacingBox when a change writes, never once
// in its factory, and the mirrors' first-use line asks the part 'tour',
// which brings PGDesignerTour, not 'bands' (#11921).
function test_canvas_bands_read_the_spacing_box_late()
{
	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_bands.js');
	pg_assert_false(strpos($part, 'var B = window.PGSpacingBox') !== false, 'not taken once in the factory');
	pg_assert_false((bool) preg_match('/\\bB\\.(read|sides|write)\\(/', $part), 'no use of a captured B');
	pg_assert_contains('window.PGSpacingBox', $part, 'read where it is used');

	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_false(strpos($core, "tour: function () { return _sdPartLoad('bands'); }") !== false, 'the mirrors do not load the bands for the tour');
	pg_assert_contains("tour: function () { return _sdPartCall('tour', 'model', []); }", $core, 'they ask the tour part');
}

// The drawing's row (G3): 626 px wide at 36, gutter 12 px; its twelve
// columns are drawn half a gutter in from each column line.
function test_canvas_bands_column_grid()
{
	$res = canvas_bands_test_node('var g = C.colGrid({ left: 36, top: 40, right: 662, bottom: 210 }, 12, 12);'
		. ' out = [g.length, g[0], g[11], C.colGrid({ left: 0, top: 0, right: 0, bottom: 10 }, 12, 12).length];');

	if ($res === null) {
		return;
	}

	pg_assert_same(12, $res[0], 'twelve columns');
	pg_assert_same(42.0, round($res[1]['left'], 2), 'the first starts half a gutter in');
	pg_assert_same(82.17, round($res[1]['right'], 2), 'and ends half a gutter before its line');
	pg_assert_same(40, $res[1]['top'], 'as high as the row');
	pg_assert_same(210, $res[1]['bottom'], 'down to its bottom');
	pg_assert_same(656.0, round($res[2]['right'], 2), 'the last ends half a gutter before the row\'s end');
	pg_assert_same(0, $res[3], 'a row with no width draws none');
}

// The selected column's end edge steps from column line to column line:
// "6 of 12" in the drawing, at least 1, at most 12 (a wider column falls
// to the next line, as Bootstrap lays it out); RTL counts from the right.
function test_canvas_bands_column_span()
{
	$res = canvas_bands_test_node('var row = { left: 36, top: 40, right: 662, bottom: 210 };'
		. ' var col = { left: 42, top: 56, right: 343, bottom: 194 };'
		. ' var rcol = { left: 355, top: 56, right: 656, bottom: 194 };'
		. ' out = [C.colSpan(col, 349, row, 12, 12, false), C.colSpan(col, 60, row, 12, 12, false), C.colSpan(col, 2000, row, 12, 12, false),'
		. ' C.colSpan(col, 380, row, 12, 12, false), C.colSpan(rcol, 349, row, 12, 12, true), C.colSpan(col, 349, { left: 0, top: 0, right: 0, bottom: 0 }, 12, 12, false),'
		. ' C.colSpanOf(313, 626, 12), C.colSpanOf(0, 626, 12), C.colSpanOf(900, 626, 12)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(6, $res[0], 'six columns at the drawing\'s pointer');
	pg_assert_same(1, $res[1], 'never below one column');
	pg_assert_same(12, $res[2], 'never above twelve');
	pg_assert_same(7, $res[3], 'the nearest column line');
	pg_assert_same(6, $res[4], 'right to left from the column\'s right edge');
	pg_assert_same(0, $res[5], 'no row width, no span');
	pg_assert_same(6, $res[6], 'a column\'s width read back as its span');
	pg_assert_same(1, $res[7], 'at least one');
	pg_assert_same(12, $res[8], 'at most twelve');
}

// Equal gaps (G3): the paragraph's bottom gap is 24 like the gap above, so
// both are marked; only siblings on the dragged axis count.
function test_canvas_bands_equal_gap()
{
	$res = canvas_bands_test_node('var above = { left: 60, top: 20, right: 360, bottom: 70 }, sel = { left: 60, top: 94, right: 360, bottom: 144 },'
		. ' below = { left: 60, top: 168, right: 360, bottom: 218 }, far = { left: 60, top: 180, right: 360, bottom: 230 },'
		. ' aside = { left: 400, top: 168, right: 500, bottom: 218 };'
		. ' out = [C.equalGap(sel, [above, below], "bottom", 1), C.equalGap(sel, [above, below], "top", 1), C.equalGap(sel, [above, far], "bottom", 1),'
		. ' C.equalGap(sel, [above], "bottom", 1), C.equalGap(sel, [above, aside], "bottom", 1), C.equalGap(sel, [above, below], "left", 1),'
		. ' C.equalGap({ left: 120, top: 188, right: 720, bottom: 288 }, [{ left: 120, top: 40, right: 720, bottom: 140 }, { left: 120, top: 336, right: 720, bottom: 436 }], "bottom", 2)];');

	if ($res === null) {
		return;
	}

	$m = $res[0];
	pg_assert_same(24, $m['gap']['value'], 'the gap being dragged in page pixels');
	pg_assert_same(array(144, 168), array($m['gap']['from'], $m['gap']['to']), 'between the selection and the one below');
	pg_assert_same(24, $m['match']['value'], 'the gap above is as wide');
	pg_assert_same(array(70, 94), array($m['match']['from'], $m['match']['to']), 'between the one above and the selection');
	pg_assert_same('y', $m['gap']['axis'], 'drawn down the page');
	pg_assert_true($m['gap']['at'] > 360, 'beside the boxes, not over them');
	pg_assert_same('above', $m['where'], 'named for the label');
	pg_assert_same('below', $res[1]['where'], 'dragging the top finds the gap below');
	pg_assert_same(null, $res[2], 'a gap of another width marks nothing');
	pg_assert_same(null, $res[3], 'no neighbour on the dragged side, nothing');
	pg_assert_same(null, $res[4], 'a box beside, not under, is no neighbour');
	pg_assert_same(null, $res[5], 'on the other axis there are no siblings');
	pg_assert_same(24, $res[6]['gap']['value'], 'page pixels at zoom 2');
	pg_assert_same('above', $res[6]['where'], 'and the match at zoom 2');
}

// A matched step holds a moment: the pointer must pass the next step by a
// few pixels more before the value leaves it.
function test_canvas_bands_hold_step()
{
	$res = canvas_bands_test_node('var held = { step: "4", px: 24 }, next = { step: "5", px: 48 };'
		. ' out = [C.hold(37, held, next, 8), C.hold(40, held, next, 8), C.hold(37, null, next, 8), C.hold(20, held, held, 8)];');

	if ($res === null) {
		return;
	}

	pg_assert_same('4', $res[0]['step'], 'held while the next step is not clearly nearer');
	pg_assert_same('5', $res[1]['step'], 'let go once it is');
	pg_assert_same('5', $res[2]['step'], 'nothing held, the nearest step');
	pg_assert_same('4', $res[3]['step'], 'the held step itself');
}

// The column handle and the equal-gap marks live in the bands part; the
// core hands a column's host only for a column in a row, and its commit
// writes the column control's width for the size the canvas shows.
function test_canvas_bands_column_handle_and_gaps_in_the_part()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_bands.js');
	pg_assert_contains('sd-cgb-col', $js, 'a column handle');
	pg_assert_contains('sd-cgb-gc', $js, 'the twelve columns drawn over the row');
	pg_assert_contains('C.colSpan(', $js, 'the span under the pointer');
	pg_assert_contains('host.col.commit(', $js, 'written through the core');
	pg_assert_contains("_sdT('{var} of 12'", $js, 'the "6 of 12" label');
	pg_assert_contains('C.equalGap(', $js, 'equal gaps while a spacing handle moves');
	pg_assert_contains('C.hold(', $js, 'the handle holds at an equal gap');
	pg_assert_contains("_sdT('the gap above')", $js, 'the label names the gap');
	pg_assert_false((bool) preg_match('/\bdoc\.(createElement|body\.appendChild)/', $js), 'nothing is put into the canvas\' page');

	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($core, '    function _sdBandsCol(node)');
	pg_assert_true($from !== false, 'the core gives a column\'s host');
	$fn = substr($core, (int) $from, 1600);
	pg_assert_contains("node.type !== 'col'", $fn, 'only for a column');
	pg_assert_contains("parent.type !== 'row'", $fn, 'in a row');
	pg_assert_contains('saveState();', $fn, 'one undo step');
	pg_assert_contains('node.props[size] = ', $fn, 'the column control\'s width for the size');
	pg_assert_contains('host.col = _sdBandsCol(node);', $core, 'handed with the bands\' host');
	pg_assert_contains('host.siblings = ', $core, 'the siblings for the equal gaps');
}

// A drag whose release the handle did not hear (the button let go outside
// the window, a capture lost) ends: the next move without the main button
// held writes as a release, a lost capture puts the value back. Before,
// the drag went on following the pointer with no button held and every
// handle refused the next drag (S.live stayed set).
function test_canvas_bands_drag_ends_without_its_release()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_bands.js');

	pg_assert_true(strpos($js, 'function _bdLetGo(ev) {') !== false, 'a move with the main button no longer held is told');
	pg_assert_true(strpos($js, "return typeof ev.buttons === 'number' && !(ev.buttons & 1);") !== false, 'from the buttons held');
	pg_assert_same(2, substr_count($js, "if (_bdLetGo(ev)) { up({ type: 'pointerup' }); return; }"), 'the spacing and the column handle end as a release');
	pg_assert_same(2, substr_count($js, "h.addEventListener('lostpointercapture', up);"), 'both end on a lost capture');
	pg_assert_same(2, substr_count($js, "h.removeEventListener('lostpointercapture', up);"), 'and drop that listener with the others');
}

// A panel docked or a column resized moves a canvas of a fixed width
// without resizing its window, so no canvas draw follows: the bands and
// the layout lines follow the canvas area's size themselves while shown,
// and drop the observer with their other listeners.
function test_canvas_bands_and_lines_follow_the_area_size()
{
	$bands = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_bands.js');
	$guides = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_guides.js');

	pg_assert_true(strpos($bands, 'S.ro = new ResizeObserver(_bdAreaScroll);') !== false && strpos($bands, 'S.ro.observe(area);') !== false, 'the bands observe the area');
	pg_assert_same(2, substr_count($bands, 'if (S.ro) { S.ro.disconnect(); S.ro = null; }'), 'and let it go with the area or on hide');
	pg_assert_true(strpos($guides, 'L.ro = new ResizeObserver(linesSoon);') !== false && strpos($guides, 'L.ro.observe(area);') !== false, 'the lines observe the area');
	pg_assert_true(strpos($guides, 'if (L.ro) { L.ro.disconnect(); L.ro = null; }') !== false, 'and let it go when they end');
}

// The bands of a selection that is gone before the part has loaded are not
// drawn: the first selection of a visit waits for the part, and an
// emptied selection could not hide what was not loaded yet, so the old
// element's bands came up once the load ended (#12004).
function test_canvas_bands_skip_a_selection_gone_while_loading()
{
	$core = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$fns = '';

	foreach (array('_sdNoOwnBox', '_sdLookInMarkup', '_sdBandsNode', '_sdBandsDraw') as $name) {
		$start = strpos($core, "\n    function " . $name . '(');
		$end = ($start === false) ? false : strpos($core, "\n    }\n", $start);

		if (!pg_assert_true($end !== false, 'the core has ' . $name . '()')) {
			return;
		}

		$fns .= substr($core, $start, $end - $start + 6) . "\n";
	}

	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	// Each part loads when the script says so; a promise settles a tick later.
	$script = 'var A = { _id: "a", type: "div", props: {} }, B = { _id: "b", type: "div", props: {} };'
		. 'var selectedNode = null, selectedNodes = [], canvasDoc = { body: {} }, canvasIframe = {}, _collab = { mayEdit: true }, _sdProto = { open: false }, dragData = null;'
		. 'function _sdGuidesOff() { return false; } function _sdUsesBootstrap() { return true; }'
		. 'function _sdPanelLockReason() { return ""; } function _sdCanvasInnerOf() { return {}; }'
		. 'function _sdBandsHost(n) { return n._id; } function _sdPartFailed(e) { draws.push("failed: " + e); }'
		. 'var draws = [], hides = 0, loaded = {}, waits = {};'
		. 'var _sdPartApis = { bands: { draw: function (h) { draws.push(h); }, hide: function () { hides++; } } };'
		. 'function _sdPartLoaded(n) { return !!loaded[n]; }'
		. 'function _sdPartLoad(n) { if (!waits[n]) { var go; waits[n] = new Promise(function (ok) { go = ok; }).then(function () { loaded[n] = true; }); waits[n].go = go; } return waits[n]; }'
		. 'function _sdPartCall(n, m, a) { return _sdPartLoad(n).then(function () { return _sdPartApis[n][m].apply(null, a); }); }'
		. "\n" . $fns . "\n"
		. 'var tick = function () { return new Promise(function (ok) { setTimeout(ok, 0); }); };'
		. 'selectedNode = A; selectedNodes = [A]; _sdBandsDraw();'
		. 'selectedNode = null; selectedNodes = []; _sdBandsDraw();'
		. '_sdPartLoad("spacing").go(); _sdPartLoad("bands").go();'
		. 'tick().then(function () {'
		. ' var gone = draws.slice();'
		. ' selectedNode = B; selectedNodes = [B]; _sdBandsDraw();'
		. ' return tick().then(function () {'
		. '  var shown = draws.slice();'
		. '  selectedNode = null; selectedNodes = []; _sdBandsDraw();'
		. '  console.log(JSON.stringify({ gone: gone, shown: shown, hides: hides }));'
		. ' });'
		. '});';
	$file = (string) tempnam(sys_get_temp_dir(), 'pgcb');
	file_put_contents($file, $script . "\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$res = json_decode(implode("\n", $out), true);

	if (!pg_assert_true(is_array($res), 'JSON from Node')) {
		return;
	}

	pg_assert_same(array(), $res['gone'], 'an element no longer selected gets no bands');
	pg_assert_same(array('b'), $res['shown'], 'the next selection is drawn');
	pg_assert_same(1, $res['hides'], 'and hidden once emptied');
}

// A design without Bootstrap gets the bands too (CD2): the core's
// condition has no Bootstrap test, the column handle stays Bootstrap's,
// and the part writes a step as a CSS length through PGSpacingCss for the
// size the canvas shows; the label then shows pixels without a step.
function test_canvas_bands_in_a_design_without_bootstrap()
{
	$core = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$start = strpos($core, "\n    function _sdBandsNode(");
	$end = ($start === false) ? false : strpos($core, "\n    }\n", $start);

	if (!pg_assert_true($end !== false, 'the core has _sdBandsNode()')) {
		return;
	}

	pg_assert_false(strpos(substr($core, $start, $end - $start), '_sdUsesBootstrap()') !== false, 'no Bootstrap condition on the bands');

	$start = strpos($core, "\n    function _sdBandsCol(");
	$end = ($start === false) ? false : strpos($core, "\n    }\n", $start);

	if (pg_assert_true($end !== false, 'the core has _sdBandsCol()')) {
		pg_assert_contains("if (node.type !== 'col' || !_sdUsesBootstrap()) return null;", substr($core, $start, $end - $start), 'the column handle is Bootstrap\'s');
	}

	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_bands.js');
	pg_assert_contains('function _bdCss() { return window.PGSpacingCss; }', $part, 'the CSS writer read where it is used');
	pg_assert_contains('_bdCss().change(', $part, 'a change written as the Spacing box writes CSS');
	pg_assert_contains('_bdCss().stepValue(', $part, 'a step as a CSS length');
	pg_assert_contains('_bdCss().readEl(', $part, 'auto read from the CSS');
	pg_assert_contains('host.css.commit(', $part, 'through the CSS host\'s commit');
	pg_assert_contains('var name = S.host && S.host.css && step !== \'auto\' ? \'\' :', $part, 'no step number without Bootstrap');
}

// The screen size a handle writes is the one the canvas' media queries
// match: the frame's window width, its scrollbar counted, as
// `@media (min-width: …)` counts it. The <html> box's clientWidth leaves a
// classic scrollbar out (753 at a 768 px canvas), so a band at MD wrote
// SM, which the MD rule then beat.
function test_canvas_bands_size_counts_the_scrollbar()
{
	$core = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$start = strpos($core, "\n    function _sdBandsHost(");
	$end = ($start === false) ? false : strpos($core, "\n    }\n", $start);

	if (!pg_assert_true($end !== false, 'the core has _sdBandsHost()')) {
		return;
	}

	$body = substr($core, $start, $end - $start);
	pg_assert_contains('host.width = canvasDoc.defaultView.innerWidth', $body, 'the media-query width');
	pg_assert_false(strpos($body, 'host.width = canvasDoc.documentElement.clientWidth') !== false, 'not the width without the scrollbar');
}
