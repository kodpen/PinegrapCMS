<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the minimum stock screen leaves products in the catalogue's
 * Recycle Bin out: the list does not show them and a quick edit of one is
 * refused as a missing product (includes/erp/stock_levels.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function erp_stock_minimums_bin_body($function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_levels.php');
	$start = strpos($source, 'function ' . $function . '(');
	pg_assert_true($start !== false, $function . ' is there');

	return substr($source, $start, strpos($source, "\n}", $start) - $start);
}

function test_erp_stock_minimum_rows_leave_the_recycle_bin_out()
{
	pg_assert_contains("\$where = array(\"p.inventory = '1'\" . pg_catalog_bin_live_sql('p'));", erp_stock_minimums_bin_body('erp_stock_minimum_rows'), 'the list reads live products only');
}

function test_erp_stock_minimum_quick_save_refuses_a_binned_product()
{
	pg_assert_contains("WHERE p.id = '\" . \$product_id . \"'\" . pg_catalog_bin_live_sql('p'));", erp_stock_minimums_bin_body('erp_stock_minimum_quick_save'), 'a binned product reads as not found');
}
