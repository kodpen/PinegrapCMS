<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the submitted form fields shared by the create and the edit
 * screens (includes/forms/submitted_form_form.php): the type checks of a
 * posted value, and that both screens use the shared functions.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

/**
 * The liveform calls the field checks make, over a plain array of values.
 */
class pg_test_submitted_form_liveform
{
	public $values = array();
	public $errors = array();

	public function __construct($values)
	{
		$this->values = $values;
	}

	public function get_field_value($name)
	{
		return isset($this->values[$name]) ? $this->values[$name] : '';
	}

	public function check_field_error($name)
	{
		return isset($this->errors[$name]);
	}

	public function mark_error($name, $message)
	{
		$this->errors[$name] = $message;
	}

	public function assign_field_value($name, $value)
	{
		$this->values[$name] = $value;
	}
}

function pg_test_submitted_form_field($id, $type)
{
	return array('id' => $id, 'label' => 'Field ' . $id, 'type' => $type, 'rss_field' => '');
}

function test_submitted_form_check_field_marks_invalid_values()
{
	$liveform = new pg_test_submitted_form_liveform(array(
		'1' => 'not a date',
		'2' => 'not an address',
		'3' => '99:99 XM',
		'4' => 'not a date and time',
	));

	pg_submitted_form_check_field($liveform, pg_test_submitted_form_field('1', 'date'), 5, false);
	pg_submitted_form_check_field($liveform, pg_test_submitted_form_field('2', 'email address'), 5, false);
	pg_submitted_form_check_field($liveform, pg_test_submitted_form_field('3', 'time'), 5, false);
	pg_submitted_form_check_field($liveform, pg_test_submitted_form_field('4', 'date and time'), 5, false);

	pg_assert_same(array('1', '2', '3', '4'), array_map('strval', array_keys($liveform->errors)), 'every invalid value is marked');
}

function test_submitted_form_check_field_keeps_valid_and_empty_values()
{
	$liveform = new pg_test_submitted_form_liveform(array(
		'2' => 'someone@example.com',
		'5' => 'any text',
	));

	pg_submitted_form_check_field($liveform, pg_test_submitted_form_field('1', 'date'), 5, false);
	pg_submitted_form_check_field($liveform, pg_test_submitted_form_field('2', 'email address'), 5, false);
	pg_submitted_form_check_field($liveform, pg_test_submitted_form_field('5', 'text box'), 5, false);

	pg_assert_same(array(), $liveform->errors, 'an empty or valid value is no error');
}

function test_submitted_form_check_field_keeps_an_earlier_error()
{
	$liveform = new pg_test_submitted_form_liveform(array('1' => 'not a date'));
	$liveform->errors['1'] = 'Field 1 is required.';

	pg_submitted_form_check_field($liveform, pg_test_submitted_form_field('1', 'date'), 5, false);

	pg_assert_same('Field 1 is required.', $liveform->errors['1'], 'the required error stays');
}

function test_submitted_form_screens_use_shared_fields()
{
	foreach (array('add_submitted_form.php', 'edit_submitted_form.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		// The add screen checks and writes through the create path it shares
		// with the external API (includes/fn/submitted_form_writes.php).
		if ($file === 'add_submitted_form.php') {
			pg_assert_contains('pg_submitted_form_create_check(', $source, $file . ' checks through the shared create path');
			pg_assert_contains('pg_submitted_form_create(', $source, $file . ' writes through the shared create path');
			$source .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
		}

		pg_assert_contains('includes/forms/submitted_form_form.php', $source, $file . ' loads the shared fields');
		pg_assert_contains('pg_submitted_form_fields_markup(', $source, $file . ' prints the shared fields');
		pg_assert_contains('pg_submitted_form_check_field(', $source, $file . ' checks with the shared rules');
		pg_assert_contains('pg_submitted_form_store_upload(', $source, $file . ' stores uploads the shared way');
		pg_assert_contains('pg_submitted_form_save_value(', $source, $file . ' saves values the shared way');
		pg_assert_contains('validate_token_field()', $source, $file . ' checks the token');
	}
}

// A submission without a form_data row for a file field: db_item() returns
// null there, so the stored file is read only when a row came back, on the
// edit screen's markup, its replace and its delete path.
function test_submitted_form_file_field_without_a_row()
{
	$shared = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	pg_assert_contains("if ((\$attachment['state'] == 'ok') || (\$attachment['state'] == 'binned'))", $shared);
	pg_assert_contains('pg_submitted_form_attachment_state($file, ', $shared);
	pg_assert_false(strpos($shared, "if (\$file['name'] != '')") !== false);

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_same(2, substr_count($edit, 'pg_submitted_form_remove_upload($id, $field[\'id\'])'), 'replace and delete');
	pg_assert_false(strpos($edit, "if (\$file['id'] != '')") !== false);

	// The removal both share reads a record without a row for the field.
	$writes = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	pg_assert_contains("AND (file_id > 0)\");\n\n    \$owned = (\$form_id > 0) ? pg_record_files_owned(", $writes, 'no row, no file');
}

function test_submitted_form_marks_files_to_choose_again()
{
	$liveform = new pg_test_submitted_form_liveform(array());
	$liveform->errors['3'] = 'blocked name';

	$fields = array(
		pg_test_submitted_form_field('1', 'file upload'),
		pg_test_submitted_form_field('2', 'file upload'),
		pg_test_submitted_form_field('3', 'file upload'),
		pg_test_submitted_form_field('4', 'text box'),
	);
	$files = array(
		'1' => array('name' => 'contract.pdf'),
		'2' => array('name' => ''),
		'3' => array('name' => 'run.php'),
		'4' => array('name' => 'other.pdf'),
	);

	pg_submitted_form_mark_chosen_files($liveform, $fields, $files);

	pg_assert_same(array('1'), $liveform->get_field_value(PG_SUBMITTED_FORM_CHOOSE_AGAIN), 'only a chosen file without its own error is marked');

	pg_submitted_form_mark_chosen_files($liveform, $fields, array());
	pg_assert_same(array(), $liveform->get_field_value(PG_SUBMITTED_FORM_CHOOSE_AGAIN), 'no file chosen, no mark');
}

function test_submitted_form_screens_mark_chosen_files()
{
	foreach (array('add_submitted_form.php', 'edit_submitted_form.php') as $screen) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_contains('pg_submitted_form_mark_chosen_files(', $source, $screen . ' marks the files to choose again before sending the form back');
	}
}

