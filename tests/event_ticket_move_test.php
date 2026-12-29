<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Move to another date" (includes/fn/event_ticket_move.php and its
 * window): what may move, that places are taken and given back once, what two
 * people at once or a refund do to it, the buyer's message, the door's row.
 * The move itself runs over an in-memory database
 * (tests/helpers/event_ticket_move_run.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move_html.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');

function event_ticket_move_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/event_ticket_move_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;
		pg_assert_true(is_array($run), 'the stories run: ' . substr($output, 0, 800));
	}

	return $run;
}

function event_ticket_move_test_line($overrides = array())
{
	return $overrides + array('order_item_id' => 5, 'order_id' => 2, 'order_number' => 1005, 'status' => 'complete', 'contact_id' => 0, 'product_id' => 1, 'title' => 'Adult',
		'calendar_event_id' => 7, 'recurrence_number' => 3, 'quantity' => 2, 'places_taken' => '2', 'refunded' => 0, 'pieces' => 2, 'used' => 0);
}

function test_event_ticket_move_takes_and_gives_back_once()
{
	$run = event_ticket_move_test_run();

	pg_assert_same(array('', array(array(1, 3)), 0), $run['moved'][0], 'moved, the old date is told of, no lock is left');
	pg_assert_same(array(10, 2), array_slice($run['moved'], 1, 2), 'two places back on the old date, two taken on the new one');
	pg_assert_same(array('2', '6', '2', '1500', '101', '2'), $run['moved'][3], 'the line has its new date, its pieces and its money as before');
	pg_assert_same(array('2-6 1:1 valid', '2-6 1:2 valid'), $run['moved'][4], 'the tickets went with it, their codes unchanged');
	pg_assert_same(array(array('moved', array(), 0), 10, 2), $run['twice'], 'pressed again nothing moves');
}

// The places of the old date go to its orders sold without one before they
// are for sale.
function test_event_ticket_move_gives_its_places_to_orders_sold_without_one()
{
	$run = event_ticket_move_test_run();

	pg_assert_same(array('', array(), 0), $run['covers'][0], 'both places went to orders, so nobody waiting is told');
	pg_assert_same(0, $run['covers'][1]);
	pg_assert_same(array('1:2', '2:0', '3:-', '4:1', '5:1', '6:0', '7:1', '9:2'), $run['covers'][2],
		'a cancelled order, one not recorded, a basket and another date get none');
	pg_assert_same(array(array('place_covered', 5, 1, '1001'), array('place_passed', 1, 1, '1005'), array('place_covered', 4, 1, '1001'), array('place_passed', 1, 1, '1004')), $run['covers'][3],
		'the oldest order first, by its date and not by its number');
	pg_assert_same(array('', array(array(2, 6)), 0), $run['nobody left to cover'][0]);
	pg_assert_same(array(), $run['nobody left to cover'][2]);
}

function test_event_ticket_move_only_tried_keeps_nothing()
{
	$tried = event_ticket_move_test_run()['tried'];

	pg_assert_same(array('', 8, null, '1', 0, 'date'), array($tried[0], $tried[1], $tried[2], (string) $tried[3], $tried[4], $tried[5]));
}

function test_event_ticket_move_counts_places_not_pieces()
{
	$run = event_ticket_move_test_run();

	pg_assert_same(array(array('', array(array(1, 3)), 0), 10, 1, 3), $run['family'], 'four places back, three taken where a family takes three');
	pg_assert_same(array(array('full', array(), 0), 6, 1), $run['full'], 'one place left is not enough for a family');
	pg_assert_same(array(array('full', array(), 0), 2), $run['most a date'], 'the most of its kind per date counts');
	pg_assert_same(array(array('', array(array(1, 3)), 0), 10, null, null), $run['no limit'], 'an event without a limit keeps no places');
}

