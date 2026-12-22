<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the signature evidence receipt prints the signing time in the
 * form it went into the time stamp's digest (pg_signature_stamp_time_line()
 * in includes/fn/signature.php). The digest is SHA-256 of the document
 * fingerprint, the drawing's fingerprint and the signing time as Unix
 * seconds; the receipt printed only a local date without its zone, so a
 * third party could not rebuild the digest the authority vouched for.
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

// The line names the exact number that was hashed.
function test_signature_stamp_time_line_names_the_hashed_number()
{
	$signed_at = 1764590422;
	$line = pg_signature_stamp_time_line($signed_at);

	pg_assert_contains('1764590422', $line);
	pg_assert_same(
		pg_signature_stamp_digest('a', 'b', $signed_at),
		hash('sha256', "a\nb\n" . '1764590422'));
}

// The receipt's stamped digest row carries the line.
function test_signature_receipt_prints_the_signing_time_line()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signature.php');
	$start = strpos($source, 'function pg_signature_receipt_html(');
	$end = strpos($source, "\nfunction ", $start + 10);

	pg_assert_contains("pg_signature_stamp_time_line(\$record['signed_at'])", substr($source, $start, $end - $start));
}
