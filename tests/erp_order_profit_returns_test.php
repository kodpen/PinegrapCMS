<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what return invoices take off an order's profit
 * (includes/erp/order_profit_returns.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');

// An order of two mugs at 50.00 and a lamp at 100.00, 10% tax, no shipping:
// 220.00 paid, 200.00 without tax. The mugs cost 20.00 each, the lamp 60.00.
function erp_order_profit_returns_test_order($more = array())
{
	return $more + array('id' => 7, 'status' => 'complete', 'total' => 22000, 'gift_card_discount' => 0, 'tax' => 2000,
		'refunded_amount' => 0, 'shipping' => 0, 'payment_method' => '', 'erp_invoice_id' => 70);
}

// Lines are taken back as invoice line => units; 701 the mugs, 702 the lamp.
function erp_order_profit_returns_test_returns($units, $refunds = array())
{
	$sold = array(
		701 => array('units' => 2.0, 'gross' => 11000, 'item' => 11),
		702 => array('units' => 1.0, 'gross' => 11000, 'item' => 12),
	);
	$each = array(701 => array(5000, 2000), 702 => array(10000, 6000));
	$lines = array();

	foreach ($units as $line_id => $quantity) {
		$lines[$line_id] = array('units' => (float) $quantity, 'net' => $each[$line_id][0] * $quantity, 'gross' => (int) ($each[$line_id][0] * $quantity * 1.1),
			'cost' => $each[$line_id][1] * $quantity, 'gift_card' => false);
	}

	return array('lines' => $lines, 'sold' => $sold, 'refunds' => $refunds);
}

function erp_order_profit_returns_test_input($order, $returns, $more = array())
{
	return $more + array(
		'order' => $order,
		'items' => array(
			array('id' => 11, 'product_id' => 1, 'price' => 5000, 'quantity' => 2),
			array('id' => 12, 'product_id' => 2, 'price' => 10000, 'quantity' => 1),
		),
		'averages' => array(1 => 2000, 2 => 6000),
		'invoice_moves' => array(array('product_id' => 1, 'quantity' => 2, 'cost_total' => 4000), array('product_id' => 2, 'quantity' => 1, 'cost_total' => 6000)),
		'recorded' => array(array('kind' => 'payment', 'source' => 'recorded', 'ref' => 'fee', 'amount' => 700)),
		'rates' => array(),
		'returns' => $returns,
	);
}

function erp_order_profit_returns_test_profit($order, $returns, $more = array())
{
	return erp_order_profit_compute(erp_order_profit_returns_test_input($order, $returns, $more))['profit'];
}

function test_erp_order_profit_returned_in_full_leaves_the_fees()
{
	$order = erp_order_profit_returns_test_order();
	$profit = erp_order_profit_returns_test_profit($order, erp_order_profit_returns_test_returns(array(701 => 2, 702 => 1)));

	pg_assert_same(array(0, 0, 700, -700), array($profit['revenue'], $profit['cost_product'], $profit['cost_payment'], $profit['net']));

	$refunded = erp_order_profit_returns_test_order(array('refunded_amount' => 22000));
	$profit = erp_order_profit_returns_test_profit($refunded, erp_order_profit_returns_test_returns(array(701 => 2, 702 => 1)));
	pg_assert_same(array(0, 0, -700), array($profit['revenue'], $profit['cost_product'], $profit['net']), 'its refund is the same money');

	$before = erp_order_profit_returns_test_profit($order, null);
	pg_assert_same(array(20000, 10000, 9300), array($before['revenue'], $before['cost_product'], $before['net']), 'no return invoice');
}

function test_erp_order_profit_returned_in_part()
{
	$order = erp_order_profit_returns_test_order();
	$returns = erp_order_profit_returns_test_returns(array(701 => 1));
	$result = erp_order_profit_compute(erp_order_profit_returns_test_input($order, $returns));

	pg_assert_same(15000, $result['profit']['revenue']);
	pg_assert_same(8000, $result['profit']['cost_product']);
	pg_assert_same(array('invoice:70' => 10000, 'returned:11' => -2000), array_column($result['costs'], 'amount', 'ref'));
	pg_assert_same(array('amount' => 5000, 'used' => 'return', 'once' => false, 'split' => false), erp_order_profit_given_back($order, $returns));

	// Costed line by line, before the invoice's stock moves are written.
	$result = erp_order_profit_compute(erp_order_profit_returns_test_input($order, $returns, array('invoice_moves' => array())));
	pg_assert_same(array('item:11' => 4000, 'item:12' => 6000, 'returned:11' => -2000), array_column($result['costs'], 'amount', 'ref'));
}

function test_erp_order_profit_refund_only_is_as_before()
{
	$order = erp_order_profit_returns_test_order(array('refunded_amount' => 5500));

	pg_assert_same(15000, erp_order_profit_returns_test_profit($order, null)['revenue']);
	pg_assert_same(10000, erp_order_profit_returns_test_profit($order, null)['cost_product'], 'money back alone takes no goods back');
	pg_assert_same(array('amount' => 5000, 'used' => 'refund', 'once' => false, 'split' => false), erp_order_profit_given_back($order, null));
	pg_assert_same(array('amount' => 0, 'used' => '', 'once' => false, 'split' => false), erp_order_profit_given_back(erp_order_profit_returns_test_order(), null));
}

function test_erp_order_profit_refund_and_return_of_the_same_money_count_once()
{
	$returns = erp_order_profit_returns_test_returns(array(701 => 1));

	// No link between the two: the larger of the sums.
	$same = erp_order_profit_given_back(erp_order_profit_returns_test_order(array('refunded_amount' => 5500)), $returns);
	pg_assert_same(array('amount' => 5000, 'used' => 'return', 'once' => true, 'split' => false), $same);

	$less = erp_order_profit_given_back(erp_order_profit_returns_test_order(array('refunded_amount' => 2200)), $returns);
	pg_assert_same(array('amount' => 5000, 'used' => 'return', 'once' => true, 'split' => false), $less);

	$more = erp_order_profit_given_back(erp_order_profit_returns_test_order(array('refunded_amount' => 11000)), $returns);
	pg_assert_same(array('amount' => 10000, 'used' => 'refund', 'once' => true, 'split' => false), $more);

	// Shipping without tax: the order's tax share is not the line's.
	$shipped = erp_order_profit_returns_test_order(array('refunded_amount' => 5500, 'total' => 25000, 'shipping' => 3000));
	pg_assert_same(array('amount' => 5000, 'used' => 'return', 'once' => true, 'split' => false), erp_order_profit_given_back($shipped, $returns), 'equal amounts paid are equal');
}

function test_erp_order_profit_all_money_back_leaves_no_revenue()
{
	// A mug of 9.99 and shipping of 5.00, 19% tax inside: 14.99 paid, all of it
	// given back, and a return invoice for the mug alone.
	$order = array('id' => 16, 'status' => 'complete', 'total' => 1499, 'gift_card_discount' => 0, 'tax' => 160, 'refunded_amount' => 1499, 'shipping' => 500);
	$returns = array(
		'lines' => array(1 => array('units' => 1.0, 'net' => 839, 'gross' => 999, 'cost' => 333, 'gift_card' => false)),
		'sold' => array(1 => array('units' => 1.0, 'gross' => 999, 'item' => 25), 2 => array('units' => 1.0, 'gross' => 500, 'item' => 0)),
		'refunds' => array(array('amount' => 1499, 'lines' => array(1 => 1), 'lump' => true)),
	);
	$back = erp_order_profit_given_back($order, $returns, 79);
	pg_assert_same(1260, erp_order_profit_revenue(array('refunded_amount' => 0) + $order, 79));
	pg_assert_same(array(1260, 'both'), array($back['amount'], $back['used']), 'no cent stays behind');

	$back = erp_order_profit_given_back(array('gift_card_discount' => 5000) + $order, $returns, 79);
	pg_assert_true($back['amount'] < 6260, 'what a gift card paid was not given back');
}

// A return paid back less than its goods are worth, and the return invoice credits
// that much as a part of a unit: it is one sum, whichever of the two is a cent more.
function test_erp_order_profit_refund_of_a_part_of_a_unit_counts_once()
{
	foreach (array(825, 824, 826) as $paid) {
		$order = erp_order_profit_returns_test_order(array('refunded_amount' => $paid));
		$returns = erp_order_profit_returns_test_returns(array(701 => 0.15), array(array('amount' => $paid, 'lines' => array(701 => 1), 'lump' => true)));
		$back = erp_order_profit_given_back($order, $returns);

		pg_assert_same(750 + (($paid > 825) ? 1 : 0), (int) $back['amount'], $paid . ' paid, 825 credited');
	}

	// More was paid than credited: the rest counts beside it.
	$order = erp_order_profit_returns_test_order(array('refunded_amount' => 2750));
	$returns = erp_order_profit_returns_test_returns(array(701 => 0.15), array(array('amount' => 2750, 'lines' => array(701 => 1), 'lump' => true)));
	$back = erp_order_profit_given_back($order, $returns);
	pg_assert_same(array(2500, 'both', true), array((int) $back['amount'], $back['used'], $back['once']));
}

function test_erp_order_profit_refund_by_lines_is_tied_to_the_return()
{
	$order = erp_order_profit_returns_test_order(array('refunded_amount' => 11000));

	// The refund was for the lamp, the return for a mug: two different sums.
	$other = erp_order_profit_returns_test_returns(array(701 => 1), array(array('amount' => 11000, 'lines' => array(702 => 1), 'lump' => false)));
	pg_assert_same(array('amount' => 15000, 'used' => 'both', 'once' => false, 'split' => false), erp_order_profit_given_back($order, $other));

	// Both mugs refunded, one of them returned.
	$part = erp_order_profit_returns_test_returns(array(701 => 1), array(array('amount' => 11000, 'lines' => array(701 => 2), 'lump' => false)));
	pg_assert_same(array('amount' => 10000, 'used' => 'both', 'once' => true, 'split' => false), erp_order_profit_given_back($order, $part));

	// One request paid for the mug it took back; the return is the same mug.
	$one = erp_order_profit_returns_test_order(array('refunded_amount' => 5500));
	$request = erp_order_profit_returns_test_returns(array(701 => 1), array(array('amount' => 5500, 'lines' => array(701 => 1), 'lump' => true)));
	pg_assert_same(array('amount' => 5000, 'used' => 'return', 'once' => true, 'split' => false), erp_order_profit_given_back($one, $request));
}

function test_erp_order_profit_return_invoices_are_part_of_the_basis()
{
	$order = erp_order_profit_returns_test_order();
	$rows = array(
		array('id' => 81, 'parent_invoice_id' => 70, 'grand_total' => 5500),
		array('id' => 82, 'parent_invoice_id' => 70, 'grand_total' => 5500),
	);
	$read = function ($rows) {
		return function ($ids) use ($rows) {
			pg_assert_same(array(70), $ids, 'only an order with an invoice is asked');

			return $rows;
		};
	};
	$plain = erp_order_profit_returns_test_order(array('id' => 8, 'erp_invoice_id' => 0));

	$two = erp_order_profit_with_returns(array($order, $plain), $read($rows));
	pg_assert_same(array(array(81 => 5500, 82 => 5500), array()), array_column($two, 'returns'));

	$one = erp_order_profit_with_returns(array($order), $read(array_slice($rows, 0, 1)))[0];
	$none = erp_order_profit_with_returns(array($order), $read(array()))[0];

	pg_assert_same(3, count(array_unique(array(erp_order_profit_basis($two[0]), erp_order_profit_basis($one), erp_order_profit_basis($none)))), 'a second return, or one cancelled, is worked out again');
	pg_assert_same(erp_order_profit_basis($order), erp_order_profit_basis($none), 'an order without returns keeps its basis');
	pg_assert_same(2, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php'), 'erp_order_profit_with_returns(erp_order_profit_with_unsent('), 'both reads of the pass');
	pg_assert_contains("status NOT IN ('draft', 'cancelled')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_returns.php'));
}

function test_erp_order_profit_returned_and_refunded_unit_loses_its_cost_once()
{
	// One mug refunded before it was sent, and the same mug on a return invoice.
	$order = erp_order_profit_returns_test_order(array('refunded_amount' => 5500, 'unsent' => array(11 => 1)));
	$returns = erp_order_profit_returns_test_returns(array(701 => 1));

	pg_assert_same(array(), erp_order_profit_returned_units($returns, array(11 => 1)));
	pg_assert_same(array(11 => array('units' => 1.0, 'cost' => 2000)), array_map(function ($back) {
		return array('units' => (float) $back['units'], 'cost' => $back['cost']);
	}, erp_order_profit_returned_units(erp_order_profit_returns_test_returns(array(701 => 2)), array(11 => 1))));

	$result = erp_order_profit_compute(erp_order_profit_returns_test_input($order, $returns, array('invoice_moves' => array())));
	pg_assert_same(8000, $result['profit']['cost_product']);
}

function test_erp_order_profit_returned_goods_in_a_foreign_order()
{
	// 1 of the base currency is 0.5 of the order's: the costs halve, the
	// return invoice in the order's currency comes off as written.
	$order = erp_order_profit_returns_test_order(array('charged_currency' => 'USD', 'charged_rate' => 2));
	$more = array('rate' => 2.0, 'step' => 1);
	$all = erp_order_profit_returns_test_profit($order, erp_order_profit_returns_test_returns(array(701 => 2, 702 => 1)), $more);
	$none = erp_order_profit_returns_test_profit($order, null, $more);
	$one = erp_order_profit_returns_test_profit($order, erp_order_profit_returns_test_returns(array(701 => 1)), $more);

	pg_assert_same(array(0, 0), array($all['revenue'], $all['cost_product']));
	pg_assert_same(15000, $one['revenue']);
	pg_assert_same((int) erp_order_profit_from_base(2000, 2.0, 1), $none['cost_product'] - $one['cost_product']);
}

function test_erp_order_profit_returned_line_of_no_order_line()
{
	// A charge has no cost; goods written by hand on the invoice have one.
	$returns = erp_order_profit_returns_test_returns(array(701 => 1));
	$returns['sold'][701]['item'] = 0;
	pg_assert_same(array(0), array_keys(erp_order_profit_returned_units($returns)));

	$returns['lines'][701]['cost'] = null;
	pg_assert_same(array(), erp_order_profit_returned_units($returns));

	$returns['lines'][701] = array('gift_card' => true, 'cost' => 100) + $returns['lines'][701];
	pg_assert_same(array(), erp_order_profit_returned_units($returns), 'a gift card is no goods');
}

function test_erp_order_profit_return_map_pairs_the_lines()
{
	$items = array(array('id' => 11, 'product_id' => 1), array('id' => 12, 'product_id' => 1), array('id' => 13, 'product_id' => 2));
	$lines = array(array('id' => 701, 'product_id' => 1), array('id' => 702, 'product_id' => 1), array('id' => 703, 'product_id' => 2), array('id' => 704, 'product_id' => 0));

	$map = erp_order_profit_return_map($lines, $items);
	pg_assert_same(array(11, 12, 13), array($map[701], $map[702], $map[703]), 'two lines of one product stay apart');
	pg_assert_true(($map[704] ?? 0) <= 0, 'shipping is no order line');

	$moved = erp_order_profit_return_map(array($lines[2], $lines[0]), $items);
	pg_assert_same(array(703 => 13, 701 => 11), $moved, 'an edited invoice is matched by product');
}

function test_erp_order_profit_returned_units_are_no_sale_in_the_products_report()
{
	$lines = array(
		array('id' => 11, 'product_id' => 1, 'quantity' => 2.0, 'weight' => 10000),
		array('id' => 12, 'product_id' => 2, 'quantity' => 1.0, 'weight' => 10000),
	);

	pg_assert_same(array(array('quantity' => 1.0, 'weight' => 5000), array('quantity' => 1.0, 'weight' => 10000)), array_map(function ($line) {
		return array('quantity' => (float) $line['quantity'], 'weight' => $line['weight']);
	}, erp_profitability_sold_lines($lines, array(11 => 1))));

	$gone = erp_profitability_sold_lines($lines, array(11 => 2, 12 => 1));
	pg_assert_same(array(0.0, 0.0), array_column($gone, 'quantity'), 'nothing sold');
	pg_assert_same(array(10000, 10000), array_column($gone, 'weight'), 'the lines still carry the fees');
	pg_assert_contains("source_ref LIKE 'returned:%'", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php'));
}

function test_erp_order_profit_given_back_says_which_was_used()
{
	$say = function ($used, $once, $numbers) {
		return erp_order_profit_given_back_words(array('amount' => 1, 'used' => $used, 'once' => $once), $numbers);
	};

	pg_assert_same('', $say('', false, array()));
	pg_assert_contains('A1, A2', $say('return', false, array('A1', 'A2')));
	pg_assert_true(count(array_unique(array($say('refund', false, array()), $say('refund', true, array('A1')), $say('return', false, array('A1')),
		$say('return', true, array('A1')), $say('both', true, array('A1'))))) === 5);
}

function test_erp_order_profit_refund_request_is_read_from_its_note()
{
	pg_assert_same(12, erp_order_profit_refund_request(array('refund_type' => 'return', 'notes' => 'Return request #12')));
	pg_assert_same(0, erp_order_profit_refund_request(array('refund_type' => 'refund', 'notes' => 'Return request #12')));
	pg_assert_same(0, erp_order_profit_refund_request(array('refund_type' => 'return', 'notes' => '')));
}

// Goods for 100.00 and a gift card for 100.00, no tax: what is left of the goods.
function erp_order_profit_returns_test_card_left($refunded, $refunds, $more = array())
{
	$back = erp_order_profit_given_back($more + array('total' => 20000, 'gift_card_discount' => 0, 'tax' => 0, 'refunded_amount' => $refunded),
		array('lines' => array(), 'refunds' => $refunds, 'sold' => array(
			21 => array('units' => 1.0, 'gross' => 10000 + ($more['tax'] ?? 0), 'item' => 21, 'gift_card' => false),
			22 => array('units' => 1.0, 'gross' => 10000, 'item' => 22, 'gift_card' => true),
		)), 0, 10000);

	return 10000 - $back['amount'];
}

function test_erp_order_profit_refunded_gift_card_line_comes_off_once()
{
	$card = array('amount' => 10000, 'lines' => array(22 => 1), 'lump' => false);
	$goods = array('amount' => 10000, 'lines' => array(21 => 1), 'lump' => false);
	$typed = array('amount' => 10000, 'lines' => array(), 'lump' => false);

	pg_assert_same(10000, erp_order_profit_returns_test_card_left(0, array()), 'nothing refunded');
	pg_assert_same(10000, erp_order_profit_returns_test_card_left(10000, array($card)), 'the card alone');
	pg_assert_same(0, erp_order_profit_returns_test_card_left(10000, array($goods)), 'the goods alone');
	pg_assert_same(5000, erp_order_profit_returns_test_card_left(10000, array($typed)), 'a typed amount, by their share');
	pg_assert_same(0, erp_order_profit_returns_test_card_left(20000, array(array('amount' => 20000) + $typed)), 'the whole order, never below zero');
	pg_assert_same(0, erp_order_profit_returns_test_card_left(20000, array($card, $typed)), 'the rest after the card is the goods');
	pg_assert_same(10000, erp_order_profit_returns_test_card_left(10000, array($card, $card)), 'never more than was refunded');

	$taxed = array('total' => 22000, 'tax' => 2000);
	pg_assert_same(5000, erp_order_profit_returns_test_card_left(6000, array(array('amount' => 6000) + $goods), $taxed), 'the tax is the goods\' own');
	pg_assert_same(10000, erp_order_profit_returns_test_card_left(10000, array($card), $taxed), 'the card bears none');
	pg_assert_same(0, erp_order_profit_returns_test_card_left(22000, array(array('amount' => 22000) + $typed), $taxed));
}

// The card refunded, the goods taken back by a return invoice.
function test_erp_order_profit_refunded_gift_card_beside_a_return_invoice()
{
	$order = erp_order_profit_returns_test_order(array('refunded_amount' => 11000));
	$returns = erp_order_profit_returns_test_returns(array(701 => 1), array(array('amount' => 11000, 'lines' => array(702 => 1), 'lump' => false)));
	$returns['sold'][702]['gift_card'] = true;

	pg_assert_same(5000, erp_order_profit_returns_test_profit($order, $returns, array('gift_card_charged' => 10000))['revenue']);
	$back = erp_order_profit_given_back($order, $returns, 0, 10000);
	pg_assert_same(array(5000, 'return', false), array($back['amount'], $back['used'], $back['split']));
}

function test_erp_order_profit_refund_of_an_order_with_a_card_is_worked_out_again()
{
	$order = erp_order_profit_returns_test_order(array('has_gift_card' => true));
	$parts = function ($order) {
		return erp_order_profit_basis($order);
	};
	$without = erp_order_profit_returns_test_order(array('refunded_amount' => 5000));

	pg_assert_same(md5('complete|22000|0|2000|0|0||70|gift card'), $parts($order), 'nothing refunded: the basis stays');
	pg_assert_same(md5('complete|22000|0|2000|5000|0||70|gift card|gift card refund'), $parts(array('refunded_amount' => 5000) + $order));
	pg_assert_same(md5('complete|22000|0|2000|5000|0||70'), $parts($without), 'an order without a card stays');
}

function test_erp_order_profit_typed_refund_split_is_said_on_the_card()
{
	pg_assert_contains(lang('A refund that names no line is shared between the goods and the gift card by their amounts.'),
		erp_order_profit_given_back_words(array('used' => 'refund', 'once' => false, 'split' => true), array()));
	pg_assert_same('', erp_order_profit_given_back_words(array('used' => '', 'once' => false, 'split' => false), array()));
}

// A return that gave less than its goods are worth gives the rest later: two
// rows of money for the same units, read as one refund.
function test_erp_order_profit_the_rest_of_a_return_is_the_same_refund()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$read = pg_test_php_run('
		function pg_schema_has($table, $column = "") { return true; }
		function pg_returns_ready() { return true; }
		function erp_order_refund_noted_invoices($notes) { return array(); }
		function db_items($sql) {
			if (strpos($sql, "FROM order_refunds") === false) { return array(array("order_id" => 9, "return_id" => 4, "order_item_id" => 11, "quantity" => 1)); }
			$row = function ($cents, $type, $notes) { return array("order_id" => 9, "amount_cents" => $cents, "refund_type" => $type, "notes" => $notes); };
			return array($row(300, "refund", ""), $row(2500, "return", "Return request #4"), $row(700, "return", "Return request #44"), $row(3000, "return_manual", "Return request #4"));
		}
		' . pg_test_function_source('erp_order_profit_refund_request') . pg_test_function_source('erp_order_profit_refund_notes') . '
		list($refunds, $requests) = erp_order_profit_refund_notes(array(9));
		echo json_encode(array(array_column($refunds[9], "amount_cents"), array_column($refunds[9], "request"), $requests[4]));');

	pg_assert_same(array(array(300, 5500, 700), array(0, 4, 44), array('9' => array('11' => 1))), $read);

	$order = erp_order_profit_returns_test_order(array('refunded_amount' => 5500));
	$once = erp_order_profit_returns_test_returns(array(701 => 1), array(array('amount' => 5500, 'lines' => array(701 => 1), 'lump' => true)));
	pg_assert_same(5000, erp_order_profit_given_back($order, $once)['amount'], 'what the return invoice credits, once');
}

// A mug taken back is credited at 55.00 and 20.00 of it is given back; later
// 40.00 are typed with no line named. The 35.00 still owed of the credit may be
// that money: 60.00 came back in all, and no more than the larger sum comes off.
function test_erp_order_profit_typed_refund_meets_what_a_return_still_owes()
{
	$request = array('amount' => 2000, 'lines' => array(701 => 1), 'lump' => true);
	$typed = array('amount' => 4000, 'lines' => array(), 'lump' => false);
	$returns = erp_order_profit_returns_test_returns(array(701 => 1), array($request, $typed));
	$back = function ($refunded) use (&$returns) {
		return erp_order_profit_given_back(erp_order_profit_returns_test_order(array('refunded_amount' => $refunded)), $returns)['amount'];
	};

	pg_assert_same(5000 + 455, $back(6000), '5.00 more than the credit, without its tax');
	$returns['refunds'][1]['amount'] = 3000;
	pg_assert_same(5000, $back(5000), 'less than what is owed: the credit alone');
	$returns['refunds'] = array(array('amount' => 5500) + $request, $typed);
	pg_assert_same(5000 + 3636, $back(9500), 'nothing is owed of a credit paid whole');
}

// 120 pieces at 0.01 and 19% tax: 1.43 in all. A return of 15.3 of them is
// credited at 0.18 where 0.1823 is their share: a rounded cent, no set of which
// the buyer kept a part.
function test_erp_order_profit_rounded_cent_of_a_return_is_no_kept_part()
{
	$sold = array('units' => 120.0, 'gross' => 143);

	pg_assert_same(1, erp_order_profit_returned_share(array('units' => 15.3, 'gross' => 18), $sold));
	pg_assert_same(1, erp_order_profit_returned_share(array('units' => 0.5, 'gross' => 0), $sold), 'too little to reach a cent');

	$set = array('units' => 4.0, 'gross' => 8000);
	pg_assert_same(0.75, erp_order_profit_returned_share(array('units' => 1.0, 'gross' => 1500), $set), 'a part of 5.00 was kept');

	$returns = array('sold' => array(801 => $sold + array('item' => 21)),
		'lines' => array(801 => array('units' => 15.3, 'net' => 15, 'gross' => 18, 'cost' => 7, 'gift_card' => false)), 'refunds' => array());
	pg_assert_same(array(21 => array('units' => 15.3, 'cost' => 7)), erp_order_profit_returned_units($returns));
}
