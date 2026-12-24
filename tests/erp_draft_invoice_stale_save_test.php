<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A draft invoice saved or issued from a screen opened before somebody else's
 * save is refused (erp_invoice_draft_digest(), erp_invoice_draft_save()): the
 * digest moves with everything the form writes and with nothing else, and it
 * is compared under the draft's lock, before a row is written.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');

function erp_draft_stale_test_draft()
{
	return array(
		array('id' => '5', 'direction' => 'sales', 'account_id' => '1', 'issue_date' => '2026-12-05', 'due_date' => '2026-12-20',
			'currency' => 'EUR', 'exchange_rate' => '1.12000000', 'supplier_invoice_no' => '', 'supplier_invoice_date' => '0000-00-00',
			'notes' => 'Street 1', 'grand_total' => '10000', 'account_address' => 'Street 1', 'updated_at' => '100'),
		array(
			array('id' => '10', 'line_no' => '1', 'product_id' => '37', 'description' => 'eBook', 'quantity' => '1.0000', 'unit_code' => 'C62',
				'unit_price' => '10000', 'offer_id' => '0', 'offer_discount_rate' => '0.000', 'discount_rate' => '0.000', 'tax_rate' => '19.000',
				'tax2_rate' => '0.000', 'withholding_code' => '', 'withholding_rate' => '0.000', 'source_line' => 'ab12', 'line_total' => '10000'),
		),
	);
}

function test_erp_draft_digest_moves_with_what_the_form_writes()
{
	list($invoice, $lines) = erp_draft_stale_test_draft();
	$digest = erp_invoice_draft_digest($invoice, $lines);

	foreach (array('direction', 'account_id', 'issue_date', 'due_date', 'currency', 'exchange_rate', 'supplier_invoice_no', 'supplier_invoice_date', 'notes') as $field) {
		$other = $invoice;
		$other[$field] = 'x';
		pg_assert_true(erp_invoice_draft_digest($other, $lines) !== $digest, $field . ' moves the digest');
	}

	foreach (array('product_id', 'description', 'quantity', 'unit_code', 'unit_price', 'offer_id', 'offer_discount_rate', 'discount_rate', 'tax_rate', 'tax2_rate', 'withholding_code', 'withholding_rate', 'source_line') as $field) {
		$other = $lines;
		$other[0][$field] = 'x';
		pg_assert_true(erp_invoice_draft_digest($invoice, $other) !== $digest, 'a line\'s ' . $field . ' moves the digest');
	}

	pg_assert_true(erp_invoice_draft_digest($invoice, array_merge($lines, $lines)) !== $digest, 'an added line moves the digest');
}

function test_erp_draft_digest_stays_on_a_save_that_changes_nothing()
{
	list($invoice, $lines) = erp_draft_stale_test_draft();
	$digest = erp_invoice_draft_digest($invoice, $lines);

	$invoice['updated_at'] = '200';
	$invoice['account_address'] = 'Street 2';
	$lines[0]['id'] = '11';

	pg_assert_same($digest, erp_invoice_draft_digest($invoice, $lines), 'new row ids, the time and the account\'s copy leave it');
}

function test_erp_draft_save_compares_under_the_lock_before_it_writes()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
	$save = substr($source, (int) strpos($source, 'function erp_invoice_draft_save('));
	$lock = strpos($save, "LIMIT 1 FOR UPDATE");
	$compare = strpos($save, "\$data['stored_was']) {");
	$write = strpos($save, 'UPDATE erp_invoices SET invoice_type');

	pg_assert_true(($lock !== false) && ($compare > $lock) && ($write > $compare), 'lock, compare, write');
	pg_assert_true(strpos($save, 'ORDER BY line_no ASC, id ASC FOR UPDATE') < $compare, 'the lines are read as they are now');
}

function test_erp_draft_screen_sends_the_digest_it_was_opened_with()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice_draft.php');

	pg_assert_true(strpos($screen, 'name="draft_was" value="\' . h($draft_was) . \'"') !== false, 'the form carries the digest');
	pg_assert_true(strpos($screen, "\$draft_was = (string) \$liveform->get_field_value('draft_was');") !== false, 'a form that comes back keeps the one it was sent with');
	pg_assert_true(strpos($screen, "\$data['stored_was'] = (string) (\$_POST['draft_was'] ?? '');") !== false, 'the save is given it');
}
