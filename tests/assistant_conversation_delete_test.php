<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a conversation's deletion for good
 * (includes/workspace/assistant_conversation_delete.php) on an SQLite
 * database: what goes, and above all what never does: another person's, a
 * part another conversation goes on from, a channel's request, a file named
 * elsewhere, and everything where the key is no conversation of the person.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/assistant_conversations_world.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $scenario in the conversations' world with everything a line can
 * carry beside it. Line 1 (kept 1, talk 7) carries file 11, line 11 (kept 2,
 * talk 8) file 12, line 22 (kept 3, talk 7) file 13, line 41 of person 6
 * file 14; request 1 asked line 1, 2 line 11, 3 line 23, 4 line 41 and 5 a
 * line of the channel 30.
 *
 * @param string $scenario echoes one JSON value
 * @return mixed
 */
function assistant_conversation_delete_test_run($scenario)
{
	return assistant_conversations_test_view(<<<'PHP'
$pdo->exec("DROP TABLE ws_ai_requests; DROP TABLE files;
CREATE TABLE files (id INTEGER PRIMARY KEY, folder INT, name TEXT);
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, reply_message_id INT DEFAULT 0, requested_by INT DEFAULT 5, agent TEXT DEFAULT 'ai', status TEXT DEFAULT 'answered', ai_state TEXT, note_text TEXT DEFAULT 'words', note_reply TEXT DEFAULT 'words', error TEXT DEFAULT 'words', session_url TEXT DEFAULT 'u', mcp_task_note TEXT DEFAULT '', node_id TEXT DEFAULT 'n', design_base TEXT DEFAULT 'b', page_id INT DEFAULT 3, claimed_at INT DEFAULT 0, sent_at INT DEFAULT 0, answered_at INT DEFAULT 0, created_at INT DEFAULT 100, tokens_in INT DEFAULT 10, tokens_out INT DEFAULT 3);
CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, request_id INT DEFAULT 0, channel_id INT, message_id INT, decision_message_id INT DEFAULT 0, status TEXT DEFAULT 'pending', record_type TEXT DEFAULT 'order', reason TEXT DEFAULT 'why', decided_at INT DEFAULT 0);
CREATE TABLE ws_ai_drafts (id INTEGER PRIMARY KEY, request_id INT, message_id INT, status TEXT DEFAULT 'pending');
CREATE TABLE design_proposals (id INTEGER PRIMARY KEY, request_id INT DEFAULT 0, message_id INT, agent TEXT DEFAULT 'ai', status TEXT DEFAULT 'pending');
CREATE TABLE ws_message_quotes (message_id INT, quoted_id INT);
CREATE TABLE ws_message_forwards (message_id INT, source_message_id INT, body TEXT);
CREATE TABLE ws_reactions (message_id INT);
CREATE TABLE ws_polls (id INTEGER PRIMARY KEY, message_id INT, agent_question INT DEFAULT 0, result_message_id INT DEFAULT 0);
CREATE TABLE ws_poll_options (poll_id INT, file_id INT DEFAULT 0);
CREATE TABLE ws_poll_votes (poll_id INT);
CREATE TABLE ws_canvas_parts (message_id INT, file_id INT);
CREATE TABLE ws_refs (source_type TEXT, source_id INT, ref_type TEXT, ref_id INT);
CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, title TEXT, description TEXT DEFAULT '', source_message_id INT DEFAULT 0, checklist_message_id INT DEFAULT 0, cover_file_id INT DEFAULT 0);
CREATE TABLE ws_notes (id INTEGER PRIMARY KEY, body TEXT, source_message_id INT DEFAULT 0);
CREATE TABLE form_data (file_id INT);
CREATE TABLE products (id INTEGER PRIMARY KEY, full_description TEXT);
CREATE TABLE ws_inbox (message_id INT, kind TEXT);
ALTER TABLE ws_messages ADD COLUMN file_id INT DEFAULT 0;
ALTER TABLE ws_messages ADD COLUMN parent_id INT DEFAULT 0;
ALTER TABLE ws_channels ADD COLUMN last_message_id INT DEFAULT 0;
INSERT INTO files VALUES (11, 70, 'eleven.png'), (12, 80, 'twelve.png'), (13, 70, 'thirteen.png'), (14, 170, 'fourteen.png'), (15, 5, 'library.png');
UPDATE ws_messages SET file_id = 11 WHERE id = 1; UPDATE ws_messages SET file_id = 12 WHERE id = 11; UPDATE ws_messages SET file_id = 13 WHERE id = 22; UPDATE ws_messages SET file_id = 14 WHERE id = 41;
INSERT INTO ws_messages (id, channel_id, body) VALUES (300, 30, 'In a channel');
INSERT INTO ws_ai_requests (id, channel_id, message_id, reply_message_id) VALUES (1, 7, 1, 0), (2, 8, 11, 0), (3, 7, 23, 22), (4, 17, 41, 0), (5, 30, 300, 0);
UPDATE ws_ai_requests SET requested_by = 6 WHERE id = 4;
INSERT INTO ws_ai_changes (id, request_id, channel_id, message_id, status) VALUES (1, 3, 7, 22, 'pending'), (2, 3, 7, 22, 'applied'), (3, 5, 30, 300, 'pending'), (4, 4, 17, 41, 'pending');
INSERT INTO ws_reactions VALUES (22), (41), (300);
INSERT INTO ws_inbox VALUES (22, 'mention'), (300, 'mention');");
$deleted_files = array();
$freed = array();
$pieces = array();
$asks = array(7 => array(23 => 3, 61 => 9), 8 => array(23 => 1));
$locked = array();
function escape($text) { return e($text); }
function escape_like($text) { return $text; }
function ws_agent_undo_open($row, $now) { return (int) $row['decided_at'] > 0; }
function ws_change_types() { return array(); }
function ws_agent_undo_reverse($row) { return ((int) $row['id'] === 5) ? null : array(); }
function ws_agent_question_ready() { return true; }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_checklist_tasks_detach($message) { db("UPDATE ws_tasks SET description = 'the list', checklist_message_id = 0 WHERE checklist_message_id = " . (int) $message['id']); }
function ws_inbox_delete($where) { db('DELETE FROM ws_inbox WHERE ' . $where); }
function ws_talk_work_file($id) { return $GLOBALS['works'][(int) $id] ?? array(); }
function ws_talk_pieces_read($user) { return $GLOBALS['pieces']; }
function ws_talk_screen_asks($talk) { return $GLOBALS['asks'][$talk] ?? array(); }
function ws_talk_screen_asks_change($talk, $change) { $GLOBALS['asks'][$talk] = $change($GLOBALS['asks'][$talk]); return true; }
function ws_talk_piece_doc_path($id) { return '/nowhere/' . $id; }
function ws_talk_piece_change($user, $id, $change) { $GLOBALS['dropped'][] = $id; }
function ws_run_lock_take($agent) { return !in_array($agent, $GLOBALS['locked'], true); }
function ws_run_lock_leave($agent) { }
function pg_ignore_user_abort($on = true) { }
function log_activity($text, $user = '') { $GLOBALS['logged'][] = $text; }
function pg_picture_load() { }
function ws_talk_picture_copy_path($id) { return '/nowhere/copy-' . $id; }
function pg_file_versions_delete_file($id) { }
function pg_record_files_delete($files) { foreach ($files as $file) { $GLOBALS['deleted_files'][] = (int) $file['id']; db('DELETE FROM files WHERE id = ' . (int) $file['id']); } }
// The database of this world answers for its tables.
$delete = substr((string) file_get_contents($pg_dir . '/includes/workspace/assistant_conversation_delete.php'), 5);
$delete = preg_replace("~require_once\\(PG_FUNCTIONS_DIR \\. '/includes/(workspace/\\w+|fn/record_files|explorer/handle_file_usage|fn/picture_load)\\.php'\\);~", '', $delete);
eval(str_replace(array('pg_schema_has(', 'START TRANSACTION', '"COMMIT"'), array('has(', 'SAVEPOINT lines', '"RELEASE lines"'), $delete));
$files_source = substr((string) file_get_contents($pg_dir . '/includes/fn/record_files.php'), 5);
eval(str_replace(array('pg_schema_has(', 'function pg_record_files_delete('), array('has(', 'function real_files_delete('), $files_source));
eval(str_replace('pg_schema_has(', 'has(', substr((string) file_get_contents($pg_dir . '/includes/explorer/handle_file_usage.php'), 5)));
function has($table, $column = null)
{
	static $known = array();
	$known[$table] = $known[$table] ?? array_column(db_items('PRAGMA table_info(' . $table . ')'), 'name');
	return $known[$table] && (($column === null) || in_array($column, $known[$table], true));
}
$pdo->exec('PRAGMA case_sensitive_like = OFF');
if (method_exists($pdo, 'sqliteCreateFunction') || method_exists($pdo, 'createFunction')) {
	pg_test_sqlite_function($pdo, 'REGEXP', function ($pattern, $text) { return (int) preg_match('/' . $pattern . '/', (string) $text); });
}
/** Every row of the database, by table. */
function all_rows()
{
	$out = array();
	foreach (db_values("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name") as $table) { $out[$table] = db_items('SELECT * FROM ' . $table); }
	return $out;
}
function ids($table, $where = '1 = 1') { return array_map('intval', db_values('SELECT id FROM ' . $table . ' WHERE ' . $where . ' ORDER BY id')); }
/** The person says yes. */
function gone($viewer, $key, $more = array()) { return ws_conversation_delete($viewer, array('key' => $key, 'yes' => 1) + $more); }

