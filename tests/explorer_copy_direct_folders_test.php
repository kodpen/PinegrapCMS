<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the File Manager's paste, Duplicate and folder copy leave out
 * the folders of direct messages the signed-in account is not one of the
 * people of: the listing hides them, so a copy of the folder around them
 * must not bring their files out under a new address.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function explorer_copy_direct_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, "\nfunction " . $name . '(');
	pg_assert_true($start !== false, $name . ' found');
	$end = strpos($source, "\nfunction ", $start + 1);

	return $end === false ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_copy_children_leave_hidden_folders_out()
{
	$children = array(array('folder_id' => '4'), array('folder_id' => '7'), array('folder_id' => '9'));

	pg_assert_same(array(4, 9), pg_explorer_copy_child_ids($children, array(7, 12)));
	pg_assert_same(array(4, 7, 9), pg_explorer_copy_child_ids($children, array()));
	pg_assert_same(array(), pg_explorer_copy_child_ids(false, array(7)), 'a failed read');

	$copy = explorer_copy_direct_body('/view_folder_and_files_f.php', 'pg_explorer_copy_folder');
	pg_assert_contains('pg_explorer_copy_child_ids($children, pg_explorer_direct_folders_hidden())', $copy);
}

// Named by id, a hidden folder and a file in one do not exist to this person.
function test_paste_refuses_a_hidden_folder_and_its_files_by_id()
{
	$paste = explorer_copy_direct_body('/includes/explorer/handle_files.php', 'pg_explorer_handle_paste');

	pg_assert_contains('$hidden_folders = pg_explorer_direct_folders_hidden();', $paste);

	$file = strpos($paste, "if (!\$file || in_array((int) \$file['folder'], \$hidden_folders, true)) {");
	pg_assert_true(($file !== false) && ($file < strpos($paste, 'pg_file_copy_new(')), 'a file is refused before it is copied');

	$folder = strpos($paste, 'if (pg_recycle_is_inside($item_id) || in_array($item_id, $hidden_folders, true)) {');
	pg_assert_true(($folder !== false) && ($folder < strpos($paste, '$copied += pg_explorer_copy_folder(')), 'a folder is refused before it is copied');
}
