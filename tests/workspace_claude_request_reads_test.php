<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the request a general read of Claude's is made for
 * (ws_api_claude_reader(), includes/workspace/api_claude.php): the place it
 * gives the reader, what an id that is not Claude's open request answers,
 * whose own talk is read whole, and the parameter on the routes.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_threads.php');

// The reader in a namespace of its own, over the requests of $GLOBALS['wcrr'].
function workspace_claude_request_reads_viewer($call)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$source = "namespace wcrr_test;\n"
			. 'function api_request_method() { return $GLOBALS["wcrr"]["method"]; }'
			. 'function api_current_route() { return array("path" => $GLOBALS["wcrr"]["path"]); }'
			. 'function api_request_input() { return $GLOBALS["wcrr"]["input"]; }'
			. 'function ws_api_is_claude() { return $GLOBALS["wcrr"]["claude"]; }'
			. 'function ws_api_asked_key() { return $GLOBALS["wcrr"]["claude"] ? "claude" : ""; }'
			. 'function ws_ai_agent_where($agent) { return " AND agent = \'" . $agent . "\'"; }'
			. 'function ws_claude_request_holders($rows, $now) { return array((int) $rows[0]["id"] => $rows[0]["holder"]); }'
			. 'function ws_claude_caller_may($holder, $row, $owner, $device) { return $holder === "routine"; }'
			. 'function ws_request_place($row) { return array("ok" => $row["open"]); }'
			. 'function ws_ai_answer_place($row) { return $row["place"] + array("alone" => false, "channel" => 0, "told" => 0, "outsider" => false, "task" => 0); }'
			. 'function lang($text) { return $text; }'
			. 'function api_fail($status, $code, $message) { throw new \RuntimeException($status . " " . $message); }'
			. 'function db_item($sql) { preg_match("/id = \'(\d+)\'/", $sql, $id); $row = $GLOBALS["wcrr"]["requests"][(int) $id[1]] ?? null;'
			. ' return ($row && ($row["agent"] === "claude") && in_array($row["status"], array("queued", "sent", "running"), true) && (strpos($sql, "agent = \'claude\'") !== false) && (strpos($sql, "\'" . $row["status"] . "\'") !== false)) ? $row : false; }';

		foreach (array('ws_api_asked_own_route', 'ws_api_claude_reader', 'ws_api_claude_unnamed_place', 'ws_api_claude_request_named', 'ws_api_claude_request_text', 'ws_api_claude_read_place') as $function) {
			$source .= "\n" . pg_test_function_source($function);
		}

		eval($source);
	}

	$row = function ($id, $place, $over = array()) {
		return $over + array('id' => $id, 'agent' => 'claude', 'status' => 'running', 'holder' => 'routine', 'open' => true, 'requested_by' => 5, 'place' => $place);
	};
	$GLOBALS['wcrr'] = $call + array('method' => 'GET', 'path' => '/workspace/search', 'claude' => true, 'input' => array(), 'requests' => array(
		11 => $row(11, array('channel' => 30, 'told' => 30)),
		12 => $row(12, array('channel' => 40, 'told' => 40)),
		13 => $row(13, array('alone' => true, 'channel' => 50)),
		14 => $row(14, array('alone' => true, 'channel' => 60), array('requested_by' => 9)),
		21 => $row(21, array('channel' => 30, 'told' => 30), array('status' => 'answered')),
		22 => $row(22, array('channel' => 30, 'told' => 30), array('agent' => 'ai')),
		23 => $row(23, array('channel' => 30, 'told' => 30), array('holder' => 'person')),
		24 => $row(24, array('channel' => 30, 'told' => 30), array('open' => false)),
	));

	try {
		return wcrr_test\ws_api_claude_reader(array('id' => 5, 'member' => true));
	} catch (RuntimeException $error) {
		return $error->getMessage();
	} finally {
		unset($GLOBALS['wcrr']);
	}
}

// The channels an answer read with this request's id draws on.
function workspace_claude_request_reads_channels($request_id)
{
	$viewer = workspace_claude_request_reads_viewer(array('input' => $request_id ? array('request' => $request_id) : array()));
	$out = array();

	foreach (array('public' => array(1, 'public'), 'of 11' => array(30, 'private'), 'of 12' => array(40, 'private'), 'a third' => array(70, 'private'), 'a talk' => array(50, 'assistant'), 'a message' => array(80, 'direct')) as $name => $channel) {
		if (ws_answer_draws_on($viewer['answers_in'], array('id' => $channel[0], 'kind' => $channel[1]))) {
			$out[] = $name;
		}
	}

	return $out;
}