PHP
		. $scenario);
}

function test_assistant_conversation_delete_of_a_wrong_id_deletes_nothing()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$before = all_rows();
$said = array();
foreach (array('', '0', '99', '5', '1', 'now', 'now-17', 'now-30', 'now-99', 'now-8', "3' OR '1'='1", '3 OR 1=1', '-3', array('3'), null) as $key) { $said[] = gone($five, $key)['message'] ?? 'deleted'; }
$said[] = gone($five, 'now', array('assistant' => 'nobody'))['message'] ?? 'deleted';
foreach (array(array('id' => 0) + $five, array('member' => false) + $five, array('of_request' => true) + $five) as $who) {
	$said[] = gone($who, '3')['message'] ?? 'deleted';
	$said[] = gone($who, '', array('all' => 1))['message'] ?? 'deleted';
}
$caller = array('id' => 1);
$said[] = gone($five, '3')['message'] ?? 'deleted';
$said[] = gone($five, '', array('all' => 1))['message'] ?? 'deleted';
$caller = null;
$out = array('said' => $said, 'same' => $before === all_rows());
// The question alone deletes nothing either; what no service took is not said to be sent.
$out['taken'] = array(strpos(ws_conversation_delete($five, array('key' => '4'))['data']['ask']['line'], 'What was sent') === false, strpos(ws_conversation_delete($five, array('key' => '2'))['data']['ask']['line'], 'What was sent to your Pinegrap AI service') !== false);
$ask = ws_conversation_delete($five, array('key' => '3'));
$out['asked'] = array($ask['data']['ask']['question'], $before === all_rows(), $deleted_files);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach ($run['said'] as $at => $said) {
		// 'now-8' (9) is this person's own, with nothing written in it; '1'
		// goes on in 2, which the list shows in its place.
		pg_assert_same(($at === 9) ? 'There is no line to delete here.' : 'This conversation is not there any more.', $said, 'key ' . $at);
	}

	pg_assert_same(true, $run['same'], 'nothing is touched');

	pg_assert_same(array('Delete this conversation?', true, array()), $run['asked']);
	pg_assert_same(array(true, true), $run['taken']);
}

