<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in order returns and their return invoices
 * (includes/erp/returns.php, add_erp_return.php, includes/fn/returns.php).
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

// The source of one top-level function, up to the next one.
function returns_hunt_2_test_body($relative, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
	$start = strpos($source, "\nfunction " . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// Two presses of Create the Return (a double click, two tabs) both read what
// was left on the invoice before either wrote, and each issued a return for
// the same goods: the account was credited twice and the stock came back
// twice. The parent invoice is now locked inside the transaction and its
// lines are read and built again under that lock.
function test_returns_hunt_2_erp_return_reads_lines_under_the_parent_lock()
{
	$body = returns_hunt_2_test_body('includes/erp/returns.php', 'erp_invoice_return');
	$begin = strpos($body, 'erp_tx_begin()');
	$lock = strpos($body, "FROM erp_invoices WHERE id = '\" . \$parent_id . \"' LIMIT 1 FOR UPDATE");
	$lines = strrpos($body, 'erp_returnable_lines($parent_id)');
	$build = strrpos($body, 'erp_return_build_kept(');
	$insert = strpos($body, 'INSERT INTO erp_invoices SET');

	pg_assert_true($begin !== false, 'the return is written in a transaction');
	pg_assert_true(($lock !== false) && ($lock > $begin), 'the parent is locked after the transaction starts');
	pg_assert_true(($lines !== false) && ($lines > $lock), 'what is left is read under the lock');
	pg_assert_true(($build !== false) && ($build > $lines) && ($insert > $build), 'and the return is built from it before it is written');
}

// Two presses of Cancel on a return (or on an invoice) both passed the
// "already cancelled" check made before the transaction: each posted its own
// reversal, so the account moved back twice, and a return's quantities went
// back to the invoice twice. The document is now locked inside the
// transaction and the refusals are asked again under the lock.
function test_returns_hunt_2_erp_cancel_checks_again_under_the_document_lock()
{
	$body = returns_hunt_2_test_body('includes/erp/returns.php', 'erp_invoice_cancel');
	$begin = strpos($body, 'erp_tx_begin()');
	$lock = strpos($body, "FROM erp_invoices WHERE id = '\" . \$invoice_id . \"' LIMIT 1 FOR UPDATE");
	$status = strrpos($body, "=== 'cancelled'");
	$returns = strrpos($body, 'erp_invoice_returns($invoice_id)');
	$post = strpos($body, 'erp_account_post(');

	pg_assert_true($begin !== false, 'the cancel is written in a transaction');
	pg_assert_true(($lock !== false) && ($lock > $begin), 'the document is locked after the transaction starts');
	pg_assert_true(($status !== false) && ($status > $lock), 'the status is asked again under the lock');
	pg_assert_true(($returns !== false) && ($returns > $lock), 'and the returns against it');
	pg_assert_true(($post !== false) && ($post > $status) && ($post > $returns), 'before the reversal is posted');
}
