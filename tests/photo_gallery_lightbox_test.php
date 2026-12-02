<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lightbox of a classic photo gallery page
 * (assets/lib/lightbox/jquery.lightbox-0.5.js): the pictures of its close,
 * previous and next buttons and its loading sign are files that exist, so
 * the opened photo can be closed with the visible button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_photo_gallery_lightbox_images_exist()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/lightbox/jquery.lightbox-0.5.js');
	$found = preg_match_all("~software_path \+ software_directory \+ '([^']+)'~", $source, $m);
	pg_assert_same(5, $found, 'five pictures');
	foreach ($m[1] as $path) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . $path), $path . ' exists');
	}
}

// The caption is the link's title, the photo's description: it is set as
// text, so markup typed into a description never runs on the site.
function test_photo_gallery_lightbox_caption_is_text()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/lightbox/jquery.lightbox-0.5.js');
	pg_assert_contains("software_$('#lightbox-image-details-caption').text(caption)", $source, 'caption as text');
	pg_assert_same(0, substr_count($source, "software_$('#lightbox-image-details-caption').html(caption)"), 'no caption as markup');
}

// "Image 2 of 8" is in the site's language: one translated sentence with
// its two numbers, from the page's translate map.
function test_photo_gallery_lightbox_count_is_translated()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/lightbox/jquery.lightbox-0.5.js');
	pg_assert_contains("lang('Image {var:1} of {var:2}')", $source, 'the sentence through lang()');
	pg_assert_same(0, substr_count($source, 'settings.txtImage'), 'no English word pieces');
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains('"Image {var:1} of {var:2}":"\' . escape_javascript(lang(\'Image {var:1} of {var:2}\')) . \'",', $page, 'in the translate map');
}
