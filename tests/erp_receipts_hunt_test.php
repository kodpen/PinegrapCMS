<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Record a Receipt / Record a Payment screen
 * (add_erp_receipt.php), the receipt screen (erp_receipt.php) and the
 * functions behind them in includes/erp/cash.php: a till with no currency
 * stored takes only the store's currency, a payment is refused in its own
 * words, and a removal's refusal is escaped.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

function erp_receipts_hunt_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');
	pg_assert_true($start !== false, $function . '() is found');

	$end = strpos($source, "\nfunction ", $start + 1);

	return substr($source, $start, ($end === false) ? strlen($source) : ($end - $start));
}

// A till made before foreign currency keeps a blank code: it holds the
// store's currency, so money in another one is refused, not mixed into it.
function test_erp_receipt_blank_till_takes_only_the_base_currency()
{
	pg_assert_same('', erp_receipt_till_currency_refusal('', 'TRY', 'TRY'), 'a blank till takes the store currency');
	pg_assert_same('', erp_receipt_till_currency_refusal('  ', 'TRY', 'TRY'), 'spaces count as blank');
	pg_assert_true(erp_receipt_till_currency_refusal('', 'USD', 'TRY') !== '', 'a blank till refuses dollars');
	pg_assert_true(erp_receipt_till_currency_refusal(null, 'EUR', 'TRY') !== '', 'a missing code reads as blank');
	pg_assert_same('', erp_receipt_till_currency_refusal(' usd ', 'USD', 'TRY'), 'a stored code is trimmed and upper-cased');
	pg_assert_true(erp_receipt_till_currency_refusal('USD', 'TRY', 'TRY') !== '', 'a dollar till refuses the store currency');
}

function test_erp_post_receipt_check_asks_the_till_currency()
{
	$body = erp_receipts_hunt_test_body('includes/erp/cash.php', 'erp_post_receipt_check');

	pg_assert_contains('erp_receipt_till_currency_refusal(', $body, 'the check asks the till currency refusal');
	pg_assert_false(strpos($body, "(\$till_currency !== '') && (\$till_currency !== \$currency)") !== false, 'a blank till no longer skips the check');
}

// A payment is refused as a payment.
function test_erp_payment_refusals_say_payment()
{
	$invoice = erp_receipts_hunt_test_body('includes/erp/cash.php', 'erp_receipt_invoice_refusal');
	pg_assert_contains("'Invoice {var:1} is in {var:2}; record the payment in that currency.'", $invoice, 'currency of a payment');

	$cancel = erp_receipts_hunt_test_body('includes/erp/cash.php', 'erp_receipt_cancelled_refusal');
	pg_assert_contains("lang('That payment has already been cancelled.')", $cancel, 'a payment cancelled twice');
}

// A removal refused with a database error prints it escaped, as the
// cancel and allocate refusals beside it do.
function test_erp_receipt_screen_escapes_the_removal_refusal()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_receipt.php');

	pg_assert_false(strpos($source, "\$liveform->mark_error('_error', \$result['error']);") !== false, 'no raw refusal');
}

// A movement cancelled twice is refused in its own words, by one rule the
// screen and POST /erp/receipts/{id}/cancel share.
function test_erp_receipt_cancelled_twice_in_its_own_words()
{
	pg_assert_same(lang('That payment has already been cancelled.'), erp_receipt_cancelled_refusal(array('direction' => 'out', 'reversal_id' => 9)), 'a payment');
	pg_assert_same(lang('That receipt has already been cancelled.'), erp_receipt_cancelled_refusal(array('direction' => 'in', 'reversal_id' => 9)), 'a receipt');
	pg_assert_same('', erp_receipt_cancelled_refusal(array('direction' => 'out', 'reversal_id' => null)), 'a live payment');
	pg_assert_same('', erp_receipt_cancelled_refusal(array('direction' => 'in')), 'a live receipt');

	pg_assert_contains('erp_receipt_cancelled_refusal($receipt)', erp_receipts_hunt_test_body('includes/erp/cash.php', 'erp_receipt_cancel_check'), 'the cancel check asks the rule');

	$api = erp_receipts_hunt_test_body('includes/erp/api_resources.php', 'erp_api_receipts_cancel');
	pg_assert_contains('erp_receipt_cancelled_refusal($row)', $api, 'the API asks the same rule');
	pg_assert_false(strpos($api, "lang('That receipt has already been cancelled.')") !== false, 'the API keeps no receipt-only copy');
}

// The receipt form lists every account's open invoices. parent_invoice_id has
// no index: asking each invoice for its returns read the whole table again
// for each of them.
function test_erp_receipt_open_invoices_read_the_returns_once()
{
	$sql = erp_receipt_open_invoices_sql();

	pg_assert_same(1, substr_count($sql, 'FROM erp_invoices r'), 'the returns are read once');
	pg_assert_same(false, strpos($sql, 'r.parent_invoice_id = i.id'), 'and not once an invoice');
	pg_assert_contains("r.doc_type = 'return' AND r.status <> 'cancelled'", $sql, 'live returns only, as erp_invoice_returned_total()');
	pg_assert_contains('(i.grand_total - i.paid_total - COALESCE(ret.returned, 0)) AS open_amount', $sql, 'what is still to come in');
	pg_assert_contains('HAVING open_amount > 0', $sql, 'an invoice covered by its return is not listed');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_receipt.php');
	pg_assert_same(false, strpos($source, 'erp_invoice_open_amount($open_invoice)'), 'the form asks no query an invoice');
}
