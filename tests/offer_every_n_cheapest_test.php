<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the two switches of an offer's "cheapest item" result
 * (includes/fn/ecommerce.php): one item for every full quantity the rule asks,
 * and the cheapest among the products the rule names. The stored values, the
 * pieces picked, what the lines are then charged, and what a refund gives
 * back; edit_offer_f.php: the switches need a condition that counts pieces.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A cart line as pg_offer_cheapest_units() reads it.
function every_n_line($id, $price, $quantity, $changes = array())
{
	return array_merge(array(
		'id' => (string) $id, 'product_id' => (string) ($id * 10), 'price' => (string) $price, 'quantity' => (string) $quantity,
		'added_by_offer' => '0', 'product_selection_type' => 'quantity',
	), $changes);
}

function every_n_action($repeat, $group)
{
	return array('discount_product_target' => pg_offer_cheapest_target_value($repeat, $group));
}

// Any six pieces of the products 10, 20 and 30.
function every_n_six()
{
	return array(array('quantity' => 6, 'products' => array(10, 20, 30)));
}

// The unit price of each line with the picked pieces at $percentage off, as
// apply_offers_to_cart() charges it.
function every_n_prices($lines, $picked, $percentage = 100, $step = 1)
{
	$prices = array();

	foreach ($lines as $line) {
		$off = pg_offer_product_discount_price($line['price'], 0, $percentage, $step);
		$prices[(int) $line['id']] = isset($picked[(int) $line['id']])
			? pg_offer_spread_unit_price($line['price'], $line['quantity'], $off, $picked[(int) $line['id']], $step)
			: (int) $line['price'];
	}

	return $prices;
}

function every_n_total($lines, $prices)
{
	$total = 0;

	foreach ($lines as $line) {
		$total += $prices[(int) $line['id']] * (int) $line['quantity'];
	}

	return $total;
}

function test_every_n_stored_values_fit_and_read_back()
{
	foreach (array(array(false, false, 'cheapest'), array(true, false, 'cheapest_each'), array(false, true, 'cheapest_group'), array(true, true, 'cheapest_group_each')) as $case) {
		$value = pg_offer_cheapest_target_value($case[0], $case[1]);
		pg_assert_same($case[2], $value);
		pg_assert_true(strlen($value) <= 20, $value . ' fits varchar(20)');
		pg_assert_same('cheapest', pg_offer_action_target(array('discount_product_target' => $value)), $value . ' is a cheapest target for every reader');
		pg_assert_same(array('repeat' => $case[0], 'group' => $case[1]), pg_offer_cheapest_options(array('discount_product_target' => $value)));
	}

	pg_assert_same('product', pg_offer_action_target(array('discount_product_target' => 'cheapest_other')), 'an unknown value');
	pg_assert_same(array('repeat' => false, 'group' => false), pg_offer_cheapest_options(array('discount_product_target' => 'group')));
}

function test_every_n_pieces_on_one_line()
{
	foreach (array(6 => 1, 11 => 1, 12 => 2, 13 => 2) as $quantity => $free) {
		$lines = array(every_n_line(1, 1200, $quantity));
		pg_assert_same(array(1 => $free), pg_offer_cheapest_pick(every_n_action(true, true), every_n_six(), $lines), $quantity . ' pieces');
		pg_assert_same(array(1 => 1), pg_offer_cheapest_pick(every_n_action(false, false), every_n_six(), $lines), $quantity . ' pieces, switches off: one as before');
	}

	// Five do not fill the rule: validate_offer() answers no, and the count is
	// never asked. The line then keeps its price.
	pg_assert_same(6000, every_n_total(array(every_n_line(1, 1200, 5)), every_n_prices(array(every_n_line(1, 1200, 5)), array())));

	$lines = array(every_n_line(1, 1200, 12));
	pg_assert_same(12000, every_n_total($lines, every_n_prices($lines, array(1 => 2))), 'twelve at 12,00: ten are paid');
}

