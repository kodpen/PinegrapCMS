<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the charges of a buyer who pays no tax
 * (includes/fn/charges_untaxed.php): the shipping without the tax it holds is
 * the net the invoice of a buyer in the shop's own country shows for the same
 * goods, who is charged it so, and the invoice of an order with a taxed and an
 * untaxed recipient.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_order.php');

// The goods lines of an order as erp_order_charge_lines() takes them, each
// rate's tax on the sum of its lines.
function charges_untaxed_test_goods(array $lines, $step = 1)
{
	$taxes = pg_tax_by_rate($lines, $step);
	$goods = array();

	foreach ($lines as $key => $line) {
		$goods[$key] = array('line_total' => $line['amount'], 'discount_amount' => 0, 'tax_rate' => (float) $line['rate'], 'tax_total' => $taxes[$key])
			+ array_intersect_key($line, array('apart' => 0, 'unsent' => 0));
	}

	return $goods;
}

// A whole order through the shipped readers, in a process of its own.
function charges_untaxed_test_run(array $with = array())
{
	$shop = $with + array(
		'country' => 'DE', 'currency' => 'EUR', 'tax' => true, 'by_country' => false, 'charges' => '', 'step' => 1, 'discount' => 0, 'form' => array(),
		'zones' => array('DE' => '19.000', 'FR' => '20.000'),
		'order' => array(),
		'ship_tos' => array(array('id' => 4, 'country' => 'CH', 'shipping_cost' => 840, 'original_shipping_cost' => 0)),
		'lines' => array(array()),
	);
	$shop['order'] += array('status' => 'incomplete', 'type' => 'online', 'order_date' => 0, 'tax_exempt' => 0, 'vat_id' => '');

	foreach ($shop['ship_tos'] as $key => $ship_to) {
		$shop['ship_tos'][$key] = $ship_to + array('state' => '', 'shipping_cost' => 840, 'original_shipping_cost' => 0);
	}

	foreach ($shop['lines'] as $key => $line) {
		$shop['lines'][$key] = $line + array('id' => $key + 1, 'ship_to_id' => 4, 'price' => 10000, 'quantity' => 1, 'recurring_start_date' => '', 'charged_rate' => '0.000',
			'taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard', 'recurring' => 0, 'start' => 0, 'selection_type' => 'checkbox');
	}

	$out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/charges_untaxed_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1');
	$answer = json_decode((string) $out, true);

	if (!is_array($answer)) {
		throw new Exception('the order did not run: ' . $out);
	}

	return $answer;
}

function test_charges_untaxed_is_the_net_of_the_own_buyers_invoice()
{
	pg_assert_same(706, pg_charge_without_tax(840, array(array('amount' => 10000, 'rate' => '19.000'))));
	pg_assert_same(840, pg_charge_without_tax(840, array(array('amount' => 10000, 'rate' => 0))), 'goods at 0 for everybody');
	pg_assert_same(840, pg_charge_without_tax(840, array()), 'nothing charged today');
	pg_assert_same(0, pg_charge_without_tax(0, array(array('amount' => 10000, 'rate' => 19))), 'free shipping');

	mt_srand(20261224);
	$rates = array(19, 7, 20, 10, 5.5, 0, 25);

	for ($run = 0; $run < 1500; $run++) {
		$step = mt_rand(0, 4) ? 1 : 100;
		$lines = array();

		for ($count = mt_rand(1, 4); $count > 0; $count--) {
			$lines[] = array('amount' => mt_rand(1, 20000) * $step, 'rate' => $rates[mt_rand(0, 6)]);
		}

		$gross = mt_rand(1, 3000) * $step;

		foreach (array(false, true) as $settle) {
			$charged = $settle ? pg_order_charges_reachable($lines, 0, array('shipping' => $gross), $step)['shipping'] : $gross;
			$invoice = erp_order_charge_lines(charges_untaxed_test_goods($lines, $step), array('shipping' => array('Shipping', $charged)), true, array(), $step)['shipping'];

			pg_assert_same(array_sum(array_column($invoice, 'line_total')), pg_charge_without_tax($gross, $lines, $settle, $step),
				$gross . ' on ' . json_encode($lines) . ($settle ? ' settled' : ''));
		}
	}
}

