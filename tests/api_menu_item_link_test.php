<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests which link a menu item's update keeps (api_menu_item_link_kept(),
 * includes/api/resources/menus.php): the url an item linked to a page answers
 * is that page's address, and sent back it must not cut the item from it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/menus.php');

function test_api_menu_item_keeps_the_page_whose_address_is_sent_back()
{
	$item = array('link_page_id' => '12', 'link_url' => '');
	$url = 'https://example.com/about%20us';

	pg_assert_true(api_menu_item_link_kept(array('url' => $url), $item, $url), 'the address alone');
	pg_assert_true(api_menu_item_link_kept(array('url' => $url, 'page_id' => 12), $item, $url), 'the whole answer');
	pg_assert_true(api_menu_item_link_kept(array('page_id' => 12), $item, $url), 'the page alone');
	pg_assert_true(api_menu_item_link_kept(array('page_id' => 12), $item, null), 'a page that is gone');
	pg_assert_false(api_menu_item_link_kept(array('url' => $url, 'page_id' => 0), $item, $url), 'page_id 0 beside it asks for the fixed address');
	pg_assert_false(api_menu_item_link_kept(array('url' => 'https://example.com/'), $item, $url), 'another address');
	pg_assert_false(api_menu_item_link_kept(array('url' => 'https://example.com/', 'page_id' => 12), $item, $url), 'another address beside its page');
	pg_assert_false(api_menu_item_link_kept(array('page_id' => 13), $item, $url), 'another page');
	pg_assert_false(api_menu_item_link_kept(array('url' => ''), $item, $url), 'an empty address');
	pg_assert_false(api_menu_item_link_kept(array('url' => '', 'page_id' => 12), $item, $url), 'an empty address beside its page');
	pg_assert_false(api_menu_item_link_kept(array('name' => 'x'), $item, $url), 'no link sent');
}

function test_api_menu_item_keeps_the_address_it_answers()
{
	$item = array('link_page_id' => '0', 'link_url' => 'about-us');

	pg_assert_true(api_menu_item_link_kept(array('url' => '/about-us'), $item, '/about-us'), 'answered whole, stored without its start');
	pg_assert_true(api_menu_item_link_kept(array('url' => '/about-us', 'page_id' => 0), $item, '/about-us'), 'with no page beside it');
	pg_assert_false(api_menu_item_link_kept(array('page_id' => 0), $item, '/about-us'), 'no page alone');
}

// The update hands its item over; a new item has no link to keep.
function test_api_menu_item_update_compares_with_the_item()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/menus.php');

	pg_assert_contains('api_menu_item_link_in($params, $item)', $source);
}
