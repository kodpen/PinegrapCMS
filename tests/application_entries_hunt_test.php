<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the application review desk's Applications and
 * Decisions tabs (includes/fn/application_ranking.php,
 * includes/fn/application_decisions.php): the shortlist cut judged on the
 * score the screen shows, and a declined place saved together with other
 * decisions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');

function test_application_entries_hunt_cut_off_takes_an_entry_shown_at_the_cut()
{
	// Totals 7.33, 7.66 and 7.50 give a mean of 7.4967, shown and stored as
	// 7.50: a cut-off of 7.5 takes it.
	$entries = array(
		1 => array('category' => '', 'eligible' => 1, 'raw' => pg_application_mean(array(7.33, 7.66, 7.5)), 'corrected' => null),
		2 => array('category' => '', 'eligible' => 1, 'raw' => 7.4949, 'corrected' => null),
		3 => array('category' => '', 'eligible' => 1, 'raw' => 8.0, 'corrected' => null),
	);

	$ranking = pg_application_ranking($entries, 'raw', 'cutoff', 7.5);
	pg_assert_same(array(3, 1, 2), $ranking['']['ranked'], 'the order keeps the finer score');
	pg_assert_same(array(3, 1), $ranking['']['shortlist'], 'an entry shown as 7.50 is at a cut-off of 7.5; one shown as 7.49 is not');
}

function test_application_entries_hunt_top_n_keeps_a_tie_the_screen_shows()
{
	// Both show as 6.50: a top 1 that took one of them would split a tie.
	$entries = array(
		1 => array('category' => 'A', 'eligible' => 1, 'raw' => 6.5033, 'corrected' => null),
		2 => array('category' => 'A', 'eligible' => 1, 'raw' => 6.4967, 'corrected' => null),
		3 => array('category' => 'A', 'eligible' => 1, 'raw' => 6.4, 'corrected' => null),
	);

	$ranking = pg_application_ranking($entries, 'raw', 'top', 1);
	pg_assert_same(array(1, 2, 3), $ranking['A']['ranked']);
	pg_assert_same(array(1, 2), $ranking['A']['shortlist'], 'two entries shown at the same score are both in');
}

function test_application_entries_hunt_declined_is_saved_after_the_waitlist()
{
	// Entry 1 declines its place in the same save that waitlists entry 2:
	// the waitlist call that the decline makes must find entry 2.
	$listed = array(1 => array('decision' => 1), 2 => array('decision' => 0), 3 => array('decision' => 0));
	$posted = array(1 => 'declined', 2 => 'waitlisted', 3 => 'none');
	$shown = array(1 => '1', 2 => '0', 3 => '0');

	pg_assert_same(array(3, 4), array_keys(pg_application_decision_changes($posted, $shown, $listed)), 'a declined place comes last');
	pg_assert_same(array(0, 1, 2), array_keys(pg_application_decision_changes(array(1 => 'rejected', 2 => 'accepted', 3 => 'none'), array(1 => '1', 2 => '0', 3 => '1'), array(1 => array('decision' => 1), 2 => array('decision' => 0), 3 => array('decision' => 1)))));
}
