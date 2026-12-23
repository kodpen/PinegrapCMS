<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product that sells out and comes back: the "out of stock
 * since" stamp of the writers that work the count out in SQL
 * (pg_stock_out_flag_sql()), and the stored pages made old when a sale or a
 * cancellation applied by the scheduled job turns a product sold out or
 * back on sale.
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

// One function's body, from a file the test runner does not load.
function sold_out_and_back_test_function($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// The stamp comes first: MySQL assigns left to right, and it has to see the
// flag as it was before the write.
function test_sold_out_flag_sql_stamps_the_day_only_on_the_way_in()
{
	$sql = pg_stock_out_flag_sql('inventory_quantity - 2');

	pg_assert_same("out_of_stock_timestamp = IF((inventory_quantity - 2) <= 0 AND out_of_stock <> '1', UNIX_TIMESTAMP(), out_of_stock_timestamp), out_of_stock = IF((inventory_quantity - 2) <= 0, '1', '0')", $sql);
}

function test_sold_out_flag_sql_is_what_the_api_and_the_erp_write()
{
	foreach (array(
		array('includes/api/resources/inventory.php', 'api_inventory_apply'),
		array('includes/erp/stock.php', 'erp_stock_apply_pending'),
	) as $writer) {
		$body = sold_out_and_back_test_function($writer[0], $writer[1]);

		pg_assert_contains("pg_stock_out_flag_sql('inventory_quantity')", $body, $writer[1] . ' with stock locations');
		pg_assert_contains('pg_stock_out_flag_sql($quantity_sql)', $body, $writer[1] . ' without them');
		pg_assert_false(strpos($body, 'out_of_stock = IF(') !== false, $writer[1] . ' writes no flag without its day');
	}
}

// Lists and older pages come from the file cache; a write by the scheduled
// job is no signed-in request, so the change of the flag marks it itself.
function test_sold_out_flip_makes_stored_pages_old()
{
	$take = sold_out_and_back_test_function('includes/api/outbound/orders.php', 'mp_order_take_stock');
	$flag = strpos($take, "out_of_stock = '1'");
	pg_assert_true(($flag !== false) && (strpos($take, 'pg_page_cache_mark_dirty();', $flag) !== false), 'a marketplace sale that empties a product');
	pg_assert_true(strpos($take, 'pg_page_cache_mark_dirty();') > strpos($take, 'mysqli_affected_rows(db::$con) > 0'), 'not on every sale');

	$back = sold_out_and_back_test_function('includes/fn/stock_sales.php', 'pg_stock_put_back_units');
	pg_assert_contains("AND (out_of_stock != '0')", $back, 'only a flag that was up is taken down');
	pg_assert_true(strpos($back, 'pg_page_cache_mark_dirty();') > strpos($back, 'mysqli_affected_rows(db::$con) > 0'), 'a cancellation that brings it back');

	$bundle = sold_out_and_back_test_function('includes/fn/bundles.php', 'pg_bundle_refresh');
	pg_assert_contains('pg_page_cache_mark_dirty();', $bundle, 'a bundle whose products ran out or came back');
}

function test_sold_out_bundle_flips_only_between_none_and_some()
{
	pg_assert_true(pg_bundle_sold_out_flips('0', 1, 0), 'ran out');
	pg_assert_true(pg_bundle_sold_out_flips('1', 1, 3), 'came back');
	pg_assert_true(pg_bundle_sold_out_flips('1', 0, 0), 'no longer tracked');
	pg_assert_false(pg_bundle_sold_out_flips('0', 1, 2), 'fewer left');
	pg_assert_false(pg_bundle_sold_out_flips('1', 1, 0), 'still out');
}
