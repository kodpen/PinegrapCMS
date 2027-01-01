<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Moves the records of merged contacts over an in-memory SQLite database, one
 * of them with a number somebody else had before, and prints as JSON whose
 * every record is after it. A process of its own, because the test runner has
 * the real db() family.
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

class db
{
	public static $con;
}

require_once __DIR__ . '/sqlite.php';
db::$con = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return 9000; }));
$changed = 0;

function db_q($sql, $values = array())
{
	$run = db::$con->prepare($sql);
	$run->execute($values);
	$GLOBALS['changed'] = $run->rowCount();

	return $run;
}
function earlier_holder_changed() { return $GLOBALS['changed']; }
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_q($sql)->fetchColumn(); }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($text) { exit('error: ' . $text); }
function pg_audit_ready() { return true; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }
function pg_schema_has($table, $column = null)
{
	$columns = array_column(db::$con->query("PRAGMA table_info(" . $table . ")")->fetchAll(PDO::FETCH_ASSOC), 'name');

	return ($column === null) ? (bool) $columns : in_array($column, $columns, true);
}

require(PG_FUNCTIONS_DIR . '/includes/fn/order_status.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');

// The module counts the rows it changed through mysqli.
$module = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_move.php'));
eval('?>' . str_replace('mysqli_affected_rows(db::$con)', 'earlier_holder_changed()', $module));

// The conflicts of a merge load the module by its path as well.
preg_match('/^function pg_contact_merge_conflicts\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php')), $found);
eval(str_replace(array('pg_contact_merge_conflicts(', "require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_move.php');"), array('earlier_holder_conflicts(', ''), $found[0]));

foreach (array(
	"audit_log (id INTEGER PRIMARY KEY, created_at INT, entity_type TEXT, entity_id INT, action TEXT, label TEXT, before_json TEXT, after_json TEXT, request_id TEXT)",
	"contacts (id INT, email_address TEXT, first_name TEXT, last_name TEXT, erp_account_id INT)",
	"orders (id INT, contact_id INT, order_date INT, status TEXT DEFAULT 'complete', last_modified_timestamp INT DEFAULT 0)",
	"forms (id INT, contact_id INT, order_id INT, submitted_timestamp INT)",
	"email_recipients (id INT, contact_id INT)",
	"erp_accounts (id INT, contact_id INT, created_at INT)",
	"ws_refs (id INT, ref_type TEXT, ref_id INT, created_at INT)",
	"ws_channels (id INT, contact_id INT, customer_type TEXT, customer_id INT, created_at INT)",
	"ws_messages (id INT, channel_id INT, kind TEXT, sender_kind TEXT, body TEXT, created_at INT)",
	"ws_flow_runs (id INT, subject_type TEXT, subject_id INT, status TEXT, context TEXT, started_at INT)",
	"ws_flow_run_steps (id INT, run_id INT, status TEXT, result TEXT)",
	"ws_events_in (id INT, event TEXT, payload TEXT, taken_at INT, created_at INT)",
	"ws_wtable_columns (id INT, table_id INT, type TEXT)",
	"ws_wtable_rows (id INT, table_id INT, revision INT, cells TEXT, created_at INT, updated_at INT)",
) as $table) {
	db::$con->exec('CREATE TABLE ' . $table);
}

// 7 was Ben's until 500 and is Ada's since; 9 was always Ada's; 30 stays.
db::$con->exec("INSERT INTO contacts VALUES (7, 'ada@example.test', 'Ada', 'Holder', 0), (9, 'ada@example.test', 'Ada', 'Holder', 0), (30, 'ada@example.test', 'Ada', 'Holder', 1)");
db_q("INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json, after_json, request_id) VALUES (500, 'contact', 7, 'delete', 'ben@example.test', '{\"first_name\":\"Ben\"}', '', 'old')");

db::$con->exec("INSERT INTO orders (id, contact_id, order_date) VALUES (1, 7, 100), (2, 7, 500), (3, 7, 501), (4, 9, 100), (5, 7, NULL), (6, 7, NULL), (7, 7, NULL), (8, 8, 100)");
db::$con->exec("INSERT INTO forms VALUES (1, 7, 5, 700), (2, 7, 6, 400), (3, 9, 0, 0)");
db::$con->exec("INSERT INTO email_recipients VALUES (1, 7), (2, 9)");
db::$con->exec("INSERT INTO erp_accounts VALUES (1, 30, 900), (2, 7, 100)");
db::$con->exec("INSERT INTO ws_refs VALUES (1, 'contact', 7, 100), (2, 'contact', 7, 700), (3, 'order', 7, 100), (4, 'contact', 9, 100)");
db::$con->exec("INSERT INTO ws_channels VALUES (1, 7, 'contact', 7, 100), (2, 7, 'contact', 7, 700)");

