<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Creating forms and fields" area of the assistant box
 * (includes/workspace/assist_form_new.php): the check of the fields a job
 * proposes for a new form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_form_new.php');

function test_workspace_flow_assist_form_new_fields_kept()
{
	$fields = ws_assist_fn_fields(array(
		array('label' => 'Full name', 'type' => 'text box', 'required' => true),
		array('label' => 'Session', 'type' => 'radio button', 'required' => 'yes', 'choices' => array('Morning', ' Afternoon ', 'Morning')),
		array('label' => 'Note', 'type' => 'text area'),
	));

	pg_assert_true(is_array($fields));
	pg_assert_same(3, count($fields));
	pg_assert_same(array('label' => 'Full name', 'name' => 'Full name', 'type' => 'text box', 'required' => true, 'choices' => array()), $fields[0]);
	pg_assert_same(array('Morning', 'Afternoon'), $fields[1]['choices']);
	pg_assert_same(true, $fields[1]['required']);
	pg_assert_same(false, $fields[2]['required']);
}

function test_workspace_flow_assist_form_new_fields_refused()
{
	pg_assert_same('fields: give at least one field.', ws_assist_fn_fields(array()));
	pg_assert_same('fields: give at least one field.', ws_assist_fn_fields('Name'));
	pg_assert_same('fields[1]: "colour wheel" is not a field type. Use one of: ' . implode(', ', ws_assist_fn_types()) . '.',
		ws_assist_fn_fields(array(array('label' => 'Name', 'type' => 'text box'), array('label' => 'Colour', 'type' => 'colour wheel'))));
	pg_assert_same('fields[0]: give the field a label.', ws_assist_fn_fields(array(array('label' => '  ', 'type' => 'text box'))));
	pg_assert_same('fields[0]: a label is at most 255 characters.', ws_assist_fn_fields(array(array('label' => str_repeat('a', 256), 'type' => 'text box'))));

	$many = array_fill(0, WS_ASSIST_FN_FIELDS_MAX + 1, array('label' => 'x', 'type' => 'text box'));
	pg_assert_same('fields: at most ' . WS_ASSIST_FN_FIELDS_MAX . ' fields in one form.', ws_assist_fn_fields($many));
}

function test_workspace_flow_assist_form_new_fields_names()
{
	// Two labels that make one name are refused, as the form editor keeps
	// a field name unique within its form.
	pg_assert_same('fields[1]: "e-mail" is the label of fields[0] already.',
		ws_assist_fn_fields(array(array('label' => 'E-mail', 'type' => 'email address'), array('label' => 'e-mail', 'type' => 'text box'))));

	// Characters a field name cannot hold are left out of the name only.
	$fields = ws_assist_fn_fields(array(array('label' => 'Size <cm>', 'type' => 'text box')));
	pg_assert_same('Size cm', $fields[0]['name']);
	pg_assert_same('Size <cm>', $fields[0]['label']);
}

function test_workspace_flow_assist_form_new_fields_choices()
{
	pg_assert_same('fields[0]: a "pick list" field needs its choices.',
		ws_assist_fn_fields(array(array('label' => 'Day', 'type' => 'pick list'))));
	pg_assert_same('fields[0]: a "text box" field takes no choices.',
		ws_assist_fn_fields(array(array('label' => 'Day', 'type' => 'text box', 'choices' => array('Mon')))));
	pg_assert_same('fields[0]: at most ' . WS_ASSIST_FN_CHOICES_MAX . ' choices.',
		ws_assist_fn_fields(array(array('label' => 'Day', 'type' => 'check box', 'choices' => range(1, WS_ASSIST_FN_CHOICES_MAX + 1)))));
	pg_assert_same('fields[0]: a choice is at most 255 characters.',
		ws_assist_fn_fields(array(array('label' => 'Day', 'type' => 'check box', 'choices' => array(str_repeat('b', 256))))));
}

function test_workspace_flow_assist_form_new_types()
{
	// The types the form editor offers, without the information block, which
	// asks nothing; the upload's folder is chosen on the field's screen.
	pg_assert_same(array_values(array_diff(pg_cf_field_types(), array('information', 'file upload'))), ws_assist_fn_types());
}
