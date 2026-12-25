<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what an escape room's autumn brought up: the booking cancelled
 * with its deposit's order while no message about it goes to the customer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_back.php');

function _escape_room_facts($id = 3)
{
	return array(
		'id' => $id, 'staff_id' => 2, 'service' => 'The Vault', 'when' => '26/12/2026 2:30 PM', 'state' => 'cancelled',
	);
}

// The cancel window says that the customer is told; without a profile or a
// text for it nothing goes out, and the team has to read that.
function test_escape_room_team_hears_that_no_message_went()
{
	$told = pg_booking_deposit_cancel_notices(array('outcome' => 'cancelled', 'facts' => _escape_room_facts(), 'untold' => false), true);
	pg_assert_same(1, count($told), 'a message was made: nothing more to say');

	$untold = pg_booking_deposit_cancel_notices(array('outcome' => 'cancelled', 'facts' => _escape_room_facts(), 'untold' => true), true);
	pg_assert_same(2, count($untold));
	pg_assert_same(true, $untold[1]['warning'] ?? null, 'a warning, as Edit Booking gives');
	pg_assert_contains('The Vault', $untold[1]['text'] ?? '', 'the booking by name');

	$kept = pg_booking_deposit_cancel_notices(array('outcome' => 'kept', 'facts' => _escape_room_facts()), true);
	pg_assert_same(1, count($kept), 'a booking that stays has nothing to tell');
}

function test_escape_room_bulk_cancel_names_each_untold_booking()
{
	$notices = pg_booking_deposit_bulk_notices(array(
		array('outcome' => 'cancelled', 'facts' => _escape_room_facts(3), 'untold' => true),
		array('outcome' => 'cancelled', 'facts' => _escape_room_facts(4), 'untold' => false),
		array('outcome' => 'kept', 'facts' => _escape_room_facts(5)),
	), array('id' => 1, 'role' => 0));

	$warnings = array_values(array_filter($notices, function ($notice) {
		return $notice['warning'];
	}));

	pg_assert_same(1, count($warnings), 'the one nobody was told of');
	pg_assert_contains('id=3"', $warnings[0]['html'] ?? '');
}

function test_escape_room_cancel_asks_whether_a_message_was_made()
{
	$step = pg_test_function_source('pg_booking_deposit_order_cancelled');
	pg_assert_contains("!pg_booking_message_ways_made(\$booking, 'cancelled', \$now)", $step);
	pg_assert_true(function_exists('pg_booking_message_ways_made'));

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
	pg_assert_contains("implode(' ', array_column(\$notices, 'text'))", $api, 'an application reads it too');
}
