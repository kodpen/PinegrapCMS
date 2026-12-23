<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a calendar event that changes after places on it were reserved
 * (includes/fn/calendar_event_changed.php): which reserved dates no longer
 * take place, and the waiting messages that are cancelled.
 * No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

function calendar_event_changed_test_event($overrides = array())
{
	return $overrides + array(
		'published'               => '1',
		'recurrence'              => '1',
		'recurrence_type'         => 'week',
		'separate_reservations'   => '1',
		'total_recurrence_number' => '4',
	);
}

function test_calendar_event_changed_date_gone()
{
	$event = calendar_event_changed_test_event();

	pg_assert_true(pg_calendar_event_date_gone(false, 0, array()), 'a deleted event');
	pg_assert_false(pg_calendar_event_date_gone($event, 2, array()), 'a date of the series');
	pg_assert_true(pg_calendar_event_date_gone($event, 2, array(2)), 'a date removed from the calendar');
	pg_assert_true(pg_calendar_event_date_gone($event, 0, array(0)), 'the first date removed');
	pg_assert_true(pg_calendar_event_date_gone($event, 5, array()), 'a date past a shortened series');
	pg_assert_false(pg_calendar_event_date_gone(array('published' => '0') + $event, 2, array()), 'an unpublished event is not gone');

	$single = calendar_event_changed_test_event(array('recurrence' => '0', 'total_recurrence_number' => '0'));

	pg_assert_false(pg_calendar_event_date_gone($single, 0, array(0)), 'a single event, whatever it left behind');
	pg_assert_true(pg_calendar_event_date_gone($single, 3, array()), 'the third date of an event that no longer repeats');
}

function test_calendar_event_changed_whole_series_gone()
{
	$event = calendar_event_changed_test_event(array('separate_reservations' => '0', 'total_recurrence_number' => '1'));

	pg_assert_false(pg_calendar_event_date_gone($event, 0, array(0)), 'one date is left');
	pg_assert_true(pg_calendar_event_date_gone($event, 0, array(0, 1)), 'no date is left');
	pg_assert_false(pg_calendar_event_date_gone($event, 1, array()), 'a date reserved while the places were separate');
}

function test_calendar_event_changed_is_asked_where_events_are_saved()
{
	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$cancelled = strpos($job, 'pg_calendar_event_messages_cancel_gone(');

	pg_assert_true(($cancelled !== false) && ($cancelled < strpos($job, 'pg_email_campaigns_close_begun(time()')), 'before a begun event\'s message is closed and its follow-ups are made');
	pg_assert_true(($cancelled !== false) && ($cancelled < strpos($job, 'pg_email_retry_ready()')), 'before recipients are picked');
}
