<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Workspace discussions (includes/workspace/threads.php): who may
 * join one, and what the bar under its message counts.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/threads.php');

// The source of a function.
function ws_threads_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = pg_test_read_source_lines($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// The reply count under a message counts files sent together once, as the
// unread count beside it and the discussion panel itself do.
function test_ws_threads_reply_count_counts_a_file_group_once()
{
	$source = ws_threads_test_source('ws_threads_counts');

	pg_assert_same(1, preg_match('/\$where = [^;]*ws_file_group_counted_sql\(\);/', $source), 'the condition counts a file group by its head');
	pg_assert_same(2, substr_count($source, 'COUNT(*)'), 'the reply count and the unread count');
	pg_assert_same(2, substr_count($source, 'AND " . $where'), 'both count by that condition');
}

// Join is for staff who take part in the channel: a private channel opened
// only for inspection (ws_audit_open()) is read, not taken part in, so it
// lets nobody into its discussions, where they could read and write.
function test_ws_threads_join_needs_a_part_in_the_channel()
{
	$source = ws_threads_test_source('ws_thread_can_join') . ws_threads_test_source('ws_thread_can_join_from');

	pg_assert_true(strpos($source, 'ws_can_post_channel($viewer, $parent)') !== false, 'joining asks whether the person writes in the channel');
	pg_assert_true(strpos($source, 'ws_can_read_channel($viewer, $parent)') === false, 'reading the channel, which inspection grants, is not enough');
}

// Nothing is written in a discussion of an archived channel
// (ws_can_post_channel()): Stop and Follow again write a line there, so they
// are refused, and the header does not offer them.
function test_ws_threads_follow_change_refused_in_an_archived_channel()
{
	$refusal = ws_threads_test_source('ws_thread_follow_refusal');

	pg_assert_true(strpos($refusal, 'ws_thread_parent_channel($channel)') !== false, 'the refusal reads the channel the discussion is about');
	pg_assert_true(strpos($refusal, "'archived_at'") !== false && strpos($refusal, 'This channel is archived. It can be read but not written in.') !== false, 'an archived channel refuses the change');

	$present = ws_threads_test_source('ws_thread_present');

	pg_assert_true(strpos($present, '$parent_archived') !== false, 'the header knows the channel is archived');
	pg_assert_same(false, ws_thread_follow_state('claude', '', true, true)['can_change'], 'a closed discussion offers no change');
}

// Leaving a discussion says so in the discussion's words, and a concluded
// discussion, kept as it was, takes no line.
function test_ws_threads_leave_line_names_the_discussion()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php');

	$source = ws_threads_test_source('ws_channel_leave');

	pg_assert_same('<@user:4> left the discussion', ws_channel_leave_line(array('kind' => 'thread', 'archived_at' => 0), false, 4, 4), 'a person leaving a discussion is told as leaving the discussion');
	pg_assert_same('', ws_channel_leave_line(array('kind' => 'thread', 'archived_at' => 0), true, 4, 4), 'a concluded discussion takes no line');
	pg_assert_true(strpos($source, "['closed_at']") !== false, 'a concluded discussion takes no line');
}

// A discussion its last person leaves is concluded, whichever door they
// left by: the discussion's own Leave and the channel's member removal
// (DELETE /workspace/channels/{id}/members/{user_id}, which a discussion's
// id reaches too) both go through ws_channel_leave(). Before, only
// ws_thread_leave() concluded it; the other door archived the discussion
// open, so it was never purged.
function test_ws_threads_last_one_out_concludes_by_every_door()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php');

	pg_assert_true(ws_thread_left_concludes(0, 0), 'open, nobody left: concluded');
	pg_assert_same(false, ws_thread_left_concludes(0, 1), 'somebody still in it: it stays open');
	pg_assert_same(false, ws_thread_left_concludes(1700000000, 0), 'concluded already: written once');

	$leave = ws_threads_test_source('ws_channel_leave');

	pg_assert_true(strpos($leave, 'ws_thread_conclude_left(') !== false, 'leaving any discussion concludes it when nobody is left');

	$conclude = ws_threads_test_source('ws_thread_conclude_left');

	pg_assert_true(strpos($conclude, 'ws_thread_left_concludes(') !== false, 'the decision is the pure one');
	pg_assert_true(strpos($conclude, 'ws_thread_conclude($channel, $thread') !== false, 'it concludes as a person\'s Conclude does');

	$write = ws_threads_test_source('ws_thread_conclude');

	pg_assert_true(strpos($write, 'purge_at') !== false && strpos($write, 'closed_at = 0') !== false, 'it sets the purge, once');
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
	$start = strpos($api, 'function ws_api_channel_members_remove(');
	$end = ($start === false) ? false : strpos($api, "\n}\n", $start);

	pg_assert_true(($start !== false) && ($end !== false), 'the API member removal is found');
	pg_assert_true(strpos(substr($api, $start, $end - $start), 'ws_channel_leave(') !== false, 'the API member removal goes through ws_channel_leave()');
}
