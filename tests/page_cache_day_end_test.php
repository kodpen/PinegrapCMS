<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a page kept by the page cache ends with the day it was drawn on
 * (includes/fn/page_cache.php): what begins or ends on a day (an offer, a
 * pre-order, a list of coming events) changes at the site's midnight, so
 * neither the file cache nor a proxy may answer with yesterday's page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function page_cache_day_end_at($zone, $moment)
{
	return (new DateTime($moment, new DateTimeZone($zone)))->getTimestamp();
}

// The day a page is drawn on ends at the next midnight of the zone.
function test_page_cache_day_end_midnight()
{
	$before = date_default_timezone_get();

	foreach (array(
		array('Europe/Istanbul', '2026-12-31 23:59:59', '2027-01-01 00:00:00'),
		array('Europe/Istanbul', '2026-12-31 00:00:00', '2027-01-01 00:00:00'),
		array('America/Los_Angeles', '2026-02-28 12:00:00', '2026-03-01 00:00:00'),
		// The 25-hour and the 23-hour day.
		array('Europe/Berlin', '2026-10-25 00:30:00', '2026-10-26 00:00:00'),
		array('Europe/Berlin', '2026-03-29 00:30:00', '2026-03-30 00:00:00'),
	) as $case) {
		date_default_timezone_set($case[0]);
		pg_assert_same(page_cache_day_end_at($case[0], $case[2]), pg_page_cache_day_end(page_cache_day_end_at($case[0], $case[1])), $case[0] . ' ' . $case[1]);
	}

	date_default_timezone_set($before);
}

// A stored page is expired from the end of its day, however young it is.
function test_page_cache_day_end_expires_the_copy()
{
	pg_assert_same('fresh', pg_page_cache_freshness(1000, 1009, 120, 1010));
	pg_assert_same('expired', pg_page_cache_freshness(1000, 1010, 120, 1010), 'the first second of the new day');
	pg_assert_same('expired', pg_page_cache_freshness(1000, 1130, 120, 1010), 'not served as stale either');
	pg_assert_same('stale', pg_page_cache_freshness(1000, 1130, 120, 5000));
	pg_assert_same('fresh', pg_page_cache_freshness(1000, 1010, 120), 'a copy stored without it keeps the lifetime alone');
	// Drawn just before midnight, stored just after.
	pg_assert_same('expired', pg_page_cache_freshness(1011, 1012, 120, 1010));
}

// A proxy is given no longer than what is left of the day.
function test_page_cache_day_end_limits_the_proxy()
{
	pg_assert_same(120, pg_page_cache_life_left(120, 1000, 5000));
	pg_assert_same(10, pg_page_cache_life_left(120, 1000, 1010));
	pg_assert_same(0, pg_page_cache_life_left(120, 1011, 1010));
	pg_assert_same(120, pg_page_cache_life_left(120, 1000, 0), 'no end known');
	pg_assert_same(0, pg_page_cache_life_left(-5, 1000, 5000), 'a stale copy');
	pg_assert_same('Cache-Control: public, max-age=0, s-maxage=10', pg_page_cache_headers(pg_page_cache_life_left(120, 1000, 1010))[0]);
}

// The stored file carries the end of its day.
function test_page_cache_day_end_is_stored()
{
	$meta = pg_page_cache_unpack(pg_page_cache_pack(array('created' => 1000, 'headers' => array(), 'page_id' => 3, 'ends' => 1010), 'page'))['meta'];
	pg_assert_same(1010, $meta['ends']);

	$meta = pg_page_cache_unpack(pg_page_cache_pack(array('created' => 1000, 'headers' => array(), 'page_id' => 3), 'page'))['meta'];
	pg_assert_same(0, (int) ($meta['ends'] ?? 0), 'a copy stored before');
}

// The router, the gate and the store read the end of the day.
function test_page_cache_day_end_is_read_everywhere()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/page_cache.php');

	pg_assert_true(strpos($source, "pg_page_cache_freshness(\$entry['meta']['created'], \$now, \$ttl, (int) (\$entry['meta']['ends'] ?? 0))") !== false, 'lookup');
	pg_assert_same(2, substr_count($source, 'pg_page_cache_headers(pg_page_cache_life_left('), 'the drawn page and the stored copy');
	pg_assert_same(1, substr_count($source, "'ends' => pg_page_cache_day_end(pg_page_cache_drawn_at())"), 'stored with the page');
}
