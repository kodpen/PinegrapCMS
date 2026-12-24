<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refund of money that already pays another invoice
 * (pinegrap/includes/fn/refund_money_elsewhere.php): how much of it that is,
 * in which currency, when the panel and the API still have to be told yes,
 * and that every door that gives an order's money back asks.
 *
 * Run: php tools/test.php refund_money_elsewhere
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_bulk.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

function refund_elsewhere_test_receipt($amount, $own, array $others)
{
	return array('currency' => 'USD', 'amount' => $amount, 'amount_base' => $amount, 'own' => $own, 'foreign' => false, 'others' => array_map(function ($other) {
		return array('id' => $other[0], 'full_number' => $other[1], 'amount' => $other[2]);
	}, $others));
}

function refund_elsewhere_test_order($total, $refunded = 0)
{
	return array('currency' => 'USD', 'rate' => 1.0, 'total' => $total, 'refunded' => $refunded);
}

function refund_elsewhere_test_refund($amount)
{
	return array('amount' => $amount, 'currency' => 'USD', 'amount_base' => $amount, 'payout' => false);
}

function test_refund_elsewhere_part_counts_what_is_gone()
{
	pg_assert_same(0, pg_refund_elsewhere_part(10000, 0, 4000, 6000), '100 paid, 40 elsewhere: 60 is there');
	pg_assert_same(1000, pg_refund_elsewhere_part(10000, 0, 4000, 7000));
	pg_assert_same(4000, pg_refund_elsewhere_part(10000, 0, 4000, 10000));
	pg_assert_same(4000, pg_refund_elsewhere_part(10000, 6000, 4000, 4000), 'the 60 went back before');
	pg_assert_same(0, pg_refund_elsewhere_part(10000, 0, 0, 10000), 'nothing elsewhere');
	pg_assert_same(4000, pg_refund_elsewhere_part(10000, 0, 4000, 20000), 'never more than stands there');
}

function test_refund_elsewhere_a_freed_receipt_on_another_invoice()
{
	$receipt = refund_elsewhere_test_receipt(10000, 0, array(array(7, 'B-2', 4000)));
	$found = pg_refund_elsewhere_count(array($receipt), refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(10000));

	pg_assert_same(4000, $found['amount']);
	pg_assert_same('USD', $found['currency']);
	pg_assert_same(array(array('amount' => 4000, 'id' => 7, 'full_number' => 'B-2')), $found['invoices']);
	pg_assert_same(0, pg_refund_elsewhere_count(array($receipt), refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(6000))['amount']);
	pg_assert_same(0, pg_refund_elsewhere_count(array(refund_elsewhere_test_receipt(10000, 0, array())), refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(10000))['amount'], 'freed and still unallocated');
	pg_assert_same(0, pg_refund_elsewhere_count(array(), refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(10000))['amount'], 'no receipt');
}

function test_refund_elsewhere_a_receipt_of_several_orders()
{
	$others = array(array(8, 'C-3', 20000));

	pg_assert_same(0, pg_refund_elsewhere_count(array(refund_elsewhere_test_receipt(30000, 10000, $others)), refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(10000))['amount'],
		'this order\'s 100.00 stands on its own invoice');

	$moved = refund_elsewhere_test_receipt(30000, 6000, array(array(9, 'D-4', 4000), array(8, 'C-3', 20000)));
	$found = pg_refund_elsewhere_count(array($moved), refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(10000));

	pg_assert_same(4000, $found['amount']);
	pg_assert_same(array('D-4'), array_column($found['invoices'], 'full_number'), 'the newest allocation, not the other customer order');
	pg_assert_same(0, pg_refund_elsewhere_count(array(refund_elsewhere_test_receipt(9000, 4000, array(array(5, 'E-5', 5000)))), refund_elsewhere_test_order(4000), array(), refund_elsewhere_test_refund(4000))['amount']);
}

function test_refund_elsewhere_money_of_another_order_here()
{
	$foreign = array('foreign' => true) + refund_elsewhere_test_receipt(10000, 4000, array(array(3, 'A-1', 6000)));

	pg_assert_same(0, pg_refund_elsewhere_count(array($foreign), refund_elsewhere_test_order(4000), array(), refund_elsewhere_test_refund(4000))['amount']);
}

