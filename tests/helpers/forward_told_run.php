<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What each read of tests/workspace_forward_told_test.php gives an assistant
 * or an agent of the test's messages: the channel, the recap, the memory's
 * decisions, the message search, the request as Pinegrap AI, an agent and the
 * agent of an MCP server are told it, messages that waited together, and the
 * request and the channel over the Site API. Loaded by
 * app_record_names_run.php, which has the database and the tags.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if ((PHP_SAPI !== 'cli') || !class_exists('db', false)) {
	exit;
}

define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'example.com');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

class ForwardToldAnswer extends Exception
{
	public $data;
}

function api_ok($data)
{
	$answer = new ForwardToldAnswer();
	$answer->data = $data;

	throw $answer;
}

function api_time($unix)
{
	return 'T' . (int) $unix;
}

function api_param_int($params, $name, $default = 0)
{
	return (int) ($params[$name] ?? $default);
}

/** The letters of a list off both ends. */
function pg_trim_letters($text, $letters)
{
	return trim($text, $letters);
}

function ws_person_name($id)
{
	return 'Ada';
}

function ws_guest_sender($id)
{
	return array('name' => 'Visitor');
}

function api_current_route()
{
	return array('path' => '/workspace/channels/{id}/context');
}

function api_current_app()
{
	return array('id' => 9, 'owner' => array('id' => 1, 'role' => 0, 'manage_workspace' => 1));
}

function api_fail($status, $code, $message)
{
	throw new RuntimeException($status . ' ' . $message);
}

// The people and the applications of the test, as their accounts read.
function ws_ai_viewer($id)
{
	return $GLOBALS['person'];
}

function ws_change_viewer_for_id($id)
{
	return $GLOBALS['person'];
}

// What the asker's words are judged by: kept as they are handed over.
function ws_ai_request_language($text)
{
	$GLOBALS['forward_told_judged'][] = $text;

	return 'English';
}

function ws_mcp_ask_state($server, $asker, $parts, $request_text)
{
	return array('text' => implode("\n", $parts), 'request' => $request_text);
}

// The shared loop's start: its first two messages, the last request in them.
function ws_ai_start($row)
{
	return array('ok' => true, 'state' => array('messages' => array(array('content' => 'rules'), array('content' => 'brief')), 'request' => 'last'));
}

function ws_agent_request_asker_app()
{
	return null;
}

// Parts of a brief no read here is about.
foreach (array('ws_person_edit_url', 'ws_mcp_ask_problem', 'ws_agent_instructions_brief_line_for', 'ws_agent_report_brief_line', 'ws_ai_team_text', 'ws_ai_moment_line', 'ws_ai_person_clock_line', 'ws_mail_away_timezone') as $function) {
	eval('function ' . $function . "() { return ''; }");
}

foreach (array('ws_brief_people_parts', 'ws_tasks_list', 'ws_ai_briefing_people_parts', 'ws_ai_memory_parts', 'ws_ai_briefing_head', 'ws_agent_brief_tool_lines', 'ws_agent_reach_rows', 'ws_agent_brief_who_wakes_lines',
	'ws_agent_brief_assistants', 'ws_agent_loop_guard_lines', 'ws_ai_briefing_rules', 'ws_talk_screens_parts', 'ws_file_group_brief_lines',
	'ws_file_group_rows', 'ws_file_group_files', 'ws_talk_canvas_no_drawing', 'ws_ai_seen_add', 'ws_agent_waited_wakes') as $function) {
	eval('function ' . $function . '() { return array(); }');
}

foreach (array('pg_user_has_ws_columns' => true, 'ws_ai_channel_allowed' => true, 'ws_ai_schema_ready' => true, 'ws_agent_wake_of' => null, 'ws_talk_questions_on' => false, 'pg_user_id_is_disabled' => false) as $function => $given) {
	eval('function ' . $function . '() { return ' . var_export($given, true) . '; }');
}

