<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * robots.txt names no page that is closed to search engines: the noindex tag
 * and header keep it out of the results, and a Disallow line would publish
 * an address meant to be reached only through its link.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_crawlers.php');

function test_robots_noindex_pages_not_listed()
{
	$entry = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_robots.txt.php');

	pg_assert_same(false, function_exists('pg_build_robots_disallow_rules'), 'no per-page rule builder');
	pg_assert_same(false, stripos($entry, 'FROM page') !== false, 'entry reads no page row');
	pg_assert_same(false, strpos($entry, 'pg_tr_robots_rules') !== false, 'no per-language page rules');

	// The operator's own text and the site map line are still written.
	$sitemap = 'https://example.com/sitemap.xml';
	pg_assert_same(
		'Sitemap: ' . $sitemap . "\r\n\r\nUser-agent: *\nDisallow: /private/",
		pg_robots_txt_content("User-agent: *\nDisallow: /private/", array(), $sitemap),
		'operator rules kept');
}
