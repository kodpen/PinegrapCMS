<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the classic sample site's full screen slider before its script
 * runs: every theme keeps the slides in one place, so the section has the
 * slider's height from the start, and scripts.js ends that state before it
 * starts the sliders, also when the slider's own script is missing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_slider_height_file($name)
{
	return str_replace("\r", '', (string)file_get_contents(PG_FUNCTIONS_DIR . '/data/backups/english_default/files/' . $name));
}

function test_starter_slider_height_every_theme_keeps_one_place()
{
	$slides = '.cover.fullscreen.image-slider:not(.slider-ready) .slides';
	foreach (array('blue', 'foundrygreen', 'maroon', 'orange') as $theme) {
		$css = _test_slider_height_file('theme-' . $theme . '.css');
		$start = strpos($css, '@media (scripting: enabled) {');
		pg_assert_true($start !== false, "$theme: only where scripts run");
		$block = substr($css, (int)$start, (int)strpos($css, "\n}\n", (int)$start) - (int)$start);
		pg_assert_contains($slides . " {\n    display: grid;", $block, "$theme: one grid");
		pg_assert_contains($slides . " > li {\n    grid-area: 1 / 1;", $block, "$theme: one cell for every slide");
		pg_assert_contains($slides . " > li:nth-child(n+2) {\n    visibility: hidden;", $block, "$theme: the first slide shows");
		pg_assert_same(substr_count($css, ':not(.slider-ready)'), substr_count($block, ':not(.slider-ready)'), "$theme: nothing outside the block");
	}
}

function test_starter_slider_height_script_ends_the_waiting_state()
{
	$js = _test_slider_height_file('scripts.js');
	$ready = strpos($js, "$('.image-slider').addClass('slider-ready');");
	$check = strpos($js, "if ($.fn.flexslider) {\n        if( $('div.edit_mode').length ) {");
	pg_assert_true($ready !== false && $check !== false && $ready < $check, 'before the sliders start, and outside the check for the slider\'s script');
}
