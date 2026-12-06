<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the mail transport webhook readers: reports
 * that put a bounce on an address that never bounced, and reports a
 * driver could not read at all. No request is served and no database is
 * used.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array_keys(pg_mail_transports()) as $mail_webhook_hunt_key) {
	pg_mail_transport_driver($mail_webhook_hunt_key);
}

function mail_webhook_hunt_mailgun_failed($reason)
{
	return json_encode(array('event-data' => array('event' => 'failed', 'id' => 'e1', 'severity' => 'permanent', 'reason' => $reason, 'recipient' => 'alice@example.com', 'message' => array('headers' => array('message-id' => 'm1')))));
}

function test_mail_webhook_hunt_mailgun_unsubscribed_is_no_bounce()
{
	// Mailgun refuses an address on its own unsubscribe list with a
	// permanent failure; the address works and must keep its order mail.
	$read = pg_mail_mailgun_webhook(mail_webhook_hunt_mailgun_failed('suppress-unsubscribe'), array());
	pg_assert_same('', $read[0]['kind'], 'an unsubscribed address is not a hard bounce');

	$read = pg_mail_mailgun_webhook(mail_webhook_hunt_mailgun_failed('suppress-bounce'), array());
	pg_assert_same('hard', $read[0]['kind'], 'an address that bounced before still is one');

	$read = pg_mail_mailgun_webhook(mail_webhook_hunt_mailgun_failed('bounce'), array());
	pg_assert_same('hard', $read[0]['kind']);
}

function test_mail_webhook_hunt_resend_named_recipient()
{
	// The driver sends "to" as '"Name" <address>' when the recipient has a
	// name, and the report gives "to" back as it was sent.
	$read = pg_mail_resend_webhook('{"type":"email.bounced","data":{"email_id":"x","to":["\"Jane Doe\" <Jane@Example.com>"],"bounce":{"type":"Permanent"}}}', array('svix-id' => 'msg_1'));
	pg_assert_same('Jane@Example.com', $read[0]['address'], 'the address inside the name form');
	pg_assert_same('record', pg_mail_webhook_decide($read[0])['action'], 'and the bounce is recorded');

	$read = pg_mail_resend_webhook('{"type":"email.bounced","data":{"email_id":"x","to":["plain@example.com"],"bounce":{"type":"Permanent"}}}', array('svix-id' => 'msg_2'));
	pg_assert_same('plain@example.com', $read[0]['address']);
}
