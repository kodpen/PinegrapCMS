<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for several gifts of one product taken from one paid cart line
 * (includes/fn/ecommerce.php): each piece is given once, a discounted piece
 * only for what is still paid on it, in any order of the offers, and a line
 * whose gifts do not meet on a piece is charged as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A paid line as apply_offer_gift_to_cart() keeps it before its first gift:
// $covered of its pieces stand at $covered_price through "the cheapest item".
function two_gifts_line($price, $quantity, $covered = 0, $covered_price = 0, $step = 1)
{
	return array(
		'unit_price' => ($covered > 0) ? pg_offer_spread_unit_price($price, $quantity, $covered_price, $covered, $step) : $price,
		'quantity' => $quantity, 'paid_unit_price' => $price,
		'covered_units' => $covered, 'covered_unit_price' => $covered_price);
}

function two_gifts_gift($units, $unit_price = 0)
{
	return array('units' => $units, 'unit_price' => $unit_price);
}

// The rule before the pieces were kept: the first gift knew the discounted
// pieces, every later one took its units at the list price.
function two_gifts_one_by_one($line, $gifts, $list_price, $step = 1)
{
	$price = $line['unit_price'];
	foreach (array_values($gifts) as $key => $gift) {
		$price = ($key == 0)
			? pg_offer_gift_line_unit_price($price, $line['quantity'], $line['paid_unit_price'], $gift['unit_price'], $gift['units'], $step, $line['covered_units'], $line['covered_unit_price'])
			: pg_offer_gift_line_unit_price($price, $line['quantity'], $list_price, $gift['unit_price'], $gift['units'], $step);
	}
	return $price;
}

// Five pieces at 10,00, one of them freed by "the cheapest item".
function test_two_gifts_five_pieces_one_freed()
{
	$line = two_gifts_line(1000, 5, 1, 0);
	pg_assert_same(800, $line['unit_price']);
	pg_assert_same(600, pg_offer_gifts_line_unit_price($line, array(two_gifts_gift(1))), 'one gift');
	pg_assert_same(400, pg_offer_gifts_line_unit_price($line, array(two_gifts_gift(1), two_gifts_gift(1))), 'two gifts: two pieces are paid');

	// Two and three pieces at half price: four are left to halve, 20,00.
	$gifts = array(two_gifts_gift(2, 500), two_gifts_gift(3, 500));
	pg_assert_same(400, pg_offer_gifts_line_unit_price($line, $gifts), '15,00 when the fifth half is taken off a paid piece twice');
	pg_assert_same(300, two_gifts_one_by_one($line, $gifts, 1000), 'the rule before');
}

// Four of five at half price, two free gifts: the full piece, then a half one.
function test_two_gifts_a_discounted_piece_gives_what_is_paid_on_it()
{
	$line = two_gifts_line(1000, 5, 4, 500);
	pg_assert_same(600, $line['unit_price']);
	pg_assert_same(300, pg_offer_gifts_line_unit_price($line, array(two_gifts_gift(1), two_gifts_gift(1))), '30,00 less 10,00 and 5,00');
	pg_assert_same(0, pg_offer_gifts_line_unit_price($line, array(two_gifts_gift(3), two_gifts_gift(4))), 'more gifts than pieces: nothing left, never below');

	// Ten percent off every piece: a gift is worth 9,00, the second too.
	$line = two_gifts_line(900, 5);
	pg_assert_same(540, pg_offer_gifts_line_unit_price($line, array(two_gifts_gift(1), two_gifts_gift(1))));
}

// The line's total is the pieces' own, in a currency without decimals too.
function test_two_gifts_without_decimals()
{
	$line = two_gifts_line(100000, 5, 4, 50000, 100);
	pg_assert_same(30000, pg_offer_gifts_line_unit_price($line, array(two_gifts_gift(1), two_gifts_gift(1)), 100));

	$line = two_gifts_line(100000, 3, 2, 50000, 100);
	pg_assert_same(66600, $line['unit_price']);
	$price = pg_offer_gifts_line_unit_price($line, array(two_gifts_gift(1), two_gifts_gift(1)), 100);
	pg_assert_same(16500, $price, '500 yen are left, spread in whole yen');
	pg_assert_same(0, $price % 100);
}

