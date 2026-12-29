<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the quantity a batch item of POST /products/inventory carries
 * (api_inventory_quantity(), includes/api/resources/inventory.php): the same
 * whole number and the same bound the single-product endpoint's route
 * declares.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/inventory.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

// Whole numbers come through as ints, from JSON numbers and numeric strings.
function test_api_inventory_quantity_reads_whole_numbers()
{
	pg_assert_same(5, api_inventory_quantity(5), 'a JSON number');
	pg_assert_same(-3, api_inventory_quantity('-3'), 'a string');
	pg_assert_same(0, api_inventory_quantity('0'), 'zero');
	pg_assert_same(12, api_inventory_quantity(12.0), 'a JSON number written with .0');
}

// Anything after a decimal point, a non-number or a missing value is not a
// quantity. 2.9 used to be stored as 2.
function test_api_inventory_quantity_refuses_fractions_and_text()
{
	pg_assert_same(null, api_inventory_quantity('2.9'), 'a decimal string');
	pg_assert_same(null, api_inventory_quantity(2.9), 'a decimal number');
	pg_assert_same(null, api_inventory_quantity('1e3'), 'exponent notation');
	pg_assert_same(null, api_inventory_quantity('abc'), 'text');
	pg_assert_same(null, api_inventory_quantity(''), 'empty');
	pg_assert_same(null, api_inventory_quantity(null), 'missing');
	pg_assert_same(null, api_inventory_quantity(true), 'a boolean');
	pg_assert_same(null, api_inventory_quantity(array(1)), 'a list');
}

// A whole number past the bound is refused rather than clamped by the column.
// 5000000000 used to be stored as 4294967295.
function test_api_inventory_quantity_refuses_out_of_range()
{
	pg_assert_same(1000000, api_inventory_quantity(1000000), 'the upper bound itself');
	pg_assert_same(-1000000, api_inventory_quantity('-1000000'), 'the lower bound itself');
	pg_assert_same(false, api_inventory_quantity(1000001), 'one past');
	pg_assert_same(false, api_inventory_quantity(5000000000), 'past the column');
	pg_assert_same(false, api_inventory_quantity('-5000000000'), 'far below');
}

// The batch bound is the one the single-product route declares, so the two
// endpoints cannot drift apart.
function test_api_inventory_quantity_bound_matches_the_single_route()
{
	$bound = null;

	foreach (api_schema() as $route) {

		if ($route['id'] !== 'inventory.write') {
			continue;
		}

		foreach ($route['params'] as $param) {

			if ($param['name'] === 'quantity') {
				$bound = array($param['min'], $param['max']);
			}

		}

	}

	pg_assert_same(array(-API_INVENTORY_QUANTITY_LIMIT, API_INVENTORY_QUANTITY_LIMIT), $bound);
}

// GET /inventory lists what GET /products lists: a product in the catalogue
// Recycle Bin is left out, also when asked for by product_id, and kept only on
// a site whose catalogue has no bin yet.
function test_api_inventory_list_where_leaves_binned_products_out()
{
	$where = api_inventory_list_where(array(), 0, 1, true);

	pg_assert_true(in_array("products.recycled = '0'", $where, true), 'binned products left out');
	pg_assert_true(in_array("products.inventory = '1'", $where, true), 'only products that track stock');

	$one = api_inventory_list_where(array('product_id' => '7'), 0, 1, true);

	pg_assert_true(in_array("products.recycled = '0'", $one, true), 'a binned product asked for by id is left out too');
	pg_assert_true(in_array("products.id = '7'", $one, true), 'the product filter');

	pg_assert_false(in_array("products.recycled = '0'", api_inventory_list_where(array(), 0, 1, false), true), 'no bin column, no filter');
}

// The stock filter keeps its two forms: by the location's rows, or by the total.
function test_api_inventory_list_where_in_stock()
{
	pg_assert_true(in_array('products.inventory_quantity > 0', api_inventory_list_where(array('in_stock' => true), 0, 1, true), true), 'total in stock');
	pg_assert_true(in_array('products.inventory_quantity <= 0', api_inventory_list_where(array('in_stock' => false), 0, 1, true), true), 'total out of stock');

	$held = implode(' ', api_inventory_list_where(array('in_stock' => true), 2, 1, true));

	pg_assert_true(strpos($held, "held.location_id = '2'") !== false, 'units at the location');
	pg_assert_true(strpos($held, 'seeded') === false, 'not the default location: no seeded total');
}

