<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a write of Claude's in a place more people read than the one its
 * request was asked in (includes/workspace/api_claude_wider.php): what
 * carries something, who reads it there, what is refused, and the line it
 * leaves.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_wider.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Channels: 1 public; 30 private (5, 6); 31 private (5); 40 private
// (5, 6, 7); 50 public with a guest; 60 the talk of 5; 33 a discussion of 30.
function workspace_claude_wider_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace wcw_test;\n"
		. 'function lang($text) { return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), array_pad((array) $text["vars"], 2, ""), $text["string"]) : $text; }'
		. 'function api_fail($status, $code, $message, $field = null) { throw new \RuntimeException($status . " " . $code); }'
		. 'function api_dry_run_requested() { return $GLOBALS["wcw"]["dry"]; }'
		. 'function ws_person_name($id) { return "Person " . $id; }'
		. 'function ws_message_system($channel_id, $text) { $GLOBALS["wcw"]["lines"][] = array($channel_id, $text); }'
		. 'function ws_channel($id) { return array("id" => (int) $id, "kind" => in_array((int) $id, array(1, 50), true) ? "public" : (((int) $id === 33) ? "thread" : "private")); }'
		. 'function ws_change_told_channel($channel) { return ($channel["kind"] === "thread") ? ws_channel(30) : $channel; }'
		. 'function ws_change_channel_outsider($channel) { return $channel["id"] === 50; }'
		. 'function db_value($sql) { preg_match("/id = .(\d+)/", $sql, $id); return ((int) $id[1] === 7) ? 0 : 30; }'
		. 'function db_values($sql) { preg_match("/channel_id = .(\d+)/", $sql, $id); $of = array(30 => array(5, 6), 31 => array(5), 40 => array(5, 6, 7)); return $of[(int) $id[1]]; }';

	foreach (array('ws_api_claude_general_memory', 'ws_api_claude_wider_carries', 'ws_api_claude_wider_target', 'ws_api_claude_wider_readers', 'ws_api_claude_wider_stop', 'ws_api_claude_wider_line') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

function workspace_claude_wider_place($channel, $told, $alone = false)
{
	return array('alone' => $alone, 'channel' => $channel, 'told' => $told, 'outsider' => false, 'task' => 0, 'asker' => 5);
}

function test_workspace_claude_wider_who_reads_it_there()
{
	workspace_claude_wider_load();
	$private = workspace_claude_wider_place(30, 30);
	$public = workspace_claude_wider_place(1, 1);
	$talk = workspace_claude_wider_place(60, 0, true);
	$task = workspace_claude_wider_place(0, 0);

	foreach (array(
		array($private, 30, '', 'the place itself'), array($private, 33, '', 'its discussion'), array(workspace_claude_wider_place(33, 30), 30, '', 'from the discussion to its channel'),
		array($private, 31, '', 'fewer people'), array($private, 40, 'team', 'one person more'), array($private, 1, 'team', 'everybody'), array($private, 0, 'team', 'the whole team\'s'),
		array($private, null, '', 'the person\'s own'), array($private, 50, 'outside', 'a guest reads it'),
		array($public, 1, '', ''), array($public, 40, '', 'the team reads the place already'), array($public, 0, '', ''), array($public, 50, 'outside', ''),
		array($talk, 60, '', ''), array($talk, 31, '', 'a channel of the asker alone'), array($talk, 30, 'team', ''), array($talk, 1, 'team', ''),
		array($task, 1, '', 'a task in no channel is the team\'s'),
	) as $case) {
		pg_assert_same($case[2], wcw_test\ws_api_claude_wider_readers($case[0], 5, $case[1]), $case[3] . ' (' . json_encode($case[1]) . ')');
	}
}

// Every general write: one that carries something takes the parameter; a
// tick, a date or a switch does not.
function test_workspace_claude_wider_the_parameter()
{
	$routes = array_column(ws_api_routes(), null, 'id');
	$takes = 0;

	foreach ($routes as $id => $route) {
		$names = array_column($route['params'], 'name');
		$takes += in_array('wider', $names, true) ? 1 : 0;

		if (in_array('wider', $names, true)) {
			pg_assert_true(in_array('request', $names, true) && ($route['method'] !== 'GET') && !empty($route['dry_run']), $id);
		}
	}

	pg_assert_true($takes > 100, 'the writes that carry something');

	foreach (array('workspace.messages.create', 'workspace.messages.forward', 'workspace.notes.word.send', 'workspace.tasks.create', 'workspace.polls.create') as $id) {
		pg_assert_true(isset($routes[$id]) && in_array('wider', array_column($routes[$id]['params'], 'name'), true), $id);
	}

	pg_assert_false(in_array('wider', array_column($routes['workspace.tasks.complete']['params'], 'name'), true), 'a task done');
	pg_assert_false(ws_api_claude_wider_carries($routes['workspace.tasks.update'], array('id' => 3, 'status' => 'done', 'due_date' => '2026-12-28')), 'a status and a date');
	pg_assert_true(ws_api_claude_wider_carries($routes['workspace.tasks.update'], array('id' => 3, 'title' => 'words')));
	pg_assert_true(ws_api_claude_wider_carries($routes['workspace.messages.forward'], array('id' => 1, 'message_ids' => array(9))));
	pg_assert_true(ws_api_claude_wider_carries($routes['workspace.notes.word.send'], array('id' => 4, 'channel_id' => 1)), 'a note sent as a file');
	pg_assert_contains('add wider=true only when the', ws_claude_routine_text('https://example.test', ''));
}

// The general memory is what every assistant reads: written for a request
// alone, and from a place fewer people read the wider write. Entry 7 is a
// general one, 8 of channel 30.
function test_workspace_claude_wider_the_general_memory()
{
	workspace_claude_wider_load();
	$routes = array_column(ws_api_routes(), null, 'id');
	$place = workspace_claude_wider_place(30, 30);
	$stopped = function ($id, $params) use ($routes, $place) {
		$GLOBALS['wcw'] = array('dry' => true, 'lines' => array());

		try {
			wcw_test\ws_api_claude_wider_stop($routes[$id], $params, $place);
		} catch (RuntimeException $error) {
			return $error->getMessage();
		}

		return '';
	};

	pg_assert_same('403 wider_place', $stopped('workspace.memory.general.create', array('title' => 'a', 'body' => 'b')));
	pg_assert_same('403 wider_place', $stopped('workspace.memory.update', array('id' => 7, 'title' => 'a longer name')));
	pg_assert_same('403 wider_place', $stopped('workspace.memory.move_general', array('id' => 8)), 'an entry of the channel moved there');
	pg_assert_same('', $stopped('workspace.memory.move_general', array('id' => 8, 'wider' => true)));
	pg_assert_same('', $stopped('workspace.memory.update', array('id' => 8, 'title' => 'a longer name')), 'the channel\'s own');
	pg_assert_true(in_array('wider', array_column($routes['workspace.memory.move_general']['params'], 'name'), true), 'the parameter is offered');

	foreach (array('workspace.memory.general.create' => array(), 'workspace.memory.move_general' => array('id' => 8), 'workspace.memory.update' => array('id' => 7), 'workspace.memory.delete' => array('id' => 7)) as $id => $params) {
		pg_assert_true(wcw_test\ws_api_claude_general_memory($routes[$id], $params), $id);
	}

	foreach (array('workspace.memory.update' => array('id' => 8), 'workspace.memory.create' => array('id' => 30), 'workspace.memory.mine.create' => array(), 'workspace.memory.general.list' => array(), 'workspace.tasks.create' => array()) as $id => $params) {
		pg_assert_false(wcw_test\ws_api_claude_general_memory($routes[$id], $params), $id);
	}

	pg_assert_contains('ws_api_claude_general_memory($route, $params)', pg_test_function_source('ws_api_claude_asker_stop'), 'refused without a number');
}

function test_workspace_claude_wider_refused_told_and_done()
{
	workspace_claude_wider_load();
	$route = array('path' => '/workspace/channels/{id}/messages', 'params' => array(array('name' => 'id', 'in' => 'path', 'type' => 'int'), array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => 8000), array('name' => 'wider', 'in' => 'query', 'type' => 'bool')));
	$run = function ($place, $params, $dry = false) use ($route) {
		$GLOBALS['wcw'] = array('dry' => $dry, 'lines' => array());

		try {
			wcw_test\ws_api_claude_wider_stop($route, $params + array('text' => 'words'), $place);
		} catch (RuntimeException $error) {
			return $error->getMessage();
		}

		wcw_test\ws_api_claude_wider_line(false);
		wcw_test\ws_api_claude_wider_line(false);

		return $GLOBALS['wcw']['lines'];
	};
	$private = workspace_claude_wider_place(30, 30);

	pg_assert_same('403 wider_place', $run($private, array('id' => 1)));
	pg_assert_same('403 wider_place', $run($private, array('id' => 1), true), 'a rehearsal alike');
	pg_assert_same(array(array(30, 'Claude wrote in <#channel:1> for Person 5, asked here.')), $run($private, array('id' => 1, 'wider' => true)), 'one line where it was asked: where and for whom, never what');
	pg_assert_same(array(), $run($private, array('id' => 1, 'wider' => true), true), 'a rehearsal leaves none');
	pg_assert_same('403 outside_the_team', $run($private, array('id' => 50, 'wider' => true)), 'never outside the team');
	pg_assert_same(array(), $run($private, array('id' => 30)), 'the place itself');
	pg_assert_same(array(), $run(workspace_claude_wider_place(1, 1), array('id' => 40)), 'from a public place');

	$send = pg_test_function_source('api_send');
	pg_assert_true(strpos($send, 'ws_api_claude_wider_line(false)') > strpos($send, 'throw new ApiAnswerCaptured'), 'written when the write went through, not by a rehearsal');
}

// The card that carries such a write: a person presses it every time, at no
// tier at once, and it says who will read it.
function test_workspace_claude_wider_the_card()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_note_kinds.php');
	$source = pg_test_function_source('ws_ai_nk_kinds');
	$kind = substr($source, (int) strpos($source, "\$kinds['channel_message']"));
	pg_assert_contains("'person_only' => true", substr($kind, 0, 1400));
	pg_assert_contains('ws_change_person_only($type, $types)', pg_test_function_source('ws_change_apply'), 'no tier, leave or job applies it');
	pg_assert_false(ws_change_person_only('channel_message', array('channel_message' => array())), 'the mark is what is asked');
	pg_assert_same('', ws_ai_nk_message_warning('channel_note', array()), 'another kind');
	pg_assert_contains('propose it as channel_message', pg_test_function_source('ws_api_claude_wider_stop'));
}
