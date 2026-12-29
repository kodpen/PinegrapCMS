<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rooms and devices of Settings - Bookings
 * (includes/fn/booking_resource_settings.php): what a posted room and a
 * posted need are refused for, what is left unwritten because nothing
 * changed, the order, the lines of state, a need nobody can meet, and the
 * wiring of the row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');

function booking_resource_settings_test_rows()
{
	return array(
		array('id' => '4', 'name' => 'Room 1', 'enabled' => '1', 'customer_sees' => '1', 'sort_order' => '0', 'exceptions' => '{}'),
		array('id' => '7', 'name' => 'Room 2', 'enabled' => '0', 'customer_sees' => '0', 'sort_order' => '1', 'exceptions' => '{"2026-01-02":[],"2026-12-30":[["10:00","12:00"]],"2026-12-31":[["10:00","12:00"]]}'),
		array('id' => '9', 'name' => 'Çelik', 'enabled' => '1', 'customer_sees' => '1', 'sort_order' => '2', 'exceptions' => null),
	);
}

function booking_resource_settings_test_check($posted, $adding = false)
{
	return pg_booking_resources_checked($posted, booking_resource_settings_test_rows(), '2026-12-26', $adding);
}

// The rows a drawer draws are posted again: nothing is written, though a past
// day drops off the list.
function test_booking_resource_settings_unchanged_writes_nothing()
{
	$rows = pg_booking_settings_exception_rows(booking_resource_settings_test_rows()[1]['exceptions'], '2026-12-26');

	pg_assert_same(1, count($rows), 'two days with the same hours are one row');

	$answer = booking_resource_settings_test_check(array(
		'4' => array('name' => 'Room 1', 'enabled' => '1', 'customer_sees' => '1', 'x_from' => array(''), 'x_to' => array(''), 'x_open' => array(''), 'x_close' => array('')),
		'7' => array('name' => 'Room 2', 'x_from' => array($rows[0]['from'], ''), 'x_to' => array($rows[0]['to'], ''), 'x_open' => array($rows[0]['open'], ''), 'x_close' => array($rows[0]['close'], '')),
	));

	pg_assert_same(array('rows' => array(), 'new' => null, 'errors' => array()), $answer);
	pg_assert_same(array('rows' => array(), 'new' => null, 'errors' => array()), booking_resource_settings_test_check('x'));
}

function test_booking_resource_settings_changed_rows()
{
	$answer = booking_resource_settings_test_check(array(
		'9'   => array('name' => ' Çelik ', 'x_from' => array('2026-12-28'), 'x_to' => array('2026-12-29'), 'x_open' => array(''), 'x_close' => array('')),
		'new' => array('name' => 'Laser', 'enabled' => '1'),
	));

	pg_assert_same(array(), $answer['errors']);
	pg_assert_same(array(9 => array('name' => 'Çelik', 'enabled' => 0, 'customer_sees' => 0, 'exceptions' => array('2026-12-28' => array(), '2026-12-29' => array()))), $answer['rows']);
	pg_assert_same(array('name' => 'Laser', 'enabled' => 1, 'customer_sees' => 0, 'exceptions' => array()), $answer['new']);
}

// An add form whose answer was lost is sent again with the place it was drawn
// with: the rooms that stand there already are not added a second time.
function test_booking_resource_settings_new_ones_sent_again()
{
	$stored = array_merge(booking_resource_settings_test_rows(), array(
		array('id' => '10', 'name' => 'Room 3', 'enabled' => '1', 'customer_sees' => '0', 'sort_order' => '3', 'exceptions' => '{}'),
		array('id' => '11', 'name' => 'Room 4', 'enabled' => '1', 'customer_sees' => '0', 'sort_order' => '4', 'exceptions' => '{}'),
	));
	$check = function ($new, $rows) {
		return pg_booking_resources_checked(array('new' => $new), $rows, '2026-12-26', true);
	};
	$two = array('name' => 'Room', 'count' => '2', 'enabled' => '1', 'order' => '3');
	$nothing = array('rows' => array(), 'new' => null, 'errors' => array());

	pg_assert_same(array('Room 3', 'Room 4'), $check($two, booking_resource_settings_test_rows())['new']['names'], 'sent the first time');
	pg_assert_same($nothing, $check($two, $stored), 'sent again');
	pg_assert_same($nothing, $check(array('name' => 'Room 4', 'enabled' => '1', 'order' => '4'), $stored), 'one alone sent again is no name in use');
	pg_assert_same(array('Room 5', 'Room 6'), $check(array('order' => '5') + $two, $stored)['new']['names'], 'a form drawn since adds two more');
	pg_assert_same(3, count($check(array('count' => '3') + $two, $stored)['new']['names']), 'another number is another form');
	pg_assert_same(2, count($check(array('customer_sees' => '1') + $two, $stored)['new']['names']), 'so is another switch');
	pg_assert_same(array(array('new', 'name', 'twice')), $check(array('name' => 'Room 4', 'enabled' => '1'), $stored)['errors'], 'without a place a name in use is refused');
	pg_assert_contains('[order]', pg_test_read_source('pinegrap/includes/settings/bookings_resources.php'), 'the add drawer posts its place');
}

