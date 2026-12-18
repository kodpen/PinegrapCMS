<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The chat script's address (pg_chat_script_url() in chat.php) is the
 * chat_backend bundle's file as pg_js_bundle_files() picks it: the .min.js
 * when the site runs minified and the copy is there, its source otherwise.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PATH')) {
	define('PATH', '/');
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

require_once(PG_FUNCTIONS_DIR . '/chat.php');

// The address follows the bundle helper, so a site whose update left the
// .min.js out loads the source instead of a missing file, and the mode is
// read in one place.
function test_chat_script_url_follows_the_bundle_files()
{
	$files = pg_js_bundle_files('assets/js/chat_backend.min.js');
	pg_assert_same(1, count($files), 'one file');

	$url = pg_chat_script_url();
	pg_assert_same(0, strpos($url, PATH . SOFTWARE_DIRECTORY . '/' . $files[0] . '?v='), 'the bundle file under the software directory');
	pg_assert_same((string) (int) @filemtime(PG_FUNCTIONS_DIR . '/' . $files[0]), substr($url, strrpos($url, '=') + 1), 'versioned by its file time');
}