$context = json_encode(array('customer' => array('contact_id' => 7), 'n' => 1));
$both = json_encode(array('customer' => array('contact_id' => 7), 'event' => 'order.created', 'event_payload' => array('contact_id' => 9, 'n' => 1)));
$run = db::$con->prepare('INSERT INTO ws_flow_runs VALUES (?, ?, ?, ?, ?, ?)');
$run->execute(array(1, 'contact', 7, 'waiting', $context, 100));
$run->execute(array(2, 'contact', 7, 'waiting', $context, 700));
$run->execute(array(3, '', 0, 'waiting', $both, 100));
$step = db::$con->prepare('INSERT INTO ws_flow_run_steps VALUES (?, ?, ?, ?)');
$step->execute(array(1, 1, 'done', json_encode(array('event' => 'order.created', 'data' => array('contact_id' => 7, 'n' => 1)))));
$step->execute(array(2, 2, 'done', json_encode(array('event' => 'order.created', 'data' => array('contact_id' => 7, 'n' => 1)))));
$event = db::$con->prepare('INSERT INTO ws_events_in VALUES (?, ?, ?, 0, ?)');
$event->execute(array(1, 'customer.updated', '{"id":7,"n":1}', 100));
$event->execute(array(2, 'customer.updated', '{"id":7,"n":1}', 700));
db::$con->exec("INSERT INTO ws_wtable_columns VALUES (1, 1, 'link'), (2, 1, 'link')");
$row = db::$con->prepare('INSERT INTO ws_wtable_rows VALUES (?, 1, 1, ?, ?, 0)');
$row->execute(array(1, '{"1":{"kind":"contact","id":7},"2":{"kind":"contact","id":9}}', 100));
$row->execute(array(2, '{"1":{"kind":"contact","id":7}}', 700));

// 41, 42, 43 and 44 were Ben's until 500 and have an account from before it;
// the cards of 41 and 43 name theirs. 40 and 44 stay in a merge.
db::$con->exec("INSERT INTO contacts VALUES (40, 'zoe@example.test', 'Zoe', 'Holder', 0), (41, 'zoe@example.test', 'Zoe', 'Holder', 4), (42, 'zoe@example.test', 'Zoe', 'Holder', 0), (43, 'zoe@example.test', 'Zoe', 'Holder', 6), (44, 'zoe@example.test', 'Zoe', 'Holder', 0), (45, 'zoe@example.test', 'Zoe', 'Holder', 0)");
db::$con->exec("INSERT INTO erp_accounts VALUES (4, 41, 100), (5, 42, 100), (6, 43, 100), (7, 44, 100)");

foreach (array(41, 42, 43, 44) as $id) {
	db_q("INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json, after_json, request_id) VALUES (500, 'contact', ?, 'delete', 'ben@example.test', '{\"first_name\":\"Ben\"}', '', 'old')", array($id));
}

$out = array();
$out['named'] = array(
	'left'      => array_column(pg_contact_merge_left(array(41, 42)), 'ids'),
	'one_moves' => earlier_holder_conflicts(array(40, 41, 42)),
	'two_move'  => earlier_holder_conflicts(array(40, 41, 43)),
);
pg_contact_holders_move(array(41, 42), 40);
pg_contact_holders_move(array(45), 44);
$out['named']['accounts'] = array_map('intval', array_column(db_items('SELECT id, contact_id FROM erp_accounts WHERE id IN (4, 5, 7) ORDER BY id'), 'contact_id', 'id'));
$out['named']['cards'] = array_map('intval', array_column(db_items('SELECT id, erp_account_id FROM contacts WHERE id IN (40, 44) ORDER BY id'), 'erp_account_id', 'id'));

