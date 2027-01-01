<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page with two form widgets (includes/fn/form_widget_parts.php):
 * a sent form asks for the fields its own widget draws and takes only those,
 * a post that names no widget of the page is held to all of them, and a
 * record is later held to the form it was sent with.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_parts.php');

function form_widget_parts_test_tree($names)
{
	return array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array_map(function ($name) {
		return array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(
			array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => $name))), 'children' => array());
	}, $names));
}

function form_widget_parts_test_widgets()
{
	return array(
		array('id' => 31, 'tree' => form_widget_parts_test_tree(array('full_name', 'E-mail'))),
		array('id' => 32, 'tree' => form_widget_parts_test_tree(array('e-mail', 'note'))),
	);
}

function form_widget_parts_test_rows()
{
	return array(
		array('id' => '1', 'name' => 'full_name', 'required' => '1'),
		array('id' => '2', 'name' => 'e-mail', 'required' => '1'),
		array('id' => '3', 'name' => 'note', 'required' => '0'),
		array('id' => '4', 'name' => 'kept_answer', 'required' => '1'),
	);
}

function form_widget_parts_test_sent($key)
{
	$sent = pg_form_part_sent(7, $key, form_widget_parts_test_rows(), form_widget_parts_test_widgets());

	return array($sent['widget'], implode(',', array_column($sent['fields'], 'id')));
}

function test_form_parts_the_sent_form_asks_for_its_own_fields()
{
	pg_assert_same(array(31, '1,2'), form_widget_parts_test_sent('31'), 'the first form');
	pg_assert_same(array(32, '2,3'), form_widget_parts_test_sent('32'), 'the second form is not asked for the first one\'s name');
}

function test_form_parts_a_post_without_a_widget_of_the_page_asks_for_everything()
{
	foreach (array('', null, '0', '33', '-31', '31 ', '031', '31x', array('31'), 31.5, '99999999999999999999') as $key) {
		pg_assert_same(array(0, '1,2,3,4'), form_widget_parts_test_sent($key), 'key ' . json_encode($key));
	}
}

function test_form_parts_a_widget_that_draws_no_field_of_the_page_asks_for_everything()
{
	$sent = pg_form_part_sent(7, '40', form_widget_parts_test_rows(), array(array('id' => 40, 'tree' => form_widget_parts_test_tree(array('not_saved_yet')))));
	pg_assert_same(array(0, 4), array($sent['widget'], count($sent['fields'])));
}

// The page is drawn by name, so a control with an old row id asks for the
// field it posts.
function test_form_parts_a_field_is_the_one_the_page_draws()
{
	$tree = form_widget_parts_test_tree(array('note'));
	$tree['children'][0]['props']['_cf'] = array('ids' => array('7' => 1));
	pg_assert_same(array(3), pg_form_part_drawn($tree, 7, form_widget_parts_test_rows()));
	pg_assert_same(array(1), pg_form_part_drawn($tree, 7, array(array('id' => 1, 'name' => 'renamed'))), 'without a row of the name, the row it is stamped with');
}

function test_form_parts_the_form_a_record_was_sent_with()
{
	$parts = array(31 => array(1, 2), 32 => array(2, 3));
	pg_assert_same(31, pg_form_part_of_record($parts, array('1', '2')), 'the first form');
	pg_assert_same(32, pg_form_part_of_record($parts, array(2, 3)), 'the second form');
	pg_assert_same(0, pg_form_part_of_record($parts, array(1, 2, 3)), 'a record from before asks for everything');
	pg_assert_same(0, pg_form_part_of_record($parts, array(2)), 'a field of both forms tells nothing');
	pg_assert_same(0, pg_form_part_of_record($parts, array()), 'nor does an empty record');
	pg_assert_same(0, pg_form_part_of_record($parts, array(9)), 'nor a field of neither');
	pg_assert_same(42, pg_form_part_of_record(array(41 => array(1, 2), 42 => array(2)), array(2)), 'a small form inside a larger one: the larger one would have its name');
	pg_assert_same(41, pg_form_part_of_record(array(41 => array(1, 2)), array(1)), 'one form');
	pg_assert_same(32, pg_form_part_of_record($parts, array(2, 3, 9)), 'a question taken off the page with its answers kept is drawn by no form and says nothing');
}

function test_form_parts_fields_of_the_other_form_are_not_missing()
{
	$parts = array(31 => array(1, 2), 32 => array(2, 3));
	$rows = form_widget_parts_test_rows();
	pg_assert_same(array(1 => true), pg_form_part_left_out($parts, $rows, array(2, 3)), 'the first form\'s name; a field no form draws stays asked');
	pg_assert_same(array(), pg_form_part_left_out($parts, $rows, array(1, 2, 3)));
	pg_assert_same(array(), pg_form_part_left_out(array(31 => array(1, 2)), $rows, array(1, 2)), 'one form, nothing changes');
}

