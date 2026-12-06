<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Edit File screen's save (edit_file.php): what it refuses
 * before it writes, which folder it stores, the order of its copies and
 * checks, and what its activity lines name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The POST branch of the screen: everything after its token check.
function edit_file_save_source()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_file.php');
	$start = strpos($source, "} else {\n    validate_token_field();");

	pg_assert_true($start !== false, 'the POST branch is found');

	return substr($source, $start);
}

// A file in the Recycle Bin is refused before any write other than Delete:
// the folder list leaves the bin out, so a Save moved the file out of the
// bin to the list's first folder without its restore record.
function test_edit_file_refuses_a_binned_file_after_delete_and_before_any_write()
{
	$source = edit_file_save_source();
	$check = strpos($source, "pg_recycle_is_inside((int) \$row['folder'])");

	pg_assert_true($check !== false, 'the stored folder is asked about the bin');
	pg_assert_true($check > strpos($source, 'db_q("DELETE FROM files'), 'Delete still runs for a binned file');
	pg_assert_true($check < strpos($source, '// ROTATE IMAGE'), 'asked before the rotate');
	pg_assert_true($check < strpos($source, '// WEBP COPY'), 'asked before the WebP copy');
	pg_assert_true($check < strpos($source, '// DUPLICATE'), 'asked before the duplicate');
	pg_assert_contains('pg_recycle_binned_message(', $source, 'answered with the bin\'s own sentence');
}

// The folder a save, a WebP copy or a raster copy stores is checked once:
// never the bin, never 0, the stored folder when none is posted.
function test_edit_file_destination_folder_is_checked_and_stored_as_checked()
{
	$source = edit_file_save_source();

	pg_assert_contains("\$folder_id = isset(\$_POST['folder']) ? (int) \$_POST['folder'] : (int) \$row['folder'];", $source, 'one folder id');
	pg_assert_contains('pg_recycle_is_inside($folder_id)', $source, 'the bin is no destination');
	pg_assert_contains('($folder_id <= 0)', $source, 'no file without a folder');
	pg_assert_same(2, substr_count($source, "\$_POST['folder']"), 'the posted folder is read only there');
}
