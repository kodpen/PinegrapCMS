<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Bookings" card of Edit Contact
 * (includes/fn/contact_bookings.php): whose bookings it lists, their order,
 * the short list with the rest folded, nothing booked, and who sees it.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/contact_bookings.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_bookings.php');
}

function _contact_bookings_row($id, $start, $status = 'confirmed', array $more = array())
{
	return $more + array('id' => $id, 'service_id' => 3, 'staff_id' => 1, 'user_id' => 0, 'name' => 'Ayşe Yılmaz', 'email' => 'home@example.test', 'phone' => '',
		'start_at' => $start, 'end_at' => $start + 1800, 'status' => $status, 'service_name' => 'Check-up');
}

function _contact_bookings_ids(array $rows)
{
	return array_map(function ($row) { return $row['id']; }, $rows);
}

function test_contact_bookings_are_the_persons_own()
{
	$rows = array(_contact_bookings_row(1, 100), _contact_bookings_row(2, 200, 'done', array('name' => 'Can Yılmaz')), _contact_bookings_row(3, 300), _contact_bookings_row(4, 400));
	$people = array(1 => 7, 2 => 8, 3 => 7, 4 => 0);

	pg_assert_same(array(1, 3), _contact_bookings_ids(pg_contact_bookings_own($rows, 7, $people)), 'not those of a relative with the same address');
	pg_assert_same(array(2), _contact_bookings_ids(pg_contact_bookings_own($rows, 8, $people)), 'which stand on the relative\'s card');
}

function test_contact_bookings_ahead_first()
{
	$now = 1800000000;
	$split = pg_contact_bookings_split(array(
		_contact_bookings_row(1, $now - 90000, 'done'),
		_contact_bookings_row(2, $now + 90000),
		_contact_bookings_row(3, $now + 5000, 'requested'),
		_contact_bookings_row(4, $now - 600),
		_contact_bookings_row(5, $now + 7000, 'cancelled'),
		_contact_bookings_row(6, $now - 5000, 'no_show'),
		_contact_bookings_row(7, $now - 1800),
	), $now);

	pg_assert_same(array(4, 3, 2), _contact_bookings_ids($split['ahead']), 'the one under way, then the next ones');
	pg_assert_same(array(5, 7, 6, 1), _contact_bookings_ids($split['rest']), 'the newest first; one that ends now is over');
}

function test_contact_bookings_card()
{
	$now = 1800000000;
	$staff = array(1 => array('id' => 1, 'user_id' => 9, 'name' => 'Dr <b>Kaya</b>'));
	$rows = array();

	foreach (range(1, 8) as $id) {
		$rows[] = _contact_bookings_row($id, $now + (($id < 3) ? $id : -$id) * 86400, ($id < 3) ? 'confirmed' : 'done');
	}

	$card = pg_contact_bookings_card_html($rows, $staff, $now);
	$short = substr($card, 0, strpos($card, '<details'));

	pg_assert_same(5, substr_count($short, 'edit_booking.php?id='), 'a short list');
	pg_assert_same(8, substr_count($card, 'edit_booking.php?id='), 'with the rest folded');
	pg_assert_true(strpos($card, 'Show 3 more') !== false, 'which says how many');
	pg_assert_true(strpos($card, 'Dr &lt;b&gt;Kaya&lt;/b&gt;') !== false, 'names are escaped');
	pg_assert_true(strpos($card, 'Ahead') < strpos($card, 'Past or cancelled'), 'the ones ahead on top');
	pg_assert_same(1, substr_count($card, '<h3 class="pg-title-status mt-3 mb-1">Past or cancelled'), 'one heading a part');

	$few = pg_contact_bookings_card_html(array_slice($rows, 2, 2), $staff, $now);
	pg_assert_true(strpos($few, '<h3') === false, 'none ahead: no heading');
	pg_assert_true(strpos($few, '<details') === false, 'nothing to fold');

	pg_assert_true(strpos(pg_contact_bookings_card_html(array(), $staff, $now), 'No booking yet.') !== false, 'nothing booked');
	pg_assert_true(strpos(pg_contact_bookings_card_html(array(), $staff, $now, true), 'No booking yet.') === false, 'a staff member who sees their own alone is not told the contact has none');
	pg_assert_true(strpos(pg_contact_bookings_card_html($rows, $staff, $now, false, true), 'Only the newest 200') !== false, 'more than are read');
	pg_assert_true(strpos(pg_contact_bookings_card_html(array(_contact_bookings_row(9, $now, 'done', array('service_name' => null))), $staff, $now), '>#3</a>') !== false, 'a service that is gone');
}

// Two bicycles for the same hours differ in nothing else.
function test_contact_bookings_name_what_they_took()
{
	$row = _contact_bookings_row(1, 1800000000);

	pg_assert_contains(' · City bike &lt;B&gt;</div>', pg_contact_bookings_row_html(array('resources' => 'City bike <B>') + $row, array()));
	pg_assert_same(false, strpos(pg_contact_bookings_row_html($row, array()), ' · </div>'), 'one that took nothing');

	pg_assert_contains('pg_booking_row_took_sql()', pg_test_function_source('pg_contact_bookings_read'));
	pg_assert_contains('pg_booking_rows_took(', pg_test_function_source('pg_contact_bookings_card'));
}

function test_contact_bookings_card_asks_the_bookings_screens_rule()
{
	$card = pg_test_function_source('pg_contact_bookings_card');
	$read = pg_test_function_source('pg_contact_bookings_read');

	pg_assert_true(strpos($card, 'pg_menu_bookings_open($user)') < strpos($card, 'pg_contact_bookings_read('), 'no card where the menu has no Bookings');
	pg_assert_true(strpos($card, 'pg_booking_agenda_user_scope($user)') !== false, 'the scope of the bookings screen');
	pg_assert_true(strpos($read, 'pg_booking_agenda_scope_sql($scope)') !== false, 'row by row');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact.php');
	pg_assert_true(strpos($screen, 'pg_contact_bookings_card($id, ') !== false, 'drawn on Edit Contact');
}