// Prices that hold their tax: the tax is read out of what the line charges.
function test_two_gifts_with_the_tax_inside_the_price()
{
	$price = pg_offer_gifts_line_unit_price(two_gifts_line(11900, 5, 4, 5950), array(two_gifts_gift(1), two_gifts_gift(1)));
	pg_assert_same(3570, $price);
	$rows = array(array('amount' => $price * 5, 'rate' => 19, 'alone' => false));
	pg_assert_same(2850, (int) array_sum(pg_order_line_taxes($rows, 1, true)), '178,50 with 28,50 tax inside, 150,00 net');
	pg_assert_same(3392, (int) array_sum(pg_order_line_taxes($rows, 1)), 'tax on top');
}

function test_two_gifts_take_pieces()
{
	$taken = pg_offer_take_pieces(pg_offer_line_pieces(5, 1000, 2, 300), 4, 200);
	pg_assert_same(2500.0, (float) $taken['off'], 'three at 1000 and one at 300');
	pg_assert_same(5, array_sum(array_column($taken['pieces'], 'units')));
	pg_assert_same(0.0, (float) pg_offer_take_pieces(pg_offer_line_pieces(2, 1000, 2, 300), 2, 400)['off'], 'a gift dearer than the pieces takes nothing');
}

// Random carts: never more off than the pieces stand at, the same total in
// every order, and what was charged before wherever no two gifts meet on a
// discounted piece.
function test_two_gifts_random_carts()
{
	mt_srand(20465);
	$same = 0;
	$mended = 0;

	for ($i = 0; $i < 20000; $i++) {
		$step = mt_rand(0, 2) ? 1 : 100;
		$price = mt_rand(1, 400) * (($step == 1) ? mt_rand(1, 37) : 100);
		$quantity = mt_rand(1, 9);
		$covered = mt_rand(0, 2) ? mt_rand(0, $quantity) : 0;
		$covered_price = mt_rand(0, 1) ? 0 : pg_offer_product_discount_price($price, 0, mt_rand(1, 99), $step);
		$line = two_gifts_line($price, $quantity, $covered, $covered_price, $step);
		$gifts = array();
		for ($g = mt_rand(1, 3); $g > 0; $g--) {
			$gifts[] = two_gifts_gift(mt_rand(1, 3), mt_rand(0, 1) ? 0 : pg_offer_gift_price($price, 0, mt_rand(1, 99), $step));
		}
		$case = json_encode(array($step, $line, $gifts));
		$new = pg_offer_gifts_line_unit_price($line, $gifts, $step);
		$old = two_gifts_one_by_one($line, $gifts, $price, $step);
		$units = array_sum(array_column($gifts, 'units'));

		pg_assert_same($new, pg_offer_gifts_line_unit_price($line, array_reverse($gifts), $step), 'the order of the offers ' . $case);
		pg_assert_true(($new >= 0) && ($new % $step == 0), $case);

		if ((count($gifts) == 1) || ($units <= $quantity - $covered)) {
			pg_assert_same($old, $new, 'charged as before ' . $case);
			$same++;
			continue;
		}

		// What the pieces stand at in the end, less the rounding of the spreads.
		$pieces = array_merge(array_fill(0, $quantity, $price));
		for ($p = 0; $p < $covered; $p++) {
			$pieces[$p] = $covered_price;
		}
		foreach ($gifts as $gift) {
			rsort($pieces);
			for ($p = 0; $p < min($gift['units'], $quantity); $p++) {
				$pieces[$p] = min($pieces[$p], $gift['unit_price']);
			}
		}
		$total = array_sum($pieces);
		pg_assert_true(($new * $quantity <= $total) && ($new * $quantity > $total - ((count($gifts) + 1) * $quantity * $step)), 'the pieces hold ' . $total . ', charged ' . ($new * $quantity) . ' ' . $case);
		$mended += ($old != $new) ? 1 : 0;
	}
	pg_assert_true(($same > 5000) && ($mended > 1000), $same . ' as before, ' . $mended . ' mended');
}

// One pass of the cart keeps one list of lines for both places a gift is put.
function test_two_gifts_the_pass_hands_its_lines_on()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_same(2, preg_match_all('/\(apply_offer_gift_to_cart\([^;{]*, \$gift_lines\) ==/', $source));
}
