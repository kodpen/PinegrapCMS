<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel's first naming of an assistant
 * (includes/workspace/assistant_talk_channel.php): asked once a channel,
 * not asked without a talk, the request held until the choice and queued
 * once, Channel info's switch, a channel request reading only its own
 * asker's talk after "Remember", and the group read for its person only.
 * Reading the rows needs the database and is held in source here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_assistant_talk_channel_asked_once_a_channel()
{
	$named = array('ai' => true, 'claude' => false);
	$history = array('ai' => true);

	pg_assert_same(array('ai'), ws_talk_hold_plan($named, $history, array()), 'first naming: held');
	pg_assert_same(array(), ws_talk_hold_plan($named, $history, array('ai' => 1)), 'Remember chosen: asked at once');
	pg_assert_same(array(), ws_talk_hold_plan($named, $history, array('ai' => 0)), 'Do not remember chosen: asked at once');
	pg_assert_same(array('claude'), ws_talk_hold_plan(array('ai' => true, 'claude' => true), array('ai' => true, 'claude' => true), array('ai' => 1)), 'each assistant is asked about once');
}

function test_workspace_assistant_talk_channel_not_asked_without_a_talk()
{
	pg_assert_same(array(), ws_talk_hold_plan(array('ai' => true), array('ai' => false), array()), 'no talk: nothing to remember');
	pg_assert_same(array(), ws_talk_hold_plan(array('ai' => false), array('ai' => true), array()), 'not named');

	// The history is a talk of theirs that holds a line, and the person may
	// use the assistants.
	pg_assert_contains('last_message_id', pg_test_function_source('ws_talk_has_history'));
	pg_assert_contains('ws_user_may_use_assistants($me)', pg_test_function_source('ws_talk_channel_hold'));

	// An MCP server's alias is Pinegrap AI with that server's tools: never held.
	pg_assert_contains('ws_mcp_ask_server($body, $message_id)', pg_test_function_source('ws_talk_channel_named'));
	pg_assert_contains('ws_mcp_ask_server($body, $message_id)', pg_test_function_source('ws_talk_message_names'));
}

function test_workspace_assistant_talk_channel_request_held_until_the_choice()
{
	$handle = pg_test_function_source('ws_handle_action');

	pg_assert_contains('ws_talk_channel_hold($viewer, $channel, $result[\'message_id\'], $body)', $handle);
	pg_assert_contains('ws_message_ask_assistants($viewer, $channel, $result[\'message_id\'], $body, array(), $held)', $handle, 'a held assistant is passed as held, not as asked by the same save');
	pg_assert_contains("'memory_ask' => \$held ? ws_talk_memory_cards(\$held, \$channel, \$result['message_id'])", $handle);

	$skip = ws_message_ask_skip(array('ai'));
	pg_assert_true($skip['ai']);
	pg_assert_false($skip['claude'], 'only the held one waits');

	// Queued once the writer chose: their own message, once.
	$ask = pg_test_function_source('ws_talk_held_ask');
	pg_assert_contains("(int) \$message['sender_id'] !== (int) \$viewer['id']", $ask);
	pg_assert_contains("(int) \$message['channel_id'] !== (int) \$channel['id']", $ask);
	pg_assert_contains("SELECT COUNT(*) FROM ws_ai_requests WHERE message_id = ", $ask, 'never two requests for one message');
	pg_assert_contains('ws_talk_held_ask($viewer, $channel, $message_id, $assistant)', pg_test_function_source('ws_talk_memory_choose'));

	$card = ws_talk_memory_card('claude', 12, 345);
	pg_assert_same(345, $card['message_id']);
	pg_assert_same(12, $card['channel_id']);
	pg_assert_contains('Claude', $card['question']);

	foreach (array('only_you', 'public', 'waits', 'remember', 'forget', 'once') as $key) {
		pg_assert_true($card[$key] !== '', $key);
	}
}