function test_assistant_conversation_delete_leaves_another_one_begun_since()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$row = ws_conversations_answer($five, array())['data']['rows'][0];
$asked = array('key' => $row['key'], 'begins' => $row['begins']);
$out = array('row' => $asked, 'kept' => isset(ws_conversations_answer($five, array())['data']['rows'][1]['begins']), 'same' => isset(ws_conversation_delete($five, $asked)['data']['ask']));
// Another window begins a new conversation, and its first line is written.
$pdo->exec("UPDATE ws_channels SET era_floor = 62 WHERE id = 7; INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id) VALUES (6, 7, 'What is new?', 31, 62); INSERT INTO ws_messages (id, channel_id, body) VALUES (400, 7, 'Of the other window')");
ws_channel_floor_forget();
$before = all_rows();
foreach (array($asked, array('yes' => 1) + $asked, array('yes' => 1, 'key' => 'now', 'assistant' => 'ai', 'begins' => 31)) as $request) { $out['said'][] = ws_conversation_delete($five, $request)['message'] ?? 'deleted'; }
$out['said'][] = ws_conversation_continue($five, array('assistant' => 'claude', 'sent' => 1) + $asked)['message'] ?? 'went on';
$out['said'][] = ws_conversation_answer($five, $asked)['message'] ?? 'read';
$out['untouched'] = $before === all_rows();
$out['now'] = ws_conversation_delete($five, array('key' => 'now-7', 'begins' => 63, 'yes' => 1))['status'];
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('key' => 'now-7', 'begins' => 31), $run['row'], 'the row of now says where its conversation begins');
	pg_assert_same(array(false, true), array($run['kept'], $run['same']));
	pg_assert_same(array_fill(0, 5, 'A new conversation was started here since. Open Conversations again to find this one.'), $run['said']);
	pg_assert_true($run['untouched'], 'the conversation of the other window stays');
	pg_assert_same('success', $run['now']);
}

function test_assistant_conversation_delete_takes_what_hangs_on_its_lines()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$pdo->exec("INSERT INTO ws_message_quotes VALUES (61, 22), (300, 22), (22, 1);
INSERT INTO ws_message_forwards VALUES (300, 22, 'The copy');
INSERT INTO ws_tasks (id, title, source_message_id, checklist_message_id) VALUES (1, 'From it', 22, 23), (2, 'Other', 41, 0);
INSERT INTO ws_notes VALUES (1, 'Kept words', 22);
INSERT INTO ws_ai_drafts VALUES (1, 3, 22, 'pending'), (2, 5, 300, 'pending');
INSERT INTO design_proposals (id, request_id, message_id, agent, status) VALUES (1, 3, 22, 'ai', 'pending'), (2, 3, 22, 'ai', 'reverted'), (3, 3, 22, 'editor', 'pending'), (4, 3, 22, 'ai', 'applied');
INSERT INTO ws_refs VALUES ('message', 22, 'order', 12), ('message', 61, 'order', 12), ('note', 1, 'message', 22), ('note', 1, 'message', 61);
UPDATE ws_messages SET parent_id = 22 WHERE id = 61;
UPDATE ws_ai_changes SET decided_at = 50 WHERE id = 2");
$pieces = array(array('id' => 'a', 'request' => 3), array('id' => 'b', 'request' => 5));
$before = all_rows();
$ask = ws_conversation_delete($five, array('key' => '3'))['data']['ask'];
$answer = gone($five, '3');
$after = all_rows();
$names = array();
foreach ($after as $table => $rows) { foreach ($rows as $row) { foreach ($row as $column => $value) {
	if ((preg_match('/message_id$|^quoted_id$|^parent_id$/', $column) && ($column !== 'first_message_id') && ($column !== 'last_message_id')) && ((int) $value >= 21) && ((int) $value <= 30)) { $names[] = $table . '.' . $column; }
} } }
echo json_encode(array('ask' => $ask, 'answer' => $answer['data'], 'names' => $names, 'lines' => ids('ws_messages'), 'eras' => ids('ws_channel_eras'), 'changes' => ids('ws_ai_changes'), 'drafts' => ids('ws_ai_drafts'),
	'proposals' => ids('design_proposals'), 'files' => ids('files'), 'request' => db_item('SELECT * FROM ws_ai_requests WHERE id = 3'), 'others' => array($before['ws_ai_requests'][0] == $after['ws_ai_requests'][0], $before['ws_ai_requests'][3] == $after['ws_ai_requests'][3], $before['ws_ai_requests'][4] == $after['ws_ai_requests'][4]),
	'quotes' => db_items('SELECT * FROM ws_message_quotes'), 'copy' => db_item('SELECT * FROM ws_message_forwards'), 'task' => db_item('SELECT * FROM ws_tasks WHERE id = 1'), 'note' => db_item('SELECT * FROM ws_notes'),
	'line' => db_item('SELECT body, parent_id FROM ws_messages WHERE id = 61'), 'channel' => array(db_values('SELECT message_id FROM ws_reactions'), db_values('SELECT message_id FROM ws_inbox'), count($after['ws_refs'])), 'pieces' => $dropped, 'asks' => $asks,
	'again' => gone($five, '3')['message']));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('Deleted for good: 6 line{suffix:1}, 1 file{suffix:1}, 3 proposal{suffix:1} not applied. Kept: 2 applied change{suffix:1}, the Site Log, and notes, tasks and records made from it. 1 applied change{suffix:1} can no longer be undone. What was sent to your Pinegrap AI service is not deleted there.', $run['ask']['line']);
	pg_assert_same(array('began' => array(), 'text' => 'Conversation deleted'), $run['answer']);
	pg_assert_same(array(), $run['names'], 'nothing names a deleted line');
	pg_assert_same(array(1, 11, 31, 41, 55, 60, 61, 62, 300), $run['lines'], 'its lines alone');
	pg_assert_same(array(1, 2, 4, 5), $run['eras']);
	pg_assert_same(array(2, 3, 4), $run['changes'], 'the applied one stays, as those of a channel and of another person');
	pg_assert_same(array(2), $run['drafts']);
	pg_assert_same(array(2, 3, 4), $run['proposals'], 'applied, reverted and an editor\'s stay');
	pg_assert_same(array(11, 12, 14, 15), $run['files']);
	pg_assert_same(array(0, 0, '', '', '', '', null, 0), array((int) $run['request']['message_id'], (int) $run['request']['reply_message_id'], $run['request']['note_text'], $run['request']['note_reply'], $run['request']['error'], $run['request']['session_url'], $run['request']['ai_state'], (int) $run['request']['page_id']));
	pg_assert_same(array(5, 'ai', 'answered', 100, 10, 3), array((int) $run['request']['requested_by'], $run['request']['agent'], $run['request']['status'], (int) $run['request']['created_at'], (int) $run['request']['tokens_in'], (int) $run['request']['tokens_out']), 'the numbers of its requests stay');
	pg_assert_same(array(true, true, true), $run['others'], 'no other request is touched');
	pg_assert_same(array(), $run['quotes']);
	pg_assert_same('The copy', $run['copy']['body'], 'a copy forwarded elsewhere keeps its words');
	pg_assert_same(array('From it', 'the list'), array($run['task']['title'], $run['task']['description']), 'a task takes its list over');
	pg_assert_same('Kept words', $run['note']['body']);
	pg_assert_same(array('And more', 0), array($run['line']['body'], (int) $run['line']['parent_id']), 'a line that quoted one stays');
	pg_assert_same(array(array(41, 300), array(300), 2), array(array_map('intval', $run['channel'][0]), array_map('intval', $run['channel'][1]), $run['channel'][2]));
	pg_assert_same(array('a'), $run['pieces']);
	pg_assert_same(array(7 => array(61 => 9), 8 => array(23 => 1)), $run['asks'], 'the lines the screen was asked on, of this talk alone');
	pg_assert_same('This conversation is not there any more.', $run['again'], 'said twice it is gone once');
}

