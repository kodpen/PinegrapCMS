<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Uploads whose stored folder lies in the Recycle Bin: the chat, product and
 * API settings give way to a folder outside the bin that is not more open,
 * and an API upload for a form field with such a folder is refused.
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

// 1 top (public), 2 the bin, 3 a live public folder, 4 a live private one.
// In the bin: 5 public, 6 private, 7 below 6 without a type of its own,
// 8 without a type, 9 private, 10 registration, 11 guest.
function _upload_folder_bin_rows()
{
	$rows = array();

	foreach (array(
		1 => array(0, 'public'), 2 => array(1, 'private'), 3 => array(1, 'public'), 4 => array(1, 'private'),
		5 => array(2, 'public'), 6 => array(2, 'private'), 7 => array(6, ''), 8 => array(2, ''),
		9 => array(2, 'private'), 10 => array(2, 'registration'), 11 => array(2, 'guest'),
	) as $id => $row) {
		$rows[$id] = array('folder_id' => (string) $id, 'folder_parent' => (string) $row[0], 'folder_access_control_type' => $row[1]);
	}

	return $rows;
}

function test_upload_folder_bin_live_folder_is_kept()
{
	$rows = _upload_folder_bin_rows();

	pg_assert_same(3, pg_upload_folder_live($rows, 3, 2, array(), 1), 'a public folder outside the bin');
	pg_assert_same(4, pg_upload_folder_live($rows, 4, 2, array(), 1), 'a private folder outside the bin');
	pg_assert_same(5, pg_upload_folder_live($rows, 5, 0, array(), 1), 'no bin: every folder is kept');
}

function test_upload_folder_bin_none_or_deleted_goes_to_the_top_folder()
{
	$rows = _upload_folder_bin_rows();

	pg_assert_same(1, pg_upload_folder_live($rows, 0, 2, array(), 1), 'none chosen');
	pg_assert_same(1, pg_upload_folder_live($rows, 99, 2, array(), 1), 'a deleted folder');
}

function test_upload_folder_bin_public_folder_goes_to_the_top_folder()
{
	$rows = _upload_folder_bin_rows();

	pg_assert_same(1, pg_upload_folder_live($rows, 5, 2, array(5 => 1), 1), 'a public folder in the bin');
	pg_assert_same(1, pg_upload_folder_live($rows, 8, 2, array(8 => 3), 1), 'one that took its type from a public folder');
}

function test_upload_folder_bin_fallback_is_never_more_open()
{
	$rows = _upload_folder_bin_rows();

	pg_assert_same(0, pg_upload_folder_live($rows, 6, 2, array(6 => 1), 1), 'a private folder from the public top has no live folder');
	pg_assert_same(0, pg_upload_folder_live($rows, 7, 2, array(6 => 1), 1), 'nor has the folder below it');
	pg_assert_same(4, pg_upload_folder_live($rows, 9, 2, array(9 => 4), 1), 'a private folder goes back to the private one it came from');
	pg_assert_same(4, pg_upload_folder_live($rows, 8, 2, array(8 => 4), 1), 'one that took its type from a private folder too');
	pg_assert_same(0, pg_upload_folder_live($rows, 10, 2, array(10 => 3), 1), 'registration is stricter than public');
	pg_assert_same(4, pg_upload_folder_live($rows, 11, 2, array(11 => 4), 1), 'a guest folder may go into a private one');
	pg_assert_same(0, pg_upload_folder_live($rows, 8, 2, array(), 1), 'no record of where it came from: its type is not known');

	$rows[1]['folder_access_control_type'] = 'private';
	pg_assert_same(1, pg_upload_folder_live($rows, 6, 2, array(6 => 1), 1), 'a private top folder takes a private folder\'s files');
}

function test_upload_folder_bin_the_bin_itself_and_loops()
{
	$rows = _upload_folder_bin_rows();

	pg_assert_same(0, pg_upload_folder_live($rows, 2, 2, array(), 1), 'the bin itself');
	pg_assert_same(0, pg_upload_folder_live($rows, 6, 2, array(6 => 9, 9 => 6), 1), 'two folders that came from each other');
	pg_assert_same(0, pg_upload_folder_live($rows, 6, 2, array(6 => 99), 1), 'the folder it came from is gone');
}

function test_upload_folder_bin_setting_reads_the_shared_tree()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
	$start = strpos($source, 'function pg_default_upload_folder(');
	$body = substr($source, $start, strpos($source, "\n}", $start) - $start);

	pg_assert_contains('pg_folder_access_tree()', $body, 'the folders read once per request');
	pg_assert_contains('pg_upload_folder_live(', $body);
	pg_assert_same(false, strpos($body, 'SELECT COUNT(*) FROM folder'), 'no query of its own for the folder');
}

function test_upload_folder_bin_api_field_is_refused_before_the_file_is_read()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');
	$start = strpos($source, 'function api_files_create(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);
	$check = strpos($body, "pg_folder_binned((int)\$upload_field['upload_folder_id'])");

	pg_assert_true($check !== false, 'the field\'s folder is asked for the bin');
	pg_assert_contains("api_fail_validation(lang('A folder in the recycle bin cannot be used here.'), 'field')", $body, 'the refusal every folder argument gets');
	pg_assert_true($check < strpos($body, 'base64_decode('), 'before the bytes are read');
	pg_assert_true($check < strpos($body, 'api_dry_run_stop('), 'a rehearsal is refused too');
}
