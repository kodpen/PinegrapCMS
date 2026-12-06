<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * pg_cloudflare_analytics_range(): the day-group reads behind the Cloudflare
 * Tools analytics cards ask for every date of their range, and the page
 * passes only text request values to the date handling.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

function test_cloudflare_analytics_range_presets_cover_every_date()
{
	$now = mktime(12, 0, 0, 11, 2, 2026);

	// "-7 days" … today is eight dates: a limit of 7 dropped one of them.
	pg_assert_same(array('start' => '2026-10-26', 'end' => '2026-11-02', 'limit' => 8), pg_cloudflare_analytics_range(7, null, null, $now), '7 days');
	pg_assert_same(array('start' => '2026-11-01', 'end' => '2026-11-02', 'limit' => 2), pg_cloudflare_analytics_range(1, null, null, $now), '24 hours');
	pg_assert_same(31, pg_cloudflare_analytics_range(30, null, null, $now)['limit'], '30 days');
}

function test_cloudflare_analytics_range_counts_utc_dates()
{
	// Cloudflare's day groups are UTC dates. At 03:00 UTC on 5 December a
	// site in Los Angeles is still on the 4th: the preset must still end on
	// the 5th, or today's traffic is left out of every card.
	$zone = date_default_timezone_get();
	date_default_timezone_set('America/Los_Angeles');
	$range = pg_cloudflare_analytics_range(7, null, null, gmmktime(3, 0, 0, 12, 5, 2026));
	date_default_timezone_set($zone);

	pg_assert_same(array('start' => '2026-11-28', 'end' => '2026-12-05', 'limit' => 8), $range, 'UTC dates');
}

function test_cloudflare_analytics_range_custom_dates()
{
	$now = mktime(12, 0, 0, 11, 2, 2026);

	pg_assert_same(array('start' => '2026-10-01', 'end' => '2026-10-31', 'limit' => 31), pg_cloudflare_analytics_range(31, '2026-10-01', '2026-10-31', $now), 'October');
	// Across a daylight saving change the count stays whole.
	pg_assert_same(31, pg_cloudflare_analytics_range(31, '2026-03-15', '2026-04-14', $now)['limit'], 'over a clock change');
	// An end before the start still asks for one group.
	pg_assert_same(1, pg_cloudflare_analytics_range(1, '2026-10-31', '2026-10-01', $now)['limit'], 'reversed range');
}

function test_cloudflare_page_reads_dates_as_text_only()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/cloudflare.php');

	pg_assert_same(1, substr_count($source, "pg_cloudflare_log_range(\$_REQUEST['log_start'] ?? null, \$_REQUEST['log_end'] ?? null, time())"), 'the log dates are read once, through the helper that takes strings only');
	pg_assert_true(strpos($source, "htmlspecialchars(\$_REQUEST['log_start']") === false, 'log_start not printed unchecked');
	pg_assert_true(strpos($source, "(string)isset(\$_REQUEST['start_date'])") === false, 'start_date not printed unchecked');
	pg_assert_contains('pg_cloudflare_analytics_range(', $source, 'the page uses the range helper');
	pg_assert_true(strpos($source, "limit: '.\$days") === false, 'no read limited to the day count');
}

function test_cloudflare_log_range_uses_utc_dates()
{
	// 2026-03-10 02:00 UTC is still 2026-03-09 in New York: the default
	// range must end on the UTC date, or the last hours' events are lost.
	$now = gmmktime(2, 0, 0, 3, 10, 2026);
	$previous = date_default_timezone_get();
	date_default_timezone_set('America/New_York');
	$range = pg_cloudflare_log_range(null, null, $now);
	date_default_timezone_set($previous);

	pg_assert_true($range === array('start' => '2026-03-03', 'end' => '2026-03-10'), 'the default range is seven UTC days up to today');
	pg_assert_true(pg_cloudflare_log_range('2026-01-01', '2026-01-31', $now) === array('start' => '2026-01-01', 'end' => '2026-01-31'), 'a chosen range is kept');
	pg_assert_true(pg_cloudflare_log_range('2026-01-01', 'x', $now)['start'] === '2026-03-03', 'a range with a bad date falls back to the default');
	pg_assert_true(pg_cloudflare_log_range(array('2026-01-01'), '2026-01-31', $now)['end'] === '2026-03-10', 'an array is not a date');
	pg_assert_true(pg_cloudflare_log_range(' 2026-01-01 ', '2026-01-31', $now)['start'] === '2026-01-01', 'spaces around a date are trimmed');

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/cloudflare.php');
	pg_assert_true(substr_count($source, "date('Y-m-d'") === 0, 'no log date is taken in the site time zone');
}
