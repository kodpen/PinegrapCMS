<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Settings > Bookings (includes/fn/booking_settings.php): the
 * policies and the widget's texts kept in config_text, a service's posted
 * row, the weekly hours grid, the dated exceptions entered as ranges of days,
 * the price box, the order of the week, the folded rows' lines, a staff
 * member's line, a new member's hours and the drawer a refused box sits in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Nothing stored reads as the defaults; every value is bounded.
function test_booking_settings_policy_defaults_and_bounds()
{
	$defaults = pg_booking_settings_policy_clean(array());

	pg_assert_same(120, $defaults['lead_minutes']);
	pg_assert_same(60, $defaults['horizon_days']);
	pg_assert_same(24, $defaults['cancel_hours']);
	pg_assert_same(true, $defaults['reschedule']);
	pg_assert_same(10, $defaults['hold_minutes']);
	pg_assert_same(array(24, 2), $defaults['reminder_hours']);
	pg_assert_same(true, $defaults['auto_confirm']);
	pg_assert_same(0, $defaults['step_minutes']);

	$policy = pg_booking_settings_policy_clean(array(
		'lead_minutes'   => '-5',
		'horizon_days'   => '5000',
		'cancel_hours'   => 'abc',
		'reschedule'     => '0',
		'hold_minutes'   => '1',
		'reminder_hours' => '2, 24, 24, 0, 500, x',
		'auto_confirm'   => '',
		'step_minutes'   => '7',
	));

	pg_assert_same(0, $policy['lead_minutes'], 'no negative lead');
	pg_assert_same(730, $policy['horizon_days'], 'horizon capped');
	pg_assert_same(0, $policy['cancel_hours'], 'unreadable is zero');
	pg_assert_same(false, $policy['reschedule']);
	pg_assert_same(2, $policy['hold_minutes'], 'hold at least two minutes');
	pg_assert_same(array(24, 2), $policy['reminder_hours'], 'repeats, zero and out of range dropped, latest first');
	pg_assert_same(false, $policy['auto_confirm']);
	pg_assert_same(5, $policy['step_minutes'], 'step on five minutes');

	pg_assert_same(array(), pg_booking_settings_policy_clean(array('reminder_hours' => ''))['reminder_hours'], 'no reminder');
	pg_assert_same(array(48, 24, 2), pg_booking_settings_policy_clean(array('reminder_hours' => array(2, 24, 48, 72)))['reminder_hours'], 'three at most, the nearest kept');

	// The stored JSON reads back the same; broken JSON is the defaults.
	pg_assert_same($policy, pg_booking_settings_policy_clean(json_decode(json_encode($policy), true)));
	pg_assert_same($defaults, pg_booking_settings_policy_read('{broken'));
	pg_assert_same(30, pg_booking_settings_policy_read('{"lead_minutes":30}')['lead_minutes']);
}

// The rule boxes as posted: an empty box keeps the stored value, a box with
// a minus sign, a decimal, text or a value out of range is refused with its
// bounds instead of saved as its lowest value.
function test_booking_settings_policy_numbers()
{
	$stored = pg_booking_settings_policy_clean(array('lead_minutes' => 90, 'horizon_days' => 120, 'hold_minutes' => 15, 'cancel_hours' => 48));

	$numbers = pg_booking_settings_policy_numbers(array('lead_minutes' => '', 'horizon_days' => '', 'hold_minutes' => null, 'cancel_hours' => ' '), $stored);

	pg_assert_same(array('lead_minutes' => 90, 'horizon_days' => 120, 'hold_minutes' => 15, 'cancel_hours' => 48), $numbers['values'], 'an empty box keeps the stored value');
	pg_assert_same(array(), $numbers['bad']);

	$numbers = pg_booking_settings_policy_numbers(array('lead_minutes' => '30', 'horizon_days' => '730', 'hold_minutes' => '2', 'cancel_hours' => '0'), $stored);

	pg_assert_same(array('lead_minutes' => 30, 'horizon_days' => 730, 'hold_minutes' => 2, 'cancel_hours' => 0), $numbers['values']);
	pg_assert_same(array(), $numbers['bad']);

	$numbers = pg_booking_settings_policy_numbers(array('lead_minutes' => '-5', 'horizon_days' => '0', 'hold_minutes' => '1.5', 'cancel_hours' => 'abc'), $stored);

	pg_assert_same(array('lead_minutes' => array(0, 43200), 'horizon_days' => array(1, 730), 'hold_minutes' => array(2, 60), 'cancel_hours' => array(0, 720)), $numbers['bad'], 'each refused box with its bounds');
	pg_assert_same(array('horizon_days' => array(1, 730)), pg_booking_settings_policy_numbers(array('horizon_days' => '731'), $stored)['bad'], 'above the top is refused');
}

// The widget's texts: known keys only, no markup, bounded; empty means the
// widget's own wording.
function test_booking_settings_texts_clean()
{
	$texts = pg_booking_settings_texts_clean(array(
		'title' => 'Book a visit',
		'intro' => 'Pick a time',
		'done'  => '  <b>See</b> you ' . str_repeat('a', 900),
		'other' => 'x',
		'taken' => array('x'),
	));

	pg_assert_same(array('done' => 'See you ' . str_repeat('a', 492)), $texts, 'a stored heading or introduction is not read');
	pg_assert_same(array(), pg_booking_settings_texts_clean(array('done' => '')));
	pg_assert_same(array('done', 'taken'), array_keys(pg_booking_settings_text_fields()));
}

// A "<" that opens no tag is text: "We <3 you" and "Kids <12" keep it and
// what follows; a real tag is still taken out.
function test_booking_settings_lone_angle_bracket_kept()
{
	pg_assert_same(array('done' => 'We <3 you, see you soon', 'taken' => 'Under <5 min: a < b now'), pg_booking_settings_texts_clean(array(
		'done'  => 'We <3 you, see you soon',
		'taken' => 'Under <5 min: a < b <i><i>now</i>',
	)));

	$values = pg_booking_settings_service_clean(array('name' => 'Kids <12', 'description' => 'Price<100 <script>x</script>', 'length' => '30'))['values'];

	pg_assert_same('Kids <12', $values['name']);
	pg_assert_same('Price<100 x', $values['description']);
	pg_assert_same('Book', pg_booking_settings_texts_clean(array('done' => '<b>Book</b><!-- x -->'))['done']);
	pg_assert_same('Hialert(1)', pg_booking_settings_plain("Hi<<b>script>alert(1)</b>", 100), 'a tag left behind by taking one out is taken out too');
	pg_assert_same('Hiscript>x', pg_booking_settings_plain("Hi\x01script>x", 100));
}

