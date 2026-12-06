<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * pg_cloudflare_analytics_range(): the day-group reads behind the Cloudflare
 * Tools "Traffic" figures ask for every date of their range, and the
 * period has three choices (pg_cloudflare_period()).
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
	pg_assert_same(array('start' => '2026-10-26', 'end' => '2026-11-02', 'limit' => 8), pg_cloudflare_analytics_range(7, $now), '7 days');
	pg_assert_same(array('start' => '2026-11-01', 'end' => '2026-11-02', 'limit' => 2), pg_cloudflare_analytics_range(1, $now), '24 hours');
	pg_assert_same(31, pg_cloudflare_analytics_range(30, $now)['limit'], '30 days');
}

function test_cloudflare_analytics_range_counts_utc_dates()
{
	// Cloudflare's day groups are UTC dates. At 03:00 UTC on 5 December a
	// site in Los Angeles is still on the 4th: the period must still end on
	// the 5th, or today's traffic is left out of every figure.
	$zone = date_default_timezone_get();
	date_default_timezone_set('America/Los_Angeles');
	$range = pg_cloudflare_analytics_range(7, gmmktime(3, 0, 0, 12, 5, 2026));
	date_default_timezone_set($zone);

	pg_assert_same(array('start' => '2026-11-28', 'end' => '2026-12-05', 'limit' => 8), $range, 'UTC dates');
}

function test_cloudflare_period_has_three_choices()
{
	pg_assert_same(array('period' => '24h', 'days' => 1), pg_cloudflare_period('24h'), '24 hours');
	pg_assert_same(array('period' => '7d', 'days' => 7), pg_cloudflare_period('7d'), '7 days');
	pg_assert_same(array('period' => '30d', 'days' => 30), pg_cloudflare_period('30d'), '30 days');
	// "All Time" and "Custom" left the page: a session that kept one reads 30 days.
	pg_assert_same(array('period' => '30d', 'days' => 30), pg_cloudflare_period('all'), 'All Time');
	pg_assert_same(array('period' => '30d', 'days' => 30), pg_cloudflare_period('custom'), 'Custom');
	pg_assert_same(array('period' => '30d', 'days' => 30), pg_cloudflare_period(array('7d')), 'an array');
}

function test_cloudflare_page_reads_three_periods_only()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/cloudflare.php');

	pg_assert_contains('pg_cloudflare_period(', $source, 'the period goes through its helper');
	pg_assert_contains('pg_cloudflare_analytics_range($days, time())', $source, 'the page uses the range helper');
	foreach (array('?period=all', '?period=custom', 'start_date', 'log_start', 'pg_cloudflare_log_range', 'pg_cloudflare_audit_before') as $gone) {
		pg_assert_true(strpos($source, $gone) === false, $gone . ' left the page');
	}
	pg_assert_true(strpos($source, "limit: '.\$days") === false, 'no read limited to the day count');
}
