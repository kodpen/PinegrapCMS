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

// An item binned from a direct message's folder the restorer does not see
// (pg_explorer_direct_folders_hidden()) is not put in the root: there it
// would be open to everybody. Its folder still exists, so it is no "gone".
function test_recycle_restore_target_hidden_folder()
{
	$map = array(
		1 => array('folder_id' => 1, 'folder_parent' => 0),
		7 => array('folder_id' => 7, 'folder_parent' => 1),
	);

	pg_assert_same(array('id' => 0, 'reason' => 'hidden'), pg_explorer_restore_target(30, $map, 50, 1, array(30)), 'hidden folder');
	pg_assert_same(array('id' => 1, 'reason' => 'gone'), pg_explorer_restore_target(31, $map, 50, 1, array(30)), 'a gone folder still goes to the root');
	pg_assert_same(array('id' => 7, 'reason' => ''), pg_explorer_restore_target(7, $map, 50, 1, array(30)), 'its own folder');

	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php');
	$restore = substr($handler, strpos($handler, 'function pg_explorer_handle_recycle_restore('));
	pg_assert_contains('pg_explorer_direct_folders_hidden()', $restore, 'restore passes the hidden folders');
	pg_assert_contains("\$target['reason'] === 'hidden'", $restore, 'restore refuses them');
}

// A style whose row cannot be written back keeps its bin record: before, the
// record holding its rows was deleted all the same and the style was lost.
// A page whose style could not come back says so, as for a manager.
function test_recycle_restore_style_kept_when_row_not_written()
{
	$styles = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_pages_styles.php');
	$start = strpos($styles, 'function pg_recycle_restore_style(');
	pg_assert_true($start !== false, 'restore found');
	$body = substr($styles, $start, strpos($styles, 'function pg_recycle_style_of_page(') - $start);

	pg_assert_contains("if (pg_recycle_insert_row('style', \$row) == false) {", $body, 'insert checked');
	pg_assert_true(strpos($body, "pg_recycle_insert_row('style', \$row) == false") < strpos($body, 'DELETE FROM recycle_bin'), 'checked before the record goes');

	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php');
	$restore = substr($handler, strpos($handler, 'function pg_explorer_handle_recycle_restore('));
	pg_assert_contains("\$page_style_left_name = pg_recycle_style_left_name(\$page_style_in_bin);", $restore, 'failed style restore noted');
}

// Restore on a row inside a binned folder (it has no bin record of its own)
// answered "0 item(s) were restored" as a success and did nothing; it now
// says which folder to restore.
function test_recycle_restore_row_inside_binned_folder()
{
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php');
	$restore = substr($handler, strpos($handler, 'function pg_explorer_handle_recycle_restore('));
	$no_entry = substr($restore, strpos($restore, 'if (!$entry) {'), 600);

	pg_assert_contains('pg_recycle_entry_in_bin($item_kind, $item_id, $folder_map)', $no_entry, 'asks where the row is');
	pg_assert_contains("is inside a folder in the Recycle Bin. Restore that folder, or drag it out to a folder.", $no_entry, 'says what to do');
}

// Entries the purge cannot delete (a page holding submitted forms) no longer
// hold the oldest-first queue: before, thirty of them at its head kept every
// younger entry in the bin for good.
function test_recycle_purge_batch_passes_refusals()
{
	$entries = array();

	for ($i = 1; $i <= 40; $i++) {
		$entries[] = array('id' => $i, 'item_type' => 'page', 'item_id' => $i);
	}

	$tried = array();
	$purged = pg_recycle_purge_batch($entries, function ($entry) use (&$tried) {
		$tried[] = $entry['id'];
		return $entry['id'] > 30;
	}, 5);

	pg_assert_same(array(31, 32, 33, 34, 35), $purged, 'five younger entries purged past thirty refusals');
	pg_assert_same(35, count($tried), 'stops at the cap');

	pg_assert_same(array(), pg_recycle_purge_batch(array(), function () { return true; }, 5), 'nothing due');

	$names = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');
	$purge = substr($names, strpos($names, 'function pg_recycle_purge_if_due('));
	pg_assert_contains('pg_recycle_purge_batch(', $purge, 'the purge uses it');
	pg_assert_false(strpos($purge, 'LIMIT 30")') !== false, 'no fixed head of thirty');
}

// A manager's restore of a design file is refused with a sentence about
// restoring, naming the file; it said design files "can only be deleted".
function test_recycle_restore_design_file_refusal()
{
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php');
	$restore = substr($handler, strpos($handler, 'function pg_explorer_handle_recycle_restore('));
	$restore = substr($restore, 0, strpos($restore, 'function pg_explorer_name_holder('));

	pg_assert_contains("'{var:1} is a design file: only a designer or an administrator can restore it.'", $restore, 'restore wording');
	pg_assert_false(strpos($restore, 'can only be deleted by a designer') !== false, 'no delete wording');
}

// Two people restoring a style at once both read its record; the second wrote
// the style again as "Name[1]" and moved its pages to the copy. The record is
// read again under a lock, which is given back whatever happens.
function test_recycle_restore_style_once_at_a_time()
{
	$styles = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_pages_styles.php');
	$start = strpos($styles, 'function pg_recycle_restore_style(');
	$body = substr($styles, $start, strpos($styles, 'function pg_recycle_restore_style_write(') - $start);

	$lock = strpos($body, 'SELECT GET_LOCK(');
	pg_assert_true($lock !== false, 'locked');
	pg_assert_contains('DATABASE()', $body, 'the lock is this database\'s');
	pg_assert_true(strrpos($body, 'pg_recycle_style_record($style_id)') > $lock, 'the record is read again under the lock');
	pg_assert_true(strpos($body, 'finally {') < strpos($body, 'RELEASE_LOCK('), 'released in the end');
}
