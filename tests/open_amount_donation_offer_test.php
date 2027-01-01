<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a donation with an open amount before search engines: the
 * catalog feed has no item for it and its Product block no offer, as
 * neither has a price to name; a donation with a suggested price keeps both.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/source_reader.php';

// The feed item: none for the open amount, the price for any other product.
function test_open_amount_donation_has_no_feed_item()
{
	$link = 'https://example.com/product/gift';
	$row = array('id' => 7, 'name' => 'GIFT', 'title' => 'Gift', 'price' => 0, 'selection_type' => 'donation');

	pg_assert_same('', _pg_build_product_rss_item($row, $link), 'open amount');
	pg_assert_contains('<g:price>25.00 ', _pg_build_product_rss_item(array('price' => 2500) + $row, $link), 'suggested price');
	pg_assert_contains('<g:price>0.00 ', _pg_build_product_rss_item(array('selection_type' => 'checkbox') + $row, $link), 'a free product');
}

// The feed and the Product block share one column set: without the type in
// it every row would pass for a product with a price.
function test_open_amount_donation_type_is_read_for_feed_and_product_block()
{
	pg_assert_contains('products.selection_type', _pg_catalog_rss_product_columns());
}

// The Product block: the offer, and the shipping and return facts that ride
// on it, stay inside the one condition.
function test_open_amount_donation_has_no_offer_in_the_product_block()
{
	$src = pg_test_function_source('_pg_build_product_jsonld');
	$start = strpos($src, "    if (!pg_catalog_product_open_amount(\$product)) {\n");
	pg_assert_true($start !== false, 'the condition');

	$end = strpos($src, "\n    }\n", $start);
	$inside = substr($src, $start, $end - $start);
	pg_assert_same(substr_count($src, "\$data['offers']"), substr_count($inside, "\$data['offers']"), 'no offer key is written outside it');
	pg_assert_same(3, substr_count($inside, "\$data['offers']"), 'the offer, handed to its merchant facts, which are added to it');
}
