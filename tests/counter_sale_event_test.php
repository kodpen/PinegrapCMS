<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an event's tickets in Create Order
 * (includes/fn/counter_sale_event.php): a ticket goes on a line that asks for
 * its date, the lines of a date share its places, a full date says why, and
 * the sale holds the dates' locks. The stories run over an in-memory database
 * (tests/helpers/counter_sale_event_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move.php');

function counter_sale_event_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/counter_sale_event_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;
		pg_assert_true(is_array($run), 'the stories run: ' . substr($output, 0, 800));
	}

	return $run;
}

function test_counter_sale_event_asks_for_the_date()
{
	$run = counter_sale_event_test_run();

	pg_assert_same(array('5' => 'Choose the date of this ticket.'), $run['undated'], 'a ticket alone, not the product sold without a date too');
	pg_assert_same(array(), $run['undated while adding'], 'said only as the sale completes');
	pg_assert_same(array(), $run['no event in the row'], 'rows of a call that knows no events are left alone');
}

function test_counter_sale_event_lines_share_the_places()
{
	$run = counter_sale_event_test_run();

	pg_assert_same(array(), $run['fits'], 'six adults and a family of four in ten places');
	pg_assert_same(array('2' => 'This date is full. Choose another one.'), $run['one too many']);
	pg_assert_same(array('1' => 'Tickets left on this date: 10. Lower the quantity or choose another date.'), $run['some']);
	pg_assert_same(array('1' => 'Tickets left on this date: 2. Lower the quantity or choose another date.'), $run['most a date']);
	pg_assert_same(array('1' => 'P can only be reserved together with another ticket for the same date.'), $run['alone']);
	pg_assert_same(array(), $run['alone while adding']);
}

function test_counter_sale_event_only_a_date_that_takes_place()
{
	foreach (counter_sale_event_test_run()['gone'] as $story => $errors) {
		pg_assert_same(array('1' => 'This date can no longer be sold. Choose another one.'), $errors, $story);
	}
}

function test_counter_sale_event_set_and_joined()
{
	$run = counter_sale_event_test_run();

	pg_assert_same(array(true, array(array('2', '5', '1', '3'))), $run['joined'], 'the same ticket on the same date is one line');
	pg_assert_same(array(false, 'Choose the date of this ticket.'), $run['no date for a ticket']);
	pg_assert_same(array(true, array(array('1', '1', '0', '0'))), $run['without a date'], 'a product sold without one too');
	pg_assert_same(array(false, 'This date is full. Choose another one.', array(array('1', '1', '1', '3'), array('2', '10', '1', '4'))), $run['refused'], 'the line keeps the date it had');
	pg_assert_same('Tickets left on this date: 10. Lower the quantity or choose another date.', $run['raised']);
	pg_assert_same('', $run['raised without a date']);
}

function test_counter_sale_event_window_counts_the_cart()
{
	$run = counter_sale_event_test_run();
	$free = array('10 left', true);

	pg_assert_same(array(array($free, array('3 left', true)), array(true, '')), $run['window with room'], 'ten places less a family of four and three adults');
	pg_assert_same(array(array($free, array('Not enough left · 2 left', false)), array(false, 'Tickets left on this date: 2. Lower the quantity or choose another date.')), $run['window without enough'], 'the refusal says how many more fit, not how large the joined line may be');
	pg_assert_same(array(array($free, array('Full', false)), array(false, 'This date is full. Choose another one.')), $run['window of a full date']);
}

function test_counter_sale_event_held_by_a_cart()
{
	$kinds = array(array('product_id' => 1, 'places' => 1), array('product_id' => 2, 'places' => 4), array('product_id' => 3, 'places' => 0));
	$line = function ($product, $quantity, $event, $date) {
		return array('product_id' => (string) $product, 'quantity' => (string) $quantity, 'calendar_event_id' => (string) $event, 'recurrence_number' => (string) $date);
	};
	$lines = array($line(1, 2, 5, 3), $line(2, 1, 5, 3), $line(3, 6, 5, 4), $line(1, 9, 6, 3), $line(8, 9, 5, 3), $line(1, 9, 0, 0));

	pg_assert_same(array(3 => array(6, 2), 4 => array(0, 0)), pg_event_ticket_move_held($lines, 5, $kinds, 1), 'another event, a stranger product and an undated line hold nothing');
	pg_assert_same(array(3 => array(6, 0), 4 => array(0, 6)), pg_event_ticket_move_held($lines, 5, $kinds, 3), 'a piece without a place still counts for its most per date');
	pg_assert_same(array(), pg_event_ticket_move_held(array(), 5, $kinds, 1));
}

function test_counter_sale_event_locks()
{
	$run = counter_sale_event_test_run();

	pg_assert_same(2, $run['locks'][0], 'one lock a date, however many lines');
	pg_assert_same(0, $run['locks'][1], 'all given back');
	pg_assert_same(array(null, 0), $run['busy'], 'one that is not had gives the others back');

	$code = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	$at = array_map(function ($part) use ($code) {
		return strpos($code, $part);
	}, array('$dates_held = pg_counter_event_lock($lines)', '$checked = pg_local_order_check(', 'pg_order_complete_lines($order_id', 'pg_counter_event_unlock($dates_held)'));
	$sorted = $at;
	sort($sorted);

	pg_assert_false(in_array(false, $at, true));
	pg_assert_same($sorted, $at, 'held from the check until the places are taken');
}

function test_counter_sale_event_a_full_date_says_why()
{
	$family = array('places' => 4);

	pg_assert_same('', pg_event_ticket_move_full(1, $family, 4, null));
	pg_assert_same('full', pg_event_ticket_move_full(1, $family, 3, null), 'no room for one family');
	pg_assert_same('few', pg_event_ticket_move_full(2, $family, 7, null));
	pg_assert_same('kind', pg_event_ticket_move_full(1, $family, 40, 0), 'the kind is sold out, the date is not');
	pg_assert_same('full', pg_event_ticket_move_full(1, $family, 0, 0));
	pg_assert_same('few', pg_event_ticket_move_full(3, $family, null, 2));
}
