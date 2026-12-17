<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the System Status readings that a scheduled run takes without a
 * visitor's request: the SSL reading (pg_ssl_status_reading()) and the
 * Scheduled Tasks rows of a job switched off (pg_system_status_cron_state()),
 * both in includes/fn/system_status.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A request that came over HTTPS is the reading, in a page or a job alike.
function test_system_status_ssl_secure_request()
{
	pg_assert_same('success', pg_ssl_status_reading(true, false, 'http://'));
	pg_assert_same('success', pg_ssl_status_reading(true, true, 'http://'));
}

// A page asked over plain HTTP is the problem the row names.
function test_system_status_ssl_plain_page_request()
{
	pg_assert_same('warning', pg_ssl_status_reading(false, false, 'https://'));
	pg_assert_same('warning', pg_ssl_status_reading(false, false, 'http://'));
}

// A scheduled run has no visitor's request: the scan of the general job ran
// on the command line and cached "SSL is not active" for every reader. It
// reads the scheme the site is set to serve instead.
function test_system_status_ssl_background_reads_site_scheme()
{
	pg_assert_same('success', pg_ssl_status_reading(false, true, 'https://'));
	pg_assert_same('warning', pg_ssl_status_reading(false, true, 'http://'));
	pg_assert_same('warning', pg_ssl_status_reading(false, true, ''));
}

// Never run, running, stopped: as the tile always read them.
function test_system_status_cron_state_expected_job()
{
	$now = 2000000000;

	pg_assert_same('never', pg_system_status_cron_state(0, 3600, $now, true));
	pg_assert_same('ok', pg_system_status_cron_state($now - 3600, 3600, $now, true));
	pg_assert_same('stopped', pg_system_status_cron_state($now - 3601, 3600, $now, true));
	pg_assert_same('stopped', pg_system_status_cron_state($now - 30 * 86400, 3600, $now, true), 'a job long silent still reads stopped on the tile');
}

// A job nobody expects to run (its own setting stops it, or it is left out
// of the general job's list) is switched off, not stopped: the tile was red
// and the figure charged for it, while the alert already passed it over.
function test_system_status_cron_state_switched_off_job()
{
	$now = 2000000000;

	pg_assert_same('off', pg_system_status_cron_state($now - 7 * 86400, 3600, $now, false));
	pg_assert_same('ok', pg_system_status_cron_state($now - 60, 3600, $now, false), 'a recent run reads as it ran');
	pg_assert_same('never', pg_system_status_cron_state(0, 3600, $now, false));
}
