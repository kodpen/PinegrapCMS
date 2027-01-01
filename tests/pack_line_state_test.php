<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what packers are told of a line (includes/fn/pack_line_state.php):
 * a pre-order not out yet, back-ordered pieces that have not come in, and a
 * subscription's first box nothing was paid for, on the pick wave, the pick
 * list, Pack, the packing slip and View Order. No database is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');

// A line's state on 26 December 2026; ordered on the 24th.
function pack_line_state_test_of(array $row, array $units = array())
{
	$row += array('item_id' => 5, 'product_id' => 7, 'catalog_id' => 7, 'quantity' => 1, 'each' => 1, 'stock_taken' => null, 'stock_tracked' => 1, 'preorder_waits' => 0,
		'preorder_day' => null, 'packed' => 0, 'price' => 2500, 'recurring_payment_period' => '', 'recurring_start_date' => '0000-00-00',
		'order_date' => mktime(12, 0, 0, 12, 24, 2026), 'subscribed' => 0, 'charged' => 0);

	return pg_pack_line_state($row, $units + array('to_send' => $row['quantity'], 'sent' => 0, 'refunded' => 0), '2026-12-26') + array('location_id' => 0);
}

function pack_line_state_test_line($quantity, $scanned = 0, $product_id = 7)
{
	return array('product_id' => $product_id, 'quantity' => $quantity, 'scanned' => $scanned, 'items' => array(5));
}

function test_pack_line_state_pre_order()
{
	$line = array('quantity' => 3, 'preorder_waits' => 1, 'preorder_day' => '2027-04-10', 'preorder_ships' => '1');
	$state = pack_line_state_test_of($line + array('stock_taken' => 0));
	pg_assert_same(array(3, '2027-04-10'), array($state['waits'], $state['preorder']), 'none of it is out, with its day');
	pg_assert_same(3, pack_line_state_test_of($line + array('stock_taken' => 0, 'stock_tracked' => 0))['waits'], 'a product whose stock is not counted waits whole');
	pg_assert_same(2, pack_line_state_test_of($line + array('stock_taken' => 1))['waits'], 'one came early');
	pg_assert_same(0, pack_line_state_test_of($line, array('to_send' => 0, 'refunded' => 3))['waits'], 'refunded');
	pg_assert_contains(pg_preorder_date_text('2027-04-10'), pg_pack_state_texts(pg_pack_states_sum(array($state)))['waits'], 'the day is said');
}

function test_pack_line_state_back_order()
{
	$jar = array('quantity' => 60, 'stock_taken' => 36);
	$state = pack_line_state_test_of($jar);
	pg_assert_same(array(24, ''), array($state['waits'], $state['preorder']), '36 of 60 are here');
	pg_assert_same(24, pack_line_state_test_of($jar, array('to_send' => 24, 'sent' => 36))['waits'], 'the 36 were sent');
	pg_assert_same(0, pack_line_state_test_of($jar + array('packed' => 1))['waits'], 'a checked box holds them all');
	pg_assert_same(0, pack_line_state_test_of(array('stock_tracked' => 0) + $jar)['waits'], 'stock not counted');
	pg_assert_same(0, pack_line_state_test_of(array('quantity' => 60))['waits'], 'nothing recorded');
	pg_assert_same(4, pack_line_state_test_of(array('quantity' => 2, 'each' => 3, 'stock_taken' => 2))['waits'], 'a component, three a set');
}

function test_pack_line_state_trial_box()
{
	$box = array('recurring_payment_period' => 'Monthly', 'recurring_start_date' => '2027-01-24', 'stock_tracked' => 0);
	pg_assert_same(1, pack_line_state_test_of($box)['trial'], 'charged a month later');
	pg_assert_same(0, pack_line_state_test_of(array('recurring_start_date' => '2026-12-24') + $box)['trial'], 'paid with the order');
	pg_assert_same(0, pack_line_state_test_of(array('recurring_payment_period' => '') + $box)['trial'], 'not a subscription');
	pg_assert_same(0, pack_line_state_test_of(array('price' => 0) + $box)['trial'], 'nothing will be charged');

	$past = array('recurring_start_date' => '2026-12-25') + $box;
	pg_assert_same(1, pack_line_state_test_of($past + array('subscribed' => 1))['trial'], 'the first charge was refused: still not paid');
	pg_assert_same(0, pack_line_state_test_of($past + array('subscribed' => 1, 'charged' => 1))['trial'], 'the first charge was made');
	pg_assert_same(0, pack_line_state_test_of($past)['trial'], 'the payment service keeps the plan: its day has come');
}

