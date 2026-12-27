<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an application's agent that works only on what it is asked
 * (includes/workspace/api_agent_asked.php): what a general call of its key
 * reaches with a request's number and without one, the channel of a
 * scheduled run, whose rows a read runs with, and the mark on its form.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// One call in a namespace of its own. Channel 1 is public, 2 and 3 private,
// 4 private and not the agent's. Request 11 was asked in channel 2, 12 is a
// wake with no channel. Answers what the call ended with, else the reader.
function workspace_agent_asked_call($over = array())
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$source = "namespace waa_test;\n"
			. 'function lang($text) { return $text; }'
			. 'function ws_api_is_claude() { return false; }'
			. 'function ws_api_asked_agent() { return $GLOBALS["waa"]["marked"] ? array("id" => 9, "handle" => "bot") : null; }'
			. 'function ws_ai_agent_where($agent) { return " AND agent = \'" . $agent . "\'"; }'
			. 'function ws_api_agent_request_reach_stop($agent, $row) {}'
			. 'function ws_request_place($row) { return array("ok" => true); }'
			. 'function ws_ai_answer_place($row) { return array("alone" => false, "channel" => (int) $row["channel_id"], "told" => (int) $row["channel_id"], "outsider" => false, "task" => 0); }'
			. 'function ws_agent_wake_of($row) { return $row["wake"]; }'
			. 'function ws_api_claude_wider_target($route, $params) { return $params["id"] ?? null; }'
			. 'function ws_channel($id) { return array("id" => $id, "kind" => ($id === 1) ? "public" : "private"); }'
			. 'function ws_change_told_channel($channel) { return $channel; }'
			. 'function ws_api_asked_channel_open($agent, $channel) { return $channel["id"] !== 4; }'
			. 'function ws_viewer($user) { return array("id" => 1); }'
			. 'function ws_can_read_channel($viewer, $channel) { return ($viewer["id"] !== 6) || ($channel["id"] === 1); }'
			. 'function ws_ai_viewer($id) { return ($id === 7) ? null : array("id" => $id); }'
			. 'function ws_agent_asked_only($id) { return true; }'
			. 'function ws_agent_request_cancel($id, $reason) { $GLOBALS["waa"]["closed"][] = $id; }'
			. 'function ws_assist_api_job() { return null; }'
			. 'function ws_api_claude_job_stop($route, $params, $named) {}'
			. 'function ws_api_claude_asker_reads($route, $named) {}'
			. 'function ws_api_claude_general_memory($route, $params) { return $route["path"] === "/workspace/memory/general"; }'
			. 'function ws_api_claude_right_stop($route, $params, $asker, $owner) {}'
			. 'function ws_api_claude_wider_stop($route, $params, $place) {}'
			. 'function api_dry_run_requested() { return $GLOBALS["waa"]["dry"]; }'
			. 'function api_current_app() { return array("owner" => array("id" => 1)); }'
			. 'function api_current_route() { return $GLOBALS["waa"]["route"]; }'
			. 'function api_request_method() { return $GLOBALS["waa"]["route"]["method"]; }'
			. 'function api_request_input() { return array("request" => $GLOBALS["waa"]["request"]); }'
			. 'function api_fail($status, $code, $message) { throw new \RuntimeException($status . " " . $code); }'
			. 'function api_fail_validation($message, $field) { throw new \RuntimeException("422 " . $field); }'
			. 'function db_item($sql) { preg_match("/id = \'(\d+)\'/", $sql, $id); return (strpos($sql, "agent:9") !== false) ? ($GLOBALS["waa"]["rows"][(int) $id[1]] ?? false) : false; }'
			. 'function db_value($sql) { if (strpos($sql, "message_id") !== false) { return $GLOBALS["waa"]["rows"][11]["message_id"]; } return $GLOBALS["waa"]["rows"][12]["channel_id"]; }'
			. 'function db($sql) { preg_match("/channel_id = \'(\d+)\'/", $sql, $id); if ($GLOBALS["waa"]["rows"][12]["channel_id"] === 0) { $GLOBALS["waa"]["rows"][12]["channel_id"] = (int) $id[1]; } $GLOBALS["waa"]["wrote"]++; }';

		foreach (array('ws_api_asked_key', 'ws_api_asked_own_route', 'ws_api_claude_reader', 'ws_api_claude_unnamed_place', 'ws_api_claude_open_place', 'ws_api_claude_request_named', 'ws_api_claude_request_text', 'ws_api_claude_asker_stop',
			'ws_api_asked_text', 'ws_api_asked_records_stop', 'ws_api_asked_run_place', 'ws_api_asked_run_rehearsed', 'ws_api_asked_page_stop', 'ws_api_asked_setter_reads', 'ws_api_asked_setter_text', 'ws_api_asked_setter_stop', 'ws_api_asked_asker') as $function) {
			$source .= "\n" . pg_test_function_source($function);
		}

		// Its answers are kept for one request; here every call is one.
		$source .= "\n" . str_replace('static $places = array();', '$places = array();', pg_test_function_source('ws_api_claude_read_place'));
		eval($source);
	}

	$keep = $GLOBALS['waa']['rows'] ?? null;
	$GLOBALS['waa'] = $over + array('marked' => true, 'dry' => false, 'request' => 0, 'path' => '/workspace/channels/{id}/messages', 'method' => 'GET', 'scope' => 'workspace:read', 'id' => 2, 'wrote' => 0,
		'rows' => (!empty($over['same_run']) && $keep) ? $keep : array(
			11 => array('id' => 11, 'channel_id' => 2, 'requested_by' => 5, 'wake' => null),
			12 => array('id' => 12, 'channel_id' => 0, 'requested_by' => 5, 'wake' => array('by' => 0)),
		));
	$GLOBALS['waa']['route'] = array('id' => 'x', 'method' => $GLOBALS['waa']['method'], 'path' => $GLOBALS['waa']['path'], 'scope' => $GLOBALS['waa']['scope'], 'params' => $over['params'] ?? array());

	try {
		waa_test\ws_api_claude_asker_stop($GLOBALS['waa']['route'], array('id' => $GLOBALS['waa']['id']));

		return waa_test\ws_api_claude_reader(array('id' => 1));
	} catch (RuntimeException $error) {
		return $error->getMessage();
	}
}

