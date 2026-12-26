<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order's cost record and profit (includes/erp/order_profit.php):
 * product cost from the invoice's sale moves, then the kept average, then a
 * bundle's components; typed rates per payment method, shipping method and
 * marketplace account; the listing's commission estimate; refunds; revenue
 * by erp_profit_report()'s rule; a later real cost reworking the order; and
 * that the pass stays out of every money ledger.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

// An order of two plain lines, paid by card, shipped by method 3.
function erp_order_profit_test_input($changes = array())
{
	$input = array(
		'order' => array(
			'id' => 41, 'status' => 'complete', 'total' => 12000, 'gift_card_discount' => 0, 'tax' => 2000,
			'refunded_amount' => 0, 'shipping' => 500, 'payment_method' => 'Credit/Debit Card', 'erp_invoice_id' => 0,
		),
		'items' => array(
			array('id' => 501, 'product_id' => 7, 'quantity' => 2, 'price' => 3000, 'tax_total' => 1200),
			array('id' => 502, 'product_id' => 9, 'quantity' => 1, 'price' => 3500, 'tax_total' => 700),
		),
		'invoice_moves' => array(),
		'kept' => array(),
		'averages' => array(7 => 1000, 9 => 2000),
		'components' => array(),
		'rates' => array(),
		'shipping_methods' => array(3),
		'marketplace' => null,
		'recorded' => array(),
	);

	foreach ($changes as $key => $value) {
		$input[$key] = $value;
	}

	return $input;
}

// Pick the cost rows of one kind as ref => [source, amount].
function erp_order_profit_test_rows($result, $kind)
{
	$rows = array();

	foreach ($result['costs'] as $row) {
		if ($row['kind'] === $kind) {
			$rows[$row['ref']] = array($row['source'], $row['amount']);
		}
	}

	ksort($rows);

	return $rows;
}

// An invoiced order takes its product cost from the invoice's sale moves,
// one row for the invoice, whatever the averages say today.
function test_erp_order_profit_product_cost_from_invoice_moves()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'order' => array_merge(erp_order_profit_test_input()['order'], array('erp_invoice_id' => 88)),
		'invoice_moves' => array(
			array('product_id' => 7, 'quantity' => 2, 'cost_total' => 1800),
			array('product_id' => 9, 'quantity' => 1, 'cost_total' => 2100),
		),
	)));

	pg_assert_same(array('invoice:88' => array('invoice', 3900)), erp_order_profit_test_rows($result, 'product'));
	pg_assert_same(3900, $result['profit']['cost_product']);
	pg_assert_same('final', $result['profit']['state']);
}

// A move written with cost 0 (no cost known when the invoice was issued) is
// no real cost: the lines are costed at the average instead.
function test_erp_order_profit_zero_cost_move_falls_back_to_average()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'order' => array_merge(erp_order_profit_test_input()['order'], array('erp_invoice_id' => 88)),
		'invoice_moves' => array(
			array('product_id' => 7, 'quantity' => 2, 'cost_total' => 0),
			array('product_id' => 9, 'quantity' => 1, 'cost_total' => 2100),
		),
	)));

	pg_assert_same(array('item:501' => array('average', 2000), 'item:502' => array('average', 2000)),
		erp_order_profit_test_rows($result, 'product'));
}

// Without an invoice each line is costed at the average the pass first meets,
// and that figure is kept: a later average never rewrites it.
function test_erp_order_profit_average_is_kept()
{
	$first = erp_order_profit_compute(erp_order_profit_test_input());

	pg_assert_same(array('item:501' => array('average', 2000), 'item:502' => array('average', 2000)),
		erp_order_profit_test_rows($first, 'product'));

	$later = erp_order_profit_compute(erp_order_profit_test_input(array(
		'averages' => array(7 => 5000, 9 => 9000),
		'kept' => array('item:501' => 2000, 'item:502' => 2000),
	)));

	pg_assert_same(4000, $later['profit']['cost_product'], 'the kept average stays');
}

// A bundle line is costed by the unit cost its components were sold with,
// times the quantity per bundle and the bundles on the line.
function test_erp_order_profit_bundle_components()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'items' => array(array('id' => 601, 'product_id' => 30, 'quantity' => 2, 'price' => 5000, 'tax_total' => 2000)),
		'averages' => array(),
		'components' => array(601 => array(
			array('product_id' => 7, 'quantity' => 2, 'unit_cost' => 400),
			array('product_id' => 9, 'quantity' => 1, 'unit_cost' => 700),
		)),
	)));

	pg_assert_same(array('item:601' => array('bundle', 3000)), erp_order_profit_test_rows($result, 'product'));
	pg_assert_same('final', $result['profit']['state']);
}

