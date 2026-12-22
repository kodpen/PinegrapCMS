<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cloud file picker's download and hand-over rules
 * (includes/fn/cloud_file_picker.php): the hosts a picked file is read from,
 * the name it is stored under, the request fields it reads and the
 * temporary file it leaves behind.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloud_file_picker.php');

// A download host is a plain DNS name: characters a URL parser and curl may
// read differently are refused, not passed on.
function test_cloud_picker_download_host_is_a_plain_name()
{
	foreach (array(
		"https://evil.example\\.dl.dropboxusercontent.com/a.pdf",
		'https://evil.example%2f.dl.dropboxusercontent.com/a.pdf',
		"https://127.0.0.1\t.dl.dropboxusercontent.com/a.pdf",
		'https://a_b.dl.dropboxusercontent.com/a.pdf',
		"https://dl.dropboxusercontent.com/a.pdf\nHost: x",
	) as $link) {
		pg_assert_true(!pg_cloud_picker_source('dropbox', array('link' => $link, 'name' => 'a.pdf'))['ok'], 'refused: ' . json_encode($link));
	}

	foreach (array(
		"https://evil.example\\.sharepoint.com/a",
		'https://evil.example%2f.1drv.com/a',
		"https://x\t.sharepoint.com/a",
	) as $url) {
		pg_assert_true(!pg_cloud_picker_onedrive_download_url($url), 'refused: ' . json_encode($url));
	}

	pg_assert_true(pg_cloud_picker_source('dropbox', array('link' => 'https://UC1.DL.dropboxusercontent.com/a.pdf', 'name' => 'a.pdf'))['ok'], 'case does not matter');
	pg_assert_true(pg_cloud_picker_onedrive_download_url('https://public.am3.files.1drv.com/y4m/abc'), 'a 1drv.com host');
}

// A Drive or OneDrive title ending in digits after a dot ("Scan 12.03.2025",
// "Plan v1.2") has no extension: the type's own is added, so the library
// reads the file as what it is.
function test_cloud_picker_numeric_ending_is_no_extension()
{
	pg_assert_same('Scan 12.03.2025.jpg', pg_cloud_picker_name_with_extension('Scan 12.03.2025', 'image/jpeg'), 'a date');
	pg_assert_same('Plan 1.2.pdf', pg_cloud_picker_name_with_extension('Plan 1.2', 'application/pdf'), 'a version');
	pg_assert_same('photo.jpeg', pg_cloud_picker_name_with_extension('photo.jpeg', 'image/jpeg'), 'a real extension stays');
	pg_assert_same('song.mp3', pg_cloud_picker_name_with_extension('song.mp3', 'audio/mpeg'), 'an extension with a digit stays');
	pg_assert_same('Scan 12.03.2025', pg_cloud_picker_name_with_extension('Scan 12.03.2025', 'application/x-unknown'), 'an unknown type adds nothing');
	pg_assert_same('Scan 12.03.2025.jpg', pg_cloud_picker_google_meta(array('name' => 'Scan 12.03.2025', 'mimeType' => 'image/jpeg'))['name'], 'through the Drive metadata');
}

// A field the browser sent as a list (cloud_provider[]=x) is read as empty,
// not cast to "Array" with a PHP notice.
function test_cloud_picker_request_field_is_a_string()
{
	pg_assert_same('google', pg_cloud_picker_field(array('cloud_provider' => 'google'), 'cloud_provider'), 'a string');
	pg_assert_same('12', pg_cloud_picker_field(array('folder' => 12), 'folder'), 'a number');
	pg_assert_same('', pg_cloud_picker_field(array('folder' => array('1')), 'folder'), 'a list');
	pg_assert_same('', pg_cloud_picker_field(array(), 'folder'), 'missing');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/cloud_file_picker.php');
	$store = substr($source, strpos($source, 'function pg_cloud_picker_store('));

	pg_assert_same(0, preg_match('/\(string\) \(\$request\[/', $store), 'no request field cast in the store');

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/content.php');
	$handler = substr($panel, strpos($panel, 'function pg_panel_cloud_pick('));
	$handler = substr($handler, 0, strpos($handler, "\n}\n"));

	pg_assert_same(0, preg_match('/\(string\) \(\$request\[/', $handler), 'no request field cast in the action');
}

// The temporary download is removed when the request ends, also when it
// ends half-way (a timeout, a fatal error while the file is stored).
function test_cloud_picker_temp_file_removed_at_shutdown()
{
	$path = pg_cloud_picker_temp_file();

	pg_assert_true(is_string($path) && is_file($path), 'a temporary file');

	pg_cloud_picker_remove_temp($path);

	pg_assert_true(!is_file($path), 'removed');

	pg_cloud_picker_remove_temp($path);
	pg_cloud_picker_remove_temp('');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/cloud_file_picker.php');
	$temp = substr($source, strpos($source, 'function pg_cloud_picker_temp_file('));

	pg_assert_contains("register_shutdown_function('pg_cloud_picker_remove_temp'", substr($temp, 0, 800), 'removed when the request ends');

	$fetch = substr($source, strpos($source, 'function pg_cloud_picker_fetch('));

	pg_assert_same(false, strpos(substr($fetch, 0, strpos($fetch, "\n}\n")), 'tempnam('), 'the fetch takes its file from the helper');
}

// The folder is asked again once the file is downloaded: a download can
// take minutes, in which the folder can be deleted or binned.
function test_cloud_picker_folder_checked_again_after_the_download()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/cloud_file_picker.php');
	$store = substr($source, strpos($source, 'function pg_cloud_picker_store('));
	$after = substr($store, strpos($store, 'pg_cloud_picker_fetch('));

	pg_assert_true(strpos($after, 'pg_upload_folder_open(') !== false, 'the folder after the download');
	pg_assert_true(strpos($after, 'pg_upload_folder_open(') < strpos($after, 'pg_file_store_upload('), 'before it is stored');
}
