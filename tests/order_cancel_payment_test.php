<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what cancelling an order does to the money its payment took
 * (includes/fn/ecommerce.php, pg_order_cancel_payment_plan()): the order
 * screen's cancel window and process_order_cancellation() both decide by it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_cancel_payment_void_untouched_payment()
{
	pg_assert_same(
		array('action' => 'void', 'remaining' => 10000, 'refunded' => 0),
		pg_order_cancel_payment_plan(10000, 0, 'Credit/Debit Card', true, 'iyzipay', true),
		'a card payment nothing was refunded of is voided');
}

function test_order_cancel_payment_fully_refunded()
{
	pg_assert_same(
		array('action' => 'none', 'remaining' => 0, 'refunded' => 10000),
		pg_order_cancel_payment_plan(10000, 10000, 'Credit/Debit Card', true, 'iyzipay', true),
		'money given back in full: no void, nothing to flag');
	pg_assert_same(
		array('action' => 'none', 'remaining' => 0, 'refunded' => 10000),
		pg_order_cancel_payment_plan('10000', '10000', 'PayPal Express', true, '', false),
		'a method without a driver, refunded in full: nothing to flag');
	pg_assert_same(
		'none',
		pg_order_cancel_payment_plan(10000, 12000, 'Credit/Debit Card', true, 'iyzipay', true)['action'],
		'more refunded than the total never leaves money to return');
}

function test_order_cancel_payment_partly_refunded()
{
	// A void takes no amount and reverses the whole payment, so a payment
	// that was partly given back already is left to the operator.
	pg_assert_same(
		array('action' => 'manual', 'remaining' => 6000, 'refunded' => 4000),
		pg_order_cancel_payment_plan(10000, 4000, 'Credit/Debit Card', true, 'iyzipay', true),
		'partly refunded: the rest is flagged, not voided');
}

function test_order_cancel_payment_manual()
{
	pg_assert_same('manual', pg_order_cancel_payment_plan(10000, 0, 'Credit/Debit Card', true, 'iyzipay', false)['action'], 'auto refund off');
	pg_assert_same('manual', pg_order_cancel_payment_plan(10000, 0, 'Credit/Debit Card', false, 'iyzipay', true)['action'], 'no transaction id');
	pg_assert_same('manual', pg_order_cancel_payment_plan(10000, 0, 'PayPal Express', true, '', true)['action'], 'no driver can cancel');
}

function test_order_cancel_payment_nothing_taken()
{
	pg_assert_same('none', pg_order_cancel_payment_plan(0, 0, 'Credit/Debit Card', true, 'iyzipay', true)['action'], 'a free order');
	pg_assert_same('none', pg_order_cancel_payment_plan(10000, 0, 'Offline Payment', false, '', true, 0)['action'], 'a bank transfer that never arrived');
	pg_assert_same('none', pg_order_cancel_payment_plan(10000, 0, '', false, '', true)['action'], 'no payment method');
	pg_assert_same(10000, pg_order_cancel_payment_plan(10000, 0, 'Offline Payment', false, '', true, 0)['remaining'], 'what is left is still reported');
}

function test_order_cancel_payment_bank_transfer_paid()
{
	// A bank transfer the operator marked as received (paid_at set) is money
	// the customer is owed back: pg_order_cancel_refund_owed() counts it, so
	// the cancellation flags it.
	pg_assert_same(
		array('action' => 'manual', 'remaining' => 899880, 'refunded' => 0),
		pg_order_cancel_payment_plan(899880, 0, 'Offline Payment', false, '', false, 1793000000),
		'a received bank transfer is flagged');
	pg_assert_same(
		array('action' => 'manual', 'remaining' => 6000, 'refunded' => 4000),
		pg_order_cancel_payment_plan(10000, 4000, 'Offline Payment', false, '', true, 1793000000),
		'a received bank transfer partly sent back: the rest is flagged');
	pg_assert_same('none', pg_order_cancel_payment_plan(10000, 10000, 'Offline Payment', false, '', true, 1793000000)['action'], 'sent back in full');
	// A row without paid_at (a schema before the column) cannot tell, so its
	// payment counts as arrived, as pg_order_cancel_refund_owed() reads it.
	pg_assert_same('manual', pg_order_cancel_payment_plan(10000, 0, 'Offline Payment', false, '', false)['action'], 'paid_at unknown');
}

