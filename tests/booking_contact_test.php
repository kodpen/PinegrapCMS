<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a customer reaches the business about a booking
 * (includes/fn/booking_contact.php): which address and number are given, how
 * the page links them, what an e-mail and a text message say once the
 * cancellation window has closed, the reminders that come too late and the
 * rules a new site starts with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_manage.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');

function booking_contact_test_contact($changes = array())
{
	return $changes + array('name' => 'Riverside Clinic', 'email' => 'desk@example.com', 'phone' => '+44 (0)20 7946 0000', 'url' => 'https://example.com/');
}

function test_booking_contact_is_picked_in_order()
{
	$none = array('email' => '', 'phone' => '');
	$of = function ($settings, $reply, $site, $organization = 'Riverside Clinic', $title = 'Riverside') {
		return pg_booking_contact_of($settings, $reply, $site, $organization, $title, 'example.com', 'https://example.com/');
	};

	pg_assert_same('desk@example.com', $of(array('email' => 'desk@example.com') + $none, 'reply@example.com', 'site@example.com')['email'], 'the settings first');
	pg_assert_same('reply@example.com', $of($none, 'reply@example.com', 'site@example.com')['email'], 'the confirmation\'s reply address');
	pg_assert_same('site@example.com', $of($none, '', ' site@example.com ')['email'], 'the site\'s own');
	pg_assert_same('site@example.com', $of($none, 'no address', 'site@example.com')['email'], 'what is no address is passed over');
	pg_assert_same(array('Riverside', '', ''), array($of($none, '', '', ' ')['name'], $of($none, '', '')['email'], $of($none, '', '')['phone']), 'the site\'s title without an organization');
	pg_assert_same('example.com', $of($none, '', '', '', '')['name']);
	pg_assert_same('112', $of(array('phone' => '112') + $none, '', '')['phone']);
}

function test_booking_contact_typed_in_any_form()
{
	foreach (array('+90 (532) 111 22 33', '020 7946 0000', '(415) 555-0100 ext. 12', '03-1234-5678', '112') as $phone) {
		pg_assert_same(array('contact' => array('email' => '', 'phone' => $phone), 'errors' => array()), pg_booking_contact_posted('', $phone), $phone);
	}

	pg_assert_same(array('email', 'phone'), array_keys(pg_booking_contact_posted('desk@', 'call us')['errors']), 'refused, not dropped without a word');
	pg_assert_same(array('email' => 'a@example.com', 'phone' => ''), pg_booking_contact_posted(' a@example.com ', '')['contact']);
	pg_assert_same(array('email' => '', 'phone' => ''), pg_booking_contact_clean('x'), 'a damaged row');
	pg_assert_same('', pg_booking_contact_clean(array('email' => "a@example.com\r\nBcc: b@example.com"))['email']);
}

function test_booking_contact_on_the_page()
{
	$html = pg_booking_contact_html(booking_contact_test_contact(), 'Cut & colour', '25/12/2026');
	pg_assert_contains('Riverside Clinic', $html);
	pg_assert_contains('href="tel:+442079460000"', $html, 'the zero dialled inside the country only is left out');
	pg_assert_contains('+44 (0)20 7946 0000</bdi>', $html, 'shown as typed');
	pg_assert_contains('href="mailto:desk@example.com?subject=' . rawurlencode('Booking: Cut & colour, 25/12/2026') . '"', $html);
	pg_assert_contains('href="https://example.com/"', $html);

	$bare = pg_booking_contact_html(booking_contact_test_contact(array('email' => '', 'phone' => '')));
	pg_assert_true((strpos($bare, 'tel:') === false) && (strpos($bare, 'mailto:') === false));
	pg_assert_contains('Riverside Clinic', $bare, 'the name and the site stay');
	pg_assert_contains('href="https://example.com/"', $bare);

	pg_assert_contains('href="mailto:a%26b@example.com"', pg_booking_contact_html(booking_contact_test_contact(array('email' => 'a&b@example.com'))), 'no subject of its own');
	pg_assert_contains('&lt;b&gt;', pg_booking_contact_html(booking_contact_test_contact(array('name' => '<b>'))));

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_manage.php');
	pg_assert_same(1, substr_count($page, '. $bm_reach'), 'the closed window');
	pg_assert_same(1, substr_count($page, '? $bm_reach :'), 'and beside a paid deposit or an order that stays');
	pg_assert_same(2, substr_count($page, "'</p>' . \$bm_money") + substr_count($page, "'</div>' . \$bm_money"), 'said in the question and after the cancel');
	pg_assert_false(strpos($page, 'changed online. Please contact us.') !== false, 'never "contact us" alone');
}

function test_booking_change_closed()
{
	$row = array('status' => 'confirmed', 'start_at' => 1800000000, 'order_id' => 0, 'paid_at' => 0);
	$policy = array('cancel_hours' => 24, 'reschedule' => true);

	pg_assert_false(pg_booking_change_closed($row, $policy, 1800000000 - 86400), 'the last moment');
	pg_assert_true(pg_booking_change_closed($row, $policy, 1800000000 - 86399));
	pg_assert_true(pg_booking_change_closed(array('status' => 'requested') + $row, $policy, 1800000000 - 3600));
	pg_assert_false(pg_booking_change_closed(array('status' => 'cancelled') + $row, $policy, 1800000000 - 3600));
	pg_assert_false(pg_booking_change_closed($row, array('cancel_hours' => 0) + $policy, 1799999999), 'open until the start');
}

