<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's catalog, product and search pages read their groups, addresses
 * and price ranges together: a page of many rows takes as many queries as a
 * page of few, with the same answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function catalog_groups_run($groups)
{
	static $answers = array();

	if (!isset($answers[$groups])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/catalog_groups_run.php') . ' ' . (int) $groups . ' 2>&1');
		$answers[$groups] = json_decode($output, true);
		pg_assert_true(is_array($answers[$groups]), 'the walks ran: ' . substr($output, 0, 500));
	}

	return (array) $answers[$groups];
}

// Every walk and list against the same read group by group.
function test_catalog_pages_read_the_same_together()
{
	foreach (array(1, 60, 400) as $groups) {
		foreach (catalog_groups_run($groups) as $name => $walk) {
			pg_assert_same($walk['expected'], $walk['list'], $name . ' of ' . $groups . ' groups');
		}
	}

	$many = catalog_groups_run(400);
	pg_assert_true(count($many['menu']['list']) > 200, 'the menu holds many groups');
	pg_assert_same(2, count($many['ring']['list']), 'a ring ends where it began');
	pg_assert_same(array(array('level' => 0)), $many['gone']['list'], 'a group that is gone is one empty entry');
	pg_assert_true(substr_count($many['tree']['list'], '<li') > substr_count($many['tree with closed groups']['list'], '<li'), 'the tree leaves out the closed groups');
	pg_assert_same(7, substr_count($many['tree of a ring']['list'], '<ul'), 'the tree of a ring stops at its depth');
	pg_assert_same(array('', null), $many['list']['list'][1], 'a product that is gone has no address');
	pg_assert_true(count($many['search']['list']) > 200, 'the search finds many pages');
}

function test_catalog_pages_queries_do_not_grow()
{
	$few = catalog_groups_run(60);
	$many = catalog_groups_run(400);

	foreach ($few as $name => $walk) {
		if ($name !== 'search') {
			pg_assert_same($walk['ran'], $many[$name]['ran'], $name . ': as many queries for 400 groups as for 60');
		}
	}

	pg_assert_true($many['whole']['ran'] <= 8, 'one query a level: ' . $many['whole']['ran']);

	// Regions of 100 pages and designs of 25 are read together: 400 pages are
	// 2 + 3 * 100 / 100 and 400 / 25, not three queries a page.
	pg_assert_true($many['search']['ran'] <= 24, 'the simple search: ' . $many['search']['ran']);
}

// No page asks for the address of a row, or its range, by itself again.
function test_catalog_pages_ask_for_no_row_alone()
{
	foreach (array('get_catalog.php', 'get_catalog_detail.php', 'get_search_results.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, substr_count($source, 'get_catalog_item_address_name_from_id('), $file . ' reads the addresses together');
		pg_assert_same(($file === 'get_catalog_detail.php') ? 1 : 0, preg_match_all('/get_price_range\(\$\w+\[\'id\'\], \$discounted_product_prices\)/', $source), $file . ' hands the ranges their rows');
	}

	// The two simple searches ask for the collections of the pages found together.
	pg_assert_same(0, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php') . file_get_contents(PG_FUNCTIONS_DIR . '/get_search_results.php'), 'SELECT collection FROM style'), 'no collection is read for one page');
}