// The deposit's product is searched among every product: a list of the first
// 2000 by name left the later ones out and said nothing. The box posts under
// its name from the drawer, which stands outside the settings form.
function test_booking_settings_deposit_product_is_searched()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');

	pg_assert_contains("pg_picker_product_field(\$name . '[deposit_product]', (\$product_id > 0) ? \$product_id : '', \$product_id, array(", $pane, 'the product picker, with the stored product kept');
	pg_assert_contains("'value_attributes' => array('form' => \$booking_form)", $pane, 'joined to the settings form');
	pg_assert_contains('$booking_deposit_on) ? pg_picker_script()', $pane, 'the script comes with it');
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php'), 'LIMIT 2000'), 'no first products by name');

	$view = pg_picker_field_view(pg_picker_kinds()['product'], 7, array('state' => 'binned', 'text' => 'DEP-7', 'detail' => 'Deposit'));
	$field = pg_picker_field_markup('product', 'booking_service[3][deposit_product]', 7, $view, array('id' => 'booking_service_3_deposit_product', 'browse' => false, 'value_attributes' => array('form' => 'pg_settings_page_form')));
	pg_assert_contains('name="booking_service[3][deposit_product]" value="7" form="pg_settings_page_form"', $field, 'posts the id under the name it had');
	pg_assert_contains('id="booking_service_3_deposit_product"', $field, 'the label names the text box');
	pg_assert_contains('is-danger', $field, 'a deleted product is marked');

	// A cleared box is no product; a deposit without one is refused.
	pg_assert_same(0, pg_booking_deposit_clean(0, '', 35000)['values']['deposit_product_id']);
	pg_assert_same('deposit_product', pg_booking_deposit_clean(1000, '', 35000)['error']);
}

// The Reminders box as posted: a figure that is no whole number from 1 to
// 168, or a fourth one, is refused rather than dropped, which saved "24. 2"
// as a reminder 2 hours before only and "1 day" as no reminder at all.
function test_booking_settings_reminders_bad()
{
	pg_assert_false(pg_booking_settings_reminders_bad(''), 'empty sends none');
	pg_assert_false(pg_booking_settings_reminders_bad(' 24, 2 '));
	pg_assert_false(pg_booking_settings_reminders_bad('168;1 24'));
	pg_assert_false(pg_booking_settings_reminders_bad('24, 24, 2'), 'a repeat is one reminder');
	pg_assert_true(pg_booking_settings_reminders_bad('24. 2'));
	pg_assert_true(pg_booking_settings_reminders_bad('1 day'));
	pg_assert_true(pg_booking_settings_reminders_bad('0'));
	pg_assert_true(pg_booking_settings_reminders_bad('200, 2'));
	pg_assert_true(pg_booking_settings_reminders_bad('-2'));
	pg_assert_true(pg_booking_settings_reminders_bad('48, 24, 2, 1'), 'up to three');
	pg_assert_true(pg_booking_settings_reminders_bad(array('x')));
}

// A price box reads both ways of writing a decimal and stores minor units.
function test_booking_settings_price()
{
	pg_assert_same(1250, pg_booking_settings_price_cents('12,50'));
	pg_assert_same(1250, pg_booking_settings_price_cents('12.50'));
	pg_assert_same(123456, pg_booking_settings_price_cents('1.234,56'));
	pg_assert_same(123456, pg_booking_settings_price_cents('1,234.56'));
	pg_assert_same(123400, pg_booking_settings_price_cents('1.234'));
	pg_assert_same(0, pg_booking_settings_price_cents(''));
	pg_assert_same(0, pg_booking_settings_price_cents('-'));
	pg_assert_same(null, pg_booking_settings_price_cents('99999999999'), 'above the column');

	pg_assert_same('1.234,56', pg_booking_settings_price_text(123456, array('decimal' => ',', 'thousands' => '.')));
	pg_assert_same('0.00', pg_booking_settings_price_text(0, array('decimal' => '.', 'thousands' => ',')));
}

// A service row: a name and a length are needed, the rest is bounded.
function test_booking_settings_service_clean()
{
	$answer = pg_booking_settings_service_clean(array(
		'name' => '  Haircut  ', 'description' => 'Wash and cut', 'length' => '45',
		'before' => '5', 'after' => '900', 'price' => '350,00', 'enabled' => '1', 'order' => '3',
	));

	pg_assert_same('', $answer['error']);
	pg_assert_same(array(
		'name' => 'Haircut', 'description' => 'Wash and cut', 'length_minutes' => 45,
		'buffer_before' => 5, 'buffer_after' => 480, 'price' => 35000, 'enabled' => 1, 'sort_order' => 3,
	), $answer['values']);

	pg_assert_same('name', pg_booking_settings_service_clean(array('name' => ' ', 'length' => '30'))['error']);
	pg_assert_same('length', pg_booking_settings_service_clean(array('name' => 'A', 'length' => '0'))['error']);
	pg_assert_same('length', pg_booking_settings_service_clean(array('name' => 'A', 'length' => '2000'))['error']);
	pg_assert_same('price', pg_booking_settings_service_clean(array('name' => 'A', 'length' => '30', 'price' => '99999999999'))['error']);
	pg_assert_same(0, pg_booking_settings_service_clean(array('name' => 'A', 'length' => '30'))['values']['enabled'], 'an unticked switch posts nothing');

	// A new row left empty is no service and no mistake.
	pg_assert_true(pg_booking_settings_service_blank(array('name' => '', 'length' => '30', 'price' => '')));
	pg_assert_false(pg_booking_settings_service_blank(array('name' => 'A')));
}

// The weekly grid: two ranges a day, an empty day closed, a range that ends
// before it starts named.
function test_booking_settings_hours_grid()
{
	$answer = pg_booking_settings_hours_from_fields(array(
		'h1a' => '09:00', 'h1b' => '13:00', 'h1c' => '14:00', 'h1d' => '18:00',
		'h2a' => '10:00', 'h2b' => '16:00',
		'h3a' => '12:00', 'h3b' => '11:00',
		'h4a' => '09:00',
		'h5a' => '9:00 AM', 'h5b' => '17:00',
	));

	pg_assert_same(array(
		'1' => array(array('09:00', '13:00'), array('14:00', '18:00')),
		'2' => array(array('10:00', '16:00')),
	), $answer['hours']);
	pg_assert_same(array('h3b', 'h4b', 'h5a'), $answer['bad']);

	$fields = pg_booking_settings_hours_fields(array('1' => array(array('09:00', '13:00'), array('14:00', '18:00')), '6' => array(array('10:00', '12:00'))));

	pg_assert_same(array('09:00', '13:00', '14:00', '18:00'), $fields[1]);
	pg_assert_same(array('10:00', '12:00', '', ''), $fields[6]);
	pg_assert_same(array('', '', '', ''), $fields[7]);
	pg_assert_same(7, count($fields));
}

