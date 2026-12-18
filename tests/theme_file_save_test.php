<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Edit Theme save (includes/forms/theme_file_form.php): a
 * folder changed to one deleted or sent to the Recycle Bin meanwhile is
 * refused, a record update that fails puts the renamed file back under its
 * stored name, and a theme left in the object store is fetched home.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');

function test_theme_file_folder_refusal()
{
	pg_assert_same('', pg_theme_file_folder_refusal('4', 4, true, array(9, 10)), 'the stored folder is kept');
	pg_assert_same('', pg_theme_file_folder_refusal('7', 4, true, array(9, 10)), 'another folder that exists');
	pg_assert_same('missing', pg_theme_file_folder_refusal('7', 4, false, array(9, 10)), 'a folder deleted since the form was drawn');
	pg_assert_same('missing', pg_theme_file_folder_refusal('0', 4, false, array()), 'no folder');
	pg_assert_same('missing', pg_theme_file_folder_refusal('', 4, false, array()), 'an empty value');
	pg_assert_same('bin', pg_theme_file_folder_refusal('9', 4, true, array(9, 10)), 'the Recycle Bin');
	pg_assert_same('bin', pg_theme_file_folder_refusal('10', 4, true, array(9, 10)), 'a folder inside the Recycle Bin');
	pg_assert_same('', pg_theme_file_folder_refusal('10', 10, true, array(9, 10)), 'a theme already in the bin keeps its folder');
}

function test_theme_file_validate_reads_the_folder()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');

	pg_assert_contains('pg_theme_file_folder_refusal(', $source, 'the save checks the folder');
	pg_assert_contains("lang('The folder you selected no longer exists. Please select another folder.')", $source, 'a deleted folder is named');
	pg_assert_contains("lang('A folder in the recycle bin cannot be used here.')", $source, 'the bin is named');
}

function test_theme_file_save_puts_the_file_back_on_a_failed_update()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');
	$update = strpos($source, "UPDATE files \n        SET \n            name = ?");
	$back = strpos($source, "@rename(FILE_DIRECTORY_PATH . '/' . \$name, FILE_DIRECTORY_PATH . '/' . \$original_name)");

	pg_assert_same(true, ($update !== false) && ($back !== false) && ($update < $back), 'the file goes back to its stored name after a failed update');
	pg_assert_same(false, (bool) preg_match('/WHERE id = \?";\s*\n\s*\n\s*\$result = db_q\(\$query, array\(\(string\) \$name,[^;]*\) or output_error/', $source), 'the record update is not ended by output_error() alone');
}

function test_theme_file_save_brings_a_stored_theme_home()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');

	pg_assert_contains('pg_file_storage_bring_home(array($audit_id))', $source, 'a theme an earlier fetch left in the object store comes back to the disk');
}
