<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the event places of a cancelled and restored order: a restore
 * takes what the cancel gave back, whether or not the order has tickets, and
 * a date never has more places left than its event. The cancel and the
 * restore run over an in-memory database
 * (tests/helpers/event_places_restore_run.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/reservation_spots.php');

function event_places_restore_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/event_places_restore_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;
		pg_assert_true(is_array($run), 'the stories run: ' . substr($output, 0, 800));
	}

	return $run;
}

// Tickets on (1) or off (0) at the sale, the cancel and the restore; the
// places left after the sale and after two rounds, what the line holds, and
// the notes left behind.
function test_event_places_restore_every_switch_twice()
{
	$round = array(8, 10, 8, 10, 8);
	$kept = array(8, 8, 8, 8, 8);
	$given = array(8, 10, 10, 10, 10);

	pg_assert_same(array(
		'111' => array($round, 2, 0),
		'110' => array($given, 0, 0),
		'101' => array($kept, 2, 0),
		'100' => array($kept, 2, 0),
		'011' => array($round, 2, 0),
		'010' => array($given, 0, 0),
		'001' => array($kept, 2, 0),
		'000' => array($kept, 2, 0),
	), event_places_restore_test_run()['switches'], 'a restore takes what the cancel gave');
}

function test_event_places_restore_part_refund_and_kinds()
{
	$run = event_places_restore_test_run();
	pg_assert_same(array(8, 10, 8, 10, 8, 3), $run['refund'], 'the refunded place is not taken again');
	pg_assert_same(array(2, 10, 2, 8), $run['family'], 'a piece of four places');
	pg_assert_same(array(10, 0, 1), $run['taken meanwhile'], 'no more than is left');
}

function test_event_places_restore_order_cancelled_without_a_note()
{
	$run = event_places_restore_test_run();
	pg_assert_same(array(9, 7), $run['older gave'], 'the places beyond the standing orders are taken');
	pg_assert_same(array(7, 7), $run['older kept'], 'a cancel that kept them leaves none beyond');
	pg_assert_same(array(10, 8), $run['older ticket'], 'the tickets say it');
}

function test_event_places_restore_never_above_the_event()
{
	$run = event_places_restore_test_run();
	pg_assert_same(array(10, array(array(1, 3)), array(array(1, 3, 2, '1001', 9, 10)), 8), $run['above'], 'stops at ten, is logged, and the restore takes both');
	pg_assert_same(array(10, array()), $run['full'], 'nothing came on sale: nobody is mailed');
	pg_assert_same(15, $run['typed higher'], 'a number typed on the event stays');
	pg_assert_same(array(10, array(array(1, 3)), array()), $run['quiet'], 'a right count is not logged');
}

// The question before a restore reads what the restore reads.
function test_event_places_restore_question_figures()
{
	$run = event_places_restore_test_run();
	pg_assert_same(array(array(array(4, 1)), array(array(4, 4))), $run['question'], 'a family ticket with one place free, and with four');
	pg_assert_same(array(array(1, 3, 6, 3), array(1, 4, 2, 10)), $run['question dates'], 'a date a row, its lines summed');
	pg_assert_same(array(array(4, 2)), $run['question rows'], 'several rows of a date');
	pg_assert_same(array(array(), array()), $run['question none'], 'no place is taken: none is named');
	pg_assert_same(array(), $run['question wrong'], 'every restore above took what the question said');
}

function test_event_places_restore_given()
{
	pg_assert_same(2, pg_reservation_spots_given(4, 2, 10), 'room');
	pg_assert_same(1, pg_reservation_spots_given(9, 2, 10), 'part');
	pg_assert_same(0, pg_reservation_spots_given(12, 2, 10), 'above already');
	pg_assert_same(2, pg_reservation_spots_given(12, 2, 0), 'no bound');
}

function test_event_places_restore_deleted_order_drops_its_note()
{
	pg_assert_contains('pg_order_event_places_back_forget((int) $order[\'id\']);', pg_test_read_source(PG_FUNCTIONS_DIR . '/delete_order.php'), 'the note goes with the order');
}
