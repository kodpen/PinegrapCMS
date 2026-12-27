<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the place of a request to an assistant
 * (includes/workspace/request_place.php): what a request shows of the place
 * it was asked in is read by access, and an open request whose place closed
 * ends. The access functions themselves run, on an SQLite database.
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
 * The columns of ws_ai_requests that name a place, and the access function
 * request_place.php asks for each.
 *
 * @return array column => function
 */
function workspace_request_place_doors()
{
	return array(
		'channel_id' => 'ws_can_read_channel(',
		'message_id' => 'ws_request_place_channel_open(',
		'note_id'    => 'ws_note_access(',
		'task_id'    => 'ws_can_see_task(',
		'page_id'    => 'pg_design_ai_user_may(',
		// The item a tag sat in, named inside the state.
		'ai_state'   => 'ws_request_item_why(',
	);
}

/**
 * The columns that name no place, with what they hold.
 *
 * @return array column => reason
 */
function workspace_request_place_other_columns()
{
	return array(
		'id' => 'the request', 'requested_by' => 'who asked', 'status' => 'its state', 'agent' => 'who is asked',
		'note_text' => 'the asking line, given with its place', 'note_reply' => 'the answer, or the whole reason it ended with', 'note_done' => 'the answer was written in',
		'node_id' => 'a part of page_id\'s page', 'design_base' => 'page_id\'s page as it was open',
		'reply_message_id' => 'the answer\'s message, read in its channel', 'session_url' => 'the run', 'error' => 'why it ended',
		'attempts' => 'a count', 'ai_steps' => 'a count', 'ai_attempts' => 'a count', 'tokens_in' => 'a count', 'tokens_out' => 'a count', 'tokens_cached' => 'a count',
		'created_at' => 'a time', 'sent_at' => 'a time', 'claimed_at' => 'a time', 'answered_at' => 'a time', 'held_until' => 'a time',
		'mcp_server_id' => 'who answers', 'mcp_task' => 'the server\'s handle', 'mcp_task_poll' => 'a time', 'mcp_task_note' => 'the server\'s words', 'mcp_conversation' => 'the server\'s handle',
		'prompt_version' => 'the rules it ran with', 'claimed_device_id' => 'who took it',
		'assist_job_id' => 'the flow\'s job, which reads each record by the right of the person it runs for',
	);
}

// A column added to the table is a place with a door or is listed as none.
function test_workspace_request_place_every_column_has_a_door()
{
	$columns = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php') as $file) {
		$source = pg_test_read_source($file);

		if (preg_match("/CREATE TABLE ws_ai_requests \\((.*?)\\n\\t\\) ENGINE/s", $source, $match)) {
			preg_match_all('/^\t\t([a-z_]+) +[A-Z]/m', $match[1], $found);
			$columns = array_merge($columns, $found[1]);
		}

		preg_match_all("/install_add_column\\('ws_ai_requests', '([a-z_]+)'/", $source, $found);
		$columns = array_merge($columns, $found[1]);

		// One step adds a column to several tables by a loop.
		preg_match_all("/foreach \\(array\\([^)]*'ws_ai_requests'[^)]*\\) as \\\$table\\) \\{(.*?)\\n\\t\\}/s", $source, $loops);

		foreach ($loops[1] as $body) {
			preg_match_all("/install_add_column\\(\\\$table, '([a-z_]+)'/", $body, $found);
			$columns = array_merge($columns, $found[1]);
		}
	}

	$columns = array_values(array_unique($columns));
	$doors = workspace_request_place_doors();
	$listed = array_merge(array_keys($doors), array_keys(workspace_request_place_other_columns()));

	pg_assert_true(count($columns) > 30, 'the columns were read from the upgrade steps');
	pg_assert_same(array(), array_values(array_diff($columns, $listed)), 'a new column: ask its place through its own access function, or list what it holds');
	pg_assert_same(array(), array_values(array_diff($listed, $columns)), 'a listed column is gone');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');

	foreach ($doors as $column => $door) {
		pg_assert_contains($door, $source, $column . ' is asked through its own function');
	}
}

