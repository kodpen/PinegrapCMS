<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Catalog widget on the home page lists its products and select groups
 * under the detail page in sitemap.xml, though not its browse groups
 * (pg_sitemap_widget_catalog_item_target()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_sitemap_widget_catalog_item_target()
{
	$browse = array('type' => 'product_group', 'display_type' => 'browse', 'address_name' => 'Cups');
	$select = array('type' => 'product_group', 'display_type' => 'select', 'address_name' => 'Mugs');
	$product = array('type' => 'product', 'address_name' => 'Mug_1');

	pg_assert_same('listing', pg_sitemap_widget_catalog_item_target($browse, false), 'browse group under its page');
	pg_assert_same('detail', pg_sitemap_widget_catalog_item_target($select, false), 'select group under the detail page');
	pg_assert_same('detail', pg_sitemap_widget_catalog_item_target($product, false), 'product under the detail page');

	pg_assert_same('', pg_sitemap_widget_catalog_item_target($browse, true), 'the home page shows a group only through ?cat=');
	pg_assert_same('detail', pg_sitemap_widget_catalog_item_target($select, true), 'select group of a home page catalog');
	pg_assert_same('detail', pg_sitemap_widget_catalog_item_target($product, true), 'product of a home page catalog');

	pg_assert_same('', pg_sitemap_widget_catalog_item_target(array('type' => 'product', 'address_name' => ''), false), 'no address name');
}

function test_sitemap_widget_catalog_home_host_kept()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

	pg_assert_true(strpos($source, "&& (\$listed_standard_pages[\$host_id]['home'] != 'yes')") === false, 'the home page is no longer left out as a Catalog widget host');
	pg_assert_true(strpos($source, 'pg_sitemap_widget_catalog_item_target(') !== false, 'the widget branch asks the helper');
}

