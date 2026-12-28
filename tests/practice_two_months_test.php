<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a small practice hands from one part to the next: the
 * contact of a form a parent fills in for a second child, the messages of a
 * booking that is cancelled, moved or begun while they wait, a booking made
 * by phone without an e-mail address, and what an erasure leaves of it.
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
require_once(__DIR__ . '/helpers/php_run.php');

// Two children booked one after the other with their parent's address.
function test_practice_form_for_a_second_child_is_someone_else()
{
	pg_assert_true(pg_cf_first_name_is_someone_else('parent@example.com', 'Can', 'Elif'), 'another first name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'ELİF', 'Elif'), 'the same one, other case');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'Elif Nur', 'Elif'), 'a second name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'E.', 'Elif'), 'an initial');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', '', 'Elif'), 'a form without a first name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'Can', ''), 'a contact without one is filled in');
	pg_assert_false(pg_cf_first_name_is_someone_else('', 'Can', 'Elif'), 'a form that asks for no address');
	pg_assert_true(pg_cf_first_name_is_someone_else('', 'Can', 'Elif', true), 'a form whose address box was left empty');
	pg_assert_false(pg_cf_first_name_is_someone_else('', 'Elif', 'Elif', true), 'the same person leaving it empty');
	pg_assert_contains("pg_cf_form_asks_contact_email(\$fields, \$shown_when_hidden)", file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php'), 'custom_form.php says whether the form asks');
	pg_assert_true(pg_cf_form_asks_contact_email(array(array('id' => 4, 'contact_field' => 'email_address', 'office_use_only' => 0)), array()), 'an address box');
	pg_assert_false(pg_cf_form_asks_contact_email(array(array('id' => 4, 'contact_field' => 'email_address', 'office_use_only' => 0)), array(4 => true)), 'one a rule hid');
	pg_assert_false(pg_cf_form_asks_contact_email(array(array('id' => 4, 'contact_field' => 'email_address', 'office_use_only' => 1)), array()), 'one only staff see');
	pg_assert_false(pg_cf_form_asks_contact_email(array(array('id' => 4, 'contact_field' => 'first_name', 'office_use_only' => 0)), array()), 'none');
}

function test_practice_form_hands_the_first_name_over()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');

	pg_assert_contains("if (\$field['contact_field'] == 'first_name') {", $source);
	pg_assert_contains("(\$membership == 1) ? '' : \$connect_to_contact_first_name", $source, 'a membership stays with the account');
}

function test_practice_outdated_booking_messages()
{
	$standing = array('booking_confirmed', 'booking_reminder', 'booking_rescheduled');

	pg_assert_same(array('mail' => $standing, 'sms' => $standing), pg_booking_messages_outdated('cancelled'));
	pg_assert_same(array('mail' => array('booking_reminder'), 'sms' => $standing), pg_booking_messages_outdated('rescheduled'));

	foreach (array('created', 'confirmed', 'completed') as $event) {
		pg_assert_same(array('mail' => array(), 'sms' => array()), pg_booking_messages_outdated($event), $event);
	}
}

