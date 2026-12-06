<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * sitemap.xml leaves out a page whose own canonical address
 * (page.canonical_url) names another address (pg_sitemap_canonical_elsewhere()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_sitemap_canonical_elsewhere()
{
	$base = 'https://example.com';
	$own = 'https://example.com/site/about';

	pg_assert_same(false, pg_sitemap_canonical_elsewhere('', $base, $own), 'automatic canonical');
	pg_assert_same(false, pg_sitemap_canonical_elsewhere(null, $base, $own), 'no value');
	pg_assert_same(false, pg_sitemap_canonical_elsewhere('/site/about', $base, $own), 'its own path');
	pg_assert_same(false, pg_sitemap_canonical_elsewhere('https://example.com/site/about', $base, $own), 'its own address');
	pg_assert_same(true, pg_sitemap_canonical_elsewhere('/site/company', $base, $own), 'another page of the site');
	pg_assert_same(true, pg_sitemap_canonical_elsewhere('https://other.example/about', $base, $own), 'another host');
	pg_assert_same(false, pg_sitemap_canonical_elsewhere('javascript:alert(1)', $base, $own), 'a value the page ignores');
	pg_assert_same(false, pg_sitemap_canonical_elsewhere('/site/', $base, 'https://example.com/site/'), 'home page naming the root');
	pg_assert_same(true, pg_sitemap_canonical_elsewhere('/site/start', $base, 'https://example.com/site/'), 'home page naming another page');
}

function test_sitemap_builder_skips_canonical_elsewhere()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

	pg_assert_true(strpos($source, 'pg_sitemap_canonical_elsewhere(') !== false, 'the builder reads page.canonical_url');
}