// A time box cannot hold 24:00 (it ends at 23:59), so an end of 00:00 is the
// day's end: hours until midnight are saved as 24:00 and shown as 00:00, and
// the grid posts them back unchanged.
function test_booking_settings_hours_until_midnight()
{
	$answer = pg_booking_settings_hours_from_fields(array(
		'h1a' => '18:00', 'h1b' => '00:00',
		'h2a' => '00:00', 'h2b' => '00:00',
		'h3a' => '20:00', 'h3b' => '0:00',
	));

	pg_assert_same(array(
		'1' => array(array('18:00', '24:00')),
		'2' => array(array('00:00', '24:00')),
		'3' => array(array('20:00', '24:00')),
	), $answer['hours']);
	pg_assert_same(array(), $answer['bad']);

	$fields = pg_booking_settings_hours_fields(array('1' => array(array('09:00', '13:00'), array('18:00', '24:00'))));

	pg_assert_same(array('09:00', '13:00', '18:00', '00:00'), $fields[1]);

	$posted = array();

	foreach ($fields as $day => $boxes) {
		foreach (array('a', 'b', 'c', 'd') as $position => $box) {
			$posted['h' . $day . $box] = $boxes[$position];
		}
	}

	$again = pg_booking_settings_hours_from_fields($posted);

	pg_assert_same(array('1' => array(array('09:00', '13:00'), array('18:00', '24:00'))), $again['hours']);
	pg_assert_same(array(), $again['bad']);
}

// An exception row's hours until midnight round-trip the same way.
function test_booking_settings_exception_until_midnight()
{
	$answer = pg_booking_settings_exceptions_from_rows(array('2026-12-31'), array(''), array('20:00'), array('00:00'), '2026-11-03');

	pg_assert_same(array('2026-12-31' => array(array('20:00', '24:00'))), $answer['exceptions']);
	pg_assert_same(array(), $answer['bad']);

	pg_assert_same(array(
		array('from' => '2026-12-31', 'to' => '', 'open' => '20:00', 'close' => '00:00'),
	), pg_booking_settings_exception_rows($answer['exceptions'], '2026-11-03'));
}

// Exceptions are typed as ranges of days with one range of hours (none: day
// off), stored day by day, and read back as the same ranges.
function test_booking_settings_exceptions_round_trip()
{
	$answer = pg_booking_settings_exceptions_from_rows(
		array('2026-12-24', '2026-12-28', '2026-11-01', 'bad', '2027-01-10', ''),
		array('', '2026-12-31', '', '', '2027-01-09', ''),
		array('09:00', '', '', '', '', ''),
		array('12:00', '', '', '', '', ''),
		'2026-11-03'
	);

	pg_assert_same(array(
		'2026-12-24' => array(array('09:00', '12:00')),
		'2026-12-28' => array(), '2026-12-29' => array(), '2026-12-30' => array(), '2026-12-31' => array(),
	), $answer['exceptions']);
	pg_assert_same(array(3, 4), $answer['bad'], 'a bad date and an end before the start');

	$rows = pg_booking_settings_exception_rows($answer['exceptions'], '2026-11-03');

	pg_assert_same(array(
		array('from' => '2026-12-24', 'to' => '', 'open' => '09:00', 'close' => '12:00'),
		array('from' => '2026-12-28', 'to' => '2026-12-31', 'open' => '', 'close' => ''),
	), $rows);

	// A past day is dropped from the list.
	pg_assert_same(array(), pg_booking_settings_exception_rows(array('2026-10-01' => array()), '2026-11-03'));
}

// The grid follows the week start of the panel language.
function test_booking_settings_week_order()
{
	pg_assert_same(array(1, 2, 3, 4, 5, 6, 7), pg_booking_settings_week_days(1));
	pg_assert_same(array(7, 1, 2, 3, 4, 5, 6), pg_booking_settings_week_days(0));
}

// A staff member's services are ids of known services only.
function test_booking_settings_service_ids()
{
	pg_assert_same(array(2, 5), pg_booking_settings_service_ids(array('5', '2', '5', '9', 'x', array()), array(2, 5, 7)));
	pg_assert_same(array(), pg_booking_settings_service_ids('5', array(5)));
}

// The category is wired where every category is.
function test_booking_settings_category_files()
{
	$root = PG_FUNCTIONS_DIR;

	pg_assert_true(is_file($root . '/settings_bookings.php'));
	pg_assert_true(is_file($root . '/includes/settings/bookings.php'));
	pg_assert_true(is_file($root . '/includes/settings/bookings.save.php'));
	pg_assert_contains("'settings_bookings'", (string) file_get_contents($root . '/get_help_url.php'));

	$registry = (string) file_get_contents($root . '/includes/settings/registry.php');

	pg_assert_contains("'bookings' => array(", $registry);
	pg_assert_contains("'booking_service' => 2,", $registry);
	pg_assert_contains("'booking_staff'   => 3,", $registry);
}

// The pane's labels use booking keys, not the shared 'Services' (shuttle
// sense in Turkish), 'Order' (a purchase) or 'Length'; the Reminders box
// takes commas, so it asks for no numeric keypad.
function test_booking_settings_pane_labels_and_reminder_keyboard()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');

	foreach (array("lang('Services')", "lang('Order')", "lang('Length')") as $key) {
		pg_assert_same(false, strpos($pane, $key), 'not used: ' . $key);
	}

	pg_assert_contains("lang('Bookable services')", $pane);
	pg_assert_contains("lang('Duration')", $pane);
	pg_assert_true(preg_match('/id="booking_reminder_hours"[^>]*inputmode="numeric"/', $pane) === 0, 'no numeric keypad for a list');
}

// A refused box opens the drawer that holds it: a service's boxes sit in its
// drawer, a new service's in the add drawer, a staff member's boxes in the
// member's drawer, the user to add and the new member's hours in the add
// drawer. The order is no box of a drawer.
function test_booking_settings_error_drawer()
{
	foreach (array('name', 'length', 'before', 'after', 'price', 'deposit', 'deposit_product', 'description', 'enabled') as $box) {
		pg_assert_same('pgset-booking-service-12', pg_booking_settings_error_drawer('booking_service', '12', $box), $box);
	}

	pg_assert_same('pgset-booking-service-new', pg_booking_settings_error_drawer('booking_service', 'new', 'name'));
	pg_assert_same('pgset-booking-service-7', pg_booking_settings_error_drawer('booking_service', 7, 'price'));
	pg_assert_same('', pg_booking_settings_error_drawer('booking_service', '12', 'order'));
	pg_assert_same('', pg_booking_settings_error_drawer('booking_service', '12', 'colour'));
	pg_assert_same('', pg_booking_settings_error_drawer('booking_service', '0', 'name'));
	pg_assert_same('', pg_booking_settings_error_drawer('booking_service', '1x', 'name'));
	pg_assert_same('', pg_booking_settings_error_drawer('booking_service', array(), 'name'));

	foreach (array('h1a', 'h7d', 'x_from', 'enabled', 'services') as $box) {
		pg_assert_same('pgset-booking-member-4', pg_booking_settings_error_drawer('booking_staff', '4', $box), $box);
	}

	pg_assert_same('pgset-booking-member-new', pg_booking_settings_error_drawer('booking_staff', 'new', 'h3b'));
	pg_assert_same('', pg_booking_settings_error_drawer('booking_staff', '4', 'h8a'));
	pg_assert_same('', pg_booking_settings_error_drawer('booking_staff', '4', 'seen'));
	pg_assert_same('', pg_booking_settings_error_drawer('booking_staff', '0', 'h1a'));
	pg_assert_same('pgset-booking-member-new', pg_booking_settings_error_drawer('booking_staff_add', '', ''));
}

