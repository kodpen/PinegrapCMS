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
	pg_assert_same(array('features', 'booking', 'booking_mail', 'events'), array_keys($setups), 'bookings and their e-mail after the features, then the events');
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

// The confirmation e-mail a template with the widget brings: on, not
// commercial, with the link; its optional lines go with an empty field.
function test_design_template_booking_mail_profile()
{
	$profile = pg_design_template_booking_mail_profile(' Corner Salon ', ' salon@example.com ');

	pg_assert_same(array('1', 'booking_confirmed', '0', 'transactional', 'plain_text'),
		array($profile['enabled'], $profile['action'], $profile['action_item_id'], $profile['purpose'], $profile['format']));
	pg_assert_same(array('Corner Salon', 'salon@example.com', 'salon@example.com', ''),
		array($profile['from_name'], $profile['from_email_address'], $profile['reply_email_address'], $profile['bcc_email_address']));
	pg_assert_same(array(), array_diff(pg_email_campaign_profile_columns(), array_keys($profile)), 'every column is given');

	preg_match_all('/\^\^(\w+)\^\^/', $profile['subject'] . $profile['body'], $used);
	pg_assert_same(array(), array_values(array_diff($used[1], array_keys(pg_booking_mail_field_meanings()))), 'only fields a booking mail fills');

	$values = array('service' => 'Haircut', 'staff' => 'Ann', 'date' => '4/11/2026', 'time' => '09:00 – 09:45', 'zone' => 'UTC', 'place' => 'High St 1',
		'name' => 'Bob', 'manage_url' => 'https://example.com/m?b=5', 'meeting_url' => '');
	$body = replace_variables(array('content' => $profile['body'], 'fields' => pg_booking_mail_fields($values), 'format' => 'plain_text'));
	pg_assert_same("Hello Bob,\n\nYour appointment is booked.\n\nAppointment: Haircut\nStaff member: Ann\nDate: 4/11/2026\nTime: 09:00 – 09:45 (UTC)\nPlace: High St 1\n\nChange or cancel your booking: https://example.com/m?b=5", $body);

	$bare = replace_variables(array('content' => $profile['body'], 'fields' => pg_booking_mail_fields(array('staff' => '', 'place' => '', 'manage_url' => '') + $values), 'format' => 'plain_text'));
	pg_assert_same("Hello Bob,\n\nYour appointment is booked.\n\nAppointment: Haircut\nDate: 4/11/2026\nTime: 09:00 – 09:45 (UTC)", $bare, 'no empty line for what the booking has not');
}

// Made once, for a template that places the widget, on a site without a
// profile of its own.
function test_design_template_booking_mail_is_made_once()
{
	$code = '<?php define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function lang($text) { return is_array($text) ? $text["string"] : $text; }'
		. 'function log_activity($text) { $GLOBALS["log"][] = $text; }'
		. 'function pg_booking_ready() { return $GLOBALS["ready"]; }'
		. 'function db_value($sql) { $GLOBALS["sql"][] = $sql; return $GLOBALS["saved"] ? "1" : null; }'
		. 'function db_item($sql) { return array("organization_name" => "Salon", "email_address" => "a@b.c"); }'
		. 'function pg_email_campaign_profile_save($id, $values, $user_id) { $GLOBALS["saved"][] = array($id, $values["action"], $user_id); return 4; }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/design_template_booking.php";'
		. '$saved = array(); $log = array(); $sql = array(); $ready = true; $user = array("id" => 7, "username" => "ann");'
		. '$with = array("name" => "Salon", "widgets" => array("b" => array("config" => array("regionType" => "booking")))); $without = array("name" => "Blog", "widgets" => array());'
		. '$count = function ($items) { return count($items); };'
		. '$out = array($count(pg_design_template_booking_mail_run($without, $user)), $count(pg_design_template_booking_mail_preview($with)), $count($saved));'
		. '$ready = false; $out[] = $count(pg_design_template_booking_mail_run($with, $user)); $ready = true;'
		. '$out[] = $count(pg_design_template_booking_mail_run($with, $user)); $out[] = $count(pg_design_template_booking_mail_run($with, $user)); $out[] = $count(pg_design_template_booking_mail_preview($with));'
		. 'echo json_encode(array($out, $saved, count($log), $sql[0]));';
	$file = tempnam(sys_get_temp_dir(), 'pgbk');
	file_put_contents($file, $code);
	$answer = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	pg_assert_same(array(0, 1, 0, 0, 1, 0, 0), $answer[0] ?? null, 'nothing without the widget or the tables; previewed, made, then never again');
	pg_assert_same(array(array(0, 'booking_confirmed', 7)), $answer[1] ?? null);
	pg_assert_same(1, $answer[2] ?? null, 'logged once');
	pg_assert_false(strpos($answer[3] ?? 'enabled', 'enabled') !== false, 'a profile the site switched off counts too');
}
