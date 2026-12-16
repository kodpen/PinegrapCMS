<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines a channel gets when something is tied to it or taken
 * away from it (includes/workspace/channel_tie_lines.php): a mailbox, its
 * room's readers, a workflow table, a GitHub repository, a flow's home, and
 * a guest's link that ran out by itself. Each is a system line: it rings
 * nobody, is not counted as unread and wakes no agent.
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
function ws_channel_tie_lines_test_code($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// The facts of a timed link that ran out inside the stretch.
function ws_channel_tie_lines_test_link($facts = array())
{
	return ws_guest_link_ran_out($facts + array('mode' => 'timed', 'expires_at' => 1500, 'newer' => false, 'ended_at' => 0, 'from' => 1000, 'now' => 2000));
}

// Tied, taken away, moved: the channel it left first, then the one it came to.
function test_ws_channel_tie_plan_names_each_channel_once()
{
	pg_assert_same(array(), ws_channel_tie_plan(0, 0), 'tied to nothing before and after');
	pg_assert_same(array(), ws_channel_tie_plan(7, 7), 'a home kept as it was writes nothing');
	pg_assert_same(array(array('channel_id' => 7, 'way' => 'tied')), ws_channel_tie_plan(0, 7));
	pg_assert_same(array(array('channel_id' => 7, 'way' => 'away')), ws_channel_tie_plan(7, 0));
	pg_assert_same(array(array('channel_id' => 3, 'way' => 'away'), array('channel_id' => 7, 'way' => 'tied')), ws_channel_tie_plan('3', '7'), 'a move writes in both');
	pg_assert_same(array(), ws_channel_tie_plan(-4, 0), 'a negative id is none');
}

// Each kind's pair of sentences names the actor as a mention and the thing.
function test_ws_channel_tie_sentence_words()
{
	pg_assert_same('<@user:5> tied the mailbox info@example.com to this channel.', ws_channel_tie_sentence('mailbox', 'tied', 5, 'info@example.com'));
	pg_assert_same('<@user:5> took the mailbox info@example.com away from this channel.', ws_channel_tie_sentence('mailbox', 'away', 5, 'info@example.com'));
	pg_assert_same('<@user:5> tied the table “Leads” to this channel.', ws_channel_tie_sentence('table', 'tied', 5, 'Leads'));
	pg_assert_same('<@user:5> took the table “Leads” away from this channel.', ws_channel_tie_sentence('table', 'away', 5, 'Leads'));
	pg_assert_same('<@user:5> tied the GitHub repository acme/app to this channel.', ws_channel_tie_sentence('repository', 'tied', 5, 'acme/app'));
	pg_assert_same('<@user:5> took the GitHub repository acme/app away from this channel.', ws_channel_tie_sentence('repository', 'away', 5, 'acme/app'));
	pg_assert_same('<@user:5> tied the flow “Daily digest” to this channel.', ws_channel_tie_sentence('flow', 'tied', 5, 'Daily digest'));
	pg_assert_same('<@user:5> took the flow “Daily digest” away from this channel.', ws_channel_tie_sentence('flow', 'away', 5, 'Daily digest'));
	pg_assert_same('', ws_channel_tie_sentence('canvas', 'tied', 5, 'x'), 'a kind it does not know');
	pg_assert_same('', ws_channel_tie_sentence('flow', 'moved', 5, 'x'), 'a way it does not know');
}

// A name mentions nobody and stays on one line.
function test_ws_channel_tie_name_mentions_nobody()
{
	pg_assert_same('Leads ＠everyone', ws_channel_tie_name("Leads\n<@user:3> @everyone"));
	pg_assert_same(120, mb_strlen(ws_channel_tie_name(str_repeat('a', 300))));
}

// A public or private channel that is not archived takes the line; the
// mailbox's own room, a direct conversation, a guest's room, a talk with an
// assistant and an archived channel do not.
function test_ws_channel_tie_takes_line()
{
	pg_assert_true(ws_channel_tie_takes_line(array('kind' => 'public', 'archived_at' => 0)));
	pg_assert_true(ws_channel_tie_takes_line(array('kind' => 'private', 'archived_at' => 0)));
	pg_assert_false(ws_channel_tie_takes_line(array('kind' => 'public', 'archived_at' => 10)), 'archived');

	foreach (array('mailbox', 'direct', 'guest', 'assistant', 'thread') as $kind) {
		pg_assert_false(ws_channel_tie_takes_line(array('kind' => $kind, 'archived_at' => 0)), $kind);
	}

	pg_assert_false(ws_channel_tie_takes_line(null), 'a channel that is gone');
}

// A room's readers: one line for who came, one for who went.
function test_ws_mail_room_reader_sentences()
{
	pg_assert_same(array(), ws_mail_room_reader_sentences(array(), array()), 'nothing changed');
	pg_assert_same(array('<@user:2>, <@user:3> now read this mailbox.'), ws_mail_room_reader_sentences(array(2, 3, 3), array()));
	pg_assert_same(array('<@user:4> no longer read this mailbox.'), ws_mail_room_reader_sentences(array(), array('4')));
	pg_assert_same(2, count(ws_mail_room_reader_sentences(array(2), array(4))));
}

// Only a timed link that ran out by itself, the guest's last one, of a share
// nobody ended, inside the look's stretch.
function test_ws_guest_link_ran_out()
{
	pg_assert_true(ws_channel_tie_lines_test_link());
	pg_assert_false(ws_channel_tie_lines_test_link(array('mode' => 'once')), 'a one-time link never runs out by time');
	pg_assert_false(ws_channel_tie_lines_test_link(array('newer' => true)), 'a new link took it back');
	pg_assert_false(ws_channel_tie_lines_test_link(array('ended_at' => 1400)), 'Stop sharing or End the conversation took it back');
	pg_assert_false(ws_channel_tie_lines_test_link(array('expires_at' => 1000)), 'the last look told it');
	pg_assert_true(ws_channel_tie_lines_test_link(array('expires_at' => 2000)), 'at the end of the stretch');
	pg_assert_false(ws_channel_tie_lines_test_link(array('expires_at' => 2001)), 'not yet');
}

// The function that makes each change writes its line, so the screen and the
// API write the same one.
function test_ws_channel_tie_lines_written_where_the_change_is_made()
{
	pg_assert_true(strpos(ws_channel_tie_lines_test_code('ws_mail_box_save_write'), "ws_channel_tie_lines('mailbox'") !== false, 'a mailbox saved');
	pg_assert_true(strpos(ws_channel_tie_lines_test_code('ws_mail_box_remove_write'), "ws_channel_tie_lines('mailbox'") !== false, 'a mailbox removed');
	pg_assert_true(strpos(ws_channel_tie_lines_test_code('ws_mail_room_sync'), 'ws_mail_room_reader_lines(') !== false, "a room's readers");
	pg_assert_true(strpos(ws_channel_tie_lines_test_code('ws_wtable_home_set'), "ws_channel_tie_lines('table'") !== false, 'a table moved');
	pg_assert_true(strpos(ws_channel_tie_lines_test_code('ws_github_link_save'), "ws_channel_tie_lines('repository'") !== false, 'a repository linked');
	pg_assert_true(strpos(ws_channel_tie_lines_test_code('ws_github_link_remove'), "ws_channel_tie_lines('repository'") !== false, 'a repository unlinked');
	pg_assert_same(2, substr_count(ws_channel_tie_lines_test_code('ws_flow_save'), "ws_channel_tie_lines('flow'"), "a flow made with a home, and its home changed");
}

// The Workspace's tick and its scheduled job look for links that ran out.
function test_ws_guest_links_ran_out_on_the_tick()
{
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), 'ws_guest_links_ran_out_run();') !== false, 'ws_tick');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_recurring_job.php'), 'ws_guest_links_ran_out_run();') !== false, 'the scheduled job');

	// The stretch is claimed by a guarded update of its mark, so two ticks
	// at once write each line once.
	$run = ws_channel_tie_lines_test_code('ws_guest_links_ran_out_run');
	pg_assert_true(strpos($run, "AND last_run_at = '\" . (int) \$mark . \"'") !== false, 'the guarded claim');
	pg_assert_true(strpos($run, 'mysqli_affected_rows(db::$con) !== 1') !== false, 'a lost claim writes nothing');
}

