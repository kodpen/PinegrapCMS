<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cart's "Charged Today" and the later payments' figure beside it
 * (pg_cart_charged_today(), pg_cart_charged_later(),
 * includes/fn/widgets_cart.php): what the checkout charges on the same lines,
 * and the word about a tax that is not known yet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A line is the recipient's number, the quantity, the unit price, the days to
// a subscription's first payment (null: none) and the product's own rate. The
// shop's rate is 8.25 %, the one of Texas; New York is in no tax zone.
function _cart_charged_today_cases()
{
	$shop = array('include' => 0, 'currency' => 'USD', 'discount' => 0, 'split' => 1);
	$plain = array(1, 1, 10000);
	$later = array(1, 1, 5000, 30);
	$nobody = array(1 => array('', '', 0));
	$texas = array(1 => array('US', 'TX', 1500));

	return array(
		'no address yet' => array(array('lines' => array($plain, $later), 'recipients' => $nobody) + $shop, 10825, 5413),
		'an address and a shipping method' => array(array('lines' => array($plain, $later), 'recipients' => $texas) + $shop, 12325, 5413),
		'a discount comes off today alone' => array(array('lines' => array($plain, $later), 'recipients' => $texas, 'discount' => 1000) + $shop, 11243, 5413),
		'a discount that takes all of today' => array(array('lines' => array($plain, $later), 'recipients' => $texas, 'discount' => 10000) + $shop, 1500, 5413),
		'a buyer who pays no tax' => array(array('lines' => array($plain, $later), 'recipients' => array(1 => array('US', 'NY', 1500))) + $shop, 11500, 5000),
		'the prices hold their tax' => array(array('include' => 1, 'lines' => array($plain, $later), 'recipients' => $texas) + $shop, 11500, 5000),
		'a subscription that starts today is in both' => array(array('lines' => array($plain, array(1, 1, 2000, 0), $later), 'recipients' => $nobody) + $shop, 12990, 7578),
		'goods without tax beside a taxed subscription' => array(array('lines' => array(array(1, 1, 10000, null, 'untaxed'), $later), 'recipients' => $nobody) + $shop, 10000, 5413),
		'nothing is charged today' => array(array('lines' => array($later), 'recipients' => $nobody) + $shop, 0, 5413),
		'a second currency' => array(array('currency' => 'EUR', 'lines' => array($plain, $later), 'recipients' => $texas, 'discount' => 1000) + $shop, 11243, 5413),
		'a gift card is no lower charge' => array(array('lines' => array($plain, $later), 'recipients' => $nobody, 'gift_card' => 2500) + $shop, 10825, 5413),
	);
}

function test_cart_charged_today_is_what_the_checkout_charges()
{
	$cases = _cart_charged_today_cases();
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_cart_totals_run.php') . ' '
		. escapeshellarg(json_encode(array_column($cases, 0))) . ' 2>&1');
	$got = json_decode(substr($output, (int) strrpos($output, '@@') + 2), true);

	pg_assert_true(is_array($got), 'the helper answered: ' . substr($output, 0, 500));

	foreach (array_keys($cases) as $number => $name) {
		list($case, $today, $later) = $cases[$name];
		$cart = $got[$number];
		pg_assert_same($today, $cart['today']['amount'], $name . ': today');
		pg_assert_same($later, $cart['later']['amount'], $name . ': later');
		pg_assert_same($cart['checkout']['total'] + $cart['checkout']['gift_card'], $cart['today']['amount'], $name . ': the checkout');
		pg_assert_same($today, $cart['today_after']['amount'], $name . ': after the checkout took the tax');

		// Where each line is charged once, the two come to the cart's Total.
		if ($name !== 'a subscription that starts today is in both') {
			pg_assert_same($cart['total'], $today + $later, $name . ': the Total');
		}
	}

	$words = array_map(function ($cart) { return array($cart['today']['tax_word'], $cart['later']['tax_word']); }, array_combine(array_keys($cases), $got));
	pg_assert_same(array('estimated', 'estimated'), $words['no address yet']);
	pg_assert_same(array('', 'estimated'), $words['goods without tax beside a taxed subscription']);
	pg_assert_same(array('', ''), $words['the prices hold their tax']);
	pg_assert_same('', $got[1]['today_after']['tax_word'], 'the checkout took the tax');
}

