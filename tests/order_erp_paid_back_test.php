<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What View Order says of money paid back from the order's ERP card
 * (includes/fn/order_erp_paid_back.php): such a payment moves no
 * refunded_amount, so the order read "Paid" and nothing named it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_erp_paid_back.php');

/**
 * pg_order_erp_paid_back() over the given facts: the payment out is there or
 * not, what the order's ERP card paid back, the same in the order's currency,
 * and the store credit among its refunds.
 */
function order_erp_paid_back_test_amount(array $facts, array $order = array())
{
	$run = <<<'RUN'
namespace PgOrderErpPaidBack;
function pg_schema_has($table, $column) { return true; }
function db_value($sql) { return $GLOBALS['facts']['any'] ? '1' : null; }
function erp_order_paid_back($id) { return $GLOBALS['facts']['back']; }
function erp_base_currency() { return 'USD'; }
function erp_order_invoice_currency($order, $base) { return array('currency' => $order['charged_currency'] ?: $base, 'rate' => 1.1); }
function erp_store_credit_receipts($id, $currency, $rate) { return array(5 => array('out' => $GLOBALS['facts']['own'][$currency] ?? 0)); }
function erp_store_credit_refunded($id) { return $GLOBALS['facts']['credit'] ?? 0; }
function erp_order_paid_back_apart($order, $currency, $rate) { return array('apart' => $GLOBALS['facts']['apart'] ?? 0, 'waits' => 0); }
function pg_credit_refund_sent_part($out, $refunded, $credit, $owed, $told) { return max(0, min($owed, max($told['apart'], $out - max(0, $refunded - max(0, $credit))))); }
RUN;
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_erp_paid_back.php');
	$source = preg_replace(array('/^<\?php/', '/^\s*require_once\(.*\);\s*$/m'), '', $source);
	$code = '$facts = json_decode($argv[1], true); define("PG_FUNCTIONS_DIR", ""); eval($argv[2]); echo \PgOrderErpPaidBack\pg_order_erp_paid_back(json_decode($argv[3], true));';
	$facts += array('any' => true);
	$order += array('id' => 7, 'refunded_amount' => 0, 'charged_currency' => '');

	return trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(json_encode($facts)) . ' '
		. escapeshellarg($run . $source) . ' ' . escapeshellarg(json_encode($order)) . ' 2>&1'));
}

function test_order_erp_paid_back_counts_what_the_order_does_not()
{
	$usd = function ($amount) { return array('amount' => $amount, 'currency' => 'USD', 'whole' => false); };

	pg_assert_same('3995', order_erp_paid_back_test_amount(array('back' => $usd(3995))), 'a part');
	pg_assert_same('0', order_erp_paid_back_test_amount(array('any' => false, 'back' => $usd(3995))), 'no payment out: the ERP is not asked');
	pg_assert_same('0', order_erp_paid_back_test_amount(array('back' => $usd(0))), 'an order without an invoice');
	pg_assert_same('0', order_erp_paid_back_test_amount(array('back' => $usd(3995)), array('refunded_amount' => 3995)), 'the payment records a refund the order counts');
	pg_assert_same('3995', order_erp_paid_back_test_amount(array('back' => $usd(3995), 'apart' => 3995), array('refunded_amount' => 3995)), 'a refund made after the payment, which no till shows yet');
	pg_assert_same('2000', order_erp_paid_back_test_amount(array('back' => $usd(5995)), array('refunded_amount' => 3995)), 'a refund and a payment beyond it');
	pg_assert_same('3995', order_erp_paid_back_test_amount(array('back' => $usd(3995), 'credit' => 1000), array('refunded_amount' => 1000)), 'store credit is no payment out');
}

function test_order_erp_paid_back_is_in_the_orders_currency()
{
	pg_assert_same('3995', order_erp_paid_back_test_amount(
		array('back' => array('amount' => 4395, 'currency' => 'USD', 'whole' => false), 'own' => array('EUR' => 3995)),
		array('charged_currency' => 'EUR')), 'paid back from a till in another currency');
}

function test_order_erp_paid_back_names_the_sum()
{
	pg_assert_same('', pg_order_erp_paid_back_text(0, '$0.00'));
	pg_assert_same('$39.95 of this order\'s money was already paid back to the customer from the ERP.', pg_order_erp_paid_back_text(3995, '$39.95'));
}
