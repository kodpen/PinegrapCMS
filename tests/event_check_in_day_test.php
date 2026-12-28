<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Today, all entries" at the door
 * (includes/fn/event_check_in_day.php): which event dates begin on a day,
 * whose they are, whose ticket passes, early and late, midnight, the strip
 * and the day's statements.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

// An event as pg_check_in_day_events_sql() reads it: every day of March
// 2027 from ten to eleven, each date sold on its own.
function check_in_day_test_event($overrides = array())
{
	$event = array(
		'id' => '12', 'name' => 'Morning entry', 'start_time' => '2027-03-01 10:00:00', 'end_time' => '2027-03-01 11:00:00',
		'all_day' => '0', 'show_start_time' => '1', 'show_end_time' => '1', 'recurrence' => '1', 'total' => '30',
		'separate_reservations' => '1', 'recurrence_type' => 'day', 'recurrence_month_type' => 'day_of_the_month',
	);

	foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
		$event['recurrence_day_' . $day] = '1';
	}

	return $overrides + $event;
}

// An entry as pg_check_in_day_dates() gives it.
function check_in_day_test_entry($overrides = array())
{
	return $overrides + array(
		'event_id' => 12, 'number' => 4, 'series' => false, 'name' => 'Morning entry', 'title' => '', 'hour' => '10:00',
		'start' => strtotime('2027-03-05 10:00:00'), 'end' => strtotime('2027-03-05 11:00:00'), 'ends' => strtotime('2027-03-05 11:00:00'),
		'checked_in' => 1, 'sold' => 3,
	);
}

function check_in_day_test_pick($entries)
{
	return array('entries' => $entries) + pg_check_in_pick_parse('d-2027-03-05');
}

function test_check_in_day_pick_value()
{
	pg_assert_same('d-2027-03-05', pg_check_in_pick_value(pg_check_in_pick_parse('d-2027-03-05')), 'there and back');

	foreach (array('d-2027-02-30', 'd-2027-3-5', "d-2027-03-05\n", 'd-', 'd-2027-03-05-1') as $wrong) {
		pg_assert_same(null, pg_check_in_pick_parse($wrong), $wrong);
	}
}

// The number is counted, not walked: it must name the very date that the
// calendar works out for that number.
function test_check_in_day_number_agrees_with_the_calendar()
{
	$weekdays = array('recurrence_day_sun' => '0', 'recurrence_day_sat' => '0', 'recurrence_day_wed' => '0');
	$events = array(
		'daily'            => check_in_day_test_event(array('total' => '500')),
		'four days a week' => check_in_day_test_event(array('total' => '500') + $weekdays),
		'weekly'           => check_in_day_test_event(array('recurrence_type' => 'week', 'total' => '60')),
		'monthly'          => check_in_day_test_event(array('recurrence_type' => 'month', 'total' => '20')),
		'nth weekday'      => check_in_day_test_event(array('recurrence_type' => 'month', 'recurrence_month_type' => 'day_of_the_week', 'total' => '20')),
		'31st'             => check_in_day_test_event(array('recurrence_type' => 'month', 'start_time' => '2027-01-31 10:00:00', 'total' => '20')),
		'yearly'           => check_in_day_test_event(array('recurrence_type' => 'year', 'total' => '3')),
	);

	foreach ($events as $name => $event) {
		$days = array();

		foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
			$days[$day] = (int) $event['recurrence_day_' . $day];
		}

		foreach (array(0, 1, 2, 3, 7, 11, 20, 60, 499, 500) as $number) {
			if ($number > (int) $event['total']) {
				continue;
			}

			$date = ($number === 0) ? substr($event['start_time'], 0, 10)
				: pg_calendar_occurrence_date(substr($event['start_time'], 0, 10), $event['recurrence_type'], $event['recurrence_month_type'], $days, $number);
			pg_assert_same($number, pg_check_in_day_number($event, $date), $name . ', number ' . $number . ' on ' . $date);
		}
	}

	pg_assert_same(null, pg_check_in_day_number($events['four days a week'], '2027-03-06'), 'a day it is not held on');
	pg_assert_same(null, pg_check_in_day_number($events['weekly'], '2027-03-09'), 'between two weeks');
	pg_assert_same(null, pg_check_in_day_number(check_in_day_test_event(), '2027-04-01'), 'after the last date');
	pg_assert_same(null, pg_check_in_day_number(check_in_day_test_event(), '2027-02-28'), 'before the first');
}

