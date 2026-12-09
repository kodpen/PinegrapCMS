<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a web run of the general job (job.php): the passes it dispatches
 * render as a visitor who is not signed in, the caller's role is read from
 * the session's account, and the session is closed and emptied before any
 * work; the command line run keeps its run as it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_job_web_run_is_anonymous()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');

	$web = strpos($source, "if (PHP_SAPI !== 'cli') {");
	$anonymous = strpos($source, "define('PG_ANONYMOUS_RENDER', true);");
	$init = strpos($source, "require('init.php');");
	$role = strpos($source, "pg_user_row_runs_manager_tools(pg_session_manager_row(\$_SESSION['sessionuserid'] ?? 0))");
	$close = strpos($source, 'session_write_close();');
	$empty = strpos($source, '$_SESSION = array();');
	$work = strpos($source, '$comments = db_items(');
	$dispatch = strpos($source, 'include($dispatch_script);');

	pg_assert_true(($web !== false) && ($anonymous !== false) && ($web < $anonymous) && ($anonymous < $init), 'anonymous before init.php, web run only');
	pg_assert_true(($role !== false) && ($init < $role), 'role read from the session account');
	pg_assert_true(($close !== false) && ($empty !== false) && ($role < $close) && ($close < $empty) && ($empty < $work) && ($empty < $dispatch), 'session closed and emptied before the work and the dispatch');
	pg_assert_true(strpos($source, 'validate_user()') === false, 'no user signed in');
}