function test_workspace_assistant_talk_channel_the_switch()
{
	$rows = ws_talk_memory_rows(array('ai' => true, 'claude' => true), array('claude' => 1));

	pg_assert_same(array('ai', 'claude'), array_column($rows, 'assistant'), 'one row an assistant the channel can ask');
	pg_assert_same(array(false, true), array_column($rows, 'remember'));
	pg_assert_same(array('ai'), array_column(ws_talk_memory_rows(array('ai' => true, 'claude' => false), array()), 'assistant'));

	pg_assert_contains('ON DUPLICATE KEY UPDATE remember', pg_test_function_source('ws_talk_choice_save'), 'changed in place');

	// A discussion keeps its channel's choice; a talk has none.
	pg_assert_contains('ws_thread_parent_channel($channel)', pg_test_function_source('ws_talk_choice_channel'));
	pg_assert_same(null, ws_talk_choice_channel(array('id' => 4, 'kind' => 'assistant')));
	pg_assert_same(4, ws_talk_choice_channel(array('id' => 4, 'kind' => 'public'))['id']);
	pg_assert_same(4, ws_talk_choice_channel(array('id' => 4, 'kind' => 'direct'))['id'], 'a direct message is a channel of its own');
}

function test_workspace_assistant_talk_channel_only_its_askers_talk()
{
	$talk = array('id' => 70, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 5);
	$row = array('id' => 1, 'channel_id' => 3, 'message_id' => 30, 'requested_by' => 5, 'status' => 'running', 'agent' => 'ai');

	pg_assert_same('', ws_talk_channel_read_refused($row, $talk, true, 'ai'));
	pg_assert_same('not_remembered', ws_talk_channel_read_refused($row, $talk, false, 'ai'), 'Do not remember, or not asked');
	pg_assert_same('not_asker', ws_talk_channel_read_refused(array('requested_by' => 9) + $row, $talk, true, 'ai'), 'a second member\'s request never reads the first\'s talk');
	pg_assert_same('not_talk', ws_talk_channel_read_refused($row, $talk, true, 'claude'), 'only the talk with the request\'s assistant');
	pg_assert_same('not_talk', ws_talk_channel_read_refused($row, array('kind' => 'public') + $talk, true, 'ai'));
	pg_assert_same('closed', ws_talk_channel_read_refused(array('status' => 'answered') + $row, $talk, true, 'ai'));

	// The talk read is the asker's own, found by the request's asker.
	$read = pg_test_function_source('ws_talk_channel_read');
	pg_assert_contains('ws_talk_ids($asker, $assistant)', $read);
	pg_assert_contains("(int) \$message['sender_id'] === \$asker", $read, 'the asker wrote the message that asked');

	// Applications, model assistants, MCP servers and requests not asked by
	// a message read no talk.
	pg_assert_same('ai', ws_talk_request_assistant($row));
	pg_assert_same('claude', ws_talk_request_assistant(array('agent' => 'claude') + $row));
	pg_assert_same('', ws_talk_request_assistant(array('agent' => 'model:3') + $row));
	pg_assert_same('', ws_talk_request_assistant(array('agent' => 'agent:2') + $row));
	pg_assert_same('', ws_talk_request_assistant(array('mcp_server_id' => 4) + $row));
	pg_assert_same('', ws_talk_request_assistant(array('task_id' => 8) + $row));
	pg_assert_same('', ws_talk_request_assistant(array('message_id' => 0) + $row));

	foreach (array('ws_talk_read_tool_run', 'ws_api_claude_talk_open') as $function) {
		pg_assert_contains('list($channel, $refused) = ws_talk_channel_read($row)', pg_test_function_source($function), $function);
	}

	pg_assert_contains("'not_remembered'", pg_test_function_source('ws_api_claude_talk_open'));
	pg_assert_same(1, preg_match('/if \(\$refused !== \'\'\) \{\s+api_fail_not_found\(/', pg_test_function_source('ws_api_claude_talk')), 'answered as not found');
}

