<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an application form of several steps with documents: the fields a
 * rule hid from its sender are not asked of staff, and a file the server did
 * not keep is named on the form that comes back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

function kg_hunt_fields()
{
	$rule = '{"shown_when":{"field":"allergy","answers":["Yes"]}}';

	return array(
		array('id' => '1', 'name' => 'child', 'label' => 'Child', 'type' => 'text box', 'required' => '1', 'rules' => null),
		array('id' => '2', 'name' => 'allergy', 'label' => 'Any allergy?', 'type' => 'pick list', 'required' => '1', 'rules' => null),
		array('id' => '3', 'name' => 'which', 'label' => 'Which allergy?', 'type' => 'text box', 'required' => '1', 'rules' => $rule),
		array('id' => '4', 'name' => 'report', 'label' => 'Report', 'type' => 'file upload', 'required' => '1', 'rules' => $rule),
	);
}

// A question "Show this field if" hid from the sender has an empty answer by
// right: it must not stop staff who correct another answer.
function test_kg_hunt_rule_hidden_fields_follow_the_answers()
{
	$rows = array(
		array('form_field_id' => '1', 'data' => 'Ada', 'file_id' => '0'),
		array('form_field_id' => '2', 'data' => 'No', 'file_id' => '0'),
		array('form_field_id' => '3', 'data' => '', 'file_id' => '0'),
		array('form_field_id' => '4', 'data' => '', 'file_id' => '0'),
	);

	pg_assert_same(array('3' => true, '4' => true), pg_submitted_form_rule_hidden_in(kg_hunt_fields(), $rows, array()), 'the stored answer hides both');
	pg_assert_same(array(), pg_submitted_form_rule_hidden_in(kg_hunt_fields(), $rows, array('2' => 'Yes')), 'the answer being saved is the one that counts');
	pg_assert_same(array('3' => true, '4' => true), pg_submitted_form_rule_hidden_in(kg_hunt_fields(), array(), array('2' => 'No')), 'a record typed in by staff');
}

function test_kg_hunt_quick_complete_passes_over_hidden_fields()
{
	$stored = array('1' => 'Ada', '2' => 'No', '3' => '', '4' => '');

	pg_assert_same('', pg_submitted_form_quick_missing(kg_hunt_fields(), $stored, array('3' => true, '4' => true)), 'a hidden question is not missing');
	pg_assert_same(lang(array('string' => '{var:1} is required.', 'vars' => 'Which allergy?')), pg_submitted_form_quick_missing(kg_hunt_fields(), $stored), 'a shown one is');
}

function test_kg_hunt_every_staff_door_asks_the_rules()
{
	foreach (array('/edit_submitted_form.php', '/includes/fn/submitted_form_writes.php', '/includes/fn/submitted_form_list_edit.php', '/includes/api/resources/forms.php') as $file) {
		pg_assert_contains('pg_submitted_form_rule_hidden(', (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $file);
	}
}

// Only the refused file was named; the ones sent beside it were gone too, and
// an optional one went missing from the record without a word.
function test_kg_hunt_files_of_a_refused_form_are_named()
{
	$fields = array(
		array('id' => '4', 'type' => 'file upload', 'label' => 'Photo:'),
		array('id' => '5', 'type' => 'file upload', 'label' => 'Certificate'),
		array('id' => '6', 'type' => 'text box', 'label' => 'Child'),
	);
	$files = array('4' => array('name' => 'a<b.jpg'), '5' => array('name' => 'bad.php'));

	$text = pg_cf_files_again_message($fields, $files, array('5' => 'refused'));
	pg_assert_contains('Photo (a&lt;b.jpg)', $text, 'the file nobody complained about');
	pg_assert_true(strpos($text, 'bad.php') === false, 'the refused one has its own text');
	pg_assert_same('', pg_cf_files_again_message($fields, array('4' => array('name' => '')), array()), 'nothing was chosen');
	pg_assert_contains('pg_cf_files_again_message(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php'));
}

// A reload keeps the answers of a stepped form but no file.
function test_kg_hunt_draft_names_the_lost_files()
{
	pg_assert_contains('data-pg-step-files', _pg_cf_steps_progress_html(array(array('title' => 'A'), array('title' => 'B')), 'pg-cf-draft:form:7'));
	pg_assert_true(strpos(_pg_cf_steps_progress_html(array(array('title' => 'A'), array('title' => 'B')), ''), 'data-pg-step-files') === false, 'no draft, no line');
}

// A form that asks one name leaves the other column NULL, and CONCAT() of a
// NULL is NULL: the contact read as "[No Name]".
function test_kg_hunt_contact_with_one_name_is_named()
{
	foreach (array('/edit_submitted_form.php', '/includes/fn/submitted_form_list.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		pg_assert_contains("['contact_name'] = pg_person_name(", str_replace('$contact_name = ', "['contact_name'] = ", $source), $file);
		pg_assert_true(strpos($source, 'CONCAT(contacts.') === false, $file . ' joins no NULL');
	}

	pg_assert_same('Lee', pg_person_name(null, 'Lee'), 'a last name alone');
}

// The file's link is a button, which no print shows: the sheet read "No file
// chosen" for a document that is there.
function test_kg_hunt_print_names_the_attached_file()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	pg_assert_contains('<div class="d-none pg-print-block">', $source, 'the file name on paper');
	pg_assert_contains('pg-print-none', $source, 'the box to replace it stays off the paper');
}
