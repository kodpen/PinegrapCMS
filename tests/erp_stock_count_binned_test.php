<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for putting a product on an ERP stock count
 * (includes/erp/stock_counts.php): a product in the catalogue's Recycle Bin
 * is refused like an untracked product or a bundle, on the screen's scan and
 * through the API, so applying the count never moves a deleted product's
 * stock.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');

// A tracked product goes on; one in the Recycle Bin, an untracked one and a
// bundle are refused by name.
function test_erp_stock_count_product_refusal()
{
	$mug = array('name' => 'MUG-1', 'short_description' => 'Blue mug', 'inventory' => '1');

	pg_assert_same('', erp_stock_count_product_refusal($mug, false, false), 'tracked product is counted');
	pg_assert_contains('Blue mug', erp_stock_count_product_refusal($mug, false, true), 'binned product is refused by name');
	pg_assert_same(lang(array('string' => '{var:1} is in the Recycle Bin, so it is not counted.', 'vars' => 'Blue mug')), erp_stock_count_product_refusal($mug, false, true), 'binned refusal says why');
	pg_assert_same(lang(array('string' => '{var:1} does not track stock, so it is not counted.', 'vars' => 'Blue mug')), erp_stock_count_product_refusal(array('inventory' => '0') + $mug, false, false), 'untracked');
	pg_assert_same(lang(array('string' => '{var:1} is a bundle: count the products in it instead.', 'vars' => 'Blue mug')), erp_stock_count_product_refusal($mug, true, false), 'bundle');
	pg_assert_contains('MUG-1', erp_stock_count_product_refusal(array('short_description' => '') + $mug, false, true), 'named by its SKU without a title');
}

// The scan on the count screen and the API's items both ask whether the
// product is in the Recycle Bin before anything is written.
function test_erp_stock_count_add_asks_the_bin()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');
	$add = substr($source, (int) strpos($source, 'function erp_stock_count_add('));
	$add = substr($add, 0, (int) strpos($add, 'INSERT INTO erp_stock_count_items'));

	pg_assert_contains('pg_catalog_product_binned(', $add, 'the add asks the bin before writing');
	pg_assert_contains('erp_stock_count_product_refusal(', $add, 'the add refuses through the shared check');

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_stock.php');
	$items = substr($api, (int) strpos($api, 'function erp_api_stock_counts_items('));
	$items = substr($items, 0, (int) strpos($items, 'api_dry_run_stop('));

	pg_assert_contains('pg_catalog_product_binned(', $items, 'the API asks the bin before writing');
	pg_assert_contains('erp_stock_count_product_refusal(', $items, 'the API refuses through the shared check');
}
