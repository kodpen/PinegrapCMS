<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Exchange card of View Return (includes/fn/
 * return_exchange_order.php): what staff choose for each line, why no order
 * can be made, and the sums the card shows and the press compares.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');

// Two lines of 20.00 and 9.00, taxed 10% on top; the first has a variant at
// the same price (2), a dearer one (3) and one whose price is not known (4).
function return_exchange_card_read(array $change = array())
{
	return $change + array(
		'lines' => array(
			11 => array('id' => 11, 'name' => 'Shirt', 'quantity' => 1, 'wish' => 2, 'exchanges' => array(
				2 => array('difference' => 0, 'rate' => 10.0),
				3 => array('difference' => 500, 'rate' => 10.0),
				4 => array('difference' => null, 'rate' => 10.0),
			)),
			12 => array('id' => 12, 'name' => 'Mug', 'quantity' => 1, 'wish' => 0, 'exchanges' => array()),
		),
		'sale' => array(
			'lines' => array(
				11 => array('price' => 2000, 'quantity' => 1, 'tax_total' => 200, 'tax_rate' => 10.0, 'donation' => false),
				12 => array('price' => 900, 'quantity' => 1, 'tax_total' => 90, 'tax_rate' => 10.0, 'donation' => false),
			),
			'discount' => 0,
			'tax' => 290,
			'include' => 0,
			'step' => 1,
		),
		'earlier' => array(),
		'worth' => 3190,
	);
}

function test_return_exchange_card_choice_starts_from_the_wish_while_it_is_sold()
{
	$lines = return_exchange_card_read()['lines'];

	pg_assert_same(array(11 => 2, 12 => 0), pg_return_exchange_order_choice($lines, null));

	$lines[11]['wish'] = 9;
	pg_assert_same(array(11 => 0, 12 => 0), pg_return_exchange_order_choice($lines, null));
}

function test_return_exchange_card_choice_takes_what_was_posted()
{
	$lines = return_exchange_card_read()['lines'];

	pg_assert_same(array(11 => 3, 12 => 0), pg_return_exchange_order_choice($lines, array('exchange_to_11' => '3')));
	pg_assert_same(array(11 => 0, 12 => 0), pg_return_exchange_order_choice($lines, array('exchange_to_11' => '')));
	pg_assert_same(array(11 => 0, 12 => 0), pg_return_exchange_order_choice($lines, array('exchange_to_11' => '3 or 1')));
	// An array is no answer: the wish stands.
	pg_assert_same(array(11 => 2, 12 => 0), pg_return_exchange_order_choice($lines, array('exchange_to_11' => array('3'))));
}

function test_return_exchange_card_sums_to_the_cent()
{
	$read = return_exchange_card_read();

	// One line exchanged at the same price; the mug's money goes back.
	$same = pg_return_exchange_order_sums($read, array(11 => 2, 12 => 0), 0);
	pg_assert_same(array(2200, 2200, 0, 990), array($same['total'], $same['paid'], $same['due'], $same['back']));

	// The dearer one alone in the return: 5.00 and its tax are asked.
	$dearer = pg_return_exchange_order_sums(array('worth' => 2200) + $read, array(11 => 3, 12 => 0), 0);
	pg_assert_same(array(2750, 2200, 550, 0), array($dearer['total'], $dearer['paid'], $dearer['due'], $dearer['back']));

	// A delivery that is charged is part of what is owed.
	$shipped = pg_return_exchange_order_sums(array('worth' => 2200) + $read, array(11 => 2, 12 => 0), 750);
	pg_assert_same(array(2200, 2950, 750), array($shipped['goods'], $shipped['total'], $shipped['due']));
}

// Three of five at 281.59 with 8.25%: the return invoice of the order comes to
// 914.46, the order's own share to 914.47. An equal exchange follows the
// invoice, or the buyer owes a cent for the same goods in another size.
function test_return_exchange_card_equal_exchange_leaves_no_cent_open()
{
	$sums = function ($worth, $price, $quantity, $back, $tax, array $sale = array(), $difference = 0) {
		$line = array('price' => $price, 'quantity' => $quantity, 'tax_total' => $tax, 'tax_rate' => 8.25, 'donation' => false);

		return pg_return_exchange_order_sums(array(
			'lines'   => array(11 => array('quantity' => $back, 'exchanges' => array(2 => array('difference' => $difference, 'rate' => 8.25)))),
			'sale'    => $sale + array('lines' => array(11 => $line), 'discount' => 0, 'tax' => $tax, 'include' => 0, 'step' => 1),
			'plan'    => array('estimate' => $worth),
			'earlier' => array(),
			'worth'   => $worth,
		), array(11 => 2), 0);
	};

	$less = $sums(91446, 28159, 5, 3, 11616);
	pg_assert_same(array(91446, 0, 0, 6969, 6969), array($less['total'], $less['due'], $less['back'], $less['tax'], $less['lines'][11]['tax_total']));

	$more = $sums(9888, 4567, 3, 2, 1130);
	pg_assert_same(array(9888, 0, 0), array($more['total'], $more['due'], $more['back']));

	// Prices that hold the tax: the discount takes it.
	$held = $sums(8219, 4567, 3, 2, 1044, array('include' => 1, 'discount' => 1370, 'tax' => 940));
	pg_assert_same(array(8219, 0, 0, 915), array($held['total'], $held['due'], $held['back'], $held['discount']));

	// A dearer one, or a figure that is more than rounding away, is left.
	pg_assert_same(100, $sums(9888, 4567, 3, 2, 1130, array(), 500)['due'] > 1000 ? 100 : 0);
	pg_assert_same(87, $sums(9800, 4567, 3, 2, 1130)['due']);
}