// A line with no cost anywhere leaves the order Incomplete.
function test_erp_order_profit_unknown_cost_is_incomplete()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array('averages' => array(7 => 1000))));

	pg_assert_same(array('item:501' => array('average', 2000)), erp_order_profit_test_rows($result, 'product'));
	pg_assert_same('incomplete', $result['profit']['state']);
}

// A gift of money has no goods behind it: a donation line without a cost adds
// no row and leaves the order complete; goods without a cost beside it do not.
function test_erp_order_profit_donation_without_cost_is_not_incomplete()
{
	$gift = array('id' => 701, 'product_id' => 40, 'quantity' => 1, 'price' => 5000, 'tax_total' => 0);
	$goods = array('id' => 702, 'product_id' => 41, 'quantity' => 1, 'price' => 3000, 'tax_total' => 0);

	$incomplete = function ($items, $costless = array(40 => 'donation')) {
		return erp_order_profit_product_rows(erp_order_profit_test_input(array('items' => $items, 'averages' => array(), 'costless' => $costless)));
	};

	pg_assert_same(array('rows' => array(), 'incomplete' => false), $incomplete(array($gift)), 'a donation');
	pg_assert_same(array('rows' => array(), 'incomplete' => true), $incomplete(array($goods)), 'goods');
	pg_assert_same(array('rows' => array(), 'incomplete' => true), $incomplete(array($gift, $goods)), 'goods beside a donation');

	pg_assert_same(true, $incomplete(array($gift), array())['incomplete'], 'a deleted product tells no type');
}

// A donation that does carry a cost is costed as any other line.
function test_erp_order_profit_donation_with_cost_keeps_it()
{
	$gift = array('id' => 701, 'product_id' => 40, 'quantity' => 2, 'price' => 5000, 'tax_total' => 0);

	$average = erp_order_profit_compute(erp_order_profit_test_input(array('items' => array($gift), 'costless' => array(40 => 'donation'), 'averages' => array(40 => 300))));
	pg_assert_same(array('item:701' => array('average', 600)), erp_order_profit_test_rows($average, 'product'));

	$kept = erp_order_profit_compute(erp_order_profit_test_input(array('items' => array($gift), 'costless' => array(40 => 'donation'), 'averages' => array(), 'kept' => array('item:701' => 450))));
	pg_assert_same(array('item:701' => array('average', 450)), erp_order_profit_test_rows($kept, 'product'));
}

// The invoice's move of a donation holds no cost, so an invoiced order is
// costed line by line: the goods keep a row of their own, which Profitability
// never spreads over the donation, and nothing is missing.
function test_erp_order_profit_invoiced_donation_leaves_the_goods_their_row()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'order' => array_merge(erp_order_profit_test_input()['order'], array('erp_invoice_id' => 88)),
		'items' => array(
			array('id' => 501, 'product_id' => 7, 'quantity' => 2, 'price' => 3000, 'tax_total' => 1200),
			array('id' => 701, 'product_id' => 40, 'quantity' => 1, 'price' => 5000, 'tax_total' => 0),
		),
		'invoice_moves' => array(
			array('product_id' => 7, 'quantity' => 2, 'cost_total' => 1800),
			array('product_id' => 40, 'quantity' => 1, 'cost_total' => 0),
		),
		'averages' => array(7 => 1500),
		'costless' => array(40 => 'donation'),
	)));

	pg_assert_same(array('item:501' => array('average', 3000)), erp_order_profit_test_rows($result, 'product'));
	pg_assert_same('final', $result['profit']['state']);
}

// Goods turned into a donation later: the order is computed again (its basis
// changes), and the cost its line was sold with stays.
function test_erp_order_profit_goods_turned_into_a_donation_keep_the_spent_cost()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'items' => array(array('id' => 501, 'product_id' => 7, 'quantity' => 2, 'price' => 3000, 'tax_total' => 0)),
		'averages' => array(),
		'costless' => array(7 => 'donation'),
		'kept' => array('item:501' => 2000),
		'kept_sources' => array('item:501' => 'supplier'),
	)));

	pg_assert_same(array('item:501' => array('supplier', 2000)), erp_order_profit_test_rows($result, 'product'));
}

