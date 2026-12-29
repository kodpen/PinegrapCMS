<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the TLS of SMTP connections (includes/fn/smtp_tls.php): the CA
 * store every route verifies against, why a certificate failed, the sibling
 * port tried, the sentences told, and the error's detail line cleaned.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/smtp_tls.php');

function smtp_tls_test_cert($names, $valid_to, $cn = '')
{
	$cert = array('subject' => array('CN' => ($cn !== '') ? $cn : (isset($names[0]) ? $names[0] : '')), 'validTo_time_t' => $valid_to, 'extensions' => array());

	if ($names) {
		$cert['extensions']['subjectAltName'] = implode(', ', array_map(function ($name) {
			return 'DNS:' . $name;
		}, $names));
	}

	return $cert;
}

function test_smtp_tls_reason_expired_other_name_issuer_fine()
{
	$now = gmmktime(12, 0, 0, 12, 2, 2026);
	$expired = gmmktime(0, 0, 0, 3, 1, 2026);
	$valid = gmmktime(0, 0, 0, 3, 1, 2027);

	$reason = pg_smtp_tls_reason(smtp_tls_test_cert(array('*.natrohost.com', 'natrohost.com'), $expired), 'mail.shop.test', false, $now);
	pg_assert_same('expired', $reason['state'], 'expired comes first');
	pg_assert_same('2026-03-01', $reason['expired_on']);
	pg_assert_same(array('*.natrohost.com', 'natrohost.com'), $reason['names'], 'and its names, since none covers the host');

	$reason = pg_smtp_tls_reason(smtp_tls_test_cert(array('mail.shop.test'), $expired), 'mail.shop.test', false, $now);
	pg_assert_same(array('state' => 'expired', 'expired_on' => '2026-03-01', 'valid_from' => '', 'names' => array()), $reason, 'expired, right name');

	$reason = pg_smtp_tls_reason(smtp_tls_test_cert(array('*.natrohost.com'), $valid), 'mail.shop.test', false, $now);
	pg_assert_same(array('state' => 'name', 'expired_on' => '', 'valid_from' => '', 'names' => array('*.natrohost.com')), $reason, 'issued for another name');

	$reason = pg_smtp_tls_reason(smtp_tls_test_cert(array('*.shop.test'), $valid), 'mail.shop.test', false, $now);
	pg_assert_same('issuer', $reason['state'], 'in date, right name, still failed: the issuer');

	pg_assert_same(array('state' => 'fine', 'expired_on' => '', 'valid_from' => '', 'names' => array()), pg_smtp_tls_reason(null, 'mail.shop.test', true, $now), 'verified');
	pg_assert_same('unknown', pg_smtp_tls_reason(null, 'mail.shop.test', false, $now)['state'], 'no certificate read');

	$reason = pg_smtp_tls_reason(smtp_tls_test_cert(array(), $valid, 'Mail.Shop.Test'), 'mail.shop.test', false, $now);
	pg_assert_same('issuer', $reason['state'], 'the common name when there is no subjectAltName');
}

function test_smtp_tls_name_covers_one_label_wildcards_only()
{
	pg_assert_true(pg_smtp_tls_name_covers('mail.shop.test', 'mail.shop.test'));
	pg_assert_true(pg_smtp_tls_name_covers('MAIL.shop.test.', '*.shop.test'));
	pg_assert_false(pg_smtp_tls_name_covers('a.mail.shop.test', '*.shop.test'), 'two labels');
	pg_assert_false(pg_smtp_tls_name_covers('shop.test', '*.shop.test'), 'no label');
	pg_assert_false(pg_smtp_tls_name_covers('mail.shop.test', '*.natrohost.com'));
	pg_assert_false(pg_smtp_tls_name_covers('10.0.0.1', '*.0.0.1'), 'no wildcard for an address');

	$cert = array('extensions' => array('subjectAltName' => 'DNS:a.test, IP Address:10.0.0.1, email:x@a.test'));
	pg_assert_same(array('a.test', '10.0.0.1'), pg_smtp_tls_cert_names($cert));
}

