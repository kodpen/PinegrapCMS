<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the places a ticket took when it was sold
 * (order_items.piece_places): a family ticket that got only some of its
 * places is covered when places come back, a kind changed later moves no sold
 * ticket, and a line without the figure is read as before. The stories run
 * over an in-memory database (tests/helpers/order_piece_places_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_piece_places_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_piece_places_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;
		pg_assert_true(is_array($run), 'the stories run: ' . substr($output, 0, 800));
	}

	return $run;
}

function test_order_piece_places_a_family_short_of_places_is_covered()
{
	pg_assert_same(array(array('4/4', '5/1', '1/4'), array('4/4', '5/1', '4/4'), 1, 1), order_piece_places_test_run()['kept'],
		'three of the four places go to the standing order, one on sale');
}

function test_order_piece_places_a_line_without_the_figure_is_read_as_before()
{
	pg_assert_same(array(array('4/4', '5/1', '1/4'), array('4/-', '5/-', '1/-'), 4, 4), order_piece_places_test_run()['not kept'],
		'one ticket with one place reads as complete and nothing is filled in');
}

function test_order_piece_places_a_kind_changed_later_moves_no_sold_ticket()
{
	pg_assert_same(array(4, 2, 2, array(4, 2)), order_piece_places_test_run()['kind changed'],
		'the door and the lists read the sale, else the kind');
}

function test_order_piece_places_follow_a_moved_ticket()
{
	$run = order_piece_places_test_run();
	pg_assert_same(array('', array('3/3')), $run['moved']);
	pg_assert_same(array('', array('-/-')), $run['moved to no limit']);
}
