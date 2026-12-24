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
