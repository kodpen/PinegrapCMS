<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The invoice e-mail's "Amount due" (includes/erp/mail.php): what is still
 * owed after payments and returns, as the invoice screen and the overdue
 * reminders count it. It left the returns out and asked the customer to pay
 * for goods already sent back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/mail.php');

// A part returned: the amount due is the total less payment and return.
function test_erp_mail_invoice_amount_due_less_returns()
{
	pg_assert_same(50000, erp_mail_invoice_amount_due(array('grand_total' => 100000, 'paid_total' => 20000, 'returned_total' => 30000)));
	pg_assert_same(80000, erp_mail_invoice_amount_due(array('grand_total' => 100000, 'paid_total' => 20000)));
}

// Returned in full, or paid and returned past the total: nothing is due, so
// the mail gives no amount and no due date.
function test_erp_mail_invoice_returned_in_full_owes_nothing()
{
	pg_assert_same(0, erp_mail_invoice_amount_due(array('grand_total' => 100000, 'paid_total' => 0, 'returned_total' => 100000)));
	pg_assert_same(0, erp_mail_invoice_amount_due(array('grand_total' => 100000, 'paid_total' => 80000, 'returned_total' => 30000)));
}

// The mail reads the helper, and the row it is built from carries the returns.
function test_erp_mail_invoice_row_reads_returns()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/mail.php');

	pg_assert_contains("r.doc_type = 'return' AND r.status <> 'cancelled') AS returned_total", $src);
	pg_assert_contains('$open = erp_mail_invoice_amount_due($invoice);', $src);
}