function test_workspace_assistant_talk_channel_what_is_told()
{
	$lines = implode("\n", ws_talk_channel_told_lines(false, 41));

	pg_assert_contains('read_talk', $lines);
	pg_assert_contains('decide yourself whether to look', $lines);
	pg_assert_false(strpos($lines, '<' . WS_TALK_TOLD_BLOCK) !== false, 'the talk itself is not put into a channel request');
	pg_assert_contains('/workspace/claude/requests/41/talk', implode("\n", ws_talk_channel_told_lines(true, 41)));

	pg_assert_contains('ws_talk_channel_told_parts($asker, $row, $claude)', pg_test_function_source('ws_ai_briefing'));
	pg_assert_contains('ws_talk_asker_reads($asker, $talk)', pg_test_function_source('ws_talk_channel_told_parts'));
	pg_assert_contains("ws_talk_channel_read(\$row)[1] === ''", pg_test_function_source('ws_ai_tools'), 'read_talk offered only after Remember');
}

function test_workspace_assistant_talk_channel_group_read_for_its_person()
{
	pg_assert_contains("user_id = '\" . (int) \$user_id", pg_test_function_source('ws_talk_choices'));

	$list = pg_test_function_source('ws_talk_memory_list');
	pg_assert_contains("\$me = (int) (\$viewer['id'] ?? 0);", $list);
	pg_assert_contains('ws_talk_choices((int) $choice[\'id\'], $me)', $list, 'the viewer\'s own choices, never another person\'s');

	$choose = pg_test_function_source('ws_talk_memory_choose');
	pg_assert_contains('ws_talk_choice_save((int) $choice[\'id\'], $me, $assistant, $remember)', $choose);
	pg_assert_false(strpos($choose, 'user_id') !== false, 'no person is taken from the request');

	foreach (array('ws_talk_memory_choose', 'ws_talk_memory_list') as $action) {
		pg_assert_same('message', ws_direct_action_class($action), $action . ' answers in a direct message');
		pg_assert_same('item', ws_assistant_talk_action_class($action), $action . ' is refused in a talk');
		pg_assert_true(isset(pg_panel_actions()[$action]) && !empty(pg_panel_actions()[$action]['token']), $action . ' carries the token');
	}
}

function test_workspace_assistant_talk_channel_held_request_queued_once_under_a_lock()
{
	pg_assert_same('pg_ws_talk_held_345_ai', ws_talk_held_lock_name(345, 'ai'));
	pg_assert_same('pg_ws_talk_held_345_claude', ws_talk_held_lock_name('345', 'claude'));
	pg_assert_same('pg_ws_talk_held_0_ai', ws_talk_held_lock_name('x', 'other'), 'never an unknown word in the name');

	// Two presses arriving together: the count and the insert are one
	// locked step, and the lock is let go whatever the outcome.
	$ask = pg_test_function_source('ws_talk_held_ask');
	$lock = strpos($ask, 'GET_LOCK');
	$count = strpos($ask, 'SELECT COUNT(*) FROM ws_ai_requests');
	$queue = strpos($ask, 'ws_ai_after_send(');
	$release = strpos($ask, 'RELEASE_LOCK');

	pg_assert_true(($lock !== false) && ($count !== false) && ($queue !== false) && ($release !== false), 'locked, counted, queued, released');
	pg_assert_true(($lock < $count) && ($count < $queue) && ($queue < $release), 'the lock holds the count and the insert');
	$held = strpos($ask, '$asked = false;');

	pg_assert_true(($held !== false) && ($lock < $held) && ($held < $count), 'only a lock not taken returns early');
	pg_assert_false(strpos(substr($ask, $held, $release - $held), 'return ') !== false, 'no return between holding the lock and letting it go');
}

