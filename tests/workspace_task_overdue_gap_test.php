<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tasks a late overdue run still acts on
 * (ws_task_overdue_stretch() in includes/workspace/reminders.php): the
 * people are told of the last two days only, the flows and board rules that
 * wait for a task to go overdue start for every task since the last run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/reminders.php');

// A run minutes after the last: what went overdue between them, both ways.
function test_ws_task_overdue_stretch_on_time()
{
	$now = mktime(12, 0, 0, 12, 10, 2026);
	$stretch = ws_task_overdue_stretch($now - 300, $now);

	pg_assert_same($now - 300, $stretch['events'], 'events since the last run');
	pg_assert_same($now - 300, $stretch['notices'], 'notices since the last run');
}

// Five days without a run: the events of all five, the notices of two.
function test_ws_task_overdue_stretch_after_five_days()
{
	$now = mktime(12, 0, 0, 12, 10, 2026);
	$stretch = ws_task_overdue_stretch($now - (5 * 86400), $now);

	pg_assert_same($now - (5 * 86400), $stretch['events'], 'a flow waiting for the task starts, however late');
	pg_assert_same($now - WS_TASK_OVERDUE_LOOKBACK, $stretch['notices'], 'nobody is woken about old news');
}

// A site switched off for months does not start its flows for all of them.
function test_ws_task_overdue_stretch_after_months()
{
	$now = mktime(12, 0, 0, 12, 10, 2026);
	$stretch = ws_task_overdue_stretch($now - (200 * 86400), $now);

	pg_assert_same($now - WS_TASK_OVERDUE_EVENT_LOOKBACK, $stretch['events'], 'thirty days of events at most');
}
