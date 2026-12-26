<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock of a shop that sells one article by the piece and in
 * bundles (wine by the bottle and by the case): a bundle's stock is a figure
 * worked out from its parts, so the stock tiles and the opening costs count
 * the parts alone (includes/dashboard/widgets/widget_9.php,
 * includes/fn/erp_openings.php, includes/erp/stock.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function wine_shop_stock_value_function($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');
	pg_assert_true($start !== false, $function);

	return substr($source, (int) $start, (int) strpos($source, "\n}", (int) $start) - (int) $start);
}

// 48 bottles and 8 cases of six of the same bottles are 48 pieces, not 56.
function test_wine_shop_dashboard_stock_counts_the_parts_alone()
{
	$body = wine_shop_stock_value_function('includes/dashboard/widgets/widget_9.php', 'pg_dashboard_stock_summary');

	pg_assert_contains("\$counted = 'products.inventory = 1' . (pg_bundles_ready() ? ' AND products.bundle = 0' : '');", $body);
	pg_assert_same(3, substr_count($body, 'CASE WHEN " . $counted . " THEN'), 'products, pieces and value count the same products');
	pg_assert_same(false, strpos($body, 'CASE WHEN products.inventory = 1 THEN'), 'no figure counts a bundle');
	pg_assert_contains('CASE WHEN " . pg_product_out_of_stock_where() . " THEN 1', $body, 'a bundle out of stock is still not selling');
}

// A case has no purchase of its own: a cost typed for it would put the same
// bottles into the stock value a second time.
function test_wine_shop_opening_costs_ask_nothing_for_a_bundle()
{
	$body = wine_shop_stock_value_function('includes/fn/erp_openings.php', 'erp_openings_costs_sql');
	pg_assert_contains("(pg_bundles_ready() ? ' AND (p.bundle = 0 OR COALESCE(' . pg_stock_cost_sql('avg_cost', 'c') . ', 0) > 0)' : '')", $body, 'a cost typed before can still be taken away');

	$body = wine_shop_stock_value_function('includes/erp/stock.php', 'erp_stock_costed_products');
	pg_assert_contains("(pg_bundles_ready() ? ' WHERE p.bundle = 0' : '')", $body, 'nor is a cost from before it became a bundle counted beside its parts');

	$body = wine_shop_stock_value_function('includes/erp/stock.php', 'erp_stock_uncosted_count');
	pg_assert_contains("(pg_bundles_ready() ? ' AND p.bundle = 0' : '')", $body);
}
