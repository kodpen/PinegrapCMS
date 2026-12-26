<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ticket check-in (event_check_in.php,
 * includes/fn/event_check_in.php): the one conditional UPDATE under two
 * scans at once, each answer at the door, the rights (an event's ticket
 * needs the calendar's right, a product's the commerce right), the pick,
 * the guest's name, the counts and the undo.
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

// One event_tickets row kept in memory, and a stand-in for
// pg_event_tickets_query() that runs the check-in's UPDATEs against it the
// way MySQL does: the WHERE decides, and the answer is the rows changed.
function check_in_test_store($state = 'valid', $overrides = array())
{
	$GLOBALS['check_in_test_row'] = $overrides + array(
		'id'                => 41,
		'order_id'          => 9001,
		'order_item_id'     => 501,
		'unit'              => 2,
		'product_id'        => 77,
		'calendar_event_id' => 12,
		'recurrence_number' => 4,
		'state'             => $state,
		'used_at'           => 0,
		'used_by'           => 0,
		'line_tickets'      => 4,
		'guest_name'        => 'Ayşe Demir',
		'order_number'      => '1044',
	);
	$GLOBALS['check_in_test_queries'] = array();
}

function check_in_test_query($sql, array $params)
{
	$GLOBALS['check_in_test_queries'][] = array('sql' => $sql, 'params' => $params);
	$row = &$GLOBALS['check_in_test_row'];

	if ((strpos($sql, "SET state = 'used'") !== false) && (strpos($sql, "(state = 'valid')") !== false)) {
		if (($row['id'] !== $params[1]) || ($row['state'] !== 'valid')) {
			return 0;
		}

		$row['state'] = 'used';
		$row['used_at'] = 1763600000;
		$row['used_by'] = $params[0];

		return 1;
	}

	if ((strpos($sql, "SET state = 'valid'") !== false) && (strpos($sql, "(state = 'used')") !== false)) {
		if (($row['id'] !== $params[0]) || ($row['state'] !== 'used')) {
			return 0;
		}

		$row['state'] = 'valid';
		$row['used_at'] = 0;
		$row['used_by'] = 0;

		return 1;
	}

	return false;
}

function check_in_test_find()
{
	return $GLOBALS['check_in_test_row'];
}

function check_in_test_pick()
{
	return pg_check_in_pick_parse('e-12-4');
}

function check_in_test_staff($overrides = array())
{
	return $overrides + array('id' => 7, 'role' => 3, 'manage_calendars' => true, 'manage_ecommerce' => false);
}

function check_in_test_calendar_yes($event_id)
{
	return true;
}

function check_in_test_calendar_no($event_id)
{
	return false;
}

function test_check_in_two_scans_at_once_mark_once()
{
	check_in_test_store();

	// Both phones read the ticket as valid before either writes.
	$stale = check_in_test_find();
	$reads = 0;
	$stale_find = function () use ($stale, &$reads) {
		$reads++;

		return ($reads === 1) ? $stale : check_in_test_find();
	};

	$first = pg_check_in_run('check_in_test_find', check_in_test_pick(), check_in_test_staff(), 'check_in_test_calendar_yes', 'check_in_test_query');
	$second = pg_check_in_run($stale_find, check_in_test_pick(), check_in_test_staff(array('id' => 8)), 'check_in_test_calendar_yes', 'check_in_test_query');

	pg_assert_same('valid', $first['answer'], 'the first scan checks the ticket in');
	pg_assert_same('used', $second['answer'], 'the second scan, which read it valid too, is told it was used');
	pg_assert_same(7, $GLOBALS['check_in_test_row']['used_by'], 'the row keeps the first checker');

	$updates = $GLOBALS['check_in_test_queries'];
	pg_assert_same(2, count($updates), 'one UPDATE per scan, nothing else written');
	pg_assert_contains("WHERE (id = ?) AND (state = 'valid')", $updates[0]['sql'], 'the UPDATE is conditional on the row still being valid');
	pg_assert_same('used', $second['ticket']['state'], 'the losing scan reads the row again');
}

function test_check_in_mark_used_and_undo_are_conditional()
{
	check_in_test_store('void');
	pg_assert_false(pg_check_in_mark_used(41, 7, 'check_in_test_query'), 'a void ticket is never marked used');
	pg_assert_false(pg_check_in_undo(41, 'check_in_test_query'), 'an undo leaves a void ticket void');
	pg_assert_same('void', $GLOBALS['check_in_test_row']['state'], 'still void');

	check_in_test_store('used', array('used_at' => 1763600000, 'used_by' => 7));
	pg_assert_true(pg_check_in_undo(41, 'check_in_test_query'), 'a used ticket is undone');
	pg_assert_same(array('valid', 0, 0), array($GLOBALS['check_in_test_row']['state'], $GLOBALS['check_in_test_row']['used_at'], $GLOBALS['check_in_test_row']['used_by']), 'valid again, with no time or checker');
	pg_assert_false(pg_check_in_undo(41, 'check_in_test_query'), 'a second undo changes nothing');
	pg_assert_false(pg_check_in_mark_used(0, 7, 'check_in_test_query'), 'no ticket id, no write');
}

