<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a colleague whose time zone is not the site's, at work in the
 * Workspace: "Today", "Tomorrow" and "overdue" of a task are said by their
 * own day wherever the Workspace says them.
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

/**
 * Runs $script in a fresh PHP as a signed-in person of $user_zone on a site
 * in $site_zone: both are constants, so one process holds one pair. The
 * script leaves its answer in $answer. Null when PHP cannot be started again.
 */
function workspace_reader_time_zone_run($site_zone, $user_zone, $script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgzone');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('SOFTWARE_LANGUAGE', 'en');\ndefine('DATE_FORMAT', 'day_month');\ndefine('TIME_FORMAT', 'twenty_four_hours');\n"
		. "define('USER_LOGGED_IN', true);\ndefine('USER_ID', 7);\ndefine('USER_TIMEZONE', " . var_export($user_zone, true) . ");\n"
		. 'date_default_timezone_set(' . var_export($site_zone, true) . ");\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. 'require_once($pg_dir . \'/includes/workspace/bootstrap.php\');' . "\n"
		. $script . "\n" . 'echo json_encode($answer);' . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $lines), true);

	return is_array($answer) ? $answer : array('error' => implode("\n", $lines));
}

/**
 * A pair of zones whose days differ at this moment, whatever the hour the
 * tests run at: Kiritimati (UTC+14) and Pago Pago (UTC-11) are 25 hours
 * apart, so theirs always do.
 */
function workspace_reader_time_zone_pairs()
{
	return array(
		array('Pacific/Pago_Pago', 'Pacific/Kiritimati'),
		array('Pacific/Kiritimati', 'Pacific/Pago_Pago'),
	);
}

// My Tasks called a task late while the line above Messages and the
// dashboard's greeting did not, or the other way round: they counted by the
// site's day.
function test_workspace_reader_time_zone_counts_late_tasks_by_the_readers_day()
{
	$channel = pg_test_function_source('ws_channel_briefing');
	pg_assert_contains('$today = ws_task_reader_today();', $channel, 'the line above Messages');
	pg_assert_contains('$me, $today)', $channel, 'counts with it');

	$dashboard = pg_test_function_source('ws_dashboard_signals');
	pg_assert_contains('$tasks_day = ws_task_reader_today();', $dashboard, 'the daily briefing');
	pg_assert_contains("t.due_date < '\" . e(\$tasks_day) . \"' THEN", $dashboard, 'late');
	pg_assert_contains("t.due_date = '\" . e(\$tasks_day) . \"' THEN", $dashboard, 'due today');
	pg_assert_contains('ws_task_due_label($task, $tasks_day)', $dashboard, 'the task handed over');
	pg_assert_contains('ws_events_between($today, $today)', $dashboard, 'the calendar keeps the site\'s day');
}
