<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalog search of includes/fn/content.php: a variant set with
 * every variant off sale is not among the groups the search may list, for the
 * source texts and the translated ones alike.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function catalog_search_set_off_sale_test_body()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	$start = strpos($source, 'function get_catalog_search_results(');
	$end = strpos($source, 'function get_catalog_items_that_can_appear_in_search_results(');

	return substr($source, $start, $end - $start);
}

// The groups the search may list are read with the condition of the shop
// page's lists, its file loaded first: the search widget does not load it.
function test_catalog_search_set_off_sale_groups_query()
{
	$body = catalog_search_set_off_sale_test_body();
	$load = strpos($body, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');");
	$condition = preg_match('/FROM product_groups\s+WHERE enabled = \'1\'\s+AND " \. pg_catalog_set_on_sale_sql\(\);/', $body, $found, PREG_OFFSET_CAPTURE);

	pg_assert_same(1, $condition, 'the shared condition');
	pg_assert_true($load !== false && $condition && $load < $found[0][1], 'its file is loaded before it is asked');
}

// Every search, the translated one too, gets the list made from those groups.
function test_catalog_search_set_off_sale_every_search_reads_the_list()
{
	$body = catalog_search_set_off_sale_test_body();
	$calls = preg_match_all('/get_catalog_search_results_(translated|for_field)\([^;]*;/', $body, $found);

	pg_assert_true($calls > 1, 'the searches');

	foreach ($found[0] as $call) {
		pg_assert_contains('$items_that_can_appear_in_search_results, $added_items)', $call, $call);
	}
}

// A group that was not read is not listed, nor is a set under it; the others
// and their products stay.
function test_catalog_search_set_off_sale_only_read_groups_are_listed()
{
	$group = function ($id, $parent_id, $type) {
		return array('id' => $id, 'parent_id' => $parent_id, 'display_type' => $type);
	};
	$xref = function ($product_id, $group_id) {
		return array('product_id' => $product_id, 'product_group_id' => $group_id);
	};

	// 3 is the set off sale and 5 a switched-off browse group: neither is read.
	$listed = get_catalog_items_that_can_appear_in_search_results(1,
		array($group(2, 1, 'select'), $group(4, 1, 'browse'), $group(6, 5, 'select'), $group(7, 4, 'select')),
		array($xref(20, 2), $xref(30, 3), $xref(40, 4), $xref(60, 6), $xref(70, 7)));

	pg_assert_same(array(2, 7), array_values($listed['product_groups']), 'sets');
	pg_assert_same(array(40), array_values($listed['products']), 'products');
}

// A search result carries no keywords, which only the browsed lists read.
function test_catalog_search_set_off_sale_result_without_keywords()
{
	$shop = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog.php');

	pg_assert_contains("(\$item['keywords'] ?? '') != ''", $shop, 'no warning on the results page');
}
