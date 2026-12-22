<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The designer's canvas guides part (assets/js/style_designer_guides.js, the
 * part 'guides'): a bundle of its own after the pure geometry, handed to
 * every editor, run the first time Alt is pressed with one element selected;
 * the core binds its key listener only while one element is selected, and
 * the part draws in a layer of the editor's own, never in the canvas' page.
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

function test_designer_guides_is_a_part_after_its_geometry()
{
	$parts = pg_designer_parts();
	pg_assert_same('assets/js/style_designer_guides.min.js', isset($parts['guides']) ? $parts['guides'] : null, 'the part guides');

	$bundles = pg_js_bundles();
	pg_assert_same(array('assets/js/pg_canvas_guides.js', 'assets/js/style_designer_guides.js'), $bundles['assets/js/style_designer_guides.min.js'], 'the geometry runs first');
	pg_assert_false(in_array('assets/js/style_designer_guides.js', $bundles['assets/js/style_designer.min.js'], true), 'not in the core bundle');

	pg_assert_same('always', pg_designer_part_files()['guides']['when'], 'handed to every editor');
}

function test_designer_guides_key_bound_only_with_one_selection()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($core, '    // ── Canvas guides: Measure');
	pg_assert_true($from !== false, 'the core has the Measure hook');
	$hook = substr($core, (int) $from, 3000);

	pg_assert_true(strpos($hook, 'selectedNodes.length <= 1') !== false, 'one element selected');
	pg_assert_true(strpos($hook, "_sdPartCall('guides', 'measure'") !== false, 'Alt runs the part');
	pg_assert_true(strpos($hook, "removeEventListener('keydown', _sdGuidesKey, true)") !== false, 'the listener is dropped again');
	pg_assert_same(3, substr_count($core, "        _sdGuidesSync();\n"), 'render(), renderSelectionOnly() and the Canvas guides switch keep the listener in step');
}

function test_designer_guides_part_draws_outside_the_page()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_guides.js');

	pg_assert_true(strpos($js, "StyleDesigner.definePart('guides', function (K) {") !== false, 'registers the part');
	pg_assert_true(strpos($js, "closest('.sd-canvas-wrapper')") !== false, 'the layer goes into the canvas wrapper of the editor');
	pg_assert_true(strpos($js, 'document.createElement(') !== false, 'built in the editor\'s document');
	pg_assert_false((bool) preg_match('/\bdoc\.(createElement|body\.appendChild)/', $js), 'nothing is put into the canvas\' page');
	pg_assert_true(strpos($js, "doc[fn]('mousemove', onMove, true)") !== false && strpos($js, 'listen(false)') !== false, 'the pointer is listened to only while measuring');
}

// "Canvas guides" in the View menu: on unless this browser turned it off,
// counted by the badge, its keys named under it; off, it keeps Measure, the
// bands and the layout lines away.
function test_designer_guides_switch_in_the_view_menu()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_true((bool) preg_match('/id="sd-vb-guides" role="menuitemcheckbox"[^\n]*_sdT\(\'Canvas guides\'\)/', $core), 'a switch row named Canvas guides');
	pg_assert_true(strpos($core, "_sdT('Measure: point at another element')) + '</span><kbd class=\"sd-vb-kbd\">Alt</kbd>") !== false, 'the Measure key under it');
	pg_assert_true(strpos($core, "_sdT('Layout lines')) + '</span><kbd class=\"sd-vb-kbd\">Shift+G</kbd>") !== false, 'the layout lines key under it');
	pg_assert_true(strpos($core, "'sd-vb-a11y', 'sd-vb-guides', ") !== false, 'the badge counts it');

	$from = strpos($core, '    // ── Canvas guides: the switch and the layout lines');
	pg_assert_true($from !== false, 'the core has the switch section');
	$sec = substr($core, (int) $from, 4000);
	pg_assert_true(strpos($sec, "localStorage.getItem(_SD_GUIDES_KEY) === '0'") !== false, 'on unless turned off in this browser');
	pg_assert_true(strpos($sec, "if (!on) _sdLinesShow(false);") !== false, 'off ends the layout lines');
	pg_assert_true(strpos($sec, "_sdPartCall('guides', 'lines'") !== false, 'the part draws the lines');

	pg_assert_true(strpos($core, '!dragData && !_sdGuidesOff() &&') !== false, 'off: no bands');
	pg_assert_true(strpos($core, "!(_sdProto && _sdProto.open) && !_sdGuidesOff() && _sdPartUrls('guides')") !== false, 'off: no Measure');
	pg_assert_same(2, substr_count($core, '_sdLinesKey(e)) { e.preventDefault(); return; }'), 'Shift+G from the editor and from the canvas');
	pg_assert_true(strpos($core, "['Shift+G',             _sdT('Layout lines')]") !== false, 'the shortcuts window lists it');
}

