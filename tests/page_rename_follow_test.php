<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what names a page by its name when the page is renamed
 * (includes/fn/rename_follow.php): the system widgets' settings, the
 * promoted results of the site search and the addresses typed for the cookie
 * policy and a page's canonical link take the new name, and every rename of
 * a page asks for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/rename_follow.php');

function test_page_rename_follow_widget_settings_take_the_new_name()
{
	$cloud = '{"regionType":"tag_cloud","search_page_name":"arama","note":"ı/ş"}';

	pg_assert_same('{"regionType":"tag_cloud","search_page_name":"site-arama","note":"ı/ş"}', pg_rename_widget_settings($cloud, 'arama', 'site-arama'), 'the tag cloud keeps its search page');
	pg_assert_contains('"catalog_listing_page_name":"shop"', pg_rename_widget_settings('{"catalog_listing_page_name":"Store"}', 'store', 'shop'), 'a name is found without case');
	pg_assert_contains('"source_page":"news"', pg_rename_widget_settings('{"source_page":"blog"}', 'blog', 'news'), 'the older source page');
	pg_assert_contains('"search_page_name":"Arama"', pg_rename_widget_settings($cloud, 'arama', 'Arama'), 'capitals only');
}

function test_page_rename_follow_leaves_other_settings()
{
	pg_assert_same(null, pg_rename_widget_settings('{"search_page_name":"arama-2"}', 'arama', 'yeni'), 'a longer name is another page');
	pg_assert_same(null, pg_rename_widget_settings('{"title":"arama"}', 'arama', 'yeni'), 'a text that reads like the name');
	pg_assert_same(null, pg_rename_widget_settings('{"search_page_name":["arama"]}', 'arama', 'yeni'), 'not a name');
	pg_assert_same(null, pg_rename_widget_settings('{"search_page_name":""}', '', 'yeni'), 'no name');
	pg_assert_same(null, pg_rename_widget_settings('broken', 'arama', 'yeni'), 'unreadable settings stay as they are');
}

function test_page_rename_follow_promoted_results()
{
	$entry = function ($url) {
		return json_encode(array(array('terms' => array('iade'), 'url' => $url, 'title' => 'İade')), JSON_UNESCAPED_UNICODE);
	};

	pg_assert_same($entry('iade-kosullari'), pg_rename_promoted_results($entry('iade'), 'iade', 'iade-kosullari'), 'the page');
	pg_assert_same($entry('shop/kahve?a=1#b'), pg_rename_promoted_results($entry('urunler/kahve?a=1#b'), 'urunler', 'shop'), 'an address below it');
	pg_assert_same($entry('iade#ucret'), pg_rename_promoted_results($entry('geri#ucret'), 'geri', 'iade'), 'an anchor on it');
	pg_assert_same(null, pg_rename_promoted_results($entry('kargo/iade'), 'iade', 'yeni'), 'a record of another page');
	pg_assert_same(null, pg_rename_promoted_results('', 'iade', 'yeni'), 'no promoted results');
}

// The redirect's own columns may be missing and the box may be off: the
// settings follow either way.
function test_page_rename_follow_every_rename_asks_for_it()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/short_link_redirects.php');
	$start = strpos($source, 'function pg_short_link_page_renamed(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);
	$follow = strpos($body, 'pg_page_rename_follow($old_name, $new_name)');

	pg_assert_true($follow !== false, 'the rename carries the settings');
	pg_assert_true($follow < strpos($body, "return \$out"), 'before the first way out');
}

// The Cookie Policy Address and a page's Canonical Address: a path of this
// site or its full address.
function test_page_rename_follow_stored_addresses()
{
	$follow = function ($address, $bases = array('/')) {
		return pg_rename_stored_address($address, 'gizlilik', 'çerez politikası', $bases, 'example.com');
	};

	pg_assert_same('/%C3%A7erez%20politikas%C4%B1', $follow('/gizlilik'), 'a path');
	pg_assert_same('/%C3%A7erez%20politikas%C4%B1?a=1#b', $follow('/Gizlilik?a=1#b'), 'what follows the name stays');
	pg_assert_same('https://Example.com/%C3%A7erez%20politikas%C4%B1/kayit', $follow('https://Example.com/gizlilik/kayit'), 'the full address of this site');
	pg_assert_same('/site/%C3%A7erez%20politikas%C4%B1', $follow('/site/gizlilik', array('/site/')), 'a site in a folder');
	pg_assert_same('/%C3%A7erez%20politikas%C4%B1', $follow('/gizlilik', array('/site/', '/')), 'a path without the folder, where that is taken');

	pg_assert_same(null, $follow('https://other.example.com/gizlilik'), 'another site');
	pg_assert_same(null, $follow('//example.com/gizlilik'), 'no scheme: not an address these settings take');
	pg_assert_same(null, $follow('/gizlilik', array('/site/')), 'outside the site\'s folder');
	pg_assert_same(null, $follow('/kurumsal/gizlilik'), 'a record of another page');
	pg_assert_same(null, $follow('/gizlilik-2'), 'a longer name');
	pg_assert_same(null, $follow(''), 'no address');
	pg_assert_same('/Gizlilik', pg_rename_stored_address('/gizlilik', 'gizlilik', 'Gizlilik', array('/'), 'example.com'), 'capitals only');
}