function test_check_in_day_dates_begin_on_the_day()
{
	$events = array(
		check_in_day_test_event(array('id' => '14', 'name' => 'Evening', 'start_time' => '2027-03-01 21:00:00', 'end_time' => '2027-03-02 02:00:00')),
		check_in_day_test_event(),
		check_in_day_test_event(array('id' => '13', 'name' => 'Tour')),
		check_in_day_test_event(array('id' => '15', 'name' => 'Shared places', 'separate_reservations' => '0')),
		check_in_day_test_event(array('id' => '16', 'name' => 'Festival', 'recurrence' => '0', 'start_time' => '2027-03-04 09:00:00', 'end_time' => '2027-03-06 18:00:00')),
		check_in_day_test_event(array('id' => '17', 'name' => 'Open day', 'recurrence' => '0', 'all_day' => '1', 'start_time' => '2027-03-05 00:00:00', 'end_time' => '2027-03-05 00:00:00')),
		check_in_day_test_event(array('id' => '18', 'name' => 'Removed')),
	);
	$dates = pg_check_in_day_dates($events, array(18 => array(4)), '2027-03-05', false);

	pg_assert_same(array(17, 12, 13, 14), array_column($dates, 'event_id'), 'by their start; begun the day before, shared and removed ones left out');
	pg_assert_same(array(0, 4, 4, 4), array_column($dates, 'number'));
	pg_assert_same(array('Open day', 'Morning entry', 'Tour', ''), array_column($dates, 'title'), 'named where the hour does not tell');
	pg_assert_same('', $dates[0]['hour'], 'a whole day has no hour');
	pg_assert_same('2027-03-06 02:00', date('Y-m-d H:i', $dates[3]['ends']), 'over in the night');
}

function test_check_in_day_whose_entries()
{
	$asked = array();
	$read = function ($sql, $params) use (&$asked) {
		$asked[] = $params;

		return array(array('calendar_event_id' => '13'));
	};

	pg_assert_same(array(12, 13), pg_check_in_day_allowed(array('id' => 5, 'role' => 1), array(12, 13), $read), 'a manager: all');
	pg_assert_same(array(), pg_check_in_day_allowed(array('id' => 5, 'role' => 3, 'manage_ecommerce' => 1), array(12, 13), $read), 'commerce alone: none');
	pg_assert_same(array(), $asked, 'neither needs a query');
	pg_assert_same(array(13), pg_check_in_day_allowed(array('id' => 5, 'role' => 3, 'manage_calendars' => 1), array(12, 13), $read), 'one calendar: its events');
	pg_assert_same(array(array(5, 12, 13)), $asked, 'one query for all of them');

	$pick = pg_check_in_pick_parse('d-2027-03-05');
	$nobody = function () { return false; };
	pg_assert_false(pg_check_in_pick_allowed($pick, array('role' => 3, 'manage_ecommerce' => 1), $nobody), 'commerce opens no day');
	pg_assert_true(pg_check_in_pick_allowed($pick, array('role' => 3, 'manage_calendars' => 1), $nobody));
	pg_assert_false(pg_check_in_pick_allowed(pg_check_in_pick_parse('e-12-4'), array('role' => 3, 'manage_calendars' => 1), $nobody), 'an event as before');
}

