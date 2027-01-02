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
function lang($text) { if (is_array($text) && !empty($text['if_known'])) { return null; } return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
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
table('contacts', 'id file_id', 'first_name last_name business_country image'); table('ws_profiles', 'user_id excluded day_minutes workdays', 'title quiet_hours status');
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
table('ws_channel_agents', 'channel_id agent_id loop_guard'); table('ws_reactions', 'id message_id sender_id created_at', 'emoji sender_kind'); table('ws_checks', 'id message_id line user_id checked_at app_id'); table('config', 'ws_voice_enabled ws_claude_enabled ws_claude_app_id ws_claude_hold_until', 'ws_claude_error ws_claude_routine_url ws_claude_token'); table('ws_ai_drafts', 'id message_id request_id', 'status'); table('config_text', 'id', 'name value');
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

function pg_picture_load() {}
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
table('ws_flow_run_steps', 'id run_id pass', 'node_id status wait_event wait_key');
table('ws_flow_runs', 'id version_id');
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

// The requests of the agents' routes: read as a list, each as it is alone.
function test_workspace_messages_read_together_api_requests()
{
	$run = workspace_messages_read_together_test_run(<<<'PHP'
function pg_load_user_rows($ids) { $rows = array(); foreach (db_items("SELECT user.*, user_id AS id, user_role AS role, user_username AS username FROM user WHERE user_id IN (" . implode(',', array_map('intval', $ids)) . ")") as $row) { $rows[(int) $row['id']] = $row; } return $rows; }
function pg_user_has_disabled_at() { return true; }
function pg_user_id_is_disabled($id) { return (int) db_value("SELECT user_disabled_at FROM user WHERE user_id = " . (int) $id) > 0; }
function pg_user_is_disabled($row) { return (int) ($row['user_disabled_at'] ?? 0) > 0; }
function api_time($time) { return (int) $time; }
foreach (array('URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.test', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap') as $name => $value) { defined($name) || define($name, $value); }
$GLOBALS['pdo']->exec('ALTER TABLE user ADD COLUMN user_disabled_at INTEGER DEFAULT 0; ALTER TABLE ws_ai_requests ADD COLUMN note_text TEXT; ALTER TABLE ws_ai_requests ADD COLUMN agent_id INTEGER');
put('user', array('user_id' => 6, 'user_role' => 0, 'user_username' => 'person6', 'user_disabled_at' => 5));
table('api_apps', 'id owner_user_id', 'name');
put('api_apps', array('id' => 78, 'name' => 'Stock'));
db('DROP TABLE ws_tasks');
table('ws_tasks', 'id channel_id creator_id department_id deleted_at', 'title description status priority start_date due_date delegate');
table('ws_task_assignees', 'task_id user_id assigned_at');
// The second is of a channel two people read, the third of a channel nobody
// is in with one person on it, the fourth is in the bin.
foreach (array(1 => 1, 2 => 2, 3 => 3, 4 => 1) as $id => $channel) { put('ws_tasks', array('id' => $id, 'channel_id' => $channel, 'creator_id' => 3, 'title' => 'Tagged task ' . $id, 'status' => 'todo', 'priority' => 'normal', 'deleted_at' => ($id === 4) ? 5 : 0)); }
put('ws_task_assignees', array('task_id' => 3, 'user_id' => 5, 'assigned_at' => 1));
require_once PG_FUNCTIONS_DIR . '/includes/fn/ws_file_groups.php';
foreach (array('api_claude', 'request_place', 'api_requests_read', 'agent_wait') as $file) { require_once PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'; }
// Eight kinds in turn: a reply, a recording, a group of files, an
// application's words, messages that waited, those whose head was deleted, a
// reply to a deleted message, and one in a channel the asker does not read.
function requests($count) {
	$ids = array();
	for ($n = 0; $n < $count; $n++) {
		$kind = $n % 8;
		$note = '';
		$parent = in_array($kind, array(0, 6), true) ? message(array('body' => 'Asked <@user:' . (($n % 5) + 1) . '> **before**', 'file_id' => $GLOBALS['next'] + 5001, 'file_name' => 'old.mp3', 'deleted_at' => ($kind === 6) ? 5 : 0)) : 0;
		if ($parent) { put('ws_voice', array('file_id' => $parent + 5000, 'status' => 'done', 'transcript' => 'Old words ' . $parent)); }
		$values = array('body' => 'Ask ' . $n . ' <@user:' . (($n % 3) + 1) . '>' . ' <#channel:' . (($n % 3) + 1) . '> <#task:' . (($n % 4) + 1) . '>', 'parent_id' => $parent, 'channel_id' => ($kind === 7) ? 3 : 1);
		if ($kind === 1) { $values += array('file_id' => $GLOBALS['next'] + 5001, 'file_name' => 'voice.mp3'); }
		if ($kind === 2) { $values += array('file_id' => $GLOBALS['next'] + 5001, 'file_name' => 'one.png', 'file_group' => $GLOBALS['next'] + 1); }
		if ($kind === 3) { $values += array('sender_kind' => 'app', 'sender_id' => 78); }
		$first = in_array($kind, array(4, 5), true) ? message(array('body' => 'First <@user:2> <#channel:2> <#task:3>')) : 0;
		$middle = ($kind === 5) ? message(array('body' => 'Second <#task:1>', 'sender_kind' => 'app', 'sender_id' => 78)) : 0;
		$id = message($values + array('deleted_at' => ($kind === 5) ? 5 : 0));
		if ($kind === 1) { put('ws_voice', array('file_id' => $id + 5000, 'status' => 'done', 'transcript' => 'Words ' . $id)); }
		if ($kind === 2) { message(array('file_id' => $id + 6000, 'file_name' => 'two.pdf', 'file_group' => $id)); message(array('file_id' => $id + 7000, 'file_name' => 'gone.pdf', 'file_group' => $id, 'deleted_at' => 5)); }
		if ($first) { $note = json_encode(array('waited' => array_map(function ($m) { return array('m' => $m); }, array_values(array_filter(array($first, $middle, $id)))))); }
		put('ws_ai_requests', array('id' => $id, 'channel_id' => $values['channel_id'], 'message_id' => $id, 'requested_by' => array(1, 2, 5, 6, 1, 2, 5)[$n % 7], 'status' => 'queued', 'agent' => 'agent:1', 'note_text' => $note, 'created_at' => 9));
		$ids[] = $id;
	}
	return db_items('SELECT * FROM ws_ai_requests WHERE id IN (' . implode(',', $ids) . ') ORDER BY id');
}
$listed = function ($viewer, $rows) { $rows = ws_api_requests_waited_rows($rows); return ws_api_requests_present($viewer, $rows, ws_request_places($rows, null, true), true); };
$viewer = ws_viewer(pg_load_user_row(1));
$listed($viewer, requests(56));
foreach (array(56, 168) as $count) {
	$rows = requests($count);
	db('UPDATE ws_ai_requests SET message_id = message_id - 1 WHERE id IN (SELECT id FROM ws_messages WHERE deleted_at > 0)');
	$rows = db_items('SELECT * FROM ws_ai_requests WHERE id >= ' . (int) $rows[0]['id'] . ' ORDER BY id');
	$asked = array();
	$listed($viewer, $rows);
	$out['asked'][$count] = $asked;
}
foreach (array('person' => $viewer, 'application' => ws_viewer_scoped($viewer, array('workspace:read'))) as $who => $reader) {
	$rows = requests(56);
	$copies = $rows;
	$store = &ws_rows_ahead_store();
	$store = array('message' => array(12345 => array('id' => 12345)));
	$together = $listed($reader, $rows);
	$out[$who]['store'] = $store;
	$store = array();
	foreach ($copies as $n => $row) {
		$row = ws_agent_waited_row($row);
		$alone = ws_agent_waited_present($reader, $row, ws_api_claude_request_present($reader, $row));
		if (json_encode($alone) !== json_encode($together[$n])) { $out[$who]['other'][] = array($n, $alone, $together[$n]); }
	}
	$out[$who]['store after one'] = $store;
	$out[$who]['given'] = array_column($together, 'message');
	$out[$who]['names'] = array_column(array_column($together, 'requested_by'), 'app_name');
}
foreach (ws_ai_viewers(array(1, 2, 3, 4, 5, 6, 99, 0, 2)) as $id => $person) { $out['people'][$id] = array(json_encode($person) === json_encode(ws_ai_viewer($id)), $person !== null); }
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(count((array) ($run['asked'][56] ?? array('none'))), count((array) ($run['asked'][168] ?? array())), 'as many queries for 168 requests as for 56');
	pg_assert_same(array(1 => array(true, true), 2 => array(true, true), 3 => array(true, false), 4 => array(true, false), 5 => array(true, true), 6 => array(true, false), 99 => array(true, false), 0 => array(true, false)), $run['people'] ?? null, 'several people as each alone');

	foreach (array('person', 'application') as $who) {
		$given = $run[$who]['given'] ?? array();
		pg_assert_same(array(), $run[$who]['other'] ?? array(), $who . ': each as it is alone');
		pg_assert_same(56, count($given), $who . ': every request');
		pg_assert_same(array('message' => array(12345 => array('id' => 12345))), $run[$who]['store'] ?? null, $who . ': what the caller had read ahead stays');
		pg_assert_same(array(), $run[$who]['store after one'] ?? null, $who . ': one request leaves nothing kept');
		pg_assert_contains('before', $given[0]['reply_to_text'] ?? '', $who . ': the words it answers');
		pg_assert_contains('Old words', $given[0]['reply_to_transcript'] ?? '', $who . ': their transcript');
		pg_assert_contains('Words', $given[1]['transcript'] ?? '', $who . ': the recording\'s words');
		pg_assert_same(array('one.png', 'two.pdf'), array_column($given[2]['files'] ?? array(), 'name'), $who . ': the group without its deleted file');
		pg_assert_contains('First', $given[4]['text'] ?? '', $who . ': the messages that waited');
		pg_assert_same($who === 'person', strpos($given[5]['text'] ?? '', 'Tagged task 1') !== false, $who . ': the title of a tagged task goes by the scope');
		pg_assert_contains('Second', $given[5]['text'] ?? '', $who . ': a deleted one hands on to the next');
		pg_assert_same(null, $given[6]['reply_to_id'] ?? null, $who . ': a deleted message is not answered');
		pg_assert_same('', $given[7]['body'] ?? null, $who . ': a closed place gives no words');
		pg_assert_true(in_array('Stock', $run[$who]['names'] ?? array(), true), $who . ': the application is named');
	}
}

// The quiet hours of whoever a page of questions asks.
function test_workspace_messages_read_together_quiet_hours_once()
{
	$run = workspace_messages_read_together_test_run(<<<'PHP'
define('WS_DAY_MINUTES', 480);
define('WS_WORKDAYS', 31);
function pg_time_format_code() { return 'H:i'; }
function pg_timezone_person($name, $site) { return $name ? $name : 'UTC'; }
foreach (array('quiet_hours', 'person_status') as $module) { require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'; }
foreach (array(2, 5) as $id) { put('ws_profiles', array('user_id' => $id, 'quiet_hours' => '{"start":"22:00","end":"07:00"}')); }
$viewer = ws_viewer(pg_load_user_row(1));
$now = 1700000000;
$pages = array(array(2), array(4), array(5, 2), array(2, 5, 4), array(2));
$held = array();
foreach ($pages as $people) { $out['page'][] = ws_agent_question_away_for($people, $viewer, $now, $held); }
$asked = array();
foreach ($pages as $people) { ws_agent_question_away_for($people, $viewer, $now + 60, $held); }
$out['asked'] = $asked;
foreach ($pages as $people) { $out['alone'][] = ws_agent_question_away_for($people, $viewer, $now); }
$out['held'] = array($held['away_now'], $held['quiet_left']);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array(), $run['asked'] ?? null, 'nobody is read again for the page\'s next question');
	pg_assert_same($run['alone'] ?? null, $run['page'] ?? array(), 'each line as it is alone');
	pg_assert_contains('person2 is in quiet hours', $run['page'][0] ?? '', 'a person in quiet hours is told');
	pg_assert_same('', $run['page'][3] ?? null, 'nothing while one of them can answer');
	pg_assert_same(array(1700000000, array(2 => 31600, 4 => 0, 5 => 31600)), $run['held'] ?? null, 'one moment, each person once');
}

// The requests on a task: its notes, the runs before each request, the agents
// of its channel and the tags each asker sees, read as a list.
function test_workspace_messages_read_together_api_requests_on_tasks()
{
	$run = workspace_messages_read_together_test_run(<<<'PHP'
function pg_load_user_rows($ids) { $rows = array(); foreach (db_items("SELECT user.*, user_id AS id, user_role AS role, user_username AS username FROM user WHERE user_id IN (" . implode(',', array_map('intval', $ids)) . ")") as $row) { $rows[(int) $row['id']] = $row; } return $rows; }
function pg_user_has_disabled_at() { return true; }
function pg_user_id_is_disabled($id) { return (int) db_value("SELECT user_disabled_at FROM user WHERE user_id = " . (int) $id) > 0; }
function pg_user_is_disabled($row) { return (int) ($row['user_disabled_at'] ?? 0) > 0; }
function api_time($time) { return (int) $time; }
$GLOBALS['pdo']->exec('ALTER TABLE user ADD COLUMN user_disabled_at INTEGER DEFAULT 0; DROP TABLE ws_ai_requests; DROP TABLE ws_tasks; DROP TABLE ws_channel_agents');
put('user', array('user_id' => 6, 'user_role' => 0, 'user_username' => 'person6', 'user_disabled_at' => 5));
table('api_apps', 'id owner_user_id', 'name');
table('ws_ai_requests', 'id channel_id message_id note_id requested_by reply_message_id created_at sent_at claimed_at answered_at task_id held_until', 'status agent error ai_state note_text note_reply');
table('ws_channel_agents', 'channel_id agent_id allowed loop_guard');
table('ws_tasks', 'id channel_id creator_id department_id deleted_at delegated_by created_at', 'title description status priority start_date due_date delegate');
table('ws_task_assignees', 'task_id user_id assigned_at');
table('ws_task_notes', 'id task_id sender_id created_at edited_at deleted_at', 'sender_kind body');
table('ws_task_checks', 'task_id'); table('ws_ai_changes', 'id task_id');
// The columns the assistants wait for before they are given a task.
foreach (array('ws_channels' => 'ai_access', 'config' => 'ws_ai_license_state', 'ws_tasks' => 'notes_count') as $table => $column) { $GLOBALS['pdo']->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' INTEGER DEFAULT 0'); $GLOBALS['tables'][$table][] = $column; }
foreach (array('ws_ai_enabled', 'ws_ai_app_id', 'subscription_key', 'ws_ai_license_checked', 'ws_ai_license_expires', 'ws_ai_model', 'ws_ai_error', 'ws_ai_hold_until') as $column) { $GLOBALS['pdo']->exec('ALTER TABLE config ADD COLUMN ' . $column . ' TEXT'); }
$GLOBALS['pdo']->exec("UPDATE ws_agents SET status = 'active'");
put('ws_channels', array('id' => 4, 'kind' => 'public', 'name' => 'channel4', 'created_by' => 5));
foreach (array(1, 2, 3) as $id) { put('ws_channel_agents', array('channel_id' => $id, 'agent_id' => 1, 'allowed' => 1)); }
put('ws_channel_agents', array('channel_id' => 4, 'agent_id' => 1, 'allowed' => 0));
foreach (array('api_resources', 'api_claude', 'request_place', 'api_requests_read', 'agent_wait') as $file) { require_once PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'; }
$last = 0;
// Channel 1 is open, 2 has two members, 4 lets no agent be asked; the asker
// of each task is on it. One in eight is answered, one is in the bin.
// $askers ask in turn, and see different channels and tasks.
function requests_on_tasks($count, $askers = array(1, 2, 5, 6)) {
	$ids = array();
	for ($n = 0; $n < $count; $n++) {
		$task = ++$GLOBALS['last'];
		$asker = $askers[$n % count($askers)];
		put('ws_tasks', array('id' => $task, 'channel_id' => array(1, 1, 2, 4, 1)[$n % 5], 'creator_id' => $asker, 'title' => 'Task ' . $task, 'description' => 'Of <@user:' . (($n % 5) + 1) . '> in <#channel:2> <#channel:3> after <#task:' . max(1, $task - 3) . '>', 'status' => 'todo', 'priority' => 'normal', 'delegate' => ($n % 2) ? 'agent:1' : '', 'deleted_at' => ($n % 8 === 6) ? 5 : 0));
		foreach (array(2, 5) as $person) { put('ws_task_assignees', array('task_id' => $task, 'user_id' => $person, 'assigned_at' => $person)); }
		for ($note = 1; $note <= ($n % 3) * 7; $note++) {
			put('ws_task_notes', array('id' => ($task * 100) + $note, 'task_id' => $task, 'sender_kind' => 'user', 'sender_id' => ($note % 5) + 1, 'body' => 'Note ' . $note . ' <#channel:2>', 'created_at' => 1000 + intdiv($note, 2), 'deleted_at' => ($note === 5) ? 9 : 0));
		}
		for ($before = 1; $before <= $n % 6; $before++) {
			put('ws_ai_requests', array('id' => ($task * 100) + $before, 'task_id' => $task, 'requested_by' => ($before % 5) + 1, 'agent' => ($before === 2) ? 'app:3' : 'agent:1', 'status' => ($before === 4) ? 'failed' : 'answered', 'error' => ($before === 4) ? 'Broke' : '', 'note_text' => 'Before ' . $before . ' <#channel:2>', 'note_reply' => 'Done **' . $before . '**', 'created_at' => 9));
		}
		foreach (array(50, 51) as $at) { put('ws_ai_requests', array('id' => $ids[] = ($task * 100) + $at, 'task_id' => $task, 'requested_by' => $asker, 'status' => ($n % 8 === 7) ? 'answered' : 'queued', 'agent' => 'agent:1', 'note_text' => 'Do it <@user:2>', 'created_at' => 9)); }
	}
	return db_items('SELECT * FROM ws_ai_requests WHERE id IN (' . implode(',', $ids) . ') ORDER BY id');
}
$viewer = ws_viewer(pg_load_user_row(1));
$listed = function ($rows) use ($viewer) { return ws_api_requests_present($viewer, $rows, ws_request_places($rows, null, true), true); };
$listed(requests_on_tasks(8));
foreach (array(8, 24) as $count) { $rows = requests_on_tasks($count); $asked = array(); $listed($rows); $out['asked'][$count] = $asked; }
foreach (array(1 => array(1), 4 => array(1, 2, 5, 6)) as $count => $askers) {
	$rows = requests_on_tasks(8, $askers);
	$asked = array();
	$listed($rows);
	$out['askers'][$count] = array_values(array_filter($asked, function ($query) { return (bool) preg_match('/FROM (ws_channels|ws_tasks|ws_task_assignees|ws_channel_members) /', $query); }));
}
$rows = requests_on_tasks(24);
$together = $listed($rows);
$out['store'] = ws_rows_ahead_store();
foreach ($rows as $n => $row) {
	$given = $together[$n]['task'];
	if (json_encode(ws_api_claude_task_present($row)) !== json_encode($given)) { $out['other'][] = array($n, ws_api_claude_task_present($row), $given); }
	if ($given['id']) {
		$one = ws_ai_task_words(ws_ai_viewer((int) $row['requested_by']), ws_task($given['id']));
		if (array($one['description'], $one['notes'], $one['assignees']) !== array($given['description'], $given['notes'], $given['assignees'])) { $out['brief'][] = $n; }
	}
	$out['given'][(int) ($n / 2)][] = $given;
}
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(count((array) ($run['askers'][1] ?? array('none'))), count((array) ($run['askers'][4] ?? array())), 'the tagged records of four askers read as those of one');
	pg_assert_same(count((array) ($run['asked'][8] ?? array('none'))), count((array) ($run['asked'][24] ?? array())), 'as many queries for 48 requests as for 16');
	pg_assert_same(array(), $run['other'] ?? array(), 'each task as it is alone');
	pg_assert_same(array(), $run['brief'] ?? array(), 'the words an assistant\'s brief says');
	pg_assert_same(array(), $run['store'] ?? null, 'nothing read ahead is kept');

	$given = $run['given'] ?? array();
	$is_given = array_map(function ($pair) { return $pair[0]['id'] > 0; }, $given);
	pg_assert_same(array(true, true, true, false, true, true, false, false), array_slice($is_given, 0, 8), 'a disabled asker, a binned task and an ended request give nothing');
	pg_assert_false($is_given[8] ?? true, 'an agent not allowed in the channel is given nothing');
	pg_assert_same(10, count($given[2][0]['notes'] ?? array()), 'the last ten notes');
	pg_assert_contains('Note 4 ', $given[2][0]['notes'][0] ?? '', 'the oldest first');
	pg_assert_contains('Note 14 ', $given[2][0]['notes'][9] ?? '', 'the latest last');
	pg_assert_same(array('Done 3', '', 'Done 5'), array_column($given[5][0]['earlier'] ?? array(), 'answer'), 'the last three runs, no proposal');
	pg_assert_contains('channel2', $given[1][0]['description'] ?? '', 'a member reads the private channel\'s name');
	pg_assert_true((strpos($given[2][0]['description'] ?? 'channel2', 'channel2') === false) && (strpos(json_encode($given[2][0]['notes'] ?? 'channel2'), 'channel2') === false), 'the next asker does not');
}

// "Deleted tasks": who may bring each back, who deleted it, what is on an
// invoice.
function test_workspace_messages_read_together_deleted_tasks()
{
	$run = workspace_messages_read_together_test_run(<<<'PHP'
$GLOBALS['pdo']->exec('DROP TABLE ws_tasks');
table('ws_tasks', 'id channel_id creator_id department_id deleted_at', 'title');
table('ws_task_assignees', 'task_id user_id assigned_at');
table('ws_task_time', 'id task_id user_id minutes invoice_id started_at');
$line = function ($task, $channel, $person, $at) { message(array('channel_id' => $channel, 'task_id' => $task, 'kind' => 'system', 'body' => '<@user:' . $person . '> deleted it', 'created_at' => $at)); };
$fill = function ($rounds) use ($line) {
	$GLOBALS['pdo']->exec('DELETE FROM ws_tasks; DELETE FROM ws_task_time');
	for ($n = 0; $n < $rounds; $n++) {
		$id = ($GLOBALS['next'] * 10) + 1000;
		foreach (array('mine' => array(0, 1), 'personal of another' => array(0, 2), 'open' => array(1, 2), 'private of others' => array(3, 2), 'private, made it' => array(3, 1), 'no line' => array(1, 1)) as $title => $of) {
			put('ws_tasks', array('id' => ++$id, 'title' => $title, 'channel_id' => $of[0], 'creator_id' => $of[1], 'deleted_at' => 1700500000 + $id));
			if ($title === 'open') { $line($id, 1, 3, 1700000000); $line($id, 2, 4, 1700600000); $line($id, 1, 5, 1700600000); $line($id, 1, 2, 1700600001); put('ws_task_time', array('task_id' => $id, 'invoice_id' => 7)); }
			if ($title === 'private, made it') { $line($id, 3, 1, 1700600000); put('ws_task_time', array('task_id' => $id)); }
		}
	}
};
foreach (array(1 => 'administrator', 2 => 'member') as $id => $who) {
	$viewer = ws_viewer(pg_load_user_row($id));
	$fill(1);
	foreach (ws_task_bin_list($viewer) as $task) { $out[$who][$task['title']] = array($task['channel'], $task['deleted_by'], $task['can_purge']); }
	$out['count'][$who] = ws_task_bin_count($viewer);
	$out['in channel'][$who] = array_column(ws_task_bin_list($viewer, 1), 'title');
	foreach (array(3, 30) as $rounds) { $fill($rounds); $asked = array(); $out['listed'][$who][] = count(ws_task_bin_list($viewer)); $out['asked'][$who][] = $asked; }
}
$out['kept'] = array(ws_rows_ahead_store(), ws_channel_rows_held());
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array('no line' => array('channel1', '', true), 'private, made it' => array('', 'person1', true), 'open' => array('channel1', 'person5', false), 'mine' => array('', 'person1', true)), $run['administrator'] ?? null, 'an administrator: an open channel\'s and their own');
	pg_assert_same(array('private of others', 'open', 'personal of another'), array_keys($run['member'] ?? array()), 'a member: their own');
	pg_assert_same(array('administrator' => 4, 'member' => 3), $run['count'] ?? null, 'the count of the view');
	pg_assert_same(array('administrator' => array('no line', 'open'), 'member' => array('open')), $run['in channel'] ?? null, 'one channel\'s');
	pg_assert_same(array('administrator' => array(12, 120), 'member' => array(9, 90)), $run['listed'] ?? null, 'every one');

	foreach (array('administrator', 'member') as $who) {
		pg_assert_same(count($run['asked'][$who][0] ?? array('none')), count($run['asked'][$who][1] ?? array()), $who . ': as many queries for ten times the tasks');
	}

	pg_assert_same(array(array(), array()), $run['kept'] ?? null, 'nothing read is kept');
}

/**
 * The cards of live pages and joined canvases: the world of the tests above
 * with tables bound to them. Tables: 1 is person 1's own, 2 theirs and
 * shared with 2, 3 lives in channel 2, 4 is person 5's and shared with
 * channel 2, 5 is in the bin, 6 belongs to an account that is gone and is
 * shared with 2, 7 is not there.
 *
 * @param string $scenario fills $out
 * @return array|null
 */
function workspace_messages_read_together_test_cards($scenario)
{
	return workspace_messages_read_together_test_run(<<<'PHP'
require PG_FUNCTIONS_DIR . '/includes/fn/data_tables.php';
table('ws_wtables', 'id user_id channel_id deleted_at deleted_by row_count revision created_at updated_at next_number card_message_id', 'name description');
table('ws_wtable_columns', 'id table_id'); table('ws_wtable_rows', 'id table_id'); table('ws_wtable_row_bin', 'id table_id row_id', 'links');
table('ws_wtable_shares', 'id table_id target_id created_by created_at', 'target_type level');
table('ws_canvas_tables', 'id message_id table_id bound_by_id created_at', 'access bound_by_kind');
foreach (array(1 => array(1, 0, 0), 2 => array(1, 0, 0), 3 => array(1, 2, 0), 4 => array(5, 0, 0), 5 => array(1, 0, 9), 6 => array(99, 0, 0)) as $id => $of) {
	put('ws_wtables', array('id' => $id, 'user_id' => $of[0], 'channel_id' => $of[1], 'deleted_at' => $of[2], 'name' => 'Table ' . $id));
}
foreach (array(array(2, 'user', 2, 'edit'), array(4, 'channel', 2, 'view'), array(6, 'user', 2, 'edit')) as $n => $share) {
	put('ws_wtable_shares', array('id' => $n + 1, 'table_id' => $share[0], 'target_type' => $share[1], 'target_id' => $share[2], 'level' => $share[3]));
}
// A picture is a drawing while its newest version has a document.
function pg_image_editor_canvas_open_doc($id, $stored = null) {
	$stored = ($stored === null) ? (string) db_value("SELECT name FROM files WHERE id = " . (int) $id) : $stored;
	return (($stored !== '') && (string) db_value("SELECT doc_json FROM file_versions WHERE file_id = " . (int) $id . " ORDER BY version_no DESC LIMIT 1") !== '') ? new stdClass() : null;
}
function drawn_file($id, $name, $versions) {
	put('files', array('id' => $id, 'name' => $id . '-' . $name, 'size' => 10));
	$page = substr($name, -5) === '.html';
	for ($n = 1; $n <= $versions; $n++) {
		put('file_versions', array('version_id' => $id * 10 + $n, 'file_id' => $id, 'version_no' => $n, 'source' => ($n === 3) ? 'restore' : 'agent', 'user_id' => 5, 'format' => $page ? 'html' : 'png', 'created_at' => 1700000000 + $id + $n, 'doc_json' => '{"page":1,"by":{"id":1,"kind":"ai","handle":"maker' . $n . '"}}'));
	}
}
// In turn: a page, a page with a drawing beside it, a page whose file is
// gone, an .html that is no page; with $drawings also a drawing with a page.
function cards_of($count, $channel = 1, $drawings = false) {
	$ids = array();
	for ($n = 0; $n < $count; $n++) {
		$state = $n % ($drawings ? 5 : 4);
		$file = $GLOBALS['next'] * 2 + 20001;
		$name = ($state === 4) ? 'canvas.png' : 'page.html';
		$ids[] = $id = message(array('channel_id' => $channel, 'file_id' => $file, 'file_name' => $name));
		if ($state !== 2) { drawn_file($file, $name, ($state === 3) ? 0 : 1 + $n % 3); }
		if (in_array($state, array(1, 4), true)) {
			drawn_file($file + 1, ($state === 1) ? 'canvas.png' : 'page.html', 2);
			put('ws_canvas_parts', array('message_id' => $id, 'part' => ($state === 1) ? 'drawing' : 'page', 'file_id' => $file + 1));
		}
		foreach (array(1, 2, 3, 4, 5, 6, 7) as $table) { put('ws_canvas_tables', array('id' => $id * 10 + $table, 'message_id' => $id, 'table_id' => $table, 'access' => ($table % 2) ? 'read' : 'write')); }
	}
	return db_items('SELECT * FROM ws_messages WHERE id IN (' . implode(',', $ids) . ') ORDER BY id');
}
// The names of the tables each card shows, '-' for one that shows nameless.
function tables_shown($payloads) {
	$shown = array();
	foreach ($payloads as $payload) {
		$page = $payload['file']['joined']['page'] ?? ($payload['file']['page'] ?? null);
		if ($page !== null) { $shown[] = implode(',', array_map(function ($table) { return ($table['reached'] !== ($table['name'] !== '')) ? '?' : ($table['reached'] ? (string) $table['id'] : '-'); }, $page['tables'])); }
	}
	return $shown;
}
PHP
	. "\n" . $scenario);
}

function test_workspace_messages_read_together_page_cards_no_query_a_card()
{
	$run = workspace_messages_read_together_test_cards(<<<'PHP'
$viewer = ws_viewer(pg_load_user_row(2));
ws_message_payloads($viewer, cards_of(4));
foreach (array(4, 40) as $count) {
	$rows = cards_of($count);
	$asked = array();
	$drawn = ws_message_payloads($viewer, $rows);
	$out['asked'][$count] = $asked;
	$out['cards'][$count] = count(tables_shown($drawn));
}
$rows = cards_of(40, 1, true);
$asked = array();
ws_message_payloads($viewer, $rows);
$out['documents'] = count(preg_grep('/^SELECT doc_json/', $asked));
$out['with drawings'] = count($asked);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array(4 => 2, 40 => 20), $run['cards'] ?? null, 'the cards of the pages and the joined canvases');
	pg_assert_same(count($run['asked'][4] ?? array('none')), count($run['asked'][40] ?? array()), 'as many queries for 40 messages as for 4');
	// A drawing's document may be megabytes: one at a time, and once a card.
	pg_assert_same(8, $run['documents'] ?? null, 'the document of each canvas whose own file is its drawing, once');
	pg_assert_same(count($run['asked'][40] ?? array()) + 8, $run['with drawings'] ?? null, 'and nothing else for it');
}

// What a card shows of its tables is each reader's own, whoever was asked
// before them in the same request, and asked again for every page of cards.
function test_workspace_messages_read_together_page_cards_keep_each_readers_rights()
{
	$run = workspace_messages_read_together_test_cards(<<<'PHP'
$rows = cards_of(10, 1, true);
foreach (array(1, 5, 2, 3, 4, 0, 2, 5, 1) as $turn => $id) {
	$viewer = $id ? ws_viewer(pg_load_user_row($id)) : (array('id' => 0, 'guest_id' => 6, 'member' => false) + ws_rights(array('id' => 0)));
	$together = ws_message_payloads($viewer, $rows);
	$alone = array();
	foreach ($rows as $row) { $alone = array_merge($alone, ws_message_payloads($viewer, array($row))); }
	$out['shown'][] = array($id, array_values(array_unique(tables_shown($together))), count(tables_shown($together)));
	$out['same'][] = json_encode($together) === json_encode($alone);
	// Each table asked by itself says the same.
	$one = array();
	foreach (array(1, 2, 3, 4, 5, 6, 7) as $table) { $one[] = ws_wtable_for($viewer, $table) ? $table : '-'; }
	$out['one'][] = implode(',', $one);
	$card = $together[1]['file']['joined'];
	$out['write'][$id] = array($card['can_restore'], $card['page']['can_bind']);
}
$out['card'] = $card;
$out['own drawing'] = $together[4]['file']['joined'];
$out['gone'] = array($together[2]['file'], $together[2]['file_gone']['name']);
$out['no page'] = array($together[3]['file']['page'], $together[3]['file']['joined']);
// Taken away between two pages of cards: the next one shows it.
$viewer = ws_viewer(pg_load_user_row(2));
db('DELETE FROM ws_wtable_shares WHERE table_id = 2');
$out['taken away'] = array_values(array_unique(tables_shown(ws_message_payloads($viewer, $rows))));
// What was read says nothing of a table: it is one not reached.
$read = array('bindings' => array(5 => array(array('table_id' => 1, 'access' => 'read'))), 'tables' => array(), 'shares' => array());
$out['not read'] = ws_canvas_tables_card(ws_viewer(pg_load_user_row(1)), array('id' => 5), true, $read)['tables'];
PHP
	);

	if ($run === null) {
		return;
	}

	$reached = array(1 => '1,2,3,4,-,-,-', 2 => '-,2,3,4,-,-,-', 5 => '-,-,-,4,-,-,-', 3 => '-,-,-,-,-,-,-', 4 => '-,-,-,-,-,-,-', 0 => '-,-,-,-,-,-,-');

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(9, count($run['shown'] ?? array()), 'every turn');

	foreach ($run['shown'] ?? array() as $turn => $shown) {
		pg_assert_same(array($reached[$shown[0]]), $shown[1], 'turn ' . $turn . ', reader ' . $shown[0] . ': the tables they reach by name, the others nameless');
		pg_assert_same(6, $shown[2], 'turn ' . $turn . ': on every card');
		pg_assert_same($reached[$shown[0]], $run['one'][$turn] ?? null, 'turn ' . $turn . ': as each table is asked by itself');
		pg_assert_same(true, $run['same'][$turn] ?? null, 'turn ' . $turn . ': drawn as each message alone');
	}

	pg_assert_same(array(array('drawing' => false, 'page' => true), true), $run['write'][2] ?? null, 'another member may put a version of the page back, not of the drawing');
	pg_assert_same(array(array('drawing' => true, 'page' => true), true), $run['write'][5] ?? null, 'the writer of both');
	pg_assert_same(array(array('drawing' => false, 'page' => false), false), $run['write'][3] ?? null, 'nobody without the right');
	pg_assert_same(array('-,-,3,4,-,-,-'), $run['taken away'] ?? null, 'a share taken away is gone from the next page of cards');
	pg_assert_same(array(array('id' => 1, 'name' => '', 'access' => 'read', 'reached' => false)), $run['not read'] ?? null, 'a table that was not read is not named');

	$versions = array_map(function ($row) { return $row['part'] . $row['version'] . $row['by'] . ($row['current'] ? '!' : ''); }, $run['card']['versions'] ?? array());
	pg_assert_same(array('drawing2maker2!', 'drawing1maker1', 'page2maker2!', 'page1maker1'), $versions, 'the versions of both parts, newest first');
	pg_assert_same(array(2, 'maker1', 'maker2'), array($run['card']['page']['version'] ?? null, $run['card']['page']['by'] ?? null, $run['card']['page']['edited_by'] ?? null), 'the page part');
	pg_assert_same(array(2, 2), array($run['own drawing']['drawing']['version'] ?? null, $run['own drawing']['page']['version'] ?? null), 'a drawing with a page beside it');
	pg_assert_same(array(null, 'page.html'), $run['gone'] ?? null, 'a page whose file is gone');
	pg_assert_same(array(null, null), $run['no page'] ?? null, 'an .html that is no page');
}
