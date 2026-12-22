<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for three faults of the photo gallery: the classic page's lightbox
 * scales a photo larger than the window down to it (ratio kept), so on a
 * phone the photo, its caption and the close button stay in view; the
 * classic album frames are sized once the album picture has loaded; the
 * Photo Gallery widget's starter draws its picture on the designer canvas.
 * ___fit_image_to_window() is cut out of jquery.lightbox-0.5.js and run
 * under Node (skipped on a machine without Node); the rest is read from the
 * sources.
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

function photo_gallery_pfc_lightbox_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/lib/lightbox/jquery.lightbox-0.5.js');
}

// Runs a JavaScript expression over ___fit_image_to_window(); null without Node.
function photo_gallery_pfc_fit($expr)
{
	$source = photo_gallery_pfc_lightbox_source();
	$from = strpos($source, "\t\tfunction ___fit_image_to_window(");
	pg_assert_true($from !== false, 'the lightbox has ___fit_image_to_window()');
	$to = strpos($source, "\n\t\t}\n", $from);
	pg_assert_true($to !== false, '___fit_image_to_window() has an end');

	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = substr($source, $from, $to - $from) . "\n\t\t}\n"
		. 'console.log(JSON.stringify(' . $expr . '));';
	$file = tempnam(sys_get_temp_dir(), 'pglbfit');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_photo_gallery_lightbox_fits_a_wide_photo_to_a_phone()
{
	// A 1600x1200 photo in a 390x844 window, 10 px border: 350 px wide.
	$fit = photo_gallery_pfc_fit('___fit_image_to_window(1600, 1200, 390, 844, 10)');

	if ($fit === null) {
		return;
	}

	pg_assert_same(array(350, 262), $fit, 'scaled to the window width, ratio kept');
}

function test_photo_gallery_lightbox_fits_a_tall_photo_to_the_window()
{
	// A 1000x3000 photo in a 1440x900 window: the height bounds it.
	$fit = photo_gallery_pfc_fit('[___fit_image_to_window(1000, 3000, 1440, 900, 10), ___fit_image_to_window(1000, 3000, 390, 844, 10)]');

	if ($fit === null) {
		return;
	}

	pg_assert_same(array(243, 730), $fit[0], 'scaled to the room under the top offset and over the caption');
	pg_assert_same(array(226, 679), $fit[1], 'a tall photo on a phone: the height bounds it');
}

function test_photo_gallery_lightbox_keeps_a_small_photo()
{
	$fit = photo_gallery_pfc_fit('___fit_image_to_window(300, 200, 390, 844, 10)');

	if ($fit === null) {
		return;
	}

	pg_assert_same(array(300, 200), $fit, 'never scaled up');
}

function test_photo_gallery_lightbox_box_sized_from_the_fit()
{
	$source = photo_gallery_pfc_lightbox_source();
	pg_assert_contains("var arrFit = ___fit_image_to_window(objImagePreloader.width, objImagePreloader.height, arrPageSizes[2], arrPageSizes[3], settings.containerBorderSize);", $source, 'the photo is fitted to the window');
	pg_assert_contains("software_\$('#lightbox-image').css({ width: arrFit[0], height: arrFit[1] });", $source, 'the picture is drawn at the fitted size');
	pg_assert_contains('_resize_container_image_box(arrFit[0],arrFit[1]);', $source, 'the box is sized from the fitted size');
	pg_assert_same(0, substr_count($source, '_resize_container_image_box(objImagePreloader.width,objImagePreloader.height)'), 'never from the natural size');
}

// The album frames take the picture's size only once it has loaded (or at
// once when it already has): measured 250 ms after start they were far
// taller than the picture. frontend.min.js is patched by hand, so both.
function test_photo_gallery_classic_album_frames_sized_on_load()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/frontend.src.js');
	$from = strpos($src, 'function software_init_photo_gallery(');
	pg_assert_true($from !== false, 'frontend.src.js has software_init_photo_gallery()');
	$body = substr($src, $from, strpos($src, "\nfunction ", $from + 10) - $from);
	pg_assert_contains("if (image.complete && image.naturalWidth) {\n                size_album_frames();\n            } else {\n                software_\$(image).one('load', size_album_frames);\n            }", $body, 'sized on the load');
	pg_assert_same(0, substr_count($body, 'setTimeout'), 'no timed guess');

	$min = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/frontend.min.js');
	pg_assert_contains('a.complete&&a.naturalWidth?e():software_$(a).one("load",e)', $min, 'frontend.min.js sized on the load');
	pg_assert_same(0, substr_count($min, '.find("#album_frame_1")[0]).css("height"'), 'frontend.min.js has no timed guess');
}

// The canvas draws a bound <img> with the sample picture, and the sample
// album has a picture, so the starter's "not empty" condition holds.
function test_photo_gallery_widget_canvas_draws_its_picture()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("'__gallery_item_image_url': _sdSamplePictureUri(0, 0),", $source, 'the sample album has a picture');
	pg_assert_contains("if (String(node.props.tag || '').toLowerCase() === 'img' && node.props._bindings && node.props._bindings.src && _semBP.src) {\n                    sem.setAttribute('src', _semBP.src);", $source, 'a bound <img> element draws the sample picture');
}

// The frames sit behind the picture out of the flow under any theme: only a
// system theme's stylesheet placed them, so under another one they stacked
// below the picture and the box was three pictures tall.
function test_photo_gallery_classic_album_frames_out_of_the_flow()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	pg_assert_contains('<div id="album_frame_1" class="album_frame" style="position: absolute; top: 1px; left: 1px; z-index: 2"></div>', $source, 'first frame placed');
	pg_assert_contains('<div id="album_frame_2" class="album_frame" style="position: absolute; top: 4px; left: 4px; z-index: 1"></div>', $source, 'second frame placed');
	pg_assert_contains('<div class="thumbnail" style="position: relative;">', $source, 'inside the picture\'s box');
}
