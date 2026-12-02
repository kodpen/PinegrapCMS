<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number of photos under an album, in the Photo Gallery
 * widget (__gallery_item_count_label) and on the classic page: one photo is
 * "1 Photo", every other number, an empty album's 0 too, takes the plural.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_photo_gallery_count_label_plural()
{
	pg_assert_same('0 Photos', pg_gal_count_label(0), 'an empty album');
	pg_assert_same('1 Photo', pg_gal_count_label(1), 'one photo');
	pg_assert_same('3 Photos', pg_gal_count_label(3), 'more photos');
}

function test_photo_gallery_widget_empty_album_label()
{
	$rows = pg_gal_rows(array(array('id' => 8, 'name' => 'Empty', 'photo' => '', 'photos' => 0)), array(), '/gallery', '/');
	pg_assert_same('0 Photos', $rows[0]['__gallery_item_count_label'], 'the widget row');
}

// The classic page writes its label through the same function.
function test_photo_gallery_classic_uses_count_label()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	pg_assert_contains("'(' . pg_gal_count_label(\$album['number_of_photos']) . ')'", $source, 'classic label');
}
