<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a booking's move proposed on a change card (includes/workspace/
 * change_booking_move.php).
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A staff member or a start makes a change a move; the tick alone does not.
function test_ws_booking_move_asked()
{
	pg_assert_true(ws_booking_move_asked(array('staff_id' => 4)));
	pg_assert_true(ws_booking_move_asked(array('start_at' => '2027-01-05 10:00:00', 'notify' => 0)));
	pg_assert_false(ws_booking_move_asked(array('notify' => 0)));
	pg_assert_false(ws_booking_move_asked(array('status' => 'cancelled')));
}

// The booking kind takes a staff member, a start and the customer's tick on
// an update, laid beside what the booking holds; every one of them asks.
function test_ws_booking_move_is_in_the_catalogue()
{
	$types = ws_ai_agenda_kinds(true);
	$fields = ws_change_fields_for($types['booking'], 'update');

	pg_assert_same(array('int', 'staff_id'), array($fields['staff_id'][0], $fields['staff_id'][3]), 'the staff member is compared');
	pg_assert_same(array('datetime', '__start'), array($fields['start_at'][0], $fields['start_at'][3]), 'the start is compared');
	pg_assert_same(array('bool', ''), array($fields['notify'][0], $fields['notify'][3]), 'the tick is no value of the booking');
	pg_assert_true(isset(ws_change_fields_for($types['booking'], 'create')['start_at']), 'a new one still takes its start');

	foreach (array(array('staff_id'), array('start_at'), array('start_at', 'notify')) as $names) {
		pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('booking', 'update', $names, $types), implode(', ', $names) . ' asks');
	}

	pg_assert_same(null, ws_agent_undo_reverse(array('record_type' => 'booking', 'action' => 'update', 'record_id' => 12,
		'fields' => json_encode(array(array('name' => 'staff_id', 'from' => 3, 'to' => 4)))), $types), 'a move mailed to the customer is not taken back by a button');
	pg_assert_same('propose_change:booking', ws_ai_parity_writes()['calendars']['bookings.move'], 'no longer owed');
}

// The card always says whether the customer is told; the tick is on unless
// the proposal says otherwise.
function test_ws_booking_move_fill()
{
	$staff = array('name' => 'staff_id', 'from' => 3, 'to' => 4);
	$quiet = array('name' => 'notify', 'from' => null, 'to' => false);

	pg_assert_same(array($staff, array('name' => 'notify', 'from' => null, 'to' => true)), ws_booking_move_fill('update', array($staff)), 'told by default');
	pg_assert_same(array($staff, $quiet), ws_booking_move_fill('update', array($quiet, $staff)), 'the tick stands last');
	pg_assert_same(array('staff_id', 'start_at', 'notify'), array_column(ws_booking_move_fill('update', array($quiet, array('name' => 'start_at', 'from' => 'a', 'to' => 'b'), $staff)), 'name'), 'who, when, told');
	pg_assert_same(array($staff), ws_booking_move_fill('create', array($staff)), 'a new booking has no such tick');
	pg_assert_same(array(array('name' => 'status', 'from' => 'requested', 'to' => 'confirmed')), ws_booking_move_fill('update', array(array('name' => 'status', 'from' => 'requested', 'to' => 'confirmed'))), 'nor a status');
}

// What is left out stays as the booking has it; the day is the start's in the
// site's zone; an hour the clocks skip is no start.
function test_ws_booking_move_choice()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	try {
		$row = array('staff_id' => 3, 'start_at' => gmmktime(9, 0, 0, 3, 2, 2027));

		pg_assert_same(array('staff_id' => 4, 'start_at' => $row['start_at'], 'day' => '2027-03-02'), ws_booking_move_choice($row, array('staff_id' => 4)), 'handed over at its time');
		pg_assert_same(array('staff_id' => 3, 'start_at' => gmmktime(23, 0, 0, 3, 4, 2027), 'day' => '2027-03-05'), ws_booking_move_choice($row, array('start_at' => '2027-03-05 00:00:00')), 'a whole day starts at midnight');
		pg_assert_same(0, ws_booking_move_choice($row, array('start_at' => '2027-03-28 02:30:00'))['start_at'], 'a skipped hour');
	} finally {
		date_default_timezone_set($zone);
	}
}

