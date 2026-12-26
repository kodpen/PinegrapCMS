<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Prices include tax" at the doors beside the web checkout: one
 * table of carts under both rules, rung up by the counter sale, by POST
 * /orders and by the checkout with the same total to the minor unit; the
 * basket a payment service is shown; the price and the rate a marketplace is
 * sent and when its listings are sent again.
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
require_once(PG_FUNCTIONS_DIR . '/includes/payments/driver.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/paytr.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');

// The shops: a German one at 19 and 7 %, a Japanese one in whole yen, a
// Kuwaiti one whose dinar has three decimals (kept in hundredths), and a
// German one with no zone, on the EU list.
function prices_with_tax_doors_shops()
{
	$cases = array(
		'one piece'          => array('cart' => array(1 => 1)),
		'two rates'          => array('cart' => array(1 => 2, 2 => 3, 3 => 1)),
		'no tax'             => array('cart' => array(1 => 2, 2 => 3, 3 => 1), 'exempt' => true),
		'an agreed discount' => array('cart' => array(1 => 1, 2 => 3), 'discount_rate' => 10),
		'agreed and no tax'  => array('cart' => array(1 => 1, 2 => 3), 'discount_rate' => 10, 'exempt' => true),
	);

	return array(
		'euro'  => array('country' => 'DE', 'zone' => 19.0, 'currency' => 'EUR', 'cases' => $cases, 'products' => array(
			1 => array('price' => 12900), 2 => array('price' => 499, 'tax_rate' => '7.000'), 3 => array('price' => 5000, 'taxable' => 0))),
		'yen'   => array('country' => 'JP', 'zone' => 10.0, 'currency' => 'JPY', 'cases' => $cases, 'products' => array(
			1 => array('price' => 199900), 2 => array('price' => 98000, 'tax_rate' => '8.000'), 3 => array('price' => 50000, 'taxable' => 0))),
		'dinar' => array('country' => 'KW', 'zone' => 5.0, 'currency' => 'KWD', 'cases' => $cases, 'products' => array(
			1 => array('price' => 1235), 2 => array('price' => 333, 'tax_rate' => '2.500'), 3 => array('price' => 700, 'taxable' => 0))),
	);
}

function prices_with_tax_doors_run($name, $include)
{
	static $kept = array();

	$key = $name . ($include ? ' in' : ' on top');

	if (!isset($kept[$key])) {
		$output = array();
		$code = 1;
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_doors_run.php') . ' '
			. escapeshellarg(json_encode(array('include' => $include) + prices_with_tax_doors_shops()[$name])) . ' 2>&1', $output, $code);
		$kept[$key] = json_decode(implode("\n", $output), true);
		pg_assert_true(($code === 0) && is_array($kept[$key]), $key . ': ' . substr(implode("\n", $output), 0, 600));
	}

	return $kept[$key];
}

function test_prices_with_tax_every_door_charges_the_same()
{
	foreach (array_keys(prices_with_tax_doors_shops()) as $shop) {
		foreach (array(false, true) as $include) {
			$run = prices_with_tax_doors_run($shop, $include);

			foreach ($run['cases'] as $case => $doors) {
				$where = $shop . ', ' . $case . ($include ? ', tax inside' : ', tax on top');

				pg_assert_same($doors['web'], $doors['api'], $where . ': POST /orders');

				if (isset($doors['till'])) {
					pg_assert_same($doors['web'], $doors['till'], $where . ': the counter');
					pg_assert_same($doors['held'], $doors['held again'], $where . ': read twice, the prices stand');
				}
			}
		}
	}
}

// The figures themselves, by hand.
function test_prices_with_tax_doors_figures()
{
	$figures = function ($shop, $include, $case) {
		$web = prices_with_tax_doors_run($shop, $include)['cases'][$case]['api'];

		return array($web['subtotal'], $web['tax'], $web['total']);
	};

	pg_assert_same(array(12900, 2451, 15351), $figures('euro', false, 'one piece'), '129.00 and 19 % on top');
	pg_assert_same(array(12900, 2060, 12900), $figures('euro', true, 'one piece'), '129.00 is what is paid');

	// 258.00 at 19 % hold 41.19, 14.97 at 7 % hold 0.98.
	pg_assert_same(array(32297, 4217, 32297), $figures('euro', true, 'two rates'));

	// 129.00 without 19 % is 108.40, 4.99 without 7 % is 4.66; 50.00 holds none.
	pg_assert_same(array(2 * 10840 + 3 * 466 + 5000, 0, 28078), $figures('euro', true, 'no tax'));
	pg_assert_same(array(32297, 0, 32297), $figures('euro', false, 'no tax'), 'the tax on top: the prices as before');

	// 1,999 yen without 10 % is 1,817.27, so 1,817; 980 without 8 % is 907.4.
	pg_assert_same(array(2 * 181700 + 3 * 90700 + 50000, 0, 685500), $figures('yen', true, 'no tax'));

	foreach (prices_with_tax_doors_run('yen', true)['cases'] as $case => $doors) {
		pg_assert_same(0, ($doors['api']['tax'] % 100) + ($doors['api']['total'] % 100), $case . ': whole yen');
	}

	// 10 % off 129.00 is 116.10, and the tax inside follows it.
	pg_assert_same(11610 + 3 * 449, $figures('euro', true, 'an agreed discount')[2]);
}

