<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for reward points taken back on a cancellation or a refund
 * (includes/fn/store_credit_points.php): the points of an order's lines,
 * the refund markers, how a take-back is split between the balance and the
 * store credit, and which points cards give the credit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function store_credit_points_take_back_lines()
{
	return array(
		array('order_item_id' => 11, 'reward_points' => '10', 'quantity' => '3'),
		array('order_item_id' => 12, 'reward_points' => '25', 'quantity' => '1'),
		array('order_item_id' => 13, 'reward_points' => '0', 'quantity' => '4'),
	);
}

function test_store_credit_points_of_lines_matches_the_grant()
{
	$lines = store_credit_points_take_back_lines();

	pg_assert_same(55, pg_credit_points_of_lines($lines, null, true), 'every line with its quantity');
	pg_assert_same(0, pg_credit_points_of_lines($lines, null, false), 'program off: none, as the grant');

	$granted = 0;
	foreach ($lines as $line) {
		$granted += pg_order_line_reward_points($line, true);
	}
	pg_assert_same($granted, pg_credit_points_of_lines($lines, null, true), 'the same figure the completion granted');
}

function test_store_credit_points_of_refunded_lines_only()
{
	$lines = store_credit_points_take_back_lines();

	pg_assert_same(20, pg_credit_points_of_lines($lines, array(11 => 2), true), 'two of three units');
	pg_assert_same(30, pg_credit_points_of_lines($lines, array(11 => 9), true), 'capped at the line quantity');
	pg_assert_same(25, pg_credit_points_of_lines($lines, array(12 => 1, 99 => 5), true), 'a line not on the order counts nothing');
	pg_assert_same(0, pg_credit_points_of_lines($lines, array(), true), 'no lines');
	pg_assert_same(0, pg_credit_points_of_lines($lines, array(11 => -2), true), 'negative quantity');
}

function test_store_credit_points_marker_round_trip()
{
	pg_assert_same('Reward points taken back: 40', pg_credit_points_marker(40), 'marker');
	pg_assert_same('', pg_credit_points_marker(0), 'nothing taken, no marker');
	pg_assert_same(55, pg_credit_points_marked(array(pg_credit_points_marker(40), pg_credit_points_marker(15), 'Return request #3', '')), 'summed, other notes ignored');
}

function test_store_credit_points_take_back_from_balance_first()
{
	pg_assert_same(array('points' => 30, 'short' => 0, 'value' => 0), pg_credit_points_take_back_plan(100, 30, 10), 'balance covers it');
	pg_assert_same(array('points' => 30, 'short' => 0, 'value' => 0), pg_credit_points_take_back_plan(30, 30, 10), 'exactly the balance');
	pg_assert_same(array('points' => 0, 'short' => 0, 'value' => 0), pg_credit_points_take_back_plan(50, 0, 10), 'nothing to take');
}

function test_store_credit_points_take_back_short_comes_off_the_credit()
{
	// Rate 10 points per unit: 1 point = 10 minor units.
	pg_assert_same(array('points' => 20, 'short' => 35, 'value' => 350), pg_credit_points_take_back_plan(20, 55, 10), 'balance to zero, the rest valued');
	pg_assert_same(array('points' => 0, 'short' => 55, 'value' => 550), pg_credit_points_take_back_plan(-4, 55, 10), 'never below zero');
	// Rate 3: 7 points are worth 233.33 minor units; the conversion gave
	// 233 at most, the take-back asks 234 (rounded toward the shop).
	pg_assert_same(234, pg_credit_points_take_back_plan(0, 7, 3)['value'], 'rounded up');
	pg_assert_same(100, pg_credit_points_take_back_plan(0, 7, 7)['value'], 'exact worth not raised by float error');
	pg_assert_same(0, pg_credit_points_take_back_plan(0, 7, 0)['value'], 'no rate: nothing valued');
}

function test_store_credit_points_take_back_never_less_than_the_conversion_gave()
{
	foreach (array(200, 1000, 3, 0.3333, 7, 10) as $rate) {
		foreach (array(1, 13, 99, 5000) as $points) {
			$conversion = pg_credit_points_take($points, $rate, 0);
			$plan = pg_credit_points_take_back_plan(0, $conversion['points'], $rate);
			pg_assert_true($plan['value'] >= $conversion['value'], 'rate ' . $rate . ', ' . $points . ' points: take-back covers what was given');
		}
	}
}

function test_store_credit_points_take_back_exact_on_large_values()
{
	// 79779 * 100 / 0.29 is exactly 27510000; float division gives
	// 27510000.000...1, which ceil() raised a minor unit.
	pg_assert_same(27510000, pg_credit_points_take_back_plan(0, 79779, 0.29)['value'], 'rate 0.29');
	pg_assert_same(31910000, pg_credit_points_take_back_plan(0, 130831, 0.41)['value'], 'rate 0.41');
	pg_assert_same(0, pg_credit_points_take_back_plan(0, 7, 0.00001)['value'], 'a rate under the stored precision is off');
}

