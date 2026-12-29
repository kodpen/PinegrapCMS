<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rooms and devices of the staff's booking screens
 * (includes/fn/booking_agenda_rooms.php): the filter, the marks, what a free
 * time takes, the choice of another room and its write.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_rooms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');

function booking_agenda_rooms_test_resources()
{
	return array(
		1 => array('id' => '1', 'name' => 'Room 1', 'enabled' => '1', 'exceptions' => ''),
		2 => array('id' => '2', 'name' => 'Room 2', 'enabled' => '1', 'exceptions' => ''),
		3 => array('id' => '3', 'name' => 'Laser', 'enabled' => '1', 'exceptions' => ''),
		4 => array('id' => '4', 'name' => 'Old room', 'enabled' => '0', 'exceptions' => ''),
	);
}

function booking_agenda_rooms_test_service($more = array())
{
	return $more + array('id' => 1, 'length_minutes' => 60, 'buffer_before' => 0, 'buffer_after' => 0,
		'needs' => array(1 => array(1, 2), 2 => array(3)), 'needs_busy' => array(1 => array(), 2 => array(), 3 => array()),
		'room_names' => array(1 => 'Room 1', 2 => 'Room 2', 3 => 'Laser'));
}

function test_booking_agenda_rooms_filter_lists_what_may_be_chosen()
{
	$all = booking_agenda_rooms_test_resources();

	$plain = pg_booking_agenda_room_options($all, '', array(), null);
	pg_assert_same(0, $plain['chosen']);
	pg_assert_same(array(1, 2, 3), array_keys($plain['options']), 'a switched-off one without a booking is left out');

	$shown = pg_booking_agenda_room_options($all, '2', array(4), null);
	pg_assert_same(2, $shown['chosen']);
	pg_assert_same('Old room (switched off)', $shown['options'][4], 'with a booking in the shown time it stays, marked');

	pg_assert_same(4, pg_booking_agenda_room_options($all, '4', array(), null)['chosen'], 'the one chosen stays over the arrows');

	foreach (array('9', '-1', '1x', array('1'), null) as $asked) {
		pg_assert_same(0, pg_booking_agenda_room_options($all, $asked, array(), null)['chosen']);
	}
}

// A viewer of their own bookings alone learns nothing of a room only somebody
// else's booking has, not by its address either.
function test_booking_agenda_rooms_filter_keeps_to_the_scope()
{
	$all = booking_agenda_rooms_test_resources();

	pg_assert_same(array('chosen' => 0, 'options' => array(2 => 'Room 2')), pg_booking_agenda_room_options($all, '1', array(), array(2)));
	pg_assert_same(array('chosen' => 0, 'options' => array()), pg_booking_agenda_room_options($all, '1', array(1), array()));
}

function test_booking_agenda_rooms_link_keeps_the_filter()
{
	pg_assert_contains('resource=3', pg_booking_agenda_link(array('view' => 'week', 'resource' => 3), array('date' => '2027-01-04')));
	pg_assert_same('view_bookings.php?view=week', pg_booking_agenda_link(array('view' => 'week', 'resource' => 0)), 'no filter: the address of before');
}

