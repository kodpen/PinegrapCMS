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

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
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

// One receipt of 385.90 paid an invoice of four orders. Goods worth 36.17 of
// one of them went back; that much was freed and pays a later invoice. The
// 349.73 still on the shared invoice is what the other three are worth.
function test_refund_elsewhere_money_of_the_other_orders_of_the_invoice()
{
	$receipt = function ($others) {
		$row = refund_elsewhere_test_receipt(38590, 0, array(array(9, 'Z9', 3617)));

		return pg_refund_elsewhere_own_part($row, 34973, $others);
	};
	$asked = function ($others, $amount) use ($receipt) {
		return pg_refund_elsewhere_count(array($receipt($others)), refund_elsewhere_test_order(3617), array(), refund_elsewhere_test_refund($amount))['amount'];
	};

	pg_assert_same(3617, $asked(34973, 3617), 'all of the order\'s money pays the later invoice');
	pg_assert_same(0, $asked(34973 - 3617, 3617), 'its money still stands on the shared invoice');
	pg_assert_same(1000, $asked(34973 - 2617, 3617), 'a part of it does');
	pg_assert_same(38590, $receipt(0)['amount'], 'an invoice of its own: nothing is anybody else\'s');

	// Two receipts: the second pays what the first left of the others' worth.
	$others = 30000;
	$first = pg_refund_elsewhere_own_part(array('amount' => 20000, 'amount_base' => 24000, 'own' => 0), 20000, $others);
	$second = pg_refund_elsewhere_own_part(array('amount' => 15000, 'amount_base' => 18000, 'own' => 0), 15000, $others);

	pg_assert_same(array(0, 0, 0), array($first['amount'], $first['amount_base'], $first['own']));
	pg_assert_same(array(5000, 6000, 5000, 0), array($second['amount'], $second['amount_base'], $second['own'], $others));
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

// The same receipt with the allocation's own row, as the reader gives it.
function refund_elsewhere_test_allocated($currency, $amount, $amount_base, array $others)
{
	return array('currency' => $currency, 'amount' => $amount, 'amount_base' => $amount_base, 'own' => 0, 'foreign' => false, 'others' => array_map(function ($other) {
		return array('settlement' => $other[0], 'id' => $other[1], 'full_number' => $other[2], 'amount' => $other[3]);
	}, $others));
}

function test_refund_elsewhere_names_the_allocations_it_comes_off()
{
	$receipts = array(refund_elsewhere_test_allocated('USD', 10000, 10000, array(array(31, 9, 'INV-9', 1500), array(30, 7, 'INV-7', 2500))));
	$all = pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(10000));

	pg_assert_same(array(
		array('settlement' => 31, 'id' => 9, 'full_number' => 'INV-9', 'amount' => 1500, 'currency' => 'USD'),
		array('settlement' => 30, 'id' => 7, 'full_number' => 'INV-7', 'amount' => 2500, 'currency' => 'USD'),
	), $all['takes']);

	// 80.00 of 100.00: only 20.00 of what stands elsewhere goes back.
	$part = pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(8000));
	pg_assert_same(array(31 => 1500, 30 => 500), array_column($part['takes'], 'amount', 'settlement'), 'the newest first, no more than the refund takes');
	pg_assert_same(array(), pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000), array(), refund_elsewhere_test_refund(6000))['takes']);
}

