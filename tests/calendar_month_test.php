<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the month of the panel's Calendars screen
 * (includes/fn/calendar_month.php) on the shared grid: on which days an
 * occurrence stands, the chips, "N more", what a person may open or remove,
 * and that the site's and the dashboard's calendars keep their own table.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_month.php');

/**
 * An occurrence as get_calendar() hands it to the month.
 */
function calendar_month_test_row($id, $first, $last, $more = array())
{
	return $more + array(
		'id' => $id, 'name' => 'Event ' . $id, 'published' => '1', 'all_day' => '0',
		'event_start_date' => $first, 'event_end_date' => $last,
		'recurring_event' => 0, 'recurrence_number' => 0, 'hidden_exception' => '0', 'reservations' => '0',
	);
}

/**
 * The parts the screen reads for one occurrence.
 */
function calendar_month_test_details($event)
{
	return array('clock' => '09:00', 'range' => 'Long date', 'open' => null);
}

function calendar_month_test_html($rows, $user = array('role' => 1), $add = true)
{
	return pg_calendar_month_html('2026-02', $rows, array(
		'user' => $user, 'link' => '/pinegrap/edit_calendar_event.php', 'calendar_id' => '7',
		'day_add' => $add, 'today' => '2026-02-10', 'first_day' => 1, 'details' => 'calendar_month_test_details',
	));
}

/**
 * One day's cell of the drawn month.
 */
function calendar_month_test_cell($html, $place)
{
	// The class stands before the role: a day's marks are the end of the part
	// before its own.
	$cells = explode('role="listitem"', $html);
	return $cells[$place + 1] ?? '';
}

function test_calendar_month_last_day_of_an_occurrence()
{
	pg_assert_same('2026-02-05', pg_calendar_occurrence_last_day('2026-02-05', '2026-02-05 09:00:00', '2026-02-05 10:00:00', '0'));
	pg_assert_same('2026-02-07', pg_calendar_occurrence_last_day('2026-02-05', '2026-02-05 09:00:00', '2026-02-07 10:00:00', '0'));
	// A repeat keeps the event's number of days, over a month's end too.
	pg_assert_same('2026-03-02', pg_calendar_occurrence_last_day('2026-02-28', '2026-01-28 09:00:00', '2026-01-30 10:00:00', '0'));
	// One that ends at midnight takes no part of the day it ends on.
	pg_assert_same('2026-02-05', pg_calendar_occurrence_last_day('2026-02-05', '2026-02-05 20:00:00', '2026-02-06 00:00:00', '0'));
	pg_assert_same('2026-02-06', pg_calendar_occurrence_last_day('2026-02-05', '2026-02-05 00:00:00', '2026-02-06 23:59:00', '1'));
	pg_assert_same('2026-02-06', pg_calendar_occurrence_last_day('2026-02-05', '2026-02-05 00:00:00', '2026-02-06 00:00:00', '1'));
	// An end before the start stays on the start's day.
	pg_assert_same('2026-02-05', pg_calendar_occurrence_last_day('2026-02-05', '2026-02-05 09:00:00', '2026-02-01 10:00:00', '0'));
}

function test_calendar_month_event_stands_on_each_of_its_days()
{
	$days = pg_calendar_occurrences_by_day(array(
		calendar_month_test_row(1, '2026-01-20', '2026-02-02'),
		calendar_month_test_row(2, '2026-02-02', '2026-02-04'),
		calendar_month_test_row(3, '2026-02-04', '2026-02-04'),
	), array('2026-02-01', '2026-02-02', '2026-02-03', '2026-02-04', '2026-02-05'));

	$ids = array_map(function ($rows) {
		return array_column($rows, 'id');
	}, $days);

	pg_assert_same(array('2026-02-01' => array(1), '2026-02-02' => array(1, 2), '2026-02-03' => array(2), '2026-02-04' => array(2, 3)), $ids);
}

function test_calendar_month_draws_whole_weeks_and_the_neighbour_days_events()
{
	// February 2026 starts on a Sunday: the first row opens on 26 January.
	$html = calendar_month_test_html(array(calendar_month_test_row(4, '2026-01-28', '2026-01-28')));

	pg_assert_same(35, substr_count($html, 'role="listitem"'));
	pg_assert_contains('ws-cal-out', calendar_month_test_cell($html, 1));
	pg_assert_contains('Event 4', calendar_month_test_cell($html, 2));
	pg_assert_contains('add_calendar_event.php?date=2026-01-28&amp;calendar_id=7', calendar_month_test_cell($html, 2));
}

