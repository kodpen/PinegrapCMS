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
			pg_assert_true(count(pg_design_template_booking($tpl)['hours']) > 0, $id . ': weekly hours are read');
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
		array('name' => 'Haircut', 'minutes' => 45, 'price' => 3500),
		array('name' => 'Manicure', 'minutes' => 30, 'price' => 0),
	), $booking['services'], 'the services as written');
	pg_assert_same(array(2, 6), array_keys($booking['hours']), 'the working days');
	pg_assert_same(array('services' => array(), 'hours' => array()), pg_design_template_booking(array('booking' => array('services' => array()))), 'a wrong key gives nothing');
}

function test_design_template_booking_items_and_setup()
{
	$items = pg_design_template_booking_items(pg_design_template_booking(design_template_booking_test_tpl()));
	pg_assert_same(3, count($items), 'one item a service, then the staff member');
	pg_assert_same('booking', $items[0]['setup'], 'its set-up');
	pg_assert_same('Haircut', $items[0]['label'], 'the service\'s name');
	pg_assert_same('staff', $items[2]['key'], 'the staff member last');
	pg_assert_same(array(), pg_design_template_booking_items(array('services' => array(), 'hours' => array())), 'nothing to make');

	$setups = pg_design_template_publish_setups();
	pg_assert_same(array('features', 'booking', 'events'), array_keys($setups), 'bookings after the features, then the events');
	pg_assert_same('', pg_design_template_publish_note(array()), 'no item, no note');
	pg_assert_same($setups['booking']['note'], pg_design_template_publish_note($items), 'the bookings\' note');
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
