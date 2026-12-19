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