function test_check_in_each_answer_at_the_door()
{
	$pick = check_in_test_pick();
	$staff = check_in_test_staff();

	check_in_test_store();
	pg_assert_same('valid', pg_check_in_run('check_in_test_find', $pick, $staff, 'check_in_test_calendar_yes', 'check_in_test_query')['answer'], 'a valid ticket');

	check_in_test_store('used', array('used_at' => 1763600000, 'used_by' => 9));
	$used = pg_check_in_run('check_in_test_find', $pick, $staff, 'check_in_test_calendar_yes', 'check_in_test_query');
	pg_assert_same('used', $used['answer'], 'a ticket used before');
	pg_assert_same(array(), $GLOBALS['check_in_test_queries'], 'is not marked again');
	pg_assert_same(9, $used['ticket']['used_by'], 'and keeps who checked it in');

	check_in_test_store('valid', array('recurrence_number' => 5));
	pg_assert_same('other', pg_check_in_run('check_in_test_find', $pick, $staff, 'check_in_test_calendar_yes', 'check_in_test_query')['answer'], 'another date of the event');
	pg_assert_same(array(), $GLOBALS['check_in_test_queries'], 'is not marked');

	check_in_test_store('valid', array('calendar_event_id' => 13));
	pg_assert_same('other', pg_check_in_run('check_in_test_find', $pick, $staff, 'check_in_test_calendar_yes', 'check_in_test_query')['answer'], 'another event');

	check_in_test_store('void');
	pg_assert_same('void', pg_check_in_run('check_in_test_find', $pick, $staff, 'check_in_test_calendar_yes', 'check_in_test_query')['answer'], 'a void ticket');

	check_in_test_store('used', array('recurrence_number' => 5));
	pg_assert_same('other', pg_check_in_answer($GLOBALS['check_in_test_row'], $pick, true), 'a used ticket of another date is "another date", not "used"');

	$unknown = pg_check_in_run(function () { return null; }, $pick, $staff, 'check_in_test_calendar_yes', 'check_in_test_query');
	pg_assert_same('unknown', $unknown['answer'], 'an unknown code');
	pg_assert_same(null, $unknown['ticket'], 'gives no ticket');

	$texts = array();

	foreach (array('valid', 'used', 'other', 'void', 'denied', 'unknown') as $answer) {
		$texts[$answer] = pg_check_in_answer_text($answer, ($answer === 'unknown' || $answer === 'denied') ? null : $GLOBALS['check_in_test_row'])['title'];
	}

	pg_assert_same(6, count(array_unique($texts)), 'each answer has its own words');
	pg_assert_contains('ticket 2 of 4', pg_check_in_answer_text('valid', $GLOBALS['check_in_test_row'])['detail'], 'a valid ticket shows "ticket 2 of 4"');
	pg_assert_contains('Ayşe Demir', pg_check_in_answer_text('valid', $GLOBALS['check_in_test_row'])['detail'], 'and the name');
}

function test_check_in_rights()
{
	$pick = check_in_test_pick();

	check_in_test_store();
	$denied = pg_check_in_run('check_in_test_find', $pick, check_in_test_staff(), 'check_in_test_calendar_no', 'check_in_test_query');
	pg_assert_same('denied', $denied['answer'], 'an event\'s ticket is refused without that calendar\'s right');
	pg_assert_same(array(), $GLOBALS['check_in_test_queries'], 'and nothing is written');
	pg_assert_same(null, $denied['ticket'], 'nor anything of the ticket shown');

	check_in_test_store();
	pg_assert_same('denied', pg_check_in_run('check_in_test_find', $pick, check_in_test_staff(array('manage_calendars' => false, 'manage_ecommerce' => true)), 'check_in_test_calendar_yes', 'check_in_test_query')['answer'], 'the commerce right does not open an event\'s ticket');

	$product_pick = pg_check_in_pick_parse('p-77');

	check_in_test_store('valid', array('calendar_event_id' => 0, 'recurrence_number' => 0));
	pg_assert_same('denied', pg_check_in_run('check_in_test_find', $product_pick, check_in_test_staff(), 'check_in_test_calendar_yes', 'check_in_test_query')['answer'], 'a product\'s ticket is refused without the commerce right');

	check_in_test_store('valid', array('calendar_event_id' => 0, 'recurrence_number' => 0));
	pg_assert_same('valid', pg_check_in_run('check_in_test_find', $product_pick, check_in_test_staff(array('manage_calendars' => false, 'manage_ecommerce' => true)), 'check_in_test_calendar_no', 'check_in_test_query')['answer'], 'and checked in with it');

	pg_assert_true(pg_check_in_allowed(12, array('role' => 2), 'check_in_test_calendar_no'), 'a manager may check in any event');
	pg_assert_true(pg_check_in_allowed(0, array('role' => 1), 'check_in_test_calendar_no'), 'a designer any product');
	pg_assert_false(pg_check_in_allowed(12, array('role' => 3, 'manage_calendars' => false), 'check_in_test_calendar_yes'), 'a user without the calendars right, even on an event of a shared calendar');

	pg_assert_true(pg_check_in_may_undo(array('role' => 2)), 'a manager may undo');
	pg_assert_false(pg_check_in_may_undo(array('role' => 3, 'manage_calendars' => true, 'manage_ecommerce' => true)), 'a user with rights may not');
}

