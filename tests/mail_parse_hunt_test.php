<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of the incoming mail parser (includes/fn/mail_parse.php)
 * met with real-world mail: an encoded display name holding a comma,
 * format=flowed plain text, a forwarded mail attached without a name, the
 * charset labels Outlook writes for Korean and Chinese, and HTML that names
 * its charset only in a meta tag, and a byte order mark before the body.
 * Every fixture is inline.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');

// "=?utf-8?Q?Doe,_John?=" (a comma some mailers leave unencoded) split the
// address at the comma: the sender's name read "_John?=".
function test_mail_parse_hunt_encoded_name_with_comma()
{
	$mail = pg_mail_parse("From: =?utf-8?Q?Doe,_John?= <john@example.com>\nTo: =?utf-8?Q?Sat=C4=B1=C5=9F,_Ekip?= <team@example.com>, other@example.com\n\nhi");

	pg_assert_same(array('email' => 'john@example.com', 'name' => 'Doe, John'), $mail['from']);
	pg_assert_same(2, count($mail['to']));
	pg_assert_same("Sat\xC4\xB1\xC5\x9F, Ekip", $mail['to'][0]['name']);
	pg_assert_same('other@example.com', $mail['to'][1]['email']);

	$group = pg_mail_address_list('=?utf-8?B?VGVhbTogQSwgQg==?= <a@example.com>');
	pg_assert_same('Team: A, B', $group[0]['name'], 'a base64 word stays one token too');
}

// Thunderbird and Apple Mail send plain text as format=flowed: every
// paragraph showed broken at about 72 characters.
function test_mail_parse_hunt_format_flowed()
{
	$raw = "Content-Type: text/plain; charset=utf-8; format=flowed\n\n"
		. "This is a long \nparagraph that \nwraps.\n\n> Quoted text \n> goes on.\n>> Deeper \n>> one.\n \nFrom stuffed\n-- \nSignature";
	$mail = pg_mail_parse($raw);

	pg_assert_same("This is a long paragraph that wraps.\n\n> Quoted text goes on.\n>> Deeper one.\n\nFrom stuffed\n-- \nSignature", $mail['text']);

	$delsp = pg_mail_parse("Content-Type: text/plain; format=\"Flowed\"; delsp=yes\n\nTele \nphone\n");
	pg_assert_same('Telephone', $delsp['text'], 'delsp=yes drops the soft break space');

	$fixed = pg_mail_parse("Content-Type: text/plain\n\nLine one \nline two");
	pg_assert_same("Line one \nline two", $fixed['text'], 'fixed text keeps its lines');

	pg_assert_same("a b\n-- \nsig", pg_mail_unflow("a \nb \n-- \nsig"), 'the signature separator ends a paragraph');
}

// Outlook and Apple Mail attach a forwarded mail as message/rfc822 without
// a name: the ingest refused it as nameless (or, inline, dropped it).
function test_mail_parse_hunt_forwarded_mail_named()
{
	$raw = "Content-Type: multipart/mixed; boundary=b\n\n--b\nContent-Type: text/plain\n\nSee below\n"
		. "--b\nContent-Type: message/rfc822\nContent-Disposition: inline\n\nSubject: =?utf-8?Q?Fatura_g=C3=BCncel_v1.2?=\nFrom: a@example.com\n\nbody\n"
		. "--b\nContent-Type: message/rfc822\n\nFrom: a@example.com\n\nno subject\n"
		. "--b\nContent-Type: message/rfc822\n\nSubject: Fwd: index.html\n\nx\n"
		. "--b\nContent-Type: message/rfc822; name=\"kept.eml\"\n\nSubject: other\n\nx\n--b--\n";
	$mail = pg_mail_parse($raw);

	pg_assert_same("Fatura g\xC3\xBCncel v1 2.eml", $mail['attachments'][0]['filename']);
	pg_assert_same('message.eml', $mail['attachments'][1]['filename']);
	pg_assert_same('Fwd_ index html.eml', $mail['attachments'][2]['filename'], 'no dot of the subject names a type');
	pg_assert_same('kept.eml', $mail['attachments'][3]['filename']);
	pg_assert_same('See below', $mail['text']);
}

// Outlook labels Korean mail ks_c_5601-1987 and many Chinese mailers
// gb2312 with GBK characters; neither label was known, so the text fell
// back on windows-1254 and showed Turkish letters.
function test_mail_parse_hunt_wider_charset_labels()
{
	if (!function_exists('mb_convert_encoding') && !function_exists('iconv')) {
		return;
	}

	// "안녕" in Windows-949.
	pg_assert_same("\xEC\x95\x88\xEB\x85\x95", pg_mail_charset_to_utf8("\xBE\xC8\xB3\xE7", 'ks_c_5601-1987'));
	pg_assert_same("\xEC\x95\x88\xEB\x85\x95", pg_mail_header_decode('=?ks_c_5601-1987?B?vsiz5w==?='));
	// "你好" in GB2312, and GBK's "镕" (0xE946) under the gb2312 label.
	pg_assert_same("\xE4\xBD\xA0\xE5\xA5\xBD", pg_mail_charset_to_utf8("\xC4\xE3\xBA\xC3", 'x-gbk'));
	pg_assert_same("\xE9\x95\x95", pg_mail_charset_to_utf8("\xE9\x46", 'gb2312'));
	pg_assert_same("caf\xC3\xA9", pg_mail_charset_to_utf8("caf\xC3\xA9", 'unicode-1-1-utf-8'));
}

