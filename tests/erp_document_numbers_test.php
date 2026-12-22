<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for taking a document number (erp_next_number(),
 * includes/erp/numbering.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A locking read of a series row that is not there yet locks the gap it would
// go into, and two requests can both hold that gap: each then waits for the
// other to insert, and the database refuses one of them with a deadlock. So
// the row is opened first and only read, under its lock, afterwards.
function test_erp_next_number_opens_the_series_before_it_locks_it()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/numbering.php'));
	$from = strpos($source, 'function erp_next_number(');
	pg_assert_true($from !== false, 'the function is there');
	$body = substr($source, $from);

	$opened = strpos($body, 'INSERT INTO erp_document_series');
	$locked = strpos($body, 'FOR UPDATE");');

	pg_assert_true(($opened !== false) && ($locked !== false), 'the row is opened and locked');
	pg_assert_true($opened < $locked, 'opened before the first locking read');
	pg_assert_contains('ON DUPLICATE KEY UPDATE id = id', $body, 'a row that is there stays as it is');
	pg_assert_same(1, substr_count($body, 'FOR UPDATE");'), 'one locking read');
}

// A draft is filed under its own id, known only once the row is in. Inserted
// under one placeholder number that every draft shared, drafts saved at the
// same moment met on the documents' unique key and the database refused some
// of them with a deadlock.
function test_erp_drafts_saved_at_once_do_not_share_a_placeholder_number()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php'));
	$from = strpos($source, 'function erp_invoice_draft_save(');
	$body = substr($source, (int) $from, (int) strpos($source, "\n}\n", (int) $from) - (int) $from);

	pg_assert_true(strpos($body, 'INSERT INTO erp_invoices SET') !== false, 'the draft is inserted');
	pg_assert_true(preg_match('/\bnumber = 0,/', $body) === 0, 'not under a number every draft takes');
	pg_assert_contains('number = 2147483648 + FLOOR(RAND() * 2147483647),', $body, 'a random one above any id in use');
	pg_assert_contains("UPDATE erp_invoices SET number = '\" . \$invoice_id . \"'", $body, 'and its own id right after');
}