function test_smtp_tls_sibling_port_and_its_encryption()
{
	pg_assert_same(array('port' => 465, 'secure' => 'ssl'), pg_smtp_tls_sibling(587));
	pg_assert_same(array('port' => 465, 'secure' => 'ssl'), pg_smtp_tls_sibling('25'));
	pg_assert_same(array('port' => 587, 'secure' => 'tls'), pg_smtp_tls_sibling(465));
	pg_assert_same(null, pg_smtp_tls_sibling(2525));
	pg_assert_same('ssl', pg_smtp_tls_secure_of(465));
	pg_assert_same('tls', pg_smtp_tls_secure_of(587));
}

function test_smtp_tls_sentences()
{
	$expired = array('state' => 'expired', 'expired_on' => '2026-03-01', 'names' => array('*.natrohost.com'));
	$sentence = pg_smtp_tls_repaired_sentence('mail.shop.test', 587, $expired, 465);
	pg_assert_same('Port 587 of mail.shop.test failed: its certificate expired on 2026-03-01 and is issued for *.natrohost.com, not mail.shop.test. Port 465 verified, so the site now sends through port 465.', $sentence);

	$sentence = pg_smtp_tls_failed_sentence('mail.shop.test', 587, $expired, 465);
	pg_assert_contains('cannot be reached securely on port 587: its certificate expired on 2026-03-01', $sentence);
	pg_assert_contains('Port 465 did not verify either.', $sentence);
	pg_assert_contains('Ask the mail provider to renew', $sentence);

	$name = array('state' => 'name', 'expired_on' => '', 'names' => array('*.natrohost.com'));
	pg_assert_contains('issued for *.natrohost.com, not mail.shop.test', pg_smtp_tls_failed_sentence('mail.shop.test', 2525, $name, null));
	pg_assert_false(strpos(pg_smtp_tls_failed_sentence('mail.shop.test', 2525, $name, null), 'did not verify either') !== false, 'no sibling tried');
	pg_assert_contains('Enter the host name the certificate is issued for', pg_smtp_tls_failed_sentence('mail.shop.test', 2525, $name, null));

	$issuer = array('state' => 'issuer', 'expired_on' => '', 'names' => array());
	pg_assert_contains('Update the CA bundle', pg_smtp_tls_failed_sentence('mail.shop.test', 465, $issuer, 587));
	pg_assert_contains('could not be verified', pg_smtp_tls_failed_sentence('mail.shop.test', 465, array('state' => 'unknown', 'expired_on' => '', 'names' => array()), 587));
}

function test_smtp_tls_detail_line_printable()
{
	$labels = array('SMTP server error:', 'Detail:', 'SMTP code:');
	$raw = "SMTP Error: Could not connect to SMTP host. SMTP server error: Connection failed. Detail: \x16\x03\x01\x00\xa5\xff\xfe\x0b SMTP code: 421";

	pg_assert_same('SMTP Error: Could not connect to SMTP host. SMTP server error: Connection failed. SMTP code: 421', pg_mail_error_printable($raw, $labels), 'an all-bytes detail goes with its label');
	pg_assert_same('Bağlantı kurulamadı. Detail: zaman aşımı', pg_mail_error_printable("Bağlantı\r\n kurulamadı.\x00 Detail: zaman aşımı", $labels), 'UTF-8 kept');
	pg_assert_same('Failed. SMTP server error: QUIT command failed', pg_mail_error_printable("Failed. SMTP server error: QUIT command failed Detail: p9iV\xC5\x93S}q\xE8\x92\x9E\x17z\xC4\xB9 SMTP code: \x03", $labels),
		'TLS bytes that happen to hold valid letters go too');
	pg_assert_same('a b', pg_mail_error_printable("a\xC3 b\xEF\xBF\xBD", $labels), 'broken UTF-8 and the replacement mark dropped');
	pg_assert_same('Ends here.', pg_mail_error_printable("Ends here. Detail: \x01\x02", $labels));
}

