<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the file manager's content readers: the Office preview and the
 * file window's text hand out a file's contents only where get_file.php
 * would serve the file. A submitted-form or comment attachment needs edit
 * rights on its folder, and a team chat attachment opens only for a side of
 * its conversation or a role-0 administrator, whatever the folder allows
 * (pg_file_open() in includes/fn/file_open.php).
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

function test_file_manager_content_readers_ask_the_verdict()
{
	$media = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_files_media.php');
	$office = substr($media, strpos($media, 'function pg_explorer_handle_office_preview('));
	$office = substr($office, 0, strpos($office, "\nfunction "));

	pg_assert_contains('pg_file_refused(', $office, 'the Office preview asks it');
	pg_assert_true(strpos($office, 'pg_file_refused(') < strpos($office, 'pg_office_read('), 'before the file is read');

	$window = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_window.php');
	$get = substr($window, strpos($window, 'function pg_explorer_handle_file_get('));
	$get = substr($get, 0, strpos($get, "\nfunction "));

	pg_assert_contains('pg_file_refused(', $get, 'the file window asks it');
	pg_assert_true(strpos($get, 'pg_file_refused(') < strpos($get, 'file_get_contents('), 'before the text is read');
}
