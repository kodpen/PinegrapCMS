<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the minimum stock list's stock cell (erp_stock_minimum_cells(),
 * includes/erp/stock_levels.php): a product off sale is not marked Low, as
 * the Low filter and its counter leave it out.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_levels.php');

function test_erp_stock_minimum_cell_marks_a_product_on_sale_low()
{
	$cells = erp_stock_minimum_cells(array('inventory_quantity' => 2, 'min_quantity' => 5, 'enabled' => '1'));

	pg_assert_contains('theme-danger', $cells['stock']['html'], 'the Low badge is drawn');
	pg_assert_contains('fg-danger', $cells['stock']['class'], 'the stock is red');
}

function test_erp_stock_minimum_cell_leaves_a_product_off_sale_unmarked()
{
	$cells = erp_stock_minimum_cells(array('inventory_quantity' => 2, 'min_quantity' => 5, 'enabled' => '0'));

	pg_assert_false(strpos($cells['stock']['html'], 'theme-danger') !== false, 'no Low badge off sale');
	pg_assert_false(strpos($cells['stock']['class'], 'fg-danger') !== false, 'the stock is not red off sale');
}

function test_erp_stock_minimum_cell_at_the_minimum_is_low()
{
	$cells = erp_stock_minimum_cells(array('inventory_quantity' => 5, 'min_quantity' => 5, 'enabled' => '1'));
	pg_assert_contains('theme-danger', $cells['stock']['html'], 'at the minimum is low');

	$cells = erp_stock_minimum_cells(array('inventory_quantity' => 6, 'min_quantity' => 5, 'enabled' => '1'));
	pg_assert_false(strpos($cells['stock']['html'], 'theme-danger') !== false, 'above the minimum is fine');
}

function test_erp_stock_minimum_quick_save_reads_the_sale_state()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/stock_levels.php');
	$start = strpos($source, 'function erp_stock_minimum_quick_save(');
	$body = substr($source, $start, strpos($source, "\n}", $start) - $start);

	pg_assert_contains('p.inventory_quantity, p.enabled,', $body, 'the redrawn cell knows whether the product is on sale');
}
