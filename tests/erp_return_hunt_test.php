<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the date and the base value of an ERP return
 * (includes/erp/returns.php): a return is never dated before the invoice it
 * gives back, and the return that gives back the rest of a foreign-currency
 * invoice takes the rest of its base value, so the returns of an invoice
 * cancel it in the home currency to the kurus.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');

// A return dated the day before its invoice is refused; the same day and
// later are taken, and so is a return with no date given yet.
function test_erp_return_is_not_dated_before_its_invoice()
{
	$invoice = array('issue_date' => '2026-11-20');

	pg_assert_true(erp_return_date_refusal($invoice, '2026-11-19') !== '', 'the day before');
	pg_assert_same('', erp_return_date_refusal($invoice, '2026-11-20'));
	pg_assert_same('', erp_return_date_refusal($invoice, '2026-12-01'));
	pg_assert_same('', erp_return_date_refusal(array('issue_date' => '0000-00-00'), '2026-12-01'));
}

// 3 x 1.01 USD at 30.5: the invoice is 92.42 at home (9241.5 rounded up).
// Each 1.01 back converts to 30.81 on its own, three of them 92.43. The
// third return takes the rest, 30.80, and the three cancel the invoice.
function test_erp_return_takes_the_rest_of_the_base_value()
{
	$invoice = array('grand_total' => 303, 'grand_total_base' => 9242);

	pg_assert_same(3081, erp_return_grand_total_base(101, 30.5, $invoice, 0, 0));
	pg_assert_same(3081, erp_return_grand_total_base(101, 30.5, $invoice, 101, 3081));
	pg_assert_same(3080, erp_return_grand_total_base(101, 30.5, $invoice, 202, 6162));

	// Everything back at once copies the invoice's base value.
	pg_assert_same(9242, erp_return_grand_total_base(303, 30.5, $invoice, 0, 0));
}

// A refused date or quantity sends the form back with the order it was
// opened from: the way back was dropped, and the saved return then went to
// the invoice, not to the order's documents card and its money step.
function test_erp_return_form_keeps_the_order_after_an_error()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_return.php');

	pg_assert_contains("(\$back_order_id > 0) ? '&back_order=' . \$back_order_id : ''", $source);
}

// A return keeps the customer's name, tax number and address of its own day,
// as an invoice does: without the copy, a return of two years ago read the
// card and showed today's name in the list, the sheets, the pack and the print.
function test_erp_return_keeps_the_customer_of_its_day()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
	$body = substr($source, (int) strpos($source, 'function erp_invoice_return('));

	$written = strpos($body, "doc_type = 'return',\n            invoice_type");
	$copied = strpos($body, 'erp_invoice_snapshot_account($return_id, $account_id)');
	$committed = strpos($body, 'erp_tx_commit(');

	pg_assert_true($copied !== false, 'the customer is copied onto the return');
	pg_assert_true(($written !== false) && ($copied > $written), 'after the return is written');
	pg_assert_true(($committed !== false) && ($copied < $committed), 'and inside the same transaction');
}
