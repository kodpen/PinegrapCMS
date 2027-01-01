<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax inside the charges of an order whose goods come free: the
 * shipping the buyer pays alone keeps the rates of the goods, by what they
 * came to before the discount, from the kept moment on; the checkout, the
 * invoice, the order's taxes by name and the Tax Report say the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/charges_untaxed.php');

// Orders through the shipped readers, in a process of its own.
function charges_goods_free_test_run(array $orders, $include = 1, array $texts = array())
{
	$file = tempnam(sys_get_temp_dir(), 'pgt');
	file_put_contents($file, json_encode(array('orders' => $orders, 'include' => $include, 'texts' => $texts ?: new stdClass())));
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/charges_goods_free_run.php') . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), 'the run answers: ' . substr($out, 0, 600));

	return $answer;
}

// [rate, without tax, tax] of each charge line on the invoices.
function charges_goods_free_test_lines(array $orders, $include = 1, array $texts = array())
{
	return array_column(charges_goods_free_test_run($orders, $include, $texts)['orders'], 'lines');
}

function charges_goods_free_test_order($price, $rate, $discount, array $more = array())
{
	return $more + array('lines' => array(array('price' => $price, 'rate' => $rate)), 'discount' => $discount);
}

// Goods of 20.00 at 19 %, shipping 5.95: one cent left, or none.
function test_charges_goods_free_border()
{
	$orders = array(charges_goods_free_test_order(2000, 19, 1999), charges_goods_free_test_order(2000, 19, 2000), charges_goods_free_test_order(0, 19, 0));

	foreach (array(1, 0) as $include) {
		$run = charges_goods_free_test_run($orders, $include);

		foreach ($run['orders'] as $order) {
			pg_assert_same(array(array(19, 500, 95)), $order['lines']);
			pg_assert_same(array('19.000' => 95), $order['report']);
			pg_assert_same($order['total'], $order['invoice']);
		}

		pg_assert_true(($run['texts']['shipping_whole_since'] ?? 0) > 0, 'the moment is kept');
		pg_assert_true(!isset(charges_goods_free_test_run(array($orders[0]), $include)['texts']['shipping_whole_since']), 'not by an order with a cent left');
	}

	// One cent left is today's rule also where the cent is one rate's alone.
	$lines = array(array('price' => 2000, 'rate' => 19), array('price' => 1, 'rate' => 0, 'donation' => 1, 'sent' => 0));
	pg_assert_same(array(array(array(0, 595, 0))), charges_goods_free_test_lines(array(array('lines' => $lines, 'discount' => 2000)), 1, array('order_discount_donation_since' => '1')));
}

// 5.95 at each common rate; the prices without tax change nothing.
function test_charges_goods_free_at_each_rate()
{
	$at = array(1 => array(589, 6), 7 => array(556, 39), 8 => array(551, 44), 10 => array(541, 54), 19 => array(500, 95), 20 => array(496, 99));
	$orders = array();

	foreach (array_keys($at) as $rate) {
		$orders[] = charges_goods_free_test_order(2000, $rate, 2000);
	}

	foreach (array(0, 1) as $include) {
		$run = charges_goods_free_test_run($orders, $include)['orders'];

		foreach (array_keys($at) as $index => $rate) {
			pg_assert_same(595, $run[$index]['charged']['shipping'], 'charged at ' . $rate);
			pg_assert_same(array(array_merge(array($rate), $at[$rate])), $run[$index]['lines'], 'at ' . $rate);
		}
	}

	// 5.97 is out of reach at 20 %: the buyer pays a cent less, as with goods that cost something.
	$run = charges_goods_free_test_run(array(charges_goods_free_test_order(2000, 20, 2000, array('shipping' => 597))))['orders'][0];
	pg_assert_same(array(596, 596, 0), array($run['charged']['shipping'], $run['invoice'], $run['left']));
}