function test_refund_elsewhere_takes_in_the_receipts_currency()
{
	// 80.00 GBP paid with 100.00 EUR; 40.00 EUR pays INV-7.
	$order = array('currency' => 'GBP', 'rate' => 1.25, 'total' => 8000, 'refunded' => 0);
	$euro = refund_elsewhere_test_allocated('EUR', 10000, 11000, array(array(30, 7, 'INV-7', 4000)));
	$found = pg_refund_elsewhere_count(array($euro), $order, array(), array('amount' => 8000, 'currency' => 'GBP', 'amount_base' => 0, 'payout' => false));
	pg_assert_same(array('EUR', 4000, 'EUR', 4000), array($found['currency'], $found['amount'], $found['takes'][0]['currency'], $found['takes'][0]['amount']));

	// Paid in two currencies: the question is in the order's, what comes off
	// the invoice in the receipt's.
	$pound = refund_elsewhere_test_allocated('GBP', 4000, 5000, array());
	$half = refund_elsewhere_test_allocated('EUR', 5000, 5000, array(array(30, 7, 'INV-7', 5000)));
	$mixed = pg_refund_elsewhere_count(array($pound, $half), $order, array(), array('amount' => 6000, 'currency' => 'GBP', 'amount_base' => 0, 'payout' => false));
	pg_assert_same(array('GBP', 2000), array($mixed['currency'], $mixed['amount']));
	pg_assert_same(array(array('settlement' => 30, 'id' => 7, 'full_number' => 'INV-7', 'amount' => 2500, 'currency' => 'EUR')), $mixed['takes']);

	// Yen is held in hundredths too; no part of a yen comes off.
	$yen = refund_elsewhere_test_allocated('JPY', 1000000, 6700, array(array(30, 7, 'INV-7', 400000)));
	$dollars = array('currency' => 'USD', 'rate' => 1.0, 'total' => 6700, 'refunded' => 0);
	$part = pg_refund_elsewhere_count(array($yen), $dollars, array(), array('amount' => 5000, 'currency' => 'USD', 'amount_base' => 0, 'payout' => false));
	pg_assert_same(0, $part['takes'][0]['amount'] % 100, 'whole yen');
	pg_assert_same('JPY', $part['takes'][0]['currency']);
}

// 100.00 EUR taken at 1.10, half of it on INV-7. The free half goes back from
// a till in dollars, on a day with another rate.
function test_refund_elsewhere_counts_another_till_at_its_days_rate()
{
	$euro = array(refund_elsewhere_test_allocated('EUR', 10000, 11000, array(array(30, 7, 'INV-7', 5000))));
	$order = array('currency' => 'EUR', 'rate' => 1.1, 'total' => 10000, 'refunded' => 0);
	$pay = function ($dollars, $rate) { return array('amount' => $dollars, 'currency' => 'USD', 'amount_base' => $dollars, 'rate' => $rate, 'payout' => true); };

	pg_assert_same(0, pg_refund_elsewhere_count($euro, $order, array(), $pay(5750, 1.15))['amount'], '57.50 USD at 1.15 is the free half');
	pg_assert_same(1000, pg_refund_elsewhere_count($euro, $order, array(), $pay(6300, 1.05))['amount'], '63.00 USD at 1.05 is 60.00 EUR');
	pg_assert_same(1000, pg_refund_elsewhere_count($euro, $order, array($pay(5750, 1.15)), array('amount' => 1000, 'currency' => 'EUR', 'amount_base' => 1150, 'payout' => true))['amount'], 'after such a payment');
	pg_assert_same(0, pg_refund_elsewhere_count($euro, $order, array($pay(5750, 1.15)), array('gone' => true) + refund_elsewhere_test_refund(0))['amount'], 'nothing that went back pays INV-7');

	// 1,651 yen are 11.01 dollars, which read as 1,652: no yen to ask about.
	$yen = array(refund_elsewhere_test_allocated('JPY', 330100, 2311, array(array(30, 7, 'INV-7', 165000))));
	$order = array('currency' => 'JPY', 'rate' => 0.007, 'total' => 330100, 'refunded' => 0);
	pg_assert_same(0, pg_refund_elsewhere_count($yen, $order, array(), $pay(1101, 0.00666667))['amount'], 'a cent\'s rounding');
}

// What a refund that went through without the question left behind.
function test_refund_elsewhere_gone_is_what_went_back_and_still_pays()
{
	$receipts = array(refund_elsewhere_test_allocated('USD', 10000, 10000, array(array(30, 7, 'INV-7', 4000))));
	$gone = array('gone' => true) + refund_elsewhere_test_refund(0);

	pg_assert_same(4000, pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000, 10000), array(), $gone)['amount']);
	pg_assert_same(1000, pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000, 7000), array(), $gone)['takes'][0]['amount']);
	pg_assert_same(0, pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000, 6000), array(), $gone)['amount'], 'the 60.00 that was there');
	pg_assert_same(4000, pg_refund_elsewhere_count($receipts, refund_elsewhere_test_order(10000), array(), array('all' => true) + $gone)['amount'], 'a cancel that waits for its refund');

	$free = array(refund_elsewhere_test_allocated('USD', 10000, 10000, array()));
	pg_assert_same(0, pg_refund_elsewhere_count($free, refund_elsewhere_test_order(10000, 10000), array(), $gone)['amount'], 'taken off: nothing is left to say');
}

