<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of an MCP server that is an agent itself
 * (includes/workspace/mcp_agent.php) that tests/workspace_mcp_test.php does
 * not cover: what the agent's answer may do once it is posted in the asker's
 * name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_agent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

function test_workspace_mcp_agent_answer_mentions_nobody_by_a_typed_name()
{
	$agents = array(array('label' => '@mimar', 'token' => '<@app:4>'));
	$people = array(array('id' => 12, 'username' => 'erdal', 'reads' => true));
	$answer = ws_mcp_agent_neutral('Done. @erdal please check, @mimar take over, and tell @everyone and @herkes. Mail ops@example.com.', 4000);

	// What ws_message_send() makes of the answer before it stores it.
	$stored = ws_mentions_typed($answer, $agents, $people);

	pg_assert_false(strpos($stored, '<@user:') !== false, 'a typed @name is no person\'s tag');
	pg_assert_false(strpos($stored, '<@app:') !== false, 'a typed @handle is no agent\'s tag');
	pg_assert_false(ws_message_everyone($stored), '@everyone or @herkes rings nobody');
	pg_assert_contains('ops@example.com', $stored, 'an e-mail address stays as it is');
	pg_assert_same('Done. erdal please check', str_replace(array("\u{2060}", '@'), '', mb_substr($stored, 0, 26)), 'the words read as before');
}

function test_workspace_mcp_agent_answer_tag_after_its_bracket_is_no_mention()
{
	$people = array(array('id' => 12, 'username' => 'erdal', 'reads' => true));
	$stored = ws_mentions_typed(ws_mcp_agent_neutral('See <@user:12> and <@erdal>, <@everyone>', 4000), array(), $people);

	pg_assert_false(strpos($stored, '<@user:') !== false, 'neither the tag nor the name after the changed bracket');
	pg_assert_false(ws_message_everyone($stored), 'nor everyone after it');
}

function test_workspace_mcp_agent_answer_body_fits_once_stored()
{
	$people = array(array('id' => 12, 'username' => 'erdal', 'reads' => true));
	$body = ws_mcp_agent_answer_body('helpdesk', 'ask', str_repeat('@erdal ', 1000));

	pg_assert_true(mb_strlen($body) <= WS_MESSAGE_MAX, 'cut to the room there is');
	pg_assert_true(mb_strlen(ws_mentions_typed($body, array(), $people)) <= WS_MESSAGE_MAX, 'and not made longer than a message may be when it is sent');
}

// A tool with these arguments, as the client keeps it.
function workspace_mcp_agent_test_tool($properties, $required = array())
{
	return pg_mcp_client_tool_normalise(array('name' => 'ask'), json_encode(array('type' => 'object', 'properties' => (object) $properties, 'required' => $required)));
}

function test_workspace_mcp_agent_conversation_argument_written_with_any_of()
{
	$text = array('type' => 'string');
	$null = array('type' => 'null');

	// As Python server libraries write an optional text.
	$optional = array('anyOf' => array($text, $null), 'default' => null, 'title' => 'Thread Id');

	pg_assert_same('thread_id', ws_mcp_agent_conversation_argument(workspace_mcp_agent_test_tool(array('message' => $text, 'thread_id' => $optional), array('message'))), 'anyOf');
	pg_assert_same('thread_id', ws_mcp_agent_conversation_argument(workspace_mcp_agent_test_tool(array('message' => $text, 'thread_id' => array('oneOf' => array($null, $text))), array('message'))), 'oneOf');
	pg_assert_same('', ws_mcp_agent_conversation_argument(workspace_mcp_agent_test_tool(array('message' => $text, 'thread_id' => array('anyOf' => array(array('type' => 'integer'), $null))), array('message'))), 'a number or nothing');
	pg_assert_same('session_id', ws_mcp_agent_conversation_argument(workspace_mcp_agent_test_tool(array('message' => $text, 'conversation_id' => $optional, 'session_id' => $text), array('message'))), 'a plain text keeps its place before a likelier name');
}

