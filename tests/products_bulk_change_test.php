<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the products list's Change Selected (edit_products.php) and the
 * Catalog Manager's bulk edit (includes/explorer/handle_products_bulk.php):
 * the out-of-stock mark follows the shared rule, a refused price change is
 * not reported as a change, and a product in the Recycle Bin is left alone.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// A tracked product whose count drops to zero is marked, stamped only on the
// way in; a count above zero or tracking switched off takes the mark off; an
// edit that moves neither tracking nor the count leaves the mark alone.
function test_products_bulk_out_of_stock_sql()
{
	$tracked_five = array('inventory' => '1', 'inventory_quantity' => '5', 'out_of_stock' => '0');
	$tracked_flagged = array('inventory' => '1', 'inventory_quantity' => '0', 'out_of_stock' => '1');
	$untracked_zero = array('inventory' => '0', 'inventory_quantity' => '0', 'out_of_stock' => '0');

	pg_assert_same("out_of_stock = '1', out_of_stock_timestamp = UNIX_TIMESTAMP()",
		pg_products_bulk_out_of_stock_sql($tracked_five, '', 0), 'tracked, down to 0: marked and stamped');
	pg_assert_same("out_of_stock = '1'",
		pg_products_bulk_out_of_stock_sql($tracked_flagged, '', 0), 'already marked: the day it ran out is kept');
	pg_assert_same("out_of_stock = '0'",
		pg_products_bulk_out_of_stock_sql($tracked_flagged, '', 3), 'back on the shelf');
	pg_assert_same("out_of_stock = '0'",
		pg_products_bulk_out_of_stock_sql($tracked_flagged, '0', null), 'tracking switched off');
	pg_assert_same("out_of_stock = '1', out_of_stock_timestamp = UNIX_TIMESTAMP()",
		pg_products_bulk_out_of_stock_sql($untracked_zero, '1', null), 'tracking switched on with nothing in stock');
	pg_assert_same("out_of_stock = '0'",
		pg_products_bulk_out_of_stock_sql($untracked_zero, '', 0), 'untracked stays unmarked');
	pg_assert_same('', pg_products_bulk_out_of_stock_sql($tracked_flagged, '', null), 'no stock change: left alone');
}

// Whether Change Selected was asked for anything beside a price change: a
// product whose only change is a refused price is not written or counted.
function test_products_mass_change_besides_price()
{
	pg_assert_false(pg_products_mass_change_besides_price(array('edit_change_price_method' => '1'), null), 'price only');
	pg_assert_true(pg_products_mass_change_besides_price(array('edit_enabled' => '0'), null), 'status');
	pg_assert_true(pg_products_mass_change_besides_price(array('edit_inventory' => '1'), null), 'tracking');
	pg_assert_true(pg_products_mass_change_besides_price(array(), 4), 'quantity');
	pg_assert_true(pg_products_mass_change_besides_price(array('edit_allowed_zones' => '3'), null), 'zones');
	pg_assert_true(pg_products_mass_change_besides_price(array('edit_disallowed_zones' => '3'), null), 'zones off');
	pg_assert_true(pg_products_mass_change_besides_price(array('edit_tax_rate_method' => 'zone'), null), 'tax rate');
	pg_assert_false(pg_products_mass_change_besides_price(array('edit_enabled' => '', 'edit_inventory' => ''), null), 'empty choices');
}

// Both bulk paths write the mark through the shared helper; the old half rule
// (only ever clearing it) is gone.
function test_products_bulk_paths_use_the_shared_stock_rule()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_products.php');
	$bulk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');

	pg_assert_contains('pg_products_bulk_out_of_stock_sql(', $screen, 'Change Selected');
	pg_assert_contains('pg_products_bulk_out_of_stock_sql(', substr($bulk, (int) strpos($bulk, 'function pg_explorer_handle_products_bulk_edit(')), 'Catalog Manager bulk edit');
	pg_assert_same(false, strpos($screen, "\$sql_out_of_stock = \"out_of_stock = '0',\";"), 'no clear-only rule on the screen');
	pg_assert_same(false, strpos($bulk, "\$sql_parts[] = \"out_of_stock = '0'\";"), 'no clear-only rule in the Catalog Manager');
}

// Change Selected skips a binned product before any write, says how many it
// skipped, and reports a price change only for products whose price moved.
function test_products_mass_change_skips_binned_and_refused()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_products.php');
	$loop = substr($screen, (int) strpos($screen, 'foreach ($_POST[\'products\'] as $product_id)'));

	$binned = strpos($loop, 'pg_catalog_product_binned(');
	pg_assert_true($binned !== false, 'checks the bin');
	pg_assert_true($binned < strpos($loop, '$cloud_product_ids[] = $product_id;'), 'before the first write');
	pg_assert_contains("'{var:1} product(s) were not changed because they are in the Recycle Bin.'", $screen, 'says so');

	pg_assert_contains('$number_of_price_changed_products > 0', $screen, 'price changed only when one moved');
	pg_assert_same(false, strpos($screen, "if (\$edit_change_price_method != '') {\n                            pg_price_history_queue("), 'no history queued for a refused price');
}

