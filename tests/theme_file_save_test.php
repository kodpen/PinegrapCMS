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

require_once(__DIR__ . '/helpers/source_reader.php');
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
	pg_assert_same('', pg_theme_file_folder_refusal('9', 9, true, array(9, 10), 9), 'a theme sent to the bin itself keeps the bin');
	pg_assert_same('binned', pg_theme_file_folder_refusal('7', 9, true, array(9, 10), 9), 'and takes no live folder');
	pg_assert_same('', pg_theme_file_folder_refusal('7', 10, true, array(9, 10), 9), 'one carried in with its folder may leave it');
}

function test_theme_file_validate_reads_the_folder()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');

	pg_assert_contains('pg_theme_file_folder_refusal(', $source, 'the save checks the folder');
	pg_assert_contains("lang('The folder you selected no longer exists. Please select another folder.')", $source, 'a deleted folder is named');
	pg_assert_contains("lang('A folder in the recycle bin cannot be used here.')", $source, 'the bin is named');
}

function test_theme_file_save_puts_the_file_back_on_a_failed_update()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');
	$update = strpos($source, "UPDATE files \n        SET \n            name = ?");
	$back = strpos($source, "@rename(FILE_DIRECTORY_PATH . '/' . \$name, FILE_DIRECTORY_PATH . '/' . \$original_name)");

	pg_assert_same(true, ($update !== false) && ($back !== false) && ($update < $back), 'the file goes back to its stored name after a failed update');
	pg_assert_same(false, (bool) preg_match('/WHERE id = \?";\s*\n\s*\n\s*\$result = db_q\(\$query, array\(\(string\) \$name,[^;]*\) or output_error/', $source), 'the record update is not ended by output_error() alone');
}

function test_theme_file_save_brings_a_stored_theme_home()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');

	pg_assert_contains('pg_file_storage_bring_home(array($audit_id))', $source, 'a theme an earlier fetch left in the object store comes back to the disk');
}

function test_theme_file_folder_options_keep_a_binned_folder()
{
	$offered = '<option value="3">Pages</option><option value="4">Styles</option>';
	$kept = pg_theme_file_folder_options($offered, 10, 'Old <Themes>', array(9, 10));

	pg_assert_same(0, strpos($kept, $offered), 'the offered folders come first, unchanged');
	pg_assert_contains('<option value="10" selected>', $kept, 'the binned folder the theme is in is offered and selected');
	pg_assert_contains(h('Old <Themes>') . ' ' . lang('(in the Recycle Bin)'), $kept, 'its name is escaped and marked');
	pg_assert_same($offered, pg_theme_file_folder_options($offered, 4, 'Styles', array(9, 10)), 'an offered folder adds nothing');
	pg_assert_same($offered, pg_theme_file_folder_options($offered, 7, 'Gone', array(9, 10)), 'a folder outside the bin adds nothing');
	pg_assert_same(pg_folder_options_bin_only(9), pg_theme_file_folder_options($offered, 9, 'Bin', array(9, 10), 9), 'a theme sent to the bin itself is offered the bin alone');
	pg_assert_same($offered, pg_theme_file_folder_options($offered, 0, '', array(9, 10)), 'no folder adds nothing');
}

function test_edit_theme_offers_the_binned_folder()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_theme_file.php');

	pg_assert_contains('pg_theme_file_folder_options(select_folder($file_folder)', $source, 'Edit Theme keeps the folder the theme is in');
}

function test_theme_file_save_reads_missing_after_bringing_home()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');
	$home = strpos($source, 'pg_file_storage_bring_home(array($audit_id))');
	$again = strpos($source, "\$theme_file_missing = !is_file(FILE_DIRECTORY_PATH . '/' . \$name);");

	pg_assert_same(true, ($home !== false) && ($again !== false) && ($home < $again), 'the missing flag is read again once the theme came home');
}
