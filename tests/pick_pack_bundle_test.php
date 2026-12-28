<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a bundle line picked and packed as its components
 * (pg_pick_pack_expand_bundles() in includes/fn/pick_pack.php): units
 * multiplied by the bundle's units, a component also sold alone summed into
 * one pick and pack line, and a bundle line with no component rows kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');

function test_pick_pack_bundle_components_expand_with_multiplied_units()
{
	$items = array(
		array('item_id' => 7, 'product_id' => 50, 'quantity' => 2, 'ship_to_id' => 3, 'location_id' => 1, 'code' => 'BOX'),
	);
	$components = array(
		7 => array(
			array('product_id' => 11, 'quantity' => 3, 'code' => 'CUP'),
			array('product_id' => 12, 'quantity' => 1, 'code' => 'LID'),
		),
	);
	$out = pg_pick_pack_expand_bundles($items, $components);

	pg_assert_same(2, count($out), 'one row per component');
	pg_assert_same(array(11, 6, 'CUP', 3, 1), array($out[0]['product_id'], $out[0]['quantity'], $out[0]['code'], $out[0]['ship_to_id'], $out[0]['location_id']), 'component units = component quantity x bundle units, the address and location kept');
	pg_assert_same(array(12, 2, 'LID'), array($out[1]['product_id'], $out[1]['quantity'], $out[1]['code']), 'second component');
}

function test_pick_pack_bundle_component_sold_alone_is_summed()
{
	$items = array(
		array('item_id' => 1, 'product_id' => 11, 'quantity' => 1, 'ship_to_id' => 3, 'location_id' => 0, 'code' => 'CUP'),
		array('item_id' => 2, 'product_id' => 50, 'quantity' => 2, 'ship_to_id' => 3, 'location_id' => 0, 'code' => 'BOX'),
	);
	$components = array(2 => array(array('product_id' => 11, 'quantity' => 2, 'code' => 'CUP')));
	$out = pg_pick_pack_expand_bundles($items, $components);

	$pick = pg_pick_list_totals($out);
	pg_assert_same(1, count($pick), 'one pick line for the product');
	pg_assert_same(5, $pick[0]['units'], '1 alone + 2 x 2 in the bundle');

	$pack = pg_pack_lines_build($out, null);
	pg_assert_same(1, count($pack), 'one pack line for the product');
	pg_assert_same(5, $pack[0]['quantity'], 'every scanned unit counts toward the sum');
}

function test_pick_pack_bundle_without_component_rows_stays_itself()
{
	$items = array(
		array('item_id' => 9, 'product_id' => 50, 'quantity' => 2, 'ship_to_id' => 3, 'location_id' => 0, 'code' => 'BOX'),
	);
	$out = pg_pick_pack_expand_bundles($items, array(4 => array(array('product_id' => 11, 'quantity' => 1))));

	pg_assert_same($items, $out, 'an old order bundle line is shown as itself');
	pg_assert_same($items, pg_pick_pack_expand_bundles($items, array()), 'no components at all');
}

// A paper or a feed shows the bundle as it was sold and names its products
// for the whole line; a product since removed keeps its units and the name it
// was sold under.
function test_pick_bundle_contents_count_the_whole_line()
{
	$rows = array(
		array('product_id' => 7, 'quantity' => 1, 'code' => 'MUG', 'short_description' => '<b>Blue mug</b>'),
		array('product_id' => 8, 'quantity' => 3, 'code' => null, 'short_description' => null),
		array('product_id' => 9, 'quantity' => 1, 'code' => null, 'short_description' => 'Tea'),
		array('product_id' => 10, 'quantity' => 1, 'code' => 'BAG', 'short_description' => ''),
	);

	pg_assert_same(array(
		array('units' => 2, 'code' => 'MUG', 'name' => 'Blue mug'),
		array('units' => 6, 'code' => '', 'name' => lang('A removed product')),
		array('units' => 2, 'code' => '', 'name' => 'Tea'),
		array('units' => 2, 'code' => 'BAG', 'name' => ''),
	), pg_pick_bundle_contents($rows, 2));
	pg_assert_same(array(), pg_pick_bundle_contents(array(), 2));

	foreach (array('/print_packing_slip.php', '/shipworks.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . $file);

		pg_assert_contains('pg_pick_pack_bundle_components(', $source, $file);
		pg_assert_contains('pg_pick_bundle_contents(', $source, $file);
	}
}

// A set of a machine and its installation: the fitting is not on a shelf and
// has no barcode, so the pick list and Pack ask for the machine alone.
function test_pick_pack_bundle_service_is_no_goods()
{
	$components = array(
		7 => array(
			array('product_id' => 11, 'quantity' => 1, 'shippable' => '1'),
			array('product_id' => 12, 'quantity' => 1, 'shippable' => '0'),
			array('product_id' => 13, 'quantity' => 2, 'shippable' => null),
		),
		8 => array(array('product_id' => 12, 'quantity' => 1, 'shippable' => '0')),
	);
	$goods = pg_pick_pack_goods($components);

	pg_assert_same(array(11, 13), array_column($goods[7], 'product_id'), 'a product deleted since the sale stays');
	pg_assert_same(array(0, 1), array_keys($goods[7]), 'numbered from 0: the slip matches its parts by their place');
	pg_assert_same(false, isset($goods[8]), 'a set of services alone is picked as itself');

	// A part made while shipping was off is not marked as shipped; its counted stock tells that it is goods.
	$counted = pg_pick_pack_goods(array(7 => array(array('product_id' => 14, 'quantity' => 1, 'shippable' => '0', 'stock_tracked' => '1'))));
	pg_assert_same(array(14), array_column($counted[7] ?? array(), 'product_id'), 'a part whose stock is counted is goods');
	pg_assert_contains('shippable = 0 AND bundle_service.inventory = 0', pg_pick_units_sql('order_items', true), 'the units leave out the same parts');

	pg_assert_contains('shippable = 0', pg_pick_units_sql('order_items', true), 'the units counted are those of the pick list');

	foreach (array('/print_packing_slip.php', '/includes/fn/pick_waves.php', '/includes/fn/pack.php', '/includes/fn/pack_line_state.php', '/includes/fn/pack_parcels.php', '/includes/fn/shipping_import.php') as $file) {
		pg_assert_contains('pg_pick_pack_goods(pg_pick_pack_bundle_components(', file_get_contents(PG_FUNCTIONS_DIR . $file), $file);
	}
}
