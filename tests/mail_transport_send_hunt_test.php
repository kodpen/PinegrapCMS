<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on the sending side of the API mail transports
 * (includes/mail/, includes/fn/mail_transport.php): what each driver hands
 * its provider and how a refusal is counted. No provider is called.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array_keys(pg_mail_transports()) as $mail_transport_send_hunt_key) {
	pg_mail_transport_driver($mail_transport_send_hunt_key);
}

function mail_transport_send_hunt_message()
{
	return array(
		'from'        => 'shop@example.com',
		'from_name'   => 'Güral Mağazası',
		'to'          => array(array('ana@example.org', 'Ayşe Çelik'), array('bo@example.org', 'Bo')),
		'cc'          => array(array('cem@example.org', 'Cem Öz')),
		'bcc'         => array(array('audit@example.com', '')),
		'reply_to'    => array(),
		'subject'     => 'Sipariş 1001',
		'text'        => 'Teşekkürler.',
		'html'        => '',
		'headers'     => array(),
		'attachments' => array(),
		'type'        => 'system',
		'mime'        => "Subject: x\r\n\r\ny\r\n",
	);
}

/** The display name of an address whose name is RFC 2047 B encoded-words. */
function mail_transport_send_hunt_name($address)
{
	$name = preg_replace('/\s*<[^>]*>$/', '', $address);
	$name = preg_replace('/\?=\s+=\?/', '?==?', $name);

	return preg_replace_callback('/=\?UTF-8\?B\?([A-Za-z0-9+\/=]*)\?=/', function ($m) {
		return base64_decode($m[1]);
	}, $name);
}

function test_mail_transport_send_hunt_ses_addresses_are_seven_bit()
{
	$settings = array('values' => array('key_id' => 'AKIDEXAMPLE', 'region' => 'eu-central-1', 'configuration_set' => ''), 'secret' => 's', 'secret_stored' => true, 'enabled' => true);
	$body = json_decode(pg_mail_ses_request(mail_transport_send_hunt_message(), $settings, '20261210T120000Z')['body'], true);
	$addresses = array_merge(array($body['FromEmailAddress']), $body['Destination']['ToAddresses'], $body['Destination']['CcAddresses'], $body['Destination']['BccAddresses']);

	// SES takes 7-bit addresses only; a name beyond ASCII is an encoded-word.
	foreach ($addresses as $address) {
		pg_assert_same(1, preg_match('/^[\x20-\x7E]+$/', $address), $address);
	}

	pg_assert_same('Güral Mağazası', mail_transport_send_hunt_name($body['FromEmailAddress']));
	pg_assert_contains('<shop@example.com>', $body['FromEmailAddress']);
	pg_assert_same('Ayşe Çelik', mail_transport_send_hunt_name($body['Destination']['ToAddresses'][0]));
	pg_assert_same('"Bo" <bo@example.org>', $body['Destination']['ToAddresses'][1]);
	pg_assert_same('audit@example.com', $body['Destination']['BccAddresses'][0]);

	// A long name is cut into encoded-words of at most 75 characters, on
	// character boundaries.
	$long = str_repeat('Çağrı Öztürk ', 12);
	$encoded = pg_mail_ses_address('x@example.com', $long);

	foreach (preg_split('/\s+/', preg_replace('/\s*<[^>]*>$/', '', $encoded)) as $word) {
		pg_assert_true(strlen($word) <= 75, $word);
	}

	pg_assert_same(trim($long), mail_transport_send_hunt_name($encoded));
}

function test_mail_transport_send_hunt_message_id_reaches_the_service()
{
	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	$mail->isSMTP();
	$mail->setFrom('box@example.com');
	$mail->addAddress('ana@example.org');
	$mail->Subject = 'Re: Order [#T7]';
	$mail->Body = 'Answer';
	$mail->MessageID = '<pg.c7.abc@example.com>';
	$mail->addCustomHeader('In-Reply-To', '<x@example.org>');

	$message = pg_mail_transport_message($mail, 'system');

	// The Workspace answers by its own Message-ID; the service sends it.
	pg_assert_same('<pg.c7.abc@example.com>', $message['headers']['Message-ID']);
	pg_assert_same('<x@example.org>', $message['headers']['In-Reply-To']);

	$plain = new \PHPMailer\PHPMailer\PHPMailer(true);
	$plain->isSMTP();
	$plain->setFrom('shop@example.com');
	$plain->addAddress('ana@example.org');
	$plain->Subject = 'Order';
	$plain->Body = 'Plain';

	pg_assert_false(isset(pg_mail_transport_message($plain, 'system')['headers']['Message-ID']));
}

function test_mail_transport_send_hunt_payment_required_is_not_permanent()
{
	// 402: the account ran out of credit (Brevo); topping it up sends the
	// waiting messages, so the queue keeps them.
	pg_assert_false(pg_mail_transport_status_permanent(402));
	pg_assert_true(pg_mail_transport_status_permanent(400));
	pg_assert_true(pg_mail_transport_status_permanent(422));
	pg_assert_false(pg_mail_transport_status_permanent(429));
}

function test_mail_transport_send_hunt_subject_is_one_line()
{
	// A subject filled from a form's text area: SMTP sends it on one line
	// (PHPMailer's secureHeader()); the service gets the same.
	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	$mail->isSMTP();
	$mail->setFrom('shop@example.com');
	$mail->addAddress('ana@example.org');
	$mail->Subject = "Request from Ana\r\nSecond line\n";
	$mail->Body = 'Plain';

	pg_assert_same('Request from AnaSecond line', pg_mail_transport_message($mail, 'system')['subject']);
}