// A bundle's units at a location are what the components kept there allow; its
// own rows, seeded once and never kept up, are not read.
function test_api_inventory_bundle_rows()
{
	$components = array(
		array('product_id' => '5', 'quantity' => '2', 'inventory' => '1', 'inventory_quantity' => '9', 'backorder' => '0'),
		array('product_id' => '6', 'quantity' => '1', 'inventory' => '1', 'inventory_quantity' => '3', 'backorder' => '0'),
		array('product_id' => '8', 'quantity' => '1', 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0'),
	);

	// Product 5: 4 in the warehouse, 5 in the store. Product 6 has no rows yet:
	// its 3 stand at the default location.
	pg_assert_same(array(1 => 2, 2 => 0), api_inventory_bundle_rows($components, array(5 => array(1 => 4, 2 => 5)), array(1, 2), 1), 'the least of the components there');
	pg_assert_same(array(1 => 0, 2 => 2), api_inventory_bundle_rows($components, array(5 => array(1 => 0, 2 => 5), 6 => array(2 => 3)), array(1, 2), 1), 'after both were moved to the store');

	$held = implode(' ', api_inventory_list_where(array('in_stock' => true), 2, 1, true, true));
	pg_assert_true(strpos($held, "part_held.location_id = '2'") !== false, 'the in_stock filter counts the components there');
	pg_assert_true(strpos(implode(' ', api_inventory_list_where(array('in_stock' => true), 2, 1, true)), 'bundle') === false, 'no bundle columns, not named');
}

// A code that merely starts with digits is no product id: "500-BLK" read as
// 500 set the stock of another product and answered ok.
function test_api_inventory_item_target_refuses_an_id_that_is_no_whole_number()
{
	foreach (array('500-BLK', '85ABC', 501.9, '501.9', '1e3', '0500', true, array(1), '99999999999999999999') as $id) {
		$target = api_inventory_item_target(array('id' => $id, 'sku' => '502'));
		pg_assert_same('id', $target['error'], json_encode($id));
		pg_assert_same(0, $target['id'], json_encode($id));
	}
}

function test_api_inventory_item_target_reads_id_sku_and_barcode()
{
	pg_assert_same(array('id' => 86, 'barcode' => '', 'error' => ''), api_inventory_item_target(array('id' => '86')));
	pg_assert_same(array('id' => 86, 'barcode' => '', 'error' => ''), api_inventory_item_target(array('id' => 86.0)));
	pg_assert_same(array('id' => 500, 'barcode' => '', 'error' => ''), api_inventory_item_target(array('id' => ' 500 ')));
	pg_assert_same(array('id' => 500, 'barcode' => '', 'error' => ''), api_inventory_item_target(array('sku' => '500')));
	pg_assert_same(array('id' => 500, 'barcode' => '', 'error' => ''), api_inventory_item_target(array('sku' => 500)));
	pg_assert_same(array('id' => 0, 'barcode' => '869', 'error' => ''), api_inventory_item_target(array('barcode' => ' 869 ')));
	pg_assert_same(array('id' => 502, 'barcode' => '', 'error' => ''), api_inventory_item_target(array('id' => null, 'sku' => '502')), 'an empty id leaves the sku');
	pg_assert_same(array('id' => 0, 'barcode' => '869', 'error' => ''), api_inventory_item_target(array('id' => 0, 'sku' => 'ART-1', 'barcode' => '869')), 'the barcode answers for a sku that is none');
}

// An item with none of the three, and one whose sku is not the product id,
// are told apart: the second did send an sku.
function test_api_inventory_item_target_names_what_is_wrong()
{
	pg_assert_same('missing', api_inventory_item_target(array())['error']);
	pg_assert_same('missing', api_inventory_item_target(array('id' => '', 'sku' => ' '))['error']);
	pg_assert_same('sku', api_inventory_item_target(array('sku' => 'ART-00500'))['error']);
	pg_assert_same('sku', api_inventory_item_target(array('sku' => '0500'))['error'], 'a code of digits is no id 500');
	pg_assert_same('sku', api_inventory_item_target(array('sku' => array('505')))['error'], 'a list is no sku, and no PHP warning');
	pg_assert_same('missing', api_inventory_item_target(array('barcode' => array('505')))['error'], 'a list is no barcode');
}

// A level sent again as it stands moves no stamp, so the row is not updated at
// all and nothing is announced: a nightly push of the whole stock used to put
// every product under updated_since and send one inventory.changed each.
function test_api_inventory_stamp_moves_only_with_a_change()
{
	$sql = api_inventory_stamp_sql("'50'", true);

	pg_assert_same("timestamp = IF(inventory <> '1' OR inventory_quantity <> ('50')"
		. " OR out_of_stock <> IF(('50') <= 0, '1', '0'), UNIX_TIMESTAMP(), timestamp)", $sql);

	pg_assert_true(strpos(api_inventory_stamp_sql('inventory_quantity', false), "inventory <> '1'") === false, 'an adjust never switches tracking on');
}

// The stamp reads the row as it was, so it is assigned before the columns it
// compares.
function test_api_inventory_stamp_is_assigned_first()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/inventory.php');

	$apply = substr($source, strpos($source, 'function api_inventory_apply('));

	pg_assert_true(strpos($apply, 'SET " . api_inventory_stamp_sql($quantity_sql') !== false, 'the total');
	pg_assert_true(strpos($apply, 'SET " . ($moved ? "timestamp = UNIX_TIMESTAMP()" : api_inventory_stamp_sql(') !== false, 'stock per location');
	pg_assert_true(strpos($apply, 'if (!$changed) {') < strpos($apply, "pg_announce('inventory.changed'"), 'an unchanged level is not announced');
}

