<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the limit of a search on the classic shop pages
 * (pg_catalog_search_best() and pg_catalog_search_best_text() in
 * includes/fn/classic_catalog.php): the best 100 are kept in their order, the
 * total found is counted before the cut, and the classic Catalog page cuts
 * before it reads anything for an item.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');

function _classic_catalog_limit_items($count)
{
	$items = array();
	for ($i = 1; $i <= $count; $i++) {
		$items[] = array('id' => $i, 'type' => 'product');
	}
	return $items;
}

function test_catalog_search_best_keeps_the_first_100_in_order()
{
	$best = pg_catalog_search_best(_classic_catalog_limit_items(250));
	pg_assert_same(250, $best['total'], 'the total is counted before the cut');
	pg_assert_same(true, $best['limited']);
	pg_assert_same(range(1, 100), array_column($best['items'], 'id'), 'the first 100, in the order of the search');
}

function test_catalog_search_best_leaves_a_short_list_whole()
{
	foreach (array(0, 1, 99, 100) as $count) {
		$best = pg_catalog_search_best(_classic_catalog_limit_items($count));
		pg_assert_same($count, $best['total'], $count . ' items: total');
		pg_assert_same($count, count($best['items']), $count . ' items: all kept');
		pg_assert_same(false, $best['limited'], $count . ' items: nothing left out');
	}
	$best = pg_catalog_search_best(_classic_catalog_limit_items(101));
	pg_assert_same(true, $best['limited'], '101 items: one is left out');
	pg_assert_same(100, count($best['items']));
}

function test_catalog_search_best_text_escapes_the_typed_text()
{
	pg_assert_same(
		'Showing 100 of the most relevant results for: &lt;b&gt;lamp&lt;/b&gt;',
		pg_catalog_search_best_text(100, '<b>lamp</b>')
	);
}

// Both layouts of the classic Catalog page cut right after the search, so the
// address, the price range and the reference price are read for the 100 only.
function test_classic_catalog_page_cuts_before_it_reads_the_items()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_catalog.php');
	$at = 0;
	foreach (array('system', 'custom') as $layout) {
		$search = strpos($src, 'get_catalog_search_results(', $at);
		pg_assert_true($search !== false, $layout . ': the catalog is searched');
		$cut = strpos($src, '$best = pg_catalog_search_best($items);', $search);
		$read = strpos($src, 'pg_price_reference_catalog_items($items', $search);
		pg_assert_true($cut !== false && $read !== false && $cut < $read, $layout . ': cut, then read');
		$said = strpos($src, 'pg_catalog_search_best_text(', $cut);
		pg_assert_true($said !== false, $layout . ': the sentence is printed');
		$at = $said;
	}
	pg_assert_contains("'number_of_items' => \$number_of_items,", $src, 'a custom layout names the total found');
	pg_assert_false(strpos($src, "'number_of_items' => count(\$items)"), 'not the number printed');
}

// One rule and one sentence for both classic pages.
function test_classic_search_results_page_asks_the_same_functions()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_search_results.php');
	pg_assert_contains('pg_catalog_search_best(', $src);
	pg_assert_false(strpos($src, "'Showing {var:1} of the most relevant results for: {var:2}'"), 'the sentence is written in one place');
	pg_assert_same(2, substr_count($src, 'pg_catalog_search_best_text('), 'both headings');
}
