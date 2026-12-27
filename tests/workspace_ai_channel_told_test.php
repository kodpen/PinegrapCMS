<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant's answer may draw on: the place it is written
 * in and what every reader of that place may read (ws_answer_draws_on(),
 * access.php), beside the two questions about the assistant itself
 * (includes/workspace/ai.php): may it be asked in this channel
 * (ws_ai_loop_channel_allowed()), and may it tell what a channel holds
 * (ws_ai_loop_channel_told()). The product's own functions run
 * here over channels kept in an array; only what they read from the
 * database is stood in for.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The gates in a namespace of their own, over the stood-in rows below.
function workspace_ai_channel_told_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace ws_ai_channel_told_test;\n"
		. 'function ws_model_running() { return $GLOBALS["wact_running"]; }'
		. 'function ws_talk_assistant_on($value) { return true; }'
		. 'function ws_thread_parent_channel($channel) { return workspace_ai_channel_told_channels()[$channel["parent"]]; }'
		. 'function ws_agent_reach_row($channel, $agent_id) { return $channel["rows"][$agent_id] ?? null; }'
		. 'function workspace_ai_channel_told_channels() { return \workspace_ai_channel_told_channels(); }'
		. 'function ws_channel($id) { foreach (workspace_ai_channel_told_channels() as $channel) { if ($channel["id"] === (int) $id) { return $channel; } } return null; }'
		. 'function ws_channel_membership($channel, $person) { return array(1); }'
		. 'function ws_talk_can_read($rights, $channel) { return true; }'
		. 'function ws_direct_can_read($rights, $channel) { return true; }'
		. 'function ws_task_assignee_ids($task) { return array(); }'
		. 'function ws_claude_channel_allowed($channel) { return in_array($channel["id"], array(1, 3, 4, 13), true); }';

	foreach (array('ws_ai_channel_allowed', 'ws_ai_loop_channel_allowed', 'ws_ai_loop_channel_told', 'ws_model_channel_allowed', 'ws_model_channel_verdict', 'ws_report_ai_channel_passes',
		'ws_answer_draws_on', 'ws_answer_tells_of', 'ws_viewer_answers_others', 'ws_can_read_channel', 'ws_can_see_task', 'ws_search_ai_task_reached') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

// Assistant 7 is the one asked; 8 is another one.
function workspace_ai_channel_told_channels()
{
	$row = array(7 => array('allowed' => 1));

	return array(
		'public'         => array('id' => 1, 'kind' => 'public', 'ai_access' => 0, 'rows' => $row),
		'public_alone'   => array('id' => 2, 'kind' => 'public', 'ai_access' => 0, 'rows' => array()),
		'private_model'  => array('id' => 3, 'kind' => 'private', 'ai_access' => 0, 'rows' => $row),
		'private_ai'     => array('id' => 4, 'kind' => 'private', 'ai_access' => 1, 'rows' => array()),
		'private_both'   => array('id' => 5, 'kind' => 'private', 'ai_access' => 1, 'rows' => $row),
		'closed'         => array('id' => 6, 'kind' => 'public', 'ai_access' => 2, 'rows' => $row),
		'closed_thread'  => array('id' => 7, 'kind' => 'thread', 'parent' => 'closed', 'rows' => $row),
		'private_thread' => array('id' => 8, 'kind' => 'thread', 'parent' => 'private_model', 'rows' => $row),
		'guest'          => array('id' => 9, 'kind' => 'guest', 'ai_access' => 1, 'rows' => $row),
		'switched_off'   => array('id' => 10, 'kind' => 'public', 'ai_access' => 0, 'rows' => array(7 => array('allowed' => 0))),
		'own_talk'       => array('id' => 11, 'kind' => 'assistant', 'assistant' => 'model:7'),
		'other_talk'     => array('id' => 12, 'kind' => 'assistant', 'assistant' => 'model:8'),
		'ai_talk'        => array('id' => 13, 'kind' => 'assistant', 'assistant' => 'ai'),
		'direct'         => array('id' => 14, 'kind' => 'direct'),
		'mailbox'        => array('id' => 15, 'kind' => 'mailbox'),
	);
}

// The person who asked, who reads every channel above, answered in a place
// as ws_ai_asker() gives them; null for a person on their own.
function workspace_ai_channel_told_asker($place, $outsider = false, $task = 0)
{
	$channels = workspace_ai_channel_told_channels();
	$channel = ($place === '') ? array('id' => 0, 'kind' => '') : $channels[$place];
	$told = ($channel['kind'] === 'thread') ? $channels[$channel['parent']] : $channel;

	return array('id' => 5, 'role' => 3, 'member' => true, 'board' => false, 'answers_in' => array('alone' => $channel['kind'] === 'assistant',
		'channel' => $channel['id'], 'told' => $told['id'], 'outsider' => $outsider, 'task' => $task));
}

// The channels the person may read for an answer in this place, by name.
function workspace_ai_channel_told_read($asker)
{
	workspace_ai_channel_told_load();
	$open = array();

	foreach (workspace_ai_channel_told_channels() as $name => $channel) {
		if (ws_ai_channel_told_test\ws_can_read_channel($asker, $channel)) {
			$open[] = $name;
		}
	}

	return $open;
}

// The channels a gate lets through, by name.
function workspace_ai_channel_told_open($gate, $running, $arguments = array())
{
	workspace_ai_channel_told_load();
	$GLOBALS['wact_running'] = $running;
	$open = array();

	foreach (workspace_ai_channel_told_channels() as $name => $channel) {
		if (call_user_func_array('ws_ai_channel_told_test\\' . $gate, array_merge(array($channel), $arguments))) {
			$open[] = $name;
		}
	}

	unset($GLOBALS['wact_running']);

	return $open;
}

// A model assistant reads the site where it may be asked: in its own talk
// and in a private channel opened to it alone too; not in a channel closed
// on purpose or its discussion, a guest's room, another assistant's talk.
function test_workspace_ai_channel_told_model_reads_where_asked()
{
	$asked = array('public', 'private_model', 'private_both', 'private_thread', 'own_talk');

	pg_assert_same($asked, workspace_ai_channel_told_open('ws_ai_loop_channel_allowed', array('id' => 7)));
	pg_assert_same($asked, workspace_ai_channel_told_open('ws_report_ai_channel_passes', array('id' => 7)), 'the reading tools ask the same');
}

function test_workspace_ai_channel_told_pinegrap_ai_unchanged()
{
	$open = array('public', 'public_alone', 'private_ai', 'private_both', 'switched_off', 'ai_talk');

	foreach (array('ws_ai_channel_allowed', 'ws_ai_loop_channel_allowed', 'ws_report_ai_channel_passes') as $gate) {
		pg_assert_same($open, workspace_ai_channel_told_open($gate, null), $gate);
	}

	pg_assert_same($open, workspace_ai_channel_told_open('ws_ai_loop_channel_told', null, array(workspace_ai_channel_told_asker('ai_talk'))), 'in the person\'s own talk as before');
}

// The rule itself: the place and the public channels, whoever asks.
function test_workspace_ai_channel_told_readers()
{
	$public = array('public', 'public_alone', 'closed', 'closed_thread', 'switched_off');
	$all = array_keys(workspace_ai_channel_told_channels());

	pg_assert_same($all, workspace_ai_channel_told_read(array('id' => 5, 'role' => 3, 'member' => true)), 'a person who asks no assistant');
	pg_assert_same($all, workspace_ai_channel_told_read(workspace_ai_channel_told_asker('ai_talk')), 'their own talk: nothing narrower');
	pg_assert_same($public, workspace_ai_channel_told_read(workspace_ai_channel_told_asker('public')), 'a public channel');
	pg_assert_same($public, workspace_ai_channel_told_read(workspace_ai_channel_told_asker('')), 'a shared note, a task in no channel');

	$private = array('public', 'public_alone', 'private_model', 'closed', 'closed_thread', 'private_thread', 'switched_off');
	pg_assert_same($private, workspace_ai_channel_told_read(workspace_ai_channel_told_asker('private_model')), 'a private channel: itself, its discussions, the public ones');
	pg_assert_same($private, workspace_ai_channel_told_read(workspace_ai_channel_told_asker('private_thread')), 'its discussion reads as the channel');

	pg_assert_same(array('public'), workspace_ai_channel_told_read(workspace_ai_channel_told_asker('public', true)), 'a guest reads too: the place alone');
	pg_assert_same(array('private_model', 'private_thread'), workspace_ai_channel_told_read(workspace_ai_channel_told_asker('private_thread', true)), 'a discussion of such a channel: the two');
}

// What the assistant may tell: the rule above and its own gates.
function test_workspace_ai_channel_told_other_channels()
{
	$told = function ($place, $running = array('id' => 7)) {
		return workspace_ai_channel_told_open('ws_ai_loop_channel_told', $running, array(workspace_ai_channel_told_asker($place)));
	};

	pg_assert_same(array('public'), $told('public'), 'a model assistant in a public channel');
	pg_assert_same(array('public', 'private_model'), $told('private_model'), 'in a private one opened to it');
	pg_assert_same(array('public', 'private_both', 'own_talk'), $told('own_talk'), 'in its own talk, that talk too');
	pg_assert_same(array('public'), $told('closed'), 'a channel closed on purpose is not told in itself either');
	pg_assert_same(array('public', 'public_alone', 'switched_off'), $told('public', null), 'Pinegrap AI in a public channel');
	pg_assert_same(array('public', 'public_alone', 'private_both', 'switched_off'), $told('private_both', null), 'Pinegrap AI in a private one');
	pg_assert_same(array('public', 'public_alone', 'private_ai', 'private_both', 'switched_off', 'ai_talk'), workspace_ai_channel_told_open('ws_ai_loop_channel_told', null, array(array('id' => 5))), 'no answer is written: an application keeps its person\'s reach');
}

// A task is given alike by its number and by a search: by its channel, and
// one in no channel to the person alone; the task a request is written on
// always.
function test_workspace_ai_channel_told_tasks()
{
	workspace_ai_channel_told_load();
	$tasks = array('none' => 0);

	foreach (workspace_ai_channel_told_channels() as $name => $channel) {
		$tasks[$name] = $channel['id'];
	}

	$given = function ($asker, $running) use ($tasks) {
		$GLOBALS['wact_running'] = $running;
		$out = array();

		foreach ($tasks as $name => $channel_id) {
			if (ws_ai_channel_told_test\ws_search_ai_task_reached($asker, array('id' => 100 + $channel_id, 'channel_id' => $channel_id, 'creator_id' => 5, 'department_id' => 0))) {
				$out[] = $name;
			}
		}

		unset($GLOBALS['wact_running']);

		return $out;
	};

	pg_assert_same(array('none', 'public', 'public_alone', 'private_ai', 'private_both', 'switched_off', 'ai_talk'), $given(workspace_ai_channel_told_asker('ai_talk'), null), 'Pinegrap AI, the own talk: not a channel closed on purpose nor one nobody opened');
	pg_assert_same(array('public', 'public_alone', 'switched_off'), $given(workspace_ai_channel_told_asker('public'), null), 'in a public channel');
	pg_assert_same(array('none', 'public', 'private_both', 'own_talk'), $given(workspace_ai_channel_told_asker('own_talk'), array('id' => 7)), 'a model assistant');
	pg_assert_same(array('none', 'public', 'public_alone', 'switched_off'), $given(workspace_ai_channel_told_asker('', false, 100), null), 'written on a task in no channel: that task');

	foreach (array('ws_ai_record_present', 'ws_ai_tk_read') as $function) {
		pg_assert_contains('ws_search_ai_task_reached($asker, ', pg_test_function_source($function), $function);
	}

	$run = pg_test_function_source('ws_ai_tool_run');
	pg_assert_same(3, substr_count($run, 'ws_search_ai_task_reached($asker, '), 'read_task, a search by a word, a note on a task');
	pg_assert_false(strpos($run, 'ws_can_see_task(') !== false, 'no task by the person\'s right alone');
}

// Every reading for a request is made by its asker with the place on them.
function test_workspace_ai_channel_told_one_place()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*_ai.php') as $file) {
		pg_assert_false((bool) preg_match('/^(?! \*).*ws_ai_channel_allowed\(/m', (string) file_get_contents($file)), basename($file) . ' asks through the loop\'s gates');
	}

	// The tool runner puts it on after its refusals, before the first tool.
	$run = pg_test_function_source('ws_ai_tool_run');
	$placed = strpos($run, '$asker = ws_ai_asker($row, $asker);');
	pg_assert_true(($placed !== false) && ($placed < strpos($run, 'ws_ai_note_made_run(')) && ($placed < strpos($run, 'ws_ai_channel_tool_run(')), 'the place before any tool of the site');
	pg_assert_same(array('id' => 5), ws_ai_asker(array('id' => 0), array('id' => 5)), 'no stored request, no answer: no place');

	foreach (array('ws_ai_start', 'ws_ai_propose_bulk', 'ws_ai_images_messages', 'ws_assist_reading_run') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('ws_ai_asker($row', $source, $function);
		pg_assert_false(strpos($source, '$asker = ws_ai_viewer(') !== false, $function . ' takes no asker without a place');
	}
}