function test_workspace_claude_request_reads_the_place_named()
{
	pg_assert_same(array('public'), workspace_claude_request_reads_channels(0), 'no request named');
	pg_assert_same(array('public', 'of 11'), workspace_claude_request_reads_channels(11));
	pg_assert_same(array('public', 'of 12'), workspace_claude_request_reads_channels(12), 'nothing only the other request\'s place may draw on');
	pg_assert_same(array('public', 'of 11', 'of 12', 'a third', 'a talk', 'a message'), workspace_claude_request_reads_channels(13), 'the owner\'s own talk, whole');
	pg_assert_same(array('public'), workspace_claude_request_reads_channels(14), 'another person\'s talk is not the owner\'s');
}

function test_workspace_claude_request_reads_a_request_that_is_none()
{
	foreach (array(21 => 'closed', 22 => 'Pinegrap AI\'s', 23 => 'held by its asker', 24 => 'its place gone', 99 => 'not there') as $id => $what) {
		pg_assert_contains('404 Not found: without the number of a request', workspace_claude_request_reads_viewer(array('input' => array('request' => $id))), $what . ', in the same words');
	}
}

// A write asks for a request Claude has claimed; one that waits is refused
// as a wrong number is.
function test_workspace_claude_request_reads_a_write_needs_a_claimed_request()
{
	$waiting = array(31 => array('id' => 31, 'agent' => 'claude', 'status' => 'queued', 'holder' => 'routine', 'open' => true, 'requested_by' => 5, 'place' => array('channel' => 30, 'told' => 30)));
	$wrong = workspace_claude_request_reads_viewer(array('method' => 'POST', 'input' => array('request' => 99)));

	pg_assert_same($wrong, workspace_claude_request_reads_viewer(array('method' => 'POST', 'input' => array('request' => 31), 'requests' => $waiting)), 'a write for a request that waits');
	pg_assert_true(is_array(workspace_claude_request_reads_viewer(array('input' => array('request' => 31), 'requests' => $waiting))), 'its read');
	pg_assert_same(11, workspace_claude_request_reads_viewer(array('method' => 'POST', 'input' => array('request' => 11)))['answers_in']['request'], 'a write for a claimed one');
	pg_assert_same(0, workspace_claude_request_reads_viewer(array('method' => 'POST'))['answers_in']['request'], 'a write without one: public channels');
}

// With a guest among the readers the team's channel groups and planning
// board are not reached either.
function test_workspace_claude_request_reads_a_guest_reads_along()
{
	$call = function ($path, $outsider, $method = 'GET') {
		$id = $outsider ? 33 : 32;

		return workspace_claude_request_reads_viewer(array('path' => $path, 'method' => $method, 'input' => array('request' => $id), 'requests' => array(
			$id => array('id' => $id, 'agent' => 'claude', 'status' => 'running', 'holder' => 'routine', 'open' => true, 'requested_by' => 5, 'place' => array('channel' => 30, 'told' => 30, 'outsider' => $outsider)))));
	};

	foreach (array('/workspace/channel-groups', '/workspace/channel-groups/{id}/access', '/workspace/channels/{id}/group', '/workspace/plan', '/workspace/plan-items/{id}') as $path) {
		pg_assert_contains('403 ', $call($path, true, 'POST'), $path);
		pg_assert_true(is_array($call($path, false)), $path . ', the team alone');
	}

	pg_assert_true(is_array($call('/workspace/channels/{id}/messages', true)), 'the place itself');
}

// The version Claude claims with follows the text, so a run on an older text
// reads it anew.
function test_workspace_claude_request_reads_the_version_follows_the_text()
{
	pg_assert_same(substr(sha1(ws_claude_routine_text('https://example.test', '')), 0, 8), ws_claude_instructions_version('https://example.test'));
	pg_assert_contains('A write counts only while', ws_claude_routine_text('https://example.test', ''));
	pg_assert_contains('ws_api_claude_instructions_check(', pg_test_function_source('ws_api_claude_claim'), 'the claim asks for it');
}

