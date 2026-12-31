<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product import's marketplace queue: an import that writes
 * price, extra shipping, stock, the enabled flag or a content queues each product it
 * updated for the connected marketplaces, as every other stock and price
 * writer does through pg_marketplace_product_changed(). Before, the import
 * queued nothing and the marketplaces kept the old price and stock.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Only the columns a marketplace receives make the import queue products.
function test_products_import_marketplace_columns()
{
	pg_assert_true(pg_products_import_marketplace_columns(array('name', 'price')), 'price');
	pg_assert_true(pg_products_import_marketplace_columns(array('name', 'extra_shipping_cost')), 'extra shipping');
	pg_assert_true(pg_products_import_marketplace_columns(array('name', 'inventory_quantity')), 'stock');
	pg_assert_true(pg_products_import_marketplace_columns(array('name', 'inventory')), 'tracking');
	pg_assert_true(pg_products_import_marketplace_columns(array('enabled', 'name')), 'enabled');
	// Merchant Center is told the content a price per kilo or litre is for.
	pg_assert_true(pg_products_import_marketplace_columns(array('name', 'content_amount')), 'content amount');
	pg_assert_true(pg_products_import_marketplace_columns(array('content_unit', 'name')), 'content unit');
	pg_assert_false(pg_products_import_marketplace_columns(array('name', 'short_description', 'full_description')), 'texts only');
	pg_assert_false(pg_products_import_marketplace_columns(array()), 'no columns');
}

// A marketplace is sent the price with its tax and the rate itself, so a file
// that changes only the tax queues its products too (import_products.php asks
// mp_pricing_tax_columns() beside the columns above).
function test_products_import_tax_columns_queue()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');

	pg_assert_true(mp_pricing_tax_columns(array('name', 'tax_rate')), 'tax rate');
	pg_assert_true(mp_pricing_tax_columns(array('taxable', 'name')), 'taxable');
	pg_assert_false(mp_pricing_tax_columns(array('name', 'short_description')), 'texts only');
	pg_assert_false(mp_pricing_tax_columns(array()), 'no columns');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	$load = strpos($source, "/includes/fn/marketplace_pricing_settings.php'");
	$ask = strpos($source, '|| mp_pricing_tax_columns($column_names)');

	pg_assert_true(($load !== false) && ($ask !== false) && ($load < $ask), 'the import does not ask for the tax columns');
}

// The update path collects the product and the end of the import, or giving up
// one that was cut off, queues the collected products after the bundles were refreshed (a bundle queues
// itself in pg_bundle_refresh()).
function test_products_import_queues_updated_products()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');

	$update = strpos($source, 'pg_price_history_queue($product_id, \'import\');');
	$collect = strpos($source, '$marketplace_product_ids[] = $product_id;');
	pg_assert_contains('pg_product_run_pay($marketplace_product_ids, $run[\'resumed\']);', $source, 'the end pays them');
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_import_run.php');
	$refresh = strpos($source, 'pg_bundle_refresh_all();');
	$queue = strpos($source, 'pg_marketplace_products_changed($marketplace_product_ids);');

	pg_assert_true($update !== false, 'update path not found');
	pg_assert_true($collect !== false, 'updated products are not collected');
	pg_assert_true($queue !== false, 'collected products are not queued');
	pg_assert_true(($refresh !== false) && ($queue !== false) && ($refresh < $queue), 'queued before the bundle refresh');
}

// The queue of many products skips the per-product bundle refresh the
// import replaces with pg_bundle_refresh_all(), and reads each id as a number.
function test_marketplace_products_changed_skips_bad_ids()
{
	pg_assert_same(0, pg_marketplace_products_changed(array()), 'nothing to queue');
	pg_assert_same(0, pg_marketplace_products_changed(array(0, '', 'x')), 'no product id');
}