// A member added to the staff starts with their own working days in Team and
// working hours, else the company's working week, else Monday to Friday;
// each day from 09:00 to 17:00.
function test_booking_settings_new_member_hours()
{
	$day = array(array('09:00', '17:00'));

	pg_assert_same(array(1 => $day, 3 => $day, 6 => $day), pg_booking_settings_new_member_hours(1 + 4 + 32, 31), 'own days: Mon, Wed, Sat');
	pg_assert_same(array(1 => $day, 2 => $day, 3 => $day, 4 => $day, 5 => $day, 6 => $day), pg_booking_settings_new_member_hours(0, 63), 'company week Mon-Sat');
	pg_assert_same(array(1 => $day, 2 => $day, 3 => $day, 4 => $day, 5 => $day), pg_booking_settings_new_member_hours(0, 0), 'Monday to Friday');
	pg_assert_same(array(1 => $day, 2 => $day, 3 => $day, 4 => $day, 5 => $day), pg_booking_settings_new_member_hours(null, null), 'nothing known');
	pg_assert_same(array(7 => $day), pg_booking_settings_new_member_hours(64 + 128, 31), 'bits past Sunday ignored');
	pg_assert_same(array(2 => $day), pg_booking_settings_new_member_hours(128, 2), 'no day of the week in the own mask: the company week');
	pg_assert_same(pg_booking_hours_clean(pg_booking_settings_new_member_hours(1, 31)), pg_booking_settings_new_member_hours(1, 31), 'stored shape');
}

// A staff member's row says whether they take bookings, how many services
// and which days they work.
function test_booking_settings_staff_line()
{
	$member = array('enabled' => 1, 'service_ids' => '[3,5,9]', 'hours' => '{"1":[["09:00","17:00"]],"2":[["09:00","17:00"]],"3":[["09:00","12:00"],["13:00","17:00"]],"4":[["09:00","17:00"]],"5":[["09:00","17:00"]]}');

	pg_assert_same('Takes bookings · 3 services · Mon–Fri', pg_booking_settings_staff_line($member, array(3, 5, 9)));
	pg_assert_same('Takes bookings · 2 services · Mon–Fri', pg_booking_settings_staff_line($member, array(3, 9, 11)), 'only known services');
	pg_assert_same('Takes no bookings · 1 service · Mon, Wed', pg_booking_settings_staff_line(array('enabled' => 0, 'service_ids' => '[3]', 'hours' => '{"1":[["09:00","17:00"]],"3":[["09:00","17:00"]]}'), array(3)));
	pg_assert_same('Takes bookings · No service · Mon–Wed, Sat, Sun', pg_booking_settings_staff_line(array('enabled' => 1, 'service_ids' => '[]', 'hours' => '{"1":[["09:00","17:00"]],"2":[["09:00","17:00"]],"3":[["09:00","17:00"]],"6":[["10:00","14:00"]],"7":[["10:00","14:00"]]}'), array(3)));
	pg_assert_same('Takes bookings · 1 service · No weekly hours', pg_booking_settings_staff_line(array('enabled' => 1, 'service_ids' => '[3]', 'hours' => '{}'), array(3)));

	// A week that starts on Sunday reads its days in the grid's order.
	$sunday = array('enabled' => 1, 'service_ids' => '[3]', 'hours' => '{"7":[["09:00","17:00"]],"1":[["09:00","17:00"]],"2":[["09:00","17:00"]],"3":[["09:00","17:00"]],"4":[["09:00","17:00"]]}');

	pg_assert_same('Takes bookings · 1 service · Sun–Thu', pg_booking_settings_staff_line($sunday, array(3), 0), 'Sunday to Thursday is one run');
	pg_assert_same('Takes bookings · 1 service · Mon–Thu, Sun', pg_booking_settings_staff_line($sunday, array(3), 1), 'in a Monday week Sunday comes last');
	pg_assert_same('Takes bookings · 1 service · Mon, Wed, Sat', pg_booking_settings_staff_line(array('enabled' => 1, 'service_ids' => '[3]', 'hours' => '{"6":[["09:00","17:00"]],"1":[["09:00","17:00"]],"3":[["09:00","17:00"]]}'), array(3), 0), 'Saturday ends a Sunday week');
}

// A service's row says its length, its price and whether it can be booked.
function test_booking_settings_service_line()
{
	$separators = array('decimal' => ',', 'thousands' => '.');
	$service = array('length_minutes' => 30, 'price' => 25000, 'enabled' => 1);

	pg_assert_same('30 min · 250,00 TRY · Can be booked', pg_booking_settings_service_line($service, $separators, 'TRY'));
	pg_assert_same('45 min · Can be booked', pg_booking_settings_service_line(array('price' => 0, 'length_minutes' => 45) + $service, $separators, 'TRY'), 'no price, no amount');
	pg_assert_same('Switched off', pg_booking_settings_service_line(array('enabled' => 0) + $service, $separators, 'TRY'));
}

// Each folded row's line of state.
function test_booking_settings_fold_lines()
{
	$services = array(
		3 => array('enabled' => 1), 5 => array('enabled' => 0), 9 => array('enabled' => 1),
	);
	$staff = array(
		2 => array('enabled' => 1), 4 => array('enabled' => 0),
	);
	$policy = array('horizon_days' => 60, 'auto_confirm' => true);

	$lines = pg_booking_settings_fold_lines($services, $staff, $policy, array('title' => 'Book a table', 'done' => 'See you soon'));

	pg_assert_same('3 services, 2 can be booked', $lines['services']);
	pg_assert_same('1 takes bookings', $lines['staff']);
	pg_assert_same('Up to 60 days ahead · confirmed at once', $lines['policy']);
	pg_assert_same('1 of 2 texts set', $lines['texts']);

	$lines = pg_booking_settings_fold_lines(array(1 => array('enabled' => 1)), array(2 => array('enabled' => 1), 4 => array('enabled' => 1)),
		array('horizon_days' => 1, 'auto_confirm' => false), array());

	pg_assert_same('1 service, 1 can be booked', $lines['services']);
	pg_assert_same('2 take bookings', $lines['staff']);
	pg_assert_same('Up to 1 day ahead · staff confirm each booking', $lines['policy']);
	pg_assert_same('The widget\'s own wording', $lines['texts']);

	$lines = pg_booking_settings_fold_lines(array(), array(), $policy, array());

	pg_assert_same('No service yet', $lines['services']);
	pg_assert_same('Nobody takes bookings yet', $lines['staff']);
}

