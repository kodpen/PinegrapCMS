<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a request tells an assistant of a public channel
 * (includes/workspace/answer_readers.php, ws_ai_channel_context() in
 * ai.php): open to the team's members, and whether a guest reads it, by the
 * check the tools ask; a private channel, a guest's room and the asker's own
 * talk are told as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Channel 1 is public, 2 private, 3 a discussion of 1, 4 a guest's room, 5
// the asker's own talk, 6 a discussion of 2. The guests are the only rows
// stood in for the check; the functions are the product's own.
function workspace_public_channel_told_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace ws_public_channel_told_test;\n"
		. 'function ws_channel($id) { return \workspace_public_channel_told_channels()[(int) $id] ?? null; }'
		. 'function ws_thread_parent_channel($channel) { return ws_channel($channel["parent"]); }'
		. 'function ws_guests_ready() { return true; }'
		. 'function db_value($sql) { return $GLOBALS["wpct_guests"]; }'
		. 'function db_items($sql) { return array(); }'
		. 'function ws_messages_page($id, $before, $limit) { return array(); }'
		. 'function ws_rows_as_read($viewer, $rows) { return $rows; }'
		. 'function ws_refs_resolve($viewer, $tokens) { return array(); }'
		. 'function ws_voice_transcripts($rows) { return array(); }'
		. 'function ws_forwards_told($viewer, $rows) { return array(); }'
		. 'function ws_mail_items_map($rows) { return array(); }'
		. 'function ws_tasks_list($viewer, $args) { return array(); }'
		. 'function ws_ai_channel_people_told($viewer, $channel) { return ""; }'
		. 'function ws_ai_answer_own_talk_says($row) { return "OWN TALK SENTENCE"; }';

	foreach (array('ws_channel_is_thread', 'ws_channel_is_guest', 'ws_change_told_channel', 'ws_change_channel_outsider', 'ws_viewer_answers_others', 'ws_ai_public_told',
		'ws_ai_answer_readers_rule', 'ws_ai_channel_context') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

function workspace_public_channel_told_channels()
{
	return array(
		1 => array('id' => 1, 'name' => 'sales', 'kind' => 'public', 'summary' => ''),
		2 => array('id' => 2, 'name' => 'board', 'kind' => 'private', 'summary' => ''),
		3 => array('id' => 3, 'name' => 'talk', 'kind' => 'thread', 'parent' => 1, 'summary' => ''),
		4 => array('id' => 4, 'name' => 'room', 'kind' => 'guest', 'summary' => ''),
		5 => array('id' => 5, 'name' => 'own', 'kind' => 'assistant', 'summary' => ''),
		6 => array('id' => 6, 'name' => 'talk 2', 'kind' => 'thread', 'parent' => 2, 'summary' => ''),
	);
}

// The channel's line and the rule about readers, for a request asked there.
function workspace_public_channel_told($id, $guests, $place = array(), $tools = true)
{
	workspace_public_channel_told_load();
	$GLOBALS['wpct_guests'] = $guests;
	$channel = workspace_public_channel_told_channels()[$id];
	$told = ws_public_channel_told_test\ws_change_told_channel($channel);
	$asker = array('id' => 5, 'answers_in' => array('alone' => ($id === 5), 'channel' => $id, 'told' => (int) $told['id'],
		'outsider' => ws_public_channel_told_test\ws_change_channel_outsider($told), 'task' => 0));
	$asker['answers_in'] = $place + $asker['answers_in'];
	$line = explode("\n", ws_public_channel_told_test\ws_ai_channel_context($asker, $channel))[0];
	$rule = implode("\n", ws_public_channel_told_test\ws_ai_answer_readers_rule(array('id' => 41, 'requested_by' => 5), $asker, false, $tools));
	unset($GLOBALS['wpct_guests']);

	return array($line, $rule);
}

function test_workspace_public_channel_told_without_a_guest()
{
	list($line, $rule) = workspace_public_channel_told(1, '0');

	pg_assert_same('Channel: #sales (public: open to the team\'s members, no guest from outside reads it, <#channel:1>)', $line);
	pg_assert_contains('this place and the public channels (a public channel is open to the team\'s members, not to the world, and no guest reads this one).', $rule);

	// A discussion is read by the readers of its channel.
	list($line, $rule) = workspace_public_channel_told(3, '0');
	pg_assert_same('Channel: #talk (thread, <#channel:3>)', $line);
	pg_assert_contains('no guest reads this one', $rule);
}

// A share the database does not answer for counts as one, as for the tools.
function test_workspace_public_channel_told_with_a_guest()
{
	foreach (array('1', false) as $guests) {
		list($line, $rule) = workspace_public_channel_told(1, $guests);

		pg_assert_same('Channel: #sales (public: open to the team\'s members, and a guest from outside reads it too, <#channel:1>)', $line);
		pg_assert_contains('this place and the public channels. Something may have been left out', $rule);
		pg_assert_false(strpos(workspace_public_channel_told(3, $guests)[1], 'no guest') !== false, 'a discussion of it');
	}
}

function test_workspace_public_channel_told_other_places_as_before()
{
	foreach (array(2 => 'Channel: #board (private, <#channel:2>)', 4 => 'Channel: #room (guest, <#channel:4>)', 6 => 'Channel: #talk 2 (thread, <#channel:6>)') as $id => $said) {
		foreach (array('0', '1') as $guests) {
			list($line, $rule) = workspace_public_channel_told($id, $guests);
			pg_assert_same($said, $line);
			pg_assert_contains('this place and the public channels. Something may have been left out', $rule, $said);
		}
	}

	pg_assert_same('', workspace_public_channel_told(5, '0')[1], 'the own talk has no rule about readers');
}

// Asked for a contact's values where the team alone reads: read the record
// and give them. The words agree with the general rule on personal data.
function test_workspace_public_channel_told_contact_values()
{
	pg_assert_contains('only as far as the task needs it', implode("\n", pg_ai_prompt_rules('assistant')));

	// The channel, a discussion of it, a task in it.
	foreach (array(array(1, array()), array(3, array()), array(1, array('task' => 8))) as $asked) {
		$rule = workspace_public_channel_told($asked[0], '0', $asked[1])[1];

		pg_assert_contains("\n- Asked here for a contact's telephone, e-mail or address, the task needs it: read the record and give what the reading returns, or say that no such record was found.", $rule);
		pg_assert_contains('That the channel is public, that the whole team reads it or that it was refused here before is no reason to refuse', $rule);
		pg_assert_contains('what may not be told here the tools leave out by themselves', $rule);
		pg_assert_contains('never advise deleting such an answer', $rule);
	}

	// The short answer to an added line has no tools and gives no value.
	$short = workspace_public_channel_told(1, '0', array(), false)[1];
	pg_assert_contains('the work reads the record and answers, so give no value yourself.', $short);
	pg_assert_contains('is no reason to refuse', $short);
	pg_assert_false(strpos($short, 'give what the reading returns') !== false);
	pg_assert_contains('ws_ai_answer_readers_rule($row, $viewer, false, false)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_short.php'));
}