function test_store_credit_points_card_cuts_newest_first()
{
	$cards = array(
		array('id' => 4, 'balance' => '500'),
		array('id' => 9, 'balance' => '120'),
		array('id' => 7, 'balance' => '300'),
	);

	pg_assert_same(array(9 => 100), pg_credit_points_card_cuts($cards, 100), 'the newest card reduced');
	pg_assert_same(array(9 => 120), pg_credit_points_card_cuts($cards, 120), 'the newest card closed');
	pg_assert_same(array(9 => 120, 7 => 300, 4 => 80), pg_credit_points_card_cuts($cards, 500), 'then the ones before it');
	pg_assert_same(array(9 => 120, 7 => 300, 4 => 500), pg_credit_points_card_cuts($cards, 5000), 'never more than the cards hold');
	pg_assert_same(array(), pg_credit_points_card_cuts($cards, 0), 'nothing to take');
	pg_assert_same(array(), pg_credit_points_card_cuts(array(), 100), 'no cards');
}

function test_store_credit_points_take_back_is_wired_to_cancel_and_refunds()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$ecommerce = file_get_contents($root . 'includes/fn/ecommerce.php');
	$returns = file_get_contents($root . 'includes/fn/returns.php');
	$view_order = file_get_contents($root . 'includes/fn/order_refund.php');

	pg_assert_true(strpos($ecommerce, 'pg_credit_points_order_cancelled($order);') !== false, 'the cancellation takes the points back');
	pg_assert_true(strpos($returns, 'pg_credit_points_lines_refunded($return[\'order_id\'], $returned_quantities, array(\'id\' => (int) $return[\'id\'], \'amount\' => (int) $amount));') !== false, 'a return refund takes its lines back');
	pg_assert_true(strpos($view_order, 'pg_credit_points_marker($points[\'total\'])') !== false, 'a refund by lines notes what it took');
}

function test_store_credit_points_units_taken_counts_each_unit_once()
{
	pg_assert_same(0, pg_credit_points_units_taken(2, array()), 'nothing refunded');
	pg_assert_same(2, pg_credit_points_units_taken(2, array('screen' => 2)), 'the order screen by lines');
	pg_assert_same(2, pg_credit_points_units_taken(2, array('screen' => 2, 'recorded' => 2)), 'a 0 recorded return matches the screen\'s units');
	pg_assert_same(2, pg_credit_points_units_taken(3, array('screen' => 1, 'recorded' => 2)), 'the unmatched unit counts');
	pg_assert_same(3, pg_credit_points_units_taken(3, array('screen' => 1, 'paid' => 1, 'recorded' => 2)), 'a paid return never matches');
	pg_assert_same(2, pg_credit_points_units_taken(2, array('screen' => 2, 'paid' => 2)), 'never more than the line\'s quantity');
}

function test_store_credit_points_units_to_take_the_issue_case()
{
	$lines = array(array('order_item_id' => 11, 'quantity' => '2'), array('order_item_id' => 12, 'quantity' => '1'));

	// Order screen by lines A x 2, then a 0 recorded return of A x 2.
	pg_assert_same(array(11 => 2), pg_credit_points_units_to_take($lines, array(), array(11 => array('screen' => 2))), 'the screen takes both units');
	pg_assert_same(array(), pg_credit_points_units_to_take($lines, array(11 => array('screen' => 2)), array(11 => array('recorded' => 2))), 'the 0 recorded return takes nothing');

	// The screen refunded by amount: no lines noted, the return takes them.
	pg_assert_same(array(11 => 2), pg_credit_points_units_to_take($lines, array(), array(11 => array('recorded' => 2))), 'unmatched units take their points');

	// The other way round: the 0 recorded return first, then the screen.
	pg_assert_same(array(), pg_credit_points_units_to_take($lines, array(11 => array('recorded' => 2)), array(11 => array('screen' => 2))), 'the screen takes nothing after the return');

	// A paid return first, then the screen by lines of the same line.
	pg_assert_same(array(), pg_credit_points_units_to_take($lines, array(11 => array('paid' => 2)), array(11 => array('screen' => 2))), 'capped at the line');

	// Two 0 recorded returns of one unit each after the screen gave one back.
	$before = array(11 => array('screen' => 1, 'recorded' => 1));
	pg_assert_same(array(11 => 1), pg_credit_points_units_to_take($lines, $before, array(11 => array('recorded' => 1))), 'one screen unit matches one return only');

	pg_assert_same(array(12 => 1), pg_credit_points_units_to_take($lines, array(11 => array('screen' => 2)), array(12 => array('recorded' => 1))), 'another line is its own count');
	pg_assert_same(array(), pg_credit_points_units_to_take($lines, array(), array(99 => array('paid' => 1))), 'a line not on the order');
}