// The pane: folded rows, the services in drawers, every box under its old
// name, the card ids kept, look A's switch, no Display order box.
function test_booking_settings_pane_rows_and_drawers()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');

	pg_assert_contains('pg_settings_fold(', $pane);
	pg_assert_contains('pg_settings_drawer(', $pane);
	pg_assert_contains("lang('Add a service')", $pane);
	pg_assert_contains("lang('Move up')", $pane);
	pg_assert_contains("lang('Move down')", $pane);

	foreach (array('pgset-booking-services', 'pgset-booking-staff', 'pgset-booking-resources', 'pgset-booking-policy', 'pgset-booking-texts') as $card) {
		pg_assert_contains("'" . $card . "'", $pane, 'card id kept: ' . $card);
	}

	foreach (array('name', 'length', 'before', 'after', 'price', 'deposit', 'deposit_product', 'description', 'enabled', 'order') as $box) {
		pg_assert_contains("\$name . '[" . $box . "]", $pane, 'posts as booking_service[..][' . $box . ']');
	}

	foreach (array("'booking_reschedule'", "'booking_auto_confirm'", 'name="booking_reminder_hours"', 'name="booking_staff_add"', 'name="booking_text_') as $box) {
		pg_assert_contains($box, $pane);
	}

	pg_assert_same(false, strpos($pane, '<div class="switch">'), 'look A switch');
	pg_assert_same(false, strpos($pane, "lang('Display order')"), 'the order is moved, not typed');
	pg_assert_same(false, strpos($pane, "lang('New service')"), 'no empty block');

	// The save names the drawer of a refused box and changes nothing else.
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');

	pg_assert_contains('pg_settings_drawer_refused(pg_booking_settings_error_drawer(', $save);
}

// The staff: list rows, each member in a drawer posting under the names it
// always had; the add drawer's picker and grid, whose hours the save checks
// as a member's and stores as posted.
function test_booking_settings_staff_rows_and_drawers()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');

	pg_assert_contains("lang('Add a staff member')", $pane);
	pg_assert_contains('pg_settings_drawer($drawer, h($member[\'person\'])', $pane);
	pg_assert_contains('pg_booking_settings_member_drawer(\'new\')', $pane);
	pg_assert_contains('pg_booking_settings_staff_line($member, $booking_service_ids, $booking_first_day)', $pane);
	pg_assert_contains('href="#settings/workspace_team/pgset-ws-calendar"', $pane);
	pg_assert_contains("\$booking_hours_grid('booking_staff[new]'", $pane);
	pg_assert_contains('data-pg-booking-hours="', $pane);
	pg_assert_same(false, strpos($pane, '<fieldset'), 'no open block per member');

	pg_assert_contains("\$name . '[' . pg_booking_settings_box_key(\$day, \$position) . ']", $pane, 'posts as booking_staff[..][h<day><letter>]');

	foreach (array("[seen]", "[enabled]", "[services][]", "[x_from][]", "[x_to][]", "[x_open][]", "[x_close][]") as $box) {
		pg_assert_contains("\$name . '" . $box, $pane, 'posts as booking_staff[..]' . $box);
	}

	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');

	pg_assert_contains("pg_booking_settings_hours_from_fields(\$booking_add_grid)", $save);
	pg_assert_contains("\$liveform->mark_error('booking_staff[new][' . \$box . ']'", $save);
	pg_assert_contains('pg_booking_settings_save_staff($booking_staff_rows, $booking_add, $booking_enabled_services, $booking_now, $booking_add_hours)', $save);
}

// A switched-on booking profile of the Messages row: at once and to every
// customer unless said otherwise.
function booking_settings_test_mail($action, $values = array())
{
	return $values + array('action' => $action, 'schedule_length' => '0', 'schedule_unit' => 'days', 'schedule_time' => '00:00:00', 'purpose' => 'transactional');
}

// The lines of a Messages row, a late one marked.
function booking_settings_test_lines($row)
{
	return array_map(function ($line) {
		return ($line['late'] ? '! ' : '') . $line['text'];
	}, $row['lines']);
}

// The Messages row: which booking mails (a switched-on campaign profile per
// action) and texts (a switched-on SMS event) go; a reminder nothing sends
// says so, and with neither the meta line warns that Reminders send nothing.
function test_booking_settings_messages()
{
	$mails = function ($actions) {
		return array_map('booking_settings_test_mail', $actions);
	};

	$messages = pg_booking_settings_messages(
		$mails(array('booking_confirmed', 'booking_reminder', 'contact_group_joined')),
		array('booking_cancelled'),
		array(24, 2)
	);

	pg_assert_same(array('mails', 'texts'), array_keys($messages['rows']));
	pg_assert_same('Mails', $messages['rows']['mails']['name']);
	pg_assert_same(array('Goes out when confirmed and as a reminder', 'Nothing goes out when moved and when cancelled'), booking_settings_test_lines($messages['rows']['mails']));
	pg_assert_same('Text messages', $messages['rows']['texts']['name']);
	pg_assert_same(array('Goes out when cancelled', 'Nothing goes out when confirmed, as a reminder and when moved'), booking_settings_test_lines($messages['rows']['texts']));
	pg_assert_same('2 of 4 mails · 1 of 4 texts', $messages['line']);
	pg_assert_same(false, $messages['warning']);

	$messages = pg_booking_settings_messages(
		$mails(array('booking_cancelled', 'booking_rescheduled', 'booking_reminder', 'booking_confirmed')),
		array(),
		array(24)
	);

	pg_assert_same(array('Goes out when confirmed, as a reminder, when moved and when cancelled'), booking_settings_test_lines($messages['rows']['mails']));
	pg_assert_same(array('Nothing goes out when confirmed, as a reminder, when moved and when cancelled'), booking_settings_test_lines($messages['rows']['texts']));

	$messages = pg_booking_settings_messages($mails(array('booking_rescheduled')), array(), array(24, 2));

	pg_assert_same(array('Goes out when moved', 'Nothing goes out when confirmed, as a reminder and when cancelled'), booking_settings_test_lines($messages['rows']['mails']));
	pg_assert_same(true, $messages['warning']);
	pg_assert_same('No reminder mail or text is switched on: Reminders send nothing.', $messages['meta']);

	// No reminder hours: nothing to warn about.
	$messages = pg_booking_settings_messages(array(), array(), array());

	pg_assert_same(false, $messages['warning']);
	pg_assert_same('0 of 4 mails · 0 of 4 texts', $messages['line']);

	// Reminders left empty: a switched-on reminder mail or text sends nothing.
	$messages = pg_booking_settings_messages($mails(array('booking_confirmed', 'booking_reminder')), array('booking_reminder'), array());

	pg_assert_same(array('Goes out when confirmed', 'Nothing goes out as a reminder, when moved and when cancelled'), booking_settings_test_lines($messages['rows']['mails']));
	pg_assert_same(array('Nothing goes out when confirmed, as a reminder, when moved and when cancelled'), booking_settings_test_lines($messages['rows']['texts']));
	pg_assert_same(false, $messages['warning']);
}

