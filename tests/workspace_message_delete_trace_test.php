<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the trace of a Workspace message deleted for everyone:
 * ws_message_delete_traces() of messages.php leaves the line "This message
 * was deleted." only when somebody else wrote after the message, before the
 * delete, and only for a delete made once the rule was installed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

// The rule's start, the message's own time and the moment it is deleted.
define('WS_DELETE_TRACE_TEST_FROM', 1000);
define('WS_DELETE_TRACE_TEST_AT', 2000);

// Ayşe's message (person 3), deleted at WS_DELETE_TRACE_TEST_AT.
function workspace_message_delete_trace_test_message($extra = array())
{
	return $extra + array('id' => 10, 'sender_kind' => 'user', 'sender_id' => 3, 'kind' => 'message',
		'created_at' => 1500, 'deleted_at' => WS_DELETE_TRACE_TEST_AT);
}

// A message written after it.
function workspace_message_delete_trace_test_later($kind, $id, $extra = array())
{
	return $extra + array('sender_kind' => $kind, 'sender_id' => $id, 'kind' => 'message', 'created_at' => 1600, 'agent' => false);
}

function test_workspace_message_delete_trace_last_message()
{
	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(), array(), WS_DELETE_TRACE_TEST_FROM),
		'the last message goes without a trace');
}

function test_workspace_message_delete_trace_own_messages_after()
{
	$later = array(
		workspace_message_delete_trace_test_later('user', 3),
		workspace_message_delete_trace_test_later('user', 3, array('created_at' => 1700)),
	);

	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(), $later, WS_DELETE_TRACE_TEST_FROM),
		'followed by the sender\'s own messages only, it goes without a trace');
}

function test_workspace_message_delete_trace_another_person()
{
	$later = array(
		workspace_message_delete_trace_test_later('user', 3),
		workspace_message_delete_trace_test_later('user', 4),
	);

	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(), $later, WS_DELETE_TRACE_TEST_FROM),
		'another person wrote after it: the line stays');
	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(),
		array(workspace_message_delete_trace_test_later('guest', 3)), WS_DELETE_TRACE_TEST_FROM),
		'a guest with the same number is somebody else');
	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(),
		array(workspace_message_delete_trace_test_later('mail', 9)), WS_DELETE_TRACE_TEST_FROM),
		'an e-mail counts');
}

function test_workspace_message_delete_trace_system_line()
{
	$later = array(
		workspace_message_delete_trace_test_later('system', 0, array('kind' => 'system')),
		workspace_message_delete_trace_test_later('user', 4, array('kind' => 'system')),
	);

	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(), $later, WS_DELETE_TRACE_TEST_FROM),
		'a system line does not count');
}

function test_workspace_message_delete_trace_plain_application()
{
	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(),
		array(workspace_message_delete_trace_test_later('app', 7)), WS_DELETE_TRACE_TEST_FROM),
		'an application that is no agent (a CI line, a webhook) does not count');
}

function test_workspace_message_delete_trace_agent()
{
	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(),
		array(workspace_message_delete_trace_test_later('app', 7, array('agent' => true))), WS_DELETE_TRACE_TEST_FROM),
		'an agent answered: the line stays');

	// An agent deleting its own line, followed by its own lines only.
	$own = workspace_message_delete_trace_test_message(array('sender_kind' => 'app', 'sender_id' => 7));

	pg_assert_false(ws_message_delete_traces($own,
		array(workspace_message_delete_trace_test_later('app', 7, array('agent' => true))), WS_DELETE_TRACE_TEST_FROM),
		'an agent\'s own lines after its deleted one do not count');
}

function test_workspace_message_delete_trace_mcp_agent_answer()
{
	// An MCP agent's answer is kept in the name of the person who asked
	// (mcp_agent.php): deleting the question it answered leaves the line.
	$answer = workspace_message_delete_trace_test_later('user', 3, array('answer' => true));

	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(), array($answer), WS_DELETE_TRACE_TEST_FROM),
		'an agent\'s answer kept in the asker\'s name counts as somebody else');
	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(),
		array(workspace_message_delete_trace_test_later('user', 3, array('answer' => true, 'created_at' => WS_DELETE_TRACE_TEST_AT + 1))), WS_DELETE_TRACE_TEST_FROM),
		'an answer that came after the delete does not count');
}

