<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shop's move of one booking (includes/fn/booking_move.php):
 * which bookings may move, whom they may go to, which times are offered,
 * the refusals, the order of the locks, and the step's markup.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');

function booking_move_test_member($id, $services, $enabled = true, $account_enabled = true)
{
	return array(
		'id'              => $id,
		'user_id'         => $id + 100,
		'name'            => 'Member ' . $id,
		'service_ids'     => $services,
		'hours'           => '',
		'exceptions'      => '',
		'enabled'         => $enabled,
		'account_enabled' => $account_enabled,
	);
}

function booking_move_test_booking($changes = array())
{
	return $changes + array('id' => 7, 'service_id' => 1, 'staff_id' => 3, 'status' => 'confirmed', 'start_at' => 1800003600, 'end_at' => 1800007200, 'updated_at' => 1799990000);
}

function booking_move_test_view($changes = array())
{
	$targets = array(3 => booking_move_test_member(3, array(1)), 4 => booking_move_test_member(4, array(1)));

	return $changes + array(
		'id' => 7, 'updated_at' => 1799990000, 'service' => 'Cut', 'customer' => 'A<b', 'time' => '10:00 – 11:00', 'staff' => 'Member 3',
		'present' => 3, 'scoped' => false, 'targets' => $targets, 'target' => 3, 'day' => '2027-01-15',
		'starts' => array(1800010800, 1800014400), 'minutes' => 60, 'start' => 0, 'tell' => true, 'told' => 'By e-mail & text.', 'messages' => ' <a href="x">Messages</a>', 'token' => '<i>token</i>',
	);
}

function test_booking_move_open_only_before_the_start()
{
	$service = array('length_minutes' => 60);
	$now = 1800000000;

	pg_assert_same(true, pg_booking_move_open(booking_move_test_booking(), $service, $now));
	pg_assert_same(true, pg_booking_move_open(booking_move_test_booking(array('status' => 'requested')), $service, $now));
	pg_assert_same(false, pg_booking_move_open(booking_move_test_booking(), $service, 1800003600), 'a started booking');
	pg_assert_same(false, pg_booking_move_open(booking_move_test_booking(), null, $now), 'a service that is gone');

	foreach (array('held', 'cancelled', 'no_show', 'done') as $status) {
		pg_assert_same(false, pg_booking_move_open(booking_move_test_booking(array('status' => $status)), $service, $now), $status);
	}
}

function test_booking_move_targets_give_the_service_and_take_bookings()
{
	$staff = array(
		1 => booking_move_test_member(1, array(1, 2)),
		2 => booking_move_test_member(2, array(2)),
		3 => booking_move_test_member(3, array(1)),
		4 => booking_move_test_member(4, array(1), false),
		5 => booking_move_test_member(5, array(1), true, false),
	);

	pg_assert_same(array(3, 1), array_keys(pg_booking_move_targets($staff, booking_move_test_booking(), null, array('id' => 1))), 'the present member first; off and other services left out');
	pg_assert_same(array(3), array_keys(pg_booking_move_targets($staff, booking_move_test_booking(), 3, array('id' => 1))), 'an own-bookings viewer hands none over');
	pg_assert_same(array(1, 3), array_keys(pg_booking_move_targets($staff, booking_move_test_booking(array('staff_id' => 5)), null, array('id' => 1))), 'a member whose account is off is no target for their own booking');
	pg_assert_same(true, pg_booking_move_member_gone($staff, 4));
	pg_assert_same(true, pg_booking_move_member_gone($staff, 5));
	pg_assert_same(true, pg_booking_move_member_gone($staff, 9), 'taken off the list');
	pg_assert_same(false, pg_booking_move_member_gone($staff, 3));
}

function test_booking_move_target_shown()
{
	$targets = array(3 => array(), 1 => array());

	pg_assert_same(1, pg_booking_move_target(1, $targets, 3));
	pg_assert_same(3, pg_booking_move_target(0, $targets, 3));
	pg_assert_same(3, pg_booking_move_target(8, $targets, 3), 'an unknown id falls back to the present member');
	pg_assert_same(null, pg_booking_move_target(0, $targets, 5), 'a present member who is no target: one must be chosen');
	pg_assert_same(1, pg_booking_move_target(0, array(1 => array()), 5), 'the only one there is');
	pg_assert_same(null, pg_booking_move_target(0, array(), 5));
}

function test_booking_move_own_start_is_no_move()
{
	$booking = booking_move_test_booking();
	$starts = array(1800000000, 1800003600, 1800007200);

	pg_assert_same(array(1800000000, 1800007200), pg_booking_move_other_starts($starts, $booking, 3));
	pg_assert_same($starts, pg_booking_move_other_starts($starts, $booking, 4), 'the same time with another member is a hand-over');
}

function test_booking_move_refusals()
{
	$now = 1800000000;
	$service = array('length_minutes' => 60);
	$targets = array(3 => array(), 4 => array());
	$starts = array(1800010800);
	$refusal = function ($choice, $booking = array(), $at = null) use ($service, $targets, $starts, $now) {
		return pg_booking_move_refusal(booking_move_test_booking($booking), $service, $targets, $choice, $starts, $at ?? $now);
	};

	pg_assert_same('', $refusal(array('staff_id' => 4, 'start_at' => 1800010800)));
	pg_assert_same('staff', $refusal(array('staff_id' => 9, 'start_at' => 1800010800)), 'a member who is no target');
	pg_assert_same('time', $refusal(array('staff_id' => 4)));
	pg_assert_same('taken', $refusal(array('staff_id' => 4, 'start_at' => 1800014400)), 'a time no longer offered');
	pg_assert_same('closed', $refusal(array('staff_id' => 4, 'start_at' => 1800010800), array('status' => 'cancelled')));
	pg_assert_same('closed', $refusal(array('staff_id' => 4, 'start_at' => 1800010800), array(), 1800003600));
	pg_assert_same('The booking could not be saved.', pg_booking_move_answer_text('error'));
}

