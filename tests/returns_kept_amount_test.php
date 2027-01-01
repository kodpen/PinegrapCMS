<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the kept parts of a returned set take off its refund and
 * its return invoice: each part's share by its price at the sale, to the
 * cent, and the same figure on the paper.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_kept.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php');

// Parts given as product id => array(units, kept, sold price, today's price).
function returns_kept_amount_test_parts(array $given)
{
	return array_map(function ($part) {
		return array('quantity' => $part[0], 'kept_quantity' => $part[1], 'sold' => $part[2], 'today' => $part[3] ?? 0);
	}, $given);
}

function test_returns_kept_amount_one_of_three_parts()
{
	$parts = array(1 => array(1, 0, 10000), 2 => array(1, 0, 6000), 3 => array(1, 1, 4000));

	pg_assert_same(array(1 => 0, 2 => 0, 3 => 3000), pg_return_kept_amounts(15000, returns_kept_amount_test_parts($parts)), 'the 40 of 200, of a set sold at 150');
	pg_assert_same(3600, array_sum(pg_return_kept_amounts(18000, returns_kept_amount_test_parts($parts))), 'the tax follows');
}

function test_returns_kept_amount_two_units_of_two_parts_in_three_sets()
{
	$parts = array(1 => array(3, 2, 10000), 2 => array(3, 0, 6000), 3 => array(6, 2, 2000));

	// 24,000 of 60,000 kept, of three sets sold at 149.99.
	$kept = pg_return_kept_amounts(44997, returns_kept_amount_test_parts($parts));

	pg_assert_same((int) round(44997 * 24000 / 60000), array_sum($kept), 'the parts add up to the cent');
	pg_assert_same(0, $kept[2]);
	pg_assert_same(true, abs($kept[1] - 5 * $kept[3]) <= 5, 'by their prices');
}

function test_returns_kept_amount_prices_not_known()
{
	pg_assert_same(array(1 => 0, 2 => 3000), pg_return_kept_amounts(15000, returns_kept_amount_test_parts(
		array(1 => array(1, 0, 10000, 8000), 2 => array(1, 1, 0, 2000)))), 'one part unknown: the prices of today for all');
	pg_assert_same(array(1 => 0, 2 => 5000), pg_return_kept_amounts(15000, returns_kept_amount_test_parts(
		array(1 => array(2, 0, 0, 0), 2 => array(1, 1, 0, 0)))), 'no price at all: by units');
	pg_assert_same(array(1 => 0, 2 => 0), pg_return_kept_amounts(15000, returns_kept_amount_test_parts(
		array(1 => array(1, 0, 0, 9000), 2 => array(1, 1, 0, 0)))), 'a free part among priced ones is worth nothing');
}

function test_returns_kept_amount_edges()
{
	$all = array(1 => array(1, 1, 3333), 2 => array(1, 1, 3333), 3 => array(1, 1, 3333));

	pg_assert_same(10001, array_sum(pg_return_kept_amounts(10001, returns_kept_amount_test_parts($all))), 'everything kept takes all of it');
	pg_assert_same(true, pg_return_kept_whole(returns_kept_amount_test_parts($all)));
	pg_assert_same(false, pg_return_kept_whole(returns_kept_amount_test_parts(array(1 => array(1, 1, 1), 2 => array(1, 0, 1)))));
	pg_assert_same(false, pg_return_kept_whole(array()), 'a product that is no set was not kept');
	pg_assert_same(0, array_sum(pg_return_kept_amounts(0, returns_kept_amount_test_parts($all))));

	foreach (pg_return_kept_amounts(100000, returns_kept_amount_test_parts(array(1 => array(1, 1, 10000), 2 => array(1, 1, 10000), 3 => array(1, 0, 10000))), 100) as $amount) {
		pg_assert_same(0, $amount % 100, 'a currency without decimals');
	}
}

// Two returns of one order, a part kept in the first: the second's worth is
// what its own unit comes to, and the kept part stays with neither.
function test_returns_kept_amount_two_returns_in_a_row()
{
	$lines = array(5 => array('price' => 10001, 'quantity' => 2, 'tax_total' => 2000, 'donation' => false));
	$first = pg_return_refund_estimate($lines, array(5 => 1), 1001, 1, 1900, array(), 0);
	$last = pg_return_refund_estimate($lines, array(5 => 1), 1001, 1, 1900, array(5 => 1), 0);
	$kept = array_sum(pg_return_kept_amounts($first, returns_kept_amount_test_parts(array(1 => array(1, 0, 6000), 2 => array(1, 1, 4000)))));

	pg_assert_same(20002 - 1001 + 1900, $first + $last, 'the returns come to what was paid');
	pg_assert_same((int) round($first * 0.4), $kept);
	pg_assert_same(20002 - 1001 + 1900 - $kept, ($first - $kept) + $last, 'the last one does not give the kept part back');
}

