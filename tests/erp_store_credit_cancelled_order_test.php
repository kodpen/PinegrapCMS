<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a cancelled order given back as store credit on the customer's
 * account when no invoice of the order stands (includes/erp/settlement.php,
 * erp_store_credit_order_given()): the order's own receipts are turned round,
 * never more than is left of them, and the rate difference goes with the last
 * of it.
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

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

function erp_store_credit_cancelled_body($file, $function)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . ' exists');

	return substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);
}

function erp_store_credit_cancelled_money($in, $in_base, $out = 0, $out_base = 0, $posted = 0, $posted_base = 0)
{
	return array('in' => $in, 'in_base' => $in_base, 'out' => $out, 'out_base' => $out_base, 'posted' => $posted, 'posted_base' => $posted_base);
}

function test_erp_store_credit_cancelled_order_in_the_base_currency()
{
	$none = array('amount' => 0, 'base' => 0, 'difference' => 0);

	pg_assert_same(array('amount' => 10000, 'base' => 10000, 'difference' => 0),
		erp_store_credit_order_due(10000, erp_store_credit_cancelled_money(10000, 10000), 1.0), 'paid all by card');
	pg_assert_same($none, erp_store_credit_order_due(10000, erp_store_credit_cancelled_money(0, 0), 1.0), 'the receipt was never recorded');
	pg_assert_same($none, erp_store_credit_order_due(0, erp_store_credit_cancelled_money(10000, 10000, 0, 0, 10000, 10000), 1.0), 'already on the account');
	pg_assert_same(array('amount' => 7000, 'base' => 7000, 'difference' => 0),
		erp_store_credit_order_due(7000, erp_store_credit_cancelled_money(10000, 10000), 1.0), 'the refund before it is not recorded yet');
	pg_assert_same(array('amount' => 7000, 'base' => 7000, 'difference' => 0),
		erp_store_credit_order_due(7000, erp_store_credit_cancelled_money(10000, 10000, 3000, 3000), 1.0), 'the refund before it is recorded');
	pg_assert_same(array('amount' => 4000, 'base' => 4000, 'difference' => 0),
		erp_store_credit_order_due(10000, erp_store_credit_cancelled_money(4000, 4000), 1.0), 'only a part was received');
}

// 100.00 in another currency at 35, collected at 36: the entry is at the
// order's rate, and the account's base side closes with the difference.
function test_erp_store_credit_cancelled_order_in_another_currency()
{
	pg_assert_same(array('amount' => 10000, 'base' => 350000, 'difference' => 10000),
		erp_store_credit_order_due(10000, erp_store_credit_cancelled_money(10000, 360000), 35.0), 'collected at a higher rate');
	pg_assert_same(array('amount' => 10000, 'base' => 350000, 'difference' => -10000),
		erp_store_credit_order_due(10000, erp_store_credit_cancelled_money(10000, 340000), 35.0), 'collected at a lower rate');
	pg_assert_same(array('amount' => 7000, 'base' => 245000, 'difference' => 0),
		erp_store_credit_order_due(7000, erp_store_credit_cancelled_money(10000, 360000), 35.0), 'money is left, so nothing has closed');
	pg_assert_same(array('amount' => 0, 'base' => 0, 'difference' => 10000),
		erp_store_credit_order_due(0, erp_store_credit_cancelled_money(10000, 360000, 0, 0, 10000, 350000), 35.0), 'given while the invoice stood, which is cancelled now');
	pg_assert_same(array('amount' => 0, 'base' => 0, 'difference' => 0),
		erp_store_credit_order_due(0, erp_store_credit_cancelled_money(10000, 360000, 0, 0, 10000, 360000), 35.0), 'the difference is on the account');
	pg_assert_same(array('amount' => 0, 'base' => 0, 'difference' => 0),
		erp_store_credit_order_due(0, erp_store_credit_cancelled_money(10000, 360000, 10000, 350000), 35.0), 'paid back in money: no store credit, no entry');
}

// The status moves first and goes back when the books refuse; the entries,
// the card and the refund rows are one transaction under the order's
// invoicing lock, with the account locked before the first plain read.
function test_erp_store_credit_cancelled_order_is_one_transaction()
{
	$body = erp_store_credit_cancelled_body('includes/fn/store_credit_refunds.php', 'pg_credit_refund_cancelled_order_locked');
	$at = 0;

	foreach (array("defined('ERP_ENABLED') && ERP_ENABLED", '= erp_order_invoice_lock(', "refund_status = 'refunded'", 'erp_store_credit_order_accounts(', 'erp_tx_begin()', "erp_lock_rows('erp_accounts'", 'erp_store_credit_cancelled_given(', 'pg_credit_refund_issue(', 'INSERT INTO order_refunds', 'erp_tx_commit()') as $step) {
		$found = strpos($body, $step, $at);
		pg_assert_true($found !== false, $step . ' in its place');
		$at = (int) $found;
	}

	pg_assert_same(3, substr_count($body, '$unmove();'), 'the status goes back when the books, the card or the commit fails');
}

// A receipt recorded after the refund, and an invoice cancelled after it, are
// written for a cancelled order's refund as well as a return's.
function test_erp_store_credit_cancelled_order_is_caught_up()
{
	$body = erp_store_credit_cancelled_body('includes/erp/settlement.php', 'erp_store_credit_catch_up');
	pg_assert_contains('erp_store_credit_order_given(', $body, 'without a standing invoice');

	$given = erp_store_credit_cancelled_body('includes/erp/settlement.php', 'erp_store_credit_refunded');
	pg_assert_contains("IN ('return_credit', 'credit')", $given, 'both kinds of refund count');

	$cancel = erp_store_credit_cancelled_body('includes/erp/returns.php', 'erp_invoice_cancel');
	$status = strpos($cancel, "SET status = 'cancelled'");
	pg_assert_true(($status !== false) && (strpos($cancel, 'erp_store_credit_catch_up(', (int) $status) !== false), 'the invoice cancel closes the rate difference');
}

/* A cancelled order given back as store credit owes nothing more: the credit
   its account still shows, from money no record ties to the order, is not
   offered to be paid out a second time. */
function test_erp_order_flow_no_guess_after_store_credit()
{
	$source = file_get_contents(__DIR__ . '/../pinegrap/includes/erp/order_flow.php');
	$from = strpos($source, 'function erp_order_flow_money(');
	$body = substr($source, $from, strpos($source, 'function erp_order_flow_guessed_owed(') - $from);

	pg_assert_true(strpos($body, "refund_type = 'credit'") !== false, 'the store credit refund is looked up');
	pg_assert_true(strpos($body, "refund_type = 'credit'") < strpos($body, 'erp_order_flow_guessed_owed($balance'), 'before the guess');
}
