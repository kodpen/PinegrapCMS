<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for when the cached System Status checks may be served
 * (pg_system_status_cache_fresh() in includes/fn/system_status.php): ten
 * minutes, the shape version, and a cache written while maintenance mode was
 * on with an end time is stale once that end time is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_system_status_cache_ten_minutes()
{
	$now = 2000000000;
	$cached = array('ts' => $now - 599, 'v' => 6, 'checks' => array());

	pg_assert_true(pg_system_status_cache_fresh($cached, $now), 'inside ten minutes');
	$cached['ts'] = $now - 600;
	pg_assert_false(pg_system_status_cache_fresh($cached, $now), 'ten minutes old');
}

function test_system_status_cache_shape()
{
	$now = 2000000000;

	pg_assert_false(pg_system_status_cache_fresh(null, $now), 'no cache');
	pg_assert_false(pg_system_status_cache_fresh(array('ts' => $now, 'v' => 6), $now), 'no checks');
	pg_assert_false(pg_system_status_cache_fresh(array('ts' => $now, 'v' => 5, 'checks' => array()), $now), 'old shape');
	pg_assert_false(pg_system_status_cache_fresh(array('ts' => $now, 'checks' => array()), $now), 'no shape version');
}

// A cache written while the Maintenance Mode tile said "on" with an end time
// is not served once that end time is reached (#17084).
function test_system_status_cache_stale_at_maintenance_end()
{
	$now = 2000000000;
	$cached = array('ts' => $now - 60, 'v' => 6, 'checks' => array(), 'stale_at' => $now + 120);

	pg_assert_true(pg_system_status_cache_fresh($cached, $now), 'before the end');
	pg_assert_false(pg_system_status_cache_fresh($cached, $now + 120), 'at the end');
	pg_assert_false(pg_system_status_cache_fresh($cached, $now + 121), 'after the end');

	$cached['stale_at'] = 0;
	pg_assert_true(pg_system_status_cache_fresh($cached, $now + 121), 'no end time: ten minutes as before');
}
