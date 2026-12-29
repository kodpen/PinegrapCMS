<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the explorer's bulk product sub-action handlers
 * (includes/explorer/handle_products_bulk.php): the handlers live there,
 * behind the gate, pg_explorer_handle() calls each one for its sub-action,
 * and the pure parts (the group pickers' tree order, a product's new price
 * and its new stock quantity) behave as before; a percentage is the exact
 * product, pg_percent_off(), on every PHP version.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Each sub-action has its own handler, loaded by the explorer's functions and
// called from pg_explorer_handle().
function test_explorer_products_bulk_handlers_live_in_their_own_file()
{
	$explorer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$handlers = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');

	foreach (array('bulk_product_options', 'products_bulk_edit') as $action) {
		$function = 'pg_explorer_handle_' . $action;
		pg_assert_contains('function ' . $function . '(', $handlers, $function);
		pg_assert_true(function_exists($function), $function . ' loaded');
		pg_assert_contains("case 'explorer_" . $action . "':\n            " . $function . '($type, $request, $user);' . "\n            break;", $explorer, $function . ' is called by its case');
	}

	pg_assert_contains("if (!defined('PG_FUNCTIONS_DIR')) {", $handlers, 'gate');
	pg_assert_false(strpos($handlers, '__FILE__') !== false, 'paths built from PG_FUNCTIONS_DIR');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');", $explorer, 'loaded by the explorer');
}

// The group pickers list every group in tree order, each with its depth.
function test_explorer_bulk_product_group_options()
{
	$map = array(
		3 => array('id' => '3', 'parent_id' => '0', 'name' => 'Shoes'),
		5 => array('id' => '5', 'parent_id' => '3', 'name' => 'Boots'),
		7 => array('id' => '7', 'parent_id' => '0', 'name' => 'Hats'),
		9 => array('id' => '9', 'parent_id' => '5', 'name' => 'Winter'),
		11 => array('id' => '11', 'parent_id' => '40', 'name' => 'Orphan'));

	pg_assert_same(array(
		array('id' => 3, 'name' => 'Shoes', 'depth' => 0),
		array('id' => 5, 'name' => 'Boots', 'depth' => 1),
		array('id' => 9, 'name' => 'Winter', 'depth' => 2),
		array('id' => 7, 'name' => 'Hats', 'depth' => 0)),
		pg_explorer_bulk_product_group_options($map), 'tree order, orphan left out');

	pg_assert_same(array(), pg_explorer_bulk_product_group_options(array()), 'no groups');
}

// Prices are integer minor units: a percentage is rounded, never truncated;
// a money amount arrives already in minor units.
function test_explorer_bulk_product_new_price()
{
	pg_assert_same(1150, pg_explorer_bulk_product_new_price(1000, 'increase', 150.0), 'increase');
	pg_assert_same(850, pg_explorer_bulk_product_new_price('1000', 'decrease', 150.0), 'decrease');
	pg_assert_same(1100, pg_explorer_bulk_product_new_price(1000, 'increase_percent', 10.0), 'increase percent');
	pg_assert_same(900, pg_explorer_bulk_product_new_price(1000, 'decrease_percent', 10.0), 'decrease percent');
	// 999 * 1.15 = 1148.85: rounded up, where a cast would give 1148.
	pg_assert_same(1149, pg_explorer_bulk_product_new_price(999, 'increase_percent', 15.0), 'rounded, not truncated');
	pg_assert_same(-50, pg_explorer_bulk_product_new_price(100, 'decrease', 150.0), 'below zero is left to the caller');
	pg_assert_same(100, pg_explorer_bulk_product_new_price(100, 'other', 10.0), 'unknown method');
}

