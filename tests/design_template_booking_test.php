<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a design template's `booking` key
 * (includes/fn/design_template_booking.php): every shipped template that
 * places the booking widget carries sample services and weekly hours of
 * the right shape, prices in integer minor units, and the key is read and
 * listed as Publish shows it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');

// A right key, changed by $change.
function design_template_booking_test_tpl($change = array())
{
	$booking = array(
		'services' => array(
			array('name' => 'Haircut', 'minutes' => 45, 'price' => 3500),
			array('name' => 'Manicure', 'minutes' => 30, 'price' => 0),
		),
		'staff'    => array('hours' => array(
			2 => array(array('09:00', '12:00'), array('13:00', '19:00')),
			6 => array(array('10:00', '16:00')),
		)),
	);

	return array('name' => 'Salon', 'booking' => array_replace($booking, $change));
}

function test_design_template_booking_shipped_templates()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	pg_assert_true(is_array($files) && count($files) > 0, 'the shipped templates are found');
	$placing = 0;
	foreach ($files ? $files : array() as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl)) {
			continue;
		}
		$id = basename($file, '.php');
		pg_assert_same(array(), pg_design_template_booking_problems($tpl), $id . ': the booking key has the right shape');
		$places = pg_design_template_places_booking($tpl);
		pg_assert_same($places, isset($tpl['booking']), $id . ': a booking key exactly when the booking widget is placed');
		if ($places) {
			$placing++;
			pg_assert_true(count(pg_design_template_booking($tpl)['services']) > 0, $id . ': sample services are read');
			$booking = pg_design_template_booking($tpl);
			foreach ($booking['services'] as $service) {
				pg_assert_true(($service['hours'] ? $service['hours'] : $booking['hours']) !== array(), $id . ': ' . $service['name'] . ' has weekly hours');
			}
		}
	}
	pg_assert_same(27, $placing, 'twenty-seven templates place the booking widget');
}

function test_design_template_booking_places_widget()
{
	pg_assert_true(pg_design_template_places_booking(array('widgets' => array('b' => array('config' => array('regionType' => 'booking'))))), 'a booking widget');
	pg_assert_false(pg_design_template_places_booking(array('widgets' => array('f' => array('config' => array('regionType' => 'custom_form'))))), 'another widget');
	pg_assert_false(pg_design_template_places_booking(array('name' => 'x')), 'no widgets');
	pg_assert_false(pg_design_template_places_booking(null), 'no template');
}

function test_design_template_booking_shape_refused()
{
	pg_assert_same(array(), pg_design_template_booking_problems(array('name' => 'x')), 'no key, nothing wrong');
	pg_assert_same(array(), pg_design_template_booking_problems(design_template_booking_test_tpl()), 'a right key');
	pg_assert_same(array('booking is not a list'), pg_design_template_booking_problems(array('booking' => 'yes')));

	$wrong = function ($change) {
		return count(pg_design_template_booking_problems(design_template_booking_test_tpl($change))) > 0;
	};
	pg_assert_true($wrong(array('services' => array())), 'no service');
	pg_assert_true($wrong(array('services' => array('a' => array('name' => 'A', 'minutes' => 30, 'price' => 0)))), 'services keyed by name');
	pg_assert_true($wrong(array('services' => array(array('name' => '', 'minutes' => 30, 'price' => 0)))), 'an empty name');
	pg_assert_true($wrong(array('services' => array(array('name' => 'A', 'minutes' => 3, 'price' => 0)))), 'too short');
	pg_assert_true($wrong(array('services' => array(array('name' => 'A', 'minutes' => '30', 'price' => 0)))), 'minutes as text');
	pg_assert_true($wrong(array('services' => array(array('name' => 'A', 'minutes' => 30, 'price' => 35.0)))), 'a price as a float');
	pg_assert_true($wrong(array('services' => array(array('name' => 'A', 'minutes' => 30, 'price' => '35.00')))), 'a price as text');
	pg_assert_true($wrong(array('services' => array(array('name' => 'A', 'minutes' => 30, 'price' => -1)))), 'a negative price');
	pg_assert_true($wrong(array('services' => array(array('name' => 'A', 'minutes' => 30, 'price' => 0, 'buffer' => 5)))), 'an unknown service key');
	pg_assert_true($wrong(array('staff' => array())), 'no hours');
	pg_assert_true($wrong(array('staff' => array('hours' => array(8 => array(array('09:00', '17:00')))))), 'a weekday past 7');
	pg_assert_true($wrong(array('staff' => array('hours' => array(1 => array(array('17:00', '09:00')))))), 'a range ending before it starts');
	pg_assert_true($wrong(array('staff' => array('hours' => array(1 => array(array('09:00', '13:00'), array('12:00', '17:00')))))), 'overlapping ranges');
	pg_assert_true($wrong(array('extra' => 1)), 'an unknown key');
}

