<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One request of tests/workspace_bulk_orders_test.php and
 * tests/workspace_bulk_reminders_test.php: a run of a card of orders, or of
 * payment reminders where its rows are "remind" (includes/workspace/bulk.php,
 * bulk_work.php, bulk_orders.php, bulk_reminders.php), over a
 * database file two processes share. The records' writes are kept in a table,
 * so the test counts what was really done, and "die" ends the process in the
 * middle of a row.
 *
 * Arguments: the database file, the card's rows as JSON, and where the
 * process dies: "", "before:<row>" or "after:<row>" of the write.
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
define('WS_MESSAGE_MAX', 8000);

list(, $file, $rows, $dies) = $argv;
$new = !is_file($file);
$pdo = new PDO('sqlite:' . $file);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function e($text) { return str_replace("'", "''", (string) $text); }
function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_value($sql) { return (strpos($sql, '_LOCK(') !== false) ? 1 : db($sql)->fetchColumn(); }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_time_limit($seconds) {}
function lang($text)
{
	foreach (is_array($text) ? (array) $text['vars'] : array() as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return is_array($text) ? preg_replace('/\{suffix:\d\}/', '', $text['string']) : $text;
}
function erp_overdue_customers_mailed_at($ids) { return db_value("SELECT COUNT(*) FROM done WHERE did = '" . (int) $ids[0] . ":remind'") ? array($ids[0] => time()) : array(); }
function ws_erp_reminder_words() { return array('remind' => array('E-mail a payment reminder')); }
function ws_erp_money_out($minor, $currency) { return $minor . ' ' . $currency; }
function ws_change_types() { return array('erp_account' => array('label' => 'ERP account', 'right' => 'erp', 'fields' => array()), 'order' => array('label' => 'Order', 'right' => 'ecommerce', 'fields' => array())); }
function ws_change_viewer_for_id($id) { return array('id' => $id, 'role' => 3, 'ecommerce' => true); }
function ws_change_told_job($change) {}
function ws_change_allowed($viewer, $type, $id = 0) { return $id !== 66; }
function ws_change_apply_record_check($viewer, $row)
{
	return ((int) $row['record_id'] === 13) ? array('ok' => false, 'error' => 'No stock.', 'stale' => false)
		: array('ok' => true, 'error' => '', 'stale' => false, 'record' => array('id' => (int) $row['record_id']), 'values' => array());
}
function ws_change_write($viewer, $type, $action, $record, $values, $as_job)
{
	if ($as_job) {
		return array('ok' => false, 'error' => 'Not by a job.');
	}

	$row = $record['id'] . ':' . $action;

	if ($GLOBALS['dies'] === 'before:' . $row) {
		exit(3);
	}

	db("INSERT INTO done (did) VALUES ('" . $row . "')");

	if ($GLOBALS['dies'] === 'after:' . $row) {
		exit(3);
	}

	return array('ok' => true, 'error' => '', 'id' => $record['id'], 'told' => array('Made ' . $row));
}
function ws_order_documents_refused($viewer, $type, $action) { return ''; }
function ws_order_documents_already($viewer, $action, $id, $values) { return db_value("SELECT COUNT(*) FROM done WHERE did = '" . $id . ':' . $action . "'") ? array('id' => 1) : null; }
function ws_order_document_labels() { return array('invoice' => 'Invoice', 'waybill' => 'Delivery note', 'label' => 'Label'); }
function ws_task_taken_hold($on) { return array(); }
function ws_task_taken_merge($a, $b) { return array(); }
function ws_task_taken_tell($taken, $id) {}
function ws_message_touch($id) {}
function ws_channel($id) { return null; }
function ws_change_decision_named() { return true; }
function ws_ai_mk_moved_text($state) { return ''; }
function ws_ai_mk_is($spec) { return false; }
function ws_change_site_bulk_after() { return array(); }
function ws_change_twins_done($row) {}
function ws_money_out($minor) { return (string) $minor; }
function ws_person_name($id) { return 'A'; }
function ws_change_source($source = null) {}
function log_activity() {}

if ($new) {
	db("CREATE TABLE done (did TEXT)");
	db("CREATE TABLE shipping_tracking_numbers (ship_to_id INT)");
	db("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, request_id INT DEFAULT 1, channel_id INT DEFAULT 0, message_id INT DEFAULT 0, task_id INT DEFAULT 0, requested_by INT DEFAULT 1, record_type TEXT, action TEXT, record_id INT DEFAULT 0,
		fields TEXT, reason TEXT DEFAULT '', snapshot TEXT, status TEXT, error TEXT DEFAULT '', decided_by INT DEFAULT 0, decided_at INT DEFAULT 0, decision_message_id INT DEFAULT 0, assist_job_id INT DEFAULT 0, applied_by_kind TEXT DEFAULT '')");
}

require_once(__DIR__ . '/stand_in_files.php');
pg_test_stand_in_files(array('/includes/erp/bootstrap.php', '/includes/workspace/ai_kind_files.php', '/includes/workspace/change_twins.php', '/includes/workspace/change_erp_reminder.php'));
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_work.php');

if ($new) {
	$type = (strpos($rows, 'remind') !== false) ? 'erp_account' : 'order';
	$spec = array('type' => $type, 'action' => 'update', 'scope' => 'work', 'operation' => 'run', 'field' => '', 'fields' => array(), 'rows' => array());

	foreach (json_decode($rows, true) as $at => $row) {
		$spec['rows'][$at + 1] = array('id' => $row[0], 'number' => '10' . $row[0], 'action' => $row[1], 'fields' => array(), 'total' => 100);
	}

	db("INSERT INTO ws_ai_changes (id, record_type, action, fields, snapshot, status, decided_at) VALUES (1, '" . $type . "', 'bulk', '" . e(json_encode($spec)) . "', '{}', 'applying', " . time() . ")");
	ws_bulk_start(ws_change_viewer_for_id(1), db_item("SELECT * FROM ws_ai_changes WHERE id = 1"));
}

for ($step = 0; ($step < 50) && (db_value("SELECT status FROM ws_ai_changes WHERE id = 1") === 'applying'); $step++) {
	ws_bulk_step(1);
}

$row = db_item("SELECT * FROM ws_ai_changes WHERE id = 1");
echo json_encode(array('status' => $row['status'], 'did' => db_values("SELECT did FROM done"), 'rows' => json_decode($row['snapshot'], true)['rows'] ?? null, 'errors' => json_decode($row['snapshot'], true)['errors'] ?? null));
