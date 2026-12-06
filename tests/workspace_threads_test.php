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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/threads.php');

// The source of a function.
function ws_threads_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// The reply count under a message counts files sent together once, as the
// unread count beside it and the discussion panel itself do.
function test_ws_threads_reply_count_counts_a_file_group_once()
{
	$source = ws_threads_test_source('ws_thread_present');
	$start = strpos($source, 'COUNT(*) AS total');
	$end = strpos($source, '$closed =');

	pg_assert_true(($start !== false) && ($end !== false) && ($end > $start), 'the reply count query is found');
	pg_assert_true(strpos(substr($source, $start, $end - $start), 'ws_file_group_counted_sql()') !== false, 'the reply count counts a file group by its head');
}

// Join is for staff who take part in the channel: a private channel opened
// only for inspection (ws_audit_open()) is read, not taken part in, so it
// lets nobody into its discussions, where they could read and write.
function test_ws_threads_join_needs_a_part_in_the_channel()
{
	$source = ws_threads_test_source('ws_thread_can_join');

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

	pg_assert_true(strpos($source, "'{var:1} left the discussion'") !== false, 'a person leaving a discussion is told as leaving the discussion');
	pg_assert_true(strpos($source, "['closed_at']") !== false, 'a concluded discussion takes no line');
}
