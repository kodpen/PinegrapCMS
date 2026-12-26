<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the walk through a driving school: the times staff may choose
 * are at least those a customer is offered, a lesson is handed over at its
 * own time, and nobody is told of a message that was not made.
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

function driving_school_test_clock($starts, $zone)
{
	$out = array();

	foreach ($starts as $start) {
		$out[] = (new DateTime('@' . $start))->setTimezone(new DateTimeZone($zone))->format('H:i');
	}

	return $out;
}

function driving_school_test_at($wall, $zone)
{
	return (new DateTime($wall, new DateTimeZone($zone)))->getTimestamp();
}

// A lesson of 50 minutes offered every hour on the site: the office may
// choose those hours too, beside the times one lesson after the other.
function test_driving_school_office_gets_the_times_of_the_site()
{
	foreach (array('Europe/Berlin', 'Europe/Istanbul', 'Australia/Sydney') as $zone) {
		$now = driving_school_test_at('2027-01-10 12:00', $zone);
		$staff = array('hours' => array('1' => array(array('07:00', '12:00'))));
		$lesson = array('length_minutes' => 50, 'buffer_before' => 0, 'buffer_after' => 10);
		$site = pg_booking_slots($lesson, $staff, '2027-01-11', array(), $now, array('zone' => $zone, 'step_minutes' => 60));
		$office = pg_booking_agenda_free_from_rows($lesson, $staff, '2027-01-11', array(), array(), $now, $zone, 60);

		pg_assert_same(array('07:00', '08:00', '09:00', '10:00', '11:00'), driving_school_test_clock($site, $zone), $zone);
		pg_assert_same(array(), array_values(array_diff($site, $office)), 'every time of the site: ' . $zone);
		pg_assert_true(in_array('08:40', driving_school_test_clock($office, $zone), true), 'the times staff had stay');
		pg_assert_same(array_values(array_unique($office)), $office, 'each time once');

		$sorted = $office;
		sort($sorted);
		pg_assert_same($sorted, $office, 'in order');
	}
}

function test_driving_school_office_keeps_its_times_without_a_step()
{
	$zone = 'Europe/Berlin';
	$staff = array('hours' => array('1' => array(array('07:00', '10:00'))));
	$lesson = array('length_minutes' => 50, 'buffer_before' => 0, 'buffer_after' => 0);

	pg_assert_same(array('07:00', '07:50', '08:40'), driving_school_test_clock(
		pg_booking_agenda_free_from_rows($lesson, $staff, '2027-01-11', array(), array(), driving_school_test_at('2027-01-10 12:00', $zone), $zone), $zone));
}

// The colleague's hours start at another minute, so no walk from them meets
// the lesson's own start: it is offered all the same while it is free.
function test_driving_school_lesson_is_handed_over_at_its_own_time()
{
	$zone = 'Europe/Berlin';
	$now = driving_school_test_at('2027-01-10 12:00', $zone);
	$at = driving_school_test_at('2027-01-11 08:00', $zone);
	$colleague = array('hours' => array('1' => array(array('07:30', '12:00'))));
	$lesson = array('length_minutes' => 50, 'buffer_before' => 0, 'buffer_after' => 10);
	$free = function ($staff, $rows, $start) use ($lesson, $now, $zone) {
		return pg_booking_agenda_free_from_rows($lesson, $staff, '2027-01-11', $rows, array(), $now, $zone, 60, array($start));
	};

	pg_assert_true(in_array($at, $free($colleague, array(), $at), true), 'free at the lesson\'s time');

	$taken = array(array('start_at' => $at + 1800, 'end_at' => $at + 4800, 'status' => 'confirmed', 'hold_until' => 0, 'buffer_before' => 0, 'buffer_after' => 10));
	pg_assert_false(in_array($at, $free($colleague, $taken, $at), true), 'the colleague has a lesson then');
	pg_assert_false(in_array($at, $free(array('hours' => array('1' => array(array('08:30', '12:00')))), array(), $at), true), 'before the colleague\'s hours');

	$late = driving_school_test_at('2027-01-11 11:30', $zone);
	pg_assert_false(in_array($late, $free($colleague, array(), $late), true), 'it would end after the hours');

	$other_day = driving_school_test_at('2027-01-12 08:00', $zone);
	pg_assert_false(in_array($other_day, $free($colleague, array(), $other_day), true), 'a start of another day');
}

function test_driving_school_screens_ask_for_the_steps_and_the_own_time()
{
	$agenda = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
	pg_assert_contains("(int) pg_booking_policy()['step_minutes'], \$also", $agenda, 'the site\'s "Times offered"');

	$move = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
	pg_assert_contains("(int) \$booking['id'], array((int) \$booking['start_at'])", $move, 'the booking\'s own time');
}

// "An e-mail with the new time is on its way" only when one was made.
function test_driving_school_moved_words_follow_the_message()
{
	$mailed = 'Your booking has been moved. An e-mail with the new time is on its way.';

	pg_assert_same(lang($mailed), pg_booking_manage_moved_text(true));
	pg_assert_same(lang('Your booking has been moved. The link you have opens it as before.'), pg_booking_manage_moved_text(false));

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_manage.php');
	pg_assert_contains("pg_booking_manage_moved_text(pg_booking_message_mailed(\$bm_id, 'rescheduled', (int) \$bm_row['updated_at']))", $page);
	pg_assert_same(false, strpos($page, $mailed), 'the page asks before it says so');
}

function test_driving_school_office_hears_that_nothing_was_sent()
{
	pg_assert_same(lang('No e-mail or text message was sent to the customer. Please tell them yourself.'), pg_booking_message_told_text(array()));

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_contains("pg_booking_message_told_notice(\$notice, \$booking, 'rescheduled', \$booking_now, \$user)", $page, 'a move the customer is told of');
	pg_assert_contains('pg_booking_message_told_notice($notice, $after, $booking_event, $booking_now, $user)', $page, 'a cancel and a request confirmed');
	pg_assert_contains("pg_booking_message_told_notice(\$notice, \$after, 'confirmed', \$booking_now, \$user)", $page, 'a visitor\'s hold confirmed');
}
