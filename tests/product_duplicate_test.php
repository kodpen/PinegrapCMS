<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product copy (duplicate_product() in includes/fn/ecommerce.php,
 * Edit Product > Duplicate and Duplicate Product Group): the columns later
 * versions added (AI write marks, VAT exemption code, bundle columns), the
 * gallery pictures and a bundle's contents go with the copy.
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

// The source of duplicate_product(), up to the next top-level function.
function product_duplicate_test_body()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, "\nfunction duplicate_product(");

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// escape() reads db::$con; without a connection it falls back to addslashes().
function product_duplicate_test_db_stub()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

// A database without the newer columns names none of them.
function test_product_copy_extra_sql_old_schema()
{
	pg_assert_same(array('columns' => '', 'values' => ''), pg_product_copy_extra_sql(array('name' => 'A'), false));
	pg_assert_same(array('columns' => '', 'values' => ''), pg_product_copy_extra_sql(null, false));
}

// Every column the source row has is copied, cleaned to what it may hold.
function test_product_copy_extra_sql_columns()
{
	product_duplicate_test_db_stub();

	$row = array('name' => 'A', 'vat_exemption_code' => '351', 'bundle' => '1', 'bundle_pricing' => 'sum', 'bundle_discount_bp' => '1250');

	pg_assert_same(array(
		'columns' => 'ai_fields,vat_exemption_code,bundle, bundle_pricing, bundle_discount_bp,',
		'values'  => "'{\\\"title\\\":\\\"0123456789abcdef\\\"}','351','1', 'sum', '1250',",
	), pg_product_copy_extra_sql($row, '{"title":"0123456789abcdef"}'));

	$extra = pg_product_copy_extra_sql($row, null);
	pg_assert_same('ai_fields,vat_exemption_code,bundle, bundle_pricing, bundle_discount_bp,', $extra['columns']);
	pg_assert_same("NULL,'351','1', 'sum', '1250',", $extra['values'], 'no marks is NULL, never {}');

	$plain = array('bundle' => '0', 'bundle_pricing' => "x' OR '1", 'bundle_discount_bp' => '20000', 'vat_exemption_code' => '');
	pg_assert_same("'','0', 'fixed', '0',", pg_product_copy_extra_sql($plain, false)['values'], 'unknown pricing is fixed, an out-of-range discount 0');
}

// A bundle's own back order choice is copied with the bundle columns.
function test_product_copy_extra_sql_bundle_backorder()
{
	$row = array('bundle' => '1', 'bundle_pricing' => 'fixed', 'bundle_discount_bp' => '0', 'bundle_backorder' => '1');
	$extra = pg_product_copy_extra_sql($row, false);

	pg_assert_same('bundle, bundle_pricing, bundle_discount_bp,bundle_backorder,', $extra['columns']);
	pg_assert_same("'1', 'fixed', '0','1',", $extra['values']);

	$row['bundle_backorder'] = "1' OR '1";
	pg_assert_same("'1', 'fixed', '0','0',", pg_product_copy_extra_sql($row, false)['values'], 'only 1 is a choice');
}

// duplicate_product() writes the extra columns, the gallery and a bundle's
// contents, and derives a bundle copy's stock from them.
function test_duplicate_product_copies_everything()
{
	$body = product_duplicate_test_body();

	pg_assert_contains("pg_ai_fields_copy('product', \$row,", $body);
	pg_assert_contains("\" . \$extra['columns'] . \"", $body);
	pg_assert_contains("\" . \$extra['values'] . \"", $body);
	pg_assert_contains('pg_product_images_copy($id, $new_product_id);', $body);
	pg_assert_contains('pg_bundle_items_save($new_product_id, pg_bundle_items($id), $id);', $body);
	pg_assert_contains('pg_bundle_refresh($new_product_id);', $body);
	pg_assert_true(strpos($body, '$is_bundle = !empty($row[\'bundle\']);') < strpos($body, 'while ($row = '),
		'the bundle switch is read before the zone loop reuses $row');
}

