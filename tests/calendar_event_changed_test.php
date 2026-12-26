<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a calendar event that changes after places on it were reserved
 * (includes/fn/calendar_event_changed.php): which reserved dates no longer
 * take place, and the waiting messages that are cancelled or move with it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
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

function calendar_event_changed_test_profile($overrides = array())
{
	return $overrides + array(
		'schedule_period' => 'before',
		'schedule_length' => '1',
		'schedule_unit'   => 'days',
		'schedule_time'   => '00:00:00',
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

function test_calendar_event_changed_message_start()
{
	$base = strtotime('2027-03-10 19:00:00');
	$at = function ($profile) use ($base) {
		return date('Y-m-d H:i:s', pg_calendar_event_message_start(calendar_event_changed_test_profile($profile), $base));
	};

	pg_assert_same('2027-03-09 19:00:00', $at(array()), 'a day before');
	pg_assert_same('2027-03-10 16:00:00', $at(array('schedule_length' => '3', 'schedule_unit' => 'hours')), 'three hours before');
	pg_assert_same('2027-03-09 10:00:00', $at(array('schedule_time' => '10:00:00')), 'a day before, back to 10:00');
	pg_assert_same('2027-03-08 21:00:00', $at(array('schedule_time' => '21:00:00')), '21:00 is later, so the day before that');
	pg_assert_same('2027-03-11 21:00:00', $at(array('schedule_period' => 'after', 'schedule_time' => '21:00:00')), 'a day after, on to 21:00');
	pg_assert_same('2027-03-12 10:00:00', $at(array('schedule_period' => 'after', 'schedule_time' => '10:00:00')), '10:00 is earlier, so the day after that');
	pg_assert_same('2027-03-10 19:00:00', $at(array('schedule_length' => '0')), 'at the start');
}

function test_calendar_event_changed_message_moves_with_the_event()
{
	$was = strtotime('2027-03-10 19:00:00');
	$now = strtotime('2027-03-24 15:00:00');
	$move = function ($stored, $profile = array(), $to = null) use ($was, $now) {
		return date('Y-m-d H:i:s', pg_calendar_event_message_moved_start(strtotime($stored), $was, $to ?? $now, calendar_event_changed_test_profile($profile)));
	};

	pg_assert_same('2027-03-23 15:00:00', $move('2027-03-09 19:00:00'), 'postponed two weeks: a day before the new start');
	pg_assert_same('2027-03-23 10:00:00', $move('2027-03-09 10:00:00', array('schedule_time' => '10:00:00')), 'at its own time of day');
	pg_assert_same('2027-03-22 08:00:00', $move('2027-03-08 08:00:00'), 'one a person timed moves by the same days');
	pg_assert_same('2027-03-09 19:00:00', $move('2027-03-09 19:00:00', array(), $was), 'the event did not move');
	pg_assert_same('2027-03-09 19:00:00', $move('2027-03-09 19:00:00', array(), 0), 'the event is gone: the time stays');
	pg_assert_same(0, pg_calendar_event_message_moved_start(0, $was, $now, calendar_event_changed_test_profile()), 'one with no time keeps none');
}

function test_calendar_event_changed_end_of_a_date()
{
	$end = function ($event) {
		return date('Y-m-d H:i:s', pg_calendar_event_base_time($event + array('all_day' => '0', 'start_date_and_time' => '2027-03-10 09:00:00'), 'calendar_event_end_time'));
	};

	pg_assert_same('2027-03-14 17:00:00', $end(array('end_date_and_time' => '2027-03-14 17:00:00')), 'the last of five days');
	pg_assert_same('2027-03-14 23:59:59', $end(array('all_day' => '1', 'end_date_and_time' => '2027-03-14 23:59:00')), 'an all-day event ends with its last day');
	pg_assert_same('2027-03-10 23:59:59', $end(array('all_day' => '1', 'end_date_and_time' => '0000-00-00 00:00:00')), 'its only day');

	foreach (array('0000-00-00 00:00:00', '', '2027-03-09 08:00:00') as $none) {
		pg_assert_same('2027-03-10 09:00:00', $end(array('end_date_and_time' => $none)), 'no end: as it starts, ' . $none);
	}

	$event = array('all_day' => '1', 'start_date_and_time' => '2027-03-10 09:00:00', 'end_date_and_time' => '2027-03-14 17:00:00');
	pg_assert_same(strtotime('2027-03-10 09:00:00'), pg_calendar_event_base_time($event, 'calendar_event_start_time'), 'the start stays the start');
	pg_assert_same(0, pg_calendar_event_base_time(false, 'calendar_event_end_time'), 'the event is gone');
}

function test_calendar_event_changed_message_follows_the_end()
{
	$was = strtotime('2027-03-14 17:00:00');
	$profile = calendar_event_changed_test_profile(array('schedule_period' => 'after', 'schedule_time' => '18:00:00'));
	$move = function ($stored, $to) use ($was, $profile) {
		return date('Y-m-d H:i:s', pg_calendar_event_message_moved_start(strtotime($stored), $was, strtotime($to), $profile));
	};

	pg_assert_same('2027-03-17 18:00:00', $move('2027-03-15 18:00:00', '2027-03-16 17:00:00'), 'two days longer');
	pg_assert_same('2027-03-13 18:00:00', $move('2027-03-15 18:00:00', '2027-03-12 17:00:00'), 'two days shorter');
	pg_assert_same('2027-03-19 09:00:00', $move('2027-03-17 09:00:00', '2027-03-16 17:00:00'), 'one a person timed moves by the same days');
}

function test_calendar_event_changed_is_asked_where_events_are_saved()
{
	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$cancelled = strpos($job, 'pg_calendar_event_messages_cancel_gone(');

	pg_assert_true(($cancelled !== false) && ($cancelled < strpos($job, 'pg_email_campaigns_close_begun(time()')), 'before a begun event\'s message is closed and its follow-ups are made');
	pg_assert_true(($cancelled !== false) && ($cancelled < strpos($job, 'pg_email_retry_ready()')), 'before recipients are picked');

	foreach (array('/edit_calendar_event.php', '/includes/api/resources/calendars.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		$read = strpos($source, 'pg_calendar_event_messages_waiting(');
		$follow = strpos($source, 'pg_calendar_event_messages_follow(');

		pg_assert_true(($read !== false) && ($follow !== false) && ($read < $follow), $file . ' reads the messages, saves, then moves them');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ws_change_write_calendar_event(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);
	$read = strpos($body, 'pg_calendar_event_messages_waiting($id)');
	$write = strpos($body, 'UPDATE calendar_events SET');
	$follow = strpos($body, 'pg_calendar_event_messages_follow($id, $waiting_messages)');

	pg_assert_true(($read !== false) && ($follow !== false) && ($read < $write) && ($write < $follow), 'an approved change reads the messages, saves, then moves them');
}

// A series with separate places made smaller after places were sold kept the
// old size on every date already reserved: 100 places cut to 50 with 60 sold
// went on selling the 40 left of the 100.
function test_calendar_event_changed_places_follow_the_new_size()
{
	pg_assert_same(-50, pg_calendar_event_spots_shift(40, -10, 100, 50), 'smaller: every place taken off, the write stops at none left');
	pg_assert_same(-50, pg_calendar_event_spots_shift(70, 20, 100, 50), 'smaller with 30 sold leaves 20');
	pg_assert_same(20, pg_calendar_event_spots_shift(40, 60, 100, 120), 'larger: the new places are added');
	pg_assert_same(40, pg_calendar_event_spots_shift(0, 40, 50, 100), 'larger after more was sold than fitted: only what is really free');
	pg_assert_same(0, pg_calendar_event_spots_shift(0, 0, 50, 60), 'and none while it is still over full');
	pg_assert_same(20, pg_calendar_event_spots_shift(30, 60, 100, 120), 'places staff held back stay held back');
	pg_assert_same(20, pg_calendar_event_spots_shift(40, null, 100, 120), 'without a count of the orders the difference is added');
	pg_assert_same(0, pg_calendar_event_spots_shift(40, 40, 100, 100), 'same size, nothing moves');
}

function test_calendar_event_changed_places_follow_only_a_series_counted_by_date()
{
	$series = array('recurrence' => 1, 'separate_reservations' => 1, 'reservations' => 1, 'limit_reservations' => 1, 'number_of_initial_spots' => 100);

	pg_assert_true(pg_calendar_event_spots_by_date($series), 'separate places on every date');

	foreach (array('recurrence', 'separate_reservations', 'reservations', 'limit_reservations') as $flag) {
		pg_assert_false(pg_calendar_event_spots_by_date(array($flag => 0) + $series), 'not without ' . $flag);
	}

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	pg_assert_true(strpos($screen, 'pg_calendar_event_spots_settings(') < strpos($screen, 'UPDATE calendar_events'), 'the size is read before the save');
	pg_assert_true(strpos($screen, 'pg_calendar_event_spots_follow(') > strpos($screen, 'UPDATE calendar_events'), 'and the dates follow after it');
}

// Removing a date, moving an event and deleting it said nothing of those who
// had reserved, and nobody writes to them by itself.
function test_calendar_event_changed_counts_the_places_still_to_come()
{
	$groups = array(
		array('recurrence_number' => 0, 'places' => 5),
		array('recurrence_number' => 1, 'places' => 3),
		array('recurrence_number' => 2, 'places' => 2),
		array('recurrence_number' => 9, 'places' => 7),
	);
	$to_come = function ($number) {
		return in_array($number, array(1, 2), true);
	};

	pg_assert_same(5, pg_calendar_event_places_to_come($groups, $to_come), 'a date that is over or already gone has nobody to tell');
	pg_assert_same(0, pg_calendar_event_places_to_come(array(), $to_come), 'nobody reserved');
}

function test_calendar_event_changed_tells_staff_who_has_reserved()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	$remove = file_get_contents(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php');

	pg_assert_same(2, substr_count($screen, 'pg_calendar_event_places_reserved('), 'Edit Event says it before Delete and after a move');
	$takes = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_remove.php');
	pg_assert_true(strpos($takes, 'pg_calendar_event_places_reserved(') < strpos($takes, 'INSERT INTO calendar_event_exceptions'), 'Remove counts before the date is gone');
	pg_assert_contains('pg_calendar_event_notice_words(', $remove, 'and says so');
}

// A reservation that was cancelled, or refunded whole, leaves nobody to
// remind: the message "your pick-up is tomorrow" still went out. The query
// asks for a line the person once had on the date and none that still stands.
function test_calendar_event_changed_message_of_a_cancelled_reservation()
{
	$sql = (string) preg_replace('/\s+/', ' ', pg_calendar_event_messages_unreserved_sql());
	$parts = explode(' AND NOT EXISTS ', $sql);

	pg_assert_same(2, count($parts), 'one group that stands is asked for');
	pg_assert_contains("(email_campaigns.status = 'ready')", $parts[0], 'only one that waits');
	pg_assert_contains('(email_campaigns.start_time <= NOW())', $parts[0], 'only when due, so a restored order loses nothing');
	pg_assert_contains("(orders.status <> 'incomplete')", $parts[0], 'the person had a placed order of the date');
	pg_assert_contains("(orders.status NOT IN ('incomplete', 'cancelled'))", $parts[1], 'a cancelled one does not stand');
	pg_assert_contains('(order_items.quantity > ', $parts[1], 'nor one refunded whole');

	foreach ($parts as $part) {
		pg_assert_contains('order_items.calendar_event_id = email_campaigns.action_item_id', $part, 'the same event');
		pg_assert_contains('order_items.recurrence_number = email_campaigns.calendar_event_recurrence_number', $part, 'the same date');
		pg_assert_contains('orders.contact_id = email_recipients.contact_id', $part, 'the same person');
	}

	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');

	pg_assert_true(strpos($job, 'pg_calendar_event_messages_cancel_unreserved(') !== false, 'asked by the campaign job');
	pg_assert_true(strpos($job, 'pg_calendar_event_messages_cancel_unreserved(') < strpos($job, 'function email_campaign_job_prepare('), 'before it sends');
}

function test_calendar_event_changed_place_given_back()
{
	$line = function ($status, $quantity = 1, $returned = 0) {
		return array('status' => $status, 'quantity' => (string) $quantity, 'returned' => (string) $returned);
	};

	pg_assert_true(pg_calendar_event_place_given_back(array($line('cancelled'))), 'the order was cancelled');
	pg_assert_true(pg_calendar_event_place_given_back(array($line('complete', 2, 2))), 'both places were returned');
	pg_assert_true(pg_calendar_event_place_given_back(array($line('cancelled'), $line('exported', 1, 1))), 'one order cancelled, the other returned');
	pg_assert_false(pg_calendar_event_place_given_back(array($line('complete', 2, 1))), 'one of two places is kept');
	pg_assert_false(pg_calendar_event_place_given_back(array($line('cancelled'), $line('complete'))), 'cancelled, then signed up again');
	pg_assert_true(pg_calendar_event_place_given_back(array($line('cancelled'), $line('incomplete'))), 'a cart holds no place');
	pg_assert_false(pg_calendar_event_place_given_back(array($line('incomplete'))), 'a cart gave none back');
	pg_assert_false(pg_calendar_event_place_given_back(array()), 'no order is known: the message stays');
}

// A flow's reminder waits as a campaign does: after a move it still went to
// the old day.
function test_calendar_event_changed_flow_wait_moves_with_the_event()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');

	$now = mktime(12, 0, 0, 5, 1, 2026);
	$start = mktime(19, 0, 0, 5, 15, 2026);
	$box = array('mode' => 'until', 'at' => '{{trigger.start_at}}', 'amount' => 1, 'unit' => 'days', 'time' => '', 'passed' => 'end');

	pg_assert_same(mktime(19, 0, 0, 5, 14, 2026), pg_calendar_event_flow_wait_moved($box, array('start_at' => $start), $now), 'a day before the new start');
	pg_assert_same(mktime(19, 0, 0, 5, 15, 2026), pg_calendar_event_flow_wait_moved(array('amount' => 0) + $box, array('start_at' => $start), $now), 'the start itself');
	pg_assert_same($now, pg_calendar_event_flow_wait_moved($box, array('start_at' => $now + 3600), $now), 'moved nearer than the day before: at once');
	pg_assert_same(null, pg_calendar_event_flow_wait_moved($box, array('start_at' => $now - 3600), $now), 'the new start has passed');
	pg_assert_same(null, pg_calendar_event_flow_wait_moved(array('at' => '2026-05-10') + $box, array('start_at' => $start), $now), 'a written date is its own');
	pg_assert_same(null, pg_calendar_event_flow_wait_moved(array('mode' => 'for') + $box, array('start_at' => $start), $now), 'a time to wait counts from the reservation');

	$end = array('at' => '{{trigger.end_at}}', 'amount' => 0) + $box;
	pg_assert_same($start + 7200, pg_calendar_event_flow_wait_moved($end, array('end_at' => $start + 7200), $now), 'the new end');
	pg_assert_same(null, pg_calendar_event_flow_wait_moved($end, array('start_at' => $start), $now), 'only the start moved: a wait for the end stays');
	pg_assert_same(null, pg_calendar_event_flow_wait_moved($box, array('end_at' => $start), $now), 'only the end moved: a wait for the start stays');
}

// A wait "a day after the end": the event made longer, shorter or moved.
function test_calendar_event_changed_flow_wait_after_the_end()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');

	$box = array('mode' => 'until', 'side' => 'after', 'at' => '{{trigger.end_at}}', 'amount' => 1, 'unit' => 'days', 'time' => '', 'passed' => 'end');
	$now = mktime(12, 0, 0, 5, 4, 2026);
	$moved = function ($end, $change = array()) use ($box, $now) {
		return pg_calendar_event_flow_wait_moved($change + $box, array('end_at' => $end), $now);
	};

	pg_assert_same(mktime(19, 0, 0, 5, 16, 2026), $moved(mktime(19, 0, 0, 5, 15, 2026)), 'a day after the new end');
	pg_assert_same(mktime(10, 0, 0, 5, 17, 2026), $moved(mktime(19, 0, 0, 5, 15, 2026), array('time' => '10:00')), 'on to its time of day');
	pg_assert_same(mktime(18, 0, 0, 5, 4, 2026), $moved(mktime(18, 0, 0, 5, 3, 2026)), 'over since yesterday evening: the rest of the day');
	pg_assert_same($now, $moved(mktime(9, 0, 0, 5, 3, 2026)), 'made shorter, its moment has passed: at once');
	pg_assert_same(null, $moved(mktime(9, 0, 0, 5, 3, 2026), array('amount' => 0)), 'at the end itself: left alone, as on the other side');
}

function test_calendar_event_changed_flow_boxes_ask_whether_the_reservation_stands()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');

	pg_assert_same('', ws_flow_reservation_over_line(array('event' => 'order.created', 'event_payload' => array('id' => 1))), 'a run of another start is not asked');

	foreach (array('flow_mail_person.php' => 'ws_flow_mail_person', 'flow_sms_box.php' => 'ws_step_sms_person') as $file => $function) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$body = substr($source, (int) strpos($source, 'function ' . $function . '('), 1500);

		pg_assert_contains('ws_flow_reservation_over_line(', $body, $function . ' asks before it writes');
	}
}

// An exhibition made two weeks longer moved nobody's date, yet the save told
// staff to write to those who reserved and to refund their orders.
function test_calendar_event_longer_series_moved_nobody()
{
	$stored = function ($overrides = array(), $rooms = array(3)) {
		return json_encode(array(array_merge(array('start_time' => '2027-02-02 11:00:00', 'end_time' => '2027-02-02 12:00:00', 'all_day' => '0',
			'location' => 'East wing', 'recurrence' => '1', 'recurrence_number' => '59', 'recurrence_type' => 'day', 'recurrence_day_mon' => '0'), $overrides), $rooms));
	};

	pg_assert_false(pg_calendar_event_moved($stored(), $stored()), 'the same save again');
	pg_assert_false(pg_calendar_event_moved($stored(), $stored(array('recurrence_number' => '71'))), 'a longer series');
	pg_assert_true(pg_calendar_event_moved($stored(), $stored(array('recurrence_number' => '40'))), 'a shorter series cuts dates off');
	pg_assert_true(pg_calendar_event_moved($stored(), $stored(array('recurrence_number' => '71', 'recurrence_day_mon' => '1'))), 'other weekdays');
	pg_assert_true(pg_calendar_event_moved($stored(), $stored(array('location' => 'West wing'))), 'another place');
	pg_assert_true(pg_calendar_event_moved($stored(), $stored(array(), array(4))), 'another room');
	pg_assert_contains('pg_calendar_event_moved($when_and_where, ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_calendar_event.php'));
}