function test_design_template_booking_reader()
{
	$booking = pg_design_template_booking(design_template_booking_test_tpl());
	pg_assert_same(array(
		array('name' => 'Haircut', 'minutes' => 45, 'price' => 3500, 'needs' => array(), 'hours' => array()),
		array('name' => 'Manicure', 'minutes' => 30, 'price' => 0, 'needs' => array(), 'hours' => array()),
	), $booking['services'], 'the services as written');
	pg_assert_same(array(2, 6), array_keys($booking['hours']), 'the working days');
	pg_assert_same(array('resources' => array(), 'services' => array(), 'hours' => array()), pg_design_template_booking(array('booking' => array('services' => array()))), 'a wrong key gives nothing');
}

function test_design_template_booking_items_and_setup()
{
	$items = pg_design_template_booking_items(pg_design_template_booking(design_template_booking_test_tpl()));
	pg_assert_same(3, count($items), 'one item a service, then the staff member');
	pg_assert_same('booking', $items[0]['setup'], 'its set-up');
	pg_assert_same('Haircut', $items[0]['label'], 'the service\'s name');
	pg_assert_same('staff', $items[2]['key'], 'the staff member last');
	pg_assert_same(array(), pg_design_template_booking_items(array('resources' => array(), 'services' => array(), 'hours' => array())), 'nothing to make');

	$setups = pg_design_template_publish_setups();
	pg_assert_same(array('features', 'booking', 'booking_mail', 'events'), array_keys($setups), 'bookings and their e-mail after the features, then the events');
	pg_assert_same('', pg_design_template_publish_note(array()), 'no item, no note');
	pg_assert_same($setups['booking']['note'], pg_design_template_publish_note($items), 'the bookings\' note');
}

// A house whose desks take the bookings: a room, desks and, with $staffed, a
// service of a staff member beside them.
function design_template_booking_test_house($staffed = false, $change = array())
{
	$week = array(1 => array(array('08:00', '18:00')));
	$booking = array(
		'resources' => array('room' => array('name' => 'Room'), 'desk' => array('name' => 'Desk', 'count' => 3)),
		'services'  => array(
			array('name' => 'Room', 'minutes' => 60, 'price' => 100, 'needs' => array('room'), 'hours' => $week),
			array('name' => 'Day desk', 'minutes' => 480, 'price' => 200, 'needs' => array('desk'), 'hours' => $week),
		),
	);

	if ($staffed) {
		$booking['services'][] = array('name' => 'Tour', 'minutes' => 30, 'price' => 0);
		$booking['staff'] = array('hours' => $week);
	}

	return array('name' => 'House', 'booking' => array_replace_recursive($booking, $change));
}

function test_design_template_booking_rooms_and_desks()
{
	pg_assert_same(array(), pg_design_template_booking_problems(design_template_booking_test_house()), 'no staff member needed');
	pg_assert_same(array(), pg_design_template_booking_problems(design_template_booking_test_house(true)), 'staff for the one without hours');

	$problems = function ($staffed, $change) {
		return pg_design_template_booking_problems(design_template_booking_test_house($staffed, $change));
	};
	pg_assert_same(array('staff take no service'), $problems(false, array('staff' => array('hours' => array(1 => array(array('08:00', '18:00')))))));
	pg_assert_same(array('service 0 needs is not a list of resource keys', 'service 0 has hours of its own and needs nothing', 'resource room is needed by no service'),
		$problems(false, array('services' => array(0 => array('needs' => array('hall'))))));
	pg_assert_same(array('service 1 hours change when cleaned'), $problems(false, array('services' => array(1 => array('hours' => array(1 => array(array('18:00', '08:00'))))))));
	pg_assert_same(array('resource desk count is not an integer of 1 to 100'), $problems(false, array('resources' => array('desk' => array('count' => 101)))));
	pg_assert_same(array('resource hall is needed by no service'), $problems(false, array('resources' => array('hall' => array('name' => 'Hall')))));

	$items = pg_design_template_booking_items(pg_design_template_booking(design_template_booking_test_house()));
	pg_assert_same(array('service-0', 'service-1', 'resources'), array_column($items, 'key'), 'no staff line');
	pg_assert_same('Room, Desk × 3', $items[2]['line'], 'what is made');
	$items = pg_design_template_booking_items(pg_design_template_booking(design_template_booking_test_house(true)));
	pg_assert_same('staff', $items[4]['key'], 'the staff line of a service that needs one');

	$alone = pg_design_template_booking(design_template_booking_test_house());
	pg_assert_same($alone, pg_design_template_booking_staff_hours($alone, '{"2":[["09:00","17:00"]]}'), 'the publisher\'s own hours bring no staff line');
}

