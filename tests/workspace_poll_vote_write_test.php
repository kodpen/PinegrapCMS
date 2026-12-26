<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of how a vote is written (includes/workspace/poll_vote_write.php):
 * one after the other, on a poll read again, and counted by the closing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_vote_write.php');

function test_ws_poll_vote_lock_is_one_polls()
{
	$name = ws_poll_vote_lock_name('site', 5);
	pg_assert_same($name, ws_poll_vote_lock_name('site', '5'));
	pg_assert_true($name !== ws_poll_vote_lock_name('site', 6), 'another poll does not wait');
	pg_assert_true($name !== ws_poll_vote_lock_name('other', 5), 'nor another site of the same database server');
	pg_assert_true(strlen(ws_poll_vote_lock_name(str_repeat('x', 200), 5)) <= 64, 'a name the server takes');
}

function test_ws_poll_vote_late_reads_the_poll_as_it_is_now()
{
	$open = array('closed_at' => '0', 'closes_at' => '0', 'withdrawn_at' => '0');
	pg_assert_same('', ws_poll_vote_late($open, 1000));
	pg_assert_same('', ws_poll_vote_late(array('closes_at' => '1001') + $open, 1000), 'a second before the closing hour');
	pg_assert_same('closed', ws_poll_vote_late(array('closes_at' => '1000') + $open, 1000), 'at the hour it is closed');
	pg_assert_same('closed', ws_poll_vote_late(array('closed_at' => '900') + $open, 1000));
	pg_assert_same('withdrawn', ws_poll_vote_late(array('withdrawn_at' => '900', 'closed_at' => '900') + $open, 1000));
	pg_assert_same('closed', ws_poll_vote_late(null, 1000), 'a poll that is gone takes none');
}

// A door that writes votes on its own is outside the lock.
function test_ws_poll_votes_have_one_writer()
{
	$writers = array();

	foreach ((array) glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		if (preg_match('/INSERT[^"]*INTO ws_poll_votes/', (string) file_get_contents($file))) {
			$writers[] = basename($file);
		}
	}

	pg_assert_same(array('poll_vote_write.php'), $writers);
}

// The tally has to come after the wait, and the wait after the poll is closed.
function test_ws_poll_close_counts_after_the_vote_being_written()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/interact.php');
	$body = (string) substr($source, (int) strpos($source, 'function ws_poll_close('));
	$closed = strpos($body, 'UPDATE ws_polls SET closed_at');
	$wait = strpos($body, 'ws_poll_votes_wait(');
	$tally = strpos($body, 'ws_poll_result_tally(');
	pg_assert_true($closed !== false && $wait !== false && $tally !== false && $closed < $wait && $wait < $tally);
}