function test_booking_agenda_rooms_marks_say_why()
{
	$zone = new DateTimeZone(date_default_timezone_get());
	$at = function ($time) use ($zone) { return (new DateTime('2027-03-02 ' . $time, $zone))->getTimestamp(); };
	$all = booking_agenda_rooms_test_resources();
	$all[1]['exceptions'] = '{"2027-03-02":[["09:00","12:00"]]}';
	$booking = function ($from, $until, $status = 'confirmed') use ($at) { return array('start_at' => $at($from), 'end_at' => $at($until), 'status' => $status, 'hold_until' => 0); };
	$one = array(array('id' => 1));
	$now = $at('00:00');

	pg_assert_same(array(), pg_booking_agenda_room_faults($one, $all, $booking('11:00', '12:00'), $now), 'inside the hours it is open');
	pg_assert_same(array('Room 1 is out of use at this time'), pg_booking_agenda_room_faults($one, $all, $booking('11:30', '12:30'), $now));
	pg_assert_same(array('Old room is switched off'), pg_booking_agenda_room_faults(array(array('id' => 4), array('id' => 2)), $all, $booking('11:00', '12:00'), $now));
	pg_assert_same(array(), pg_booking_agenda_room_faults($one, $all, $booking('13:00', '14:00'), $at('14:00')), 'one that is over needs nobody');

	foreach (array('cancelled', 'no_show', 'done', 'held') as $status) {
		pg_assert_same(array(), pg_booking_agenda_room_faults($one, $all, $booking('13:00', '14:00', $status), $now), $status);
	}

	// Past midnight, into a day out of use.
	$all[2]['exceptions'] = '{"2027-03-03":[]}';
	$night = $booking('22:00', '23:00');
	$night['end_at'] += 7200;
	pg_assert_same(array('Room 2 is out of use at this time'), pg_booking_agenda_room_faults(array(array('id' => 2)), $all, $night, $now));
}