// What the withdrawal writes, with the database replaced.
function test_practice_waiting_messages_are_taken_back()
{
	$seen = pg_test_php_run(
		'function pg_email_retry_ready() { return true; }
		function pg_schema_has($table, $column = "") { return true; }
		function db_q($sql, $values) { $GLOBALS["seen"][] = array(preg_replace("/\s+/", " ", $sql), $values); return false; }
		class db { public static $con; }
		$seen = array();
		' . pg_test_function_source('pg_booking_messages_outdated') . '
		' . pg_test_function_source('pg_booking_messages_withdraw') . '
		pg_booking_messages_withdraw(6, "confirmed");
		$none = count($seen);
		pg_booking_messages_withdraw(6, "cancelled");
		echo json_encode(array($none, $seen));');

	if ($seen === null) {
		return;
	}

	pg_assert_same(0, $seen[0] ?? null, 'a confirmation takes nothing back');
	pg_assert_contains("(status IN ('ready', 'paused')) AND (action_item_id = ?)", $seen[1][0][0] ?? '', 'only what waits');
	pg_assert_contains('claimed_at > 0', $seen[1][0][0] ?? '', 'not one on its way');
	pg_assert_contains("(status = 'queued')", $seen[1][1][0] ?? '');

	$pattern = '/' . ($seen[1][1][1][0] ?? 'x') . '/';
	$row = array('id' => 6, 'start_at' => 1799830800, 'updated_at' => 1);

	pg_assert_same(1, preg_match($pattern, pg_booking_sms_reference($row, 'confirmed')));
	pg_assert_same(1, preg_match($pattern, pg_booking_sms_reference($row, 'reminder', 24)));
	pg_assert_same(1, preg_match($pattern, pg_booking_sms_reference($row, 'rescheduled')));
	pg_assert_same(0, preg_match($pattern, pg_booking_sms_reference($row, 'cancelled')), 'the cancellation itself goes');
	pg_assert_same(0, preg_match($pattern, pg_booking_sms_reference(array('id' => 66) + $row, 'confirmed')), 'another booking');
}

// A booking moved twice before the first mail went out: both would be written
// again to the present time at the send, and read the same.
function test_practice_second_move_sends_one_mail()
{
	$seen = pg_test_php_run(
		'function pg_email_retry_ready() { return true; }
		function db_q($sql, $values) { $GLOBALS["seen"][] = array(preg_replace("/\s+/", " ", $sql), $values); return false; }
		function db_items($sql) { $GLOBALS["read"] = preg_replace("/\s+/", " ", $sql); return $GLOBALS["rows"]; }
		class db { public static $con; }
		$seen = array();
		' . pg_test_function_source('pg_booking_moved_mail_waiting_sql') . '
		' . pg_test_function_source('pg_booking_moved_mails_older') . '
		' . pg_test_function_source('pg_booking_moved_mail_once') . '
		$rows = array(array("id" => 9, "email_campaign_profile_id" => 4), array("id" => 7, "email_campaign_profile_id" => 4), array("id" => 8, "email_campaign_profile_id" => 5));
		pg_booking_moved_mail_once(6);
		$rows = array(array("id" => 9, "email_campaign_profile_id" => 4));
		pg_booking_moved_mail_once(6);
		echo json_encode(array($seen, $read));');

	if ($seen === null) {
		return;
	}

	pg_assert_same(1, count($seen[0] ?? array()), 'one waiting mail of a profile stays as it is');
	pg_assert_contains('id IN (7)', $seen[0][0][0] ?? '', 'the older mail of the same profile');
	pg_assert_contains("status IN ('ready', 'paused')", $seen[1] ?? '', 'only what waits');
	pg_assert_contains('claimed_at > 0', $seen[0][0][0] ?? '', 'not one a run took meanwhile');
	pg_assert_contains("action_item_id = '6'", $seen[1] ?? '');

	pg_assert_same(array(3, 7), pg_booking_moved_mails_older(array(
		array('id' => 3, 'email_campaign_profile_id' => 4), array('id' => 12, 'email_campaign_profile_id' => 4),
		array('id' => 5, 'email_campaign_profile_id' => 6), array('id' => 7, 'email_campaign_profile_id' => 4))));
	pg_assert_same(array(), pg_booking_moved_mails_older(array()));

	$changed = pg_test_function_source('pg_booking_changed');
	pg_assert_true(strpos($changed, 'pg_booking_message_send($row, $event);') < strpos($changed, 'pg_booking_moved_mail_once($id);'), 'once the new mail is written');
}

function test_practice_messages_are_taken_back_before_the_new_one()
{
	$source = pg_test_function_source('pg_booking_changed');
	$withdraw = strpos($source, 'pg_booking_messages_withdraw($id, $event);');

	pg_assert_true(($withdraw !== false) && ($withdraw < strpos($source, 'if ($tell) {')), 'also when the customer is not told');
}

function test_practice_no_reminder_of_a_booking_that_began()
{
	$send = pg_test_function_source('pg_booking_message_write');
	pg_assert_contains("(\$event === 'reminder') ? (int) \$row['start_at'] : 0", $send, 'the text expires at the start');

	$queue = pg_test_function_source('pg_sms_message_queue');
	pg_assert_contains('min((int) $until, time() + 2 * 86400)', $queue);

	$hold = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
	pg_assert_contains("action IN ('calendar_event_reserved', 'booking_reminder')", $hold, 'the e-mail is closed by the job');
	pg_assert_contains('return pg_email_campaign_close_begun_booking($campaign, $now, $log_user);', $hold);
}

function test_practice_phone_numbers_compare_by_digits()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');

	pg_assert_true(pg_booking_phone_same('0555 555 55 55', '+90 (555) 555-55-55'));
	pg_assert_true(pg_booking_phone_same('020 7946 0123', '020-7946-0123'));
	pg_assert_false(pg_booking_phone_same('0555 555 55 55', '0555 555 55 56'));
	pg_assert_false(pg_booking_phone_same('', ''), 'no number is nobody\'s');
	pg_assert_false(pg_booking_phone_same('112', '112'), 'too short to be a person\'s');
}

function test_practice_booking_by_phone_finds_its_person()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');

	$contact = array('first_name' => 'Fatma', 'last_name' => 'Telefon', 'company' => '', 'mobile_phone' => '0555 555 55 55', 'home_phone' => null, 'business_phone' => '');
	$booking = array('name' => 'FATMA TELEFON', 'email' => '', 'phone' => '+905555555555');

	pg_assert_true(pg_booking_phone_fit($booking, $contact) > 0);
	pg_assert_same(0, pg_booking_phone_fit(array('name' => 'Ali Telefon') + $booking, $contact), 'one of the family');
	pg_assert_same(0, pg_booking_phone_fit(array('name' => 'Fatma') + $booking, $contact), 'a first name alone is not enough');
	pg_assert_same(0, pg_booking_phone_fit(array('phone' => '0544 000 00 00') + $booking, $contact), 'another number');
	pg_assert_same(0, pg_booking_phone_fit(array('email' => 'x@example.com') + $booking, $contact), 'an address says whose it is');
}

