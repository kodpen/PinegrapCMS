<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the subfolders the File Manager lists (pg_explorer_child_folders()):
 * the listing, the main menu's tree and the folder pickers keep only folders
 * in the folder map, so other people's direct-message folders stay out, and
 * leave out folders in the Recycle Bin, so a basic user's granted folder
 * deleted into the bin is no longer a top of their granted forest. Inside
 * the bin the binned children are what the listing shows.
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

function explorer_child_folders_ids($rows)
{
	return array_map(function ($row) {
		return (int) $row['folder_id'];
	}, $rows);
}

// A folder the map left out (another person's direct message) is dropped.
function test_explorer_child_rows_kept_drops_folders_outside_the_map()
{
	$rows = array(array('folder_id' => '5'), array('folder_id' => '7'), array('folder_id' => '9'));
	$map = array(5 => array('folder_parent' => 1), 9 => array('folder_parent' => 1));

	pg_assert_same(array(5, 9), explorer_child_folders_ids(pg_explorer_child_rows_kept($rows, $map, array())));
}

// A binned folder (the bin, a granted folder deleted into it) is dropped.
function test_explorer_child_rows_kept_drops_binned_folders()
{
	$rows = array(array('folder_id' => '5'), array('folder_id' => '7'), array('folder_id' => '9'));
	$map = array(5 => array(), 7 => array(), 9 => array());

	pg_assert_same(array(5), explorer_child_folders_ids(pg_explorer_child_rows_kept($rows, $map, array(7 => true, 9 => true))));
	pg_assert_same(array(), pg_explorer_child_rows_kept(false, $map, array()), 'a failed query lists nothing');
	pg_assert_same(array(), pg_explorer_child_rows_kept(array(), array(), array()), 'no rows');
}

// Both branches pass the filter; inside the bin no binned child is dropped.
function test_explorer_child_folders_filters_both_branches()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$start = strpos($source, 'function pg_explorer_child_folders(');
	$end = strpos($source, 'function pg_explorer_child_rows_binned(', $start);

	pg_assert_true(($start !== false) && ($end !== false), 'pg_explorer_child_folders() is found');

	$body = substr($source, $start, $end - $start);

	pg_assert_contains('return pg_explorer_child_rows_kept($rows, $map, pg_explorer_child_rows_binned($rows));', $body, 'the virtual root of a basic user is filtered');
	pg_assert_contains('$binned = pg_folder_binned($folder_id) ? array() : pg_explorer_child_rows_binned($rows);', $body, 'inside the bin its children stay');
	pg_assert_contains('pg_explorer_child_rows_kept($rows, $map, $binned)', $body, 'a folder\'s children are filtered');
}
