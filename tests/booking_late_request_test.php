<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a booking whose deposit was paid after its hold ran out: it is
 * booked again, or confirmed by staff, only where nobody else has the time it
 * was made for, whatever start the other booking has and whatever length the
 * service has by then.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

/**
 * Confirms a request from 10:00 to 11:00 beside the bookings in $rows, each
 * (start, end, status, has a slot) in minutes from ten o'clock, and answers
 * whether it was written, the error number and the statements sent.
 */
function booking_late_request_test_confirm(array $rows, array $booking = array(), $lock = 1)
{
	$source = '';

	foreach (array('pg_booking_agenda_time_clear', 'pg_booking_agenda_status_write', 'pg_booking_agenda_status_sets', 'pg_booking_agenda_write_errno', 'pg_booking_rest_can_be_freed',
		'pg_booking_overlaps', 'pg_booking_busy_from_rows', 'pg_booking_slot_holder', 'pg_booking_time_freed', 'pg_booking_insert_answer', 'pg_booking_end_at') as $name) {
		$source .= str_replace(array('mysqli_errno(db::$con)', 'mysqli_affected_rows(db::$con)'), array('0', '1'), pg_test_function_source($name)) . "\n";
	}

	return pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		date_default_timezone_set("UTC");
		class db { public static $con; }
		$GLOBALS["sent"] = array();
		function pg_booking_customer_replaced() { return false; }
		function pg_booking_staff_lock($id) { $GLOBALS["sent"][] = "lock " . $id; return ' . (int) $lock . ' === 1; }
		function pg_booking_staff_unlock($id) { $GLOBALS["sent"][] = "unlock " . $id; }
		function pg_booking_ready() { return true; }
		function pg_schema_has() { return false; }
		function db_item($sql) { return array("length_minutes" => 30, "buffer_before" => 0, "buffer_after" => 10); }
		function db_q($sql, $values) { $GLOBALS["sent"][] = "update"; return true; }
		function pg_booking_rows_near() {
			return array_map(function ($row) {
				return array("start_at" => 1800000000 + 60 * $row[0], "end_at" => 1800000000 + 60 * $row[1], "status" => $row[2], "hold_until" => 0,
					"slot_at" => $row[3] ? 1800000000 + 60 * $row[0] : null, "buffer_before" => 0, "buffer_after" => 0);
			}, ' . var_export($rows, true) . ');
		}
		' . $source . '
		$booking = ' . var_export($booking, true) . ' + array("id" => 5, "service_id" => 1, "staff_id" => 3, "status" => "requested", "slot_at" => null, "start_at" => 1800000000, "end_at" => 1800003600, "manage_token" => "");
		$written = pg_booking_agenda_status_write($booking, "confirmed", array("name" => "", "email" => "", "phone" => "", "notes" => ""), 1799990000);
		echo json_encode(array($written, pg_booking_agenda_write_errno(), $GLOBALS["sent"]));');
}

function test_booking_late_request_confirmed_only_where_nobody_is()
{
	$free = array(true, 0, array('lock 3', 'update', 'unlock 3'));
	$taken = array(false, 1062, array('lock 3', 'unlock 3'));
	$cases = array(
		array(array(), $free, 'nobody near'),
		array(array(array(30, 90, 'confirmed', true)), $taken, 'a booking that begins within it'),
		array(array(array(-30, 15, 'confirmed', true)), $taken, 'one that began before it'),
		array(array(array(45, 75, 'confirmed', true)), $taken, 'within the hour it was booked for, past the service\'s length now'),
		array(array(array(65, 90, 'confirmed', true)), $taken, 'inside its buffer'),
		array(array(array(70, 90, 'confirmed', true)), $free, 'after its buffer'),
		array(array(array(30, 90, 'no_show', true), array(0, 60, 'requested', false)), $free, 'a no-show and another request without a slot hold nothing'),
	);

	foreach ($cases as $case) {
		$answer = booking_late_request_test_confirm($case[0]);

		if ($answer === null) {
			return;
		}

		pg_assert_same($case[1], $answer, $case[2]);
	}

	pg_assert_same(array(false, 1, array('lock 3')), booking_late_request_test_confirm(array(), array(), 0), 'no lock, no booking');
	pg_assert_same(array(true, 0, array('update')), booking_late_request_test_confirm(array(array(30, 90, 'confirmed', true)), array('slot_at' => 1800000000)), 'a request with its slot is confirmed as before');
}

// The deposit's payment and a hold kept again ask with the length the booking
// was made for: a service made shorter meanwhile left its end over the next one.
function test_booking_late_request_keeps_the_length_it_was_made_for()
{
	$offered = pg_test_function_source('pg_booking_widget_still_offered', 'includes/fn/widgets_booking.php');

	pg_assert_contains('pg_booking_service_as_booked($service, $booking)', $offered);
	pg_assert_true(strpos($offered, 'pg_booking_service_as_booked(') < strpos($offered, 'pg_booking_widget_offered('), 'before the day is asked');
	pg_assert_contains('$policy, $row)', pg_test_function_source('pg_booking_deposit_time_free', 'includes/fn/booking_deposits.php'), 'a payment after the hold');
	pg_assert_contains('start_at, end_at,', pg_test_function_source('pg_booking_deposit_mark_paid', 'includes/fn/booking_deposits.php'));

	$keep = pg_test_function_source('pg_booking_pay_keep_hold', 'includes/fn/booking_deposit_pay.php');

	pg_assert_contains('$policy, $row)', $keep, 'a hold kept for its payment');
	pg_assert_contains('start_at, end_at,', $keep);
}
