<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One sitemap.xml holds at most 50,000 addresses, the pages first
 * (pg_sitemap_cap_urls()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_sitemap_cap_urls()
{
	$entry = function ($n) {
		return '    <url>' . "\n" . '        <loc>https://example.com/p' . $n . '</loc>' . "\n" . '    </url>' . "\n";
	};

	$urls = $entry(1) . $entry(2) . $entry(3);

	pg_assert_same($urls, pg_sitemap_cap_urls($urls, 3), 'at the limit');
	pg_assert_same($urls, pg_sitemap_cap_urls($urls, 10), 'below the limit');
	pg_assert_same($entry(1) . $entry(2), pg_sitemap_cap_urls($urls, 2), 'the first ones kept');
	pg_assert_same('', pg_sitemap_cap_urls($urls, 0), 'no room');
	pg_assert_same('', pg_sitemap_cap_urls('', 5), 'empty');
	pg_assert_same(50000, PG_SITEMAP_URL_LIMIT, 'the sitemaps.org limit');
}


function test_sitemap_builder_caps_the_addresses()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

	pg_assert_true(strpos($source, 'pg_sitemap_cap_urls(') !== false, 'the builder caps the addresses');
}
