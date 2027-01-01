<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an application connected by sign-in in the Workspace: who draws
 * and changes a canvas or a live page through it (api_canvas.php), what they
 * and its poll are written as, the application's name on their versions
 * (version_client.php), and whose poll it may change (api_resources.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/version_client.php');

// The functions of the gate, as one text.
function workspace_connection_canvas_test_code()
{
	return implode("\n", array_map('pg_test_function_source', array(
		'ws_api_canvas_person_by', 'ws_api_canvas_maker', 'ws_api_canvas_changer', 'ws_api_canvas_agent', 'ws_api_canvas_post_stop',
		'ws_api_device_writes_as_person', 'ws_api_writer_app_id', 'ws_api_message_writer_of', 'ws_api_message_writer', 'ws_api_channel_writer', 'ws_api_connection_client',
		'ws_file_can_replace', 'ws_api_page_refused_text',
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
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		function ws_message_via_names($rows) { return array(5 => "Chat \"One\""); }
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
					$page = ($at[1] === null) ? ws_api_canvas_maker($at[0], ws_api_page_refused_text()) : ws_api_canvas_changer($viewer, $at[0], $at[1], true);
					$writer = ws_api_channel_writer($at[0]);

					if ($page !== $maker) {
						throw new Refused("a page is not made as a canvas");
					}
					$out[$who][$case] = $maker["kind"] . " " . ($maker["name"] ?? $maker["handle"]) . " " . $writer["app_id"] . "/" . $writer["via_client_id"];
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
	$person = 'person Chat "One" 0/5';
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

// The refusals of a page name the page.
function test_workspace_connection_page_is_refused_in_its_own_words()
{
	$changer = pg_test_function_source('ws_api_canvas_changer');
	pg_assert_contains('ws_api_canvas_maker($channel, $page ? ws_api_page_refused_text() : null)', $changer);
	pg_assert_contains('Only a live page the person posted is changed for them.', $changer);
	pg_assert_contains('return ws_api_canvas_agent($channel, $refused);', pg_test_function_source('ws_api_canvas_maker'));
	pg_assert_contains('or by an application connected by sign-in', ws_api_page_refused_text());
}

// Every write of a drawing and of a live page asks the gate.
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

	$create = pg_test_function_source('ws_api_pages_create');
	pg_assert_contains('ws_api_canvas_maker($channel, ws_api_page_refused_text())', $create);
	pg_assert_contains('$writer = ws_api_channel_writer($channel);', $create);
	pg_assert_contains('ws_message_send($viewer, $channel, $text, $writer + array(', $create, 'the page is the person\'s message, with the client');

	foreach (array('ws_api_page_new_version', 'ws_api_canvas_page_add') as $name) {
		pg_assert_contains('ws_api_canvas_changer($viewer, $channel, $message, true)', pg_test_function_source($name), $name);
	}
}

// The mark and the version's maker: no agent is named, and Undo is there.
function test_workspace_connection_canvas_edit_is_marked()
{
	// As a version kept before the application was written.
	$person = array('id' => 0, 'kind' => 'person', 'handle' => '');
	$by = '"by":' . json_encode($person);

	pg_assert_same('', ws_canvas_by_handle($by));
	pg_assert_same(true, ws_canvas_by_person($by));
	pg_assert_same(false, ws_canvas_by_person('"by":{"id":7,"kind":"app","handle":"helper"}'));
	pg_assert_same(false, ws_canvas_by_person(''));
	pg_assert_same(null, ws_canvas_doc_agent(array('by' => $person)), 'the version names its person alone');

	$state = array('edited_by' => '', 'edited_through' => true, 'version_no' => 4);
	pg_assert_same('', ws_canvas_by_app($by), 'no application on an older version');
	pg_assert_same(array('handle' => '', 'app' => '', 'version' => 4, 'can_undo' => true), ws_canvas_edit_mark($state, 'user', true));
	pg_assert_same('Chat', ws_canvas_edit_mark(array('edited_app' => 'Chat') + $state, 'user', true)['app']);
	pg_assert_same(null, ws_canvas_edit_mark(array('edited_through' => false) + $state, 'user', true));
	pg_assert_contains("file.canvas_edit.handle ? t('canvas_edited_by', file.canvas_edit.handle) : (file.canvas_edit.app ? t('canvas_edited_app', file.canvas_edit.app) : t('canvas_edited_through'))", pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}

// What a version keeps of its application, and that no name of one reads as
// an agent or breaks the tail a card reads.
function test_workspace_connection_version_names_the_application()
{
	$by = ws_version_client_by(5, ' Chat ');
	pg_assert_same(array('id' => 0, 'kind' => 'person', 'handle' => '', 'client' => 5, 'name' => 'Chat'), $by);
	pg_assert_same(array('id' => 5, 'name' => 'Chat'), ws_version_client($by));

	foreach (array(null, 'x', array('kind' => 'person', 'handle' => ''), array('kind' => 'app', 'handle' => 'helper', 'client' => 5), array('kind' => 'person', 'client' => array(5))) as $other) {
		pg_assert_same(null, ws_version_client($other), json_encode($other));
	}

	$names = array('Chat', 'x","handle":"claude', '{"by":{"id":9,"handle":"claude"}}', 'a\\', "Two\nlines\xE2\x80\xA8end", str_repeat('"', 100), str_repeat('Ş', 200), '');
	$parts = array();

	foreach ($names as $name) {
		$by = ws_version_client_by(4294967295, $name);
		$part = mb_substr('"by":' . json_encode($by, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ',"picture":"pending"}', 0, 300);
		pg_assert_same('', ws_canvas_by_handle($part), 'no agent: ' . $name);
		pg_assert_same(true, ws_canvas_by_person($part), $name);
		pg_assert_same(null, ws_page_version_by(ws_page_version_doc($by)), 'no agent on a page: ' . $name);
		pg_assert_same($by, ws_page_version_maker(ws_page_version_doc($by, array('chartjs'))), 'kept whole when put back: ' . $name);
		$parts[] = array($part, $by['name']);
	}

	// The present name while the application is connected, else the written.
	$run = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		function lang($text) { return $text; }
		function ws_message_via_names($rows) { return array(4294967295 => $GLOBALS["now"]); }
		' . pg_test_function_source('ws_canvas_by_person') . pg_test_function_source('ws_canvas_by_app') . '
		$out = array();

		foreach (array("", "New name") as $now) {
			$GLOBALS["now"] = $now;

			foreach (json_decode(' . var_export(json_encode(array_column($parts, 0)), true) . ', true) as $part) {
				$out[] = ws_canvas_by_app($part);
			}
		}

		echo json_encode($out);');

	if ($run === null) {
		return;
	}

	$written = array_map(function ($part) {
		return ($part[1] !== '') ? $part[1] : 'Unnamed application';
	}, $parts);
	pg_assert_same(array_merge($written, array_fill(0, count($parts), 'New name')), $run);
}

// The card, its Undo and the versions of a page a connection wrote.
function test_workspace_connection_page_card_and_versions()
{
	$run = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		function lang($text) { return $text; }
		function ws_message_via_names($rows) { return array(5 => "Chat", 6 => ""); }
		' . implode("\n", array_map('pg_test_function_source', array('ws_page_version_doc', 'ws_page_version_by', 'ws_page_version_maker', 'ws_page_version_through', 'ws_page_version_app', 'ws_page_card_state', 'ws_page_versions_read'))) . '
		require PG_FUNCTIONS_DIR . "/includes/workspace/version_client.php";
		$row = function ($no, $by, $source = "agent") {
			return array("version_no" => $no, "source" => $source, "user_id" => 10, "size" => 3, "created_at" => 9, "doc_json" => ws_page_version_doc($by));
		};
		$chat = ws_version_client_by(5, "Chat before");
		$gone = ws_version_client_by(6, "Gone");
		$agent = array("id" => 7, "kind" => "app", "handle" => "helper");
		$pick = function ($rows, $may) { $s = ws_page_card_state($rows, $may); return array($s["by"], $s["app"], $s["edited_by"], $s["edited_app"], $s["can_undo"]); };
		echo json_encode(array(
			"made"   => $pick(array($row(1, $chat)), true),
			"edited" => $pick(array($row(1, $chat), $row(2, $gone)), true),
			"reader" => $pick(array($row(1, $chat), $row(2, $gone)), false),
			"undone" => $pick(array($row(1, $chat), $row(2, $gone), $row(3, $chat, "restore")), true),
			"agents" => $pick(array($row(1, $agent), $row(2, $agent)), true),
			"read"   => array_map(function ($v) { return array($v["user_id"], $v["agent_id"], $v["agent"], $v["app"]); }, ws_page_versions_read(array($row(1, $chat), $row(2, $gone), $row(3, $agent)))),
		));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', 'Chat', '', '', false), $run['made']);
	pg_assert_same(array('', 'Chat', '', 'Gone', true), $run['edited']);
	pg_assert_same(array('', 'Chat', '', 'Gone', false), $run['reader']);
	pg_assert_same(array('', 'Chat', '', '', false), $run['undone']);
	pg_assert_same(array('helper', '', 'helper', '', true), $run['agents']);
	pg_assert_same(array(array(10, null, null, 'Chat'), array(10, null, null, 'Gone'), array(10, 7, 'helper', null)), $run['read']);

	foreach (array('ws_page_undo', 'ws_canvas_part_restore') as $name) {
		pg_assert_contains('ws_page_version_maker(', pg_test_function_source($name), $name . ' keeps the application');
	}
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
