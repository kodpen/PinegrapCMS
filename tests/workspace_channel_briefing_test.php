<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel greeting and "while you were away"
 * (includes/workspace/briefing.php): what the catch-up line and the recap
 * count, who a count of messages names, and the handed-over tasks the
 * dashboard greeting weighs. The functions read for their source here are
 * not run: they read the database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The module files hold functions and constants only; loading them runs nothing.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');

// The source of one function, from its declaration to its closing brace.
function workspace_briefing_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file((string) $reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// A member who joined a few days ago and has not written yet still reads
// messages that came after joining (the join sets the read mark to the
// channel's newest message): the catch-up line counts them and the summary is
// offered. Only somebody with no read mark at all has nothing counted.
function test_workspace_channel_briefing_counts_a_new_members_unread()
{
	$source = workspace_briefing_test_source('ws_channel_briefing');

	pg_assert_contains("'messages'      => \$new_count,", $source, 'the catch-up line counts the unread of every member');
	pg_assert_contains('$recap = $membership ? ws_recap_channel(', $source, 'the recap, and with it the summary, for every member');
	pg_assert_false(strpos($source, "\$first_visit ? 0 : \$new_count") !== false, 'a member in the channel for under a week is not silenced');
}

// Files sent together are one message: the recap counts a group by its head,
// as the sidebar, the catch-up line and the greeting do, so the morning
// e-mail does not say "5 new messages" for five photos sent at once and the
// summary is not offered for one message.
function test_workspace_recap_counts_a_file_group_once()
{
	pg_assert_contains('ws_file_group_counted_sql()', workspace_briefing_test_source('ws_recap_channel'), 'the recap counts a group of files once');
}

// "Most from Ayşe" is said only when Ayşe wrote more than half of the
// messages counted: agents', applications' and e-mails' messages are in the
// count and never named, and three writers of nearly the same share have no
// "most". Pure.
function test_workspace_recap_most_from_names_only_a_majority()
{
	pg_assert_same(4, ws_recap_most_from(array(4 => 1), 1), 'the one message, from a person');
	pg_assert_same(4, ws_recap_most_from(array(4 => 3, 9 => 1), 4), 'three of four');
	pg_assert_same(0, ws_recap_most_from(array(4 => 2), 12), 'two of twelve, the other ten from an agent');
	pg_assert_same(0, ws_recap_most_from(array(4 => 4, 9 => 3, 6 => 3), 10), 'four of ten is not most');
	pg_assert_same(0, ws_recap_most_from(array(4 => 2, 9 => 2), 4), 'half is not most');
	pg_assert_same(0, ws_recap_most_from(array(), 5), 'nobody named');
}

// The greeting and the recap both name the writer through it.
function test_workspace_recap_most_from_is_used_by_the_greeting_and_the_recap()
{
	pg_assert_contains('ws_recap_most_from($new_by, $new_count)', workspace_briefing_test_source('ws_channel_briefing'), 'the greeting');
	pg_assert_contains('ws_recap_most_from(', workspace_briefing_test_source('ws_recap_channel'), 'the recap');
}

// The tasks handed to a person and not opened yet are the open ones, as the
// morning e-mail counts them (ws_recap_person()): a task finished before its
// assignee saw the notice neither keeps "Your task list is clear." off the
// dashboard greeting nor hides an older handed-over task that is still open.
function test_workspace_dashboard_signals_count_only_open_handed_over_tasks()
{
	$source = workspace_briefing_test_source('ws_dashboard_signals');

	pg_assert_false(strpos($source, "SELECT COUNT(*) FROM ws_inbox\n        WHERE user_id = '\" . \$me . \"' AND kind = 'assigned'") !== false, 'the count is not of every unread line');
	pg_assert_same(2, substr_count($source, "ws_task_news_from_sql(\$me)"), 'the count and the newest task are read by one condition');
	pg_assert_true(strpos(workspace_briefing_test_source('ws_task_news_from_sql'), "INNER JOIN ws_tasks t ON t.id = i.task_id AND t.status IN ('todo', 'doing', 'waiting')") !== false, 'which reads open tasks only');
}
