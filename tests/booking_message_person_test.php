<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name in a booking's built-in texts
 * (includes/fn/booking_messages.php, pg_booking_message_person()): two people
 * booked under one e-mail address or phone number are told apart, one person
 * written in two ways is not, and a text the site wrote stays as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_booking.php');

function test_booking_message_person_two_names()
{
	foreach (array(
		array('Ayşe Yılmaz', 'Ali Yılmaz'),
		array('Ayşe', 'Ali'),
		array('山田太郎', '山田花子'),
		array('Herr Müller', 'Frau Müller'),
	) as $names) {
		pg_assert_true(pg_booking_names_differ($names[0], $names[1]), implode(' / ', $names));
		pg_assert_true(pg_booking_names_differ($names[1], $names[0]), implode(' / ', $names) . ' turned');
	}
}

function test_booking_message_person_one_name_written_two_ways()
{
	foreach (array(
		array('Ali Veli', 'ali veli '),
		array('IŞIL İNCİ', 'ışıl inci'),
		array('Işıl İnci', 'isil inci'),
		array('Veli Ali', 'Ali Veli'),
		array('Ayşe', 'Ayşe Yılmaz'),
		array('Yılmaz', 'Ayşe Yılmaz'),
		array('A. Yılmaz', 'Ayşe Yılmaz'),
		array('Ayşe Nur Yılmaz', 'Ayşe Yılmaz'),
		array('Jörg Müller', 'Joerg Mueller'),
		array('', 'Ayşe Yılmaz'),
		array(' - ', 'Ayşe Yılmaz'),
		array(null, null),
	) as $names) {
		pg_assert_false(pg_booking_names_differ($names[0], $names[1]), implode(' / ', $names));
		pg_assert_false(pg_booking_names_differ($names[1], $names[0]), implode(' / ', $names) . ' turned');
	}
}

function test_booking_message_person_shared_address_or_number()
{
	$row = array('name' => ' Ayşe  Yılmaz', 'email' => 'Anne@example.com', 'phone' => '0532 111 22 33');
	$other = function ($name, $email, $phone) {
		return array('name' => $name, 'email' => $email, 'phone' => $phone);
	};

	pg_assert_same('', pg_booking_message_person_among($row, array()), 'no other booking');
	pg_assert_same('Ayşe Yılmaz', pg_booking_message_person_among($row, array($other('Ali Yılmaz', 'anne@example.com', ''))), 'one address');
	pg_assert_same('Ayşe Yılmaz', pg_booking_message_person_among($row, array($other('Ali Yılmaz', '', '+90 532 111 22 33'))), 'one number written another way');
	pg_assert_same('', pg_booking_message_person_among($row, array($other('ayşe yılmaz', 'anne@example.com', ''))), 'the same person');
	pg_assert_same('', pg_booking_message_person_among($row, array($other('', 'anne@example.com', ''))), 'a booking without a name');
	pg_assert_same('', pg_booking_message_person_among($row, array($other('Ali Yılmaz', 'baba@example.com', '0532 111 22 34'))), 'nothing shared');
	pg_assert_same('Ayşe Yılmaz', pg_booking_message_person_among($row, array($other('Ayşe', 'anne@example.com', ''), $other('Ali', 'anne@example.com', ''))), 'any of them');

	$bare = array('name' => 'Ayşe', 'email' => '', 'phone' => '');
	pg_assert_same('', pg_booking_message_person_among($bare, array($other('Ali', '', ''))), 'two empty addresses are not one');
	pg_assert_same('', pg_booking_message_person_among(array('name' => '') + $row, array($other('Ali', 'anne@example.com', ''))), 'no name to give');
}

// The name was typed on an open form, and the text goes to the number typed
// beside it.
function test_booking_message_person_text_holds_a_name_only()
{
	pg_assert_same("Seán O'Brien-Smith Jr", pg_booking_person_text(" Seán  O'Brien-Smith\nJr. "));
	pg_assert_same('Dr. Ayşe Yılmaz', pg_booking_person_text('Dr.Ayşe Yılmaz'));
	pg_assert_same('Win https evil. example a b', pg_booking_person_text('Win https://evil.example/a?b'), 'no address to follow');
	pg_assert_same('Call', pg_booking_person_text('Call 0532 111 22 33'), 'no number to call');
	pg_assert_same('name', pg_booking_person_text('^^name^^'), 'no field of a mail');
	pg_assert_same('Child 2', pg_booking_person_text('Child 2'));
	pg_assert_same('', pg_booking_person_text(' .- '));

	$long = pg_booking_person_text('Maria Fernanda Alejandra de los Santos Rodriguez Garcia');
	pg_assert_same('Maria Fernanda Alejandra de los Santos', $long, 'cut at a word');
	pg_assert_same(40, mb_strlen(pg_booking_person_text(str_repeat('ş', 90)), 'UTF-8'), 'one long word');
}

