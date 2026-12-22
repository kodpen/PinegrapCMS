<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines a Workspace channel writes when people come and go:
 * joining a public channel, leaving or being removed from any channel, the
 * people a saved department brings in, and the notification a person removed
 * by somebody else gets. A line rings nobody, is not counted as unread and
 * wakes no agent.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');

// The body of one function of a Workspace file.
function workspace_join_leave_lines_test_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	pg_assert_true($start !== false, $name . '() is in ' . $file);

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// People are named by their mentions, one line for them all.
function test_workspace_channel_people_mentions()
{
	pg_assert_same('<@user:3>, <@user:7>', ws_channel_people_mentions(array(3, '7', 0)));
	pg_assert_same('', ws_channel_people_mentions(array()));
}

// Joining a public channel on one's own writes a line.
function test_workspace_channel_join_line()
{
	pg_assert_same('<@user:5> joined the channel', ws_channel_join_line(5));

	$join = workspace_join_leave_lines_test_body('channels.php', 'ws_channel_join');

	pg_assert_contains('ws_message_system($channel[\'id\'], ws_channel_join_line((int) $viewer[\'id\']));', $join);
	pg_assert_true(strpos($join, 'if (!ws_channel_membership(') < strpos($join, 'ws_channel_join_line('), 'only a real join writes it');
	pg_assert_true(strpos($join, 'ws_notify(') === false, 'joining rings nobody');
}

// Leaving writes a line in every kind of channel, a public one too; a
// concluded discussion and an archived channel get none.
function test_workspace_channel_leave_line()
{
	pg_assert_same('<@user:4> left the channel', ws_channel_leave_line(array('kind' => 'public', 'archived_at' => 0), false, 4, 4));
	pg_assert_same('<@user:4> left the channel', ws_channel_leave_line(array('kind' => 'private', 'archived_at' => 0), false, 4, 4));
	pg_assert_same('<@user:4> left the discussion', ws_channel_leave_line(array('kind' => 'thread', 'archived_at' => 0), false, 4, 4));
	pg_assert_same('<@user:9> was removed by <@user:4>', ws_channel_leave_line(array('kind' => 'public', 'archived_at' => 0), false, 4, 9));
	pg_assert_same('<@user:9> was removed by <@user:4>', ws_channel_leave_line(array('kind' => 'private', 'archived_at' => 0), false, 4, 9));
	pg_assert_same('', ws_channel_leave_line(array('kind' => 'thread', 'archived_at' => 0), true, 4, 4), 'a concluded discussion is kept as it was');
	pg_assert_same('', ws_channel_leave_line(array('kind' => 'public', 'archived_at' => 1700000000), false, 4, 4), 'an archived channel says only that');

	$leave = workspace_join_leave_lines_test_body('channels.php', 'ws_channel_leave');

	pg_assert_true(strpos($leave, "!== 'public') && !\$concluded") === false, 'no public channel is left out of the line');
	pg_assert_contains('ws_message_system($channel[\'id\'], $line);', $leave);
}

// The line of people brought in by somebody: a discussion says so in its
// own words, as its leaving line does; "added" alone read as "added to the
// channel" in a discussion (Turkish: "kanala ekledi").
function test_workspace_channel_added_line()
{
	pg_assert_same('<@user:4> added <@user:7>, <@user:9>', ws_channel_added_line(array('kind' => 'public'), 4, array(7, 9)));
	pg_assert_same('<@user:4> added <@user:7>', ws_channel_added_line(array('kind' => 'private'), 4, array(7)));
	pg_assert_same('<@user:4> brought <@user:7>, <@user:9> into the discussion', ws_channel_added_line(array('kind' => 'thread'), 4, array(7, 9)));
	pg_assert_same('', ws_channel_added_line(array('kind' => 'thread'), 4, array()), 'nobody added, no line');

	$add = workspace_join_leave_lines_test_body('channels.php', 'ws_channel_add_members');

	pg_assert_contains('ws_channel_added_line($channel, (int) $viewer[\'id\'], $added)', $add, 'the members\' add writes it');
}