function test_practice_booking_by_phone_is_read_everywhere()
{
	$tables = pg_privacy_erase_tables();

	pg_assert_same('booking_ids', $tables['bookings']['find']['id'] ?? '');
	pg_assert_same('booking_sms_ids', $tables['sms_outbox']['find']['id'] ?? '');

	$export = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
	pg_assert_contains("_pg_privacy_export_in('bookings.id', \$erase_scope['booking_ids'])", $export);
	pg_assert_contains("_pg_privacy_export_in('id', \$erase_scope['booking_sms_ids'])", $export);

	// A patient who books by phone is no passive contact.
	$found = false;

	foreach (pg_privacy_rule_activity_checks(array('booking_ids' => array(9))) as $check) {
		$found = $found || (($check[0] === 'bookings') && ($check[2] !== ''));
	}

	pg_assert_true($found, 'the passive contacts rule');
	pg_assert_contains('pg_booking_phone_contact_id($booking)', pg_test_function_source('pg_booking_agenda_contact_id'));
}

// The text of an automatic e-mail is its one recipient's.
function test_practice_erasure_empties_the_persons_automatic_mail()
{
	$source = pg_test_function_source('_pg_privacy_erase_apply_email_recipients');

	pg_assert_contains("body = ''", $source);
	pg_assert_contains("(type = 'automatic')", $source, 'a bulk campaign keeps its text');
	pg_assert_contains('NOT EXISTS (SELECT 1 FROM email_recipients', $source, 'not one that still has a recipient');
	pg_assert_true(strpos($source, '_pg_privacy_erase_write(') < strpos($source, 'UPDATE email_campaigns'), 'after the recipients went');
}
