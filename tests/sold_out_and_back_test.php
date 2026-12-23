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