function test_booking_message_person_built_in_sms_only()
{
	$fields = array(
		'store' => 'Clinic', 'name' => 'Ayşe Yılmaz', 'service' => 'Checkup', 'date' => '4/11/2026', 'time' => '09:00', 'manage_url' => 'https://x.example/m',
		'built_in' => array('service' => pg_booking_service_for('Checkup', 'Ayşe Yılmaz')),
	);
	$alone = array('built_in' => array('service' => pg_booking_service_for('Checkup', ''))) + $fields;

	foreach (pg_booking_mail_actions() as $event) {
		$before = pg_sms_message_render(pg_sms_message_events()[$event]['text'], array_diff_key($fields, array('built_in' => 0)));

		pg_assert_contains('Checkup (Ayşe Yılmaz)', pg_sms_message_text($event, $fields, array()), $event);
		pg_assert_same($before, pg_sms_message_text($event, $alone, array()), $event . ' without a name to give');
		pg_assert_same('Come for Checkup.', pg_sms_message_text($event, $fields, array($event => array('text' => 'Come for ^^service^^.'))), $event . ' in the site\'s own words');
	}
}

function test_booking_message_person_built_in_subject_only()
{
	foreach (pg_lang_wordings('Your appointment is booked: {var:1}') as $wording) {
		$subject = str_replace('{var:1}', '^^booking_service^^, ^^booking_date^^', $wording);

		pg_assert_same(str_replace('{var:1}', '^^booking_service^^ (Ali), ^^booking_date^^', $wording), pg_booking_mail_subject($subject, 'Ali'), $wording);
		pg_assert_same($subject, pg_booking_mail_subject($subject, ''), $wording . ' alone');
	}

	pg_assert_same('See you: ^^booking_service^^', pg_booking_mail_subject('See you: ^^booking_service^^', 'Ali'), 'the site\'s own subject');

	$profile = pg_booking_mail_profile('booking_confirmed', 'Clinic', 'clinic@example.com');
	pg_assert_contains('(Ali)', pg_booking_mail_subject($profile['subject'], 'Ali'), 'the subject a site is given is the one known here');
	pg_assert_contains('^^booking_name^^', $profile['body'], 'the built-in mail greets the person');
}

// The entry stays the same one in the calendar: only its title says more.
function test_booking_message_person_calendar_title()
{
	$booking = array('id' => 42, 'start_at' => 1793343600, 'end_at' => 1793346300, 'status' => 'confirmed', 'created_at' => 1793000000, 'updated_at' => 1793000000, 'service_name' => 'Checkup', 'staff_name' => '');
	$context = array('host' => 'x.example', 'store' => 'Clinic');
	$plain = pg_booking_ics($booking, $context, 1793000100);
	$named = pg_booking_ics($booking, $context + array('person' => 'Ali Veli'), 1793000100);

	pg_assert_contains("SUMMARY:Checkup - Clinic\r\n", $plain);
	pg_assert_same(str_replace('Checkup - Clinic', 'Checkup (Ali Veli) - Clinic', $plain), $named);
}

// My Account lists a parent's bookings for two children: each names whose it
// is, and so does the page a booking is changed on.
function test_booking_message_person_in_the_members_list()
{
	$now = time();
	$row = function ($id, $name, $start) {
		return array('id' => $id, 'name' => $name, 'service_name' => 'Maths', 'staff_name' => 'Mert', 'start_at' => $start, 'end_at' => $start + 3600,
			'status' => 'confirmed', 'manage_token' => '', 'order_id' => 0, 'paid_at' => 0, 'hold_until' => 0, 'deposit' => 0);
	};
	$services = function ($rows) use ($now) {
		$view = pg_booking_customer_view_rows($rows, $now);

		return array_column(array_merge($view['upcoming'], $view['past']), 'service', 'id');
	};

	pg_assert_same(array(1 => 'Maths (Deniz Aksoy)', 2 => 'Maths (Ece Aksoy)', 3 => 'Maths (Deniz Aksoy)', 4 => 'Maths'),
		$services(array($row(1, 'Deniz Aksoy', $now + 86400), $row(2, 'Ece Aksoy', $now + 90000), $row(3, 'Deniz Aksoy', $now - 86400), $row(4, '', $now - 90000))), 'two children, the lessons past too');
	pg_assert_same(array(1 => 'Maths', 2 => 'Maths'), $services(array($row(1, 'Deniz Aksoy', $now + 86400), $row(2, 'deniz  aksoy', $now + 90000))), 'one person: as before');

	pg_assert_contains('pg_booking_message_person($bm_row)),', file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php'), 'the page that changes one');
}
