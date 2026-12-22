<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for sitemap.xml and the site search index while the shop or
 * Calendars is switched off (Site Settings > Features): the products, product
 * groups and events, whose pages draw nothing then, are not listed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_sitemap_lists_no_product_while_the_shop_is_off()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

	pg_assert_contains("\$shop_open = (pg_sw_feature_off('catalog_listing') === '');", $source);

	$classic = strpos($source, "case 'catalog':");
	$pages = strpos($source, '$catalog_pages[] = $page;', $classic);
	pg_assert_contains('if ($shop_open)', substr($source, $classic, $pages - $classic), 'classic catalog pages');
	pg_assert_contains("foreach (\$shop_open ? pg_sw_widget_pages('catalog_listing') : array() as \$host)", $source, 'pages with a Catalog widget');
}

function test_sitemap_lists_no_event_while_calendars_is_off()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

	pg_assert_contains("\$calendars_open = (pg_sw_feature_off('calendar_event_view') === '');", $source);

	$classic = strpos($source, "case 'calendar view':");
	$pages = strpos($source, '$calendar_view_pages[] = $page;', $classic);
	pg_assert_contains('if ($calendars_open)', substr($source, $classic, $pages - $classic));
}

function test_search_index_reads_no_event_while_calendars_is_off()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_search_index.php');
	$check = strpos($source, "(pg_sw_feature_off('calendar_event_view') === '')");

	pg_assert_true($check !== false, 'no Calendars feature check');
	pg_assert_true($check < strpos($source, 'FROM calendar_events_calendars_xref'), 'checked before the events are read');
}
