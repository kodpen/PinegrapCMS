<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the start wait of command-line jobs (includes/cron_start_wait.php):
 * the seconds fixed for an install's path and the runs that keep the wait.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/cron_start_wait.php');

// The same path always gives the same seconds, between 0 and 40.
function test_cron_start_wait_seconds_fixed_and_in_range()
{
	$seconds = pg_cron_start_wait_seconds('/home/acme/public_html/pinegrap');

	pg_assert_same($seconds, pg_cron_start_wait_seconds('/home/acme/public_html/pinegrap'), 'same path');
	pg_assert_true(($seconds >= 0) && ($seconds <= 40), 'in range');

	for ($i = 0; $i < 200; $i++) {
		$s = pg_cron_start_wait_seconds('/home/site' . $i . '/public_html');
		pg_assert_true(($s >= 0) && ($s <= 40), 'in range ' . $i);
	}
}

// Sites on one account get different seconds: 30 paths spread over many.
function test_cron_start_wait_seconds_spread()
{
	$seen = array();

	for ($i = 0; $i < 30; $i++) {
		$seen[pg_cron_start_wait_seconds('/home/account/site' . $i . '.com/public_html')] = true;
	}

	pg_assert_true(count($seen) >= 12, 'spread over ' . count($seen) . ' seconds');
}

// A trailing slash and Windows separators do not change the seconds.
function test_cron_start_wait_seconds_path_form()
{
	pg_assert_same(pg_cron_start_wait_seconds('/var/www/site'), pg_cron_start_wait_seconds('/var/www/site/'), 'trailing slash');
	pg_assert_same(pg_cron_start_wait_seconds('C:/sites/one'), pg_cron_start_wait_seconds('C:\\sites\\one'), 'backslashes');
}

// A longest wait of 0 or less means no wait.
function test_cron_start_wait_seconds_zero_max()
{
	pg_assert_same(0, pg_cron_start_wait_seconds('/var/www/site', 0));
	pg_assert_same(0, pg_cron_start_wait_seconds('/var/www/site', -5));
}

// Only a command-line run, not dispatched and without --now, waits.
function test_cron_start_wait_applies()
{
	pg_assert_true(pg_cron_start_wait_applies('cli', array('job.php'), false), 'cron run');
	pg_assert_false(pg_cron_start_wait_applies('cli', array('job.php', '--now'), false), '--now');
	pg_assert_false(pg_cron_start_wait_applies('cli', array('job.php'), true), 'dispatched');
	pg_assert_false(pg_cron_start_wait_applies('fpm-fcgi', array(), false), 'web run');
	pg_assert_false(pg_cron_start_wait_applies('apache2handler', null, false), 'web run, no argv');
}

// Where the site's configuration names the runner's limit, the wait takes at
// most a tenth of it, so a short limit does not end before the job begins.
function test_cron_start_wait_max()
{
	pg_assert_same(40, pg_cron_start_wait_max(''), 'no configuration');
	pg_assert_same(40, pg_cron_start_wait_max("<?php\n// define('JOB_TIME_LIMIT', 30);\n"), 'commented out');
	pg_assert_same(40, pg_cron_start_wait_max("<?php\ndefine('JOB_TIME_LIMIT', 0);\n"), 'zero is no limit');
	pg_assert_same(3, pg_cron_start_wait_max("<?php\ndefine('JOB_TIME_LIMIT', 30);\n"), 'short limit');
	pg_assert_same(12, pg_cron_start_wait_max("<?php\r\n  define( \"JOB_TIME_LIMIT\" , '120' );\r\n"), 'other quotes and spaces');
	pg_assert_same(40, pg_cron_start_wait_max("<?php\ndefine('JOB_TIME_LIMIT', 3600);\n"), 'long limit');
}