function test_booking_mail_gives_the_contact_once_closed()
{
	$contact = booking_contact_test_contact();

	foreach (array('en', 'tr') as $code) {
		$offer = pg_lang_wording('Change or cancel your booking', $code) . ': ^^booking_manage_url^^';
		$body = "Hello\n[[\n\n" . $offer . '||]]';

		pg_assert_same($body, pg_booking_mail_body($body, false, $contact), $code . ': open');

		$closed = pg_booking_mail_body($body, true, $contact);
		pg_assert_false(strpos($closed, $offer) !== false, $code . ': nothing is offered');
		pg_assert_contains(pg_lang_wording('Your booking', $code) . ': ^^booking_manage_url^^', $closed, $code . ': the link stays, for the details');
		pg_assert_contains(pg_lang_wording('This booking can no longer be changed online. To change or cancel it, get in touch with us.', $code), $closed, $code);
		pg_assert_contains('Riverside Clinic: +44 (0)20 7946 0000, desk@example.com||]]', $closed, $code);

		$sent = replace_variables(array('content' => $closed, 'fields' => pg_booking_mail_fields(array('manage_url' => 'https://example.com/m')), 'format' => 'plain_text'));
		pg_assert_contains('https://example.com/m', $sent);
		pg_assert_false((strpos($sent, '[[') !== false) || (strpos($sent, '||') !== false) || (strpos($sent, '^^') !== false), $code . ': filled whole');
	}

	$own = 'Move it here: ^^booking_manage_url^^';
	pg_assert_same($own, pg_booking_mail_body($own, true, $contact), 'a text the site wrote');

	$odd = pg_booking_mail_body('Change or cancel your booking: ^^booking_manage_url^^', true, booking_contact_test_contact(array('name' => 'A || B ]] ^^x^^')));
	pg_assert_false((strpos($odd, '||') !== false) || (strpos($odd, ']]') !== false) || (strpos($odd, '^^x') !== false));

	pg_assert_same('Riverside Clinic: https://example.com/', pg_booking_contact_line(booking_contact_test_contact(array('email' => '', 'phone' => ''))));
	pg_assert_same('Riverside Clinic: desk@example.com', pg_booking_message_values(array('start_at' => 1, 'end_at' => 2), array('contact' => booking_contact_test_contact(array('phone' => ''))))['contact']);
}

// The line replaced is the one the site's profiles are made with.
function test_booking_mail_line_is_the_templates()
{
	foreach (array('booking_confirmed', 'booking_reminder', 'booking_rescheduled') as $action) {
		$body = pg_booking_mail_profile($action, 'Clinic', 'a@example.com')['body'];
		pg_assert_true($body !== pg_booking_mail_body($body, true, booking_contact_test_contact()), $action);
	}
}

function test_booking_text_gives_one_way_once_closed()
{
	$contact = booking_contact_test_contact();

	pg_assert_same('https://x/m', pg_booking_sms_manage('https://x/m', false, $contact));
	pg_assert_same('https://x/m To change it: +44 (0)20 7946 0000', pg_booking_sms_manage('https://x/m', true, $contact), 'the number alone');
	pg_assert_same('https://x/m To change it: desk@example.com', pg_booking_sms_manage('https://x/m', true, array('phone' => '') + $contact));
	pg_assert_same('https://x/m', pg_booking_sms_manage('https://x/m', true, array('phone' => '', 'email' => '') + $contact));

	foreach (array('booking_confirmed', 'booking_reminder', 'booking_rescheduled', 'booking_cancelled') as $event) {
		pg_assert_true(in_array('contact', pg_sms_message_events()[$event]['fields'], true), $event);
	}
}

// Every door that writes a booking's e-mail asks the same two functions.
function test_booking_contact_every_mail_asks()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_again.php');

	foreach (array('pg_booking_message_write', 'pg_booking_link_again_send', 'pg_campaign_present_text') as $name) {
		pg_assert_contains('pg_booking_mail_body(', pg_test_function_source($name), $name);
	}

	pg_assert_contains("\$properties['body'](\$email_campaign_profile['body'])", pg_test_function_source('pg_auto_campaigns_write'));
}

function test_booking_reminders_late()
{
	pg_assert_same(array(24, 2), pg_booking_settings_reminders_late(array(48, 24, 2), 24), 'at the window and inside it');
	pg_assert_same(array(), pg_booking_settings_reminders_late(array(48, 2), 0), 'open until the start');
	pg_assert_same(array(), pg_booking_settings_reminders_late(array(), 24));
}

function test_booking_start_rules()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_booking.php');

	$start = pg_booking_settings_start_policy();

	pg_assert_same(array(array(48, 2), 24), array($start['reminder_hours'], $start['cancel_hours']), 'a new site');
	pg_assert_same($start, pg_booking_settings_policy_read(json_encode($start)), 'read back whole');
	pg_assert_same(array(24, 2), pg_booking_settings_policy_read('')['reminder_hours'], 'a site that runs without stored rules');
	pg_assert_contains("pg_config_text_claim('booking_policy', ''", pg_test_function_source('pg_booking_settings_start'), 'never over stored rules');
	pg_assert_contains('pg_booking_settings_start();', pg_test_function_source('pg_design_template_booking_run'));
	pg_assert_contains('pg_booking_settings_start();', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php'));
}