function test_calendar_month_chip_names_its_clock_on_the_first_day_only()
{
	$html = calendar_month_test_html(array(calendar_month_test_row(5, '2026-02-02', '2026-02-03', array('recurrence_number' => 2, 'recurring_event' => 3))));
	$first = calendar_month_test_cell($html, 7);
	$second = calendar_month_test_cell($html, 8);

	pg_assert_contains('09:00', $first);
	pg_assert_false(strpos($second, '09:00') !== false);

	foreach (array($first, $second) as $cell) {
		pg_assert_contains('href="/pinegrap/edit_calendar_event.php?id=5&amp;recurrence_number=2"', $cell);
		pg_assert_contains('title="Event 5 · Long date"', $cell);
		pg_assert_contains('update_calendar_event_exception.php?action=create&amp;calendar_event_id=5&amp;recurrence_number=2', $cell);
	}
}

function test_calendar_month_escapes_a_name()
{
	$html = calendar_month_test_html(array(calendar_month_test_row(6, '2026-02-02', '2026-02-02', array('name' => '<b>"x"</b>'))));

	pg_assert_false(strpos($html, '<b>') !== false);
}

function test_calendar_month_lists_the_rest_behind_more()
{
	$rows = array();

	for ($id = 1; $id <= PG_CALENDAR_MONTH_SHOWN + 2; $id++) {
		$rows[] = calendar_month_test_row($id, '2026-02-02', '2026-02-02');
	}

	$cell = calendar_month_test_cell(calendar_month_test_html($rows), 7);
	list($shown, $rest) = explode('<details', $cell);

	pg_assert_same(PG_CALENDAR_MONTH_SHOWN, substr_count($shown, 'class="ws-cal-event '));
	pg_assert_same(2, substr_count($rest, 'class="ws-cal-event '));
	pg_assert_contains(h(lang(array('string' => '{var:1} more', 'vars' => array(pg_format_number(2, 0))))) . '</summary>', $rest);

	array_pop($rows);
	array_pop($rows);
	pg_assert_false(strpos(calendar_month_test_html($rows), '<details') !== false);
}

function test_calendar_month_rights_of_an_event()
{
	$published = array('published' => '1');
	$draft = array('published' => '0');
	$writer = array('role' => 3, 'publish_calendar_events' => false);

	pg_assert_same(array('opens' => true, 'changes' => true), pg_calendar_event_panel_rights($published, array('role' => 2, 'publish_calendar_events' => false)));
	pg_assert_same(array('opens' => true, 'changes' => true), pg_calendar_event_panel_rights($published, array('role' => 3, 'publish_calendar_events' => true)));
	pg_assert_same(array('opens' => false, 'changes' => false), pg_calendar_event_panel_rights($published, $writer));
	pg_assert_same(array('opens' => true, 'changes' => true), pg_calendar_event_panel_rights($draft, $writer));

	$row = calendar_month_test_row(8, '2026-02-02', '2026-02-02', array('recurring_event' => 3));
	$html = calendar_month_test_html(array($row), $writer, false);
	pg_assert_contains('Event 8', $html);
	pg_assert_false(strpos($html, '<a ') !== false, 'a person who may not publish reads a published event');
}

function test_calendar_month_marks_removed_and_unpublished()
{
	$html = calendar_month_test_html(array(calendar_month_test_row(9, '2026-02-02', '2026-02-02', array('published' => '0', 'hidden_exception' => '1', 'recurring_event' => 3))));

	pg_assert_contains('class="calendar_event_exception"', $html);
	pg_assert_contains(h(lang('Removed')) . ': </span>', $html);
	pg_assert_contains(pg_calendar_unpublished_mark(), $html);
	pg_assert_contains('action=delete&amp;calendar_event_id=9', $html);
}

function test_calendar_month_chip_says_its_state_in_its_one_tooltip()
{
	$details = array('clock' => '', 'range' => 'Long date', 'open' => null);
	$user = array('role' => 0, 'publish_calendar_events' => true);
	$chip = function ($values, $open = null) use ($details, $user) {
		return pg_calendar_month_chip_html(calendar_month_test_row(9, '2026-02-02', '2026-02-02', $values), '2026-02-02', array('open' => $open) + $details, $user, '/e.php');
	};

	$html = $chip(array('published' => '0'));
	pg_assert_contains('title="' . h(lang('Not published')) . ' · Event 9 · Long date"', $html);
	pg_assert_same(1, substr_count($html, 'title='), 'one tooltip');

	pg_assert_contains('title="' . h(lang('Removed')) . ' · Event 9 · Long date"', $chip(array('hidden_exception' => '1')));
	pg_assert_contains('title="Event 9 · Long date"', $chip(array()));

	$html = $chip(array(), false);
	pg_assert_contains('title="' . h(lang('Reservations closed')) . ' · Event 9 · Long date"', $html);
	pg_assert_contains('pg-cal-avail is-closed', $html);
	pg_assert_same(1, substr_count($html, 'title='), 'one tooltip beside the dot too');

	// The button that removes a date names the date, not its state.
	pg_assert_contains('title="' . h(lang('Remove')) . ' · Event 9 · Long date"', $chip(array('published' => '0', 'recurring_event' => 3)));
}

