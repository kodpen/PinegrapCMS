<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what an erasure does with the changes proposed to a contact's record
 * over an in-memory SQLite table with the product's own functions, twice,
 * and prints the rows and what the Workspace was told as JSON. The file is
 * declared in a namespace, where stand-ins take the place of the db()
 * family; a process of its own, because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyWs;

if (PHP_SAPI !== 'cli') {
	exit;
}

$in = json_decode((string) stream_get_contents(STDIN), true);

class db
{
	public static $con;
	public static $pdo;
	public static $affected = 0;
	public static $told = array();
	public static $locks = array();
	public static $busy = 0;
}

function db($sql) { db::$affected = db::$pdo->exec($sql); return true; }
function mysqli_affected_rows($con) { return db::$affected; }
function db_items($sql) { return db::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_values($sql) { return db::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { return db::$pdo->query($sql)->fetchColumn(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_privacy_ws_load() { return true; }
// As _pg_privacy_own_notes_here(), on a site that has notes.
function _pg_privacy_own_notes_here($user_ids) { return \pg_privacy_own_notes_where($user_ids); }
// As _pg_privacy_own_tables_here(), on a site that has Data tables.
function _pg_privacy_own_tables_here($user_ids) { return \pg_privacy_own_tables_where($user_ids, array('group'), array('site_view')); }
function ws_enabled() { return empty($GLOBALS['in']['off']); }
function ws_assist_log($job, $kind, $values, $item) { db::$told[] = $kind . ':' . $job . ':' . json_encode($values) . ':' . $item; }
function ws_assist_card_touch($job) { db::$told[] = 'card:' . $job; }
function ws_assist_job_settle($job) { db::$told[] = 'settle:' . $job . ':' . implode(',', db_values('SELECT status FROM ws_assist_items WHERE job_id = ' . (int) $job)) . ':' . implode('|', db_values('SELECT title FROM ws_assist_items WHERE job_id = ' . (int) $job)); }
function ws_message_touch($id) { db::$told[] = 'touch:' . $id; }
function ws_change_told_job($row) { db::$told[] = 'job:' . $row['id']; }
function ws_change_new_decided($key, $message) { db::$told[] = $key; }

function pg_email_spellings($addresses) { return array_map('strtolower', $addresses); }

// The numbers of a proposal, their digits alone.
function pg_privacy_export_phones($rows) { return array_values(array_filter(array(preg_replace('/\D/', '', $rows[0]['mobile_phone'] . $rows[0]['business_phone'])), 'strlen')); }

function ws_change_types() { return array(); }
function ws_change_unnamed_text($types, $row, $undone, $told) { return ($undone ? 'Undone: ' : '') . '<#' . $row['record_type'] . ':' . $row['record_id'] . '> was changed.'; }
function ws_threads_ready() { return true; }
function ws_forwards_ready() { return true; }
function ws_message($id) { return db_item("SELECT * FROM ws_messages WHERE id = " . (int) $id); }
function ws_tokens($body) { return preg_match_all('/<#contact:(\d+)>/', $body, $all) ? $all[1] : array(); }
function ws_refs_store($type, $id, $channel, $tokens, $at = null) { db::$told[] = 'refs:' . $id . ':' . implode(',', $tokens) . (($at === 90) ? '' : ' without a day'); }
function ws_highlights_remap($viewer, $message, $old, $new) { db::$told[] = 'highlights:' . $message['id']; }

// As ws_change_told_by(): a channel's copy by the line it copies; by its number, else the undone one under the card.
function ws_change_told_by($message)
{
	$message = db_item("SELECT m.* FROM ws_messages m JOIN ws_thread_copies c ON c.thread_message_id = m.id WHERE c.channel_message_id = " . (int) $message['id']) ?: $message;
	$change = db_item("SELECT * FROM ws_ai_changes WHERE decision_message_id = " . (int) $message['id']);
	$undone = $change ? '' : db_item("SELECT * FROM ws_ai_changes WHERE message_id = " . (int) $message['parent_id'] . " AND undone_at > 0");

	return $change ? array('change' => $change, 'undone' => false) : ($undone ? array('change' => $undone, 'undone' => true) : null);
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
$source = '';

foreach (array('privacy_ws_records', 'privacy_old_numbers', 'privacy_export') as $file) {
	$source .= str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'));
}

preg_match_all('/^define\(.*$/m', $source, $constants);
eval(implode("\n", $constants[0]));

foreach (array('_pg_privacy_export_ids', 'pg_privacy_scope_plain_contacts', 'pg_privacy_scope_contact_numbers', 'pg_privacy_ws_mark', 'pg_privacy_ws_records', 'pg_privacy_ws_goes_on', '_pg_privacy_ws_records_where', 'pg_privacy_ws_log_lines', 'pg_privacy_ws_item_title', '_pg_privacy_ws_pieces', '_pg_privacy_erase_apply_ws_assist_items', '_pg_privacy_erase_apply_ws_assist_jobs', '_pg_privacy_ws_message_emptied', 'pg_privacy_ws_fields_emptied', 'pg_privacy_ws_new_is_persons', '_pg_privacy_ws_new_ids', 'pg_privacy_ws_left', '_pg_privacy_ws_notes_or_board', '_pg_privacy_ws_typed_rows', 'pg_privacy_ws_bulk_words_stay', 'pg_privacy_ws_error_without', 'pg_privacy_ws_bulk_numbered', 'pg_privacy_ws_bulk_emptied', 'pg_privacy_ws_scope', '_pg_privacy_erase_apply_ws_ai_changes', '_pg_privacy_ws_change_write', 'pg_privacy_ws_decision_without', '_pg_privacy_ws_decisions_write', '_pg_privacy_ws_message_write') as $name) {
	preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match);
	eval('namespace ' . __NAMESPACE__ . '; ' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');", '', $match[0]));
}

db::$busy = (int) ($in['busy'] ?? 0);
require_once(__DIR__ . '/sqlite.php');
db::$pdo = \pg_test_sqlite(array(
	'GET_LOCK' => function ($name, $wait) { db::$locks[] = '+' . $name; return (db::$busy > 0) ? 0 : 1; },
	'RELEASE_LOCK' => function ($name) { db::$locks[] = '-' . $name; return 1; },
));
db::$pdo->exec('CREATE TABLE ws_ai_changes (id INTEGER, message_id INTEGER, requested_by INTEGER, record_type, action, record_id INTEGER, fields, reason, snapshot, status, error, decided_by INTEGER, decided_at INTEGER, undone_at INTEGER, decision_message_id INTEGER)');
db::$pdo->exec('CREATE TABLE ws_messages (id INTEGER, channel_id INTEGER, parent_id INTEGER, sender_id INTEGER, kind, locked INTEGER, deleted_at INTEGER, body, created_at INTEGER)');
db::$pdo->exec('CREATE TABLE ws_thread_copies (channel_message_id INTEGER, thread_message_id INTEGER)');
db::$pdo->exec('CREATE TABLE ws_message_forwards (message_id INTEGER, source_message_id INTEGER, body)');

db::$pdo->exec('CREATE TABLE ws_notes (id INTEGER, user_id INTEGER, owner_channel_id INTEGER DEFAULT 0)');
db::$pdo->exec('CREATE TABLE ws_note_shares (note_id INTEGER, user_id INTEGER, channel_id INTEGER)');
db::$pdo->exec('CREATE TABLE ws_channels (id INTEGER, kind)');
db::$pdo->exec('CREATE TABLE ws_wtables (id INTEGER, user_id INTEGER, channel_id INTEGER DEFAULT 0, site_view INTEGER DEFAULT 0)');
db::$pdo->exec('CREATE TABLE ws_wtable_shares (table_id INTEGER, target_type, target_id INTEGER)');
db::$pdo->exec('CREATE TABLE ws_wtable_rows (id INTEGER, table_id INTEGER)');
db::$pdo->exec('CREATE TABLE ws_wtable_row_bin (id INTEGER, table_id INTEGER)');
db::$pdo->exec('CREATE TABLE user (user_id INTEGER)');
db::$pdo->exec('CREATE TABLE ws_tasks (id INTEGER, channel_id INTEGER)');
db::$pdo->exec('CREATE TABLE ws_mail_conversations (id INTEGER)');
db::$pdo->exec('CREATE TABLE contacts (id INTEGER, first_name, last_name)');
db::$pdo->exec('CREATE TABLE ws_flow_runs (id INTEGER, status)');
db::$pdo->exec('CREATE TABLE ws_assist_items (id INTEGER, job_id INTEGER, record_type, record_id INTEGER, title, status, request_id INTEGER, note, question, answer, started_at INTEGER)');
db::$pdo->exec('CREATE TABLE ws_assist_jobs (id INTEGER, status, log, summary)');
db::$pdo->exec('CREATE TABLE ws_ai_requests (id INTEGER, assist_job_id INTEGER, message_id INTEGER, status, note_text)');

function put($table, array $row)
{
	db::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . rtrim(str_repeat('?, ', count($row)), ', ') . ')')->execute(array_values($row));
}

foreach ($in['rows'] as $row) {
	$row += array('message_id' => 40 + $row['id'], 'requested_by' => 3, 'record_type' => 'contact', 'action' => 'update', 'record_id' => 0, 'reason' => 'Dora asked', 'snapshot' => null, 'status' => 'applied', 'error' => '', 'decided_by' => 0, 'decided_at' => 0, 'undone_at' => 0, 'decision_message_id' => 0);
	put('ws_ai_changes', $row);
}

foreach ($in['messages'] ?? array() as $row) {
	put('ws_messages', $row + array('channel_id' => 2, 'parent_id' => 0, 'sender_id' => 5, 'kind' => 'decision', 'locked' => 1, 'deleted_at' => 0, 'created_at' => 90));
}

foreach ($in['items'] ?? array() as $row) {
	put('ws_assist_items', $row + array('job_id' => 1, 'record_type' => 'contact', 'record_id' => 8, 'title' => 'Dora Test', 'status' => 'nothing', 'request_id' => 0, 'note' => null, 'question' => null, 'answer' => '', 'started_at' => 700));
}

foreach ($in['names'] ?? array() as $row) {
	put('contacts', $row);
}

foreach (array('ws_notes', 'ws_wtables', 'ws_wtable_rows', 'ws_wtable_row_bin', 'ws_tasks', 'ws_mail_conversations', 'ws_flow_runs', 'ws_thread_copies', 'ws_message_forwards', 'ws_assist_jobs', 'ws_ai_requests') as $table) {
	foreach ($in[$table] ?? array() as $row) {
		put($table, $row);
	}
}

$out = array('was' => array_column(db_items('SELECT * FROM ws_ai_changes'), null, 'id'));

for ($run = 1; $run <= 2; $run++) {
	$scope = pg_privacy_ws_scope(array('contact_ids' => $in['contacts'], 'account_ids' => $in['accounts'] ?? array()) + ($in['scope'] ?? array()), 9);
	$out['found' . $run] = $scope['ws_change_ids'];
	$out['items' . $run] = $scope['ws_item_ids'];
	$out['jobs' . $run] = $scope['ws_job_ids'];

	$out['left' . $run] = pg_privacy_ws_left($scope);

	if ($run === 1) {
		foreach (db_items('SELECT * FROM ws_messages') as $message) {
			if (_pg_privacy_ws_message_emptied($message, $in['contacts'])) {
				$out['emptied'][] = (int) $message['id'];
			}
		}
	}

	foreach (array('ws_item_ids' => 'ws_assist_items', 'ws_job_ids' => 'ws_assist_jobs', 'ws_change_ids' => 'ws_ai_changes') as $key => $section) {
		try {
			if ($scope[$key]) {
				call_user_func(__NAMESPACE__ . '\\_pg_privacy_erase_apply_' . $section, 'id IN (' . implode(', ', $scope[$key]) . ')', array(), $scope, 'Deleted customer');
			}
		} catch (\RuntimeException $error) {
			$out['stopped'] = $error->getMessage();
		}
	}
}

$out['now'] = array_column(db_items('SELECT * FROM ws_ai_changes'), null, 'id');
$out['messages'] = array_column(db_items('SELECT * FROM ws_messages'), 'body', 'id');
$out['now_items'] = array_column(db_items('SELECT * FROM ws_assist_items'), null, 'id');
$out['logs'] = array_column(db_items('SELECT * FROM ws_assist_jobs'), 'log', 'id');
$out['asked'] = array_column(db_items('SELECT * FROM ws_ai_requests'), 'note_text', 'id');
$out['forwards'] = db_values('SELECT body FROM ws_message_forwards');
$out['told'] = db::$told;
$out['locks'] = db::$locks;
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
