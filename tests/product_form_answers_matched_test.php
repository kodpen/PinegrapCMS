<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an old order keeps its product form answers after the form
 * changed (pg_product_form_answers_matched(), includes/fn/content.php): a
 * variant set writes its form anew on every change of it, which gives every
 * field another id, and a field can be deleted after the sale.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function product_form_answers_matched_field($id, $name, $type = 'text box')
{
	return array('id' => $id, 'name' => $name, 'label' => ucfirst($name) . ' on the shirt', 'type' => $type, 'information' => '', 'wysiwyg' => 0);
}

function product_form_answers_matched_answer($field_id, $name, $data, $type = 'standard')
{
	return array('form_field_id' => $field_id, 'name' => $name, 'data' => $data, 'type' => $type, 'quantity_number' => 1);
}

// The field was written anew: the answer stands under the same field.
function test_product_form_answers_follow_a_field_written_anew()
{
	$out = pg_product_form_answers_matched(
		array(product_form_answers_matched_field(41, 'engraving'), product_form_answers_matched_field(42, 'colour')),
		array(product_form_answers_matched_answer(11, 'Engraving', 'ADA'), product_form_answers_matched_answer(12, 'colour', 'Gold'), product_form_answers_matched_answer(12, 'colour', 'Silver')));

	pg_assert_same(array(41, 42), array_column($out['fields'], 'id'), 'no row added');
	pg_assert_same(array('ADA'), array_column($out['answers'][41], 'data'));
	pg_assert_same(array('Gold', 'Silver'), array_column($out['answers'][42], 'data'), 'every value of a check box group');
}

// The field was deleted: its answer is printed after the form's fields.
function test_product_form_answers_keep_a_deleted_field()
{
	$out = pg_product_form_answers_matched(
		array(product_form_answers_matched_field(41, 'colour')),
		array(product_form_answers_matched_answer(11, 'engraving', 'ADA'), product_form_answers_matched_answer(41, 'colour', 'Gold')));

	pg_assert_same(array('Colour on the shirt', 'engraving'), array_column($out['fields'], 'label'));
	pg_assert_true($out['fields'][1]['gone']);
	pg_assert_same(array('ADA'), array_column($out['answers'][11], 'data'));
	pg_assert_same(array('Gold'), array_column($out['answers'][41], 'data'));
}

// An answer given to the present field is never replaced by an older one.
function test_product_form_answers_present_field_keeps_its_own()
{
	$out = pg_product_form_answers_matched(
		array(product_form_answers_matched_field(41, 'engraving'), product_form_answers_matched_field(42, 'note', 'information')),
		array(product_form_answers_matched_answer(11, 'engraving', 'OLD'), product_form_answers_matched_answer(41, 'engraving', 'NEW'), product_form_answers_matched_answer(12, 'note', 'x', 'html')));

	pg_assert_same(array('NEW'), array_column($out['answers'][41], 'data'));
	pg_assert_same(array('OLD'), array_column($out['answers'][11], 'data'));
	pg_assert_same(1, $out['fields'][3]['wysiwyg'], 'rich text stays filtered markup');
	pg_assert_same(array(), pg_product_form_answers_matched(array(), array())['fields']);
}

// The designed order page draws its form list from the same match.
function test_product_form_answers_designed_order_page()
{
	$rows = pg_sw_list_order_item_form_rows(
		array('id' => 5, 'qty' => 1, 'form_name' => '', 'form_quantity_type' => 'One Form per Product'),
		array(product_form_answers_matched_field(41, 'engraving')),
		array(product_form_answers_matched_answer(11, 'engraving', 'ADA')));

	pg_assert_same('ADA', $rows['order.item_form_fields']['5001'][0]['__field_value_html']);
}

// The classic order pages, the receipt and the packing slip read through it.
function test_product_form_answers_classic_readers()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');

	foreach (array('pg_product_form_content_rows', 'get_form_review_info') as $name) {
		$start = strpos($source, 'function ' . $name . '(');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
		pg_assert_contains('pg_product_form_answers_matched(', $body, $name);
	}

	pg_assert_contains('return pg_product_form_content_rows(', pg_test_function_source('get_submitted_product_form_content_with_form_fields'));
}