// The model hears that something may be left out, never that it was, and
// only where others read; the way to the talk while there can be one.
function test_workspace_ai_channel_told_rule()
{
	$source = pg_test_function_source('ws_ai_answer_readers_rule');
	pg_assert_contains('if (!ws_viewer_answers_others($asker)) {', $source);
	pg_assert_contains('Something may have been left out', $source);
	pg_assert_contains('ws_ai_answer_own_talk_says($row)', $source);
	pg_assert_contains("ws_talk_assistant_on((string) (\$row['agent']", pg_test_function_source('ws_ai_answer_own_talk_says'));
	pg_assert_contains('ws_ai_answer_readers_rule($row, $asker, ', pg_test_function_source('ws_ai_system_prompt'));
	pg_assert_false(ws_viewer_answers_others(array('id' => 5)), 'a person');
	pg_assert_false(ws_viewer_answers_others(workspace_ai_channel_told_asker('own_talk')), 'their own talk');
	pg_assert_true(ws_viewer_answers_others(workspace_ai_channel_told_asker('public')));
}

// A line left out of an answer others read is not out of the person's reach:
// the inbox does not mark it read.
function test_workspace_ai_channel_told_inbox_stays_unread()
{
	pg_assert_contains('if (!empty($hidden) && !ws_viewer_answers_others($viewer)) {', pg_test_function_source('ws_inbox_visible_rows'));
}

