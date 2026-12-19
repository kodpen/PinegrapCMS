<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a folder has no sibling of the same name, compared
 * without case: the pure name test, and the File Manager's Move and the Site
 * API's folder create and update asking it before they write.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_folder_name_taken_compares_without_case()
{
	pg_assert_true(pg_folder_name_taken('Reports', array('Images', 'reports')), 'case differs only');
	pg_assert_true(pg_folder_name_taken('Görseller', array('GÖRSELLER')), 'multibyte case');
	pg_assert_true(pg_folder_name_taken(' Reports ', array('Reports')), 'surrounding spaces');
	pg_assert_false(pg_folder_name_taken('Reports', array('Reports 2', 'Report')), 'a different name');
	pg_assert_false(pg_folder_name_taken('Reports', array()), 'no siblings');
	pg_assert_false(pg_folder_name_taken('10', array('010')), 'compared as text');
}

function folder_sibling_name_test_body($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = (int) strpos($source, 'function ' . $name . '(');
	$end = strpos($source, "\nfunction ", $start + 10);

	// PHP 7 reads a null length as 0, so the end of the file is spelled out.
	return (string) substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
}

function test_explorer_move_refuses_a_folder_whose_name_a_sibling_has()
{
	$body = folder_sibling_name_test_body('includes/explorer/handle_items.php', 'pg_explorer_handle_move');
	$check = strpos($body, 'pg_folder_name_taken(');

	pg_assert_true($check !== false, 'the move asks the name test');
	pg_assert_true($check < strpos($body, 'UPDATE folder SET'), 'before the folder is written');
	pg_assert_contains("pg_folder_sibling_names(\$target_id, \$item_id)", $body, 'the target folder\'s children are asked');
}

function test_api_folders_refuse_a_name_a_sibling_has()
{
	$create = folder_sibling_name_test_body('includes/api/resources/folders.php', 'api_folders_create');
	pg_assert_true(strpos($create, 'pg_folder_name_taken(') < strpos($create, 'INSERT INTO folder'), 'create asks before it writes');

	$update = folder_sibling_name_test_body('includes/api/resources/folders.php', 'api_folders_update');
	$check = strpos($update, 'pg_folder_name_taken(');
	pg_assert_true($check !== false, 'update asks the name test');
	pg_assert_true($check < strpos($update, 'api_dry_run_stop('), 'before the dry run answers');
}
