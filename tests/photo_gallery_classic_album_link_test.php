<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the albums of a classic photo gallery page's system layout
 * (get_photo_gallery.php): an album opened only by a click on its first
 * photo (software_init_photo_gallery()), so an album holding no photo of its
 * own, only albums below it, could not be opened, nor any album from the
 * keyboard. Its name is now a link to the album on the same page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_photo_gallery_classic_album_name_is_a_link()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	pg_assert_contains('<div class="name"><a href="\' . OUTPUT_PATH . h(encode_url_path($page_name)) . \'?folder_id=\' . (int) $album[\'id\'] . \'">\' . h($album[\'name\']) . \'</a></div>', $source, 'the name opens the album');
}
