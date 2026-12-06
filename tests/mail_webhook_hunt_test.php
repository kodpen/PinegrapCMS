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

function test_mail_webhook_hunt_resend_bounce_of_many_recipients()
{
	// A Resend report names the message, not the recipient that bounced or
	// complained: with two addresses in "to" neither may be suppressed.
	$read = pg_mail_resend_webhook('{"type":"email.bounced","data":{"email_id":"x","to":["a@example.com","b@example.com"],"bounce":{"type":"Permanent"}}}', array('svix-id' => 'msg_3'));
	pg_assert_same(2, count($read));
	pg_assert_same('ignored', pg_mail_webhook_decide($read[0])['action'], 'the first address is not recorded');
	pg_assert_same('ignored', pg_mail_webhook_decide($read[1])['action'], 'nor the second');

	$read = pg_mail_resend_webhook('{"type":"email.complained","data":{"email_id":"x","to":["a@example.com","b@example.com"]}}', array('svix-id' => 'msg_4'));
	pg_assert_same('', $read[0]['kind'], 'a complaint cannot be placed either');

	$read = pg_mail_resend_webhook('{"type":"email.delivered","data":{"email_id":"x","to":["a@example.com","b@example.com"]}}', array('svix-id' => 'msg_5'));
	pg_assert_same('delivered', $read[1]['kind'], 'a delivery still counts');

	$read = pg_mail_resend_webhook('{"type":"email.bounced","data":{"email_id":"x","to":["a@example.com"],"bounce":{"type":"Permanent"}}}', array('svix-id' => 'msg_6'));
	pg_assert_same('hard', $read[0]['kind'], 'one recipient is placed');
}

function test_mail_webhook_hunt_ses_raw_message_delivery()
{
	// With "raw message delivery" on the subscription, SNS posts the SES
	// notification itself and names the message in its headers.
	$bounce = json_encode(array('notificationType' => 'Bounce', 'bounce' => array('bounceType' => 'Permanent', 'bouncedRecipients' => array(array('emailAddress' => 'jane@example.com'))), 'mail' => array('messageId' => 'm1')));
	$headers = array('x-amz-sns-message-type' => 'Notification', 'x-amz-sns-message-id' => 'sns-1');

	pg_assert_same(array(array('id' => 'ses:sns-1:jane@example.com', 'kind' => 'hard', 'address' => 'jane@example.com', 'message_id' => 'm1')), pg_mail_ses_webhook($bounce, $headers));

	$delivery = json_encode(array('eventType' => 'Delivery', 'delivery' => array('recipients' => array('a@example.com')), 'mail' => array('messageId' => 'm2')));
	$read = pg_mail_ses_webhook($delivery, $headers);
	pg_assert_same('delivered', $read[0]['kind']);

	pg_assert_same(false, pg_mail_ses_webhook('{"foo":1}', $headers), 'a body that is no SES notification is still refused');
	pg_assert_same(false, pg_mail_ses_webhook($bounce, array()), 'and so is a bare notification SNS did not name');
}