// A guest among the readers, an unanswered question about one, a private
// channel, the own talk and a flow's job hear nothing of contact values;
// the channel's own line never does.
function test_workspace_public_channel_told_contact_values_nowhere_else()
{
	$job = array('job' => true);

	foreach (array(array(1, '1'), array(1, false), array(3, '1'), array(2, '0'), array(2, '1'), array(4, '0'), array(5, '0'), array(6, '0'),
		array(1, '0', $job), array(1, '0', $job + array('also' => array(array('told' => 2))))) as $asked) {
		foreach (array(true, false) as $tools) {
			$rule = workspace_public_channel_told($asked[0], $asked[1], $asked[2] ?? array(), $tools)[1];
			pg_assert_false((bool) preg_match('/telephone|e-mail|address|refuse|deleting/i', $rule), json_encode($asked) . ': ' . $rule);
		}
	}

	pg_assert_false((bool) preg_match('/telephone|e-mail|address/i', workspace_public_channel_told(1, '0')[0]));
}

function test_workspace_public_channel_told_own_talk_sentence()
{
	foreach (array('0', '1') as $guests) {
		pg_assert_contains('Only when you did not find what was asked for, say so and end with this sentence, put into the language of the request when that is another one: "OWN TALK SENTENCE"'
			. ' An answer that gives what was asked for ends without it.', workspace_public_channel_told(1, $guests)[1]);
	}
}