// Assign Barcodes in Modify Selected says so when no product got one (each
// already had a barcode); before, the list came back with no word.
function test_products_mass_assign_barcodes_says_when_none_was_assigned()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_products.php');
	$case = substr($screen, (int) strpos($screen, "case 'assign_barcodes':"), 4000);

	pg_assert_contains("lang('No barcode was assigned: a product that already has a barcode keeps it.')", $case, 'the message');
	pg_assert_contains('} elseif ($product_ids) {', $case, 'when nothing was assigned');
}

// A bundle's stock and a summed price are worked out from its contents, so
// Change Selected does not write or count either: the bundle refresh put the
// written value back while the notice said the stock or price had changed.
function test_products_mass_bundle_skips()
{
	$summed = array('bundle' => '1', 'bundle_pricing' => 'sum');
	$fixed = array('bundle' => '1', 'bundle_pricing' => 'fixed');
	$plain = array('bundle' => '0', 'bundle_pricing' => 'sum');

	pg_assert_same(array('price' => true, 'quantity' => true), pg_products_mass_bundle_skips($summed, true, true), 'summed bundle: neither');
	pg_assert_same(array('price' => false, 'quantity' => true), pg_products_mass_bundle_skips($fixed, true, true), 'fixed-price bundle takes a price');
	pg_assert_same(array('price' => false, 'quantity' => false), pg_products_mass_bundle_skips($plain, true, true), 'not a bundle');
	pg_assert_same(array('price' => false, 'quantity' => false), pg_products_mass_bundle_skips($summed, false, false), 'nothing asked');
	pg_assert_same(array('price' => false, 'quantity' => false), pg_products_mass_bundle_skips(null, true, true), 'no row (before the upgrade)');
}

// Change Selected reads the bundle row once, skips what the refresh would put
// back and says why, and a stock change refused at a location is not counted
// as an update when nothing else was asked.
function test_products_mass_change_bundle_and_location_refusals()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_products.php');

	pg_assert_contains('pg_products_mass_bundle_skips(', $screen, 'the bundle rule');
	pg_assert_contains("lang('A bundle priced as the sum of its products takes no price of its own.')", $screen, 'says why the price stayed');
	pg_assert_contains("lang('This product is a bundle: its stock follows the products in it. Change their stock instead.')", $screen, 'says why the stock stayed');
	pg_assert_contains('pg_products_bulk_location_left($location_result)', $screen, 'the location refusal');
	pg_assert_contains('$location_refused_only', $screen, 'not counted when it was the only change');
	pg_assert_contains('$number_of_quantity_changed_products > 0', $screen, 'stock quantity changed only when a count was written');
}

// A location keeps no count of a product that does not track stock, and may
// refuse one for another reason: neither is told as changed.
function test_products_bulk_count_a_location_does_not_take()
{
	pg_assert_true(pg_products_bulk_count_untracked(true, '0', ''), 'stored as untracked');
	pg_assert_true(pg_products_bulk_count_untracked(true, '1', '0'), 'tracking switched off by the same edit');
	pg_assert_false(pg_products_bulk_count_untracked(true, '0', '1'), 'tracking switched on by the same edit');
	pg_assert_false(pg_products_bulk_count_untracked(true, 1, ''), 'tracked');
	pg_assert_false(pg_products_bulk_count_untracked(false, '0', ''), 'one count for the whole product');

	pg_assert_same('', pg_products_bulk_location_left(array('ok' => true, 'error' => '')), 'written');
	pg_assert_same('too_large', pg_products_bulk_location_left(array('ok' => false, 'error' => 'too_many')), 'past the top');
	pg_assert_same('failed', pg_products_bulk_location_left(array('ok' => false, 'error' => 'location')), 'a location closed meanwhile');
	pg_assert_same('failed', pg_products_bulk_location_left(false), 'no answer');

	pg_assert_same('partial', pg_explorer_bulk_edit_status(2, 0, 0, 0, 0, 1), 'some products kept their count');
	pg_assert_same('error', pg_explorer_bulk_edit_status(0, 0, 0, 0, 0, 1), 'none was changed');
}

// Those left are named, one sentence a reason.
function test_products_bulk_left_products_are_named()
{
	pg_assert_same(array(), pg_products_bulk_left_sentences(array()), 'nothing left');

	$sentences = pg_products_bulk_left_sentences(array('untracked' => array('SKU-1', 'SKU-2'), 'bundle_stock' => array('SET-9')));

	pg_assert_same(2, count($sentences), 'a sentence a reason');
	pg_assert_contains('SET-9', $sentences[0], 'the bundle');
	pg_assert_contains('SKU-1, SKU-2', $sentences[1], 'the untracked ones');

	foreach (array('edit_products.php' => PG_FUNCTIONS_DIR . '/edit_products.php', 'handle_products_bulk.php' => PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php') as $name => $file) {
		$source = (string) pg_test_read_source($file);
		pg_assert_contains('pg_products_bulk_left_sentences($', $source, $name . ' names them');
		pg_assert_contains('pg_products_bulk_count_untracked($', $source, $name . ' asks before the write');
	}
}
