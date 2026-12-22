<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for clearing a task's due date (ws_task_reminder_check() in
 * includes/workspace/reminders.php): a write that clears the date and leaves
 * the reminder as it is clears the reminder and the due time too; a write
 * that gives a new reminder without a date is refused, as is a new task with
 * a reminder and no date.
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

function ws_task_reminder_due_cleared_test_task()
{
	return array('id' => 7, 'due_date' => '2026-12-20', 'due_time' => '14:30:00', 'remind_minutes' => '60');
}

// The date is cleared and the reminder is sent back as it was, as the drawer
// does: accepted, and the time and the reminder are cleared with it.
function test_ws_task_clearing_the_due_date_clears_the_reminder()
{
	$task = ws_task_reminder_due_cleared_test_task();
	$check = ws_task_reminder_check(array('due_date' => '', 'due_time' => '14:30', 'remind_minutes' => '60'), $task, null);

	pg_assert_true($check['ok'], 'accepted');
	pg_assert_true($check['cleared'], 'the reminder was removed');
	pg_assert_true(array_key_exists('due_time', $check['clean']) && ($check['clean']['due_time'] === null), 'due time cleared');
	pg_assert_true(array_key_exists('remind_minutes', $check['clean']) && ($check['clean']['remind_minutes'] === null), 'reminder cleared');
}

// The date is cleared and the reminder is not in the write at all (an
// application, a / command): cleared just the same.
function test_ws_task_clearing_the_due_date_without_the_reminder_fields()
{
	$check = ws_task_reminder_check(array('due_date' => ''), ws_task_reminder_due_cleared_test_task(), null);

	pg_assert_true($check['ok'], 'accepted');
	pg_assert_true($check['cleared'], 'the reminder was removed');
	pg_assert_same(null, $check['clean']['due_time'], 'due time cleared');
	pg_assert_same(null, $check['clean']['remind_minutes'], 'reminder cleared');
}

// A task with a time but no reminder loses the time; nothing is said of a
// reminder it did not have.
function test_ws_task_clearing_the_due_date_of_a_task_without_reminder()
{
	$task = array('id' => 7, 'due_date' => '2026-12-20', 'due_time' => '14:30:00', 'remind_minutes' => null);
	$check = ws_task_reminder_check(array('due_date' => ''), $task, null);

	pg_assert_true($check['ok'], 'accepted');
	pg_assert_true(!$check['cleared'], 'no reminder to remove');
	pg_assert_same(null, $check['clean']['due_time'], 'due time cleared');
}

// The date is cleared and another reminder is given: refused as before.
function test_ws_task_clearing_the_due_date_with_a_new_reminder_is_refused()
{
	$check = ws_task_reminder_check(array('due_date' => '', 'remind_minutes' => '1440'), ws_task_reminder_due_cleared_test_task(), null);

	pg_assert_true(!$check['ok'], 'refused');
	pg_assert_same('remind_minutes', $check['field'], 'on the reminder');
}

// A new task with a reminder and no date is refused.
function test_ws_task_new_task_with_reminder_and_no_date_is_refused()
{
	$check = ws_task_reminder_check(array('title' => 'Call back', 'remind_minutes' => '60'), null, null);

	pg_assert_true(!$check['ok'], 'refused');
	pg_assert_same('remind_minutes', $check['field'], 'on the reminder');
}

// A write that keeps the date, or a task that had none, clears nothing.
function test_ws_task_reminder_kept_when_the_date_stays()
{
	$task = ws_task_reminder_due_cleared_test_task();

	pg_assert_true(!ws_task_reminder_clears_with_due(array('title' => 'New title'), $task, '2026-12-20'), 'date untouched');
	pg_assert_true(!ws_task_reminder_clears_with_due(array('due_date' => '2026-12-21'), $task, '2026-12-21'), 'date moved');
	pg_assert_true(!ws_task_reminder_clears_with_due(array('due_date' => ''), array('due_date' => null, 'remind_minutes' => null), null), 'no date before');
	pg_assert_true(!ws_task_reminder_clears_with_due(array('due_date' => ''), null, null), 'a new task');
	pg_assert_true(ws_task_reminder_clears_with_due(array('due_date' => '', 'remind_minutes' => ''), $task, null), 'the reminder emptied too');
}

// The update writes the cleared reminder, works the moment out again and
// turns "Remind on every repeat" off.
function test_ws_task_update_removes_the_reminder_moment_and_the_series_flag()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
	$start = strpos($source, 'function ws_task_update(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, "ws_task_reminder_series_set(\$task['id'], false)") !== false, 'series flag off');
	pg_assert_true(strpos($body, "'reminder_cleared'") !== false, 'the caller is told');
}
