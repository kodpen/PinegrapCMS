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