function test_check_in_pick()
{
	pg_assert_same(array('kind' => 'event', 'event_id' => 12, 'recurrence_number' => 0, 'product_id' => 0), pg_check_in_pick_parse('e-12-0'), 'an event\'s first date');
	pg_assert_same(array('kind' => 'product', 'event_id' => 0, 'recurrence_number' => 0, 'product_id' => 77), pg_check_in_pick_parse('p-77'), 'a product');
	pg_assert_same('e-12-4', pg_check_in_pick_value(pg_check_in_pick_parse('e-12-4')), 'written back');

	foreach (array('', 'e-0-1', 'e-12', 'p-0', 'p-1 OR 1', 'x-1', array('p-1'), null, 'p-01') as $bad) {
		pg_assert_same(null, pg_check_in_pick_parse($bad), 'not a pick: ' . json_encode($bad));
	}

	$event_ticket = array('calendar_event_id' => 12, 'recurrence_number' => 0, 'product_id' => 77);
	pg_assert_false(pg_check_in_ticket_matches($event_ticket, pg_check_in_pick_parse('p-77')), 'an event\'s ticket is not its product\'s');

	$where = pg_check_in_pick_where(pg_check_in_pick_parse('p-77'));
	pg_assert_contains('t.calendar_event_id = 0', $where['sql'], 'a product pick reads only tickets without an event');
}

function test_check_in_guest_name_and_counts()
{
	$buyer = array('billing_first_name' => 'Mehmet', 'billing_last_name' => 'Kaya');

	pg_assert_same('Elif Şahin', pg_check_in_guest_name(array('first_name' => ' Elif ', 'last_name' => 'Şahin'), $buyer), 'the unit\'s form names the guest');
	pg_assert_same('Elif', pg_check_in_guest_name(array('first_name' => 'Elif'), $buyer), 'a first name alone');
	pg_assert_same('Mehmet Kaya', pg_check_in_guest_name(array(), $buyer), 'else the buyer');

	pg_assert_same(array('checked_in' => 3, 'sold' => 10),
		pg_check_in_counts_from_rows(array(array('state' => 'valid', 'n' => '7'), array('state' => 'used', 'n' => '3'), array('state' => 'void', 'n' => '2'))),
		'void tickets are not sold');
	pg_assert_same(array('checked_in' => 0, 'sold' => 0), pg_check_in_counts_from_rows(array()), 'nothing sold');
}

function test_check_in_screen_source()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/event_check_in.php');
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/event_check_in.js');

	pg_assert_contains('hash_equals($session_token, $post_token)', $screen, 'every action checks the token');
	pg_assert_contains("validate_calendar_event_access", $screen, 'the calendar right of the event');
	pg_assert_contains('pg_check_in_may_undo($user)', $screen, 'only a manager undoes');
	pg_assert_contains('window.PgQrScan.on(video, {', $script, 'the camera through the shared scanner');
	pg_assert_false(strpos($script, 'innerHTML') !== false, 'the script writes text only');
}

// A row of pg_check_in_picks_groups_sql(): an event of half an hour, daily
// but on Mondays, with places of its own on every date.
function check_in_test_sold($event_id, $number, array $more = array())
{
	return $more + array(
		'calendar_event_id' => $event_id, 'recurrence_number' => $number,
		'start_time' => '2027-02-02 10:00:00', 'end_time' => '2027-02-02 10:30:00',
		'recurrence' => 1, 'separate_reservations' => 1, 'recurrence_type' => 'day', 'recurrence_month_type' => 'day_of_the_month',
		'recurrence_day_sun' => 1, 'recurrence_day_mon' => 0, 'recurrence_day_tue' => 1, 'recurrence_day_wed' => 1,
		'recurrence_day_thu' => 1, 'recurrence_day_fri' => 1, 'recurrence_day_sat' => 1,
	);
}