function test_assistant_conversation_delete_counts_no_file_that_is_gone()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$line = function () use ($five) { return ws_conversation_delete($five, array('key' => '3'))['data']['ask']['line']; };
$out = array($line());
$pdo->exec('UPDATE ws_messages SET file_id = 15 WHERE id = 23');
$out[] = $line();
// Both are deleted for good by somebody else.
$pdo->exec('DELETE FROM files WHERE id IN (13, 15)');
$out[] = $line();
echo json_encode(array_map(function ($line) { preg_match_all('/\d+ file[^,.]*/', $line, $found); return $found[0]; }, $out));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('1 file{suffix:1}'), array('1 file{suffix:1}', '1 file{suffix:1} used elsewhere'), array()), $run);
}

function test_assistant_conversation_delete_takes_all_parts_but_a_shared_one()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$pdo->exec('SAVEPOINT here');
$ai_on = 0;
gone($five, '2');
$out = array('whole' => array(ids('ws_channel_eras'), ids('ws_messages', 'id < 30'), $deleted_files));
$pdo->exec('ROLLBACK TO here');
$ai_on = 1;
$deleted_files = array();
$pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id, continues_id) VALUES (6, 9, 'The branch', 70, 79, 1); INSERT INTO ws_messages (id, channel_id, body) VALUES (75, 9, 'Of the branch')");
gone($five, '2');
$out['shared'] = array(ids('ws_channel_eras'), ids('ws_messages', 'id < 30'), $deleted_files, spans(ws_conversation_parts($five, '6')));
$pdo->exec('UPDATE ws_channels SET era_continues = 6 WHERE id = 8');
$out['one of now goes on from it'] = array(gone($five, '6')['message'] ?? 'deleted', ids('ws_channel_eras'));
$out['of now'] = array(gone($five, 'now-8')['data']['began'] ?? 'refused', ids('ws_channel_eras'));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(3, 4, 5), array(21, 22, 23, 24, 25, 26, 27)), array_slice($run['whole'], 0, 2), 'every part goes, also with an assistant that is switched off');
	pg_assert_same(array(11, 12), array_values(array_intersect(array(11, 12), $run['whole'][2])));
	pg_assert_same(array(array(1, 3, 4, 5, 6), array(1, 21, 22, 23, 24, 25, 26, 27), array(12), array(array(7, 1, 10), array(9, 70, 79))), $run['shared'], 'the part another one goes on from stays with its file');
	pg_assert_same('deleted', str_replace('This conversation is not there any more.', 'deleted', $run['one of now goes on from it'][0]));
	pg_assert_same(array(1, 3, 4, 5, 6), $run['one of now goes on from it'][1], 'one that goes on now is deleted as the one of now');
	pg_assert_same(array(array('claude'), array(3, 4, 5)), $run['of now']);
}