// An order with a donation has a basis of its own, so one computed before is
// taken again once; every other order keeps the one it has, byte for byte.
function test_erp_order_profit_basis_of_an_order_with_a_donation()
{
	$order = erp_order_profit_test_input()['order'];
	$before = md5('complete|12000|0|2000|0|500|Credit/Debit Card|0');

	pg_assert_same($before, erp_order_profit_basis($order), 'an order not asked');
	pg_assert_same($before, erp_order_profit_basis($order + array('has_donation' => false)), 'an order without a donation');

	$donation = erp_order_profit_basis($order + array('has_donation' => true));
	pg_assert_false($before === $donation, 'an order with a donation');
	pg_assert_same(1, preg_match('/^[0-9a-f]{32}$/', $donation));

	// What is saved is what the recheck compares.
	$result = erp_order_profit_compute(erp_order_profit_test_input(array('order' => $order + array('has_donation' => true))));
	pg_assert_same($donation, $result['profit']['basis']);
}

// The pass asks once per batch, on every read of orders: an order saved
// without the answer would be computed again on every run.
function test_erp_order_profit_run_asks_for_donations_per_batch()
{
	$source = pg_test_function_source('erp_order_profit_run');

	pg_assert_same(2, substr_count($source, 'erp_order_profit_with_costless(db_items('));
	pg_assert_same(2, substr_count($source, 'db_items('));
	pg_assert_same(1, substr_count(pg_test_function_source('erp_order_profit_with_costless'), 'db_items('));
}

// Without the rule in the read every donation and service would pass for goods.
function test_erp_order_profit_reads_what_costs_nothing()
{
	pg_assert_contains("'costless' => erp_profit_costless_products(", pg_test_function_source('erp_order_profit_input'));
}

// A plain line with no average takes the supplier feed's buy price (base
// minor units net of VAT), kept like an average, and the order is an
// Estimate; an average, when there is one, wins.
function test_erp_order_profit_supplier_buy_price()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'averages' => array(7 => 1000),
		'suppliers' => array(7 => 800, 9 => 1500),
	)));

	pg_assert_same(array('item:501' => array('average', 2000), 'item:502' => array('supplier', 1500)),
		erp_order_profit_test_rows($result, 'product'));
	pg_assert_same('estimate', $result['profit']['state'], 'a feed cost is an estimate');

	$later = erp_order_profit_compute(erp_order_profit_test_input(array(
		'averages' => array(7 => 1000, 9 => 2000),
		'suppliers' => array(),
		'kept' => array('item:501' => 2000, 'item:502' => 1500),
		'kept_sources' => array('item:501' => 'average', 'item:502' => 'supplier'),
	)));

	pg_assert_same(array('item:501' => array('average', 2000), 'item:502' => array('supplier', 1500)),
		erp_order_profit_test_rows($later, 'product'), 'the kept feed cost is never rewritten');
	pg_assert_same('estimate', $later['profit']['state'], 'and the order stays an estimate');
}

// The feed's buy price in the base currency: as kept in the base currency,
// else divided by units per base unit with round(); none without a rate.
function test_erp_order_profit_supplier_unit()
{
	pg_assert_same(1250, erp_order_profit_supplier_unit(1250, '', 'TRY', 0), 'no currency is the base');
	pg_assert_same(1250, erp_order_profit_supplier_unit(1250, 'try', 'TRY', 0), 'the base currency');
	pg_assert_same(35000, erp_order_profit_supplier_unit(1000, 'USD', 'TRY', 1 / 35), 'converted');
	pg_assert_same(3333, erp_order_profit_supplier_unit(100, 'EUR', 'TRY', 0.03), 'rounded, not cut');
	pg_assert_same(0, erp_order_profit_supplier_unit(1000, 'USD', 'TRY', 0), 'no rate, no cost');
	pg_assert_same(0, erp_order_profit_supplier_unit(0, '', 'TRY', 0), 'no buy price');
}

