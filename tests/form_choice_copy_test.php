<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the copy of a form's choices and their show/hide triggers
 * (pg_cf_copy_field_choices()), shared by a page copy, a variant set's form
 * template and both product copies (Duplicate, Duplicate Products): every
 * column is kept and the field and option ids are moved to the copy's.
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

// An option keeps every column, moves to the copy's field, and its pick list
// target becomes the copy's field, or 0 when the target is not copied.
function test_form_choice_copy_option_row()
{
	$field_map = array(10 => 110, 11 => 111);
	$option = array('id' => '50', 'form_field_id' => '10', 'product_id' => '4', 'label' => 'Gift',
		'value' => 'gift', 'default_selected' => '1', 'sort_order' => '2', 'target_form_field_id' => '11',
		'email_address' => 'shop@example.com', 'upload_folder_id' => '7');

	$copy = pg_cf_copied_option_row($option, $field_map, array('product_id' => 9));

	pg_assert_true(!array_key_exists('id', $copy), 'the id is the new row\'s own');
	pg_assert_same(110, $copy['form_field_id']);
	pg_assert_same(9, $copy['product_id']);
	pg_assert_same(111, $copy['target_form_field_id'], 'the target is the copy\'s field');
	pg_assert_same('shop@example.com', $copy['email_address'], 'the administrator address goes with the copy');
	pg_assert_same('7', $copy['upload_folder_id']);
	pg_assert_same('1', $copy['default_selected']);

	$option['target_form_field_id'] = '99';
	$copy = pg_cf_copied_option_row($option, $field_map, array('product_id' => 9));
	pg_assert_same(0, $copy['target_form_field_id'], 'a target not on the copy is dropped');

	unset($option['target_form_field_id']);
	$copy = pg_cf_copied_option_row($option, $field_map, array());
	pg_assert_true(!array_key_exists('target_form_field_id', $copy), 'a table without the column gets none');
}

// A trigger points at the copy's field and option; one whose option is not
// copied is left out.
function test_form_choice_copy_trigger_row()
{
	$field_map = array(10 => 110);
	$option_map = array(50 => 150);
	$trigger = array('id' => '3', 'trigger_form_field_id' => '10', 'trigger_option_id' => '50',
		'form_field_id' => '0', 'value' => 'gift', 'product_id' => '4');

	$copy = pg_cf_copied_trigger_row($trigger, $field_map, $option_map, array('product_id' => 9));

	pg_assert_true(!array_key_exists('id', $copy));
	pg_assert_same(110, $copy['trigger_form_field_id']);
	pg_assert_same(150, $copy['trigger_option_id']);
	pg_assert_same(9, $copy['product_id']);
	pg_assert_same('gift', $copy['value']);

	$trigger['trigger_option_id'] = '51';
	pg_assert_same(array(), pg_cf_copied_trigger_row($trigger, $field_map, $option_map, array()), 'an option not copied');
	$trigger['trigger_option_id'] = '50';
	$trigger['trigger_form_field_id'] = '12';
	pg_assert_same(array(), pg_cf_copied_trigger_row($trigger, $field_map, $option_map, array()), 'a field not copied');
}

// The body of a function in a file, '' when it is not found.
function form_choice_copy_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');
	if ($start === false) {
		return '';
	}
	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, ($end === false ? strlen($source) : $end) - $start);
}

// Every copy of a form writes its choices and triggers through the one copier,
// with no option column list of its own that drops the triggers.
function test_form_choice_copy_used_by_every_copy()
{
	$copies = array(
		array('includes/fn/ecommerce.php', 'duplicate_product'),
		array('duplicate_products.php', 'duplicate_products'),
		array('product_builder.php', 'pg_pb_apply_form_template'),
		array('includes/fn/custom_form.php', 'pg_cf_copy_page_fields'),
	);
	foreach ($copies as $copy) {
		$body = form_choice_copy_test_body($copy[0], $copy[1]);
		pg_assert_true($body !== '', $copy[1] . '() is found');
		pg_assert_contains('pg_cf_copy_field_choices(', $body, $copy[1] . '() copies choices and triggers through the copier');
		pg_assert_true(strpos($body, 'INSERT INTO form_field_options') === false, $copy[1] . '() has no option column list of its own');
		pg_assert_true(stripos($body, "'target_options'") === false, $copy[1] . '() writes no trigger itself');
	}
}