// Each item of the answer names the product by the codes it was sent with:
// sku is the product id, barcode the barcode.
function test_api_inventory_item_codes()
{
	pg_assert_same(array('id' => 500, 'sku' => '500', 'barcode' => ''), api_inventory_item_codes(500, ''));
	pg_assert_same(array('id' => 500, 'sku' => '869', 'barcode' => '869'), api_inventory_item_codes(500, '869'), 'sku keeps the barcode for clients that match on it');
	pg_assert_same(array('id' => 0, 'sku' => '869', 'barcode' => '869'), api_inventory_item_codes(0, '869'), 'a barcode no product has');
	pg_assert_true(array_key_exists('barcode', api_inventory_batch_schema()['items'][0]), 'the reference names it');
}

// A failure in one item of a batch is that item's answer: ending the call gave
// the Idempotency-Key back, and the retry adjusted the items before it again.
function test_api_inventory_bulk_keeps_the_other_items_when_one_fails()
{
	$run = pg_test_php_run("define('PG_API_ENTRY', true); define('PG_INIT_LOADED', true); define('PG_FUNCTIONS_DIR', \$pg_dir);"
		. 'function lang($text) { return is_array($text) ? $text["string"] : $text; }'
		. 'function api_dry_run_requested() { return false; } function api_dry_run_stop() {}'
		. 'function api_current_app() { return array("name" => "", "api_key" => "", "owner" => array("username" => "")); }'
		. 'function pg_stock_requested_location() { return 0; } function log_activity() {} function api_fault_record() { $GLOBALS["told"][] = "logged"; } function api_fault_roll_back() { $GLOBALS["told"][] = "rolled back"; }'
		. 'function api_ok($data) { echo json_encode(array("data" => $data, "told" => $GLOBALS["told"])); exit; }'
		// Product 2 meets a failed query, which the API's own answer would end the call with.
		. 'function pg_catalog_query($sql, $answer, $opts = array()) { if (strpos($sql, "\'2\'") === false) { return null; } if (!empty($opts["api"])) { echo "\"ended\""; exit; } throw new RuntimeException("Query failed."); }'
		. "require \$pg_dir . '/includes/api/resources/inventory.php';"
		. 'api_inventory_bulk(array("items" => array(array("id" => 1, "op" => "adjust", "quantity" => 1), array("id" => 2, "op" => "adjust", "quantity" => 1), array("id" => 3, "op" => "adjust", "quantity" => 1))));');

	pg_assert_same(array('not_found', 'failed', 'not_found'), array_column($run['data']['items'] ?? array(), 'status'), json_encode($run));
	pg_assert_same(array('logged', 'rolled back'), $run['told'] ?? null);
}
