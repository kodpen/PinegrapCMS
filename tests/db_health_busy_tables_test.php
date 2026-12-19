<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the table sweep checks each table (pg_db_health_check_clause()):
 * a table every request writes, on an engine whose CHECK TABLE takes a read
 * lock, is never given the full row scan, so Fix the selected's Database
 * Health fix holds no API call.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_db_health_busy_table_on_myisam_is_checked_without_a_row_scan()
{
	foreach (array('api_request_log', 'api_apps', 'log', 'waf_log') as $table) {
		foreach (array('MYISAM', 'ARIA') as $engine) {
			pg_assert_same(' FAST QUICK', pg_db_health_check_clause($table, $engine, true), $table . ' on ' . $engine . ', deep');
			pg_assert_same(' FAST QUICK', pg_db_health_check_clause($table, $engine, false), $table . ' on ' . $engine . ', routine');
		}
	}
}

function test_db_health_other_tables_keep_their_check()
{
	pg_assert_same('', pg_db_health_check_clause('page', 'MYISAM', true), 'a quiet MyISAM table: the full check');
	pg_assert_same(' FAST QUICK', pg_db_health_check_clause('page', 'MYISAM', false), 'the routine sweep');
	pg_assert_same('', pg_db_health_check_clause('api_request_log', 'INNODB', true), 'InnoDB takes no read lock: the full check');
	pg_assert_same(null, pg_db_health_check_clause('api_request_log', 'INNODB', false), 'the routine sweep leaves InnoDB out');
	pg_assert_same(null, pg_db_health_check_clause('page', 'INNODB', false), 'any InnoDB table');
	pg_assert_same('', pg_db_health_check_clause('page', 'INNODB', true), 'the deep sweep checks InnoDB in full');
}

function test_db_health_busy_tables_are_the_request_path()
{
	$busy = pg_db_health_busy_tables();

	foreach (array('api_request_log', 'api_apps', 'api_rate_bucket', 'log', 'waf_log', 'waf_rate') as $table) {
		pg_assert_true(in_array($table, $busy, true), $table);
	}

	pg_assert_false(in_array('page', $busy, true), 'a table no request writes');
}
