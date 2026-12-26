<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what a page's product group covers (pg_product_group_covers()), that
 * the shop's search and the tag cloud read it from there, and how the page
 * form keeps a stored group its list does not offer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

// 1 All > 2 Shoes > 5 Boots, 1 > 3 Hats > 4 Set (variants) > 6 Under the set.
function search_page_group_test_groups()
{
	$groups = array();

	foreach (array(array(1, 0, 'browse'), array(2, 1, 'browse'), array(3, 1, 'browse'), array(4, 3, 'select'), array(5, 2, 'browse'), array(6, 4, 'browse')) as $group) {
		$groups[] = array('id' => (string) $group[0], 'parent_id' => (string) $group[1], 'display_type' => $group[2]);
	}

	return $groups;
}

function test_page_group_covers_what_is_reached_through_browse_groups()
{
	$groups = search_page_group_test_groups();

	foreach (array(
		array(1, array(4), array(1, 2, 3, 5), 'the top group'),
		array('2', array(), array(2, 5), 'a browse group'),
		array(4, array(4), array(6), 'a variant set is covered itself'),
		array(0, array(4), array(1, 2, 3, 5), 'no group is the whole shop'),
	) as $case) {
		$covers = pg_product_group_covers($case[0], $groups);
		sort($covers['browse']);
		pg_assert_same(array('sets' => $case[1], 'browse' => $case[2]), $covers, $case[3]);
	}

	$ring = array(array('id' => 8, 'parent_id' => 9, 'display_type' => 'browse'), array('id' => 9, 'parent_id' => 8, 'display_type' => 'browse'));
	$covers = pg_product_group_covers(8, $ring);
	sort($covers['browse']);
	pg_assert_same(array(8, 9), $covers['browse'], 'a group stored under itself ends the walk');
}

// The variant is found by its set, as on every other page: the set's page is
// where one is chosen.
function test_search_over_a_variant_set_lists_the_set()
{
	$links = array();

	foreach (array(array(10, 4), array(11, 4), array(11, 2), array(12, 6)) as $link) {
		$links[] = array('product_id' => (string) $link[0], 'product_group_id' => (string) $link[1]);
	}

	$listed = get_catalog_items_that_can_appear_in_search_results('4', search_page_group_test_groups(), $links);
	pg_assert_same(array(4), $listed['product_groups'], 'the set');
	pg_assert_same(array('12'), array_map('strval', $listed['products']), 'and what is listed under it, not its variants');

	// A set switched off, off sale or in the bin is not among the rows the
	// search reads.
	$on_sale = array_values(array_filter(search_page_group_test_groups(), function ($group) {
		return $group['id'] !== '4';
	}));
	pg_assert_same(array(), get_catalog_items_that_can_appear_in_search_results('4', $on_sale, array())['product_groups'], 'a set that was not read is not listed');
}

function test_search_and_tag_cloud_ask_the_same_rule()
{
	foreach (array('includes/fn/content.php' => 'get_catalog_items_that_can_appear_in_search_results', 'includes/fn/seo.php' => 'pg_tag_cloud_groups') as $file => $function) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$start = strpos($source, 'function ' . $function . '(');
		pg_assert_contains('pg_product_group_covers(', substr($source, $start, strpos($source, "\n}\n", $start) - $start), $function);
	}

	// What the visitor may not see is taken out after it.
	$search = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	pg_assert_true(strpos($search, 'pg_catalog_open_search_ids($items_that_can_appear_in_search_results)') > strpos($search, '= get_catalog_items_that_can_appear_in_search_results('), 'closed groups and products');
}

function test_page_form_names_a_group_its_list_does_not_offer()
{
	$gone = pg_page_form_group_kept(77, null, false);
	pg_assert_same('77 (deleted)', $gone['label']);
	pg_assert_contains('not there any more', $gone['note']);

	$set = pg_page_form_group_kept(4, array('name' => 'Set <b>', 'display_type' => 'select'), false);
	pg_assert_same('Set <b>', $set['label'], 'escaped where it is printed');
	pg_assert_contains('holds the variants', $set['note']);

	$hidden = pg_page_form_group_kept(6, array('name' => 'Under the set', 'display_type' => 'browse'), true);
	pg_assert_contains('under none of the groups', $hidden['note']);
}

// Every page kind that picks a product group draws it through the one field.
function test_page_form_group_fields_keep_the_stored_group()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

	foreach (array('search_results_product_group_id', 'catalog_product_group_id', 'express_order_quick_add_product_group_id', 'order_form_product_group_id', 'shopping_cart_quick_add_product_group_id') as $name) {
		pg_assert_contains("pg_page_form_group_field('" . $name . "'", $source, $name);
	}

	pg_assert_same(1, substr_count($source, 'get_product_group_options('), 'no list drawn beside it');
}