function test_refund_elsewhere_what_went_back_already()
{
	$receipts = array(refund_elsewhere_test_receipt(10000, 0, array(array(7, 'B-2', 4000))));
	$paid_out = array(array('currency' => 'USD', 'amount' => 6000, 'amount_base' => 6000));

	pg_assert_same(1000, pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000), $paid_out, refund_elsewhere_test_refund(1000))['amount'], 'given back from the till only');
	pg_assert_same(4000, pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000, 6000), $paid_out, refund_elsewhere_test_refund(4000))['amount'], 'one refund known twice counts once');
	pg_assert_same(0, pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000, 10000), array(), array('payout' => true) + refund_elsewhere_test_refund(10000))['amount'], 'the payment records a refund made already');
	pg_assert_same(4000, pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000), array(), array('payout' => true) + refund_elsewhere_test_refund(10000))['amount'], 'the payment is the refund');
}

function test_refund_elsewhere_counts_in_the_currency_received()
{
	// 100.00 EUR paid with 112.00 USD at 1.10: 40 % of it stands elsewhere.
	$receipts = array(refund_elsewhere_test_receipt(11200, 0, array(array(7, 'B-2', 4480))));
	$order = array('currency' => 'EUR', 'rate' => 1.1, 'total' => 10000, 'refunded' => 0);
	$refund = array('amount' => 7000, 'currency' => 'EUR', 'amount_base' => 0, 'payout' => false);
	$found = pg_refund_elsewhere_count($receipts, $order, array(), $refund);

	pg_assert_same(array(1120, 'USD'), array($found['amount'], $found['currency']));
	pg_assert_same(0, pg_refund_elsewhere_count($receipts, $order, array(), array('amount' => 6000) + $refund)['amount']);

	$euro = array('currency' => 'EUR') + refund_elsewhere_test_receipt(10000, 0, array(array(7, 'B-2', 4000)));
	pg_assert_same('EUR', pg_refund_elsewhere_count(array($euro), $order, array(), array('amount' => 10000) + $refund)['currency']);

	// Two currencies: the order's own.
	$euro_half = array('currency' => 'EUR', 'amount_base' => 5500) + refund_elsewhere_test_receipt(5000, 5000, array());
	$dollar_half = refund_elsewhere_test_receipt(5500, 0, array(array(7, 'B-2', 5500)));
	$mixed = pg_refund_elsewhere_count(array($euro_half, $dollar_half), $order, array(), array('amount' => 10000) + $refund);
	pg_assert_same(array(5000, 'EUR'), array($mixed['amount'], $mixed['currency']));
}

function test_refund_elsewhere_when_it_is_asked()
{
	$found = array('amount' => 4000, 'currency' => 'USD', 'invoices' => array());

	pg_assert_same(true, pg_refund_elsewhere_asks($found, null));
	pg_assert_same(true, pg_refund_elsewhere_asks($found, false));
	pg_assert_same(false, pg_refund_elsewhere_asks($found, true), 'an application\'s yes');
	pg_assert_same(false, pg_refund_elsewhere_asks($found, 4000), 'the amount the screen named');
	pg_assert_same(true, pg_refund_elsewhere_asks($found, 3000), 'another amount by now asks again');
	pg_assert_same(false, pg_refund_elsewhere_asks(array('amount' => 0) + $found, null));

	pg_assert_same(4000, pg_refund_elsewhere_posted(array('confirm_money_elsewhere' => '4000')));

	foreach (array('', '0', '-1', '1x', array('4000')) as $value) {
		pg_assert_same(null, pg_refund_elsewhere_posted(array('confirm_money_elsewhere' => $value)));
	}
}

function test_refund_elsewhere_erp_off_asks_nothing()
{
	if (defined('ERP_ENABLED') && ERP_ENABLED) {
		return;
	}

	pg_assert_same(0, pg_refund_elsewhere(1, 10000)['amount']);
}