function test_refund_elsewhere_the_choice_a_form_carries()
{
	pg_assert_same(true, pg_refund_elsewhere_chosen(array('confirm_money_elsewhere' => '4000')), 'taken off unless the switch was turned off');
	pg_assert_same(false, pg_refund_elsewhere_chosen(array('money_elsewhere_stays' => '1')));
	pg_assert_same(true, pg_refund_elsewhere_chosen(array('money_elsewhere_stays' => '0')));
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
		'includes/fn/ecommerce.php' => "pg_refund_elsewhere_asks(\$plan['elsewhere'], \$money_elsewhere)",
		'add_erp_receipt.php' => 'pg_refund_elsewhere_asks($refund_elsewhere, pg_refund_elsewhere_posted($_POST))',
		'includes/fn/store_credit_refunds.php' => 'pg_refund_elsewhere_asks($elsewhere, $money_elsewhere)',
		'includes/fn/order_refund_processed.php' => 'pg_refund_elsewhere_asks($elsewhere, $money_elsewhere)',
		'includes/payments/callback.php' => 'pg_payment_notify_elsewhere($outcome, $answer, $order, $back)',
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
require $pg_dir . '/../tests/helpers/stand_in_files.php';
pg_test_stand_in_files(array('/includes/erp/bootstrap.php'));
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) $text['vars'] as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function erp_money_out_currency($amount, $code) { return ($code === 'CHF') ? number_format($amount / 100, 2) . ' CHF' : '$' . number_format($amount / 100, 2); }
require $pg_dir . '/includes/fn/refund_money_elsewhere.php';
$found = array('amount' => 1000, 'currency' => 'CAD', 'invoices' => array(array('id' => 7, 'full_number' => 'B-2', 'amount' => 4000)));
$found['takes'] = array(array('settlement' => 3, 'id' => 7, 'full_number' => 'B-2', 'amount' => 1000, 'currency' => 'CAD'));
$kept = array('screen' => 'view_return.php', 'id' => 5, 'amount' => 1000, 'post' => array(), 'title' => 'T', 'button' => 'B', 'question' => pg_refund_elsewhere_text($found, true), 'stays' => pg_refund_elsewhere_text($found, false));
echo json_encode(array('text' => pg_refund_elsewhere_text($found, true), 'stays' => pg_refund_elsewhere_text($found, false), 'franc' => pg_refund_elsewhere_money(1000, 'CHF'),
	'label' => pg_refund_elsewhere_label($found), 'markup' => pg_refund_elsewhere_markup($kept + array('label' => pg_refund_elsewhere_label($found)), ''),
	'plain' => pg_refund_elsewhere_markup($kept + array('label' => ''), '')));
PHP
	);

	pg_assert_contains('$10.00 CAD of the money to be given back already pays another invoice: B-2 ($40.00 CAD).', $run['text'] ?? json_encode($run));
	pg_assert_same('10.00 CHF', $run['franc'] ?? '', 'a code is not said twice');
	pg_assert_contains('it asks for that much again', $run['text'] ?? '');
	pg_assert_contains('still counts it as paid', $run['stays'] ?? '');
	pg_assert_same('Take $10.00 CAD off B-2', $run['label'] ?? '');
	pg_assert_contains('"on":true', $run['markup'] ?? '', 'the switch is set from the start');
	pg_assert_contains('name="money_elsewhere_stays"', $run['markup'] ?? '');
	pg_assert_true(strpos((string) ($run['plain'] ?? ''), '"check"') === false, 'nobody who may not change an allocation is offered it');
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

// The refund is one right, changing an allocation another: over the API the
// key's own scope for the till, in the panel the cash right.
function test_refund_elsewhere_who_may_take_it_off()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ERP_ENABLED', true);
define('PG_ERP_BOOTSTRAPPED', true);
$GLOBALS['app'] = array('id' => 4);
$GLOBALS['scopes'] = array('orders:write');
function api_current_app() { return $GLOBALS['app']; }
function api_current_scopes() { return $GLOBALS['scopes']; }
function api_has_scope($granted, $needed) { return in_array($needed, $granted, true); }
require $pg_dir . '/includes/fn/refund_money_elsewhere.php';
$answers = array(pg_refund_elsewhere_may_free());
$GLOBALS['scopes'][] = 'erp_cash:write';
$answers[] = pg_refund_elsewhere_may_free();
echo json_encode($answers);
PHP
	);

	pg_assert_same(array(false, true), $run);
}