function test_assistant_conversation_delete_keeps_a_file_named_elsewhere()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$try = function ($sql) use ($pdo, $five) {
	$pdo->exec('SAVEPOINT here');
	$pdo->exec($sql);
	$asked = strpos(ws_conversation_delete($five, array('key' => '3'))['data']['ask']['line'], 'used elsewhere') !== false;
	$pdo->exec('ROLLBACK TO here');
	$pdo->exec('RELEASE here');
	$pdo->exec('DELETE FROM form_data; DELETE FROM products; DELETE FROM ws_notes; DELETE FROM ws_tasks; DELETE FROM ws_refs');
	return $asked;
};
$out = array();
foreach (array("SELECT 1", "UPDATE ws_messages SET file_id = 13 WHERE id = 300", "UPDATE ws_messages SET file_id = 13 WHERE id = 60", "INSERT INTO form_data VALUES (13)", "INSERT INTO products VALUES (1, 'See /thirteen.png here')",
	"INSERT INTO ws_notes VALUES (1, 'See thirteen.png', 0)", "INSERT INTO ws_tasks (id, cover_file_id) VALUES (1, 13)", "INSERT INTO ws_refs VALUES ('task', 1, 'file', 13)", "INSERT INTO ws_canvas_parts VALUES (300, 13)",
	"UPDATE files SET folder = 5 WHERE id = 13", "UPDATE ws_messages SET body = 'It is thirteen.png' WHERE id = 300") as $sql) { $out[$sql] = $try($sql); }
$pdo->exec("INSERT INTO products VALUES (1, 'See /thirteen.png here')");
gone($five, '3');
$out['kept'] = array(ids('files'), $deleted_files);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$kept = $run['kept'];
	unset($run['kept']);
	pg_assert_same(false, array_shift($run), 'named nowhere else it goes');

	foreach ($run as $sql => $asked) {
		pg_assert_same(true, $asked, $sql);
	}

	pg_assert_same(array(array(11, 12, 13, 14, 15), array()), $kept);
}

function test_assistant_conversation_delete_stops_what_runs_first()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$now = time();
$stopped = array();
$pdo->exec("INSERT INTO ws_ai_requests (id, channel_id, message_id, status, claimed_at) VALUES (8, 7, 60, 'running', $now), (9, 30, 300, 'running', $now)");
$locked = array('ai');
$before = ids('ws_messages');
$out = array('runs' => array(gone($five, 'now-7')['message'], ids('ws_messages') === $before, $stopped));
$locked = array();
$pdo->exec("UPDATE ws_ai_changes SET message_id = 60, status = 'applying' WHERE id = 1");
$out['applying'] = array(gone($five, 'now-7')['message'], ids('ws_messages') === $before);
$pdo->exec("UPDATE ws_ai_changes SET status = 'pending' WHERE id = 1");
$out['began'] = gone($five, 'now', array('assistant' => 'ai'))['data']['began'];
$out['left'] = array(ids('ws_messages', 'channel_id = 7 AND id BETWEEN 60 AND 62'), ids('ws_channel_eras'), ids('ws_messages', 'channel_id = 30'), shown(ws_conversations($five))[0]);
$out['channel'] = db_value('SELECT status FROM ws_ai_requests WHERE id = 9');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('The assistant is still working. It was asked to stop; try again in a moment.', true, array(8)), $run['runs']);
	pg_assert_same(array('Changes of this conversation are being applied. Try again in a moment.', true), $run['applying']);
	pg_assert_same(array('ai'), $run['began']);
	pg_assert_same(array(array(), array(1, 2, 3, 4, 5), array(300), array()), $run['left'], 'the empty state, every kept one as it was');
	pg_assert_same('running', $run['channel'], 'a request asked in a channel goes on');
}

function test_assistant_conversation_delete_takes_all_of_one_person()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$of_six = function () { return array(db_items('SELECT * FROM ws_messages WHERE channel_id IN (17, 30)'), db_items('SELECT * FROM ws_channel_eras WHERE channel_id = 17'), db_items('SELECT * FROM ws_ai_requests WHERE channel_id IN (17, 30)'), db_items('SELECT * FROM files WHERE folder IN (170, 5)'), db_items('SELECT * FROM ws_channels WHERE id IN (17, 30)')); };
$before = $of_six();
$figures = function () { return db_items('SELECT requested_by, agent, COUNT(*) n, SUM(tokens_in) i, SUM(tokens_out) o FROM ws_ai_requests GROUP BY requested_by, agent ORDER BY requested_by, agent'); };
$used = $figures();
$pdo->exec('UPDATE ws_messages SET file_id = 11 WHERE id = 11');
$ask = ws_conversation_delete($five, array('all' => 1))['data']['ask'];
$answer = gone($five, '', array('all' => 1))['data'];
echo json_encode(array('ask' => array($ask['question'], $ask['go']), 'answer' => $answer, 'six' => $before === $of_six(), 'figures' => $used === $figures(), 'list' => shown(ws_conversations($five)), 'talks' => ids('ws_channels'),
	'lines' => db_values("SELECT body FROM ws_messages WHERE channel_id IN (7, 8, 9) AND sender_kind <> 'system'"), 'eras' => ids('ws_channel_eras'), 'files' => $deleted_files, 'again' => gone($five, '', array('all' => 1))['data']['text'] ?? ''));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Delete all conversations?', 'Delete 4 conversation{suffix:1}'), $run['ask']);
	pg_assert_same('All conversations deleted', $run['answer']['text']);
	sort($run['answer']['began']);
	pg_assert_same(array('ai', 'claude', 'model:4'), $run['answer']['began']);
	pg_assert_same(true, $run['six'], 'another person\'s talk and a channel stay to the letter');
	pg_assert_same(true, $run['figures'], 'the allowance and the use figures read the same');
	pg_assert_same(array(array(array(), array(), ''), array(), array(5)), array($run['list'], $run['lines'], $run['eras']));
	pg_assert_same(array(7, 8, 9, 17, 30), $run['talks'], 'the talks themselves stay');
	sort($run['files']);
	pg_assert_same(array(11, 13), $run['files'], 'a file two talks name goes once');
}

