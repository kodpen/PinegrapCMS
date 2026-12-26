<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for waf_upkeep_queries() (waf.php), the periods of the firewall's
 * log, bans and reputation rows, and for its two callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/waf.php');

function test_waf_upkeep_holds_every_period()
{
	$now = 1800000000;
	pg_assert_same(array(
		'DELETE FROM waf_log WHERE log_timestamp < ' . ($now - 14 * 86400) . ' LIMIT 5000',
		'DELETE FROM waf_log WHERE id <= 700 LIMIT 5000',
		"DELETE FROM banned_ip_addresses WHERE source = 'auto' AND expires_at > 0 AND expires_at < " . ($now - 14 * 86400) . ' LIMIT 5000',
		'DELETE FROM waf_ip_reputation WHERE checked_at < ' . ($now - 30 * 86400) . ' LIMIT 5000',
	), waf_upkeep_queries($now, 14, 700, true, 5000));
}

// 0 days keeps the log by age for good; the ladder's memory is then a month.
function test_waf_upkeep_without_a_period_or_a_cap()
{
	$now = 1800000000;
	$queries = waf_upkeep_queries($now, 0, 0, true, 5000);
	pg_assert_same(2, count($queries));
	pg_assert_contains('expires_at < ' . ($now - 30 * 86400), $queries[0]);
	pg_assert_same(1, count(waf_upkeep_queries($now, 0, 0, false, 5000)), 'bans without an end');
}

function test_waf_upkeep_runs_from_the_request_and_from_the_job()
{
	pg_assert_contains('waf_upkeep();', pg_test_function_source('waf_sweep'));
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_contains('waf_upkeep(5);', $job);
	pg_assert_same(false, strpos(pg_test_function_source('waf_upkeep'), 'waf_mode('), 'the switch does not decide');
}