// A copy of a product out of stock is out of stock too: the copy keeps the
// tracking and the count, and without the flag it was missing from All Out
// of Stock Products and the dashboard's count while selling nothing.
function test_product_copy_extra_sql_out_of_stock()
{
	$row = array('inventory' => '1', 'inventory_quantity' => '0', 'out_of_stock' => '1', 'out_of_stock_timestamp' => '1700000000');
	$extra = pg_product_copy_extra_sql($row, false, 1800000000);

	pg_assert_same('out_of_stock, out_of_stock_timestamp,', $extra['columns']);
	pg_assert_same("'1', '1800000000',", $extra['values'], 'out of stock since the copy was made');

	$row['inventory_quantity'] = '4';
	pg_assert_same("'0', '0',", pg_product_copy_extra_sql($row, false, 1800000000)['values'], 'in stock: no flag');

	$row = array('inventory' => '0', 'inventory_quantity' => '0', 'out_of_stock' => '1', 'out_of_stock_timestamp' => '1700000000');
	pg_assert_same("'0', '0',", pg_product_copy_extra_sql($row, false, 1800000000)['values'], 'not tracked: never out of stock');
}

// A copy of a product marked "Gives tickets" sold places with no ticket:
// the mark was left behind.
function test_product_copy_extra_sql_gives_tickets()
{
	$extra = pg_product_copy_extra_sql(array('gives_tickets' => '1'), false);
	pg_assert_same('gives_tickets,', $extra['columns'], 'the mark is copied');
	pg_assert_same("'1',", $extra['values']);

	pg_assert_same("'0',", pg_product_copy_extra_sql(array('gives_tickets' => "1' OR '1"), false)['values'], 'only 1 is a mark');
	pg_assert_same("'0',", pg_product_copy_extra_sql(array('gives_tickets' => '0'), false)['values'], 'no mark stays none');
}

// A copy holds what its product holds, so its price per kilo is the same;
// what no screen could have stored goes as none, never as half of a content.
function test_product_copy_extra_sql_content()
{
	product_duplicate_test_db_stub();

	$extra = pg_product_copy_extra_sql(array('content_amount' => '250.0000', 'content_unit' => 'g'), false);
	pg_assert_same('content_amount, content_unit,', $extra['columns']);
	pg_assert_same("'250', 'g',", $extra['values']);

	foreach (array(array(null, ''), array('0.0000', 'g'), array('250', "g' OR '1"), array("1' OR '1", 'g'), array('250', '')) as $pair) {
		pg_assert_same("NULL, '',", pg_product_copy_extra_sql(array('content_amount' => $pair[0], 'content_unit' => $pair[1]), false)['values'], json_encode($pair));
	}

	pg_assert_same('', pg_product_copy_extra_sql(array('content_amount' => '250'), false)['columns'], 'before the upgrade no column is named');
}

// What the maximum quantity counts goes with the copy, and only as 0 or 1.
function test_product_copy_extra_sql_maximum_quantity_scope()
{
	$extra = pg_product_copy_extra_sql(array('maximum_quantity_scope' => '1', 'maximum_quantity_days' => '30'), false);
	pg_assert_same('maximum_quantity_scope, maximum_quantity_days,', $extra['columns']);
	pg_assert_same("'1', '30',", $extra['values']);

	pg_assert_same("'0', '0',", pg_product_copy_extra_sql(array('maximum_quantity_scope' => "1' OR '1", 'maximum_quantity_days' => 'x'), false)['values']);
}

// A copy keeps the original's fixed prices in other markets; without them
// it sold there at the base price converted, and a Duplicate Product Group
// copy of a variant set lost every variant's market price.
function test_duplicate_product_copies_market_prices()
{
	$body = product_duplicate_test_body();

	pg_assert_contains("if (function_exists('pg_market_prices_save')) {", $body);
	pg_assert_contains('pg_market_prices_save($new_product_id, pg_market_prices_for_product($id));', $body);
}
