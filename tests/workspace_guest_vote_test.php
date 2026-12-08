<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a guest's vote on the guest page (ws_guest_vote() in
 * includes/workspace/guests.php): the choice goes through the same pure rule
 * as a person's vote (ws_poll_vote_choice()), so a vote for an option staff
 * have left out is refused and never takes the guest's earlier vote back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in this file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');

/**
 * The source of one function, from its first line to its last.
 */
function ws_guest_vote_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

function test_ws_guest_vote_chooses_through_the_persons_rule()
{
	$source = ws_guest_vote_test_source('ws_guest_vote');

	pg_assert_contains('ws_poll_vote_choice(', $source);
	// Dropping the options that are gone leaves an empty choice, which
	// deletes the guest's earlier vote.
	pg_assert_true(strpos($source, 'array_intersect') === false, 'the gone options are not silently dropped');
}

function test_ws_guest_vote_refuses_an_option_left_out_before_writing()
{
	$source = ws_guest_vote_test_source('ws_guest_vote');
	$refusal = strpos($source, "lang('That option is no longer in the poll.')");
	$delete = strpos($source, 'DELETE FROM ws_poll_votes');

	pg_assert_true($refusal !== false, 'the refusal names the option that is gone');
	pg_assert_true(($delete !== false) && ($refusal < $delete), 'refused before the earlier vote is deleted');
}
