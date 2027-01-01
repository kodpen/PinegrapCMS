<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the steps of an assistant's request (ws_ai_step(),
 * includes/workspace/ai.php): it asks its rights anew before a model call,
 * before a tool round and before its answer. The loop and the functions that
 * answer for a person, a place and a note's lock run themselves, on an
 * SQLite database; only the model and the tools are stood in for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $scenario in a process of its own, with the loop over an SQLite
 * database.
 *
 * People: 1 asks, 2 is a colleague and owns notes 20 and 21 and the
 * assistant's application, 3 is a colleague; all of the user role with the
 * team's right. Channel 10 is private (1 and 2 in it), 11 public, 12 the
 * talk of 1 with Pinegrap AI. Task 30 is of channel 10. Note 20 is shared
 * with 1. 4 and 5 are staff, and channel 13 is private with 3 in it alone.
 * Flow 40 and table 50 are of 4 and shared with 1.
 *
 * $model is the script of the model: for each call the tools it asks for
 * ("read" reads channel 10 and note 20 as the tools do, "look" channel 13,
 * "shared" flow 40 and table 50, "start" asks to run flow 40), or words;
 * array('finish', 'calls') gives the calls with their raw arguments and the
 * reason the turn ended. $during
 * holds SQL run while call n is under way, $after_tool the same for tool n.
 *
 * @param string $scenario
 * @return array|null null without SQLite
 */
