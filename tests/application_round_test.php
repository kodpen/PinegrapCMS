<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Start round N" on the application review desk
 * (includes/fn/application_ranking.php): only shortlisted entries with no
 * decision or on the waitlist move on; the count on the button and the move
 * read the same set.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_ranking.php');

function test_application_round_each_decision_state()
{
	// 0 none, 1 accepted, 2 rejected, 3 waitlisted, 4 declined.
	pg_assert_same(true, pg_application_moves_on(1, 0), 'an undecided shortlisted entry moves');
	pg_assert_same(false, pg_application_moves_on(1, 1), 'an accepted entry stays');
	pg_assert_same(false, pg_application_moves_on(1, 2), 'a rejected entry stays');
	pg_assert_same(true, pg_application_moves_on(1, 3), 'a waitlisted entry moves');
	pg_assert_same(false, pg_application_moves_on(1, 4), 'a declined entry stays');
	pg_assert_same(true, pg_application_moves_on('1', '3'), 'stored strings read as numbers');

	foreach (array(0, 1, 2, 3, 4) as $decision) {
		pg_assert_same(false, pg_application_moves_on(0, $decision), 'an entry off the shortlist never moves');
	}
}

function test_application_round_count_equals_the_moved_set()
{
	$rows = array(
		array('id' => 11, 'shortlisted' => 1, 'decision' => 0),
		array('id' => 12, 'shortlisted' => 1, 'decision' => 3),
		array('id' => 13, 'shortlisted' => 1, 'decision' => 2),
		array('id' => 14, 'shortlisted' => 1, 'decision' => 1),
		array('id' => 15, 'shortlisted' => 1, 'decision' => 4),
		array('id' => 16, 'shortlisted' => 0, 'decision' => 0),
		array('id' => 17, 'shortlisted' => 0, 'decision' => 2),
	);

	$set = pg_application_round_move_set($rows);
	pg_assert_same(array(11, 12), $set['move'], 'the undecided and the waitlisted entries move');
	pg_assert_same(3, $set['stay'], 'three decided shortlisted entries stay');
	pg_assert_same(2, count($set['move']), 'the count is the moved set');
}

function test_application_round_waitlisted_entry_moves()
{
	$set = pg_application_round_move_set(array(array('id' => 5, 'shortlisted' => 1, 'decision' => 3)));
	pg_assert_same(array(5), $set['move']);
	pg_assert_same(0, $set['stay']);
}

function test_application_round_entries_moved_before_are_untouched()
{
	// The move reads only the current round's rows and updates by id and
	// round, so an entry moved into an earlier next round is never read.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/application_ranking.php');
	pg_assert_contains("WHERE program_id = ? AND round = ? AND id IN (", $source, 'the move keeps to the current round');
	pg_assert_contains("SELECT id, shortlisted, decision FROM application_entries WHERE program_id = ? AND round = ?", $source, 'the set is read from the current round');
	pg_assert_contains("WHERE id = ? AND round = ?", $source, 'the programme round guard stays');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_contains('pg_application_round_move_rows(', $screen, 'the button counts the same set as the move');
}

function test_application_round_left_behind_sentence()
{
	pg_assert_same(null, pg_application_round_stay_text(0), 'nothing said when none stays');
	pg_assert_same(array('string' => '1 decided application stays in this round.'), pg_application_round_stay_text(1));
	pg_assert_same(array('string' => '{var:1} decided applications stay in this round.', 'vars' => array(3)), pg_application_round_stay_text(3));
}
