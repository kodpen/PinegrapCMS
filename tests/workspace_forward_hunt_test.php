<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for messages chosen together (includes/workspace/forward.php): what
 * a forward carries and how a copy is named and drawn.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/forward.php');

// One ws_messages row.
function workspace_forward_hunt_test_message($id, $body = '', $file_name = '')
{
	return array('id' => $id, 'channel_id' => 3, 'sender_kind' => 'user', 'sender_id' => 9, 'created_at' => 1000 + $id, 'body' => $body, 'file_name' => $file_name);
}

// One ws_message_forwards row.
function workspace_forward_hunt_test_copy($source, $body)
{
	return array('id' => 1, 'message_id' => 2, 'position' => 1, 'source_message_id' => $source, 'source_channel_id' => 8,
		'source_sender_kind' => 'guest', 'source_sender_id' => 4, 'source_created_at' => 500, 'body' => $body, 'file_name' => '');
}

// A forward sent on brings the copies it carries: it has no words of its own,
// so it arrived as an empty card, its content lost without a word.
function test_workspace_forward_copies_take_a_forward_apart()
{
	$rows = array(workspace_forward_hunt_test_message(1, 'plain'), workspace_forward_hunt_test_message(2), workspace_forward_hunt_test_message(3, 'look at this'),
		workspace_forward_hunt_test_message(4), workspace_forward_hunt_test_message(5, '', 'plan.pdf'));
	$copies = ws_forward_copies($rows, array(
		2 => array(workspace_forward_hunt_test_copy(71, 'first'), workspace_forward_hunt_test_copy(72, 'second')),
		3 => array(workspace_forward_hunt_test_copy(73, 'third')),
	));

	pg_assert_same(array(1, 71, 72, 3, 73, 4, 5), array_column($copies, 'source_message_id'), 'in their order, words above their copies');
	pg_assert_same('guest', $copies[1]['source_sender_kind'], 'the copy keeps who wrote it');
	pg_assert_same(500, $copies[1]['source_created_at'], 'and when');
	pg_assert_same(8, $copies[1]['source_channel_id'], 'and where');
	pg_assert_same(array_keys($copies[0]), array_keys($copies[1]), 'the same keys');
	pg_assert_same('plan.pdf', $copies[6]['file_name'], 'a file alone is a copy');
}

// The channel and the note carry the same copies, and count them.
function test_workspace_forward_channel_and_note_carry_the_copies()
{
	foreach (array('ws_forward_to_channel_check', 'ws_forward_to_note_check') as $name) {
		$source = pg_test_function_source($name);

		pg_assert_contains('ws_forward_copies(', $source, $name . ' takes a forward apart');
		pg_assert_contains('WS_FORWARD_COPIES_MAX', $source, $name . ' bounds them');
	}
}

// An MCP agent's answer is kept in the asker's name: its copy put the
// agent's words, with the line naming its tool, in that person's mouth.
function test_workspace_forward_names_the_agent_that_answered()
{
	$people = array(9 => array('id' => 9, 'name' => 'Ada'));
	$plain = ws_forward_words(array(), 5, 'user', 9, 'my words', $people);

	pg_assert_same('Ada', $plain['sender']['name'], 'a person\'s own message');
	pg_assert_same('my words', $plain['text'], 'whole');

	foreach (array('ws_message_forwards_map', 'ws_message_quotes_map', 'ws_forward_to_note_check') as $name) {
		$source = pg_test_function_source($name);

		pg_assert_contains('ws_forward_words($answers', $source, $name . ' asks who answered');
		pg_assert_false(strpos($source, 'ws_forward_sender(') !== false, $name . ' names nobody past it');
	}

	pg_assert_contains('ws_mcp_agent_answer_view(', pg_test_function_source('ws_forward_words'), 'the agent\'s own view');

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
	pg_assert_contains('ws_forward_words($answers', $api, 'and so does the API');
}

// A direct message and a talk with an assistant have no name: a note made of
// one was titled "From #" and its copies read "Forwarded from #".
function test_workspace_forward_names_a_place_without_a_name()
{
	$direct = array('id' => 3, 'kind' => 'direct', 'name' => '');

	pg_assert_same(lang('Direct message'), ws_forward_place($direct), 'a direct message');
	pg_assert_same(lang('Talk with an assistant'), ws_forward_place(array('kind' => 'assistant', 'name' => '')), 'a talk');
	pg_assert_same('#sales', ws_forward_place(array('kind' => 'public', 'name' => 'sales')), 'a channel');
	pg_assert_same(lang('From a direct message'), ws_forward_note_title($direct), 'the note\'s title');
	pg_assert_contains('sales', ws_forward_note_title(array('kind' => 'private', 'name' => 'sales')), 'a channel\'s');
}

// The Forward window cautions wherever others cannot read the messages, not
// in a private channel alone.
function test_workspace_forward_cautions_where_few_read()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!pg_assert_same(1, preg_match('/^    function forwardCaution\(.*?^    }$/ms', $source, $match), 'the caution is there')) {
		return;
	}

	$cases = array(
		'direct' => array(array('kind' => 'direct'), 'fwd_private_talk'), 'assistant' => array(array('kind' => 'assistant'), 'fwd_private_talk'),
		'private' => array(array('kind' => 'private'), 'fwd_private'), 'public' => array(array('kind' => 'public'), ''),
		'a public channel\'s discussion' => array(array('kind' => 'thread', 'thread' => array('channel_id' => 1)), ''),
		'a private channel\'s discussion' => array(array('kind' => 'thread', 'thread' => array('channel_id' => 2)), 'fwd_private_talk'),
	);
	$file = tempnam(sys_get_temp_dir(), 'pgwsfwd');
	$out = array();
	$code = 1;

	file_put_contents($file, $match[0] . "\nvar ch = [{ id: 1, kind: 'public' }, { id: 2, kind: 'private' }];\nconsole.log(JSON.stringify("
		. json_encode(array_values($cases)) . '.map(function (c) { return forwardCaution(c[0], ch); })));');
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code !== 0) {
		return;
	}

	pg_assert_same(array_column($cases, 1), json_decode(implode('', $out), true), implode(', ', array_keys($cases)));
}

// A forward deleted for everyone kept its copies: other people's words, in
// full, behind a message that says it was deleted.
function test_workspace_forward_deleted_takes_its_copies()
{
	pg_assert_contains('DELETE FROM ws_message_forwards WHERE message_id =', pg_test_function_source('ws_forward_message_deleted'), 'its copies');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
	$start = strpos($source, 'function ws_message_delete($viewer');

	pg_assert_contains('ws_forward_message_deleted((int) $message[\'id\'])', substr($source, (int) $start, 3000), 'a delete asks for it');
}

// A guest of a shared channel got an empty line for a forward without words:
// its copies are the team's, so the line is left out as an agent's empty one.
function test_workspace_forward_leaves_no_empty_line_for_a_guest()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');

	pg_assert_contains('ws_forward_carried($kept)', $source, 'the page\'s forwards are read');
	pg_assert_contains('if (($agent || isset($forwards[$id])) && (trim(strip_tags($html)) === \'\')', $source, 'and one with nothing to read is left out');
}
