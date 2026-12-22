<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines a channel gets when the channel itself changes
 * (includes/workspace/channel_state_lines.php): its name or a discussion's
 * title, its topic, its customer and department, the watch switch, its
 * summary and its group. Each is a system line: it rings nobody, is not
 * counted as unread and wakes no agent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A function's source without its comment lines.
function ws_channel_state_lines_test_code($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// The facts of a public channel as ws_channel_state_facts() reads them.
function ws_channel_state_lines_test_facts($facts = array())
{
	return $facts + array('kind' => 'public', 'name' => 'sales', 'topic' => '', 'customer' => array('', 0), 'department_id' => 0, 'watch' => 1);
}

// The facts read from a channel row: an old row is about its contact, the
// watch switch only where the channel has it.
function test_ws_channel_state_facts_reads_the_row()
{
	$facts = ws_channel_state_facts(array('kind' => 'private', 'name' => 'a', 'topic' => 't', 'contact_id' => 4, 'department_id' => '3', 'watch' => '0'));

	pg_assert_same('private', $facts['kind']);
	pg_assert_same(array('contact', 4), $facts['customer'], 'a row from before the kinds is about its contact');
	pg_assert_same(3, $facts['department_id']);
	pg_assert_same(0, $facts['watch']);
	pg_assert_same(null, ws_channel_state_facts(array('kind' => 'thread', 'name' => 'a'))['watch'], 'a discussion has no watch switch');
}

// Nothing changed: no line.
function test_ws_channel_update_line_nothing_changed()
{
	$facts = ws_channel_state_lines_test_facts();

	pg_assert_same('', ws_channel_update_line($facts, $facts, 5, array()));
}

// The name, a discussion's title and the topic.
function test_ws_channel_update_line_name_and_topic()
{
	$before = ws_channel_state_lines_test_facts();

	pg_assert_same('<@user:5> renamed the channel from “sales” to “deals”.', ws_channel_update_line($before, array('name' => 'deals') + $before, 5, array()));
	pg_assert_same('<@user:5> set the topic: Q4 targets', ws_channel_update_line($before, array('topic' => 'Q4 targets') + $before, 5, array()));
	pg_assert_same('<@user:5> cleared the topic.', ws_channel_update_line(array('topic' => 'old') + $before, $before, 5, array()));

	$thread = array('kind' => 'thread', 'watch' => null) + $before;
	pg_assert_same('<@user:5> renamed the discussion from “sales” to “Q4”.', ws_channel_update_line($thread, array('name' => 'Q4') + $thread, 5, array()));
}

// A topic mentions nobody and stays on one line.
function test_ws_channel_update_line_topic_mentions_nobody()
{
	$before = ws_channel_state_lines_test_facts();

	pg_assert_same('<@user:5> set the topic: Hi ＠everyone', ws_channel_update_line($before, array('topic' => "Hi\n<@user:3> @everyone") + $before, 5, array()));
}

// A long topic is written whole, as the channel keeps it: cut, a web address
// in it opened another page and a record's tag read as raw text.
function test_ws_channel_update_line_topic_whole()
{
	$before = ws_channel_state_lines_test_facts();
	$link = str_repeat('Plan ', 12) . 'https://example.com/' . str_repeat('a', 90);
	$tag = str_repeat('a', 112) . ' <#contact:12345>';

	pg_assert_same('<@user:5> set the topic: ' . $link, ws_channel_update_line($before, array('topic' => $link) + $before, 5, array()));
	pg_assert_same('<@user:5> set the topic: ' . $tag, ws_channel_update_line($before, array('topic' => $tag) + $before, 5, array()));
	pg_assert_same(120, mb_strlen(ws_channel_tie_name(str_repeat('b', 200))), 'a name is still cut');
}

// The customer is named by its tag, so each reader sees what they may.
function test_ws_channel_update_line_customer()
{
	$before = ws_channel_state_lines_test_facts();
	$tied = array('customer' => array('contact', 9)) + $before;

	pg_assert_same('<@user:5> tied this channel to <#contact:9>.', ws_channel_update_line($before, $tied, 5, array()));
	pg_assert_same('<@user:5> took this channel\'s tie to <#contact:9> away.', ws_channel_update_line($tied, $before, 5, array()));
	pg_assert_same("<@user:5> took this channel's tie to <#contact:9> away.\n<@user:5> tied this channel to <#erp_account:2>.",
		ws_channel_update_line($tied, array('customer' => array('erp_account', 2)) + $before, 5, array()), 'a changed customer writes both');
}

// The department, by its name; a department gone since writes nothing.
function test_ws_channel_update_line_department()
{
	$before = ws_channel_state_lines_test_facts();
	$names = array(3 => 'Support', 4 => 'Sales');

	pg_assert_same('<@user:5> tied this channel to “Support”.', ws_channel_update_line($before, array('department_id' => 3) + $before, 5, $names));
	pg_assert_same('<@user:5> took this channel\'s tie to “Support” away.', ws_channel_update_line(array('department_id' => 3) + $before, $before, 5, $names));
	pg_assert_same('<@user:5> tied this channel to “Sales”.', ws_channel_update_line(array('department_id' => 8) + $before, array('department_id' => 4) + $before, 5, $names), 'a department gone has no away line');
}

// The watch switch, in the words of its label.
function test_ws_channel_update_line_watch()
{
	$before = ws_channel_state_lines_test_facts();

	pg_assert_same('<@user:5> turned off “Write the events of the records tied to it in the channel”.', ws_channel_update_line($before, array('watch' => 0) + $before, 5, array()));
	pg_assert_same('<@user:5> turned on “Write the events of the records tied to it in the channel”.', ws_channel_update_line(array('watch' => 0) + $before, $before, 5, array()));
	pg_assert_same('', ws_channel_update_line(array('watch' => null) + $before, $before, 5, array()), 'a channel without the switch before');
}

// A save that changes several things writes one line naming them.
function test_ws_channel_update_line_several_in_one()
{
	$before = ws_channel_state_lines_test_facts();
	$line = ws_channel_update_line($before, array('name' => 'deals', 'topic' => 'Q4') + $before, 5, array());

	pg_assert_same("<@user:5> renamed the channel from “sales” to “deals”.\n<@user:5> set the topic: Q4", $line);
}

// The colour and the icon write nothing: they are not among the facts.
function test_ws_channel_state_facts_leave_colour_and_icon_out()
{
	$row = array('kind' => 'public', 'name' => 'a', 'topic' => '', 'color' => 2, 'icon' => 'star');
	$other = array('color' => 5, 'icon' => 'bolt') + $row;

	pg_assert_same('', ws_channel_update_line(ws_channel_state_facts($row), ws_channel_state_facts($other), 5, array()));
}

// The summary line names no words of it.
function test_ws_channel_summary_line()
{
	pg_assert_same('<@user:5> changed the channel\'s summary.', ws_channel_summary_line(5));
}

// The group: into one, from one to another, out of one, the same.
function test_ws_channel_group_line()
{
	pg_assert_same('<@user:5> moved this channel to the group “Sales”.', ws_channel_group_line(5, 0, '', 2, 'Sales'));
	pg_assert_same('<@user:5> moved this channel to the group “Sales”.', ws_channel_group_line(5, 1, 'Ops', 2, 'Sales'));
	pg_assert_same('<@user:5> moved this channel out of the group “Ops”.', ws_channel_group_line(5, 1, 'Ops', 0, ''));
	pg_assert_same('', ws_channel_group_line(5, 2, 'Sales', 2, 'Sales'), 'the same group');
	pg_assert_same('', ws_channel_group_line(5, 0, '', 0, ''), 'out of none');
}

// A public or private channel and a discussion take the lines; an archived
// channel, a direct conversation, a guest's room, a talk with an assistant
// and a mailbox's own room do not.
function test_ws_channel_state_line_due()
{
	foreach (array('public', 'private', 'thread') as $kind) {
		pg_assert_true(ws_channel_state_line_due(array('kind' => $kind, 'archived_at' => 0)), $kind);
	}

	pg_assert_false(ws_channel_state_line_due(array('kind' => 'public', 'archived_at' => 10)), 'archived');

	foreach (array('direct', 'guest', 'assistant', 'mail') as $kind) {
		pg_assert_false(ws_channel_state_line_due(array('kind' => $kind, 'archived_at' => 0)), $kind);
	}

	pg_assert_false(ws_channel_state_line_due(null));
}

// The line is written in the function that makes the change, so the screen
// and the API meet it alike.
function test_ws_channel_state_lines_written_where_the_change_is()
{
	pg_assert_true(strpos(ws_channel_state_lines_test_code('ws_channel_update'), 'ws_channel_state_lines_write(') !== false, 'ws_channel_update');
	pg_assert_true(strpos(ws_channel_state_lines_test_code('ws_thread_rename'), 'ws_channel_state_lines_write(') !== false, 'ws_thread_rename');
	pg_assert_true(strpos(ws_channel_state_lines_test_code('ws_channel_set_summary'), 'ws_channel_summary_line(') !== false, 'ws_channel_set_summary');
	pg_assert_true(strpos(ws_channel_state_lines_test_code('ws_channel_move_group'), 'ws_channel_group_line_write(') !== false, 'ws_channel_move_group');

	$remove = ws_channel_state_lines_test_code('ws_group_remove');

	pg_assert_true(strpos($remove, 'ws_channel_group_line_write(') !== false, 'a group taken away moves its channels, so each says so');
	pg_assert_true(strpos($remove, 'ws_channel_group_line_write(') < strpos($remove, 'ws_group_sync_channel('), 'before the line of who left with its access');
}

// The lines ring nobody, are not counted as unread and wake no agent: they
// go through ws_message_system() alone, which writes a system message.
function test_ws_channel_state_lines_are_quiet_system_lines()
{
	foreach (array('ws_channel_state_lines_write', 'ws_channel_set_summary', 'ws_channel_group_line_write') as $function) {
		$code = ws_channel_state_lines_test_code($function);

		pg_assert_true(strpos($code, 'ws_message_system(') !== false, $function . ' writes a system line');

		foreach (array('ws_message_send(', 'ws_notify(', 'ws_push', 'ws_agent') as $call) {
			pg_assert_true(strpos($code, $call) === false, $function . ' calls no ' . $call);
		}
	}

	$system = ws_channel_state_lines_test_code('ws_message_system');

	foreach (array('ws_message_send(', 'ws_notify(', 'ws_agent', 'ws_push') as $call) {
		pg_assert_true(strpos($system, $call) === false, 'ws_message_system calls no ' . $call);
	}

	pg_assert_true(strpos(ws_channel_state_lines_test_code('ws_channels_for'), "msg.sender_kind <> 'system'") !== false, 'the unread count leaves system lines out');
}