// The surcharge is a percentage of what is paid. On goods and shipping
// without tax it is the own buyer's surcharge without tax already: taking the
// tax out of it once more would charge less than that.
function test_charges_untaxed_surcharge_and_instalments_follow_the_amount()
{
	$own = pg_express_order_charged_totals(array(array('price' => 10000, 'quantity' => 1, 'tax_total' => 1900, 'tax_rate' => '19.000')), 0, 840, 0, '3.000', '2026-12-24', false);
	$untaxed = pg_express_order_charged_totals(array(array('price' => 10000, 'quantity' => 1, 'tax_total' => 0, 'tax_rate' => '0.000')), 0, 706, 0, '3.000', '2026-12-24', false);
	$goods = charges_untaxed_test_goods(array(array('amount' => 10000, 'rate' => 19)));

	foreach (array('surcharge' => array($own['surcharge'], $untaxed['surcharge']), 'installment' => array((int) round(12740 * 0.05), (int) round(10706 * 0.05))) as $name => $pair) {
		$invoice = erp_order_charge_lines($goods, array($name => array($name, $pair[0])), true)[$name];
		pg_assert_same($invoice[0]['line_total'], $pair[1], $name);
	}

	pg_assert_same(10706, $untaxed['total']);
}

function test_charges_untaxed_who_pays_no_tax()
{
	// Pays no tax, mode, country, zone rate as the database gives it, the rates of the goods.
	$cases = array(
		'the box, in the shop\'s own country' => array(true, 'exempt', 'DE', '19.000', array(0.0)),
		'reverse charge, abroad' => array(true, 'reverse_charge', 'FR', '20.000', array(0.0)),
		'reverse charge, goods kept in the shop\'s country' => array(false, 'reverse_charge', 'DE', '19.000', array(19.0)),
		'outside the tax area' => array(true, 'taxed', 'ch', false, array(0.0)),
		'a listed country' => array(false, 'taxed', 'FR', '20.000', array(20.0)),
		'a listed country, a book of 0 %' => array(false, 'taxed', 'FR', '20.000', array(0.0)),
		'the shop\'s own country in no zone' => array(false, 'taxed', 'DE', false, array(0.0)),
		'no address yet' => array(false, 'taxed', '', false, array(0.0)),
		'no address yet, with a VAT id' => array(false, 'reverse_charge', '', false, array(0.0)),
		'no address yet, a zone of 0 %' => array(false, 'taxed', '', '0.000', array(0.0)),
		'a zone of 0 %' => array(true, 'taxed', 'NO', '0.000', array(0.0, 0.0)),
		'a zone of 0 % for a state of the shop\'s country' => array(true, 'taxed', 'DE', '0.000', array(0.0)),
		'a zone of 0 %, a product taxed at its own rate' => array(false, 'taxed', 'NO', '0.000', array(19.0)),
		'a zone of 0 %, one of two products taxed' => array(false, 'taxed', 'NO', '0.000', array(0.0, 19.0)),
	);

	foreach ($cases as $what => $case) {
		pg_assert_same($case[0], pg_recipient_pays_no_tax($case[1], 4, $case[2], 'DE', $case[3], $case[4]), $what);
	}
}

// The rate the goods are charged at, asked by the checkout's tax pass and by
// the shipping.
function test_charges_untaxed_line_rate_of_a_buyer()
{
	$rate = function ($mode, $country, $zone_rate, $product_rate = null, $list_country = '', $class = 'standard') {
		return pg_buyer_line_tax_rate(array('taxable' => 1, 'tax_rate' => $product_rate, 'tax_class' => $class), $mode, 4, $country, 'DE', $zone_rate, $list_country, '2026-12-25', true);
	};

	pg_assert_same(0.0, $rate('taxed', 'NO', '0.000'), 'a zone of 0 %');
	pg_assert_same(19.0, $rate('taxed', 'NO', '0.000', '19.000'), 'the product\'s own rate stands in a zone of 0 %');
	pg_assert_same(0.0, $rate('taxed', 'CH', false, '19.000'), 'and not outside every zone');
	pg_assert_same(20.0, $rate('taxed', 'FR', '20.000'));
	pg_assert_same(0.0, $rate('taxed', 'FR', 20.0, null, 'FR', 'zero'), 'a class of 0 on the list');
	pg_assert_same(0.0, $rate('exempt', 'DE', '19.000'));
	pg_assert_same(0.0, $rate('reverse_charge', 'FR', '20.000'));
	pg_assert_same(19.0, $rate('reverse_charge', 'DE', '19.000'));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$goods = substr($source, strpos($source, 'function update_order_item_taxes('), 12000);
	pg_assert_contains('pg_buyer_line_tax_rate(', $goods, 'the goods ask it');
	pg_assert_false(strpos($goods, 'pg_tax_class_line_rate('), 'and nothing beside it');
}

