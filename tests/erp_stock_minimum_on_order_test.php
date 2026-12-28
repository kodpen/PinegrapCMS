<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a purchase order opened from the Minimum stock screen: what is
 * still to come on other purchase orders is not asked for a second time
 * (includes/erp/stock_levels.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_levels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/purchase_orders.php');

function test_erp_stock_minimum_on_order_comes_off_the_quantity()
{
	$rows = array(
		array('id' => 5, 'min_quantity' => 15, 'inventory' => 1, 'inventory_quantity' => 2),
		array('id' => 6, 'min_quantity' => 10, 'inventory' => 1, 'inventory_quantity' => 0),
		array('id' => 7, 'min_quantity' => 8, 'inventory' => 1, 'inventory_quantity' => 3),
	);

	pg_assert_same(array(5 => 8, 6 => 1), erp_stock_minimum_order_quantities($rows, array(5 => 6.0, 6 => 10.0, 9 => 4.0)),
		'13 short with 6 to come asks for 7 and one above the minimum; all of it to come asks for that one');
}

function test_erp_stock_minimum_on_order_leaves_the_others()
{
	$rows = array(array('id' => 7, 'min_quantity' => 8, 'inventory' => 1, 'inventory_quantity' => 3));

	pg_assert_same(array(), erp_stock_minimum_order_quantities($rows, array()), 'nothing to come, nothing to say');
	pg_assert_same(array(7 => 6), erp_stock_minimum_order_quantities($rows, array(7 => 0.5)), 'half a unit to come: whole units are asked');
	pg_assert_same(array(3 => 1), erp_stock_minimum_order_quantities(
		array(array('id' => 3, 'min_quantity' => 1, 'inventory' => 0, 'inventory_quantity' => 99)), array(3 => 2)), 'the count of an untracked product is not read');
}

function test_erp_stock_minimum_on_order_is_read_by_the_new_order()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_purchase_order.php');

	pg_assert_contains('erp_stock_minimum_on_order(', $source, 'the screen asks what is still to come');
	pg_assert_contains('erp_purchase_order_rows_for_products($product_ids, $on_order, $in_base)', $source, 'and hands it to the lines');
}
