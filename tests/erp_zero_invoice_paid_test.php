<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an issued invoice of 0 (a guarantee repair, a part given free):
 * it owes nothing, so the status rule (erp_invoice_paid_status(),
 * includes/erp/settlement.php) reads it as paid from its issue, dated by the
 * invoice's own date, while a fully returned invoice still needs money to be
 * paid.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

// The body of a function in an ERP file, up to its closing brace.
function erp_zero_invoice_paid_test_body($file, $function)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$from = strpos($source, 'function ' . $function . '(');

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n}\n", $from);

	return substr($source, $from, (($to === false) ? strlen($source) : $to) - $from);
}

function test_erp_zero_invoice_paid_status_rule()
{
	pg_assert_same('paid', erp_invoice_paid_status(0, 0, 0), 'a total of 0 owes nothing');
	pg_assert_same('issued', erp_invoice_paid_status(0, 11800, 11800), 'a positive total unpaid');
	pg_assert_same('partially_paid', erp_invoice_paid_status(5000, 11800, 11800), 'paid in part');
	pg_assert_same('paid', erp_invoice_paid_status(11800, 11800, 11800), 'paid in full');
	pg_assert_same('issued', erp_invoice_paid_status(0, 0, 11800), 'returned in full and never collected on');
	pg_assert_same('issued', erp_invoice_paid_status(0, 6800, 11800), 'returned in part, unpaid');
	pg_assert_same('paid', erp_invoice_paid_status(6800, 6800, 11800), 'returned in part, the rest collected');
	pg_assert_same('issued', erp_invoice_paid_status(0, 0), 'a caller that names no total keeps the rule of the money');
}

function test_erp_zero_invoice_paid_at_issue()
{
	pg_assert_same(array('status' => 'paid', 'payment_date' => '2026-12-10'), erp_invoice_issue_state(0, '2026-12-10', '0000-00-00'), 'dated by the invoice itself');
	pg_assert_same(array('status' => 'paid', 'payment_date' => '2026-12-10'), erp_invoice_issue_state('0', '2026-12-10', ''), 'no date is an empty one too');
	pg_assert_same(array('status' => 'paid', 'payment_date' => '2026-12-08'), erp_invoice_issue_state(0, '2026-12-10', '2026-12-08'), 'a date it states is kept');
	pg_assert_same(array('status' => 'issued', 'payment_date' => '0000-00-00'), erp_invoice_issue_state(11800, '2026-12-10', '0000-00-00'), 'an unpaid sale has none');
	pg_assert_same(array('status' => 'issued', 'payment_date' => '2026-12-08'), erp_invoice_issue_state(11800, '2026-12-10', '2026-12-08'), 'and keeps the one its order gave it');
}

// The rule has to reach the stored status: the order's writer stores it, the
// refresh hands the total over, and the daily job sets the ones stored before.
function test_erp_zero_invoice_paid_is_stored()
{
	$writer = erp_zero_invoice_paid_test_body('includes/erp/order_bridge.php', 'erp_invoice_from_order_locked');
	pg_assert_contains('erp_invoice_issue_state(', $writer, 'an order\'s invoice');
	pg_assert_same(false, strpos($writer, "status = 'issued'"), 'no status of its own');

	$refresh = erp_zero_invoice_paid_test_body('includes/erp/settlement.php', 'erp_invoice_refresh_paid');
	pg_assert_contains("erp_invoice_paid_status(\$paid, \$due, (int) \$invoice['grand_total'])", $refresh, 'the refresh');

	$sql = erp_zero_invoices_settle_sql(1766500000);
	pg_assert_contains("doc_type = 'invoice' AND status = 'issued' AND grand_total = 0", $sql, 'only issued invoices of 0');
	pg_assert_contains("payment_date = IF(payment_date = '0000-00-00', issue_date, payment_date)", $sql, 'dated by the invoice, a stated date kept');

	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_overdue_job.php');
	pg_assert_contains('erp_zero_invoices_settle();', $job, 'the daily job runs it');
}
