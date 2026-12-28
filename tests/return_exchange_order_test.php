<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/return_exchange_order.php: what the lines of an
 * exchange order cost, worked out from what the buyer paid for the returned
 * pieces, to the cent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');

// An order of lines (quantity, unit price) with a percentage off and one tax rate.
function return_exchange_order_sale(array $cart, $percent, $rate, $include = 0)
{
	$lines = array();
	$subtotal = 0;
	$tax = 0;

	foreach ($cart as $index => $line) {
		$gross = $line[0] * $line[1];
		$subtotal += $gross;
		$line_tax = $include ? $gross - (int) round($gross / (1 + $rate / 100)) : (int) round($gross * $rate / 100);
		$tax += $line_tax;
		$lines[$index + 1] = array('price' => $line[1], 'quantity' => $line[0], 'tax_total' => $line_tax, 'tax_rate' => $rate, 'donation' => false);
	}

	$discount = (int) round($subtotal * $percent / 100);

	return array(
		'lines' => $lines,
		'discount' => $discount,
		'tax' => ($subtotal > 0) ? (int) round($tax * ($subtotal - $discount) / $subtotal) : 0,
		'include' => $include,
		'step' => 1,
	);
}

function return_exchange_order_worth(array $sale, array $back, array $earlier = array())
{
	return pg_return_refund_estimate($sale['lines'], $back, $sale['discount'], $sale['step'], $sale['tax'], $earlier, $sale['include']);
}

function test_return_exchange_order_a_dearer_size_with_vat()
{
	$sale = return_exchange_order_sale(array(array(1, 10000)), 0, 20);
	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => 1000, 'rate' => 20)));

	pg_assert_same(11000, $priced['lines'][1]['price'], 'the paid price and the difference');
	pg_assert_same(array(11000, 0, 2200, 13200), array($priced['subtotal'], $priced['discount'], $priced['tax'], $priced['total']));
}

function test_return_exchange_order_keeps_the_discount_the_buyer_had()
{
	$sale = return_exchange_order_sale(array(array(1, 4000)), 10, 8.25);

	pg_assert_same(3897, return_exchange_order_worth($sale, array(1 => 1)), 'what the return is worth');

	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => 500, 'rate' => 8.25)));

	pg_assert_same(array(4500, 400, 338, 4438), array($priced['subtotal'], $priced['discount'], $priced['tax'], $priced['total']));
}

function test_return_exchange_order_a_cheaper_size_never_costs_less_than_nothing()
{
	$sale = return_exchange_order_sale(array(array(2, 1500)), 0, 20);
	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => -500, 'rate' => 20)));

	pg_assert_same(1200, $priced['total'], '10.00 and its tax');

	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => -2000, 'rate' => 20)));

	pg_assert_same(array(0, 0, 0, 0), array($priced['subtotal'], $priced['discount'], $priced['tax'], $priced['total']));
}

function test_return_exchange_order_another_rate_is_taxed_at_its_own()
{
	$sale = return_exchange_order_sale(array(array(1, 10000)), 0, 20);
	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => 0, 'rate' => 10)));

	pg_assert_same(array(1000, 11000), array($priced['tax'], $priced['total']));
}

function test_return_exchange_order_prices_that_hold_their_tax()
{
	$sale = return_exchange_order_sale(array(array(1, 12000)), 0, 20, 1);
	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => 1200, 'rate' => 20)));

	pg_assert_same(array(13200, 2200, 13200), array($priced['subtotal'], $priced['tax'], $priced['total']), 'the tax is inside');
}

function test_return_exchange_order_of_the_same_price_owes_nothing_however_it_is_cut()
{
	mt_srand(20643);
	$checked = 0;

	for ($run = 0; $run < 4000; $run++) {
		$cart = array();

		for ($i = mt_rand(1, 4); $i > 0; $i--) {
			$cart[] = array(mt_rand(1, 4), mt_rand(1, 9999));
		}

		$rates = array(0, 8.25, 10, 19, 20, 7.375);
		$sale = return_exchange_order_sale($cart, mt_rand(0, 40), $rates[mt_rand(0, 5)], mt_rand(0, 1));
		$back = array();
		$earlier = array();
		$quantities = array();

		foreach ($sale['lines'] as $id => $line) {
			$earlier[$id] = mt_rand(0, $line['quantity'] - 1);
			$count = mt_rand(0, $line['quantity'] - $earlier[$id]);

			if ($count > 0) {
				$quantities[$id] = $count;
				$back[$id] = array('quantity' => $count, 'difference' => 0, 'rate' => $line['tax_rate']);
			}
		}

		if (!$back) {
			continue;
		}

		$worth = return_exchange_order_worth($sale, $quantities, $earlier);
		$priced = pg_return_exchange_order_price($sale, $back, $earlier);
		$checked++;

		if ($priced['total'] !== $worth) {
			pg_assert_same($worth, $priced['total'], 'run ' . $run . ': ' . json_encode(array($sale, $back, $earlier)));
			return;
		}

		pg_assert_true(($priced['discount'] >= 0) && ($priced['tax'] >= 0) && ($priced['discount'] <= $priced['subtotal']), 'no figure below nothing, run ' . $run);
	}

	pg_assert_true($checked > 3000, 'enough orders were tried');
}