// A publisher who is already staff with weekly hours keeps them, so the
// result's staff line counts their days, not the template's.
function test_design_template_booking_staff_keeps_own_hours()
{
	$booking = pg_design_template_booking(design_template_booking_test_tpl());
	$own = '{"1":[["09:00","17:00"]],"2":[["09:00","17:00"]],"3":[["09:00","17:00"]],"4":[["09:00","17:00"]],"5":[["09:00","17:00"]]}';

	$kept = pg_design_template_booking_staff_hours($booking, $own);
	pg_assert_same(array(1, 2, 3, 4, 5), array_keys($kept['hours']), 'the publisher\'s own working days');
	pg_assert_same($booking['services'], $kept['services'], 'the services stay');
	$items = pg_design_template_booking_items($kept);
	pg_assert_same(lang(array('string' => '{var:1} days a week', 'vars' => 5)), $items[2]['line'], 'the staff line counts the kept days');

	pg_assert_same($booking, pg_design_template_booking_staff_hours($booking, '{}'), 'no hours of their own: the template\'s');
	pg_assert_same($booking, pg_design_template_booking_staff_hours($booking, null), 'not staff yet: the template\'s');
}

// The e-mails a template with the widget brings: what each says, with the
// link but for a cancelled booking; the optional lines go with an empty field.
function test_design_template_booking_mail_profile()
{
	$values = array('service' => 'Haircut', 'staff' => 'Ann', 'date' => '4/11/2026', 'time' => '09:00 – 09:45', 'zone' => 'UTC', 'place' => 'High St 1',
		'name' => 'Bob', 'manage_url' => 'https://example.com/m?b=5', 'meeting_url' => '');
	$body = function ($action, $values) {
		return replace_variables(array('content' => pg_booking_mail_profile($action, 'Salon', 'salon@example.com')['body'], 'fields' => pg_booking_mail_fields($values), 'format' => 'plain_text'));
	};
	$facts = "\n\nAppointment: Haircut\nStaff member: Ann\nDate: 4/11/2026\nTime: 09:00 – 09:45 (UTC)\nPlace: High St 1";
	$link = "\n\nChange or cancel your booking: https://example.com/m?b=5";

	pg_assert_same("Hello Bob,\n\nYour appointment is booked." . $facts . $link, $body('booking_confirmed', $values));
	pg_assert_same("Hello Bob,\n\nThis is a reminder of your appointment." . $facts . $link, $body('booking_reminder', $values));
	pg_assert_same("Hello Bob,\n\nYour appointment has been moved." . $facts . $link, $body('booking_rescheduled', $values));
	pg_assert_same("Hello Bob,\n\nYour appointment has been cancelled." . $facts, $body('booking_cancelled', $values));
	pg_assert_same("Hello Bob,\n\nYour appointment is booked.\n\nAppointment: Haircut\nDate: 4/11/2026\nTime: 09:00 – 09:45 (UTC)", $body('booking_confirmed', array('staff' => '', 'place' => '', 'manage_url' => '') + $values), 'no empty line for what the booking has not');
}

// Made once, for a template that places the widget, on a site without a
// profile of its own.
function test_design_template_booking_mail_is_made_once()
{
	$answer = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function pg_booking_mail_actions() { return array("booking_confirmed", "booking_reminder", "booking_rescheduled", "booking_cancelled"); }
		function pg_booking_mail_profile_due($action) { return !isset($GLOBALS["has"][$action]); }
		function pg_booking_mail_profile_ensure($action, $user_id) { $GLOBALS["has"][$action] = $user_id; return count($GLOBALS["has"]); }
		require PG_FUNCTIONS_DIR . "/includes/fn/design_template_booking.php";
		$has = array(); $user = array("id" => 7);
		$with = array("name" => "Salon", "widgets" => array("b" => array("config" => array("regionType" => "booking"))));
		$without = array("name" => "Blog", "widgets" => array());
		$keys = function ($items) { return array_column($items, "key"); };
		$out = array($keys(pg_design_template_booking_mail_run($without, $user)), $keys(pg_design_template_booking_mail_run($with, array())), $has);
		$has = array("booking_rescheduled" => 1);
		$out[] = $keys(pg_design_template_booking_mail_preview($with));
		$out[] = $keys(pg_design_template_booking_mail_run($with, $user));
		$out[] = $has;
		$out[] = $keys(pg_design_template_booking_mail_run($with, $user));
		$out[] = $keys(pg_design_template_booking_mail_preview($with));
		echo json_encode($out);');
	$three = array('booking_confirmed', 'booking_reminder', 'booking_cancelled');

	pg_assert_same(array(array(), array(), array(), $three, $three, array('booking_rescheduled' => 1, 'booking_confirmed' => 7, 'booking_reminder' => 7, 'booking_cancelled' => 7), array(), array()), $answer,
		'nothing without the widget or a user; previewed, made for the events the site has none of, then never again');
}
