<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the submitted forms list's quick edit
 * (includes/fn/submitted_form_list_edit.php) against the submitted form
 * screen: the field a required-field refusal names, an upload whose file is
 * gone, a form editor typed in another case, the status cell of a row the
 * list's filter no longer holds, and the translation job a completed record
 * opens.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

function pg_test_sf_quick_hunt_function($file, $name)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$body = substr($source, (int) strpos($source, 'function ' . $name . '('));

	return substr($body, 0, (int) strpos($body, "\n}\n"));
}

// A required field without a label is named by its field name, as the
// screen's refusal names it (pg_submitted_form_field_caption()).
function test_sf_quick_hunt_missing_names_unlabelled_field()
{
	$fields = array(array('id' => '5', 'name' => 'phone', 'label' => '', 'type' => 'text box', 'required' => '1'));

	pg_assert_same(lang(array('string' => '{var:1} is required.', 'vars' => 'phone')), pg_submitted_form_quick_missing($fields, array()));
	pg_assert_true(strpos(pg_test_sf_quick_hunt_function('includes/fn/submitted_form_list_edit.php', 'pg_submitted_form_quick_stored_fields'), 'name') !== false, 'the fields are read with their name');
}

// An upload whose file was deleted from Files holds no file: the screen
// refuses to complete such a record, so the list reads the file itself.
function test_sf_quick_hunt_deleted_upload_is_missing()
{
	$read = pg_test_sf_quick_hunt_function('includes/fn/submitted_form_list_edit.php', 'pg_submitted_form_quick_stored_fields');

	pg_assert_true(preg_match('/LEFT JOIN files ON form_data\.file_id = files\.id/', $read) === 1, 'the stored upload is joined with its file');
	pg_assert_true(strpos($read, 'files.id AS file_id') !== false, 'a gone file reads as no file');
}

// The same form editor typed in another case is no change: usernames match
// whatever their case, so it would write a revision and a log line for
// nothing.
function test_sf_quick_hunt_form_editor_case_is_no_change()
{
	$record = array('complete' => '0', 'form_editor_username' => 'Editor');

	pg_assert_false(pg_submitted_form_quick_changed('form_editor', $record, 'editor'));
	pg_assert_true(pg_submitted_form_quick_changed('form_editor', $record, 'other'));
	pg_assert_true(pg_submitted_form_quick_changed('form_editor', $record, ''));
	pg_assert_false(pg_submitted_form_quick_changed('status', $record, '0'));
	pg_assert_true(pg_submitted_form_quick_changed('status', $record, '1'));
}

// A row the list's filter no longer holds (completed in the Incomplete
// view) keeps the list's status pills, Answered included.
function test_sf_quick_hunt_status_pills_shared()
{
	$row = pg_submitted_form_list_row(array(
		'id' => '3', 'complete' => '1', 'answered' => '1', 'form_name' => 'F', 'reference_code' => 'R',
		'contact_id' => null, 'contact_name' => null, 'submitted_username' => '', 'form_editor_username' => '',
		'submitted_timestamp' => '1700000000', 'last_modified_username' => '', 'last_modified_timestamp' => '1700000000',
	), false);

	pg_assert_same($row['cells']['status']['html'], pg_submitted_form_list_status_html(true, true));
	pg_assert_true(strpos(pg_submitted_form_list_status_html(false, false), 'pg-tone-amber') !== false);

	$quick = pg_test_sf_quick_hunt_function('includes/fn/submitted_form_list_edit.php', 'pg_submitted_form_quick_update');
	pg_assert_true(strpos($quick, 'pg_submitted_form_list_status_html(') !== false, 'the answer draws the status as the list does');
}

// A record completed on the list opens the form's translation job, as the
// screen's Complete and the designer's Publish do.
function test_sf_quick_hunt_complete_opens_translation_job()
{
	$quick = pg_test_sf_quick_hunt_function('includes/fn/submitted_form_list_edit.php', 'pg_submitted_form_quick_update');
	$at = strpos($quick, 'pg_submitted_form_complete(');
	$job = strpos($quick, 'pg_tr_records_saved(');

	pg_assert_true(($at !== false) && ($job !== false) && ($job > $at), 'completing opens the translation job after the write');
}