function test_booking_resource_settings_refusals()
{
	$errors = function ($posted, $adding = false) {
		return booking_resource_settings_test_check($posted, $adding)['errors'];
	};

	pg_assert_same(array(array('4', 'name', 'name')), $errors(array('4' => array('name' => '  '))));
	pg_assert_same(array(array('77', 'name', 'unknown')), $errors(array('77' => array('name' => 'A'))));
	pg_assert_same(array(array('4', 'x_from', 'days')), $errors(array('4' => array('name' => 'Room 1', 'x_from' => array('2026-12-30'), 'x_to' => array('2026-12-28')))));
	pg_assert_same(array(array('4', 'x_from', 'long')), $errors(array('4' => array('name' => 'Room 1', 'x_from' => array('2026-12-30'), 'x_to' => array('2028-12-28')))));

	// A name twice: against a stored row, whatever the case, and within the post.
	pg_assert_same(array(array('new', 'name', 'twice')), $errors(array('new' => array('name' => 'çelik'))));
	pg_assert_same(array(array('7', 'name', 'twice')), $errors(array('4' => array('name' => 'A'), '7' => array('name' => 'a'))));
	// Two rooms change names with each other.
	pg_assert_same(array(), $errors(array('4' => array('name' => 'Room 2'), '7' => array('name' => 'Room 1'))));

	// The empty add drawer: passed over with the pane's Save, refused by its own.
	pg_assert_same(array(), $errors(array('new' => array('name' => '', 'enabled' => '1'))));
	pg_assert_same(array(array('new', 'name', 'name')), $errors(array('new' => array('name' => '')), true));
	pg_assert_same(array(array('new', 'name', 'name')), $errors(array('new' => array('name' => '', 'x_from' => array('2026-12-30')))));
}

// A name that stood twice before is no reason to refuse another box.
function test_booking_resource_settings_old_twin_names_refuse_nothing()
{
	$stored = booking_resource_settings_test_rows();
	$stored[1]['name'] = 'Room 1';

	$answer = pg_booking_resources_checked(array('4' => array('name' => 'Room 1')), $stored, '2026-12-26');

	pg_assert_same(array(), $answer['errors']);
	pg_assert_same(array(4), array_keys($answer['rows']));
}

function test_booking_resource_settings_names_count_on()
{
	$taken = array('desk 2' => true, 'desk' => true);

	pg_assert_same(array('Room'), pg_booking_resource_names(' Room ', 1, $taken), 'one alone keeps its name');
	pg_assert_same(array('Desk 3'), pg_booking_resource_names('Desk', 1, $taken), 'but for one in use');
	pg_assert_same(array('Desk 1', 'Desk 3', 'Desk 4'), pg_booking_resource_names('Desk', 3, $taken), 'a number in use is passed over');
	pg_assert_same(array('Room 101', 'Room 102'), pg_booking_resource_names('Room 101', 2, $taken), 'a number at the end counts on');
	pg_assert_same(array('A-09', 'A-10'), pg_booking_resource_names('A-09', 2, $taken), 'its zeros stay');
	pg_assert_same(array('Çalışma 1', 'Çalışma 3'), pg_booking_resource_names('Çalışma', 2, array('çalışma 2' => true)));

	$long = pg_booking_resource_names(str_repeat('ş', 100), 100, array());
	pg_assert_same(100, count(array_unique($long)), 'a long name still gets a hundred of its own');
	pg_assert_true(mb_strlen($long[99], 'UTF-8') <= 100, 'and fits the column');
}

function test_booking_resource_settings_how_many()
{
	$new = function ($row) {
		return booking_resource_settings_test_check(array('new' => $row + array('name' => 'Room', 'enabled' => '1')));
	};

	pg_assert_same(array('Room 3', 'Room 4', 'Room 5'), $new(array('count' => '3'))['new']['names'], 'on from the rooms there are');
	pg_assert_true(!isset($new(array('count' => '1'))['new']['names']), 'one is added under its name');
	pg_assert_same(100, count($new(array('count' => '100'))['new']['names']));

	foreach (array('0', '101', '', 'x', '2.5', array('2')) as $count) {
		pg_assert_same(array(array('new', 'count', 'count')), $new(array('count' => $count))['errors']);
	}

	// A twin name is no fault when several are numbered.
	pg_assert_same(array(), $new(array('count' => '2', 'name' => 'Çelik'))['errors']);
	pg_assert_same(array(array('new', 'name', 'twice')), $new(array('count' => '1', 'name' => 'çelik'))['errors']);
}

