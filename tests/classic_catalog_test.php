<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/classic_catalog.php: the products of a group whose
 * name and price are the same are told apart in a drop-down, and a variant
 * set with every variant off sale answers as a product off sale does, on the
 * classic product page and shop page, and is left out of the shop page's
 * lists and the sitemap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
}

function classic_catalog_test_ready()
{
	$ready = function_exists('pg_catalog_distinct_labels');
	pg_assert_true($ready, 'includes/fn/classic_catalog.php exists');

	return $ready;
}

function test_classic_catalog_same_labels_get_the_sku()
{
	if (!classic_catalog_test_ready()) {
		return;
	}

	pg_assert_same(
		array(5 => 'TEE-S - Tee ($10)', 7 => 'Cap ($10)', 6 => 'TEE-M - Tee ($10)'),
		pg_catalog_distinct_labels(
			array(5 => 'Tee ($10)', 7 => 'Cap ($10)', 6 => 'Tee ($10)'),
			array(5 => 'TEE-S', 7 => 'CAP', 6 => 'TEE-M')),
		'both stay, in their order');

	$unique = array(1 => 'Tee ($10)', 2 => 'Tee ($12)', 3 => 'Tee ($10) - Sold out');
	pg_assert_same($unique, pg_catalog_distinct_labels($unique, array(1 => 'A', 2 => 'B', 3 => 'C')), 'unique lines stay as they are');
	pg_assert_same(array(), pg_catalog_distinct_labels(array(), array()), 'no product');
}

function test_classic_catalog_labels_a_browser_draws_the_same()
{
	if (!classic_catalog_test_ready()) {
		return;
	}

	pg_assert_same(
		array(1 => 'A - Tee  ($10)', 2 => 'B - Tee ($10)'),
		pg_catalog_distinct_labels(array(1 => 'Tee  ($10)', 2 => 'Tee ($10)'), array(1 => 'A', 2 => 'B')),
		'a second space is not seen');
}

function test_classic_catalog_labels_without_a_telling_sku()
{
	if (!classic_catalog_test_ready()) {
		return;
	}

	pg_assert_same(
		array(1 => 'A - Tee ($10) #1', 2 => 'A - Tee ($10) #2'),
		pg_catalog_distinct_labels(array(1 => 'Tee ($10)', 2 => 'Tee ($10)'), array(1 => 'A', 2 => 'A')),
		'one SKU twice');
	pg_assert_same(
		array(1 => 'Tee ($10) #1', 2 => 'Tee ($10) #2'),
		pg_catalog_distinct_labels(array(1 => 'Tee ($10)', 2 => 'Tee ($10)'), array(1 => '', 2 => ' ')),
		'no SKU');
	pg_assert_same(
		array(1 => 'Tee ($10)', 2 => 'B - Tee ($10)'),
		pg_catalog_distinct_labels(array(1 => 'Tee ($10)', 2 => 'Tee ($10)'), array(1 => 'Tee', 2 => 'B')),
		'a product shown by its SKU does not repeat it');

	$labels = pg_catalog_distinct_labels(
		array(1 => 'Tee ($10)', 2 => 'Tee ($10)', 3 => 'A - Tee ($10)'),
		array(1 => 'A', 2 => 'B', 3 => 'C'));
	pg_assert_same(3, count(array_unique($labels)), 'a line that reads like a told apart one');
}

// Every place that fills such a drop-down asks the helper, and none keys the
// options by a label it has not told apart.
function test_classic_catalog_drop_downs_ask_the_helper()
{
	foreach (array('get_catalog_detail.php' => 2, 'get_order_form.php' => 2, 'includes/fn/widgets_order_form.php' => 1) as $file => $count) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, substr_count($source, 'pg_catalog_distinct_labels('), $file);
	}
}

function test_classic_catalog_set_off_sale_answers_like_a_product()
{
	$detail = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');
	pg_assert_same(1, preg_match('/if \(!\$item\[\'enabled\'\] \|\| \(\(\$item\[\'type\'\] == \'product group\'\) && pg_catalog_set_off_sale\(\$item\[\'id\'\]\)\)\) \{\s*return pg_catalog_gone_answer_html\(\$form, error\(lang\(\'This product is not on sale at the moment\.\'\), 410\)\)/', $detail), 'the product page');

	$shop = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog.php');
	pg_assert_same(2, preg_match_all('/pg_catalog_set_off_sale\(\$current_product_group_id, true\)\) \{\s*return error\(lang\(\'This product is not on sale at the moment\.\'\), 410\) \. pg_catalog_item_gone_link_html\(pg_wishlist_widget_shop_url\(0\)\);/', $shop), 'the shop page, both layouts');
	pg_assert_same(1, substr_count($shop, 'pg_catalog_set_on_sale_sql()'), 'featured and new items');
	pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog_pages.php'), 'pg_catalog_set_on_sale_sql()'), 'the browse list of both layouts');
}

function test_classic_catalog_sitemap_leaves_the_set_out()
{
	require_once(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

	$group = function ($id, $type) {
		return array('id' => $id, 'parent_id' => 1, 'display_type' => $type, 'address_name' => 'g' . $id, 'last_modified_timestamp' => 1);
	};
	$groups = array($group(2, 'select'), $group(3, 'select'), $group(4, 'browse'));
	$sold = array(array('product_id' => 9, 'product_group_id' => 2, 'product_address_name' => 'p9', 'product_last_modified_timestamp' => 1));

	pg_assert_same(array('g2', 'g4'), array_column(get_catalog_items_for_sitemap(1, true, $groups, $sold), 'address_name'), 'the set without a variant on sale is left out, the empty browse group stays');
}

// A product that cannot be bought says so without a message of its own too:
// after the full description of the product's own page, and in the lines of a
// group's list. A product on back order can be bought, so only a message the
// owner wrote stands there.
function test_classic_catalog_sold_out_product_says_so_without_a_message()
{
	$detail = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');
	$own = strpos($detail, "\$item['full_description'] .= ' ' . \$item['out_of_stock_message'];");
	$word = strpos($detail, "\$item['full_description'] .= ' <p>' . h(lang('Out of stock')) . '</p>';");
	$edit = strpos($detail, "\$item['full_description'] = add_edit_button_for_images(");

	pg_assert_true($own !== false && $word !== false && $own < $word && $word < $edit, 'the word stands where the message would, before the edit button');
	pg_assert_contains("} elseif (\$item['backorder'] != 1) {", $detail, 'not on back order');
	pg_assert_contains("\$product['out_of_stock_message'] = h(lang('Out of stock'));", $detail, 'the products of a list');
}
