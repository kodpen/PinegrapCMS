<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a form signature's drawing is read where its bytes are
 * (pg_signature_image_matches() in includes/fn/signature.php): a drawing the
 * object store holds is checked through its copy, never called changed for
 * being absent from the file directory.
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

function _signature_image_storage_body()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signature.php');
	$start = strpos($source, 'function pg_signature_image_matches(');
	$end = strpos($source, "\nfunction ", $start + 10);

	return substr($source, $start, $end - $start);
}

// The move job sends a signature PNG to the object store and removes the
// local file; the check reads the bytes through pg_file_reader_path(), as the
// ERP signature does.
function test_signature_image_check_reads_a_stored_file()
{
	$body = _signature_image_storage_body();

	pg_assert_contains('pg_file_reader_path(', $body);
	pg_assert_false(strpos($body, "FILE_DIRECTORY_PATH . '/' . \$name") !== false, 'the drawing is not read from the file directory alone');
}

// A drawing whose bytes are on the disk still compares by its digest.
function test_signature_image_check_compares_the_digest()
{
	pg_assert_contains("hash_file('sha256', \$path)", _signature_image_storage_body());
}