// Without a number only its own work and the public channels; with one, what
// the request may reach. An application with no mark is as before.
function test_workspace_agent_asked_a_call_reaches_what_its_request_may()
{
	$place = workspace_agent_asked_call()['answers_in'];
	pg_assert_same(array(0, false, 9), array($place['told'], $place['alone'], $place['agent']), 'no number: no private channel');
	$place = workspace_agent_asked_call(array('request' => 11))['answers_in'];
	pg_assert_same(array(2, 11, 5), array($place['told'], $place['request'], $place['asker']), 'the request\'s place');
	pg_assert_same('404 not_found', workspace_agent_asked_call(array('request' => 77)), 'no request of its own');

	foreach (array('/workspace/agent-requests', '/workspace/agent-requests/{id}/answer', '/workspace/agent-wake', '/workspace/agent-door', '/workspace/agent-instructions') as $path) {
		pg_assert_same(array('id' => 1), workspace_agent_asked_call(array('path' => $path)), $path . ' is its own work');
	}

	pg_assert_same(array('id' => 1), workspace_agent_asked_call(array('marked' => false)), 'an application with no mark');
}

function test_workspace_agent_asked_records_need_a_request_and_a_proposal()
{
	$orders = array('path' => '/orders', 'scope' => 'orders:read');

	pg_assert_same('403 request_needed', workspace_agent_asked_call($orders));
	pg_assert_true(is_array(workspace_agent_asked_call($orders + array('request' => 11))), 'for a request');
	pg_assert_same('403 proposal_only', workspace_agent_asked_call($orders + array('request' => 11, 'method' => 'POST')), 'a record is proposed, not written');
	pg_assert_true(is_array(workspace_agent_asked_call(array('path' => '/meta', 'scope' => ''))), 'what every key may ask');
	pg_assert_same(array('id' => 1), workspace_agent_asked_call($orders + array('marked' => false, 'method' => 'POST')), 'an application with no mark');
	pg_assert_contains('Works only on what it is asked', ws_api_asked_text(), 'the sentence names the switch');
}