function test_charges_untaxed_zone_of_zero()
{
	$zones = array('DE' => '19.000', 'NO' => '0.000');
	$to = array(array('id' => 4, 'country' => 'NO'));

	$norway = charges_untaxed_test_run(array('zones' => $zones, 'ship_tos' => $to));
	pg_assert_same(array(array('4' => 706), 'No tax: this charge is without tax.'), array($norway['costs'], $norway['text']));

	$own = charges_untaxed_test_run(array('zones' => $zones, 'ship_tos' => $to, 'lines' => array(array('tax_rate' => '19.000'))));
	pg_assert_same(array(array('4' => 840), ''), array($own['costs'], $own['text']), 'its goods are taxed at their own rate');

	$mixed = charges_untaxed_test_run(array('zones' => $zones, 'ship_tos' => $to, 'lines' => array(array(), array('tax_rate' => '19.000'))));
	pg_assert_same(array(array('4' => 840), ''), array($mixed['costs'], $mixed['text']), 'shared by the goods as typed');

	// A shop that keeps its rates on the products and its own zone at 0.
	foreach (array(null, '19.000') as $rate) {
		$home = charges_untaxed_test_run(array('zones' => array('DE' => '0.000'), 'ship_tos' => array(array('id' => 4, 'country' => 'DE')), 'lines' => array(array('tax_rate' => $rate))));
		pg_assert_same(array(array('4' => 840), ''), array($home['costs'], $home['text']), 'the own buyer pays as typed');
	}

	$both = charges_untaxed_test_run(array('zones' => $zones,
		'ship_tos' => array(array('id' => 4, 'country' => 'NO'), array('id' => 5, 'country' => 'DE')),
		'lines' => array(array(), array('ship_to_id' => 5, 'charged_rate' => '19.000')),
	));
	pg_assert_same(array('4' => 706, '5' => 840), $both['costs']);
	pg_assert_same(array('1' => 706, '2' => null), $both['apart']);
}

function test_charges_untaxed_whole_orders()
{
	$swiss = charges_untaxed_test_run();
	pg_assert_same(array('4' => 706), $swiss['costs']);
	pg_assert_same('No tax: this charge is without tax.', $swiss['text']);

	$exempt = charges_untaxed_test_run(array('order' => array('tax_exempt' => 1), 'ship_tos' => array(array('id' => 4, 'country' => 'DE'))));
	pg_assert_same(array('4' => 706), $exempt['costs'], 'the tax-exempt box');

	$reverse = charges_untaxed_test_run(array('order' => array('tax_exempt' => 1, 'vat_id' => 'FR1'), 'ship_tos' => array(array('id' => 4, 'country' => 'FR'))));
	pg_assert_same(array('4' => 706), $reverse['costs'], 'the reverse charge');

	$offer = charges_untaxed_test_run(array('ship_tos' => array(array('id' => 4, 'country' => 'CH', 'shipping_cost' => 420, 'original_shipping_cost' => 840))));
	pg_assert_same(array(array('4' => 353), array('4' => 706)), array($offer['costs'], $offer['original']), 'half off by an offer');

	$yen = charges_untaxed_test_run(array('country' => 'JP', 'currency' => 'JPY', 'step' => 100, 'zones' => array('JP' => '10.000'),
		'lines' => array(array('price' => 500000)), 'ship_tos' => array(array('id' => 4, 'country' => 'US', 'shipping_cost' => 80000))));
	pg_assert_same(array('4' => 72700), $yen['costs'], '800 yen are 727 and 73');

	$form = charges_untaxed_test_run(array('ship_tos' => array(array('id' => 4, 'country' => '')), 'form' => array('4' => array('country' => 'NO', 'state' => ''))));
	pg_assert_same(array('4' => 706), $form['costs'], 'the address the express order form shows');
}

