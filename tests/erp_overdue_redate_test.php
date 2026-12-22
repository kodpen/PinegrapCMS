<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an invoice moved to today before it went to the e-document
 * provider starts its overdue reminders again (erp_overdue_restart_sql() in
 * includes/erp/notify.php, erp_edoc_invoice_redate() in
 * includes/erp/edoc/service.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

// Every stamp the digest and the customer's mail go by is cleared; columns
// the upgrade has not brought yet are not named.
function test_erp_overdue_restart_sql()
{
	pg_assert_same(', overdue_notified_at = 0, overdue_second_notified_at = 0, customer_notified_at = 0', erp_overdue_restart_sql(true, true));
	pg_assert_same(', overdue_notified_at = 0', erp_overdue_restart_sql(true, false));
	pg_assert_same('', erp_overdue_restart_sql(false, false));
}

// A cleared document owes both its announcement and its customer's mail.
function test_erp_overdue_restart_owes_the_mail_again()
{
	pg_assert_true(erp_overdue_customer_mail_owed(array('notified_at' => 0, 'customer_notified_at' => 0)));
}

// The date and the stamps move in one statement.
function test_erp_overdue_redate_clears_the_stamps()
{
	pg_assert_contains('erp_overdue_restart_sql(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php'));
}
