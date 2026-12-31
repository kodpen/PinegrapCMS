<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the upload folder a save writes for a form's field
 * (includes/fn/form_upload_folder.php): a stored folder stays when the save
 * does not change it, a new one asks for the right to edit it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_upload_folder_save($id, $folder, $stored, $may)
{
	$input = array('id' => $id, 'folder' => $folder, 'stored' => $stored, 'folders' => array(10, 20), 'may' => $may);
	$out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_upload_folder_run.php') . ' ' . escapeshellarg(json_encode($input)) . ' 2>&1');
	$answer = json_decode((string) $out, true);
	pg_assert_true(is_array($answer), 'the save ran: ' . $out);

	return $answer;
}

function test_an_untouched_upload_folder_stays_whoever_saves()
{
	pg_assert_same(array('folder' => 10, 'said' => ''), pg_test_upload_folder_save(5, 10, 10, array(20)), 'somebody without the right to it');
	pg_assert_same(array('folder' => 10, 'said' => ''), pg_test_upload_folder_save(5, 10, 10, null), 'a job, nobody signed in');
	pg_assert_same(10, pg_test_upload_folder_save(5, null, 10, null)['folder'], 'a control that names no folder');
}

function test_a_new_upload_folder_asks_for_the_right_to_it()
{
	pg_assert_same(array('folder' => 20, 'said' => ''), pg_test_upload_folder_save(5, 20, 10, array(20)), 'allowed');

	$refused = pg_test_upload_folder_save(5, 20, 10, array());
	pg_assert_same(10, $refused['folder'], 'refused: what was set stays');
	pg_assert_contains('CV', $refused['said'], 'and the save says so');

	$refused = pg_test_upload_folder_save(0, 20, 0, null);
	pg_assert_same(0, $refused['folder'], 'a new field has nothing to keep');
	pg_assert_contains('CV', $refused['said']);
}

function test_an_upload_folder_that_is_gone_or_taken_off_is_cleared()
{
	pg_assert_same(array('folder' => 0, 'said' => ''), pg_test_upload_folder_save(5, 77, 77, array(77)), 'deleted');
	pg_assert_same(array('folder' => 0, 'said' => ''), pg_test_upload_folder_save(5, 0, 10, array()), 'taken off');
}

function test_upload_folder_of_an_option_and_what_the_screens_say()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
	pg_assert_contains('pg_form_upload_folder_checked(', $form, 'an option of Edit Field keeps its folder too');
	pg_assert_contains('pg_form_upload_folder_refused_text()', $form, 'Add and Edit Field say it');

	foreach (array('add_field.php', 'edit_field.php') as $file) {
		pg_assert_contains('pg_field_form_option_notices(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	pg_assert_contains("] = pg_form_upload_folder_for_save(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php'), 'the writer of a designed form asks it');
	pg_assert_contains('pg_form_upload_folder_refused_text()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php'), 'the designer says it');
}
