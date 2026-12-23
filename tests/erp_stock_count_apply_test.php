<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for applying an ERP stock count (includes/erp/stock_counts.php): a
 * line whose product stopped tracking stock or became a bundle after it was
 * counted is left alone, a product that other stock locations keep above
 * the count is named to the operator, and the API answers a refused item as
 * the item's validation error, not as a count that is no longer open.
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

function erp_stock_count_apply_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Only a tracked product that is not a bundle takes the counted figure.
function test_erp_stock_count_line_skip()
{
	pg_assert_same('', erp_stock_count_line_skip(true, false), 'tracked product');
	pg_assert_same('untracked', erp_stock_count_line_skip(false, false), 'tracking switched off');
	pg_assert_same('bundle', erp_stock_count_line_skip(true, true), 'made a bundle');
	pg_assert_same('untracked', erp_stock_count_line_skip(false, true), 'untracked bundle');

	pg_assert_same('', erp_stock_count_line_skip_text(''), 'no note for a line that is applied');
	pg_assert_same(lang('Stock not tracked'), erp_stock_count_line_skip_text('untracked'), 'untracked note');
	pg_assert_same(lang('A bundle: its products are counted'), erp_stock_count_line_skip_text('bundle'), 'bundle note');
}

// The products a location kept above the count are named with both figures.
function test_erp_stock_count_above_notice()
{
	pg_assert_same('', erp_stock_count_above_notice(array()), 'nothing above');

	$notice = erp_stock_count_above_notice(array(
		array('name' => 'Blue mug', 'counted' => 0, 'left' => 8),
		array('name' => 'Red mug', 'counted' => 2, 'left' => 5),
	));

	pg_assert_contains('Blue mug (0 / 8)', $notice, 'first product with counted and left');
	pg_assert_contains('Red mug (2 / 5)', $notice, 'second product');
}

// apply reads the product's tracking and bundle mark, skips such a line and
// collects what stayed above the count.
function test_erp_stock_count_apply_skips_and_reports()
{
	$source = erp_stock_count_apply_test_source('includes/erp/stock_counts.php');
	$apply = substr($source, (int) strpos($source, 'function erp_stock_count_apply('));

	$read = substr($apply, (int) strpos($apply, 'FROM erp_stock_count_items i') - 200, 200);
	pg_assert_contains('p.inventory,', $read, 'the tracking mark is read with the lines');
	pg_assert_contains('erp_stock_count_line_skip(', $apply, 'skipped lines');
	pg_assert_contains("'above' =>", $apply, 'answers what stayed above');

	$screen = erp_stock_count_apply_test_source('erp_stock_count.php');
	pg_assert_contains('erp_stock_count_above_notice(', $screen, 'the screen names them');
	pg_assert_contains('erp_stock_count_line_skip_text(', $screen, 'the line says why it is left');
}

// An item the count refuses (a bundle, a sum past the limit) is a 422 on that
// item; 409 stock_count_not_open stays for a count closed meanwhile.
function test_erp_api_stock_count_item_refusal()
{
	$source = erp_stock_count_apply_test_source('includes/erp/api_stock.php');
	$items = substr($source, (int) strpos($source, 'function erp_api_stock_counts_items('));
	$items = substr($items, 0, (int) strpos($items, 'function erp_api_stock_counts_apply('));

	pg_assert_contains('pg_bundle_ids_among(', $items, 'a bundle is refused before anything is written');
	pg_assert_contains("api_fail_validation((string) \$done['error'], \$step['field']);", $items, 'item refusal names the item');
}

// A count sets the stock of every location together: with two or more the
// screen says so and shows where the pieces are; with one it stays as it was.
function test_erp_stock_count_names_the_locations()
{
	$warehouse = array('id' => 1, 'name' => 'Warehouse', 'enabled' => 1, 'is_default' => 1);
	$store = array('id' => 2, 'name' => 'Store', 'enabled' => 1, 'is_default' => 0);

	pg_assert_same('', erp_stock_count_locations_text(array()), 'no locations');
	pg_assert_same('', erp_stock_count_locations_text(array($warehouse)), 'one location is the whole stock');
	pg_assert_contains('Warehouse', erp_stock_count_locations_text(array($warehouse, $store)), 'the default location, which takes the difference');

	pg_assert_same('Warehouse: 4 · Store: 1', erp_stock_count_places_text(array($warehouse, $store), array(1 => 4, 2 => 1), 5), 'where the pieces are');
	pg_assert_same('Store: 1', erp_stock_count_places_text(array($warehouse, $store), array(1 => 0, 2 => 1), 1), 'an empty location is left out');
	pg_assert_same('', erp_stock_count_places_text(array($warehouse), array(1 => 4), 4), 'one location');

	$screen = erp_stock_count_apply_test_source('erp_stock_count.php');
	pg_assert_same(3, substr_count($screen, "(\$locations_text !== '')"), 'the note, the places and the confirmation');
}