function test_submitted_form_start_value_takes_the_folder_name()
{
	$field = array('default_value' => 'Stale', 'use_folder_name_for_default_value' => '1');

	pg_assert_same('İzmir Şubesi', pg_submitted_form_start_value($field, 'İzmir Şubesi'), 'a folder name field starts with the folder name');
	pg_assert_same('Stale', pg_submitted_form_start_value($field, ''), 'without a folder name it falls back to the default value');

	$field['use_folder_name_for_default_value'] = '0';
	pg_assert_same('Stale', pg_submitted_form_start_value($field, 'İzmir Şubesi'), 'a field without the switch keeps its default value');

	pg_assert_same('', pg_submitted_form_start_value(array('default_value' => null), 'İzmir Şubesi'), 'a field without either starts empty');
}

function test_submitted_form_new_form_reads_the_folder_name()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	pg_assert_contains('use_folder_name_for_default_value', $source, 'the fields query reads the folder name switch');
	pg_assert_same(6, substr_count($source, '$start_value'), 'text box, text area, pick list, radio and check box start from the start value, set once per field');

	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_submitted_form.php');
	pg_assert_contains('pg_submitted_form_fields_markup($liveform, $user, $page_id, $office_use_only_access, \'\', $folder_id)', $add, 'the create screen passes the custom form page\'s folder');
}

function test_submitted_form_email_box_attributes()
{
	$attrs = pg_submitted_form_email_attrs('email address');
	pg_assert_same('email', $attrs['type'], 'an e-mail field is an e-mail box');
	pg_assert_same('email', $attrs['inputmode'], 'with the e-mail keyboard');
	pg_assert_same('false', $attrs['spellcheck'], 'without spelling fixes');
	pg_assert_same('off', $attrs['autocapitalize'], 'without a capital first letter');
	pg_assert_same(array(), pg_submitted_form_email_attrs('text box'), 'a text box takes none');
}

function test_add_submitted_form_reads_the_pressed_button()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_submitted_form.php');
	pg_assert_true(strpos($source, "field_in_session('complete_button')") === false, 'the complete button is not read from the session');
	pg_assert_true(strpos($source, "field_in_session('save_for_later_button')") === false, 'the save for later button is not read from the session');
	pg_assert_true(strpos($source, "isset(\$_POST['complete_button'])") !== false, 'the button of this request decides');
}

// The create and edit screens follow the wide edit layout: Form Data in the
// form column, a sticky status column, a sticky save bar.
function test_submitted_form_layout()
{
	$row = pg_submitted_form_status_row('Reference Code', '<b>X</b>', false);
	pg_assert_contains('<dt class="fw-normal">Reference Code</dt>', $row, 'the label is the term');
	pg_assert_contains('<b>X</b></dd>', $row, 'the value is printed as given');
	pg_assert_contains('border-bottom', $row, 'a row before the last is ruled');
	pg_assert_same(false, strpos(pg_submitted_form_status_row('A', 'B'), 'border-bottom'), 'the last row is not');

	$html = pg_submitted_form_layout('<p>DATA</p>', '<p>STATUS</p>', '<button>SAVE</button>');
	pg_assert_contains('col-12 lg:col-8 2xl:col-9 order-1', $html, 'form column');
	pg_assert_contains('col-12 lg:col-4 2xl:col-3 order-2', $html, 'status column');
	pg_assert_contains('style="top:3.3rem;"', $html, 'the status box sticks below the top bar');
	pg_assert_contains('col-12 order-3 position-sticky', $html, 'sticky save bar');
	pg_assert_contains('<button>SAVE</button>', $html, 'the buttons go in the bar');
	pg_assert_same(true, strpos($html, 'DATA') < strpos($html, 'STATUS'), 'the status column follows the form column in source order');

	$card = pg_submitted_form_status_card('Summary', '<dl>R</dl>');
	pg_assert_contains('<h2 class="card-header', $card, 'the card title is a heading');
	pg_assert_contains('<dl>R</dl>', $card, 'the body is printed as given');

	foreach (array('add_submitted_form.php', 'edit_submitted_form.php') as $screen) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_contains('pg_submitted_form_layout(', $source, $screen . ' uses the shared layout');
	}

	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('form="pg_record_offline_payment"', $edit, 'the payment button in the status column posts its own form, not a nested one');
}
