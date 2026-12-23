<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A whole shoot delivered through the site: the small pictures of a classic
 * photo gallery page, a photo uploaded in the File Manager that visitors
 * will not see whole (HEIC, cut short), and an upload notice that names
 * every renamed file yet stays inside the window.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// Both layouts hand the browser the small copies; a small picture's width is
// a whole number, or its sizes would say the width of the file.
function test_photographer_classic_gallery_sends_small_pictures()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');

	pg_assert_same(2, substr_count($source, 'pg_img_responsive_html('), 'the system and the custom layout');
	pg_assert_same(2, substr_count($source, "' width=\"' . (int) \$thumbnail_dimensions['width'] . '\"'"), 'an album and a photo');
	pg_assert_contains('<img id="photo_\' . $photo[\'id\'] . \'" class="image" loading="lazy"', $source, 'a photo is asked for when it is near');
}

function test_photographer_long_notice_stays_in_the_window()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_true((bool) preg_match('/\.pg-toast-text \{[^}]*max-height: [^;}]*dvh[^;}]*;[^}]*overflow-y: auto;/', $css));
}