// Claude passes its own channel gate, by a task's number as in a list, and
// not Pinegrap AI's: a private channel opened to Claude alone is told.
function test_workspace_ai_channel_told_claude_by_its_own_gate()
{
	workspace_ai_channel_told_load();
	$GLOBALS['wact_running'] = null;
	$sees = function ($place, $channel_id, $task = 0) {
		$asker = workspace_ai_channel_told_asker($place, false, $task);
		$asker['answers_in']['claude'] = true;
		$row = array('id' => 100 + $channel_id, 'channel_id' => $channel_id, 'creator_id' => 5, 'department_id' => 0);

		return array(ws_ai_channel_told_test\ws_can_see_task($asker, $row), ws_ai_channel_told_test\ws_search_ai_task_reached($asker, $row));
	};

	pg_assert_same(array(true, true), $sees('private_model', 3), 'a private channel open to Claude, not to Pinegrap AI');
	pg_assert_same(array(false, false), $sees('public', 2), 'a public one closed to Claude, open to Pinegrap AI');
	pg_assert_same(array(false, false), $sees('public', 3), 'another private channel');
	pg_assert_same(array(true, true), $sees('ai_talk', 3), 'in the own talk');
	pg_assert_same(array(false, false), $sees('ai_talk', 6), 'a channel closed on purpose, in the own talk too');
	pg_assert_same(array(true, true), $sees('', 2, 102), 'the task the request is written on');
	unset($GLOBALS['wact_running']);
}