// Seven divers on a boat with nine places of which divers may have six more:
// "Not enough left · 9 left" sent staff looking for the fault.
function test_event_ticket_move_names_the_pieces_a_date_still_sells()
{
	pg_assert_same(6, pg_event_ticket_move_pieces_left(array('places' => 1), 9, 6), 'the most per date');
	pg_assert_same(2, pg_event_ticket_move_pieces_left(array('places' => 4), 9, 6), 'two families of four on nine places');
	pg_assert_same(9, pg_event_ticket_move_pieces_left(array('places' => 1), 9, null));
	pg_assert_same(6, pg_event_ticket_move_pieces_left(array('places' => 0), 9, 6), 'a kind without a place');
	pg_assert_same(null, pg_event_ticket_move_pieces_left(array('places' => 1), null, null), 'no limit');
	pg_assert_contains("\$date['pieces']", pg_test_function_source('pg_event_ticket_move_dates_html'), 'said beside Not enough left');
}

function test_event_ticket_move_waits_for_the_others()
{
	$run = event_ticket_move_test_run();

	pg_assert_same(array(array('full', array(), 0), 6, 1), $run['last place'], 'who gets the lock second reads what the first left');
	pg_assert_same(array(array('order', array(), 0), 9, null), $run['cancelled meanwhile'], 'an order cancelled meanwhile stays where it is');
	pg_assert_same('busy', $run['busy'][0], 'without the lock nothing is written');
}

function test_event_ticket_move_only_to_a_date_it_may_have()
{
	$run = event_ticket_move_test_run();

	foreach (array('removed date', 'past the series', 'not sold there', 'not published', 'one date of a series', 'same') as $story) {
		pg_assert_same(array('date', 9), $run[$story], $story);
	}

	pg_assert_same(array(array('', array(array(1, 3)), 0), 10, 9), $run['series'], 'a series that shares its places is one choice');
	pg_assert_same(array('denied', 'date'), $run['no right'], 'the right to both events is asked');
	pg_assert_same(array(array('2-0 4', '1-1 10', '1-2 10', '2-2 4', '2-3 4', '1-4 10', '2-4 4', '2-5 4', '1-6 10'), true), $run['dates'][0], 'over, full, removed and its own date are left out');
	pg_assert_same(array(array('1-19 10', '2-19 4', '1-20 10', '2-20 4'), false), $run['dates'][1], 'from a later day');
}

function test_event_ticket_move_leaves_what_was_used_or_refunded()
{
	$run = event_ticket_move_test_run();

	pg_assert_same(array('used', 8), $run['used']);
	pg_assert_same('used', $run['series entered'], 'a series ticket entered on one date');
	pg_assert_same(array(array('', array(array(1, 3)), 0), 10, 8, 8, array('valid', 'valid', 'void')), $run['refunded'], 'the refunded piece takes no place, as the recount says too');

	pg_assert_same('', pg_event_ticket_move_refusal(event_ticket_move_test_line()));
	pg_assert_same('missing', pg_event_ticket_move_refusal(null));
	pg_assert_same('order', pg_event_ticket_move_refusal(event_ticket_move_test_line(array('status' => 'cancelled'))));
	pg_assert_same('order', pg_event_ticket_move_refusal(event_ticket_move_test_line(array('status' => 'incomplete'))));
	pg_assert_same('returned', pg_event_ticket_move_refusal(event_ticket_move_test_line(array('pieces' => 0))));
	pg_assert_same('used', pg_event_ticket_move_refusal(event_ticket_move_test_line(array('used' => 1))));
}

// A product taken off the event after the sale still moves within it, with
// the places it was sold with.
function test_event_ticket_move_kind_of_the_new_date()
{
	$kinds = array(array('product_id' => 2, 'places' => 4, 'max_per_date' => 0, 'sold' => true));

	pg_assert_same(4, pg_event_ticket_move_kind(event_ticket_move_test_line(array('product_id' => 2)), 9, $kinds)['places']);
	pg_assert_same(null, pg_event_ticket_move_kind(event_ticket_move_test_line(), 9, $kinds), 'another event has to sell it');
	pg_assert_same(3, pg_event_ticket_move_kind(event_ticket_move_test_line(array('places_taken' => '6')), 7, $kinds)['places']);
}