function test_store_credit_points_cancel_takes_each_unit_once()
{
	// A x 1 of 100 points, B x 1 of 250.
	$lines = array(
		array('order_item_id' => 11, 'reward_points' => '100', 'quantity' => '1'),
		array('order_item_id' => 12, 'reward_points' => '250', 'quantity' => '1'),
	);
	$note = 'Reward points taken back: 100 lines:11=1';

	pg_assert_same(350, pg_credit_points_of_cancel($lines, array(), array(), true), 'nothing refunded: the whole order');
	pg_assert_same(250, pg_credit_points_of_cancel($lines, array(11 => array('screen' => 1)), array($note), true), 'A by the order screen');
	pg_assert_same(250, pg_credit_points_of_cancel($lines, array(11 => array('paid' => 1)), array(), true), 'A by a return refunded with money');
	pg_assert_same(250, pg_credit_points_of_cancel($lines, array(11 => array('screen' => 1, 'recorded' => 1)), array($note), true), 'A by the order screen, its return recorded with 0');
	pg_assert_same(0, pg_credit_points_of_cancel($lines, array(11 => array('screen' => 1), 12 => array('paid' => 1)), array($note), true), 'every unit left before');
	pg_assert_same(0, pg_credit_points_of_cancel($lines, array(), array(), false), 'the program is off');

	// A's points changed after its refund: B's figure is not touched by it.
	$lines[0]['reward_points'] = '150';
	pg_assert_same(250, pg_credit_points_of_cancel($lines, array(11 => array('screen' => 1)), array($note), true), 'A gives more now');
	$lines[0]['reward_points'] = '30';
	pg_assert_same(250, pg_credit_points_of_cancel($lines, array(11 => array('screen' => 1)), array($note), true), 'A gives less now');
}

function test_store_credit_points_cancel_counts_some_units_of_a_line()
{
	$lines = array(array('order_item_id' => 11, 'reward_points' => '100', 'quantity' => '3'));

	pg_assert_same(200, pg_credit_points_of_cancel($lines, array(11 => array('screen' => 1, 'recorded' => 1)), array('Reward points taken back: 100 lines:11=1'), true), 'one unit, two records');
	pg_assert_same(100, pg_credit_points_of_cancel($lines, array(11 => array('screen' => 1, 'paid' => 1)), array('Reward points taken back: 100 lines:11=1'), true), 'two units');
	pg_assert_same(0, pg_credit_points_of_cancel($lines, array(11 => array('paid' => 4)), array(), true), 'never below none');
}

function test_store_credit_points_cancel_reads_an_older_note_without_lines()
{
	$lines = array(array('order_item_id' => 11, 'reward_points' => '100', 'quantity' => '3'));

	pg_assert_same(200, pg_credit_points_of_cancel($lines, array(), array('Reward points taken back: 100'), true), 'its figure is all it tells');
	pg_assert_same(100, pg_credit_points_of_cancel($lines, array(11 => array('screen' => 1)), array('Reward points taken back: 100', 'Reward points taken back: 100 points-lines:11=1'), true), 'beside a note with lines');
	pg_assert_contains('pg_credit_points_of_cancel(', pg_test_function_source('pg_credit_points_order_cancelled'), 'the cancellation counts with it');
}

function test_store_credit_points_screen_noted_reads_order_lines()
{
	pg_assert_same(array(), pg_credit_points_screen_noted(array('Reward points taken back: 40', '', null)), 'no lines noted');
	pg_assert_same(array(101 => 3, 102 => 1), pg_credit_points_screen_noted(array(
		'Reward points taken back: 40 lines:101=1,-1=1',
		'lines:101=2,102=1,-2=1',
	)), 'summed per order line, shipping and surcharge left out');
}

function test_store_credit_points_lines_marker_names_order_lines()
{
	pg_assert_same('points-lines:101=2,102=1', pg_credit_points_lines_marker(array(101 => 2, 102 => '1', 103 => 0, -1 => 1)), 'order lines with a quantity only');
	pg_assert_same('', pg_credit_points_lines_marker(array()), 'none');
	pg_assert_same(array(101 => 2, 102 => 1), pg_credit_points_screen_noted(array('Reward points taken back: 40 ' . pg_credit_points_lines_marker(array(101 => 2, 102 => 1)))), 'read back');
}

function test_store_credit_points_screen_noted_reads_both_markers_once()
{
	pg_assert_same(array(101 => 3), pg_credit_points_screen_noted(array(
		'lines:101=1,-1=1',
		'Reward points taken back: 20 points-lines:101=2',
	)), 'one refund on the order, one on its invoice');
	pg_assert_same(array(101 => 2), pg_credit_points_screen_noted(array('points-lines:101=2 lines:101=2')), 'a note with both counts its line once');
}