// What stays as typed: a taxed recipient, a placed order, a shop whose charges
// hold no tax or that has no rate of its own, and tax switched off.
function test_charges_untaxed_exchange_order_stands_on_the_first_orders_exemption()
{
	$with = array(
		'certificates' => true,
		'ship_tos' => array(array('id' => 4, 'country' => 'DE'), array('id' => 5, 'country' => 'FR')),
		'lines' => array(array('tax_total' => 0), array('ship_to_id' => 5, 'tax_total' => 2000, 'charged_rate' => '20.000')),
	);

	$cart = charges_untaxed_test_run($with + array('order' => array('tax_exempt' => 1, 'follows_order_id' => 0)));
	pg_assert_same(array(4 => 840, 5 => 840), $cart['costs'], 'an order of the shop asks for a certificate');

	$exchange = charges_untaxed_test_run($with + array('order' => array('tax_exempt' => 1, 'follows_order_id' => 50)));
	pg_assert_same(array(4 => 706, 5 => 840), $exchange['costs'], 'an exchange follows its lines, whatever certificate there is today');
}

function test_charges_untaxed_leaves_the_others_as_typed()
{
	$as_typed = array(
		'a German buyer' => array('ship_tos' => array(array('id' => 4, 'country' => 'DE'))),
		'a listed country' => array('ship_tos' => array(array('id' => 4, 'country' => 'FR'))),
		'a placed order' => array('order' => array('status' => 'complete')),
		'charges set as not taxed' => array('charges' => 'none'),
		'a United States shop' => array('country' => 'US', 'currency' => 'USD', 'zones' => array('US' => '8.250')),
		'a shop in no zone of its own' => array('zones' => array('FR' => '20.000')),
		'tax switched off' => array('tax' => false),
	);

	foreach ($as_typed as $what => $with) {
		$answer = charges_untaxed_test_run($with);
		pg_assert_same(array(array('4' => 840), ''), array($answer['costs'], $answer['text']), $what);
	}
}

function test_charges_untaxed_each_recipient_for_itself()
{
	$both = charges_untaxed_test_run(array(
		'ship_tos' => array(array('id' => 4, 'country' => 'CH'), array('id' => 5, 'country' => 'DE')),
		'lines' => array(array('tax_rate' => '7.000'), array('ship_to_id' => 5, 'charged_rate' => '19.000')),
	));

	pg_assert_same(array('4' => 785, '5' => 840), $both['costs'], 'the Swiss one by its own goods, at 7 %');
	pg_assert_same('No tax: a part of this charge is without tax.', $both['text']);
	pg_assert_same(array('1' => 785, '2' => null), $both['apart']);
}

// What is taken out of a charge is the rate this product carries for a buyer
// at the shop's own address, never the home zone's as such: a product at 0
// at home holds no tax.
function test_charges_untaxed_takes_out_what_the_home_buyer_is_charged()
{
	$date = '2026-12-25';
	$zero = array();

	foreach (array('19.000', '0.000', false) as $zone) {
		foreach (array(true, false) as $by_country) {
			$own = pg_shop_own_tax_state_for($zone, 'DE', $by_country, $date);
			$home = array(pg_tax_buyer_zone_rate($zone, 'DE', $by_country, $date), pg_tax_buyer_list_country($zone, 'DE', $by_country, $date));

			foreach (array('standard', 'reduced', 'zero') as $class) {
				foreach (array(null, '', '0.000', '7.000', '19.000') as $rate) {
					foreach (array(1, 0) as $taxable) {
						$product = array('taxable' => $taxable, 'tax_rate' => $rate, 'tax_class' => $class);
						$charged = pg_buyer_line_tax_rate($product, 'taxed', 4, 'DE', 'DE', $home[0], $home[1], $date, true);
						$what = json_encode(array($zone, $by_country, $product));

						pg_assert_same($charged, pg_order_line_tax_rate(true, $taxable, pg_shop_own_product_rate($own, $rate, $class), $own['zone_rate']), $what);

						if ($taxable && ($rate === null)) {
							$zero[json_encode($zone) . ' ' . json_encode($by_country) . ' ' . $class] = $charged;
						}
					}
				}
			}
		}
	}

	pg_assert_same(array(19.0, 7.0, 0.0), array($zero['false true standard'], $zero['false true reduced'], $zero['false true zero']), 'the list alone: by the class');
	pg_assert_same(19.0, $zero['"19.000" true zero'], 'under a zone the class is not read, at home either');
	pg_assert_same(0.0, $zero['false false standard'], 'no rate at home');
}