function test_order_cancel_payment_pending_method_unpaid()
{
	// A payment its service left pending (paid_at 0) was not taken: no flag.
	pg_assert_same('none', pg_order_cancel_payment_plan(10000, 0, 'PayPal Checkout', true, 'paypal', false, 0)['action'], 'pending, auto refund off');
	pg_assert_same('manual', pg_order_cancel_payment_plan(10000, 0, 'PayPal Checkout', true, 'paypal', false, 1793000000)['action'], 'settled, auto refund off');
	pg_assert_same('void', pg_order_cancel_payment_plan(10000, 0, 'PayPal Checkout', true, 'paypal', true, 0)['action'], 'a driver still cancels what it holds');
	pg_assert_same('manual', pg_order_cancel_payment_plan(10000, 0, 'Credit/Debit Card', true, '', false, 0)['action'], 'paid_at 0 of another method means nothing');
}

function test_order_cancel_payment_stripe_processing_unpaid()
{
	// The order's transaction id tells a Stripe payment still processing
	// from a card order of another gateway.
	pg_assert_same('none', pg_order_cancel_payment_plan(10000, 0, 'Credit/Debit Card', 'pi_3PqXyZ', 'stripe', false, 0)['action'], 'processing, auto refund off');
	pg_assert_same('void', pg_order_cancel_payment_plan(10000, 0, 'Credit/Debit Card', 'pi_3PqXyZ', 'stripe', true, 0)['action'], 'the driver still tries to cancel it');
	pg_assert_same('manual', pg_order_cancel_payment_plan(10000, 0, 'Credit/Debit Card', 'pi_3PqXyZ', 'stripe', false, 1793000000)['action'], 'settled, auto refund off');
	pg_assert_same('manual', pg_order_cancel_payment_plan(10000, 0, 'Credit/Debit Card', 'ch_1', '', false, 0)['action'], 'a classic charge with paid_at 0');
}

// Money the books say went back before the cancel is a refund of a part: a
// void would give the whole payment back once more.
function test_order_cancel_payment_part_paid_back_by_hand()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php';
	$void = pg_order_cancel_payment_plan(11985, 0, 'Credit/Debit Card', true, 'iyzipay', true);

	pg_assert_same(array('action' => 'manual', 'remaining' => 7990, 'refunded' => 3995), pg_order_cancel_plan_paid_back($void, 3995), 'a part went back: the rest by hand');
	pg_assert_same(array('action' => 'none', 'remaining' => 0, 'refunded' => 11985), pg_order_cancel_plan_paid_back($void, 11985), 'all went back');
	pg_assert_same(array('action' => 'none', 'remaining' => 0, 'refunded' => 11985), pg_order_cancel_plan_paid_back($void, 20000), 'never more than the payment');
	pg_assert_same($void, pg_order_cancel_plan_paid_back($void, 0), 'nothing went back: voided as ever');
	pg_assert_same(array('action' => 'none', 'remaining' => 0, 'refunded' => 10000), pg_order_cancel_plan_paid_back(pg_order_cancel_payment_plan(10000, 4000, 'Offline Payment', false, '', true, 1793000000), 6000), 'beside an earlier refund');
}

// Every door reads the one plan, and a payment written down while the order
// was being cancelled is looked for again before the service is asked.
function test_order_cancel_payment_one_plan_for_every_door()
{
	pg_assert_contains('pg_order_cancel_paid_back($order, $plan)', pg_test_function_source('pg_order_cancel_settle'));
	$cancel = pg_test_function_source('process_order_cancellation_locked');
	$lock = strpos($cancel, 'pg_payment_refund_locks_take(array($void_lock), 0)');
	$again = strpos($cancel, 'pg_order_cancel_paid_back($order, $payment_plan)');
	pg_assert_true(($lock !== false) && ($again > $lock) && ($again < strpos($cancel, "pg_payment_call(\$cancel_driver, 'cancel'")), 'under the lock, before the call');
	require_once PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php';
	pg_assert_contains('pg_order_cancel_settle(', pg_test_function_source('pg_refund_elsewhere_cancel'), 'the question about money on another invoice');
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
	pg_assert_contains('api_orders_cancel_money_refused(true, pg_order_cancel_settle($order))', $api, 'the Site API');
}

