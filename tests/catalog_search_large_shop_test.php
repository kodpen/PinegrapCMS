<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site and catalog search in a large shop
 * (includes/fn/content.php): the items a search may list and the items one
 * field's search adds, their order, each once, and a time that grows with
 * the matches and not with their square.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// get_catalog_search_results_for_condition() over rows given here: its source
// is read into a namespace whose database functions hand out those rows.
function catalog_search_large_shop_run($groups, $products, $allowed, $added, $rank = null)
{
	if (!function_exists('CatalogSearchLargeShop\get_catalog_search_results_for_condition')) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
		$start = strpos($source, 'function get_catalog_search_results_for_condition(');
		$end = strpos($source, "\n}\n", $start);

		eval('namespace CatalogSearchLargeShop;
			function db_q($query) { return (strpos($query, "FROM products_groups_xref") !== false) ? new \ArrayIterator($GLOBALS["catalog_search_large_shop"][1]) : new \ArrayIterator($GLOBALS["catalog_search_large_shop"][0]); }
			function mysqli_fetch_assoc($rows) { $row = $rows->current(); $rows->next(); return $row; }
			function mysqli_free_result($rows) {}
			' . substr($source, $start, $end - $start + 2));
	}

	$GLOBALS['catalog_search_large_shop'] = array($groups, $products);
	$none = array('sql' => '(1 = 1)', 'params' => array());

	return \CatalogSearchLargeShop\get_catalog_search_results_for_condition($none, $none, $allowed, $added, $rank);
}

function catalog_search_large_shop_group($id, $name)
{
	return array('id' => (string) $id, 'name' => $name, 'short_description' => $name, 'image_name' => '');
}

function catalog_search_large_shop_product($id, $name, $group, $type)
{
	return array('product_id' => (string) $id, 'product_name' => $name, 'product_short_description' => $name, 'product_image_name' => '',
		'product_price' => '1250', 'product_selection_type' => 'quantity', 'product_inventory' => '0', 'product_inventory_quantity' => '0',
		'product_group_id' => (string) $group, 'product_group_name' => 'Group ' . $group, 'product_group_short_description' => '',
		'product_group_image_name' => '', 'product_group_display_type' => $type);
}

function catalog_search_large_shop_keys($items)
{
	return array_map(function ($item) {
		return $item['type'] . ' ' . $item['id'];
	}, $items);
}

// Each item once and by name: a product in two groups, a variant set found by
// itself and by two of its products, one outside the searched group, one a
// field before already added.
function test_catalog_search_large_shop_lists_each_item_once()
{
	$found = catalog_search_large_shop_run(
		array(catalog_search_large_shop_group(5, 'Mug'), catalog_search_large_shop_group(6, 'Outside')),
		array(
			catalog_search_large_shop_product(12, 'Zip', 2, 'browse'),
			catalog_search_large_shop_product(11, 'Apron', 2, 'browse'),
			catalog_search_large_shop_product(11, 'Apron', 3, 'browse'),
			catalog_search_large_shop_product(13, 'Red mug', 5, 'select'),
			catalog_search_large_shop_product(14, 'Lamp', 7, 'select'),
			catalog_search_large_shop_product(15, 'Lamp two', 7, 'select'),
			catalog_search_large_shop_product(16, 'Hidden', 9, 'browse'),
			catalog_search_large_shop_product(17, 'Before', 2, 'browse')),
		array('product_groups' => array('5', '7'), 'products' => array('11', '12', '17')),
		array('product_groups' => array(), 'products' => array('17')));

	pg_assert_same(array('product 11', 'product group 7', 'product group 5', 'product 12'), catalog_search_large_shop_keys($found['items']), 'items');
	pg_assert_same(array('product_groups' => array('5', '7'), 'products' => array('17', '12', '11')), $found['added_items'], 'the plain lists the next field reads');
}

// A translated search lists by its rank, not by name.
function test_catalog_search_large_shop_keeps_the_rank()
{
	$found = catalog_search_large_shop_run(
		array(catalog_search_large_shop_group(5, 'Becher')),
		array(catalog_search_large_shop_product(11, 'Anker', 2, 'browse'), catalog_search_large_shop_product(12, 'Zange', 2, 'browse')),
		array('product_groups' => array('5'), 'products' => array('11', '12')),
		array('product_groups' => array(), 'products' => array()),
		array('product:12' => 0, 'product_group:5' => 1, 'product:11' => 2));

	pg_assert_same(array('product 12', 'product group 5', 'product 11'), catalog_search_large_shop_keys($found['items']), 'by rank');
}

// 30,000 matches: asking by id takes a fraction of a second, walking the two
// lists for each match took over twenty.
function test_catalog_search_large_shop_is_not_square()
{
	$products = array();
	$ids = array();

	for ($i = 1; $i <= 30000; $i++) {
		$products[] = catalog_search_large_shop_product($i, 'SKU-' . $i, 2, 'browse');
		$ids[] = (string) $i;
	}

	$start = microtime(true);
	$found = catalog_search_large_shop_run(array(), $products, array('product_groups' => array(), 'products' => $ids), array('product_groups' => array(), 'products' => array()));
	$took = microtime(true) - $start;

	pg_assert_same(30000, count($found['items']), 'all listed');
	pg_assert_true($took < 5, 'took ' . round($took, 1) . ' s');
}

// The inner groups' items come first, group by group, then the group's own;
// a group outside the searched one gives none.
function test_catalog_search_large_shop_reachable_items_in_order()
{
	$group = function ($id, $parent, $type) {
		return array('id' => (string) $id, 'parent_id' => (string) $parent, 'display_type' => $type);
	};
	$link = function ($product, $in) {
		return array('product_id' => (string) $product, 'product_group_id' => (string) $in);
	};
	$listed = get_catalog_items_that_can_appear_in_search_results('1',
		array($group(4, 3, 'select'), $group(2, 1, 'select'), $group(3, 1, 'browse'), $group(8, 7, 'browse'), $group(5, 3, 'browse'), $group(6, 2, 'browse')),
		array($link(10, 1), $link(11, 3), $link(12, 5), $link(11, 5), $link(13, 2), $link(14, 8), $link(15, 6), $link(12, 1)));

	pg_assert_same(array(2, 4), array_map('intval', $listed['product_groups']), 'select groups');
	pg_assert_same(array('12', '11', '10'), array_values($listed['products']), 'products of browse groups');
}

// 1,500 groups one below the other with 30 products each: the rows are read
// once, not once for each group.
function test_catalog_search_large_shop_many_groups()
{
	$groups = array();
	$links = array();

	for ($i = 1; $i <= 1500; $i++) {
		$groups[] = array('id' => (string) ($i + 1), 'parent_id' => (string) $i, 'display_type' => 'browse');

		for ($k = 0; $k < 30; $k++) {
			$links[] = array('product_id' => (string) ($i * 100 + $k), 'product_group_id' => (string) $i);
		}
	}

	$start = microtime(true);
	$listed = get_catalog_items_that_can_appear_in_search_results('1', $groups, $links);
	$took = microtime(true) - $start;

	pg_assert_same(45000, count($listed['products']), 'products');
	pg_assert_true($took < 1, 'took ' . round($took, 1) . ' s');
}
