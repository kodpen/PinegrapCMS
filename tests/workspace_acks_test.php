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
	pg_assert_contains("' > live.era_floor'", $join);
	pg_assert_contains('ws_eras_ready()', $join, 'on a database that has the floor');
	pg_assert_contains('ws_message_in_past($message)', workspace_acks_test_function($acks, 'ws_ack_set_check'), 'the answer is refused for every caller');
	pg_assert_contains('!ws_message_in_past($row)', workspace_acks_test_function($acks, 'ws_acks_map'), 'the message offers no button');

	$run = workspace_acks_test_function($acks, 'ws_acks_run');

	pg_assert_true(strpos($run, 'ws_message_in_past($message)') !== false && strpos($run, 'ws_message_in_past($message)') < strpos($run, 'ws_notify('), 'no reminder is sent');

	$clear = workspace_acks_test_function('includes/workspace/eras.php', 'ws_channel_clear');

	pg_assert_true(strpos($clear, 'ws_acks_freeze(') > strpos($clear, 'ws_channel_floor_forget()'), 'the clear reads the reminders sent before it');
	pg_assert_contains('ws_ack_reminders_read(', workspace_acks_test_function($acks, 'ws_acks_freeze'));
}

// Loads the functions once: acks.php only defines.
function workspace_acks_test_load()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/acks.php');
}

// A receipt given before the message was edited is one of the older words.
function test_workspace_ack_before_the_change()
{
	workspace_acks_test_load();

	pg_assert_false(ws_ack_before_change(1000, 0), 'a message never edited');
	pg_assert_true(ws_ack_before_change(1000, 1001), 'read, then edited');
	pg_assert_false(ws_ack_before_change(1001, 1000), 'edited, then read');
	pg_assert_false(ws_ack_before_change(1000, 1000), 'read in the second of the edit');
}

// Each person is reminded once, a day after the request or a day after
// joining, whichever is later. $looked is the run before (reminded_at).
function test_workspace_ack_reminder_is_due_once_for_each_person()
{
	workspace_acks_test_load();

	$day = WS_ACK_REMIND_AFTER;
	$asked = 1700000000;
	$member = $asked - 30 * $day;
	$late = $asked + 2 * $day;

	pg_assert_false(ws_ack_reminder_due($asked, $member, 0, $asked + $day - 1), 'not before a day');
	pg_assert_true(ws_ack_reminder_due($asked, $member, 0, $asked + $day), 'a day after the request');
	pg_assert_false(ws_ack_reminder_due($asked, $member, $asked + $day, $asked + 5 * $day), 'not a second time');

	pg_assert_false(ws_ack_reminder_due($asked, $late, $asked + $day, $late + $day - 1), 'joined later: not before a day in the channel');
	pg_assert_true(ws_ack_reminder_due($asked, $late, $asked + $day, $late + $day), 'a day after joining');
	pg_assert_false(ws_ack_reminder_due($asked, $late, $late + $day, $late + 9 * $day), 'and once');

	// Joined between the request and the first run, a few hours in it.
	$between = $asked + $day - 3600;

	pg_assert_false(ws_ack_reminder_due($asked, $between, 0, $asked + $day), 'the first run leaves them out');
	pg_assert_true(ws_ack_reminder_due($asked, $between, $asked + $day, $between + $day), 'a later one takes them');

	// A site whose jobs stood still for a week misses nobody.
	pg_assert_true(ws_ack_reminder_due($asked, $late, $asked + $day, $late + 7 * $day), 'late, not lost');
}

// Two runs at once, or two presses: the request is claimed by the value that
// was read, so the second one tells nobody.
function test_workspace_ack_reminder_and_ask_again_are_claimed()
{
	$acks = 'includes/workspace/acks.php';

	pg_assert_contains("AND reminded_at = '", workspace_acks_test_function($acks, 'ws_ack_claim'), 'by the value read');

	foreach (array('ws_acks_run', 'ws_ack_again') as $name) {
		$source = workspace_acks_test_function($acks, $name);
		$claim = strpos($source, 'ws_ack_claim(');

		pg_assert_true($claim !== false && $claim < strpos($source, 'ws_notify('), $name . ' claims before it tells');
	}

	pg_assert_contains('ws_ack_told_ids(', workspace_acks_test_function($acks, 'ws_acks_run'), 'somebody who left and joined again was told already');
}

