<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reply deadline of the ERP account reconciliation letter
 * (erp_reconciliation_reply_by(), includes/erp/reconciliation.php). The
 * deadline counted from the balance date and moved to today only once it had
 * passed, so a letter written a few days after its balance date asked for a
 * reply "within 7 days" by a date fewer than seven days away.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation.php');

// A letter for today's balance gives the full term from today.
function test_erp_reconciliation_reply_by_balance_today()
{
	pg_assert_same('2026-12-23', erp_reconciliation_reply_by('2026-12-16', 7, '2026-12-16'));
}

// A letter written four days after its balance date still gives the counterparty
// the days it names, counted from the day it is written.
function test_erp_reconciliation_reply_by_counts_from_letter_date()
{
	pg_assert_same('2026-12-23', erp_reconciliation_reply_by('2026-12-12', 7, '2026-12-16'));
}

// A balance date long past: the term runs from today, as before.
function test_erp_reconciliation_reply_by_old_balance_date()
{
	pg_assert_same('2026-12-23', erp_reconciliation_reply_by('2026-11-30', 7, '2026-12-16'));
}

// Across a month and a year end.
function test_erp_reconciliation_reply_by_year_end()
{
	pg_assert_same('2027-01-05', erp_reconciliation_reply_by('2026-12-31', 5, '2026-12-31'));
}

// No days asks for no deadline.
function test_erp_reconciliation_reply_by_zero_days()
{
	pg_assert_same('', erp_reconciliation_reply_by('2026-12-12', 0, '2026-12-16'));
}