// A move goes alone: no status, no reason, no tick without a move.
function test_ws_booking_move_fields_refusal()
{
	pg_assert_same('', ws_booking_move_fields_refusal(array('staff_id' => 4, 'start_at' => '2027-03-02 10:00:00', 'notify' => false)));
	pg_assert_true(ws_booking_move_fields_refusal(array('staff_id' => 4, 'status' => 'confirmed')) !== '', 'with a status');
	pg_assert_true(ws_booking_move_fields_refusal(array('staff_id' => 4, 'reason' => 'x')) !== '', 'with a reason');
	pg_assert_true(ws_booking_move_fields_refusal(array('notify' => false)) !== '', 'the tick alone');
	pg_assert_true(ws_booking_move_fields_refusal(array('status' => 'cancelled', 'notify' => false)) !== '', 'the tick with a cancellation');
	pg_assert_true(ws_ai_agenda_booking_refusal('create', array('status' => 'confirmed', 'notify' => false)) !== '', 'the tick on a new booking');
}

// Why a move is refused, in the words of Edit Booking.
function test_ws_booking_move_refusal_text()
{
	$now = gmmktime(8, 0, 0, 3, 1, 2027);
	$start = gmmktime(9, 0, 0, 3, 2, 2027);
	$booking = array('id' => 12, 'service_id' => 1, 'staff_id' => 3, 'start_at' => $start, 'status' => 'confirmed');
	$service = array('id' => 1, 'length_minutes' => 60);
	$member = array('enabled' => 1, 'account_enabled' => true, 'service_ids' => array(1));
	$staff = array(3 => array('id' => 3, 'name' => 'Maya') + $member, 4 => array('id' => 4, 'name' => 'Lucas') + $member, 5 => array('id' => 5, 'name' => 'Off', 'enabled' => 0) + $member);
	$say = function ($booking, $service, $scope, $staff_id, $start_at, $starts) use ($staff, $now) {
		$choice = array('staff_id' => $staff_id, 'start_at' => $start_at, 'day' => '2027-03-02');

		return ws_booking_move_refusal_text($booking, $service, pg_booking_move_targets($staff, $booking, $scope, $service), $choice, $starts, $now);
	};

	pg_assert_same('', $say($booking, $service, null, 4, $start, array($start)), 'handed over');
	pg_assert_same('', $say($booking, $service, 3, 3, $start + 3600, array($start + 3600)), 'a member moves their own in time');
	pg_assert_same(lang('This time has just been taken. Choose another one.'), $say($booking, $service, null, 4, $start, array()), 'taken meanwhile');
	pg_assert_same(lang('This booking can no longer be moved.'), $say(array('status' => 'cancelled') + $booking, $service, null, 4, $start, array($start)), 'cancelled meanwhile');
	pg_assert_same(lang('This booking can no longer be moved.'), $say($booking, null, null, 4, $start, array($start)), 'its service is gone');
	pg_assert_same(lang('Choose a time'), $say($booking, $service, null, 4, 0, array()), 'no such hour');
	pg_assert_true($say($booking, $service, null, 3, $start, array()) !== '', 'it stands there already');

	$no_target = $say($booking, $service, 3, 4, $start, array($start));
	pg_assert_true(($no_target !== '') && ($no_target !== lang('Choose a staff member')), 'a member hands none over, and is told why');
	pg_assert_same($no_target, $say($booking, $service, null, 5, $start, array($start)), 'nor may one switched off take it');
}

// The booking a card was made against: another staff member or start since
// makes it out of date, a confirmation or a note does not.
function test_ws_booking_move_out_of_date()
{
	$record = array('id' => 12, 'service_id' => 1, 'staff_id' => 3, 'start_at' => 1803978000, 'status' => 'requested');
	$item = ws_change_item_kept('booking', array('name' => 'start_at', 'from' => 'a', 'to' => 'b'), $record);

	pg_assert_false(ws_change_item_moved('booking', $item, $record), 'as it was');
	pg_assert_false(ws_change_item_moved('booking', $item, array('status' => 'confirmed') + $record), 'confirmed since');
	pg_assert_true(ws_change_item_moved('booking', $item, array('staff_id' => 4) + $record), 'handed over since');
	pg_assert_true(ws_change_item_moved('booking', $item, array('start_at' => 1803981600) + $record), 'moved since');
	pg_assert_same(array('name' => 'status', 'from' => 'a', 'to' => 'b'), ws_change_item_kept('booking', array('name' => 'status', 'from' => 'a', 'to' => 'b'), $record), 'a status card keeps nothing more');
}

