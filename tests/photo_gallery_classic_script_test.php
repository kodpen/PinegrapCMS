<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the script list of a classic photo gallery page's system
 * layout (get_photo_gallery.php): software_init_photo_gallery() frames each
 * album picture it is given, so an album with no photo (no picture drawn)
 * stopped the script with an error. Only albums drawn with a picture are
 * listed.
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

function test_photo_gallery_classic_script_lists_albums_with_a_picture()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	pg_assert_contains("if ((\$album['name'] != '') && (\$album['thumbnail_name'] != '')) {\n                        \$script_objects[] = '[\"album_' . (int) \$album['id'] . '\"]';", $source, 'an album with a picture');
	pg_assert_contains("implode(',' . \"\\r\\n\", \$script_objects)", $source, 'one list');
}
