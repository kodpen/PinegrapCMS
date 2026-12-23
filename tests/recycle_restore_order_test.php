<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Recycle Bin restore of several items and of folders
 * (includes/explorer/handle_recycle.php): an item goes back into its own
 * folder whatever order the items were sent in, and a folder comes back with
 * its pages' styles.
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

// The order as "kind:id" words, from items written the same way. The folder
// map: root 1, bin 9, the binned folders 10, 20 and 30 in the bin, 15 still
// inside 10, a live folder 2.
function pg_test_restore_order($words, $origins)
{
	$items = array();

	foreach ($words as $word) {
		list($kind, $id) = explode(':', $word);
		$items[] = array('kind' => $kind, 'id' => $id);
	}

	$map = array();

	foreach (array(1 => 0, 2 => 1, 9 => 1, 10 => 9, 15 => 10, 20 => 9, 30 => 9) as $id => $parent) {
		$map[$id] = array('folder_id' => $id, 'folder_parent' => $parent);
	}

	return array_map(function ($item) {
		return $item['kind'] . ':' . $item['id'];
	}, pg_explorer_restore_order($items, $origins, $map));
}

function test_recycle_restore_order_parents_first()
{
	$origins = array(
		'folder' => array(10 => 1, 20 => 10, 30 => 20),
		'page' => array(5 => 30),
		'file' => array(5 => 10),
	);

	pg_assert_same(array('folder:10', 'folder:20', 'folder:30'), pg_test_restore_order(array('folder:30', 'folder:20', 'folder:10'), $origins), 'three levels, deepest sent first');
	pg_assert_same(array('folder:10', 'folder:20', 'folder:30', 'page:5', 'file:5'), pg_test_restore_order(array('page:5', 'file:5', 'folder:30', 'folder:10', 'folder:20'), $origins), 'a page and a file after their folders');
	pg_assert_same(array('folder:10', 'folder:20', 'folder:30'), pg_test_restore_order(array('folder:10', 'folder:20', 'folder:30'), $origins), 'already in order');
}

// The folder an item came from can be inside a binned folder and have no
// record of its own: it comes back with that folder.
function test_recycle_restore_order_parent_below_a_binned_folder()
{
	pg_assert_same(array('folder:10', 'page:5'), pg_test_restore_order(array('page:5', 'folder:10'), array('folder' => array(10 => 1), 'page' => array(5 => 15))), 'page of a folder inside the restored one');
}

function test_recycle_restore_order_keeps_the_rest()
{
	$origins = array('folder' => array(10 => 1, 20 => 10, 30 => 2), 'page' => array(5 => 2, 6 => 77));

	pg_assert_same(array('folder:20', 'page:5'), pg_test_restore_order(array('folder:20', 'page:5'), $origins), 'the parent is not among the items');
	pg_assert_same(array('style:4', 'page:6', 'folder:30', 'short_link:3', 'page:5'), pg_test_restore_order(array('style:4', 'page:6', 'folder:30', 'short_link:3', 'page:5'), $origins), 'nothing to move');
	pg_assert_same(array(), pg_explorer_restore_order(array(), array(), array()), 'no items');
	pg_assert_same(array('x', array('kind' => array())), pg_explorer_restore_order(array('x', array('kind' => array())), array(), array()), 'malformed items are left to the restore');
}

function test_recycle_restore_order_circle_ends()
{
	pg_assert_same(array('folder:20', 'folder:10'), pg_test_restore_order(array('folder:10', 'folder:20'), array('folder' => array(10 => 20, 20 => 10))), 'two folders naming each other');
	pg_assert_same(array('folder:10'), pg_test_restore_order(array('folder:10'), array('folder' => array(10 => 10))), 'a folder naming itself');
}

// The restore orders its items before its loop, and brings a folder's styles
// after the folder and its pages have their names back.
function test_recycle_restore_uses_order_and_brings_folder_styles()
{
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php');
	$start = strpos($handler, 'function pg_explorer_handle_recycle_restore(');
	$restore = substr($handler, $start, strpos($handler, 'function pg_explorer_name_holder(') - $start);

	$order = strpos($restore, 'pg_explorer_restore_order(');
	pg_assert_true($order !== false, 'ordered');
	pg_assert_true($order < strpos($restore, 'foreach ($restore_items as $item) {'), 'before the loop');

	$styles = strpos($restore, "pg_recycle_bring_styles('folder', \$item_id, \$user)");
	pg_assert_true($styles !== false, 'folder brings its styles');
	pg_assert_true($styles > strpos($restore, 'pg_recycle_release_name('), 'after the names are back');
}
