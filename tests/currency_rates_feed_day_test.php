<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A fetched rate is kept under the day the feed published it. Frankfurter
 * answers with the ECB's last reference day: a run before that day's
 * publication (any morning, a weekend) got the day before's rate and wrote
 * it as today's, and today's real rate was written as tomorrow's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_currency_rate_feed_day_takes_the_published_day()
{
	pg_assert_same('2026-12-03', pg_currency_rate_feed_day('2026-12-03', '2026-12-04'));
	pg_assert_same('2026-11-27', pg_currency_rate_feed_day('2026-11-27', '2026-11-29'), 'a weekend run keeps Friday');
}

function test_currency_rate_feed_day_never_goes_past_today()
{
	pg_assert_same('2026-12-04', pg_currency_rate_feed_day('2026-12-05', '2026-12-04'), 'a feed a time zone ahead');
}

function test_currency_rate_feed_day_falls_back_to_today()
{
	pg_assert_same('2026-12-04', pg_currency_rate_feed_day('', '2026-12-04'));
	pg_assert_same('2026-12-04', pg_currency_rate_feed_day('yesterday', '2026-12-04'));
	pg_assert_same('2026-12-04', pg_currency_rate_feed_day(null, '2026-12-04'));
	pg_assert_same('2026-12-04', pg_currency_rate_feed_day('2026-02-31', '2026-12-04'), 'not a real day');
}

function test_currency_rates_refresh_stores_under_the_feed_day()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_currencies.php');
	$refresh = substr($source, strpos($source, 'function pg_store_currency_rates_refresh('));

	// The feed's day, unless a rate typed by hand since then would hide it.
	pg_assert_contains('$day = pg_currency_rate_refresh_day(pg_currency_rate_feed_day($fetched[$code][\'date\'] ?? \'\', $today),', $refresh);
	pg_assert_contains('pg_currency_rate_store($day, $base_code, $code,', $refresh);
	pg_assert_same('2026-07-24', pg_currency_rate_refresh_day('2026-07-24', '', '2026-07-26'), 'no rate typed');
	pg_assert_same('2026-07-24', pg_currency_rate_refresh_day('2026-07-24', '2026-07-23', '2026-07-26'), 'typed before the feed day');
	pg_assert_same('2026-07-26', pg_currency_rate_refresh_day('2026-07-24', '2026-07-25', '2026-07-26'), 'typed after the feed day');

	$fetch = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/currency_rates.php');
	pg_assert_contains("'source' => 'frankfurter', 'date' => \$published", $fetch);
}
