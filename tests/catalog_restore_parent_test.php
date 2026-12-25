<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests where a product group restored from the Catalog Manager's Recycle Bin
 * goes: under the group it came from, or under the root group when that one is
 * gone or is in the bin (pg_catalog_restore_target()), and that the bin's list
 * and the restore's answer say it from the same function.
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

// 1 Shop > 2 Furniture (live), 3 Office Supplies (binned) > 4 Office Chair
// (binned on its own); 5 Desks (live, under the binned 3) > 6 Standing Desk
// (binned); 7 Lamps (binned, its parent 99 deleted for good); 8 Sofas (binned,
// under the live 2).
function catalog_restore_parent_test_maps()
{
	return array(
		array(
			1 => array('id' => '1', 'name' => 'Shop', 'parent_id' => '0'),
			2 => array('id' => '2', 'name' => 'Furniture', 'parent_id' => '1'),
			5 => array('id' => '5', 'name' => 'Desks', 'parent_id' => '3')),
		array(
			3 => array('id' => '3', 'name' => 'Office Supplies', 'parent_id' => '1'),
			4 => array('id' => '4', 'name' => 'Office Chair', 'parent_id' => '3'),
			6 => array('id' => '6', 'name' => 'Standing Desk', 'parent_id' => '5'),
			7 => array('id' => '7', 'name' => 'Lamps', 'parent_id' => '99'),
			8 => array('id' => '8', 'name' => 'Sofas', 'parent_id' => '2')));
}

function test_catalog_restore_target()
{
	list($live, $binned) = catalog_restore_parent_test_maps();

	pg_assert_same(array('id' => 2, 'reason' => '', 'binned_id' => 0), pg_catalog_restore_target(8, $live, $binned, 1), 'a live parent is kept');
	pg_assert_same(array('id' => 1, 'reason' => 'binned', 'binned_id' => 3), pg_catalog_restore_target(4, $live, $binned, 1), 'a binned parent');
	pg_assert_same(array('id' => 1, 'reason' => 'binned', 'binned_id' => 3), pg_catalog_restore_target(6, $live, $binned, 1), 'a live parent below a binned group');
	pg_assert_same(array('id' => 1, 'reason' => 'gone', 'binned_id' => 0), pg_catalog_restore_target(7, $live, $binned, 1), 'a deleted parent');
	pg_assert_same(array('id' => 3, 'reason' => '', 'binned_id' => 0), pg_catalog_restore_target(4, $live, $binned, 0), 'no root to go to');

	$top = array(9 => array('id' => '9', 'name' => 'Top', 'parent_id' => '0'));

	pg_assert_same(array('id' => 0, 'reason' => '', 'binned_id' => 0), pg_catalog_restore_target(9, $live, $top, 1), 'a group at the top stays there');
	pg_assert_same(array('id' => 7, 'reason' => '', 'binned_id' => 0), pg_catalog_restore_target(7, $live, array(7 => array('id' => '7', 'name' => 'Lamps', 'parent_id' => '7')), 7), 'the root itself is not moved');

	// A parent_id ring ends the walk.
	$ring = array(
		10 => array('id' => '10', 'name' => 'A', 'parent_id' => '11'),
		11 => array('id' => '11', 'name' => 'B', 'parent_id' => '10'));

	pg_assert_same('', pg_catalog_restore_target(12, $ring, array(12 => array('id' => '12', 'name' => 'C', 'parent_id' => '10')), 1)['reason'], 'ring');
}

// A parent restored by the same request is as good as live, whatever order the
// two were sent in.
function test_catalog_restore_target_with_its_parent()
{
	list($live, $binned) = catalog_restore_parent_test_maps();

	foreach (array(array(3, 4), array(4, 3)) as $restoring) {
		pg_assert_same(array('id' => 3, 'reason' => '', 'binned_id' => 0), pg_catalog_restore_target(4, $live, $binned, 1, $restoring), implode(',', $restoring));
	}

	pg_assert_same(5, pg_catalog_restore_target(6, $live, $binned, 1, array(3, 6))['id'], 'a group further up');
	pg_assert_same('binned', pg_catalog_restore_target(4, $live, $binned, 1, array(4, 8))['reason'], 'another group beside it');
}

function test_catalog_restore_words()
{
	list($live, $binned) = catalog_restore_parent_test_maps();

	$expected = array(
		4 => array('Shop (its parent group Office Supplies is in the Recycle Bin)', 'Office Chair was put under Shop: its parent group Office Supplies is in the Recycle Bin.'),
		7 => array('Shop (its parent group is gone)', 'Lamps was put under Shop: its parent group is gone.'),
		8 => array('Furniture', ''));

	foreach ($expected as $id => $words) {
		$target = pg_catalog_restore_target($id, $live, $binned, 1);

		pg_assert_same($words[0], pg_catalog_restore_origin_name($target, $live, $binned), 'the list, ' . $id);
		pg_assert_same($words[1], pg_catalog_restore_note($binned[$id]['name'], $target, $live, $binned), 'the answer, ' . $id);
	}
}

function test_catalog_restore_bin_entries_name_the_target()
{
	list($live, $binned) = catalog_restore_parent_test_maps();

	$rows = array(
		array('item_type' => 'product_group', 'item_id' => '4', 'deleted_at' => '1700000000'),
		array('item_type' => 'product_group', 'item_id' => '8', 'deleted_at' => '1700000000'),
		array('item_type' => 'product', 'item_id' => '4', 'deleted_at' => '1700000000'));

	$entries = pg_explorer_catalog_bin_entries($rows, 30, 1700000000, $live, $binned, 1);

	pg_assert_same('Shop (its parent group Office Supplies is in the Recycle Bin)', $entries['group:4']['origin_name'], 'a binned parent');
	pg_assert_same('Furniture', $entries['group:8']['origin_name'], 'a live parent');
	pg_assert_same('', $entries['product:4']['origin_name'], 'a product keeps its groups, none is named');
}

// The handlers query the database, so their source is read.
function test_catalog_restore_and_list_ask_the_same_function()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php');
	$start = strpos($source, "\nfunction pg_explorer_handle_catalog_restore(");
	$restore = preg_replace('/\s+/', ' ', substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start));

	pg_assert_contains('pg_catalog_restore_target($item_id, $live_map, $binned_map, $root_id, $restoring)', $restore, 'the restore');
	pg_assert_contains('pg_catalog_restore_note(', $restore, 'its answer');
	pg_assert_true(strpos($restore, '$restoring = array_merge(') < strpos($restore, 'pg_catalog_restore_target('), 'every group of the request is known before the first is placed');
	pg_assert_contains('pg_explorer_catalog_bin_entries($rows, pg_recycle_retention_days(), time(), pg_catalog_group_map(), pg_catalog_group_map(true), pg_catalog_group_top_id())', $source, 'the list');
}
