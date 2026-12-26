<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a record completed by staff enters the form's open application
 * programme: Add Submitted Form's and the API's shared writer
 * (pg_submitted_form_create(), includes/fn/submitted_form_writes.php) and
 * Import Submitted Forms (import_submitted_forms.php), apart from the
 * notification e-mails.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

function application_staff_entry_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$body = substr($source, (int) strpos($source, 'function ' . $function . '('));

	return substr($body, 0, (int) strpos($body, "\n}\n"));
}

function test_application_staff_entry_create_enters_a_completed_record()
{
	$create = application_staff_entry_test_body('includes/fn/submitted_form_writes.php', 'pg_submitted_form_create');
	$entry = strpos($create, 'pg_application_entry_record($page_id, $form_id);');

	pg_assert_true($entry !== false, 'the writer enters the record in the open programme');
	pg_assert_true($entry > strpos($create, 'pg_signature_store_pending('), 'after every answer is stored');
	pg_assert_true(strpos($create, "if (\$complete) {\n        pg_application_entry_record(") !== false, 'only a completed record, whatever the notification switch says');

	$notify = substr($create, (int) strpos($create, 'if ($complete && $send_notifications)'));
	$notify = substr($notify, 0, (int) strpos($notify, "\n    }\n"));
	pg_assert_false(strpos($notify, 'pg_application_entry_record(') !== false, 'not under the notification switch');
}

function test_application_staff_entry_paths_write_through_the_create()
{
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_submitted_form.php');
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
	$new = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_new.php');

	foreach (array('Add Submitted Form' => $add, 'the API' => $api, 'the designer\'s new record' => $new) as $path => $source) {
		pg_assert_contains('pg_submitted_form_create(', $source, $path . ' writes through the shared create');
		pg_assert_false(strpos($source, 'pg_application_entry_record(') !== false, $path . ' enters nothing of its own');
	}
}

function test_application_staff_entry_import_enters_completed_rows()
{
	$import = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_submitted_forms.php');
	$entry = strpos($import, "if (\$complete === '1') {\n                    pg_application_entry_record(\$custom_form_page_id, \$submitted_form_id);");

	pg_assert_true($entry !== false, 'a row imported complete enters the open programme');
	pg_assert_true($entry > strpos($import, 'INSERT INTO form_data'), 'after the row\'s answers are stored');
	pg_assert_true($entry < strpos($import, "pg_list_run_note(\$run, array('+', 'imported'));\n            }"), 'inside the row loop');
	pg_assert_false(strpos($import, 'pg_send_custom_form_notifications(') !== false, 'import sends nothing');

	pg_assert_same('1', pg_submitted_form_import_complete('Complete'), 'a complete row enters');
	pg_assert_same('0', pg_submitted_form_import_complete(' incomplete '), 'an incomplete row does not');
}