// What the counter shows of a line: the unit price and the amount without
// tax and with it.
function test_prices_with_tax_doors_till_view()
{
	pg_assert_same(array(array(10840, 12900, 10840, 12900)), prices_with_tax_doors_run('euro', true)['cases']['one piece']['shown'], 'the typed price holds the tax');
	pg_assert_same(array(array(12900, 15351, 12900, 15351)), prices_with_tax_doors_run('euro', false)['cases']['one piece']['shown'], 'the tax goes on top');

	$case = prices_with_tax_doors_run('euro', true)['cases']['no tax'];
	pg_assert_same(array(10840, 10840, 21680, 21680), $case['shown'][0], 'no tax: one price');
	pg_assert_same(array(10840, 466, 5000), $case['held'], 'kept on the lines');
	pg_assert_same(array(12900, 499, 5000), $case['held taxed'], 'Tax-Exempt switched off: the typed prices are back');
}

function test_prices_with_tax_doors_write_the_rule()
{
	$code = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php'));
	$complete = substr($code, strpos($code, 'function pg_local_order_complete('));

	pg_assert_contains("\"prices_include_tax = '\" . (int) \$totals['include_tax'] . \"',\"", $complete, 'the rule of the figures, not the setting read again');
	pg_assert_false(strpos($complete, 'pg_prices_include_tax()'), 'read once, with the lines');
}

function prices_with_tax_doors_lines()
{
	return array(
		array('id' => 1, 'price' => 12900, 'quantity' => 2, 'short_description' => 'Lamp', 'shippable' => 1),
		array('id' => 2, 'price' => 499, 'quantity' => 3, 'short_description' => 'Tea', 'shippable' => 1),
		array('id' => 3, 'price' => 1, 'quantity' => 1, 'short_description' => 'Sticker', 'shippable' => 0),
		array('id' => 4, 'price' => -500, 'quantity' => 1, 'short_description' => 'Rebate', 'shippable' => 0),
		array('id' => 5, 'price' => 2000, 'quantity' => 1, 'short_description' => 'Club', 'recurring' => 1, 'recurring_start_date' => '2030-01-01'),
	);
}

function test_prices_with_tax_paytr_basket_adds_up()
{
	$sum = function ($basket) {
		$sum = 0;

		foreach ($basket as $item) {
			pg_assert_true(((int) round($item[1] * 100) > 0) && ($item[2] > 0), 'no line of nothing: ' . $item[0]);
			$sum += (int) round($item[1] * 100) * $item[2];
		}

		return $sum;
	};
	$read = function ($lines, $amount) {
		return json_decode(base64_decode(pg_payment_paytr_basket($lines, $amount, '2026-12-25')), true);
	};
	$lines = prices_with_tax_doors_lines();
	$goods = 2 * 12900 + 3 * 499 + 1;

	// The goods alone, a discount, shipping, a gift card that leaves a cent.
	foreach (array($goods, $goods - 500, $goods - 1000 + 499, $goods + 1234, 7001, 2, 1) as $amount) {
		pg_assert_same($amount, $sum($read($lines, $amount)), 'the basket is ' . $amount);
	}

	pg_assert_same(array('Lamp', '129.00', 2), $read(array_slice($lines, 0, 2), 2 * 12900 + 3 * 499)[0], 'nothing beside the goods: each piece at its price');
	pg_assert_same('2 x Lamp', $read(array_slice($lines, 0, 2), 20000)[0][0], 'a share is one piece and says how many it is');

	$payment = array('ip' => '192.0.2.1', 'lines' => $lines, 'prices_include_tax' => 1);
	$settings = array('merchant_id' => '1', 'merchant_key' => 'k', 'merchant_salt' => 's', 'max_installment' => 0, 'currency' => 'TRY', 'test_mode' => '1', 'ok_url' => '', 'fail_url' => '', 'lang' => 'tr');
	$fields = pg_payment_paytr_token_fields(array('billing_email_address' => 'buyer@example.com'), 26000, $payment, $settings, 'PG1T1');
	pg_assert_same(26000, $sum(json_decode(base64_decode($fields['user_basket']), true)), 'what PayTR is asked to charge');

	$fields = pg_payment_paytr_token_fields(array(), 26000, array('prices_include_tax' => 0) + $payment, $settings, 'PG1T1');
	pg_assert_same(pg_payment_paytr_basket($lines), $fields['user_basket'], 'the tax on top: the basket as before');
}