function test_booking_resource_settings_places()
{
	$stored = booking_resource_settings_test_rows();

	pg_assert_same(array(), pg_booking_resources_places('4,7,9', $stored));
	pg_assert_same(array(), pg_booking_resources_places('', $stored), 'not posted');
	pg_assert_same(array(7 => 0, 4 => 1), pg_booking_resources_places('7,4,9', $stored));
	pg_assert_same(array(9 => 0, 4 => 1, 7 => 2), pg_booking_resources_places('9,x,55,9', $stored));
}

function test_booking_resource_settings_needs()
{
	$stored = array(3 => array(array(7, 4), array(9)));
	$check = function ($posted) use ($stored) {
		return pg_booking_needs_checked($posted, array(3, 5), $stored, booking_resource_settings_test_rows());
	};

	// The same needs, and a drawer that was not opened.
	pg_assert_same(array('needs' => array(), 'errors' => array()), $check(array('3' => array('seen' => '1', '0' => array('0', '4', '7'), '4' => array('0', '9')))));
	pg_assert_same(array('needs' => array(), 'errors' => array()), $check(array('3' => array('0' => array('0', '4')), '88' => array('seen' => '1', '0' => array('4')))));

	pg_assert_same(array(3 => array()), $check(array('3' => array('seen' => '1')))['needs'], 'every need removed');
	pg_assert_same(array(3 => array(array(4), array(7, 9))), $check(array('3' => array('seen' => '1', '0' => array('0', '4'), '1' => array('0', '7', '9', '9'))))['needs']);
	pg_assert_same(array('new' => array(array(4))), $check(array('new' => array('seen' => '1', '1' => array('0', '4'))))['needs']);

	pg_assert_same(array(array('5', '2', 'empty', '')), $check(array('5' => array('seen' => '1', '2' => array('0'))))['errors']);
	pg_assert_same(array(array('5', '1', 'twice', 'Room 1')), $check(array('5' => array('seen' => '1', '0' => array('0', '4'), '1' => array('0', '9', '4'))))['errors']);
	pg_assert_same(array(array('5', '0', 'unknown', '')), $check(array('5' => array('seen' => '1', '0' => array('0', '4 OR 1'))))['errors']);
	pg_assert_same('many', $check(array('5' => array('seen' => '1') + array_fill(0, PG_BOOKING_NEEDS_MAX + 1, array('0')) ))['errors'][PG_BOOKING_NEEDS_MAX + 1][2]);

	pg_assert_same(true, pg_booking_needs_any(array('seen' => '1', '0' => array('0', '4'))));
	pg_assert_same(false, pg_booking_needs_any(array('seen' => '1', '0' => array('0'))));
	pg_assert_same(false, pg_booking_needs_any('4'));
}

function test_booking_resource_settings_unmet()
{
	$rows = booking_resource_settings_test_rows();

	pg_assert_same(null, pg_booking_needs_unmet(array(), $rows));
	pg_assert_same(null, pg_booking_needs_unmet(array(array(7, 4), array(9)), $rows));
	pg_assert_same(array('Room 2'), pg_booking_needs_unmet(array(array(4), array(7)), $rows));
	pg_assert_same(array(), pg_booking_needs_unmet(array(array(88)), $rows));
}

function test_booking_resource_settings_lines()
{
	$rows = booking_resource_settings_test_rows();

	pg_assert_same('No room or device yet', pg_booking_resources_fold_line(array()));
	pg_assert_same('1 room or device', pg_booking_resources_fold_line(array($rows[0])));
	pg_assert_same('3 rooms or devices · 1 switched off', pg_booking_resources_fold_line($rows));
	pg_assert_same('Can be booked · named to the customer', pg_booking_resource_line($rows[0], '2026-12-26'));
	pg_assert_same('Switched off · 2 days out of use', pg_booking_resource_line($rows[1], '2026-12-26'));
	pg_assert_same('Switched off · 1 day out of use', pg_booking_resource_line($rows[1], '2026-12-31'));
}