// Somebody removed by another gets the removed notification, in every kind
// of channel; the one who leaves on their own and the actor get none.
function test_workspace_channel_removed_notification()
{
	$leave = workspace_join_leave_lines_test_body('channels.php', 'ws_channel_leave');
	$notify = strpos($leave, "ws_notify(\$user_id, 'removed'");

	pg_assert_true($notify !== false, 'the removed person is told');
	pg_assert_true(strpos($leave, "if (\$user_id !== (int) \$viewer['id']) {") < $notify, 'never the actor');
	pg_assert_true(strpos($leave, 'ws_inbox_reach_lost(') < $notify, 'written after their lines about the channel went out of reach');
}

// The removed line is drawn as invited is, opening the Workspace once the
// channel is out of reach, and it stays while the channel is there.
function test_workspace_channel_removed_line_is_drawn()
{
	pg_assert_true(ws_inbox_kind_outlives_reach('removed'));
	pg_assert_false(ws_inbox_kind_outlives_reach('invited'));
	pg_assert_same(array('title' => 'Ada removed you from a channel', 'place' => '#sales'), ws_bell_title('removed', 'Ada', array('thread' => false, 'name' => '#sales')));
	pg_assert_same('', ws_notice_tool_kinds()['removed'] ?? null, 'the bell alone, as invited');

	$describe = workspace_join_leave_lines_test_body('notify.php', 'ws_inbox_describe');

	pg_assert_contains("case 'removed':", $describe);
	pg_assert_contains("'workspace.php' . ((\$channel && ws_can_read_channel(\$viewer, \$channel))", $describe);

	$visible = workspace_join_leave_lines_test_body('notify.php', 'ws_inbox_row_visible');

	pg_assert_contains('ws_inbox_kind_outlives_reach((string) $row[\'kind\']) ? !$channel', $visible);

	$lost = workspace_join_leave_lines_test_body('notify.php', 'ws_inbox_reach_lost');

	pg_assert_contains("AND kind <> 'removed'", $lost, 'going out of reach does not read it away');
}

// A saved department names the people it brought into its channel in one
// line; nobody brought, no line.
function test_workspace_channel_department_line()
{
	pg_assert_same('The department “Sales” brought <@user:2>, <@user:6> into this channel.', ws_channel_department_line('Sales', array(2, 6)));
	pg_assert_same('', ws_channel_department_line('Sales', array()));

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/team_settings.php');
	$start = strpos($save, 'function ws_settings_department_save(');
	$save = substr($save, $start, strpos($save, "\n}\n", $start) - $start);

	pg_assert_contains('$added = ws_channel_add_members($viewer, $channel, $members, false);', $save);
	pg_assert_contains('ws_channel_department_line($name, $added)', $save, 'only the people really brought in');
	pg_assert_contains('ws_message_system($channel[\'id\'], $line);', $save);
}

// A system line rings nobody and wakes no agent: ws_message_system() writes
// the row and moves the channel, nothing more; and the unread count leaves
// system lines out.
function test_workspace_channel_lines_ring_nobody_count_nothing_wake_no_agent()
{
	$system = workspace_join_leave_lines_test_body('messages.php', 'ws_message_system');

	foreach (array('ws_notify(', 'pg_push_', 'ws_agent', 'ws_event(', 'ws_webhook') as $call) {
		pg_assert_true(strpos($system, $call) === false, 'ws_message_system() calls no ' . $call);
	}

	pg_assert_contains("'system', 0, 'system'", $system);

	$channels = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php');

	pg_assert_contains("msg.deleted_at = 0 AND msg.sender_kind <> 'system'", $channels, 'the unread count leaves system lines out');
}

// The owner going out passes the channel to the member in it longest; with
// nobody left a channel other than a public one is archived; somebody else
// going out changes neither.
function test_workspace_channel_leave_outcome()
{
	$private = array('kind' => 'private', 'owner_user_id' => 4, 'archived_at' => 0);
	$public = array('kind' => 'public', 'owner_user_id' => 4, 'archived_at' => 0);

	pg_assert_same('owner', ws_channel_leave_outcome($private, 4, 7));
	pg_assert_same('owner', ws_channel_leave_outcome($public, 4, 7));
	pg_assert_same('archive', ws_channel_leave_outcome($private, 4, 0));
	pg_assert_same('', ws_channel_leave_outcome($public, 4, 0), 'a public channel keeps its owner as written');
	pg_assert_same('', ws_channel_leave_outcome($private, 9, 7), 'not the owner');
}

