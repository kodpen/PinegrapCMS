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
