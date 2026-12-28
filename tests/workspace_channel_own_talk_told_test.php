<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a channel request is told of its asker's own talk with the
 * assistant (includes/workspace/assistant_talk_channel.php,
 * answer_readers.php): the words follow the guard that opens the talk, in a
 * public and a private channel, with a guest and without, whatever was
 * chosen; the guard itself is the real one, its rows stand in.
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

// Channel 1 is public, 2 private, 3 a discussion of 1, 4 a direct message;
// 50 is the talk of person 5 with Pinegrap AI, 60 that of person 6.
function workspace_channel_own_talk_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace ws_channel_own_talk_test;\n"
		. 'function ws_channel($id) { return \workspace_channel_own_talk_channels()[(int) $id] ?? null; }'
		. 'function ws_channel_is_thread($channel) { return $channel["kind"] === "thread"; }'
		. 'function ws_thread_parent_channel($channel) { return ws_channel($channel["parent"]); }'
		. 'function ws_channel_is_assistant_talk($channel) { return is_array($channel) && ($channel["kind"] === "assistant"); }'
		. 'function ws_talk_choices_ready() { return true; }'
		. 'function ws_talk_assistants_own() { return array("ai", "claude"); }'
		. 'function ws_talk_choices($channel_id, $user_id) { return $GLOBALS["wcot_choices"][$channel_id][$user_id] ?? array(); }'
		. 'function ws_talk_ids($user_id, $assistant) { return ($assistant === "ai") ? array($user_id * 10) : array(); }'
		. 'function ws_message($id) { return array("id" => $id, "sender_kind" => "user", "sender_id" => $GLOBALS["wcot_writer"]); }'
		. 'function ws_talk_asker_reads($asker, $talk) { return (int) $talk["created_by"] === (int) $asker["id"]; }'
		. 'function ws_ai_answer_own_talk_says($row) { return "OWN TALK SENTENCE"; }';

	foreach (array('ws_talk_choice_channel', 'ws_talk_request_assistant', 'ws_talk_channel_read_refused', 'ws_talk_channel_read', 'ws_talk_channel_told_lines',
		'ws_talk_channel_told_parts', 'ws_viewer_answers_others', 'ws_change_told_channel', 'ws_ai_answer_readers_rule') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

function workspace_channel_own_talk_channels()
{
	return array(
		1  => array('id' => 1, 'kind' => 'public'),
		2  => array('id' => 2, 'kind' => 'private'),
		3  => array('id' => 3, 'kind' => 'thread', 'parent' => 1),
		4  => array('id' => 4, 'kind' => 'direct'),
		50 => array('id' => 50, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 5),
		60 => array('id' => 60, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 6),
	);
}

// What the rule says of a public channel no guest reads.
const WCOT_PUBLIC = ' (a public channel is open to the team\'s members, not to the world, and no guest reads this one)';

// What the request of person 5 is told: the talk that may be read (0 for
// none), the line of the system text and the lines beside the channel.
function workspace_channel_own_talk_told($channel, $choices, $guest = false, $row = array())
{
	workspace_channel_own_talk_load();
	$GLOBALS['wcot_choices'] = $choices;
	$GLOBALS['wcot_writer'] = $row['writer'] ?? 5;
	$row += array('id' => 41, 'requested_by' => 5, 'channel_id' => $channel, 'message_id' => 9, 'agent' => 'ai', 'status' => 'running');
	$asker = array('id' => 5, 'member' => true, 'answers_in' => array('alone' => false, 'channel' => $channel, 'told' => $channel, 'outsider' => $guest, 'task' => 0));
	list($talk, $refused) = ws_channel_own_talk_test\ws_talk_channel_read($row);
	$told = ws_channel_own_talk_test\ws_talk_channel_told_parts($asker, $row, false);
	$rule = ws_channel_own_talk_test\ws_ai_answer_readers_rule($row, $asker, (bool) $told);
	unset($GLOBALS['wcot_choices'], $GLOBALS['wcot_writer']);

	return array(($refused === '') ? (int) $talk['id'] : 0, implode("\n", $rule), implode("\n", $told));
}

function test_workspace_channel_own_talk_told_after_remember()
{
	foreach (array('public' => 1, 'private' => 2, 'a discussion' => 3, 'direct' => 4) as $name => $channel) {
		foreach (array(false, true) as $guest) {
			$case = $name . ($guest ? ', a guest reads' : '');
			$chosen = ($channel === 3) ? 1 : $channel;
			list($talk, $rule, $told) = workspace_channel_own_talk_told($channel, array($chosen => array(5 => array('ai' => 1))), $guest);

			pg_assert_same(50, $talk, $case . ': their own talk is open');
			pg_assert_contains('their own talk with you', $rule, $case . ': the rule names the exception');
			pg_assert_contains('read it with read_talk and answer from it', $told, $case);
			pg_assert_contains('is no reason to refuse', $told, $case);
			pg_assert_contains('What a read leaves out stays left out', $told, $case . ': the guest\'s mask is not argued with');
			pg_assert_contains('Something may have been left out', $rule, $case . ': the rest of the rule stands');
			pg_assert_contains('OWN TALK SENTENCE', $rule, $case . ': the sentence stays for what is not given');
		}
	}
}

function test_workspace_channel_own_talk_not_told_otherwise()
{
	foreach (array('public' => 1, 'private' => 2, 'a discussion' => 3) as $name => $channel) {
		foreach (array(false, true) as $guest) {
			foreach (array(
				'not remembered'             => array(array($channel => array(5 => array('ai' => 0)), 1 => array(5 => array('ai' => 0))), array()),
				'not asked yet'              => array(array(), array()),
				'remembered for Claude only' => array(array(1 => array(5 => array('claude' => 1)), 2 => array(5 => array('claude' => 1))), array()),
				'chosen by another person'   => array(array(1 => array(6 => array('ai' => 1)), 2 => array(6 => array('ai' => 1))), array()),
				'a line of another person'   => array(array(1 => array(5 => array('ai' => 1)), 2 => array(5 => array('ai' => 1))), array('writer' => 6)),
				'a request that is closed'   => array(array(1 => array(5 => array('ai' => 1)), 2 => array(5 => array('ai' => 1))), array('status' => 'answered')),
				'a request of a task'        => array(array(1 => array(5 => array('ai' => 1)), 2 => array(5 => array('ai' => 1))), array('task_id' => 3)),
			) as $why => $set) {
				$case = $name . ($guest ? ', a guest reads' : '') . ', ' . $why;
				list($talk, $rule, $told) = workspace_channel_own_talk_told($channel, $set[0], $guest, $set[1]);

				pg_assert_same(0, $talk, $case . ': no talk is open');
				pg_assert_same('', $told, $case . ': nothing is said of it');
				pg_assert_same('- Others read this answer too, so you are given what all of them may read: this place and the public channels. Something may have been left out; you are not told whether or what, so never guess at it or say that there is more.'
					. ' Only when you did not find what was asked for, say so and end with this sentence, put into the language of the request when that is another one: "OWN TALK SENTENCE" An answer that gives what was asked for ends without it.',
					str_replace(WCOT_PUBLIC, '', explode("\n", $rule)[0]), $case . ': the rule as it was');
			}
		}
	}
}

// A guest among the readers gets no contact value, so nothing said to the
// assistant may allow one; without a guest it is told it may write them.
function test_workspace_channel_own_talk_contact_values_follow_the_guest()
{
	foreach (array('public' => 1, 'private' => 2, 'a discussion' => 3, 'direct' => 4) as $name => $channel) {
		$choices = array((($channel === 3) ? 1 : $channel) => array(5 => array('ai' => 1)));
		$team = workspace_channel_own_talk_told($channel, $choices, false)[2];
		$guest = workspace_channel_own_talk_told($channel, $choices, true)[2];

		pg_assert_contains('may be written in your answer when the person asks for it', $team, $name . ': the values may be written');
		pg_assert_contains('is about the memory alone', $team, $name . ': the memory\'s rule is not taken for a general one');
		pg_assert_contains('What a read leaves out stays left out', $team, $name);

		foreach (array('e-mail', 'telephone', 'phone', 'address', 'bank account', 'may be written') as $word) {
			pg_assert_false(stripos($guest, $word) !== false, $name . ', a guest reads: nothing is said of "' . $word . '"');
		}
	}

	// A reader whose place is not known is told nothing of them either.
	workspace_channel_own_talk_load();
	$GLOBALS['wcot_choices'] = array(1 => array(5 => array('ai' => 1)));
	$GLOBALS['wcot_writer'] = 5;
	$row = array('id' => 41, 'requested_by' => 5, 'channel_id' => 1, 'message_id' => 9, 'agent' => 'ai', 'status' => 'running');

	foreach (array(array(), array('answers_in' => null), array('answers_in' => array('channel' => 1))) as $place) {
		$told = implode("\n", ws_channel_own_talk_test\ws_talk_channel_told_parts(array('id' => 5, 'member' => true) + $place, $row, false));
		pg_assert_contains('read_talk', $told);
		pg_assert_false(strpos($told, 'may be written') !== false, 'no place, no leave');
	}

	unset($GLOBALS['wcot_choices'], $GLOBALS['wcot_writer']);

	pg_assert_contains('may be written in your answer', implode("\n", ws_talk_channel_told_lines(true, 41, true)), 'Claude is told the same');
	pg_assert_false(strpos(implode("\n", ws_talk_channel_told_lines(true, 41)), 'may be written') !== false);
}

// The read itself: with a guest the values of the talk's line are taken out
// and the note says to write none, without one the line comes whole.
function test_workspace_channel_own_talk_read_keeps_its_mask()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');

	if (!function_exists('ws_channel_own_talk_read_test\ws_contact_values_read')) {
		eval("namespace ws_channel_own_talk_read_test;\n"
			. 'function ws_contact_values_guest($row) { return $GLOBALS["wcot_guest"]; }'
			. 'function ws_ai_answer_own_talk_says($row) { return "OWN TALK SENTENCE"; }'
			. pg_test_function_source('ws_contact_values_read'));
	}

	$read = array('lines' => array(array('id' => 7, 'text' => "Ayşe'nin numarası 0555 000 00 01, adresi Moda Caddesi 12/3.")));

	$GLOBALS['wcot_guest'] = false;
	pg_assert_same($read, ws_channel_own_talk_read_test\ws_contact_values_read(array('id' => 41), 'read_talk', $read), 'no guest: the read is given whole');

	$GLOBALS['wcot_guest'] = true;
	$told = ws_channel_own_talk_read_test\ws_contact_values_read(array('id' => 41), 'read_talk', $read);
	unset($GLOBALS['wcot_guest']);

	$text = json_encode($told, JSON_UNESCAPED_UNICODE);
	pg_assert_false(strpos($text, '0555') !== false, 'a guest reads: no telephone');
	pg_assert_false(strpos($text, 'Moda Caddesi 12/3') !== false, 'a guest reads: no address');
	pg_assert_contains('Write none', $told['note']);
}

// The words ask the guard that gives the talk, in the briefing and in the
// system text, and read_talk is offered by the same one.
function test_workspace_channel_own_talk_words_follow_the_guard()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_contains('ws_talk_channel_told_parts($asker, $row, false)', pg_test_function_source('ws_ai_system_prompt'));
	pg_assert_contains('ws_talk_channel_told_parts($asker, $row, $claude)', pg_test_function_source('ws_ai_briefing'));
	pg_assert_contains('ws_talk_channel_read($row)', pg_test_function_source('ws_talk_channel_told_parts'));
	pg_assert_contains("ws_talk_channel_read(\$row)[1] === ''", pg_test_function_source('ws_ai_tools'));
	pg_assert_contains('ws_talk_channel_read($row)', pg_test_function_source('ws_talk_read_tool_run'));
	pg_assert_contains('/workspace/claude/requests/41/talk', implode("\n", ws_talk_channel_told_lines(true, 41)), 'Claude is given its own road');
	pg_assert_false(strpos(implode("\n", ws_talk_channel_told_lines(true, 41)), 'read_talk') !== false);
}
