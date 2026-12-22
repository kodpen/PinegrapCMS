<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kept copies of ERP documents (includes/erp/archive.php):
 * when a copy is replaced, when it must not be, and what is served where none
 * can be kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

// The body of a function in a file under pinegrap/, up to its closing brace.
function erp_document_archive_test_body($file, $function)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$from = strpos($source, 'function ' . $function . '(');

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n}\n", $from);

	return substr($source, $from, (($to === false) ? strlen($source) : $to) - $from);
}

// The buyer completed on an invoice that has not gone to the provider: the
// PDF kept at issue carries the buyer as they were before.
function test_erp_archive_buyer_repair_replaces_the_kept_pdf()
{
	$body = erp_document_archive_test_body('includes/erp/edoc/service.php', 'erp_edoc_invoice_party_fix');
	$committed = strpos($body, 'erp_tx_commit(');
	$replaced = strpos($body, 'erp_archive_replace_invoice($invoice_id)');

	pg_assert_true($committed !== false, 'the repair is committed');
	pg_assert_true($replaced !== false, 'the kept PDF is replaced');
	pg_assert_true(($replaced !== false) && ($replaced > $committed), 'once the repair is written');
}

// Move to today: with two copies kept, letting go of the newest alone brought
// the older one back, and the invoice was handed out under its old date.
function test_erp_archive_move_to_today_lets_go_of_every_kept_pdf()
{
	pg_assert_contains('erp_archive_replace_invoice($invoice_id)', erp_document_archive_test_body('includes/erp/edoc/service.php', 'erp_edoc_invoice_redate'), 'the kept PDF is replaced');

	$body = erp_document_archive_test_body('includes/erp/archive.php', 'erp_archive_replace_invoice');
	pg_assert_contains("foreach ((array) db_items(\"SELECT id, name FROM files WHERE erp_doc_type = 'invoice'", $body, 'every kept row of the invoice');
	pg_assert_contains("erp_archive_defer('invoice'", $body, 'and a new copy is asked for');
}

// A copy moved to the object store that cannot be fetched right now is still
// the document: a rendering of today must not be kept in its place.
function test_erp_archive_unreachable_copy_is_not_replaced()
{
	$stored = array('id' => 5, 'storage' => 's3', 'storage_key' => 'files/5/erp-invoice-PGF1.pdf');

	pg_assert_true(erp_archive_copy_away($stored, ''), 'in the store, not fetched');
	pg_assert_same(false, erp_archive_copy_away($stored, '/tmp/copy.pdf'), 'fetched');
	pg_assert_same(false, erp_archive_copy_away(array('id' => 5, 'storage' => 'local', 'storage_key' => ''), ''), 'a local file that is gone is rendered again');
	pg_assert_same(false, erp_archive_copy_away(null, ''), 'nothing kept yet');

	$body = erp_document_archive_test_body('includes/erp/archive.php', 'erp_archive_store');
	$asked = strpos($body, 'erp_archive_copy_away(');
	pg_assert_true(($asked !== false) && ($asked < strpos($body, 'INSERT INTO files')), 'asked before a copy is written');
}

// The public address of an invoice whose copy cannot be kept or fetched.
function test_erp_archive_public_link_answers_without_a_kept_copy()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoice.php'));

	pg_assert_contains('erp_invoice_html((int) $invoice[\'id\'])', $source, 'drawn for the request');
	pg_assert_true(strpos($source, 'erp_archive_invoice(') < strpos($source, 'erp_invoice_html('), 'only once no kept copy is had');
}

// A file's id is all DELETE /files/{id} takes, and an ERP document has no
// folder, which staff may edit: the issued PDF went to the Recycle Bin.
function test_erp_archive_files_api_does_not_delete_a_kept_document()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php'));
	$body = substr($source, (int) strpos($source, 'function api_files_delete('));
	$asked = strpos($body, 'pg_files_include_erp_document(array($id))');

	pg_assert_true($asked !== false, 'asked by name');
	pg_assert_true(($asked !== false) && ($asked < strpos($body, 'api_dry_run_stop(')), 'before the rehearsal answers and anything is written');
}

// The API promises the file the panel downloads: the copy kept at issue, not
// a rendering of today, and nothing of the store's own for a purchase.
function test_erp_archive_api_answers_with_the_kept_document()
{
	$invoice = erp_document_archive_test_body('includes/erp/api_resources.php', 'erp_api_invoices_document');
	$waybill = erp_document_archive_test_body('includes/erp/api_resources.php', 'erp_api_waybills_document');

	pg_assert_contains("erp_archive_pdf('invoice', (int) \$row['id'], (string) \$row['status'])", $invoice, 'an invoice');
	pg_assert_contains("erp_archive_pdf('waybill', (int) \$row['id'], (string) \$row['status'])", $waybill, 'a delivery note');
	pg_assert_true(strpos($invoice, 'erp_invoice_html(') === false, 'never drawn by the endpoint itself');

	$gate = strpos($invoice, 'erp_archive_keeps_rendering(');
	pg_assert_true(($gate !== false) && ($gate < strpos($invoice, 'erp_archive_pdf(')), 'a purchase invoice is refused first');

	$body = erp_document_archive_test_body('includes/erp/archive.php', 'erp_archive_pdf');
	pg_assert_contains("(string) \$status !== 'cancelled'", $body, 'a cancelled document is drawn with its mark');
}