function test_workspace_mcp_agent_takes_text_reads_the_choices()
{
	$text = array('type' => 'string');
	$null = array('type' => 'null');

	$takes = array(
		'a text or nothing'            => array('anyOf' => array($text, $null)),
		'two kinds of text'            => array('anyOf' => array($text, array('type' => 'string', 'maxLength' => 9))),
		'choices inside a choice'      => array('anyOf' => array(array('oneOf' => array($text, $null)), $null)),
		'a list of types in a choice'  => array('anyOf' => array(array('type' => array('string', 'null')))),
		'nullable, as OpenAPI says it' => array('type' => 'string', 'nullable' => true),
		'a type beside its choices'    => array('type' => 'string', 'anyOf' => array(array('minLength' => 1))),
	);

	foreach ($takes as $about => $property) {
		pg_assert_true(ws_mcp_agent_takes_text($property), $about);
	}

	$deep = $text;

	for ($i = 0; $i < 300; $i++) {
		$deep = array('anyOf' => array($deep));
	}

	$not = array(
		'a number beside the text'       => array('anyOf' => array($text, array('type' => 'integer'), $null)),
		'a fixed list'                   => array('anyOf' => array(array('type' => 'string', 'enum' => array('a', 'b')), $null)),
		'one value'                      => array('anyOf' => array(array('type' => 'string', 'const' => 'a'), $null)),
		'a date'                         => array('anyOf' => array(array('type' => 'string', 'format' => 'date'), $null)),
		'a fixed list around the choices' => array('enum' => array('a', null), 'anyOf' => array($text, $null)),
		'a text beside a fixed list'     => array('anyOf' => array($text, array('type' => 'string', 'enum' => array('a')))),
		'nothing alone'                  => array('anyOf' => array($null)),
		'two texts of which one may fit' => array('oneOf' => array($text, $text)),
		'a reference'                    => array('anyOf' => array(array('$ref' => '#/$defs/Room'), $null)),
		'a reference alone'              => array('$ref' => '#/$defs/Room'),
		'allOf'                          => array('allOf' => array($text)),
		'a condition beside the choices' => array('anyOf' => array($text, $null), 'allOf' => array(array('$ref' => '#/$defs/Room'))),
		'both kinds of choices at once'  => array('anyOf' => array($text), 'oneOf' => array($text)),
		'choices without end'            => $deep,
		'no choices'                     => array('anyOf' => array()),
		'choices that are none'          => array('anyOf' => 'string'),
		'a choice that is none'          => array('anyOf' => array('string', null, 3)),
		'a list among the types'         => array('type' => array('string', array('null'))),
		'a type that is a number'        => array('type' => 3, 'anyOf' => array($text)),
		'nothing said'                   => array(),
		'no schema'                      => true,
	);

	foreach ($not as $about => $property) {
		pg_assert_false(ws_mcp_agent_takes_text($property), $about);
	}
}

function test_workspace_mcp_agent_message_goes_on_to_the_same_argument()
{
	$text = array('type' => 'string');
	$optional = array('anyOf' => array($text, array('type' => 'null')));

	pg_assert_same('prompt', ws_mcp_agent_argument(workspace_mcp_agent_test_tool(array('message' => $optional, 'prompt' => $text))), 'a plain text before a likelier name');
	pg_assert_same('q', ws_mcp_agent_argument(workspace_mcp_agent_test_tool(array('q' => $text, 'message' => $optional), array('q'))), 'the required one');
	pg_assert_same('query', ws_mcp_agent_argument(workspace_mcp_agent_test_tool(array('query' => $optional, 'limit' => array('type' => 'integer')))), 'the only one that takes a message');
	pg_assert_same('q', ws_mcp_agent_argument(workspace_mcp_agent_test_tool(array('q' => $optional), array('q'))), 'required, and it may be nothing');
	pg_assert_same('', ws_mcp_agent_argument(workspace_mcp_agent_test_tool(array('cursor' => $optional))), 'a cursor takes no message however it is written');

	// Names that are none say nothing, and nothing is said of them.
	pg_assert_same('q', ws_mcp_agent_argument(workspace_mcp_agent_test_tool(array('q' => $text), array('q', array('x')))), 'a malformed list of the required ones');
	pg_assert_same('thread_id', ws_mcp_agent_conversation_argument(workspace_mcp_agent_test_tool(array('q' => $text, 'thread_id' => $text), array('q', array('x')))), 'nor here');
}

function test_workspace_mcp_agent_late_answer_says_the_work_may_go_on()
{
	$server = array('alias' => 'helpdesk', 'auth_kind' => 'none');
	$late = ws_mcp_agent_call_error($server, array('ok' => false, 'status' => 0, 'error' => 'The MCP server took too long to answer.', 'late' => true), false);
	$refused = ws_mcp_agent_call_error($server, array('ok' => false, 'status' => 0, 'error' => 'The MCP server could not be reached.', 'late' => false), false);

	pg_assert_contains('@helpdesk did not answer in time. It may still be working on this', $late);
	pg_assert_same('@helpdesk could not be reached: The MCP server could not be reached.', $refused);
	pg_assert_same($late, ws_mcp_agent_late_text('helpdesk'), 'the watchdog says the same');
}

function test_workspace_mcp_agent_late_only_once_the_call_was_sent()
{
	// The server answers the handshake, then the call ends as $error says.
	$call = function ($error, $errno, $handshake = true) {
		$conn = pg_mcp_client_connection('https://agent.example.com/mcp');
		$conn['protocol'] = $handshake ? '2025-06-18' : '';
		$conn['transport'] = function () use ($error, $errno) {
			return array('status' => 0, 'headers' => array(), 'body' => '', 'error' => $error, 'errno' => $errno);
		};

		return pg_mcp_client_call_tool($conn, 'ask', array('message' => 'x'));
	};

	$out = $call('Operation timed out after 45001 milliseconds with 0 bytes received', 28);
	pg_assert_true($out['late'], 'the call went out and its answer did not come');

	$out = $call('Connection timed out after 5001 milliseconds', 28);
	pg_assert_false($out['late'], 'never connected');

	$out = $call('Failed to connect to agent.example.com port 443', 7);
	pg_assert_false($out['late'], 'refused');

	$out = $call('Operation timed out after 45001 milliseconds with 0 bytes received', 28, false);
	pg_assert_false(!empty($out['late']), 'the handshake ran out: the agent was not asked');
}