// HTML sent without a charset parameter that names it in a meta tag was
// read as windows-1254.
function test_mail_parse_hunt_html_meta_charset()
{
	if (!function_exists('mb_convert_encoding') && !function_exists('iconv')) {
		return;
	}

	$mail = pg_mail_parse("Content-Type: text/html\n\n<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=windows-1251\"></head><body>\xCF\xF0\xE8</body></html>");
	pg_assert_true(strpos($mail['html'], "\xD0\x9F\xD1\x80\xD0\xB8") !== false, 'Cyrillic read by the meta tag');

	$short = pg_mail_parse("Content-Type: text/html\n\n<meta charset='koi8-r'><p>\xF0\xD2\xC9</p>");
	pg_assert_true(strpos($short['html'], "\xD0\x9F\xD1\x80\xD0\xB8") !== false);

	$labelled = pg_mail_parse("Content-Type: text/html; charset=iso-8859-9\n\n<meta charset=\"windows-1251\">\xFE");
	pg_assert_true(strpos($labelled['html'], "\xC5\x9F") !== false, 'the part\'s own charset parameter wins');

	$utf8 = pg_mail_parse("Content-Type: text/html\n\n<meta charset=\"utf-8\">\xFE");
	pg_assert_true(strpos($utf8['html'], "\xC5\x9F") !== false, 'a meta UTF-8 does not turn Windows bytes into U+FFFD');
}

// A body saved by an editor with a UTF-8 byte order mark kept the mark as
// the text's first character: an invisible U+FEFF in the card, the search
// and the first line, and "ï»¿" where the body was read as a single-byte
// charset.
function test_mail_parse_hunt_byte_order_mark_dropped()
{
	$bom = "\xEF\xBB\xBF";

	$plain = pg_mail_parse("From: a@example.com\nContent-Type: text/plain; charset=utf-8\n\n" . $bom . "Merhaba d\xC3\xBCnya");
	pg_assert_same("Merhaba d\xC3\xBCnya", $plain['text'], 'plain text labelled UTF-8');

	$html = pg_mail_parse("From: a@example.com\nContent-Type: text/html; charset=utf-8\n\n" . $bom . '<p>Hi</p>');
	pg_assert_same('<p>Hi</p>', $html['html'], 'HTML labelled UTF-8');

	// The mark names UTF-8 whatever the label says, as browsers read it.
	$labelled = pg_mail_parse("From: a@example.com\nContent-Type: text/plain; charset=windows-1254\n\n" . $bom . "G\xC3\xBCle g\xC3\xBCle");
	pg_assert_same("G\xC3\xBCle g\xC3\xBCle", $labelled['text'], 'a UTF-8 mark under a single-byte label');

	$unlabelled = pg_mail_parse("From: a@example.com\n\n" . $bom . "Hi \xFF");
	pg_assert_same("Hi \xEF\xBF\xBD", $unlabelled['text'], 'no label: read as UTF-8, a broken byte replaced');

	$meta = pg_mail_parse("From: a@example.com\nContent-Type: text/html\n\n" . $bom . "<meta charset=\"windows-1254\"><p>\xC3\xBC</p>");
	pg_assert_same("<meta charset=\"windows-1254\"><p>\xC3\xBC</p>", $meta['html'], 'the mark wins over a meta charset');

	$two = pg_mail_parse("From: a@example.com\nContent-Type: multipart/mixed; boundary=b\n\n--b\nContent-Type: text/plain; charset=utf-8\n\n"
		. $bom . "One\n--b\nContent-Type: text/plain; charset=utf-8\n\n" . $bom . "Two\n--b--\n");
	pg_assert_same("One\n\nTwo", $two['text'], 'each part loses its own mark');

	if (function_exists('mb_convert_encoding') || function_exists('iconv')) {
		$utf16 = pg_mail_parse("From: a@example.com\nContent-Type: text/plain; charset=utf-16le\nContent-Transfer-Encoding: base64\n\n"
			. base64_encode("\xFF\xFEH\x00i\x00"));
		pg_assert_same('Hi', $utf16['text'], 'a UTF-16 mark left by the conversion');
	}

	$inner = pg_mail_parse("From: a@example.com\nContent-Type: text/plain; charset=utf-8\n\nA" . $bom . 'B');
	pg_assert_same('A' . $bom . 'B', $inner['text'], 'only a leading mark is dropped');
}