// The lines ring nobody, are not counted as unread and wake no agent: they
// go through ws_message_system() alone, which writes a system message.
function test_ws_channel_tie_lines_are_quiet_system_lines()
{
	foreach (array('ws_channel_tie_lines', 'ws_mail_room_reader_lines', 'ws_guest_links_ran_out_run') as $function) {
		$code = ws_channel_tie_lines_test_code($function);

		pg_assert_true(strpos($code, 'ws_message_system(') !== false, $function . ' writes a system line');

		foreach (array('ws_message_send(', 'ws_notify(', 'ws_inbox_', 'ws_push', 'ws_agent') as $call) {
			pg_assert_true(strpos($code, $call) === false, $function . ' calls no ' . $call);
		}
	}

	$system = ws_channel_tie_lines_test_code('ws_message_system');
	pg_assert_true(strpos($system, "'system', 0, 'system'") !== false, 'sender_kind system');

	foreach (array('ws_message_send(', 'ws_notify(', 'ws_agent', 'ws_push') as $call) {
		pg_assert_true(strpos($system, $call) === false, 'ws_message_system calls no ' . $call);
	}

	pg_assert_true(strpos(ws_channel_tie_lines_test_code('ws_channels_for'), "msg.sender_kind <> 'system'") !== false, 'the unread count leaves system lines out');
}