function test_return_exchange_order_sets_the_return_against_the_order()
{
	pg_assert_same(array('paid' => 12000, 'due' => 1200, 'back' => 0), pg_return_exchange_order_settle(12000, 13200));
	pg_assert_same(array('paid' => 12000, 'due' => 0, 'back' => 3000), pg_return_exchange_order_settle(15000, 12000));
	pg_assert_same(array('paid' => 12000, 'due' => 0, 'back' => 0), pg_return_exchange_order_settle(12000, 12000));
	pg_assert_same(array('paid' => 0, 'due' => 500, 'back' => 0), pg_return_exchange_order_settle(-10, 500));
}

function test_return_exchange_order_a_rate_that_changed_between_the_orders()
{
	// Tax on top: the net price is kept and today's tax is added.
	$sale = return_exchange_order_sale(array(array(1, 10000)), 10, 20);
	$worth = return_exchange_order_worth($sale, array(1 => 1));
	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => 0, 'rate' => 22)));

	pg_assert_same(array(10800, 1000, 1980, 10980), array($worth, $priced['discount'], $priced['tax'], $priced['total']));
	pg_assert_same(array('paid' => 10800, 'due' => 180, 'back' => 0), pg_return_exchange_order_settle($worth, $priced['total']));

	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => 0, 'rate' => 10)));

	pg_assert_same(array('paid' => 9900, 'due' => 0, 'back' => 900), pg_return_exchange_order_settle($worth, $priced['total']), 'a lower rate gives the difference back');

	// Tax in the price: the price is kept and today's tax is in it.
	$sale = return_exchange_order_sale(array(array(1, 12000)), 10, 20, 1);
	$worth = return_exchange_order_worth($sale, array(1 => 1));
	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => 0, 'rate' => 22)));

	pg_assert_same(array(10800, 1948, 10800), array($worth, $priced['tax'], $priced['total']), '108.00 holds 19.48 at 22 percent');
	pg_assert_same(array('paid' => 10800, 'due' => 0, 'back' => 0), pg_return_exchange_order_settle($worth, $priced['total']), 'the buyer pays the price they know');
}

function test_return_exchange_order_several_lines_with_their_own_differences()
{
	$sale = return_exchange_order_sale(array(array(2, 2500), array(1, 4000), array(3, 999)), 0, 20);
	$priced = pg_return_exchange_order_price($sale, array(
		1 => array('quantity' => 1, 'difference' => 300, 'rate' => 20),
		3 => array('quantity' => 2, 'difference' => -99, 'rate' => 20),
	));

	pg_assert_same(array(2800, 900), array($priced['lines'][1]['price'], $priced['lines'][3]['price']));
	pg_assert_same(array(4600, 920, 5520), array($priced['subtotal'], $priced['tax'], $priced['total']));
}

function test_return_exchange_order_in_a_currency_without_decimals()
{
	$sale = return_exchange_order_sale(array(array(1, 500000), array(2, 330000)), 0, 10);
	$sale['step'] = 100;
	$worth = return_exchange_order_worth($sale, array(2 => 1));
	$priced = pg_return_exchange_order_price($sale, array(2 => array('quantity' => 1, 'difference' => 5500, 'rate' => 10)));

	pg_assert_same(363000, $worth);
	pg_assert_same(0, $priced['total'] % 100, 'no part of the smallest amount');
	pg_assert_same(363000 + 6100, $priced['total'], '55 and its tax of 6, in whole amounts');
}

function test_return_exchange_order_taxes_the_exact_half_up()
{
	// 6.35 % of 410.00 is 26.035: the checkout and the invoice take 26.04.
	$line = array('price' => 40000, 'quantity' => 1, 'tax_total' => 2540, 'tax_rate' => 6.35, 'donation' => false);
	$sale = array('lines' => array(1 => $line), 'discount' => 0, 'tax' => 2540, 'include' => 0, 'step' => 1);
	$priced = pg_return_exchange_order_price($sale, array(1 => array('quantity' => 1, 'difference' => 1000, 'rate' => 6.35)));

	pg_assert_same((int) pg_tax_apply_rate(41000, 6.35), $priced['tax']);
	pg_assert_same(array(2604, 2604, 43604), array($priced['lines'][1]['tax_total'], $priced['tax'], $priced['total']));
}