function test_workspace_claude_request_reads_who_is_not_touched()
{
	$person = array('id' => 5, 'member' => true);

	pg_assert_same($person, workspace_claude_request_reads_viewer(array('claude' => false)), 'a person signed in through the application, another application');
	pg_assert_same($person, workspace_claude_request_reads_viewer(array('path' => '/workspace/claude/requests/{id}/brief')), 'the routes of a request itself');
	pg_assert_contains('return ws_api_claude_reader($viewer);', pg_test_function_source('ws_api_placed'), 'the one reader every handler takes');
	pg_assert_contains('return ws_api_placed($viewer);', pg_test_function_source('ws_api_viewer'), 'and it takes it by the place of the call');
}

function test_workspace_claude_request_reads_the_parameter()
{
	$named = 0;

	foreach (ws_api_routes() as $route) {
		$param = array_values(array_filter($route['params'], function ($param) {
			return $param['name'] === 'request';
		}));
		$general = !preg_match('#^/workspace/(claude|agent-|canvas/|mcp-servers|personal-plans|(channels|tasks)/\{id\}/changes$)#', $route['path']);

		pg_assert_same($general ? 1 : 0, count($param), $route['id']);
		$named += $general ? 1 : 0;

		if ($general) {
			pg_assert_same(array('query', 'int', false), array($param[0]['in'], $param[0]['type'], !empty($param[0]['required'])), $route['id']);
		}
	}

	pg_assert_true($named > 100, 'every general read and write');

	$text = ws_claude_routine_text('https://example.test', 'v');
	pg_assert_contains('Send request={id}, this request\'s id, in the address of', $text);
	pg_assert_contains('and without it only public channels.', $text, 'and why');
}

