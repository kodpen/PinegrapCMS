<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for tools/measure_page_cache.php: the addresses it reads from a
 * sitemap and the cause it names for a page that is not kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/measure_page_cache.php');

function test_measure_page_cache_addresses()
{
	pg_assert_same(array('/', '/about', '/event?id=1&x=2'), measure_page_cache_addresses(
		'<urlset><url><loc>http://127.0.0.1:8000</loc></url><url><loc>https://a.example/about</loc></url>'
		. '<url><loc>https://a.example/about</loc></url><url><loc>https://a.example/event?id=1&amp;x=2</loc></url></urlset>'));
	pg_assert_same(array(), measure_page_cache_addresses(''));
}

function test_measure_page_cache_cause()
{
	$form = function ($action) {
		return '<form class="x" action="' . $action . '" method="post"><input type="hidden" name="token" value="a"></form>';
	};

	pg_assert_same('custom_form.php', measure_page_cache_cause('/about', $form('/pinegrap/custom_form.php') . $form('/pinegrap/custom_form.php')));
	pg_assert_same('catalog_detail.php + custom_form.php', measure_page_cache_cause('/shop', $form('/pinegrap/custom_form.php') . $form('/pinegrap/catalog_detail.php')));
	pg_assert_same('(the page itself)', measure_page_cache_cause('/login', $form('')));
	pg_assert_same('query', measure_page_cache_cause('/event?id=1', $form('/pinegrap/custom_form.php')));
	pg_assert_same('custom_form.php', measure_page_cache_cause('/article?r=AB12', $form('/pinegrap/custom_form.php')));
	pg_assert_same('other', measure_page_cache_cause('/calendar', '<form action="/search"><input name="q"></form>'));
}
