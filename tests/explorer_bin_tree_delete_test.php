<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Delete on a folder of the File Manager's folder tree (view_folders.php):
 * the tree lists live folders only, so the folder goes to the Recycle Bin
 * whatever the listing beside it shows, the bin included. The server's half is
 * in explorer_bin_gone_test.php. Below it, the empty listing the screen starts
 * with.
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

function test_explorer_tree_delete_does_not_ask_which_folder_is_open()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($source, "case 'tree_delete':");
	pg_assert_true($start !== false, 'the tree menu has its Delete');
	$case = substr($source, $start, strpos($source, "\n                break;", $start) - $start);

	pg_assert_false(strpos($case, 'insideBin('), 'an open Recycle Bin does not make it a permanent delete');
	pg_assert_contains('if (state.recycle.available) {', $case, 'only a site without the bin deletes for good');
	pg_assert_contains("openDeleteFolderModal(node.id, 'bin')", $case);
	pg_assert_contains("api({ type: 'explorer_recycle_delete'", $case);
}

// The bar under the listing counts state.items.folders; a first load that
// fails draws it before any listing was answered.
function test_explorer_state_starts_with_the_shape_of_a_listing()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('items: { folders: [], pages: [], files: [] },', $source);
}