// The records of person 5: task and note 1 of a public channel, 2 of the
// channel asked in, 3 of another private channel. 9 is not theirs.
function workspace_claude_request_reads_records()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace wcrr_records_test;\n"
		. 'const TOLD = array(1 => array("id" => 1, "kind" => "public"), 2 => array("id" => 30, "kind" => "private"), 3 => array("id" => 40, "kind" => "private"));'
		. 'function ws_answer_draws_on($place, $channel) { return \ws_answer_draws_on($place, $channel); }'
		. 'function ws_viewer_answers_others($rights) { return \ws_viewer_answers_others($rights); }'
		. 'function lang($text) { return $text; }'
		. 'function ws_note_for($viewer, $id, $need) { return isset(TOLD[$id]) ? array("id" => $id) : null; }'
		. 'function ws_refs_resolve($viewer, $tokens) { $id = $tokens[0]["id"]; $type = $tokens[0]["type"];'
		. ' $of = (($type === "file") && ($id === 2)) ? array("id" => 50, "kind" => "assistant") : (TOLD[$id] ?? null);'
		. ' return array($type . ":" . $id => array("title" => "Secretname", "known" => (($type === "file") && ($id === 1)) || ($of && (!ws_viewer_answers_others($viewer) || ws_answer_draws_on($viewer["answers_in"], $of))))); }';

	foreach (array('ws_ai_kept_from_readers', 'ws_ai_record_refusal', 'ws_ai_job_record_refusal') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

function workspace_claude_request_reads_asker($place)
{
	return array('id' => 5, 'member' => true, 'answers_in' => $place + array('alone' => false, 'channel' => 30, 'told' => 30, 'outsider' => false, 'task' => 0, 'job' => false));
}

// "Remember" lets the talk's words be read for a channel; a record named in
// them is opened there only where every reader of the channel may read it.
function test_workspace_claude_request_reads_a_record_the_talk_names()
{
	workspace_claude_request_reads_records();
	$asker = workspace_claude_request_reads_asker(array());

	foreach (array(1 => false, 2 => false, 3 => true, 9 => false) as $id => $kept) {
		pg_assert_same($kept, wcrr_records_test\ws_ai_kept_from_readers($asker, 'task', $id), 'record ' . $id);
	}

	$refusal = wcrr_records_test\ws_ai_record_refusal($asker, 'task', 3, 'gone')['error'];
	pg_assert_contains('Not everyone who reads this answer may see that record', $refusal);
	pg_assert_contains('can ask you in their own talk', $refusal, 'the way out');
	pg_assert_same(false, strpos($refusal, 'Secretname'), 'never its title');
	pg_assert_same(array('error' => 'gone'), wcrr_records_test\ws_ai_record_refusal($asker, 'task', 9, 'gone'), 'a record the asker may not read is not there');
	pg_assert_same(array('error' => 'gone'), wcrr_records_test\ws_ai_record_refusal(workspace_claude_request_reads_asker(array('alone' => true)), 'task', 3, 'gone'), 'nothing is kept back in the own talk');

	foreach (array('ws_ai_record_present', 'ws_record_ai_note_read', 'ws_record_ai_row_read') as $function) {
		pg_assert_contains('ws_ai_record_refusal($asker, ', pg_test_function_source($function), $function);
	}

	pg_assert_contains('ws_ai_asker($row, $asker)', pg_test_function_source('ws_api_claude_asker'), 'Claude\'s own record route');
}

// A file of a person's own talk with an assistant (here number 2) is read in
// that talk, not for an answer others read: the team's channel and a guest's.
function test_workspace_claude_request_reads_a_file_of_the_talk()
{
	workspace_claude_request_reads_records();

	foreach (array('team' => array(), 'guest' => array('outsider' => true, 'told' => 30)) as $who => $place) {
		$asker = workspace_claude_request_reads_asker($place);
		pg_assert_same(true, wcrr_records_test\ws_ai_kept_from_readers($asker, 'file', 2), $who);
		pg_assert_contains('Not everyone who reads this answer may see that record', wcrr_records_test\ws_ai_record_refusal($asker, 'file', 2, 'gone')['error'], $who);
		pg_assert_same(false, wcrr_records_test\ws_ai_kept_from_readers($asker, 'file', 1), $who . ': a file of the site');
		pg_assert_same(false, wcrr_records_test\ws_ai_kept_from_readers($asker, 'page', 2), $who . ': another kind');
	}

	$alone = workspace_claude_request_reads_asker(array('alone' => true));
	pg_assert_same(false, wcrr_records_test\ws_ai_kept_from_readers($alone, 'file', 2), 'read in the talk');
	pg_assert_same(false, wcrr_records_test\ws_ai_kept_from_readers(array('id' => 5), 'file', 2), 'a reader who writes no answer');
}

// A job says that a record is there and why it was not read.
function test_workspace_claude_request_reads_a_job_says_why()
{
	workspace_claude_request_reads_records();
	$asker = workspace_claude_request_reads_asker(array('job' => true));

	pg_assert_contains('the job did not read it. The flow can report in the record\'s own channel or to a person.', wcrr_records_test\ws_ai_job_record_refusal($asker, 'note', 3));
	pg_assert_contains('The record is gone, or', wcrr_records_test\ws_ai_job_record_refusal($asker, 'note', 9));
	pg_assert_contains('the flow can report in the record\'s own channel', wcrr_records_test\ws_ai_record_refusal($asker, 'note', 3, 'gone')['error']);

	foreach (array('assist_jobs.php', 'assist_claude.php', 'assist_answers.php') as $file) {
		pg_assert_contains('ws_ai_job_record_refusal(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file);
	}
}

// What an answer's reply tells of the record a proposed change is on.
function test_workspace_claude_request_reads_a_change_told()
{
	pg_assert_contains('ws_ai_change_told($asker, $change)', pg_test_function_source('ws_api_claude_cards_told'));
	pg_assert_true(ws_ai_change_told(array('id' => 5), array('type' => 'note', 'record_id' => 3)), 'in the own talk');
	pg_assert_true(ws_ai_change_told(workspace_claude_request_reads_asker(array()), array('type' => 'product', 'record_id' => 3)), 'a record of the shop keeps the asker\'s right');
	pg_assert_true(ws_ai_change_told(workspace_claude_request_reads_asker(array('task' => 3)), array('type' => 'task', 'record_id' => 3)), 'the request\'s own task');
	pg_assert_true(ws_ai_change_told(workspace_claude_request_reads_asker(array()), array('type' => 'task', 'record_id' => 0)), 'a new record');
}

// The rules a write of Claude's keeps besides its place, over a call of
// Claude's that names request $GLOBALS['wcrr_named'].
function workspace_claude_request_reads_writes()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace wcrr_writes_test;\n"
		. 'function api_request_input() { return array("request" => $GLOBALS["wcrr_named"]); }'
		. 'function api_current_route() { return array("params" => $GLOBALS["wcrr_params"]); }'
		. 'function ws_api_is_claude() { return $GLOBALS["wcrr_claude"]; }'
		. 'function ws_api_asked_key() { return ($GLOBALS["wcrr_claude"] ?? true) ? "claude" : ""; }'
		. 'function ws_claude_schema_ready() { return true; }'
		. 'function ws_claude_channel_allowed($channel) { return $channel["id"] !== 6; }'
		. 'function ws_viewer_answers_others($rights) { return \ws_viewer_answers_others($rights); }'
		. 'function lang($text) { return $text; }'
		. 'function api_fail($status, $code, $message) { throw new \RuntimeException($status . " " . $message); }'
		. 'function db_values($sql) { $GLOBALS["wcrr_sql"] = $sql; return array("7"); }';

	foreach (array('ws_api_claude_request_named', 'ws_api_claude_unnamed_place', 'ws_api_claude_request_missing', 'ws_api_claude_request_text', 'ws_api_own_things_stop', 'ws_api_claude_channel_stop', 'ws_claude_running_message_ids') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

function workspace_claude_request_reads_stopped($call)
{
	try {
		$call();
	} catch (RuntimeException $error) {
		return $error->getMessage();
	}

	return '';
}

// A call without the number is told to send it, in words that say nothing of
// what it asked for; a call that names one, another application and a route
// that takes none are told nothing.
function test_workspace_claude_request_reads_names_the_missing_number()
{
	workspace_claude_request_reads_writes();
	$told = function ($named, $claude = true, $params = array(array('name' => 'request'))) {
		$GLOBALS['wcrr_named'] = $named;
		$GLOBALS['wcrr_claude'] = $claude;
		$GLOBALS['wcrr_params'] = $params;

		return wcrr_writes_test\ws_api_claude_request_missing();
	};

	pg_assert_same(wcrr_writes_test\ws_api_claude_request_text(), $told(0), 'the sentence of a wrong number');
	pg_assert_contains('send that number as request and try again', $told(0));
	pg_assert_same('', $told(11), 'named');
	pg_assert_same('', $told(0, false), 'not Claude\'s own key');
	pg_assert_same('', $told(0, true, array()), 'a route that takes no request');
	pg_assert_contains('ws_api_claude_request_missing()', pg_test_function_source('api_fail'), 'every "not found" of the API');
}

// The person's own things: from their own talk alone. A channel closed to
// Claude takes no write of its key.
function test_workspace_claude_request_reads_own_things_and_closed_channels()
{
	workspace_claude_request_reads_writes();
	$own = function ($viewer) {
		return workspace_claude_request_reads_stopped(function () use ($viewer) {
			wcrr_writes_test\ws_api_own_things_stop($viewer);
		});
	};

	pg_assert_same('', $own(array('id' => 5)), 'a person');
	pg_assert_same('', $own(workspace_claude_request_reads_asker(array('alone' => true))), 'their own talk');
	pg_assert_contains('403 ', $own(workspace_claude_request_reads_asker(array())), 'an answer others read');

	$closed = function ($id, $claude) {
		$GLOBALS['wcrr_claude'] = $claude;

		return workspace_claude_request_reads_stopped(function () use ($id) {
			wcrr_writes_test\ws_api_claude_channel_stop(array('id' => $id));
		});
	};

	pg_assert_contains('403 ', $closed(6, true));
	pg_assert_same('', $closed(1, true));
	pg_assert_same('', $closed(6, false), 'another application');

	foreach (array('ws_api_channel_or_404', 'ws_api_label_or_404', 'ws_api_labels_list', 'ws_api_labels_create', 'ws_api_task_fields_channel', 'ws_api_messages_react') as $function) {
		pg_assert_contains('ws_api_claude_channel_stop(', pg_test_function_source($function), $function);
	}

	foreach (array('ws_api_note_groups_create', 'ws_api_note_groups_order', 'ws_api_saved_replies_create') as $function) {
		pg_assert_contains('ws_api_own_things_stop($viewer)', pg_test_function_source($function), $function);
	}

	foreach (array('ws_api_note_groups_own', 'ws_api_note_groups_shared_ids', 'ws_api_note_groups_reached', 'ws_api_note_group_owned_or_404', 'ws_api_saved_reply_or_404', 'ws_api_saved_replies_list', 'ws_api_scheduled_message_mine_or_404') as $function) {
		pg_assert_contains('ws_viewer_answers_others($viewer)', pg_test_function_source($function), $function);
	}
}

// What Claude makes in a channel - a canvas, a live page, an agent question -
// stands under the request it names, not under any other that runs there.
function test_workspace_claude_request_reads_makes_for_the_named_request()
{
	workspace_claude_request_reads_writes();

	foreach (array(11 => true, 0 => false) as $named => $held) {
		$GLOBALS['wcrr_named'] = $named;
		wcrr_writes_test\ws_claude_running_message_ids(30);
		pg_assert_same($held, strpos($GLOBALS['wcrr_sql'], "AND id = '11'") !== false, 'request ' . $named);
	}
}