// The ticket's own event is judged, whatever the day holds.
function test_check_in_day_scan()
{
	$pick = check_in_day_test_pick(array(check_in_day_test_entry(), check_in_day_test_entry(array('event_id' => 13, 'series' => true))));
	$ticket = array('id' => 1, 'calendar_event_id' => 12, 'recurrence_number' => 4, 'product_id' => 7, 'state' => 'valid');

	pg_assert_same('valid', pg_check_in_answer($ticket, $pick, true), 'an entry of the day');
	pg_assert_same('used', pg_check_in_answer(array('state' => 'used') + $ticket, $pick, true));
	pg_assert_same('void', pg_check_in_answer(array('state' => 'void') + $ticket, $pick, true));
	pg_assert_same('other', pg_check_in_answer(array('recurrence_number' => 5) + $ticket, $pick, true), 'another day of the event');
	pg_assert_same('other', pg_check_in_answer(array('calendar_event_id' => 0) + $ticket, $pick, true), 'a ticket product');
	pg_assert_same('other', pg_check_in_answer(array('calendar_event_id' => 99) + $ticket, $pick, true), 'an event not held today');
	pg_assert_same('denied', pg_check_in_answer($ticket, $pick, false), 'an event of others');

	$series = array('calendar_event_id' => 13, 'recurrence_number' => 0, 'series_dates' => array(0, 4, 5), 'series_date' => 4) + $ticket;
	pg_assert_same('valid', pg_check_in_answer($series, $pick, true), 'a series held today');
	pg_assert_same(4, pg_check_in_series_date($series, $pick), 'is entered on today\'s date');
	pg_assert_same('other', pg_check_in_answer(array('series_dates' => array(0, 5)) + $series, $pick, true));
}

function test_check_in_day_early_and_late_let_in()
{
	$entry = check_in_day_test_entry();

	pg_assert_same('early', pg_check_in_day_timing($entry, $entry['start'] - 1));
	pg_assert_same('', pg_check_in_day_timing($entry, $entry['start']));
	pg_assert_same('', pg_check_in_day_timing($entry, $entry['ends']));
	pg_assert_same('late', pg_check_in_day_timing($entry, $entry['ends'] + 1));
	pg_assert_same('', pg_check_in_day_timing(array('hour' => '') + $entry, $entry['start'] - 1), 'no hour to be early for');

	$ticket = array('calendar_event_id' => 12);
	$early = pg_check_in_day_answer('valid', $ticket, check_in_day_test_pick(array($entry)), $entry['start'] - 60);
	pg_assert_same(lang('Early'), $early['pill']);
	pg_assert_contains('10:00', $early['text']);
	pg_assert_contains(pg_check_in_admits_text($ticket), $early['text']);
	pg_assert_same(null, pg_check_in_day_answer('other', $ticket, check_in_day_test_pick(array($entry)), $entry['start']));
	pg_assert_same(null, pg_check_in_day_answer('valid', $ticket, pg_check_in_pick_parse('e-12-4'), $entry['start']), 'an event\'s date as before');
}

function test_check_in_day_past_midnight()
{
	$over = check_in_day_test_pick(array(check_in_day_test_entry()));
	$night = check_in_day_test_pick(array(check_in_day_test_entry(), check_in_day_test_entry(array('ends' => strtotime('2027-03-06 02:00:00')))));

	pg_assert_true(pg_check_in_day_open($over, strtotime('2027-03-05 23:59:59')), 'today, though its entries are over');
	pg_assert_false(pg_check_in_day_open($over, strtotime('2027-03-06 00:00:00')));
	pg_assert_true(pg_check_in_day_open($night, strtotime('2027-03-06 01:00:00')), 'one still runs');
	pg_assert_false(pg_check_in_day_open($night, strtotime('2027-03-06 02:00:01')));
	pg_assert_false(pg_check_in_day_open($over, strtotime('2027-03-04 12:00:00')), 'a day to come');
}

function test_check_in_day_strip_stands_at_now()
{
	$at = function ($from, $to) {
		return array('start' => strtotime('2027-03-05 ' . $from), 'ends' => strtotime('2027-03-05 ' . $to));
	};
	$entries = array($at('10:00', '11:00'), $at('11:30', '12:30'), $at('12:00', '13:00'));

	foreach (array('09:00' => 0, '10:30' => 0, '11:10' => 1, '11:40' => 1, '12:10' => 2, '18:00' => 2) as $clock => $place) {
		pg_assert_same($place, pg_check_in_day_at($entries, strtotime('2027-03-05 ' . $clock)), $clock);
	}

	pg_assert_same(-1, pg_check_in_day_at(array(), 0));
}

