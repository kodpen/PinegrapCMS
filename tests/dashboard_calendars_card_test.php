<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dashboard's Calendars card
 * (includes/dashboard/v2/cards/calendars.php): which occurrences it counts
 * and lists, and where an item opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/calendars.php');

// get_calendar() with a user hands back a removed repeat too (the panel's
// calendar strikes it through): the card counted it on its day and listed
// it among the events coming up.
function test_dashboard_calendars_card_leaves_removed_repeats_out()
{
	$event = array('event_start_date' => '2027-01-18', 'hidden_exception' => '0');

	pg_assert_true(pg_dashboard_v2_calendar_shown($event, '2026-12-21', '2027-01-24'));
	pg_assert_false(pg_dashboard_v2_calendar_shown(array('hidden_exception' => '1') + $event, '2026-12-21', '2027-01-24'));
	pg_assert_false(pg_dashboard_v2_calendar_shown($event, '2026-12-21', '2027-01-17'));
	pg_assert_false(pg_dashboard_v2_calendar_shown($event, '2027-01-19', '2027-02-24'));
}

// An item opened the event's first occurrence whatever repeat it was.
function test_dashboard_calendars_card_opens_the_occurrence()
{
	$user = array('role' => 2, 'publish_calendar_events' => false);

	pg_assert_same('edit_calendar_event.php?id=7', pg_dashboard_v2_calendar_event_url(array('id' => '7', 'recurrence_number' => 0, 'published' => '1'), $user));
	pg_assert_same('edit_calendar_event.php?id=7&recurrence_number=2', pg_dashboard_v2_calendar_event_url(array('id' => '7', 'recurrence_number' => 2, 'published' => '1'), $user));
}

// An event over several days was counted on its first day only, and one that
// began before the card's first week on none.
function test_dashboard_calendars_card_counts_an_event_on_each_of_its_days()
{
	$row = array('id' => '7', 'recurrence_number' => 0, 'hidden_exception' => '0', 'event_start_date' => '2026-12-18', 'event_end_date' => '2026-12-22');
	$repeat = array('id' => '8', 'event_start_date' => '2026-12-22', 'event_end_date' => '2026-12-22') + $row;
	$events = pg_dashboard_v2_calendar_occurrences(array(
		$row, $repeat, array('recurrence_number' => 1, 'event_start_date' => '2027-01-24', 'event_end_date' => '2027-01-26') + $repeat,
		array('id' => '9', 'hidden_exception' => '1') + $row,
		array('id' => '10', 'event_end_date' => '2026-12-20') + $row,
		// The months' whole weeks share days: a row is read twice.
		$row, $repeat,
	), '2026-12-21', '2027-01-24');

	pg_assert_same(array('7', '8', '8'), array_column($events, 'id'));
	pg_assert_same(array('2026-12-21' => 1, '2026-12-22' => 2, '2027-01-24' => 1), pg_dashboard_v2_calendar_counts($events, '2026-12-21', '2027-01-24'));
}

// An event that began before the card's first week and still runs.
function test_dashboard_calendars_card_shows_an_event_running_into_its_weeks()
{
	$event = array('event_start_date' => '2026-12-01', 'event_end_date' => '2026-12-21', 'hidden_exception' => '0');

	pg_assert_true(pg_dashboard_v2_calendar_shown($event, '2026-12-21', '2027-01-24'));
	pg_assert_false(pg_dashboard_v2_calendar_shown($event, '2026-12-22', '2027-01-24'));
}

// A user who may not publish events is refused at Edit Event on a published
// one; the card linked it all the same.
function test_dashboard_calendars_card_links_only_what_the_user_opens()
{
	$trainer = array('role' => 3, 'publish_calendar_events' => false);
	$event = array('id' => '7', 'recurrence_number' => 2, 'published' => '1');

	pg_assert_same('', pg_dashboard_v2_calendar_event_url($event, $trainer));
	pg_assert_same('edit_calendar_event.php?id=7&recurrence_number=2', pg_dashboard_v2_calendar_event_url(array('published' => '0') + $event, $trainer));
	pg_assert_same('edit_calendar_event.php?id=7&recurrence_number=2', pg_dashboard_v2_calendar_event_url($event, array('publish_calendar_events' => true) + $trainer));
	pg_assert_same('edit_calendar_event.php?id=7&recurrence_number=2', pg_dashboard_v2_calendar_event_url($event, array('role' => 2) + $trainer));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/calendars.php');
	pg_assert_true(strpos($source, 'pg_dashboard_v2_calendar_event_url($event, $user)') !== false);
}
