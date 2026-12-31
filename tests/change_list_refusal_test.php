<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refusal of a proposed list value
 * (includes/workspace/change_list_refusal.php): it names the entry and what
 * is wrong with it, a new form's fields first of all, and the guide says the
 * shape a form's fields are sent in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_form_new.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');

function change_list_refusal_general($label)
{
	return lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => $label));
}

// The shapes an assistant writes when it is asked for a form: each refusal
// says what to put right, by both doors of propose_change.
function test_change_list_refusal_form_fields()
{
	$field = ws_assist_fn_kinds()['form_new']['fields']['fields'];
	$sent = array(
		array('label' => 'ad', 'type' => 'text', 'required' => true),
		array('label' => 'visit', 'type' => 'textarea'),
		array('label' => 'color', 'type' => 'checkbox', 'options' => array('Blue', 'Red, dark')),
	);

	foreach (array('sent' => $sent, 'as JSON' => json_encode($sent)) as $how => $value) {
		$refused = ws_change_value_refusal($field, $value, 'fields');
		pg_assert_contains('fields[0]: "text" is not a field type. Use one of: text box, number box', $refused, $how);
		pg_assert_same($refused, ws_ai_field_value_refusal($field, 'fields', $value), $how . ', by the check of one field');
	}

	$sent[0]['type'] = 'text box';
	$sent[1]['type'] = 'text area';
	$sent[2]['type'] = 'check box';
	$refused = ws_change_value_refusal($field, $sent, 'fields');
	pg_assert_contains('fields[2].options', $refused, 'the part it does not take');
	pg_assert_contains('choices', $refused, 'and the one it takes');

	foreach (array('ad, visit, color', 'ad (text, required); visit (text area)', '"ad"') as $words) {
		$refused = ws_change_value_refusal($field, $words, 'fields');
		pg_assert_contains('label, type, required, choices', $refused, $words);
		pg_assert_contains('text box', $refused, $words . ': the types are named');
	}

	unset($sent[2]['options']);
	$sent[2]['choices'] = array('Blue', 'Red, dark');
	pg_assert_same('', ws_change_value_refusal($field, $sent, 'fields'), 'put right, it is taken');
	pg_assert_same(3, count(ws_change_value($field, $sent)), 'whole');
}

// A part no field has is named, not dropped; one said to be off, or a list
// read back from a made form, is no fault.
function test_change_list_refusal_form_field_parts()
{
	$one = array('label' => 'Color', 'type' => 'check box', 'choices' => array('Blue'));

	pg_assert_contains('fields[0].other', (string) ws_assist_fn_fields(array($one + array('other' => 'Something else'))), 'an "Other" option');
	pg_assert_contains("form's own screen", (string) ws_assist_fn_fields(array($one + array('other' => true))), 'where it is set');
	pg_assert_true(is_array(ws_assist_fn_fields(array($one + array('other' => false, 'help' => '', 'placeholder' => null)))), 'nothing asked for');

	$kept = ws_assist_fn_fields(array($one));
	pg_assert_same($kept, ws_assist_fn_fields($kept), 'read again');
}

// The guide names the parts and every type the check takes.
function test_change_list_refusal_form_fields_guided()
{
	$guide = ws_assist_fn_guide();

	foreach (array_merge(ws_assist_fn_types(), array('label', 'type', 'required', 'choices', 'Other')) as $word) {
		pg_assert_contains($word, $guide, $word);
	}

	pg_assert_contains("case 'form_fields':", pg_test_function_source('ws_ai_changes_guide'), 'told with the kind');
}

// Every other list says which entry is wrong and how.
function test_change_list_refusal_other_lists()
{
	$cases = array(
		array(array('lines', array(3, 10), 'Choices', ''), array('Yes', array('No')), 'choices[1]', 'a choice sent as a list'),
		array(array('lines', array(3, 10), 'Choices', ''), array('Yes', str_repeat('n', 11)), 'choices[1]', 'a choice too long'),
		array(array('lines', array(3, 10), 'Choices', ''), "Yes\n" . str_repeat('n', 11), 'choices[1]', 'the same as one text'),
		array(array('lines', array(3, 10), 'Choices', ''), array('a', 'b', 'c', 'd'), '3', 'too many'),
		array(array('images', array(2, 10), 'Pictures', ''), array('a.png', array('b.png')), 'choices[1]', 'a picture sent as a list'),
		array(array('images', array(2, 10), 'Pictures', ''), array('a.png', 'b.png', 'c.png'), '2', 'too many pictures'),
		array(array('task_items', array(2, 10), 'Checklist', ''), array(), 'choices', 'an empty checklist'),
		array(array('task_items', array(2, 10), 'Checklist', ''), array('a', str_repeat('b', 11)), 'choices[1]', 'a long step'),
		array(array('answers', array(2, 10), 'Answers', ''), 'Blue', 'name => value', 'answers as a text'),
		array(array('answers', array(2, 10), 'Answers', ''), array('Blue'), 'name => value', 'answers without names'),
		array(array('answers', array(2, 10), 'Answers', ''), array('Color' => array('Blue')), 'choices.Color', 'an answer as a list'),
		array(array('answers', array(2, 10), 'Answers', ''), array('Color' => str_repeat('b', 11)), 'choices.Color', 'a long answer'),
		array(array('answers', array(1, 10), 'Answers', ''), array('a' => '1', 'b' => '2'), '1', 'too many answers'),
		array(array('objects', array(2, 40), 'Results', ''), array('type' => 'x'), 'choices', 'one object, no list'),
		array(array('objects', array(2, 40), 'Results', ''), array(array('type' => 'x'), 'free shipping'), 'choices[1]', 'a result in words'),
		array(array('objects', array(2, 40), 'Results', ''), array(array('type' => str_repeat('x', 60))), '40', 'too long as a whole'),
		array(array('options', 20, 'Options', ''), array(array('attribute' => 'Color', 'option' => 'Red')), 'choices[0]', 'options by their names'),
		array(array('options', 20, 'Options', ''), array('Color' => 'Red'), 'attribute_id', 'options as an object of names'),
		array(array('options', 20, 'Options', ''), 'Red', 'attribute_id', 'options as a text'),
		array(array('bundle_items', 2, 'Products', ''), array(array('product_id' => 4)), 'choices[0]', 'a product without its quantity'),
		array(array('bundle_items', 2, 'Products', ''), array_fill(0, 3, array('product_id' => 4, 'quantity' => 1)), '2', 'too many products'),
	);

	foreach ($cases as $case) {
		list($field, $value, $says, $what) = $case;
		pg_assert_same(null, ws_change_value($field, $value), $what . ' is refused');
		$refused = ws_change_value_refusal($field, $value, 'choices');
		pg_assert_contains($says, $refused, $what);
		pg_assert_true($refused !== change_list_refusal_general('choices'), $what . ' is not told in general words');
	}

	pg_assert_same(change_list_refusal_general('name'), ws_change_value_refusal(array('text', 100, 'Name', ''), array('a'), 'name'), 'a value that is no list keeps the general words');
}

// A text is divided as the field's own check divides it: the entry that is too
// long is named, where "not of the right kind" was said.
function test_change_list_refusal_names_a_long_entry_of_a_list_that_keeps_each()
{
	$field = array('lines', array(100, 40), 'Products', '', 'each');
	$text = '12 x 1, 79 x 2,80 x 1,81 x 1,82 x 1,83 x 1,84 x 1,85 x 1';

	pg_assert_same(null, ws_change_value($field, $text));
	pg_assert_same(lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array('lines[1]', 40))), ws_change_value_refusal($field, $text, 'lines'));
}
