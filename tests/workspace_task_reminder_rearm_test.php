<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task reminder the run skips (ws_task_reminder_skip_disarms() in
 * includes/workspace/reminders.php): the skip takes the reminder off, so the
 * drawer does not say it went and a finished task opened again before its
 * due time is reminded.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/reminders.php');

// A finished or cancelled task's skipped reminder is taken off, not kept as sent.
function test_ws_task_reminder_skip_of_a_closed_task_disarms()
{
	pg_assert_true(ws_task_reminder_skip_disarms(array('id' => 3, 'status' => 'done')), 'done disarms');
	pg_assert_true(ws_task_reminder_skip_disarms(array('id' => 3, 'status' => 'cancelled')), 'cancelled disarms');
}

// An open task's reminder skipped as too late never went either: it is taken
// off, so the drawer does not say it went. A missing task has nothing to take off.
function test_ws_task_reminder_skip_of_an_open_or_missing_task()
{
	pg_assert_true(ws_task_reminder_skip_disarms(array('id' => 3, 'status' => 'todo')), 'open disarms');
	pg_assert_true(!ws_task_reminder_skip_disarms(null), 'missing does not');
}

// Every skip of the run, a task too late or with nobody to tell, takes it off.
function test_ws_task_reminders_run_disarms_on_every_skip()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/reminders.php');
	$start = strpos($source, 'function ws_task_reminders_run(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(substr_count($body, 'ws_task_reminder_skip_disarms(') === 2, 'both skips disarm');
}

// Opening a finished task again works its reminder out again.
function test_ws_task_set_status_rearms_the_reminder_when_reopened()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
	$start = strpos($source, 'function ws_task_set_status(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, 'ws_task_reminder_sync(') !== false, 'ws_task_set_status() calls ws_task_reminder_sync()');
}
