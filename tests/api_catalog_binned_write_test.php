<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that POST /products/{id} and POST /product-groups/{id} refuse a
 * record in the catalogue's Recycle Bin before anything is written, as Edit
 * Product and Edit Product Group do (includes/api/resources/products.php,
 * includes/api/resources/product_groups.php).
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');

function test_api_catalog_row_binned_reads_the_recycled_column()
{
	pg_assert_true(api_catalog_row_binned(array('id' => 4, 'recycled' => '1')), 'recycled 1 is in the bin');
	pg_assert_true(!api_catalog_row_binned(array('id' => 4, 'recycled' => '0')), 'recycled 0 is live');
	pg_assert_true(!api_catalog_row_binned(array('id' => 4, 'recycled' => 0)), 'the pre-upgrade 0 AS recycled is live');
	pg_assert_true(!api_catalog_row_binned(array('id' => 4)), 'a row without the column is live');
	pg_assert_true(!api_catalog_row_binned(null), 'no row is not in the bin');
}

// The body of a handler, from its declaration to the next one.
function _api_catalog_binned_handler_source($file, $function)
{
	$source = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . ' is in ' . $file);

	$end = strpos($source, "\nfunction ", $start + 10);

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

function test_api_catalog_updates_refuse_a_binned_record_before_any_write()
{
	foreach (array(
		array('products.php', 'api_products_update'),
		array('product_groups.php', 'api_product_groups_update')
	) as $handler) {
		$body = _api_catalog_binned_handler_source($handler[0], $handler[1]);

		pg_assert_true(strpos($body, 'AS recycled') !== false, $handler[1] . ' reads the recycled column');

		$check = strpos($body, 'api_catalog_row_binned($existing)');
		$refusal = strpos($body, "'already_recycled'");
		$stop = strpos($body, 'api_dry_run_stop(');
		$write = strpos($body, 'api_exec(');

		pg_assert_true($check !== false, $handler[1] . ' asks whether the record is in the bin');
		pg_assert_true(($refusal !== false) && ($refusal > $check), $handler[1] . ' answers 409 already_recycled');
		pg_assert_true(($stop !== false) && ($check < $stop), $handler[1] . ' refuses before the dry run stops');
		pg_assert_true(($write === false) || ($check < $write), $handler[1] . ' refuses before any write');
	}
}
