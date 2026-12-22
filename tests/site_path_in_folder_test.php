<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses a site in a subfolder of its domain writes from
 * what its owner typed: pg_site_path_in_folder() (includes/fn/link_resolve.php)
 * and the settings that go through it (the cookie policy address, a promoted
 * search result, a push message's link).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_site_path_in_folder_puts_the_folder_once()
{
	pg_assert_same('/magaza/privacy', pg_site_path_in_folder('/privacy', '/magaza/'), 'a path without the folder');
	pg_assert_same('/magaza/', pg_site_path_in_folder('/', '/magaza/'), 'the home page');
	pg_assert_same('/magaza/magazalar', pg_site_path_in_folder('/magazalar', '/magaza/'), 'a longer first segment is no folder');
	pg_assert_same('/a/b/x?y=1#z', pg_site_path_in_folder('/x?y=1#z', '/a/b/'), 'two folders deep');

	foreach (array('/magaza/privacy', '/magaza', '/magaza/', '/magaza?x=1', '/magaza#x', 'https://example.com/privacy', '//example.com/x', 'privacy', '#cookies', '') as $kept) {
		pg_assert_same($kept, pg_site_path_in_folder($kept, '/magaza/'), var_export($kept, true) . ' stays');
	}

	pg_assert_same('/privacy', pg_site_path_in_folder('/privacy', '/'), 'a site at the root');
	pg_assert_same('/privacy', pg_site_path_in_folder('/privacy', ''), 'no base path');
}

function test_site_path_in_folder_search_promoted()
{
	$urls = array_column(pg_search_promoted_parse("a => /magaza/iade\nb => /iade\nc => magaza/iade\nd => /magazalar\ne => /magaza/", '/magaza/'), 'url');

	pg_assert_same(array('iade', 'iade', 'magaza/iade', 'magazalar'), $urls, 'the folder typed in front is dropped, a name without a slash is below the site');
	pg_assert_same(array('e => /magaza/'), pg_search_promoted_rejected("e => /magaza/\nb => /magaza/iade", '/magaza/'), 'the bare folder is no result, and the save names the line');
	pg_assert_same(array('magaza/iade'), array_column(pg_search_promoted_parse('a => /magaza/iade', '/'), 'url'), 'a site at the root keeps it');
}

function test_site_path_in_folder_push_message_link()
{
	$url = function ($typed, $base = '/magaza/') {
		$message = pg_site_push_message_check(array('title' => 'x', 'url' => $typed), array('shop.test'), $base);

		return is_array($message) ? $message['url'] : $message;
	};

	pg_assert_same('/magaza/yeni', $url('/yeni'), 'a path without the folder');
	pg_assert_same('/magaza/yeni', $url('/magaza/yeni'), 'the picker\'s path');
	pg_assert_same('/magaza/yeni', $url('https://shop.test/magaza/yeni'), 'a full address');
	pg_assert_same('/magaza/', $url(''), 'empty is the home page');
	pg_assert_same('url', $url('//evil.test/a'), 'another host is still refused');
	pg_assert_same('/yeni', $url('/yeni', '/'), 'a site at the root');
}

function test_site_path_in_folder_page_links_whole()
{
	$page = '<head><title>x</title></head><a href="shop">1</a><a class="b" href=\'./shop?a=$1\'>2</a><a href="/magaza/shop">3</a><a href="../other">4</a>'
		. '<a href="tel:+90">5</a><a href="mailto:a@b.c">6</a><a href="//cdn.test/x">7</a><a href="https://a.test/">8</a><a href="#top">9</a><a href="">10</a>';

	pg_assert_same('<head>' . "\n" . '<base href="http://a.test/magaza/" /><title>x</title></head>'
		. '<a href="http://a.test/magaza/shop">1</a><a class="b" href=\'http://a.test/magaza/shop?a=$1\'>2</a><a href="http://a.test/magaza/shop">3</a><a href="http://a.test/other">4</a>'
		. '<a href="tel:+90">5</a><a href="mailto:a@b.c">6</a><a href="//cdn.test/x">7</a><a href="https://a.test/">8</a><a href="#top">9</a><a href="">10</a>',
		pg_page_links_whole($page, 'http://a.test', '/magaza/'), 'a site in a folder');

	pg_assert_same('<head>' . "\n" . '<base href="http://a.test/" /></head><a href="http://a.test/shop">1</a><a href="http://a.test/x">2</a>',
		pg_page_links_whole('<head></head><a href="shop">1</a><a href="/x">2</a>', 'http://a.test', '/'), 'a site at the root');

	$own = '<head><base href="https://b.test/"></head><a href="tel:1">1</a>';
	pg_assert_same($own, pg_page_links_whole($own, 'http://a.test', '/magaza/'), 'a base tag of the page\'s own stays the only one');
}

function test_site_path_in_folder_cookie_policy()
{
	$code = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');

	pg_assert_true(strpos($code, "pg_site_path_in_folder(trim((string) COOKIE_CONSENT_POLICY_URL), defined('PATH') ? PATH : '/')") !== false, 'the notice links inside the site\'s folder');
}
