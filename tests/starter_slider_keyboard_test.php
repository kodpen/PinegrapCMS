<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The starter design's sliders and the keyboard
 * (data/backups/english_default/files/scripts.js, slider_keyboard()): only the
 * slides that show take the focus, and a slider stands still while the focus
 * is in it. The dump's layouts carry no link without anything in it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/helpers/starter_dump.php');

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function starter_slider_keyboard_source()
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(pg_test_starter_path('english_default', 'files/scripts.js')));
}

// Runs $steps on a stand-in for FlexSlider's slider object after
// slider_keyboard() and answers its `out`; null without Node.
function starter_slider_keyboard_run($slider, $steps)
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

	$source = starter_slider_keyboard_source();
	$from = strpos($source, 'function slider_keyboard(slider) {');
	$to = strpos($source, "\n}\n", (int) $from);
	pg_assert_true($from !== false && $to !== false, 'the function is found');

	$script = strtr(<<<'JS'
"use strict";
var out = [], root = { contains: function (n) { return n === 'inside'; } };
function list(items) { return { each: function (f) { items.forEach(function (item, i) { f.call(item, i); }); return this; } }; }
var slides = [{}, {}, {}, {}, {}, {}], clones = [{}, {}], on = {}, log = [];
var slider = Object.assign({
    currentSlide: 0, count: slides.length, move: 1, visible: undefined, vars: { itemWidth: 0 }, playing: true, slides: list(slides),
    find: function () { return list(clones); },
    on: function (name, f) { (on[name] = on[name] || []).push(f); return slider; },
    pause: function () { slider.playing = false; log.push('pause'); },
    play: function () { slider.playing = true; log.push('play'); }
}, %slider%);
function fire(name, target) { (on[name] || []).forEach(function (f) { f.call(root, { relatedTarget: target }); }); }
function shown() { return slides.map(function (s) { return s.inert ? 0 : 1; }).join(''); }
%function%
slider_keyboard(slider);
%steps%
process.stdout.write(JSON.stringify(out));
JS
	, array('%slider%' => $slider, '%function%' => substr($source, (int) $from, (int) $to - (int) $from + 3), '%steps%' => $steps));

	$file = @tempnam(sys_get_temp_dir(), 'pgsliderkeys');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), 'the script ran: ' . implode(' ', $out));

	return $result;
}

function test_starter_slider_keyboard_only_the_slide_that_shows()
{
	$out = starter_slider_keyboard_run('{}', 'out.push(shown(), clones[0].inert && clones[1].inert); slider.currentSlide = 4; slider_keyboard(slider); out.push(shown());');

	if ($out !== null) {
		pg_assert_same(array('100000', true, '000010'), $out);
	}
}

// Four logos of six show; the last step moves only as far as there are logos.
function test_starter_slider_keyboard_logo_row()
{
	$out = starter_slider_keyboard_run('{ vars: { itemWidth: 200 }, visible: 4 }', 'out.push(shown()); [1, 2, 3].forEach(function (n) { slider.currentSlide = n; slider_keyboard(slider); out.push(shown()); }); slider.visible = 8; slider.currentSlide = 0; slider_keyboard(slider); out.push(shown());');

	if ($out !== null) {
		pg_assert_same(array('111100', '011110', '001111', '001111', '111111'), $out);
	}
}

function test_starter_slider_keyboard_stands_still_while_focused()
{
	$out = starter_slider_keyboard_run('{}', 'slider_keyboard(slider); fire("focusin"); fire("focusout", "inside"); fire("focusin"); out.push(log.join()); fire("focusout", null); out.push(log.join());'
		. ' log.length = 0; fire("focusin"); fire("click"); fire("focusout", null); out.push(log.join());'
		. ' log.length = 0; fire("focusin"); fire("focusout", null); out.push(log.join());');

	if ($out !== null) {
		pg_assert_same(array('pause', 'pause,play', 'pause', ''), $out, 'a used control ends the show, a slider that stands is not started');
	}
}

function test_starter_slider_keyboard_every_slider_has_it()
{
	$source = starter_slider_keyboard_source();
	$calls = preg_match_all('/\.flexslider\(\{(.*?)\n\s*\}\);/s', $source, $found);

	pg_assert_same(7, $calls, 'the sliders of the theme');

	foreach ($found[1] as $options) {
		pg_assert_contains('init: slider_keyboard', $options);
		pg_assert_true(preg_match('/after: slider_keyboard|after: function\(slider\)\{\s*slider_keyboard\(slider\);/', $options) === 1, 'after each move: ' . $options);
	}
}

function test_starter_slider_keyboard_no_link_without_anything_in_it()
{
	$dump = strtr((string) pg_test_read_source(pg_test_starter_path('english_default', 'sql.sql')), array('\\\\' => '\\', '\\"' => '"', '\\r' => "\r", '\\n' => "\n", '\\t' => "\t"));

	pg_assert_same(0, preg_match_all('~<a\s[^>]*\bhref=[^>]*>(?:\s|&nbsp;)*</a>~', $dump), 'an empty link in the dump');
}