// The dashboard's small table: a star on each day of the month an event
// stands on, none for a removed repeat.
function test_calendar_small_month_marks_each_day_of_an_event()
{
	$row = function ($id, $first, $last, $removed = '0') {
		return array('id' => $id, 'event_start_date' => $first, 'event_end_date' => $last, 'hidden_exception' => $removed);
	};
	$days = pg_calendar_small_month_days(array(
		$row(1, '2027-01-29', '2027-02-02'),
		$row(2, '2027-02-02', '2027-02-02'),
		$row(3, '2027-02-27', '2027-03-04'),
		$row(4, '2027-02-10', '2027-02-11', '1'),
	), '2027', '02');
	$ids = array_map(function ($on_day) {
		return array_column($on_day, 'id');
	}, $days);

	pg_assert_same(array(1 => array(1), 2 => array(1, 2), 27 => array(3), 28 => array(3)), $ids);
	pg_assert_same(array(), pg_calendar_small_month_days(array(), 2028, 2), 'no event');
	pg_assert_same(array(29), array_keys(pg_calendar_small_month_days(array($row(5, '2028-02-29', '2028-03-01')), 2028, 2)), 'a leap day');
}

function test_calendar_small_month_is_what_the_dashboard_card_draws()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');

	pg_assert_contains('$days = pg_calendar_small_month_days($events, $start_year, $start_month);', $source);
	pg_assert_contains('$last_day_known = $by_day || $output_minimal_calendar || $site_by_day;', $source, 'the card asks for the last day');
	pg_assert_contains('$event_end_date = $last_day_known ? pg_calendar_occurrence_last_day(', $source, 'the card knows the last day');
}

function test_calendar_month_is_only_the_panel_screens()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');

	// The site's pages (no user is handed in) and the dashboard's small table
	// keep their own markup, the calendar widget's rows an event on its first
	// day; a panel user's rows carry the event's last day, as the screen's.
	pg_assert_contains("\$by_day = \$user && !\$output_minimal_calendar && (\$view != 'upcoming');", $source);
	$widget = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("get_calendar(\$calendar_id ?: '', \$calendars, 'upcoming', 'published', '',", $widget);
	pg_assert_contains("get_calendar(\$calendar_id ?: '', \$calendars, 'monthly', 'published', '',", $widget);
	pg_assert_contains('class="software_monthly_calendar"', $source);
	pg_assert_contains('class="monthly_calendar"', $source);
}

// On a phone only the days that hold an event are drawn: a month without any
// says so instead of leaving the box empty.
function test_calendar_month_says_when_it_holds_no_event()
{
	$none = 'class="pg-calmonth-none';

	pg_assert_contains($none, calendar_month_test_html(array()));
	// An event of a neighbour month's day is not drawn there either.
	pg_assert_contains($none, calendar_month_test_html(array(calendar_month_test_row(4, '2026-01-28', '2026-01-28'))));
	pg_assert_false(strpos(calendar_month_test_html(array(calendar_month_test_row(4, '2026-01-28', '2026-02-01'))), $none) !== false);
}

// The seven days stood in a box that scrolled sideways on a phone.
function test_calendar_month_is_one_column_on_a_phone()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$start = strpos($css, '/* The Calendars screen on a phone:');
	pg_assert_true($start !== false);
	$phone = substr($css, $start, strpos($css, '/* Weekly list: one card per day. */', $start) - $start);

	pg_assert_contains('@media (max-width: 767.98px)', $phone);
	pg_assert_contains('grid-template-columns: minmax(0, 1fr);', $phone);
	pg_assert_contains('min-width: 0;', $phone);
	pg_assert_contains('.pg-calmonth .ws-cal-day:is(.is-empty, .ws-cal-out)', $phone);
	// The button that removes a date is as large as a finger.
	pg_assert_contains('width: var(--pg-icon-button-touch);', $phone);
}
