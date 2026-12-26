<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel's open items line (includes/workspace/open_items.php):
 * the reader's own first, then the newest, bounded; when a check-in still
 * runs; the short text.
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

function test_workspace_open_items_put_the_readers_own_first_then_the_newest()
{
	$items = ws_open_items_order(array(
		array('kind' => 'poll', 'message_id' => 50, 'text' => 'a', 'mine' => false),
		array('kind' => 'approval', 'message_id' => 20, 'text' => 'b', 'mine' => true),
		array('kind' => 'checkin', 'message_id' => 70, 'text' => 'c', 'mine' => false),
		array('kind' => 'question', 'message_id' => 40, 'text' => 'd', 'mine' => true),
	));

	pg_assert_same(array(40, 20, 70, 50), array_map(function ($item) { return $item['message_id']; }, $items));
}

function test_workspace_open_items_are_bounded_and_drop_rows_without_a_message()
{
	$many = array(array('kind' => 'poll', 'message_id' => 0, 'text' => '', 'mine' => true));

	for ($i = 1; $i <= 14; $i++) {
		$many[] = array('kind' => 'poll', 'message_id' => $i, 'text' => '', 'mine' => false);
	}

	$items = ws_open_items_order($many);

	pg_assert_same(WS_OPEN_ITEMS_MAX, count($items));
	pg_assert_same(14, $items[0]['message_id']);
	pg_assert_same(array(), ws_open_items_order(array()));
	pg_assert_same(2, count(ws_open_items_order($many, 2)));
}

function test_workspace_open_items_checkin_runs_for_a_week_while_somebody_has_not_answered()
{
	$now = 1700000000;

	pg_assert_true(ws_open_items_checkin_running($now - 3600, 1, 3, $now), 'fresh, two to answer');
	pg_assert_false(ws_open_items_checkin_running($now - 3600, 3, 3, $now), 'everybody answered');
	pg_assert_false(ws_open_items_checkin_running($now - 8 * 86400, 0, 3, $now), 'older than a week');
}

// The check-in card waits only for members still on the team (ws_people()
// names one who left "gone"), so the line stops counting it when they are
// all that is left.
function test_workspace_open_items_checkin_waits_only_for_members_on_the_team()
{
	$people = array(
		3 => array('id' => 3, 'name' => 'Ada'),
		4 => array('id' => 4, 'name' => 'Former member', 'gone' => true),
		5 => array('id' => 5, 'name' => 'Can'),
	);

	pg_assert_same(array(5), ws_open_items_checkin_waiting(array(3, 4, 5), array(3), $people), 'Can still to answer');
	pg_assert_same(array(), ws_open_items_checkin_waiting(array(3, 4, 5), array(3, 5), $people), 'only the one who left has not answered');
	pg_assert_same(array(), ws_open_items_checkin_waiting(array(3, 6), array(3), $people), 'an account with no brief is not waited for');
}

// What is asked of a person by name waits for them, where they may answer; a
// poll and a check-in are asked of the whole channel and wait for nobody.
function test_workspace_open_items_only_what_is_asked_by_name_waits_for_a_person()
{
	foreach (array('question', 'approval') as $kind) {
		pg_assert_true(ws_waits_for_person($kind, true, true), $kind . ' asked of the person');
		pg_assert_false(ws_waits_for_person($kind, false, true), $kind . ' asked of somebody else, or answered');
		pg_assert_false(ws_waits_for_person($kind, true, false), $kind . ' where the person may not answer');
	}

	foreach (array('poll', 'checkin', '') as $kind) {
		pg_assert_false(ws_waits_for_person($kind, true, true), 'kind "' . $kind . '"');
	}
}

// The channel's list and the two reads Today counts ask the one rule.
function test_workspace_open_items_today_and_the_channel_read_one_rule()
{
	foreach (array(
		'open_items.php' => array('function ws_channel_open_items(', 3),
		'agent_question.php' => array('function ws_agent_questions_for(', 1),
		'approvals.php' => array('function ws_approvals_waiting(', 1),
	) as $file => $reader) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$start = strpos($source, $reader[0]);

		pg_assert_true($start !== false, $reader[0]);
		pg_assert_same($reader[1], substr_count(substr($source, $start, strpos($source, "\n}", $start) - $start), 'ws_waits_for_person('), $reader[0]);
	}
}