function test_pack_line_state_on_a_pack()
{
	$state = pack_line_state_test_of(array('quantity' => 60, 'stock_taken' => 36));
	$line = pg_pack_lines_with_states(array(pack_line_state_test_line(60)), array($state))[0];
	pg_assert_same(array(36, 24, 60), array($line['here'], $line['state']['waits'], $line['quantity']), 'Pack asks for 36; the pack still wants 60');
	pg_assert_same(PG_PACK_OPEN, pg_pack_state(array(array('scanned' => 36) + $line))['status'], 'what closes a pack did not change');

	$line = pg_pack_lines_with_states(array(pack_line_state_test_line(60, 40)), array($state))[0];
	pg_assert_same(array(40, 20), array($line['here'], $line['state']['waits']), 'units scanned beyond them had come in');

	$line = pg_pack_lines_with_states(array(pack_line_state_test_line(60)), array())[0];
	pg_assert_same(array(60, array()), array($line['here'], pg_pack_state_texts($line['state'])), 'nothing to tell');

	$gone = array('gone' => true) + $state;
	pg_assert_same(24, pg_pack_lines_with_states(array(pack_line_state_test_line(60, 0, 0)), array($gone))[0]['state']['waits'], 'a deleted product is known by its order line');
}

function test_pack_line_state_on_a_pick_list()
{
	$states = array(pack_line_state_test_of(array('quantity' => 60, 'stock_taken' => 36)), pack_line_state_test_of(array('quantity' => 5, 'stock_taken' => 5)), array('location_id' => 9) + pack_line_state_test_of(array('stock_taken' => 0)));
	$line = pg_pack_lines_with_states(array(array('product_id' => 7, 'location_id' => 0, 'units' => 65)), $states)[0];
	pg_assert_same(array(41, 24), array($line['here'], $line['state']['waits']), 'over its addresses, at its own location');
}

function test_pack_line_state_words_of_a_pack()
{
	$state = pack_line_state_test_of(array('quantity' => 60, 'stock_taken' => 36));
	$here = function ($scanned) use ($state) {
		return pg_pack_here(pg_pack_lines_with_states(array(pack_line_state_test_line(60, $scanned)), array($state)));
	};
	pg_assert_same(array(36, 24), array($here(0)['here'], $here(0)['waits']), 'the head counts what is here');
	pg_assert_true($here(0)['text'] !== $here(36)['text'], 'once it is in the box the screen says how to go on');
	pg_assert_same('', $here(60)['text'], 'all of it came after all');
}

function test_pack_line_state_on_the_slip()
{
	$state = pack_line_state_test_of(array('quantity' => 60, 'stock_taken' => 36));
	$say = function ($scanned) use ($state) {
		return pg_pack_slip_states(array($state), pg_pack_lines_with_states(array(pack_line_state_test_line(60, $scanned)), array($state)))[5][0];
	};
	pg_assert_contains('24', $say(0), 'the units not in the parcel');
	pg_assert_same('', $say(60), 'none when all were scanned');

	$box = pack_line_state_test_of(array('recurring_payment_period' => 'Monthly', 'recurring_start_date' => '2027-01-24', 'stock_tracked' => 0));
	pg_assert_same('', pg_pack_slip_states(array($box), pg_pack_lines_with_states(array(pack_line_state_test_line(1)), array($box)))[5][0], 'the buyer\'s paper says nothing of the trial');
}

function test_pack_line_state_every_screen_asks_it()
{
	foreach (array('pick_wave.php', 'print_pick_list.php', 'includes/api/resources/pick_waves.php') as $file) {
		pg_assert_contains('pg_pick_wave_now(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	pg_assert_contains('pg_pack_line_states(', pg_test_function_source('pg_pick_wave_lines_here'));

	pg_assert_contains('pg_pack_line_states(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/pack.php'), 'pack.php');
	pg_assert_contains('pg_pack_slip_read(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/print_packing_slip.php'), 'print_packing_slip.php');
	pg_assert_contains('pg_pack_line_states(', pg_test_function_source('pg_pack_slip_read'));

	pg_assert_contains('pg_pack_order_view_states(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php'), 'view_order.php');
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php'), 'pack_line_state') !== false, 'not a file every page loads');
}
