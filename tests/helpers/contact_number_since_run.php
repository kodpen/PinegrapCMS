<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/contact_number_since.php over an in-memory SQLite audit
 * trail and prints as JSON what it answers and how many queries it asked. A
 * process of its own, because the test runner has the real db() family.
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
$asked = 0;
$kept = '';

function _run($sql) { global $pdo, $asked; $asked++; return $pdo->query($sql); }
function db_items($sql) { return _run($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return _run($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return _run($sql)->fetchColumn(); }
function pg_config_text($name) { return $GLOBALS['kept']; }
function pg_config_text_save($name, $value) { $GLOBALS['kept'] = $value; return true; }
function pg_audit_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }

require(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');

$pdo->exec("CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, entity_type TEXT, entity_id INT, action TEXT, label TEXT, before_json TEXT, after_json TEXT)");
$pdo->exec("CREATE TABLE contacts (id INT, email_address TEXT, first_name TEXT, last_name TEXT)");
$pdo->exec("CREATE TABLE orders (id INT, contact_id INT, order_date INT)");
$pdo->exec("INSERT INTO contacts VALUES (7, 'ada@example.test', 'Ada', 'Holder'), (8, 'eve@example.test', 'Eve', 'Back'), (10, 'zoe@example.test', 'Zoe', 'Only'), (12, 'max@example.test', 'Max', 'Twice'), (20, 'tom@example.test', 'Tom', 'Third'), (22, 'una@example.test', 'Una', 'After'), (23, 'ida@example.test', 'Ida', 'Waits'), (24, 'leo@example.test', 'Leo', 'Kept')");
$line = $pdo->prepare('INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json) VALUES (?, ?, ?, ?, ?, ?)');

foreach (array(
	array(400, 'contact', 7, 'delete', 'cem@example.test', '{"first_name":"Cem"}'),
	array(500, 'contact', 7, 'delete', 'ben@example.test', '{"first_name":"Ben"}'),
	array(900, 'contact', 7, 'update', 'ada@example.test', '{}'),
	array(500, 'contact', 8, 'delete', 'Eve@example.test', '{"first_name":"Eve","last_name":"Back"}'),
	array(500, 'contact', 9, 'delete', 'gone@example.test', '{}'),
	array(900, 'order', 10, 'delete', '10', '{}'),
	array(640, 'contact', 12, 'delete', '', ''),
) as $row) {
	$line->execute($row);
}

// Erasures of the contacts whose numbers 20, 22 and 24 were given again: of
// the first the delete line of an earlier holder is there too, the last is a
// line the retention made short. That of 23 stopped before its contact went.
$line->execute(array(300, 'contact', 20, 'delete', 'ann@example.test', '{"first_name":"Ann"}'));
$erased = $pdo->prepare("INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json, after_json) VALUES (?, 'person', 0, 'erase', '', NULL, ?)");

foreach (array(
	array(600, '{"person":"x","user_ids":"","contact_ids":"19,20","deleted":{"contacts":2},"anonymised":{"orders":1}}'),
	array(650, '{"person":"y","user_ids":"4","contact_ids":"22","deleted":{"contacts":1},"anonymised":[]}'),
	array(660, '{"person":"z","user_ids":"","contact_ids":"23","deleted":{"forms":1},"anonymised":[],"partial":true}'),
	array(670, '{"contact_ids":"24","deleted":{"contacts":1}}'),
) as $row) {
	$erased->execute($row);
}

$pdo->exec("INSERT INTO orders VALUES (1, 7, 100), (2, 7, 500), (3, 7, 501), (4, 7, 900), (5, NULL, 100), (6, 10, 100), (7, 7, NULL), (8, NULL, NULL), (9, 10, NULL)");

$out = array();
$count = function ($run) use (&$asked) {
	$asked = 0;
	$run();

	return $asked;
};

$out['asked'] = array(
	$count(function () { pg_contact_since(7); }),
	$count(function () { pg_contact_since(10); }),
	$count(function () { pg_contact_since(7); pg_contact_since(10); pg_contact_since_sql('orders', 10); }),
);
$out['list'] = pg_contact_since_list(array(7, 8, 9, 10, 12, 0, -3));
$out['erased'] = pg_contact_since_list(array(19, 20, 22, 23, 24));
ksort($out['erased']);
$out['all'] = pg_contact_since_all();
ksort($out['list']);
ksort($out['all']);
$out['one'] = array(pg_contact_since(7), pg_contact_since(8), pg_contact_since(9), pg_contact_since(10));
$out['orders_of_7_or_none'] = array_map('intval', db_values('SELECT id FROM orders WHERE (contact_id = 7 OR contact_id IS NULL)' . pg_contact_since_sql('orders', 7) . ' ORDER BY id'));
$out['orders_of_10'] = array_map('intval', db_values('SELECT id FROM orders WHERE id IN (1, 2, 6, 9)' . pg_contact_since_sql('orders', 10) . ' ORDER BY id'));
$out['holds'] = array(pg_contact_since_holds(7, 500), pg_contact_since_holds(7, 0), pg_contact_since_holds(7, 501));

$out['rows'] = array_map('intval', array_column(pg_contact_since_rows('orders', array(
	array('contact_id' => 7, 'order_date' => 500),
	array('contact_id' => 7, 'order_date' => 501),
	array('contact_id' => 10, 'order_date' => 1),
	array('contact_id' => 0, 'order_date' => 1),
)), 'contact_id'));

// A fee order has no day until it is paid: its submission's or booking's is it.
$pdo->exec("CREATE TABLE forms (id INT, order_id INT, submitted_timestamp INT)");
$pdo->exec("CREATE TABLE bookings (id INT, order_id INT, created_at INT)");
$pdo->exec("INSERT INTO forms VALUES (1, 21, 400), (2, 22, 700)");
$pdo->exec("INSERT INTO bookings VALUES (1, 23, 400), (2, 24, 700)");
$unpaid = array();

foreach (array(21, 22, 23, 24, 25) as $id) {
	$unpaid[] = array('id' => $id, 'contact_id' => 7, 'order_date' => null);
}

$out['unpaid'] = array_map('intval', array_column(pg_contact_since_rows('orders', $unpaid), 'contact_id'));
$out['asked_unpaid'] = array(
	$count(function () use ($unpaid) { pg_contact_since_rows('orders', $unpaid); }),
	$count(function () { pg_contact_since_rows('orders', array(array('id' => 21, 'contact_id' => 10, 'order_date' => 0))); }),
);

$out['of'] = array(
	pg_contact_since_of('orders', 1, 10),
	pg_contact_since_of('forms', 1, 7),
	pg_contact_since_of('forms', 2, 7),
	pg_contact_since_of('forms', 99, 7),
	pg_contact_since_of('forms', 1, 0),
);
$out['asked_of'] = array(
	$count(function () { pg_contact_since_of('forms', 1, 7); }),
	$count(function () { pg_contact_since_of('forms', 1, 10); }),
);

// Channels: 31 from before the day, 32 after it, 33 to 37 from before it with
// a line in the channel, 38 about a user, 39 whose number was given once.
$pdo->exec("CREATE TABLE ws_channels (id INT, contact_id INT, customer_type TEXT, customer_id INT, created_at INT)");
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, kind TEXT, sender_kind TEXT, body TEXT, created_at INT)");
$pdo->exec("INSERT INTO ws_channels VALUES (31, 7, 'contact', 7, 400), (32, 7, 'contact', 7, 501), (33, 7, 'contact', 7, 400), (34, 7, 'contact', 7, 400), (35, 7, 'contact', 7, 400),
	(36, 7, 'contact', 7, 400), (37, 7, 'contact', 7, 400), (38, 7, 'user_account', 3, 400), (39, 10, 'contact', 10, 1), (40, 7, '', 0, 400)");
$say = $pdo->prepare('INSERT INTO ws_messages (channel_id, kind, sender_kind, body, created_at) VALUES (?, ?, ?, ?, ?)');

foreach (array(
	array(33, 'system', 'system', "<@user:2> cleared the topic.\n<@user:2> tied this channel to <#contact:7>.", 700),
	array(34, 'system', 'system', '<@user:2> tied this channel to <#contact:7>.', 450),
	array(35, 'system', 'system', "<@user:2> took this channel's tie to <#contact:7> away.", 700),
	array(36, 'message', 'user', '<@user:2> tied this channel to <#contact:7>.', 700),
	array(37, 'system', 'system', '<@user:2> tied this channel to <#contact:70>.', 700),
) as $row) {
	$say->execute($row);
}

function ws_record_kinds() { return array('contact' => array('customer' => true), 'user_account' => array('customer' => true)); }
require(PG_FUNCTIONS_DIR . '/includes/workspace/customer.php');
$out['channels_of_7'] = array_map('intval', db_values('SELECT id FROM ws_channels WHERE contact_id = 7' . pg_contact_since_sql('ws_channels', 7) . ' ORDER BY id'));
$out['channels_named'] = array_map('intval', db_values('SELECT id FROM ws_channels c WHERE c.contact_id > 0' . pg_contact_since_sql('ws_channels', null, 'c') . ' ORDER BY id'));
$out['channel_customers'] = array();

foreach (db_items('SELECT * FROM ws_channels ORDER BY id') as $row) {
	$out['channel_customers'][$row['id']] = implode(' ', ws_channel_customer_of($row)) . '|' . ws_channel_as_held($row)['contact_id'];
}

$out['asked_channels'] = array(
	$count(function () { ws_channel_as_held(array('id' => 39, 'contact_id' => 10, 'created_at' => 1)); }),
	$count(function () { ws_channel_as_held(array('id' => 32, 'contact_id' => 7, 'created_at' => 501)); }),
	$count(function () { ws_channel_as_held(array('id' => 31, 'contact_id' => 7, 'created_at' => 400)); }),
);

// 20's accounts: one of each earlier holder, one the card names, one since.
$pdo->exec("ALTER TABLE contacts ADD COLUMN erp_account_id INT DEFAULT 0");
$pdo->exec("CREATE TABLE erp_accounts (id INT, contact_id INT, created_at INT)");
$pdo->exec("INSERT INTO erp_accounts VALUES (31, 20, 200), (32, 20, 450), (33, 20, 600), (34, 20, 601), (35, 20, 100), (36, 19, 100)");
$pdo->exec("UPDATE contacts SET erp_account_id = 35 WHERE id = 20");
$out['accounts'] = array_map('intval', db_values('SELECT id FROM erp_accounts WHERE ' . pg_contact_since_account_older(array(20 => pg_contact_since(20))) . ' ORDER BY id'));

// The trail grows past the lines read again each time.
$fill = $pdo->prepare('INSERT INTO audit_log (id, created_at, entity_type, entity_id, action, label, before_json) VALUES (?, ?, ?, ?, ?, ?, ?)');
$fill->execute(array(5000, 1900, 'order', 1, 'update', '', ''));
pg_contact_since_deleted();
$out['later_from'] = pg_contact_since_kept($kept)['line'] - 1000;
$fill->execute(array(5001, 2000, 'contact', 10, 'delete', 'other@example.test', '{}'));
$days = function () {
	return array_filter(pg_contact_since_read(pg_contact_since_deleted()));
};
$out['later'] = $days();
$pdo->exec('DELETE FROM audit_log WHERE id = 5000');
$pdo->exec('UPDATE audit_log SET id = 50 WHERE id = 5001');
$out['another'] = $days();

echo json_encode($out);
