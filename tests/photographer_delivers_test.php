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

function test_photographer_long_notice_stays_in_the_window()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_true((bool) preg_match('/\.pg-toast-text \{[^}]*max-height: [^;}]*dvh[^;}]*;[^}]*overflow-y: auto;/', $css));
}