// A profile that waits, or leaves out who did not opt in, is not said to go
// out as its event happens: its own line says when and to whom.
function test_booking_settings_messages_say_when_and_to_whom()
{
	$old = array('schedule_length' => '1', 'purpose' => 'commercial');

	$messages = pg_booking_settings_messages(
		array(
			booking_settings_test_mail('booking_confirmed', $old),
			booking_settings_test_mail('booking_cancelled'),
			booking_settings_test_mail('booking_rescheduled', array('purpose' => 'commercial')),
			booking_settings_test_mail('booking_reminder', array('schedule_length' => '3', 'schedule_unit' => 'hours')),
		),
		array(),
		array(24, 2)
	);

	pg_assert_same(array(
		'Goes out when cancelled',
		'Booking Confirmed: 1 day later · opted-in contacts only',
		'Booking Reminder: 3 hours later · every customer',
		'! With this delay the reminder for 2 hours before arrives as the booking starts, or later.',
		'Booking Rescheduled: immediately · opted-in contacts only',
	), booking_settings_test_lines($messages['rows']['mails']));
	pg_assert_same('4 of 4 mails · 0 of 4 texts', $messages['line']);
	pg_assert_same(false, $messages['warning']);

	// Nothing at once: and the events that send nothing still named.
	$messages = pg_booking_settings_messages(array(booking_settings_test_mail('booking_confirmed', $old)), array(), array(24));
	pg_assert_same(array('Booking Confirmed: 1 day later · opted-in contacts only', 'Nothing goes out as a reminder, when moved and when cancelled'), booking_settings_test_lines($messages['rows']['mails']));

	// Two profiles of one event: each is said.
	$messages = pg_booking_settings_messages(array(booking_settings_test_mail('booking_confirmed'), booking_settings_test_mail('booking_confirmed', array('schedule_length' => '2'))), array(), array());
	pg_assert_same(array('Goes out when confirmed', 'Booking Confirmed: 2 days later · every customer', 'Nothing goes out as a reminder, when moved and when cancelled'), booking_settings_test_lines($messages['rows']['mails']));
	pg_assert_same('1 of 4 mails · 0 of 4 texts', $messages['line']);

	// A late reminder with Reminders empty: none is made.
	$messages = pg_booking_settings_messages(array(booking_settings_test_mail('booking_reminder', $old)), array(), array());
	pg_assert_same(array('Nothing goes out when confirmed, as a reminder, when moved and when cancelled'), booking_settings_test_lines($messages['rows']['mails']));
}

// An event whose profile the first such booking makes goes out too, and says
// so; one a flow writes is named as the flow's.
function test_booking_settings_messages_still_to_come()
{
	$confirmed = array(booking_settings_test_mail('booking_confirmed'));
	$messages = pg_booking_settings_messages($confirmed, array(), array(24), array('booking_rescheduled', 'booking_cancelled'));

	pg_assert_same(array('Goes out when confirmed', 'Goes out when moved and when cancelled: its e-mail is made with the first one', 'Nothing goes out as a reminder'), booking_settings_test_lines($messages['rows']['mails']));
	pg_assert_same('3 of 4 mails · 0 of 4 texts', $messages['line']);
	pg_assert_same(true, $messages['warning']);

	$messages = pg_booking_settings_messages($confirmed, array(), array(24), array(), array('booking_confirmed', 'booking_cancelled'));
	pg_assert_same(array('Goes out when confirmed', 'A Workspace flow writes when cancelled', 'Nothing goes out as a reminder and when moved'), booking_settings_test_lines($messages['rows']['mails']));
}

// The pane draws the Messages row as value rows leading to the campaign
// profiles and the SMS messages, in the registry with its keywords; the save
// reads the reminder's button alone. Reminders carry their unit.
function test_booking_settings_messages_row()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');
	$registry = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');

	pg_assert_contains("'pgset-booking-messages'", $pane);
	pg_assert_contains('pg_booking_settings_messages(', $pane);
	pg_assert_contains('class="pg-value-row"', $pane);
	pg_assert_contains('/view_email_campaign_profiles.php', $pane);
	pg_assert_contains('#settings/contact/pgset-sms-messages', $pane);
	pg_assert_contains("'pgset-booking-messages' => lang('Messages')", $registry);
	pg_assert_contains("'pgset-booking-messages' => pg_settings_keywords(", $registry);
	pg_assert_contains('name="booking_reminder_mail"', $pane);
	pg_assert_contains("\$booking_policy['reminder_hours'] && pg_booking_mail_profile_due('booking_reminder', true)", $pane, 'the button shows where the reminder has no profile');
	pg_assert_contains("pg_booking_mail_profile_ensure('booking_reminder', (int) \$user['id'], true)", $save, 'and it alone makes one');
	pg_assert_true(preg_match("/lang\\('hours before'\\)[\\s\\S]{0,200}id=\"booking_reminder_hours\"/", $pane) === 1, 'Reminders show their unit');
}

// Times offered keeps a stored step the list does not hold (an older build or
// a hand edit), so saving another rule does not reset it to the service's
// length.
function test_booking_settings_step_choices()
{
	pg_assert_same(array(0, 5, 10, 15, 20, 30, 45, 60, 90, 120), pg_booking_settings_step_choices(0));
	pg_assert_same(array(0, 5, 10, 15, 20, 30, 45, 60, 90, 120), pg_booking_settings_step_choices(30));
	pg_assert_same(array(0, 5, 10, 15, 20, 25, 30, 45, 60, 90, 120), pg_booking_settings_step_choices(25));
	pg_assert_same(array(0, 5, 10, 15, 20, 30, 45, 60, 90, 120, 240), pg_booking_settings_step_choices(240));
}

// A row that starts in the past keeps every day from today to its last day:
// the year it covers at most is counted from today, not from its first day.
function test_booking_settings_exception_started_in_past()
{
	$answer = pg_booking_settings_exceptions_from_rows(array('2026-06-01'), array('2027-09-30'), array(''), array(''), '2026-12-19');

	pg_assert_same(array(), $answer['bad']);
	pg_assert_true(isset($answer['exceptions']['2026-12-19']), 'today is off');
	pg_assert_true(isset($answer['exceptions']['2027-09-30']), 'the last day is off');
	pg_assert_true(!isset($answer['exceptions']['2026-12-18']), 'yesterday is dropped');
	pg_assert_same(286, count($answer['exceptions']));
	pg_assert_same(array(), $answer['long']);
}

// A row covering more than a year from today is refused, not cut short: a
// longer time off kept only its first year without a word.
function test_booking_settings_long_time_off_refused()
{
	$year = pg_booking_settings_exceptions_from_rows(array('2027-01-01'), array('2028-01-01'), array(''), array(''), '2026-12-19');

	pg_assert_same(366, count($year['exceptions']), '366 days are a year');
	pg_assert_same(array(), $year['long']);

	$long = pg_booking_settings_exceptions_from_rows(
		array('2026-12-24', '2027-01-01', '2025-01-01'),
		array('', '2028-01-02', '2029-01-01'),
		array('', '', ''),
		array('', '', ''),
		'2026-12-19'
	);

	pg_assert_same(array(1, 2), $long['long'], 'a row of 367 days and one begun in the past are refused');
	pg_assert_same(array(), $long['bad']);
	pg_assert_same(array('2026-12-24' => array()), $long['exceptions'], 'a refused row writes no day');

	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');

	pg_assert_contains("\$exceptions['long']", $save, 'the save refuses a long row');
}