function test_workspace_assistant_talk_channel_held_line_leaves_the_follow()
{
	// A line held for the card names Pinegrap AI: the follow stays as it was.
	pg_assert_same(array('follow' => '', 'ask' => ''), ws_thread_follow_decide('', array('ai'), true, true, array('ai')), 'nobody followed before: nobody after');
	pg_assert_same(array('follow' => 'claude', 'ask' => ''), ws_thread_follow_decide('claude', array('ai'), true, true, array('ai')), 'Claude followed before: Claude after');

	// The held line itself asks nobody as the followed one, even written
	// "/ai" (no @ mention), so Claude does not answer it either.
	pg_assert_same(array('follow' => 'claude', 'ask' => ''), ws_thread_follow_decide('claude', array('ai'), true, false, array('ai')), 'a held line asks nobody');

	// Another agent named beside the held one is followed as before.
	pg_assert_same(array('follow' => 'claude', 'ask' => ''), ws_thread_follow_decide('', array('claude', 'ai'), true, true, array('ai')), 'the last asked that is not held is followed');

	// Without a held one the rule is unchanged.
	pg_assert_same(array('follow' => 'ai', 'ask' => ''), ws_thread_follow_decide('', array('ai'), true, true), 'an answered line sets the follow');

	// The send passes the held list on; the decision is made in one place.
	$ask = pg_test_function_source('ws_message_ask_assistants');
	pg_assert_contains('ws_thread_follow_line($channel, $message_id, $body, $named, $held)', $ask);
	pg_assert_false(strpos($ask, 'ws_thread_follow_set(') !== false, 'the send does not set the follow itself');
	pg_assert_contains('ws_thread_follow_set(', pg_test_function_source('ws_thread_follow_line'));
}

function test_workspace_assistant_talk_channel_unnamed_line_while_the_card_waits()
{
	// The held line left nobody followed: the next line without a name asks
	// nobody, so Pinegrap AI does not answer it before the choice.
	$after_held = ws_thread_follow_decide('', array('ai'), true, true, array('ai'));
	$next = ws_thread_follow_decide($after_held['follow'], array(), true, false);

	pg_assert_same('', $next['ask'], 'the unnamed next line is not answered by the held assistant');
	pg_assert_same('', $next['follow']);
}

function test_workspace_assistant_talk_channel_remember_sets_the_follow()
{
	pg_assert_true(ws_talk_held_follows(true, true), 'Remember that queued the held line sets the follow');
	pg_assert_false(ws_talk_held_follows(false, true), 'Do not remember sets nothing');
	pg_assert_false(ws_talk_held_follows(true, false), 'a press that queued nothing sets nothing');
	pg_assert_false(ws_talk_held_follows(false, false));

	// Set as an answered line sets it: the held assistant becomes the
	// followed one, and the next unnamed line asks it.
	$remembered = ws_thread_follow_decide('', array('ai'), true, true);
	pg_assert_same('ai', $remembered['follow']);
	pg_assert_same('ai', ws_thread_follow_decide($remembered['follow'], array(), true, false)['ask']);

	// Through the one function the send uses, after the held request is queued.
	$choose = pg_test_function_source('ws_talk_memory_choose');
	$queued = strpos($choose, 'ws_talk_held_ask(');
	$follow = strpos($choose, 'ws_thread_follow_line(');
	pg_assert_true(($queued !== false) && ($follow !== false) && ($queued < $follow), 'the follow is set after the held line is queued');
	pg_assert_contains('ws_talk_held_follows($remember, $asked)', $choose);
}

function test_workspace_assistant_talk_channel_two_presses_follow_once()
{
	// The second press finds the request queued (ws_talk_held_ask() answers
	// false under its lock), so it neither queues again nor sets the follow.
	pg_assert_false(ws_talk_held_follows(true, false), 'the second press sets no follow');

	$ask = pg_test_function_source('ws_talk_held_ask');
	pg_assert_false(strpos($ask, 'ws_thread_follow_') !== false, 'the follow is not set inside the lock');
	pg_assert_contains('SELECT COUNT(*) FROM ws_ai_requests WHERE message_id = ', $ask, 'never two requests for one message');
}