function test_event_ticket_move_reads_what_is_posted()
{
	pg_assert_same(array(7, 3), pg_event_ticket_move_date('7-3'));

	foreach (array('', '0-1', '7', '7-', '7-3-1', "7-3\n", '7--1', null, array('7-3')) as $wrong) {
		pg_assert_same(null, pg_event_ticket_move_date($wrong));
	}

	pg_assert_same('2030-05-01', pg_event_ticket_move_from('2030-05-01', '2030-03-01'));

	foreach (array('2030-02-01', '2030-13-01', '2030-02-30', '', null, array('2030-05-01')) as $wrong) {
		pg_assert_same('2030-03-01', pg_event_ticket_move_from($wrong, '2030-03-01'));
	}
}

// The buyer reads the old and the new day, and both names where the ticket
// went to another event.
function test_event_ticket_move_message()
{
	$side = function ($name, $day) {
		$start = strtotime($day);

		return array('name' => $name, 'place' => 'Hall', 'all_day' => false, 'show_start' => true, 'show_end' => false, 'shared' => false, 'windows' => array(3 => array($start, $start + 1800)));
	};
	$before = $side('Entry 10:00', '2030-03-04 10:00:00');
	$after = $side('Entry <14:00>', '2030-03-09 14:00:00');
	$change = pg_event_ticket_move_change($before, 3, $after, 3);
	$mail = pg_calendar_event_notice_mail($before['name'], array($change), $before, $after, array(), 'https://example.com/', 'j/n/Y', 'H:i');

	pg_assert_same(false, $change['whole']);

	foreach (array('4/3/2030 10:00', '9/3/2030 14:00', 'Entry 10:00', 'Entry &lt;14:00&gt;') as $text) {
		pg_assert_contains($text, $mail['body']);
	}

	$deleted = array('name' => '', 'windows' => array()) + $before;
	pg_assert_same(array(), pg_event_ticket_move_change($deleted, 3, $after, 3)['was'], 'a deleted event has no old day');
	pg_assert_same(lang('This event date is no longer on the calendar.'), pg_event_ticket_move_when($deleted, 3));
}

function test_event_ticket_move_a_date_put_back_forgets_who_moved()
{
	$rows = array(array('id' => 1, 'recurrence_number' => '3'), array('id' => 2, 'recurrence_number' => '9'));

	pg_assert_same(array(1), array_column(pg_calendar_event_back_stayed($rows, 3, false), 'id'));
	pg_assert_same(array(1, 2), array_column(pg_calendar_event_back_stayed($rows, 4, true), 'id'), 'shared places are held on date 0');
}

function test_event_ticket_move_is_offered_at_the_door()
{
	$ticket = array('id' => 1, 'order_item_id' => 5, 'unit' => 1, 'state' => 'valid', 'calendar_event_id' => 7, 'places' => 2, 'came' => 0);

	pg_assert_true(pg_check_in_row_out($ticket)['move']);
	pg_assert_false(pg_check_in_row_out(array('came' => 1) + $ticket)['move'], 'another guest of the reservation came');
	pg_assert_false(pg_check_in_row_out(array('state' => 'used', 'came' => 1) + $ticket)['move']);
	pg_assert_false(pg_check_in_row_out(array('state' => 'void') + $ticket)['move']);
	pg_assert_false(pg_check_in_row_out(array('calendar_event_id' => 0) + $ticket)['move'], 'a product\'s ticket has no date');
}

// The order of the checks: who is not signed in, a forged post, and whoever
// may not check in the event learn nothing of the order.
function test_event_ticket_move_endpoint_asks_first()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/move_event_ticket.php');
	$at = array_map(function ($part) use ($source) {
		return strpos($source, $part);
	}, array('USER_LOGGED_IN', '$user = validate_user();', 'hash_equals(', 'pg_check_in_allowed(', 'pg_event_ticket_move(', 'pg_event_ticket_move_pick_html('));
	$sorted = $at;
	sort($sorted);

	pg_assert_false(in_array(false, $at, true));
	pg_assert_same($sorted, $at);
}
