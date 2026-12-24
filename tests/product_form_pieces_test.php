<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pieces of an order line that carry their own product form answers
 * (includes/fn/product_form_pieces.php): how many of them a print or a page
 * shows once the product's form has changed, and their rows in the orders CSV.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

function pfp_test_row($piece, $field_id, $name, $data, $file_name = null)
{
	return array('quantity_number' => $piece, 'form_field_id' => $field_id, 'name' => $name, 'data' => $data, 'file_name' => $file_name);
}

function test_product_form_pieces_count()
{
	pg_assert_same(3, pg_product_form_pieces('One Form per Quantity', 3, 3));
	pg_assert_same(3, pg_product_form_pieces('One Form per Quantity', 3, 0), 'a piece without an answer is still a piece');
	pg_assert_same(1, pg_product_form_pieces('One Form per Product', 3, 1));
	pg_assert_same(100, pg_product_form_pieces('One Form per Quantity', 250, 100));
}

function test_product_form_pieces_form_changed_since_the_order()
{
	pg_assert_same(3, pg_product_form_pieces('One Form per Product', 3, 3), 'the texts of the second and third piece are lost');
	pg_assert_same(3, pg_product_form_pieces('', 3, 3), 'a deleted product has no setting');
	pg_assert_same(2, pg_product_form_pieces('One Form per Product', 2, 3), 'a text above the quantity belongs to no piece');
}

function test_product_form_pieces_of_an_order_line()
{
	$count = 'pg_product_form_line_pieces';

	pg_assert_same(2, $count(1, 'One Form per Quantity', 2, 2));
	pg_assert_same(2, $count(1, 'One Form per Product', 2, 2), 'one form a product since: the second text is lost');
	pg_assert_same(2, $count('0', 'One Form per Product', 2, 2), 'the form was switched off: no text is shown');
	pg_assert_same(2, $count(null, null, 2, '2'), 'the product was deleted: no text is shown');
	pg_assert_same(2, $count(1, 'One Form per Quantity', 2, null), 'a form nobody answered is still drawn');
	pg_assert_same(0, $count('0', 'One Form per Quantity', 2, null), 'a product without a form draws none');
	pg_assert_same(0, $count(null, null, 2, null));
}

