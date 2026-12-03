<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The content types get_file.php serves a file with: a web app manifest or a
 * JSON file is shown in place with its own type, not sent as a download.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_get_file_serves_manifest_and_json_inline()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_file.php');

	pg_assert_contains("'json' => 'application/json',", $source, 'a .json file');
	pg_assert_contains("'webmanifest' => 'application/manifest+json',", $source, 'a .webmanifest file');
}
