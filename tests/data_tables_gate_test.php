<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Data tables' own gate outside the Workspace switch: the tables it
 * asks for (pg_data_enabled()), who may reach Data (pg_data_user_may()), the
 * Workspace's own readiness answered by the gate, and the recurring job's
 * bin purge that runs with the Workspace off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A product file with Windows line ends read as Unix ones.
function data_tables_gate_test_file($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// The source of a PHP function of a product file, up to its closing brace.
function data_tables_gate_test_php($file, $name)
{
	$source = data_tables_gate_test_file($file);
	$start = strpos($source, "\nfunction " . $name . '(');
	$end = ($start !== false) ? strpos($source, "\n}\n", $start) : false;

	return (($start !== false) && ($end !== false)) ? substr($source, $start, $end - $start) : '';
}

// The gate needs all four tables, by their kept ws_ names.
function test_data_tables_gate_tables_present()
{
	pg_assert_same(array('ws_wtables', 'ws_wtable_columns', 'ws_wtable_rows', 'ws_wtable_shares'), pg_data_tables(), 'the four tables');

	pg_assert_true(pg_data_tables_present(function ($table) {
		return true;
	}), 'all there');

	foreach (pg_data_tables() as $missing) {
		pg_assert_false(pg_data_tables_present(function ($table) use ($missing) {
			return $table !== $missing;
		}), 'without ' . $missing);
	}

	pg_assert_false(pg_data_tables_present(function ($table) {
		return false;
	}), 'none there');
}

// Without a database the tables are not there: no gate, nobody reaches Data,
// and the Workspace's own readiness says the same.
function test_data_tables_gate_without_the_tables()
{
	pg_assert_false(pg_data_enabled(), 'no tables, no Data');
	pg_assert_false(ws_wtables_ready(), 'the Workspace reads the same gate');
	pg_assert_false(pg_data_user_may(array('id' => 1, 'role' => 0)), 'an administrator without the tables');
	pg_assert_false(pg_data_user_may(null), 'nobody signed in');
	pg_assert_false(pg_data_user_may(array('id' => 0, 'role' => 0)), 'no user id');
}

// The gate never asks the Workspace switch; the person's gate is the team's
// rights, as the Data screen's has been.
function test_data_tables_gate_never_asks_the_switch()
{
	foreach (array('pg_data_enabled', 'pg_data_user_may', 'pg_data_tables_present') as $name) {
		$source = data_tables_gate_test_php('includes/fn/data_tables.php', $name);

		pg_assert_true($source !== '', $name . ' is there');
		pg_assert_false(strpos($source, 'ws_enabled(') !== false, $name . ' does not ask the Workspace switch');
		pg_assert_false(strpos($source, 'WORKSPACE_ENABLED') !== false, $name . ' does not read the switch');
	}

	$may = data_tables_gate_test_php('includes/fn/data_tables.php', 'pg_data_user_may');

	pg_assert_contains("ws_rights(\$user)['member']", $may, 'a member of the team');
	pg_assert_contains('ws_ready()', $may, 'the Workspace tables are there');
	pg_assert_contains('pg_data_enabled()', $may, 'Data is on');

	pg_assert_contains('pg_data_enabled()', data_tables_gate_test_php('includes/workspace/wtables.php', 'ws_wtables_ready'), 'the readiness asks the gate');
}

// The module is loaded on every request, so the places outside the
// Workspace can ask it before loading the module.
function test_data_tables_gate_loaded_everywhere()
{
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_tables.php');", data_tables_gate_test_file('functions.php'), 'functions.php loads it');
	pg_assert_true(function_exists('pg_data_enabled'), 'loaded in the test runner');
}

// Binned tables and rows are deleted for good with the Workspace off too.
function test_data_tables_gate_recurring_job_bin_purge()
{
	pg_assert_contains("if ((ws_enabled() || pg_data_enabled()) && function_exists('ws_wtable_bin_purge')) {", data_tables_gate_test_file('workspace_recurring_job.php'), 'the bin purge');
}

// The bell keeps a table shared with one while the Workspace is off: Data
// answers without it, so the lines Data writes (wtable_shared, wtable_taken) are of the
// kinds the ladder lets through, beside a flow's and mail's; a flow shared
// with one, whose screen also opens without it, likewise.
function test_data_tables_gate_bell_kinds()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	pg_assert_same(array('wtable_shared', 'wtable_taken'), pg_notification_data_kinds(), 'a table shared with one, or handed over');
	pg_assert_same(array('wtable_shared', 'wtable_taken'), pg_notification_off_kinds(false, false, true), 'Data alone');
	pg_assert_same(array(), pg_notification_off_kinds(false, false, false), 'nothing on');
	pg_assert_same(array_merge(pg_notification_flow_kinds(), pg_notification_mail_kinds(), pg_notification_data_kinds()), pg_notification_off_kinds(true, true, true), 'all three');
	pg_assert_true(in_array('flow_shared', pg_notification_flow_kinds(), true), 'a flow shared with one');

	pg_assert_contains('pg_notification_off_kinds_now()', data_tables_gate_test_php('includes/notifications.php', 'pg_notification_off_line'), 'the ladder reads the kinds of now');
	pg_assert_contains("function_exists('pg_data_enabled') && pg_data_enabled()", data_tables_gate_test_php('includes/notifications.php', 'pg_notification_off_kinds_now'), 'the ladder asks Data\'s gate');
	pg_assert_contains("function_exists('pg_data_enabled') && pg_data_enabled()", data_tables_gate_test_php('includes/notifications.php', 'pg_notification_off_lines_on'), 'described and read with Data on');
}