// The order's step counts what went back although it pays another invoice;
// the service's own refund says where the payment out is recorded.
function test_refund_elsewhere_the_step_and_the_notice()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) $text['vars'] as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
require $pg_dir . '/includes/erp/fx.php';
require $pg_dir . '/includes/erp/order_flow.php';
$row = function ($amount, $date) { return array('currency' => 'EUR', 'exchange_rate' => 1.1, 'amount' => $amount, 'amount_base' => (int) round($amount * 1.1), 'doc_date' => $date); };
$rate = function () { return 1.1; };
$out = array($row(10000, '2026-12-10'));
echo json_encode(array(
	erp_order_flow_money_count(array($row(6000, '2026-10-02')), array(), 0, 0, 'EUR', $rate),
	erp_order_flow_money_count(array($row(6000, '2026-10-02'), $row(4000, '2026-10-02')), array(), 0, 0, 'EUR', $rate),
	erp_order_flow_money_count(array($row(6000, '2026-10-02'), $row(4000, '2026-10-02')), $out, 0, 0, 'EUR', $rate),
));
PHP
	);
	pg_assert_same(array(6000, 10000, 0), array_column($run, 'owed'), json_encode($run));

	$flow = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/erp/order_flow.php');
	pg_assert_contains('pg_refund_elsewhere_gone($order_id, true)', $flow);

	$notice = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/payments/callback.php');
	pg_assert_contains('pg_refund_elsewhere_text($elsewhere, false)', $notice);
	pg_assert_contains('The payment to the customer has to be recorded on the order', $notice);
}

function test_refund_elsewhere_reported_refund_and_the_till()
{
	$root = dirname(__DIR__) . '/pinegrap/includes/';
	$source = (string) file_get_contents($root . 'payments/callback.php');
	$start = strpos($source, 'function pg_payment_notify_elsewhere(');
	$function = substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);

	// The reader is stood in for: 60.00 of a new refund, 40.00 of what went back.
	$run = pg_test_php_run('define(\'PG_FUNCTIONS_DIR\', sys_get_temp_dir() . \'/pg_elsewhere_\' . getmypid());
mkdir(PG_FUNCTIONS_DIR . \'/includes/fn\', 0700, true);
touch(PG_FUNCTIONS_DIR . \'/includes/fn/refund_money_elsewhere.php\');
function lang($text) { return $text; }
function pg_staff_lang($call) { return $call(); }
function pg_refund_elsewhere($id, $amount) { return array(\'amount\' => ($amount > 0) ? 6000 : 0); }
function pg_refund_elsewhere_gone($id, $made) { return array(\'amount\' => 4000); }
function pg_refund_elsewhere_text($found, $frees) { return \'[\' . $found[\'amount\'] . \']\'; }
' . $function . '
$answers = array();
foreach (array(null, array(\'done\' => true, \'skipped\' => \'\'), array(\'done\' => false, \'skipped\' => \'nothing\'), array(\'done\' => false, \'skipped\' => \'no_receipt\'), array(\'done\' => false, \'skipped\' => \'\', \'error\' => \'x\')) as $back) {
	$answers[] = pg_payment_notify_elsewhere(array(\'alert\' => \'A\', \'log\' => array(\'L\')), array(\'amount\' => 6000), array(\'id\' => 1, \'total\' => 9000), $back)[\'alert\'];
}
unlink(PG_FUNCTIONS_DIR . \'/includes/fn/refund_money_elsewhere.php\');
rmdir(PG_FUNCTIONS_DIR . \'/includes/fn\');
rmdir(PG_FUNCTIONS_DIR . \'/includes\');
rmdir(PG_FUNCTIONS_DIR);
echo json_encode($answers);');

	foreach (array(0, 3, 4) as $by_hand) {
		pg_assert_contains('[6000] The payment to the customer has to be recorded', $run[$by_hand] ?? json_encode($run), 'no till paid it out');
	}

	foreach (array(1, 2) as $by_till) {
		pg_assert_contains('[4000] The payment to the customer is recorded in the ERP', $run[$by_till] ?? '', 'the till paid it out by itself');
	}

	pg_assert_true(strpos($source, '$back = pg_order_auto_receipt_back(') < strpos($source, 'pg_payment_notify_elsewhere($outcome, $answer, $order, $back)'), 'the till first');
}