// Every reader of a request asks the one function.
function test_workspace_request_place_every_reader_asks_it()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/workspace/';
	$body = function ($file, $name) use ($dir) {
		$source = pg_test_read_source($dir . $file);

		return preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match) ? $match[0] : '';
	};

	foreach (array(
		array('ai.php', 'ws_ai_briefing', 'ws_request_place('),
		array('ai.php', 'ws_ai_step', 'ws_request_step_ends('),
		array('ai.php', 'ws_ai_deliver', 'ws_request_place('),
		array('ai.php', 'ws_ai_finish_fail', 'ws_request_place('),
		array('ai.php', 'ws_ai_latest_requests', 'ws_requests_as_read_by('),
		array('claude.php', 'ws_claude_latest_requests', 'ws_requests_as_read_by('),
		array('claude.php', 'ws_claude_dispatch', 'ws_request_places_end_closed('),
		array('api_claude.php', 'ws_api_claude_request_present', 'ws_request_place('),
		array('api_claude.php', 'ws_api_claude_request_for_caller', 'ws_api_request_place_stop('),
		array('api_claude.php', 'ws_api_claude_requests_list', 'ws_request_places('),
		array('api_agent_requests.php', 'ws_api_agent_requests_list', 'ws_request_places('),
		array('api_agent_requests.php', 'ws_api_agent_request_brief', 'ws_api_request_place_stop('),
		array('api_agent_requests.php', 'ws_api_agent_request_claim', 'ws_api_request_place_stop('),
		array('api_agent_requests.php', 'ws_api_agent_request_answer', 'ws_api_request_place_stop('),
		array('api_agent_requests.php', 'ws_api_agent_request_progress', 'ws_api_request_place_stop('),
		array('api_agent_requests.php', 'ws_api_agent_request_fail', 'ws_request_place('),
		array('agent_wait.php', 'ws_agent_waited_present', 'ws_request_place('),
		array('agent_wait.php', 'ws_agent_waited_messages', 'ws_request_item_open('),
		array('agent_queue.php', 'ws_agent_brief', 'ws_request_item_open('),
		array('delegation.php', 'ws_task_delegation_told', 'ws_request_place('),
	) as $reader) {
		pg_assert_contains($reader[2], $body($reader[0], $reader[1]), $reader[1]);
	}

	pg_assert_contains('ws_api_request_place_stop(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php'), 'the design routes a request is named to');

	// Loaded where it is called (docs/memory/plans/load-by-entry-point.md).
	pg_assert_false(strpos(pg_test_read_source($dir . 'bootstrap.php'), 'request_place.php') !== false, 'not in the list every request loads');
}

/**
 * Runs $scenario in a process of its own over an SQLite database with the
 * product's access functions.
 *
 * People: 1 asks (in the team), 2 is a colleague who reads all below, 3 is
 * an administrator in none of it, 8 left the team, 9's account is off.
 * Channels: 10 private (1, 2 in it), 11 public, 12 the talk of 1 with
 * Claude, 13 private (2 alone). Note 20 is 2's, shared with 1; note 21 is
 * 2's, shared in channel 10. Task 30 is of channel 10. Page 40; page 41 is
 * in the bin. Table 50 is 2's, open to 1. Message 60 in channel 10, 61 in
 * 11, 62 in the talk, 63 deleted in 10.
 *
 * @param string $scenario
 * @return array|null null without SQLite
 */
