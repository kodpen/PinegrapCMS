<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the stock plan leaves products in the catalogue's Recycle Bin
 * out: the Stock plan screen, GET /erp/stock-plan and the plan's bell notice
 * read only live products (includes/erp/stock_plan.php,
 * includes/erp/api_stock_plan.php, includes/erp/alerts.php).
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

function erp_stock_plan_bin_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $file);
	$start = strpos($source, 'function ' . $function . '(');
	pg_assert_true($start !== false, $function . ' is there');

	return substr($source, $start, strpos($source, "\n}", $start) - $start);
}

function test_erp_stock_plan_screen_leaves_the_recycle_bin_out()
{
	pg_assert_contains("erp_stock_plan_screen_sql(pg_catalog_bin_live_sql('p'), ", erp_stock_plan_bin_body('stock_plan.php', 'erp_stock_plan_screen_rows'), 'the screen lists live products only');
	pg_assert_contains(" AND p.recycled = '0'", erp_stock_plan_screen_sql(" AND p.recycled = '0'", false), 'the read carries the filter');
}

function test_erp_stock_plan_api_leaves_the_recycle_bin_out()
{
	$body = erp_stock_plan_bin_body('api_stock_plan.php', 'erp_api_stock_plan_list');

	pg_assert_contains("INNER JOIN products p ON p.id = sp.product_id\" . pg_catalog_bin_live_sql('p') . \"", $body, 'the API lists live products only');
	pg_assert_contains("\"FROM erp_stock_plan sp INNER JOIN products p ON p.id = sp.product_id\" . pg_catalog_bin_live_sql('p'))", $body, 'the API total counts live products only');
}

function test_erp_stock_plan_notice_leaves_the_recycle_bin_out()
{
	$body = erp_stock_plan_bin_body('alerts.php', 'erp_alert_low_stock_plan');
	$select = substr($body, strpos($body, 'db_items('));

	pg_assert_contains("INNER JOIN products p ON p.id = sp.product_id\" . pg_catalog_bin_live_sql('p') . \"", $select, 'the bell announces no binned product');
}
