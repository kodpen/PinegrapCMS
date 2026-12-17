<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager file window's text save
 * (includes/explorer/handle_file_window.php): a file changed on the disk
 * after the window read it (the code editor in another tab, another
 * designer) is not written over by the older text; the window carries the
 * digest of what it read, as the code editors' forms do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function test_file_window_text_save_refuses_a_file_changed_since_read()
{
	$path = tempnam(sys_get_temp_dir(), 'pgfw');
	file_put_contents($path, 'body { color: red; }');
	$read = sha1('body { color: red; }');

	pg_assert_true(!pg_explorer_file_content_stale(array('content' => 'x', 'content_digest' => $read), $path), 'unchanged since read');

	file_put_contents($path, 'body { color: blue; }');

	pg_assert_true(pg_explorer_file_content_stale(array('content' => 'x', 'content_digest' => $read), $path), 'changed in another tab');
	pg_assert_true(!pg_explorer_file_content_stale(array('content_digest' => $read), $path), 'no text sent, nothing to write over');
	pg_assert_true(!pg_explorer_file_content_stale(array('content' => 'x'), $path), 'a window opened before the digest existed');
	pg_assert_true(!pg_explorer_file_content_stale(array('content' => 'x', 'content_digest' => sha1_file($path)), $path), 'the digest of the refusal: a second Save writes knowingly');

	@unlink($path);
}

function test_file_window_carries_the_digest_both_ways()
{
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_window.php');
	$save = substr($handler, strpos($handler, 'function pg_explorer_handle_file_save('));

	pg_assert_contains("\$payload['content_digest']", $handler, 'the window is given the digest of what it read');
	pg_assert_true(strpos($save, 'pg_explorer_file_content_stale(') !== false, 'the save does not check');
	pg_assert_true(strpos($save, 'pg_explorer_file_content_stale(') < strpos($save, 'pg_office_xlsx_save('), 'checked before anything is written');
	pg_assert_true(strpos($save, 'pg_explorer_file_content_stale(') < strpos($save, '@rename($old_path, $new_path)'), 'checked before the rename');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('payload.content_digest = file.content_digest;', $js, 'the window sends what it read');
	pg_assert_contains('file.content_digest = response.content_digest;', $js, 'the window keeps the newest digest');
}
