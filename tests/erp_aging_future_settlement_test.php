<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the scan erp_aging_invoices() runs (erp_aging_where_sql(),
 * includes/erp/aging.php): an invoice whose status already reads paid because
 * of a settlement dated after the as-of date (a cheque receipt keeps the date
 * written on it) was still owed on that date, so the scan keeps it and the
 * sums decide. A return dated after the as-of date counts the same way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');

// Today: open by status, or paid only by money dated after today.
function test_erp_aging_where_keeps_invoice_paid_by_a_later_settlement()
{
	$sql = erp_aging_where_sql('sales', '2026-12-15', 0, '2026-12-15');

	pg_assert_contains("i.doc_type = 'invoice' AND i.status NOT IN ('draft', 'cancelled') AND i.issue_date <= '2026-12-15'", $sql, 'issued invoices up to the date');
	pg_assert_contains("i.direction = 'sales'", $sql, 'direction');
	pg_assert_contains("(i.status IN ('issued', 'partially_paid') OR EXISTS (SELECT 1 FROM erp_settlements e WHERE e.invoice_id = i.id AND e.doc_date > '2026-12-15')", $sql, 'paid only by a settlement dated later still scanned');
}

// A future as-of date narrows the same way.
function test_erp_aging_where_future_date_narrows_the_same_way()
{
	$sql = erp_aging_where_sql('', '2027-01-31', 7, '2026-12-15');

	pg_assert_contains("e.doc_date > '2027-01-31'", $sql, 'settlements after the as-of date');
	pg_assert_contains("i.account_id = '7'", $sql, 'account');
	pg_assert_same(false, strpos($sql, 'i.direction'), 'both directions');
}

// A past date scans every issued invoice: the sums decide.
function test_erp_aging_where_past_date_has_no_status_narrowing()
{
	$sql = erp_aging_where_sql('purchase', '2026-11-30', 0, '2026-12-15');

	pg_assert_same(false, strpos($sql, "i.status IN ('issued', 'partially_paid')"), 'no status narrowing');
	pg_assert_contains("i.direction = 'purchase'", $sql, 'direction');
}

// A return dated after the as-of date counts in the status (paid once money
// and returns cover the total) but not in the as-of sums: still scanned.
function test_erp_aging_where_keeps_invoice_paid_by_a_later_return()
{
	$sql = erp_aging_where_sql('sales', '2026-12-15', 0, '2026-12-15');

	pg_assert_contains("OR ret.last_return > '2026-12-15')", $sql, 'paid only by a return dated later still scanned');
}

// The returns are joined, summed once for the whole list.
function test_erp_aging_invoices_read_the_returns_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');

	pg_assert_contains('pg_erp_returns_join_sql($as_of)', $source, 'one grouped join');
	pg_assert_same(false, strpos($source, 'r.parent_invoice_id = i.id'), 'no subquery an invoice');
}