function test_assistant_conversation_delete_cut_short_goes_on()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
$pdo->exec("INSERT INTO ws_ai_requests (id, channel_id, message_id, mcp_task_note) VALUES (10, 7, 62, 'person'); INSERT INTO ws_polls VALUES (1, 62, 1, 0), (2, 61, 0, 0); INSERT INTO ws_poll_options VALUES (1, 0), (2, 0)");
$part = ws_conversation_delete_parts($five, '3');
ws_conversation_delete_lines($five, $part[0], array(26, 27), $part);
$out = array('still' => array(in_array('3', array_map('strval', shown(ws_conversations($five))[1]), true), ids('ws_messages', 'id BETWEEN 21 AND 30')));
gone($five, '3');
$out['gone'] = array(ids('ws_messages', 'id BETWEEN 21 AND 30'), in_array(3, ids('ws_channel_eras'), true));
gone($five, 'now-7');
$out['question'] = array(db_item('SELECT message_id, mcp_task_note FROM ws_ai_requests WHERE id = 10'), ids('ws_polls'), db_values('SELECT poll_id FROM ws_poll_options'));
// A line written after the yes is not in it.
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (900, 7, 'One')");
$late = ws_conversation_delete_parts($five, 'now-7');
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (901, 7, 'Late')");
ws_conversation_delete_run($five, $late);
$out['late'] = array(ids('ws_messages', 'id >= 900'), ws_conversations($five)['now'][0]['title'] ?? '');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, array(21, 22, 23, 24, 25)), $run['still'], 'what is left is a conversation in the list');
	pg_assert_same(array(array(), false), $run['gone']);
	pg_assert_same(array(62, 'person'), array((int) $run['question'][0]['message_id'], $run['question'][0]['mcp_task_note']), 'what a person\'s count leaves out is still left out');
	pg_assert_same(array(array(1), array()), array($run['question'][1], $run['question'][2]), 'its question stays without its words');
	pg_assert_same(array(array(901), 'Late'), $run['late']);
}

function test_assistant_conversation_delete_with_no_request_leaves_what_names_none()
{
	$run = assistant_conversation_delete_test_run(<<<'PHP'
// 0 is "no request": a job's change over the API, a page proposal made
// without one, a tool run with its form. Row 1 and 2 of each stand elsewhere.
$pdo->exec("CREATE TABLE ws_mcp_calls (id INTEGER PRIMARY KEY, request_id INT DEFAULT 0, message_id INT DEFAULT 0, arguments TEXT DEFAULT 'typed');
DELETE FROM ws_ai_changes;
INSERT INTO ws_ai_changes (id, request_id, channel_id, message_id, status) VALUES (1, 0, 30, 300, 'pending'), (2, 0, 17, 0, 'dismissed'), (3, 0, 7, 26, 'pending'), (4, 0, 7, 26, 'applied'), (5, 3, 30, 0, 'failed'), (6, 5, 30, 300, 'pending');
INSERT INTO design_proposals (id, request_id, message_id, status) VALUES (1, 0, 300, 'pending'), (2, 0, 0, 'dismissed'), (3, 0, 26, 'pending'), (4, 0, 26, 'applied'), (5, 3, 0, 'pending'), (6, 5, 300, 'pending');
INSERT INTO ws_mcp_calls (id, request_id, message_id) VALUES (1, 0, 300), (2, 0, 0), (3, 0, 26), (4, 5, 300), (5, 3, 0)");
$state = function () { return array(ids('ws_ai_changes'), ids('design_proposals'), ids('ws_mcp_calls', "arguments = 'typed'"), ids('ws_ai_requests', "note_text = 'words'")); };
$part = ws_conversation_delete_parts($five, '3');
$out = array('nothing' => array(ws_conversation_delete_requests(array()), ws_conversation_delete_file_ids(array(), array())));
// Lines nobody asked anything on, then a lot with the request alone.
ws_conversation_delete_lines($five, $part[0], array(26, 27), $part);
$out['no request'] = $state();
ws_conversation_delete_lines($five, $part[0], array(23), $part);
$out['a request'] = $state();
$out['calls'] = ids('ws_mcp_calls');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(), array()), $run['nothing'], 'no line has no request and no file');
	pg_assert_same(array(array(1, 2, 4, 5, 6), array(1, 2, 4, 5, 6), array(1, 2, 4, 5), array(1, 2, 3, 4, 5)), $run['no request'], 'only what stands on its own lines goes');
	pg_assert_same(array(array(1, 2, 4, 6), array(1, 2, 4, 6), array(1, 2, 4), array(1, 2, 4, 5)), $run['a request'], 'what its own request made goes, on whatever line');
	pg_assert_same(array(1, 2, 3, 4, 5), $run['calls'], 'a call stays as a row');
}

