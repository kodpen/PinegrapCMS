<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Featured & New Items and the Catalog Manager read the product groups
 * they show together: the same number of queries with 1 group and with 45,
 * and the same rows and counts as a group asked by itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What the shop of group_tree_queries_run.php answers with a number of groups
// under its root, null where PHP has no SQLite.
function group_tree_queries_test_shop($groups, $loop = false)
{
	static $seen = array();

	$key = $groups . ($loop ? ' loop' : '');

	if (!array_key_exists($key, $seen)) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/group_tree_queries_run.php') . ' ' . (int) $groups . ($loop ? ' loop' : '') . ' 2>&1');
		$shop = json_decode($output, true);
		pg_assert_true(is_array($shop), $output);
		$seen[$key] = (is_array($shop) && empty($shop['skipped'])) ? $shop : null;
	}

	return $seen[$key];
}

function test_group_tree_queries_do_not_grow_with_the_groups()
{
	$one = group_tree_queries_test_shop(1);
	$many = group_tree_queries_test_shop(45);

	if (($one === null) || ($many === null)) {
		return;
	}

	pg_assert_same(2, $one['featured']['queries'], 'Featured & New Items: the groups and their products');
	pg_assert_same(2, $many['featured']['queries'], 'the same with 45 groups');
	pg_assert_same(1, $one['tree']['queries'], 'the tree: one count for all');
	pg_assert_same(1, $many['tree']['queries'], 'the same with 45 groups');
	pg_assert_same($one['list']['queries'], $many['list']['queries'], 'the list asks no query a group');
	pg_assert_same(4, count($many['tree']['answer']['children']), 'four groups under the root');
}

// A product in two groups of a subtree is counted once below and twice among
// a group's own rows, one in the bin not at all.
function test_group_tree_counts_are_a_groups_own()
{
	$shop = group_tree_queries_test_shop(45);

	if ($shop === null) {
		return;
	}

	$drawn = array();

	foreach (array('list', 'sets', 'loop', 'orphan') as $screen) {
		$answer = $shop[$screen]['answer'];

		foreach (array_merge($answer['groups'], array_filter(array($answer['current']))) as $group) {
			$drawn[$group['id']] = true;
			pg_assert_same(
				$shop['alone'][$group['id']],
				array('products' => $group['counts']['products_deep'], 'price_min' => $group['price_min'], 'price_max' => $group['price_max'], 'out_of_stock' => $group['out_of_stock'], 'direct' => $group['counts']['products']),
				$screen . ', group ' . $group['id']
			);
		}
	}

	foreach ($shop['tree']['answer']['children'] as $child) {
		pg_assert_same($shop['alone'][$child['id']]['products'], $child['count'], 'tree, group ' . $child['id']);
	}

	pg_assert_same(3, $shop['alone'][2]['direct'], 'group 2 holds its own product and one listed twice');
	pg_assert_same(1, $shop['alone'][2]['out_of_stock'], 'sold out once');

	foreach (array(2, 900, 901, 902, 903) as $id) {
		pg_assert_true(isset($drawn[$id]), 'group ' . $id . ' was drawn');
	}
}

function test_group_tree_featured_rows_keep_order_and_nesting()
{
	$shop = group_tree_queries_test_shop(4);

	if ($shop === null) {
		return;
	}

	// The products of a group stand between its groups by
	// order and name; a set's choices, a group whose parent is gone or in
	// the bin and a loop are not in the list.
	pg_assert_same(array(
		'0 All in 0',
		'1 Group 002 in 1',
		'2 P002 in 2',
		'2 Sold out in 2',
		'2 Sold out in 2',
		'2 Set in 2',
		'1 Group 003 in 1',
		'2 P003 in 3',
		'1 Group 004 in 1',
		'2 P004 in 4',
		'1 Group 005 in 1',
		'2 P005 in 5',
	), $shop['featured']['rows']);
}

// Asked from inside a loop, the walk opens each group once and ends.
function test_group_tree_loop_in_the_parents_ends()
{
	$shop = group_tree_queries_test_shop(1, true);

	if ($shop === null) {
		return;
	}

	pg_assert_same(4, $shop['featured']['loop'], 'the two groups and the product in each');
}