// Two moves between the same two members in opposite directions take their
// locks in one order, so neither waits for the other.
function test_booking_move_lock_order()
{
	pg_assert_same(array(3, 9), pg_booking_move_lock_order(9, 3));
	pg_assert_same(array(3, 9), pg_booking_move_lock_order(3, 9));
	pg_assert_same(array(3), pg_booking_move_lock_order(3, 3));
}

function test_booking_move_url_keeps_the_choices()
{
	pg_assert_same('edit_booking.php?id=7&move=1', pg_booking_move_url(7));
	pg_assert_same('edit_booking.php?id=7&move=1&staff_id=4&date=2027-01-15&quiet=1', pg_booking_move_url(7, array('staff_id' => 4, 'date' => '2027-01-15', 'start_at' => 0, 'quiet' => 1)));
}

function test_booking_move_step_markup()
{
	$html = pg_booking_move_step_html(booking_move_test_view());

	pg_assert_contains('<option value="3" selected>Member 3 (now)</option>', $html);
	pg_assert_contains('<option value="4">Member 4</option>', $html);
	pg_assert_contains('Cut · A&lt;b', $html, 'the customer is escaped');
	pg_assert_same(2, substr_count($html, 'name="start_at"'));
	pg_assert_contains('name="updated_at" value="1799990000"', $html);
	pg_assert_contains('<i>token</i>', $html);
	pg_assert_contains('name="tell" value="1" checked', $html, 'the customer is told by default');

	$quiet = pg_booking_move_step_html(booking_move_test_view(array('tell' => false, 'start' => 1800014400)));
	pg_assert_contains('name="tell" value="1" aria', $quiet, 'an unticked box stays unticked');
	pg_assert_contains('value="1800014400" required checked', $quiet, 'the time picked before stays picked');
}

// A booking made through a meeting link shows its member's meeting address;
// handed to a colleague without one, the customer lost it and nobody was told.
function test_booking_move_says_a_lost_meeting_address()
{
	$text = pg_booking_move_meeting_text('https://meet.example.com/ada', '', 'Ece <b>');

	pg_assert_contains('Ece <b> has no meeting address', $text);
	pg_assert_same('', pg_booking_move_meeting_text('https://meet.example.com/ada', 'https://meet.example.com/ece', 'Ece'));
	pg_assert_same('', pg_booking_move_meeting_text('', '', 'Ece'), 'none before, none lost');

	pg_assert_contains(h($text) . '</p>', pg_booking_move_step_html(booking_move_test_view(array('warning' => $text))));
	pg_assert_same(false, strpos(pg_booking_move_step_html(booking_move_test_view()), 'bi-exclamation-triangle'));
	pg_assert_contains('pg_booking_move_meeting_warning(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_booking.php'));
	pg_assert_contains('pg_booking_move_meeting_warning(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_move.php'), 'the card says it too');
}

function test_booking_move_step_states()
{
	$own = pg_booking_move_step_html(booking_move_test_view(array('scoped' => true)));
	pg_assert_same(false, strpos($own, '<select'), 'an own-bookings viewer reads the member as text');

	$unchosen = pg_booking_move_step_html(booking_move_test_view(array('target' => 0, 'present' => 5, 'starts' => null)));
	pg_assert_contains('Choose a staff member to see the free times.', $unchosen);
	pg_assert_same(false, strpos($unchosen, 'submit_move'));

	pg_assert_contains('No free time on this day. Choose another day.', pg_booking_move_step_html(booking_move_test_view(array('starts' => array()))));
	pg_assert_contains('No staff member who takes bookings gives this service.', pg_booking_move_step_html(booking_move_test_view(array('targets' => array(), 'target' => 0, 'starts' => null))));
}

// The write names what it was read with, and the free times leave the moved
// booking's own row out.
function test_booking_move_write_guards()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');

	pg_assert_contains('WHERE id = ? AND status = ? AND start_at = ? AND staff_id = ?', $source);
	pg_assert_contains("pg_booking_changed(\$id, 'rescheduled', (bool) \$tell, \$booking);", $source);
	pg_assert_contains("'booking #{var:1} was moved', 'vars' => array(\$id))), (string) \$by);", $source, 'the Site Log names who moved it');
	pg_assert_contains("AND bookings.id <> '\" . (int) \$except . \"'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php'));

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_contains('pg_booking_move_targets($booking_staff, $booking, $booking_scope, ', $page, 'the viewer\'s scope bounds the hand-over');
}

// A service of 24 hours is a whole day: on the day the clocks go back it is
// 25 hours long, in the time shown and in the end written.
function test_booking_move_whole_day_over_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	try {
		$start = (new DateTime('2027-10-31 00:00:00'))->getTimestamp();
		$html = pg_booking_move_step_html(booking_move_test_view(array('starts' => array($start), 'minutes' => 1440)));
		$whole_day = pg_booking_agenda_time($start) . ' – ' . pg_booking_agenda_time((new DateTime('2027-11-01 00:00:00'))->getTimestamp(), true);
	} finally {
		date_default_timezone_set($zone);
	}

	pg_assert_contains('>' . $whole_day . '</label>', $html, 'from midnight to the next day\'s');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
	pg_assert_contains("\$end = pg_booking_end_at(\$start, \$service['length_minutes']);", $source, 'the end written');
}