/** The other readers of a talk (includes/fn/privacy_own_talks.php), the folder's deletion told in $GLOBALS. */
function assistant_conversation_delete_test_account($scenario)
{
	return assistant_conversation_delete_test_run(<<<'PHP'
$pdo->exec("CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_disabled_at INT DEFAULT 0); INSERT INTO user VALUES (5, 0), (6, 0);
CREATE TABLE ws_channel_agents (channel_id INT, agent TEXT);
ALTER TABLE ws_inbox ADD COLUMN channel_id INT DEFAULT 0;
ALTER TABLE design_proposals ADD COLUMN channel_id INT DEFAULT 0;
ALTER TABLE design_proposals ADD COLUMN summary TEXT DEFAULT 'told';
ALTER TABLE ws_channels ADD COLUMN created_at INT DEFAULT 0;
UPDATE ws_channels SET folder_id = 300 WHERE id = 30");
$folders = array();
function ws_talk_screen_asks_path($id) { return '/nowhere/asked-' . $id; }
function ws_folder_left_behind($id) { $GLOBALS['closed_folders'][] = $id; }
if (!function_exists('ws_channel_membership_forget')) { function ws_channel_membership_forget() { } }
function _pg_privacy_own_talks_load() { return true; }
function _pg_privacy_own_note_folders($id) { return array($id); }
function _pg_privacy_own_note_files_delete($ids, $name = '') { $GLOBALS['folders'][] = $ids[0]; }
function _pg_privacy_export_select($sql, $needs) { return array('rows' => $needs ? db_items($sql) : array(), 'truncated' => false); }
function ws_plain_refs_neutral($tokens) { $out = array(); foreach ($tokens as $token) { if ($token['sigil'] === '#') { $out[$token['type'] . ':' . $token['id']] = array('label' => 'an order'); } } return $out; }
function ws_plain_text($viewer, $body, $refs) { return ws_plain_line($viewer, $body, $refs); }
$source = substr((string) file_get_contents($pg_dir . '/includes/fn/privacy_own_talks.php'), 5);
$source = preg_replace("~require_once\\(PG_FUNCTIONS_DIR \\. '/includes/fn/privacy_own_notes\\.php'\\);~", '', $source);
eval(str_replace(array('pg_schema_has(', 'function _pg_privacy_own_talks_load('), array('has(', 'function real_talks_load('), $source));

PHP
		. $scenario);
}

function test_assistant_conversation_delete_goes_with_the_account()
{
	$run = assistant_conversation_delete_test_account(<<<'PHP'
$kept = function () { return array(db_items('SELECT * FROM ws_messages WHERE channel_id IN (17, 30)'), db_items('SELECT * FROM ws_channels WHERE id IN (17, 30)'), db_items('SELECT * FROM ws_channel_eras WHERE channel_id = 17'), db_items('SELECT * FROM ws_channel_members WHERE channel_id IN (17, 30)'), db_items('SELECT * FROM ws_ai_requests WHERE channel_id IN (17, 30)')); };
$before = $kept();
$sum = function () { return db_items('SELECT requested_by, COUNT(*) n, SUM(tokens_in) i FROM ws_ai_requests GROUP BY requested_by'); };
$used = $sum();
$pdo->exec("INSERT INTO ws_ai_requests (id, channel_id, message_id, status, claimed_at) VALUES (8, 7, 60, 'running', 9)");
$used = $sum();
$locked = array('ai');
$ai_on = 0;
$out = array('nobody' => pg_privacy_own_talks_erase(array(0, -5, 'x'), true), 'dry' => pg_privacy_own_talks_erase(array('5', 5), false), 'left' => count(ids('ws_channels')));
$pdo->exec("INSERT INTO ws_ai_changes (id, request_id, channel_id, message_id) VALUES (50, 0, 30, 300); INSERT INTO design_proposals (id, request_id, message_id) VALUES (50, 0, 300)");
$out['done'] = pg_privacy_own_talks_erase(array(5), true);
$out['no request'] = array(ids('ws_ai_changes', 'id = 50'), ids('design_proposals', 'id = 50'));
$pdo->exec('DELETE FROM ws_ai_changes WHERE id = 50; DELETE FROM design_proposals WHERE id = 50');
$out['rest'] = array(ids('ws_channels'), ids('ws_messages'), ids('ws_channel_eras'), $kept() === $before, $sum() === $used, $folders, $closed_folders);
$out['stopped'] = db_value('SELECT status FROM ws_ai_requests WHERE id = 8');
$out['again'] = pg_privacy_own_talks_erase(array(5), true);
$pdo->exec("INSERT INTO design_proposals (id, message_id, status, channel_id) VALUES (1, 41, 'applied', 17), (2, 300, 'applied', 30)");
$reason = function () { return db_values('SELECT reason FROM ws_ai_changes ORDER BY id'); };
$out['reasons'] = array($reason());
$pdo->exec("UPDATE ws_ai_changes SET status = 'applied' WHERE id = 4");
pg_privacy_own_talks_erasure(array(6), false);
$out['reasons'][] = $reason();
pg_privacy_own_talks_erasure(array(0, 6), true);
$out['reasons'][] = $reason();
$out['summaries'] = db_values('SELECT summary FROM design_proposals ORDER BY id');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, 4, 5), array($run['nobody'], $run['dry'], $run['left']), 'no account, no talk; the dry run counts and deletes nothing');
	pg_assert_same(4, $run['done']);
	pg_assert_same(array(array(17, 30), array(41, 55, 300), array(5), true, true, array(70, 80, 90), array(70, 80, 90)), $run['rest'], 'its talks whole, with an assistant that is off too; another person\'s, a channel and the token sums stay');
	pg_assert_same(array(array(50), array(50)), $run['no request'], 'a proposal elsewhere that names no request stays');
	pg_assert_same('cancelled', $run['stopped'], 'a run holds nothing up');
	pg_assert_same(0, $run['again']);
	pg_assert_same(array(array('why', 'why', 'why'), array('why', 'why', 'why'), array('why', 'why', '')), $run['reasons'], 'an applied change keeps its reason; an erasure empties it, of that person\'s talks alone');
	pg_assert_same(array('', 'told'), $run['summaries'], 'so is the summary of a page proposal');
}

