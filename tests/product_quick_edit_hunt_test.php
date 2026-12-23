<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Products list's quick edit (product_builder.php,
 * pg_pb_quick_update()): a stock cell is written only over the count the
 * cell opened with, so a sale made after the list was drawn stays sold; a
 * price the column cannot hold is refused before it is turned into an
 * integer, which wrapped a long figure into 0 or a negative price.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function pg_quick_hunt_function_body($name)
{
	$function = new ReflectionFunction($name);

	return implode('', array_slice(
		file($function->getFileName()),
		$function->getStartLine() - 1,
		$function->getEndLine() - $function->getStartLine() + 1));
}

function test_quick_price_reads_an_amount_in_minor_units()
{
	pg_assert_same(1250, pg_pb_quick_price_cents('12,50'), '12,50 is 1250');
	pg_assert_same(123456, pg_pb_quick_price_cents('1.234,56'), 'a Turkish amount with grouping');
	pg_assert_same(100433, pg_pb_quick_price_cents('1004.33'), 'rounded, not cut');
	pg_assert_same(2147483647, pg_pb_quick_price_cents('21474836,47'), 'the column top is taken');
}

function test_quick_price_refuses_an_amount_the_column_cannot_hold()
{
	pg_assert_same(false, pg_pb_quick_price_cents('21474836,48'), 'one cent above the top');
	// Cast to an int, 2^64 / 100 wrapped to a price of 0 and a figure near
	// 2^63 to a negative price.
	pg_assert_same(false, pg_pb_quick_price_cents('184467440737095516,16'), 'a figure that wrapped to 0');
	pg_assert_same(false, pg_pb_quick_price_cents('93000000000000000'), 'a figure that wrapped to a negative price');
}

function test_quick_update_reads_the_price_through_the_bound_check()
{
	$body = pg_quick_hunt_function_body('pg_pb_quick_update');

	pg_assert_true(strpos($body, 'pg_pb_quick_price_cents(') !== false, 'the price cell is read by pg_pb_quick_price_cents()');
}

function test_quick_stock_cell_is_written_only_over_the_count_it_opened_with()
{
	$body = pg_quick_hunt_function_body('pg_pb_quick_update');

	pg_assert_true(strpos($body, 'pg_pb_stock_save_action(') !== false, 'the stock cell decides as Edit Product does');
	pg_assert_true(strpos($body, 'pg_pb_quick_stock_changed_answer(') !== false, 'a count moved meanwhile is refused');
	pg_assert_true(strpos($body, "array('inventory_quantity' => ") !== false, 'the write is guarded by the stored count');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_products.php');

	pg_assert_true(strpos($source, "\$edit['was']") !== false, 'the endpoint hands the opened value on');
}

function test_quick_stock_guard_is_part_of_the_row_update()
{
	$body = pg_quick_hunt_function_body('pg_pb_update_row');

	pg_assert_true(strpos($body, '$guard') !== false, 'pg_pb_update_row() takes a guard');
	pg_assert_true(strpos($body, ' AND `') !== false, 'the guard narrows the WHERE');
}

function test_quick_stock_refusal_names_the_stored_count()
{
	$text = pg_pb_quick_stock_changed_text(7);

	pg_assert_true(strpos($text, '7') !== false, 'the refusal names the count stored now');
}

// The columns of the Products list a connector sends (mp_product_row()).
function test_quick_update_queues_every_field_the_marketplaces_are_sent()
{
	$body = pg_quick_hunt_function_body('pg_pb_quick_update');

	pg_assert_same(1, preg_match('/in_array\(\$field, array\(([^)]*)\), true\) && function_exists\(\'pg_marketplace_product_changed\'\)/', $body, $match), 'the queue is asked by field');
	preg_match_all("/'([a-z_]+)'/", $match[1], $fields);

	foreach (array('enabled', 'price', 'inventory_quantity', 'name', 'weight', 'taxable') as $field) {
		pg_assert_true(in_array($field, $fields[1], true), $field . ' queues the product');
	}
}
