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
	pg_assert_same('edit_calendar_event.php?id=7', pg_dashboard_v2_calendar_event_url(array('id' => '7', 'recurrence_number' => 0)));
	pg_assert_same('edit_calendar_event.php?id=7&recurrence_number=2', pg_dashboard_v2_calendar_event_url(array('id' => '7', 'recurrence_number' => 2)));
}