function test_workspace_message_delete_trace_written_after_the_delete()
{
	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(),
		array(workspace_message_delete_trace_test_later('user', 4, array('created_at' => WS_DELETE_TRACE_TEST_AT + 1))), WS_DELETE_TRACE_TEST_FROM),
		'a message written after the delete does not count');
	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(),
		array(workspace_message_delete_trace_test_later('user', 4, array('created_at' => WS_DELETE_TRACE_TEST_AT))), WS_DELETE_TRACE_TEST_FROM),
		'one written in the second of the delete counts');
}

function test_workspace_message_delete_trace_hidden_for_one_reader()
{
	// Deleted for the reader alone: the row itself is not deleted.
	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(array('deleted_at' => 0)),
		array(workspace_message_delete_trace_test_later('user', 4)), WS_DELETE_TRACE_TEST_FROM),
		'a message deleted for one reader only never has the line');
}

function test_workspace_message_delete_trace_deleted_before_the_rule()
{
	$later = array(workspace_message_delete_trace_test_later('user', 4));

	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(array('deleted_at' => WS_DELETE_TRACE_TEST_FROM - 1)), $later, WS_DELETE_TRACE_TEST_FROM),
		'a message deleted before the rule was installed stays without a trace');
	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(), $later, 0),
		'no start moment (config_text missing): no trace');
}

function test_workspace_message_delete_trace_list_draws_it()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('message.deleted && !message.trace', $source,
		'the channel list skips only a deleted message without its trace');
	pg_assert_contains("'message_deleted'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php'),
		'the line\'s words are a translated text');
}

function test_workspace_message_delete_trace_deleter_line_bare()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($source, "api('ws_delete', { message_id: message.id, scope: chosen })");
	$part = ($start === false) ? '' : substr($source, $start, 1600);

	// The deleter's own line is drawn from the copy on the screen until the
	// next sync: it must not keep the reactions or the discussion bar.
	pg_assert_contains('message.reactions = [];', $part, 'the deleter\'s line drops its reactions');
	pg_assert_contains('message.thread = null;', $part, 'the deleter\'s line drops its discussion bar');
	pg_assert_contains('message.quotes = [];', $part, 'the deleter\'s line drops the messages it answered');
}

function test_workspace_message_delete_trace_later_deleted_without_its_line()
{
	// Mehmet answered and deleted his answer before Ayşe's delete; nobody
	// wrote after his answer, so it went without a line of its own.
	$later = array(workspace_message_delete_trace_test_later('user', 4, array('deleted_at' => 1800, 'traced' => false)));

	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(), $later, WS_DELETE_TRACE_TEST_FROM),
		'a later message deleted without its line is not somebody else');
}

function test_workspace_message_delete_trace_later_deleted_with_its_line()
{
	$later = array(workspace_message_delete_trace_test_later('user', 4, array('deleted_at' => 1800, 'traced' => true)));

	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(), $later, WS_DELETE_TRACE_TEST_FROM),
		'a later message whose own line stayed counts');
}

function test_workspace_message_delete_trace_later_deleted_after_this_delete()
{
	// Readers saw the answer at the moment of the delete.
	$later = array(workspace_message_delete_trace_test_later('user', 4, array('deleted_at' => WS_DELETE_TRACE_TEST_AT + 50, 'traced' => false)));

	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(), $later, WS_DELETE_TRACE_TEST_FROM),
		'a later message deleted after this delete still counts');
}