function test_check_in_picks_keep_the_nearest_dates_under_the_cap()
{
	$sql = pg_check_in_picks_groups_sql();

	pg_assert_contains('SELECT DISTINCT calendar_event_id, recurrence_number', $sql, 'one row per event date');
	pg_assert_contains("(state <> 'void')", $sql, 'void tickets left out');
	pg_assert_false(strpos($sql, 'LIMIT') !== false, 'the cap comes after the ended dates are dropped');

	// Two entries a day for thirty days, sold in no order of their dates.
	$rows = array();

	foreach (array(7, 8) as $event_id) {
		for ($number = 0; $number < 30; $number++) {
			$rows[] = check_in_test_sold($event_id, $number, ($event_id === 8) ? array('start_time' => '2027-02-02 10:30:00', 'end_time' => '2027-02-02 11:00:00') : array());
		}
	}

	$name = function ($row) {
		return $row['calendar_event_id'] . '-' . $row['recurrence_number'];
	};
	// Tuesday 9 February, 10:15: the museum was closed on Monday the 8th, so
	// Sunday the 7th is date 5 and Tuesday the 9th is date 6.
	$now = strtotime('2027-02-09 10:15:00');

	pg_assert_same(array('7-6', '8-6', '7-7', '8-7'), array_map($name, pg_check_in_picks_nearest($rows, $now - 86400, 4)));
	pg_assert_same(48, count(pg_check_in_picks_nearest($rows, $now - 86400, 500)), 'six days are over');

	// A series that shares its places is kept, and so is an event that does
	// not repeat, on its own day.
	$rows[] = check_in_test_sold(9, 0, array('separate_reservations' => 0, 'start_time' => '2026-01-01 10:00:00', 'end_time' => '2026-01-01 11:00:00'));
	$rows[] = check_in_test_sold(10, 0, array('recurrence' => 0, 'start_time' => '2027-02-09 09:00:00', 'end_time' => '2027-02-09 09:30:00'));
	$rows[] = check_in_test_sold(11, 0, array('recurrence' => 0, 'start_time' => '2027-02-01 09:00:00', 'end_time' => '2027-02-01 09:30:00'));
	pg_assert_same(array('9-0', '10-0', '7-6'), array_map($name, pg_check_in_picks_nearest($rows, $now - 86400, 3)));
}

// The rows the pick list's reads give, by table, and how many reads were asked.
function check_in_test_together(array $events, array $removed = array(), array $rooms = array())
{
	$GLOBALS['check_in_test_reads'] = 0;

	return function ($sql, array $ids) use ($events, $removed, $rooms) {
		$GLOBALS['check_in_test_reads']++;
		pg_assert_same(count($ids), substr_count($sql, '?'), 'a value for each mark');

		if (strpos($sql, 'FROM calendar_events_calendar_event_locations_xref') !== false) {
			$rows = $rooms;
			$key = 'calendar_event_id';
		} elseif (strpos($sql, 'FROM calendar_event_exceptions') !== false) {
			$rows = $removed;
			$key = 'calendar_event_id';
		} else {
			$rows = $events;
			$key = 'id';
		}

		return array_values(array_filter($rows, function ($row) use ($ids, $key) {
			return in_array((int) $row[$key], $ids, true);
		}));
	};
}

// An event as the pick list reads it: half an hour, daily but on Mondays.
function check_in_test_event($event_id, array $more = array())
{
	$sold = check_in_test_sold($event_id, 0);
	unset($sold['calendar_event_id'], $sold['recurrence_number']);

	return $more + $sold + array('id' => $event_id, 'name' => 'Event ' . $event_id, 'location' => '', 'all_day' => 0, 'total_recurrence_number' => 1000);
}

function test_check_in_picks_read_their_events_together()
{
	$events = array();

	for ($id = 1; $id <= PG_CHECK_IN_EVENTS_PART + 1; $id++) {
		$events[] = check_in_test_event($id);
	}

	$events[1]['location'] = 'By the gate';
	$events[2]['recurrence_type'] = '';
	$read = check_in_test_together($events,
		array(array('calendar_event_id' => 2, 'recurrence_number' => 3), array('calendar_event_id' => 2, 'recurrence_number' => 5)),
		array(array('calendar_event_id' => 2, 'name' => 'Hall A'), array('calendar_event_id' => 2, 'name' => 'Hall B')));
	$out = pg_check_in_events_read(array_column($events, 'id'), $read);

	pg_assert_same(6, $GLOBALS['check_in_test_reads'], 'three reads for each part of ids');
	pg_assert_same(PG_CHECK_IN_EVENTS_PART + 1, count($out));
	pg_assert_same('Hall A, Hall B, By the gate', $out[2]['location']);
	pg_assert_same(array(3, 5), $out[2]['removed']);
	pg_assert_same(0, $out[3]['recurrence'], 'an unknown repeat type is no repeat');
	pg_assert_same(array(), pg_check_in_events_read(array(), $read), 'no event, no read');
	pg_assert_same(6, $GLOBALS['check_in_test_reads']);
}

function test_check_in_event_day_goes_on_from_the_days_counted()
{
	$chosen = array('sun' => 1, 'mon' => 0, 'tue' => 1, 'wed' => 1, 'thu' => 1, 'fri' => 1, 'sat' => 1);

	foreach (array('day', 'week', 'month', 'year') as $type) {
		$event = check_in_test_event(7, array('recurrence_type' => $type, 'start_time' => '2027-01-31 10:00:00', 'end_time' => '2027-02-01 01:00:00'));
		$days = array();

		// Out of order, as the first open date is looked for by halving.
		foreach (array(40, 3, 41, 0, 90, 12) as $number) {
			pg_assert_same(pg_calendar_occurrence_date('2027-01-31', $type, 'day_of_the_month', $chosen, $number), pg_check_in_event_day($event, $number, $days), $type . ' ' . $number);
		}
	}

	$days = array();
	$on = pg_check_in_event_on(check_in_test_event(7, array('start_time' => '2027-01-31 22:00:00', 'end_time' => '2027-02-01 01:00:00')), 1, $days);
	pg_assert_same('2027-02-02 22:00:00', $on['start_date_and_time'], 'Monday the 1st is no date');
	pg_assert_same('2027-02-03 01:00:00', $on['end_date_and_time'], 'the end on the day after');
}