function test_return_exchange_card_seen_changes_with_the_sums()
{
	$read = return_exchange_card_read();
	$seen = pg_return_exchange_order_seen(pg_return_exchange_order_sums($read, array(11 => 2, 12 => 0), 0));

	pg_assert_same('2200:0:990', $seen);
	pg_assert_true($seen !== pg_return_exchange_order_seen(pg_return_exchange_order_sums($read, array(11 => 3, 12 => 0), 0)));
	pg_assert_same('', pg_return_exchange_order_seen(pg_return_exchange_order_sums($read, array(11 => 2, 12 => 0), null)));
}

function test_return_exchange_card_difference_without_the_tax_an_untaxed_buyer_does_not_pay()
{
	// 24.00 with 20% in it is 20.00 for a buyer who pays no tax.
	pg_assert_same(2000, pg_return_exchange_difference_charged(2400, true, 0.0, 20.0, 1));
	pg_assert_same(-2000, pg_return_exchange_difference_charged(-2400, true, 0.0, 20.0, 1));
	pg_assert_same(2400, pg_return_exchange_difference_charged(2400, true, 20.0, 20.0, 1));
	pg_assert_same(2400, pg_return_exchange_difference_charged(2400, false, 0.0, 20.0, 1));
	pg_assert_same(null, pg_return_exchange_difference_charged(null, true, 0.0, 20.0, 1));
}

function test_return_exchange_card_says_why_no_order_can_be_made()
{
	$return = array('status' => 'approved', 'refunded_at' => 0);
	$plan = array('order' => array('status' => 'complete'), 'payment_waiting' => false, 'estimate' => 3190, 'credit_remaining' => 3190);
	$lines = return_exchange_card_read()['lines'];
	$say = function (array $on_return, array $on_plan = array(), $moving = false, $on_lines = null) use ($return, $plan, $lines) {
		return pg_return_exchange_order_refusal($on_return + $return, $on_plan + $plan, $on_lines ?? $lines, $moving);
	};

	foreach (array('approved', 'shipped', 'received') as $status) {
		pg_assert_same('', $say(array('status' => $status)), $status);
	}

	foreach (array('requested', 'rejected', 'closed', 'refunded') as $status) {
		pg_assert_contains('approved and not refunded', $say(array('status' => $status)), $status);
	}

	pg_assert_contains('approved and not refunded', $say(array('status' => 'received', 'refunded_at' => 1)));
	pg_assert_contains('was cancelled', $say(array(), array('order' => array('status' => 'cancelled'))));
	pg_assert_contains('base currency', $say(array(), array(), true));
	pg_assert_contains('has not arrived', $say(array(), array('payment_waiting' => true)));
	pg_assert_contains('went back already', $say(array(), array('credit_remaining' => 0)));
	pg_assert_same('', $say(array(), array('estimate' => 0, 'credit_remaining' => 0)));

	// 800.00 came for 2,000.00 of goods and 1,500.00 of them are kept.
	$part = array('received' => 80000, 'kept' => 150000, 'open' => 120000);
	$order = array('status' => 'complete', 'charged_currency' => '');
	$short = $say(array(), array('credit_remaining' => 0, 'part' => $part, 'order' => $order));
	pg_assert_same(false, strpos($short, 'went back already'), 'no money went back');
	pg_assert_contains(pg_return_money_text(80000, $order), $short);
	pg_assert_contains(pg_return_money_text(150000, $order), $short);
	pg_assert_contains('record its receipt first', $short);
	pg_assert_same(false, strpos($say(array(), array('credit_remaining' => 0, 'part' => array('open' => 0) + $part, 'order' => $order)), 'record its receipt'), 'no more is asked for');
	pg_assert_contains('went back already', $say(array(), array('credit_remaining' => 0, 'part' => array('received' => 170000) + $part, 'order' => $order)), 'more came than is kept: it went back');
	pg_assert_contains('another size or colour', $say(array(), array(), false, array(12 => $lines[12])));
	pg_assert_contains('kept every part', $say(array(), array('kept' => array('whole' => array(12 => 3190))), false, array()));
}