function test_workspace_message_delete_trace_later_deleted_before_the_rule()
{
	// Deleted before ws_delete_trace_from: its own line never stayed.
	$answer = array('id' => 11, 'sender_kind' => 'user', 'sender_id' => 4, 'kind' => 'message', 'created_at' => 1600, 'deleted_at' => 900);
	$own = ws_message_delete_traces($answer, array(workspace_message_delete_trace_test_later('user', 5, array('created_at' => 1650))), WS_DELETE_TRACE_TEST_FROM);
	$later = array(workspace_message_delete_trace_test_later('user', 4, array('deleted_at' => 900, 'traced' => $own)));

	pg_assert_false($own, 'deleted before the rule: no line of its own');
	pg_assert_false(ws_message_delete_traces(workspace_message_delete_trace_test_message(), $later, WS_DELETE_TRACE_TEST_FROM),
		'a later message deleted before the rule is not somebody else');
}

function test_workspace_message_delete_trace_chain_of_two()
{
	// Ayşe (3) writes A, Mehmet (4) answers B, Ali (5) answers C.
	$c = array('id' => 12, 'sender_kind' => 'user', 'sender_id' => 5, 'kind' => 'message', 'created_at' => 1700, 'deleted_at' => 1750);
	$b = array('id' => 11, 'sender_kind' => 'user', 'sender_id' => 4, 'kind' => 'message', 'created_at' => 1600, 'deleted_at' => 1800);

	// Ali deletes C, the last one: no line. Mehmet then deletes B: C went
	// without a line, so B is the last one too. Ayşe's A follows.
	$c_line = ws_message_delete_traces($c, array(), WS_DELETE_TRACE_TEST_FROM);
	$b_line = ws_message_delete_traces($b, array(workspace_message_delete_trace_test_later('user', 5, array('created_at' => 1700, 'deleted_at' => 1750, 'traced' => $c_line))), WS_DELETE_TRACE_TEST_FROM);
	$a_line = ws_message_delete_traces(workspace_message_delete_trace_test_message(), array(
		workspace_message_delete_trace_test_later('user', 4, array('deleted_at' => 1800, 'traced' => $b_line)),
		workspace_message_delete_trace_test_later('user', 5, array('created_at' => 1700, 'deleted_at' => 1750, 'traced' => $c_line)),
	), WS_DELETE_TRACE_TEST_FROM);

	pg_assert_false($c_line, 'C was the last one');
	pg_assert_false($b_line, 'B followed only by C gone without a line');
	pg_assert_false($a_line, 'A followed only by lines gone without a trace');

	// Had Ali written once more after C (D, kept), C leaves its line and so
	// do B and A.
	$d = workspace_message_delete_trace_test_later('user', 5, array('created_at' => 1720));
	$c_line = ws_message_delete_traces($c, array(workspace_message_delete_trace_test_later('user', 6, array('created_at' => 1720))), WS_DELETE_TRACE_TEST_FROM);
	$b_line = ws_message_delete_traces($b, array(workspace_message_delete_trace_test_later('user', 5, array('created_at' => 1700, 'deleted_at' => 1750, 'traced' => $c_line)), $d), WS_DELETE_TRACE_TEST_FROM);

	pg_assert_true($c_line, 'C followed by somebody else keeps its line');
	pg_assert_true($b_line, 'B followed by C\'s line keeps its line');
	pg_assert_true(ws_message_delete_traces(workspace_message_delete_trace_test_message(), array(
		workspace_message_delete_trace_test_later('user', 4, array('deleted_at' => 1800, 'traced' => $b_line)),
	), WS_DELETE_TRACE_TEST_FROM), 'A followed by B\'s line keeps its line');
}

function test_workspace_message_delete_trace_map_reads_later_lines()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
	$start = strpos($source, 'function ws_message_delete_traces_map(');
	$part = ($start === false) ? '' : substr($source, $start, 6000);

	// The map tells a later message deleted before this delete apart and
	// asks its own line of itself.
	pg_assert_contains('gone_id', $part, 'the map reads each later deleted message by its id');
	pg_assert_contains('ws_message_delete_traces_map(', substr($part, 40), 'the map weighs a later deleted message\'s own line');
}
