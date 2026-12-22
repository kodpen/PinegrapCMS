<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product change in the Workspace on a bundle
 * (includes/workspace/changes.php): a bundle's stock tracking and a summed
 * price are worked out from its components, so a change of either is
 * refused; its Backorder is the bundle's own choice (bundle_backorder).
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

// A summed price or a tracking flag written to a bundle stood until a
// component's next change, and a tracking flag switched off let the bundle
// sell without limit; the other price and stock writers refuse both.
function test_workspace_change_refuses_a_bundle_price_and_tracking()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	$viewer = array('id' => 3, 'role' => 2);
	$summed = array('id' => 12, 'recycled' => '0', 'bundle' => '1', 'bundle_pricing' => 'sum');
	$fixed = array('id' => 12, 'recycled' => '0', 'bundle' => '1', 'bundle_pricing' => 'fixed');
	$plain = array('id' => 12, 'recycled' => '0', 'bundle' => '0', 'bundle_pricing' => 'fixed');

	pg_assert_true(ws_change_check($viewer, 'product', 'update', $summed, array('price' => 100)) !== '', 'a summed bundle takes no price');
	pg_assert_same('', ws_change_check($viewer, 'product', 'update', $fixed, array('price' => 100)), 'a fixed-price bundle does');
	pg_assert_same('', ws_change_check($viewer, 'product', 'update', $summed, array('name' => 'x')), 'other fields of a summed bundle are written');
	pg_assert_true(ws_change_check($viewer, 'product', 'update', $fixed, array('track_stock' => false)) !== '', 'a bundle\'s tracking follows its components');
	pg_assert_same('', ws_change_check($viewer, 'product', 'update', $plain, array('track_stock' => false, 'price' => 100)), 'a plain product takes both');
	pg_assert_same('', ws_change_check($viewer, 'product', 'update', array('id' => 12), array('track_stock' => false)), 'a database without the bundle columns has no bundle');
	pg_assert_same('', ws_change_check($viewer, 'product', 'update', $fixed, array('backorder' => true)), 'a bundle\'s Backorder is its own choice');
}

// The Backorder written to a bundle is its choice (bundle_backorder); the
// backorder column is a cache the refresh works out from the choice and the
// components, so a change written there alone was undone by the next refresh.
function test_workspace_change_writes_a_bundle_backorder_choice()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ws_change_write_product(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

	pg_assert_contains("bundle_backorder = '", $body, 'the choice is written');
	pg_assert_contains('pg_bundle_refresh((int) $record[\'id\']);', $body, 'and the cache worked out from it');
}