// The Orders list said "send the amount back" of a payment a part of which
// had gone back, and named no sum.
function test_order_cancel_payment_list_names_what_is_left()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php';
	$order = array('id' => 5, 'charged_currency' => '');

	pg_assert_contains(pg_order_money($order, 7990), pg_order_cancel_left_text($order, array('payment_left' => 7990, 'payment_back' => 3995)), 'a part went back');
	pg_assert_same('', pg_order_cancel_left_text($order, array('payment_left' => 11985, 'payment_back' => 0)), 'the whole payment');
	pg_assert_same('', pg_order_cancel_left_text($order, array('payment_left' => 0, 'payment_back' => 11985)), 'nothing is left');
	pg_assert_same('', pg_order_cancel_left_text($order, array()), 'an order that was not cancelled');

	foreach (array('cancel_order.php', 'edit_orders.php') as $file) {
		pg_assert_contains('pg_order_cancel_left_text($', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// The measure behind it, with the ERP switched off since and from a row that
// does not say in which currency the order was charged; and Restore, which
// refuses an order whose whole payment a till gave back.
function test_order_cancel_payment_measure_outlives_the_erp()
{
	if (!function_exists('exec')) {
		return;
	}

	$dir = sys_get_temp_dir() . '/pgocpb' . getmypid();
	@mkdir($dir . '/includes/erp', 0777, true);
	file_put_contents($dir . '/includes/erp/bootstrap.php', '<?php $GLOBALS["loaded"] = true;');
	file_put_contents($dir . '/includes/erp/paid_back_apart.php', '<?php function erp_order_paid_back_apart() { return array("apart" => 0, "waits" => 0); }');
	file_put_contents($dir . '/run.php', "<?php\ndefine('PG_FUNCTIONS_DIR', " . var_export($dir, true) . ");\ndefine('ERP_ENABLED', false);\n" . <<<'STUBS'
function pg_schema_has() { return true; }
function pg_order_charged_ready() { return true; }
function db_value($sql) { return $GLOBALS['out'] > 0 ? 1 : null; }
function db_item($sql) { return array('charged_currency' => 'EUR', 'charged_rate' => '2.0', 'order_date' => 5); }
function erp_base_currency() { return 'USD'; }
function erp_order_invoice_currency($order, $base) { return array('currency' => $order['charged_currency'], 'rate' => (float) $order['charged_rate']); }
function erp_store_credit_receipts($id, $currency, $rate) { $GLOBALS['asked'] = array($id, $currency, $rate); return array(3 => array('out' => $GLOBALS['out'])); }
function erp_store_credit_refunded() { return 0; }
function pg_order_cancel_refund_owed($order) { return array('payment' => $order['total'], 'gift_card' => 0, 'total' => $order['total']); }

STUBS
		. pg_test_function_source('pg_credit_refund_sent_part') . "\n" . pg_test_function_source('pg_credit_refund_cancel_owed') . "\n" . pg_test_function_source('pg_order_refunded_in_full')
		. "\n\$said = array();\nforeach (array(0, 4000, 10000) as \$out) {\n\t\$order = array('id' => 5, 'total' => 10000, 'charged_currency' => 'EUR');\n"
		. "\t\$said[] = array(pg_credit_refund_cancel_owed(\$order, pg_order_cancel_refund_owed(\$order))['sent'], \$loaded ?? false, pg_order_refunded_in_full(\$order));\n}\necho json_encode(array(\$said, \$asked));");
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($dir . '/run.php') . ' 2>&1', $lines);
	unlink($dir . '/run.php');
	unlink($dir . '/includes/erp/bootstrap.php');
	unlink($dir . '/includes/erp/paid_back_apart.php');
	rmdir($dir . '/includes/erp');
	rmdir($dir . '/includes');
	rmdir($dir);

	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answered: ' . implode("\n", $lines));
	pg_assert_same(array(0, false, false), $out[0][0], 'no payment out: the ERP is not loaded');
	pg_assert_same(array(4000, true, false), $out[0][1], 'a part: still to restore');
	pg_assert_same(array(10000, true, true), $out[0][2], 'all of it: not restored');
	pg_assert_same(array(5, 'EUR', 2), array($out[1][0], $out[1][1], (int) $out[1][2]), 'at the order\'s own rate');
}

// What an order can still give back, for a cancel and for the rest of a
// return: what its ERP card paid back is off, a payment that records a refund
// of the order comes off once.
function test_order_refund_left_takes_off_what_the_erp_card_paid_back()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');

	$read = pg_test_php_run(pg_test_function_source('pg_credit_refund_sent_part') . pg_test_function_source('pg_order_refund_left') . '
		function pg_credit_refund_cancel_owed($order, $owed) { return array("sent" => pg_credit_refund_sent_part($order["out"], $order["refunded_amount"], 0, $owed["payment"])); }
		$left = function ($out, $refunded) { return array_values(pg_order_refund_left(array("id" => 5, "out" => $out, "refunded_amount" => $refunded), 9330 - $refunded)); };
		echo json_encode(array($left(0, 2165), $left(2165, 2165), $left(4330, 2165), $left(9330, 2165)));');

	pg_assert_same(array(array(7165, 0), array(7165, 0), array(5000, 2165), array(0, 7165)), $read);
	pg_assert_contains('pg_order_refund_left(', pg_test_function_source('pg_order_cancel_paid_back'));
	pg_assert_contains('pg_order_refund_left(', pg_test_function_source('pg_return_refund_plan'));
}
