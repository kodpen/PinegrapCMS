<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the working calendar's public holiday calendars
 * (includes/workspace/workdays.php): how a calendar's answer is unpacked
 * and how a day read from it is stored.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');

// A compressed calendar is read; one that unpacks past the limit is not
// unpacked at all, so it cannot take the scheduled run's memory.
function test_workspace_working_calendar_unpack_is_bounded()
{
	if (!function_exists('gzencode')) {
		pg_assert_true(true);
		return;
	}

	$calendar = "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n";

	pg_assert_same($calendar, ws_holiday_feed_unpack(gzencode($calendar)));
	pg_assert_same($calendar, ws_holiday_feed_unpack($calendar));
	pg_assert_same('', ws_holiday_feed_unpack(gzencode('BEGIN:VCALENDAR' . str_repeat(' ', 9 * 1024 * 1024))));
}

// ws_events keeps unsigned times, so a yearly day whose calendar starts it
// before 1970 was refused by the database (or kept as 1 January 1970). It is
// stored on its own date in the first year read; other days stay as they are.
function test_workspace_working_calendar_old_yearly_day_is_stored_in_the_window()
{
	$new_year = ws_holiday_feed_stored_times(array('start' => '1900-01-01', 'end' => '1900-01-01', 'yearly' => true), '2025-11-03');
	pg_assert_same(array(strtotime('2025-01-01 00:00:00'), strtotime('2025-01-01 23:59:59')), $new_year);

	$leap = ws_holiday_feed_stored_times(array('start' => '1960-02-29', 'end' => '1960-03-01', 'yearly' => true), '2025-11-03');
	pg_assert_same(array(strtotime('2024-02-29 00:00:00'), strtotime('2024-03-01 23:59:59')), $leap);

	$recent = ws_holiday_feed_stored_times(array('start' => '2026-05-12', 'end' => '2026-05-13', 'yearly' => true), '2025-11-03');
	pg_assert_same(array(strtotime('2026-05-12 00:00:00'), strtotime('2026-05-13 23:59:59')), $recent);

	$once = ws_holiday_feed_stored_times(array('start' => '2025-12-31', 'end' => '2026-01-02', 'yearly' => false), '2025-11-03');
	pg_assert_same(array(strtotime('2025-12-31 00:00:00'), strtotime('2026-01-02 23:59:59')), $once);
}
