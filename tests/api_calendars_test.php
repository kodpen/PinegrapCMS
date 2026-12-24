<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's calendar presenters in
 * includes/api/resources/calendars.php: the repeat rule read from the event
 * row's columns, and the stored wall-clock times written with the site offset.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');

// An event row with every repeat column at the event screen's defaults.
function api_calendars_test_row($overrides = array())
{
	return array_merge(array(
		'recurrence' => '0', 'recurrence_number' => '0', 'recurrence_type' => '',
		'recurrence_month_type' => 'day_of_the_month',
		'recurrence_day_sun' => '0', 'recurrence_day_mon' => '0', 'recurrence_day_tue' => '0',
		'recurrence_day_wed' => '0', 'recurrence_day_thu' => '0', 'recurrence_day_fri' => '0',
		'recurrence_day_sat' => '0',
	), $overrides);
}

function test_api_calendars_one_off_event_has_no_rule()
{
	pg_assert_same(null, api_calendar_event_recurrence(api_calendars_test_row()), 'no repeat');
}

function test_api_calendars_daily_rule_lists_its_days()
{
	$rule = api_calendar_event_recurrence(api_calendars_test_row(array(
		'recurrence' => '1', 'recurrence_number' => '4', 'recurrence_type' => 'day',
		'recurrence_day_mon' => '1', 'recurrence_day_thu' => '1',
	)));

	pg_assert_same('day', $rule['unit'], 'unit');
	pg_assert_same(4, $rule['times'], 'times');
	pg_assert_same(array('mon', 'thu'), $rule['days'], 'days');
	pg_assert_same(null, $rule['month_by'], 'month_by only for a monthly repeat');
}

// The calendar repeats a weekly event every seven days from its start and
// never reads the weekday columns for it (get_calendar_event() and the
// widget's expansion), so a rule that listed them would make a client draw
// the event on every listed weekday.
function test_api_calendars_weekly_rule_has_no_days()
{
	$rule = api_calendar_event_recurrence(api_calendars_test_row(array(
		'recurrence' => '1', 'recurrence_number' => '4', 'recurrence_type' => 'week',
		'recurrence_day_sun' => '1', 'recurrence_day_mon' => '1', 'recurrence_day_tue' => '1',
		'recurrence_day_wed' => '1', 'recurrence_day_thu' => '1', 'recurrence_day_fri' => '1',
		'recurrence_day_sat' => '1',
	)));

	pg_assert_same('week', $rule['unit'], 'unit');
	pg_assert_same(4, $rule['times'], 'times');
	pg_assert_same(null, $rule['days'], 'a weekly repeat keeps the weekday of its start');
}

function test_api_calendars_monthly_rule_says_how_it_lands()
{
	$by_date = api_calendar_event_recurrence(api_calendars_test_row(array(
		'recurrence' => '1', 'recurrence_number' => '2', 'recurrence_type' => 'month',
	)));

	$by_weekday = api_calendar_event_recurrence(api_calendars_test_row(array(
		'recurrence' => '1', 'recurrence_number' => '2', 'recurrence_type' => 'month',
		'recurrence_month_type' => 'day_of_the_week',
	)));

	pg_assert_same('date', $by_date['month_by'], 'same date each month');
	pg_assert_same('weekday', $by_weekday['month_by'], 'same weekday of the same week');
	pg_assert_same(null, $by_date['days'], 'days only for a daily repeat');
}

function test_api_calendars_time_carries_the_site_offset()
{
	$zone = date_default_timezone_get();

	date_default_timezone_set('Europe/Istanbul');

	pg_assert_same('2026-10-13T09:30:00+03:00', api_calendar_time('2026-10-13 09:30:00'), 'wall clock with offset');
	pg_assert_same(null, api_calendar_time('0000-00-00 00:00:00'), 'the table default is no time');
	pg_assert_same(null, api_calendar_time(''), 'empty');

	date_default_timezone_set($zone);
}

