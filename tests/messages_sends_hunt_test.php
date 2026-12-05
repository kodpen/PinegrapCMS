<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Communication › Sends (includes/fn/messages_sends.php): the faults a read
 * of the list and its figures found, each held here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php';

// An automatic campaign whose only recipient opted out loses the recipient
// row and is marked complete; its row read "Queued · On the next run" for
// ever, since every recipient column was NULL and the state fell to its
// ELSE.
function test_messages_sends_hunt_automatic_without_recipient_is_not_queued()
{
	$sql = pg_messages_sends_branch_sql('automatic', pg_messages_sends_filters(array()), array('id' => 4, 'role' => 2), 1700000000);
	$complete = strpos($sql['sql'], "WHEN c.status = 'complete' THEN 'completed'");
	$else = strpos($sql['sql'], "ELSE 'queued'");

	pg_assert_true($complete !== false, 'a complete campaign with no recipient reads Completed');
	pg_assert_true(($complete !== false) && ($complete < $else), 'before the queued fallback');
	pg_assert_true($complete > strpos($sql['sql'], "WHEN r.complete = 1 THEN 'sent'"), 'after the recipient\'s own outcome');
}

// An automatic campaign made to go out days later (a profile's delay) was
// listed as "Queued · On the next run": its next time read only the
// recipient's retry time, never the campaign's start time.
function test_messages_sends_hunt_automatic_waits_for_its_start_time()
{
	$sql = pg_messages_sends_branch_sql('automatic', pg_messages_sends_filters(array()), array('id' => 4, 'role' => 2), 1700000000);

	pg_assert_true(strpos($sql['sql'], 'UNIX_TIMESTAMP(c.start_time)') !== false, 'the start time is the next time while the send waits');
	pg_assert_true(strpos($sql['sql'], 'r.next_attempt_at') !== false, 'with the retry time kept');

	$row = pg_messages_sends_row(array(
		'sid' => pg_messages_sends_sid(9, 6), 'state' => 'queued', 'row_kind' => 'message', 'channel' => 'email', 'recipient' => 'a@example.com',
		'what' => 'Thanks', 'source' => 'profile', 'done' => 0, 'total' => 0, 'error' => '', 'attempts' => 0, 'next_at' => 1700000000 + 3 * 86400,
		'expires' => 0, 'at' => 1700000000,
	), 1700000000);

	pg_assert_true(strpos(json_encode($row['cells']['result']), 'On the next run') === false, 'a later start time is shown, not the next run');
}

// Deleting an SMS campaign removes the campaign and its group links only
// (pg_sms_campaigns_delete()): texts it has already queued stay in the SMS
// queue and are sent. The question said its recipients would be deleted.
function test_messages_sends_hunt_sms_campaign_delete_question_keeps_queued_texts()
{
	$sms = pg_messages_sends_delete_question(array('sid' => pg_messages_sends_sid(5, 5), 'row_kind' => 'campaign', 'state' => 'completed'));
	$email = pg_messages_sends_delete_question(array('sid' => pg_messages_sends_sid(5, 4), 'row_kind' => 'campaign', 'state' => 'completed'));

	pg_assert_true(strpos($sms, 'recipients will be deleted') === false, 'an SMS campaign does not promise its texts are deleted');
	pg_assert_true(strpos($sms, 'queue') !== false, 'it says what was queued stays');
	pg_assert_same('The campaign and its recipients will be deleted.', $email, 'an e-mail campaign deletes its recipients');
}

// A campaign recipient the send gate stopped (the address bounced or
// complained) is marked failed with no attempt (pg_email_campaign_suppressed_set());
// the e-mail queue lists the same case as Blocked, the campaign fold and
// the automatic row said Failed.
function test_messages_sends_hunt_suppressed_campaign_recipient_is_blocked()
{
	pg_assert_same('blocked', pg_messages_sends_campaign_recipient_state(array('complete' => 1, 'failed' => 1, 'attempts' => 0)), 'stopped by the gate');
	pg_assert_same('failed', pg_messages_sends_campaign_recipient_state(array('complete' => 1, 'failed' => 1, 'attempts' => 3)), 'given up after attempts');
	pg_assert_same('sent', pg_messages_sends_campaign_recipient_state(array('complete' => 1, 'failed' => 0, 'attempts' => 1)), 'sent');
	pg_assert_same('queued', pg_messages_sends_campaign_recipient_state(array('complete' => 0, 'failed' => 0, 'attempts' => 1)), 'waiting for a retry');

	$sql = pg_messages_sends_branch_sql('automatic', pg_messages_sends_filters(array('state' => 'blocked')), array('id' => 4, 'role' => 2), 1700000000);
	pg_assert_true(strpos($sql['sql'], "WHEN r.failed = 1 AND r.attempts = 0 THEN 'blocked'") !== false, 'an automatic send stopped by the gate reads Blocked');
}