function test_calendar_event_changed_one_waiting_message_a_person()
{
	$profile = array('id' => '7', 'schedule_base' => 'calendar_event_start_time');
	$sql = pg_calendar_event_message_waits_sql($profile, 3, 2, 11, 'parent@example.test');

	foreach (array("email_campaign_profile_id = '7'", "action_item_id = '3'", "calendar_event_recurrence_number = '2'", "contact_id = '11'", "status IN ('ready', 'paused')") as $part) {
		pg_assert_contains($part, $sql);
	}

	pg_assert_contains(pg_email_address_sql('email_recipients.email_address', 'parent@example.test'), $sql, 'an accent in the address counts');

	$end = pg_calendar_event_message_waits_sql(array('schedule_base' => 'calendar_event_end_time') + $profile, 3, 0, 11, 'parent@example.test');
	pg_assert_contains("calendar_event_recurrence_number = '0'", $end, 'a single event, timed from its end');

	pg_assert_same('', pg_calendar_event_message_waits_sql(array('schedule_base' => 'action') + $profile, 3, 2, 11, 'parent@example.test'), 'a message about the reservation itself goes for each');
}

function test_calendar_event_changed_one_waiting_message_is_asked_before_the_write()
{
	$source = pg_test_function_source('pg_auto_campaigns_write');
	$asked = strpos($source, 'pg_calendar_event_message_waits(');

	pg_assert_true($asked !== false, 'asked');
	pg_assert_true($asked < strpos($source, 'INSERT INTO email_campaigns'), 'before the campaign is written');
	$loaded = strpos($source, '/includes/fn/calendar_event_changed.php');
	pg_assert_true(($loaded !== false) && ($loaded < $asked), 'its file is loaded on demand');
}