// Each later payment is the amount the notice above the button says.
function test_cart_charged_later_takes_the_renewals()
{
	$line = array('price' => 5000, 'quantity' => 1, 'recurring' => 1, 'recurring_start_date' => '0000-00-00', 'start_days' => 30, 'taxable' => 1, 'tax_rate' => null, 'has_address' => true);
	$totals = array(
		'tax_lines' => array(array('item_id' => 1, 'start_days' => 0) + $line, array('item_id' => 2) + $line, array('item_id' => 3, 'recurring' => 0) + $line),
		'line_taxes' => array(1 => array('tax' => 1000, 'rate' => 20.0), 2 => array('tax' => 1000, 'rate' => 20.0), 3 => array('tax' => 1000, 'rate' => 20.0)),
		'estimate' => array(20.0, 0, '2027-01-01', false, 1, 0),
		'tax_estimated' => false,
		'tax_included' => false,
	);

	pg_assert_same(7200 + 6000, pg_cart_charged_later($totals, array(array('item' => 1, 'amount' => 7200), array('item' => 2, 'amount' => 6000)))['amount'], 'a price change on the way');
	pg_assert_same(6000, pg_cart_charged_later($totals, array(array('item' => 2, 'amount' => 6000)))['amount'], 'a subscription whose only payment is today');
}

// The word about a tax that is not in the figure yet.
function test_cart_charge_tax_word()
{
	$line = array('item_id' => 1, 'taxable' => 1, 'tax_rate' => null, 'has_address' => false, 'rates_in_use' => true);
	$none = array(1 => array('tax' => 0, 'rate' => 0.0));

	pg_assert_same('added', pg_cart_charge_tax_word(array($line), $none, 0, true, false), 'no rate to go by');
	pg_assert_same('', pg_cart_charge_tax_word(array($line), $none, 0, true, true), 'the prices hold it');
	pg_assert_same('', pg_cart_charge_tax_word(array($line), $none, 0, false, false), 'the checkout took none');
	pg_assert_same('', pg_cart_charge_tax_word(array(array('has_address' => true) + $line), $none, 0, true, false), 'an address without tax');
	pg_assert_same('', pg_cart_charge_tax_word(array(array('taxable' => 0) + $line), $none, 0, true, false), 'not taxable');
	pg_assert_same('', pg_cart_charge_tax_word(array(array('tax_rate' => '0.000') + $line), $none, 0, true, false), 'zero-rated');
	pg_assert_same('', pg_cart_charge_tax_word(array(array_diff_key($line, array('has_address' => 0, 'rates_in_use' => 0))), $none, 0, true, false), 'tax switched off');
	pg_assert_same('', pg_cart_charge_tax_word(array(array('rates_in_use' => false) + $line), $none, 0, true, false), 'a shop with no tax rate at all');
	pg_assert_same('', pg_cart_charge_tax_word(array($line), array(1 => array('tax' => 2000, 'rate' => 20.0)), 0, true, false), 'a discount took it all');
	pg_assert_same('estimated', pg_cart_charge_tax_word(array($line), array(1 => array('tax' => 2000, 'rate' => 20.0)), 1800, true, false));

	pg_assert_same('10.00', pg_cart_charge_html('10.00', ''));
	pg_assert_contains('Tax is added at the payment step', pg_cart_charge_html('10.00', 'added'));
	pg_assert_contains('Estimated, final at checkout', pg_cart_charge_html('10.00', 'estimated'));
}
