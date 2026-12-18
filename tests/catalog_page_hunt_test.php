<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the legacy Catalog page (get_catalog.php, catalog_detail.php):
 * the product items of a browsed product group carry their selection type,
 * so a donation prints no price in either layout; the featured and new items
 * table and an unknown product group read no unassigned value; an oversold
 * product cannot be added from the product page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function catalog_page_hunt_test_row()
{
	return array(
		'id' => '7',
		'name' => 'gift',
		'sort_order' => '3',
		'short_description' => 'Gift',
		'full_description' => '<p>Long</p>',
		'keywords' => 'a, b',
		'image_name' => 'gift.jpg',
		'price' => '0',
		'selection_type' => 'donation',
		'inventory' => '0',
		'inventory_quantity' => '0',
	);
}

function test_catalog_browse_product_item_keeps_selection_type()
{
	$item = pg_catalog_browse_product_item(catalog_page_hunt_test_row(), false);

	pg_assert_same('donation', $item['selection_type']);
	pg_assert_same('product', $item['type']);
	pg_assert_same('7', $item['id']);
	pg_assert_same('0', $item['price']);
	pg_assert_false(array_key_exists('full_description', $item));
}

function test_catalog_browse_product_item_custom_layout_keys()
{
	$item = pg_catalog_browse_product_item(catalog_page_hunt_test_row(), true);

	pg_assert_same(
		array('id', 'name', 'sort_order', 'short_description', 'full_description', 'keywords', 'image_name', 'price', 'selection_type', 'inventory', 'inventory_quantity', 'type'),
		array_keys($item)
	);
	pg_assert_same('<p>Long</p>', $item['full_description']);
}

function test_catalog_browse_product_item_missing_column_is_empty()
{
	$item = pg_catalog_browse_product_item(array('id' => '9'), false);

	pg_assert_same('', $item['selection_type']);
	pg_assert_same('9', $item['id']);
}

function catalog_page_hunt_test_source($file)
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_catalog_page_both_layouts_build_items_with_helper()
{
	$source = catalog_page_hunt_test_source('get_catalog.php');

	pg_assert_same(2, substr_count($source, 'pg_catalog_browse_product_item($row'));
}

function test_catalog_page_mobile_featured_table_width_is_set()
{
	$source = catalog_page_hunt_test_source('get_catalog.php');

	pg_assert_false(strpos($source, '$output_new_cell_width') !== false);
	pg_assert_true(strpos($source, "\$output_desktop_cell_width = '';") !== false);
}

function test_catalog_page_unknown_group_reads_no_null_row()
{
	$source = catalog_page_hunt_test_source('get_catalog.php');
	$start = strpos($source, '$product_group_address_name = mb_substr(');
	$section = substr($source, $start, 600);

	pg_assert_true(strpos($section, 'is_array($row)') !== false);
}

function test_catalog_detail_oversold_product_is_unavailable()
{
	$source = catalog_page_hunt_test_source('catalog_detail.php');

	pg_assert_true(strpos($source, '((int) $inventory_quantity <= 0)') !== false);
	pg_assert_false(strpos($source, '($inventory_quantity == 0)') !== false);
}
