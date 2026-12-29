<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a booking marked done before its end: its room, device and staff
 * member are free for its remaining time only when that was asked for, and
 * its booked times stay as they were.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

function booking_done_frees_time_test_row($changes = array())
{
	return $changes + array('start_at' => '1000', 'end_at' => '9000', 'status' => 'done', 'hold_until' => '0', 'slot_at' => '1000', 'buffer_before' => '0', 'buffer_after' => '15');
}

function test_booking_done_keeps_its_time_unless_freed()
{
	$kept = booking_done_frees_time_test_row();
	$freed = booking_done_frees_time_test_row(array('slot_at' => null));
	$unread = $freed;
	unset($unread['slot_at']);

	pg_assert_same('taken', pg_booking_slot_holder($kept, 5000));
	pg_assert_same('freed', pg_booking_slot_holder($freed, 5000));
	pg_assert_same('taken', pg_booking_slot_holder($unread, 5000), 'a row read without its slot gave nothing back');
	pg_assert_same(array(array(1000, 9000, 0, 900)), pg_booking_busy_from_rows(array($kept, $freed), 5000), 'the freed one leaves no buffer either');

	// A request without a slot (a deposit paid late) is no freed booking.
	pg_assert_same('taken', pg_booking_slot_holder(array('status' => 'requested') + $freed, 5000));
	pg_assert_false(pg_booking_time_freed(array('status' => 'cancelled') + $freed));
}

function test_booking_done_frees_only_time_that_is_left()
{
	$booking = booking_done_frees_time_test_row(array('status' => 'confirmed'));

	pg_assert_true(pg_booking_rest_can_be_freed($booking, 'done', 8999));
	pg_assert_false(pg_booking_rest_can_be_freed($booking, 'done', 9000), 'its end is here');
	pg_assert_false(pg_booking_rest_can_be_freed($booking, 'no_show', 5000));
	pg_assert_false(pg_booking_rest_can_be_freed(booking_done_frees_time_test_row(), 'done', 5000), 'done already');

	pg_assert_same(', slot_at = NULL', pg_booking_agenda_status_sets('confirmed', 'done', true));
	pg_assert_same('', pg_booking_agenda_status_sets('confirmed', 'done'));
	pg_assert_same('', pg_booking_agenda_status_sets('confirmed', 'no_show', true));
	pg_assert_same('', pg_booking_agenda_status_sets('done', 'done', true), 'a later save of its notes');
}

// Each query whose rows say what is taken reads the slot with them: a row
// without it counts as taken.
function test_booking_done_freed_is_read_by_every_busy_query()
{
	foreach (array('pg_booking_rows_near', 'pg_booking_agenda_free_slots', 'pg_booking_resource_rows', 'pg_booking_busy_between') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_contains('bookings.hold_until, bookings.slot_at', $source, $name);
	}
}

function test_booking_done_freed_in_the_audit_trail()
{
	$row = booking_done_frees_time_test_row(array('service_id' => 1, 'staff_id' => 2, 'source' => 'panel', 'notes' => ''));

	pg_assert_false(array_key_exists('time_freed', pg_booking_agenda_audit_fields($row)));
	pg_assert_same(1, pg_booking_agenda_audit_fields(array('slot_at' => null) + $row)['time_freed']);
}

function test_booking_done_switch_is_on_until_switched_off()
{
	$booking = booking_done_frees_time_test_row();
	$html = pg_booking_free_rest_html($booking, 5000, false);

	pg_assert_contains('name="free_rest"', $html);
	pg_assert_false(strpos($html, ' checked') !== false);
	pg_assert_contains(' checked', pg_booking_free_rest_html($booking, 5000, true));
	pg_assert_contains('name="free_rest_shown" value="1"', $html);
	pg_assert_contains("empty(\$liveform->get_field_value('free_rest_shown')) || !empty(\$liveform->get_field_value('free_rest'))",
		(string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php'), 'on at a first opening, as it was left after a refused save');
}
