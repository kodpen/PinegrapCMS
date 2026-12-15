<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the feeds of the site's calendar pages in get_page.php: the RSS
 * feed of a calendar view page (?rss=true) and the .ics file of a calendar
 * event view page (?icalendar=true).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of get_page.php from the RSS answer of a calendar view page to
// the next page type's case.
function calendar_view_feed_test_rss_case()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$start = strpos($source, "case 'calendar view':");
	$end = ($start === false) ? false : strpos($source, "case 'catalog':", $start);

	return (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);
}

// A calendar view page with no calendar chosen feeds no event: the feed
// reads only the events of the page's own calendars.
function test_calendar_view_feed_query_needs_a_calendar()
{
	pg_assert_same(null, pg_calendar_view_feed_events_query(array()));
	pg_assert_same(null, pg_calendar_view_feed_events_query(array('', '0')));
}

function test_calendar_view_feed_query_reads_published_events_of_the_calendars()
{
	$query = pg_calendar_view_feed_events_query(array('4', '9', '4'));

	pg_assert_true(is_array($query), 'a query for two calendars');
	pg_assert_same(array('4', '9'), $query[1], 'each calendar once');
	pg_assert_contains("calendar_events.published = '1'", $query[0]);
	pg_assert_contains('calendar_events_calendars_xref.calendar_id IN (?, ?)', $query[0]);
}

function test_calendar_view_feed_uses_the_calendar_query()
{
	$case = calendar_view_feed_test_rss_case();

	pg_assert_true($case !== '', 'calendar view feed not found');
	pg_assert_contains('pg_calendar_view_feed_events_query(', $case);
	pg_assert_false(strpos($case, '$sql_where') !== false, 'the feed builds its own calendar condition');
}

// While Calendars is switched off (Site Settings > Features) the calendar
// view page draws nothing, and its feed lists no event either: the check
// comes before the events are read.
function test_calendar_view_feed_refused_while_calendars_off()
{
	$case = calendar_view_feed_test_rss_case();
	$check = strpos($case, "pg_sw_feature_off('calendar_view') !== ''");

	pg_assert_true($check !== false, 'no Calendars feature check in the feed');
	pg_assert_true($check < strpos($case, 'pg_calendar_view_feed_events_query('), 'feature check after the events are read');
}

// A stored repeat type the calendar cannot expand (an empty value) feeds
// the event once, as the calendar view shows it, not once per repeat on
// the same date.
function test_calendar_repeat_count_only_for_a_known_type()
{
	pg_assert_same(5, pg_calendar_repeat_count('5', 'week'));
	pg_assert_same(3, pg_calendar_repeat_count(3, 'day'));
	pg_assert_same(0, pg_calendar_repeat_count('5', ''));
	pg_assert_same(0, pg_calendar_repeat_count('5', 'fortnight'));
	pg_assert_same(0, pg_calendar_repeat_count('-2', 'month'));
}

function test_calendar_view_feed_counts_repeats_of_a_known_type()
{
	$case = calendar_view_feed_test_rss_case();

	pg_assert_contains("pg_calendar_repeat_count(\$calendar_event['recurrence_number'], \$calendar_event['recurrence_type'])", $case);
}

// The .ics answer of a calendar event view page builds its calendar check
// from pg_calendar_event_view_calendar_condition(), like the page itself:
// an event in no calendar is refused as not allowed instead of building
// "WHERE AND", which failed with "Query failed.".
function test_calendar_event_ics_checks_calendars_through_the_condition()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$branch = strpos($source, "\$_GET['icalendar'] == 'true'");

	pg_assert_true($branch !== false, 'iCalendar branch not found');

	$ics = substr($source, $branch, (int) strpos($source, 'pg_calendar_event_ics(', $branch) - $branch);

	pg_assert_contains('pg_calendar_event_view_calendar_condition(', $ics);
	pg_assert_false(strpos($ics, '$where_calendar_id') !== false, 'the answer builds its own calendar condition');
}