function test_check_in_picks_dated_leaves_out_and_opens_a_series()
{
	$sold = function ($event_id, $number) {
		return array('calendar_event_id' => $event_id, 'recurrence_number' => $number);
	};
	$now = strtotime('2027-02-09 10:15:00');
	$events = array(
		7  => check_in_test_event(7, array('removed' => array(7))),
		8  => check_in_test_event(8, array('removed' => array(0, 8), 'separate_reservations' => 0, 'total_recurrence_number' => 9)),
		10 => check_in_test_event(10, array('removed' => array(), 'recurrence' => 0, 'start_time' => '2027-02-08 12:00:00', 'end_time' => '2027-02-08 13:00:00')),
	);
	// Event 9 is not among those the user may check in.
	$groups = array($sold(8, 0), $sold(10, 0), $sold(9, 0), $sold(7, 5), $sold(7, 6), $sold(7, 7), $sold(7, 1001), $sold(10, 1));
	$value = function ($row) {
		return $row['value'] . ($row['ended'] ? ' ended' : '');
	};

	pg_assert_same(array('e-8-6', 'e-8-7', 'e-8-9', 'e-10-0 ended', 'e-7-6'), array_map($value, pg_check_in_picks_dated($groups, $events, $now, true)));
	pg_assert_same(array('e-10-0 ended', 'e-7-6'), array_map($value, pg_check_in_picks_dated($groups, $events, $now, false)), 'date 0 is over where no series is kept');
}

function test_check_in_lost_write_answers_from_the_row_read_again()
{
	$pick = check_in_test_pick();
	$staff = check_in_test_staff();

	// Read valid, then the order is cancelled before the UPDATE: the row is
	// void, and the guest must hear "void", not "already checked in".
	check_in_test_store('void');
	$stale = array_merge($GLOBALS['check_in_test_row'], array('state' => 'valid'));
	$reads = 0;
	$find = function () use ($stale, &$reads) {
		$reads++;

		return ($reads === 1) ? $stale : check_in_test_find();
	};

	pg_assert_same('void', pg_check_in_run($find, $pick, $staff, 'check_in_test_calendar_yes', 'check_in_test_query')['answer'], 'voided between the read and the write');

	// Read valid, then the order is deleted: no row is left.
	$reads = 0;
	$gone = function () use ($stale, &$reads) {
		$reads++;

		return ($reads === 1) ? $stale : null;
	};
	$deleted = pg_check_in_run($gone, $pick, $staff, 'check_in_test_calendar_yes', 'check_in_test_query');
	pg_assert_same('unknown', $deleted['answer'], 'deleted between the read and the write');
	pg_assert_same(null, $deleted['ticket'], 'and nothing of it shown');

	// The write fails and the row still reads valid: never "used", never
	// "valid" (it was not marked); the screen asks for a second scan.
	check_in_test_store();
	$failed = pg_check_in_run('check_in_test_find', $pick, $staff, 'check_in_test_calendar_yes', function () {
		return false;
	});
	pg_assert_same('failed', $failed['answer'], 'a failed write is its own answer');
	pg_assert_same('valid', $GLOBALS['check_in_test_row']['state'], 'the ticket stays valid');
	pg_assert_true(pg_check_in_answer_text('failed', $failed['ticket'])['title'] !== pg_check_in_answer_text('unknown', null)['title'], 'with its own words');
}

