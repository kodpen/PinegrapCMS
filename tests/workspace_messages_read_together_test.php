<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how many queries a page of messages costs
 * (ws_message_payloads(), includes/workspace/messages.php): the files, the
 * polls, the approvals, the read receipts and the agents' requests of a page
 * are read for the whole page, never message by message, and every message
 * is drawn as it is drawn alone, for every kind of reader. And that showing
 * a channel's e-mails marks the same rows read as one conversation after
 * another did, in one read and one write.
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

/**
 * Runs $scenario in a process of its own, with the Workspace over an SQLite
 * database. $asked holds the queries.
 *
 * People: 1 is an administrator, 2 a team member with role 3, 3 has role 3
 * without the right, 4 is an administrator whose profile is taken out of the
 * team, 5 is a team member. 99 is not there. Channel 1 is public, channel 2
 * is private with 1 and 2 in it, channel 3 private without either.
 *
 * @param string $scenario fills $out
 * @return array|null null without SQLite or a second PHP
 */
function workspace_messages_read_together_test_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_PANEL', true);
define('WORKSPACE_ENABLED', 1);
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('SOFTWARE_DIRECTORY', 'pinegrap');
// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
$driver = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $driver('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->{($driver === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('LOCATE', function ($part, $text) { $at = strpos((string) $text, $part); return ($at === false) ? 0 : $at + 1; });
$asked = array();
$tables = array();
class db { public static $con = true; }
function fake_result($sql) {
	global $pdo, $asked, $tables;
	$asked[] = preg_replace('/\s+/', ' ', $sql);
	// Whatever else the page asks for has no rows here.
	preg_match_all('/(?:FROM|JOIN|INTO|UPDATE)\s+(\w+)/', $sql, $named);
	foreach ($named[1] as $table) { if (!isset($tables[$table]) && ($table !== 'item_id')) { return null; } }
	$sql = str_replace(array('IF(', 'ON DUPLICATE KEY UPDATE item_id = GREATEST(item_id, VALUES(item_id))'), array('IIF(', 'ON CONFLICT(conversation_id, user_id) DO UPDATE SET item_id = MAX(item_id, excluded.item_id)'), $sql);
	try { return $pdo->query($sql); } catch (Exception $error) { fwrite(STDERR, $error->getMessage() . ': ' . $sql); exit(1); }
}
function db($sql) { return fake_result($sql); }
function db_items($sql) { $result = fake_result($sql); return $result ? $result->fetchAll(PDO::FETCH_ASSOC) : array(); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { $result = fake_result($sql); return $result ? $result->fetchAll(PDO::FETCH_COLUMN) : array(); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function pg_schema_has($table, $column = '') { return isset($GLOBALS['tables'][$table]) && (($column === '') || in_array($column, $GLOBALS['tables'][$table], true)); }
function pg_schema_forget() {}
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function pg_user_has_ws_columns() { return true; }
function pg_short_time_text($time) { return date('H:i', (int) $time); }
function encode_url_path($value = '') { return $value; }
function pg_person_name($first, $last = '') { return trim($first . ' ' . $last); }
function pg_demo() { return false; }
function pg_file_versions_ready() { return true; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text); }
function e($text) { return str_replace("'", "''", (string) $text); }
function escape($text) { return e($text); }
function pg_load_user_row($id) { return db_item("SELECT user.*, user_id AS id, user_role AS role, user_username AS username FROM user WHERE user_id = " . (int) $id); }
function table($name, $columns, $texts = '') {
	$list = array();
	foreach (explode(' ', $columns) as $column) { $list[] = $column . ' INTEGER DEFAULT 0'; }
	foreach (array_filter(explode(' ', $texts)) as $column) { $list[] = $column . " TEXT DEFAULT ''"; }
	$GLOBALS['tables'][$name] = array_filter(explode(' ', $columns . ' ' . $texts));
	$GLOBALS['pdo']->exec('CREATE TABLE ' . $name . ' (' . implode(', ', $list) . ')');
}
function put($table, $values) { $GLOBALS['pdo']->exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", array_map('e', $values)) . "')"); }

table('user', 'user_id user_role manage_workspace manage_workspace_assign manage_workspace_board manage_workspace_settings user_contact user_online_timestamp', 'user_username user_email timezone');
table('contacts', 'id file_id', 'first_name last_name image'); table('ws_profiles', 'user_id excluded day_minutes workdays', 'title quiet_hours status');
table('ws_channels', 'id owner_user_id contact_id department_id last_message_id last_message_at archived_at created_by created_at folder_id group_id era_floor agent_channel assistant voice_access claude_access', 'name kind topic summary icon color');
table('ws_channel_members', 'channel_id user_id last_read_id joined_at pinned', 'role notify');
table('ws_messages', 'id channel_id parent_id sender_id task_id file_id marked_by marked_at edited_at deleted_at created_at touched_at locked via_client_id asked_place', 'sender_kind kind body file_name marked_by_kind file_group');
table('ws_tasks', 'id'); table('ws_inbox', 'id user_id message_id channel_id read_at', 'kind'); table('ws_event_people', 'id');
table('files', 'id folder size user timestamp', 'name type');
table('file_versions', 'version_id file_id version_no size user_id created_at redacted', 'doc_json stored_name format source');
table('ws_canvas_parts', 'id message_id file_id made_by_id', 'part made_by_kind');
table('ws_voice', 'id file_id message_id duration_ms', 'peaks status transcript language provider model error');
table('ws_polls', 'id message_id channel_id multiple anonymous closes_at closed_at closed_by result_message_id created_by created_at withdrawn_at withdrawn_by again_of agent_question');
table('ws_poll_options', 'id poll_id sort other', 'label');
table('ws_poll_votes', 'poll_id option_id user_id created_at', 'other_text');
table('ws_approvals', 'id message_id channel_id record_id closes_at reminded_at closed_at closed_by result_message_id created_by created_at', 'title rule record_type outcome');
table('ws_approval_people', 'approval_id user_id decided_at', 'decision note');
table('ws_ack_requests', 'message_id requested_by created_at'); table('ws_acks', 'message_id user_id acked_at');
table('ws_ai_requests', 'id channel_id message_id note_id requested_by reply_message_id attempts created_at sent_at claimed_at answered_at task_id held_until', 'status agent session_url error ai_state');
table('ws_agents', 'id app_id door_failures door_last_knock created_by seen_at', 'kind handle name avatar status door_kind door_error door_secret_sealed');
table('ws_channel_agents', 'channel_id agent_id loop_guard'); table('ws_reactions', 'id message_id sender_id', 'emoji sender_kind'); table('ws_checks', 'id message_id line user_id checked_at app_id'); table('config', 'ws_voice_enabled ws_claude_enabled ws_claude_app_id ws_claude_hold_until', 'ws_claude_error ws_claude_routine_url ws_claude_token'); table('ws_ai_drafts', 'id message_id request_id', 'status'); table('config_text', 'id', 'name value');
table('ws_mail_boxes', 'id channel_id');
table('ws_mail_items', 'id box_id conversation_id message_id');
table('ws_mail_conversations', 'id box_id message_id assignee_id', 'status');
table('ws_mail_reads', 'conversation_id user_id item_id');
$pdo->exec('CREATE UNIQUE INDEX reads_key ON ws_mail_reads (conversation_id, user_id)');
table('ws_mail_reminders', 'id conversation_id user_id item_id due_at woken_at', 'kind');

foreach (array(1 => array(0, 0), 2 => array(3, 1), 3 => array(3, 0), 4 => array(0, 0), 5 => array(3, 1)) as $id => $person) {
	put('user', array('user_id' => $id, 'user_role' => $person[0], 'manage_workspace' => $person[1], 'user_username' => 'person' . $id));
}
put('ws_profiles', array('user_id' => 4, 'excluded' => 1));
foreach (array(1 => 'public', 2 => 'private', 3 => 'private') as $id => $kind) { put('ws_channels', array('id' => $id, 'kind' => $kind, 'name' => 'channel' . $id, 'created_by' => 5)); }
foreach (array(1, 2) as $id) { put('ws_channel_members', array('channel_id' => 2, 'user_id' => $id, 'role' => 'member', 'notify' => 'all')); }

foreach (array('workspace_mail_gate', 'name_search', 'ws_task_bin') as $module) { require PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'; }
require PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';

$next = 0;
function message($values) {
	$id = ++$GLOBALS['next'];
	put('ws_messages', $values + array('id' => $id, 'channel_id' => 1, 'sender_kind' => 'user', 'sender_id' => 5, 'kind' => 'message', 'body' => 'Message ' . $id, 'created_at' => 1700000000 + $id));
	return $id;
}
// $count messages of one kind, each fourth of another state.
function page_of($kind, $count, $channel = 1) {
	$ids = array();
	for ($n = 0; $n < $count; $n++) {
		$state = $n % 4;
		if ($kind === 'files') {
			$name = array('drawing.png', 'plan.pdf', 'voice.mp3', 'gone.png')[$state];
			$file = $GLOBALS['next'] + 1001;
			$id = message(array('channel_id' => $channel, 'file_id' => $file, 'file_name' => $name));
			if ($state !== 3) { put('files', array('id' => $file, 'name' => $file . '-' . $name, 'size' => 10)); }
			if ($state === 0) {
				put('file_versions', array('file_id' => $file, 'version_no' => 1, 'source' => 'agent', 'doc_json' => '{"by":{"handle":"maker"}}'));
				put('file_versions', array('file_id' => $file, 'version_no' => 2, 'source' => 'agent', 'doc_json' => '{"by":{"handle":"maker"},"picture":"pending","scenes":[{"id":1}]}'));
			}
			if ($state === 2) { put('ws_voice', array('file_id' => $file, 'message_id' => $id, 'duration_ms' => 900, 'status' => 'done', 'transcript' => 'Words of ' . $file)); }
		} elseif ($kind === 'polls') {
			$id = message(array('channel_id' => $channel, 'body' => 'Which one?') + (($state === 1) ? array('sender_kind' => 'app', 'sender_id' => 77) : array()));
			put('ws_polls', array('id' => $id, 'message_id' => $id, 'channel_id' => $channel, 'created_by' => ($state === 3) ? 99 : (($state === 2) ? 5 : $GLOBALS['me'])));
			put('ws_poll_options', array('id' => $id, 'poll_id' => $id, 'label' => 'Yes'));
		} elseif ($kind === 'approvals') {
			$id = message(array('channel_id' => $channel));
			put('ws_approvals', array('id' => $id, 'message_id' => $id, 'channel_id' => $channel, 'title' => 'Approve ' . $id, 'rule' => 'all', 'created_by' => array(5, 99, 5, $GLOBALS['me'])[$state]));
			put('ws_approval_people', array('approval_id' => $id, 'user_id' => ($state === 2) ? 99 : $GLOBALS['me']));
		} elseif ($kind === 'acks') {
			$id = message(array('channel_id' => $channel, 'sender_id' => ($state === 1) ? $GLOBALS['me'] : 5));
			put('ws_ack_requests', array('message_id' => $id, 'requested_by' => 5));
			put('ws_acks', array('message_id' => $id, 'user_id' => 2));
		} else {
			$id = message(array('channel_id' => $channel, 'body' => '@helper help'));
			put('ws_ai_requests', array('id' => $id, 'channel_id' => $channel, 'message_id' => $id, 'requested_by' => 5, 'status' => 'queued', 'agent' => 'agent:' . (($state === 3) ? 98 : 1)));
		}
		$ids[] = $id;
	}
	return db_items('SELECT * FROM ws_messages WHERE id IN (' . implode(',', $ids) . ') ORDER BY id');
}
put('ws_agents', array('id' => 1, 'handle' => 'helper', 'name' => 'Helper', 'kind' => 'app', 'app_id' => 77, 'door_kind' => 'none', 'status' => 'on'));
$me = 1;
$out = array();
PHP;

	return pg_test_php_run($world . "\n" . $scenario . "\n" . 'echo json_encode($out);');
}

// Reads the same kind of page with few and with many messages.
function test_workspace_messages_read_together_no_query_a_message()
{
	$run = workspace_messages_read_together_test_run(<<<'PHP'
$viewer = ws_viewer(pg_load_user_row(1));
foreach (array('files', 'polls', 'approvals', 'acks', 'agents') as $kind) {
	// The first page also reads what a request keeps (the tables that are there).
	ws_message_payloads($viewer, page_of($kind, 4));
	foreach (array(4, 40) as $count) {
		$rows = page_of($kind, $count);
		$asked = array();
		$drawn = ws_message_payloads($viewer, $rows);
		$out[$kind][$count] = $asked;
		$part = array('files' => 'file', 'polls' => 'poll', 'approvals' => 'approval', 'acks' => 'ack', 'agents' => 'claude')[$kind];
		$out[$kind]['cards'] = count(array_filter($drawn, function ($message) use ($part) { return !empty($message[$part]) || !empty($message[$part . '_gone']); }));
	}
}
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');

	foreach (array('files', 'polls', 'approvals', 'acks', 'agents') as $kind) {
		$few = (array) ($run[$kind][4] ?? array('none'));
		$many = (array) ($run[$kind][40] ?? array());
		$forms = array_count_values(array_map(function ($sql) { return preg_replace(array('/\d+/', '/#(,#)+/'), array('#', '#'), $sql); }, $many));
		arsort($forms);
		pg_assert_same(40, $run[$kind]['cards'] ?? null, $kind . ': each message has its card');
		pg_assert_same(count($few), count($many), $kind . ': as many queries for 40 messages as for 4; most often: ' . key($forms));
	}
}

function test_workspace_messages_read_together_drawn_as_alone()
{
	$run = workspace_messages_read_together_test_run(<<<'PHP'
foreach (array('administrator' => 1, 'member' => 2, 'without the right' => 3, 'taken out' => 4, 'application' => 2, 'guest' => 0) as $who => $id) {
	$me = $id ?: 2;
	$viewer = $id ? ws_viewer(pg_load_user_row($id)) : (array('id' => 0, 'guest_id' => 6, 'member' => false) + ws_rights(array('id' => 0)));
	if ($who === 'application') { $viewer = ws_viewer_scoped($viewer, array('workspace:read')); }
	foreach (array('files', 'polls', 'approvals', 'acks', 'agents') as $kind) {
		foreach (array(1, 2, 3) as $channel) {
			$rows = page_of($kind, 4, $channel);
			$together = ws_message_payloads($viewer, $rows);
			$alone = array();
			foreach ($rows as $row) { $alone = array_merge($alone, ws_message_payloads($viewer, array($row))); }
			$out['same'][] = array($who . ', ' . $kind . ', channel ' . $channel, json_encode($together) === json_encode($alone), count($together));
			$out['drawn'][$kind] = $together;
		}
	}
}
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(90, count($run['same'] ?? array()), 'every reader, kind and channel');

	foreach ($run['same'] ?? array() as $same) {
		pg_assert_same(array(true, 4), array($same[1], $same[2]), $same[0] . ': drawn as each message alone');
	}

	$files = array_column($run['drawn']['files'] ?? array(), 'file');
	pg_assert_same(4, count($run['drawn']['files'] ?? array()), 'the four files');
	pg_assert_contains('Words of', (string) json_encode($files), 'the recording\'s words');
	pg_assert_contains('gone.png', (string) json_encode($run['drawn']['files'] ?? ''), 'a file that is gone keeps its name');
}

// What is read by list equals what the function for one gives.
function test_workspace_messages_read_together_lists_give_what_one_gives()
{
	$run = workspace_messages_read_together_test_run(<<<'PHP'
$people = array(1, 2, 3, 4, 5, 99);
$asked = array();
$rights = ws_rights_for_ids(array_merge($people, array(0, -3, 2)));
$out['rights asked'] = count($asked);
foreach ($people as $id) {
	$out['rights'][$id] = array(json_encode($rights[$id] ?? 'none') === json_encode(ws_rights_for_id($id)), !empty($rights[$id]['member']));
	foreach (array(1, 2, 3) as $channel) {
		$out['reads'][] = ws_can_read_channel($rights[$id], ws_channel($channel)) === ws_can_read_channel(ws_rights_for_id($id), ws_channel($channel));
	}
}
$out['others'] = array_values(array_diff(array_keys($rights), $people));

// A page of questions: the rights of whom they mention are held.
$held = array();
ws_question_departments_hold(array(array('body' => 'You? <@user:2> <@user:3>'), array('body' => '<@user:5> <@user:4> <@user:99>')), $held);
$asked = array();
foreach (array(2, 3, 4, 5, 99) as $id) { $out['asked'][$id] = array(ws_question_reads($id, 2, $held), ws_is_team_member($id) && ws_can_read_channel(ws_rights_for_id($id), ws_channel(2))); }
$asked = array();
$held['reads'] = array();
foreach (array(2, 3, 4, 5, 99) as $id) { ws_question_reads($id, 2, $held); }
$out['held'] = count(preg_grep('/ws_profiles|FROM user /', $asked));

// Of three approvals a box of a flow waits on one.
table('ws_flow_run_steps', 'id run_id', 'node_id status wait_event wait_key');
put('ws_flow_run_steps', array('id' => 1, 'run_id' => 4, 'status' => 'waiting', 'wait_event' => WS_FLOW_APPROVAL_WAIT, 'wait_key' => ws_flow_approval_key(12)));
ws_approval_answers_asked(array(11, 12, 13), $waited);
$out['waited'] = $waited;

$rows = page_of('files', 8);
put('ws_canvas_parts', array('message_id' => $rows[1]['id'], 'part' => 'drawing', 'file_id' => 5000));
$read = ws_message_files_read($rows);
foreach ($rows as $row) {
	$file = (int) $row['file_id'];
	$out['files'][] = array(
		(string) db_value("SELECT name FROM files WHERE id = " . $file) === ($read['file_names'][$file] ?? ''),
		ws_canvas_message_state($file) == ($read['canvas_states'][$file] ?? null),
		ws_canvas_part_rows($row['id']) === ($read['canvas_parts'][(int) $row['id']] ?? array()),
		ws_voice_panel_present($file) === ($read['voices'][$file] ?? null),
	);
}
$out['parts'] = array_values($read['canvas_parts']);
$drawing = (int) $rows[0]['file_id'];
$out['edited'] = $read['canvas_states'][$drawing]['edited_by'] ?? null;
put('file_versions', array('file_id' => 6000, 'version_no' => 1, 'source' => 'agent', 'doc_json' => '{"by":{"handle":"maker"}}'));
$out['made'] = ws_canvas_message_state(6000)['edited_by'];
// Changed meanwhile: the next page shows the new version.
put('file_versions', array('file_id' => $drawing, 'version_no' => 3, 'source' => 'panel', 'doc_json' => '{"layers":[]}'));
$out['changed'] = ws_message_files_read($rows)['canvas_states'][$drawing] ?? null;
$rows[0]['deleted_at'] = 5;
$out['deleted'] = isset(ws_message_files_read($rows)['file_names'][$drawing]);
$apps = array(message(array('sender_kind' => 'app', 'sender_id' => 77)), message(array()), 99999);
$out['apps'] = array_map(function ($id) use ($apps) { return ws_message_app_ids($apps)[$id] ?? 0; }, $apps) === array_map('ws_message_app_id', $apps);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(1, $run['rights asked'] ?? null, 'the rights of everybody in one query');
	pg_assert_same(array(1 => array(true, true), 2 => array(true, true), 3 => array(true, false), 4 => array(true, false), 5 => array(true, true), 99 => array(true, false)), $run['rights'] ?? null, 'the rights of each as asked alone, and who is in the team');
	pg_assert_same(array(true), array_values(array_unique($run['reads'] ?? array())), 'the channels they may read');
	pg_assert_same(array(), $run['others'] ?? null, 'nobody else');
	pg_assert_same(array(true, false, false, false, false), array_column($run['asked'] ?? array(), 0), 'who may answer in the private channel');
	pg_assert_same(array_column($run['asked'] ?? array(), 1), array_column($run['asked'] ?? array(), 0), 'as each is asked alone');
	pg_assert_same(0, $run['held'] ?? null, 'no rights are read again for a question');

	pg_assert_same(array(12 => true), $run['waited'] ?? null, 'the approval a flow waits on');

	foreach ($run['files'] ?? array() as $n => $file) {
		pg_assert_same(array(true, true, true, true), $file, 'file ' . $n . ': name, canvas, parts and recording');
	}

	pg_assert_same(8, count($run['files'] ?? array()), 'every file');
	pg_assert_same(array(array('drawing' => 5000)), $run['parts'] ?? null, 'the parts of the one canvas that has them');
	pg_assert_same('maker', $run['edited'] ?? null, 'who edited the drawing');
	pg_assert_same('', $run['made'] ?? null, 'a drawing its agent only made');
	pg_assert_same('', $run['changed']['edited_by'] ?? null, 'a canvas changed meanwhile');
	pg_assert_same(false, $run['deleted'] ?? null, 'a deleted message\'s file is not read');
	pg_assert_same(true, $run['apps'] ?? null, 'the application behind a message');
}

function test_workspace_messages_read_together_marks_mails_read()
{
	$run = workspace_messages_read_together_test_run(<<<'PHP'
// $count conversations of two mails each; every third is read up to the
// first one, every fifth has a later mark, some have a reminder.
function mails($count) {
	$GLOBALS['pdo']->exec('DELETE FROM ws_mail_items; DELETE FROM ws_mail_reads; DELETE FROM ws_mail_reminders; DELETE FROM ws_mail_conversations');
	$rows = array();
	for ($n = 1; $n <= $count; $n++) {
		put('ws_mail_conversations', array('id' => $n, 'message_id' => $n * 10));
		foreach (array($n, $n + 100) as $item) {
			put('ws_mail_items', array('id' => $item, 'conversation_id' => $n));
			$rows[] = array('id' => $item, 'sender_kind' => 'mail', 'sender_id' => $item);
		}
		if ($n % 3 === 0) { put('ws_mail_reads', array('conversation_id' => $n, 'user_id' => 2, 'item_id' => $n)); }
		if ($n % 5 === 0) { put('ws_mail_reads', array('conversation_id' => $n + 200, 'user_id' => 2, 'item_id' => 900)); put('ws_mail_items', array('id' => $n + 500, 'conversation_id' => $n + 200)); $rows[] = array('id' => 0, 'sender_kind' => 'mail', 'sender_id' => $n + 500); }
		put('ws_mail_reminders', array('id' => $n * 2, 'conversation_id' => $n, 'user_id' => 2, 'kind' => WS_MAIL_REMIND_LATER, 'woken_at' => $n % 2));
		put('ws_mail_reminders', array('id' => $n * 2 + 1, 'conversation_id' => $n, 'user_id' => 5, 'kind' => WS_MAIL_REMIND_LATER, 'woken_at' => 1));
	}
	return array_reverse($rows);
}
function stored() { return array(db_items('SELECT * FROM ws_mail_reads ORDER BY conversation_id, user_id'), db_values('SELECT id FROM ws_mail_reminders ORDER BY id')); }
$viewer = ws_viewer(pg_load_user_row(2));
ws_mail_read_rows($viewer, mails(1));
$rows = mails(15);
foreach (db_items('SELECT conversation_id, MAX(id) AS item_id FROM ws_mail_items GROUP BY conversation_id') as $row) { ws_mail_read_mark(2, (int) $row['conversation_id'], (int) $row['item_id']); }
$one = stored();
$rows = mails(15);
$asked = array();
ws_mail_read_rows($viewer, $rows);
$out['many'] = $asked;
$out['same'] = ($one === stored());
$out['marks'] = count($one[0]);
$out['reminders'] = count($one[1]);
$asked = array();
ws_mail_read_rows($viewer, $rows);
$out['again'] = $asked;
$out['kept'] = ($one === stored());
$rows = mails(3);
$asked = array();
ws_mail_read_rows($viewer, $rows);
$out['few'] = $asked;
$asked = array();
ws_mail_notice_read(2, array());
$out['empty'] = $asked;
PHP
	);

	if ($run === null) {
		return;
	}

	$writes = function ($queries) {
		return array_values(array_map(function ($sql) { return substr($sql, 0, 6); }, array_filter((array) $queries, function ($sql) { return strpos($sql, 'SELECT') !== 0; })));
	};

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array(true, 18, 22), array($run['same'] ?? null, $run['marks'] ?? null, $run['reminders'] ?? null), 'the rows one conversation after another leaves: the marks never go back, the reminders that woke are done, nobody else\'s');
	pg_assert_same(count($run['few'] ?? array()), count($run['many'] ?? array(1)), 'as many queries for 18 conversations as for 3');
	pg_assert_same(array('INSERT', 'DELETE'), $writes($run['many'] ?? array()), 'one write of the marks, one of the reminders');
	pg_assert_same(array(array(), true), array($writes($run['again'] ?? array('x')), $run['kept'] ?? null), 'opened again: nothing is written');
	pg_assert_same(array(), $run['empty'] ?? null, 'no conversation is not every conversation');
}
