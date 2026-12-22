<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of a signature under an ERP document
 * (includes/erp/signatures.php): the hash of what a quote's signature binds,
 * the seal over the record and the two checks built on them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/signatures.php');

function erp_signature_test_quote()
{
	return array(
		'id' => 7,
		'full_number' => 'PGFT2026000000007',
		'account_id' => 3,
		'currency' => 'TRY',
		'valid_until' => '2026-10-12',
		'subtotal' => 10000,
		'discount_total' => 0,
		'tax_total' => 2000,
		'withholding_total' => 0,
		'grand_total' => 12000,
		'status' => 'open',
		'notes' => 'A note',
		'updated_at' => 1700000000,
		'line_data' => json_encode(array(array('line_no' => 1, 'description' => 'Çalışma', 'quantity' => 1, 'unit_price' => 10000, 'tax_rate' => 20, 'tax_total' => 2000, 'line_total' => 10000))),
	);
}

function erp_signature_test_record()
{
	$record = array(
		'doc_type' => 'quote',
		'doc_id' => 7,
		'file_id' => 41,
		'image_hash' => str_repeat('a', 64),
		'document_hash' => erp_signature_document_hash_quote(erp_signature_test_quote()),
		'signer_name' => 'Ayşe Yılmaz',
		'signed_at' => 1760000000,
		'ip_address' => '203.0.113.9',
		'user_agent' => 'Tablet',
		'user_id' => 1,
	);
	$record['seal'] = erp_signature_seal($record);

	return $record;
}

// The hash is a SHA-256 in hex and the same quote always hashes the same.
function test_erp_signature_document_hash_is_stable()
{
	$hash = erp_signature_document_hash_quote(erp_signature_test_quote());

	pg_assert_same(1, preg_match('/^[0-9a-f]{64}$/', $hash));
	pg_assert_same($hash, erp_signature_document_hash_quote(erp_signature_test_quote()));
}

// A line, a figure, the account, the date, the number or the notes changed:
// another hash.
function test_erp_signature_document_hash_follows_what_was_signed()
{
	$hash = erp_signature_document_hash_quote(erp_signature_test_quote());

	$changes = array(
		'grand_total' => 12001,
		'account_id' => 4,
		'valid_until' => '2026-10-13',
		'full_number' => 'PGFT2026000000008',
		'currency' => 'EUR',
		'notes' => 'Another note',
		'line_data' => json_encode(array(array('line_no' => 1, 'description' => 'Çalışma', 'quantity' => 2, 'unit_price' => 10000, 'tax_rate' => 20, 'tax_total' => 2000, 'line_total' => 10000))),
	);

	foreach ($changes as $column => $value) {
		$quote = erp_signature_test_quote();
		$quote[$column] = $value;
		pg_assert_true(erp_signature_document_hash_quote($quote) !== $hash, $column . ' changes the hash');
	}
}

// What the signature does not bind - status, the moment it was saved - leaves
// the hash alone, and so do a figure stored as a string and the line ends a
// browser posts for notes that came in through the API.
function test_erp_signature_document_hash_ignores_the_rest()
{
	$quote = erp_signature_test_quote();
	$quote['notes'] = "Pay in 30 days\nDelivery in a week";
	$hash = erp_signature_document_hash_quote($quote);
	$quote['status'] = 'accepted';
	$quote['notes'] = "Pay in 30 days\r\nDelivery in a week";
	$quote['updated_at'] = 1800000000;
	$quote['grand_total'] = '12000';

	pg_assert_same($hash, erp_signature_document_hash_quote($quote));
}

