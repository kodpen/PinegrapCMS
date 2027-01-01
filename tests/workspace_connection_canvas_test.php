<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an application connected by sign-in in the Workspace: who draws
 * and changes a canvas through it (api_canvas.php), what its canvas and its
 * poll are written as, and whose poll it may change (api_resources.php).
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

// The functions of the gate, as one text.
function workspace_connection_canvas_test_code()
{
	return implode("\n", array_map('pg_test_function_source', array(
		'ws_api_canvas_person_by', 'ws_api_canvas_maker', 'ws_api_canvas_changer', 'ws_api_canvas_agent', 'ws_api_canvas_post_stop',
		'ws_api_device_writes_as_person', 'ws_api_writer_app_id', 'ws_api_message_writer_of', 'ws_api_message_writer', 'ws_api_channel_writer', 'ws_api_connection_client',
		'ws_file_can_replace',
	)));
}

// Each caller at each canvas: "kind app_id/via" or the refusal's status.
function test_workspace_connection_canvas_who_draws_and_changes()
{
	$run = pg_test_php_run('
		class Refused extends Exception {}
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function api_fail($status, $code, $message) { throw new Refused($status . " " . strtok($message, ".:")); }
		function api_current_device() { return $GLOBALS["device"]; }
		function ws_api_app_id() { return $GLOBALS["app"]; }
		function ws_claude_sessions_ready() { return true; }
		function ws_can_post_channel($viewer, $channel) { return !empty($channel["post"]); }
		function ws_api_is_claude() { return ($GLOBALS["device"] === null) && ($GLOBALS["app"] === 3); }
		function ws_api_claude_write_hold($channel) {}
		function ws_agent_claude_row() { return array("id" => 9, "handle" => "claude"); }
		function ws_api_reaching_agent($channel) { return in_array($GLOBALS["app"], $channel["agents"], true) ? array("id" => 7, "kind" => "app", "handle" => "helper") : null; }
		function ws_message_in_past($message) { return !empty($message["past"]); }
		function api_fail_validation($message) { throw new Refused("422"); }
		' . workspace_connection_canvas_test_code() . '
		$callers = array("connection" => array(array("id" => 1, "oauth_client_id" => 5), 2), "agent_connection" => array(array("id" => 1, "oauth_client_id" => 5), 8),
			"device" => array(array("id" => 1, "oauth_client_id" => 0), 2), "agent_key" => array(null, 8), "other_key" => array(null, 4), "claude" => array(null, 3));
		$viewer = array("id" => 10);
		$open = array("post" => true, "agents" => array(8));
		$mine = array("sender_kind" => "user", "sender_id" => 10);
		$cases = array(
			"draw"   => array($open, null), "closed" => array(array("post" => false) + $open, null),
			"mine"   => array($open, $mine), "hers" => array($open, array("sender_id" => 11) + $mine), "agents" => array($open, array("sender_kind" => "app", "sender_id" => 10)),
			"locked" => array($open, $mine + array("locked" => 1)), "past" => array($open, $mine + array("past" => 1)),
		);
		$out = array();

		foreach ($callers as $who => $caller) {
			list($GLOBALS["device"], $GLOBALS["app"]) = $caller;

			foreach ($cases as $case => $at) {
				try {
					ws_api_canvas_post_stop($viewer, $at[0]);
					$maker = ($at[1] === null) ? ws_api_canvas_maker($at[0]) : ws_api_canvas_changer($viewer, $at[0], $at[1]);
					$writer = ws_api_channel_writer($at[0]);
					$out[$who][$case] = $maker["kind"] . " " . $maker["handle"] . " " . $writer["app_id"] . "/" . $writer["via_client_id"];
				} catch (Refused $refused) {
					$out[$who][$case] = $refused->getMessage();
				}
			}
		}

		echo json_encode($out);');

	if ($run === null) {
		return;
	}

	$closed = '403 You cannot post in that channel';
	$person = 'person  0/5';
	$not_mine = '403 Only a canvas the person posted is changed for them';
	pg_assert_same(array('draw' => $person, 'closed' => $closed, 'mine' => $person, 'hers' => $not_mine, 'agents' => $not_mine, 'locked' => $not_mine, 'past' => '422'), $run['connection'], 'for its person, on their own canvas');

	foreach (array('agent_connection' => 'app helper 8/0', 'agent_key' => 'app helper 8/0', 'claude' => 'claude claude 3/0') as $who => $agent) {
		pg_assert_same(array('draw' => $agent, 'closed' => $closed, 'mine' => $agent, 'hers' => $agent, 'agents' => $agent, 'locked' => $agent, 'past' => $agent), $run[$who], $who . ' goes on as the agent');
	}

	foreach (array('device', 'other_key') as $who) {
		pg_assert_same('403 A canvas is drawn here by an agent of the channel or by an application connected by sign-in', $run[$who]['draw'], $who);
		pg_assert_same($run[$who]['draw'], $run[$who]['mine'], $who . ' changes none');
	}
}

// Every write of a drawing asks the gate; a live page asks for an agent.
function test_workspace_connection_canvas_routes_ask_the_gate()
{
	pg_assert_contains('ws_api_canvas_maker($channel)', pg_test_function_source('ws_api_canvases_create'));
	pg_assert_contains('$writer + array(\'parent_id\' => $parent_id)', pg_test_function_source('ws_api_canvases_create'), 'written as the person, with the client');
	pg_assert_contains('ws_api_canvas_changer($viewer, $channel, $message)', pg_test_function_source('ws_api_canvas_edit_target'));
	pg_assert_contains("ws_api_canvas_edit_target(\$viewer, \$params['id'], false)", pg_test_function_source('ws_api_canvas_save'), 'a save leaves the canvas as it is');
	pg_assert_contains('ws_api_canvas_changer($viewer, $channel, $message)', pg_test_function_source('ws_api_canvas_drawing_add'));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas_starts.php');
	pg_assert_contains('ws_api_canvas_changer($viewer, $channel, $message)', pg_test_function_source('ws_api_canvas_new_version'));

	foreach (array('ws_api_canvases_create', 'ws_api_canvas_edit_target', 'ws_api_canvas_one_write_target') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_true(strpos($source, 'ws_api_channel_or_404(') < strpos($source, 'ws_api_canvas_post_stop($viewer, $channel)'), $name . ': the channel, then the right to write in it');
	}

	foreach (array('ws_api_pages_create', 'ws_api_page_new_version', 'ws_api_canvas_page_add') as $name) {
		pg_assert_contains('ws_api_canvas_agent($channel, ws_api_page_refused_text())', pg_test_function_source($name), $name);
	}
}

// The mark and the version's maker: no agent is named, and Undo is there.
function test_workspace_connection_canvas_edit_is_marked()
{
	$by = '"by":' . json_encode(ws_api_canvas_person_by());

	pg_assert_same('', ws_canvas_by_handle($by));
	pg_assert_same(true, ws_canvas_by_person($by));
	pg_assert_same(false, ws_canvas_by_person('"by":{"id":7,"kind":"app","handle":"helper"}'));
	pg_assert_same(false, ws_canvas_by_person(''));
	pg_assert_same(null, ws_canvas_doc_agent(array('by' => ws_api_canvas_person_by())), 'the version names its person alone');

	$state = array('edited_by' => '', 'edited_through' => true, 'version_no' => 4);
	pg_assert_same(array('handle' => '', 'version' => 4, 'can_undo' => true), ws_canvas_edit_mark($state, 'user', true));
	pg_assert_same(null, ws_canvas_edit_mark(array('edited_through' => false) + $state, 'user', true));
	pg_assert_contains("file.canvas_edit.handle ? t('canvas_edited_by', file.canvas_edit.handle) : t('canvas_edited_through')", pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}

// A connection's poll is its person's; one asked before the client was kept
// on it is the sign-in application's, for that person alone.
function test_workspace_connection_poll_is_whose()
{
	$poll = array('created_by' => 10);
	$own = array('sender_kind' => 'user', 'sender_id' => 10, 'via_client_id' => 5);
	$old = array('sender_kind' => 'app', 'sender_id' => 2, 'via_client_id' => 0);

	pg_assert_same(true, ws_api_poll_asked_by($poll, $own, 2, 5, 10));
	pg_assert_same(false, ws_api_poll_asked_by($poll, $own, 2, 6, 10), 'another application of the same person');
	pg_assert_same(false, ws_api_poll_asked_by($poll, $own, 2, 5, 11), 'another person');
	pg_assert_same(false, ws_api_poll_asked_by($poll, array('via_client_id' => 0) + $own, 2, 5, 10), 'what the person asked in the panel');
	pg_assert_same(true, ws_api_poll_asked_by($poll, $old, 2, 5, 10));
	pg_assert_same(false, ws_api_poll_asked_by($poll, $old, 2, 5, 11));
	pg_assert_same(true, ws_api_poll_asked_by($poll, $old, 2, 0, 11), 'an application key: its application\'s');
	pg_assert_same(false, ws_api_poll_asked_by($poll, $own, 2, 0, 10), 'a key never takes a connection\'s');
	pg_assert_same(false, ws_api_poll_asked_by($poll, $old, 0, 0, 10), 'a devices session goes by the person\'s own rights');
	pg_assert_same(false, ws_api_poll_asked_by($poll, null, 2, 5, 10));

	$create = pg_test_function_source('ws_poll_create');
	pg_assert_contains("array('app_id' => \$app_id, 'via_client_id' => \$via_client_id)", $create);
	pg_assert_contains('if (ws_message_by_app($app_id, $via_client_id)) {', $create, 'rings the people asked');
	pg_assert_contains('((int) $via_client_id > 0) ? 0 : $as_app, $via_client_id)', pg_test_function_source('ws_poll_ask_again'), 'asked again as the person\'s');
}

// A message written as the connections' application keeps the client.
function test_workspace_connection_message_keeps_the_client()
{
	$run = pg_test_php_run('
		function api_current_device() { return $GLOBALS["device"]; }
		function ws_api_app_id() { return 2; }
		function ws_proposal_sender($sender, $agent) { return array("name" => $agent) + $sender; }
		' . pg_test_function_source('ws_api_connection_client') . pg_test_function_source('ws_message_client_sender') . '
		$out = array();

		foreach (array(array("oauth_client_id" => 5), array("oauth_client_id" => 0), null) as $one) {
			$GLOBALS["device"] = $one;
			$out[] = ws_api_connection_client(2) . "," . ws_api_connection_client(4) . "," . ws_api_connection_client(0);
		}

		$app = array("name" => "Sign-in");
		$out[] = ws_message_client_sender(array("via_client_id" => 5), $app)["name"];
		$out[] = ws_message_client_sender(array("via_client_id" => 0), $app)["name"];
		$out[] = ws_message_client_sender(array("via_client_id" => 5), $app + array("agent" => true))["name"];
		echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('5,0,0', '0,0,0', '0,0,0', 'oauth:5', 'Sign-in', 'Sign-in'), $run);
}

// A table's card names the application it was made through; one made in the
// panel names none.
function test_workspace_connection_table_card_names_the_client()
{
	foreach (array('a connection' => array(5, 5), 'no connection' => array(0, 0), 'the panel' => array(null, 0)) as $case => $at) {
		$run = pg_test_php_run('
			define("WS_WTABLE_CARD_REF", "table");
			' . (($at[0] === null) ? '' : 'function ws_api_message_writer() { return array("app_id" => 0, "via_client_id" => ' . $at[0] . '); }') . '
			function ws_wtable_card_words($table) { return "card"; }
			function ws_message_send($viewer, $channel, $body, $options = array()) { $GLOBALS["via"] = $options["via_client_id"]; return array("ok" => true, "message_id" => 7); }
			function db($sql) {}
			' . pg_test_function_source('ws_wtable_card_write') . '
			$got = ws_wtable_card_write(array("id" => 1), array("id" => 2), array("id" => 3));
			echo json_encode(array($via, $got["message_id"]));');

		if ($run === null) {
			return;
		}

		pg_assert_same(array($at[1], 7), $run, $case);
	}
}
