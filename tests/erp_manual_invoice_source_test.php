<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the side a typed invoice draft keeps when it was made from
 * another document (includes/erp/invoice_manual.php): a draft billed against
 * a purchase order stays a purchase, a late fee draft stays a sale.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/withholding.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');

// The body of one function in a source file, up to the next top-level function.
function erp_manual_invoice_source_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// A draft made from a purchase order is the supplier's bill for the goods
// ordered: as a sale it would charge the supplier, take the goods out of
// stock, and the order would never count them as received.
function test_erp_manual_invoice_source_purchase_order_draft_stays_a_purchase()
{
	$draft = array('id' => 9, 'direction' => 'purchase', 'purchase_order_id' => 4, 'late_fee_through' => null);

	pg_assert_same('', erp_invoice_source_direction_refusal($draft, 'purchase', 'PGFP2026000000004'));
	pg_assert_contains('PGFP2026000000004', erp_invoice_source_direction_refusal($draft, 'sales', 'PGFP2026000000004'));
	pg_assert_same('', erp_invoice_source_direction_refusal(array('purchase_order_id' => 0), 'sales'), 'no order, no refusal');
	pg_assert_same('', erp_invoice_source_direction_refusal(array(), 'sales'), 'a site without the column');
}

// A late fee draft charges the customer for paying late: as a purchase it
// would owe the customer the fee, and the days it names would count as
// charged for the next fee.
function test_erp_manual_invoice_source_late_fee_draft_stays_a_sale()
{
	$draft = array('id' => 9, 'direction' => 'sales', 'purchase_order_id' => 0, 'late_fee_through' => '2026-11-30');

	pg_assert_same('', erp_invoice_source_direction_refusal($draft, 'sales'));
	pg_assert_true(erp_invoice_source_direction_refusal($draft, 'purchase') !== '', 'refused as a purchase');
	pg_assert_same('', erp_invoice_source_direction_refusal(array('late_fee_through' => null), 'purchase'));
	pg_assert_same('', erp_invoice_source_direction_refusal(array('late_fee_through' => '0000-00-00'), 'purchase'));
}

// Asked on every save of a stored draft and again at issue, before a number
// is taken.
function test_erp_manual_invoice_source_refusal_is_asked_on_save_and_issue()
{
	$save = erp_manual_invoice_source_body('includes/erp/invoice_manual.php', 'erp_invoice_draft_save');
	$issue = erp_manual_invoice_source_body('includes/erp/invoice_manual.php', 'erp_invoice_issue');

	pg_assert_contains('erp_invoice_source_direction_check($existing', $save);
	pg_assert_contains('erp_invoice_source_direction_check($invoice', $issue);
	pg_assert_true(strpos($issue, 'erp_invoice_source_direction_check(') < strpos($issue, 'erp_next_number('), 'refused before a number is taken');
	pg_assert_contains('erp_invoice_source_direction_check($invoice',
		erp_manual_invoice_source_body('includes/erp/api_documents.php', 'erp_api_invoices_issue'), 'the API rehearsal asks it too');
}
