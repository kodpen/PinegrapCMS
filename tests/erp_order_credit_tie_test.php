<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for store credit given for a cancelled order while no receipt is tied
 * to it (includes/erp/order_credit_tie.php): how much stays on the account,
 * which receipts are offered as the order's payment, and that nothing is
 * posted before a person picks one.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

function erp_order_credit_tie_test_body($file, $function)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . ' exists');

	return substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);
}

function erp_order_credit_tie_test_receipt($id, $amount, $currency = 'TRY', $base = null)
{
	return array('id' => $id, 'cash_account_id' => 1, 'doc_date' => '2026-12-20', 'amount' => $amount, 'currency' => $currency, 'amount_base' => ($base === null) ? $amount : $base, 'description' => '');
}

function test_erp_order_credit_stays()
{
	pg_assert_same(10000, erp_order_credit_stays(-10000, 0, 10000), 'the sale is off the account, its receipt is not');
	pg_assert_same(10000, erp_order_credit_stays(0, 10000, 10000), 'the unpaid invoice still stands against the receipt');
	pg_assert_same(7000, erp_order_credit_stays(3000, 10000, 7000), 'a part of the payment was tied');
	pg_assert_same(0, erp_order_credit_stays(10000, 10000, 10000), 'the payment was never recorded');
	pg_assert_same(0, erp_order_credit_stays(0, 0, 10000), 'no credit');
	pg_assert_same(4000, erp_order_credit_stays(-4000, 0, 10000), 'less credit than was given');
	pg_assert_same(10000, erp_order_credit_stays(-500000, 0, 10000), 'other sales\' credit is left out');
}

function test_erp_order_credit_fitting()
{
	$ids = function ($receipts, $missing, $gap, $currency = 'TRY', $rate = 1.0) {
		return array_column(erp_order_credit_fitting($receipts, $missing, $gap, $currency, $rate), 'id');
	};
	$receipts = array(
		erp_order_credit_tie_test_receipt(9, 4000),
		erp_order_credit_tie_test_receipt(8, 25000),
		erp_order_credit_tie_test_receipt(7, 10000),
		erp_order_credit_tie_test_receipt(6, 7000),
	);

	pg_assert_same(array(7, 9, 6), $ids($receipts, 10000, 10000), 'the exact one first; more than the order took is left out');
	pg_assert_same(array(7, 6, 9), $ids($receipts, 10000, 7000), '30.00 went back in money: the receipt is of the whole payment');
	pg_assert_same(array(), $ids(array($receipts[1]), 10000, 10000), 'none fits');
	pg_assert_same(array(3), $ids(array(erp_order_credit_tie_test_receipt(3, 10000, 'EUR', 360000)), 10000, 10000, 'EUR', 35.0), 'in the order\'s currency');
	pg_assert_same(array(4), $ids(array(erp_order_credit_tie_test_receipt(4, 350000)), 10000, 10000, 'EUR', 35.0), 'collected in the home currency');
	pg_assert_same(array(), $ids($receipts, 10000, 10000, 'EUR', 0.0), 'no rate, no answer');
	pg_assert_same(5, count($ids(array_fill(0, 9, $receipts[0]), 10000, 10000)), 'a handful at most');
}

// The card asks; nothing in the step runs by itself, and a clerk without the
// cash right or a read-only accountant gets no button.
function test_erp_order_credit_step()
{
	$untied = array('account_id' => 5, 'stays' => 10000, 'receipts' => array(array('description' => 'POS 42', 'currency' => '') + erp_order_credit_tie_test_receipt(7, 10000)));

	$step = erp_order_credit_step($untied, true);
	pg_assert_same('ready', $step['state']);
	pg_assert_same('', $step['action'], 'the choice is the person\'s');
	pg_assert_same(array('receipt_tie:7'), array_column($step['choices'], 'action'));
	pg_assert_contains('POS 42', $step['choices'][0]['confirm'], 'what the receipt says of itself');
	pg_assert_same('edit_erp_account.php?id=5', $step['links'][0]['url']);
	pg_assert_same(false, isset(erp_order_flow_readonly_step($step)['choices']), 'read-only');

	$step = erp_order_credit_step($untied, false);
	pg_assert_same('blocked', $step['state'], 'without the cash right');
	pg_assert_same(array(), $step['choices']);

	$step = erp_order_credit_step(array('receipts' => array()) + $untied, true);
	pg_assert_same('blocked', $step['state'], 'no receipt fits');
	pg_assert_same(array(), $step['choices']);
}

// The refund says what stays on the account; the tie locks till, movement and
// account in the order of every ERP write and is one transaction with the entry.
function test_erp_order_credit_tie_is_wired()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	$given = strpos($screen, 'pg_credit_refund_cancelled_order($order_id');
	pg_assert_true(($given !== false) && (strpos($screen, 'erp_order_credit_message($order_id)', (int) $given) !== false), 'said after the refund');

	pg_assert_contains('erp_order_credit_untied($order_id)', erp_order_credit_tie_test_body('includes/erp/order_flow.php', 'erp_order_flow_state'));
	pg_assert_contains('erp_order_credit_tie(', erp_order_credit_tie_test_body('includes/erp/order_flow.php', 'erp_order_flow_run'));

	$body = erp_order_credit_tie_test_body('includes/erp/order_credit_tie.php', 'erp_order_credit_tie');
	$at = 0;

	foreach (array('= erp_order_invoice_lock(', 'erp_tx_begin()', "'erp_cash_accounts'", "'erp_cash_transactions'", "'erp_accounts'", 'erp_order_credit_untied(', 'AND order_id = 0', 'erp_store_credit_catch_up(', 'erp_tx_commit()', 'erp_order_invoice_lock($order_id, false)') as $step) {
		$found = strpos($body, $step, $at);
		pg_assert_true($found !== false, $step . ' in its place');
		$at = (int) $found;
	}
}
