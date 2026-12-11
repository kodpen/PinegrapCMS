<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where GET /short-links says a link leads (api_short_link_target()):
 * a link whose page or file was deleted leads nowhere, as router.php answers
 * its address (pg_short_link_destination_gone()), not to the home page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/short_links.php');
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function test_api_short_link_target_destination()
{
	$origin = 'https://example.com';

	pg_assert_same('https://example.com/about', api_short_link_target(array('destination_type' => 'page', 'page_id' => 4, 'page_name' => 'about'), $origin, '/'), 'a page');
	pg_assert_same('https://example.com/shop/red-shoe', api_short_link_target(array('destination_type' => 'product', 'page_id' => 5, 'page_name' => 'shop', 'product_address_name' => 'red-shoe'), $origin, '/'), 'a product on its catalog page');
	pg_assert_same('https://example.com/handbook.pdf', api_short_link_target(array('destination_type' => 'file', 'file_id' => 9, 'file_name' => 'handbook.pdf'), $origin, '/'), 'a file');
	pg_assert_same('https://other.example/x', api_short_link_target(array('destination_type' => 'url', 'url' => 'https://other.example/x'), $origin, '/'), 'a full address as it is');
	pg_assert_same('https://example.com/new', api_short_link_target(array('destination_type' => 'url', 'url' => '/new'), $origin, '/sub/'), 'a path from the host root');
	pg_assert_same('https://example.com/sub/new', api_short_link_target(array('destination_type' => 'url', 'url' => 'new'), $origin, '/sub/'), 'a path below the site');

	// The page was deleted and the link left behind: the router answers 404.
	pg_assert_same(null, api_short_link_target(array('destination_type' => 'page', 'page_id' => 4, 'page_name' => null), $origin, '/'), 'a deleted page is not the home page');
	pg_assert_same(null, api_short_link_target(array('destination_type' => 'product_group', 'page_id' => 4, 'page_name' => null, 'product_group_address_name' => 'shoes'), $origin, '/'), 'a deleted catalog page leads nowhere');
	pg_assert_same(null, api_short_link_target(array('destination_type' => 'file', 'file_id' => 9, 'file_name' => null), $origin, '/'), 'a deleted file');

}