// Every weekly range of a day is drawn: a third range gets boxes e and f, in
// a row of its own under the day, and posts back unchanged.
function test_booking_settings_every_weekly_range()
{
	$stored = array('1' => array(array('08:00', '10:00'), array('11:00', '13:00'), array('14:00', '16:00')), '2' => array(array('09:00', '17:00')));
	$fields = pg_booking_settings_hours_fields($stored);

	pg_assert_same(array('08:00', '10:00', '11:00', '13:00', '14:00', '16:00'), $fields[1]);
	pg_assert_same(array('09:00', '17:00', '', ''), $fields[2]);

	$posted = array();

	foreach ($fields as $day => $boxes) {
		foreach ($boxes as $position => $value) {
			$posted[pg_booking_settings_box_key($day, $position)] = $value;
		}
	}

	pg_assert_same('h1e', pg_booking_settings_box_key(1, 4));

	$again = pg_booking_settings_hours_from_fields($posted);

	pg_assert_same($stored, $again['hours']);
	pg_assert_same(array(), $again['bad']);

	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');

	pg_assert_contains('data-pg-booking-more="', $pane, 'a day\'s further ranges have rows of their own');
}

// Every dated range is drawn: a day with two ranges is two rows over the same
// days, and rows over the same days with hours join their ranges again.
function test_booking_settings_every_dated_range()
{
	$stored = array(
		'2026-12-24' => array(array('09:00', '12:00'), array('14:00', '17:00')),
		'2026-12-25' => array(array('09:00', '12:00'), array('14:00', '17:00')),
		'2026-12-26' => array(array('10:00', '12:00')),
	);
	$rows = pg_booking_settings_exception_rows($stored, '2026-12-19');

	pg_assert_same(array(
		array('from' => '2026-12-24', 'to' => '2026-12-25', 'open' => '09:00', 'close' => '12:00'),
		array('from' => '2026-12-24', 'to' => '2026-12-25', 'open' => '14:00', 'close' => '17:00'),
		array('from' => '2026-12-26', 'to' => '', 'open' => '10:00', 'close' => '12:00'),
	), $rows);

	$again = pg_booking_settings_exceptions_from_rows(array_column($rows, 'from'), array_column($rows, 'to'), array_column($rows, 'open'), array_column($rows, 'close'), '2026-12-19');

	pg_assert_same($stored, $again['exceptions']);

	// A later row over other days still wins over an earlier one.
	$wins = pg_booking_settings_exceptions_from_rows(array('2026-12-24', '2026-12-25'), array('2026-12-26', ''), array('09:00', '14:00'), array('12:00', '17:00'), '2026-12-19');

	pg_assert_same(array(array('14:00', '17:00')), $wins['exceptions']['2026-12-25']);
}

// A member whose panel account is gone or switched off says so in the list,
// and only such a member can be removed.
function test_booking_settings_account_state()
{
	pg_assert_same('deleted', pg_booking_settings_account_state(array('account_user_id' => null, 'user_disabled_at' => null)));
	pg_assert_same('disabled', pg_booking_settings_account_state(array('account_user_id' => 4, 'user_disabled_at' => 1766000000)));
	pg_assert_same('', pg_booking_settings_account_state(array('account_user_id' => 4, 'user_disabled_at' => 0)));
	pg_assert_same('', pg_booking_settings_account_state(array('account_user_id' => 4)), 'before the column');

	$member = array('enabled' => 1, 'service_ids' => '[3]', 'hours' => '{"1":[["09:00","17:00"]]}');

	pg_assert_same('Panel account deleted · 1 service · Mon', pg_booking_settings_staff_line($member + array('account' => 'deleted'), array(3)));
	pg_assert_same('Panel account switched off · 1 service · Mon', pg_booking_settings_staff_line($member + array('account' => 'disabled'), array(3)));
	pg_assert_same('Takes bookings · 1 service · Mon', pg_booking_settings_staff_line($member + array('account' => ''), array(3)));

	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');

	pg_assert_contains("\$name . '[remove]", $pane, 'a gone member\'s row has Remove');
	pg_assert_contains('pg_booking_settings_remove_staff(', $save);
	pg_assert_contains('pg_booking_settings_upcoming_bookings(', $save, 'a member with bookings ahead is not removed');
}

// A lead time as long as the horizon or longer leaves no time to offer.
function test_booking_settings_lead_beyond_horizon()
{
	pg_assert_true(!pg_booking_settings_lead_beyond_horizon(120, 60));
	pg_assert_true(!pg_booking_settings_lead_beyond_horizon(1439, 1));
	pg_assert_true(pg_booking_settings_lead_beyond_horizon(1440, 1));
	pg_assert_true(pg_booking_settings_lead_beyond_horizon(43200, 30));
	pg_assert_true(!pg_booking_settings_lead_beyond_horizon(43200, 31));
}

// A staff member whose panel user was deleted keeps a name in the list.
function test_booking_settings_staff_person()
{
	pg_assert_same('Ada Lovelace', pg_booking_settings_staff_person(array('user_username' => 'ada', 'first_name' => 'Ada', 'last_name' => 'Lovelace')));
	pg_assert_same('ada', pg_booking_settings_staff_person(array('user_username' => 'ada', 'first_name' => null, 'last_name' => null)));
	pg_assert_same(lang(array('string' => 'Deleted user #{var:1}', 'vars' => 7)),
		pg_booking_settings_staff_person(array('user_id' => 7, 'user_username' => null, 'first_name' => null, 'last_name' => null)));
}

// A write that fails is reported, not passed over as saved.
function test_booking_settings_save_reports_failure()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');

	pg_assert_true(strpos($source, '$booking_written') !== false, 'the save counts its failed writes');
	pg_assert_true(strpos($source, 'pg_booking_settings_lead_beyond_horizon(') !== false, 'the save checks the lead time against the horizon');
}

// A visitor's hold nobody finished stays in the table: it keeps no member
// from being removed once it ran out.
function test_booking_settings_ahead_leaves_out_lapsed_holds()
{
	$where = pg_booking_settings_ahead_where('7', 1000);

	pg_assert_contains("bookings.staff_id = '7'", $where);
	pg_assert_contains("bookings.status IN ('requested', 'confirmed') OR (bookings.status = 'held' AND bookings.hold_until >= '1000')", $where, 'a hold counts while it lasts');
	pg_assert_contains("bookings.end_at > '1000'", $where);
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php'), 'cancel or move them') !== false, 'Bookings has no move to send the reader to');
}

// Bookings a save's new days off leave standing are counted; the ones on
// days the save did not change, or inside the special hours, are not.
function test_booking_settings_time_off_conflicts()
{
	$zone = new DateTimeZone('Europe/Istanbul');
	$row = function ($start, $end) use ($zone) {
		return array('start_at' => (new DateTime($start, $zone))->getTimestamp(), 'end_at' => (new DateTime($end, $zone))->getTimestamp());
	};
	$rows = array(
		$row('2027-01-04 10:00', '2027-01-04 11:00'),
		$row('2027-01-05 09:30', '2027-01-05 10:30'),
		$row('2027-01-05 11:30', '2027-01-05 12:30'),
		$row('2027-01-06 23:00', '2027-01-07 00:00'),
		$row('2027-01-08 10:00', '2027-01-08 11:00'),
	);
	$after = array('2027-01-04' => array(), '2027-01-05' => array(array('09:00', '12:00')), '2027-01-06' => array(array('20:00', '24:00')));

	pg_assert_same(2, pg_booking_settings_time_off_conflicts($rows, '{}', $after, $zone), 'the day off, and the one past the special hours');
	pg_assert_same(1, pg_booking_settings_time_off_conflicts($rows, array('2027-01-04' => array()), $after, $zone), 'a day off that was there is not said again');
	pg_assert_same(0, pg_booking_settings_time_off_conflicts($rows, $after, $after, $zone));
	pg_assert_same(0, pg_booking_settings_time_off_conflicts($rows, $after, '{}', $zone), 'days given back');
}

