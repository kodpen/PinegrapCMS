<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Products to Include" card of Create and Edit Product Group
 * (includes/forms/product_group_form.php): the card adds no posted field
 * of its own, so the set of names the form posts stays the rows' own
 * (products[], sort_order_product_N, sort_order_product_group_N).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

/**
 * The posted names in markup: every name="…" of an input, select or
 * textarea that has one.
 */
function pg_test_product_group_pick_names($html)
{
	preg_match_all('/<(?:input|select|textarea)\b[^>]*\sname="([^"]*)"/i', $html, $matches);
	$names = array_values(array_unique($matches[1]));
	sort($names);

	return $names;
}

function pg_test_product_group_pick_rows()
{
	return pg_product_group_form_row(array('id' => 7, 'type' => 'product', 'name' => 'Shirt', 'enabled' => 1, 'short_description' => 'Blue', 'price' => 12.5, 'sort_order' => '3'), true, '')
		. pg_product_group_form_row(array('id' => 9, 'type' => 'product', 'name' => 'Cap', 'enabled' => 0, 'short_description' => '', 'price' => 4, 'sort_order' => ''), false, '')
		. pg_product_group_form_row(array('id' => 4, 'type' => 'product_group', 'name' => 'Summer', 'enabled' => 1, 'short_description' => '', 'price' => '', 'sort_order' => '1'), true, '');
}

function test_product_group_pick_card_posts_the_rows_names_only()
{
	$rows = pg_test_product_group_pick_rows();
	$html = pg_product_group_form_products_card(array(
		'table_id' => 'add_product_group_products_table',
		'title' => 'Products to Include',
		'card_class' => '',
		'image_header' => '',
		'rows' => $rows,
		'total_unselected' => 300,
		'loaded' => 50,
		'product_group_id' => 0));

	pg_assert_same(array('products[]', 'sort_order_product_7', 'sort_order_product_9', 'sort_order_product_group_4'), pg_test_product_group_pick_names($rows), 'the rows post what they did');
	pg_assert_same(pg_test_product_group_pick_names($rows), pg_test_product_group_pick_names($html), 'the card adds no posted field');
}

function test_product_group_pick_card_draws_search_and_chosen()
{
	$html = pg_product_group_form_products_card(array(
		'table_id' => 'product_group_products_table',
		'title' => 'Products',
		'card_class' => ' edit_products',
		'image_header' => '',
		'rows' => pg_test_product_group_pick_rows(),
		'total_unselected' => 0,
		'loaded' => 0,
		'product_group_id' => 12));

	pg_assert_contains('<input type="search" id="product_group_products_table_search"', $html, 'a search box named by the table');
	pg_assert_contains('aria-controls="product_group_products_table"', $html, 'the search names the table it filters');
	pg_assert_contains('data-pg-group-pick-view="all"', $html, 'All');
	pg_assert_contains('data-pg-group-pick-view="chosen"', $html, 'Chosen with its count');
	pg_assert_contains('data-pg-group-pick-tags hidden', $html, 'the chosen tags, drawn by the script');
	pg_assert_contains('role="status" aria-live="polite"', $html, 'what a search found is announced');
	pg_assert_contains('if (event.key === "Enter") {', $html, 'Enter in the search never submits the form');
	pg_assert_contains('var moreToLoad = false;', $html, 'nothing left to load: no server search');
	pg_assert_contains('data-name="Shirt"', pg_test_product_group_pick_rows(), 'a tick box carries the name its tag shows');
	pg_assert_false(strpos($html, 'id="btn_load_more_products"') !== false, 'no Load More when everything is shown');
}

function test_product_group_pick_search_sql()
{
	pg_assert_same('', pg_product_group_form_search_sql(''), 'nothing typed');
	pg_assert_same('', pg_product_group_form_search_sql('   '), 'only spaces');
	pg_assert_same('', pg_product_group_form_search_sql(array('x')), 'not a string');

	$sql = pg_product_group_form_search_sql(' 50%_off ');
	pg_assert_contains("name LIKE '%50\\\\%\\\\_off%'", $sql, '% and _ are plain text, the spaces trimmed');
	pg_assert_false(strpos($sql, 'short_description') !== false, 'the name only, as the help line says');
	pg_assert_same(0, strpos($sql, ' AND name LIKE '), 'a condition added to the others');
	pg_assert_true(strlen(pg_product_group_form_search_sql(str_repeat('a', 300))) < 300, 'at most 100 characters are read');
}

function test_product_group_pick_server_search()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/commerce.php');
	$fn = substr($src, strpos($src, 'function pg_panel_get_unselected_products('));

	pg_assert_contains("\$search_sql = pg_product_group_form_search_sql(\$request['q'] ?? '');", $fn, 'the action reads the search');
	pg_assert_contains('$exclude_sql .= $search_sql;', $fn, 'in the list query and its count');
}