// A percentage is the exact product, what is left rounded half away from zero:
// 65% off 13.10 leaves 4.585, so 4.59, and 15% on 0.50 is 0.575, so 0.58, on
// every PHP version; the float formula gives 4.58 on PHP 8.4 and later.
function test_explorer_bulk_product_new_price_percentage_is_the_exact_product()
{
	pg_assert_same(459, pg_explorer_bulk_product_new_price(1310, 'decrease_percent', 65.0), 'decrease at half a kuruş');
	pg_assert_same(58, pg_explorer_bulk_product_new_price(50, 'increase_percent', 15.0), 'increase at half a kuruş');

	$source = pg_test_function_source('pg_explorer_bulk_product_new_price');
	pg_assert_false(strpos($source, '/ 100) * $old_price') !== false, 'no float percentage formula');
	pg_assert_true(strpos($source, 'pg_percent_off(') !== false, 'the percentage goes through pg_percent_off()');
}

// The bulk price change value: an amount is read the way the product screen
// reads it and turned into minor units; a percentage stays a percentage;
// empty, non-numeric, zero and negative values are refused.
function test_explorer_bulk_price_value()
{
	pg_assert_same(1250.0, pg_explorer_bulk_price_value('increase', '12,50'), 'comma');
	pg_assert_same(1250.0, pg_explorer_bulk_price_value('decrease', '12.50'), 'dot');
	pg_assert_same(125000.0, pg_explorer_bulk_price_value('increase', '1.250,00'), 'Turkish grouped');
	pg_assert_same(125000.0, pg_explorer_bulk_price_value('decrease', '1,250.00'), 'English grouped');
	pg_assert_same(12.5, pg_explorer_bulk_price_value('increase_percent', '12,5'), 'percent, comma');
	pg_assert_same(10.0, pg_explorer_bulk_price_value('decrease_percent', '10'), 'percent');

	$decimal = pg_number_separators()['decimal'];
	$thousands = ($decimal === ',') ? '.' : ',';

	pg_assert_same(150000.0, pg_explorer_bulk_price_value('increase', '1' . $thousands . '500'), 'three digits after the grouping separator');
	pg_assert_same(150.0, pg_explorer_bulk_price_value('increase', '1' . $decimal . '500'), 'three digits after the decimal separator');

	foreach (array('', 'abc', '0', '-5', '0,00') as $refused) {
		pg_assert_same(null, pg_explorer_bulk_price_value('increase', $refused), 'amount refused: ' . $refused);
		pg_assert_same(null, pg_explorer_bulk_price_value('increase_percent', $refused), 'percent refused: ' . $refused);
	}
}

// Stock is set, raised or lowered, and never goes below zero.
function test_explorer_bulk_product_new_quantity()
{
	pg_assert_same(7, pg_explorer_bulk_product_new_quantity(3, 'value', 7), 'value');
	pg_assert_same(10, pg_explorer_bulk_product_new_quantity(3, 'increase', 7), 'increase');
	pg_assert_same(1, pg_explorer_bulk_product_new_quantity(8, 'decrease', 7), 'decrease');
	pg_assert_same(0, pg_explorer_bulk_product_new_quantity(3, 'decrease', 7), 'not below zero');
	pg_assert_same(0, pg_explorer_bulk_product_new_quantity(3, 'value', -2), 'a negative value is zero');
}

// The bulk quantity box reads a grouped figure whole and refuses one that is
// not a whole count, so 1.200 no longer sets every selected product to 1.
function test_explorer_bulk_quantity_value()
{
	pg_assert_same(7, pg_explorer_bulk_quantity_value('7'), 'number');
	pg_assert_same(7, pg_explorer_bulk_quantity_value(' 7 '), 'trimmed');
	pg_assert_same(-2, pg_explorer_bulk_quantity_value('-2'), 'a negative value is kept for the mode to settle');
	pg_assert_same(1200, pg_explorer_bulk_quantity_value('1.200,00'), 'Turkish grouped');
	pg_assert_same(1200, pg_explorer_bulk_quantity_value('1,200.00'), 'English grouped');

	$decimal = pg_number_separators()['decimal'];
	$thousands = ($decimal === ',') ? '.' : ',';

	pg_assert_same(1200, pg_explorer_bulk_quantity_value('1' . $thousands . '200'), 'grouped the panel\'s way');

	foreach (array('', 'abc', '3.7', '2,5', '1' . $decimal . '200') as $refused) {
		pg_assert_same(null, pg_explorer_bulk_quantity_value($refused), 'refused: ' . $refused);
	}
}