// Typed rates: percent plus fixed per payment method, a fixed cost per
// shipping method; either makes the order an Estimate.
function test_erp_order_profit_typed_rates()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'rates' => array(
			'payment' => array('Credit/Debit Card' => array('percent' => 2.49, 'fixed' => 25)),
			'shipping' => array('3' => array('percent' => 0, 'fixed' => 450)),
		),
	)));

	// 2.49% of 120.00 is 2.988, so 2.99, plus 0.25.
	pg_assert_same(array('' => array('rate', 324)), erp_order_profit_test_rows($result, 'payment'));
	pg_assert_same(array('' => array('rate', 450)), erp_order_profit_test_rows($result, 'shipping'));
	pg_assert_same('estimate', $result['profit']['state']);
	pg_assert_same(10000 - 4000 - 324 - 450, $result['profit']['net']);
}

// A marketplace order: the listing's commission rate times the line amount
// is the estimate; a product without one takes the account's typed rate.
function test_erp_order_profit_listing_estimate()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'marketplace' => array('account_id' => 5, 'commission' => array(7 => 15.0)),
		'rates' => array(
			'payment' => array('Credit/Debit Card' => array('percent' => 2.49, 'fixed' => 25)),
			'marketplace' => array('5' => array('percent' => 10, 'fixed' => 0)),
		),
	)));

	// Line 501: (2 x 30.00 + 12.00) x 15% = 10.80; line 502: (35.00 + 7.00) x 10% = 4.20;
	// one row, an estimate because a line took the listing's rate.
	pg_assert_same(array('' => array('estimate', 1500)), erp_order_profit_test_rows($result, 'marketplace'));
	pg_assert_same(array(), erp_order_profit_test_rows($result, 'payment'), 'the marketplace takes the payment');
	pg_assert_same('marketplace:5', $result['profit']['channel']);
}

// A refund lowers the revenue by its part without tax (the refund is paid
// tax included, the revenue is without tax); costs stay.
function test_erp_order_profit_refund()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'order' => array_merge(erp_order_profit_test_input()['order'], array('refunded_amount' => 2500)),
	)));

	// 25.00 of 120.00 paid with 20.00 tax: 25.00 x 100 / 120 = 20.83 without tax.
	pg_assert_same(10000 - 2083, $result['profit']['revenue']);
	pg_assert_same(10000 - 2083 - 4000, $result['profit']['net']);
}

// An order refunded in full has no revenue left, never the tax below zero.
function test_erp_order_profit_full_refund_leaves_no_revenue()
{
	pg_assert_same(0, erp_order_profit_revenue(array('total' => 12000, 'gift_card_discount' => 0, 'tax' => 2000, 'refunded_amount' => 12000)));
	pg_assert_same(0, erp_order_profit_revenue(array('total' => 5000, 'gift_card_discount' => 1500, 'tax' => 1083, 'refunded_amount' => 6500)));
	pg_assert_same(8000, erp_order_profit_revenue(array('total' => 8000, 'gift_card_discount' => 0, 'tax' => 0, 'refunded_amount' => 0)));
	pg_assert_same(5000, erp_order_profit_revenue(array('total' => 8000, 'gift_card_discount' => 0, 'tax' => 0, 'refunded_amount' => 3000)));
}

// Revenue is erp_profit_report()'s for an uninvoiced order: total plus the
// gift card part, less tax (erp_profit_uninvoiced_orders()).
function test_erp_order_profit_revenue_matches_profit_report()
{
	$orders = array(
		array('total' => 12000, 'gift_card_discount' => 0, 'tax' => 2000, 'refunded_amount' => 0),
		array('total' => 5000, 'gift_card_discount' => 1500, 'tax' => 1083, 'refunded_amount' => 0),
		array('total' => 0, 'gift_card_discount' => 4000, 'tax' => 667, 'refunded_amount' => 0),
	);

	$report = 0;
	$ours = 0;

	foreach ($orders as $order) {
		$report += $order['total'] + $order['gift_card_discount'] - $order['tax'];
		$ours += erp_order_profit_revenue($order);
	}

	pg_assert_same($report, $ours);
}

