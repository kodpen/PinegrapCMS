<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_sitemap_lastmod() in get_sitemap_info.php: sitemap.xml names
 * no change date for a page, product or product group whose date is not
 * known, instead of the moment the file is drawn (gmdate() of null).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
require_once(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_sitemap_lastmod_only_for_a_known_date()
{
	foreach (array(null, '', 0, '0', '-62169984000') as $unknown) {
		pg_assert_same('', pg_sitemap_lastmod($unknown), 'no line for ' . var_export($unknown, true));
	}

	pg_assert_same("        <lastmod>2026-12-01T00:00:00Z</lastmod>\n", pg_sitemap_lastmod('1796083200'), 'a stored date is given in UTC');
}

// Every address of the file goes through the helper.
function test_sitemap_builder_writes_no_date_itself()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

	pg_assert_same(1, substr_count($source, "gmdate('"), 'only the helper formats a date');
	pg_assert_same(1, substr_count($source, '<lastmod>\''), 'only the helper writes a <lastmod>');
	pg_assert_same(7, substr_count($source, 'pg_sitemap_lastmod('), 'the helper and the six kinds of address that use it');
}