// The general memory is read without a number and written with one, by the
// rule of Claude's key (workspace_claude_wider_test.php).
function test_workspace_agent_asked_the_memory_is_written_for_a_request()
{
	$memory = array('path' => '/workspace/memory/general', 'id' => 0, 'params' => array(array('name' => 'request')));

	pg_assert_true(is_array(workspace_agent_asked_call($memory)), 'read');
	pg_assert_same('404 not_found', workspace_agent_asked_call($memory + array('method' => 'POST')));
	pg_assert_true(is_array(workspace_agent_asked_call($memory + array('method' => 'POST', 'request' => 11))), 'for a request');
	pg_assert_same(array('id' => 1), workspace_agent_asked_call($memory + array('method' => 'POST', 'marked' => false)), 'an application with no mark');
}

// A live page is made for a request and names the message that asked for it.
function test_workspace_agent_asked_a_page_answers_a_message()
{
	$page = function ($over, $parent_id) {
		workspace_agent_asked_call($over);

		try {
			waa_test\ws_api_asked_page_stop($parent_id);
		} catch (RuntimeException $error) {
			return $error->getMessage();
		}

		return 'made';
	};
	$asked = array('id' => 11, 'channel_id' => 2, 'requested_by' => 5, 'wake' => null, 'message_id' => 8);

	pg_assert_same('403 request_needed', $page(array('id' => 1), 8), 'no number');
	pg_assert_same('422 parent_id', $page(array('request' => 11, 'rows' => array(11 => $asked)), 0));
	pg_assert_same('made', $page(array('request' => 11, 'rows' => array(11 => $asked)), 8));
	pg_assert_same('made', $page(array('request' => 11, 'rows' => array(11 => array('message_id' => 0) + $asked)), 0), 'a run nobody asked by a message');
	pg_assert_same('made', $page(array('marked' => false), 0), 'an application with no mark');
}

// The first private channel a scheduled run names is its place, kept on the
// request; another is refused.
function test_workspace_agent_asked_a_run_works_in_one_private_channel()
{
	$told = function ($over) {
		$answer = workspace_agent_asked_call($over + array('request' => 12));

		return is_array($answer) ? $answer['answers_in']['told'] : $answer;
	};

	pg_assert_same(0, $told(array('id' => 1)), 'a public channel takes no place');
	pg_assert_same(0, $told(array('id' => 4)), 'nor one it is not allowed in');
	pg_assert_same(3, $told(array('id' => 3)), 'the first it names');
	pg_assert_same(3, $told(array('id' => 3, 'same_run' => true)));
	pg_assert_same(3, $told(array('id' => 1, 'same_run' => true)), 'a public one meanwhile');
	pg_assert_same('403 one_private_channel', $told(array('id' => 2, 'same_run' => true)), 'another private one');
	pg_assert_same(2, workspace_agent_asked_call(array('request' => 11, 'id' => 3))['answers_in']['told'], 'a request asked in a channel keeps its own');
	pg_assert_same(2, $told(array('id' => 2, 'dry' => true)), 'a rehearsal is judged there');
	pg_assert_same(0, $GLOBALS['waa']['wrote'], 'and keeps nothing');
	unset($GLOBALS['waa']);
}

// Whoever set the wake reads the channel too, at each run: person 6 is in no
// private channel, 7 is gone.
function test_workspace_agent_asked_the_setter_of_a_wake_reads_the_channel()
{
	$wake = function ($by, $channel_id) {
		return array(12 => array('id' => 12, 'channel_id' => $channel_id, 'requested_by' => 1, 'wake' => array('by' => $by)));
	};
	$told = function ($by) use ($wake) {
		$answer = workspace_agent_asked_call(array('request' => 12, 'rows' => $wake($by, 0)));

		return is_array($answer) ? $answer['answers_in']['told'] : $answer;
	};

	pg_assert_same('403 wake_setter', $told(6), 'not in the channel');
	pg_assert_same('403 wake_setter', $told(7), 'an account that is gone');
	pg_assert_same(0, $GLOBALS['waa']['wrote'], 'the place is not taken');
	pg_assert_same(2, $told(5));
	pg_assert_same(2, $told(0), 'a wake the agent set itself');

	$stop = function ($by, $channel_id, $dry = false) use ($wake) {
		$GLOBALS['waa'] = array('dry' => $dry, 'closed' => array());

		try {
			waa_test\ws_api_asked_setter_stop(array('id' => 9), $wake($by, $channel_id)[12]);
		} catch (RuntimeException $error) {
			return $error->getMessage();
		}

		return '';
	};

	pg_assert_same('403 wake_setter', $stop(6, 2), 'left since');
	pg_assert_same(array(12), $GLOBALS['waa']['closed'], 'closed with the reason');
	pg_assert_same('403 wake_setter', $stop(6, 2, true));
	pg_assert_same(array(), $GLOBALS['waa']['closed'], 'a rehearsal closes nothing');
	pg_assert_same('', $stop(6, 1), 'a public channel');
	pg_assert_same('', $stop(5, 2));
	pg_assert_same('', $stop(6, 0), 'no channel yet');
	unset($GLOBALS['waa']);

	foreach (array('ws_api_agent_request_reach_stop', 'ws_api_agent_request_answer') as $function) {
		pg_assert_contains('ws_api_asked_setter_stop($agent, $row)', pg_test_function_source($function), $function);
	}
}

