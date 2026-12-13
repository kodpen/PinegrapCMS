<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the output pass that fits a stored srcset to a file replaced by
 * a narrower one (pg_img_fit_srcset(), pg_img_fit_tags(),
 * includes/fn/image.php): candidates above the file's width go, the file's
 * own candidate and the cap in sizes take its width.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_img_fit_width_of($widths)
{
	return function ($url) use ($widths) {
		return isset($widths[$url]) ? $widths[$url] : 0;
	};
}

function test_img_fit_srcset_drops_candidates_above_a_narrower_file()
{
	$width_of = _test_img_fit_width_of(array('/photo.jpg' => 600));
	$fit = pg_img_fit_srcset('/photo.jpg?w=480 480w, /photo.jpg?w=960 960w, /photo.jpg 1200w', $width_of);

	pg_assert_same('/photo.jpg?w=480 480w, /photo.jpg 600w', $fit['srcset'], 'own format');
	pg_assert_same(1200, $fit['from'], 'width written at publish');
	pg_assert_same(600, $fit['to'], 'width now');
}

function test_img_fit_srcset_keeps_a_source_without_the_whole_file()
{
	$width_of = _test_img_fit_width_of(array('/photo.jpg' => 600));
	$fit = pg_img_fit_srcset('/photo.jpg?w=480&amp;f=webp 480w, /photo.jpg?w=960&amp;f=webp 960w, /photo.jpg?f=webp 1200w', $width_of);

	pg_assert_same('/photo.jpg?w=480&amp;f=webp 480w, /photo.jpg?f=webp 600w', $fit['srcset'], 'webp source');

	$width_of = _test_img_fit_width_of(array('/big.jpg' => 1500));
	$fit = pg_img_fit_srcset('/big.jpg?w=960&amp;f=avif 960w, /big.jpg?w=1920&amp;f=avif 1920w', $width_of);

	pg_assert_same('/big.jpg?w=960&amp;f=avif 960w', $fit['srcset'], 'a source that stopped at 1920');
	pg_assert_same(1920, $fit['from'], 'widest candidate');
}

function test_img_fit_srcset_drops_a_derivative_as_wide_as_the_file()
{
	$width_of = _test_img_fit_width_of(array('/photo.jpg' => 480));
	$fit = pg_img_fit_srcset('/photo.jpg?w=480 480w, /photo.jpg?w=960 960w, /photo.jpg 1200w', $width_of);

	pg_assert_same('/photo.jpg 480w', $fit['srcset'], 'no two candidates of one width');
}

function test_img_fit_srcset_leaves_the_rest_alone()
{
	$value = '/photo.jpg?w=480 480w, /photo.jpg 1200w';

	pg_assert_same(null, pg_img_fit_srcset($value, _test_img_fit_width_of(array('/photo.jpg' => 1200))), 'same width');
	pg_assert_same(null, pg_img_fit_srcset($value, _test_img_fit_width_of(array('/photo.jpg' => 2400))), 'a wider file keeps the old layout');
	pg_assert_same(null, pg_img_fit_srcset($value, _test_img_fit_width_of(array())), 'unknown file');
	pg_assert_same(null, pg_img_fit_srcset('/small.jpg 400w, /big.jpg 1200w', _test_img_fit_width_of(array('/small.jpg' => 300, '/big.jpg' => 600))), 'two files: written by hand');
	pg_assert_same(null, pg_img_fit_srcset('/photo.jpg 1x, /photo.jpg?w=960 2x', _test_img_fit_width_of(array('/photo.jpg' => 600))), 'x descriptors');
	pg_assert_same(null, pg_img_fit_srcset('/photo.jpg?w=480&amp;v=5 480w, /photo.jpg?v=5 1200w', _test_img_fit_width_of(array('/photo.jpg' => 600))), 'own version given');
}

function test_img_fit_tags_rewrites_srcset_and_the_cap_in_sizes()
{
	$width_of = _test_img_fit_width_of(array('/photo.jpg' => 600));
	$html = '<picture data-pg-picture style="display:contents">'
		. '<source type="image/webp" srcset="/photo.jpg?w=480&amp;f=webp 480w, /photo.jpg?w=960&amp;f=webp 960w, /photo.jpg?f=webp 1200w" sizes="(max-width: 1200px) 100vw, 1200px">'
		. '<img src="/photo.jpg" class="img-fluid" alt="a > b" srcset="/photo.jpg?w=480 480w, /photo.jpg?w=960 960w, /photo.jpg 1200w" sizes="(max-width: 1200px) 100vw, 1200px"></picture>';
	$want = '<picture data-pg-picture style="display:contents">'
		. '<source type="image/webp" srcset="/photo.jpg?w=480&amp;f=webp 480w, /photo.jpg?f=webp 600w" sizes="(max-width: 600px) 100vw, 600px">'
		. '<img src="/photo.jpg" class="img-fluid" alt="a > b" srcset="/photo.jpg?w=480 480w, /photo.jpg 600w" sizes="(max-width: 600px) 100vw, 600px"></picture>';

	pg_assert_same($want, pg_img_fit_tags($html, $width_of), 'picture and img');

	$auto = '<img src="/photo.jpg" loading="lazy" srcset="/photo.jpg?w=480 480w, /photo.jpg 1200w" sizes="auto, (max-width: 1200px) 100vw, 1200px">';
	pg_assert_same('<img src="/photo.jpg" loading="lazy" srcset="/photo.jpg?w=480 480w, /photo.jpg 600w" sizes="auto, (max-width: 600px) 100vw, 600px">', pg_img_fit_tags($auto, $width_of), 'auto first');

	$fixed = '<img src="/photo.jpg" width="300" srcset="/photo.jpg?w=480 480w, /photo.jpg 1200w" sizes="300px">';
	pg_assert_same('<img src="/photo.jpg" width="300" srcset="/photo.jpg?w=480 480w, /photo.jpg 600w" sizes="300px">', pg_img_fit_tags($fixed, $width_of), 'a pixel width stays');

	$same = '<img src="/photo.jpg" srcset="/photo.jpg?w=480 480w, /photo.jpg 600w" sizes="(max-width: 600px) 100vw, 600px">';
	pg_assert_same($same, pg_img_fit_tags($same, $width_of), 'nothing to fit');
	pg_assert_same('<p>no images</p>', pg_img_fit_tags('<p>no images</p>', $width_of), 'no srcset');
}