// As many values as marks, a series on its own date, and nothing at all for
// a day without an entry.
function test_check_in_day_statements()
{
	$plain = check_in_day_test_entry();
	$series = check_in_day_test_entry(array('event_id' => 13, 'number' => 6, 'series' => true));
	$pick = check_in_day_test_pick(array($plain, $series));
	$statements = array(
		'counts'       => pg_check_in_day_counts_sql($pick),
		'plain counts' => pg_check_in_day_counts_sql(check_in_day_test_pick(array($plain))),
		'list'         => pg_check_in_list_sql($pick, array('show' => 'not_in', 'q' => 'Dana 1044'), true, ''),
		'came'         => pg_check_in_came_sql(array(9, 11), $pick, true),
	);

	foreach ($statements as $name => $statement) {
		pg_assert_same(substr_count($statement['sql'], '?'), count($statement['params']), $name);
	}

	pg_assert_same(array(13, 6, 12, 4, 13, 0), $statements['counts']['params'], 'the series\' entry on its date, its tickets on 0');
	pg_assert_false(strpos($statements['plain counts']['sql'], 'event_ticket_checkins') !== false, 'no series: no join');
	pg_assert_same(array('sql' => '(1 = 0)', 'params' => array()), pg_check_in_pick_where(check_in_day_test_pick(array())));

	$without = pg_check_in_without_ticket_sql($pick, true);
	pg_assert_contains('((order_items.calendar_event_id = 12) AND (order_items.recurrence_number = 4)) OR ((order_items.calendar_event_id = 13) AND (order_items.recurrence_number = 0))', $without);
}

function test_check_in_day_file_names_the_entry()
{
	$ticket = array('state' => 'valid', 'unit' => 1, 'used_at' => 0, 'order_item_id' => 9, 'entry' => '10:00');

	pg_assert_same(count(pg_check_in_export_headings(true)), count(pg_check_in_export_row($ticket, true)));
	pg_assert_same('10:00', pg_check_in_export_row($ticket, true)[0]);
	pg_assert_same(count(pg_check_in_export_headings()), count(pg_check_in_export_row($ticket)), 'a date\'s file as before');
}

// The strip follows the answer; a day that is over closes the door and
// offers the new one.
function test_check_in_day_on_the_door()
{
	if (!function_exists('event_door_test_run')) {
		require_once(__DIR__ . '/event_check_in_door_test.php');
	}

	$seen = event_door_test_run("
		const day = { value: 'd-2027-03-06', label: 'Today' };
		let over = false;
		door.el('pick').value = 'd-2027-03-05';
		door.el('pick').selectedIndex = 0;
		door.el('pick').options = [{ value: 'd-2027-03-05', textContent: '' }];
		door.server(function (values) {
			if (over && (values.pick === 'd-2027-03-05')) {
				return { ok: false, code: 'day', message: 'changed', day: day };
			}

			return { ok: true, rows: [], counts: { text: 'x', at: 1, entries: [{ hour: '10:00', title: '', in: 1, sold: 3 }, { hour: '11:00', title: 'Tour', in: 0, sold: 2 }] } };
		});
		door.el('pick').fire('change');
		await door.wait(100);
		const strip = door.el('entries_list');
		const now = strip.children.map(function (item) { return item.attributes['aria-current'] || ''; });
		const said = strip.textContent;
		const shut = door.el('day_over').classList.contains('d-none');
		over = true;
		await door.wait(15000);
		const told = door.el('day_over_text').textContent;
		const work = door.el('work').classList.contains('d-none');
		door.el('day_open').fire('click');
		return { now: now, said: said, shut: shut, told: told, work: work, option: door.el('pick').options[0], again: door.el('day_over').classList.contains('d-none') };
	");

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('', 'time'), $seen['now'], 'the entry of now');
	pg_assert_contains('Tour', $seen['said']);
	pg_assert_same(array(true, 'changed', true), array($seen['shut'], $seen['told'], $seen['work']), 'the day changed');
	pg_assert_same(array('d-2027-03-06', true), array($seen['option']['value'], $seen['again']), 'and the new one is opened');
}