function test_returns_kept_amount_laid_over_returned_units()
{
	$part = array('quantity' => 2, 'kept_quantity' => 1, 'kept_amount' => 1501);
	$all = array('quantity' => 1, 'kept_quantity' => 1, 'kept_amount' => 9000);
	$pieces = array(
		array('quantity' => 1, 'whole' => true, 'kept' => 1, 'amount' => 9000, 'parts' => array(7 => $all)),
		array('quantity' => 2, 'whole' => false, 'kept' => 1, 'amount' => 1501, 'parts' => array(7 => $part)),
	);

	$over = pg_return_kept_over($pieces, 0, 2);
	pg_assert_same(array(1501, 1), array($over['amount'], $over['parts'][7]['units']), 'the one that came back is first');
	pg_assert_same(true, abs($over['whole']) < 0.0001);
	pg_assert_same(1.0, (float) pg_return_kept_over($pieces, 2, 1)['whole'], 'the one that did not is last');
	pg_assert_same(0, pg_return_kept_over($pieces, 3, 1)['amount']);
}

function returns_kept_amount_test_line(array $more = array())
{
	return array_merge(array('id' => 9, 'product_id' => 4, 'description' => 'Breakfast set', 'quantity' => 2, 'unit_code' => 'C62', 'unit_price' => 15000,
		'line_total' => 30000, 'discount_amount' => 3000, 'tax_rate' => 20, 'tax_total' => 5400, 'tax2_rate' => 0, 'tax2_amount' => 0,
		'withholding_code' => '', 'withholding_rate' => 0, 'withholding_amount' => 0, 'vat_exemption_code' => '', 'money_step' => 1, 'tax_inside' => false,
		'returned_qty' => 0, 'remaining_qty' => 2, 'returned_line_total' => 0, 'returned_discount' => 0, 'returned_tax' => 0, 'returned_tax2' => 0,
		'returned_withholding' => 0), $more);
}

function test_returns_kept_amount_on_the_return_invoice()
{
	$plain = erp_return_build(array(returns_kept_amount_test_line()), array(9 => 1));
	pg_assert_same(16200, (int) $plain['totals']['grand_total']);

	$built = erp_return_kept_lower($plain, array(9 => array('amount' => 3240, 'parts' => array(3 => array('units' => 1, 'amount' => 3240)))),
		array(9 => 'kept by the buyer: 1 × Mug'), 1);
	$line = $built['lines'][0];

	pg_assert_same(1, count($built['lines']), 'one line for the set');
	pg_assert_same('Breakfast set (kept by the buyer: 1 × Mug)', $line['description']);
	pg_assert_same(16200 - 3240, $built['totals']['grand_total'], 'the paper is lower by the refund\'s figure');
	pg_assert_same(2160, $line['tax_total'], 'and its tax by its share');
	pg_assert_same(15000, (int) $line['line_total'], 'the line keeps its price');
	pg_assert_same($built['totals']['grand_total'], $line['line_total'] - $line['discount_amount'] + $line['tax_total']);
	pg_assert_same(array(9 => array(3 => 1)), $built['kept']);
	pg_assert_same(false, $built['is_full']);
	pg_assert_same(255, mb_strlen(erp_return_kept_text(str_repeat('ü', 255), 'kept by the buyer: 1 × Mug'), 'UTF-8'));
}

// The first return of two gave 32.40 less; the last must not add it.
function test_returns_kept_amount_the_last_return_invoice()
{
	$first = erp_return_kept_lower(erp_return_build(array(returns_kept_amount_test_line()), array(9 => 1)),
		array(9 => array('amount' => 3240, 'parts' => array(3 => array('units' => 1)))), array(), 1)['lines'][0];
	$left = returns_kept_amount_test_line(array('returned_qty' => 1, 'remaining_qty' => 1, 'returned_line_total' => $first['line_total'],
		'returned_discount' => $first['discount_amount'], 'returned_tax' => $first['tax_total']));

	// Uncorrected the line's last unit takes the tax and the discount left on it.
	pg_assert_same(18240, (int) erp_return_build(array($left), array(9 => 1))['totals']['grand_total'], 'what it would give uncorrected');
	pg_assert_same(16200, (int) erp_return_build(array(erp_return_kept_replayed($left, array(1.0))), array(9 => 1))['totals']['grand_total']);

	$plain = returns_kept_amount_test_line(array('returned_qty' => 1, 'remaining_qty' => 1, 'returned_line_total' => 15000, 'returned_discount' => 1500, 'returned_tax' => 2700));
	pg_assert_same($plain, erp_return_kept_replayed($plain, array(1.0)), 'an ordinary earlier return is left as it is');
}