function test_store_credit_points_invoiced_line_refund_then_zero_return_takes_once()
{
	$lines = array(array('order_item_id' => 101, 'quantity' => '2'));

	// Invoiced order: the screen refunds line 101 x 2 and notes it, then a
	// return of the same two units is recorded as refunded with 0.
	$note = trim(pg_credit_points_marker(200) . ' ' . pg_credit_points_lines_marker(array(101 => 2)));
	$before = array();
	foreach (pg_credit_points_screen_noted(array($note)) as $id => $quantity) {
		$before[$id]['screen'] = $quantity;
	}

	pg_assert_same(array(), pg_credit_points_units_to_take($lines, $before, array(101 => array('recorded' => 2))), 'the points are taken once');
}

function test_store_credit_points_of_cut_counts_only_what_the_cards_gave()
{
	$plan = pg_credit_points_take_back_plan(30, 100, 10);

	pg_assert_same(70, pg_credit_points_of_cut($plan, $plan['value'], 10), 'the whole value: every point missing from the balance');
	pg_assert_same(35, pg_credit_points_of_cut($plan, 350, 10), 'half the value');
	pg_assert_same(0, pg_credit_points_of_cut($plan, 0, 10), 'the credit was spent: nothing was taken');
	pg_assert_same(0, pg_credit_points_of_cut(pg_credit_points_take_back_plan(30, 100, 0), 0, 0), 'no rate');

	$uneven = pg_credit_points_take_back_plan(0, 7, 3);
	pg_assert_same(7, pg_credit_points_of_cut($uneven, $uneven['value'], 3), 'a value rounded up gives back no more points than were missing');
}

function test_store_credit_points_cancellation_record_round_trip()
{
	$note = pg_credit_points_record_note(120, 7);

	pg_assert_same(array('points' => 120, 'user_id' => 7), pg_credit_points_record_read($note), 'an open record');
	pg_assert_same(null, pg_credit_points_record_read(pg_credit_points_record_note(120, 7, false)), 'a closed record is not open');
	pg_assert_same(null, pg_credit_points_record_read(pg_credit_points_marker(120)), 'a refund by lines is no record');
	pg_assert_same('', pg_credit_points_record_note(0, 7), 'nothing taken, no record');
	pg_assert_same('', pg_credit_points_record_note(120, 0), 'no account, no record');
	pg_assert_same(0, pg_credit_points_marked(array($note, pg_credit_points_record_note(120, 7, false))), 'a record is not counted as a refund by lines');
	pg_assert_same(array(), pg_credit_points_screen_noted(array($note)), 'and names no lines');
}

// A refund whose money turned out to have gone while the order was cancelled
// notes its lines alone: their points went with the cancellation.
function test_store_credit_points_restore_leaves_the_units_refunded_meanwhile()
{
	$lines = store_credit_points_take_back_lines();

	pg_assert_same(55, pg_credit_points_of_restore(55, $lines, array()), 'nothing refunded: all the cancellation took');
	pg_assert_same(35, pg_credit_points_of_restore(55, $lines, array('lines:11=2')), 'two units of ten points refunded meanwhile');
	pg_assert_same(20, pg_credit_points_of_restore(55, $lines, array('lines:11=1', 'lines@5:1=1 points-lines:12=1')), 'two refunds, one of an invoiced order');
	pg_assert_same(5, pg_credit_points_of_restore(25, $lines, array('lines:11=2')), 'a customer who had fewer points left');
	pg_assert_same(0, pg_credit_points_of_restore(15, $lines, array('lines:11=2')), 'never below zero');
	pg_assert_same(55, pg_credit_points_of_restore(55, $lines, array('Reward points taken back: 20 lines:11=2')), 'a refund that took its points itself');
	pg_assert_contains("(id > '", pg_test_function_source('pg_credit_points_order_restored'), 'only refunds after the record');
	pg_assert_same('Reward points given back by the restore: 0 user:7', pg_credit_points_record_note(0, 7, false), 'a record closed with none given');
}

function test_store_credit_points_record_is_wired_to_cancel_and_restore()
{
	$cancelled = pg_test_function_source('pg_credit_points_order_cancelled');

	pg_assert_true(strpos($cancelled, 'pg_credit_points_record_open(') < strpos($cancelled, 'pg_credit_points_take_back('), 'an open record is looked for before anything is taken');
	pg_assert_contains('pg_credit_points_order_restored($cancelled_order);', pg_test_function_source('pg_order_restore_cancelled_locked'), 'the restore gives the points back');
	pg_assert_contains("refund_type NOT IN ('points'", pg_test_function_source('pg_order_has_return'), 'the record is no refund of the order');
}
