<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product whose stock count a supplier feed writes
 * (includes/erp/stock.php): the units are the supplier's, so they are worth
 * nothing in the shop's stock and weigh nothing in its average cost.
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

function test_erp_stock_supplier_units_are_worth_nothing_to_the_shop()
{
	$row = array('inventory' => '1', 'inventory_quantity' => '40', 'closed_quantity' => 2, 'avg_cost' => '33000');

	pg_assert_same(42 * 33000, erp_stock_worth($row)['total'], 'the shop\'s own units');
	pg_assert_same(array('units' => 0, 'closed_units' => 0, 'sale' => 0, 'closed' => 0, 'total' => 0), erp_stock_worth($row + array('supplier_held' => true)), 'the supplier\'s');
	pg_assert_same(42 * 33000, erp_stock_worth($row + array('supplier_held' => false))['total']);
}

// Purchases in and out, as the moves of one product read back.
function test_erp_stock_supplier_units_average_over_what_was_bought()
{
	pg_assert_same(1.0, erp_stock_bought_units(array(array('direction' => 'in', 'quantity' => '1.0000'))));
	pg_assert_same(2.0, erp_stock_bought_units(array(array('direction' => 'in', 'quantity' => '3.0000'), array('direction' => 'out', 'quantity' => '1.0000'))), 'one went back');
	pg_assert_same(0.0, erp_stock_bought_units(array(array('direction' => 'out', 'quantity' => '1.0000'))), 'never below nothing');
	pg_assert_same(0.0, erp_stock_bought_units(array()));
}

function test_erp_stock_supplier_units_are_known_by_the_followed_item()
{
	$sql = erp_stock_supplier_held_sql(array(7, '9', 0));

	pg_assert_contains('product_id IN (7,9)', $sql);
	pg_assert_contains('active = 1', $sql, 'the one feed the product follows writes its count');
	pg_assert_contains('dismissed = 0', $sql);
	pg_assert_same('', erp_stock_supplier_held_sql(array()));

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
	pg_assert_contains("\$rows[\$index]['supplier_held'] = isset(\$held[(int) \$row['product_id']]);", $source, 'the stock screen and the accountant\'s file read it');
}
