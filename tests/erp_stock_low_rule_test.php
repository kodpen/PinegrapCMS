<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that "low" stock is one rule (erp_stock_level_low(), its SQL twin
 * erp_stock_low_sql()) read by the Minimum stock screen and the ERP API:
 * a product on sale with a minimum set and its count at or under it; one in
 * the catalogue's Recycle Bin is not listed by GET /erp/stock/levels.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_levels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

function erp_stock_low_rule_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $file);
	$start = strpos($source, 'function ' . $function . '(');
	pg_assert_true($start !== false, $function . ' is there');

	return substr($source, $start, strpos($source, "\n}", $start) - $start);
}

function test_erp_stock_level_low_rule()
{
	pg_assert_true(erp_stock_level_low(array('inventory_quantity' => 2, 'min_quantity' => 5, 'enabled' => '1')), 'on sale under the minimum');
	pg_assert_true(erp_stock_level_low(array('inventory_quantity' => 5, 'min_quantity' => 5, 'enabled' => '1')), 'at the minimum');
	pg_assert_false(erp_stock_level_low(array('inventory_quantity' => 6, 'min_quantity' => 5, 'enabled' => '1')), 'over the minimum');
	pg_assert_false(erp_stock_level_low(array('inventory_quantity' => 0, 'min_quantity' => 0, 'enabled' => '1')), 'no minimum');
	pg_assert_false(erp_stock_level_low(array('inventory_quantity' => 2, 'min_quantity' => 5, 'enabled' => '0')), 'off sale');
	pg_assert_true(erp_stock_level_low(array('inventory_quantity' => 2, 'min_quantity' => 5)), 'a row without enabled counts as on sale');
}

function test_erp_stock_low_sql_is_the_rule()
{
	pg_assert_same("m.min_quantity > 0 AND p.enabled = '1' AND p.inventory_quantity <= m.min_quantity", erp_stock_low_sql(), 'the SQL twin');
}

function test_erp_api_stock_level_low_follows_the_screen()
{
	$off = erp_api_stock_level_present(array('id' => 7, 'product_sku' => 'A', 'product_name' => 'A', 'inventory_quantity' => 2, 'min_quantity' => 5, 'enabled' => '0'));
	pg_assert_false($off['low'], 'off sale is not low');
	pg_assert_false($off['enabled'], 'enabled false');
	pg_assert_same(5, $off['minimum'], 'the minimum is kept');

	$on = erp_api_stock_level_present(array('id' => 8, 'product_sku' => 'B', 'product_name' => 'B', 'inventory_quantity' => 2, 'min_quantity' => 5, 'enabled' => '1'));
	pg_assert_true($on['low'], 'on sale under the minimum is low');
}

function test_erp_stock_low_readers_share_the_rule()
{
	pg_assert_contains('erp_stock_level_low($row)', erp_stock_low_rule_body('stock_levels.php', 'erp_stock_minimum_cells'), 'the screen cell');
	pg_assert_contains('erp_stock_level_low($row)', erp_stock_low_rule_body('api_resources.php', 'erp_api_stock_level_present'), 'the API row');

	foreach (array('erp_stock_minimum_rows', 'erp_stock_low_products', 'erp_stock_low_count') as $function) {
		pg_assert_contains('erp_stock_low_sql()', erp_stock_low_rule_body('stock_levels.php', $function), $function);
	}

	pg_assert_contains('erp_stock_low_sql()', erp_stock_low_rule_body('api_resources.php', 'erp_api_stock_levels'), 'the API filter');
}

function test_erp_api_stock_levels_leave_the_recycle_bin_out()
{
	pg_assert_contains("\$where = array(\"p.inventory = '1'\" . pg_catalog_bin_live_sql('p'));", erp_stock_low_rule_body('api_resources.php', 'erp_api_stock_levels'), 'the list reads live products only');

	$save = erp_stock_low_rule_body('api_stock.php', 'erp_api_stock_minimums_save');
	pg_assert_contains("WHERE id IN (\" . implode(',', array_keys(\$values)) . \")\" . pg_catalog_bin_live_sql('products'))", $save, 'a binned product reads as not found');
	pg_assert_contains("WHERE p.id IN (\" . implode(',', array_keys(\$values)) . \")\" . pg_catalog_bin_live_sql('p') . \"", $save, 'levels read live products only');
}
