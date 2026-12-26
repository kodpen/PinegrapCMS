<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults a building firm meets in the ERP: the units its work and
 * its goods are priced in, and a supplier's invoice recorded twice
 * (includes/erp/waybills.php, includes/erp/invoice_manual.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/isbasi.php');

function test_erp_units_offer_what_concrete_and_gravel_are_sold_in()
{
	$codes = erp_waybill_unit_codes();

	pg_assert_same(lang('cubic metre'), $codes['MTQ'] ?? '', 'concrete');
	pg_assert_same(lang('tonne'), $codes['TNE'] ?? '', 'gravel, steel');
	pg_assert_same('C62', (string) key($codes), 'the piece stays first');
	// On a supplier's e-invoice the code read as it came.
	pg_assert_contains(lang('cubic metre'), erp_quantity_unit_html(2.5, 'MTQ'));
}

function test_erp_units_reach_the_e_invoice_as_themselves()
{
	// A unit the provider's map lacks is sent as a piece.
	foreach (array_diff(array_keys(erp_waybill_unit_codes()), array('C62')) as $code) {
		pg_assert_true(erp_edoc_isbasi_unit_name($code) !== 'Adet', (string) $code);
	}
}

function test_erp_supplier_invoice_twice_names_the_other_document()
{
	$issued = erp_supplier_invoice_twice_text('R<17', array('full_number' => 'PGFA2026000000004'), 'edit_erp_invoice.php?id=4');
	pg_assert_contains('R&lt;17', $issued, 'the typed number is escaped');
	pg_assert_contains('<a href="edit_erp_invoice.php?id=4">PGFA2026000000004</a>', $issued);

	pg_assert_contains('>' . lang('Draft') . '</a>', erp_supplier_invoice_twice_text('R-17', array('full_number' => ''), 'x'), 'a draft has no number yet');
}

function test_erp_typed_invoice_screens_say_a_supplier_number_met_twice()
{
	foreach (array('add_erp_manual_invoice.php', 'edit_erp_invoice_draft.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		// After a draft was saved and after an invoice was issued.
		pg_assert_same(2, substr_count($source, 'erp_supplier_invoice_twice_warning('), $file);
	}
}