foreach (array('forward', 'forward_told', 'rows_ahead', 'request_place', 'channel_memory', 'assistant_memory', 'search_ai', 'api_resources', 'api_requests_read', 'api_claude') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php');

pg_test_functions_define(array(
	'includes/api/auth.php'                              => array('api_current_scopes'),
	'includes/api/manners.php'                           => array('api_route_method'),
	'includes/api/router.php'                            => array('api_request_method'),
	'includes/api/scopes.php'                            => array('api_has_scope'),
	'includes/fn/core.php'                               => array('pg_schema_forget'),
	'includes/fn/ws_file_groups.php'                     => array('ws_file_group_whole'),
	'includes/fn/ws_task_bin.php'                        => array('ws_task_live_sql'),
	'includes/workspace/agent_queue.php'                 => array('ws_agent_brief'),
	'includes/workspace/agent_wait.php'                  => array('ws_agent_waited_present', 'ws_agent_waited_start'),
	'includes/workspace/agents.php'                      => array('ws_channel_agent_row'),
	'includes/workspace/ai_files.php'                    => array('ws_ai_answer_length'),
	'includes/workspace/ai.php'                          => array('ws_ai_briefing', 'ws_ai_channel_context', 'ws_ai_heard_text', 'ws_ai_loop_channel_told', 'ws_ai_test_site', 'ws_message_outside'),
	'includes/workspace/assistant_talk_canvas.php'       => array('ws_talk_canvas_of'),
	'includes/workspace/assistant_talk_canvas_notes.php' => array('ws_talk_canvas_notes_beside'),
	'includes/workspace/assistant_talk_cards.php'        => array('ws_talk_work_file'),
	'includes/workspace/briefing.php'                    => array('ws_recap_transcript'),
	'includes/workspace/calc.php'                        => array('ws_calc_plain'),
	'includes/workspace/eras.php'                        => array('ws_channel_floor'),
	'includes/workspace/guests.php'                      => array('ws_channel_is_guest', 'ws_guests_ready'),
	'includes/workspace/interact.php'                    => array('ws_interact_ready'),
	'includes/workspace/mcp_ask.php'                     => array('ws_mcp_ask_start'),
	'includes/workspace/model_agents.php'                => array('ws_model_running'),
));

/**
 * Every read, once.
 *
 * @param array $ask request, waited (ws_ai_requests rows)
 * @return array
 */
function forward_told_run($ask)
{
	// Whether the workspace is ready is asked with a connection there, once;
	// the application's owner is a member from then on.
	db::$con = true;
	ws_ready(true);
	ws_person_ask_again(1);
	ws_rights(api_current_app()['owner']);
	db::$con = null;

	$viewer = $GLOBALS['person'];
	$channel = ws_channel(1);
	$out = array();
	$read = function ($name, $do) use (&$out) {
		$GLOBALS['forward_told_judged'] = array();
		$before = count(db::$asked);

		try {
			$out[$name] = $do();
		} catch (ForwardToldAnswer $given) {
			$out[$name] = $given->data;
		}

		$out['copies_queries'][$name] = count(preg_grep('/FROM ws_message_forwards/', array_slice(db::$asked, $before)));
		$out['judged'][$name] = $GLOBALS['forward_told_judged'];
	};

	$read('context', function () use ($viewer, $channel) {
		return ws_ai_channel_context($viewer, $channel);
	});
	// The channels whose copies stand in what is told: of the whole read, and of
	// the newest message alone, as a channel's short budget leaves the others out.
	$read('context_from', function () use ($viewer, $channel) {
		$whole = $rest = $decisions = array();
		$short = array(9);
		ws_ai_channel_context($viewer, $channel, 40, 800, 0, '', null, $whole);
		ws_ai_channel_context($viewer, array('id' => 1, 'summary' => '', 'name' => 'sales') + $channel, 1, 400, 1000, '', null, $short);
		ws_ai_channel_context($viewer, $channel, 40, 800, 0, '', '', $rest);
		ws_ai_channel_context($viewer, $channel, 40, 800, 0, '', 'tasks', $decisions);

		return array('whole' => $whole, 'short' => $short, 'rest' => $rest, 'tasks' => $decisions);
	});
	$read('recap', function () use ($viewer, $channel) {
		return implode("\n", ws_recap_transcript($viewer, $channel, 0, 40, 20000));
	});
	$read('memory', function () use ($viewer, $channel) {
		return implode("\n", array_column(ws_assistant_memory_decisions($viewer, $channel)['decisions'], 'body'));
	});
	$read('search', function () use ($viewer) {
		$state = array();

		return ws_search_ai_messages($viewer, $state, array('channel' => 'sales', 'limit' => 20));
	});
	$read('briefing', function () use ($viewer, $ask) {
		return ws_ai_briefing($ask['request'], $viewer, 'ai');
	});
	$read('agent', function () use ($ask) {
		return ws_agent_brief(array('id' => 3, 'name' => 'Helper', 'handle' => 'helper'), $ask['request'], array('workspace:read'));
	});
	$read('mcp', function () use ($viewer, $ask) {
		return ws_mcp_ask_start($ask['request'], $viewer);
	});
	$read('waited', function () use ($ask) {
		return json_decode(ws_agent_waited_start($ask['waited'])['ai_state'], true);
	});
	$read('waited_present', function () use ($viewer, $ask) {
		return ws_agent_waited_present($viewer, $ask['waited'], array('message' => array('text' => '', 'forwards' => array())), true)['message'];
	});
	$read('api_request', function () use ($viewer, $ask) {
		return ws_api_claude_request_present($viewer, $ask['request'])['message'];
	});
	$read('api_context', function () {
		ws_api_channel_context(array('id' => 1));
	});

	return $out;
}
