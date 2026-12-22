<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an ERP signature cleans the browser string before it seals it
 * (erp_signature_store() in includes/erp/signatures.php). The seal is taken
 * over the text in PHP; the utf8mb4 column drops a byte that is not UTF-8
 * and everything after it (sql_mode is not strict), so the stored record no
 * longer matched its seal: the quote read "record changed" and its PDF
 * printed no signature, for a genuine signature.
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

function _erp_signature_record_text_body()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/signatures.php');
	$start = strpos($source, 'function erp_signature_store(');
	$end = strpos($source, "\nfunction ", $start + 10);

	return substr($source, $start, $end - $start);
}

// The browser string goes through the form signature's cleaner.
function test_erp_signature_cleans_the_browser_string()
{
	$body = _erp_signature_record_text_body();

	pg_assert_contains("pg_signature_record_text(\$_SERVER['HTTP_USER_AGENT'] ?? '', 255)", $body);
	pg_assert_false(strpos($body, "mb_substr((string) (\$_SERVER['HTTP_USER_AGENT']") !== false, 'no raw cut of the browser string');
}

// What the cleaner makes of a string that is not UTF-8 is what the column keeps.
function test_erp_signature_cleaned_text_is_utf8()
{
	$text = pg_signature_record_text("Agent\xC3(" . str_repeat('x', 300), 255);

	pg_assert_true(mb_check_encoding($text, 'UTF-8'), 'valid UTF-8');
	pg_assert_same(255, mb_strlen($text, 'UTF-8'));
}
