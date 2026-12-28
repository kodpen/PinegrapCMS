<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The headers a message adds itself (List-Unsubscribe, In-Reply-To,
 * References) leave as plain addresses, whichever way it is sent: folded only
 * between two of them, never inside one and never as encoded words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A built message with these headers, as $way ('mail' or 'smtp') sends it.
function pg_test_header_message($way, array $headers, $dkim_key = '')
{
	$mail = new PgMailMessage(true);
	$mail->CharSet = 'UTF-8';
	$mail->Mailer = $way;
	$mail->Hostname = 'example.test';
	$mail->setFrom('shop@example.test', 'Shop');
	$mail->addAddress('reader@example.test');
	$mail->Subject = 'Hello';
	$mail->Body = 'Hi';

	foreach ($headers as $name => $value) {
		$mail->addCustomHeader($name, $value);
	}

	if ($dkim_key !== '') {
		$mail->DKIM_domain = 'example.test';
		$mail->DKIM_selector = 'pinegrap';
		$mail->DKIM_private_string = $dkim_key;
		$mail->DKIM_extraHeaders = array_keys($headers);
	}

	$mail->preSend();

	return $mail->getSentMIMEMessage();
}

// The header lines of a raw message, read back as a mail program does:
// name => array(lines as sent, value with the folds taken out).
function pg_test_header_read($raw)
{
	$head = preg_split('/\r?\n\r?\n/', $raw, 2)[0];
	$out = array();

	foreach (preg_split('/\r?\n(?![ \t])/', $head) as $field) {
		list($name, $value) = explode(':', $field, 2);
		$out[$name] = array(preg_split('/\r?\n/', $field), trim(preg_replace('/\r?\n(?=[ \t])/', '', $value)));
	}

	return $out;
}

// The addresses between angle brackets; an address with a blank or a break
// in it is none.
function pg_test_header_ids($value)
{
	preg_match_all('/<([^<>\s]+)>/', $value, $found);

	return $found[1];
}

function test_mail_header_list_unsubscribe_whole_both_ways()
{
	$long_host = implode('.', array(str_repeat('a', 60), str_repeat('b', 60), str_repeat('c', 60), 'example.test'));
	$cases = array(
		'short'       => array('a@s.test', 'https://s.test/p.php?id=1'),
		'long site'   => array('shop@example.test', 'https://' . $long_host . '/pinegrap/email_preferences.php?id=' . str_repeat('Z', 340) . '%3D&sig=' . str_repeat('f', 40) . '&unsubscribe=1'),
		'in a folder' => array('shop@example.test', 'https://example.test/shops/one/pinegrap/email_preferences.php?id=ZXJu%3D%3D&sig=c968&unsubscribe=1'),
		'long mailto' => array(str_repeat('q', 60) . '@' . $long_host, 'https://example.test/p.php?id=1'),
	);

	foreach (array('mail', 'smtp') as $way) {
		foreach ($cases as $case => $of) {
			$read = pg_test_header_read(pg_test_header_message($way, pg_mail_list_unsubscribe_headers($of[0], $of[1])));
			$label = $way . ', ' . $case;

			pg_assert_same(array('mailto:' . $of[0] . '?subject=unsubscribe', $of[1]), pg_test_header_ids($read['List-Unsubscribe'][1]), $label);
			pg_assert_false(strpos($read['List-Unsubscribe'][1], '=?'), $label . ': no encoded word');
			pg_assert_same('List-Unsubscribe=One-Click', $read['List-Unsubscribe-Post'][1], $label);

			foreach ($read['List-Unsubscribe'][0] as $line) {
				pg_assert_true((strlen($line) <= 998) && (trim($line) !== ''), $label . ': line length');
			}
		}
	}
}

// A site address or a reply address with letters outside ASCII is written in
// the form a header may hold, and stays the same address.
function test_mail_header_list_unsubscribe_is_ascii()
{
	$headers = pg_mail_list_unsubscribe_headers("info@m\u{00FC}ller.example", "https://m\u{00FC}ller.example/\u{00FC}r\u{00FC}n/my site/p.php?id=Z%3D&sig=1");

	pg_assert_same(1, preg_match('/^[\x20-\x7E]+$/D', $headers['List-Unsubscribe']), 'ASCII alone');
	pg_assert_contains('/%C3%BCr%C3%BCn/my%20site/p.php?id=Z%3D&sig=1>', $headers['List-Unsubscribe']);

	if (pg_email_idn_ready()) {
		pg_assert_contains('<mailto:info@xn--mller-kva.example?subject=unsubscribe>, <https://xn--mller-kva.example/', $headers['List-Unsubscribe']);
	}

	$read = pg_test_header_read(pg_test_header_message('mail', $headers));
	pg_assert_same($headers['List-Unsubscribe'], $read['List-Unsubscribe'][1], 'as given');
}

// What a mailto: address reads as its own marks is written encoded, and a
// line break or a bracket cannot end the address.
function test_mail_header_mailto_marks_encoded()
{
	pg_assert_contains('<mailto:a%3Fb%26c%25d%2Be@example.test?subject=unsubscribe>', pg_mail_list_unsubscribe_headers('a?b&c%d+e@example.test', 'https://example.test/u')['List-Unsubscribe']);
	pg_assert_contains('<mailto:a%0D%0ABcc%3Ax@example.test?', pg_mail_list_unsubscribe_headers("a\r\nBcc:x@example.test", 'https://example.test/u')['List-Unsubscribe']);
	pg_assert_same('<https://example.test/u>', pg_mail_list_unsubscribe_headers("a@example.test>\r\nBcc: x", 'https://example.test/u')['List-Unsubscribe'], 'no address, no mailto');
}