// The invoice of such an order: 7.06 at 0 for the one, 8.40 as 7.06 and 1.34
// for the other. Before, 15.46 were shared by the goods and half of the
// Swiss shipping was given tax.
function test_charges_untaxed_invoice_keeps_the_shipping_apart()
{
	$lines = array(array('amount' => 10000, 'rate' => 0, 'apart' => 706), array('amount' => 10000, 'rate' => 19));
	$invoice = erp_order_charge_lines(charges_untaxed_test_goods($lines), array('shipping' => array('Shipping', 1546)), true, array('shipping'))['shipping'];
	$by_rate = array();

	foreach ($invoice as $line) {
		$by_rate[(string) $line['tax_rate']] = array($line['line_total'], $line['tax_total']);
	}

	ksort($by_rate);
	pg_assert_same(array(array(706, 0), array(706, 134)), array_values($by_rate));

	// The checkout settles what the invoice then reaches: the taxed goods'
	// 57.93 give up a cent, whatever the other recipient bought.
	$lines = array(array('amount' => 5000, 'rate' => 0, 'apart' => 706), array('amount' => 3995, 'rate' => 20));
	pg_assert_same(array('shipping' => 706 + 998), pg_order_charges_reachable($lines, 0, array('shipping' => 706 + 999)));
	$invoice = erp_order_charge_lines(charges_untaxed_test_goods($lines), array('shipping' => array('Shipping', 1705)), true, array('shipping'))['shipping'];
	pg_assert_same(1704, array_sum(array_column($invoice, 'line_total')) + array_sum(array_column($invoice, 'tax_total')));
}

function test_charges_untaxed_recipients_apart()
{
	$line = function ($id, $country, $rate) {
		return array('ship_to_id' => $id, 'country' => $country, 'rate' => $rate);
	};

	pg_assert_same(array(4), pg_order_recipients_apart(array($line(4, 'CH', '0.000'), $line(5, 'DE', '19.000')), 'DE'));
	pg_assert_same(array(4), pg_order_recipients_apart(array($line(4, 'CH', '0.000'), $line(0, null, '19.000')), 'DE'), 'beside a taxed download');
	pg_assert_same(array(), pg_order_recipients_apart(array($line(4, 'CH', '0.000')), 'DE'), 'all without tax');
	pg_assert_same(array(), pg_order_recipients_apart(array($line(4, 'DE', '0.000'), $line(5, 'DE', '19.000')), 'DE'), 'a book of 0 % at home');
	pg_assert_same(array(), pg_order_recipients_apart(array($line(4, 'FR', '0.000'), $line(4, 'FR', '20.000')), 'DE'), 'one taxed line');
	pg_assert_same(array(), pg_order_recipients_apart(array($line(4, 'CH', null), $line(5, 'DE', '19.000')), 'DE'), 'no rate kept');
}

// Cloth of 18.60 at 9 % beside a gift card of 25.00 that is sent to nobody:
// the whole shipping of 6.95 is the cloth's, 6.37 and 0.58 with the tax taken on
// the sum of the two. The surcharge stays shared by the whole order.
function test_charges_untaxed_shipping_is_shared_by_the_lines_that_are_sent()
{
	$lines = array(array('amount' => 1860, 'rate' => 9), array('amount' => 2500, 'rate' => 0, 'unsent' => true));
	$charges = array('shipping' => 695, 'surcharge' => 300);
	$by_rate = function (array $lines, $name) use ($charges) {
		$invoice = erp_order_charge_lines(charges_untaxed_test_goods($lines), array($name => array($name, $charges[$name])), true)[$name];
		$sums = array();

		foreach ($invoice as $line) {
			$sums[(string) (float) $line['tax_rate']] = array($line['line_total'], $line['tax_total']);
		}

		ksort($sums);

		return $sums;
	};
	$all = $lines;
	unset($all[1]['unsent']);

	pg_assert_same(array('9' => array(637, 58)), $by_rate($lines, 'shipping'));
	pg_assert_same(array('0', '9'), array_map('strval', array_keys($by_rate($all, 'shipping'))), 'an order of before, or one with no recipient');
	pg_assert_same($by_rate($all, 'surcharge'), $by_rate($lines, 'surcharge'));

	// The checkout settles the same shipping as the invoice, and the tax the
	// order's page names is the invoice's.
	pg_assert_same(array('shipping' => 695), pg_order_charges_reachable($lines, 0, array('shipping' => 695)));
	$named = array(array('amount' => 1860, 'rate' => 9.0, 'tax' => 167), array('amount' => 2500, 'rate' => 0.0, 'tax' => 0, 'unsent' => true));
	pg_assert_same(58, array_sum(pg_order_charge_taxes($named, array('shipping' => 695))));

	// Goods of no price are sent: there is nothing else to share it by.
	$free = array(array('amount' => 0, 'rate' => 9), array('amount' => 2500, 'rate' => 19, 'unsent' => true));
	pg_assert_same(array('19'), array_map('strval', array_keys($by_rate($free, 'shipping'))));
}