// The line after the leave line: the new owner, or the archiving; a
// discussion says its end by its conclude line.
function test_workspace_channel_leave_after_line()
{
	$private = array('kind' => 'private', 'owner_user_id' => 4, 'archived_at' => 0);

	pg_assert_same('<@user:7> is now the owner of this channel.', ws_channel_leave_after_line($private, 'owner', 7));
	pg_assert_same('<@user:7> is now the owner of this discussion.', ws_channel_leave_after_line(array('kind' => 'thread', 'archived_at' => 0), 'owner', 7));
	pg_assert_same('Nobody is left in this channel, so it was archived.', ws_channel_leave_after_line($private, 'archive', 0));
	pg_assert_same('Nobody is left in this channel, so it was archived.', ws_channel_leave_after_line(array('kind' => 'guest', 'archived_at' => 0), 'archive', 0));
	pg_assert_same('', ws_channel_leave_after_line(array('kind' => 'thread', 'archived_at' => 0), 'archive', 0), 'a discussion is concluded instead');
	pg_assert_same('', ws_channel_leave_after_line(array('kind' => 'direct', 'archived_at' => 0), 'owner', 7));
	pg_assert_same('', ws_channel_leave_after_line(array('kind' => 'private', 'archived_at' => 1700000000), 'owner', 7), 'an archived channel says only that');
	pg_assert_same('', ws_channel_leave_after_line($private, '', 0));

	$leave = workspace_join_leave_lines_test_body('channels.php', 'ws_channel_leave');
	$left = strpos($leave, 'ws_message_system($channel[\'id\'], $line);');
	$after = strpos($leave, 'ws_message_system($channel[\'id\'], $after);');

	pg_assert_true(($left !== false) && ($after !== false) && ($left < $after), 'the leave line first, then what followed');
}

// The new owner gets the owner notification, never when they did it
// themselves; it is drawn as invited is.
function test_workspace_channel_owner_notification()
{
	$leave = workspace_join_leave_lines_test_body('channels.php', 'ws_channel_leave');
	$notify = strpos($leave, "ws_notify(\$next, 'owner'");

	pg_assert_true($notify !== false, 'the new owner is told');
	pg_assert_true(strpos($leave, "if ((\$outcome === 'owner') && (\$next !== (int) \$viewer['id'])") < $notify, 'never the actor');

	pg_assert_same(array('title' => 'You are now the owner of a channel', 'place' => '#sales'), ws_bell_title('owner', 'Ada', array('thread' => false, 'name' => '#sales')));
	pg_assert_same('', ws_notice_tool_kinds()['owner'] ?? null, 'the bell alone, as invited');
	pg_assert_false(ws_inbox_kind_outlives_reach('owner'));
	pg_assert_contains("case 'owner':", workspace_join_leave_lines_test_body('notify.php', 'ws_inbox_describe'));
}

// The last person leaving a discussion concludes it with the line a
// person's Conclude writes, with the date it is kept until.
function test_workspace_channel_last_out_of_a_discussion_concludes_with_its_line()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/threads.php');

	pg_assert_same('<@user:4> concluded the discussion. It is kept until ' . date('d.m.Y', 1767225600) . ', then deleted; its decisions and tasks stay in the channel.', ws_thread_conclude_line(4, 1767225600));

	$left = workspace_join_leave_lines_test_body('threads.php', 'ws_thread_conclude_left');

	pg_assert_contains('return ws_thread_conclude($channel, $thread, (int) $user_id', $left);
	pg_assert_contains('ws_thread_conclude_line((int) $user_id, $purge)', $left);
	pg_assert_contains('ws_thread_conclude_line((int) $viewer[\'id\'], $purge)', workspace_join_leave_lines_test_body('threads.php', 'ws_thread_close'));
}