function test_api_calendars_written_times_follow_the_event_screen()
{
	$zone = date_default_timezone_get();

	date_default_timezone_set('Europe/Istanbul');

	$start = strtotime('2026-11-01 10:00:00');
	$end = strtotime('2026-11-01 12:00:00');

	pg_assert_same(array('2026-11-01 10:00:00', '2026-11-01 12:00:00'), api_calendar_event_times($start, $end, false), 'timed event as sent');
	pg_assert_same(null, api_calendar_event_times($start, $start, false), 'a timed event ends after it starts');
	pg_assert_same(array('2026-11-01 00:00:00', '2026-11-01 23:59:00'), api_calendar_event_times($start, $end, true), 'all day covers the whole day');
	pg_assert_same(array('2026-11-01 00:00:00', '2026-11-03 23:59:00'), api_calendar_event_times($start, strtotime('2026-11-03'), true), 'all day runs to the end of its last day');
	pg_assert_same(null, api_calendar_event_times($start, strtotime('2026-10-31 23:00:00'), true), 'an all-day event cannot end the day before');

	date_default_timezone_set($zone);
}

// GET /calendars/events/{id} lists every calendar the event is on, those
// hidden from a user-role owner too, so a client that sends calendar_ids
// back as it read them must not be refused for a calendar the event is
// already on.
function test_api_calendars_ids_sent_back_keep_hidden_calendars()
{
	// Calendars 1, 2 and 3 exist; the owner may open 1 and 2; the event is on 2 and 3.
	pg_assert_same(0, api_calendar_ids_refused(array(2, 3), array(1, 2, 3), array(1, 2), array(2, 3)), 'a hidden calendar the event is on');
	pg_assert_same(3, api_calendar_ids_refused(array(1, 3), array(1, 2, 3), array(1, 2), array()), 'a hidden calendar the event is not on');
	pg_assert_same(9, api_calendar_ids_refused(array(1, 9), array(1, 2, 3), null, array(9)), 'a calendar that does not exist');
	pg_assert_same(0, api_calendar_ids_refused(array(1, 3), array(1, 2, 3), null, array()), 'a manager opens every calendar');
}

// An owner without the publishing right is refused only what would publish
// an event or change when it leaves the published calendar: published=false,
// or unpublish_days as stored (45 on a new event), is what GET answers and a
// client may send back.
function test_api_calendars_publish_refused_only_for_a_change()
{
	pg_assert_same(false, api_calendar_publish_fields_change(array('published' => false), null), 'unpublished on create');
	pg_assert_same(false, api_calendar_publish_fields_change(array('unpublish_days' => 45), null), 'the starting value on create');
	pg_assert_same(true, api_calendar_publish_fields_change(array('published' => true), null), 'published on create');
	pg_assert_same(true, api_calendar_publish_fields_change(array('unpublish_days' => 10), null), 'another value on create');
	pg_assert_same(false, api_calendar_publish_fields_change(array('published' => false, 'unpublish_days' => 30), array('published' => '0', 'unpublish_days' => '30')), 'sent back as stored');
	pg_assert_same(true, api_calendar_publish_fields_change(array('unpublish_days' => 0), array('published' => '0', 'unpublish_days' => '30')), 'a changed value');
	pg_assert_same(false, api_calendar_publish_fields_change(array('name' => 'x'), array('published' => '0', 'unpublish_days' => '30')), 'nothing about publishing');
}

// An event stored without an end (0000-00-00 00:00:00) was left out of
// upcoming=1 also before it began: it counts by its start.
function test_api_calendars_upcoming_reads_the_later_of_start_and_end()
{
	pg_assert_same(
		"(GREATEST(calendar_events.start_time, calendar_events.end_time) >= '2026-12-23 18:00:00' OR calendar_events.recurrence = '1')",
		api_calendar_events_upcoming_sql(strtotime('2026-12-23 18:00:00'))
	);
}
