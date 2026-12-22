<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the stock screen's "product(s) that track stock have no cost
 * yet" note leaves products in the catalogue's Recycle Bin out: a purchase
 * invoice cannot take a binned product, so the note asked for something
 * nobody could do (includes/erp/stock.php).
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

function test_erp_stock_uncosted_count_leaves_the_recycle_bin_out()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
	$start = strpos($source, 'function erp_stock_uncosted_count(');
	pg_assert_true($start !== false, 'erp_stock_uncosted_count is there');
	$body = substr($source, $start, strpos($source, "\n}", $start) - $start);

	pg_assert_contains("WHERE p.inventory = '1'\" . pg_catalog_bin_live_sql('p') . \" AND c.product_id IS NULL", $body, 'the note counts live products only');
}