// read_file and view_image for a stored request, through the tool runner
// itself: the messages (100 + channel a text, 200 + channel a picture) and
// the lookups stand in, the runner, the place and the gates are the real ones.
function workspace_ai_channel_told_files_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	workspace_ai_channel_told_load();
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');

	$source = "namespace ws_ai_channel_told_test;\n"
		. 'function ws_ai_tool_caller() { return null; }'
		. 'function ws_ai_viewer($id) { return array("id" => $id, "role" => 3, "member" => true, "board" => false); }'
		. 'function ws_ai_readable_types($asker) { return array(); }'
		. 'function ws_refs_resolve($asker, $tags) { return array(); }'
		. 'function ws_assistant_window_of($row) { return "channel"; }'
		. 'function ws_ai_draft_reads_window($row) { return ws_channel($row["channel_id"])["kind"] === "assistant"; }'
		. 'function ws_change_channel_outsider($channel) { return $channel["id"] === $GLOBALS["wact_guest"]; }'
		. 'function ws_talk_message_put_away($message, $channel) { return false; }'
		. 'function ws_ai_app() { return array("scopes" => array("workspace:read")); }'
		. 'function ws_ai_vision() { return true; }'
		. 'function ws_message($id) { $text = $id < 200; return array("id" => $id, "channel_id" => $id % 100, "deleted_at" => 0, "file_id" => $id, "file_name" => $text ? "note.txt" : "photo.png"); }'
		. 'function ws_ai_image_candidates_of($message) { return array(array("message_id" => $message["id"], "file_id" => $message["file_id"], "name" => $message["file_name"])); }'
		. 'function ws_ai_image_read($candidate) { return "data:image/png;base64,AA=="; }'
		. 'function ws_file_text_read($id) { return "the words of " . $id; }'
		. 'function ws_ai_file_path($id) { return ""; }'
		. 'function ws_ai_file_read_mark($row, &$state, $id) { }';

	foreach (array('ws_ai_tool_run', 'ws_ai_asker', 'ws_ai_answer_place', 'ws_report_ai_request_channel', 'ws_change_told_channel', 'ws_ai_file_tool_run', 'ws_ai_file_message', 'ws_ai_file_number_says', 'ws_ai_file_channel_reached',
		'ws_search_ai_channel_reached', 'ws_ai_view_image_run', 'ws_ai_image_can_open') as $function) {
		$source .= "\n" . str_replace("'ws_ai_image_read'", "__NAMESPACE__ . '\\ws_ai_image_read'", pg_test_function_source($function));
	}

	eval($source);
}