// The row stands after Staff in the pane, the search and the help; its boxes
// are the ones the save reads, and the days are drawn by the one closure the
// staff drawers use.
function test_booking_resource_settings_wiring()
{
	$root = PG_FUNCTIONS_DIR . '/includes/settings/';
	$pane = (string) file_get_contents($root . 'bookings.php');
	$part = (string) file_get_contents($root . 'bookings_resources.php');
	$save = (string) file_get_contents($root . 'bookings.save.php');
	$registry = (string) file_get_contents($root . 'registry.php');

	pg_assert_true(strpos($pane, "'pgset-booking-staff'") < strpos($pane, "'pgset-booking-resources'"));
	pg_assert_true(strpos($pane, "'pgset-booking-resources'") < strpos($pane, "'pgset-booking-policy'"));
	pg_assert_contains("'pgset-booking-resources' => lang('Rooms and equipment')", $registry);
	pg_assert_contains("'pgset-booking-resources' => pg_settings_keywords(", $registry);
	pg_assert_contains("'booking_resource' => 3,", $registry);
	pg_assert_contains("'booking_need'    => 3,", $registry);

	pg_assert_contains("\$booking_needs_part(\$key)", $pane);
	pg_assert_same(1, substr_count($pane . $part, '<template data-pg-booking-exception>'), 'one table of days');
	pg_assert_contains('$booking_exceptions_part(', $part);

	// Checked before the first write.
	$gate = strpos($save, "if (\$liveform->check_form_errors()) {");

	foreach (array('pg_booking_resources_checked(', 'pg_booking_needs_checked(') as $check) {
		pg_assert_true(strpos($save, $check) < $gate, $check);
	}

	foreach (array('pg_booking_resources_save(', 'pg_booking_needs_save(') as $write) {
		pg_assert_true(strpos($save, $write) > $gate, $write);
	}

	// Loaded by the pane and the save alone.
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'booking_resource_settings'));
}

// Every service's drawer is posted with each save: only a changed one is
// written, a row without the deposit boxes leaves the deposit out.
function test_booking_resource_settings_writes_changed_services_only()
{
	$known = array(
		3 => array('id' => '3', 'name' => 'Cut', 'price' => '2500', 'sort_order' => '0', 'deposit' => '500'),
		5 => array('id' => '5', 'name' => 'Wash', 'price' => '0', 'sort_order' => '1', 'deposit' => '0'),
	);

	$rows = array(
		3 => array('name' => 'Cut', 'price' => 2500, 'sort_order' => 0),
		5 => array('name' => 'Wash', 'price' => 0, 'sort_order' => 1, 'deposit' => 0),
	);

	pg_assert_same(array(), pg_booking_settings_services_to_write($rows, $known));

	$rows[3]['deposit'] = 600;
	$rows[5]['sort_order'] = 2;
	pg_assert_same($rows, pg_booking_settings_services_to_write($rows, $known));
	pg_assert_same(array(9 => array('name' => 'New')), pg_booking_settings_services_to_write(array(9 => array('name' => 'New')), $known));
}

// A room closed for a week, or switched off, keeps the bookings made in it:
// the save says how many, as for a staff member's days off.
function test_booking_resource_settings_bookings_left_in_a_closed_room()
{
	$zone = new DateTimeZone('Europe/Berlin');
	$at = function ($local) use ($zone) {
		return (new DateTime($local, $zone))->getTimestamp();
	};
	$rows = array(
		array('start_at' => $at('2027-03-01 10:00'), 'end_at' => $at('2027-03-01 11:00')),
		array('start_at' => $at('2027-03-02 10:00'), 'end_at' => $at('2027-03-02 11:00')),
		array('start_at' => $at('2027-03-03 11:30'), 'end_at' => $at('2027-03-03 12:30')),
	);
	$room = function ($enabled, $days) {
		return array('name' => 'Room 1', 'enabled' => $enabled, 'exceptions' => $days);
	};
	$closed = array('2027-03-02' => array(), '2027-03-03' => array(array('09:00', '12:00')));

	pg_assert_same(2, pg_booking_resource_left_in($room('1', null), $room(1, $closed), $rows, $zone), 'the closed day, and the one past the open hours');
	pg_assert_same(1, pg_booking_resource_left_in($room('1', '{"2027-03-02":[]}'), $room(1, $closed), $rows, $zone), 'a day that was closed is not said again');
	pg_assert_same(0, pg_booking_resource_left_in($room('1', json_encode($closed)), $room(1, $closed), $rows, $zone));
	pg_assert_same(0, pg_booking_resource_left_in($room('1', json_encode($closed)), $room(1, array()), $rows, $zone), 'days given back');
	pg_assert_same(3, pg_booking_resource_left_in($room('1', null), $room(0, array()), $rows, $zone), 'switched off');
	pg_assert_same(0, pg_booking_resource_left_in($room('0', null), $room(0, $closed), $rows, $zone), 'off before too');

	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');
	pg_assert_true(strpos($save, 'pg_booking_resources_left_warnings(') > strpos($save, 'pg_booking_resources_save('), 'said once written');
}