// A real figure recorded later (a gateway's fee, a label's price, a
// marketplace's deduction) replaces the rate or estimate of its kind.
function test_erp_order_profit_later_cost_reworks()
{
	$rates = array(
		'payment' => array('Credit/Debit Card' => array('percent' => 2.49, 'fixed' => 25)),
		'shipping' => array('3' => array('percent' => 0, 'fixed' => 450)),
	);

	$before = erp_order_profit_compute(erp_order_profit_test_input(array('rates' => $rates)));

	$after = erp_order_profit_compute(erp_order_profit_test_input(array(
		'rates' => $rates,
		'recorded' => array(
			array('kind' => 'payment', 'source' => 'gateway', 'ref' => 'iyzico:123', 'amount' => 310),
			array('kind' => 'shipping', 'source' => 'label', 'ref' => 'label:9', 'amount' => 390),
		),
	)));

	pg_assert_same(array(), erp_order_profit_test_rows($after, 'payment'), 'the pass writes no payment row beside the real one');
	pg_assert_same(array(), erp_order_profit_test_rows($after, 'shipping'));
	pg_assert_same(310, $after['profit']['cost_payment']);
	pg_assert_same(390, $after['profit']['cost_shipping']);
	pg_assert_same($before['profit']['net'] + 324 + 450 - 310 - 390, $after['profit']['net']);
	pg_assert_same('final', $after['profit']['state']);
}

// Margin: net over revenue without tax, as the profit report writes it.
function test_erp_order_profit_margin()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input());

	pg_assert_same(6000, $result['profit']['net']);
	pg_assert_same(60.0, $result['profit']['margin']);
}

// Accounting off: the pass reads and writes nothing (no database is reached
// in the test runner, so any query would fail the run).
function test_erp_order_profit_run_off()
{
	$result = erp_order_profit_run(function () {
		return 10;
	}, false);

	pg_assert_same('off', $result['reason']);
	pg_assert_same(0, $result['done']);
}

// The module writes its own two tables and nothing else: no receipt, till,
// bank or account move, no invoice settled, no payout record.
function test_erp_order_profit_writes_only_its_tables()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

	preg_match_all('/\b(?:INSERT(?:\s+IGNORE)?\s+INTO|(?<!KEY )UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+`?([a-z_]+)/', $source, $found);

	$tables = array_values(array_unique($found[1]));
	sort($tables);

	pg_assert_same(array('erp_order_costs', 'erp_order_profit'), $tables);
}

// The fingerprint changes with every figure the profit is built from.
function test_erp_order_profit_basis()
{
	$order = erp_order_profit_test_input()['order'];
	$basis = erp_order_profit_basis($order);

	pg_assert_same(32, strlen($basis));
	pg_assert_false($basis === erp_order_profit_basis(array_merge($order, array('refunded_amount' => 1))));
	pg_assert_false($basis === erp_order_profit_basis(array_merge($order, array('erp_invoice_id' => 5))));
	pg_assert_same($basis, erp_order_profit_basis($order));
}

// Two recipients on two shipping methods: each method's percent is taken on
// its own recipients' part of the shipping charge, not on the whole of it.
function test_erp_order_profit_shipping_rate_on_each_methods_part()
{
	$rates = array('shipping' => array('3' => array('percent' => 10, 'fixed' => 0), '4' => array('percent' => 10, 'fixed' => 100)));

	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'shipping_methods' => array(3, 4),
		'shipping_costs' => array(3 => 300, 4 => 200),
		'rates' => $rates,
	)));

	// 10% of 3.00 plus 10% of 2.00 and 1.00 fixed: 0.30 + 1.20.
	pg_assert_same(array('' => array('rate', 150)), erp_order_profit_test_rows($result, 'shipping'));

	// One method: its rate on the order's whole shipping charge, as before.
	$one = erp_order_profit_compute(erp_order_profit_test_input(array(
		'shipping_methods' => array(3),
		'shipping_costs' => array(3 => 500),
		'rates' => $rates,
	)));

	pg_assert_same(array('' => array('rate', 50)), erp_order_profit_test_rows($one, 'shipping'));
}

// A rate or estimate is one row per kind with an empty reference: two
// shipping methods with rates add up into one row, and no two rows of an
// order share kind and reference (the table's unique key).
function test_erp_order_profit_rate_rows_never_pile_up()
{
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'shipping_methods' => array(3, 4, 3),
		'rates' => array(
			'payment' => array('Credit/Debit Card' => array('percent' => 0, 'fixed' => 100)),
			'shipping' => array('3' => array('percent' => 0, 'fixed' => 450), '4' => array('percent' => 0, 'fixed' => 300)),
		),
	)));

	pg_assert_same(array('' => array('rate', 750)), erp_order_profit_test_rows($result, 'shipping'));

	$keys = array();

	foreach ($result['costs'] as $row) {
		$keys[] = $row['kind'] . '|' . $row['ref'];

		if (in_array($row['source'], array('rate', 'estimate'), true)) {
			pg_assert_same('', $row['ref'], 'a rate or estimate row has the empty reference');
		}
	}

	pg_assert_same(count($keys), count(array_unique($keys)));
}

