<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the "My Invoices" widget says of one document
 * (includes/erp/storefront.php, erp_storefront_document_figures()): a sales
 * invoice dated after today is still owed, so it reads Open with its amount,
 * not Paid. The aging scan stops at today and leaves such an invoice out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');

function erp_storefront_future_invoice_row($overrides = array())
{
	return $overrides + array(
		'id'               => 7,
		'doc_type'         => 'invoice',
		'issue_date'       => '2026-12-20',
		'grand_total'      => 12000,
		'grand_total_base' => 12000,
		'paid_total'       => 0,
	);
}

// Dated after today, nothing collected: open for its whole amount.
function test_erp_storefront_future_invoice_reads_open()
{
	$figures = erp_storefront_document_figures(erp_storefront_future_invoice_row(), null, '2026-12-15');

	pg_assert_same(12000, $figures['open'], 'the whole amount is owed');
	pg_assert_same(12000, $figures['open_base'], 'in the base currency too');
	pg_assert_same(0, $figures['days'], 'not late');
	pg_assert_same('open', $figures['state'], 'Open, not Paid');
}

// Part collected and part returned: what is left, Partially paid.
function test_erp_storefront_future_invoice_less_paid_and_returned()
{
	$figures = erp_storefront_document_figures(erp_storefront_future_invoice_row(array('paid_total' => 2000)), null, '2026-12-15', 4000);

	pg_assert_same(6000, $figures['open']);
	pg_assert_same('partial', $figures['state']);
}

// Paid in full ahead of its date: Paid.
function test_erp_storefront_future_invoice_paid_in_full()
{
	$figures = erp_storefront_document_figures(erp_storefront_future_invoice_row(array('paid_total' => 12000)), null, '2026-12-15');

	pg_assert_same(0, $figures['open']);
	pg_assert_same('paid', $figures['state']);
}

// A foreign invoice: the base figure is the open share of its base total.
function test_erp_storefront_future_invoice_open_base_by_share()
{
	$figures = erp_storefront_document_figures(erp_storefront_future_invoice_row(array('grand_total' => 10000, 'grand_total_base' => 350000, 'paid_total' => 2500)), null, '2026-12-15');

	pg_assert_same(7500, $figures['open']);
	pg_assert_same(262500, $figures['open_base']);
}

// Dated today or earlier and left out of the aging scan: nothing is owed.
function test_erp_storefront_past_invoice_without_aging_row_reads_paid()
{
	$figures = erp_storefront_document_figures(erp_storefront_future_invoice_row(array('issue_date' => '2026-12-15')), null, '2026-12-15');

	pg_assert_same(0, $figures['open']);
	pg_assert_same('paid', $figures['state']);
}

// The aging row, when there is one, gives the figures.
function test_erp_storefront_document_figures_from_aging_row()
{
	$aged = array('open' => 5000, 'open_base' => 5000, 'days' => 12);
	$figures = erp_storefront_document_figures(erp_storefront_future_invoice_row(array('issue_date' => '2026-11-01', 'paid_total' => 7000)), $aged, '2026-12-15');

	pg_assert_same(5000, $figures['open']);
	pg_assert_same(12, $figures['days']);
	pg_assert_same('overdue', $figures['state']);
}

// A return is a return whatever its date.
function test_erp_storefront_future_return_reads_return()
{
	$figures = erp_storefront_document_figures(erp_storefront_future_invoice_row(array('doc_type' => 'return')), null, '2026-12-15');

	pg_assert_same(0, $figures['open']);
	pg_assert_same('return', $figures['state']);
}