// A night runs over midnight: each of its two days is asked for its own part.
// A day off on the second counts it, once; hours open to 24:00 and from 00:00
// hold all of it.
function test_booking_settings_time_off_over_midnight()
{
	$zone = new DateTimeZone('Europe/Berlin');
	$row = function ($start, $end) use ($zone) {
		return array('start_at' => (new DateTime($start, $zone))->getTimestamp(), 'end_at' => (new DateTime($end, $zone))->getTimestamp());
	};
	$night = array($row('2027-04-30 22:00', '2027-05-01 03:00'));
	$evening = array(array('18:00', '24:00'));
	$early = array(array('00:00', '03:00'));

	pg_assert_same(1, pg_booking_settings_time_off_conflicts($night, '{}', array('2027-05-01' => array()), $zone), 'the second day off');
	pg_assert_same(1, pg_booking_settings_time_off_conflicts($night, '{}', array('2027-04-30' => array(), '2027-05-01' => array()), $zone), 'both days off count it once');
	pg_assert_same(0, pg_booking_settings_time_off_conflicts($night, '{}', array('2027-04-30' => $evening), $zone), 'open to midnight, the next day as every week');
	pg_assert_same(0, pg_booking_settings_time_off_conflicts($night, '{}', array('2027-04-30' => $evening, '2027-05-01' => $early), $zone));
	pg_assert_same(1, pg_booking_settings_time_off_conflicts($night, '{}', array('2027-05-01' => array(array('00:00', '02:00'))), $zone), 'an hour too short after midnight');
	pg_assert_same(0, pg_booking_settings_time_off_conflicts(array($row('2027-04-30 22:00', '2027-05-01 00:00')), '{}', array('2027-05-01' => array()), $zone), 'over exactly at midnight');
	pg_assert_same(0, pg_booking_settings_time_off_conflicts(array($row('2027-03-27 22:00', '2027-03-28 03:30')), '{}', array('2027-03-28' => array(array('00:00', '04:00'))), $zone), 'the night the clocks change');

	pg_assert_same(array('count' => 1, 'first' => $night[0]['start_at']), pg_booking_settings_leave_bookings($night, '', 'leave', '2027-05-01', '2027-05-01', $zone), 'a leave from the second day');
	pg_assert_same(array('count' => 1, 'first' => $night[0]['start_at']), pg_booking_settings_leave_bookings($night, '', 'leave', '2027-04-29', '2027-04-30', $zone));
	pg_assert_same(array('count' => 0, 'first' => 0), pg_booking_settings_leave_bookings($night, '', 'leave', '2027-05-02', '2027-05-02', $zone));
	pg_assert_same(array('count' => 0, 'first' => 0), pg_booking_settings_leave_bookings($night, json_encode(array('2027-05-01' => $early)), 'holiday', '2027-05-01', '2027-05-01', $zone), 'worked on the holiday');
}

// A Workspace leave is laid over the bookings as days off: its first and last
// day count, the days beside it do not; a holiday leaves out a day the member
// has special hours for, a leave does not.
function test_booking_settings_leave_bookings()
{
	$zone = new DateTimeZone('Europe/Istanbul');
	$row = function ($start) use ($zone) {
		$from = (new DateTime($start, $zone))->getTimestamp();

		return array('start_at' => $from, 'end_at' => $from + 3600);
	};
	$rows = array($row('2027-01-03 23:00'), $row('2027-01-04 00:00'), $row('2027-01-06 10:00'), $row('2027-01-08 23:00'), $row('2027-01-09 00:00'));
	$worked = json_encode(array('2027-01-04' => array(), '2027-01-06' => array(array('09:00', '12:00'))));

	pg_assert_same(array('count' => 3, 'first' => $rows[1]['start_at']), pg_booking_settings_leave_bookings($rows, $worked, 'leave', '2027-01-04', '2027-01-08', $zone));
	pg_assert_same(array('count' => 2, 'first' => $rows[1]['start_at']), pg_booking_settings_leave_bookings($rows, $worked, 'holiday', '2027-01-04', '2027-01-08', $zone), 'worked on the holiday');
	pg_assert_same(array('count' => 0, 'first' => 0), pg_booking_settings_leave_bookings($rows, '', 'leave', '2027-02-01', '2027-02-02', $zone));
	pg_assert_same(array('count' => 0, 'first' => 0), pg_booking_settings_leave_bookings(array(), '', 'leave', '2027-01-04', '2027-01-08', $zone));
}

// The add drawer's Save with nobody chosen is refused at Panel user; the
// pane's own Save with the same empty picker adds nobody and says nothing.
function test_booking_settings_add_without_a_user_refused()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');

	pg_assert_same(1, substr_count($pane, "'booking_staff_add_save'"), 'only the add drawer names its Save');
	pg_assert_contains("} elseif ((\$booking_add <= 0) && post_value('booking_staff_add_save')) {", $save);
	pg_assert_contains("\$liveform->mark_error('booking_staff_add', lang('Choose the panel user to add.'));", $save);
	pg_assert_true(strpos($save, "post_value('booking_staff_add_save')") < strpos($save, 'if ($liveform->check_form_errors())'), 'before anything is written');
}

// A member whose account is gone or switched off is not counted as taking
// bookings, and a disabled account is not offered as a new member.
function test_booking_settings_gone_accounts_take_no_bookings()
{
	$staff = array(
		2 => array('enabled' => 1, 'account' => ''), 4 => array('enabled' => 1, 'account' => 'disabled'), 6 => array('enabled' => 1, 'account' => 'deleted'),
	);

	pg_assert_same('1 takes bookings', pg_booking_settings_fold_lines(array(), $staff, array('horizon_days' => 60), array())['staff']);
	unset($staff[2]);
	pg_assert_same('Nobody takes bookings yet', pg_booking_settings_fold_lines(array(), $staff, array('horizon_days' => 60), array())['staff']);

	$reflection = new ReflectionFunction('pg_booking_settings_candidates');
	$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	pg_assert_contains("pg_user_enabled_sql('user')", $source);
}

// Two services of one staff member are never offered for the same hours;
// the Staff row says so once somebody takes bookings, in every language.
function test_booking_settings_staff_row_says_the_time_is_shared()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php');
	$text = 'The services of one staff member share that person\\\'s time: while one is booked, the others are not offered for the same hours.';
	pg_assert_same(1, substr_count($pane, "h(lang('" . $text . "'))"), 'said once');
	foreach (array('tr', 'de', 'es', 'fr') as $lang) {
		$words = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $lang . '/t.json'), true);
		pg_assert_true(!empty($words[str_replace("\\'", "'", $text)]), $lang);
	}
}