function test_charges_untaxed_checkout_and_invoice_meet_beside_a_gift_card()
{
	foreach (array(array(9, 0), array(20, 0), array(19, 7), array(8.1, 2.6)) as $rates) {
		for ($shipping = 500; $shipping < 700; $shipping += 7) {
			$lines = array(array('amount' => 1860, 'rate' => $rates[0]), array('amount' => 2500, 'rate' => $rates[1], 'unsent' => true));
			$settled = pg_order_charges_reachable($lines, 0, array('shipping' => $shipping))['shipping'];
			$invoice = erp_order_charge_lines(charges_untaxed_test_goods($lines), array('shipping' => array('Shipping', $settled)), true)['shipping'];
			$total = array_sum(array_column($invoice, 'line_total')) + array_sum(array_column($invoice, 'tax_total'));
			pg_assert_same($settled, $total, $shipping . ' at ' . implode(' and ', $rates));
		}
	}
}

// Goods a discount took whole: the shipping still leaves without the tax of
// their rate, and with a cent left it is as it was.
function test_charges_untaxed_goods_that_come_free()
{
	foreach (array(10000 => 706, 9999 => 706, 5000 => 706) as $discount => $cost) {
		pg_assert_same(array(4 => $cost), charges_untaxed_test_run(array('discount' => $discount))['costs'], 'discount ' . $discount);
	}

	pg_assert_same(array(4 => 706), charges_untaxed_test_run(array('lines' => array(array('price' => 0))))['costs'], 'goods without a price');
	pg_assert_same(array(4 => 840), charges_untaxed_test_run(array('discount' => 10000, 'lines' => array(array('tax_rate' => '0.000'))))['costs'], 'goods at 0 % for everybody');
}

function test_charges_untaxed_lines_sent_to_nobody()
{
	$line = function ($id, $rate) {
		return array('ship_to_id' => $id, 'rate' => $rate);
	};

	pg_assert_same(array(2), pg_order_lines_unsent(array(1 => $line(4, '9.000'), 2 => $line(0, '0.000'))));
	pg_assert_same(array(), pg_order_lines_unsent(array(1 => $line(0, '9.000'), 2 => $line(0, '0.000'))), 'nothing is sent');
	pg_assert_same(array(), pg_order_lines_unsent(array(1 => $line(4, '9.000'), 2 => $line(5, '0.000'))), 'everything is');
	pg_assert_same(array(), pg_order_lines_unsent(array(1 => $line(4, null), 2 => $line(0, '0.000'))), 'no rate kept');
}

// From the first such checkout on; an order placed before keeps its shares.
function test_charges_untaxed_lines_sent_to_nobody_from_the_first_checkout_on()
{
	$with = array('ship_tos' => array(array('id' => 4, 'country' => 'DE')),
		'lines' => array(array('charged_rate' => '19.000'), array('ship_to_id' => 0, 'charged_rate' => '0.000')));
	$placed = array('status' => 'complete', 'order_date' => 1800000000);

	$cart = charges_untaxed_test_run($with);
	pg_assert_same(array(2), $cart['unsent']);
	pg_assert_true($cart['sent_since'] > 0, 'the moment is kept');

	pg_assert_same(array(), charges_untaxed_test_run($with + array('order' => $placed))['unsent'], 'a shop that never held one');
	pg_assert_same(array(), charges_untaxed_test_run($with + array('order' => $placed, 'kept' => array('shipping_sent_since' => '1800000001')))['unsent'], 'placed before');
	pg_assert_same(array(2), charges_untaxed_test_run($with + array('order' => $placed, 'kept' => array('shipping_sent_since' => '1800000000')))['unsent'], 'placed since');
	pg_assert_same(array(), charges_untaxed_test_run($with + array('order' => array('type' => 'marketplace')))['unsent'], 'a marketplace');

	$same = $with;
	$same['lines'][1]['charged_rate'] = '19.000';
	pg_assert_same(0, charges_untaxed_test_run($same)['sent_since'], 'one rate: nothing to share');
}
