<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a return refunded as store credit on the customer's account
 * (includes/erp/settlement.php, erp_store_credit_given()): the credits the
 * gift card and the receipts left are turned round, never more than is left
 * of them, and the exchange difference of a foreign invoice leaves out the
 * money that goes back (includes/erp/fx.php, erp_fx_difference()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

function erp_store_credit_refund_body($file, $function)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . ' exists');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_erp_store_credit_refund_takes_no_more_than_is_left()
{
	pg_assert_same(array('amount' => 5500, 'base' => 5500), erp_credit_take(5500, 5500, 5500, 1.0), 'all of it');
	pg_assert_same(array('amount' => 2000, 'base' => 2000), erp_credit_take(2000, 5500, 5500, 1.0), 'a part');
	pg_assert_same(array('amount' => 3500, 'base' => 3500), erp_credit_take(9000, 3500, 3500, 1.0), 'more than is left');
	pg_assert_same(array('amount' => 0, 'base' => 0), erp_credit_take(100, 0, 0, 1.0), 'nothing left');
	pg_assert_same(array('amount' => 0, 'base' => 0), erp_credit_take(-5, 100, 100, 1.0), 'below zero');
}

// 10.01 at 35.123457 in three parts: the last part takes the rest of the base
// value, so the credit's base value comes back to the kurus.
function test_erp_store_credit_refund_leaves_no_rounding_behind()
{
	$left = 1001;
	$left_base = erp_to_base(1001, 35.123457);
	$total = $left_base;
	$back = 0;

	foreach (array(333, 333, 335) as $part) {
		$take = erp_credit_take($part, $left, $left_base, 35.123457);
		$left -= $take['amount'];
		$left_base -= $take['base'];
		$back += $take['base'];
	}

	pg_assert_same(0, $left, 'nothing left');
	pg_assert_same($total, $back, 'the whole base value');
}

function test_erp_store_credit_refund_payment_follows_the_receipts()
{
	pg_assert_same(4500, erp_store_credit_payment_due(4500, 0, 4500, 0), 'the receipt is there');
	pg_assert_same(0, erp_store_credit_payment_due(4500, 0, 0, 0), 'no receipt yet');
	pg_assert_same(4500, erp_store_credit_payment_due(4500, 0, 10000, 0), 'a part of the payment');
	pg_assert_same(0, erp_store_credit_payment_due(4500, 4500, 4500, 0), 'already on the account');
	pg_assert_same(2500, erp_store_credit_payment_due(4500, 2000, 4500, 0), 'the rest of it');
	pg_assert_same(1500, erp_store_credit_payment_due(4500, 0, 4500, 3000), 'a payment back took the other part');
}

function test_erp_store_credit_refund_exchange_difference()
{
	// 100.00 at 35, collected at 36.
	pg_assert_same(10000, erp_fx_difference(10000, 360000, 10000, 350000, 0, 0, 35.0), 'paid');
	pg_assert_same(10000, erp_fx_difference(10000, 360000, 10000, 350000, 10000, 350000, 35.0), 'paid, then returned in full');
	pg_assert_same(10000, erp_fx_difference(10000, 360000, 10000, 350000, 3000, 105000, 35.0), 'paid, then returned in part');
	// Returned in part first, then the rest collected.
	pg_assert_same(7000, erp_fx_difference(7000, 252000, 10000, 350000, 3000, 105000, 35.0), 'returned in part, then paid');
	pg_assert_same(0, erp_fx_difference(10000, 350000, 10000, 350000, 10000, 350000, 35.0), 'one rate, returned in full');
}

// The account's entries, the card and the refund rows are one transaction,
// and the order's invoicing lock covers all of it.
function test_erp_store_credit_refund_is_one_transaction()
{
	$body = erp_store_credit_refund_body('includes/fn/returns.php', 'pg_return_refund') . erp_store_credit_refund_body('includes/fn/returns.php', 'pg_return_refund_book');
	$at = -1;

	foreach (array('erp_order_invoice_lock(', '$moved = pg_return_move(', 'erp_tx_begin()', 'erp_store_credit_given(', 'pg_credit_refund_issue(', 'INSERT INTO order_refunds', 'erp_tx_commit()') as $step) {
		$next = strpos($body, $step, max(0, $at));
		// The release closure names the lock before it is taken.
		if ($step === 'erp_order_invoice_lock(') {
			$next = strpos($body, '$erp_lock = erp_order_invoice_lock(');
		}
		pg_assert_true(($next !== false) && ($next > $at), $step . ' in its place');
		$at = (int) $next;
	}
}

// An invoice of several orders does not say whose store credit it is.
function test_erp_store_credit_refund_names_its_order()
{
	$body = erp_store_credit_refund_body('includes/fn/returns.php', 'pg_return_refund');
	$call = substr($body, (int) strpos($body, 'erp_store_credit_given('), 220);

	pg_assert_contains("'order_id'   => (int) \$return['order_id']", $call);
}

function test_erp_store_credit_refund_cancel_reverses_the_rest()
{
	$body = erp_store_credit_refund_body('includes/erp/settlement.php', 'erp_unsettle_gift_card');

	pg_assert_true(strpos($body, "'amount' => (int) \$credit['left']") !== false, 'what is left is reversed');
	pg_assert_true(strpos($body, "'amount_base' => (int) \$credit['left_base']") !== false, 'with its base value');
}

// The first plain read of a transaction fixes what the later ones see, so the
// account is locked before it: a receipt and a refund given as store credit
// at the same moment each count what the other committed.
function test_erp_store_credit_refund_locks_before_the_first_plain_read()
{
	$account = "erp_lock_rows('erp_accounts'";
	$places = array(
		array('/includes/erp/cash.php', 'erp_post_receipt', array('erp_tx_begin()', $account, 'erp_till_outflow_refusal(', 'erp_cash_post(')),
		array('/includes/erp/settlement.php', 'erp_settlement_allocate', array('erp_tx_begin()', $account, "WHERE doc_type = 'cancel'", 'erp_store_credit_catch_up(')),
		array('/includes/fn/returns.php', 'pg_return_refund', array('SELECT account_id FROM erp_invoices', 'erp_tx_begin()', $account, 'erp_store_credit_given(')),
	);

	foreach ($places as $place) {
		$code = (string) file_get_contents(dirname(__DIR__) . '/pinegrap' . $place[0]);
		$from = strpos($code, 'function ' . $place[1] . '(');
		pg_assert_true($from !== false, $place[1]);
		$body = substr($code, (int) $from, (int) strpos($code, "\n}\n", (int) $from) - (int) $from);
		$at = 0;

		foreach ($place[2] as $part) {
			$found = strpos($body, $part, $at);
			pg_assert_true($found !== false, $place[1] . ': ' . $part);
			$at = (int) $found;
		}
	}
}