// The margin is net x 100 / revenue rounded to one decimal, and null when
// there is no revenue.
function test_erp_order_profit_margin_rule()
{
	pg_assert_same(33.3, erp_order_profit_margin(1, 3));
	pg_assert_same(-12.5, erp_order_profit_margin(-125, 1000));
	pg_assert_same(null, erp_order_profit_margin(-500, 0));

	$free = erp_order_profit_compute(erp_order_profit_test_input(array(
		'order' => array_merge(erp_order_profit_test_input()['order'], array('total' => 0, 'tax' => 0)),
	)));

	pg_assert_same(0, $free['profit']['revenue']);
	pg_assert_same(null, $free['profit']['margin']);
}

// A payment service's fee in the order's currency is kept as it is; in
// another currency it is converted at the payment's rate, else the day's,
// with erp_to_base()'s rounding; with no rate it is not written.
function test_erp_order_profit_fee_amount()
{
	pg_assert_same(292, erp_order_profit_fee_amount(array('fee' => 292, 'fee_currency' => '', 'fee_rate' => 0.0), 'TRY', 0.0));
	pg_assert_same(292, erp_order_profit_fee_amount(array('fee' => 292, 'fee_currency' => 'TRY', 'fee_rate' => 0.0), 'try', 0.0));
	pg_assert_same(0, erp_order_profit_fee_amount(array('fee' => 0, 'fee_currency' => '', 'fee_rate' => 0.0), 'TRY', 0.0));

	// 9 cents of USD at 107.14 / 3.18 = 303.2...
	pg_assert_same(303, erp_order_profit_fee_amount(array('fee' => 9, 'fee_currency' => 'USD', 'fee_rate' => 10714 / 318), 'TRY', 40.0), 'the payment\'s rate before the day\'s');
	// 4.65 USD at the day's 33.6789 is 156.606..., half away from zero.
	pg_assert_same(15661, erp_order_profit_fee_amount(array('fee' => 465, 'fee_currency' => 'USD', 'fee_rate' => 0.0), 'TRY', 33.6789));
	pg_assert_same(null, erp_order_profit_fee_amount(array('fee' => 465, 'fee_currency' => 'USD', 'fee_rate' => 0.0), 'TRY', 0.0), 'no rate at all');
	pg_assert_same(null, erp_order_profit_fee_amount(array('fee' => null), 'TRY', 1.0));
	pg_assert_same(null, erp_order_profit_fee_amount(array('fee' => -5), 'TRY', 1.0));
}

// Accounting off: recording a fee reads and writes nothing (no database is
// reached in the test runner, so any query would fail the run).
function test_erp_order_profit_record_fee_off()
{
	pg_assert_false(erp_order_profit_record_fee(41, array('fee' => 292, 'fee_currency' => '', 'fee_rate' => 0.0), false));
	pg_assert_false(erp_order_profit_record_fee(0, array('fee' => 292), true), 'no order');
	pg_assert_false(erp_order_profit_record_fee(41, array('fee' => null), true), 'no fee');
}

// The fee is a payment row of source gateway under the one documented
// reference, which the pass never removes and which stands in for the rate.
function test_erp_order_profit_gateway_fee_replaces_the_rate()
{
	pg_assert_same('gateway', ERP_ORDER_PROFIT_GATEWAY_REF);
	pg_assert_false(in_array('gateway', erp_order_profit_pass_sources(), true));

	$rates = array('payment' => array('Credit/Debit Card' => array('percent' => 2.49, 'fixed' => 25)));
	$result = erp_order_profit_compute(erp_order_profit_test_input(array(
		'rates' => $rates,
		'recorded' => array(array('kind' => 'payment', 'source' => 'gateway', 'ref' => ERP_ORDER_PROFIT_GATEWAY_REF, 'amount' => 292)),
	)));

	pg_assert_same(array(), erp_order_profit_test_rows($result, 'payment'));
	pg_assert_same(292, $result['profit']['cost_payment']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
	pg_assert_true(strpos($source, "VALUES (?, 'payment', 'gateway', ?, ?, ?, ?)") !== false, 'the fee row is kind payment, source gateway');
}
