<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account an invoice prints: a draft reads the account as it
 * stands, an issued invoice the copy taken with it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');

/** An invoice row as erp_invoice_document_data() reads it. */
function erp_draft_live_account_row($status, $kept, $live)
{
	return array('status' => $status, 'account_title' => $kept, 'live_title' => $live);
}

// Issuing takes the account as it reads then, so the draft shows that.
function test_draft_live_account_is_read_from_the_card()
{
	pg_assert_true(erp_invoice_reads_live_account(erp_draft_live_account_row('draft', 'Aoife', 'Aoife')));
}

// What was issued, cancelled later or not, never changes with the card.
function test_draft_live_account_issued_keeps_its_copy()
{
	pg_assert_same(false, erp_invoice_reads_live_account(erp_draft_live_account_row('issued', 'Aoife', 'Aoife')));
	pg_assert_same(false, erp_invoice_reads_live_account(erp_draft_live_account_row('cancelled', 'Aoife', 'Aoife')));
}

// No copy was taken: the card. No card is left: the copy.
function test_draft_live_account_falls_back_to_what_there_is()
{
	pg_assert_true(erp_invoice_reads_live_account(erp_draft_live_account_row('issued', '', 'Aoife')));
	pg_assert_same(false, erp_invoice_reads_live_account(erp_draft_live_account_row('draft', 'Aoife', null)));
}

// The document asks it.
function test_draft_live_account_is_asked_by_the_document()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/document.php');

	pg_assert_true(strpos($code, 'if (!erp_invoice_reads_live_account($invoice)) {') !== false);
}
