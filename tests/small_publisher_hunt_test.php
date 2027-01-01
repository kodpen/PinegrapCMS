<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a publisher's titles say of themselves outside the shop's
 * own pages: the book's number in the Product block and the catalog pages'
 * feeds.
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

// An ISBN is stored as it is printed, with its dashes; a search engine and a
// shopping service read digits only, and the ten-digit one as its 978 number.
function test_publisher_page_feed_gives_the_isbn_as_digits()
{
	$item = function ($gtin) {
		return _pg_build_product_rss_item(array('id' => 7, 'name' => 'BOOK', 'title' => 'Book', 'price' => 1000, 'selection_type' => 'checkbox',
			'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0', 'gtin' => $gtin), 'https://example.com/book');
	};

	pg_assert_contains('<g:gtin>9783161484100</g:gtin>', $item('978-3-16-148410-0'), 'dashes');
	pg_assert_contains('<g:gtin>9783161484100</g:gtin>', $item(' 3-16-148410-X '), 'the ten-digit number');
	pg_assert_contains('<g:gtin>9783161484100</g:gtin>', $item('9783161484100'), 'digits stay');
	pg_assert_true(strpos($item('978-3-16-148410-1'), 'g:gtin') === false, 'a number with a wrong check digit names no book');
}

function test_publisher_every_product_block_and_feed_reads_the_number_as_the_shopping_feed()
{
	$root = dirname(__DIR__) . '/pinegrap/';

	pg_assert_contains("pg_product_feed_gtin(", pg_test_function_source('_pg_build_product_jsonld'), 'the product page\'s block');
	pg_assert_contains("\$jsonld_gtin = pg_product_feed_gtin(\$item['gtin'])", pg_test_read_source($root . 'get_page_content.php'), 'the classic page\'s block');
	pg_assert_contains("\$product_gtin = pg_product_feed_gtin(\$product['gtin'])", pg_test_read_source($root . 'get_page.php'), 'the classic page\'s feed');
}
