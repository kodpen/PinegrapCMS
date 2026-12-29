<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an event's Show Start Time and Show End Time in the calendar
 * widgets (includes/fn/widgets.php): a time that is switched off is printed
 * by none of the event tokens, as on the calendar pages.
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

// The four time tokens of one row of the Calendar View widget.
function _event_hidden_times($start_shown, $end_shown, $end = '2026-10-05 12:30:00', $with_detail = true)
{
	$event = array('id' => 1, 'name' => 'A', 'short_description' => '', 'event_start_date' => '2026-10-05', 'event_start_time' => '10:15:00',
		'show_start_time' => $start_shown, 'all_day' => 0, 'recurrence_number' => 0, 'calendars' => array());
	$detail = array('end_date_and_time' => $end, 'location' => '', 'show_start_time' => $start_shown, 'show_end_time' => $end_shown);
	$values = _pg_sw_calendar_event_values($event, $with_detail ? $detail : null, '', 'd.m.Y', array());

	return array($values['__event_time'], $values['__event_end_time'], $values['__event_time_range'], $values['__event_date_range']);
}

function test_event_hidden_times_calendar_row()
{
	$from = _pg_sw_time(mktime(10, 15, 0, 10, 5, 2026));
	$to = _pg_sw_time(mktime(12, 30, 0, 10, 5, 2026));
	$day = _pg_sw_long_date(mktime(10, 15, 0, 10, 5, 2026));

	pg_assert_same(array($from, $to, $from . ' – ' . $to, $day . ', ' . $from . ' – ' . $to), _event_hidden_times('1', '1'), 'both shown');
	pg_assert_same(array($from, '', $from, $day . ', ' . $from), _event_hidden_times('1', '0'), 'the end is hidden');
	pg_assert_same(array('', '', '', $day), _event_hidden_times('0', '0'), 'both hidden');

	$only_end = _event_hidden_times('0', '1');
	pg_assert_same(array('', $to), array_slice($only_end, 0, 2), 'the start is hidden');
	pg_assert_contains($to, $only_end[2]);
	pg_assert_contains($to, $only_end[3]);
	pg_assert_true(strpos(implode(' ', $only_end), $from) === false, 'the hidden start is nowhere');

	pg_assert_same(array('', '', '', ''), _event_hidden_times('0', '1', '', false), 'a row read without its end hides its start too');
}

function test_event_hidden_times_over_days()
{
	$from = _pg_sw_time(mktime(10, 15, 0, 10, 5, 2026));
	$to = _pg_sw_time(mktime(12, 30, 0, 10, 7, 2026));
	$days = array(_pg_sw_long_date(mktime(0, 0, 0, 10, 5, 2026)), _pg_sw_long_date(mktime(0, 0, 0, 10, 7, 2026)));
	$end = '2026-10-07 12:30:00';

	$range = function ($start_shown, $end_shown) use ($end) {
		$row = _event_hidden_times($start_shown, $end_shown, $end);
		return $row[3];
	};
	pg_assert_same($days[0] . ' – ' . $days[1] . ', ' . $from . ' – ' . $to, $range('1', '1'), 'both shown');
	pg_assert_same($days[0] . ', ' . $from . ' – ' . $days[1], $range('1', '0'), 'the end is hidden');
	pg_assert_same($days[0] . ' – ' . $days[1] . ', ' . $to, $range('0', '1'), 'the start is hidden');
	pg_assert_same($days[0] . ' – ' . $days[1], $range('0', '0'), 'both hidden');
}

// The switches reach the widgets: the event as get_calendar_event() and the
// daily view's reader give it, and the event widget's own values.
function test_event_hidden_times_are_read()
{
	$calendar = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	$get = substr($calendar, strpos($calendar, 'function get_calendar_event('));
	$get = substr($get, 0, strpos($get, 'function get_calendar_event_options('));
	pg_assert_contains("'show_end_time' => \$show_end_time", $get);

	$day = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_calendar_day.php');
	$details = substr($day, strpos($day, 'function pg_sw_calendar_occurrence_details('));
	pg_assert_contains('calendar_events.show_end_time', $details);

	$widgets = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$view = substr($widgets, strpos($widgets, 'function _render_system_widget_calendar_event_view('), 9000);
	foreach (array('show_start_time', 'show_end_time') as $switch) {
		pg_assert_contains($switch, $view, 'the event widget reads ' . $switch);
	}
}