// Of three shirts with a name each the third is sent back: the new one is
// printed with the third name, not with the first.
function test_return_exchange_press_keeps_the_answers_of_the_piece_that_came_back()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_press.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow.php');

	$pieces = function ($quantity, array $said) {
		$line = array('quantity' => $quantity, 'pieces' => $said, 'exchanges' => array(12 => array('name' => 'SHIRT-L')));
		$lines = pg_return_exchange_press_lines(array('lines' => array(7 => $line, 8 => $line)), array(7 => 12, 8 => 0), array(7 => array('quantity' => $quantity, 'price' => 2000)));
		pg_assert_same(1, count($lines), 'a line without a choice is not exchanged');
		pg_assert_same(array(7, 12, 'SHIRT-L', 2000), array($lines[0]['item'], $lines[0]['product_id'], $lines[0]['product_name'], $lines[0]['price']));

		return pg_order_follow_pieces($lines[0]['pieces'], $quantity);
	};

	pg_assert_same(array(3 => 1), $pieces(1, array(3)));
	pg_assert_same(array(2 => 1, 3 => 2), $pieces(2, array(2, 3)));
	pg_assert_same(array(1 => 1, 2 => 2), $pieces(2, array()), 'not said: the first ones, as before');
	pg_assert_same(array(3 => 1, 1 => 2), $pieces(2, array(3)), 'one of two said: that one is among them');
	pg_assert_contains("'pieces'     => (array) (\$item['pieces'] ?? array())", pg_test_function_source('pg_return_exchange_order_read'));
}

// A wrong size comes back a second time from the same line and nobody said
// which piece it is: the new shirt never bears a name an earlier one has.
function test_return_exchange_press_takes_no_piece_another_return_means()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_press.php');

	pg_assert_same(array(2), pg_return_exchange_press_pieces(array(), 1, 4, array('held' => array(1), 'open' => 0)), 'the first was named by another return');
	pg_assert_same(array(3), pg_return_exchange_press_pieces(array(), 1, 4, array('held' => array(1), 'open' => 1)), 'and one before it took the second');
	pg_assert_same(array(4, 3), pg_return_exchange_press_pieces(array(4), 2, 4, array('held' => array(1), 'open' => 1)), 'one of two said');
	pg_assert_same(array(2, 3), pg_return_exchange_press_pieces(array(), 2, 3, array('held' => array(), 'open' => 2)), 'never fewer names than pieces while there are some');
	pg_assert_same(array(1, 2), pg_return_exchange_press_pieces(array(), 2, 4), 'no other return: the first ones');
	pg_assert_contains('pg_return_exchange_press_others(', pg_test_function_source('pg_return_exchange_order_make_locked'));
}

// The press keeps why the goods came back in the new order's staff note.
function test_return_exchange_press_says_why_the_goods_came_back()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_press.php');
	$size = pg_return_reasons()['size'];

	pg_assert_same($size . ': Too small', pg_return_exchange_reason_words(array('reason' => 'size', 'customer_note' => ' Too small ')));
	pg_assert_same($size, pg_return_exchange_reason_words(array('reason' => 'size', 'customer_note' => null)));
	pg_assert_same('Too small', pg_return_exchange_reason_words(array('reason' => '', 'customer_note' => 'Too small')));
	pg_assert_same('', pg_return_exchange_reason_words(array('reason' => 'gone')));
}

// What the buyer kept of a returned set stays in the first order's commission:
// 100.00 of which 30% was kept is 70.00 that came back.
function test_return_exchange_commission_leaves_what_the_buyer_kept()
{
	require_once(__DIR__ . '/helpers/php_run.php');
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function db_items($sql) { return array(
    array('id' => '7', 'quantity' => '2', 'price' => '10000', 'tax_total' => '1650', 'commissionable' => '1', 'commission_rate_limit' => '0', 'donation' => '0'),
    array('id' => '8', 'quantity' => '1', 'price' => '5000', 'tax_total' => '413', 'commissionable' => '1', 'commission_rate_limit' => '0', 'donation' => '0'),
); }
require $pg_dir . '/includes/fn/return_exchange_press.php';
$read = function ($lines) { return array_map(function ($line) { return array($line['quantity'], $line['price'], $line['tax_total']); }, $lines); };
echo json_encode(array(
    $read(pg_return_exchange_commission_lines(1)),
    $read(pg_return_exchange_commission_lines(1, array(7 => 1))),
    $read(pg_return_exchange_commission_lines(1, array(7 => 1), array(7 => 0.3))),
));
PHP
	);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');

		return;
	}

	pg_assert_same(array(array(2, 10000, 1650), array(1, 5000, 413)), $run[0], 'all of it');
	pg_assert_same(array(array(1, 10000, 825)), $run[1], 'the units that came back');
	pg_assert_same(array(array(1, 7000, 578)), $run[2], 'without the kept part');
}
