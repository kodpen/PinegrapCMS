<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a custom form changed after it has answers: a field added later
 * is shown unanswered on an old submission, and a choice taken out of a list
 * stays on the site's edit form.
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

// A field with no stored row was not asked when the form was sent: its
// default ("News: Yes") is not an answer. A staff field keeps its default,
// the visitor never saw it.
function test_field_added_later_is_unanswered()
{
	$fields = array(
		array('id' => '1', 'type' => 'text box', 'office_use_only' => '0'),
		array('id' => '2', 'type' => 'check box', 'office_use_only' => '0'),
		array('id' => '3', 'type' => 'pick list', 'office_use_only' => '1'),
		array('id' => '4', 'type' => 'file upload', 'office_use_only' => '0'),
		array('id' => '5', 'type' => 'signature', 'office_use_only' => '0'),
		array('id' => '6', 'type' => 'information', 'office_use_only' => '0'),
		array('id' => '7', 'type' => 'radio button', 'office_use_only' => '0'),
	);

	pg_assert_same(array(2, 7), pg_submitted_form_unanswered_ids($fields, array('1')), 'the fields the submission has no row for');
	pg_assert_same(array(), pg_submitted_form_unanswered_ids($fields, array(1, 2, '7')), 'none when all were answered');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('pg_submitted_form_unanswered_ids(', $screen, 'Edit Submitted Form empties them');
}

// A pick list with no empty choice made the browser choose the first one.
function test_unanswered_pick_list_offers_an_empty_choice()
{
	$options = array(array('id' => '9', 'label' => 'Web', 'value' => 'Web', 'default_selected' => '1'));
	$field = array('id' => '3', 'type' => 'pick list', 'multiple' => '0', 'required' => '0');
	$required = array('required' => '1') + $field;

	$blank = pg_submitted_form_empty_choice($options, '', $field);
	pg_assert_same(array('', 'Web'), array_column($blank, 'value'), 'the empty choice comes first');
	pg_assert_same($blank, pg_submitted_form_empty_choice($options, 'Web', $field), 'an answer given can be taken back');
	pg_assert_same($options, pg_submitted_form_empty_choice($options, 'Web', $required), 'not where one is required');
	pg_assert_same($blank, pg_submitted_form_empty_choice($options, '', $required), 'a required one left empty is not answered by the browser');
	pg_assert_same($blank, pg_submitted_form_empty_choice($blank, '', $field), 'a list that has one gets no second');
	pg_assert_same($options, pg_submitted_form_empty_choice($options, '', array('multiple' => '1') + $field), 'a multiple list can be left empty');
	pg_assert_same($options, pg_submitted_form_empty_choice($options, '', array('type' => 'radio button') + $field), 'a radio group too');
}

// The form item view page's edit form drew only the options the list has
// now: the save then stored the first option, or nothing, in place of a
// choice the visitor had made before the list changed.
function test_site_edit_form_keeps_a_removed_choice()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_form_item_view.php');
	$options = (int) strpos($source, 'FROM form_field_options');
	$list = (int) strpos($source, "case 'pick list':", $options);
	$between = substr($source, $options, $list - $options);

	pg_assert_contains('pg_submitted_form_keep_stored_options(', $between, 'the stored choice stays as an option');
	pg_assert_contains('pg_submitted_form_empty_choice(', $between, 'an empty answer stays empty');
	pg_assert_contains('pg_submitted_form_pick_list_options($options)', $source, 'options of one label are all offered');
}

// The API gave a renamed field's older answers under the old name, which its
// own update then refused as an unknown field.
function test_api_names_an_answer_by_its_field_today()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
	$start = (int) strpos($source, 'function api_form_submission_values(');
	$body = substr($source, $start, (int) strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("IF(COALESCE(form_fields.name, '') = '', form_data.name, form_fields.name) AS name", $body, 'the field\'s name, the stored one only when the field is gone');
}

// A file field taken off the canvas lost its answers' rows but left the
// visitors' files on the server, named by nothing.
function test_designer_field_delete_takes_its_uploads_along()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');
	$start = (int) strpos($source, 'function pg_form_answers_delete_field(');
	$body = substr($source, $start, ((int) strpos($source . "\nfunction ", "\nfunction ", $start + 10)) - $start);
	$files = strpos($body, 'pg_record_files_delete(');
	$rows = strpos($body, 'DELETE FROM form_data');

	pg_assert_true($files !== false, 'the owned files are deleted');
	pg_assert_true($files < $rows, 'before the rows that name them');
}

// Words typed before the field became a date came out as "//next week", and
// the record could not be saved again until they were deleted.
function test_an_answer_older_than_the_field_type_is_kept()
{
	pg_assert_true(pg_submitted_form_unreadable_answer('date', 'next week'), 'words in a date');
	pg_assert_true(pg_submitted_form_unreadable_answer('date', '15.03.2026'), 'a date as a text box kept it');
	pg_assert_true(pg_submitted_form_unreadable_answer('date and time', '2026-03-15'), 'a date without a time');
	pg_assert_true(pg_submitted_form_unreadable_answer('email address', 'none'), 'words in an e-mail address');
	pg_assert_true(!pg_submitted_form_unreadable_answer('date', '2026-03-15'), 'a stored date is read');
	pg_assert_true(!pg_submitted_form_unreadable_answer('time', '17:05:00'), 'a stored time');
	pg_assert_true(!pg_submitted_form_unreadable_answer('date', ''), 'nothing is no answer');
	pg_assert_true(!pg_submitted_form_unreadable_answer('text box', 'next week'), 'a text box takes any text');

	$field = array('type' => 'date');
	pg_assert_true(pg_submitted_form_answer_untouched($field, 'next week', array('next week')), 'left as it was shown');
	pg_assert_true(!pg_submitted_form_answer_untouched($field, 'next year', array('next week')), 'other words are checked as a date');
	pg_assert_true(!pg_submitted_form_answer_untouched($field, '3/15/2026', array('2026-03-15')), 'a real date is saved as always');
}

// A required field added later kept staff from correcting anything on an
// older submission until they made up an answer for its sender.
function test_a_question_never_asked_is_not_required_of_staff()
{
	pg_assert_true(pg_submitted_form_not_asked('', array()), 'no row and nothing posted');
	pg_assert_true(pg_submitted_form_not_asked(array('', ' '), array()), 'an empty group');
	pg_assert_true(pg_submitted_form_not_asked(null, array()), 'a radio group without a choice');
	pg_assert_true(!pg_submitted_form_not_asked('', array('')), 'asked and left empty');
	pg_assert_true(!pg_submitted_form_not_asked('Web', array()), 'answered now');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('|| ($not_asked && $complete && $submitted_forms_manager);', $screen, 'staff on a complete submission only');
}
