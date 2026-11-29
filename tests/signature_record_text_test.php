<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts of a form signature record that come from outside and
 * the time stamp request (includes/fn/signature.php): the browser string is
 * stored as the seal reads it, the nonce is a valid DER integer, and the
 * stamp time is read from a real GeneralizedTime.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A browser string longer than the column is cut on a character, never in
// the middle of one: a half character is dropped by the database, and the
// stored text no longer seals to the value the seal was taken over.
function test_signature_record_text_cuts_on_a_character()
{
	$raw = str_repeat('a', 254) . 'ğğğ';
	$text = pg_signature_record_text($raw, 255);

	pg_assert_true(mb_check_encoding($text, 'UTF-8'), 'valid UTF-8');
	pg_assert_same(255, mb_strlen($text, 'UTF-8'));
	pg_assert_same(str_repeat('a', 254) . 'ğ', $text);
}

// Bytes that are not UTF-8 are replaced, so what is sealed is what the
// utf8mb4 column keeps.
function test_signature_record_text_replaces_bytes_that_are_not_utf8()
{
	$text = pg_signature_record_text("Mozilla/5.0 caf\xE9 app", 255);

	pg_assert_true(mb_check_encoding($text, 'UTF-8'), 'valid UTF-8');
	pg_assert_same(0, strpos($text, 'Mozilla/5.0 caf'));
	pg_assert_true(substr($text, -4) === ' app', 'the rest is kept');
}

// An ordinary browser string passes unchanged.
function test_signature_record_text_keeps_an_ordinary_string()
{
	$raw = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36';

	pg_assert_same($raw, pg_signature_record_text($raw, 255));
}

// The record's browser string and authority go through it.
function test_signature_store_reads_through_record_text()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/signature.php');

	pg_assert_contains("'user_agent' => pg_signature_record_text(", $source);
	pg_assert_contains("'authority' => pg_signature_record_text(", $source);
}

// A nonce whose first byte is zero is encoded without the padding: DER
// integers are minimal, and an authority that decodes strictly refuses a
// request with a padded one.
function test_signature_stamp_request_nonce_is_minimal()
{
	foreach (array("\x00\x12\x34\x56\x78\x9A\xBC\xDE", "\x00\x00\x7F\x01\x02\x03\x04\x05") as $nonce) {
		$request = pg_signature_stamp_request(str_repeat("\x11", 32), $nonce);

		$offset = 0;
		$outer = pg_signature_der_read($request, $offset);
		$inner = 0;
		pg_signature_der_read($outer['content'], $inner);   // version
		pg_signature_der_read($outer['content'], $inner);   // imprint
		$integer = pg_signature_der_read($outer['content'], $inner);

		pg_assert_same(0x02, $integer['tag']);
		pg_assert_true(
			!((strlen($integer['content']) > 1) && ($integer['content'][0] === "\x00") && !(ord($integer['content'][1]) & 0x80)),
			'no padding byte before a byte without its high bit');
		pg_assert_same(ltrim($nonce, "\x00"), ltrim($integer['content'], "\x00"));
	}
}

// A nonce with its high bit set still gets its zero byte, so it reads as
// positive.
function test_signature_stamp_request_nonce_stays_positive()
{
	$request = pg_signature_stamp_request(str_repeat("\x11", 32), "\x80\x01\x02\x03\x04\x05\x06\x07");

	pg_assert_true(strpos($request, "\x02\x09\x00\x80\x01\x02") !== false, 'zero byte before a high bit');
}

// The digest inside the token's message imprint is random bytes, and read
// as DER it can look like a GeneralizedTime. Only a value shaped like a
// time is taken; the search goes on to the real genTime after it.
function test_signature_find_time_passes_over_a_fake_time()
{
	$digest = "\x18\x03abc" . str_repeat("\x00", 27);
	$imprint = pg_signature_der_tlv(0x30, pg_signature_der_tlv(0x30, pg_signature_der_tlv(0x06, "\x60\x86\x48\x01\x65\x03\x04\x02\x01")) . pg_signature_der_tlv(0x04, $digest));
	$tst_info = pg_signature_der_tlv(0x30,
		pg_signature_der_tlv(0x02, "\x01")
		. pg_signature_der_tlv(0x06, "\x2A\x03")
		. $imprint
		. pg_signature_der_tlv(0x02, "\x05")
		. pg_signature_der_tlv(0x18, '20261129103000Z'));
	$token = pg_signature_der_tlv(0x30, pg_signature_der_tlv(0xA0, pg_signature_der_tlv(0x04, $tst_info)));

	pg_assert_same('20261129103000Z', pg_signature_der_find_time($token));
	pg_assert_same(gmmktime(10, 30, 0, 11, 29, 2026), pg_signature_parse_generalized_time(pg_signature_der_find_time($token)));
}
