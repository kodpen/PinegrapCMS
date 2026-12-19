<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Faults found in the site's RSS feeds (get_page.php ?rss=true and the feed
 * builders of includes/fn/widgets.php and includes/fn/widgets_catalog.php):
 * a designed catalog list's feed while the shop is switched off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _rss_feeds_hunt_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// A catalog list draws nothing while E-commerce is off (pg_sw_feature_off()),
// so it has no feed of its own among the page's lists either.
function test_rss_hunt_catalog_list_feed_needs_the_shop()
{
	$widgets = array(
		array('id' => 30, 'cfg' => array('regionType' => 'catalog_listing', 'product_group_id' => 4)),
		array('id' => 11, 'cfg' => array('regionType' => 'form_list_view')),
	);
	pg_assert_same(array(30, 11), array_column(pg_sw_list_feed_candidates($widgets, array('ecommerce' => true)), 'id'), 'shop on: both lists');
	pg_assert_same(array(11), array_column(pg_sw_list_feed_candidates($widgets, array('ecommerce' => false)), 'id'), 'shop off: the form list alone');
}

// The page's own ?rss=true and the feed link in its head skip a catalog list
// whose feature is off, as the page skips drawing it.
function test_rss_hunt_catalog_list_page_feed_needs_the_shop()
{
	$page = _rss_feeds_hunt_source('get_page.php');
	pg_assert_contains("pg_sw_feature_off('catalog_listing') === '' && (\$_pg_rss_widget = _pg_find_system_widget_on_page(\$page_id, 'catalog_listing'))", $page, 'get_page.php answers no catalog list feed with the shop off');

	$content = _rss_feeds_hunt_source('get_page_content.php');
	pg_assert_contains("(\$_pg_sw_detail_only || pg_sw_feature_off('catalog_listing') !== '') ? null : _pg_find_system_widget_on_page(\$page_id, 'catalog_listing')", $content, 'the head announces no catalog list feed with the shop off');
}

// A catalog feed's page address: the page name and the address segment it
// was asked under, each percent-encoded, so "&" or a space stays one URL
// and the text is escaped once for XML.
function test_rss_hunt_catalog_feed_page_link()
{
	pg_assert_same('https://example.com/shop', _pg_catalog_feed_page_link('https://example.com/', 'shop', 'shop'), 'no segment');
	pg_assert_same('https://example.com/shop/office-chairs', _pg_catalog_feed_page_link('https://example.com/', 'shop', 'shop/office-chairs'), 'a group segment');
	pg_assert_same('https://example.com/shop/a%26b%20c/x', _pg_catalog_feed_page_link('https://example.com/', 'shop', 'shop/a&b c/x'), 'encoded, never escaped twice');
}

// A product page's feed item takes the page's address escaped once: the
// segment was escaped for XML, then escaped again by the item builder.
function test_rss_hunt_catalog_item_link_escaped_once()
{
	$link = _pg_catalog_feed_page_link('https://example.com/', 'product', 'product/a&b');
	$item = _pg_build_product_rss_item(array('id' => 7, 'name' => 'C1', 'title' => 'Chair', 'price' => 1000), $link);
	pg_assert_contains('<link>https://example.com/product/a%26b</link>', $item, 'link escaped once');
	pg_assert_contains('<guid isPermaLink="true">https://example.com/product/a%26b</guid>', $item, 'guid the same');

	$source = _rss_feeds_hunt_source('includes/fn/widgets_catalog.php');
	pg_assert_same(2, substr_count($source, '$channel_link = _pg_catalog_feed_page_link('), 'both catalog feeds build their link so');
}

// Hostile record values keep a form feed item well-formed XML.
function test_rss_hunt_form_item_parses_with_hostile_values()
{
	$item = pg_sw_feed_item_xml(array(
		'title'       => "A &nbsp; <b>bold</b> ]]> \x0B title",
		'link'        => 'https://example.com/post?r=1&x=<2>',
		'guid'        => pg_sw_feed_guid_xml('', 'https://example.com/post', 'A&B'),
		'description' => "Caf\xC3\xA9 &amp; \"quotes\" 'single' \x01",
		'pubDate'     => date('r', 1700000000),
		'categories'  => '<category>' . h('R&D <x>') . '</category>',
		'enclosure'   => pg_sw_feed_pictures_xml(array(array('url' => 'https://example.com/a b&c.jpg', 'length' => 1, 'type' => 'image/jpeg', 'width' => 2, 'height' => 3)), true),
		'creator'     => 'O\'Neil & <Co>',
		'content'     => pg_feed_content_encoded_xml('<p>x ]]> y</p>'),
	), false);
	$xml = pg_feed_xml_clean('<?xml version="1.0" encoding="utf-8" ?><rss version="2.0"' . pg_feed_namespaces_xml('', $item) . '><channel><title>t</title><link>https://example.com/</link><description>d</description>' . $item . '</channel></rss>');
	$previous = libxml_use_internal_errors(true);
	$doc = simplexml_load_string($xml);
	libxml_use_internal_errors($previous);
	pg_assert_true($doc !== false, 'parses');
	pg_assert_same("A &nbsp; <b>bold</b> ]]>  title", (string) $doc->channel->item->title, 'title kept as text');
}
