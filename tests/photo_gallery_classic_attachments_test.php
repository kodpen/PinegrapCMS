<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the files a classic photo gallery page (get_photo_gallery.php)
 * counts as photos: a file uploaded with a submitted form or a comment
 * (files.attachment = 1) is never a photo, in either layout, as in the
 * Photo Gallery widget (pg_gal_photo_sql()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Both layouts read their images in one query each; both leave design
// files and attachments out.
function test_photo_gallery_classic_leaves_attachments_out()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	pg_assert_same(2, substr_count($source, 'type IN (" . pg_gal_image_types_sql() . ")'), 'two image queries');
	pg_assert_same(2, substr_count($source, 'AND (design = 0)'), 'no design files');
	pg_assert_same(2, substr_count($source, 'AND (attachment = 0)'), 'no form or comment attachments');
}
