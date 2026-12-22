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

require_once(__DIR__ . '/helpers/source_reader.php');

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
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');
	pg_assert_contains('if (pg_gal_file_is_photo($usage_file)) {', $source, 'the gallery group asks pg_gal_file_is_photo()');
}

// The classic page sizes a thumbnail from the file row
// (pg_file_image_dimensions(): the cached size, else the local file or its
// copy), never by opening the name in the file directory: a photo moved to
// the object store has no file there, getimagesize() gave false, each
// thumbnail raised a warning and drew at full size.
function test_photo_gallery_classic_sizes_from_the_file_row()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	pg_assert_same(0, substr_count($source, 'getimagesize('), 'no getimagesize() of the file directory');
	pg_assert_same(2, substr_count($source, 'pg_file_image_dimensions('), 'an album picture and a photo');
	pg_assert_same(1, substr_count($source, "                    image_width,\n                    image_height\n                FROM files"), 'the system layout reads the cached size');
}

// A row with its size cached is sized without the file.
function test_photo_gallery_cached_size_needs_no_file()
{
	pg_assert_same(array(800, 600), pg_file_image_dimensions(array('id' => 0, 'name' => 'gone.jpg', 'image_width' => '800', 'image_height' => '600')), 'the cached size');
}

// An opened album with nothing in it keeps its Back link on the system
// layout: the empty notice was returned without it, and the visitor had no
// way back but the browser.
function test_photo_gallery_classic_empty_album_keeps_back_link()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	$from = strpos($source, "lang('There are no albums or photos in this photo gallery.')");
	pg_assert_true($from !== false, 'the empty notice');
	$to = strpos($source, '</div>;', (int) $from);
	$to = ($to === false) ? strpos($source, "</div>';", (int) $from) : $to;
	pg_assert_true($to !== false, 'the end of the empty notice');
	pg_assert_contains('$output_back_button', substr($source, (int) $from, (int) $to - (int) $from), 'the Back link under the notice');
}