// What comes with the post beside the form's own fields is not read.
function test_form_parts_a_field_of_the_other_form_is_dropped_from_the_post()
{
	$liveform = new class {
		public $values = array('1' => 'Ada', '1_other' => 'x', 'rows_1' => '[]', '1_strokes' => 's', '2' => 'a@example.com', '11' => 'stays');
		public function field_in_session($field) { return isset($this->values[$field]); }
		public function assign_field_value($field, $value) { $this->values[$field] = $value; }
	};
	$was = array($_POST, $_REQUEST, $_FILES);
	$_POST = $_REQUEST = $liveform->values;
	$_FILES = array('1' => array('name' => 'a.txt'), '2' => array('name' => 'b.txt'));
	pg_form_part_drop($liveform, array(array('id' => '1')));
	$left = array(array_keys($_POST), array_keys($_REQUEST), array_keys($_FILES));
	list($_POST, $_REQUEST, $_FILES) = $was;

	pg_assert_same(array(array(2, 11), array(2, 11), array(2)), $left);
	pg_assert_same(array('1' => '', '1_other' => '', 'rows_1' => '', '1_strokes' => '', '2' => 'a@example.com', '11' => 'stays'), $liveform->values);
}

function test_form_parts_every_door_goes_through_them()
{
	$entry = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	$asked = strpos($entry, 'pg_form_part_sent(');
	pg_assert_true(($asked !== false) && ($asked < strpos($entry, '$single_value_fields = array(')), 'before anything reads the fields');
	pg_assert_contains('pg_cf_quiz_score($page_fields', $entry, 'a quiz counts every question of the page, or the other form would pass it');
	pg_assert_contains('pg_form_part_not_asked(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php'), 'the panel, the API and the import');
	pg_assert_contains('_pg_cf_wanted_fields(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_parts.php'), 'one reading of a widget\'s fields');
	pg_assert_contains('name="pg_form_widget"', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'), 'the form says which widget it is');
}

function test_form_parts_two_stepped_forms_keep_their_own_draft()
{
	pg_assert_same('pg-cf-draft:form:12:31', pg_cf_draft_key(12, 'form', 31));
	pg_assert_same('pg-cf-draft:form:12', pg_cf_draft_key(12, 'form', 0));
}

// The visitor who sends the contact form in the footer still finds the
// application form above it.
function test_form_parts_the_thanks_of_one_form_leave_the_other()
{
	$widgets = form_widget_parts_test_widgets();
	pg_assert_same(array('7_form' => 32), pg_form_part_confirmation(7, 32, $widgets), 'the address names the form that was sent');
	pg_assert_same(array(), pg_form_part_confirmation(7, 31, array($widgets[0], $widgets[0])), 'one form, twice on the page: the address stays as it was');
	pg_assert_same(array(), pg_form_part_confirmation(7, 0, $widgets), 'a post that named no form');

	pg_assert_true(pg_form_part_other_confirmed(array('7_form' => '32'), 7, 31, $widgets), 'the first form is drawn');
	pg_assert_same(false, pg_form_part_other_confirmed(array('7_form' => '32'), 7, 32, $widgets), 'the second gives way to its thanks');

	foreach (array(array(), array('7_form' => '99'), array('7_form' => array('32')), array('7_form' => '32x'), array('8_form' => '32')) as $get) {
		pg_assert_same(false, pg_form_part_other_confirmed($get, 7, 31, $widgets), json_encode($get));
	}

	pg_assert_contains('pg_form_part_confirmation(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php'));
	pg_assert_contains('!pg_form_part_other_confirmed($_GET', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'));
}

function test_form_parts_a_mail_lists_the_questions_of_the_form_that_was_sent()
{
	$rows = form_widget_parts_test_rows();
	$list = "Name: ^^full_name^^\nE-mail: ^^e-mail^^\nNote: ^^note^^";
	pg_assert_same("E-mail: ^^e-mail^^\nNote: ^^note^^", pg_form_part_mail_list($list, 7, 1, $rows, array(1 => true)), 'the second form was sent');
	pg_assert_same($list, pg_form_part_mail_list($list, 7, 1, $rows, array()), 'a page with one form, or a record of no known form');
	pg_assert_same("Hello ^^full_name^^, thank you.", pg_form_part_mail_list("Hello ^^full_name^^, thank you.", 7, 1, $rows, array(1 => true)), 'a text somebody wrote');
	pg_assert_same(2, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_mails.php'), 'pg_form_part_mail_list('), 'the sender and the staff');
}
