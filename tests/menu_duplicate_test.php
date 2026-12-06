<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Duplicate on a menu (duplicate_menu.php,
 * includes/fn/menu_duplicate.php): the items are copied parents first, in
 * the order the site prints them, each tied to the copy of its parent; a
 * failed insert takes the half-made copy back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_duplicate.php');

function pg_test_menu_duplicate_item($id, $parent_id, $sort_order, $name)
{
	return array(
		'id' => $id,
		'parent_id' => $parent_id,
		'name' => $name,
		'sort_order' => $sort_order,
		'link_page_id' => 0,
		'link_url' => '',
		'link_target' => 'Same Window',
		'security' => 0,
		'class' => null,
	);
}

function test_menu_duplicate_order_prints_ties_by_id_parents_first()
{
	// Rows come in any order: two top items share sort order 1 and are
	// printed by id (pg_menu_tree()), so 3 before 7.
	$rows = array(
		pg_test_menu_duplicate_item(9, 7, 1, 'Child of 7'),
		pg_test_menu_duplicate_item(7, 0, 1, 'Second'),
		pg_test_menu_duplicate_item(3, 0, 1, 'First'),
		pg_test_menu_duplicate_item(5, 0, 0, 'Zero'),
	);

	$ids = array();
	foreach (pg_menu_duplicate_order($rows) as $row) {
		$ids[] = (int) $row['id'];
	}

	pg_assert_same(array(5, 3, 7, 9), $ids, 'sort order, then id; a parent before its child');
}

function test_menu_duplicate_order_leaves_out_items_the_menu_never_prints()
{
	$rows = array(
		pg_test_menu_duplicate_item(1, 0, 0, 'Top'),
		pg_test_menu_duplicate_item(2, 44, 0, 'Parent gone'),
		pg_test_menu_duplicate_item(3, 3, 0, 'Own parent'),
	);

	$ids = array();
	foreach (pg_menu_duplicate_order($rows) as $row) {
		$ids[] = (int) $row['id'];
	}

	pg_assert_same(array(1), $ids);
}

function test_menu_duplicate_copy_ties_children_to_the_new_parents()
{
	$inserted = array();
	$next = 100;
	$insert = function ($table, array $row) use (&$inserted, &$next) {
		$next++;
		$inserted[] = array($table, $next, $row);
		return $next;
	};
	$undone = array();
	$undo = function ($menu_id) use (&$undone) {
		$undone[] = $menu_id;
	};

	$new_id = pg_menu_duplicate_copy(
		array('name' => 'Main [1]', 'effect' => '', 'class' => ''),
		array(
			pg_test_menu_duplicate_item(20, 10, 0, 'Child'),
			pg_test_menu_duplicate_item(10, 0, 0, 'Top'),
		),
		$insert,
		$undo);

	pg_assert_same(101, $new_id);
	pg_assert_same(array(), $undone);
	pg_assert_same(3, count($inserted));
	pg_assert_same('menus', $inserted[0][0]);
	pg_assert_same('Main [1]', $inserted[0][2]['name']);

	pg_assert_same('menu_items', $inserted[1][0]);
	pg_assert_same('Top', $inserted[1][2]['name']);
	pg_assert_same(101, $inserted[1][2]['menu_id'], 'in the new menu');
	pg_assert_same(0, $inserted[1][2]['parent_id']);
	pg_assert_true(!isset($inserted[1][2]['id']), 'no id of the original row');

	pg_assert_same('Child', $inserted[2][2]['name']);
	pg_assert_same(101, $inserted[2][2]['menu_id']);
	pg_assert_same(102, $inserted[2][2]['parent_id'], 'under the copy of its parent, not the original');
}

function test_menu_duplicate_copy_takes_back_a_half_made_copy()
{
	$calls = 0;
	$insert = function ($table, array $row) use (&$calls) {
		$calls++;
		// The menu and its first item are made, the second item fails.
		return ($calls === 3) ? 0 : 50 + $calls;
	};
	$undone = array();
	$undo = function ($menu_id) use (&$undone) {
		$undone[] = $menu_id;
	};

	$new_id = pg_menu_duplicate_copy(
		array('name' => 'Main [1]'),
		array(
			pg_test_menu_duplicate_item(1, 0, 0, 'A'),
			pg_test_menu_duplicate_item(2, 0, 1, 'B'),
			pg_test_menu_duplicate_item(3, 0, 2, 'C'),
		),
		$insert,
		$undo);

	pg_assert_same(0, $new_id, 'no copy');
	pg_assert_same(array(51), $undone, 'the new menu and its items are deleted');
	pg_assert_same(3, $calls, 'nothing is inserted after the failure');
}

function test_menu_duplicate_copy_stops_when_the_menu_row_is_not_made()
{
	$calls = 0;
	$insert = function ($table, array $row) use (&$calls) {
		$calls++;
		return 0;
	};
	$undone = array();
	$undo = function ($menu_id) use (&$undone) {
		$undone[] = $menu_id;
	};

	pg_assert_same(0, pg_menu_duplicate_copy(array('name' => 'X'), array(pg_test_menu_duplicate_item(1, 0, 0, 'A')), $insert, $undo));
	pg_assert_same(1, $calls, 'no item is written into menu 0');
	pg_assert_same(array(), $undone);
}

function test_duplicate_menu_screen_uses_the_copy_that_takes_itself_back()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_menu.php');

	pg_assert_true(strpos($source, 'pg_menu_duplicate($id, $new_name, USER_ID)') !== false, 'the screen copies through pg_menu_duplicate()');
	pg_assert_true(strpos($source, 'INSERT INTO') === false, 'no SQL insert of its own, which stopped half-way on a failed row');
	pg_assert_true(strpos($source, 'validate_token_field()') !== false, 'the token is checked');
}
