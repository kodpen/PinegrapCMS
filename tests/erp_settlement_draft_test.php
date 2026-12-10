<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a receipt named after a draft invoice (includes/erp/settlement.php,
 * erp_invoice_open_amount(), and includes/erp/cash.php,
 * erp_receipt_invoice_refusal()): a draft has no number and asks no money,
 * yet its whole total read as open, so Record a Receipt opened from a draft
 * allocated the money to it. Deleting the draft then left the allocation
 * pointing at nothing, holding the receipt's money.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A draft has nothing open; an issued invoice keeps its open amount.
function test_erp_settlement_draft_has_nothing_open()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

	pg_assert_same(0, erp_invoice_open_amount(array('id' => 0, 'doc_type' => 'invoice', 'status' => 'draft', 'grand_total' => 1000, 'paid_total' => 0)), 'a draft');
}

// The receipt refuses a draft in its own words, before the open amount.
function test_erp_settlement_receipt_refuses_a_draft()
{
	$cash = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

	$refusal = substr($cash, strpos($cash, 'function erp_receipt_invoice_refusal('));
	$refusal = substr($refusal, 0, strpos($refusal, 'erp_invoice_open_amount($invoice)'));
	pg_assert_contains("if ((string) \$invoice['status'] === 'draft') {", $refusal, 'erp_receipt_invoice_refusal() asks for a draft');
	pg_assert_contains("lang('A draft is not a document yet; issue it first.')", $refusal, 'and names it');
}