function workspace_request_place_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array(
		'access.php'         => array('ws_person_key', 'ws_person_ask_again', 'ws_can_read_channel', 'ws_channel', 'ws_channel_rows_held', 'ws_rows_ahead_store', 'ws_row_ahead', 'ws_channels_by_ids', 'ws_channels_hold', 'ws_channel_membership', 'ws_channel_membership_rows', 'ws_channel_membership_forget', 'ws_channels_can_read_ahead', 'ws_can_see_task', 'ws_task_assignee_ids', 'ws_channel_is_assistant_talk', 'ws_talk_read_verdict', 'ws_talk_model_id', 'ws_talk_closed_reason'),
		'notes.php'          => array('ws_note', 'ws_note_access', 'ws_note_access_of', 'ws_note_for', 'ws_note_shares_map'),
		'tasks.php'          => array('ws_task', 'ws_task_assignees_map'),
		'messages.php'       => array('ws_message', 'ws_item_of'),
		'agent_wait.php'     => array('ws_agent_waited_of'),
		'refs.php'           => array('ws_rows_as_read'),
		'approvals.php'      => array('ws_titles_as_read'),
		'change_scopes.php'  => array('ws_change_kind_read', 'ws_change_named_kinds'),
		'agent_shown.php'    => array('ws_agent_request_parse'),
		'assistant_talk_told.php' => array('ws_talk_asker_reads'),
		'ai.php'             => array('ws_ai_finish_fail', 'ws_ai_type_scope'),
		'delegation.php'     => array('ws_task_delegation_told', 'ws_task_run_given', 'ws_delegation_status_open'),
		'api_claude.php'     => array('ws_api_claude_request_present', 'ws_api_claude_request_poll', 'ws_api_claude_task_present'),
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
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$affected = 0;
$queries = 0;
$dry = false;
$log = array();
class db { public static $con = null; }
class Stopped extends Exception {}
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
function api_time($time) { return (int) $time; }
function api_dry_run_requested() { return $GLOBALS['dry']; }
function api_fail($status, $code, $text) { throw new Stopped($status . ' ' . $code . ' ' . $text); }
function pg_row_own_name($name, $id) { return $name; }
function pg_recycle_bin_folder_ids() { return array(99); }
function pg_design_ai_user_may($user) { return $user['role'] <= 1; }
function pg_design_ai_is_design_request($row) { return (int) $row['page_id'] > 0; }
function pg_design_ai_is_site_request($row) { return false; }
function pg_design_ai_work_halted($row) {}
function pg_announce($event, $payload) { $GLOBALS['log'][] = $event; }
function ws_design_ai() { return true; }
function ws_viewer_of($id) { return array('id' => (int) $id, 'role' => (int) db_value("SELECT role FROM user WHERE id = $id"), 'member' => true, 'board' => false); }
function ws_ai_viewer($id) { $row = db_item("SELECT * FROM user WHERE id = " . (int) $id); return ($row && $row['member'] && !$row['off']) ? ws_viewer_of($id) : null; }
function ws_notes_ready() { return true; }
function ws_note_channel_of($note) { return (int) $note['owner_channel_id']; }
function ws_note_locked_by_owner($note) { return !empty($note['locked']); }
function ws_can_post_channel($viewer, $channel) { return ws_can_read_channel($viewer, $channel); }
function ws_audit_open($id) { return in_array((int) $id, $GLOBALS['audit'] ?? array(), true); }
function ws_task_live_sql() { return 'deleted_at = 0'; }
function ws_lead_task_departments($id) { return array(); }
function ws_task_event_payload($task, $people) { return array(); }
function ws_task_run_key($row) { return $row['agent']; }
function ws_user_may_use_assistants($id) { return true; }
function ws_talk_assistant_on($key) { return true; }
function ws_talk_can_read($rights, $channel) { return ws_talk_asker_reads($rights, $channel); }
function ws_wtable_for($viewer, $id, $need) { return db_item("SELECT * FROM shares WHERE table_id = $id AND user_id = " . $viewer['id']); }
function ws_digest_ai_is_request($row) { return $row['agent'] === 'ai' && $row['note_text'] === '(daily summary)'; }
function ws_claude_is_summary_request($row) { return $row['agent'] === 'claude' && $row['note_text'] === '(daily summary)'; }
function ws_claude_summary_text($id) { return 'Write the summary.'; }
function ws_edit_hold_site_refusal($row, $fresh, $now) { return ''; }
function ws_ai_request_row($id) { return db_item("SELECT * FROM ws_ai_requests WHERE id = $id"); }
function ws_ai_app() { return array('id' => 5, 'owner_user_id' => 2); }
function ws_ai_test_site($row = array(), $set = null) { return false; }
function ws_ai_owner() { return ws_ai_viewer(2); }
function ws_ai_loop_channel_allowed($channel) { return true; }
function ws_assistant_writer($owner, $asker, $channel) { return $owner; }
function ws_talk_answer_send($writer, $channel, $row, $text, $options) { $GLOBALS['log'][] = 'line: ' . $text; return array('ok' => true, 'message_id' => 900); }
function ws_ai_note_failed($row, $reason, $options) { $GLOBALS['log'][] = 'note ' . $row['note_id']; }
function ws_assist_request_failed($row, $reason) { $GLOBALS['log'][] = 'job'; }
function ws_mcp_ask_drop_pending($row) {}
function ws_step_agent_request_closed($id) { $GLOBALS['log'][] = 'step ' . $id; }
function ws_ai_react($id, $emoji, $on) {}
function ws_claude_react($id, $emoji, $on) { $GLOBALS['log'][] = 'claude eye ' . $id; }
function ws_agent_react($app, $id, $emoji, $on) { $GLOBALS['log'][] = 'app ' . $app . ' eye ' . $id; }
function ws_notify($user, $kind, $data) { $GLOBALS['log'][] = $kind . ' to ' . $user; }
function ws_plain_text($viewer, $text) { return $text; }
function ws_calc_plain($text) { return $text; }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_tokens($text) { return array(); }
function ws_people($ids) { return array(); }
function ws_ai_viewers($ids) { $out = array(); foreach (array_unique($ids) as $id) { $out[(int) $id] = ws_ai_viewer($id); } return $out; }
function ws_api_request_files($message, $group = null) { return $message ? array('file of ' . $message['id']) : array(); }
function ws_api_claude_request_asker($message, $names) { return array('app_id' => 0); }
function ws_api_reader($viewer) { return $viewer; }
function ws_task_number($id) { return 'T' . $id; }
function ws_change_viewer_from_row($row) { return ws_viewer_of($row['user_id']); }
function ws_api_asked_key() { return ''; }
function pg_user_is_disabled($row) { return (int) $row['off'] > 0; }
function ws_task_delegation_context($asker, $row) { $task = ws_task($row['task_id']); return ($task && ws_can_see_task($asker, $task)) ? array('task' => $task, 'delegated' => true, 'earlier' => array()) : null; }
function ws_task_run_may_read($is_agent, $problem, $in_channel, $allowed) { return true; }
function ws_claude_channel_allowed($channel) { return true; }
function ws_assistant_is_agent($agent) { return false; }
function ws_ai_task_words($asker, $task, $refs = null) { return $task + array('number' => '', 'description' => '', 'status' => '', 'priority' => '', 'start_date' => null, 'due_date' => null, 'assignees' => array(), 'notes' => array()); }
function ws_delegation_ready() { return false; }
function ws_api_is_claude() { return false; }
function ws_api_message_forwards_map($viewer, $ids) { return array(); }
function ws_api_message_forwards($row, $forwards) { return array(); }
function ws_agents_ready() { return false; }
$pdo->exec("CREATE TABLE user (id INT, role INT, member INT, off INT DEFAULT 0);
INSERT INTO user VALUES (1, 3, 1, 0), (2, 3, 1, 0), (3, 0, 1, 0), (4, 1, 1, 0), (8, 3, 0, 0), (9, 3, 1, 1);
ALTER TABLE user ADD COLUMN user_id INT;
UPDATE user SET user_id = id;
CREATE TABLE ws_channels (id INT, name TEXT, kind TEXT, created_by INT DEFAULT 0, assistant TEXT DEFAULT '');
INSERT INTO ws_channels VALUES (10, 'plans', 'private', 2, ''), (11, 'hall', 'public', 2, ''), (12, 'talk', 'assistant', 1, 'claude'), (13, 'board', 'private', 2, '');
CREATE TABLE ws_channel_members (channel_id INT, user_id INT);
INSERT INTO ws_channel_members VALUES (10, 1), (10, 2), (10, 8), (10, 9), (12, 1), (13, 2);
CREATE TABLE ws_messages (id INT, channel_id INT, body TEXT, parent_id INT DEFAULT 0, deleted_at INT DEFAULT 0, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 1, file_id INT DEFAULT 0, file_group INT DEFAULT 0);
INSERT INTO ws_messages (id, channel_id, body, parent_id) VALUES (59, 10, 'The earlier words', 0), (60, 10, 'Ask in plans', 59), (61, 11, 'Ask in the hall', 0), (62, 12, 'Ask in the talk', 0), (63, 10, 'Ask and delete', 0), (64, 13, 'Ask on the board', 0);
UPDATE ws_messages SET deleted_at = 5 WHERE id = 63;
CREATE TABLE ws_notes (id INT, user_id INT, title TEXT, body TEXT, owner_channel_id INT DEFAULT 0, locked INT DEFAULT 0);
INSERT INTO ws_notes VALUES (20, 2, 'Costs', 'Twelve a month', 0, 0), (21, 2, 'Rota', 'Two on Monday', 0, 0), (22, 2, 'Minutes', 'All agreed', 10, 0);
CREATE TABLE ws_note_shares (id INTEGER PRIMARY KEY, note_id INT, user_id INT DEFAULT 0, channel_id INT DEFAULT 0, can_edit INT DEFAULT 1);
INSERT INTO ws_note_shares (note_id, user_id, channel_id) VALUES (20, 1, 0), (21, 0, 10);
CREATE TABLE ws_tasks (id INT, title TEXT, description TEXT DEFAULT '', creator_id INT, channel_id INT, department_id INT DEFAULT 0, deleted_at INT DEFAULT 0);
INSERT INTO ws_tasks (id, title, creator_id, channel_id) VALUES (30, 'Paint the door', 2, 10);
CREATE TABLE ws_task_assignees (task_id INT, user_id INT, assigned_at INT DEFAULT 0);
CREATE TABLE page (page_id INT, page_name TEXT, page_folder INT);
INSERT INTO page VALUES (40, 'prices', 1), (41, 'old-prices', 99);
CREATE TABLE shares (table_id INT, user_id INT);
INSERT INTO shares VALUES (50, 1), (50, 2);
CREATE TABLE ws_agents (id INT, app_id INT);
INSERT INTO ws_agents VALUES (7, 77);
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT DEFAULT 0, message_id INT DEFAULT 0, note_id INT DEFAULT 0, note_text TEXT DEFAULT '', task_id INT DEFAULT 0, page_id INT DEFAULT 0, node_id TEXT DEFAULT '', requested_by INT DEFAULT 1, status TEXT DEFAULT 'running', agent TEXT DEFAULT 'claude', assist_job_id INT DEFAULT 0, ai_state TEXT, reply_message_id INT DEFAULT 0, error TEXT DEFAULT '', created_at INT DEFAULT 1, claimed_at INT DEFAULT 1, answered_at INT DEFAULT 0);");
function asked($values)
{
	$values += array('note_text' => 'The asking line');
	db("INSERT INTO ws_ai_requests (" . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", array_map('e', $values)) . "')");
	return ws_ai_request_row((int) $GLOBALS['pdo']->lastInsertId());
}
function shown($row)
{
	$given = ws_api_claude_request_present(ws_viewer_of(2), $row);
	return array('text' => $given['message']['body'], 'reply_to' => $given['message']['reply_to_text'], 'files' => count($given['message']['files']), 'channel' => $given['channel']['name'],
		'note' => trim($given['note']['title'] . ' ' . $given['note']['body']), 'task' => $given['task']['title'], 'page' => $given['design']['page_name']);
}
function why($row, $reader = null) { return ws_request_place(ws_ai_request_row($row['id']), $reader)['reason']; }
function stopped($row) { try { ws_api_request_place_stop(ws_ai_request_row($row['id'])); return ''; } catch (Stopped $stop) { return $stop->getMessage(); } }
PHP;

	// The scenario stands in for what the requests ask of api_resources.php.
	$load = "\nrequire_once(" . var_export(__DIR__ . '/helpers/stand_in_files.php', true) . ");\n"
		. "pg_test_stand_in_files(array('/includes/workspace/api_resources.php'));\n"
		. "eval(" . var_export(str_replace('mysqli_affected_rows(db::$con)', 'affected()', $sources), true) . ");\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/rows_ahead.php');\n";

	$result = pg_test_php_run($world . $load . $scenario);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

// Each kind of place: given while the asker reaches it, neither its text
// nor the asking line once they do not, given again with the access.
function test_workspace_request_place_follows_the_askers_access()
{
	$run = workspace_request_place_run(<<<'PHP'
$out = array();
$places = array(
	'channel'   => array(array('channel_id' => 10, 'message_id' => 60), "DELETE FROM ws_channel_members WHERE channel_id = 10 AND user_id = 1", "INSERT INTO ws_channel_members VALUES (10, 1)"),
	'note'      => array(array('note_id' => 20), "UPDATE ws_note_shares SET user_id = 6 WHERE note_id = 20", "UPDATE ws_note_shares SET user_id = 1 WHERE note_id = 20"),
	'note read' => array(array('note_id' => 20), "UPDATE ws_note_shares SET can_edit = 0, user_id = 6 WHERE note_id = 20", "UPDATE ws_note_shares SET user_id = 1 WHERE note_id = 20"),
	'note in a channel' => array(array('note_id' => 21), "DELETE FROM ws_channel_members WHERE channel_id = 10 AND user_id = 1", "INSERT INTO ws_channel_members VALUES (10, 1)"),
	'channel note' => array(array('note_id' => 22), "DELETE FROM ws_channel_members WHERE channel_id = 10 AND user_id = 1", "INSERT INTO ws_channel_members VALUES (10, 1)"),
	'locked note' => array(array('note_id' => 20), "UPDATE ws_notes SET locked = 1 WHERE id = 20", "UPDATE ws_notes SET locked = 0 WHERE id = 20"),
	'task'      => array(array('task_id' => 30), "DELETE FROM ws_channel_members WHERE channel_id = 10 AND user_id = 1", "INSERT INTO ws_channel_members VALUES (10, 1)"),
	'task, account off' => array(array('task_id' => 30), "UPDATE user SET off = 1 WHERE id = 1", "UPDATE user SET off = 0 WHERE id = 1"),
	'talk'      => array(array('channel_id' => 12, 'message_id' => 62), "DELETE FROM ws_channel_members WHERE channel_id = 12", "INSERT INTO ws_channel_members VALUES (12, 1)"),
	'page'      => array(array('page_id' => 40, 'requested_by' => 4), "UPDATE user SET role = 3 WHERE id = 4", "UPDATE user SET role = 1 WHERE id = 4"),
	'person'    => array(array('channel_id' => 11, 'message_id' => 61), "UPDATE user SET off = 1 WHERE id = 1", "UPDATE user SET off = 0 WHERE id = 1"),
	'team'      => array(array('channel_id' => 11, 'message_id' => 61), "UPDATE user SET member = 0 WHERE id = 1", "UPDATE user SET member = 1 WHERE id = 1"),
);
foreach ($places as $name => $place) {
	$row = asked($place[0]);
	$before = shown($row);
	db($place[1]);
	$closed = shown($row);
	$reason = why($row);
	db($place[2]);
	$out[$name] = array(implode('|', $before), implode('|', $closed), $reason, implode('|', shown($row)) === implode('|', $before), why($row));
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$none = '||0||||';
	$note = 'The note could not be found.';
	$expected = array(
		'channel'           => array('Ask in plans|The earlier words|1|plans|||', 'The channel could not be found.'),
		'note'              => array('The asking line||0||Costs Twelve a month||', $note),
		'note read'         => array('The asking line||0||Costs Twelve a month||', $note),
		'note in a channel' => array('The asking line||0||Rota Two on Monday||', $note),
		'channel note'      => array('The asking line||0||Minutes All agreed||', $note),
		'locked note'       => array('The asking line||0||Costs Twelve a month||', $note),
		'task'              => array('The asking line||0|||Paint the door|', 'The task could not be found, or the person who asked may no longer see it.'),
		'task, account off' => array('The asking line||0|||Paint the door|', 'The person who asked is no longer a member of the workspace.'),
		'talk'              => array('Ask in the talk||1|talk|||', 'The channel could not be found.'),
		'page'              => array('The asking line||0||||prices', 'Only designers can ask an assistant to change a page.'),
		'person'            => array('Ask in the hall||1|hall|||', 'The person who asked is no longer a member of the workspace.'),
		'team'              => array('Ask in the hall||1|hall|||', 'The person who asked is no longer a member of the workspace.'),
	);

	foreach ($expected as $name => $want) {
		pg_assert_same($want[0], $run[$name][0], $name . ': given with the access');
		pg_assert_same($none, $run[$name][1], $name . ': neither the text nor the asking line without it');
		pg_assert_same($want[1], $run[$name][2], $name . ': the reason');
		pg_assert_true($run[$name][3], $name . ': given again with the access');
		pg_assert_same('', $run[$name][4], $name . ': open again');
	}
}

// A place that is gone, and a public channel the asker left.
function test_workspace_request_place_that_is_gone()
{
	$run = workspace_request_place_run(<<<'PHP'
$deleted = asked(array('channel_id' => 10, 'message_id' => 63));
echo json_encode(array(
	'deleted'  => array(why($deleted), shown($deleted)['text'], shown($deleted)['channel']),
	'message'  => why(asked(array('channel_id' => 10, 'message_id' => 999))),
	'channel'  => why(asked(array('channel_id' => 999, 'message_id' => 60))),
	'note'     => why(asked(array('note_id' => 999))),
	'task'     => why(asked(array('task_id' => 999))),
	'page'     => why(asked(array('page_id' => 999, 'requested_by' => 4))),
	'binned'   => why(asked(array('page_id' => 41, 'requested_by' => 4))),
	'left'     => why(asked(array('channel_id' => 11, 'message_id' => 61))),
	'both'     => why(asked(array('page_id' => 40, 'channel_id' => 13, 'message_id' => 64, 'requested_by' => 4))),
	'elsewhere' => why(asked(array('channel_id' => 10, 'message_id' => 64)))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('The message that asked was deleted.', '', 'plans'), $run['deleted'], 'a deleted message closes the request, not its channel\'s name');
	pg_assert_same('The message that asked was deleted.', $run['message'], 'no message');
	pg_assert_same('The channel could not be found.', $run['channel'], 'no channel');
	pg_assert_same('The note could not be found.', $run['note'], 'no note');
	pg_assert_same('The task could not be found, or the person who asked may no longer see it.', $run['task'], 'no task');
	pg_assert_same('The page was not found.', $run['page'], 'no page');
	pg_assert_same('The page was not found.', $run['binned'], 'a page in the bin');
	pg_assert_same('', $run['left'], 'a public channel is read by the whole team, in it or not');
	pg_assert_same('The channel could not be found.', $run['both'], 'every place a request names has to be open');
	pg_assert_same('The channel could not be found.', $run['elsewhere'], 'a message that stands in another channel is read there');
}

// The item a tag sat in: its text was kept on the request as it was asked.
function test_workspace_request_place_of_an_item()
{
	$run = workspace_request_place_run(<<<'PHP'
$out = array();
foreach (array('table' => array('tables/50/rows/3', "DELETE FROM shares WHERE user_id = 1"), 'note' => array('notes/20', "DELETE FROM ws_note_shares WHERE user_id = 1"),
	'task' => array('tasks/31', "UPDATE ws_tasks SET channel_id = 13 WHERE id = 31"), 'drawing' => array('drawings/1', 'SELECT 1')) as $kind => $item) {
	db("INSERT INTO ws_tasks (id, title, creator_id, channel_id) SELECT 31, 'Hang the sign', 2, 10 WHERE NOT EXISTS (SELECT 1 FROM ws_tasks WHERE id = 31)");
	$state = array('kind' => $kind, 'name' => 'Stock', 'text' => 'kept', 'route' => 'GET /workspace/' . $item[0]);
	$row = asked(array('channel_id' => 10, 'message_id' => 60, 'agent' => 'agent:7', 'ai_state' => json_encode(array('item' => $state))));
	$waited = asked(array('channel_id' => 10, 'message_id' => 60, 'agent' => 'agent:7', 'ai_state' => json_encode(array('item' => $state)),
		'note_text' => '{"waited":' . json_encode(array(array('m' => 60, 'item' => $state), array('m' => 59))) . '}'));
	$open = array(why($row), ws_request_item_open($state, ws_viewer_of(1)) !== null);
	db($item[1]);
	$out[$kind] = array($open, why($row), ws_request_item_open($state, ws_viewer_of(1)) !== null, why($waited));
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (array('table' => 'That table could not be found.', 'note' => 'The note could not be found.', 'task' => 'The task could not be found, or the person who asked may no longer see it.') as $kind => $reason) {
		pg_assert_same(array('', true), $run[$kind][0], $kind . ': open to the asker');
		pg_assert_same($reason, $run[$kind][1], $kind . ': the request made for it ends');
		pg_assert_false($run[$kind][2], $kind . ': its kept text is told no more');
		pg_assert_same('', $run[$kind][3], $kind . ': one of several messages that waited ends nothing');
	}

	pg_assert_same('Invalid request.', $run['drawing'][0][0], 'a kind with no access function is not shown');
}

// Nobody asked these in the channel they name.
function test_workspace_request_place_of_what_the_site_made()
{
	$run = workspace_request_place_run(<<<'PHP'
$made = array(
	'wake'    => array('channel_id' => 13, 'agent' => 'agent:7'),
	'job'     => array('channel_id' => 13, 'assist_job_id' => 4, 'agent' => 'ai'),
	'digest'  => array('channel_id' => 13, 'agent' => 'ai', 'note_text' => '(daily summary)'),
	'summary' => array('channel_id' => 13, 'note_text' => '(daily summary)'),
	'own summary' => array('channel_id' => 13, 'requested_by' => 2, 'note_text' => '(daily summary)'),
	'reply to a job' => array('channel_id' => 13, 'message_id' => 64, 'assist_job_id' => 4, 'agent' => 'ai'),
);
$out = array();
foreach ($made as $name => $values) { $row = asked($values); $out[$name] = array(why($row), why($row, ws_viewer_of(3))); }
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$gone = 'The channel could not be found.';
	pg_assert_same(array('', $gone), $run['wake'], 'an agent\'s wake goes on; a person who cannot read its channel is not told its name');
	pg_assert_same(array('', $gone), $run['job'], 'so does a flow\'s job');
	pg_assert_same(array('', $gone), $run['digest'], 'and the digest Pinegrap AI writes, which reads no message');
	pg_assert_same($gone, $run['summary'][0], 'Claude\'s summary is told the channel\'s messages');
	pg_assert_same('', $run['own summary'][0], 'given to a person who reads it');
	pg_assert_same($gone, $run['reply to a job'][0], 'a reply on a job\'s card was asked by a person');
}

// An open request ends with the reason and no line where it was asked.
function test_workspace_request_place_ends_an_open_request()
{
	$run = workspace_request_place_run(<<<'PHP'
db("DELETE FROM ws_channel_members WHERE channel_id = 10 AND user_id = 1");
$out = array();
foreach (array('queued', 'sent', 'running', 'answered') as $status) {
	$row = asked(array('channel_id' => 10, 'message_id' => 60, 'status' => $status));
	$log = array();
	$said = stopped($row);
	$after = ws_ai_request_row($row['id']);
	$out[$status] = array($said, $after['status'], $after['error'], implode(', ', $log), stopped($row));
}
$row = asked(array('channel_id' => 10, 'message_id' => 60, 'agent' => 'agent:7'));
$log = array(); stopped($row); $out['agent'] = implode(', ', $log);
$row = asked(array('task_id' => 30));
$log = array(); stopped($row); $out['task'] = $log;
$row = asked(array('task_id' => 30, 'requested_by' => 2));
$log = array(); ws_task_delegation_told($row, 'answered'); $out['told'] = $log;
$dry = true;
$row = asked(array('channel_id' => 10, 'message_id' => 60));
$out['dry'] = array(stopped($row), ws_ai_request_row($row['id'])['status']);
$dry = false;
$kept = asked(array('channel_id' => 10, 'message_id' => 60, 'requested_by' => 2, 'status' => 'queued'));
$out['ended'] = array(ws_request_places_end_closed(array(ws_ai_request_row($row['id']), $kept)), ws_ai_request_row($kept['id'])['status']);
$log = array();
ws_ai_finish_fail($kept, 'It broke.');
$out['open place'] = $log;
$note = asked(array('note_id' => 20, 'agent' => 'ai'));
$log = array(); ws_ai_finish_fail($note, 'It broke.'); $out['open note'] = in_array('note 20', $log, true);
$note = asked(array('note_id' => 20, 'agent' => 'ai'));
db("DELETE FROM ws_note_shares");
$log = array(); stopped($note); $out['closed note'] = array(in_array('note 20', $log, true), ws_ai_request_row($note['id'])['status']);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (array('queued', 'sent', 'running') as $status) {
		pg_assert_same('409 closed The channel could not be found.', $run[$status][0], $status . ': the call is refused');
		pg_assert_same('failed', $run[$status][1], $status . ': the request ended');
		pg_assert_same('The channel could not be found.', $run[$status][2], $status . ': with the reason');
		pg_assert_contains('claude eye 60', $run[$status][3], $status . ': its eye is taken off');
		pg_assert_false(strpos($run[$status][3], 'line:') !== false, $status . ': nothing is written in the channel');
		pg_assert_same('', $run[$status][4], $status . ': an ended one is left to the call\'s own checks');
	}

	pg_assert_same(array('', 'answered', ''), array_slice($run['answered'], 0, 3), 'an answered request stays answered');
	pg_assert_contains('app 77 eye 60', $run['agent'], 'an agent\'s eye is taken off');
	pg_assert_false(in_array('task_assistant to 1', $run['task'], true), 'nobody is told about a task they cannot see');
	pg_assert_true(in_array('task_assistant to 2', $run['told'], true), 'somebody who sees it is told');
	pg_assert_same(array('409 closed The channel could not be found.', 'running'), $run['dry'], 'a dry run ends nothing');
	pg_assert_same(array(1, 'queued'), $run['ended'], 'only the closed one of a list ends');
	pg_assert_contains('line: <@user:2> It broke.', implode(', ', $run['open place']), 'an open place is told as before');
	pg_assert_true($run['open note'], 'so is the talk of whoever asked in a note');
	pg_assert_same(array(false, 'failed'), $run['closed note'], 'a closed note is named nowhere');
}

// A person who reads a list of requests somebody else asked.
function test_workspace_request_place_for_a_reader()
{
	$run = workspace_request_place_run(<<<'PHP'
$rows = array();
foreach (array(array('channel_id' => 10, 'message_id' => 60), array('channel_id' => 11, 'message_id' => 61), array('channel_id' => 12, 'message_id' => 62), array('note_id' => 20), array('task_id' => 30)) as $values) {
	$rows[] = asked($values + array('status' => 'failed', 'error' => 'Its words')) + array('channel_name' => 'name');
}
$said = function ($viewer) use ($rows) { return array_map(function ($row) { return $row['error'] . '/' . $row['channel_name']; }, ws_requests_as_read_by($viewer, $rows)); };
$first = $said(ws_viewer_of(3));
$colleague = $said(ws_viewer_of(2));
db("DELETE FROM ws_channel_members WHERE user_id = 1");
$audit = array(10);
$inspected = array(why($rows[0], ws_viewer_of(3)), why(asked(array('channel_id' => 10, 'message_id' => 60, 'requested_by' => 3))));
ws_channel_membership_forget();
echo json_encode(array('admin' => $first, 'colleague' => $colleague, 'asker gone' => $said(ws_viewer_of(2)), 'inspected' => $inspected));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('/', 'Its words/name', '/', '/', '/'), $run['admin'], 'an administrator outside the places is told the state alone');
	pg_assert_same(array('Its words/name', 'Its words/name', '/', 'Its words/name', 'Its words/name'), $run['colleague'], 'a colleague reads what they may open, never another person\'s talk');
	pg_assert_same($run['colleague'], $run['asker gone'], 'the reader\'s access counts, whoever asked has left or not');
	pg_assert_same(array('', 'The channel could not be found.'), $run['inspected'], 'a channel opened for inspection is read, not asked in');
}

// A list is read in sets.
function test_workspace_request_places_cost_does_not_grow_with_the_list()
{
	$run = workspace_request_place_run(<<<'PHP'
$cost = function ($each) {
	$rows = array();
	for ($i = 0; $i < $each; $i++) {
		$channel = 1000 + $i; $note = 2000 + $i; $task = 3000 + $i; $message = 4000 + $i;
		db("INSERT INTO ws_channels VALUES ($channel, 'c', 'private', 2, '')"); db("INSERT INTO ws_channel_members VALUES ($channel, 1)");
		db("INSERT INTO ws_messages (id, channel_id, body, parent_id, deleted_at) VALUES ($message, $channel, 'Ask', 0, 0)");
		db("INSERT INTO ws_notes VALUES ($note, 2, 'n', 'b', 0, 0)"); db("INSERT INTO ws_note_shares (note_id, channel_id) VALUES ($note, $channel)");
		db("INSERT INTO ws_tasks (id, title, creator_id, channel_id) VALUES ($task, 't', 2, $channel)");
		$rows[] = asked(array('channel_id' => $channel, 'message_id' => $message)); $rows[] = asked(array('note_id' => $note)); $rows[] = asked(array('task_id' => $task));
	}
	$GLOBALS['queries'] = 0;
	$places = ws_request_places($rows, null, true);
	$spent = $GLOBALS['queries'];
	$open = count(array_filter(array_column($places, 'ok')));
	foreach (array('ws_channels' => 'id', 'ws_channel_members' => 'channel_id', 'ws_messages' => 'id', 'ws_notes' => 'id', 'ws_note_shares' => 'note_id', 'ws_tasks' => 'id') as $table => $column) { db("DELETE FROM $table WHERE $column >= 1000"); }
	$held = &ws_channel_rows_held(); $held = array(); ws_channel_membership_forget();
	return array($spent, $open);
};
echo json_encode(array($cost(2), $cost(16)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(6, $run[0][1], 'six requests, all open');
	pg_assert_same(48, $run[1][1], 'forty-eight, all open');
	pg_assert_same($run[0][0], $run[1][0], 'the same number of queries');
	pg_assert_true($run[1][0] <= 14, 'and few: ' . $run[1][0]);
}
