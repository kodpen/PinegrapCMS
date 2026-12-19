<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Photo Gallery widget, the classic photo gallery page and the
 * gallery part of the file manager's "Where used": which file a gallery
 * shows as a photo, read the same everywhere.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A file row is a photo by the rule of pg_gal_photo_sql(): an image type,
// not a design file, not a form or comment attachment.
function test_photo_gallery_file_is_photo()
{
	pg_assert_true(pg_gal_file_is_photo(array('type' => 'jpg', 'design' => '0', 'attachment' => '0')), 'a jpg');
	pg_assert_true(pg_gal_file_is_photo(array('type' => 'JPG', 'design' => 0, 'attachment' => 0)), 'the type in capitals');
	pg_assert_true(pg_gal_file_is_photo(array('type' => 'avif')), 'missing flags read as 0');
	pg_assert_same(false, pg_gal_file_is_photo(array('type' => 'pdf', 'design' => '0', 'attachment' => '0')), 'no pdf');
	pg_assert_same(false, pg_gal_file_is_photo(array('type' => 'png', 'design' => '1', 'attachment' => '0')), 'no design file');
	pg_assert_same(false, pg_gal_file_is_photo(array('type' => 'png', 'design' => '0', 'attachment' => '1')), 'no attachment');
	pg_assert_same(false, pg_gal_file_is_photo(null), 'no row');
}

// Where used lists the gallery pages only for a file a gallery shows: a
// form or comment upload in a gallery folder is shown by none.
function test_photo_gallery_where_used_asks_the_photo_rule()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');
	pg_assert_contains('if (pg_gal_file_is_photo($usage_file)) {', $source, 'the gallery group asks pg_gal_file_is_photo()');
}
