<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the alt text of the Photo Gallery widget's pictures
 * (__gallery_item_alt): a photo's is pg_gal_photo_alt(), its description or
 * a readable text made from its file name, as on the classic page; an
 * album's is its name. The starter binds the picture's alt to it; it was
 * bound to the file name ("IMG_2041.jpg").
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_photo_gallery_widget_alt_token()
{
	$rows = pg_gal_rows(
		array(array('id' => 7, 'name' => 'Summer', 'photo' => 'beach.jpg', 'photos' => 3)),
		array(
			array('id' => 20, 'name' => 'team_photo-2024.jpg', 'description' => ''),
			array('id' => 21, 'name' => 'cover.png', 'description' => 'Our team'),
		),
		'/gallery', '/');
	pg_assert_same('Summer', $rows[0]['__gallery_item_alt'], 'an album: its name');
	pg_assert_same('team photo 2024', $rows[1]['__gallery_item_alt'], 'a photo without a description: its readable name');
	pg_assert_same('Our team', $rows[2]['__gallery_item_alt'], 'a photo: its description');
}

function test_photo_gallery_widget_starter_binds_alt()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("alt: '__gallery_item_alt'", $source, 'the starter picture');
	pg_assert_same(0, substr_count($source, "alt: '__gallery_item_name'"), 'not the file name');
	pg_assert_contains("'__gallery_item_alt':", $source, 'a canvas sample');
	pg_assert_contains("['__gallery_item_alt',", $source, 'in the token palette');
}