function test_every_n_pieces_spread_over_lines()
{
	// 6: one of the 5,00 line; 12: its only piece and one of the 8,00 line.
	$six = array(every_n_line(1, 2000, 3), every_n_line(2, 500, 1), every_n_line(3, 800, 2));
	pg_assert_same(array(2 => 1), pg_offer_cheapest_pick(every_n_action(true, true), every_n_six(), $six));

	$eleven = array(every_n_line(1, 2000, 7), every_n_line(2, 500, 1), every_n_line(3, 800, 3));
	pg_assert_same(array(2 => 1), pg_offer_cheapest_pick(every_n_action(true, true), every_n_six(), $eleven));

	foreach (array(8, 9) as $dear) {
		$lines = array(every_n_line(1, 2000, $dear), every_n_line(2, 500, 1), every_n_line(3, 800, 3));
		$picked = pg_offer_cheapest_pick(every_n_action(true, true), every_n_six(), $lines);
		pg_assert_same(array(2 => 1, 3 => 1), $picked, 'two free pieces on two lines, ' . ($dear + 4) . ' pieces');

		$total = every_n_total($lines, every_n_prices($lines, $picked));
		$exact = 2000 * $dear + 800 * 2;
		pg_assert_true(($total <= $exact) && ($exact - $total < 3), "charged $total of $exact");
	}
}

function test_every_n_cheapest_of_the_group_leaves_the_rest_alone()
{
	$lines = array(every_n_line(1, 2000, 6), every_n_line(2, 1500, 6), every_n_line(9, 100, 4));

	pg_assert_same(array(2 => 2), pg_offer_cheapest_pick(every_n_action(true, true), every_n_six(), $lines), 'product 90 is not in the rule');
	pg_assert_same(array(9 => 2), pg_offer_cheapest_pick(every_n_action(true, false), every_n_six(), $lines), 'the whole cart, the count still the rule\'s');
	pg_assert_same(array(2 => 1), pg_offer_cheapest_pick(every_n_action(false, true), every_n_six(), $lines));
	pg_assert_same(array(9 => 1), pg_offer_cheapest_pick(every_n_action(false, false), every_n_six(), $lines), 'as before');

	$whole = array(array('quantity' => 8, 'products' => null));
	pg_assert_same(array(9 => 2), pg_offer_cheapest_pick(every_n_action(true, true), $whole, $lines), 'a rule about the whole cart names no product');
}

function test_every_n_counts_only_paid_pieces()
{
	$lines = array(
		every_n_line(1, 1000, 6),
		every_n_line(2, 0, 6),
		every_n_line(3, 1, 6, array('product_selection_type' => 'donation')),
		every_n_line(4, 900, 6, array('product_id' => '10', 'added_by_offer' => '1')),
	);

	pg_assert_same(1, pg_offer_rule_times(every_n_six(), $lines), 'free lines, donations and gifts fill no second quantity');
	pg_assert_same(array(1 => 1), pg_offer_cheapest_pick(every_n_action(true, true), every_n_six(), $lines));
}

function test_every_n_with_several_quantities()
{
	$lines = array(every_n_line(1, 1000, 6), every_n_line(2, 900, 3));
	$counts = array(array('quantity' => 3, 'products' => array(10)), array('quantity' => 3, 'products' => array(20)));

	pg_assert_same(1, pg_offer_rule_times($counts, $lines), 'three reds and three whites: the whites fill once');
	pg_assert_same(1, pg_offer_rule_times(array(array('quantity' => 1, 'products' => null)), $lines), 'one piece asked: nothing to repeat');
	pg_assert_same(1, pg_offer_rule_times(array(), $lines), 'no quantity asked');
	pg_assert_same(1, pg_offer_rule_times(array(array('quantity' => 20, 'products' => null)), $lines), 'never below one');
}

// What is paid is never less than what the free pieces cost, and the discount
// never more than those pieces but for the rounding of the lines they are on.
function test_every_n_total_never_below_the_free_pieces()
{
	foreach (array(1, 100) as $step) {
		foreach (array(2, 3, 6) as $asked) {
			for ($first = 1; $first <= 13; $first++) {
				$lines = array(every_n_line(1, 1999 * $step, $first), every_n_line(2, 700 * $step, 5), every_n_line(3, 101 * $step, 2));
				$picked = pg_offer_cheapest_pick(every_n_action(true, false), array(array('quantity' => $asked, 'products' => null)), $lines);
				$prices = every_n_prices($lines, $picked, 100, $step);
				$free = $full = $slack = 0;

				foreach ($lines as $line) {
					$units = $picked[(int) $line['id']] ?? 0;
					$free += $units * (int) $line['price'];
					$full += (int) $line['price'] * (int) $line['quantity'];
					$slack += $units ? ((int) $line['quantity'] - 1) * $step : 0;
					pg_assert_same(0, $prices[(int) $line['id']] % $step, 'a whole unit of the currency');
				}

				$total = every_n_total($lines, $prices);
				pg_assert_same(intdiv($first + 7, $asked), array_sum($picked), 'pieces freed');
				pg_assert_true($total >= $free, "paid $total, free $free");
				pg_assert_true(($full - $total >= $free) && ($full - $total <= $free + $slack), 'the discount is the free pieces');
			}
		}
	}
}