// Whose right stands beside the owner's: who asked, or who set the wake.
function test_workspace_agent_asked_whose_rights()
{
	$row = function ($wake) {
		return array('id' => 1, 'message_id' => $wake ? 0 : 8, 'agent' => 'agent:9', 'requested_by' => 5, 'ai_state' => $wake);
	};

	pg_assert_same(5, ws_api_asked_asker($row('')), 'who asked');
	pg_assert_same(7, ws_api_asked_asker($row(ws_agent_wake_state('every', '', 1, 7))), 'who set the wake');
	pg_assert_same(0, ws_api_asked_asker($row(ws_agent_wake_state('every', '', 1))), 'a wake it set itself');
}

// The mark: read from the form only where its switch was drawn, on for an
// agent added from now on, off for one with no row.
function test_workspace_agent_asked_the_mark()
{
	pg_assert_same(null, ws_agent_app_setup_posted(array())['asked'], 'no switch on that form');
	pg_assert_same(false, ws_agent_app_setup_posted(array('agent_asked_sent' => '1'))['asked']);
	pg_assert_same(true, ws_agent_app_setup_posted(array('agent_asked_sent' => '1', 'agent_asked' => '1'))['asked']);

	$texts = &pg_config_texts_kept();
	$texts['ws_agent_asked_only_9001'] = '';
	$texts['ws_agent_asked_only_9002'] = '1';
	pg_assert_same(array(false, true, false), array(ws_agent_asked_only(9001), ws_agent_asked_only(9002), ws_agent_asked_only(0)));
	unset($texts['ws_agent_asked_only_9001'], $texts['ws_agent_asked_only_9002']);

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
	pg_assert_contains("if (!\$checked['current'] && (\$saved_id > 0) && ((string) \$checked['values']['kind'] === 'app'))", pg_test_function_source('ws_agents_settings_write'), 'a new application agent has it');
	pg_assert_contains('ws_agent_asked_only_kept($agent)', pg_test_function_source('ws_agent_asked_only_set'), 'the one place turning it off is refused');

	// A paused agent's key is held as well.
	pg_assert_false(strpos(pg_test_function_source('ws_api_asked_agent'), "status = 'active' AND"));
}

function test_workspace_agent_asked_the_brief()
{
	$wake = array('by' => 0);

	pg_assert_contains('send request=12 in the address of every call', ws_agent_asked_brief_lines(array('id' => 12), null, 'sales')[0]);
	pg_assert_same(1, count(ws_agent_asked_brief_lines(array('id' => 12), null, 'sales')));
	pg_assert_contains('This run works in #sales;', ws_agent_asked_brief_lines(array('id' => 12), $wake, 'sales')[1]);
	pg_assert_contains('The first private channel you name', ws_agent_asked_brief_lines(array('id' => 12), $wake, '')[1]);
}

// A person's own note or table, and one shared with them alone, is given to
// no key that is held to its requests; Claude's switch on a channel is asked
// of Claude alone.
function test_workspace_agent_asked_own_things_stay_the_persons()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

	foreach (array('ws_api_note_reachable', 'ws_api_wtable_reachable', 'ws_api_block_reachable') as $function) {
		pg_assert_contains("if (ws_api_asked_key() === '') {", pg_test_function_source($function), $function);
	}

	pg_assert_contains('!ws_api_is_claude() || ws_claude_channel_allowed($channel)', pg_test_function_source('ws_api_asked_in_channel'));
}
