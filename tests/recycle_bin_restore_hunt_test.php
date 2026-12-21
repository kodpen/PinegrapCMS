<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Recycle Bin's restore, emptying and daily purge
 * (includes/explorer/handle_recycle.php, recycle_names.php and
 * recycle_pages_styles.php): what a bin record may still act on, and what a
 * restore brings back.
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

// The folder tree of the tests below: the root (1), the bin (9) with a
// binned folder (10) and one below it (11), a live folder (2).
function pg_test_recycle_hunt_rows()
{
	return array(
		1 => array('folder_id' => 1, 'folder_parent' => 0),
		2 => array('folder_id' => 2, 'folder_parent' => 1),
		9 => array('folder_id' => 9, 'folder_parent' => 1),
		10 => array('folder_id' => 10, 'folder_parent' => 9),
		11 => array('folder_id' => 11, 'folder_parent' => 10),
	);
}

// A page, file or folder whose bin record stays after it left the bin by
// another way (Edit Page's folder field) is not in the bin any more: emptying
// the bin and the purge must not delete it, a restore must not move it.
function test_recycle_place_in_bin()
{
	$rows = pg_test_recycle_hunt_rows();

	pg_assert_true(pg_recycle_place_in_bin($rows, 9, 9), 'in the bin itself');
	pg_assert_true(pg_recycle_place_in_bin($rows, 11, 9), 'below a binned folder');
	pg_assert_false(pg_recycle_place_in_bin($rows, 2, 9), 'a live folder');
	pg_assert_false(pg_recycle_place_in_bin($rows, 1, 9), 'the root');
	pg_assert_true(pg_recycle_place_in_bin($rows, 77, 9), 'a folder gone: left to the delete');
	pg_assert_true(pg_recycle_place_in_bin($rows, 2, 0), 'no bin: nothing to judge');
}

// Emptying the bin, the daily purge and a restore each ask before they act.
function test_recycle_entry_in_bin_is_asked()
{
	$names = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');
	$start = strpos($names, 'function pg_recycle_purge_if_due(');
	pg_assert_true($start !== false, 'purge found');
	pg_assert_contains('pg_recycle_entry_in_bin($entry[\'item_type\'], $entry[\'item_id\'])', substr($names, $start), 'purge asks');

	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php');
	$empty = substr($handler, strpos($handler, 'function pg_explorer_handle_hard_delete('));
	pg_assert_contains('pg_recycle_entry_in_bin($row[\'item_type\'], $row[\'item_id\'])', $empty, 'emptying asks');

	$restore = substr($handler, strpos($handler, 'function pg_explorer_handle_recycle_restore('));
	pg_assert_contains('pg_recycle_entry_in_bin($item_kind, $item_id, $folder_map)', $restore, 'restore asks');
}
