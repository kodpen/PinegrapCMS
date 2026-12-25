<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a change of a repeating event through the external API (POST
 * /calendars/events/{id}) does to its cancelled dates: a new clock time or
 * end keeps them, a new first day clears them, as Edit Calendar Event does.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');

// A class every Monday at 18:00.
function api_calendar_event_repeats_test_row()
{
	return array('id' => '7', 'start_time' => '2027-07-05 18:00:00', 'end_time' => '2027-07-05 19:00:00');
}

function test_api_calendar_event_keeps_cancelled_dates_on_a_new_clock_time()
{
	$row = api_calendar_event_repeats_test_row();

	pg_assert_false(api_calendar_event_repeats_moved($row, '2027-07-05 18:30:00'), '18:00 to 18:30: date 3 stays cancelled');
	pg_assert_false(api_calendar_event_repeats_moved($row, '2027-07-05 18:00:00'), 'a new end alone keeps the start');
	pg_assert_false(api_calendar_event_repeats_moved($row, '2027-07-05 00:00:00'), 'turned into an all-day event on the same day');
}

function test_api_calendar_event_clears_cancelled_dates_on_a_new_first_day()
{
	$row = api_calendar_event_repeats_test_row();

	pg_assert_true(api_calendar_event_repeats_moved($row, '2027-07-06 18:00:00'), 'the next day');
	pg_assert_true(api_calendar_event_repeats_moved($row, '2027-07-12 18:00:00'), 'the next week: the numbers shift by one');
}

function test_api_calendar_event_name_alone_keeps_cancelled_dates()
{
	pg_assert_false(api_calendar_event_repeats_moved(api_calendar_event_repeats_test_row(), null), 'no time sent');
}

// The count the dry run gives and the delete both follow that answer, not
// any change of the times.
function test_api_calendar_events_update_asks_whether_the_repeats_moved()
{
	$source = pg_test_function_source('api_calendar_events_update');

	pg_assert_contains("\$skipped = api_calendar_event_repeats_moved(\$row, isset(\$set['start_time']) ? \$set['start_time'] : null)", $source, 'the count asks the shared rule');
	pg_assert_same(0, preg_match('/\$skipped\s*=\s*\$moved/', $source), 'not any change of the times');
	pg_assert_same(1, substr_count($source, 'DELETE FROM calendar_event_exceptions'), 'one delete');
	pg_assert_true(strpos($source, 'if ($skipped > 0) {') < strpos($source, 'DELETE FROM calendar_event_exceptions'), 'under the count');
	pg_assert_contains('pg_calendar_event_exceptions_moved(', pg_test_function_source('api_calendar_event_repeats_moved'), 'the event screen\'s function decides');
}
