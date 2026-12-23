<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product form reads and writes the classic cart does once for
 * all its lines (includes/fn/cart_form_reads.php), and that neither cart file
 * asks for them line by line again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_form_reads.php');

function test_cart_form_reads_id_list_holds_whole_numbers_once()
{
	pg_assert_same('3,1', pg_cart_form_id_list(array('3', 1, 3, '1')));
	pg_assert_same('7', pg_cart_form_id_list(array('7 OR 1=1', 0, -2, '', null)));
	pg_assert_same('', pg_cart_form_id_list(array()));
}

function test_cart_form_reads_only_lines_with_a_form()
{
	$items = array(
		array('id' => '11', 'product_id' => '5', 'form' => '1'),
		array('id' => '12', 'product_id' => '6', 'form' => '0'),
		array('id' => '13', 'product_id' => '5', 'form' => '1'),
	);

	pg_assert_same(array('11', '13'), pg_cart_form_item_ids($items, 'id'));
	pg_assert_same('5', pg_cart_form_id_list(pg_cart_form_item_ids($items, 'product_id')));
}

// One value stays a text, several become a list in the order they were saved;
// lines and units are never mixed.
function test_cart_form_reads_answers_by_line_and_unit()
{
	$row = function ($line, $unit, $field, $data, $type = 'text box') {
		return array('order_item_id' => $line, 'quantity_number' => $unit, 'form_field_id' => $field, 'data' => $data, 'type' => $type);
	};

	$answers = pg_cart_form_answer_groups(array(
		$row('1', '1', '50', 'Ada'),
		$row('1', '1', '51', 'red', 'check box'),
		$row('2', '1', '50', 'Can'),
		$row('1', '2', '50', ''),
		$row('1', '1', '51', 'blue', 'check box'),
	));

	pg_assert_same('Ada', $answers[1][1][0]['data']);
	pg_assert_same(array('red', 'blue'), $answers[1][1][1]['data']);
	pg_assert_same('check box', $answers[1][1][1]['type']);
	pg_assert_same('', $answers[1][2][0]['data']);
	pg_assert_same('Can', $answers[2][1][0]['data']);
	pg_assert_same(1, count($answers[2][1]));
	pg_assert_same(array(), pg_cart_form_answer_groups(array()));
}

function test_cart_form_reads_answer_chunks_keep_every_row_in_order()
{
	$rows = array();

	for ($i = 0; $i < 7; $i++) {
		$rows[] = array('data' => str_repeat('x', $i));
	}

	$chunks = pg_cart_form_answer_chunks($rows, 3, 1000);
	pg_assert_same(array(3, 3, 1), array_map('count', $chunks));
	pg_assert_same($rows, call_user_func_array('array_merge', $chunks));

	// A row larger than the limit goes alone, none is dropped.
	$chunks = pg_cart_form_answer_chunks(array(array('data' => 'ab'), array('data' => 'abcdef'), array('data' => 'c')), 10, 4);
	pg_assert_same(array(1, 1, 1), array_map('count', $chunks));
	pg_assert_same(array(), pg_cart_form_answer_chunks(array()));
}

function test_cart_form_reads_nothing_is_asked_without_a_form()
{
	pg_assert_same(array(), pg_cart_form_fields(array()));
	pg_assert_same(array(), pg_cart_form_options(array(5 => array(array('id' => '50', 'type' => 'text box')))));
	pg_assert_same(array(), pg_cart_form_answers(array()));
	pg_assert_same(array(), pg_cart_form_gift_cards(array(array('id' => '1', 'gift_card' => '0'))));
	pg_assert_same(true, pg_cart_form_answers_store('1', '2', array()));
}

function test_cart_form_reads_cart_files_do_not_ask_per_line()
{
	$view = file_get_contents(PG_FUNCTIONS_DIR . '/get_shopping_cart.php');
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/shopping_cart.php');

	foreach (array('FROM form_field_options', 'FROM form_data', 'FROM order_item_gift_cards') as $read) {
		pg_assert_false(strpos($view, $read), 'get_shopping_cart.php: ' . $read);
	}

	pg_assert_false(strpos($save, 'FROM form_fields'));
	pg_assert_false(strpos($save, 'INSERT INTO form_data'));
}
