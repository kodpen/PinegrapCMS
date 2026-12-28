<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bounces of a site that sends with PHP's mail(): the return
 * path is the bounce mailbox's plain address, which the mail library hands
 * to the mail program, and the signed address stands in a header of the
 * message, by which the returned report is matched
 * (includes/fn/mail_bounces.php). No database.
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

const MAIL_NO_SMTP_TEST_KEY = 'test-signing-key';

// The signed address of a campaign message to this recipient.
function mail_no_smtp_test_signed($address, $mailbox = 'bounces@example.com')
{
	return pg_mail_bounce_return_path($mailbox, pg_mail_bounce_token('c4', $address, MAIL_NO_SMTP_TEST_KEY));
}

// Postfix's report as it comes back to the plain address, with this line
// among the returned message's headers.
function mail_no_smtp_test_report($line)
{
	$raw = (string) pg_test_read_source(dirname(__FILE__) . '/fixtures/mail_dsn/postfix.eml');
	$raw = str_replace('+{TOKEN}', '', $raw);

	return str_replace("Subject: Password reset\n", "Subject: Password reset\n" . $line, $raw);
}

// Whether PHPMailer passes this envelope sender to the mail program.
function mail_no_smtp_test_passed($sender)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/phpmailer/src/PHPMailer.php');

	$ask = Closure::bind(function ($sender) {
		return static::isShellSafe($sender);
	}, null, 'PHPMailer\\PHPMailer\\PHPMailer');

	return $ask($sender);
}

function test_mail_no_smtp_plain_return_path_and_signed_header()
{
	$signed = mail_no_smtp_test_signed('ann@example.org');
	$way = pg_mail_bounce_way('news@example.com', $signed, true);

	pg_assert_same(array('sender' => 'bounces@example.com', 'header' => '<' . $signed . '>'), $way);
	pg_assert_false(mail_no_smtp_test_passed($signed), 'the library keeps the signed address from the mail program');
	pg_assert_true(mail_no_smtp_test_passed($way['sender']), 'and passes the plain one');
	pg_assert_false(strpos($way['header'], 'ann'), 'the header does not name the customer');
}

// Over SMTP the envelope is the signed address and no header is added.
function test_mail_no_smtp_smtp_is_unchanged()
{
	$signed = mail_no_smtp_test_signed('ann@example.org');

	pg_assert_same(array('sender' => $signed, 'header' => ''), pg_mail_bounce_way('news@example.com', $signed, false));
	pg_assert_same(array('sender' => 'news@example.com', 'header' => ''), pg_mail_bounce_way('news@example.com', '', false));
}

// Where the report could not come back to the mailbox, the envelope stays.
function test_mail_no_smtp_envelope_kept()
{
	$kept = array('sender' => 'news@example.com', 'header' => '');

	pg_assert_same($kept, pg_mail_bounce_way('news@example.com', '', true), 'no mailbox reads bounces');
	pg_assert_same($kept, pg_mail_bounce_way('news@example.com', mail_no_smtp_test_signed('ann@example.org', 'bounces@example.net'), true), 'a mailbox of another domain');
	pg_assert_same($kept, pg_mail_bounce_way('news@example.com', mail_no_smtp_test_signed('ann@example.org', 'team+bounces@example.com'), true), 'a mailbox with a plus of its own');
	pg_assert_same(array('sender' => '', 'header' => ''), pg_mail_bounce_way('', mail_no_smtp_test_signed('ann@example.org'), true));
}

function test_mail_no_smtp_report_is_matched_by_the_header()
{
	$recipient = 'nobody@nowhere.example.org';
	$way = pg_mail_bounce_way('news@example.com', mail_no_smtp_test_signed($recipient), true);
	$dsn = pg_mail_parse_dsn(mail_no_smtp_test_report(pg_mail_bounce_header_name() . ': ' . $way['header'] . "\n"));
	$match = pg_mail_bounce_dsn_match($dsn, MAIL_NO_SMTP_TEST_KEY);

	pg_assert_same($recipient, $match['address']);
	pg_assert_same(array('type' => 'campaign', 'id' => 4), $match['ref']);
}

function test_mail_no_smtp_forged_or_missing_header_is_refused()
{
	$name = pg_mail_bounce_header_name();

	$none = pg_mail_parse_dsn(mail_no_smtp_test_report(''));
	pg_assert_same(array(), $none['tokens']);
	pg_assert_same(null, pg_mail_bounce_dsn_match($none, MAIL_NO_SMTP_TEST_KEY), 'no signed address');

	$forged = pg_mail_parse_dsn(mail_no_smtp_test_report($name . ": <bounces+c4.0123456789abcdef@example.com>\n"));
	pg_assert_same(1, count($forged['tokens']));
	pg_assert_same(null, pg_mail_bounce_dsn_match($forged, MAIL_NO_SMTP_TEST_KEY), 'a made-up signature');

	$other = pg_mail_parse_dsn(mail_no_smtp_test_report($name . ': <' . mail_no_smtp_test_signed('ann@example.org') . ">\n"));
	pg_assert_same(null, pg_mail_bounce_dsn_match($other, MAIL_NO_SMTP_TEST_KEY), 'signed for another recipient');
}

// email() asks for the way with the transport it chose, for every message
// with a bounce_ref (campaigns and queued mail).
function test_mail_no_smtp_wiring()
{
	$mail = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');

	pg_assert_contains("pg_mail_bounce_return_path_for((string) \$properties['bounce_ref'], \$to), \$mail->Mailer === 'mail')", $mail);
	pg_assert_contains("\$mail->addCustomHeader(pg_mail_bounce_header_name(), \$bounce_way['header']);", $mail);
}
