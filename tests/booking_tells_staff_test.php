<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bell line of a booking its customer made, moved or
 * cancelled (includes/fn/booking_staff_bell.php): whom it is for, which
 * paths write it, what it says and who sees it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_staff_bell.php');

// The widget and the meeting link are the customer's; the panel, the API and
// an unknown source are not.
function test_booking_staff_bell_by_customer()
{
	pg_assert_true(pg_booking_staff_bell_by_customer('site'), 'the booking widget');
	pg_assert_true(pg_booking_staff_bell_by_customer(PG_BOOKING_LINK_SOURCE), 'a meeting link');

	foreach (array('panel', 'api', '') as $source) {
		pg_assert_false(pg_booking_staff_bell_by_customer($source), 'not the customer: ' . $source);
	}
}

function test_booking_staff_bell_target()
{
	$member = array('user_id' => '7', 'user_role' => '3', 'user_disabled_at' => '0');

	pg_assert_same(7, pg_booking_staff_bell_target($member, true, array()), 'the booking\'s own staff member');
	pg_assert_same(7, pg_booking_staff_bell_target($member, true, array(9)), 'a customer with an account did it');
	pg_assert_same(null, pg_booking_staff_bell_target($member, true, array(7)), 'nobody hears of what they did themselves');
	pg_assert_same(0, pg_booking_staff_bell_target(array('user_id' => null, 'user_role' => null, 'user_disabled_at' => null), true, array()), 'no account: whoever manages bookings');
	pg_assert_same(0, pg_booking_staff_bell_target(array('user_disabled_at' => '1700000000') + $member, true, array()), 'a disabled account: whoever manages bookings');
	pg_assert_same(0, pg_booking_staff_bell_target($member, false, array()), 'a member who may not open it: whoever manages bookings');
	pg_assert_same(7, pg_booking_staff_bell_target(array('user_role' => '2') + $member, false, array()), 'a manager opens every booking');
}

function test_booking_staff_bell_fact()
{
	pg_assert_same('rescheduled 1766700000', pg_booking_staff_bell_fact('rescheduled', '1766700000'), 'what happened and the start');

	foreach (array('completed', 'confirmed', 'reminder', '') as $event) {
		pg_assert_same('', pg_booking_staff_bell_fact($event, 1766700000), 'not told: ' . $event);
	}
}

function test_booking_staff_bell_words()
{
	$expected = array(
		'requested 1'   => 'A customer asked for a booking.',
		'created 1'     => 'A customer made a booking.',
		'rescheduled 1' => 'A customer moved a booking.',
		'cancelled 1'   => 'A customer cancelled a booking.',
	);
	$shorts = array();

	foreach ($expected as $fact => $title) {
		$words = pg_booking_staff_bell_words($fact, 'Haircut', 'Ada', '26/12/2025 10:00');
		pg_assert_same(lang($title), $words['title'], $fact);
		pg_assert_same('Haircut · Ada · 26/12/2025 10:00', $words['details'], 'the service, the customer and the time');
		$shorts[] = $words['short'];
	}

	pg_assert_same(4, count(array_unique($shorts)), 'each event has its own short title');
	pg_assert_same('Ada', pg_booking_staff_bell_words('created 1', '', 'Ada', '')['details'], 'an unknown part is left out');
}

// Only the customer's paths tell the staff: the event itself does not, as
// the agenda, the API and the flows announce the same one.
function test_booking_staff_bell_callers()
{
	pg_assert_contains("pg_booking_staff_bell((int) \$row['id'], 'cancelled');", pg_test_function_source('pg_booking_manage_cancel'), 'a cancel on the manage page');
	pg_assert_contains("pg_booking_staff_bell(\$id, 'rescheduled');", pg_test_function_source('pg_booking_manage_move'), 'a move on the manage page');
	pg_assert_contains('pg_booking_staff_bell_by_customer($source)', pg_test_function_source('pg_booking_created'), 'a new booking by its source');
	pg_assert_false(strpos(pg_test_function_source('pg_booking_changed'), 'pg_booking_staff_bell') !== false, 'the event tells no staff');
	pg_assert_false(strpos(pg_test_function_source('pg_booking_agenda_move_announce'), 'pg_booking_staff_bell') !== false, 'nor does the agenda');
}
