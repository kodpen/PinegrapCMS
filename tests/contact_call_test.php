<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for calling a contact from the panel: the tel: address of a stored
 * number (includes/fn/pasted_address.php), the button in the phone boxes of
 * the contact form and the numbers of the Contacts list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

function test_contact_call_address()
{
	$numbers = array(
		'+90 532 000 00 00' => 'tel:+905320000000',
		'0532 000 00 00' => 'tel:05320000000',
		'(+90) 212-555-00-00' => 'tel:+902125550000',
		"\u{200E}0212 555 00 00\u{200E}" => 'tel:02125550000',
		'0212 555 00 00 ext. 12' => 'tel:02125550000',
		'0212 555 00 00 / 0532 000 00 00' => 'tel:02125550000',
		'112' => 'tel:112',
		'12' => '', '' => '', 'ask at the desk' => '',
	);

	foreach ($numbers as $number => $address) {
		pg_assert_same($address, pg_phone_call_address($number), (string) $number);
	}

	pg_assert_same('', pg_phone_call_address(array('0532')), 'not a text');
}

function test_contact_form_calls_a_stored_number()
{
	foreach (array('mobile_phone', 'business_phone', 'home_phone') as $name) {
		$html = pg_contact_form_text_field(array($name => '+90 532 000 00 00'), $name, 'Phone', 50, 'tel');

		pg_assert_contains('href="tel:+905320000000"', $html, $name);
		pg_assert_contains('name="' . $name . '" id="' . $name . '" maxlength="50" inputmode="tel" />', $html, $name . ' box');
	}

	pg_assert_false(strpos(pg_contact_form_text_field(array(), 'mobile_phone', 'Phone', 50, 'tel'), 'tel:'), 'no number yet');
	pg_assert_false(strpos(pg_contact_form_text_field(array('home_fax' => '0212 555 00 00'), 'home_fax', 'Fax', 50, 'tel'), 'tel:'), 'a fax is not called');
}

function test_contact_list_calls_a_number()
{
	pg_assert_same(pg_list_cell('<a class="pg-link-secondary" href="tel:05320000000">0532 000 00 00</a>'), pg_contact_list_phone_cell('0532 000 00 00'), 'a number is a link');
	pg_assert_same(pg_list_cell('at the desk'), pg_contact_list_phone_cell('at the desk'), 'other text is text');
}

// A screen that shows a customer's number beside an order gives it as a link
// to tap; a number was plain text there, to be typed again on a phone.
function test_order_screens_call_the_customer()
{
	pg_assert_same('<a class="pg-link-secondary" href="tel:+905320000000">+90 532 000 00 00</a>', pg_phone_call_link('+90 532 000 00 00'), 'a number');
	pg_assert_same('ask at the &lt;desk&gt;', pg_phone_call_link('ask at the <desk>'), 'other text is text');
	pg_assert_same('', pg_phone_call_link(null), 'no number');

	foreach (array(
		'view_order.php' => array("pg_order_view_kv(lang('Phone'), pg_phone_call_link(\$billing_phone_number))", "pg_phone_call_link(\$ship_tos[\$key]['phone_number'])"),
		'add_return.php' => array("pg_phone_call_link(\$order['billing_phone_number'])"),
		'edit_booking.php' => array("pg_phone_call_address(\$booking['phone'])"),
		'view_return.php' => array("'<div>' . pg_phone_call_link(\$order['billing_phone_number']) . '</div>'"),
		'edit_volunteer_programme.php' => array("\$line(lang('Phone'), pg_phone_call_link(\$vp_person['mobile_phone']))"),
		'includes/erp/drawer.php' => array("lang('Phone') => pg_phone_call_link(\$account['phone'])"),
	) as $screen => $calls) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);

		foreach ($calls as $call) {
			pg_assert_contains($call, $source, $screen);
		}
	}
}

// The bookings' list: the e-mail address and, under it, the number to call.
function test_booking_list_calls_the_customer()
{
	$row = array('id' => 4, 'status' => 'confirmed', 'staff_id' => 0, 'start_at' => 1750000000, 'name' => 'Ada', 'service_name' => 'Fitting', 'email' => 'ada@example.test', 'phone' => '0532 000 00 00');
	$link = '<a class="pg-link-secondary" href="tel:05320000000">0532 000 00 00</a>';

	pg_assert_contains('ada@example.test<br>' . $link, json_decode(json_encode(pg_booking_agenda_list_row($row, array()), JSON_UNESCAPED_SLASHES), true)['cells']['contact']['html'] ?? serialize(pg_booking_agenda_list_row($row, array())), 'under the e-mail address');
	pg_assert_contains($link, serialize(pg_booking_agenda_list_row(array('email' => '') + $row, array())), 'a number alone');
}

// "+49 (0)171 …": the zero in brackets is dialled inside the country only.
function test_contact_call_leaves_out_a_trunk_zero_in_brackets()
{
	foreach (array(
		'+49 (0)171 1234567' => 'tel:+491711234567',
		'+44(0)20 7946 0958' => 'tel:+442079460958',
		'0049 (0) 171 1234567' => 'tel:00491711234567',
		'(+31) (0)6 12345678' => 'tel:+31612345678',
		'+90 (0532) 111 22 33' => 'tel:+905321112233',
		// Not one of them: no country code, or the zero is the number's own.
		'(0)171 1234567' => 'tel:01711234567',
		'0532 111 22 33' => 'tel:05321112233',
		'+39 06 1234567' => 'tel:+39061234567',
		'+39 (06) 1234567' => 'tel:+39061234567',
		'+225 (07) 12 34 56 78' => 'tel:+2250712345678',
		'+90 (212) 555 00 00' => 'tel:+902125550000',
	) as $text => $call) {
		pg_assert_same($call, pg_phone_call_address($text), $text);
	}
}
