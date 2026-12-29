<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One request of tests/workspace_bulk_undo_test.php: the Undo of an applied
 * card of tasks (includes/workspace/bulk_work.php) over a database file two
 * processes share. The tasks and their way back stand in as rows of a table.
 *
 * Arguments: the database file, what the request does (undo | sweep |
 * stop), and for undo the task whose write back ends the process, 0 for none,
 * for sweep the time it is. The person who asks sees every task but those of
 * the table hidden, where there is one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('WS_CHANGE_APPLYING_TIMEOUT', 600);

list(, $file, $does, $dies) = $argv;
$pdo = new PDO('sqlite:' . $file);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function e($text) { return str_replace("'", "''", (string) $text); }
function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db($sql)->fetchColumn(); }
function pg_time_limit($seconds) {}
function lang($text) { return is_array($text) ? $text['string'] . ' ' . implode(',', (array) $text['vars']) : $text; }
function ws_message_touch($id) { db("INSERT INTO touched (id) VALUES ('" . (int) $id . "')"); }
function ws_task_taken_hold($on) { return array(); }
function ws_task_taken_merge($a, $b) { return array(); }
function ws_task_taken_tell($taken, $by) {}
function ws_task($id) { return db_item("SELECT * FROM task WHERE id = '" . (int) $id . "'"); }
function ws_can_see_task($viewer, $task)
{
	return !db_value("SELECT COUNT(*) FROM sqlite_master WHERE name = 'hidden'") || !db_value("SELECT COUNT(*) FROM hidden WHERE id = '" . (int) $task['id'] . "'");
}
function ws_change_allowed($viewer, $type, $id = 0) { return true; }
function ws_task_whole_state($id) { return array('title' => (string) ws_task($id)['title']); }
function ws_task_whole_back($viewer, $id, $before)
{
	if ((int) $GLOBALS['dies'] === (int) $id) {
		exit(3);
	}

	db("UPDATE task SET title = '" . e($before['title']) . "', written = written + 1 WHERE id = '" . (int) $id . "'");

	return array('ok' => true, 'error' => '');
}

// What the rule of a made record reads (change_made_undo.php).
define('WS_AGENT_UNDO_WRITE_SECONDS', 5);
function ws_task_live_sql() { return '1 = 1'; }
function pg_schema_has($table, $column = '') { return in_array($table, array('ws_task_notes'), true) && ($column === ''); }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_change_record($type, $id) { return ws_task($id) ?: null; }
function ws_change_check() { return ''; }
function ws_change_write($viewer, $type, $action, $record) { db("DELETE FROM task WHERE id = '" . (int) $record['id'] . "'"); return array('ok' => ($action === 'delete'), 'error' => ''); }

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');

if ($does === 'sweep') {
	ws_bulk_work_undo_release((int) $dies);
	exit;
}

if ($does === 'stop') {
	$change = db_item('SELECT * FROM ws_ai_changes WHERE id = 1');
	print json_encode(ws_bulk_work_stopped(1, json_decode($change['fields'], true), json_decode($change['snapshot'], true)));
	exit;
}

print json_encode(ws_bulk_work_undo(array('id' => 7), db_item('SELECT * FROM ws_ai_changes WHERE id = 1')));