// Modify Selected on the product list reads its stock quantity with the
// Catalog Manager's reader and takes a whole count of zero or more only: a
// Turkish 1.200 was written as 1, 12.5 as 12 and a decrease by -5 raised the
// stock.
function test_products_mass_quantity_value()
{
	pg_assert_same(0, pg_products_mass_quantity_value('0'), 'zero');
	pg_assert_same(25, pg_products_mass_quantity_value(' 25 '), 'trimmed');
	pg_assert_same(1200, pg_products_mass_quantity_value('1.200,00'), 'Turkish grouped');

	$decimal = pg_number_separators()['decimal'];
	$thousands = ($decimal === ',') ? '.' : ',';

	pg_assert_same(1200, pg_products_mass_quantity_value('1' . $thousands . '200'), 'grouped the panel\'s way');

	foreach (array('', 'abc', '12.5', '2,5', '-5', '-0,5') as $refused) {
		pg_assert_same(null, pg_products_mass_quantity_value($refused), 'refused: ' . $refused);
	}
}

// The screen refuses an unreadable quantity before the product loop, writes
// the count it read and never the posted text.
function test_products_mass_change_quantity_is_read_before_the_write()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_products.php');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');", $screen, 'loads the reader');
	pg_assert_true(strpos($screen, 'pg_products_mass_quantity_value(') !== false, 'reads with the shared reader');
	pg_assert_true(strpos($screen, 'pg_products_mass_quantity_value(') < strpos($screen, 'foreach ($product_ids as $product_id)'), 'before any product is touched');
	pg_assert_true(strpos($screen, 'pg_explorer_bulk_product_new_quantity(') !== false, 'the new count is worked out by the shared helper');
	pg_assert_same(0, preg_match('/[+\-]\s*\$_POST\[\'edit_inventory_quantity\'\]/', $screen), 'no arithmetic on the posted text');
	pg_assert_same(false, strpos($screen, "'\" . e(\$_POST['edit_inventory_quantity']"), 'the posted text is not written');

	$template = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/edit_products.php');
	$box = substr($template, (int) strpos($template, 'id="inventory_quantity"'), 400);

	pg_assert_contains('data-inputmask-alias="integer"', $box, 'the box is an integer field');
}

// products.inventory_quantity is INT UNSIGNED and the session is not strict,
// so a larger count was stored as 4294967295 without a word.
function test_inventory_quantity_too_large()
{
	pg_assert_same(4294967295, (int) PG_INVENTORY_QUANTITY_MAX, 'the INT UNSIGNED top');
	pg_assert_false(pg_inventory_quantity_too_large(0));
	pg_assert_false(pg_inventory_quantity_too_large(4294967295), 'the top itself fits');
	pg_assert_true(pg_inventory_quantity_too_large(4294967296), 'one past it');
	pg_assert_true(pg_inventory_quantity_too_large(5000000000.0), 'a float');
	pg_assert_true(pg_inventory_quantity_too_large('5000000000'), 'text');
}

function test_bulk_quantity_value_past_the_column()
{
	pg_assert_same(4294967295, pg_explorer_bulk_quantity_value('4294967295'), 'the top');
	pg_assert_true(pg_inventory_quantity_too_large(pg_explorer_bulk_quantity_value('5000000000')), 'handed back for the screen to refuse');
	pg_assert_true(pg_inventory_quantity_too_large(pg_products_mass_quantity_value('5000000000')), 'Edit Selected and the import read the same');
	pg_assert_true(pg_inventory_quantity_too_large(pg_explorer_bulk_product_new_quantity(20, 'increase', 4294967290)), 'an increase past the top is seen');
	pg_assert_false(pg_inventory_quantity_too_large(pg_explorer_bulk_product_new_quantity(5, 'increase', 4294967290)), 'one that reaches it is not');
}