// Two accounts newer than the day of 51, and no card that names one.
db::$con->exec("INSERT INTO contacts VALUES (50, 'eve@example.test', 'Eve', 'Holder', 0), (51, 'eve@example.test', 'Eve', 'Holder', 0)");
db::$con->exec("INSERT INTO erp_accounts VALUES (8, 51, 600), (9, 51, 700)");
db_q("INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json, after_json, request_id) VALUES (500, 'contact', 51, 'delete', 'ben@example.test', '{\"first_name\":\"Ben\"}', '', 'old')");
$out['undecided'] = array(pg_contact_merge_undecided(array(50, 51)), pg_contact_merge_undecided(array(51, 50)), pg_contact_merge_undecided(array(50)));
db::$con->exec('UPDATE contacts SET erp_account_id = 9 WHERE id = 51');
$out['undecided'][] = pg_contact_merge_undecided(array(50, 51));

// Two accounts under 53, whose card names the later one.
db::$con->exec("INSERT INTO contacts VALUES (52, 'ida@example.test', 'Ida', 'Holder', 0), (53, 'ida@example.test', 'Ida', 'Holder', 11)");
db::$con->exec("INSERT INTO erp_accounts VALUES (10, 53, 600), (11, 53, 700)");
pg_contact_holders_move(array(53), 52);
$out['of_two'] = array(array_map('intval', db_values('SELECT contact_id FROM erp_accounts WHERE id IN (10, 11) ORDER BY id')), (int) db_value('SELECT erp_account_id FROM contacts WHERE id = 52'));
db::$con->exec('DELETE FROM erp_accounts WHERE id > 3');
$left = pg_contact_merge_left(array(7, 9));
$out['left'] = array_map(function ($entry) { return $entry['ids']; }, $left);
$out['records'] = pg_contact_merge_left_records($left);
$out['none'] = pg_contact_merge_left(array(9));
$out['conflicts'] = array(earlier_holder_conflicts(array(30, 7)), earlier_holder_conflicts(array(7, 30)));

pg_contact_holders_move(array(7, 9), 30);

$of = function ($sql) { return array_map('intval', array_column(db_items($sql), 'c', 'id')); };
$out['orders'] = $of('SELECT id, contact_id AS c FROM orders');
$out['orders_changed'] = $of('SELECT id, last_modified_timestamp AS c FROM orders');
$out['forms'] = $of('SELECT id, contact_id AS c FROM forms');
$out['email_recipients'] = $of('SELECT id, contact_id AS c FROM email_recipients');
$out['erp_accounts'] = $of('SELECT id, contact_id AS c FROM erp_accounts');
$out['ws_refs'] = $of('SELECT id, ref_id AS c FROM ws_refs');
$out['ws_channels'] = $of('SELECT id, contact_id AS c FROM ws_channels');
$out['ws_channels_customer'] = $of('SELECT id, customer_id AS c FROM ws_channels');
$out['ws_flow_runs'] = $of('SELECT id, subject_id AS c FROM ws_flow_runs');
$out['contexts'] = array_map(function ($text) {
	$kept = json_decode($text, true);

	return array($kept['customer']['contact_id'], $kept['event_payload']['contact_id'] ?? 0);
}, db_values('SELECT context FROM ws_flow_runs ORDER BY id'));
$out['results'] = array_map(function ($text) { return json_decode($text, true)['data']['contact_id']; }, db_values('SELECT result FROM ws_flow_run_steps ORDER BY id'));
$out['events'] = array_map(function ($text) { return json_decode($text, true)['id']; }, db_values('SELECT payload FROM ws_events_in ORDER BY id'));
$out['cells'] = db_values('SELECT cells FROM ws_wtable_rows ORDER BY id');

// The merge writes its lines and deletes the merged contacts. Later the
// number is given to somebody else once more.
foreach (array(7, 9) as $id) {
	db_q("INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json, after_json, request_id) VALUES (1000, 'contact', ?, 'delete', 'ada@example.test', '{\"first_name\":\"Ada\",\"last_name\":\"Holder\"}', '', 'merge')", array($id));
}

db_q("INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json, after_json, request_id) VALUES (1000, 'contact', 30, 'merge', 'ada@example.test', '', '{\"merged_ids\":\"7,9\"}', 'merge')");
db_q('DELETE FROM contacts WHERE id IN (7, 9)');
$follow = function () {
	return array(pg_contact_merged_into(7), pg_contact_merged_into(7, 400), pg_contact_merged_into(7, 0), pg_contact_merged_into(7, 700), pg_contact_merged_into(9, 0), pg_contact_merged_into(30, 1));
};
$out['follows'] = $follow();
db::$con->exec("INSERT INTO contacts VALUES (7, 'eve@example.test', 'Eve', 'Later', 0)");
$out['since_later'] = pg_contact_since_read(array(7));

echo json_encode($out);