function test_check_in_guest_name_is_the_tickets_page_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');

	// A product form that asks "Guest name" (variable guest_name, mapped to
	// no contact field): the ticket shows that name, so the door and the API
	// show it too, not the buyer's.
	$tickets = array(
		array('order_item_id' => 501, 'unit' => 1, 'billing_first_name' => 'Mehmet', 'billing_last_name' => 'Kaya'),
		array('order_item_id' => 501, 'unit' => 2, 'billing_first_name' => 'Mehmet', 'billing_last_name' => 'Kaya'),
		array('order_item_id' => 502, 'unit' => 1, 'billing_first_name' => 'Mehmet', 'billing_last_name' => 'Kaya'),
	);
	$form_rows = array(
		array('order_item_id' => 501, 'quantity_number' => 1, 'name' => 'guest_name', 'data' => 'Ayşe Demir', 'contact_field' => null),
		array('order_item_id' => 501, 'quantity_number' => 2, 'name' => 'first', 'data' => 'Elif', 'contact_field' => 'first_name'),
		array('order_item_id' => 501, 'quantity_number' => 2, 'name' => 'last', 'data' => 'Şahin', 'contact_field' => 'last_name'),
		array('order_item_id' => 502, 'quantity_number' => 1, 'name' => 'diet', 'data' => 'Vegan', 'contact_field' => null),
	);

	$named = pg_check_in_names_from_forms($tickets, $form_rows);

	pg_assert_same('Ayşe Demir', $named[0]['guest_name'], 'a field named for the guest');
	pg_assert_same('Elif Şahin', $named[1]['guest_name'], 'the contact name fields');
	pg_assert_same('Mehmet Kaya', $named[2]['guest_name'], 'else the buyer');

	// The name search finds the same names.
	$sql = pg_check_in_search_where('Ayşe', '');
	pg_assert_contains('REGEXP', $sql['sql'], 'the search reads a field named for the guest too');
	pg_assert_contains(PG_EVENT_TICKET_GUEST_FIELD_PATTERN, implode(' ', array_map('strval', $sql['params'])) . $sql['sql'], 'with the page\'s rule');
}

function test_check_in_product_label()
{
	// A product ticket shown at another pick names its product: the short
	// description, else the product's name, as the pick list writes it.
	pg_assert_same('Museum pass', pg_check_in_product_label(array('short_description' => 'Museum pass', 'name' => 'MUS-1')), 'the short description');
	pg_assert_same('MUS-1', pg_check_in_product_label(array('short_description' => '', 'name' => 'MUS-1')), 'else the name');
	pg_assert_same('MUS-1', pg_check_in_product_label(array('short_description' => null, 'name' => 'MUS-1')), 'a NULL description too');
	pg_assert_same('', pg_check_in_product_label(null), 'a product that is gone');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
	pg_assert_contains('pg_check_in_product_label(db_item(', $source, 'the wrong-event answer reads the label');
}

function test_check_in_typed_code_kept_while_a_check_runs()
{
	// A code typed and sent while a camera scan is still being answered was
	// not checked, yet the field was emptied: the code was lost.
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/event_check_in.js');

	pg_assert_contains('return Promise.resolve(false);', $script, 'a check refused while one runs says so');
	pg_assert_contains("check('scan', { code: code }).then(function (ran) {", $script, 'the typed code waits for the answer');
	pg_assert_contains('if (ran) {', $script, 'and is cleared only when it was checked');
}

// A missing name left "· ·" in the answer's line, and a name ending in a
// byte of the dot (Greek η, Cyrillic з) was cut in half by a byte trim, so
// the answer's JSON failed and the door said "No answer came".
function test_check_in_answer_line_skips_empty_parts()
{
	$ticket = array('unit' => 1, 'line_tickets' => 2, 'order_number' => '1001', 'guest_name' => '', 'used_at' => 0, 'used_by_name' => '');

	pg_assert_same('ticket 1 of 2 · Order #1001', pg_check_in_answer_text('valid', $ticket)['detail'], 'no name');
	pg_assert_same('Jazz night · Order #1001', pg_check_in_answer_text('other', $ticket, 'Jazz night')['detail'], 'another event, no name');

	$used = pg_check_in_answer_text('used', array('used_by_name' => 'Ελένη') + $ticket)['detail'];
	pg_assert_true(mb_check_encoding($used, 'UTF-8'), 'a name ending in η stays whole');
	pg_assert_contains('Ελένη', $used);
}

// A ticket a refunded return voided was "Its order was cancelled." at the
// door while its order stood.
function test_check_in_void_says_why()
{
	$ticket = array('unit' => 1, 'line_tickets' => 2, 'order_number' => '1001', 'guest_name' => 'Ayşe Demir');

	pg_assert_contains('It was returned.', pg_check_in_answer_text('void', array('order_status' => 'complete') + $ticket)['detail'], 'a returned ticket');
	pg_assert_contains('Its order was cancelled.', pg_check_in_answer_text('void', array('order_status' => 'cancelled') + $ticket)['detail'], 'a cancelled order\'s');
	pg_assert_contains('orders.status AS order_status', PG_CHECK_IN_TICKET_COLUMNS, 'the door reads the order\'s status');
}

// A series ticket scanned at another event was named by its date 0: the
// first date, long past by the series' later dates, or one removed from the
// calendar. It is named by the first and last date of its series.
function test_check_in_series_ticket_named_by_its_series()
{
	$series = array('dates' => array(1, 2, 3, 5));

	pg_assert_same(array(1, 5), pg_check_in_ticket_for_dates(array('recurrence_number' => 0), $series), 'a series ticket: its first and last date');
	pg_assert_same(array(2), pg_check_in_ticket_for_dates(array('recurrence_number' => 0), array('dates' => array(2))), 'a series of one date left');
	pg_assert_same(array(4), pg_check_in_ticket_for_dates(array('recurrence_number' => 4), null), 'any other ticket: its own date');
	pg_assert_same(array(0), pg_check_in_ticket_for_dates(array(), null), 'a single event');
}