// iyzico takes a price its basket adds up to, and what is paid beside it: the
// discount, the shipping and a gift card move only the second.
function test_prices_with_tax_iyzico_basket_adds_up()
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php'));
	pg_assert_contains('foreach (pg_payment_basket_shares($lines, $amount, $today) as $share)', $source, 'the same shares');
	pg_assert_contains("isset(\$payment['prices_include_tax']) ? \$payment['prices_include_tax'] : 0);", $source, 'the instalment charge by the order\'s rule');

	foreach (array(2 * 12900 + 3 * 499 + 1 - 500, 26000, 3) as $amount) {
		$shares = pg_payment_basket_shares(prices_with_tax_doors_lines(), $amount, '2026-12-25');
		pg_assert_same($amount, array_sum(array_column($shares, 2)));
		pg_assert_same(array(), array_filter(array_column($shares, 2), function ($share) { return $share <= 0; }), 'no line at or below nothing');
	}

	pg_assert_same(array(), pg_payment_basket_shares(prices_with_tax_doors_lines(), 0), 'nothing to pay');
}

// PayPal adds the items, the shipping and the tax up and refuses another sum.
function test_prices_with_tax_paypal_sum()
{
	$code = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php'));

	pg_assert_contains("\$transaction_values['TAXAMT'] = sprintf(\"%01.2lf\", pg_order_tax_added(\$include_tax, \$tax) / 100);", $code, 'Payments Pro');
	pg_assert_contains("'PAYMENTREQUEST_0_TAXAMT=' . sprintf(\"%01.2lf\", pg_order_tax_added(\$include_tax, \$tax) / 100)", $code, 'Express Checkout');
	pg_assert_contains("'prices_include_tax'       => \$include_tax,", $code, 'the drivers are told the order\'s rule');
}

function test_prices_with_tax_marketplace_price()
{
	$sent = function ($include) {
		return array_map(function ($pair) { return array_map('intval', $pair); }, prices_with_tax_doors_run('euro', $include)['marketplace']);
	};

	pg_assert_same(array(1 => array(15351, 19), 2 => array(534, 7), 3 => array(5000, 0)), $sent(false), 'the tax on top: the price with it');
	pg_assert_same(array(1 => array(12900, 19), 2 => array(499, 7), 3 => array(5000, 0)), $sent(true), 'the stored price, the same rate beside it');
	pg_assert_same('19.000', prices_with_tax_doors_run('euro', false)['key'], 'as an account was sent before: nothing is sent again');
	pg_assert_same('19.000 in', prices_with_tax_doors_run('euro', true)['key']);
}

function test_prices_with_tax_marketplace_is_sent_again_when_turned()
{
	pg_assert_same(2, mp_pricing_tax_level('19.000', '19.000 in'), 'only a product that holds tax moves');
	pg_assert_same(2, mp_pricing_tax_level('19.000 in', '19.000'));
	pg_assert_same(3, mp_pricing_tax_level('19.000/7.000', '19.000/7.000 in'));
	pg_assert_same('', mp_pricing_tax_key(array('enabled' => false, 'zone_rate' => false, 'include' => true)), 'no tax: the setting changes no price');
	pg_assert_same('none', mp_pricing_tax_key(array('enabled' => true, 'zone_rate' => false, 'include' => true)), 'nor without a rate');
	pg_assert_true(mp_pricing_tax_from_list('none', '19.000/7.000'));
	pg_assert_false(mp_pricing_tax_from_list('none', '19.000/7.000 in'), 'the price sent stays: no note that it rose');
	pg_assert_same('', mp_pricing_tax_note_state('19.000/7.000 in', '19.000/7.000 in', 0, 1800000000));
}
