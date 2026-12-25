<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order profits a purchase invoice completes
 * (includes/erp/stock.php): an order sold before its goods had a cost is
 * incomplete, and is computed again once a purchase gives them one.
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

function test_erp_order_profit_goods_arrive_finds_incomplete_orders()
{
	$sql = erp_stock_incomplete_orders_sql(array('7', 9, 0, -3, 7), false);

	pg_assert_contains("state = 'incomplete'", $sql, 'a profit already worked out is left alone');
	pg_assert_contains('order_items.product_id IN (7,9)', $sql, 'the products bought, each once');
	pg_assert_false(strpos($sql, 'order_item_components'), 'no component table on a site without bundles');
	pg_assert_same('', erp_stock_incomplete_orders_sql(array(0, 'x'), true), 'nothing bought, nothing asked');
}

function test_erp_order_profit_goods_arrive_reads_bundles()
{
	$sql = erp_stock_incomplete_orders_sql(array(7), true);

	pg_assert_contains('order_item_components.product_id IN (7)', $sql, 'a bundle waits for its component');
	pg_assert_same(2, substr_count($sql, "state = 'incomplete'"), 'both reads take the incomplete ones only');
}

function test_erp_order_profit_goods_arrive_is_asked_by_a_purchase()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
	$start = (int) strpos($source, 'function erp_stock_post_invoice(');
	$post = substr($source, $start, (int) strpos($source, 'function erp_stock_post_return(') - $start);

	pg_assert_contains('erp_stock_incomplete_orders_mark(', $post, 'the invoice marks the orders');
	pg_assert_true(strpos($post, 'erp_stock_incomplete_orders_mark(') > strpos($post, 'erp_stock_record('), 'after its costs are written');
}