// Each stock writer refuses or skips a count past the column before it
// writes: the Catalog Manager's bulk edit, Edit Selected, the product import
// and the barcode increase.
function test_stock_writers_refuse_a_count_past_the_column()
{
	$bulk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');

	pg_assert_contains('pg_inventory_quantity_too_large($bulk_quantity_value)', $bulk, 'Catalog Manager: the typed figure');
	pg_assert_contains('pg_inventory_quantity_too_large($new_quantity)', $bulk, 'Catalog Manager: each product\'s new count');
	pg_assert_contains('$quantity_too_large++', $bulk, 'skipped and counted');
	pg_assert_contains("'quantity_too_large' => \$quantity_too_large", $bulk, 'in the answer');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_products.php');
	$loop = strpos($screen, 'foreach ($product_ids as $product_id)');

	pg_assert_true(strpos($screen, 'pg_inventory_quantity_too_large($quantity_value)') < $loop, 'Edit Selected: the typed figure, before any product is touched');
	pg_assert_true(strpos($screen, 'pg_inventory_quantity_too_large($new_inventory_quantity)') > $loop, 'Edit Selected: each product\'s new count');
	pg_assert_contains('$number_of_too_large_quantity_products', $screen, 'skipped and counted');

	$import = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php');

	pg_assert_contains('pg_inventory_quantity_too_large($row_quantity)', $import, 'import: the row is left out');
	pg_assert_contains('$rows_quantity_too_large[] = $row_label', $import, 'named by its number');

	$scan = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/barcode_increase_inventory.php');

	pg_assert_true(strpos($scan, 'pg_inventory_quantity_too_large($new_inventory_quantity)') !== false, 'barcode increase: refused');
	pg_assert_true(strpos($scan, 'pg_inventory_quantity_too_large($new_inventory_quantity)') < strpos($scan, 'UPDATE products'), 'before the write');
}

// The Catalog Manager's bulk quantity takes a whole count of zero or more,
// as Modify Selected does: "Set to -5" stored 0 on every selected product, and
// an increase or a decrease by a negative figure wrote nothing while the
// answer said "stock quantity changed".
function test_explorer_bulk_edit_refuses_a_negative_quantity()
{
	$handler = pg_test_function_source('pg_explorer_handle_products_bulk_edit');

	pg_assert_contains('$bulk_quantity_value = pg_products_mass_quantity_value($bulk_quantity_value);', $handler, 'read by the reader that refuses a minus sign');
	pg_assert_same(false, strpos($handler, 'pg_explorer_bulk_quantity_value('), 'not by the reader that keeps one');
	pg_assert_same(null, pg_products_mass_quantity_value('-5'), 'a negative figure is refused');
}

// A tax rate outside 0..100 is refused with the screen's own message, as
// Modify Selected refuses it, rather than stored as 100 or 0.
function test_explorer_bulk_edit_refuses_a_tax_rate_out_of_range()
{
	$handler = pg_test_function_source('pg_explorer_handle_products_bulk_edit');
	$check = strpos($handler, "pg_tax_rate_problem(\$bulk_tax_value) === 'out_of_range'");

	pg_assert_true($check !== false, 'asks the shared rule');
	pg_assert_true($check < strpos($handler, '= parse_tax_rate($bulk_tax_value);'), 'before the rate is held to the bound');
	pg_assert_contains("lang('Enter a tax rate between 0 and 100.')", $handler, 'with its message');
	pg_assert_same('out_of_range', pg_tax_rate_problem('150'), '150 is out of range');
	pg_assert_same('100.000', parse_tax_rate('150'), 'which parse_tax_rate() would store as 100');
}

