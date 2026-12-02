<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gallery pictures of a catalog page's ?rss=true feed item
 * (_pg_product_rss_additional_images_xml() in includes/fn/widgets_catalog.php):
 * g:additional_image_link after the item's picture, ten at most, read by
 * the designed and the classic catalog feed alike.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_catalog_feed_additional_images_order_and_repeats()
{
	pg_assert_same(
		'<g:additional_image_link>https://example.com/b.jpg</g:additional_image_link>'
		. '<g:additional_image_link>https://example.com/c%20d.jpg</g:additional_image_link>',
		_pg_product_rss_additional_images_xml('a.jpg', array('b.jpg', 'a.jpg', '', 'c d.jpg', 'b.jpg'), 'https://example.com/'),
		'the gallery in the order given, never the picture itself, each address once'
	);
	pg_assert_same('', _pg_product_rss_additional_images_xml('a.jpg', array(), 'https://example.com/'), 'no gallery, nothing');
	pg_assert_same(
		'<g:additional_image_link>https://example.com/a.jpg</g:additional_image_link>',
		_pg_product_rss_additional_images_xml('', array('a.jpg'), 'https://example.com/'),
		'no picture: the gallery alone'
	);
}

function test_catalog_feed_additional_images_at_most_ten()
{
	$gallery = array();
	for ($i = 1; $i <= 14; $i++) {
		$gallery[] = 'p' . $i . '.jpg';
	}
	$xml = _pg_product_rss_additional_images_xml('main.jpg', $gallery, 'https://example.com/');
	pg_assert_same(10, substr_count($xml, '<g:additional_image_link>'), 'ten at most');
	pg_assert_true(strpos($xml, 'p10.jpg') !== false && strpos($xml, 'p11.jpg') === false, 'the first ten');
}

// Every catalog feed reads the gallery through the same helpers.
function test_catalog_feed_additional_images_in_every_feed()
{
	$designed = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets_catalog.php');
	$classic = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_page.php');
	pg_assert_same(2, substr_count($designed, '_pg_product_rss_galleries(array'), 'list and item feed read the gallery');
	pg_assert_true(strpos($classic, '_pg_product_rss_galleries(') !== false && strpos($classic, '_pg_product_rss_additional_images_xml(') !== false, 'the classic feed too');
}
