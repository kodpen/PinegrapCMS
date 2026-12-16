<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the smallest unit of a currency in an order's total: the
 * currencies without decimals (pg_currency_decimals(),
 * pg_currency_minor_step(), pg_round_to_step()), and a market cart in such
 * a currency, whose converted amounts, prices, tax, percentages, gift cards
 * and card surcharge all come to whole units, while a cart in a currency
 * with decimals gives the figures it always did.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// ISO 4217: the currencies without a minor unit count in whole units.
function test_currency_step_decimals()
{
	foreach (array('JPY', 'krw', ' VND ', 'CLP', 'XOF', 'XPF') as $code) {
		pg_assert_same(0, pg_currency_decimals($code), $code);
		pg_assert_same(100, pg_currency_minor_step($code), $code);
	}

	// The Icelandic króna has had no minor unit since 2007, and the rate
	// feed (pg_currency_rates_frankfurter_codes()) offers it for a market.
	pg_assert_same(0, pg_currency_decimals('ISK'), 'ISK');
	pg_assert_same(100, pg_currency_minor_step('isk'), 'ISK in lower case');

	foreach (array('TRY', 'EUR', 'USD', 'HUF', 'TWD', '', 'x') as $code) {
		pg_assert_same(2, pg_currency_decimals($code), $code);
		pg_assert_same(1, pg_currency_minor_step($code), $code);
	}
}

// Half away from zero on the remainder, never a float's last digit.
function test_currency_step_round()
{
	pg_assert_same(10800, pg_round_to_step(10750, 100), '107.50 is 108');
	pg_assert_same(10700, pg_round_to_step(10749, 100));
	pg_assert_same(9900, pg_round_to_step(9880, 100), '98.80 is 99');
	pg_assert_same(-10800, pg_round_to_step(-10750, 100), 'a negative amount by its size');
	pg_assert_same(0, pg_round_to_step(49, 100));
	pg_assert_same(10800, pg_round_to_step(10750.0, 100), 'a float of a whole number');
	pg_assert_same(10750, pg_round_to_step(10750, 1), 'a step of 1 keeps it');
}

// A yen market's cart: a 25.00 TRY shipping rate at 4.30 is 108 JPY, a
// price under the rule "none" a whole yen, a ladder rung and a member's
// price too. A euro market's cart keeps its cents.
function test_currency_step_market_conversions()
{
	$jpy = pg_market_cart_state_for(2, 'JPY', '4.30', 'none', 'TRY');
	$eur = pg_market_cart_state_for(3, 'EUR', '0.03', 'none', 'TRY');
	$base = pg_market_cart_state_for(4, 'TRY', 0, 'none', 'TRY');

	pg_assert_same(100, $jpy['step']);
	pg_assert_same(1, $eur['step']);
	pg_assert_same(1, $base['step'], 'a market in the base currency keeps its prices as typed');
	pg_assert_same(100, pg_market_cart_step_for($jpy));
	pg_assert_same(100, pg_market_cart_state_for(5, 'ISK', '3.40', 'none', 'TRY')['step'], 'a króna market counts whole krónur');
	pg_assert_same(1, pg_market_cart_step_for(null));

	pg_assert_same(10800, pg_market_cart_amount_for($jpy, 2500), 'shipping 25.00 TRY = 107.50 JPY -> 108');
	pg_assert_same(75, pg_market_cart_amount_for($eur, 2500), 'shipping 25.00 TRY = 0.75 EUR, as before');

	pg_assert_same(123500, pg_market_cart_price_for($jpy, 28721), '287.21 TRY = 1,235.003 JPY -> 1,235');
	pg_assert_same(123400, pg_market_cart_price_for($jpy, 28698), '287.98 TRY = 1,234.014 JPY -> 1,234');
	pg_assert_same(862, pg_market_cart_price_for($eur, 28721), 'a euro price keeps its cents');

	// A .99 ending has no meaning in whole units: the next whole yen.
	pg_assert_same(123500, pg_market_price_minor(28698, '4.30', 'end99', 100));
	pg_assert_same(123499, pg_market_price_minor(28698, '4.30', 'end99'), 'without the step, as before');

	$tiers = pg_market_cart_tiers_for($jpy, array(array('min' => 2500, 'percentage' => '5')));
	pg_assert_same(10800, $tiers[0]['min'], 'a ladder rung');

	$members = pg_market_cart_member_prices_for($jpy, array(7 => array('price' => 2500)));
	pg_assert_same(10800, $members[7]['price'], 'a member price');

	$row = pg_market_cart_offer_row_for($jpy, array('discount_order_amount' => '2500', 'product_price' => '28721'));
	pg_assert_same(10800, $row['discount_order_amount'], 'an offer amount');
	pg_assert_same(123500, $row['product_price'], 'an offer product price');
}

