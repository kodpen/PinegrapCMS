<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a folder has no sibling of the same name: one query
 * compares the name under the column's collation, and the File Manager's
 * Rename and Move and the Site API's folder create and update all ask it
 * before they write, so none of them compares names in PHP.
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

function test_folder_name_in_use_query_compares_in_the_database()
{
	$sql = pg_folder_name_in_use_sql(12, ' İzmir ', 34);

	// A plain "=" on the column: its collation decides case and accents.
	pg_assert_contains("(folder_name = 'İzmir')", $sql, 'the trimmed name, compared by the column');
	pg_assert_contains("(folder_parent = '12')", $sql, 'among the parent\'s children');
	pg_assert_contains("(folder_id != '34')", $sql, 'the folder\'s own row left out');
	pg_assert_contains('LIMIT 1', $sql, 'one row is enough');
	pg_assert_false(stripos($sql, 'LOWER(') !== false, 'no case folding of its own');
	pg_assert_false(stripos($sql, 'COLLATE') !== false, 'the column\'s own collation');

	pg_assert_contains("(folder_id != '0')", pg_folder_name_in_use_sql(12, 'a'), 'a new folder leaves nothing out');
	pg_assert_contains("(folder_name = 'O\\'Brien')", pg_folder_name_in_use_sql(1, "O'Brien"), 'the name is escaped');
}

function test_folder_names_are_not_compared_in_php()
{
	pg_assert_false(function_exists('pg_folder_name_taken'), 'the PHP comparison is gone');
	pg_assert_false(function_exists('pg_folder_sibling_names'), 'no sibling list read for PHP to compare');
}

function folder_sibling_name_test_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = (int) strpos($source, 'function ' . $name . '(');
	$end = strpos($source, "\nfunction ", $start + 10);

	// PHP 7 reads a null length as 0, so the end of the file is spelled out.
	return (string) substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
}

function test_explorer_rename_asks_the_shared_query()
{
	$body = folder_sibling_name_test_body('includes/explorer/handle_items.php', 'pg_explorer_handle_rename');
	$check = strpos($body, "pg_folder_name_in_use(\$folder['folder_parent'], \$name, \$item_id)");

	pg_assert_true($check !== false, 'rename asks the shared query, leaving the folder itself out');
	pg_assert_true($check < strpos($body, 'UPDATE folder SET'), 'before the folder is written');
}

function test_explorer_move_refuses_a_folder_whose_name_a_sibling_has()
{
	$body = folder_sibling_name_test_body('includes/explorer/handle_items.php', 'pg_explorer_handle_move');
	$check = strpos($body, "pg_folder_name_in_use(\$target_id, \$folder['folder_name'], \$item_id)");

	pg_assert_true($check !== false, 'the move asks the shared query of the target\'s children');
	pg_assert_true($check < strpos($body, 'UPDATE folder SET'), 'before the folder is written');
	pg_assert_contains('$errors[] = lang(\'That name is already in use.', substr($body, $check, 300), 'a refused folder is an error of the batch, the rest still move');
}

function test_api_folders_refuse_a_name_a_sibling_has()
{
	$create = folder_sibling_name_test_body('includes/api/resources/folders.php', 'api_folders_create');
	$check = strpos($create, 'api_value(pg_folder_name_in_use_sql($parent_id, $name))');
	pg_assert_true($check !== false, 'create asks the shared query through the API reader');
	pg_assert_true($check < strpos($create, 'INSERT INTO folder'), 'create asks before it writes');

	$update = folder_sibling_name_test_body('includes/api/resources/folders.php', 'api_folders_update');
	$check = strpos($update, 'api_value(pg_folder_name_in_use_sql($new_parent, $new_name, $id))');
	pg_assert_true($check !== false, 'update asks the shared query, leaving the folder itself out');
	pg_assert_true($check < strpos($update, 'api_dry_run_stop('), 'before the dry run answers');
}