function test_mail_header_threading_whole_both_ways()
{
	$ids = array();

	for ($i = 0; $i < 40; $i++) {
		$ids[] = 'message-' . $i . '-' . str_repeat('a', 60) . '@mail.example.test';
	}

	$headers = pg_mail_thread_headers(array('In-Reply-To' => '<' . $ids[39] . '>', 'References' => '<' . implode('> <', $ids) . '>'));

	foreach (array('mail', 'smtp') as $way) {
		$read = pg_test_header_read(pg_test_header_message($way, $headers));

		pg_assert_same(array($ids[39]), pg_test_header_ids($read['In-Reply-To'][1]), $way . ': In-Reply-To');
		pg_assert_same($ids, pg_test_header_ids($read['References'][1]), $way . ': References');

		foreach ($read['References'][0] as $line) {
			pg_assert_true(strlen($line) <= 998, $way . ': line length');
		}
	}
}

// A line break that came with data never reaches a message, by the way a
// header is added or by the folding itself.
function test_mail_header_refuses_a_line_break()
{
	foreach (array("a\r\nBcc: x@example.test", "a\nBcc: x@example.test", "a\rBcc: x@example.test") as $value) {
		$refused = false;

		try {
			pg_test_header_message('mail', array('X-Test' => $value));
		} catch (\PHPMailer\PHPMailer\Exception $e) {
			$refused = true;
		}

		pg_assert_true($refused, 'refused when added');
		pg_assert_same('', pg_mail_header_fold('X-Test', $value, "\r\n"), 'refused by the folding');
	}

	pg_assert_same(array(), pg_mail_thread_headers(array('References' => "<a@example.test>\r\nBcc: x@example.test")));
	pg_assert_same('Hello Bcc: x@example.test', pg_mail_subject_line("Hello\r\nBcc: x@example.test"));

	// A name goes into From and To.
	$mail = new PgMailMessage(true);
	$mail->Mailer = 'mail';
	$mail->setFrom('shop@example.test', "Shop\r\nBcc: x@example.test");
	$mail->addAddress('reader@example.test', "Reader\r\nBcc: y@example.test");
	$mail->Subject = "Hello\r\nBcc: z@example.test";
	$mail->Body = 'Hi';
	$mail->preSend();
	pg_assert_same(0, preg_match('/^Bcc:/mi', $mail->getSentMIMEMessage()), 'no header of its own');
}

function test_mail_header_fold()
{
	pg_assert_same('X: a b', pg_mail_header_fold('X', 'a  b', "\r\n"), 'short: one line');
	pg_assert_same('X: ' . str_repeat('a', 70) . "\n " . str_repeat('b', 200) . "\n c", pg_mail_header_fold('X', str_repeat('a', 70) . ' ' . str_repeat('b', 200) . ' c', "\n"), 'at white space only');
	pg_assert_same(998, strlen(pg_mail_header_fold('X', str_repeat('a', 995), "\r\n")), 'the longest line');
	pg_assert_same('', pg_mail_header_fold('X', str_repeat('a', 996), "\r\n"), 'one longer has no lawful form');
	pg_assert_same('', pg_mail_header_fold('X', '', "\r\n"), 'nothing to write');
}

// Text that is not ASCII still leaves as encoded words, in a header added
// beside the folded ones.
function test_mail_header_other_text_still_encoded()
{
	$read = pg_test_header_read(pg_test_header_message('mail', array('X-Note' => "\u{00FC}r\u{00FC}n", 'X-Plain' => str_repeat('word ', 30) . 'end')));

	pg_assert_contains('=?', $read['X-Note'][1]);
	pg_assert_same(str_repeat('word ', 30) . 'end', $read['X-Plain'][1]);
	pg_assert_same('1.0', $read['MIME-Version'][1]);
}

// The signature a receiver works out again over the message as sent (RFC
// 6376, relaxed header canonicalisation) holds over the folded headers.
function test_mail_header_dkim_holds_over_the_fold()
{
	$pair = pg_dkim_key_pair('pinegrap', 'example.test');
	$private = $pair['private'];
	$public = $pair['public'];
	$headers = pg_mail_list_unsubscribe_headers('shop@example.test', 'https://example.test/pinegrap/email_preferences.php?id=ZXJu%3D%3D&sig=' . str_repeat('f', 40));

	foreach (array('mail', 'smtp') as $way) {
		$read = pg_test_header_read(pg_test_header_message($way, $headers, $private));
		$signature = $read['DKIM-Signature'][1];
		preg_match('/\bh=([^;]+);/', $signature, $signed);
		preg_match('/\bb=(.*)$/', $signature, $given);
		$text = '';

		foreach (explode(':', preg_replace('/\s+/', '', $signed[1])) as $name) {
			$text .= strtolower($name) . ':' . trim(preg_replace('/[ \t]+/', ' ', $read[$name][1])) . "\r\n";
		}

		$text .= 'dkim-signature:' . trim(preg_replace(array('/\bb=.*$/', '/[ \t]+/'), array('b=', ' '), $signature));

		pg_assert_contains('List-Unsubscribe:List-Unsubscribe-Post', $signed[1], $way . ': both are signed');
		pg_assert_true(count($read['List-Unsubscribe'][0]) > 1, $way . ': the header is folded');
		pg_assert_same(1, openssl_verify($text, base64_decode(preg_replace('/\s+/', '', $given[1])), $public, OPENSSL_ALGO_SHA256), $way . ': the signature holds');
	}
}

// email() is the one place a message is made, and it makes this kind.
function test_mail_header_email_builds_this_message()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');

	pg_assert_contains('$mail = new PgMailMessage(true);', $source);
	pg_assert_false(strpos($source, 'new PHPMailer('), 'no message past it');
}
