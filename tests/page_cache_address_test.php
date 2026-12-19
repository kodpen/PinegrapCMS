<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address the page cache keeps a page under
 * (pg_page_cache_page_address() in includes/fn/page_cache.php): a case
 * variant of the page's name and a part after it the page ignores share the
 * page's own address, an item a page opens by its name keeps its own, and
 * only a request at the page's own address stores the copy.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The key a request is kept under, from the address the router asked with:
// the uri, the base before the name (PATH or the language path), the name
// the router handed get_page.php, the page's stored name and whether the
// page's item lookup used the part after the name.
function page_cache_address_test_key($uri, $asked, $stored, $item_used, $base = '/')
{
	return pg_page_cache_key(array(
		'scheme' => 'https',
		'forwarded' => '',
		'host' => 'www.example.com',
		'path' => pg_page_cache_page_address($uri, $base, $asked, $stored, $item_used),
		'version' => '2026.11.0',
	));
}

function test_page_cache_address_case_variants_share_one_key()
{
	$key = page_cache_address_test_key('/about', 'about', 'about', false);

	pg_assert_same($key, page_cache_address_test_key('/About', 'About', 'about', false), '/About');
	pg_assert_same($key, page_cache_address_test_key('/ABOUT', 'ABOUT', 'about', false), '/ABOUT');
	pg_assert_same('/about', pg_page_cache_page_address('/About', '/', 'About', 'about', false));

	// The stored spelling wins, whatever the visitor typed.
	pg_assert_same('/About-Us', pg_page_cache_page_address('/about-us', '/', 'about-us', 'About-Us', false));
	pg_assert_same('/About-Us', pg_page_cache_page_address('/About-Us', '/', 'About-Us', 'About-Us', false), 'the own address as it is');
}

function test_page_cache_address_ignored_segment_gives_the_page_key()
{
	$key = page_cache_address_test_key('/about', 'about', 'about', false);

	pg_assert_same($key, page_cache_address_test_key('/about/x', 'about/x', 'about', false), '/about/x');
	pg_assert_same($key, page_cache_address_test_key('/about/x/y', 'about/x/y', 'about', false), '/about/x/y');
	pg_assert_same($key, page_cache_address_test_key('/about/', 'about/', 'about', false), 'a trailing slash');
	pg_assert_same($key, page_cache_address_test_key('/About/x', 'About/x', 'about', false), 'both at once');
}

function test_page_cache_address_item_pages_keep_one_key_per_item()
{
	$red = page_cache_address_test_key('/products/red-shirt', 'products/red-shirt', 'products', true);
	$blue = page_cache_address_test_key('/products/blue-shirt', 'products/blue-shirt', 'products', true);

	pg_assert_true($red !== $blue, 'one copy per item');
	pg_assert_true($red !== page_cache_address_test_key('/products', 'products', 'products', false), 'the item is not the list');
	pg_assert_same('/products/red-shirt', pg_page_cache_page_address('/products/red-shirt', '/', 'products/red-shirt', 'products', true));

	// The page's name still takes its stored spelling; the item stays as asked.
	pg_assert_same($red, page_cache_address_test_key('/Products/red-shirt', 'Products/red-shirt', 'products', true), 'page name case');
	pg_assert_same('/products/Red-Shirt', pg_page_cache_page_address('/PRODUCTS/Red-Shirt', '/', 'PRODUCTS/Red-Shirt', 'products', true));
}

// The stored name is taken as it is: no PHP case folding, which turns İ into
// i with a combining dot and leaves ı alone.
function test_page_cache_address_turkish_stored_spelling()
{
	$own = '/' . rawurlencode('İletişim');

	pg_assert_same($own, pg_page_cache_page_address('/' . rawurlencode('iletişim'), '/', 'iletişim', 'İletişim', false));
	pg_assert_same($own, pg_page_cache_page_address('/' . rawurlencode('İLETİŞİM'), '/', 'İLETİŞİM', 'İletişim', false));
	pg_assert_same($own, pg_page_cache_page_address($own, '/', 'İletişim', 'İletişim', false), 'the own address');
	pg_assert_same('/' . rawurlencode('ılık') . '/' . rawurlencode('çay'),
		pg_page_cache_page_address('/ILIK/' . rawurlencode('çay'), '/', 'ILIK/çay', 'ılık', true), 'dotless ı, an item after it');

	// Sent raw rather than percent-encoded, the own address is still the uri.
	pg_assert_same('/İletişim', pg_page_cache_page_address('/İletişim', '/', 'İletişim', 'İletişim', false), 'raw UTF-8');
}

function test_page_cache_address_query_and_language_as_before()
{
	// The query is carried along; the key leaves it out, as it always has.
	pg_assert_same('/about?x=1', pg_page_cache_page_address('/About?x=1', '/', 'About', 'about', false));
	pg_assert_same(page_cache_address_test_key('/about', 'about', 'about', false),
		page_cache_address_test_key('/About?x=1', 'About', 'about', false), 'query');

	// The language path stays in front of the name and keeps its own key.
	pg_assert_same('/en/about', pg_page_cache_page_address('/en/About', '/en/', 'About', 'about', false));
	pg_assert_true(page_cache_address_test_key('/en/about', 'about', 'about', false, '/en/')
		!== page_cache_address_test_key('/about', 'about', 'about', false), 'language');
	pg_assert_same(page_cache_address_test_key('/en/about', 'about', 'about', false, '/en/'),
		page_cache_address_test_key('/en/ABOUT/x', 'ABOUT/x', 'about', false, '/en/'), 'language, variant');

	// A site under a folder keeps it.
	pg_assert_same('/site/about', pg_page_cache_page_address('/site/About', '/site/', 'About', 'about', false));
}

// What the address cannot tell stays the request's own address, as before:
// the home page, a name the page was not found under (a classic form list
// view draws its item view page), an address outside the base.
function test_page_cache_address_unknown_keeps_the_uri()
{
	pg_assert_same('/', pg_page_cache_page_address('/', '/', '', 'home', false), 'home');
	pg_assert_same('/index.php', pg_page_cache_page_address('/index.php', '/', '', 'home', false), 'index.php');
	pg_assert_same('/Blog/post', pg_page_cache_page_address('/Blog/post', '/', 'Blog/post', '', true), 'no stored name');
	pg_assert_same('/other/About', pg_page_cache_page_address('/other/About', '/site/', 'About', 'about', false), 'outside the base');
}

// Only a request at the page's own address stores the copy: a variant is
// drawn and answered as before, but kept nowhere.
function test_page_cache_store_check_variant()
{
	$store = array('key' => sha1('k'), 'cacheable' => true, 'bot' => false, 'automated' => false, 'bytes' => 5000);

	pg_assert_same('', pg_page_cache_store_check($store + array('own_address' => true)));
	pg_assert_same('', pg_page_cache_store_check($store), 'not told: stored as before');
	pg_assert_same('variant', pg_page_cache_store_check($store + array('own_address' => false)));
	pg_assert_same('no_key', pg_page_cache_store_check(array('key' => '') + $store + array('own_address' => false)), 'no key first');
}
