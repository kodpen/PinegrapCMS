<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of the invoice typed in by hand
 * (includes/erp/invoice_manual.php): the e-document buyer check at issue
 * read the account copy saved with the draft instead of the card the issue
 * copies.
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
function erp_manual_invoice_hunt_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// A draft saved before the card was completed carries an empty copy of the
// account; the check at issue drops the copy so the card is read, the card
// the issue then copies onto the document.
function test_erp_manual_invoice_hunt_issue_party_row_drops_the_copy()
{
	$row = erp_invoice_issue_party_row(array(
		'id' => 7,
		'account_id' => 12,
		'direction' => 'sales',
		'doc_type' => 'invoice',
		'is_internet_sale' => 1,
		'carrier_title' => 'Carrier',
		'account_title' => 'Old title',
		'account_tax_number' => '',
		'account_tax_office' => '',
		'account_address' => '',
		'account_district' => '',
		'account_city' => '',
		'account_state' => '',
		'account_postcode' => '',
		'account_country_code' => 'TR',
		'account_email' => '',
	));

	pg_assert_same('', $row['account_title'], 'the copy is dropped');
	pg_assert_same('', $row['account_city']);
	pg_assert_same(12, $row['account_id'], 'the account stays');
	pg_assert_same('sales', $row['direction']);
	pg_assert_same(1, $row['is_internet_sale'], 'the document fields stay');
	pg_assert_same('Carrier', $row['carrier_title']);
}

// Both the issue and the API's rehearsal of it ask the card, not the copy.
function test_erp_manual_invoice_hunt_issue_checks_the_card()
{
	pg_assert_contains('erp_edoc_invoice_party_missing(erp_invoice_issue_party_row($invoice))',
		erp_manual_invoice_hunt_body('includes/erp/invoice_manual.php', 'erp_invoice_issue'));
	pg_assert_contains('erp_edoc_invoice_party_missing(erp_invoice_issue_party_row($invoice))',
		erp_manual_invoice_hunt_body('includes/erp/api_documents.php', 'erp_api_invoices_issue'));
}

// A delivery note is written only for a sale: a draft opened from one cannot
// be turned into a purchase bill, which would owe the customer for the goods
// the note sent out.
function test_erp_manual_invoice_hunt_waybill_draft_stays_a_sale()
{
	$waybills = array(array('id' => 3, 'full_number' => 'PGS2026000000003', 'account_id' => 12, 'account_title' => 'Customer'));

	pg_assert_same('', erp_invoice_waybill_direction_refusal($waybills, 'sales'));
	pg_assert_same('', erp_invoice_waybill_direction_refusal(array(), 'purchase'), 'no note, no refusal');
	pg_assert_contains('PGS2026000000003', erp_invoice_waybill_direction_refusal($waybills, 'purchase'));

	pg_assert_contains('erp_invoice_waybill_direction_refusal(',
		erp_manual_invoice_hunt_body('includes/erp/invoice_manual.php', 'erp_invoice_draft_save'));
	pg_assert_contains('erp_invoice_waybill_direction_refusal(',
		erp_manual_invoice_hunt_body('includes/erp/invoice_manual.php', 'erp_invoice_issue'));
}

// A draft saved in a currency the ERP has stopped working in is refused at
// issue, as its save would be: erp_manual_header_build() promises the two
// steps accept the same currencies.
function test_erp_manual_invoice_hunt_issue_refuses_a_currency_taken_off()
{
	$body = erp_manual_invoice_hunt_body('includes/erp/invoice_manual.php', 'erp_invoice_issue');

	pg_assert_contains('!erp_fx_currency_allowed($currency)', $body);
	pg_assert_true(strpos($body, '!erp_fx_currency_allowed($currency)') < strpos($body, 'erp_next_number('), 'refused before a number is taken');
}

// A supplier's bill never goes to the e-document provider, so a second tax on
// it is recorded while a provider is active; only a sale stays on paper.
function test_erp_manual_invoice_hunt_second_tax_limit_is_for_sales()
{
	$issue = erp_manual_invoice_hunt_body('includes/erp/invoice_manual.php', 'erp_invoice_issue');
	$api = erp_manual_invoice_hunt_body('includes/erp/api_documents.php', 'erp_api_invoices_issue');

	pg_assert_contains("(\$direction === 'sales') && ((int) (\$totals['tax2_total'] ?? 0) > 0)", $issue);
	pg_assert_true(strpos($issue, "\$direction = ((string) \$invoice['direction'] === 'purchase')") < strpos($issue, "\$totals['tax2_total']"), 'the direction is read first');
	pg_assert_contains("((string) \$invoice['direction'] === 'sales') && ((int) (\$built['totals']['tax2_total'] ?? 0) > 0)", $api);
}