function test_returns_kept_amount_stock_moves_leave_the_part_out()
{
	$parents = array(
		array('product_id' => 1, 'kind' => 'sale', 'quantity' => 2, 'cost_total' => 5000, 'stock_wanted' => 1),
		array('product_id' => 3, 'kind' => 'sale', 'quantity' => 4, 'cost_total' => 2000, 'stock_wanted' => 1),
	);
	$moves = erp_stock_return_moves($parents, 2, 1, 0.0, array(3 => 1));

	pg_assert_same(array(1.0, 1.0), array_map('floatval', array_column($moves, 'quantity')));
	pg_assert_same(array(2500, 500), array_column($moves, 'cost_total'), 'without the kept cost');
	pg_assert_same(array(1), array_column(erp_stock_return_moves($parents, 2, 1, 0.0, array(3 => 2)), 'product_id'), 'a part kept in full makes no move');
}

function test_returns_kept_amount_profit_keeps_the_rest_sold()
{
	$sold = array('units' => 1.0, 'gross' => 15000, 'item' => 11, 'gift_card' => false);
	$line = array('units' => 1.0, 'net' => 12000, 'gross' => 12000, 'cost' => 4000, 'gift_card' => false);
	$returns = array('lines' => array(7 => $line), 'sold' => array(7 => $sold),
		'refunds' => array(array('amount' => 12000, 'lines' => array(7 => 1), 'lump' => true)));
	$order = array('total' => 15000, 'subtotal' => 15000, 'refunded_amount' => 12000);

	$back = erp_order_profit_given_back($order, $returns);
	pg_assert_same(array(12000, 'return', true), array($back['amount'], $back['used'], $back['once']), 'the kept part\'s money stays earned');

	$units = erp_order_profit_returned_units($returns)[11];
	pg_assert_same(array(0.8, 4000), array(round($units['units'], 4), $units['cost']), 'the cost is the moves\' own');

	$returns['lines'][7]['gross'] = 14999;
	pg_assert_same(1.0, (float) erp_order_profit_returned_units($returns)[11]['units'], 'a cent of rounding is no kept part');
}

function test_returns_kept_amount_points_of_the_part_stay()
{
	$lines = array(array('order_item_id' => 1, 'reward_points' => 10, 'quantity' => 2), array('order_item_id' => 2, 'reward_points' => 5, 'quantity' => 1));

	pg_assert_same(25, pg_credit_points_without_kept($lines, array(1 => 2, 2 => 1), array()));
	pg_assert_same(21, pg_credit_points_without_kept($lines, array(1 => 2, 2 => 1), array(1 => 0.2)));
	pg_assert_same(5, pg_credit_points_without_kept($lines, array(1 => 2, 2 => 1), array(1 => 1.0)));
	pg_assert_same(5, pg_credit_points_without_kept($lines, array(2 => 1), array(1 => 0.5)), 'a unit counted before takes nothing off');
}

// A set of a machine that cost 300.00 and an installation that cost nothing.
// The machine came back for 90% of the price, the installation was kept.
function returns_kept_amount_test_set_cost($kept, $components, $sets = 1, $came = 1)
{
	$returns = array(
		'lines' => array(7 => array('units' => (float) $came, 'net' => 57600 * $came, 'gross' => 57600 * $came, 'cost' => null, 'gift_card' => false)),
		'sold' => array(7 => array('units' => (float) $sets, 'gross' => 64000 * $sets, 'item' => 11, 'gift_card' => false)),
		'refunds' => array(),
	);
	$returns['kept'] = erp_order_profit_returned_kept($returns, array(11 => array(array('quantity' => $came, 'whole' => false,
		'parts' => array_map(function ($units) {
			return array('kept_quantity' => $units, 'kept_amount' => 6400);
		}, $kept)))));

	return array_sum(array_column(erp_order_profit_product_rows(array(
		'order' => array('id' => 1),
		'items' => array(array('id' => 11, 'product_id' => 5, 'price' => 64000, 'quantity' => $sets)),
		'components' => array(11 => $components),
		'costless' => array(3 => true),
		'returns' => $returns,
	))['rows'], 'amount'));
}

