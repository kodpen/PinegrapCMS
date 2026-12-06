<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task reminder set whole days before the due time
 * (ws_task_remind_target() in includes/workspace/reminders.php): it goes at
 * the same clock time on the earlier day, also across a daylight saving
 * change; a lead in minutes or hours stays elapsed time.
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

// The target of a task due on $date at $time, worked out in Europe/Berlin.
function ws_task_reminder_dst_test_target($date, $time, $minutes)
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	$target = ws_task_remind_target(array('due_date' => $date, 'due_time' => $time, 'remind_minutes' => $minutes));
	$out = date('Y-m-d H:i', $target);
	date_default_timezone_set($zone);

	return $out;
}

// "1 day before" a task due the morning clocks go forward: 09:00 the day before.
function test_ws_task_reminder_day_lead_keeps_the_clock_time_in_spring()
{
	$got = ws_task_reminder_dst_test_target('2026-03-29', '09:00:00', 1440);
	pg_assert_true($got === '2026-03-28 09:00', 'spring: ' . $got);
}

// "2 days before" across the autumn change: 09:00 two days before.
function test_ws_task_reminder_day_lead_keeps_the_clock_time_in_autumn()
{
	$got = ws_task_reminder_dst_test_target('2026-10-26', '09:00:00', 2880);
	pg_assert_true($got === '2026-10-24 09:00', 'autumn: ' . $got);
}

// "3 hours before" stays three hours of elapsed time.
function test_ws_task_reminder_hour_lead_is_elapsed_time()
{
	$got = ws_task_reminder_dst_test_target('2026-03-29', '04:00:00', 180);
	pg_assert_true($got === '2026-03-29 00:00', 'hours: ' . $got);
}