// A product whose only change was refused (its price would fall to zero or
// below or pass the top, its count would pass the top) is neither written nor
// counted as updated, and a run in which nothing was written answers as an
// error, so the panel stays open on the values; before, "3 products were
// updated" came back over three untouched products.
function test_explorer_bulk_edit_status()
{
	pg_assert_same('success', pg_explorer_bulk_edit_status(3, 0, 0, 0), 'all written');
	pg_assert_same('partial', pg_explorer_bulk_edit_status(2, 1, 0, 0), 'one price left alone');
	pg_assert_same('partial', pg_explorer_bulk_edit_status(2, 0, 1, 0), 'one price too large');
	pg_assert_same('partial', pg_explorer_bulk_edit_status(2, 0, 0, 1), 'one quantity too large');
	pg_assert_same('error', pg_explorer_bulk_edit_status(0, 3, 0, 0), 'nothing written');
	pg_assert_same('error', pg_explorer_bulk_edit_status(0, 0, 0, 0), 'nothing at all');
	pg_assert_same('partial', pg_explorer_bulk_edit_status(2, 0, 0, 0, 1), 'one product left out of a variant set');
	pg_assert_same('error', pg_explorer_bulk_edit_status(0, 0, 0, 0, 2), 'every product left out of a variant set');
}

// "Add to group" into a variant set holds the selection against the set
// before the loop; a product that does not fit is left out of the group
// only, keeps the rest of the edit and is named in the answer.
function test_explorer_bulk_edit_holds_a_variant_set()
{
	$handler = pg_test_function_source('pg_explorer_handle_products_bulk_edit');

	pg_assert_contains('foreach (pg_variant_set_group_add_problems($bulk_add_group, array_keys($product_ids)) as $problem) {', $handler, 'the selection held against the set');
	pg_assert_contains('if (($bulk_add_group > 0) && !$set_refused) {', $handler, 'a refused product gets no group row');
	pg_assert_contains('if ($set_refused && !$bulk_asks_besides_group && !$price_written && !$quantity_written) {', $handler, 'nothing else to write: not counted');
	pg_assert_contains("pg_variant_set_switch_sentence(array_values(\$set_refusals), 'db_value', lang('These products were not added to the variant set, because they do not fit its other products:'))", $handler, 'the refused products named');
	pg_assert_true(strpos($handler, 'pg_variant_set_group_add_problems') < strpos($handler, 'INSERT INTO products_groups_xref'), 'held before the insert');
}

function test_explorer_bulk_edit_counts_only_written_products()
{
	$handler = pg_test_function_source('pg_explorer_handle_products_bulk_edit');
	$skip = strpos($handler, 'if (!$bulk_asks_besides_figures && !$price_written && !$quantity_written) {');

	pg_assert_true($skip !== false, 'a product with nothing to write is skipped');
	pg_assert_true($skip < strpos($handler, 'foreach ($bulk_allow_zones as $zone_id)'), 'before any write');
	pg_assert_true($skip < strpos($handler, '$updated++;'), 'and not counted');
	pg_assert_contains("'status' => pg_explorer_bulk_edit_status(\$updated, \$price_skipped, \$price_too_large, \$quantity_too_large, count(\$set_refusals), count(\$left) + \$gone),", $handler, 'the answer\'s status');
	pg_assert_contains('if ($price_written) {' . "\n                pg_price_history_queue(", $handler, 'history only for a written price');

	// A count the check before the write found too large is counted once:
	// the location writer is not asked again for it.
	pg_assert_contains('$location_write = $bulk_by_location && $quantity_written;', $handler, 'no second count at a location');

	// "stock quantity changed" only when a count was written.
	pg_assert_contains('if ($quantity_changed > 0) {' . "\n        \$notes[] = lang('stock quantity changed');", $handler, 'note only for a written count');
}

// A marketplace is sent the price with tax inside, so a bulk change of the tax
// rate moves it like a bulk price does and has to queue the products too.
function test_explorer_products_bulk_tax_rate_reaches_the_marketplaces()
{
	$handlers = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');
	$end = strpos($handlers, 'pg_marketplace_product_changed($product_id);');
	$start = strrpos(substr($handlers, 0, (int) $end), 'if (');

	pg_assert_true(($end !== false) && ($start !== false), 'the call and its condition');
	pg_assert_contains('$bulk_tax_sql', substr($handlers, (int) $start, (int) $end - (int) $start), 'asked for a tax rate as well');
}