// The card says in plain words how the customer is told.
function test_ws_booking_move_told_text()
{
	$both = ws_booking_move_told_text(true, true);

	pg_assert_same(4, count(array_unique(array($both, ws_booking_move_told_text(true, false), ws_booking_move_told_text(false, true), ws_booking_move_told_text(false, false)))), 'each case has its words');
	pg_assert_same(lang('The customer is told of the move by e-mail and text message.'), $both);
}

// A moment with its offset, as the API writes one, is read in the site's
// zone; one the local clock shows twice is not guessed.
function test_ws_booking_move_local_start()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	try {
		$start = array('datetime', 0, 'Time', '__start');

		pg_assert_same('2027-03-02 10:00:00', ws_change_value($start, '2027-03-02T09:00:00Z'));
		pg_assert_same('2027-03-02 10:00:00', ws_change_value($start, '2027-03-02T12:00+03:00'));
		pg_assert_same('2027-03-02 10:00:00', ws_change_value($start, '2027-03-02 10:00'), 'the site\'s own time');
		pg_assert_same('2027-03-02 00:00:00', ws_change_value($start, '2027-03-02'), 'a day');
		$twice = array(ws_change_value($start, '2027-10-31T00:30:00Z'), ws_change_value($start, '2027-10-31T01:30:00Z'));
		pg_assert_same(array('2027-10-31 02:30:00'), array_values(array_filter($twice)), 'of the two 02:30 of the night the clocks go back only the one the site would read');
		pg_assert_same(null, ws_change_value($start, '2027-13-02T09:00:00Z'), 'no such month');

		pg_assert_same(array('slots' => array(array('staff_id' => 4, 'staff_name' => 'Lucas', 'start' => '2027-03-02 10:00'))),
			ws_booking_move_times_told(array('slots' => array(array('staff_id' => 4, 'staff_name' => 'Lucas', 'start_at' => '2027-03-02T09:00:00Z', 'end_at' => '2027-03-02T10:00:00Z')))), 'the assistant reads them as it names them');
	} finally {
		date_default_timezone_set($zone);
	}
}

// Pinegrap AI names one field a call: a hand-over at a time that is not free
// waits for its start, a tick waits for the move.
function test_ws_booking_move_one_field_a_call()
{
	$taken = 'changes[0]: ' . lang('This time has just been taken. Choose another one.');

	pg_assert_contains('start_at', ws_booking_move_half('booking', 'update', array('staff_id' => 4), $taken));
	pg_assert_same('', ws_booking_move_half('booking', 'update', array('staff_id' => 4, 'start_at' => 'x'), $taken), 'both are named');
	pg_assert_same('', ws_booking_move_half('booking', 'update', array('staff_id' => 4), 'changes[0]: another reason'), 'no start mends that');
	pg_assert_same('', ws_booking_move_half('booking', 'create', array('staff_id' => 4), $taken));
	pg_assert_same(array('staff_id or start_at'), ws_change_waits_for('booking', array('notify')));
	pg_assert_same(array(), ws_change_waits_for('booking', array('notify', 'staff_id')));

	$kind = ws_ai_module_reads_catalogue()['booking_times'];
	pg_assert_same(array('booking' => '12', 'day' => '2027-03-02'), ws_ai_module_reads_query($kind, array('of_id' => 12, 'from' => '2027-03-02'), array()), 'the free times of a booking');
}

// Applied by the screen's own function, checked before by its own rules, with
// the rights of the person who applies it.
function test_ws_booking_move_is_the_screens_own()
{
	$write = pg_test_function_source('ws_booking_move_write');
	$check = pg_test_function_source('ws_booking_move_check');

	pg_assert_contains('pg_booking_move(', $write);
	pg_assert_contains('ws_ai_agenda_booking_scope($viewer)', pg_test_function_source('ws_booking_move_laid'), 'the viewer\'s scope');
	pg_assert_contains('ws_booking_move_laid($viewer', $write);
	pg_assert_contains('ws_booking_move_laid($viewer', $check);
	pg_assert_contains('ws_booking_move_write(', pg_test_function_source('ws_change_write_booking'));
	pg_assert_contains('ws_booking_move_check(', pg_test_function_source('ws_ai_agenda_check'));
}

// The decision says who and when, never the customer.
function test_ws_booking_move_decision()
{
	pg_assert_same(array('status', 'staff_id', 'start_at', 'notify'), ws_change_decision_open('booking'));
}