function workspace_request_steps_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array(
		'access.php'       => array('ws_person_key', 'ws_person_ask_again', 'ws_request_carry', 'ws_request_carried', 'ws_audit_open', 'ws_channel_has_staff', 'ws_members_among', 'ws_rights', 'ws_rights_is_member', 'ws_rights_team_replies', 'ws_lead_task_departments', 'ws_can_read_channel', 'ws_channel', 'ws_rows_ahead_store', 'ws_row_ahead', 'ws_channel_rows_held', 'ws_channels_by_ids', 'ws_channels_hold', 'ws_channel_membership', 'ws_channel_membership_rows', 'ws_channel_membership_forget', 'ws_channels_can_read_ahead', 'ws_can_see_task', 'ws_task_assignee_ids', 'ws_channel_is_assistant_talk', 'ws_talk_assistant_on', 'ws_user_may_use_assistants', 'ws_assistants_right_verdict', 'ws_talk_read_verdict'),
		'flow_shares.php'  => array('ws_flow_share_reach_holds', 'ws_flow_share_cache', 'ws_flow_share_rows_prime', 'ws_flow_share_rows', 'ws_flow_share_owner_kind', 'ws_flow_share_reach', 'ws_flow_channel_readable', 'ws_flow_share_channel_readable'),
		'flow_member.php'  => array('ws_flow_builder_kind', 'ws_flow_owner_builder_kind', 'ws_flow_builder', 'ws_flow_owner_disabled'),
		'flow_runs.php'    => array('ws_flow_run_start_check', 'ws_flow_advance', 'ws_flow_advance_boxes', 'ws_flow_steps_recheck'),
		'wtables.php'      => array('ws_wtable_owner_present'),
		'frame.php'        => array('ws_viewer', 'ws_viewer_rights'),
		'notes.php'        => array('ws_note', 'ws_note_access', 'ws_note_access_of', 'ws_note_shares_map', 'ws_note_channel_of'),
		'note_lock.php'    => array('ws_note_lock_row', 'ws_note_lock_has', 'ws_note_behind_lock', 'ws_note_locked_by_owner'),
		'tasks.php'        => array('ws_task', 'ws_task_assignees_map'),
		'messages.php'     => array('ws_item_of'),
		'agent_wait.php'   => array('ws_agent_waited_of'),
		'agent_shown.php'  => array('ws_agent_request_parse'),
		'assistant_talk_told.php' => array('ws_talk_asker_reads'),
		'ai.php'           => array('ws_ai_step', 'ws_ai_request_turns', 'ws_ai_viewer', 'ws_ai_owner', 'ws_ai_save', 'ws_ai_finish_fail', 'ws_ai_turn_order', 'ws_ai_channel_allowed', 'ws_ai_loop_channel_allowed', 'ws_ai_switched_off'),
		'./access.php'     => array('ws_talk_model_rows', 'ws_talk_model_id', 'ws_talk_closed_reason', 'ws_talk_closed_sentence', 'ws_assistants_off_note'),
		'model_agents.php' => array('ws_model_running', 'ws_model_run_as', 'ws_model_channel_allowed'),
		'delegation.php'   => array('ws_task_delegation_told'),
		'mcp_agent.php'    => array('ws_mcp_agent_context', 'ws_mcp_agent_post', 'ws_mcp_agent_fail'),
	) as $file => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);

		foreach ($names as $name) {
			pg_assert_same(1, preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file);
			$sources .= ($match[0] ?? '') . "\n";
		}
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/site_keeper_number.php';
define('WS_AI_MAX_STEPS', 8);
define('WS_AI_MAX_ATTEMPTS', 3);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$affected = 0;
$queries = 0;
$log = array();
$model = array();
$during = array();
$after_tool = array();
$calls = 0;
$tools = 0;
$running = null;
class db { public static $con = null; }
function affected() { return $GLOBALS['affected']; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql)
{
	$GLOBALS['queries']++;
	$result = $GLOBALS['pdo']->query($sql);
	$GLOBALS['affected'] = $result->rowCount();
	return $result;
}
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function outside($sql) { if ($sql) { $GLOBALS['pdo']->exec($sql); } }
function pg_schema_has($table, $column = '') { return true; }
function pg_load_user_row($id) { return db_item("SELECT user_id AS id, user_role AS role, manage_workspace, 0 AS manage_workspace_assign, 0 AS manage_workspace_board, 0 AS manage_workspace_settings FROM user WHERE user_id = " . (int) $id); }
function pg_user_id_is_disabled($id) { return (int) db_value("SELECT user_disabled_at FROM user WHERE user_id = " . (int) $id) > 0; }
function pg_row_own_name($name, $id) { return $name; }
function pg_announce($event, $payload) {}
function pg_design_ai_user_may($user) { return $user['role'] <= 1; }
function ws_ready() { return true; }
function ws_design_ai() { return false; }
function ws_notes_ready() { return true; }
function ws_note_channel_owner_ready() { return true; }
function ws_note_lock_ready() { return true; }
function ws_team_replies_column() { return false; }
function ws_flow_shares_ready() { return true; }
function ws_change_viewer_for_id($id) { $row = pg_load_user_row($id); return $row ? ws_viewer($row) : null; }
function ws_can_post_channel($viewer, $channel) { return ws_can_read_channel($viewer, $channel); }
function ws_talk_can_read($rights, $channel) { return ws_talk_asker_reads($rights, $channel); }
function ws_task_live_sql() { return 'deleted_at = 0'; }
function ws_task_event_payload($task, $people) { return array(); }
function ws_task_run_key($row) { return $row['agent']; }
function ws_digest_ai_is_request($row) { return $row['note_text'] === '(daily summary)'; }
function ws_ai_app() { return db_item("SELECT ws_ai_app_id AS id, 2 AS owner_user_id FROM config WHERE ws_ai_app_id > 0"); }
function ws_ai_config($fresh = false) { return array('enabled' => true); }
function ws_ai_ready($fresh = false) { return (int) db_value("SELECT ws_ai_enabled FROM config") === 1; }
function ws_ai_request_row($id) { return db_item("SELECT * FROM ws_ai_requests WHERE id = " . (int) $id); }
function ws_ai_loop_sentence($which) { return 'sentence ' . $which; }
function ws_ai_start($row) { return array('ok' => true, 'error' => '', 'state' => array('messages' => array(array('role' => 'user', 'content' => 'Ask')))); }
function ws_ai_model() { return 'stand-in'; }
if (!function_exists('ws_ai_tools_offered')) { function ws_ai_tools_offered($row, $state) { return array(); } }
function ws_ai_step_room($state, $tools) { return 100; }
function ws_ai_answer_rest_told($tools) { return $tools; }
function ws_ai_answer_shaped($name, $args, $data) { return $data; }
function ws_side_read_hint($row, &$state, $name, $args, $result) { return ''; }
function ws_ai_call_timeout() { return 60; }
function ws_ai_http($method, $path, $payload, $timeout)
{
	$n = ++$GLOBALS['calls'];
	$GLOBALS['log'][] = 'model ' . $n;
	$GLOBALS['payloads'][$n] = $payload;
	$said = $GLOBALS['model'][$n - 1] ?? array('answer');
	outside($GLOBALS['during'][$n] ?? '');
	if (isset($said['calls'])) {
		foreach ($said['calls'] as $i => $call) { $said['calls'][$i] = array('id' => $n . '_' . $i, 'function' => array('name' => $call[0], 'arguments' => $call[1])); }
		return array('http' => 200, 'json' => array('choices' => array(array('finish_reason' => $said['finish'], 'message' => array('content' => '', 'tool_calls' => $said['calls'])))));
	}
	$calls = array();
	foreach ((array) $said as $i => $name) { $calls[] = array('id' => $n . '_' . $i, 'function' => array('name' => $name, 'arguments' => '{"text":"Done"}')); }
	return array('http' => 200, 'json' => array('choices' => array(array('message' => is_string($said) ? array('content' => $said) : array('content' => '', 'tool_calls' => $calls)))));
}
function ws_ai_response_problem($response) { return ''; }
function ws_ai_quota_step_end($row, $state, $problem) { return ''; }
function ws_ai_clean($text) { return trim($text); }
if (!function_exists('ws_tokens')) { function ws_tokens($body) { return array(); } }
function ws_ai_text_calls($text) { return array(); }
function ws_ai_mentions_tools($text) { return false; }
function ws_ai_text_answer($text) { return $text; }
function ws_ai_holds_answer($name, $result) { return false; }
function ws_ai_file_parts_flush(&$state) {}
function ws_ai_tool_message($id, $data, $note = '', $most = 12000) { return array('role' => 'tool', 'tool_call_id' => $id, 'content' => json_encode($data) . $note); }
function ws_ai_permission_tool_run($row, &$state, $name, $args)
{
	$n = ++$GLOBALS['tools'];
	if ($name === 'look') {
		// Once as the tools are given the person, once read by the id alone.
		$looked = ws_can_read_channel(ws_ai_viewer((int) $row['requested_by']), ws_channel(13)) || ws_can_read_channel(ws_change_viewer_for_id((int) $row['requested_by']), ws_channel(13));
		$GLOBALS['log'][] = 'look ' . $n . ':' . ($looked ? ' channel' : '');
		outside($GLOBALS['after_tool'][$n] ?? '');
		return array('look' => $n);
	}
	if ($name === 'shared') {
		$reach = ws_flow_share_reach(ws_ai_viewer((int) $row['requested_by']), array('id' => 40, 'owner_id' => 4));
		$GLOBALS['log'][] = 'shared ' . $n . ':' . $reach['person'] . (ws_wtable_owner_present(4) ? ' table' : '');
		outside($GLOBALS['after_tool'][$n] ?? '');
		return array('shared' => $n);
	}
	if ($name === 'start') {
		$check = ws_flow_run_start_check(ws_ai_viewer((int) $row['requested_by']), array('id' => 40, 'owner_id' => 4, 'status' => 'live', 'version_id' => 1));
		$GLOBALS['log'][] = 'start ' . $n . ': ' . ($check['ok'] ? 'ok' : $check['error']);
		outside($GLOBALS['after_tool'][$n] ?? '');
		return array('start' => $n);
	}
	if ($name === 'page_set') {
		$state['proposals']['pages'][] = array('page_id' => 7);
		return array('changed' => 1);
	}
	$asker = ws_ai_viewer((int) $row['requested_by']);
	$note = ws_note(20);
	$GLOBALS['log'][] = $name . ' ' . $n . ':' . ($asker ? 'person' : '') . (($asker && ws_can_read_channel($asker, ws_channel(10))) ? ' channel' : '')
		. (($asker && (ws_note_access($asker, $note) !== '') && !ws_note_locked_by_owner($note)) ? ' note' : '');
	outside($GLOBALS['after_tool'][$n] ?? '');
	return array('read' => $n);
}
define('WS_FLOW_BUDGET_TICK', 5);
define('WS_FLOW_BUDGET_JOB', 50);
define('WS_FLOW_ADVANCE_MAX', 5);
define('WS_FLOW_LOOKS_TICK', 5);
define('WS_FLOW_BOXES_PER_RUN', 5);
define('WS_FLOW_RECHECK', 3600);
$boxes = array();
$looks = array();
function ws_flows_ready() { return true; }
function ws_scheduled_ready() { return true; }
function ws_flow_access($viewer, $flow) { return ws_flow_share_reach($viewer, $flow)['person']; }
function ws_flow_refusal($error, $status = 409, $field = '') { return array('ok' => false, 'error' => $error); }
function ws_flow_start_token_valid($token) { return false; }
function ws_flow_run($id) { return null; }
function ws_flow_version($id) { return array('id' => 1, 'n' => 1); }
function ws_flow_graph_of($version) { return $version['graph'] ?? array(); }
function ws_flow_trigger_node($graph) { return array('id' => 'a', 'kind' => 'manual'); }
function ws_flow_member_starter_refusal($kind, $owner_id, $starter_id) { return ''; }
function ws_flow_member_starts_check($owner) { return ''; }
function ws_flow_start_refusal($open, $recent) { return ''; }
function ws_flow_steps_stale($only) {}
function ws_flow_runs_heal($id) {}
function ws_flow_looks_due($only) { $looks = $GLOBALS['looks']; $GLOBALS['looks'] = array(); return array('own' => $looks, 'hourly' => array()); }
function ws_flow_steps_ready($only, $full) { $boxes = $GLOBALS['boxes']; $GLOBALS['boxes'] = array(); return $boxes; }
function ws_flow_step_claim($row) { return true; }
function ws_flow_step_claimed($row, $now) { return $row; }
// A box and a look at a waiting one, reading channel 13 as the flow's owner does.
function ws_flow_step_reads($step, $as)
{
	$owner = ws_change_viewer_for_id($step['actor_id']);
	$GLOBALS['log'][] = $as . ' of ' . $step['actor_id'] . ':' . (ws_can_read_channel($owner, ws_channel(13)) ? ' channel' : '') . (ws_flow_channel_readable($owner, 13) ? ' readable' : '');
}
function ws_flow_step_run($step) { ws_flow_step_reads($step, 'box'); }
function ws_flow_step_recheck($step) { ws_flow_step_reads($step, 'look'); return true; }
// Unless the scenario brings the real one (workspace_request_steps_pair_run()).
if (!function_exists('ws_ai_finish_answer')) { function ws_ai_finish_answer($row, $state, $text, $steps, $content = '', $id = '', $said = null)
{
	$GLOBALS['log'][] = 'answered';
	db("UPDATE ws_ai_requests SET status = 'answered' WHERE id = " . $row['id'] . " AND status = 'running'");
	return 'done';
} }
function ws_model_test_passed($assistant, $part = '') { return (int) db_value("SELECT COUNT(*) FROM ws_model_tests" . (($assistant !== '') ? " WHERE assistant = '" . e($assistant) . "'" : '')) > 0; }
function ws_ai_test_site($row = array(), $set = null) { return false; }
function ws_model_agent_row($id) { return db_item("SELECT * FROM ws_agents WHERE id = " . (int) $id); }
function ws_model_agent_missing($agent) { return ($agent['status'] === 'active') ? '' : 'off'; }
function ws_model_channel_verdict($channel, $reach) { return true; }
function ws_agent_reach_row($channel, $id) { return null; }
function ws_talk_job_settle($row) {}
function ws_talk_job_settled($row) {}
function ws_talk_job_answered($row, $more) {}
function ws_talk_work_tool($row, $name, $args, $result) {}
// No line written meanwhile, unless the scenario brings the work file.
if (!function_exists('ws_talk_work_file')) { function ws_talk_work_file($id) { return array(); } }
function ws_assistant_writer($owner, $asker, $channel) { return $owner ? $owner : $asker; }
function ws_talk_answer_send($writer, $channel, $row, $text, $options) { $GLOBALS['log'][] = 'line: ' . $text; return array('ok' => true, 'message_id' => 900); }
function ws_ai_note_failed($row, $reason, $options) { if ($row['note_id'] > 0) { $GLOBALS['log'][] = 'note told'; } }
function ws_assist_turns($row) { return 8; }
// The job here is neither at its budget nor at its last turn.
function ws_assist_turn_ends() { return false; }
function ws_assist_request_failed($row, $reason) { $GLOBALS['log'][] = 'job told'; }
function ws_ai_react($id, $emoji, $on) {}
function ws_mcp_server($id) { return array('id' => $id, 'alias' => 'helper'); }
function ws_mcp_agent_problem($server, $asker, $channel_id = 0, $task_id = 0) { return ''; }
function ws_mcp_agent_drop_pending($row, $reason) {}
function ws_mcp_agent_touch($row) {}
function ws_mcp_agent_neutral($answer, $room) { return $answer; }
function ws_mcp_agent_answer_body($alias, $tool, $answer) { return $answer; }
function ws_message($id) { return db_item("SELECT * FROM ws_messages WHERE id = " . (int) $id); }
function ws_message_touch($id) {}
function ws_message_send($viewer, $channel, $body, $options) { $GLOBALS['log'][] = 'posted'; return array('ok' => true, 'message_id' => 901); }
function ws_task_delegation_answer($row, $text) { $GLOBALS['log'][] = 'kept on the task'; return true; }
function ws_task_number($id) { return 'T' . $id; }
function log_activity($text, $user = '') {}
function ws_notify($user, $kind, $data) { $GLOBALS['log'][] = $kind . ' to ' . $user; }
function ws_notify_reader($user, $kind, $data) { ws_notify($user, $kind, $data); }
$pdo->exec("CREATE TABLE user (user_id INT, user_role INT, manage_workspace INT, user_disabled_at INT DEFAULT 0, use_assistants INT DEFAULT 1, user_username TEXT DEFAULT '');
INSERT INTO user (user_id, user_role, manage_workspace, user_disabled_at, use_assistants) VALUES (1, 3, 1, 0, 1), (2, 3, 1, 0, 1), (3, 3, 1, 0, 1), (4, 1, 0, 0, 1), (5, 2, 0, 0, 1);
CREATE TABLE ws_flow_shares (id INTEGER PRIMARY KEY, flow_id INT, target_type TEXT, target_id INT, level TEXT);
INSERT INTO ws_flow_shares (flow_id, target_type, target_id, level) VALUES (40, 'user', 1, 'run');
CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY, flow_id INT, status TEXT, started_at INT DEFAULT 0);
CREATE TABLE ws_flow_run_steps (id INTEGER PRIMARY KEY, run_id INT DEFAULT 1, actor_id INT, status TEXT, wake_at INT DEFAULT 0);
INSERT INTO ws_flow_run_steps (id, actor_id, status) VALUES (1, 4, 'waiting');
CREATE TABLE config (ws_ai_enabled INT, ws_claude_enabled INT, ws_ai_app_id INT);
INSERT INTO config VALUES (1, 1, 5);
CREATE TABLE ws_profiles (user_id INT, excluded INT);
CREATE TABLE ws_department_members (department_id INT, user_id INT, is_lead INT);
CREATE TABLE ws_channels (id INT, name TEXT, kind TEXT, created_by INT DEFAULT 0, assistant TEXT DEFAULT '', ai_access INT DEFAULT 0, archived_at INT DEFAULT 0);
INSERT INTO ws_channels (id, name, kind, created_by, assistant, ai_access) VALUES (10, 'plans', 'private', 2, '', 1), (11, 'hall', 'public', 2, '', 0), (12, 'talk', 'assistant', 1, 'ai', 0), (13, 'closed', 'private', 3, '', 0);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT);
INSERT INTO ws_channel_members VALUES (10, 1), (10, 2), (12, 1), (13, 3);
CREATE TABLE ws_messages (id INT, channel_id INT, body TEXT, deleted_at INT DEFAULT 0, locked INT DEFAULT 0);
INSERT INTO ws_messages (id, channel_id, body, deleted_at) VALUES (60, 10, 'Ask', 0), (61, 11, 'Ask', 0), (62, 12, 'Ask', 0);
CREATE TABLE ws_notes (id INT, user_id INT, title TEXT, body TEXT, owner_channel_id INT DEFAULT 0, locked INT DEFAULT 0);
INSERT INTO ws_notes VALUES (20, 2, 'Costs', 'Twelve a month', 0, 1);
CREATE TABLE ws_note_shares (id INTEGER PRIMARY KEY, note_id INT, user_id INT DEFAULT 0, channel_id INT DEFAULT 0, can_edit INT DEFAULT 1);
INSERT INTO ws_note_shares (note_id, user_id) VALUES (20, 1);
CREATE TABLE ws_note_locks (user_id INT, pin_hash TEXT, open_minutes INT, fails INT, wait_until INT);
CREATE TABLE ws_note_places (user_id INT, note_id INT, group_id INT);
CREATE TABLE ws_note_groups (id INT, user_id INT, locked INT);
CREATE TABLE ws_tasks (id INT, title TEXT, creator_id INT, channel_id INT, department_id INT DEFAULT 0, deleted_at INT DEFAULT 0);
INSERT INTO ws_tasks (id, title, creator_id, channel_id) VALUES (30, 'Paint the door', 2, 10);
CREATE TABLE ws_task_assignees (task_id INT, user_id INT, assigned_at INT DEFAULT 0);
CREATE TABLE ws_agents (id INT, app_id INT, kind TEXT DEFAULT 'model', status TEXT DEFAULT 'active', handle TEXT DEFAULT 'zed', name TEXT DEFAULT 'Zed', avatar TEXT DEFAULT '', provider TEXT DEFAULT 'custom');
INSERT INTO ws_agents (id, app_id) VALUES (3, 5);
CREATE TABLE ws_model_tests (assistant TEXT);
INSERT INTO ws_model_tests VALUES ('model:3');
INSERT INTO ws_channels (id, name, kind, created_by, assistant) VALUES (15, 'talk', 'assistant', 1, 'model:3');
INSERT INTO ws_channel_members VALUES (15, 1);
INSERT INTO ws_messages (id, channel_id, body) VALUES (65, 15, 'Ask');
CREATE TABLE ws_mcp_calls (id INT, message_id INT);
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, mcp_server_id INT DEFAULT 7, channel_id INT DEFAULT 0, message_id INT DEFAULT 0, note_id INT DEFAULT 0, note_text TEXT DEFAULT '', task_id INT DEFAULT 0, page_id INT DEFAULT 0, requested_by INT DEFAULT 1, status TEXT DEFAULT 'running', agent TEXT DEFAULT 'ai', assist_job_id INT DEFAULT 0, ai_state TEXT, ai_steps INT DEFAULT 0, ai_attempts INT DEFAULT 0, reply_message_id INT DEFAULT 0, error TEXT DEFAULT '', sent_at INT DEFAULT 0, claimed_at INT DEFAULT 0, answered_at INT DEFAULT 0);");
$places = array('channel' => array('channel_id' => 10, 'message_id' => 60), 'hall' => array('channel_id' => 11, 'message_id' => 61), 'talk' => array('channel_id' => 12, 'message_id' => 62),
	'note' => array('note_id' => 20, 'note_text' => 'Ask'), 'task' => array('task_id' => 30, 'note_text' => 'Ask'), 'job' => array('channel_id' => 11, 'assist_job_id' => 4), 'digest' => array('channel_id' => 11, 'note_text' => '(daily summary)'));