// A ticket scanned under the wrong pick ("Ticket for another event or
// date") was not read again for four seconds once the right date was
// picked: the camera's repeat guard kept the code across the change.
function test_check_in_pick_change_reads_the_same_code_again()
{
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/event_check_in.js');
	$choose = substr($script, strpos($script, 'function choose() {'), 400);

	pg_assert_contains("scanner.forget();", $choose, 'a new pick forgets the last code read');
}

// A scan answered after the pick changed showed its answer and the old
// pick's "N of M checked in" under the new pick; the guest list
// likewise. Each answer is drawn only while its pick is still chosen.
function test_check_in_answer_of_an_old_pick_is_dropped()
{
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/event_check_in.js');

	foreach (array('function check(', 'function loadList(', 'function press(', 'function readCounts(') as $start) {
		$body = substr($script, strpos($script, $start), 1200);

		pg_assert_contains('var asked = pick.value;', $body, $start . ' notes its pick');
		pg_assert_same(1, preg_match('/pick\.value (!==|===) asked/', $body), $start . ' drops an answer of another pick');
	}
}

// Undoing a series ticket's entry on one date cancelled the satisfaction
// survey its entry on another date had queued: the guest had come. Only an
// undo that leaves the ticket entered nowhere cancels it.
function test_check_in_undo_keeps_the_survey_of_another_date()
{
	pg_assert_true(pg_check_in_undo_cancels_survey(null, 0), 'any other ticket: its one check-in undone');
	pg_assert_true(pg_check_in_undo_cancels_survey(3, 0), 'a series ticket entered on no other date');
	pg_assert_false(pg_check_in_undo_cancels_survey(3, 1), 'a series ticket still entered on another date');
}

// "No answer came … scan it again" and "The ticket could not be checked
// in. Scan it again." were followed by four seconds in which the camera
// ignored that ticket: its repeat guard kept the code.
function test_check_in_scan_again_after_no_answer()
{
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/event_check_in.js');
	$show = substr($script, strpos($script, 'function showAnswer('), 1800);

	pg_assert_contains("if (!data.text || (data.answer === 'failed')) {", $show, 'an answer that asks for another scan');
	pg_assert_contains('scanner.again(1000);', $show, 'reads it again after one second');
}

// A date taken off the calendar stayed in the door's pick list, beside the
// dates that take place; the list is made by one read of each table.
function test_check_in_picks_read_no_date_on_its_own()
{
	$source = '';

	foreach (array('pg_check_in_picks', 'pg_check_in_picks_dated') as $name) {
		$fn = new ReflectionFunction($name);
		$source .= implode('', array_slice(file($fn->getFileName()), $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));
	}

	pg_assert_contains("pg_calendar_event_date_gone(\$event, \$group_number, \$event['removed'])", $source, 'a reserved date is asked about');
	pg_assert_contains('pg_check_in_day_allowed($user, $ids)', $source, 'only the events the user may check in');

	foreach (array('get_calendar_event(', 'pg_calendar_event_date_gone_now(', 'pg_event_ticket_series(') as $single) {
		pg_assert_false(strpos($source, $single) !== false, $single . ' reads one date');
	}
}

// A guest without a code was found neither by the full name on their own
// ticket nor by telephone, nor by "#1001" as the screen itself writes the
// order; "12 Ali" found order 12.
function test_check_in_search_by_full_name_phone_and_order_number()
{
	$pick = pg_check_in_pick_parse('e-12-4');

	pg_assert_same(1001, pg_check_in_search_order_number('1001'), 'an order number');
	pg_assert_same(1001, pg_check_in_search_order_number(' #1001 '), 'as the list writes it');
	pg_assert_same(1001, pg_check_in_search_order_number('Sipariş #1001'), 'with its word');
	pg_assert_same(0, pg_check_in_search_order_number('12 Ali'), 'a name with a number is not an order');

	pg_assert_same('5321112233', pg_check_in_search_phone('0532 111 22 33'), 'a phone, without its leading zero');
	pg_assert_same('5321112233', pg_check_in_search_phone('+90 (532) 111-22-33'), 'and without its country code');
	pg_assert_same('5550147', pg_check_in_search_phone('555-0147'), 'a short one');
	pg_assert_same('', pg_check_in_search_phone('1001'), 'an order number is not a phone');
	pg_assert_same('', pg_check_in_search_phone('Ali 5321112233'), 'nor is a text with letters');

	$name = pg_check_in_list_sql($pick, array('q' => 'Mehmet Çelik'), false, '');
	pg_assert_same(2, substr_count($name['sql'], 'FROM form_data'), 'each word of the name is looked for on the unit\'s form');
	pg_assert_false(strpos($name['sql'], 'orders.order_number = ?') !== false, 'a name reads no order number');
	pg_assert_same(substr_count($name['sql'], '?'), count($name['params']), 'a value for each mark');
	pg_assert_same(4, count(array_intersect($name['params'], array('%Mehmet%', '%Çelik%'))), 'buyer and guest, both words');

	$phone = pg_check_in_list_sql($pick, array('q' => '0532 111 22 33'), false, '');
	pg_assert_contains('orders.billing_phone_number', $phone['sql'], 'the buyer\'s phone');
	pg_assert_contains("'mobile_phone'", $phone['sql'], 'and the guest\'s on the form');
	pg_assert_true(defined('PG_CHECK_IN_PHONE_FIELD_PATTERN') && in_array(PG_CHECK_IN_PHONE_FIELD_PATTERN, $phone['params'], true), 'a product form maps no field to a contact, so a field named for a phone counts');

	foreach (array('phone' => 1, 'attendee_phone' => 1, 'mobile-number' => 1, 'telefon' => 1, 'cep_telefonu' => 1, 'microphone' => 0, 'hotel' => 0) as $field => $is) {
		pg_assert_same($is, preg_match('/' . PG_CHECK_IN_PHONE_FIELD_PATTERN . '/', $field), $field);
	}

	pg_assert_true(in_array('%5321112233%', $phone['params'], true), 'by its digits');
	pg_assert_same(substr_count($phone['sql'], '?'), count($phone['params']), 'a value for each mark');

	pg_assert_contains('LIMIT ' . (PG_CHECK_IN_LIST_PAGE + 1), $name['sql'], 'one row more than is shown tells that there are more');
}

