<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP row's count in the main menu (pg_erp_overdue_badge_sql(),
 * includes/fn/ecommerce.php): it counts what the Overdue list of Invoices
 * shows (erp_aging_invoices() with overdue on), so an invoice returned in
 * full, which stays issued, is not counted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_erp_overdue_badge_counts_what_is_still_owed()
{
	$sql = pg_erp_overdue_badge_sql('2026-11-29');

	pg_assert_contains("i.doc_type = 'invoice' AND i.direction = 'sales' AND i.status IN ('issued', 'partially_paid')", $sql, 'open sales invoices');
	pg_assert_contains("IF(i.due_date = '0000-00-00', i.issue_date, i.due_date) < '2026-11-29'", $sql, 'past their due date, as the aging reads it');
	pg_assert_contains("i.issue_date <= '2026-11-29'", $sql, 'issued by today, as the list');
	pg_assert_contains("i.grand_total - i.paid_total - (SELECT COALESCE(SUM(r.grand_total), 0) FROM erp_invoices r", $sql, 'less what was paid and returned');
	pg_assert_contains("r.parent_invoice_id = i.id AND r.doc_type = 'return' AND r.status <> 'cancelled') > 0", $sql, 'live returns of the invoice');
}

function test_erp_overdue_badge_takes_only_a_date()
{
	$today = date('Y-m-d');

	pg_assert_contains("< '" . $today . "'", pg_erp_overdue_badge_sql("2026-11-29' OR '1'='1"), 'anything else reads as today');
	pg_assert_same(false, strpos(pg_erp_overdue_badge_sql("2026-11-29' OR '1'='1"), "OR '1'"), 'nothing of it reaches the query');
}
