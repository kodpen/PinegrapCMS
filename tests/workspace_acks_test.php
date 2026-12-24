<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for read receipts (includes/workspace/acks.php): what a take back
 * leaves behind in the inbox and the bell.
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

// The source of one function of a file under pinegrap/.
function workspace_acks_test_function($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// Stop asking for read receipts: the day-old reminders it sent stop asking
// too, in the Workspace inbox and in the bell, so no unread line leads to a
// message without its Read it button.
function test_workspace_ack_take_back_reads_the_reminders()
{
	$request = workspace_acks_test_function('includes/workspace/acks.php', 'ws_ack_request');

	pg_assert_contains('ws_ack_reminders_read(array((int) $message[\'id\']))', $request, 'the take back reads them');

	$request = workspace_acks_test_function('includes/workspace/acks.php', 'ws_ack_reminders_read');

	pg_assert_contains("kind = 'ack_reminder'", $request, 'the reminders of the message are found');
	pg_assert_contains('UPDATE ws_inbox SET read_at', $request, 'and marked read');
	pg_assert_contains('ws_bell_sync_read(', $request, 'in the bell of each reminded person as well');
}

// A conversation that was cleared is kept as it was: the button is refused
// there, so a request under the floor waits for nobody. It is on no list of
// what waits, offers no button and sends no reminder, and the reminders it
// already sent stop asking.
function test_workspace_ack_of_a_cleared_conversation_waits_for_nobody()
{
	$acks = 'includes/workspace/acks.php';
	$waiting = workspace_acks_test_function($acks, 'ws_acks_waiting');

	$join = workspace_acks_test_function('includes/workspace/eras.php', 'ws_live_messages_join_sql');

	pg_assert_contains('" . ws_live_messages_join_sql() . "', $waiting, 'the list leaves out what is under the floor before it is cut to twenty');
	pg_assert_same(false, strpos($waiting, 'era_floor'), 'by the rule every such count shares, none of its own');
	pg_assert_contains('m.id > live.era_floor', $join);
	pg_assert_contains('ws_eras_ready()', $join, 'on a database that has the floor');
	pg_assert_contains('ws_message_in_past($message)', workspace_acks_test_function($acks, 'ws_ack_set_check'), 'the answer is refused for every caller');
	pg_assert_contains('!ws_message_in_past($row)', workspace_acks_test_function($acks, 'ws_acks_map'), 'the message offers no button');

	$run = workspace_acks_test_function($acks, 'ws_acks_run');

	pg_assert_true(strpos($run, 'ws_message_in_past($message)') !== false && strpos($run, 'ws_message_in_past($message)') < strpos($run, 'ws_notify('), 'no reminder is sent');

	$clear = workspace_acks_test_function('includes/workspace/eras.php', 'ws_channel_clear');

	pg_assert_true(strpos($clear, 'ws_acks_freeze(') > strpos($clear, 'ws_channel_floor_forget()'), 'the clear reads the reminders sent before it');
	pg_assert_contains('ws_ack_reminders_read(', workspace_acks_test_function($acks, 'ws_acks_freeze'));
}
