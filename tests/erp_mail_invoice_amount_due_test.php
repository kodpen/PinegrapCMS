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

// The return paid the rest of an exchange order: the difference is due, and
// nothing once it is paid.
function test_erp_mail_invoice_of_an_exchange_asks_for_the_difference()
{
	$invoice = array('grand_total' => 180000, 'paid_total' => 0, 'returned_total' => 0);

	pg_assert_same(40000, erp_mail_invoice_amount_due(array('exchange_asked' => 40000) + $invoice));
	pg_assert_same(0, erp_mail_invoice_amount_due(array('exchange_asked' => 0) + $invoice));
	pg_assert_same(10000, erp_mail_invoice_amount_due(array('exchange_asked' => 40000, 'paid_total' => 170000) + $invoice), 'the return\'s money is on it already');
	pg_assert_same(180000, erp_mail_invoice_amount_due(array('exchange_asked' => null) + $invoice), 'another order');
}

// A paid order whose receipt is not written yet: My Invoices reads it as
// paid, and so does the e-mail.
function test_erp_mail_invoice_of_a_paid_order_asks_for_nothing()
{
	$invoice = array('grand_total' => 140000, 'paid_total' => 0, 'returned_total' => 0);

	pg_assert_same(0, erp_mail_invoice_amount_due(array('order_paid' => true) + $invoice));
	pg_assert_same(140000, erp_mail_invoice_amount_due(array('order_paid' => false) + $invoice));

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/mail.php');
	pg_assert_contains("\$row['order_paid'] = (bool) erp_storefront_paid_ids(array(\$row), \$orders);", $src, 'one reader decides it');
}

// The mail reads the helper, and the row it is built from carries the returns.
function test_erp_mail_invoice_row_reads_returns()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/mail.php');

	pg_assert_contains("r.doc_type = 'return' AND r.status <> 'cancelled') AS returned_total", $src);
	pg_assert_contains('$open = erp_mail_invoice_amount_due($invoice);', $src);
}