function test_charges_goods_free_several_rates()
{
	$two = function ($a, $b, $discount, array $more = array()) {
		return array('lines' => array(array('price' => $a, 'rate' => 19), $more + array('price' => $b, 'rate' => 7)), 'discount' => $discount, 'shipping' => 1000);
	};
	$lines = charges_goods_free_test_lines(array(
		$two(3000, 1000, 4000),
		$two(0, 0, 0),
		$two(3000, 0, 3000),
		$two(3000, 1000, 4000, array('sent' => 0)),
		array('lines' => array(array('price' => 3000, 'rate' => 0), array('price' => 0, 'rate' => 0)), 'discount' => 3000, 'shipping' => 1000),
		$two(0, 1000, 0),
	), 0);
	$gross = array_map(function ($of_order) {
		return array_map(function ($line) { return array($line[0], $line[1] + $line[2]); }, $of_order);
	}, $lines);

	pg_assert_same(array(array(19, 750), array(7, 250)), $gross[0], 'by the amounts before the discount');
	pg_assert_same(array(array(19, 500), array(7, 500)), $gross[1], 'without a price: by the lines');
	pg_assert_same(array(array(19, 1000)), $gross[2], 'a line without a price beside one the discount took');
	pg_assert_same(array(array(19, 1000)), $gross[3], 'a download the discount took has no share');
	pg_assert_same(array(array(0, 1000)), $gross[4], 'goods at 0 %');
	pg_assert_same(array(array(7, 1000)), $gross[5], 'a free sample beside paid goods: the rule of before');
}

// Placed before the moment, or not by the checkout: as it was.
function test_charges_goods_free_kept_moment()
{
	$lines = function ($since, array $more) {
		return charges_goods_free_test_lines(array(charges_goods_free_test_order(2000, 19, 2000, $more)), 1, $since ? array('shipping_whole_since' => (string) $since) : array())[0];
	};
	$before = array(array(0, 595, 0));
	$since = array(array(19, 500, 95));

	pg_assert_same($before, $lines(0, array('date' => 1800000000)), 'no such cart yet');
	pg_assert_same($before, $lines(1800000001, array('date' => 1800000000)), 'placed before');
	pg_assert_same($since, $lines(1800000000, array('date' => 1800000000)), 'placed since');

	foreach (array('marketplace', 'recurring', 'api') as $type) {
		pg_assert_same($before, $lines(1800000000, array('date' => 1800000001, 'type' => $type)), $type);
	}

	// Lines without the mark share nothing, as before.
	pg_assert_same(array(array(), 0, array()), pg_order_charge_whole_groups(array(array('rate' => 19, 'amount' => 0))));
}

function test_charges_goods_free_taxes_by_name()
{
	$names = array(array('name' => 'State', 'rate' => 9), array('name' => 'City', 'rate' => 10));
	$order = function ($price) use ($names) {
		return array('lines' => array(array('price' => $price, 'rate' => 19, 'names' => $names), array('price' => 500, 'rate' => 0)), 'discount' => $price + 500);
	};

	foreach (charges_goods_free_test_run(array($order(2000), array('lines' => array(array('price' => 0, 'rate' => 19, 'names' => $names)))))['orders'] as $index => $answer) {
		pg_assert_same($answer['names'], $answer['invoice_names'], 'the order and its invoice');
		pg_assert_same(array_sum($answer['taxes']), array_sum($answer['names']), 'every cent has a name');
		pg_assert_same(array('State', 'City'), array_keys($answer['names']));
		pg_assert_same($index ? 95 : 73, array_sum($answer['names']));
	}
}