// A record as written verifies; any field changed afterwards does not.
function test_erp_signature_verify_detects_an_edited_record()
{
	$record = erp_signature_test_record();

	pg_assert_true(erp_signature_verify($record));

	foreach (array('doc_id' => 8, 'file_id' => 42, 'signer_name' => 'Someone else', 'signed_at' => 1760000001, 'document_hash' => str_repeat('b', 64), 'image_hash' => str_repeat('c', 64), 'ip_address' => '198.51.100.1', 'user_id' => 2) as $column => $value) {
		$edited = $record;
		$edited[$column] = $value;
		pg_assert_false(erp_signature_verify($edited), $column . ' breaks the seal');
	}
}

// No seal, no record: nothing verifies.
function test_erp_signature_verify_without_seal()
{
	$record = erp_signature_test_record();
	$record['seal'] = '';

	pg_assert_false(erp_signature_verify($record));
	pg_assert_false(erp_signature_verify(null));
}

// The document check: matches, differs, or cannot be answered.
function test_erp_signature_document_matches()
{
	$record = erp_signature_test_record();
	$quote = erp_signature_test_quote();

	pg_assert_same(true, erp_signature_document_matches($record, $quote));

	$quote['grand_total'] = 1;
	pg_assert_same(false, erp_signature_document_matches($record, $quote));

	$record['document_hash'] = '';
	pg_assert_same(null, erp_signature_document_matches($record, $quote));
	pg_assert_same(null, erp_signature_document_matches(null, $quote));
}

// The notes carry the terms and are printed on the quote: changed after the
// signature, the quote is no longer the one signed.
function test_erp_signature_document_matches_binds_the_notes()
{
	$record = erp_signature_test_record();

	foreach (array('Payment up front, no refund.', '', null) as $notes) {
		$quote = array_merge(erp_signature_test_quote(), array('notes' => $notes));
		pg_assert_same(false, erp_signature_document_matches($record, $quote), 'notes: ' . var_export($notes, true));
	}
}

// A signature kept before the notes were bound: its hash is pinned as it was
// written then, and keeps reading as unchanged. It cannot tell a change of the
// notes alone; a changed line it still tells.
function test_erp_signature_document_matches_reads_the_older_hash()
{
	$record = erp_signature_test_record();
	$record['document_hash'] = 'fbc26dc155fda4b86b6b917d73db0faf06a294506fa12372a85e391a2b340c64';
	$quote = erp_signature_test_quote();

	pg_assert_same($record['document_hash'], erp_signature_document_hash_quote_without_notes($quote), 'the older recipe is not changed');
	pg_assert_true(erp_signature_document_hash_quote($quote) !== $record['document_hash'], 'a new signature is not kept with it');
	pg_assert_same(true, erp_signature_document_matches($record, $quote), 'untouched');
	pg_assert_same(true, erp_signature_document_matches($record, array_merge($quote, array('notes' => 'Another note'))), 'notes changed');
}

function test_erp_signature_document_matches_tells_a_changed_line_under_both_hashes()
{
	$quote = erp_signature_test_quote();
	$changed = array_merge($quote, array('line_data' => str_replace('"quantity":1', '"quantity":2', $quote['line_data'])));

	pg_assert_true($changed['line_data'] !== $quote['line_data']);

	foreach (array(erp_signature_document_hash_quote($quote), erp_signature_document_hash_quote_without_notes($quote)) as $stored) {
		pg_assert_same(true, erp_signature_document_matches(array('document_hash' => $stored), $quote));
		pg_assert_same(false, erp_signature_document_matches(array('document_hash' => $stored), $changed));
	}
}

// The PDF, the quote screen and the API ask the one check with the quote
// itself; none compares a hash of its own.
function test_erp_signature_document_readers_ask_the_one_check()
{
	$readers = array(
		'/includes/erp/quotes.php' => 'erp_signature_document_block(\'quote\', (int) $quote[\'id\'], $quote)',
		'/edit_erp_quote.php' => 'erp_signature_document_matches($signature, $quote)',
		'/includes/erp/api_resources.php' => 'erp_signature_document_matches($signature, $quote) === false',
	);

	foreach ($readers as $file => $call) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . $file), $call) !== false, $file);
	}
}
