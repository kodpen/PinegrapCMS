<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes the tags of texts of several days with the product's own
 * ws_refs_store() into an in-memory SQLite copy of the tables, and prints as
 * JSON the tags that are kept. A process of its own, because the test runner
 * has the real db() family.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	exit(json_encode(array('skipped' => true)));
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db($sql)->fetch(PDO::FETCH_ASSOC) ?: null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db($sql)->fetchColumn(); }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_audit_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }

require(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');

$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php'));

foreach (array('ws_contacts_stayed', 'ws_ref_tokens_stayed', 'ws_ref_contacts_dated', 'ws_refs_store') as $name) {
	if (preg_match('/^function ' . $name . '\(.*?^}$/ms', $source, $found)) {
		eval($found[0]);
	}
}

// The copy a channel gets of a message of its discussion.
define('WS_MESSAGE_UNATTENDED', 'unattended');

function ws_threads_ready() { return true; }
function ws_marks_kind_ready() { return false; }
function ws_message($id) { return db_item("SELECT * FROM ws_messages WHERE id = " . (int) $id); }
function ws_channel($id) { return array('id' => (int) $id, 'name' => 'Talk'); }
function ws_thread_parent_channel($channel) { return array('id' => 1); }
function ws_tokens($body) { return preg_match_all('/<#(contact):(\d+)>/', $body, $all, PREG_SET_ORDER) ? array_map(function ($tag) { return array('sigil' => '#', 'type' => $tag[1], 'id' => (int) $tag[2]); }, $all) : array(); }

preg_match('/^function ws_thread_copy_sync\(.*?^}$/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/threads.php')), $found);
eval(str_replace('mysqli_insert_id(db::$con)', '$GLOBALS[\'pdo\']->lastInsertId()', $found[0]));

$pdo->exec("CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, request_id TEXT, entity_type TEXT, entity_id INT, action TEXT, label TEXT, before_json TEXT, after_json TEXT)");
$pdo->exec("CREATE TABLE contacts (id INT, email_address TEXT, first_name TEXT, last_name TEXT)");
$pdo->exec("CREATE TABLE ws_refs (id INTEGER PRIMARY KEY, source_type TEXT, source_id INT, channel_id INT, ref_type TEXT, ref_id INT, created_at INT)");
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, parent_id INT, sender_kind TEXT, sender_id INT, kind TEXT, body TEXT, task_id INT, file_id INT, file_name TEXT, marked_by INT, marked_at INT, created_at INT, deleted_at INT)");
$pdo->exec("CREATE TABLE ws_channels (id INT, last_message_id INT, last_message_at INT)");
$pdo->exec("CREATE TABLE ws_thread_copies (channel_message_id INT, thread_channel_id INT, thread_message_id INT, title TEXT, created_at INT)");
$pdo->exec("INSERT INTO contacts VALUES (7, 'ada@example.test', 'Ada', 'New'), (30, 'ben@example.test', 'Ben', 'Stays')");
$line = $pdo->prepare('INSERT INTO audit_log (created_at, request_id, entity_type, entity_id, action, label, before_json, after_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');

foreach (array(
	array(500, 'r1', 'contact', 7, 'delete', 'ben@example.test', '{"first_name":"Ben"}', ''),
	array(500, 'r1', 'contact', 30, 'merge', 'ben@example.test', '', '{"merged_ids":"7"}'),
	array(500, 'r2', 'contact', 8, 'delete', 'eve@example.test', '{"first_name":"Eve"}', ''),
	array(900, 'r3', 'contact', 8, 'delete', 'ben@example.test', '{"first_name":"Ben"}', ''),
	array(900, 'r3', 'contact', 30, 'merge', 'ben@example.test', '', '{"merged_ids":"8"}'),
	array(900, 'r4', 'contact', 9, 'delete', 'ben@example.test', '{"first_name":"Ben"}', ''),
	array(900, 'r4', 'contact', 30, 'merge', 'ben@example.test', '', '{"merged_ids":"9"}'),
) as $row) {
	$line->execute($row);
}

$tag = function ($type, $id) {
	return array('sigil' => '#', 'type' => $type, 'id' => $id);
};
$kept = function ($id) {
	return db_values("SELECT ref_type || ':' || ref_id FROM ws_refs WHERE source_id = " . $id . " ORDER BY id");
};
$text = array($tag('contact', 7), $tag('contact', 8), $tag('order', 7));
$out = array();

ws_refs_store('message', 1, 1, $text);
$out['new'] = $kept(1);
ws_refs_store('message', 2, 1, $text, 100);
$out['old'] = $kept(2);

// A text from before the day that named 9 gets a tag of 7.
$was = array($tag('contact', 9));
$now = array($tag('contact', 7), $tag('contact', 9));
ws_refs_store('message', 3, 1, $now, 100, $was);
$out['added'] = $kept(3);
ws_refs_store('message', 3, 1, array_merge($now, array($tag('order', 1))), 100, $now);
$pdo->exec("DELETE FROM ws_refs WHERE ref_type = 'order' AND ref_id = 1");
$out['again'] = $kept(3);

// One that named 7 is changed in its other words.
ws_refs_store('message', 4, 1, array($tag('contact', 7)), 100, array($tag('contact', 7)));
$out['kept'] = $kept(4);

// Two messages of a discussion that say 7, from before the day: what ws_refs
// keeps for each says whether the tag is of the message's day (60) or was put
// in after it (50).
foreach (array(50 => array(7, 30), 60 => array(30)) as $id => $refs) {
	$pdo->exec("INSERT INTO ws_messages VALUES (" . $id . ", 2, 0, 'user', 3, 'decision', '<#contact:7> <#contact:9>', 0, 0, '', 0, 0, 100, 0)");

	foreach ($refs as $contact) {
		$pdo->exec("INSERT INTO ws_refs (source_type, source_id, channel_id, ref_type, ref_id) VALUES ('message', " . $id . ", 2, 'contact', " . $contact . ")");
	}

	ws_thread_copy_sync($id);
	$out['copy ' . $id] = $kept((int) db_value("SELECT channel_message_id FROM ws_thread_copies WHERE thread_message_id = " . $id));
}

echo json_encode($out);