function test_returns_kept_amount_the_cost_follows_the_parts_that_came_back()
{
	$machine = array('product_id' => 2, 'quantity' => 1, 'unit_cost' => 30000);
	$fitting = array('product_id' => 3, 'quantity' => 1, 'unit_cost' => 0);

	pg_assert_same(0, returns_kept_amount_test_set_cost(array(3 => 1), array($machine, $fitting)), 'the machine is back and the service cost nothing');
	pg_assert_same(30000, returns_kept_amount_test_set_cost(array(2 => 1), array($machine, $fitting)), 'the machine was kept');
	pg_assert_same(4000, returns_kept_amount_test_set_cost(array(3 => 1), array($machine, array('unit_cost' => 4000) + $fitting)), 'a kept part that cost something stays');
	pg_assert_same(30000, returns_kept_amount_test_set_cost(array(3 => 1), array($machine, $fitting), 2), 'one of two sets');
	pg_assert_same(4000, returns_kept_amount_test_set_cost(array(3 => 1), array($machine, array('unit_cost' => 4000) + $fitting), 2, 2), 'one fitting kept of two sets');
}

function test_returns_kept_amount_is_in_the_profits_basis()
{
	$order = array('id' => 1, 'returns' => array(9 => 57600));

	pg_assert_same(false, erp_order_profit_basis($order) === erp_order_profit_basis($order + array('returns_kept' => array('11:3' => 1))));
}

// The set was refunded whole and only then somebody said that a part of it was
// kept: a later return of the part must not give its money a second time.
function test_returns_kept_amount_said_after_the_refund()
{
	$said = array(1 => array('kept_quantity' => 1), 2 => array('kept_quantity' => 0));
	$worth = array(1 => 1155, 2 => 0);
	$rows = function ($kept, $amount) {
		return array(1 => array('kept_quantity' => $kept, 'kept_amount' => $amount), 2 => array('kept_quantity' => 0, 'kept_amount' => 0));
	};

	pg_assert_same(array(1 => 0, 2 => 0), pg_return_kept_after_refund($worth, $said, array(), 0), 'the refund left nothing out');
	pg_assert_same(array(1 => 0, 2 => 0), pg_return_kept_after_refund($worth, $said, $rows(0, 0), -5), 'more than the goods went back');
	pg_assert_same($worth, pg_return_kept_after_refund($worth, $said, array(), 1155), 'staff had typed the lower amount');
	pg_assert_same(array(1 => 400, 2 => 0), pg_return_kept_after_refund($worth, $said, array(), 400), 'a part of it was left out');
	pg_assert_same($worth, pg_return_kept_after_refund(array(1 => 1156, 2 => 0), $said, $rows(1, 1155), 0), 'saved again as it was: not a cent moves');
	pg_assert_same($worth, pg_return_kept_after_refund($worth, $said, $rows(2, 2310), 2310), 'fewer units kept than was said');
	pg_assert_same(array(1 => 500, 2 => 400), pg_return_kept_after_refund(array(1 => 1000, 2 => 800), array(1 => array('kept_quantity' => 1), 2 => array('kept_quantity' => 1)), array(), 900), 'shared by the parts');
	pg_assert_same(array(1 => 300, 2 => 0), pg_return_kept_after_refund(array(1 => 1100, 2 => 0), $said, array(), 300, 100), 'a currency without decimals');
}

// A set of 52.80 whose mug (17.60) the buyer kept paid an exchange order.
function test_returns_kept_amount_follows_the_exchange_order()
{
	$natural = array(7 => array(1 => 1760, 2 => 0));
	$nothing = array(7 => array(1 => 0, 2 => 0));

	pg_assert_same($natural, pg_return_kept_anew($natural, $nothing, array(), 5280), 'cancelled: the mug is not given back with the set');
	pg_assert_same($nothing, pg_return_kept_anew($natural, $natural, array(), 0), 'restored: the order took the mug\'s part too');
	pg_assert_same(array(), pg_return_kept_anew($natural, $natural, array(), 1760), 'made when the mug was known to be kept: nothing moves');
	pg_assert_same(array(), pg_return_kept_anew($natural, $nothing, array(7), 5280), 'the mug came back for nothing meanwhile: the set gives all');
}

function test_returns_kept_amount_of_two_sets_shares_what_is_left_out()
{
	$natural = array(7 => array(1 => 1000), 8 => array(1 => 1000, 2 => 500));
	$stored = array(7 => array(1 => 0), 8 => array(1 => 0, 2 => 0));
	$anew = pg_return_kept_anew($natural, $stored, array(), 1900);

	pg_assert_same(array(1 => 1000), $anew[7]);
	pg_assert_same(900, array_sum($anew[8]), 'never more than the order leaves');
	pg_assert_same(array(8 => array(1 => 1000, 2 => 500)), pg_return_kept_anew($natural, array(7 => array(1 => 400)) + $stored, array(7), 2000), 'a settled line keeps its amounts and takes its part');
}
