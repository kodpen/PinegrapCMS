<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a staff member whose panel account is disabled takes no new
 * bookings: the booking widget's staff query (pg_booking_widget_data(),
 * read by the widget, the meeting links and the manage page's move) and
 * the staff list Bookings › New booking and the external API book for
 * (pg_booking_offered_staff()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

function booking_disabled_staff_test_member($id, $enabled, $account_enabled)
{
	return array(
		'id'              => $id,
		'user_id'         => $id + 100,
		'name'            => 'Member ' . $id,
		'service_ids'     => array(1),
		'hours'           => '',
		'exceptions'      => '',
		'enabled'         => $enabled,
		'account_enabled' => $account_enabled,
	);
}

function test_booking_disabled_staff_left_out_of_offered()
{
	$staff = array(
		1 => booking_disabled_staff_test_member(1, true, true),
		2 => booking_disabled_staff_test_member(2, true, false),
		3 => booking_disabled_staff_test_member(3, false, true),
	);

	pg_assert_same(array(1), array_keys(pg_booking_offered_staff($staff, null)), 'only the enabled member with an enabled account is offered');
	pg_assert_same(array(1), array_keys(pg_booking_offered_staff($staff, 1)), 'the scoped member stays in');
	pg_assert_same(array(), array_keys(pg_booking_offered_staff($staff, 2)), 'a scoped disabled account is left out');
}

function test_booking_disabled_staff_row_reads_account_state()
{
	pg_assert_same(true, pg_booking_agenda_account_enabled(array('user_disabled_at' => '0')), 'an enabled account');
	pg_assert_same(false, pg_booking_agenda_account_enabled(array('user_disabled_at' => '1765500000')), 'a disabled account');
	pg_assert_same(true, pg_booking_agenda_account_enabled(array()), 'a schema before the column: enabled');
	pg_assert_same(false, pg_booking_agenda_account_enabled(array('user_id' => null)), 'a member whose user row is gone');
}

function test_booking_disabled_staff_widget_query_filters_accounts()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');
	$start = strpos($source, 'function pg_booking_widget_data()');
	$body = substr($source, (int) $start, 1200);

	pg_assert_contains("WHERE booking_staff.enabled = 1 AND user.user_id IS NOT NULL\" . pg_user_enabled_sql('user') . \"", $body, 'the widget offers no disabled account');
}

function test_booking_disabled_staff_readers_use_offered_list()
{
	pg_assert_contains('pg_booking_offered_staff($booking_staff, $booking_scope)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_booking.php'), 'New booking');
	pg_assert_contains('pg_booking_offered_staff(pg_booking_agenda_staff(), $scope)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/bookings.php'), 'the external API');
}