// 8% of a 1,235 JPY line is 98.80 JPY: 99 in the order. Lines of one rate
// share the group's whole yen out in whole yen. The euro figures stay.
function test_currency_step_tax()
{
	pg_assert_same(array(1 => 9900), pg_tax_by_rate(array(1 => array('amount' => 123500, 'rate' => 8)), 100));
	pg_assert_same(array(1 => 9880), pg_tax_by_rate(array(1 => array('amount' => 123500, 'rate' => 8))), 'two decimals, as before');

	$taxes = pg_tax_by_rate(array(
		1 => array('amount' => 33300, 'rate' => 10),
		2 => array('amount' => 33300, 'rate' => 10),
		3 => array('amount' => 33300, 'rate' => 10),
	), 100);
	pg_assert_same(10000, array_sum($taxes), '10% of 999 JPY is 99.90 -> 100');
	foreach ($taxes as $tax) {
		pg_assert_same(0, $tax % 100, 'each line holds whole yen');
	}

	pg_assert_same(array(5 => -900), pg_tax_by_rate(array(5 => array('amount' => -11200, 'rate' => 8)), 100), 'a negative line alone, -8.96 -> -9');

	$lines = array(
		1 => array('amount' => 123500, 'rate' => 8, 'tax' => 9900),
		2 => array('amount' => 50000, 'rate' => 10, 'tax' => 5000),
	);
	$tax = pg_order_charged_tax($lines, 12300, 100);
	pg_assert_same(0, $tax % 100, 'the tax after an order discount is whole');

	pg_assert_same(array(1 => 9900, 2 => 5000), pg_order_line_taxes(array(
		1 => array('amount' => 123500, 'rate' => 8),
		2 => array('amount' => 50000, 'rate' => 10, 'alone' => true),
	), 100));
}

// A percentage offer and a gift's percentage: whole yen in a yen cart,
// cents as before in any other.
function test_currency_step_offers()
{
	pg_assert_same(18500, pg_offer_order_discount_value(0, '15', array(), 123500, 100), '15% of 1,235 = 185.25 -> 185');
	pg_assert_same(18525, pg_offer_order_discount_value(0, '15', array(), 123500), 'as before');
	pg_assert_same(array(9, 18500), pg_offer_best_order_discount(array(
		array('offer_id' => 9, 'amount' => 0, 'percentage' => '15', 'tiers' => array()),
	), 123500, 100));

	pg_assert_same(105000, pg_offer_gift_price(123500, 0, '15', 100), '1,235 less 15% = 1,049.75 -> 1,050');
	pg_assert_same(104975, pg_offer_gift_price(123500, 0, '15'), 'as before');
}

// The totals the express order shows and submit_order() charges: with tax,
// a store credit balance that is not whole and the card surcharge, a yen
// cart comes to whole yen.
function test_currency_step_totals()
{
	$line = array(
		'price'                => 123500,
		'quantity'             => 1,
		'tax_total'            => 9900,
		'tax_rate'             => '8.000',
		'recurring'            => 0,
		'recurring_start_date' => '',
		'start_days'           => 0,
		'gift_card'            => 0,
	);

	$totals = pg_express_order_charged_totals(array($line), 18500, 10800, array('credit' => 12345, 'cards' => 0), '2.900', '2026-12-05', false, true, 100);
	pg_assert_same(12300, $totals['gift_card_discount'], 'the credit pays whole yen, never more than it holds');
	foreach (array('tax', 'shipping', 'gift_card_discount', 'total', 'surcharge', 'total_with_surcharge') as $key) {
		pg_assert_same(0, $totals[$key] % 100, $key . ' is whole');
	}
	pg_assert_same(10800, $totals['shipping'], 'the shipping is not lowered by a minor unit');

	$credit = pg_gift_card_applied_discount(100000, 0, 12345, 5050, 100);
	pg_assert_same(array('credit' => 12300, 'cards' => 5000, 'discount' => 17300), $credit);
	pg_assert_same(array('credit' => 12345, 'cards' => 5050, 'discount' => 17395), pg_gift_card_applied_discount(100000, 0, 12345, 5050), 'as before');

	// A lira cart gives the figures it gave.
	$try = pg_express_order_charged_totals(array(array('price' => 123450, 'tax_total' => 9876, 'tax_rate' => '8.000') + $line), 0, 0, 0, '2.900', '2026-12-05', false);
	pg_assert_same(3866, $try['surcharge'], '2.9% of 1,333.26');
	pg_assert_same(137192, $try['total_with_surcharge']);
}

// Where the cart's amounts are worked out, the cart's step is passed.
function test_currency_step_wiring()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$submit = file_get_contents($root . 'submit_order.php');
	pg_assert_contains('$money_step = pg_order_money_step(', $submit);
	pg_assert_contains('pg_order_charged_tax($charged_lines, $discount, $money_step)', $submit);
	pg_assert_contains('pg_round_to_step(pg_percent_of($total, ECOMMERCE_SURCHARGE_PERCENTAGE), $money_step)', $submit);
	pg_assert_contains('$gift_card_balance - $credit_balance, $money_step)', $submit);

	$ecommerce = file_get_contents($root . 'includes/fn/ecommerce.php');
	pg_assert_contains('pg_order_line_taxes($lines, pg_order_money_step(', $ecommerce);
	pg_assert_same(6, substr_count($ecommerce, "_discount_percentage'], pg_market_cart_step())"), 'every gift price of the cart');
	pg_assert_same(4, substr_count($ecommerce, 'pg_market_cart_round(pg_percent_off('), 'percentage offers on lines and shipping');

	foreach (array('shipping.php' => 2, 'shipping_method.php' => 1, 'get_shipping_method.php' => 2) as $file => $count) {
		pg_assert_same($count, substr_count(file_get_contents($root . $file), 'pg_market_cart_round(pg_percent_off('), $file);
	}

	foreach (array('get_order_preview.php', 'get_express_order.php') as $file) {
		$source = file_get_contents($root . $file);
		pg_assert_same(2, substr_count($source, 'pg_market_cart_round(pg_percent_of('), $file . ': the surcharge');
		pg_assert_same(2, substr_count($source, "\$applied_balances['cards'], pg_market_cart_step())"), $file . ': the gift cards');
	}
}