// The same places asked of a model assistant.
foreach (array('talk' => array('channel_id' => 15, 'message_id' => 65), 'note' => $places['note'], 'digest' => $places['digest']) as $name => $values) { $places['model ' . $name] = $values + array('agent' => 'model:3'); }
// One request run to its end, or to $most model calls; then the database is put back.
function run($place, $script, $sql = array(), $tool_sql = array(), $most = 20)
{
	global $pdo, $log, $model, $during, $after_tool, $calls, $tools, $queries;
	$pdo->beginTransaction();
	$values = $GLOBALS['places'][$place];
	$pdo->exec("INSERT INTO ws_ai_requests (" . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", $values) . "')");
	$id = (int) $pdo->lastInsertId();
	$log = array(); $model = $script; $during = $sql; $after_tool = $tool_sql; $calls = 0; $tools = 0; $queries = 0;
	ws_model_running(ws_talk_model_id($values['agent'] ?? '') ? array('id' => ws_talk_model_id($values['agent'])) : null);
	for ($i = 0; $i < $most; $i++) {
		$row = $pdo->query("SELECT * FROM ws_ai_requests WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
		if ($row['status'] !== 'running') { break; }
		if (ws_request_carry(function () use ($row) { return ws_ai_step($row); }) === 'done') { break; }
	}
	$row = $pdo->query("SELECT * FROM ws_ai_requests WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
	$out = array('log' => $log, 'status' => $row['status'], 'error' => $row['error'], 'attempts' => (int) $row['ai_attempts'], 'queries' => $queries);
	$pdo->rollBack();
	// The next run starts as a request of its own does.
	foreach (array(1, 2, 3, 4, 5) as $person) { ws_person_ask_again($person); }
	return $out;
}
PHP;

	$result = pg_test_php_run($world . "\neval(" . var_export(str_replace(array('mysqli_affected_rows(db::$con)', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');"), array('affected()', ''), $sources), true) . ");\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');\n" . $scenario);

	if (is_array($result) && isset($result['error']) && is_string($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

/**
 * What closes a request, as SQL, with the place it is asked in and the
 * reason it ends with.
 *
 * @return array name => place, SQL, reason
 */
function workspace_request_steps_closings()
{
	$person = 'The person who asked is no longer a member of the workspace.';
	$channel = 'The channel could not be found.';
	$note = 'The note could not be found.';

	return array(
		'out of the team'         => array('hall', 'INSERT INTO ws_profiles VALUES (1, 1)', $person),
		'the team right taken'    => array('hall', 'UPDATE user SET manage_workspace = 0 WHERE user_id = 1', $person),
		'account off'             => array('hall', 'UPDATE user SET user_disabled_at = 5 WHERE user_id = 1', $person),
		'account deleted'         => array('hall', 'DELETE FROM user WHERE user_id = 1', $person),
		'out of the channel'      => array('channel', 'DELETE FROM ws_channel_members WHERE user_id = 1', $channel),
		'channel deleted'         => array('channel', 'DELETE FROM ws_channels WHERE id = 10', $channel),
		'message deleted'         => array('channel', 'UPDATE ws_messages SET deleted_at = 5 WHERE id = 60', 'The message that asked was deleted.'),
		'assistant off the channel' => array('channel', 'UPDATE ws_channels SET ai_access = 2 WHERE id = 10', 'sentence channel'),
		'assistants off for them' => array('talk', 'UPDATE user SET use_assistants = 0 WHERE user_id = 1', $channel),
		'a talk out of the team'  => array('talk', 'INSERT INTO ws_profiles VALUES (1, 1)', $person),
		'a note\'s PIN set'       => array('note', "INSERT INTO ws_note_locks VALUES (2, 'hash', 5, 0, 0)", $note),
		'a note\'s share taken'   => array('note', 'DELETE FROM ws_note_shares', $note),
		'a task\'s channel left'  => array('task', 'DELETE FROM ws_channel_members WHERE user_id = 1', 'The task could not be found, or the person who asked may no longer see it.'),
		'a task\'s channel closed to it' => array('task', 'UPDATE ws_channels SET ai_access = 2 WHERE id = 10', 'sentence task_channel'),
		'a job\'s person gone'    => array('job', 'INSERT INTO ws_profiles VALUES (1, 1)', $person),
		'the digest\'s person gone' => array('digest', 'INSERT INTO ws_profiles VALUES (1, 1)', $person),
		'a model\'s talk, the right taken' => array('model talk', 'UPDATE user SET use_assistants = 0 WHERE user_id = 1', $channel),
		'a model\'s talk, out of the team' => array('model talk', 'INSERT INTO ws_profiles VALUES (1, 1)', $person),
		'a model\'s talk, switched off' => array('model talk', "UPDATE ws_agents SET status = 'paused'", ws_talk_closed_sentence(array('status' => 'paused', 'app_id' => 5))),
		'a model\'s talk, removed' => array('model talk', 'DELETE FROM ws_agents', ws_talk_closed_sentence(null)),
		'a model\'s talk, the test lost' => array('model talk', 'DELETE FROM ws_model_tests', ws_talk_closed_sentence(array('status' => 'active', 'app_id' => 5))),
		'a model\'s note, the right taken' => array('model note', 'UPDATE user SET use_assistants = 0 WHERE user_id = 1', ws_assistants_off_note()),
		'a model\'s note, the share taken' => array('model note', 'DELETE FROM ws_note_shares', $note),
		'a model\'s note, the test lost' => array('model note', 'DELETE FROM ws_model_tests', ws_talk_closed_sentence(array('status' => 'active', 'app_id' => 5))),
		'a model\'s digest, switched off' => array('model digest', "UPDATE ws_agents SET status = 'paused'", ws_talk_closed_sentence(array('status' => 'paused', 'app_id' => 5))),
	);
}

// What an ended request wrote: nothing in its place. Who still sees the
// task is told that the run on it ended, as with any other reason.
function workspace_request_steps_silent($run, $about)
{
	$told = (strpos($about, 'a task\'s channel closed to it') === 0);
	// Who still opens the note is told why it has no answer.
	$note = (bool) preg_match('/^a model\'s note, the (right taken|test lost)/', $about);

	foreach ($run['log'] as $line) {
		pg_assert_false((strpos($line, 'line:') === 0) || (!$note && ($line === 'note told')) || ($line === 'answered') || (!$told && (strpos($line, 'task_assistant') === 0)), $about . ': nothing is written, was ' . $line);
	}
}

// An ordinary request runs as it did, through several rounds.
function test_workspace_request_steps_an_open_request_answers()
{
	$run = workspace_request_steps_run(<<<'PHP'
$out = array();
foreach (array_keys($places) as $place) { $out[$place] = run($place, array(array('read', 'read'), array('read'), array('answer'))); }
$out['words'] = run('channel', array(array('read'), 'Twelve.'));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach ($run as $place => $done) {
		pg_assert_same('answered', $done['status'], $place . ': answered');
	}

	pg_assert_same(array('model 1', 'read 1:person channel note', 'read 2:person channel note', 'model 2', 'read 3:person channel note', 'model 3', 'answered'), $run['channel']['log'], 'each call once, in order');
	pg_assert_same(array('model 1', 'read 1:person channel note', 'model 2', 'answered'), $run['words']['log'], 'an answer in words');
}

// A turn cut off at its length, and arguments that are no JSON: that call is
// never run, the whole ones before it are, and the model is told.
function test_workspace_request_steps_never_run_half_a_call()
{
	$run = workspace_request_steps_run(<<<'PHP'
$out = array();
$whole = '{"text":"Done"}';
foreach (array('talk', 'model talk') as $place) {
	$out[$place . ' closed for it'] = run($place, array(array('finish' => 'length', 'calls' => array(array('read', $whole), array('read', '{"operations":[{"op":"remove"}]}'))), 'Ready.'));
	$out[$place . ' broken'] = run($place, array(array('finish' => 'tool_calls', 'calls' => array(array('read', '{"operations":[{"op":"rem'), array('read', $whole))), 'Ready.'));
	$out[$place . ' answer with it'] = run($place, array(array('finish' => 'length', 'calls' => array(array('change_canvas', $whole), array('answer', '{"text":"Hal"}'))), 'Ready.'));
	$out[$place . ' whole'] = run($place, array(array('finish' => 'tool_calls', 'calls' => array(array('read', $whole))), 'Ready.'));
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (array('talk', 'model talk') as $place) {
		foreach (array('closed for it', 'broken', 'whole') as $name) {
			pg_assert_same(1, count(preg_grep('/^read /', $run[$place . ' ' . $name]['log'])), $place . ', ' . $name . ': one call ran');
			pg_assert_same('answered', $run[$place . ' ' . $name]['status'], $place . ', ' . $name . ': the next turn answers');
			pg_assert_same(2, count(preg_grep('/^model /', $run[$place . ' ' . $name]['log'])), $place . ', ' . $name . ': the model is asked again');
		}

		$half = $run[$place . ' answer with it']['log'];
		pg_assert_same(array('model 1', 'model 2', 'answered'), array_values(preg_grep('/^change_canvas/', $half, PREG_GREP_INVERT)), $place . ': half an answer is not written');
	}
}

// Closed while the model writes: no tool of that round runs, no model call
// follows, and an answer it came with is not written.
function test_workspace_request_steps_ask_before_a_tool_round()
{
	$closings = workspace_request_steps_closings();
	$run = workspace_request_steps_run('$out = array();
foreach (' . var_export($closings, true) . ' as $name => $way) {
	$out[$name] = array(
		run($way[0], array(array("read"), array("read"), array("answer")), array(2 => $way[1])),
		run($way[0], array(array("read"), array("answer")), array(2 => $way[1])),
		run($way[0], array(array("read"), "Twelve."), array(2 => $way[1])),
	);
}
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	foreach ($closings as $name => $way) {
		foreach (array('a tool', 'an answer', 'words') as $index => $kind) {
			$done = $run[$name][$index];
			pg_assert_same('failed', $done['status'], $name . ', ' . $kind . ': the request ended');
			pg_assert_same($way[2], $done['error'], $name . ', ' . $kind . ': the reason');
			pg_assert_same(array('model 1', 'read 1:person channel note', 'model 2'), array_slice($done['log'], 0, 3), $name . ', ' . $kind . ': what was done before stays');
			pg_assert_false(in_array('model 3', $done['log'], true) || (count(preg_grep('/^read /', $done['log'])) > 1), $name . ', ' . $kind . ': no further step');
			workspace_request_steps_silent($done, $name . ', ' . $kind);
		}
	}
}

// Closed while a tool runs: neither the next tool of the round nor the next
// model call follows.
function test_workspace_request_steps_ask_before_each_call()
{
	$closings = workspace_request_steps_closings();
	$run = workspace_request_steps_run('$out = array();
foreach (' . var_export($closings, true) . ' as $name => $way) {
	$out[$name] = array(
		run($way[0], array(array("read", "read"), array("answer")), array(), array(1 => $way[1])),
		run($way[0], array(array("read"), array("answer")), array(), array(1 => $way[1])),
	);
}
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	foreach ($closings as $name => $way) {
		foreach (array('the next tool', 'the next model call') as $index => $kind) {
			$done = $run[$name][$index];
			pg_assert_same('failed', $done['status'], $name . ', ' . $kind . ': the request ended');
			pg_assert_same($way[2], $done['error'], $name . ', ' . $kind . ': the reason');
			pg_assert_same(array('model 1', 'read 1:person channel note'), array_values(preg_grep('/^(model|read|answered)/', $done['log'])), $name . ', ' . $kind . ': is not made');
			workspace_request_steps_silent($done, $name . ', ' . $kind);
		}
	}
}

// Access taken and given back between two steps is access; an account of
// somebody else changes nothing.
function test_workspace_request_steps_other_changes_end_nothing()
{
	$run = workspace_request_steps_run(<<<'PHP'
$script = array(array('read'), array('read'), array('answer'));
echo json_encode(array(
	'colleague' => run('channel', $script, array(2 => 'INSERT INTO ws_profiles VALUES (3, 1)')),
	'owner'     => run('channel', $script, array(2 => 'INSERT INTO ws_profiles VALUES (2, 1)')),
	'archived'  => run('channel', $script, array(2 => 'UPDATE ws_channels SET archived_at = 5 WHERE id = 10')),
	'locked elsewhere' => run('channel', $script, array(1 => "INSERT INTO ws_note_locks VALUES (2, 'hash', 5, 0, 0)")),
	'job'       => run('job', $script, array(2 => 'UPDATE ws_channels SET ai_access = 2 WHERE id = 11')),
));
PHP
	);

	if ($run === null) {
		return;
	}

	foreach ($run as $name => $done) {
		pg_assert_same('answered', $done['status'], $name . ': the request goes on');
	}

	pg_assert_true(in_array('read 1:person channel', $run['locked elsewhere']['log'], true), 'a tool reads another note by its lock of the moment');
}

// An inspection is its own person's, in a page: the browser of one member of
// staff carries a colleague's request and its own person's.
function test_workspace_request_steps_have_no_inspection()
{
	$run = workspace_request_steps_run(<<<'PHP'
$places['of 4'] = $places['hall'] + array('requested_by' => 4);
$places['of 5'] = $places['hall'] + array('requested_by' => 5);
$_SESSION = array('sessionuserid' => 4, 'software' => array('ws_audit' => array(13 => 1)));
$page = function () { return array_map(function ($id) { return ws_can_read_channel(ws_change_viewer_for_id($id), ws_channel(13)); }, array(4, 5, 1)); };
$script = array(array('look', 'look'), array('answer'));
$out = array('page' => $page(), 'viewer' => ws_can_read_channel(ws_ai_viewer(4), ws_channel(13)), 'of 4' => run('of 4', $script), 'of 5' => run('of 5', $script), 'after' => $page());
outside('INSERT INTO ws_channel_members VALUES (13, 5)');
ws_channel_membership_forget();
$out['staff in it'] = $page();
$out['a member'] = run('of 5', $script);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, false, false), $run['page'], 'the page of who opened it, nobody else');
	pg_assert_same(false, $run['viewer'], 'a request\'s viewer outside the loop');

	foreach (array('of 4', 'of 5') as $name) {
		pg_assert_same('answered', $run[$name]['status'], $name);
		pg_assert_same(array('model 1', 'look 1:', 'look 2:', 'model 2', 'answered'), $run[$name]['log'], $name . ': no tool reads it');
	}

	pg_assert_same(array(true, false, false), $run['after'], 'the page keeps it after the run');
	pg_assert_same(array(false, true, false), $run['staff in it'], 'staff in the channel close it to the others');
	pg_assert_same(array('model 1', 'look 1: channel', 'look 2: channel', 'model 2', 'answered'), $run['a member']['log'], 'a member of the channel reads it in a request');
}

// Whoever shared a flow or a table is asked anew with the person: their role,
// as the asker's own screen does. A disabled account's shares stay open.
function test_workspace_request_steps_ask_the_sharer_anew()
{
	$run = workspace_request_steps_run(<<<'PHP'
$lowered = 'UPDATE user SET user_role = 3, manage_workspace = 1 WHERE user_id = 4';
$disabled = 'UPDATE user SET user_disabled_at = 5 WHERE user_id = 4';
$left = 'UPDATE user SET manage_workspace = 0, user_role = 3 WHERE user_id = 4';
$script = array(array('shared', 'shared'), array('shared'), array('answer'));
$page = function ($sql) {
	global $pdo;
	$pdo->beginTransaction();
	outside($sql);
	ws_person_ask_again(4);
	$read = ws_flow_share_reach(ws_change_viewer_for_id(1), array('id' => 40, 'owner_id' => 4))['person'] . (ws_wtable_owner_present(4) ? ' table' : '');
	$pdo->rollBack();
	ws_person_ask_again(4);
	return $read;
};
$out = array('open' => run('hall', $script));
foreach (array('lowered' => $lowered, 'disabled' => $disabled, 'left' => $left) as $name => $sql) {
	$out[$name . ', the next call'] = run('hall', $script, array(), array(1 => $sql));
	$out[$name . ', the next round'] = run('hall', $script, array(2 => $sql));
	$out['page'][$name] = $page($sql);
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$shared = function ($done) {
		return array_values(preg_grep('/^shared /', $done['log']));
	};

	$open = array('shared 1:run table', 'shared 2:run table', 'shared 3:run table');

	pg_assert_same($open, $shared($run['open']), 'open');
	pg_assert_same(array('shared 1:run table', 'shared 2: table', 'shared 3: table'), $shared($run['lowered, the next call']), 'a flow of somebody no longer on the staff; a table is any member\'s to share');
	pg_assert_same(array('shared 1:run table', 'shared 2:run table', 'shared 3: table'), $shared($run['lowered, the next round']));
	pg_assert_same($open, $shared($run['disabled, the next call']), 'a disabled account\'s shares are their receivers\'');
	pg_assert_same($open, $shared($run['disabled, the next round']));
	pg_assert_same(array('lowered' => ' table', 'disabled' => 'run table', 'left' => 'run'), $run['page'], 'the asker\'s own page');

	foreach ($run['page'] as $name => $read) {
		pg_assert_same('shared 3:' . $read, $shared($run[$name . ', the next call'])[2], $name . ': a request reads what the page does');
	}
}

// What a disabled account shared is read; nothing runs in its name.
function test_workspace_request_steps_run_nothing_for_a_disabled_owner()
{
	$run = workspace_request_steps_run(<<<'PHP'
$script = array(array('shared', 'start'), array('start'), array('answer'));
echo json_encode(array(
	'on'  => run('hall', $script)['log'],
	'off' => run('hall', $script, array(), array(1 => 'UPDATE user SET user_disabled_at = 5 WHERE user_id = 4'))['log'],
));
PHP
	);

	if ($run === null) {
		return;
	}

	$refused = 'The owner of this flow is no longer on the staff, so it cannot run.';

	pg_assert_same(array('model 1', 'shared 1:run table', 'start 2: ok', 'model 2', 'start 3: ok', 'model 3', 'answered'), $run['on']);
	pg_assert_same(array('model 1', 'shared 1:run table', 'start 2: ' . $refused, 'model 2', 'start 3: ' . $refused, 'model 3', 'answered'), $run['off']);
}

// A flow's run is nobody's page: its boxes and the looks at its waiting
// boxes read as their owner without the inspections of the session that
// carries them, whatever the page read before or reads after.
function test_workspace_request_steps_a_flow_run_has_no_inspection()
{
	$run = workspace_request_steps_run(<<<'PHP'
$_SESSION = array('sessionuserid' => 4, 'software' => array('ws_audit' => array(13 => 1)));
$page = function () { $viewer = ws_change_viewer_for_id(4); return array(ws_can_read_channel($viewer, ws_channel(13)), ws_flow_channel_readable($viewer, 13)); };
$carry = function () { $GLOBALS['log'] = array(); $GLOBALS['boxes'] = array(array('id' => 2, 'run_id' => 1, 'actor_id' => 4), array('id' => 3, 'run_id' => 2, 'actor_id' => 5)); $GLOBALS['looks'] = array(array('id' => 1, 'wake_at' => 0)); outside('UPDATE ws_flow_run_steps SET wake_at = 0'); ws_flow_advance(); return $GLOBALS['log']; };
$out = array('first' => $carry(), 'page' => $page(), 'second' => $carry(), 'after' => $page());
outside('INSERT INTO ws_channel_members VALUES (13, 4)');
$GLOBALS['ws_membership_generation'] = 1;
$out['a member'] = $carry();
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$closed = array('look of 4:', 'box of 4:', 'box of 5:');

	pg_assert_same($closed, $run['first'], 'before the page read it');
	pg_assert_same(array(true, true), $run['page'], 'the page of who opened it');
	pg_assert_same($closed, $run['second'], 'after the page read it');
	pg_assert_same(array(true, true), $run['after'], 'the page keeps it');
	pg_assert_same(array('look of 4: channel readable', 'box of 4: channel readable', 'box of 5:'), $run['a member'], 'an owner in the channel reads it in a run');
}

/** Functions of the software for a scenario, as its world runs them. */
function workspace_request_steps_functions($file, $names)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$found = '';

	foreach ($names as $name) {
		pg_assert_same(1, preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file);
		$found .= ($match[0] ?? '') . "\n";
	}

	return (string) preg_replace("~require_once\(PG_FUNCTIONS_DIR[^;]*;~", '', str_replace('mysqli_affected_rows(db::$con)', 'affected()', $found));
}

// Publishing a flow and "Try this box" ask as the run will: the inspection of
// the person's page opens no box, and what refuses is the run's own sentence.
function test_workspace_request_steps_publishing_asks_as_the_run()
{
	$own = workspace_request_steps_functions('flows.php', array('ws_flow_publish_check')) . workspace_request_steps_functions('steps.php', array('ws_flow_box_try', 'ws_flow_box_try_run'));
	$run = workspace_request_steps_run('eval(' . var_export($own, true) . ");\n" . <<<'PHP'
define('WS_STEP_TRIGGER', 'trigger');
function ws_enabled() { return true; }
function ws_flow_converted($id) { return false; }
function ws_flow_share_manager($viewer, $flow) { return (int) $flow['owner_id'] === (int) $viewer['id']; }
function ws_flow_home_refusal($channel, $reads) { return ($channel && !$reads) ? 'home' : ''; }
function ws_flow_problems($graph) { return array(); }
function ws_flow_list_problems($problems) { return $problems; }
function ws_flow_workspace_problems() { return array(); }
function ws_flow_box_names($nodes) { return array('m' => 'Tell'); }
function ws_flow_kinds() { return array('message' => array('step' => true, 'label' => 'Message')); }
function ws_flow_anchor_kinds() { return array(); }
function ws_flow_starts_on_join($graph) { return false; }
function ws_flow_problem($code, $node, $edge, $text) { return array('node' => $node, 'text' => $text); }
function ws_flow_member_flow_refusal() { return array('refusal' => '', 'field' => ''); }
function ws_flow_web_answer_check() { return array('ok' => true); }
function ws_step_check($viewer, $kind, $config, $join) { return ws_can_read_channel($viewer, ws_channel(13)) ? array('ok' => true, 'error' => '', 'action' => $config) : array('ok' => false, 'error' => 'You cannot write there.'); }
function ws_flow_graph_node($graph, $id) { return $graph['nodes'][0]; }
function ws_flow_member_box_refusal() { return ''; }
function ws_flow_workspace_box_refusal() { return ''; }
function ws_flow_pure_values() { return array(); }
function ws_step_try_texts($kind, $action) { return array('action' => $action, 'texts' => array(), 'empty' => array()); }
function ws_step_value_namer($nodes) { return null; }
function ws_step_row_kinds() { return array(); }
function ws_step_url_refusal() { return ''; }
function ws_scheduled_action_text() { return 'Writes there.'; }
function ws_flow_hours_try($answer) { return $answer; }
function ws_step_person_check($check, $owner, $graph, $node, $by_agent, $channel_id) { return $check; }
function ws_flow_run_by_agent($context) { return false; }
function ws_flow_run_context($run) { return array(); }
function ws_flow_run_channel_id($run) { return 0; }
$flow = function ($home) { return array('id' => 40, 'owner_id' => 4, 'channel_id' => $home, 'draft_rev' => 1, 'access' => 'edit', 'graph' => array('nodes' => array(array('id' => 'm', 'kind' => 'message', 'config' => array())))); };
$_SESSION = array('sessionuserid' => 4, 'software' => array('ws_audit' => array(13 => 1)));
$ask = function () use ($flow) {
	$me = ws_change_viewer_for_id(4);
	$tried = ws_flow_box_try($me, $flow(0), array('node_id' => 'm'));
	return array('page' => ws_can_read_channel($me, ws_channel(13)), 'home' => ws_flow_publish_check($me, $flow(13))['error'], 'box' => ws_flow_publish_check($me, $flow(0))['error'], 'try' => $tried['refusal'] . $tried['said'], 'page after' => ws_can_read_channel($me, ws_channel(13)));
};
$out = array('inspected' => $ask());
outside('INSERT INTO ws_channel_members VALUES (13, 4)');
$GLOBALS['ws_membership_generation'] = 1;
$out['a member'] = $ask();
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('page' => true, 'home' => 'home', 'box' => 'The box {var:1}: {var:2}', 'try' => 'You cannot write there.', 'page after' => true), $run['inspected'], 'a channel the owner only inspects');
	pg_assert_same(array('page' => true, 'home' => '', 'box' => '', 'try' => 'Writes there.', 'page after' => true), $run['a member'], 'one they are in');

	foreach (array('ws_assist_trial_start' => 'assist_trial.php', 'ws_assist_trial_look' => 'assist_trial.php', 'ws_flow_trial_data' => 'flow_trial.php', 'ws_step_trigger_values_for' => 'flow_trial.php') as $function => $file) {
		pg_assert_same(1, preg_match('/ws_request_carry\(function \(\) use \([^)]*\) \{\s*return ' . $function . '\(/', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file)), $function . ' is carried');
	}
}

// A task's reminder is written with what its recipient reads, also while
// their own screen, with a channel open to inspection, carries the tick.
function test_workspace_request_steps_a_reminder_has_no_inspection()
{
	$own = workspace_request_steps_functions('reminders.php', array('ws_task_reminders_run', 'ws_task_notice_user_ids', 'ws_task_reminder_people'));
	preg_match("/\n        case 'ws_tick':\n.*?(?=\n        case ')/s", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), $tick);
	$own .= "function tick() { switch ('ws_tick') { " . (string) ($tick[0] ?? '') . "\n } }\n";
	$run = workspace_request_steps_run('eval(' . var_export($own, true) . ");\n" . <<<'PHP'
define('WS_TASK_REMIND_BATCH', 20);
function ws_enabled() { return true; }
function ws_action_ok() { return true; }
function ws_ai_bk_import_waiting() { return false; }
function ws_meeting_reminders_run() {}
function ws_task_reminders_ready() { return true; }
function ws_task_reminder_still_worth_sending($task, $now) { return true; }
function ws_is_team_member($id) { return true; }
function ws_rights_for_id($id) { return ws_change_viewer_for_id($id); }
function ws_push_batch_done($sent) {}
function ws_task_reminder_mail($task, $channel) { return array('subject' => '', 'body' => $channel); }
function email($mail) { $GLOBALS['log'][] = $mail['to'] . ': ' . $mail['body']; return true; }
outside("ALTER TABLE user ADD user_email TEXT DEFAULT 'a@example.com'");
outside('ALTER TABLE ws_tasks ADD remind_at INT DEFAULT 0');
outside('ALTER TABLE ws_tasks ADD reminded_at INT DEFAULT 0');
outside('INSERT INTO ws_tasks (id, title, creator_id, channel_id, remind_at) VALUES (31, \'Call\', 4, 13, 5)');
$_SESSION = array('sessionuserid' => 4, 'software' => array('ws_audit' => array(13 => 1)));
$told = function () { $GLOBALS['log'] = array(); outside('UPDATE ws_tasks SET reminded_at = 0 WHERE id = 31'); tick(); return array_values(preg_grep('/^a@/', $GLOBALS['log'])); };
$out = array('page' => ws_can_read_channel(ws_change_viewer_for_id(4), ws_channel(13)), 'inspected' => $told());
outside('INSERT INTO ws_channel_members VALUES (13, 4)');
$GLOBALS['ws_membership_generation'] = 1;
$out['a member'] = $told();
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('page' => true, 'inspected' => array('a@example.com: '), 'a member' => array('a@example.com: closed')), $run);
	pg_assert_contains("ws_request_carry(function () {\n                    ws_task_overdue_run();", (string) $tick[0]);
}

// Who asked for a change to a note that was shared with them reads its values
// while they may open the note, a manager like anybody else: on the card, in
// the API's answer and in what an assistant reads back of its talk's cards.
function test_workspace_request_steps_a_proposal_follows_its_note()
{
	$own = workspace_request_steps_functions('changes.php', array('ws_change_job_pictures', 'ws_changes_map', 'ws_change_field', 'ws_change_field_held'));
	$own .= workspace_request_steps_functions('change_names.php', array('ws_change_right_held', 'ws_change_sees', 'ws_change_asker_reads', 'ws_change_values_read', 'ws_change_deleted_kept', 'ws_change_reader_record', 'ws_change_reader_name',
		'ws_change_right_narrowed', 'ws_change_channel_read', 'ws_change_place_gated', 'ws_change_record_gated', 'ws_change_asked_together', 'ws_change_kind_said', 'ws_change_reader_field'));
	$own .= workspace_request_steps_functions('change_card_warning.php', array('ws_change_card_sees', 'ws_change_card_warning'));
	$own .= workspace_request_steps_functions('api_resources.php', array('ws_api_change_present', 'ws_api_change_record_present', 'ws_api_change_task_id'));
	$own .= workspace_request_steps_functions('ai_cards.php', array('ws_ai_card_read', 'ws_ai_card_told', 'ws_ai_card_change_whole'));
	$own .= workspace_request_steps_functions('assistant_talk_told.php', array('ws_talk_card', 'ws_talk_cut'));
	$own .= workspace_request_steps_functions('change_fields.php', array('ws_change_card_row_told'));
	$own .= workspace_request_steps_functions('notes.php', array('ws_note_for'));
	preg_match_all('/(?<!function )\b((?:ws|pg|api)_[a-z0-9_]+)\(/', $own, $called);
	$run = workspace_request_steps_run('$own = ' . var_export($own, true) . "; \$called = " . var_export(array_values(array_unique($called[1])), true) . ";\n" . <<<'PHP'
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('WS_TIER_IRREVERSIBLE', 3);
function h($text) { return (string) $text; }
function api_time($at) { return null; }
function ws_changes_ready() { return true; }
function ws_change_types() { return array('note' => array('label' => 'Note', 'right' => '', 'tag' => '', 'names' => array('title'), 'fields' => array('title' => array('text', 255, 'Title', 'title')), 'actions' => array('update'))); }
function ws_change_new_cards($rows) { return array('rows' => $rows, 'named' => array()); }
function ws_ai_mk_is($spec) { return false; }
function ws_ai_money_card($type, $fields) { return $fields; }
function ws_ai_money_card_value($value) { $value = is_array($value) ? ($value["to"] ?? $value) : $value; return is_scalar($value) ? (string) $value : (string) json_encode($value); }
function ws_ai_bk_scopes() { return array(); }
function ws_ai_dk_card($row) { return array('rows' => array(), 'action' => '', 'note' => ''); }
function ws_ai_bk_card($row) { return array('rows' => array(), 'warning' => ''); }
function ws_ai_pk_is_roadmap() { return false; }
function ws_task_whole_rows() { return null; }
function ws_change_show($type, $name, $value) { return (string) $value; }
function ws_change_item_show($type, $item) { return (string) $item['to']; }
function ws_change_pair_show($type, $field, $item) { return array('from' => (string) ($item['from'] ?? ''), 'to' => (string) $item['to'], 'cut' => false, 'source' => null); }
function ws_plain_text($viewer, $text) { return $text; }
function ws_change_moves() { return array(); }
function ws_agent_undo_kinds() { return array(); }
function ws_ai_cn_card_rows() { return array(); }
function ws_change_form_sender_rows() { return array(); }
function ws_people($ids) { return array(); }
function ws_refs_resolve() { return array(); }
function ws_tokens() { return array(); }
function ws_change_points_to() { return ''; }
function ws_ai_tw_warning() { return ''; }
function ws_ai_setting_renamed() { return ''; }
function ws_change_decision_numbered() { return true; }
function ws_change_tags_told($viewer, $rows, $out) { return $out; }
function ws_change_cards_told($rows, $out) { return $out; }
function ws_change_gone_told($gone, $out) { return $out; }
function ws_change_binned_told($said, $out) { return $out; }
function ws_change_said_told_cards($viewer, $rows, $out) { return $out; }
function ws_after_look_told($viewer_id, $rows, $out) { return $out; }
function ws_api_change_fields_present($row, $action, $entry) { return $entry['fields']; }
function ws_note_lock_name($viewer, $note) { return $note['title']; }
function ws_ai_card_handle_parse($handle) { return array('letter' => 'c', 'id' => (int) substr($handle, 1), 'n' => 0); }
function ws_ai_card_handle($letter, $id) { return $letter . $id; }
function ws_ai_card_in_talk() { return true; }
function ws_ai_card_view($handle, $kind, $title, $state, $text, $rows) { return array('title' => $title, 'state' => $state, 'text' => $text, 'rows' => $rows); }
foreach ($called as $name) { if (!function_exists($name) && !preg_match('/^function ' . $name . '\(/m', $own)) { eval('function ' . $name . '() { return null; }'); } }
eval($own);
outside('INSERT INTO ws_note_shares (note_id, user_id) VALUES (20, 5)');
outside("CREATE TABLE ws_ai_changes (id INT, undone_at INT DEFAULT 0, request_id INT DEFAULT 0, channel_id INT DEFAULT 11, message_id INT DEFAULT 61, requested_by INT, record_type TEXT DEFAULT 'note', action TEXT DEFAULT 'update', record_id INT, fields TEXT, reason TEXT DEFAULT 'Reasonwords', chain_position INT DEFAULT 0, snapshot TEXT DEFAULT '', status TEXT DEFAULT 'failed', error TEXT DEFAULT 'Refusalwords', decided_by INT DEFAULT 0, decided_at INT DEFAULT 0, decision_message_id INT DEFAULT 0, created_at INT DEFAULT 0, task_id INT DEFAULT 0, assist_job_id INT DEFAULT 0)");
outside('INSERT INTO ws_ai_changes (id, requested_by, record_id, fields) VALUES (1, 5, 20, \'[{"name":"title","from":"Oldwords","to":"Newwords"}]\'), (2, 5, 0, \'[{"name":"title","from":null,"to":"Madewords"}]\')');
$read = function () {
	$out = array();
	$me = ws_change_viewer_for_id(5);
	foreach (ws_changes_map($me, array(61))[61] as $entry) {
		$row = db_item('SELECT * FROM ws_ai_changes WHERE id = ' . $entry['id']);
		$out[$entry['id']] = array('card' => json_encode($entry), 'api' => json_encode(ws_api_change_present($row, $entry, array())), 'read_card' => json_encode(ws_ai_card_read($me, array('id' => 11), 'c' . $entry['id'])),
			'told' => json_encode(ws_talk_card(ws_change_values_read($me, $row) ? $row : array('fields' => '') + $row)), 'label' => $entry['record_label'], 'hidden' => $entry['hidden']);
	}
	return $out;
};
$out = array('shared' => $read());
outside('DELETE FROM ws_note_shares WHERE user_id = 5');
ws_person_ask_again(5);
$out['taken back'] = $read();
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (array('card', 'api', 'read_card', 'told') as $door) {
		pg_assert_contains('Newwords', $run['shared'][1][$door], $door . ': while it is shared');
		pg_assert_same(0, preg_match('/Oldwords|Newwords|Reasonwords|Refusalwords|Costs/', $run['taken back'][1][$door]), $door . ': taken back, was ' . $run['taken back'][1][$door]);
		pg_assert_contains('Madewords', $run['taken back'][2][$door], $door . ': a new one stays with who asked');
	}

	pg_assert_true($run['taken back'][1]['hidden']);
	pg_assert_same('{var:1} to be changed', $run['taken back'][1]['label'], 'the line stays');
	pg_assert_contains('#20', $run['taken back'][1]['read_card'], 'by kind and number');
}

// What starts a flow from a screen is carried as its run is.
function test_workspace_request_steps_screens_carry_the_scheduled_run()
{
	foreach (array('actions.php', 'flow_anchors.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$source = (string) preg_replace('~^\s*(\*|//|/\*).*$~m', '', $source);

		$calls = preg_match_all('/\bws_scheduled_(run|execute)\(/', $source);

		pg_assert_true($calls > 0, $file . ' starts them');
		pg_assert_same($calls, preg_match_all('/ws_request_carry\(function \(\)( use \([^)]*\))? \{\s*(return )?ws_scheduled_(run|execute)\(/', $source), $file . ': each inside ws_request_carry()');
	}
}

// A request that ended, or that was taken again on new words, runs no
// further tool, calls no model and writes no reason.
function test_workspace_request_steps_stop_with_a_cancelled_request()
{
	$run = workspace_request_steps_run(<<<'PHP'
$out = array();
foreach (array('cancelled' => "status = 'cancelled'", 'failed' => "status = 'failed'", 'answered' => "status = 'answered'", 'queued again' => "status = 'queued', claimed_at = 0", 'taken again' => 'claimed_at = 9') as $name => $set) {
	$sql = 'UPDATE ws_ai_requests SET ' . $set;
	$out[$name] = array(
		run('channel', array(array('read', 'read', 'read'), array('answer')), array(), array(1 => $sql), 1)['log'],
		run('channel', array(array('read'), array('answer')), array(1 => $sql), array(), 1)['log'],
	);
}
$cancelled = run('channel', array(array('read', 'read'), array('answer')), array(), array(1 => "UPDATE ws_ai_requests SET status = 'cancelled', error = 'Stopped.'"));
$out['row'] = array($cancelled['status'], $cancelled['error']);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('cancelled', 'Stopped.'), $run['row'], 'the request stays as it was ended');
	unset($run['row']);

	foreach ($run as $name => $logs) {
		pg_assert_same(array('model 1', 'read 1:person channel note'), $logs[0], $name . ' while a tool ran: that tool ends, no other follows');
		pg_assert_same(array('model 1'), $logs[1], $name . ' while the model wrote: no tool runs');
	}
}

// Switched off, the assistant takes no further step and its request waits.
function test_workspace_request_steps_wait_for_a_switched_off_assistant()
{
	$run = workspace_request_steps_run(<<<'PHP'
echo json_encode(array(
	'tool' => run('channel', array(array('read'), array('read')), array(2 => 'UPDATE config SET ws_ai_enabled = 0'), array(), 2),
	'answer' => run('channel', array(array('answer')), array(1 => 'UPDATE config SET ws_ai_enabled = 0'), array(), 1),
));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('running', $run['tool']['status'], 'the request waits');
	pg_assert_same(array('model 1', 'read 1:person channel note', 'model 2'), $run['tool']['log'], 'no tool runs');
	pg_assert_same(array('model 1'), $run['answer']['log'], 'no answer is written');
	pg_assert_same(1, $run['answer']['attempts'], 'the call is counted, so that it ends some day');
}

// An MCP server's own agent answers in one call, however long: asked before
// the call and before its answer is written.
function test_workspace_request_steps_of_an_mcp_agent()
{
	$closings = array_intersect_key(workspace_request_steps_closings(), array_flip(array('out of the team', 'account off', 'out of the channel', 'channel deleted', 'message deleted', 'assistant off the channel', 'a task\'s channel left')));
	$run = workspace_request_steps_run('$out = array();
$places["open"] = $places["channel"];
foreach (array("open" => array("channel", "SELECT 1", "")) + ' . var_export($closings, true) . ' as $name => $way) {
	$pdo->beginTransaction();
	$values = $places[$way[0]];
	$pdo->exec("INSERT INTO ws_ai_requests (agent, " . implode(", ", array_keys($values)) . ") VALUES (\'mcp\', \'" . implode("\', \'", $values) . "\')");
	$row = ws_ai_request_row((int) $pdo->lastInsertId());
	$log = array();
	$before = ws_mcp_agent_context($row)["error"];
	outside($way[1]);
	$posted = ws_mcp_agent_post($row, "ask", "Twelve.", 1);
	$row = ws_ai_request_row($row["id"]);
	$out[$name] = array($before, $posted, $row["status"], $row["error"] !== "", $log);
	$pdo->rollBack();
}
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', true, 'answered', false, array('posted', 'agent_answer to 1')), $run['open'], 'an open request is answered');

	foreach (array_keys($closings) as $name) {
		pg_assert_same(array('', false, 'failed', true, array()), $run[$name], $name . ': the request ends and nothing is written');
	}
}

// One person asked anew leaves the others' answers where they are.
function test_workspace_request_steps_keep_other_peoples_answers()
{
	$run = workspace_request_steps_run(<<<'PHP'
$cost = function ($id) { $before = $GLOBALS['queries']; $viewer = ws_ai_viewer($id); ws_can_read_channel($viewer, array('id' => 10, 'kind' => 'private')); return $GLOBALS['queries'] - $before; };
$out = array('first' => array($cost(1), $cost(3)), 'kept' => array($cost(1), $cost(3)));
ws_person_ask_again(1);
$out['asked'] = array($cost(1), $cost(3));
$out['screen'] = $cost(1);
$asks = array(1 => 0, 12 => 0);
foreach ($asks as $rounds => $none) { $asks[$rounds] = run('channel', array_merge(array_fill(0, min(6, $rounds), array_fill(0, (int) ceil($rounds / 6), 'read')), array(array('answer'))))['queries']; }
$out['asks'] = $asks;
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same($run['first'][0], $run['asked'][0], 'the person is read anew');
	pg_assert_same($run['kept'][1], $run['asked'][1], 'a colleague is not');
	pg_assert_same($run['kept'][0], $run['screen'], 'and the new answer is kept');
	pg_assert_true($run['asks'][1] <= 60, 'the queries of one round, with this file\'s stand-in tools: ' . $run['asks'][1]);
	pg_assert_true($run['asks'][12] <= 330, 'and of twelve calls: ' . $run['asks'][12]);
}

// Every other cache a tool of the loop answers a right from is kept by the
// person's round, or by the count of the calls.
function test_workspace_request_steps_caches_follow_the_round()
{
	foreach (array(
		'ws_rights' => 'ws_person_key(', 'ws_lead_departments' => 'ws_person_key(', 'ws_lead_task_departments' => 'ws_person_key(', 'ws_channel_membership' => 'ws_person_key(',
		'ws_channels_hold' => 'ws_person_key(', 'ws_channels_can_read_ahead' => 'ws_person_key(', 'ws_user_may_use_assistants' => 'ws_person_key(', 'ws_mail_list_channels' => 'ws_person_key(',
		'ws_mail_list_box_rows' => 'ws_person_key(', 'ws_mail_blocked_box_ids' => 'ws_person_key(', 'ws_flows_nav_visible' => 'ws_person_key(', 'ws_talk_screens_of' => 'ws_person_key(',
		'ws_library_granted' => 'ws_person_key(', 'ws_library_open' => 'ws_person_key(', 'ws_memory_general_can' => 'ws_person_key(', 'ws_flow_channel_readable' => 'ws_person_key(',
		'ws_wtable_link_table_read' => 'ws_person_key(', 'ws_change_person' => 'ws_person_key(', 'ws_note_lock_has' => 'ws_person_asks', 'ws_thread_row_key' => 'ws_person_asks', 'ws_thread' => 'ws_thread_row_key(', 'ws_threads_hold' => 'ws_thread_row_key(', 'ws_threads_read' => 'ws_person_key(',
		'ws_talk_assistant_on' => 'ws_person_asks', 'ws_channel_has_staff' => 'ws_person_asks', 'ws_flow_share_cache' => 'ws_person_asks', 'ws_flow_share_owner_kind' => 'ws_person_asks', 'ws_wtable_home_channel' => 'ws_person_asks',
		'ws_wtable_owner_present' => 'ws_person_asks', 'pg_folder_access_tree' => 'ws_person_asks', 'get_access_control_type' => 'ws_person_asks',
		'ws_talk_model_rows' => 'ws_person_asks', 'pg_contact_group_rights_kept' => 'ws_person_asks',
	) as $function => $key) {
		pg_assert_contains($key, pg_test_function_source($function), $function);
	}

	pg_assert_contains('ws_person_rounds', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php'), 'the calendars given to a person');
}

/**
 * The world above with the lines written while a request works: the module
 * itself, a request's work file in a folder of the test's own, and stand-ins
 * for what tells a line. Request 1 is of the talk's line 62, running.
 *
 * @param string $scenario
 * @return array|null
 */
function workspace_request_steps_added_run($scenario)
{
	$cards = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
	$sources = '';

	foreach (array('ws_talk_work_file', 'ws_talk_work_file_change') as $name) {
		pg_assert_same(1, preg_match('/^function ' . $name . '\(.*?^\}/ms', $cards, $match), $name . ' is there');
		$sources .= ($match[0] ?? '') . "\n";
	}

	$sources .= pg_test_function_source('pg_ai_data_block', 'includes/fn/ai_prompts.php') . "\n";
	$sources .= pg_test_function_source('pg_ai_data_unframed', 'includes/fn/ai_prompts.php') . "\n";
	$sources .= pg_test_function_source('ws_ai_request_language', 'includes/workspace/ai.php') . "\nfunction ws_ai_language_name() { return 'Turkish'; }\n";

	return workspace_request_steps_run($sources . <<<'PHP'
$dir = sys_get_temp_dir() . '/pg_added_' . getmypid();
register_shutdown_function(function () use ($dir) { array_map('unlink', (array) glob($dir . '/*')); @rmdir($dir); });
$leave = array();
function ws_talk_work_path($id) { return $GLOBALS['dir'] . '/request-' . $id . '.json'; }
function ws_channel_floor($id) { return 0; }
function ws_talk_cut($text, $most, $line = false) { return $text; }
function ws_talk_lines($asker, $channel, $where, $order, $limit)
{
	$GLOBALS['reads'] = ($GLOBALS['reads'] ?? 0) + 1;
	return array_map(function ($row) { return array('id' => (int) $row['id'], 'created_at' => 0, 'text' => $row['body'], 'place' => ''); },
		db_items("SELECT * FROM ws_messages WHERE channel_id = " . $channel['id'] . " AND deleted_at = 0" . $where . " ORDER BY id $order LIMIT $limit"));
}
function ws_talk_reply_line($asker, $channel, $message) { return null; }
function ws_talk_reply_told($line) { return ''; }
function ws_file_group_rows($message) { return array(); }
function ws_ai_files_to_read($message, $group) { return array(); }
function ws_ai_seen_add(&$state, $text) { $state['seen'][] = $text; }
function ws_ai_tw_seen(&$state, $text) {}
function ws_talk_leave_ended_by_line($row) { $GLOBALS['leave'][] = (int) $row['id']; return true; }
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
$pdo->exec("ALTER TABLE ws_messages ADD COLUMN sender_kind TEXT DEFAULT 'user'");
$pdo->exec("ALTER TABLE ws_messages ADD COLUMN sender_id INT DEFAULT 1");
$pdo->exec("INSERT INTO ws_ai_requests (id, channel_id, message_id) VALUES (1, 12, 62)");
function line($id, $body, $from = 1) { $GLOBALS['pdo']->exec("INSERT INTO ws_messages (id, channel_id, body, sender_id) VALUES ($id, 12, '$body', $from)"); }
function hold($ids) { ws_talk_added_change(1, function ($entries) use ($ids) { foreach ($ids as $id) { $entries[$id] = array('id' => $id); } return $entries; }); }
function step() { return ws_ai_step(db_item("SELECT * FROM ws_ai_requests WHERE id = 1")); }
function told($n) { return implode("\n", array_column($GLOBALS['payloads'][$n]['messages'], 'content')); }
function entries() { return array_map(function ($entry) { return ($entry['taken'] ? 'taken' : '') . ($entry['gone'] ? 'gone' : '') . ($entry['late'] ? 'late' : ''); }, ws_talk_added_of(ws_talk_work_file(1))); }
PHP
	. "\n" . $scenario);
}

// Two lines come while the first call is under way: the next step tells
// both, in the order written, and no later step tells them again.
function test_workspace_request_steps_take_a_line_in_once_and_in_order()
{
	$run = workspace_request_steps_added_run(<<<'PHP'
$model = array(array('read'), array('read'), array('answer'));
step();
line(63, 'And the prices'); line(64, 'In euro');
hold(array(64, 63));
step();
$between = entries();
step();
echo json_encode(array('told' => array(told(1), told(2), told(3)), 'between' => $between, 'leave' => $leave, 'reads' => $reads, 'request' => json_decode(db_value("SELECT ai_state FROM ws_ai_requests WHERE id = 1"), true)['request'] ?? ''));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_false(strpos($run['told'][0], 'prices'), 'the first call is before them');

	foreach (array(1, 2) as $n) {
		pg_assert_same(1, substr_count($run['told'][$n], 'And the prices'), 'call ' . ($n + 1) . ' has the first line once');
		pg_assert_same(1, substr_count($run['told'][$n], 'while you were working'), 'call ' . ($n + 1) . ' has one message for both');
		pg_assert_true(strpos($run['told'][$n], 'And the prices') < strpos($run['told'][$n], 'In euro'), 'in the order written');
	}

	pg_assert_same(array('63' => 'taken', '64' => 'taken'), $run['between'], 'both are marked as taken');
	pg_assert_same(array(1), $run['leave'], 'the leave for the job ended once');
	pg_assert_same(1, $run['reads'], 'a step with nothing new reads no line');
	pg_assert_same("And the prices\nIn euro", $run['request'], 'the tools offered follow them too');
}

// The process is cut in the middle of the call that told a line: the step
// taken up again tells it, once.
function test_workspace_request_steps_tell_a_line_once_when_the_run_is_cut()
{
	$run = workspace_request_steps_added_run(<<<'PHP'
$model = array(array('read'), array('read'), array('read'), array('answer'));
$during = array(2 => 'this is no SQL');
step();
line(63, 'And the prices'); hold(array(63));
$cut = false;
try { step(); } catch (Throwable $e) { $cut = true; }
$marked = entries();
step(); step();
echo json_encode(array('cut' => $cut, 'marked' => $marked, 'told' => array(told(2), told(3), told(4)), 'status' => db_value("SELECT status FROM ws_ai_requests WHERE id = 1")));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_true($run['cut'], 'the second call was cut');
	pg_assert_same(array('63' => 'taken'), $run['marked'], 'the line was marked before the call');

	foreach ($run['told'] as $told) {
		pg_assert_same(1, substr_count($told, 'And the prices'), 'each call has it once');
	}

	pg_assert_same('answered', $run['status'], 'and the run answers');
}

// Only the asker's own lines, still standing; the last turn takes none.
function test_workspace_request_steps_take_no_other_line_in()
{
	$run = workspace_request_steps_added_run(<<<'PHP'
$model = array(array('read'), array('read'), array('read'), array('read'), array('read'), array('read'), array('read'), 'Words.');
line(63, 'Of a colleague', 2); line(64, 'Taken back'); line(65, 'Mine');
$pdo->exec("UPDATE ws_messages SET deleted_at = 5 WHERE id = 64");
hold(array(63, 64, 65));
step();
$first = entries();
echo json_encode(array('told' => told(1), 'first' => $first));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(false, strpos($run['told'], 'colleague'), 'another person\'s line is never told');
	pg_assert_same(false, strpos($run['told'], 'Taken back'), 'nor a deleted one');
	pg_assert_true(strpos($run['told'], 'Mine') !== false, 'the asker\'s own is');
	pg_assert_same(array('63' => '', '64' => 'gone', '65' => 'taken'), $run['first'], 'and marked so');
}

// The answer follows the words written last: a line in another language
// sets the running request's language anew, a picture without words leaves
// it, and what the short answer said is told with its line.
function test_workspace_request_steps_a_line_sets_the_language_anew()
{
	$run = workspace_request_steps_added_run(<<<'PHP'
$model = array(array('read'), array('read'), array('read'), array('answer'));
$language = function () { return json_decode(db_value("SELECT ai_state FROM ws_ai_requests WHERE id = 1"), true)['language'] ?? null; };
step();
line(63, 'Could you please also write the prices of the products in the table');
ws_talk_added_change(1, function ($entries) { $entries[63] = array('id' => 63, 'short' => 5, 'said' => 'The prices go in.'); return $entries; });
step();
$english = $language();
line(64, 'Lütfen fiyatları da tabloya ekleyin ve ürünlerin adını yazın'); hold(array(64));
step();
$turkish = $language();
line(65, '[file: logo.png]'); hold(array(65));
step();
echo json_encode(array('english' => $english, 'turkish' => $turkish, 'picture' => $language(), 'told' => array(told(2), told(3))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('English', 'Turkish'), array($run['english'], $run['turkish']), 'the state keeps the language of the line');
	pg_assert_true(in_array($run['picture'], array('Turkish', null), true), 'a picture leaves it');
	pg_assert_contains('Answer in English.', $run['told'][0]);
	pg_assert_contains('Answer in Turkish.', $run['told'][1]);
	pg_assert_same(1, substr_count($run['told'][1], 'The prices go in.'), 'the short answer is told once');
	pg_assert_false(strpos($run['told'][0], '<<<answered at once>>>') === false, 'as data');
}

/**
 * The lines above in the Studio's Assistant tab, with the answer written by
 * the loop's own functions: what the person reads is in $delivered.
 *
 * @param string $scenario
 * @return array|null
 */
function workspace_request_steps_pair_run($scenario)
{
	$sources = '';

	foreach (array('ws_ai_finish_answer', 'ws_ai_final', 'ws_ai_proposed_words', 'ws_ai_claims_done', 'ws_ai_quota_close') as $name) {
		$sources .= pg_test_function_source($name, 'includes/workspace/ai.php') . "\n";
	}

	return workspace_request_steps_added_run($sources . <<<'PHP'
$delivered = array();
function ws_ai_deliver($row, $text, $proposals)
{
	$GLOBALS['delivered'][] = $text;
	db("UPDATE ws_ai_requests SET status = 'answered' WHERE id = " . $row['id']);
	return array('ok' => true);
}
function ws_ai_new_settle($row, $state) { return array('proposals' => (array) ($state['proposals'] ?? array()), 'left' => array()); }
function ws_ai_new_settles($row) { return false; }
function ws_ai_new_final_told($settled, $refused) { return ''; }
function ws_ai_new_agreed($row, $state, $text, $said = null, $settled = null) { return array('text' => $text, 'proposals' => (array) ($state['proposals'] ?? array())); }
function ws_ai_strip_text_calls($text) { return $text; }
function ws_ai_written_answer($state) { return ''; }
function ws_ai_proposed_line($state) { return 'The change waits below.'; }
function ws_ai_asks_for_task($state) { return false; }
function ws_ai_only_drafts($state) { return false; }
// The answer tool of the Studio, as ws_ai_tools() makes it.
function ws_ai_tools_offered($row, $state) { return array(array('type' => 'function', 'function' => array('name' => 'answer', 'description' => 'Say what you propose.', 'parameters' => array('type' => 'object', 'properties' => (object) array('text' => array('type' => 'string', 'description' => 'One or two plain sentences on what the proposal changes.')), 'required' => array('text'))))); }
function studio($asked) { db("UPDATE ws_ai_requests SET ai_state = '" . e(json_encode(array('messages' => array(array('role' => 'user', 'content' => $asked)), 'request' => $asked, 'design' => 1, 'design_page' => 7))) . "', mcp_server_id = 0 WHERE id = 1"); }
function says($text, $more = array()) { return array('finish' => 'stop', 'calls' => array(array('answer', json_encode(array('text' => $text) + $more)))); }
function change($text = '', $more = array()) { return array('finish' => 'stop', 'calls' => array_merge(array(array('page_set', '{}')), ($text !== '') ? array(array('answer', json_encode(array('text' => $text) + $more))) : array())); }
function to_the_end() { for ($i = 0; ($i < 12) && (step() === 'step'); $i++) {} }
function answer_tool($n) { return json_encode($GLOBALS['payloads'][$n]['tools'][0]['function']); }
PHP
	. "\n" . $scenario);
}

// Asked in the Studio, answered, sent back as it proposes nothing, and a
// second question comes: what was written for the first is still read.
function test_workspace_request_steps_two_questions_of_the_studio_are_both_answered()
{
	$run = workspace_request_steps_pair_run(<<<'PHP'
$out = array();
$first = 'The page has a header, a gallery and a contact form.';
$tell = function ($second, $more = '') use (&$out, &$delivered, $first) {
	global $model, $calls, $payloads, $pdo;
	$pdo->beginTransaction();
	$delivered = array(); $payloads = array(); $calls = 0;
	studio('Tell the sections of this page.');
	$model = array_merge(array(says($first)), $second);
	step();
	line(63, 'How many buttons are on this page?'); hold(array(63));
	if ($more !== '') { step(); line(64, $more); hold(array(64)); }
	to_the_end();
	$out[] = array('said' => $delivered, 'told' => told(2), 'tool' => array(answer_tool(1), answer_tool(2)), 'calls' => $calls, 'marks' => entries());
	array_map('unlink', glob($GLOBALS['dir'] . '/*'));
	$pdo->rollBack();
};
$tell(array(says('Three buttons.', array('before' => 'keep'))));
$tell(array(says('Three buttons.')));
$tell(array('Three buttons.'));
$tell(array(says('A header, a gallery and a contact form are on the page; it has three buttons.', array('before' => 'keep'))));
$tell(array(says('Header, gallery, contact form, in short. Three buttons.', array('before' => 'replaced'))));
$tell(array(change(), says('The heading is larger now.', array('before' => 'keep'))));
$tell(array(array('read'), says('Three buttons, two links.', array('before' => 'keep'))), 'And how many links?');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$first = 'The page has a header, a gallery and a contact form.';

	foreach (array(0 => 'kept as the tool says', 1 => 'kept where it says nothing', 2 => 'kept before words without the tool') as $n => $about) {
		pg_assert_same(array($first . "\n\nThree buttons."), $run[$n]['said'], $about);
		pg_assert_same(2, $run[$n]['calls'], 'no call more than before');
	}

	pg_assert_same(array('A header, a gallery and a contact form are on the page; it has three buttons.'), $run[3]['said'], 'not twice where the new words say it');
	pg_assert_same(array('Header, gallery, contact form, in short. Three buttons.'), $run[4]['said'], 'left out where the assistant says the new words take their place');
	pg_assert_contains($first, $run[5]['said'][0], 'beside a change asked for by the line');
	pg_assert_contains('The heading is larger now.', $run[5]['said'][0]);
	pg_assert_same(array($first . "\n\nThree buttons, two links."), $run[6]['said'], 'after two lines');
	pg_assert_same(array('63' => 'taken', '64' => 'taken'), $run[6]['marks']);

	pg_assert_contains('Nothing was proposed', $run[0]['told'], 'the answer was sent back');
	pg_assert_contains('asked before still has to be answered', $run[0]['told']);
	pg_assert_same(false, strpos($run[0]['tool'][0], '"before"'), 'the tool is as it was where no line came');
	pg_assert_contains('One or two plain sentences', $run[0]['tool'][0]);
	pg_assert_contains('"required":["text","before"]', $run[0]['tool'][1]);
	pg_assert_same(false, strpos($run[0]['tool'][1], 'One or two plain sentences on what'), 'room for every question');
}

// A change first, a question second: the short answer that says the change is
// done is put right without losing what it says of the question.
function test_workspace_request_steps_a_question_after_a_change_keeps_its_answer()
{
	$run = workspace_request_steps_pair_run(<<<'PHP'
$out = array();
foreach (array(true, false) as $with) {
	$pdo->beginTransaction();
	$delivered = array(); $calls = 0;
	studio('Make the heading larger.');
	$model = array(change(), says('I changed the heading. Three buttons are on the page.'));
	step();
	if ($with) { line(63, 'How many buttons are on this page?'); hold(array(63)); }
	to_the_end();
	$out[] = array('said' => $delivered, 'told' => told(2), 'tool' => answer_tool(2));
	array_map('unlink', glob($dir . '/*'));
	$pdo->rollBack();
}
// Sent back for saying that it is done, with nothing proposed: not kept.
studio('Make the heading larger.');
$delivered = array(); $calls = 0;
$model = array(says('I changed the heading.'), change('The heading is larger. Three buttons.'));
step();
line(63, 'How many buttons are on this page?'); hold(array(63));
to_the_end();
$out[] = array('said' => $delivered, 'told' => told(2), 'tool' => answer_tool(2));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_contains('Three buttons are on the page.', $run[0]['said'][0]);
	pg_assert_contains('Nothing is changed until you press', $run[0]['said'][0], 'and the change is said to wait');
	pg_assert_same(array('The change waits below.'), $run[1]['said'], 'without a line as before');
	pg_assert_same(false, strpos($run[0]['tool'], '"before"'), 'nothing was held back');
	pg_assert_contains('every question', $run[0]['tool']);
	pg_assert_same(false, strpos($run[2]['said'][0], 'I changed the heading.'), 'words that were not true are not kept');
	pg_assert_contains('Nothing was proposed', $run[2]['told'], 'the change is still asked for');
	pg_assert_contains('Three buttons.', $run[2]['said'][0]);
}

// The last step takes no line in: the line is left to be asked on its own,
// and what was held back is in the answer it writes in words.
function test_workspace_request_steps_a_line_in_the_last_step_leaves_the_first_answer()
{
	$run = workspace_request_steps_pair_run(<<<'PHP'
studio('Tell the sections of this page.');
$model = array(says('A header, a gallery and a contact form.'), array('read'), array('read'), array('read'), array('read'), array('read'), array('read'), 'Three buttons.');
step();
line(63, 'How many buttons are on this page?'); hold(array(63));
for ($i = 0; $i < 6; $i++) { step(); }
line(64, 'And how many links?'); hold(array(64));
$before = $calls;
to_the_end();
$out = array('before' => $before, 'said' => $delivered, 'marks' => entries());
// The allowance ends while the words are held back: they are the answer.
$pdo->exec("UPDATE ws_ai_requests SET status = 'running' WHERE id = 1");
$delivered = array();
foreach (array(array('answer_held' => 'Held.'), array('answer_before' => 'Before.')) as $state) { ws_ai_quota_close(array('ai_state' => json_encode($state)) + db_item("SELECT * FROM ws_ai_requests WHERE id = 1"), 'Spent.'); }
echo json_encode($out + array('spent' => $delivered));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(7, $run['before'], 'one step is left');
	pg_assert_same(array("A header, a gallery and a contact form.\n\nThree buttons."), $run['said']);
	pg_assert_same(array('63' => 'taken', '64' => ''), $run['marks'], 'the last line waits to be asked on its own');
	pg_assert_same(array('Held.', 'Before.'), $run['spent']);
}