function test_designer_guides_lines_drawn_by_the_part_outside_the_page()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_guides.js');

	pg_assert_true(strpos($js, 'return { measure: measure, stop: stop, lines: lines, linesOff: linesOff };') !== false, 'the part answers lines and linesOff');
	pg_assert_true(strpos($js, 'G.layout(') !== false, 'from the pure layout');
	pg_assert_true(strpos($js, "L.layer.className = 'sd-gl-layer';") !== false, 'a layer of its own in the editor');
	pg_assert_true(strpos($js, "w[fn]('keydown', linesEsc, true);") !== false && strpos($js, 'linesListen(false);') !== false, 'Escape listened to only while the lines show');
}

// While a spacing or column handle is changed (the bands' layer is-live),
// Alt is the handle's "all four sides": Measure neither starts nor draws.
// Escape is the handle's: the layout lines leave it alone. Before, Escape
// on a stepped handle turned the lines off and left the value on the
// canvas, and Alt during a drag drew Measure's lines over the bands.
function test_designer_guides_leave_a_held_handle_alone()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_guides.js');
	$bands = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_bands.js');

	pg_assert_true(strpos($js, "return !!document.querySelector('.sd-cgb-layer.is-live');") !== false, 'a held handle is read from the bands\' layer');
	pg_assert_true(strpos($bands, "S.layer.classList.add('is-live');") !== false, 'which the bands mark while a change is under way');
	pg_assert_true(strpos($js, "if (!G || !host || !host.doc || !host.doc.defaultView || bandHeld()) return;") !== false, 'Measure does not start');
	pg_assert_true(strpos($js, '!sel.isConnected || bandHeld()) return clear();') !== false, 'nor draws');
	pg_assert_true(strpos($js, "if (e.key !== 'Escape' || !L || bandHeld()) return;") !== false, 'the lines leave the handle\'s Escape');
}

// A design without Bootstrap (!_sdUsesBootstrap()) draws its own content
// box and grid, never Bootstrap's container: the core hands the framework
// to the part, which looks for the content box only then.
function test_designer_guides_lines_without_bootstrap()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($core, '    // ── Canvas guides: the switch and the layout lines');
	$sec = substr($core, $from, 8000);
	pg_assert_true(strpos($sec, "bootstrap: _sdUsesBootstrap(),") !== false, 'the core says whether the design uses Bootstrap');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_guides.js');
	pg_assert_true(strpos($js, "if (L.host.bootstrap === false) {") !== false, 'the part draws a design without Bootstrap apart');
	pg_assert_true(strpos($js, 'G.contentLayout(pageBox, ') !== false, 'from its content box');
	pg_assert_true(strpos($js, 'G.layout(pageBox, {') !== false, 'a Bootstrap design keeps the container grid');
	pg_assert_true(strpos($js, "out.push(el('sd-gl-mid', ") !== false, 'the content box\'s centre line');
	pg_assert_true(strpos(pg_test_css_bundle_text('assets/css/style_designer.min.css'), '.sd-gl-mid') !== false, 'the centre line has its rule');
}
