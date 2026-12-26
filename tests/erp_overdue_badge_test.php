<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP row's count in the main menu (pg_erp_overdue_badge_sql(),
 * includes/fn/ecommerce.php): it counts what the Overdue list of Invoices
 * shows (erp_aging_invoices() with overdue on), so an invoice returned in
 * full, which stays issued, is not counted, and one whose status reads paid
 * only because of a settlement dated after today (a cheque receipt keeps the
 * date written on it) is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function test_erp_overdue_badge_counts_what_is_still_owed()
{
	$sql = pg_erp_overdue_badge_sql('2026-11-29');

	pg_assert_contains("i.doc_type = 'invoice' AND i.direction = 'sales' AND i.status NOT IN ('draft', 'cancelled')", $sql, 'issued sales invoices');
	pg_assert_contains("IF(i.due_date = '0000-00-00', i.issue_date, i.due_date) < '2026-11-29'", $sql, 'past their due date, as the aging reads it');
	pg_assert_contains("i.issue_date <= '2026-11-29'", $sql, 'issued by today, as the list');
	pg_assert_contains("- COALESCE(ret.returned, 0) > 0", $sql, 'less what was returned');
	pg_assert_contains(pg_erp_returns_join_sql('2026-11-29'), $sql, 'live returns of the invoice dated by today');
}

// A settlement dated after today is not money in hand today.
function test_erp_overdue_badge_counts_invoice_paid_by_a_later_settlement()
{
	$sql = pg_erp_overdue_badge_sql('2026-12-15');

	pg_assert_contains("(i.status IN ('issued', 'partially_paid') OR EXISTS (SELECT 1 FROM erp_settlements e WHERE e.invoice_id = i.id AND e.doc_date > '2026-12-15')", $sql, 'paid only by a settlement dated later is still a candidate');
	pg_assert_contains("i.grand_total - (SELECT COALESCE(SUM(e.amount), 0) FROM erp_settlements e WHERE e.invoice_id = i.id AND e.doc_date <= '2026-12-15') - ", $sql, 'less only what was paid by today');
	pg_assert_same(false, strpos($sql, 'i.paid_total'), 'the stored total counts every settlement whatever its date');
}

function test_erp_overdue_badge_takes_only_a_date()
{
	list($today, $sql) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return array(date('Y-m-d'), pg_erp_overdue_badge_sql("2026-11-29' OR '1'='1"));
	});

	pg_assert_contains("< '" . $today . "'", $sql, 'anything else reads as today');
	pg_assert_same(false, strpos($sql, "OR '1'"), 'nothing of it reaches the query');
}

// The overdue amount reads the same rows as the count, in the base currency:
// the share of the booked base total that is still open in the invoice's own
// currency, less what was paid by today and returned.
function test_erp_overdue_amount_sums_what_is_still_owed_in_base()
{
	$sql = pg_erp_overdue_amount_sql('2026-12-15');

	pg_assert_contains('SUM(ROUND(i.grand_total_base * (i.grand_total', $sql, 'a share of the booked base total');
	pg_assert_contains("SUM(e.amount), 0) FROM erp_settlements e WHERE e.invoice_id = i.id AND e.doc_date <= '2026-12-15'", $sql, 'less what was paid by today');
	pg_assert_contains("- COALESCE(ret.returned, 0)) / i.grand_total", $sql, 'less live returns');
	pg_assert_contains(substr(pg_erp_overdue_badge_sql('2026-12-15'), strpos(pg_erp_overdue_badge_sql('2026-12-15'), 'WHERE')), $sql, 'over the rows the count counts');
	pg_assert_same(false, strpos($sql, 'paid_total'), 'the stored total counts every settlement whatever its date');
}

// The Workspace's scheduled counts "Overdue sales invoices" and "Amount
// overdue on sales invoices" ask the same question as the menu count: an
// invoice returned in full, which stays issued, owes nothing; one with no
// due date is due on its issue date; amounts of several currencies are summed
// in the base currency.
function test_erp_overdue_workspace_counts_read_the_menu_rule()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');

	pg_assert_contains("db_value(pg_erp_overdue_badge_sql(\$today))", $source, 'the count of overdue invoices');
	pg_assert_contains("db_value(pg_erp_overdue_amount_sql(\$today))", $source, 'the amount overdue');
	pg_assert_same(false, strpos($source, 'grand_total - paid_total'), 'no sum of document-currency totals less every settlement');
}

// A return dated after today (the return form takes any date from the
// invoice's on) is not money off today, as on the Overdue list: an invoice
// whose status reads paid only because of such a return is still counted, and
// the return is not taken off what is owed today.
function test_erp_overdue_badge_counts_invoice_paid_by_a_later_return()
{
	$sql = pg_erp_overdue_badge_sql('2026-12-15');

	pg_assert_contains("OR ret.last_return > '2026-12-15')", $sql, 'paid only by a return dated later is still a candidate');
	pg_assert_contains("SUM(IF(r.issue_date <= '2026-12-15', r.grand_total, 0)) AS returned", $sql, 'less only what was returned by today');
	pg_assert_contains("SUM(IF(r.issue_date <= '2026-12-15', r.grand_total, 0)) AS returned", pg_erp_overdue_amount_sql('2026-12-15'), 'the amount takes off only what was returned by today');
}

// The count stands on every panel page: the returns are summed once per query,
// not with a subquery that runs again for each invoice.
function test_erp_overdue_reads_the_returns_once()
{
	$join = pg_erp_returns_join_sql('2026-12-15');

	pg_assert_contains("r.doc_type = 'return' AND r.status <> 'cancelled'", $join, 'live returns only');
	pg_assert_contains('GROUP BY r.parent_invoice_id) ret ON ret.parent_invoice_id = i.id', $join, 'one row an invoice');

	foreach (array(pg_erp_overdue_badge_sql('2026-12-15'), pg_erp_overdue_amount_sql('2026-12-15')) as $sql) {
		pg_assert_same(1, substr_count($sql, 'FROM erp_invoices r'), 'the returns are read once');
		pg_assert_same(false, strpos($sql, 'r.parent_invoice_id = i.id'), 'and not once an invoice');
	}
}
