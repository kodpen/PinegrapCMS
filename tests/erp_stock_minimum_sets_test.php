<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a set (a bundle product) is not bought to a minimum of its own
 * (pg_product_stock_need(), erp_stock_minimum_order_parts()): what was typed
 * on it is the need of its parts, and a part also sold alone counts once.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/alerts.php');

// A cup sold alone (minimum 4) of which a set at its minimum of 6 holds two.
function erp_stock_minimum_sets_test_row($more = array())
{
	return $more + array('id' => 1, 'inventory' => '1', 'inventory_quantity' => 9, 'enabled' => '1', 'bundle' => '0', 'min_quantity' => 4, 'set_minimum' => 12);
}

function test_erp_stock_minimum_sets_a_set_is_never_low()
{
	$set = erp_stock_minimum_sets_test_row(array('bundle' => '1', 'inventory_quantity' => 1, 'min_quantity' => 6, 'set_minimum' => 0));

	pg_assert_same(0, pg_product_stock_need($set), 'no minimum of its own');
	pg_assert_same(false, erp_stock_level_low($set), 'the Minimum stock screen and the API');
	pg_assert_same(false, pg_product_stock_low($set, 0), 'the panel lists');
}

function test_erp_stock_minimum_sets_a_part_counts_once()
{
	pg_assert_same(12, pg_product_stock_need(erp_stock_minimum_sets_test_row()), 'the larger of the two, not 16');
	pg_assert_same(20, pg_product_stock_need(erp_stock_minimum_sets_test_row(array('min_quantity' => 20))), 'its own minimum when that is larger');
	pg_assert_same(true, erp_stock_level_low(erp_stock_minimum_sets_test_row()), '9 on the shelf, 12 needed');
	pg_assert_same(false, erp_stock_level_low(erp_stock_minimum_sets_test_row(array('inventory_quantity' => 13))));
	pg_assert_same(4, pg_product_stock_need(array('min_quantity' => 4)), 'a product in no set, as before');
}

function test_erp_stock_minimum_sets_a_switched_off_part_is_still_needed()
{
	$part = erp_stock_minimum_sets_test_row(array('enabled' => '0', 'min_quantity' => 40, 'set_minimum' => 6, 'inventory_quantity' => 5));

	pg_assert_same(6, pg_product_stock_need($part), 'its own minimum sleeps, the set still sells it');
	pg_assert_same(true, erp_stock_level_low($part));
	pg_assert_same(false, erp_stock_level_low(array('set_minimum' => 0) + $part), 'off sale and in no set');
}

function test_erp_stock_minimum_sets_an_order_brings_the_parts()
{
	$parts = array(9 => array(
		erp_stock_minimum_sets_test_row(),
		erp_stock_minimum_sets_test_row(array('id' => 2, 'inventory_quantity' => 30, 'min_quantity' => 0, 'set_minimum' => 6)),
		erp_stock_minimum_sets_test_row(array('id' => 3, 'inventory' => '0')),
	));

	pg_assert_same(array(1), erp_stock_minimum_order_parts(array(9), $parts), 'the short part alone');
	pg_assert_same(array(1, 5), erp_stock_minimum_order_parts(array(1, 9, 5), $parts), 'a part picked itself is there once');

	$parts[9][0]['inventory_quantity'] = 40;
	pg_assert_same(array(1, 2), erp_stock_minimum_order_parts(array(9), $parts), 'none short: every part with a stock');
	pg_assert_same(12, erp_stock_order_need(erp_stock_minimum_sets_test_row(array('enabled' => '0'))), 'the order goes up to the need');
}

// The screen, the bell and the shop's lists compare in SQL what the rows
// above compare in PHP.
function test_erp_stock_minimum_sets_one_rule_in_sql()
{
	$need = erp_stock_need_sql(true);
	pg_assert_contains("IF(p.bundle = '1', 0, GREATEST(", $need, 'a set has none');
	pg_assert_contains('MAX(set_minimum.min_quantity * minimum_part.quantity)', $need, 'the largest set, not the sum');
	pg_assert_same('m.min_quantity', erp_stock_need_sql(false), 'a shop without such sets keeps its query');
	pg_assert_true(in_array(erp_stock_low_sql(true), erp_alert_low_stock_minimum_where(false, true), true), 'the bell reads the screen\'s rule');

	$where = pg_product_low_stock_where(5, true, true);
	pg_assert_contains("products.bundle = '0'", $where, 'the lists leave a set to its parts');
	pg_assert_contains(pg_product_stock_set_minimum_sql('products', true), $where);
}

function test_erp_stock_minimum_sets_the_plan_lists_no_set()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_stock_plan.php');
	pg_assert_contains("p.bundle = '0'", $source, 'GET /erp/stock-plan');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/alerts.php');
	pg_assert_contains("AND p.enabled = '1'\" . (pg_bundles_ready() ? \" AND p.bundle = '0'\" : '')", $source, 'the plan\'s bell');
}
