<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the days the site's classic calendar page draws an event on
 * (get_calendar() in includes/fn/calendar.php): each of its days in the month
 * and in the week, once a day, its details read once a view; the upcoming
 * list and the rows of the calendar system widget keep one entry. The
 * calendars of the events drawn are read once for all of them.
 *
 * get_calendar() runs here as it is, in a namespace of its own whose stand-ins
 * answer its three queries and get_calendar_event() from an array.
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

if (!function_exists('PgClassicCalendar\get_calendar')) {
	$calendar_classic_page_source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	$calendar_classic_page_start = (int) strpos($calendar_classic_page_source, 'function get_calendar(');

	eval('namespace PgClassicCalendar;
		class db { public static $con; }
		class site {
			public static $events = array();
			public static $removed = array();
			public static $first_day = 1;
			public static $queries = 0;
			public static $details = array();
			public static $calendars_asked = array();
			public static $calendars = array();
			public static $dots = array();
		}
		function result($rows) { site::$queries++; return new \ArrayObject(array("rows" => $rows)); }
		function mysqli_query($con, $sql) {
			return result((strpos($sql, "calendar_event_exceptions") !== false) ? site::$removed : site::$events);
		}
		function pg_calendar_ids_of_events($ids) {
			site::$queries++;
			site::$calendars_asked[] = $ids;
			return site::$calendars + array_fill_keys($ids, array("3"));
		}
		function mysqli_fetch_assoc($result) {
			$rows = $result["rows"];
			$row = array_shift($rows);
			$result["rows"] = $rows;
			return $row;
		}
		function escape($text) { return $text; }
		function h($text) { return htmlspecialchars((string) $text); }
		function lang($text) { return $text; }
		function escape_url($text) { return $text; }
		function pg_tr_data_text($text) { return $text; }
		function pg_calendar_occurrence_availability($event, $detail, $user) { return site::$dots[$event["id"]] ?? ""; }
		function get_absolute_time($parts) { return "day " . date("Y-m-d", $parts["timestamp"]); }
		function pg_list_period_week_first_day() { return site::$first_day; }
		function pg_list_period_whole_weeks($period) { return \pg_list_period_whole_weeks($period, site::$first_day); }
		function get_calendar_event($id, $number) {
			site::$details[] = $id . "-" . $number;
			return array("time_range" => "at nine", "date_and_time_range" => "from to");
		}
		' . substr($calendar_classic_page_source, $calendar_classic_page_start, (int) strpos($calendar_classic_page_source, "\n}\n", $calendar_classic_page_start) + 3 - $calendar_classic_page_start));
}

/**
 * A stored event.
 */
function calendar_classic_page_event($id, $start, $end, $more = array())
{
	return $more + array(
		'id' => $id, 'name' => 'Event ' . $id, 'published' => '1', 'short_description' => '', 'all_day' => '0',
		'start_time' => $start, 'end_time' => $end, 'show_start_time' => '1',
		'recurrence_number' => '0', 'recurrence_type' => '',
		'recurrence_day_sun' => '0', 'recurrence_day_mon' => '0', 'recurrence_day_tue' => '0', 'recurrence_day_wed' => '0',
		'recurrence_day_thu' => '0', 'recurrence_day_fri' => '0', 'recurrence_day_sat' => '0',
		'recurrence_month_type' => '', 'reservations' => '0',
	);
}

/**
 * The view of the site's page for these events; $date is MM-DD-YYYY.
 */
function calendar_classic_page_view($events, $view, $date, $return = 'html', $first_day = 1, $removed = array())
{
	\PgClassicCalendar\site::$events = $events;
	\PgClassicCalendar\site::$removed = $removed;
	\PgClassicCalendar\site::$first_day = $first_day;
	\PgClassicCalendar\site::$queries = 0;
	\PgClassicCalendar\site::$details = array();
	\PgClassicCalendar\site::$calendars_asked = array();
	\PgClassicCalendar\site::$calendars = array();

	return \PgClassicCalendar\get_calendar('', array(array('id' => '3', 'name' => 'Town')), $view, 'published', '', $date, '/event', '', $return);
}

/**
 * The month's table: day of the month => the addresses its events open.
 */
function calendar_classic_page_month_days($html)
{
	$days = array();
	$table = substr($html, 0, (int) strpos($html, '</table>', (int) strpos($html, 'software_monthly_calendar')));

	foreach (array_slice(explode('class="calendar-day-wrapper">', $table), 1) as $cell) {
		preg_match_all('~href="/event\?id=([^"]+)"~', $cell, $links);

		if ($links[1]) {
			$days[(int) strip_tags(substr($cell, 0, (int) strpos($cell, '</div>')))] = array_map('html_entity_decode', $links[1]);
		}
	}

	return $days;
}

/**
 * The list under the day headings: Y-m-d => the addresses its events open.
 */
function calendar_classic_page_list_days($html)
{
	$days = array();

	foreach (array_slice(explode('<legend class="software_legend">day ', $html), 1) as $part) {
		preg_match_all('~href="/event\?id=([^"]+)"~', $part, $links);
		pg_assert_false(isset($days[substr($part, 0, 10)]), 'a day has one heading');
		$days[substr($part, 0, 10)] = array_map('html_entity_decode', $links[1]);
	}

	return $days;
}

function test_calendar_classic_page_month_draws_each_day_of_an_event()
{
	$html = calendar_classic_page_view(array(
		calendar_classic_page_event('1', '2027-02-10 09:00:00', '2027-02-12 17:00:00'),
		calendar_classic_page_event('2', '2027-02-11 10:00:00', '2027-02-11 11:00:00'),
	), 'monthly', '02-01-2027');

	pg_assert_same(array(10 => array('1'), 11 => array('1', '2'), 12 => array('1')), calendar_classic_page_month_days($html));
	pg_assert_same(array('2027-02-10' => array('1'), '2027-02-11' => array('1', '2'), '2027-02-12' => array('1')), calendar_classic_page_list_days($html), 'the list a phone gets');
}

// Its hour would read as the hour it begins on that later day.
function test_calendar_classic_page_month_writes_the_hour_on_the_first_day()
{
	$html = calendar_classic_page_view(array(calendar_classic_page_event('1', '2027-02-10 09:00:00', '2027-02-12 17:00:00')), '', '02-01-2027');

	pg_assert_same(1, substr_count($html, 'at nine'), 'the month');
	pg_assert_same(3, substr_count($html, 'from to'), 'the list says from when to when');
}

function test_calendar_classic_page_month_holds_an_event_that_reaches_over_its_ends()
{
	$html = calendar_classic_page_view(array(
		calendar_classic_page_event('1', '2027-01-20 09:00:00', '2027-02-02 17:00:00'),
		calendar_classic_page_event('2', '2027-02-27 09:00:00', '2027-03-05 17:00:00'),
		calendar_classic_page_event('3', '2027-01-20 09:00:00', '2027-01-31 17:00:00'),
	), 'monthly', '02-01-2027');

	pg_assert_same(array(1 => array('1'), 2 => array('1'), 27 => array('2'), 28 => array('2')), calendar_classic_page_month_days($html));
	pg_assert_same(array('2027-02-01', '2027-02-02', '2027-02-27', '2027-02-28'), array_keys(calendar_classic_page_list_days($html)));

	$html = calendar_classic_page_view(array(calendar_classic_page_event('1', '2026-12-20 09:00:00', '2027-02-05 17:00:00')), 'monthly', '01-01-2027');
	pg_assert_same(range(1, 31), array_keys(calendar_classic_page_month_days($html)), 'longer than the month');
}

function test_calendar_classic_page_event_that_ends_at_midnight()
{
	$html = calendar_classic_page_view(array(
		calendar_classic_page_event('1', '2027-02-10 20:00:00', '2027-02-11 00:00:00'),
		calendar_classic_page_event('2', '2027-02-15 20:00:00', '2027-02-16 02:00:00'),
		calendar_classic_page_event('3', '2027-02-20 00:00:00', '2027-02-21 00:00:00', array('all_day' => '1')),
	), 'monthly', '02-01-2027');

	pg_assert_same(array(10 => array('1'), 15 => array('2'), 16 => array('2'), 20 => array('3'), 21 => array('3')), calendar_classic_page_month_days($html));
}

// 1 February 2027 is a Monday, 31 January the Sunday before it.
function test_calendar_classic_page_week_follows_its_first_day()
{
	$event = calendar_classic_page_event('1', '2027-01-30 09:00:00', '2027-02-10 17:00:00');
	$turkish = pg_list_period_week_first_day('tr');
	$english = pg_list_period_week_first_day('en');
	pg_assert_same(array(1, 0), array($turkish, $english), 'a week from Monday and one from Sunday');

	$monday = calendar_classic_page_list_days(calendar_classic_page_view(array($event), 'weekly', '02-03-2027', 'html', $turkish));
	pg_assert_same(array('2027-02-01', '2027-02-02', '2027-02-03', '2027-02-04', '2027-02-05', '2027-02-06', '2027-02-07'), array_keys($monday));

	$sunday = calendar_classic_page_list_days(calendar_classic_page_view(array($event), 'weekly', '02-03-2027', 'html', $english));
	pg_assert_same(array('2027-01-31', '2027-02-01', '2027-02-02', '2027-02-03', '2027-02-04', '2027-02-05', '2027-02-06'), array_keys($sunday));

	$last = calendar_classic_page_list_days(calendar_classic_page_view(array($event), 'weekly', '02-08-2027', 'html', $turkish));
	pg_assert_same(array('2027-02-08', '2027-02-09', '2027-02-10'), array_keys($last), 'its last week');
}

// Every week from Friday to Sunday; the second weekend is removed.
function test_calendar_classic_page_repeating_event_of_several_days()
{
	$event = calendar_classic_page_event('1', '2027-02-05 09:00:00', '2027-02-07 17:00:00', array('recurrence_number' => '2', 'recurrence_type' => 'week'));
	$html = calendar_classic_page_view(array($event), 'monthly', '02-01-2027', 'html', 1, array(array('calendar_event_id' => '1', 'recurrence_number' => '1')));

	pg_assert_same(array(
		5 => array('1'), 6 => array('1'), 7 => array('1'),
		19 => array('1&recurrence_number=2'), 20 => array('1&recurrence_number=2'), 21 => array('1&recurrence_number=2'),
	), calendar_classic_page_month_days($html));
}

// Every week, ten days long: two dates of it share a day, each its own page.
function test_calendar_classic_page_dates_that_overlap_both_stand()
{
	$event = calendar_classic_page_event('1', '2027-02-01 09:00:00', '2027-02-10 17:00:00', array('recurrence_number' => '1', 'recurrence_type' => 'week'));
	$days = calendar_classic_page_month_days(calendar_classic_page_view(array($event), 'monthly', '02-01-2027'));

	pg_assert_same(array('1'), $days[7]);
	pg_assert_same(array('1', '1&recurrence_number=1'), $days[8]);
	pg_assert_same(array('1&recurrence_number=1'), $days[17]);
}

// An event in two of the page's calendars comes back from the query twice.
function test_calendar_classic_page_draws_an_event_once_a_day()
{
	$event = calendar_classic_page_event('1', '2027-02-10 00:00:00', '2027-02-11 23:59:00', array('all_day' => '1'));
	$html = calendar_classic_page_view(array($event, $event), 'monthly', '02-01-2027');

	pg_assert_same(array(10 => array('1'), 11 => array('1')), calendar_classic_page_month_days($html));
	pg_assert_same(array('2027-02-10' => array('1'), '2027-02-11' => array('1')), calendar_classic_page_list_days($html));
}

function test_calendar_classic_page_reads_no_more_for_more_days()
{
	foreach (array('monthly', 'weekly') as $view) {
		calendar_classic_page_view(array(calendar_classic_page_event('1', '2027-02-02 09:00:00', '2027-02-02 17:00:00')), $view, '02-02-2027');
		$queries = \PgClassicCalendar\site::$queries;
		calendar_classic_page_view(array(calendar_classic_page_event('1', '2027-02-02 09:00:00', '2027-02-28 17:00:00')), $view, '02-02-2027');

		pg_assert_same($queries, \PgClassicCalendar\site::$queries, $view);
		pg_assert_same(array('1-0'), \PgClassicCalendar\site::$details, $view . ': its details once');
	}
}

function test_calendar_classic_page_upcoming_list_names_it_once()
{
	$day = function ($days) {
		return date('Y-m-d', strtotime($days . ' days 12:00:00'));
	};
	$html = calendar_classic_page_view(array(
		calendar_classic_page_event('1', $day('-2') . ' 09:00:00', $day('+3') . ' 17:00:00'),
		calendar_classic_page_event('2', $day('+1') . ' 09:00:00', $day('+4') . ' 17:00:00'),
	), 'upcoming', '');

	pg_assert_same(1, substr_count($html, '?id=1"'), 'one that runs');
	pg_assert_same(1, substr_count($html, '?id=2"'), 'one to come');
}

// The calendar system widget finds the later days itself.
function test_calendar_classic_page_rows_of_the_widget_stay()
{
	$rows = calendar_classic_page_view(array(
		calendar_classic_page_event('1', '2027-01-30 09:00:00', '2027-02-02 17:00:00'),
		calendar_classic_page_event('2', '2027-02-10 09:00:00', '2027-02-12 17:00:00'),
	), 'monthly', '02-01-2027', 'array');

	pg_assert_same(array(array('2', '2027-02-10', '2027-02-10')), array_map(function ($row) {
		return array($row['id'], $row['event_start_date'], $row['event_end_date']);
	}, $rows));
}

/**
 * The upcoming list of these events with at most $number of them. They lie in
 * 2099, so they are to come whatever day the test runs on.
 */
function calendar_classic_page_upcoming($events, $number, $return, $calendars = array(), $removed = array())
{
	calendar_classic_page_view($events, 'monthly', '02-01-2027', 'array', 1, $removed);
	\PgClassicCalendar\site::$queries = 0;
	\PgClassicCalendar\site::$details = array();
	\PgClassicCalendar\site::$calendars_asked = array();
	\PgClassicCalendar\site::$calendars = $calendars;

	return \PgClassicCalendar\get_calendar('', array(array('id' => '3', 'name' => 'Town')), 'upcoming', 'published', '', '', '/event', $number, $return);
}

function test_calendar_classic_page_upcoming_reads_the_calendars_of_the_listed_events_once()
{
	$events = array();

	for ($i = 40; $i >= 1; $i--) {
		$events[] = calendar_classic_page_event((string) $i, '2099-03-' . sprintf('%02d', 1 + $i % 28) . ' 09:00:00', '2099-03-' . sprintf('%02d', 1 + $i % 28) . ' 10:00:00');
	}

	$rows = calendar_classic_page_upcoming($events, '3', 'array', array('28' => array('7', '3')));

	pg_assert_same(array('28', '1', '29'), array_column($rows, 'id'), 'the first three, by start and then id');
	pg_assert_same(array(array('7', '3'), array('3'), array('3')), array_column($rows, 'calendars'), 'in the order they were ticked');
	pg_assert_same(array(array('28', '1', '29')), \PgClassicCalendar\site::$calendars_asked, 'nothing is read for the 37 not listed');
	pg_assert_same(3, \PgClassicCalendar\site::$queries, 'the removed occurrences, the events, their calendars');

	$html = calendar_classic_page_upcoming($events, '3', 'html', array('28' => array('7', '3')));

	pg_assert_same(3, substr_count($html, 'href="/event?id='));
	pg_assert_same(2, substr_count($html, '<p class="row_'), 'two days, the 1st and the 2nd');
	pg_assert_same(2, substr_count($html, '</p>'));
	pg_assert_contains('<span class="calendar_7 calendar_3"><a href="/event?id=28">', $html);
}

function test_calendar_classic_page_upcoming_without_a_number_lists_them_all()
{
	$events = array(
		calendar_classic_page_event('1', '2099-03-02 09:00:00', '2099-03-02 10:00:00'),
		calendar_classic_page_event('2', '2099-03-01 09:00:00', '2099-03-01 10:00:00'),
	);

	foreach (array('', '0', '5') as $number) {
		pg_assert_same(array('2', '1'), array_column(calendar_classic_page_upcoming($events, $number, 'array'), 'id'), 'number ' . $number);
	}
}

// The join gives a row for each calendar an event is in.
function test_calendar_classic_page_an_event_of_two_calendars_is_listed_once()
{
	$event = calendar_classic_page_event('5', '2099-03-02 09:00:00', '2099-03-02 10:00:00');
	$other = calendar_classic_page_event('6', '2099-03-02 09:00:00', '2099-03-02 10:00:00');

	pg_assert_same(array('5', '6'), array_column(calendar_classic_page_upcoming(array($event, $other, $event, $other), '', 'array'), 'id'));
}

function test_calendar_classic_page_a_removed_occurrence_is_its_own_events_only()
{
	$weekly = array('recurrence_number' => '2', 'recurrence_type' => 'week');
	$rows = calendar_classic_page_upcoming(array(
		calendar_classic_page_event('5', '2099-03-02 09:00:00', '2099-03-02 10:00:00', $weekly),
		calendar_classic_page_event('6', '2099-03-03 09:00:00', '2099-03-03 10:00:00', $weekly),
	), '', 'array', array(), array(
		array('calendar_event_id' => '6', 'recurrence_number' => '0'),
		array('calendar_event_id' => '5', 'recurrence_number' => '1'),
		array('calendar_event_id' => '6', 'recurrence_number' => '2'),
	));
	$shown = array();

	foreach ($rows as $row) {
		$shown[] = $row['id'] . ':' . $row['recurrence_number'];
	}

	pg_assert_same(array('5:0', '6:1', '5:2'), $shown);
}

function test_calendar_ids_of_events_are_read_together()
{
	$asked = array();
	$fetch = function ($sql) use (&$asked) {
		$asked[] = preg_replace('/\s+/', ' ', $sql);

		return array(
			array('calendar_event_id' => '4', 'calendar_id' => '7'),
			array('calendar_event_id' => '9', 'calendar_id' => '1'),
			array('calendar_event_id' => '4', 'calendar_id' => '3'),
		);
	};

	pg_assert_same(array(4 => array('7', '3'), 9 => array('1')), pg_calendar_ids_of_events(array('4', '9', '4', '12'), $fetch), 'as the rows come, as texts');
	pg_assert_same(1, count($asked));
	pg_assert_contains('WHERE calendar_event_id IN (4,9,12)', $asked[0]);

	$asked = array();
	pg_assert_same(array(), pg_calendar_ids_of_events(array(), $fetch));
	pg_assert_same(array(), $asked, 'no event, no query');

	pg_calendar_ids_of_events(range(1, 2001), $fetch);
	pg_assert_same(3, count($asked), 'a thousand ids at a time');
}

// One line under every view, for the kinds of dot that view draws.
function test_calendar_classic_page_explains_the_dots_it_draws()
{
	$events = array(
		calendar_classic_page_event('1', '2027-02-10 09:00:00', '2027-02-10 17:00:00'),
		calendar_classic_page_event('2', '2027-02-24 09:00:00', '2027-02-24 17:00:00'),
	);
	$legend = function ($html) {
		return (string) substr($html, (int) strpos($html . '<p class="software_calendar_legend"', '<p class="software_calendar_legend"'));
	};
	$open = h(lang('Reservations open'));
	$closed = h(lang('Reservations closed'));

	pg_assert_same('', $legend(calendar_classic_page_view($events, 'monthly', '02-01-2027')), 'no event takes reservations');

	\PgClassicCalendar\site::$dots = array('1' => pg_calendar_availability_icon(true, false), '2' => pg_calendar_availability_icon(false, false));

	$month = $legend(calendar_classic_page_view($events, 'monthly', '02-01-2027'));
	$week = $legend(calendar_classic_page_view($events, 'weekly', '02-10-2027'));
	$upcoming = $legend(calendar_classic_page_view(array(calendar_classic_page_event('2', date('Y-m-d', strtotime('+2 days')) . ' 09:00:00', date('Y-m-d', strtotime('+2 days')) . ' 17:00:00')), 'upcoming', ''));
	\PgClassicCalendar\site::$dots = array();

	pg_assert_contains($open, $month);
	pg_assert_contains($closed, $month);
	pg_assert_contains($open, $week);
	pg_assert_false(strpos($week, $closed), 'the closed event is in another week');
	pg_assert_contains($closed, $upcoming);
}