// One survey waits per person, on the first ticket of the order checked in.
// Undoing that ticket cancelled it though the buyer had come in with the
// order's other tickets: it goes on with one of them.
function test_check_in_undo_hands_the_survey_to_another_ticket_that_came()
{
	$done = array();
	$run = function ($waiting, $other) use (&$done) {
		$done = array();
		pg_check_in_survey_after_undo(array('id' => 41, 'order_id' => 9, 'calendar_event_id' => 12),
			function ($id) use ($waiting) { return $waiting; },
			function ($ticket) use ($other) { return $other; },
			function ($what, $id) use (&$done) { $done[] = $what . ' ' . $id; });

		return $done;
	};

	pg_assert_same(array('cancel 41', 'queue 42'), $run(true, 42), 'another ticket of the order is in: its survey waits instead');
	pg_assert_same(array('cancel 41'), $run(true, 0), 'nobody of the order came: none is sent');
	pg_assert_same(array(), $run(false, 42), 'no survey waited for this ticket: nothing is queued');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/event_check_in.php');
	pg_assert_contains('pg_check_in_survey_after_undo($ticket);', $screen, 'the undo runs it');
}

// A series' first day stays in the list until a day after its end and stood
// above today's date, chosen already on a telephone left open: a guest of
// day two was told "Already checked in".
function test_event_check_in_reads_the_country_the_name_is_written_by()
{
	// A Hungarian buyer is asked for at the door as their ticket names them.
	pg_assert_same('Kovács Anna', pg_check_in_guest_name(array(), array('billing_first_name' => 'Anna', 'billing_last_name' => 'Kovács', 'billing_country' => 'HU')));
	pg_assert_contains('orders.billing_country', PG_CHECK_IN_TICKET_COLUMNS, 'read with the ticket');
}

function test_check_in_a_date_that_ended_says_so()
{
	$at = function ($text) { return strtotime($text); };
	$event = array('start_date_and_time' => '2026-06-10 20:00:00', 'end_date_and_time' => '2026-06-11 01:00:00', 'show_end_time' => 1, 'all_day' => 0);

	pg_assert_false(pg_check_in_date_ended($event, $at('2026-06-11 00:30:00')), 'past midnight and still running');
	pg_assert_true(pg_check_in_date_ended($event, $at('2026-06-11 01:01:00')), 'over');

	$open = array('end_date_and_time' => '2026-06-10 20:00:00', 'show_end_time' => 0) + $event;
	pg_assert_false(pg_check_in_date_ended($open, $at('2026-06-11 00:30:00')), 'no end time given: not over the moment it starts');
	pg_assert_true(pg_check_in_date_ended($open, $at('2026-06-11 09:00:00')), 'over by the next morning');

	$day = array('end_date_and_time' => '2026-06-10 00:00:00', 'all_day' => 1) + $event;
	pg_assert_false(pg_check_in_date_ended($day, $at('2026-06-10 15:00:00')), 'an all-day event runs on its day');
	pg_assert_false(pg_check_in_date_ended(array(), 1), 'no date to go by');

	$rows = pg_check_in_picks_sorted(array(
		array('value' => 'yesterday', 'start' => '2026-06-09 20:00:00', 'ended' => true),
		array('value' => 'tomorrow', 'start' => '2026-06-11 20:00:00', 'ended' => false),
		array('value' => 'today', 'start' => '2026-06-10 20:00:00', 'ended' => false),
	));
	pg_assert_same(array('today', 'tomorrow', 'yesterday'), array_column($rows, 'value'), 'a date that is over comes last');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/event_check_in.php');
	pg_assert_contains("lang('This date has ended: choose the one that runs now.')", $screen, 'said beside the numbers and under each answer');
}
