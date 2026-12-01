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

// The source of one top-level function, up to the next one.
function returns_hunt_2_test_body($relative, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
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
	$build = strrpos($body, 'erp_return_build(');
	$insert = strpos($body, 'INSERT INTO erp_invoices SET');

	pg_assert_true($begin !== false, 'the return is written in a transaction');
	pg_assert_true(($lock !== false) && ($lock > $begin), 'the parent is locked after the transaction starts');
	pg_assert_true(($lines !== false) && ($lines > $lock), 'what is left is read under the lock');
	pg_assert_true(($build !== false) && ($build > $lines) && ($insert > $build), 'and the return is built from it before it is written');
}