function test_product_form_pieces_order_page_receipt_and_mail_count_by_the_order()
{
	foreach (array('get_view_order_screen_content.php' => 2, 'get_order_receipt.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $layouts) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($layouts, substr_count($source, 'pg_product_form_line_pieces('), $file);
		pg_assert_false(strpos($source, "== 'One Form per"), $file . ' counts the texts by the product as it is today');
	}
}

function test_product_form_pieces_deleted_product_keeps_its_answers()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	$start = strpos($source, 'function get_submitted_product_form_content_with_form_fields(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_false(strpos($body, "return '';"), 'the answers of a deleted product are not drawn');
	pg_assert_contains('(int) $product_id > 0', $body, 'an empty product id matches the fields of no product');
}

function test_product_form_pieces_csv_keeps_each_answer_in_its_column()
{
	// The second cup alone has a picture, stored before its texts.
	$csv = pg_product_form_pieces_csv(array(
		pfp_test_row(1, 1, 'engraving', 'Ada'),
		pfp_test_row(1, 3, 'note', 'gift'),
		pfp_test_row(2, 2, 'picture', 'old name', 'cup.jpg'),
		pfp_test_row(2, 1, 'engraving', 'Bora "B"'),
		pfp_test_row(2, 3, 'note', 'blue ink'),
	), '"","",');

	pg_assert_same('"","","engraving","note","picture"' . "\n"
		. '"","","Ada","gift",""' . "\n"
		. '"","","Bora ""B""","blue ink","cup.jpg"' . "\n", $csv);
}

function test_product_form_pieces_csv_joins_values_and_keeps_an_empty_piece()
{
	$csv = pg_product_form_pieces_csv(array(
		pfp_test_row(2, 7, 'extras', 'Gift box'),
		pfp_test_row(2, 7, 'extras', 'Ribbon'),
		pfp_test_row(3, 7, 'extras', '=1+1'),
	), '"",');

	pg_assert_same('"","extras"' . "\n" . '"",""' . "\n" . '"","Gift box, Ribbon"' . "\n" . '"","' . csv_cell('=1+1') . '"' . "\n", $csv, 'the third row is no longer the third piece');
	pg_assert_same('', pg_product_form_pieces_csv(array(), '"",'), 'a line without answers prints nothing');
}

function test_product_form_pieces_order_page_shows_answers_of_a_form_switched_off()
{
	$items = array(array('id' => 9, 'product_id' => 4, 'qty' => 2, 'has_form' => false, 'form_name' => '', 'form_quantity_type' => 'One Form per Product', 'is_gift_card' => false));
	$data = array(9 => array(
		array('form_field_id' => 1, 'name' => 'engraving', 'type' => 'standard', 'data' => 'Ada', 'quantity_number' => 1),
		array('form_field_id' => 1, 'name' => 'engraving', 'type' => 'standard', 'data' => 'Bora', 'quantity_number' => 2),
	));
	$rows = pg_sw_list_order_item_parts_rows($items, array(), $data, array(), 'strval', 'strval');

	pg_assert_true(!empty($items[0]['has_form_data']), 'the customer no longer sees the text of the order');
	pg_assert_same(array('Ada', 'Bora'), array(
		$rows['order.item_form_fields']['9001'][0]['__field_value_html'] ?? '',
		$rows['order.item_form_fields']['9002'][0]['__field_value_html'] ?? ''));
}

function test_product_form_pieces_chosen_options()
{
	$extras = array('Ribbon', 'Gold', 'Gold, 24 carat', 'Gift box');

	pg_assert_same(array('Gold, 24 carat' => true, 'Ribbon' => true), pg_product_form_chosen(array('Gold, 24 carat, Ribbon'), $extras, true), 'an option with a comma is lost');
	pg_assert_same(array('Gift box' => true, 'Ribbon' => true), pg_product_form_chosen(array('Gift box', 'Ribbon'), $extras, true), 'one row a value: only the last was read');
	pg_assert_same(array('x' => true, 'z' => true), pg_product_form_chosen(array('x|z'), array('x', 'y', 'z'), true));
	pg_assert_same(array('Ribbon' => true), pg_product_form_chosen(array('Ribbon, Ribbons'), $extras, true), 'a part of a word was read as an option');
	pg_assert_same(array('m' => true), pg_product_form_chosen(array('m'), array('m', 'l'), false));
	pg_assert_same(array(), pg_product_form_chosen(array('m, l'), array('m', 'l'), false), 'one choice took two');
	pg_assert_same(array(), pg_product_form_chosen(array(), $extras, true));
}

function test_product_form_pieces_missing_required()
{
	$fields = array(
		array('id' => 1, 'type' => 'text box', 'required' => 1),
		array('id' => 2, 'type' => 'file upload', 'required' => 1),
		array('id' => 3, 'type' => 'text area', 'required' => 0),
		array('id' => 4, 'type' => 'information', 'required' => 1),
	);
	$answers = array(
		array('quantity_number' => 1, 'form_field_id' => 1, 'data' => 'Ada', 'file_id' => 0),
		array('quantity_number' => 1, 'form_field_id' => 2, 'data' => 'cup.jpg', 'file_id' => 9),
		array('quantity_number' => 2, 'form_field_id' => 1, 'data' => '  ', 'file_id' => 0),
		array('quantity_number' => 2, 'form_field_id' => 2, 'data' => 'old.jpg', 'file_id' => 0),
	);

	pg_assert_same(array(), pg_product_form_missing($fields, 1, $answers));
	pg_assert_same(array(array('piece' => 2, 'field_id' => 1), array('piece' => 2, 'field_id' => 2)), pg_product_form_missing($fields, 2, $answers));
	pg_assert_same(array(), pg_product_form_missing($fields, 1, array(array('quantity_number' => 1, 'form_field_id' => 1, 'data' => '0', 'file_id' => 0), $answers[1])), '0 is an answer');
}

function test_product_form_pieces_cart_redraws_every_choice()
{
	$field = array('id' => 7, 'label' => 'Extras', 'type' => 'check box', 'required' => 0, 'default_value' => '', 'rows_' => 0,
		'cols_' => 0, 'maxlength' => 0, 'multiple' => 0, 'information' => '');
	$fields = array($field, array_merge($field, array('id' => 8, 'type' => 'pick list', 'multiple' => 1)));
	$options = array(7 => array(array('name' => 'Gold', 'value' => 'Gold, 24 carat'), array('name' => 'Ribbon', 'value' => 'Ribbon')),
		8 => array(array('name' => 'Front', 'value' => 'Front'), array('name' => 'Back', 'value' => 'Back')));
	$stored = array(
		'one row' => array(array(7, 'Gold, 24 carat, Ribbon'), array(8, 'Front, Back')),
		'one row a value' => array(array(7, 'Gold, 24 carat'), array(7, 'Ribbon'), array(8, 'Front'), array(8, 'Back')),
	);

	foreach ($stored as $case => $rows) {
		$data = array();

		foreach ($rows as $row) {
			$data[] = array('form_field_id' => $row[0], 'data' => $row[1], 'quantity_number' => 1);
		}

		$blocks = _pg_cart_item_form_blocks(5, $fields, $data, $options, 1, 'One Form per Product', '');

		foreach ($blocks[0]['fields'] as $drawn) {
			pg_assert_same(array(true, true), array_column($drawn['options'], 'selected'), $case . ', ' . $drawn['type'] . ': a choice is lost at the next save');
		}
	}
}

// The product form save of cart_action.php.
function pfp_test_cart_save()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');
	$start = strpos($src, 'Per-item product-form data save');

	return substr($src, $start, strpos($src, 'Per-item gift-card data save') - $start);
}

function test_product_form_pieces_cart_stores_dates_as_the_order_reads_them()
{
	$save = pfp_test_cart_save();

	pg_assert_contains('prepare_form_data_for_input(', $save);
	pg_assert_false(strpos($save, 'strtotime('), 'the order screen prints a date as a number');
}

function test_product_form_pieces_cart_takes_no_answer_for_a_piece_not_in_the_line()
{
	$save = pfp_test_cart_save();
	$unit = strpos($save, 'pg_pfu_unit_in_line(');

	pg_assert_true(($unit !== false) && ($unit < strpos($save, "=== 'file upload'")), 'only an upload is refused for a piece the line no longer holds');
}

function test_product_form_pieces_cart_checks_required_fields_at_checkout()
{
	pg_assert_contains('pg_product_form_cart_missing($oid)', pfp_test_cart_save(), 'a cup is sold without its required text');
}