function test_workspace_open_items_short_text_is_one_line_and_cut()
{
	pg_assert_same('Ship it today?', ws_open_items_short("  Ship it\n  today? "));

	$long = ws_open_items_short(str_repeat('word ', 60));

	pg_assert_same(120, mb_strlen($long));
	pg_assert_same('…', mb_substr($long, -1));
}

function workspace_open_items_test_items()
{
	return array(
		array('kind' => 'poll', 'message_id' => 50, 'text' => 'a', 'mine' => true),
		array('kind' => 'approval', 'message_id' => 20, 'text' => 'b', 'mine' => true, 'agent_pending' => false),
		array('kind' => 'approval', 'message_id' => 30, 'text' => 'c', 'mine' => false, 'agent_pending' => true),
		array('kind' => 'checkin', 'message_id' => 70, 'text' => 'd', 'mine' => true),
	);
}

function test_workspace_open_items_person_keeps_their_own_marks()
{
	$items = ws_open_items_for_caller(workspace_open_items_test_items(), null);

	pg_assert_same(array(true, true, false, true), array_column($items, 'mine'));
	pg_assert_false(array_key_exists('agent_pending', $items[1]), 'the helper key never leaves the function');
}

function test_workspace_open_items_an_agent_key_owns_only_the_approvals_that_asked_it()
{
	$items = ws_open_items_for_caller(workspace_open_items_test_items(), 'agent:4');

	pg_assert_same(array(false, false, true, false), array_column($items, 'mine'), 'no poll, question or check-in is answered in the person\'s name');
	pg_assert_same(array(false, false, false, false), array_column(ws_open_items_for_caller(workspace_open_items_test_items(), ''), 'mine'), 'a key with no agent waits on nothing');
	pg_assert_same(30, ws_open_items_order(ws_open_items_for_caller(workspace_open_items_test_items(), 'claude'))[0]['message_id'], 'the caller\'s own first');
}

function test_workspace_open_items_nothing_for_a_guest_or_nobody()
{
	pg_assert_same(array(), ws_channel_open_items(array('id' => 0), array('id' => 1)));
	pg_assert_same(array(), ws_channel_open_items(array('id' => 4, 'guest_id' => 2), array('id' => 1)));
	pg_assert_same(array(), ws_channel_open_items(array('id' => 4), null));
}

// An agent question is listed only for the people it asks (the people it
// mentions, or the channel's owners when it mentions nobody); a person's
// poll asks everyone and stays listed for every reader.
function test_workspace_open_items_question_listed_only_for_the_people_asked()
{
	$question = array('agent_question' => 1, 'closed_at' => 0, 'withdrawn_at' => 0);
	$poll = array('agent_question' => 0, 'closed_at' => 0, 'withdrawn_at' => 0);

	// Asks A (3); B (5) is a member too.
	pg_assert_true(ws_open_items_poll_listed($question, true, array(3), 3), 'the question is in A\'s list');
	pg_assert_false(ws_open_items_poll_listed($question, true, array(3), 5), 'and not in member B\'s');

	// Mentions nobody: ws_question_asked_ids() gives the owners (7).
	pg_assert_true(ws_open_items_poll_listed($question, true, array(7), 7), 'the owner sees a question that mentions nobody');
	pg_assert_false(ws_open_items_poll_listed($question, true, array(7), 3), 'a member does not');

	// One person's poll: in both lists, whoever it mentions.
	pg_assert_true(ws_open_items_poll_listed($poll, true, array(3), 3), 'a poll in A\'s list');
	pg_assert_true(ws_open_items_poll_listed($poll, true, array(3), 5), 'a poll in B\'s list');

	// Agent questions turned off: the row is read as a poll.
	pg_assert_true(ws_open_items_poll_listed($question, false, array(3), 5), 'with agent questions off the row is a poll');
}
