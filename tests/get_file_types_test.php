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

// A .svgz is a gzip-compressed SVG: without Content-Encoding: gzip the
// browser reads the compressed bytes as XML and draws nothing.
function test_get_file_svgz_is_sent_as_gzip()
{
	require_once(dirname(__DIR__) . '/pinegrap/includes/http_range.php');

	pg_assert_same('gzip', pg_http_content_encoding('svgz', "\x1f\x8b\x08\x00"), 'a compressed .svgz');
	pg_assert_same('', pg_http_content_encoding('svgz', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'a .svgz saved uncompressed is sent as it is');
	pg_assert_same('', pg_http_content_encoding('svg', "\x1f\x8b\x08\x00"), 'only a .svgz');
	pg_assert_same('', pg_http_content_encoding('gz', "\x1f\x8b\x08\x00"), 'a .gz archive is a download, not an encoding');

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_file.php');
	pg_assert_contains('pg_http_content_encoding($extension,', $source, 'get_file.php sends it');
}