// Asking again drops the receipts from before the change only, and is for
// those who may ask in the first place.
function test_workspace_ack_again_keeps_the_receipts_after_the_change()
{
	$acks = 'includes/workspace/acks.php';
	$again = workspace_acks_test_function($acks, 'ws_ack_again');

	pg_assert_contains('ws_ack_again_check(', $again);
	pg_assert_contains('acked_at < \'', $again, 'only the older ones go');
	pg_assert_contains('ws_ack_can_request(', workspace_acks_test_function($acks, 'ws_ack_again_check'));
	pg_assert_contains("'can_again'", workspace_acks_test_function($acks, 'ws_acks_map'), 'the drawer knows whether to offer it');
	pg_assert_contains("['before_change']", workspace_acks_test_function($acks, 'ws_ack_people'), 'the list marks them');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_acks.js');

	pg_assert_contains('before_change', $script);
	pg_assert_contains("again: 1", $script);
}

// Whom a request is still put to: who joined after it is asked about the last
// fourteen days alone, everybody who was there whatever its age.
function test_workspace_ack_late_joiner_is_asked_about_fourteen_days()
{
	workspace_acks_test_load();

	$day = 86400;
	$now = 1700000000;
	$old = $now - 15 * $day;
	$edge = $now - WS_ACK_LATE_DAYS * $day;

	pg_assert_same(14, WS_ACK_LATE_DAYS);

	pg_assert_same('ask', ws_ack_ask_state($old, $old - $day, 0, 0, $now), 'was there when it was asked');
	pg_assert_same('ask', ws_ack_ask_state($old, $old, 0, 0, $now), 'joined in the second it was asked');
	pg_assert_same('late', ws_ack_ask_state($old, $old + 1, 0, 0, $now), 'joined after it, and it is older');
	pg_assert_same('ask', ws_ack_ask_state($edge, $now - $day, 0, 0, $now), 'fourteen days to the second');
	pg_assert_same('late', ws_ack_ask_state($edge - 1, $now - $day, 0, 0, $now), 'a second more');

	// Its age counts from the request, not from the day they joined.
	pg_assert_same('late', ws_ack_ask_state($now - 100 * $day, $now - 99 * $day, 0, 0, $now));

	pg_assert_same('read', ws_ack_ask_state($old, $old - $day, $now - $day, 0, $now));
	pg_assert_same('read', ws_ack_ask_state($old, $now - 2 * $day, $now - $day, 0, $now), 'a late joiner who read it all the same');
	pg_assert_same('ask', ws_ack_ask_state($old, $old - $day, $now - 3 * $day, $now - $day, $now), 'read before the change');
	pg_assert_same('read', ws_ack_ask_state($old, $old - $day, $now - $day, $now - 3 * $day, $now), 'read after it');

	// Who answered an earlier version is a reader of the message, whenever
	// they joined; who never did is not asked, edited or not.
	pg_assert_same('ask', ws_ack_ask_state($old, $old + $day, $now - 3 * $day, $now - $day, $now), 'a late joiner who read it before the change');
	pg_assert_same('late', ws_ack_ask_state($old, $old + $day, 0, $now - $day, $now), 'a late joiner who never answered');
}

// The scheduled run, Ask again, its count and the list decide by the one
// function, so the button never names a number it does not ask.
function test_workspace_ack_late_joiner_is_decided_in_one_place()
{
	$acks = 'includes/workspace/acks.php';

	foreach (array('ws_acks_run', 'ws_ack_again_check', 'ws_ack_people') as $name) {
		pg_assert_contains('ws_ack_ask_state(', workspace_acks_test_function($acks, $name), $name);
	}

	pg_assert_same(1, substr_count(workspace_acks_test_function($acks, 'ws_ack_ask_state'), 'WS_ACK_LATE_DAYS'));
	pg_assert_contains('WS_ACK_LATE_DAYS', workspace_acks_test_function($acks, 'ws_acks_due_requests'), 'an older request takes no place in a run for a late joiner');
	pg_assert_contains('$limit = 20', workspace_acks_test_function($acks, 'ws_acks_run'));

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_acks.js');

	pg_assert_contains("t('ack_again') + ' (' + asked + ')'", $script, 'the button says how many');
	pg_assert_contains("t('ack_joined_later')", $script);
}
