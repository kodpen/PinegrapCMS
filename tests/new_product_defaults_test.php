<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a new product starts with (includes/fn/new_product_defaults.php)
 * and that every way of making one asks there. No database.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');
}

function test_new_product_defaults_taxable()
{
	pg_assert_same(true, pg_new_product_defaults()['taxable'], 'an ordinary product');
	pg_assert_same(false, pg_new_product_defaults(true)['taxable'], 'a gift card is taxed when it is spent');

	$row = pg_new_product_row(4);
	pg_assert_same('1', $row['taxable']);
	pg_assert_same('0', $row['enabled'], 'off sale until its maker says so');
	pg_assert_same(4, $row['user']);
	pg_assert_same(null, $row['tax_rate'], 'the rate of the tax zone');
}

function test_new_product_defaults_shippable_by_kind()
{
	pg_assert_same(true, pg_new_product_defaults()['shippable']);
	pg_assert_same(false, pg_new_product_defaults(true)['shippable'], 'a gift card goes by e-mail');
	pg_assert_same(false, pg_new_product_defaults(false, true)['shippable'], 'a download');
	pg_assert_same(true, pg_new_product_defaults(false, true)['taxable'], 'which is taxed');
	pg_assert_same(true, pg_new_product_defaults()['commissionable']);
	pg_assert_same('1', pg_new_product_row(4)['commissionable']);
}

// A column the file has is the row's own; what it lacks starts as elsewhere.
function test_new_product_defaults_import_columns()
{
	$all = array('default_quantity' => '1', 'taxable' => '1', 'shippable' => '1', 'commissionable' => '1');
	$none = array('taxable' => '0', 'shippable' => '0') + $all;

	pg_assert_true($all == pg_new_product_import_columns(array('MUG', '5'), array('name', 'price')));
	pg_assert_true($none == pg_new_product_import_columns(array('GC', '1'), array('name', 'gift_card')), 'a gift card row');
	pg_assert_true($all == pg_new_product_import_columns(array('MUG', '0'), array('name', 'gift_card')), 'an ordinary row of that file');
	pg_assert_true(array('shippable' => '0') + $all == pg_new_product_import_columns(array('D', 'donation'), array('name', 'selection_type')), 'a donation');
	pg_assert_true(array('shippable' => '0') + $all == pg_new_product_import_columns(array('PDF', '1'), array('name', 'grant_private_access')), 'a download');

	$left = pg_new_product_import_columns(array('MUG', 'x', ''), array(0 => 'name', 2 => 'taxable'));
	pg_assert_false(isset($left['taxable']), 'the column is there, empty or not');
	pg_assert_same(array(), pg_new_product_import_columns(array('M', '', '', '', ''), array('name', 'taxable', 'shippable', 'commissionable', 'default_quantity')));
}

function test_new_product_defaults_import_text()
{
	pg_assert_same('', pg_new_product_import_taxed_text(0), 'nothing to say');
	pg_assert_contains('1', pg_new_product_import_taxed_text(1));
	pg_assert_contains('20', pg_new_product_import_taxed_text(20));
	pg_assert_same('', pg_new_product_import_zones_text(0));
	pg_assert_contains('20', pg_new_product_import_zones_text(20));
}

// The new row takes the defaults; the update of a product on file does not.
function test_new_product_defaults_import_loop()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php');
	$insert = strpos($source, '// Create new product');

	pg_assert_same(1, substr_count($source, 'pg_new_product_import_columns('));
	pg_assert_true(($insert !== false) && (strpos($source, 'pg_new_product_import_columns(') > $insert), 'only where a product is made');
	pg_assert_same(1, substr_count($source, 'pg_pb_save_zones('), 'an updated product keeps its zones');
	pg_assert_true(strpos($source, 'pg_pb_save_zones(') > $insert);
	pg_assert_contains('pg_new_product_import_taxed_text($products_taxed_by_default)', $source);
}

// A door with a list of its own is how they came to differ.
function test_new_product_defaults_every_door()
{
	foreach (array(
		'/product_builder.php'                => 'pg_new_product_defaults(',
		'/includes/api/resources/products.php' => 'pg_new_product_row(',
		'/includes/import/write_product.php'  => 'pg_new_product_row(',
		'/includes/workspace/changes.php'     => 'pg_new_product_row(',
		'/includes/workspace/quick_edit.php'  => 'pg_new_product_defaults(',
		'/includes/fn/designer.php'           => 'pg_new_product_defaults(',
	) as $file => $asks) {
		pg_assert_contains($asks, pg_test_read_source(PG_FUNCTIONS_DIR . $file), $file);
	}
}

// Shipping is off, so the form asked nothing: the product is stored as the
// other doors store it, or its buyers would give no address once it is on.
function test_new_product_defaults_shipping_not_asked()
{
	pg_assert_true(pg_new_product_unasked_shippable(array('selection_type' => 'quantity', 'gift_card' => '', 'grant_private_access' => '')), 'goods');
	pg_assert_false(pg_new_product_unasked_shippable(array('gift_card' => '1')), 'a gift card');
	pg_assert_false(pg_new_product_unasked_shippable(array('selection_type' => 'donation')), 'a donation');
	pg_assert_false(pg_new_product_unasked_shippable(array('grant_private_access' => '1')), 'a download');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$save = strpos($source, 'function pg_pb_save_new_product()');
	pg_assert_true(strpos($source, 'pg_new_product_unasked_shippable($common)') > $save, 'the form asks it');
	pg_assert_true(strpos($source, '$zone_ids = pg_pb_new_product_zone_ids();') > $save, 'and gives every zone');
}