// A buyer who pays no tax pays the net of the own buyer's shipping.
function test_charges_goods_free_buyer_without_tax()
{
	pg_assert_same(500, pg_charge_without_tax(595, array(array('amount' => 0, 'rate' => 19, 'whole' => 1681))));
	pg_assert_same(595, pg_charge_without_tax(595, array(array('amount' => 0, 'rate' => 19))), 'free goods beside others that cost something');
	pg_assert_same(595, pg_charge_without_tax(595, array(array('amount' => 0, 'rate' => 0, 'whole' => 2000))));

	pg_assert_same(true, pg_order_goods_free(array(array('price' => 1000, 'quantity' => 2)), 2000));
	pg_assert_same(false, pg_order_goods_free(array(array('price' => 1000, 'quantity' => 2)), 1999));
	pg_assert_same(false, pg_order_goods_free(array(array('line_total' => 1000), array('line_total' => 500, 'donation' => true)), 1500), 'a donation is left');
	pg_assert_same(false, pg_order_goods_free(array(array('rate' => 19)), 0), 'no amounts to ask');
	pg_assert_same(false, pg_order_goods_free(array(), 0));
}

// A thousand orders, half of them with nothing left, and the same orders as placed before.
function test_charges_goods_free_a_thousand_orders()
{
	mt_srand(24277);
	$rates = array(0, 1, 7, 8, 10, 19, 20);

	foreach (array(0, 1) as $include) {
		$orders = array();

		for ($i = 0; $i < 500; $i++) {
			$lines = array();

			for ($n = mt_rand(1, 4); $n > 0; $n--) {
				$lines[] = array('price' => mt_rand(0, 4) ? mt_rand(1, 9000) : 0, 'quantity' => mt_rand(1, 3), 'rate' => $rates[mt_rand(0, 6)], 'sent' => ($n === 1) ? 1 : mt_rand(0, 3));
			}

			$sum = array_sum(array_map(function ($line) { return $line['price'] * $line['quantity']; }, $lines));
			$orders[] = array('lines' => $lines, 'discount' => mt_rand(0, 1) ? $sum : mt_rand(0, $sum), 'free' => false,
				'shipping' => mt_rand(1, 3000), 'surcharge' => mt_rand(0, 2) ? 0 : mt_rand(1, 300), 'installment' => mt_rand(0, 3) ? 0 : mt_rand(1, 400));
		}

		$free = 0;
		$shop = charges_goods_free_test_run($orders, $include)['orders'];
		$placed = array_map(function ($order) { return $order + array('date' => 1700000000); }, $orders);
		$old = charges_goods_free_test_run($placed, $include, array('shipping_whole_since' => '1800000000'))['orders'];
		$never = charges_goods_free_test_run($placed, $include)['orders'];
		pg_assert_same($never, $old, 'orders of before read the same once the moment is kept');

		foreach ($shop as $index => $answer) {
			$order = $orders[$index];
			$name = 'order ' . $index . ' include ' . $include;
			$sum = array_sum(array_map(function ($line) { return $line['price'] * $line['quantity']; }, $order['lines']));
			pg_assert_same($answer['total'], $answer['invoice'], $name . ': the invoice is what was paid');
			pg_assert_same(0, $answer['left'], $name . ': nothing of the charges is left off');
			pg_assert_same(array($answer['total'], array_sum($answer['taxes'])), $answer['back'], $name . ': and so does the credit note of a return');
			pg_assert_same($answer['taxes'], $answer['report'], $name . ': the Tax Report says what the invoice says');

			foreach ($order['discount'] >= $sum ? $answer['lines'] : array() as $line) {
				pg_assert_true(abs(round(($line[1] + $line[2]) * $line[0] / (100 + $line[0])) - $line[2]) <= 2, $name . ': the tax is its rate\'s');
			}

			if ($order['discount'] >= $sum) {
				$free++;
				$of_goods = array_column($order['lines'], 'rate');
				pg_assert_same(array(), array_diff(array_column($answer['lines'], 0), $of_goods), $name . ': no rate the goods do not have');
				pg_assert_same(array(), $old[$index]['taxes'], $name . ': before, all at 0');
			}
		}

		pg_assert_true($free > 200, 'enough free orders');
	}
}