function test_refund_elsewhere_the_same_form_goes_again()
{
	$markup = pg_refund_elsewhere_markup(array('screen' => 'view_order.php', 'id' => 5, 'amount' => 4000, 'question' => 'Q "x"', 'title' => 'T', 'button' => 'B',
		'post' => array('id' => '5', 'refund_qty' => array('12' => '1', 'a"b' => '2'), 'refund_message' => '<b>')), '<input name="token">');

	pg_assert_true(strpos($markup, 'action="view_order.php"') !== false);
	pg_assert_true(strpos($markup, 'name="refund_qty[12]" value="1"') !== false);
	pg_assert_true(strpos($markup, 'name="refund_qty[a&quot;b]"') !== false);
	pg_assert_true(strpos($markup, 'value="&lt;b&gt;"') !== false);
	pg_assert_true(strpos($markup, 'name="confirm_money_elsewhere" value="4000"') !== false);
	pg_assert_same('', pg_refund_elsewhere_markup(null, ''));
}

function test_refund_elsewhere_every_door_asks()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$doors = array(
		'includes/fn/returns.php' => "pg_refund_elsewhere_asks(\$elsewhere, \$options['money_elsewhere'] ?? null)",
		'includes/fn/order_refund.php' => "pg_refund_elsewhere_asks(\$plan['elsewhere'], \$ask['money_elsewhere'] ?? null)",
		'view_order.php' => "'money_elsewhere' => pg_refund_elsewhere_posted(\$_POST)",
		'includes/fn/ecommerce.php' => 'pg_refund_elsewhere_asks($elsewhere, $money_elsewhere)',
		'add_erp_receipt.php' => 'pg_refund_elsewhere_asks($refund_elsewhere, pg_refund_elsewhere_posted($_POST))',
		'includes/fn/store_credit_refunds.php' => 'pg_refund_elsewhere_asks($elsewhere, $money_elsewhere)',
		'includes/fn/order_refund_processed.php' => 'pg_refund_elsewhere_asks($elsewhere, $money_elsewhere)',
		'includes/payments/callback.php' => 'pg_payment_notify_elsewhere($outcome, $answer, $order)',
	);

	foreach ($doors as $file => $question) {
		pg_assert_true(strpos((string) file_get_contents($root . $file), $question) !== false, $file);
	}
}

function test_refund_elsewhere_bulk_cancel_names_the_orders_left()
{
	$left = pg_order_bulk_left_texts('cancel', array('money_elsewhere' => array('1007')));

	pg_assert_contains('already pays another invoice', $left[0]['text']);
	pg_assert_contains('#1007', $left[0]['text']);
	pg_assert_same(false, $left[0]['error']);
}

function test_refund_elsewhere_names_the_currency()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) $text['vars'] as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function erp_money_out_currency($amount, $code) { return ($code === 'CHF') ? number_format($amount / 100, 2) . ' CHF' : '$' . number_format($amount / 100, 2); }
require $pg_dir . '/includes/fn/refund_money_elsewhere.php';
$found = array('amount' => 1000, 'currency' => 'CAD', 'invoices' => array(array('id' => 7, 'full_number' => 'B-2', 'amount' => 4000)));
echo json_encode(array('text' => pg_refund_elsewhere_text($found), 'franc' => pg_refund_elsewhere_money(1000, 'CHF')));
PHP
	);

	pg_assert_contains('$10.00 CAD of the money to be given back already pays another invoice: B-2 ($40.00 CAD).', $run['text'] ?? json_encode($run));
	pg_assert_same('10.00 CHF', $run['franc'] ?? '', 'a code is not said twice');
}

// The yes opens nothing a refund itself is closed to: an app connected by
// sign-in over MCP is refused before the confirmation is read.
function test_refund_elsewhere_yes_keeps_the_money_gates()
{
	$routes = array();

	foreach (api_schema() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_same(true, $routes['returns.update']['moves_money'] ?? false, 'the whole route');
	pg_assert_same(true, $routes['orders.update']['moves_money_path'] ?? false);
	pg_assert_same(true, $routes['orders.refund.record']['moves_money_path'] ?? false);

	foreach (array('orders.php' => 'api_orders_cancel_money_gate($id);', 'order_payment_refund.php' => 'api_order_refund_money_gate();') as $file => $gate) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/' . $file);
		$asked = strpos($source, "\$params['confirm_money_elsewhere']");
		pg_assert_true(($asked !== false) && (strpos($source, $gate) !== false) && (strpos($source, $gate) < $asked), $file . ': the gate first');
	}
}
