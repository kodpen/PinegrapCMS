<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a return or a cancel says when the stock no longer held all
 * the pieces it takes out (includes/erp/stock.php): the pieces missing and
 * the pieces taken, per product, and where the stock is corrected.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');

function test_erp_stock_shortage_is_what_the_stock_did_not_give()
{
	$moves = array(
		array('id' => 1, 'product_id' => 5, 'product_name' => 'Mug', 'product_sku' => 'M1'),
		array('id' => 2, 'product_id' => 6, 'product_name' => '', 'product_sku' => 'P1'),
	);

	$short = erp_stock_shortage_rows($moves, array(
		1 => array('asked' => -10, 'changed' => -7),
		2 => array('asked' => -4, 'changed' => -4),
	));

	pg_assert_same(array(5 => array('name' => 'Mug', 'asked' => 10, 'taken' => 7)), $short, 'only the product that fell short');
}

function test_erp_stock_shortage_adds_up_the_lines_of_a_product()
{
	$moves = array(
		array('id' => 1, 'product_id' => 5, 'product_name' => '', 'product_sku' => 'M1'),
		array('id' => 2, 'product_id' => 5, 'product_name' => '', 'product_sku' => 'M1'),
	);

	pg_assert_same(array(5 => array('name' => 'M1', 'asked' => 10, 'taken' => 7)), erp_stock_shortage_rows($moves, array(
		1 => array('asked' => -6, 'changed' => -6),
		2 => array('asked' => -4, 'changed' => -1),
	)), 'two lines are one product, named by its code when it has no name');
}

function test_erp_stock_shortage_is_about_goods_going_out()
{
	$moves = array(
		array('id' => 1, 'product_id' => 5, 'product_name' => 'Mug', 'product_sku' => 'M1'),
		array('id' => 2, 'product_id' => 6, 'product_name' => 'Cup', 'product_sku' => 'C1'),
	);

	pg_assert_same(array(), erp_stock_shortage_rows($moves, array(1 => array('asked' => 3, 'changed' => 3))),
		'goods coming in are never short, and a move not applied by this request says nothing');
}

function test_erp_stock_changed_keeps_what_a_move_did()
{
	pg_assert_same(array(), erp_stock_changed(array(901)), 'nothing is known of a move not applied here');
	erp_stock_changed_note(901, -10, -7);
	pg_assert_same(array(901 => array('asked' => -10, 'changed' => -7)), erp_stock_changed(array(901, 902)), 'asked and changed');
}

function test_erp_stock_shortage_texts_name_the_product_and_the_place()
{
	$short = array(5 => array('name' => 'Mug <b>', 'asked' => 10, 'taken' => 7));

	$plain = erp_stock_shortage_texts($short, '', 'erp_stock_counts.php');
	pg_assert_same(2, count($plain), 'a line for the product, then what to do');
	pg_assert_contains('Mug &lt;b&gt;: 3 of 10 pieces were already sold, 7 were taken from the stock.', $plain[0]);
	pg_assert_contains('href="erp_stock_counts.php"', $plain[1], 'the way to correct it');

	$place = erp_stock_shortage_texts($short, 'Depo & 1', 'erp_stock_counts.php');
	pg_assert_contains('3 of 10 pieces were no longer at Depo &amp; 1, 7 were taken from the stock there.', $place[0],
		'the missing pieces may stand at another location');

	pg_assert_same(array(), erp_stock_shortage_texts(array(), '', 'x'), 'nothing short, nothing said');
}

function test_erp_stock_shortage_is_noted_by_the_apply_and_said_by_the_screens()
{
	$stock = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
	$apply = substr($stock, (int) strpos($stock, 'function erp_stock_apply_pending('));
	$apply = substr($apply, 0, (int) strpos($apply, "\n}\n"));

	pg_assert_contains('erp_stock_changed_note((int) $move[\'id\'], $delta,', $apply, 'the apply notes each move');

	$return = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_return.php');
	pg_assert_contains('erp_stock_shortage_warnings((int) $result[\'invoice_id\'])', $return, 'the return screen says it');

	$invoice = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	$cancel = substr($invoice, (int) strpos($invoice, '$result = erp_invoice_cancel('), 900);
	pg_assert_contains('erp_stock_shortage_warnings($invoice_id)', $cancel, 'the cancel says it');
}