// A better offer on one line wins that line alone: both are weighed by the
// spread unit price the cart charges.
function test_every_n_against_a_competing_offer()
{
	$free = pg_offer_spread_unit_price(1000, 12, 0, 2);
	pg_assert_same(833, $free);
	pg_assert_true($free < pg_offer_spread_unit_price(1000, 12, 900, 12), 'two of twelve free beat 10 percent off the line');
	pg_assert_true($free > pg_offer_spread_unit_price(1000, 12, 800, 12), 'and lose to 20 percent');
	pg_assert_true($free < pg_offer_spread_unit_price(1000, 12, 0, 1), 'and beat one free piece');
}

function test_every_n_with_a_gift_from_the_same_line()
{
	// Twelve at 10,00 with two free (833), one more given: nine are paid.
	$line = pg_offer_spread_unit_price(1000, 12, 0, 2);
	$covered = pg_offer_covered_units($line, 12, 1000, 0);
	pg_assert_same(2, $covered);
	pg_assert_same(749, pg_offer_gift_line_unit_price($line, 12, 1000, 0, 1, 1, $covered, 0));

	// Both pieces at half price: the gift frees one, the other is still paid.
	pg_assert_same(2, pg_offer_covered_units(500, 2, 1000, 500));
	pg_assert_same(250, pg_offer_gift_line_unit_price(500, 2, 1000, 0, 1, 1, 2, 500));
	// Two of three at half price: the full one goes first.
	pg_assert_same(2, pg_offer_covered_units(666, 3, 1000, 500));
	pg_assert_same(332, pg_offer_gift_line_unit_price(666, 3, 1000, 0, 1, 1, 2, 500));
	pg_assert_same(0, pg_offer_covered_units(900, 3, 1000, 1000), 'no discount on a unit');
}

// The unit price holds the discount, so the order's line, its tax and a refund
// of some pieces all start from one figure, whichever way the tax is counted.
function test_every_n_refund_in_parts_adds_up_to_the_line()
{
	$price = pg_offer_spread_unit_price(1200, 12, 0, 2);
	pg_assert_same(1000, $price);

	foreach (array(0, 1) as $include) {
		$tax = pg_tax_lines_by_rule($include, array(1 => array('amount' => $price * 12, 'rate' => 20)))[1];
		pg_assert_same($include ? 2000 : 2400, $tax, $include ? 'the tax inside 120,00' : 'the tax on top of 120,00');
	}

	$lines = array(1 => array('price' => $price, 'quantity' => 12, 'tax_total' => 0, 'donation' => false, 'tax_rate' => 0));
	$first = pg_return_refund_estimate($lines, array(1 => 5), 0, 1, 0);
	$rest = pg_return_refund_estimate($lines, array(1 => 7), 0, 1, 0, array(1 => 5));
	pg_assert_same(5000, $first, 'five pieces at the price they were charged');
	pg_assert_same($price * 12, $first + $rest);
}

function test_every_n_switches_need_a_counting_condition()
{
	require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');

	$products = array('type' => 'products', 'product_ids' => array(1), 'quantity' => 6);
	$cart = array('type' => 'cart quantity', 'quantity' => 6);
	$both = array('repeat' => true, 'group' => true);

	pg_assert_same('', _pg_offer_cheapest_switch_error($both, array($products)));
	pg_assert_true(_pg_offer_cheapest_switch_error($both, array($cart)) !== '', 'no product named');
	pg_assert_same('', _pg_offer_cheapest_switch_error(array('repeat' => true, 'group' => false), array($cart)));
	pg_assert_true(_pg_offer_cheapest_switch_error(array('repeat' => true, 'group' => false), array(array('quantity' => 1) + $cart)) !== '', 'every single piece');
	pg_assert_true(_pg_offer_cheapest_switch_error(array('repeat' => true, 'group' => false), array(array('type' => 'subtotal', 'amount' => 5000))) !== '', 'no quantity');
	pg_assert_same('', _pg_offer_cheapest_switch_error(array('repeat' => false, 'group' => false), array()), 'both off: nothing asked');
}

