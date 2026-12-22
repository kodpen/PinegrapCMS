<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The chat script's file (pg_chat_script_file() in chat.php, the address of
 * pg_chat_script_url()) is the chat_backend bundle's file as
 * pg_js_bundle_files() picks it: the .min.js when the site runs minified and
 * the copy is there, its source otherwise.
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
require_once(PG_FUNCTIONS_DIR . '/chat.php');

// The file follows the bundle helper, so a site whose update left the
// .min.js out loads the source instead of a missing file, and the mode is
// read in one place; the address is built from it.
function test_chat_script_file_follows_the_bundle_files()
{
	$files = pg_js_bundle_files('assets/js/chat_backend.min.js');
	pg_assert_same(1, count($files), 'one file');
	pg_assert_same($files[0], pg_chat_script_file(), 'the bundle helper\'s file');
	pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . pg_chat_script_file()), 'a file that is there');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');
	$start = strpos($source, 'function pg_chat_script_url()');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_contains('pg_chat_script_file()', $body, 'the address is built from it');
	pg_assert_same(false, strpos($body, 'ENVIRONMENT_SUFFIX'), 'no mode read of its own');
}
