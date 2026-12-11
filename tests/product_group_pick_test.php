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
	preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="([^"]*)"/i', $html, $matches);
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
