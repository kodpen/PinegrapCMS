<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the SEO score and SEO structure jobs (seo_score_job.php,
 * seo_analyze_job.php): a score pass never writes over a record edited after
 * it was read, a web run of the structure job renders as a visitor who is
 * not signed in, and the score job keeps inside the process's time limit and
 * comes back while records are left.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The write matches only the row as it was read: an edit in between moves
// the record's own time and leaves the row stale for the next run.
function test_seo_recalc_write_guard()
{
	pg_assert_same(" AND `page_timestamp` = '1700000000'", pg_seo_recalc_write_guard('page', array('page_timestamp' => '1700000000')), 'page');
	pg_assert_same(" AND `timestamp` = '42'", pg_seo_recalc_write_guard('product', array('timestamp' => 42)), 'product');
	pg_assert_same(" AND `timestamp` = '7'", pg_seo_recalc_write_guard('product_group', array('timestamp' => '7')), 'group');

	// No time read (an older select): no guard, the write goes as before.
	pg_assert_same('', pg_seo_recalc_write_guard('page', array()), 'missing');
	pg_assert_same('', pg_seo_recalc_write_guard('page', array('page_timestamp' => null)), 'null');
}

// pg_seo_recalculate() reads the record's time and guards its write with it.
function test_seo_recalculate_reads_and_guards_time()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/seo.php');

	pg_assert_contains('page.page_timestamp,', $source, 'page time read');
	pg_assert_contains('pg_seo_recalc_write_guard($type, $row)', $source, 'write guarded');
}

// A web run of the structure job is an anonymous render with the session
// closed before the first page; the dispatcher and the command line keep
// their run as it was.
function test_seo_analyze_job_web_run_is_anonymous()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/seo_analyze_job.php');

	$anonymous = strpos($source, "define('PG_ANONYMOUS_RENDER', true);");
	$init = strpos($source, "require('init.php');");
	$role = strpos($source, "pg_user_row_runs_manager_tools(pg_session_manager_row(\$_SESSION['sessionuserid'] ?? 0))");
	$close = strpos($source, 'session_write_close();');
	$empty = strpos($source, '$_SESSION = array();');
	$work = strpos($source, 'pg_seo_analyze_batch($time_budget)');

	pg_assert_true(($anonymous !== false) && ($anonymous < $init), 'anonymous before init.php');
	pg_assert_contains("if ((PHP_SAPI !== 'cli') && !defined('PG_CRON_DISPATCH')) {", $source, 'only a web run');
	pg_assert_true(($role !== false) && ($init < $role), 'role read from the session account');
	pg_assert_true(($close !== false) && ($empty !== false) && ($role < $close) && ($close < $empty) && ($empty < $work), 'session closed and emptied before the work');
	pg_assert_true(strpos($source, 'validate_user()') === false, 'no user signed in');
}

// The score job caps each type by the process's time left and asks to be due
// again while stale records are left.
function test_seo_score_job_budget_and_resume()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/seo_score_job.php');

	pg_assert_contains('pg_seo_recalculate($type, null, pg_cron_time_left(60))', $source, 'budget capped');
	pg_assert_contains("pg_cron_due_again('seo_score_job', 60);", $source, 'due again');
	pg_assert_true(strpos($source, 'pg_seo_recalculate($type, null, 60)') === false, 'no uncapped minute');
}