function test_smtp_tls_store_passed_on_every_route()
{
	pg_assert_same(array('ssl' => array('verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false, 'cafile' => '/site/data/cacert.pem')),
		pg_smtp_tls_options('/site/data/cacert.pem'));
	pg_assert_same(array('ssl' => array('verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false)),
		pg_smtp_tls_options(''), 'the server\'s own store');

	// System on 587, campaign on 25, a mailbox on 465.
	foreach (array(587 => '', 25 => '', 465 => 'ssl') as $port => $secure) {
		$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
		$mail->isSMTP();
		$mail->Port = $port;
		pg_smtp_tls_prepare($mail, '/site/data/cacert.pem');
		pg_assert_same('/site/data/cacert.pem', $mail->SMTPOptions['ssl']['cafile'], 'port ' . $port);
		pg_assert_true($mail->SMTPOptions['ssl']['verify_peer'] && $mail->SMTPOptions['ssl']['verify_peer_name']);
		pg_assert_same($secure, $mail->SMTPSecure, 'port ' . $port);
	}

	// Each SMTP branch of email() names its route, and every named route is
	// readied with the chosen store.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');

	foreach (array('mailbox', 'system', 'campaign') as $route) {
		pg_assert_contains("\$smtp_route = '" . $route . "';", $source, $route);
	}

	pg_assert_contains("pg_smtp_tls_moved_port(\$mail->Host, \$mail->Port);\n            pg_smtp_tls_prepare(\$mail, \$smtp_cafile);", $source);
	pg_assert_contains('$smtp_cafile = function_exists(\'pg_ca_bundle_effective\') ? (string) pg_ca_bundle_effective() : \'\';', $source);
}

function test_smtp_tls_repair_leaves_other_failures_alone()
{
	pg_assert_false(pg_smtp_tls_failure_suspected('SMTP Error: Could not authenticate.'));
	pg_assert_true(pg_smtp_tls_failure_suspected('stream_socket_enable_crypto(): SSL operation failed with code 1. OpenSSL Error messages: error:0A000086:SSL routines::certificate verify failed'));
	pg_assert_true(pg_smtp_tls_failure_suspected('Peer certificate CN=`*.natrohost.com\' did not match expected CN=`mail.shop.test\''));

	pg_assert_true(pg_smtp_tls_failure_suspected('SMTP Error: Could not connect to SMTP host. Failed to connect to server', 'ssl', 'SMTP Error: Could not connect to SMTP host.'), 'implicit TLS says no more');
	pg_assert_false(pg_smtp_tls_failure_suspected('SMTP Error: Could not connect to SMTP host. Failed to connect to server', 'tls', 'SMTP Error: Could not connect to SMTP host.'), 'STARTTLS names the certificate');

	pg_assert_true(pg_smtp_tls_plain_host('mail.shop.test'));
	pg_assert_false(pg_smtp_tls_plain_host('tls://mail.shop.test'));
	pg_assert_false(pg_smtp_tls_plain_host('a.test;b.test'));
	pg_assert_false(pg_smtp_tls_plain_host('mail.shop.test:2525'));

	// A wrong password never opens a probe.
	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	$mail->Host = 'mail.shop.test';
	$mail->Port = 587;
	pg_assert_same(null, pg_smtp_tls_repair($mail, 'system', 0, 'SMTP Error: Could not authenticate.', ''));
}

function test_smtp_tls_moved_port_reused_in_the_same_request()
{
	// A batch (the campaign job, the mail queue) sends many messages in one
	// request whose constants still hold the failed port: after one repair
	// the rest go straight to the port that verified.
	pg_assert_same(587, pg_smtp_tls_moved_port('mail.batch.test', 587), 'nothing repaired yet');

	pg_smtp_tls_moved_port('mail.batch.test', 587, 465);
	pg_assert_same(465, pg_smtp_tls_moved_port('Mail.Batch.Test ', '587'), 'the same host and failed port');
	pg_assert_same(2525, pg_smtp_tls_moved_port('mail.batch.test', 2525), 'another port of the host');
	pg_assert_same(587, pg_smtp_tls_moved_port('mail.other.test', 587), 'another host');

	// email() applies it to every SMTP route before the connection is readied.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	pg_assert_contains("if (\$smtp_route !== '') {\n            \$mail->Port = pg_smtp_tls_moved_port(\$mail->Host, \$mail->Port);\n            pg_smtp_tls_prepare(\$mail, \$smtp_cafile);", $source);
}

function test_smtp_tls_failed_sentence_unreached_sibling()
{
	// A host that blocks outbound 465 never showed that port's certificate:
	// the sentence says it was not reached, not that it failed to verify.
	$expired = array('state' => 'expired', 'expired_on' => '2026-03-01', 'names' => array());
	$sentence = pg_smtp_tls_failed_sentence('mail.shop.test', 587, $expired, 465, false);
	pg_assert_contains('Port 465 could not be reached from this server.', $sentence);
	pg_assert_false(strpos($sentence, 'did not verify either') !== false, 'not told as a certificate failure');
	pg_assert_contains('Port 465 did not verify either.', pg_smtp_tls_failed_sentence('mail.shop.test', 587, $expired, 465, true));

	// pg_smtp_tls_repair() passes whether the sibling's probe reached it.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/smtp_tls.php');
	pg_assert_contains("(\$sibling !== null) ? \$sibling['port'] : null, (\$tried !== null) && \$tried['reached'],", $source);
}

function test_smtp_tls_reply_line_with_code_alone_ends_the_reply()
{
	// RFC 5321 4.2: the text after a reply code is optional, so "220" with
	// nothing after it is a whole last line; only "220-" continues.
	pg_assert_same('220', pg_smtp_tls_reply_end("220\r\n"));
	pg_assert_same('250', pg_smtp_tls_reply_end("250\n"));
	pg_assert_same('220', pg_smtp_tls_reply_end("220 2.0.0 Ready to start TLS\r\n"));
	pg_assert_same('', pg_smtp_tls_reply_end("250-mail.shop.test\r\n"));
	pg_assert_same(null, pg_smtp_tls_reply_end("\r\n"));
	pg_assert_same(null, pg_smtp_tls_reply_end("hello\r\n"));
	pg_assert_same(null, pg_smtp_tls_reply_end(false));
}

function test_smtp_tls_certificate_not_valid_yet_is_no_issuer_fault()
{
	// A certificate whose validity starts after "now" (a fresh one, with this
	// server's clock behind) fails verification: it is told as not valid
	// yet, never as an unknown issuer with advice to update the CA bundle.
	$now = gmmktime(12, 0, 0, 12, 2, 2026);
	$cert = smtp_tls_test_cert(array('mail.shop.test'), gmmktime(0, 0, 0, 3, 1, 2027));
	$cert['validFrom_time_t'] = gmmktime(0, 0, 0, 12, 4, 2026);

	$reason = pg_smtp_tls_reason($cert, 'mail.shop.test', false, $now);
	pg_assert_same('not_yet', $reason['state']);
	pg_assert_same('2026-12-04', $reason['valid_from']);

	$sentence = pg_smtp_tls_failed_sentence('mail.shop.test', 587, $reason, 465);
	pg_assert_contains('its certificate is not valid before 2026-12-04', $sentence);
	pg_assert_contains('Check the date and time of this server', $sentence);
	pg_assert_false(strpos($sentence, 'CA bundle') !== false, 'not told as an issuer fault');

	// Already valid: still an issuer fault.
	$cert['validFrom_time_t'] = gmmktime(0, 0, 0, 3, 1, 2026);
	pg_assert_same('issuer', pg_smtp_tls_reason($cert, 'mail.shop.test', false, $now)['state']);
}

function test_smtp_tls_failed_sentence_sibling_answered_without_tls()
{
	// The other port answered but offered no STARTTLS (or no SMTP greeting):
	// it was reached, so the sentence does not send the operator to a firewall.
	$expired = array('state' => 'expired', 'expired_on' => '2026-03-01', 'valid_from' => '', 'names' => array());
	$sentence = pg_smtp_tls_failed_sentence('mail.shop.test', 465, $expired, 587, false, true);
	pg_assert_contains('Port 587 answered but offers no secure connection.', $sentence);
	pg_assert_false(strpos($sentence, 'could not be reached') !== false, 'not told as unreachable');
	pg_assert_contains('Port 587 could not be reached from this server.', pg_smtp_tls_failed_sentence('mail.shop.test', 465, $expired, 587, false, false));

	// The handshake tells a connection apart from a TLS handshake reached,
	// and pg_smtp_tls_repair() passes both.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/smtp_tls.php');
	pg_assert_contains("'connected' => true", $source);
	pg_assert_contains("(\$tried !== null) && \$tried['reached'], (\$tried !== null) && \$tried['connected'])", $source);
}

function test_smtp_tls_port_failure_which_failures_count()
{
	$en = array(
		'connect_host'        => 'SMTP Error: Could not connect to SMTP host.',
		'smtp_connect_failed' => 'SMTP connect() failed.',
		'authenticate'        => 'SMTP Error: Could not authenticate.',
		'recipients_failed'   => 'SMTP Error: The following recipients failed: ',
		'data_not_accepted'   => 'SMTP Error: data not accepted.',
		'from_failed'         => 'The following From address failed: ',
	);

	// The connection itself failed: cannot connect, timed out, refused, or the
	// port does not speak its TLS mode (no greeting, no STARTTLS).
	pg_assert_true(pg_smtp_tls_port_failure('SMTP Error: Could not connect to SMTP host. Failed to connect to server', $en), 'cannot connect');
	pg_assert_true(pg_smtp_tls_port_failure('SMTP connect() failed. https://github.com/PHPMailer/PHPMailer/wiki/Troubleshooting', $en));
	pg_assert_true(pg_smtp_tls_port_failure('Connection failed. Error #2: stream_socket_client(): Unable to connect to mail.shop.test:587 (Connection timed out)', array()), 'timed out');
	pg_assert_true(pg_smtp_tls_port_failure('Connection failed. Error #2: Connection refused', array()), 'refused');
	pg_assert_true(pg_smtp_tls_port_failure('Network is unreachable', array()));
	pg_assert_true(pg_smtp_tls_port_failure('SMTP Hatası: SMTP sunucusuna bağlanılamadı.', array('connect_host' => 'SMTP Hatası: SMTP sunucusuna bağlanılamadı.')), 'in the language PHPMailer speaks');
	pg_assert_true(pg_smtp_tls_port_failure('SMTP Error: Could not connect to SMTP host.', array()), 'the English text without translations');

	// A refused sign-in or a refused message is no port failure.
	pg_assert_false(pg_smtp_tls_port_failure('SMTP Error: Could not authenticate.', $en), 'sign-in');
	pg_assert_false(pg_smtp_tls_port_failure('SMTP Error: The following recipients failed: a@shop.test: 550 No such user', $en), 'refused recipient');
	pg_assert_false(pg_smtp_tls_port_failure('SMTP Error: data not accepted. SMTP server error: DATA END command failed', $en), 'refused message');
	pg_assert_false(pg_smtp_tls_port_failure('The following From address failed: a@shop.test : MAIL FROM command failed', $en), 'refused sender');
	pg_assert_false(pg_smtp_tls_port_failure('SMTP Hatası: Oturum açılamadı. Connection timed out', array('authenticate' => 'SMTP Hatası: Oturum açılamadı.')), 'a translated sign-in failure wins');
	pg_assert_false(pg_smtp_tls_port_failure('', $en));

	// No probe for a refused sign-in, even on a port with a sibling.
	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	$mail->Host = 'mail.shop.test';
	$mail->Port = 465;
	pg_assert_same(null, pg_smtp_tls_repair($mail, 'system', 0, 'SMTP Error: Could not authenticate.', ''));
}

function test_smtp_tls_unanswered_sentences()
{
	pg_assert_same('Port 587 of mail.shop.test did not answer. Port 465 verified, so the site now sends through port 465.',
		pg_smtp_tls_unanswered_repaired_sentence('mail.shop.test', 587, 465));

	$sentence = pg_smtp_tls_unanswered_sentence('mail.shop.test', 587, 465, false);
	pg_assert_same('The mail server mail.shop.test did not answer on port 587 or on port 465. Outgoing mail ports may be closed on this server; ask the hosting provider to open them.', $sentence, 'both tried');

	$sentence = pg_smtp_tls_unanswered_sentence('mail.shop.test', 465, 587, true);
	pg_assert_contains('did not answer on port 465.', $sentence);
	pg_assert_contains('Port 587 answered, but its connection could not be verified.', $sentence, 'the sibling answered without verifying');
	pg_assert_false(strpos($sentence, 'may be closed') !== false, 'a port that answered is not closed');
}

// PHPMailer waits five minutes for a server that never takes the connection:
// the visitor whose request sends the mail waited with it.
function test_smtp_tls_waits_are_short()
{
	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	$mail->Port = 587;
	pg_smtp_tls_waits($mail, false);
	pg_assert_same(15, $mail->Timeout, 'the connection, in a request');
	pg_assert_same(60, $mail->getSMTPInstance()->Timelimit, 'each answer, in a request');

	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	pg_smtp_tls_waits($mail, true);
	pg_assert_same(15, $mail->Timeout, 'the connection, in a job');
	pg_assert_same(300, $mail->getSMTPInstance()->Timelimit, 'a job gives a slow server its time: a message taken late is not sent twice');

	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	$mail->Timeout = 5;
	pg_smtp_tls_waits($mail, false);
	pg_assert_same(5, $mail->Timeout, 'a shorter wait the caller chose stays');

	// Every SMTP route is readied with them.
	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	$mail->Port = 587;
	pg_smtp_tls_prepare($mail, '');
	pg_assert_same(15, $mail->Timeout, 'set where the connection is readied');
}

// A message a job can send later gives the connection ten seconds; once it
// stands, the server has its whole time for the message.
function test_smtp_tls_short_connection_keeps_the_message_wait()
{
	$mail = new class {
		public $Mailer = 'smtp';
		public $Timeout = 15;
		public $SMTPOptions = array();
		public $smtp;
		public $seen;
		public $answers = true;
		public function getSMTPInstance() { return $this->smtp; }
		public function getTranslations() { return array(); }
		public function smtpConnect($options) { $this->seen = array($this->Timeout, $this->smtp->Timelimit); return $this->answers; }
	};
	$mail->smtp = (object) array('Timelimit' => 60);

	pg_smtp_tls_connect_short($mail);
	pg_assert_same(array(10, 10), $mail->seen);
	pg_assert_same(60, $mail->smtp->Timelimit);

	$mail->answers = false;
	$failed = '';

	try {
		pg_smtp_tls_connect_short($mail);
	} catch (\Exception $e) {
		$failed = $e->getMessage();
	}

	pg_assert_true(pg_smtp_tls_port_failure($failed), 'told as a server that did not answer');
	pg_assert_same(60, $mail->smtp->Timelimit, 'also when it failed');

	$mail->Mailer = 'mail';
	$mail->seen = null;
	pg_smtp_tls_connect_short($mail);
	pg_assert_same(null, $mail->seen, 'nothing to connect to');
}

// A server that takes the connection and never greets ends the send within
// the answer's limit.
function test_smtp_tls_silent_server_gives_up()
{
	$server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

	if (!$server) {
		return;
	}

	$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
	$mail->isSMTP();
	$mail->Host = '127.0.0.1';
	$mail->Port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
	pg_smtp_tls_waits($mail, false);
	$mail->getSMTPInstance()->Timelimit = 1;

	$started = microtime(true);

	try {
		$mail->smtpConnect();
		$connected = true;
	} catch (\Exception $e) {
		$connected = false;
	}

	pg_assert_false($connected);
	pg_assert_true((microtime(true) - $started) < 5, 'it stopped at the limit set on the connection PHPMailer uses');
	fclose($server);
}