// What an assistant wrote or wanted to write into the person's own memory is
// kept in the change records too: an erasure takes the words from there.
function test_assistant_conversation_delete_erasure_takes_own_memory_words()
{
	$run = assistant_conversation_delete_test_account(<<<'PHP'
$pdo->exec("DELETE FROM ws_ai_changes; ALTER TABLE ws_ai_changes ADD COLUMN requested_by INT DEFAULT 5; ALTER TABLE ws_ai_changes ADD COLUMN action TEXT DEFAULT 'create'; ALTER TABLE ws_ai_changes ADD COLUMN fields TEXT DEFAULT '[]'; ALTER TABLE ws_ai_changes ADD COLUMN snapshot TEXT; ALTER TABLE ws_ai_changes ADD COLUMN decided_by INT DEFAULT 0; ALTER TABLE ws_ai_changes ADD COLUMN error TEXT DEFAULT ''");
$add = function ($id, $by, $status, $memory, $snapshot, $type = 'memory_record') use ($pdo) {
	$fields = array(array('name' => 'title', 'from' => '', 'to' => 'OWN-WORDS'));
	if ($memory !== '') { $fields[] = array('name' => 'memory', 'from' => '', 'to' => $memory); }
	$pdo->prepare('INSERT INTO ws_ai_changes (id, request_id, channel_id, message_id, requested_by, status, record_type, fields, snapshot) VALUES (?, 5, 30, 300, ?, ?, ?, ?, ?)')->execute(array($id, $by, $status, $type, json_encode($fields), $snapshot ? json_encode($snapshot) : null));
};
$add(1, 5, 'applied', 'mine', null);
$add(2, 5, 'pending', 'mine', null);
$add(3, 5, 'applied', '', array('channel_id' => 0, 'user_id' => 5, 'text' => 'OWN-WORDS'));
$add(4, 5, 'applied', 'general', null);
$add(5, 5, 'pending', '', array('channel_id' => 30, 'user_id' => 0));
$add(6, 6, 'pending', 'mine', null);
$add(7, 5, 'applied', 'mine', null, 'order');
$add(8, 5, 'applying', 'mine', null);
$left = function () { return array(array_map('intval', db_values("SELECT id FROM ws_ai_changes WHERE fields LIKE '%OWN-WORDS%' OR snapshot LIKE '%OWN-WORDS%' ORDER BY id")), db_values('SELECT status FROM ws_ai_changes ORDER BY id')); };
pg_privacy_own_talks_erase(array(5), true);
pg_privacy_own_talks_erasure(array(5), false);
$out = array('before' => $left());
pg_privacy_own_talks_erasure(array(0, 5), true);
$out['after'] = $left();
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$status = array('applied', 'pending', 'applied', 'applied', 'pending', 'pending', 'applied', 'applying');
	pg_assert_same(array(array(1, 2, 3, 4, 5, 6, 7, 8), $status), $run['before'], 'a deletion and a dry run touch no change record');
	$status[1] = 'dismissed';
	pg_assert_same(array(array(4, 5, 6, 7, 8), $status), $run['after'], 'a shared memory\'s, another person\'s, another record\'s and one being written stay');
}

function test_assistant_conversation_delete_sweeps_only_accounts_that_are_gone()
{
	$run = assistant_conversation_delete_test_account(<<<'PHP'
$pdo->exec('UPDATE user SET user_disabled_at = 9 WHERE user_id = 5; UPDATE ws_channels SET created_by = 0 WHERE id = 9');
$out = array('closed' => pg_privacy_own_talks_sweep(), 'said' => count($logged ?? array()));
$pdo->exec('DELETE FROM user WHERE user_id = 5');
$out['gone'] = array(pg_privacy_own_talks_sweep(), ids('ws_channels'), $logged);
$out['again'] = array(pg_privacy_own_talks_sweep(), count($logged));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, 0), array($run['closed'], $run['said']), 'an account that is switched off keeps them');
	pg_assert_same(array(2, array(9, 17, 30), array('general job deleted 2 conversation space(s) with an assistant of deleted accounts')), $run['gone'], 'nor does one that names nobody go');
	pg_assert_same(array(0, 1), $run['again'], 'a run with nothing to do says nothing');
}

function test_assistant_conversation_delete_the_export_tells_only_the_person()
{
	$run = assistant_conversation_delete_test_account(<<<'PHP'
$pdo->exec("UPDATE ws_messages SET deleted_at = 5 WHERE id = 24; UPDATE ws_messages SET file_name = 'thirteen.png' WHERE id = 22");
$own = pg_privacy_own_talks_export(array(5), array(5));
$staff = pg_privacy_own_talks_export(array(5), array());
echo json_encode(array('own' => $own['rows'], 'staff' => $staff['rows'], 'none' => pg_privacy_own_talks_export(array(), array(5))['rows'], 'line' => array(pg_privacy_own_talks_line($own['rows']), pg_privacy_own_talks_line($staff['rows']) !== '', pg_privacy_own_talks_line(array()))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(5, count($run['own']), 'the kept ones and that of now, an empty one is none');
	pg_assert_same(array('record', 'id', 'started_at', 'ended_at', 'lines'), array_keys($run['staff'][0]), 'who runs the export reads no word of them');
	pg_assert_true(strpos(json_encode(array($run['own'], $run['staff'])), 'secret') === false, 'nothing of another person');
	pg_assert_contains("You, ", $run['own'][2]['text']);
	pg_assert_contains("The answer [thirteen.png]", $run['own'][2]['text'], 'the answers with their files');
	pg_assert_contains('Ship an order for @Zoë', $run['own'][2]['text'], 'a record reads as a word of its kind');
	pg_assert_same(5, (int) $run['own'][2]['lines'], 'neither the line of a new conversation nor a deleted one');
	pg_assert_same(array('', true, ''), $run['line']);
	pg_assert_same(array(), $run['none']);
}
