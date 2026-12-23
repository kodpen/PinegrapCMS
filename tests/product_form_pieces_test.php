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
