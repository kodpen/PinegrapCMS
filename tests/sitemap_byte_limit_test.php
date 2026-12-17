<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One sitemap.xml file holds at most 50 MB: the language copies and the
 * hreflang alternates a translated site adds stop where the file would grow
 * past it (pg_tr_sitemap_entry()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/seo.php');

function pg_test_sitemap_byte_entry()
{
	return '    <url>' . "\n"
		. '        <loc>https://example.com/about</loc>' . "\n"
		. '        <lastmod>2026-12-01T10:00:00Z</lastmod>' . "\n"
		. '    </url>' . "\n";
}

function pg_test_sitemap_byte_run($limit, $count_limit = 50000)
{
	$entry = pg_test_sitemap_byte_entry();
	$rest = "\n" . '        <lastmod>2026-12-01T10:00:00Z</lastmod>' . "\n";
	$count = 1;
	$size = strlen($entry);

	$out = pg_tr_sitemap_entry($entry, '    ', 'https://example.com/about', $rest, 'tr',
		array('en' => 'https://example.com/en/about', 'de' => 'https://example.com/de/about'),
		$count, $size, $count_limit, $limit);

	return array('out' => $out, 'count' => $count, 'size' => $size);
}

// With room, the entry gets its alternates and each language copy its own entry.
function test_sitemap_entry_with_room_adds_alternates_and_copies()
{
	$run = pg_test_sitemap_byte_run(PG_SITEMAP_BYTE_LIMIT);

	pg_assert_same(3, substr_count($run['out'], '<url>'), 'the source and two copies');
	pg_assert_same(12, substr_count($run['out'], '<xhtml:link'), 'four alternates on each');
	pg_assert_true(strpos($run['out'], '<loc>https://example.com/en/about</loc>') !== false, 'the English copy');
	pg_assert_same(3, $run['count'], 'the count follows');
	pg_assert_same(strlen($run['out']), $run['size'], 'the size follows');
	pg_assert_same(52428800, PG_SITEMAP_BYTE_LIMIT, 'the sitemaps.org limit');
}

// Past the byte limit the copies give way, then the alternates; the file never grows past it.
function test_sitemap_entry_stops_at_the_byte_limit()
{
	$full = pg_test_sitemap_byte_run(PG_SITEMAP_BYTE_LIMIT);
	$parts = explode('    <url>', $full['out']);
	$source_only = strlen('    <url>' . $parts[1]);

	$run = pg_test_sitemap_byte_run($source_only);
	pg_assert_same(1, substr_count($run['out'], '<url>'), 'no room for a copy');
	pg_assert_same(4, substr_count($run['out'], '<xhtml:link'), 'the alternates still fit');
	pg_assert_true($run['size'] <= $source_only, 'within the limit');

	$run = pg_test_sitemap_byte_run($source_only + strlen('    <url>' . $parts[2]));
	pg_assert_same(2, substr_count($run['out'], '<url>'), 'room for one copy');

	$run = pg_test_sitemap_byte_run($source_only - 1);
	pg_assert_same(pg_test_sitemap_byte_entry(), $run['out'], 'no room for the alternates: unchanged');
	pg_assert_same(strlen(pg_test_sitemap_byte_entry()), $run['size'], 'size unchanged');
	pg_assert_same(1, $run['count'], 'count unchanged');
}

// The address limit still holds beside the byte limit.
function test_sitemap_entry_keeps_the_address_limit()
{
	$run = pg_test_sitemap_byte_run(PG_SITEMAP_BYTE_LIMIT, 2);

	pg_assert_same(2, substr_count($run['out'], '<url>'), 'one copy up to 2 addresses');
	pg_assert_same(2, $run['count'], 'count at the limit');
}

// The builder counts the bytes of the whole file.
function test_sitemap_render_reads_the_byte_limit()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/seo.php');

	pg_assert_true(strpos($source, 'pg_tr_sitemap_entry(') !== false, 'the render builds each entry within the limits');
	pg_assert_true(strpos($source, 'PG_SITEMAP_BYTE_LIMIT') !== false, 'with the byte limit');
}