function test_every_n_api_fields()
{
	require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/offers.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/offers_create.php');

	$row = array('type' => 'discount_product', 'target' => 'cheapest', 'percentage' => 100);
	list($action, $error) = api_offer_action_in($row + array('repeat' => true, 'from_condition' => true));
	pg_assert_same('', $error);
	pg_assert_true($action['repeat'] && $action['group'], 'both switches are read');

	list($action, $error) = api_offer_action_in($row);
	pg_assert_same('', $error);
	pg_assert_true(empty($action['repeat']) && empty($action['group']), 'left out: off');

	pg_assert_true(api_offer_action_in(array('repeat' => 'maybe') + $row)[1] !== '', 'not a switch');
	pg_assert_true(api_offer_action_in(array('target' => 'product', 'product_id' => 1, 'repeat' => true) + $row)[1] !== '', 'only with cheapest');
}

// The card "Buy 3 from a group, cheapest is free" promises the least expensive
// of the three; with the switch off it freed whatever was cheapest in the cart.
function test_every_n_group_template_frees_the_groups_cheapest()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/offer_editor.js');

	pg_assert_true(preg_match("/key === 'groupcheapest'\\) \\{(.*?)\\} else if/s", $js, $template) === 1, 'the template is found');
	pg_assert_contains("newAction('discount product', { value: 100, target: 'cheapest', group: true })", $template[1], 'only among the products in the condition');

	// A 1,00 bag beside three pieces of the group: a piece of the group is freed.
	$lines = array(every_n_line(1, 2000, 2), every_n_line(2, 1500, 1), every_n_line(9, 100, 1));
	$counts = array(array('quantity' => 3, 'products' => array(10, 20, 30)));
	pg_assert_same(array(9 => 1), pg_offer_cheapest_pick(every_n_action(false, false), $counts, $lines), 'the switch off');
	pg_assert_same(array(2 => 1), pg_offer_cheapest_pick(every_n_action(false, true), $counts, $lines), 'the switch on');
}

// A gift at a part of its price, as large as the line or larger, on a line
// "the cheapest item" already freed pieces of: it charged every piece the
// gift's price, the free ones too, and the shopper paid more for the gift.
function test_every_n_gift_at_part_of_its_price_never_charges_a_free_piece()
{
	// Two at 10,00, one free: 10,00. A gift at 6,00 lowers the paid piece alone.
	foreach (array(1, 2, 5) as $units) {
		pg_assert_same(300, pg_offer_gift_line_unit_price(500, 2, 1000, 600, $units, 1, 1, 0), $units . ' given: 6,00 in all');
	}

	pg_assert_same(0, pg_offer_gift_line_unit_price(0, 1, 1000, 600, 1, 1, 1, 0), 'the only piece is free and stays free');
	pg_assert_same(500, pg_offer_gift_line_unit_price(500, 1, 1000, 600, 1, 1, 1, 500), 'a piece at half price keeps it');
	pg_assert_same(600, pg_offer_gift_line_unit_price(1000, 2, 1000, 600, 2), 'no piece discounted before: the gift price, as it was');
	pg_assert_same(0, pg_offer_gift_line_unit_price(500, 2, 1000, 0, 2, 1, 1, 0), 'a free gift as large as the line');

	// Never above the line without the gift, never above what one unit less gives.
	for ($quantity = 1; $quantity <= 6; $quantity++) {
		for ($covered = 0; $covered <= $quantity; $covered++) {
			$line = pg_offer_spread_unit_price(1000, $quantity, 250, $covered);
			$before = $line;
			for ($units = 1; $units <= $quantity + 1; $units++) {
				$price = pg_offer_gift_line_unit_price($line, $quantity, 1000, 600, $units, 1, $covered, 250);
				pg_assert_true($price <= $before, $quantity . ' pieces, ' . $covered . ' at 2,50, ' . $units . ' given at 6,00');
				$before = $price;
			}
		}
	}
}
