<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalog listing widget's sort clause
 * (pg_catalog_listing_sort_sql() in includes/fn/widgets_catalog.php): while
 * a search or filter spans the whole group subtree, a product can join
 * several group rows, so its catalog position is the lowest sort order of
 * them, never one row picked by the server.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Browsing one group: one group row per product, read as it is.
function test_catalog_listing_sort_direct_group_reads_the_row()
{
	pg_assert_same(
		array('sql' => 'xref.sort_order ASC', 'xref' => true),
		pg_catalog_listing_sort_sql('sort_order', 'ASC', 12, false));
}

// Searching or filtering under a group: the rows of every subgroup joined,
// so the order is the product's lowest sort order among them.
function test_catalog_listing_sort_subtree_takes_the_lowest_row()
{
	pg_assert_same(
		array('sql' => 'MIN(xref.sort_order) DESC', 'xref' => true),
		pg_catalog_listing_sort_sql('sort_order', 'DESC', 12, true));
}

// No group: catalog order has no meaning, the product id keeps it stable.
function test_catalog_listing_sort_without_group_falls_back_to_id()
{
	pg_assert_same(
		array('sql' => 'products.id ASC', 'xref' => false),
		pg_catalog_listing_sort_sql('sort_order', 'ASC', 0, true));
}

// The product's own columns, and an unknown field.
function test_catalog_listing_sort_product_columns()
{
	pg_assert_same(array('sql' => 'products.short_description DESC', 'xref' => false), pg_catalog_listing_sort_sql('name', 'DESC', 12, true));
	pg_assert_same(array('sql' => 'products.price ASC', 'xref' => false), pg_catalog_listing_sort_sql('price', 'ASC', 0, false));
	pg_assert_same(array('sql' => 'products.id DESC', 'xref' => false), pg_catalog_listing_sort_sql('created_at', 'DESC', 12, false));
	pg_assert_same(array('sql' => 'products.id DESC', 'xref' => false), pg_catalog_listing_sort_sql('id', 'DESC', 12, true));
	pg_assert_same(null, pg_catalog_listing_sort_sql('', 'ASC', 12, true));
	pg_assert_same(null, pg_catalog_listing_sort_sql('weight', 'ASC', 12, true));
}

// A direction other than ASC or DESC is never written into the query.
function test_catalog_listing_sort_direction_is_whitelisted()
{
	pg_assert_same(array('sql' => 'products.price ASC', 'xref' => false), pg_catalog_listing_sort_sql('price', 'asc', 0, false));
	pg_assert_same(array('sql' => 'products.price DESC', 'xref' => false), pg_catalog_listing_sort_sql('price', 'ASC; DROP', 0, false));
}

// The feed and the structured data keep the page's order; "Date added" was
// unknown to them and fell back to the group's order.
function test_catalog_listing_sort_of_the_feed()
{
	pg_assert_same('products.id ASC', _pg_catalog_rss_order_sql('created_at', 'ASC', true), 'date added, in a group');
	pg_assert_same('products.id DESC', _pg_catalog_rss_order_sql('created_at', 'DESC', false), 'date added, every product');
	pg_assert_same('products.id DESC', _pg_catalog_rss_order_sql('id', 'DESC', true), 'by id');
	pg_assert_same('products.id DESC', _pg_catalog_rss_order_sql('newest', 'DESC', true), 'the visitor\'s name of it');
	pg_assert_same('products.price ASC, products.id DESC', _pg_catalog_rss_order_sql('price', 'ASC', true), 'price');
	pg_assert_same('_pg_sort ASC, products.id DESC', _pg_catalog_rss_order_sql('sort_order', 'ASC', true), 'the group\'s order');
	pg_assert_same('products.id DESC', _pg_catalog_rss_order_sql('sort_order', 'ASC', false), 'no group');
}

// During an offer the cards show the offer's price, so sorting and the price
// filter read that one: at list prices a bag sold at 47.50 stood after one at
// 85.00, and "at most 50" left it out.
function test_catalog_listing_price_sql_reads_the_price_shown()
{
	pg_assert_same('products.price', pg_catalog_listing_price_sql(array()), 'no offer');

	$sql = pg_catalog_listing_price_sql(array(12 => 4750, '15' => 1500.4, 'x' => 3));
	pg_assert_same('(CASE products.id WHEN 12 THEN 4750 WHEN 15 THEN 1500 ELSE products.price END)', $sql);
	pg_assert_same(array('sql' => $sql . ' ASC', 'xref' => false), pg_catalog_listing_sort_sql('price', 'ASC', 12, false, $sql));
	pg_assert_same($sql . ' DESC, products.id DESC', _pg_catalog_rss_order_sql('price', 'DESC', true, $sql), 'the feed');
}
