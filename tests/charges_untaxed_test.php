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

// The goods lines of an order as erp_order_charge_lines() takes them, each
// rate's tax on the sum of its lines.
function charges_untaxed_test_goods(array $lines, $step = 1)
{
	$taxes = pg_tax_by_rate($lines, $step);
	$goods = array();

	foreach ($lines as $key => $line) {
		$goods[$key] = array('line_total' => $line['amount'], 'discount_amount' => 0, 'tax_rate' => (float) $line['rate'], 'tax_total' => $taxes[$key])
			+ (isset($line['apart']) ? array('apart' => $line['apart']) : array());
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
	$in_area = function ($country) {
		return in_array($country, array('DE', 'FR'), true);
	};
	$cases = array(
		'the box, in the shop\'s own country' => array(true, 'exempt', 'DE'),
		'reverse charge, abroad' => array(true, 'reverse_charge', 'FR'),
		'reverse charge, goods kept in the shop\'s country' => array(false, 'reverse_charge', 'DE'),
		'outside the tax area' => array(true, 'taxed', 'ch'),
		'a listed country' => array(false, 'taxed', 'FR'),
		'the shop\'s own country in no zone' => array(false, 'taxed', 'DE'),
		'no address yet' => array(false, 'taxed', ''),
		'no address yet, with a VAT id' => array(false, 'reverse_charge', ''),
	);

	foreach ($cases as $what => $case) {
		pg_assert_same($case[0], pg_recipient_pays_no_tax($case[1], 4, $case[2], '', 'DE', $in_area), $what);
	}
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