// Closed hours given over the API are stored as the hours left open.
function test_booking_agenda_rooms_marks_read_closed_hours()
{
	if (!defined('PG_API_ENTRY')) {
		define('PG_API_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/booking_rooms.php');

	$closed = api_booking_room_closed_out(array(), array(array('day' => '2027-03-02', 'hours' => array(array('from' => '13:00', 'until' => '15:00')))), '2027-03-01');
	pg_assert_same('', $closed['error']);

	$all = booking_agenda_rooms_test_resources();
	$all[1]['exceptions'] = json_encode($closed['exceptions']);
	$start = (new DateTime('2027-03-02 14:00', new DateTimeZone(date_default_timezone_get())))->getTimestamp();
	$booking = array('start_at' => $start, 'end_at' => $start + 1800, 'status' => 'confirmed', 'hold_until' => 0);

	pg_assert_same(1, count(pg_booking_agenda_room_faults(array(array('id' => 1)), $all, $booking, $start - 90000)));
	pg_assert_same(0, count(pg_booking_agenda_room_faults(array(array('id' => 1)), $all, array('start_at' => $start - 7200, 'end_at' => $start - 3600) + $booking, $start - 90000)));
}

function test_booking_agenda_rooms_card_cuts_a_long_name()
{
	$html = pg_booking_agenda_rooms_html(array('resources' => 'Room <1>, Laser', 'room_faults' => array('Laser is switched off')));

	pg_assert_contains('text-truncate', $html);
	pg_assert_contains('title="Room &lt;1&gt;, Laser"', $html);
	pg_assert_contains('Laser is switched off', $html);
	pg_assert_same('', pg_booking_agenda_rooms_html(array('id' => 1)), 'a booking without a room is drawn as before');
}

function test_booking_agenda_rooms_times_say_what_they_take()
{
	$busy = array(1 => array(array(3600, 7200)), 2 => array(), 3 => array());
	$service = booking_agenda_rooms_test_service(array('needs_busy' => $busy));
	$takes = pg_booking_agenda_takes($service, array(0, 3600));

	pg_assert_same(array(0 => 'Room 1, Laser', 3600 => 'Room 2, Laser'), $takes);
	pg_assert_same(array(0 => 'Room 2, Laser', 3600 => 'Room 2, Laser'), pg_booking_agenda_takes($service, array(0, 3600), array(2, 3)), 'a moved booking keeps its own');
	pg_assert_same(array(), pg_booking_agenda_takes(array('id' => 1), array(0)), 'no needs');
	pg_assert_same(array(0 => 'a', 3600 => 'b · Room 2, Laser'), pg_booking_agenda_takes_labels(array(0 => 'a', 3600 => 'b'), $takes, 'Room 1, Laser'));
}

function test_booking_agenda_rooms_choices_of_a_need()
{
	$all = booking_agenda_rooms_test_resources();
	$rooms = array(array('id' => 1, 'name' => 'Room 1'), array('id' => 3, 'name' => 'Laser'));
	$view = pg_booking_agenda_need_choices(booking_agenda_rooms_test_service(), $rooms, $all, 0);

	pg_assert_same(array(1 => 'Room 1', 2 => 'Room 2'), $view['needs'][1]['options']);
	pg_assert_same(array('had' => 3, 'options' => array(3 => 'Laser'), 'others' => false), $view['needs'][2], 'a need with one resource');
	pg_assert_same(array(), $view['rest']);

	$taken = pg_booking_agenda_need_choices(booking_agenda_rooms_test_service(array('needs_busy' => array(1 => array(), 2 => array(array(0, 3600)), 3 => array()))), $rooms, $all, 0);
	pg_assert_same(array(1 => 'Room 1'), $taken['needs'][1]['options'], 'one somebody has is not offered');

	// The needs were changed after the booking was made.
	$changed = pg_booking_agenda_need_choices(booking_agenda_rooms_test_service(array('needs' => array(1 => array(2)))), $rooms, $all, 0);
	pg_assert_same(array(0 => 'None taken', 2 => 'Room 2'), $changed['needs'][1]['options']);
	pg_assert_same(array('Room 1', 'Laser'), $changed['rest'], 'what it has stays named');
	pg_assert_same(array('needs' => array(), 'rest' => array('Room 1', 'Laser')), pg_booking_agenda_need_choices(array(), $rooms, $all, 0));
}

function test_booking_agenda_rooms_chosen()
{
	$needs = array(1 => array('had' => 1, 'options' => array(1 => 'a', 2 => 'b')), 2 => array('had' => 3, 'options' => array(3 => 'c')));

	pg_assert_same(array('chosen' => array(), 'gone' => array()), pg_booking_agenda_rooms_chosen($needs, array(1 => '1', 2 => '')));
	pg_assert_same(array('chosen' => array(1 => 2), 'gone' => array()), pg_booking_agenda_rooms_chosen($needs, array(1 => '2', 7 => '9')));
	pg_assert_same(array(2), pg_booking_agenda_rooms_chosen($needs, array(2 => '5'))['gone'], 'taken meanwhile, or no room of the need');
}

function test_booking_agenda_rooms_write_takes_the_choice_or_nothing()
{
	$service = booking_agenda_rooms_test_service();
	$needs = $service['needs'];
	$free = $service['needs_busy'];

	pg_assert_same(array(3, 2), pg_booking_resource_chosen($needs, array(1, 3), array(1 => 2), $free, 0, $service), 'the other need keeps its own');
	pg_assert_same(array(1, 3), pg_booking_resource_chosen($needs, array(1, 3), array(1 => 1), array(), 0, $service), 'what it has needs not be free');
	pg_assert_same(null, pg_booking_resource_chosen($needs, array(1, 3), array(1 => 2), array(2 => array(array(0, 60))) + $free, 0, $service), 'taken');
	pg_assert_same(null, pg_booking_resource_chosen($needs, array(1, 3), array(1 => 2), array(1 => array()), 0, $service), 'switched off');
	pg_assert_same(null, pg_booking_resource_chosen($needs, array(1, 3), array(1 => 3), $free, 0, $service), 'of another need');
	pg_assert_same(null, pg_booking_resource_chosen(array(), array(1), array(1 => 2), $free, 0, $service), 'the need is gone');
}

// A bicycle breaks in the middle of a rental: one that was out earlier and is
// back can be given for the rest of the time.
function test_booking_agenda_rooms_under_way_asks_for_the_rest_only()
{
	$service = booking_agenda_rooms_test_service(array('length_minutes' => 180, 'needs_busy' => array(1 => array(), 2 => array(array(0, 3600)), 3 => array())));
	$rooms = array(array('id' => 1, 'name' => 'Room 1'), array('id' => 3, 'name' => 'Laser'));
	$free_at = function ($now) use ($service, $rooms) {
		$rest = pg_booking_service_rest($service, 0, $now);
		return array_keys(pg_booking_agenda_need_choices($rest['service'], $rooms, booking_agenda_rooms_test_resources(), $rest['start'])['needs'][1]['options']);
	};

	pg_assert_same(array(1), $free_at(-60), 'not begun: the whole time');
	pg_assert_same(array(1), $free_at(1800), 'still out');
	pg_assert_same(array(1, 2), $free_at(7259), 'back again');

	$rest = pg_booking_service_rest($service, 0, 7259);
	pg_assert_same(array(7200, 60), array($rest['start'], $rest['service']['length_minutes']), 'until the end it has');
	pg_assert_same($service, pg_booking_service_rest($service, 0, 10800)['service'], 'over');
	pg_assert_same(0, pg_booking_resource_lane(array('take' => array(2), 'under_way' => true, 'start' => 0, 'now' => 0, 'booking_id' => 1), 0), 'the lane of the start stays');
}

function test_booking_agenda_rooms_marks_only_what_is_left()
{
	$all = booking_agenda_rooms_test_resources();
	$zone = new DateTimeZone(date_default_timezone_get());
	$at = function ($time) use ($zone) {
		return (new DateTime('2027-03-02 ' . $time, $zone))->getTimestamp();
	};
	$all[1]['exceptions'] = json_encode(array('2027-03-02' => array(array('12:00', '24:00'))));
	$booking = array('start_at' => $at('11:00'), 'end_at' => $at('15:00'), 'status' => 'confirmed', 'hold_until' => 0);

	pg_assert_same(1, count(pg_booking_agenda_room_faults(array(array('id' => 1)), $all, $booking, $at('11:30'))));
	pg_assert_same(0, count(pg_booking_agenda_room_faults(array(array('id' => 1)), $all, $booking, $at('12:30'))), 'in use again');
}

// The needs were changed after the booking was made, and two of its rooms are
// of one need now: the select stands for the first, the other stays.
function test_booking_agenda_rooms_two_of_one_need()
{
	$busy = array(1 => array(), 2 => array(), 3 => array());
	$service = booking_agenda_rooms_test_service(array('needs' => array(1 => array(1, 2, 3)), 'needs_busy' => $busy));
	$rooms = array(array('id' => 2, 'name' => 'Room 2'), array('id' => 1, 'name' => 'Room 1'));
	$view = pg_booking_agenda_need_choices($service, $rooms, booking_agenda_rooms_test_resources(), 0);

	pg_assert_same(1, $view['needs'][1]['had']);
	pg_assert_same(array('Room 2'), $view['rest']);
	pg_assert_same(array(1 => 'Room 1', 3 => 'Laser'), $view['needs'][1]['options'], 'the one that stays is no choice');
	pg_assert_same(array(2, 3), pg_booking_resource_chosen($service['needs'], array(1, 2), array(1 => 3), $busy, 0, $service), 'only the one the select stands for goes');
}

// The Site API's bookings read booking_move.php; the file of the screens
// comes only with a write.
function test_booking_agenda_rooms_file_is_not_read_by_a_call()
{
	foreach (array('includes/fn/booking_move.php', 'includes/api/resources/bookings.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(0, preg_match('/^require_once\([^\n]*booking_agenda_rooms\.php/m', $source), $file);
		pg_assert_same(1, preg_match('/^\s+require_once\([^\n]*booking_agenda_rooms\.php/m', $source), $file);
	}
}

function test_booking_agenda_rooms_open_to_change()
{
	$booking = array('status' => 'confirmed', 'slot_at' => '10', 'end_at' => '100');

	pg_assert_true(pg_booking_agenda_rooms_open($booking, 99));
	pg_assert_false(pg_booking_agenda_rooms_open($booking, 100), 'over');
	pg_assert_false(pg_booking_agenda_rooms_open(array('slot_at' => null) + $booking, 1), 'a request without its time');

	foreach (array('held', 'cancelled', 'no_show', 'done') as $status) {
		pg_assert_false(pg_booking_agenda_rooms_open(array('status' => $status) + $booking, 1), $status);
	}
}

// A booking is as long as it was made for; a whole day over a clock change is
// one still.
function test_booking_agenda_rooms_as_long_as_the_booking()
{
	$was = date_default_timezone_get();
	date_default_timezone_set('America/Chicago');
	$day = (new DateTime('2027-03-14 00:00'))->getTimestamp();

	pg_assert_same(1440, pg_booking_service_as_booked(array('length_minutes' => 1440), array('start_at' => $day, 'end_at' => $day + 82800))['length_minutes'], '23 hours are the whole day');
	pg_assert_same(45, pg_booking_service_as_booked(array('length_minutes' => 60), array('start_at' => $day, 'end_at' => $day + 2700))['length_minutes'], 'the service was made longer since');
	date_default_timezone_set($was);
}

function test_booking_agenda_rooms_in_the_audit_trail()
{
	$row = array('service_id' => 1, 'staff_id' => 2, 'start_at' => 3, 'end_at' => 4, 'status' => 'confirmed', 'source' => 'panel', 'notes' => '', 'name' => 'Ada');

	pg_assert_false(array_key_exists('resources', pg_booking_agenda_audit_fields($row)), 'without a room the line is the one of before');
	pg_assert_same('Room 1', pg_booking_agenda_audit_fields($row + array('resources' => 'Room 1'))['resources']);
	pg_assert_same(false, strpos(json_encode(pg_booking_agenda_audit_fields($row + array('resources' => 'Room 1'))), 'Ada'));
}

function test_booking_agenda_rooms_moved_text()
{
	pg_assert_same('', pg_booking_agenda_rooms_moved_text('Room 1', 'Room 1'));
	pg_assert_same('The booking now takes Room 2 instead of Room 1.', pg_booking_agenda_rooms_moved_text('Room 1', 'Room 2'));
	pg_assert_same('The booking now takes Room 2.', pg_booking_agenda_rooms_moved_text('', 'Room 2'));
	pg_assert_same('The booking no longer takes Room 1.', pg_booking_agenda_rooms_moved_text('Room 1', ''));
}

// A site without a room, and a service without needs, are read as before.
function test_booking_agenda_rooms_nothing_changes_without_one()
{
	$service = array('id' => 1, 'needs_resources' => '0', 'length_minutes' => 30);
	pg_assert_same($service, pg_booking_agenda_service_on($service, '2027-03-02', 0));
	pg_assert_same(array('id' => 5, 'took_resources' => '0'), pg_booking_agenda_with_rooms(array('id' => 5, 'took_resources' => '0')));
	pg_assert_same(array(array('id' => 5)), pg_booking_agenda_rows_rooms(array(array('id' => 5)), array(), 0));
	pg_assert_same(array('time', 'status', 'customer', 'contact', 'service', 'staff'), array_keys(pg_booking_agenda_list_columns()));

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_bookings.php');
	pg_assert_contains("\$bookings_resource_id = \$bookings_rooms['resources'] ? \$bookings_rooms['chosen'] : null;", $screen);
	pg_assert_contains("(\$resource_id !== null) ? pg_booking_row_took_sql() : ''", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php'), 'without a room the rows come from the query of before');
}

function test_booking_agenda_rooms_save_goes_through_the_locks()
{
	$write = pg_test_function_source('pg_booking_agenda_status_write');
	pg_assert_contains('pg_booking_resource_own_write($booking[\'id\'], $now, false, function', $write);
	pg_assert_contains("' AND updated_at = '", $write, 'only while the booking is as it was read');
	pg_assert_contains("\$booking_now, \$rooms['chosen'], ", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php'));
}