// The channels whose file the tool gives to a request of this place, by name.
function workspace_ai_channel_told_files($tool, $place, $guest = false, $running = null)
{
	workspace_ai_channel_told_files_load();
	$channels = workspace_ai_channel_told_channels();
	$told = isset($channels[$place]['parent']) ? $channels[$channels[$place]['parent']] : $channels[$place];
	$GLOBALS['wact_running'] = $running;
	$GLOBALS['wact_guest'] = $guest ? $told['id'] : 0;
	$open = array();

	foreach ($channels as $name => $channel) {
		$state = array();
		$message = (($tool === 'read_file') ? 100 : 200) + $channel['id'];
		$answer = ws_ai_channel_told_test\ws_ai_tool_run(array('id' => 9, 'requested_by' => 5, 'channel_id' => $channels[$place]['id']), $state, $tool,
			($tool === 'read_file') ? array('message' => $message) : array('message_id' => $message));

		if (empty($answer['error'])) {
			$open[] = $name;
			pg_assert_same(true, ($tool === 'read_file') ? (strpos(json_encode($answer), 'the words of ' . $message) !== false) : (count($state['images_asked']) === 1), $tool . ' gives the file of ' . $name);
		} else {
			pg_assert_same(($tool === 'read_file') ? 'No file you may read is carried by message ' . $message . '.' : 'Message ' . $message . ' carries no picture you may open (PNG, JPEG, GIF or WebP).', $answer['error'], $name);
			pg_assert_same(array(), $state, $name . ' leaves nothing for the next turn');
		}
	}

	unset($GLOBALS['wact_running'], $GLOBALS['wact_guest']);

	return $open;
}

// A file is given where the words of its channel are: the place's own and
// the public channels' in an answer others read, the place's alone with a
// guest among them.
function test_workspace_ai_channel_told_files_of_other_channels()
{
	$model = array('id' => 7);

	foreach (array('read_file', 'view_image') as $tool) {
		pg_assert_same(array('public', 'public_alone', 'private_ai', 'private_both', 'switched_off', 'ai_talk', 'mailbox'), workspace_ai_channel_told_files($tool, 'ai_talk'), $tool . ': the own talk');
		pg_assert_same(array('public', 'public_alone', 'switched_off'), workspace_ai_channel_told_files($tool, 'public'), $tool . ': a public channel');
		pg_assert_same(array('public', 'public_alone', 'private_both', 'switched_off'), workspace_ai_channel_told_files($tool, 'private_both'), $tool . ': a private channel');
		pg_assert_same(array('public', 'private_thread'), workspace_ai_channel_told_files($tool, 'private_thread', false, $model), $tool . ': a discussion of a private channel');
		pg_assert_same(array('public'), workspace_ai_channel_told_files($tool, 'public', true), $tool . ': a guest in a public channel');
		pg_assert_same(array('private_both'), workspace_ai_channel_told_files($tool, 'private_both', true), $tool . ': a guest in a private channel');
		pg_assert_same(array('private_thread'), workspace_ai_channel_told_files($tool, 'private_thread', true, $model), $tool . ': a guest, a discussion');
	}
}
