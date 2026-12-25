<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the autocomplete tokens of form builder fields: by the contact
 * field a field is bound to, or its type (pg_cf_autocomplete()), on a
 * designed form (pg_cf_apply_field_bindings()), a page layout and the
 * default table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_custom_form_autofill_tokens()
{
	pg_assert_same('email', pg_cf_autocomplete('email address', ''), 'an e-mail field needs no binding');
	pg_assert_same('email', pg_cf_autocomplete('text box', 'email_address'));
	pg_assert_same('given-name', pg_cf_autocomplete('text box', 'first_name'));
	pg_assert_same('organization-title', pg_cf_autocomplete('text box', 'title'));
	pg_assert_same('tel', pg_cf_autocomplete('text box', 'business_phone'));
	pg_assert_same('tel', pg_cf_autocomplete('text box', 'mobile_phone'));
	pg_assert_same('address-line1', pg_cf_autocomplete('text box', 'home_address_1'));
	pg_assert_same('address-level1', pg_cf_autocomplete('pick list', 'business_state'));
	pg_assert_same('country-name', pg_cf_autocomplete('pick list', 'home_country'));

	foreach (array(array('text box', ''), array('text box', 'opt_in_sms'), array('text box', 'department'), array('text box', 'business_fax'),
		array('text box', 'city'), array('check box', 'first_name'), array('text area', 'first_name'), array('file upload', 'image')) as $none) {
		pg_assert_same('', pg_cf_autocomplete($none[0], $none[1]), implode(' / ', $none));
	}
}

// One text box bound to a row, with the designer's own attributes.
function _test_cf_autofill_attrs($attrs, $row)
{
	$list = array();
	foreach (array('type' => 'text', 'name' => 'field') + $attrs as $name => $value) {
		$list[] = array('name' => $name, 'value' => $value);
	}
	foreach ($attrs as $name => $value) {
		foreach ($list as $i => $attr) {
			if ($attr['name'] === $name) {
				$list[$i]['value'] = $value;
			}
		}
	}
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => $list), 'children' => array());
	pg_cf_apply_field_bindings($tree, array('field' => $row + array(
		'id' => '7', 'name' => 'field', 'label' => 'Field', 'type' => 'text box', 'required' => '0', 'multiple' => '0',
		'office_use_only' => '0', 'contact_field' => '', 'use_folder_name_for_default_value' => '0', 'default_value' => '',
		'wysiwyg' => '0', 'validation_message' => '')), null, 0, false);

	return _pg_cf_node_attrs($tree);
}

function test_custom_form_autofill_designed_form()
{
	$attrs = _test_cf_autofill_attrs(array('type' => 'email'), array('type' => 'email address'));
	pg_assert_same('email', $attrs['autocomplete'] ?? null, 'an e-mail box');

	$attrs = _test_cf_autofill_attrs(array(), array('contact_field' => 'last_name'));
	pg_assert_same('family-name', $attrs['autocomplete'] ?? null, 'a bound text box');

	$attrs = _test_cf_autofill_attrs(array('autocomplete' => 'off'), array('contact_field' => 'last_name'));
	pg_assert_same('off', $attrs['autocomplete'] ?? null, 'the designer\'s own attribute stays');

	$attrs = _test_cf_autofill_attrs(array(), array());
	pg_assert_true(!isset($attrs['autocomplete']), 'an unbound text box says nothing');
}

function test_custom_form_autofill_classic_forms()
{
	$layout = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_custom_form_screen_content.php');
	pg_assert_contains("pg_cf_autocomplete(\$field['type'], \$field['contact_field'])", $layout, 'a page layout');

	$table = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	pg_assert_same(2, substr_count($table, "'autocomplete' => \$autocomplete,"), 'the default table: text boxes and pick lists');
}
