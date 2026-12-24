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

function test_practice_form_for_a_second_child_is_someone_else()
{
	pg_assert_true(pg_cf_first_name_is_someone_else('parent@example.com', 'Can', 'Elif'), 'another first name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'ELİF', 'Elif'), 'the same one, other case');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'Elif Nur', 'Elif'), 'a second name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'E.', 'Elif'), 'an initial');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', '', 'Elif'), 'a form without a first name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'Can', ''), 'a contact without one is filled in');
	pg_assert_false(pg_cf_first_name_is_someone_else('', 'Can', 'Elif'), 'a form that asks for no address');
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

function test_practice_messages_are_taken_back_before_the_new_one()
{
	$source = pg_test_function_source('pg_booking_changed');
	$withdraw = strpos($source, 'pg_booking_messages_withdraw($id, $event);');

	pg_assert_true(($withdraw !== false) && ($withdraw < strpos($source, 'if ($tell) {')), 'also when the customer is not told');
}

function test_practice_no_reminder_of_a_booking_that_began()
{
	$send = pg_test_function_source('pg_booking_message_send');
	pg_assert_contains("(\$event === 'reminder') ? (int) \$row['start_at'] : 0", $send, 'the text expires at the start');

	$queue = pg_test_function_source('pg_sms_message_queue');
	pg_assert_contains('min((int) $until, time() + 2 * 86400)', $queue);

	$hold = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
	pg_assert_contains("action IN ('calendar_event_reserved', 'booking_reminder')", $hold, 'the e-mail is closed by the job');
	pg_assert_contains('return pg_email_campaign_close_begun_booking($campaign, $now, $log_user);', $hold);
}
